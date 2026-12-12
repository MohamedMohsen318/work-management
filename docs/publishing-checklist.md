# Publishing checklist

Use this before the repository is made public or handed to anyone outside the team. Arabic copy: [publishing-checklist.ar.md](publishing-checklist.ar.md). Items marked **⚠ Needs confirmation** could not be settled from the code. The documentation area ran no command; the results quoted below come from the team's runs.

## 1. Tests

- [ ] `php vendor\bin\phpunit` ends with **0 failures and 0 errors**.
- [ ] The result matches the last known one: 1325 tests, 7782 assertions, 42 incomplete, 1 risky (team figures, 11 December 2026). Incomplete tests are placeholders for work not built yet; they are not failures.
- [ ] `RichTextFlowTest` is green, and no view contains `{!! !!}` other than `components/rich-text.blade.php`.

## 2. Dependencies

- [ ] `composer audit --locked` prints *No security vulnerability advisories found*. The team's run on 11 December was clean (`docs/qa/dependency-audit.md`). Repeat it after any `composer update`; it only covers advisories published for the locked versions.

## 3. The one known risky test

- [ ] `ComponentsGalleryConventionsTest::test_every_snippet_compiles_to_valid_php` (`tests/Feature/ComponentsGallery/`) was reported as risky ("did not perform any assertions", line 132 in the QA report). `docs/qa/qa-signoff.md` calls it a one-line fix in Karima's area and not a security blocker. Fix it, or write down why it is accepted. **⚠ Needs confirmation** that the single risky test in the current run is still this one.

## 4. Remove the leftovers (required)

These must be gone before publishing. Check that nobody still needs them, then delete them.

| What | Where |
|---|---|
| Backup files | `app/Models/Ticket.php.bak`, `app/Services/OverviewService.php.bak`, `resources/views/layouts/app.blade.php.bak`, `resources/views/overview.blade.php.bak`, `routes/web.php.bak` |
| Folder `_bak/` | project root (backups of `AttachmentService.php`, `TaskPolicy.php`, `TaskService.php`, `console.php`) |
| Folder `_reference/` | project root (reference copies of reports, profile and users files) |

To list every `.bak` file yourself, from the project root:

```powershell
Get-ChildItem -Recurse -Force -File -Filter *.bak |
    Where-Object { $_.FullName -notmatch '\\(vendor|node_modules)\\' } |
    Select-Object -ExpandProperty FullName
Test-Path _bak, _reference           # True means the folder is still there
```

Nothing in `composer.json`, `phpunit.xml`, `app/`, `routes/` or `tests/` refers to `_bak/` or `_reference/`. Run the suite again after deleting them. Because `routes/web.php.bak` and the others sit in files owned by other areas, the supervisor or the area owner deletes them.

## 5. Other things in the project root that Git would pick up

Not in the project owner's list, but present in the snapshot. Decide each one with its owner (**⚠ Needs confirmation**):

- `apply-*.ps1` scripts, `DELIVERY-*.md`, `delivery-note-laravel-12.md`, `followup-note-laravel-12.md`
- `claude-files.zip`, `soheir-sprints.zip`, `arabic-test.pdf`, `arabic-pdf-check.php`
- `tests-aya.txt`, `tests-last-run.txt`, `tests-soheir.txt`, `tests-soheir2.txt`
- `.idea/`, `storage/logs/*.log`, `storage/framework/cache/mpdf/`

`.env` and `.phpunit.result.cache` are already in `.gitignore`; confirm with `git ls-files .env` that `.env` was never committed. If it was, treat every secret in it as exposed and rotate it.

## 6. Naming and access

- [ ] The old name **Blend** is gone from `composer.json` (`name` and `description`, which also still says "Laravel 11"), the demo accounts `*@workmangment.test` in `database/seeders`, the login-page hint and `AppServiceProvider`. These belong to other areas; see `docs/handoff/docs.md`.
- [ ] Registration is invite-only (decision D-2). In this snapshot `routes/web.php` still registers `/register`, and no invitation code was found. **⚠ Needs confirmation** that D-2 is built before publishing.
- [ ] Ticket visibility: tasks and sprints have a scope layer (`visibleTo`); no `Ticket::visibleTo` was found. **⚠ Needs confirmation** (see "Current state" in the README).

## 7. A clean-machine test

- [ ] Clone into an empty folder and follow section 13 of the [operations guide](operations-guide.md) exactly, then run the suite. This is the only way to catch the missing-folder problem (empty `storage/framework/views`).
