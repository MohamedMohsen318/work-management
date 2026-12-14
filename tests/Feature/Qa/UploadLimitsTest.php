<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Models\Category;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Upload rules: at most 10 files per request, at most 50 MB (51 200 KB) per file, a fixed list of file types,
 * private storage and server-chosen file names. Files are fakes (Storage::fake), nothing real is written.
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
        $this->uploader = $this->signIn('projectManager');
    }

    /** @return list<UploadedFile> */
    private function files(int $count, int $kilobytes = 1, string $extension = 'pdf'): array
    {
        $files = [];

        for ($i = 1; $i <= $count; $i++) {
            $files[] = UploadedFile::fake()->create("evidence-{$i}.{$extension}", $kilobytes);
        }

        return $files;
    }

    /** @return array<string, mixed> */
    private function ticketPayload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Printer offline',
            'description' => 'The printer on floor 2 does not answer.',
            'team_id' => auth()->user()->team_id,
            'category_id' => Category::factory()->create()->id,
            'priority' => 'low',
            'due_date' => now()->addDays(2)->toDateString(),
            'assignee_ids' => [User::factory()->create(['team_id' => auth()->user()->team_id])->id],
        ];
    }

    /** @return array<string, mixed> */
    private function taskPayload(array $overrides = []): array
    {
        return $overrides + ['title' => 'Replace toner', 'priority' => 'low', 'team_id' => auth()->user()->team_id];
    }

    private function storedFiles(): int
    {
        return count(Storage::disk(AttachmentService::DISK)->allFiles());
    }

    // ------------------------------------------------- number of files per request

    public function test_ten_files_are_accepted_on_a_ticket(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => $this->files(self::MAX_FILES)])->assertSessionHasNoErrors();

        $this->assertSame(self::MAX_FILES, $ticket->attachments()->count());
        $this->assertSame(self::MAX_FILES, $this->storedFiles());
    }

    public function test_eleven_files_are_refused_and_nothing_is_stored(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => $this->files(self::MAX_FILES + 1)])->assertSessionHasErrors('files');

        $this->assertSame(0, $ticket->attachments()->count());
        $this->assertSame(0, $this->storedFiles());
    }

    public function test_ten_files_are_accepted_on_a_task_and_eleven_are_not(): void
    {
        $task = Task::factory()->create();

        $this->post(route('tasks.attachments.store', $task), ['files' => $this->files(self::MAX_FILES + 1)])->assertSessionHasErrors('files');
        $this->assertSame(0, $task->attachments()->count());

        $this->post(route('tasks.attachments.store', $task), ['files' => $this->files(self::MAX_FILES)])->assertSessionHasNoErrors();
        $this->assertSame(self::MAX_FILES, $task->attachments()->count());
    }

    public function test_a_new_ticket_takes_ten_files_but_not_eleven(): void
    {
        $this->post(route('tickets.store'), $this->ticketPayload(['attachments' => $this->files(self::MAX_FILES + 1)]))
            ->assertSessionHasErrors('attachments');

        $this->assertDatabaseCount('tickets', 0);
        $this->assertSame(0, $this->storedFiles());

        $this->post(route('tickets.store'), $this->ticketPayload(['attachments' => $this->files(self::MAX_FILES)]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseCount('attachments', self::MAX_FILES);
    }

    public function test_a_new_task_takes_ten_files_but_not_eleven(): void
    {
        $this->post(route('tasks.store'), $this->taskPayload(['attachments' => $this->files(self::MAX_FILES + 1)]))
            ->assertSessionHasErrors('attachments');

        $this->assertDatabaseCount('tasks', 0);

        $this->post(route('tasks.store'), $this->taskPayload(['attachments' => $this->files(self::MAX_FILES)]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('tasks', 1);
        $this->assertDatabaseCount('attachments', self::MAX_FILES);
    }

    public function test_the_files_field_is_required_and_must_be_a_list(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), [])->assertSessionHasErrors('files');
        $this->post(route('tickets.attachments.store', $ticket), ['files' => []])->assertSessionHasErrors('files');
        $this->post(route('tickets.attachments.store', $ticket), ['files' => 'not-a-list'])->assertSessionHasErrors('files');
        $this->post(route('tickets.attachments.store', $ticket), ['files' => ['just text, not a file']])->assertSessionHasErrors('files.0');

        $this->assertSame(0, $ticket->attachments()->count());
    }

    // ---------------------------------------------------------- size of one file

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
        $this->post(route('tickets.store'), $this->ticketPayload(['attachments' => [UploadedFile::fake()->create('too-big.pdf', self::MAX_KB + 1)]]))
            ->assertSessionHasErrors('attachments.0');
        $this->post(route('tasks.store'), $this->taskPayload(['attachments' => [UploadedFile::fake()->create('too-big.pdf', self::MAX_KB + 1)]]))
            ->assertSessionHasErrors('attachments.0');

        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_one_bad_file_in_a_batch_stores_none_of_them(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), [
            'files' => [UploadedFile::fake()->create('fine.pdf', 5), UploadedFile::fake()->create('shell.php', 1), UploadedFile::fake()->create('also-fine.png', 5)],
        ])->assertSessionHasErrors('files.1');

        $this->assertSame(0, $ticket->attachments()->count());
        $this->assertSame(0, $this->storedFiles());
    }

    // ------------------------------------------------------------- file types

    /** @return array<string, array{0: string}> */
    public static function allowedExtensions(): array
    {
        return array_combine(
            ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'docx', 'doc', 'xlsx', 'csv', 'txt', 'zip', 'log'],
            array_map(fn (string $e): array => [$e], ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'docx', 'doc', 'xlsx', 'csv', 'txt', 'zip', 'log']),
        );
    }

    #[DataProvider('allowedExtensions')]
    public function test_the_listed_file_types_are_accepted(string $extension): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => [UploadedFile::fake()->create("evidence.{$extension}", 2)]])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $ticket->attachments()->count());
    }

    /** @return array<string, array{0: string}> */
    public static function refusedNames(): array
    {
        $names = ['shell.php', 'shell.phtml', 'shell.phar', 'page.html', 'page.htm', 'vector.svg', 'run.exe', 'run.sh', 'run.bat', 'app.js',
            'web.jsp', 'web.asp', 'web.aspx', '.htaccess', 'SHELL.PHP', 'photo.jpg.php', 'archive.zip.exe', 'noextension'];

        return array_combine($names, array_map(fn (string $n): array => [$n], $names));
    }

    #[DataProvider('refusedNames')]
    public function test_everything_else_is_refused(string $name): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => [UploadedFile::fake()->create($name, 2)]])
            ->assertSessionHasErrors('files.0');

        $this->assertSame(0, $ticket->attachments()->count());
        $this->assertSame(0, $this->storedFiles());
    }

    // --------------------------------------------------------- how files are kept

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

    // ------------------------------------------- total per ticket (TicketAttachmentGuard, via AttachmentService::storeMany)

    /** Pretend the ticket already holds $count files of $bytesEach bytes (rows only, no real files needed). */
    private function seedAttachments(Ticket $ticket, int $count, int $bytesEach): void
    {
        for ($i = 0; $i < $count; $i++) {
            $ticket->attachments()->forceCreate([
                'user_id' => $this->uploader->id, 'disk' => AttachmentService::DISK, 'path' => "seed/$i.pdf",
                'original_name' => "seed$i.pdf", 'mime_type' => 'application/pdf', 'size' => $bytesEach,
            ]);
        }
    }

    public function test_the_total_number_of_files_on_one_ticket_is_capped(): void
    {
        $ticket = Ticket::factory()->create();
        $this->seedAttachments($ticket, self::MAX_FILES, 1000);

        $this->post(route('tickets.attachments.store', $ticket), ['files' => $this->files(1)])->assertSessionHas('error');

        $this->assertSame(self::MAX_FILES, $ticket->attachments()->count());
        $this->assertSame(0, $this->storedFiles());

        $ticket->attachments()->first()->delete(); // room for one again

        $this->post(route('tickets.attachments.store', $ticket), ['files' => $this->files(1)])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(self::MAX_FILES, $ticket->attachments()->count());
    }

    public function test_the_eleventh_file_on_a_ticket_is_refused_and_nothing_is_stored(): void
    {
        $ticket = Ticket::factory()->create();
        $this->seedAttachments($ticket, 8, 1000);

        $this->post(route('tickets.attachments.store', $ticket), ['files' => $this->files(3)])->assertSessionHas('error');

        $this->assertSame(8, $ticket->attachments()->count());
        $this->assertSame(0, $this->storedFiles());
    }

    public function test_the_total_size_on_a_ticket_is_cumulative(): void
    {
        $ticket = Ticket::factory()->create();
        $this->seedAttachments($ticket, 1, 45 * 1024 * 1024);

        $this->post(route('tickets.attachments.store', $ticket), ['files' => $this->files(1, 6 * 1024)])->assertSessionHas('error'); // 45 MB + 6 MB

        $this->assertSame(1, $ticket->attachments()->count());
        $this->assertSame(0, $this->storedFiles());
    }

    public function test_exactly_fifty_megabytes_in_total_on_a_ticket_is_accepted(): void
    {
        $ticket = Ticket::factory()->create();
        $this->seedAttachments($ticket, 1, 40 * 1024 * 1024);

        $this->post(route('tickets.attachments.store', $ticket), ['files' => $this->files(1, 10 * 1024)])
            ->assertSessionHasNoErrors()->assertSessionMissing('error'); // 40 MB + 10 MB

        $this->assertSame(2, $ticket->attachments()->count());
        $this->assertSame(1, $this->storedFiles());
    }

    public function test_the_whole_request_has_a_size_ceiling_on_a_ticket(): void
    {
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.attachments.store', $ticket), ['files' => $this->files(2, 30 * 1024)])->assertSessionHas('error'); // 60 MB in one request

        $this->assertSame(0, $ticket->attachments()->count());
        $this->assertSame(0, $this->storedFiles());
    }

    public function test_creating_a_ticket_with_more_than_fifty_megabytes_creates_no_ticket_and_stores_no_file(): void
    {
        $this->post(route('tickets.store'), $this->ticketPayload(['attachments' => $this->files(2, 30 * 1024)]))->assertSessionHas('error');

        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('attachments', 0);
        $this->assertSame(0, $this->storedFiles());
    }
}
