<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Services;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Entities\Settings;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Contracts\ContentAdapterInterface;
use Versolect\Domains\Translation\Contracts\ContentReferencesInterface;
use Versolect\Domains\Translation\Entities\TranslationGroup;
use Versolect\Domains\Translation\Entities\TranslationRelation;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;

/**
 * Couples WordPress content (posts of any type, terms) to translation groups.
 *
 * The relation is the source of truth for an object's language. The language
 * meta is a mirror for meta queries and is written here only.
 */
final class ContentTranslationService
{
    /**
     * Set while translations are created, so the save hooks do not put the new
     * object into a group of its own.
     */
    private static bool $hooksSuppressed = false;

    public function __construct(
        private TranslationRepositoryInterface $repository,
        private TranslationManager $translations,
        private LanguageManager $languages,
        private SettingsManager $settings,
        private ContentAdapterInterface $adapter,
        private ContentSync $sync,
        private ContentReferencesInterface $references,
        private NewContentLanguage $newContent
    ) {
    }

    public static function hooksSuppressed(): bool
    {
        return self::$hooksSuppressed;
    }

    /**
     * Whether an object exists and its post type or taxonomy is translatable.
     */
    public function isTranslatable(string $objectType, int $objectId): bool
    {
        $subtype = $this->adapter->getSubtype($objectType, $objectId);

        return $subtype !== null && $this->isSubtypeEnabled($objectType, $subtype);
    }

    public function getLanguage(string $objectType, int $objectId): ?string
    {
        return $this->repository->relationForObject($objectType, $objectId)?->languageCode
            ?? $this->adapter->getLanguage($objectType, $objectId);
    }

    /**
     * Make sure an object belongs to a group. Objects without a language get
     * the given one, or the default language.
     */
    public function ensureGroup(string $objectType, int $objectId, ?string $languageCode = null): TranslationGroup
    {
        $this->assertTranslatable($objectType, $objectId);

        $relation = $this->repository->relationForObject($objectType, $objectId);

        if ($relation !== null) {
            $group = $this->repository->findGroup($relation->groupId);

            if ($group !== null) {
                return $group;
            }

            $this->repository->deleteRelation($relation->id);
        }

        $lang = $languageCode
            ?? $relation?->languageCode
            ?? $this->storedLanguage($objectType, $objectId)
            ?? $this->newContent->get()
            ?? $this->languages->default()?->code
            ?? DomainException::raise(__('No language is configured.', 'versolect'));
        $lang = $this->assertLanguage($lang);

        $group = $this->translations->createGroup($lang, $objectType, $objectId);
        $this->adapter->setLanguage($objectType, $objectId, $lang);

        return $group;
    }

    /**
     * Map of language code => linked object for an object's group.
     *
     * @return array<string, array{objectId:int, objectType:string, isOriginal:bool, isMirror:bool}>
     */
    public function getTranslations(string $objectType, int $objectId): array
    {
        $result = [];

        foreach ($this->repository->relationsOfSameGroup($objectType, $objectId) as $member) {
            $result[$member->languageCode] = [
                'objectId' => $member->objectId,
                'objectType' => $member->objectType,
                'isOriginal' => $member->isOriginal,
                'isMirror' => $member->isMirror,
            ];
        }

        return $result;
    }

    /**
     * Create a draft translation and link it. Returns the existing translation
     * if there already is one.
     *
     * @param bool|null $copyContent Start with the text of the original; null uses the setting.
     */
    public function createTranslation(
        string $objectType,
        int $objectId,
        string $targetLang,
        ?bool $copyContent = null
    ): int {
        $targetLang = $this->assertLanguage($targetLang);
        $source = $this->adapter->getObject($objectType, $objectId)
            ?? DomainException::raise(__('Source object could not be read.', 'versolect'));

        if (($source['status'] ?? '') === 'auto-draft') {
            DomainException::raise(__('Save the content before you translate it.', 'versolect'));
        }

        $group = $this->ensureGroup($objectType, $objectId);
        $existing = $this->memberFor($group->id, $targetLang);

        if ($existing !== null) {
            if ($this->adapter->getObject($objectType, $existing->objectId) !== null) {
                return $existing->objectId;
            }

            $this->repository->deleteRelation($existing->id);
        }

        $parent = (int) ($source['parent'] ?? 0);
        // Terms are nothing without their name.
        $copyContent = $objectType === 'term' || ($copyContent ?? $this->settings->get()->copyContent);

        $data = array_merge($source, [
            'status' => 'draft',
            'language' => $targetLang,
            // Posts get their slug from the translated title on publishing.
            'slug' => $objectType === 'term' ? ($source['slug'] ?? '') : '',
            'parent' => $parent > 0
                ? (int) $this->translations->relatedObjectId($objectType, $parent, $targetLang)
                : 0,
        ], $copyContent ? [
            'content' => $this->references->translate((string) ($source['content'] ?? ''), $targetLang),
        ] : ['title' => '', 'content' => '', 'excerpt' => '']);
        // The translation is new, whatever date the original has.
        unset($data['date'], $data['dateGmt']);

        $previous = self::$hooksSuppressed;
        self::$hooksSuppressed = true;
        try {
            $newId = $this->adapter->createObject($objectType, $data);
        } finally {
            self::$hooksSuppressed = $previous;
        }

        if ($newId === 0) {
            DomainException::raise(__('Failed to create the translation draft.', 'versolect'));
        }

        $relation = $this->attach($group->id, $objectType, $newId, $targetLang);
        $this->sync->copy(
            $this->repository->relationForObject($objectType, $objectId) ?? $relation,
            $relation,
            ['taxonomies', 'format', 'meta', 'thumbnail', 'template'],
            $copyContent,
            isNew: true
        );

        return $newId;
    }

    /**
     * Create the translations an object does not have yet.
     *
     * @param list<string> $languages Only these; an empty list means all.
     * @return array<string, int> Language code => new object.
     */
    public function createMissing(
        string $objectType,
        int $objectId,
        array $languages = [],
        ?bool $copyContent = null
    ): array {
        $codes = $languages === []
            ? array_column($this->languages->all(), 'code')
            : array_map(fn (string $code): string => $this->assertLanguage($code), $languages);
        $this->ensureGroup($objectType, $objectId);
        $created = [];

        foreach (array_diff($codes, array_keys($this->getTranslations($objectType, $objectId))) as $code) {
            $created[$code] = $this->createTranslation($objectType, $objectId, $code, $copyContent);
        }

        return $created;
    }

    /**
     * Synchronize a source object to one of its translations.
     */
    public function sync(string $objectType, int $sourceId, int $targetId): void
    {
        $source = $this->repository->relationForObject($objectType, $sourceId);
        $target = $this->repository->relationForObject($objectType, $targetId);

        if ($source === null || $target === null || $source->groupId !== $target->groupId) {
            DomainException::raise(__('The objects are not translations of each other.', 'versolect'));
        }

        if ($sourceId !== $targetId) {
            $this->copyBetween($source, $target);
        }
    }

    /**
     * Synchronize every translation of a group from its original.
     *
     * @return int Number of translations synchronized.
     */
    public function resyncGroup(int $groupId): int
    {
        $original = $this->originalOf($groupId);
        $synced = 0;

        foreach ($this->repository->relationsForGroup($groupId) as $relation) {
            if ($relation->id !== $original->id) {
                $this->copyBetween($original, $relation);
                $synced++;
            }
        }

        return $synced;
    }

    public function resyncForObject(string $objectType, int $objectId): int
    {
        $relation = $this->repository->relationForObject($objectType, $objectId);

        return $relation === null ? 0 : $this->resyncGroup($relation->groupId);
    }

    /**
     * Keep a translation identical to its original, or stop doing so. Turning
     * it on replaces the text of the translation at once.
     */
    public function setMirror(int $postId, bool $isMirror): void
    {
        $relation = $this->repository->relationForObject('post', $postId);

        if ($relation === null || $relation->isOriginal) {
            DomainException::raise(__('Only a translation can mirror its original.', 'versolect'));
        }

        $relation = $this->repository->saveRelation($relation->with(isMirror: $isMirror));

        if ($isMirror) {
            $this->copyBetween($this->originalOf($relation->groupId), $relation);
        }
    }

    public function originalId(string $objectType, int $objectId): ?int
    {
        foreach ($this->repository->relationsOfSameGroup($objectType, $objectId) as $member) {
            if ($member->isOriginal) {
                return $member->objectId;
            }
        }

        return null;
    }

    public function setLanguage(string $objectType, int $objectId, string $languageCode): void
    {
        $languageCode = $this->assertLanguage($languageCode);
        $group = $this->ensureGroup($objectType, $objectId, $languageCode);
        $relation = $this->repository->relationForObject($objectType, $objectId);

        if ($relation !== null && $relation->languageCode !== $languageCode) {
            if ($this->memberFor($group->id, $languageCode) !== null) {
                DomainException::raise(
                    /* translators: %s: language code */
                    __('A translation in "%s" already exists.', 'versolect'),
                    $languageCode
                );
            }

            $this->repository->saveRelation($relation->with(languageCode: $languageCode));

            if ($relation->isOriginal) {
                $this->repository->saveGroup($group->withSourceLang($languageCode));
            }
        }

        $this->assignLanguage($objectType, $objectId, $languageCode);
    }

    /**
     * Link an existing object as the translation of another one. The target may
     * not have translations of its own.
     */
    public function link(string $objectType, int $sourceId, int $targetId, string $targetLang): TranslationRelation
    {
        $targetLang = $this->assertLanguage($targetLang);
        $this->assertTranslatable($objectType, $targetId);

        if (
            $sourceId === $targetId
            || $this->adapter->getSubtype($objectType, $sourceId) !== $this->adapter->getSubtype($objectType, $targetId)
        ) {
            DomainException::raise(__('Only two different objects of the same type can be linked.', 'versolect'));
        }

        $group = $this->ensureGroup($objectType, $sourceId);
        $occupied = $this->memberFor($group->id, $targetLang);
        $current = $this->repository->relationForObject($objectType, $targetId);

        if ($occupied !== null && $occupied->objectId !== $targetId) {
            DomainException::raise(
                /* translators: %s: language code */
                __('A translation in "%s" already exists.', 'versolect'),
                $targetLang
            );
        }

        if ($current !== null && $current->groupId === $group->id) {
            $this->setLanguage($objectType, $targetId, $targetLang);

            return $this->repository->relationForObject($objectType, $targetId) ?? $current;
        }

        if ($current !== null && count($this->repository->relationsForGroup($current->groupId)) > 1) {
            DomainException::raise(__('The target already has other translations. Unlink it first.', 'versolect'));
        }

        $this->forget($objectType, $targetId);

        return $this->attach($group->id, $objectType, $targetId, $targetLang);
    }

    /**
     * Take an object out of its group. It keeps its language.
     */
    public function unlink(string $objectType, int $objectId): void
    {
        $language = $this->getLanguage($objectType, $objectId);

        if ($language !== null) {
            $this->forget($objectType, $objectId);
            $this->ensureGroup($objectType, $objectId, $language);
        }
    }

    /**
     * Drop the relation of a deleted object. The group gets a new original, or
     * is removed when it is empty.
     */
    public function forget(string $objectType, int $objectId): void
    {
        $relation = $this->repository->relationForObject($objectType, $objectId);

        if ($relation === null) {
            return;
        }

        $this->repository->deleteRelation($relation->id);
        $this->repairGroup($relation->groupId);
    }

    /**
     * Release all content of a deleted language. The content itself is kept.
     */
    public function forgetLanguage(string $languageCode): void
    {
        $groups = [];

        foreach ($this->repository->relationsForLanguage($languageCode) as $relation) {
            $groups[$relation->groupId] = true;
        }

        $this->repository->deleteRelationsForLanguage($languageCode);
        $this->adapter->clearLanguage($languageCode);

        foreach (array_keys($groups) as $groupId) {
            $this->repairGroup($groupId);
        }
    }

    private function originalOf(int $groupId): TranslationRelation
    {
        foreach ($this->repository->relationsForGroup($groupId) as $relation) {
            if ($relation->isOriginal) {
                return $relation;
            }
        }

        DomainException::raise(
            /* translators: %d: ID of the group */
            __('Translation group #%d has no original object.', 'versolect'),
            $groupId
        );
    }

    /**
     * Every group has exactly one original. One without members is removed.
     */
    public function repairGroup(int $groupId): void
    {
        $members = $this->repository->relationsForGroup($groupId);

        if ($members === []) {
            $this->repository->deleteGroup($groupId);

            return;
        }

        $originals = array_values(array_filter(
            $members,
            static fn (TranslationRelation $member): bool => $member->isOriginal
        ));

        if ($originals !== []) {
            foreach (array_slice($originals, 1) as $surplus) {
                $this->repository->saveRelation($surplus->with(isOriginal: false));
            }

            return;
        }

        $this->repository->saveRelation($members[0]->with(isOriginal: true, isMirror: false));
        $group = $this->repository->findGroup($groupId);

        if ($group !== null) {
            $this->repository->saveGroup($group->withSourceLang($members[0]->languageCode));
        }
    }

    private function attach(int $groupId, string $objectType, int $objectId, string $lang): TranslationRelation
    {
        $relation = $this->repository->saveRelation(new TranslationRelation(
            0,
            groupId: $groupId,
            languageCode: $lang,
            objectType: $objectType,
            objectId: $objectId
        ));
        $this->assignLanguage($objectType, $objectId, $lang);

        return $relation;
    }

    private function assignLanguage(string $objectType, int $objectId, string $languageCode): void
    {
        $this->adapter->setLanguage($objectType, $objectId, $languageCode);

        if ($objectType === 'post') {
            $this->sync->useOwnLanguage($objectId);
        }
    }

    private function memberFor(int $groupId, string $languageCode): ?TranslationRelation
    {
        foreach ($this->repository->relationsForGroup($groupId) as $member) {
            if ($member->languageCode === $languageCode) {
                return $member;
            }
        }

        return null;
    }

    private function copyBetween(TranslationRelation $source, TranslationRelation $target): void
    {
        $isMirrored = ($source->isOriginal || $source->isMirror) && ($target->isOriginal || $target->isMirror);
        $this->sync->copy(
            $source,
            $target,
            $isMirrored ? Settings::SYNC_FIELDS : $this->settings->get()->sync,
            $isMirrored
        );
    }

    private function isSubtypeEnabled(string $objectType, string $subtype): bool
    {
        $settings = $this->settings->get();

        return in_array(
            $subtype,
            $objectType === 'term' ? $settings->enabledTaxonomies : $settings->enabledPostTypes,
            true
        );
    }

    private function assertTranslatable(string $objectType, int $objectId): void
    {
        if (!$this->adapter->supports($objectType)) {
            DomainException::raise(
                /* translators: %s: "post" or "term" */
                __('Object type "%s" is not translatable.', 'versolect'),
                $objectType
            );
        }

        if (!$this->isTranslatable($objectType, $objectId)) {
            DomainException::raise(
                /* translators: 1: "post" or "term", 2: ID */
                __('The %1$s #%2$d is not translatable.', 'versolect'),
                $objectType,
                $objectId
            );
        }
    }

    /**
     * The language in the metadata. Imported content can have one that does
     * not exist on this site.
     */
    private function storedLanguage(string $objectType, int $objectId): ?string
    {
        $code = $this->adapter->getLanguage($objectType, $objectId);

        return $code === null ? null : $this->languages->findByCode($code)?->code;
    }

    private function assertLanguage(string $languageCode): string
    {
        return $this->languages->get($languageCode)->code;
    }
}
