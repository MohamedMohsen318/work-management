# Auth and infrastructure review (Basma)

Declared base commit: `746093fcd1d9c126df162eea659347f364e63cd4` (announced by the project owner; the delivered archive has no `.git`, so it was not verified from the archive).

## What changed

New files: `config/demo_guest.php`, `config/security.php`, `config/trustedproxy.php`, `app/Support/DemoGuest.php`, `app/Http/Middleware/EnsureNotGuest.php`, `app/Http/Middleware/SecurityHeaders.php`, `database/seeders/DemoGuestSeeder.php`, `lang/{en,ar}/demo_guest.php`, `resources/views/partials/demo-guest.blade.php`, and the tests under `tests/Feature/Auth` and `tests/Feature/Infrastructure`.

Edited files: `bootstrap/app.php`, `config/queue.php`, `config/filesystems.php`, `.env.example`, `app/Http/Middleware/SetLocale.php`, `app/Http/Controllers/Auth/ForgotPasswordController.php`, `app/Http/Controllers/Auth/ResetPasswordController.php`, `resources/views/auth/login.blade.php`.

## Visitor account (public demo)

- Recognised by e-mail only (`DEMO_GUEST_EMAIL`, default `visitor@workmangment.test`), whether or not the row exists.
- `EnsureNotGuest` (web group, after `EnsureUserIsActive`) affects that account only. Allowed: any safe request (GET/HEAD) except the reads that write a row, sign out, and the language switch (kept in the session, never saved on the account). Everything else is a 403, whatever the role.
- Refused reads: `notifications.show`, `reports.tickets.export.file`, `reports.achievement.export`.
- The reset-password flow cannot be used on the account (no mail is sent, the reset is refused).
- `SetLocale` takes the language of this account from the session, because the account row is never written.
- Create it with `php artisan db:seed --class=DemoGuestSeeder`. It needs `DEMO_ACCOUNTS=true` and `DEMO_GUEST_PASSWORD` (12+ characters) in the environment of the demo server; there is no password in code. It makes the account a Stakeholder that follows up to six open tickets, which is all a client can see.
- The login page shows the visitor box only when the demo is on and a password is set.
- The four role demo accounts of `config/demo.php` still use the fixed password `password` (the existing `DemoAccountsTest` depends on it). They stay off unless `DEMO_ACCOUNTS=true`.

## Queue

`after_commit` is now `env('QUEUE_AFTER_COMMIT', true)` on database, beanstalkd, sqs and redis. `sync` is untouched. The six notification events already defer themselves (`ShouldDispatchAfterCommit`); notification mails are sent directly by Laravel, and every caller notifies outside a transaction. On the database driver with the same connection a pushed row is part of the transaction anyway, so the setting matters most when the queue moves to Redis or another connection.

## Headers, proxies, storage

- `SecurityHeaders` (global): nosniff, X-Frame-Options SAMEORIGIN, Referrer-Policy, Permissions-Policy, and a CSP with `base-uri`, `object-src` and `frame-ancestors` only (no script, style or image directives). HSTS only over HTTPS and only with `SECURITY_HSTS=true`.
- `TRUSTED_PROXIES` (read through `config/trustedproxy.php`, which Laravel's `TrustProxies` already consults) lets HTTPS and the client IP be read correctly behind a proxy. Empty trusts none.
- `config/filesystems.php`: `serve` is off on the `local` disk, so the built-in signed GET/PUT `/storage/{path}` routes are gone. Nothing in the project uses them.

## Not done here

`docs/status.md` was not touched. Ticket, task, sprint and report files were not touched.
