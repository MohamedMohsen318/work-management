<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\NotificationType;
use App\Enums\Priority;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\ReminderCreated;
use App\Events\SprintCompleted;
use App\Events\UserAssigned;
use App\Events\UserMentioned;
use App\Events\WorkItemPriorityChanged;
use App\Events\WorkItemStatusChanged;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\WorkItemNotification;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Collection;

/**
 * Turns domain events into notifications. Runs on the queue so that the HTTP request stays fast and mail
 * delivery failures never break a business operation.
 */
class SendWorkItemNotifications implements ShouldQueue
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function handleUserAssigned(UserAssigned $event): void
    {
        if ($event->assignee->is($event->actor)) {
            return;
        }

        $kind = $this->kind($event->subject);

        $this->notifications->notify([$event->assignee], new WorkItemNotification(
            type: NotificationType::Assigned,
            titleKey: "notifications.assigned.title.$kind",
            bodyKey: "notifications.assigned.body.$kind",
            bodyParams: ['actor' => $event->actor->name],
            data: $this->data($event->subject),
        ));
    }

    public function handleUserMentioned(UserMentioned $event): void
    {
        $subject = $event->comment->commentable;

        if (! $subject instanceof Ticket && ! $subject instanceof Task) {
            return;
        }

        $kind = $this->kind($subject);

        $this->notifications->notify([$event->mentioned], new WorkItemNotification(
            type: NotificationType::Mentioned,
            titleKey: "notifications.mentioned.title.$kind",
            bodyKey: 'notifications.mentioned.body',
            bodyParams: ['actor' => $event->comment->author->name],
            data: $this->data($subject),
        ));
    }

    public function handleStatusChanged(WorkItemStatusChanged $event): void
    {
        $kind = $this->kind($event->subject);
        $enum = $event->subject instanceof Ticket ? TicketStatus::class : TaskStatus::class;

        $this->notifications->notify($this->audience($event->subject, $event->actor), new WorkItemNotification(
            type: NotificationType::StatusChanged,
            titleKey: "notifications.status_changed.title.$kind",
            bodyKey: 'notifications.status_changed.body',
            bodyParams: [
                'reference' => $event->subject->reference,
                'from' => $enum::from($event->from),
                'to' => $enum::from($event->to),
                'actor' => $event->actor->name,
            ],
            data: $this->data($event->subject),
        ));
    }

    public function handlePriorityChanged(WorkItemPriorityChanged $event): void
    {
        $kind = $this->kind($event->subject);

        $this->notifications->notify($this->audience($event->subject, $event->actor), new WorkItemNotification(
            type: NotificationType::PriorityChanged,
            titleKey: "notifications.priority_changed.title.$kind",
            bodyKey: 'notifications.priority_changed.body',
            bodyParams: [
                'reference' => $event->subject->reference,
                'from' => Priority::from($event->from),
                'to' => Priority::from($event->to),
                'actor' => $event->actor->name,
            ],
            data: $this->data($event->subject),
        ));
    }

    public function handleReminderCreated(ReminderCreated $event): void
    {
        $reminder = $event->reminder;
        $subject = $reminder->remindable;

        if ($reminder->recipient === null || ! ($subject instanceof Ticket || $subject instanceof Task) || $reminder->user_id === $reminder->created_by) {
            return;
        }

        $this->notifications->notify([$reminder->recipient], new WorkItemNotification(
            type: NotificationType::ReminderCreated,
            titleKey: 'notifications.reminder_created.title',
            bodyKey: 'notifications.reminder_created.body',
            bodyParams: ['actor' => $reminder->creator->name, 'reference' => $subject->reference],
            data: $this->data($subject),
        ));
    }

    public function handleSprintCompleted(SprintCompleted $event): void
    {
        $recipients = User::query()->active()
            ->where(fn ($q) => $q->where('team_id', $event->sprint->team_id)->orWhere('role', UserRole::Admin->value))
            ->whereKeyNot($event->actor->getKey())
            ->get();

        $this->notifications->notify($recipients, new WorkItemNotification(
            type: NotificationType::SprintCompleted,
            titleKey: 'notifications.sprint_completed.title',
            bodyKey: 'notifications.sprint_completed.body',
            bodyParams: ['actor' => $event->actor->name, 'sprint' => $event->sprint->name],
            data: ['reference' => $event->sprint->name, 'ref_title' => $event->sprint->goal, 'url' => route('sprints.show', $event->sprint)],
        ));
    }

    private function kind(Ticket|Task $subject): string
    {
        return $subject instanceof Ticket ? 'ticket' : 'task';
    }

    /** @return array<string, mixed> */
    private function data(Ticket|Task $subject): array
    {
        return [
            'reference' => $subject->reference,
            'ref_title' => $subject->title,
            'url' => $subject instanceof Ticket ? route('tickets.show', $subject) : route('tasks.show', $subject),
            'subject_type' => $this->kind($subject),
            'subject_id' => $subject->getKey(),
        ];
    }

    /**
     * Assignees (+ followers for tickets), minus the person who made the change.
     *
     * @return Collection<int, User>
     */
    private function audience(Ticket|Task $subject, User $actor): Collection
    {
        $users = $subject->assignees()->get();

        if ($subject instanceof Ticket) {
            $users = $users->merge($subject->followers()->get());
        }

        return $users->reject(fn (User $u): bool => $u->is($actor))->unique('id')->values();
    }
}
