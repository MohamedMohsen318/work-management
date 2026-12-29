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

## Status changes

```mermaid
stateDiagram-v2
    [*] --> open
    open --> in_progress: start
    open --> closed: close
    in_progress --> resolved: resolve
    in_progress --> open: return to open
    in_progress --> closed: close
    resolved --> in_progress: reject
    resolved --> closed: close
    closed --> open: reopen
```

## Not covered yet
- No automated tests for numbering, retries or pages.
- No permissions: any signed-in user can see, edit and move every ticket.
- The close and reopen reason is validated but not saved (no activity log yet).
- No comments or attachments.

Built with AI assistance, following `AGENTS.md`.
