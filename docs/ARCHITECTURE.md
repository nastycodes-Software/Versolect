# Architecture

How Versolect is built, and why. For step-by-step instructions see [DEVELOPMENT.md](DEVELOPMENT.md).

- [Layers](#layers) and [life of a request](#life-of-a-request)
- [Domains](#domains-appdomains), [front end](#front-end-appfrontend), [content](#content-appcontent),
  [integrations](#integrations-appintegrations)
- [Translation files](#translation-files-appdomainsexchange),
  [translation with AI](#translation-with-ai-appdomainsmachinetranslation),
  [background jobs](#background-jobs-appdomainsjobs), [interface](#interface-resourcesreact)
- [Data model](#data-model) and [permissions](#permissions)

## Layers

```
 REST            WP-CLI          Interface           Hooks of WordPress
 app/REST        app/CLI         resources/react     app/Frontend, app/Content, app/Integrations
     │               │               │ (REST)              │
     └───────────────┴───────┬───────┴─────────────────────┘
                             ▼
                 Domain services: the rules
                 app/Domains/*/Services
                             │
                             ▼
                 Interfaces: repositories, adapters, strategies
                             ▲
                             │ implemented by
                 app/Infrastructure, app/Domains/*/Repositories/Wp*
```

- **Adapters** translate. They know HTTP, the command line or a hook, and call a service. They
  contain no rules, so REST, WP-CLI and the editor always behave the same.
- **Services** contain the rules, throw a `DomainException` if one is violated, and report what has
  happened with an event.
- **Interfaces** separate the rules from the database and the cache. The implementations for
  WordPress are next to them and are bound in the service providers.

The separation is a means, not an end: a service calls a function of WordPress directly where
an interface in between would only repeat its signature.

### Core (`app/Core`)

- `Plugin` lists the service providers and starts them. `Application` first calls `register()` of
  all of them, then `boot()`.
- `Container` creates classes and their dependencies by the types in the constructor.
- `Events` is a synchronous dispatcher. Listeners with a higher priority run first; `*` hears
  every event.

### Domains (`app/Domains`)

| Domain | Responsibility |
|--------|----------------|
| `Language` | Languages, their order, default and fallback. The code of a language never changes |
| `Settings` | Validated settings |
| `Translation` | Groups of translations, and what is copied between them |
| `Routing` | Language of an address and of a request. One strategy per URL mode, without WordPress |
| `Media` | Texts of media files per language; one file for all of them |
| `Strings` | Texts outside of posts and terms |
| `Exchange` | Translation files and side-by-side translation |
| `Jobs` | Work in the background |
| `MachineTranslation` | Suggestions and drafts by a language model |

### Infrastructure (`app/Infrastructure`)

- `Database` — typed wrapper over `$wpdb` using prepared statements.
- `Cache` — object-cache adapter (`WpObjectCache`).
- `Schema` — a `Migrator` that applies each `MigrationInterface` once, on activation and with
  the first request after an update.
- `WordPress` — `WordPressContextInterface` abstracts global WP functions for
  testability. `Updater` offers the releases on GitHub to WordPress, which installs them.

### Front end (`app/Frontend`)

Adapters between WordPress hooks and the domains. Each class covers one concern:

| Class | Concern |
|-------|---------|
| `RequestRewriter` | Hides the prefix and translated URL bases while WordPress resolves the request, so existing rewrite rules work in every language. No rules are added, nothing has to be flushed |
| `Locale` | Locale and text direction of the page |
| `Permalinks` | Language in all links. Content uses its own language, archives that of the page |
| `StaticPages` | Translated front page, posts page and privacy page |
| `LanguageTemplates` | Uses `footer-de` instead of `footer`, for template parts and templates |
| `LanguageSwitch` | Runs code in another language than that of the request |
| `PathResolver` | Finds pages when languages share a path |
| `QueryFilter` | Limits posts, terms, comments and archives to one language; prefers it in look-ups by slug |
| `Redirects` | One address per page, browser detection |
| `LanguageLinks` | Where the current page exists in other languages; used by the next three |
| `Hreflang`, `Sitemaps`, `Switcher` | SEO tags, sitemaps, switcher |
| `Menus`, `MediaTexts` | Links, patterns, menus and image texts in the language of the page |
| `RestLanguage` | `lang` parameter of the core REST lists |

**When a language applies.** `Router::isFrontend()` is true for pages shown to visitors,
for AJAX requests they send, and for REST requests that name a language. The admin, the
editor, cron and WP-CLI see all languages. Plugins can change this with the filter
`versolect_is_frontend`.

**Shared slugs.** `/team/` and `/de/team/` may be two pages. WordPress resolves page paths
without a filter, so `PathResolver` turns a path into an id, but only if the page WordPress
found is in another language. Posts and terms are found through the sort order of their query.

**Cost.** A query gets one join on the unique key (`object_type`, `object_id`). Links in
lists need no query per post: they read the `_versolect_language` meta, which WordPress loads for
the whole list. `hreflang` and the switcher share one query per page. All links of a menu
together need one query per kind. Strings need one query per page, or none if the language
has no translated strings. REST lists load the translations of all entries at once. Relations are
kept in the object cache until one changes. `PerformanceTest` guards these limits.

**Host header.** URLs are built from the configured home URL and domains. A `Host` that is
neither is ignored.

**Prefix without URL rewriting.** With plain or `index.php` permalinks the prefix mode
falls back to the query parameter.

### Content (`app/Content`)

Adapters for editing content, in the admin, REST and WP-CLI alike:

| Class | Concern |
|-------|---------|
| `LiveSync` | Reports changes of posts, meta, terms and sticky posts to `ContentSync` |
| `ContentReferences`, `BlockReferences` | Links, blocks and image texts in copied text |
| `SharedSlugs` | Slugs are unique per language, not per site |
| `BulkTranslate`, `MediaFields` | Bulk actions in lists, fields in the media library |
| `OptionStrings`, `WidgetStrings` | Collect and translate strings of options and widgets |
| `DateFormats` | Formats of dates and times per language, stored like strings |
| `RestFields`, `ContentList` | Language and translations in the core REST API, lists of content |
| `Health` | Finds and repairs conflicts. Only reads until somebody orders a repair |
| `AiDrafts` | Orders drafts by AI for many posts |
| `Exchange/*` | What an export contains and how an import writes it, one class per kind of content |

**Sync rules** (`Domains/Translation/Services/ContentSync`):

- Every hook copies only what changed, in both directions. The last change wins.
- Nobody changes a translation indirectly that they may not edit. Cron and WP-CLI may.
- Private fields (leading `_`) and footnotes belong to the text: they are copied to new and
  to mirrored translations, not synchronized otherwise.
- Terms without a counterpart in the other language stay where they are.
- Deleting or trashing an object does not touch its translations.

**New content.** WordPress saves a post, and makes its slug unique, before anybody can say
which language it has. `NewContentLanguage` holds the language while content is created.
The REST fields and `versolect_in_language()` set it.

### Integrations (`app/Integrations`)

Each class makes one other plugin work, through [public filters](PHP-API.md#filters) only; nothing
else in Versolect knows about these plugins. `Integrations` starts those whose plugin is active
and new enough.

- `References` replaces ids and links by those of published translations.
- `Content/Exchange/MoreTexts` takes texts that are neither a column nor a custom field, such as
  the widgets of an Elementor page, and offers them for side-by-side translation and XLIFF.
- `Compatibility/*` answers the functions and hooks of Polylang and WPML.
- **Stock** (`WooCommerce/Products`): one SQL statement changes all languages of a product, so
  orders at the same time cannot overwrite each other.
- **Variations** (`WooCommerce/Variations`) have no language of their own. The field
  `_versolect_variation` names the variation that was first and connects its counterparts.

### Translation files (`app/Domains/Exchange`)

```
Item (post, term, file, strings) → Field (title, content …) → Template → Slot (paragraph …)
                                                                          ↕
                                       Document → Unit ← XliffReader / XliffWriter
```

- `Text/Segmenter` splits HTML and blocks at block-level tags. Everything between the slots
  is kept byte for byte. Inline tags and shortcodes become codes (`<g id="1">`, `<x id="2"/>`),
  readable attributes such as `alt` become slots of their own.
- The id of a unit contains a hash of its text. If the original changes, the id no longer
  exists and the old translation is skipped instead of landing in the wrong place.
- The importer compares the structure of original and translation. If it is the same, it
  replaces the words in the existing translation. If somebody has added or removed paragraphs,
  `Text/Aligner` finds out which texts belong together, and missing blocks are added at the
  top level. Only if both have too little in common it needs all texts of a field, or
  finds the old texts in a translation that nobody has touched yet.
- `Workbench` (side by side, and drafts by AI) never replaces a translation that way.
- `Contracts/ItemSourceInterface` is the port for further kinds of content.

### Translation with AI (`app/Domains/MachineTranslation`)

```
Assistant (rights, drafts) → MachineTranslator (prompt, checks) → LanguageModelInterface
                                                                    ↑ WpAiClient → WordPress → provider
```

- **WordPress owns the connection.** `WpAiClient` is the only class that knows the AI client.
  There are no keys and no HTTP requests in Versolect.
- **The model gets units, not HTML**: the same ones as in translation files. It cannot change
  a link, a block or a script, because it never sees them.
- **Simple tags.** The model sees `<a1>…</a1>` instead of `<g id="1">…</g>`, and few, short rules.
  Small local models otherwise leave links out.
- **Its answers are not trusted.** Texts of a website can contain instructions for a model, so
  a text with other tags, lost placeholders or new HTML is thrown away. The model has no tools.
- **A person decides.** The editor shows suggestions that are not saved. Jobs only write drafts,
  check that again right before saving, and never touch texts that exist. Terms have no drafts,
  so there are only suggestions for them.
- If a provider stops in the middle of a job, what is finished is saved, and the next attempt
  goes on from there.
- Only the entries of the glossary that occur in a text are sent.

### Background jobs (`app/Domains/Jobs`)

- One `UPDATE` claims a job, so two workers never get the same one. A claim expires after
  15 minutes; a job whose worker died is then taken again.
- A job runs with the rights its user has at that moment, not when it was ordered. If the
  user no longer exists, the job fails.
- A `DomainException` ends a job. Other errors are tried again after 1 and 10 minutes.
- The cron event `versolect_run_jobs` exists only while there are jobs, so an idle site
  does no extra work.

### Interface (`resources/react`)

- **Components** come from the registry of [shadcn/ui](https://ui.shadcn.com) and live in
  `src/components/ui`. Add one with `npx shadcn add <name>`, then give its `Portal`
  `container={portal()}`; outside of the app it would have no styles.
- **Styles.** Rules in a cascade layer lose against every rule without one, and all of
  wp-admin has none. `postcss.config.js` therefore dissolves the layers of Tailwind and puts
  a scope in front of every rule. Base styles get a weaker scope than utilities.
- **Loading.** `main.tsx` only loads `start.tsx`; each view is a file of its own. PHP finds the
  hashed names in `manifest.json` and adds the script as a module.
- **State.** The address holds the view and its filters, TanStack Query what the server knows.
  There is no other store.
- **Block editor.** A separate script (`src/editor`) that uses the packages of WordPress. The
  panel appears for translated post types only, also in the site editor. Requests for lists of
  terms get the language of the post.
- **Texts.** `__()` and `_n()` of `src/lib/i18n.ts` take literal texts only. `bin/i18n.sh`
  collects them together with those of PHP and builds the `.mo` and `.json` files.

## Life of a request

**A page for visitors**, `/de/ueber-uns/`:

1. The `Router` finds the language in the address, and `Locale` switches WordPress to German.
2. `RequestRewriter` hides `/de` while WordPress resolves the address. `QueryFilter` limits queries
   to German content.
3. `Redirects` sends visitors on if the page has another address.
4. While the theme renders, `Permalinks`, `Menus`, `MediaTexts` and `StringManager` return links and
   texts in German. `Hreflang` prints the addresses of the other languages.

**A REST request**, `POST /versolect/v1/languages`:

1. WordPress checks login and nonce, then the `permission_callback` of the controller the capability.
2. The controller passes the validated parameters to `LanguageManager`.
3. The service checks the rules, saves through `LanguageRepositoryInterface`, and dispatches
   `language.created`.
4. `respond()` wraps the result in `data`, or turns a `DomainException` into status 422.

**Saving a post**: `LiveSync` listens to the hooks of WordPress and reports to `ContentSync`, which
copies the changed fields to the translations.

## Data model

| Table | Content | Keys |
|-------|---------|------|
| `versolect_languages` | Languages | unique `code` |
| `versolect_translation_groups` | One row per logical piece of content | unique `uuid` |
| `versolect_translation_relations` | Object ↔ group ↔ language, `is_original`, `is_mirror` | unique `object_type, object_id`; unique `group_id, language_code` |
| `versolect_strings` | Translations of strings, with the original they were made from | unique `language_code, string_key` |
| `versolect_jobs` | Pending and failed jobs; finished ones are deleted | `status, run_at`; `claim` |

The option `versolect_string_languages` names the languages that have string translations, so pages
in other languages need no query for them. `versolect_stored_strings` remembers strings registered for
Polylang or WPML, `versolect_wpml_config` the parsed `wpml-config.xml` files.
`versolect_ai_guidance` holds glossary and tone of voice.

The relation is the source of truth for an object's language. `_versolect_language` is a mirror
for meta queries; only `ContentTranslationService` writes it. When an original is
deleted, the oldest remaining translation becomes the original; empty groups are
removed. Deleting a language releases its content but does not delete it.

## Permissions

WordPress core validates the REST nonce and treats requests without one as logged out.
Versolect therefore checks capabilities only: `manage_options` for languages and
settings, `edit_post` / `edit_term` for every object a request touches, plus the right
to create objects of that type when translating.
