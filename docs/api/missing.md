# What the API cannot do

New functions come to the admin interface first; REST and MCP follow later, and at the moment they are not being extended. This page
lists what the interfaces offer **less** than the admin interface. MCP tools call the REST API, so MCP can never do more than REST.

## Gaps

| Area | Browser | REST | MCP | Gap |
|---|---|---|---|---|
| Changing many at once (cost centre or account of bookings afterwards, a property for several registrations, people, claims or supplier invoices) | yes | one by one | one by one | the bulk change |
| Group waitlist | yes | no | no | both |
| Confirmation of participation (PDF) | yes | no | no | both |
| Event image, uploading a document or receipt | yes | documents and receipts as files; no image | no uploads | MCP carries only JSON |
| Public forms | yes | part (read, accept, reject) | part | creating and changing a public form |
| Payments | yes | part (list, bank import, assign, book elsewhere, ignore) | part (bank import as CSV) | splitting one payment, using a credit |
| Invoice archive | yes | read only | read only | import |
| Expense claims, supplier invoices | yes | yes, no receipt or invoice files | yes | files; changing the due date of a supplier invoice |
| Accounting reports as files | yes | JSON, CSV, XLSX, PDF | tables only | files over MCP |
| Letters and labels | yes | yes | part | MCP: PDF only up to 8 MB |
| Mail accounts | yes | no | no | deliberately interface only, with the sender (administrators); `GET /mail-sender` reads who sends |
| Own notifications | yes | no | no | personal to the logged-in person |
| Webhooks | yes | yes | part (list, rename, events, switch, delete) | creating, address and secret are not for an assistant |
| API tokens, system status, backups, updates, saving the key | yes | no | no | deliberately interface only |
| Settings that delete data or redirect money, mail or logins | yes | read at most | no | [interface only](rest.md#settings-only-in-the-admin-interface) |
| Portal (own data, children, safety sheet) | yes | no | no | the API is for administrative use only |

## Things to know

- The balance sheet reports `balance`, `income` and `fixed_assets` (`GET /accounting/reports/{report}`) answer even while *Fixed assets and
  deferrals* is off; the interface shows them only with it.
- Interface options that were removed in December 2026 may still exist in the API, for example `per_supplier` of
  `POST /accounting/supplier-invoices/pay`. They are not documented further and may be removed.
- A request with `PATCH /settings` for a setting that only the interface changes is refused completely (see [REST API](rest.md#settings-only-in-the-admin-interface)).

## Related topics

- [REST API](rest.md)
- [AI assistants (MCP)](ai-assistants.md)
