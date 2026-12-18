<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\NotificationType;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Seeder;

/** Gives every demo user a populated bell / notifications page. */
class NotificationSeeder extends Seeder
{
    public function run(): void
    {
        // The bell is seeded once: a second run writes nothing.
        if (UserNotification::query()->exists()) {
            $this->command?->info('NotificationSeeder: the demo notifications are already there; nothing was written.');

            return;
        }

        $tickets = Ticket::query()->orderBy('id')->limit(6)->get();
        $tasks = Task::query()->orderBy('id')->limit(4)->get();

        $admin = User::query()->where('email', 'admin@workmangment.test')->firstOrFail();

        $items = [
            [NotificationType::Assigned, 'You were assigned to a ticket', 'Alex Carter assigned you to this ticket.', $tickets[0], 15, false],
            [NotificationType::Mentioned, 'You were mentioned in a task', 'Priya Singh mentioned you in a comment.', $tasks[0], 40, false],
            [NotificationType::StatusChanged, 'Ticket status changed', "{$tickets[1]->reference} changed from In Progress to Resolved by Mark Evans.", $tickets[1], 95, false],
            [NotificationType::PriorityChanged, 'Task priority changed', "{$tasks[1]->reference} priority changed from Medium to High by Emily Zhang.", $tasks[1], 120, true],
            [NotificationType::ReminderCreated, 'A reminder was created', "Emily Zhang created a reminder for {$tasks[2]->reference}.", $tasks[2], 160, true],
            [NotificationType::Assigned, 'You were assigned to a task', 'Mark Evans assigned you to this task.', $tasks[3], 60 * 20, true],
            [NotificationType::Mentioned, 'You were mentioned in a ticket', 'Alex Carter mentioned you in a comment.', $tickets[2], 60 * 24, true],
            [NotificationType::StatusChanged, 'Ticket status changed', "{$tickets[3]->reference} changed from Open to In Progress by Priya Singh.", $tickets[3], 60 * 28, true],
            [NotificationType::PriorityChanged, 'Ticket priority changed', "{$tickets[4]->reference} priority changed from Low to Medium by Alex Carter.", $tickets[4], 60 * 50, true],
            [NotificationType::ReminderCreated, 'A reminder was created', "Priya Singh created a reminder for {$tickets[5]->reference}.", $tickets[5], 60 * 52, true],
        ];

        foreach ($items as [$type, $title, $body, $subject, $minutesAgo, $read]) {
            $isTicket = $subject instanceof Ticket;

            UserNotification::query()->create([
                'user_id' => $admin->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => [
                    'reference' => $subject->reference,
                    'ref_title' => $subject->title,
                    'url' => $isTicket ? route('tickets.show', $subject) : route('tasks.show', $subject),
                    'subject_type' => $isTicket ? 'ticket' : 'task',
                    'subject_id' => $subject->id,
                ],
                'read_at' => $read ? now()->subMinutes($minutesAgo - 5) : null,
                'created_at' => now()->subMinutes($minutesAgo),
                'updated_at' => now()->subMinutes($minutesAgo),
            ]);
        }
    }
}
