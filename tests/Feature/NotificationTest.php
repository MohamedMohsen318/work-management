<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\NotificationType;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private function notificationFor(User $user, array $attributes = []): UserNotification
    {
        return UserNotification::query()->create($attributes + [
            'user_id' => $user->id, 'type' => NotificationType::Assigned, 'title' => 'You were assigned', 'body' => 'Alex assigned you.',
            'data' => ['reference' => 'TKT-1', 'ref_title' => 'Something', 'url' => '/tickets/TKT-1', 'subject_type' => 'ticket', 'subject_id' => 0],
        ]);
    }

    public function test_the_list_shows_only_my_notifications_and_filters_by_read_state(): void
    {
        $me = $this->signIn();
        $this->notificationFor($me, ['title' => 'Mine unread']);
        $this->notificationFor($me, ['title' => 'Mine read', 'read_at' => now()]);
        $this->notificationFor($this->makeUser(), ['title' => 'Someone elses']);

        $titles = fn ($response) => $response->viewData('notifications')->pluck('title')->sort()->values()->all();

        $this->assertSame(['Mine read', 'Mine unread'], $titles($this->get(route('notifications.index'))->assertOk()));
        $this->assertSame(['Mine unread'], $titles($this->get(route('notifications.index', ['read' => 'unread']))));
        $this->assertSame(['Mine read'], $titles($this->get(route('notifications.index', ['read' => 'read']))));
    }

    public function test_opening_a_notification_marks_it_as_read_and_shows_the_related_ticket(): void
    {
        $me = $this->signIn();
        $ticket = Ticket::factory()->create(['title' => 'Payment gateway error', 'team_id' => $me->team_id]);
        $notification = $this->notificationFor($me, ['data' => ['reference' => $ticket->reference, 'ref_title' => $ticket->title, 'url' => route('tickets.show', $ticket), 'subject_type' => 'ticket', 'subject_id' => $ticket->id]]);

        $this->get(route('notifications.show', $notification))->assertOk()->assertSeeText('Payment gateway error')->assertSeeText($ticket->reference);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_nobody_can_read_someone_elses_notification_not_even_an_admin(): void
    {
        $other = $this->makeUser();
        $notification = $this->notificationFor($other);

        $this->actingAs($this->makeUser('admin'))->get(route('notifications.show', $notification))->assertForbidden();
        $this->actingAs($this->makeUser())->post(route('notifications.read', $notification))->assertForbidden();
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_mark_all_as_read_only_touches_my_notifications(): void
    {
        $me = $this->signIn();
        $other = $this->makeUser();
        $this->notificationFor($me);
        $this->notificationFor($me);
        $theirs = $this->notificationFor($other);

        $this->post(route('notifications.read-all'))->assertSessionHas('success');

        $this->assertSame(0, $me->inAppNotifications()->unread()->count());
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_the_bell_shows_the_unread_count(): void
    {
        $me = $this->signIn();
        $this->notificationFor($me);
        $this->notificationFor($me);

        $this->get(route('overview'))->assertOk()->assertSeeInOrder(['Notifications', '2']);
    }

    public function test_notifications_are_written_in_the_recipients_own_language(): void
    {
        $author = $this->signIn('projectManager');
        $arabic = $this->makeUser(attributes: ['locale' => 'ar']);
        $ticket = Ticket::factory()->create();

        \App\Models\User::query()->update(['team_id' => $ticket->team_id]); $this->put(route('tickets.update', $ticket), ['assignee_ids' => [$arabic->id]]);

        $this->assertDatabaseHas('user_notifications', ['user_id' => $arabic->id, 'title' => 'تم إسناد تذكرة إليك']);
        $this->assertStringContainsString($author->name, $arabic->inAppNotifications()->first()->body);
    }

    public function test_each_event_produces_exactly_one_notification_per_recipient(): void
    {
        $this->signIn('projectManager');
        $assignee = $this->makeUser();
        $ticket = Ticket::factory()->create();

        \App\Models\User::query()->update(['team_id' => $ticket->team_id]); $this->put(route('tickets.update', $ticket), ['assignee_ids' => [$assignee->id]]);

        $this->assertSame(1, $assignee->inAppNotifications()->count(), 'listeners must not be registered twice');
        $this->assertCount(1, app('mail.manager')->mailer()->getSymfonyTransport()->messages());
    }

    public function test_users_who_disabled_email_still_get_in_app_notifications_but_no_mail(): void
    {
        $this->signIn('projectManager');
        $quiet = $this->makeUser(attributes: ['notify_by_email' => false]);
        $loud = $this->makeUser();
        $ticket = Ticket::factory()->create();

        \App\Models\User::query()->update(['team_id' => $ticket->team_id]); $this->put(route('tickets.update', $ticket), ['assignee_ids' => [$quiet->id, $loud->id]]);

        $this->assertDatabaseHas('user_notifications', ['user_id' => $quiet->id]);
        // Notifications use the real (array) mailer: inspect what it actually delivered.
        $recipients = collect(app('mail.manager')->mailer()->getSymfonyTransport()->messages())
            ->map(fn ($m) => $m->getOriginalMessage()->getTo()[0]->getAddress())->all();

        $this->assertSame([$loud->email], $recipients);
    }
}
