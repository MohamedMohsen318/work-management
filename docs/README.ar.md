# Mohsen Work Management

الشعار: **M.M.G.** · الوصف المختصر: *إدارة العمل*

تطبيق Laravel 12 (واجهات Blade) لإدارة **التذاكر والمهام والسبرنتات** للفرق الفنية وفرق العمليات. فيه صفحة عامة يتابع منها العميل تذكرة واحدة عبر رابط، دون تسجيل دخول.

النسخة الإنجليزية (الأصل): [README.en.md](README.en.md). كل ما يلي مكتوب من كود المشروع، وما لم يمكن تأكيده من الكود موسوم بعبارة **⚠ يحتاج تأكيد**.

## نظرة سريعة

| | |
|---|---|
| الإطار | Laravel 12 (`composer.json` يشترط `^12.74`؛ و12.77.0 في `composer.lock`) |
| PHP | `^8.2` |
| قاعدة البيانات | MySQL (قرار الفريق). ملف `config/database.php` يرجع إلى SQLite إذا لم يُضبط `DB_CONNECTION`، فاضبطه صراحة. التفاصيل في [دليل التشغيل](operations-guide.ar.md) |
| الاختبارات | PHPUnit على قاعدة MySQL باسم `mohsen_test` |
| لغات الواجهة | العربية (الافتراضية، من اليمين لليسار) والإنجليزية |
| الواجهة الأمامية | Blade مع Alpine.js وأيقونات Lucide ومحرر TipTap وTailwind CSS، وتُبنى بـ Vite |
| PDF وExcel | `mpdf/mpdf` و`openspout/openspout` |
| تنقية HTML | `symfony/html-sanitizer` |

## ماذا يفعل النظام

- **التذاكر:** نوعان (فنية، عمليات)، أولوية، فريق، تصنيف، حقل نصي حر للعميل/الشركة، المسؤولون والمتابعون، التعليقات، المرفقات، الروابط، التذكيرات، سجل الحالات، والحل (النتيجة مع الملخص). يمكن أن تكون التذكرة **مسودة** (خاصة بمنشئها حتى تُنشر) أو **مؤرشفة** (تذكرة محلولة وُضعت جانباً ويمكن إعادتها إلى مفتوحة). مكوّن عدّاد الموعد النهائي يعرض الوقت المتبقي، وصفحة **توزيع التذاكر** (`/ticket-workload`) تعرض التذاكر المفتوحة وكارت الصحة وجدولاً لكل شخص.
- **المهام:** مع قائمة مهام فرعية (checklist) ومسؤولين وتعليقات ومرفقات وروابط وتذكيرات، وإجراء "إكمال". يمكن أن تكون المهمة **مسودة**، ولها **نقاط**، وتُصعَّد تلقائياً عند التأخر (مهمة مجدولة كل ساعة)، وتقبل 10 مرفقات و50 ميجابايت إجمالاً كحد أقصى. صفحة **توزيع المهام** (`/task-workload`) تعرض كارتي الـ Backlog والصحة وجدولاً لكل شخص؛ وصفحة **المهام المتوقفة** (`/stalled-tasks`) تعرض المهام المتوقفة داخل سبرنت، ويستطيع المدير أو مدير المشروع نقل المهمة إلى سبرنت آخر أو إرجاعها إلى الـ Backlog.
- **الـ Backlog والسبرنتات:** نقل المهام بين الـ Backlog والسبرنت (حتى 200 مهمة في المرة)، وتفعيل السبرنت أو إكماله أو إلغاؤه. للفريق الواحد سبرنت نشط واحد فقط (قيد فريد على `sprints.active_team_id`).
- **التقارير:** شاشات أداء التذاكر والمهام والسبرنتات؛ وتصدير التذاكر بصيغ CSV وPDF (حتى 500 تذكرة) وXLSX (حتى 2000)؛ وتقرير إنجاز لكل مستخدم بصيغتي PDF وXLSX لآخر 7 أو 30 يوماً.
- **الإشعارات:** إشعارات داخل النظام يُنشئها مستمع (listener) عبر الطابور، ورسالة ترحيب بالبريد عبر الطابور، وتذكيرات يرسلها المجدوِل (scheduler).
- **البحث** و**الملف الشخصي** (ومنه لغة المستخدم).
- **صفحة المستخدمون:** للمدير فقط.
- **معرض المكوّنات:** للمدير فقط (`/components`): مكوّنات Blade المشتركة الستة عشر مع كود الاستخدام والحالات الفارغة وبيانات تجريبية.
- **صفحة التذكرة العامة:** انظر القسم التالي.

### الأدوار

| الدور (`users.role`) | التسمية العربية (`lang/ar/enums.php`) | الصلاحية |
|---|---|---|
| `admin` | مدير النظام | كل شيء، ومنه صفحة المستخدمون |
| `project_manager` | مدير مشروع | العمل على العناصر، وإدارة الـ Backlog والسبرنتات |
| `team_member` | عضو فريق | إنشاء العناصر وتعديلها |
| `stakeholder` | جهة معنية (قراءة فقط) | قراءة فقط |

التسجيل العام مغلق (القرار D-2): لا يوجد مسار `/register` والمسار يجيب 404. ينشئ الأدمن حساب العميل (`stakeholder`) من `/admin/clients/create` (للأدمن فقط، ولم أجد رابطاً له في الواجهة). **⚠ يحتاج تأكيد:** كيف تُنشأ حسابات الأدوار الأخرى؛ فصفحة المستخدمين (`/users`) تعرض الحسابات وتعدّلها فقط، ولم أجد شاشة إنشاء لها في الكود.

### الحالات

| العنصر | القيم |
|---|---|
| حالة التذكرة | `open` مفتوحة، `in_progress` قيد التنفيذ، `waiting_for_operations` بانتظار العمليات، `waiting_for_customer_response` بانتظار رد العميل، `on_hold` معلّقة، `reopened` أُعيد فتحها، `resolved` تم الحل، ومعها `draft` مسودة و`archived` مؤرشفة |
| حالة المهمة | `draft` مسودة، `to_do` للتنفيذ، `in_progress` قيد التنفيذ، `ready_for_review` جاهزة للمراجعة، `blocked` متوقفة، `completed` مكتملة، `cancelled` ملغاة |
| حالة السبرنت | `planned` مخطط، `active` نشط، `completed` مكتمل، `cancelled` ملغى |
| الأولوية | `critical` حرجة، `high` عالية، `medium` متوسطة، `low` منخفضة |
| نتيجة الحل | `fixed` تم الإصلاح، `wont_fix` لن يتم الإصلاح، `duplicate` مكررة |

التذكرة التي تم حلها لا تنتقل إلا إلى `reopened` أو `archived`، والتذكرة `draft` أو `archived` لا تنتقل إلا إلى `open`. والحل يحفظ دائماً النتيجة والملخص (`TicketService::resolve()`). جدول الانتقالات الكامل في `TicketStatus::allowedTransitions()` داخل `app/Enums/TicketStatus.php`.

## الصفحات

| المسار | اسم الراوت | لمن |
|---|---|---|
| `/login` و`/forgot-password` و`/reset-password/{token}` | `login` و`password.request` و`password.reset` | الزوار |
| `/register` | لا يوجد (أُزيل بالقرار D-2) | يجيب 404 |
| `/s/{token}` | `public-ticket` | كل من معه الرابط |
| `/` | `overview` | المستخدمون المسجّلون |
| `/search` و`/profile` | `search` و`profile.edit` | المستخدمون المسجّلون |
| `/tickets` و`/tickets/create` و`/tickets/{ticket}` | `tickets.*` | المستخدمون المسجّلون |
| `/ticket-workload` | `tickets.workload` | المستخدمون المسجّلون (له زر في قائمة التذاكر) |
| `/tasks` و`/tasks/create` و`/tasks/{task}` | `tasks.*` | المستخدمون المسجّلون |
| `/task-workload` | `tasks.workload` | المستخدمون المسجّلون (لا رابط له في الواجهة بعد) |
| `/stalled-tasks` | `tasks.stalled.index` | المستخدمون المسجّلون للعرض؛ ونقل المهمة يحتاج مديراً أو مدير مشروع (`TaskPolicy::moveStalled`)؛ لا رابط له في الواجهة بعد |
| `/backlog` | `backlog.index` | المستخدمون المسجّلون |
| `/sprints` و`/sprints/create` و`/sprints/{sprint}` و`/sprints/{sprint}/edit` | `sprints.*` | المستخدمون المسجّلون |
| `/reports/tickets` و`/reports/tasks` و`/reports/sprints` | `reports.tickets` و`reports.tasks` و`reports.sprints` | المستخدمون المسجّلون |
| `/reports/tickets/export` | `reports.tickets.export` (CSV) | المستخدمون المسجّلون |
| `/reports/tickets/export/{pdf\|xlsx}` | `reports.tickets.export.file` | المستخدمون المسجّلون |
| `/reports/achievement/{user}/{pdf\|xlsx}` | `reports.achievement.export` | صاحب التقرير أو المدير (`UserPolicy::viewAchievement`) |
| `/notifications` | `notifications.index` | المستخدمون المسجّلون |
| `/users` | `users.index` | المدير فقط |
| `/admin/clients/create` | `admin.clients.create` و`admin.clients.store` | المدير فقط (لا رابط له في الواجهة بعد) |
| `/components` | `components.index` | المدير فقط (لا رابط له في الواجهة بعد) |
| `/up` | فحص الصحة | الجميع |

ملفات المسارات: يسجّل Laravel الملف `routes/web.php`، ويحمّل `bootstrap/app.php` أربعة ملفات أخرى داخل مجموعة الـ middleware المسماة `web`: `routes/reports-export.php` و`routes/tasks.php` (وهو يحمّل أيضاً `routes/tasks/*.php` و`routes/tickets.php`، وذاك يحمّل `routes/tickets/*.php`) و`routes/components.php` و`routes/client-accounts.php`. والمجدوِل في `routes/console.php`.

## صفحة التذكرة العامة

- الرابط: `GET /s/{token}`، اسم المسار `public-ticket`، بلا تسجيل دخول، مع `throttle:30,1`.
- الـ token مكوّن من 48 حرفاً ورقماً بالضبط، وليس رقم التذكرة المرجعي أبداً.
- للرابط تاريخ انتهاء اختياري (يصلح حتى نهاية ذلك اليوم) ولغة. الرابط المجهول أو الملغى أو المنتهي أو الخاص بتذكرة محذوفة يعطي نفس الخطأ 404.
- تعرض الصفحة قائمة ثابتة فقط: الرقم المرجعي، العنوان، الوصف، الحالة، الأولوية، تواريخ الإنشاء والتحديث والهدف، الحل (عند الحل) وتاريخ انتهاء الرابط. البيانات الداخلية (العميل، الفريق، التصنيف، الأشخاص، التعليقات، النشاط، المرفقات، الروابط، المهام، التذكيرات) لا تُرسل أبداً. المصدر: `TicketShareService::publicView()`.
- الاستجابة تحمل ترويسات `noindex` و`no-store` و`no-referrer`.
- تعامل مع الروابط كأسرار: من يملك الرابط يقرأ تلك التذكرة.

## الحالة الحالية

لقطة 12 ديسمبر 2026 (commit `d0591b9`). الأرقام من تشغيلات الفريق نفسه؛ ولم تشغّل منطقة التوثيق الاختبارات.

| | |
|---|---|
| Laravel | 12.77.0 (من `composer.lock`؛ و`composer.json` يشترط `^12.74`) |
| الاختبارات | 1349 اختباراً، صفر failures، و41 incomplete، وصفر risky. عدد الـ assertions في هذا التشغيل لم يصلني فلا يُذكر (**معلّق**) |
| Incomplete | عناصر مؤجلة لعمل التذاكر الذي لم يُبنَ بعد (T-01 إلى T-04 وحدود رفع ملفات التذاكر؛ انظر `docs/qa/incomplete-triage.md`) وليست فشلاً. هذا التوزيع مستنتج وليس من خرج التشغيل |
| Risky | لا شيء في آخر تشغيل |

شغّل كل الاختبارات من جذر المشروع:

```powershell
php vendor\bin\phpunit
```

تحتاج قاعدة MySQL باسم `mohsen_test` (انظر "تشغيل الاختبارات" أدناه) وهذه المجلدات، ويجب أن توجد قبل أول تشغيل:

```powershell
New-Item -ItemType Directory -Force `
    storage\framework\views, storage\framework\cache\data, storage\framework\sessions, `
    storage\logs, bootstrap\cache | Out-Null
```

Git لا يخزّن المجلدات الفارغة، والمجلد `storage/framework/views` فارغ في المشروع (لا يحوي ملف حجز)، فلا يوجد في أي نسخة مستنسخة حديثاً. وبدونه تتوقف كل صفحة تعرض Blade view برسالة **"Please provide a valid cache path"** وتفشل اختبارات HTTP. إنشاء المجلدات آمن حتى لو كُرّر.

### الوصول والصلاحيات

- **التسجيل مغلق** (القرار D-2، مبني): أُزيل مسارا `/register` وحُذف `RegisterController` والمسار يجيب 404. ينشئ الأدمن حساب العميل من `/admin/clients/create`. **⚠ يحتاج تأكيد:** كيف تُنشأ حسابات الأدوار الأخرى (انظر الأدوار).
- **طبقات النطاق.** `Task::visibleTo` و`Sprint::visibleTo` تطبّقان قاعدة واحدة على كل قائمة وعدّاد وبحث: الأدمن ومدير المشروع يرون كل شيء؛ وعضو الفريق يرى عناصر فريقه وما أنشأه (والمهام أيضاً ما أُسند إليه)؛ والعميل (stakeholder) لا يرى شيئاً. خارج النطاق تجيب الصفحة 404، ويحصل العميل على 403 في صفحات السبرنتات (`SprintPolicy`). وتستخدمهما `LookupService` و`OverviewService` و`SearchService` للمهام والسبرنتات؛ أما جزء التذاكر في `OverviewService` ومجموعة التذاكر في `SearchService` فبلا نطاق بعد.
- **التذاكر: لا طبقة نطاق بعد.** `TicketPolicy` تخفي المسودة عن الجميع عدا منشئها والأدمن ومدير المشروع، وهذا كل شيء. `Ticket::visibleTo` غير موجود (لم يُحفظ في أي commit). البنود T-01 إلى T-04 (نطاق التذاكر، قيود العميل، مشاركة الرابط، المتابعة) لم تُبنَ، وأمل تبنيها الآن (**معلّق**). إلى أن تصل، تبقى التذاكر ظاهرة لكل مستخدم مسجّل عدا المسودات.

## بدء سريع (Windows وPowerShell)

التفاصيل الكاملة وحل المشاكل وملاحظات Linux في [دليل التشغيل](operations-guide.ar.md). باختصار:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
# عدّل .env: DB_CONNECTION=mysql وقيم DB_*، ثم أنشئ قاعدة البيانات
php artisan migrate
php artisan db:seed        # بيانات تجريبية، للاستخدام المحلي فقط
php artisan serve
```

الصفحات تحمّل الأصول عبر `@vite`، فلا بد من بناء الواجهة الأمامية أو تشغيل Vite أيضاً (انظر دليل التشغيل).

## تشغيل الاختبارات

```powershell
php vendor\bin\phpunit
```

يوجّه `phpunit.xml` الاختبارات إلى قاعدة MySQL باسم `mohsen_test` (`DB_CONNECTION=mysql` و`DB_DATABASE=mohsen_test`). يجب أن تكون القاعدة موجودة، والاختبارات تمسح محتواها، فلا توجّهها أبداً إلى بيانات حقيقية.

## هيكل المشروع

| المسار | المحتوى |
|---|---|
| `app/Enums` | الأدوار والحالات والأولويات وقواعدها |
| `app/Http/Controllers` و`Requests` و`Middleware` | طبقة الويب (`EnsureRole` و`EnsureUserIsActive` و`SetLocale` و`LogRequestContext`) |
| `app/Services` | منطق العمل (مثل `TicketService` و`TaskService` و`SprintService` و`BacklogService` و`TicketShareService` و`AttachmentService` و`ReportService`) |
| `app/Services/Reports` | بيانات تقرير الإنجاز ومصدّرا PDF وXLSX |
| `app/Jobs` و`app/Listeners` و`app/Mail` | المهام المؤجلة، مستمع الإشعارات، بريد الترحيب |
| `database/migrations` و`seeders` و`factories` | المخطط والبيانات التجريبية |
| `lang/ar` و`lang/en` | كل نصوص الواجهة (المرجع في المصطلحات العربية هو `lang/ar`) |
| `resources/views` و`resources/js` و`resources/css` | واجهات Blade، سكربتات Alpine وTipTap والرسوم، ومدخل Tailwind |
| `routes/web.php` و`routes/*.php` و`routes/tasks/` و`routes/tickets/` | مسارات الويب، وملفات التحميل المسجّلة في `bootstrap/app.php`، والمجدوِل (في `console.php`) |
| `app/Support/ComponentsGallery` و`resources/views/components-gallery` | معرض المكوّنات للمدير |
| `tests/Feature` و`tests/Unit` | اختبارات PHPUnit |
| `docs` | التوثيق وحالة الفريق وملفات التسليم |

## الفريق: ثمانية مناطق

الجدول التالي منقول حرفياً من `docs/team/README.md`.

فريق Mohsen Work Management

ثمانية حسابات. كل واحد مسؤول عن منطقة، وممنوع حد يعدّل ملفات غيره.

المناطق

1. أمل - التذاكر - migrations تبدأ بـ 2026_12_11_10 - docs/handoff/tickets.md
2. آية - المهام - 2026_12_11_20 - docs/handoff/tasks.md
3. سهير - السبرنتات - 2026_12_11_30 - docs/handoff/sprints.md
4. منة - التقارير والتصدير - 2026_12_11_35 - docs/handoff/reports.md
5. كريمة - صفحة Components - 2026_12_11_50 - docs/handoff/components.md
6. نور - الاختبارات ومراجعة الأمان - 2026_12_11_60 - docs/handoff/qa.md
7. سلمى - الدوكيومنتيشن - بدون migrations - docs/handoff/docs.md
8. بسمة - التوصيلات والترقية - 2026_12_11_40 - docs/handoff/wiring-and-upgrade.md

القواعد

- ممنوع تلمس: routes/web.php، bootstrap/app.php، AppServiceProvider، ملفات lang المشتركة.
- ملف routes جديد: سلّمه للمشرف، وهو اللي يسجله في bootstrap/app.php بعد ما الملف يبقى موجود.
- تعديل على ملف موجود: سكربت PowerShell بيتأكد إن كل تعديل طابق مرة واحدة بالظبط، وإلا ميكتبش.
- ملفات جديدة: تتسلّم في zip.
- قبل أي وقوف: حدّث docs/handoff/<منطقتك>.md وحدّث سطرك في docs/status.md.
- قاعدة البيانات MySQL، والاختبارات بتتشاف بـ php vendor\bin\phpunit.

**ملفات الكود لكل منطقة:** ملف `docs/team/README.md` لا يذكر ملفات الكود لكل منطقة؛ وقائمة كل منطقة في ملف التسليم الخاص بها. في النسخة الآن ملفات التسليم: `components` و`docs` و`main-account` و`qa` و`reports` و`sprints` و`tasks` و`tickets` و`wiring-and-upgrade`. الملكية الظاهرة من الكود وملفات التسليم حالياً (والقائمة الكاملة في كل ملف):

- منة (التقارير): `app/Services/Reports/*` و`app/Http/Controllers/ReportExportController.php` و`routes/reports-export.php` واختبارات `tests/Feature/Reports/`. تصدير PDF وXLSX مربوط فعلاً: الملف `routes/reports-export.php` يُحمَّل من `bootstrap/app.php` ويخدم `reports/tickets/export/{pdf|xlsx}` (الراوت `reports.tickets.export.file`) و`reports/achievement/{user}/{pdf|xlsx}` (الراوت `reports.achievement.export`). وتصدير CSV في `reports/tickets/export` ما زال موجوداً. التفاصيل في `docs/handoff/reports.md`.
- أمل (التذاكر): `TicketInsightService` و`TicketWorkloadController` و`routes/tickets.php` مع `routes/tickets/` ومكوّنات `<x-tickets.*>` (كارت الصحة وكارت المفتوحة والعدّاد). التفاصيل في `docs/handoff/tickets.md`.
- آية (المهام): `TaskInsightService` و`TaskEscalationService` و`TaskAttachmentGuard` ومهمة `EscalateOverdueTasks` و`StalledTaskController` و`TaskWorkloadController` و`routes/tasks.php` مع `routes/tasks/` ومكوّنات `<x-tasks.*>` وملفا الـ migration `2026_12_11_200001` و`2026_12_11_200002`. التفاصيل في `docs/handoff/tasks.md`.
- كريمة (Components): `ComponentsGalleryController` و`routes/components.php` و`app/Support/ComponentsGallery/` و`resources/views/components-gallery/` و`lang/*/components_gallery.php`. التفاصيل في `docs/handoff/components.md`.
- سهير (السبرنتات) ونور (الاختبارات): انظر `docs/handoff/sprints.md` و`docs/handoff/qa.md`.
- سلمى (التوثيق): كل ما تحت `docs/` عدا ملفات التسليم الخاصة بالمناطق الأخرى.
- بسمة (التوصيلات والترقية): الترقية إلى Laravel 12 (`docs/upgrade/laravel-12.md`) ومراجعة ما يجب تسجيله في `bootstrap/app.php`. التفاصيل في `docs/handoff/wiring-and-upgrade.md`.

قاعدة العرض (من صاحب المشروع): ممنوع `{!! !!}` في أي view. وفي هذه النسخة الموضع الوحيد هو المكوّن المعتمد `components/rich-text.blade.php` الذي يطبع نصاً منقّى. واختبار `RichTextFlowTest` يتحقق ألّا يطبع أي view الوصف دون ترميز، وألّا يُستدعى `RichText::render(` إلا من `components/rich-editor.blade.php` و`components/rich-text.blade.php`؛ ويجب أن يبقى أخضر.

## مزيد من التوثيق

- [دليل التشغيل](operations-guide.ar.md) · [Operations guide](operations-guide.md)
- [سير العمل مع Git](git-workflow.ar.md) · [Git workflow](git-workflow.md)
- [قائمة النشر](publishing-checklist.ar.md) · [Publishing checklist](publishing-checklist.md)
- [المسرد](glossary.md)
- `docs/status.md` حالة الفريق، و`docs/backlog.md` الأعمال المفتوحة، و`docs/verification-report.md` آخر مراجعة، و`docs/qa/` مواد الجودة.

## الاسم

انتهى تغيير الاسم إلى Mohsen Work Management في الكود: `composer.json` باسم `mohsen/work-management`، وصفحة الترقيم `vendor.pagination.mmg`. الحسابات التجريبية على الدومين `workmangment.test` عن قصد، واسم قاعدة MySQL هو `WorkMangment` بهذا الهجاء عن قصد. ملف `README.md` في الجذر ما زال يصف حالة أقدم للمشروع (تشغيل سريع على SQLite وعدد اختبارات قديم وتسجيل مفتوح) وليس جزءاً من هذا التحديث.
