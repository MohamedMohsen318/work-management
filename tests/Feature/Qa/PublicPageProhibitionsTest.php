<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Enums\TicketCategory;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Services\AttachmentService;
use App\Services\Tech\Tickets\TicketShareService;
use App\Services\Tech\Tickets\ShareLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * the four prohibitions, one named test each, attacking the page from outside. They are the contract the
 * customer surface is allowed to have, and the allowlist in TicketShareService::publicView() is unchanged by phase 3.
 */
class PublicPageProhibitionsTest extends TestCase
{
    use RefreshDatabase;

    private function fullyLoaded(): array
    {
        $team = Team::factory()->operations()->create(['name' => 'Prohibited Team Rho']);
        $creator = $this->makeUser('operationsManager', $team, ['name' => 'Creator Person Sigma', 'username' => 'creator.sigma', 'email' => 'creator.sigma@example.test']);
        $assignee = $this->makeUser('operationsMember', $team, ['name' => 'Assignee Person Pi', 'username' => 'assignee.pi', 'email' => 'assignee.pi@example.test']);

        $ticket = Ticket::factory()->create([
            'team_id' => $team->id,
            'created_by' => $creator->id,
            'category' => TicketCategory::Configuration,
            'needs_tech' => true,
            'title' => 'Visible title',
            'description' => '<p>Visible description</p>',
        ]);
        $ticket->assignees()->attach($assignee->id);
        $ticket->followers()->attach($assignee->id);
        $ticket->comments()->forceCreate(['author_id' => $creator->id, 'body' => 'Internal comment forbidden-1']);
        Task::factory()->create(['ticket_id' => $ticket->id, 'team_id' => $team->id, 'title' => 'Internal task forbidden-2']);

        Storage::fake(AttachmentService::DISK);
        $ticket->attachments()->forceCreate([
            'user_id' => $creator->id, 'disk' => AttachmentService::DISK, 'path' => 'a/b.pdf',
            'original_name' => 'forbidden-3.pdf', 'mime_type' => 'application/pdf', 'size' => 10,
        ]);

        return [$ticket, $creator, $assignee, $team];
    }

    private function html(ShareLink $link): string
    {
        return $this->get($link->url())->assertOk()->getContent();
    }

    public function test_no_internal_comment_appears_on_the_client_page(): void
    {
        [$ticket] = $this->fullyLoaded();
        $link = app(TicketShareService::class)->share($ticket, null, 'en');
        $html = $this->html($link);

        $this->assertStringNotContainsString('Internal comment forbidden-1', $html);
        $this->assertStringNotContainsString('comment', strtolower(strip_tags($html)), 'no comment block at all');

        // and the field list did not grow to make room for one
        $this->assertEqualsCanonicalizing(
            ['reference', 'title', 'description', 'status', 'priority', 'created_at', 'updated_at', 'due_date', 'resolution', 'expires_at'],
            array_keys(app(TicketShareService::class)->publicView($ticket->fresh())),
        );
    }

    public function test_no_staff_name_or_staff_data_appears_on_the_client_page(): void
    {
        [$ticket, $creator, $assignee] = $this->fullyLoaded();
        $html = $this->html(app(TicketShareService::class)->share($ticket, null, 'en'));

        foreach ([
            'Creator Person Sigma', 'creator.sigma', 'creator.sigma@example.test',
            'Assignee Person Pi', 'assignee.pi', 'assignee.pi@example.test',
            'tickets/'.$ticket->id, '"id":'.$ticket->id, '"id":'.$creator->id, '"id":'.$assignee->id,
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $html, "'{$secret}' is staff data");
        }
    }

    public function test_no_team_or_internal_responsibility_appears_on_the_client_page(): void
    {
        [$ticket, , , $team] = $this->fullyLoaded();
        $html = $this->html(app(TicketShareService::class)->share($ticket, null, 'en'));

        foreach ([
            'Prohibited Team Rho', 'workflow_owner', 'team_id', 'needs_tech',
            TicketCategory::Configuration->label(), 'Internal task forbidden-2',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $html, "'{$secret}' is internal");
        }
    }

    public function test_no_attachment_or_unlisted_detail_appears_on_the_client_page(): void
    {
        [$ticket] = $this->fullyLoaded();
        $html = $this->html(app(TicketShareService::class)->share($ticket, null, 'en'));

        $this->assertStringNotContainsString('forbidden-3.pdf', $html);
        $this->assertStringNotContainsString('attachments', $html);
        $this->assertStringNotContainsString(route('tickets.attachments.store', $ticket), $html);
        $this->assertStringNotContainsString('download', strtolower($html), 'the page has no download control');

        $this->assertArrayNotHasKey('attachments', app(TicketShareService::class)->publicView($ticket->fresh()));
    }
}
