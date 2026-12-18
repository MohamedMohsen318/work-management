<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\AttachmentService;
use App\Services\Operations\Work\TaskAttachmentGuard;
use App\Services\Rules\TicketAttachmentLimitException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TaskAttachmentLimitTest extends TestCase
{
    use RefreshDatabase;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(AttachmentService::DISK);
        $team = Team::factory()->create();
        $this->signIn('admin', $team);
        $this->task = Task::factory()->create(['team_id' => $team->id]);
    }

    /** Pretend the task already holds $count files of $bytesEach bytes (rows only, no real files needed). */
    private function seedAttachments(int $count, int $bytesEach): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->task->attachments()->create([
                'user_id' => auth()->id(), 'disk' => AttachmentService::DISK, 'path' => "seed/$i.pdf",
                'original_name' => "seed$i.pdf", 'mime_type' => 'application/pdf', 'size' => $bytesEach,
            ]);
        }
    }

    /** @return list<UploadedFile> */
    private function pdfs(int $count, int $kb = 10): array
    {
        return array_map(fn (int $i): UploadedFile => UploadedFile::fake()->create("new$i.pdf", $kb, 'application/pdf'), range(1, $count));
    }

    private function upload(array $files)
    {
        return $this->post(route('tasks.attachments.store', $this->task), ['files' => $files]);
    }

    public function test_the_limits_are_ten_files_and_fifty_megabytes(): void
    {
        $this->assertSame(10, TaskAttachmentGuard::MAX_FILES);
        $this->assertSame(50 * 1024 * 1024, TaskAttachmentGuard::MAX_TOTAL_BYTES);
    }

    public function test_files_within_the_limits_are_stored(): void
    {
        $this->seedAttachments(7, 1000);

        $this->upload($this->pdfs(3))->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(10, $this->task->attachments()->count());
    }

    public function test_the_eleventh_file_is_refused_and_nothing_is_stored(): void
    {
        $this->seedAttachments(8, 1000);

        $this->upload($this->pdfs(3))->assertSessionHas('error');

        $this->assertSame(8, $this->task->attachments()->count());
        $this->assertSame([], Storage::disk(AttachmentService::DISK)->allFiles());
    }

    public function test_the_total_size_is_cumulative_per_task(): void
    {
        $this->seedAttachments(1, 45 * 1024 * 1024);

        $this->upload($this->pdfs(1, 6 * 1024))->assertSessionHas('error'); // 45 MB + 6 MB

        $this->assertSame(1, $this->task->attachments()->count());
    }

    public function test_exactly_fifty_megabytes_in_total_is_allowed(): void
    {
        $this->seedAttachments(1, 40 * 1024 * 1024);

        $this->upload($this->pdfs(1, 10 * 1024))->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(2, $this->task->attachments()->count());
    }

    public function test_creating_a_task_with_more_than_fifty_megabytes_creates_nothing(): void
    {
        $before = Task::query()->count();

        $this->post(route('tasks.store'), [
            'title' => 'Too heavy', 'priority' => 'low', 'team_id' => $this->task->team_id,
            'attachments' => $this->pdfs(2, 30 * 1024),
        ])->assertSessionHas('error');

        $this->assertSame($before, Task::query()->count());
        $this->assertSame([], Storage::disk(AttachmentService::DISK)->allFiles());
    }

    public function test_tickets_are_limited_too_and_eleven_files_on_a_ticket_are_refused(): void
    {
        $ticket = Ticket::factory()->create();

        try {
            app(AttachmentService::class)->storeMany($this->pdfs(11), $ticket, auth()->user());
            $this->fail('Eleven files on one ticket must be refused.');
        } catch (TicketAttachmentLimitException) {
            $this->assertSame(0, $ticket->attachments()->count());
            $this->assertSame([], Storage::disk(AttachmentService::DISK)->allFiles());
        }
    }

    public function test_a_generator_is_read_once_so_the_ticket_files_are_still_stored_after_the_guard(): void
    {
        $ticket = Ticket::factory()->create();
        $files = $this->pdfs(3);

        $stored = app(AttachmentService::class)->storeMany((function () use ($files) {
            yield from $files;
        })(), $ticket, auth()->user());

        $this->assertCount(3, $stored);
        $this->assertSame(3, $ticket->attachments()->count());
    }

    public function test_the_messages_exist_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $this->assertTrue(app('translator')->has('task_attachments.too_many', $locale, false));
            $this->assertTrue(app('translator')->has('task_attachments.too_big', $locale, false));
        }
    }
}
