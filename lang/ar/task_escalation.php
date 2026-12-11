<?php

declare(strict_types=1);

/** إشعارات التصعيد التلقائي للمهام المتأخرة. */
return [
    'level_1' => [
        'title' => 'مهمة متأخرة',
        'body' => 'المهمة :reference تجاوزت موعد التسليم بـ :days يوم.',
    ],
    'level_2' => [
        'title' => 'تصعيد مهمة متأخرة',
        'body' => 'المهمة :reference متأخرة منذ :days أيام، وتم رفع أولويتها إلى :priority.',
    ],
];
