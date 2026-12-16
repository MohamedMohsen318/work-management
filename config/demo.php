<?php

declare(strict_types=1);

// Public demo switches. The two flags are independent: DEMO_GUEST_ENABLED shows the read-only visitor card,
// DEMO_ACCOUNTS shows the per-role logins. No password is written here and no administrator is ever published.
return [
    // published accounts need both the flag and a password from the environment
    'enabled' => (bool) env('DEMO_ACCOUNTS', false) && filled(env('DEMO_ACCOUNTS_PASSWORD')),

    'guest_enabled' => (bool) env('DEMO_GUEST_ENABLED', false),

    'password' => env('DEMO_ACCOUNTS_PASSWORD'),

    // private password of the seeded accounts that are not published (local work); empty = random
    'seed_password' => env('SEED_PASSWORD'),

    'accounts' => [
        ['role' => 'project_manager', 'email' => 'pm@workmangment.test'],
        ['role' => 'team_member', 'email' => 'maria@workmangment.test'],
        ['role' => 'stakeholder', 'email' => 'lama@workmangment.test'],
    ],
];
