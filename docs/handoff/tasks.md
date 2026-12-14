# Handoff: منطقة المهام (حساب آية)

آخر تحديث: 11 ديسمبر 2026. **الاختبارات ما اتشغّلتش عندي** (مفيش `vendor/` ولا MySQL في الجلسة)، والـ`php -l` نضيف على كل الملفات. الـanchors في سكربتات التعديل اتأكدت على زيب الـ405 اختبار، وأي anchor اتغيّر عندكم السكربت يوقف ومبيكتبش حاجة.

> **تحديث 12 ديسمبر 2026 (سلمى، توثيق بس، متأكد من الكود):** من بند (2) في "اللي برا ملفاتي" تحت: البحث و`LookupService` و`OverviewService` بقوا بيستخدموا `Task::visibleTo` للمهام (و`Sprint::visibleTo` للسبرنتات). جزء التذاكر في Overview والبحث لسه من غير نطاق ومستني `Ticket::visibleTo` (أمل). التقارير بالفريق حسب `docs/handoff/reports.md`، والإشعارات ما اتراجعتش (pending). وبند (3): `OpenDecisionsTest` ما بقاش فيه أي `markTestIncomplete`، و`UploadLimitsTest` فيه اختبارين incomplete للتذاكر بس (المهام عندها `TaskAttachmentGuard`). الأرقام الحالية (commit d0591b9): 1349 اختبار، صفر failures، 41 incomplete، صفر risky (أرقام الفريق).

> **تحديث 14 ديسمبر 2026 (آية):** نطاق الفريق في إنشاء المهام وتعديلها وإسنادها، وقوائم الموظفين والفرق (`TaskLookupService`)، وقيد السبرنت للمديرين. التفاصيل والطلبات للموظفين التانيين وبصمة الأرشيف في `docs/handoff/tasks-team-scope.md`. **الاختبارات ما اتشغّلتش عندي.**

## اللي خلص (5 زيبات مستقلة، ترتيب التطبيق مش مهم)
| الزيب | المحتوى |
|---|---|
| `item6` | نقل المهمة المتوقفة (Blocked جوه سبرنت) لسبرنت تاني أو للـBacklog. `TaskService::moveStalled` فوق `update(['sprint_id'=>..])` يعني نفس قواعد `TeamMismatchException` والسبرنت المقفول ونفس تسجيل `moved_to_sprint` / `moved_to_backlog`. الصلاحية `TaskPolicy::moveStalled` = admin أو PM. |
| `item5` | حالة `Draft` + جارد الانتقالات (`TaskStatus::canTransitionTo` + فحص في `TaskService::applyStatus` بيرمي `InvalidStatusTransitionException`)، حقل `points`، كارت الـBacklog، كارت الصحة، جدول توزيع المهام (`/task-workload`). |
| `escalation` | تصعيد تلقائي للمتأخر (job كل ساعة). |
| `attachments` | حد المرفقات للمهمة: 10 ملفات و50MB مجموع (تراكمي). |
| `completion` | تسجيل المسؤولين وقت الإكمال في `activity_logs`. |

## القرارات اللي أنا اخترتها (لازم تراجعوها)
القرارات دي ماكانتش محسومة، فاخترت أقرب افتراضي. كلها constants في الـservice وتتغيّر بسطر.

**التصعيد** (`TaskEscalationService`):
- مستوى 1 بعد **يوم** تأخير: إشعار للمسؤولين ومنشئ المهمة.
- مستوى 2 بعد **3 أيام**: رفع الأولوية درجة واحدة (حد أقصى Critical) + إشعار لـadmin/PM بتوع نفس الفريق.
- كل مستوى بيحصل مرة واحدة. لما المهمة تبطل متأخرة (اتقفلت أو اتغيّر الميعاد) المستوى بيرجع 0.
- Draft/Completed/Cancelled مش بتتصعّد. التسجيل في `activity_logs` بدون causer (`auto: true`).
- عمودين جداد في `tasks`: `escalation_level`, `escalated_at` (migration `2026_12_11_200002`).
- بيستعمل أنواع إشعار موجودة (`ReminderDue` و`PriorityChanged`) عشان ملفات lang المشتركة ما تتلمسش. نص الإشعار في `lang/*/task_escalation.php`.

**حد المرفقات** (`TaskAttachmentGuard`): 10 ملفات و50MB **مجموع لكل مهمة** (الموجود + الجديد)، والـ50MB للملف الواحد زي ما هو في الـrequests. الفحص بيتم في `AttachmentService::storeMany` (سطر واحد بيتضاف، ومخصوص للـTask فقط) فبيغطي الإنشاء والإضافة. **مفيش حاجة اتغيّرت في التذاكر** (حساب أمل لسه عليه إجمالي الطلب والتراكمي للتذاكر).

**أرقام الصحة والتوزيع** (`TaskInsightService`): خطر عند **20%** متأخر من المهام اللي ليها ميعاد، "قريب" = **3 أيام**، متوقفة طويلًا = **7 أيام**، زيادة حمل = أكتر من **20 نقطة** أو أكتر من **3** مهام InProgress، والنقطة الافتراضية **1**. دي تفسيري لأرقام قديمة ما كانتش مربوطة بمعانيها عندي. لو فيه ربط مختلف قولولي.

Draft: بيتحسب في كارت الـBacklog لوحده (`drafts`) ومش داخل في الصحة ولا التوزيع.

## شكل بند 3 (عشان أمل تطابقه)
بند 3 عند أمل لسه `todo` فمفيش حاجة أنسخها، فده شكلي:
- **الصحة:** `health()` بيرجع `buckets = {on_time, soon, overdue, no_deadline}`, `total`, `overdue_percent`, `level` (`healthy` أو `at_risk`), `long_stalled`. `at_risk` لما `overdue*100 >= 20*dated`.
- **التوزيع:** صف لكل شخص: `open, in_progress, blocked, overdue, points, overloaded` مرتبين بالنقاط تنازلي، وصف `unassigned`.
- **جدول:** الأعمدة بالترتيب: Assignee / Open / In progress / Blocked / Overdue / Points / Load. الكروت `<x-tasks.backlog-card />` و`<x-tasks.health-card />` (والكارت عليه `data-health-level`).

## لازم تعملوه إنتم
1. **تسجيل الـroutes** في `bootstrap/app.php`: `web: [__DIR__.'/../routes/web.php', __DIR__.'/../routes/tasks.php']`. `routes/tasks.php` بيحمّل `routes/tasks/*.php`. لحد التسجيل، اختباراتي بتحمّله بنفسها (`LoadsTaskAreaRoutes`، تتمسح بعد التسجيل). **مفيش لينك في الـnav ولا الداشبورد**: الكروت components جاهزة وانتم بتحطوها.
2. **ترجمة Draft** في `lang/*/enums.php` جوه `task_status`:
   - en: `'draft' => 'Draft',`
   - ar: `'draft' => 'مسودة',`

   لحد ما تضيفوهم `LanguageFilesTest` و`EnumTest` هيفشلوا.
3. تشغيل `php artisan migrate` (migrationين: `200001` points، `200002` escalation).

## ملاحظات لباقي الفريق
- **منة:** تقرير الإنجاز (`AchievementReport`) لسه بيحسب على المسؤول الحالي. بند `completion` بيخزّن `properties.assignees = [{id,name}]` في سجل `task_completed`، والتقرير لازم يقرا منه. أنا ما لمستش التقارير.
- **منة:** `ReportService::taskStatusDistribution` بيمشي على `TaskStatus::cases()` فهيظهر صف Draft جديد، وOverview بيحسب Draft "مفتوح". اتضاف بند 14 في `docs/backlog.md` للقرار.
- `tasks.ticket_id` لسه موجود ومستخدم برّه منطقتي، ما لمستوش.
- **الـUI:** `points` بيتحط في فورم الإنشاء وبيتعدّل بـ`PUT` فقط، مفيش خانة تعديل في صفحة المهمة. ومفيش قيد على Draft جوه سبرنت.
- لو `update()` اتبعت فيه `status=Completed` مع `assignee_ids` مع بعض، الـsnapshot بياخد المسؤولين قبل الـsync.
- تعذّر التأكد من السكربتات بـPowerShell هنا (مفيش `pwsh`)؛ اتأكدت منها عبر نسخة Python بتطبق نفس التعديلات على شجرة نضيفة وبتتأكد من التطابق مرة واحدة.

## صلاحيات المهام: خلايا المصفوفة الـ52 (Y-1 وY-2 وY-3)
**الحالة:** مكتوب ومتأكد منه بالقراءة و`php -l` بس. ما اتشغّلش عندي (مفيش vendor/MySQL).

- **القاعدة (مكان واحد):** `Task::scopeVisibleTo($user)` و`Task::canBeSeenBy($user)`. أدمن/مدير: الكل. عضو: فريقه + اللي هو منشئه أو مسؤول عنه (مفيش متابعين للمهام). عميل (`stakeholder`): ولا مهمة. اختبار بيتأكد إن الاتنين دايمًا متفقين.
- **404 خارج النطاق:** `Task::resolveRouteBinding` بيطبّق القاعدة على أي route فيه `{task}` (show، update، destroy، complete، comments، reminders، checklist، attachments، links، وكمان `tasks.stalled.move`). نفس الحاجة لـ`ChecklistItem` (`{item}`). الـ404 بييجي قبل الـPolicy وقبل الـFormRequest فمفيش تسريب.
- **403 داخل النطاق:** `TaskPolicy` زي ما هو (تعديل: منشئ/مسؤول/مدير، حذف: مدير). `viewAny` بقت `canWork()` فالعميل بياخد 403 على `tasks.index` والـworkload والـstalled، **و`backlog.index`** (ده من خلايا سهير S-2، بتخضر لوحدها). `view` و`comment` و`remind` بقوا بيعتمدوا على `canBeSeenBy`.
- **على الاستعلام مش على الصفحة:** `tasks.index` (الصفوف والفلاتر)، العدادات (`TaskStatsService` الجديدة بدل `StatsService::tasks()` في الصفحة دي بس)، كارت الـBacklog وكارت الصحة وجدول التوزيع (`TaskInsightService::forViewer($user)`)، وقايمة المتوقفة.
- **Y-3 (T-06):** `UpdateTaskRequest::authorize` بيرفض (403) لو غير المدير بعت `sprint_id` مختلف عن اللي في المهمة (بما فيها الإخراج للـBacklog). باقي الحقول مسموحة، وإرسال نفس السبرنت مسموح. الـselect في صفحة المهمة بقى `disabled` لغير المديرين.
- **إصلاح باج لقيته:** `UpdateTaskRequest::prepareForValidation` كان بيدمج `sprint_id = null` حتى لو الحقل ما اتبعتش، فأي تعديل للعنوان لعضو كان بيشيل المهمة من السبرنت ويسجّل `moved_to_backlog`. دلوقتي بيطبّع الحقل لو اتبعت بس. (كان لازم نصلحه عشان Y-3 ما يرفضش تعديل عادي.)
- **الاختبارات القديمة اللي اتغيّرت** (بتدخل بعضو عادي وتشوف مهام فريق تاني، أو بتتوقع إن العميل يفتح صفحة مهام): `TaskTest` (اتنين)، `DraftTaskTest` (واحد)، `RichTextFlowTest` (اتنين، ملف مش بتاعي بس لازم يفضل أخضر)، `StalledTaskMoveTest` (العميل 404 بدل 403)، `TaskWidgetsTest` (التوزيع بفريق العضو، والعميل 403). كلهم في `apply-aya.ps1`.
- **اللي برا ملفاتي (محتاج صاحبه):** (1) تعليقات ومرفقات وروابط المهمة بـ`{attachment}` و`{comment}` و`{link}` (الـbinding في موديلات مشتركة مع أمل)، فاليوم بترجع 403 مش 404 لمهمة برا النطاق (مفيش خلية في المصفوفة عليها لسه). (2) البحث والـOverview والتقارير والإشعارات والـLookupService (أسماء المستخدمين والسبرنتات في الفلاتر) لسه بتشوف مهام كل الفرق. (3) `OpenDecisionsTest` (خريطة الانتقالات) و`UploadLimitsTest` (الحد التراكمي وسقف الطلب) لسه incomplete في ملفات نور رغم إن الكود جاهز عندي (item5 وattachments)؛ لازم نور تفعّلهم.

## اختبار HTTP لصفحة المهام المتوقفة
- `tests/Feature/StalledTaskScopeTest.php` (ملف جديد): العضو بيفتح `/stalled-tasks` ويشوف المتوقف في فريقه بس، والمدير يشوف كل الفرق، والعميل 403.
- العضو يقدر يفتح الصفحة: الـroute تحت `auth` بس، و`TaskPolicy::viewAny` = `canWork()`. العميل بيقف عند الـ`authorize` بـ403 قبل أي استعلام.
- الاختبار اتكتب من غير تشغيل (مفيش phpunit عندي)، والنتيجة على جهازكم.
- ملحوظة: العضو بيشوف كمان مهمة متوقفة في فريق تاني لو هو منشئها أو مسند له (قاعدة `visibleTo`)، والاختبار مبيغطيش الحالة دي.

## حد مرفقات التذاكر (موصول في AttachmentService::storeMany)
- `storeMany` بتحوّل الملفات لمصفوفة مرة واحدة، وبعدين بتنادي `TaskAttachmentGuard` للمهمة و`TicketAttachmentGuard` للتذكرة: 10 ملفات و50 ميجابايت بالمجموع مع اللي عليها فعلاً.
- الحد بيشتغل قبل ما أي ملف يتكتب. ولما بيترفض إنشاء تذكرة، الـtransaction بترجع ومفيش تذكرة ولا ملف. الرفض بيرجع `error` في الـsession زي المهام، مش خطأ تحقق على `files`.
- الاختبارات: `test_tickets_are_not_affected` اتبدّل باختبارين (11 ملف على تذكرة مرفوضين، وgenerator بيتقري مرة واحدة)، واختبارين incomplete في `UploadLimitsTest` بقوا حقيقيين مع أربع حالات تانية للتذاكر.
- ده بند 3 في docs/handoff/tickets.md. جملة "UploadLimitsTest keeps its two incomplete ticket tests" في docblock `TicketAttachmentGuardTest` (ملف أمل) بقت قديمة، ومالمستهاش.
- اتكتب من غير تشغيل (مفيش phpunit عندي)، والنتيجة على جهازكم.

## أول أمر لما نكمل
`php vendor\bin\phpunit --filter "StalledTaskMoveTest|DraftTaskTest|TaskInsightServiceTest|TaskWidgetsTest|TaskStatusTransitionsTest|TaskEscalationTest|TaskAttachmentLimitTest|TaskCompletionSnapshotTest|TaskAreaLanguageTest"` ثم أصلّح أي فشل يظهر. (RichTextFlowTest: مفيش `{!! !!}` في أي view عندي.)

## اللي لسه
- نتيجة تشغيل الاختبارات عندكم.
- خانة تعديل `points` في صفحة المهمة، ولينك الـnav.
- قرار Draft في Overview والتقارير (بند 14).
