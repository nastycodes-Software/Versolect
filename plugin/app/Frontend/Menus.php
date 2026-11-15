<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Content\BlockReferences;
use Versolect\Domains\Language\Services\LanguageManager;
use Versolect\Domains\Routing\Services\Router;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * Menus in the language of the page. One menu works for all languages, because
 * its links lead to the translations. A language can also have its own menu: a
 * classic one through its own location, a navigation block through a
 * translation of the menu.
 */
final class Menus
{
    private const SEPARATOR = '___';
    /** Blocks with references, apart from links inside a navigation. */
    private const BLOCKS = [
        'core/block', 'core/navigation', 'core/page-list', 'core/latest-posts', 'core/query', 'core/terms-query',
    ];

    public function __construct(
        private Router $router,
        private LanguageManager $languages,
        private BlockReferences $references
    ) {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addAction('init', [$this, 'registerLocations'], PHP_INT_MAX);
        $wp->addFilter('theme_mod_nav_menu_locations', [$this, 'locations']);
        $wp->addFilter('wp_get_nav_menu_items', [$this, 'items'], 20);
        $wp->addFilter('render_block_data', [$this, 'block']);
        $wp->addFilter('block_core_navigation_render_inner_blocks', [$this, 'navigation']);
    }

    /**
     * Offer every menu location once more for each further language.
     */
    public function registerLocations(): void
    {
        if (!is_admin()) {
            return;
        }

        $locations = [];

        foreach (get_registered_nav_menus() as $location => $name) {
            foreach ($this->languages->all() as $language) {
                if (!$language->isDefault) {
                    $locations[$location . self::SEPARATOR . $language->code] = "{$name} ({$language->nativeName})";
                }
            }
        }

        if ($locations !== []) {
            register_nav_menus($locations);
        }
    }

    public function locations(mixed $locations): mixed
    {
        if (!is_array($locations) || !$this->router->isFrontend()) {
            return $locations;
        }

        $suffix = self::SEPARATOR . $this->router->current();

        foreach ($locations as $location => $menu) {
            if (str_ends_with((string) $location, $suffix) && (int) $menu > 0) {
                $locations[substr((string) $location, 0, -strlen($suffix))] = $menu;
            }
        }

        return $locations;
    }

    /**
     * @param array<int, object> $items
     * @return array<int, object>
     */
    public function items(array $items): array
    {
        if (!$this->router->isFrontend()) {
            return $items;
        }

        $types = ['post_type' => 'post', 'taxonomy' => 'term'];
        $ids = ['post' => [], 'term' => []];

        foreach ($items as $item) {
            if (isset($types[$item->type ?? ''])) {
                $ids[$types[$item->type]][] = (int) $item->object_id;
            }
        }

        $translations = $this->references->find($ids, $this->router->current());

        foreach ($items as $i => $item) {
            $type = $types[$item->type ?? ''] ?? null;
            $target = $type === null ? null : ($translations[$type][(int) $item->object_id] ?? null);

            if ($type !== null && $target !== null && $target !== (int) $item->object_id) {
                ['url' => $url, 'label' => $label] = BlockReferences::describe($type, $target);
                $items[$i] = clone $item;
                $items[$i]->object_id = (string) $target;
                $items[$i]->url = $url;
                $items[$i]->title = $label;
            } elseif (($item->type ?? '') === 'custom' && $this->isHome((string) $item->url)) {
                $items[$i] = clone $item;
                $items[$i]->url = $this->router->home();
            }
        }

        return $items;
    }

    /**
     * Templates are shared by all languages, but the menus, patterns and
     * categories they name exist once per language.
     *
     * @param array<string, mixed> $block
     * @return array<string, mixed>
     */
    public function block(array $block): array
    {
        if (
            empty($block['attrs'])
            || !in_array($block['blockName'] ?? null, self::BLOCKS, true)
            || !$this->router->isFrontend()
        ) {
            return $block;
        }

        $translated = $this->references->translate(
            [['innerBlocks' => []] + $block],
            $this->router->current()
        );

        return ['attrs' => $translated[0]['attrs']] + $block;
    }

    public function navigation(mixed $blocks): mixed
    {
        if ($blocks instanceof \WP_Block_List && $this->router->isFrontend()) {
            $parsed = [];

            foreach ($blocks as $i => $block) {
                $parsed[$i] = $block->parsed_block;
            }

            $this->apply($blocks, $this->references->translate($parsed, $this->router->current()));
        }

        return $blocks;
    }

    /**
     * @param array<int, array<string, mixed>> $parsed
     */
    private function apply(\WP_Block_List $blocks, array $parsed): void
    {
        foreach ($blocks as $i => $block) {
            $data = $parsed[$i];

            if (($data['attrs']['kind'] ?? 'custom') === 'custom' && $this->isHome((string) ($data['attrs']['url'] ?? ''))) {
                $data['attrs']['url'] = $this->router->home();
            }

            if ($data !== $block->parsed_block) {
                $block->parsed_block = $data;
                // Computed from the parsed block when it is read next.
                unset($block->attributes);
            }

            if (count($block->inner_blocks) > 0) {
                $this->apply($block->inner_blocks, $data['innerBlocks'] ?? []);
            }
        }
    }

    private function isHome(string $url): bool
    {
        return $url === '/'
            || rtrim($url, '/') === rtrim($this->router->internal($this->router->home()), '/');
    }
}
