# Database

The schema as the migrations build it, read back from a database that ran `php artisan migrate` on MySQL 8.0.40
(`SHOW CREATE TABLE`, every table). Where this file and a migration disagree, the migration wins.

Two engines are involved: the application database (`WorkMangment` in the example `.env`) and the test database
(`mohsen_test`). Tests refuse to run against anything else (`tests/Support/EnvironmentGuard.php`), because the suite
wipes the database it is pointed at.

The rules that use these tables are in [architecture.md](architecture.md).

## 1. Which migration created what

| Migration | What it does |
|---|---|
| `2025_01_01_000001_create_teams_and_users_tables` | `teams`, `users`, `password_reset_tokens`, `sessions` |
| `2025_01_01_000002_create_cache_and_jobs_tables` | `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` |
| `2025_01_01_000003_create_categories_table` | `categories` (dropped again by `2026_12_15_000001`) |
| `2025_01_01_000004_create_sprints_table` | `sprints` |
| `2025_01_01_000005_create_tickets_tables` | `tickets`, `ticket_assignee`, `ticket_follower`, `ticket_status_histories` (dropped by `2026_12_17_000007`) |
| `2025_01_01_000006_create_tasks_tables` | `tasks`, `task_assignee`, `checklist_items` |
| `2025_01_01_000007_create_polymorphic_tables` | `comments` (dropped by `2026_12_17_000008`), `attachments`, `links`, `reminders` |
| `2025_01_01_000008_create_activity_logs_and_notifications_tables` | `activity_logs` (dropped by `2026_12_17_000007`), `user_notifications` |
| `2026_12_10_000001_add_share_link_to_tickets_table` | the share columns on `tickets` |
| `2026_12_11_000001_add_customer_to_tickets_table` | `tickets.customer` (dropped again by `2026_12_17_000002`, kept in `ticket_customer_legacy`) |
| `2026_12_11_200001_add_points_to_tasks_table` | `tasks.points` |
| `2026_12_11_200002_add_escalation_to_tasks_table` | `tasks.escalation_level`, `tasks.escalated_at` |
| `2026_12_11_350000_create_report_exports_table` | `report_exports` |
| `2026_12_15_000001_replace_categories_with_ticket_category_enum` | `tickets.category` (a string column); drops `categories` |
| `2026_12_17_000001_create_companies_and_ticket_company_columns` | `companies` (raw DDL, for the generated `active_key` and the CHECK), `company_merges`, `ticket_customer_legacy`, `tickets.company_id`, `tickets.reporter_name`, the generated `tickets.kind` and its two indexes |
| `2026_12_17_000002_backfill_companies_from_ticket_customer` | fills the ledger from `tickets.customer`, then drops that column |
| `2026_12_17_000003_five_roles_and_team_kinds` | `teams.kind`, `teams.description`; the five roles in `users.role`; the owner loses its team |
| `2026_12_17_000004_add_share_token_hash_to_tickets` | `tickets.share_token_hash`, `tickets.share_token_hint`; the old plaintext `share_token` goes |
| `2026_12_17_000005_create_activity_tables` | `ticket_activities`, `task_activities`, `sprint_activities`, `user_events` |
| `2026_12_17_000006_backfill_activity_tables` | copies the old activity and status-history rows into the four tables |
| `2026_12_17_000007_drop_activity_logs_and_ticket_status_histories` | drops the two old tables |
| `2026_12_17_000008_create_ticket_and_task_comments` | `ticket_comments`, `task_comments`, `comment_mentions`; drops `comments` |
| `2026_12_17_000009_repoint_attachments` | moves `attachments` from a morph pair to the four parent columns and adds the one-parent CHECK |
| `2026_12_17_000010_create_issue_clusters_and_ticket_closure` | `issue_clusters`; `tickets.cluster_id`, `occurrence_number`, `closure_reason`, `closed_with_open_tasks_by` |

## 2. The two irreversible facts

Both are worth reading before anything is deleted or rolled back.

1. **A share token is stored as a hash.** `tickets.share_token_hash` is `sha256(token)` and `share_token_hint` is the
   token's last six characters. The plaintext exists only in the response that minted it. Nobody - not the owner, not a
   migration, not a backup - can turn the hash back into the link, so **an old link cannot be restored**. If a link is
   lost, mint a new one (it replaces the old one), and `php artisan share:reissue` exists for exactly that case.
2. **`ticket_customer_legacy` is the only copy of each ticket's original customer text.** The migration that created it
   also dropped `tickets.customer`. The rollback of that migration refuses to drop the ledger while any ticket's text is
   not on its ticket, because dropping it would delete the last copy. Take a dump before rolling anything back.

## 3. Every table

The tables are listed alphabetically. Each one shows its columns with the exact type, then its keys and constraints.
Laravel's own support tables (`cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`,
`password_reset_tokens`, `sessions`) are not repeated here: they are the framework's, unmodified.

### `attachments`

Files on a ticket, a task, a ticket comment or a task comment. Exactly one of the four parent columns is set (CHECK `attachments_one_parent_check`); `deleted_by` is who removed it.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `ticket_id` | `bigint unsigned DEFAULT NULL` |
| `task_id` | `bigint unsigned DEFAULT NULL` |
| `ticket_comment_id` | `bigint unsigned DEFAULT NULL` |
| `task_comment_id` | `bigint unsigned DEFAULT NULL` |
| `user_id` | `bigint unsigned NOT NULL` |
| `deleted_by` | `bigint unsigned DEFAULT NULL` |
| `disk` | `varchar(30) NOT NULL DEFAULT 'attachments'` |
| `path` | `varchar(255) NOT NULL` |
| `original_name` | `varchar(255) NOT NULL` |
| `mime_type` | `varchar(120) DEFAULT NULL` |
| `size` | `bigint unsigned NOT NULL DEFAULT '0'` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |
| `deleted_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); attachments_user_id_foreign (user_id); attachments_ticket_id_foreign (ticket_id); attachments_task_id_foreign (task_id); attachments_ticket_comment_id_foreign (ticket_comment_id); attachments_task_comment_id_foreign (task_comment_id); attachments_deleted_by_foreign (deleted_by)

Constraints: attachments_deleted_by_foreign deleted_by -> users(id) ON DELETE SET NULL; attachments_task_comment_id_foreign task_comment_id -> task_comments(id) ON DELETE CASCADE; attachments_task_id_foreign task_id -> tasks(id) ON DELETE CASCADE; attachments_ticket_comment_id_foreign ticket_comment_id -> ticket_comments(id) ON DELETE CASCADE; attachments_ticket_id_foreign ticket_id -> tickets(id) ON DELETE CASCADE; attachments_user_id_foreign user_id -> users(id) ON DELETE CASCADE; attachments_one_parent_check CHECK ((((((ticket_id is not null) + (task_id is not null)) + (ticket_comment_id is not null)) + (task_comment_id is not null)) = 1))

### `checklist_items`

The checklist of a task: `position`, `is_done`, `completed_at`.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `task_id` | `bigint unsigned NOT NULL` |
| `title` | `varchar(255) NOT NULL` |
| `is_done` | `tinyint(1) NOT NULL DEFAULT '0'` |
| `position` | `int unsigned NOT NULL DEFAULT '0'` |
| `completed_at` | `timestamp NULL DEFAULT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); checklist_items_task_id_position_index (task_id,position)

Constraints: checklist_items_task_id_foreign task_id -> tasks(id) ON DELETE CASCADE

### `comment_mentions`

One row per `@username` a ticket comment names, written at write time and re-synced on edit.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `user_id` | `bigint unsigned NOT NULL` |
| `ticket_comment_id` | `bigint unsigned DEFAULT NULL` |
| `task_comment_id` | `bigint unsigned DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: (id); comment_mentions_user_id_ticket_comment_id_unique (user_id,ticket_comment_id); comment_mentions_user_id_task_comment_id_unique (user_id,task_comment_id); comment_mentions_ticket_comment_id_foreign (ticket_comment_id); comment_mentions_task_comment_id_foreign (task_comment_id)

Constraints: comment_mentions_task_comment_id_foreign task_comment_id -> task_comments(id) ON DELETE CASCADE; comment_mentions_ticket_comment_id_foreign ticket_comment_id -> ticket_comments(id) ON DELETE CASCADE; comment_mentions_user_id_foreign user_id -> users(id) ON DELETE CASCADE; comment_mentions_one_parent_check CHECK (((ticket_comment_id is null) <> (task_comment_id is null)))

### `companies`

The companies. `active_key` is generated (`0` while `deleted_at` is null, `NULL` after), so a soft-deleted company frees its name while two live companies can never share one; `status` is CHECK-constrained to `active`, `paused`, `ended`.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `name` | `varchar(150) NOT NULL` |
| `slug` | `varchar(160) NOT NULL` |
| `contact_name` | `varchar(120) DEFAULT NULL` |
| `contact_email` | `varchar(190) DEFAULT NULL` |
| `contact_phone` | `varchar(40) DEFAULT NULL` |
| `status` | `varchar(20) NOT NULL DEFAULT 'active'` |
| `notes` | `text` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |
| `deleted_at` | `timestamp NULL DEFAULT NULL` |
| `active_key` | `tinyint GENERATED ALWAYS AS (if((`deleted_at` is null),0,NULL)) STORED` |

Keys: (id); uq_companies_name_active (name,active_key); uq_companies_slug_active (slug,active_key); idx_companies_status (status); idx_companies_deleted_at (deleted_at)

Constraints: chk_companies_status CHECK ((status in ('active','paused','ended')))

### `company_merges`

One row per merge: which company went into which, the names and slugs it had, how many tickets and clusters moved, who merged it and when. The merged company is soft-deleted, never deleted.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `from_company_id` | `bigint unsigned NOT NULL` |
| `into_company_id` | `bigint unsigned NOT NULL` |
| `from_name` | `varchar(150) NOT NULL` |
| `from_slug` | `varchar(160) NOT NULL` |
| `tickets_moved` | `int unsigned NOT NULL DEFAULT '0'` |
| `clusters_moved` | `int unsigned NOT NULL DEFAULT '0'` |
| `merged_by` | `bigint unsigned DEFAULT NULL` |
| `merged_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); company_merges_from_company_id_foreign (from_company_id); company_merges_into_company_id_foreign (into_company_id); company_merges_merged_by_foreign (merged_by)

Constraints: company_merges_from_company_id_foreign from_company_id -> companies(id) ON DELETE RESTRICT; company_merges_into_company_id_foreign into_company_id -> companies(id) ON DELETE RESTRICT; company_merges_merged_by_foreign merged_by -> users(id) ON DELETE SET NULL

### `issue_clusters`

Recurrence clusters. A CHECK ties `scope` to `company_id`: a `company` cluster must name a company, a `system` cluster must not. `occurrences_count`, `first_seen_at` and `last_seen_at` are maintained by the service; `clusters:reconcile` recounts them.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `title` | `varchar(180) NOT NULL` |
| `scope` | `varchar(20) NOT NULL` |
| `company_id` | `bigint unsigned DEFAULT NULL` |
| `root_cause` | `text` |
| `status` | `varchar(20) NOT NULL DEFAULT 'open'` |
| `first_seen_at` | `timestamp NULL DEFAULT NULL` |
| `last_seen_at` | `timestamp NULL DEFAULT NULL` |
| `occurrences_count` | `int unsigned NOT NULL DEFAULT '1'` |
| `created_by` | `bigint unsigned DEFAULT NULL` |
| `merged_into_cluster_id` | `bigint unsigned DEFAULT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |
| `deleted_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); idx_issue_clusters_scope_status (scope,status); idx_issue_clusters_company_status (company_id,status); idx_issue_clusters_last_seen_at (last_seen_at); idx_issue_clusters_merged_into (merged_into_cluster_id); idx_issue_clusters_deleted_at (deleted_at); fk_issue_clusters_created_by (created_by)

Constraints: fk_issue_clusters_company company_id -> companies(id) ON DELETE RESTRICT; fk_issue_clusters_created_by created_by -> users(id) ON DELETE SET NULL; fk_issue_clusters_merged_into merged_into_cluster_id -> issue_clusters(id) ON DELETE SET NULL; chk_issue_clusters_scope CHECK ((((scope = 'company') and (company_id is not null)) or ((scope = 'system') and (company_id is null)))); chk_issue_clusters_status CHECK ((status in ('open','monitoring','resolved')))

### `links`

Links on a ticket or a task, through `ticket_id` / `task_id`.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `linkable_type` | `varchar(255) NOT NULL` |
| `linkable_id` | `bigint unsigned NOT NULL` |
| `user_id` | `bigint unsigned DEFAULT NULL` |
| `title` | `varchar(255) NOT NULL` |
| `url` | `varchar(2048) NOT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); links_linkable_type_linkable_id_index (linkable_type,linkable_id); links_user_id_foreign (user_id)

Constraints: links_user_id_foreign user_id -> users(id) ON DELETE SET NULL

### `reminders`

A reminder for one person on a ticket or a task: `remind_at`, `sent_at` (claimed once by the scheduler).

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `remindable_type` | `varchar(255) NOT NULL` |
| `remindable_id` | `bigint unsigned NOT NULL` |
| `user_id` | `bigint unsigned NOT NULL` |
| `created_by` | `bigint unsigned NOT NULL` |
| `message` | `varchar(255) DEFAULT NULL` |
| `remind_at` | `datetime NOT NULL` |
| `sent_at` | `timestamp NULL DEFAULT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); reminders_remindable_type_remindable_id_index (remindable_type,remindable_id); reminders_user_id_foreign (user_id); reminders_created_by_foreign (created_by); reminders_sent_at_remind_at_index (sent_at,remind_at); reminders_remind_at_index (remind_at)

Constraints: reminders_created_by_foreign created_by -> users(id) ON DELETE CASCADE; reminders_user_id_foreign user_id -> users(id) ON DELETE CASCADE

### `report_exports`

One row per PDF or XLSX export: the report, the format, the period, the row count.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `user_id` | `bigint unsigned NOT NULL` |
| `target_user_id` | `bigint unsigned DEFAULT NULL` |
| `report` | `varchar(20) NOT NULL` |
| `format` | `varchar(10) NOT NULL` |
| `period_days` | `tinyint unsigned DEFAULT NULL` |
| `row_count` | `int unsigned NOT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: (id); report_exports_user_id_foreign (user_id); report_exports_target_user_id_foreign (target_user_id); report_exports_created_at_index (created_at)

Constraints: report_exports_target_user_id_foreign target_user_id -> users(id) ON DELETE SET NULL; report_exports_user_id_foreign user_id -> users(id) ON DELETE CASCADE

### `sprint_activities`

The sprint activity table.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `sprint_id` | `bigint unsigned NOT NULL` |
| `actor_id` | `bigint unsigned DEFAULT NULL` |
| `action` | `varchar(48) NOT NULL` |
| `meta` | `json DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: (id); sprint_activities_actor_id_foreign (actor_id); sprint_activities_sprint_id_created_at_id_index (sprint_id,created_at,id); sprint_activities_action_created_at_index (action,created_at)

Constraints: sprint_activities_actor_id_foreign actor_id -> users(id) ON DELETE SET NULL; sprint_activities_sprint_id_foreign sprint_id -> sprints(id) ON DELETE CASCADE

### `sprints`

The sprints. `active_team_id` equals `team_id` while the sprint is active and is null otherwise, and it is unique: that is "one active sprint per team" as a database fact.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `name` | `varchar(255) NOT NULL` |
| `team_id` | `bigint unsigned NOT NULL` |
| `goal` | `text NOT NULL` |
| `status` | `varchar(20) NOT NULL DEFAULT 'planned'` |
| `start_date` | `date NOT NULL` |
| `end_date` | `date NOT NULL` |
| `active_team_id` | `bigint unsigned DEFAULT NULL` |
| `created_by` | `bigint unsigned NOT NULL` |
| `completed_at` | `timestamp NULL DEFAULT NULL` |
| `completed_by` | `bigint unsigned DEFAULT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |
| `deleted_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); sprints_team_id_name_unique (team_id,name); sprints_active_team_id_unique (active_team_id); sprints_created_by_foreign (created_by); sprints_completed_by_foreign (completed_by); sprints_status_team_id_index (status,team_id); sprints_start_date_end_date_index (start_date,end_date)

Constraints: sprints_completed_by_foreign completed_by -> users(id) ON DELETE SET NULL; sprints_created_by_foreign created_by -> users(id) ON DELETE RESTRICT; sprints_team_id_foreign team_id -> teams(id) ON DELETE RESTRICT

### `task_activities`

The task activity table.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `task_id` | `bigint unsigned NOT NULL` |
| `actor_id` | `bigint unsigned DEFAULT NULL` |
| `action` | `varchar(48) NOT NULL` |
| `from_status` | `varchar(40) DEFAULT NULL` |
| `to_status` | `varchar(40) DEFAULT NULL` |
| `sprint_id` | `bigint unsigned DEFAULT NULL` |
| `meta` | `json DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: (id); task_activities_actor_id_foreign (actor_id); task_activities_task_id_created_at_id_index (task_id,created_at,id); task_activities_task_id_action_index (task_id,action); task_activities_action_created_at_index (action,created_at); task_activities_sprint_id_created_at_index (sprint_id,created_at)

Constraints: task_activities_actor_id_foreign actor_id -> users(id) ON DELETE SET NULL; task_activities_sprint_id_foreign sprint_id -> sprints(id) ON DELETE SET NULL; task_activities_task_id_foreign task_id -> tasks(id) ON DELETE CASCADE

### `task_assignee`

Who works a task. The primary key is the pair, so a person is assigned once.

| Column | Type |
|---|---|
| `task_id` | `bigint unsigned NOT NULL` |
| `user_id` | `bigint unsigned NOT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |

Keys: (task_id,user_id); task_assignee_user_id_foreign (user_id)

Constraints: task_assignee_task_id_foreign task_id -> tasks(id) ON DELETE CASCADE; task_assignee_user_id_foreign user_id -> users(id) ON DELETE CASCADE

### `task_comments`

The task comment thread. A task is internal work, so there is no visibility column.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `task_id` | `bigint unsigned NOT NULL` |
| `author_id` | `bigint unsigned DEFAULT NULL` |
| `body` | `text NOT NULL` |
| `edited_at` | `timestamp NULL DEFAULT NULL` |
| `deleted_by` | `bigint unsigned DEFAULT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |
| `deleted_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); task_comments_author_id_foreign (author_id); task_comments_deleted_by_foreign (deleted_by); task_comments_task_id_created_at_id_index (task_id,created_at,id)

Constraints: task_comments_author_id_foreign author_id -> users(id) ON DELETE SET NULL; task_comments_deleted_by_foreign deleted_by -> users(id) ON DELETE SET NULL; task_comments_task_id_foreign task_id -> tasks(id) ON DELETE CASCADE

### `tasks`

The tasks. `reference` is `TSK-<1000+id>`; `sprint_id` null means backlog; `points`, `escalation_level` and `escalated_at` carry the escalation; `carried_over_from_sprint_id` and `carry_over_reason` say where a task came from when a sprint closed.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `reference` | `varchar(20) NOT NULL` |
| `title` | `varchar(255) NOT NULL` |
| `description` | `text` |
| `status` | `varchar(30) NOT NULL DEFAULT 'to_do'` |
| `priority` | `varchar(20) NOT NULL` |
| `points` | `smallint unsigned NOT NULL DEFAULT '1'` |
| `team_id` | `bigint unsigned NOT NULL` |
| `sprint_id` | `bigint unsigned DEFAULT NULL` |
| `ticket_id` | `bigint unsigned DEFAULT NULL` |
| `due_date` | `date DEFAULT NULL` |
| `escalation_level` | `tinyint unsigned NOT NULL DEFAULT '0'` |
| `escalated_at` | `timestamp NULL DEFAULT NULL` |
| `blocked_reason` | `text` |
| `blocked_at` | `timestamp NULL DEFAULT NULL` |
| `carried_over_from_sprint_id` | `bigint unsigned DEFAULT NULL` |
| `carry_over_reason` | `varchar(255) DEFAULT NULL` |
| `completed_at` | `timestamp NULL DEFAULT NULL` |
| `created_by` | `bigint unsigned NOT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |
| `deleted_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); tasks_reference_unique (reference); tasks_ticket_id_foreign (ticket_id); tasks_carried_over_from_sprint_id_foreign (carried_over_from_sprint_id); tasks_created_by_foreign (created_by); tasks_team_id_sprint_id_index (team_id,sprint_id); tasks_sprint_id_status_index (sprint_id,status); tasks_status_index (status); tasks_priority_index (priority); tasks_due_date_index (due_date); tasks_completed_at_index (completed_at)

Constraints: tasks_carried_over_from_sprint_id_foreign carried_over_from_sprint_id -> sprints(id) ON DELETE SET NULL; tasks_created_by_foreign created_by -> users(id) ON DELETE RESTRICT; tasks_sprint_id_foreign sprint_id -> sprints(id) ON DELETE SET NULL; tasks_team_id_foreign team_id -> teams(id) ON DELETE RESTRICT; tasks_ticket_id_foreign ticket_id -> tickets(id) ON DELETE SET NULL

### `teams`

The nine teams. `kind` is `technical` or `operations` and decides which roles may belong to the team and which tickets it may hold.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `name` | `varchar(255) NOT NULL` |
| `slug` | `varchar(255) NOT NULL` |
| `kind` | `varchar(20) NOT NULL` |
| `description` | `varchar(255) DEFAULT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); teams_name_unique (name); teams_slug_unique (slug); teams_kind_index (kind)

### `ticket_activities`

The ticket activity table: the status pair, both workflow owners and both teams on the row, plus `meta`.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `ticket_id` | `bigint unsigned NOT NULL` |
| `actor_id` | `bigint unsigned DEFAULT NULL` |
| `action` | `varchar(48) NOT NULL` |
| `from_status` | `varchar(40) DEFAULT NULL` |
| `to_status` | `varchar(40) DEFAULT NULL` |
| `from_workflow_owner` | `varchar(20) DEFAULT NULL` |
| `to_workflow_owner` | `varchar(20) DEFAULT NULL` |
| `from_team_id` | `bigint unsigned DEFAULT NULL` |
| `to_team_id` | `bigint unsigned DEFAULT NULL` |
| `meta` | `json DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: (id); ticket_activities_actor_id_foreign (actor_id); ticket_activities_from_team_id_foreign (from_team_id); ticket_activities_to_team_id_foreign (to_team_id); ticket_activities_ticket_id_created_at_id_index (ticket_id,created_at,id); ticket_activities_ticket_id_action_index (ticket_id,action); ticket_activities_action_created_at_index (action,created_at); ticket_activities_to_workflow_owner_created_at_index (to_workflow_owner,created_at)

Constraints: ticket_activities_actor_id_foreign actor_id -> users(id) ON DELETE SET NULL; ticket_activities_from_team_id_foreign from_team_id -> teams(id) ON DELETE SET NULL; ticket_activities_ticket_id_foreign ticket_id -> tickets(id) ON DELETE CASCADE; ticket_activities_to_team_id_foreign to_team_id -> teams(id) ON DELETE SET NULL

### `ticket_assignee`

Who works a ticket. The primary key is the pair, so a person is assigned once.

| Column | Type |
|---|---|
| `ticket_id` | `bigint unsigned NOT NULL` |
| `user_id` | `bigint unsigned NOT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |

Keys: (ticket_id,user_id); ticket_assignee_user_id_foreign (user_id)

Constraints: ticket_assignee_ticket_id_foreign ticket_id -> tickets(id) ON DELETE CASCADE; ticket_assignee_user_id_foreign user_id -> users(id) ON DELETE CASCADE

### `ticket_comments`

The two ticket threads in one table: `visibility` is `internal` or `customer`. `deleted_by` is who removed it (soft delete).

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `ticket_id` | `bigint unsigned NOT NULL` |
| `author_id` | `bigint unsigned DEFAULT NULL` |
| `body` | `text NOT NULL` |
| `visibility` | `varchar(12) NOT NULL DEFAULT 'internal'` |
| `edited_at` | `timestamp NULL DEFAULT NULL` |
| `deleted_by` | `bigint unsigned DEFAULT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |
| `deleted_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); ticket_comments_author_id_foreign (author_id); ticket_comments_deleted_by_foreign (deleted_by); ticket_comments_ticket_id_created_at_id_index (ticket_id,created_at,id); ticket_comments_ticket_id_visibility_index (ticket_id,visibility)

Constraints: ticket_comments_author_id_foreign author_id -> users(id) ON DELETE SET NULL; ticket_comments_deleted_by_foreign deleted_by -> users(id) ON DELETE SET NULL; ticket_comments_ticket_id_foreign ticket_id -> tickets(id) ON DELETE CASCADE

### `ticket_customer_legacy`

The exact text `tickets.customer` held before phase 2 dropped that column: the raw string, the normalized string, the company it resolved to and the outcome (`mapped`, `merged`, `reclassified`, `empty`). It is the only copy of that text.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `ticket_id` | `bigint unsigned NOT NULL` |
| `raw_customer` | `varchar(150) DEFAULT NULL` |
| `normalized_customer` | `varchar(150) DEFAULT NULL` |
| `company_id` | `bigint unsigned DEFAULT NULL` |
| `outcome` | `varchar(20) NOT NULL` |
| `backfilled_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); ticket_customer_legacy_ticket_id_unique (ticket_id); ticket_customer_legacy_company_id_foreign (company_id); ticket_customer_legacy_outcome_index (outcome)

Constraints: ticket_customer_legacy_company_id_foreign company_id -> companies(id) ON DELETE SET NULL; ticket_customer_legacy_ticket_id_foreign ticket_id -> tickets(id) ON DELETE CASCADE

### `ticket_follower`

Who follows a ticket. The primary key is the pair.

| Column | Type |
|---|---|
| `ticket_id` | `bigint unsigned NOT NULL` |
| `user_id` | `bigint unsigned NOT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |

Keys: (ticket_id,user_id); ticket_follower_user_id_foreign (user_id)

Constraints: ticket_follower_ticket_id_foreign ticket_id -> tickets(id) ON DELETE CASCADE; ticket_follower_user_id_foreign user_id -> users(id) ON DELETE CASCADE

### `tickets`

The tickets. `kind` is a generated column (`general` when `company_id` is null, `company` otherwise); `reference` is `TKT-<1000+id>`; `share_token_hash` is sha256 of the share token and `share_token_hint` its last six characters; `cluster_id` and `occurrence_number` place the ticket in a recurrence; `closure_reason` and `closed_with_open_tasks_by` are the closure override.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `reference` | `varchar(20) NOT NULL` |
| `title` | `varchar(255) NOT NULL` |
| `description` | `longtext NOT NULL` |
| `context` | `json DEFAULT NULL` |
| `team_id` | `bigint unsigned NOT NULL` |
| `company_id` | `bigint unsigned DEFAULT NULL` |
| `reporter_name` | `varchar(150) DEFAULT NULL` |
| `cluster_id` | `bigint unsigned DEFAULT NULL` |
| `occurrence_number` | `int unsigned NOT NULL DEFAULT '1'` |
| `closure_reason` | `text` |
| `closed_with_open_tasks_by` | `bigint unsigned DEFAULT NULL` |
| `kind` | `varchar(10) GENERATED ALWAYS AS (if((`company_id` is null),_utf8mb4'general',_utf8mb4'company')) STORED` |
| `priority` | `varchar(20) NOT NULL` |
| `status` | `varchar(40) NOT NULL DEFAULT 'open'` |
| `needs_tech` | `tinyint(1) NOT NULL DEFAULT '0'` |
| `due_date` | `datetime DEFAULT NULL` |
| `created_by` | `bigint unsigned NOT NULL` |
| `resolution_result` | `varchar(20) DEFAULT NULL` |
| `resolution_summary` | `text` |
| `resolved_at` | `timestamp NULL DEFAULT NULL` |
| `resolved_by` | `bigint unsigned DEFAULT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |
| `deleted_at` | `timestamp NULL DEFAULT NULL` |
| `share_expires_at` | `timestamp NULL DEFAULT NULL` |
| `share_locale` | `varchar(5) DEFAULT NULL` |
| `category` | `varchar(40) NOT NULL` |
| `share_token_hash` | `char(64) DEFAULT NULL` |
| `share_token_hint` | `varchar(6) DEFAULT NULL` |

Keys: (id); tickets_reference_unique (reference); tickets_share_token_hash_unique (share_token_hash); uq_tickets_cluster_occurrence (cluster_id,occurrence_number); tickets_created_by_foreign (created_by); tickets_resolved_by_foreign (resolved_by); tickets_team_id_status_index (team_id,status); tickets_created_at_index (created_at); tickets_priority_index (priority); tickets_status_index (status); tickets_due_date_index (due_date); tickets_resolved_at_index (resolved_at); tickets_category_index (category); tickets_company_id_foreign (company_id); idx_tickets_kind_status (kind,status); idx_tickets_kind_created (kind,created_at); tickets_closed_with_open_tasks_by_foreign (closed_with_open_tasks_by); idx_tickets_cluster_created (cluster_id,created_at)

Constraints: tickets_closed_with_open_tasks_by_foreign closed_with_open_tasks_by -> users(id) ON DELETE SET NULL; tickets_cluster_id_foreign cluster_id -> issue_clusters(id) ON DELETE SET NULL; tickets_company_id_foreign company_id -> companies(id) ON DELETE RESTRICT; tickets_created_by_foreign created_by -> users(id) ON DELETE RESTRICT; tickets_resolved_by_foreign resolved_by -> users(id) ON DELETE SET NULL; tickets_team_id_foreign team_id -> teams(id) ON DELETE RESTRICT

### `user_events`

The user activity table: `user_id` is the account the row is about, `actor_id` who did it.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `user_id` | `bigint unsigned NOT NULL` |
| `actor_id` | `bigint unsigned DEFAULT NULL` |
| `action` | `varchar(48) NOT NULL` |
| `meta` | `json DEFAULT NULL` |
| `created_at` | `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Keys: (id); user_events_actor_id_foreign (actor_id); user_events_user_id_created_at_id_index (user_id,created_at,id); user_events_action_created_at_index (action,created_at)

Constraints: user_events_actor_id_foreign actor_id -> users(id) ON DELETE SET NULL; user_events_user_id_foreign user_id -> users(id) ON DELETE CASCADE

### `user_notifications`

In-app notifications: `type`, `title`, `body`, `data` (the link and the reference) and `read_at`.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `user_id` | `bigint unsigned NOT NULL` |
| `type` | `varchar(30) NOT NULL` |
| `title` | `varchar(255) NOT NULL` |
| `body` | `varchar(255) DEFAULT NULL` |
| `data` | `json DEFAULT NULL` |
| `read_at` | `timestamp NULL DEFAULT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); user_notifications_user_id_read_at_index (user_id,read_at); user_notifications_user_id_created_at_index (user_id,created_at)

Constraints: user_notifications_user_id_foreign user_id -> users(id) ON DELETE CASCADE

### `users`

The accounts. `role` is one of the five; `team_id` is null only for the owner; `locale` is `ar` or `en`; soft deletes.

| Column | Type |
|---|---|
| `id` | `bigint unsigned NOT NULL AUTO_INCREMENT` |
| `name` | `varchar(255) NOT NULL` |
| `username` | `varchar(255) NOT NULL` |
| `email` | `varchar(255) NOT NULL` |
| `email_verified_at` | `timestamp NULL DEFAULT NULL` |
| `password` | `varchar(255) NOT NULL` |
| `role` | `varchar(32) NOT NULL DEFAULT 'team_member'` |
| `team_id` | `bigint unsigned DEFAULT NULL` |
| `locale` | `varchar(5) NOT NULL DEFAULT 'ar'` |
| `notify_by_email` | `tinyint(1) NOT NULL DEFAULT '1'` |
| `is_active` | `tinyint(1) NOT NULL DEFAULT '1'` |
| `last_login_at` | `timestamp NULL DEFAULT NULL` |
| `remember_token` | `varchar(100) DEFAULT NULL` |
| `created_at` | `timestamp NULL DEFAULT NULL` |
| `updated_at` | `timestamp NULL DEFAULT NULL` |
| `deleted_at` | `timestamp NULL DEFAULT NULL` |

Keys: (id); users_username_unique (username); users_email_unique (email); users_team_id_foreign (team_id); users_role_index (role); users_is_active_index (is_active)

Constraints: users_team_id_foreign team_id -> teams(id) ON DELETE SET NULL

## 4. Rules the database does not enforce, and the code does

- A task and its sprint belong to the same team (`SprintService::assertAcceptsTask`, `TeamMismatchException`).
- A ticket moves only along `TicketStatus::allowedTransitions()` for the role and the holding team kind
  (`TicketStatus::canTransition`), a task along `TaskStatus::allowedTransitions()`.
- A handoff needs a note and no open tasks; a return needs a reason and no active tasks.
- A closure with open tasks is the owner's alone, and needs a reason of at least 10 characters.
- The last active owner cannot be demoted (`UserService::updateAccess`, `LastAdminException`).
- 10 files and 50 MB per ticket or task (`TicketAttachmentGuard`, `TaskAttachmentGuard`).
- A company cluster takes only tickets of its own company, and no general ticket; a system cluster takes any company.
- `tickets.kind` is generated, so it can never disagree with `company_id`.

## 5. Seed data

`php artisan migrate --seed` runs `TeamSeeder`, `UserSeeder`, `SprintSeeder`, `CompanySeeder`, `TaskSeeder`,
`TicketSeeder` and `NotificationSeeder` (`DatabaseSeeder`), and writes 9 teams, 14 accounts in all five roles, 6
companies, 7 sprints, 58 tasks, 104 tickets, 2 clusters and the notification bell. The seeders are idempotent, they
fake the notification events and the queue, and they mint no share link. `DemoGuestSeeder` is deliberately not part of
the run: it refuses, because the read-only visitor was built on the customer role that no longer exists.
