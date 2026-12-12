# apply-d2-extras.ps1
# The three edits Basma could not make: they live outside her domain.
# Usage:  .\apply-d2-extras.ps1 -DryRun   then   .\apply-d2-extras.ps1
# Safe to run twice. Any edit that does not match exactly once stops the run and writes nothing.
$DryRun = $args -contains '-DryRun'
$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)

function Get-Count([string]$text, [string]$needle) { if ($needle.Length -eq 0) { return 0 }; return ([regex]::Matches($text, [regex]::Escape($needle))).Count }

$edits = @(
  @{ File = 'bootstrap\app.php'; Name = 'register the client-accounts routes'; Marker = 'routes/client-accounts.php'; Old = @'
->group(base_path('routes/components.php'));
'@; New = @'
->group(base_path('routes/components.php'));

            \Illuminate\Support\Facades\Route::middleware('web')
                ->group(base_path('routes/client-accounts.php'));
'@ }
  @{ File = 'tests\Feature\Qa\MassAssignmentTest.php'; Name = 'self-registration now answers 404'; Marker = 'test_self_registration_is_closed_and_creates_no_account'; Old = @'
    public function test_self_registration_can_never_grant_more_than_the_lowest_working_role(): void
    {
        Mail::fake();

        $this->post(route('register.store'), [
            'name' => 'Mallory', 'username' => 'mallory', 'email' => 'mallory@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'role' => UserRole::Admin->value, 'is_active' => '1', 'email_verified_at' => now()->toDateTimeString(),
        ])->assertRedirect(route('overview'));

        $user = User::query()->where('username', 'mallory')->firstOrFail();

        $this->assertSame(UserRole::TeamMember, $user->role);
        $this->assertFalse($user->isAdmin());
        $this->assertFalse($user->canManageProjects());
    }
'@; New = @'
    public function test_self_registration_is_closed_and_creates_no_account(): void
    {
        Mail::fake();

        $this->post(route('register.store'), [
            'name' => 'Mallory', 'username' => 'mallory', 'email' => 'mallory@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'role' => UserRole::Admin->value, 'is_active' => '1', 'email_verified_at' => now()->toDateTimeString(),
        ])->assertNotFound();

        $this->assertDatabaseMissing('users', ['username' => 'mallory']);
    }
'@ }
  @{ File = 'tests\Feature\Qa\OpenDecisionsTest.php'; Name = 'D-2 is closed, not incomplete'; Marker = 'test_self_registration_is_refused_and_creates_no_account'; Old = @'
    /**
     * OPEN (owner: project lead). Self-registration is open (/register) and every signed-in user can read every
     * ticket, task and attachment. If registration becomes invite-only or approval-based, add: a fresh account
     * cannot open tickets.show / attachments.download until approved.
     */
    public function test_a_self_registered_account_has_limited_reach(): void
    {
        $this->markTestIncomplete('D-2 is decided (invitation only, clients created by the admin) but not built: /register is still open (security-review.md S-01).');
    }
'@; New = @'
    /**
     * CLOSED: decision D-2 is built. Registration is invite-only and a client account is created by an admin.
     * /register answers 404 and creates nobody; the admin screen is covered by
     * tests/Feature/Auth/InviteOnlyRegistrationTest.php.
     */
    public function test_self_registration_is_refused_and_creates_no_account(): void
    {
        $this->get('/register')->assertNotFound();

        $this->post('/register', [
            'name' => 'Mallory', 'username' => 'mallory', 'email' => 'mallory@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertNotFound();

        $this->assertGuest();
    }
'@ }
)

$work = [ordered]@{}; $applied = 0; $skipped = 0; $i = 0
foreach ($e in $edits) {
  $i++
  $path = Join-Path (Get-Location).Path $e.File
  if (-not (Test-Path $path)) { Write-Host "STOPPED: $($e.File) not found. Run this from the project root. Nothing was written."; exit 1 }
  if (-not $work.Contains($path)) { $work[$path] = [System.IO.File]::ReadAllText($path, $utf8) }
  $text = $work[$path]
  if ((Get-Count $text $e.Marker) -ge 1) { $skipped++; Write-Host "  [$i] already applied: $($e.File)"; continue }
  $count = Get-Count $text $e.Old
  if ($count -ne 1) { Write-Host "STOPPED: edit $i in $($e.File): expected exactly 1 match, found $count. Nothing was written."; exit 1 }
  $work[$path] = $text.Replace($e.Old, $e.New)
  $applied++
  Write-Host "  [$i] will apply:     $($e.File)  ($($e.Name))"
}

if ($DryRun) { Write-Host "DRY RUN: $applied would be applied, $skipped already in place. Nothing was written."; exit 0 }
if ($applied -gt 0) { foreach ($path in $work.Keys) { [System.IO.File]::WriteAllText($path, $work[$path], $utf8) } }
Write-Host "OK: $applied applied, $skipped already in place."
Write-Host "Now run: php vendor\bin\phpunit"
