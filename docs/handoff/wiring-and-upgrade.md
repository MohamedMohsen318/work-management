# Handoff: التوصيلات والترقية (بسمة)

آخر تحديث: 11 ديسمبر 2026 · الأساس: `wm-snapshot.zip` (1251 اختبار، 7190 assertion أخضر حسب آخر تشغيل عندكم)

## خلص إيه

### 1) جلسة الترقية لـLaravel 12.74 (اتطبّقت واتأكدت عند صاحب المشروع)
- `apply-laravel-12.ps1`: بيعمل نسخة منفصلة من المشروع ونسخة احتياطية متحقق منها، ويعدّل سطر `laravel/framework` في `composer.json` **في النسخة بس**. مبيشغّلش composer ولا phpunit.
- `docs/upgrade/laravel-12.md`: الخطة والأوامر بالظبط ومعيار النجاح والرجوع.
- `apply-laravel-12-status.ps1`: سطري في `docs/status.md`.
- السكربتين اتجرّبوا على نسخة من الـsnapshot. `composer` و`php` و`phpunit` **ماتشغّلوش** عندي (مفيش PHP ولا composer، وpackagist مش متاح).
- الفحص قال: مش محتاجة تغيير في `bootstrap/app.php` ولا `bootstrap/providers.php` ولا `AppServiceProvider` ولا `config/*`.
- لقطة جديدة قبل الترقية: `tests/Feature/Qa/ConcurrencyTest.php` بيستخدم `Schema::getTables()` وده سلوكه اتغيّر في 12 (البند 5 في خطة الترقية). صاحب الملف: نور.
- نتيجة التطبيق (من تقرير صاحب المشروع): Laravel 11.57.2 ← 12.77.0 من غير تعارض، و1280 اختبار / 7347 assertion، صفر فشل وصفر error، من غير تعديل كود. تفاصيلها في `docs/upgrade/laravel-12.md`.
- ثغرة في السكربت اتصلحت: النسخة المنفصلة كانت بتطلع من غير `storage/framework/(views|cache/data|sessions)` و`storage/logs` فكل اختبار HTTP كان بيرجع 500. السكربت الجديد بيعمل المجلدات دي فاضية.

### 2) مراجعة التسجيل (قراءة ثابتة للـsnapshot، من غير تشغيل)
**النتيجة: مفيش تسجيل ناقص، وماتعملش ملف جديد ولا سكربت تسجيل.**

| البند | الحالة |
|---|---|
| `routes/tasks.php` | متسجل في `bootstrap/app.php` جوه `then:` تحت `web` |
| `routes/tickets.php` | **مش** متسجل في `bootstrap/app.php`، بيتحمّل بـ`require base_path('routes/tickets.php')` في آخر `routes/tasks.php`، يعني تحت `web` برضه. شغال |
| `routes/tickets/workload.php` | بيتحمّل من `glob` في `routes/tickets.php`. الراوت `/ticket-workload` باسم `tickets.workload` (`auth`)، والكنترولر `TicketWorkloadController` موجود، والاسم مستخدم في `tickets/index.blade.php` |
| `routes/components.php` | متسجل في `bootstrap/app.php`. الحماية `auth` + `role:admin` (الـalias `role` موجود) والكنترولر `ComponentsGalleryController` موجود |
| كومبوننتس التذاكر | `x-tickets.countdown`: anonymous (ملف `components/tickets/countdown.blade.php`). `x-tickets.health-card` و`x-tickets.open-card`: كلاسات في `App\View\Components\Tickets` + views، والـdiscovery بالتسمية فمحتاجش تسجيل. مستخدمين في `tickets/workload` و`tickets/index` و`tickets/show` |
| `ReportExportController` | موجود، وراوتاته في `routes/reports-export.php` (متسجل). الأسماء `reports.tickets.export.file` و`reports.achievement.export` مش بتتعارض مع `reports.tickets.export` في `web.php`. الـGates موجودة: `view-reports` و`viewAchievement` (`UserPolicy`، متسجلة في `AppServiceProvider`). مفاتيح اللغة `report_export.*` الثابتة موجودة في `en` و`ar` (المفاتيح الديناميكية في `TicketExporter` ما اتفحصتش) |
| migration `report_exports` | `2026_12_11_350000_create_report_exports_table.php`، ترتيبها بعد الباقي، وأعمدتها بتطابق `ReportExport::$fillable`، والموديل `UPDATED_AT = null` بيتوافق مع الجدول (`created_at` بس) |

ملاحظات (مش بتاعتي، للعلم):
- `routes/tickets.php` و`routes/tasks.php` فيهم تعليق في الأول بيوصف تسجيل في `bootstrap/app.php` مش هو الحاصل فعلًا.
- لو حد سجّل `routes/tickets.php` كمان في `bootstrap/app.php`، `tickets.workload` هتتعرّف مرتين (تعارض أسماء، وبيكسر `route:cache`).
- `docs/status.md` عند كريمة لسه بيقول إن `routes/components.php` محتاج تسجيل، وهو متسجل.
- `{!! !!}`: الوحيدة في الـviews في `components/rich-text.blade.php` (مصدر الـHTML المعقّم). `RichTextFlowTest` بيسمح بـ`rich-text` و`rich-editor` بس كـ"renderers" وبيمنع أي `{!! !!}` فيها `description`. تسليمي ما بيضيفش ولا بيلمس أي view.

## فاضل إيه
1. خلص: الترقية اتطبّقت على الأصل واتأكدت (انظر فوق). مفيش حاجة مستنياها منها.
2. قبل أو بعد الترقية (قرار صاحب المشروع، ملفات حد تاني):
   - `Schema::getTables(DB::connection()->getDatabaseName())` في `tests/Feature/Qa/ConcurrencyTest.php` (دالة `emptyEveryTable`). اتطبّق عند صاحب المشروع، 7 من 7 أخضر.
   - `(int)` في `resources/views/backlog.blade.php:44` و`resources/views/reports/tickets.blade.php:60`.
3. لو ظهر service أو provider أو config جديد محتاج تسجيل: ملف جديد + سكربت، والراوتس عند صاحب المشروع. حاليًا مفيش.

## أول أمر بعده
من جذر المشروع الأصلي (خط الأساس قبل إنشاء الجلسة):

    php vendor\bin\phpunit

(الأساس الجديد بعد الترقية: 1280 اختبار / 7347 assertion أخضر.)

## تحديث 12 ديسمبر 2026 (سلمى، توثيق بس، متأكد من الكود في commit d0591b9)
- D-2 مبني: `/register` ورا `RegisterController` اتشالوا والمسار بيرجّع 404. حساب العميل من `routes/client-accounts.php` (`/admin/clients/create`، أدمن بس)، وهو متسجل في `then:` في `bootstrap/app.php` مع `reports-export` و`tasks` و`components`.
- `routes/tickets.php` لسه بيتحمّل من جوه `routes/tasks.php`، فمراجعة التسجيل اللي فوق لسه صحيحة.
- مفيش بند مفتوح عند بسمة حالياً. أي ملف routes جديد (مثلاً من شغل T-01 إلى T-04 عند أمل) لازم يتبعتلها قبل ما حد يسجّله.
