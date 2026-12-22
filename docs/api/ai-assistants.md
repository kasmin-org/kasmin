# AI assistants (MCP)

> **Development paused.** MCP is not being extended at the moment, like the [REST API](rest.md). It offers what the REST API offers
> and may lag behind the admin interface. See [What the API cannot do](missing.md).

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
and deferrals), letters by post and legal guardians are only listed while their switch is on, exactly where REST answers `409` for them.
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

## Importing with an AI assistant

An assistant can do the mapping work of a [data migration](../people/import.md): read your tables, map columns to the import fields, translate
values, run a dry run (`import_preview`), propose families (`suggest_import_families`), and import (`import_people`, `continue_import`) only after you
agreed. It can undo it with `rollback_import`. Kasmin decides nothing differently for an assistant: same import, same checks, same rollback.

Before you start:

- Check that your privacy policy and a data processing agreement allow passing member data to this AI service, and that the provider does
  not train on it. Export only the fields you migrate.
- Leave health data out (let the legal guardians enter them in the portal). Set *AI processing allowed* to "Non-confidential data".
- Use a token with the AI switch, valid for a few days, with the scopes of the steps you plan: the import itself needs `import:write` and
  `people:read`; custom fields (`field:` columns), memberships and groups afterwards also `people:write`; past participations need the events
  (`events:read` to look them up). Revoke the token afterwards and delete the files and the conversation as far as your provider allows.

Steps: give the assistant your files, let it show the mapping as a table, run the dry run, review errors and family suggestions together,
and say "import" only when the preview is clean. Use the same source name (for example `old-list`) for every repetition and every part of a
large file, so rows are updated and not doubled, and give every row its `source_id`.

- The dry run finds what would stop the import (too long values, an unknown gender, an event whose title several events have – then the
  event id). `import_people` takes the `preview_id` of the approved dry run, so the rows are not sent twice.
- After the import `list_import_people` gives the person id of every `source_id`; the next steps (memberships, groups, registrations) use
  these ids, never names.
- A history of memberships goes into the column `memberships` (`type:first day:last day;…`). Imported memberships and `add_membership`
  owe no joining fee unless you ask for one. Membership fees of the current year come from the membership fee runs: start them only after the
  import, with the approval of the automation on, and check who has paid already in the old system.
- Legal guardians without an e-mail address are recognised again by the child they belong to, their mobile number, or the column `family`
  (the same value in the rows of one family, also across the parts of a file).

A prompt to start with:

```text
Kasmin is connected as MCP server. Call whoami and stop if the token has scopes the plan does not need (import:write, people:read,
and people:write for custom fields).
Read <members.xlsx>, map each column to the import fields of Kasmin (use <Member no.> as source_id), show me the mapping as a table
and leave health data out. Then call import_preview with source "old-list" and show me the errors and the family suggestions with
confidence medium. Change nothing in Kasmin until I write "import". Never call rollback_import without asking me.
```

Without an assistant, a script does the same with the REST endpoints `POST /imports/people/preview` and `POST /imports/people` ([REST API](rest.md#people-peopleread--peoplewrite)).

## Related topics

- [Tokens and rights](tokens.md)
- [REST API](rest.md)
- [Importing people](../people/import.md)
- [Data protection](../administration/privacy.md)
