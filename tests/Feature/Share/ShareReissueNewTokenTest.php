<?php

declare(strict_types=1);

namespace Tests\Feature\Share;

use App\Models\Company;
use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 8.6, item 4: `share:reissue` issues and never imports. Every link it writes is a new 48-character token minted from
 * fresh randomness, and no link that existed before it can come back through it.
 */
class ShareReissueNewTokenTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array<int, string|null>> */
    private function csv(string $path): array
    {
        return array_map(fn (array $row): array => $row, array_map('str_getcsv', file($path, FILE_IGNORE_NEW_LINES)));
    }

    public function test_the_command_mints_a_link_for_every_open_ticket_of_the_company(): void
    {
        $company = Company::factory()->create();
        $open = Ticket::factory()->count(2)->create(['company_id' => $company->id]);
        $resolved = Ticket::factory()->resolved()->create(['company_id' => $company->id]);
        $other = Ticket::factory()->create();

        $path = tempnam(sys_get_temp_dir(), 'share-reissue-').'.csv';

        $this->artisan('share:reissue', ['--company' => $company->slug, '--path' => $path])->assertExitCode(0);

        $rows = $this->csv($path);
        $this->assertSame(['reference', 'expires_at', 'url'], $rows[0]);
        $this->assertCount(3, $rows, 'one header and two links');

        $service = app(TicketShareService::class);

        foreach (array_slice($rows, 1) as [$reference, $expires, $url]) {
            $token = substr((string) $url, -TicketShareService::TOKEN_LENGTH);
            $this->assertMatchesRegularExpression('/\A[A-Za-z0-9]{48}\z/', $token);
            $this->assertNotSame('no expiry', $expires, 'a reissued link gets the 90-day default');

            $ticket = $service->findActive($token);
            $this->assertNotNull($ticket, 'the new link works');
            $this->assertSame($reference, $ticket->reference);
            $this->assertContains($ticket->id, $open->pluck('id')->all());
        }

        $this->assertNull($resolved->fresh()->share_token_hash, 'a closed ticket gets no link');
        $this->assertNull($other->fresh()->share_token_hash, 'another company is not touched');

        unlink($path);
    }

    public function test_a_reissued_link_is_a_new_token_that_was_never_in_the_table(): void
    {
        $company = Company::factory()->create();
        $ticket = Ticket::factory()->create(['company_id' => $company->id]);
        $service = app(TicketShareService::class);

        $before = $service->share($ticket, null, 'en');
        $oldHash = $ticket->fresh()->share_token_hash;

        // the deploy revocation: the hash is cleared and the old link is dead for good
        $service->revoke($ticket);
        $this->get($before->url())->assertNotFound();

        $path = tempnam(sys_get_temp_dir(), 'share-reissue-').'.csv';
        $this->artisan('share:reissue', ['--company' => (string) $company->id, '--path' => $path])->assertExitCode(0);

        $rows = $this->csv($path);
        $token = substr((string) $rows[1][2], -TicketShareService::TOKEN_LENGTH);

        $this->assertNotSame($before->token, $token);
        $this->assertNotSame($oldHash, $ticket->fresh()->share_token_hash);
        $this->assertNull($service->findActive($before->token), 'the old link never comes back');
        $this->assertNotNull($service->findActive($token), 'the new one works');

        unlink($path);
    }

    public function test_the_command_refuses_without_a_company(): void
    {
        $this->artisan('share:reissue')->assertExitCode(1);
        $this->artisan('share:reissue', ['--company' => 'no-such-company'])->assertExitCode(1);
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $company = Company::factory()->create();
        $ticket = Ticket::factory()->create(['company_id' => $company->id]);

        $this->artisan('share:reissue', ['--company' => $company->slug, '--dry-run' => true])->assertExitCode(0);

        $this->assertNull($ticket->fresh()->share_token_hash);
    }

    public function test_a_company_with_no_open_ticket_gets_no_file(): void
    {
        $company = Company::factory()->create();
        Ticket::factory()->resolved()->create(['company_id' => $company->id]);

        $path = sys_get_temp_dir().'/share-reissue-'.uniqid('', true).'.csv';

        $this->artisan('share:reissue', ['--company' => $company->slug, '--path' => $path])->assertExitCode(0);

        $this->assertFileDoesNotExist($path);
    }
}
