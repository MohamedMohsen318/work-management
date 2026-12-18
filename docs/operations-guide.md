# Operations guide

How to run, back up, restore and roll back Mohsen Work Management on a real machine. The first-time install is in
[publishing-checklist.md](publishing-checklist.md); this file is the day-two side.

## 1. What has to be running

| Process | Why | Command |
|---|---|---|
| PHP-FPM or `php artisan serve` | the application | `php artisan serve` for local work |
| A queue worker | notifications and the resolution mail | `php artisan queue:work --tries=3` |
| The scheduler | reminders, escalation, housekeeping | `php artisan schedule:work` (or a cron entry, below) |
| MySQL 8.0.16+ | the database | the server you installed |

The scheduler is a single cron line in production:

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

`routes/console.php` schedules `SendDueReminders` every minute, `EscalateOverdueTasks` hourly,
`PruneReadNotifications` at 03:00 and `queue:prune-failed --hours=168` daily, all `withoutOverlapping()` and
`onOneServer()`, which uses the database cache locks.

Without a queue worker the mail and the in-app notifications sit in the `jobs` table. Nothing is lost, but nothing is
delivered either.

## 2. Environment

`.env.example` documents every key. The ones that matter on a server:

| Key | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | the real URL; the share links are built from it |
| `DB_*` | MySQL host, port, database, user, password |
| `QUEUE_CONNECTION` | `database` (no extra service needed) |
| `QUEUE_AFTER_COMMIT` | `true`: a job queued inside a transaction is pushed only after the commit |
| `SESSION_SECURE_COOKIE` | `true` behind HTTPS |
| `MAIL_MAILER` | `smtp` (the resolution mail is the only outbound customer message) |
| `SEED_PASSWORD` | set only if you seed; never the published demo password |

## 3. The attachments disk

Files are stored on the `attachments` disk: `storage/app/attachments`, `visibility: private`. **That directory must
stay outside the web root.** It is never served directly; every download goes through `AttachmentController::show`,
which authorises the parent record and then streams the file. Moving the disk (S3, another path) means changing
`config/filesystems.php` only; nothing else knows the path.

Back up that directory together with the database: the rows are useless without the bytes.

## 4. Backup

```bash
# the database
mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4 \
  -u root -p WorkMangment > WorkMangment-$(date +%F).sql

# the files
tar czf attachments-$(date +%F).tar.gz -C storage/app attachments

# and the .env, which is not in git
cp .env .env.backup-$(date +%F)
```

`--single-transaction` keeps InnoDB consistent without locking the application out. Take the two backups one after the
other, not hours apart, or a ticket will point at a file the dump does not have.

## 5. Restore

```bash
mysql -u root -p -e "CREATE DATABASE WorkMangment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p WorkMangment < WorkMangment-2026-12-18.sql
tar xzf attachments-2026-12-18.tar.gz -C storage/app
php artisan migrate --force     # only if the dump predates the code
php artisan optimize:clear
```

Then check three things: `php artisan migrate:status` (nothing pending), the sign-in page, and one ticket's
attachments (that is the file half of the restore).

## 6. Rolling a phase back

Every phase of this rewrite is one or more migrations, and each one has a documented `down()`. Roll back **one phase at
a time**, with a fresh dump in hand, and read the notes:

| Phase | Migrations | What the rollback does |
|---|---|---|
| 1 | `2026_12_17_000001`, `000002` | `000002` puts `tickets.customer` back from `ticket_customer_legacy`; `000001` refuses to drop the ledger while any ticket's text is not on its ticket |
| 2 | `2026_12_17_000003` | maps the five roles back to four, moves tickets out of `waiting_for_technical` and writes a history row for each, drops `teams.kind`/`description`. It cannot restore the `team_id` the owner lost, and it cannot bring back an account that was removed by `accounts:disposition` (the pre-migration dump is the only copy) |
| 3 | `2026_12_17_000004`, `000005` | `000005` drops the four activity tables (their content is not restored), `000004` drops the token hash columns. **Old share links are gone for good** |
| 4 | `2026_12_17_000006`, `000007` | `000007` recreates `activity_logs` and `ticket_status_histories`, `000006` copies the rows back |
| 5 | `2026_12_17_000008` | recreates `comments`, drops the two comment tables and `comment_mentions`. **The two threads are not merged back** |
| 6 | `2026_12_17_000009`, `000010` | `000010` drops `issue_clusters` and the four closure columns (the closure reasons are lost); `000009` puts attachments back on the morph pair |
| 7 | none | phase 7 is code only: the resolution mail, the reports and the dashboard |

```bash
php artisan migrate:rollback --step=2 --pretend   # look first
php artisan migrate:rollback --step=2
```

`--pretend` prints the SQL and changes nothing.

## 7. The commands

| Command | What it does |
|---|---|
| `php artisan share:inventory` | lists every ticket holding a live client link: the reissue worklist (`--json` for a machine) |
| `php artisan share:reissue` | mints a new link for every open ticket of one company and writes them to a CSV for a person to send |
| `php artisan clusters:reconcile` | recounts every cluster from its tickets, reports every disagreement, corrects the columns |
| `php artisan accounts:disposition` | reports every account whose role has no target in the five, and applies the owner's decision (`--account=<id> --decision=delete\|convert\|deactivate --apply`) |
| `php artisan queue:work` | the worker |
| `php artisan schedule:run` | one scheduler tick (cron calls this) |

## 8. Routine checks

- `php artisan migrate:status` after every deploy.
- The queue: `select count(*) from failed_jobs;` - a growing table means a mail or a notification is failing.
- The disk: attachments grow with the tickets; 10 files and 50 MB per ticket is the cap, not a quota.
- `php artisan clusters:reconcile` monthly: it is read-mostly and it tells you if a counter drifted.
- The log channels: `storage/logs/laravel-*.log` for the framework and `storage/logs/domain-*.log` for the business
  events (sprint completed, ticket resolved, rule violations).
