# Handoff – كريمة (Components)

آخر تحديث: 16 ديسمبر 2026 (الأساس: commit `6f49706`).

## 1) الحالة في سطرين
- معرض المكوّنات (`/components`، أدمن بس) بقى بيغطي **الـ21 component**: الـ16 اللي في `resources/views/components/` + الـ5 اللي في الـsubfolders (`tasks/backlog-card`، `tasks/health-card`، `tickets/countdown`، `tickets/health-card`، `tickets/open-card`). كل component ليه 3 بلوكات: كود الاستخدام، الحالة الفاضية، وحالات فيها بيانات (104 demo كلها بتتولّد من نفس الكود اللي ظاهر جنبها).
- جنب المعرض في `tests/Feature/Components/` اختبار سلوك لكل component موجود (113 اختبار في 21 ملف + `ComponentTestCase`).

سطر `docs/status.md`: بيتحدّث بـ`apply-karima-status.ps1`.

## 2) إزاي المعرض متقسّم
- `SectionRegistry`: القايمة الوحيدة، خريطة صريحة `key => كلاس القسم`، وترتيبها هو ترتيب الصفحة. الـkey هو اسم التاج من غير `x-` (يعني `tasks.health-card` للي في subfolder).
- `Sections/*Section.php`: كلاس لكل component، كلهم `SectionDefinition` (`key()` و`usage()` و`empty()` و`data(GalleryContext)`) وبيورّثوا `AbstractSection` اللي فيه `demo()` و`tokens()` مرة واحدة.
- `CounterCardSection` و`HealthCardSection`: أب مشترك للكروت الأربعة اللي بتتبنى بنفس الشكل.
- `Demo` و`Section` و`GalleryContext`: كائنات قيمة `final readonly`. مفيش حاجة منهم بتتمرّر كـarray.
- `Gallery`: الرندر بس. بياخد `Demo` ويرجّع `Demo` جديد فيه `html`، والأصلي بيفضل زي ما هو. `DemoSession` بيبدّل الـflash والـerrors مؤقتًا ويرجّعهم.
- `Samples`: مستخدمين وسجلات وبيانات الكروت الخمسة في الذاكرة (من غير حفظ ولا DB).

## 3) إزاي تضيف component جديد للمعرض
1. اعمل كلاس في `app/Support/ComponentsGallery/Sections/` بيمدّ `AbstractSection` (أو أحد الأبوين المشتركين).
2. سجّله في `SectionRegistry::SECTIONS` بالـkey (اسم التاج من غير `x-`).
3. ضيف في `lang/{ar,en}/components_gallery.php`: `sections.<key>` (title وsummary وprops) و`demos.<key>.*` لكل demo.
اختبار التغطية بيفشل لو في ملف component من غير section، أو section من غير تسجيل، أو كلاس في `Sections/` مش مسجّل.

## 4) الكروت اللي ليها class (تحذير)
`tasks/backlog-card` و`tasks/health-card` و`tickets/health-card` و`tickets/open-card` بيندهوا service بـ`auth()->user()`، فلو اتعمل لهم render كتاج جوه المعرض هيشغّلوا queries. عشان كده كود الاستخدام بيعرض التاج، والـdemos بتعمل `@include` للـview الأساسي بأرقام من `Samples` (نفس شكل اللي بترجّعه `backlogCard()` و`openCard()` و`health()`). `tickets/countdown` anonymous وبيترندر من تذكرة عينة (`forceFill` من غير حفظ).
على صفحة المعرض نص الـcountdown هو قراءة وقت تحميل الصفحة، لأن سكريبت التحديث (اللي بيتحط في stack الـscripts) مش بيوصل لصفحة المعرض: قستها ولقيت السكريبت مش موجود في الـHTML. اللون والحالة صح.

## 5) الملفات وهل المشروع ممكن يكون عنده حاجة شبهها؟
| الملف | وظيفته | شبيه موجود؟ |
|---|---|---|
| `app/Support/ComponentsGallery/SectionRegistry.php` | قايمة الأقسام وترتيبها وبناء `Section` | لا. حلّ محل `Catalog` اللي اتشال |
| `app/Support/ComponentsGallery/SectionDefinition.php` | واجهة القسم الواحد | لا |
| `app/Support/ComponentsGallery/AbstractSection.php` | `demo()` و`tokens()` للكل | لا |
| `app/Support/ComponentsGallery/CounterCardSection.php`، `HealthCardSection.php` | أب مشترك لكروت العدّاد والصحة | لا |
| `app/Support/ComponentsGallery/Sections/*.php` (21) | قسم لكل component | لا |
| `app/Support/ComponentsGallery/{Demo,Section,GalleryContext}.php` | كائنات القيمة | لا |
| `app/Support/ComponentsGallery/DemoSession.php` | تبديل الـflash والـerrors وقت الرندر | لا |
| `tests/Feature/Components/*` (22 ملف) | اختبار سلوك لكل component + `ComponentTestCase` | فيه تداخل جزئي، انظر الفقرة 7 |

الملفات الموجودة اللي اتغيّرت: `Gallery.php` و`Samples.php` و`ComponentsGalleryController.php` و`resources/views/components-gallery/{index,demo}.blade.php` و`lang/{ar,en}/components_gallery.php` واختباري المعرض، وهذا الملف. اتشال: `Catalog.php`.

## 6) اللي اتأكدت منه واللي لأ
اتشغّل عندي (PHP 8.3، **على SQLite مش MySQL**، لأن `mohsen_test` على MySQL مش متاح في بيئتي): الـsuite كامل = 1950 اختبار، 13435 assertion، فشل واحد، 11 skipped. الفشل الوحيد `SprintFormExamplesTest` (data set رقم 58، overlap) وبيفشل كمان على الكود الأصلي من غير أي تعديل مني، وسببه فرق SQLite، مش المعرض.
**ما اتأكدتش منه:** تشغيل على MySQL، `npm run build`، الشكل في المتصفح (RTL محتاج عين عندكم: زر الاتجاه فوق الصفحة)، ومراجعة لغوية للعربي.

## 7) تداخل مع اختبارات موجودة (الاتنين مبقيينهم)
- `TasksBacklogCardTest` و`TasksHealthCardTest` ↔ `tests/Feature/TaskWidgetsTest.php` (الكارتين).
- `TicketsOpenCardTest` و`TicketsHealthCardTest` ↔ `tests/Feature/TicketInsightWidgetsTest.php`.
- `TicketsCountdownTest` ↔ `tests/Feature/TicketCountdownTest.php`.

## 8) مؤجّل (محتاج تعديل ملفات blade الخاصة بالمكوّنات)
اختبارات سلوك اتكتبت لتعديلات على الـcomponents نفسها (badge بقيمة مجهولة، delta رقمي في stat-card، label الـprogress، id الـfield، `@js` في الـmodal، avatar وempty-state.row وhealth-card المشتركة...). دي ما دخلتش الـzip لأن الجولة دي ممنوع فيها لمس ملفات blade للمكوّنات: 35 دالة في 17 ملف + 3 ملفات كاملة (`AvatarTest` و`EmptyStateRowTest` و`HealthCardTest`) في `karima-components-pending-tests.zip`، ما تتحطش في المشروع قبل التعديلات المقابلة.
ملاحظة: `rich-styles.blade.php` اتغيّر بين `2d63f72` و`6f49706`، فأي تعديل عليه لازم يتأسس على النسخة الجديدة.
