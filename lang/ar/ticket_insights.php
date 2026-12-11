<?php

declare(strict_types=1);

/** Strings of the tickets insight widgets: open-tickets card, health card, workload table (item 3). */
return [
    'nav' => [
        'workload' => 'توزيع التذاكر',
    ],
    'open_card' => [
        'title' => 'التذاكر المفتوحة',
        'hint' => ':drafts مسودة (خاصة بي) · :critical حرجة · :unassigned بلا مسؤول · :overdue متأخرة',
    ],
    'health' => [
        'title' => 'صحة التذاكر',
        'on_time' => 'في الموعد',
        'soon' => 'قريب الموعد',
        'soon_hint' => 'خلال :days أيام',
        'overdue' => 'متأخر',
        'no_deadline' => 'بدون Deadline',
        'level' => [
            'healthy' => 'سليمة',
            'at_risk' => 'في خطر',
        ],
        'rule' => 'تكون الحالة "في خطر" عندما تصل نسبة المتأخر إلى :percent% أو أكثر من التذاكر التي لها موعد (الآن :now%). المسودات والمحلولة والمؤرشفة غير محسوبة.',
        'stalled' => ':count تذكرة تنتظر منذ :days أيام أو أكثر.',
    ],
    'workload' => [
        'title' => 'توزيع التذاكر',
        'intro' => 'الشغل المفتوح لكل شخص: كل تذكرة غير محلولة وغير مؤرشفة وليست مسودة.',
        'assignee' => 'المسؤول',
        'open' => 'التذاكر المفتوحة',
        'in_progress' => 'قيد التنفيذ',
        'waiting' => 'في الانتظار',
        'soon' => 'قريب الموعد',
        'overdue' => 'متأخر',
        'unassigned' => 'بلا مسؤول',
        'legend' => 'قريب الموعد: موعده اليوم أو خلال :days أيام. الموعد الذي هو تاريخ فقط يمتد حتى نهاية ذلك اليوم.',
    ],
];
