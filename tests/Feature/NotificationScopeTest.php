<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\NotificationType;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * QA-01: a notification belongs to its recipient, but the item it points at is not automatically theirs.
 * A reminder or a mention can name anyone, so both the details page and the list must show nothing about
 * an item the viewer cannot see, and neither a reminder nor a mention may deliver one to such a person.
 */
class NotificationScopeTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private Team $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->other = Team::factory()->create();
    }

    /** @param  array<string, mixed>  $attributes */
    private function notificationFor(User $user, Ticket|Task $subject, array $attributes = []): UserNotification
    {
        return UserNotification::query()->create($attributes + [
            'user_id' => $user->id,
            'type' => NotificationType::Assigned,
            'title' => 'You were assigned',
            'body' => 'Alex assigned you.',
            'data' => [
                'reference' => $subject->reference,
                'ref_title' => $subject->title,
                'url' => $subject instanceof Ticket ? route('tickets.show', $subject) : route('tasks.show', $subject),
                'subject_type' => $subject instanceof Ticket ? 'ticket' : 'task',
                'subject_id' => $subject->getKey(),
            ],
        ]);
    }

    public function test_the_details_page_shows_nothing_of_an_item_outside_the_recipients_scope(): void
    {
        $outsider = $this->makeUser(team: $this->other);
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'title' => 'Confidential billing issue']);
        $notification = $this->notificationFor($outsider, $ticket);

        $this->actingAs($outsider)->get(route('notifications.show', $notification))
            ->assertOk()
            ->assertDontSee('Confidential billing issue')
            ->assertDontSee($ticket->reference)
            ->assertSee(__('ui.notifications.item_gone'));
    }

    public function test_the_details_page_still_shows_the_item_to_a_recipient_inside_the_scope(): void
    {
        $mate = $this->makeUser(team: $this->team);
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'title' => 'Visible billing issue']);
        $notification = $this->notificationFor($mate, $ticket);

        $this->actingAs($mate)->get(route('notifications.show', $notification))
            ->assertOk()
            ->assertSee('Visible billing issue')
            ->assertSee($ticket->reference);
    }

    public function test_a_task_notification_outside_the_scope_is_hidden_the_same_way(): void
    {
        $outsider = $this->makeUser(team: $this->other);
        $task = Task::factory()->create(['team_id' => $this->team->id, 'title' => 'Confidential task title']);
        $notification = $this->notificationFor($outsider, $task);

        $this->actingAs($outsider)->get(route('notifications.show', $notification))
            ->assertOk()
            ->assertDontSee('Confidential task title');
    }

    public function test_the_list_hides_the_title_and_reference_of_an_item_outside_the_scope(): void
    {
        $outsider = $this->makeUser(team: $this->other);
        $hidden = Ticket::factory()->create(['team_id' => $this->team->id, 'title' => 'Hidden item title']);
        $theirs = Ticket::factory()->create(['team_id' => $this->other->id, 'title' => 'Their own item title']);

        $this->notificationFor($outsider, $hidden);
        $this->notificationFor($outsider, $theirs);

        $this->actingAs($outsider)->get(route('notifications.index'))
            ->assertOk()
            ->assertDontSee('Hidden item title')
            ->assertDontSee($hidden->reference)
            ->assertSee('Their own item title');
    }

    public function test_the_list_and_the_details_page_agree_for_the_same_notification(): void
    {
        $outsider = $this->makeUser(team: $this->other);
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'title' => 'Agreement check title']);
        $notification = $this->notificationFor($outsider, $ticket);

        $this->actingAs($outsider)->get(route('notifications.index'))->assertOk()->assertDontSee('Agreement check title');
        $this->actingAs($outsider)->get(route('notifications.show', $notification))->assertOk()->assertDontSee('Agreement check title');
    }

    public function test_an_old_notification_turns_neutral_after_the_recipient_loses_access(): void
    {
        $mate = $this->makeUser(team: $this->team);
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id, 'title' => 'Was visible once']);
        $notification = $this->notificationFor($mate, $ticket);

        $this->actingAs($mate)->get(route('notifications.show', $notification))->assertOk()->assertSee('Was visible once');

        $mate->update(['team_id' => $this->other->id]);

        $this->actingAs($mate->fresh())->get(route('notifications.show', $notification))
            ->assertOk()
            ->assertDontSee('Was visible once');
    }

    public function test_a_reminder_cannot_be_sent_to_someone_who_cannot_see_the_item(): void
    {
        $author = $this->makeUser(team: $this->team);
        $outsider = $this->makeUser(team: $this->other);
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);

        $this->actingAs($author)->post(route('tickets.reminders.store', $ticket), [
            'user_ids' => [$outsider->id],
            'remind_at' => now()->addHour()->toDateTimeString(),
        ])->assertSessionHasErrors('user_ids.0');

        $this->assertSame(0, $outsider->inAppNotifications()->count());
    }

    public function test_a_reminder_still_reaches_someone_inside_the_scope(): void
    {
        $author = $this->makeUser(team: $this->team);
        $mate = $this->makeUser(team: $this->team);
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);

        $this->actingAs($author)->post(route('tickets.reminders.store', $ticket), [
            'user_ids' => [$mate->id],
            'remind_at' => now()->addHour()->toDateTimeString(),
        ])->assertSessionHasNoErrors();
    }

    public function test_a_mention_outside_the_scope_sends_no_notification_and_inside_does(): void
    {
        $author = $this->makeUser(team: $this->team);
        $mate = $this->makeUser(team: $this->team);
        $mate->update(['username' => 'mate.inside']);
        $outsider = $this->makeUser(team: $this->other);
        $outsider->update(['username' => 'outsider.outside']);
        $ticket = Ticket::factory()->create(['team_id' => $this->team->id]);

        $this->actingAs($author)->post(route('tickets.comments.store', $ticket), [
            'body' => 'ping @outsider.outside and @mate.inside',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $outsider->inAppNotifications()->count());
        $this->assertSame(1, $mate->inAppNotifications()->count());
    }
}
