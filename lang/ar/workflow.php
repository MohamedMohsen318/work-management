<?php

declare(strict_types=1);

// رسائل سير العمل في المرحلة 2: رفض الانتقالات، وقواعد التسليم، وقاعدتا الفريق (الوثيقة 4.3 إلى 4.7).
return [
    'transition_illegal' => 'التذكرة لا تنتقل من ":from" إلى ":to".',
    'transition_forbidden_for_role' => 'دورك لا يسمح بنقل التذكرة من ":from" إلى ":to".',
    'team_kind_required' => 'اختر الفريق المستلم: هذه الحالة يملكها فريق :kind.',
    'team_kind_wrong' => ':team لا يمكنه أن يملك تذكرة في هذه الحالة: لازم يكون فريق :kind.',
    'note_required' => [
        'handoff' => 'اكتب تعليق التسليم: الفريق التقني لازم يعرف المطلوب منه.',
        'return' => 'اكتب السبب: الأوبرشين لازم يعرف ليه التذكرة رجعت.',
    ],
    'resolve_needs_the_action' => 'أغلق التذكرة من زر الحل بنتيجته وملخصه: تغيير الحالة لا يغلق تذكرة.',
    'assignee_team_mismatch' => ':name مش من الفريق اللي ماسك التذكرة (:team).',
    'task_team_mismatch' => 'التاسك بيتبع الفريق اللي ماسك التذكرة وقت إنشائه: التذكرة مع :ticket_team والتاسك لـ :task_team.',
    'handoff_with_open_tasks' => 'خلّص التاسكات دي قبل تسليم التذكرة: :tasks.',
    'return_with_active_tasks' => 'التاسكات دي لسه شغالة: خلّصها، أو علّق التذكرة بدل الإرجاع. :tasks',
    'stranded_tasks' => 'تاسكات الفريق السابق اللي لسه شغال عليها',
    'picked_up_by' => 'استلمها',
    'primary_assignee' => 'المسؤول الأساسي',
    'receiving_team' => 'الفريق المستلم (لما الحالة تكون لفريق تاني)',
    'note' => 'ملاحظة: تعليق التسليم أو السبب',
    'close_with_open_tasks' => 'التذكرة لسه فيها :count تاسك مفتوح: :tasks. خلّصهم أو ألغيهم الأول. الإغلاق بتاسكات مفتوحة للمالك بس، وبسبب مكتوب.',
    'closure_reason_missing' => 'اكتب سبب إغلاق تذكرة فيها تاسكات مفتوحة (:min حرف على الأقل).',
    'closure_reason_too_short' => 'السبب قصير: اكتب :min حرف على الأقل.',
    'closure_reason' => 'سبب الإغلاق',
    'closed_with_open_tasks' => 'أُغلقت بتاسكات مفتوحة: :tasks',
    'open_tasks' => 'تاسكات مفتوحة على التذكرة',
    'status_changed' => 'انتقلت من :from إلى :to',
    'team_changed' => 'انتقلت من :from إلى :to',
];
