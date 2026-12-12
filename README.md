# Mohsen Work Management (Laravel 12 + Blade)

Tickets, tasks, backlog and sprints for work teams, with performance reports, notifications, roles and a full Arabic / English UI (RTL aware).

> Built to be a portfolio-grade reference: thin controllers, business rules in services, every sensitive operation inside a transaction, an audit trail for every change, and a test-suite that exercises the rules.

## Features

| Area | What you get |
|---|---|
| Tickets | create (multipart: files + links + assignees + followers), status machine, resolve / reopen, comments with `@mentions`, reminders, follow, **time spent per party** (Tech / Operations / Customer) |
| Tasks | checklist, blocked reason, completion, comments, attachments, links |
| Backlog & sprints | move tasks to a sprint of the **same team**, one active sprint per team (service **and** unique index), complete a sprint with *carry over to next sprint* or *return to backlog*, cancel |
| Reports | ticket / task / sprint performance (deltas vs. prior period, aging, burndown, velocity, forecast, carry-over), CSV export |
| Notifications | in-app (bell + page) and e-mail, rendered in the **recipient's language**, queued |
| Auth & roles | register / login (throttled) / logout / password reset, roles: Admin, Project Manager, Team Member, Stakeholder (read-only), user administration |
| Platform | private file storage, request-id log correlation, domain log channel, custom exceptions, translated error pages |

## Quick start

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed          # demo data (see accounts below)
npm ci && npm run build             # Vite + Tailwind + Alpine + Chart.js
php artisan serve                   # http://localhost:8000
php artisan queue:work              # notifications / mails (QUEUE_CONNECTION=database)
php artisan schedule:work           # due reminders + housekeeping
```

### Demo accounts (password: `password`)

| E-mail | Role |
|---|---|
| `admin@workmangment.test` | Admin |
| `pm@workmangment.test` | Project manager |
| `maria@workmangment.test`, `emma@workmangment.test`, … | Team member |
| `lama@workmangment.test`, `omar@workmangment.test` | Stakeholder (read-only) |

The seeders create 16 users, 7 teams, 7 sprints, ~57 tasks and ~97 tickets (incl. a complete resolved ticket whose history gives *4 hours tech · 1 day operations · 12 h 15 min customer*).

## Roles

| Capability | Admin | Project manager | Team member | Stakeholder |
|---|:--:|:--:|:--:|:--:|
| View everything, reports | ✔ | ✔ | ✔ | ✔ |
| Create tickets / tasks, comment | ✔ | ✔ | ✔ | ✖ |
| Edit / change status of own or assigned items | ✔ | ✔ (all) | ✔ | ✖ |
| Sprints (create, activate, complete, cancel), move backlog | ✔ | ✔ | ✖ | ✖ |
| Delete tickets / tasks | ✔ | ✔ | ✖ | ✖ |
| Manage users and roles | ✔ | ✖ | ✖ | ✖ |

There is intentionally **no `Gate::before` super-admin bypass**: notifications stay private even for admins, and an admin cannot edit their own role (the last active admin can never be removed).

## Architecture

```
HTTP  →  Route (named, grouped)  →  Middleware (auth, active, role, locale, request-id)
      →  FormRequest (authorize + validate, translated messages)
      →  Controller (thin: 5–10 lines)  →  Service (business rules, DB::transaction, audit)
      →  Eloquent models (casts → Enums, scopes, observers)  →  Events → queued Listener → Notification → in-app + mail
```

| Layer | Folder |
|---|---|
| Enums (status machine, roles, priorities…) | `app/Enums` |
| Business logic | `app/Services` (`TicketService`, `SprintService`, `BacklogService`, `TaskService`, `ReportService`, …) |
| Validation | `app/Http/Requests` (messages in `lang/{ar,en}/requests.php`) |
| Authorization | `app/Policies`, `app/Http/Middleware/EnsureRole.php` |
| Audit trail | `ActivityLogService` + `app/Observers` |
| Async | `app/Events`, `app/Listeners`, `app/Notifications`, `app/Mail`, `app/Jobs` |
| Domain errors | `app/Exceptions` (rendered as a flash error / 422, logged on the `domain` channel) |
| UI | `resources/views` (Blade components in `components/`), Vite assets in `resources/{css,js}` |

### Rules worth knowing

* **One active sprint per team** – checked in `SprintService` *and* enforced by a unique index on `sprints.active_team_id` (maintained by `SprintObserver`).
* **Backlog → sprint** only for the *same team*; a single foreign task cancels the whole move (transaction).
* **Completing a sprint** locks the sprint row, hands every unfinished task over (next sprint / backlog, remembering why), closes the sprint and logs it – all or nothing.
* **Ticket time tracking** replays `ticket_status_histories`; each status maps to a workflow owner (`TicketStatus::workflowOwner()`), *on hold* and *resolved* stop the clock.
* **Attachments** live on the private `attachments` disk and are only served through an authorised route; files written during a failed transaction are removed.

## Tests

```bash
composer test            # 147 tests / ~890 assertions (SQLite in memory)
composer lint            # Pint (dry-run)       composer fix  → apply
```

The suite covers authentication & throttling, the ticket / task / sprint / backlog rules (including rollbacks), policies, notifications in both languages, reminders, reports, uploads, locale / RTL rendering, enum & translation parity and the time-tracking maths.

## Languages

`APP_LOCALE=ar` by default; users switch with the AR / EN toggle (stored on the profile). Everything is translated: UI, validation, enums, notifications, mails, error pages. `tests/Unit/LanguageFilesTest.php` fails if a key exists in one language only or a key used in a view is missing.

## Notes

* Tested with PHP 8.3, Laravel 12.57, SQLite. The migrations use only portable column types (MySQL / PostgreSQL friendly).
* Reports aggregate in PHP collections for clarity; for very large datasets move the heavy parts into scheduled snapshots.

---

## ملخص بالعربي

نظام تذاكر ومهام وسبرنتات لفرق العمل بواجهة عربية/إنجليزية كاملة (RTL). المنطق كله في الـ Services، والـ Controllers رفيعة، والعمليات الحساسة داخل transactions، وكل تغيير بيتسجل في سجل نشاط. للتشغيل اتبع قسم **Quick start** أعلاه، وحسابات التجربة كلمة مرورها `password`.
