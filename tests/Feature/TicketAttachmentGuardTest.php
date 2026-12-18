<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Ticket;
use App\Services\AttachmentService;
use App\Services\Rules\TicketAttachmentLimitException;
use App\Services\Tech\Tickets\TicketAttachmentGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * The ticket attachment rule: 10 files and 50 MB in total (existing + new), the same rule as tasks.
 * This tests the guard itself. It does not test the upload routes: AttachmentService::storeMany has to call the guard
 * first, and that hook is a request to the owner of that file (docs/architecture.md), so UploadLimitsTest keeps its two
 * incomplete ticket tests until it exists.
 */
class TicketAttachmentGuardTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ticket = Ticket::factory()->create();
    }

    /** Pretend the ticket already holds $count files of $bytesEach bytes (rows only, no real files needed). */
    private function seedAttachments(int $count, int $bytesEach): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->ticket->attachments()->forceCreate([
                'user_id' => $this->ticket->created_by, 'disk' => AttachmentService::DISK, 'path' => "seed/$i.pdf",
                'original_name' => "seed$i.pdf", 'mime_type' => 'application/pdf', 'size' => $bytesEach,
            ]);
        }
    }

    /** @return list<UploadedFile> */
    private function pdfs(int $count, int $kb = 10): array
    {
        return array_map(fn (int $i): UploadedFile => UploadedFile::fake()->create("new$i.pdf", $kb, 'application/pdf'), range(1, $count));
    }

    private function guard(): TicketAttachmentGuard
    {
        return app(TicketAttachmentGuard::class);
    }

    public function test_the_limits_are_ten_files_and_fifty_megabytes(): void
    {
        $this->assertSame(10, TicketAttachmentGuard::MAX_FILES);
        $this->assertSame(50 * 1024 * 1024, TicketAttachmentGuard::MAX_TOTAL_BYTES);
    }

    public function test_files_within_the_limits_pass(): void
    {
        $this->seedAttachments(7, 1000);

        $this->guard()->assertWithin($this->ticket, $this->pdfs(3));
        $this->guard()->assertWithin($this->ticket, []);

        $this->assertSame(7, $this->ticket->attachments()->count());
    }

    public function test_the_eleventh_file_is_refused(): void
    {
        $this->seedAttachments(8, 1000);

        $this->expectException(TicketAttachmentLimitException::class);

        $this->guard()->assertWithin($this->ticket, $this->pdfs(3));
    }

    public function test_the_total_size_is_cumulative_per_ticket(): void
    {
        $this->seedAttachments(1, 45 * 1024 * 1024);

        $this->expectException(TicketAttachmentLimitException::class);

        $this->guard()->assertWithin($this->ticket, $this->pdfs(1, 6 * 1024)); // 45 MB + 6 MB
    }

    public function test_exactly_fifty_megabytes_in_total_is_allowed(): void
    {
        $this->seedAttachments(1, 40 * 1024 * 1024);

        $this->guard()->assertWithin($this->ticket, $this->pdfs(1, 10 * 1024));

        $this->assertSame(1, $this->ticket->attachments()->count());
    }

    public function test_one_request_cannot_carry_more_than_fifty_megabytes(): void
    {
        $this->expectException(TicketAttachmentLimitException::class);

        $this->guard()->assertWithin($this->ticket, $this->pdfs(10, 6 * 1024)); // 10 x 6 MB = 60 MB
    }

    public function test_the_messages_exist_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $this->assertTrue(app('translator')->has('ticket_attachments.too_many', $locale, false));
            $this->assertTrue(app('translator')->has('ticket_attachments.too_big', $locale, false));
        }
    }
}
