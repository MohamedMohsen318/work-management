# Rules for AI agents and contributors

## Architecture
Route -> Form Request -> Controller -> Service -> Model.

## Code
- Simple, readable Laravel. No unnecessary abstractions or comments.
- Form Requests contain only `authorize()` and `rules()`.
- Controllers use constructor injection and never query or write models; Services do.
- Model traits live in `app/Models/Traits`.
- No factories, no extra folders, no files without a clear use.
- User-facing text goes in `lang/ar` and `lang/en`.

## Git
- One branch, one issue and one pull request per feature.
- `main` changes only through a reviewed pull request.
- Small commits with `feat:`, `fix:`, `docs:`, `chore:` prefixes.

## Safety
- Never commit `.env` or secrets.
- Never run `migrate:fresh` or `db:wipe`.
- Do not report a check as passing unless it was run.
