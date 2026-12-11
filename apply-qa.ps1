# Adds the environment guard to tests\TestCase.php (the only existing file the QA work touches).
#
# Safe by design: every edit must match EXACTLY ONCE, otherwise NOTHING is written and the script says which one failed.
# Run it from the project root (the folder that holds composer.json):
#     powershell -ExecutionPolicy Bypass -File apply-qa.ps1
# It keeps the file's own line endings (LF or CRLF). Run it once: a second run finds nothing to match and stops.

param([string]$Root = (Get-Location).Path)

$ErrorActionPreference = 'Stop'
$path = Join-Path $Root 'tests\TestCase.php'

if (-not (Test-Path -LiteralPath $path)) {
    Write-Host "STOPPED: $path was not found. Run the script from the project root." -ForegroundColor Red
    exit 1
}

$utf8 = New-Object System.Text.UTF8Encoding($false)
$original = [System.IO.File]::ReadAllText($path, $utf8)
$nl = if ($original.Contains("`r`n")) { "`r`n" } else { "`n" }

$edits = @(
    @{
        Name = 'import the guard'
        Old  = "use Illuminate\Foundation\Testing\TestCase as BaseTestCase;`n"
        New  = "use Illuminate\Foundation\Testing\TestCase as BaseTestCase;`nuse Tests\Support\EnvironmentGuard;`n"
    },
    @{
        Name = 'run the guard before the application sets itself up'
        Old  = "    protected function setUp(): void`n    {`n        parent::setUp();`n"
        New  = "    protected function setUp(): void`n    {`n        // Boot the application first so the guard reads the real configuration BEFORE any trait`n        // (RefreshDatabase and friends) is allowed to migrate or wipe a database.`n        `$this->refreshApplication();`n        EnvironmentGuard::assertSafe(`$this->app);`n`n        parent::setUp();`n"
    }
)

$result = $original
$problems = @()

foreach ($edit in $edits) {
    $old = $edit.Old.Replace("`n", $nl)
    $new = $edit.New.Replace("`n", $nl)
    $hits = [regex]::Matches($result, [regex]::Escape($old)).Count

    if ($hits -ne 1) {
        $problems += "'$($edit.Name)' matched $hits times (it must match exactly once)"
    }
    else {
        $result = $result.Replace($old, $new)
    }
}

if ($problems.Count -gt 0) {
    Write-Host 'STOPPED: nothing was written.' -ForegroundColor Red
    $problems | ForEach-Object { Write-Host " - $_" -ForegroundColor Red }
    exit 1
}

[System.IO.File]::WriteAllText($path, $result, $utf8)
Write-Host "Done: $($edits.Count) edits applied to tests\TestCase.php" -ForegroundColor Green
