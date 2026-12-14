# ملاحظة تسليم أمل: مراجعة أمان التذاكر (نطاق الفريق + Snapshot الحل)

الأساس: `wm-latest.zip`، تعليق الأرشيف `746093fcd1d9c126df162eea659347f364e63cd4`. لا يوجد `.git` داخل الأرشيف، فالتطابق مع هذا الـSHA غير مُتحقَّق منه. السكربت يتحقق من تطابق كل ملف سيتغيّر بالـSHA256 بدلًا من ذلك.
**ما اتشغّل أي اختبار ولا أمر PHP عندي (مفيش PHP ولا vendor في البيئة).** الكود والاختبارات اتراجعت بالقراءة بس، ومفيش `php -l`.

## اللي كان موجودًا ومحفوظ زي ما هو
بنود 2 و3 و4 منفّذة (Draft/Archived، جدول التوزيع وكارت الصحة، عداد الـDeadline). `Ticket::visibleTo` والرابط العام (توكن 48 حرف وقايمة العرض المسموحة) كمان موجودين ومغطّيين باختبارات. ما اتلمسوش.

## اللي اتصلّح
1. **إنشاء تذكرة في فريق مش بتاعك:** كان `team_id` بيتحقق منه بـ`exists` بس. دلوقتي العضو يستخدم فريقه فقط، والأدمن ومدير المشروع (`canManageProjects()` الموجود) أي فريق.
2. **نقل تذكرة لفريق خارج الصلاحية:** نفس القاعدة في `UpdateTicketRequest`. الإبقاء على فريق التذكرة الحالي مسموح دايمًا. نقل بتاع مدير بدون تغيير المسؤولين لما المسؤولين الحاليين مش من الفريق الجديد بيترفض.
3. **المسؤولون:** لازم يكونوا نشطين، مش عملاء (stakeholder)، ومن فريق التذكرة (الفريق المُرسَل أو الحالي). المسؤول اللي كان على التذكرة قبل القاعدة بيفضل طالما الفريق ما اتغيّرش. **ما فيش استثناء لمدير أو أدمن كمسؤول**: لازم يكون من فريق التذكرة.
4. **المتابعون:** دعم متابعة العملاء (T-04) باقي. المتابع لازم يكون نشطًا ومن فريق الفاعل أو فريق التذكرة (العميل يتحسب بفريقه). المدير يضيف أي حساب نشط. اللي بيتابع فعلًا بيفضل حتى لو من فريق تاني.
5. **القوائم:** صفحات الإنشاء والعرض وفلتر القايمة بقت بتعرض فرق وناس النطاق بس (`TicketLookupService` الجديد بدل `LookupService` المشترك). قايمة المسؤولين ما فيهاش عملاء.
6. **Snapshot الحل:** `TicketService::resolve` بيكتب في صف `activity_logs` الخاص بحدث `resolved` المفتاح `assignees`.

## شكل بيانات Snapshot (لمنة)
- الصف: `activity_logs` حيث `subject_type = 'ticket'` و`subject_id = tickets.id` و`event = 'resolved'`.
- `properties` (JSON):
  `{"result":"fixed","summary":"...","assignees":[{"id":12,"name":"Ahmed"},{"id":15,"name":"Sara"}]}`
  القايمة مرتبّة بالـ`id`، ونفس شكل `assignees` في `task_completed` للمهام.
- لو التذكرة اتفتحت تاني واتحلّت تاني بيتكتب صف جديد، **الصف الأحدث (أكبر `id`) هو اللي يُحسب**، والقديم بيفضل للتاريخ.
- التذاكر اللي اتحلّت قبل التسليم ده مفيهاش `assignees`: التقرير يرجع للمسؤولين الحاليين لها (ما عملتش backfill: يحتاج موافقة).
- مثال للاستعلام (غير مطبّق، `AchievementCounts` خارج نطاقي): آخر صف `resolved` لكل تذكرة داخل الفترة، وقراءة `properties->assignees[*].id`.
- مفيش تغيير Schema: الـ`properties` عمود JSON موجود.

## الملفات
**معدّلة:** `app/Http/Controllers/TicketController.php`، `app/Http/Requests/StoreTicketRequest.php`، `app/Http/Requests/UpdateTicketRequest.php`، `app/Services/TicketService.php`، `resources/views/tickets/create.blade.php`، `resources/views/tickets/show.blade.php`، `docs/handoff/tickets.md`، واختبارات: `TicketTest`، `TicketContextTest`، `TicketCustomerAndTypeTest`، `TicketDraftArchiveTest` (تعديل fixtures بس: فريق وأعضاء الاختبار بقوا من فريق الفاعل، ولا assertion اتحذف).
**جديدة:** `app/Services/TicketScope.php`، `app/Services/TicketLookupService.php`، `app/Http/Requests/Concerns/ChecksTicketScope.php`، `lang/ar/ticket_scope.php`، `lang/en/ticket_scope.php`، `tests/Feature/TicketTeamScopeTest.php`، `tests/Feature/TicketResolveSnapshotTest.php`، وهذه الملاحظة.
`docs/status.md` والملفات المشتركة ما اتلمستش.

## قرارات وقيود لازم تعرفها
- **الفحص في الـRequest بس، مش في `TicketService`.** فحص الخدمة كان هيكسر `TicketSeeder` (بيسند مستخدمين من فرق مختلفة وبيدخل بفاعل من فريق تاني) واختبارات بتنادي الخدمة مباشرة. لو عايزه في الخدمة كمان لازم نعدّل الـseeder الأول (ملف مشترك؟ محتاج موافقتك).
- عضو من غير فريق (`team_id = null`) مش هيقدر ينشئ تذكرة. العميل لسه ممنوع أصلًا.
- نافذة التذكير بتعرض بس ناس النطاق، لكن `StoreReminderRequest` (ملف مشترك) لسه بيقبل أي `user_ids`. التحقق هناك مش عندي.
- `TicketFilterRequest` ما اتغيّرش.

## اختبارات خارج منطقتي هتقع بسبب القاعدة (ما لمستهاش)
دي اختبارات كانت بتعتمد على الثغرة (عضو بيكوّن تذكرة في فريق عشوائي أو بيسند لمستخدم من فريق عشوائي). الإصلاح تعديل fixtures فقط: فريق التذكرة والمسؤولين من فريق الفاعل، زي ما عملت في `TicketTest`.
- `tests/Feature/RichTextFlowTest.php`: `ticketPayload()` (7 استخدامات).
- `tests/Feature/Qa/UploadLimitsTest.php`: `ticketPayload()` (استخدامات الأسطر 113 و119 و169 و386، والـ`assignee_ids` في السطر 63).
- `tests/Feature/Qa/MassAssignmentTest.php`: اختبار الإنشاء حوالي الأسطر 60-70.
- `tests/Feature/NotificationTest.php`: ثلاثة اختبارات (حوالي الأسطر 84 و96 و108): المسؤول بيتعمل بـ`makeUser()` في فريق عشوائي بينما التذكرة في فريق مدير المشروع؛ المطلوب `makeUser(team: $author->team)`.
لو وافقت أضيف الإصلاحات دي في تسليم تاني (محتاجة إذنك لأنها ملفات نور/آخرين).

## التطبيق
1. فك الـzip في مجلد مؤقت (مش جذر المشروع).
2. من PowerShell: `.\apply-amal.ps1 -ProjectRoot C:\path\to\project -DryRun` (مش بيكتب حاجة).
3. لو النتيجة نضيفة: `.\apply-amal.ps1 -ProjectRoot C:\path\to\project`.
4. `php vendor\bin\phpunit --filter "Ticket"` ثم الـsuite كلها.

## الاختبارات
**ما اتشغّل شيء.** الاختبارات الجديدة: `TicketTeamScopeTest` (14 اختبارًا) و`TicketResolveSnapshotTest` (4). أكتر حاجة قلقان منها: النصوص `assertDontSeeText` على صفحات بتعرض أسماء في أماكن ما شفتهاش (مثل أسماء الفرق)، وترتيب حقلي المسؤولين والمتابعين في `assigneesBlock`.
