# Data protection: deletion, retention, audit log

## Deletion requests

People can request the deletion of their data with the link in every mail. *Administration → Deletion and
retention* lists the open requests. **Review** shows what will be deleted (contact data, address, login, form answers incl.
safety sheets, [custom fields](person-fields.md) incl. the member number, the emergency contacts the person entered, mails, links to legal guardians and children, group links) and
what must be kept, with the reason:

- invoices within the legal retention period (setting, default 7 years) – the name stays on the invoice;
- participations, anonymised, for statistics (year of birth, role, year);
- the audit log, which cannot be changed and records the anonymisation. **Older entries can still contain the previous
  name** (e.g. a name change); database backups contain the data until they are deleted.

Names are also removed from import records, automation plans, notifications, webhook deliveries, replies and from
invoices whose retention period is over – as are name, IBAN and reference of the lines of bank statements that paid the
person (expense claims, advances, refunds) once their retention period is over. People with an active role must lose
it first.

**Anonymise now** replaces the name, reduces the date of birth to the year and deletes the rest. It cannot be
undone. Inform the person yourself. Children the person paid for get their next legal guardian as payer; answers given
once for the family go to a sibling in the same event (see [Families](families.md)).

The **copy of the data** (*People → (person) → Download data*, in the portal *Copy of my data*) holds the person and the children
it is a legal guardian of, each with address and paying legal guardian, its legal guardians, the emergency contacts it
entered and the invoices it pays.

## Retention of confidential data

Answers of forms with health or identity data (e.g. the safety sheet) are deleted automatically every night when the
person's last event ended more than the configured number of years ago (default 7, *Administration → Organisation →
Retention*), unless the person is registered for an upcoming event. The page shows what is due and can
run it at once; every deletion is logged. Command line: `php artisan kasmin:privacy:retention [--dry-run]`.

## Receipts and IBAN copies of the accounting

Receipt files of expense claims and typed bookings (default 7 years) and the IBAN copies in paid expense claims (default:
the night after the payout) have retention periods of their own in *Accounting → Settings → Accounting settings*; only the
files and copies are deleted, never bookings. See [Accounting](accounting.md#retention-of-receipts-and-iban-copies).

## Audit log

*Administration → Audit log* (administrators, and roles with the permission *Audit log*): every change, login, mail, export,
API/MCP call that writes, automation run and anonymisation, with time, actor (person, API token, MCP, automation, system), object,
IP address and request id. Filter by action (e.g. `login.`), actor and date. The log cannot be changed or deleted.

Reading the accounting is logged where data leaves Kasmin or a receipt is opened: `accounting.report_exported` (a report as Excel,
CSV or PDF), `accounting.report_pack_created` (the report pack for the audit), `accounting.journal_exported` (the export for the tax
adviser, with its layout and whether names were included), `journal.receipt_viewed`, `expense_claim.receipt_viewed` and
`supplier_invoice.receipt_viewed`. The role
*Auditor* no longer reads the log itself: it holds logins, IP addresses and changes of people that are not part of the accounting
(see [Roles and permissions](roles.md#auditors)).

The log itself holds personal data, so it is kept short: after 30 days the IP address is cut to its network part and the browser to
its kind (e.g. "Firefox, Windows"), and entries older than 10 years are deleted by the nightly job. Both periods are set under
*Administration → Organisation → Retention* (0 = never).

## Consents and opt-outs

*Communication → Consents and opt-outs* lists newsletter consents, opt-outs, deletion requests and completed
deletions with date and source.
