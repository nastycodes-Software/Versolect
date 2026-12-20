# Menus

How to build menus for several languages in code: classic menus, the navigation block, and the
language switcher as part of either. The examples use the languages `en` (default) and `de`, and
the prefix `mytheme_`. They run as part of the integration tests (`MenuGuideTest`).

- [Choose an approach](#choose-an-approach)
- [One menu for all languages](#one-menu-for-all-languages)
- [Labels of custom links](#labels-of-custom-links)
- [One menu per language](#one-menu-per-language)
- [Language switcher in a menu](#language-switcher-in-a-menu)
- [Navigation block](#navigation-block)
- [Own markup](#own-markup)
- [When something does not work](#when-something-does-not-work)

To add a page to the admin interface of Versolect instead, see
[DEVELOPMENT.md](DEVELOPMENT.md#add-a-page-to-the-interface).

## Choose an approach

| You want | Use |
|----------|-----|
| The same structure in every language | [One menu](#one-menu-for-all-languages). Links lead to the translations by themselves |
| Other entries, or another order, in one language | [One menu per language](#one-menu-per-language) |
| A block theme | [The navigation block](#navigation-block), with one menu or one per language |

Start with one menu. A language can get its own at any time, without a change in the theme.

## One menu for all languages

A theme registers and shows a location as always. Nothing in it is specific to Versolect.

```php
add_action('after_setup_theme', static function (): void {
    register_nav_menus(['primary' => __('Main menu', 'mytheme')]);
});
```

```php
// header.php
wp_nav_menu(['theme_location' => 'primary', 'container' => 'nav', 'fallback_cb' => false]);
```

This helper creates a menu once and assigns it to a location:

```php
/**
 * @param list<array<string, mixed>> $items Arguments for wp_update_nav_menu_item().
 * @return int ID of the menu.
 */
function mytheme_create_menu(string $name, string $location, array $items): int
{
    $existing = wp_get_nav_menu_object($name);

    if ($existing) {
        return $existing->term_id;
    }

    $menu = wp_create_nav_menu($name);

    if (is_wp_error($menu)) {
        return 0;
    }

    foreach ($items as $item) {
        wp_update_nav_menu_item($menu, 0, $item + ['menu-item-status' => 'publish']);
    }

    $locations = get_nav_menu_locations();
    $locations[$location] = $menu;
    set_theme_mod('nav_menu_locations', $locations);

    return $menu;
}
```

Fill it with content in the **default language**:

```php
function mytheme_create_main_menu(): void
{
    $about = get_page_by_path('about');
    $news = get_category_by_slug('news');

    mytheme_create_menu('Main menu', 'primary', array_values(array_filter([
        [
            'menu-item-type' => 'custom',
            'menu-item-title' => 'Home',
            'menu-item-url' => home_url('/'),
        ],
        $about === null ? null : [
            'menu-item-type' => 'post_type',
            'menu-item-object' => 'page',
            'menu-item-object-id' => $about->ID,
        ],
        $news === false ? null : [
            'menu-item-type' => 'taxonomy',
            'menu-item-object' => 'category',
            'menu-item-object-id' => $news->term_id,
        ],
    ])));
}

add_action('after_switch_theme', 'mytheme_create_main_menu');
```

Create menus on an event such as `after_switch_theme`, on the activation of a plugin, or with
WP-CLI, never on every request.

What a visitor of `/de/` gets:

| Item | On German pages |
|------|-----------------|
| Post, page, or term with a published translation | Address and **title** of the translation. A label written for the original is not used |
| The same without a translation, or with a draft | The original |
| Custom link to the home page (`/` or `home_url('/')`) | `/de/`, with the label unchanged |
| Any other custom link | Unchanged |

`current-menu-item` and its relatives are set for the translated page.

**Submenus.** `wp_update_nav_menu_item()` returns the ID of the item. Give it to the children:

```php
function mytheme_add_submenu(int $menu, int $pageId): void
{
    $parent = wp_update_nav_menu_item($menu, 0, [
        'menu-item-type' => 'custom',
        'menu-item-title' => 'Company',
        'menu-item-url' => '#',
        'menu-item-status' => 'publish',
    ]);

    wp_update_nav_menu_item($menu, 0, [
        'menu-item-type' => 'post_type',
        'menu-item-object' => 'page',
        'menu-item-object-id' => $pageId,
        'menu-item-parent-id' => $parent,
        'menu-item-status' => 'publish',
    ]);
}
```

## Labels of custom links

A custom link has no translation it could take its label from. Offer the labels as strings, and
translate them when the menu is shown. They then appear under **Languages → Site texts**, in
XLIFF files, and in `wp versolect string list`.

```php
function mytheme_register_menu_labels(): void
{
    foreach (wp_get_nav_menus() as $menu) {
        foreach (wp_get_nav_menu_items($menu) ?: [] as $item) {
            if ($item->type === 'custom') {
                versolect_register_string('Menu', "label-{$item->ID}", $item->title);
            }
        }
    }
}

function mytheme_translate_menu_label(string $title, object $item): string
{
    return $item->type === 'custom' && function_exists('versolect_translate')
        ? versolect_translate($title, 'Menu', "label-{$item->ID}")
        : $title;
}

// Runs only when somebody asks for the list of strings, not for visitors.
add_action('versolect_register_strings', 'mytheme_register_menu_labels');
add_filter('nav_menu_item_title', 'mytheme_translate_menu_label', 10, 2);
```

## One menu per language

Every location exists once more for each further language. Its name is the name of the location,
three underscores, and the code of the language: `primary___de`. Assign a menu to it, and it
replaces the one of `primary` on German pages. Languages without a menu of their own keep using
`primary`.

```php
function mytheme_create_menus_per_language(int $aboutId, int $germanJobsId): void
{
    mytheme_create_menu('Main menu', 'primary', [
        ['menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $aboutId],
    ]);

    mytheme_create_menu('Hauptmenü', 'primary___de', [
        // Also here the original is enough: the link leads to its translation.
        ['menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $aboutId],
        // Exists in German only.
        ['menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $germanJobsId],
    ]);
}
```

The template stays the same: `wp_nav_menu(['theme_location' => 'primary'])`. Do not register
the additional locations yourself. Editors find them under Appearance → Menus as
"Main menu (Deutsch)".

## Language switcher in a menu

An item with the address `#versolect-switcher` becomes one item per language:

```php
function mytheme_add_switcher(int $menu, int $parentItem = 0): void
{
    wp_update_nav_menu_item($menu, 0, [
        'menu-item-type' => 'custom',
        'menu-item-title' => 'Languages',
        'menu-item-url' => '#versolect-switcher',
        'menu-item-parent-id' => $parentItem,
        'menu-item-status' => 'publish',
    ]);
}
```

With a parent item the languages form its submenu. Each item has the class `versolect-menu-item`,
the current one also `current-menu-item`. A language without a translation of the page leads to
its home page.

Outside of menus use the block, the shortcode or the function, see
[PHP-API.md](PHP-API.md#language-switcher).

## Navigation block

Block themes store a menu as a post of the type `wp_navigation`. Links to posts and terms lead to
the translations here, too, if they name their object. The label is replaced as well:

```html
<!-- wp:navigation-link {"kind":"post-type","type":"page","id":12,"label":"About","url":"/about/"} /-->
<!-- wp:navigation-link {"kind":"taxonomy","type":"category","id":3,"label":"News","url":"/category/news/"} /-->
<!-- wp:navigation-link {"kind":"custom","label":"Home","url":"/"} /-->
<!-- wp:versolect/language-switcher {"variant":"dropdown"} /-->
```

Without an `id` a link is a custom link and stays as it is, except for the one to the home page.

For **one menu per language**, make the type translatable. An administrator can do it under
Languages → Settings, or `wp versolect setting set enabledPostTypes post,page,wp_navigation`. A theme that
depends on it states it in a `wpml-config.xml` in its folder:

```xml
<wpml-config>
    <custom-types>
        <custom-type translate="1">wp_navigation</custom-type>
    </custom-types>
</wpml-config>
```

Then create the menus and connect them:

```php
function mytheme_create_navigation(): void
{
    $menus = [
        'en' => '<!-- wp:navigation-link {"kind":"custom","label":"Contact","url":"/contact/"} /-->',
        'de' => '<!-- wp:navigation-link {"kind":"custom","label":"Kontakt","url":"/de/kontakt/"} /-->',
    ];
    $ids = [];

    foreach ($menus as $language => $blocks) {
        $ids[$language] = versolect_in_language($language, static fn (): int => wp_insert_post([
            'post_type' => 'wp_navigation',
            'post_title' => "Main menu ({$language})",
            'post_status' => 'publish',
            'post_content' => wp_slash($blocks),
        ]));
    }

    versolect_link_translations($ids);
}
```

A template names the menu of any language, `<!-- wp:navigation {"ref":12} /-->`, and visitors see
that of their own. Without `ref` WordPress takes the newest menu; Versolect makes sure that it is
the newest one in the language of the page.

A header can also differ as a whole: the template part `header-de` replaces `header` on German
pages, see [PHP-API.md](PHP-API.md#templates-per-language).

## Own markup

`wp_get_nav_menu_items()` returns translated items as well, so menus with their own markup need
nothing special:

```php
function mytheme_menu_links(string $location): string
{
    $menu = get_nav_menu_locations()[$location] ?? 0;
    $html = '';

    foreach (wp_get_nav_menu_items($menu) ?: [] as $item) {
        $html .= sprintf('<a href="%s">%s</a>', esc_url($item->url), esc_html($item->title));
    }

    return $html;
}
```

Two differences to `wp_nav_menu()`: the filter `nav_menu_item_title` does not run, and the
switcher item is not expanded. Skip the item and print `versolect_switcher()` instead.

To change items after Versolect, use the filter `wp_get_nav_menu_items` with a priority above 20.

## When something does not work

| Observation | Reason |
|-------------|--------|
| An item leads to the original | The translation is a draft or does not exist, or the item is a custom link. `versolect_translations($id)` shows what is connected |
| The language of a code is ignored | Only pages for visitors have a language. In the admin, cron and WP-CLI use `versolect_with_language('de', $callback)` |
| `primary___de` has no effect | The code must be exactly that of the language, see `wp versolect language list` |
| Two navigation menus cannot be connected | `wp_navigation` is not enabled, or one of them already has other translations |
