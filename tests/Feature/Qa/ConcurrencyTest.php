<?php

declare(strict_types=1);

namespace Tests\Feature\Qa;

use App\Enums\SprintStatus;
use App\Enums\TicketStatus;
use App\Exceptions\ActiveSprintExistsException;
use App\Models\Sprint;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\SprintService;
use App\Services\TicketService;
use App\Services\TicketShareService;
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
        $this->assertNull(Ticket::query()->find($ticket->id)->share_token, 'A request that gave up must not leave a link behind.');

        DB::connection($this->first)->commit();

        $this->onSecondConnection(fn () => app(TicketShareService::class)->share($ticket, null, 'en'));
        $this->assertNotNull(Ticket::query()->find($ticket->id)->share_token);
    }

    public function test_two_requests_creating_a_link_leave_exactly_one_working_link(): void
    {
        $ticket = Ticket::factory()->create();
        $service = app(TicketShareService::class);

        $firstToken = $service->share($ticket, null, 'en')->share_token;
        $secondToken = $this->onSecondConnection(fn () => app(TicketShareService::class)->share($ticket, null, 'en'))->share_token;

        $this->assertNotSame($firstToken, $secondToken);
        $this->assertNull($service->findActive($firstToken));
        $this->assertNotNull($service->findActive($secondToken));
    }

    // ---------------------------------------------------------------- ticket status

    public function test_a_status_change_waits_for_a_request_that_is_editing_the_ticket(): void
    {
        $actor = User::factory()->create();
        $ticket = Ticket::factory()->create(['status' => TicketStatus::Open]);
        $this->secondWaitsOneSecondAtMost();

        DB::connection($this->first)->beginTransaction();
        DB::connection($this->first)->table('tickets')->where('id', $ticket->id)->lockForUpdate()->first();

        $this->expectLockWait(fn () => $this->onSecondConnection(fn () => app(TicketService::class)->changeStatus($ticket, TicketStatus::InProgress, $actor)));
        $this->assertSame(TicketStatus::Open, Ticket::query()->find($ticket->id)->status);

        DB::connection($this->first)->commit();

        $this->onSecondConnection(fn () => app(TicketService::class)->changeStatus($ticket, TicketStatus::InProgress, $actor));
        $this->assertSame(TicketStatus::InProgress, Ticket::query()->find($ticket->id)->status);
    }

    public function test_a_double_click_on_a_status_changes_it_once_and_records_it_once(): void
    {
        $actor = User::factory()->create();
        $ticket = Ticket::factory()->create(['status' => TicketStatus::Open]);
        $staleCopy = Ticket::query()->findOrFail($ticket->id); // what the second request loaded before the first finished
        $historyBefore = $ticket->statusHistories()->count();

        app(TicketService::class)->changeStatus($ticket, TicketStatus::InProgress, $actor);
        $this->onSecondConnection(fn () => app(TicketService::class)->changeStatus($staleCopy, TicketStatus::InProgress, $actor));

        $this->assertSame(TicketStatus::InProgress, Ticket::query()->find($ticket->id)->status);
        $this->assertSame($historyBefore + 1, $ticket->statusHistories()->count());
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
        $manager = User::factory()->projectManager()->create();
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
        $manager = User::factory()->projectManager()->create();
        $sprint = Sprint::factory()->create();
        $staleCopy = Sprint::query()->findOrFail($sprint->id);

        app(SprintService::class)->activate($sprint, $manager);

        try {
            $this->onSecondConnection(fn () => app(SprintService::class)->activate($staleCopy, $manager));
            $this->fail('The second activation of an already active sprint must be refused.');
        } catch (\App\Exceptions\SprintStateException) {
            $this->assertSame(SprintStatus::Active, Sprint::query()->find($sprint->id)->status);
        }
    }
}
