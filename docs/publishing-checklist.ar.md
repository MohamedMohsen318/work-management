# قائمة التحقق قبل النشر

راجع هذه القائمة قبل مشاركة المشروع خارج الفريق أو نشر تحديث جديد. [النسخة الإنجليزية](publishing-checklist.md).

## 1. الاختبارات

- [ ] `php vendor/bin/phpunit` ينتهي بـ**صفر failures وصفر errors** على `mohsen_test` (MySQL).
- [ ] سجّل مالك المشروع نجاح 1664 اختبارًا و10982 assertion يوم 16 ديسمبر 2026 قبل تسجيل تعديل التقارير (`6b1bab8`). يوجد إعداد GitHub Actions في `.github/workflows/ci.yml`، لكن هذه النتيجة من تشغيل محلي.
- [ ] `RichTextFlowTest` أخضر، ولا يوجد view فيه `{!! !!}` غير `components/rich-text.blade.php`.

## 2. الاعتماديات

- [ ] `composer audit --locked` يطبع *No security vulnerability advisories found*. أعد تشغيله بعد أي `composer update` (آخر تشغيل مسجَّل في `docs/qa/dependency-audit.md`).
- [ ] امتداد `ext-intl` متاح (يستخدمه `Attachment::humanSize`)، وغير مُعلَن بعد في `composer.json` (مشكلة معروفة S-13).

## 3. مشكلات معروفة تُحسم قبل النشر

راجع [الحالة](status.md) لمعرفة ما بقي مفتوحًا. أُصلح التقاط الاستثناءات في إنشاء التذكرة (K-1) وقفل السبرنت الوجهة (K-6) في `2fd4251`.

## 4. إزالة المخلّفات (إلزامي)

القائمة الجاهزة للصق: [repo-cleanup.md](repo-cleanup.md). باختصار: `backup-category-enum-*/` و`suite*.log` و`STRUCTURE.md` (دليل أسلوب لمشروع آخر) و`make-zip.ps1` إن لم يُستخدم، وأي `DELIVERY-*.md` و`apply-*.ps1` و`_bak/` و`_reference/` و`*.zip` و`*.pdf` تم رفعها، وملاحظات التسليم الداخلية. لم يُوجد ما يشير إليها في `composer.json` ولا `phpunit.xml` ولا `app/` ولا `routes/` ولا `tests/`. أعد تشغيل الاختبارات بعد الحذف.

`.env` و`.phpunit.result.cache` موجودان في `.gitignore`؛ تأكد بـ`git ls-files .env` أن `.env` لم يُرفع قط. وإن رُفع فاعتبر كل سرّ فيه مكشوفاً وبدّله.

## 5. الاسم والوصول

- [ ] اسم المنتج **Mohsen Work Management** (في `composer.json` الاسم `mohsen/work-management` ويتطلب Laravel `^12.74`). ابحث في الشجرة كلها عن اسم المنتج السابق قبل النشر: يجب ألا توجد أي نتيجة.
- [ ] التسجيل مغلق (القرار D-2): لا يوجد `/register` في `routes/web.php` ويرجع 404. حسابات العملاء ينشئها الأدمن من `/admin/clients/create`.
- [ ] نطاق التذاكر: `Ticket::visibleTo` و`canBeSeenBy` موجودان (`TicketVisibility`)؛ التذاكر والمهام والسبرنتات محصورة بنطاق، والسجل خارج النطاق يرجع 404.

## 6. اختبار على جهاز نظيف

- [ ] استنسخ في مجلد فارغ واتبع القسم 13 من [دليل التشغيل](operations-guide.ar.md) حرفياً ثم شغّل الاختبارات. هذا يكشف مشكلة المجلد الناقص (`storage/framework/views` الفارغ).
