# Letters for people without e-mail

Not every member has an e-mail address. In an allotment association two of three members may get their bills, the
invitation to the general meeting and the club news by post; in a club of older riders it is the same. Kasmin does not
leave them out: a person marked **by post** gets everything Kasmin would mail to it **as a letter** – the invoices,
the reminders, the invitations, the mailings and the mails of automations. The letters wait on one page, *Communication
→ To print*, and are printed together as **one PDF for window envelopes**. **Address labels** for a selection of people,
a group or the letters complete it (since 0.37).

Who can use it: the page *To print* and the PDF for the roles with the permission *Mailings and mail log* or *Finance*
(view) – the treasurer prints the invoices, the board the invitations; marking letters as printed for those who may change
one of them (edit, e.g. *Administrator*, *Board*, *Treasurer*). Who has *Finance* but not *Mailings and mail log* (the
treasurer, the auditor) sees only the letters about invoices – invoice, payment reminders, payment confirmation – and those
to organisations; mailings, invitations and the mails of automations stay with the mailings, with their texts and addresses.
The same for REST: with `finance:*` alone only those letters, with `mail:read` or `mail:write` all. *By post* on a person and the labels in the list of people
for the roles with the permission *People, legal guardians, groups* (view for labels, edit for *by post*).

## 1. By post

The switch **Letters by post** is on the page of a person (section *Contact*), in REST (`postal_mail` of
`POST /people` and `PATCH /people/{id}`) and MCP (`create_person`, `update_person`), and a column `postal_mail` of the
import (`yes`/`no`, `ja`/`nein`, `1`/`0`).

**Suggested automatically** when a person has no e-mail address:

- A new person in the admin interface: the switch is on while no e-mail address is entered and goes off as soon as one is
  (and on again when it is removed) – until the person is saved. Afterwards Kasmin never changes it by itself.
- REST, MCP and the import without the field: a **new** person without e-mail address and without legal guardians gets
  *by post*; an existing person keeps what it has.
- The list of people filters *Mails: by post*, *no e-mail address and not by post* (the people nothing reaches – check
  them) and *by e-mail*; the bulk action *Letters by post on/off* switches it for a selection. The page of a person
  without e-mail address and without *by post* says *no e-mail address – by post?*.

What *by post* does:

```text
Kasmin would mail something to the person (invoice, reminder, mailing, automation …)
  │
  ├─ by post on ──────────────────► letter: Communication → To print (also with an e-mail address)
  ├─ by post off, e-mail address ─► mail, as always
  └─ by post off, no address ─────► nothing (as before) – the list of people shows these people
```

- *By post* also wins over an e-mail address: who wants paper gets paper.
- A **child** with legal guardians keeps getting its mails through them (they get a letter if *they* are by post). An
  adult by post without legal guardians gets the mails "to the person" itself instead of nobody. A mailing "to the person
  and its legal guardians" makes no extra letter for a person without e-mail address whose legal guardians get it.
- The **newsletter** is never a letter: it is subscribed with an e-mail address and unsubscribed with the link in it.
- Organisations of the [address book](organisations.md) have the same switch (*Invoices by post*); one without an e-mail
  address always gets letters.

## 2. To print

*Communication → To print* lists the letters waiting to be printed, the oldest first, with recipient and the address
they will be printed with, subject, kind (invoice, mailing, automation …) and the number of enclosures. The number of
waiting letters is shown next to the menu item.

| Action | What it does |
|---|---|
| **Print all** | one PDF of all waiting letters – at most **40**, more in parts (*Part* 1–40, 41–80 …; before 0.39.1: 200); *Then mark them as printed* (on by default, only with *Mailings: edit*) takes them out of the list |
| **Letters as PDF** (selected rows) | the same for the chosen letters |
| **PDF** (one row) | one letter, marks nothing – e.g. to look at it first |
| **Mark as printed** | without a PDF, e.g. after printing from another download |
| **Back to “To print”** | a printed letter is printed again (paper jam, wrong printer) |
| **Address labels** | labels with the addresses of the waiting or the chosen letters (section 4) |

The filter *Status* shows *to print* (default), *printed*, *held* (letters of a mailing that has not been sent yet) and
*cancelled* (a mailing that is cancelled also cancels its letters not printed yet). In the **mail log** (*Communication → Mail log*) a letter has the address *by post* and the status *To print*
or *Printed*; the filter *Way* separates e-mails and letters. The queue that sends mails never touches a letter.

**The address is taken when printing:** a letter shows the address the person or organisation has at the moment of
printing, so an address corrected after the letter was made is on it. A letter of somebody **without an address** is
marked in red, left out of the PDF (with a message how many) and stays in the queue until an address is entered.

## 3. The PDF

Every letter starts on a new page; its invoices (an invoice, a reminder with the fee invoice, a payment confirmation
with the paid invoice) follow on pages of their own, exactly as their PDF looks. Print double-sided carefully: a letter
can have an odd number of pages.

```text
┌──────────────────────────────────────────────── A4 ─┐
│                                   Name of the club  │  letterhead: name, address, e-mail,
│                                   Club house        │  website (Invoice settings)
│                                   River road 2      │
│  20 mm                                              │
│ ├──┤┌ window: 85 × 45 mm, 45 mm from the top ──┐    │
│     │ Club · Club house, River road 2, Hilltown │ Date 1 March 2027
│     │                                           │    │  ◄ information block, 125 mm from the left
│     │ Kim Krause                                │    │
│     │ Garden lane 4                             │    │
│     │ 1234 Hilltown                             │    │
│ ─   └───────────────────────────────────────────┘    │  ◄ fold mark 105 mm
│     Invoice R17                (subject)             │
│     Hello Kim Krause,                                │
│     … the text of the mail …                         │
│ -   Enclosures: Invoice-R17.pdf                      │  ◄ hole mark 148.5 mm
│ ─                                                    │  ◄ fold mark 210 mm
│                 footer (legal notice)                │
└──────────────────────────────────────────────────────┘
```

- **Address field** for window envelopes as in DIN 5008 form B and ÖNORM A 1080 (DL, C5/6, C4 with the window on the
  left): 20 mm from the left edge, 45 mm from the top, 85 × 45 mm; in its upper part the return address in small print,
  below it the recipient. Fold the page at the fold marks (105 and 210 mm) for a DL envelope.
- **Recipient:** the full name, street, postal code and town. A country is printed in capitals in the last line when it
  is not the country of the organisation (taken from the IBAN of the organisation, *Invoice settings*); without an IBAN
  no country is printed. An organisation: its name, *Attn.* the contact person, the address lines as entered.
- **Subject and text:** the subject and the text of the mail as it was made, with the same placeholders (salutation,
  invoice amount, IBAN, reference …). Links are written out, e.g. *the portal (https://…/portal)*; a letter never
  contains a personal login link – who logs in uses the login page. Images from elsewhere are left out.
- **Enclosures:** listed below the text. Invoices are printed behind the letter; other attachments of a template or a
  mailing (a PDF of the event, a file) are only named – print them yourself.
- **Date:** the day the letter was made (for a mailing: the day it was prepared).

## 4. Address labels

*Address labels* – in the list of people (selected rows), on the page of a group (its members with its subgroups) and on
*To print* – make a PDF of A4 sheets of labels:

| Sheet | Label | Per sheet | e.g. |
|---|---|---|---|
| 3 × 8 | 70 × 37 mm | 24 | Avery Zweckform 3474 |
| 3 × 7 | 70 × 42.3 mm | 21 | Avery Zweckform 3652 |
| 2 × 8 | 105 × 37 mm | 16 | Avery Zweckform 3484 |
| 2 × 7 | 105 × 42.3 mm | 14 | Avery Zweckform 3653 |

All four are sheets **without margins** (the labels go to the edge of the paper). *Start at label* continues a sheet that
was used in part: counted row by row from the top left, e.g. 5 on a 3 × 8 sheet = second row, middle.

```text
3 × 8, start at label 5:        ┌──────┬──────┬──────┐
                                │ used │ used │ used │
                                ├──────┼──────┼──────┤
                                │ used │ Kim  │ Lou  │
                                ├──────┼──────┼──────┤
                                │ Pat  │ …    │      │
```

People without an address are left out; a message says how many. Every PDF of labels is in the audit log (category
*People and memberships*, number of labels, not the names). Test the first sheet on plain paper: printers shift by a
millimetre or two.

## 5. Example

An allotment association (invented numbers) has 184 members, 120 without e-mail. After the import (the column
`postal_mail` empty: Kasmin suggests *by post* for the 120 without address) the treasurer runs the yearly membership
fees on 15 January:

| | Members | What happens |
|---|---|---|
| with e-mail address | 64 | 64 mails with the invoice as PDF |
| by post | 120 | 120 letters in *To print* |

*To print → Print all* asks for the part: at most **40 letters** go into one PDF (since 0.39.1; before 200). So the 120
letters are three PDFs of 80 pages each (letter + invoice): *1–40* with *Then mark them as printed*, then *Print all*
again – now *1–40* are the next 40 waiting –, and once more. Printed, folded, into DL window envelopes; the list is empty.
Why 40: DomPDF works in the memory and time of one request – 200 letters with invoices took 70 s and 140 MB on a fast
computer, more than a web host allows (often 30 s and 128 MB), 40 take about 8 s. A selection of more than 40 letters
is refused with a hint. **Address labels** are light: up to **200** in one PDF; the labels of a big group are offered in
parts of 200, those of the letters waiting in the parts of the letters, so that they match the letters of the part.)

Four weeks later the automation *Payment reminders* puts the reminders of the 9
members by post who have not paid into *To print* – the badge in the menu shows 9.

For the general meeting the board makes a mailing to the group *Members*: 64 mails and 120 letters (held with the
mailing until it is sent). Instead of window envelopes the secretary prints *Address labels* (3 × 8) for the 120
letters: five sheets.

## 6. REST API and MCP

| What | REST | MCP | Scope |
|---|---|---|---|
| by post on a person | `postal_mail` in `GET /people/{id}`, `POST /people`, `PATCH /people/{id}` | `get_person`, `create_person`, `update_person` | `people:read` / `people:write` |
| the letters | `GET /letters` (`status` = `print` (default), `printed`, `held`, `all`; `meta.waiting`) | `list_letters` | `mail:read` or `finance:read` (MCP the same since 0.39.1) |
| the PDF | `GET /letters/pdf` (`ids`, default: all waiting; at most 40, `part` = 1, 2 … for more; headers `X-Letters-Total`, `X-Letters-Parts`; marks nothing) | – (a file) | `mail:read` or `finance:read` |
| mark as printed / put back | `POST /letters/printed` (`ids`, `printed` true/false) | `mark_letters_printed` | `mail:write` or `finance:write` (MCP the same since 0.39.1) |
| address labels | `GET /labels` (`people` = public ids, or `group` = id, or `letters` = true; `layout` = `3x8`, `3x7`, `2x8`, `2x7`; `start`; at most 200 – with `letters` the parts of the letters, 40 –, `part` for more); headers `X-Labels-Missing`, `X-Labels-Total`, `X-Labels-Parts` | – (a file) | `people:read` (letters also `mail:read` or `finance:read`) |

The mail log (`GET /outgoing-mails`) lists letters with the status `print` or `printed`.

## 7. Limits

- Kasmin does not send letters itself (no printing service) – it makes the PDF.
- Only invoices are printed behind a letter; other attachments are named and printed separately.
- One label per person: two members living at the same address get two labels.
- Mails Kasmin sends without a template – notifications for administrators, login links and codes, the confirmation of a
  public form, the mails about expense claims – are never letters: they need a mailbox.
