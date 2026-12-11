# تسليم: مزامنة التوثيق مع wm-snapshot (سلمى)

- **اتعدّل (بسكربت):** `docs/README.en.md` و`README.ar.md` و`operations-guide.md` و`operations-guide.ar.md` و`glossary.md` و`handoff/docs.md`. **جديد:** الملف ده بس.
- **اللي اتصلّح:** جمل التصدير الأربع (مربوط: pdf وxlsx للتذاكر والإنجاز، والـCSV زي ما هو)، واسم لوج `domain-YYYY-MM-DD.log`، وحالات `draft` و`archived`، وقسم "الصفحات" (`/ticket-workload` و`/task-workload` و`/stalled-tasks` و`/components`)، وتصعيد المهام كل ساعة، وحد مرفقات المهمة، وقاعدة `{!! !!}` بصياغتها الصحيحة.
- **متأكد من الملفات:** سكربتات npm (`dev` و`build`) وامتدادات PHP من `package.json` و`composer.lock` و`.env.example`. ملاحظة: `.env.example` و`composer.lock` مش في `wm-snapshot.zip`، كانوا في الزيب اللي قبله (`composer.json` و`package.json` ما اتغيّروش).
- **لسه محتاج تأكيد:** هجاء `WorkMangment`، وملف `wiring-and-upgrade.md` (بسمة)، وإعداد PHPStan.
- **التشغيل بالترتيب:** `powershell -ExecutionPolicy Bypass -File apply-docs-sync.ps1 -DryRun` ثم من غيرها، وبعدها `apply-docs-sync-status.ps1` (نفس الشكل). كل سكربت بيطابق كل تعديل مرة واحدة وإلا ما بيكتبش حاجة.
- **ما اتشغّلش أي أمر عندي** (ولا `composer install` ولا `phpunit`)؛ رقم 1251/7190 منكم. ما لمستش أي ملف خارج `docs/`.
