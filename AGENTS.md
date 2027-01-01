# Rules for AI agents and contributors

## Architecture
Route -> Form Request -> Controller -> Service -> Model.

## Naming
- Conventional Laravel names: `TicketController`, `TicketStatusController`, `AuthenticatedSessionController`, `PasswordController`, `TicketService`.
- Controller actions are resource actions (`index`, `create`, `store`, `show`, `edit`, `update`, `destroy`).
- Use `Route::resource` for resources and group routes by middleware in `routes/web.php`.

## Code
- Simple, readable Laravel written the usual way. No unnecessary abstractions, comments or constants.
- Use what the framework provides (middleware, casts, validation rules) before writing your own.
- Form Requests contain only `authorize()` and `rules()`.
- Controllers use constructor injection and never query or write models; Services do.
- Model traits live in `app/Models/Traits`.
- No factories, no extra folders, no files without a clear use.
- User-facing text goes in `lang/ar` and `lang/en`.
- A change in behaviour is stated, never silent.

## Git
- One branch, one issue and one pull request per feature.
- `main` changes only through a reviewed and approved pull request.
- Small commits with `feat:`, `fix:`, `refactor:`, `docs:`, `chore:` prefixes.

## Delivery
- Give complete files, never fragments with placeholders.
- Keep checks and commits in separate command blocks.
- Say what to try in the browser after each change.

## Safety
- Never commit `.env` or secrets.
- Never run `migrate:fresh` or `db:wipe`.
- Do not report a check as passing unless it was run.
