# AGENTS.md

Instructions for AI coding agents and for people who work like one. Humans: read [CONTRIBUTING.md](CONTRIBUTING.md); this file is the short version plus traps.

## What this is

Mohsen Work Management: Laravel 12, PHP `^8.2`, MySQL, server-rendered Blade with Alpine, Tailwind and Vite, Arabic and English with RTL. Map of the code: [docs/architecture.md](docs/architecture.md). Tables: [docs/database.md](docs/database.md).

## Commands

```bash
php vendor/bin/phpunit        # the suite; needs MySQL database mohsen_test
composer lint                 # pint --test
composer fix                  # pint
npm run build
```

Use `composer analyse` for PHPStan/Larastan and `composer check` for lint, analysis and tests. Do not add dependencies without a written reason.

## Layout

- `app/Http/Controllers` thin; `app/Services` hold the logic and the transactions; `app/Policies` hold authorisation; `app/Observers` and `app/Listeners` do auditing and notifications; `app/Enums` hold `UserRole`, `TicketStatus`, `TaskStatus`, `SprintStatus`, `TicketCategory` and the rest.
- Routes: `routes/web.php` and `routes/console.php` are loaded by `bootstrap/app.php`; its `then` callback loads `reports-export.php`, `tasks.php` (which loads `tasks/*.php` and `tickets.php`, which loads `tickets/*.php`), `components.php` and `client-accounts.php`. A new route file must be loaded from one of these or it returns 404.
- Tests: `tests/Feature`, `tests/Unit`; `phpunit.xml` points at `mohsen_test`.

## Rules

1. A record outside the user's scope is a 404 (`visibleTo`, `canBeSeenBy`, route-model binding); a visible record the user may not change is a 403 (Policy). No `Gate::before`.
2. Business rules live in services, inside `DB::transaction`, with `lockForUpdate()` where rows race. Sprint completion locks the sprint, then its unfinished tasks, then the destination sprint. Keep that order.
3. Never edit a migration that has run. Enums are string columns (`tickets.category`, `tickets.status`, ...), not DB enums.
4. No `{!! !!}` in views. User text is escaped; rich text goes through `RichText::render`.
5. Every visible string in `lang/ar` and `lang/en`. Keep RTL working.
6. Use fully qualified global class names in namespaced code, such as `\Throwable` and `\RuntimeException`, or import the class explicitly.
7. Do not add `Gate::before`, do not weaken `EnvironmentGuard`, do not point tests at any database other than `mohsen_test`.
8. Registration is closed (`/register` is 404). Clients are created by an admin at `/admin/clients/create`.
9. Do not change `.github/workflows` unless asked.

## Traps

- Review both the controller authorization and report query scope before changing reports. Report building and export are separate; see `docs/architecture.md`.
- `SendWeeklyReport` exists but is not scheduled (K-4).
- Demo accounts use the domain `workmangment.test` and the database is called `WorkMangment`; both spellings are intentional.
- Docs: when two documents disagree, the code wins, then `docs/architecture.md` and `docs/database.md`, then `README.md`, then `docs/status.md`. Files in `docs/archive/` and old `docs/handoff` notes describe the past.

## Before you finish

Run the suite and report what you actually saw. Say what you could not run. Update the docs named in `docs/handoff/docs.md` if behaviour changed.
