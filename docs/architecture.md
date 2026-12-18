# Architecture

How Mohsen Work Management is put together: the layers a request goes through, the rules the services enforce, the
tables that record what happened, and the read models the screens are built from. The tables themselves are in
[database.md](database.md).

**Source of truth.** When this file and the code disagree, the code wins. When this file and another document disagree,
this file wins, then [database.md](database.md), then [README.md](../README.md).

## 1. The layers

```mermaid
flowchart LR
    R["routes/web.php + loaders<br/>(named routes)"] --> M["Middleware: SecurityHeaders, SetLocale,<br/>EnsureUserIsActive, LogRequestContext,<br/>EnsureRole"]
    M --> B["Route-model binding<br/>Ticket / Task / Sprint :: resolveRouteBinding<br/>(out of scope = 404)"]
    B --> F["FormRequest<br/>authorize() + rules()"]
    F --> C["Controllers<br/>(thin: validate, one service call, a view or a redirect)"]
    C --> P["Policies<br/>TicketPolicy, TaskPolicy, SprintPolicy,<br/>CompanyPolicy, IssueClusterPolicy, ..."]
    C --> S["Services<br/>TicketService, TicketWorkflowService,<br/>TaskService, SprintService, CompanyService,<br/>IssueClusterService, report classes"]
    S --> A["ActivityRecorder<br/>ActivityRecorderResolver → 4 recorders"]
    S --> E["Events → listeners<br/>notifications, resolution mail"]
    S --> D[("MySQL")]
    C --> V["Blade views + components<br/>lang/ar, lang/en"]
```

- **Routes.** `bootstrap/app.php` loads `routes/web.php` and `routes/console.php`, and from `web` it loads
  `routes/reports-export.php`, `routes/tasks.php` (which loads `tasks/planning.php` and `tasks/stalled.php`),
  `routes/tickets.php` (which loads `tickets/clusters.php`, `tickets/companies.php` and `tickets/workload.php`),
  `routes/components.php` and `routes/client-accounts.php`. A route file that is not loaded from one of these does not
  exist, and answers 404.
- **Middleware.** `SecurityHeaders` is global. The `web` group appends `SetLocale` (the user's saved language, then the
  session, then `APP_LOCALE`), `EnsureUserIsActive` and `LogRequestContext`. The `role` alias is `EnsureRole`.
- **Scope before policy.** `Ticket`, `Task` and `Sprint` override `resolveRouteBinding()` through the
  `TicketVisibility`, `TaskVisibility` and `SprintVisibility` traits. A record outside the person's scope does not exist
  for them: the URL answers **404** before a FormRequest or a policy runs. A record they can see but may not change
  answers **403** from the policy. There is no `Gate::before`.
- **Services** hold the rules and open the transactions; mutating methods lock the rows they race on with
  `lockForUpdate()`.
- **Recorders.** Nothing writes an activity row directly. Services call `ActivityRecorder::record($subject, $action,
  $actor, $meta)`; `ActivityRecorderResolver` picks the table from the subject type (section 5).
- **Models.** Each model keeps its `$fillable` and `$casts` declarations. Relationships live in traits under
  `app/Models/Relations`, query scopes live in `app/Models/Traits/*Scopes`, and other model behavior lives in traits.
- **Errors.** A `BusinessRuleException` (its subclasses are in `app/Services/Rules`) is logged on the `domain` channel and
  rendered as a flash error (`back()->withInput()`) or a 422 for JSON.

## 2. Roles and team kinds

Five roles, and a role always agrees with the kind of the team it belongs to (`UserRole::teamKind()`):

| Role | Team kind | May manage projects | Notes |
|---|---|---|---|
| `owner` | none | yes | the administrator; belongs to no team |
| `technical_team_manager` | technical | yes | runs the technical team |
| `operations_team_manager` | operations | yes | runs the operations team |
| `technical_team_member` | technical | no | works tickets and tasks |
| `operations_team_member` | operations | no | works tickets and tasks |

`UserRole::canManageProjects()` is the old `admin`/`project_manager` question under its new answer; `isAdmin()` is the
owner. There is no read-only role any more, so every role creates and edits work items; what changes between roles is
which tickets they see and which status moves they may make.

Two team kinds decide who holds a ticket (`TicketStatus::holdingKind()`):

| Status | Held by | Whose clock runs |
|---|---|---|
| `open` | operations | operations |
| `waiting_for_technical` | technical | technical |
| `in_progress` | technical | technical |
| `waiting_for_operations` | operations | operations |
| `waiting_for_customer_response` | operations | customer |
| `on_hold` | whoever had it | nobody |
| `reopened` | technical | technical |
| `resolved`, `archived`, `draft` | whoever had it | nobody |

## 3. The ticket workflow

The status machine lives in `TicketStatus::allowedTransitions()`; the role map lives in
`TicketStatus::transitionsFor($role, $holding)`. Both are projections of one table, so a policy, a Blade form and the
matrix test cannot drift apart.

```mermaid
stateDiagram-v2
    [*] --> draft: created as a draft
    draft --> open: publish (creator, and the ticket must be ready)
    [*] --> open: created
    open --> waiting_for_technical: handoff (note)
    open --> waiting_for_customer_response: ask the customer
    open --> on_hold
    open --> resolved: resolve
    waiting_for_technical --> in_progress: pickup
    waiting_for_technical --> waiting_for_operations: return (note)
    waiting_for_technical --> on_hold
    waiting_for_technical --> resolved
    in_progress --> waiting_for_operations: return (note)
    in_progress --> on_hold
    in_progress --> resolved
    waiting_for_operations --> waiting_for_technical: handoff (note)
    waiting_for_operations --> waiting_for_customer_response
    waiting_for_operations --> on_hold
    waiting_for_operations --> resolved
    waiting_for_customer_response --> waiting_for_technical: handoff (note)
    waiting_for_customer_response --> waiting_for_operations: return (note)
    waiting_for_customer_response --> on_hold
    waiting_for_customer_response --> resolved
    on_hold --> open
    on_hold --> waiting_for_technical
    on_hold --> waiting_for_operations
    resolved --> reopened
    resolved --> archived
    archived --> open
```

Five rules ride on top of the machine, all in `TicketWorkflowService`:

1. **The role map.** The owner may make every legal move. A manager may make the moves of its own kind. A member of
   either team changes no status at all. A draft is the exception the map cannot express: it belongs to its creator.
2. **The holding team.** A move into a status with a holding kind needs a team of that kind. When the ticket's own team
   is of the other kind, the form must name the receiving team, otherwise the move is refused with
   `TeamKindMismatchException`.
3. **The handoff note.** Operations → technical needs a note (`HandoffNoteRequiredException`), and so does the return.
4. **The tasks.** A handoff is refused while the ticket has open tasks (`HandoffWithOpenTasksException`); a return to
   operations is refused while it has active tasks, blocked ones excepted (`ReturnWithActiveTasksException`). Work that
   belongs to the technical team stays with it until it is done.
5. **The closure guard.** See below.

Resolving is its own action (`TicketResolutionController` → `TicketWorkflowService::resolve`), because it carries a
result and a summary. A plain status change never lands on `resolved`.

### 3.1 The closure guard

`TicketClosureGuard` runs for every move into a closed status, `resolved` included:

- No open task on the ticket: the closure is ordinary and needs nothing.
- Open tasks and the actor is **not** the ticket's creator: `TicketHasOpenTasksException`, which names the tasks.
- Open tasks and the actor **is** the creator (in practice the owner, who creates most of them): allowed, but a reason
  of at least 10 characters is required (`ClosureReasonRequiredException`). The guard writes
  `tickets.closed_with_open_tasks_by`, so the report and the ticket page can say who overrode the rule.

Reopening clears the closure columns and moves the reason and the override into the reopened row's `meta`, so the fact
is not lost when the ticket is closed again.

### 3.2 Publishing a draft

`TicketPublicationService::assertReadyToPublish` refuses to publish a draft that has no description, no due date, a due
date in the past, or no assignee, and lists everything that is missing in one message.

## 4. Comments: two threads, one table

A ticket has two threads in `ticket_comments`, told apart by `visibility` (`CommentVisibility`: `internal` or
`customer`). A task has one thread, `task_comments`, with no visibility column: a task is internal work by definition.

- The **internal thread** is staff only. It takes files, `@mentions` (`comment_mentions`, written at write time and
  re-synced on edit) and can be moved to the customer thread by a manager (`CommentController::visibility`).
- The **customer thread** is what the customer is told. It takes no files (`CommentVisibility::allowsAttachments()` is
  false for it, and `TicketCommentService::add` refuses them): there is no token-scoped download route, so a file on a
  customer comment could not be opened by the customer anyway. It is **stored, never emailed**: the resolution mail is
  the product's only outbound message.
- Deleting a comment is a soft delete that records `deleted_by` and soft-deletes its files in the same transaction, so
  the staff timeline can still say "comment deleted" without repeating the words.
- Who reads which thread: `TicketPolicy::viewInternal` is the gate the ticket page uses for the internal thread. The
  public share page never reads either thread; it shows the whitelist of `TicketShareService::publicView`.

## 5. The four activity tables, and the timeline

Phase 4 replaced the old `activity_logs` and `ticket_status_histories` with four tables, one per subject, each with the
columns its subject actually needs:

| Table | Subject | Columns beyond the common ones | Written by |
|---|---|---|---|
| `ticket_activities` | `Ticket` | `from_status`, `to_status`, `from_workflow_owner`, `to_workflow_owner`, `from_team_id`, `to_team_id` | `TicketActivityRecorder` |
| `task_activities` | `Task` | `from_status`, `to_status`, `sprint_id` | `TaskActivityRecorder` |
| `sprint_activities` | `Sprint` | — | `SprintActivityRecorder` |
| `user_events` | `User` | `user_id` (the account the row is about), `actor_id` | `UserEventRecorder` |

All four carry `id`, the actor, `action` (a string from the matching enum: `TicketActivityAction`,
`TaskActivityAction`, `SprintActivityAction`, `UserEventAction`), a `meta` JSON column and `created_at`.
`ActivityRecorderResolver` is the only thing that knows which table a subject goes to; every caller asks for
`ActivityRecorder` and passes a subject. Adding a fifth subject means one branch in the resolver and one recorder.

**The timeline is a read-time merge.** `App\Services\Activity\Timeline` reads the activity rows *and* the comments of a subject and
returns one stream of `TimelineEntry` objects, sorted by time. Nothing is duplicated into a second table, and the audit
keeps both. The one dedupe rule: a `comment_added` activity row is suppressed when the comment it names still exists,
because the comment itself is already in the stream. A customer update appears as the same line with the customer
wording, and a soft-deleted comment appears as a staff-only "comment deleted" line with no body.

## 6. Attachments

Files live on the private `attachments` disk (`storage/app/attachments`, `visibility: private`), never under the web
root. An `Attachment` row points at exactly one parent: `ticket_id`, `task_id`, `ticket_comment_id` or `task_comment_id`,
and a CHECK constraint enforces "exactly one".

- **Limits.** `TicketAttachmentGuard` and `TaskAttachmentGuard` allow at most **10 files and 50 MB in total** per ticket
  or task, counting the files already there, and both are wired into `AttachmentService::storeMany`.
- **The download gate.** `AttachmentController::show` authorises `download` on the attachment (`AttachmentPolicy`, which
  asks the parent's visibility) and then streams the file. A file that belongs to a ticket outside the person's scope is
  a 404, and a comment's file is only reachable through the comment's parent.
- The public share page never serves a file: `publicView` does not include attachments.

## 7. Companies, and the customer ledger

A ticket either belongs to a company (`tickets.company_id`) or it is a **general** ticket. The distinction is a
generated column, `tickets.kind` (`general` when `company_id` is null, `company` otherwise), indexed twice
(`(kind, status)` and `(kind, created_at)`) so the two buckets the ticket list shows are two index reads.

- **`companies`** has a generated `active_key` column (`0` while `deleted_at` is null, `NULL` after) and unique keys on
  `(name, active_key)` and `(slug, active_key)`, so a soft-deleted company frees its name while two live companies can
  never share one. `status` is a CHECK-constrained vocabulary: `active`, `paused`, `ended`.
- **Merging** two companies (`CompanyService::merge`) locks both rows, moves every ticket of the source to the target,
  fills only the contact details the target does not already have, soft-deletes the source, folds the source's clusters
  into the target's clusters by title key, and writes one `company_merges` row with the counts. A merge is never
  destructive: the source row stays, soft-deleted, with its name.
- **`ticket_customer_legacy`** holds the exact text `tickets.customer` had before phase 2 dropped that column: the raw
  string, the normalized string the classifier used, the company it resolved to and the outcome (`mapped`, `merged`,
  `reclassified`, `empty`). It is the only copy of that text, which is why the rollback of that migration refuses to
  drop it while a ticket's customer text is not on its ticket.

## 8. Recurrence clusters

An `issue_clusters` row is either a **company** cluster (one company's own recurring problem) or a **system** cluster
(one problem across several companies). A CHECK constraint ties the scope to the company column: a company cluster must
name a company, a system cluster must not.

- A ticket joins a cluster through `IssueClusterService::attach`, which refuses a general ticket on a company cluster
  (`GeneralTicketClusterException`) and a ticket of another company on a company cluster
  (`CrossCompanyClusterException`). Joining gives the ticket its `occurrence_number` (1, 2, 3 … per cluster, unique with
  `cluster_id`) and moves the cluster's `occurrences_count`, `first_seen_at` and `last_seen_at` in the same statement.
- The cluster's `status` (`open`, `monitoring`, `resolved`) never touches its tickets: a resolved cluster that still
  holds open tickets is a normal state.
- `php artisan clusters:reconcile` recounts every cluster from its tickets, reports every disagreement and corrects the
  columns.
- A company merge folds the source company's clusters into the target's by title key and marks the folded ones with
  `root_cause = 'merged'` and `merged_into_cluster_id`; six integrity assertions run before that transaction commits.

## 9. The resolution mail

Resolving a ticket tells the customer, once:

- `TicketWorkflowService::resolve` commits the resolution first, then calls `CustomerNotifier::ticketResolved` outside
  the transaction.
- `CustomerNotifier` reads the ticket's company. It returns `skipped_no_company` for a general ticket and
  `skipped_no_address` for a company without a contact address, and records the skip on the ticket's activity, so a
  missing mail is visible instead of silent. Otherwise it queues `SendTicketResolvedMail`, which renders
  `TicketResolvedMail` in the ticket's share locale, and returns `queued`.
- The mail is the product's only outbound customer message. The customer thread on the ticket is not emailed.

## 10. Reports and the dashboard

- **Reports** are read models in `app/Services/Reports`: `TicketReport`, `TaskReport`, `SprintReport`, `CompanyReport`,
  `RecurrenceReport`, `SystemReport` and `HandoffReport`, all fed by `ReportFilters` (`app/Services/Reports/ReportFilters.php`)
  and built by `ReportService`. Each report page authorises the request and then builds its own scoped query:
  `ReportController::scopedFilters` narrows the filters to what the signed-in person may see, and the queries read
  through the same visibility rules as the lists.
- **Exports** are separate from the pages: `app/Services/Reports/Exports/` holds the CSV, PDF (mPDF) and XLSX (OpenSpout)
  exporters, `ExportLimits` (tickets: 500 rows for PDF, 2000 for XLSX; the per-person achievement report: 2000 for
  both), `ExporterRegistry` and `ExportRunner`, which records every export in `report_exports`.
  `routes/reports-export.php` is their entry point.
- **The dashboard** (`OverviewController`) is the signed-in person's own: `OverviewService::summary` and `personal`
  plus `TicketStatusCardsService::forUser`. A `?role=` in the query string is ignored on purpose.

## 11. Sprints and the lock order

Two rules keep concurrent requests from corrupting a sprint: lock the same rows in the same order, and let a unique
index have the last word.

```mermaid
flowchart TD
    A["SprintService::complete — DB::transaction"] --> B["1. the sprint being completed (lockForUpdate)"]
    B --> C["2. the destination sprint, if tasks are carried forward"]
    C --> D["3. the unfinished, non-draft task rows"]
    D --> E["4. update each task (sprint_id, carry-over reason), log, count"]
    E --> F["5. the sprint: Completed, completed_at, completed_by"]
    G["SprintService::activate"] --> H["sprint lockForUpdate, must be Planned"]
    H --> I["assertNoActiveSprint(team)"]
    I --> J["unique index sprints.active_team_id<br/>UniqueConstraintViolation → ActiveSprintExistsException"]
    K["BacklogService::moveToSprint"] --> L["destination sprint, then the backlog task rows"]
```

- `sprints.active_team_id` equals `team_id` while the sprint is active and is null otherwise, and it is unique, so "one
  active sprint per team" is a database fact. `SprintObserver::saving` keeps it in step.
- Drafts are neither carried over nor counted as unfinished. `cancel()` returns every unfinished non-draft task to the
  backlog.
- Sprint progress is `completed / counted`, with drafts and cancelled tasks listed but never counted
  (`SprintService::progress`).

## 12. Presentation

- Server-rendered Blade; Alpine.js for behaviour, Chart.js for the canvases (a `data-chart` JSON attribute, no inline
  script), TipTap for the rich text editor.
- Every user-visible string is a key in `lang/ar` and `lang/en`; `tests/Unit/LanguageFilesTest` fails if a key exists in
  one language only. Enums expose `label()` through `HasOptions` and `langKey()`.
- Rich text goes through `RichText::sanitize()` when written and `RichText::render()` through `<x-rich-text>` when shown.
  `{!! !!}` appears nowhere else, and `RichTextFlowTest` enforces it.
- `NavigationComposer` feeds the notification bell and blanks out an item the recipient may no longer see.
- Pagination uses the project's own view (`Paginator::defaultView('vendor.pagination.mmg')`).
- `/components` (owner only) is a gallery of every Blade component with a live sample: `ComponentsGalleryController`,
  `App\Services\Presentation\ComponentsGallery\{Gallery, Catalog, Sections, Samples}`.

## 13. Known issues

| ID | Issue | Where | Effect |
|---|---|---|---|
| K-1 | Some icon names are not in the bundled Lucide set | `resources/views/layouts/app.blade.php` and the report pages (`building-2`, `repeat`, `server`, `move-horizontal`, `user-check`) | The icon renders empty and the browser console reports it |
| K-2 | `SendWeeklyReport` exists and is tested but is not scheduled | `routes/console.php` | The weekly e-mail is never sent unless something dispatches it |
| K-3 | `ext-intl` is used (`Attachment::humanSize` → `Number::fileSize`) but not declared | `composer.json` | `composer check-platform-reqs` does not list it |
| K-4 | `.env.example` mentions a Mailpit install; the repository has no `docker-compose` | `.env.example` | Misleading comment only |

The sidebar (`$nav` in `layouts/app.blade.php`) is one fixed list for every role: every link opens, and each page
scopes its own content (a member's reports are narrowed to their team, and a record outside their scope answers 404).
