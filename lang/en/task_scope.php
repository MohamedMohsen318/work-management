<?php

declare(strict_types=1);

/** Team scope of tasks: who may create, move, plan and assign. */
return [
    'team_not_allowed' => 'You can only work on tasks of your own team.',
    'team_change_not_allowed' => 'Only admins and project managers can move a task to another team.',
    'sprint_for_managers_only' => 'Only admins and project managers can add tasks to a sprint. Create the task in the backlog instead.',
    'assignees_outside_team' => 'You can only assign people who belong to the task\'s team.',
];
