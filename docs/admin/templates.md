# Templates of invoices and letters

Since package 20 the invoices, credit notes, payment reminders and the letters of *To print* are printed with
**templates** that you design yourself: as many as you like, each with a name, made of **blocks** (letterhead, address,
text, invoice items, payment codes …) that you add, remove and move. A **live preview** shows the real PDF while you edit.
After the update nothing changes by itself: the invoice and the letter Kasmin printed so far are the two **standard
templates**, and they print exactly as before.

Who can use it: *Accounting → Settings → Templates*. Who may change the invoices (*Finance: edit*, e.g. *Treasurer*) or the
settings (*Administrator*) creates, edits, duplicates and deletes templates; who may only view the finance (*Auditor*) looks
at them and their sample PDFs. Which template prints what is set in *Accounting → Settings → Invoices* (section 8).

## 1. How it works

```text
template  = page settings (font, margins, header, footer, fold marks)
          + blocks from top to bottom (each: its own settings + place and spacing)
          │
          ├─ filled with an invoice ──► PDF of the invoice (download, mail attachment, portal, letter enclosure)
          ├─ filled with a letter ────► page of the letters PDF ("To print")
          └─ filled with sample data ─► preview in the editor, sample PDF, REST/MCP preview
```

- A template is of one **kind**: *invoice* (also credit notes and the invoice of a payment reminder) or *letter*. The kind
  decides which blocks it offers – the invoice items only in invoices, the letter text only in letters.
- The PDF is made by DomPDF on the server, as before. Everything in a template is **text or a setting**, never HTML or
  code: placeholders are filled in a sandbox, images are embedded by Kasmin itself (section 6).
- One language per installation: a template has one text. The fixed words of the blocks (*Invoice*, *Due on*, *Total* …)
  are in the language of the installation.

## 2. Creating a template

*New template* asks for a **name** and a **design** to start from. The template is a copy of the design; everything can be
changed afterwards. *Duplicate* copies an existing template.

| Design | Kind | What it is |
|---|---|---|
| Blank invoice / Blank letter | invoice / letter | no blocks, standard page settings |
| Invoice with GiroCode (standard) | invoice | the invoice as Kasmin printed it before package 20: letterhead right, address, title, invoice details, items, payment information with the EPC QR code |
| Invoice without QR code | invoice | the same without the QR code |
| QR-bill Switzerland | invoice | letterhead left, address in the window on the right, items and the Swiss payment part at the bottom of the last page (no payment text: the payment part says it, and the content fits above it) |
| Invoice with Austrian payment slip (pre-printed) | invoice | compact as a letter – letterhead right, address in the window on the left – and the items, without payment text (the slip says it); the content of the slip printed into pre-printed slips (section 7) |
| Simple letter | letter | letterhead, address and date in the text, letter text |
| Letter, address left (standard) | letter | the letter of *To print* before package 20: window left (DIN 5008 / ÖNORM A 1080), letterhead right, fold marks |
| Letter, address right | letter | letterhead at the top, address in a window on the right, date on the left |
| Letter, address right with sender left | letter | the sender block on the left beside the address window on the right |

## 3. The editor

The editor is two columns (on a phone one below the other):

```text
┌─ left: the form ─────────────────────────┐ ┌─ right: preview ─────────────────────┐
│ Name                                      │ │ Sample: open invoice ▾  Currency ▾  │
│ ▸ Page settings                           │ │ Notes: missing IBAN, warnings …     │
│ Blocks                                    │ │ ┌─────────────────────────────────┐ │
│  1. Letterhead (organisation)   ↑ ↓ ⧉ 🗑 │ │ │      the real PDF               │ │
│  2. Address of the recipient    ↑ ↓ ⧉ 🗑 │ │ │      (sample data)              │ │
│  3. Text: {{ invoice.title }} …           │ │ └─────────────────────────────────┘ │
│  + Add block                              │ │ ▸ Placeholders                      │
└───────────────────────────────────────────┘ └──────────────────────────────────────┘
```

- **Blocks** are closed in the list and show their kind and the start of their text; a click opens their settings. The
  arrows move a block up or down, the copy button duplicates it, the bin removes it. *Add block* offers the blocks of the
  kind of the template.
- The **preview** is the real PDF, made from what is in the form – also before saving – with made-up sample data (an
  open, a paid invoice or a credit note; euro or Swiss francs). It is made again **800 ms after the last change**; making it
  takes a few hundred milliseconds. *Refresh* makes it at once, *Open in a new tab* shows it in the PDF viewer of the
  browser (on phones, whose browsers often show no PDF in a page, this is the way to see it).
- **Notes** above the preview say what the template still needs: *Missing* (e.g. no IBAN for a QR code, a placeholder that
  does not exist), *Warning* (the Austrian payment slip, two payment codes) and *Note* (which reference the Swiss QR-bill
  carries).
- **Save** keeps the changes. A text with a placeholder that does not exist cannot be saved; the field says which one.
- *Sample PDF* (in the list and in the editor) opens the saved template with sample data.
- Keyboard: every field, the buttons of the blocks (move, copy, remove, open) and the controls of the preview are reachable
  with the tab key; the notes are a list read by screen readers, the payment-slip warning is an alert.

## 4. Page settings

| Setting | Default | Meaning |
|---|---|---|
| Font | DejaVu Sans | DejaVu Sans, Serif or Sans Mono – they have the characters of all European languages (ä, ł, ř, €) |
| Font size | 10 pt | the text of the page; blocks can have their own |
| Margins | 22 / 20 / 28 / 20 mm (top, right, bottom, left) | the space for the content; header and footer are in the margins |
| Header on every page | off | a text with placeholders of the organisation (e.g. `{{ organisation.name }}`) and/or the logo, in the top margin |
| Footer on every page | on, `{{ organisation.footer }}` | in the bottom margin: the legal footer of the settings of the organisation |
| Fold and hole marks | on in the letter designs | short lines at 105 and 210 mm (folding) and 148.5 mm (hole punch), 5 mm from the left edge |

## 5. Blocks

| Block | Settings | Remarks |
|---|---|---|
| Letterhead (organisation) | logo, width of the logo, colour of the name | name, address, e-mail and website from the settings of the organisation |
| Text | text with placeholders, style (normal, heading, small and grey), size, bold, italic, colour, leave out empty lines | the text is printed as written; line breaks stay |
| Image | logo of the organisation or an uploaded image (PNG, JPEG, GIF, at most 1 MB), width | |
| Address of the recipient | placement: in the text, window left, window right, window at a position of its own; sender line and its text | empty lines are left out; the window is 85 × 45 mm, the sender line in its first 17.7 mm |
| Details | rows of label and value (with placeholders) | a row whose value stays empty is left out – e.g. *Customer number* |
| Invoice details | – | invoice date, due date, cancelled invoice of a credit note, event, VAT number, reference |
| Invoice items | – | the lines with discounts, total, already paid, open; invoices made before discounts were their own lines keep their look |
| Payment information | bank details, GiroCode beside it | the text with amount and due date; on a paid invoice the stamp *Paid*, on a credit note its text |
| GiroCode (EPC QR code) | size, text below | its own block, e.g. at the top right |
| QR payment part Switzerland | separation line (scissors, dashed, none) | section 7 |
| Austrian payment slip | position of the slip, offsets, grid and fields | section 7 – only for pre-printed slips |
| Letter text | subject, list of enclosures | the text of the mailing, invitation or mail of an automation |
| Space, Line, Page break | height; thickness and colour; – | |

**Place and spacing** (in every block, closed by default):

- **Width in the row** – *whole row*, *three quarters*, *two thirds*, *half*, *one third*, *one quarter*. Blocks with less
  than the whole width that follow each other share **one row** as long as they fit (e.g. ½ + ½, ⅔ + ⅓, ¼ + ¼ + ½); the
  next one starts a new row.
- **Alignment** – left, centre, right (*as the block*: the letterhead is right-aligned, everything else left).
- **Space before / after** in millimetres.
- **Position: fixed on the first page** – the block is placed at *x / y* millimetres from the edge of the paper with its
  own width and takes no room in the text (as the letterhead and the date of the standard letter). Example: a GiroCode at
  the top right of the first page = GiroCode block, fixed, x 160 mm, y 20 mm, width 35 mm.

```text
Example of rows                       ┌──────────────────────────────┐
  Text ½  "Customer no. 4711"         │ Customer no. 4711 │ Date …   │  ← one row (½ + ½)
  Details ½  Date {{ document.date }} │ Invoice R516                 │  ← heading, whole row
  Text  heading                       │ ⅔ items          │ ⅓ QR code │  ← ⅔ + ⅓
  Invoice items ⅔ + GiroCode ⅓        └──────────────────────────────┘
```

## 6. Placeholders

Texts (text blocks, details, sender line, header and footer) take placeholders in double curly brackets, the same syntax
as the mail templates. The list is also below the preview.

| Placeholder | Example |
|---|---|
| `{{ organisation.name }}`, `.address`, `.address_line`, `.email`, `.website`, `.iban`, `.bic`, `.bank`, `.footer` | Summer Club · Club house, River road 2, 1234 Hilltown |
| `{{ recipient.name }}`, `{{ recipient.address }}` | Kim Krause · Garden lane 4 / 1234 Hilltown |
| `{{ document.date }}` | 1 March 2027 (the invoice date, the date of the letter) |
| `{{ invoice.title }}`, `.number`, `.issued_on`, `.due_on` | Invoice · R516 · 1 March 2027 · 15 March 2027 |
| `{{ invoice.total }}`, `.paid`, `.open`, `.currency` | 775,00 € · 100,00 € · 675,00 € · EUR |
| `{{ invoice.reference }}`, `.event`, `.for` | RF59R516 · Summer camp 2027 · Deposit |
| `{{ invoice.overdue }}`, `{{ invoice.credit_note }}` | for conditions |
| `{{ letter.subject }}` | Invitation to the general meeting |

Examples:

```text
{{ invoice.title }} {{ invoice.number }}
{% if invoice.overdue %}This invoice is overdue – please pay {{ invoice.open }} today.{% endif %}
{% if invoice.credit_note %}{% else %}Please transfer {{ invoice.open }} by {{ invoice.due_on }}.{% endif %}
Customer no. 4711 · {{ organisation.website }}
```

- **Leave out empty lines** (on by default) removes a line that stays empty, e.g. when the organisation has no website.
- A placeholder of an invoice is empty in a letter and the other way round; the check before saving uses the sample data
  of the kind of the template.
- **Security:** the texts go through a sandbox (Twig with only `if`, `for`, `set` and a few filters such as `upper`,
  `default`, `trim`; no functions, no methods, no access to objects; at most 1 MB per value and 10,000 passes of loops, as
  for the [mail templates](mail.md)). Everything outside the placeholders and every value is
  **escaped**: `<b>` is printed as `<b>`, not as bold; no HTML, CSS, scripts, images or links come into the PDF through a
  template. Images are only the logo and uploaded images, checked by their content and embedded into the PDF; an image block
  can only name an image of the templates (folder `document-images`), never another file of the server; DomPDF loads
  nothing from addresses and no file but the images of the PDF, which Kasmin writes for it into a temporary folder of their
  own. A text that cannot be filled (e.g. the template was changed through
  the database) is left out of the PDF of a family and named in the notes of the editor – the invoice is still sent.

## 7. Payment codes

### GiroCode (EPC QR code)

As before: for invoices **in euro** with an **open amount** and an **IBAN** in the invoice settings, the EPC QR code
(version 002, SEPA credit transfer) with recipient, IBAN, BIC, amount and the RF reference. Banking apps in Austria,
Germany, the Netherlands, Belgium, Finland … read it. Not on paid invoices and credit notes. As block *Payment information*
(beside the text) or as block of its own anywhere.

### QR-bill Switzerland

The **receipt and payment part** of the Swiss QR-bill (SIX, Implementation Guidelines 2.3; data, checks and the QR code
with the Swiss cross come from the free library *sprain/swiss-qr-bill*, MIT licence). It is always at the **bottom of the
last page**, 210 × 105 mm: when the content leaves no room for it there, it comes on a page of its own.

```text
┌──────────── A4 ────────────┐
│ letterhead, address, items │
│ …                          │  ← content above 192 mm
├ ✂ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ┤  ← 192 mm from the top
│ receipt │ payment part     │
│ 62 mm   │ QR 46 × 46 mm    │  105 mm
└─────────┴──────────────────┘
```

What it needs (the editor says what is missing):

| Requirement | Where |
|---|---|
| IBAN of Switzerland or Liechtenstein (`CH…`/`LI…`) | *Settings → Invoices* |
| Address of the organisation: street and number in one line, postal code and town in the next (e.g. `Lake road 12` / `8000 Zürich`) | *Settings → Organisation* |
| Currency CHF or EUR | the event (invoices of events) or the invoice |
| Open amount | invoices only; paid invoices and credit notes get no payment part |

- **QR-IBAN** (institution identification 30000–31999): the payment part carries a **27-digit QR reference** made from
  the invoice (its id, with the check digit modulo 10 recursive), e.g. `00 00000 00000 00000 00000 00011`. A bank refuses
  the RF reference for a QR-IBAN, so with a QR-IBAN this QR reference is shown **everywhere** (follow-up N1, 192B): the
  invoice details and the payment information of the PDF, the placeholder `{{ invoice.reference }}` of mails and templates,
  the invoices in the portal, the page of the invoice and `payment_reference` over REST/MCP (`reference` stays the RF
  reference the invoice is stored with). The import of payments recognises it – with or without the blanks – and matches the
  payment, **always**: also after the IBAN was changed, the invoices sent with the old QR-IBAN are still recognised (194B).
- **Ordinary IBAN**: the payment part carries the **RF creditor reference** of the invoice (e.g. `RF59R516`), as the
  GiroCode does.
- The debtor (*Payable by*) is printed with a structured address when the address of the invoice has the same two lines;
  otherwise the empty box for name and address is printed – the payment part stays valid. The same happens when the country
  of the payer is not a known country code (e.g. `XX`).
- **Characters:** a QR-bill knows only Latin letters (basic Latin, Latin-1, Latin Extended-A, Ș ș Ț ț and €). Kasmin writes
  every other character in Latin letters for the code *and* the text beside it – `Иван Петров` becomes `Ivan Petrov`,
  `„Sommer“` becomes `"Sommer"`, an emoji is left out. Without this the code would carry an empty name while the text showed
  the original one.
- Separation line: *dashed line with scissors* for plain paper, *none* for paper with perforation.
- Usually a template has either the GiroCode or the Swiss payment part; the editor warns when it has both.

### Austrian payment slip (pre-printed)

> **Only for pre-printed payment slips.** The block prints **only the content** – recipient, IBAN, BIC, amount and payment
> reference (or purpose) – into the fields of **payment slips that are already printed** (*Zahlungsanweisung*, sheets of A4
> with the slip at the bottom, as printers and banks sell them). **Kasmin does not print the red form itself.** A slip
> printed on plain white paper is often **refused by banks**, and printing the form would use a lot of ink. Test the
> alignment with one sheet first. As soon as a template uses the block, the editor shows this warning above the preview.

The fields of the slip lie on the grid of a typewriter: **10 characters per inch (2.54 mm)** and **6 lines per inch
(4.233 mm)**; every character is placed on its own position of the grid, as the boxes of the slip expect.

| Field | Part | Row | Column | At most |
|---|---|---|---|---|
| Recipient | payment order | 1 | 0 | 54 characters |
| IBAN (in groups of four) | payment order | 4 | 0 | 34 |
| BIC | payment order | 7 | 0 | 11 |
| Amount (flush right, `675,00`) | payment order | 7 | 30 | 14 |
| Payment reference (RF…) | payment order | 10 | 0 | 35 |
| Purpose (instead of the reference: *Invoice R516*) | payment order | 12 | 0 | 54 |
| Recipient, IBAN, amount, reference | receipt (left part) | 1, 4, 7, 10 | 0 | 21 |

Start values: the slip starts **192 mm** from the top of the paper, the grid of the payment order 66 mm and that of the
receipt 6 mm from the left edge, the first row 13 mm below the top edge of the slip. These are **start values**: slips of
different printers differ by a few millimetres and every printer feeds the paper a little differently.

**Calibration** (once per printer and kind of slip):

1. Create a template from *Invoice with Austrian payment slip*, open *Sample PDF* and print it on **plain paper**.
2. Hold the print against a pre-printed slip (against the light or on a window).
3. Everything shifted by the same amount: *Move right/left* and *Move down/up* (e.g. +1.5 mm, −2 mm).
4. One field in the wrong place: *Grid and fields of the slip* → its row and column; the pitch only if the characters do
   not fit the boxes.
5. Print one pre-printed slip and check it; then save.

Only invoices in euro with an open amount get the content of the slip; the option *Payment reference or purpose* chooses
whether the RF reference goes into *Zahlungsreferenz* (recommended: the import of payments recognises it) or the invoice
number into *Verwendungszweck*. On the page of the slip nothing else is printed into its area – also not the footer. When the
items do not fit above the slip (more than about six lines), the slip is filled on a second page; both sheets then come from the tray
with the pre-printed slips.

## 8. Which template prints what

*Accounting → Settings → Invoices*, section **Templates of invoices and letters**:

| Purpose | Used for | Empty |
|---|---|---|
| Invoices | every invoice without a template of its own below | (required) |
| Membership fees | invoices of membership fees and joining fees | as invoices |
| Invoices of events | invoices of registrations (all instalments) | as invoices |
| Payment reminders | the invoice attached to a payment reminder or overdue notice (mail and letter) | the template of the invoice |
| Credit notes | credit notes of cancelled invoices | as invoices |
| Letters | letters of *To print* (the invoices of a letter keep their own template) | (required) |

```text
invoice PDF
  ├─ attached to a payment reminder / overdue notice and "Payment reminders" set? ──► that template
  ├─ credit note ──────────► "Credit notes"      ┐
  ├─ membership fee ───────► "Membership fees"   ├─ set? else ──► "Invoices" ──► (none: the standard design)
  ├─ of an event ──────────► "Invoices of events"┘
  └─ other ────────────────► "Invoices"
```

- A template that is used cannot be deleted; choose another one first.
- The paid copy of the payment confirmation, the portal and the REST API use the same template as the invoice.
- **Letters with their invoices:** when the letter template and the invoice template have the same page settings (font,
  margins, header, footer), a letter and its invoices are one PDF document as before; otherwise each is made on its own and
  the parts are joined into one file.

## 9. Update: the standard templates

The update makes two templates, *Standard invoice* and *Standard letter* (in the language of the installation), and sets
them for *Invoices* and *Letters*. They are the fixed invoice and letter of the versions before, block by block: **what is
printed does not change** (a test compares the invoices with the HTML of the old version character by character, the letters
were compared as images). Nothing has to be done after the update.

- Logo and footer of the settings stay in use: the footer through `{{ organisation.footer }}`, the logo through the
  letterhead (*Logo*) or an image block.
- Changing a standard template is allowed; it is then yours (the installer never changes it again).
- Invoices issued before keep the content they had (number, lines, amounts never change); only their look follows the
  template – as before, an invoice PDF is made when it is needed, not stored.

## 10. REST API and MCP

Scope `finance:read` (as the invoices); templates are changed in the editor.

| REST | MCP | What |
|---|---|---|
| `GET /api/v1/document-templates` | `list_document_templates` | all templates: id, name, kind, design, `used_for`, `standard` |
| `GET /api/v1/document-templates/{id}` | `get_document_template` | one template with `page`, `blocks` (in order, each `type` and `data`) and `problems` (level and message, as in the editor) |
| `GET /api/v1/document-templates/{id}/preview` | `preview_document_template` | the PDF: sample data (`variant` = `open`, `paid`, `credit_note`; `currency` = `EUR`, `CHF`) or a real invoice (`invoice` = its id, only templates of invoices; logged like a download of the invoice) |

Example:

```bash
curl -H "Authorization: Bearer $TOKEN" "https://camp.example.org/api/v1/document-templates/3/preview?variant=open&currency=CHF" -o preview.pdf
```

## 11. Limits

- **Web hosting:** an invoice with a template takes about as long as before (a few hundred milliseconds, about 30 MB);
  the preview is one such PDF per change. A template with the Swiss payment part or the Austrian slip is made twice (the
  first time to find the end of the content), so it takes about twice as long. A letters PDF of 40 letters with their
  invoices stays within 30 seconds and 128 MB (see [Hosting](hosting.md)); when the letter template and the invoice templates
  have different page settings, every letter and every invoice is a DomPDF document of its own, which takes about three times
  as long – a PDF then holds **15 letters** (with a payment part at the bottom **10**), more are printed in parts or in the
  background. Keep the page settings the same if you print many letters at once. A header or footer with a placeholder of
  the single document – `{{ document.date }}`, `{{ recipient.name }}`, `{{ invoice.… }}`, `{{ letter.subject }}` – counts as
  different page settings too: the date of a letter is the day it was written, that of its invoice the day it was issued;
  `{{ organisation.… }}` is the same on every page and does not.
- **Fonts:** DejaVu Sans, Serif and Sans Mono (embedded, only the characters used). The Swiss payment part uses Helvetica,
  as its style guide asks.
- **Images:** PNG, JPEG or GIF, at most 1 MB; they are embedded into every PDF, so a large image makes every invoice large.
  In a PDF of many letters an image is embedded once, however many letters and invoices show it: Kasmin writes each image
  of the PDF once into a temporary folder of its own, which is the only folder DomPDF may read from, and deletes it
  afterwards. 40 letters with a logo of 1 MB therefore stay within 128 MB (about 7 s).
- **Positions** are millimetres on A4; *fixed* blocks are placed on the first page of the document.
- The **live preview** needs JavaScript; mobile browsers often show no PDF inside a page – use *Open in a new tab*.
- Related pages: [Invoices and payments](invoices.md), [Letters for people without e-mail](letters.md).
