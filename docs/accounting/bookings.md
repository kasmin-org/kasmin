# Booking

## Periods

<a id="periods"></a>

A period is a span of dates, e.g. 19 October to 18 October, so that a membership fee invoiced in autumn belongs to the
year of the next holiday camp. *Finance → Periods → New period*: the first period starts the accounting; every
further one follows the one before without a gap and takes over its active cost centres and allocation keys – its budget only
when *Take over the budgets of the previous period* is ticked ([Budget](chart-of-accounts.md#taking-over-the-budget-of-the-previous-period); the box is
only there while [budgets are used](chart-of-accounts.md#use-budgets)).

**Kasmin never creates a period by itself** – not for a typed-in booking and not for an invoice, a payment or an expense
claim. Create the next period in time, e.g. a few weeks before the current one ends. Why: periods (name, length, active cost
centres, allocation keys) are a decision of the treasurer, and a typing error in a date (2072 instead of 2027) must never
create years of periods.

### Which period a date belongs to

Wherever a date that is booked is typed in – *New booking*, *Move money to another fund*, *Reverse*, approving (*Booked on*) and
paying out expense claims, booking a payment on another account, entering, paying and cancelling a
supplier invoice – Kasmin shows right below the
field, while you type, the period the day belongs to, e.g. *Period “2027”: 01.01.2027 – 31.12.2027*. A day that cannot be booked is
an error at once, before you save, and the message names the period in the way with its start and end:

| The day is … | Message (example) | What to do |
|---|---|---|
| before the first period | *12.10.2026 is before the first period “2027” (19.10.2026 – 18.10.2027). Choose a day from 19.10.2026 on, or create an earlier period first …* | choose a later day; or create a period before the first one (only while it is open) |
| after the last period | *03.01.2028 is after the last period “2027” (01.01.2027 – 31.12.2027). Create the next period first …* | create the next period |
| in a closed period | *The period “2026” (01.01.2026 – 31.12.2026) is closed. Reopen it first to book anything in it.* | choose a day in an open period, or reopen the period |
| there is no period at all | *There is no period for 03.01.2028 yet: the accounting starts with its first period …* | create the first period |

Saving checks the same, and the REST API and MCP answer with the same message (HTTP 422). Before booking, a program or an AI
assistant can ask `GET /accounting/booking-date?date=2028-01-03` (MCP `check_booking_date`), which answers `bookable`, the period
and the message.

The date of a **document** – the day of a payment (*Record payment*) or of a refund (*Paid back*) – is never refused, because the
document is saved in any case (see the next section). For such a day the field shows the reason as a warning: *… It is saved
anyway: Kasmin books it as soon as the day lies in an open period.*

### Documents wait for their period

Every booking needs an **open period on its day**. What happens when there is none depends on who books:

| Who books | No open period on the day | Then |
|---|---|---|
| You type it in: a booking, a fund transfer, a reversal, approving or paying out an expense claim | refused at once, nothing changes; the message names the period in the way and its dates | choose another day, or create (reopen) the period first |
| Kasmin, from a document: an invoice, a credit note, a payment, a refund | the document is **saved anyway** (an invoice is issued, a payment marks the invoice as paid) and its booking **waits**; administrators get the system notification *A booking failed* with the reason and a link to the periods | create the missing period (or reopen the closed one): Kasmin books the waiting documents |
| You enter a supplier invoice, its payment or its cancellation | after the last period or in a closed one: refused at once; **before the first period**: saved, not booked (it belongs to the time before, see [Supplier invoices](../money/organisations.md)) | choose another day, or create (reopen) the period first |

```
 03.01.2028  payment of 300.00 is recorded
              │  last period: "2027" (01.01.2027 – 31.12.2027)
              ▼
 not booked: "03.01.2028 is after the last period “2027” (01.01.2027 – 31.12.2027) …"
              │  the payment is saved, the invoice is paid, the notification links to Periods
              ▼
 10.01.2028  New period "2028" (01.01.2028 – 31.12.2028)
              │  Kasmin books every document of these days that waited
              ▼
 booking "Payment …" on 03.01.2028: Bank 300.00 to Receivables 300.00 – notification solved
```

- **The period is missing** (the year has started, but nobody created the period yet): *Finance → Periods →
  New period*. Creating it books every waiting document of its days at once. Moving the last period's end later, or the first
  period's start earlier (*Change name and dates*), books the documents of the days it covers now in the same way.
- **The period is closed** (e.g. a payment with a date in a year that is already closed): Kasmin never moves the booking to
  another day by itself. If the document belongs into that year, reopen the period – this books the waiting documents; otherwise
  leave it unbooked.
- *Book missing documents* (*Periods*; also REST `POST /accounting/book-documents` and MCP `book_documents`) books everything
  that waits, from the first period on. Kasmin also tries every night (as an alternative on the command line:
  `php artisan kasmin:book-documents`). Every document is booked only once, so it can run at any time.
- **Many documents are booked in blocks.** A booking takes a moment, and a web hosting stops a page after about 30 seconds. So
  the page answers at once and Kasmin goes on booking: the pages of *Finance* show the progress at the top (*Existing documents
  are being booked: 120 of 560 documents booked*) and you can go on working. If you close the pages, the cron job goes on.
  Until all are booked, the journal and the reports are incomplete and no period can be closed. A document that cannot be
  booked does not stop the others; *Periods* names it with the reason afterwards. Example: an association with 560 invoices
  and payments creates its first period – the page is back after two seconds, a minute or two later everything is booked.
  What Kasmin books this way names no person in the journal (*Booked on …*): whoever had a page open did not book it.
- **If the booking does not get further**, Kasmin does not try for ever: when three attempts in a row end with a technical
  error or are stopped by the server before they get any further, it gives up, tells the administrators and tries again at
  night, so that the periods can be closed again. This can happen with several thousand documents from before the start: the
  opening is made in one piece. On the command line `php artisan kasmin:book-documents` has no time limit.

Limitation: as long as a period is missing, the documents of its days are in no report – create the period in time.

#### A move waits with its own day

Some bookings of a payment are not made on the day it was paid but on the day its money **moves**: it is assigned to an invoice
(*Unclear payments* to *Receivables*), split, becomes a credit, or its invoice is cancelled. When that day has no open period yet
(typically in the first days of a year, before the new period is created), the move waits like a document – and **Kasmin keeps
its day**. Creating the period books the move with the day it was made, not with the day the period was created:

```
 22.12.2027  payment 300.00 arrives, nobody knows yet what for
              │  Bank 300.00 to Unclear payments 300.00             (period 2027)
              ▼
 05.01.2028  the treasurer assigns it to invoice 2027-031
              │  no period 2028 yet: not booked, Kasmin keeps "05.01.2028" with the payment
              ▼
 08.01.2028  nightly run: still no period – nothing changes, the day stays 05.01.2028
              ▼
 12.01.2028  New period "2028"
              │
              ▼
 booking "Payment of 22.12.2027, …: now …" on 05.01.2028: Unclear payments 300.00 to Receivables 300.00
```

| Situation | Day of the move |
|---|---|
| the day of the change has an open period | that day, at once (as before) |
| the period of the day is created later | **the day of the change** (kept with the payment) |
| the payment changes again while it waits | the day of the **latest** change: one booking takes the money where it is now |
| the day kept lies in a period that was **closed** in the meantime | today (Kasmin never books into a closed period) |
| a booking elsewhere (*Book on another account*) | the day chosen for it, as always |

So the open items per person and the *Unclear payments* are right on every day of the new year as soon as the period exists – a
report for 10 January shows the invoice as paid since 5 January. The REST API shows the day a move waits with as `move_due_on` of
the payment (`GET /payments`, MCP `list_payments`; null when nothing waits). **Limits:** when a payment changes several times while it
waits (e.g. assigned to one invoice, then to another), only its last state is booked, with the day of the last change.

When the first period is created – or its start is moved earlier – Kasmin books every invoice, credit note, payment and refund
dated from its start on, and makes the **opening of the open items** for what is older (next section).

The first period cannot start after its first booking, nor the last one end before its last booking: no booking may be left
without a period. A period before a closed one can only be added after reopening it.

## Bookings

<a id="bookings"></a>

*Finance → Bookings* is the one list of all bookings – typed in or made by Kasmin from invoices,
payments, expense claims, supplier invoices and the closing. It opens with the [booking period](do-i-need-it.md#booking-period) of the menu,
the newest booking first:

```text
 Origin     No.  Date        Text                  Receipt  Amount  Debit            Credit
 [typed]    214  01/03/2027  Shop                  B-17     42.50   > several (2)    Cash
                                                                      Food     30.00
                                                                      Material 12.50
 [invoice]  213  01/03/2027  Invoice R-2027-0012   R-2027…  450.00  Receivables      Income from events
 [bank]     212  28/02/2027  Bank fees February             3.90    Bank fees        Unclear payments
```

| Column | What it shows |
|---|---|
| **Origin** | a symbol for where the booking comes from (table below); a click opens the document – the invoice, the expense claim, the supplier invoice, the fixed asset … The tooltip names the target – *Open Invoice “R-2027-0012”* – and screen readers read out the same text; without a document only the origin, e.g. *Typed in*. |
| **No.** | the number of the booking; numbers run over all years |
| **Date**, **Text**, **Receipt** | as booked; *Receipt* is the receipt number |
| **Amount** | the total of the booking (the sum of the debit side) |
| **Debit**, **Credit** | the accounts on each side. One account is a link to its **ledger** for the period of the booking. Several accounts on one side show as *several (2)*; a click unfolds them with their amounts, each again a link. |
| **Kind** | the kind of the booking in detail (e.g. *Deposit moved*); hidden by default, switch it on under the columns button |

| Origin | Symbol | Opens |
|---|---|---|
| Typed in | pencil | – (the receipt file is on the booking itself: *Show receipt*) |
| Invoice | document | the invoice (also credit notes) |
| Payment | banknotes | the invoice of the payment, else the list of the incoming payments |
| Refund | arrow back | the refunds |
| Expense claim | receipt | the expense claims, searched for the purpose (also payouts and donations) |
| Supplier invoice | inbox | the supplier invoices, searched for the number (also their payments and cancellations) |
| Bank | bank building | the outgoing payments (an outgoing line booked on *Unclear payments*) |
| Fixed asset | truck | the fixed assets, searched for the asset (purchase booked from its form, depreciation, disposal) |
| Deferral | clock | the deposits for later events |
| Opening | flag | the opening balance sheet, or the document of an opened item |
| Closing | lock | the periods (closing, allocation) |

A link is only shown to whom may open the page it leads to; an auditor sees all of them but changes nothing there.

- **Search** finds the text, the receipt number, the number of the booking, the notes of the lines and the names and numbers of
  the accounts – e.g. *Food* finds every booking with a line on *Food*.
- **Filters:** *Period* (set to the booking period of the menu – remove it to see all years), *Origin*, *Kind*, *Event*,
  *Account*. **Sort** by number, date, receipt number or amount.
- **Columns** to show or hide with the columns button.
- **Export** (Excel, CSV, PDF) takes what the list shows, all rows that match (up to 5,000; PDF 1,000); *Debit* and *Credit* are
  the names of the accounts, separated by commas (*Food, Material*), *Origin* its name.
- **Print** prints the list as shown – without the menu, the buttons and the filters; unfolded accounts stay unfolded. For a
  long list use *Export → PDF*, which has all rows.
- A **click on a row** shows the booking with all its lines, its origin with the link to the document, who booked it and when,
  and the receipt; there it is reversed when it may be (see below).

**Record a booking ▾** (roles that may edit *Finance*) offers every kind of booking at one place:

| Item | What happens |
|---|---|
| Income or expense | the form below on this page – without debit and credit |
| Other kinds of booking … (last, set apart) | the form with several lines, debit and credit (below) – for loans, money only passed on and split receipts |
| Supplier invoice | *Bookings → Supplier invoices* opens with its form *Enter supplier invoice* ([Supplier invoices](../money/organisations.md)) |
| Expense claim | *Expense claims* with *Enter expense claim* ([Expense claims](../money/expenses.md)) |
| Fixed asset | *Bookings → Fixed assets* with *Register asset* ([Fixed assets](advanced.md)) |

The documents keep their own pages and checks (approvals, payouts, depreciation): the menu only leads there with the form open.
REST and MCP give the same per booking – `origin`, `source` (the document) and the accounts of each side, see
[API](../api/rest.md).

### Income or an expense

*Finance → Bookings → Record a booking → Income or expense* asks, without debit and credit:

- **Income or expense?**
- **Amount**
- **What for** – an income account for income (e.g. *Donations*), an expense account for an expense (e.g. *Food*); accounts Kasmin
  keeps itself (discounts, depreciation, allocations) are not offered
- **Cash or bank** – the money account the money came to or went from
- the **cost centre** (only with cost centres; empty: the standard cost centre), **date**, **text**, receipt number and receipt (photo or PDF)

Kasmin makes the two lines. Example: an expense of 42.50 for food from the cash box becomes

| Account | Debit | Credit |
|---|---|---|
| Food | 42.50 | |
| Cash | | 42.50 |

income of 50.00 donations to the bank becomes *Bank 50.00 debit, Donations 50.00 credit*. **Between own money accounts** moves
money from one money account to another (*From*, *To*), e.g. 300.00 from the bank to the cash box – without income, expense or cost
centre. Journal, ledger and exports show the booking with debit and credit like every other one.

### A booking with several lines

For whatever is neither income nor expense – a loan, money the organisation only passes on – and for a receipt split over several
accounts: *Record a booking → Other kinds of booking …*: date, text, receipt number and receipt (photo or PDF), and any number of lines with debit and credit – e.g. one
shop receipt for food and material paid in cash:

| Account | Debit | Credit |
|---|---|---|
| Food | 30.00 | |
| Material | 12.50 | |
| Cash | | 42.50 |

Income and expenses always get a cost centre; without one, the standard cost centre is taken. Numbers run over all years. A booking is never deleted, and its amounts, date, text and money side never change (only the cost centre and the account of an income or expense line can, [with a note](chart-of-accounts.md#changing-several-bookings-at-once)): **Reverse** books the same amounts on the
opposite sides, so everything stays traceable – on the day in the field *Date*, by default the day of the booking while its
period is open, else today (it needs an open period, like every booking). Typed-in bookings, fund transfers and typed-in
openings are reversed here; bookings of documents and the opening of the open items are corrected through the documents. A reversal takes every line back on the account and the cost centre it is on now.

**The receipt file** is always a file uploaded in the form: Kasmin keeps it in the folder of receipts and opens only files of
the receipt folders (typed bookings, expense claims, supplier invoices) as the receipt of a booking – never another private file
of the installation such as a backup or an import, also not when somebody sends a path of their own instead of an upload. A
booking with such a path is refused (*The receipt file must be a file uploaded for the receipt*), and a booking whose stored path
points elsewhere answers *not found*.

## The event of a booking

Every line of a booking can name the **event** it is for. Kasmin fills it in by itself and you can choose it in a typed booking:

| Where the line comes from | Its event |
|---|---|
| an invoice of an event, its credit note | the event of the invoice – on every line, also the receivable |
| a payment, the move of a payment (credit, another invoice), a refund | the event of the invoices it pays – when they are all of one event; a payment for two events gets none. Only the money, the receivables and the credits get it: a part of a split payment booked on another account (e.g. 200.00 of 500.00 as a donation) is not for the event and stays without it |
| an expense claim | the event of the claim – the expense, the payout, a donation |
| a supplier invoice, its payment, its cancellation | the event chosen when it was entered (*Event*, optional) |
| a typed booking | the one you choose on a line of income or expenses (optional) |
| an opening, a closing, an allocation, a depreciation, a fixed asset | none – they are about the year or a cost centre, not one event |

In a **typed booking** the field *Event* is on every line of income or expenses, and it offers only the events of the cost centre
chosen on the line (the cost centre of an event is the one of its series, see [A cost centre per event series](chart-of-accounts.md#a-cost-centre-per-event-series));
with no cost centre chosen, every event is offered and the line gets the cost centre of the event. An event of another cost centre is
refused, and so is an event on a line of money, receivables or another balance-sheet account. A reversal keeps the events.

```text
 Typed booking 12.03.2027 "Bread for the camp"
   Food     15.00  cost centre: (empty)   event: Holiday camp 2027 ──► cost centre Holiday camp (of its series)
   Cash             15.00
```

**Where you see it:** in the details of a booking (*Event: …* on the line), the filter *Event* of the bookings, the ledger (after
the text), the journal and the report pack, the export for the tax adviser (the last column *Event* / *Veranstaltung*), and in REST
and MCP (`event` with the public id and the title on every line; `GET /accounting/bookings?event=…`). The statistics of an event
take its costs from these lines (see [Dashboard and reports](../administration/dashboard.md)), and a line for an event in a later period
is a deposit that Kasmin defers (see [Deposits for later events](advanced.md#deposits-for-later-events)).

**Limits:** fixed assets get no event, because a tent serves many events: their purchase can
name one through its supplier invoice, their depreciation never does. A payment of invoices of two events names neither. An event that
bookings name cannot be deleted any more (archive it instead): its statistics and its deposits need it. The same holds while a supplier
invoice or an expense claim names it that is not booked yet (entered before the start of the accounting, a claim not decided): it books
with the event later.
