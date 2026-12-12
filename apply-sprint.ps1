# Sprint domain restructure (STRUCTURE.md shape). Run from the project root with the zip unzipped next to it:
#   powershell -ExecutionPolicy Bypass -File .\apply-sprint.ps1 [-DryRun]
# Idempotent. A file already equal to the new version is skipped; a file equal to the expected OLD version is replaced;
# a new file is created; anything else (the file changed since the zip was made) STOPS the script and NOTHING is written.
param([switch]$DryRun)
$ErrorActionPreference = 'Stop'
$stage = Join-Path $PSScriptRoot 'sprint-refactor'
$utf8 = New-Object System.Text.UTF8Encoding($false)
function Get-Hash([string]$text) {
    $bytes = $utf8.GetBytes(($text -replace "`r`n", "`n"))
    $sha = [System.Security.Cryptography.SHA256]::Create()
    return ([BitConverter]::ToString($sha.ComputeHash($bytes)) -replace '-', '').ToLower()
}
$files = @(
    @{ Path = 'app\Http\Controllers\SprintController.php'; Old = 'a89941179b14a23080a6de4d92191c468f71c07f3b19d34fcfc5ee9f547a74dd'; New = 'ad66565ac2e406820c6eedeb124c20aa50337a0508359b0f7955fddbc5f2d759' },
    @{ Path = 'app\Http\Requests\CompleteSprintRequest.php'; Old = '3dc3bdffb6eaa293d089067067666aacce07fc8d33f2d73d9a23f9a87ebd0822'; New = '1504d1a6d3bf3f94f22fa18361c8e25d512af3f71be0a363f196ad439895ee87' },
    @{ Path = 'app\Http\Requests\SprintFilterRequest.php'; Old = '6ee822ad83b36ca09863dfdbab4f9cdfde4bb9d1aa1dde38e1fcace19f412b8d'; New = '224e33db38fdd8f31e3495e1973e79e7d0af95c7f2fb16aacb47091eb2c94b2c' },
    @{ Path = 'app\Http\Requests\StoreSprintRequest.php'; Old = 'f637697979af8cac6a5a7f6f14f53317defa3e27cec5df0cc0c7eb28387366c1'; New = 'cadbacd5ca00f2d2b63a4d0d0662afd8105af5500e265d1644b2b6c4707b17e2' },
    @{ Path = 'app\Http\Requests\UpdateSprintRequest.php'; Old = '4a5924d8e164c50abe74c79738037c2c5e78bdcfb7f9c2a74c7c532c1479cd27'; New = 'f270578d021109b429fc8752ad35701bca3709a5e48c33227edef397c2e87e17' },
    @{ Path = 'app\Models\Relations\SprintRelations.php'; Old = ''; New = '41bc8a73a471bf6c2fe52427cceaaaf6c34e0e7b81d5d01f95bfe9bf8bfbaf78' },
    @{ Path = 'app\Models\Sprint.php'; Old = 'ef9e3fa318abd04c5b9228c3b29ab6bf3dcd229b60df69332b2605a9c6e94503'; New = 'cc9c7a213af177a31d50eceabc849ee5431afa9def7bec7f0b998641a4e795c3' },
    @{ Path = 'app\Models\Traits\SprintScopes.php'; Old = ''; New = 'b26f7c6d2ec70ae3d08d6de803c1edff93a85e3c3d485fcbd116a6944c5b4ea5' },
    @{ Path = 'app\Models\Traits\SprintState.php'; Old = ''; New = '133e403f1f2ff2901d015ca76640c163f9db1d25a63c542f608ae7eb83824c02' },
    @{ Path = 'app\Models\Traits\SprintVisibility.php'; Old = ''; New = 'f49d14cf135aa1fea3b0139d7a111995b8ed9a473d891e04e1037371f288e977' },
    @{ Path = 'app\Policies\SprintPolicy.php'; Old = '30d75807f06dbd27e404b65a8a9938597ae713678eb0f4fb06145fafdd91541b'; New = '2be0379778af2b6b38e3225f793c471410e2447b284244b1315443c104206633' },
    @{ Path = 'app\Services\SprintService.php'; Old = '6a0e2cbc5a8100a8a22fe3646660bf077b8a52e4f2f0215c7d07c0e89ff3d205'; New = '5e3a7deac25117a2eaf7fce2e1d8fdbf20e4a39d3bacbe85b5738c1c2cf28bdb' }
)
$plan = @()
foreach ($f in $files) {
    $src = Join-Path $stage $f.Path
    if (-not (Test-Path $src)) { Write-Host "STOPPED: $($f.Path) is missing from the sprint-refactor folder. Nothing was written."; exit 1 }
    $srcText = [System.IO.File]::ReadAllText($src, $utf8)
    if ((Get-Hash $srcText) -ne $f.New) { Write-Host "STOPPED: $($f.Path) in the zip is not the file this script was made for. Nothing was written."; exit 1 }
    $dst = Join-Path (Get-Location) $f.Path
    if (-not (Test-Path $dst)) {
        if ($f.Old -ne '') { Write-Host "STOPPED: $($f.Path) is missing from the project. Nothing was written."; exit 1 }
        $plan += @{ Dst = $dst; Text = $srcText; Eol = "`n"; Action = 'create' }; continue
    }
    $cur = [System.IO.File]::ReadAllText($dst, $utf8)
    $h = Get-Hash $cur
    if ($h -eq $f.New) { $plan += @{ Action = 'skip'; Dst = $dst }; continue }
    if ($f.Old -eq '' -or $h -ne $f.Old) { Write-Host "STOPPED: $($f.Path) is neither the old nor the new version (it changed since the zip was made). Nothing was written."; exit 1 }
    $eol = $(if ($cur.Contains("`r`n")) { "`r`n" } else { "`n" })
    $plan += @{ Dst = $dst; Text = $srcText; Eol = $eol; Action = 'replace' }
}
foreach ($p in $plan) { Write-Host ("  {0,-8} {1}" -f $p.Action, $p.Dst.Substring((Get-Location).Path.Length)) }
if ($DryRun) { Write-Host 'DRY RUN: nothing was written.'; exit 0 }
foreach ($p in $plan) {
    if ($p.Action -eq 'skip') { continue }
    New-Item -ItemType Directory -Force -Path (Split-Path $p.Dst) | Out-Null
    [System.IO.File]::WriteAllText($p.Dst, (($p.Text -replace "`r`n", "`n") -replace "`n", $p.Eol), $utf8)
}
Write-Host 'OK.'
