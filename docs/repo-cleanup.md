# Repo cleanup: قايمة الحذف

آخر تحديث: 16 ديسمبر 2026 · لقطة `wm-2d63f72`. الملف ده قايمة بس: أنا (التوثيق) ما مسحتش حاجة. الأوامر بتتنفّذ من جذر المشروع بعد ما `git status` يكون نضيف. اتأكد من كل بند بـ`git ls-files <path>` قبل `git rm`، لأن اللقطة اللي اتفحصت من غير `.git`.

القايمة مقترحات للمراجعة، مش خطوات مطلوبة لتطبيق باتش التوثيق. لا تنفّذ حذف قبل مراجعة الملفات والروابط. بعد ما تخلّص: `git status` ثم `php vendor/bin/phpunit` (مفيش كود اتأثر، بس للتأكيد).

## 1. توثيق داخلي وقديم (جوه `docs/`)

```bash
git rm docs/team/README.md
git rm docs/README.en.md
git rm docs/verification-report.md docs/qa/incomplete-triage.md
git rm docs/handoff/amal-client-page-note.md docs/handoff/amal-delivery-note-t01-t04.md docs/handoff/amal-security-pass-note.md
git rm docs/handoff/docs-delivery-note.md docs/handoff/salma-delivery-note.md
git rm docs/handoff/ticket-status-translations.txt
git rm docs/closure-2026-12-15.md
```

- `docs/team/README.md`: ملاحظة بناء، مالهاش لازمة.
- `docs/README.en.md`: stub بيحيل لـ`README.md`.
- أول سطرين `verification-report` و`incomplete-triage`: النسخ المؤرشفة في `docs/archive/` هي الباقية.
- باقي `handoff/*` اللي فوق: ملاحظات تسليم لمرحلة خلصت.
- `closure-2026-12-15.md`: سجل إقفال تاريخي. احتفظ بيه لو عايز السجل.

### قرار (مش حذف أوتوماتيك)

| الملف | القرار المقترح | ليه |
|---|---|---|
| `docs/handoff/basma-auth-infra.md`, `components.md`, `dashboard.md`, `main-account.md`, `qa.md`, `reports.md`, `sprints-lookup-overview.md`, `tasks-spec.md`, `tasks-team-scope.md`, `tasks.md`, `wiring-and-upgrade.md` | انقلهم لـ`docs/archive/` أو احذفهم بعد ما تقراهم | سجل بناء، ممكن يبقوا قديمين. المصدر دلوقتي `docs/architecture.md` و`docs/status.md`. |
| `docs/qa/*` (ما عدا `incomplete-triage.md`) | راجعهم مع صاحب الجودة | بعضهم بيوصف S-01 كأنه مانع، وده قديم. `dependency-audit.md` اتصحّح فيه الاسم بس. |
| `docs/upgrade/laravel-12.md` | احتفظ بيه أو أرشفه | سجل ترقية؛ اتصحّح فيه الاسم القديم. |

## 2. الأرشيف نفسه

```bash
git rm -r docs/archive
```

بعد ما تتأكد إن محدش محتاج التقارير القديمة. لو حذفت الأرشيف، شيل سطر الأرشيف من `docs/backlog.md` ومن جدول المستندات في `README.md`.

## 3. الجذر

```bash
git rm --ignore-unmatch DELIVERY-*.md apply-*.ps1 make-zip.ps1 STRUCTURE.md
git rm --ignore-unmatch suite.log suite-4d07a63.log suite-final.log
git rm -r --ignore-unmatch backup-category-enum-20261216-045558 backup-category-enum-20261216-045720
git rm -r --ignore-unmatch _bak _reference
git rm --ignore-unmatch *.zip *.pdf
```

| المسار | ملاحظة |
|---|---|
| `DELIVERY-*.md`, `apply-*.ps1` | ما اتلقوش في اللقطة، لكن `.gitignore` بيتجاهلهم؛ اللي اتعمل `git add -f` ممكن يكون في المستودع. `--ignore-unmatch` آمن. |
| `_bak/`, `_reference/`, `*.zip`, `*.pdf` | نفس الكلام: مش في اللقطة. |
| `make-zip.ps1` | سكربت تغليف محلي. احتفظ بيه لو لسه بتستخدمه. |
| `STRUCTURE.md` | دليل أسلوب لمشروع تاني ("Ecommerce")، مش بتاع المشروع ده. |
| سجلات `suite*.log` | أرشيف تشغيلات سابقة. راجع [حالة المشروع](status.md) لأحدث نتيجة مسجّلة قبل حذف أي سجل. |
| `backup-category-enum-20261216-045558/` و`...045720/` | نسختين احتياطيتين (42 ملف كل واحدة) من تغيير `TicketCategory`. الكود الحالي هو الأصل. |
| `bootstrap/cache/packages.php` و`services.php` | بتتولد تلقائيًا؛ لو متتبّعة: `git rm --cached bootstrap/cache/packages.php bootstrap/cache/services.php`. |

## 4. `.gitignore`: تكرار

الملف الحالي فيه البنود دي مرتين: `apply-*.ps1` و`*-refactor/`. شيل التانية بس. البنود الباقية (`/vendor`، `/node_modules`، `/.env`، `/.phpunit.result.cache`، `*.zip`، `DELIVERY-*.md`، `tests-*.txt`، `/.idea`، `/_bak`، `/_reference`، `/.apply-backup`، `suite*.log`، `.mena-backup-*/`، `.basma-backup/`) فضلها. ملاحظة: الملف مش ضمن ملفاتي، فالتعديل بإيدك.

أضف لو عايز: `/backup-category-enum-*/`.

## 5. بعد الحذف

- شيل أي لينك لملفات اتمسحت من `docs/README.ar.md` و`README.md` (جدول المستندات).
- حدّث `docs/handoff/docs.md` (جدول التسليم) و`docs/status.md`.
