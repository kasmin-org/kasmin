# Data protection: deletion, retention, audit log

## Privacy policy on public forms

*Administration → Organisation → Address of the privacy policy* (since N9a), e.g. `https://www.example.org/privacy`. Every
public form and the sign-up ask for the tick *I have read the privacy policy and agree …*; with the address, the words
*privacy policy* link it (in a new tab, so nothing typed is lost). While the address is missing, the text has no link and the
[system status](system.md#system-status) shows a **warning**. REST/MCP: `privacy_policy_url` in `PATCH /settings` /
`update_settings`. More: [Public forms and portal](../operations/public-forms.md#privacy-policy-and-organisation-g38).

*Administration → Organisation → Public logo* (since N9b): a PNG, JPG or WebP (at most 1 MB) shown in the head of the portal and
of the public forms next to the name of the organisation – visible to everybody, unlike the logo of the mails. *Country of the
organisation* is proposed as the country of a new person. REST/MCP: `public_logo` (base64) and `organisation_country`
([details](../operations/public-forms.md#the-public-logo-247b)).

## Deletion requests

People can request the deletion of their data with the link in every mail, or in the portal: *Delete my data*, with the
checkbox "Yes, I ask for the deletion of my data." (this needs a full login, not the link of a mail; afterwards the portal shows
the date of the request). A person whose login is locked asks by mail or letter – its rights under the GDPR stay
([Login](login.md#emergency-lock)).

*Administration → Deletion and retention* lists the open requests, from the link and from the portal alike. **Review** shows what
will be deleted (contact data, address, login, form answers incl. safety sheets, [custom fields](person-fields.md) incl. the
member number, the emergency contacts the person entered, mails, links to legal guardians and children, group links) and what must
be kept, with the reason:

- invoices within the legal retention period (setting, default 7 years) – the name stays on the invoice;
- participations, anonymised, for statistics (year of birth, role, year);
- consents as proof (newsletter, deletion request, and the consent to a
  [membership for the duration of an event](event-memberships.md#the-consent) with its text, time and who gave it) – they stay
  with the anonymised person;
- the audit log, which cannot be changed and records the anonymisation. **Older entries can still contain the previous
  name** (e.g. a name change); database backups contain the data until they are deleted.

Names are also removed from import records, automation plans, notifications, webhook deliveries, replies and from
invoices whose retention period is over – as are name, IBAN and reference of the lines of bank statements that paid the
person (expense claims, advances, refunds) once their retention period is over. People with an active role must lose
it first.

**Anonymise now** replaces the name, reduces the date of birth to the year and deletes the rest – also the login: every field of
it (remembered devices, second factor, last login, lock, early login), and all sessions, links in mails, login codes and API tokens
end at once. It cannot be undone. Inform the person yourself. Answers given once for the family go to another child of the
same legal guardian in the same event, otherwise they are deleted (see [Children and their legal guardian](families.md)).
Since N8 the name and the e-mail address of the person also leave the reports of the
[update history](../operations/update-history.md#anonymising-a-person).

**Not while the person is still a legal guardian** (review 0.44, 4B; package 09): its children would have none afterwards. The
page, REST and MCP (also the preview, in `refused`) say for whom and what to do, e.g. *This person is still the legal guardian
of Kim Ash, Lou Ash … First enter another legal guardian on the page of each child ("Change the legal guardian"), then
anonymise.* Example: Alex asks for deletion, Kim (10) and Lou (8) live with Sam. The secretary opens Kim's page, *Change the
legal guardian* → Sam, the same for Lou; then Alex can be anonymised. A guardianship ends by itself at the age set under
*Organisation → Children and legal guardians* (standard 18), so a legal guardian of grown-up children is anonymised at once. The
retention of the safety sheets deletes answers only and anonymises nobody.

The **copy of the data** (*People → (person) → Download data*, in the portal *Copy of my data*) holds the person and the children
it is the legal guardian of, each with address and legal guardian, its legal guardian, the emergency contacts it
entered and the invoices it pays. Its section `login` holds the login addresses with the time of their confirmation, the last
login, whether a second factor is used, a lock with its time and reason, and an early login of a child. Its section `consents`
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
and the values of [custom fields](person-fields.md). Text inside a value stays as it is; a text of several lines loses only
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
  trimmed (package 12c): such a key never has a space, and one copied with a space at its end was refused by Webling;
- the texts *then this text* and *otherwise this text* of a condition (*Insert condition*) in a mail template: they are put
  into a sentence, and `␣and your sibling` needs its space;
- mail templates and mailings in the editor (their HTML is kept as written).

While you type, nothing changes in the field; the value is trimmed when it is saved. A field that only contains spaces counts
as empty (a required name is then missing).

**Values stored before** are cleaned once by the update that brings this rule: names and addresses, e-mail addresses and phone
numbers, emergency contacts, custom fields, form answers (also the encrypted ones) and bank lines. The report of the update
names how many values changed ([Upgrading](upgrading.md)). A value is **left as it is** when the trimmed one would be the
same as another e-mail address or another value of a unique field (e.g. `M-1␣` next to `M-1`); the report names these people
(`#id`, as in the address `/admin/people/id`) – merge the duplicates or correct the value by hand. Encrypted answers that
cannot be read with the key of the installation are counted and left as well.

## Retention of confidential data

Answers of forms with health or identity data (e.g. the safety sheet) are deleted automatically every night when the
person's last event ended more than the configured number of years ago (default 7, *Administration → Organisation →
Retention*), unless the person is registered for an upcoming event. The page shows what is due and can
run it at once; every deletion is logged. Command line: `php artisan kasmin:privacy:retention [--dry-run]`.

## Receipts and IBAN copies of the accounting

Receipt files of expense claims and typed bookings (default 7 years) and the IBAN copies in paid expense claims (default:
as soon as the bank statement confirms the payout, at the latest after 60 days) have retention periods of their own in *Finance → Settings → Accounting*; only the
files and copies are deleted, never bookings. See [Accounting](accounting.md#retention-of-receipts-and-iban-copies).

## Audit log

*Administration → Audit log* (administrators, and roles with the permission *Audit log*): every change, login, mail, export,
API/MCP call that writes, automation run and anonymisation, with time, actor (person, API token, MCP, automation, system), object,
IP address and request id. Filter by category, action (e.g. `login.`), actor and date. The log cannot be changed or deleted. People are
the actor type `person` (up to 0.33 `user`; the update to 0.34 changed the old entries). The login writes, among others,
`login.succeeded`, `login.failed`, `address.confirmed_by_login`, `login.locked` and `login.unlocked` (with the reason or note),
`login.early_allowed` and `login.early_withdrawn` ([Login](login.md)).

Reading the accounting is logged where data leaves Kasmin or a receipt is opened: `accounting.report_exported` (a report as Excel,
CSV or PDF), `accounting.report_pack_created` (the report pack for the audit), `accounting.journal_exported` (the export for the tax
adviser, with its layout and whether names were included), `journal.receipt_viewed`, `expense_claim.receipt_viewed` and
`supplier_invoice.receipt_viewed`; through the REST API and MCP also every PDF of an invoice (`invoice.pdf_downloaded`), document
of an event (`event.document_downloaded`) and letters or labels PDF (`letters.pdf_downloaded`, `labels.pdf_downloaded`) –
package 12c, [API](api.md#files-over-mcp-package-05). The role
*Auditor* does not read the log itself: it holds logins, IP addresses and changes of people that are not part of the accounting. The
role *Auditor with audit log* reads the part of the log about the accounting – the category *Finance and accounting* (see
[Roles and permissions](roles.md#auditors)).

### Categories of the audit log

Every entry has **exactly one category**. Kasmin gives it when the entry is written, from its action, and it never changes. The list
filters by category (*Category*, several at once), the details show it, and the permission *Audit log* of a role can count for some
categories only ([Roles and permissions](roles.md#audit-log-all-or-selected-categories)).

| No. | Category (key) | What belongs to it – examples of actions |
|---|---|---|
| 1 | Login and security (`security`) | logins and logouts (`login.succeeded`, `login.failed`, `logout`), second factor, login addresses (`address.changed`), API tokens (`api.token_created`, `api.auth_failed`), roles and who has them (`Role.updated`, `RoleAssignment.created`), *view as* in the portal, saving the key of the installation (`system.key_shown`, `system.key_downloaded`) |
| 2 | People and memberships (`people`) | people and their contact data (`Person.updated`, `ContactPoint.created`), legal guardians, groups and their members, memberships and membership types, custom fields, duplicates merged, imports of people |
| 3 | Events and registrations (`events`) | events, series, prices and instalments, registration rounds, registrations and their status (`Participation.updated`, `participation.offered`), waitlists, divisions, lists without health data (`list.exported`), statistics |
| 4 | Forms (`forms`) | forms and their fields, forms without confidential fields filled in (`form.saved`), public forms |
| 5 | Safety data (`safety`) | reading and changing safety sheets and health data: forms with confidential fields saved or opened (`form.saved`, `form.viewed`), lists with health data seen or exported (`list.viewed`, `list.exported`), the camp folder, emergency contacts (`EmergencyContact.created`, `person.emergency_contacts_viewed`), reminders for missing safety sheets |
| 6 | Finance and accounting (`finance`) | invoices, payments, refunds, bookings (`journal.posted`), periods, budgets (`Budget.created`, `period.budgets_copied`), chart of accounts, cost centres, funds, expense claims, advances, suppliers, fixed assets, bank reconciliation, reports and exports (`accounting.report_exported`), receipts opened, templates of invoices and letters (`DocumentTemplate.updated`) |
| 7 | Mail and mailings (`mail`) | mail templates, mail accounts and senders, mailings, failed mails and undeliverable addresses, the newsletter and its subscriptions |
| 8 | Automations and approvals (`automations`) | automations changed, runs requested, approved, denied and executed (`automation.executed`) |
| 9 | Data protection (`privacy`) | consents, deletion requests, data exports of a person (`privacy.data_exported`), anonymisations, deletions after the retention |
| 10 | Settings and system (`system`) | settings, backups, updates (`system.updated`), webhooks, configuration imported, and every action Kasmin does not know (e.g. of an older version) |

Two actions depend on what they are about, as the entry says:

- **Confidential data:** saving a form, confirming it unchanged and sending its summary is *Forms* – but *Safety data* when the form has
  confidential fields (the safety sheet). Exporting a list is *Events* – but *Safety data* for a list with health data (kitchen, medical,
  medication, emergency …).
- **Exports of a table** (`table.exported`) belong to the area of the page: the export of the invoices to *Finance and accounting*, of
  the people to *People and memberships*; an export of the audit log itself is *Settings and system*.

Example: a role sees only *Finance and accounting* and *Data protection*. Of these five entries it sees the second, third and fifth:

```text
10:02  login.succeeded                       1 Login and security         ✗ not shown
10:05  journal.posted (B-2027-41)            6 Finance and accounting     ✓
10:09  table.exported (invoices)             6 Finance and accounting     ✓
10:12  form.saved (safety sheet)             5 Safety data                ✗ not shown
10:15  privacy.data_exported                 9 Data protection            ✓
```

**Existing entries:** the update to 0.34 gives every entry that is there its category, by the same list; saved safety sheets and
exported lists with health data become *Safety data*. Entries with an action Kasmin no longer knows become *Settings and system*.

REST and MCP: `GET /audit?category=finance` (one or several keys, separated by commas or as `category[]=…`; `read_audit_log` with
`category`); every entry has its `category`. Unknown keys are refused (422).

**Limitations:** the categories are a fixed list – they cannot be renamed or added to in the admin interface. Which action has which
category is set in one place of the code (`App\Support\Audit\AuditCategories`); a test makes sure that every action Kasmin writes
has one. The person page (*Timeline*) follows the same rule for everything it takes from the audit log – changes of registrations,
logins and other changes of the person: only who may read the audit log sees them, and only of its categories (example: a role
with the audit log for *Events* sees the status changes of registrations, not the logins). Groups, mails, invoices and forms in
the timeline follow the permissions of their areas.

**Camp leader (P40).** A role that counts for the own events only never opens the page *Audit log*. Its permission *Audit log*
counts in the timeline for the registrations of its own events: the standard role *Camp leader* has it for *Events and
registrations*, so a camp leader of *Summer camp 2027* sees on the page of Kim "Summer camp 2027: Registered → Confirmed", but not
Kim's logins and nothing of other events. The update gives existing installations this permission where the role *Camp leader*
still has its standard permissions; a role changed by hand stays as it is (tick *Audit log* with *Events and registrations*
under *Administration → Roles* to give it).

The log itself holds personal data, so it is kept short: after 30 days the IP address is cut to its network part and the browser to
its kind (e.g. "Firefox, Windows"), and entries older than 10 years are deleted by the nightly job. Both periods are set under
*Administration → Organisation → Retention* (0 = never).

## Consents and opt-outs

*Communication → Consents and opt-outs* lists newsletter consents, opt-outs, deletion requests and completed
deletions with date and source.
