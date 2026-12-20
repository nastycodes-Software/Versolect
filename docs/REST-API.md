# REST API

All endpoints have the namespace **`versolect/v1`**. A successful answer is JSON of the form
`{ "data": … }`. Language and translations are also part of the
[REST API of WordPress itself](#core-rest-lists).

**Authentication** is WordPress core's: cookie plus `X-WP-Nonce`, or an application
password. **Permissions** are capabilities:

| Routes | Required |
|--------|----------|
| `GET /languages`, `/statistics`, `/content/statistics` | `edit_posts` |
| `GET /content` | `edit_posts`; lists only types the user may edit, and only own posts without the right to edit those of others |
| Everything that changes languages; `/catalog`; `/setup`; `/settings`; `/post-types`; `/strings`; `/jobs`; `/content/resync-all`; `/health`; `/ai`, `/ai/guidance`, `/ai/strings` | `manage_options` |
| `POST /ai/texts`, `/ai/drafts` | edit rights for the content; drafts also create rights. Others are left out |
| `/content/*` | edit rights for every object named, plus create rights for `translate` |
| `/media/{id}/translations` | edit rights for the attachment |
| `/exchange/*` | `edit_posts`, plus the rights above for every object in the file |

```bash
curl -u admin:APPLICATION_PASSWORD https://example.com/wp-json/versolect/v1/languages \
  -H 'Content-Type: application/json' \
  -d '{ "code": "fr", "locale": "fr_FR", "nativeName": "Français" }'
```

## Languages

```json
{ "data": [ { "code": "en", "locale": "en_US", "nativeName": "English", "isDefault": true } ] }
```

| Route | Parameters | Result |
|-------|------------|--------|
| `GET /languages` | — | All languages in their order |
| `POST /languages` | `code`, `locale`, `nativeName` (required), `englishName`, `isRtl`, `isEnabled`, `isDefault`, `flag`, `icon`, `region`, `fallbackCode`, `order`, `dateFormat`, `timeFormat` | The language. Its code (`de`, `pt-br`) cannot be changed later |
| `GET /languages/{code}` | — | One language |
| `PATCH /languages/{code}` | Any of the above except `code` | The language |
| `DELETE /languages/{code}` | — | 422 for the default language. Content in the language is kept |
| `POST /languages/default` | `code` | The new default language |
| `POST /languages/reorder` | `order`: `{ "en": 0, "de": 1 }` | `reordered` |

## Setup

| Route | Parameters | Result |
|-------|------------|--------|
| `GET /catalog` | — | `languages[]` that can be added, `locale` of the site, and `canInstall`: whether WordPress may install language packs |
| `POST /setup` | `locales[]`, `urlMode`, `postTypes[]` | Creates the languages; the first one becomes the default. Can be repeated |
| `GET /languages/{code}/formats` | `date`, `time` (own formats to try) | `dateFormat[]` and `timeFormat[]` to choose from, each with `format` and `preview`. The first one is that of the site |
| `POST /languages/{code}/pack` | — | Installs the translation of WordPress itself |

Languages contain `hasPack`, `dateFormat` and `timeFormat` (such as `j. F Y`; empty: like the
site). Add `_locale=user` to any request for answers in the language of the user.

## Settings

`GET /settings` returns all settings. `PATCH /settings` changes any of them: `urlMode` (`prefix`,
`subdomain`, `domain`, `query`), `hideDefaultPrefix`, `detectBrowserLanguage`, `copyContent`, `sync`, `domainMap`,
`enabledPostTypes`, `enabledTaxonomies`, `slugs`, `aiTranslation`, `aiProvider`.

- `copyContent`: new translations start with the text of the original.
- `sync`: list of `taxonomies`, `meta`, `thumbnail`, `template`, `format`, `sticky`,
  `author`, `date`, `parent`, `order`, `comments`. These stay identical in all translations.
- `slugs`: first part of URLs per type and language, for example
  `{"post:product": {"de": "produkt"}, "term:category": {"de": "thema"}}`. Further keys are
  `author`, `search` and `archive:<post type>`, for archives whose address is not the slug of the
  type. The default language keeps the registered slug. The object replaces the stored one.
- `aiTranslation`: whether texts may be sent to a language model; off by default.
  `aiProvider`: id of its provider in WordPress, empty if WordPress shall decide.

## Content

`objectType` is `post` (default, for every post type) or `term`. Only types enabled in the
settings are accepted.

| Route | Parameters | Result |
|-------|------------|--------|
| `GET /content` | `objectType`, `subtype`, `lang`, `missing`, `drafts`, `outdated`, `originals`, `search`, `page`, `per_page` (max. 100) | `total` and `items` with `objectId`, `title`, `status`, `language`, `translations`, `drafts[]`, `outdated[]`, `editUrl`. `missing=de` lists what has no German translation, `drafts=de` originals whose German translation is a draft, `outdated=de` those changed after it. `originals=true` leaves translations out |
| `GET /content/texts` | `objectType`, `objectId`, `lang` | Texts of an original and its translation: `units[]` with `id`, `field`, `source`, `target`, `state` (`initial`, `review`, `translated`) and `codes[]`. Tags are `<g id="1">…</g>` and `<x id="2"/>` |
| `POST /content/texts` | the same, `texts` (unit id → text), `status` (`draft`, `pending`, `publish`) | Creates the translation if it is missing. Saves only the texts given; the rules of the import below apply. Also `texts` and `outdated`: how many were saved and how many have no place, because the original has changed or the translation is built differently |
| `GET /content/translations` | `objectType`, `objectId` | Language code → `objectId`, `isOriginal`, `isMirror`, `editUrl` |
| `POST /content/translate` | `objectType`, `objectId`, `targetLang`, `copyContent` | Draft: `objectId`, `editUrl` |
| `POST /content/bulk-translate` | `objectType`, `objectIds[]` (max. 100), `targetLangs[]`, `copyContent`, `background` | One entry each, with `newId` or `error`. In the background: `queued` |
| `POST /content/language` | `objectType`, `objectId`, `languageCode` | 422 if the group already has that language |
| `POST /content/link` | `objectType`, `sourceId`, `targetId`, `targetLang` | The relation |
| `DELETE /content/link` | `objectType`, `objectId` | Object leaves its group, keeps its language |
| `POST /content/mirror` | `objectId`, `mirror` | Keeps a translation identical to its original, text and status included. Needs the right to publish if the original is published |
| `POST /content/sync` | `objectType`, `sourceId`, `targetId` | Objects must share a group |
| `POST /content/resync` | `objectType`, `objectId` | Number of synchronized translations |
| `POST /content/resync-all` | — | Applies the `sync` setting to all existing translations in the background: `queued` |
| `GET /content/statistics` | — | `coverage[]` per language and `types[]` per content type, with `translated`, `drafts`, `outdated` and `total`. An original and its translations count once. `percent` is rounded down and does not contain drafts |

## Strings

Texts outside of posts and terms: site title, widgets, options, texts of themes and plugins. The
admin calls them "Site texts". Widgets are only listed if the theme shows their area; of block
widgets every text is a string of its own, without markup.

| Route | Parameters | Result |
|-------|------------|--------|
| `GET /strings` | `search`, `context`, `lang`, `status` (`missing`, `outdated`, `translated`; needs `lang`), `page`, `per_page` | `items`, `total`, `contexts` |
| `POST /strings/{key}` | `lang`, `value` | The string. An empty value removes the translation |

`isOutdated` means that the original has changed since the translation was saved.

## Translation files

| Route | Parameters | Result |
|-------|------------|--------|
| `POST /exchange/export` | `targetLangs[]`, `version` (`1.2`, `2.1`), `onlyMissing`, and what to export: `items[]` (`type`: `post`, `term`, `media`, `strings`; `id`), `postTypes[]`, `taxonomies[]`, `media`, `strings` | `files[]` with `name`, `content`, `items`, `units`, `words` (without a translation) |
| `POST /exchange/import` | `content` (XLIFF 1.2 or 2.x), `status` (`draft`, `pending`, `publish`), `dryRun` | `results[]` with `result` (`created`, `updated`, `unchanged`, `failed`), `texts`, `outdated`, `message`, `editUrl`. More than 20 objects: `queued` |

Rules of the import:

- Missing translations are created as drafts. Existing ones keep their status unless
  `status` is given.
- Only words change. Links and formatting that somebody adapted in the translation stay.
- A text whose original has changed since the export is skipped and counted in `outdated`.
- A translation may have other paragraphs than its original. Texts are matched by order, kind,
  length, links and numbers. A block that is missing in it is added where it belongs.
- If the two have too little in common, a file with all texts replaces the translation.
  `POST /content/texts` never does that.
- Files of another site, and translations that mirror their original, are refused.
- Tags in the file are codes. Text can never become HTML.

## Translation with AI

Uses the AI client of WordPress 7.0 and later. Providers and their keys belong to WordPress
(Settings → Connectors); Versolect neither stores nor reads them. Without `aiTranslation` every
route that would send a text answers 422.

| Route | Parameters | Result |
|-------|------------|--------|
| `GET /ai` | — | `isEnabled`, `state` (`ready`, `unconnected`, `disabled` by the site or its host, `unsupported` before WordPress 7.0), `providers[]`, `connectorsUrl` |
| `GET /ai/guidance`, `PATCH /ai/guidance` | `tone`, `tones` (language code → text), `glossary[]` with `term` (in the default language), `translations` (language code → term) and `note` | All of it. A term without translations is never translated |
| `POST /ai/texts` | `objectType`, `objectId`, `lang`, `units[]` (ids from `GET /content/texts`, max. 40) | `texts` (unit id → suggestion), `incomplete[]` (ids of suggestions that lack a tag, such as a link) and `failed[]`. Nothing is saved |
| `POST /ai/strings/{key}` | `lang` | `value`. Nothing is saved |
| `POST /ai/drafts` | `objectIds[]` (posts, max. 100), `targetLangs[]` (default: all) | `queued`. Fills in missing texts in the background and saves them as drafts. Published translations and existing texts do not change |

A suggestion only counts if all tags and placeholders of the original are still there. The rest
is asked for once more. If only tags are missing after that, it is listed in `incomplete`, and
otherwise in `failed`. Drafts use neither. If the provider does not answer: 503 if it
can work later, otherwise 502. Only administrators see the message of the provider.

## Health

| Route | Parameters | Result |
|-------|------------|--------|
| `GET /health` | — | One entry per kind of problem: `id`, `count`, `isSerious`, `isRepairable`, and the first ten `items[]` |
| `POST /health/repair` | `id` | `repaired`, and the `problems` that are left. 422 if it has to be solved by hand |

| `id` | Problem | Repair |
|------|---------|--------|
| `same-slug` | The same address twice in one language | The newer one gets another slug |
| `language-address` | A page of the default language has the address of a language, such as `/de/` | — |
| `domains` | A language without a domain, or with that of another one | — |
| `unknown-language` | Content in a language that is not configured | It goes to the default language |
| `different-language` | `_versolect_language` differs from the language that is used, for example after an import | The used one wins; content without any takes that of the field |
| `front-page` | The front page or posts page is not published in a language | — |
| `hreflang` | The code is none that search engines know | — |
| `originals` | A group without exactly one original | The oldest one becomes it |
| `orphans` | Links to content that no longer exists | They are removed |

The same check is part of Tools → Site Health.

## Background jobs

| Route | Parameters | Result |
|-------|------------|--------|
| `GET /jobs` | — | `pending`, `running`, `failed`, and `errors[]` |
| `POST /jobs/retry` | `id` (default: all failed) | `retried` |
| `DELETE /jobs/failed` | `id` (default: all failed) | `deleted` |

## Media

`GET` and `POST /media/{id}/translations?lang=de` — `alt`, `title`, `caption`,
`description`. The front end shows them in the language of the page and falls back to the
original. An empty value removes the translation.

## Content types

`GET /post-types` and `GET /taxonomies` list what can be made translatable: `slug`, `label`
and `base`, the first part of its URLs or `null`. Patterns (`wp_block`) and navigation menus
(`wp_navigation`) are included, media files are not: they have one entry for all languages.
`isRequired` is true if a plugin or theme states that the type has languages; it is then
enabled whatever the settings say.

## Integrations

`GET /integrations` lists the plugins that Versolect works together with: `name`, `version`
(`null` while it is not active), `requires` (oldest version) and `isActive`.

## Statistics

`GET /statistics` → `{ "data": { "languages": 2, "default": "en", "version": "0.1.0" } }`

## Core REST lists

`GET /wp/v2/posts?lang=de` limits the lists of all translated post types and taxonomies to
one language. Without `lang` they contain every language.

Posts and terms have two more fields, also for writing:

- `versolect_language`: code of the language.
- `versolect_translations`: language code → id, the object included. When writing, languages
  that are left out stay as they are, and `0` removes a link.

A linked translation takes one request:

```
POST /wp/v2/posts
{ "title": "Team", "slug": "team", "status": "publish",
  "versolect_language": "de", "versolect_translations": { "en": 12 } }
```

## Errors

WordPress format: `{ "code", "message", "data": { "status" } }`. 400 invalid parameter,
401 not logged in, 403 not allowed, 404 not found, 422 rule violated.
