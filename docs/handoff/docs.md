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
2. **اسم قاعدة البيانات `WorkMangment`:** مكتوب بنفس الهجاء في `.env.example` (سطر `DB_DATABASE` معلّق). الدليل بيستخدمه زي ما هو، وصاحب المشروع لسه هيأكد الهجاء. لاحظوا إن `.env.example` شغّال على `DB_CONNECTION=sqlite` وكتلة MySQL معلّقة، والدليل بيقول يتبدلوا.
3. **`composer analyse`:** محتاج ملف إعداد PHPStan، ومالقيتوش في الزيب.
4. **ملفات الكود لكل منطقة:** `docs/team/README.md` مش بيذكرها. ملفات التسليم الموجودة دلوقتي: `components` و`docs` و`main-account` و`qa` و`reports` و`sprints` و`tasks` و`tickets`؛ والناقص `wiring-and-upgrade.md` (بسمة). كتبت الملكية الظاهرة من الكود وملفات التسليم، والقايمة الكاملة في ملف كل منطقة.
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


## بقايا الاسم القديم (Blend) في الكود

الاسم الجديد Mohsen Work Management، بس الزيب لسه فيه الاسم القديم في ملفات مش بتاعتي، فما غيّرتهاش:

- `composer.json`: `"name": "blend/work-management"` والـ`description`.
- `database/seeders/*`: مستخدمين تجريبيين بإيميلات `*@blend.test` (منهم `Admin Blend`) وأمثلة في `TicketSeeder`.
- `resources/views/auth/login.blade.php`: تلميح الحساب التجريبي `admin@blend.test`.
- `app/Providers/AppServiceProvider.php`: `Paginator::defaultView('vendor.pagination.blend')` (ملف ممنوع تعديله).

لو اتغيروا بعدين، دليل التشغيل لازم يتحدّث (القسم 7 عن الحسابات التجريبية، وقسم "بقايا التسمية" في README).

## لازم يتحدّث التوثيق لما حاجة من دي تتغير

| لو اتغير | حدّث |
|---|---|
| ربط مصدّري PDF وXLSX بمسارات (بسمة) | README قسم "ماذا يفعل النظام" ودليل التشغيل القسم 9 |
| أي migration أو جدول جديد | README (هيكل المشروع) لو ضاف مفهوم جديد |
| مسارات جديدة تتسجل في `bootstrap/app.php` | دليل التشغيل لو فيه جدول جديد أو أمر جديد |
| صفحة Components (كريمة) | README (قائمة المميزات) |
| `.env.example` أو سكربتات `package.json` | دليل التشغيل الأقسام 2 و3 و4 |
| تعديل نصوص `lang/ar` للمصطلحات | `docs/glossary.md` |

## التسليم

- الزيب: `docs/` بس (الملفات الجديدة اللي فوق).
- `docs/status.md` ملف موجود، فسطري اتعدّل بسكربت PowerShell منفصل (`apply-docs-sync-status.ps1`). وباقي تعديلات الملفات الموجودة (README ودليل التشغيل والمسرد وهذا الملف) في `apply-docs-sync.ps1`. السكربتين بيطابقوا كل تعديل مرة واحدة وإلا ما بيكتبوش حاجة.
- ماحدش لمس `routes/web.php` ولا `bootstrap/app.php` ولا `AppServiceProvider` ولا ملفات `lang`.
