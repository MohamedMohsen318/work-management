<#
.SYNOPSIS
  تحديث خطة الترقية وhandoff بنتيجة التطبيق الفعلي، وتصحيح وصف النسخة المنفصلة (المجلدات الفاضية).

.DESCRIPTION
  تعديلات سطر بسطر في ملفين:
    docs/upgrade/laravel-12.md
    docs/handoff/wiring-and-upgrade.md
  كل تعديل لازم يطابق مرة واحدة بالظبط. لو أي تعديل ما طابقش في أي ملف: بيوقف من غير ما يكتب في ولا ملف.
  لو التعديل متطبق قبل كده بيتخطاه. بيحافظ على نهاية السطر (LF أو CRLF) في كل ملف.
#>
[CmdletBinding()]
param(
    [string]$Root = (Get-Location).Path
)

$ErrorActionPreference = 'Stop'

$edits = @(
    @{
        File = 'docs/upgrade/laravel-12.md'
        Old  = '2. بيعمل **نسخة منفصلة** جنب المشروع (`<المشروع>-laravel12`)، من غير `vendor` و`node_modules` و`.git` و`storage/logs` و`storage/framework/(views|cache|sessions)` و`.env`، ويقارن كل ملف بالـhash.'
        New  = @('2. بيعمل **نسخة منفصلة** جنب المشروع (`<المشروع>-laravel12`)، من غير `vendor` و`node_modules` و`.git` ومحتوى `storage/logs` و`storage/framework/(views|cache|sessions)` و`.env`، ويقارن كل ملف بالـhash، وبعدها **يعمل المجلدات الفاضية** (`storage/logs` و`storage/framework/views` و`storage/framework/cache/data` و`storage/framework/sessions` و`bootstrap/cache`) عشان Blade والـsessions والـcache يلاقوا مكان يكتبوا فيه. (من غيرها كل اختبار HTTP بيرجع 500. لو عندك نسخة اتعملت بالسكربت القديم: اعمل المجلدات دي بإيدك قبل `phpunit`.)')
    },
    @{
        File = 'docs/upgrade/laravel-12.md'
        Old  = '## 6) الرجوع'
        New  = @(
            '## نتيجة التطبيق الفعلي (11 ديسمبر 2026)',
            '',
            '(الأرقام من تقرير صاحب المشروع. أنا ما شغّلتش composer ولا phpunit.)',
            '- النسخة المنفصلة والنسخة الاحتياطية اتعملوا زي الوصف، والأصل ما اتلمسش لحد ما الترقية اتأكدت.',
            '- الـdry-run: Laravel من 11.57.2 إلى 12.77.0 مع تحديثات Symfony وGuzzle بس، ومفيش تعارض. `composer.lock` كان موجود فالتحديث كان Laravel بس مش كل الحزم.',
            '- `ConcurrencyTest`: التوقع اتأكد (الاختبار بيوقّع MySQL فعلًا). الإصلاح `Schema::getTables(DB::connection()->getDatabaseName())` اتطبّق وبقى 7 من 7 أخضر.',
            '- ثغرة في السكربت: النسخة المنفصلة كانت بتطلع من غير `storage/framework/(views|cache|sessions)` و`storage/logs`، فكل اختبار HTTP كان بيرجع 500. اتصلحت (السكربت بيعمل المجلدات الفاضية).',
            '- النتيجة على الأصل: **1280 اختبار، 7347 assertion، صفر فشل وصفر error**، من غير أي تعديل كود عشان يشتغل على 12.',
            '',
            '## 6) الرجوع'
        )
    },
    @{
        File = 'docs/handoff/wiring-and-upgrade.md'
        Old  = '### 1) جلسة الترقية لـLaravel 12.74 (جاهزة، لسه ما اتطبقتش)'
        New  = @('### 1) جلسة الترقية لـLaravel 12.74 (اتطبّقت واتأكدت عند صاحب المشروع)')
    },
    @{
        File = 'docs/handoff/wiring-and-upgrade.md'
        Old  = '- لقطة جديدة قبل الترقية: `tests/Feature/Qa/ConcurrencyTest.php` بيستخدم `Schema::getTables()` وده سلوكه اتغيّر في 12 (البند 5 في خطة الترقية). صاحب الملف: نور.'
        New  = @(
            '- لقطة جديدة قبل الترقية: `tests/Feature/Qa/ConcurrencyTest.php` بيستخدم `Schema::getTables()` وده سلوكه اتغيّر في 12 (البند 5 في خطة الترقية). صاحب الملف: نور.',
            '- نتيجة التطبيق (من تقرير صاحب المشروع): Laravel 11.57.2 ← 12.77.0 من غير تعارض، و1280 اختبار / 7347 assertion، صفر فشل وصفر error، من غير تعديل كود. تفاصيلها في `docs/upgrade/laravel-12.md`.',
            '- ثغرة في السكربت اتصلحت: النسخة المنفصلة كانت بتطلع من غير `storage/framework/(views|cache/data|sessions)` و`storage/logs` فكل اختبار HTTP كان بيرجع 500. السكربت الجديد بيعمل المجلدات دي فاضية.'
        )
    },
    @{
        File = 'docs/handoff/wiring-and-upgrade.md'
        Old  = '1. تطبيق جلسة الترقية على النسخة المنفصلة (على جهاز صاحب المشروع) وإرجاع نتيجة `phpunit` و`composer audit` و`route:list`. أي فشل أو حزمة اتحدّثت زيادة يرجعلي بالمخرجات.'
        New  = @('1. خلص: الترقية اتطبّقت على الأصل واتأكدت (انظر فوق). مفيش حاجة مستنياها منها.')
    },
    @{
        File = 'docs/handoff/wiring-and-upgrade.md'
        Old  = '   - `Schema::getTables(DB::connection()->getDatabaseName())` في `tests/Feature/Qa/ConcurrencyTest.php` (دالة `emptyEveryTable`).'
        New  = @('   - `Schema::getTables(DB::connection()->getDatabaseName())` في `tests/Feature/Qa/ConcurrencyTest.php` (دالة `emptyEveryTable`). اتطبّق عند صاحب المشروع، 7 من 7 أخضر.')
    },
    @{
        File = 'docs/handoff/wiring-and-upgrade.md'
        Old  = '(المتوقع 1251 اختبار / 7190 assertion أخضر، وبعده بالترتيب في `docs/upgrade/laravel-12.md` البند 3.)'
        New  = @('(الأساس الجديد بعد الترقية: 1280 اختبار / 7347 assertion أخضر.)')
    }
)

function Get-Count([string]$Text, [string]$Needle) {
    return ([regex]::Matches($Text, [regex]::Escape($Needle))).Count
}

# --- قراءة كل ملف مرة واحدة ---
$files = @{}
foreach ($f in ($edits | ForEach-Object { $_.File } | Select-Object -Unique)) {
    $path = Join-Path $Root $f
    if (-not (Test-Path -LiteralPath $path)) { Write-Host "الملف مش موجود: $f" -ForegroundColor Red; exit 1 }
    $b   = [System.IO.File]::ReadAllBytes($path)
    $bom = ($b.Length -ge 3 -and $b[0] -eq 0xEF -and $b[1] -eq 0xBB -and $b[2] -eq 0xBF)
    $enc = New-Object System.Text.UTF8Encoding($bom)
    $text = [System.IO.File]::ReadAllText($path, $enc)
    $nl = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }
    $files[$f] = [pscustomobject]@{ Path = $path; Enc = $enc; Text = $text; Nl = $nl; Dirty = $false }
}

# --- المرحلة 1: تحقق من كل التعديلات من غير كتابة ---
$problems = @()
$todo = @()
foreach ($e in $edits) {
    $st = $files[$e.File]
    $newText = ($e.New -join $st.Nl)
    $nNew = Get-Count $st.Text $newText
    $nOld = Get-Count $st.Text $e.Old
    if ($nNew -eq 1) { Write-Host "متطبق قبل كده: $($e.File)" -ForegroundColor Yellow; continue }
    if ($nOld -eq 1 -and $nNew -eq 0) { $todo += [pscustomobject]@{ File = $e.File; Old = $e.Old; New = $newText }; continue }
    $problems += "$($e.File): '" + $e.Old.Substring(0, [Math]::Min(50, $e.Old.Length)) + "...' طابق $nOld مرة (المطلوب مرة واحدة بالظبط)."
}
if ($problems.Count -gt 0) {
    Write-Host "وقفت من غير ما أكتب في أي ملف:" -ForegroundColor Red
    $problems | ForEach-Object { Write-Host "  - $_" -ForegroundColor Red }
    exit 1
}

# --- المرحلة 2: الكتابة ---
foreach ($t in $todo) {
    $st = $files[$t.File]
    $st.Text = $st.Text.Replace($t.Old, $t.New)
    $st.Dirty = $true
}
foreach ($k in $files.Keys) {
    $st = $files[$k]
    if (-not $st.Dirty) { continue }
    [System.IO.File]::WriteAllText($st.Path, $st.Text, $st.Enc)
    $check = [System.IO.File]::ReadAllText($st.Path, $st.Enc)
    foreach ($t in ($todo | Where-Object { $_.File -eq $k })) {
        if ((Get-Count $check $t.New) -ne 1) { Write-Host "تحذير: التحقق بعد الكتابة فشل في $k." -ForegroundColor Red; exit 1 }
    }
    Write-Host "اتعدّل: $k" -ForegroundColor Green
}
exit 0
