<?php

// portfolio demo: one seeded account per role, shown on the login page only while DEMO_ACCOUNTS is true
return [
    'enabled' => (bool) env('DEMO_ACCOUNTS', false),

    'password' => 'password',

    'accounts' => [
        ['role' => 'admin', 'email' => 'admin@blend.test'],
        ['role' => 'project_manager', 'email' => 'pm@blend.test'],
        ['role' => 'team_member', 'email' => 'maria@blend.test'],
        ['role' => 'stakeholder', 'email' => 'lama@blend.test'],
    ],
];
