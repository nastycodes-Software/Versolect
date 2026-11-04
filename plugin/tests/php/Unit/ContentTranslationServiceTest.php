<?php

declare(strict_types=1);

namespace Versolect\Tests\Unit;

use Versolect\Core\Events\EventDispatcher;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Entities\Settings;
use Versolect\Domains\Settings\Repositories\SettingsRepositoryInterface;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Contracts\ContentAdapterInterface;
use Versolect\Domains\Translation\Contracts\ContentReferencesInterface;
use Versolect\Domains\Translation\Entities\TranslationGroup;
use Versolect\Domains\Translation\Entities\TranslationRelation;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Domains\Translation\Services\ContentSync;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Domains\Translation\Services\NewContentLanguage;
use Versolect\Domains\Translation\Services\TranslatableMeta;
use Versolect\Domains\Translation\Services\TranslationManager;
use Versolect\Tests\Support\FakeWordPressContext;
use PHPUnit\Framework\TestCase;

/**
 * In-memory translation repository for unit testing the content service.
 */
final class FakeTranslationRepository implements TranslationRepositoryInterface
{
    /** @var array<int, TranslationGroup> */
    private array $groups = [];
    /** @var array<int, TranslationRelation> */
    private array $relations = [];
    private int $nextGroupId = 1;
    private int $nextRelationId = 1;

    public function saveGroup(TranslationGroup $group): TranslationGroup
    {
        if ($group->id > 0) {
            $this->groups[$group->id] = $group;

            return $group;
        }

        $saved = new TranslationGroup(
            $this->nextGroupId++,
            $group->uuid,
            $group->sourceLang,
            $group->status,
            $group->createdAt
        );
        $this->groups[$saved->id] = $saved;

        return $saved;
    }

    public function saveRelation(TranslationRelation $relation): TranslationRelation
    {
        if ($relation->id > 0) {
            $this->relations[$relation->id] = $relation;

            return $relation;
        }

        $saved = $relation->withId($this->nextRelationId++);
        $this->relations[$saved->id] = $saved;

        return $saved;
    }

    public function deleteGroup(int $id): void
    {
        unset($this->groups[$id]);
    }

    public function deleteRelation(int $id): void
    {
        unset($this->relations[$id]);
    }

    public function deleteRelationsForLanguage(string $languageCode): void
    {
        $this->relations = array_filter(
            $this->relations,
            static fn (TranslationRelation $r) => $r->languageCode !== $languageCode
        );
    }

    public function findGroup(int $id): ?TranslationGroup
    {
        return $this->groups[$id] ?? null;
    }

    public function relationsForGroup(int $groupId): array
    {
        return array_values(array_filter(
            $this->relations,
            static fn (TranslationRelation $r) => $r->groupId === $groupId
        ));
    }

    public function relationsOfSameGroup(string $objectType, int $objectId): array
    {
        $relation = $this->relationForObject($objectType, $objectId);

        return $relation === null ? [] : $this->relationsForGroup($relation->groupId);
    }

    public function translationsOf(string $objectType, array $objectIds, string $languageCode): array
    {
        $result = [];

        foreach ($objectIds as $id) {
            foreach ($this->relationsOfSameGroup($objectType, $id) as $relation) {
                if ($relation->languageCode === $languageCode) {
                    $result[$id] = $relation->objectId;
                }
            }
        }

        return $result;
    }

    public function relationForObject(string $objectType, int $objectId): ?TranslationRelation
    {
        foreach ($this->relations as $relation) {
            if ($relation->objectType === $objectType && $relation->objectId === $objectId) {
                return $relation;
            }
        }

        return null;
    }

    public function relationsForLanguage(string $languageCode): array
    {
        return array_values(array_filter(
            $this->relations,
            static fn (TranslationRelation $r) => $r->languageCode === strtolower($languageCode)
        ));
    }

    public function prime(string $objectType, array $objectIds): void
    {
    }

    public function translatedGroups(): array
    {
        return [];
    }
}

/**
 * In-memory content adapter that records objects, meta and languages.
 */
final class FakeContentAdapter implements ContentAdapterInterface
{
    /** @var array<string, array<int, array<string, mixed>>> */
    public array $objects = [];
    /** @var array<string, array<int, string>> */
    public array $languages = [];
    /** @var array<int, array<string, list<mixed>>> */
    public array $meta = [];
    private int $nextId = 100;

    public function supports(string $objectType): bool
    {
        return in_array($objectType, ['post', 'term'], true);
    }

    public function getSubtype(string $objectType, int $objectId): ?string
    {
        return isset($this->objects[$objectType][$objectId])
            ? ($objectType === 'term' ? 'category' : 'post')
            : null;
    }

    public function clearLanguage(string $languageCode): void
    {
        foreach ($this->languages as $type => $objects) {
            $this->languages[$type] = array_diff($objects, [$languageCode]);
        }
    }

    public function getTaxonomies(string $objectType, int $objectId): array
    {
        return [];
    }

    public function getObject(string $objectType, int $objectId): ?array
    {
        return $this->objects[$objectType][$objectId] ?? null;
    }

    public function createObject(string $objectType, array $data): int
    {
        $id = $this->nextId++;
        $this->objects[$objectType][$id] = $data;

        return $id;
    }

    public function updateObject(string $objectType, int $objectId, array $data): bool
    {
        $this->objects[$objectType][$objectId] = array_merge(
            $this->objects[$objectType][$objectId] ?? [],
            $data
        );

        return true;
    }

    public function getMetaKeys(string $objectType, int $objectId): array
    {
        return array_keys($this->meta[$objectId] ?? []);
    }

    public function getMetaValues(string $objectType, int $objectId, string $key): array
    {
        return $this->meta[$objectId][$key] ?? [];
    }

    public function setMetaValues(string $objectType, int $objectId, string $key, array $values): void
    {
        $this->meta[$objectId][$key] = $values;
    }

    public function getLanguage(string $objectType, int $objectId): ?string
    {
        return $this->languages[$objectType][$objectId] ?? null;
    }

    public function setLanguage(string $objectType, int $objectId, string $languageCode): void
    {
        $this->languages[$objectType][$objectId] = strtolower($languageCode);
    }

    public function getTermIds(string $objectType, int $objectId, string $taxonomy): array
    {
        return [];
    }

    public function setTermIds(string $objectType, int $objectId, string $taxonomy, array $termIds): void
    {
    }

    public function isSticky(int $postId): bool
    {
        return false;
    }

    public function setSticky(int $postId, bool $isSticky): void
    {
    }
}

final class FakeReferences implements ContentReferencesInterface
{
    public function translate(string $content, string $languageCode): string
    {
        return $content === '' ? '' : "{$content} ({$languageCode})";
    }
}

final class FakeSettingsRepository implements SettingsRepositoryInterface
{
    public function __construct(private Settings $settings)
    {
    }

    public function load(): Settings
    {
        return $this->settings;
    }

    public function save(Settings $settings): void
    {
        $this->settings = $settings;
    }
}

final class ContentTranslationServiceTest extends TestCase
{
    private FakeContentAdapter $adapter;
    private ContentTranslationService $service;
    private ContentSync $sync;
    private FakeTranslationRepository $translationRepo;
    private LanguageManager $languages;

    protected function setUp(): void
    {
        $languageRepo = new FakeLanguageRepository();
        $this->languages = new LanguageManager($languageRepo, new EventDispatcher(), new FakeCache());
        $this->languages->create(['code' => 'en', 'locale' => 'en_US', 'nativeName' => 'English']);
        $this->languages->create(['code' => 'de', 'locale' => 'de_DE', 'nativeName' => 'Deutsch']);

        $this->translationRepo = new FakeTranslationRepository();
        $this->adapter = new FakeContentAdapter();

        $settings = new SettingsManager(new FakeSettingsRepository(new Settings(sync: ['author', 'order'])));
        $references = new FakeReferences();
        $context = new FakeWordPressContext();
        $this->sync = new ContentSync(
            $this->translationRepo,
            $settings,
            $this->languages,
            $this->adapter,
            $references,
            $context,
            new TranslatableMeta($context)
        );
        $this->service = new ContentTranslationService(
            $this->translationRepo,
            new TranslationManager($this->translationRepo),
            $this->languages,
            $settings,
            $this->adapter,
            $this->sync,
            $references,
            new NewContentLanguage()
        );
    }

    public function test_ensure_group_assigns_default_language(): void
    {
        $this->adapter->objects['post'][1] = ['title' => 'Hello', 'slug' => 'hello'];

        $group = $this->service->ensureGroup('post', 1);

        $this->assertSame('en', $group->sourceLang);
        $this->assertSame('en', $this->adapter->getLanguage('post', 1));
    }

    public function test_ensure_group_is_idempotent(): void
    {
        $this->adapter->objects['post'][1] = ['title' => 'Hello', 'slug' => 'hello'];

        $first = $this->service->ensureGroup('post', 1);
        $second = $this->service->ensureGroup('post', 1);

        $this->assertSame($first->id, $second->id);
    }

    public function test_create_translation_links_new_draft(): void
    {
        $this->adapter->objects['post'][1] = ['title' => 'Hello', 'slug' => 'hello'];
        $this->adapter->setLanguage('post', 1, 'en');

        $newId = $this->service->createTranslation('post', 1, 'de');

        $this->assertGreaterThan(1, $newId);
        $this->assertSame('de', $this->adapter->getLanguage('post', $newId));

        $translations = $this->service->getTranslations('post', 1);
        $this->assertArrayHasKey('en', $translations);
        $this->assertArrayHasKey('de', $translations);
        $this->assertSame($newId, $translations['de']['objectId']);
        $this->assertTrue($translations['en']['isOriginal']);
        $this->assertFalse($translations['de']['isOriginal']);
    }

    public function test_create_translation_is_idempotent_per_language(): void
    {
        $this->adapter->objects['post'][1] = ['title' => 'Hello', 'slug' => 'hello'];
        $this->adapter->setLanguage('post', 1, 'en');

        $first = $this->service->createTranslation('post', 1, 'de');
        $second = $this->service->createTranslation('post', 1, 'de');

        $this->assertSame($first, $second);
    }

    public function test_unsupported_object_type_is_rejected(): void
    {
        $this->expectException(\Versolect\Core\Exceptions\DomainException::class);
        $this->service->ensureGroup('widget', 1);
    }

    public function test_failed_link_leaves_the_target_untouched(): void
    {
        foreach ([1, 2, 3] as $id) {
            $this->adapter->objects['post'][$id] = ['title' => 'A', 'slug' => 'a'];
            $this->service->ensureGroup('post', $id);
        }
        $this->service->link('post', 1, 2, 'de');

        try {
            $this->service->link('post', 1, 3, 'de');
            $this->fail('The language is already taken.');
        } catch (\Versolect\Core\Exceptions\DomainException) {
            $this->assertSame(['en'], array_keys($this->service->getTranslations('post', 3)));
            $this->assertSame(2, $this->service->getTranslations('post', 1)['de']['objectId']);
        }
    }

    public function test_a_new_translation_copies_text_and_meta(): void
    {
        $this->adapter->objects['post'][1] = self::post(['title' => 'A', 'content' => 'Text', 'date' => '2020-01-01']);
        $this->adapter->meta[1] = ['price' => [5], '_builder' => ['x'], '_edit_lock' => ['1:1'], '_thumbnail_id' => [9]];

        $copy = $this->service->createTranslation('post', 1, 'de');
        $this->assertSame('Text (de)', $this->adapter->objects['post'][$copy]['content']);
        $this->assertSame('draft', $this->adapter->objects['post'][$copy]['status']);
        $this->assertArrayNotHasKey('date', $this->adapter->objects['post'][$copy]);
        $this->assertSame(['price', '_builder', '_thumbnail_id'], array_keys($this->adapter->meta[$copy]));
    }

    public function test_a_new_translation_can_start_empty(): void
    {
        $this->adapter->objects['post'][1] = self::post(['title' => 'A', 'content' => 'Text']);
        $this->adapter->meta[1] = ['price' => [5], '_builder' => ['x'], 'footnotes' => ['[]']];

        $copy = $this->service->createTranslation('post', 1, 'de', false);
        $this->assertSame('', $this->adapter->objects['post'][$copy]['title'] . $this->adapter->objects['post'][$copy]['content']);
        $this->assertSame(['price'], array_keys($this->adapter->meta[$copy]));
    }

    public function test_changes_reach_translations_for_chosen_fields_only(): void
    {
        $this->adapter->objects['post'][1] = self::post(['title' => 'A']);
        $copy = $this->service->createTranslation('post', 1, 'de');

        $this->adapter->updateObject('post', $copy, ['title' => 'B', 'author' => 8, 'order' => 3]);
        $this->sync->columnsChanged('post', $copy);
        $this->assertSame(['A', 8, 3], [
            $this->adapter->objects['post'][1]['title'],
            $this->adapter->objects['post'][1]['author'],
            $this->adapter->objects['post'][1]['order'],
        ]);
    }

    public function test_mirrors_share_their_text_in_both_directions(): void
    {
        $this->adapter->objects['post'][1] = self::post(['title' => 'A', 'content' => 'Text', 'status' => 'publish']);
        $copy = $this->service->createTranslation('post', 1, 'de', false);
        $this->service->setMirror($copy, true);
        $this->assertSame('A', $this->adapter->objects['post'][$copy]['title']);
        $this->assertSame('publish', $this->adapter->objects['post'][$copy]['status']);

        $this->adapter->updateObject('post', $copy, ['title' => 'New']);
        $this->sync->columnsChanged('post', $copy);
        $this->assertSame('New', $this->adapter->objects['post'][1]['title']);

        $this->service->setMirror($copy, false);
        $this->adapter->updateObject('post', 1, ['title' => 'Other']);
        $this->sync->columnsChanged('post', 1);
        $this->assertSame('New', $this->adapter->objects['post'][$copy]['title']);
    }

    public function test_an_unlinked_mirror_is_independent(): void
    {
        $this->adapter->objects['post'][1] = self::post(['title' => 'A']);
        $this->adapter->objects['post'][2] = self::post(['title' => 'B']);
        $copy = $this->service->createTranslation('post', 1, 'de');
        $this->service->setMirror($copy, true);
        $this->service->unlink('post', $copy);
        $this->service->link('post', 2, $copy, 'de');

        $this->sync->columnsChanged('post', 2);
        $this->assertSame('A', $this->adapter->objects['post'][$copy]['title']);

        $this->expectException(\Versolect\Core\Exceptions\DomainException::class);
        $this->service->setMirror(2, true);
    }

    public function test_trashed_posts_are_left_alone(): void
    {
        $this->adapter->objects['post'][1] = self::post(['title' => 'A', 'status' => 'publish']);
        $copy = $this->service->createTranslation('post', 1, 'de');
        $this->service->setMirror($copy, true);
        $this->adapter->updateObject('post', 1, ['status' => 'trash']);
        $this->sync->columnsChanged('post', 1);

        $this->assertSame('publish', $this->adapter->objects['post'][$copy]['status']);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function post(array $data): array
    {
        return $data + [
            'title' => '', 'content' => '', 'excerpt' => '', 'status' => 'draft', 'slug' => '', 'password' => '',
            'author' => 7, 'parent' => 0, 'order' => 0, 'commentStatus' => 'open', 'pingStatus' => 'open',
        ];
    }
}
