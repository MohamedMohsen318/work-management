# تسليم: المسؤولون وقت إكمال المهمة

- سجل `task_completed` في `activity_logs` بقى فيه `properties.assignees = [{id, name}]` وقت الإكمال.
- تقرير الإنجاز (حساب منة) لازم يقرا من السجل ده بدل المسؤول الحالي. أنا ما لمستش التقارير.

## التطبيق (من جذر المشروع)
1. فك الزيب فوق المشروع (ملفات جديدة بس، مفيش overwrite لملف موجود غير `tests/Concerns/LoadsTaskAreaRoutes.php` و`tests/Unit/TaskAreaLanguageTest.php` و`routes/tasks.php` والـlang بتاعتي لو اتسلّمت قبل كده).
2. `powershell -ExecutionPolicy Bypass -File .\apply-completion.ps1`: بيعدّل الملفات الموجودة، وكل تعديل لازم يطابق مرة واحدة وإلا يوقف ومبيكتبش حاجة.
3. `powershell -ExecutionPolicy Bypass -File .\apply-completion-status.ps1`: بيحدّث سطر آية في `docs/status.md` (وبند الـbacklog المرتبط).
4. `php artisan migrate` لو الزيب فيه migration، وبعدها الاختبارات.

الاختبارات ما اتشغّلتش عندي (مفيش vendor/MySQL).
