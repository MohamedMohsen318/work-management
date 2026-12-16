<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Models\Ticket;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\QaWorld;
use Tests\TestCase;

/**
 * What an accepted or refused upload leaves behind: a bad file in a batch stores none of them, the stored name and
 * path are chosen by the server, files live on a private disk and are only served through the download route.
 */
class UploadCleanupTest extends TestCase
{
    use RefreshDatabase;

    private User $uploader;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(AttachmentService::DISK);
        $this->uploader = $this->signIn('projectManager');
    }

    public function test_one_bad_file_in_a_batch_stores_none_of_them(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), [
            'files' => [UploadedFile::fake()->create('fine.pdf', 5), UploadedFile::fake()->create('shell.php', 1), UploadedFile::fake()->create('also-fine.png', 5)],
        ])->assertSessionHasErrors('files.1');

        $this->assertSame(0, $ticket->attachments()->count());
        $this->assertSame(0, QaWorld::storedFiles());
    }

    public function test_the_stored_name_is_chosen_by_the_server_and_never_by_the_client(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => [UploadedFile::fake()->create('invoice.php.jpg', 3)]])
            ->assertSessionHasNoErrors();

        $attachment = $ticket->attachments()->firstOrFail();

        $this->assertMatchesRegularExpression('#^ticket/'.$ticket->id.'/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\.jpg$#', $attachment->path);
        $this->assertStringNotContainsString('php', $attachment->path);
        $this->assertSame('invoice.php.jpg', $attachment->original_name, 'The client name is kept for display only.');
        Storage::disk(AttachmentService::DISK)->assertExists($attachment->path);
    }

    public function test_the_extension_is_stored_in_lower_case(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => [UploadedFile::fake()->create('REPORT.PDF', 3)]])
            ->assertSessionHasNoErrors();

        $this->assertStringEndsWith('.pdf', $ticket->attachments()->firstOrFail()->path);
    }

    public function test_a_path_in_the_client_file_name_cannot_move_the_file(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => [UploadedFile::fake()->create('../../../.env.pdf', 3)]]);

        foreach ($ticket->attachments as $attachment) {
            $this->assertStringStartsWith('ticket/'.$ticket->id.'/', $attachment->path);
            $this->assertStringNotContainsString('..', $attachment->path);
            $this->assertStringNotContainsString('/', $attachment->original_name);
            $this->assertStringNotContainsString('\\', $attachment->original_name);
        }

        $this->assertSame([], array_filter(Storage::disk(AttachmentService::DISK)->allFiles(), fn (string $p): bool => ! str_starts_with($p, 'ticket/'.$ticket->id.'/')));
    }

    public function test_files_live_on_a_private_disk_outside_the_web_root(): void
    {
        $disk = (array) config('filesystems.disks.'.AttachmentService::DISK);

        $this->assertSame('private', $disk['visibility'] ?? null);
        $this->assertFalse(str_starts_with((string) $disk['root'], public_path()), 'The attachments disk must not live under public/.');
    }

    public function test_a_stored_file_cannot_be_fetched_without_going_through_the_download_route(): void
    {
        $ticket = Ticket::factory()->create();
        $this->post(route('tickets.attachments.store', $ticket), ['files' => [UploadedFile::fake()->create('spec.pdf', 3)]]);
        $attachment = $ticket->attachments()->firstOrFail();

        auth()->logout();

        $this->get(route('attachments.download', $attachment))->assertRedirect(route('login'));
        $this->assertContains($this->get('/storage/'.$attachment->path)->getStatusCode(), [403, 404]);
        $this->assertContains($this->get('/'.$attachment->path)->getStatusCode(), [403, 404]);
    }

    public function test_a_download_is_always_an_attachment_with_the_original_name(): void
    {
        $ticket = Ticket::factory()->create();
        $this->post(route('tickets.attachments.store', $ticket), ['files' => [UploadedFile::fake()->create('quarterly report.pdf', 3)]]);
        $attachment = $ticket->attachments()->firstOrFail();

        $response = $this->get(route('attachments.download', $attachment))->assertOk();

        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment', $disposition);
        $this->assertStringContainsString('quarterly', $disposition);
    }
}
