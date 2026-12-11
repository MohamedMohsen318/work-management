<?php

declare(strict_types=1);

/** Strings of task planning: drafts, points, backlog card, health card, workload table (item 5). */
return [
    'nav' => [
        'workload' => 'Task workload',
    ],
    'draft' => [
        'label' => 'Save as a draft',
        'hint' => 'A draft is not planned work yet. It can only be published (To Do) or cancelled.',
    ],
    'points' => [
        'label' => 'Points',
        'hint' => 'Effort estimate, 1 by default.',
    ],
    'backlog_card' => [
        'title' => 'Backlog',
        'hint' => ':drafts drafts · :critical critical · :unassigned unassigned · :overdue overdue',
    ],
    'health' => [
        'title' => 'Task health',
        'on_time' => 'On time',
        'soon' => 'Due soon',
        'soon_hint' => 'within :days days',
        'overdue' => 'Overdue',
        'no_deadline' => 'No deadline',
        'level' => [
            'healthy' => 'Healthy',
            'at_risk' => 'At risk',
        ],
        'rule' => 'At risk when :percent% or more of the tasks that have a deadline are overdue (now :now%). Drafts are not counted.',
        'stalled' => ':count blocked task(s) have been stalled in a sprint for :days days or more.',
    ],
    'workload' => [
        'title' => 'Task workload',
        'intro' => 'Open work per person: every unfinished task that is not a draft.',
        'assignee' => 'Assignee',
        'open' => 'Open tasks',
        'in_progress' => 'In progress',
        'blocked' => 'Blocked',
        'overdue' => 'Overdue',
        'points' => 'Points',
        'status' => 'Load',
        'overloaded' => 'Overloaded',
        'balanced' => 'OK',
        'unassigned' => 'Unassigned',
        'legend' => 'Overloaded: more than :points open points, or more than :wip tasks in progress at the same time.',
    ],
    'exceptions' => [
        'invalid_transition' => 'A task cannot move from ":from" to ":to".',
    ],
];
