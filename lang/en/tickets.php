<?php

return [
    'edit' => 'Edit ticket',
    'reason' => 'Reason',
    'moves' => ['start' => 'Start', 'close' => 'Close', 'resolve' => 'Resolve', 'return_to_open' => 'Return to open', 'reject' => 'Reject', 'reopen' => 'Reopen'],
    'list' => 'Tickets',
    'empty' => 'No tickets yet.',
    'previous' => 'Previous',
    'next' => 'Next',
    'create' => 'New ticket',
    'save' => 'Create ticket',
    'none' => 'None',
    'fields' => [
        'title' => 'Title',
        'description' => 'Description',
        'category' => 'Category',
        'priority' => 'Priority',
        'status' => 'Status',
        'assignee' => 'Assignee',
        'due_date' => 'Due date',
        'creator' => 'Created by',
    ],
    'errors' => [
        'stale' => 'The ticket changed. Refresh and try again.',
        'invalid_move' => 'This status change is not allowed.',
        'reason_required' => 'Enter a reason of at least 10 characters.',
        'number_unavailable' => 'Could not reserve a ticket number. Please try again.',
    ],
];
