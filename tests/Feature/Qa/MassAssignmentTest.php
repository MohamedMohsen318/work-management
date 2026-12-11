<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\QaWorld;
use Tests\TestCase;

/**
 * Extra fields a client adds to a form (reference, share token, owner, role, status, disk...) must be ignored:
 * only what the form request validates may reach the database.
 */
class MassAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_ticket_edit_cannot_change_protected_columns(): void
    {
        $world = QaWorld::build();
        $this->actingAs($world->pm);
        $columns = ['reference', 'share_token', 'share_expires_at', 'share_locale', 'created_by', 'resolved_by', 'resolution_result', 'resolved_at', 'status', 'deleted_at'];
        $before = $world->ticket->fresh()->only($columns);

        $this->put(route('tickets.update', $world->ticket), [
            'title' => 'Edited title',
            'id' => 999999,
            'reference' => 'TKT-HACKED',
            'share_token' => str_repeat('A', 48),
            'share_expires_at' => '2099-01-01 00:00:00',
            'share_locale' => 'ar',
            'created_by' => $world->outsider->id,
            'resolved_by' => $world->outsider->id,
            'resolution_result' => 'fixed',
            'resolved_at' => now()->toDateTimeString(),
            'status' => TicketStatus::Resolved->value,
            'deleted_at' => now()->toDateTimeString(),
        ])->assertSessionHasNoErrors();

        $after = $world->ticket->fresh();
        $this->assertSame('Edited title', $after->title, 'The allowed field must still be saved.');
        $this->assertEquals($before, $after->only($columns));
        $this->assertSame($world->ticket->id, $after->id);
    }

    public function test_a_new_ticket_cannot_choose_its_owner_status_reference_or_link(): void
    {
        Storage::fake(AttachmentService::DISK);
        $actor = $this->signIn();
        $someoneElse = User::factory()->create();

        $this->post(route('tickets.store'), [
            'title' => 'Printer offline',
            'description' => 'The printer on floor 2 does not answer.',
            'team_id' => Team::factory()->create()->id,
            'category_id' => Category::factory()->create()->id,
            'priority' => 'low',
            'due_date' => now()->addDays(2)->toDateString(),
            'assignee_ids' => [$someoneElse->id],
            'created_by' => $someoneElse->id,
            'status' => TicketStatus::Resolved->value,
            'reference' => 'TKT-1',
            'share_token' => str_repeat('B', 48),
            'resolved_by' => $someoneElse->id,
        ])->assertSessionHasNoErrors();

        $ticket = Ticket::query()->latest('id')->firstOrFail();

        $this->assertSame($actor->id, $ticket->created_by);
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertSame('TKT-'.(1000 + $ticket->id), $ticket->reference);
        $this->assertNull($ticket->share_token);
        $this->assertNull($ticket->resolved_by);
    }

    public function test_a_task_edit_cannot_change_protected_columns(): void
    {
        $world = QaWorld::build();
        $this->actingAs($world->pm);
        $columns = ['reference', 'created_by', 'ticket_id', 'completed_at', 'carried_over_from_sprint_id', 'deleted_at'];
        $before = $world->task->fresh()->only($columns);

        $this->put(route('tasks.update', $world->task), [
            'title' => 'Edited task',
            'reference' => 'TSK-HACKED',
            'created_by' => $world->outsider->id,
            'ticket_id' => $world->ticket->id,
            'completed_at' => now()->toDateTimeString(),
            'carried_over_from_sprint_id' => $world->sprint->id,
            'deleted_at' => now()->toDateTimeString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame('Edited task', $world->task->fresh()->title);
        $this->assertEquals($before, $world->task->fresh()->only($columns));
    }

    public function test_a_comment_always_belongs_to_the_person_who_wrote_it_and_to_the_item_in_the_url(): void
    {
        $world = QaWorld::build();
        $this->actingAs($world->creator);

        $this->post(route('tickets.comments.store', $world->ticket), [
            'body' => 'A comment',
            'user_id' => $world->admin->id,
            'commentable_id' => $world->task->id,
            'commentable_type' => 'task',
        ])->assertSessionHasNoErrors();

        $comment = $world->ticket->comments()->where('body', 'A comment')->firstOrFail();
        $this->assertSame($world->creator->id, $comment->user_id);
        $this->assertSame('ticket', $comment->commentable_type);
        $this->assertSame($world->ticket->id, $comment->commentable_id);
    }

    public function test_an_upload_cannot_choose_its_disk_path_or_uploader(): void
    {
        $world = QaWorld::build();
        $this->actingAs($world->pm);

        $this->post(route('tickets.attachments.store', $world->ticket), [
            'files' => [UploadedFile::fake()->create('spec.pdf', 3)],
            'disk' => 'public',
            'path' => '../../public/spec.pdf',
            'user_id' => $world->admin->id,
            'original_name' => 'innocent.pdf',
        ])->assertSessionHasNoErrors();

        $attachment = $world->ticket->attachments()->where('original_name', 'spec.pdf')->firstOrFail();

        $this->assertSame(AttachmentService::DISK, $attachment->disk);
        $this->assertSame($world->pm->id, $attachment->user_id);
        $this->assertStringNotContainsString('..', $attachment->path);
    }

    public function test_the_profile_form_cannot_change_role_status_team_or_login(): void
    {
        $user = $this->signIn();
        $before = $user->fresh()->only(['role', 'is_active', 'team_id', 'email', 'username']);

        $this->patch(route('profile.update'), [
            'name' => 'Renamed Person',
            'locale' => 'en',
            'notify_by_email' => '1',
            'role' => UserRole::Admin->value,
            'is_active' => '0',
            'team_id' => Team::factory()->create()->id,
            'email' => 'taken-over@example.test',
            'username' => 'root',
        ])->assertSessionHasNoErrors();

        $after = $user->fresh();
        $this->assertSame('Renamed Person', $after->name);
        $this->assertEquals($before, $after->only(['role', 'is_active', 'team_id', 'email', 'username']));
        $this->assertSame(UserRole::TeamMember, $after->role);
    }

    public function test_self_registration_can_never_grant_more_than_the_lowest_working_role(): void
    {
        Mail::fake();

        $this->post(route('register.store'), [
            'name' => 'Mallory', 'username' => 'mallory', 'email' => 'mallory@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'role' => UserRole::Admin->value, 'is_active' => '1', 'email_verified_at' => now()->toDateTimeString(),
        ])->assertRedirect(route('overview'));

        $user = User::query()->where('username', 'mallory')->firstOrFail();

        $this->assertSame(UserRole::TeamMember, $user->role);
        $this->assertFalse($user->isAdmin());
        $this->assertFalse($user->canManageProjects());
    }

    public function test_an_admin_cannot_use_the_user_form_to_set_a_password_or_an_email(): void
    {
        $this->signIn('admin');
        $target = User::factory()->create(['email' => 'target@example.test']);
        $passwordBefore = $target->password;

        $this->patch(route('users.update', $target), [
            'role' => UserRole::TeamMember->value,
            'password' => 'a-brand-new-password',
            'email' => 'changed@example.test',
        ]);

        $this->assertSame($passwordBefore, $target->fresh()->password);
        $this->assertSame('target@example.test', $target->fresh()->email);
    }
}
