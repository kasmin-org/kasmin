# API tokens and permissions

## API tokens

*Administration → API tokens* (administrators): **Create token**, choose a name, the scopes and an expiry. The token
(`kas_…`) is shown **once** – copy it into the other system. Revoke tokens you no longer need; the list shows when
each token was last used. Every write via the API is recorded in the audit log with the token as actor.

| Scope | Allows |
|---|---|
| `people:read` / `people:write` | read / create and change people, contact data, the legal guardian, memberships, groups, membership types and the values of custom fields; read roles; list / merge duplicates; read / decide public submissions; address labels as PDF (labels of the letters also need `mail:read` or `finance:read`) |
| `events:read` / `events:write` | read events, participants, documents, templates, recurring dates, the addresses of the calendar feeds, lists, groups and rooms, statistics and the dashboard / create and change events (incl. prices and payment plan, cancelling), series, templates, recurring dates and documents, register, change participations, offer places, groups and rooms |
| `finance:read` / `finance:write` | read invoices (incl. PDF), payments, refunds, the invoice archive, expense claims, the organisations of the address book, the letters about invoices and to organisations (incl. PDF); read the accounting (accounts, cost centres, funds, periods, budgets, bookings, reports, deposits, supplier invoices, fixed assets, outgoing payments of the bank statement) / write single invoices (also to an organisation), issue, send and cancel invoices, record and assign payments, book a payment on another account, settle refunds, enter, approve, reject and pay out expense claims, create, change and delete organisations of the address book, mark those letters as printed; book and reverse, close and reopen periods, plan budgets, change the chart of accounts, cost centres, funds and allocation keys, hold deposits and book them into the result, enter, pay and cancel supplier invoices, register, dispose of and delete fixed assets, match and book the outgoing payments of the bank statement. Releasing money (approving and paying out expense claims, paying supplier invoices, also by booking an outgoing line as their payment) also needs `approvals:decide`, as does booking deposits into the result, marking a refund as done and booking money paid too much |
| `finance:sepa` | SEPA files (pain.001) of payouts of expense claims and of supplier payments, in `sepa_xml`. Without it the payout is only recorded. Give it only to tokens a person controls |
| `mail:read` / `mail:write` | read mail templates and their versions, mailings, the mail log, undeliverable addresses, sender profiles and the letters to print (incl. PDF) / change and restore templates, create, prepare and release mailings, mark letters as printed |
| `automations:read` | read automations and runs, dry runs |
| `automations:write` | change automations: active, mode, trigger, settings, approvers. It can switch an approval off – give it only to tokens a person controls. A token for AI assistants also needs `approvals:decide` for changes to an approval (REST and MCP) |
| `automations:run` | start runs – **as approval requests** (the approvers decide) |
| `approvals:decide` | decide approvals (and start runs directly); release money with `finance:write` and book deposits into the result; the special rights of a token for AI assistants (see [Parity](#parity-of-rest-and-mcp-special-rights)). Give it only to tokens a person controls |
| `import:write` | import people, roll imports back |
| `audit:read` | read the audit log, consents and deletion requests; with `people:read` export the data of a person |
| `health:read` | only with the switch **Health data** of the token: confidential values of forms, e.g. the safety sheet, and the confidential lists of an event (separate on purpose; every read is logged); with `people:read` the emergency contacts of a person; the values of custom fields of the area *Health data* (`health:write` to change them) |
| `health:write` | only with the switch **Health data**: change confidential values; the legal guardians have to confirm them in the portal; with `people:write` the emergency contacts of a person |
| `settings:write` | read and change settings – not the [settings of the admin interface only](rest.md#settings-only-in-the-admin-interface) (bank data, retention periods …); change sender profiles; webhooks; create, change and delete custom fields |
| `roles:write` | give and take roles – never the role administrator. Give it only to tokens a person controls |
| `privacy:write` | anonymise people (cannot be undone). Give it only to tokens a person controls |
| `logins:write` | lock the login of a person and lift the lock (emergency action). A token for AI assistants also needs `approvals:decide` (REST and MCP). Give it only to tokens a person controls |

The letters (`GET /letters`, `GET /letters/pdf`, `POST /letters/printed`, the PDFs in the background `/letters/jobs`) need
`mail:*` or `finance:*`; with `finance:*` alone only the letters about invoices and to organisations. Via MCP (`list_letters`,
`mark_letters_printed`, `start_letters_pdf` …) the same.

Rate limit: 120 requests per minute per token.

<a id="choosing-the-scopes-the-grid-by-area-since-package-02e"></a>

### Choosing the scopes: the grid by area

The dialog shows the scopes as a grid – areas in rows, **Read / Write / Admin** in columns. Every scope sits in exactly one
cell (a test makes sure that a new scope cannot be left out):

| Area | Read | Write | Admin |
|---|---|---|---|
| Global / everything | every *Read* below | every *Write* below | every *Admin* below |
| People | `people:read` | `people:write`, `import:write` | `logins:write`, `privacy:write` |
| Events | `events:read` | `events:write` | – |
| Health data | `health:read` ⚠ | `health:write` ⚠ | – |
| Communication | `mail:read` | `mail:write` | – |
| Accounting | `finance:read` | `finance:write` | `finance:sepa` ⚠ |
| Automations | `automations:read` | `automations:write`, `automations:run` | `approvals:decide` |
| Administration | `audit:read` | – | `settings:write`, `roles:write` |

Rules of the ticks – each tick sets or removes exactly these scopes at once:

- **Writing ticks reading, admin ticks reading and writing** of the same area. Unticking *Read* removes *Write* and *Admin* of
  the area; unticking *Write* removes *Admin*.
- **The box in front of an area** ticks or unticks the whole area. It shows a dash (partly set) when only some of its scopes
  are ticked; so do the column boxes.
- **Show single permissions** under an area lists its scopes with what they allow; each can be ticked on its own (a single
  write or admin scope ticks the reading of its area as well).
- **Global / everything** sets a column in every area **except health data and SEPA files** (⚠): `health:read`,
  `health:write` and `finance:sepa` are only ticked on their own, in their row, which shows a warning. Unticking a global
  column removes it everywhere except in health data.
- The box of the area *Accounting* sets reading and writing, never `finance:sepa`; the box of *Health data* is
  the deliberate choice of exactly these two scopes.

**Presets** above the grid fill in the ticks (change them afterwards as needed); none contains health data or SEPA files:

| Preset | Scopes | MCP switch |
|---|---|---|
| *Read only* | `people:read`, `events:read`, `finance:read`, `mail:read`, `automations:read`, `audit:read` | off |
| *Website (public dates and forms)* | `events:read` – public dates and forms work [without a token](rest.md#public-events-and-forms); the token adds e.g. the internal events | off |
| *AI assistant* | `people:read`, `events:read`, `finance:read`, `mail:read`, `automations:read`, `automations:run` (runs only as approval requests) | on |

Below the grid a **summary in plain words** follows every tick, e.g. for *People: Write* and *Accounting: Write*:

```text
This token may:
• People: read, create and change, import
• Accounting: read, book, issue invoices, record payments
It may not see any health data.
It may not make SEPA files.
It may not be used by AI assistants (MCP).
```

The token stores the single scopes as before; the REST API and `GET /me` are unchanged. When the token is created, Kasmin
adds the reading of every area with a write or admin scope (e.g. `finance:sepa` alone is stored as `finance:read`,
`finance:sepa`).

### Switches of a token

Besides the scopes, a token has three switches. They belong to the token and count on every way it is used (REST and MCP
alike):

- **May be used by AI assistants (MCP)** – the token may call the MCP endpoint. Such a token is a *token for AI assistants*
  everywhere: while *Global settings → AI assistants → AI processing allowed* is "None" it is refused (403) in the REST API as
  well; it needs `approvals:decide` for the [special rights](#parity-of-rest-and-mcp-special-rights); it never creates
  webhooks and never sees the reason of a login lock.
- **Health data** – only with this switch do the scopes `health:read` and `health:write` count. The dialog has no box of its own for it: the switch is on exactly when health data are ticked in the grid. For a token for AI
  assistants, also only while "AI processing allowed" is "All data". The list of tokens shows the switch in its own column.
- **Send mails only after approval** – mails and letters that a request with the token sets off wait under *Communication → Mails to
  approve* until a human has read them ([Mail](../communication/mail.md#mails-that-an-ai-assistant-sets-off)). On by default for a token of AI
  assistants, off for the others; it can be changed later in the list of tokens. The answer then says so:
  `"mails_held": 1, "mails_held_note": "1 mail waits for an approval in Kasmin …"`. With `approvals:decide` a token can approve
  mails itself – leave the scope out if a human shall always decide.

```
         health:read / health:write in the scopes?
                     │ no ──────────────────────────► no health data
                     ▼ yes
         switch "Health data" on?
                     │ no ──────────────────────────► no health data
                     ▼ yes
         switch "May be used by AI assistants" on?
          │ no                      │ yes
          ▼                         ▼
   health data        "AI processing allowed" = "All data"?
                              │ yes              │ no
                              ▼                  ▼
                         health data       no health data
```

Scopes and switches are chosen when the token is created; to change them, create a new token and revoke the old one.
`GET /me` (MCP `whoami`) shows `scopes`, `mcp` and `health_data`.

## Parity of REST and MCP: special rights

A token decides the same on both ways: every check sits in the REST API and depends on the **token** – its
scopes and its switches –, never on whether the request came through MCP. An MCP tool only passes the call on:

```
 AI assistant ──tools/call──► MCP endpoint /mcp ──► tool (passes the call on, checks nothing)
                                                       │ same token, marked "mcp" for the audit log
 integration ─────────────────────────────────────────► REST API /api/v1 ──► checks: scopes, switches of the token
                                                                              │
                                                       same answer: 200 / 403 / 422 … with the same message
```

The tool turns a refusal into an error with the status and the answer, e.g. `HTTP 403: {"message":"A token for AI assistants
needs the scope approvals:decide to give or take roles."}` – the same message the REST API gives to the same token. The
way only shows in the audit log (actor type `mcp` or `api`). A test (`tests/Feature/Api/RestMcpParityTest.php`) calls
every tool via MCP, sends the REST request the tool made again directly with the same token, and compares status and reason
– new tools are part of it without a change. It also reads every file of the application: only the audit log may ask how a
request came in, and a tool contains no check of its own.

What needs more than the scope of the area:

| Action | Scopes for every token | In addition for a token for AI assistants |
|---|---|---|
| Approve an expense claim, pay out expense claims, pay supplier invoices (also by booking an outgoing line of the bank statement as their payment) | `finance:write` **and** `approvals:decide` | – |
| Take back the approval of an expense claim (`cancel_expense_claim_approval`), cancel a cash payout (`cancel_cash_payout`) – the same rule as approving and paying out | `finance:write` **and** `approvals:decide` | – |
| Pay out expense claims already transferred or in cash (`way` `transferred` / `cash`; without `finance:sepa` and without `way` a payout from a bank account is recorded as already transferred) | `finance:write` **and** `approvals:decide` | – |
| SEPA file (`sepa_xml`) of a payout or supplier payment (`way` `sepa`, `sepa` true) | `finance:write`, `approvals:decide` **and** `finance:sepa` (`403` without it) | – |
| Book back a payout that came back, ignore an incoming payment – they release no money | `finance:write` | – |
| Mark a refund as done (`POST /refunds/{id}/done`, `mark_refund_done`, or an outgoing line booked as `refund`), book money paid too much (an outgoing line booked as `overpaid`) – money left the account | `finance:write` **and** `approvals:decide` | – |
| Book deposits into the result: when cancelling an event (`POST /events/{id}/cancel` with `deposits_into_result`, MCP `cancel_event`) or on the page *Deposits* (`POST /accounting/deferrals/{event}/write-off`, MCP `write_off_deferrals`) – a decision about money, final | `events:write` (cancelling), `finance:write` **and** `approvals:decide` (cancelling without deposits: `events:write`) | – |
| Delete an event series with `into` (`DELETE /event-series/{id}`, MCP `delete_event_series`) – books nothing, no money | `events:write` | – |
| Read or change health data | `health:read` / `health:write` **and** the switch *Health data* | "AI processing allowed" = "All data" |
| Switch "Use accounting" | `settings:write` **or** `finance:write` | – |
| Give or take roles | `roles:write` | `approvals:decide` |
| Lock a login, lift the lock | `logins:write` | `approvals:decide` |
| Give a supplier or a person an IBAN or another one | `finance:write` (merging duplicates: `people:write`) | `approvals:decide` |
| Change who approves an automation, or one that runs without approval | `automations:write` | `approvals:decide` |
| Change `expense_four_eyes` | `settings:write` | `approvals:decide` |
| Approve or discard a mail that waits (`POST /held-mails/{id}/approve`, MCP `approve_held_mail`) | `mail:write` **and** `approvals:decide` | – |
| Create a webhook, give it a new address or secret | `settings:write` | not possible |
| Read the reason of a login lock | `people:read` (in the audit log: `audit:read`) | not shown (`null`, also in the audit log) |
| Use the token at all | – | "AI processing allowed" not "None" |
| Retention periods and the other [settings of the admin interface only](rest.md#settings-only-in-the-admin-interface) | read: `settings:write` (retention of receipts and IBAN copies) | – |

Example: the treasurer creates the token *Assistant* with `finance:read`, `finance:write` and the switch *May be used by AI
assistants*. The assistant may enter a claim of 61.70 € for Kim (`create_expense_claim`, 201), but
`approve_expense_claim` is not offered, and an integration that uses the same token for `POST /expense-claims/12/approve`
gets `403` *"Releasing money needs the scope approvals:decide in addition to finance:write: approving an expense claim."* The
treasurer approves in the admin interface, or creates a second token with `approvals:decide` for a person-controlled
integration. If that integration should also get the SEPA file of the payout, its token needs `finance:sepa`; without it,
`POST /expense-claims/pay` from the bank account only records the payout (as already transferred, a day up
to today), which fits when the money was
already transferred in online banking.
