# What the API cannot do

REST and MCP are meant to do what the admin interface does. This page lists what they offer **less**, on purpose or not yet. MCP tools
call the REST API, so MCP can never do more than REST.

## Gaps

| Area | Browser | REST | MCP | Gap |
|---|---|---|---|---|
| Changing many at once | yes | yes | yes | the bulk change: people, the registrations of an event, bookings, expense claims and supplier invoices |
| Group waitlist | yes | no | no | both |
| Confirmation of participation (PDF) | yes | no | no | both |
| Event image, uploading a document or receipt | yes | documents and receipts as files; no image | no uploads | MCP carries only JSON |
| Public forms | yes | part (read, accept, reject) | part | creating and changing a public form |
| Payments | yes | part (list, bank import, assign, book elsewhere, ignore) | part (bank import as CSV) | splitting one payment, using a credit |
| Invoice archive | yes | read only | read only | import |
| Expense claims, supplier invoices | yes | yes, no receipt or invoice files | yes | files |
| Accounting reports as files | yes | JSON, CSV, XLSX, PDF | tables only | files over MCP |
| Letters and labels | yes | yes | part | MCP: PDF only up to 8 MB |
| Mail accounts | yes | read, checks of direct delivery | read, checks | changing is deliberately interface only, with the sender and the DKIM key (administrators); `GET /mail-sender`, `POST /mail-sender/check` |
| Own notifications | yes | no | no | personal to the logged-in person |
| Webhooks | yes | yes | part (list, rename, events, switch, delete) | creating, address and secret are not for an assistant |
| API tokens, system status, backups, updates, saving the key | yes | no | no | deliberately interface only |
| Settings that delete data or redirect money, mail or logins | yes | read at most | no | [interface only](rest.md#settings-only-in-the-admin-interface) |
| Portal (own data, children, health form) | yes | no | no | the API is for administrative use only |

## Things to know

- A field the admin interface no longer has is refused with `422` and named as no longer supported (see [REST API](rest.md#basics)).
- A request with `PATCH /settings` for a setting that only the interface changes is refused completely (see [REST API](rest.md#settings-only-in-the-admin-interface)).

## Related topics

- [REST API](rest.md)
- [AI assistants (MCP)](ai-assistants.md)
