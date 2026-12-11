# سبيكة منطقة المهام (مكتوبة على الكود الحقيقي)

| البند | الملفات الأساسية |
|---|---|
| 6 نقل المتوقفة | `TaskService::moveStalled` ← `update(['sprint_id'])` ← `sprintFor` ← `SprintService::assertAcceptsTask`؛ `StalledTaskController`, `MoveStalledTaskRequest`, `TaskPolicy::moveStalled`, `routes/tasks/stalled.php` |
| 5 Draft والجارد | `TaskStatus::Draft`, `allowedTransitions()`, `canTransitionTo()`؛ فحص في `TaskService::applyStatus`. Draft→ToDo/Cancelled فقط، ومفيش انتقال إلى Draft |
| 5 الكروت والجدول | `TaskInsightService` (`backlogCard`, `health`, `workload`)، components `x-tasks.backlog-card` و`x-tasks.health-card`، `TaskWorkloadController` (`/task-workload`) |
| التصعيد | `TaskEscalationService` + `EscalateOverdueTasks` (hourly في `routes/console.php`) |
| المرفقات | `TaskAttachmentGuard` يُستدعى من `AttachmentService::storeMany` للـTask فقط |
| المسؤولون وقت الإكمال | `TaskService::completionSnapshot` يضيف `assignees` لسجل `task_completed` |

القرارات: Stalled = Blocked، مفيش `TeamContext` ولا `config/tasks.php` (الثوابت جوه الـservices)، مفيش `TaskTransitionService` جديد، `ticket_id` ما اتلمسش.
