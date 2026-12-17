# حالة المشروع

آخر تحديث: 16 ديسمبر 2026 · المرجع العام `2fd4251`، مع نتائج ووصف تحديثات المهام والتقارير المحلية من سجل التسليم.

**المصدر:** الكود أولاً، بعده `docs/architecture.md` و`docs/database.md`، بعدها الملف ده. لو سطر هنا اختلف عن الكود، الكود هو الصح. `docs/closure-2026-12-15.md` و`docs/handoff/*` و`docs/qa/*` و`docs/archive/*` وصف لحالات فاتت.

## الاختبارات

- سجّل مالك المشروع نجاح 1664 اختبارًا و10982 assertion يوم 16 ديسمبر 2026 قبل تسجيل تعديل التقارير (`6b1bab8`). يوجد إعداد GitHub Actions في `.github/workflows/ci.yml`، لكن هذه النتيجة من تشغيل محلي.
- `suite-4d07a63.log` (1577 اختبار، 10338 assertion، 2 skipped، على `4d07a63`) سابق عليه. `suite.log` (1478 اختبار) قديم وما ينفعش كدليل.
- الاعتمادات: `composer audit --locked` نضيف بعد ترقية `laravel/pint` لـv1.30.7 (`4d07a63`، advisory PKSA-dsy9-9bhh-pkx6). ده تقرير الإقفال، ما اتشغّلش عندي.

## اللي اتسلّم (متأكد من الكود)

- **التسجيل مقفول (D-2):** مفيش `/register` ولا `RegisterController` والمسار بيرجّع 404. حساب العميل من `/admin/clients/create` (أدمن بس). `UserService::register` لسه موجودة في الكود ومفيش route بيستدعيها.
- **نطاق الرؤية الثلاثي مبني:** `Ticket::visibleTo` (في `app/Models/Traits/TicketVisibility.php`) و`Task::visibleTo` و`Sprint::visibleTo`، بـ404 من `resolveRouteBinding` للي برا النطاق. مستخدمة في `TicketController::index` و`TicketListService` و`StatsService` و`TicketStatusCardsService` و`TicketInsightService` و`TicketLookupService` و`SearchService` و`OverviewService` (الجزءين، التذاكر والمهام). **`Ticket::visibleTo` موجودة دلوقتي**، والسطور القديمة اللي بتقول إنها مش موجودة غلط.
- **قيود العميل (T-02):** `TicketPolicy::viewInternal` و`follow` و`share`؛ `TicketController::show` ما بيحمّلش بيانات الموظفين للعميل. `AttachmentPolicy` و`CommentPolicy` بيرجّعوا 404 لتذكرة برا النطاق.
- **حد المرفقات:** 10 ملفات و50MB تراكمي للمهمة والتذكرة (`TaskAttachmentGuard` و`TicketAttachmentGuard`)، والاتنين موصولين في `AttachmentService::storeMany`.
- **تصنيف التذكرة enum:** `TicketCategory` (12 قيمة)، وجدول `categories` اتشال.
- **تصدير:** PDF وXLSX للتذاكر والإنجاز (`routes/reports-export.php`)، CSV زي ما هو. `report_exports` بيسجّل كل تصدير.
- **مهام:** تصعيد كل ساعة (`EscalateOverdueTasks`)، المهام المتوقفة، Draft، نقاط.
- **تذاكر:** Draft وArchived، حل بسنابشوت المسؤولين، رابط عميل `/s/{token}`.

## المفتوح (Known issues)

| # | البند | الملف |
|---|---|---|
| K-2 (N-01) | صفحة تفاصيل الإشعار بتعرض الفريق والمسؤولين والنشاط لعميل متابع | `resources/views/notifications/show.blade.php` |
| K-3 | القايمة الجانبية بتعرض المهام والـBacklog والسبرنتات والتقارير للعميل وبيحصل 403 | `resources/views/layouts/app.blade.php` |
| K-4 | `SendWeeklyReport` غير مجدولة | `routes/console.php` |
| K-5 | `.env.example` بيذكر docker-compose وهو مش موجود | `.env.example` |
| S-13 | `ext-intl` مش في `composer.json` وبتحتاجه `Number::fileSize` | `composer.json` |
| - | ما اتعملش: فحص يدوي في المتصفح، تشغيل على سيرفر حقيقي، `composer check-platform-reqs`، لقطات شاشة | - |
| - | طريقة إنشاء حساب `team_member` و`project_manager` و"أول أدمن على سيرفر" مش مؤكدة: مفيش شاشة ولا أمر | - |

## الأقسام

| المنطقة | الحالة | المستني |
|---|---|---|
| التذاكر (أمل) | فصل منطق الحالات والأشخاص، وتحديث سياسة التذاكر، وإصلاح تنظيف المرفقات عند فشل الإنشاء (`2fd4251`). | قرار: نتيجة الحل للعميل المتابع، ونشاط منشور للعميل |
| المهام (آية) | مفردات `TaskStatus` موحّدة، وقاعدة الملكية في `TaskVisibility`، و`TaskInsightService` يشترط مستخدمًا للقراءة (`62581fb`). | فحص المتصفح |
| السبرنتات (سهير) | السبرنت الوجهة يُقفل قبل المهام عند النقل (`2fd4251`)، وسبرنت نشط واحد لكل فريق. | K-3 |
| التقارير (منة) | `TicketReport` و`TaskReport` و`SprintReport`، وطبقة تصدير مستقلة و`ReportFilters` ككائن قيمة (`6b1bab8`). | K-4 |
| Components (كريمة) | معرض المكوّنات `/components` (أدمن): 24 قسم، `SectionRegistry` وكلاس لكل component، وكائنات `Demo` و`Section` و`GalleryContext`، و3 مكوّنات جديدة (avatar، empty-state.row، health-card) واختبار سلوك لكل component في `tests/Feature/Components`. | فحص المتصفح و`npm run build` بعد نقل قواعد الـrich text لـ`app.css` |
| الاختبارات والأمان (نور) | حسب `docs/qa/*` (تاريخي)؛ المفتوح الفعلي في جدول Known issues فوق | K-2 |
| الدوكيومنتيشن (سلمى) | README بالإنجليزي والعربي، `architecture.md` و`database.md` و`repo-cleanup.md`، `CONTRIBUTING.md` و`AGENTS.md` وقوالب GitHub، وتحديث `status` و`backlog` وملفات handoff للتذاكر والسبرنتات. لقطات الشاشة ناقصة | تنفيذ قايمة `docs/repo-cleanup.md`، لقطات الشاشة |
| التوصيلات والترقية (بسمة) | Laravel 12.77.0، الملفات الخمسة المحمّلة في `bootstrap/app.php` | لا شيء |
