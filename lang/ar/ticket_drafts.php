<?php

declare(strict_types=1);

return [
    'cards' => [
        'draft' => 'مسوداتي',
        'draft_hint' => 'محفوظة ولم تُنشر بعد',
        'archived' => 'المؤرشفة',
        'archived_hint' => 'تذاكر محلولة تم حفظها في الأرشيف',
    ],
    'actions' => [
        'save_draft' => 'حفظ كمسودة',
        'publish' => 'نشر',
        'archive' => 'أرشفة',
        'unarchive' => 'استرجاع',
    ],
    'flash' => [
        'draft_saved' => 'تم حفظ المسودة :reference. لن يراها أحد غيرك قبل أن تنشرها.',
    ],
    'not_ready' => 'هذه المسودة غير جاهزة للنشر: :missing.',
    'missing' => [
        'description' => 'أضف وصفًا',
        'due_date' => 'حدّد تاريخ استحقاق',
        'due_date_past' => 'تاريخ الاستحقاق انتهى',
        'assignees' => 'عيّن شخصًا واحدًا على الأقل',
    ],
];
