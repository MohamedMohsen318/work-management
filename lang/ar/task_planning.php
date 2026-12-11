<?php

declare(strict_types=1);

/** Strings of task planning: drafts, points, backlog card, health card, workload table (item 5). */
return [
    'nav' => [
        'workload' => 'توزيع المهام',
    ],
    'draft' => [
        'label' => 'حفظ كمسودة',
        'hint' => 'المسودة ليست عملًا مخططًا بعد. يمكن نشرها (للتنفيذ) أو إلغاؤها فقط.',
    ],
    'points' => [
        'label' => 'النقاط',
        'hint' => 'تقدير الجهد، والقيمة الافتراضية 1.',
    ],
    'backlog_card' => [
        'title' => 'الـBacklog',
        'hint' => ':drafts مسودة · :critical حرجة · :unassigned بلا مسؤول · :overdue متأخرة',
    ],
    'health' => [
        'title' => 'صحة المهام',
        'on_time' => 'في الموعد',
        'soon' => 'قريبة الموعد',
        'soon_hint' => 'خلال :days أيام',
        'overdue' => 'متأخرة',
        'no_deadline' => 'بدون Deadline',
        'level' => [
            'healthy' => 'سليمة',
            'at_risk' => 'في خطر',
        ],
        'rule' => 'تكون الحالة "في خطر" عندما تصل نسبة المتأخر إلى :percent% أو أكثر من المهام التي لها موعد (الآن :now%). المسودات غير محسوبة.',
        'stalled' => ':count مهمة متوقفة داخل سبرنت منذ :days أيام أو أكثر.',
    ],
    'workload' => [
        'title' => 'توزيع المهام',
        'intro' => 'الشغل المفتوح لكل شخص: كل مهمة غير منتهية وليست مسودة.',
        'assignee' => 'المسؤول',
        'open' => 'المهام المفتوحة',
        'in_progress' => 'قيد التنفيذ',
        'blocked' => 'متوقفة',
        'overdue' => 'متأخرة',
        'points' => 'النقاط',
        'status' => 'الحمل',
        'overloaded' => 'حمل زائد',
        'balanced' => 'مناسب',
        'unassigned' => 'بلا مسؤول',
        'legend' => 'حمل زائد: أكثر من :points نقطة مفتوحة، أو أكثر من :wip مهام قيد التنفيذ في نفس الوقت.',
    ],
    'exceptions' => [
        'invalid_transition' => 'لا يمكن نقل المهمة من ":from" إلى ":to".',
    ],
];
