<?php

declare(strict_types=1);

/** Strings of the tickets insight widgets: open-tickets card, health card, workload table (item 3). */
return [
    'nav' => [
        'workload' => 'Ticket workload',
    ],
    'open_card' => [
        'title' => 'Open tickets',
        'hint' => ':drafts drafts (mine) · :critical critical · :unassigned unassigned · :overdue overdue',
    ],
    'health' => [
        'title' => 'Ticket health',
        'on_time' => 'On time',
        'soon' => 'Due soon',
        'soon_hint' => 'within :days days',
        'overdue' => 'Overdue',
        'no_deadline' => 'No deadline',
        'level' => [
            'healthy' => 'Healthy',
            'at_risk' => 'At risk',
        ],
        'rule' => 'At risk when :percent% or more of the tickets that have a deadline are overdue (now :now%). Drafts, resolved and archived tickets are not counted.',
        'stalled' => ':count ticket(s) have been waiting for :days days or more.',
    ],
    'workload' => [
        'title' => 'Ticket workload',
        'intro' => 'Open work per person: every ticket that is not resolved, archived or a draft.',
        'assignee' => 'Assignee',
        'open' => 'Open tickets',
        'in_progress' => 'In progress',
        'waiting' => 'Waiting',
        'soon' => 'Due soon',
        'overdue' => 'Overdue',
        'unassigned' => 'Unassigned',
        'legend' => 'Due soon: the deadline is today or within :days days. A deadline that is only a date lasts until the end of that day.',
    ],
];
