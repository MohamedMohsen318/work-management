<?php

declare(strict_types=1);

// Public demo switches. DEMO_ACCOUNTS shows the per-role logins. No password is written here and no administrator is
// ever published.
//
// The way into the demo is a published account: a visitor signs in with one of them, and the demo database is rebuilt
// nightly, so nothing a visitor changes survives the night. There is no separate read-only account.
return [
    // published accounts need both the flag and a password from the environment
    'enabled' => (bool) env('DEMO_ACCOUNTS', false) && filled(env('DEMO_ACCOUNTS_PASSWORD')),

    'password' => env('DEMO_ACCOUNTS_PASSWORD'),

    // private password of the seeded accounts that are not published (local work); empty = random
    'seed_password' => env('SEED_PASSWORD'),

    'accounts' => [
        ['role' => 'technical_team_manager', 'email' => 'pm@workmangment.test'],
        ['role' => 'operations_team_member', 'email' => 'maria@workmangment.test'],
    ],
];
