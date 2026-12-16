# Architecture

Request flow in Mohsen Work Management. Routing, ticket and sprint details were checked against `2fd4251`; the task and report changes are summarized from the later local delivery records.

The database side is in [database.md](database.md). Which documents are current and which are history is in [repo-cleanup.md](repo-cleanup.md).

**Source of truth.** When this file and another document disagree, the code wins, then this file and `database.md`, then the README. `docs/archive/` and the older notes in `docs/handoff/` and `docs/qa/` describe past states and lose to all of them.

## 1. Request lifecycle

```mermaid
flowchart LR
    A["public/index.php"] --> B["bootstrap/app.php<br/>Application::configure"]
    B --> C["SecurityHeaders<br/>(global)"]
    C --> D["web group, appended in order:<br/>SetLocale, EnsureUserIsActive,<br/>EnsureNotGuest, LogRequestContext"]
    D --> E["Route middleware<br/>auth / guest / role: / throttle:"]
    E --> F["Route-model binding<br/>resolveRouteBinding + visibleTo<br/>(out of scope = 404)"]
    F --> G["FormRequest<br/>authorize() + rules()"]
    G --> H["Controller<br/>(thin) + Policy via authorize()"]
    H --> I["Service<br/>DB::transaction, lockForUpdate"]
    I --> J["ActivityLogService<br/>+ Observers (audit)"]
    I --> K["Events"]
    K --> L["SendWorkItemNotifications<br/>(queued listener)"]
    H --> M["Blade view<br/>+ components"]
    I -. "BusinessRuleException" .-> N["withExceptions in bootstrap/app.php<br/>back() with error, or 422 JSON"]
```

Main files: `bootstrap/app.php`, `routes/web.php`, `app/Providers/AuthorizationServiceProvider.php` and `app/Providers/NotificationEventServiceProvider.php`.

What each step does:

- **Routing.** `bootstrap/app.php` registers `routes/web.php` and `routes/console.php` and loads five files directly under `web`: `routes/reports-export.php`, `routes/tasks.php`, `routes/tickets.php`, `routes/components.php` and `routes/client-accounts.php`. The tasks and tickets files load their own area-specific route files.
- **Global and group middleware.** `SecurityHeaders` is appended globally, so error pages carry the headers too. `SetLocale` picks the language (signed-in user's preference, then the session, then `APP_LOCALE`), `EnsureUserIsActive` signs out a deactivated account, `EnsureNotGuest` keeps the public demo visitor read-only, `LogRequestContext` adds request id, user id and IP to every log line. The `role` alias maps to `EnsureRole`.
- **Scope before policy.** `Ticket`, `Task` and `Sprint` override `resolveRouteBinding()` (traits `TicketVisibility`, `TaskVisibility`, `SprintVisibility`). An item outside the signed-in person's scope does not exist for them: the URL answers 404 before any FormRequest or policy runs. An item inside the scope but not allowed answers 403 from the policy.
- **FormRequest.** `authorize()` calls the same policies or gates; `rules()` validates; messages come from `lang/{ar,en}/requests.php`.
- **Controller.** Takes validated data, calls one service method, returns a view or a redirect.
- **Service.** Holds the business rule. Mutating methods run in `DB::transaction`, lock the row with `lockForUpdate()` where two requests could collide, and write the audit trail through `ActivityLogService`.
- **Errors.** A `BusinessRuleException` (subclasses in `app/Exceptions`) is logged as a warning on the `domain` channel and rendered as a flash error (`back()->withInput()`) or, for JSON requests, a 422.

## 2. The nine flows

The brief for this document did not name the nine flows; this is the list the documentation area chose. Comments and `@mentions`, user administration, client accounts and search are smaller and are described at the end of section 2.

| # | Flow | Entry point |
|---|---|---|
| 1 | Sign in | `LoginController::store` |
| 2 | Create a ticket | `TicketController::store` |
| 3 | Change a ticket's status, resolve, reopen, archive | `TicketStatusController::update`, `TicketResolutionController::store` |
| 4 | Share a ticket with a client | `TicketShareController::store`, `PublicTicketController` |
| 5 | Task lifecycle | `TaskController`, `TaskService` |
| 6 | Move backlog tasks into a sprint | `BacklogController::move` |
| 7 | Sprint activate, complete, cancel | `SprintController`, `SprintService` |
| 8 | Notifications, reminders, escalation | `SendWorkItemNotifications`, `routes/console.php` |
| 9 | Reports and exports | `ReportController`, `ReportExportController` |

### 2.1 Sign in

```mermaid
sequenceDiagram
    actor U as Visitor
    participant R as routes/web.php (guest group)
    participant C as LoginController
    participant Q as LoginRequest
    participant L as RateLimiter
    U->>R: POST /login
    R->>C: store(LoginRequest)
    C->>Q: authenticate()
    Q->>L: tooManyAttempts(email|ip, 5)
    Q->>Q: Auth::attempt(email, password, remember)
    alt wrong credentials
        Q->>L: hit(throttleKey)
        Q-->>U: ValidationException (auth.failed)
    else correct
        Q->>L: clear(throttleKey)
        C->>C: session()->regenerate()
        C->>C: user.last_login_at = now()
        C-->>U: redirect()->intended(overview)
    end
```

File: `app/Http/Controllers/Auth/LoginController.php`, `app/Http/Requests/Auth/LoginRequest.php`.

- Five failed attempts per minute per e-mail and IP, then `auth.throttle` (and a `Lockout` event).
- `EnsureUserIsActive` signs out an account whose `users.is_active` became false, even with a valid session.
- There is no registration: `/register` answers 404 (decision D-2). Accounts are created by an admin (see "Smaller flows").
- Password reset: `ForgotPasswordController`, `ResetPasswordController`.

### 2.2 Create a ticket

```mermaid
sequenceDiagram
    actor U as Staff member
    participant C as TicketController::store
    participant F as StoreTicketRequest
    participant S as TicketService::create
    participant A as AttachmentService / LinkService
    participant O as TicketObserver
    U->>C: POST /tickets (multipart)
    C->>F: authorize through TicketPolicy and validate the request
    C->>S: create(data, actor, files)
    S->>S: DB::transaction
    S->>S: TicketPeopleService checks team, assignees and followers
    S->>O: save Ticket initialized by openedBy
    O->>O: assign the final reference before writing the created activity
    S->>S: TicketWorkflowService records history (TicketStatusHistory, owner = workflowOwner)
    S->>S: TicketPeopleService syncs assignees (UserAssigned unless Draft)
    S->>S: TicketPeopleService syncs followers (the creator always follows)
    S->>A: Add links and store each attachment
    Note over S,A: TicketAttachmentGuard checks 10 files and 50 MB total before storing
    S-->>C: Ticket
    C-->>U: redirect to tickets.show
```

File: `app/Services/TicketService.php`, `app/Http/Requests/StoreTicketRequest.php`, `app/Services/TicketPeopleService.php`, `app/Observers/TicketObserver.php`.

- The form request validates the input. `TicketPeopleService::assertAllowed` checks team, assignees and followers during creation and updates.
- The description is cleaned by `RichText::sanitize()` before it is stored.
- `draft` creates a private ticket (status `draft`): only its creator and the project managers can open it, and it stays out of every open list, counter and notification. Publishing is a status change from `draft` to `open` (flow 3).
- Files go to the private `attachments` disk. On failure, `TicketService::create` purges the paths of files already stored.

### 2.3 Change status, resolve, reopen, archive

```mermaid
sequenceDiagram
    actor U as Staff member
    participant C as TicketStatusController / TicketResolutionController
    participant S as TicketWorkflowService (via TicketService)
    participant E as TicketStatus
    participant H as TicketStatusHistory
    participant V as Events
    U->>C: PATCH /tickets/{ticket}/status  or  POST /tickets/{ticket}/resolve
    C->>S: changeStatus(ticket, to, actor)  or  resolve(ticket, result, summary, actor)
    S->>S: DB::transaction + Ticket lockForUpdate
    S->>E: canTransitionTo(target)
    alt transition not allowed
        S-->>U: InvalidStatusTransitionException
    else allowed
        S->>S: update status (reopen or restore clears the resolution)
        S->>H: recordHistory(from, to, owner = to.workflowOwner())
        S->>S: ActivityLogService::log (StatusChanged / Reopened / Resolved)
        S->>V: WorkItemStatusChanged (or UserAssigned when a draft is published)
    end
```

File: `app/Services/TicketWorkflowService.php` (`changeStatus`, `resolve`), `app/Enums/TicketStatus.php` (`allowedTransitions`, `workflowOwner`), `app/Services/TicketTimeService.php`.

- `changeStatus` refuses `resolved` as a target: resolving always goes through `resolve()` so that a `ResolutionResult` and a summary are stored.
- A draft leaves `draft` only for `open`, and only when the `TicketPublicationService` checks pass (description, a due date that has not passed, at least one assignee).
- A resolved ticket moves only to `reopened` or `archived`; an archived one only to `open`.
- `resolve()` writes the assignees of that moment into the `resolved` activity row (`properties.assignees`), so reports credit who held the ticket then. The newest `resolved` row counts.
- Time per party: `TicketTimeService::breakdown()` replays `ticket_status_histories`; each status maps to a `WorkflowOwner` (Tech, Operations, Customer), and `on_hold`, `resolved`, `draft`, `archived` stop the clock.

### 2.4 Share a ticket with a client

```mermaid
sequenceDiagram
    actor S as Staff member
    actor K as Client (no login)
    participant C as TicketShareController
    participant Sh as TicketShareService
    participant P as PublicTicketController
    S->>C: POST /tickets/{ticket}/share (ShareTicketRequest, policy "share")
    C->>Sh: share(ticket, expiresOn, locale)
    Sh->>Sh: lockForUpdate, token = Str::random(48)
    Sh->>Sh: write() straight to the query builder (no audit, updated_at untouched)
    K->>P: GET /s/{token} (throttle:30,1)
    P->>Sh: findActive(token)
    alt unknown, malformed, revoked, expired or deleted
        P-->>K: 404 (all look the same)
    else active
        P->>Sh: publicView(ticket) (whitelist)
        P-->>K: view public.ticket + noindex, no-store, no-referrer
    end
```

File: `app/Services/TicketShareService.php`, `app/Http/Controllers/PublicTicketController.php`, `app/Http/Controllers/TicketShareController.php`, `resources/views/public/ticket.blade.php`.

- Creating a link again replaces the old one at once. `DELETE /tickets/{ticket}/share` calls `revoke()`.
- `TicketShareService::publicView()` is the whitelist of what a client sees. Internal data is never passed to the view.
- Who may share: admins, project managers and the members assigned to the ticket (`TicketPolicy::share`); never a draft.

### 2.5 Task lifecycle

```mermaid
sequenceDiagram
    actor U as Staff member
    participant C as TaskController
    participant S as TaskService
    participant G as TaskTeamGuard
    participant Sp as SprintService
    participant O as TaskObserver
    U->>C: POST /tasks
    C->>S: create(data, actor, files)
    S->>G: assertCanUseTeam, assertCanAssign, assertCanPlanSprint
    S->>Sp: assertAcceptsTask(sprint, teamId) (same team, open sprint)
    S->>S: Task::create, reference "TSK-" + (1000 + id)
    S->>S: TicketPeopleService syncs assignees, checklist items, LinkService, AttachmentService
    U->>C: PATCH /tasks/{task} (status) or POST /tasks/{task}/complete
    C->>S: update / changeStatus / complete
    S->>S: lockForUpdate, TaskStatus::canTransitionTo
    S->>O: save (completed_at / blocked_at kept consistent)
    S->>S: log StatusChanged or TaskCompleted (+ assignee snapshot)
    S->>S: WorkItemStatusChanged event
```

File: `app/Services/TaskService.php`, `app/Services/TaskTeamGuard.php`, `app/Observers/TaskObserver.php`, `app/Enums/TaskStatus.php`.

- `complete()` also ticks every open checklist item. `TaskStatus::Completed` and `Cancelled` can be reopened (`allowedTransitions()`).
- A `draft` task can only be published (to `to_do`) or cancelled; nothing moves back into `draft`.
- `moveStalled()` moves a blocked task that is already in a sprint. The local task refactor (`62581fb`) centralizes the status vocabulary in `TaskStatus`, task ownership in `TaskVisibility`, and requires a viewer for `TaskInsightService` reads.
- `TaskAttachmentGuard` and `TicketAttachmentGuard` hold the cumulative limit: at most 10 files and 50 MB per item, existing plus new.

### 2.6 Move backlog tasks into a sprint

```mermaid
sequenceDiagram
    actor M as Admin or project manager
    participant C as BacklogController::move
    participant R as MoveBacklogRequest
    participant B as BacklogService::moveToSprint
    participant Sp as SprintService::assertAcceptsTask
    M->>C: POST /backlog/move
    C->>R: authorize (gate manage-backlog) + validate
    C->>B: moveToSprint(taskIds, sprintId, actor)
    B->>B: DB::transaction
    B->>B: Lock destination sprint before task rows
    B->>B: Task::backlog()->whereIn(id)->lockForUpdate()
    B->>B: count differs from request? SprintStateException::invalidDestination
    loop every task
        B->>Sp: assertAcceptsTask(sprint, task.team_id)
        Sp-->>B: SprintStateException (closed) or TeamMismatchException
    end
    B->>B: task.sprint_id = sprint.id, log MovedToSprint
```

File: `app/Services/BacklogService.php`, `app/Http/Controllers/BacklogController.php`, `app/Http/Requests/MoveBacklogRequest.php`.

- One task from another team cancels the whole move (the transaction rolls back).
- `returnToBacklog()` sets `sprint_id` to null and logs `MovedToBacklog`.

### 2.7 Sprint activate, complete, cancel

```mermaid
sequenceDiagram
    actor M as Admin or project manager
    participant C as SprintController
    participant S as SprintService
    participant O as SprintObserver
    participant V as SprintCompleted event
    M->>C: POST /sprints/{sprint}/activate | complete | cancel
    C->>S: activate / complete(sprint, mode, destinationId, actor) / cancel
    S->>S: DB::transaction, Sprint lockForUpdate
    S->>S: status check (Planned to activate, Active to complete, open to cancel)
    S->>O: saving(): active_team_id = team_id when Active, else null
    Note over S,O: the unique index on sprints.active_team_id<br/>is the last word (ActiveSprintExistsException)
    S->>S: unfinished non-draft tasks: next sprint or backlog, carry_over_reason
    S->>S: log SprintCompleted, dispatch SprintCompleted (after commit)
    S-->>V: SendWorkItemNotifications::handleSprintCompleted
```

File: `app/Services/SprintService.php`, `app/Observers/SprintObserver.php`, `app/Http/Controllers/SprintController.php`, `app/Enums/CompleteSprintMode.php`.

- `complete()` takes a `CompleteSprintMode`: `next_sprint` (needs a destination of the same team that still accepts tasks) or `backlog`.
- Drafts are neither carried over nor counted as unfinished; `cancel()` returns every unfinished non-draft task to the backlog.
- **Sprint progress** is `completed / counted`, where drafts and cancelled tasks are listed but never counted (`SprintService::progress`, `excludedFromProgress`). It is not the report's delivery rate.

### 2.8 Notifications, reminders, escalation

```mermaid
flowchart TD
    S["Services dispatch events:<br/>UserAssigned, UserMentioned, WorkItemStatusChanged,<br/>WorkItemPriorityChanged, ReminderCreated, SprintCompleted"]
    S --> M["NotificationEventServiceProvider::boot<br/>(explicit map, discovery is off)"]
    M --> L["SendWorkItemNotifications::handle*<br/>(ShouldQueue)"]
    L --> N["NotificationService::notify<br/>(active, distinct recipients)"]
    N --> W["WorkItemNotification::via"]
    W --> I["InAppChannel<br/>row in user_notifications"]
    W --> E["mail: WorkItemNotificationMail<br/>(only if notify_by_email)"]
    CR["routes/console.php"] --> R1["SendDueReminders (every minute)<br/>ReminderService::dispatchDue"]
    CR --> R2["EscalateOverdueTasks (hourly)<br/>TaskEscalationService::run"]
    CR --> R3["PruneReadNotifications (03:00)"]
    R1 --> N
    R2 --> N
```

File: `app/Listeners/SendWorkItemNotifications.php`, `app/Services/NotificationService.php`, `app/Notifications/WorkItemNotification.php`, `app/Notifications/Channels/InAppChannel.php`, `app/Services/ReminderService.php`, `app/Services/TaskEscalationService.php`, `routes/console.php`.

- The notification carries translation keys, not text, so the in-app row and the e-mail are rendered in the recipient's own language (`User::preferredLocale`).
- The audience of a status or priority change is the assignees plus, for tickets, the followers, minus the person who made the change.
- `CommentService::add` finds `@username` mentions (`mentionedUsers`), keeps only people who may see the item (`canBeSeenBy`), and dispatches `UserMentioned`.
- `QUEUE_AFTER_COMMIT` defaults to true in `config/queue.php`: a job queued inside a transaction is pushed only after the commit.
- `ReminderService::dispatchDue` claims each reminder with an update on `sent_at is null`, so two runs cannot send the same reminder twice.
- Escalation (`TaskEscalationService`): level 1 after 1 day overdue warns the assignees and the creator; level 2 after 3 days raises the priority one step (capped at Critical) and warns the admins and project managers of the task's team. Each level fires once per overdue period; drafts are never escalated.
- `SendWeeklyReport` exists (and `WeeklyReportTest` covers it) but is **not scheduled** in `routes/console.php`; see K-4.

### 2.9 Reports and exports

Controllers authorize the report or export. Report building and file generation are separate after the local report refactor (`6b1bab8`). `ReportService` delegates the ticket, task and sprint calculations to `TicketReport`, `TaskReport` and `SprintReport`. `app/Support/ReportFilters.php` holds the filter value object.

Ticket exports share a row source (`TicketRows`). `app/Services/Reports/Exports/` contains the separate CSV, PDF and XLSX exporters plus `ExportLimits`. The achievement flow builds the report and uses `AchievementPresenter` for display. See `routes/reports-export.php` for PDF/XLSX entry points and [the operations guide](operations-guide.md) for usage.

### Smaller flows

- **Comments.** `CommentController::storeForTicket` / `storeForTask` call `CommentService::add`; deleting is `CommentPolicy::delete` (the author, or a project manager; an item out of scope answers 404).
- **User administration.** `UserController::update` calls `UserService::updateAccess`: role, team and active flag, never your own, and the last active admin can never lose admin rights (`LastAdminException`, checked under `lockForUpdate`).
- **Client accounts.** `ClientAccountController::store` calls `Admin\ClientAccountService::create`: the account is always a `stakeholder`. Route `admin.clients.create`, admin only; there is no link to it in the interface.
- **Search.** `SearchController` calls `SearchService::search`: tickets, tasks and sprints, each through `visibleTo`.

## 3. The sprint lock order

Two rules keep concurrent requests from corrupting a sprint: lock the same rows in the same order, and let a unique index have the last word.

```mermaid
flowchart TD
    A["SprintService::complete — DB::transaction"] --> B["1. Sprint (the one being completed)<br/>lockForUpdate()->findOrFail"]
    B --> C["2. Destination sprint if carrying tasks forward"]
    C --> D["3. Lock unfinished, non-draft task rows"]
    D --> E["4. Update each task (sprint_id, carry-over reason), log, count"]
    E --> F["5. Update the sprint: Completed, completed_at, completed_by"]
    F --> G["6. Log SprintCompleted, dispatch SprintCompleted event"]
    H["SprintService::activate"] --> I["Sprint lockForUpdate, must be Planned"]
    I --> J["assertNoActiveSprint(team) — check"]
    J --> K["update status = Active"]
    K --> L["unique index sprints.active_team_id<br/>UniqueConstraintViolationException → ActiveSprintExistsException"]
    M["BacklogService::moveToSprint"] --> N["Lock destination sprint, then backlog task rows"]
```

File: `app/Services/SprintService.php` (`complete`, `activate`, `cancel`, `resolveDestination`), `app/Services/BacklogService.php` (`moveToSprint`), `app/Observers/SprintObserver.php`, `database/migrations/2025_01_01_000004_create_sprints_table.php`.

- `complete` and `cancel` lock the sprint row first, so two requests on the same sprint run one after the other. The second one finds the sprint closed and gets `SprintStateException`.
- `activate` re-reads the sprint under lock, checks that the team has no other active sprint, and relies on the unique index for the case where two requests passed the check together. `SprintService::create` does the same when a sprint is created as active.
- A backlog move locks the destination sprint before it locks the task rows. Sprint completion locks its source and any destination before locking task rows.
- `ConcurrencyTest` covers backlog moves racing with sprint completion and checks that both sprint rows are locked before tasks during carry-over. It needs real MySQL.

## 4. The presentation layer

```mermaid
flowchart LR
    C["Controllers<br/>view('...', [...])"] --> L["layouts/app, guest, public<br/>resources/views/layouts"]
    L --> V["Views by area<br/>tickets, tasks, sprints, reports,<br/>notifications, overview, ..."]
    V --> BC["Anonymous Blade components<br/>resources/views/components/*"]
    V --> CC["Class components<br/>App\View\Components\Tickets\HealthCard, OpenCard<br/>App\View\Components\Tasks\HealthCard, BacklogCard"]
    NC["NavigationComposer<br/>(View::composer layouts.app)"] --> L
    V --> RT["x-rich-text<br/>RichText::render"]
    V --> T["__() keys<br/>lang/ar, lang/en"]
    E["Enums + HasOptions::label()<br/>langKey() → lang/*/enums.php"] --> V
    SUP["App\Support:<br/>ActivityPresenter, DurationFormatter, Percent, ReportFilters"] --> V
    L --> VT["@vite: resources/css/app.css,<br/>resources/js/app.js → public/build"]
    VT --> JS["Alpine.js, Lucide icons, TipTap editor (rich-editor.js),<br/>Chart.js (charts.js, canvas data-chart)"]
```

File: `resources/views/layouts/app.blade.php`, `app/View/Composers/NavigationComposer.php`, `app/View/Components/`, `app/Support/`, `resources/js/app.js`, `app/Providers/PresentationServiceProvider.php`.

- **Server-rendered Blade.** There is no JSON API for the interface. Alpine.js adds behaviour; Chart.js draws a canvas from a `data-chart` JSON attribute (no inline script).
- **Languages.** Arabic (default, RTL) and English; every user-facing string is a key in `lang/ar` and `lang/en`. `tests/Unit/LanguageFilesTest.php` fails if a key exists in one language only. Enums expose `label()` through `HasOptions` and `langKey()`.
- **Rich text.** `RichText::sanitize()` runs when a description is written; `RichText::render()` runs when it is shown, through `<x-rich-text>` only. `{!! !!}` appears nowhere else, and `RichTextFlowTest` enforces it.
- **Notification bell.** `NavigationComposer` feeds the bell; an item the recipient can no longer see is blanked out before it reaches the view (QA-01).
- **Pagination.** `Paginator::defaultView('vendor.pagination.mmg')` (`PresentationServiceProvider::boot`).
- **Components gallery.** `/components` (admin only): `ComponentsGalleryController`, `App\Support\ComponentsGallery\{Gallery, Catalog, Samples}`, `resources/views/components-gallery`.
- **The sidebar is not role-aware.** `layouts/app.blade.php` builds `$nav` without a role check, so a client (stakeholder) sees links that answer 403 (K-3).

## 5. Known issues

These are defects read from the code of this snapshot. They are listed, not fixed, by the documentation area. The same list is in `docs/status.md`.

| ID | Issue | Where | Effect |
|---|---|---|---|
| K-2 | N-01: the notification details page shows the team, the assignees and the item's activity to anyone who can see the item, including a client who follows a ticket. | `resources/views/notifications/show.blade.php` lines 47–58, `NotificationController::show` | A client follower sees staff-only data that `TicketPolicy::viewInternal` hides on the ticket page. |
| K-3 | The sidebar shows Tasks, Backlog, Sprints and the three report links to every role. | `resources/views/layouts/app.blade.php` (`$nav`) | A client clicks a link and gets 403. |
| K-4 | `SendWeeklyReport` is not scheduled. | `routes/console.php` | The weekly e-mail to admins is never sent unless someone dispatches the job. |
| K-5 | `.env.example` says "Mailpit in docker-compose" but the repository has no `docker-compose` file. | `.env.example` | Misleading comment only. |

Open from the QA reports and not re-checked here: S-13 (`ext-intl` is not declared in `composer.json`, but `Attachment::humanSize` calls `Number::fileSize`, which Laravel documents as needing it).
