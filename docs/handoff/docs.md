# تسليم سلمى: الدوكيومنتيشن

> سجل تاريخي للّقطة الأصلية، مش تعليمات للنسخة الحالية. راجع [حالة المشروع](../status.md) قبل الاعتماد على تفاصيله.

آخر تحديث: 16 ديسمبر 2026 · لقطة `wm-2d63f72`. توثيق بس: مفيش كود اتلمس، ومفيش أمر اتنفّذ (الزيب من غير `vendor/` ومن غير `.git`).

## اللي اتسلّم في الجولة دي

| الملف | الحالة |
|---|---|
| `README.md` (الروت) | اتكتب من الكود: الستاك والنسخ من `composer.json`، المتطلبات، التثبيت، البيئة، قاعدة البيانات والـseed، أمر الاختبارات، الدومين، الأدوار، رسم Mermaid، Known issues، فهرس `docs/`. |
| `docs/README.ar.md` | نسخة عربي موازية للروت. `docs/README.en.md` بقى stub بيحيل للروت (في قايمة الحذف). |
| `docs/architecture.md` | جديد: دورة الطلب، 9 مسارات بأسماء الكلاسات والدوال، ترتيب الأقفال، طبقة العرض. |
| `docs/database.md` | جديد: الجداول والعلاقات والفهارس الفريدة وقاعدة كل واحد، والـenums كأعمدة. |
| `docs/status.md`، `handoff/tickets.md`، `handoff/sprints.md` | اتحدّثوا للقطة: اللي اتسلّم، أرقام الاختبارات، المفتوح. |
| `docs/backlog.md` | اتحدّث: كل البنود 1 إلى 14 موجودة في الكود، المتبقي تحت "المفتوح". |
| `docs/repo-cleanup.md` | جديد: قايمة حذف جاهزة للصق. |
| `docs/archive/` | `verification-report.md` و`qa-incomplete-triage.md` منقولين بتاريخ وسطر "حالة قديمة". |
| `docs/team/README.md` | اتبدّل بملاحظة بناء مش ضارة، وفي قايمة الحذف. |
| `CONTRIBUTING.md`، `AGENTS.md`، قوالب GitHub | جديدة. `.github/workflows` ما اتلمسش. |
| `publishing-checklist(.ar)`، `operations-guide(.ar)`، `git-workflow(.ar)`، `upgrade/laravel-12.md`، `handoff/main-account.md`، `qa/dependency-audit.md` | اتصحّحوا (الاسم القديم، ادّعاء نسخة Laravel قديمة، `/register`، أرقام قديمة، لينكات الأرشيف). |

## المصدر لما ملفين يختلفوا

1. الكود في اللقطة.
2. `docs/architecture.md` و`docs/database.md` (مكتوبين من الكود).
3. `README.md` الروت.
4. `docs/status.md`.
5. أي ملف تاني (الملفات القديمة في `handoff/` و`qa/` و`closure-2026-12-15.md` سجل تاريخي ممكن يكون قديم).

أرقام الاختبارات: المصدر `suite-final.log` (1577 اختبار، 10342 assertion، على commit `386e3ac`). اللقطة أحدث منه (تغيير `TicketCategory` يوم 16 ديسمبر) وما فيش تشغيل مسجّل عليها.

## اتأكدت منه (قراءة من اللقطة)

`composer.json` و`composer.lock` و`phpunit.xml` و`bootstrap/app.php` و`routes/*.php` و`app/Enums/*` و`app/Models/*` و`app/Policies/*` و`app/Services/*` و`app/Observers/*` و`app/Listeners/*` و`app/Notifications/*` و`app/Http/Controllers/*` و`database/migrations/*` و`database/seeders/*` و`.env.example` و`.gitignore` والـlogs `suite*.log`. سكربت بيطابق كل اسم كلاس/جدول/enum مكتوب بين backticks في الملفات الجديدة على `app/` و`database/migrations` و`routes`.

## ما اتأكدتش منه

- ما اتشغّل أي اختبار ولا `artisan`؛ الأرقام من اللوج.
- مفيش لقطات شاشة: التطبيق ما اشتغلش.
- PHP 8.4 ما اتجرّبش (اللقطة على 8.2 حسب اللوج). اللي اتجرّب: `catch (Throwable)` من غير `use` داخل namespace بيمرّ من غير ما يمسك (K-1).
- إنشاء حسابات `team_member` و`project_manager`: صفحة `/users` فيها قايمة وتعديل بس، وما لقيتش شاشة إنشاء. محتاج تأكيد.
- أول أدمن على سيرفر: مفيش أمر console.

## تعارض قواعد

قاعدة قديمة عندي كانت "README العربي بينقل جدول الفريق حرفيًا من `docs/team/README.md`". البريف الحالي حاكم: README من الكود وبدون جدول فريق، و`docs/team/README.md` بقى ملاحظة بناء.

## لازم يتحدّث التوثيق لما حاجة من دي تتغير

| لو اتغير | حدّث |
|---|---|
| migration أو جدول | `docs/database.md` والـER |
| مسار أو Service جديد | `docs/architecture.md` |
| تشغيل جديد للاختبارات | `README.md` وملف `docs/README.ar.md` و`docs/status.md` |
| إصلاح أي بند Known issues | الـREADME بالنسختين و`docs/status.md` والـarchitecture (K-1..K-6) |
| `.env.example` أو `package.json` | `docs/operations-guide(.ar).md` |
| مصطلحات `lang/ar` | `docs/glossary.md` |
