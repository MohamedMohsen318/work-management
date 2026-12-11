# تسليم: حد مرفقات المهمة: 10 ملفات و50MB

- 10 ملفات و50MB **مجموع لكل مهمة** (الموجود + الجديد)، والـ50MB للملف زي ما هو. الفحص قبل أي كتابة على الديسك، في الإنشاء والإضافة.
- التعديل في `AttachmentService::storeMany` سطور مخصوصة للـTask فقط، التذاكر مش متأثرة (حساب أمل لسه عليه حدود التذاكر).

## التطبيق (من جذر المشروع)
1. فك الزيب فوق المشروع (ملفات جديدة بس، مفيش overwrite لملف موجود غير `tests/Concerns/LoadsTaskAreaRoutes.php` و`tests/Unit/TaskAreaLanguageTest.php` و`routes/tasks.php` والـlang بتاعتي لو اتسلّمت قبل كده).
2. `powershell -ExecutionPolicy Bypass -File .\apply-attachments.ps1`: بيعدّل الملفات الموجودة، وكل تعديل لازم يطابق مرة واحدة وإلا يوقف ومبيكتبش حاجة.
3. `powershell -ExecutionPolicy Bypass -File .\apply-attachments-status.ps1`: بيحدّث سطر آية في `docs/status.md` (وبند الـbacklog المرتبط).
4. `php artisan migrate` لو الزيب فيه migration، وبعدها الاختبارات.

الاختبارات ما اتشغّلتش عندي (مفيش vendor/MySQL).
