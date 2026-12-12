# Delivery note: D-2 / S-01 (Basma, Auth, connections and upgrade)

Registration is closed and client accounts are admin-only. Nothing was applied to your project: this zip plus `apply-basma.ps1` is for review.

## What changed
- `/register` (GET and POST) answers 404 for everyone. `RegisterController` stays only so `routes/web.php` still resolves; both actions `abort(404)`. The `RegisterRequest` and `auth/register.blade.php` are deleted by the script.
- The login page no longer links to registration.
- New admin-only screen: `GET admin/clients/create`, `POST admin/clients` (`admin.clients.create`, `admin.clients.store`), gated by `auth` + `role:admin` on the route group. It always creates a stakeholder (read-only) account, fires `Registered`, queues the welcome mail. Shape follows STRUCTURE.md: thin controller, one `Admin/` service, form request with `authorize(): true` and array rules, explicit view arrays, lang keys for every string, English lowercase comments.
- Demo accounts: `config/demo.php` lists one account per role (the ones `UserSeeder` already creates) and the login page shows them in a labelled box (`partials/demo-accounts`), only while `DEMO_ACCOUNTS=true`. Default is off.

## Files and the tests that cover each
| File | Kind | Covered by |
|---|---|---|
| `app/Services/Admin/ClientAccountService.php` | new | `InviteOnlyRegistrationTest::test_an_admin_creates_a_stakeholder_account_that_can_sign_in` |
| `app/Http/Controllers/Admin/ClientAccountController.php` | new | `InviteOnlyRegistrationTest` (guest bounce, non-admin 403, admin ok, validation) |
| `app/Http/Requests/Admin/ClientAccountRequest.php` | new | `test_the_client_account_form_rejects_a_taken_email_and_a_taken_username`, `test_an_admin_creates_a_stakeholder_account...` (extra `role=admin` field ignored) |
| `routes/client-accounts.php` | new | all of `InviteOnlyRegistrationTest` (loaded by `Tests\Concerns\LoadsClientAccountRoutes` until registered) |
| `resources/views/admin/clients/create.blade.php` | new | `test_only_an_admin_can_use_the_client_account_screen` |
| `lang/en/client_accounts.php`, `lang/ar/client_accounts.php` | new | same, plus `test_an_admin_creates...` (flash key) |
| `config/demo.php` | new | `DemoAccountsTest::test_there_is_exactly_one_demo_account_per_role` |
| `resources/views/partials/demo-accounts.blade.php` | new | `DemoAccountsTest::test_the_login_page_shows_the_demo_credentials...`, `...is_not_rendered_when_demo_accounts_are_disabled` |
| `lang/en/demo.php`, `lang/ar/demo.php` | new | same two tests |
| `app/Http/Controllers/Auth/RegisterController.php` | replaced | `test_the_register_page_is_gone_for_a_guest`, `test_a_guest_cannot_create_an_account_through_the_register_endpoint`, `test_a_signed_in_user_is_bounced...` |
| `resources/views/auth/login.blade.php` | replaced | `test_the_login_page_has_no_way_to_register`, `DemoAccountsTest` |
| `tests/Feature/AuthTest.php` | replaced | three registration tests removed (their behaviour is gone); unused imports dropped |
| `app/Http/Requests/Auth/RegisterRequest.php`, `resources/views/auth/register.blade.php` | deleted | nothing references them (grep) |
| `tests/Concerns/LoadsClientAccountRoutes.php` | new | helper, mirrors `LoadsTaskAreaRoutes` |
| `tests/Feature/Auth/InviteOnlyRegistrationTest.php` | new | 8 tests |
| `tests/Feature/Auth/DemoAccountsTest.php` | new | 4 tests, including every demo account signing in |

## Needed outside my domain (reported, NOT applied)
1. **`bootstrap/app.php`**: register `routes/client-accounts.php` inside the web group, like `routes/tasks.php`. Until then the admin screen is not reachable in the running app (my tests load the file themselves).
2. **`tests/Feature/Qa/MassAssignmentTest.php`**: `test_self_registration_can_never_grant_more_than_the_lowest_working_role` now gets 404 and fails. Replace the method with `test_self_registration_is_closed_so_a_guest_cannot_create_an_admin`: same POST payload to `register.store`, then `->assertNotFound()` and `assertDatabaseMissing('users', ['username' => 'mallory'])`. Verified; the `Mail` import there becomes unused.
3. **`tests/Feature/Qa/OpenDecisionsTest.php`**: replace the incomplete `test_a_self_registered_account_has_limited_reach` with `test_registration_is_invite_only_so_no_self_registered_account_can_exist` (`get('/register')` and `post('/register', [])`, both `assertNotFound()`). Verified. Removes one incomplete (42 to 41).
4. **`routes/web.php`** (optional, later): delete the two register routes (lines 51 and 52) and the `RegisterController` import, then delete `RegisterController.php` and drop `'register'` from the guest list in `RouteProtectionTest`.
5. **`resources/views/users/index.blade.php`**: add a link to `route('admin.clients.create')` in the page-header slot so admins can find the screen.
6. **`docs/qa/security-review.md` (S-01 row) and `docs/handoff/qa.md`**: proposed text: "Registration closed (D-2): `/register` returns 404, client accounts are created by an admin at `admin.clients.create`; tests `InviteOnlyRegistrationTest`, `DemoAccountsTest`." The read-scope half of S-01 (T-01/T-02) is not mine and I did not touch it.
7. **`.env.example`**: add `DEMO_ACCOUNTS=true` for local and the portfolio deployment.

## What I ran and what I could not
- Ran, on real PHP 8.3 and MySQL 8.0 in a clean git clone of your two zips: `composer install` from the lock, `.env.example` to `.env`, `key:generate`, `migrate:fresh` (sqlite default), and the full suite.
- Your `Mohsen_work_manangement.zip` carries the missing `blend` pagination view. With D-2 applied the full suite gave 1334 tests, 7844 assertions, 2 failures, 42 incomplete, 1 risky. The 2 failures: `MassAssignmentTest` (caused by D-2, item 2 above) and `TicketContextTest::test_context_is_saved_when_a_ticket_is_created`, which also fails without my change: MySQL 8 reorders JSON keys, so on a real MySQL it fails (your own runs are green, so your database is probably MariaDB). That one is not mine.
- After the two outside test edits I re-ran only the affected files (MassAssignment, OpenDecisions, RouteProtection, AuthTest, my new tests): green. I did NOT re-run the full suite with those edits.
- `apply-basma.ps1` was tested on PowerShell 7.4.6 on Linux (dry run, apply, re-run, conflict stop, CRLF originals), not on Windows PowerShell 5.1. It compares files by hash, ignoring line endings, and stops without writing if any file differs from the version I built on.
- Not run: the real `bootstrap/app.php` registration (not mine), and any browser check of the screens.
- Heads-up: with `DEMO_ACCOUNTS=true` on a public site, anyone can sign in as the demo admin and create client accounts, which defeats invite-only. Keep the flag off anywhere that is not a throwaway demo.
- I did not touch `docs/handoff/wiring-and-upgrade.md` (not part of D-2).

## Where I stopped
D-2 / S-01 code, tests and apply scripts are done in my domain; still missing are the seven items above (all in other owners' files) and the full-suite re-run once item 2 and 3 are applied. Reports is next after that.
