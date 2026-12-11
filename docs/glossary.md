# Glossary / المسرد

**Rule:** the Arabic terms below are taken from `lang/ar/ui.php`, `lang/ar/enums.php` and `lang/ar/ticket_list.php`. Those files are the reference. Where the team's earlier agreed term differs from `lang/ar`, `lang/ar` wins and the docs follow it (see "Differences" at the end).

## Core terms

| English | العربي | Source in `lang/ar` |
|---|---|---|
| Overview | نظرة عامة | `ui.nav.overview` |
| Ticket / Tickets | تذكرة / التذاكر | `ui.common.ticket`, `ui.nav.tickets` |
| Task / Tasks | مهمة / المهام | `ui.common.task`, `ui.nav.tasks` |
| Backlog | الـ Backlog | `ui.nav.backlog` (kept in Latin letters) |
| Sprint / Sprints | السبرنت / السبرنتات | `ui.sprints.sprint`, `ui.nav.sprints` |
| Assignee / Assignees | المسؤول / المسؤولون | `ui.common.assignee`, `ui.common.assignees` |
| Status | الحالة | `ui.common.status` |
| Priority | الأولوية | `ui.common.priority` |
| Team | الفريق | `ui.common.team` |
| Category | التصنيف | `ui.common.category` |
| Customer / company | العميل / الشركة | `ticket_list.customer` |
| Comments | التعليقات | `ui.tickets.comments` |
| Attachments | المرفقات | `ui.tickets.attachments` |
| Links | الروابط | `ui.tickets.links` |
| Checklist | قائمة المهام | `ui.tasks.checklist` |
| Activity log | سجل النشاط | `ui.common.activity` |
| Notifications | الإشعارات | `ui.nav.notifications` |
| Points | النقاط | `task_planning.workload.points` |
| Overloaded | حمل زائد | `task_planning.workload.overloaded` |
| Unassigned | بلا مسؤول | `task_planning.workload.unassigned` |
| Task workload | توزيع المهام | `task_planning.workload.title` |
| Ticket workload | توزيع التذاكر | `ticket_insights.workload.title` |
| Task health | صحة المهام | `task_planning.health.title` |
| Ticket health | صحة التذاكر | `ticket_insights.health.title` |
| Stalled tasks | المهام المتوقفة | `task_area.stalled.title` |
| Users | المستخدمون | `ui.nav.users` |
| Ticket performance | أداء التذاكر | `ui.nav.ticket_performance` |
| Task performance | أداء المهام | `ui.nav.task_performance` |
| Sprint performance | أداء السبرنتات | `ui.nav.sprint_performance` |
| Ticket type: technical / operations | فنية / عمليات | `ticket_list.type` |

## Roles (`lang/ar/enums.php`)

| Value | English | العربي |
|---|---|---|
| `admin` | Admin | مدير النظام |
| `project_manager` | Project manager | مدير مشروع |
| `team_member` | Team member | عضو فريق |
| `stakeholder` | Stakeholder (read-only) | جهة معنية (قراءة فقط) |

## Statuses and values (`lang/ar/enums.php`)

| Group | Value | العربي |
|---|---|---|
| Ticket status | `open` | مفتوحة |
| | `in_progress` | قيد التنفيذ |
| | `waiting_for_operations` | بانتظار العمليات |
| | `waiting_for_customer_response` | بانتظار رد العميل |
| | `on_hold` | معلّقة |
| | `reopened` | أُعيد فتحها |
| | `resolved` | تم الحل |
| | `draft` | مسودة |
| | `archived` | مؤرشفة |
| Task status | `draft` | مسودة |
| | `to_do` | للتنفيذ |
| | `in_progress` | قيد التنفيذ |
| | `ready_for_review` | جاهزة للمراجعة |
| | `blocked` | متوقفة |
| | `completed` | مكتملة |
| | `cancelled` | ملغاة |
| Sprint status | `planned` | مخطط |
| | `active` | نشط |
| | `completed` | مكتمل |
| | `cancelled` | ملغى |
| Priority | `critical` | حرجة |
| | `high` | عالية |
| | `medium` | متوسطة |
| | `low` | منخفضة |
| Resolution result | `fixed` | تم الإصلاح |
| | `wont_fix` | لن يتم الإصلاح |
| | `duplicate` | مكررة |
| Workflow owner | `tech` | الفريق التقني |
| | `operations` | العمليات |
| | `customer` | العميل |
| Complete-sprint mode | `next_sprint` | نقل إلى السبرنت التالي لنفس الفريق |
| | `backlog` | إرجاع إلى الـ Backlog |

## Differences from the earlier agreed list

| Term | Earlier agreed | `lang/ar` (used) |
|---|---|---|
| Backlog | قائمة الانتظار | الـ Backlog |
| Assignee | المُكلَّف | المسؤول |

Ticket, Task, Sprint, Status and Priority matched `lang/ar` exactly.

## Never translated

Commands, file names and paths, package names, `.env` keys, code, enum values in backticks, and product names (Laravel, PHP, PHPUnit, Composer, MySQL, Vite).

## Notes on the Arabic

- Sprint and Backlog stay as the UI shows them: السبرنت / السبرنتات in Arabic letters, the Backlog in Latin letters with the Arabic article.
- "Customer" appears in the UI as العميل / الشركة (customer or company) because the field is free text.
