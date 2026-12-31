# Tokens and rights

## What is it for?

An API token lets another program – a script, your website, an AI assistant – act in Kasmin without a password. A token acts for the
administrator who created it, limited to the **scopes** chosen for it. It stops working when that person loses the administrator
role or may no longer log in (a locked login revokes all its tokens). Every write through a token is recorded in the audit log with
the token as the actor.

## Create a token

1. Go to *Administration → API tokens* (administrators only) and click **Create token**.
2. Enter a name and choose the permissions (see below). **Expires on** is ticked with a date in a year; without the tick the token is
   valid until you revoke it. **May be used by AI assistants** is locked while **AI processing allowed** is **None**.
3. Copy the token (`kas_…`) into the other system. It is shown **once**.

Revoke tokens you no longer need; the list shows when each was last used. Scopes and switches are fixed at creation: to change them,
create a new token and revoke the old one. Give every integration its own token with only the permissions it needs. `GET /me` shows
`scopes`, `mcp` and `health_data` of the token in use.

## Choose the scopes

The dialog shows a grid: areas in rows, **Read / Write / Admin** in columns. Writing ticks reading, admin ticks reading and writing of
the same area. The box in front of an area ticks the whole area; **Global / everything** sets a column in every area except health data
and SEPA files, which are ticked on their own (they show a warning). **Show single permissions** lists the scopes of an area. Below the
grid, a summary in plain words says what the token may and may not do.

| Area | Read | Write | Admin |
|---|---|---|---|
| People | `people:read` | `people:write`, `import:write` | `logins:write`, `privacy:write` |
| Events | `events:read` | `events:write` | – |
| Health data | `health:read` | `health:write` | – |
| Communication | `mail:read` | `mail:write` | – |
| Finance | `finance:read` | `finance:write` | `finance:sepa` |
| Automations | `automations:read` | `automations:write`, `automations:run` | `approvals:decide` |
| Administration | `audit:read` | – | `settings:write`, `roles:write` |
| Own notes | `notes:read` | `notes:write` | – |

What the scopes allow, in short:

- `people:*`: people, contact data, legal guardians, memberships, groups, custom fields, forms, duplicates, public submissions, address labels,
  the general area of the dashboard.
- `events:*`: events, participants, documents, templates, series, recurring dates, groups and rooms, lists, statistics, the dashboard.
- `finance:*`: invoices, payments, refunds, expense claims, the address book, the accounting, supplier invoices, fixed assets, deposits, bank reconciliation,
  letters about invoices. `finance:sepa` adds SEPA files; without it a payout is only recorded.
- `mail:*`: mail templates, mailings, the mail log, who sends (read only), letters to print.
- `automations:read` / `automations:write` / `automations:run`: read, change, start runs (as approval requests). `automations:write` can switch an approval off.
- `approvals:decide`: decide approvals, start runs directly, release money, book deposits into the result.
- `import:write`: import people and roll back. `audit:read`: audit log, consents, deletion requests, data export.
- `health:read` / `health:write`: confidential data, only with the switch *Health data*. Every read is logged.
- `settings:write`: settings (except [those of the admin interface only](rest.md#settings-only-in-the-admin-interface)), webhooks, custom fields.
- `roles:write`: give and take roles (never *administrator*). `privacy:write`: anonymise people. `logins:write`: lock a login and lift the lock.
- `notes:read` / `notes:write`: the personal area of the dashboard of the owner of the token, with private notes and to-dos. No preset and no
  *Global / everything* sets them.

Give `approvals:decide`, `finance:sepa`, `settings:write`, `roles:write`, `privacy:write`, `logins:write` and `automations:write` only to tokens a
person controls, and with an expiry date.

**Presets** fill in the ticks (none has health data, SEPA files or the own notes):

| Preset | Scopes | AI assistants |
|---|---|---|
| *Read only* | `people:read`, `events:read`, `finance:read`, `mail:read`, `automations:read`, `audit:read` | off |
| *Website (public dates and forms)* | `events:read` (public dates and forms work [without a token](rest.md#public-events-and-forms-no-token-for-your-own-website)) | off |
| *AI assistant* | `people:read`, `events:read`, `finance:read`, `mail:read`, `automations:read`, `automations:run` | on |

## Switches of a token

They count on every way the token is used, REST and MCP alike.

- **May be used by AI assistants (MCP)**: the token may call the [MCP endpoint](ai-assistants.md). Such a token is refused in the REST API too
  while *Global settings → AI assistants → AI processing allowed* is "None". It never creates webhooks and never sees the reason of a login lock.
- **Health data**: only with this switch do `health:read` and `health:write` count. It is on exactly when health data are ticked in the grid.
  For a token for AI assistants they count only while *AI processing allowed* is "All data".
- **Send mails only after approval**: mails and letters that a request with this token sets off wait under *Communication → Mails to approve*
  until a human has read them. On by default for AI assistants. The answer then has `"mails_held": 1`. With `approvals:decide` a token
  can approve such mails itself, so leave the scope out if a human shall always decide.

## What needs more than the scope of the area

The REST API checks everything from the **token** – scopes and switches –, never from whether the call came through MCP. The same
token gets the same answer on both ways.

| Action | Needs | Also for a token for AI assistants |
|---|---|---|
| Approve or pay out expense claims, pay supplier invoices, mark a refund as done, book money paid too much | `finance:write` and `approvals:decide` | – |
| SEPA file (`sepa_xml`) | the above and `finance:sepa` (`403` without) | – |
| Book deposits into the result (cancelling an event with `deposits_into_result`, `POST /accounting/deferrals/{event}/write-off`) | `events:write` (cancelling), `finance:write` and `approvals:decide` | – |
| Approve or discard a held mail | `mail:write` and `approvals:decide` | – |
| Give or take roles | `roles:write` | `approvals:decide` |
| Lock a login or lift the lock | `logins:write` | `approvals:decide` |
| Give a supplier or person an IBAN or another one | `finance:write` (merge: `people:write`) | `approvals:decide` |
| Change who approves an automation, or one that runs without approval | `automations:write` | `approvals:decide` |
| Change `expense_four_eyes` | `settings:write` | `approvals:decide` |
| Health data | `health:read` / `health:write` and the switch | "AI processing allowed" = "All data" |
| Create a webhook, give it a new address or secret | `settings:write` | not possible |
| Read the reason of a login lock | `people:read` | not shown |
| Switch *Use accounting* | `settings:write` or `finance:write` | – |

Example: the treasurer creates the token *Assistant* with `finance:read`, `finance:write` and the switch for AI assistants. The assistant may
enter an expense claim, but `POST /expense-claims/12/approve` with the same token answers `403`: *Releasing money needs the scope
approvals:decide in addition to finance:write.* The treasurer approves in the admin interface.

## Typical mistakes

- A token for AI assistants answers `403` everywhere: *AI processing allowed* is "None".
- Health data stay empty: the switch *Health data* is off, or the setting is not "All data" for an AI token.
- A payout is only recorded, no SEPA file: the token lacks `finance:sepa`.

## Related topics

- [REST API](rest.md)
- [AI assistants (MCP)](ai-assistants.md)
- [Roles](../administration/roles.md)
- [Data protection](../administration/privacy.md)
