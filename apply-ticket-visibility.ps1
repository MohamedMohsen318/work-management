<#
.SYNOPSIS
  Applies ticket-visibility.zip (Ticket::visibleTo, 404 route binding, client branch) onto the project.
.PARAMETER Zip         The changes zip. Default: .\ticket-visibility.zip
.PARAMETER ProjectRoot The project folder (the one holding app\ and tests\). Default: current folder.
.PARAMETER DryRun      Print what would happen; write nothing.
.PARAMETER Force       Overwrite a file even if it is not the version the changes were made against.
#>
[CmdletBinding()]
param(
    [string]$Zip = '.\ticket-visibility.zip',
    [string]$ProjectRoot = '.',
    [switch]$DryRun,
    [switch]$Force
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression.FileSystem

# SHA-256 of the two existing files the changes were written against; a different hash means someone edited them since.
$expected = @{
    'app/Models/Ticket.php'                       = 'fec58f073cc4b6dab439ef68c25e262ec1c295fe357d231e7f11c01c21e9fca4'
    'app/Http/Controllers/TicketController.php'   = '6af933505a76a1379a8cfad27a4872a5234a6c97dddad9e99bc951f3108c047f'
}

$root = (Resolve-Path -LiteralPath $ProjectRoot).Path
$zipPath = (Resolve-Path -LiteralPath $Zip).Path
foreach ($must in 'app\Models', 'app\Http\Controllers', 'tests') {
    if (-not (Test-Path -LiteralPath (Join-Path $root $must))) { throw "ProjectRoot [$root] does not look like the project (missing $must)." }
}

$archive = [System.IO.Compression.ZipFile]::OpenRead($zipPath)
try {
    $plan = foreach ($entry in $archive.Entries) {
        if ($entry.FullName.EndsWith('/') -or $entry.FullName.EndsWith('\')) { continue }
        $rel = $entry.FullName.Replace('\', '/')
        if ($rel -match '(^|/)\.\.(/|$)' -or $rel.StartsWith('/')) { throw "Unsafe path in zip: $rel" }
        $target = Join-Path $root ($rel.Replace('/', [IO.Path]::DirectorySeparatorChar))
        [pscustomobject]@{ Rel = $rel; Entry = $entry; Target = $target; Exists = (Test-Path -LiteralPath $target) }
    }

    # refuse to overwrite a file that is not the version these changes were made against
    $blocked = @()
    foreach ($item in $plan) {
        if ($item.Exists -and $expected.ContainsKey($item.Rel)) {
            $hash = (Get-FileHash -LiteralPath $item.Target -Algorithm SHA256).Hash.ToLower()
            if ($hash -ne $expected[$item.Rel]) { $blocked += $item.Rel }
        }
    }
    if ($blocked.Count -gt 0 -and -not $Force) {
        Write-Host 'These files changed since the zip was made. Merge by hand or re-run with -Force:' -ForegroundColor Yellow
        $blocked | ForEach-Object { Write-Host "  $_" }
        exit 2
    }

    $backup = Join-Path $root ('.apply-backup\ticket-visibility-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
    foreach ($item in $plan) {
        $action = if ($item.Exists) { 'overwrite' } else { 'create   ' }
        if ($DryRun) { Write-Host "[dry-run] $action $($item.Rel)"; continue }

        if ($item.Exists) {
            $copy = Join-Path $backup ($item.Rel.Replace('/', '\'))
            New-Item -ItemType Directory -Force -Path (Split-Path $copy) | Out-Null
            Copy-Item -LiteralPath $item.Target -Destination $copy
        }
        New-Item -ItemType Directory -Force -Path (Split-Path $item.Target) | Out-Null
        [System.IO.Compression.ZipFileExtensions]::ExtractToFile($item.Entry, $item.Target, $true)
        Write-Host "$action $($item.Rel)"
    }
}
finally { $archive.Dispose() }

if ($DryRun) { Write-Host 'Dry run only: nothing was written.' -ForegroundColor Cyan }
else { Write-Host "Done. Originals of overwritten files are in $backup" -ForegroundColor Green }
