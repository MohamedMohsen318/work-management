<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Enums\NotificationType;
use App\Events\UserAssigned;
use App\Jobs\SendWelcomeEmail;
use App\Mail\WelcomeMail;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\WorkItemNotification;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * What reaches the queue inside and outside a database transaction. The "jobs" table is read directly, so a
 * row in it means "pushed". Queue config is switched to the real database driver inside each test; the rest of
 * the suite keeps the sync driver from phpunit.xml.
 */
class QueueAfterCommitTest extends TestCase
{
    use RefreshDatabase;

    private function useDatabaseQueue(bool $afterCommit): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => $afterCommit]);
    }

    private function pushed(): int
    {
        return DB::table('jobs')->count();
    }

    private function rollback(callable $inside): void
    {
        try {
            DB::transaction(function () use ($inside): void {
                $inside();

                throw new RuntimeException('forced rollback');
            });
        } catch (RuntimeException) {
            // expected
        }
    }

    private function notification(Ticket $ticket): WorkItemNotification
    {
        return new WorkItemNotification(
            type: NotificationType::Assigned,
            titleKey: 'notifications.assigned.title.ticket',
            bodyKey: 'notifications.assigned.body.ticket',
            bodyParams: ['actor' => 'Someone'],
            data: ['reference' => $ticket->reference, 'ref_title' => $ticket->title, 'url' => route('tickets.show', $ticket), 'subject_type' => 'ticket', 'subject_id' => $ticket->id],
        );
    }

    // ------------------------------------------------------------ configuration

    public function test_every_real_queue_connection_defaults_to_after_commit_and_sync_is_left_alone(): void
    {
        $source = (string) file_get_contents(config_path('queue.php'));

        $this->assertSame(4, substr_count($source, "'after_commit' => (bool) env('QUEUE_AFTER_COMMIT', true),"));
        $this->assertStringNotContainsString("'after_commit' => false", $source);

        foreach (['database', 'beanstalkd', 'sqs', 'redis'] as $connection) {
            $this->assertArrayHasKey('after_commit', config("queue.connections.$connection"));
        }

        $this->assertSame(['driver' => 'sync'], config('queue.connections.sync'));
    }

    public function test_the_application_default_is_the_database_queue(): void
    {
        $this->assertStringContainsString("env('QUEUE_CONNECTION', 'database')", (string) file_get_contents(config_path('queue.php')));
        $this->assertStringContainsString('QUEUE_CONNECTION=database', (string) file_get_contents(base_path('.env.example')));
    }

    // ------------------------------------------------------------ jobs

    public function test_a_job_is_pushed_only_after_its_transaction_commits(): void
    {
        $this->useDatabaseQueue(true);
        $user = User::factory()->create();

        DB::transaction(function () use ($user): void {
            SendWelcomeEmail::dispatch($user);

            $this->assertSame(0, $this->pushed());
        });

        $this->assertSame(1, $this->pushed());
    }

    public function test_a_job_of_a_rolled_back_transaction_is_never_pushed(): void
    {
        $this->useDatabaseQueue(true);
        $user = User::factory()->create();

        $this->rollback(fn () => SendWelcomeEmail::dispatch($user));

        $this->assertSame(0, $this->pushed());
    }

    public function test_a_job_outside_any_transaction_is_pushed_at_once(): void
    {
        $this->useDatabaseQueue(true);

        SendWelcomeEmail::dispatch(User::factory()->create());

        $this->assertSame(1, $this->pushed());
    }

    public function test_an_inner_commit_waits_for_the_outer_transaction(): void
    {
        $this->useDatabaseQueue(true);
        $user = User::factory()->create();

        DB::transaction(function () use ($user): void {
            DB::transaction(fn () => SendWelcomeEmail::dispatch($user));

            $this->assertSame(0, $this->pushed());
        });

        $this->assertSame(1, $this->pushed());
    }

    public function test_without_the_setting_the_push_happens_inside_the_transaction(): void
    {
        // documents what the setting changes: the old behaviour pushes before the commit
        $this->useDatabaseQueue(false);
        $user = User::factory()->create();

        DB::transaction(function () use ($user): void {
            SendWelcomeEmail::dispatch($user);

            $this->assertSame(1, $this->pushed());
        });
    }

    // ------------------------------------------------------------ mail

    public function test_a_queued_mail_is_pushed_only_after_the_commit(): void
    {
        $this->useDatabaseQueue(true);
        $user = User::factory()->create();

        DB::transaction(function () use ($user): void {
            Mail::to($user)->send(new WelcomeMail($user));

            $this->assertSame(0, $this->pushed());
        });

        $this->assertSame(1, $this->pushed());
    }

    public function test_a_queued_mail_of_a_rolled_back_transaction_is_never_pushed(): void
    {
        $this->useDatabaseQueue(true);
        $user = User::factory()->create();

        $this->rollback(fn () => Mail::to($user)->send(new WelcomeMail($user)));

        $this->assertSame(0, $this->pushed());
    }

    // ------------------------------------------------------------ notifications

    public function test_a_notification_mail_is_sent_directly_and_never_queued(): void
    {
        // Laravel sends the mailable returned by toMail() on the spot, so the queue setting cannot affect it:
        // what protects it is that every caller notifies outside a transaction (see the event tests below)
        $this->useDatabaseQueue(true);
        $user = User::factory()->create(['notify_by_email' => true]);

        app(NotificationService::class)->notify([$user], $this->notification(Ticket::factory()->create()));

        $this->assertSame(0, $this->pushed());
        $this->assertSame(1, UserNotification::query()->where('user_id', $user->id)->count());
    }

    public function test_the_in_app_row_of_a_rolled_back_notification_is_rolled_back_with_it(): void
    {
        $this->useDatabaseQueue(true);
        $user = User::factory()->create(['notify_by_email' => false]);
        $ticket = Ticket::factory()->create();

        $this->rollback(fn () => app(NotificationService::class)->notify([$user], $this->notification($ticket)));

        $this->assertSame(0, $this->pushed());
        $this->assertSame(0, UserNotification::query()->where('user_id', $user->id)->count());
    }

    // ------------------------------------------------------------ events and their queued listener

    public function test_the_notification_event_is_queued_only_after_the_commit_and_then_works(): void
    {
        $this->useDatabaseQueue(true);
        $ticket = Ticket::factory()->create();
        $assignee = User::factory()->create(['notify_by_email' => false]);
        $actor = User::factory()->create();

        DB::transaction(function () use ($ticket, $assignee, $actor): void {
            UserAssigned::dispatch($ticket, $assignee, $actor);

            $this->assertSame(0, $this->pushed());
        });

        $this->assertSame(1, $this->pushed());

        // worker memory guard defaults to 128 MB and measures this whole PHPUnit process.
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--tries' => 1, '--memory' => 512])->assertSuccessful();

        $this->assertSame(0, $this->pushed());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, UserNotification::query()->where('user_id', $assignee->id)->count());
    }

    public function test_the_notification_event_of_a_rolled_back_transaction_is_dropped(): void
    {
        $this->useDatabaseQueue(true);
        $ticket = Ticket::factory()->create();
        $assignee = User::factory()->create();
        $actor = User::factory()->create();

        $this->rollback(fn () => UserAssigned::dispatch($ticket, $assignee, $actor));

        $this->assertSame(0, $this->pushed());
    }

    public function test_the_event_behaves_the_same_with_the_setting_off(): void
    {
        // the events defer themselves (ShouldDispatchAfterCommit), so the setting never changes them
        $this->useDatabaseQueue(false);
        $ticket = Ticket::factory()->create();
        $assignee = User::factory()->create();
        $actor = User::factory()->create();

        DB::transaction(function () use ($ticket, $assignee, $actor): void {
            UserAssigned::dispatch($ticket, $assignee, $actor);

            $this->assertSame(0, $this->pushed());
        });

        $this->assertSame(1, $this->pushed());
    }
}
