<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\NotificationType;
use App\Enums\TeamKind;
use App\Enums\TicketCategory;
use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\ChecklistItem;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Link;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AttachmentService;
use App\Support\TeamKinds;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * One small, fully wired scenario used by the permission tests: every kind of person and every kind of item, so a
 * test only has to choose "who" and "what". Built with explicit roles, never with a factory state, so the five-role
 * world of paper 3.1 is what the tests exercise.
 *
 *  - team       : a technical team;  otherTeam : an operations team
 *  - admin      : the owner (team-less, paper 2.8 and Q-4)
 *  - pm         : the technical manager of $team
 *  - creator    : technical member of $team who created the ticket, the task, the comment, the attachment
 *  - assignee   : technical member of $team assigned to the ticket and the task
 *  - teammate   : technical member of $team, not involved
 *  - follower   : operations member of $otherTeam who follows the ticket (following grants scope, Q-3)
 *  - outsider   : operations member of $otherTeam, not involved and out of scope
 *
 * The four-role names this class used before Phase 2 (client, client_follower, stakeholder) are gone with the role.
 *
 * Every fixture is LAZY and MEMOISED: it is created the first time a test reads it ($world->ticket) and never again
 * for that world, together with only what it needs (the ticket needs its team, creator, assignee and followers; a
 * cell that only needs a user builds one user). Fixtures are built with nobody signed in, whatever the test is doing
 * at that moment, so observers and notifications see the same thing they always saw.
 *
 * lazy() is what the Qa tests use. build() still creates the whole scenario at once, because tests outside this
 * folder read it that way (they count rows or read $w->ticket after other data exists); it can go once they are moved.
 *
 * @property-read Team $team
 * @property-read Team $otherTeam
 * @property-read User $admin
 * @property-read User $pm
 * @property-read User $opsPm
 * @property-read User $creator
 * @property-read User $assignee
 * @property-read User $teammate
 * @property-read User $outsider
 * @property-read User $follower
 * @property-read Ticket $ticket
 * @property-read Task $task
 * @property-read ChecklistItem $item
 * @property-read Sprint $sprint
 * @property-read Company $company
 * @property-read Comment $comment
 * @property-read Attachment $attachment
 * @property-read Link $link
 * @property-read UserNotification $notification
 */
final class QaWorld
{
    /** @var list<string> the people of the permission table, in the order the table is written */
    public const ROLES = ['admin', 'pm', 'ops_pm', 'creator', 'assignee', 'teammate', 'follower', 'outsider'];

    /**
     * Who each person of the table really is. The role-coverage test reads this: every UserRole must appear here,
     * and every person must have an answer in every row of PermissionActions.
     *
     * @var array<string, UserRole>
     */
    public const PERSONAS = [
        'admin' => UserRole::Owner,
        'pm' => UserRole::TechnicalTeamManager,
        'ops_pm' => UserRole::OperationsTeamManager,
        'creator' => UserRole::TechnicalTeamMember,
        'assignee' => UserRole::TechnicalTeamMember,
        'teammate' => UserRole::TechnicalTeamMember,
        'follower' => UserRole::OperationsTeamMember,
        'outsider' => UserRole::OperationsTeamMember,
    ];

    /** The fixtures build() creates, in the order it always created them (so ids stay what they were). */
    private const EAGER = [
        'team', 'otherTeam', 'admin', 'pm', 'opsPm', 'creator', 'assignee', 'teammate', 'outsider', 'follower',
        'ticket', 'task', 'item', 'sprint', 'comment', 'attachment', 'link',
    ];

    /** @var array<string, object> */
    private array $made = [];

    private int $depth = 0;

    private function __construct() {}

    /** An empty world: nothing exists until a test reads it. */
    public static function lazy(): self
    {
        Storage::fake(AttachmentService::DISK);

        return new self;
    }

    /** The whole scenario at once (the old behavior, kept for the tests that read it that way). */
    public static function build(): self
    {
        $world = self::lazy();

        foreach (self::EAGER as $fixture) {
            $world->fixture($fixture);
        }

        return $world;
    }

    public function __get(string $name): object
    {
        return $this->fixture($name);
    }

    public function __isset(string $name): bool
    {
        return in_array($name, [...self::EAGER, 'notification'], true);
    }

    /** The user behind a role name, or null for a guest. */
    public function actor(string $role): ?User
    {
        return match ($role) {
            'guest' => null,
            'admin' => $this->admin,
            'pm' => $this->pm,
            'ops_pm' => $this->opsPm,
            'creator' => $this->creator,
            'assignee' => $this->assignee,
            'teammate' => $this->teammate,
            'outsider' => $this->outsider,
            'follower' => $this->follower,
            default => throw new \InvalidArgumentException("Unknown role [{$role}]"),
        };
    }

    private function fixture(string $name): object
    {
        $name = $name === 'ops_pm' ? 'opsPm' : $name;

        return $this->made[$name] ??= $this->quietly(fn (): object => $this->create($name));
    }

    private function create(string $name): object
    {
        return match ($name) {
            'team' => Team::factory()->create(['kind' => 'technical']),
            'otherTeam' => Team::factory()->create(['kind' => 'operations']),
            'admin' => User::factory()->create(['role' => UserRole::Owner, 'team_id' => null]),
            'pm' => User::factory()->create(['role' => UserRole::TechnicalTeamManager, 'team_id' => $this->team->id]),
            'opsPm' => User::factory()->create(['role' => UserRole::OperationsTeamManager, 'team_id' => $this->otherTeam->id]),
            'creator', 'assignee', 'teammate' => $this->memberOf($this->team),
            'outsider', 'follower' => $this->memberOf($this->otherTeam),
            'ticket' => $this->newTicket(),
            'company' => Company::factory()->create(),
            'cluster' => IssueCluster::query()->forceCreate([
                'title' => 'Recurring printer queue stalls', 'scope' => 'company',
                'company_id' => $this->company->id, 'status' => 'open', 'occurrences_count' => 0,
            ]),
            'task' => $this->newTask(),
            'item' => ChecklistItem::query()->forceCreate(['task_id' => $this->task->id, 'title' => 'Check the logs', 'is_done' => false, 'position' => 0]),
            'sprint' => Sprint::factory()->create(['team_id' => $this->team->id, 'created_by' => $this->pm->id]),
            'comment' => TicketComment::factory()->create([
                'ticket_id' => $this->ticket->id,
                'author_id' => $this->creator->id,
            ]),
            'attachment' => $this->newAttachment(),
            'link' => $this->ticket->links()->forceCreate([
                'user_id' => $this->creator->id, 'title' => 'Runbook', 'url' => 'https://docs.example.test/runbook',
            ]),
            'notification' => UserNotification::query()->forceCreate([
                'user_id' => $this->creator->id,
                'type' => NotificationType::cases()[0]->value,
                'title' => 'Assigned to you',
                'data' => ['ticket_id' => $this->ticket->id],
            ]),
            default => throw new \InvalidArgumentException("QaWorld has no fixture called [{$name}]"),
        };
    }

    // ------------------------------------------------------------- named states

    /** A member of the given team, in the role that matches the team's kind. */
    private function memberOf(Team $team): User
    {
        $role = ($team->kind === TeamKind::Operations)
            ? UserRole::OperationsTeamMember
            : UserRole::TechnicalTeamMember;

        return User::factory()->create(['team_id' => $team->id, 'role' => $role]);
    }

    private function newTicket(): Ticket
    {
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'created_by' => $this->creator->id]);
        $ticket->assignees()->attach($this->assignee->id);
        $ticket->followers()->attach([$this->follower->id]);

        return $ticket;
    }

    private function newTask(): Task
    {
        $task = Task::factory()->create(['team_id' => $this->team->id, 'created_by' => $this->creator->id]);
        $task->assignees()->attach($this->assignee->id);

        return $task;
    }

    private function newAttachment(): Attachment
    {
        $path = 'ticket/'.$this->ticket->id.'/qa-fixture.pdf';
        Storage::disk(AttachmentService::DISK)->put($path, '%PDF-1.4 fixture');

        return $this->ticket->attachments()->forceCreate([
            'user_id' => $this->creator->id, 'disk' => AttachmentService::DISK, 'path' => $path,
            'original_name' => 'qa-fixture.pdf', 'mime_type' => 'application/pdf', 'size' => 16,
        ]);
    }

    /**
     * Runs a builder as if nobody were signed in, then puts the signed-in user back. Fixtures are often first read
     * after actingAs(); an observer that logs "who did this" must not see that person. Nested builds (a ticket reads
     * its creator) share the outermost switch.
     */
    private function quietly(\Closure $build): object
    {
        $guard = auth()->guard();
        $previous = null;

        if ($this->depth === 0 && $guard->hasUser() && method_exists($guard, 'forgetUser')) {
            $previous = $guard->user();
            $guard->forgetUser();
        }

        $this->depth++;

        try {
            return $build();
        } finally {
            $this->depth--;

            if ($previous !== null) {
                $guard->setUser($previous);
            }
        }
    }

    // --------------------------------------------- request helpers shared by the Qa tests

    /** A colleague: a plain member of the same team as the given user. */
    public static function colleagueOf(User $user): User
    {
        // The colleague has to agree with the kind of the team, or the team rules refuse the payload that names them.
        $kind = TeamKinds::ofTeam($user->team_id === null ? null : Team::query()->find($user->team_id));
        $role = $kind === TeamKind::Operations ? UserRole::OperationsTeamMember : UserRole::TechnicalTeamMember;

        return User::factory()->create(['team_id' => $user->team_id, 'role' => $role]);
    }

    /**
     * Fake uploads named evidence-1.pdf, evidence-2.pdf... (nothing real is written, Storage is faked).
     *
     * @return list<UploadedFile>
     */
    public static function uploads(int $count, int $kilobytes = 1, string $extension = 'pdf'): array
    {
        $files = [];

        for ($i = 1; $i <= $count; $i++) {
            $files[] = UploadedFile::fake()->create("evidence-{$i}.{$extension}", $kilobytes);
        }

        return $files;
    }

    /**
     * What the "new ticket" form sends for the given person. Without an explicit assignee list, a colleague of the
     * person is created and assigned.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function ticketPayload(User $actor, array $overrides = []): array
    {
        if (! array_key_exists('assignee_ids', $overrides)) {
            $overrides['assignee_ids'] = [self::colleagueOf($actor)->id];
        }

        return $overrides + [
            'title' => 'Printer offline',
            'description' => 'The printer on floor 2 does not answer.',
            'team_id' => $actor->team_id,
            'category' => TicketCategory::Bug->value,
            'priority' => 'low',
            'due_date' => now()->addDays(2)->toDateString(),
        ];
    }

    /**
     * What the "new task" form sends for the given person.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function taskPayload(User $actor, array $overrides = []): array
    {
        return $overrides + ['title' => 'Replace toner', 'priority' => 'low', 'team_id' => $actor->team_id];
    }

    /** Pretend the ticket already holds $count files of $bytesEach bytes (rows only, no real files needed). */
    public static function seedAttachments(Ticket $ticket, User $uploader, int $count, int $bytesEach): void
    {
        for ($i = 0; $i < $count; $i++) {
            $ticket->attachments()->forceCreate([
                'user_id' => $uploader->id, 'disk' => AttachmentService::DISK, 'path' => "seed/$i.pdf",
                'original_name' => "seed$i.pdf", 'mime_type' => 'application/pdf', 'size' => $bytesEach,
            ]);
        }
    }

    /** How many files the attachments disk really holds. */
    public static function storedFiles(): int
    {
        return count(Storage::disk(AttachmentService::DISK)->allFiles());
    }
}
