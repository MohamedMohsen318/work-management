<?php

declare(strict_types=1);

/** Strings of the stalled-tasks screen (item 6). */
return [
    'nav' => [
        'stalled' => 'المهام المتوقفة',
    ],
    'stalled' => [
        'title' => 'المهام المتوقفة',
        'intro' => 'مهام محظورة (Blocked) داخل سبرنت. انقل كل مهمة إلى سبرنت آخر لنفس الفريق، أو أعدها إلى الـBacklog. تبقى حالتها "متوقفة".',
        'task' => 'المهمة',
        'team' => 'الفريق',
        'sprint' => 'السبرنت',
        'reason' => 'سبب التوقف',
        'stalled_for' => 'متوقفة منذ',
        'assignees' => 'المسؤولون',
        'move_to' => 'نقل إلى',
        'to_backlog' => 'العودة إلى الـBacklog',
        'move' => 'نقل',
        'read_only' => 'نقل المهام المتوقفة متاح لمدير النظام ومدير المشروع فقط.',
    ],
    'flash' => [
        'moved_to_sprint' => 'تم نقل المهمة :reference إلى :sprint.',
        'moved_to_backlog' => 'عادت المهمة :reference إلى الـBacklog.',
    ],
    'request' => [
        'sprint_present' => 'اختر الوجهة: سبرنت أو الـBacklog.',
        'sprint_invalid' => 'السبرنت المختار غير موجود.',
    ],
    'exceptions' => [
        'not_stalled' => 'المهمة :reference ليست متوقفة. يمكن نقل المهمة المحظورة داخل سبرنت فقط من هذه الشاشة.',
    ],
];
