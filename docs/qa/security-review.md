# المراجعة الأمنية: Mohsen Work Management

المراجِعة: نور · آخر تحديث: 10 ديسمبر 2026
الأساس: **قراءة الكود** من زيب الفريق (routes، Policies، Requests، Controllers، خدمة رابط العميل، الرفع، التصدير). ما اتشغلش أي اختبار أو هجوم فعلي، ولا شفت إعدادات الإنتاج (`.env`، nginx/Apache، PHP).
كل بند: الخطورة، مكانه، إزاي يتكرر، الإصلاح المقترح، وصاحبه. أنا بقترح والتنفيذ لصاحب الملف.

الحالة: **مفتوح** · **قرار** (محتاج قرار منتج) · **مقبول** (قرار متعمد، الخطر موثق) · **متغطي** (اختبار بيثبّته)

## الملخص

| # | الخطورة | الموضوع | الحالة | صاحب |
|---|---|---|---|---|
| S-01 | High | تسجيل مفتوح + أي مسجّل يقرا كل التذاكر والمهام والمرفقات | **D-2 اتنفّذ: `/register` اتشال ويرد 404 (اتسلّم، مستني تشغيل phpunit عند الفريق). D-1 (نطاق القراءة) التنفيذ مفتوح** | المشرف (يطبّق D-2) + أمل وآية وسهير ومنة (النطاق) |
| S-02 | Medium | سقف الرفع: المهام اتقفلت (10 ملفات و50MB مجموع)، التذاكر لسه من غير حد تراكمي ولا إجمالي طلب | مفتوح للتذاكر | أمل |
| S-03 | Medium | رابط العميل: التوكن خام ومفيش تسجيل لإنشائه أو إلغائه | مقبول + مفتوح جزئيًا | أمل |
| S-04 | Medium | CSV formula injection في تصدير التقارير | **اتصلّح** (`CsvRow` + `CsvFormulaTest`) | منة |
| S-05 | Medium | `view-reports` مفتوحة لكل المسجّلين (حتى المشاهد) | **اتقرر (D-3)، التنفيذ مفتوح** | منة |
| S-06 | Low | تحميل المرفقات من غير `X-Content-Type-Options` | مفتوح | آية/أمل |
| S-07 | Low | مقارنة التوكن case-insensitive حسب collation (يتأكد) | يتأكد | أمل |
| S-08 | Low | صفحة العميل بتحمّل خطوط من Google | مفتوح | كريمة |
| S-09 | Low | `TaskStatus` من غير خريطة انتقالات (سلامة بيانات) | **اتصلّح** (`allowedTransitions` + `TaskStatusTransitionsTest`) | آية |
| S-10 | Low | تعليق `TicketPolicy` قديم (بيذكر `Gate::before`) | مفتوح | أمل |
| S-11 | Info | `phpunit.xml`: وسوم `<env>` من غير `force` | اقتراح | المشرف |
| S-12 | Info | أنواع ملفات مسموحة بتقدر تشيل ماكرو/أرشيف، ومفيش فحص فيروسات | مقبول | - |
| S-13 | Medium | امتداد PHP `intl` متطلب تشغيلي وغير مصرّح بيه: من غيره صفحة التذكرة 500 | مفتوح (اتحل على جهاز الفريق) | بسمة + المشرف |

اللي اتفحص وطلع سليم مكتوب في آخر الملف.

S-13 اتضاف 11 ديسمبر بعد ما الفريق شغّل الاختبارات وطلع المشكلة عندهم فعلاً (مش من قراءتي).

مسح النطاق (12 ديسمبر): بنود Q-01 إلى Q-11 (مهام وسبرنتات وإشعارات) وQT-01 إلى QT-11 (تذاكر، معلّقة على T-01) في قسم "مسح النطاق" تحت.

---

## S-01 · High · تسجيل مفتوح مع قراءة عامة لكل مسجّل (اتقرر، التنفيذ مفتوح)

**القرار (11 ديسمبر):** D-1 نطاق بالفريق والمشاركة وخارج النطاق 404، وD-2 تسجيل بدعوة بس وحساب العميل بيعمله الأدمن. البنود موزعة في `docs/qa/permission-work-items.md`، والاختبارات جاهزة في `PermissionMatrixTest` (incomplete لحد التسليم).

**فين:** `routes/web.php` (`/register` تحت `guest`)، `RegisterRequest`، `UserService::register`، و`TicketPolicy::view` و`TaskPolicy::view` و`SprintPolicy::view` و`AttachmentPolicy::view` (كلها `true` أو بتعتمد على `view` المفتوح).

**إزاي يتكرر:** أي حد يفتح `/register` ويعمل حساب. الحساب `team_member`، وبعد الدخول يقدر يفتح أي تذكرة أو مهمة (تفاصيل، عملاء، أوصاف، تعليقات داخلية، مرفقات بالتحميل)، ويعمل تذاكر وتعليقات. وكمان يختار أي `team_id` وقت التسجيل.

**الأثر:** بيانات العملاء والمرفقات متاحة لأي حد من الإنترنت. `UserService::register` بيمنع بس التصعيد (الدور دايمًا `team_member`)، وده سليم ومتغطي بـ`MassAssignmentTest`، لكن المشكلة في إن الدور الأدنى بيقرا كل حاجة.

**إصلاح مقترح (واحد منهم):** تسجيل بدعوة أو بموافقة أدمن (حساب `is_active=false` لحد الموافقة)؛ أو إغلاق `/register` في الإنتاج؛ أو تقييد `view` بالفريق/المشاركة.
**اختبار:** `OpenDecisionsTest::test_a_self_registered_account_has_limited_reach` (incomplete). `PermissionMatrixTest` بيثبّت إن القراءة مفتوحة لكل الأدوار النهاردة.

## S-02 · Medium · سقف الرفع

**فين:** `StoreAttachmentRequest`، `StoreTicketRequest`، `StoreTaskRequest` (`max:10` و`max:51200` لكل ملف).

**الوضع:** الحد على **الطلب الواحد وعلى الملف الواحد**. طلب واحد ممكن يوصل 10×50MB=500MB. ومفيش حد تراكمي: 10 ملفات مرة بعد مرة بلا نهاية. ومفيش rate limit على الرفع. ومع S-01 أي مسجّل يقدر يعمل تذاكر ويرفع عليها. وإعدادات `upload_max_filesize` و`post_max_size` و`client_max_body_size` مش متوثقة (الافتراضي أقل من 50MB، فالحد الفعلي في الإنتاج مجهول).

**الأثر:** امتلاء الـdisk (denial of service) وتكلفة تخزين.
**إصلاح مقترح:** قرار القاعدة (لكل ملف ولا إجمالي لكل عنصر) + سقف إجمالي للطلب + حد على المجموع لكل عنصر ولكل مستخدم + `throttle` على routes الرفع + توثيق إعدادات PHP والويب.
**اختبار:** `UploadLimitsTest` (الحدود الحالية متغطية، والتراكمي وسقف الطلب incomplete ومكتوب جسمهم).

## S-03 · Medium · رابط العميل: التوكن خام

**قرار متعمد (زر النسخ بيرجّعه)، فالخطر مقبول بشروط.**

**اللي بيحمي فعلاً (متغطي):** 48 حرف عشوائي، unique index، `throttle:30,1` لكل زائر، ونفس رد 404 لغير الموجود/الملغي/المنتهي/المحذوف، whitelist صريحة للحقول، `noindex` و`no-store` و`no-referrer`، قراءة فقط (405 على الكتابة)، وكارت المشاركة مش ظاهر لغير المصرّح لهم. الاختبارات: `TicketShareTest` + `PublicTicketHardeningTest`.

**الخطر المتبقي:** أي تسريب للـDB أو الـbackups أو الـlogs أو لقطة شاشة بيدّي وصول مباشر. ومفيش أثر لمين أنشأ الرابط أو ألغاه (إنشاء/إلغاء الرابط مش في `activity_logs` بقرار الفريق، وده كمان بيصعّب التحقيق بعد حادثة).
**إصلاح مقترح:** تسجيل حدث إنشاء/تجديد/إلغاء (من غير التوكن نفسه)، وعدم كتابة التوكن في أي log أو رسالة خطأ، وتقصير العمر الافتراضي (اقتراح: تاريخ انتهاء افتراضي بدل "للأبد").
**ملاحظة:** الرابط بعد حذف التذكرة ثم استرجاعها بيرجع يشتغل لأن الحذف مبيمسحش التوكن (مثبّت بـ`test_a_restored_ticket_brings_its_old_link_back`). لو ده مش مقصود، `TicketService::delete` يمسح التوكن.

## S-04 · Medium · CSV formula injection

**فين:** `ReportController::exportTickets` (بيكتب `$t->title` وأسماء الفريق والفئة والمسؤولين بـ`fputcsv` زي ما هي).
**إزاي يتكرر:** تذكرة عنوانها `=HYPERLINK("https://evil.example","اضغط")` (أو اسم مستخدم بنفس الشكل، وده سهل مع S-01). الأدمن يصدّر CSV ويفتحه في Excel فتتنفذ الصيغة، وممكن تسرّب بيانات أو تفتح روابط.
**الأثر:** الـXLSX محمي (الخلايا typed)، الـCSV لأ.
**إصلاح مقترح:** أي خلية بتبدأ بـ`=` `+` `-` `@` أو tab/CR تتبدأ بـ`'`، من غير تغيير باقي الخلايا (الـbacklog بيمنع تغيير شكل الـCSV).
**اختبار:** `OpenDecisionsTest::test_the_csv_export_does_not_turn_titles_into_formulas` (incomplete، الجسم مكتوب في التعليق).

## S-05 · Medium · `view-reports` مفتوحة

`AppServiceProvider`: `Gate::define('view-reports', fn () => true)`. المشاهد والمسجّل الجديد يشوفوا التقارير وتصدير CSV لكل التذاكر. قرار عند منة. `PermissionMatrixTest` بيثبّت الوضع الحالي (كل الأدوار 200)؛ لو اتقيّدت غيّر `reports.*` في `PermissionActions`.

## S-06 · Low · تحميل المرفقات

`AttachmentService::download` بيستخدم `Storage::download` (فيه `Content-Disposition: attachment`، وده متغطي بالاختبار) لكن من غير `X-Content-Type-Options: nosniff`. الخطر ضعيف طالما `attachment`، لكن الإضافة رخيصة. وكمان أي مسجّل يقدر يحمّل (S-01).
**إصلاح:** إضافة header في `AttachmentController::show`.

## S-07 · Low · مقارنة التوكن (يتأكد)

`TicketShareService::findActive` بتعمل `where('share_token', $token)`، و`config/database.php` الـcollation الافتراضي `utf8mb4_unicode_ci` (case-insensitive). لو العمود عليه الـcollation ده، النسخة بحروف مختلفة الحالة من التوكن بتفتح نفس الصفحة. القوة لسه عالية جدًا (48 حرف ≈ 248 bit) فمش ثغرة، لكن مش دقيق إن التوكن case-sensitive.
**مش مكتوب له اختبار** عشان نتيجته بتعتمد على collation قاعدة بياناتكم. **إصلاح اختياري:** migration جديدة بـ`utf8mb4_bin` على العمود.

## S-08 · Low · خطوط خارجية في صفحة العميل

`resources/views/layouts/public.blade.php` بيحمّل خطوط من `fonts.googleapis.com`. أي عميل بيفتح الرابط بيبعت IP والـuser-agent لجوجل (الـReferrer مش بيتبعت). المقترح: استضافة الخطوط محليًا. (ملاحظة خصوصية مش اختراق.)

## S-09 · Low · `TaskStatus` من غير خريطة انتقالات

`tasks.update` بيقبل أي حالة من أي حالة (مكتملة ترجع "to do"، ملغية ترجع). التذاكر عندها `allowedTransitions` ومتغطية. سلامة بيانات وتقارير مش أمان مباشر. `OpenDecisionsTest::test_task_status_follows_a_transition_map` (incomplete).

## S-10 · Low · تعليق قديم

`TicketPolicy` فوق الكلاس بيقول "Admin passes everything (Gate::before)" لكن مفيش `Gate::before` (قرار متعمد في `AppServiceProvider`)، والأدمن بيعدّي من `canManageProjects()`. التعليق يضلل اللي يراجع الصلاحيات.

## S-11 · Info · `phpunit.xml`

وسوم `<env>` من غير `force="true"` فمتغيرات الـshell بتغلبها (مثلاً `DB_DATABASE`). الحارس (`EnvironmentGuard`) بيوقف التشغيل لو القاعدة مش `mohsen_test` أو `APP_ENV` مش `testing`، لكن `force="true"` على الثلاثة بيمنع المشكلة من الأصل. **مش هلمس الملف، تعديلك انت لو وافقت.**

## S-13 · Medium · `intl` متطلب تشغيلي (متأكد من الفريق)

**اللي حصل:** صفحة التذكرة رجعت **500** على جهاز الفريق لأن امتداد PHP `intl` كان ناقص. السبب: `Attachment::humanSize()` (`app/Models/Attachment.php`) بينادي `Illuminate\Support\Number::fileSize`، و`Number` في Laravel بيحتاج `intl` وبيرمي exception لو مش موجود. يعني **أي تذكرة أو مهمة عليها مرفق** بتوقّع الصفحة كلها، مش بس المرفق.

**ليه خطر:** `composer.json` بيطلب `php ^8.2` بس، من غير `ext-intl`، فـ`composer install` بينجح على سيرفر ناقصه والمشكلة بتظهر وقت التشغيل وعلى أول مستخدم. وكمان الاختبارات بتعدّي أو تقع حسب الجهاز اللي بتشتغل عليه، فمفيش حاجة بتحذّر قبل النشر.

**المطلوب (من غير كود دلوقتي):**
1. يتكتب في متطلبات النشر والترقية إن `intl` **إلزامي** على السيرفر، وكمان أي امتداد تاني مطلوب فعلاً. راجعوا على الأقل `fileinfo` (فحص نوع الملف وقت الرفع) و`pdo_mysql` و`mbstring`. (بسمة)
2. يتضاف `"ext-intl": "*"` في `require` في `composer.json` عشان التركيب على سيرفر ناقصه يفشل بدري. الملف مش بتاعي، فده للمشرف.
3. اقتراح لما نرجع للتيستات: اختبار صغير بيتأكد إن الامتدادات المطلوبة محمّلة (`extension_loaded`) ويفشل برسالة تسمّي الناقص، بدل 500 في صفحة.

**الخطورة:** Medium (انقطاع خدمة عند أول نشر غلط، مش تسريب بيانات).

## S-12 · Info · الملفات المسموحة

`docx` `doc` `xlsx` `zip` بتقدر تشيل ماكرو أو أرشيف خبيث، ومفيش فحص فيروسات. مقبول طالما الملفات بتتحمّل بس للفريق (متنزلة كـattachment من disk خاص). لو اتشاركت للعملاء مستقبلاً لازم فحص.

---

## Reports

مراجعة نطاق التقارير والتصدير · 12 ديسمبر 2026 · لقطة 63ebc78.
**الأساس:** قراءة الكود فقط (الـcontroller والـservices وroute التصدير والـviews والبحث). ما اتشغلش أي اختبار ولا قاعدة بيانات. `Ticket::visibleTo` مش موجودة (بند أمل)، فمفيش حاجة هنا مبنية على شكلها؛ كل بند بيقول فين لازم تتحط لما تنزل. `Task::visibleTo` و`Sprint::visibleTo` موجودتين وبتتحسب عليهم.

**الخلاصة:** صفحات التقارير الثلاث بتعتمد على `team_id` مش على `visibleTo`. النهاردة ده بيمنع العضو من أي صف أو رقم خارج فريقه في كل الاستعلامات اللي فحصتها، والتصدير للمديرين والأدمن بس. اللي لقيته: ثغرة تسريب أسماء، وحالة نادرة في تقرير السبرنت، وتصدير بيشمل المسودات، وتناقض في قاعدة "شغل زميلك"، وبند التذاكر المعلّق على أمل.

| # | الخطورة | الموضوع | فين | الحالة |
|---|---|---|---|---|
| R-01 | Medium | كل قراءة تذاكر في التقارير والتصدير والبحث من غير نطاق | `ReportService.php:156` وغيره | معلّق على `Ticket::visibleTo` |
| R-02 | Low | عضو من غير فريق بيشوف أسماء كل المستخدمين من غير فريق | `ReportController.php:124` | مفتوح |
| R-03 | Low | تقرير السبرنت بيعرض مهمة اتنقلت لفريق تاني | `ReportService.php:146`, `421-423`, `490` | مفتوح |
| R-04 | Low | تصدير التذاكر بيشمل المسودات، واستعلامه منسوخ مرتين | `ReportController.php:64`, `TicketExporter.php:31` | مفتوح |
| R-05 | قرار | شغل الزملاء ظاهر للعضو في فلتر المسؤول وجدول السبرنت، ومقفول في تقرير الإنجاز | `ReportController.php:24-36`, `ReportService.php:145` | محتاج قرار منة/نور |

### R-01 · Medium · قراءة التذاكر من غير نطاق (معلّق على أمل)

**فين (كل نقطة بتقرا `Ticket::query()` من غير `visibleTo`):**
- `app/Services/ReportService.php:156` (`base()`): كل أرقام تقرير التذاكر بتطلع من هنا: الـKPIs (`39-60`)، توزيع الحالات وشريحة Archived (`261`)، الـaging (`51`, `70`)، قايمة Needs attention (`291`)، الساعات (`179`)، أول إجراء (`200`)، الرسم (`244`)، والعدّادات والـbadges اللي فوق.
- `ReportService.php:216-218` (`mentionResponseMinutes`): بيحدد تذاكر الفريق بـ`Ticket::query()->where('team_id', ...)` مش بالنطاق.
- `ReportController.php:64` (CSV) و`TicketExporter.php:31` (PDF وXLSX).
- `SearchService.php:40` (تبويب التذاكر ورقم الإجمالي `80` ومجموعة العدّادات في صفحة البحث). ده الملف المشترك اللي حالة الفريق بتقول إنه مستني نفس الـscope.
- تقرير الإنجاز وشغل الموظف والعدّادات: `AchievementReportBuilder.php:99`, `EmployeeWork.php:55`, `AchievementCounts.php:51`. دول بالمسؤول، والمسؤول مشارك بتعريف T-01، فمش محتاجين تعديل غير تأكيد من أمل. `WeeklySummary.php:39-43` للأدمن بس، ومش محتاج.

**العضو بيشوف إيه ميشوفوش:**
- في صفحات التقارير النهاردة: ولا حاجة خارج فريقه، لأن `scopedFilters` بتفرض `team_id` على كل استعلام (`ReportController.php:110`).
- في البحث (`SearchService.php:40`): تذاكر كل الفرق (العنوان والفريق والحالة والأولوية) وإجماليها، وده نفس البند المفتوح S-01/A-1.
- بعد ما `visibleTo` تنزل: أي قاعدة أضيق من "الفريق كله" (مثلاً تذكرة مخفية داخل الفريق) هتتخطاها التقارير، لأنها مبنية على الفريق مش على القاعدة.

**الإصلاح:** `ReportService::tickets()` تاخد `$viewer` وتحط `->visibleTo($viewer)` في `base()` سطر 156 (نقطة واحدة تغطي كل أرقام التذاكر وقايمة الانتباه)، وسطر مماثل في `mentionResponseMinutes` وفي `TicketExporter::query` سطر 31 وفي `SearchService.php:40`.

### R-02 · Low · أسماء المستخدمين من غير فريق

**فين:** `app/Http/Controllers/ReportController.php:124`، قايمة "المسؤول" في تقرير التذاكر وتقرير المهام (تقرير السبرنت بيستبدلها بالمشاهد نفسه في `50-52`).
**السبب:** `$team = (int) $viewer->team_id` بتبقى `0` لعضو من غير فريق (سطر `117`)، و`(int) $u->team_id === 0` بتطابق كل مستخدم `team_id` بتاعه `null`.
**العضو بيشوف إيه:** عضو لسه من غير فريق (مثلاً حساب جديد مستني تعيين) بيشوف اسم كل مستخدم نشط من غير فريق، وغالباً دول الأدمن ومديرو المشاريع والعملاء، وصفحة المستخدمين نفسها للأدمن بس (`UserPolicy::viewAny`). الأرقام والصفوف فاضية زي القرار، الأسماء بس هي اللي بتتسرب.
**الإصلاح:** `$u->is($viewer) || ($team !== 0 && (int) $u->team_id === $team)`.
**اختبار مقترح:** في `ReportScopeTest`، عضو من غير فريق وفي النظام أدمن من غير فريق: `assertDontSee($admin->name)` في صفحتي التذاكر والمهام.

### R-03 · Low · تقرير السبرنت وتحويل المهمة لفريق تاني

**فين:** `ReportService.php:146` (`carry_over`)، و`421-423` (`sprintMetrics`: `carried` و`committed`)، و`490` (`teamDelivery`). التلات `Task::query()` بيفلتروا بـ`carried_over_from_sprint_id` بس، من غير فريق ولا `visibleTo`.
**إزاي يتكرر:** السبرنت بيتلغى أو بيتكمّل فالمهمة بترجع للـbacklog وعليها `carried_over_from_sprint_id` (`SprintService.php:110`, `148`). `TaskService.php:120` بيرفض تغيير الفريق بس لو المهمة جوا سبرنت، فالمهمة الراجعة للـbacklog تتنقل لفريق B والعلامة تفضل على سبرنت فريق A.
**العضو بيشوف إيه:** عضو فريق A بيفتح تقرير سبرنت A فيشوف مهمة فريق B: العنوان والأولوية واسم السبرنت اللي اتنقلت له وسبب الترحيل (`reports/sprints.blade.php:57`)، وأسماء مسؤوليها ونسب إنجازهم في جدول التسليم، وبتتحسب في `carried` و`committed`. اللينك بيرد 404 (route binding)، لكن البيانات اتعرضت قبله.
**الإصلاح:** `sprints()` تاخد `$viewer` و`->visibleTo($viewer)` على التلات `Task::query()` (`146`, `421-423`, `490`).
**اختبار مقترح:** سبرنت فريق A، مهمة اتحوّلت لفريق B بعد الترحيل، عضو A: `assertDontSee` لعنوانها.

### R-04 · Low · التصدير بيشمل المسودات، والاستعلام منسوخ

**فين:** `ReportController.php:64-69` (CSV) و`TicketExporter.php:31-36` (PDF وXLSX). مفيش فلتر على `status`.
**العضو بيشوف إيه:** مفيش، العضو والعميل 403 على الثلاثة (`ReportController.php:60-61`, `ReportExportController.php:26-27`). اللي بيشوف هو مدير المشروع والأدمن: التذاكر المسودة بتاعة غيرهم، وفي PDF وXLSX الوصف كامل (`TicketExporter.php:134`). `TicketPolicy::canSee` بتسمح للمدير يفتح أي مسودة، فمش خرق صلاحية، لكن:
- صفحة التقرير بتستبعد المسودة (`ReportService.php:157`) والـenum بيقول "private to its creator"، فالملف المصدَّر بيناقض الشاشة.
- الملف المصدَّر بيخرج برا النظام، فنطاق المسودة بيضيع معاه.
- التعليق في `TicketExporter.php:28` ("keep identical to exportTickets") معناه نسختين من نفس الشرط. لما `visibleTo` تنزل (R-01) واحدة منهم هتتنسي.
**الإصلاح:** `->where('status', '!=', TicketStatus::Draft->value)` في `TicketExporter::query`، و`exportTickets` تنادي `$exporter->query($f)` بدل ما تكرر الشروط (تتشال `64-69`).

### R-05 · قرار · شغل الزملاء ظاهر في أماكن ومقفول في غيرها

**فين:**
- `ReportController.php:24-36`: تقرير التذاكر والمهام بيقبلوا `assignee_id` من غير `viewAchievement`، والقايمة (`124`) فيها زملاء الفريق. ممكن كمان من الـURL بأي id، والنتيجة محصورة في فريق العضو.
- `ReportService.php:145` (`teamDelivery`، `488-506`): جدول التسليم في تقرير السبرنت فيه كل مسؤول (عدد ونسبة إنجاز ومحجوز) للعضو ومدير المشروع، حتى لو فلتر المسؤول مقفول عليهم (`ReportController.php:45`, `50-52`).
**العضو بيشوف إيه:** أرقام زميله (المُنشأ والمحلول ومعدّل الحل ومتوسط الساعات وتذاكره في قايمة Needs attention)، وده نفس اللي `UserPolicy::viewAchievement` (`41-44`) وصفحة شغل الموظف وتصدير الإنجاز بيمنعوه عن غير صاحبه والأدمن.
**ليه قرار:** القرار الحالي (T-05/M-1) هو "أرقام وصفوف وقوايم فلاتر الفريق"، فده مش خروج عن النطاق. التناقض بين قاعدتين مكتوبتين، والتقارير نفسها مش ثابتة (السبرنت مقفول والتذاكر والمهام مفتوحة).
**الإصلاح لو القرار "صاحب الشغل بس":** بعد `ReportController.php:101` سطر `abort_unless($f->assigneeId === null || $f->assigneeId === $viewer->id, 404);`، وقايمة `users` تبقى المشاهد وحده زي `50-52`، وصفوف `delivery` تتفلتر على المشاهد لغير الأدمن. لو القرار "الفريق كله مسموح"، يتكتب في `permission-target.md` إن `viewAchievement` خاص بتقرير الإنجاز وشغل الموظف بس.

### خارج منطقة التقارير (مش هلمسها، للعلم)
- `resources/views/layouts/app.blade.php:20-22`: لينكات التقارير ظاهرة للعميل وبيرد 403. إصلاح: لفّها بـ`@can('viewReports', \App\Models\User::class)` (ملف مشترك عند المشرف).
- `app/Services/TicketStatusCardsService.php:24`: كارت Archived بيعد كل التذاكر المؤرشفة لكل المستخدمين، نفس انتظار `visibleTo` (أمل).
- `app/Services/OverviewService.php:52`, `55`, `75`, `85`, `140`: التذاكر من غير نطاق وصاحب الملف لسه مش محدد (مذكور في `docs/status.md`).

### اللي فحصته وطلع سليم
- **البوابات:** `viewReports` على الصفحات الثلاث (`ReportController.php:94`)، و`exportReports` على CSV وPDF وXLSX، وتقرير الإنجاز بـ`viewReports` ثم `viewAchievement` (`ReportExportController.php:55-56`). العميل 403 في الكل.
- **فرض الفريق على العضو:** `scopedFilters` (`93-110`) بتفرض الفريق وبترفض فريق أو سبرنت أو سبرنت مقارنة تاني بـ404. كل استعلام في `ReportService` شايل الفريق: `base` سطر `158`، و`taskBase` سطر `304`، و`previous()` بيحافظ على `teamId` (`ReportFilters.php:53`)، و`backlogVsSprint` بيبني الفلاتر بالفريق (`365`)، والسبرنت الافتراضي والمقارنة والـvelocity بفريق السبرنت.
- **توزيع الحالات وشريحة Archived:** من `base()`، فالمسودة مستبعدة (`157`) والمؤرشف بيتعد داخل فريق العضو بس. العضو يقدر يفتح المؤرشفة بفلتر الحالة أصلاً، فمفيش تسريب. أرقام الـKPIs والـaging والـbadges كلها من نفس `base()` والـbadge اسم enum بس.
- **المهام:** `Task::visibleTo` للعضو = الفريق + اللي أنشأه أو اتسند له، والتقرير بالفريق بس، فهو أضيق منها ومش أوسع (ما عدا R-03). مسودات المهام بتتحسب (بند 14 في `docs/backlog.md`) لكنها جوا الفريق، فمش مسألة نطاق.
- **البحث جوا التقارير:** مفيش بحث نصي في الصفحات الثلاث (`ReportFilterRequest` مفيهاش `q`)، والفلاتر متحقق منها (أولوية enum، وids بـ`exists`). `status` نص حر بس بيأثر على قايمة Needs attention وحدها، ولـ`draft` و`archived` بيطلع فاضي. البحث الوحيد المتاح من صفحاتها هو الصندوق العلوي، وهو R-01.
- **التصدير:** XLSX بخلايا نصية (`StringCell`)، وCSV بـ`CsvRow` (S-04)، وPDF بـ`{{ }}` و`e()`، واسم الملف من id وتاريخ بس، فمفيش حقن صيغة ولا header. مستخدم معطّل مبيصدّرش لأن `reports-export.php` محمّل تحت `web` (`bootstrap/app.php:22-23`) و`EnsureUserIsActive` على الـgroup.
- **صفحة النشاط وشغل الموظف:** الأولى للأدمن (`viewActivityLog`) والتانية لصاحب الشغل أو الأدمن.

**اللي ما اتأكدش:** شكل `Ticket::visibleTo` لما تنزل (R-01 لازم يتراجع بعدها)، ونتيجة الاختبارات الفعلية.

---

## اللي اتفحص وطلع سليم (بالقراءة، ومعظمه متغطي باختبارات)

- كل route بيعدّل بيانات له policy أو gate أو دور (`RouteProtectionTest` بيقرا الجدول الحقيقي).
- لا تصعيد صلاحيات: التسجيل `team_member` ثابت، الأدمن ممنوع يعدّل نفسه، آخر أدمن محمي، البروفايل مبيغيّرش الدور/الحالة/الفريق/الإيميل (`MassAssignmentTest`).
- لا mass assignment في التذاكر والمهام والتعليقات والمرفقات (الحقول المحمية بتتجاهل).
- الإشعارات خاصة حتى عن الأدمن (`PermissionMatrixTest`).
- المستخدم المعطّل بيتطرد فورًا (`EnsureUserIsActive`) ومتغطي.
- الرفع: التخزين خاص وخارج `public/`، الاسم UUID من السيرفر، التحقق بالمحتوى (mimes)، مسار `../` مبيهربش.
- صفحة العميل: whitelist، قراءة فقط، وصف بيتنقّى وقت العرض (10 payloads)، العنوان بيتهرّب، حد محاولات لكل زائر.
- تسجيل الدخول: throttle 5 محاولات فاشلة في الدقيقة لكل إيميل+IP (`LoginRequest`).
- XSS في اسم العميل مغطى (تهريب في الصف والاقتراحات والفلتر).
- الفلاتر: مفيش حقن SQL (Eloquent/bindings)، وقيم `type` مقيّدة بقايمة.

## مسح النطاق (Scope sweep)

12 ديسمبر 2026 · لقطة d0591b9 · **قراءة كود بس**: ما اتشغلش phpunit ولا قاعدة بيانات، فكل رقم سطر من الملف نفسه.
**اللي اتمسح:** الـcontrollers، الـservices، كروت وعدّادات الصفحات، البحث، الإشعارات (والـlisteners والـjobs والإيميل)، أي نقطة JSON، وصفحة التذكرة العامة بالتوكن. **اللي اتسكّب برا:** التقارير والتصدير (قسم Reports فوق عند منة).
**التذاكر:** `Ticket::visibleTo` مش موجودة (T-01، أمل بتبنيها). فتذاكر الجولة دي في **قسم منفصل (QT)** وهو مجرد قايمة بأماكن القراءة اللي لازم تتفلتر لما الـscope تنزل، من غير ما أصمّم حوالينها.
**قاعدة المرجع:** `permission-target.md` قاعدة 2 (النطاق على الاستعلام مش على الصفحة، والإشعارات منها) وقاعدة 3 (خارج النطاق = 404).

**الخلاصة:** القوائم والعدّادات والبحث والـcards بتاعة المهام والسبرنتات **سليمة** (كلها عبر `visibleTo`)، وكل صفحات تفاصيل المهمة والسبرنت بترد 404 صح. التسريب الفعلي في **الإشعارات** (بتتخطى نطاق المهام وبتوصل لناس مالهمش حق: عملاء وفريق تاني)، ودالتين عدّادات ميتين من غير scope، وقايمة التذاكر الطويلة (QT).

### أ) مهام وسبرنتات وإشعارات

| # | الخطورة | الملف:السطر | بيسرّب إيه | الإصلاح (سطر) | صاحب مقترح |
|---|---|---|---|---|---|
| Q-01 | **High** | `NotificationController.php:43-44` (+ `51`) | صفحة تفاصيل الإشعار بتجيب المهمة بـ`Task::query()->find()` من غير `visibleTo` وغير `can('view')` (الـauthorize على الإشعار نفسه بس، سطر 38). بتعرض reference وعنوان وحالة وأولوية وفريق ومسؤولين وdue (`notifications/show.blade.php:35-40`) وآخر 6 أنشطة بالـcauser وexcerpt التعليق (`:48-50`). لأي حد عنده إشعار عن مهمة مش بتظهرله: عميل، عضو فريق تاني، أو واحد اتشال منها. نفس السطر 43 بيفتح مسودة تذكرة لغير صاحبها (QT-10) | بعد الـ`match`: `$subject = $subject !== null && $request->user()->can('view', $subject) ? $subject : null;` (و`show()` تاخد `Request $request`) | مشترك، مفيش صاحب للإشعارات: المشرف يحدد |
| Q-02 | Medium | `CommentService.php:61-64` | الـ@mention بيجيب أي مستخدم نشط بالـusername من غير ما يتحقق إنه يشوف العنصر. بيوصله إشعار وإيميل (لو `notify_by_email`) فيه `ref_title` ورابط (`SendWorkItemNotifications.php:51-68`, `147-156`): عنوان مهمة أو مسودة تذكرة لعميل أو فريق تاني | `->get()->filter(fn (User $u): bool => $u->can('view', $subject))` (ومرّر `$subject` لـ`mentionedUsers` سطر 25 و51، وهي public فالتوقيع بيتغير) | آية وأمل (خدمة مشتركة) |
| Q-03 | Medium | `StoreReminderRequest.php:24` (+ `ReminderService.php:39-45`, `75-81`) | المستلم أي مستخدم نشط (`exists:users` بس) والواجهة بتعرض الكل (`tasks/show.blade.php:103` من `LookupService::users()`). إشعار التذكير (`SendWorkItemNotifications.php:107-123`) وإشعار الموعد (`ReminderService.php:75-81`) فيهم `ref_title` ورابط لشخص مالوش حق | في `ReminderService::create` قبل الإنشاء: `$recipientIds` تتفلتر بـ`User::whereIn('id', $recipientIds)->get()->filter(fn (User $u) => $u->can('view', $remindable))` | آية وأمل |
| Q-04 | Medium | `SendWorkItemNotifications.php:127-130` | `handleSprintCompleted` بيبعت لكل مستخدم نشط في فريق السبرنت + الأدمن، وحساب العميل ممكن يبقى له `team_id` (`ClientAccountService.php:32`). العميل بياخد اسم السبرنت وهدفه (`ref_title` سطر 137) واسم اللي كمّله، إشعار وإيميل، وهو أصلاً 403 على السبرنتات (`SprintPolicy.php:11-14`) | سطر 128: زوّد `->where('role', '!=', UserRole::Stakeholder->value)` على الـquery | سهير |
| Q-05 | Medium | `StoreTaskRequest.php:41`, `UpdateTaskRequest.php:58` (+ `TaskService.php:303`) | `assignee_ids.*` بتقبل أي مستخدم نشط حتى العميل. العميل المسنود بياخد إشعار الإسناد وكل تغيير حالة وأولوية (`SendWorkItemNotifications.php:34-48`, `163-172`) وتصعيد التأخير (`TaskEscalationService.php:168-171`) بعنوان المهمة، ومعاه Q-01 يفتح تفاصيلها، وهو مش بيشوفها (`Task` visibleTo للعميل = صفر) | `Rule::exists('users', 'id')->where('is_active', true)->where('role', '!=', 'stakeholder')` في الـrequestين | آية |
| Q-06 | Medium (كامن) | `StatsService.php:52-63` (`tasks()`) و`:70` (`sprints()`) | عدّادات مهام وسبرنتات **كل الفرق** من غير `visibleTo`. مفيش caller دلوقتي (`TicketController.php:46` بينادي `tickets()` بس)، فالتسريب مش حاصل، لكن أي صفحة تنادي واحدة منهم تسرّب وجود شغل الفرق التانية. تعليق `TaskStatsService.php:11-13` نفسه بيقول كده | امسح `tasks()` و`sprints()` (البدائل: `TaskStatsService::for` و`SprintService::statusCounts`) | آية وسهير |
| Q-07 | Low | `AttachmentController.php:35-37` (→ `AttachmentPolicy.php:14`), `CommentController.php:32-34`, `LinkController.php:33-35` | الـbinding بتاع المرفق والتعليق والرابط من غير نطاق والرفض 403 مش 404. id تابع لمهمة مش بتشوفها بيرد 403 (بدل 404)، فبيأكد وجوده، والـids تسلسلية فبتتعدّ. بيخالف قاعدة 3 | نفس نمط `ChecklistItem.php:23-32`، أو في الـcontroller: `abort_unless($request->user()->can('view', $attachment->attachable), 404);` بدل `authorize('view')` (وبنفس الشكل لـ`commentable` و`linkable`) | آية وأمل |
| Q-08 | Low | `TaskService.php:294` + `StoreTaskRequest.php:36` | عضو يقدر يبعت أي `sprint_id` في **إنشاء** مهمة: id غير موجود = خطأ تحقق، موجود لفريق تاني = `team_mismatch`، موجود ومقفول = `sprint_closed` (`SprintService.php:290-296`). فبيسرّب وجود سبرنتات الفرق التانية وحالتها. (التعديل مقفول على المدير بـT-06 فمفيش oracle فيه) | `Sprint::query()->visibleTo($actor)->find($sprintId)` (مرّر `$actor` لـ`sprintFor`) عشان خارج النطاق يطلع `invalid_destination` زي غير الموجود | آية |
| Q-09 | Info | `SprintService.php:189-193` | `withCount` على `tasks` وcompleted وoverdue من غير `visibleTo`. مفيش تسريب النهارده لأن مهمة جوا سبرنت دايمًا من فريقه (`SprintService.php:294-296`, `TaskService.php:120-121`)، بس الرقم يتفرق عن القايمة لو سبرنت ظاهر لعضو بـ`created_by` من فريق تاني (مدير اتنقل أو نزل دوره) | `'tasks' => fn ($q) => $q->visibleTo($viewer)` وزيها في الاتنين التانيين | سهير |
| Q-10 | Info | `TaskInsightService.php:41,45-58`, `BacklogService.php:62-64`, `SprintService.php:245-247` | الـdefault `$viewer = null` معناه "كل المهام" من غير خطأ. كل الـcallers الحاليين بيمرّروا المستخدم (`TaskWorkloadController.php:19`, `Tasks/BacklogCard.php:18`, `Tasks/HealthCard.php:19`, `BacklogController.php:37`, `SprintController.php:61`, `OverviewService.php:119`) لكن caller جديد ناسي بيرجّع كل حاجة | شيل الـdefault (خلّي `$viewer` إلزامي) والـjobs اللي محتاجة الكل تنادي دالة اسمها صريح (`unscoped()`) | آية وسهير |
| Q-11 | Low (جانبية) | `LookupService.php:31` | `users()` بترجّع كل المستخدمين النشطين لأي دور، والعميل بياخدها في فلتر التذاكر (`TicketController.php:53`, `tickets/index.blade.php:46`) وصفحة التذكرة (`:90`). ده دليل موظفين مفتوح، ومخالف للبحث (`SearchService.php:67-68`) و`UserPolicy::viewAny` (أدمن بس) | `users(User $viewer)` ترجّع `collect()` لو `! $viewer->role->canWork()` | مشترك |

**ازاي Q-01 بيتفعّل (عشان يتكرر):** عميل أو عضو من فريق تاني. حد من الفريق يكتب `@username` في تعليق على مهمة (Q-02)، أو يعمل له تذكير (Q-03)، أو يسنده لها (Q-05). المستلم يفتح الإشعار فتظهر له المهمة وتايم لاين النشاط، مع إن `tasks.show` بيرد له 404. مفيش اختبار بيغطي ده: `NotificationTest.php:40-46` بيجرّب تذكرة بس، و`:56` الأدمن 403.

### ب) التذاكر: أماكن القراءة من غير نطاق (معلّقة على T-01)

مش بصمّم الـscope. القايمة دي هي اللي لازم تتفلتر لما `Ticket::visibleTo` تنزل، وكل بند بيقول إيه اللي بيتسرّب النهارده (لعضو من فريق تاني أو عميل).

| # | الملف:السطر | بيسرّب إيه | ملاحظة |
|---|---|---|---|
| QT-01 | `TicketController.php:37-42` | كل تذاكر كل الفرق (عنوان، فريق، مسؤولين، عدد المتابعين) لأي مسجّل حتى العميل | `viewer_id` بيحمي المسودات بس (`Ticket.php:180-181`) |
| QT-02 | `TicketController.php:80-84` (+ `113-134`: follow وremind) | أي تذكرة غير مسودة بتعليقاتها ومرفقاتها وسجل نشاطها. الـbinding من غير نطاق (`Ticket.php:51` اسم المفتاح بس) و`TicketPolicy.php:98-101` بيمنع المسودة بس. المرفقات بتورّث نفس القاعدة (`AttachmentPolicy.php:14`) | S-01/D-1 |
| QT-03 | `TicketController.php:46` → `StatsService.php:29-42` | عدّادات open وresolved وwaiting وoverdue لكل التذاكر. وسطر `30` و`42` (قيمة "الأسبوع اللي فات") **مش بيستبعدوا المسودات**، فنسبة التغيّر بتتأثر بمسودات غيرك | السطر `84` (`waitingAt`) كمان من غير فريق |
| QT-04 | `TicketController.php:47` → `TicketListService.php:24-29` | عدّادات تابات فني/عمليات لكل التذاكر (المسودات والأرشيف مستبعدة) | |
| QT-05 | `TicketController.php:48` + `tickets/_customer-field.blade.php:1` (متضمّن في `tickets/create.blade.php:12` و`tickets/show.blade.php:904`) → `TicketListService.php:51-61` | أسماء العملاء من **كل** التذاكر، منها **مسودات الناس التانية** (مفيش فلتر status ولا فريق) لحد 200 اسم. ده تسريب مسودات حاصل النهارده حتى قبل T-01 | قرار منفصل: يتفلتر بالمسودة حتى لو T-01 اتأخرت |
| QT-06 | `TicketController.php:49` → `TicketStatusCardsService.php:20-26` | عدّاد Archived لكل التذاكر (عدّاد المسودات بتاع المشاهد وحده، سليم) | مذكور عند منة |
| QT-07 | `TicketWorkloadController.php:18` → `TicketInsightService.php`: `43-55` (openCard)، `66-86` و`153-162` (health وlongStalled)، `94-128` (workload وunassigned) | أرقام الفتح والحرج والمتأخر وغير المسنود لكل الفرق، وجدول مسؤولين بأسمائهم وحمل كل واحد. الكروت `Tickets/OpenCard.php:18` و`HealthCard.php:19`. الصفحة `viewAny` = true للكل حتى العميل | |
| QT-08 | `OverviewService.php:52`, `55`, `75`, `85-86`, `140-141`, `101`, `103` (داخل `97-109`) | الداشبورد: open_tickets وoverdue، وقيم الأسبوع اللي فات (`75` و`85` بتشمل المسودات)، وتاب Needs attention للتذاكر (عنوان وفريق ومسؤولين)، وعدد تذاكر ومتابعات كل موظف في كارت الحمل | مذكور عند منة بالأرقام دي |
| QT-09 | `SearchService.php:40`, `46-47`, `80` | مجموعة التذاكر في البحث وإجماليها وإجمالي الصفحة. المسودة والأرشيف مستبعدين صح (`Ticket.php:182`) | |
| QT-10 | `NotificationController.php:43` | يفتح تذكرة (**ومسودة غيره**) لصاحب إشعار عنها، بتفاصيلها وتايم لاين | يتقفل مع Q-01 (`can('view')` بتمسك المسودة من دلوقتي) |
| QT-11 | `TicketShareService.php:61-64` | رابط تذكرة **اتأرشفت** لسه شغال (`findActive` مش بيبص على الحالة؛ الحذف هو اللي بيقفله). مش تسريب نطاق، سؤال لأمل: الأرشفة تلغي الرابط ولا لأ؟ | قرار |

### ج) صفحة التذكرة العامة بالتوكن

بتقرا التذكرة بالتوكن وبس (`TicketShareService.php:61-64`)، وده مقصود فمفيش scope يتطبق. اللي فحصته: رد 404 واحد لكل حالة (`PublicTicketController.php:20`)، whitelist صريحة (`TicketShareService.php:90-106`)، `throttle:30,1` على الـroute، رؤوس `noindex` و`no-store` و`no-referrer` (`:28-32`)، مفيش `{!! !!}` في `public/ticket.blade.php`، و`LogRequestContext.php:20-24` بيكتب request id وuser وIP بس (التوكن مش في لوج التطبيق؛ لوج الـweb server ما اتفحصش). مفيش بند جديد غير QT-11 فوق، والباقي عند S-03 وS-07 وS-08.

### د) اللي فحصته وطلع سليم في المسح ده

- **تفاصيل المهمة والسبرنت وبند الـchecklist:** الـbinding بـ`visibleTo` فبترد 404 (`TaskVisibility.php:23-32`, `SprintVisibility.php:18-27`, `ChecklistItem.php:23-32`).
- **قوائم وعدّادات المهام والسبرنتات:** `TaskService.php:40-48` و`97-106`، `TaskStatsService.php:22`، `BacklogController.php:26`، `BacklogService.php:64`، `SprintService.php:187`, `205-206`, `235`، `LookupService.php:37`، و`TaskInsightService` كله عبر `scoped()` (`57`) وجدول الحمل (`136`). الكروت `Tasks/BacklogCard.php:18` و`HealthCard.php:19` بـ`forViewer`.
- **الداشبورد (جزء المهام والسبرنت):** `OverviewService.php:53`, `55` (مهام), `80`, `88`, `102`, `115`, `119`, `143`, `147`.
- **البحث:** المهام والسبرنتات بـ`visibleTo` (`SearchService.php:41`, `59`)، والسبرنتات مقفولة على العميل بـ`viewAny` (`:58`)، والمستخدمين بـ`viewAny` (`:68`).
- **قراءات من غير نطاق بس بعد دور مدير/أدمن (بيشوفوا كل حاجة):** `BacklogController.php:50`, `StalledTaskController.php:34`, `BacklogService.php:31`, `SprintService.php:80`, `104`, `128`, `224`, `301`, `314`. و`completionPreview` (`SprintService.php:215-226`) بتتحسب لكل المشاهدين لكن مش بتتعرض إلا جوا `@can('complete')` (`sprints/show.blade.php:105`).
- **JSON:** مفيش `/api` ولا `JsonResource` ولا `fetch` أو axios. الـJSON الوحيد هو 422 لـ`BusinessRuleException` برسالة فقط (`bootstrap/app.php:56-57`).
- **الإشعارات نفسها:** كل قراءة على `$user->inAppNotifications()` (`NotificationService.php:31-63`) و`UserNotificationPolicy.php:13` لصاحب الإشعار وحده، وبادج الجرس من `NavigationComposer.php:21-23` بتاع المستخدم بس. الـsidebar مفيهوش أرقام بادج (`layouts/app.blade.php:14-25`).
- **الـjobs:** `TaskEscalationService.php` بتشتغل على كل المهام (من غير مستخدم، مقصود) وبتبعت للمسؤولين والمنشئ ومديري فريق المهمة بس (`166-180`)، و`SendWeeklyReport.php:29-33` أدمن بس.

### هـ) ما اتأكدش

- ما اتشغلتش اختبارات ولا قاعدة بيانات: سلوك `orWhereHas` جوا `withCount` (`OverviewService.php:102`) وجوا `toBase()` (`TaskInsightService.php:92`) على MySQL الحقيقي بيعتمد على `OverviewScopeTest` و`TaskVisibilityTest` عند الفريق.
- الـviews اتفحصت للأماكن اللي فوق بس، مش كل ملف blade.
- Q-02 إلى Q-05 بتفترض إن الإشعار المتبعت لشخص مالوش حق مش مقصود (قاعدة 2). لو الفريق قرّر إن "الـmention بيدّي حق رؤية العنوان"، يتكتب في `permission-target.md`، وQ-01 يفضل مطلوب في كل الأحوال.

## لسه ما اتفحصش (مش معناها سليم)

- إعدادات الإنتاج: `APP_DEBUG`، `SESSION_SECURE_COOKIE` و`same_site`، HTTPS، ورؤوس الأمان على صفحات الموظفين (CSP، `X-Frame-Options`، `nosniff`). مفيش حاجة منها في الكود.
- تدفق reset الباسورد وحماية إعادة الاستخدام.
- المحرر الغني (TipTap) من ناحية العميل، وبحث الوصف.
- أداء الصفحات تحت حمل (N+1)، والـqueue لو وقف الـworker.
- إعدادات PHP للرفع في الإنتاج.
