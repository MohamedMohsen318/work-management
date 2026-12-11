# تسليم آية: صلاحيات المهام (52 خلية في PermissionMatrixTest)

**الحالة:** مكتوب ومتأكد منه بالقراءة و`php -l` ونسخة Python من السكربت على نسخة من الـsnapshot (34 تعديل، بيطابقوا مرة واحدة، والتشغيل التاني كله "already applied"). **phpunit ما اتشغّلش عندي** (مفيش vendor/MySQL/PowerShell). ملحوظة: `docs/qa/incomplete-triage.md` مش موجود في الزيب، فحسبت الخلايا من `PermissionActions` نفسه: كل خلايا المهام المختلفة عن اليوم = 52 بالظبط.

## الخلايا (52)
| الإجراء | الأدوار اللي بتتحوّل | عدد |
|---|---|---|
| `tasks.index` | client, client_follower (403) | 2 |
| `tasks.show` | follower, outsider, client, client_follower (404) | 4 |
| `tasks.update` · `tasks.destroy` · `tasks.complete` · `tasks.comments.store` · `tasks.reminders.store` · `tasks.checklist.store` · `tasks.attachments.store` · `tasks.links.store` · `checklist.update` · `checklist.destroy` | follower, outsider, client, client_follower (404) | 10 × 4 = 40 |
| `tasks.update.sprint` | follower, outsider, client, client_follower (404) + creator, assignee (403، T-06) | 6 |

مفيش قرار منتج محتاج منكم لـ52 خلية.

## إزاي اشتغلت
- القاعدة في مكان واحد: `Task::scopeVisibleTo` و`canBeSeenBy`. الـ404 من `Task::resolveRouteBinding` (وChecklistItem) قبل الـPolicy والـFormRequest. العميل: `viewAny` بقت `canWork()` فصفحات المهام 403 وأي مهمة 404.
- T-06: `UpdateTaskRequest::authorize` بيرفض `sprint_id` مختلف لغير المديرين. **إصلاح باج:** `prepareForValidation` كان بيمسح السبرنت لو الحقل ما اتبعتش.
- النطاق على الاستعلام: القايمة والفلاتر والعدادات (`TaskStatsService` جديدة) وكارت الـBacklog والصحة والتوزيع والمتوقفة.

## الملفات
- **جديد (2):** `app/Services/TaskStatsService.php`، `tests/Feature/TaskVisibilityTest.php` (18 اختبار).
- **متعدّل بـapply-aya.ps1 (11 كود):** `Task`, `ChecklistItem`, `TaskPolicy`, `UpdateTaskRequest`, `tasks/show.blade.php`, `TaskController`, `TaskInsightService`, `BacklogCard`, `HealthCard`, `TaskWorkloadController`, `StalledTaskController`.
- **اختبارات قديمة اتعدّلت (5)، بسبب القاعدة الجديدة:** `TaskTest` (اتنين: عضو بيشوف مهمة من فريق تاني)، `DraftTaskTest` (واحد)، `RichTextFlowTest` (اتنين، ملف مش بتاعي)، `StalledTaskMoveTest` (العميل 404 بدل 403)، `TaskWidgetsTest` (التوزيع بفريق العضو، والعميل 403).
- **docs (بـapply-aya-status.ps1):** `docs/status.md` وقسم جديد في `docs/handoff/tasks.md`.

## التطبيق
1. فك الزيب في جذر المشروع.
2. `powershell -ExecutionPolicy Bypass -File .\apply-aya.ps1 -DryRun` ثم من غير `-DryRun`. بيتخطى اللي اتطبّق، ولو تعديل ما طابقش مرة واحدة بيوقف ومبيكتبش حاجة.
3. `powershell -ExecutionPolicy Bypass -File .\apply-aya-status.ps1`
4. `php vendor\bin\phpunit --group matrix` ثم الـsuite كلها.

## برا ملفاتي (لازم صاحبه) ومش ضمن الـ52
- تعليقات/مرفقات/روابط المهمة بالـid (`{attachment}` `{comment}` `{link}`): الـbinding في موديلات مشتركة مع أمل، فمهمة برا النطاق بترجع 403 مش 404.
- البحث والـOverview والتقارير والإشعارات و`LookupService` لسه بتشوف مهام كل الفرق.
- `OpenDecisionsTest` (خريطة الانتقالات) و`UploadLimitsTest` (الحد التراكمي وسقف الطلب): الكود جاهز عندي من تسليمات سابقة، والاختبارين لسه incomplete في ملفات نور.
- `backlog.index` للعميل بقى 403 كأثر جانبي (خلية سهير S-2 بتخضر لوحدها).
