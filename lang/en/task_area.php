<?php

declare(strict_types=1);

/** Strings of the stalled-tasks screen (item 6). */
return [
    'nav' => [
        'stalled' => 'Stalled tasks',
    ],
    'stalled' => [
        'title' => 'Stalled tasks',
        'intro' => 'Blocked tasks that sit inside a sprint. Move each one to another sprint of the same team, or send it back to the backlog. The status stays "Blocked".',
        'task' => 'Task',
        'team' => 'Team',
        'sprint' => 'Sprint',
        'reason' => 'Blocked because',
        'stalled_for' => 'Stalled for',
        'assignees' => 'Assignees',
        'move_to' => 'Move to',
        'to_backlog' => 'Back to the backlog',
        'move' => 'Move',
        'read_only' => 'Only admins and project managers can move stalled tasks.',
    ],
    'flash' => [
        'moved_to_sprint' => 'Task :reference moved to :sprint.',
        'moved_to_backlog' => 'Task :reference is back in the backlog.',
    ],
    'request' => [
        'sprint_present' => 'Choose a destination: a sprint, or the backlog.',
        'sprint_invalid' => 'The selected sprint does not exist.',
    ],
    'exceptions' => [
        'not_stalled' => 'Task :reference is not stalled. Only a blocked task inside a sprint can be moved from this screen.',
    ],
];
