param([switch]$DryRun)

$ErrorActionPreference = 'Stop'
$utf8 = New-Object System.Text.UTF8Encoding($false)
$file = 'tests/Feature/Reports/ReportArchivedStatusTest.php'
$path = Join-Path (Get-Location).Path $file
$content = @'
<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** An archived ticket must not break the ticket report, and it keeps its own slice in the status distribution. */
class ReportArchivedStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_archived_ticket_renders_the_report_with_its_own_slice(): void
    {
        $this->signIn('admin');
        $open = Ticket::factory()->create(['created_at' => now()->subDay()]);
        $archived = Ticket::factory()->resolved()->status(TicketStatus::Archived)->create(['created_at' => now()->subDay()]);

        $response = $this->get(route('reports.tickets'))->assertOk();

        $items = collect($response->viewData('report')['status_distribution']['items']);
        $slice = $items->first(fn (array $i): bool => $i['status'] === TicketStatus::Archived);

        $this->assertNotNull($slice, 'archived has its own slice');
        $this->assertSame(1, $slice['value']);
        $this->assertSame(2, $response->viewData('report')['status_distribution']['total']);
        $this->assertSame(TicketStatus::Open, $items->first(fn (array $i): bool => $i['status'] === $open->status)['status']);
        $response->assertSee(TicketStatus::Archived->label());
        $this->assertTrue($archived->status === TicketStatus::Archived);
    }
}
'@
$content = $content -replace "`r`n", "`n"

if (-not (Test-Path -LiteralPath (Split-Path $path))) { Write-Host "Missing folder: tests/Feature/Reports. Run from the project root." -ForegroundColor Red; exit 1 }

if (Test-Path -LiteralPath $path) {
    $existing = [System.IO.File]::ReadAllText($path, $utf8) -replace "`r`n", "`n"
    if ($existing -eq $content) { Write-Host "Already applied: $file"; exit 0 }
    Write-Host "$file exists with different content. Nothing was written." -ForegroundColor Red
    exit 1
}

if ($DryRun) { Write-Host "Dry run: would create $file"; exit 0 }

[System.IO.File]::WriteAllText($path, $content, $utf8)
Write-Host "Created $file" -ForegroundColor Green
