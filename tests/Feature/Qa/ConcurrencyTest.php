<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Enums\CompleteSprintMode;
use App\Enums\SprintStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Operations\Work\BacklogService;
use App\Services\Operations\Work\SprintService;
use App\Services\Operations\Work\TaskService;
use App\Services\Rules\ActiveSprintExistsException;
use App\Services\Rules\SprintStateException;
use App\Services\Tech\Tickets\TicketService;
use App\Services\Tech\Tickets\TicketShareService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Two people acting at the same moment, on real MySQL row locks (run with: --group concurrency).
 *
 * PHP is single-threaded, so the race is staged: connection "first" opens a transaction and holds the lock,
 * connection "second" tries the same thing and must WAIT (we shorten the wait to one second and expect the
 * lock-wait error 1205), then succeeds once "first" has committed. That proves the code takes the lock.
 *
 * These tests commit for real, so they cannot use RefreshDatabase (it wraps a test in a transaction the second
 * connection could not see). They empty every table before and after instead. On any other database
 * driver (SQLite has no row locks) they are skipped: run them by hand against mohsen_test.
 */
#[Group('concurrency')]
class ConcurrencyTest extends TestCase
{
    private const LOCK_WAIT_ERROR = 1205;

    private string $first = '';

    private string $second = 'qa_second';

    private bool $ready = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->first = (string) config('database.default');
        $driver = (string) config("database.connections.{$this->first}.driver");

        if ($driver !== 'mysql') {
            $this->markTestSkipped("Concurrency tests need MySQL row locks, the test database driver is [{$driver}]. Run them by hand against mohsen_test: php vendor\\bin\\phpunit --group concurrency");
        }

        config(['database.connections.'.$this->second => config('database.connections.'.$this->first)]);

        if (! Schema::hasTable('tickets')) {
            $this->artisan('migrate', ['--force' => true])->run();
        }

        $this->emptyEveryTable();
        $this->ready = true;
    }

    protected function tearDown(): void
    {
        if ($this->ready) {
            while (DB::connection($this->first)->transactionLevel() > 0) {
                DB::connection($this->first)->rollBack();
            }

            DB::purge($this->second);
            $this->emptyEveryTable();
        }

        parent::tearDown();
    }

    private function emptyEveryTable(): void
    {
        Schema::disableForeignKeyConstraints();

        foreach (Schema::getTables(DB::connection()->getDatabaseName()) as $table) {
            if ($table['name'] !== 'migrations') {
                DB::table($table['name'])->truncate();
            }
        }

        Schema::enableForeignKeyConstraints();
    }

    /** Runs the work as if it were a request handled on the other connection. */
    private function onSecondConnection(\Closure $work): mixed
    {
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection($this->second);

        try {
            return $work();
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    private function secondWaitsOneSecondAtMost(): void
    {
        DB::connection($this->second)->statement('SET SESSION innodb_lock_wait_timeout = 1');
    }

    private function expectLockWait(\Closure $work): void
    {
        try {
            $work();
        } catch (QueryException $e) {
            $this->assertSame(self::LOCK_WAIT_ERROR, $e->errorInfo[1] ?? null, 'Expected the lock-wait timeout, got: '.$e->getMessage());

            return;
        }

        $this->fail('The second request went straight through: it did not wait for the first one.');
    }

    // ---------------------------------------------------------------- the share link

    public function test_creating_a_share_link_waits_for_a_request_that_is_editing_the_ticket(): void
    {
        $ticket = Ticket::factory()->create();
        $this->secondWaitsOneSecondAtMost();

        DB::connection($this->first)->beginTransaction();
        DB::connection($this->first)->table('tickets')->where('id', $ticket->id)->lockForUpdate()->first();

        $this->expectLockWait(fn () => $this->onSecondConnection(fn () => app(TicketShareService::class)->share($ticket, null, 'en')));
        $this->assertNull(Ticket::query()->find($ticket->id)->share_token_hash, 'A request that gave up must not leave a link behind.');

        DB::connection($this->first)->commit();

        $this->onSecondConnection(fn () => app(TicketShareService::class)->share($ticket, null, 'en'));
        $this->assertNotNull(Ticket::query()->find($ticket->id)->share_token_hash);
    }

    public function test_two_requests_creating_a_link_leave_exactly_one_working_link(): void
    {
        $ticket = Ticket::factory()->create();
        $service = app(TicketShareService::class);

        $first = $service->share($ticket, null, 'en');
        $second = $this->onSecondConnection(fn () => app(TicketShareService::class)->share($ticket, null, 'en'));

        $this->assertNotSame($first->token, $second->token);
        $this->assertNull($service->findActive($first->token));
        $this->assertNotNull($service->findActive($second->token));
    }

    // ---------------------------------------------------------------- ticket status

    public function test_a_status_change_waits_for_a_request_that_is_editing_the_ticket(): void
    {
        // Intake belongs to operations: an operations team holds the ticket and its manager moves it.
        $team = Team::factory()->operations()->create();
        $actor = $this->makeUser('operationsManager', $team);
        // Open no longer jumps to In Progress; a hold is the operations manager's legal move that keeps
        // the ticket in the same team, and any legal target proves the same thing about the row lock.
        $ticket = Ticket::factory()->create(['status' => TicketStatus::Open, 'team_id' => $team->id]);
        $this->secondWaitsOneSecondAtMost();

        DB::connection($this->first)->beginTransaction();
        DB::connection($this->first)->table('tickets')->where('id', $ticket->id)->lockForUpdate()->first();

        $this->expectLockWait(fn () => $this->onSecondConnection(fn () => app(TicketService::class)->changeStatus($ticket, TicketStatus::OnHold, $actor)));
        $this->assertSame(TicketStatus::Open, Ticket::query()->find($ticket->id)->status);

        DB::connection($this->first)->commit();

        $this->onSecondConnection(fn () => app(TicketService::class)->changeStatus($ticket, TicketStatus::OnHold, $actor));
        $this->assertSame(TicketStatus::OnHold, Ticket::query()->find($ticket->id)->status);
    }

    public function test_a_double_click_on_a_status_changes_it_once_and_records_it_once(): void
    {
        $team = Team::factory()->operations()->create();
        $actor = $this->makeUser('operationsManager', $team);
        $ticket = Ticket::factory()->create(['status' => TicketStatus::Open, 'team_id' => $team->id]);
        $staleCopy = Ticket::query()->findOrFail($ticket->id); // what the second request loaded before the first finished
        $historyBefore = $ticket->activities()->whereNotNull('to_status')->count();

        app(TicketService::class)->changeStatus($ticket, TicketStatus::OnHold, $actor);
        $this->onSecondConnection(fn () => app(TicketService::class)->changeStatus($staleCopy, TicketStatus::OnHold, $actor));

        $this->assertSame(TicketStatus::OnHold, Ticket::query()->find($ticket->id)->status);
        $this->assertSame($historyBefore + 1, $ticket->activities()->whereNotNull('to_status')->count());
    }

    // ---------------------------------------------------------------- sprints

    public function test_the_database_refuses_a_second_active_sprint_even_when_both_requests_passed_the_check(): void
    {
        $team = Team::factory()->create();
        $sprintA = Sprint::factory()->create(['team_id' => $team->id, 'name' => 'Sprint A']);
        $sprintB = Sprint::factory()->create(['team_id' => $team->id, 'name' => 'Sprint B']);
        $activate = fn (int $id): array => ['status' => SprintStatus::Active->value, 'active_team_id' => $team->id];
        $this->secondWaitsOneSecondAtMost();

        // Request A has written "active" but not committed; request B passed its own check a moment ago.
        DB::connection($this->first)->beginTransaction();
        DB::connection($this->first)->table('sprints')->where('id', $sprintA->id)->update($activate($sprintA->id));

        $this->expectLockWait(fn () => DB::connection($this->second)->table('sprints')->where('id', $sprintB->id)->update($activate($sprintB->id)));

        DB::connection($this->first)->commit();

        try {
            DB::connection($this->second)->table('sprints')->where('id', $sprintB->id)->update($activate($sprintB->id));
            $this->fail('The unique index on active_team_id should have refused the second active sprint.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertStringContainsString('active_team_id', $e->getMessage());
        }

        $this->assertSame(1, Sprint::query()->where('team_id', $team->id)->where('status', SprintStatus::Active->value)->count());
    }

    public function test_the_service_refuses_the_second_activation_whichever_connection_it_arrives_on(): void
    {
        $manager = User::factory()->create(['role' => UserRole::TechnicalTeamManager]);
        $team = Team::factory()->create();
        $sprintA = Sprint::factory()->create(['team_id' => $team->id, 'name' => 'Sprint A']);
        $sprintB = Sprint::factory()->create(['team_id' => $team->id, 'name' => 'Sprint B']);

        app(SprintService::class)->activate($sprintA, $manager);

        $this->expectException(ActiveSprintExistsException::class);

        try {
            $this->onSecondConnection(fn () => app(SprintService::class)->activate($sprintB, $manager));
        } finally {
            $this->assertSame(1, Sprint::query()->where('team_id', $team->id)->where('status', SprintStatus::Active->value)->count());
        }
    }

    public function test_activating_the_same_sprint_twice_does_not_activate_it_twice(): void
    {
        $manager = User::factory()->create(['role' => UserRole::TechnicalTeamManager]);
        $sprint = Sprint::factory()->create();
        $staleCopy = Sprint::query()->findOrFail($sprint->id);

        app(SprintService::class)->activate($sprint, $manager);

        try {
            $this->onSecondConnection(fn () => app(SprintService::class)->activate($staleCopy, $manager));
            $this->fail('The second activation of an already active sprint must be refused.');
        } catch (SprintStateException) {
            $this->assertSame(SprintStatus::Active, Sprint::query()->find($sprint->id)->status);
        }
    }

    // ---------------------------------------------------------------- tasks entering a sprint that is closing

    /** Unfinished work (drafts excluded: they stay where they are) that sits inside a completed or cancelled sprint. */
    private function strandedInClosedSprints(): int
    {
        $closed = Sprint::query()->whereIn('status', [SprintStatus::Completed->value, SprintStatus::Cancelled->value])->select('id');

        return Task::query()->unfinished()->where('status', '!=', TaskStatus::Draft->value)->whereIn('sprint_id', $closed)->count();
    }

    public function test_a_backlog_move_waits_for_a_request_that_is_completing_the_sprint_and_is_then_refused(): void
    {
        $manager = User::factory()->create(['role' => UserRole::TechnicalTeamManager]);
        $team = Team::factory()->create();
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        Task::factory()->status(TaskStatus::InProgress)->create(['team_id' => $team->id, 'sprint_id' => $sprint->id]);
        $incoming = Task::factory()->create(['team_id' => $team->id]); // in the backlog
        $this->secondWaitsOneSecondAtMost();

        // Request A: complete() has done all its work but has not committed, so it still holds the sprint row.
        DB::connection($this->first)->beginTransaction();
        app(SprintService::class)->complete($sprint, CompleteSprintMode::Backlog, null, $manager);

        // Request B arrives at the same moment and has to wait for that row, not slip a task into the closing sprint.
        $this->expectLockWait(fn () => $this->onSecondConnection(fn () => app(BacklogService::class)->moveToSprint([$incoming->id], $sprint->id, $manager)));

        DB::connection($this->first)->commit();

        try {
            $this->onSecondConnection(fn () => app(BacklogService::class)->moveToSprint([$incoming->id], $sprint->id, $manager));
            $this->fail('Once the sprint is completed the move must be refused.');
        } catch (SprintStateException) {
            // expected
        }

        $this->assertSame(SprintStatus::Completed, Sprint::query()->find($sprint->id)->status);
        $this->assertNull(Task::query()->find($incoming->id)->sprint_id, 'The task stays in the backlog.');
        $this->assertSame(0, $this->strandedInClosedSprints());
    }

    public function test_completing_a_sprint_waits_for_a_request_that_is_moving_a_task_into_it_and_hands_that_task_on(): void
    {
        $manager = User::factory()->create(['role' => UserRole::TechnicalTeamManager]);
        $team = Team::factory()->create();
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $incoming = Task::factory()->create(['team_id' => $team->id]); // in the backlog
        $this->secondWaitsOneSecondAtMost();

        // Request A: the move is done but not committed, so it holds the sprint row (taken before the task row).
        DB::connection($this->first)->beginTransaction();
        app(BacklogService::class)->moveToSprint([$incoming->id], $sprint->id, $manager);

        // Request B: completing must wait, otherwise it would close the sprint without seeing the task A is adding.
        $this->expectLockWait(fn () => $this->onSecondConnection(fn () => app(SprintService::class)->complete($sprint, CompleteSprintMode::Backlog, null, $manager)));
        $this->assertSame(SprintStatus::Active, Sprint::query()->find($sprint->id)->status);

        DB::connection($this->first)->commit();

        $this->onSecondConnection(fn () => app(SprintService::class)->complete($sprint, CompleteSprintMode::Backlog, null, $manager));

        $this->assertSame(SprintStatus::Completed, Sprint::query()->find($sprint->id)->status);
        $this->assertNull(Task::query()->find($incoming->id)->sprint_id, 'The task that arrived first is handed back to the backlog by the completion.');
        $this->assertSame(0, $this->strandedInClosedSprints());
    }

    public function test_a_task_update_into_a_sprint_that_is_being_cancelled_waits_and_is_then_refused(): void
    {
        $manager = User::factory()->create(['role' => UserRole::TechnicalTeamManager]);
        $team = Team::factory()->create();
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $incoming = Task::factory()->create(['team_id' => $team->id]);
        $this->secondWaitsOneSecondAtMost();

        DB::connection($this->first)->beginTransaction();
        app(SprintService::class)->cancel($sprint, $manager);

        $this->expectLockWait(fn () => $this->onSecondConnection(fn () => app(TaskService::class)->update($incoming, ['sprint_id' => $sprint->id], $manager)));

        DB::connection($this->first)->commit();

        try {
            $this->onSecondConnection(fn () => app(TaskService::class)->update($incoming, ['sprint_id' => $sprint->id], $manager));
            $this->fail('Once the sprint is cancelled the update must be refused.');
        } catch (SprintStateException) {
            // expected
        }

        $this->assertSame(SprintStatus::Cancelled, Sprint::query()->find($sprint->id)->status);
        $this->assertNull(Task::query()->find($incoming->id)->sprint_id);
        $this->assertSame(0, $this->strandedInClosedSprints());
    }

    public function test_completing_into_a_next_sprint_locks_both_sprints_before_any_task_row(): void
    {
        $manager = User::factory()->create(['role' => UserRole::TechnicalTeamManager]);
        $team = Team::factory()->create();
        $current = Sprint::factory()->active()->create(['team_id' => $team->id]);
        $next = Sprint::factory()->create(['team_id' => $team->id]);
        $open = Task::factory()->status(TaskStatus::InProgress)->create(['team_id' => $team->id, 'sprint_id' => $current->id]);

        // A backlog move or a task update locks its sprint and then its task. complete() may only line up behind them
        // if it also reaches the destination sprint before it touches a task row, otherwise the two deadlock.
        $locks = [];
        DB::connection($this->second)->listen(function ($query) use (&$locks): void {
            if (str_contains($query->sql, ' for update')) {
                $locks[] = preg_match('/from `(sprints|tasks)`/', $query->sql, $m) === 1 ? $m[1] : 'other';
            }
        });

        $this->onSecondConnection(fn () => app(SprintService::class)->complete($current, CompleteSprintMode::NextSprint, $next->id, $manager));

        $this->assertSame(['sprints', 'sprints', 'tasks'], array_slice($locks, 0, 3), 'Expected: the closing sprint, the destination sprint, then the task rows.');
        $this->assertSame($next->id, Task::query()->find($open->id)->sprint_id);
        $this->assertSame(0, $this->strandedInClosedSprints());
    }
}
