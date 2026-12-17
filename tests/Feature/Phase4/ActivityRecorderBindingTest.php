<?php

declare(strict_types=1);

namespace Tests\Feature\Phase4;

use App\Contracts\ActivityRecorder;
use App\Enums\SprintActivityAction;
use App\Enums\TaskActivityAction;
use App\Enums\TicketActivityAction;
use App\Enums\UserEventAction;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Activity\ActivityRecorderResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One interface, four recorders, one row in the right table per subject type (paper 5.4). */
class ActivityRecorderBindingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_container_binds_the_resolver_and_nothing_else(): void
    {
        $this->assertInstanceOf(ActivityRecorderResolver::class, app(ActivityRecorder::class));
    }

    public function test_each_subject_type_lands_in_its_own_table(): void
    {
        $recorder = app(ActivityRecorder::class);
        $ticket = Ticket::factory()->create();
        $task = Task::factory()->create();
        $sprint = Sprint::factory()->create();
        $user = User::factory()->create();

        $recorder->record($ticket, TicketActivityAction::Created, null, []);
        $recorder->record($task, TaskActivityAction::Created, null, []);
        $recorder->record($sprint, SprintActivityAction::SprintActivated, null, []);
        $recorder->record($user, UserEventAction::RoleChanged, null, ['from' => 'a', 'to' => 'b']);

        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'action' => 'created']);
        $this->assertDatabaseHas('task_activities', ['task_id' => $task->id, 'action' => 'created']);
        $this->assertDatabaseHas('sprint_activities', ['sprint_id' => $sprint->id, 'action' => 'sprint_activated']);
        $this->assertDatabaseHas('user_events', ['user_id' => $user->id, 'action' => 'role_changed']);
    }

    public function test_no_service_asks_the_container_for_a_recorder_inside_a_method(): void
    {
        // The four recorders are constructor dependencies; this is the phase 4 twin of NoContainerCallsInServicesTest.
        foreach (glob(app_path('Services/Activity').'/*.php') as $file) {
            $source = (string) file_get_contents($file);

            $this->assertStringNotContainsString('app(ActivityRecorder::class)', $source, basename($file));
        }
    }
}
