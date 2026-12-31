# AI assistants (MCP)

## What is it for?

Kasmin has a built-in MCP server (Model Context Protocol, streamable HTTP) at `https://your-kasmin.example/mcp`. An AI assistant that
speaks MCP can then read and change data in Kasmin through **tools** – for example look up a person, prepare an invoice or help with an
import. It uses an [API token](tokens.md) like any other program.

Every tool calls the matching REST endpoint with the same token, so the same checks apply and the audit log shows the change with the
actor type `mcp`. Every endpoint for administrative use has a tool (about 280); a test fails when a route has none. The assistant sees
only the tools its scopes allow. Membership types, roles, forms, mail templates and automations are named by id or exact name, as in REST.
The list of tools, with their parameters, comes from the MCP client itself. Names follow the pattern `list_…`, `get_…`, `create_…`,
`update_…`, `delete_…`, so `list_invoices`, `create_person` and `close_period` are what you expect them to be.

Tools that only read are marked read-only; tools that delete, cannot be undone or send mails to families are marked destructive, so
a client can ask before it calls them.

**Functions that are switched off have no tools.** Accounting and its parts (cost centres, funds, budgets, expense claims, fixed assets
and deferrals), letters by post, webhooks and legal guardians are only listed while their switch is on, exactly where REST answers `409` for them.
`whoami` names what is on (`features`), the level of AI processing and whether the mails of the token wait for an approval; after
`update_settings` ask the client to load the list of tools again.

**Repeating safely.** Every tool that changes something takes an optional `idempotency_key` (any text you make up, up to 200 characters).
Send the same key again when you repeat a call after a timeout: the change is made once and the first answer comes back (24 hours, as the
`Idempotency-Key` of REST). The key is never made up for you.

**Limit.** A tool call counts once against the 120 requests per minute of the token.

## Set it up

1. In *Administration → Global settings → AI assistants* set **AI processing allowed**. With "None" a token for AI assistants is refused in
   the REST API too. With "Non-confidential data" health data stay unavailable even with the scope and the switch. Allow only what your
   privacy policy and a data processing agreement with the AI provider cover.
2. Create a [token](tokens.md) with the switch **May be used by AI assistants (MCP)** (the preset *AI assistant* does that), only the
   scopes the assistant needs and an expiry date.
3. Enter the server in the MCP client (the exact place depends on the client):

   ```json
   {
     "mcpServers": {
       "kasmin": {
         "type": "http",
         "url": "https://your-kasmin.example/mcp",
         "headers": { "Authorization": "Bearer kas_…" }
       }
     }
   }
   ```

4. Ask the assistant to call `whoami`: it shows the scopes, `mcp` and `health_data` of the token.

**Recommendation:** give an assistant `automations:run` but not `approvals:decide` – it can prepare runs, and whoever has the right
*Automations: Edit* gets a mail and decides after logging in – and leave *Send mails only after approval* on, so that no mail leaves
Kasmin unread. Give `finance:write`, `finance:sepa`, `privacy:write`,
`settings:write`, `roles:write` and `logins:write` only for the task at hand.

## What an assistant cannot do

The limits belong to the **token**, so a token with the AI switch meets them in the REST API as well (table in [Tokens](tokens.md#what-needs-more-than-the-scope-of-the-area)).

- **It cannot switch an approval off, release money or hand out rights on its own.** Without `approvals:decide` it is refused (`403`) when it
  changes the `mode` of an automation or the trigger of one that runs without approval, changes `expense_four_eyes`, gives or takes roles,
  gives a supplier or a person an IBAN, or locks or unlocks a login. Releasing money (approving and paying out claims, paying supplier
  invoices, booking deposits into the result) needs `approvals:decide` for every token; a SEPA file also `finance:sepa`. Creating a
  webhook, or giving one a new address or secret, is not possible at all.
- **Health data** count only with the switch *Health data* and the setting "All data". Otherwise the confidential lists, emergency
  contacts, event folder and confidential answers are refused or left out.
- **Irreversible things need their own scope and a human.** `anonymise_person` needs `privacy:write` and is told to run with `preview` first;
  `reopen_period` needs `confirm` `true`; `delete_cost_center` needs `move_to`. The tool descriptions tell the assistant to ask a human before
  `close_period`, `merge_duplicates`, `cancel_invoice`, `issue_invoice` and the deleting tools.
- **Not available over MCP, on purpose:** uploading a file (a tool call carries JSON only), the files of accounting reports and exports (the
  tools answer with tables), creating webhooks, and the [settings of the admin interface only](rest.md#settings-only-in-the-admin-interface).
  `update_webhook` renames, changes events and switches a webhook on or off.

## Files over MCP

Every file of the REST API also comes over MCP with **exactly the rights of REST**: the PDF of an invoice (`download_invoice_pdf`), a
document of an event, the lists of an event (`export_event_list`), the event folder, a receipt (`download_receipt`), letters and labels.
The answer has a text with the file data and then the file as an *embedded resource*; its `uri` is the REST address of the same file.
A CSV comes as text, everything else as base64. Example:

```text
download_invoice_pdf {"id": 812}
→ content[0] text:     {"data": {"file_name": "invoice-2027-0042.pdf", "content_type": "application/pdf", "size": 48213,
                        "encoding": "base64", "uri": "https://your-kasmin.example/api/v1/invoices/812/pdf"}}
→ content[1] resource: {"uri": "…/invoices/812/pdf", "mimeType": "application/pdf", "blob": "JVBERi0xLjQK…"}
```

- **At most 8 MB.** A larger file is refused before it is read, with the size and the REST address that streams it.
- **Every download is logged** (for example `invoice.pdf_downloaded`, `event.document_downloaded`, `letters.pdf_downloaded`) with the channel
  (`api`, `mcp` or `admin`) and the token or person as the actor – no names or amounts. The same downloads in the admin interface are logged
  the same way, so the audit log answers "who had invoice 2027-0042?".
- **The file goes to the provider of the assistant.** Names, addresses, amounts and, in the event folder, health data leave Kasmin. Give
  `events:read` or `finance:read` only if that is acceptable.

## Importing a whole club

An assistant can take over a club from your tables: people with legal guardians and families, memberships, groups, events with their
registrations and payments of the past. Kasmin decides nothing differently for an assistant – same import, same checks, same rollback
(`rollback_import`). The people come first; everything else uses their ids.

### Before you start

- Check that your privacy policy and a data processing agreement allow passing member data to this AI service, and that the provider does
  not train on it. Export only the fields you migrate, and leave health data out (legal guardians enter them in the portal). Set *AI
  processing allowed* to "Non-confidential data".
- Make the membership types (`create_membership_type`, `people:write`; names as in your tables) and custom fields (`create_person_field`,
  `settings:write`) first, and
  the events and their roles that old participations refer to. The joining fee of a type counts for new members only: members taken
  over owe none.
- Use a token with the AI switch, valid for a few days, with the scopes of the steps you plan (below). Revoke it afterwards and delete
  the files and the conversation as far as your provider allows. Call `whoami` first and stop if the token has more scopes than the plan needs.
- Give every writing call its own `idempotency_key` (for example `import-people-part-3`). If an answer is lost, repeat the call with the
  same key: it is made once. Use one `source` name (for example `old-list`) for the whole migration, and a `source_id` in every row.

### Steps

| Step | Tools | Scopes |
|---|---|---|
| 1. Map | read your files, show the mapping as a table; `list_membership_types`, `list_person_fields` | `people:read` |
| 2. Dry run | `import_preview` with `source` and `rows` (at most 5000; `complete` false: call again with `preview_id` and `from`); `suggest_import_families` | `import:write`, `people:read` |
| 3. Import | `import_people` with the `preview_id` of the dry run you approved; `continue_import` while `status` is `running` | `import:write`, `people:read` |
| 4. Find the ids | `list_import_people` gives the person id of every `source_id` | `import:write`, `people:read` |
| 5. Memberships, groups, guardians (if not in the rows) | `add_membership`, `add_group_member`, `add_guardian` | `people:write` |
| 6. Registrations of the past | `register_participant` with `quiet` | `events:write`, `events:read` |
| 7. Open invoices of the old system | `take_over_invoice` (payer by `source` and `source_id`), one call per invoice | `finance:write` |
| 8. Payments of the past | `record_payment` or `import_bank_statement` with `quiet` | `finance:write` |
| 9. Check | `search_people`, `get_statistics`, `list_invoices` with `status` `issued`, `list_payments` | `people:read`, `events:read`, `finance:read` |

### What goes into the rows (step 2)

- **People, legal guardians, families.** A row with `guardian1_first_name` (or `guardian1_name`) is a child; its legal guardian also pays.
  A second one (`guardian2_…`) becomes an emergency contact. A guardian without an e-mail address is recognised again by the child, by
  mobile number or by `family` (the same value in the rows of one family, also in later parts). `suggest_import_families` shows which
  rows probably belong together; decide the doubtful ones with the human.
- **Memberships.** `memberships` holds the history as `type:first day:last day;…`, for example
  `Regular member:2015-01-01:2018-12-31;Regular member:2021-01-01:`; an empty last day means it runs. `membership_type` with
  `membership_start` and `membership_end` is one membership. All of them are lasting memberships (not for the duration of an event) and
  owe **no joining fee**. `add_membership` in step 5 owes none either, unless you ask with `charge_joining_fee` or `joining_fee`. Membership
  fees come from the invoice run of the type: the column `fee_paid_until` (a year, e.g. `2026`) says until when the fee of the latest
  membership was paid in the old system – the runs leave that year and every earlier one out, their dry run lists them under `skipped`
  ("paid until 2026"). A fee that is still open in the old system is an open invoice (step 7).
- **Groups.** `groups` names manual groups divided by commas; a missing group is created. Groups by rules and of events fill themselves.
- **Past participations** can be a column too: `participations` is `event:role:status;…` (the event by id or exact title, status default
  `attended`) and sends nothing. Use `register_participant` with `quiet` `true` and `status` (`registered`, `confirmed`, `attended`, `no_show`) when
  an event needs more than that, or is not in the file at the time.

**Quiet** means: nobody gets a mail. `register_participant` with `quiet` takes any event, also a past or closed one, and sets the status at once
without a check of the places. `record_payment` and `import_bank_statement` with `quiet` send no payment confirmation. Use it only for the past,
and only because the human said so.

**Open invoices of the old system (step 7).** Every invoice that is still open there goes in with `take_over_invoice`: its old `number`,
`issued_on` and `due_on`, the payer by `source` and `source_id` of the people import (or `payer`), its `lines` (a membership fee with
`membership_type` and `year`, so the fee run does not invoice that year again) and `paid` for a part already paid there. It keeps its
number, sends nothing and books no income – the open amount is a receivable of the opening. A number that exists already is refused (422),
so a call repeated after a lost answer makes nothing twice. Show the human the list (number, payer, open amount) before, and compare
the total of what is open with the old system afterwards (`list_invoices` with `status` `issued` and `partially_paid`). Paid old invoices
belong into the invoice archive, not here.

**Payments of the past (step 8).** A payment of an invoice after the move, with its real date: `record_payment` with `quiet` `true`. A bank
statement of the past goes in as CSV text with `import_bank_statement` and `quiet` `true`; it finds taken-over invoices by their old number.
Repeat it while `remaining` is above 0, and check `list_payments` with `match` `unmatched`.

**Checks.** The dry run finds what would stop the import (too long values, an unknown gender, an event whose title several events have –
then give the event id). Importing the same file again updates the people and creates nobody twice, so a part that failed can be sent again.
After each step let the assistant count (`search_people`, `list_imports`) and show you the numbers before it goes on.

A prompt to start with:

```text
Kasmin is connected as MCP server. Call whoami and stop if the token has scopes this plan does not need.
Read <members.xlsx>, map each column to the import fields of Kasmin (use <Member no.> as source_id, source "old-list"), show me the mapping
as a table and leave health data out. Then call import_preview and show me the errors and the family suggestions. Change nothing in
Kasmin until I write "import". Then import by the preview_id, give every call an idempotency_key, and list the person ids with
list_import_people. Use quiet for everything of the past, give nobody a joining fee, and never call rollback_import without asking me.
Then show me the invoices still open in <invoices.xlsx> as a table and, after I write "take over", call take_over_invoice for each.
```

Without an assistant, a script does the same with the REST endpoints `POST /imports/people/preview` and `POST /imports/people` ([REST API](rest.md#people-peopleread--peoplewrite)).

## Related topics

- [Tokens and rights](tokens.md)
- [REST API](rest.md)
- [Importing people](../people/import.md)
- [Data protection](../administration/privacy.md)
