# Handoff – الحساب الرئيسي (Claude)

> سجل تاريخي للّقطة الأصلية، مش تعليمات للنسخة الحالية. راجع [حالة المشروع](../status.md) قبل الاعتماد على تفاصيله.

آخر تحديث: 11 ديسمبر 2026. الملف ده للي هيكمّل بعدي أو يراجع شغلي: إيه اتسلّم، إيه لسه، وإيه اللي لازم يتعرف قبل اللمس.

## 1) الحالة في سطرين
- بند 1 من الـbacklog (عميل/شركة + تبويبات فنية/عمليات) اتبنى وبانتظار تشغيل `php vendor\bin\phpunit` عندكم. الاختبارات الجديدة: 31 (19 Feature و12 Unit). لو الأساس 374 يبقى المتوقع 405. **ده توقع مش نتيجة.**
- ما بنيتش حاجة من باقي القايمة ولا من الناقص في `docs/archive/verification-report.md` (حالة قديمة). كل بند ليه صاحبه في `docs/backlog.md`.

سطر مقترح لـ`docs/status.md` (ما قدرتش أقراه، فاكتبوه بالشكل المعتمد هناك):
> الحساب الرئيسي: بند 1 (عميل/شركة + تبويبات فنية/عمليات) جاهز للمراجعة، بانتظار نتيجة phpunit. التفاصيل: docs/handoff/main-account.md

## 2) اللي اتسلّم قبل كده (ومتأكد من الفريق إنه أخضر)
| البند | أهم الملفات |
|---|---|
| البحث العام `/search` (تذاكر + مهام + مستخدمين للأدمن) | `SearchService`, `SearchController`, `lang/*/search.php` |
| تبويبات Needs attention (تذاكر / مهام / محجوب) في الصفحة الرئيسية | `OverviewService`, `overview/_attention-table`, `lang/*/overview.php` |
| محرر الوصف (TipTap) + التنقية | `App\Support\RichText`, `components/rich-text`, `components/rich-editor`, `resources/js/rich-editor.js` |
| صفحة ملخص التذكرة للعميل برابط توكن | `TicketShareService`, `PublicTicketController`, `TicketShareController`, `public/ticket`, `tickets/_share` |

## 3) بند 1 – اللي اتغيّر
- جديد: migration `add_customer_to_tickets_table`، `App\Enums\TicketType`، `App\Services\TicketListService`، `tickets/_customer-field`، `lang/*/ticket_list.php`، واختبارات `TicketCustomerAndTypeTest` و`TicketTypeTest` و`TicketListServiceTest`.
- تعديلات على ملفات موجودة (بسكربت `apply-b1.ps1`): `Ticket` (fillable، فلتر `customer` و`type`، البحث `q` بيشمل العميل)، `TicketFilterRequest`، `StoreTicketRequest`، `UpdateTicketRequest`، `TicketService`، `TicketController::index`، `lang/*/requests.php` (اسم الحقل)، و`tickets/index` و`create` و`show`.
- تغيير الاسم والشعار: `apply-rename.ps1` (Mohsen Work Management في `.env.example` والعنوان، وM.M.G. كشعار في `layouts/app` و`guest` و`public`). لازم تغيّروا `APP_NAME` في `.env` عندكم ثم `php artisan config:clear`.

## 4) قواعد اتعلمناها (اتبعوها)
- **Blade:** ممنوع كتابة اسم component أو directive جوه تعليق HTML أو CSS أو JS. Blade بيترجمها وبيكسر الصفحة (حصل في `rich-styles`). تعليقات `{{-- --}}` آمنة.
- **التواريخ:** لو العمود فيه وقت والقيمة تاريخ بس استخدم `whereDate`، وإلا بيضيع اللي على الحد.
- **الوصف:** الكتابة بتعدّي على `RichText::sanitize` (في الـRequest والـService)، والعرض بس عن طريق `<x-rich-text>`. ممنوع `{!! !!}` على وصف خارجه (فيه اختبار بيفشل).
- **الصلاحيات:** الـPolicies موجودة. أي إضافة بتتعمل كـmethod جديدة في الـPolicy الموجودة. ممنوع `Gate::before`.
- **الترجمة:** لو الميزة جديدة اعملوا ملف lang جديد بدل ما تعدّلوا `ui.php`. `LanguageFilesTest` بيفحص قايمة ملفات ثابتة، فلازم تتأكدوا من تطابق en وar بنفسكم.
- **الـmigration:** جديدة بس. ما نلمسش القديمة.
- **الأوامر:** `php vendor\bin\phpunit` (قاعدة الاختبار MySQL `mohsen_test`)، و`composer lint` و`composer analyse`.
- **أسلوب التسليم اللي اتبع:** كل بند فيه ملفات جديدة كاملة + سكربت PowerShell بيعدّل الملفات الموجودة بتعديلات محددة، بيتحقق من كل تعديل الأول ومبيكتبش حاجة إلا لو كلهم طابقوا.

## 5) حاجات ما قدرتش أشوفها
- `docs/team/README.md` و`docs/status.md`: الـzip اللي وصلني وقتها لقطة قديمة من 8 ديسمبر ومفيهاش `docs/`، فما قريتهمش ومحدّثتش `status.md` بنفسي.
- نسخة الفريق الحالية من الكود (MySQL، الاسم الجديد، تغييرات أمل وآية وسهير ومنة). تعديلاتي الأخيرة متحقق منها على نسختي بالمحاكاة، وبتتوقف بأمان لو أي سطر اتغيّر عندكم، وتقول أنهي ملف.
- باقي مكان لسه فيه اسم القديم: seeders (`@workmangment.test`)، و`composer.json` (اسم الحزمة)، و`README.md`. ما لمستهمش لأن تغيير اسم الحزمة بيبوّظ `composer.lock`.

## 6) حاجات اتبنت ومش في المشروع
- **نقل المهمة المتوقفة لسبرنت تاني أو للـBacklog** (بند 6 عند آية) و**صفحة My Work** كانوا متبنيين عندي على نسخة قديمة وما اتسلّموش ولا اتاختبروا في مشروعكم. لو آية عايزة تبدأ منهم، اطلبوهم وأعدّلهم على الكود الحالي بدل ما تبدأ من صفر.

## 7) قرارات مفتوحة (محتاجة صاحب المشروع)
- بند 1: العميل نص حر (مفيش جدول عملاء)، وتغيير العميل ما بيتسجلش في الـaudit، والتذكرة "فنية" = `needs_tech`.
- رابط مشاركة العميل: التوكن مخزّن نص عادي، وتفعيل/إلغاء الرابط ما بيتسجلش في سجل النشاط.
- `view-reports` مفتوحة لكل المستخدمين (حتى المشاهد).
- البحث على الوصف بيلاقي أسماء الوسوم وروابط `href` جوه الـHTML (حد معروف).
- نتائج التحقق في `docs/archive/verification-report.md` (حالة قديمة): التصعيد، التذاكر المتكررة، التقرير الأسبوعي، حد الملفات الإجمالي، كلها محتاجة قرارات قبل أي بناء.

## 8) نقطة الوقوف
خلصت 1 و2 و3 و4 من تعليمات الجلسة دي. الخطوة الجاية عند الفريق: تشغيل بند 1 وإبلاغ النتيجة. أي بند تاني يبدأه صاحبه.

## 9) تحديث 12 ديسمبر 2026 (سلمى، توثيق بس)
القسم 5 (باقي الاسم القديم) اتجاوز: التسمية خلصت في الكود (commit d0591b9). `composer.json` بقى `mohsen/work-management`، وصفحة الترقيم `vendor.pagination.mmg`، ودومين الحسابات التجريبية `workmangment.test` معتمد مش بقايا. الاستثناء: `README.md` في الجذر اسمه Mohsen Work Management لكن محتواه قديم (SQLite، 147 اختبار، Laravel 12.57، تسجيل مفتوح)، وما اتلمسش لإنه برا منطقة التوثيق؛ محتاج قرار المشرف.
