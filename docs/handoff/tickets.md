# Handoff – أمل (التذاكر)

آخر تحديث: 11 ديسمبر 2026 (بعد تسليم بند 4). الأساس الحالي: `tickets-reference.zip` (المشروع الحقيقي)، مش `wm-team.zip`.

> **تحديث 12 ديسمبر 2026 (سلمى، توثيق بس):** `Ticket::visibleTo` مش موجود في الكود ولا اتعمله commit. T-01 (نطاق التذاكر) وT-02 (قيود العميل) وT-03 (مشاركة الرابط) وT-04 (المتابعة) لسه ناقصين، وأمل بتبنيهم دلوقتي (التسليم pending). الجدول تحت بيغطي بنود 1–8 بتاعة الميزات بس، مش بنود الصلاحيات. أماكن التذاكر اللي بتستنى النطاق: مجموعة التذاكر في `SearchService`، ونص التذاكر في `OverviewService` (القايمة في `docs/handoff/sprints-lookup-overview.md`)، والتقارير والتصدير (R-01 في `docs/qa/security-review.md`). `TicketPolicy` لسه بتخفي المسودة بس (عن غير المنشئ والأدمن والمدير).

## مراجعة أمان التذاكر: نطاق الفريق وSnapshot الحل (14 ديسمبر 2026)

الأساس `746093fcd1d9c126df162eea659347f364e63cd4` (wm-latest.zip). ما اتشغّل أي اختبار عندي. التفاصيل الكاملة وشكل Snapshot لمنة في `docs/handoff/amal-security-pass-note.md`.

- العضو يستخدم فريقه فقط عند الإنشاء والنقل، والأدمن ومدير المشروع أي فريق (`canManageProjects()`). المسؤولون لازم يكونوا نشطين وغير عملاء ومن فريق التذكرة، والمتابعون نشطين ومن فريق الفاعل أو التذكرة (العملاء مسموحين، T-04 باقي). الفحص في `StoreTicketRequest` و`UpdateTicketRequest` عبر `ChecksTicketScope` و`TicketScope`، والقوائم في `TicketLookupService`.
- `TicketService::resolve` بيكتب `properties.assignees` (`[{id,name}]`) في صف `resolved`، والصف الأحدث هو المعتبر.
- بنود 2 و3 و4 ما اتلمستش. التصعيد وكشف التكرار لسه ما اتبنوش.
- مطلوب من أصحابها: إصلاح fixtures في `RichTextFlowTest` و`UploadLimitsTest` و`MassAssignmentTest` و`NotificationTest` (الملاحظة تحتها تفاصيل).

## صفحة التذكرة للعميل المتابع (13 ديسمبر 2026)

ما اتشغّلش أي اختبار عندي، والـsnapshot اللي اشتغلت عليه اسمه `5445f1d` مش `4ea6074` زي نص المهمة (فيه T-01 إلى T-04 مطبّقين).

- العميل المتابع بيشوف: المرجع والعنوان والوصف والحالة والأولوية والتصنيف وموعد التسليم. الباقي (الأرقام الداخلية، السياق، التعليقات، النشاط، العميل، الفريق، المسؤولين، المتابعين، المنشئ، نتيجة الحل وملخصها، المرفقات، الروابط) ورا `TicketPolicy::viewInternal` (عضو بيشتغل + شايف التذكرة). `TicketController::show` بيسأل السياسة مرة واحدة ومش بيحمّل بيانات الموظفين للعميل أصلاً.
- زر المتابعة ورا `@can('follow')`، ونافذة التذكير (فيها قايمة الموظفين) ورا `@can('remind')`، يعني نفس فحوص الأكشن.
- النشاط: مفيش في الكود نشاط "منشور" (لا عمود ولا شاشة اختيار)، فالعميل ما بيشوفش سجل النشاط خالص. اللي طلبه نص المهمة يحتاج عمود وواجهة وسياسة، وده سكوب جديد مستني قرارك.
- نتيجة الحل وملخصها كانت ظاهرة للعميل ودلوقتي مخفية، لأنها مش في قايمة الحقول المسموحة في نص المهمة. صفحة الرابط العام بتعرض النتيجة، فلو عايزها للعميل المتابع كمان قولّي.
- الاختبار: `tests/Feature/TicketClientPageTest.php`.

## تسليم T-01 إلى T-04 (13 ديسمبر 2026)

ما اتشغّلش أي اختبار عندي. كل اللي تحت متوقّع من قراءة الكود على commit `cdfa71e`.

**اتعمل (ملفاتي):** `Ticket::visibleTo` و`canBeSeenBy` و`resolveRouteBinding` بـ404 في `app/Models/Traits/TicketVisibility.php`؛ `TicketPolicy` (العميل ما يتابعش، مدير المشروع يشارك الرابط، المنطقة في كل فحص، 404 في `attach` اللي بيستخدمه حذف الرابط)؛ `TicketController::index` بيطبّق النطاق على الصفوف؛ حارس مرفقات التذكرة `TicketAttachmentGuard` (10 ملفات و50MB) مكتوب ومتغطّى باختبار مباشر، بس **مش متوصّل** (تحت). `TicketService` و`TicketShareService` ما اتغيّروش: مفيهمش فحص أدوار. `TicketFactory`: التذكرة بتتعمل في فريق المستخدم المسجّل لو فيه حد مسجّل، عشان اختبارات كتير (منها تذكير وإشعارات ومحرر النص، مش بتاعتي) بتدخل بعضو وتنشئ تذكرة بالـfactory وبعدها تفتحها. الملف ده برا قايمتي.

**المتوقع للماتريكس بعد التطبيق لوحده:** 32 خلية بتعدّي (30 على routes `{ticket}` + خليتين `links.destroy`)، و5 تفضل incomplete (`comments.destroy` وخليتين `attachments.destroy` للغريب والعميل، و`attachments.download` للعميل المتابع)، و**خليتين بتفشل**: `attachments.download` للغريب والعميل، لأن `AttachmentPolicy::view` بتسأل `can('view', ticket)` فبتطلع 403 مش 404 ومش بتطابق السلوك القديم. يعني التسليم ده **مش يتدمج لوحده** من غير البند 1 تحت. الـ41 بقوا 7 incomplete + 2 fail لحد ما الباقي يتنفّذ.

### مطلوب من ملفات مش بتاعتي (السطور على commit `cdfa71e`)

| # | الملف والمكان | التعديل | بيقفل |
|---|---|---|---|
| 1 | `app/Policies/AttachmentPolicy.php` `view()` (السطر `return $user->can('view', $attachment->attachable);`) | لو `$attachment->attachable` تذكرة و`! ($user->role->canWork() && $item->canBeSeenBy($user))` رجّع `Response::denyAsNotFound()` | خلايا `attachments.download` (غريب، عميل، عميل متابع) |
| 2 | `AttachmentPolicy::delete()` و`app/Policies/CommentPolicy.php` `delete()` | لو العنصر تذكرة و`! $item->canBeSeenBy($user)` رجّع `Response::denyAsNotFound()` قبل الفحص الحالي | `attachments.destroy` و`comments.destroy` (غريب، عميل) |
| 3 | `app/Services/AttachmentService.php` `storeMany` السطور 66-70 | بلوك زي بلوك المهام: لو `$attachable instanceof Ticket` استدعي `app(TicketAttachmentGuard::class)->assertWithin($attachable, $files)` | اختبارا `UploadLimitsTest` للتذاكر. بعدها يتغيّر `TaskAttachmentLimitTest::test_tickets_are_not_affected` (بيقول إن 11 ملف على تذكرة بيتخزنوا) |
| 4 | `app/Services/TicketListService.php` `typeCounts` (السطر 22-24) و`customers` (51-53) | `?User $viewer = null` و`->when($viewer, fn ($q, User $v) => $q->visibleTo($v))` قبل `filter`/`whereNotNull`، والـcontroller يمرّر `$request->user()` | عدّاد التابات واقتراحات العميل |
| 5 | `app/Services/StatsService.php` `tickets()` السطور 24-42، و`waitingAt` 82-84 | كل `Ticket::query()` (سطور 29 و30 و32 و33 و35 و36 و42) يبقى `->visibleTo($viewer)`، وسجل الحالات يتقيّد بـ`whereIn('ticket_id', Ticket::query()->visibleTo($viewer)->select('tickets.id'))`. أو خدمة `TicketStatsService` زي `TaskStatsService` | كروت أعلى القايمة |
| 6 | `app/Services/TicketStatusCardsService.php` `forUser` السطر 20 | `Ticket::query()->visibleTo($user)` | كارت الأرشيف |
| 7 | `app/Services/TicketInsightService.php` السطور 46-49 (`openCard`) و68 (`health`) و127 و155 (`longStalled`)، وجدول `workload` (94-125) | `forViewer($user)` زي `TaskInsightService`، والـcomponents (`HealthCard` و`OpenCard`) و`TicketWorkloadController` يمرّروا `auth()->user()` | كروت الصحة والفتح وجدول الحمل |
| 8 | `app/Services/SearchService.php` السطر 40 (والتعليق في 17) | `Ticket::query()->visibleTo($actor)->filter(...)` | البحث العام |
| 9 | `app/Services/OverviewService.php` السطور 52 و55 و75 و85 و140 | `Ticket::query()->visibleTo($user)` (الـviewer متمرّر) | نص التذاكر في Overview |
| 10 | `resources/views/tickets/show.blade.php` (منطقتي، برا قايمة الملفات) | العميل المتابع يشوف الحقول المسموحة بس: إخفاء التعليقات والنشاط والمرفقات والروابط والعميل والمسؤولين والمتابعين والمنشئ وزر المتابعة | T-02 و T-04 في الواجهة، مفيش خلية ماتريكس بتغطيها. أنفّذه لو وافقت |

تقارير التذاكر وتصديرها (R-01) كمان من غير نطاق وهي عند منة؛ ما راجعتهاش.

اتأجّل ومش مسلّم: اختبارات العدّادات والتابات والاقتراحات والتحميل والتعليقات والحقول المسموحة للعميل (محتاجة البنود 1 إلى 10)، واختبار الرفع على routes `tickets.attachments.store` (بند 3).

## الحالة

| البند | الحالة |
|---|---|
| 1 عميل/شركة + تابات فني/عمليات | متطبّق، ما اتلمسش. |
| 2 Draft وArchived (حالات حقيقية) | متطبّق، 23 اختبار. |
| 3 جدول التوزيع + كارت الصحة | متطبّق: **1244 أخضر** (7168 assertion). `TicketInsightService`، `<x-tickets.health-card/>` و`<x-tickets.open-card/>`، صفحة `/ticket-workload`. |
| 4 عداد الـDeadline | **اتسلّم** (`tickets-countdown.zip`)، ما اتشغّلش عندي. المتوقع 1251. |
| 5 التصعيد التلقائي | جاي. |
| 6 كشف التذاكر المتكررة | جاي. |
| 7 حد المرفقات (10 ملفات / 50MB / 10MB للملف) | جاي. |
| 8 حفظ مسؤولي التذكرة وقت الحل في `activity_logs` | جاي. |

## قواعد ثابتة (من صاحب المشروع)
- `routes/tickets.php` متسجّل جوه `routes/tasks.php`، فمحدش يسجّله في `bootstrap/app.php`. أي route جديدة = ملف جديد في `routes/tickets/` (والمسارات لازم تتفادى شكل `/tickets/{ticket}` لأن web.php بياخده الأول).
- `Ticket::scopeOverdue()/isOverdue()` اتعدّلوا: `due_date` اللي تاريخ بس بيمتد لآخر اليوم، زي `TicketInsightService::classify`. "متأخر" رقم واحد في كل الصفحات.
- ممنوع `{!! !!}` في أي view، و`RichTextFlowTest` يفضل أخضر.
- ممنوع: `composer install` وphpunit من عندي، `routes/web.php`، `bootstrap/app.php`، `AppServiceProvider`، lang المشترك، أي ملف في منطقة المهام، و`OverviewService` ("قريب" هناك لسه يومين، هتتظبط مع منة).
- أي سكربت تعديل يطابق مرة واحدة ويوقف من غير ما يكتب. التسليم: زيب (جديد/متغيّر بس) + `apply-<بند>.ps1` + `apply-<بند>-status.ps1` + ملاحظة تسليم + هذا الملف.
- migration جديد: لو ينفع لأ، ولو لازم أقول الرقم لصاحب المشروع قبل ما أكتبه.

## قرارات البنود الجاية
- **التصعيد:** التذكرة تتعلّم متأخرة لما `due_date` تعدي وحالتها Open أو InProgress بس (مش Draft ولا مقفولة). إشعار للمسؤولين ومدير المشروع، مرة واحدة لكل تذكرة، يتسجل في `activity_logs`، ما يتكررش، وما يمنعش أي إجراء.
- **المكرر:** تحذير مش منع. نفس الفريق + نفس العميل لو موجود + تشابه العنوان بعد التطبيع (حروف صغيرة، شيل المسافات الزيادة) 80%+. التحذير في صفحة الإنشاء قبل الحفظ.
- **المرفقات:** 10 ملفات للطلب، 50MB إجمالي للطلب كله، 10MB للملف، مع اختبارات (وتراكمي لكل تذكرة حسب كلام صاحب المشروع).
- **مسؤولو الحل:** تتسجّل قايمة المسؤولين وقت الحل في `activity_logs` عشان تقرير الإنجاز ما يحسبش على المسؤول الحالي بعد ما يتغيّر.
- الأرشيف والمسودات مخفيين من البحث العام (قرار نهائي).

## قرارات بند 3 (مقبولة)
`OpenCard` بالاسم ده، مفيش عمود حمل، الجدول للقراءة بس (الإسناد من تعديل التذكرة تحت `TicketPolicy::update`)، والصفحة زي ما اتبنت.

## خارج منطقتي (متسجّل، ما لمستوش)
- منة: `ReportService::base()` بيحسب المسودات في "اتعملت" وفي توزيع الحالات (مقترح `->where('status','!=','draft')`)، وقرار الـArchived في توزيع الحالات.
- `x-badge` المشترك: مفيهوش لون لـdraft وarchived.
- تعليق أعلى `TicketPolicy` عن `Gate::before` قديم (مش موجود فعليًا).

## أول أمر بعد أي وقوف
اقرا ملاحظة التسليم الأخيرة، واسأل صاحب المشروع: بند 4 اتطبّق ونتيجة phpunit؟ بعدها بند 5 (التصعيد). الملفات اللي مش في `tickets-reference.zip` (TicketService، خدمة المرفقات، الـscheduler، الإشعارات) لازم تتقرا من المشروع قبل أي تعديل عليها: النسخة اللي عندي منها قديمة (wm-team.zip).
