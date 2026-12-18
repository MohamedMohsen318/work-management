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

`public/build/manifest.json` has to exist or every page fails to render.

## Where things live

- `app/Http/Controllers` stays thin; `app/Services` holds the rules and the transactions; `app/Policies` the
  authorisation; `app/Observers` the auditing and the invariants; `app/Enums` the vocabulary (`UserRole`, `TeamKind`,
  `TicketStatus`, `TaskStatus`, `SprintStatus`, `TicketCategory`, `CommentVisibility`, `ClusterScope`, `ClusterStatus`).
- `app/Services/Activity/` holds the four activity recorders behind one `ActivityRecorder` interface. Nothing writes an
  activity row directly.
- `app/Support/Timeline.php` merges the activity rows and the comments into the timeline the ticket page shows.
- `app/Services/Reports/` holds the report classes, and `Reports/Exports/` the CSV, PDF and XLSX exporters.
- Routes: `routes/web.php` and `routes/console.php` are loaded by `bootstrap/app.php`; its `then` callback loads
  `reports-export.php`, `tasks.php` (which loads `tasks/*.php`), `tickets.php` (which loads `tickets/*.php`),
  `components.php` and `client-accounts.php`. A route file that is not loaded from one of these answers 404.
- Tests: `tests/Feature`, `tests/Unit`, `tests/Arch`. `phpunit.xml` points them at `mohsen_test`.

## How a file is shaped

One request walks the same path every time: route, thin controller, one service per domain, a form request for the
input, the model with its relations in a trait, an enum for the vocabulary, an event for the side effect, a view named
after its domain. A new file that does not fit a section should copy the nearest existing example rather than invent a
shape.

- The controller authorises and hands over. It does not decide anything.
- The service owns the rule and the transaction. If a method writes more than one row, it runs inside
  `DB::transaction` and returns the model from inside the closure.
- The form request owns the validation. The policy owns who may do it.
- The model keeps its relations in a `<Model>Relations` trait and its behaviour in capability traits.
- An enum is the source of truth for a set of values; the column stores the string value.
- A side effect is an event with a listener named after the verb and the object.

## Naming

| Thing | Convention | Example here |
|---|---|---|
| Model | singular PascalCase | `Ticket`, `Sprint`, `IssueCluster` |
| Table | snake_case plural | `tickets`, `sprint_activities`, `user_events` |
| Pivot | singular_singular | `task_assignee`, `ticket_follower` |
| Service | `<Domain>Service` | `TicketService`, `SprintService` |
| Form request | `<Domain>Request` | `TicketRequest`, `ReportFilterRequest` |
| Policy | `<Model>Policy` | `TicketPolicy`, `SprintPolicy` |
| Event | `<Subject><PastTense>` | `TicketResolved` |
| Listener | `<Verb><Object>` | `SendWeeklyReport` |
| Relations trait | `<Model>Relations` | `TicketRelations` |
| Enum case | PascalCase, snake value | `TaskStatus::InProgress` |
| Controller action | a REST verb, else a verb | `store`, `updateStatus`, `handoff` |
| Test method | `test_` + a snake_case sentence | `test_a_member_never_sees_another_teams_ticket` |
| Lang key | snake_case, grouped per feature | `tickets.resolved_at` |
| View folder | lowercase domain, `<domain>/<resource>` | `reports/tasks.blade.php` |
| Route name | `<area>.<resource>.<action>` | `tickets.show`, `reports.sprints` |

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
- **Casts** go in the `casts()` method, never in a property. Money is `decimal:2`.
- **Global classes** in namespaced code are written fully qualified (`\Throwable`, `\RuntimeException`) or imported. A
  file with no namespace uses the bare name and no `use` line, which would be a no-op and a PHP warning.
- **No new package** without a written reason.
- Do not edit `.github/workflows` unless the change is about CI.

## Traps

- A handoff (operations to technical) needs a note and is refused while the ticket has open tasks; a return needs a
  reason and is refused while it has active tasks. Read `TicketWorkflowService::guard` before touching a status move.
- Closing a ticket with open tasks is the owner's alone, and needs a reason of at least 10 characters
  (`TicketClosureGuard`).
- Review both the controller authorisation and the report query scope before changing a report. Report building and
  export are separate.
- `SendWeeklyReport` exists but is not scheduled (K-2 in [docs/status.md](docs/status.md)).
- Registration is closed: `/register` answers 404, and accounts are created by the owner on the users page.
- Demo accounts use the domain `workmangment.test`, and the database is called `WorkMangment`; both spellings are
  intentional.
- When two documents disagree, the code wins, then [docs/architecture.md](docs/architecture.md) and
  [docs/database.md](docs/database.md), then [README.md](README.md), then [docs/status.md](docs/status.md).

## Tests

Every change ships with tests (`tests/Feature`, `tests/Unit`). Run the whole suite before you push, and write the result
you saw in the pull request (do not copy numbers from another run). The concurrency tests need real MySQL.

## Pull requests

- Branch from `main`, keep a pull request to one concern.
- Commit message: `<area>: <what changed and why>`.
- Describe what you did not verify. Documentation changes in the same pull request as the behaviour it describes.
- Run the suite and report what you actually saw, including what you could not run. Update the documents above if
  behaviour changed.
