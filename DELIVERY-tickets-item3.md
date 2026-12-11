# DELIVERY – التذاكر، بند 3: جدول التوزيع وكارت الصحة

**الحالة:** مكتوب ومتأكد منه بالقراءة بس. **ما اتشغّلش عندي** (مفيش PHP ولا PowerShell في بيئتي)، فالاختبارات متكتبة ومش متنفّذة. اللي اتأكد منه: كل تعديل في السكربتين بيطابق مرة واحدة على نسخة من ملفاتكم (اتجرّب بمحاكاة)، وتطابق مفاتيح الترجمة بين en وar، وتوازن الأقواس.

## اللي جوه الزيب
ملفات جديدة (مفيش حاجة منها اسمها زي ملف موجود):

| الملف | الدور |
|---|---|
| `app/Services/TicketInsightService.php` | كل الأرقام والثوابت في مكان واحد: `SOON_DAYS = 3`، `AT_RISK_OVERDUE_PERCENT = 20`، `LONG_STALLED_DAYS = 7` |
| `app/View/Components/Tickets/HealthCard.php` + `resources/views/components/tickets/health-card.blade.php` | كارت الصحة: في الموعد / قريب الموعد / متأخر / بدون Deadline + نسبة الخطر. الاستخدام: `<x-tickets.health-card />` |
| `app/View/Components/Tickets/OpenCard.php` + `resources/views/components/tickets/open-card.blade.php` | كارت العداد (مقابل BacklogCard): مفتوحة، ومسوداتي · حرجة · بلا مسؤول · متأخرة. الاستخدام: `<x-tickets.open-card />` |
| `app/Http/Controllers/TicketWorkloadController.php` + `resources/views/tickets/workload.blade.php` | صفحة التوزيع: الكارتين + جدول لكل مسؤول |
| `routes/tickets.php` (loader) + `routes/tickets/workload.php` | `GET /ticket-workload` باسم `tickets.workload`، تحت `auth` |
| `lang/en/ticket_insights.php` + `lang/ar/ticket_insights.php` | ترجمة خاصة بالتذاكر، 28 مفتاح متطابقين |
| `tests/Unit/TicketInsightClassifyTest.php` (5) + `tests/Feature/TicketInsightWidgetsTest.php` (11) | 16 اختبار جديد |
| `docs/handoff/tickets.md` | محدّث |

تعديل واحد على ملف موجود (بـ`apply-tickets-item3.ps1`): في `resources/views/tickets/index.blade.php` بيتضاف زر "توزيع التذاكر" في هيدر الصفحة، **بيظهر بس لو الـroute متسجل** (`Route::has`)، فالقايمة ما بتتكسرش قبل التسجيل.
وسكربت `apply-tickets-item3-status.ps1` بيحدّث سطري في `docs/status.md`.

**مفيش migration.** مفيش تعديل في أي ملف من منطقة المهام ولا في `web.php` ولا `bootstrap/app.php` ولا `AppServiceProvider` ولا lang المشترك.

## ترتيب التطبيق
1. فك الزيب في جذر المشروع.
2. سجّل الـloader في `bootstrap/app.php` (جوه `then:` جنب سطر المهام):
   `\Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/tickets.php'));`
3. `powershell -ExecutionPolicy Bypass -File .\apply-tickets-item3.ps1`
4. `powershell -ExecutionPolicy Bypass -File .\apply-tickets-item3-status.ps1`
5. `php vendor\bin\phpunit`. المتوقع: **1228 + 16 = 1244** أخضر. الاختبارات بتسجّل الـroute بنفسها لو لسه مش متسجل، فمش مستنية الخطوة 2، إلا اختبار واحد (`test_the_tickets_list_links...`) بيفشل لو الخطوة 3 ما اتعملتش.

## القواعد اللي اتطبّقت (مطابقة لـTaskInsightService)
- **في الموعد / قريب الموعد / متأخر / بدون Deadline** بنفس الترتيب والألوان. "قريب" = النهارده لحد النهارده + **3 أيام**.
- **نسبة الخطر:** "في خطر" لما المتأخر **20%** أو أكتر من التذاكر اللي ليها موعد. اللي بدون موعد ما بيدخلش في النسبة.
- **متوقف:** تذكرة في `waiting_for_operations` أو `waiting_for_customer_response` أو `on_hold` من **7 أيام** أو أكتر (من `ticket_status_histories`، آخر مرة دخلت فيها حالتها الحالية).
- **المفتوح** = `Ticket::open()`: مش Resolved ولا Archived ولا Draft. الجدول بيحسب المسؤولين النشطين بس (زي المهام)، والتذكرة بمسؤولين اتنين بتتعد للاتنين.
- **الـdue_date:** لو فيه وقت بيتقارن كلحظة. لو تاريخ بس (00:00:00، زي ما الفورم بيبعت) بيمتد لآخر اليوم. يعني "موعدها النهارده" مش متأخرة قبل بكرة. المعادلة في SQL وفي `classify()` (نسخة PHP)، واختبار بيقارنهم على الحدود.

## قراراتي (راجعها)
1. **اسم كارت العداد `OpenCard` مش `BacklogCard`**: التذاكر مفيهاش backlog. نفس الشكل، والـhint فيه مسوداتي (الخاصة بالمستخدم بس) · حرجة · بلا مسؤول · متأخرة. لو عايزه باسم تاني قول.
2. **مفيش عمود "الحمل" (حمل زائد)**: عند آية بيعتمد على النقاط وحد 20 نقطة و3 مهام. التذاكر مفيهاش نقاط ولسه ما حدّدتش رقم، وما اخترعتش واحد. لو عايز حد (مثلًا أكتر من X تذكرة مفتوحة)، قولي X وأضيف عمود.
3. **الجدول للقراءة بس.** الإسناد بيفضل من تعديل التذكرة تحت `TicketPolicy::update` وقاعدة المستخدمين النشطين. الصفحة نفسها `authorize('viewAny')` (كل الأدوار). لو عايز إسناد سريع من الجدول (نموذج صغير على `tickets.update` الموجود، محكوم بنفس الـpolicy) أضيفه في بند لوحده.
4. **صفحة التوزيع والـcontroller بتاعها عند آية مش في الزيب المرجع** (الزيب فيه الـservice والكارتين والـroutes والترجمة بس). بنيت الصفحة من مفاتيح ترجمتها وشكل `workload()`. لو الصفحة عندها فيها حاجة تانية (ترتيب، عنوان فرعي، أيقونات)، قولي وأطابق.

## قرارين محتاجين منك
- **تضارب في أرقام "متأخر":** الكارت الجديد بيحسب التاريخ-بس لآخر اليوم، لكن `Ticket::scopeOverdue()` و`isOverdue()` الموجودين (وبيستخدمهم Overview وStats والتقارير وكارت "متأخر" فوق القايمة) لسه بيقارنوا `due_date < now()`. يعني تذكرة موعدها النهارده (تاريخ بس) بتظهر "متأخرة" هناك و"قريبة" هنا. **ما غيّرتش** `scopeOverdue` عشان ما أكسرش اختبارات مش بتاعتي (Overview/Stats/Reports). لو عايزني أوحّدهم، التغيير سطرين في `Ticket.php`، وأرجعلك بأسماء الاختبارات اللي هتتأثر قبل ما تقرر.
- **"قريب" في Needs attention:** ما زال يومين (`OverviewService`، مش ملفي) وعندنا 3 أيام. بسيطة، بس الأرقام مش هتتطابق.

## خارج منطقتي (متسجّل، ما لمستوش)
- منة: `ReportService::base()` بيحسب المسودات في "اتعملت" وفي توزيع الحالات.
- `x-badge` المشترك: مفيهوش لون لـdraft وarchived (رمادي).
