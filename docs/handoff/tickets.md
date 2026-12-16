# Handoff: التذاكر (أمل)

> سجل تاريخي للّقطة الأصلية، مش تعليمات للنسخة الحالية. راجع [حالة المشروع](../status.md) قبل الاعتماد على تفاصيله.

آخر تحديث: 16 ديسمبر 2026 · لقطة `wm-2d63f72`. الملف ده بيوصف حالة الكود في اللقطة، مش خطة. المصدر: الكود، وبعده `docs/architecture.md` و`docs/database.md`. النسخ القديمة من الملف (11-14 ديسمبر) اتشالت لأنها كانت بتقول إن `Ticket::visibleTo` مش موجودة، وده بقى غلط.

## اللي في الكود

| البند | الحالة | المكان |
|---|---|---|
| عميل/شركة + تابات فني/عمليات | موجود | عمود `tickets.customer`، `Ticket::scopeFilter`، `TicketListService` |
| Draft وArchived كحالات حقيقية | موجود | `TicketStatus`، `TicketPolicy::publish/archive/unarchive`، `TicketService::assertReadyToPublish` |
| جدول التوزيع + كارت الصحة + كارت المفتوح | موجود | `TicketInsightService`، `App\View\Components\Tickets\HealthCard` و`OpenCard`، `/ticket-workload` |
| عداد الـDeadline | موجود | `resources/views/components/tickets/countdown.blade.php` |
| T-01 نطاق التذاكر | موجود | `Ticket::visibleTo` و`canBeSeenBy` و`resolveRouteBinding` (404) في `TicketVisibility`، `TicketController::index` |
| T-02 قيود العميل | موجود | `TicketPolicy::viewInternal`؛ `TicketController::show` ما بيحمّلش بيانات الموظفين للعميل؛ `tickets/show.blade.php` بيسأل `$internal` |
| T-03 مشاركة الرابط | موجود | `TicketPolicy::share` (أدمن ومدير والمسؤول المعيّن، مش المنشئ، ومش المسودة)، `TicketShareService` |
| T-04 المتابعة | موجود | العميل ما يتابعش بنفسه (`TicketPolicy::follow` للي بيشتغل بس)؛ الموظف بيضيفه متابع، ومسموح بالعملاء في `TicketScope::mayFollow` |
| نطاق الفريق عند الإنشاء والنقل | موجود | `TicketScope`، `ChecksTicketScope`، `TicketLookupService` |
| حد المرفقات (10 ملفات، 50MB تراكمي) | موجود وموصول | `TicketAttachmentGuard` في `AttachmentService::storeMany` |
| مسؤولو الحل وقت الحل | موجود | `TicketService::resolve` بيكتب `properties.assignees` في صف `resolved` (الأحدث هو المعتبر) |
| 404 لمرفق/تعليق/رابط تذكرة برا النطاق | موجود | `AttachmentPolicy`، `CommentPolicy`، `TicketPolicy::attach` |
| تصنيف التذكرة enum | موجود (16 ديسمبر) | `TicketCategory`، migration `2026_12_15_000001`، عمود `tickets.category` |
| عدّادات القائمة والكروت والبحث والملخص بنطاق | موجود | `StatsService::tickets`، `TicketStatusCardsService`، `SearchService`، `OverviewService` |

الاختبارات الخاصة بالمنطقة موجودة: `TicketVisibilityTest` و`TicketTeamScopeTest` و`TicketClientPageTest` و`TicketShareTest` و`TicketAttachmentGuardTest` و`TicketDraftArchiveTest` و`TicketCustomerAndTypeTest` و`TicketContextTest` و`SearchOverviewTicketScopeTest`. **ما اتشغّلتش على اللقطة دي** (آخر تشغيل كامل مسجّل على `386e3ac`: 1577 اختبار، 10342 assertion، صفر failures، في `suite-final.log`).

## المفتوح

- **K-1:** `TicketService::create` فيها `catch (Throwable $e)` من غير import (السطر 76)، فمش بتطابق: ملفات التذكرة اللي فشل إنشاؤها ما بتتمسحش. الإصلاح `\Throwable`.
- **K-2 (N-01):** `notifications/show.blade.php` بيعرض الفريق والمسؤولين والنشاط لعميل متابع.
- **قرار مستني:** هل العميل المتابع يشوف نتيجة الحل وملخصها (حاليًا مخفية في صفحة التذكرة، وصفحة الرابط العام بتعرضها)؟ وهل نضيف "نشاط منشور" للعميل؟ مفيش عمود ولا شاشة ليه، فالعميل ما بيشوفش النشاط خالص.
- **R-01:** تقارير التذاكر (`ReportService`) ما فيهاش `visibleTo`؛ التقييد في `ReportController::scopedFilters` (العضو بفريقه، والعميل ما عندوش تقارير).
- **ما اتبنّاش:** التصعيد التلقائي للتذاكر (التصعيد الموجود للمهام بس: `TaskEscalationService`)، وكشف التذاكر المتكررة.
- `x-badge` المشترك مفيهوش لون لـdraft وarchived (مقروء من handoff قديم، ما اتأكدش في اللقطة).

## قواعد ثابتة

- `routes/tickets.php` بيتحمّل من `routes/tasks.php` فمحدش يسجّله في `bootstrap/app.php`. route جديدة = ملف في `routes/tickets/`، وبتتفادى شكل `/tickets/{ticket}`.
- "متأخر" رقم واحد في كل الصفحات: `Ticket::scopeOverdue` و`isOverdue` (`due_date` اللي تاريخ بس بيمتد لآخر اليوم).
- ممنوع `{!! !!}` في أي view، و`RichTextFlowTest` يفضل أخضر.
- ممنوع تلمس `routes/web.php` و`bootstrap/app.php` و`AppServiceProvider` وملفات `lang` المشتركة.
