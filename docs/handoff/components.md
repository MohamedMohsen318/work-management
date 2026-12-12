# Handoff – كريمة (Components)

آخر تحديث: 11 ديسمبر 2026.

## 1) الحالة في سطرين
- معرض المكوّنات اتبنى: صفحة `/components` للأدمن بس، فيها الـ16 component، وكل واحد بتلات بلوكات: كود الاستخدام، الحالة الفاضية، وحالات فيها بيانات (88 demo كلها بتتولّد من نفس الكود اللي ظاهر جنبها).
- **ما اتشغّلش أي اختبار عندي** (مفيش Laravel ولا composer في بيئتي). الاختبارات الجديدة مكتوبة ومحتاجة `php vendor\bin\phpunit --filter=ComponentsGallery` عندكم. الأساس 527.

سطر `docs/status.md`: بيتحدّث بـ`apply-components-gallery-status.ps1`.

## 2) اللي لازم يتعمل عندكم (أنا مالمستش bootstrap/app.php)
في `bootstrap/app.php` غيّروا سطر الـweb في `withRouting` من:
`web: __DIR__.'/../routes/web.php',` إلى:
`web: [__DIR__.'/../routes/web.php', __DIR__.'/../routes/components.php'],`
(بيتطبّق عليه مجموعة `web` تلقائي، والملف نفسه بيضيف `auth` و`role:admin` بس). اسم الراوت `components.index` والمسار `/components`. مفيش رابط في القايمة الجانبية لأني ما لمستش الـlayouts.
لحد ما تسجّلوه، الاختبارات بتسجّل الملف بنفسها لو الراوت مش موجود.

## 3) الملفات الجديدة، وهل المشروع ممكن يكون عنده حاجة شبهها؟
| الملف | وظيفته | شبيه موجود؟ |
|---|---|---|
| `routes/components.php` | راوت واحد `GET /components` بحماية `auth` + `role:admin` | لا. ده الملف اللي طلبتوه منفصل |
| `app/Http/Controllers/ComponentsGalleryController.php` | invokable رفيع، بيبعت الأقسام للـview | لا |
| `app/Support/ComponentsGallery/Catalog.php` | تعريف كل قسم: كود الاستخدام والـdemos (نص Blade + متغيراته) | لا. مفيش كتالوج مكونات |
| `app/Support/ComponentsGallery/Samples.php` | مستخدمين وسجلات نشاط في الذاكرة (`forceFill`، من غير حفظ) | قريب من `UserFactory` لكن الـFactories محتاجة Faker وهو require-dev بس، فمنفعش نستخدمها |
| `app/Support/ComponentsGallery/Gallery.php` | بيرندر الـdemos بـ`Blade::render` وبيحقن الجلسة والأخطاء مؤقتًا وبيرجعهم زي ما كانوا | لا |
| `resources/views/components-gallery/{index,demo,code}.blade.php` | الصفحة وبلوك الـdemo وبلوك الكود | لا |
| `lang/ar/components_gallery.php` و`lang/en/components_gallery.php` | كل نصوص الميزة (230 مفتاح، متطابقين) | لا. ملف جديد بدل `ui.php` |
| `tests/Feature/ComponentsGallery/ComponentsGalleryPageTest.php` | الصلاحيات، اللغتين، الأقسام، التنقية، الـflash الحقيقي، الـquery string | لا |
| `tests/Feature/ComponentsGallery/ComponentsGalleryConventionsTest.php` | تغطية الـ16 ملف، تطابق lang، ممنوع `{!!`، ممنوع تعليقات، الكود بيترجم، صفر queries | لا |

الملفات الموجودة اللي اتغيّرت: `docs/status.md` فقط (سطري)، بسكربت.

## 4) قايمة المطابقة: اللي اتشال وليه
المسودة القديمة (مكتبة `kc` من `karima-components-draft.zip`) اتطابقت على المشروع الحقيقي واتشالت كلها، ومفيش حاجة منها في الزيب ده:
| الملف | السبب |
|---|---|
| `kc/ui/badge` | مكرر جزئي لـ`<x-badge>` (موجود ومستخدم في 17 view)، وما فيش حد بيستخدمه |
| `kc/ui/alert` | مكرر جزئي لـ`<x-flash>` اللي في الـlayouts |
| `kc/dashboard/stat-grid` | الصفحات بتستخدم grid مباشر مع `<x-stat-card>` |
| `kc/dashboard/panel` | `.card` مستخدم مباشر في كل مكان |
| `kc/dashboard/activity-list` | مكرر لـ`<x-activity-feed>` |
| `kc/auth/login-form` | مكرر لـ`auth/login.blade.php` الموجود (وفيه رابط التسجيل ونسيت كلمة السر). الراوتين `login` و`password.request` موجودين فعلا |
| `kc/auth/password-field` | مفيش مستهلك، ومحدش طلبه |
| `kc/todo/*` | مفيش ميزة todo في المشروع |
| `App\Support\Kc\Value` و`TodoDue` | بيخدموا المكونات اللي اتشالت بس |
| `lang/*/kc.php` واختبارات `Kc` | راحوا مع المكتبة |
المسودة القديمة كانت فيها تعليقات Blade فيها أسماء components، وده ضد القاعدة، وده سبب إضافي إني ما رجّعتهاش.

## 5) اللي اتأكدت منه واللي لأ
اتأكدت (بأدوات بسيطة عندي): `php -l` على كل ملفات PHP، تطابق مفاتيح en/ar (230 = 230)، وإن كل demo وكل token له نص في اللغتين، ولا يوجد `{!!` ولا `RichText::render(` ولا أي تعليق في ملفات الميزة، وإن الـCatalog بيتحمّل ويبني كل الأقسام (بمحاكاة بسيطة).
**ما اتأكدتش منه:** تشغيل الاختبارات الجديدة، ولا الـBlade الحقيقي، ولا Tailwind build، ولا الشكل في المتصفح (RTL محتاج عين عندكم: فيه زر تبديل اتجاه فوق الصفحة يعرض كل الـdemos RTL أو LTR). الاعتماد في الاختبارات على أسماء states في `UserFactory` (`admin`, `projectManager`, `stakeholder`) زي ما `tests/TestCase.php` بيوثّق.

## 6) ملاحظات للي بيراجع
- `progress` بيطبع الرقم الخام (150% و-10%) والشريط محصور. السلوك ده عند صاحب الـcomponent وعرضته زي ما هو مع ملاحظة، ما عدّلتوش.
- `badge` لقيمة فاضية بيطبع حبة رمادية فاضية، و`wont_fix` و`duplicate` ملهمش لون خاص. معروضين كما هم.
- لو اتضاف component جديد، اختبار التغطية هيفشل لحد ما يتضاف في `Catalog::KEYS`.
- الـdemos مفيهاش قراءة ولا كتابة DB (الاختبار بيتأكد إن عدد الـqueries صفر).
- الـ`dir` للـdemos بيتبدّل بـAlpine، فلو الـJS مش شغال الـdemos بتتبع اتجاه الصفحة.

## 12 ديسمبر 2026 (سلمى، توثيق بس)
- الأرقام الحالية (commit d0591b9): 1349 اختبار، صفر failures، 41 incomplete، **صفر risky** (أرقام الفريق). يعني الـrisky المعروف عند المعرض اتقفل (انظر المانع رقم 3 في `docs/qa/qa-signoff.md`). ما اتشغّلش أي اختبار عندي.
- `/components` متسجل في `bootstrap/app.php` (متأكد من الكود).
