<?php

declare(strict_types=1);

return [

    'enabled' => (bool) env('DEMO_ACCOUNTS', false) && filled(env('DEMO_ACCOUNTS_PASSWORD')),

    'password' => env('DEMO_ACCOUNTS_PASSWORD'),

    'seed_password' => env('SEED_PASSWORD'),

    'accounts' => [
        ['role' => 'technical_team_manager', 'email' => 'pm@workmangment.test'],
        ['role' => 'operations_team_member', 'email' => 'maria@workmangment.test'],
    ],
];
