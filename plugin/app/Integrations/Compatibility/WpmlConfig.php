<?php

declare(strict_types=1);

namespace Versolect\Integrations\Compatibility;

use Versolect\Content\OptionStrings;
use Versolect\Core\Plugin;
use Versolect\Domains\Settings\Services\SettingsManager;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Reads the wpml-config.xml files of plugins and themes. They state which types
 * are translated, which custom fields contain text and which options do.
 *
 * @phpstan-type Config array{
 *     meta: array<'post'|'term', array<string, string>>,
 *     metaPaths: list<string>,
 *     types: list<string>,
 *     taxonomies: list<string>,
 *     options: array<string, list<string>>,
 *     blocks: array<string, list<string>>
 * }
 */
final class WpmlConfig
{
    public const OPTION = 'versolect_wpml_config';
    private const FILE = 'wpml-config.xml';
    /** Options whose value is part of the rewrite rules, which exist only once. */
    private const IGNORED = ['rank-math-options-titles' => ['url_author_base']];
    private const EMPTY = [
        'meta' => ['post' => [], 'term' => []],
        'metaPaths' => [],
        'types' => [],
        'taxonomies' => [],
        'options' => [],
        'blocks' => [],
    ];

    /** @var Config */
    private array $config = self::EMPTY;

    public function __construct(private SettingsManager $settings, private OptionStrings $options)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $this->config = $this->load();
        $this->settings->require('post', $this->config['types']);
        $this->settings->require('term', $this->config['taxonomies']);
        // The code of an integration knows more than the file, so it comes later.
        $wp->addFilter('versolect_translatable_meta', [$this, 'translatable'], 5, 3);
        $wp->addFilter('versolect_sync_meta', [$this, 'sync'], 5, 4);
        $wp->addFilter('versolect_translatable_block_attributes', fn (array $paths, string $block): array => [
            ...$paths,
            ...$this->config['blocks'][$block] ?? [],
        ], 5, 2);

        foreach ($this->config['options'] as $option => $paths) {
            foreach (self::optionNames((string) $option) as $name) {
                $this->options->add($name, array_values(array_diff($paths, self::IGNORED[$name] ?? [])), $name);
            }
        }
    }

    /**
     * @param array<int, mixed> $keys
     * @return array<int, mixed>
     */
    public function translatable(array $keys, string $objectType, int $objectId = 0): array
    {
        $existing = null;

        foreach ($this->config['meta'][$objectType] ?? [] as $key => $action) {
            $key = (string) $key;

            if ($action !== 'translate') {
                continue;
            }

            if (!str_contains($key, '*')) {
                $keys[] = $key;
            } elseif ($objectId > 0) {
                $existing ??= array_keys((array) get_metadata($objectType, $objectId));
                $keys = [...$keys, ...array_filter(
                    array_map('strval', $existing),
                    static fn (string $name): bool => self::matches($key, $name)
                )];
            }
        }

        return $objectType === 'post' ? [...$keys, ...$this->config['metaPaths']] : $keys;
    }

    public function sync(bool $isIncluded, string $key, string $objectType, bool $withText): bool
    {
        $actions = $this->config['meta'][$objectType] ?? [];
        $action = $actions[$key] ?? null;

        foreach ($action === null ? $actions : [] as $pattern => $each) {
            if (str_contains((string) $pattern, '*') && self::matches((string) $pattern, $key)) {
                $action = $each;
            }
        }

        return match ($action) {
            'copy' => true,
            'translate', 'copy-once' => $withText,
            'ignore' => false,
            default => $isIncluded,
        };
    }

    /**
     * @return Config
     */
    public static function parse(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $root = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $config = self::EMPTY;

        if ($root === false) {
            return $config;
        }

        $fields = [
            'post' => ['custom-fields', 'custom-field'],
            'term' => ['custom-term-fields', 'custom-term-field'],
        ];

        foreach ($fields as $type => [$list, $item]) {
            foreach ($root->{$list}->{$item} ?? [] as $field) {
                $config['meta'][$type][trim((string) $field)] = str_replace('_', '-', strtolower((string) $field['action']));
            }
        }

        foreach (['types' => ['custom-types', 'custom-type'], 'taxonomies' => ['taxonomies', 'taxonomy']] as $key => [$list, $item]) {
            foreach ($root->{$list}->{$item} ?? [] as $type) {
                // 2 means: show the original if there is no translation.
                if (in_array((string) $type['translate'], ['1', '2'], true)) {
                    $config[$key][] = trim((string) $type);
                }
            }
        }

        foreach ($root->{'custom-fields-texts'}->key ?? [] as $key) {
            array_push($config['metaPaths'], ...self::paths($key));
        }

        foreach ($root->{'admin-texts'}->key ?? [] as $key) {
            $name = (string) $key['name'];

            foreach (self::paths($key) as $path) {
                $rest = $path === $name ? '' : substr($path, strlen($name) + 1);
                $config['options'][$name][] = $rest;

                if (!isset($key->key)) {
                    // Without details every text of the option is meant.
                    array_push($config['options'][$name], '*', '*.*');
                }
            }
        }

        foreach ($root->{'gutenberg-blocks'}->{'gutenberg-block'} ?? [] as $block) {
            foreach ((string) $block['translate'] === '1' ? $block->key ?? [] : [] as $key) {
                $name = (string) $block['type'];
                $config['blocks'][$name] = [...$config['blocks'][$name] ?? [], ...self::paths($key)];
            }
        }

        return $config;
    }

    /**
     * @return list<string> Paths to the innermost keys.
     */
    private static function paths(\SimpleXMLElement $key): array
    {
        $name = (string) $key['name'];
        $paths = [];

        foreach ($key->key as $child) {
            foreach (self::paths($child) as $path) {
                $paths[] = "{$name}.{$path}";
            }
        }

        return $name === '' ? [] : ($paths ?: [$name]);
    }

    /**
     * @return Config
     */
    private function load(): array
    {
        $files = array_filter(self::files(), 'is_readable');
        $state = md5(Plugin::version() . implode('|', array_map(
            static fn (string $file): string => $file . filemtime($file) . filesize($file),
            $files
        )));
        $stored = get_option(self::OPTION);

        if (is_array($stored) && ($stored['state'] ?? '') === $state) {
            return $stored['config'];
        }

        $config = self::EMPTY;

        foreach ($files as $file) {
            $config = self::merge($config, self::parse((string) file_get_contents($file)));
        }

        update_option(self::OPTION, ['state' => $state, 'config' => $config], true);

        return $config;
    }

    /**
     * Lists are added to each other, for keys the later file wins.
     *
     * @param Config $first
     * @param Config $second
     * @return Config
     */
    private static function merge(array $first, array $second): array
    {
        foreach (['metaPaths', 'types', 'taxonomies'] as $list) {
            $second[$list] = array_values(array_unique([...$first[$list], ...$second[$list]]));
        }

        foreach (['options', 'blocks'] as $map) {
            foreach ($first[$map] as $name => $paths) {
                $second[$map][$name] = array_values(array_unique([...$paths, ...$second[$map][$name] ?? []]));
            }
        }

        foreach (['post', 'term'] as $type) {
            $second['meta'][$type] += $first['meta'][$type];
        }

        return $second;
    }

    /**
     * @return array<string>
     */
    private static function files(): array
    {
        $plugins = [
            ...(array) get_option('active_plugins', []),
            ...array_keys((array) get_site_option('active_sitewide_plugins', [])),
        ];
        $files = array_map(
            static fn (mixed $plugin): string => WP_PLUGIN_DIR . '/' . dirname((string) $plugin) . '/' . self::FILE,
            array_filter($plugins, static fn (mixed $plugin): bool => str_contains((string) $plugin, '/'))
        );

        return (array) apply_filters('versolect_wpml_config_files', array_values(array_unique([
            ...$files,
            WPMU_PLUGIN_DIR . '/' . self::FILE,
            get_template_directory() . '/' . self::FILE,
            get_stylesheet_directory() . '/' . self::FILE,
            // For the site itself. It comes last, so it can correct the others.
            WP_CONTENT_DIR . '/versolect/' . self::FILE,
        ])));
    }

    /**
     * @return list<string>
     */
    private static function optionNames(string $name): array
    {
        return !str_contains($name, '*') ? [$name] : array_values(array_filter(
            array_map('strval', array_keys(wp_load_alloptions())),
            static fn (string $option): bool => self::matches($name, $option)
        ));
    }

    private static function matches(string $pattern, string $name): bool
    {
        return preg_match('~^' . str_replace('\*', '.*', preg_quote($pattern, '~')) . '$~D', $name) === 1;
    }
}
