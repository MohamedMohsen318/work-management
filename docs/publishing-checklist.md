# Publishing checklist

Use this checklist before publishing an update or handing the repository to anyone outside the team. [Arabic copy](publishing-checklist.ar.md).

## 1. Tests

- [ ] `php vendor/bin/phpunit` ends with **0 failures and 0 errors** on `mohsen_test` (MySQL).
- [ ] The owner reported 1,664 tests and 10,982 assertions passing on 16 December 2026 before committing the report refactor (`6b1bab8`). GitHub Actions is configured in `.github/workflows/ci.yml`; this result was from a local run.
- [ ] `RichTextFlowTest` is green, and no view contains `{!! !!}` other than `components/rich-text.blade.php`.

## 2. Dependencies

- [ ] `composer audit --locked` prints *No security vulnerability advisories found*. Repeat after any `composer update` (see `docs/qa/dependency-audit.md` for the last recorded run).
- [ ] `ext-intl` is available (used by `Attachment::humanSize`); it is not yet declared in `composer.json` (known issue S-13).

## 3. Known issues to decide before publishing

See [status](status.md) for open issues. `2fd4251` fixed the ticket-create cleanup (K-1) and the missing destination sprint lock (K-6).

## 4. Remove the leftovers (required)

The paste-ready list is [repo-cleanup.md](repo-cleanup.md). In short: `backup-category-enum-*/`, `suite*.log`, `STRUCTURE.md` (a style guide for another project), `make-zip.ps1` if unused, any `DELIVERY-*.md`, `apply-*.ps1`, `_bak/`, `_reference/`, `*.zip`, `*.pdf` that were committed, and the internal handoff notes. None of these were found referenced by `composer.json`, `phpunit.xml`, `app/`, `routes/` or `tests/`. Run the suite again after deleting.

`.env` and `.phpunit.result.cache` are already in `.gitignore`; confirm with `git ls-files .env` that `.env` was never committed. If it was, treat every secret in it as exposed and rotate it.

## 5. Naming and access

- [ ] The product name is **Mohsen Work Management** (`composer.json` name `mohsen/work-management`, which requires Laravel `^12.74`). Search the whole tree for the previous product name before publishing: there must be no hit.
- [ ] Registration is closed (decision D-2): `routes/web.php` has no `/register`, and `/register` returns 404. Client accounts are created by an admin at `/admin/clients/create`.
- [ ] Ticket visibility: `Ticket::visibleTo` and `canBeSeenBy` exist (`TicketVisibility`); tickets, tasks and sprints are scoped; out-of-scope records return 404.

## 6. A clean-machine test

- [ ] Clone into an empty folder and follow section 13 of the [operations guide](operations-guide.md) exactly, then run the suite. This catches the missing-folder problem (empty `storage/framework/views`).
