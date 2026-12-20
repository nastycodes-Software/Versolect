# PHP API

For themes and plugins. The functions are defined in `plugin/app/functions.php` and available from
the action `plugins_loaded` on (priority 10). Everything else in `plugin/app` is internal and may change.

- [Functions](#functions): [Language of a page](#language-of-a-page), [Translations](#translations),
  [Create content](#create-content), [Strings](#strings)
- [Language switcher](#language-switcher)
- [Queries](#queries)
- [Make your content translatable](#make-your-content-translatable)
- [Templates per language](#templates-per-language)
- [Filters](#filters) and [actions](#actions)
- [Code for Polylang and WPML](#code-for-polylang-and-wpml)

If your code also runs without Versolect, check `function_exists('versolect_current_language')` first.
Menus have [a guide of their own](MENUS.md).

## Functions

`$type` is `post` for every post type, or `term` for every taxonomy.

### Language of a page

| Function | Result |
|----------|--------|
| `versolect_current_language()` | Code of the page's language, `null` in the admin, cron and WP-CLI |
| `versolect_languages()` | Enabled languages by code, with `locale`, `nativeName`, `isRtl`, `flag` and more |
| `versolect_alternates()` | Language code → URL of the current page |
| `versolect_with_language($language, $callback)` | Runs code as if the page was in this language: queries, links, strings and locale. `null` stands for all languages |

An e-mail in the language of a customer:

```php
function myplugin_notify(string $email, string $language): void
{
    versolect_with_language($language, static function () use ($email): void {
        wp_mail($email, __('Your order', 'myplugin'), get_permalink(12));
    });
}
```

### Translations

| Function | Result |
|----------|--------|
| `versolect_language_of($type, $id)` | Code of the language, or `null` |
| `versolect_translations($id, $type = 'post')` | Language code → ID, the object included |
| `versolect_translation($id, $language = null, $type = 'post')` | ID of one translation or `null`. The language is that of the page by default |
| `versolect_set_language($id, $language, $type = 'post')` | Gives existing content a language |
| `versolect_link_translations($ids, $type = 'post')` | Connects content: language code → ID. The first one is the original |

`versolect_translations()` also contains drafts. Check the status before you show a link:

```php
function mytheme_contact_url(): string
{
    $page = 12;
    $translation = versolect_translation($page);

    return (string) get_permalink(
        $translation !== null && get_post_status($translation) === 'publish' ? $translation : $page
    );
}
```

`versolect_set_language()`, `versolect_link_translations()` and `versolect_in_language()` throw an
`Versolect\Core\Exceptions\DomainException` if a rule is violated: an unknown language, a type
without languages, a language that is already taken. They do not check the rights of the user.

### Create content

| Function | Result |
|----------|--------|
| `versolect_in_language($language, $callback)` | Runs code that creates posts or terms; they have the language, and a slug that is free in it, from the start |

```php
/**
 * @return array<string, int>
 */
function myplugin_create_pages(): array
{
    $ids = [];

    foreach (['en' => 'Team', 'de' => 'Team'] as $language => $title) {
        // Both get the slug "team": /team/ and /de/team/.
        $ids[$language] = versolect_in_language($language, static fn (): int => wp_insert_post([
            'post_type' => 'page',
            'post_title' => $title,
            'post_status' => 'publish',
        ]));
    }

    versolect_link_translations($ids);

    return $ids;
}
```

Without `versolect_in_language()` new content gets the default language.

### Strings

Texts that are neither in a post nor in a term, for example a text in the settings of a theme.

| Function | Result |
|----------|--------|
| `versolect_register_string($context, $name, $value, $multiline = false)` | Offers a text for translation. Call it on the action `versolect_register_strings` or in every request |
| `versolect_translate($value, $context, $name, $language = null)` | Translation of a registered text, or the text itself |
| `versolect_translate_option($option, $paths = [''], $context = 'Options')` | Offers texts of an option for translation; `get_option()` then returns them in the language of the page |

```php
add_action('versolect_register_strings', static function (): void {
    versolect_register_string('My theme', 'footer', (string) get_theme_mod('footer_text'), true);
});

function mytheme_footer(): string
{
    return versolect_translate((string) get_theme_mod('footer_text'), 'My theme', 'footer');
}
```

For options there is a shorter way. The paths lead to texts inside of an array, `*` stands for
any key:

```php
add_action('plugins_loaded', static function (): void {
    versolect_translate_option('myplugin_settings', ['title', 'slides.*.caption'], 'My plugin');
});
```

Texts in the code itself belong into `__()` with a text domain, as always. Versolect switches the
locale, so the language files of WordPress are used.

## Language switcher

As block `versolect/language-switcher`, as shortcode, as [item of a menu](MENUS.md#language-switcher-in-a-menu),
or as a function:

```php
echo versolect_switcher(['variant' => 'dropdown', 'hide_untranslated' => true]);
```

| Argument | Block | Default | Meaning |
|----------|-------|---------|---------|
| `variant` | `variant` | `list` | `list`, `dropdown` or `floating` |
| `flags` | `showFlags` | `true` | Show flags |
| `names` | `showNames` | `true` | Show names. Without them screen readers still get them |
| `hide_current` | `hideCurrent` | `false` | Leave out the language of the page |
| `hide_untranslated` | `hideUntranslated` | `false` | Leave out languages without a translation instead of linking to their home page |

The shortcode has the arguments of the function: `[versolect_switcher variant="dropdown" flags="0"]`.
It works without JavaScript. For markup of your own, combine `versolect_languages()` and
`versolect_alternates()`:

```php
foreach (versolect_alternates() as $code => $url) {
    printf(
        '<a href="%s" hreflang="%s">%s</a>',
        esc_url($url),
        esc_attr($code),
        esc_html(versolect_languages()[$code]['nativeName'])
    );
}
```

## Queries

On pages for visitors `WP_Query`, `get_posts()` and `get_terms()` return content in the language of
the page. The argument `lang` changes that:

```php
$german = get_posts(['lang' => 'de']);
$all = get_posts(['lang' => '']);
```

In the admin, cron and WP-CLI all languages are returned unless `lang` is given.

## Make your content translatable

**Post types and taxonomies** are enabled by an administrator under Languages → Settings. A plugin
or theme that depends on it states it in a `wpml-config.xml` in its folder. The type is then always
enabled:

```xml
<wpml-config>
    <custom-types>
        <custom-type translate="1">book</custom-type>
    </custom-types>
    <taxonomies>
        <taxonomy translate="1">genre</taxonomy>
    </taxonomies>
    <custom-fields>
        <custom-field action="translate">subtitle</custom-field>
        <custom-field action="copy">isbn</custom-field>
        <custom-field action="ignore">views</custom-field>
    </custom-fields>
    <admin-texts>
        <key name="book_settings">
            <key name="shop_title"/>
        </key>
    </admin-texts>
    <gutenberg-blocks>
        <gutenberg-block type="book/quote" translate="1">
            <key name="author"/>
        </gutenberg-block>
    </gutenberg-blocks>
</wpml-config>
```

| Action of a custom field | Meaning |
|--------------------------|---------|
| `translate` | Contains text. Part of side-by-side translation, XLIFF files and AI |
| `copy` | The same in all languages, always |
| `copy-once` | Copied to a new translation, independent afterwards |
| `ignore` | Never copied |

**Custom fields in code**, for example if the names are only known at runtime:

```php
add_filter('versolect_translatable_meta', static function (array $keys, string $objectType): array {
    return $objectType === 'post' ? [...$keys, 'subtitle', 'slides.*.title'] : $keys;
}, 10, 2);

add_filter('versolect_sync_meta', static function (bool $isIncluded, string $key): bool {
    return $key === 'isbn' ? true : $isIncluded;
}, 10, 2);
```

**Fields that contain IDs.** Replace them when they are copied, so a translation refers to
translations:

```php
add_filter('versolect_sync_meta_value', static function (mixed $value, string $key, string $language): mixed {
    return $key === 'related_book' ? versolect_translation((int) $value, $language) ?? $value : $value;
}, 10, 3);
```

**Slugs of archives and permalinks**, such as `/book/` and `/de/buch/`, are the setting `slugs`:
`wp versolect setting set slugs '{"post:book": {"de": "buch"}}'`. If `has_archive` is a slug of its
own, such as `all-books`, the key for the archive is `archive:book`.

## Templates per language

A block theme can have versions of templates and template parts: `footer-de` replaces `footer` on
German pages, `single-de` replaces `single`. Without such a version the original is used. The
language is the end of the name for files, too: `parts/footer-de.html`, `front-page-de.php`.

The templates `page`, `category`, `tag`, `author` and `taxonomy-…` have no versions, because
WordPress uses names such as `page-de` itself, for the page with the slug `de`.

## Filters

**Requests and addresses**

| Filter | Purpose |
|--------|---------|
| `versolect_is_frontend` (`bool`) | Whether the request shows one language |
| `versolect_follow_referer` (`bool`) | Whether a background request has the language of the page that sent it. True for `admin-ajax.php` |
| `versolect_alternates` (`array`) | Language code → URL of the current page |
| `versolect_hreflang` (`array`) | `hreflang` value → URL before output |
| `versolect_url_bases` (`array`) | Addresses of single pages that WordPress knows only once: path → language code → path |

**Copying to translations**

| Filter | Purpose |
|--------|---------|
| `versolect_sync_meta` (`bool`, `$key`, `$objectType`, `$withText`, `$sourceId`) | Whether a custom field is copied. Keys with a leading `_` are copied to new and mirrored translations only |
| `versolect_sync_meta_value` (`mixed`, `$key`, `$language`, `$sourceId`, `$targetId`, `$objectType`) | The value to copy, for example to replace IDs by those of translations |
| `versolect_sync_taxonomy` (`bool`, `$taxonomy`) | Whether the terms of a taxonomy are copied |
| `versolect_may_sync` (`bool`, `$type`, `$id`) | Whether the current user may change a translation indirectly |

**Finding texts**

| Filter | Purpose |
|--------|---------|
| `versolect_translatable_meta` (`string[]`, `$objectType`, `$objectId`) | Custom fields that contain text, for example `subtitle` or `slides.*.title`. They are part of translation files and are not synchronized |
| `versolect_translatable_block_attributes` (`string[]`, `$blockName`, `$attributes`) | Attributes of a block that contain text |
| `versolect_widget_fields` (`string[]`, `$widget`) | Fields of a widget that contain text |
| `versolect_elementor_fields` (`array`, `$widget`) | Settings of an Elementor widget that contain text: name → label |
| `versolect_wpml_config_files` (`string[]`) | Paths of the `wpml-config.xml` files to read |

**Background work and AI**

| Filter | Purpose |
|--------|---------|
| `versolect_job_seconds` (`int`) | How long one run of WP-Cron works on background jobs; 20 by default |
| `versolect_ai_instructions` (`string`, `$source`, `$target`) | What the language model is told, before it is sent |
| `versolect_ai_prompt` (`WP_AI_Client_Prompt_Builder`) | The whole request, for example `$builder->using_model_preference(…)` |

## Actions

| Action | When |
|--------|------|
| `versolect_register_strings` | Somebody needs the list of strings. Call `versolect_register_string()` here |
| `versolect_before_sync` (`$type`, `$sourceId`, `$targetId`) | Before content is copied to a translation |
| `versolect_synced` (`$type`, `$sourceId`, `$targetId`, `$isNew`) | After it. `$isNew`: the translation has just been created |

## Code for Polylang and WPML

While neither of these plugins is active, Versolect answers the public `pll_*` functions of
Polylang, the hooks `pll_copy_post_metas`, `pll_translate_post_meta`, `pll_get_post_types`,
`pll_save_post` and the like, and for WPML `icl_object_id()`, `icl_t()`, `wpml_object_id`,
`wpml_current_language`, `wpml_active_languages`, `wpml_switch_language`,
`wpml_translate_single_string` and other common hooks. All of them are in `app/compat.php` and
`app/Integrations/Compatibility`.

`wpml-config.xml` is read from active plugins, the theme and, for corrections on a site, from
`wp-content/versolect/wpml-config.xml`.

## Links into the admin

`wp-admin/post-new.php?post_type=page&versolect_lang=de` starts a new post in German, and
`edit.php?post_type=page&versolect_lang=de` lists German posts. Views of the Versolect page have
addresses too: `admin.php?page=versolect#/content?missing=de`,
`#/translate/post/12/de`, `#/languages`, `#/health`, `#/settings/ai`.

An entry of your own below "Languages" in the menu of WordPress:

```php
add_action('admin_menu', static function (): void {
    add_submenu_page('versolect', 'Book languages', 'Books', 'manage_options', 'book-languages', static function (): void {
        echo '<div class="wrap"><h1>Book languages</h1></div>';
    });
}, 20);
```
