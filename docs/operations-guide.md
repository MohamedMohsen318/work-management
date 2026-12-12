# Operations Guide

Mohsen Work Management: running it locally on Windows, running the tests, and a short outline for a Linux server later. Arabic copy: [operations-guide.ar.md](operations-guide.ar.md).

Written from the project code (`composer.json`, `phpunit.xml`, `config/*`, `routes/*`, `bootstrap/app.php`, `app/*`, `database/*`). **No command in this guide was executed**: the snapshot used has no `vendor/` folder and no MySQL server was available. Things the code could not confirm are marked **⚠ Needs confirmation** and collected in [section 11](#11-needs-confirmation).

## 1. Prerequisites (Windows)

| Tool | Requirement | Source |
|---|---|---|
| PHP | 8.2 or newer | `composer.json` → `"php": "^8.2"` |
| Composer | 2.x | — |
| MySQL | any current MySQL / MariaDB; charset `utf8mb4`, collation `utf8mb4_unicode_ci` | `config/database.php` defaults |
| PHP extensions | From `composer.lock`: `ctype`, `dom`, `fileinfo`, `filter`, `gd` (mPDF), `hash`, `iconv`, `json`, `libxml`, `mbstring`, `openssl`, `pcre`, `session`, `tokenizer`, `xmlreader`, `zip` (OpenSpout), `zlib`; plus `pdo_mysql` for MySQL (it is not in the lock file) and `intl`, which `Number::fileSize` uses for attachment sizes but `composer.json` does not declare yet (QA item S-13; **⚠ Needs confirmation**) | `composer.lock`, `config/database.php` |
| Node.js + npm | needed to build the front-end (`@vite` is used by the layouts); `package.json` pins no Node version | `package.json` (`vite ^5.4`, `tailwindcss ^3.4`) |
| Git | any current version, to clone the repository and push changes (see the [Git workflow](git-workflow.md)) | — |

After `composer install`, check extensions with:

```powershell
composer check-platform-reqs
```

It lists every extension the installed packages need and shows which are missing on your machine. The list in the table above was read from `composer.lock`. On a standard Windows PHP build most of them are compiled in; the ones usually switched on in `php.ini` are `fileinfo`, `gd`, `mbstring`, `openssl`, `pdo_mysql` and `zip` (general PHP knowledge, so trust the command over this sentence).

## 2. First-time setup

Run from the project root in PowerShell.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
```

`.env.example` is in the project. `composer.json` copies it to `.env` only on `composer create-project`, so after a normal clone you copy it yourself with the command above. **Change two things in it:** `DB_CONNECTION=sqlite` is the active line and the MySQL block (`DB_HOST`, `DB_PORT`, `DB_DATABASE=WorkMangment`, `DB_USERNAME`, `DB_PASSWORD`) is commented out, so uncomment the MySQL block and comment or delete the SQLite line. It already sets `APP_NAME="Mohsen Work Management"`, `APP_ENV=local`, `APP_DEBUG=true`, `LOG_STACK=daily` and `MAIL_MAILER=log`. Section 3 explains each key.

Create the application database (name as given by the project owner, spelled exactly like this) and the test database:

```sql
CREATE DATABASE WorkMangment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE mohsen_test  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

`WorkMangment` is spelled exactly like that in `.env.example` (the commented `DB_DATABASE=WorkMangment` line). Use the same spelling in `.env` and in the `CREATE DATABASE` statement, or change all three together. The project owner has confirmed that this spelling is intended, so do not "correct" it.

Edit `.env` (section 3), then:

```powershell
php artisan migrate
php artisan db:seed
```

`db:seed` is for local development only (section 7). Expected result: all migrations run without errors and the seeders print no error.

## 3. Environment variables the code reads

Defaults below are the ones in `config/*.php`. Anything not listed keeps the Laravel default.

| Key | Default in code | Notes |
|---|---|---|
| `APP_NAME` | `Laravel` | Shown in the page `<title>` and used as the session cookie / cache prefix. Set it to `Mohsen Work Management`. |
| `APP_ENV` | `production` | Use `local` on a developer machine. |
| `APP_DEBUG` | `false` | `true` only locally. |
| `APP_URL` | `http://localhost` | |
| `APP_KEY` | — | Created by `php artisan key:generate`. |
| `APP_TIMEZONE` | `UTC` | The achievement report displays times in `Africa/Cairo` regardless. |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | `ar` / `en` | Available languages: `ar`, `en`. A user's saved language wins, then the session choice, then `APP_LOCALE`. |
| `DB_CONNECTION` | **`sqlite`** | **Set to `mysql`.** If it is missing, the app silently tries SQLite. |
| `DB_HOST`, `DB_PORT` | `127.0.0.1`, `3306` | |
| `DB_DATABASE` | `laravel` | Set to your application database. |
| `DB_USERNAME`, `DB_PASSWORD` | `root`, empty | |
| `QUEUE_CONNECTION` | `database` | Needs a running queue worker (section 5). |
| `SESSION_DRIVER` | `database` | Uses the `sessions` table. |
| `CACHE_STORE` | `database` | Uses the `cache` table; the scheduler's `onOneServer()` relies on cache locks. |
| `MAIL_MAILER` | `log` | Mail is written to the log until you configure SMTP (`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`). |
| `LOG_CHANNEL`, `LOG_LEVEL` | `stack`, `debug` | A second `domain` channel writes `storage/logs/domain-YYYY-MM-DD.log` (a daily file) (`LOG_DOMAIN_LEVEL`, `LOG_DOMAIN_DAYS`; default `info`, 30 days). |

## 4. Front-end assets

Every page loads `@vite(['resources/css/app.css', 'resources/js/app.js'])`, so the CSS and JS must be built (or served by the Vite dev server) before the app renders correctly. The scripts import `alpinejs`, `lucide`, `@tiptap/core`, `@tiptap/starter-kit`, `@tiptap/extension-link`, `@tiptap/extension-underline` and `chart.js`, and the CSS uses Tailwind directives.

```powershell
npm install
npm run dev      # development server with hot reload
npm run build    # production assets
```

`package.json` defines exactly two scripts: `dev` (`vite`) and `build` (`vite build`). A project build exists in `public/build` (`manifest.json` and `assets/`), but rebuild after any change under `resources/`. The page also loads fonts from Google Fonts (`fonts.googleapis.com`), so the first load needs internet access.

The tests do not need built assets: `tests/TestCase.php` calls `withoutVite()`.

## 5. Running the application

```powershell
php artisan serve
```

Open `http://127.0.0.1:8000`. A health check is available at `/up`.

Two background processes are needed for the full behaviour:

```powershell
php artisan queue:work
```

Runs queued work: the notification listener (`SendWorkItemNotifications`), the welcome email and the scheduled jobs. Without it, notifications and emails stay in the `jobs` table.

```powershell
php artisan schedule:work
```

Runs the scheduler in the foreground during development. It is defined in `routes/console.php`:

| Schedule | What |
|---|---|
| every minute (no overlap, one server) | `SendDueReminders` — delivers reminders that are due |
| hourly (no overlap, one server) | `EscalateOverdueTasks` — escalates overdue tasks (`TaskEscalationService`: level 1 after 1 day notifies the assignees and the creator; level 2 after 3 days raises the priority one step, up to Critical, and notifies the team's admins and project managers) |
| daily 03:00 | `PruneReadNotifications` |
| daily | `queue:prune-failed --hours=168` |

On a machine that must run it unattended, use Windows Task Scheduler to run `php artisan schedule:run` every minute from the project folder.

## 6. Tests and checks

```powershell
php vendor\bin\phpunit
```

This is the command the team uses. Useful variants:

```powershell
php vendor\bin\phpunit --testsuite Unit
php vendor\bin\phpunit --testsuite Feature
php vendor\bin\phpunit --filter AchievementExportTest
composer test        # php artisan config:clear, then vendor/bin/phpunit
composer lint        # vendor/bin/pint --test (style check, changes nothing)
composer fix         # vendor/bin/pint (rewrites files to the style)
composer analyse     # vendor/bin/phpstan analyse --memory-limit=1G
composer check       # lint + analyse + test
```

What `phpunit.xml` sets for tests: `APP_ENV=testing`, `APP_LOCALE=en`, **`DB_CONNECTION=mysql`**, **`DB_DATABASE=mohsen_test`**, array session and cache, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`, `BCRYPT_ROUNDS=4`. Host, user and password are not set there, so they come from your `.env` (`DB_HOST`, `DB_USERNAME`, `DB_PASSWORD`).

Rules for the test database:

- Create `mohsen_test` once (section 2). Almost every feature test uses `RefreshDatabase`, which wipes and rebuilds that database. Never give it the name of a database with real data.
- Run `php artisan config:clear` if a cached config makes the tests hit the wrong database (`composer test` does it for you).
- The suite needs these folders to exist: `storage/framework/views`, `storage/framework/cache/data`, `storage/framework/sessions`, `storage/logs` and `bootstrap/cache`. Git does not keep empty folders, so a fresh clone can lack `storage/framework/views`, and the run then stops with **"Please provide a valid cache path"**. Create them with the command in section 13, step 4.

`composer analyse` cannot run: the repository has no PHPStan config (no `phpstan.neon` or `phpstan.neon.dist`). By the project owner's decision, do not add one and do not run it.

## 7. Demo data

`php artisan db:seed` runs `TeamSeeder`, `CategorySeeder`, `UserSeeder`, `SprintSeeder`, `TaskSeeder`, `TicketSeeder`, `NotificationSeeder`.

- It creates 16 demo users. **Every password is `password`** (`database/seeders/UserSeeder.php`).
- Example logins: `admin@workmangment.test` (admin), `pm@workmangment.test` (project manager), `maria@workmangment.test` (team member), `lama@workmangment.test` (stakeholder). The login page prints the admin demo hint.
- The demo emails still use the old `workmangment.test` domain; renaming them is outside the docs area.
- **Never run the seeders on a real server.** They create admin and manager accounts with a known password.

## 8. Files, uploads and data locations

| What | Where |
|---|---|
| Ticket / task attachments | `storage/app/attachments` (disk `attachments`, private) |
| Application log | `storage/logs/` (`domain-YYYY-MM-DD.log` for business-rule warnings) |
| Sessions, cache, queue, failed jobs | MySQL tables `sessions`, `cache`, `jobs`, `failed_jobs` |

- Attachments are never publicly served; `AttachmentController` checks permission and streams the file, so **`php artisan storage:link` is not required** for them.
- Upload limits (`StoreAttachmentRequest`, `StoreTicketRequest`): at most 10 files per upload request, 50 MB each, types `pdf, png, jpg, jpeg, gif, docx, doc, xlsx, csv, txt, zip, log`. For a **task** there is also a cumulative limit: at most 10 files and 50 MB in total per task, existing plus new (`TaskAttachmentGuard`).
- PHP's own `upload_max_filesize` and `post_max_size` in `php.ini` must be at least as large, or large uploads fail before Laravel sees them.
- Back up the MySQL database and `storage/app/attachments` together.

## 9. Features that behave differently from what you might expect

- **Reports:** the CSV export of tickets (`reports/tickets/export`, UTF-8 with BOM so Excel opens Arabic) is in `routes/web.php`. The PDF and XLSX exports are in `routes/reports-export.php`: `reports/tickets/export/{pdf|xlsx}` (route `reports.tickets.export.file`) and `reports/achievement/{user}/{pdf|xlsx}?days=7|30` (route `reports.achievement.export`). Limits: a ticket export is refused above 500 tickets for PDF and 2000 for XLSX (`TicketExporter`); an achievement report is refused above 2000 rows (`AchievementReport::MAX_ROWS`). Every export is recorded in the `report_exports` table. If `routes/reports-export.php` is not loaded, the PDF and XLSX buttons disappear (the views check `Route::has`).
- **Route files:** `bootstrap/app.php` registers `routes/web.php` and `routes/console.php`, and in its `then` callback loads three more files inside the `web` middleware group: `routes/reports-export.php`, `routes/tasks.php` (which also loads `routes/tasks/*.php` and `routes/tickets.php`, and that one `routes/tickets/*.php`) and `routes/components.php`. A file that is not loaded gives 404 for its pages.
- **Registration** at `/register` is open and creates a `team_member`. Make the first admin with the seeders (local) or by setting `users.role` to `admin` directly in the database.
- **Public ticket links** (`/s/{token}`) are secrets with no login. See the [README](README.en.md) for exactly what the page exposes.
- **Passwords:** minimum 8 characters in non-production; in production at least 10, mixed case, with numbers, and not found in known breaches (`AppServiceProvider`).

## 10. Windows troubleshooting

| Symptom | Likely cause | Fix |
|---|---|---|
| Pages render without styling or fail with a Vite manifest error | Assets not built and Vite not running | `npm run dev` or `npm run build` (section 4) |
| `could not find driver` | `pdo_mysql` disabled | Remove the leading `;` from `extension=pdo_mysql` in `php.ini`, open a new terminal |
| `SQLSTATE ... unable to open database file` | `DB_CONNECTION` missing, so SQLite is used | Set `DB_CONNECTION=mysql` in `.env` |
| `Access denied for user` / `Unknown database` | Wrong `DB_*` values or database not created | Create the database (section 2), fix `.env`, run `php artisan config:clear` |
| Tests fail on `Unknown database 'mohsen_test'` | Test database missing | Create it (section 2) |
| Notifications or emails never arrive | No queue worker | `php artisan queue:work` |
| Reminders never fire | Scheduler not running | `php artisan schedule:work` |
| Config changes ignored | Cached config | `php artisan config:clear` |
| Port 8000 busy | Another process | `php artisan serve --port=8001` |
| Scripts blocked in PowerShell | Execution policy | `Set-ExecutionPolicy -Scope CurrentUser RemoteSigned` |
| Arabic shows as `???` in a saved file | File not UTF-8 | Save as UTF-8; use `-Encoding UTF8` in PowerShell scripts |

Reset local data only (it deletes every table): `php artisan migrate:fresh --seed`. Never run it against a shared database.

## 11. Needs confirmation

These could not be checked from the code in the snapshot:

1. `composer analyse` cannot run because the repository has no PHPStan config (no `phpstan.neon` or `phpstan.neon.dist`). Decision of the project owner: do not add one and do not run `composer analyse`.
2. Which PHP extensions you must switch on in `php.ini` depends on your PHP build; run `composer check-platform-reqs` on your machine.
3. The snapshot has no `vendor/` folder and no MySQL server was available, so nothing in this guide was run.
4. No Linux server exists yet, so section 12 is an outline, not a tested procedure.

## 12. Linux server (outline for later)

No server is deployed. The steps below follow from the code but have not been run.

1. PHP 8.2 with the same extensions, Composer, MySQL, a web server (Nginx + PHP-FPM or Apache) whose document root is `public/`, and Node.js for the asset build.
2. Deploy: `composer install --no-dev --optimize-autoloader`, build assets (section 4), then `php artisan migrate --force`.
3. `.env`: `APP_ENV=production`, `APP_DEBUG=false`, a real `APP_URL`, `DB_CONNECTION=mysql` with real credentials, real SMTP settings. Do not run `db:seed`.
4. Make `storage/` and `bootstrap/cache/` writable by the web server user.
5. Keep `php artisan queue:work` running under a process manager (for example Supervisor) and restart it after each deploy (`php artisan queue:restart`).
6. Add a cron entry that runs `php artisan schedule:run` every minute.
7. Optional caches after deploy: `php artisan config:cache`, `route:cache`, `view:cache`.
8. Rollback: redeploy the previous release and restore the database backup; check each migration's `down()` before relying on `migrate:rollback`.

## 13. Deploying to a fresh machine, in order

This is the whole path from an empty machine to a running application. Steps 1 to 9 are the same for a developer PC and for a server; the notes say where they differ. Section 12 has the extra server-only points. The steps follow from the code and were not run.

1. **Install the tools.** Git, PHP 8.2 or newer with the extensions in section 1, Composer 2, MySQL, and Node.js with npm. `Number::fileSize` (attachment sizes) also needs the PHP `intl` extension; `composer.json` does not declare it yet (QA item S-13), so enable it and check with `composer check-platform-reqs` (**⚠ Needs confirmation**).
2. **Get the code.** `git clone <repository-address> work-management`, then `cd work-management` (see the [Git workflow](git-workflow.md)).
3. **Install PHP packages.** `composer install` (on a server: `composer install --no-dev --optimize-autoloader`).
4. **Create the folders Git does not carry.** Skipping this gives *Please provide a valid cache path*:

```powershell
New-Item -ItemType Directory -Force `
    storage\framework\views, storage\framework\cache\data, storage\framework\sessions, `
    storage\logs, bootstrap\cache | Out-Null
```

5. **Create `.env` and the key.** `Copy-Item .env.example .env`, then `php artisan key:generate`.
6. **Edit `.env`.** Switch `DB_CONNECTION` to `mysql` and uncomment the MySQL block (`DB_DATABASE=WorkMangment`, the spelling is correct); set `APP_URL` and the mail settings. On a server also `APP_ENV=production` and `APP_DEBUG=false`.
7. **Create the databases** (section 2): `WorkMangment`, and `mohsen_test` only on a machine that runs the tests.
8. **Migrate.** `php artisan migrate` (on a server: `php artisan migrate --force`).
9. **Seed demo data on a developer PC only.** `php artisan db:seed`. Never on a server. The seeded demo accounts are the only way to log in on a fresh developer database; the code has no console command that creates a first admin, so how the first real admin is created on a server is **⚠ Needs confirmation**.
10. **Build the front-end.** `npm ci` (the project has `package-lock.json`), then `npm run build`. `public/build` is already in the project; rebuild after any change under `resources/`.
11. **Start the background work.** `php artisan queue:work` and the scheduler (`php artisan schedule:work` locally, or cron every minute running `php artisan schedule:run` on a server). See section 5.
12. **Check it.** Open the application and log in. On a developer PC run `php vendor\bin\phpunit` (it should end with 0 failures; see "Current state" in the README). Look at `storage/logs/` for new errors.

`php artisan storage:link` is not required; attachments are served through the application (section 8). Before making a repository public, go through the [publishing checklist](publishing-checklist.md).
