# Handoff – سهير (السبرنتات)

آخر تحديث: 11 ديسمبر 2026. المرجع: `wm-snapshot-1401.zip` (Laravel 12.77.0، 1295 اختبار، 81 incomplete). ما كتبتش migration. **ما اتشغّلش أي اختبار** (ولا `composer`)، وكل أرقام النتائج المتوقعة تحت توقع مش نتيجة.

> **تحديث 12 ديسمبر 2026 (سلمى، توثيق بس، متأكد من الكود في commit d0591b9):** من طلبات القسم 4 اتنفّذ: `SearchService` (المهام والسبرنتات بـ`visibleTo`)، و`LookupService::openSprints(User $viewer)` بـ`Sprint::visibleTo`، وكارت السبرنت النشط في `OverviewService` (انظر `docs/handoff/sprints-lookup-overview.md`). لسه زي ما هو: روابط الـBacklog والسبرنتات والتقارير ظاهرة للعميل في `layouts/app.blade.php` (القايمة الجانبية من غير شرط دور، وبتودّيه على 403). الباقي (`ReportController` وقايمة السبرنتات في الفلاتر، و`StatsService::sprints()`، وكارت السبرنت في `tasks/show`) ما اتراجعش في التحديث ده: **pending**. جزء التذاكر في `OverviewService` مستني `Ticket::visibleTo` (عند أمل).

## 1) الـ28 خلية
التريّاج (`docs/qa/incomplete-triage.md`) بيسند لي 28 خلية في الـmatrix. بعد قراءة الكود على snapshot 1401:

| الإجراء | الأدوار (الهدف) | اللي بيحقق الهدف | الحالة |
|---|---|---|---|
| `backlog.index` | `client`, `client_follower` → 403 | `BacklogController::index` بيعمل `authorize('viewAny', Task::class)` و`TaskPolicy::viewAny` بترجّع `role->canWork()` (تسليم آية). في `TaskVisibilityTest` سطر 201 اختبار صريح بيأكد 403 للعميل | **أخضرين أصلاً** (2). ما احتاجوش تعديل مني |
| `sprints.index` | `client`, `client_follower` → 403 | `SprintPolicy::viewAny` بقت `role->canWork()` | 2 |
| `sprints.show` | `follower`, `outsider`, `client`, `client_follower` → 404 | `Sprint::resolveRouteBinding` + `visibleTo` | 4 |
| `sprints.edit` / `update` / `activate` / `complete` / `cancel` | نفس الأربعة → 404 (لكل إجراء) | نفس الـroute binding: بيرجّع 404 قبل أي policy أو FormRequest | 20 |

**المجموع 28 = 26 جداد + 2 أخضرين أصلاً.** يعني الـincomplete المتوقع ينزل من 81 لـ55 (مش 53). ما فيش خلية محتاجة قرار منتج.

الخلايا اللي بتعدّي النهارده ولازم تفضل: المدير والأدمن بيشوفوا كل حاجة؛ عضو الفريق (`creator`/`assignee`/`teammate`) بيفتح السبرنت (200) ويتمنع من الإدارة بـ403 (الـpolicy ما اتغيّرتش: `update`/`complete`/`create` للمديرين بس)؛ `sprints.create/store` و`backlog.move` للمديرين بس (403 لغيرهم).

## 2) إيه اللي اتغيّر (نفس نمط المهام)
- **`Sprint::scopeVisibleTo`**: المدير والأدمن كل السبرنتات؛ العضو سبرنتات فريقه + اللي هو منشئها؛ العميل ولا واحد (`1 = 0`).
- **`Sprint::canBeSeenBy`**: نفس القاعدة لسبرنت محمّل (بتستخدمها `SprintPolicy::view`).
- **`Sprint::resolveRouteBinding`**: السبرنت خارج النطاق = 404 قبل الـpolicy والـFormRequest (زي `Task`). عشان كده ما اتعدّلش `UpdateSprintRequest` ولا `CompleteSprintRequest`.
- **`SprintPolicy::viewAny`** للعميل 403؛ `view` بتستخدم `canBeSeenBy`.
- **`SprintController`**: القايمة والعدّادات (`SprintService::statusCounts`) وفلتر الفرق وكارت "المهام المتعطلة" كلها بنفس النطاق، وتفاصيل السبرنت بتعرض المهام اللي الشخص يشوفها بس (`Task::visibleTo`).
- **`BacklogController` و`BacklogService::stats`**: العضو يشوف مهام `Task::visibleTo` بس (فريقه + اللي أنشأها أو متعيّن عليها)، والعدّادات بنفس القاعدة، وقايمة "انقل لسبرنت" للمديرين بس.

## 3) قرارين صغيرين خدتهم (مش محتاجين خلية، قابلين للتراجع)
1. **المنشئ بيشوف سبرنته** (`created_by`) حتى من فريق تاني، زي ما طلب نمط المهام. نص S-1 في `permission-work-items.md` بيقول "فريقه فقط". عملياً العضو مش بيعمل سبرنتات (للمديرين بس)، فالأثر الوحيد هو مدير اتنزّل لعضو. لو عايزينه "فريقه فقط": شيل سطر `created_by` من `scopeVisibleTo` و`canBeSeenBy` واختبارين (`test_a_sprint_a_member_created_stays_visible...` و`test_a_member_also_sees_a_sprint_they_created`).
2. **الـBacklog للعضو = `Task::visibleTo`** (أوسع شوية من "فريقه بس" في S-3) عشان يطابق قاعدة المهام.

## 4) طلبات لأصحاب ملفات مشتركة (ما لمستهمش)
`Sprint::visibleTo($user)` بقت جاهزة. الأماكن دي لسه بتقرا السبرنتات من غير نطاق:
| الملف | السطر | اللي ينقص |
|---|---|---|
| `Services/SearchService.php` | 58 | `Sprint::query()->visibleTo($actor)->filter(...)`: العميل خلاص مش بيشوف مجموعة السبرنتات (من `viewAny`)، بس العضو لسه بيلاقي سبرنتات فرق تانية في البحث. نفس الملاحظة على مجموعتي التذاكر والمهام لو لسه |
| `Services/LookupService.php` `openSprints()` | 35–37 | بتغذّي فورم المهام (`TaskController` ×3) و`StalledTaskController`: العضو بيشوف سبرنتات كل الفرق في القايمة. محتاجة `?User $viewer` أو استدعاء `->visibleTo()` من المستدعي (`TaskService` بيرفض سبرنت فريق تاني على أي حال) |
| `Services/OverviewService.php` | 115 | كارت السبرنت النشط في الملخص |
| `Http/Controllers/ReportController.php` | 95 + `ReportService` | قايمة السبرنتات في فلاتر التقارير (بند M-1 لمنة) |
| `Services/StatsService.php` `sprints()` | 68–73 | بقت من غير مستدعي بعد تعديلي، ممكن تتشال |
| `resources/views/layouts/app.blade.php` | 18–19 | روابط السبرنتات والـBacklog لسه ظاهرة للعميل (بتودّيه على 403) |
| `resources/views/tasks/show.blade.php` | كارت السبرنت | العضو المعيّن من فريق تاني بيشوف لينك سبرنت بيرجّع 404 |

## 5) الاختبارات
**جديدة:** `tests/Feature/SprintScopeTest.php` (15): قايمة وعدّادات وفلتر الفريق، كارت المتعطلة، فتح سبرنت الفريق/فريق تاني (404)، 404 الجهول = 404 غير الموجود، سبرنت أنشأه العضو، مهام صفحة السبرنت، العميل (403/404 + البحث)، الـBacklog (النطاق والعدّادات وأهداف النقل)، إدارة السبرنت (403 للفريق، 404 لفريق تاني والعميل، لكل الإجراءات الخمسة)، المديرين. `tests/Unit/SprintPolicyTest.php` (6): الـpolicy والـscope بدون داتابيز.

**قديمة اتغيّرت (لإن السلوك القديم ما بقاش هو المتفق عليه):**
- `SprintTest::test_team_members_and_stakeholders_cannot_manage_sprints`: كان بيدخل كل مستخدم بفريق عشوائي وبيتوقع 200 للقايمة و403 للإدارة. دلوقتي عضو فريق السبرنت 403، والعميل 403 على القايمة و404 على `complete`/`cancel`.
- `BacklogTest::test_backlog_lists_only_unfinished_unscheduled_tasks`: العضو بقى في نفس فريق المهام.
- `SearchSprintsTest::test_it_finds_sprints_by_name_or_team_name_and_counts_them`: بقى بيدخل كمدير مشروع (العميل مالوش سبرنتات في البحث).

## 6) اللي ما اتأكدش
- كل الاختبارات الجديدة والقديمة المعدّلة ما اتشغّلتش. المتوقع: الـ26 خلية تخضر والـincomplete 81 → 55، وما فيش fail جديد.
- افتراض: `SubstituteBindings` بتشتغل بعد `auth` (نفس ما بتعتمد عليه `Task`)، فـ`Auth::user()` موجود وقت الـbinding.
- افتراض: `when($viewer, ...)` على علاقة `tasks()` بيمرّر الـscope للـbuilder (نفس استخدام `TaskInsightService`).
- `composer lint` و`composer analyse` ما اتشغلوش.

## 7) خطوات التشغيل
1. فك الزيب على جذر المشروع (3 ملفات جديدة).
2. `powershell -ExecutionPolicy Bypass -File .\apply-soheir.ps1 -DryRun` وبعدها من غير `-DryRun`. بيعدّل 9 ملفات (20 تعديل)، وبيوقف قبل أي كتابة لو أي تعديل ما طابقش.
3. `powershell -ExecutionPolicy Bypass -File .\apply-soheir-status.ps1 -DryRun` وبعدها من غير `-DryRun`.
4. `php vendor\bin\phpunit --filter "SprintScopeTest|SprintPolicyTest|SprintTest|BacklogTest|SearchSprintsTest"` ثم `php vendor\bin\phpunit --group matrix` ثم الكل.

## 8) القواعد والأمثلة (من الدفعات اللي فاتت، لسه سارية)
- unique الاسم بيشمل المحذوف، والتاريخين `date_format:Y-m-d`، وفحص التداخل في الإنشاء والتعديل. الأمثلة المقبولة والمرفوضة: `SprintFormExamplesTest` و`SprintRequestRulesTest`.
- (ج) حذف soft لسبرنت نشط مش بيصفّر `active_team_id`، و(هـ) التفعيل مش بيفحص التواريخ: موثقين لحد ما يبقى فيه route حذف.
- أفكار مؤجلة: أمثلة فورم التعديل.
