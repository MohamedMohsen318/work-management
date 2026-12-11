# تسليم: مصفوفة الصلاحيات المستهدفة (نور)

- **متغيّر:** `tests/Support/PermissionActions.php` (kind + legacy + T-ids)، `tests/Support/QaWorld.php` (9 أدوار)، `tests/Feature/Qa/PermissionMatrixTest.php` (مصفوفة + تصدير التقارير من جدول الـroutes، وتعديل اختبارين كانوا بيثبّتوا السلوك القديم).
- **جديد:** `docs/qa/permission-work-items.md`. **اتعدّل:** `permission-target.md`, `security-review.md`, `docs/handoff/qa.md`.
- **التشغيل:** `php vendor\bin\phpunit` (أو `--group matrix`). المتوقع على الكود الحالي: صفر fail، وكتير incomplete بسبب T-01 إلى T-06. أي fail = ابعتوه بالملف والسطر. ما اتشغّلش عندي.
- **الـstatus:** `powershell -ExecutionPolicy Bypass -File apply-permission-matrix-status.ps1` (بيقف لو الصف مش متطابق مرة واحدة بالظبط). لازم يتشغّل بعد `apply-permission-target-status.ps1`.
- ما لمستش أي ملف خارج `tests/**` و`docs/qa/**` و`docs/handoff/qa.md`.
