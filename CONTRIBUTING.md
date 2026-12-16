# Contributing

Mohsen Work Management is a Laravel 12 application (PHP `^8.2`, MySQL). Read [README.md](README.md) first, then [docs/architecture.md](docs/architecture.md) and [docs/database.md](docs/database.md). The Arabic README is [docs/README.ar.md](docs/README.ar.md).

## Set up

Follow "Install" in the README, then `docs/operations-guide.md`. The test database is `mohsen_test` on MySQL; `phpunit.xml` and `EnvironmentGuard` refuse to run against anything else.

## Commands (the ones the project defines)

| Command | What it does |
|---|---|
| `php vendor/bin/phpunit` | the full suite (this is the command to quote in a PR) |
| `composer test` | `artisan config:clear`, then `php vendor/bin/phpunit` |
| `composer lint` | `vendor/bin/pint --test` (style check, no changes) |
| `composer fix` | `vendor/bin/pint` (applies the style) |
| `npm run build` | Vite build (`npm run dev` for development) |

Use `composer analyse` to run PHPStan/Larastan, or `composer check` to run lint, static analysis and the tests.

## Rules for code

- **Thin controllers.** Logic lives in `app/Services`; anything that changes several rows runs in `DB::transaction`, and rows that race are locked with `lockForUpdate()`. Follow the lock order in [docs/architecture.md](docs/architecture.md) (sprint, then its tasks, then the destination sprint).
- **Authorisation.** Use the existing Policies and `UserRole`. Never add `Gate::before`. A record outside the user's scope is a **404** (route-model binding through `visibleTo` / `canBeSeenBy`); a record the user can see but may not change is a **403** (Policy).
- **Lists and counts** must go through `visibleTo`, otherwise a client or a member of another team sees other people's data.
- **Enums** are string columns cast to a backed enum (`app/Enums`). Add a case with a migration if a column needs it, and a translation in `lang/ar` and `lang/en`.
- **Migrations.** Never edit one that has run; add a new one.
- **Views.** No `{!! !!}` (rich text goes through `RichText::render` in `components/rich-text.blade.php`; `RichTextFlowTest` checks this). Do not write component tags or directives inside Blade comments.
- **Text.** Every user-visible string exists in Arabic and English, and the layout must still work in RTL. Arabic wording follows `lang/ar` and [docs/glossary.md](docs/glossary.md).
- **Namespaced code.** Write global classes fully qualified, inline (`\Throwable`, `\RuntimeException`). A bare `catch (Throwable $e)` inside a namespace with no import does not catch anything; write `catch (\Throwable $e)`.
- **Dates.** For a column that holds a time, compare a date-only value with `whereDate`.
- **No new package** without a written reason.
- Do not edit `.github/workflows` unless the change is about CI.

## Tests

Every change ships with tests (`tests/Feature`, `tests/Unit`). Run the whole suite before you push, and write the result you saw in the PR (do not copy numbers from another run). Tests that need real row locks (`tests/Feature/Qa/ConcurrencyTest`) need MySQL.

## Pull requests

- Branch from `main`, keep a PR to one concern, and fill in the PR template.
- Commit message: `<area>: <what changed and why>`.
- Describe what you did not verify. Docs change in the same PR as the behaviour they describe (see the table in `docs/handoff/docs.md`).
- Git commands for day-to-day work: [docs/git-workflow.md](docs/git-workflow.md).

## Reporting issues

Use the issue templates under `.github/ISSUE_TEMPLATE`. For a security problem, do not open a public issue: contact the project owner directly.
