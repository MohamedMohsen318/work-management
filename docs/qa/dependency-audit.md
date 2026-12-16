# فحص الاعتمادات (`composer audit`)

> سجل تاريخي للّقطة الأصلية، مش تعليمات للنسخة الحالية. راجع [حالة المشروع](../status.md) قبل الاعتماد على تفاصيله.

إعداد: نور · 11 ديسمبر 2026 · على `composer.lock` من snapshot 0812.

## النتيجة: **نضيف** (تشغيل الفريق، 11 ديسمبر)
`composer audit --locked` رجّع: "No security vulnerability advisories found". ده بيغطي الثغرات المنشورة في الإصدارات المقفولة بس. التنفيذ كان عندهم لأن الـsandbox عندي ما بيوصّلش `repo.packagist.org`. الأمر (يتكرر بعد أي `composer update`):
```
composer audit --locked
composer audit --locked --format=json > audit.json
```
(`--locked` بيفحص `composer.lock` اللي في المشروع من غير ما يعتمد على `vendor`.) أي نتيجة غير "No security vulnerability advisories found" ابعتوها لي ووقتها أصنّفها بالخطورة وصاحب الملف.

## اللي قدرت أتأكد منه من غير شبكة
- `composer validate --no-check-publish`: **سليم** (الـlock متزامن مع `composer.json`).
- الإصدارات المقفولة: `laravel/framework` v12.77.0، `symfony/*` v7.4.x، `guzzlehttp/guzzle` 7.18.0، `league/commonmark` 2.10.12، `mpdf/mpdf` v8.3.2، `openspout/openspout` v4.28.5، `symfony/html-sanitizer` v7.4.25، `nesbot/carbon` 3.15.2، `phpunit` 11.5.58 (dev). 83 حزمة إنتاج و33 dev.
- الاعتمادات اللي بتتعامل مع مدخلات المستخدم (أولوية لو طلع advisory عليها): `symfony/html-sanitizer` (حماية الـrich text الوحيدة، لأن `rich-text.blade.php` بيطبع الـHTML خام)، `mpdf` (توليد PDF من بيانات المستخدم)، `openspout` (XLSX)، `league/commonmark`، `guzzle`، و`symfony/http-foundation`/`http-kernel`.

## ملاحظات على `composer.json` (مش ثغرات)
- `ext-intl` **لسه مش متصرّح بيه** (S-13): `Number::fileSize` محتاجه، ومش في جدول الامتدادات في `docs/operations-guide.md`. محتاج `"ext-intl": "*"` وسطر في الدليل. صاحبه بسمة والمشرف.
- `description` في `composer.json` اتصحّح (Laravel 12).
- `composer check-platform-reqs` على السيرفر الفعلي هو اللي يأكد الامتدادات.
