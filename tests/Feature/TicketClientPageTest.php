<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Enums\Priority;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\ActivityLog;
use App\Models\Comment;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The ticket PAGE for a client who follows the ticket (T-02, T-04). The query and the actions already refuse a client;
 * this is the screen: reference, title, description, status, priority, category and due date only. Everything else is
 * the staff side of the page (TicketPolicy::viewInternal) and the follow buttons follow TicketPolicy::follow.
 */
class TicketClientPageTest extends TestCase
{
    use RefreshDatabase;

    private Ticket $ticket;

    private User $client;

    private User $member;

    /** @var list<string> What staff see and a client must not: comment, file, link, people, company, context, activity. */
    private const INTERNAL = [
        'Internal remark kappa',
        'internal-mu.pdf',
        'Internal link lambda',
        'Zeta Assignee Person',
        'Iota Creator Person',
        'Omicron Follower Person',
        'Secret Customer Omega',
        'Context source nu',
        'Activity excerpt sigma',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(AttachmentService::DISK);

        $team = Team::factory()->create();
        $creator = $this->makeUser(null, $team, ['name' => 'Iota Creator Person']);
        $assignee = $this->makeUser(null, $team, ['name' => 'Zeta Assignee Person']);
        $follower = $this->makeUser(null, Team::factory()->create(), ['name' => 'Omicron Follower Person']);
        $this->member = $this->makeUser(null, $team, ['name' => 'Member Viewer Person']);
        $this->client = $this->makeUser('stakeholder', $team, ['name' => 'Client Viewer Person']);

        $this->ticket = Ticket::factory()->create([
            'team_id' => $team->id,
            'created_by' => $creator->id,
            'category' => TicketCategory::DataQuality,
            'title' => 'Printer firmware fault',
            'description' => 'The printer stops after the firmware update.',
            'priority' => Priority::Critical,
            'status' => TicketStatus::InProgress,
            'due_date' => now()->addDays(3),
            'company_id' => Company::factory()->create(['name' => 'Secret Customer Omega'])->id,
            'context' => ['source' => 'Context source nu'],
        ]);

        $this->ticket->assignees()->attach($assignee->id);
        $this->ticket->followers()->attach([$this->client->id, $follower->id]);

        Comment::factory()->create([
            'commentable_type' => $this->ticket->getMorphClass(),
            'commentable_id' => $this->ticket->id,
            'user_id' => $creator->id,
            'body' => 'Internal remark kappa',
        ]);

        $this->ticket->attachments()->forceCreate([
            'user_id' => $creator->id, 'disk' => AttachmentService::DISK, 'path' => 'ticket/'.$this->ticket->id.'/internal-mu.pdf',
            'original_name' => 'internal-mu.pdf', 'mime_type' => 'application/pdf', 'size' => 16,
        ]);

        $this->ticket->links()->forceCreate(['user_id' => $creator->id, 'title' => 'Internal link lambda', 'url' => 'https://docs.example.test/lambda']);

        ActivityLog::query()->forceCreate([
            'subject_type' => $this->ticket->getMorphClass(), 'subject_id' => $this->ticket->id, 'causer_id' => $creator->id,
            'event' => ActivityEvent::CommentAdded, 'properties' => ['excerpt' => 'Activity excerpt sigma'], 'created_at' => now(),
        ]);
    }

    public function test_a_client_who_follows_the_ticket_sees_the_allowed_fields_only(): void
    {
        $page = $this->actingAs($this->client)->get(route('tickets.show', $this->ticket))->assertOk();

        // allowed
        $page->assertSee($this->ticket->reference)
            ->assertSee('Printer firmware fault')
            ->assertSee('The printer stops after the firmware update.')
            ->assertSee(TicketStatus::InProgress->label())
            ->assertSee(Priority::Critical->label())
            ->assertSee(TicketCategory::DataQuality->label())
            ->assertSee($this->ticket->due_date->translatedFormat('M j, Y'));

        // not allowed: the comment body, the file name, the link, the people, the company, the context, the activity
        foreach (self::INTERNAL as $secret) {
            $page->assertDontSee($secret);
        }

        $page->assertDontSee('data-company', false);
    }

    public function test_a_client_follower_gets_no_follow_button_and_no_form_that_writes(): void
    {
        $page = $this->actingAs($this->client)->get(route('tickets.show', $this->ticket))->assertOk();

        foreach (['tickets.follow', 'tickets.unfollow', 'tickets.comments.store', 'tickets.attachments.store', 'tickets.links.store', 'tickets.reminders.store'] as $route) {
            $page->assertDontSee(route($route, $this->ticket), false);
        }
    }

    public function test_a_team_member_sees_all_of_them(): void
    {
        $page = $this->actingAs($this->member)->get(route('tickets.show', $this->ticket))->assertOk();

        foreach (self::INTERNAL as $visible) {
            $page->assertSee($visible);
        }

        $page->assertSee('data-company', false)
            ->assertSee(route('tickets.follow', $this->ticket), false) // this member does not follow it yet
            ->assertSee(route('tickets.comments.store', $this->ticket), false)
            ->assertSee('Printer firmware fault')
            ->assertSee(TicketCategory::DataQuality->label());
    }

    public function test_a_project_manager_sees_them_too(): void
    {
        $page = $this->actingAs($this->makeUser('projectManager'))->get(route('tickets.show', $this->ticket))->assertOk();

        foreach (self::INTERNAL as $visible) {
            $page->assertSee($visible);
        }
    }

    public function test_the_page_asks_the_policy_not_a_role_name(): void
    {
        $this->assertTrue($this->member->can('viewInternal', $this->ticket));
        $this->assertTrue($this->makeUser('projectManager')->can('viewInternal', $this->ticket));
        $this->assertFalse($this->client->can('viewInternal', $this->ticket));

        // a member from another team who does not follow it cannot see the ticket at all, so there is no staff side for them either
        $this->assertFalse($this->makeUser()->can('viewInternal', $this->ticket));
    }
}
