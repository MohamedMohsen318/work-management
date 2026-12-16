# make-zip.ps1 - builds the distribution zip without secrets or build leftovers.
# Run from the project root:  .\make-zip.ps1
# Optional name:              .\make-zip.ps1 -Out my-name.zip
#
# Safety rules this version enforces:
#   - a failed run never leaves a partial zip behind
#   - an existing zip is never overwritten silently
#   - the default name does not depend on git being installed
param([string]$Out)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$root = (Get-Location).Path.TrimEnd('\')
if (-not (Test-Path -LiteralPath (Join-Path $root 'artisan'))) {
    throw 'Run this from the project root (artisan not found).'
}

# ---- Name: git short SHA when available, otherwise a timestamp. Never overwrite. ----
if ([string]::IsNullOrWhiteSpace($Out)) {
    $stamp = $null
    try { $stamp = (& git rev-parse --short HEAD 2>$null | Select-Object -First 1) } catch { $stamp = $null }
    if ([string]::IsNullOrWhiteSpace($stamp) -or $stamp -notmatch '^[0-9a-fA-F]{6,}$') {
        $stamp = Get-Date -Format 'yyyyMMdd-HHmm'
    }
    $Out = "wm-$stamp.zip"
}

$outFull = [IO.Path]::GetFullPath((Join-Path $root $Out))
if (Test-Path -LiteralPath $outFull) {
    $base = [IO.Path]::GetFileNameWithoutExtension($outFull)
    $dir  = [IO.Path]::GetDirectoryName($outFull)
    $n = 1
    while (Test-Path -LiteralPath (Join-Path $dir "$base-$n.zip")) { $n++ }
    $outFull = Join-Path $dir "$base-$n.zip"
    Write-Host "That name is taken; writing $([IO.Path]::GetFileName($outFull)) instead."
}

# Folders never entered (tested against "relative/path/")
$skipDirs = @(
  '^(\.git|vendor|node_modules|_bak|_reference|\.idea|\.vscode|\.apply-backup|\.basma-backup)/',
  '(^|/)\.mena-backup-[^/]*/',
  '(^|/)[^/]*-refactor/'
)

# Files never added (tested against "relative/path")
$skipFiles = @(
  '(^|/)\.env(\.(?!example$).*)?$',                              # .env, .env.local ... but not .env.example
  '(^|/)apply-[^/]*\.ps1$',
  '\.zip$',
  '\.(bak|orig|rej)$',
  '\.sqlite[^/]*$',
  '^\.phpunit\.result\.cache$',
  '^storage/logs/(?!\.gitignore$)',                              # keep the .gitignore placeholders
  '^storage/framework/(cache|sessions|views|testing)/(?!\.gitignore$)'
)

$fs = $null
$zip = $null
$count = 0

function Add-Tree([string]$dir) {
  foreach ($e in Get-ChildItem -LiteralPath $dir -Force) {
    $rel = $e.FullName.Substring($root.Length + 1).Replace('\', '/')
    if ($e.PSIsContainer) {
      if ($skipDirs | Where-Object { ($rel + '/') -match $_ }) { continue }
      Add-Tree $e.FullName
    }
    elseif (-not ($skipFiles | Where-Object { $rel -match $_ })) {
      # entry names use "/" (Compress-Archive on Windows PowerShell 5.1 writes "\", which breaks on Linux/macOS)
      [void][IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $e.FullName, $rel, [IO.Compression.CompressionLevel]::Optimal)
      $script:count++
    }
  }
}

try {
  $fs  = [IO.File]::Open($outFull, [IO.FileMode]::CreateNew)
  $zip = New-Object IO.Compression.ZipArchive($fs, [IO.Compression.ZipArchiveMode]::Create)

  Add-Tree $root

  $zip.Dispose(); $zip = $null
  $fs.Dispose();  $fs  = $null

  # Final check: a zip that carries a secret or a leftover is deleted, not delivered.
  $read = [IO.Compression.ZipFile]::OpenRead($outFull)
  try {
    $bad = $read.Entries | Where-Object { $_.FullName -match '(^|/)\.env$|^vendor/|^node_modules/|^_bak/|^\.idea/|\.zip$|(^|/)apply-[^/]*\.ps1$' }
  } finally { $read.Dispose() }

  if ($bad) { throw "Forbidden files found in zip: $($bad.FullName -join ', ')" }

  "OK: $count files -> $outFull"
}
catch {
  # Never leave a half-written zip on disk: a partial file looks exactly like a good one.
  if ($zip) { try { $zip.Dispose() } catch { } }
  if ($fs)  { try { $fs.Dispose()  } catch { } }
  if (Test-Path -LiteralPath $outFull) {
    Remove-Item -LiteralPath $outFull -Force -ErrorAction SilentlyContinue
    Write-Host "Failed, and the partial zip was removed." -ForegroundColor Yellow
  }
  throw
}
