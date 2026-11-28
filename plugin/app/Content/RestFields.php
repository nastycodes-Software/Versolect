<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Core\Exceptions\DomainException;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Domains\Translation\Contracts\ContentAdapterInterface;
use Versolect\Domains\Translation\Repositories\TranslationRepositoryInterface;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Domains\Translation\Services\NewContentLanguage;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Language and translations of posts and terms in the REST API of WordPress.
 * A program can create a translation with one request to /wp/v2/posts.
 */
final class RestFields
{
    private const LANGUAGE = 'versolect_language';
    private const TRANSLATIONS = 'versolect_translations';

    public function __construct(
        private ContentTranslationService $content,
        private SettingsManager $settings,
        private LanguageManager $languages,
        private NewContentLanguage $newContent,
        private Access $access,
        private TranslationRepositoryInterface $repository,
        private ContentAdapterInterface $adapter
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addAction('rest_api_init', function () use ($wp): void {
            $this->fields();
            // Lists of the API contain the translations of every entry.
            $wp->addFilter('the_posts', [$this, 'prime'], 10, 2);
            $wp->addFilter('get_terms', [$this, 'primeTerms'], 10, 2);
        });
        $wp->addFilter('rest_request_before_callbacks', [$this, 'before'], 10, 3);
        $wp->addFilter('rest_request_after_callbacks', [$this, 'after']);
    }

    public function fields(): void
    {
        $settings = $this->settings->get();
        $codes = array_map(static fn (Language $language): string => $language->code, $this->languages->all());

        $types = [
            'post' => $settings->enabledPostTypes,
            // The name WordPress uses for tags in its REST API.
            'term' => array_map(
                static fn (string $name): string => $name === 'post_tag' ? 'tag' : $name,
                $settings->enabledTaxonomies
            ),
        ];

        foreach ($types as $type => $names) {
            register_rest_field($names, self::LANGUAGE, [
                'get_callback' => fn (array $object): string
                    // WordPress has already loaded the meta of a whole list.
                    => $this->adapter->getLanguage($type, (int) $object['id'])
                        ?? (string) $this->content->getLanguage($type, (int) $object['id']),
                'update_callback' => fn (string $code, object $object): bool|\WP_Error => $this->attempt(
                    fn () => $this->content->setLanguage($type, self::id($object), $code)
                ),
                'schema' => [
                    'description' => __('Language of the content.', 'versolect'),
                    'type' => 'string',
                    'context' => ['view', 'edit'],
                ] + ($codes === [] ? [] : ['enum' => $codes]),
            ]);
            register_rest_field($names, self::TRANSLATIONS, [
                'get_callback' => fn (array $object): object
                    => (object) $this->translations($type, (int) $object['id']),
                'update_callback' => fn (array $ids, object $object): bool|\WP_Error => $this->attempt(
                    fn () => $this->link($type, self::id($object), array_map('intval', $ids))
                ),
                'schema' => [
                    'description' => __(
                        'IDs of all translations by language. Languages that are left out stay as they are; 0 removes a link.',
                        'versolect'
                    ),
                    'type' => 'object',
                    'context' => ['view', 'edit'],
                    'properties' => array_fill_keys($codes, ['type' => 'integer', 'minimum' => 0]),
                    'additionalProperties' => false,
                ],
            ]);
        }
    }

    /**
     * @param array<mixed> $posts
     * @return array<mixed>
     */
    public function prime(array $posts, \WP_Query $query): array
    {
        if (array_intersect((array) $query->get('post_type'), $this->settings->get()->enabledPostTypes) !== []) {
            $this->repository->prime('post', array_column($posts, 'ID'));
        }

        return $posts;
    }

    /**
     * @param array<mixed>|mixed $terms Terms, or whatever else was asked for.
     * @param array<mixed>|null  $taxonomies
     */
    public function primeTerms(mixed $terms, ?array $taxonomies): mixed
    {
        if (
            is_array($terms)
            && reset($terms) instanceof \WP_Term
            && array_intersect((array) $taxonomies, $this->settings->get()->enabledTaxonomies) !== []
        ) {
            $this->repository->prime('term', array_column($terms, 'term_id'));
        }

        return $terms;
    }

    public function before(mixed $response, mixed $handler, \WP_REST_Request $request): mixed
    {
        $code = $request->get_method() === 'POST' ? $request[self::LANGUAGE] : null;
        $this->newContent->push(is_string($code) ? $this->languages->findByCode($code)?->code : null);

        return $response;
    }

    public function after(mixed $response): mixed
    {
        $this->newContent->pop();

        return $response;
    }

    /**
     * @return array<string, int>
     */
    private function translations(string $type, int $id): array
    {
        $ids = array_map(
            static fn (array $member): int => $member['objectId'],
            $this->content->getTranslations($type, $id)
        );

        return $type === 'term' ? $ids : array_filter(
            $ids,
            static fn (int $id): bool => is_post_publicly_viewable($id) || current_user_can('read_post', $id)
        );
    }

    /**
     * @param array<string, int> $ids
     */
    private function link(string $type, int $id, array $ids): void
    {
        foreach ($ids as $code => $target) {
            $members = $this->content->getTranslations($type, $id);
            $current = $members[$code]['objectId'] ?? 0;

            if ($current === $target) {
                continue;
            }

            foreach (array_filter([$current, $target]) as $changed) {
                if (!$this->access->canEdit($type, $changed)) {
                    DomainException::raise(
                        /* translators: %d: ID of a post or term */
                        __('You are not allowed to change #%d.', 'versolect'),
                        $changed
                    );
                }
            }

            if ($current === $id || $target === $id) {
                DomainException::raise(__('This is the language of another translation.', 'versolect'));
            }

            if ($target !== 0 && count($members) === 1) {
                // A new translation joins the others.
                $this->content->link($type, $target, $id, (string) $this->content->getLanguage($type, $id));

                if ($this->content->getLanguage($type, $target) !== $code) {
                    $this->content->setLanguage($type, $target, $code);
                }

                continue;
            }

            if ($current !== 0) {
                $this->content->unlink($type, $current);
            }

            if ($target !== 0) {
                $this->content->link($type, $id, $target, $code);
            }
        }
    }

    private function attempt(callable $change): bool|\WP_Error
    {
        try {
            $change();

            return true;
        } catch (DomainException $e) {
            return new \WP_Error('versolect_invalid', $e->getMessage(), ['status' => 422]);
        }
    }

    private static function id(object $object): int
    {
        return (int) ($object instanceof \WP_Term ? $object->term_id : ($object->ID ?? 0));
    }
}
