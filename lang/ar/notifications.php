<?php

declare(strict_types=1);

return [
    'assigned' => [
        'title' => ['ticket' => 'تم إسناد تذكرة إليك', 'task' => 'تم إسناد مهمة إليك'],
        'body' => ['ticket' => 'قام :actor بإسناد هذه التذكرة إليك.', 'task' => 'قام :actor بإسناد هذه المهمة إليك.'],
    ],
    'mentioned' => [
        'title' => ['ticket' => 'تمت الإشارة إليك في تذكرة', 'task' => 'تمت الإشارة إليك في مهمة'],
        'body' => 'أشار إليك :actor في تعليق.',
    ],
    'status_changed' => [
        'title' => ['ticket' => 'تغيّرت حالة التذكرة', 'task' => 'تغيّرت حالة المهمة'],
        'body' => 'غيّر :actor حالة :reference من :from إلى :to.',
    ],
    'priority_changed' => [
        'title' => ['ticket' => 'تغيّرت أولوية التذكرة', 'task' => 'تغيّرت أولوية المهمة'],
        'body' => 'غيّر :actor أولوية :reference من :from إلى :to.',
    ],
    'reminder_created' => ['title' => 'تم إنشاء تذكير', 'body' => 'أنشأ :actor تذكيرًا بخصوص :reference.'],
    'reminder_due' => ['title' => 'تذكير', 'body' => 'تابع :reference.', 'body_with_message' => ':reference — :message'],
    'sprint_completed' => ['title' => 'اكتمل السبرنت', 'body' => 'أنهى :actor السبرنت :sprint.'],
];
