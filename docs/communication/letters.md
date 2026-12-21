# Letters for people without e-mail

**Optional, off by default.** Switch it on under *Administration → Global settings → Use letters by post*. While it is off, Kasmin only
writes e-mails, and nothing of this page is there: not *To print*, not the address labels, not *by post* on people, organisations,
mailings and in the import, and not the templates of letters. REST and MCP answer `409` for the print queue and the labels and
refuse `postal_mail` and `by_post`.

| Without letters, somebody has no e-mail address | What Kasmin says |
|---|---|
| a person | *cannot be reached: no e-mail address* on its page; the list of people filters *Can be reached* |
| a mailing | left out with the reason *no e-mail address*, in the preview before sending |
| an invoice | the list and the page of the invoice name it; *Issue and send* says whom it did not reach – the PDF can be printed |
| a payment reminder | it is not sent and not counted as sent: with an address it follows |

Switching letters off is possible once no letter waits any more (*To print*, prepared mailings); the question before names how many
people get letters and how many of them have no e-mail address. Their marks stay stored and count again when letters are switched on.

Not every member has an e-mail address. In an allotment association two of three members may get their bills, the
invitation to the general meeting and the club news by post; in a club of older riders it is the same. Kasmin does not
leave them out: a person marked **by post** gets everything Kasmin would mail to it **as a letter** – the invoices,
the reminders, the invitations, the mailings and the mails of automations. The letters wait on one page, *Communication
→ To print*, and are printed together as **one PDF for window envelopes**. **Address labels** for a selection of people,
a group or the letters complete it. A PDF of **more than 40 letters** is made **in the background**
and offered as one file (section 2a). The **look of the letters** is a template (*Finance → Settings →
Templates*): address on the left or on the right, letterhead, fold marks, fonts and margins – see
[Templates of invoices and letters](templates.md).

Who can use it: the page *To print* and the PDF for the roles with the permission *Mailings and mail log* or *Finance*
(view) – the treasurer prints the invoices, the board the invitations; marking letters as printed for those who may change
one of them (edit, e.g. *Administrator*, *Board*, *Treasurer*). Who has *Finance* but not *Mailings and mail log* (the
treasurer, the auditor) sees only the letters about invoices – invoice, payment reminders, payment confirmation – and those
to organisations; mailings, invitations and the mails of automations stay with the mailings, with their texts and addresses.
The same for REST: with `finance:*` alone only those letters, with `mail:read` or `mail:write` all. *By post* on a person and the labels in the list of people
for the roles with the permission *People and groups* (view for labels, edit for *by post*).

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

**Mailings** go further: a person without e-mail address gets a letter there too, if it has a complete postal
address (street, postal code, town); without one it is left out with the reason *no address*. A mailing can also go only
by post – then everybody with a complete postal address gets a letter – or only by e-mail
([Mail → Mailings](mailings.md#mailings)).

- *By post* also wins over an e-mail address: who wants paper gets paper.
- A **child** with a legal guardian keeps getting its mails through it (it gets a letter if *it* is by post). An
  adult by post without a legal guardian gets the mails "to the person" itself instead of nobody. A mailing "to the person
  and its legal guardian" makes no extra letter for a person without e-mail address whose legal guardian gets it.
- The **newsletter** is never a letter: it is subscribed with an e-mail address and unsubscribed with the link in it.
- Organisations of the [address book](../money/organisations.md) have the same switch (*Invoices by post*); one without an e-mail
  address always gets letters.

## 2. To print

*Communication → To print* lists the letters waiting to be printed, the oldest first, with recipient and the address
they will be printed with, subject, kind (invoice, mailing, automation …) and the number of enclosures. The number of
waiting letters is shown next to the menu item.

| Action | What it does |
|---|---|
| **Print all** | one PDF of all waiting letters – up to **40** at once, more **in the background** in one file (section 2a); up to 40: *Then mark them as printed* (on by default, only with *Mailings: edit*) takes them out of the list; more than 40: the button **Mark as printed** next to the download |
| **Letters as PDF** (selected rows) | the same for the chosen letters (*Then mark them as printed* only for up to 40; more: the button next to the download) |
| **PDF** (one row) | one letter, marks nothing – e.g. to look at it first |
| **Mark as printed** | without a PDF, e.g. after printing from another download |
| **Back to “To print”** | a printed letter is printed again (paper jam, wrong printer) |
| **Address labels** | labels with the addresses of the waiting or the chosen letters (section 4); of more than 40 letters in the background as well |

The filter *Status* shows *to print* (default), *printed*, *held* (letters of a mailing that has not been sent yet) and
*cancelled* (a mailing that is cancelled also cancels its letters not printed yet). In the **mail log** (*Communication → Mail log*) a letter has the address *by post* and the status *To print*
or *Printed*; the filter *Way* separates e-mails and letters. The queue that sends mails never touches a letter.

**The address is taken when printing:** a letter shows the address the person or organisation has at the moment of
printing, so an address corrected after the letter was made is on it. A letter of somebody **without an address** is
marked in red, left out of the PDF (with a message how many) and stays in the queue until an address is entered.

## 2a. More than 40 letters in the background

DomPDF makes a PDF in the memory and the time of **one request**. 40 letters with their invoices take about 8 seconds and
40 MB; 200 took 70 seconds and 140 MB – more than a web host allows (often 30 seconds and 128 MB, see
[Hosting](../installation/overview.md)). So a selection of **more than 40 letters** is not refused and not split into parts any more: Kasmin
makes it **in the background** in **blocks of 40 letters**, each block into a PDF of its own, and **joins** them into **one
file** at the end. Up to 40 letters are downloaded at once, as before.

```text
Print all (120 letters)
  │
  ├─ the click: block 1 (letters 1–40), ~8 s ──► "PDF is being made … (block 2 of 3)"
  │
  ├─ whoever comes first makes the next blocks, each with the rights of who started:
  │     the page "To print" (it asks by itself every 5 seconds while it is open)
  │     the cron job (every run, within 20 seconds)
  │     the API (POST /letters/jobs/{number}/continue)
  │
  ├─ block 2 (41–80), block 3 (81–120)
  ├─ joining: one file, 120 letters with their invoices
  │
  └─ ready ──► "To print" shows Download and Mark as printed · the bell at the top shows "Letters PDF ready: 120 letters – download"
                │
                └─ printed? ──► Mark as printed (a click of who printed, with a question first) ──► the 120 letters leave the list
```

**What you see:** after the click a message says *The PDF of 120 letters is being made in the background (3 blocks)*. Above
the list, the section **PDFs in the background** shows *PDF is being made … (block 2 of 3)*; while a PDF is being made the page
asks by itself every 5 seconds (no reload needed) and makes the next block itself. When it is ready the line says *Ready: 120
letters. The file is deleted on 2 March 2027 10:15* with the buttons **Download** and **Mark as printed**.

**The bell:** at the top right, next to your picture, the **bell** shows the notifications that are for you alone, with the
number of new ones. When a PDF you started is ready – or could not be made – you find it there, with the link to the download,
on every page of the administration. The bell asks the server every 15 seconds only while one of your PDFs is being made;
otherwise it is read with every page. No mail is sent. The same notifications are under *Notifications* in the user menu.
(Who started the PDF and it was done in the click itself downloads it at once and gets no notification.)

**Marking as printed:** the letters of a PDF made in the background are **never marked by themselves** – not
when it is ready and not when it is downloaded. After printing, press **Mark as printed** next to the download; Kasmin asks
once more (*Mark the 120 letters of this file as printed?*) and then marks them. Afterwards the line says *Marked as printed on
1 March 2027 10:20* and the button is gone.

- **Exactly the letters in the file** are marked: a letter that came into *To print* after the PDF was started is not in the
  file and stays in the list; a letter of the file that somebody marked or deleted in the meantime stays as it is.
- **Once per file:** a second click – a double click, a second person, a second tab – marks nothing (*were already marked as
  printed on …*), also when a letter was put back to *To print* in the meantime (paper jam): put back stays put back.
- **Who presses it** marks: the letters count as printed by that person (stored with each letter; the audit log names them). The person needs the
  right to mark letters (*Mailings* or *Finance*: edit) and must see every letter of the file (as for the download).
- **Why a button:** the download is a simple link, and a link can be opened by a foreign page or mail in the browser of a
  logged-in person without them noticing – letters would leave the list unprinted. A button is a form of the page (POST with its security token), which
  another page cannot send. The option *Then mark them as printed* is therefore offered only for up to 40 letters (the PDF of
  the click, which is also a form of the page); for more the dialog says that the button marks them.
- Address labels mark nothing. Via the API: `POST /letters/jobs/{number}/printed` (section 6).

**One PDF per selection:** while a PDF of the same letters is being made, a second click – a double click, a second tab, a
second person – gets the **running** one, no second one; the second person is told at the bell as well. Nobody's choice marks
letters for the others: only who presses *Mark as printed* marks them. The database makes sure of it, also when two clicks
arrive at the same moment. Another selection is another PDF.

**Rights:** every block is made with the rights of **who started** the PDF – also when the cron job or a colleague's page
makes it. Who has only *Finance* gets only the letters about invoices and to organisations (as on the page). Who lost the
right to the letters (role taken, login locked) ends the PDF: *could not be made* – also who may now see only some of them
(the *Mailings* taken away, the *Finance* kept): the file never lacks letters silently. The file is downloaded only through
Kasmin and only by who may see **every letter** in it – the treasurer cannot download a PDF with the letters of a mailing, also
not after those letters were deleted (they are still in the file).

**Where the file is, and for how long:** in the **private storage** of Kasmin (`storage/app/private/print-jobs/`), which is not
reachable from the web. The blocks are deleted as soon as they are joined; the file **24 hours** after it was finished (it
holds names, addresses and invoices; letters are printed the same day). Afterwards the line says *The file was deleted after a
day – start the PDF again*; the list forgets the PDF after 30 days. When a person is **anonymised**, the PDFs with letters to
them end at once: a finished file is deleted, a PDF being made fails. The cron job also deletes files that belong to no
running or finished PDF.

**Not marked yet when the file is deleted:** a letters PDF whose letters were not marked with *Mark as
printed* keeps its line on *To print* after the file was deleted – without *Download*, with the button and the note *The file
was deleted … If you printed it, mark its 120 letters as printed; otherwise start the PDF again*. Somebody downloads the PDF
in the afternoon, prints it the next morning and forgets the button: the letters can still be marked from the line, exactly
those of the file, as before. The line goes once the button was pressed, once no letter of the file waits any more (all
marked or deleted in the list meanwhile) or after 30 days with the other PDFs. Address labels mark nothing; their line goes
with the file. The API says the same: `file_available` (the file can be downloaded) and `awaits_marking` (the letters still
wait for the button) in the status of the job (section 6).

```text
  finished ── 24 h ──► file deleted ──────────────────────── 30 days ──► line gone
     │                      │
     │ Download             │ no Download
     │ Mark as printed      │ Mark as printed   (until pressed, or no letter of the file waits any more)
```

**When it fails:** a block that the server stops three times without an end (its time or memory limit) ends the PDF as
*failed*, and its files are deleted – the letters stay in the list, start it again (perhaps for fewer letters). The cron job
finds such a block again after at most 10 minutes (the lock of a block). Joining checks every part: a part that is missing
(the server stopped in the middle) or broken, or a disk that is full, ends the PDF as *failed* – never a file that lacks some
letters or cannot be opened.

**How long it takes** (measured with 128 MB and 30 seconds, letters with invoices, about 8 seconds per block of 40):

| | 120 letters (3 blocks) | 400 letters (10 blocks) |
|---|---|---|
| page *To print* open | about 30 seconds | about 2 minutes |
| page closed, cron job every **minute** | about 1–2 minutes | about 5 minutes |
| page closed, cron job every **5 minutes** | about 5–10 minutes | about 20–25 minutes |

A request or a run of the cron job works for at most 20 seconds and makes another block only if it still fits (and if the
memory is enough): about two blocks per run on the test server, more on a fast one. Joining the blocks takes a moment.

**Address labels** of more than 40 letters are made the same way, as one file. Labels are light (200 in about a second): a
block is **whole sheets** of at most 200 labels (on 3 × 8: 192), the first one from the start label on, so that every sheet
of the file is full except the last; letters without an address are left out at once. The labels of 120 letters are usually
ready in the click.

## 3. The PDF

Every letter starts on a new page; its invoices (an invoice, a reminder with the invoice, a payment confirmation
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
│                 footer of the organisation           │
└──────────────────────────────────────────────────────┘
```

- **Address field** for window envelopes as in DIN 5008 form B and ÖNORM A 1080 (DL, C5/6, C4 with the window on the
  left): 20 mm from the left edge, 45 mm from the top, 85 × 45 mm; in its upper part the return address in small print,
  below it the recipient. Fold the page at the fold marks (105 and 210 mm) for a DL envelope.
- **Recipient:** the full name, street, postal code and town. A country is printed in capitals in the last line when it
  is not the country of the organisation (taken from the IBAN of the organisation, *Invoice settings*); without an IBAN
  no country is printed. An organisation: its name, *Attn.* the contact person, the address lines as entered.
- **Subject and text:** the subject and the text of the mail as it was made, with the same placeholders (name,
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

**One label per address**: tick *Merge address labels – one per address* when making the labels of
people (list of people, group; REST `GET /labels` and MCP `download_labels` with `merge`). People at the same address (street,
postal code, town, country, compared without upper and lower case) share **one label with all names**; a **child** with a legal
guardian gets no label of its own – it goes to its **legal guardian**, once, also when the legal guardian is chosen too. The
question mark next to the switch opens this section. Labels of letters stay one per letter (each letter needs its own envelope).

```text
Chosen: Kim Krause (Garden lane 4), Alex Ash and Sam Ash (both Main street 1), Cleo Ash (8, legal guardian Alex)

without merging:   Kim Krause │ Alex Ash │ Sam Ash        (Cleo: no address of its own – left out)
merged:            Kim Krause │ Alex Ash and Sam Ash      (Cleo's label is Alex's)
```

## 5. Example

An allotment association (invented numbers) has 184 members, 120 without e-mail. After the import (the column
`postal_mail` empty: Kasmin suggests *by post* for the 120 without address) the treasurer runs the yearly membership
fees on 15 January:

| | Members | What happens |
|---|---|---|
| with e-mail address | 64 | 64 mails with the invoice as PDF |
| by post | 120 | 120 letters in *To print* |

*To print → Print all*: more than 40 letters, so the PDF is made in the background – 3 blocks of 40 (section 2a). The
treasurer keeps the page open; after about half a minute the line says *Ready: 120 letters* and she downloads **one PDF of 240
pages** (letter + invoice). Printed, folded, into DL window envelopes; then she presses **Mark as printed** next to the
download – the 120 letters leave the list. (Two letters that came in meanwhile, say reminders of an automation, stay: they are
not in the file.) Had she closed the page after the click, the cron job (every 5 minutes) would have
gone on, and the bell would have told her within about 10 minutes. (Why 40: DomPDF works
in the memory and time of one request – 200 letters with invoices take 70 s and 140 MB on a fast computer, more than a web host
allows; 40 take about 8 s.) **Address labels** are light: up to **200** in one PDF; the labels
of a big group are offered in parts of 200.

Four weeks later the automation *Payment reminders* puts the reminders of the 9
members by post who have not paid into *To print* – the badge in the menu shows 9.

For the general meeting the board makes a mailing to the group *Members*: 64 mails and 120 letters (held with the
mailing until it is sent). Instead of window envelopes the secretary prints *Address labels* (3 × 8) for the 120
letters: five sheets.

## 6. REST API and MCP

| What | REST | MCP | Scope |
|---|---|---|---|
| by post on a person | `postal_mail` in `GET /people/{id}`, `POST /people`, `PATCH /people/{id}` | `get_person`, `create_person`, `update_person` | `people:read` / `people:write` |
| the letters | `GET /letters` (`status` = `print` (default), `printed`, `held`, `all`; `meta.waiting`) | `list_letters` | `mail:read` or `finance:read` |
| the PDF | `GET /letters/pdf` (`ids`, default: all waiting; at most 40, `part` = 1, 2 … for more; headers `X-Letters-Total`, `X-Letters-Parts`; marks nothing) | `download_letters_part` (the file at most 8 MB) | `mail:read` or `finance:read` |
| the PDF in the background, one file | `POST /letters/jobs` (`kind` = `letters` or `labels`, `ids`, `layout`, `start`; `201` done, `202` running), `GET /letters/jobs/{number}`, `POST /letters/jobs/{number}/continue`, `GET /letters/jobs/{number}/download` (`409` not ready, `410` deleted); none of them marks; `printed_ids` are the letters in the file, `marked_at` when they were marked | `start_letters_pdf`, `get_letters_pdf`, `continue_letters_pdf`, `download_letters_pdf` (an embedded resource, at most 8 MB; the PDF then goes to the provider of the AI assistant) | `mail:read` or `finance:read` (labels also `people:read`) |
| mark the letters of a PDF in the background as printed | `POST /letters/jobs/{number}/printed`: exactly the letters in the file that still wait, once per file (again: `changed` 0, `already_marked` true); `409` while it is made or when it failed, `422` for labels, `404` when the token does not see every letter of the file | `mark_letters_pdf_printed` | `mail:write` or `finance:write` |
| mark as printed / put back | `POST /letters/printed` (`ids`, `printed` true/false) | `mark_letters_printed` | `mail:write` or `finance:write` |
| address labels | `GET /labels` (`people` = public ids, or `group` = id, or `letters` = true; `layout` = `3x8`, `3x7`, `2x8`, `2x7`; `start`; `merge` = one label per address (B3, people and groups); at most 200 – with `letters` the parts of the letters, 40 –, `part` for more); headers `X-Labels-Missing`, `X-Labels-Total`, `X-Labels-Parts` | `download_labels` (the file at most 8 MB) | `people:read` (letters also `mail:read` or `finance:read`) |

The mail log (`GET /outgoing-mails`) lists letters with the status `print` or `printed`.

## 7. Limits

- Kasmin does not send letters itself (no printing service) – it makes the PDF.
- Only invoices are printed behind a letter; other attachments are named and printed separately.
- One label per person: two members living at the same address get two labels.
- A PDF made in the background is kept for 24 hours; then it is made again if needed (its button *Mark as printed* stays
  until it is pressed). It is not mailed: it is downloaded on *To print*, from the bell or via the API.
- Mails Kasmin sends without a template – notifications for administrators, login links and codes, the confirmation of a
  public form, the mails about expense claims – are never letters: they need a mailbox.
