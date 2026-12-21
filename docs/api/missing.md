# What is missing

## What is missing at present

New functions come to the user interface first, so that development is faster. REST and MCP follow later; what they offer already keeps
working. REST and MCP always offer the same. Missing at present compared with the user interface:

- **Change several at once** (since 0.66): changing the cost centre or the account of bookings afterwards, with the note at the
  booking, and setting a property for several registrations, people, expense claims or supplier invoices at once. Single changes
  that existed before (`PATCH /participations/{number}`, people, expense claims) keep working one by one.
- **Reports of the balance sheet:** `GET /accounting/reports/balance`, `income` and `fixed_assets` answer also while *Fixed assets and
  deferrals* (`use_balance_sheet`) is off; on the page and in the report pack they appear only with it.

## Parity: interface, REST and MCP

Legend: yes / part / no / n/a (deliberately interface only). MCP tools call the REST API, so MCP can never do more
than REST; what REST offers and MCP deliberately does not (files, webhook secrets) is listed in the MCP section.

| Area | Browser | REST | MCP | Gap |
|---|---|---|---|---|
| People: search, read, create, change | yes | yes | yes | – |
| Contact data, the legal guardian | yes | yes | yes | – |
| Login of a person: status, emergency lock | yes | yes (lock with `logins:write`; lock and unlock: a token for AI assistants also needs approvals:decide) | yes (as REST) | – |
| Changing the legal guardian, address, emergency contacts | yes | yes (emergency contacts need health:read) | yes (as REST; a token for AI assistants only with "All data") | – |
| Duplicates: list, merge, dismiss | yes | yes | yes | – |
| Memberships of a person (assign type) | yes | yes | yes | – |
| Membership for the duration of an event (type per role, consent), member discount of a role | yes | yes | yes | – |
| Membership types | yes | yes | yes | – |
| Custom fields: fields, values, filter, automatic numbers | yes | yes | yes | – |
| Saving the key of the installation | yes | no | no | n/a: deliberately interface only (see [System](../installation/backup.md#why-not-in-the-rest-api-or-mcp)) |
| Roles: list, assign to a person | yes | yes (not the role administrator; a token for AI assistants also needs approvals:decide) | yes (as REST) | – |
| Newsletter: settings, subscribers, subscribe a person | yes | yes | yes | – |
| Groups, members | yes | yes | yes | – |
| Group waitlist | yes | no | no | both |
| Event series, event templates | yes | yes | yes | – |
| Organiser, right to create own events | yes | yes (a token is an administrator: any person) | yes | the switch of a role only in the interface, like all of its permissions |
| Recurring dates: repeat, change for several dates, new rule, single events | yes | yes | yes | – |
| Calendar feeds, list of dates for websites | yes | yes (addresses) | yes (as REST) | – |
| Events: basic data, roles | yes | yes | yes | – |
| Events: cancel, take place after all | yes | yes (`POST /events/{id}/cancel` with the deposits; `POST /events/{id}/reinstate`; a `PATCH /events/{id}` of the status to or from `cancelled` is refused) | yes (`cancel_event`, `reinstate_event`) | – |
| Events: seats of the bus | yes | yes | yes | – |
| Events: prices, instalments, documents | yes | yes (image in the interface) | part (documents: list, download and delete) | MCP: uploading documents |
| Registration, participants, bus | yes | yes | yes | – |
| Offers, reserve places, and priority on the waitlist | yes | yes (the reasons are only written, not read) | yes (as REST) | – |
| Groups, rooms, duties of an event | yes | yes | yes | – |
| Lists of an event (participants, attendance list, bus, kitchen …) | yes | yes (JSON and files; health lists need health:read) | yes (JSON and files; health lists as REST, a token for AI assistants only with "All data") | – |
| Confirmation of participation (PDF) | yes | no | no | REST |
| Forms: definition | yes | yes | yes | – |
| Forms: answers of a person | yes | yes | yes (confidential answers as REST, a token for AI assistants only with "All data") | – |
| Public forms and their submissions | yes | part (read, accept, reject) | part (as REST) | REST and MCP: creating and changing a public form |
| Invoices: list, read, PDF, record payment | yes | yes | yes | – |
| Invoices: issue, send, cancel/credit note, single invoice | yes | yes | yes | – |
| Reduced place | yes | yes (also needs `finance:write`) | yes (as REST) | – |
| Invoices to organisations of the address book (single invoice, its invoices and credits) | yes | yes | yes | – |
| Payments: list, bank import, assign | yes | part (list, bank import, assign) | part (as REST; bank import as CSV) | REST and MCP: split, use a credit |
| Refunds, credits | yes | yes | yes | – |
| Invoice archive | yes | yes (read; import in the interface) | yes (read) | – |
| Accounting: chart of accounts, cost centres, funds, fund transfers | yes | yes | yes | – |
| Accounting: periods, allocation keys, closing, reopening | yes | yes | yes | – |
| Accounting: bookings (type in, reverse), journal | yes | yes (receipt file as a download) | yes (receipt file up to 8 MB) | MCP: uploading a receipt |
| Accounting: bank and cash accounts, reports | yes | yes (JSON, CSV, XLSX, PDF) | yes (table) | n/a for MCP: files |
| Accounting: report pack, export for the tax adviser | yes | yes (JSON, PDF, CSV) | yes (tables) | n/a for MCP: files |
| Accounting: switches (use accounting, cost centres, funds), four-eyes principle of expense claims, retention of receipts and IBAN copies | yes | yes (`use_accounting` alone also with `finance:write`; four-eyes: a token for AI assistants also needs `approvals:decide`; retention periods read only) | yes (as REST: `update_settings`) | REST and MCP: retention periods (deliberately interface only, Q42) |
| Accounting: budgets (per cost centre and per account, taken over from the previous period), the period of a booked day | yes | yes | yes | – |
| Accounting: deposits (list, hold, book into the result) | yes | yes (book into the result: also `approvals:decide`) | yes (as REST) | – |
| Payments not assigned yet: book on another account, ignore | yes | yes (`POST /payments/{id}/book-elsewhere`, `POST /payments/{id}/ignore`) | yes (as REST) | – |
| Expense claims | yes | yes (no receipt files; SEPA file as text with `finance:sepa`) | yes (as REST, IBAN masked) | MCP: no files |
| Address book (organisations), supplier invoices | yes | yes (no invoice files; SEPA file as text with `finance:sepa`) | yes (as REST, IBAN masked) | REST and MCP: invoice file, changing the due date |
| Fixed assets, depreciation | yes | yes | yes | – |
| Outgoing payments of the bank statement: match, book, ignore, not on the statement | yes | yes | yes | – |
| Mail templates: read, preview, create, change | yes | yes | yes | – |
| Mail template versions, restore | yes | yes | yes | – |
| Mailings: create, change, delete, attach files, prepare, release | yes | yes | yes | – |
| Sent mails, undeliverable addresses | yes | yes | yes | – |
| Mails that wait for an approval: list, approve, discard | yes | yes (deciding also needs approvals:decide) | yes (as REST) | – |
| Letters for people without e-mail (To print), address labels | yes | yes (letters, PDF, mark as printed, labels as PDF; the PDF in the background with its own call to mark it) | part (list, mark as printed; the PDF in the background: start, status, continue, download up to 8 MB, mark as printed) | n/a for MCP: the files of `GET /letters/pdf` and `GET /labels` |
| Mail accounts, sender profiles | yes | part (sender profiles) | part (sender profiles) | n/a for accounts and passwords |
| Automations: read, change, preview, run, approvals | yes | yes | yes | – |
| Own automations: create, delete | yes | yes (approval settings: a token for AI assistants also needs approvals:decide) | yes (as REST) | – |
| Copy an event with its participants (with a preview), schedule of an event | yes | yes | yes | – |
| Import of people | yes | yes | yes | – |
| Statistics, dashboard figures | yes | yes | yes | – |
| Settings | yes | yes (expense_four_eyes: a token for AI assistants also needs approvals:decide; settings that delete something or redirect money or data only in the interface) | yes (as REST) | – |
| Audit log (with the categories and their filter) | yes | yes | yes | – |
| Consents, deletion requests, data export, anonymise | yes | yes (retention run in the interface) | yes (export with health data as REST; a token for AI assistants only with "All data") | – |
| Notifications (own subscriptions) | yes | n/a (interface only) | no | personal to the person who is logged in |
| Webhooks | yes | yes | part (list, rename, events, switch, delete) | n/a for MCP: creating, address and signing secret (deliberately not for an assistant) |
| API tokens, system status, backups, update, upgrade | yes | no | no | n/a (deliberately interface only) |
| Portal (own data, children, safety sheet) | yes | n/a | n/a | decided: the API is for administrative use only |
