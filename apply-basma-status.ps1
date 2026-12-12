<#
.SYNOPSIS
  تحديث سطر بسمة في docs/status.md بحالة D-2 / S-01 (سطر واحد، مفيش لمس لأي سطر تاني).

.PARAMETER Root
  جذر المشروع (الافتراضي: المجلد الحالي).
.PARAMETER DryRun
  يطبع اللي هيحصل من غير ما يكتب.

.DESCRIPTION
  بيقبل واحد من النصوص القديمة المعروفة لسطري بشرط إن واحد بس منهم يطابق مرة واحدة. غير كده بيوقف من غير ما يكتب.
  تشغيله تاني بعد التطبيق مبيعملش حاجة.
#>
[CmdletBinding()]
param(
    [string]$Root = (Get-Location).Path,
    [switch]$DryRun
)

$ErrorActionPreference = 'Stop'

$file = 'docs/status.md'
$olds = @(
    'بسمة | التوصيلات والترقية | الترقية لـLaravel 12.77.0 اتطبّقت واتأكدت: 1280 اختبار / 7347 assertion أخضر من غير تعديل كود. مراجعة التسجيل خلصت (مفيش ناقص) | مفيش حاجة مستنياها حاليًا. أي تسجيل جديد يتبعتلي',
    'بسمة | التوصيلات والترقية | مراجعة التسجيل خلصت (مفيش تسجيل ناقص). جلسة ترقية Laravel 12.74 جاهزة في نسخة منفصلة (سكربت + خطة)، لسه ما اتطبقتش | تطبيق الترقية على النسخة المنفصلة وإرجاع نتيجة phpunit وcomposer audit',
    'بسمة | التوصيلات والترقية | سبيكة معتمدة، مستنية الزيب | زيب المشروع'
)
$new = 'بسمة | التوصيلات والترقية | D-2 / S-01 مسلّم: /register بيرجع 404، وإنشاء حساب العميل للأدمن بس (admin.clients.create)، وحسابات تجريبية في صندوق على صفحة الدخول. اتجرّب بالتشغيل الفعلي على MySQL | تسجيل routes/client-accounts.php في bootstrap/app.php وتعديلات الملفات برة نطاقي (في ملاحظة التسليم)، وبعدها الدومين الجاي: Reports'

function Get-Count([string]$Text, [string]$Needle) {
    return ([regex]::Matches($Text, [regex]::Escape($Needle))).Count
}

$path = Join-Path $Root $file
if (-not (Test-Path -LiteralPath $path)) { Write-Host "الملف مش موجود: $file" -ForegroundColor Red; exit 1 }

$b   = [System.IO.File]::ReadAllBytes($path)
$bom = ($b.Length -ge 3 -and $b[0] -eq 0xEF -and $b[1] -eq 0xBB -and $b[2] -eq 0xBF)
$enc = New-Object System.Text.UTF8Encoding($bom)
$text = [System.IO.File]::ReadAllText($path, $enc)

if ((Get-Count $text $new) -eq 1) { Write-Host "السطر متحدّث قبل كده." -ForegroundColor Yellow; exit 0 }

$hits = @()
foreach ($o in $olds) {
    $n = Get-Count $text $o
    if ($n -gt 1) { Write-Host "وقفت من غير ما أكتب: نص قديم طابق $n مرة." -ForegroundColor Red; exit 1 }
    if ($n -eq 1) { $hits += $o }
}
if ($hits.Count -ne 1) {
    Write-Host "وقفت من غير ما أكتب: سطري ما طابقش أي نص من المتوقعين (طابق $($hits.Count)). حد غيّره أو الملف اتغيّر." -ForegroundColor Red
    exit 1
}
if ($DryRun) { Write-Host "DryRun: هيتبدّل سطر بسمة في $file. مفيش حاجة اتكتبت." -ForegroundColor Cyan; exit 0 }

[System.IO.File]::WriteAllText($path, $text.Replace($hits[0], $new), $enc)
$check = [System.IO.File]::ReadAllText($path, $enc)
if ((Get-Count $check $new) -ne 1) { Write-Host "تحذير: التحقق بعد الكتابة فشل. راجع الملف." -ForegroundColor Red; exit 1 }
Write-Host "اتعدّل: $file" -ForegroundColor Green
exit 0
