# Development

How to work on Versolect itself. For themes and plugins that use it, see [MENUS.md](MENUS.md) and
[PHP-API.md](PHP-API.md). How the parts fit together is described in [ARCHITECTURE.md](ARCHITECTURE.md).

- [Set up](#set-up)
- [Commands](#commands)
- [Where things are](#where-things-are)
- [Worked example](#worked-example-an-overview-of-menus): [service](#1-service), [REST route](#2-rest-route),
  [test](#3-test), [page in the interface](#add-a-page-to-the-interface)
- [Further recipes](#further-recipes): setting, WP-CLI command, database table, background job, event,
  integration, component, language of the interface
- [Tests](#tests)
- [Release](#release)

## Set up

You need PHP 8.1 or later with `zip`, Composer, Node 20 or later, and
[LocalWP](https://localwp.com) with a site named `plugin-development`. Another site works as well,
see `bin/local-wp.sh -h`.

```bash
git clone https://github.com/nastycodes-Software/Versolect.git

# In plugin/
composer install

# In plugin/resources/react/
npm install
npm run build

# From the root of the repository: make the plugin available to the site, and activate it
ln -s "$PWD/plugin" "$HOME/Local Sites/plugin-development/app/public/wp-content/plugins/versolect"
bin/local-wp.sh plugin activate versolect
```

Then open "Languages" in the admin. The setup asks for the first languages.

## Commands

| Command | Purpose |
|---------|---------|
| `bin/check.sh` | All checks that need no site. `--php` and `--ui` run one half |
| `bin/check.sh --site` | The integration tests as well. Run this before every commit |
| `bin/test-integration.sh --filter MenuTest` | Single integration tests; the arguments go to PHPUnit |
| `bin/test-http.sh` | Requests pages in every URL mode. Needs a site without languages |
| `bin/test-plugins.sh` | Tests the integrations with the real plugins. Needs a [site for tests](#a-site-for-tests) |
| `bin/i18n.sh` | Updates the translations of the interface |
| `bin/build.sh` | Builds `build/versolect-<version>.zip` |
| `bin/test-package.sh` | Runs Plugin Check on this ZIP. Needs a [site for tests](#a-site-for-tests) |
| `bin/local-wp.sh <command>` | WP-CLI for the site |

In `plugin/resources/react/`:

| Command | Purpose |
|---------|---------|
| `npm run watch` | Builds the admin page after every change. Reload the page to see it |
| `npm run watch:editor` | The same for the panel in the block editor |
| `npm run test:watch` | Component tests after every change |

There is no development server: the interface needs the configuration and the login of WordPress.
Every script explains itself with `--help`; `VERBOSE=1` shows the output of the tools behind it.

## Where things are

| You want to change | Look at |
|--------------------|---------|
| What a visitor sees: links, menus, queries, redirects | `app/Frontend`, one class per concern |
| What happens when content is saved | `app/Content/LiveSync.php`, `app/Domains/Translation/Services/ContentSync.php` |
| Rules about languages and translations | `app/Domains/Language`, `app/Domains/Translation` |
| How an address gets its language | `app/Domains/Routing/Strategies` |
| REST routes | `app/REST/Controllers/V1` |
| WP-CLI commands | `app/CLI/Commands` |
| Support for another plugin | `app/Integrations` |
| A page of the interface | `resources/react/src/pages` |
| The panel in the block editor | `resources/react/src/editor` |
| What is started, and in which order | `app/Core/Plugin.php`, `app/Providers` |

A class gets its dependencies through its constructor; the container creates them by type. Only
interfaces, shared instances and values that are no classes need an entry in a service provider.

## Worked example: an overview of menus

This adds a page that lists the menu locations of the theme and which languages have
[a menu of their own](MENUS.md#one-menu-per-language). It passes through every layer.

### 1. Service

What the feature knows lives in a class without any idea of REST or the interface.
`plugin/app/Content/MenuOverview.php`:

```php
<?php

declare(strict_types=1);

namespace Versolect\Content;

use Versolect\Domains\Language\Services\LanguageManager;

/**
 * Which languages have a menu of their own.
 */
final class MenuOverview
{
    public function __construct(private LanguageManager $languages)
    {
    }

    /**
     * @return list<array{location: string, name: string, menus: array<string, string>}>
     */
    public function all(): array
    {
        $overview = [];

        foreach (get_registered_nav_menus() as $location => $name) {
            $menus = [];

            foreach ($this->languages->enabled() as $language) {
                $menus[$language->code] = wp_get_nav_menu_name(
                    $language->isDefault ? $location : "{$location}___{$language->code}"
                );
            }

            $overview[] = ['location' => $location, 'name' => $name, 'menus' => $menus];
        }

        return $overview;
    }
}
```

### 2. REST route

A controller translates between HTTP and the service. It checks a capability, declares its
parameters, and returns data through `respond()`, which turns a `DomainException` into status 422.
`plugin/app/REST/Controllers/V1/MenusController.php`:

```php
<?php

declare(strict_types=1);

namespace Versolect\REST\Controllers\V1;

use Versolect\Content\MenuOverview;
use Versolect\Infrastructure\WordPress\WordPressContextInterface;
use Versolect\REST\Controller;
use WP_Error;
use WP_REST_Response;

/**
 * Menus per language.
 */
final class MenusController extends Controller
{
    public function __construct(WordPressContextInterface $wp, private MenuOverview $menus)
    {
        parent::__construct($wp);
    }

    public function register(): void
    {
        $this->route('/menus', 'GET', [$this, 'index'], [$this, 'canManage']);
    }

    public function index(): WP_REST_Response|WP_Error
    {
        return $this->respond(fn (): array => $this->menus->all());
    }
}
```

Add `MenusController::class` to the list in `app/Providers/RestServiceProvider.php`, and run
`composer dump-autoload` in `plugin/` after you have created classes.

A route that names a post or term checks it in its callback with `canEditObject()`: whether
somebody may use a route says nothing about a single object.

### 3. Test

`plugin/tests/php/Integration/MenuOverviewTest.php`:

```php
<?php

declare(strict_types=1);

namespace Versolect\Tests\Integration;

final class MenuOverviewTest extends IntegrationTestCase
{
    public function test_menus_per_language(): void
    {
        register_nav_menu('vl_main', 'Main');
        $menu = (int) wp_create_nav_menu('Vl German');
        set_theme_mod('nav_menu_locations', ['vl_main___de' => $menu]);

        $this->assertSame(401, $this->request('GET', '/menus')->get_status());
        $this->actAs('administrator');
        $locations = array_column($this->request('GET', '/menus')->get_data()['data'], null, 'location');
        unregister_nav_menu('vl_main');

        $this->assertSame(['en' => '', 'de' => 'Vl German', 'fr' => ''], $locations['vl_main']['menus']);
    }
}
```

```bash
bin/test-integration.sh --filter MenuOverviewTest
```

### Add a page to the interface

**Data.** Describe the answer and the request in `src/lib/api.ts`, and add a query to
`src/hooks/queries.ts`. All data from the server goes through TanStack Query.

```ts
// src/lib/api.ts
export interface MenuLocation {
  location: string;
  name: string;
  /** Name of the menu by language code; empty if the language has none. */
  menus: Record<string, string>;
}

// In the object "api":
menus: () => request<MenuLocation[]>('/menus'),
```

```ts
// src/hooks/queries.ts
export const useMenus = () => useQuery({ queryKey: ['menus'], queryFn: api.menus });
```

**Page.** Every page is a default export, uses the frame `Page`, and has a state for loading, for
errors, and for nothing to show. `src/pages/menus-page.tsx`:

```tsx
import { MenuIcon } from 'lucide-react';
import { Page } from '@/components/page';
import { Failure, Loading, Nothing } from '@/components/states';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useLanguages, useMenus } from '@/hooks/queries';
import { __ } from '@/lib/i18n';

export default function MenusPage() {
  const menus = useMenus();
  const { data: languages = [] } = useLanguages();

  return (
    <Page title={__('Menus')} description={__('Languages without a menu of their own use that of the default language.')}>
      {menus.isPending ? (
        <Loading />
      ) : menus.isError ? (
        <Failure error={menus.error} onRetry={() => void menus.refetch()} />
      ) : menus.data.length === 0 ? (
        <Nothing icon={MenuIcon} title={__('This theme has no menu locations')} />
      ) : (
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{__('Location')}</TableHead>
              {languages.map(({ code, nativeName }) => (
                <TableHead key={code}>{nativeName}</TableHead>
              ))}
            </TableRow>
          </TableHeader>
          <TableBody>
            {menus.data.map(({ location, name, menus: byLanguage }) => (
              <TableRow key={location}>
                <TableCell className="font-medium">{name}</TableCell>
                {languages.map(({ code }) => (
                  <TableCell key={code}>{byLanguage[code] || '–'}</TableCell>
                ))}
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}
    </Page>
  );
}
```

**Address.** Add the page to `VIEWS` in `src/App.tsx`. The key is the first part of the address,
here `admin.php?page=versolect#/menus`:

```tsx
menus: { view: lazy(() => import('@/pages/menus-page')), isForAdmins: true },
```

**Menu.** Add an entry to `src/features/navigation.ts`, in `translation()` for everybody who
writes, or in `administration()` for administrators. Sidebar and command palette both read it:

```ts
{ path: 'menus', label: __('Menus'), icon: MenuIcon },
```

`isForAdmins` and the menu only decide what is shown. What somebody may do is decided by the
permission of the REST route.

**Test.** `show()` renders a view with prepared answers. `src/pages/menus-page.test.tsx`:

```tsx
import { screen } from '@testing-library/react';
import { expect, it } from 'vitest';
import { languages, show } from '@/test/render';
import MenusPage from './menus-page';

it('lists the menu of every language', async () => {
  show(<MenusPage />, {
    'GET /languages': languages,
    'GET /menus': [{ location: 'primary', name: 'Main menu', menus: { en: 'Main', de: 'Haupt', ar: '' } }],
  });

  expect(await screen.findByRole('cell', { name: 'Haupt' })).toBeInTheDocument();
});
```

**Texts.** Run `bin/i18n.sh`, translate what it lists in `languages/versolect-de_DE.po`, and run it
again. A test fails while the German interface is incomplete.

## Further recipes

### Setting

1. Add a property with its default to `Domains/Settings/Entities/Settings.php`: constructor,
   `fromArray()` (which also validates stored values), `toArray()` and `schema()`.
2. Add it to `Settings` in `src/lib/api.ts` and to a tab of `src/pages/settings-page.tsx`.

`GET` and `PATCH /settings` and `wp versolect setting` read the schema and need no change.

### WP-CLI command

Add a public method to a class in `app/CLI/Commands`; its comment is the help. A new class is
registered in `app/CLI/CliRegistrar.php`. Call a service, as the REST controllers do.

### Database table

1. Implement `MigrationInterface` in `app/Infrastructure/Schema/Migrations`. `version()` is a
   number and a name, such as `0005_create_notes`, and never changes after a release.
2. Add it to the end of the list in `app/Providers/CoreServiceProvider.php`. It runs on activation
   and with the first request after an update.
3. Remove the table in `uninstall.php`.

Released migrations are not edited. To change a table, write another migration.

### Background job

1. Implement `JobHandlerInterface`: `type()` names the job, `handle()` does one part of the work
   within seconds.
2. Add the handler to `app/Providers/JobsServiceProvider.php`.
3. Order it with `Scheduler::push(MyHandler::type(), [$payload, …])`, one payload per part.

A job runs with the rights of the user who ordered it. A `DomainException` ends it, any other
error is tried again.

### Event

Domain services report what has happened with an event, for example `language.deleted`. React in
the `boot()` method of a provider:

```php
$container->get(EventDispatcherInterface::class)->listen(
    'language.deleted',
    static function (LanguageDeleted $event) use ($container): void {
        $container->get(NoteRepository::class)->removeLanguage($event->code);
    }
);
```

The events are in `app/Domains/Language/Events`. Changes of content are reported by the hooks of
WordPress and by [the actions of Versolect](PHP-API.md#actions).

### Integration with another plugin

1. Implement `IntegrationInterface` in `app/Integrations`: name, version, oldest supported
   version, and `register()`. `RankMath.php` is a small example.
2. Add it to `app/Providers/IntegrationsServiceProvider.php`.

An integration uses [the public filters](PHP-API.md#filters) only. Nothing else may refer to
the other plugin. Texts that are neither in a post nor in a custom field, such as the elements of
a page builder, come from a `TextProviderInterface` that is added to `MoreTexts`.

### Component

Take components from the registry of [shadcn/ui](https://ui.shadcn.com) instead of building them:

```bash
npx shadcn@latest add accordion
```

If it has a `Portal`, give it `container={portal()}` as the others in `src/components/ui`
do. Outside of the app it would have no styles.

### Language of the interface

```bash
cp plugin/languages/versolect.pot plugin/languages/versolect-fr_FR.po
bin/i18n.sh      # lists what is not translated
```

## Tests

| Kind | Where | For |
|------|-------|-----|
| Unit | `tests/php/Unit` | Rules without WordPress: container, routing, languages |
| Integration | `tests/php/Integration` | Everything that touches WordPress. The usual choice |
| Plugins | `tests/php/Plugins` | Integrations with the real WooCommerce, ACF, Elementor and SEO plugins |
| HTTP | `bin/test-http.sh` | Redirects, headers and complete pages |
| Component | `*.test.tsx` next to the code | The interface |

`IntegrationTestCase` creates the languages `en`, `de` and `fr` and offers:

| Method | Purpose |
|--------|---------|
| `post([...])`, `translated(['en' => 'about', 'de' => 'ueber'])` | Content, single or connected |
| `visit('/de/ueber/')` | Lets WordPress resolve a page; returns the redirect, if there is one |
| `actAs('editor')`, `request('GET', '/languages')` | REST requests with the rights of a role |
| `settings([...])` | Changes settings |

Every test runs in a transaction that is rolled back. Two rules keep the site safe:

- No `CREATE`, `ALTER` or `TRUNCATE` in a test: MySQL would commit everything before it.
- A test may not rely on content of the site.

`FakeAiProvider` stands in for language models. No test reaches a real one. The integrations are
tested twice: with small stand-ins in `tests/php/Support/Plugins`, which every site can run, and with
the real plugins. With a real plugin active, the tests with its stand-in are skipped.

### A site for tests

`bin/test-http.sh` and `bin/test-plugins.sh` change settings and activate plugins. Use a second site
for them, without content that matters:

1. Create a site in LocalWP, for example "versolect-tests", and link the plugin as shown under
   [Set up](#set-up).
2. Set `VERSOLECT_WP_PATH` to its WordPress folder. All scripts then use this site:

```bash
export VERSOLECT_WP_PATH="$HOME/Local Sites/versolect-tests/app/public"
bin/local-wp.sh plugin activate versolect
bin/test-http.sh
bin/test-plugins.sh      # installs missing plugins from WordPress.org
```

`bin/test-http.sh` checks the sitemaps of WordPress, so no SEO plugin may be active.

### Accessibility

The interface aims at WCAG 2.2 AA. After every component test, `src/test/setup.ts` checks what is on
the screen with axe. It cannot see colors, sizes or the focus: look at a new view with the keyboard,
at a width of 320 pixels, and in both themes.

## Release

1. Set the version in `plugin.php`, `app/Core/Plugin.php`, `resources/react/package.json` and
   `readme.txt`, and describe the changes there.
   `bin/build.sh` refuses to build if they differ.
2. Run `bin/i18n.sh`, `bin/check.sh --site`, `bin/test-http.sh` and `bin/test-plugins.sh`.
3. Run `bin/build.sh` and `bin/test-package.sh`, and install the ZIP on a fresh site.
4. Push, and start the workflow "Release" on GitHub (Actions > Release > Run workflow). It runs the
   checks once more, builds the ZIP and publishes it as the release `v<version>`, before 1.0 as a
   pre-release. The dialog behind the version at the bottom of the interface shows the number of
   this build and its commit.

Every website with Versolect then offers the new version, because `app/Infrastructure/WordPress/Updater.php` reads the
newest release: its tag has to be `v<version>`, and its ZIP `versolect-<version>.zip`. A plugin folder that
is a link, as in development, is not replaced.

WordPress.org does not allow updates from elsewhere. Before a submission there, remove that class and
the header `Update URI` in `plugin.php`.

[Plugin Check](https://wordpress.org/plugins/plugin-check/) must report neither errors nor warnings.
Where a rule does not fit, switch it off for this line only, and say why:
`// phpcs:ignore <rule> -- <reason>`. Read what a request sends with
`Infrastructure\WordPress\Request`.
