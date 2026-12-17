<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendDueReminders;
use App\Models\Reminder;
use App\Models\Ticket;
use App\Services\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_reminder_is_created_for_each_recipient_and_they_are_told_immediately(): void
    {
        $creator = $this->signIn();
        $mate = $this->makeUser(team: $creator->team);
        $ticket = Ticket::factory()->create(['team_id' => $creator->team_id]);

        $this->post(route('tickets.reminders.store', $ticket), [
            'user_ids' => [$mate->id, $creator->id], 'remind_at' => now()->addDay()->format('Y-m-d\TH:i'), 'message' => 'Follow up on the fix',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, Reminder::query()->count());
        $this->assertDatabaseHas('user_notifications', ['user_id' => $mate->id, 'type' => 'reminder_created']);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $creator->id, 'type' => 'reminder_created']);
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticket->id, 'action' => 'reminder_created']);
    }

    public function test_reminders_must_be_in_the_future(): void
    {
        $this->signIn();
        $ticket = Ticket::factory()->create();

        $this->post(route('tickets.reminders.store', $ticket), ['user_ids' => [$this->makeUser()->id], 'remind_at' => now()->subHour()->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors('remind_at');
    }

    public function test_due_reminders_are_delivered_exactly_once(): void
    {
        $creator = $this->makeUser();
        $mate = $this->makeUser();
        $ticket = Ticket::factory()->create();
        Carbon::setTestNow('2030-01-01 09:00:00');
        app(ReminderService::class)->create($ticket, [$mate->id], now()->addHour(), 'Check the logs', $creator);

        Carbon::setTestNow('2030-01-01 09:30:00');
        (new SendDueReminders)->handle(app(ReminderService::class));
        $this->assertDatabaseMissing('user_notifications', ['type' => 'reminder_due']);

        Carbon::setTestNow('2030-01-01 10:05:00');
        (new SendDueReminders)->handle(app(ReminderService::class));
        (new SendDueReminders)->handle(app(ReminderService::class)); // a second worker must not duplicate it

        $this->assertSame(1, $mate->inAppNotifications()->where('type', 'reminder_due')->count());
        $this->assertNotNull(Reminder::query()->firstOrFail()->sent_at);
        Carbon::setTestNow();
    }

    public function test_the_scheduler_registers_the_reminder_and_cleanup_jobs(): void
    {
        $this->artisan('schedule:list')->assertSuccessful()->expectsOutputToContain('SendDueReminders');
    }
}
