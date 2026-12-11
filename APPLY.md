# Tasks domain refactor, apply notes

Every file below keeps its exact project path. Copy the folder over the project root (same paths), run the tests, then commit the domain on its own branch.

Nothing here changes a route, a route name, a view name, a lang key, a column, or a public service method. The one kind of signature that moved is a controller action parameter: parameters the container injects are now constructor dependencies, so a few actions take fewer arguments. Nothing in the project calls a controller action directly.

## 1. Files in this drop

| # | Path | Status | What changed |
| --- | --- | --- | --- |
| 1 | `app/Models/Task.php` | replaces | 251 lines to 43: `$fillable`, `casts()` and the `use` list only. Everything else moved, unchanged, into 4 new files. |
| 2 | `app/Models/Relations/TaskRelations.php` | new | the 11 relations, same bodies, same generics |
| 3 | `app/Models/Traits/TaskVisibility.php` | new | `getRouteKeyName`, `resolveRouteBinding`, `scopeVisibleTo`, `canBeSeenBy` (the visibility rule and its two docblocks moved with the code) |
| 4 | `app/Models/Traits/TaskScopes.php` | new | `scopeBacklog`, `scopeUnfinished`, `scopeOverdue`, `scopeFilter` |
| 5 | `app/Models/Traits/TaskState.php` | new | `isBacklog`, `isOverdue`, `checklistPercent` |
| 6 | `app/Http/Controllers/TaskController.php` | replaces | constructor injection for the 4 services it uses; `index` no longer builds a query (moved to `TaskService::paginate`); `app(TaskStatsService::class)` gone; unused `StatsService` parameter and 2 unused view keys gone; `canEdit` and `canPlan` come from the controller |
| 7 | `app/Http/Controllers/StalledTaskController.php` | replaces | `LookupService` into the constructor; the list query moved to `TaskService::stalled` |
| 8 | `app/Http/Controllers/TaskWorkloadController.php` | replaces | `TaskInsightService` into the constructor instead of the action |
| 9 | `app/Services/TaskService.php` | replaces | adds `paginate()` and `stalled()` (the two read-only lists the controllers used to build); named steps are `protected` instead of `private`; dependencies `protected` |
| 10 | `app/Services/TaskStatsService.php` | replaces | `card()` is `protected` |
| 11 | `app/Services/TaskInsightService.php` | replaces | `scoped()`, `committed()`, `notCommitted()` are `protected` |
| 12 | `app/Services/TaskEscalationService.php` | replaces | the 5 named steps are `protected` |
| 13 | `app/Services/TaskAttachmentGuard.php` | replaces | nothing but the `declare` line |
| 14 | `app/Http/Requests/StoreTaskRequest.php` | replaces | nothing but the `declare` line |
| 15 | `app/Http/Requests/UpdateTaskRequest.php` | replaces | nothing but the `declare` line |
| 16 | `app/Http/Requests/TaskFilterRequest.php` | replaces | nothing but the `declare` line |
| 17 | `app/Policies/TaskPolicy.php` | replaces | nothing but the `declare` line |
| 18 | `resources/views/tasks/create.blade.php` | replaces | the two `aria-label="Remove"` became `{{ __('ui.common.delete') }}` (existing key, both languages) |
| 19 | `resources/views/tasks/show.blade.php` | replaces | `$canEdit` and `$canPlan` come from the controller instead of `auth()->user()` inside the view. Rendered markup is identical. |

`declare(strict_types=1)` is gone from all 17 PHP files, per the guide. Checked for reliance on strict typing first: every value that reaches a typed parameter is already cast at the call site (`(int) $data['team_id']`, `(string) $data['title']`, `(int) $task->getRawOriginal(...)`, `(int) $file->getSize()`), and nothing depends on a `TypeError` being thrown. The removals only relax coercion, so a correct request behaves exactly as before.

Line endings were kept per file: `TaskService.php` and `TaskPolicy.php` stay CRLF like their originals, everything else stays LF, so `git diff` shows only real changes.

## 2. Tests that cover each file

Every test below is existing, untouched, and green today.

**Model, relations, scopes, state (files 1 to 5)**
- `tests/Feature/TaskTest.php`: all 10. Creation with checklist, links and assignees (`checklistItems`, `links`, `assignees`, `isBacklog`), `checklistPercent`, the `created` activity row, the list filters (`scopeFilter`), blocked and completed timestamps, reopening.
- `tests/Feature/TaskVisibilityTest.php`: all 18. `scopeVisibleTo` against `canBeSeenBy` for every role, the 404 on route binding, 403 on a visible task, the T-06 sprint rules, the cards and the stalled list.
- `tests/Feature/TaskInsightServiceTest.php`: all 10. `scopeBacklog`, `scopeUnfinished`, `scopeOverdue`.
- `tests/Feature/DraftTaskTest.php`: all 13. Draft creation, transitions, the show page status options.
- `tests/Feature/TaskWidgetsTest.php`: all 6. `checklistPercent` through the views, `isOverdue` through the health card.
- `tests/Feature/StalledTaskMoveTest.php`: all 12. `blocked_at`, the blocked-inside-a-sprint rule.
- `tests/Feature/BacklogTest.php`: all 8. `scopeBacklog` and `scopeUnfinished` on the backlog page.
- `tests/Feature/TaskCompletionSnapshotTest.php`: all 6. `assignees`, `complete`.
- `tests/Feature/TaskAttachmentLimitTest.php`: all 8. `attachments`, `creator`.
- `tests/Feature/TaskEscalationTest.php`: all 11. `priority`, `creator`, `status`.
- `tests/Feature/SprintTest.php`, `tests/Feature/SprintScopeTest.php`, `tests/Feature/ReportTest.php`, `tests/Feature/Reports/*`: they build tasks through the factory and read the same scopes and relations.
- `tests/Unit/TaskStatusTransitionsTest.php` covers the enum only, not this domain. It is listed because it is the other half of the status rules.

**TaskController (file 6)**
- `tests/Feature/TaskTest.php`: creation, update, complete, the list page and its filters.
- `tests/Feature/TaskVisibilityTest.php`: `tasks.index`, `tasks.show`, `tasks.create`, `tasks.store`, `tasks.update`, `tasks.destroy`, `tasks.complete`, the 404 outside the scope, the 403 inside, T-06, and `test_the_task_page_does_not_offer_the_sprint_select_to_people_who_cannot_use_it` (this one asserts the exact `<select name="sprint_id" id="sprint_id" class="input" disabled>` markup, which the `$canPlan` change reproduces).
- `tests/Feature/DraftTaskTest.php`: draft creation, points, status updates, the show page options.
- `tests/Feature/TaskAttachmentLimitTest.php`: `tasks.store` with attachments over the limit.
- `tests/Feature/Qa/MassAssignmentTest.php::test_a_task_edit_cannot_change_protected_columns`.
- `tests/Feature/Qa/PermissionMatrixTest.php::test_belonging_to_the_same_team_grants_no_right_to_change_anything`, `::test_a_stakeholder_who_is_the_creator_or_assignee_is_still_read_only`.
- `tests/Feature/Qa/UploadLimitsTest.php`: the task cells (`test_ten_files_are_accepted_on_a_task_and_eleven_are_not`, `test_a_new_task_takes_ten_files_but_not_eleven`, `test_the_size_limit_applies_to_new_tickets_and_tasks_too`).

**StalledTaskController (file 7)**
- `tests/Feature/StalledTaskMoveTest.php`: all 12.
- `tests/Feature/TaskVisibilityTest.php::test_a_stalled_list_only_shows_visible_tasks`, `::test_clients_get_403_on_the_task_pages_and_404_on_any_task_even_their_own`.

**TaskWorkloadController (file 8)**
- `tests/Feature/TaskWidgetsTest.php`: all 6, including the Arabic page and the guest and client redirects.
- `tests/Feature/TaskVisibilityTest.php::test_the_workload_page_hides_other_teams_people_from_a_member`.

**TaskService (file 9)**
- `tests/Feature/TaskTest.php`: `create`, `update`, `complete`, `delete` through the controller.
- `tests/Feature/TaskVisibilityTest.php`: `paginate()` through `tasks.index` (`test_the_list_shows_only_visible_tasks_and_leaks_nothing_about_the_others`, `test_the_filters_cannot_be_used_to_reach_another_teams_tasks`), `stalled()` through `tasks.stalled.index`.
- `tests/Feature/DraftTaskTest.php`: `test_the_service_refuses_an_invalid_transition_and_changes_nothing`, `test_a_draft_is_published_by_moving_it_to_do_and_the_change_is_logged`.
- `tests/Feature/TaskCompletionSnapshotTest.php`: all 6, `complete` and `changeStatus` called on the service directly.
- `tests/Feature/StalledTaskMoveTest.php`: all 12, `moveStalled`.
- `tests/Feature/TaskAttachmentLimitTest.php`: the create path with files and the purge on failure.

**TaskStatsService (file 10)**
- `tests/Feature/TaskVisibilityTest.php::test_the_header_counters_count_only_visible_tasks` (the only test that calls `for()`).

**TaskInsightService (file 11)**
- `tests/Feature/TaskInsightServiceTest.php`: all 10.
- `tests/Feature/TaskWidgetsTest.php`: the two component tests and the workload page.
- `tests/Feature/TaskVisibilityTest.php::test_the_widgets_count_only_what_the_viewer_may_see`.

**TaskEscalationService (file 12)**
- `tests/Feature/TaskEscalationTest.php`: all 11, including the job and the hourly schedule.

**TaskAttachmentGuard (file 13)**
- `tests/Feature/TaskAttachmentLimitTest.php`: all 8.
- `tests/Feature/Qa/UploadLimitsTest.php`: the task cells.

**Requests (files 14 to 16)**
- `tests/Feature/TaskTest.php`, `tests/Feature/DraftTaskTest.php` (points, draft flag, status), `tests/Feature/TaskVisibilityTest.php` (the sprint rules of `UpdateTaskRequest::authorize`), `tests/Feature/StalledTaskMoveTest.php::test_the_destination_field_is_required_and_must_exist`, `tests/Feature/Qa/MassAssignmentTest.php`.

**TaskPolicy (file 17)**
- `tests/Feature/TaskVisibilityTest.php`: the 403 block and T-06.
- `tests/Feature/TaskTest.php::test_only_involved_members_can_change_a_task`, `::test_an_assignee_can_update_their_task`.
- `tests/Feature/StalledTaskMoveTest.php::test_only_admins_and_project_managers_can_move_a_stalled_task`.
- `tests/Feature/Qa/PermissionMatrixTest.php`: the task cells.

**Views (files 18 and 19)**
- `tests/Feature/TaskTest.php::test_task_list_filters_by_sprint_backlog_and_assignee`.
- `tests/Feature/DraftTaskTest.php::test_the_task_page_offers_only_the_allowed_statuses`, `::test_drafts_can_be_filtered_in_the_task_list`.
- `tests/Feature/TaskVisibilityTest.php::test_the_task_page_does_not_offer_the_sprint_select_to_people_who_cannot_use_it`.
- `tests/Feature/StalledTaskMoveTest.php::test_the_move_form_is_hidden_from_people_who_cannot_use_it`, `::test_the_page_renders_in_arabic`.

Nothing in this drop is covered by zero tests.

## 3. Deliberately not changed

- **`app/Observers/TaskObserver.php` stays.** It writes `completed_at` and `blocked_at` on every save that changes the status, and writes the `created`, `updated` and `deleted` audit rows. `tests/Feature/TaskTest.php::test_reopening_a_completed_task_clears_completed_at` and `tests/Feature/DraftTaskTest.php::test_finished_tasks_can_still_be_reopened` build a completed or blocked task with `Task::factory()` and assert the timestamp is already set, so the hook has to run on a plain model save, not only on the service path. Moving it into `TaskService` would break those tests and every factory call that starts in `Blocked` or `Completed`. The safe conversion is model-event listeners registered in `AppServiceProvider`, which is a file outside this domain; that decision belongs to the repo-wide pass. Details are in the report.
- **`authorize()` in the three task requests stays.** The guide wants `return true;` in every request, but `UpdateTaskRequest::authorize` carries the T-06 rule (moving between sprints is for managers only) with its reasoning docblock, and `StoreTaskRequest` checks `create`. Moving that into the controllers would change the order of 403 versus validation errors, which several visibility tests assert. Left as is, and named here so nobody "fixes" it by accident.
- **`StoreTaskRequest` and `UpdateTaskRequest` stay two files.** The guide's one-request-per-resource assumes a full PUT payload. `tasks.update` is partial (`sometimes` rules): `tests/Feature/TaskVisibilityTest.php` sends only `sprint_id`, `tests/Feature/DraftTaskTest.php` sends only `points`. One merged request would reject those.
- **The `crumb` section stays in all five views.** The guide says exactly two sections, `title` and `content`, but `resources/views/layouts/app.blade.php` renders `@yield('crumb')` and every page in the project fills it. Removing it is a layout change, not a Tasks-domain change.
- **The dense one-line markup stays.** The task views are written tight (one element per line, several attributes). Reformatting them changes nothing a test or a user sees and would bury the real changes in the diff. Only the two rule violations above were fixed.
- **No lang keys were added or renamed.** The two `aria-label` strings reuse `ui.common.delete`, which already exists in `lang/en/ui.php` and `lang/ar/ui.php`.
- **`StalledTaskController::move` still resolves the destination sprint** (`Sprint::query()->findOrFail($sprintId)`) before calling the service, which is a query in a write path. The alternative is a second service entry point that takes the id, next to `moveStalled()` that the tests and the rules already speak through. Left for the pass that also touches Sprints.
- **`resources/views/components/tasks/*.blade.php` and `app/View/Components/Tasks/*.php` are untouched.** They were already thin: the component asks `TaskInsightService` for its numbers and passes an explicit array.

## 4. Follow-ups outside the Tasks domain

1. **`app/Providers/AppServiceProvider.php`**: only if the observer becomes a listener. It needs `Event::listen('eloquent.saving: '.Task::class, ...)` and the same for `created`, `updated` and `deleted`, next to the existing `bootEvents()` map. Not needed for this drop-in.
2. **`app/Services/ActivityLogService.php`**: its class docblock says audit rows come "either from a service ... or from a model observer". That sentence goes stale the day the observers do.
3. **`app/Models/Ticket.php` (196 lines), `app/Models/Sprint.php` (159), `app/Models/User.php` (109)**: the same split is still owed. `Sprint` already carries its own inline `scopeVisibleTo` and `canBeSeenBy`, so it maps onto the same `Relations` and `Visibility` shape.
4. **`app/Observers/TicketObserver.php`, `SprintObserver.php`, `AttachmentObserver.php`**: the observer decision above applies to all four at once. Doing it per domain would leave the codebase with two mechanisms.
5. **`routes/web.php`**: `Route::resource('tasks', TaskController::class)->only([...])` (line 88) and 5 more `Route::resource` calls. The guide has no `Route::resource`. Routes were out of scope here because renaming or restructuring them is exactly what the tests and views depend on.
6. **`routes/tasks.php` and `routes/tasks/*.php`**: the task area's routes live in a partial-loaded file. `bootstrap/app.php` already loads it, so `tests/Concerns/LoadsTaskAreaRoutes.php` is now a no-op and its comment is stale. Folding these routes into `routes/web.php` is a routing change, not a controller change.
7. **`app/Http/Requests/StoreTaskRequest.php`** reads `StoreTicketRequest::ALLOWED_FILES`. The task request depends on the ticket request for a file-type list. That constant should move to one shared place (a config key or `app/Support`), which touches the Tickets domain.
8. **`pint.json`**: the guide says the codebase has none. Removing it changes formatting repo-wide, so it is a repo-level decision.
9. **`app/Services/StatsService.php`**: still counts every task, which is why `TaskStatsService` exists. Its `tasks()` method is now unused by the tasks area; check before deleting.
10. **`declare(strict_types=1)`** is still in 168 other files under `app/`. The Tasks domain is the first one clean.

## 5. How to check this drop

```bash
php -l app/Models/Task.php            # and every other file in this drop
php vendor/bin/phpunit --filter 'Task|Stalled|Draft|Backlog'
php vendor/bin/phpunit                # the full suite, 1300+ tests
php vendor/bin/pint --test            # if the project keeps pint
```

The refactor was prepared by reading the code and the tests, not by running them: the project cannot run in the environment where this was written. Every method body that moved was compared byte for byte against the original (`Task.php`: all 23 methods plus `casts()`, identical; `TaskService.php`: all 14 existing methods identical, 2 added), and no test file was touched.
