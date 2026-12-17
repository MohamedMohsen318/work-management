<?php

declare(strict_types=1);

namespace Tests\Feature\Phase5;

use App\Models\Attachment;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The download route is the only way bytes leave the private disk (paper 2.7.2). A file on an item the person cannot
 * see answers 404, exactly as the item does; a file on a comment they can see answers 200 with the three headers that
 * make it a download and not a page.
 */
class AttachmentDownloadAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function fileOnTicket(Ticket $ticket, User $uploader, string $name = 'report.pdf'): Attachment
    {
        Storage::fake(AttachmentService::DISK);
        Storage::disk(AttachmentService::DISK)->put('ticket/'.$ticket->id.'/'.$name, '%PDF-1.4 test');

        return $ticket->attachments()->forceCreate([
            'user_id' => $uploader->id, 'disk' => AttachmentService::DISK,
            'path' => 'ticket/'.$ticket->id.'/'.$name, 'original_name' => $name,
            'mime_type' => 'application/pdf', 'size' => 12,
        ]);
    }

    public function test_a_member_of_the_team_downloads_the_file(): void
    {
        $member = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $member->team_id]);
        $attachment = $this->fileOnTicket($ticket, $member);

        $response = $this->get(route('attachments.download', $attachment))->assertOk();

        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('report.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_a_file_outside_the_persons_scope_answers_404(): void
    {
        $outsider = $this->signIn(null, Team::factory()->create());
        $owner = User::factory()->create();
        $ticket = Ticket::factory()->create(['team_id' => Team::factory()->create()->id]);
        $attachment = $this->fileOnTicket($ticket, $owner);

        $this->get(route('attachments.download', $attachment))->assertNotFound();
    }

    public function test_a_file_on_a_comment_is_reachable_and_carries_the_stored_type(): void
    {
        $member = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $member->team_id]);

        Storage::fake(AttachmentService::DISK);

        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $member->id]);
        Storage::disk(AttachmentService::DISK)->put('ticket_comment/'.$comment->id.'/notes.txt', 'hello');
        $attachment = $comment->attachments()->forceCreate([
            'user_id' => $member->id, 'disk' => AttachmentService::DISK, 'path' => 'ticket_comment/'.$comment->id.'/notes.txt',
            'original_name' => 'notes.txt', 'mime_type' => 'text/plain', 'size' => 5,
        ]);

        $response = $this->get(route('attachments.download', $attachment))->assertOk();

        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_a_file_on_a_deleted_comment_answers_404(): void
    {
        $member = $this->signIn();
        $ticket = Ticket::factory()->create(['team_id' => $member->team_id]);

        Storage::fake(AttachmentService::DISK);
        Storage::disk(AttachmentService::DISK)->put('ticket_comment/x/deleted.txt', 'bye');

        $comment = TicketComment::factory()->create(['ticket_id' => $ticket->id, 'author_id' => $member->id]);
        $attachment = $comment->attachments()->forceCreate([
            'user_id' => $member->id, 'disk' => AttachmentService::DISK, 'path' => 'ticket_comment/x/deleted.txt',
            'original_name' => 'deleted.txt', 'mime_type' => 'text/plain', 'size' => 3,
        ]);

        $comment->delete();

        $this->get(route('attachments.download', $attachment))->assertNotFound();
    }

    public function test_a_task_file_is_scoped_by_the_task(): void
    {
        $member = $this->signIn();
        $task = Task::factory()->create(['team_id' => $member->team_id]);

        Storage::fake(AttachmentService::DISK);
        Storage::disk(AttachmentService::DISK)->put('task/'.$task->id.'/task.pdf', '%PDF-1.4');

        $attachment = $task->attachments()->forceCreate([
            'user_id' => $member->id, 'disk' => AttachmentService::DISK, 'path' => 'task/'.$task->id.'/task.pdf',
            'original_name' => 'task.pdf', 'mime_type' => 'application/pdf', 'size' => 8,
        ]);

        $this->get(route('attachments.download', $attachment))->assertOk();

        $stranger = $this->makeUser(null, Team::factory()->create());
        $this->actingAs($stranger)->get(route('attachments.download', $attachment))->assertNotFound();
    }

    public function test_an_unknown_attachment_is_a_404_not_a_500(): void
    {
        $this->signIn();

        $this->get(route('attachments.download', 999999))->assertNotFound();
    }
}
