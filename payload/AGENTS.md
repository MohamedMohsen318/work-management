# AGENTS.md

Instructions for AI coding agents, and for people who work like one. Humans: read [CONTRIBUTING.md](CONTRIBUTING.md);
this file is the short version plus the traps.

## What this is

Mohsen Work Management: Laravel 12, PHP `^8.2`, MySQL 8.0.16+, server-rendered Blade with Alpine, Tailwind and Vite,
Arabic and English with RTL. Map of the code: [docs/architecture.md](docs/architecture.md). Tables:
[docs/database.md](docs/database.md).

## Commands

```bash
php vendor/bin/phpunit        # the suite; needs the MySQL database mohsen_test
composer lint                 # pint --test (style check, changes nothing)
composer fix                  # pint (applies the style)
composer analyse              # PHPStan / Larastan
composer check                # lint, analysis and the tests
npm ci && npm run build       # the assets; public/build/manifest.json must exist or every page fails
```

## Layout

- `app/Http/Controllers` thin; `app/Services` hold the rules and the transactions; `app/Policies` authorisation;
  `app/Observers` auditing and invariants; `app/Enums` the vocabulary (`UserRole`, `TeamKind`, `TicketStatus`,
  `TaskStatus`, `SprintStatus`, `TicketCategory`, `CommentVisibility`, `ClusterScope`, `ClusterStatus`, ...).
- `app/Services/Activity/` is the four activity recorders behind one `ActivityRecorder` interface; nothing writes an
  activity row directly.
- `app/Support/Timeline.php` merges the activity rows and the comments into the timeline the ticket page shows.
- `app/Services/Reports/` holds the report classes and `Reports/Exports/` the CSV, PDF and XLSX exporters.
- Routes: `routes/web.php` and `routes/console.php` are loaded by `bootstrap/app.php`; its `then` callback loads
  `reports-export.php`, `tasks.php` (which loads `tasks/*.php`), `tickets.php` (which loads `tickets/*.php`),
  `components.php` and `client-accounts.php`. A route file that is not loaded from one of these answers 404.
- Tests: `tests/Feature`, `tests/Unit`, `tests/Arch`; `phpunit.xml` points at `mohsen_test`.

## Rules

1. A record outside the person's scope is a 404 (`visibleTo`, `canBeSeenBy`, route-model binding); a visible record they
   may not change is a 403 (Policy). No `Gate::before`.
2. Business rules live in services, inside `DB::transaction`, with `lockForUpdate()` where rows race. Sprint completion
   locks the sprint, then its unfinished tasks, then the destination sprint. Keep that order.
3. Never edit a migration that has run. Enum values are string columns, not database enums.
4. No `{!! !!}` in views. User text is escaped; rich text goes through `RichText::render`.
5. Every visible string in `lang/ar` and `lang/en`. Keep RTL working.
6. Use fully qualified global class names in namespaced code (`\Throwable`, `\RuntimeException`), or import the class.
7. Do not add `Gate::before`, do not weaken `EnvironmentGuard`, do not point tests at any database but `mohsen_test`.
8. Registration is closed (`/register` answers 404). Accounts are created by the owner on the users page.
9. Do not change `.github/workflows` unless asked.

## Traps

- A handoff (operations -> technical) needs a note and is refused while the ticket has open tasks; a return needs a
  reason and is refused while it has active tasks. Read `TicketWorkflowService::guard` before touching a status move.
- Closing a ticket with open tasks is the owner's alone, and needs a reason of at least 10 characters
  (`TicketClosureGuard`).
- Review both the controller authorisation and the report query scope before changing a report. Report building and
  export are separate.
- `SendWeeklyReport` exists but is not scheduled (K-2 in [docs/status.md](docs/status.md)).
- Demo accounts use the domain `workmangment.test`, and the database is called `WorkMangment`; both spellings are
  intentional.
- Docs: when two documents disagree, the code wins, then `docs/architecture.md` and `docs/database.md`, then
  `README.md`, then `docs/status.md`.

## Before you finish

Run the suite and report what you actually saw. Say what you could not run. Update the documents above if behaviour
changed.
