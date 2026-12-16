# سير العمل مع Git

المشروع مستودع Git مرفوع على **مستودع GitHub خاص**، والفرع **`main`** (من صاحب المشروع). عنوان المستودع غير مكتوب في الكود ولا في التوثيق؛ استخدم العنوان الذي أعطاك إياه صاحب المشروع. تستخدم الأوامر أدناه اسم المستودع البعيد `origin` وهو الافتراضي في Git: تحقق منه بالأمر `git remote -v` أولاً (**⚠ يحتاج تأكيد** إن كان اسمه مختلفاً).

النسخة الإنجليزية (الأصل): [git-workflow.md](git-workflow.md). لم تُنفَّذ هذه الأوامر من منطقة التوثيق؛ هي أوامر Git القياسية.

## 1. مرة واحدة لكل جهاز

```powershell
git config --global user.name "Your Name"
git config --global user.email "you@example.com"
git clone <repository-address> work-management
cd work-management
```

ثم اتبع القسم 13 من [دليل التشغيل](operations-guide.ar.md) لتشغيل التطبيق.

الملف `.gitattributes` يضبط `* text=auto eol=lf`، فتُخزَّن الملفات بنهايات أسطر LF. على Windows يظهر تحذير مثل "LF will be replaced by CRLF" وهو متوقع ولا ضرر منه.

## 2. حفظ تعديل ورفعه

من جذر المشروع وبهذا الترتيب:

```powershell
git pull --rebase origin main        # ابدأ من آخر نسخة من main
# ... نفّذ عملك ...
git status                           # ماذا تغيّر
git diff                             # اقرأ تعديلاتك
git add <file-1> <file-2>            # سمِّ الملفات؛ لا تستخدم "git add ."
git diff --staged --name-only        # يجب أن يعرض ملفات منطقتك أنت فقط
git commit -m "<area>: <what changed and why>"
git pull --rebase origin main        # التقط ما رفعه غيرك في الأثناء
php vendor\bin\phpunit               # يجب أن تبقى الاختبارات خضراء
git push origin main
```

سبب هذه الاختيارات:

- **سمِّ الملفات في `git add`.** لكل شخص منطقة ولا أحد يعدّل ملفات غيره. والأمر `git add .` يلتقط أيضاً مخلّفات يجب ألا تُرفع (القسم 5).
- **افحص `git diff --staged --name-only` قبل الـcommit.** يجب ألا يعرض `routes/web.php` ولا `bootstrap/app.php` ولا `app/Providers/AppServiceProvider.php` ولا ملفات `lang/` المشتركة، فهي ممنوعة على الجميع عدا المشرف.
- **اسحب مرة أخرى قبيل الرفع** ثم شغّل الاختبارات، كي لا ترفع ما ينكسر فوق عمل الآخرين.
- صيغة الرسالة `<area>: <what and why>` (مثل `docs: sync README with the export routes`) اقتراح وليست قاعدة فريق (**⚠ يحتاج تأكيد**).

## 3. إذا رُفض الرفع

سبقك أحد بالرفع. لا تستخدم force-push على `main`.

```powershell
git pull --rebase origin main
# عند حدوث تعارض: عدّل الملفات ثم
git add <resolved-file>
git rebase --continue
php vendor\bin\phpunit
git push origin main
```

للتراجع عن rebase ساء: `git rebase --abort`.

## 4. بعد تشغيل سكربت PowerShell للتعديل

سكربتات التعديل (`apply-<item>.ps1`) تغيّر ملفات موجودة. شغّله أولاً مع `-DryRun` ثم فعلياً، ثم اقرأ `git diff` وأضف إلى الـcommit الملفات التي غيّرها السكربت فقط. السكربتات وملفات zip التسليم وملاحظات `DELIVERY-*.md` مواد تسليم وليست كود التطبيق؛ وهل مكانها في المستودع قرار للفريق (**⚠ يحتاج تأكيد**). وهي حالياً في جذر المشروع.

## 5. لا تُرفع أبداً

| ماذا | السبب |
|---|---|
| `.env` | أسرار؛ وهو في `.gitignore` |
| `vendor/` و`node_modules/` | يُعاد بناؤهما بـ`composer install` و`npm ci`؛ وكلاهما في `.gitignore` |
| `*.bak` و`_bak/` و`_reference/` | مخلّفات يجب حذفها قبل النشر ([قائمة النشر](publishing-checklist.ar.md)) |
| `storage/logs/*.log` و`.idea/` و`storage/framework/cache/mpdf/` | ملفات خاصة بالجهاز |

ملف `.gitignore` يتجاهل `/vendor` و`/node_modules` و`/.env` و`/.phpunit.result.cache` و`*.zip` و`apply-*.ps1` و`DELIVERY-*.md` و`suite*.log` و`/_bak` و`/_reference` وغيرها (بندان مكرران: انظر [repo-cleanup.md](repo-cleanup.md)). أما ملفات `*.bak` ومجلدات `backup-*` فلا يتجاهلها Git، فلا تضفها في `git add`. اعرف ما يراه Git بـ`git status`، ولتتأكد أن ملفاً غير متتبَّع استخدم `git ls-files .env` (لا يطبع شيئاً).

## 6. التراجع والاستعراض

```powershell
git restore <file>                   # تجاهل تعديلك غير المحفوظ في ملف
git restore --staged <file>          # أخرج ملفاً من التحضير مع إبقاء التعديل
git log --oneline -n 10              # آخر عشرة commits
git show <commit>                    # ماذا غيّر commit
git revert <commit>                  # ألغِ commit مرفوعاً بـcommit جديد
```

## 7. المجلدات الفارغة

Git لا يخزّن المجلدات الفارغة. لذلك قد تفتقد النسخة المستنسخة حديثاً `storage/framework/views` فتتوقف الاختبارات برسالة *Please provide a valid cache path*. الحل في القسم 13 من دليل التشغيل وفي "الاختبارات" في [README](README.ar.md).
