<?php

declare(strict_types=1);

return [
    'level_1' => [
        'title' => 'Task overdue',
        'body' => ':reference is :days day(s) past its due date.',
    ],
    'level_2' => [
        'title' => 'Overdue task escalated',
        'body' => ':reference has been overdue for :days days. Its priority was raised to :priority.',
    ],
];
