# قائمة النشر

استخدمها قبل أن يصبح المستودع عاماً أو يُسلَّم إلى أحد خارج الفريق. النسخة الإنجليزية (الأصل): [publishing-checklist.md](publishing-checklist.md). البنود الموسومة **⚠ يحتاج تأكيد** لم يمكن حسمها من الكود. منطقة التوثيق لم تشغّل أي أمر؛ والنتائج المذكورة أدناه من تشغيلات الفريق.

## 1. الاختبارات

- [ ] ينتهي `php vendor\bin\phpunit` بـ**صفر failures وصفر errors**.
- [ ] النتيجة تطابق آخر نتيجة معروفة: 1325 اختباراً و7782 assertion و42 incomplete و1 risky (أرقام الفريق، 11 ديسمبر 2026). اختبارات incomplete عناصر مؤجلة لعمل لم يُبنَ بعد، وليست فشلاً.
- [ ] `RichTextFlowTest` أخضر، ولا يوجد `{!! !!}` في أي view عدا `components/rich-text.blade.php`.

## 2. الاعتمادات

- [ ] الأمر `composer audit --locked` يطبع *No security vulnerability advisories found*. وتشغيل الفريق في 11 ديسمبر كان نظيفاً (`docs/qa/dependency-audit.md`). كرّره بعد أي `composer update`؛ فهو يغطي فقط التنبيهات المنشورة للإصدارات المقفولة.

## 3. الاختبار الـrisky المعروف

- [ ] `ComponentsGalleryConventionsTest::test_every_snippet_compiles_to_valid_php` (في `tests/Feature/ComponentsGallery/`) أُبلغ عنه كـrisky ("did not perform any assertions"، السطر 132 في تقرير الجودة). يصفه `docs/qa/qa-signoff.md` بأنه إصلاح سطر واحد في منطقة كريمة وليس مانعاً أمنياً. أصلحه أو اكتب سبب قبوله. **⚠ يحتاج تأكيد** أن الاختبار الـrisky الوحيد في التشغيل الحالي ما زال هو نفسه.

## 4. احذف المخلّفات (إلزامي)

يجب أن تزول قبل النشر. تأكد أن أحداً لا يحتاجها ثم احذفها.

| ماذا | أين |
|---|---|
| ملفات النسخ الاحتياطي | `app/Models/Ticket.php.bak` و`app/Services/OverviewService.php.bak` و`resources/views/layouts/app.blade.php.bak` و`resources/views/overview.blade.php.bak` و`routes/web.php.bak` |
| مجلد `_bak/` | جذر المشروع (نسخ من `AttachmentService.php` و`TaskPolicy.php` و`TaskService.php` و`console.php`) |
| مجلد `_reference/` | جذر المشروع (نسخ مرجعية لملفات التقارير والملف الشخصي والمستخدمين) |

لسرد كل ملفات `.bak` بنفسك، من جذر المشروع:

```powershell
Get-ChildItem -Recurse -Force -File -Filter *.bak |
    Where-Object { $_.FullName -notmatch '\\(vendor|node_modules)\\' } |
    Select-Object -ExpandProperty FullName
Test-Path _bak, _reference           # True تعني أن المجلد ما زال موجوداً
```

لا شيء في `composer.json` ولا `phpunit.xml` ولا `app/` ولا `routes/` ولا `tests/` يشير إلى `_bak/` أو `_reference/`. أعد تشغيل الاختبارات بعد الحذف. ولأن `routes/web.php.bak` وغيره بجوار ملفات تخص مناطق أخرى، يحذفها المشرف أو صاحب المنطقة.

## 5. أشياء أخرى في جذر المشروع قد يلتقطها Git

ليست في قائمة صاحب المشروع لكنها موجودة في النسخة. احسم كل واحد مع صاحبه (**⚠ يحتاج تأكيد**):

- سكربتات `apply-*.ps1` وملفات `DELIVERY-*.md` و`delivery-note-laravel-12.md` و`followup-note-laravel-12.md`
- `claude-files.zip` و`soheir-sprints.zip` و`arabic-test.pdf` و`arabic-pdf-check.php`
- `tests-aya.txt` و`tests-last-run.txt` و`tests-soheir.txt` و`tests-soheir2.txt`
- `.idea/` و`storage/logs/*.log` و`storage/framework/cache/mpdf/`

الملفان `.env` و`.phpunit.result.cache` موجودان في `.gitignore`؛ تأكد بـ`git ls-files .env` أن `.env` لم يُرفع قط. وإن رُفع فاعتبر كل سر فيه مكشوفاً وبدّله.

## 6. التسمية والوصول

- [ ] الاسم القديم **Blend** غير موجود في `composer.json` (`name` و`description` الذي ما زال يذكر "Laravel 11") ولا في الحسابات التجريبية `*@workmangment.test` في `database/seeders` ولا في تلميح صفحة الدخول ولا في `AppServiceProvider`. هذه تخص مناطق أخرى؛ انظر `docs/handoff/docs.md`.
- [ ] التسجيل بدعوة فقط (القرار D-2). في هذه النسخة ما زال `routes/web.php` يسجّل `/register` ولم أجد كود دعوة. **⚠ يحتاج تأكيد** أن D-2 مبني قبل النشر.
- [ ] رؤية التذاكر: للمهام والسبرنتات طبقة نطاق (`visibleTo`)، ولم أجد `Ticket::visibleTo`. **⚠ يحتاج تأكيد** (انظر "الحالة الحالية" في README).

## 7. تجربة على جهاز نظيف

- [ ] استنسخ في مجلد فارغ واتبع القسم 13 من [دليل التشغيل](operations-guide.ar.md) حرفياً، ثم شغّل الاختبارات. هذه الطريقة الوحيدة لاكتشاف مشكلة المجلد الناقص (`storage/framework/views` الفارغ).
