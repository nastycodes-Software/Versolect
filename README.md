<h1>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/logo/logo-dark.svg">
    <img src="docs/logo/logo.svg" alt="Versolect" height="48">
  </picture>
</h1>

A multilingual platform for WordPress. One plugin for languages, translations, addresses, menus,
strings and translation files, with a modern interface, a complete REST API and WP-CLI.

> **Version 0.1.1 is a preview.** Try it on a copy of your site first. The integrations are tested
> with the free versions of WooCommerce, ACF, Elementor, Yoast SEO and Rank Math, not with ACF PRO
> and Elementor Pro. [What works and what is missing](docs/ROADMAP.md)

## What it does

**Content**

- Translations of posts, pages, own post types, categories and other terms with one click. Links in
  the copy lead to the translated pages.
- Side-by-side translation, and an overview of what is missing, unfinished or outdated.
- Optional synchronization of single fields, or complete mirrors of the original.
- The site title, widgets, options, and texts of themes and plugins.
- XLIFF 1.2 and 2.1 for translators, with a preview before an import changes anything.
- Suggestions and drafts by AI, if you want them, through the connectors of WordPress 7.0. Versolect
  needs no keys, and nothing is published unseen.

**Website**

- Language in the address as path prefix, subdomain, domain or parameter. Every page has one address.
- Shared and translated slugs: `/team/` and `/de/team/`, `/product/` and `/de/produkt/`.
- One menu for all languages, or one per language. The same for headers, footers and templates.
- `hreflang`, canonical addresses and sitemaps for all languages.
- Language switcher as block, shortcode, menu item and PHP function, without JavaScript.

**Operation**

- Setup in a minute, including the language packs of WordPress.
- A health check that finds and repairs double addresses, orphans and wrong languages.
- Large tasks run in the background.
- Functions and hooks of Polylang and WPML, and `wpml-config.xml`, for existing themes and plugins.

## Install

Requires PHP 8.1 and WordPress 6.4 or later (7.0 for AI). Download the ZIP of a
[release](https://github.com/nastycodes-Software/Versolect/releases), or build it yourself, which
needs Composer and Node 20 as well:

```bash
bin/build.sh        # creates build/versolect-0.1.1.zip
```

Upload the ZIP under Plugins → Add New, activate it, and open **Languages** in the menu. Or with WP-CLI:

```bash
wp plugin install build/versolect-0.1.1.zip --activate
wp versolect language add en en_US English --default
wp versolect language add de de_DE Deutsch
```

New versions appear in Versolect itself: open the dialog behind the version at the bottom and choose
**Install**. They are listed under Plugins as well.

## Use it in code

```php
// Menus need nothing special: links lead to the language of the page.
wp_nav_menu(['theme_location' => 'primary']);

echo versolect_switcher(['variant' => 'dropdown']);

$german = versolect_translation(12, 'de');
$posts = get_posts(['lang' => 'de']);
```

## Documentation

| For | Document | Content |
|-----|----------|---------|
| Themes | [Menus](docs/MENUS.md) | Create menus in code: classic, per language, navigation block, switcher |
| Themes and plugins | [PHP API](docs/PHP-API.md) | Functions, filters and actions; making your content translatable |
| Applications | [REST API](docs/REST-API.md) | All routes, parameters and permissions |
| Administration | [WP-CLI](docs/WP-CLI.md) | Commands and recipes |
| Contributors | [Development](docs/DEVELOPMENT.md) | Set up, commands, and how to add features step by step |
| Contributors | [Architecture](docs/ARCHITECTURE.md) | Layers, data model and the reasons behind them |
| Everybody | [Roadmap](docs/ROADMAP.md) | State, known limits, next steps |

[CONTRIBUTING.md](CONTRIBUTING.md) describes how to send a change.

## License

Copyright (C) 2026 nasty.codes Software

[GPLv2 or later](LICENSE). The build lists the licenses of all packages it contains in
`resources/assets/dist/licenses-main.txt`.
