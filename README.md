# Mohsen Work Management

Work management for a service company: tickets, tasks, backlog, sprints, reports and notifications, in Arabic and
English (RTL aware), with a read-only share link for the customer instead of an account. Logo: **M.M.G.**

Arabic copy: [docs/README.ar.md](docs/README.ar.md).

![The ticket page: status, both comment threads, the timeline and the recurrence](docs/screenshots/04-ticket-page.png)

## What it does

A ticket is a piece of work reported by or for a company. Operations teams own the customer relationship, the technical
team does the engineering, and a ticket moves between them with a written note each way. Everything that happens to a
ticket is on one timeline: the status moves, the assignments, the comments, the files and the resolution.

| Screen | What is on it |
|---|---|
| Overview (`/`) | The signed-in person's own dashboard: their work, their counts, the status cards |
| Tickets (`/tickets`) | The list, split into company tickets and general tickets, with filters and the health card |
| Ticket (`/tickets/TKT-1001`) | Status, people, due date, both comment threads, the timeline, files, links, reminders, recurrence, resolution |
| Tasks (`/tasks`) | The task list, the workload page, the stalled-task page |
| Backlog (`/backlog`) | Tasks without a sprint, and the move into a sprint of the same team |
| Sprints (`/sprints`) | One time box per team, activate, complete, carry unfinished work forward |
| Clusters (`/clusters`) | Recurrence clusters: one company's own problem, or a system-wide one across companies |
| Companies (`/companies`) | The company list, merge, status, contacts |
| Reports (`/reports/...`) | Ticket, task and sprint performance, company, recurrence, system and handoff reports, with PDF / XLSX / CSV export |
| Activity (`/activity`) | The central activity log |
| Users (`/users`) | Accounts, roles, teams, activation (owner only) |
| Notifications (`/notifications`) | The in-app bell and the list |
| Public ticket (`/s/{token}`) | The read-only page a customer sees, no login |

| | |
|---|---|
| ![Sign in](docs/screenshots/01-sign-in.png) | ![Overview](docs/screenshots/02-overview.png) |
| ![Ticket list](docs/screenshots/03-ticket-list.png) | ![Clusters](docs/screenshots/05-clusters.png) |
| ![Companies](docs/screenshots/06-companies.png) | ![Reports](docs/screenshots/07-reports.png) |

![The public ticket page a customer opens from the share link](docs/screenshots/08-public-ticket.png)

The screenshots come from a local run of the demo data in this repository (the section "Demo data" below). The public
page was captured from a demo link minted on that local database for the screenshot.

## Roles

Five roles, and a role always agrees with the kind of its team. There is no read-only role and no `Gate::before`:
nobody bypasses a policy.

| Role | Team | What it does |
|---|---|---|
| `owner` | none | Everything: every ticket, every report, the users page, the components gallery. The only role that may close a ticket while a task of it is still open, and it must write the reason. |
| `technical_team_manager` | technical | Runs the technical team: picks tickets up, returns them to operations, manages sprints and the backlog |
| `operations_team_manager` | operations | Runs the operations team: opens tickets, hands them to the technical team, updates the customer, resolves |
| `technical_team_member` | technical | Works the tickets of its team and the tasks assigned to it |
| `operations_team_member` | operations | Works the operations side of a ticket and the tasks assigned to it |

Two team kinds decide who holds a ticket: `technical` and `operations`. A ticket in `open`, `waiting_for_operations` or
`waiting_for_customer_response` is held by operations; a ticket in `in_progress`, `waiting_for_technical` or `reopened`
is held by the technical team. The full table is in [docs/architecture.md](docs/architecture.md).

## Stack

From `composer.json` and `package.json`, with the version `composer.lock` pins:

| Part | Version |
|---|---|
| PHP | `^8.2` (tested on 8.4.28 locally; CI pins 8.2) |
| Laravel | `^12.74`, locked v12.77.0 |
| `mpdf/mpdf` (PDF export) | `^8.3`, locked v8.3.2 |
| `openspout/openspout` (XLSX export) | `^4.28`, locked v4.28.5 |
| `symfony/html-sanitizer` (rich text) | `^7.4`, locked v7.4.27 |
| Dev: PHPUnit, Pint, Larastan | 11.5.58, 1.30.7, 3.16.0 |
| Front end | Vite 5, Tailwind 3, Alpine 3, Chart.js 4, Lucide, TipTap 3 |

Server-rendered Blade with thin controllers, services that hold the business rules inside database transactions,
policies for authorisation and string-backed enums for every vocabulary. No JSON API.

## Requirements

- **PHP 8.2 or newer** with `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd` (mPDF), `hash`, `iconv`, `intl`
  (`Number::fileSize`, used for attachment sizes), `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `pdo_mysql`,
  `session`, `tokenizer`, `xmlreader`, `xmlwriter`, `zip` (OpenSpout), `zlib`.
- **MySQL 8.0.16 or newer** (the migrations refuse to run below it), `utf8mb4`.
- **Composer 2** and **Node.js with npm** for the assets.

## Install

```bash
git clone <this repository> work-management && cd work-management
composer install
cp .env.example .env
php artisan key:generate
```

Create the two databases and point `.env` at the first one:

```sql
CREATE DATABASE WorkMangment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE mohsen_test  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```bash
php artisan migrate --seed
npm ci
npm run build
php artisan serve          # http://127.0.0.1:8000
php artisan queue:work     # mail and notifications
php artisan schedule:work  # reminders, escalation, housekeeping
```

`storage/framework/{views,cache/data,sessions}`, `storage/logs` and `bootstrap/cache` must exist. The full first-run
checklist, including the first owner account, is [docs/publishing-checklist.md](docs/publishing-checklist.md).

## Demo data

`php artisan migrate --seed` writes a demo dataset that exercises every screen: 9 teams of both kinds, 14 accounts in
all five roles, 6 companies, 104 tickets, 58 tasks, 7 sprints, 2 recurrence clusters and the notification bell.

- **Every ticket status** appears: `open`, `in_progress`, `waiting_for_technical`, `waiting_for_operations`,
  `waiting_for_customer_response`, `on_hold`, `reopened`, `resolved`, `draft` and `archived`.
- **One ticket goes through the whole lifecycle**: opened by operations, handed to the technical team with a note,
  reassigned, picked up, given a customer update, returned to operations with a reason and resolved.
- **Both comment threads** are on that ticket: internal notes (one of them with a file and a `@mention`) and a customer
  update. The ticket also carries two files of its own.
- **Recurrence**: a company cluster with two occurrences (Jahez) and a system cluster holding tickets of two companies.
- **A closure with open tasks**: one ticket is closed by the owner while one of its tasks is still open, with the
  reason written on it.
- **A general ticket** (no company) and 29 more in the historic set, which is what the reports read.

The seeders are idempotent: running `php artisan db:seed` again writes nothing. They never send mail or notifications,
and they mint **no client share link**: a link's token is stored as a hash, so a seeded link could never be handed out
again. To see the public page, open a ticket and use **Create a new link**; the plaintext token is shown once, to you,
and never again.

Demo accounts are on `workmangment.test`, one per role, and they are behind two environment flags that stay `false`
outside a demo: `DEMO_ACCOUNTS` with `DEMO_ACCOUNTS_PASSWORD` publishes the per-role logins on the sign-in page, and
`SEED_PASSWORD` sets the private password of the other accounts (without it the seeder generates random ones).

A published account is the only way into the demo. There is no separate read-only visitor and no sign-up: the visitor
signs in as a role and sees what that role sees. On a public demo the database is rebuilt nightly
(`docs/publishing-checklist.md`, step 10), so nothing a visitor changes survives the night.

## Tests

```bash
php vendor/bin/phpunit
```

`phpunit.xml` sets `APP_ENV=testing` and `DB_DATABASE=mohsen_test`, and `tests/Support/EnvironmentGuard.php` stops the
run if either differs, because the suite wipes that database. The suite needs MySQL: the concurrency tests take real
row locks.

On 18 December 2026, on commit `cb3ada6` with the demo seeders in place, the full suite ran on PHP 8.4.28 against
MySQL 8.0.39 and finished:

```
OK, but some tests were skipped!
Tests: 2499, Assertions: 15964, Skipped: 3.
```

The three skips are environmental, not ignored work: `BackupRestoreDrillTest` skips when `mysqldump` and `mysql` are
not on `PATH`, and two architecture rules stay off until their phase lands. With the MySQL client on `PATH` (XAMPP:
`C:\xampp\mysql\bin`) the drill runs.

`composer lint` (Pint, `--test`) and `php artisan migrate:fresh --seed` are clean as well. GitHub Actions runs the
suite on MySQL 8.0.16 and 8.0 (`.github/workflows/ci.yml`); the numbers above are from the local run quoted here.

## Documentation

| Document | What it is |
|---|---|
| [docs/architecture.md](docs/architecture.md) | layers, the request lifecycle, the ticket workflow, the activity tables, comments, attachments, companies and clusters, the resolution mail, reports |
| [docs/database.md](docs/database.md) | every table with its columns, keys, constraints and indexes, and the migration that created it |
| [docs/operations-guide.md](docs/operations-guide.md) | backup and restore, rollback per phase, the commands, the queue, the scheduler, the attachments disk |
| [docs/publishing-checklist.md](docs/publishing-checklist.md) | a fresh clone to a running demo, step by step |
| [docs/glossary.md](docs/glossary.md) | the vocabulary in English and Arabic |
| [docs/status.md](docs/status.md) | what is delivered and what is open (Arabic) |
| [docs/backlog.md](docs/backlog.md) | the open work (Arabic) |
| [CONTRIBUTING.md](CONTRIBUTING.md), [AGENTS.md](AGENTS.md) | working on the code |

## Known issues

- Some Lucide icon names used in the layout (`building-2`, `repeat`, `server`, `move-horizontal`, `user-check`) are not
  in the icon set the bundle ships, so those icons render empty. The browser console reports each one.
- `SendWeeklyReport` exists and is tested, but `routes/console.php` does not schedule it.

## License

MIT (`composer.json`).
