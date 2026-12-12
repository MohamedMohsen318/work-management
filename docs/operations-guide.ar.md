# دليل التشغيل

Mohsen Work Management: التشغيل المحلي على Windows، وتشغيل الاختبارات، ومخطط مختصر لخادم Linux مستقبلاً. النسخة الإنجليزية (الأصل): [operations-guide.md](operations-guide.md).

مكتوب من كود المشروع (`composer.json` و`phpunit.xml` و`config/*` و`routes/*` و`bootstrap/app.php` و`app/*` و`database/*`). **لم يُنفَّذ أي أمر في هذا الدليل**: النسخة التي استُخدمت ليس فيها مجلد `vendor/` ولم يتوفر خادم MySQL. ما لم يمكن تأكيده من الكود موسوم بعبارة **⚠ يحتاج تأكيد** ومجموع في [القسم 11](#11-يحتاج-تأكيد).

## 1. المتطلبات (Windows)

| الأداة | المطلوب | المصدر |
|---|---|---|
| PHP | 8.2 أو أحدث | `composer.json` ← `"php": "^8.2"` |
| Composer | الإصدار 2.x | — |
| MySQL | أي إصدار حديث من MySQL / MariaDB؛ الترميز `utf8mb4` والـ collation `utf8mb4_unicode_ci` | القيم الافتراضية في `config/database.php` |
| امتدادات PHP | من `composer.lock`: `ctype` و`dom` و`fileinfo` و`filter` و`gd` (لـ mPDF) و`hash` و`iconv` و`json` و`libxml` و`mbstring` و`openssl` و`pcre` و`session` و`tokenizer` و`xmlreader` و`zip` (لـ OpenSpout) و`zlib`؛ ومعها `pdo_mysql` لـ MySQL (غير مذكور في ملف lock) و`intl` الذي تستخدمه `Number::fileSize` لأحجام المرفقات ولا يعلنه `composer.json` بعد (بند الجودة S-13؛ **⚠ يحتاج تأكيد**) | `composer.lock` و`config/database.php` |
| Node.js وnpm | لازمان لبناء الواجهة الأمامية (القوالب تستخدم `@vite`)؛ و`package.json` لا يحدد إصدار Node | `package.json` (`vite ^5.4` و`tailwindcss ^3.4`) |
| Git | أي إصدار حديث، لاستنساخ المستودع ورفع التعديلات (انظر [سير العمل مع Git](git-workflow.ar.md)) | — |

بعد `composer install` افحص الامتدادات بالأمر:

```powershell
composer check-platform-reqs
```

يعرض كل امتداد تحتاجه الحزم المثبتة ويبيّن الناقص منها على جهازك. القائمة في الجدول أعلاه مقروءة من `composer.lock`. في نسخة PHP القياسية على Windows معظمها مدمج؛ والتي تُفعَّل عادة في `php.ini` هي `fileinfo` و`gd` و`mbstring` و`openssl` و`pdo_mysql` و`zip` (معرفة عامة بـ PHP، فاعتمد على الأمر قبل هذه الجملة).

## 2. الإعداد لأول مرة

من جذر المشروع في PowerShell:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
```

`.env.example` موجود في المشروع. و`composer.json` ينسخه إلى `.env` فقط عند `composer create-project`، لذلك بعد clone عادي انسخه بنفسك بالأمر أعلاه. **غيّر فيه شيئين:** السطر الفعال هو `DB_CONNECTION=sqlite` وكتلة MySQL (`DB_HOST` و`DB_PORT` و`DB_DATABASE=WorkMangment` و`DB_USERNAME` و`DB_PASSWORD`) معلّقة، فأزل التعليق عن كتلة MySQL وعلّق سطر SQLite أو احذفه. وهو يضبط أصلاً `APP_NAME="Mohsen Work Management"` و`APP_ENV=local` و`APP_DEBUG=true` و`LOG_STACK=daily` و`MAIL_MAILER=log`. القسم 3 يشرح كل مفتاح.

أنشئ قاعدة بيانات التطبيق (بالاسم الذي حدده مالك المشروع وبنفس الهجاء) وقاعدة الاختبارات:

```sql
CREATE DATABASE WorkMangment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE mohsen_test  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

الهجاء `WorkMangment` مكتوب هكذا بالضبط في `.env.example` (سطر `DB_DATABASE=WorkMangment` المعلّق). استخدم الهجاء نفسه في `.env` وفي أمر `CREATE DATABASE`، أو غيّر الثلاثة معاً. وقد أكّد مالك المشروع أن هذا الهجاء مقصود، فلا "تصحّحه".

عدّل `.env` (القسم 3) ثم:

```powershell
php artisan migrate
php artisan db:seed
```

`db:seed` للتطوير المحلي فقط (القسم 7). المتوقع: تنتهي كل الـ migrations بلا أخطاء ولا يطبع الـ seeders أي خطأ.

## 3. متغيرات البيئة التي يقرؤها الكود

القيم الافتراضية من `config/*.php`. ما لم يُذكر هنا يبقى على الافتراضي في Laravel.

| المفتاح | الافتراضي في الكود | ملاحظات |
|---|---|---|
| `APP_NAME` | `Laravel` | يظهر في عنوان الصفحة ويُستخدم في بادئة الجلسة والـ cache. اضبطه على `Mohsen Work Management`. |
| `APP_ENV` | `production` | استخدم `local` على جهاز المطور. |
| `APP_DEBUG` | `false` | `true` محلياً فقط. |
| `APP_URL` | `http://localhost` | |
| `APP_KEY` | — | يُنشأ بالأمر `php artisan key:generate`. |
| `APP_TIMEZONE` | `UTC` | تقرير الإنجاز يعرض الأوقات بتوقيت `Africa/Cairo` بغض النظر عن هذا المفتاح. |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | `ar` / `en` | اللغات المتاحة: `ar` و`en`. لغة المستخدم المحفوظة أولاً، ثم اختيار الجلسة، ثم `APP_LOCALE`. |
| `DB_CONNECTION` | **`sqlite`** | **اضبطه على `mysql`.** إذا غاب يحاول التطبيق استخدام SQLite بصمت. |
| `DB_HOST` و`DB_PORT` | `127.0.0.1` و`3306` | |
| `DB_DATABASE` | `laravel` | اضبطه على قاعدة التطبيق. |
| `DB_USERNAME` و`DB_PASSWORD` | `root` وفارغ | |
| `QUEUE_CONNECTION` | `database` | يحتاج عامل طابور شغالاً (القسم 5). |
| `SESSION_DRIVER` | `database` | يستخدم جدول `sessions`. |
| `CACHE_STORE` | `database` | يستخدم جدول `cache`؛ و`onOneServer()` في المجدوِل يعتمد على أقفال الـ cache. |
| `MAIL_MAILER` | `log` | يُكتب البريد في السجل حتى تضبط SMTP (`MAIL_HOST` و`MAIL_PORT` و`MAIL_USERNAME` و`MAIL_PASSWORD` و`MAIL_FROM_ADDRESS` و`MAIL_FROM_NAME`). |
| `LOG_CHANNEL` و`LOG_LEVEL` | `stack` و`debug` | قناة ثانية باسم `domain` تكتب في `storage/logs/domain-YYYY-MM-DD.log` (ملف يومي) (`LOG_DOMAIN_LEVEL` و`LOG_DOMAIN_DAYS`؛ الافتراضي `info` و30 يوماً). |

## 4. أصول الواجهة الأمامية

كل صفحة تحمّل `@vite(['resources/css/app.css', 'resources/js/app.js'])`، فلا بد من بناء CSS وJS (أو تشغيل خادم Vite) كي تظهر الصفحات صحيحة. السكربتات تستورد `alpinejs` و`lucide` و`@tiptap/core` و`@tiptap/starter-kit` و`@tiptap/extension-link` و`@tiptap/extension-underline` و`chart.js`، والـ CSS يستخدم توجيهات Tailwind.

```powershell
npm install
npm run dev      # خادم تطوير مع تحديث فوري
npm run build    # أصول الإنتاج
```

يعرّف `package.json` سكربتين فقط: `dev` (الأمر `vite`) و`build` (الأمر `vite build`). ويوجد بناء للمشروع في `public/build` (`manifest.json` و`assets/`)، لكن أعد البناء بعد أي تغيير تحت `resources/`. والصفحة تحمّل الخطوط من Google Fonts (`fonts.googleapis.com`) فيلزم اتصال بالإنترنت عند أول تحميل.

الاختبارات لا تحتاج أصولاً مبنية: `tests/TestCase.php` يستدعي `withoutVite()`.

## 5. تشغيل التطبيق

```powershell
php artisan serve
```

افتح `http://127.0.0.1:8000`. فحص الصحة متاح على `/up`.

عمليتان في الخلفية لازمتان للسلوك الكامل:

```powershell
php artisan queue:work
```

تنفّذ الأعمال المؤجلة: مستمع الإشعارات (`SendWorkItemNotifications`) وبريد الترحيب والمهام المجدولة. بدونها تبقى الإشعارات والرسائل في جدول `jobs`.

```powershell
php artisan schedule:work
```

يشغّل المجدوِل في المقدمة أثناء التطوير. تعريفه في `routes/console.php`:

| الموعد | ما يفعل |
|---|---|
| كل دقيقة (دون تداخل، وعلى خادم واحد) | `SendDueReminders` ← يرسل التذكيرات المستحقة |
| كل ساعة (دون تداخل، وعلى خادم واحد) | `EscalateOverdueTasks` ← يصعّد المهام المتأخرة (`TaskEscalationService`: المستوى 1 بعد يوم يُشعر المسؤولين ومنشئ المهمة؛ والمستوى 2 بعد 3 أيام يرفع الأولوية درجة واحدة حتى Critical ويُشعر مديري الفريق ومديري المشاريع) |
| يومياً 03:00 | `PruneReadNotifications` |
| يومياً | `queue:prune-failed --hours=168` |

على جهاز يجب أن يعمل دون إشراف، استخدم Windows Task Scheduler لتشغيل `php artisan schedule:run` كل دقيقة من مجلد المشروع.

## 6. الاختبارات والفحوصات

```powershell
php vendor\bin\phpunit
```

هذا هو الأمر المعتمد عند الفريق. أوامر مفيدة أخرى:

```powershell
php vendor\bin\phpunit --testsuite Unit
php vendor\bin\phpunit --testsuite Feature
php vendor\bin\phpunit --filter AchievementExportTest
composer test        # php artisan config:clear ثم vendor/bin/phpunit
composer lint        # vendor/bin/pint --test (فحص الأسلوب دون تعديل)
composer fix         # vendor/bin/pint (يعدّل الملفات حسب الأسلوب)
composer analyse     # vendor/bin/phpstan analyse --memory-limit=1G
composer check       # lint ثم analyse ثم test
```

ما يضبطه `phpunit.xml` للاختبارات: `APP_ENV=testing` و`APP_LOCALE=en` و**`DB_CONNECTION=mysql`** و**`DB_DATABASE=mohsen_test`** وجلسة وcache من نوع array و`QUEUE_CONNECTION=sync` و`MAIL_MAILER=array` و`BCRYPT_ROUNDS=4`. لا يضبط المضيف ولا المستخدم ولا كلمة المرور، فتأتي من `.env` (`DB_HOST` و`DB_USERNAME` و`DB_PASSWORD`).

قواعد قاعدة الاختبارات:

- أنشئ `mohsen_test` مرة واحدة (القسم 2). كل اختبارات Feature تقريباً تستخدم `RefreshDatabase` الذي يمسح القاعدة ويعيد بناءها. لا تعطها أبداً اسم قاعدة فيها بيانات حقيقية.
- شغّل `php artisan config:clear` إذا جعل config محفوظ الاختبارات تتجه إلى قاعدة خاطئة (الأمر `composer test` يفعلها عنك).
- تحتاج الاختبارات إلى وجود هذه المجلدات: `storage/framework/views` و`storage/framework/cache/data` و`storage/framework/sessions` و`storage/logs` و`bootstrap/cache`. Git لا يحتفظ بالمجلدات الفارغة، فقد تفتقد النسخة المستنسخة حديثاً `storage/framework/views` فيتوقف التشغيل برسالة **"Please provide a valid cache path"**. أنشئها بالأمر الوارد في القسم 13 الخطوة 4.

الأمر `composer analyse` لا يمكن تشغيله: لا يوجد في المستودع إعداد PHPStan (لا `phpstan.neon` ولا `phpstan.neon.dist`). وبقرار مالك المشروع لا تضف واحداً ولا تشغّل الأمر.

## 7. البيانات التجريبية

الأمر `php artisan db:seed` يشغّل `TeamSeeder` و`CategorySeeder` و`UserSeeder` و`SprintSeeder` و`TaskSeeder` و`TicketSeeder` و`NotificationSeeder`.

- ينشئ 16 مستخدماً تجريبياً. **كلمة مرور الجميع `password`** (`database/seeders/UserSeeder.php`).
- أمثلة للدخول: `admin@workmangment.test` (مدير نظام) و`pm@workmangment.test` (مدير مشروع) و`maria@workmangment.test` (عضو فريق) و`lama@workmangment.test` (جهة معنية). صفحة الدخول تعرض تلميح حساب المدير التجريبي.
- بريد الحسابات التجريبية ما زال بالنطاق القديم `workmangment.test`؛ تغييره خارج منطقة التوثيق.
- **لا تشغّل الـ seeders على خادم حقيقي أبداً.** فهي تنشئ حسابات مدير ومدير مشروع بكلمة مرور معروفة.

## 8. الملفات والمرفقات ومواضع البيانات

| ماذا | أين |
|---|---|
| مرفقات التذاكر والمهام | `storage/app/attachments` (قرص `attachments`، خاص) |
| سجل التطبيق | `storage/logs/` (و`domain-YYYY-MM-DD.log` لتحذيرات قواعد العمل) |
| الجلسات والـ cache والطابور والمهام الفاشلة | جداول MySQL: `sessions` و`cache` و`jobs` و`failed_jobs` |

- المرفقات لا تُقدَّم علناً؛ `AttachmentController` يفحص الصلاحية ثم يرسل الملف، لذلك **لا حاجة لـ `php artisan storage:link`** لها.
- حدود الرفع (`StoreAttachmentRequest` و`StoreTicketRequest`): 10 ملفات كحد أقصى في طلب الرفع، و50 ميجابايت للملف، والأنواع: `pdf, png, jpg, jpeg, gif, docx, doc, xlsx, csv, txt, zip, log`. وللمهمة حد تراكمي إضافي: 10 ملفات و50 ميجابايت إجمالاً لكل مهمة، الموجود مع الجديد (`TaskAttachmentGuard`).
- قيمتا `upload_max_filesize` و`post_max_size` في `php.ini` يجب ألا تقلا عن ذلك، وإلا فشل رفع الملفات الكبيرة قبل أن يراها Laravel.
- خذ نسخة احتياطية من قاعدة MySQL ومن `storage/app/attachments` معاً.

## 9. سلوكيات قد لا تتوقعها

- **التقارير:** تصدير التذاكر بصيغة CSV (`reports/tickets/export`، بترميز UTF-8 مع BOM ليفتح Excel العربية صحيحة) في `routes/web.php`. وتصدير PDF وXLSX في `routes/reports-export.php`: `reports/tickets/export/{pdf|xlsx}` (الراوت `reports.tickets.export.file`) و`reports/achievement/{user}/{pdf|xlsx}?days=7|30` (الراوت `reports.achievement.export`). الحدود: يُرفض تصدير التذاكر فوق 500 تذكرة لـ PDF وفوق 2000 لـ XLSX (`TicketExporter`)، ويُرفض تقرير الإنجاز فوق 2000 صف (`AchievementReport::MAX_ROWS`). كل تصدير يُسجَّل في جدول `report_exports`. إذا لم يُحمَّل `routes/reports-export.php` تختفي أزرار PDF وXLSX (القوالب تفحص `Route::has`).
- **ملفات المسارات:** يسجّل `bootstrap/app.php` الملفين `routes/web.php` و`routes/console.php`، ويحمّل في دالة `then` ثلاثة ملفات أخرى داخل مجموعة الـ middleware المسماة `web`: `routes/reports-export.php` و`routes/tasks.php` (وهو يحمّل أيضاً `routes/tasks/*.php` و`routes/tickets.php`، وذاك يحمّل `routes/tickets/*.php`) و`routes/components.php`. الملف الذي لا يُحمَّل تعطي صفحاته 404.
- **التسجيل** في `/register` مفتوح وينشئ `team_member`. أنشئ أول مدير بالـ seeders (محلياً) أو بضبط `users.role` إلى `admin` مباشرة في قاعدة البيانات.
- **روابط التذاكر العامة** (`/s/{token}`) أسرار بلا تسجيل دخول. ما تعرضه الصفحة بالضبط مذكور في [README](README.ar.md).
- **كلمات المرور:** 8 أحرف على الأقل خارج الإنتاج؛ وفي الإنتاج 10 أحرف على الأقل مع حروف كبيرة وصغيرة وأرقام وألا تكون ضمن كلمات مسرّبة معروفة (`AppServiceProvider`).

## 10. مشاكل شائعة على Windows

| العَرَض | السبب المحتمل | الحل |
|---|---|---|
| الصفحات بلا تنسيق أو خطأ عن Vite manifest | الأصول غير مبنية وVite لا يعمل | `npm run dev` أو `npm run build` (القسم 4) |
| `could not find driver` | `pdo_mysql` معطّل | احذف `;` من أول `extension=pdo_mysql` في `php.ini` وافتح طرفية جديدة |
| `SQLSTATE ... unable to open database file` | `DB_CONNECTION` غائب فاستُخدم SQLite | اضبط `DB_CONNECTION=mysql` في `.env` |
| `Access denied for user` أو `Unknown database` | قيم `DB_*` خاطئة أو القاعدة غير موجودة | أنشئ القاعدة (القسم 2) وصحّح `.env` ثم `php artisan config:clear` |
| الاختبارات تفشل بـ `Unknown database 'mohsen_test'` | قاعدة الاختبار غير موجودة | أنشئها (القسم 2) |
| الإشعارات أو الرسائل لا تصل | لا يوجد عامل طابور | `php artisan queue:work` |
| التذكيرات لا تُرسل | المجدوِل لا يعمل | `php artisan schedule:work` |
| تغييرات الإعداد لا تظهر | config محفوظ | `php artisan config:clear` |
| المنفذ 8000 مشغول | عملية أخرى تستخدمه | `php artisan serve --port=8001` |
| PowerShell يمنع السكربتات | سياسة التنفيذ | `Set-ExecutionPolicy -Scope CurrentUser RemoteSigned` |
| العربية تظهر `???` في ملف محفوظ | الملف ليس UTF-8 | احفظه UTF-8 واستخدم `-Encoding UTF8` في سكربتات PowerShell |

تصفير البيانات المحلية فقط (يحذف كل الجداول): `php artisan migrate:fresh --seed`. لا تشغّله أبداً على قاعدة مشتركة.

## 11. يحتاج تأكيد

هذه لم يمكن فحصها من الكود الموجود في النسخة:

1. الأمر `composer analyse` لا يمكن تشغيله لأن المستودع بلا إعداد PHPStan (لا `phpstan.neon` ولا `phpstan.neon.dist`). قرار مالك المشروع: لا تضف واحداً ولا تشغّل `composer analyse`.
2. الامتدادات التي يجب تفعيلها في `php.ini` تتوقف على نسخة PHP عندك؛ شغّل `composer check-platform-reqs` على جهازك.
3. النسخة بلا مجلد `vendor/` ولم يتوفر خادم MySQL، فلم يُنفَّذ أي أمر في هذا الدليل.
4. لا يوجد خادم Linux بعد، فالقسم 12 مخطط وليس إجراءً مجرَّباً.

## 12. خادم Linux (مخطط للمستقبل)

لا يوجد خادم منشور. الخطوات التالية مستنتجة من الكود ولم تُنفَّذ.

1. PHP 8.2 بنفس الامتدادات، وComposer، وMySQL، وخادم ويب (Nginx مع PHP-FPM أو Apache) جذر الوثائق فيه `public/`، وNode.js لبناء الأصول.
2. النشر: `composer install --no-dev --optimize-autoloader` ثم بناء الأصول (القسم 4) ثم `php artisan migrate --force`.
3. `.env`: `APP_ENV=production` و`APP_DEBUG=false` و`APP_URL` حقيقي و`DB_CONNECTION=mysql` ببيانات حقيقية وإعدادات SMTP حقيقية. لا تشغّل `db:seed`.
4. اجعل `storage/` و`bootstrap/cache/` قابلين للكتابة من مستخدم خادم الويب.
5. أبقِ `php artisan queue:work` شغالاً تحت مدير عمليات (مثل Supervisor) وأعد تشغيله بعد كل نشر (`php artisan queue:restart`).
6. أضف مهمة cron تشغّل `php artisan schedule:run` كل دقيقة.
7. اختيارياً بعد النشر: `php artisan config:cache` و`route:cache` و`view:cache`.
8. التراجع: أعد نشر الإصدار السابق واستعد النسخة الاحتياطية لقاعدة البيانات، وافحص `down()` في كل migration قبل الاعتماد على `migrate:rollback`.

## 13. النشر على جهاز جديد، بالترتيب

هذا المسار الكامل من جهاز فارغ إلى تطبيق يعمل. الخطوات 1 إلى 9 واحدة لجهاز المطوّر وللخادم؛ وتبيّن الملاحظات مواضع الاختلاف. وفي القسم 12 نقاط إضافية خاصة بالخادم. الخطوات مستنتجة من الكود ولم تُنفَّذ.

1. **ثبّت الأدوات.** Git وPHP 8.2 أو أحدث بالامتدادات الواردة في القسم 1 وComposer 2 وMySQL وNode.js مع npm. والدالة `Number::fileSize` (أحجام المرفقات) تحتاج أيضاً امتداد PHP باسم `intl`؛ ولا يعلنه `composer.json` بعد (بند الجودة S-13)، ففعّله وتحقق بـ`composer check-platform-reqs` (**⚠ يحتاج تأكيد**).
2. **احصل على الكود.** `git clone <repository-address> work-management` ثم `cd work-management` (انظر [سير العمل مع Git](git-workflow.ar.md)).
3. **ثبّت حزم PHP.** `composer install` (على الخادم: `composer install --no-dev --optimize-autoloader`).
4. **أنشئ المجلدات التي لا يحملها Git.** إغفال هذه الخطوة يعطي *Please provide a valid cache path*:

```powershell
New-Item -ItemType Directory -Force `
    storage\framework\views, storage\framework\cache\data, storage\framework\sessions, `
    storage\logs, bootstrap\cache | Out-Null
```

5. **أنشئ `.env` والمفتاح.** `Copy-Item .env.example .env` ثم `php artisan key:generate`.
6. **عدّل `.env`.** حوّل `DB_CONNECTION` إلى `mysql` وأزل التعليق عن كتلة MySQL (`DB_DATABASE=WorkMangment`، والهجاء صحيح)؛ واضبط `APP_URL` وإعدادات البريد. وعلى الخادم أيضاً `APP_ENV=production` و`APP_DEBUG=false`.
7. **أنشئ قاعدتي البيانات** (القسم 2): `WorkMangment`، و`mohsen_test` فقط على جهاز يشغّل الاختبارات.
8. **شغّل الـmigrations.** `php artisan migrate` (على الخادم: `php artisan migrate --force`).
9. **بيانات تجريبية على جهاز المطوّر فقط.** `php artisan db:seed`. ولا تفعلها أبداً على الخادم. الحسابات التجريبية هي الطريقة الوحيدة لتسجيل الدخول على قاعدة مطوّر جديدة؛ والكود لا يحوي أمر console ينشئ أول أدمن، فطريقة إنشاء أول أدمن حقيقي على الخادم **⚠ يحتاج تأكيد**.
10. **ابنِ الواجهة الأمامية.** `npm ci` (في المشروع `package-lock.json`) ثم `npm run build`. المجلد `public/build` موجود في المشروع؛ أعد البناء بعد أي تغيير تحت `resources/`.
11. **شغّل العمل الخلفي.** `php artisan queue:work` والـscheduler (`php artisan schedule:work` محلياً، أو cron كل دقيقة يشغّل `php artisan schedule:run` على الخادم). انظر القسم 5.
12. **افحص.** افتح التطبيق وسجّل الدخول. وعلى جهاز المطوّر شغّل `php vendor\bin\phpunit` (يجب أن ينتهي بصفر failures؛ انظر "الحالة الحالية" في README). وتفقّد `storage/logs/` بحثاً عن أخطاء جديدة.

الأمر `php artisan storage:link` غير مطلوب؛ فالمرفقات تُقدَّم عبر التطبيق (القسم 8). وقبل جعل المستودع عاماً راجع [قائمة النشر](publishing-checklist.ar.md).
