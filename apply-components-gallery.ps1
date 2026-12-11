# apply-components-gallery.ps1
# Read-only check after unzipping the delivery over the project. It changes NOTHING.
# Usage (from anywhere):  powershell -ExecutionPolicy Bypass -File .\apply-components-gallery.ps1 -Root C:\path\to\project
param([string]$Root = (Get-Location).Path)

$ErrorActionPreference = 'Stop'
$files = @(
  'routes/components.php',
  'app/Http/Controllers/ComponentsGalleryController.php',
  'app/Support/ComponentsGallery/Catalog.php',
  'app/Support/ComponentsGallery/Gallery.php',
  'app/Support/ComponentsGallery/Samples.php',
  'resources/views/components-gallery/index.blade.php',
  'resources/views/components-gallery/demo.blade.php',
  'resources/views/components-gallery/code.blade.php',
  'lang/ar/components_gallery.php',
  'lang/en/components_gallery.php',
  'tests/Feature/ComponentsGallery/ComponentsGalleryPageTest.php',
  'tests/Feature/ComponentsGallery/ComponentsGalleryConventionsTest.php',
  'docs/handoff/components.md'
)

$missing = @()
foreach ($f in $files) {
  if (-not (Test-Path -LiteralPath (Join-Path $Root $f))) { $missing += $f }
}
if ($missing.Count -gt 0) {
  Write-Host 'MISSING FILES:' -ForegroundColor Red
  $missing | ForEach-Object { Write-Host "  $_" }
  exit 1
}
Write-Host ("OK: all {0} files are in place." -f $files.Count) -ForegroundColor Green

$bootstrap = Join-Path $Root 'bootstrap/app.php'
if (Test-Path -LiteralPath $bootstrap) {
  $text = [System.IO.File]::ReadAllText($bootstrap)
  if ($text.Contains('routes/components.php')) {
    Write-Host 'bootstrap/app.php already loads routes/components.php.' -ForegroundColor Green
  } else {
    Write-Host 'NOT YET: bootstrap/app.php does not load routes/components.php. Change the web: line to' -ForegroundColor Yellow
    Write-Host "  web: [__DIR__.'/../routes/web.php', __DIR__.'/../routes/components.php']," -ForegroundColor Yellow
  }
}
Write-Host 'Then run: php vendor\bin\phpunit --filter=ComponentsGallery'
