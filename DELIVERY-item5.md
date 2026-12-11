# تسليم: بند 5: Draft والجارد وكارت الـBacklog وكارت الصحة وجدول التوزيع

- `TaskStatus::Draft` (Draft→ToDo/Cancelled فقط) + جارد في `TaskService::applyStatus`. حقل `points` (migration). صفحة `/task-workload` والـcomponents `x-tasks.backlog-card` و`x-tasks.health-card`.
- **لازم تضيفوا ترجمة draft** في `lang/en|ar/enums.php` جوه `task_status`: `'draft' => 'Draft',` و`'draft' => 'مسودة',`.
- أرقام الصحة والتوزيع افتراضاتي (20% / 3 أيام / 7 أيام / 20 نقطة / 3 مهام) ثوابت في `TaskInsightService`. الشكل الكامل لأمل في docs/handoff/tasks.md.
- `routes/tasks.php` لازم تسجّلوه في `bootstrap/app.php`.

## التطبيق (من جذر المشروع)
1. فك الزيب فوق المشروع (ملفات جديدة بس، مفيش overwrite لملف موجود غير `tests/Concerns/LoadsTaskAreaRoutes.php` و`tests/Unit/TaskAreaLanguageTest.php` و`routes/tasks.php` والـlang بتاعتي لو اتسلّمت قبل كده).
2. `powershell -ExecutionPolicy Bypass -File .\apply-item5.ps1`: بيعدّل الملفات الموجودة، وكل تعديل لازم يطابق مرة واحدة وإلا يوقف ومبيكتبش حاجة.
3. `powershell -ExecutionPolicy Bypass -File .\apply-item5-status.ps1`: بيحدّث سطر آية في `docs/status.md` (وبند الـbacklog المرتبط).
4. `php artisan migrate` لو الزيب فيه migration، وبعدها الاختبارات.

الاختبارات ما اتشغّلتش عندي (مفيش vendor/MySQL).
