<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Models\Ticket;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\QaWorld;
use Tests\TestCase;

/**
 * Upload RULES about what a file is: the field must be a list of files, the listed file types (MIME and extension)
 * are accepted and everything else is refused. Counts and sizes are in UploadLimitsTest.
 */
class UploadLimitRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $uploader;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(AttachmentService::DISK);
        $this->uploader = $this->signIn('projectManager');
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
        $this->assertSame(0, QaWorld::storedFiles());
    }
}
