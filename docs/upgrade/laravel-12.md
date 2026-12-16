# ترقية Laravel إلى 12.74: جلسة منفصلة

> سجل تاريخي للّقطة الأصلية، مش تعليمات للنسخة الحالية. راجع [حالة المشروع](../status.md) قبل الاعتماد على تفاصيله.

آخر تحديث: 11 ديسمبر 2026 · المسؤولة: بسمة (التوصيلات والترقية)
الأساس اللي اتفحص: `wm-snapshot.zip` (آخر حالة). نتيجة الاختبارات المعتمدة عندكم: **1251 اختبار أخضر، 7190 assertion**.

التسليم ده ترقية بس. مفيش فيه توصيل ولا migration ولا أي تغيير تاني.

## 1) اللي هيتغيّر بالظبط

| الملف | إزاي | فين |
|---|---|---|
| `composer.json` | سكربت `apply-laravel-12.ps1`: سطر واحد `"laravel/framework": "^11.31"` ← `"^12.74"` | **في النسخة المنفصلة بس** |
| `composer.lock` | بيتولّد من `composer update` | في النسخة المنفصلة (مش موجود في الزيب اللي وصلني) |

اللي بيرجع للمشروع الأصلي لو النتيجة تمام: **الملفين دول بس**. `vendor` بيتبني من جديد وبيفضل برة التتبع.

**مش محتاجة تغيير** (فحصتها على الـsnapshot):
- `bootstrap/app.php` و`bootstrap/providers.php`: نفس الـAPI في Laravel 12.
- `app/Providers/AppServiceProvider.php`: `Gate` و`Event::listen` و`Model::prevent*` كلها زي ما هي.
- `config/*`: قارنت مفاتيح الـ10 ملفات بنسخة `laravel/laravel` فرع 12.x ومفيش مفتاح ناقص (المقارنة على أسماء المفاتيح بس مش القيم).
- الـmigrations الموجودة: ممنوع ألمسها ومفيش حاجة في الترقية بتحتاجها.
- أي view: مفيش `{!! !!}` بتتضاف ولا بتتغير.

## 2) النسخة المنفصلة والاحتياطية

السكربت `apply-laravel-12.ps1` بيعمل بالترتيب، وبيوقف عند أول مشكلة:

1. بيتأكد (قراءة بس) إن السطر القديم بيطابق مرة واحدة في `composer.json` الأصلي. لو لأ: **مفيش ولا مجلد بيتعمل**.
2. بيعمل **نسخة منفصلة** جنب المشروع (`<المشروع>-laravel12`)، من غير `vendor` و`node_modules` و`.git` ومحتوى `storage/logs` و`storage/framework/(views|cache|sessions)` و`.env`، ويقارن كل ملف بالـhash، وبعدها **يعمل المجلدات الفاضية** (`storage/logs` و`storage/framework/views` و`storage/framework/cache/data` و`storage/framework/sessions` و`bootstrap/cache`) عشان Blade والـsessions والـcache يلاقوا مكان يكتبوا فيه. (من غيرها كل اختبار HTTP بيرجع 500. لو عندك نسخة اتعملت بالسكربت القديم: اعمل المجلدات دي بإيدك قبل `phpunit`.)
3. بيعمل **نسخة احتياطية من الأصل** (`<المشروع>-laravel12-backup-<تاريخ-وقت>`) قبل أي تعديل: `composer.json` و`composer.lock` و`bootstrap/app.php` و`bootstrap/providers.php` ومجلد `config` ومجلد `app/Providers`، ويقارنها بالـhash.
4. بيعدّل `composer.json` **في النسخة المنفصلة بس**.
5. بيطبع الأوامر. **مش بيشغّل composer ولا phpunit.**

ملاحظات:
- مجلد موجود بنفس الاسم = السكربت بيرفض وميكتبش فوقه.
- `.env` ما بيتنسخش افتراضيًا. الاختبارات بتاخد `DB_DATABASE=mohsen_test` من `phpunit.xml`، لكن بيانات اتصال MySQL (المستخدم والباسورد) من `.env` أو من متغيرات البيئة. لو بتيجي من `.env` شغّل السكربت بـ `-CopyEnv`.
- في النسخة المنفصلة شغّل `phpunit` والـcomposer بس. أي أمر `artisan` بيكتب في الداتابيز (`migrate`, `db:seed`, `cache:clear`) هيستخدم `.env` المنسوخ، يعني القاعدة الحقيقية `WorkMangment`. عشان كده الخطة تحت مفيهاش `optimize:clear` ولا `cache:clear`.
- لو `composer.lock` مش موجود في الأصل، السكربت بيحذّر. من غير lock، `composer update laravel/framework` بيبقى تحديث كامل لكل الحزم وهيتغيّر أكتر من Laravel.

## 3) الأوامر

### اللي اتشغّل عندي (على نسخة من الـsnapshot + vendor و.git و.env و`composer.lock` وهميين، بـ PowerShell 7.4.6 على Linux)
| الاختبار | النتيجة |
|---|---|
| تطبيق بالمسارات الافتراضية | نسخة منفصلة (464 ملف) + 15 ملف احتياطي مطابقين، السطر اتغيّر في النسخة بس، **الأصل مطابق بالـhash 100%**، وvendor و.git و.env وlogs مش في النسخة |
| تشغيل تاني | رفض (المجلد موجود)، من غير كتابة |
| السطر مغيّر / مكرر مرتين | وقف (exit 1) **ومفيش ولا مجلد اتعمل** |
| `-CopyEnv` + مسارات مخصصة + `composer.json` بـ CRLF | اشتغل، الـ.env اتنسخ، والـCRLF محفوظ (81/81) |
| مسار جوه المشروع الأصلي | رفض |
| الأصل متطبق قبل كده | "مفيش حاجة أعملها"، ومفيش مجلدات |

### اللي **ماتشغّلش** عندي
`composer` و`php` و`php vendor\bin\phpunit` و`composer audit` و`php artisan`: مفيش PHP ولا composer عندي، وpackagist مش متاح من بيئتي. يعني **ما جرّبتش** الـresolution ولا الاختبارات. الـdry-run عندك هو الحكم.
والسكربتين ما اتجرّبوش على Windows PowerShell 5.1 (محفوظين UTF-8 مع BOM عشان العربي).

### اللي تشغّله انت (PowerShell)
```powershell
# 1) خط الأساس في المشروع الأصلي
cd <المشروع الأصلي>
php vendor\bin\phpunit                         # المتوقع: 1251 اختبار / 7190 assertion أخضر
composer audit                                 # المتوقع: 27 تحذير كلهم laravel/framework
composer show nesbot/carbon                    # سجّل النسخة (مهم: البند 5)
composer show > $env:TEMP\pkgs-before.txt
php artisan route:list --json > $env:TEMP\routes-before.json
composer lint ; composer analyse               # سجّل النتيجة كخط أساس

# 2) إنشاء الجلسة (الأصل مبيتغيّرش)
powershell -ExecutionPolicy Bypass -File .\apply-laravel-12.ps1 -CopyEnv

# 3) الترقية في النسخة المنفصلة
cd ..\<المشروع>-laravel12
composer update laravel/framework --with-dependencies --dry-run
composer update laravel/framework --with-dependencies      # لو رفض: --with-all-dependencies

# 4) التحقق (جوه النسخة المنفصلة)
php artisan config:clear ; php artisan route:clear ; php artisan view:clear
php vendor\bin\phpunit
composer audit
composer lint ; composer analyse
php artisan route:list --json > $env:TEMP\routes-after.json
composer show > $env:TEMP\pkgs-after.txt
```

## 4) معيار النجاح
- `phpunit`: **1251 اختبار و7190 assertion**، كلهم أخضر (والـ`RichTextFlowTest` ضمنهم).
- `composer audit`: صفر تحذيرات على `laravel/framework`.
- `route:list` قبل وبعد متطابقين (الأسماء والمسارات).
- مقارنة `pkgs-before` و`pkgs-after`: راجع أي حزمة اتغيرت غير Laravel وتوابعه. `openspout/openspout` فرع 4.x الأحدث بيطلب PHP 8.3 أو أعلى، فاللي بيتثبّت بيعتمد على نسخة PHP عندك.
- `composer lint` و`composer analyse` بنفس نتيجة خط الأساس.
- تجربة يدوية على النسخة المنفصلة (بقاعدة اختبار مش الحقيقية): تذكرة بمرفق، صفحة العميل، تفعيل سبرنت، تصدير تقرير.

## 5) اللي فحصته في الكود مقابل دليل الترقية الرسمي 12.x

| البند | حالة المشروع |
|---|---|
| `laravel/framework` و`phpunit ^11.0` | `phpunit ^11.0` متوافق. `larastan ^3.0` و`mpdf ^8.3` متوافقين حسب ملفات composer بتاعتهم على GitHub. `symfony/html-sanitizer ^7.4` من عيلة Symfony 7 اللي الإطار بيطلبها (`^7.2`) بس ما قريتش ملف composer بتاعه. الإطار (v12.74.0) محتاج PHP ‏^8.2 وCarbon ‏^3.8.4 |
| `HasUuids` بقى UUIDv7 | مش مستخدم (`Str::uuid()` في `AttachmentService` و`LogRequestContext` مش متأثر) |
| القرص `local` | معرّف صراحة في `config/filesystems.php`، والمرفقات على قرص منفصل (`AttachmentService::DISK`) |
| `image` بتستبعد SVG | مش مستخدمة |
| `mergeIfMissing` و`Concurrency::run` | مش مستخدمة |
| الـcontainer والقيم الافتراضية | مفيش constructor بيتحلّ من الـcontainer بقيمة افتراضية لكلاس |
| أسماء routes | الأسماء الجديدة (`tickets.workload` و`components.index` و`reports.tickets.export.file` و`reports.achievement.export`) فريدة. الحكم النهائي مقارنة `route:list` |
| **`Schema::getTables()`** | **لقطة جديدة، شوف تحت** |
| **Carbon 3** | **شوف تحت** |

### `Schema::getTables()` في `ConcurrencyTest` (الأهم)
`tests/Feature/Qa/ConcurrencyTest.php` (دالة `emptyEveryTable`) بتعمل:
`foreach (Schema::getTables() as $table) { ... DB::table($table['name'])->truncate(); }` على كل جدول غير `migrations`.
- في Laravel 11.x: `getTables()` على MySQL بتجيب جداول **قاعدة الاتصال بس**.
- في v12.74.0: من غير باراميتر بتجيب جداول **كل قواعد البيانات اللي المستخدم يشوفها** ما عدا قواعد النظام (قريتها من `MySqlGrammar::compileSchemaWhereClause` في الإطار على GitHub).
- الأثر المتوقع: لو في قاعدة تانية على السيرفر (زي `WorkMangment`) فيها جدول مش موجود في `mohsen_test`، الاختبار هيفشل بـ"table doesn't exist" في الـtearDown. ولو كل الجداول بنفس الأسماء، هيعدّي بس هيعمل truncate لنفس الجدول أكتر من مرة. الاسم من غير مسار القاعدة، فمن فهمي للكود هو بيتحلّ على قاعدة الاتصال (`mohsen_test`) مش على القاعدة التانية، يعني مفيش truncate لجداول `WorkMangment`. بس مش لازم الاعتماد على ده.
- الإصلاح المتوافق مع 11 و12 (تغيير منفصل في ملف **مش بتاعي**، صاحبه نور/الاختبارات والأمان): `Schema::getTables(DB::connection()->getDatabaseName())`. في 11 الباراميتر الزيادة بيتتجاهل.
- ده مش بيتعمل في التسليم ده. لو ما اتعدّلش قبل الترقية ورجع فشل في `ConcurrencyTest` بعدها، ده السبب.

### Carbon 3
Laravel 12 بيطلب Carbon 3. Laravel 11 بيقبل 2 و3، ومفيش `composer.lock` عندي أعرف منه أنهي نسخة عندكم، فسجّل `composer show nesbot/carbon` قبل. في Carbon 3 `diffIn*` بترجع رقم عشري وبإشارة (من الأقدم للأحدث موجب). معظم الكود بيعمل `(int)`. المكانين اللي بيطبعوا النتيجة مباشرة (اتحرك رقم السطر عن آخر مرة):
- `resources/views/backlog.blade.php:44`: `{{ $task->created_at->diffInDays(now()) }}`
- `resources/views/reports/tickets.blade.php:60`: `{{ $t->created_at->diffInDays(now()) }}`

لو عندكم Carbon 2 دلوقتي، الترقية هتخليهم يطبعوا أرقام زي `3.4567d`. لو Carbon 3 بالفعل، فهما بيطبعوا كده من قبل الترقية. الإصلاح (`(int)`) تغيير منفصل في ملفات مش بتاعتي.
كمان مراجعة سريعة: `ReportService:226` (`diffInMinutes` بإشارة) محمي بشرط `greaterThan` قبله فالنتيجة موجبة، و`TaskEscalationService:104` و`ReportService:203` بيمرّروا `false` صراحة، فمفيهمش مشكلة.

## نتيجة التطبيق الفعلي (11 ديسمبر 2026)

(الأرقام من تقرير صاحب المشروع. أنا ما شغّلتش composer ولا phpunit.)
- النسخة المنفصلة والنسخة الاحتياطية اتعملوا زي الوصف، والأصل ما اتلمسش لحد ما الترقية اتأكدت.
- الـdry-run: Laravel من 11.57.2 إلى 12.77.0 مع تحديثات Symfony وGuzzle بس، ومفيش تعارض. `composer.lock` كان موجود فالتحديث كان Laravel بس مش كل الحزم.
- `ConcurrencyTest`: التوقع اتأكد (الاختبار بيوقّع MySQL فعلًا). الإصلاح `Schema::getTables(DB::connection()->getDatabaseName())` اتطبّق وبقى 7 من 7 أخضر.
- ثغرة في السكربت: النسخة المنفصلة كانت بتطلع من غير `storage/framework/(views|cache|sessions)` و`storage/logs`، فكل اختبار HTTP كان بيرجع 500. اتصلحت (السكربت بيعمل المجلدات الفاضية).
- النتيجة على الأصل: **1280 اختبار، 7347 assertion، صفر فشل وصفر error**، من غير أي تعديل كود عشان يشتغل على 12.

## 6) الرجوع
الأصل ما اتغيّرش، فالإلغاء = **امسح مجلد النسخة المنفصلة**. لو رجّعت الملفين للأصل وعايز تتراجع: انسخ `composer.json` و`composer.lock` من مجلد النسخة الاحتياطية (أو `git restore composer.json composer.lock`) وبعدين `composer install`.

## 7) برة نطاق التسليم ده
- اسم الحزمة ووصف `composer.json`: اتصحّحوا (الاسم `mohsen/work-management` والوصف Laravel 12).
- إصلاح الـBlade (`diffInDays`) وإصلاح `ConcurrencyTest`: ملفات أصحابها.
