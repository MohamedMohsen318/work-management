# Contributing

Thanks for taking the time to contribute. This repository is a work management system for small software teams, built with Laravel 12, Blade and MySQL. It is pre-application: today it holds documentation and repository configuration, and the application is being built phase by phase.

Read [AGENTS.md](AGENTS.md) before your first change. It carries the rules for automated assistants and the full list of quality gates.

## Before you start

- Open an issue first, or comment on an existing one, so the work is agreed before code is written.
- Keep one issue per pull request. If you find unrelated work on the way, open a separate issue.
- Do not report security problems in an issue. Read [SECURITY.md](SECURITY.md).

## Workflow: issue, branch, pull request

1. Pick an open issue and confirm it is not already assigned.
2. Create a branch from the current `main`:
   ```bash
   git switch main
   git pull
   git switch -c docs/short-slug
   ```
   Name the branch `type/short-slug`, where `type` matches the commit type you will use: `docs`, `feat`, `fix`, `chore`, `refactor`, `test`, `ci`.
3. Make the change in small commits that each build on the last.
4. Push the branch:
   ```bash
   git push -u origin docs/short-slug
   ```
5. Open a pull request against `main` and fill in all six sections of the template: `What changed`, `Why`, `How I tested it`, `Gate output`, `Screenshots`, `Notes for the reviewer`. Reference the issue in `Why` with `Closes #<number>`.
6. Answer review comments on the branch. Do not force-push over a review that is in progress.
7. The owner merges. A contributor does not merge their own pull request.

## Commit messages

Conventional Commits, in the form `type(scope): summary`.

```
feat(tickets): add status filter to the ticket index
fix(sprints): keep a moved task out of a closed sprint
docs: describe the security reporting route
```

- `type` is one of `feat`, `fix`, `docs`, `style`, `refactor`, `test`, `chore`, `ci`, `build`, `perf`, `revert`.
- `scope` is optional and names the area: `tickets`, `tasks`, `sprints`, `reports`, `auth`, `docs`.
- The summary is imperative, lower case, and under 72 characters, with no full stop.
- A body explains why the change was needed, not what the diff shows.
- A breaking change is marked with `!` after the type or scope, and explained in the footer.

Tool names and person names never appear in a commit message, a branch name or a pull request. No co-author trailers, no attribution lines.

## Quality gates

Run each gate as its own command and paste its real output into `Gate output`. Do not chain commands with `&&`, and do not report a gate you did not run.

### Documentation gates

These apply today, to documentation and repository configuration changes.

Trailing whitespace and conflict markers:
```bash
git diff --check
```

Line endings. Every working-tree value must read `lf`:
```bash
git ls-files --eol
```

Section count for the assistant instructions, expected 8 or more:
```bash
grep -c '^## ' AGENTS.md
```

Internal links. No checker is installed yet: open each relative link target and confirm the path exists.

YAML under `.github/`. No validator is installed yet: paste the file into the GitHub form editor preview and confirm the form renders.

### Application gates

None of these runs today. The repository has no `composer.json`, no application code and no test suite; each gate becomes mandatory the day the file it needs is committed.

Install PHP dependencies:
```bash
composer install
```

Code style:
```bash
vendor/bin/pint --test
```

Static analysis:
```bash
vendor/bin/phpstan analyse --no-progress
```

Test suite:
```bash
php artisan test
```

Dependency advisories:
```bash
composer audit
```

### Documentation-only changes

A documentation-only change does not require the application gates. Do not scaffold the application, install a toolchain or invent a test run to satisfy them. Run the documentation gates, and say in `How I tested it` which ones you ran.

A gate that cannot run because its tool or file does not exist yet is reported as `not available: <reason>`. It is never reported as `passed` and never left out.

## Commenting rules

Four rules, the same in [AGENTS.md](AGENTS.md):

1. A comment explains why the code is this way, not what the line does.
2. No commented-out code. Delete it; version control keeps the history.
3. No docblock that only repeats the signature.
4. No assistant, AI service, product or person names in comments.

## Versioning

The project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html): `MAJOR.MINOR.PATCH`.

- `MAJOR` for a change that breaks an existing interface or an existing database contract.
- `MINOR` for a feature added in a backward-compatible way.
- `PATCH` for a backward-compatible fix.

No version has been released yet. Tags are created by the owner, from `main`, once a phase is complete.

## Changelog

The project follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Every user-visible change gets a line under `[Unreleased]` in [CHANGELOG.md](CHANGELOG.md), in one of the sections `Added`, `Changed`, `Deprecated`, `Removed`, `Fixed` or `Security`. Write the line for the person reading the release, not for the person reading the diff. Do not invent a version number or a date; both are added when a release is cut.

## Code of conduct

Participation is covered by [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md). Reports are handled privately.
