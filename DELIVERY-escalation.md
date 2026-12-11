# تسليم: التصعيد التلقائي للمهام المتأخرة

- Job كل ساعة (`EscalateOverdueTasks` في routes/console.php). مستوى 1 بعد يوم: إشعار للمسؤولين والمنشئ. مستوى 2 بعد 3 أيام: رفع الأولوية درجة (حد أقصى Critical) وإشعار admin/PM الفريق. كل مستوى مرة واحدة، ويرجع 0 لما تبطل متأخرة. Draft والمقفولة مستثناة.
- القيم افتراضاتي ثوابت في `TaskEscalationService`.
- migration بعمودين: `escalation_level` و`escalated_at`.

## التطبيق (من جذر المشروع)
1. فك الزيب فوق المشروع (ملفات جديدة بس، مفيش overwrite لملف موجود غير `tests/Concerns/LoadsTaskAreaRoutes.php` و`tests/Unit/TaskAreaLanguageTest.php` و`routes/tasks.php` والـlang بتاعتي لو اتسلّمت قبل كده).
2. `powershell -ExecutionPolicy Bypass -File .\apply-escalation.ps1`: بيعدّل الملفات الموجودة، وكل تعديل لازم يطابق مرة واحدة وإلا يوقف ومبيكتبش حاجة.
3. `powershell -ExecutionPolicy Bypass -File .\apply-escalation-status.ps1`: بيحدّث سطر آية في `docs/status.md` (وبند الـbacklog المرتبط).
4. `php artisan migrate` لو الزيب فيه migration، وبعدها الاختبارات.

الاختبارات ما اتشغّلتش عندي (مفيش vendor/MySQL).
