# Handoff: السبرنتات (سهير)

> سجل تاريخي للّقطة الأصلية، مش تعليمات للنسخة الحالية. راجع [حالة المشروع](../status.md) قبل الاعتماد على تفاصيله.

آخر تحديث: 16 ديسمبر 2026 · لقطة `wm-2d63f72`. الملف ده بيوصف حالة الكود في اللقطة. المصدر: الكود، وبعده `docs/architecture.md` (القسم 2.7 والقسم 3: ترتيب الأقفال) و`docs/database.md`. النسخة القديمة (11 ديسمبر، 28 خلية صلاحيات، 81 incomplete) اتشالت.

## اللي في الكود

| البند | الحالة | المكان |
|---|---|---|
| سبرنت نشط واحد لكل فريق | موجود | فهرس فريد `sprints.active_team_id`، `SprintObserver::saving`، `SprintService::assertNoActiveSprint`، `ActiveSprintExistsException` |
| الرؤية | موجود | `Sprint::visibleTo` و`canBeSeenBy` و`resolveRouteBinding` في `SprintVisibility`: المدير والأدمن الكل، العضو فريقه وما أنشأه، العميل لا شيء. برا النطاق = 404 |
| الصلاحيات | موجود | `SprintPolicy`: `viewAny` لمن يشتغل (العميل 403)، `create` و`update` و`complete` للأدمن والمدير، `delete` للأدمن (مفيش route حذف) |
| تفعيل، إكمال، إلغاء | موجود | `SprintService::activate/complete/cancel` بقفل صف السبرنت. `complete` بتاخد `CompleteSprintMode` (`next_sprint` أو `backlog`) |
| المسودات | موجود | مش بتتنقل ومش بتتحسب غير منتهية؛ `cancel` بيرجّع غير المنتهي غير المسودة للـBacklog |
| نسبة التقدم | موجود | `SprintService::progress` و`excludedFromProgress` (Draft وCancelled بيظهروا ومش بيتحسبوا) |
| نقل الـBacklog لسبرنت | موجود | `BacklogService::moveToSprint`: نفس الفريق بس، مهمة غريبة تلغي النقل كله (`TeamMismatchException`) |
| البحث والـlookup والملخص | موجود | `SearchService` و`LookupService::openSprints(User $viewer)` و`OverviewService` بـ`Sprint::visibleTo` |
| المتوقفة | موجود | `SprintService::blockedTasks`، `/stalled-tasks`، `TaskService::moveStalled` |
| أمثلة حقول الفورم | موجود | `SprintFieldExamples` بتتقرا من `StoreSprintRequest::rules()` و`SprintFormExamplesTest` |
| اسم السبرنت | موجود | فهرس فريد `(team_id, name)` وقاعدة `StoreSprintRequest` |

اختبارات المنطقة: `SprintScopeTest` و`SprintPolicyTest` و`SprintTest` و`SprintUpdateRulesTest` و`SprintProgressTest` و`SprintProgressRulesTest` و`SprintRequestRulesTest` و`SprintFormExamplesTest` و`SearchSprintsTest` و`BacklogTest`، وفي `Qa/ConcurrencyTest` ثلاثة اختبارات تفعيل (محتاجة MySQL حقيقي). **ما اتشغّلتش على اللقطة دي**؛ آخر تشغيل كامل مسجّل على `386e3ac`: 1577 اختبار، 10342 assertion، صفر failures (`suite-final.log`).

## المفتوح

- **K-3:** القايمة الجانبية (`layouts/app.blade.php`) بتعرض السبرنتات والـBacklog للعميل وبيحصل 403.
- **K-6:** `BacklogService::moveToSprint` بتقفل مهام الـBacklog ومش بتقفل السبرنت الوجهة، فنقل وإكمال نفس السبرنت مش متسلسلين. مقروء من الكود وما اتجرّبش، ومفيش اختبار تزامن بيغطيه.
- حذف سبرنت: مفيش route. لو اتضاف، الحذف soft مش بيشغّل `saving` فـ`active_team_id` يفضل شاغل مكان الفريق لو ما اتصفّرش معاه.
- المنشئ بيشوف سبرنته حتى من فريق تاني (قرار قابل للتراجع: سطر `created_by` في `scopeVisibleTo` و`canBeSeenBy`).
- التفعيل مش بيفحص التواريخ.
- `StatsService::sprints()` لسه موجودة ومالهاش مستدعي في اللقطة (ممكن تتشال).
