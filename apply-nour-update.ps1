# apply-nour-update.ps1: records the team's results (audit clean, risky identified, 135 incomplete) in the QA docs. Docs only.
#
# Safe by design:
#   - every edit must match EXACTLY ONCE, otherwise NOTHING is written (in any file) and the script says which edit failed;
#   - idempotent: an edit whose new text is already there is reported as "already applied" and skipped, so a second run is harmless;
#   - -DryRun shows what would happen and writes nothing.
# Run it from the project root (the folder that holds composer.json), after unzipping nour-update.zip there (it must run after apply-nour.ps1):
#     powershell -ExecutionPolicy Bypass -File apply-nour-update.ps1 -DryRun
#     powershell -ExecutionPolicy Bypass -File apply-nour-update.ps1
# Line endings (LF or CRLF) of every file are kept. Files are read and written as UTF-8 without BOM.
# This file is saved as UTF-8 with a BOM on purpose, so Windows PowerShell reads it correctly.

param(
    [string]$Root = (Get-Location).Path,
    [switch]$DryRun
)

$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)
$edits = New-Object System.Collections.ArrayList

function Add-Edit([string]$File, [string]$Name, [string]$Old, [string]$New) {
    [void]$script:edits.Add(@{ File = $File; Name = $Name; Old = $Old; New = $New })
}

Add-Edit 'docs/qa/qa-signoff.md' 'signoff: numbers' @'
**1280 اختبار، 7347 assertion، 0 فشل، 0 error، 139 incomplete، 1 risky.**
'@ @'
**1277 اختبار، 7356 assertion، 0 فشل، 0 error، 135 incomplete، 1 risky** (بعد `apply-nour.ps1`).
'@
Add-Edit 'docs/qa/qa-signoff.md' 'signoff: blocker 2' @'
| 2 | **`composer audit` ما اتنفّذش** (packagist محجوب عندي). مفيش حكم على الاعتمادات | `dependency-audit.md` | الفريق يشغّله وأنا أصنّف |
'@ @'
| 2 | ~~`composer audit`~~ **اتقفل (11 ديسمبر):** الفريق شغّل `composer audit --locked` ورجع "No security vulnerability advisories found" | `dependency-audit.md` | - |
'@
Add-Edit 'docs/qa/qa-signoff.md' 'signoff: blocker 3' @'
| 3 | **1 risky مجهول** | `incomplete-triage.md` قسم 5 | الفريق يديني الاسم |
'@ @'
| 3 | ~~risky~~ **اتحدد:** `ComponentsGalleryConventionsTest::test_every_snippet_compiles_to_valid_php` سطر 132 "did not perform any assertions"، وإصلاحه سطر واحد عند كريمة (مش مانع أمني، بس لازم يخضر قبل التوقيع) | `incomplete-triage.md` قسم 5 | كريمة |
'@
Add-Edit 'docs/qa/qa-signoff.md' 'signoff: unsure 5' @'
5. **الاعتمادات:** مش مفحوصة (`composer audit`).
'@ @'
5. **الاعتمادات:** `composer audit --locked` نضيف (تشغيل الفريق). ده بيغطي الثغرات المنشورة بس، مش ثغرات لسه ما اتنشرتش ولا الكود نفسه.
'@
Add-Edit 'docs/qa/qa-signoff.md' 'signoff: unsure 6' @'
6. **الـrisky.**
'@ @'
6. **الـrisky:** اتحدد، وكريمة بتصلّحه.
'@
Add-Edit 'docs/qa/qa-signoff.md' 'signoff: remaining blocker' @'
## الحكم

'@ @'
## الحكم
**تحديث 11 ديسمبر (13:34):** المانع المتبقي الجوهري واحد: **S-01** (T-01/T-02 + D-2). الـaudit نضيف والـrisky متحدد ومعاه صاحب. الفرز اتقبل وبقى قايمة شغل: 133 خلية، أمل (39) الأول، وS-01 بعد شغل الخلايا.

'@
Add-Edit 'docs/qa/dependency-audit.md' 'audit: result' @'
## النتيجة: **ما اتنفّذش، مفيش حكم**
`composer audit` بيسأل packagist عن الثغرات، والـsandbox عندي ما بيوصّلش `repo.packagist.org` (رد 403 من الـproxy). فمقدرش أقول "مفيش ثغرات"، ولا أدوّر على مصدر تاني. **لازم الفريق يشغّله عندهم:**
'@ @'
## النتيجة: **نضيف** (تشغيل الفريق، 11 ديسمبر)
`composer audit --locked` رجّع: "No security vulnerability advisories found". ده بيغطي الثغرات المنشورة في الإصدارات المقفولة بس. التنفيذ كان عندهم لأن الـsandbox عندي ما بيوصّلش `repo.packagist.org`. الأمر (يتكرر بعد أي `composer update`):
'@
Add-Edit 'docs/qa/incomplete-triage.md' 'triage: risky resolved' @'
## 5) الـrisky (1 اختبار)

'@ @'
## 5) الـrisky (1 اختبار): اتحدد
**`ComponentsGalleryConventionsTest::test_every_snippet_compiles_to_valid_php` سطر 132: "This test did not perform any assertions". إصلاحه سطر واحد، وصاحبه كريمة (مش أنا).** النص القديم تحت للتاريخ:


'@
Add-Edit 'docs/handoff/qa.md' 'handoff: risky and results' @'
- الـrisky: ماعرفتش أحدده من غير تشغيل (مفيش اختبار من غير assertion في الفحص الثابت). محتاجة اسمه من الفريق.
'@ @'
- **بعد `apply-nour.ps1` (تشغيل الفريق، 11 ديسمبر 13:34):** 1277 اختبار، 7356 assertion، 0 فشل، **135 incomplete** (زي توقّعي)، 1 risky. ما ظهرش fail جديد من إصلاح اختبار التصدير.
- **`composer audit --locked`: نضيف.** ✔
- **الـrisky:** `ComponentsGalleryConventionsTest::test_every_snippet_compiles_to_valid_php` سطر 132 (من غير assertion). كريمة بتصلّحه.
- الفرز اتقبل وبقى قايمة الشغل: 133 خلية، أمل (39) الأول. **S-01 (التسجيل المفتوح) بعد شغل الخلايا، والمشرف هيرجع لي فيه.**
- للمشرف (مش عليا): S-13 `ext-intl`، وحذف `.bak` و`_bak` و`_reference` قبل النشر.
'@
Add-Edit 'docs/handoff/qa.md' 'handoff: standing point' @'
**الخطوة الجاية:** أول تسليم من أمل، وبعده أكتب اختبار
'@ @'
**الخطوة الجاية:** ستاند-باي لحد أول تسليم من أمل (39 خلية)، وبعده أكتب اختبار
'@

$problems = @()
$results = [ordered]@{}   # file -> @{ Text; Crlf; Changed }
$applied = 0
$already = 0

foreach ($edit in $edits) {
    $rel = $edit.File
    $path = Join-Path $Root ($rel.Replace('/', '\'))

    if (-not $results.Contains($rel)) {
        if (-not (Test-Path -LiteralPath $path)) {
            $problems += "$rel was not found (run the script from the project root)"
            $results[$rel] = $null
            continue
        }
        $raw = [System.IO.File]::ReadAllText($path, $utf8)
        $results[$rel] = @{ Text = $raw.Replace("`r`n", "`n"); Crlf = $raw.Contains("`r`n"); Changed = $false; Path = $path }
    }

    if ($null -eq $results[$rel]) { continue }

    $state = $results[$rel]
    $old = $edit.Old.Replace("`r`n", "`n")
    $new = $edit.New.Replace("`r`n", "`n")
    $newHits = [regex]::Matches($state.Text, [regex]::Escape($new)).Count
    $oldHits = [regex]::Matches($state.Text, [regex]::Escape($old)).Count

    if ($newHits -eq 1) {
        Write-Host ("  already applied : {0}  [{1}]" -f $edit.Name, $rel)
        $already++
    }
    elseif ($oldHits -eq 1 -and $newHits -eq 0) {
        $state.Text = $state.Text.Replace($old, $new)
        $state.Changed = $true
        Write-Host ("  will apply      : {0}  [{1}]" -f $edit.Name, $rel)
        $applied++
    }
    else {
        $problems += "'$($edit.Name)' in $rel matched old=$oldHits, new=$newHits times (old must match exactly once, or new must already be there)"
    }
}

if ($problems.Count -gt 0) {
    Write-Host 'STOPPED: nothing was written.' -ForegroundColor Red
    $problems | ForEach-Object { Write-Host " - $_" -ForegroundColor Red }
    exit 1
}

if ($DryRun) {
    Write-Host ("DRY RUN: {0} edit(s) would be applied, {1} already applied. Nothing was written." -f $applied, $already) -ForegroundColor Yellow
    exit 0
}

foreach ($rel in $results.Keys) {
    $state = $results[$rel]
    if ($state.Changed) {
        $text = if ($state.Crlf) { $state.Text.Replace("`n", "`r`n") } else { $state.Text }
        [System.IO.File]::WriteAllText($state.Path, $text, $utf8)
    }
}

Write-Host ("Done: {0} edit(s) applied, {1} already applied." -f $applied, $already) -ForegroundColor Green
