# Invoices and payments

Kasmin creates invoices per family, sends them as PDF with a QR code for banking apps, imports bank statements,
matches payments and sends reminders and payment confirmations. Once the accounting has started, invoices, payments
and refunds are booked in it by themselves (section 7).

Who can use it: the roles *Administrator*, *Board* and *Treasurer*; *Auditors* can view everything but change
nothing. Legal guardians see their family's invoices in the portal.

## 1. Organisation data

*Accounting → Invoice settings*:

| Setting | Meaning |
|---|---|
| Name, address, e-mail, website | printed on every invoice |
| Footer (legal notice) | e.g. register number, seat, contact – small print at the bottom of every invoice |
| IBAN, BIC, bank | bank account for transfers; the IBAN is checked. Without IBAN no QR code is printed |
| Number format | `{number}` = sequential number, `{year}` = year, e.g. `R{number}` → R516 or `{year}-{number}` → 2027-516 |
| Next number | the next invoice gets this number. After importing old invoices, set it to the next free number |
| Own numbers per year | numbers start with 1 every year; the number format then needs `{year}` |
| Payment term | days until an invoice is due, if the instalment has no own due date |
| Reminder before due date | a friendly reminder this many days before the due date (default 3, 0 = none) |
| Reminders after … days | reminders after the due date, comma-separated (default `7,21`) |
| Reminder fees | optional, off by default: one amount per reminder after the due date, separated by semicolons in the same order, e.g. `0;5` = no fee for the first, 5 € for the second reminder |
| Attach the paid invoice | the payment confirmation contains the invoice marked "paid" |

## 2. Prices, payment plan and discounts (per event)

*Events → edit event*:

- **Price per role** (e.g. child, junior counsellor) in the *Roles* section.
- **Role discount** (optional), e.g. for junior counsellors. It *replaces* the sibling discount, but the person still
  counts as a sibling, so younger siblings keep their position.
- **Counts as sibling**: whether registrations in this role count for the sibling discount (usually yes for
  children and junior counsellors, no for staff).
- **Payment plan** (*Prices, payment plan and sibling discount*): any number of instalments, each with a name that is
  unique within the event, either a **fixed amount** (e.g. deposit 100 €) or the **remaining amount** (price minus all
  fixed instalments). Each
  instalment has a fixed due date or "due after … days", can be marked refundable, and has the switch *Apply
  discounts* – usually discounts are applied to the balance only, not to the deposit.
- **Sibling discount**:
  - *Staggered*: the 2nd child gets the amount once, the 3rd child twice and so on, up to the **cap** (e.g. cap 3:
    from the 3rd child on the discount stays at twice the amount).
  - *All siblings the same*: every child gets the amount once at least the minimum number of children take part.
  - *Who pays the full price*: the oldest child (default), the most expensive registration, or by registration order.
- **Reminder days** per event (optional, otherwise the global setting).

Example: price 420 €, deposit 100 € (no discounts), balance = 320 €, staggered 25 € with cap 3. Three siblings pay
deposits of 3 × 100 € and balances of 320 €, 295 € and 270 €.

On the invoice, every discount is **its own position** below the line it belongs to – e.g. *Balance Ben 320.00* and
below it *Sibling discount (2nd child) −25.00* –, so nobody has to work out the amount, and the statistics count the
discounts by kind. Invoices issued before version 0.31 keep their old look (discount in the same line).

- **Prices by age or registration date**: e.g. a lower price for younger children, early bird until a date or a late
  price from a date on. The first line that fits counts; without a fitting line the price of the role.
- **Reduced place**: in the list of participants, *Reduced place* sets the total price of one person (0 = free) with a
  reason. Price and reason can only be set and seen by finance roles; a reduced place gets no sibling discount.
- **Membership fee as instalment**: the kind *Membership fee* uses the yearly fee of a membership type; it is not
  invoiced twice in a year.
- **After payment** (per instalment): confirm the place, add the person to a group, remove the person from a group.

### Cancellation rules

Per event: cancellation conditions (a text) and a cancellation fee; per instalment: refundable or not,
and until how many days before the start. Legal guardians see what applies today **before** they cancel in the
portal. Administrators cancel in the list of participants and enter a reason. The cancellation fee is charged once, when
a refundable instalment is refunded.

### Membership fees per year

*People → Membership types* holds the name (unique) and the yearly fee per type. The automation *Membership fees* creates one invoice
per family; fees already invoiced as an instalment of an event of the same year are skipped.

## 3. Invoice run

*Accounting → Invoices → Invoice run*: choose the event and the instalment. Kasmin creates one **draft** per family
(all registered, confirmed or offered participants; waitlist entries are not invoiced). The payer is the family's
invoice recipient, otherwise the first legal guardian. Running it again only adds families that have no invoice
for this instalment yet.

Check the drafts (lines, discounts), then select them and use **Issue and send**: each invoice gets its number and
a **structured creditor reference** (RF reference, ISO 11649, e.g. `RF32R2`) and is sent with the template
*Invoice* and the PDF attached. Drafts can still be deleted; issued invoices cannot – they are cancelled.

The PDF contains an **EPC QR code** ("GiroCode"/"Scan to pay") for euro invoices: banking apps fill in recipient,
IBAN, amount and reference automatically.

## 4. Payments and bank import

- **Record payment** on an invoice for cash or single transfers (partial payments possible).
- **Bank import** (*Accounting → Payments → Bank import*): upload the CSV or Excel (XLSX) export of your bank account
  and enter which column holds date, amount, reference and (optional) name and IBAN. The mapping is remembered.
  Only incoming payments are imported; the same row imported twice is detected. The file is deleted afterwards.
- Matching:
  - **Matched automatically** – the reference contains the RF reference or the invoice number and the amount is not
    more than the open amount;
  - **Suggestion** – same amount as an open invoice and the payer's last name appears in the name; confirm with one
    click (or select several and *Confirm suggestions*);
  - **Not matched** – assign by hand or *Ignore* (e.g. other income).
- **Several invoices in one transfer**: booked automatically if all references are in the text and the sum fits;
  otherwise use *Split*. What is left stays unassigned.
- **Too much paid**: the rest becomes a **credit** of the family with a refund proposal. Use it for another
  invoice or pay it back.
- **Refunds** (*Accounting → Refunds*): amount, payer, IBAN and reason. Make the bank transfer, then mark it as
  *Paid back* – or *Keep as credit*. Kasmin never transfers money itself.
- When an invoice is paid in full, the payer gets the **payment confirmation** (template *Payment confirmation*,
  optionally with the paid invoice attached), and subscribers of the notification topic *payments* are informed.

## 5. Reminders, deadlines, credit notes

- The automation *Payment reminders* ([Automations](automations.md)) runs daily and **asks for approval first**: a friendly
  reminder before the due date (template *Payment reminder (before due date)*) and reminders after the due date
  (template *Payment reminder (overdue)*), each once per invoice. Paid invoices get none; invoices issued within
  the reminder window get no "due soon" reminder.
- A **reminder fee** (optional) is an own invoice attached to the reminder; there is no fee on a fee.
- The automation *Release places of unpaid invoices* proposes to cancel places that are still unpaid some days after the last
  reminder.
- **Extend deadline** changes the due date of a single invoice.
- **Cancel (credit note)** creates a credit note with its own number and the negative amount; the invoice stays for
  traceability with status *cancelled*. What was already paid becomes a credit with a refund proposal.
- **Corrections**: issued invoices never change. When a cancellation, a sibling or a price changes the amount, drafts are
  recalculated at once and the automation *Correct invoices* proposes a credit note and a new invoice. Payments move to
  the new invoice, only the difference is proposed as a refund. The family sees the old and the new document.

## 6. Portal

Legal guardians see under *Invoices* all issued invoices of their family with open amount, due date, reference
and status (open, partially paid, paid, overdue) and can open the PDF.

## 7. Bookings

As soon as the accounting has started – with its first period (*Accounting → Settings → Periods*) – Kasmin books
the documents of this page in the double-entry accounting by itself. Nobody types these bookings, and they are never
changed: what changes later is a booking of its own.

| What happens | Debit | Credit | Date |
|---|---|---|---|
| Invoice issued | *Receivables* of the payer: the total; *Discounts given*: each discount | the income account of each line: the amount before the discount | date of the invoice |
| Credit note (cancellation, correction) | the accounts of the invoice, the other way round | | date of the credit note |
| Payment assigned to an invoice | *Bank* (cash payments: *Cash*) | *Receivables* of the payer | day of payment |
| More paid than open | *Bank* | *Receivables*, the rest *Credits of families* | day of payment |
| Credit used for an invoice | *Credits of families* | *Receivables* | the day it is used |
| Invoice cancelled after a payment | *Receivables* | *Credits of families* | date of the credit note |
| Refund paid back | *Credits of families* | *Bank* | day of the refund |

**Income account of a line**: reminder fees go to *Reminder fees*, cancellation fees to *Cancellation fees*. Otherwise
the income account of the instalment (*Events → edit → Prices, payment plan and sibling discount*), if one is set;
membership fees – an instalment of the kind *Membership fee* or the yearly membership fee invoice – go to the account of
the membership type (*People → Membership types*), otherwise *Membership fees*; other lines of an event to *Income from
events*; invoices without an event to *Other income*.

**Cost centre of a line** (the field is shown while *Use cost centres* is on): the one of the instalment, for membership
fees the one of the membership type (e.g. the camp, if the fee is a fixed part of its costs), the one of the event, the
one of the event series; without any of these the standard cost centre of the account, else the standard cost centre.

Good to know:

- Payments of the bank import that are **not assigned yet are not booked**. They are booked when you assign them, with
  the day of payment. Assign them before you close a period.
- Documents dated **before the first period** are not booked; what is open then (invoices, credits) belongs into the
  opening booking.
- A bank account of the chart of accounts with the IBAN or the name that the bank import names gets its payments; all
  other transfers go to *Bank*.
- If a booking fails – e.g. because no period covers its day yet, or its period is closed –, the invoice or payment is
  saved anyway and its booking waits; administrators get the system notification *A booking failed*, which names the
  period in the way and links to the periods. Kasmin never creates a period by itself: create the missing period
  (*Accounting → Settings → Periods → New period*) – this books the waiting documents of its days at once – or reopen the
  closed one and use *Book missing documents* on the same page. Kasmin also tries every night; on the command line
  `php artisan kasmin:book-documents` does the same. Every document is booked only once, so all of this can run at any
  time. See [Accounting → Documents wait for their period](accounting.md#documents-wait-for-their-period).

Example (invented numbers): two siblings, price 450.00 each, deposit 100.00 already invoiced, sibling discount 20.00
for the second child; the event is on the cost centre *Camp*. The balance invoice is 350.00 + 330.00 = 680.00:

| Account | Debit | Credit | Cost centre |
|---|---|---|---|
| Receivables (payer) | 680.00 | | |
| Income from events | | 350.00 | Camp |
| Income from events | | 350.00 | Camp |
| Discounts given | 20.00 | | Camp |

The family transfers 700.00; 20.00 are too much and become a credit:

| Account | Debit | Credit |
|---|---|---|
| Bank | 700.00 | |
| Receivables (payer) | | 680.00 |
| Credits of families | | 20.00 |

The 20.00 are paid back: *Credits of families* 20.00 to *Bank* 20.00. Afterwards the family owes nothing (receivables
0.00), the credit is 0.00, the bank has 680.00 more, and *Camp* shows income of 700.00 less 20.00 discounts.

## 8. Command line

| Command | Purpose |
|---|---|
| `php artisan kasmin:invoices:remind` | queue all reminders that are due at once, without approval (normally the automation does this) |
| `php artisan kasmin:book-documents [--from=2027-01-01]` | book the invoices, credit notes, payments and refunds that have no booking yet (from the first period or the given day on) |
| `php artisan kasmin:login-link <e-mail>` | print a one-time login link for a user (support, or when mail does not work yet) |
