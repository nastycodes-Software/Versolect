<?php

declare(strict_types=1);

namespace Versolect\Integrations;

use Versolect\Domains\Routing\Services\Router;
use Versolect\Domains\Strings\Entities\TranslatableString;
use Versolect\Domains\Strings\Services\StringManager;
use Versolect\Domains\Strings\Services\StringRegistry;
use Versolect\Domains\Translation\Services\ContentTranslationService;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Advanced Custom Fields and Secure Custom Fields. ACF stores the key of a
 * field next to each value ("_title" => "field_1a2b" for "title"), also inside
 * of groups and repeaters, so the type of every value is known.
 */
final class AdvancedCustomFields implements IntegrationInterface
{
    private const SETTING = 'versolect';
    /** Where the text is, by type of field; "" is the value itself. */
    private const TEXTS = ['text' => '', 'textarea' => '', 'wysiwyg' => '', 'link' => 'title'];
    private const CONTEXT = 'ACF';

    public function __construct(
        private References $references,
        private ContentTranslationService $content,
        private StringManager $strings,
        private StringRegistry $registry,
        private Router $router
    ) {
    }

    public function name(): string
    {
        return 'Advanced Custom Fields';
    }

    public function version(): ?string
    {
        return defined('ACF_VERSION') ? (string) constant('ACF_VERSION') : null;
    }

    public function requires(): string
    {
        return '6.0';
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addFilter('versolect_translatable_meta', [$this, 'texts'], 10, 3);
        $wp->addFilter('versolect_sync_meta', [$this, 'isSynced'], 10, 5);
        $wp->addFilter('versolect_sync_meta_value', [$this, 'translateValue'], 10, 6);
        $wp->addFilter('versolect_translatable_block_attributes', [$this, 'blockTexts'], 10, 3);
        $wp->addFilter('acf/location/match_rule', [$this, 'matchLocation'], 10, 3);
        $wp->addFilter('acf/load_value', [$this, 'translateOption'], 20, 3);
        $wp->addAction('versolect_register_strings', [$this, 'collectOptions']);
        $wp->addAction('acf/render_field_settings', [$this, 'renderSetting'], 20);
    }

    /**
     * @param array<int, mixed> $keys
     * @return array<int, mixed>
     */
    public function texts(array $keys, string $objectType, int $objectId = 0): array
    {
        foreach ($objectId > 0 ? array_keys((array) get_metadata($objectType, $objectId)) : [] as $key) {
            $field = $this->field($objectType, $objectId, (string) $key);
            $path = $field === null ? null : self::textPath($field);

            if ($path !== null) {
                $keys[] = $path === '' ? $key : "{$key}.{$path}";
            }
        }

        return $keys;
    }

    public function isSynced(bool $isIncluded, string $key, string $type, bool $withText, int $id = 0): bool
    {
        if ($id === 0) {
            return $isIncluded;
        }

        if (str_starts_with($key, '_') && $this->fieldKey($type, $id, $key) !== null) {
            // The key of a field is the same in every language.
            return true;
        }

        $field = $this->field($type, $id, $key);

        return $field === null ? $isIncluded : match (self::preference($field)) {
            'copy' => true,
            'translate', 'copy_once' => $withText,
            'ignore' => false,
            default => $isIncluded,
        };
    }

    public function translateValue(
        mixed $value,
        string $key,
        string $language,
        int $sourceId,
        int $targetId,
        string $type = 'post'
    ): mixed {
        $field = $this->field($type, $sourceId, $key);

        return $field === null ? $value : match ($field['type']) {
            'post_object', 'relationship' => $this->references->ids('post', $value, $language),
            'taxonomy' => $this->references->ids('term', $value, $language),
            'page_link' => $this->pageLinks($value, $language),
            'wysiwyg' => is_string($value) ? $this->references->html($value, $language) : $value,
            'link' => is_array($value) && is_string($value['url'] ?? null)
                ? ['url' => $this->references->link($value['url'], $language)] + $value
                : $value,
            default => $value,
        };
    }

    /**
     * Fields of ACF blocks are attributes: {"data": {"title": "…", "_title": "field_…"}}.
     *
     * @param array<int, mixed>    $paths
     * @param array<string, mixed> $attributes
     * @return array<int, mixed>
     */
    public function blockTexts(array $paths, string $block, array $attributes): array
    {
        $data = $attributes['data'] ?? null;

        foreach (is_array($data) ? $data : [] as $name => $value) {
            $key = $data["_{$name}"] ?? null;
            $field = is_string($key) && str_starts_with($key, 'field_') ? self::definition($key) : null;
            $path = $field === null ? null : self::textPath($field);

            if ($path !== null) {
                $paths[] = rtrim("data.{$name}.{$path}", '.');
            }
        }

        return $paths;
    }

    /**
     * Fields for one page belong to its translations too.
     *
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $screen
     */
    public function matchLocation(mixed $isMatch, array $rule, array $screen): mixed
    {
        $id = (int) ($screen['post_id'] ?? 0);

        if (!in_array($rule['param'] ?? '', ['page', 'post'], true) || $id === 0) {
            return $isMatch;
        }

        $ids = array_column($this->content->getTranslations('post', $id), 'objectId');
        $isMeant = in_array((int) ($rule['value'] ?? 0), $ids, true);

        return match (true) {
            !$isMeant => $isMatch,
            ($rule['operator'] ?? '') === '!=' => false,
            default => true,
        };
    }

    /**
     * @param array<string, mixed> $field
     */
    public function translateOption(mixed $value, mixed $postId, array $field): mixed
    {
        $path = self::isOption($postId) && $this->router->isFrontend() ? self::textPath($field) : null;
        $name = $postId . '.' . ($field['name'] ?? '');

        return match (true) {
            $path === null => $value,
            $path === '' => is_string($value) ? $this->strings->translate($value, self::CONTEXT, $name) : $value,
            is_array($value) && is_string($value[$path] ?? null) => [
                $path => $this->strings->translate($value[$path], self::CONTEXT, $name),
            ] + $value,
            default => $value,
        };
    }

    public function collectOptions(): void
    {
        global $wpdb;

        $pages = function_exists('acf_get_options_pages') ? acf_get_options_pages() : [];

        foreach (array_unique(array_column(is_array($pages) ? $pages : [], 'post_id')) as $postId) {
            $prefix = "{$postId}_";
            // WordPress cannot search options by the start of their name.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT value.option_name AS name, value.option_value AS value, ref.option_value AS field
                 FROM {$wpdb->options} ref
                 JOIN {$wpdb->options} value ON value.option_name = SUBSTRING(ref.option_name, 2)
                 WHERE ref.option_name LIKE %s AND ref.option_value LIKE %s",
                $wpdb->esc_like("_{$prefix}") . '%',
                $wpdb->esc_like('field_') . '%'
            ));

            foreach ($rows as $row) {
                $field = self::definition((string) $row->field);
                $path = $field === null ? null : self::textPath($field);
                $value = maybe_unserialize($row->value);
                $text = $path === '' ? $value : (is_array($value) ? $value[(string) $path] ?? null : null);

                if ($path !== null && is_string($text)) {
                    $this->registry->add(new TranslatableString(
                        self::CONTEXT,
                        $postId . '.' . substr((string) $row->name, strlen($prefix)),
                        $text,
                        ($field['type'] ?? '') !== 'text' && $path === ''
                    ));
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $field
     */
    public function renderSetting(array $field): void
    {
        if (function_exists('acf_render_field_setting')) {
            acf_render_field_setting($field, [
                'label' => __('Translation', 'versolect'),
                'instructions' => __('What happens to this field in other languages.', 'versolect'),
                'type' => 'select',
                'name' => self::SETTING,
                'choices' => [
                    '' => __('Automatic', 'versolect'),
                    'translate' => __('Translate', 'versolect'),
                    'copy' => __('Keep identical', 'versolect'),
                    'copy_once' => __('Copy once', 'versolect'),
                    'ignore' => __('Do not copy', 'versolect'),
                ],
            ]);
        }
    }

    private function pageLinks(mixed $value, string $language): mixed
    {
        $map = fn (mixed $link): mixed => is_string($link) && !is_numeric($link)
            ? $this->references->link($link, $language)
            : $this->references->ids('post', $link, $language);

        return is_array($value) ? array_map($map, $value) : $map($value);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function field(string $type, int $id, string $name): ?array
    {
        $key = str_starts_with($name, '_') ? null : $this->fieldKey($type, $id, "_{$name}");

        return $key === null ? null : self::definition($key);
    }

    private function fieldKey(string $type, int $id, string $reference): ?string
    {
        $key = get_metadata($type, $id, $reference, true);

        return is_string($key) && str_starts_with($key, 'field_') ? $key : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function definition(string $key): ?array
    {
        $field = function_exists('acf_get_field') ? acf_get_field($key) : null;

        return is_array($field) && isset($field['type']) ? $field : null;
    }

    /**
     * Where the field has text for translators, or null.
     *
     * @param array<string, mixed> $field
     */
    private static function textPath(array $field): ?string
    {
        return self::preference($field) === 'translate' ? self::TEXTS[$field['type']] ?? '' : null;
    }

    /**
     * @param array<string, mixed> $field
     */
    private static function preference(array $field): string
    {
        $setting = (string) ($field[self::SETTING] ?? '');

        return $setting === '' && isset(self::TEXTS[$field['type'] ?? '']) ? 'translate' : $setting;
    }

    private static function isOption(mixed $postId): bool
    {
        return is_string($postId) && !is_numeric($postId)
            && preg_match('/^(post|term|user|comment|block|widget|menu|menu_item|attachment)_/', $postId) !== 1
            && !(preg_match('/^(.+)_\d+$/D', $postId, $match) === 1 && taxonomy_exists($match[1]));
    }
}
