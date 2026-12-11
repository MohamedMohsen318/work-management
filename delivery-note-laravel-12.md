# ملاحظة تسليم: جلسة ترقية Laravel 12.74 (بسمة)

الأساس: `wm-snapshot.zip` (1251 اختبار / 7190 assertion). ترقية بس، من غير أي تغيير تاني.

## اللي في الزيب
| الملف | النوع |
|---|---|
| `apply-laravel-12.ps1` | سكربت: نسخة منفصلة + نسخة احتياطية متحقق منها + تعديل `composer.json` في النسخة بس |
| `apply-laravel-12-status.ps1` | سكربت: سطري في `docs/status.md` (يطابق مرة واحدة أو يوقف) |
| `docs/upgrade/laravel-12.md` | **جديد**: الخطة والأوامر والتحقق والرجوع |
| `docs/handoff/wiring-and-upgrade.md` | **جديد** (مكانش في الـsnapshot): handoff + نتيجة مراجعة التسجيل |
| `delivery-note-laravel-12.md` | الملاحظة دي |

`apply-status.ps1` من التسليم اللي فات اتلغى بالتسليم ده (ما اتطبقش).

## الملفات المتغيرة
- `composer.json`: سطر واحد (`^11.31` ← `^12.74`)، **في النسخة المنفصلة**.
- `composer.lock`: بيتولّد من `composer update` في النسخة المنفصلة. دول الاتنين بس اللي بيرجعوا للأصل.
- `docs/status.md`: سطري بس، بـ`apply-laravel-12-status.ps1`.
- مش بتتغيّر: `bootstrap/app.php`، `config/*`، `app/Providers/*`، أي migration، أي view.

## الأمر اللي هيتشغّل بالظبط
    powershell -ExecutionPolicy Bypass -File .\apply-laravel-12.ps1 -CopyEnv
    cd ..\<المشروع>-laravel12
    composer update laravel/framework --with-dependencies --dry-run
    composer update laravel/framework --with-dependencies
(لو composer رفض: `--with-all-dependencies`.) بعده `php vendor\bin\phpunit` و`composer audit`. التفاصيل في `docs/upgrade/laravel-12.md`.

## النسخة الاحتياطية
السكربت بياخدها قبل أي تعديل، من الأصل: `composer.json` و`composer.lock` و`bootstrap/app.php` و`bootstrap/providers.php` و`config` و`app/Providers`، ومقارنة بالـhash. الأصل نفسه مبيتغيّرش.

## اللي اتشغّل عندي وماتشغّلش
- اتشغّل: السكربتين على نسخة من الـsnapshot (تطبيق، إعادة، سطر مغيّر/مكرر، CRLF، `-CopyEnv`، مسار جوه الأصل). الأصل طلع مطابق بالـhash بعد التطبيق.
- **ماتشغّلش:** `composer` و`php` و`phpunit` و`composer audit` (مش متوفرين عندي). الـdry-run عندكم هو الحكم.

## لازم تعرفه قبل التطبيق
1. `tests/Feature/Qa/ConcurrencyTest.php` بيستخدم `Schema::getTables()` وسلوكه بيتغيّر في Laravel 12 (بيجيب جداول كل القواعد المرئية مش قاعدة الاتصال بس). ممكن يفشل بعد الترقية. الإصلاح عند نور، تفاصيله في الخطة (البند 5).
2. Carbon 3: مكانين في الـBlade بيطبعوا `diffInDays` من غير `(int)` (`backlog.blade.php:44`، `reports/tickets.blade.php:60`). مذكورين في الخطة، وملفاتهم مش بتاعتي.
3. سجّل `composer show nesbot/carbon` قبل الترقية.

## مراجعة التسجيل
مفيش تسجيل ناقص (التفاصيل في `docs/handoff/wiring-and-upgrade.md`)، فمفيش ملف تسجيل جديد ولا سكربت.
