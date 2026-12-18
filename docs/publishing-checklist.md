# Publishing checklist

From an empty machine to a running demo, in the order that works. Every command is one you can paste; nothing here
assumes a file that is not in the repository.

## 1. The machine

- PHP 8.2 or newer with `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `hash`, `iconv`, `intl`, `json`, `libxml`,
  `mbstring`, `openssl`, `pcre`, `pdo_mysql`, `session`, `tokenizer`, `xmlreader`, `xmlwriter`, `zip`, `zlib`
  (`php -m` prints the list).
- MySQL 8.0.16 or newer (`select version();`). The migrations refuse anything below it.
- Composer 2, Node.js 18+ with npm.

## 2. The code

```bash
git clone <this repository> work-management
cd work-management
composer install
```

## 3. The environment

```bash
cp .env.example .env
php artisan key:generate
```

Then edit `.env`:

| Key | Set it to |
|---|---|
| `APP_URL` | the address you will open (`http://127.0.0.1:8000` locally) |
| `DB_DATABASE` | `WorkMangment` (the spelling is the project's own) |
| `DB_USERNAME`, `DB_PASSWORD` | your MySQL account |
| `MAIL_MAILER` | `log` locally; `smtp` for real mail |
| `SEED_PASSWORD` | a private password, if you are going to seed (see step 5) |

## 4. The databases

```sql
CREATE DATABASE WorkMangment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE mohsen_test  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

The second one is the test database: `phpunit.xml` points at it, and the suite wipes it. Never point the tests at the
application database.

## 5. Schema and demo data

```bash
php artisan migrate
php artisan db:seed
```

`migrate` builds the schema; `db:seed` writes the demo dataset described in the [README](../README.md). Both are safe to
repeat: the migrations are tracked, and every seeder is idempotent.

## 6. Assets

```bash
npm ci
npm run build
```

`public/build/manifest.json` must exist before the first page load, or every page fails with "Vite manifest not found".

## 7. The first account

The seeders create the owner account `admin@workmangment.test` with the password from `SEED_PASSWORD` (a random one if
that is empty). Sign in and change it from the profile page. There is no registration (`/register` is a 404 by
decision) and no create-an-owner screen: outside a demo, the owner row is created once with
`php artisan tinker` and `App\Models\User::create([...])`, or the seeders are used with `SEED_PASSWORD` and every other
demo account is then deleted from the users page.

## 8. Run it

```bash
php artisan serve          # http://127.0.0.1:8000
php artisan queue:work     # a second terminal: mail and notifications
php artisan schedule:work  # a third: reminders, escalation, housekeeping
```

## 9. Prove it

```bash
php artisan migrate:fresh --seed    # green, on the application database
php vendor/bin/phpunit              # green, on mohsen_test
composer lint                       # pint --test, no changes
```

Then open, in this order: the sign-in page, the overview, the ticket list, a ticket (both comment threads and the
timeline), the clusters, a company, the reports, and a public share page (mint a link from a ticket: the plaintext token
is shown once).

## 10. Before a public demo

- `APP_DEBUG=false`, `APP_ENV=production`, `SESSION_SECURE_COOKIE=true` behind HTTPS.
- `DEMO_ACCOUNTS=true` **only** with `DEMO_ACCOUNTS_PASSWORD` set to something you are willing to publish.
- Rebuild the data every night, so nothing a visitor changes survives: one cron line at 04:00
  `php artisan migrate:fresh --seed --force` (and `php artisan storage:clear` if you keep no attachment you need), with
  `DEMO_ACCOUNTS_PASSWORD` unchanged so the published logins keep working.
- No seeded share link exists; mint one per demo ticket you want to show, and revoke it afterwards
  (`php artisan share:inventory` lists what is live).
- Take a dump and the attachments directory (see the [operations guide](operations-guide.md)) before you let anyone in.
