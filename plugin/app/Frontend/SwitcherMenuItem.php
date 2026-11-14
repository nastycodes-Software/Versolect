<?php

declare(strict_types=1);

namespace Versolect\Frontend;

use Versolect\Infrastructure\WordPress\WordPressContextInterface;

/**
 * The language switcher as an item of classic menus. The menu stores one
 * custom link, which becomes one item per language on the front end.
 */
final class SwitcherMenuItem
{
    public const URL = '#versolect-switcher';

    public function __construct(private LanguageLinks $links, private Switcher $switcher)
    {
    }

    public function register(WordPressContextInterface $wp): void
    {
        $wp->addFilter('wp_nav_menu_objects', [$this, 'expand']);
        $wp->addAction('admin_head-nav-menus.php', [$this, 'registerMetaBox']);
    }

    /**
     * @param array<int, \WP_Post> $items
     * @return list<\WP_Post>
     */
    public function expand(array $items): array
    {
        $result = [];

        foreach ($items as $item) {
            if (($item->url ?? '') !== self::URL) {
                $result[] = $item;
                continue;
            }

            foreach ($this->links->all() as $index => $link) {
                // Unique, or the walker would treat the entries as one item.
                $id = -1 * ($item->ID * 100 + $index);
                $result[] = new \WP_Post((object) array_merge(get_object_vars($item), [
                    'ID' => $id,
                    'db_id' => $id,
                    'title' => $this->switcher->label($link['language'], true, true),
                    'url' => $link['url'],
                    'current' => $link['isCurrent'],
                    'classes' => [
                        ...($item->classes ?? []),
                        'versolect-menu-item',
                        ...($link['isCurrent'] ? ['current-menu-item'] : []),
                    ],
                ]));
            }
        }

        return $result;
    }

    public function registerMetaBox(): void
    {
        add_meta_box(
            'versolect-switcher',
            __('Language switcher', 'versolect'),
            [$this, 'renderMetaBox'],
            'nav-menus',
            'side'
        );
    }

    public function renderMetaBox(): void
    {
        ?>
        <div id="versolect-switcher-item" class="posttypediv">
            <div class="tabs-panel tabs-panel-active">
                <ul class="categorychecklist form-no-clear">
                    <li>
                        <label class="menu-item-title">
                            <input type="checkbox" class="menu-item-checkbox" name="menu-item[-1][menu-item-object-id]" value="-1">
                            <?php esc_html_e('Language switcher', 'versolect'); ?>
                        </label>
                        <input type="hidden" name="menu-item[-1][menu-item-type]" value="custom">
                        <input type="hidden" name="menu-item[-1][menu-item-title]"
                            value="<?php esc_attr_e('Language switcher', 'versolect'); ?>">
                        <input type="hidden" name="menu-item[-1][menu-item-url]" value="<?php echo esc_attr(self::URL); ?>">
                    </li>
                </ul>
            </div>
            <p class="button-controls">
                <span class="add-to-menu">
                    <input type="submit" class="button submit-add-to-menu right" name="add-versolect-switcher-item"
                        id="submit-versolect-switcher-item" value="<?php esc_attr_e('Add to Menu', 'versolect'); ?>">
                    <span class="spinner"></span>
                </span>
            </p>
        </div>
        <?php
    }
}
