=== Versolect ===
Contributors: nastycodes
Tags: multilingual, translation, language, hreflang, polylang
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Languages, translations, addresses, menus, site texts and translation files in one plugin, with a modern interface.

== Description ==

Versolect makes a WordPress site multilingual. Every translation is a normal post or term of WordPress, so your theme, your editor and your other plugins keep working.

**Version 0.1.1 is a preview.** Try it on a copy of your site first.

= Content =

* Translate posts, pages, own post types, categories and other terms with one click. Links in the copy lead to the translated pages.
* Translate side by side, and see what is missing, unfinished or outdated.
* Keep single fields the same in all languages, or show a complete copy of the original.
* Translate the site title, widgets, options, and texts of themes and plugins.
* Exchange XLIFF files with translators. A preview shows what an import would change.

= Website =

* The language is part of the address: as a directory, subdomain, domain or parameter.
* Every page has one address. Wrong and missing languages are redirected.
* `hreflang`, canonical addresses and sitemaps for all languages.
* A language switcher as block, shortcode, menu item or PHP function, without JavaScript.
* Menus, templates and template parts per language.

= Works with =

* WooCommerce, Advanced Custom Fields, Elementor, Yoast SEO and Rank Math.
* Themes and plugins that use the functions and hooks of Polylang or WPML.

= For developers =

* A REST API, commands for WP-CLI, PHP functions and hooks.

= Translation with AI =

Off by default. If you turn it on, Versolect uses the AI provider that you have connected under Settings > Connectors in WordPress 7.0 or later. It asks for no keys of its own, and it saves results as drafts only.

== External services ==

Versolect sends nothing to its author and does not track anybody. Apart from the search for updates, it uses other services only when you ask it to:

* **WordPress.org.** When you install the language pack of a language, WordPress downloads it from wordpress.org, as it does under Settings > General. The locale of the language is part of the request. [Terms and privacy](https://wordpress.org/about/privacy/)
* **Your AI provider.** Only if you have turned on translation with AI, and only when you or your editors ask for a translation. The texts to translate, your glossary and your notes on the tone of voice are sent through WordPress to the provider that you have connected there. Its terms and privacy policy apply.
* **GitHub.** When an administrator opens the dialog with the version, and twice a day together with the updates of other plugins, your server asks github.com for the newest release of Versolect, and downloads it when you install it. GitHub receives the IP address of your server. [Terms](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service), [privacy](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement)

The interface links to the website of the author and to a page for donations. Nothing is loaded from them.

== Source code ==

The scripts and styles in `resources/assets/dist` are compiled. Their sources, and how to build them, are on GitHub: [nastycodes-Software/Versolect](https://github.com/nastycodes-Software/Versolect)

== Installation ==

1. Install and activate the plugin.
2. Open "Languages" in the admin menu. The setup asks for the languages of your site.
3. Open "Content" and choose a language next to a page to translate it.

== Frequently Asked Questions ==

= Can I use it together with Polylang or WPML? =

No. Deactivate the other plugin first. Versolect then answers its functions and hooks, so themes that use them keep working. It does not take over existing translations.

= What happens to my translations if I deactivate the plugin? =

They stay normal posts and terms. When you activate Versolect again, their connections are still there. Deleting the plugin removes its settings and the connections, not your content.

= Which plugins has it been tested with? =

WooCommerce 11.4, Advanced Custom Fields 6.8, Elementor 4.4, Yoast SEO 29.1 and Rank Math 1.0.285. The features of ACF PRO and Elementor Pro have not been tested with the plugins themselves.

= Does it make my site slower? =

It loads no script on your website. Languages and settings are cached, and lists of posts are filtered in the query that WordPress runs anyway.

== Screenshots ==

1. How much of the site is translated
2. Every page with its translations
3. Translating side by side
4. The languages of the site
5. The dark theme

== Changelog ==

= 0.1.1 =
* New versions can be installed from the dialog behind the version, and under Plugins.

= 0.1.0 =
* First version.
