# Roadmap

The state of version 0.1.1. A box is ticked when the feature works on a real WordPress site and a
test covers it.

## Features

### Languages and addresses
- [x] Languages from a catalog, with the language packs of WordPress and own formats for dates
- [x] Path prefix, subdomain, domain and query parameter
- [x] One address per page: redirects for wrong, missing and superfluous languages
- [x] Shared slugs, and translated first parts of addresses for types, their archives, taxonomies,
      authors and search
- [x] Localized links, `<html lang dir>`, front page and posts page per language
- [x] `hreflang`, canonical addresses, sitemaps
- [x] Detection of the browser language without cookies

### Content
- [x] Translations for posts, own post types, terms and media texts, single and in bulk
- [x] Synchronization per field, and complete mirrors
- [x] Side-by-side translation with checked tags; translations written by hand are matched text by text
- [x] Menus, patterns, template parts and templates per language
- [x] Site title, widgets, options, texts of themes and plugins
- [x] XLIFF 1.2 and 2.1
- [x] Overview of missing, unfinished and outdated translations
- [x] Health check with nine kinds of problems, five of them with repair

### Interfaces
- [x] Admin interface and messages in English and German, light and dark, also from right to left
- [x] Accessible: checked with axe (WCAG 2.2 AA) and the keyboard, borders of fields with a contrast
      of 3:1
- [x] Limits for database queries and for the size of the interface, checked by tests and the build
- [x] Panels in the block editor and the site editor
- [x] REST API, fields in the REST API of WordPress, WP-CLI, PHP functions
- [x] Functions and hooks of Polylang and WPML, `wpml-config.xml`

### Translation with AI
- [x] Suggestions and drafts through the AI client of WordPress 7.0, with glossary and tone of voice
- [ ] Quality with large providers (Anthropic, Google, OpenAI). So far only `translategemma:4b` on
      Ollama has been tried

### Integrations
Tested with the real plugins (`bin/test-plugins.sh`): WooCommerce 11.4.1, ACF 6.8.13, Elementor
4.4.4, Yoast SEO 29.1 and Rank Math 1.0.285. The oldest supported versions have not been tried.
- [x] WooCommerce 10.8+: shared data and stock, variations, attributes, pages, cart, orders and
      e-mails, coupons, texts of the shop
- [x] ACF 6.0+: fields by type, groups, a setting per field, rules for the location of field groups
- [x] Elementor 3.20+: texts of widgets, links
- [ ] ACF PRO and Elementor Pro: repeaters, flexible content, blocks, options pages, theme templates.
      Written, and tested with stand-ins only; see [CONTRIBUTING.md](../CONTRIBUTING.md)
- [ ] Secure Custom Fields: the same functions as ACF, but not tried
- [x] Yoast SEO 20+ and Rank Math 1.0.200+: texts, terms, sitemaps, canonical addresses

## Next

- [ ] Browser tests in several browsers
- [ ] Accessibility: a test with real screen readers
- [ ] Integration tests on GitHub. The workflows run the checks that need no WordPress site
- [ ] The directory of WordPress.org: `plugin/readme.txt` and `.wordpress-org/` are ready. Missing is
      the submission

## Known limits

**Addresses**
- `page` in `/page/2/` is not translated.
- Templates named `page`, `category`, `tag`, `author` or `taxonomy-…` have no versions per language,
  because WordPress uses names such as `page-de` itself.
- The calendar block marks days of all languages; WordPress offers no filter for its query.
- When Versolect is removed, content with a shared slug competes for one address.

**Translating**
- Links keep leading to the original until the translation is published.
- Terms have no draft state, so a copied term counts as translated.
- A paragraph that is missing inside of a group, column or list of a translation cannot be added
  side by side, only in the editor.
- XLIFF files contain whole paragraphs, not sentences. They were checked with a reader, not with
  translation programs. One export over REST contains at most 2,000 objects; WP-CLI has no limit.
- Suggestions for tags in Quick Edit contain all languages, because the request does not name the post.

**AI**
- It drafts posts only. Terms and strings have no drafts, so they get suggestions one by one; media
  files get none.
- Texts whose original has changed are not translated again by themselves.

**Shops and other plugins**
- Prices are the same in all languages. Every language of a product counts its own reviews and sales.
- Flags are characters, so `flag_url` of the Polylang functions is empty.

**Tested with**
- WordPress 7.2 with PHP 8.2 and 8.5, and unit tests with PHP 8.4. PHP 8.1 is checked statically. The
  interface was looked at in Chromium.
