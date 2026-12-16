## What and why

<!-- One or two sentences. Link the issue. -->

## Area

- [ ] Tickets
- [ ] Tasks / Backlog
- [ ] Sprints
- [ ] Reports / Export
- [ ] Notifications
- [ ] Auth / roles / policies
- [ ] Docs only

## Checklist

- [ ] `php vendor/bin/phpunit` run on `mohsen_test`; result: <!-- paste what you saw -->
- [ ] `composer lint` is clean
- [ ] New or changed behaviour has tests
- [ ] Lists and counts go through `visibleTo`; out-of-scope records return 404, forbidden actions 403
- [ ] No `{!! !!}`, no `Gate::before`, no edited migration
- [ ] Strings added in `lang/ar` and `lang/en`; RTL checked
- [ ] Docs updated (`README.md`, `docs/architecture.md`, `docs/database.md`, `docs/status.md`) if behaviour or schema changed

## Not verified

<!-- What you could not run or check. -->
