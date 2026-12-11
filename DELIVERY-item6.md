# تسليم: بند 6: نقل المهمة المتوقفة لسبرنت تاني أو للـBacklog

- صفحة `/stalled-tasks` (المهام Blocked جوه سبرنت) ونقل بـ`POST /stalled-tasks/{task}/move`. الحالة بتفضل Blocked.
- نفس قواعد `TeamMismatchException` والسبرنت المقفول، ونفس تسجيل `moved_to_sprint` / `moved_to_backlog` (المسار الوحيد: `TaskService::update`).
- الصلاحية: admin أو PM. 11 اختبار.
- `routes/tasks.php` لازم تسجّلوه في `bootstrap/app.php` (شوف docs/handoff/tasks.md).

## التطبيق (من جذر المشروع)
1. فك الزيب فوق المشروع (ملفات جديدة بس، مفيش overwrite لملف موجود غير `tests/Concerns/LoadsTaskAreaRoutes.php` و`tests/Unit/TaskAreaLanguageTest.php` و`routes/tasks.php` والـlang بتاعتي لو اتسلّمت قبل كده).
2. `powershell -ExecutionPolicy Bypass -File .\apply-item6.ps1`: بيعدّل الملفات الموجودة، وكل تعديل لازم يطابق مرة واحدة وإلا يوقف ومبيكتبش حاجة.
3. `powershell -ExecutionPolicy Bypass -File .\apply-item6-status.ps1`: بيحدّث سطر آية في `docs/status.md` (وبند الـbacklog المرتبط).
4. `php artisan migrate` لو الزيب فيه migration، وبعدها الاختبارات.

الاختبارات ما اتشغّلتش عندي (مفيش vendor/MySQL).
