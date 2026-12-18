# Contributing

Mohsen Work Management is a Laravel 12 application (PHP `^8.2`, MySQL 8.0.16+). Read [README.md](README.md) first, then
[docs/architecture.md](docs/architecture.md) and [docs/database.md](docs/database.md). The Arabic README is
[docs/README.ar.md](docs/README.ar.md).

## Set up

Follow "Install" in the README, then [docs/operations-guide.md](docs/operations-guide.md). The test database is
`mohsen_test` on MySQL; `phpunit.xml` and `EnvironmentGuard` refuse to run against anything else.

## Commands

| Command | What it does |
|---|---|
| `php vendor/bin/phpunit` | the full suite (the command to quote in a pull request) |
| `composer test` | `artisan config:clear`, then the suite |
| `composer lint` | `vendor/bin/pint --test` (style check, no changes) |
| `composer fix` | `vendor/bin/pint` (applies the style) |
| `composer analyse` | PHPStan / Larastan |
| `composer check` | lint, analysis and the tests |
| `npm run build` | the Vite build (`npm run dev` for development) |

## Rules for code

- **Thin controllers.** Logic lives in `app/Services`; anything that changes several rows runs in `DB::transaction`, and
  rows that race are locked with `lockForUpdate()`. Follow the lock order in
  [docs/architecture.md](docs/architecture.md) (sprint, then its tasks, then the destination sprint).
- **Authorisation.** Use the existing policies and `UserRole`. Never add `Gate::before`. A record outside the person's
  scope is a **404** (route-model binding through `visibleTo`); a record they can see but may not change is a **403**.
- **Lists and counts** go through `visibleTo`, otherwise somebody sees data outside their team.
- **Enums** are string columns cast to a backed enum (`app/Enums`). A new case needs a translation in `lang/ar` and
  `lang/en`, and a migration if a column has to accept it.
- **Migrations.** Never edit one that has run; add a new one. Every phase of the rewrite has a documented `down()`.
- **Views.** No `{!! !!}` (rich text goes through `RichText::render`; `RichTextFlowTest` checks this). Do not write
  component tags or directives inside Blade comments.
- **Text.** Every user-visible string exists in Arabic and English, and the layout must still work in RTL. Arabic
  wording follows `lang/ar` and [docs/glossary.md](docs/glossary.md).
- **Activity.** Record a business event through `ActivityRecorder`, never by inserting into a table.
- **Dates.** For a column that holds a time, compare a date-only value with `whereDate`.
- **No new package** without a written reason.
- Do not edit `.github/workflows` unless the change is about CI.

## Tests

Every change ships with tests (`tests/Feature`, `tests/Unit`). Run the whole suite before you push, and write the result
you saw in the pull request (do not copy numbers from another run). The concurrency tests need real MySQL.

## Pull requests

- Branch from `main`, keep a pull request to one concern.
- Commit message: `<area>: <what changed and why>`.
- Describe what you did not verify. Documentation changes in the same pull request as the behaviour it describes.
