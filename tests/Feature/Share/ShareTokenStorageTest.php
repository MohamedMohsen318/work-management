<?php

declare(strict_types=1);

namespace Tests\Feature\Share;

use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketShareService;
use App\Services\Tech\Tickets\ShareLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * G-1 and G-5: the database holds no working token in plain text, and the hash it holds is compared
 * exactly. A dump, a backup or a screenshot of the table is not a key.
 */
class ShareTokenStorageTest extends TestCase
{
    use RefreshDatabase;

    private function share(Ticket $ticket): ShareLink
    {
        return app(TicketShareService::class)->share($ticket, null, 'en');
    }

    public function test_the_plaintext_column_is_gone_and_only_the_hash_is_stored(): void
    {
        $link = $this->share(Ticket::factory()->create());

        $this->assertFalse(Schema::hasColumn('tickets', 'share_token'), 'M-4 drops the plaintext column');

        $row = DB::table('tickets')->where('id', $link->ticket->id)->first();
        $this->assertSame(TicketShareService::hash($link->token), $row->share_token_hash);
        $this->assertSame(substr($link->token, -TicketShareService::HINT_LENGTH), $row->share_token_hint);
    }

    public function test_no_column_of_the_row_holds_the_token(): void
    {
        $link = $this->share(Ticket::factory()->create());

        $row = (array) DB::table('tickets')->where('id', $link->ticket->id)->first();

        foreach ($row as $column => $value) {
            $this->assertStringNotContainsString($link->token, (string) $value, "column {$column} holds the plaintext token");
        }
    }

    public function test_the_hint_is_the_last_six_characters_and_is_never_a_key(): void
    {
        $service = app(TicketShareService::class);
        $link = $this->share(Ticket::factory()->create());
        $hint = $link->ticket->fresh()->share_token_hint;

        $this->assertSame(6, strlen($hint));
        $this->assertSame(substr($link->token, -6), $hint);
        $this->assertNotSame($link->token, $hint);
        $this->assertNull($service->findActive($hint), 'the hint never opens the page');
    }

    public function test_the_public_page_never_renders_the_token_or_the_hint(): void
    {
        $link = $this->share(Ticket::factory()->create());
        $html = $this->get($link->url())->assertOk()->getContent();

        $this->assertStringNotContainsString($link->token, $html);
        $this->assertStringNotContainsString((string) $link->ticket->fresh()->share_token_hint, $html);
    }

    public function test_a_rotated_link_kills_the_old_one(): void
    {
        $ticket = Ticket::factory()->create();
        $service = app(TicketShareService::class);

        $first = $this->share($ticket);
        $second = $this->share($ticket);

        $this->get($first->url())->assertNotFound();
        $this->get($second->url())->assertOk();
        $this->assertNull($service->findActive($first->token));
        $this->assertSame(1, Ticket::query()->whereNotNull('share_token_hash')->count());
    }

    /**
     * G-5: the column is ascii_bin, so the comparison is byte for byte. Under the table's default collation an upper
     * case copy of the hash would find the row, which is exactly what a case-insensitive token column did before.
     */
    public function test_the_hash_column_compares_exactly(): void
    {
        $link = $this->share(Ticket::factory()->create());
        $hash = TicketShareService::hash($link->token);

        $this->assertSame(1, Ticket::query()->where('share_token_hash', $hash)->count());
        $this->assertSame(0, Ticket::query()->where('share_token_hash', strtoupper($hash))->count(), 'a case-insensitive column would match here');
        $this->assertSame(0, Ticket::query()->where('share_token_hash', TicketShareService::hash('another-token'))->count());
    }

    public function test_the_hash_is_a_sha256_of_the_token(): void
    {
        $link = $this->share(Ticket::factory()->create());

        $this->assertSame(hash('sha256', $link->token), $link->ticket->fresh()->share_token_hash);
        $this->assertSame(64, strlen($link->ticket->fresh()->share_token_hash));
    }
}
