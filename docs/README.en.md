# Mohsen Work Management

Logo: **M.M.G.** · Tagline: *Work Management*

A Laravel 12 application (Blade views) for managing **tickets, tasks and sprints** for technical and operations teams. It includes a public page where a customer can follow one ticket from a link, without logging in.

Arabic copy of this file: [README.ar.md](README.ar.md). Everything below was written from the project code; items that could not be confirmed from the code are marked **⚠ Needs confirmation**.

## At a glance

| | |
|---|---|
| Framework | Laravel 12 (`composer.json` requires `^12.74`; 12.77.0 in `composer.lock`) |
| PHP | `^8.2` |
| Database | MySQL (the team decision). `config/database.php` falls back to SQLite when `DB_CONNECTION` is not set, so set it explicitly; see the [operations guide](operations-guide.md) |
| Tests | PHPUnit on MySQL database `mohsen_test` |
| UI languages | Arabic (default, RTL) and English |
| Front-end | Blade + Alpine.js, Lucide icons, TipTap rich-text editor, Tailwind CSS, built with Vite |
| PDF / Excel | `mpdf/mpdf`, `openspout/openspout` |
| HTML sanitising | `symfony/html-sanitizer` |

## What the system does

- **Tickets** — two types (technical, operations), priority, team, category, free-text customer/company, assignees and followers, comments, attachments, links, reminders, status history and a resolution (result + summary). A ticket can be a **draft** (private to its creator until published) or **archived** (a resolved ticket put away, restorable to open). A deadline countdown component shows the time left, and the **ticket workload** page (`/ticket-workload`) shows the open tickets, a health card and a per-person table.
- **Tasks** — with a checklist, assignees, comments, attachments, links and reminders, and a "complete" action. A task can be a **draft**, carries **points**, is escalated automatically when overdue (an hourly job), and accepts at most 10 attachments and 50 MB in total. The **task workload** page (`/task-workload`) shows the backlog and health cards and a per-person table; the **stalled tasks** page (`/stalled-tasks`) lists blocked tasks inside a sprint, and an admin or project manager can move one to another sprint or back to the backlog.
- **Backlog and sprints** — move tasks between the backlog and a sprint (up to 200 at a time); activate, complete or cancel a sprint. A team can have only one active sprint (unique `sprints.active_team_id`).
- **Reports** — ticket, task and sprint performance screens; ticket export as CSV, PDF (up to 500 tickets) and XLSX (up to 2000); and a per-user achievement report as PDF or XLSX for the last 7 or 30 days.
- **Notifications** — in-app notifications created by a queued listener, a queued welcome email, and reminders delivered by the scheduler.
- **Search** and a per-user **profile** (language preference included).
- **Users page** — admin only.
- **Components gallery** — admin only (`/components`): the 16 shared Blade components with usage code, empty states and demo data.
- **Public ticket page** — see below.

### Roles

| Role (`users.role`) | Arabic label (`lang/ar/enums.php`) | Can do |
|---|---|---|
| `admin` | مدير النظام | everything, including the Users page |
| `project_manager` | مدير مشروع | work items, plus backlog and sprint management |
| `team_member` | عضو فريق | create and edit work items |
| `stakeholder` | جهة معنية (قراءة فقط) | read-only |

Public registration is closed (decision D-2): there is no `/register` route and the path answers 404. An admin creates a client (`stakeholder`) account at `/admin/clients/create` (admin only; no link to it was found in the UI). **⚠ Needs confirmation:** how accounts for the other roles are created. The Users page (`/users`) only lists and edits accounts, and no create screen for them was found in the code.

### Statuses

| Item | Values |
|---|---|
| Ticket status | `open`, `in_progress`, `waiting_for_operations`, `waiting_for_customer_response`, `on_hold`, `reopened`, `resolved`, plus `draft` and `archived` |
| Task status | `draft`, `to_do`, `in_progress`, `ready_for_review`, `blocked`, `completed`, `cancelled` |
| Sprint status | `planned`, `active`, `completed`, `cancelled` |
| Priority | `critical`, `high`, `medium`, `low` |
| Resolution result | `fixed`, `wont_fix`, `duplicate` |

A resolved ticket can only move to `reopened` or `archived`, and a `draft` or `archived` ticket can only move to `open`. Resolving always stores a result and a summary (`TicketService::resolve()`). The full transition table is `TicketStatus::allowedTransitions()` in `app/Enums/TicketStatus.php`.

## Pages

| Path | Route name | Who |
|---|---|---|
| `/login`, `/forgot-password`, `/reset-password/{token}` | `login`, `password.request`, `password.reset` | guests |
| `/register` | none (removed by decision D-2) | answers 404 |
| `/s/{token}` | `public-ticket` | anyone with the link |
| `/` | `overview` | signed-in users |
| `/search`, `/profile` | `search`, `profile.edit` | signed-in users |
| `/tickets`, `/tickets/create`, `/tickets/{ticket}` | `tickets.*` | signed-in users |
| `/ticket-workload` | `tickets.workload` | signed-in users (linked from the tickets list) |
| `/tasks`, `/tasks/create`, `/tasks/{task}` | `tasks.*` | signed-in users |
| `/task-workload` | `tasks.workload` | signed-in users (no link in the UI yet) |
| `/stalled-tasks` | `tasks.stalled.index` | signed-in users to view; moving a task needs admin or project manager (`TaskPolicy::moveStalled`); no link in the UI yet |
| `/backlog` | `backlog.index` | signed-in users |
| `/sprints`, `/sprints/create`, `/sprints/{sprint}`, `/sprints/{sprint}/edit` | `sprints.*` | signed-in users |
| `/reports/tickets`, `/reports/tasks`, `/reports/sprints` | `reports.tickets`, `reports.tasks`, `reports.sprints` | signed-in users |
| `/reports/tickets/export` | `reports.tickets.export` (CSV) | signed-in users |
| `/reports/tickets/export/{pdf\|xlsx}` | `reports.tickets.export.file` | signed-in users |
| `/reports/achievement/{user}/{pdf\|xlsx}` | `reports.achievement.export` | the report's owner or an admin (`UserPolicy::viewAchievement`) |
| `/notifications` | `notifications.index` | signed-in users |
| `/users` | `users.index` | admin only |
| `/admin/clients/create` | `admin.clients.create`, `admin.clients.store` | admin only (no link in the UI yet) |
| `/components` | `components.index` | admin only (no link in the UI yet) |
| `/up` | health check | anyone |

Route files: `routes/web.php` is registered by Laravel, and `bootstrap/app.php` loads four more inside the `web` middleware group: `routes/reports-export.php`, `routes/tasks.php` (which also loads `routes/tasks/*.php` and `routes/tickets.php`, and that one loads `routes/tickets/*.php`) `routes/components.php` and `routes/client-accounts.php`. The scheduler is in `routes/console.php`.

## Public ticket page

- URL: `GET /s/{token}` — route name `public-ticket`, no login, `throttle:30,1`.
- The token is exactly 48 letters/digits. It is never the ticket reference.
- A link can have an optional expiry day (valid until the end of that day) and a language; unknown, revoked, expired and deleted links all return the same 404.
- The page shows only a fixed whitelist: reference, title, description, status, priority, created / updated / target dates, the resolution (when resolved) and the expiry date. Internal data (customer, team, category, people, comments, activity, attachments, links, tasks, reminders) is never sent. Source: `TicketShareService::publicView()`.
- Responses carry `noindex`, `no-store` and `no-referrer` headers.
- Treat the links as secrets: anyone holding one can read that ticket.

## Current state

Snapshot of 12 December 2026 (commit `d0591b9`). The figures come from the team's own runs; the documentation area did not run the suite.

| | |
|---|---|
| Laravel | 12.77.0 (`composer.lock`; `composer.json` requires `^12.74`) |
| Tests | 1349 tests, 0 failures, 41 incomplete, 0 risky. The assertion count of this run was not supplied, so it is not stated (**pending**) |
| Incomplete | placeholders for ticket work that is not built yet (T-01 to T-04 and the ticket upload limits; see `docs/qa/incomplete-triage.md`), not failures. The split is inferred, not read from the run output |
| Risky | none in the latest run |

Run the whole suite from the project root:

```powershell
php vendor\bin\phpunit
```

It needs the MySQL database `mohsen_test` (see "Running the tests" below) and these folders, which must exist before the first run:

```powershell
New-Item -ItemType Directory -Force `
    storage\framework\views, storage\framework\cache\data, storage\framework\sessions, `
    storage\logs, bootstrap\cache | Out-Null
```

Git does not store empty folders, and `storage/framework/views` is empty in the project (it has no placeholder file), so a fresh clone does not have it. Without it every page that renders a Blade view stops with **"Please provide a valid cache path"**, and the HTTP tests fail. Creating the folders is safe to repeat.

### Access and permissions

- **Registration is closed** (decision D-2, built): the two `/register` routes and `RegisterController` are gone and `/register` answers 404. The client account is created by an admin at `/admin/clients/create`. **⚠ Needs confirmation:** how accounts for the other roles are created (see Roles).
- **Scope layers.** `Task::visibleTo` and `Sprint::visibleTo` apply one rule to every list, counter and lookup: admins and project managers see everything; a team member sees their team's items plus the ones they created (tasks: plus the ones assigned to them); a client (stakeholder) sees none. Outside the scope a page answers 404, and clients get 403 on the sprint pages (`SprintPolicy`). `LookupService`, `OverviewService` and `SearchService` use them for tasks and sprints; the ticket half of `OverviewService` and the ticket group in `SearchService` are still unscoped.
- **Tickets: no scope layer yet.** `TicketPolicy` hides a draft from everyone except its creator and admins or project managers, and that is all. `Ticket::visibleTo` does not exist (it was never committed). T-01 to T-04 (ticket scope, client restrictions, link sharing, following) are not built; Amal is building them now (**pending**). Until they land, tickets stay visible to every signed-in user except drafts.

## Quick start (Windows, PowerShell)

Full steps, troubleshooting and the Linux notes are in the [operations guide](operations-guide.md). In short:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
# edit .env: DB_CONNECTION=mysql and the DB_* values, then create the database
php artisan migrate
php artisan db:seed        # demo data, local use only
php artisan serve
```

The pages load assets through `@vite`, so the front-end must be built or served by Vite as well (see the operations guide).

## Running the tests

```powershell
php vendor\bin\phpunit
```

`phpunit.xml` points the tests at the MySQL database `mohsen_test` (`DB_CONNECTION=mysql`, `DB_DATABASE=mohsen_test`). That database must exist and is wiped by the tests; never point it at real data.

## Project layout

| Path | Contents |
|---|---|
| `app/Enums` | roles, statuses, priorities and their rules |
| `app/Http/Controllers`, `Requests`, `Middleware` | web layer (`EnsureRole`, `EnsureUserIsActive`, `SetLocale`, `LogRequestContext`) |
| `app/Services` | business logic (for example `TicketService`, `TaskService`, `SprintService`, `BacklogService`, `TicketShareService`, `AttachmentService`, `ReportService`) |
| `app/Services/Reports` | achievement report data and the PDF / XLSX exporters |
| `app/Jobs`, `app/Listeners`, `app/Mail` | queued jobs, notification listener, welcome email |
| `database/migrations`, `seeders`, `factories` | schema and demo data |
| `lang/ar`, `lang/en` | all UI text (Arabic is the reference for Arabic terms) |
| `resources/views`, `resources/js`, `resources/css` | Blade views, Alpine / TipTap / charts scripts, Tailwind entry |
| `routes/web.php`, `routes/*.php`, `routes/tasks/`, `routes/tickets/` | web routes, the loaders registered in `bootstrap/app.php`, and (in `console.php`) the scheduler |
| `app/Support/ComponentsGallery`, `resources/views/components-gallery` | the admin components gallery |
| `tests/Feature`, `tests/Unit` | PHPUnit tests |
| `docs` | documentation, team status and hand-off notes |

## The team: eight areas

Eight accounts, one area each. Nobody edits files that belong to another area. This table is the English rendering of `docs/team/README.md`; the order, migration prefixes and hand-off paths are copied from it unchanged.

| # | Owner | Area | Migrations | Hand-off file |
|---|---|---|---|---|
| 1 | Amal | Tickets | start with `2026_12_11_10` | `docs/handoff/tickets.md` |
| 2 | Aya | Tasks | `2026_12_11_20` | `docs/handoff/tasks.md` |
| 3 | Soheir | Sprints | `2026_12_11_30` | `docs/handoff/sprints.md` |
| 4 | Menna | Reports | `2026_12_11_35` | `docs/handoff/reports.md` |
| 5 | Karima | Components | `2026_12_11_50` | `docs/handoff/components.md` |
| 6 | Nour | QA | `2026_12_11_60` | `docs/handoff/qa.md` |
| 7 | Salma | Docs | no migrations | `docs/handoff/docs.md` |
| 8 | Basma | Wiring and upgrade | `2026_12_11_40` | `docs/handoff/wiring-and-upgrade.md` |

**Which code files each area owns:** `docs/team/README.md` does not list code files per area; each area's list is in its hand-off file. The snapshot has the hand-off files for `components`, `docs`, `main-account`, `qa`, `reports`, `sprints`, `tasks`, `tickets` and `wiring-and-upgrade`. Ownership visible in the code and the hand-off files today (see each file for the full list):

- Menna (Reports): `app/Services/Reports/*`, `app/Http/Controllers/ReportExportController.php`, `routes/reports-export.php` and the tests under `tests/Feature/Reports/`. The PDF and XLSX exports are wired: `routes/reports-export.php` is loaded from `bootstrap/app.php` and serves `reports/tickets/export/{pdf|xlsx}` (route `reports.tickets.export.file`) and `reports/achievement/{user}/{pdf|xlsx}` (route `reports.achievement.export`). The CSV at `reports/tickets/export` still exists. Details: `docs/handoff/reports.md`.
- Amal (Tickets): `TicketInsightService`, `TicketWorkloadController`, `routes/tickets.php` with `routes/tickets/`, and the `<x-tickets.*>` components (health card, open card, countdown). Details: `docs/handoff/tickets.md`.
- Aya (Tasks): `TaskInsightService`, `TaskEscalationService`, `TaskAttachmentGuard`, the `EscalateOverdueTasks` job, `StalledTaskController`, `TaskWorkloadController`, `routes/tasks.php` with `routes/tasks/`, the `<x-tasks.*>` components and migrations `2026_12_11_200001` and `2026_12_11_200002`. Details: `docs/handoff/tasks.md`.
- Karima (Components): `ComponentsGalleryController`, `routes/components.php`, `app/Support/ComponentsGallery/`, `resources/views/components-gallery/` and `lang/*/components_gallery.php`. Details: `docs/handoff/components.md`.
- Soheir (Sprints) and Nour (QA): see `docs/handoff/sprints.md` and `docs/handoff/qa.md`.
- Salma (Docs): everything under `docs/` except the other areas' hand-off files.
- Basma (Wiring and upgrade): the Laravel 12 upgrade (`docs/upgrade/laravel-12.md`) and the review of what must be registered in `bootstrap/app.php`. Details: `docs/handoff/wiring-and-upgrade.md`.

### Team rules (from `docs/team/README.md`)

- Do not touch: `routes/web.php`, `bootstrap/app.php`, `AppServiceProvider`, the shared `lang` files.
- A new routes file is handed to the supervisor, who registers it in `bootstrap/app.php` after the file exists.
- An edit to an existing file is a PowerShell script that checks every edit matches exactly once, and writes nothing otherwise.
- New files are delivered in a zip.
- Before stopping: update your `docs/handoff/<area>.md` and your line in `docs/status.md`.
- The database is MySQL; tests run with `php vendor\bin\phpunit`.

Views rule (from the project owner): no `{!! !!}` in any view. In this snapshot the only occurrence is the sanctioned `components/rich-text.blade.php`, which prints sanitised rich text. `RichTextFlowTest` checks that no view prints a description unescaped and that `RichText::render(` is used only in `components/rich-editor.blade.php` and `components/rich-text.blade.php`; it must stay green.

## More documentation

- [Operations guide](operations-guide.md) · [دليل التشغيل](operations-guide.ar.md)
- [Git workflow](git-workflow.md) · [سير العمل مع Git](git-workflow.ar.md)
- [Publishing checklist](publishing-checklist.md) · [قائمة النشر](publishing-checklist.ar.md)
- [Glossary](glossary.md)
- `docs/status.md` — team status, `docs/backlog.md` — open work, `docs/verification-report.md` — last verification, `docs/qa/` — QA material.

## Naming

The rename to Mohsen Work Management is finished in code: `composer.json` is `mohsen/work-management` and the pagination view is `vendor.pagination.mmg`. The demo accounts use the domain `workmangment.test` on purpose, and the MySQL database name `WorkMangment` is spelled that way on purpose. The root `README.md` still describes an older state of the project (SQLite quick start, an old test count, open registration); it is not part of this update.
