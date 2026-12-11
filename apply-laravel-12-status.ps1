<#
.SYNOPSIS
  تحديث سطر بسمة في docs/status.md (سطر واحد، ومش بيلمس أي سطر تاني ولا "آخر تحديث").

.DESCRIPTION
  نفس القاعدة: التعديل لازم يطابق مرة واحدة بالظبط، وإلا ميكتبش حاجة.
#>
[CmdletBinding()]
param(
    [string]$Root = (Get-Location).Path
)

$ErrorActionPreference = 'Stop'

$file = 'docs/status.md'
$old  = 'بسمة | التوصيلات والترقية | سبيكة معتمدة، مستنية الزيب | زيب المشروع'
$new  = 'بسمة | التوصيلات والترقية | مراجعة التسجيل خلصت (مفيش تسجيل ناقص). جلسة ترقية Laravel 12.74 جاهزة في نسخة منفصلة (سكربت + خطة)، لسه ما اتطبقتش | تطبيق الترقية على النسخة المنفصلة وإرجاع نتيجة phpunit وcomposer audit'

function Get-Count([string]$Text, [string]$Needle) {
    return ([regex]::Matches($Text, [regex]::Escape($Needle))).Count
}

$path = Join-Path $Root $file
if (-not (Test-Path -LiteralPath $path)) {
    Write-Host "الملف مش موجود: $file" -ForegroundColor Red
    exit 1
}

$b   = [System.IO.File]::ReadAllBytes($path)
$bom = ($b.Length -ge 3 -and $b[0] -eq 0xEF -and $b[1] -eq 0xBB -and $b[2] -eq 0xBF)
$enc = New-Object System.Text.UTF8Encoding($bom)
$text = [System.IO.File]::ReadAllText($path, $enc)

$o = Get-Count $text $old
$n = Get-Count $text $new
if ($o -eq 0 -and $n -eq 1) {
    Write-Host "السطر متحدّث قبل كده." -ForegroundColor Yellow
    exit 0
}
if ($o -ne 1) {
    Write-Host "وقفت من غير ما أكتب: السطر القديم طابق $o مرة (المطلوب مرة واحدة). حد غيّر سطري أو الملف اتغيّر." -ForegroundColor Red
    exit 1
}

[System.IO.File]::WriteAllText($path, $text.Replace($old, $new), $enc)
$check = [System.IO.File]::ReadAllText($path, $enc)
if ((Get-Count $check $new) -ne 1 -or (Get-Count $check $old) -ne 0) {
    Write-Host "تحذير: التحقق بعد الكتابة فشل. راجع الملف." -ForegroundColor Red
    exit 1
}
Write-Host "اتعدّل: $file" -ForegroundColor Green
exit 0
