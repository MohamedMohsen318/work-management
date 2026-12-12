# تسليم سلمى: الدوكيومنتيشن

المنطقة: التوثيق، بدون migrations. التوثيق كله جوه `docs/`، ومفيش أي ملف كود اتلمس.

## اللي اتسلّم

| الملف | الحالة |
|---|---|
| `docs/README.en.md` | README جديد بالإنجليزي (الأصل). README الروت ما اتلمسش. |
| `docs/README.ar.md` | نسخة عربي موازية. جدول الفريق والقواعد منقولين حرفيًا من `docs/team/README.md`. |
| `docs/operations-guide.md` و`docs/operations-guide.ar.md` | تشغيل محلي على Windows، متغيرات البيئة، الاختبارات، المرفقات، الـqueue والـscheduler، حل المشاكل، وقسم Linux مختصر. |
| `docs/glossary.md` | مسرد المصطلحات، مبني على `lang/ar` مش على قائمة الاتفاق القديمة. |
| `docs/handoff/docs.md` | الملف ده. |

كل علامات "محتاج تحقق" اللي كنت كاتباها في المسودات اتشالت. أي معلومة مش متأكد منها مكتوب جنبها **⚠ Needs confirmation** (إنجليزي) أو **⚠ يحتاج تأكيد** (عربي).

## إزاي اتأكدت

كل معلومة اتقرت من الكود في الزيب: `composer.json` و`phpunit.xml` و`routes/web.php` و`routes/console.php` و`bootstrap/app.php` و`config/*` و`app/Enums` و`app/Services` و`app/Http` و`database/migrations` و`database/seeders` و`lang/ar` و`resources/views` و`resources/js`.

**ما اتنفذش أي أمر.** الزيب من غير `vendor/` وماكانش عندي MySQL، فمفيش `phpunit` ولا `artisan` اتشغل. الأوامر في الدليل متكتبة من الـscripts والـconfig، مش من تجربة. (صاحب المشروع بيقول إن الأساس الحالي 1251 اختبار أخضر و7190 assertion؛ الرقم ده منه، مش من تشغيل عندي.)

## مصطلحات: lang/ar كسب على القائمة القديمة

| المصطلح | الاتفاق القديم | اللي في `lang/ar` (اتستخدم) |
|---|---|---|
| Backlog | قائمة الانتظار | الـ Backlog |
| Assignee | المُكلَّف | المسؤول |

باقي المصطلحات (تذكرة، مهمة، سبرنت، الحالة، الأولوية) كانت متطابقة.

## بنود محتاجة تأكيد

1. **اتأكدت (11 ديسمبر):** `package.json` فيه سكربتين بس (`dev` = `vite` و`build` = `vite build`)، وامتدادات PHP اتقرت من `composer.lock`، و`.env.example` اتقرى. التلاتة دول كانوا في الزيب اللي قبل `wm-snapshot.zip` (`composer.json` و`package.json` ما اتغيّروش بين الزيبين)، لكن مش موجودين في `wm-snapshot.zip` نفسه مع `public/` وإعدادات Vite وTailwind. ناقص برضه: `vendor/`، فمفيش أمر اتنفذ.
2. **اسم قاعدة البيانات `WorkMangment`:** اتأكد من صاحب المشروع (11 ديسمبر): الهجاء صح، متتغيرش. الدليل بيستخدمه زي ما هو. `.env.example` شغّال على `DB_CONNECTION=sqlite` وكتلة MySQL معلّقة، والدليل بيقول يتبدلوا.
3. **`composer analyse`:** مفيش إعداد PHPStan في المشروع، وقرار صاحب المشروع: ما نضيفوش ولا نشغّل الأمر. الدليل بيقول كده.
4. **ملفات الكود لكل منطقة:** `docs/team/README.md` مش بيذكرها، والقايمة الكاملة في ملف التسليم بتاع كل منطقة. ملفات التسليم دلوقتي: `components` و`docs` و`main-account` و`qa` و`reports` و`sprints` و`tasks` و`tickets` و`wiring-and-upgrade` (بسمة، اتضاف).
5. **لقطات الشاشة:** مفيش، لأن التطبيق ماتشغلش عندي.

## تحديث 11 ديسمبر: الأساس الجديد (`wm-snapshot.zip`)

اللي اتغيّر في التوثيق بسبب الكود الجديد:

- **التصدير:** مربوط فعلاً. `routes/reports-export.php` بيتسجل من `bootstrap/app.php`، وفيه `ReportExportController` (`tickets` و`achievement`، صيغتا `pdf` و`xlsx`، والراوتس `reports.tickets.export.file` و`reports.achievement.export`). الـCSV زي ما هو. اتصلّحت الجمل الأربع في README ودليل التشغيل بالنسختين.
- **لوج `domain`:** اسمه `domain-YYYY-MM-DD.log` مش `domain.log` (`driver=daily` في `config/logging.php`). كانت غلطة عندي واتصلّحت في دليل التشغيل (جدول المتغيرات وجدول المواقع).
- **الحالات:** التذاكر فيها `draft` و`archived`، والمهام فيها `draft`. جداول الحالات وجملة انتقال التذكرة المحلولة (بقت `reopened` أو `archived`) اتصلّحت، والمسرد فيه الحالات الجديدة.
- **صفحات:** قسم "الصفحات" جديد في README بكل المسارات (منها `/ticket-workload` و`/task-workload` و`/stalled-tasks` و`/components`)، ومعاه ملفات الراوتس اللي بيحمّلها `bootstrap/app.php`. اللي مالوش لينك في الواجهة دلوقتي: `/task-workload` و`/stalled-tasks` و`/components`؛ و`/ticket-workload` ليه زرار في قايمة التذاكر.
- **الـscheduler:** مهمة جديدة كل ساعة `EscalateOverdueTasks`، وحد مرفقات المهمة (10 ملفات و50MB إجمالي) في دليل التشغيل.
- **الملكية:** قايمة ملفات أمل وآية وكريمة ومنة في README من ملفات التسليم بتاعتهم.
- **قاعدة العرض:** ممنوع `{!! !!}` في أي view. الموضع الوحيد في الزيب ده `components/rich-text.blade.php` (نص منقّى)، و`RichTextFlowTest` بيتحقق إن مفيش view بيطبع الوصف من غير ترميز وإن `RichText::render(` مستخدم في `rich-text` و`rich-editor` بس. اتكتبت في README، ومفيش ملف view اتلمس.

مفيش حاجة من دي اتشغلت: الأرقام والقواعد كلها مقروءة من الكود.


## تحديث 11 ديسمبر (الجولة التانية): Git والحالة الحالية والنشر

- **ملفات جديدة:** `docs/git-workflow.md` و`.ar.md` (أوامر الحفظ والرفع على `main`)، و`docs/publishing-checklist.md` و`.ar.md` (قايمة النشر)، و`docs/handoff/salma-delivery-note.md`.
- **README بالنسختين:** Laravel 12 (`composer.json` بيطلب `^12.74` والـlock على 12.77.0)، وقسم "الحالة الحالية": 1325 اختبار و7782 assertion و42 incomplete و1 risky (أرقام الفريق)، وأمر التشغيل، والمجلدات اللي لازم تكون موجودة وإلا الاختبارات بتقف بـ"Please provide a valid cache path"، والوصول والصلاحيات، وبند بسمة في الملكية.
- **دليل التشغيل بالنسختين:** قسم 13 (النشر على جهاز جديد بالترتيب)، وصف Git في المتطلبات، وامتداد `intl`، وقرار PHPStan، وتأكيد هجاء `WorkMangment`.
- **`docs/status.md`:** كل السطور الثمانية اتحدّثت بالحالة الحقيقية من الكود وبأرقام الفريق (سكربت `apply-salma-status.ps1`).
- **اللي ما لقيتوش في الكود (محتاج تأكيد):**
  1. صاحب المشروع قال إن التسجيل بدعوة بس (D-2) وإن فيه طبقات نطاق للتذاكر والمهام والسبرنتات. في الكود: `Task::visibleTo` و`Sprint::visibleTo` موجودين، **لكن مفيش `Ticket::visibleTo`** (وتعليق `SearchService` بيقول كده)، و`routes/web.php` لسه بيسجّل `/register`. التوثيق كتب الحالة الفعلية وعلّم الفرق **⚠ Needs confirmation**.
  2. الاختبار الـrisky: الاسم المعروف عندي من تقرير الجودة القديم (`ComponentsGalleryConventionsTest`). ما أعرفش لو ده لسه هو نفسه.
  3. أول أدمن على سيرفر: مفيش أمر console بيعمله، والدليل بيقول إنه محتاج تأكيد.
- **اقتراحات لأصحاب الملفات (ما لمستهاش):** مجلد `storage/framework/views` محتاج ملف حجز `.gitignore` عشان Git يحمله؛ و`.gitignore` فيه 4 بنود بس (فيه مخلّفات في الجذر مش متجاهَلة)؛ و`composer.json` لسه `description` بتاعه فيه "Laravel 11" والاسم `blend/work-management`.


## الاسم: خلص في الكود (12 ديسمبر)

الاسم Mohsen Work Management، والتغيير خلص في الكود (متأكد من commit d0591b9):

- `composer.json`: `"name": "mohsen/work-management"` والـ`description` بالاسم الجديد وLaravel 12 (مفيش "Laravel 11").
- `app/Providers/AppServiceProvider.php`: `Paginator::defaultView('vendor.pagination.mmg')`.
- `database/seeders/*` وتلميح صفحة الدخول: دومين الحسابات التجريبية `workmangment.test` (مثلاً `admin@workmangment.test`) هو الدومين التجريبي المعتمد، مش بقايا. وهجاء قاعدة البيانات `WorkMangment` متأكد ومش بيتغيّر.
- `README.md` في الجذر اسمه Mohsen Work Management لكن محتواه قديم (تشغيل سريع على SQLite، 147 اختبار، Laravel 12.57، تسجيل مفتوح). ما اتلمسش (قاعدة الفريق)، ومحتاج قرار من المشرف.

قسم "بقايا التسمية" اتشال من README بالنسختين.

## لازم يتحدّث التوثيق لما حاجة من دي تتغير

| لو اتغير | حدّث |
|---|---|
| ربط مصدّري PDF وXLSX بمسارات (بسمة) | README قسم "ماذا يفعل النظام" ودليل التشغيل القسم 9 |
| أي migration أو جدول جديد | README (هيكل المشروع) لو ضاف مفهوم جديد |
| مسارات جديدة تتسجل في `bootstrap/app.php` | دليل التشغيل لو فيه جدول جديد أو أمر جديد |
| صفحة Components (كريمة) | README (قائمة المميزات) |
| `.env.example` أو سكربتات `package.json` | دليل التشغيل الأقسام 2 و3 و4 |
| تعديل نصوص `lang/ar` للمصطلحات | `docs/glossary.md` |
| `Ticket::visibleTo` اتسلّم (T-01 إلى T-04 عند أمل) | README قسم "الوصول والصلاحيات" و"الحالة الحالية"، و`docs/status.md`، و`docs/qa/qa-signoff.md`، و`docs/qa/incomplete-triage.md` |
| تشغيل جديد للاختبارات | README قسم "الحالة الحالية"، و`docs/status.md`، و`docs/qa/qa-signoff.md` و`docs/qa/incomplete-triage.md` |

## تحديث 12 ديسمبر 2026: الأساس commit d0591b9

توثيق بس. مفيش كود اتلمس وما اتشغّلش أي أمر عندي. اللي اتغيّر: `docs/status.md` (الأساس والتمانية سطور)، `docs/qa/qa-signoff.md`، `docs/qa/incomplete-triage.md`، ملفات `docs/handoff/` (هذا الملف و`qa` و`tickets` و`sprints` و`tasks` و`reports` و`components` و`main-account` و`wiring-and-upgrade` و`salma-delivery-note`)، و`docs/README.en.md` و`docs/README.ar.md`.

**الأرقام:** 1349 اختبار، صفر failures، 41 incomplete، صفر risky (أرقام الفريق). عدد الـassertions في التشغيل ده مش واصلني، فمش مكتوب في أي سطر حالي؛ الرقمين القديمين (7782 و8824) فضلوا في السجل التاريخي بس. تفصيل الـ41 = 39 خلية صلاحيات تذاكر + 2 رفع تذاكر هو استنتاج مني (42 القديمة ناقص اختبار D-2)، مش من خرج التشغيل: **pending**.

**اتأكدت منه من الكود (قراءة بس):**
1. D-2: مفيش `/register` في `routes/web.php` ولا `RegisterController` في المشروع، والاختبارات (`InviteOnlyRegistrationTest` و`OpenDecisionsTest` و`RouteProtectionTest` و`MassAssignmentTest`) بتتوقع 404. حساب العميل من `/admin/clients/create` (أدمن بس؛ `routes/client-accounts.php` متسجل في `bootstrap/app.php`)، وما لقيتش لينك له في الواجهة.
2. `Ticket::visibleTo` مش موجود (تعليق `SearchService` لسه بيقول كده). `Task::visibleTo` و`Sprint::visibleTo` موجودين و`SearchService` و`LookupService` و`OverviewService` بيستخدموهم. الجزء الخاص بالتذاكر في `OverviewService` من غير نطاق (مثلاً `Ticket::query()->overdue()->count()` في `summary()`).
3. الاسم: القسم اللي فوق. المستودع: مفيش `.ps1` ولا `.zip` ولا `.bak` ولا `_bak` ولا `_reference` ولا `.idea` ولا `.pdf`. `ext-intl` لسه مش في `composer.json`.

**اللي لسه pending:**
1. T-01 إلى T-04 (نطاق التذاكر، قيود العميل، مشاركة الرابط، المتابعة): أمل بتبنيهم دلوقتي. التوثيق ما بيقولش إن أي جزء منهم خلص.
2. إزاي بيتعمل حساب `team_member` و`project_manager`: صفحة `/users` فيها قايمة وتعديل بس ومالقيتش شاشة إنشاء. محتاج تأكيد.
3. أول أدمن على سيرفر (مفيش أمر console).
4. ملفات برا قايمة التحديث دي لسه فيها صياغات 11 ديسمبر ولازم تتحدّث في دفعة جاية: `docs/operations-guide.md` و`.ar.md` (سطر "التسجيل في `/register` مفتوح")، و`docs/publishing-checklist.md` و`.ar.md` (الأرقام القديمة، و`.bak` و`_bak` و`_reference`، والاسم القديم، و`/register`، و`visibleTo`)، و`docs/git-workflow.md` و`.ar.md` (سطر `*.bak`)، و`docs/qa/security-review.md` و`test-plan.md` و`permission-target.md` و`permission-work-items.md` و`dependency-audit.md`، و`docs/upgrade/laravel-12.md` (الاسم القديم و"Laravel 11").

**التسليم:** zip بالملفات المتغيّرة في مساراتها، و`apply-salma-docs-2026-12-12.ps1` (`-DryRun` الأول؛ بيطابق كل تعديل مرة واحدة بالظبط وإلا ما بيكتبش حاجة، وidempotent).

## التسليم

- الزيب: `docs/` بس (الملفات الجديدة اللي فوق).
- `docs/status.md` ملف موجود، فسطري وباقي السطور اتعدّلوا بسكربت PowerShell منفصل (`apply-salma-status.ps1`). وتعديلات الملفات الموجودة (README ودليل التشغيل وهذا الملف) في `apply-salma.ps1`، والاتنين بيطابقوا كل تعديل مرة واحدة وإلا ما بيكتبوش حاجة، ولو اتشغّلوا تاني ما بيعملوش حاجة (idempotent) وبيدعموا `-DryRun`.
- ماحدش لمس `routes/web.php` ولا `bootstrap/app.php` ولا `AppServiceProvider` ولا ملفات `lang`.
