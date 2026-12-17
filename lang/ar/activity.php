<?php

declare(strict_types=1);

// Audit-trail sentences. Placeholders: :user :from :to :result :excerpt :name :added :removed :sprint :fields :completed :unfinished

return [
    'system' => 'النظام',
    'created' => 'أنشأ :user هذا العنصر',
    'updated' => 'عدّل :user: :fields',
    'deleted' => 'حذف :user هذا العنصر',
    'status_changed' => 'غيّر :user الحالة من :from إلى :to',
    'priority_changed' => 'غيّر :user الأولوية من :from إلى :to',
    'resolved' => 'حلّ :user التذكرة (:result)',
    'reopened' => 'أعاد :user فتح التذكرة',
    'assignees_changed' => 'حدّث :user المسؤولين (أُضيف: :added · أُزيل: :removed)',
    'follower_added' => 'حدّث :user المتابعين (أُضيف: :added · أُزيل: :removed)',
    'follower_removed' => 'حدّث :user المتابعين (أُزيل: :removed)',
    'comment_added' => 'علّق :user: :excerpt',
    'attachment_added' => 'أرفق :user الملف :name',
    'attachment_removed' => 'أزال :user المرفق :name',
    'link_added' => 'أضاف :user الرابط :name',
    'link_removed' => 'أزال :user الرابط :name',
    'checklist_updated' => 'حدّث :user قائمة المهام',
    'reminder_created' => 'أنشأ :user تذكيرًا',
    'moved_to_sprint' => 'نقل :user المهمة إلى :sprint',
    'moved_to_backlog' => 'أعاد :user المهمة إلى الـ Backlog',
    'sprint_completed' => 'أنهى :user السبرنت (:completed مكتملة، :unfinished مرحَّلة)',
    'sprint_activated' => 'فعّل :user السبرنت',
    'sprint_cancelled' => 'ألغى :user السبرنت',
    'task_completed' => 'أكمل :user المهمة',
    'company_changed' => ':user غيّر الشركة إلى :name',
    'share_created' => ':user أنشأ رابط مشاركة للعميل',
    'share_rotated' => ':user استبدل رابط مشاركة العميل',
    'share_revoked' => ':user ألغى رابط مشاركة العميل',
    'role_changed' => 'غيّر :user الدور من :from إلى :to',
];
