# Data protection: deletion, retention, audit log

## Privacy policy on public forms

*Administration → Organisation → Address of the privacy policy*, e.g. `https://www.example.org/privacy`. Every
public form and the sign-up ask for the tick *I have read the privacy policy and agree …*; with the address, the words
*privacy policy* link it (in a new tab, so nothing typed is lost). While the address is missing, the text has no link and the
[system status](system.md#system-status) shows a **warning**. REST/MCP: `privacy_policy_url` in `PATCH /settings` /
`update_settings`. More: [Public forms and portal](../events/registration.md#privacy-policy-and-organisation).

*Administration → Organisation → Logo*: a PNG or JPG (at most 1 MB) shown in the head of the portal and of the public forms
next to the name of the organisation, in every mail and on documents whose template shows it – visible to everybody. *Country
of the organisation* is proposed as the country of a new person. REST/MCP: `logo` (base64) and `organisation_country`
([details](../events/registration.md#the-logo)).

## Deletion requests

People can request the deletion of their data with the link in every mail, or in the portal: *Delete my data*, with the
checkbox "Yes, I ask for the deletion of my data." (this needs a full login, not the link of a mail; afterwards the portal shows
the date of the request). A person whose login is locked asks by mail or letter – its rights under the GDPR stay
([Login](login.md#emergency-lock)).

*Administration → Deletion and retention* lists the open requests, from the link and from the portal alike. **Review** shows what
will be deleted (contact data, address, login, form answers incl. safety sheets, [custom fields](../people/person-fields.md) incl. the
member number, the emergency contacts the person entered, mails, links to legal guardians and children, group links) and what must
be kept, with the reason:

- invoices within the legal retention period (setting, default 7 years) – the name stays on the invoice;
- participations, anonymised, for statistics (year of birth, role, year);
- consents as proof (newsletter, deletion request, and the consent to a
  [membership for the duration of an event](../people/memberships.md#the-consent) with its text, time and who gave it) – they stay
  with the anonymised person;
- the audit log, which cannot be changed and records the anonymisation. **Older entries can still contain the previous
  name** (e.g. a name change); database backups contain the data until they are deleted.

Names are also removed from import records, automation plans, notifications, webhook deliveries and from
invoices whose retention period is over – as are name, IBAN and reference of the lines of bank statements that paid the
person (expense claims, refunds) once their retention period is over. People with an active role must lose
it first.

**Anonymise now** replaces the name, reduces the date of birth to the year and deletes the rest – also the login: every field of
it (remembered devices, last login, lock), and all sessions, links in mails, login codes and API tokens
end at once. It cannot be undone. Inform the person yourself. Answers given once for the family go to another child of the
same legal guardian in the same event, otherwise they are deleted (see [Children and their legal guardian](../people/families.md)).
The name and the e-mail address of the person also leave the reports of the
[update history](#anonymising-a-person).

**Not while the person is still a legal guardian**: its children would have none afterwards. The
page, REST and MCP (also the preview, in `refused`) say for whom and what to do, e.g. *This person is still the legal guardian
of Kim Ash, Lou Ash … First enter another legal guardian on the page of each child ("Change the legal guardian"), then
anonymise.* Example: Alex asks for deletion, Kim (10) and Lou (8) live with Sam. The secretary opens Kim's page, *Change the
legal guardian* → Sam, the same for Lou; then Alex can be anonymised. A guardianship ends by itself at the age set under
*Organisation → Children and legal guardians* (standard 18), so a legal guardian of grown-up children is anonymised at once. The
retention of the safety sheets deletes answers only and anonymises nobody.

The **copy of the data** (*People → (person) → Download data*, in the portal *Copy of my data*) holds the person and the children
it is the legal guardian of, each with address and legal guardian, its legal guardian, the emergency contacts it
entered and the invoices it pays. Its section `login` holds the login addresses with the time of their confirmation, the last
login, and a lock with its time and reason. Its section `consents`
holds every consent with kind, time, source and text – also the consents to a membership for the duration of an event (kind
`event_membership`, with the event, `source` *self* or *other* and who gave it, e.g. a legal guardian).

**Emergency contacts without a login** (e.g. grandparents on a safety sheet) have their own right of access too. Their
e-mail address is optional; the safety sheet explains it with one sentence only: *Optional. Only needed so that the person can
request access to their data (GDPR) without an ID document.* A request from exactly this address can be answered without
asking for an ID document; without an address, check the identity as usual. The address is not used for anything else.

## Spaces at the beginning and end of input

Kasmin removes spaces, tabs, line breaks and invisible characters (no-break space, zero-width space, the byte order mark of a
spreadsheet) at the **beginning and end** of everything that is entered – on every way in: the admin interface, the portal,
public forms and sign-up, the REST API and MCP, the import of people (also from Webling), the bank import (name and purpose)
and the values of [custom fields](../people/person-fields.md). Text inside a value stays as it is; a text of several lines loses only
the empty lines around it.

Why: `Kim ` with a space at the end is a different name from `Kim` – it is sorted elsewhere, a search for duplicates misses
it, and an e-mail address with a space is not found at login. Other software that did not trim led to exactly such errors.

| Entered | Stored |
|---|---|
| `␣Kim␣` | `Kim` |
| `anna@example.org␣` (copied with a space) | `anna@example.org` |
| `First line↵Second line↵↵` | `First line↵Second line` |

**Not trimmed**, because a space can be part of the value:

- passwords and passphrases (mail server, backup encryption, the key backup) – but the **API key of Webling** in the import is
  trimmed: such a key never has a space, and one copied with a space at its end was refused by Webling;
- the texts *then this text* and *otherwise this text* of a condition (*Insert condition*) in a mail template: they are put
  into a sentence, and `␣and your sibling` needs its space;
- mail templates and mailings in the editor (their HTML is kept as written).

While you type, nothing changes in the field; the value is trimmed when it is saved. A field that only contains spaces counts
as empty (a required name is then missing).

## Retention of confidential data

Answers of forms with health or identity data (e.g. the safety sheet) are deleted automatically every night when the
person's last event ended more than the configured number of years ago (default 7, *Administration → Organisation →
Retention*), unless the person is registered for an upcoming event. The page shows what is due and can
run it at once; every deletion is logged. Command line: `php artisan kasmin:privacy:retention [--dry-run]`.

## Receipts and IBAN copies of the accounting

Receipt files of expense claims and typed bookings (default 7 years) and the IBAN copies in paid expense claims (default:
as soon as the bank statement confirms the payout, at the latest after 60 days) have retention periods of their own in *Finance → Settings → Accounting*; only the
files and copies are deleted, never bookings. See [Accounting](../accounting/chart-of-accounts.md#retention-of-receipts-and-iban-copies).

## Audit log

*Administration → Audit log* (administrators, and roles with the permission *Audit log*): every change, login, mail, export,
API/MCP call that writes, automation run and anonymisation, with time, actor (person, API token, MCP, automation, system), object,
IP address and request id. Filter by category, action (e.g. `login.`), actor and date. The log cannot be changed or deleted. People are
the actor type `person`. The login writes, among others,
`login.succeeded`, `login.failed`, `address.confirmed_by_login`, `login.locked` and `login.unlocked` (with the reason or note),
`login.early_allowed` and `login.early_withdrawn` ([Login](login.md)).

Reading the accounting is logged where data leaves Kasmin or a receipt is opened: `accounting.report_exported` (a report as Excel,
CSV or PDF), `accounting.report_pack_created` (the report pack for the audit), `accounting.journal_exported` (the export for the tax
adviser, with its layout and whether names were included), `journal.receipt_viewed`, `expense_claim.receipt_viewed` and
`supplier_invoice.receipt_viewed`; through the REST API and MCP also every PDF of an invoice (`invoice.pdf_downloaded`), document
of an event (`event.document_downloaded`) and letters or labels PDF (`letters.pdf_downloaded`, `labels.pdf_downloaded`), see
[API](../api/ai-assistants.md#files-over-mcp). The role
*Auditor* reads only the part of the log about the accounting – the category *Finance and accounting* –, not the logins, IP
addresses and changes of people (see [Roles and permissions](roles.md#auditors)).

### Categories of the audit log

Every entry has **exactly one category**. Kasmin gives it when the entry is written, from its action, and it never changes. The list
filters by category (*Category*, several at once), the details show it, and the permission *Audit log* of a role counts for the
categories of the areas the role may see ([Roles and permissions](roles.md#audit-log-the-categories-of-the-areas)).

| No. | Category (key) | What belongs to it – examples of actions |
|---|---|---|
| 1 | Login and security (`security`) | logins and logouts (`login.succeeded`, `login.failed`, `logout`), login addresses (`address.changed`), API tokens (`api.token_created`, `api.auth_failed`), roles and who has them (`Role.updated`, `RoleAssignment.created`), *view as* in the portal, saving the key of the installation (`system.key_shown`, `system.key_downloaded`) |
| 2 | People and memberships (`people`) | people and their contact data (`Person.updated`, `ContactPoint.created`), legal guardians, groups and their members, memberships and membership types, custom fields, duplicates merged, imports of people |
| 3 | Events and registrations (`events`) | events, series, prices and instalments, registrations and their status (`Participation.updated`, `participation.offered`), waitlists, divisions, lists without health data (`list.exported`), statistics |
| 4 | Forms (`forms`) | forms and their fields, forms without confidential fields filled in (`form.saved`), public forms |
| 5 | Health data (`health`) | reading and changing safety sheets and health data: forms with confidential fields saved or opened (`form.saved`, `form.viewed`), lists with health data seen or exported (`list.viewed`, `list.exported`), the event folder, emergency contacts (`EmergencyContact.created`, `person.emergency_contacts_viewed`), reminders for missing safety sheets |
| 6 | Finance and accounting (`finance`) | invoices, payments, refunds, bookings (`journal.posted`), periods, budgets (`Budget.created`, `period.budgets_copied`), chart of accounts, cost centres, funds, expense claims, suppliers, fixed assets, bank reconciliation, reports and exports (`accounting.report_exported`), receipts opened, templates of invoices and letters (`DocumentTemplate.updated`) |
| 7 | Mail and mailings (`mail`) | mail templates, mailings, failed mails and undeliverable addresses, the newsletter and its subscriptions |
| 8 | Automations and approvals (`automations`) | automations changed, runs requested, approved, denied and executed (`automation.executed`) |
| 9 | Data protection (`privacy`) | consents, deletion requests, data exports of a person (`privacy.data_exported`), anonymisations, deletions after the retention |
| 10 | Settings and system (`system`) | settings, mail accounts and senders, backups, updates (`system.updated`), webhooks and every action Kasmin does not know (e.g. of an older version) |

Two actions depend on what they are about, as the entry says:

- **Confidential data:** saving a form and confirming it unchanged is *Forms* – but *Health data* when the form has
  confidential fields (the safety sheet). Exporting a list is *Events* – but *Health data* for a confidential list (emergency contacts, kitchen …).
- **Exports of a table** (`table.exported`) belong to the area of the page: the export of the invoices to *Finance and accounting*, of
  the people to *People and memberships*; an export of the audit log itself is *Settings and system*.

Example: a role sees only *Finance and accounting* and *Data protection*. Of these five entries it sees the second, third and fifth:

```text
10:02  login.succeeded                       1 Login and security         ✗ not shown
10:05  journal.posted (B-2027-41)            6 Finance and accounting     ✓
10:09  table.exported (invoices)             6 Finance and accounting     ✓
10:12  form.saved (safety sheet)             5 Health data                ✗ not shown
10:15  privacy.data_exported                 9 Data protection            ✓
```

REST and MCP: `GET /audit?category=finance` (one or several keys, separated by commas or as `category[]=…`; `read_audit_log` with
`category`); every entry has its `category`. Unknown keys are refused (422).

**Limitations:** the categories are a fixed list – they cannot be renamed or added to in the admin interface. Which action has which
category is set in one place of the code (`App\Support\Audit\AuditCategories`); a test makes sure that every action Kasmin writes
has one. The person page (*Timeline*) follows the same rule for everything it takes from the audit log – changes of registrations,
logins and other changes of the person: only who may read the audit log sees them, and only of its categories (example: a role
with the audit log for *Events* sees the status changes of registrations, not the logins). Groups, mails, invoices and forms in
the timeline follow the permissions of their areas.

**Leader.** A role that counts for the own events only never opens the page *Audit log*. Its permission *Audit log*
counts in the timeline for the registrations of its own events: the standard role *Leader* has it for *Events and
registrations*, so a leader of *Holiday camp 2027* sees on the page of Kim "Holiday camp 2027: Registered → Confirmed", but not
Kim's logins and nothing of other events.

The log itself holds personal data, so it is kept short: after 30 days the IP address is cut to its network part and the browser to
its kind (e.g. "Firefox, Windows"), and entries older than 10 years are deleted by the nightly job. Both periods are set under
*Administration → Organisation → Retention* (0 = never).

## Consents and opt-outs

Kasmin keeps every newsletter consent, opt-out, deletion request and completed deletion with date and source as proof. The
person page shows the latest ones (*Consents and opt-outs*, with the area *Privacy and consents*); who gets the newsletter, the filter
*Newsletter* of the list of people; all of them the data copy of the person and REST `GET /consents`.

## Update history

> German version: [docs/de/administration/privacy.md](../de/administration/privacy.md).

Kasmin keeps every update of an installation with its report. The short version is in
[Updates](../installation/upgrading.md#update-history).

### One place that writes it

Every way of updating ends in `kasmin:upgrade`, so that command writes the entry – after the migrations, or when it stops:

```text
  automatic update     cron job → files replaced → finish step → kasmin:upgrade   kind: automatic
  update in Kasmin     page or hook of a pipeline → finish step → kasmin:upgrade   kind: self_update
  files by hand        upgrade page after login, or kasmin:upgrade on the shell    kind: manual
```

An entry holds `from_version` (the version the database had; empty when unknown), `to_version`, `kind`, `status` (`done` or
`failed`), `started_at` (the start of an automatic update or of an update in Kasmin), `finished_at` and the lines of the report
in the language of the installation: the name of the backup file (not its path), *Database is at version …*, and what
the migrations changed in the data (for example how many values were trimmed, or which people now have the same address).
Running `kasmin:upgrade` again without a change writes nothing. A failed update is written with the
kind of the error only – an error of the database can quote values; the log has the details. The changes of the versions in
between are not stored: the page reads them from `CHANGELOG.md` of the installed version.

The table `update_history` is never cleaned up; an entry is a few hundred bytes, a weekly update fills a few kilobytes a year.

### Who sees it

The report can name people (see [Anonymising a person](#anonymising-a-person)). The page *Updates* is only for administrators (the role *Administrator*), and so is the history:

- REST `GET /system/updates` (`audit:read`; every token belongs to an administrator), newest first, `limit` 1–500 (100);
- MCP `list_update_history` passes it through.

### Anonymising a person

The anonymisation of a person (page, REST, MCP: `Privacy::anonymise()`) also cleans the stored reports: every
mention of the person becomes *Anonymised #&lt;id&gt;*, in every entry, in one go within the anonymisation.

| What is replaced | Example in a report | Becomes |
|---|---|---|
| a name with the number of the person, also an older spelling | `Zoë Quil (#4)` | `Anonymised #4` |
| the current full name, in any capitals | `ZOE QUILL` | `Anonymised #4` |
| each e-mail address of the person, in any capitals, as a whole address | `Zoe.Quill@example.org` | `Anonymised #4` |

What stays, so that no data of others is touched:

- the name of another person, also one with the same name: `Zoe Quill (#9)` stays (a name followed by another number is not
  the person);
- an address only as a whole: `xzoe.quill@example.org` or `zoe.quill@example.org.at` stay;
- an address that another person has in another spelling (the report *e-mail addresses in small letters* lists exactly such
  addresses): it is also the address of the other person; the name of the anonymised person next to it goes;
- `#4` without a name (e.g. *people: #4, #9*) – a number names nobody once the person is anonymised.

The reports name no postal addresses or phone numbers, so there is nothing of those to replace.
