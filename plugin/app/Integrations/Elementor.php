<?php

declare(strict_types=1);

namespace Versolect\Integrations;

use Versolect\Content\Exchange\MoreTexts;
use Versolect\Content\Exchange\TextProviderInterface;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Elementor keeps a page as JSON in one custom field. Its texts are offered for
 * translation one by one; the layout is copied and stays independent.
 */
final class Elementor implements IntegrationInterface, TextProviderInterface
{
    private const DATA = '_elementor_data';
    /** Files and caches that belong to one page. */
    private const GENERATED = [
        '_elementor_css', '_elementor_element_cache', '_elementor_page_assets', '_elementor_inline_svg',
        '_elementor_controls_usage', '_elementor_markdown_cache', '_elementor_screenshot', '_elementor_screenshot_failed',
        'elementor-interactions-cache', '_elementor_used_global_class', '_elementor_used_global_class_preview',
        '_elementor_global_class_usage_indexed', '_elementor_global_class_usage_indexed_preview',
    ];
    /** Controls that take text and settings that do not contain words. */
    private const TEXT_CONTROLS = ['text', 'textarea', 'wysiwyg'];
    private const TECHNICAL = '/^_|(^|_)(id|ids|class|classes|css|anchor|shortcode|slug|query|key|tag|size|width|height|url'
        . '|attributes|video|embed|address|latitude|longitude|username|email|zoom)$/D';
    /** Types of values in the atomic widgets of Elementor 4. */
    private const ATOMIC_TEXTS = ['escaped-html', 'html', 'html-v2', 'html-v3'];

    /** @var array<string, array<string, string|array<string, string>>> */
    private array $fields = [];

    public function __construct(private References $references, private MoreTexts $texts, private Router $router)
    {
    }

    public function name(): string
    {
        return 'Elementor';
    }

    public function version(): ?string
    {
        return defined('ELEMENTOR_VERSION') ? (string) constant('ELEMENTOR_VERSION') : null;
    }

    public function requires(): string
    {
        return '3.20';
    }

    public function register(WordPressContextInterface $wp): void
    {
        $this->texts->add('elementor', $this);
        $wp->addFilter('versolect_sync_meta', static fn (bool $isIncluded, string $key): bool
            => $isIncluded && !in_array($key, self::GENERATED, true), 10, 2);
        $wp->addFilter('versolect_sync_meta_value', [$this, 'translateReferences'], 10, 3);
        $wp->addAction('versolect_synced', function (string $type, int $sourceId, int $targetId): void {
            if ($type === 'post' && $this->data($targetId) !== []) {
                $this->refresh($targetId);
            }
        }, 10, 3);
        // Headers, footers and templates that exist in the language of the page.
        $wp->addFilter('elementor/theme/get_location_templates/template_id', fn (mixed $id): mixed
            => $this->router->isFrontend() ? $this->references->ids('post', $id, $this->router->current()) : $id);
        $wp->addFilter('elementor/frontend/builder_content_data', fn (mixed $data): mixed
            => is_array($data) && $this->router->isFrontend() && str_contains((string) wp_json_encode($data), '"template_id"')
                ? $this->mapTemplates($data, $this->router->current())
                : $data);
    }

    public function read(string $objectType, int $id): array
    {
        $texts = [];

        if ($objectType === 'post') {
            $this->map($this->data($id), static function (string $text, string $name, string $note) use (&$texts): string {
                $texts[$name] = ['text' => $text, 'note' => $note];

                return $text;
            });
        }

        return $texts;
    }

    public function write(string $objectType, int $sourceId, int $id, array $texts): void
    {
        $data = $this->data($id) ?: $this->data($sourceId);
        $new = $this->map($data, static fn (string $text, string $name): string => $texts[$name] ?? $text);

        if ($new !== $this->data($id)) {
            update_metadata('post', $id, self::DATA, wp_slash((string) wp_json_encode($new)));
            $this->refresh($id);
        }
    }

    public function replaces(string $objectType, int $id): array
    {
        // Elementor stores its texts there a second time, for searches.
        return $objectType === 'post' && $this->data($id) !== [] ? ['content'] : [];
    }

    public function translateReferences(mixed $value, string $key, string $language): mixed
    {
        $data = $key === self::DATA && is_string($value) ? json_decode($value, true) : null;

        return is_array($data) ? (string) wp_json_encode($this->mapReferences($data, $language)) : $value;
    }

    /**
     * Elements and their settings with every link and id in another language.
     *
     * @param array<int|string, mixed> $data
     * @return array<int|string, mixed>
     */
    private function mapReferences(array $data, string $language): array
    {
        $type = $data['$$type'] ?? null;

        if ($type === 'url' && is_string($data['value'] ?? null)) {
            $data['value'] = $this->references->link($data['value'], $language);
        } elseif ($type === 'query' && isset($data['value']['id']['value'])) {
            $data['value']['id']['value'] = $this->references->ids('post', $data['value']['id']['value'], $language);
        } elseif ($type === null && is_string($data['url'] ?? null) && !array_key_exists('id', $data)) {
            // Images have an id as well; their address is that of a file.
            $data['url'] = $this->references->link($data['url'], $language);
        }

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->mapReferences($value, $language);
            } elseif ($key === 'template_id') {
                $data[$key] = $this->references->ids('post', $value, $language);
            } elseif ($key === 'editor' && is_string($value)) {
                $data[$key] = $this->references->html($value, $language);
            }
        }

        return $data;
    }

    /**
     * @param array<int|string, mixed> $data
     * @return array<int|string, mixed>
     */
    private function mapTemplates(array $data, string $language): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->mapTemplates($value, $language);
            } elseif ($key === 'template_id') {
                $data[$key] = $this->references->ids('post', $value, $language);
            }
        }

        return $data;
    }

    /**
     * @param array<int|string, mixed>                 $elements
     * @param callable(string, string, string): string $map Receives text, name and note.
     * @return array<int|string, mixed>
     */
    private function map(array $elements, callable $map): array
    {
        foreach ($elements as $i => $element) {
            if (!is_array($element)) {
                continue;
            }

            $id = (string) ($element['id'] ?? $i);
            $widget = (string) ($element['widgetType'] ?? $element['elType'] ?? '');
            $settings = is_array($element['settings'] ?? null) ? $element['settings'] : [];

            foreach ($settings as $name => $value) {
                $settings[$name] = is_array($value) && isset($value['$$type'])
                    ? self::mapAtomic($value, static fn (string $text): string => $map($text, "{$id}.{$name}", $widget))
                    : $this->mapControl($widget, (string) $name, $value, $settings, $id, $map);
            }

            if ($settings !== []) {
                $elements[$i]['settings'] = $settings;
            }

            if (!empty($element['elements']) && is_array($element['elements'])) {
                $elements[$i]['elements'] = $this->map($element['elements'], $map);
            }
        }

        return $elements;
    }

    /**
     * @param array<string, mixed>                     $settings
     * @param callable(string, string, string): string $map
     */
    private function mapControl(
        string $widget,
        string $name,
        mixed $value,
        array $settings,
        string $id,
        callable $map
    ): mixed {
        $field = $this->fieldsOf($widget)[$name] ?? null;

        // A dynamic value comes from somewhere else when the page is shown.
        if ($field === null || !empty($settings['__dynamic__'][$name])) {
            return $value;
        }

        if (is_string($field)) {
            return is_string($value) && self::hasWords($value) ? $map($value, "{$id}.{$name}", $field) : $value;
        }

        foreach (is_array($value) ? $value : [] as $i => $row) {
            foreach (is_array($row) ? array_intersect_key($field, $row) : [] as $key => $label) {
                if (is_string($row[$key]) && self::hasWords($row[$key]) && empty($row['__dynamic__'][$key])) {
                    $value[$i][$key] = $map($row[$key], "{$id}.{$name}." . ($row['_id'] ?? $i) . ".{$key}", $label);
                }
            }
        }

        return $value;
    }

    /**
     * @param array<string, mixed>     $value
     * @param callable(string): string $map
     * @return array<string, mixed>
     */
    private static function mapAtomic(array $value, callable $map): array
    {
        if (!in_array($value['$$type'], self::ATOMIC_TEXTS, true)) {
            return $value;
        }

        if (is_string($value['value'] ?? null)) {
            $value['value'] = trim($value['value']) === '' ? $value['value'] : $map($value['value']);
        } elseif (is_string($value['value']['content']['value'] ?? null) && trim($value['value']['content']['value']) !== '') {
            $text = $value['value']['content']['value'];
            $value['value']['content']['value'] = $map($text);

            if ($value['value']['content']['value'] !== $text) {
                // A list of the tags in the old text. Elementor builds it again.
                $value['value']['children'] = [];
            }
        }

        return $value;
    }

    /**
     * Settings of a widget that contain text. Elementor knows them from the
     * kind of control that edits them, for widgets of other plugins as well.
     *
     * @return array<string, string|array<string, string>> Name => label, or the fields of a list.
     */
    private function fieldsOf(string $widget): array
    {
        if (!isset($this->fields[$widget])) {
            $type = class_exists(\Elementor\Plugin::class) && isset(\Elementor\Plugin::$instance->widgets_manager)
                ? \Elementor\Plugin::$instance->widgets_manager->get_widget_types($widget)
                : null;
            $controls = is_object($type) ? $type->get_controls() : [];
            $this->fields[$widget] = (array) apply_filters(
                'versolect_elementor_fields',
                self::textControls($controls),
                $widget
            );
        }

        return $this->fields[$widget];
    }

    /**
     * @param array<int|string, mixed> $controls
     * @return array<string, string|array<string, string>>
     */
    private static function textControls(array $controls): array
    {
        $fields = [];

        foreach ($controls as $name => $control) {
            $name = (string) ($control['name'] ?? $name);

            if (($control['type'] ?? '') === 'repeater') {
                $fields[$name] = array_filter(self::textControls((array) ($control['fields'] ?? [])), 'is_string');
            } elseif (
                in_array($control['type'] ?? '', self::TEXT_CONTROLS, true)
                && ($control['tab'] ?? 'content') === 'content'
                && preg_match(self::TECHNICAL, $name) !== 1
            ) {
                $fields[$name] = (string) ($control['label'] ?? '') ?: $name;
            }
        }

        return array_filter($fields);
    }

    private static function hasWords(string $value): bool
    {
        return preg_match('/\p{L}/u', wp_strip_all_tags($value)) === 1;
    }

    /**
     * @return array<int|string, mixed>
     */
    private function data(int $id): array
    {
        $data = get_metadata('post', $id, self::DATA, true);
        $data = is_string($data) && $data !== '' ? json_decode($data, true) : $data;

        return is_array($data) ? $data : [];
    }

    /**
     * Let Elementor build everything again that it derives from the elements.
     */
    private function refresh(int $id): void
    {
        foreach (self::GENERATED as $key) {
            delete_metadata('post', $id, $key);
        }

        if (class_exists(\Elementor\Plugin::class) && isset(\Elementor\Plugin::$instance->db)) {
            \Elementor\Plugin::$instance->db->save_plain_text($id);
        }
    }
}
