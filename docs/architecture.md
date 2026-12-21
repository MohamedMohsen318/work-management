# Application architecture

How the code is organised, which layer owns which decision, and the names each layer uses.

This document records the agreed structure. It does not create anything: a path marked *pending Issue #N* arrives with that issue. The tables and columns live in `docs/schema.md`, which Issue #12 owns; this document does not repeat them.

## Layers

| Layer | Path | Owns | State |
| --- | --- | --- | --- |
| Routes | `routes/web.php` | The URL-to-action map, and nothing else. | present |
| Controllers | `app/Http/Controllers/` | Reading the request, calling one service method, returning a response. | present |
| Form requests | `app/Http/Requests/` | Validation rules, input normalisation and the guard for the submitted payload. | pending Issue #11 |
| Policies | `app/Policies/` | Whether this user may act on this record. | pending Issue #11 |
| Services | `app/Services/` | Business rules, transactions and the order of writes. | pending Issue #11 |
| Models | `app/Models/` | Table, relationships, casts and query scopes. | present |
| Views | `resources/views/` | Blade templates: markup and display logic only. | present |
| Translations | `lang/` | Every user-facing string, `ar` primary with `en` as the fallback. | pending Issue #11 |
| Migrations | `database/migrations/` | The schema, its keys and its indexes. | present |
| Factories | `database/factories/` | Model data for tests and seeders. | present |
| Seeders | `database/seeders/` | Development and demonstration data. | present |
| Tests | `tests/Feature/`, `tests/Unit/` | Behaviour by layer, and the schema guarantees. | pending Issue #6 |

## A request, end to end

1. `routes/web.php` maps the URL to one controller action and names the route `<resource>.<action>`.
2. The action type-hints a form request, so validation and normalisation run before the method body.
3. The action loads the record and authorises the ability against the model's policy.
4. The action calls one method on the service that owns the aggregate.
5. The service applies the rule inside a transaction and returns the result.
6. The action returns a redirect or a Blade view, with the result passed in.

A controller action holds no business rule, builds no query beyond the record it authorises, and formats nothing a view can format. It reads in one screen.

## One place for each rule

A business rule lives in exactly one place: a method on the service that owns the aggregate.

- "Overdue" is one method on the ticket service. The list filter, the badge, the report and the scheduled command all call it.
- The statuses a ticket may move to are one method on the same service.
- The rule is not repeated across a controller, a view, a model accessor and a query. When the rule changes, one method changes and every caller follows.
- A model keeps query scopes that filter stored columns. It does not decide an outcome; that is the service's.
- A Blade template shows a value. It does not compute a business outcome or compare statuses to decide what to display; it asks the service or the policy.
- A migration enforces what the database can enforce: a foreign key, a unique index, a null constraint. The service still validates, because a database error is not a message to the user.

## Naming

| Kind | Convention | Example |
| --- | --- | --- |
| Controller | `<Model>Controller` with resource methods | `TicketController@store` |
| Form request | `<Action><Model>Request` | `StoreTicketRequest`, `UpdateTicketRequest` |
| Policy | `<Model>Policy`, one method per ability | `TicketPolicy@update` |
| Service | `<Model>Service` | `TicketService` |
| Service for a concern that is not a model | `<Concern>Service` | `StatusPageTokenService` |
| Model | Singular PascalCase, plural table name | `Ticket`, table `tickets` |
| Migration | `create_<table>_table` or `<action>_<table>_table` | `create_tickets_table` |
| Factory | `<Model>Factory` | `TicketFactory` |
| Seeder | `<Model>Seeder` | `TicketSeeder` |
| View | `<resource>/<action>.blade.php` | `tickets/index.blade.php` |
| Translation key | `<resource>.<key>` | `tickets.status.overdue` |
| Route name | `<resource>.<action>` | `tickets.store` |
| Test | `<Behaviour>Test`, one behaviour per file | `tests/Feature/TicketCreationTest.php` |

## Roles

Every user holds exactly one role, stored in a single `role` column on `users`: `owner`, `manager` or `member`. The column arrives with Issue #11, defaults to `member`, and is cast on the model.

| Role | May |
| --- | --- |
| `owner` | Everything, including project settings, user management and destructive actions. |
| `manager` | Manage tickets, tasks, backlog and sprints; no user management and no project deletion. |
| `member` | Work the items assigned to them and comment; no structural changes. |

A column rather than a role table, because a user holds one role across the whole application, the set of roles is fixed at three, and every authorisation check reads the current user's role without a join. A table earns its place only when a user holds different roles in different projects, which the product does not ask for. If it ever does, it arrives as its own issue with a migration, not as a silent extension of this column.

Authorisation reads the column inside a policy. A controller, a route and a view never compare the role string themselves.

## Customer status page tokens

The customer status page is public and read-only, reached with a token instead of a sign-in. The token logic lives in one service, `app/Services/StatusPageTokenService.php`, arriving with the status page feature itself; the column it reads is added by Issue #12.

- The service generates the token: a random string, shown to the customer once.
- Only a hash of the token is stored, in the `tickets` column Issue #12 adds with its unique index. The plain token is never stored, logged or written to an activity record.
- Verification hashes the presented token and compares it in constant time, then resolves the ticket. The plain token is never used as a query value.
- Rotation and revocation are methods on the same service; a new token replaces the stored hash.
- The route stays thin: it resolves the token through the service, and the controller returns the read-only view. A revoked token answers with the same response as an unknown one, so the page does not confirm which tokens once existed.

## What does not belong

- No repository layer. Eloquent models and services are the data access.
- No helper function holding a business rule.
- No trait carrying behaviour shared between aggregates; share through a service or a value object.
- No query builder call in a Blade template.
- No `env()` call outside `config/`.
- No second copy of a rule in a test helper. A test asserts the rule through the service that owns it.
