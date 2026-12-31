# Privacy: data copies, deletion and the audit log

## What is it for?

Whoever manages personal data must be able to answer requests: What data do you hold about me? Please delete it. Kasmin helps with
three things: the **data copy** (all data about one person), the **deletion** (anonymising) and the **audit log**, which records who did
what and when. In addition there are retention periods after which Kasmin deletes confidential data by itself.

*Administration → Deletion and retention* is for roles with the permission *Privacy and consents – Edit* (preset *Administrator* and
*Board*). The data copy on the page of the person is for *Administrator* only.

## Example

At the **Elternverein Volksschule Musterstadt** Sabine Muster writes: "My daughter is long grown up and has left school, please delete my
data." The secretary first sends Sabine the copy of her data and then checks the deletion: The invoices of the last seven years must
stay, the rest is deleted. She anonymises Sabine and tells her. The name stays on the old invoices; everything else is gone. The audit log
records that and by whom the person was anonymised.

## How to do it

### Link the privacy policy

*Administration → Organisation → Address of the privacy policy*, for example `https://www.example.org/datenschutz`. Every public form and the
registration ask for the tick *I have read the privacy policy …*; with the address, the words are a link. If it is missing, the
[system status](system.md) warns.

### Create a data copy

1. *People → Person*, page of the person: **Download data** (administrators only). The person finds the same file in the portal under
   *Copy of my data*.
2. Send it to them securely; it contains confidential data.

The file (JSON) contains the person and their children, each with address, emergency contacts, custom fields, memberships, groups,
registrations including the reasons for an offered place, a price or a cancellation, filled-in forms and consents; also the legal
guardian, the invoices they pay, the mails sent and the login data (addresses with the time of confirmation, last login, lock). Every
download is in the log.

Only the person itself sees the [personal area of the dashboard](dashboard.md#arrange-the-dashboard) (notes, to-dos): it is only in the file the person
downloads in the portal. Your file only says that there is one.

**Emergency contacts** (for example grandparents on a health form) also have a right to a copy. Their e-mail address is optional and only
for this: A request from exactly this address can be answered without an ID.

### Handle a deletion request

A person asks for deletion in the portal (*Delete my data*) or with the link in any mail. A locked person does so by mail or letter.

1. *Administration → Deletion and retention*: Open requests are at the top. Each has **Review**.
2. The page shows what **will be deleted** (contact data, login, form answers including health forms, custom fields including the member
   number, emergency contacts entered, mails, links to family and groups) and what **will be kept**, with the reason:
   - invoices within the legal retention period (preset 7 years); the name stays on the invoice;
   - participations, anonymised, for statistics (year of birth, role, year);
   - consents as proof;
   - the audit log; older entries can still show the former name.
3. Enter the **reason** if needed and click **Anonymise now**. This cannot be undone.
4. Tell the person yourself.

Anonymising replaces the name, cuts the date of birth to the year, deletes the rest and ends every login of the person. The name also
disappears from import logs, plans of automations and notifications. Backups hold the data until they expire.

Kasmin refuses to anonymise as long as the person

- still has a **role**: take it away first;
- is still a **legal guardian**: on the page of each child enter another one with *Change the legal guardian*. At the child's 18th birthday
  the guardianship ends by itself.

### Find consents and opt-outs

Kasmin records every consent to the newsletter, every opt-out, deletion request and completed deletion with date and source. They are on
the page of the person under *Consents and opt-outs*; who gets the newsletter is shown by the filter *Newsletter* in the list of people.
There is no menu item of its own.

### Read the audit log

*Administration → Audit log* (roles with the permission *Audit log*, see [Roles](roles.md)). Each row shows time, category, action, actor
and object; the details show changes, IP address and the request ID. Filter by **Category**, **Action starts with** (for example `login.`),
**Actor** and date. The log can be neither changed nor deleted.

## The audit log

It records every change, login, mail sent, export, every writing access through the interfaces, every run of an automation and every
anonymisation. Every entry has **exactly one of ten categories**. A role sees the categories of the areas it may see (in the list, filter,
exports and through the interfaces; with several roles a person sees what they open together):

| Category | Belongs to the area | Examples |
|---|---|---|
| Login and security | Settings | logins and logouts, locks, API tokens, roles |
| People and memberships | People and groups | changes to people, groups, memberships, imports |
| Events and registrations | Events | events, prices, registrations, waitlists, lists without health data |
| Forms | Forms | forms and filled-in answers without confidential fields |
| Health data | Health data | health forms read or changed, emergency contacts, lists with health data |
| Finance and accounting | Finance | invoices, payments, bookings, reports, opened receipts |
| Mail and mailings | Mailings and mail log | templates, mailings, newsletter |
| Automations and approvals | Automations | changes, requests, approvals, runs |
| Data protection | Privacy and consents | deletion requests, data copies, anonymisations |
| Settings and system | Settings | settings, mail accounts, backups, updates |

An example: A role that sees *Finance* and *Privacy* reads the booking and the data copy, but not the logins and not the opening of a
health form. The role *Leader* sees the log only in the timeline of the registrations of its own events, never the page *Audit log*.
An API token reads the categories whose area it may read: besides `audit:read` it needs `people:read` (people, forms, data protection),
`events:read`, `health:read`, `finance:read`, `mail:read` or `automations:read`, and `settings:write` for login and security and for the
system ([REST API](../api/rest.md#account)).

The log itself holds personal data and is therefore kept short: After **30 days** Kasmin cuts the IP address to its network part and the
browser to its kind, and the nightly run deletes entries after **10 years**. You set both under *Administration → Organisation →
Retention*; without the tick nothing is shortened or deleted.

## Retention

Kasmin deletes by itself every night:

- **Health and identity data from forms** (for example health forms) when the person's last event is longer ago than the set years
  (preset 7; *Administration → Organisation → Retention*) – unless the person is registered for an upcoming event. The page *Deletion
  and retention* shows what is due and deletes it at once with **Delete now** on request. It deletes answers, never people.
- **Receipt files** of the accounting and **IBAN copies** of paid expense claims: see [below](#receipts-and-iban-copies).
- The **mail log** after the set number of years (without the tick: as long as the person exists; mails with invoices as long as the invoices).

### Receipts and IBAN copies

Kasmin can delete receipt files and IBAN copies after a period – never bookings, amounts or texts. Deleting runs every night. You set the periods under *Finance → Settings → Accounting*: for receipt files in the section *Retention of receipts*, for IBAN copies in the section *Expense claims*.

- **Receipt files:** the photo or PDF of a finished expense claim (paid, donated, rejected) and of a typed-in booking. They stay for the
  years set (default 7), counted from the end of the calendar year in which the period of the booking ends. The claim and the booking stay,
  with the note *Receipt deleted after the retention period on …*. Files of supplier invoices stay for good.
- **IBAN copies:** the IBAN copied into the claim at a payout by bank. It is deleted as soon as the bank statement confirms the payout, at the
  latest after the days set (default 60). The IBAN the person saved for refunds stays.

Both periods can be switched off (then everything stays for good). Switching on opens a dialog for the period. If a change would let the next
night delete more, the page shows what (e.g. *38 receipt files and 12 IBAN copies*) and saves only when you type the sentence it names.
**Deleted files cannot be restored**; Kasmin's backups hold no receipt files. The legal retention (in Austria 7 years) you clarify with your tax adviser.

## Typical mistakes

- **"This person is still the legal guardian …".** First change the legal guardian of each child.
- **A deletion request should delete the invoices too.** That works only after the legal period; the name stays until then.
- **Anonymised, but the backup holds the data.** That is right; it disappears when the backup expires.
- **A role does not see "its" entries in the audit log.** Check whether it may see the matching area.

## Related topics

- [Roles and permissions](roles.md)
- [Log in](login.md)
- [Portal: My data](../portal/my-data.md)
- [Children and legal guardians](../people/families.md)
