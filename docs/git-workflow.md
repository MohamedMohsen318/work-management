# Git workflow

The project is a Git repository pushed to a **private GitHub repository**, branch **`main`** (stated by the project owner). The repository address is not written in the code or in the docs; use the one the project owner gave you. The commands below use the remote name `origin`, which is Git's default: check it with `git remote -v` first (**⚠ Needs confirmation** if your remote has another name).

Arabic copy: [git-workflow.ar.md](git-workflow.ar.md). Nothing here was run by the documentation area; the commands are standard Git.

## 1. Once per machine

```powershell
git config --global user.name "Your Name"
git config --global user.email "you@example.com"
git clone <repository-address> work-management
cd work-management
```

Then follow section 13 of the [operations guide](operations-guide.md) to get the application running.

`.gitattributes` sets `* text=auto eol=lf`, so files are stored with LF endings. On Windows, a warning such as "LF will be replaced by CRLF" is expected and harmless.

## 2. Save and push a change

Run from the project root, in this order:

```powershell
git pull --rebase origin main        # start from the latest main
# ... do your work ...
git status                           # what changed
git diff                             # read your own changes
git add <file-1> <file-2>            # name the files; do not use "git add ."
git diff --staged --name-only        # must list only files of YOUR area
git commit -m "<area>: <what changed and why>"
git pull --rebase origin main        # pick up what others pushed meanwhile
php vendor\bin\phpunit               # the suite must stay green
git push origin main
```

Why these choices:

- **Name the files in `git add`.** Each person owns one area and nobody edits another's files. `git add .` also picks up leftovers that must not be committed (section 5).
- **Check `git diff --staged --name-only` before committing.** It must not list `routes/web.php`, `bootstrap/app.php`, `app/Providers/AppServiceProvider.php` or the shared `lang/` files, which are off limits to everyone but the supervisor.
- **Pull again right before pushing**, then run the tests, so you do not push something that breaks on top of other people's work.
- The message format `<area>: <what and why>` (for example `docs: sync README with the export routes`) is a suggestion, not a team rule (**⚠ Needs confirmation**).

## 3. If the push is rejected

Someone pushed first. Do not force-push to `main`.

```powershell
git pull --rebase origin main
# on a conflict: edit the files, then
git add <resolved-file>
git rebase --continue
php vendor\bin\phpunit
git push origin main
```

To abandon a rebase that went wrong: `git rebase --abort`.

## 4. After a PowerShell edit script

Edit scripts (`apply-<item>.ps1`) change existing files. Run it with `-DryRun` first, then for real, then read `git diff` and commit only the files the script changed. The scripts, the delivery zips and the `DELIVERY-*.md` notes are delivery material, not application code; whether they belong in the repository is a team decision (**⚠ Needs confirmation**). Today they sit in the project root.

## 5. Never commit

| What | Why |
|---|---|
| `.env` | secrets; it is in `.gitignore` |
| `vendor/`, `node_modules/` | rebuilt by `composer install` and `npm ci`; both are in `.gitignore` |
| `*.bak`, `_bak/`, `_reference/` | leftovers that must be removed before publishing ([publishing checklist](publishing-checklist.md)) |
| `storage/logs/*.log`, `.idea/`, `storage/framework/cache/mpdf/` | machine-local files |

`.gitignore` ignores `/vendor`, `/node_modules`, `/.env`, `/.phpunit.result.cache`, `*.zip`, `apply-*.ps1`, `DELIVERY-*.md`, `suite*.log`, `/_bak`, `/_reference` and a few more (two entries are duplicated: see [repo-cleanup.md](repo-cleanup.md)). `*.bak` files and `backup-*` folders are **not** ignored, so leave them out of `git add`. Check what Git sees with `git status` and, to confirm a file is not tracked, `git ls-files .env` (it prints nothing).

## 6. Undo and inspect

```powershell
git restore <file>                   # throw away your uncommitted change to a file
git restore --staged <file>          # unstage a file, keep the change
git log --oneline -n 10              # last ten commits
git show <commit>                    # what a commit changed
git revert <commit>                  # undo a pushed commit with a new commit
```

## 7. Empty folders

Git does not store empty folders. A fresh clone may therefore lack `storage/framework/views` and the test suite then stops with *Please provide a valid cache path*. The fix is in section 13 of the operations guide and in "Tests" in the [README](../README.md).
