<?php

declare(strict_types=1);

namespace Versolect\Domains\Translation\Services;

use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Entities\Settings;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Contracts\ContentAdapterInterface;
use Versolect\Domains\Translation\Contracts\ContentReferencesInterface;
use Versolect\Domains\Translation\Entities\TranslationRelation;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Copies properties from one object to its translations: once for a new
 * translation, and after every change for the fields chosen in the settings.
 *
 * Mirrored translations receive everything, their text included. Changes work
 * in both directions: the object that was saved last wins.
 */
final class ContentSync
{
    private const META = ['thumbnail' => '_thumbnail_id', 'template' => '_wp_page_template'];
    private const COLUMNS = [
        'author' => ['author'],
        'date' => ['date', 'dateGmt'],
        'order' => ['order'],
        'comments' => ['commentStatus', 'pingStatus'],
    ];
    private const TEXT = ['title', 'excerpt', 'status', 'slug', 'password'];
    /** State of one object that is meaningless for another. */
    private const NEVER = '/^(_edit_(lock|last)|_wp_old_(slug|date)|_wp_desired_post_slug|_wp_trash_.*'
        . '|_versolect_.*|_pingme|_encloseme|_oembed_.*)$/D';
    /** Belongs to the text although its name does not start with "_". */
    private const TEXT_META = ['footnotes'];

    private bool $isRunning = false;

    public function __construct(
        private TranslationRepositoryInterface $repository,
        private SettingsManager $settings,
        private LanguageManager $languages,
        private ContentAdapterInterface $adapter,
        private ContentReferencesInterface $references,
        private WordPressContextInterface $wp,
        private TranslatableMeta $translatableMeta
    ) {
    }

    /**
     * Whether changes are being made by this class. They need no reaction.
     */
    public function isRunning(): bool
    {
        return $this->isRunning;
    }

    /**
     * @param list<string> $fields Subset of Settings::SYNC_FIELDS.
     * @param bool         $isNew  The target has just been created: drop the default category.
     */
    public function copy(
        TranslationRelation $source,
        TranslationRelation $target,
        array $fields,
        bool $withText = false,
        bool $isNew = false
    ): void {
        $this->quietly(function () use ($source, $target, $fields, $withText, $isNew): void {
            $type = $source->objectType;
            $this->wp->doAction('versolect_before_sync', $type, $source->objectId, $target->objectId);
            $this->copyColumns($source, $target, $fields, $withText && !$isNew);

            foreach ($this->adapter->getTaxonomies($type, $source->objectId) as $taxonomy) {
                if ($this->includesTaxonomy($taxonomy, $fields)) {
                    $this->copyTerms($source, $target, $taxonomy, !$isNew);
                }
            }

            foreach ($this->adapter->getMetaKeys($type, $source->objectId) as $key) {
                if ($this->includesMeta($key, $source, $fields, $withText)) {
                    $this->copyMeta($source, $target, $key);
                }
            }

            if (in_array('sticky', $fields, true)) {
                $this->copySticky($source, $target);
            }
        });
        $this->wp->doAction('versolect_synced', $source->objectType, $source->objectId, $target->objectId, $isNew);
    }

    /**
     * Post or term was saved.
     */
    public function columnsChanged(string $objectType, int $objectId): void
    {
        $this->forEachTranslation($objectType, $objectId, $this->copyColumns(...));
    }

    public function metaChanged(string $objectType, int $objectId, string $key): void
    {
        if (preg_match(self::NEVER, $key) === 1) {
            return;
        }

        $this->forEachTranslation($objectType, $objectId, function (
            TranslationRelation $source,
            TranslationRelation $target,
            array $fields,
            bool $withText
        ) use ($key): void {
            if ($this->includesMeta($key, $source, $fields, $withText)) {
                $this->copyMeta($source, $target, $key);
            }
        });
    }

    public function termsChanged(int $postId, string $taxonomy): void
    {
        $this->useOwnLanguage($postId, $taxonomy);
        $this->forEachTranslation('post', $postId, function (
            TranslationRelation $source,
            TranslationRelation $target,
            array $fields
        ) use ($taxonomy): void {
            if ($this->includesTaxonomy($taxonomy, $fields)) {
                $this->copyTerms($source, $target, $taxonomy);
            }
        });
    }

    public function stickyChanged(int $postId): void
    {
        $this->forEachTranslation('post', $postId, function (
            TranslationRelation $source,
            TranslationRelation $target,
            array $fields
        ): void {
            if (in_array('sticky', $fields, true)) {
                $this->copySticky($source, $target);
            }
        });
    }

    /**
     * Replace terms in another language by their translation in the language of
     * the post, where there is one.
     */
    public function useOwnLanguage(int $postId, ?string $taxonomy = null): void
    {
        $language = $this->adapter->getLanguage('post', $postId);

        if ($this->isRunning || $language === null) {
            return;
        }

        $taxonomies = array_intersect(
            $taxonomy === null ? $this->adapter->getTaxonomies('post', $postId) : [$taxonomy],
            $this->settings->get()->enabledTaxonomies
        );

        foreach ($taxonomies as $name) {
            $current = $this->adapter->getTermIds('post', $postId, $name);
            $translations = $this->repository->translationsOf('term', $current, $language);
            $own = array_values(array_unique(array_map(
                static fn (int $id): int => $translations[$id] ?? $id,
                $current
            )));

            if ($own !== $current) {
                $this->quietly(fn () => $this->adapter->setTermIds('post', $postId, $name, $own));
            }
        }
    }

    /**
     * @param callable(TranslationRelation, TranslationRelation, list<string>, bool): void $copy
     */
    private function forEachTranslation(string $objectType, int $objectId, callable $copy): void
    {
        if ($this->isRunning || $this->adapter->getLanguage($objectType, $objectId) === null) {
            return;
        }

        $members = $this->repository->relationsOfSameGroup($objectType, $objectId);
        $source = null;

        foreach ($members as $member) {
            if ($member->objectId === $objectId) {
                $source = $member;
            }
        }

        foreach ($source === null ? [] : $members as $target) {
            if ($target->objectId === $objectId || !$this->mayChange($target)) {
                continue;
            }

            $isMirrored = ($source->isOriginal || $source->isMirror) && ($target->isOriginal || $target->isMirror);
            $fields = $isMirrored ? Settings::SYNC_FIELDS : $this->settings->get()->sync;
            $this->quietly(static fn () => $copy($source, $target, $fields, $isMirrored));
        }
    }

    /**
     * Nobody changes a post indirectly that they may not edit. Without a user
     * (cron, WP-CLI) there is nobody to restrict.
     */
    private function mayChange(TranslationRelation $target): bool
    {
        return (bool) $this->wp->applyFilters(
            'versolect_may_sync',
            $this->wp->currentUserId() === 0 || $this->wp->currentUserCan(
                $target->objectType === 'term' ? 'edit_term' : 'edit_post',
                $target->objectId
            ),
            $target->objectType,
            $target->objectId
        );
    }

    /**
     * @param list<string> $fields
     */
    private function copyColumns(
        TranslationRelation $source,
        TranslationRelation $target,
        array $fields,
        bool $withText
    ): void {
        $type = $source->objectType;
        $from = $this->adapter->getObject($type, $source->objectId);
        $to = $this->adapter->getObject($type, $target->objectId);
        $states = [$from['status'] ?? '', $to['status'] ?? ''];

        if ($from === null || $to === null || array_intersect($states, ['trash', 'auto-draft']) !== []) {
            return;
        }

        $columns = array_merge(...array_values(array_intersect_key(self::COLUMNS, array_flip($fields))));

        if ($withText) {
            $columns = [...$columns, ...self::TEXT];
        }

        $new = array_intersect_key($from, array_flip($columns));

        if ($withText) {
            $new['content'] = $this->references->translate((string) $from['content'], $target->languageCode);
        }

        if (str_starts_with((string) ($new['dateGmt'] ?? ''), '0000')) {
            // A draft that has no date yet.
            unset($new['date'], $new['dateGmt']);
        }

        if (in_array('parent', $fields, true)) {
            $parent = (int) $from['parent'];
            $translated = $this->repository->translationsOf($type, [$parent], $target->languageCode)[$parent] ?? null;

            // Without a translated parent the position stays as it is.
            if ($parent === 0 || $translated !== null) {
                $new['parent'] = (int) $translated;
            }
        }

        $changes = array_filter(
            $new,
            static fn (mixed $value, string $column): bool => $value !== ($to[$column] ?? null),
            ARRAY_FILTER_USE_BOTH
        );

        if ($changes !== []) {
            $this->adapter->updateObject($type, $target->objectId, $changes);
        }
    }

    private function copyTerms(
        TranslationRelation $source,
        TranslationRelation $target,
        string $taxonomy,
        bool $keepUnmatched = true
    ): void {
        $terms = $this->adapter->getTermIds('post', $source->objectId, $taxonomy);
        $current = $this->adapter->getTermIds('post', $target->objectId, $taxonomy);

        if (in_array($taxonomy, $this->settings->get()->enabledTaxonomies, true)) {
            $terms = array_values($this->repository->translationsOf('term', $terms, $target->languageCode));

            if ($keepUnmatched) {
                // The source cannot have terms that do not exist in its language.
                $matched = $this->repository->translationsOf('term', $current, $source->languageCode);
                $default = $this->languages->default()?->code;
                $terms = [...$terms, ...array_filter(
                    $current,
                    fn (int $id): bool => !isset($matched[$id])
                        && ($this->adapter->getLanguage('term', $id) ?? $default) !== $source->languageCode
                )];
            }
        }

        $terms = array_values(array_unique($terms));

        if (array_diff($terms, $current) !== [] || array_diff($current, $terms) !== []) {
            $this->adapter->setTermIds('post', $target->objectId, $taxonomy, $terms);
        }
    }

    private function copyMeta(TranslationRelation $source, TranslationRelation $target, string $key): void
    {
        $values = array_map(
            fn (mixed $value): mixed => $this->wp->applyFilters(
                'versolect_sync_meta_value',
                $value,
                $key,
                $target->languageCode,
                $source->objectId,
                $target->objectId,
                $source->objectType
            ),
            $this->adapter->getMetaValues($source->objectType, $source->objectId, $key)
        );

        // Loose, because the database returns numbers as strings.
        if ($values != $this->adapter->getMetaValues($target->objectType, $target->objectId, $key)) {
            $this->adapter->setMetaValues($target->objectType, $target->objectId, $key, $values);
        }
    }

    private function copySticky(TranslationRelation $source, TranslationRelation $target): void
    {
        $isSticky = $this->adapter->isSticky($source->objectId);

        if ($isSticky !== $this->adapter->isSticky($target->objectId)) {
            $this->adapter->setSticky($target->objectId, $isSticky);
        }
    }

    /**
     * @param list<string> $fields
     */
    private function includesMeta(string $key, TranslationRelation $source, array $fields, bool $withText): bool
    {
        $objectType = $source->objectType;

        if (preg_match(self::NEVER, $key) === 1) {
            return false;
        }

        $field = array_search($key, self::META, true);
        $belongsToText = str_starts_with($key, '_') || in_array($key, self::TEXT_META, true);

        return (bool) $this->wp->applyFilters(
            'versolect_sync_meta',
            match (true) {
                $field !== false => in_array($field, $fields, true),
                isset($this->translatableMeta->paths($objectType)[$key]) => $withText,
                // Plugins keep private data there, often the text of the page.
                $belongsToText => $withText,
                default => in_array('meta', $fields, true),
            },
            $key,
            $objectType,
            $withText,
            $source->objectId
        );
    }

    /**
     * @param list<string> $fields
     */
    private function includesTaxonomy(string $taxonomy, array $fields): bool
    {
        return (bool) $this->wp->applyFilters(
            'versolect_sync_taxonomy',
            in_array($taxonomy === 'post_format' ? 'format' : 'taxonomies', $fields, true),
            $taxonomy
        );
    }

    private function quietly(callable $change): void
    {
        $previous = $this->isRunning;
        $this->isRunning = true;

        try {
            $change();
        } finally {
            $this->isRunning = $previous;
        }
    }
}
