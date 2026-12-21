# AGENTS.md

Work management for small software teams: tickets, tasks, backlog, sprints, reports and a customer status page.
Stack: Laravel 12, Blade templates and MySQL.
State: pre-application. The repository holds documentation and repository configuration only; no application code exists yet.

## 1. Who this is for

Instructions for any AI coding assistant, agent or editor integration working in this repository. They are tool-neutral: the same rules apply to every assistant. Where a rule depends on something that does not exist yet, it is marked **planned** and takes effect the day that thing is committed.

Read this file, `CONTRIBUTING.md` and `SECURITY.md` before the first change in a session.

## 2. Repository state

| Item | State |
| --- | --- |
| Laravel application scaffold | present |
| `composer.json`, `package.json` | present |
| Local setup instructions | present |
| `.env.example` final template | present |
| CI workflow | planned |
| Test suite and PHPUnit setup | present |
| PHPUnit configuration and automated tests | present |
| Dedicated MySQL test database | present |
| `LICENSE` | planned |
| Releases | none; the project is pre-release |

Present today: `README.md`, `AGENTS.md`, `CONTRIBUTING.md`, `SECURITY.md`, `CODE_OF_CONDUCT.md`, `CHANGELOG.md`, `.editorconfig`, `.gitattributes`, and the templates under `.github/`.

## 3. Setup and run commands (planned)

The State column says which commands run today. A command stays planned until the file it needs is committed: the front-end commands wait for their dependencies, and the database commands need a MySQL server on the developer's machine.

| Purpose | Command | State |
| --- | --- | --- |
| Install PHP dependencies | `composer install` | planned |
| Create the local environment file | `cp .env.example .env` | available |
| Generate the application key | `php artisan key:generate` | planned |
| Run database migrations | `php artisan migrate` | planned |
| Start the local server | `php artisan serve` | planned |
| Install front-end dependencies | `npm ci` | planned |
| Build front-end assets | `npm run build` | planned |

Test database: `work_management_test`. Development database: `work_management`, both on MySQL at `127.0.0.1:3306`. The suite runs against `work_management_test` and never against the development database; the PHPUnit configuration pins that connection (Issue #6), and `config/database.php` defaults to `mysql`. Each database is created once on the developer's machine; the test run drops and recreates its own tables.

## 4. Quality gates

Every gate is its own command. Never chain gates into one line, never run them behind `&&`, and never report a gate you did not run.

### 4.1 Gates that apply today

These apply to documentation and repository configuration changes.

Trailing whitespace and conflict markers:
```bash
git diff --check
```

Line endings. Every working-tree value must read `lf`:
```bash
git ls-files --eol
```

Section count for this file, expected 8 or more:
```bash
grep -c '^## ' AGENTS.md
```

Internal Markdown links. No checker is installed yet, so open each relative link target by hand and confirm the path exists. An automated checker is planned.

YAML under `.github/`. No validator is installed yet, so paste the file into the GitHub form editor preview and confirm the form renders. Automated validation is planned.

Names check. Search `AGENTS.md`, `CONTRIBUTING.md` and `.github/` for assistant, AI service, product and person names; the expected result is no matches. The list of names is kept outside this repository so that the check does not reintroduce them.

### 4.2 Application gates

The gates below say which of them run today. The rest become mandatory with the issue that installs each one.

Code style (planned):
```bash
vendor/bin/pint --test
```

Static analysis (available):
```bash
vendor/bin/phpstan analyse --no-progress
```

Level 5 over `app/` and `config/`. No baseline file.

Test suite (available):
```bash
php artisan test
```

Dependency advisories (planned):
```bash
composer audit
```

## 5. How to verify, and what to report

Run each gate as its own command and paste its real output into the pull request section named `Gate output`. Quote the command and its exit status; do not summarise a failure as a warning.

If a gate cannot run because its tool, file or service does not exist yet, write `not available: <reason>` in `Gate output`. Never write `passed`, never leave the line out, and never describe a planned gate as working.

A documentation-only change does not require the application gates. Do not install a toolchain, scaffold the application or invent a test run to satisfy them. Say in `How I tested it` which documentation gates you ran.

## 6. Folder structure and responsibilities

Current structure:

| Path | Responsibility |
| --- | --- |
| `/` | Project documents: `README.md`, `AGENTS.md`, `CONTRIBUTING.md`, `SECURITY.md`, `CODE_OF_CONDUCT.md`, `CHANGELOG.md` |
| `/` | Repository configuration: `.editorconfig`, `.gitattributes` |
| `.github/ISSUE_TEMPLATE/` | Issue forms and the blank-issue configuration |
| `.github/` | Pull request template |

The following paths are part of the Laravel 12 application scaffold. The owner's code-style guide is authoritative for anything beyond it.

| Path | Responsibility |
| --- | --- |
| `app/` | Application code: controllers, requests, policies, services, models |
| `routes/` | Route definitions |
| `resources/views/` | Blade templates |
| `database/migrations/` | Schema migrations |
| `database/seeders/` | Seed data |
| `config/` | Configuration files |
| `public/` | Web root |

## 7. Coding rules

- One concern per class. Controllers stay thin; business logic lives in services.
- A business rule lives in exactly one place. If a rule such as "overdue" or "work" changes, it changes once.
- Validation belongs in form requests, authorization in policies.
- User-facing text goes through translation files, never hard-coded in a view.
- No secrets, tokens, connection strings or `.env` contents in the repository, in fixtures, in tests or in comments.
- Tests are never modified to make them pass. Fix the code, or report the test as wrong with the reason and let the owner decide.
- The PHPStan level is never lowered and no baseline file is added. If a new error appears, fix it or ask.
- Every new dependency is explained in the pull request: what it does, why the existing stack cannot do it, and what it costs to maintain.
- Commenting rules, identical to `CONTRIBUTING.md`:
  1. A comment explains why the code is this way, not what the line does.
  2. No commented-out code. Delete it; version control keeps the history.
  3. No docblock that only repeats the signature.
  4. No assistant, AI service, product or person names in comments.

## 8. Git workflow and restrictions

Workflow: issue, then branch, then pull request, then merge. One issue per pull request. Branch names use `type/short-slug`, for example `docs/community-files`. Commit messages follow Conventional Commits. The pull request body uses the six sections from `.github/pull_request_template.md`, word for word: `What changed`, `Why`, `How I tested it`, `Gate output`, `Screenshots`, `Notes for the reviewer`.

Restrictions:

- Nothing is committed, pushed, tagged or merged without the owner's explicit approval. An approval covers the exact step described; the next step needs its own approval.
- Never force-push a shared branch and never rewrite `main`.
- Never commit `vendor/`, `node_modules/`, `.env`, build output, logs, database dumps or editor folders.
- Tool names and person names never appear in commit messages, branch names, pull request titles or pull request bodies. Write "the assistant", or write nothing.
- No co-author trailers, no "generated by" lines, no assistant attribution of any kind.
- Never amend or rebase a branch that already has an approved review without asking first.

## 9. When you are unsure

Ask one specific question and stop. Name the file, the choice and the default you propose, for example: "In `app/Services/TicketService.php`, should the retry count live in `config/` or in the class? I propose `config/`, default 3." Do not implement both options while waiting, and do not choose silently and mention it afterwards.

## 10. Definition of done

A change is done when all of the following hold:

- Every acceptance criterion in the issue is met and checked off in the pull request.
- Every gate that applies has been run, and its command and real output are in `Gate output`.
- Every gate that does not apply is marked `not available: <reason>`.
- Documentation affected by the change is updated: `README.md` if the change is visible, `CHANGELOG.md` under `[Unreleased]`, and this file if a rule, command or path changed.
- No test was weakened, the PHPStan level was not lowered, no baseline was added, and no dependency was added without an explanation in the pull request.
- No tool, product or person name appears in the commit, the pull request, the comments or the issue.
- The owner has approved the merge, and the pull request is merged into `main`.
