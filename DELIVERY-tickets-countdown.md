# DELIVERY – التذاكر، بند 4: عداد الوقت المتبقي للـDeadline

**ما اتشغّلش عندي** (مفيش PHP). اتأكدت بس إن تعديلات السكربت بتطابق مرة واحدة على الملفات اللي في `tickets-reference.zip`، وإن en/ar متطابقين، وإن مفيش `{!! !!}` في الـview الجديد. شغّلوا `php vendor\bin\phpunit`، المتوقع **1244 + 7 = 1251** (RichTextFlowTest مش متأثر).

## الجديد (في الزيب)
- `resources/views/components/tickets/countdown.blade.php` (الاستخدام `<x-tickets.countdown :ticket="$ticket" />`): عرض فقط، JS خفيف (ES5) بيتحدّث كل 30 ثانية، بدون route ولا migration ولا مكتبة.
- `lang/en/ticket_countdown.php` و`lang/ar/ticket_countdown.php` (6 مفاتيح).
- `tests/Feature/TicketCountdownTest.php` (7 اختبارات).
- `docs/handoff/tickets.md` محدّث.

## التعديل على ملفات موجودة (`apply-tickets-countdown.ps1`، سطر في كل ملف)
`resources/views/tickets/index.blade.php` (خانة الموعد في القايمة) و`resources/views/tickets/show.blade.php` (الموعد في صفحة التذكرة). وسكربت `apply-tickets-countdown-status.ps1` لسطري في `docs/status.md`.

## القاعدة
- **فيه وقت:** العد لحد اللحظة دي بالظبط.
- **تاريخ بس (00:00:00):** العد لحد آخر اليوم (بداية اليوم اللي بعده).
- **اللون والحالة** من نفس `TicketInsightService::classify` (أخضر في الموعد، أصفر قريب خلال 3 أيام، أحمر متأخر)، فمفيش رقمين مختلفين. الـJS بيكرر نفس حدود اليوم بتوقيت السيرفر (الفرق بين ساعة المتصفح والسيرفر بيتصلّح)، وبيتخطى منتصف الليل لو الصفحة فضلت مفتوحة.
- **مفيش عدّاد** للمقفولة (Resolved/Archived) ولا المسودات ولا اللي بدون موعد.

## ملاحظات
- لو الـJS ما اشتغلش بيفضل نص السيرفر (`diffForHumans`) ظاهر.
- مفيش تعديل في `scopeOverdue` ولا `OverviewService`.
