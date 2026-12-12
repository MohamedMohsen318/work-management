# Soheir: LookupService and OverviewService scope (Sprint::visibleTo, Task::visibleTo)

Scope: `LookupService::openSprints()`, `OverviewService` (summary, openTasksAt, overdueAt, currentSprint, attention, workload). Nothing else.

Bodies read before editing, including `OverviewService::workload()` lines 95-110: it queries `User` with `withCount` on `assignedTickets`, `assignedTasks` and `followedTickets`, so it had no direct Task/Sprint query; the leak was the unscoped `assignedTasks` count.

## What each method does now
| Method | Scope applied |
|---|---|
| `LookupService::openSprints(User $viewer)` | `Sprint::visibleTo($viewer)` (required argument, so no caller can forget it) |
| `OverviewService::summary()` | `open_tasks` and the task half of `overdue` use `Task::visibleTo($user)` |
| `openTasksAt()`, `overdueAt()` | take the viewer; task queries use `Task::visibleTo` (the week-ago delta uses the same scope) |
| `currentSprint()` | `Sprint::visibleTo($user)`, and `SprintService::overview($sprint, $user)` so the sprint's task list is scoped too |
| `attention()` | `tasks` and `blocked` tabs use `Task::visibleTo($viewer)` |
| `workload()` | `assignedTasks as tasks_count` uses `Task::visibleTo($viewer)`; no Sprint query exists in this method |

## Callers of `openSprints()` (all updated)
1. `TaskController::index`: `openSprints($request->user())`
2. `TaskController::create`: `openSprints($request->user())`
3. `TaskController::show`: `openSprints($request->user())->where('team_id', $task->team_id)`
4. `StalledTaskController::index`: `openSprints(auth()->user())`
5. `BacklogController::index`: `openSprints($user)` (still managers only; members get an empty list as before)

## Blocked (not touched): tickets in Overview
`Ticket::visibleTo` does not exist yet (Amal is building it). Still unscoped: `summary()` open_tickets and the ticket half of `overdue`; `openTicketsAt()`; the ticket half of `overdueAt()`; the `tickets` tab in `attention()`; `workload()` `assignedTickets` and `followedTickets` counts. Add `->visibleTo($viewer)` at those lines when it lands (the viewer is already passed to every one of these methods).

## Not changed on purpose
`workload()` still lists users of every team (names and teams); only the task counts are scoped. `LookupService::users()` and `teams()` have no Sprint/Task query.

## Existing tests changed (they read tasks as a member of a random team)
`OverviewAttentionTest` (6 tests) and `OverviewAttentionRulesTest` (2 places) now sign in as a project manager, who sees every task.
