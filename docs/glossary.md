# Glossary / المسرد

The vocabulary of the product, in the two languages the interface speaks. The Arabic column follows `lang/ar`; when a
term in this table and `lang/ar` disagree, `lang/ar` wins and this table is wrong.

## The five roles (`App\Enums\UserRole`)

| Value | English | العربي | Team kind |
|---|---|---|---|
| `owner` | Owner | المالك | none |
| `technical_team_manager` | Technical team manager | مدير الفريق التقني | technical |
| `operations_team_manager` | Operations team manager | مدير فريق العمليات | operations |
| `technical_team_member` | Technical team member | عضو الفريق التقني | technical |
| `operations_team_member` | Operations team member | عضو فريق العمليات | operations |

## The two team kinds (`App\Enums\TeamKind`)

| Value | English | العربي |
|---|---|---|
| `technical` | Technical | تقني |
| `operations` | Operations | عمليات |

## The ten ticket statuses (`App\Enums\TicketStatus`)

| Value | English | العربي | Held by |
|---|---|---|---|
| `open` | Open | مفتوحة | operations |
| `waiting_for_technical` | Waiting for the technical team | بانتظار الفريق التقني | technical |
| `in_progress` | In progress | قيد التنفيذ | technical |
| `waiting_for_operations` | Waiting for operations | بانتظار العمليات | operations |
| `waiting_for_customer_response` | Waiting for the customer | بانتظار رد العميل | operations |
| `on_hold` | On hold | معلّقة | whoever had it |
| `reopened` | Reopened | أُعيد فتحها | technical |
| `resolved` | Resolved | تم الحل | whoever had it |
| `draft` | Draft | مسودة | whoever had it |
| `archived` | Archived | مؤرشفة | whoever had it |

## The ticket kind (`tickets.kind`, generated)

| Value | English | العربي | Meaning |
|---|---|---|---|
| `company` | Company ticket | تذكرة شركة | `company_id` is set |
| `general` | General ticket | تذكرة عامة | no company |

## The cluster scope (`App\Enums\ClusterScope`)

| Value | English | العربي | Meaning |
|---|---|---|---|
| `company` | Company cluster | تجمّع شركة | one company's own recurring problem; must name a company |
| `system` | System cluster | تجمّع نظام | one problem across companies; names no company |

Cluster status (`App\Enums\ClusterStatus`): `open` مفتوح, `monitoring` تحت المراقبة, `resolved` محلول.

## The actions vocabulary

Every activity row carries an `action` from the enum of its subject:

- `TicketActivityAction`: `created`, `status_changed`, `reopened`, `resolved`, `assigned`, `unassigned`,
  `priority_changed`, `team_changed`, `company_changed`, `reclassified`, `comment_added`, `attachment_added`,
  `attachment_removed`, `link_added`, `link_removed`, `reminder_created`, `cluster_linked`, `cluster_unlinked`,
  `share_created`, `share_revoked`, `customer_notified`, `deleted`, and the closure rows.
- `TaskActivityAction`: `created`, `status_changed`, `task_completed`, `assigned`, `unassigned`, `priority_changed`,
  `moved_to_sprint`, `moved_to_backlog`, `carried_over`, `attachment_added`, `comment_added`, `deleted`.
- `SprintActivityAction`: `created`, `activated`, `completed`, `cancelled`, `updated`.
- `UserEventAction`: `created`, `role_changed`, `team_changed`, `activated`, `deactivated`, `password_reset`.

The exact case list is the enum itself (`app/Enums/*Action.php`); a value that is not in the enum cannot be stored by
the application.

## Other terms

| English | العربي | Notes |
|---|---|---|
| Ticket | تذكرة | the unit of customer work |
| Task | مهمة | planned work, optionally on a ticket and in a sprint |
| Backlog | الـ Backlog | tasks with no sprint (kept in Latin letters in the UI) |
| Sprint | السبرنت | a time box of one team |
| Assignee | المسؤول | |
| Follower | المتابع | is notified and sees the ticket |
| Internal note | ملاحظة داخلية | `CommentVisibility::internal`: staff only, takes files |
| Customer update | تحديث للعميل | `CommentVisibility::customer`: stored, never emailed, no files |
| Handoff | تسليم للفريق التقني | operations -> technical, needs a note, blocked by open tasks |
| Return | إرجاع للعمليات | technical -> operations, needs a reason, blocked by active tasks |
| Closure reason | سبب الإغلاق | required when the owner closes a ticket with open tasks |
| Recurrence cluster | تجمّع تكرار | two or more tickets of one problem |
| Share link | رابط المشاركة | `/s/{token}`, read-only, expiring, revocable |
| Resolution result | نتيجة الحل | `fixed` تم الإصلاح, `wont_fix` لن يتم الإصلاح, `duplicate` مكررة |

Never translated: commands, file names, paths, package names, `.env` keys, code, enum values and product names.
