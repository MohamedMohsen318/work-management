<?php

declare(strict_types=1);

namespace Tests\Feature\Share;

use App\Models\Company;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** 8.6, item 1 and 5: the inventory is the reissue worklist, and it reads metadata and never a secret. */
class ShareInventoryCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_every_ticket_that_holds_a_live_link(): void
    {
        $company = Company::factory()->create(['name' => 'Acme Inventory Co']);
        $shared = Ticket::factory()->create(['company_id' => $company->id]);
        Ticket::factory()->create();
        app(TicketShareService::class)->share($shared, null, 'en');

        $this->assertSame(0, Artisan::call('share:inventory'));

        $printed = Artisan::output();
        $this->assertStringContainsString('Acme Inventory Co', $printed);
        $this->assertStringContainsString($shared->reference, $printed);
        $this->assertStringContainsString('1 ticket(s) hold a live link', $printed);
    }

    public function test_the_json_output_is_the_worklist_and_never_the_token(): void
    {
        $company = Company::factory()->create(['name' => 'Acme Inventory Co']);
        $shared = Ticket::factory()->create(['company_id' => $company->id]);
        $link = app(TicketShareService::class)->share($shared, null, 'en');

        $code = Artisan::call('share:inventory', ['--json' => true]);
        $this->assertSame(0, $code);

        $printed = Artisan::output();

        $rows = json_decode(trim($printed), true);
        $this->assertIsArray($rows);
        $this->assertCount(1, $rows);
        $this->assertSame($shared->reference, $rows[0]['reference']);
        $this->assertSame('Acme Inventory Co', $rows[0]['company']);
        $this->assertSame(substr($link->token, -6), $rows[0]['hint']);
        $this->assertStringNotContainsString($link->token, $printed);
        $this->assertArrayNotHasKey('token', $rows[0]);
    }

    public function test_an_empty_worklist_says_so(): void
    {
        Ticket::factory()->create();

        $this->artisan('share:inventory')
            ->expectsOutputToContain('No ticket holds a live client link')
            ->assertExitCode(0);
    }

    public function test_a_revoked_link_leaves_the_worklist(): void
    {
        $ticket = Ticket::factory()->create();
        $service = app(TicketShareService::class);
        $service->share($ticket, null, 'en');
        $service->revoke($ticket);

        $this->artisan('share:inventory')
            ->expectsOutputToContain('No ticket holds a live client link')
            ->assertExitCode(0);
    }
}
