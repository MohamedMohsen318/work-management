# ملاحظة تسليم أمل: T-01 إلى T-04 (13 ديسمبر 2026)

الأساس: commit `cdfa71e`. **ما اتشغّلش أي اختبار ولا أمر PHP عندي، ولا سكربت PowerShell نفسه.** سكربت التطبيق اتراجع منطقه بمحاكاة بالبايثون على نفس الملفات (17 تعديل، كل واحد بيطابق مرة واحدة)، وفحص الأقواس على ملفات PHP بس، مش lint.

## التطبيق

1. فكّ الـzip في جذر المشروع (ملفات جديدة بس).
2. `.\apply-t01-t04.ps1 -DryRun` (بيتأكد من كل التعديلات ومش بيكتب حاجة، ويقف لو أي تعديل ما طابقش مرة واحدة بالظبط).
3. `.\apply-t01-t04.ps1`
4. `php vendor\bin\phpunit` عندك.

## اللي اتسلّم

- جديد: `TicketVisibility` (النطاق و404)، `TicketAttachmentGuard` و`TicketAttachmentLimitException` ورسايلهم بالعربي والإنجليزي، واختباران جداد: `TicketVisibilityTest` و`TicketAttachmentGuardTest`.
- معدّل: `Ticket` و`TicketPolicy` و`TicketController::index` (الصفوف بالنطاق)، وخمسة اختبارات قديمة لازم تتغيّر لأنها كانت بتفترض إن الكل يشوف كل حاجة (`TicketTest` مرتين، `TicketDraftArchiveTest` مرتين، `TicketShareTest`)، وملفا `docs/handoff/tickets.md` و`docs/status.md` (سطري).
- برا قايمة ملفاتي ومتعدّل: `database/factories/TicketFactory.php`، التذكرة بتتعمل في فريق المستخدم المسجّل لو فيه حد مسجّل. من غيره اختبارات كتير بتدخل بعضو وتنشئ تذكرة وتفتحها (منها `ReminderTest` و`NotificationTest` و`RichTextFlowTest` مش بتاعتي) هتقع 404. لو مش موافق، البديل تعديل اختبارات بتاعة مناطق تانية.
- `TicketService` و`TicketShareService` ما اتغيّروش: مفيهمش فحص أدوار أصلاً.
- الـguard مكتوب ومتغطّى باختبار مباشر لكنه **مش متوصّل** بالرفع (بند 3 تحت). وفي `UploadLimitsTest` الاختبارين الأصليين بيقولوا "خطأ تحقق على `files`" للـ11 ملف، لكن الـguard زي المهام بيرجّع رسالة خطأ في الجلسة، فهكتب الاختبارين بالسلوك ده لما البند يتوصّل.

## المتوقع من قراءة الكود (مش نتيجة تشغيل)

- الماتريكس: 32 خلية تعدّي (30 على routes `{ticket}` + خليتا `links.destroy` للغريب والعميل). 5 تفضل incomplete (`comments.destroy` و`attachments.destroy` للغريب والعميل، و`attachments.download` للعميل المتابع). **خليتان بتفشل**: `attachments.download` للغريب والعميل (بيرجع 403 مش 404، ومش بيطابق السلوك القديم كمان).
- اختبارا `UploadLimitsTest` بيفضلوا incomplete. يعني الـ41 بقوا 7 incomplete + 2 failure لحد ما البند 1 على الأقل يتنفّذ. **التسليم ده مش يتدمج لوحده.**
- لو نُفّذت البنود 1 و2 فقط: الخلايا الـ39 كلها المفروض تعدّي. غير متأكدة، ما اتجرّبش.

### مطلوب من ملفات مش بتاعتي (السطور على commit `cdfa71e`)

| # | الملف والمكان | التعديل | بيقفل |
|---|---|---|---|
| 1 | `app/Policies/AttachmentPolicy.php` `view()` (السطر `return $user->can('view', $attachment->attachable);`) | لو `$attachment->attachable` تذكرة و`! ($user->role->canWork() && $item->canBeSeenBy($user))` رجّع `Response::denyAsNotFound()` | خلايا `attachments.download` (غريب، عميل، عميل متابع) |
| 2 | `AttachmentPolicy::delete()` و`app/Policies/CommentPolicy.php` `delete()` | لو العنصر تذكرة و`! $item->canBeSeenBy($user)` رجّع `Response::denyAsNotFound()` قبل الفحص الحالي | `attachments.destroy` و`comments.destroy` (غريب، عميل) |
| 3 | `app/Services/AttachmentService.php` `storeMany` السطور 66-70 | بلوك زي بلوك المهام: لو `$attachable instanceof Ticket` استدعي `app(TicketAttachmentGuard::class)->assertWithin($attachable, $files)` | اختبارا `UploadLimitsTest` للتذاكر. بعدها يتغيّر `TaskAttachmentLimitTest::test_tickets_are_not_affected` (بيقول إن 11 ملف على تذكرة بيتخزنوا) |
| 4 | `app/Services/TicketListService.php` `typeCounts` (السطر 22-24) و`customers` (51-53) | `?User $viewer = null` و`->when($viewer, fn ($q, User $v) => $q->visibleTo($v))` قبل `filter`/`whereNotNull`، والـcontroller يمرّر `$request->user()` | عدّاد التابات واقتراحات العميل |
| 5 | `app/Services/StatsService.php` `tickets()` السطور 24-42، و`waitingAt` 82-84 | كل `Ticket::query()` (سطور 29 و30 و32 و33 و35 و36 و42) يبقى `->visibleTo($viewer)`، وسجل الحالات يتقيّد بـ`whereIn('ticket_id', Ticket::query()->visibleTo($viewer)->select('tickets.id'))`. أو خدمة `TicketStatsService` زي `TaskStatsService` | كروت أعلى القايمة |
| 6 | `app/Services/TicketStatusCardsService.php` `forUser` السطر 20 | `Ticket::query()->visibleTo($user)` | كارت الأرشيف |
| 7 | `app/Services/TicketInsightService.php` السطور 46-49 (`openCard`) و68 (`health`) و127 و155 (`longStalled`)، وجدول `workload` (94-125) | `forViewer($user)` زي `TaskInsightService`، والـcomponents (`HealthCard` و`OpenCard`) و`TicketWorkloadController` يمرّروا `auth()->user()` | كروت الصحة والفتح وجدول الحمل |
| 8 | `app/Services/SearchService.php` السطر 40 (والتعليق في 17) | `Ticket::query()->visibleTo($actor)->filter(...)` | البحث العام |
| 9 | `app/Services/OverviewService.php` السطور 52 و55 و75 و85 و140 | `Ticket::query()->visibleTo($user)` (الـviewer متمرّر) | نص التذاكر في Overview |
| 10 | `resources/views/tickets/show.blade.php` (منطقتي، برا قايمة الملفات) | العميل المتابع يشوف الحقول المسموحة بس: إخفاء التعليقات والنشاط والمرفقات والروابط والعميل والمسؤولين والمتابعين والمنشئ وزر المتابعة | T-02 و T-04 في الواجهة، مفيش خلية ماتريكس بتغطيها. أنفّذه لو وافقت |

تقارير التذاكر وتصديرها (R-01) كمان من غير نطاق وهي عند منة؛ ما راجعتهاش.

اتأجّل ومش مسلّم: اختبارات العدّادات والتابات والاقتراحات والتحميل والتعليقات والحقول المسموحة للعميل (محتاجة البنود 1 إلى 10)، واختبار الرفع على routes `tickets.attachments.store` (بند 3).

