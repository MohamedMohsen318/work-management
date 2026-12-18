<?php

declare(strict_types=1);

namespace Tests\Feature\Phase4;

use App\Enums\SprintActivityAction;
use App\Enums\TaskActivityAction;
use App\Enums\TicketActivityAction;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/** The ticket recorder writes the row the paper describes: the payload in meta, the four facts in columns. */
class TicketActivityRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_writes_the_status_pair_the_owners_the_teams_and_the_payload(): void
    {
        $actor = User::factory()->create();
        $ticket = Ticket::factory()->create();
        $ticket->activities()->delete();
        $from = Team::factory()->create();
        $to = Team::factory()->create();

        app(ActivityRecorder::class)->record($ticket, TicketActivityAction::StatusChanged, $actor, [
            'from' => 'waiting_for_operations', 'to' => 'waiting_for_technical',
            'from_owner' => 'operations', 'to_owner' => 'tech',
            'from_team_id' => $from->id, 'to_team_id' => $to->id,
            'note' => 'handing over',
        ]);

        $row = TicketActivity::query()->where('ticket_id', $ticket->id)->where('action', 'status_changed')->sole();

        $this->assertSame(TicketActivityAction::StatusChanged, $row->action);
        $this->assertSame('waiting_for_operations', $row->from_status?->value);
        $this->assertSame('waiting_for_technical', $row->to_status?->value);
        $this->assertSame('operations', $row->from_workflow_owner?->value);
        $this->assertSame('tech', $row->to_workflow_owner?->value);
        $this->assertSame($from->id, $row->from_team_id);
        $this->assertSame($to->id, $row->to_team_id);
        $this->assertSame($actor->id, $row->actor_id);
        $this->assertSame('handing over', $row->meta['note']);
    }

    public function test_a_row_is_never_edited_so_it_has_no_updated_at(): void
    {
        $ticket = Ticket::factory()->create();
        app(ActivityRecorder::class)->record($ticket, TicketActivityAction::Created, null, []);

        $this->assertNull((new TicketActivity)->getUpdatedAtColumn());
    }

    public function test_it_refuses_an_action_its_table_does_not_have(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(ActivityRecorder::class)->record(Ticket::factory()->create(), SprintActivityAction::SprintActivated, null, []);
    }

    public function test_a_task_action_name_never_reaches_the_ticket_table(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(ActivityRecorder::class)->record(Ticket::factory()->create(), TaskActivityAction::ChecklistUpdated, null, []);
    }
}
