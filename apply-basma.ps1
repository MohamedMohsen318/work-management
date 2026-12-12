<#
.SYNOPSIS
  D-2 / S-01 (بسمة): تطبيق ملفات التسليم على المشروع. الملفات اللي في الزيب بنفس مساراتها، والسكربت بيطبّقها.

.DESCRIPTION
  بيشتغل بالـhash مش بالنص: كل ملف موجود لازم يكون بالظبط الملف اللي اتبنى عليه التسليم (أو متطبق قبل كده).
   New     = ملف جديد: لو مش موجود بيتعمل، ولو موجود ومطابق = متطبق قبل كده، ولو موجود ومختلف = تعارض.
   Replace = ملف موجود بيتبدّل: لو مطابق للأصل بيتبدّل، ولو مطابق للجديد = متطبق قبل كده، غير كده = تعارض.
   Delete  = ملف بيتمسح: لو مطابق للأصل بيتمسح، ولو مش موجود = متطبق قبل كده، غير كده = تعارض.
  لو في أي تعارض بيوقف من غير ما يكتب أو يمسح أي حاجة. تشغيله تاني بعد التطبيق مبيعملش حاجة.
  المقارنة بتتجاهل فرق نهاية السطر (CRLF/LF). الملفات اللي بتتكتب بتتكتب كما هي في الزيب (LF).

.PARAMETER Root
  جذر المشروع (الافتراضي: المجلد الحالي).
.PARAMETER Source
  مكان ملفات التسليم (الافتراضي: مجلد السكربت، يعني جذر الزيب بعد فكّه).
.PARAMETER DryRun
  يطبع الخطة بس من غير ما يكتب أو يمسح أي حاجة.
#>
[CmdletBinding()]
param(
    [string]$Root = (Get-Location).Path,
    [string]$Source = $PSScriptRoot,
    [switch]$DryRun
)

$ErrorActionPreference = 'Stop'

$entries = @(
    @{ Kind = 'New'; Path = 'app/Http/Controllers/Admin/ClientAccountController.php'; OldHash = ''; NewHash = '84201a0b449fd0174d8e43fb6082029940b627612bbf286211e1be56f4d5c532' }
    @{ Kind = 'Replace'; Path = 'app/Http/Controllers/Auth/RegisterController.php'; OldHash = '1519d9c8b4385ce1e6e98e1aeac69e7cb627ac081fca3ad650fb42d569de2e2e'; NewHash = 'fad5f7db25eb5296417eb0dbf3a85a8756c392569819454531bf49735411c762' }
    @{ Kind = 'New'; Path = 'app/Http/Requests/Admin/ClientAccountRequest.php'; OldHash = ''; NewHash = '7bca4e229dac14c9ae9a438dbc7315c54103365f8c2aafeaca5a0e79d49edbbe' }
    @{ Kind = 'New'; Path = 'app/Services/Admin/ClientAccountService.php'; OldHash = ''; NewHash = '5084d19849f822844c278e50dcfa6a3d5aca880d7049e52a4436dfeab65cffae' }
    @{ Kind = 'New'; Path = 'config/demo.php'; OldHash = ''; NewHash = 'cb092edc58db93f0bf9f70c1e4d2cccbc728461f7a41435e03ef6de523a3c42a' }
    @{ Kind = 'New'; Path = 'lang/ar/client_accounts.php'; OldHash = ''; NewHash = 'a577cbefbb51bd162b46bca7fc3b0d657356997020358e3c5141f5cbf3e0bbc3' }
    @{ Kind = 'New'; Path = 'lang/ar/demo.php'; OldHash = ''; NewHash = '0e043f404254fbbbe755775f8d75ca9f904f6978b1d8173cb7dd5763f990f8c5' }
    @{ Kind = 'New'; Path = 'lang/en/client_accounts.php'; OldHash = ''; NewHash = 'c66ef439c28bf7a599315c7b0d3b669fff868a3eea005e0155f8f55345d17a46' }
    @{ Kind = 'New'; Path = 'lang/en/demo.php'; OldHash = ''; NewHash = '544c8cf1d9855f787327a11a40134b81a0ba0e724a9a71f1e49bbac3a1ccb49e' }
    @{ Kind = 'New'; Path = 'resources/views/admin/clients/create.blade.php'; OldHash = ''; NewHash = '1d110965bba79a999ecde46d9b5001636b78d188d586c151bb80b758b51a49c4' }
    @{ Kind = 'Replace'; Path = 'resources/views/auth/login.blade.php'; OldHash = '3a58c9d159c9e1ea9c8ce5d006e21003542f04b44b463ad800b8b9a3f2f39bcb'; NewHash = 'f2981616334cb140bd2374eb274b1951e313032098fb366f7101ea58888e30f1' }
    @{ Kind = 'New'; Path = 'resources/views/partials/demo-accounts.blade.php'; OldHash = ''; NewHash = 'e3ac9ff517cd91411be3a4da78d272cfbf2e01a5dd7ea467974f1be254a54dba' }
    @{ Kind = 'New'; Path = 'routes/client-accounts.php'; OldHash = ''; NewHash = '88e574ea98c4d0752c40ad7c20ec33d5bddd1cd7078e5b10840275bd563fc40c' }
    @{ Kind = 'New'; Path = 'tests/Concerns/LoadsClientAccountRoutes.php'; OldHash = ''; NewHash = 'ed78be27c99ad36d6da1d6c6527712d90d2b4648bc3295d4fc3e481fe7bc3fe9' }
    @{ Kind = 'New'; Path = 'tests/Feature/Auth/DemoAccountsTest.php'; OldHash = ''; NewHash = 'fc6ac4ee884658aa8f5c7bdf77006e955c85dde97469d90c278084442786086e' }
    @{ Kind = 'New'; Path = 'tests/Feature/Auth/InviteOnlyRegistrationTest.php'; OldHash = ''; NewHash = 'b57d58ee0a9e1fd47965b63d4e1eb7f486597c61d3bfa46ef9d4ad2ececd0966' }
    @{ Kind = 'Replace'; Path = 'tests/Feature/AuthTest.php'; OldHash = '189128ca807dc96c6e1ccdb863c798b5250a612656e1529a7e5574102576c9df'; NewHash = '83f8ac1aab560b778930758682d1ab4a4a3a45784e53f35c164bfbd59c6008ff' }
    @{ Kind = 'Delete'; Path = 'app/Http/Requests/Auth/RegisterRequest.php'; OldHash = 'f06e1b80018014b9e4b414a85f0b67662e50e1420933ad86d8ece08fcc2a1029'; NewHash = '' }
    @{ Kind = 'Delete'; Path = 'resources/views/auth/register.blade.php'; OldHash = 'fbe4f11a1ca51abc14390a804d005da61de2cc633be4ad8cbe1ff92d63090ede'; NewHash = '' }
)

function Get-NormHash([string]$Path) {
    $bytes = [System.IO.File]::ReadAllBytes($Path)
    $list = New-Object System.Collections.Generic.List[byte]
    foreach ($b in $bytes) { if ($b -ne 13) { $list.Add($b) } }
    $sha = [System.Security.Cryptography.SHA256]::Create()
    return (($sha.ComputeHash($list.ToArray()) | ForEach-Object { $_.ToString('x2') }) -join '')
}

$plan = @()
$conflicts = @()
foreach ($e in $entries) {
    $target = Join-Path $Root $e.Path
    $src = Join-Path $Source $e.Path
    $exists = Test-Path -LiteralPath $target
    if ($e.Kind -ne 'Delete') {
        if (-not (Test-Path -LiteralPath $src)) { $conflicts += "ملف التسليم ناقص في الزيب: $($e.Path)"; continue }
        if ((Get-NormHash $src) -ne $e.NewHash) { $conflicts += "ملف التسليم اتغيّر عن المتوقع: $($e.Path)"; continue }
    }
    switch ($e.Kind) {
        'New' {
            if (-not $exists) { $plan += [pscustomobject]@{ Action = 'create'; Path = $e.Path } }
            elseif ((Get-NormHash $target) -eq $e.NewHash) { $plan += [pscustomobject]@{ Action = 'already'; Path = $e.Path } }
            else { $conflicts += "موجود ومختلف عن ملف التسليم (ملف جديد المفروض): $($e.Path)" }
        }
        'Replace' {
            if (-not $exists) { $conflicts += "الملف المطلوب تبديله مش موجود: $($e.Path)"; break }
            $h = Get-NormHash $target
            if ($h -eq $e.NewHash) { $plan += [pscustomobject]@{ Action = 'already'; Path = $e.Path } }
            elseif ($h -eq $e.OldHash) { $plan += [pscustomobject]@{ Action = 'replace'; Path = $e.Path } }
            else { $conflicts += "الملف اتغيّر عن اللي اتبنى عليه التسليم: $($e.Path)" }
        }
        'Delete' {
            if (-not $exists) { $plan += [pscustomobject]@{ Action = 'already'; Path = $e.Path } }
            elseif ((Get-NormHash $target) -eq $e.OldHash) { $plan += [pscustomobject]@{ Action = 'delete'; Path = $e.Path } }
            else { $conflicts += "الملف المطلوب مسحه اتغيّر عن المتوقع: $($e.Path)" }
        }
    }
}

if ($conflicts.Count -gt 0) {
    Write-Host "وقفت من غير ما أكتب أو أمسح أي حاجة:" -ForegroundColor Red
    $conflicts | ForEach-Object { Write-Host "  - $_" -ForegroundColor Red }
    exit 1
}

foreach ($p in $plan) {
    $color = switch ($p.Action) { 'already' { 'DarkGray' } 'delete' { 'Yellow' } default { 'Green' } }
    Write-Host ("{0,-8} {1}" -f $p.Action, $p.Path) -ForegroundColor $color
}
$todo = @($plan | Where-Object { $_.Action -ne 'already' })
if ($DryRun) {
    Write-Host ("DryRun: {0} تغيير هيتعمل، {1} متطبق قبل كده. مفيش حاجة اتكتبت." -f $todo.Count, ($plan.Count - $todo.Count)) -ForegroundColor Cyan
    exit 0
}
if ($todo.Count -eq 0) { Write-Host "كله متطبق قبل كده. مفيش حاجة أعملها." -ForegroundColor Yellow; exit 0 }

foreach ($p in $todo) {
    $target = Join-Path $Root $p.Path
    if ($p.Action -eq 'delete') { Remove-Item -LiteralPath $target -Force; continue }
    New-Item -ItemType Directory -Path (Split-Path -Path $target -Parent) -Force | Out-Null
    Copy-Item -LiteralPath (Join-Path $Source $p.Path) -Destination $target -Force
}

# تحقق بعد الكتابة
$bad = @()
foreach ($e in $entries) {
    $target = Join-Path $Root $e.Path
    if ($e.Kind -eq 'Delete') { if (Test-Path -LiteralPath $target) { $bad += $e.Path } }
    elseif (-not (Test-Path -LiteralPath $target) -or (Get-NormHash $target) -ne $e.NewHash) { $bad += $e.Path }
}
if ($bad.Count -gt 0) { Write-Host "تحذير: التحقق بعد الكتابة فشل في:" -ForegroundColor Red; $bad | ForEach-Object { Write-Host "  - $_" -ForegroundColor Red }; exit 1 }
Write-Host ("اتطبّق: {0} تغيير." -f $todo.Count) -ForegroundColor Green
Write-Host "الخطوة الجاية (على المشرف): تسجيل routes/client-accounts.php في bootstrap/app.php. التفاصيل في delivery-note-d2-s01.md."
exit 0
