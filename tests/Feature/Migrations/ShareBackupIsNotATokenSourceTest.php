<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketShareService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 8.6, items 2 to 6: the backup restores data and is not a source of links. No code path writes a token that existed
 * before, no column can receive one, and every new link is minted from fresh randomness.
 */
class ShareBackupIsNotATokenSourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_there_is_no_column_a_restored_token_could_be_written_into(): void
    {
        $this->assertFalse(Schema::hasColumn('tickets', 'share_token'), 'M-4 dropped it; only a rollback of phase 3 brings it back');
        $this->assertTrue(Schema::hasColumn('tickets', 'share_token_hash'));
    }

    public function test_no_application_code_writes_a_plaintext_token(): void
    {
        $offenders = [];

        foreach (File::allFiles(app_path()) as $file) {
            $source = (string) file_get_contents($file->getPathname());

            if (preg_match("/'share_token'\s*=>/", $source) === 1) {
                $offenders[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $offenders, 'only the migration names share_token, and only to drop it');
    }

    public function test_only_the_share_service_writes_the_hash_column(): void
    {
        $offenders = [];

        foreach (File::allFiles(app_path()) as $file) {
            $source = (string) file_get_contents($file->getPathname());

            if (preg_match("/'share_token_hash'\s*=>/", $source) === 1 && ! str_ends_with($file->getPathname(), 'TicketShareService.php')) {
                $offenders[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $offenders, 'a second place that writes the hash is a second place that can restore a link');
    }

    public function test_a_reissued_link_is_minted_from_fresh_randomness_and_never_derived(): void
    {
        $service = app(TicketShareService::class);
        $ticket = Ticket::factory()->create();

        $first = $service->share($ticket, null, 'en');
        $firstHash = $ticket->fresh()->share_token_hash;
        $firstHint = $ticket->fresh()->share_token_hint;

        $service->revoke($ticket);
        $second = $service->share($ticket, null, 'en');
        $secondHash = $ticket->fresh()->share_token_hash;

        $this->assertNotSame($first->token, $second->token);
        $this->assertNotSame($firstHash, $secondHash);
        $this->assertNotSame($firstHint, $ticket->fresh()->share_token_hint);

        foreach ([$first->token, (string) $firstHint, (string) $firstHash] as $old) {
            $this->assertNotSame(TicketShareService::hash($old), $secondHash, 'no old value is re-hashed into the new link');
        }

        $this->assertNull($service->findActive($first->token), 'the revoked link stays revoked');
        $this->assertNotNull($service->findActive($second->token));
    }

    public function test_the_reissue_command_has_no_way_to_import_a_token(): void
    {
        $command = app(Kernel::class)->all()['share:reissue'];
        $options = array_keys($command->getDefinition()->getOptions());

        foreach (['from', 'import', 'token', 'restore', 'file'] as $forbidden) {
            $this->assertNotContains($forbidden, $options, "share:reissue must not accept a --{$forbidden} option");
        }
    }
}
