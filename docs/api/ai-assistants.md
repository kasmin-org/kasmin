# AI assistants (MCP)

## MCP for AI assistants

Kasmin has a built-in MCP server (Model Context Protocol, streamable HTTP) at `https://your-kasmin.example/mcp`.
It offers the REST API as tools with the same token and scopes. A tool calls the REST endpoint, so the same checks
apply and the audit log shows the change with "mcp". Every endpoint for administrative use has exactly one tool
(the participation has several, e.g. for the status and the bus); a test walks the routes of the API and fails when one is
forgotten (`tests/Feature/Api/McpParityTest.php`). Tools name membership types, roles, forms, mail templates and
automations by their id or exact name, as the REST API does (`automation`, `template`, `type`, `form`, `role`).

| Area | Tools | Scopes |
|---|---|---|
| Token | `whoami` | – |
| People | `search_people`, `get_person` / `create_person`, `update_person` | `people:read` / `people:write` |
| Contact data (`email`, `mobile`, `notes` of the person) | `get_person` / `update_person` | `people:read` / `people:write` |
| Login of a person | `get_login` / `lock_login`, `unlock_login` | `people:read` / `logins:write` **and** `approvals:decide` |
| The legal guardian (who also pays) | `list_guardians` / `add_guardian`, `change_guardian`, `end_guardianship` | `people:read` / `people:write` |
| Emergency contacts | `get_emergency_contacts` / `save_emergency_contacts` | `people:read` and `health:read` / `people:write` and `health:write` (with the switch *Health data*; a token for AI assistants only with "All data") |
| Memberships | `list_membership_types`, `list_memberships` / `create_membership_type`, `update_membership_type`, `add_membership`, `update_membership`, `delete_membership`, `end_memberships` | `people:read` / `people:write` |
| Custom fields | `list_person_fields`, `list_person_field_sections`, `list_person_core_fields`, `update_person_core_field` (`settings:write`), `get_person_field_values` / `set_person_field_values`, `assign_person_numbers` / `create_person_field`, `update_person_field`, `delete_person_field`, `create_person_field_section`, `update_person_field_section`, `delete_person_field_section` | `people:read` / `people:write` / `settings:write` (fields of the area *Health data*: `health:read`, `health:write` with the switch *Health data*) |
| Roles | `list_roles`, `list_person_roles` / `assign_role`, `remove_role` | `people:read` / `roles:write` **and** `approvals:decide` |
| Duplicates | `list_duplicates` / `merge_duplicates`, `dismiss_duplicate` | `people:read` / `people:write` |
| Groups | `list_groups`, `get_group` / `create_group`, `update_group`, `add_group_member`, `remove_group_member` | `people:read` / `people:write` |
| Events | `list_events`, `get_event`, `get_event_schedule` / `create_event`, `update_event` (whole event form: bus, prices, payment plan) | `events:read` / `events:write` |
| Event series and templates | `list_event_series`, `list_event_templates` / `create_event_series`, `update_event_series`, `delete_event_series`, `cancel_event`, `create_event_template`, `update_event_template`, `delete_event_template` | `events:read` / `events:write` |
| Recurring dates | `list_recurrences`, `get_recurrence` / `create_recurrence`, `update_recurrence`, `apply_to_recurrence`, `delete_recurrence` | `events:read` / `events:write` |
| Calendars | `get_calendar_addresses` | `events:read` |
| Documents of events | `list_event_documents`, `download_event_document` / `delete_event_document` | `events:read` / `events:write` |
| Participants and places | `list_participants` / `register_participant`, `update_participation_status`, `set_participation_bus`, `offer_places`, `assign_reserve_place`, `release_reserve_places` / `set_reduced_place` | `events:read` / `events:write` / `events:write` **and** `finance:write` |
| Groups, rooms, duties of an event | `list_divisions` / `create_division`, `delete_division`, `propose_division`, `move_division_member`, `add_division_unit`, `update_division_unit`, `delete_division_unit` | `events:read` / `events:write` |
| Lists and reports | `list_own_lists`, `create_own_list`, `update_own_list`, `delete_own_list` (the last three: `settings:write`), `list_event_lists`, `get_event_list`, `export_event_list` (the file: PDF, XLSX or CSV), `get_statistics`, `get_age_group_members`, `get_dashboard` | `events:read` (confidential lists: `health:read`; money: `finance:read`; members of age groups: `people:read`) |
| Event folder | `download_event_folder` (at once, up to 30 participants or one participant), `start_event_folder_job`, `get_event_folder_job`, `continue_event_folder_job`, `download_event_folder_job` | `events:read` and `health:read` |
| Invoices | `list_invoices`, `get_invoice`, `download_invoice_pdf`, `list_document_templates`, `get_document_template`, `preview_document_template` / `create_invoice`, `record_payment`, `issue_invoice`, `send_invoice`, `cancel_invoice` | `finance:read` / `finance:write` |
| Payments, refunds, archive | `list_payments`, `list_refunds`, `list_archived_invoices` / `import_bank_statement`, `assign_payment`, `book_payment_elsewhere`, `ignore_payment`, `mark_refund_done`, `keep_refund_as_credit` | `finance:read` / `finance:write` |
| Accounting: chart of accounts with its groups, opening balance sheet, cost centres, funds | `list_accounts`, `list_account_groups`, `get_opening_balance`, `list_cost_centers`, `list_funds` / `create_account`, `update_account`, `delete_account`, `create_account_group`, `update_account_group`, `delete_account_group`, `set_opening_balance` (with `preview` first), `create_cost_center`, `update_cost_center`, `change_cost_center_kind`, `set_cost_center_active`, `make_default_cost_center`, `delete_cost_center`, `create_fund`, `update_fund`, `transfer_between_funds`, `delete_fund` | `finance:read` / `finance:write` |
| Accounting: periods, keys, budgets, closing | `list_periods`, `check_booking_date`, `get_allocation_keys`, `get_budgets`, `close_period_preview` / `create_period`, `update_period`, `save_allocation_key`, `save_budgets`, `copy_budgets`, `close_period`, `reopen_period` | `finance:read` / `finance:write` |
| Accounting: bookings, reports | `list_bookings`, `get_booking`, `download_receipt` (the receipt file), `get_report`, `get_report_pack`, `export_journal` / `create_booking`, `reverse_booking`, `book_documents` | `finance:read` / `finance:write` |
| Expense claims | `list_expense_claims` / `create_expense_claim`, `approve_expense_claim`, `cancel_expense_claim_approval`, `reject_expense_claim`, `donate_expense_claim`, `pay_expense_claims`, `return_expense_payout`, `cancel_cash_payout` | `finance:read` / `finance:write` (releasing money: also `approvals:decide`; SEPA file: also `finance:sepa`) |
| Address book (suppliers and customers), supplier invoices | `list_organisations`, `get_organisation`, `list_supplier_invoices` / `create_organisation`, `update_organisation`, `delete_organisation`, `create_supplier_invoice`, `pay_supplier_invoice`, `pay_supplier_invoices`, `cancel_supplier_invoice`, `reverse_supplier_payment` | `finance:read` / `finance:write` (releasing money: also `approvals:decide`; SEPA file: also `finance:sepa`) |
| Fixed assets | `list_fixed_assets` / `create_fixed_asset`, `update_fixed_asset`, `delete_fixed_asset`, `dispose_fixed_asset`, `undo_asset_disposal` | `finance:read` / `finance:write` |
| Deposits for later events | `list_deferrals` / `hold_deferrals`, `write_off_deferrals` | `finance:read` / `finance:write` (book into the result: also `approvals:decide`) |
| Outgoing payments of the bank statement | `list_outgoing_payments`, `list_outgoing_payment_candidates`, `list_payouts_not_on_statement` / `match_outgoing_payment`, `book_outgoing_payment`, `ignore_outgoing_payment`, `reset_outgoing_payment`, `rematch_outgoing_payments` | `finance:read` / `finance:write` |
| Automations | `list_automations`, `get_automation`, `preview_automation`, `list_approvals`, `get_automation_run` / `create_automation`, `update_automation`, `delete_automation` / `request_automation_run` / `decide_approval` | `automations:read` / `automations:write` / `automations:run` / `approvals:decide` |
| Imports | `import_preview`, `suggest_import_families`, `import_people`, `continue_import`, `list_imports`, `rollback_import` | `import:write` |
| Forms | `list_forms`, `get_form_definition`, `get_person_forms`, `get_person_form` / `update_person_form` / `save_form_definition` | `people:read` / `people:write` / `settings:write` (confidential answers: `health:read`, `health:write`) |
| Public forms | `list_public_forms`, `list_public_submissions` / `accept_public_submission`, `reject_public_submission` | `people:read` / `people:write` |
| Mail templates | `list_mail_templates`, `get_mail_template`, `preview_mail_template`, `list_mail_template_versions` / `create_mail_template`, `update_mail_template`, `restore_mail_template_version` | `mail:read` / `mail:write` |
| Mailings | `list_mailings`, `get_mailing` / `create_mailing`, `update_mailing`, `delete_mailing`, `add_mailing_file`, `remove_mailing_file`, `prepare_mailing`, `request_mailing_release` | `mail:read` / `mail:write` |
| Newsletter | `get_newsletter`, `list_newsletter_subscribers`, `get_person_newsletter` / `set_person_newsletter` / `update_newsletter` | `people:read` / `people:write` / `settings:write` |
| Mail log, sender profiles | `list_outgoing_mails`, `list_bad_addresses`, `list_sender_profiles` / `clear_bad_address` / `create_sender_profile`, `update_sender_profile` | `mail:read` / `mail:write` / `settings:write` |
| Mails that wait for an approval | `list_held_mails` / `approve_held_mail`, `discard_held_mail` | `mail:read` / `mail:write` **and** `approvals:decide` |
| Letters for people without e-mail | `list_letters`, `download_letters_part` (`GET /letters/pdf`), `download_labels` (`GET /labels`, `people:read`) / `mark_letters_printed` | `mail:read` or `finance:read` / `mail:write` or `finance:write` (with `finance:*` alone only the letters about invoices and to organisations) |
| Letters PDF in the background | `start_letters_pdf`, `get_letters_pdf`, `continue_letters_pdf`, `download_letters_pdf` (the file as an embedded resource, at most 8 MB – larger via REST; the PDF with names, addresses and invoices then goes to the provider of the assistant) / `mark_letters_pdf_printed` (the letters of the file, once) | `mail:read` or `finance:read` (labels also `people:read`) / `mail:write` or `finance:write` |
| Privacy | `list_consents`, `list_deletion_requests`, `list_update_history` / `export_person_data` / `anonymise_person` | `audit:read` / `audit:read` and `people:read` / `privacy:write` |
| Settings, webhooks | `get_settings`, `update_settings`, `list_webhooks`, `update_webhook`, `delete_webhook` | `settings:write` (`update_settings` with only `use_accounting`: also `finance:write`) |
| Audit log | `read_audit_log` | `audit:read` |

Tools that only read are marked read-only, tools that delete, cannot be undone or send mails to families are marked
destructive, so that an MCP client can ask before it calls them. Optional fields are emptied by name with `clear`.

Not available via MCP, on purpose:

- **Uploading a file**: a document of an event or a receipt is added in the admin interface or via REST (a tool call
  carries JSON only).
- **The files of the accounting reports**, of the report pack and of the export for the tax adviser: `get_report`,
  `get_report_pack` and `export_journal` answer with the tables.
- **Creating a webhook, a new signing secret, a new address of a webhook**: the secret is shown once and belongs
  to the person who sets up the receiving system, and an assistant must not send data of the organisation to an
  address of its choice. A token for AI assistants is refused for this in the REST API as well. `update_webhook` renames,
  changes the events and switches a webhook on or off.
- The [settings of the admin interface only](rest.md#settings-only-in-the-admin-interface) (bank data, retention periods, public
  address, mail test mode, the AI setting itself), API tokens, and the own notification settings of a person.

<a id="files-over-mcp-package-05"></a>

### Files over MCP

Every file of the REST API also comes over MCP, with **exactly the rights of
REST**: the tool passes the call on with the same token, and the API decides – scopes, the switch *Health
data*, the AI setting of the organisation, which letters a token sees. A refusal is the same (`HTTP 403: …`), and what
REST writes into the audit log, it writes for the tool as well, with "mcp" as the actor (`list.exported`,
`event_folder.exported`, `journal.receipt_viewed`).

**Every download is logged.** The PDF of an invoice (`invoice.pdf_downloaded`, with its
number), the document of an event (`event.document_downloaded`, with the event and the title), the letters PDF at once
(`letters.pdf_downloaded`, with the number of letters and the part) and the PDF from the background (`letters.pdf_downloaded` or,
for address labels, `labels.pdf_downloaded`, with the job and its pages) are logged as well – on both ways, with `channel` `api` or
`mcp` and the token as the actor; no name, address or amount. Over MCP the file goes to the provider of the AI assistant, so the
log shows who took which file where. A refused download (scope, rights) writes nothing. Example: an assistant fetches the invoice
`2027-0042` →

```text
Audit log  05.12.2027 10:14  MCP token "Assistant" (for Ada Admin)  invoice.pdf_downloaded  Invoice 2027-0042
           details: number 2027-0042, channel mcp
```

**Also in the admin interface.** The same downloads in the admin interface are logged with the **same
actions** and `channel` `admin`, the logged-in person as the actor – so the audit log answers "who had the invoice 2027-0042?"
for every way, not only for tokens:

| Download in the admin interface | Action | Details |
|---|---|---|
| *Invoices → PDF* | `invoice.pdf_downloaded` | number |
| *Invoice archive → PDF* | `invoice_archive.downloaded` (as before) | number |
| a document of an event, by somebody who has the event in the administration | `event.document_downloaded` | event, title |
| *To print → Download PDF* (up to 40 letters at once) | `letters.pdf_downloaded` | number of letters, part 1 |
| the PDF of letters or labels from the background – from the list of jobs, or at once with the click that made its last block | `letters.pdf_downloaded` / `labels.pdf_downloaded` | job, pages |
| address labels at once (letters, a group, people) | `labels.printed` (as before) | number of addresses, layout |

```text
Audit log  05.12.2027 10:20  Ada Admin  invoice.pdf_downloaded  Invoice 2027-0042
           details: number 2027-0042, channel admin
```

Not logged: a document of an event downloaded from the **public page** of the event (it is public) and documents and invoices
that participants and legal guardians fetch in the **portal** – that is their own data (the portal logs the invoice as
`invoice.downloaded` as before). No name, address or amount is written, as for REST and MCP.

| File | Tool | REST | Scopes |
|---|---|---|---|
| Document of an event | `download_event_document` | `GET /event-documents/{id}/download` | `events:read` |
| PDF of an invoice | `download_invoice_pdf` | `GET /invoices/{id}/pdf` | `finance:read` |
| PDF of a template (sample data or a real invoice) | `preview_document_template` | `GET /document-templates/{id}/preview` | `finance:read` |
| List of an event as PDF, XLSX or CSV | `export_event_list` | `GET /events/{id}/lists/{key}/export` | `events:read` (confidential lists: `health:read`) |
| Event folder at once | `download_event_folder` | `GET /events/{id}/folder` | `events:read` and `health:read` |
| Event folder from the background | `download_event_folder_job` | `GET /event-folder/jobs/{id}/download` | `events:read` and `health:read` |
| Receipt file of a booking (also of supplier invoices and expense claims) | `download_receipt` | `GET /accounting/bookings/{id}/receipt` | `finance:read` |
| Letters PDF at once (parts of 40) | `download_letters_part` | `GET /letters/pdf` | `mail:read` or `finance:read` |
| Letters PDF or labels from the background | `download_letters_pdf` | `GET /letters/jobs/{id}/download` | `mail:read` or `finance:read` |
| Address labels | `download_labels` | `GET /labels` | `people:read` (labels of the letters: also `mail:read` or `finance:read`) |

**The answer.** The result of the tool has two parts: first a text with the data of the file, then the file itself as an
*embedded resource* of MCP (content type `resource`, part of every protocol version the server speaks: 2025-06-18,
2025-11-25 and 2026-07-28). Its `uri` is the address of the same file in the REST API. A CSV comes as text (without the
mark for spreadsheet programs at its start), every other file as base64 (`blob`). The headers of the letters and labels
come along (`letters_total`, `letters_parts`, `labels_total`, `labels_parts`, `labels_missing`). Example:

```text
export_event_list {"id": "ev_7Kq2", "key": "bus", "format": "csv"}
→ content[0] text:     {"data": {"file_name": "Camp-2027-Bus.csv", "content_type": "text/csv", "size": 1840,
                        "encoding": "text", "uri": "https://your-kasmin.example/api/v1/events/ev_7Kq2/lists/bus/export?format=csv"}}
→ content[1] resource: {"uri": "…/lists/bus/export?format=csv", "mimeType": "text/csv", "text": "Name;Stop;…"}

download_invoice_pdf {"id": 812}
→ content[0] text:     {"data": {"file_name": "invoice-2027-0042.pdf", "content_type": "application/pdf", "size": 48213,
                        "encoding": "base64", "uri": "https://your-kasmin.example/api/v1/invoices/812/pdf"}}
→ content[1] resource: {"uri": "…/invoices/812/pdf", "mimeType": "application/pdf", "blob": "JVBERi0xLjQK…"}
```

How the assistant shows the file depends on the MCP client: many pass a PDF or a picture on to the model or offer it for
saving; a client that does not know embedded resources shows only the text.

**At most 8 MB.** The file, its base64 and the JSON of the answer are in memory at once – about five times the file in
the worst case. 8 MB therefore stay within the 128 MB of a small web hosting (measured: a document of 8 MB over MCP takes
the process to about 42 MB). A larger file is refused **before** it is read into memory – a file from the disk by its
size, a streamed one (documents, receipts) in pieces of 64 KB that are dropped once it is too large – with the size and
the REST address, which streams it:

```text
download_event_document {"id": 31}
→ error: "The file has 9.6 MB, more than MCP hands over (8.0 MB): download it via REST
          (GET https://your-kasmin.example/api/v1/event-documents/31/download) or in the admin interface."
```

The uploads themselves are smaller anyway: documents of an event and receipts up to 10 MB, the letters PDF in parts of
40 letters (about 2 MB), labels in parts of 200.

**Data protection: the file goes to the provider of the assistant.** Everything in a file – names, addresses, amounts,
and in the event folder and the confidential lists health data – goes through the assistant to its provider,
as the rows of `get_event_list` do. The rules for health data apply unchanged: the event folder and the confidential lists
need `health:read`, the switch *Health data* of the token **and** the setting *AI processing* = *All data*;
with *Non-confidential data* they are refused (on REST as well, for a token for AI assistants), with *No AI processing*
MCP is closed. A document of an event or a receipt can hold anything that was uploaded – Kasmin does not look into it:
give the token `events:read` or `finance:read` only if that is acceptable. The descriptions of the tools tell the
assistant to download a file only when the human asks for it.

### What an assistant cannot do

The limits below belong to the **token**, not to MCP: a token with the switch *May be used by AI assistants* meets them in
the REST API just the same (see [Parity](tokens.md#parity-of-rest-and-mcp-special-rights)).

**An assistant cannot switch an approval off.** `automations:write` alone allows `update_automation` to
change the name, trigger and settings of an automation and to switch it on or off. A token for AI assistants without
`approvals:decide` is refused (403) when it tries to

- change the `mode` (whether it asks the approvers first) – also for a new
  automation: `create_automation` without these fields creates an automation that is switched off and asks the
  approvers before every run (mode *confirm*). Deleting an own automation and creating it again is therefore no
  way around an approval;
- change the trigger or the settings of an automation in the mode *runs by itself* (it runs without approval), or
  switch such an automation on. Switching off and renaming stay possible;
- change the setting `expense_four_eyes` (approval of expense claims by a second person) with `update_settings`;
- give or take a role (`assign_role`, `remove_role`): a role can make somebody an approver or open the admin interface. The tools are only
  offered with `roles:write` **and** `approvals:decide`. The role *administrator* can never be given or taken with a token;
- give a supplier or a person an IBAN or another one (`create_organisation`, `update_organisation`, `create_expense_claim`, and
  `merge_duplicates` when the kept person takes the IBAN of the duplicate):
  the IBAN decides where money goes;
- lock a login or lift the lock (`lock_login`, `unlock_login`): an assistant must not lock somebody out on its own. The two
  tools are only offered with `logins:write` **and** `approvals:decide`, and the assistant is told to act only on the explicit
  wish of a human.

A token for AI assistants also creates no webhook, gives none a new address or signing secret, and does not see the reason
of a login lock (free text of an administrator).

**Money is released only with `approvals:decide`** – for every token: `approve_expense_claim` (and taking the approval back, `cancel_expense_claim_approval`),
`pay_expense_claims` (and cancelling a cash payout, `cancel_cash_payout`), `pay_supplier_invoice(s)` are offered and allowed only with `finance:write` **and** `approvals:decide`;
`book_outgoing_payment` with `kind` `supplier_invoice`, `expense_claims`, `refund` or `overpaid` needs it as well; so does `mark_refund_done`; booking deposits into the result is a
decision about money too: `write_off_deferrals` is offered only with it, and `cancel_event` with `deposits_into_result` needs it. **SEPA files need `finance:sepa`**, which a human
gives a token when creating it: without it `pay_expense_claims` from a bank account only records the payout as *already
transferred* (a day up to today) and `way` `sepa` is refused (403), as is `pay_supplier_invoice(s)` with `sepa`. The assistant is told to make a file only on the
explicit wish of the human. Booking back a payout that came back (`return_expense_payout`) and ignoring an incoming
payment (`ignore_payment`) release no money and need `finance:write` only, like `reverse_supplier_payment` and
`ignore_outgoing_payment`; a claim that is approved again after a return needs `approvals:decide` to be paid out anew.

**Health data follow the token and the setting "AI processing allowed".** `health:read` and `health:write`
count only with the switch *Health data* of the token, and for a token for AI assistants only while the setting is
"All data". Otherwise

- `get_event_list` refuses the confidential lists (emergency contacts, changes, own lists with health data), and `list_event_lists` does not name them;
- `get_emergency_contacts` and `save_emergency_contacts` are refused;
- `start_event_folder_job`, `get_event_folder_job`, `continue_event_folder_job`, `download_event_folder_job` and `download_event_folder` are
  not offered, `export_event_list` refuses the confidential lists, and an event folder an assistant started fails at its next
  block;
- `get_person_form` leaves out the answers to confidential questions (their fields are named in `hidden`), and
  `update_person_form` refuses to write them;
- `export_person_data` is refused when the export holds answers to confidential questions or emergency contacts
  the person entered;
- `list_public_submissions` never shows answers to confidential questions, with any setting.

With the switch and "All data" the scopes count, and every read of confidential data is recorded in the audit log.

**The accounting asks twice.** `reopen_period` is refused without `confirm` `true` and names the periods that would be
reopened with it; `delete_cost_center` needs `move_to` as soon as bookings or documents name the cost centre. The
assistant is told to show the human `close_period_preview` before `close_period` and the lines before `create_booking`;
`close_period`, `reopen_period`, `reverse_booking` and the deleting tools are marked destructive.

**Things that cannot be undone need their own scope and a human.** `anonymise_person` needs `privacy:write`
(nothing else includes it), and the assistant is told to call it with `preview` first and to act only after the
approval of a human; the same holds for `merge_duplicates`, `cancel_invoice`, `issue_invoice` and the tools that
delete.

Requirements:

1. *Administration → Global settings → AI assistants*: **AI processing allowed** must not be "None" (with "None" a token for
   AI assistants is refused in the REST API as well). With "Non-confidential data", health data stay unavailable
   to it even with the scope `health:read` and the switch *Health data*.
   Only allow what your privacy policy and a data processing agreement with the AI provider cover.
2. A token with **May be used by AI assistants (MCP)** switched on, and only the scopes the assistant needs (and the switch
   *Health data* only if it has to read them).
   The assistant only sees the tools its scopes allow.

Example configuration of an MCP client (the exact format depends on the client):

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

Recommendation: give an AI assistant `automations:run` but not `approvals:decide` – it can prepare runs, the
approvers decide by e-mail – and leave *Send mails only after approval* on: then no mail leaves Kasmin that nobody has read. Give it `automations:write` only if it should set up automations; without
`approvals:decide` the approvals stay as they are and no money is released. Give `finance:write`, `finance:sepa`, `privacy:write`, `settings:write`,
`roles:write` and `logins:write` only for the task at hand and with an expiry date: with them an assistant can issue and cancel
invoices, anonymise people, change settings and lock logins without a second person.

## Import with an AI assistant

Moving from another program (a spreadsheet, Webling, another association software) is mostly mapping work: which column is
which field, who is the legal guardian of whom, which rows are duplicates, which values have to be translated. An AI
assistant connected to Kasmin via **MCP** (or a script using the REST API) can do most of it: read your files, map them, run
dry runs, explain the result to you – and import only after you agreed. Kasmin itself decides nothing differently for an AI
assistant: the same import, the same checks, the same rollback as in the [import wizard](../people/import.md) (see
[Data migration and import](../people/import.md) for all ways).

### Respect your privacy policy first

A migration passes personal data to the AI service. Before you start, check:

- [ ] **Legal basis and privacy policy**: does your privacy policy allow processing member data with this AI
      service (provider, country, purpose)? If not, update it first or do the migration without AI.
- [ ] **Data processing agreement** with the AI provider (in the EU: Art. 28 GDPR), and the provider does not use
      your data for training.
- [ ] **Data minimisation**: export only the fields you migrate; leave out what Kasmin does not need.
- [ ] **Health data** (allergies, medication …) are **not** passed to the AI unless your organisation
      explicitly decided so. Import them separately (e.g. let the legal guardians enter them in the portal).
- [ ] **Setting** *AI processing allowed* in Kasmin: "Non-confidential data" for a normal migration.
- [ ] **Token** for the assistant: MCP switched on, only `people:read`, `events:read`, `import:write` (plus what you
      really need), a short expiry; revoke it after the migration.
- [ ] Delete the export files and the AI conversation when you are done, as far as your provider allows.

### What you need

1. **An API token for the assistant.** How to create one, the scopes and the switch *May be used by AI assistants (MCP)*:
   [REST API, MCP and webhooks → API tokens](tokens.md#api-tokens). For an import of people tick `import:write`,
   `people:read` and `events:read` (to check names, groups and events), switch on *May be used by AI assistants* and choose
   an expiry of a few days. Not needed: health data, `people:write`, anything about money.
2. **The setting** *Global settings → AI assistants → AI processing allowed*: "Non-confidential data" (with "None" every
   token for AI assistants is refused).
3. **An AI assistant that speaks MCP and can read your files** – a desktop app that may open files on your computer, or a
   chat in which you attach the files. Add Kasmin as a remote MCP server: address `https://your-kasmin.example/mcp`, header
   `Authorization: Bearer kas_…` (the token of step 1). Where exactly that is entered depends on the assistant; MCP itself is
   described in [MCP for AI assistants](#mcp-for-ai-assistants).
4. **Your files**: CSV or Excel (XLSX), also several tables or sheets. An assistant that cannot read Excel gets each sheet
   saved as CSV (UTF-8).

### Step by step: local files and Excel tables

```text
your files ──► AI assistant ──(MCP: import_preview)──► Kasmin: dry run, nothing changed
                  │   ▲                                       │
                  │   └──────── errors, families ◄────────────┘
                  ▼
            mapping table + list of problems ──► you check and decide
                  │
                  ▼  "import"
            (MCP: import_people) ──► Kasmin: batch 17, created 287, updated 0, refused 3
                  │
                  ▼  if needed: rollback_import 17
```

1. **Prepare the files**: one table per kind (people, past participations). Remove columns Kasmin does not need. Keep a
   column with a stable id of the old system (member number) – it becomes `source_id`, and a later import updates instead of
   doubling.
2. **Connect** the assistant (above) and let it call `whoami`: it shows the scopes of the token – check that only the ones of
   step 1 are there.
3. **Give it the files and the example prompt below.** It reads the columns, maps them to the
   [import fields](../people/import.md#fields), translates values (dates `03.04.2015` → `2015-04-03`, `w`/`m` →
   `female`/`male`, `Mama: Anna Huber` → `guardian1_first_name` + `guardian1_last_name`) and shows you the mapping as a table.
4. **Dry run**: it calls `import_preview` with a stable source name (e.g. `old-list`) and the rows. Kasmin answers per row
   *create*, *update* or *error* with the reason, and with family suggestions (*high*: the same e-mail address or phone;
   *medium*: only the same names or the same address).
5. **Review together**: let it list the errors and the *medium* family suggestions and propose corrections (a `family` key for
   siblings, a fixed date). Correct the source or let it correct the rows; run the dry run again until it is clean.
6. **Import**: only after your explicit "import" it calls `import_people`. A long import answers *running*; it calls
   `continue_import` until the batch is *imported* (or the cron job finishes it).
7. **Check** a few children in Kasmin: the legal guardian (who pays), the emergency contacts, the address, the groups.
8. If something went wrong: `rollback_import` (or *People → Imports → Roll back*), correct, import again.
9. While both systems run in parallel, repeat steps 4–7 with the **same source name**; rows are updated, not doubled.
10. When you are done: revoke the token (*Administration → API tokens*), delete the conversation and the files as far as your
    provider allows.

### Example prompt

Copy it into the assistant together with the files and adapt the parts in angle brackets:

```text
You help me move our members to Kasmin. Kasmin is connected as MCP server; use only its tools.

Files: <members.xlsx> (sheet "Members"), <camps.csv> (past camps).

1. Call whoami and tell me the scopes of the token. If it has more than import:write, people:read and events:read, stop.
2. Read the files. Map every column to the import fields of Kasmin (first_name, last_name, birth_date, gender, email,
   mobile, street, postal_code, city, guardian1_first_name, guardian1_last_name, guardian1_email, guardian1_mobile,
   guardian2_…, groups, membership_type, membership_start, participations, source_id). Use the column <Member no.> as
   source_id. Show me the mapping as a table: column → field, with three example values. Leave out columns with health
   data (allergies, medication, diet) completely – do not even read their values into the rows.
3. Translate values: dates to YYYY-MM-DD, gender w/m/d to female/male/diverse, "Yes"/"No" to yes/no; split
   full names of legal guardians into first and last name. List every value you could not translate.
4. Call import_preview with source "<old-list>". Show me: the number of rows to create, to update and with errors; every
   error with row, name and reason; every family suggestion with confidence "medium".
5. Propose corrections, but change nothing in Kasmin. Wait for my answer.
6. Only when I write "import": call import_people with the same source and the corrected rows, then continue_import until
   the batch is imported, and tell me the number of the batch and what was created, updated and refused.
Never call rollback_import or any other tool that changes data without asking me first.
```

### Further example prompts

- "Here is our member list as CSV. Map the columns to Kasmin's import fields and show me the mapping as a table.
  Don't import anything yet."
- "Run import_preview with source `old-list`. List all rows with errors and all family suggestions with
  confidence medium, and tell me what you would change."
- "The preview looks good – import it with import_people and tell me the batch number."
- "Roll back batch 12, we used the wrong file."
- "In the sheet *Camps 2024* every row is a child with the camp it attended. Check with list_events that the events exist,
  then build the column participations (`<title>:Child:attended`) for the people we imported with source `old-list`."

### Without an AI: the REST API

A script does the same through the REST API with a token without the AI switch (scope `import:write`):

```sh
curl -H "Authorization: Bearer kas_…" -H "Content-Type: application/json" \
  -d '{"source": "old-list", "rows": [{"source_id": "17", "first_name": "Kim", "last_name": "Huber",
       "birth_date": "2015-04-03", "guardian1_first_name": "Anna", "guardian1_last_name": "Huber",
       "guardian1_email": "anna.huber@example.org"}]}' \
  https://your-kasmin.example/api/v1/imports/people/preview
```

`POST /api/v1/imports/people` with the same body imports; at most 5,000 rows per request. Details:
[REST API → Import](rest.md#import-settings-and-audit-log).

### Limits

- **The assistant prepares, Kasmin decides.** Everything an assistant sends goes through the same checks as the wizard: a
  wrong date or a group with rules refuses the row, a token without the right to a custom field cannot fill it. What the
  assistant maps wrongly (a column of the mobile number as `email`) Kasmin cannot know – check the mapping table.
- **At most 5,000 rows per call**; the assistant splits larger files (each call is a batch of its own, each can be rolled back).
- **No health data** through the import (also not with the switch of the token).
- **The files go to the AI provider.** That is the reason for the checklist above; without an agreement use the
  [import wizard](../people/import.md#import-wizard) – it reads the file in Kasmin only.
- **Answers of an assistant can be wrong.** Kasmin shows the true numbers in *People → Imports*; the audit log records every
  call with the token as actor (`mcp`).
