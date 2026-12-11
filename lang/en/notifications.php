<?php

declare(strict_types=1);

return [
    'assigned' => [
        'title' => ['ticket' => 'You were assigned to a ticket', 'task' => 'You were assigned to a task'],
        'body' => ['ticket' => ':actor assigned you to this ticket.', 'task' => ':actor assigned you to this task.'],
    ],
    'mentioned' => [
        'title' => ['ticket' => 'You were mentioned in a ticket', 'task' => 'You were mentioned in a task'],
        'body' => ':actor mentioned you in a comment.',
    ],
    'status_changed' => [
        'title' => ['ticket' => 'Ticket status changed', 'task' => 'Task status changed'],
        'body' => ':reference changed from :from to :to by :actor.',
    ],
    'priority_changed' => [
        'title' => ['ticket' => 'Ticket priority changed', 'task' => 'Task priority changed'],
        'body' => ':reference priority changed from :from to :to by :actor.',
    ],
    'reminder_created' => ['title' => 'A reminder was created', 'body' => ':actor created a reminder for :reference.'],
    'reminder_due' => ['title' => 'Reminder', 'body' => 'Follow up on :reference.', 'body_with_message' => ':reference — :message'],
    'sprint_completed' => ['title' => 'Sprint completed', 'body' => ':actor completed :sprint.'],
];
