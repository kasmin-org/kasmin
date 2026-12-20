# Invoices and payments

Kasmin creates one invoice per paying person and instalment, sends them as PDF with a QR code for banking apps, imports bank statements,
matches payments and sends reminders and payment confirmations. Once the accounting has started, invoices, payments
and refunds are booked in it by themselves (section 7).

Who can use it: the roles *Administrator*, *Board* and *Treasurer*; *Auditors* can view everything but change
nothing. In the portal, everybody sees the invoices they pay.

## 1. Organisation data

<a id="invoice-settings"></a>

*Finance → Settings → Invoices*:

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
| Templates of invoices and letters | which template prints invoices, membership fees, invoices of events, payment reminders, credit notes and letters – see [Templates](templates.md#8-which-template-prints-what) |

**How the invoice looks** is a template (*Finance → Settings → Templates*): letterhead, address, items,
payment information, GiroCode, a Swiss QR-bill or the content of a pre-printed Austrian payment slip, with a live preview
while editing. Details: [Templates of
invoices and letters](templates.md).

### The currency

*Administration → Organisation → Currency*: **euro** or **Swiss franc**, one for the whole installation. With the country Switzerland or
Liechtenstein Kasmin proposes francs. It can be changed until the first invoice, payment or booking is there; nothing is ever
converted, and there are no amounts in a second currency.

| | Euro | Swiss franc |
|---|---|---|
| Written as | `1.234,50 €` | `CHF 1’234.50` |
| To pay an invoice | GiroCode, Swiss QR-bill, Austrian payment slip | Swiss QR-bill – put this block into the [template](templates.md) |
| Transfer file for online banking | SEPA (pain.001) | domestic payment of the Swiss Payment Standards (pain.001, payment type D) |

**The transfer file in francs** goes only to accounts in Switzerland and Liechtenstein. A supplier with a QR-IBAN needs the reference of
its QR-bill, which Kasmin does not know: scan the bill in online banking and record the payment as already transferred. Kasmin names
the payees in both cases and books nothing. The file is made by the guideline of SIX (version 2.3, valid since November 2026) and was not
tried with a bank yet – upload one small payment first.

## 2. Prices, payment plan and discounts (per event)

*Events → edit event*:

- **Price per role** (e.g. child, junior counsellor, vision seeker – roles have free names, see
  [Participant roles](participant-roles.md)) in the tab *Roles and places*.
  Who pays less, e.g. junior counsellors, gets a role with a lower price.
- **Payment plan** (tab *Prices and instalments*): any number of instalments, each with a name that is
  unique within the event, either a **fixed amount** (e.g. deposit 100 €) or the **remaining amount** (price minus all
  fixed instalments). Each
  instalment has a fixed due date or "due after … days", can be marked refundable, and has the switch *Apply
  discounts*. A discount is taken off once per person: from the first instalment with this tick, and what does not fit there from
  the next one (discount 25 €, deposit 10 €: 10 € on the deposit, 15 € on the balance). If the deposit is to stay the same for
  everybody, remove the tick there.
- **Sibling discount** (*Add more functions → Sibling discount*):
  - *Staggered*: the 2nd child gets the amount once, the 3rd child twice and so on, up to the **cap** (e.g. cap 3:
    from the 3rd child on the discount stays at twice the amount).
  - *The same for all*: every child gets the amount once at least the minimum number of children take part.
  - The **oldest child** is always the first and pays the full price with *Staggered*.
  - Everybody counts who is registered by legal guardians (*Registered by* of the role): children and e.g. junior counsellors, not the
    team and not who registers itself.

  Siblings are the children of the same legal guardian – the [family](families.md) – who take part (see the example in
  [Children and their legal guardian](families.md#example-one-legal-guardian-three-children)); children of different legal
  guardians are no siblings. Who registered itself or is of the age at which guardianships end is no sibling. While *Use children and legal guardians* is off there is no sibling discount.
- **Reminder days** per event (optional, otherwise the global setting).

Example: price 420 €, deposit 100 € (no discounts), balance = 320 €, staggered 25 € with cap 3. Three siblings pay
deposits of 3 × 100 € and balances of 320 €, 295 € and 270 €. With a junior counsellor (price of the role 270 €) as the oldest:

```
                                      price   deposit   balance   sibling discount   to pay (balance)
 Ann, 15, junior counsellor (1st)      270      100       170            –                170
 Ben, 12, child (2nd)                  420      100       320          −25                295
 Cat, 10, child (3rd)                  420      100       320          −50                270
```

On the invoice, every discount is **its own position** below the line it belongs to – e.g. *Balance Ben 320.00* and
below it *Sibling discount (2nd child) −25.00* –, so nobody has to work out the amount, and the statistics count the
discounts by kind.

- **Prices by age or registration date**: e.g. a lower price for younger children, early bird until a date or a late
  price from a date on. The first line that fits counts; without a fitting line the price of the role.
- **Reduced place**: in the list of participants, *Reduced place* sets the total price of one person (0 = free) with a
  reason. Price and reason can only be set and seen by finance roles; a reduced place gets no sibling discount.
- **Membership fee as instalment**: the kind *Membership fee* uses the yearly fee of a membership type (types for a calendar
  year only); it is not invoiced twice in a year.
- **Membership for the duration of the event**: per role, people who are no members become members for the duration; the fee
  is a line of its own on the invoice of the first instalment, part of the price or in addition – see
  [Membership for the duration of an event](event-memberships.md#the-fee-on-the-invoice).
- **Member discount** per role, see below.
- **Cancellation** (*Add more functions → Cancellation*): the fee, and the terms people read before they register and cancel.
- **After payment** (per instalment): confirm the place, add the person to a group, remove the person from a group.

### Member discount

Per role of an event (*Prices and instalments → Add more functions → Member discount*), **Member discount (amount)** or **Member discount (%)** – one of them, not both. It is for
everybody who has a **running membership on the day of the registration** (the date of the registration in the
list of participants): not for people who are members only for the duration of an event, and not for who becomes a member after
registering.

- **Amount**: e.g. 20.00. **Percentage**: of the price of the person (the price of the role, or of the price by age or date that
  fits), rounded to the cent – 10 % of 420.00 are 42.00.
- It applies to the **same instalments as the other discounts** (*Apply discounts*), once in total, never more than is left
  of the instalment, and not to a reduced place (its price is set by hand).
- **Together with the sibling discount both apply**, each as a **position of its own** below the line, the member
  discount after the other one. In the invoice run, in corrections and in credit notes (with the opposite sign) alike.
- It is booked like the other discounts: the income before the discounts, the discount on the account *Discounts granted*,
  on the cost centre of the line. The statistics count it as *Member discount*.

```
Vision seekers: price 450.00, deposit 100.00 (no discounts), balance = the rest, member discount 20.00
  Sky (member since 2026)            Rain (no member)
  Balance – Sky Ash ...... 350.00    Balance – Rain Ash ..... 350.00
  Member discount ........ −20.00
                           ──────                            ──────
                           330.00                            350.00

Camp, children: price 420.00, deposit 100.00, balance = 320.00, sibling discount staggered 25.00, member discount 10 %
  Balance – Ann Ash ..................... 320.00     (first child, no member)
  Balance – Ben Ash ..................... 320.00     (second child, a member)
  Sibling discount (child no. 2) ......... −25.00
  Member discount (10 %) ................. −42.00
                                          ──────
  Total of the invoice                    573.00
```

REST/MCP: `member_discount` (amount) and `member_discount_percent` per role of an event (both given: 422); invoice lines show
`member_discount`, `member_discount_label` and `gross` (before all discounts); `GET /statistics` counts `discounts.member`.

### Cancellation rules

Per event: cancellation conditions (a text) and a cancellation fee; per instalment: refundable or not,
and until how many days before the start. Legal guardians see what applies today **before** they cancel in the
portal. Administrators cancel in the list of participants and enter a reason. The cancellation fee is charged once, when
a refundable instalment is refunded.

### Membership fees per period

*People → Membership types* holds the name (unique), the fee and its **interval** per type: monthly, quarterly, half-yearly or
yearly (types from before are yearly). Every period has an invoice of its own per paying person (for a child its legal
guardian, otherwise the member); fees already invoiced as an instalment of an event of the same year are skipped, and no day is
invoiced twice. Two automations make them ([Memberships](memberships.md#membership-types-and-fees)):

| Automation | What | Trigger and mode |
|---|---|---|
| *Membership fees* | the yearly fees of a chosen year (setting *Year*), e.g. in January or in autumn as a prepayment | by button · approval |
| *Membership fees per period* | the periods of the types that invoice by themselves, on the first day of the period or some days before | daily 06:30 · approval (active) |
| *Joining fee invoice* | the joining fee (its first instalment) at once when somebody joins | new membership · automatic (active) |

**Due date:** the payment term of the type – *Payment term of the membership fee* or *Payment term of the joining fee*, preset
from *Payment term (days)* above; empty = that setting. Reminders and dunning count from that due date like for every invoice
(section 5). Example: monthly fee, invoiced on 27 February for March with a payment term of 14 days → due on 13 March; the first
reminder after it follows the setting *Reminders after … days*.

```text
 27 Feb  invoice "Membership fee March 2027"   issued, sent        due 13 Mar (payment term 14 days)
 13 Mar  due date
 20 Mar  reminder 1 (7 days after)              Payment reminders (approval)
 03 Apr  reminder 2 (21 days after)
```

## 3. Invoice run

*Finance → Invoices → Invoice run*: choose the event and the instalment. Kasmin creates one **draft** per paying person
(all registered, confirmed or offered participants; waitlist entries are not invoiced): everything this person pays for in
the instalment – all children it pays for and its own registration if it takes part itself. An invoice is never split
between people. For a child the payer is its legal guardian (see [Who pays](families.md#who-pays)); who
registered itself or is of the age at which guardianships end pays itself. The invoice carries the payer's name and
address. Running it again only adds participants who are on no invoice for this instalment yet; for a payer who already
has one, they are added to it – to a draft at once, to an issued invoice by *Correct invoices* (see section 5).

Check the drafts (lines, discounts), then select them and use **Issue and send**: each invoice gets its number and
a **structured creditor reference** (RF reference, ISO 11649, e.g. `RF32R2`) and is sent with the template
*Invoice* and the PDF attached. Drafts can still be deleted; issued invoices cannot – they are cancelled.

The PDF contains an **EPC QR code** ("GiroCode"/"Scan to pay") for euro invoices: banking apps fill in recipient,
IBAN, amount and reference automatically. Its place (or a Swiss QR-bill instead) is set in the
[template](templates.md#7-payment-codes).

### Single invoices

For anything that is not an instalment of an event – a songbook, a lost key, tents lent to another group –
*Finance → Invoices → Single invoice* writes a **draft** for one person – or, with *Invoice to: an organisation*, for a
firm, an organiser or a municipality of the [address book](organisations.md) –: the recipient and any number
of lines, each with a description and an amount. Check it, then use *Issue and send* as for every other invoice. The same
through REST (`POST /invoices` with `payer` or `organisation`) and MCP (`create_invoice`).

Every line also says **what it is booked on** in the accounting (section 7):

| Field | Suggested | Meaning |
|---|---|---|
| **Income account** | *Other income* | the income account of the line: every active income account except *Discounts given* (e.g. *Donations*, or an own account *Sales*) |
| **Cost centre** – only while *Use cost centres* is on | the standard cost centre of the income account, else the standard cost centre | what the line is booked for |

A field left empty means the suggestion.

The suggested cost centre **follows the income account** as long as you have not chosen another one: choose an income
account that has a standard cost centre of its own, and that cost centre is suggested; a cost centre you chose stays when
you change the account. The draft shows below every line what it is booked on (*Booked on Sales · Holiday camp*); the PDF
for the payer does not.

```text
Line of a single invoice
  income account:  chosen ──────────────────────────────► that account
                   empty ───────────────────────────────► Other income
  cost centre:     chosen ──────────────────────────────► that cost centre
                   empty ──► standard cost centre of the income account
                                  └── it has none ──────► the standard cost centre
```

Example (invented numbers): Alex Ash buys a songbook and pays for a lost key. *Sales* is an own income account
whose standard cost centre is *Holiday camp*.

| Line | Amount | Income account | Cost centre |
|---|---|---|---|
| Songbook | 15.00 | Sales | Holiday camp (the one of the account) |
| Replacement for a lost key | 20.00 | Other income (suggested) | General (the standard cost centre) |

Issued, the invoice is booked:

| Account | Debit | Credit | Cost centre |
|---|---|---|---|
| Receivables (Alex Ash) | 35.00 | | |
| Sales | | 15.00 | Holiday camp |
| Other income | | 20.00 | General |

Cancelled with the reason *Ordered twice*, the credit note books the same lines the other way round, so *Sales* and
*Holiday camp* are back where they were. This also holds when the invoice was issued before the accounting started: the
credit note then takes the accounts from the lines of the invoice.

Good to know:

- **Why:** the income goes where it belongs, without a booking typed in by hand, so the income statement and the report
  *Cost centres* show that the sale belongs to the holiday camp.
- Invoices of events and membership fees are booked by the rules of section 7 (instalment, membership type, event, event
  series); their lines have no account of their own.
- When a cost centre is deleted, the lines of single invoices move with its bookings to the cost centre you choose there
  (without one: the rule above). An own income account can only be deleted while it has no bookings; a draft line on it
  is then booked on *Other income*.
- **Limitation:** a draft cannot be edited – delete it and write it again.
- The step *Create invoice draft* of an own automation has its own income account and cost centre, with the same suggestions
  (before it always used *Other income* and the standard cost centre) – see
  [Automations](automations.md#invoice-drafts-of-an-own-automation).

## 4. Payments and bank import

<a id="payments"></a>

- **Record payment** on an invoice for cash or single transfers (partial payments possible).
- **Bank import** (*Finance → Payments → Incoming → Bank import*): upload the CSV or Excel (XLSX) export of your bank account
  and enter which column holds date, amount, reference and (optional) name and IBAN. The mapping is remembered.
  Incoming payments are matched with the invoices here; outgoing lines (negative amounts) go to *Finance → Outgoing
  payments* and are matched with the payouts already booked, see [Bank reconciliation](bank-reconciliation.md). With more
  than one bank account the import asks which one the statement belongs to. A row is skipped when the same file is imported again (rows that are alike within one file are all imported).
  Kasmin does not take the same file in again with other columns: its payments would come in twice. The
  file is deleted afterwards.
- **Amounts that are not clear are refused** – everywhere: in the bank import, the import of the invoice
  archive, the opening balance sheet, the balance of a bank statement and in every amount field of the forms (as over REST).
  How an amount is read:

  | Typed / in the file | Read as | Why |
  | --- | --- | --- |
  | `1234,50` · `1.234,50` · `1,234.50` | 1,234.50 | the last separator with one or two digits is the decimal one |
  | `1.234` · `12,345` · `1.234.567` | 1,234.00 · 12,345.00 · 1,234,567.00 | three digits after it, a digit other than 0 before: a thousand |
  | `0.125` · `,125` · `0,500` | refused | a third decimal place or a thousand? – not guessed |
  | `1.2345` · `1.234,567` · `1.2.3` | refused | no amount |

  The bank import names the number of such rows in its message (*… row(s) with an ambiguous amount like 0.125 … were not
  imported*) – check the export format of the bank, or record these payments by hand; the archive import lists them with their
  row. In a form, an amount field takes at most two decimal places: `12.345` is refused with a message instead of being rounded.
- Matching:
  - **Matched automatically** – the reference contains the RF reference or the invoice number and the amount is not
    more than the open amount;
  - **Suggestion** – same amount as an open invoice and the payer's last name appears in the name; confirm with one
    click (or select several and *Confirm suggestions*);
  - **Not matched** – *Assign* by hand, *Book on another account* (money that is no invoice payment: a donation, a
    grant, a transfer from an own savings account), *Propose refund* (paid twice or by mistake) or *Ignore* (a row that
    is no payment of this account at all, e.g. from the statement of another account).
- **Several invoices in one transfer**: booked automatically if all references are in the text and the sum fits;
  otherwise use *Split*. What is left stays unassigned.
- **Too much paid**: the rest becomes a **credit** of the payer of the invoice with a refund proposal. Use it for another
  invoice or pay it back.
- **Refunds** (*Finance → Invoices → Refunds*): amount, payer, IBAN and reason. Make the bank transfer, then mark it as
  *Paid back* – or *Keep as credit*. Kasmin never transfers money itself.
- When an invoice is paid in full, the payer gets the **payment confirmation** (template *Payment confirmation*,
  optionally with the paid invoice attached), and subscribers of the notification topic *payments* are informed.

### Unclear payments

Once the accounting has started, every imported payment is booked **on the day it was paid**, also when nobody knows yet
what it is for. Until it is assigned, its money is on the system account **Unclear payments** (a liability: the money is in
the bank, but whose it is, is still open). So the bank balance in Kasmin is always the balance of the statement, and the
account shows at any time how much is still unclear.

```
 bank import ──► matched automatically ──────────────────────► Bank to Receivables        (day of payment)
      │
      └────────► suggestion / not matched ──► Bank to Unclear payments                      (day of payment)
                                                    │
                    Assign / Confirm suggestion ────┼──► Unclear payments to Receivables     (day of the assignment)
                    Split ──────────────────────────┼──► … to the receivables of each invoice, the rest stays unclear
                    Propose refund ─────────────────┼──► Unclear payments to Credits (refund: Credits to Bank)
                    Book on another account ────────┼──► Unclear payments to e.g. Donations   (the day chosen)
                    Ignore ─────────────────────────┴──► booked back: Unclear payments to Bank (not a payment of this account)
```

What to do with an unclear payment:

| Action | When | Booking |
|---|---|---|
| *Confirm suggestion* / *Assign* | it pays an invoice | *Unclear payments* to *Receivables* of the payer, on the day of the assignment |
| *Split* | it pays several invoices | to the receivables of each invoice; a rest stays on *Unclear payments* |
| *Propose refund* | paid twice or by mistake | to *Credits*; the refund takes it out of the bank |
| *Book on another account* | money that is no invoice payment: a donation, a grant, interest, a transfer from an own savings account | *Unclear payments* to the account chosen (an income or expense account with its cost centre, a liability, another own bank or cash account – not the accounts Kasmin keeps by itself: per person or supplier, deposits, fixed assets, funds), on the day chosen – by default the day of the payment, never before it; the cost centre of that day is kept |
| *Ignore* | a row that is no payment of this account (e.g. imported from the wrong statement; for a transfer the bank sent back see [Bank reconciliation](bank-reconciliation.md#5-not-on-the-statement)) | the payment is removed; its booking is booked back on its day (today if that period is closed), so the bank matches the statement again |

A payment booked on another account can still be assigned to an invoice later: Kasmin books it back from that account
(*Donations* to *Receivables*, on the day of the assignment). A payment is assigned once: when two people assign or split
the same payment at the same moment, the second one gets *This payment has been assigned to an invoice in the meantime*
and nothing changes. Nobody types bookings on *Unclear payments* by hand – Kasmin
keeps it from the payments and from the outgoing lines of the bank statement that are not matched yet
(money that left the account, booked *Unclear payments* to *Bank*; see
[Bank reconciliation](bank-reconciliation.md#lines-not-matched-yet-on-unclear-payments)), so it is always exactly what is
not assigned or matched yet; the report *Open items* shows both on their own rows. The page *Finance → Bank and cash
accounts* shows the open amount and how many payments wait; the report *Open items* lists it as *not assigned yet*, the
balance sheet under the liabilities. Assign or book them before you close a period, so the year closes with the right
receivables and income.

Example (invented numbers) – a statement with three incoming payments:

| Day | Payment | Kasmin | Bank | Unclear payments |
|---|---|---|---|---|
| 05.03. | 300.00, reference *R12* (invoice of Alex Ash) | matched automatically: *Bank* to *Receivables* | 300.00 | 0.00 |
| 06.03. | 120.00 from the parish, "Thank you" | not matched: *Bank* to *Unclear payments* | 420.00 | 120.00 |
| 07.03. | 80.00 from Bo Birch, "Camp Robin" | suggestion: *Bank* to *Unclear payments* | 500.00 | 200.00 |
| 15.03. | the suggestion is confirmed | *Unclear payments* to *Receivables* (Bo Birch) | 500.00 | 120.00 |
| 15.03. | the 120.00 are booked on *Donations* (day 06.03.) | *Unclear payments* to *Donations* | 500.00 | 0.00 |

The bank shows 500.00 from the first day on, exactly as the statement. Should the 120.00 turn out to be the payment of an
invoice after all, *Assign* books *Donations* 120.00 to *Receivables* 120.00 on that day. This example is a test of Kasmin.

## 5. Reminders, deadlines, credit notes

- The automation *Payment reminders* ([Automations](automations.md)) runs daily and **asks for approval first**: a friendly
  reminder before the due date (template *Payment reminder (before due date)*) and reminders after the due date
  (template *Payment reminder (overdue)*), each once per invoice. Paid invoices get none; invoices issued within
  the reminder window get no "due soon" reminder.
- A **reminder fee** (optional) is an own invoice attached to the reminder; there is no fee on a fee.
- The automation *Release places of unpaid invoices* proposes to cancel places that are still unpaid some days after the last
  reminder.
- The automation *End memberships on non-payment* proposes to end a membership whose fee invoice is still unpaid some
  days after the last reminder (days per membership type): it ends on the last day of the last period paid, and the unpaid fee
  invoices of that and later periods are cancelled with credit notes (with their reminder fees). Invoices with a payment – also a
  partial one – are never affected; a moved due date (*Extend deadline*) counts from the new date. Always after approval; details
  in [Memberships](memberships.md#ending-on-non-payment).
- **Extend deadline** changes the due date of a single open invoice. A later due date **resets the reminders after the due
  date**: they are sent again, counted from the new date, and ending a membership on non-payment counts from the new last
  reminder. A reminder fee invoiced already is not invoiced again for the same level. Example: due 19 January, reminders after 7
  and 21 days (fee 0 and 5.00) sent on 26 January and 9 February; extended to 31 March → reminders again on 7 and 21 April,
  without a second fee of 5.00. An earlier due date keeps the reminders sent. Every change is in the audit log.
- **Cancel (credit note)** creates a credit note with its own number and the negative amount; the invoice stays for
  traceability with status *cancelled*. What was already paid becomes a credit with a refund proposal. The credit note
  mirrors the invoice line by line, see below.
- **Corrections**: issued invoices never change. When a cancellation, a sibling or a price changes the amount, drafts are
  recalculated at once and the automation *Correct invoices* proposes a credit note and a new invoice. Payments move to
  the new invoice, only the difference is proposed as a refund. The payer sees the old and the new document.

### Credit notes

<a id="credit-notes"></a>

**Invoices of membership fees** (a year, a period, the joining fee): the dialogue *Cancel (credit note)* asks
what happens to the fee. *Invoice again* (the default): the period is owed again – the next run of the fees invoices it anew,
e.g. after a wrong amount. *Waive the fee*: the period counts as paid – no run invoices it again, no automation proposes it (the
cancelled invoice is marked *fee waived*, REST `fee_waived`), e.g. for a hardship case. REST `POST /invoices/{id}/cancel` with
`"waive": true`, MCP `cancel_invoice` with `waive`; on any other invoice `waive` answers 422.

A credit note **mirrors the invoice it cancels**: every line with its amount *before* the discount and the reason in
brackets, below it its discount as its own position with the opposite sign. It reads like the invoice, line by line,
and its total is the total of the invoice, negative.

Example (invented numbers): price 450.00, deposit 100.00, so the balance is 350.00 for each of two children, with a
sibling discount of 25.00 for the second one. The balance invoice is cancelled with the reason *Camp cancelled*:

```text
Invoice R516                                   Credit note R517 · cancels invoice R516
Balance – Ann Example              350.00      Balance – Ann Example (Camp cancelled)    -350.00
Balance – Ben Example              350.00      Balance – Ben Example (Camp cancelled)    -350.00
  sibling discount (child no. 2)   −25.00        sibling discount (child no. 2)           +25.00
Total                              675.00      Total                                     -675.00
```

```text
Cancel invoice R516 with a reason
   ├── credit note R517: the lines of R516 with the opposite sign, each discount as its own position again
   ├── R516 gets the status "cancelled" (or "corrected", when a correction writes a new invoice)
   ├── what was paid on R516 becomes a credit of the payer, with a refund proposal
   └── booking (section 7): the booking of R516 the other way round
```

The PDF of the credit note names the invoice it cancels (*Cancels invoice R516* with its date) and says that it cancels
it and that amounts already paid are refunded or offset. It has no "paid" stamp and no payment reference: nobody pays a
credit note.

Good to know:

- **Booking:** the credit note books the accounts of its invoice the other way round – income with the amount before the
  discount, *Discounts given* with the discount. Its own lines carry the same amounts and the same accounts, so the
  document and its booking always agree, also for an invoice that was issued before the accounting started.
- **Cost centre after a change of the series**: the credit note takes the income back on the cost centre it is
  on **now**. If the series of the event changed its cost centre after the invoice (the move took the income along), the credit
  note books on the new one – both cost centres end at zero:

  ```text
   1 Jul  invoice 300.00, camp of series "Camp" on "Camp A"      Income from events  Camp A −300.00
   5 Jul  series → "Camp B"     move                              Camp A +300.00 / Camp B −300.00
   9 Jul  series → "Camp C"     move                              Camp B +300.00 / Camp C −300.00
  12 Jul  Cancel ("Registered twice") → credit note               Income from events  Camp C +300.00
          Camp A 0.00, Camp B 0.00, Camp C 0.00
  ```

  An invoice for a later event (a deposit on *Deferred income*) is followed the same way, also after it went into the result when
  the event began; an invoice of a closed year that was not moved before the closing is taken back on its own cost centre
  ([Accounting → Counter-bookings after a series changed its cost centre](accounting.md#counter-bookings-after-a-series-changed-its-cost-centre)).
- **Statistics:** *Costs and income* of an event count the valid invoices only: a cancelled or corrected invoice no longer,
  and its credit note not a second time. Discounts are counted on
  the valid invoices as well.
- The confirmation of participation counts paid invoices, never credit notes.
- REST and MCP give the lines of a credit note with the opposite sign: `amount` (after the discount), `gross` and `discount`
  negative, with the `discount_label` of the invoice.
- There are no partial credit notes: a correction cancels the whole invoice and writes a new one (*Corrections* above).
- Two people who cancel the same invoice at the same moment make one credit note; the second one is told that the invoice
  is cancelled already.

## 6. Portal

> What payers see and how they pay: [Portal → Invoices and payments](../portal/invoices.md).

Under *Invoices* everybody sees the issued invoices they pay, with open amount, due date, reference and status (open,
partially paid, paid, overdue), and can open the PDF. After a change of
the legal guardian the invoices issued before stay with the previous legal guardian (and only there); the next ones go to the new
one ([Children and their legal guardian](families.md)).

## 7. Bookings

As soon as the accounting has started – with its first period (*Finance → Periods*) – Kasmin books
the documents of this page in the double-entry accounting by itself. Nobody types these bookings, and they are never
changed: what changes later is a booking of its own.

| What happens | Debit | Credit | Date |
|---|---|---|---|
| Invoice issued | *Receivables* of the payer: the total; *Discounts given*: each discount | the income account of each line: the amount before the discount | date of the invoice |
| Credit note (cancellation, correction) | the accounts of the invoice, the other way round | | date of the credit note |
| Payment assigned to an invoice | *Bank* (cash payments: *Cash*) | *Receivables* of the payer | day of payment |
| Payment not assigned yet (bank import) | *Bank* | *Unclear payments* | day of payment |
| Unclear payment assigned later | *Unclear payments* | *Receivables* of the payer | day of the assignment |
| Unclear payment booked on another account | *Unclear payments* | the account chosen (with its cost centre) | the day chosen |
| Unclear payment ignored | *Unclear payments* | *Bank* | day of payment (today if that period is closed) |
| More paid than open | *Bank* | *Receivables*, the rest *Credits* | day of payment |
| Credit used for an invoice | *Credits* | *Receivables* | the day it is used |
| Invoice cancelled after a payment | *Receivables* | *Credits* | date of the credit note |
| Refund paid back | *Credits* | *Bank* | day of the refund |

**Income account of a line**: reminder fees go to *Reminder fees*, cancellation fees to *Cancellation fees*. A line of a
single invoice goes to its own income account (section 3, *Single invoices*). Otherwise the income account of the
instalment (*Events → edit → Prices and instalments*), if one is set; membership fees – an instalment
of the kind *Membership fee* or the yearly membership fee invoice – go to the income account of the membership type (*People →
Membership types*; required, *Membership fees* is preselected); other lines of an event to *Income from
events*; other invoices without an event to *Other income*.

**Cost centre of a line** (the field is shown while *Use cost centres* is on): the one of a line of a single invoice, the
one of the instalment, for membership fees the one of the membership type (e.g. the camp, if the fee is a fixed part of
its costs), the one of the series of the event (an event has none of its own); without any of these the standard cost
centre of the account, else the standard cost centre.

Good to know:

- Payments of the bank import that are **not assigned yet** are booked on *Unclear payments* on the day of payment (see
  *Unclear payments* above); assigning them books them on to the receivables on the day of the assignment. Assign them
  before you close a period.
- Documents dated **before the first period** are not booked one by one: what is open of them on the start day (invoices,
  credits, unclear payments) is the opening booking Kasmin makes by itself, and later changes of them – a cancellation, a
  refund, an assignment – are booked from there. See [Accounting → Start of the accounting](accounting.md#start-of-the-accounting-the-opening).
- The bank account chosen at the bank import (or the one with the IBAN or the name the import names) gets its payments;
  all other transfers go to *Bank*.
- If a booking fails – e.g. because no period covers its day yet, or its period is closed –, the invoice or payment is
  saved anyway and its booking waits; administrators get the system notification *A booking failed*, which names the
  period in the way and links to the periods. Kasmin never creates a period by itself: create the missing period
  (*Finance → Periods → New period*) or reopen the closed one – both book the waiting documents at once (many of them
  in blocks, with the progress at the top of the page). **Book missing
  documents** on the same page does it at any time (also REST `POST /accounting/book-documents`, MCP `book_documents`). Kasmin
  also tries every night. Every document is booked only once, so all of this can run at any
  time. With a command line, `php artisan kasmin:book-documents` does the same – an alternative only. See
  [Accounting → Documents wait for their period](accounting.md#documents-wait-for-their-period).

Example (invented numbers): two siblings, price 450.00 each, deposit 100.00 already invoiced, sibling discount 20.00
for the second child; the series of the event books on the cost centre *Camp*. The balance invoice is 350.00 + 330.00 = 680.00:

| Account | Debit | Credit | Cost centre |
|---|---|---|---|
| Receivables (payer) | 680.00 | | |
| Income from events | | 350.00 | Camp |
| Income from events | | 350.00 | Camp |
| Discounts given | 20.00 | | Camp |

The payer transfers 700.00; 20.00 are too much and become a credit:

| Account | Debit | Credit |
|---|---|---|
| Bank | 700.00 | |
| Receivables (payer) | | 680.00 |
| Credits | | 20.00 |

The 20.00 are paid back: *Credits* 20.00 to *Bank* 20.00. Afterwards the payer owes nothing (receivables
0.00), the credit is 0.00, the bank has 680.00 more, and *Camp* shows income of 700.00 less 20.00 discounts.

## 8. Command line

| Command | Purpose |
|---|---|
| `php artisan kasmin:invoices:remind` | queue all reminders that are due at once, without approval. Nothing calls it by itself: normally the automation *Payment reminders* sends them, after its approval |
| `php artisan kasmin:book-documents [--from=2027-01-01]` | book the invoices, credit notes, payments and refunds that have no booking yet (from the first period or the given day on) |
| `php artisan kasmin:login-link <e-mail>` | print a one-time login link for the person who logs in with this login address (support, or when mail does not work yet); refused when nobody may log in with it (no such address, locked, anonymised or too young). The link does not confirm the address |
