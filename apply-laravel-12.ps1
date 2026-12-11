<#
.SYNOPSIS
  جلسة ترقية Laravel إلى 12.74: بتتعمل في نسخة منفصلة من المشروع، والمشروع الأصلي مبيتلمسش.

.DESCRIPTION
  بيعمل بالترتيب ده، وبيوقف عند أول مشكلة:
   1) يتأكد (قراءة بس) إن سطر laravel/framework في composer.json بيطابق مرة واحدة بالظبط. لو لأ: يوقف، ومفيش ولا مجلد اتعمل.
   2) يعمل نسخة منفصلة من المشروع (من غير vendor وnode_modules و.git ومحتوى logs والـcache والـviews والـsessions و.env) في -WorkDir، ويقارن كل ملف بالـhash،
      ويعمل المجلدات الفاضية اللازمة: storage/logs وstorage/framework/(views|cache/data|sessions) وbootstrap/cache.
   3) نسخة احتياطية من الأصل (composer.json وcomposer.lock وbootstrap/app.php وbootstrap/providers.php وconfig وapp/Providers)
      في -BackupDir، بنفس التحقق بالـhash، قبل أي تعديل.
   4) يعدّل composer.json في النسخة المنفصلة بس: "laravel/framework": "^11.31" ← "^12.74".
   5) يطبع الأوامر. مش بيشغّل composer ولا phpunit.
  composer.lock بيتولّد من composer update جوه النسخة المنفصلة، ومش بيتعدّل بالسكربت.

.PARAMETER Root
  جذر المشروع الأصلي (الافتراضي: المجلد الحالي).
.PARAMETER WorkDir
  مكان النسخة المنفصلة (الافتراضي: <Root>-laravel12 جنب المشروع). لازم يكون مش موجود.
.PARAMETER BackupDir
  مكان النسخة الاحتياطية (الافتراضي: <Root>-laravel12-backup-<تاريخ-وقت> جنب المشروع). لازم يكون مش موجود.
.PARAMETER CopyEnv
  ينسخ ملف .env للنسخة المنفصلة (بيانات اتصال MySQL للاختبارات). افتراضيًا مش بيتنسخ.
#>
[CmdletBinding()]
param(
    [string]$Root = (Get-Location).Path,
    [string]$WorkDir = '',
    [string]$BackupDir = '',
    [switch]$CopyEnv
)

$ErrorActionPreference = 'Stop'

$edit = @{
    File = 'composer.json'
    Old  = '"laravel/framework": "^11.31",'
    New  = '"laravel/framework": "^12.74",'
}
$backupItems  = @('composer.json', 'composer.lock', 'bootstrap/app.php', 'bootstrap/providers.php', 'config', 'app/Providers')
$excludeTop   = @('vendor', 'node_modules', '.git')
$excludeRel   = @('storage/logs', 'storage/framework/views', 'storage/framework/cache', 'storage/framework/sessions')

function Get-Count([string]$Text, [string]$Needle) {
    return ([regex]::Matches($Text, [regex]::Escape($Needle))).Count
}
function Test-Bom([string]$Path) {
    $b = [System.IO.File]::ReadAllBytes($Path)
    return ($b.Length -ge 3 -and $b[0] -eq 0xEF -and $b[1] -eq 0xBB -and $b[2] -eq 0xBF)
}
function Get-Rel([string]$Full, [string]$Base) {
    return (($Full.Substring($Base.Length)).TrimStart('\', '/') -replace '\\', '/')
}
function Test-Excluded([string]$Rel, [bool]$KeepEnv) {
    $first = ($Rel -split '/')[0]
    foreach ($t in $excludeTop) { if ($first -ieq $t) { return $true } }
    foreach ($r in $excludeRel) { if ($Rel -ieq $r -or $Rel.StartsWith($r + '/', [System.StringComparison]::OrdinalIgnoreCase)) { return $true } }
    if ((-not $KeepEnv) -and $Rel -ieq '.env') { return $true }
    return $false
}
function Get-ProjectFiles([string]$Base, [bool]$KeepEnv) {
    $files = New-Object System.Collections.Generic.List[object]
    $queue = New-Object System.Collections.Generic.Queue[string]
    $queue.Enqueue($Base)
    while ($queue.Count -gt 0) {
        $dir = $queue.Dequeue()
        foreach ($child in (Get-ChildItem -LiteralPath $dir -Force)) {
            $rel = Get-Rel $child.FullName $Base
            if (Test-Excluded $rel $KeepEnv) { continue }
            if ($child.PSIsContainer) { $queue.Enqueue($child.FullName) } else { $files.Add($child) }
        }
    }
    return $files
}
function Copy-Verified([object[]]$Files, [string]$FromBase, [string]$ToBase) {
    $bad = @()
    foreach ($f in $Files) {
        $rel = Get-Rel $f.FullName $FromBase
        $dst = Join-Path $ToBase $rel
        New-Item -ItemType Directory -Path (Split-Path -Path $dst -Parent) -Force | Out-Null
        Copy-Item -LiteralPath $f.FullName -Destination $dst -Force
        if (-not (Test-Path -LiteralPath $dst) -or (Get-FileHash -LiteralPath $f.FullName).Hash -ne (Get-FileHash -LiteralPath $dst).Hash) {
            $bad += $rel
        }
    }
    return $bad
}

# --- 0) مسارات ---
if (-not (Test-Path -LiteralPath $Root)) { Write-Host "المشروع مش موجود: $Root" -ForegroundColor Red; exit 1 }
$rootFull = (Resolve-Path -LiteralPath $Root).Path.TrimEnd('\', '/')
$parent   = Split-Path -Path $rootFull -Parent
$leaf     = Split-Path -Path $rootFull -Leaf
$stamp    = Get-Date -Format 'yyyyMMdd-HHmmss'
if ($WorkDir -eq '')   { $WorkDir   = Join-Path $parent ($leaf + '-laravel12') }
if ($BackupDir -eq '') { $BackupDir = Join-Path $parent ($leaf + '-laravel12-backup-' + $stamp) }
$sep = [System.IO.Path]::DirectorySeparatorChar
foreach ($p in @($WorkDir, $BackupDir)) {
    $full = [System.IO.Path]::GetFullPath($p)
    if ($full.StartsWith($rootFull + $sep, [System.StringComparison]::OrdinalIgnoreCase)) {
        Write-Host "المسار ده جوه المشروع الأصلي ومينفعش: $p" -ForegroundColor Red; exit 1
    }
    if (Test-Path -LiteralPath $p) {
        Write-Host "المجلد موجود قبل كده، مش هكتب فوقه: $p" -ForegroundColor Red; exit 1
    }
}

# --- 1) تحقق من التعديل (قراءة بس) ---
$srcJson = Join-Path $rootFull $edit.File
if (-not (Test-Path -LiteralPath $srcJson)) { Write-Host "الملف مش موجود: $($edit.File)" -ForegroundColor Red; exit 1 }
$bom  = Test-Bom $srcJson
$text = [System.IO.File]::ReadAllText($srcJson, (New-Object System.Text.UTF8Encoding($bom)))
$old  = Get-Count $text $edit.Old
$new  = Get-Count $text $edit.New
if ($old -eq 0 -and $new -eq 1) { Write-Host "الترقية متطبقة في composer.json الأصلي بالفعل. مفيش حاجة أعملها." -ForegroundColor Yellow; exit 0 }
if ($old -ne 1 -or $new -ne 0) {
    Write-Host "وقفت من غير ما أعمل أي مجلد أو ملف: السطر القديم طابق $old مرة والجديد $new مرة (المطلوب: القديم مرة واحدة بالظبط)." -ForegroundColor Red
    exit 1
}

# --- 2) النسخة المنفصلة ---
$files = Get-ProjectFiles $rootFull ([bool]$CopyEnv)
$bad = Copy-Verified $files $rootFull $WorkDir
if ($bad.Count -gt 0) {
    Write-Host "النسخة المنفصلة ما طابقتش. وقفت، وبمسح المجلد اللي أنا عملته ($WorkDir):" -ForegroundColor Red
    $bad | Select-Object -First 20 | ForEach-Object { Write-Host "  - $_" -ForegroundColor Red }
    Remove-Item -LiteralPath $WorkDir -Recurse -Force
    exit 1
}
# المجلدات الفاضية اللي لازم تتعمل (Blade والـcache والـsessions واللوج): من غيرها كل اختبار HTTP بيرجع 500.
foreach ($d in @('storage/logs', 'storage/framework/views', 'storage/framework/cache/data', 'storage/framework/sessions', 'bootstrap/cache')) {
    New-Item -ItemType Directory -Path (Join-Path $WorkDir $d) -Force | Out-Null
}
Write-Host ("نسخة منفصلة: {0} ({1} ملف)" -f $WorkDir, $files.Count) -ForegroundColor Cyan
if (-not $CopyEnv) { Write-Host "ملاحظة: .env ما اتنسخش (استخدم -CopyEnv لو الاختبارات محتاجة بيانات اتصال MySQL منه)." -ForegroundColor Yellow }

# --- 3) نسخة احتياطية من الأصل قبل أي تعديل ---
New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null
$backupFail = @()
foreach ($item in $backupItems) {
    $src = Join-Path $rootFull $item
    if (-not (Test-Path -LiteralPath $src)) {
        Write-Host "تنبيه: $item مش موجود في الأصل، فمفيش نسخة منه." -ForegroundColor Yellow
        continue
    }
    if ((Get-Item -LiteralPath $src).PSIsContainer) { $srcFiles = @(Get-ChildItem -LiteralPath $src -Recurse -File -Force) }
    else { $srcFiles = @(Get-Item -LiteralPath $src) }
    $backupFail += @(Copy-Verified $srcFiles $rootFull $BackupDir)
}
if ($backupFail.Count -gt 0) {
    Write-Host "النسخة الاحتياطية ما طابقتش. وقفت من غير ما أعدّل:" -ForegroundColor Red
    $backupFail | ForEach-Object { Write-Host "  - $_" -ForegroundColor Red }
    exit 1
}
Write-Host "نسخة احتياطية: $BackupDir" -ForegroundColor Cyan

# --- 4) التعديل في النسخة المنفصلة بس ---
$dstJson = Join-Path $WorkDir $edit.File
$dText = [System.IO.File]::ReadAllText($dstJson, (New-Object System.Text.UTF8Encoding($bom)))
if ((Get-Count $dText $edit.Old) -ne 1) { Write-Host "وقفت: السطر ما طابقش مرة واحدة في النسخة المنفصلة." -ForegroundColor Red; exit 1 }
[System.IO.File]::WriteAllText($dstJson, $dText.Replace($edit.Old, $edit.New), (New-Object System.Text.UTF8Encoding($bom)))
$chk = [System.IO.File]::ReadAllText($dstJson, (New-Object System.Text.UTF8Encoding($bom)))
if ((Get-Count $chk $edit.New) -ne 1 -or (Get-Count $chk $edit.Old) -ne 0) {
    Write-Host "تحذير: التحقق بعد الكتابة فشل في $dstJson." -ForegroundColor Red; exit 1
}
Write-Host "اتعدّل (في النسخة المنفصلة بس): composer.json" -ForegroundColor Green

# --- 5) الخطوات الجاية ---
Write-Host ""
Write-Host "الأوامر (بتتشغّل جوه النسخة المنفصلة، مش هنا):" -ForegroundColor Cyan
Write-Host "  cd `"$WorkDir`""
Write-Host "  composer update laravel/framework --with-dependencies --dry-run"
Write-Host "  composer update laravel/framework --with-dependencies"
Write-Host "  (لو composer رفض: كرّر بـ --with-all-dependencies بدل --with-dependencies)"
Write-Host "الأصل ما اتغيّرش. لو النتيجة تمام، الملفين اللي بيرجعوا للأصل: composer.json و composer.lock."
Write-Host "للإلغاء: امسح $WorkDir. النسخة الاحتياطية في $BackupDir."
Write-Host "التفاصيل والتحقق: docs/upgrade/laravel-12.md"
exit 0
