# Mohsen Work Management

Tickets, tasks, backlog and sprints for technical and operations teams, with performance reports, notifications, roles and a full Arabic / English interface (RTL aware). A customer can follow one ticket from a link, without logging in. Logo: **M.M.G.**

Arabic copy: [docs/README.ar.md](docs/README.ar.md). Adapted from the original docs snapshot and checked against `refactor/tasks` at `2fd4251`, with later task and report changes noted from the local delivery records.

## Screenshots

No screenshots are committed yet: the application could not be started to take them. To add them, seed the demo data (below), sign in as `admin@workmangment.test`, and capture the overview, a ticket page, the sprint page, a report and the public ticket page (`/s/{token}`).

## Stack

From `composer.json` (required version, then the version locked in `composer.lock`):

| Part | Version |
|---|---|
| PHP | `^8.2` (the logged test runs used PHP 8.2.12) |
| Laravel | `^12.74`, locked 12.77.0 |
| `mpdf/mpdf` (PDF) | `^8.3`, locked v8.3.2 |
| `openspout/openspout` (XLSX) | `^4.28`, locked v4.28.5 |
| `symfony/html-sanitizer` (rich text) | `^7.4`, locked v7.4.25 |
| Dev: PHPUnit, Pint | `^11.0` (11.5.58), `^1.13` (v1.30.7) |
| Front-end (`package.json`) | Vite `^5.4`, Tailwind CSS `^3.4`, Alpine.js `^3.14`, Chart.js `^4.4`, Lucide `^0.441`, TipTap `^3.35` |

Server-rendered Blade views; no separate API. PHP 8.4 has not been tried.

## Requirements

- **PHP 8.2 or newer** with the extensions the locked packages need: `ctype`, `dom`, `fileinfo`, `filter`, `gd` (mPDF), `hash`, `iconv`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `session`, `tokenizer`, `xmlreader`, `xmlwriter`, `zip` (OpenSpout), `zlib`; plus `pdo_mysql` and `intl`, which Laravel's `Number::fileSize` needs for attachment sizes (`Attachment::humanSize`) but `composer.json` does not declare yet. Run `composer check-platform-reqs` on your machine.
- **MySQL** (utf8mb4) for the app and tests. `.env.example` is set to MySQL.
- **Composer 2** and **Node.js with npm** (to build the assets).

## Install

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Windows PowerShell: `Copy-Item .env.example .env`. `storage/framework/views`, `storage/framework/cache/data`, `storage/framework/sessions`, `storage/logs` and `bootstrap/cache` must exist; the snapshot has them, a fresh clone may not (the error is "Please provide a valid cache path").

### Environment

`.env.example` documents every key. The ones to set:

| Key | Notes |
|---|---|
| `DB_CONNECTION` | `mysql` in the example. Set the host, port, database, username and password for your environment. |
| `DB_DATABASE` | the team uses `WorkMangment` (the spelling is intended). |
| `APP_LOCALE` | `ar` or `en` (default `ar`); a user's saved language wins. |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database` in the example: no extra service needed. |
| `MAIL_MAILER` | `log` writes mail to `storage/logs`; set SMTP for real mail. |
| `DEMO_ACCOUNTS`, `DEMO_GUEST_ENABLED` | Independent switches; leave both `false` except on a dedicated demo. The first also requires `DEMO_ACCOUNTS_PASSWORD`; the guest uses `DEMO_GUEST_PASSWORD`. |

### Database and seed

```bash
# MySQL: create the databases first
#   CREATE DATABASE WorkMangment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
#   CREATE DATABASE mohsen_test  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
php artisan migrate
php artisan db:seed     # local demo data only; set a private SEED_PASSWORD first
```

`UserSeeder` creates 16 local demo accounts on `workmangment.test`. For local testing with both public demo flags off, set a private `SEED_PASSWORD` in `.env` before seeding; if unset, the seeder generates random passwords. The administrator is never included in the public demo roster. Do not seed production data with these demo seeders. Schema: [docs/database.md](docs/database.md).

### Assets and run

```bash
npm ci
npm run build           # or: npm run dev
php artisan serve       # http://127.0.0.1:8000
php artisan queue:work  # notifications and mail
php artisan schedule:work   # reminders, escalation, housekeeping
```

## Tests

```bash
php vendor/bin/phpunit
```

`phpunit.xml` sets `APP_ENV=testing` and `DB_DATABASE=mohsen_test`; `tests/Support/EnvironmentGuard.php` stops the run if either is different, because the tests wipe that database. Host, user and password come from your `.env`. `composer test` clears the config cache first. `composer lint` runs Pint (style, no changes). `composer analyse` runs PHPStan/Larastan; `composer check` runs lint, analysis and tests.

The owner reported 1,664 tests and 10,982 assertions passing on 16 December 2026 before committing the report refactor (`6b1bab8`). GitHub Actions is configured in `.github/workflows/ci.yml`; this result was from a local run.

## Domain

- **Tickets.** A piece of work reported by or for a customer: technical or operations, a priority, one of 12 categories, a team, assignees, followers, comments with `@mentions`, files, links, reminders, a status history and a resolution (result and summary). It can be a private **draft**, or **archived** after it is resolved. Time spent with each party (Tech, Operations, Customer) is computed from the status history.
- **Tasks.** Planned work with a checklist, points, assignees, files, links and reminders. Statuses run from `draft` to `completed` or `cancelled`. Overdue tasks are escalated automatically; a blocked task inside a sprint shows on the stalled-tasks page.
- **Backlog.** Tasks with no sprint. A manager moves them into a sprint of the same team.
- **Sprints.** A time box of one team. A team can have only one active sprint (a unique index enforces it). Completing a sprint carries unfinished tasks to the next sprint or back to the backlog.
- **Reports.** Ticket, task and sprint performance pages; ticket export as CSV, PDF (up to 500 tickets) and XLSX (up to 2000); a per-person achievement report for 7 or 30 days as PDF or XLSX.
- **Notifications.** In-app and e-mail, queued, rendered in the recipient's language; reminders are delivered by the scheduler.
- **Public ticket page.** `/s/{token}`: a 48-character token, optional expiry, no login; it shows a fixed whitelist of fields (`TicketShareService::publicView`).
- **Administration.** Users page (admin), client accounts (admin), activity log (admin), components gallery (admin).

## Roles

From `App\Enums\UserRole`, the policies in `app/Policies`, and the gates in `AuthorizationServiceProvider`. There is no `Gate::before`: nobody bypasses the policies, and notifications stay private even for admins.

| Capability | `admin` | `project_manager` | `team_member` | `stakeholder` (client) |
|---|:--:|:--:|:--:|:--:|
| Sees tickets | all | all | own team, plus tickets they created, are assigned to or follow | only tickets they follow |
| Sees tasks, sprints, backlog | all | all | own team, plus own (tasks: assigned too) | none (403) |
| Create tickets and tasks, comment | yes | yes | yes | no |
| Edit a ticket or task | all | all | created by or assigned to them | no |
| Delete tickets and tasks | yes | yes | no | no |
| Create, activate, complete, cancel sprints; move backlog; move stalled tasks | yes | yes | no | no |
| Share a ticket with a client | yes | yes | if assigned | no |
| Report pages | yes | yes | own team | none |
| Export tickets (CSV, PDF, XLSX) | yes | yes | no | no |
| Achievement report | own and anyone's | own | own | none |
| Users page, client accounts, activity log, components | yes | no | no | no |
| Delete a sprint | policy only; no route exists | no | no | no |

An admin cannot change their own role, and the last active admin can never be removed. Registration is closed: `/register` answers 404 (decision D-2); an admin creates a client account at `/admin/clients/create`. How accounts for the other roles are created is **not confirmed**: the Users page lists and edits accounts only, and no create screen was found. Items outside a person's scope answer 404, not 403.

## Architecture

```mermaid
flowchart LR
    R["routes/web.php + loaders<br/>(named routes)"] --> M["Middleware: SecurityHeaders, SetLocale,<br/>EnsureUserIsActive, EnsureNotGuest,<br/>LogRequestContext, EnsureRole"]
    M --> B["Route binding<br/>Ticket / Task / Sprint::visibleTo<br/>(out of scope = 404)"]
    B --> F["FormRequest<br/>StoreTicketRequest, StoreSprintRequest, ..."]
    F --> C["Controllers<br/>TicketController, TaskController,<br/>SprintController, BacklogController"]
    C --> P["Policies<br/>TicketPolicy, TaskPolicy, SprintPolicy,<br/>UserPolicy"]
    C --> S["Services<br/>TicketService, TaskService, SprintService,<br/>BacklogService, report classes"]
    S --> A["ActivityLogService<br/>+ TicketObserver, TaskObserver, SprintObserver"]
    S --> E["Events -> SendWorkItemNotifications<br/>-> NotificationService -> WorkItemNotification"]
    S --> D[("MySQL<br/>tickets, tasks, sprints, ...")]
    C --> V["Blade views + components<br/>lang/ar, lang/en"]
```

File: `bootstrap/app.php`, `app/Providers/AuthorizationServiceProvider.php`. Request lifecycle, nine flows, sprint lock order and presentation layer: [docs/architecture.md](docs/architecture.md).

## Known issues

From the code of this snapshot (details and files in `docs/architecture.md`, section 5):

- **K-2 (N-01)** `notifications/show.blade.php` shows team, assignees and activity to a client who follows the ticket.
- **K-3** The sidebar shows Tasks, Backlog, Sprints and reports to clients, who get 403.
- **K-4** `SendWeeklyReport` is not scheduled in `routes/console.php`.
- **K-5** `.env.example` mentions a `docker-compose` file that does not exist.
- `ext-intl` is not declared in `composer.json`.
- Not done: manual browser check, a run on a real server, `composer check-platform-reqs`.

## Documentation

| Document | What it is |
|---|---|
| [docs/architecture.md](docs/architecture.md) | request lifecycle, the nine flows, sprint lock order, presentation layer |
| [docs/database.md](docs/database.md) | tables, relationships, unique indexes, enums as columns |
| [docs/operations-guide.md](docs/operations-guide.md) | local Windows setup, environment, queue and scheduler, a short Linux outline |
| [docs/git-workflow.md](docs/git-workflow.md), [CONTRIBUTING.md](CONTRIBUTING.md), [AGENTS.md](AGENTS.md) | working on the code |
| [docs/publishing-checklist.md](docs/publishing-checklist.md), [docs/repo-cleanup.md](docs/repo-cleanup.md) | before making the repository public |
| [docs/status.md](docs/status.md), [docs/backlog.md](docs/backlog.md) | current state and open work |
| [docs/glossary.md](docs/glossary.md) | English / Arabic terms |

Historical, kept for reference and listed for removal in `docs/repo-cleanup.md`: `docs/handoff/`, `docs/qa/`, `docs/archive/`, `docs/closure-2026-12-15.md`, `docs/upgrade/`. When they disagree with the code, `docs/architecture.md` or `docs/database.md`, they are wrong.

## License

MIT (`composer.json`).
