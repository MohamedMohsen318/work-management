PHASE 8 - documentation, demo data, demo screenshots, final verification
Mohsen Work Management
Base commit: 6603a06f3907b3b66ec9c8691f0d50cf6373bc9f  (branch phase2/wip, "Phase 7: resolution mail, new reports and role dashboards")

WHAT IS IN THE ZIP
  manifest.json      every path with its SHA-256, plus base_sha256 for each changed file
  payload\           the complete new content of every new and changed file, same paths as the repository
  apply-phase8.ps1   the applier: checks the base hashes, then writes, then removes
  README.txt         this file

The zip unpacks flat: manifest.json, payload\, apply-phase8.ps1 and README.txt are at the root of the archive.
Unpack all of it into one folder. The script needs payload\ and manifest.json next to it.

THE ORDER TO RUN (PowerShell, in the repository root)
  1. Unpack the zip somewhere outside the repository, for example C:\Users\compu line\Downloads\phase8
  2. cd "C:\Users\compu line\work manangement"        (or wherever the clone is)
  3. powershell -ExecutionPolicy Bypass -File "C:\Users\compu line\Downloads\phase8\apply-phase8.ps1" -Root . -DryRun
     - prints the plan: 31 files to write, 37 documents to remove, and writes nothing
     - if a base hash does not match it prints every offending file and exits without writing
  4. powershell -ExecutionPolicy Bypass -File "C:\Users\compu line\Downloads\phase8\apply-phase8.ps1" -Root .
     - checks every hash again, writes the 31 files, removes the 37 documents
  5. php vendor\bin\pint --test
  6. php artisan migrate:fresh --seed         (on a scratch database, never on data you want to keep)
  7. php vendor\bin\phpunit
  8. git add -A ; git commit -m "docs: phase 8 documentation, demo data and screenshots"

The script never touches git. Commit yourself, when you are happy with the diff.

WHAT CHANGED
Documentation rewritten to match the code after phases 1 to 7:
  README.md, docs/README.ar.md, docs/architecture.md, docs/database.md, docs/status.md, docs/backlog.md,
  docs/glossary.md, docs/operations-guide.md, docs/operations-guide.ar.md, docs/publishing-checklist.md,
  docs/publishing-checklist.ar.md, AGENTS.md, CONTRIBUTING.md
Screenshots added: docs/screenshots/01..08 (sign-in, overview, ticket list, ticket page, clusters, companies, reports,
  public share page), taken from a local run of the demo data in this package.
Demo data:
  database/seeders/TicketSeeder.php   rewritten: all ten ticket statuses, one full lifecycle ticket, both comment
                                      threads (internal with a mention and a file, plus a customer update), two files on
                                      the ticket, a company cluster with two occurrences, a system cluster with two
                                      companies, one closure with an open task and a written reason, a general ticket,
                                      a draft, and the 90 historic tickets the reports read
  database/seeders/TaskSeeder.php     idempotency guard (writes nothing on a second run)
  database/seeders/NotificationSeeder.php  idempotency guard
Comments only (no behaviour, listed in the manifest):
  app/Services/TicketAttachmentGuard.php, config/demo_guest.php, routes/components.php, tests/Support/PermissionActions.php,
  tests/Feature/TicketVisibilityTest.php, tests/Feature/TaskVisibilityTest.php, tests/Feature/TicketAttachmentGuardTest.php
  - each pointed at a document this phase removes; the pointer now names docs/architecture.md or docs/status.md.

No migration, no application code, no policy, no view, no route, no composer or npm dependency was changed.

REMOVED DOCUMENTS (37) AND WHY
  docs/team/README.md, docs/handoff/* (19 files)   described who produced the work and how; the repository is presented
                                                   as its author's work, and what still mattered is in the documents above
  docs/qa/* (9 files)                              QA and security reports of finished work; the open items are in
                                                   docs/status.md as K-1..K-4
  docs/archive/* (2 files)                         superseded verification reports
  docs/closure-2026-12-15.md                       closure note of a finished round
  docs/upgrade/laravel-12.md                       the upgrade is done and the tree shows it
  docs/repo-cleanup.md                             its own purpose: it listed these removals
  docs/verification-report.md                      an old verification, replaced by the numbers below
  docs/README.en.md                                a one-line stub pointing at README.md
Nothing else was deleted. The empty folders are removed by the script.

NUMBERS I OBSERVED (not expected numbers)
  Baseline on the untouched clone at 6603a06, MySQL 8.0.40, PHP 8.2.32:
    php -d memory_limit=1024M vendor/bin/phpunit
    OK, but some tests were skipped!
    Tests: 2499, Assertions: 15970, Skipped: 2.
    Time: 03:46.069, Memory: 143.00 MB
  Style: php vendor/bin/pint --test -> PASS, 711 files.
  Demo data: php artisan migrate:fresh --seed -> green, all seven seeders DONE (Team, User, Sprint, Company, Task,
    Ticket, Notification); a second `php artisan db:seed` writes nothing.
    Result: 9 teams, 14 users, 6 companies, 7 sprints, 58 tasks, 104 tickets, 2 clusters, 4 ticket comments,
    3 attachments (2 on a ticket, 1 on an internal comment), 10 notifications, 1 reminder, 0 share links.
    All ten ticket statuses present; 29 general tickets and 75 company tickets.

A BUG ON THE BASE COMMIT, FIXED HERE
  At 6603a06, `php artisan migrate:fresh --seed` fails: TicketSeeder and TaskSeeder call Event::fake(), which also
  disables the model observers, so TicketObserver never assigns tickets.reference and the insert dies with
  "Field 'reference' doesn't have a default value". The seeders now fake only the six notification events and the
  queue, so the observers run. This is a seeder change, which this phase owns; no application code was touched.

DEMO SHARE LINKS
  No seeder mints a client link. A link's token is stored as sha256(token) and cannot be recovered, so a seeded link
  could never be handed to anyone. The README says how to mint one from a ticket page (shown once).

WHAT I DID NOT DO
  - I could not run apply-phase8.ps1: this environment has no PowerShell. I verified the package by applying the same
    payload and the same deletions to a fresh clone by hand, then running composer install, migrate:fresh --seed,
    pint --test and the full suite there. The .ps1 is a port of exactly that, with the hash checks added.
  - The nine-flow smoke pass was done through the seeded data and the pages I captured, not by clicking every flow in
    a browser as a member of each team: the ticket page, the lists, the clusters, the companies, the reports and the
    public page were rendered and inspected, and the flows they show (handoff, pickup, return, customer update,
    resolution, recurrence, merge-able companies, share page) are the seeded rows.
  - The reports' PDF and XLSX exports were exercised by the suite, not by hand.
