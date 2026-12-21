# Database schema

Every table, column, key and index the application owns. The migrations are the source of truth; this document explains them.

The `users`, `password_reset_tokens`, `sessions`, `cache` and `jobs` tables come from the Laravel framework and are not described here, except where a domain table points at `users`.

Conventions: every table has `id` as an unsigned bigint primary key and `created_at`/`updated_at` timestamps unless stated otherwise. Every foreign key is an unsigned bigint with a constraint, and the action on delete is written in the table below.

## sprints

A fixed block of work that tickets are planned into.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint unsigned | primary key |
| `name` | string | |
| `starts_on` | date, nullable | |
| `ends_on` | date, nullable | |
| `status` | enum `planned`, `active`, `closed` | default `planned` |
| `created_by` | bigint unsigned | foreign key to `users.id`, restrict on delete |
| `created_at`, `updated_at` | timestamp | |

Indexes: `status`.

## tickets

The unit of work a customer asks for.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint unsigned | primary key |
| `title` | string | |
| `description` | text, nullable | |
| `status` | enum `draft`, `open`, `in_progress`, `done`, `cancelled` | default `draft` |
| `priority` | enum `low`, `normal`, `high`, `urgent` | default `normal` |
| `sprint_id` | bigint unsigned, nullable | foreign key to `sprints.id`, null on delete |
| `assignee_id` | bigint unsigned, nullable | foreign key to `users.id`, null on delete |
| `created_by` | bigint unsigned | foreign key to `users.id`, restrict on delete |
| `due_at` | timestamp, nullable | |
| `status_page_token_hash` | string(64), nullable | unique; the SHA-256 of the customer status page token, never the token itself |
| `created_at`, `updated_at` | timestamp | |

Indexes: `status`, `priority`, `due_at`, and the unique index on `status_page_token_hash`.

## tasks

A piece of a ticket, or a standalone item of work.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint unsigned | primary key |
| `title` | string | |
| `description` | text, nullable | |
| `status` | enum `draft`, `open`, `in_progress`, `done` | default `draft` |
| `ticket_id` | bigint unsigned, nullable | foreign key to `tickets.id`, cascade on delete |
| `assignee_id` | bigint unsigned, nullable | foreign key to `users.id`, null on delete |
| `created_by` | bigint unsigned | foreign key to `users.id`, restrict on delete |
| `due_at` | timestamp, nullable | |
| `position` | unsigned integer | default 0, the order inside a ticket |
| `created_at`, `updated_at` | timestamp | |

Indexes: `status`, `due_at`.

## backlog_items

Work that has been agreed but not planned into a sprint or turned into a ticket yet.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint unsigned | primary key |
| `title` | string | |
| `description` | text, nullable | |
| `priority` | enum `low`, `normal`, `high`, `urgent` | default `normal` |
| `created_by` | bigint unsigned | foreign key to `users.id`, restrict on delete |
| `position` | unsigned integer | default 0, the order inside the backlog |
| `created_at`, `updated_at` | timestamp | |

Indexes: `priority`.

## comments

A message on a ticket or on a task. One table, two possible owners.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint unsigned | primary key |
| `commentable_type`, `commentable_id` | string, bigint unsigned | polymorphic owner: `App\Models\Ticket` or `App\Models\Task` |
| `author_id` | bigint unsigned | foreign key to `users.id`, restrict on delete |
| `body` | text | |
| `created_at`, `updated_at` | timestamp | |

Indexes: the polymorphic pair `(commentable_type, commentable_id)`, and `author_id`.

## attachments

Metadata for a file attached to a ticket or a task. The file itself lives on a disk, never in the database.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint unsigned | primary key |
| `attachable_type`, `attachable_id` | string, bigint unsigned | polymorphic owner: `App\Models\Ticket` or `App\Models\Task` |
| `filename` | string | the name shown to the user |
| `mime_type` | string(128) | |
| `byte_size` | bigint unsigned | |
| `path` | string | the location on the configured disk |
| `uploaded_by` | bigint unsigned | foreign key to `users.id`, restrict on delete |
| `created_at`, `updated_at` | timestamp | |

Indexes: the polymorphic pair `(attachable_type, attachable_id)`, and `uploaded_by`.

## activity_logs

An append-only record of what happened to a ticket or a task. Rows are written, never updated.

| Column | Type | Notes |
| --- | --- | --- |
| `id` | bigint unsigned | primary key |
| `subject_type`, `subject_id` | string, bigint unsigned | polymorphic subject: `App\Models\Ticket` or `App\Models\Task` |
| `user_id` | bigint unsigned, nullable | foreign key to `users.id`, null on delete; null when the change was made by the system |
| `action` | string(64) | a short machine name such as `created` or `status_changed` |
| `properties` | json, nullable | the detail of the change |
| `created_at` | timestamp | set by the database on insert; there is no `updated_at` |

Indexes: the polymorphic pair `(subject_type, subject_id)`, `user_id`, and `created_at`.

## Relationships at a glance

- A sprint has many tickets. A ticket belongs to at most one sprint.
- A ticket has many tasks. A task belongs to at most one ticket.
- A ticket and a task each have many comments, many attachments and many activity log entries.
- A backlog item stands alone until it is turned into a ticket.
- Every `created_by`, `assignee_id`, `author_id`, `uploaded_by` and `user_id` points at `users`.

## What the database enforces, and what it does not

The database enforces what it can: foreign keys, the unique status page token, the enum values, and the not-null constraints. It does not decide that a closed sprint may not take a new ticket, that a cancelled ticket may not be completed, or that only a manager may close a sprint. Those rules belong to the services that own each aggregate, and they are tested there.
