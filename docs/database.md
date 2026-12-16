# Database

The schema as the migrations in `database/migrations/` build it, from `2025_01_01_000001` to `2026_12_15_000001`. Written from those files, not from a running database: no migration was run for this document (the snapshot has no `vendor/` and no database server). See [architecture.md](architecture.md) for the rules that use these tables.

**Source of truth.** The migrations are the source. Where this file and a migration disagree, the migration wins. The old `categories` table is gone: `2026_12_15_000001_replace_categories_with_ticket_category_enum.php` copies each ticket's category into the string column `tickets.category` (an enum, `App\Enums\TicketCategory`) and drops `categories`. Documents that still mention a `categories` table or `category_id` are out of date.

**Engines.** The example config uses MySQL and the application database `WorkMangment`. Tests use the separate MySQL database `mohsen_test`.

## 1. Entity relationships

```mermaid
erDiagram
    teams ||--o{ users : "users.team_id (null on delete)"
    teams ||--o{ sprints : "sprints.team_id (restrict)"
    teams ||--o{ tickets : "tickets.team_id (restrict)"
    teams ||--o{ tasks : "tasks.team_id (restrict)"
    users ||--o{ sprints : "created_by, completed_by"
    users ||--o{ tickets : "created_by, resolved_by"
    users ||--o{ tasks : "created_by"
    sprints ||--o{ tasks : "tasks.sprint_id (null = backlog)"
    sprints ||--o{ tasks : "tasks.carried_over_from_sprint_id"
    tickets ||--o{ tasks : "tasks.ticket_id (optional)"
    tickets ||--o{ ticket_assignee : "pivot"
    users ||--o{ ticket_assignee : "pivot"
    tickets ||--o{ ticket_follower : "pivot"
    users ||--o{ ticket_follower : "pivot"
    tasks ||--o{ task_assignee : "pivot"
    users ||--o{ task_assignee : "pivot"
    tickets ||--o{ ticket_status_histories : "ticket_id (cascade)"
    tasks ||--o{ checklist_items : "task_id (cascade)"
    tickets ||--o{ comments : "commentable (ticket or task)"
    tickets ||--o{ attachments : "attachable (ticket or task)"
    tickets ||--o{ links : "linkable (ticket or task)"
    tickets ||--o{ reminders : "remindable (ticket or task)"
    tickets ||--o{ activity_logs : "subject (nullable morph)"
    users ||--o{ user_notifications : "user_id (cascade)"
    users ||--o{ report_exports : "user_id, target_user_id"
```

File: `database/migrations/` (the eight `2025_01_01_*` files, then the `2026_12_*` files in date order). Models: `app/Models/*.php`, relations of tasks and sprints in `app/Models/Relations/`.

Polymorphic tables (`comments`, `attachments`, `links`, `reminders`, `activity_logs`) store a short name in their `*_type` column, not a class name. `ModelServiceProvider::boot()` calls `Relation::enforceMorphMap` with `ticket`, `task`, `sprint`, `comment` and `user`; an unmapped class raises an error. Comments, attachments, links and reminders belong to tickets and tasks; activity logs also belong to sprints and users (role changes).

## 2. Tables

| Table | Model | Purpose | Notes |
|---|---|---|---|
| `teams` | `Team` | teams | |
| `users` | `User` | accounts and roles | soft deletes; `role` is `UserRole`; `locale` is `ar` or `en`; `notify_by_email`, `is_active`, `last_login_at` |
| `sprints` | `Sprint` | sprints of one team | soft deletes; `status` is `SprintStatus`; `active_team_id` backs "one active sprint per team" |
| `tickets` | `Ticket` | tickets | soft deletes; `reference` `TKT-<1000+id>`; `context` JSON; `customer` free text (150); `share_token`, `share_expires_at`, `share_locale` for the client link; `needs_tech` boolean |
| `ticket_assignee` | — | who works a ticket | pivot with timestamps |
| `ticket_follower` | — | who follows a ticket (clients too) | pivot with timestamps |
| `ticket_status_histories` | `TicketStatusHistory` | every status change, with the party that held the ticket | `owner` is `WorkflowOwner` (null while the clock is stopped); only `created_at` |
| `tasks` | `Task` | tasks | soft deletes; `reference` `TSK-<1000+id>`; `points` (default 1); `escalation_level` 0 / 1 / 2 and `escalated_at`; `blocked_reason`, `blocked_at`; `carried_over_from_sprint_id`, `carry_over_reason`; `sprint_id` null = backlog |
| `task_assignee` | — | who works a task | pivot with timestamps |
| `checklist_items` | `ChecklistItem` | checklist of a task | `position`, `is_done`, `completed_at` |
| `comments` | `Comment` | comments on tickets and tasks | soft deletes; morph `commentable` |
| `attachments` | `Attachment` | files on tickets and tasks | morph `attachable`; `disk` default `attachments` (private); stores `path`, `original_name`, `mime_type`, `size` |
| `links` | `Link` | links on tickets and tasks | morph `linkable`; `url` up to 2048 |
| `reminders` | `Reminder` | reminders for a person on a ticket or task | morph `remindable`; `remind_at`, `sent_at` |
| `activity_logs` | `ActivityLog` | the audit trail | nullable morph `subject`; `event` is `ActivityEvent`; `properties` JSON; only `created_at` |
| `user_notifications` | `UserNotification` | in-app notifications | `type` is `NotificationType`; `data` JSON; `read_at` |
| `report_exports` | `ReportExport` | one row per PDF / XLSX export | `report` (`tickets` or `achievement`), `format` (`pdf` or `xlsx`), `period_days`, `row_count`; only `created_at` |
| `password_reset_tokens`, `sessions` | — | Laravel auth support | `SESSION_DRIVER=database` |
| `cache`, `cache_locks` | — | cache and locks | `CACHE_STORE=database`; the scheduler's `onOneServer()` uses the locks |
| `jobs`, `job_batches`, `failed_jobs` | — | queue | `QUEUE_CONNECTION=database` |

## 3. Unique indexes and the rule each one enforces

| Table | Unique index | Rule it enforces | Also checked in the application |
|---|---|---|---|
| `sprints` | `active_team_id` | **One active sprint per team.** The column equals `team_id` while the sprint is active and is null otherwise, so two active sprints of one team would need the same non-null value. | `SprintObserver::saving` sets the column; `SprintService::assertNoActiveSprint` checks first; a `UniqueConstraintViolationException` becomes `ActiveSprintExistsException` when two requests race |
| `sprints` | `(team_id, name)` | A sprint name is unique inside its team. A soft-deleted sprint still holds its name. | `StoreSprintRequest` |
| `tickets` | `reference` | The human reference (`TKT-1001`, …) is unique. It is derived from the primary key after the insert (a temporary `TMP-…` value is written first). | `TicketObserver::created` and `Ticket::assignReference` |
| `tickets` | `share_token` | A client link identifies one ticket. The column is nullable; many tickets can have no link. | `TicketShareService::share` (48 random characters) |
| `tasks` | `reference` | The task reference (`TSK-1001`, …) is unique. | `TaskService::create` |
| `ticket_assignee` | primary key `(ticket_id, user_id)` | A person is assigned to a ticket once. | `TicketPeopleService::syncAssignees` (`sync`) |
| `ticket_follower` | primary key `(ticket_id, user_id)` | A person follows a ticket once. | `TicketPeopleService::syncFollowers`, `follow` |
| `task_assignee` | primary key `(task_id, user_id)` | A person is assigned to a task once. | `TaskService::syncAssignees` |
| `teams` | `name`, `slug` | Team names and slugs are unique. | — |
| `users` | `username`, `email` | One account per username and per e-mail. `@mentions` resolve through `username`. | `ClientAccountService::create` lowercases both |
| `failed_jobs` | `uuid` | Laravel queue support. | — |
| `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `job_batches` | primary keys | Laravel support tables. | — |

Rules that the database does **not** enforce, and the application does:

- A task and its sprint belong to the same team (`SprintService::assertAcceptsTask`, `TeamMismatchException`).
- A ticket moves only along `TicketStatus::allowedTransitions()`; a task along `TaskStatus::allowedTransitions()`.
- The last active admin cannot be demoted (`UserService::updateAccess`, `LastAdminException`).
- 10 files and 50 MB per ticket or task (`TicketAttachmentGuard`, `TaskAttachmentGuard`).
- No route deletes a sprint today. If one is added: a soft delete does not fire the model's `saving` hook, so `active_team_id` would keep the team's active slot unless it is cleared by the same change.

## 4. Foreign keys

| Column | References | On delete |
|---|---|---|
| `users.team_id` | `teams` | set null |
| `sprints.team_id`, `sprints.created_by` | `teams`, `users` | restrict |
| `sprints.completed_by` | `users` | set null |
| `tickets.team_id`, `tickets.created_by` | `teams`, `users` | restrict |
| `tickets.resolved_by` | `users` | set null |
| `tasks.team_id`, `tasks.created_by` | `teams`, `users` | restrict |
| `tasks.sprint_id`, `tasks.ticket_id`, `tasks.carried_over_from_sprint_id` | `sprints`, `tickets`, `sprints` | set null |
| `ticket_assignee`, `ticket_follower`, `task_assignee` (both columns) | the item and `users` | cascade |
| `ticket_status_histories.ticket_id` | `tickets` | cascade |
| `ticket_status_histories.changed_by` | `users` | set null |
| `checklist_items.task_id` | `tasks` | cascade |
| `comments.user_id`, `attachments.user_id` | `users` | cascade |
| `links.user_id` | `users` | set null |
| `reminders.user_id`, `reminders.created_by` | `users` | cascade |
| `activity_logs.causer_id` | `users` | set null |
| `user_notifications.user_id` | `users` | cascade |
| `report_exports.user_id` | `users` | cascade |
| `report_exports.target_user_id` | `users` | set null |

Because users, sprints, tickets, tasks and comments are soft-deleted, a "delete" normally keeps the row; `Ticket::creator()` and `Task::creator()` use `withTrashed()` so history still shows who made an item.

## 5. Enums stored as columns

All enum values are stored as short strings, not as database enums, and cast to a PHP backed enum by the model (`casts()`).

| Column | Type | Enum | Values |
|---|---|---|---|
| `users.role` | string(32), default `team_member` | `UserRole` | `admin`, `project_manager`, `team_member`, `stakeholder` |
| `sprints.status` | string(20), default `planned` | `SprintStatus` | `planned`, `active`, `completed`, `cancelled` |
| `tickets.status` | string(40), default `open` | `TicketStatus` | `open`, `in_progress`, `waiting_for_operations`, `waiting_for_customer_response`, `on_hold`, `reopened`, `resolved`, `draft`, `archived` |
| `tickets.priority` | string(20) | `Priority` | `critical`, `high`, `medium`, `low` |
| `tickets.category` | string(40), indexed | `TicketCategory` | `incident`, `integration`, `enhancement`, `service_request`, `bug`, `change_request`, `support`, `feature_request`, `access_permissions`, `reporting`, `data_quality`, `configuration` |
| `tickets.resolution_result` | string(20), nullable | `ResolutionResult` | `fixed`, `wont_fix`, `duplicate` |
| `tickets.needs_tech` | boolean | `TicketType` (derived, no column) | `technical` = true, `operations` = false (`TicketType::fromNeedsTech`, `needsTech`) |
| `ticket_status_histories.from_status`, `to_status` | string(40) | `TicketStatus` | as above (`from_status` is null on creation) |
| `ticket_status_histories.owner` | string(20), nullable | `WorkflowOwner` | `tech`, `operations`, `customer` |
| `tasks.status` | string(30), default `to_do` | `TaskStatus` | `draft`, `to_do`, `in_progress`, `ready_for_review`, `blocked`, `completed`, `cancelled` |
| `tasks.priority` | string(20) | `Priority` | as above |
| `activity_logs.event` | string(40) | `ActivityEvent` | 24 cases, from `created` to `role_changed` (`app/Enums/ActivityEvent.php`) |
| `user_notifications.type` | string(30) | `NotificationType` | `assigned`, `mentioned`, `status_changed`, `priority_changed`, `reminder_created`, `reminder_due`, `sprint_completed` |

Enums that are not columns: `CompleteSprintMode` (`next_sprint`, `backlog`) is a form value of the "complete sprint" request. `tasks.escalation_level` is a plain tiny integer (0 not escalated, 1 warned, 2 priority raised); its thresholds are constants in `TaskEscalationService`. `report_exports.report` and `report_exports.format` are plain strings with no enum.

Adding a value to an enum needs no migration, except `tickets.category`: the migration that created the column also holds the old-name map, and a database that still has a category the enum does not know stops that migration before changing anything.

## 6. Other indexes worth knowing

- `users`: `role`, `is_active`. `tickets`: `priority`, `status`, `due_date`, `resolved_at`, `customer`, `category`, `created_at`, `(team_id, status)`. `tasks`: `status`, `priority`, `due_date`, `completed_at`, `(team_id, sprint_id)`, `(sprint_id, status)`. `sprints`: `(status, team_id)`, `(start_date, end_date)`.
- `ticket_status_histories`: `(ticket_id, created_at)`. `checklist_items`: `(task_id, position)`. `reminders`: `remind_at`, `(sent_at, remind_at)`. `activity_logs`: `event`, `created_at`, plus the morph index on `subject`. `user_notifications`: `(user_id, read_at)`, `(user_id, created_at)`.

## 7. Seed data

`php artisan db:seed` runs `TeamSeeder`, `UserSeeder`, `SprintSeeder`, `TaskSeeder`, `TicketSeeder` and `NotificationSeeder` (`DatabaseSeeder`). `UserSeeder` creates 16 local demo accounts on `workmangment.test`. For local testing with both public demo flags off, set a private `SEED_PASSWORD` in `.env` before seeding; if unset, the seeder generates random passwords. The administrator is never included in the public demo roster. Do not seed production data with these demo seeders. `DemoGuestSeeder` is separate: configure `DEMO_GUEST_ENABLED` and `DEMO_GUEST_PASSWORD` (at least 12 characters) for a dedicated demo.
