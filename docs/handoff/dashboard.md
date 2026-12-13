# Handoff – كريمة (الداشبورد)

آخر تحديث: 13 ديسمبر 2026.

## الحالة
- الداشبورد اتبنت فوق صفحة Overview الموجودة على `/` (اسم الراوت `overview`)، مفيش صفحة تانية ولا راوت جديد ولا لينك في القايمة.
- **ما اتشغّلش أي اختبار عندي** (مفيش Laravel ولا vendor في بيئتي). `DashboardTest` مكتوب ومحتاج `php vendor\bin\phpunit --filter=DashboardTest` عندكم، وبعدها الـsuite كاملة (الأساس 1349 / 0 failures / 41 incomplete).

## اللي اتضاف
- `OverviewService::personal(User)`: أرقام "شغلي" وقوايم التذاكر والمهام (خمسة لكل واحدة) والمواعيد خلال 7 أيام والنشاط الأخير. كلها بـ`Ticket::visibleTo` و`Task::visibleTo` وبعدها الـpolicies (`viewInternal` للتذاكر و`view` للمهام) لكل صف.
- "شغلي" = المسند للمستخدم نفسه (assignees)، مش كل اللي يقدر يشوفه.
- كروت حالة التذاكر (مسوداتي والمؤرشفة) من `TicketStatusCardsService::forUser` زي ما هي في صفحة التذاكر.
- المستخدم اللي مالوش صفحات شغل داخلية (`TaskPolicy::viewAny` = false، يعني العميل) مبيشوفش بلوك "شغلي" خالص.

## الملفات
جديدة: `resources/views/overview/_mine.blade.php`، `lang/ar/dashboard.php`، `lang/en/dashboard.php`، `tests/Feature/DashboardTest.php`.
معدّلة بالسكربت: `app/Services/OverviewService.php`، `app/Http/Controllers/OverviewController.php`، `resources/views/overview.blade.php`، وسطري في `docs/status.md`.

## لازم قرار من حد
- الأجزاء القديمة في صفحة Overview (كارت "تحتاج انتباهاً" وكارت حمل الفريق) بتظهر للعميل المتابع حقول داخلية (المسؤولين والفريق) وأسماء الموظفين. ما لمستهاش لأنها مش ملفاتي. التفاصيل في ملاحظة التسليم.
