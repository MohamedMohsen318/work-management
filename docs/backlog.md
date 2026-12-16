# Backlog

آخر تحديث: 16 ديسمبر 2026. البنود 1 إلى 14 مبنية؛ راجع [حالة المشروع](status.md) للنتائج ومصدرها.

## قواعد الشغل على أي بند
- المنطق في الـServices، والـControllers رفيعة، والعمليات الحساسة جوه `DB::transaction`.
- migration جديدة دايمًا؛ ممنوع تعديل migration اتنفّذت.
- استخدم الـEnums والـPolicies الموجودة. ممنوع `Gate::before`. ممنوع حزمة جديدة من غير سبب مكتوب.
- أي نص جديد بالعربي والإنجليزي (`lang/ar` و`lang/en`) والـRTL لازم يفضل شغال.
- ممنوع `{!! !!}` في الـviews. ولا تكتب أسماء components ولا directives جوه تعليقات Blade.
- كل بند يتسلم باختبارات، والتشغيل `php vendor/bin/phpunit` على قاعدة `mohsen_test` (MySQL). تفاصيل الأوامر في `CONTRIBUTING.md`.

## اللي اتبنى

| # | البند | موجود في |
|---|---|---|
| 1 | عميل/شركة وتبويبات فنية/عمليات | `tickets.customer`، `TicketListService` |
| 2 | Draft وArchived للتذاكر | `TicketStatus`، `TicketPolicy::publish/archive` |
| 3 | توزيع التذاكر وكارت الصحة | `TicketInsightService`، `/ticket-workload` |
| 4 | عداد الـDeadline | `components/tickets/countdown.blade.php`، `TicketCountdownTest` |
| 5 | Draft للمهام وتوزيعها وكارت الصحة | `DraftTaskTest`، `TaskInsightService`، `/task-workload` |
| 6 | نقل المتوقفة | `TaskService::moveStalled`، `StalledTaskController` |
| 7 | أمثلة حقول فورم السبرنت | `SprintFieldExamples`، `SprintFormExamplesTest` |
| 8 | فلتر المسؤول في تقرير السبرنت | `ReportFilters` و`SprintReport` |
| 9 | إنجاز الموظفين | `EmployeeWork`، `EmployeeWorkController` |
| 10 | شغل كل موظف في البروفايل | `EmployeeWorkController` |
| 11 | سجل التغييرات المركزي | `ActivityLogController`، `/activity` |
| 12 | تصدير PDF وXLSX | `ReportExportController` (mpdf وopenspout) |
| 13 | البحث يشمل السبرنتات | `SearchService`، `SearchSprintsTest` |
| 14 | Draft في الـOverview والتقارير | `OverviewService`، `TaskService`؛ قرار "Draft مستثنى" في `excludedFromProgress` |

## المفتوح

| # | البند | ملاحظة |
|---|---|---|
| K-2 | `notifications/show.blade.php` بيعرض الفريق والمسؤولين والنشاط للعميل | محتاج `viewInternal` |
| K-3 | القايمة الجانبية بتعرض مهام/Backlog/سبرنتات/تقارير للعميل | بيوصل لـ403 |
| K-4 | `SendWeeklyReport` موجود ومش في `routes/console.php` | قرار: جدولة أو حذف |
| K-5 | تعليق `.env.example` عن "docker-compose" والملف مش موجود | تعليق بس |
| S-13 | `ext-intl` مش في `composer.json` وبيستخدمه `Attachment::humanSize` | إضافة `ext-intl` |
| — | التصعيد التلقائي للتذاكر وكشف المتكررة | ما اتبنوش |
| — | `view-reports` مفتوحة للكل في `AuthorizationServiceProvider` | التقييد فعليًا في `ReportController::scopedFilters` |
| — | `StatsService::sprints()` بدون مستدعي | ممكن تتشال |
| — | لقطات الشاشة في README | تتصوّر بعد تشغيل التطبيق |

التفاصيل والأرقام: `docs/status.md`. نتايج التحقق القديمة (11 ديسمبر): `docs/archive/verification-report.md` (حالة قديمة، ما تتبعش).
