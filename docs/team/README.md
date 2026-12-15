فريق Mohsen Work Management

ثمانية حسابات موظفين، ومعاهم الحساب الرئيسي (المشرف) = تسعة حسابات. كل واحد مسؤول عن منطقة، وممنوع حد يعدّل ملفات غيره.

المناطق

1. أمل - التذاكر - migrations تبدأ بـ 2026_12_11_10 - docs/handoff/tickets.md
2. آية - المهام - 2026_12_11_20 - docs/handoff/tasks.md
3. سهير - السبرنتات - 2026_12_11_30 - docs/handoff/sprints.md
4. منة - التقارير والتصدير - 2026_12_11_35 - docs/handoff/reports.md
5. كريمة - صفحة Components - 2026_12_11_50 - docs/handoff/components.md
6. نور - الاختبارات ومراجعة الأمان - 2026_12_11_60 - docs/handoff/qa.md
7. سلمى - الدوكيومنتيشن - بدون migrations - docs/handoff/docs.md
8. بسمة - التوصيلات والترقية - 2026_12_11_40 - docs/handoff/wiring-and-upgrade.md

والحساب الرئيسي (المشرف) - مراجعة وتنسيق وتوثيق الإقفال - بدون migrations - docs/handoff/main-account.md

القواعد

- ممنوع تلمس: routes/web.php، bootstrap/app.php، AppServiceProvider، ملفات lang المشتركة.
- ملف routes جديد: سلّمه للمشرف، وهو اللي يسجله في bootstrap/app.php بعد ما الملف يبقى موجود.
- تعديل على ملف موجود: سكربت PowerShell بيتأكد إن كل تعديل طابق مرة واحدة بالظبط، وإلا ميكتبش.
- ملفات جديدة: تتسلّم في zip.
- قبل أي وقوف: حدّث docs/handoff/<منطقتك>.md وحدّث سطرك في docs/status.md.
- قاعدة البيانات MySQL، والاختبارات بتتشاف بـ php vendor\bin\phpunit.
- **الإشعارات:** مفيش صاحب محدد لها. أي شغل عليها يترفع للمشرف قبل التنفيذ (انظر N-01 في docs/closure-2026-12-15.md).
