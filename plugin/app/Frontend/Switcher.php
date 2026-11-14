<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Core\Plugin;
use Versolect\Domains\Language\Entities\Language;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * The language switcher as block, shortcode and PHP function. It works without
 * JavaScript and loads its few styles only where it is used.
 */
final class Switcher
{
    public const BLOCK = 'versolect/language-switcher';
    public const VARIANTS = ['list', 'dropdown', 'floating'];

    private const DEFAULTS = [
        'variant' => 'list',
        'flags' => true,
        'names' => true,
        'hide_current' => false,
        'hide_untranslated' => false,
    ];
    private const STYLE = 'versolect-switcher';

    public function __construct(private LanguageLinks $links)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addAction('init', [$this, 'registerOutputs']);
        // Put the switcher into the list markup of the Navigation block.
        $wp->addFilter('block_core_navigation_listable_blocks', static fn (array $blocks): array => [
            ...$blocks,
            self::BLOCK,
        ]);
    }

    public function registerOutputs(): void
    {
        wp_register_style(self::STYLE, Plugin::url() . '/resources/assets/switcher.css', [], Plugin::version());
        wp_style_add_data(self::STYLE, 'path', Plugin::path() . '/resources/assets/switcher.css');

        add_shortcode('versolect_switcher', function (array|string $atts): string {
            $atts = shortcode_atts(self::DEFAULTS, (array) $atts, 'versolect_switcher');

            foreach (['flags', 'names', 'hide_current', 'hide_untranslated'] as $flag) {
                $atts[$flag] = wp_validate_boolean($atts[$flag]);
            }

            return $this->render($atts);
        });

        register_block_type(self::BLOCK, [
            'api_version' => 3,
            'title' => __('Language switcher', 'versolect'),
            'description' => __('Links to the current page in other languages.', 'versolect'),
            'category' => 'widgets',
            'icon' => 'translation',
            'textdomain' => 'versolect',
            'supports' => [
                'html' => false,
                'align' => true,
                'color' => ['link' => true],
                'spacing' => ['margin' => true, 'padding' => true],
                'typography' => ['fontSize' => true, 'lineHeight' => true],
            ],
            'attributes' => [
                'variant' => ['type' => 'string', 'enum' => self::VARIANTS, 'default' => 'list'],
                'showFlags' => ['type' => 'boolean', 'default' => true],
                'showNames' => ['type' => 'boolean', 'default' => true],
                'hideCurrent' => ['type' => 'boolean', 'default' => false],
                'hideUntranslated' => ['type' => 'boolean', 'default' => false],
            ],
            'style_handles' => [self::STYLE],
            'render_callback' => function (array $attributes): string {
                $html = $this->render([
                    'variant' => $attributes['variant'],
                    'flags' => $attributes['showFlags'],
                    'names' => $attributes['showNames'],
                    'hide_current' => $attributes['hideCurrent'],
                    'hide_untranslated' => $attributes['hideUntranslated'],
                ]);

                return $html === '' ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
            },
        ]);
    }

    /**
     * @param array<string, mixed> $args See DEFAULTS.
     */
    public function render(array $args = []): string
    {
        $args = array_merge(self::DEFAULTS, $args);
        $variant = in_array($args['variant'], self::VARIANTS, true) ? $args['variant'] : 'list';
        $current = null;
        $items = '';

        foreach ($this->links->all() as $link) {
            if ($link['isCurrent']) {
                $current = $link;
            }

            if (
                ($link['isCurrent'] && ($args['hide_current'] || $variant === 'dropdown'))
                || (!$link['isTranslated'] && !$link['isCurrent'] && $args['hide_untranslated'])
            ) {
                continue;
            }

            $items .= sprintf(
                '<li><a href="%1$s" lang="%2$s" hreflang="%2$s"%3$s>%4$s</a></li>',
                esc_url($link['url']),
                esc_attr($link['language']->code),
                $link['isCurrent'] ? ' aria-current="true"' : '',
                $this->label($link['language'], (bool) $args['flags'], (bool) $args['names'])
            );
        }

        if ($items === '') {
            return '';
        }

        wp_enqueue_style(self::STYLE);
        $list = "<ul>{$items}</ul>";

        if ($variant === 'dropdown' && $current !== null) {
            $list = sprintf(
                '<details><summary>%s</summary>%s</details>',
                $this->label($current['language'], (bool) $args['flags'], (bool) $args['names']),
                $list
            );
        }

        return sprintf(
            '<nav class="versolect-switcher is-%s" aria-label="%s">%s</nav>',
            esc_attr($variant),
            esc_attr__('Languages', 'versolect'),
            $list
        );
    }

    public function label(Language $language, bool $flag, bool $name): string
    {
        $flag = $flag && (string) $language->flag !== '';
        $html = $flag ? '<span aria-hidden="true">' . esc_html((string) $language->flag) . '</span>' : '';

        // A flag alone means nothing to a screen reader.
        return $html . sprintf(
            '<span%s%s>%s</span>',
            $flag && !$name ? ' class="screen-reader-text"' : '',
            $language->isRtl ? ' dir="rtl"' : '',
            esc_html($language->nativeName)
        );
    }
}
