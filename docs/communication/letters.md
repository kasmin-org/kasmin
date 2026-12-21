# Letters by post

## What is it for?

Not every member has an e-mail address. With **letters by post** Kasmin writes to these people everything it would otherwise mail: invoices, reminders, invitations, mailings. The letters
collect under *Communication → To print* and are printed as **one PDF for window envelopes**. **Address labels** come with it. Kasmin does not post letters itself – it makes the PDF.

## When do I use it, when something else?

| You want to … | Use … |
|---|---|
| reach people without an e-mail address | letters by post (this page) |
| write only mails | leave letters off (standard); Kasmin then says whom it does not reach |
| change how the letter looks | a [letter template](templates.md) |

## Example

The Kleingartenverein Sonnenwiese has 184 members, 120 without an e-mail address. The treasurer starts the yearly run of membership fees: 64 members get a mail with the invoice, 120 a letter under *To print*.
She chooses **Print all**; as there are more than 40, the PDF is made in the background. After about half a minute it says *Ready: 120 letters*. She downloads the PDF (240 pages, letter plus invoice), prints, folds,
puts it into DL window envelopes and then clicks **Mark as printed**. For the general meeting the secretary prints *Address labels* (3 × 8) for the 120 letters: five sheets.

## How it works

### Switch letters on

*Administration → Global settings* (administrators only): switch on **Use letters by post**. While it is off, *To print*, address labels, *by post* for people and organisations and letter templates do not exist.
Switching off works once no letter waits; the marks stay stored.

### Set a person to "by post"

1. Open the page of the person, section *Contact*, and switch on **Letters by post**. For many people at once: **Change N** in the list of people ([People](../people/people.md)). The [import](../people/import.md) has the column `postal_mail` too.
2. Kasmin suggests it when a new person has no e-mail address; afterwards it never changes it by itself.
3. The list of people filters *Mails*: *by post*, *no e-mail address and not by post* (nothing reaches these people – check them) and *by e-mail*.

*By post* beats an e-mail address: whoever wants paper gets paper. A child with a legal guardian gets post through them. Organisations in the [address book](../money/organisations.md) have the same switch. The [newsletter](newsletter.md) is never a letter;
mails without a template (login links, notifications to the team) need a mailbox.

### Print letters

1. *Communication → To print* lists the waiting letters, oldest first, with address, subject and kind. The number is at the menu item.
2. **Print all** makes a PDF of all letters, **Letters as PDF** only of the ticked ones. Both offer *Then mark them as printed* (up to 40 letters). **PDF** in a row shows a single letter without marking it.
3. **Mark as printed** takes letters out of the list; **Back to "To print"** puts them back (paper jam, wrong printer).
4. The filter *Status* shows *To print*, *Printed*, *Held* (letters of a mailing not sent yet) and *Cancelled*.

Every letter starts on a new page, its invoices follow on pages of their own; with double-sided printing a letter can have an odd number of pages. The address is the one of the day of printing. A letter without an address is red,
missing in the PDF and stays in the list until an address is entered. Who may see them: roles with the right *Mailings and mail log* see all letters, roles with *Finance* only those about invoices and to organisations ([Roles](../administration/roles.md)).

### Print more than 40 letters in the background

A PDF of more than 40 letters is made by Kasmin in the background in blocks of 40 and joined into **one file**.

1. Choose **Print all**. Kasmin says *The PDF with 120 letters is being made in the background (3 blocks)*.
2. Keep the page *To print* open: it makes the next blocks itself (120 letters about 30 seconds). If you close it, the [cron job](../installation/cron.md) goes on; that takes a few minutes. The section **PDFs in the background** shows the state, and the **bell** at the top reports the finished PDF.
3. Choose **Download** and print.
4. Then click **Mark as printed** and confirm. Kasmin never marks by itself, not even on download, and exactly the letters of the file: letters added since stay in the list.

The file stays 24 hours in the private storage of Kasmin and can be downloaded only by people who may see every letter in it. After that it says *The file was deleted after a day – start the PDF again*; the button *Mark as printed* stays until it is pressed. If a block fails three times, the PDF ends as
failed; the letters stay in the list, start it again, maybe with fewer letters.

### Print address labels

1. Choose **Address labels** in the list of people (ticked rows), on the page of a group (its members with subgroups) or under *To print*.
2. Choose the **Sheet of labels** (A4, no margin):

   | Sheet | Label | Per sheet | Example |
   |---|---|---|---|
   | 3 × 8 | 70 × 37 mm | 24 | Avery Zweckform 3474 |
   | 3 × 7 | 70 × 42.3 mm | 21 | Avery Zweckform 3652 |
   | 2 × 8 | 105 × 37 mm | 16 | Avery Zweckform 3484 |
   | 2 × 7 | 105 × 42.3 mm | 14 | Avery Zweckform 3653 |

3. **Start at label** continues a sheet used in part, counted row by row from the top left (5 on a 3 × 8 sheet is the second row, middle).
4. **Merge address labels – one per address** gives people at the same address one label with all their names; a child gets none, the label goes to its legal guardian. Labels of letters stay one per letter.

People without an address are left out; a message says how many. Print the first sheet on plain paper as a test; printers shift by one or two millimetres.

## How the letter looks

The address field fits window envelopes after DIN 5008 form B and ÖNORM A 1080 (DL, C5/6, C4): 20 mm from the left edge, 45 mm from the top, 85 × 45 mm, with the return address small on top. Fold at the fold marks (105 and 210 mm).
Subject and text are those of the mail with the same placeholders; links are written out, and a letter never holds a personal login link. Attachments other than invoices are only named – print them yourself. Letterhead, address left or right,
font and margins are set by the [letter template](templates.md).

## Typical mistakes

- **A letter is missing in the PDF.** It has no address; it is red in the list.
- **Letters left the list but were not printed.** Choose *Printed* under *Status* and then **Back to "To print"**.
- **The file is gone.** It is deleted after 24 hours; start the PDF again.
- **A person gets neither mail nor letter.** They have no e-mail address and are not *by post*; the filter *Mails* of the list of people shows them.

## Related topics

- [Invoice and letter templates](templates.md)
- [Mailings](mailings.md)
- [People](../people/people.md)
- [Organisations and supplier invoices](../money/organisations.md)
- [Cron job](../installation/cron.md)
