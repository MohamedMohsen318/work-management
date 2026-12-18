# قائمة النشر

من جهاز فاضي لتجربة شغّالة، بالترتيب اللي بيمشي.

## ١. الجهاز

- PHP 8.2 أو أحدث مع `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `hash`, `iconv`, `intl`, `json`, `libxml`,
  `mbstring`, `openssl`, `pcre`, `pdo_mysql`, `session`, `tokenizer`, `xmlreader`, `xmlwriter`, `zip`, `zlib`
  (`php -m` بيطبع القائمة).
- MySQL 8.0.16 أو أحدث (`select version();`). الميجريشن بيرفض أقل من كده.
- Composer 2، وNode.js 18+ مع npm.

## ٢. الكود

```bash
git clone <this repository> work-management
cd work-management
composer install
```

## ٣. البيئة

```bash
cp .env.example .env
php artisan key:generate
```

وبعدها عدّل `.env`: `APP_URL` (العنوان اللي هتفتحه)، و`DB_DATABASE=WorkMangment`، و`DB_USERNAME` و`DB_PASSWORD`،
و`MAIL_MAILER=log` محليًا و`smtp` للبريد الحقيقي، و`SEED_PASSWORD` كلمة سر خاصة لو هتزرع بيانات.

## ٤. قواعد البيانات

```sql
CREATE DATABASE WorkMangment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE mohsen_test  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

التانية قاعدة الاختبارات: `phpunit.xml` بيشاور عليها، والاختبارات بتمسحها. متوجّهش الاختبارات على قاعدة التطبيق أبدًا.

## ٥. الجداول وبيانات الديمو

```bash
php artisan migrate
php artisan db:seed
```

الاتنين آمنين للتكرار: الميجريشن متسجّل، وكل seeder بيكتب مرة واحدة بس.

## ٦. الأصول

```bash
npm ci
npm run build
```

لازم `public/build/manifest.json` يكون موجود قبل أول فتحة، وإلا كل صفحة بتفشل بـ"Vite manifest not found".

## ٧. أول حساب

الـseeders بيعملوا حساب المالك `admin@workmangment.test` بكلمة السر من `SEED_PASSWORD` (أو كلمة عشوائية لو فاضية).
سجّل دخول وغيّرها من صفحة البروفايل. مفيش تسجيل (`/register` بيرجّع 404 بقرار)، ومفيش شاشة لإنشاء مالك: على السيرفر
الحقيقي الصف بيتعمل مرة واحدة بـ`php artisan tinker` و`App\Models\User::create([...])`، أو بزرع البيانات بكلمة سر
خاصة وبعدها حذف باقي حسابات الديمو من صفحة المستخدمين.

## ٨. التشغيل

```bash
php artisan serve          # http://127.0.0.1:8000
php artisan queue:work     # تيرمينال تاني: البريد والإشعارات
php artisan schedule:work  # تالت: التذكيرات والتصعيد والأعمال اليومية
```

## ٩. الإثبات

```bash
php artisan migrate:fresh --seed    # أخضر، على قاعدة التطبيق
php vendor/bin/phpunit              # أخضر، على mohsen_test
composer lint                       # pint --test، من غير تغييرات
```

وبعدها افتح بالترتيب: صفحة الدخول، النظرة العامة، قائمة التذاكر، تذكرة (الخيطين والخط الزمني)، التجمّعات، شركة،
التقارير، وصفحة مشاركة عامة (اعمل رابط من تذكرة: النص الأصلي للتوكن بيظهر مرة واحدة).

## ١٠. قبل ديمو عام

- `APP_DEBUG=false` و`APP_ENV=production` و`SESSION_SECURE_COOKIE=true` ورا HTTPS.
- `DEMO_ACCOUNTS=true` **بس** مع `DEMO_ACCOUNTS_PASSWORD` بكلمة تقبل نشرها.
- جدول إعادة بناء البيانات كل ليلة عشان أي حاجة الزائر بيعملها ترجع: سطر cron الساعة 04:00
  `php artisan migrate:fresh --seed --force` (ومعاه `php artisan storage:clear` لو مش محتاج أي مرفق)، وخلي
  `DEMO_ACCOUNTS_PASSWORD` زي ما هو عشان حسابات الديمو تفضل شغالة.
- مفيش رابط مشاركة مزروع؛ اعمل رابط لكل تذكرة عايز تعرضها، واقفله بعدها (`php artisan share:inventory` بيسرد الشغّال).
- خد نسخة من القاعدة ومجلد المرفقات قبل ما تفتح لحد.
