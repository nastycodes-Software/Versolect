# WP-CLI

All commands start with `wp versolect`. `wp help versolect <command>` describes every argument.

| Command | Purpose |
|---------|---------|
| `wp versolect language list\|add\|update\|remove\|default\|repair` | Languages |
| `wp versolect setting list\|get\|set` | Settings |
| `wp versolect content list\|translate\|language\|link\|unlink\|mirror\|resync\|stats` | Translations of posts and terms |
| `wp versolect string list\|set` | Strings |
| `wp versolect export`, `wp versolect import` | XLIFF files |
| `wp versolect ai status\|translate` | Drafts by a language model that is connected to WordPress |
| `wp versolect health check\|repair` | Problems with translations. `check` ends with 1 if there are any |
| `wp versolect job list\|run\|retry\|delete` | Background jobs |
| `wp versolect migrate run\|status` | Database schema |
| `wp versolect cache flush` | Cache |

## Set up a site

```bash
wp versolect language add en en_US English --default
wp versolect language add de de_DE Deutsch
wp language core install de_DE

wp versolect setting set enabledPostTypes post,page,product
wp versolect setting set sync taxonomies,thumbnail,meta
wp versolect setting set slugs '{"post:product": {"de": "produkt"}}'
```

## Translate in bulk

```bash
# Create drafts for everything that has no German translation yet (100 per page)
wp versolect content translate $(wp versolect content list --missing=de --format=ids) --lang=de

# Send it to translators, and take over their work
wp versolect export --lang=de --missing --dir=/tmp/translation
wp versolect import /tmp/translation/*-de.xlf --dry-run
wp versolect import /tmp/translation/*-de.xlf
```

## Operate a site

```bash
# Instead of WP-Cron, from the cron of the server
* * * * * wp --path=/var/www/html versolect job run

# In a deployment: stop if there are conflicts
wp versolect health check
```
