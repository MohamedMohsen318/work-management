<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\QaWorld;
use Tests\TestCase;

/**
 * Upload LIMITS: at most 10 files per request, at most 50 MB (51 200 KB) per file, and the per-ticket totals
 * (count, cumulative size, whole-request ceiling). A refused request stores nothing. File types and field rules are in
 * UploadLimitRulesTest, what ends up on disk is in UploadCleanupTest. Files are fakes (Storage::fake).
 */
class UploadLimitsTest extends TestCase
{
    use RefreshDatabase;

    private const MAX_FILES = 10;

    private const MAX_KB = 51200;

    private User $uploader;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(AttachmentService::DISK);
        // Attaching files is an edit of the ticket or task it hangs on, and in the five-role model intake belongs to
        // the operations side while a task belongs to its technical team: the owner is the one actor both allow.
        $this->uploader = $this->signIn('owner');
    }

    public function test_ten_files_are_accepted_on_a_ticket(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => QaWorld::uploads(self::MAX_FILES)])->assertSessionHasNoErrors();

        $this->assertSame(self::MAX_FILES, $ticket->attachments()->count());
        $this->assertSame(self::MAX_FILES, QaWorld::storedFiles());
    }

    public function test_eleven_files_are_refused_and_nothing_is_stored(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => QaWorld::uploads(self::MAX_FILES + 1)])->assertSessionHasErrors('files');

        $this->assertSame(0, $ticket->attachments()->count());
        $this->assertSame(0, QaWorld::storedFiles());
    }

    public function test_ten_files_are_accepted_on_a_task_and_eleven_are_not(): void
    {
        $task = Task::factory()->create();

        $this->post(route('tasks.attachments.store', $task), ['files' => QaWorld::uploads(self::MAX_FILES + 1)])->assertSessionHasErrors('files');
        $this->assertSame(0, $task->attachments()->count());

        $this->post(route('tasks.attachments.store', $task), ['files' => QaWorld::uploads(self::MAX_FILES)])->assertSessionHasNoErrors();
        $this->assertSame(self::MAX_FILES, $task->attachments()->count());
    }

    public function test_a_new_ticket_takes_ten_files_but_not_eleven(): void
    {
        $this->post(route('tickets.store'), QaWorld::ticketPayload($this->uploader, ['attachments' => QaWorld::uploads(self::MAX_FILES + 1)]))
            ->assertSessionHasErrors('attachments');

        $this->assertDatabaseCount('tickets', 0);
        $this->assertSame(0, QaWorld::storedFiles());

        $this->post(route('tickets.store'), QaWorld::ticketPayload($this->uploader, ['attachments' => QaWorld::uploads(self::MAX_FILES)]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseCount('attachments', self::MAX_FILES);
    }

    public function test_a_new_task_takes_ten_files_but_not_eleven(): void
    {
        $this->post(route('tasks.store'), QaWorld::taskPayload($this->uploader, ['attachments' => QaWorld::uploads(self::MAX_FILES + 1)]))
            ->assertSessionHasErrors('attachments');

        $this->assertDatabaseCount('tasks', 0);

        $this->post(route('tasks.store'), QaWorld::taskPayload($this->uploader, ['attachments' => QaWorld::uploads(self::MAX_FILES)]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('tasks', 1);
        $this->assertDatabaseCount('attachments', self::MAX_FILES);
    }

    public function test_a_file_of_exactly_50_mb_is_accepted_and_one_kilobyte_more_is_not(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => [UploadedFile::fake()->create('big.pdf', self::MAX_KB)]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $ticket->attachments()->count());

        $this->post(route('tickets.attachments.store', $ticket), ['files' => [UploadedFile::fake()->create('too-big.pdf', self::MAX_KB + 1)]])
            ->assertSessionHasErrors('files.0');
        $this->assertSame(1, $ticket->attachments()->count());
    }

    public function test_the_size_limit_applies_to_new_tickets_and_tasks_too(): void
    {
        $this->post(route('tickets.store'), QaWorld::ticketPayload($this->uploader, ['attachments' => [UploadedFile::fake()->create('too-big.pdf', self::MAX_KB + 1)]]))
            ->assertSessionHasErrors('attachments.0');
        $this->post(route('tasks.store'), QaWorld::taskPayload($this->uploader, ['attachments' => [UploadedFile::fake()->create('too-big.pdf', self::MAX_KB + 1)]]))
            ->assertSessionHasErrors('attachments.0');

        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_the_total_number_of_files_on_one_ticket_is_capped(): void
    {
        $ticket = Ticket::factory()->create();
        QaWorld::seedAttachments($ticket, $this->uploader, self::MAX_FILES, 1000);

        $this->post(route('tickets.attachments.store', $ticket), ['files' => QaWorld::uploads(1)])->assertSessionHas('error');

        $this->assertSame(self::MAX_FILES, $ticket->attachments()->count());
        $this->assertSame(0, QaWorld::storedFiles());

        $ticket->attachments()->first()->delete(); // room for one again

        $this->post(route('tickets.attachments.store', $ticket), ['files' => QaWorld::uploads(1)])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(self::MAX_FILES, $ticket->attachments()->count());
    }

    public function test_the_eleventh_file_on_a_ticket_is_refused_and_nothing_is_stored(): void
    {
        $ticket = Ticket::factory()->create();
        QaWorld::seedAttachments($ticket, $this->uploader, 8, 1000);

        $this->post(route('tickets.attachments.store', $ticket), ['files' => QaWorld::uploads(3)])->assertSessionHas('error');

        $this->assertSame(8, $ticket->attachments()->count());
        $this->assertSame(0, QaWorld::storedFiles());
    }

    public function test_the_total_size_on_a_ticket_is_cumulative(): void
    {
        $ticket = Ticket::factory()->create();
        QaWorld::seedAttachments($ticket, $this->uploader, 1, 45 * 1024 * 1024);

        $this->post(route('tickets.attachments.store', $ticket), ['files' => QaWorld::uploads(1, 6 * 1024)])->assertSessionHas('error'); // 45 MB + 6 MB

        $this->assertSame(1, $ticket->attachments()->count());
        $this->assertSame(0, QaWorld::storedFiles());
    }

    public function test_exactly_fifty_megabytes_in_total_on_a_ticket_is_accepted(): void
    {
        $ticket = Ticket::factory()->create();
        QaWorld::seedAttachments($ticket, $this->uploader, 1, 40 * 1024 * 1024);

        $this->post(route('tickets.attachments.store', $ticket), ['files' => QaWorld::uploads(1, 10 * 1024)])
            ->assertSessionHasNoErrors()->assertSessionMissing('error'); // 40 MB + 10 MB

        $this->assertSame(2, $ticket->attachments()->count());
        $this->assertSame(1, QaWorld::storedFiles());
    }

    public function test_the_whole_request_has_a_size_ceiling_on_a_ticket(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => QaWorld::uploads(2, 30 * 1024)])->assertSessionHas('error'); // 60 MB in one request

        $this->assertSame(0, $ticket->attachments()->count());
        $this->assertSame(0, QaWorld::storedFiles());
    }

    public function test_creating_a_ticket_with_more_than_fifty_megabytes_creates_no_ticket_and_stores_no_file(): void
    {
        $this->post(route('tickets.store'), QaWorld::ticketPayload($this->uploader, ['attachments' => QaWorld::uploads(2, 30 * 1024)]))->assertSessionHas('error');

        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame(0, QaWorld::storedFiles());
    }
}
