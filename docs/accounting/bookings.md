# Booking

## What is it for?

Here you create booking periods and enter income, expenses and other bookings. Kasmin makes most bookings itself from invoices, payments and expense claims; you book by hand only what Kasmin does not know, such as a donation, bank fees or a loan.

## Periods

<a id="periods"></a>

A booking period is the time span for which you keep and close the books – usually the calendar year, but any span is possible,
e.g. 19 October to 18 October. Every document and every booking belongs to exactly one period through its date. The first period
starts the accounting.

**Kasmin never creates a period by itself**, not even for an invoice or a payment. Create the next one a few weeks before the current
one ends. How:

1. *Finance → Periods → New period*: *Name*, *From*, *To* (after the first period, *From* follows the previous one without a gap).
2. The new period takes over the allocation keys of the previous one. Its budget only if *Take over the budgets of the previous period*
   is ticked ([Budget](chart-of-accounts.md#budget)).
3. *Create period*. In the row of each period there are more buttons: *Change name and dates* (only while it is open),
   *Allocation keys*, *Budget*, *Close*, *Reopen* ([Closing](closing.md#closing)).

The first period cannot start after its first booking, and the last one cannot end before its last booking.

### Which period a date belongs to

Under every date field that is booked, Kasmin shows the period while you type, e.g. *Period “2027”: 01.01.2027 – 31.12.2027*.
A day on which nothing can be booked is an error at once, before you save:

| The day is … | What to do |
|---|---|
| before the first period | choose a later day, or create a period before it (only while the first one is open) |
| after the last period | create the next period |
| in a closed period | choose another day, or reopen the period |
| there is no period at all | create the first period |

The date of a **document** – the day of a payment or a refund – is never refused, because the document is saved in any case. The
field then warns: *… It is saved anyway: Kasmin books it as soon as the day lies in an open period.*

### Documents wait for their period

When Kasmin books from a document (invoice, credit note, payment, refund) and the day has no open period, the document is **saved
anyway**: the invoice is issued, the payment has paid the invoice. Only its **booking waits**, and the administrators get the system
message *A booking failed* with the reason. As soon as the period is created (or the closed one reopened), Kasmin books everything that
waited – with the day of the document. *Finance → Periods → Book missing documents* starts it too; at night Kasmin tries by itself.

**Example:** On 03.01.2028 a payment of 300.00 is recorded; the last period is “2027”. The payment is saved, the invoice paid, the
booking waits. On 10.01. you create the period “2028”: Kasmin books *Bank 300.00 against receivables 300.00* dated 03.01.2028.

- Until everything is booked, reports are incomplete and no period can be closed. Creating the first period with many old documents takes a
  minute or two; the pages of *Finance* show the progress at the top, and you can go on working.
- When a payment is later assigned to an invoice or split, that rebooking waits in the same way and keeps its own day.

## Bookings

<a id="bookings"></a>

*Finance → Bookings* is the one list of all bookings – typed in, and those Kasmin makes from invoices, payments, expense claims,
supplier invoices and the closing. It opens with the [booking period](do-i-need-it.md#booking-period) of the menu, the newest booking
first.

| Column | What it shows |
|---|---|
| **Origin** | a symbol: typed in, invoice, payment, refund, expense claim, supplier invoice, bank, fixed asset, deferral, opening, closing. A click opens the document behind it. |
| **No.** | the number of the booking; it runs over all years |
| **Date**, **Text**, **Receipt no.** | as booked |
| **Amount** | the sum of the booking |
| **Debit**, **Credit** | the accounts of the two sides; a click on an account opens its ledger. Several accounts appear as *several (2)* and unfold. |
| **Kind** | the kind in detail (e.g. *Deposit moved*); hidden by default |

The **search** finds text, receipt number, number of the booking, notes of the lines and names or numbers of accounts. **Filters:** *Period*
(the booking period of the menu; remove it to see all years), *Origin*, *Kind*, *Event*, *Account*, *Cost centre*. *Export* (Excel, CSV, PDF)
takes what the list shows – up to 5,000 rows, PDF up to 1,000; *Print* prints the list without menu and buttons. The eye opens the
booking with all its lines, the receipt and who booked it when.

### Recording a booking

*Finance → Bookings → Record a booking ▾* (roles with *Finance – Edit*) offers every kind of booking in one place:

| Item | What for |
|---|---|
| **Income or expense** | money came in or went out, or moved between own money accounts – without debit and credit |
| **Supplier invoice** | the invoice of a supplier that you pay ([Supplier invoices](../money/organisations.md)) |
| **Expense claim** | what somebody paid for the club out of pocket, only with *Use expense claims* ([Expense claims](../money/expenses.md)) |
| **Fixed asset** | tent, projector …, only with *Fixed assets and deferrals* ([For advanced users](advanced.md)) |
| **Other kinds of booking …** (last, set apart) | the booking with several lines – for loans, money passed on and split receipts |

#### Booking income or an expense

*Income or expense* asks for:

- **Income or expense?** or **Between own money accounts**
- **Amount**
- **What for** – for income an income account (e.g. *Donations*), for an expense an expense account (e.g. *Food*); for money between own
  accounts *From* and *To*. Accounts that Kasmin keeps itself (discounts, depreciation, allocations) are not offered.
- **Cash or bank** – the money account the money came to or went from
- **Cost centre** (only with cost centres; empty: the default cost centre), **Date**, **Text**, **Receipt no.**, **Receipt** (photo or PDF)

Kasmin makes the booking with its two sides from it. An expense of 42.50 for *Food* from *Cash* becomes *Food 42.50 in the debit,
Cash 42.50 in the credit*; an income of 50.00 *Donations* into the *Bank*: *Bank in the debit, Donations in the credit*. Money between
own accounts is neither income nor expense and has no cost centre.

#### Booking with several lines

*Other kinds of booking …* is the only place where you enter debit and credit yourself – for a loan, money the club only passes on, or a
receipt that is split over several accounts. Besides *Date*, *Text*, *Receipt no.* and *Receipt* there are as many lines as you like
with *Account*, *Debit* or *Credit*, and if you like *Cost centre*, *Event* and a note. **Both sides must add up to the same
amount.** The purchase of the [example](example-year.md) – material 78.30 and other expenses 16.00, paid in cash:

| Account | Debit | Credit |
|---|---|---|
| Material | 78.30 | |
| Other expenses | 16.00 | |
| Cash | | 94.30 |

Income and expenses always get a cost centre, without one the default cost centre. For an account of a person (receivables, credits,
expenses to pay back) and of a supplier the line asks for them as well. Nothing can be booked by hand on *Unclear payments* and the
accounts of the deposits.

#### Receive and repay a loan

A loan is neither income nor expense: the money has to be paid back. On 15.03.2027 Kleingartenverein Sonnenwiese gets €3,000.00 from its member
Franz Aigner for the new tool shed. The account for the debt is *Liabilities* in the default setup; if you want to see it separately, create an
account *Loan* of your own (*Finance → Chart of accounts → Create account* in the group *Current liabilities*, see
[Chart of accounts](chart-of-accounts.md#editing-accounts-and-groups)).

1. *Finance → Bookings → Record a booking ▾ → Other kinds of booking …*. Date *15.03.2027*, text *Loan Franz Aigner*.
2. First line: *Bank*, debit *3,000.00*. Second line: *Liabilities*, credit *3,000.00*. Book.
3. For every repayment the same the other way round: on 30.09.2027 the club pays back 1,000.00. Line *Liabilities*, debit *1,000.00*; line
   *Bank*, credit *1,000.00*. The debt falls to 2,000.00.
4. Interest is an expense: *Record a booking ▾ → Income or expense*, *Expense*, *What for*: *Other expenses*, *Bank*, e.g. 30.00.

The debt appears in the [statement of assets](reports.md#statement-of-assets) under liabilities, never in the result.

#### Reversing a booking

A booking is never deleted and never changes amount, date, text or money side. If it is wrong, **reverse** it: the icon *Reverse* in
the row, with the day of the reversal (by default the day of the booking while its period is open, else today). Kasmin books the same
amounts on the opposite sides; the booking stays visible. Typed-in bookings, transfers between funds and typed-in opening bookings can be
reversed; bookings from documents you correct through the document ([Correcting mistakes](../money/correcting-mistakes.md)).

#### Changing several bookings at once

Wrong account or cost centre on many bookings? Tick the bookings in the list and click **Change N**. Choose *Cost centre* and/or
*Account* (*Replace the account … by …*), give a short *Reason* for all and check under *What happens* which bookings do not change (with
the reason). Only income and expense lines change, never amount, date, text, receipt or the money side. A note stays on every booking
and records what was changed, when and by whom.

**Not changed:** bookings in closed periods (reopen first), reversed bookings and reversals, bookings with a credit note or reversal
for their document, bookings Kasmin makes by its own rules (closing, allocation, opening, depreciation, deferral), and lines on accounts
with a meaning of their own (discounts, fees, depreciation, allocations, asset sales). An account is replaced only by an active one of the
same kind. A line of an event stays on the cost centre of the event's series. At most 500 at a time.

### Typical mistakes

- A document is missing from the reports: its period was not created or is closed – see [Documents wait for their period](#documents-wait-for-their-period).
- Debit and credit are not equal: Kasmin books nothing until both sides have the same sum.
- A refund to a person: without *Use expense claims* you book it here as an expense.

## The event of a booking

Every line with income or an expense can name the **event** it was for. Kasmin fills it in for documents – for invoices, payments and expense
claims with the event of the document, for supplier invoices with the one chosen when entering. In a booking with several lines you
choose it yourself; the field offers only events of the cost centre of the line (without a chosen cost centre all of them, and the line
gets the cost centre of the event). The cost centre of an event is that of its series, see
[A cost centre per event series](chart-of-accounts.md#a-cost-centre-per-event-series).

**What for:** The statistics of an event take their costs from these lines (see [Home page and reports](../administration/dashboard.md));
you find them again in the filter *Event* of the bookings, in the journal and in the export. If the event lies in a later period, the line
is a deposit that Kasmin defers ([Deposits for later events](advanced.md#deposits-for-later-events)).

**Limits:** A fixed asset gets no event; closings, allocations and openings neither. An event that bookings name can no longer be deleted
(archive it).

## Related topics

- [A club year as an example](example-year.md)
- [Chart of accounts, cost centres and funds](chart-of-accounts.md)
- [Opening and closing](closing.md)
- [Correcting mistakes](../money/correcting-mistakes.md)
- [Bank reconciliation](../money/payments.md)
