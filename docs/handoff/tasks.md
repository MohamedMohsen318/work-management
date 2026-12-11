# Handoff: منطقة المهام (حساب آية)

آخر تحديث: 11 ديسمبر 2026. **الاختبارات ما اتشغّلتش عندي** (مفيش `vendor/` ولا MySQL في الجلسة)، والـ`php -l` نضيف على كل الملفات. الـanchors في سكربتات التعديل اتأكدت على زيب الـ405 اختبار، وأي anchor اتغيّر عندكم السكربت يوقف ومبيكتبش حاجة.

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

## أول أمر لما نكمل
`php vendor\bin\phpunit --filter "StalledTaskMoveTest|DraftTaskTest|TaskInsightServiceTest|TaskWidgetsTest|TaskStatusTransitionsTest|TaskEscalationTest|TaskAttachmentLimitTest|TaskCompletionSnapshotTest|TaskAreaLanguageTest"` ثم أصلّح أي فشل يظهر. (RichTextFlowTest: مفيش `{!! !!}` في أي view عندي.)

## اللي لسه
- نتيجة تشغيل الاختبارات عندكم.
- خانة تعديل `points` في صفحة المهمة، ولينك الـnav.
- قرار Draft في Overview والتقارير (بند 14).
