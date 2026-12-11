# ملاحظة تسليم: متابعة جلسة ترقية Laravel 12 (بسمة)

متابعة لتسليم `wm-laravel12-session-delivery.zip` بعد نتيجة التطبيق الفعلي. مفيش أي تغيير في كود المشروع.

| الملف | النوع | الغرض |
|---|---|---|
| `apply-laravel-12.ps1` | سكربت (نسخة جديدة بتحل مكان القديم) | بيعمل المجلدات الفاضية في النسخة المنفصلة: `storage/logs` و`storage/framework/views` و`storage/framework/cache/data` و`storage/framework/sessions` و`bootstrap/cache` |
| `apply-laravel-12-result.ps1` | سكربت تعديل | بيحدّث `docs/upgrade/laravel-12.md` و`docs/handoff/wiring-and-upgrade.md` بنتيجة التطبيق الفعلي، وبيصحّح وصف النسخة المنفصلة. بيطابق كل تعديل مرة واحدة وإلا بيوقف من غير ما يكتب في أي ملف |
| `apply-laravel-12-result-status.ps1` | سكربت تعديل | سطري في `docs/status.md` (بيقبل نص تسليمي اللي فات أو الأصلي) |

الملفات اللي بتتعدّل: `docs/upgrade/laravel-12.md` و`docs/handoff/wiring-and-upgrade.md` و`docs/status.md`. مفيش ملف جديد في المشروع.

اتجرّبوا على نسخ من ملفات التسليم اللي فات ومن الـsnapshot (تطبيق، إعادة، سطر مغيّر، CRLF). النسخة الجديدة من `apply-laravel-12.ps1` اتجرّبت على نسخة من الـsnapshot: المجلدات اتعملت فاضية واللوج القديم ما اتنسخش. ما اتشغّلش PHP ولا composer ولا phpunit عندي.

لو عندك نسخة منفصلة اتعملت بالسكربت القديم: اعمل المجلدات دي بإيدك قبل `phpunit`:
    New-Item -ItemType Directory -Force storage\logs, storage\framework\views, storage\framework\cache\data, storage\framework\sessions, bootstrap\cache
