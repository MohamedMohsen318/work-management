# تسليم: Git والحالة الحالية والنشر (سلمى)

> تاريخي (11 ديسمبر). الأرقام والنقط المفتوحة اللي تحت اتحدّثت في `docs/handoff/docs.md` قسم "تحديث 12 ديسمبر 2026": D-2 اتبنى، و`Ticket::visibleTo` لسه مش موجود، والأرقام بقت 1349 اختبار وصفر failures و41 incomplete وصفر risky.

- **ملفات جديدة (في الـzip):** `docs/git-workflow.md` و`.ar.md`، و`docs/publishing-checklist.md` و`.ar.md`، وهذا الملف.
- **تعديلات (سكربت):** `apply-salma.ps1` لـ`README.en.md` و`README.ar.md` و`operations-guide.md` و`operations-guide.ar.md` و`handoff/docs.md`. و`apply-salma-status.ps1` لـ`docs/status.md` (السطور الثمانية + سطر الأساس).
- **التشغيل:** `powershell -ExecutionPolicy Bypass -File apply-salma.ps1 -DryRun` ثم من غير `-DryRun`، وبعدها `apply-salma-status.ps1` بنفس الشكل. السكربتين idempotent: لو اتشغّلوا تاني بيقولوا "already applied" وما بيكتبوش حاجة، ولو أي تعديل ما طابقش مرة واحدة بيقفوا من غير ما يكتبوا أي ملف.
- **محتاج تأكيد من صاحب المشروع:** `Ticket::visibleTo` مش موجود في الكود (التذاكر من غير نطاق فريق)، و`/register` لسه متسجل في `routes/web.php` (D-2 متقرر ومش مبني في اللي شفته)، والاختبار الـrisky لسه نفس اختبار كريمة؟، وأول أدمن على سيرفر، وعنوان المستودع واسم الـremote (افترضت `origin`).
- **ما اتشغّلش أي أمر عندي** (ولا `composer` ولا `phpunit` ولا Git). الأرقام (1325/7782/42/1) من الفريق. ما لمستش أي ملف خارج `docs/`.
