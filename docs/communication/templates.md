# Invoice and letter templates

## What is it for?

Invoices, credit notes, payment reminders and [letters](letters.md) are printed as PDF. How they look is decided by **document templates**: you build them from **blocks** (letterhead, address, text,
invoice items, payment code …) that you add, move and delete. A **preview** shows the real PDF while you edit. Two standard templates, *Standard invoice* and *Standard letter*, exist from the start. Logo and footer
come from *Administration → Organisation* and are the same as in mails and portal.

## When do I use it, when something else?

| You want to … | Use … |
|---|---|
| change how an invoice, reminder or letter looks as PDF | a document template (this page) |
| change the text of the mail that sends the invoice | a [mail template](mail.md) |
| create and send invoices | [Invoices](../money/invoices.md) |
| change only logo or footer | *Administration → Organisation* |

## Example

The Sportverein Beispieltal gets payment slips with a QR code from its bank for a Swiss franc account. The treasurer creates a new template with the design *QR-bill Switzerland*, calls it "Invoice CHF",
checks in the preview that the payment part sits at the bottom, and assigns it under *Invoices*. From now on every invoice is printed with the Swiss payment part.

## How it works

### Create a template

1. *Finance → Settings → Templates*, **New template** (you need the right to edit invoices). Whoever may only view finance sees the templates and sample PDFs.
2. Enter a *Name* and choose a **Design** as the starting point; the template is a copy, afterwards everything can be changed:

   | Design | What it is |
   |---|---|
   | Invoice with GiroCode (standard) | letterhead right, address, items, payment information with QR code |
   | Invoice without QR code | the same without the code |
   | QR-bill Switzerland | items and the Swiss payment part at the bottom of the last page |
   | Invoice with Austrian payment slip (pre-printed) | items and content for pre-printed payment slips |
   | Letter, address left (standard) | window left, letterhead right, fold marks |
   | Letter, address right / with sender left, Simple letter | other arrangements of the letter |
   | Blank invoice, Blank letter | no blocks |

   Letter templates exist only with [letters by post](letters.md). *Duplicate* in the list copies an existing template.

### Edit a template

1. In the list **Edit**. On the left are *Name*, *Page settings* and the **blocks**, on the right the preview.
2. Open a block to set it. Arrows move it, the copy icon duplicates, the bin deletes it. **Add block** offers the blocks of the kind (invoice items only in invoices, letter text only in letters).
3. The preview is made anew after every change, also before saving, with made-up data (open or paid invoice, credit note). **Refresh** forces it, **Open in a new tab** shows the PDF in the browser (often the only way on a phone).
   Notes above it say what is missing (for example the IBAN for a QR code).
4. Save. A text with an unknown placeholder cannot be saved; the field names it. **Sample PDF** in the list opens the saved template with sample data.

### Set blocks and page

| Block | What it shows |
|---|---|
| Letterhead (organisation) | name, address, e-mail, website, if you like the logo |
| Text, Details | text with placeholders; rows of label and value (empty rows disappear) |
| Image | the logo or an uploaded image (PNG, JPEG, GIF up to 1 MB) |
| Address | placement in the text, *Window left*, *Window right* or at a position of its own; sender line |
| Invoice details, Invoice items | date, due date, reference; items with discounts, total, paid, open |
| Payment information, GiroCode, QR payment part Switzerland, Austrian payment slip | the [payment codes](#payment-codes) |
| Letter text | subject, text and enclosures of the mailing or mail |
| Space, Line, Page break | layout |

Every block has *Place and spacing* (closed): **Width in the row** (whole row down to one quarter; consecutive narrow blocks share a row, e.g. items ⅔ and GiroCode ⅓), *Alignment*, *Space before/after* and
**Position: fixed on the first page** (millimetres from the paper edge, e.g. a GiroCode top right at x 160, y 20). The *Page settings* decide font (DejaVu Sans, Serif or Sans Mono), size, margins, header and footer
(standard: the footer of the organisation) and fold marks.

Write **placeholders** as in [mail templates](mail.md), in double curly brackets; the list is under the preview:

| Placeholder | Example |
|---|---|
| `{{ organisation.name }}`, `.address`, `.email`, `.website`, `.iban`, `.footer` | your data from the organisation |
| `{{ recipient.name }}`, `{{ recipient.address }}` | Kim Krause · Gartenweg 4, 1234 Hügelstadt |
| `{{ invoice.number }}`, `.title`, `.total`, `.open`, `.due_on`, `.reference` | R516 · Invoice · €775.00 · €675.00 · 15.03.2027 · RF59R516 |
| `{{ document.date }}`, `{{ letter.subject }}` | 01.03.2027 · Invitation to the general meeting |

A placeholder of an invoice is empty in a letter and the other way round. Conditions work as in mails, e.g. `{% if invoice.overdue %}Please transfer {{ invoice.open }} today.{% endif %}`. Only plain text is ever printed, never HTML.

### Assign templates

1. *Finance → Settings → Invoices*, section **Templates of invoices and letters**.
2. Choose the template at *Invoices* (and, with letters, *Letters*). With a second invoice template, *Membership fees*, *Invoices of events*, *Payment reminders* and *Credit notes* appear too. An empty field uses the template of *Invoices*.
3. A template in use cannot be deleted; choose another one first.

Portal, mail attachment and payment confirmation use the same template as the invoice. Invoices already issued keep their content; only their look follows the template.

## Payment codes

**GiroCode (EPC QR code):** appears on invoices in **euro** with an open amount and an IBAN in the invoice settings, as part of the payment information or as a block of its own. The banking app reads recipient, IBAN, amount and reference. Not on paid invoices and credit notes.

**QR-bill Switzerland:** receipt and payment part sit at the bottom of the last page (a page of their own if there is no room). You need an IBAN of Switzerland or Liechtenstein (*Finance → Settings → Invoices*), the address of the organisation
with street and house number in one line and postal code and town in the next, and an open amount in francs or euro. With a QR-IBAN the invoice carries a 27-digit QR reference instead of the RF reference everywhere; the payment import recognises it. As separator choose
*Dashed line with scissors* for plain paper or *None* for perforated paper. Foreign characters are written in Latin letters, because the code knows only those.

**Austrian payment slip (pre-printed):** the block prints **only the content** (recipient, IBAN, BIC, amount, reference) into **pre-printed payment slips**; Kasmin does not print the red slip. Banks often refuse a slip printed on white paper. Align it once per printer:

1. Create a template from *Invoice with Austrian payment slip*, open **Sample PDF** and print it on plain paper.
2. Hold the printout against the light over a pre-printed slip.
3. If everything is shifted the same, change **Move right (+) / left (−)** and **Move down (+) / up (−)**. If only one field is wrong, change its row and column under *Grid and fields of the slip*.
4. Print on a pre-printed slip, check it and save.

Only invoices in euro with an open amount get the content. *Payment reference or purpose* chooses whether the RF reference (recommended, the payment import recognises it) or the invoice number is entered.

## Typical mistakes

- **The QR code is missing.** The IBAN is missing, the invoice is not in euro (GiroCode) or is paid, or the address of the organisation lacks the required two lines; the note above the preview says so.
- **Both codes in one template.** Usually one is enough; the editor warns.
- **The template cannot be deleted.** It is still assigned: choose another one under *Invoices* first.
- **Many letters get slow.** If letter and invoice template have different page settings (font, margins, header and footer), the PDF takes about three times as long and holds fewer letters; keep them the same.
- **The preview stays empty.** On a phone use **Open in a new tab**; the preview needs JavaScript.

## Related topics

- [Letters by post](letters.md)
- [Mails and templates](mail.md)
- [Invoices](../money/invoices.md)
- [Payments and bank reconciliation](../money/payments.md)
- [Organisation, logo and footer](mail.md#set-logo-footer-and-colour)
