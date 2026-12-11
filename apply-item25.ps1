# apply-item25.ps1 - client share link: targeted edits to existing files (new files come from the zip).
# Run from the project root (the folder that contains "artisan").
# Every edit is checked first (each must match exactly once); nothing is written unless ALL of them match.
$ErrorActionPreference = 'Stop'
$root = (Get-Location).Path
if (-not (Test-Path -LiteralPath (Join-Path $root 'artisan'))) { throw 'Run this from the project root (the folder that contains artisan).' }
$utf8 = New-Object System.Text.UTF8Encoding($false)
$files = @{}

function Edit-File {
    param([string]$Path, [string]$Old, [string]$New, [switch]$Regex)
    if (-not $files.ContainsKey($Path)) {
        $full = Join-Path $root $Path
        if (-not (Test-Path -LiteralPath $full)) { throw "Missing file: $Path" }
        $files[$Path] = [IO.File]::ReadAllText($full)
    }
    $text = $files[$Path]
    if ($text.Contains("`r`n")) {
        $Old = $Old.Replace("`r`n", "`n").Replace("`n", "`r`n")
        $New = $New.Replace("`r`n", "`n").Replace("`n", "`r`n")
    }
    if ($Regex) {
        $count = [regex]::Matches($text, $Old).Count
    } else {
        $count = 0; $i = 0
        while (($i = $text.IndexOf($Old, $i, [StringComparison]::Ordinal)) -ge 0) { $count++; $i += $Old.Length }
    }
    if ($count -ne 1) { throw "${Path}: expected exactly 1 match, found $count for: $Old" }
    if ($Regex) {
        $replacement = $New
        $block = { param($m) $replacement }.GetNewClosure()
        $text = [regex]::Replace($text, $Old, [System.Text.RegularExpressions.MatchEvaluator]$block)
    } else {
        $text = $text.Replace($Old, $New)
    }
    $files[$Path] = $text
    Write-Host "ok  $Path"
}

Edit-File -Path 'app/Models/Ticket.php' -Old @'
'resolved_at' => 'datetime',
'@ -New @'
'resolved_at' => 'datetime',
            'share_expires_at' => 'datetime',
'@

Edit-File -Path 'app/Policies/TicketPolicy.php' -Old @'
private function involved(User $user, Ticket $ticket): bool
'@ -New @'
/** The client share link: admins and the people assigned to the ticket (not the creator, not other managers). */
    public function share(User $user, Ticket $ticket): bool
    {
        return $user->isAdmin() || $ticket->assignees()->whereKey($user->id)->exists();
    }

    private function involved(User $user, Ticket $ticket): bool
'@

Edit-File -Path 'routes/web.php' -Old @'
use App\Http\Controllers\ProfileController;
'@ -New @'
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicTicketController;
'@

Edit-File -Path 'routes/web.php' -Old @'
use App\Http\Controllers\TicketResolutionController;
'@ -New @'
use App\Http\Controllers\TicketResolutionController;
use App\Http\Controllers\TicketShareController;
'@

Edit-File -Path 'routes/web.php' -Old @'
Route::post('/resolve', [TicketResolutionController::class, 'store'])->name('resolve');
'@ -New @'
Route::post('/resolve', [TicketResolutionController::class, 'store'])->name('resolve');
        Route::post('/share', [TicketShareController::class, 'store'])->name('share');
        Route::delete('/share', [TicketShareController::class, 'destroy'])->name('unshare');
'@

Edit-File -Path 'routes/web.php' -Old @'
Route::post('/locale/{locale}', [LocaleController::class, 'update'])->name('locale.update');
'@ -New @'
Route::post('/locale/{locale}', [LocaleController::class, 'update'])->name('locale.update');

// Client-facing ticket summary: the unguessable token is the key (no login, and never the ticket reference).
Route::get('/s/{token}', PublicTicketController::class)
    ->where('token', '[A-Za-z0-9]{48}')
    ->middleware('throttle:30,1')
    ->name('public-ticket');
'@

Edit-File -Path 'app/Http/Middleware/SetLocale.php' -Old @'
$response->headers->set('Content-Language', $locale);
'@ -New @'
$response->headers->set('Content-Language', App::getLocale());
'@

Edit-File -Path 'resources/views/tickets/show.blade.php' -Old @'
{{-- 7. Resolution --}}
'@ -New @'
{{-- 6b. Client share link (admins and assignees) --}}
            @can('share', $ticket)
                @include('tickets._share')
            @endcan


            {{-- 7. Resolution --}}
'@

foreach ($path in $files.Keys) { [IO.File]::WriteAllText((Join-Path $root $path), $files[$path], $utf8) }
Write-Host ''
Write-Host "Done: $($files.Count) files edited. Next: php artisan migrate, then the tests."
