# Branch: feat/tickets

## Added
- Ticket, category and counter models with migrations and factories.
- Unique ticket numbering inside a database transaction.
- Create, list and detail pages; ticket counts on the home page.

## Creating a ticket

```mermaid
sequenceDiagram
    Browser->>TicketController: POST /tickets
    TicketController->>TicketService: create(user, validated data)
    TicketService->>Database: lock counter row, take next number
    TicketService->>Database: insert ticket (same transaction)
    TicketController->>Browser: redirect to the ticket page
```

If the number is already taken, the counter is synced and creation is retried (3 attempts).

## Not covered yet
- No automated tests for numbering, retries or pages.
- No edit or status change, no permissions: any signed-in user sees every ticket.
- No comments or attachments.

Built with AI assistance, following `AGENTS.md`.
