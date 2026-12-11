<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Attachment;
use App\Models\ChecklistItem;
use App\Models\Comment;
use App\Models\Link;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Support\Facades\Storage;

/**
 * One small, fully wired scenario used by the permission tests: every kind of person and every kind of item,
 * so a test only has to choose "who" and "what". Built with the existing factories only.
 *
 *  - creator   : team member who created the ticket, the task, the comment, the attachment
 *  - assignee  : team member assigned to the ticket and the task
 *  - teammate  : team member of the SAME team, not involved
 *  - outsider  : team member of ANOTHER team, not involved
 *  - pm, admin : project manager, administrator
 *  - follower  : team member of ANOTHER team who follows the ticket (target rule Q-3: following grants scope)
 *  - stakeholder : the client (read-only role), not following anything ("client" in the permission table)
 *  - clientFollower : a client who follows the ticket (the admin or staff added them, T-04)
 */
final class QaWorld
{
    /** @var list<string> */
    public const ROLES = ['admin', 'pm', 'creator', 'assignee', 'teammate', 'follower', 'outsider', 'client', 'client_follower'];

    public Team $team;

    public Team $otherTeam;

    public User $admin;

    public User $pm;

    public User $creator;

    public User $assignee;

    public User $teammate;

    public User $outsider;

    public User $stakeholder;

    public User $follower;

    public User $clientFollower;

    public Ticket $ticket;

    public Task $task;

    public Sprint $sprint;

    public Comment $comment;

    public Attachment $attachment;

    public Link $link;

    public ChecklistItem $item;

    public static function build(): self
    {
        Storage::fake(AttachmentService::DISK);

        $w = new self;
        $w->team = Team::factory()->create();
        $w->otherTeam = Team::factory()->create();

        $w->admin = User::factory()->admin()->create(['team_id' => $w->team->id]);
        $w->pm = User::factory()->projectManager()->create(['team_id' => $w->team->id]);
        $w->creator = User::factory()->create(['team_id' => $w->team->id]);
        $w->assignee = User::factory()->create(['team_id' => $w->team->id]);
        $w->teammate = User::factory()->create(['team_id' => $w->team->id]);
        $w->outsider = User::factory()->create(['team_id' => $w->otherTeam->id]);
        $w->stakeholder = User::factory()->stakeholder()->create(['team_id' => $w->team->id]);
        $w->follower = User::factory()->create(['team_id' => $w->otherTeam->id]);
        $w->clientFollower = User::factory()->stakeholder()->create(['team_id' => $w->team->id]);

        $w->ticket = Ticket::factory()->create(['team_id' => $w->team->id, 'created_by' => $w->creator->id]);
        $w->ticket->assignees()->attach($w->assignee->id);
        $w->ticket->followers()->attach([$w->follower->id, $w->clientFollower->id]);

        $w->task = Task::factory()->create(['team_id' => $w->team->id, 'created_by' => $w->creator->id]);
        $w->task->assignees()->attach($w->assignee->id);
        $w->item = ChecklistItem::query()->forceCreate(['task_id' => $w->task->id, 'title' => 'Check the logs', 'is_done' => false, 'position' => 0]);

        $w->sprint = Sprint::factory()->create(['team_id' => $w->team->id, 'created_by' => $w->pm->id]);

        $w->comment = Comment::factory()->create([
            'commentable_type' => $w->ticket->getMorphClass(),
            'commentable_id' => $w->ticket->id,
            'user_id' => $w->creator->id,
        ]);

        $path = 'ticket/'.$w->ticket->id.'/qa-fixture.pdf';
        Storage::disk(AttachmentService::DISK)->put($path, '%PDF-1.4 fixture');
        $w->attachment = $w->ticket->attachments()->forceCreate([
            'user_id' => $w->creator->id, 'disk' => AttachmentService::DISK, 'path' => $path,
            'original_name' => 'qa-fixture.pdf', 'mime_type' => 'application/pdf', 'size' => 16,
        ]);

        $w->link = $w->ticket->links()->forceCreate([
            'user_id' => $w->creator->id, 'title' => 'Runbook', 'url' => 'https://docs.example.test/runbook',
        ]);

        return $w;
    }

    /** The user behind a role name, or null for a guest. */
    public function actor(string $role): ?User
    {
        return match ($role) {
            'guest' => null,
            'admin' => $this->admin,
            'pm' => $this->pm,
            'creator' => $this->creator,
            'assignee' => $this->assignee,
            'teammate' => $this->teammate,
            'outsider' => $this->outsider,
            'follower' => $this->follower,
            'client', 'stakeholder' => $this->stakeholder,
            'client_follower' => $this->clientFollower,
            default => throw new \InvalidArgumentException("Unknown role [{$role}]"),
        };
    }
}
