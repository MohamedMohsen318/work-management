# Mohsen Work Management

تذاكر ومهام وـ Backlog وسبرنتات لفرق التقنية والعمليات، مع تقارير أداء وإشعارات وأدوار وواجهة كاملة بالعربية والإنجليزية (تدعم RTL). يستطيع العميل متابعة تذكرة واحدة من رابط دون تسجيل دخول. الشعار: **M.M.G.**

النسخة الإنجليزية: [../README.md](../README.md). التوثيق مبني على اللقطة الأصلية مع مراجعة فرع `refactor/tasks` عند `2fd4251` وسجل تغييرات المهام والتقارير اللاحقة.

## لقطات الشاشة

لا توجد لقطات شاشة في المستودع بعد، لأن التطبيق لم يُشغَّل لالتقاطها. لإضافتها: شغّل بيانات التجربة (أدناه)، وادخل بحساب `admin@workmangment.test`، والتقط صفحة النظرة العامة وصفحة تذكرة وصفحة سبرنت وتقريرًا وصفحة التذكرة العامة (`/s/{token}`).

## التقنيات

من `composer.json` (النسخة المطلوبة ثم المقفولة في `composer.lock`):

| المكوّن | النسخة |
|---|---|
| PHP | `^8.2` (تشغيلات الاختبار المسجّلة على PHP 8.2.12) |
| Laravel | `^12.74`، المقفولة 12.77.0 |
| `mpdf/mpdf` (PDF) | `^8.3`، المقفولة v8.3.2 |
| `openspout/openspout` (XLSX) | `^4.28`، المقفولة v4.28.5 |
| `symfony/html-sanitizer` (النص المنسّق) | `^7.4`، المقفولة v7.4.25 |
| للتطوير: PHPUnit وPint | `^11.0` (11.5.58)، `^1.13` (v1.30.7) |
| الواجهة (`package.json`) | Vite `^5.4` وTailwind CSS `^3.4` وAlpine.js `^3.14` وChart.js `^4.4` وLucide `^0.441` وTipTap `^3.35` |

صفحات Blade تُرسم على الخادم، بلا API منفصل. لم تُجرَّب PHP 8.4.

## المتطلبات

- **PHP 8.2 أو أحدث** مع الامتدادات التي تطلبها الحزم المقفولة: `ctype` و`dom` و`fileinfo` و`filter` و`gd` (لـ mPDF) و`hash` و`iconv` و`json` و`libxml` و`mbstring` و`openssl` و`pcre` و`session` و`tokenizer` و`xmlreader` و`xmlwriter` و`zip` (لـ OpenSpout) و`zlib`؛ و`pdo_mysql`؛ و`intl` الذي تحتاجه `Number::fileSize` في Laravel لعرض أحجام المرفقات (`Attachment::humanSize`) ولم يُصرَّح به في `composer.json` بعد. شغّل `composer check-platform-reqs` على جهازك.
- **MySQL** بترميز utf8mb4 للتطبيق والاختبارات. `.env.example` مضبوط على MySQL.
- **Composer 2** و**Node.js مع npm** (لبناء الأصول).

## التثبيت

```bash
composer install
cp .env.example .env
php artisan key:generate
```

في Windows PowerShell: `Copy-Item .env.example .env`. يجب أن تكون المجلدات `storage/framework/views` و`storage/framework/cache/data` و`storage/framework/sessions` و`storage/logs` و`bootstrap/cache` موجودة؛ اللقطة فيها هذه المجلدات، أما النسخة المستنسخة حديثًا فقد لا تحتويها (الخطأ: "Please provide a valid cache path").

### البيئة

`.env.example` يشرح كل مفتاح. المفاتيح التي تُضبط:

| المفتاح | ملاحظات |
|---|---|
| `DB_CONNECTION` | `mysql` في المثال. اضبط `DB_HOST` و`DB_PORT` و`DB_DATABASE` و`DB_USERNAME` و`DB_PASSWORD` على بيئتك. |
| `DB_DATABASE` | الفريق يستخدم `WorkMangment` (الهجاء مقصود). |
| `APP_LOCALE` | `ar` أو `en` (الافتراضي `ar`)؛ لغة المستخدم المحفوظة تتقدم. |
| `SESSION_DRIVER` و`CACHE_STORE` و`QUEUE_CONNECTION` | `database` في المثال: لا حاجة لخدمة إضافية. |
| `MAIL_MAILER` | `log` يكتب البريد في `storage/logs`؛ اضبط SMTP للبريد الفعلي. |
| `DEMO_ACCOUNTS` و`DEMO_GUEST_ENABLED` | خياران مستقلان؛ اتركهما `false` إلا في بيئة عرض منفصلة. الأول يحتاج `DEMO_ACCOUNTS_PASSWORD`، وللزائر `DEMO_GUEST_PASSWORD`. |

### قاعدة البيانات والبيانات التجريبية

```bash
# MySQL: أنشئ القاعدتين أولًا
#   CREATE DATABASE WorkMangment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
#   CREATE DATABASE mohsen_test  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
php artisan migrate
php artisan db:seed     # local demo data only; set a private SEED_PASSWORD first
```

ينشئ `UserSeeder` 16 حسابًا تجريبيًا على نطاق `workmangment.test`. للتجربة محليًا مع إيقاف خياري العرض العام، اضبط `SEED_PASSWORD` خاصة في `.env` قبل تشغيل الـseed؛ لو لم تضبطها تُولَّد كلمات مرور عشوائية. حساب الأدمن لا يظهر ضمن حسابات العرض العام. لا تشغّل بيانات العرض التجريبي على قاعدة الإنتاج. المخطط: [database.md](database.md).

### الأصول والتشغيل

```bash
npm ci
npm run build           # أو: npm run dev
php artisan serve       # http://127.0.0.1:8000
php artisan queue:work  # الإشعارات والبريد
php artisan schedule:work   # التذكيرات والتصعيد والصيانة
```

## الاختبارات

```bash
php vendor/bin/phpunit
```

`phpunit.xml` يضبط `APP_ENV=testing` و`DB_DATABASE=mohsen_test`؛ و`tests/Support/EnvironmentGuard.php` يوقف التشغيل إن اختلف أحدهما لأن الاختبارات تمسح تلك القاعدة. المضيف والمستخدم وكلمة المرور تأتي من `.env`. الأمر `composer test` يمسح كاش الإعدادات أولًا. و`composer lint` يشغّل Pint (فحص الأسلوب دون تعديل). `composer analyse` يشغّل PHPStan/Larastan و`composer check` يشغّل lint وanalyse وtest.

سجّل مالك المشروع نجاح 1664 اختبارًا و10982 assertion يوم 16 ديسمبر 2026 قبل تسجيل تعديل التقارير (`6b1bab8`). يوجد إعداد GitHub Actions في `.github/workflows/ci.yml`، لكن هذه النتيجة من تشغيل محلي.

## النطاق

- **التذاكر.** عمل يُبلَّغ عنه من عميل أو لأجله: فنية أو عمليات، أولوية، واحد من 12 تصنيفًا، فريق، مسؤولون، متابعون، تعليقات مع `@mentions`، ملفات، روابط، تذكيرات، سجل حالات ونتيجة حل (النتيجة والملخص). قد تكون **مسودة** خاصة، أو **مؤرشفة** بعد الحل. يُحسب الوقت عند كل طرف (التقنية، العمليات، العميل) من سجل الحالات.
- **المهام.** عمل مخطّط بقائمة تحقق ونقاط ومسؤولين وملفات وروابط وتذكيرات. تتدرج الحالات من `draft` إلى `completed` أو `cancelled`. تُصعَّد المهام المتأخرة تلقائيًا، والمهمة المحظورة داخل سبرنت تظهر في صفحة المهام المتوقفة.
- **الـ Backlog.** مهام بلا سبرنت. ينقلها المدير إلى سبرنت من الفريق نفسه.
- **السبرنتات.** نافذة زمنية لفريق واحد. للفريق سبرنت نشط واحد فقط (يفرضه فهرس فريد). إكمال السبرنت ينقل المهام غير المنتهية إلى السبرنت التالي أو يعيدها إلى الـ Backlog.
- **التقارير.** صفحات أداء التذاكر والمهام والسبرنتات؛ تصدير التذاكر CSV وPDF (حتى 500 تذكرة) وXLSX (حتى 2000)؛ وتقرير إنجاز لكل شخص لمدة 7 أو 30 يومًا بصيغة PDF أو XLSX.
- **الإشعارات.** داخل النظام وبالبريد، عبر الطابور، بلغة المستلم؛ والتذكيرات يسلّمها المجدوِل.
- **صفحة التذكرة العامة.** `/s/{token}`: رمز من 48 حرفًا، انتهاء اختياري، بلا تسجيل دخول؛ تعرض قائمة ثابتة من الحقول (`TicketShareService::publicView`).
- **الإدارة.** صفحة المستخدمين (أدمن)، حسابات العملاء (أدمن)، سجل النشاط (أدمن)، معرض المكوّنات (أدمن).

## الأدوار

من `App\Enums\UserRole` والسياسات في `app/Policies` والـgates في `AuthorizationServiceProvider`. لا يوجد `Gate::before`: لا أحد يتجاوز السياسات، والإشعارات تبقى خاصة حتى على الأدمن.

| الصلاحية | `admin` | `project_manager` | `team_member` | `stakeholder` (عميل) |
|---|:--:|:--:|:--:|:--:|
| يرى التذاكر | الكل | الكل | فريقه، وما أنشأه أو أُسند إليه أو يتابعه | ما يتابعه فقط |
| يرى المهام والسبرنتات والـ Backlog | الكل | الكل | فريقه وما يخصه (المهام: وما أُسند إليه) | لا شيء (403) |
| ينشئ تذاكر ومهام ويعلّق | نعم | نعم | نعم | لا |
| يعدّل تذكرة أو مهمة | الكل | الكل | ما أنشأه أو أُسند إليه | لا |
| يحذف التذاكر والمهام | نعم | نعم | لا | لا |
| ينشئ السبرنت ويفعّله ويكمله ويلغيه؛ ينقل الـ Backlog؛ ينقل المهام المتوقفة | نعم | نعم | لا | لا |
| يشارك تذكرة مع عميل | نعم | نعم | إن كان مسؤولًا عنها | لا |
| صفحات التقارير | نعم | نعم | فريقه | لا شيء |
| تصدير التذاكر (CSV وPDF وXLSX) | نعم | نعم | لا | لا |
| تقرير الإنجاز | تقريره وتقرير أي شخص | تقريره | تقريره | لا شيء |
| المستخدمون وحسابات العملاء وسجل النشاط والمعرض | نعم | لا | لا | لا |
| حذف سبرنت | في السياسة فقط؛ لا يوجد مسار | لا | لا | لا |

لا يستطيع الأدمن تغيير دوره بنفسه، ولا يمكن إزالة آخر أدمن نشط. التسجيل مغلق: `/register` يرجع 404 (القرار D-2)؛ وينشئ الأدمن حساب العميل من `/admin/clients/create`. طريقة إنشاء حسابات الأدوار الأخرى **غير مؤكدة**: صفحة المستخدمين تعرض الحسابات وتعدّلها فقط، ولم تُوجد شاشة إنشاء. العنصر خارج نطاق الشخص يرجع 404 لا 403.

## البنية

```mermaid
flowchart LR
    R["routes/web.php + loaders<br/>(named routes)"] --> M["Middleware: SecurityHeaders, SetLocale,<br/>EnsureUserIsActive, EnsureNotGuest,<br/>LogRequestContext, EnsureRole"]
    M --> B["Route binding<br/>Ticket / Task / Sprint::visibleTo<br/>(out of scope = 404)"]
    B --> F["FormRequest<br/>StoreTicketRequest, StoreSprintRequest, ..."]
    F --> C["Controllers<br/>TicketController, TaskController,<br/>SprintController, BacklogController"]
    C --> P["Policies<br/>TicketPolicy, TaskPolicy, SprintPolicy,<br/>UserPolicy"]
    C --> S["Services<br/>TicketService, TaskService, SprintService,<br/>BacklogService, report classes"]
    S --> A["ActivityLogService<br/>+ TicketObserver, TaskObserver, SprintObserver"]
    S --> E["Events -> SendWorkItemNotifications<br/>-> NotificationService -> WorkItemNotification"]
    S --> D[("MySQL<br/>tickets, tasks, sprints, ...")]
    C --> V["Blade views + components<br/>lang/ar, lang/en"]
```

الملف: `bootstrap/app.php` و`app/Providers/AuthorizationServiceProvider.php`. دورة الطلب والتدفقات التسعة وترتيب أقفال السبرنت وطبقة العرض: [architecture.md](architecture.md) (بالإنجليزية).

## المشكلات المعروفة

من كود هذه اللقطة (التفاصيل والملفات في `architecture.md` القسم 5):

- **K-2 (N-01)** الملف `notifications/show.blade.php` يعرض الفريق والمسؤولين والنشاط لعميل يتابع التذكرة.
- **K-3** القائمة الجانبية تعرض المهام والـ Backlog والسبرنتات والتقارير للعميل، فيحصل على 403.
- **K-4** المهمة `SendWeeklyReport` غير مجدولة في `routes/console.php`.
- **K-5** الملف `.env.example` يذكر `docker-compose` غير موجود.
- الامتداد `ext-intl` غير مصرَّح به في `composer.json`.
- لم يُنفَّذ: فحص يدوي في المتصفح، وتشغيل على خادم حقيقي، و`composer check-platform-reqs`.

## التوثيق

| المستند | ما هو |
|---|---|
| [architecture.md](architecture.md) | دورة الطلب، التدفقات التسعة، ترتيب أقفال السبرنت، طبقة العرض |
| [database.md](database.md) | الجداول والعلاقات والفهارس الفريدة والـenums كأعمدة |
| [operations-guide.ar.md](operations-guide.ar.md) | إعداد Windows المحلي، البيئة، الطابور والمجدوِل، ملخص Linux |
| [git-workflow.ar.md](git-workflow.ar.md) و[../CONTRIBUTING.md](../CONTRIBUTING.md) و[../AGENTS.md](../AGENTS.md) | العمل على الكود |
| [publishing-checklist.ar.md](publishing-checklist.ar.md) و[repo-cleanup.md](repo-cleanup.md) | قبل جعل المستودع عامًا |
| [status.md](status.md) و[backlog.md](backlog.md) | الحالة الحالية والعمل المفتوح |
| [glossary.md](glossary.md) | مسرد المصطلحات |

تاريخية، محفوظة للمرجع ومدرجة للحذف في `docs/repo-cleanup.md`: `docs/handoff/` و`docs/qa/` و`docs/archive/` و`docs/closure-2026-12-15.md` و`docs/upgrade/`. إذا تعارضت مع الكود أو `architecture.md` أو `database.md` فهي المخطئة.

## الرخصة

MIT (`composer.json`).
