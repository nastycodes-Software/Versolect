# Contributing

[docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) explains how to set up the project and how to add a
feature. This page is about what a change has to fulfil.

## Before you send a change

1. Start a branch from `main`.
2. Add tests: PHPUnit for PHP, Vitest for the interface.
3. Update the documentation. A test checks that every public function, filter and action is described.
4. Run `bin/i18n.sh` if you have changed texts.
5. Run `bin/check.sh --site`.

`main` contains only code that works: no commit with a known defect, a stub, or a disabled test.

## Paid plugins

ACF PRO and Elementor Pro need a license of their own, so the project does not test them: repeaters,
flexible content, ACF blocks, options pages and theme templates run against stand-ins only.

If you have a license, you can help. Install the plugin on a
[site for tests](docs/DEVELOPMENT.md#a-site-for-tests), try the features above, and report what you
find together with the version. Never commit files or license keys of a paid plugin.

## Commits

One subject per commit, together with its tests and documentation. Messages follow
[Conventional Commits](https://www.conventionalcommits.org):

```
feat(routing): translate URL bases

- Support post types, taxonomies and authors
- Redirect the original base to the translated one
```

- **Types:** `feat`, `fix`, `perf`, `refactor`, `test`, `docs`, `build`, `ci`, `chore`.
- **Scope:** the part of the plugin, such as `routing`, `rest`, `ui` or `editor`. Leave it out if
  the change concerns the whole project.
- **Subject:** imperative, lower case, no period, at most 72 characters with type and scope.
- **Body:** optional. Bullet points for what the subject does not say, wrapped at 72 characters.

## Code

**PHP**

- PSR-12 and `declare(strict_types=1);`, lines of at most 140 characters. PHPStan runs on level 6.
- Domain services contain the rules. REST, WP-CLI and the interface only call them.
- Dependencies come through the constructor. Interfaces are bound in a service provider.
- A violated rule ends in `DomainException::raise(__('…', 'versolect'))`, with a message that helps the user.
- Every REST route checks a capability, and the rights for each object it is given.
- Every SQL statement with a value is prepared.

**TypeScript**

- `strict`, without `any`.
- Components come from shadcn/ui. Data from the server goes through TanStack Query.
- Every view shows a state for loading, for errors, and for nothing to show.
- Texts for people go through `__()` or `_n()`, as literals.

**Comments** say why something is done, not what the code does.
