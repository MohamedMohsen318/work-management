# دليل التشغيل

كيف تشغّل النظام وتأخذ نسخة احتياطية وترجّعها، وكيف ترجّع مرحلة كاملة. التثبيت أول مرة في
[publishing-checklist.ar.md](publishing-checklist.ar.md).

## ١. اللي لازم يكون شغّال

| العملية | ليه | الأمر |
|---|---|---|
| PHP-FPM أو `php artisan serve` | التطبيق | `php artisan serve` للتجربة المحلية |
| عامل الطابور | الإشعارات وبريد الحل | `php artisan queue:work --tries=3` |
| المجدول | التذكيرات والتصعيد والأعمال اليومية | `php artisan schedule:work` أو سطر cron تحت |
| MySQL 8.0.16 أو أحدث | قاعدة البيانات | السيرفر اللي ثبّتّه |

سطر cron واحد في الإنتاج:

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

`routes/console.php` بيجدول `SendDueReminders` كل دقيقة، و`EscalateOverdueTasks` كل ساعة، و`PruneReadNotifications`
الساعة ٣ فجرًا، و`queue:prune-failed --hours=168` يوميًا، وكلها `withoutOverlapping()` و`onOneServer()`.

من غير عامل طابور، البريد والإشعارات بتقعد في جدول `jobs`: مفيش حاجة بتضيع، بس مفيش حاجة بتوصل.

## ٢. البيئة

`.env.example` فيه كل مفتاح. المهم على السيرفر: `APP_ENV=production`، `APP_DEBUG=false`، `APP_URL` (روابط المشاركة
بتتبني منه)، `DB_*`، و`QUEUE_CONNECTION=database`، و`QUEUE_AFTER_COMMIT=true`، و`SESSION_SECURE_COOKIE=true` ورا HTTPS،
و`MAIL_MAILER=smtp`، و`SEED_PASSWORD` لو هتزرع بيانات (ومش كلمة سر الديمو المنشورة).

## ٣. مجلد المرفقات

المرفقات على قرص `attachments`: `storage/app/attachments` وبصلاحية `private`. **المجلد ده لازم يفضل بره جذر الويب.**
مفيش ملف بيتقدّم مباشرة: كل تنزيل بيمر على `AttachmentController::show` اللي بيتأكد من الصلاحية الأول. تغيير المكان
بيحصل في `config/filesystems.php` بس.

## ٤. النسخة الاحتياطية

```bash
mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4 \
  -u root -p WorkMangment > WorkMangment-$(date +%F).sql
tar czf attachments-$(date +%F).tar.gz -C storage/app attachments
cp .env .env.backup-$(date +%F)
```

خد الاتنين ورا بعض، مش بينهم ساعات: التذكرة بتحتاج صفها وملفها مع بعض.

## ٥. الرجوع بالنسخة

```bash
mysql -u root -p -e "CREATE DATABASE WorkMangment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p WorkMangment < WorkMangment-2026-12-18.sql
tar xzf attachments-2026-12-18.tar.gz -C storage/app
php artisan migrate --force     # بس لو النسخة أقدم من الكود
php artisan optimize:clear
```

بعد كده اتأكد من تلات حاجات: `php artisan migrate:status` (مفيش حاجة معلّقة)، صفحة الدخول، ومرفقات تذكرة واحدة.

## ٦. ترجيع مرحلة

كل مرحلة من الست الأولى هي migration أو أكتر، وكل واحدة ليها `down()` موثّق. رجّع **مرحلة واحدة في المرة**، وخد نسخة
قبلها، واقرا الملاحظات:

| المرحلة | الميجريشن | الترجيع بيعمل إيه |
|---|---|---|
| ١ | `2026_12_17_000001`, `000002` | `000002` بيرجّع `tickets.customer` من `ticket_customer_legacy`، و`000001` بيرفض يسيب الـledger طالما فيه نص مش على تذكرته |
| ٢ | `2026_12_17_000003` | بيرجّع الخمس أدوار لأربعة، وبيطلع التذاكر من `waiting_for_technical` ويسجّل صف تاريخ لكل واحدة، ويشيل `teams.kind`. **ما يقدرش** يرجّع `team_id` اللي المالك فقده، ولا حساب اتشال بـ`accounts:disposition` (النسخة اللي قبل الميجريشن هي النسخة الوحيدة) |
| ٣ | `2026_12_17_000004`, `000005` | `000005` بيشيل جداول النشاط الأربعة (محتواها مش بيرجع)، و`000004` بيشيل أعمدة الهاش. **الروابط القديمة بتضيع نهائي** |
| ٤ | `2026_12_17_000006`, `000007` | `000007` بيرجّع `activity_logs` و`ticket_status_histories`، و`000006` بينقل الصفوف |
| ٥ | `2026_12_17_000008` | بيرجّع `comments` ويشيل جدولي التعليقات و`comment_mentions`. **الخيطين مش بيرجعوا مدمجين** |
| ٦ | `2026_12_17_000009`, `000010` | `000010` بيشيل `issue_clusters` وأعمدة الإغلاق الأربعة (أسباب الإغلاق بتضيع)، و`000009` بيرجّع المرفقات للنظام القديم |
| ٧ | مفيش | المرحلة السابعة كود بس: بريد الحل والتقارير واللوحة |

```bash
php artisan migrate:rollback --step=2 --pretend   # شوف الأول
php artisan migrate:rollback --step=2
```

## ٧. الأوامر

| الأمر | بيعمل إيه |
|---|---|
| `php artisan share:inventory` | بيسرد كل تذكرة عليها رابط عميل شغّال (قائمة إعادة الإصدار)، و`--json` للآلة |
| `php artisan share:reissue` | بيصدر رابط جديد لكل تذكرة مفتوحة لشركة واحدة ويكتبهم في CSV يبعته حد |
| `php artisan clusters:reconcile` | بيعيد عدّ كل تجمّع من تذاكره، ويبلّغ عن أي اختلاف، ويصحّح الأعمدة |
| `php artisan accounts:disposition` | بيسرد كل حساب دوره مالوش مقابل في الخمسة، وبيطبّق قرار المالك (`--account=<id> --decision=... --apply`) |
| `php artisan queue:work` | عامل الطابور |
| `php artisan schedule:run` | نبضة المجدول (الـcron بيناديها) |

## ٨. فحوصات دورية

- `php artisan migrate:status` بعد كل نشر.
- الطابور: `select count(*) from failed_jobs;` - الجدول بيكبر يعني فيه بريد أو إشعار بيفشل.
- المرفقات: ١٠ ملفات و٥٠ ميجا لكل تذكرة حد أقصى، مش حصة.
- `php artisan clusters:reconcile` شهريًا.
- اللوجات: `storage/logs/laravel-*.log` للإطار و`storage/logs/domain-*.log` لأحداث الشغل (سبرنت اتقفل، تذكرة اتحلت،
  مخالفة قاعدة).
