<?php

declare(strict_types=1);

// Phase 2 workflow messages: the transition refusals, the handoff rules and the two team rules (paper 4.3 to 4.7).
return [
    'transition_illegal' => 'A ticket cannot move from ":from" to ":to".',
    'transition_forbidden_for_role' => 'Your role cannot move a ticket from ":from" to ":to".',
    'team_kind_required' => 'Choose the team that receives the ticket: this status is held by a :kind team.',
    'team_kind_wrong' => ':team cannot hold a ticket in this status: it must be a :kind team.',
    'note_required' => [
        'handoff' => 'Write the handoff comment: the technical team needs to know what to do.',
        'return' => 'Write the reason: operations needs to know why the ticket is coming back.',
    ],
    'resolve_needs_the_action' => 'Resolve the ticket with its result and a summary: a status change does not close a ticket.',
    'assignee_team_mismatch' => ':name does not belong to the team that holds this ticket (:team).',
    'task_team_mismatch' => 'A task belongs to the team that holds the ticket at creation: the ticket is held by :ticket_team, the task is for :task_team.',
    'handoff_with_open_tasks' => 'Finish these tasks before handing the ticket over: :tasks.',
    'return_with_active_tasks' => 'These tasks are still running: finish them, or put the ticket on hold instead. :tasks',
    'stranded_tasks' => 'Tasks the previous team is still working on',
    'picked_up_by' => 'Picked up by',
    'primary_assignee' => 'Primary assignee',
    'receiving_team' => 'receiving team (only when the status is held by another team)',
    'note' => 'note: the handoff comment or the reason',
    'close_with_open_tasks' => 'This ticket still has :count open task(s): :tasks. Finish or cancel them first. Only the owner may close it with open tasks, and only with a written reason.',
    'closure_reason_missing' => 'Write the reason for closing a ticket that still has open tasks (at least :min characters).',
    'closure_reason_too_short' => 'The reason is too short: write at least :min characters.',
    'closure_reason' => 'Closure reason',
    'closed_with_open_tasks' => 'Closed with open tasks: :tasks',
    'open_tasks' => 'Open tasks on this ticket',
    'status_changed' => 'Moved from :from to :to',
    'team_changed' => 'Moved from :from to :to',
];
