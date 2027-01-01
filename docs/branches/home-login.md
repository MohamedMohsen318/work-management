# Branch: feat/home-login

## Added
- Project skeleton restored from `c04da9e`.
- Login and logout; login is limited with the `throttle` middleware.
- Home page and profile page (details and password).
- Arabic and English text.

## Request flow

```mermaid
sequenceDiagram
    Browser->>Route: POST /login
    Route->>LoginRequest: validate
    Controller->>AuthService: login(credentials)
    Controller->>Browser: redirect to Home
```

## Not covered yet
- No automated tests for login or profile.
- No public registration and no roles.
- Tickets (branch `feat/tickets`).

Built with AI assistance, following `AGENTS.md`.
