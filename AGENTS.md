# Rules for AI agents and contributors

## Architecture
Route -> Form Request -> Controller -> Service (when there is business logic) -> Model.

## Code
- Simple, readable Laravel. No unnecessary abstractions or comments.
- Validation lives in Form Requests. Controllers stay thin and use constructor injection.
- User-facing text goes in `lang/ar` and `lang/en`.

## Git
- One branch, one issue and one pull request per feature.
- `main` changes only through a reviewed pull request.
- Small commits with `feat:`, `fix:`, `docs:`, `chore:` prefixes.

## Safety
- Never commit `.env` or secrets.
- Never run `migrate:fresh` or `db:wipe`.
- Do not report a check as passing unless it was run.
