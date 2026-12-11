<?php

declare(strict_types=1);

return [
    'active_sprint_exists' => 'Only one active Sprint is allowed per team. Complete the current sprint first.',
    'invalid_transition' => 'A ticket cannot move from ":from" to ":to".',
    'use_resolve' => 'Use the "Resolve" action: a result and a summary are required.',
    'already_resolved' => 'This ticket is already resolved.',
    'team_mismatch' => 'Task :reference belongs to a different team than the selected sprint.',
    'sprint_not_active' => 'Only an active sprint can be completed.',
    'sprint_closed' => 'This sprint is closed and no longer accepts changes or tasks.',
    'invalid_destination' => 'The selected destination is not valid (it must be an open sprint of the same team).',
    'destination_required' => 'Choose the sprint that will receive the unfinished tasks.',
    'file_storage' => 'The file ":name" could not be stored. Please try again.',
    'last_admin' => 'At least one active administrator must remain in the system.',
];
