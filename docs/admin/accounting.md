# Accounting

Kasmin keeps a double-entry bookkeeping: every booking has lines with debit and credit, and both sides add up to the
same amount. Invoices, payments, refunds and expenses are booked automatically; everything else is typed in under
*Accounting → Bookings*. You find everything in the area **Accounting**.

Expense claims of the team and advances: see [Expense claims and advances](expenses.md).

## Basic terms

| Term | Answers | Example |
|---|---|---|
| **Account** | *what* was booked | Food, Bank, Membership fees |
| **Cost centre** | *what for* | Summer camp, Alumni weekend, General |
| **Fund** | *whose money it is* over the years | Summer camp fund, General fund |

Accounts of the type *assets* (bank, cash, receivables) say **where the money is**; funds are part of the **equity** and
say **what it is for**. Both sides are equal, but independent of each other – the money of the summer camp fund can be
partly in the bank and partly in the cash box:

| Where is it? | | What is it for? | |
|---|---|---|---|
| Bank | 6,000 | Summer camp fund | 5,200 |
| Cash | 200 | Weekend fund | 1,200 |
| Open invoices | 300 | | |
| Expenses to pay back | −100 | | |
| **Total** | **6,400** | **Total** | **6,400** |

That is also why the balance of a fund is not the balance of an account: open invoices and expenses that are not paid
back yet count as well.

## Periods

A period is a span of dates, e.g. 19 October to 18 October, so that a membership fee invoiced in autumn belongs to the
year of the next summer camp. *Accounting → Settings → Periods → New period*: the first period starts the accounting; every
further one follows the one before without a gap and takes over its active cost centres and allocation keys.

**Kasmin never creates a period by itself** – not for a typed-in booking and not for an invoice, a payment or an expense
claim. Create the next period in time, e.g. a few weeks before the current one ends. Why: periods (name, length, active cost
centres, allocation keys) are a decision of the treasurer, and a typing error in a date (2072 instead of 2027) must never
create years of periods.

### Which period a date belongs to

Wherever a date that is booked is typed in – *New booking*, *Move money to another fund*, *Reverse*, approving (*Booked on*) and
paying out expense claims, handing out and settling advances, booking a payment on another account – Kasmin shows right below the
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
| You type it in: a booking, a fund transfer, a reversal, approving or paying out an expense claim, handing out or settling an advance | refused at once, nothing changes; the message names the period in the way and its dates | choose another day, or create (reopen) the period first |
| Kasmin, from a document: an invoice, a credit note, a payment, a refund | the document is **saved anyway** (an invoice is issued, a payment marks the invoice as paid) and its booking **waits**; administrators get the system notification *A booking failed* with the reason and a link to the periods | create the missing period (or reopen the closed one): Kasmin books the waiting documents |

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

- **The period is missing** (the year has started, but nobody created the period yet): *Accounting → Settings → Periods →
  New period*. Creating it books every waiting document of its days at once. Moving the last period's end later, or the first
  period's start earlier (*Change name and dates*), books the documents of the days it covers now in the same way.
- **The period is closed** (e.g. a payment with a date in a year that is already closed): Kasmin never moves the booking to
  another day by itself. If the document belongs into that year, reopen the period and use *Book missing documents*; otherwise
  leave it unbooked.
- *Book missing documents* (*Periods*; also REST `POST /accounting/book-documents` and MCP `book_documents`) books everything
  that waits, from the first period on. Kasmin also tries every night (as an alternative on the command line:
  `php artisan kasmin:book-documents`). Every document is booked only once, so it can run at any time.

Limitation: as long as a period is missing, the documents of its days are in no report – create the period in time.

When the first period is created – or its start is moved earlier – Kasmin books every invoice, credit note, payment and refund
dated from its start on, and makes the **opening of the open items** for what is older (next section).

The first period cannot start after its first booking, nor the last one end before its last booking: no booking may be left
without a period. A period before a closed one can only be added after reopening it.

## Start of the accounting: the opening

The first day of the first period is the **start of the accounting**. Documents from before it – invoices, credit notes,
payments, refunds, expense claims – belong to the time before (the bookkeeping used until then) and are not booked one by
one. What is still **open** of them on the start day, Kasmin books by itself as one **opening booking**, dated on the start day,
made by the system (no person), of the kind *Opening*:

| Open item on the start day | From | Account, per person |
|---|---|---|
| what is still to be paid of invoices issued before the start | invoices and credit notes, less their payments from before the start | *Receivables* of the payer |
| credits not used yet | overpayments, payments of cancelled invoices, less refunds from before the start | *Credits of families* of the person |
| payments not assigned yet | bank import before the start | *Unclear payments* |
| expenses still to pay back | expense claims with a receipt before the start that are submitted or approved, and not paid out (or waived) before the start | *Expenses to pay back* of the person |

The counter line is the **General fund** (the free equity). Each line names the documents it comes from, e.g. *Invoice R12,
Payment 15.09.2026 Alex Ash*. Not in the opening: the balances of bank and cash accounts, the funds and anything else Kasmin has
no documents for – type them in yourself as a booking on the start day (e.g. *Bank* 6,000.00 to *Funds (equity)* 6,000.00).

**When:** right when the first period is created, if its start day has come; for a first period that starts in the future, on
the start day (by the nightly run, *Book missing documents* or the next booking). The opening is corrected through the documents,
never reversed in the journal.

### Later changes are booked from the start state

For every document from before the start Kasmin records how it stood when the opening was made – its **start state** – and
treats it as already booked. A later change books only the difference, on the day it happens. So the open items stay right, and
the bank and the result of the new period too:

```
 time before                     │ start (19.10.)      │ the new period
 ────────────────────────────────┼─────────────────────┼────────────────────────────────────────────────
 10.09. invoice R12 300.00       │                     │ 10.11. cancelled: credit note R31
 15.09. paid 300.00              │ open items: none    │        Income 300.00 to Receivables 300.00
                                 │ (start state:       │        the payment becomes a credit:
                                 │  payment on R12)    │        Receivables 300.00 to Credits 300.00
                                 │                     │ 05.12. paid back: Credits 300.00 to Bank 300.00
```

| After the start … | Kasmin books |
|---|---|
| an invoice open at the start is paid | *Bank* to *Receivables* (day of payment), as every payment |
| an invoice from before the start is cancelled | the credit note: *Income* to *Receivables* on its day – it reduces the income of the new period |
| a payment from before the start becomes a credit (cancellation, correction) | *Receivables* to *Credits of families* (day of the change) |
| a credit from before the start is paid back / used for an invoice | *Credits* to *Bank* / *Credits* to *Receivables* |
| a payment from before the start that was not assigned is assigned / booked on another account | *Unclear payments* to *Receivables* / to that account |
| an expense claim from before the start is approved | nothing: the expense belongs to the time before |
| … paid out / waived | only the payment: *Expenses to pay back* to *Bank* or *Cash* / to *Donations* (from the start on) |
| … paid out with a day before the start (recorded only after the opening was made) | the payout belongs to the time before and is not booked; the claim was not owed on the start day after all: *Expenses to pay back* to *General fund*, on the start day while the first period is open, else today |
| … rejected | *Expenses to pay back* to *General fund* (day of the rejection): it was in the opening, it is no longer owed |
| a payment or refund dated before the start is recorded only after the opening was made (e.g. an old statement imported later) | it is **added** to the opening: its open item against the *General fund*, on the start day while the first period is open, else today |
| an expense claim with a receipt from before the start is submitted only after the opening was made | as usual: the expense on the day of the approval – and it stays out of every opening made later, because it is booked |

**The example of the decision** (invented numbers; it is a test of Kasmin): invoice R12 of 300.00 to Alex Ash on 10.09.2026,
paid on 15.09.2026; the accounting starts on 19.10.2026; on 10.11.2026 the invoice is cancelled, on 05.12.2026 the money is paid
back.

| Day | Booking | Debit | Credit |
|---|---|---|---|
| 19.10. | opening: nothing is open (paid in full) | – | – |
| 10.11. | credit note of R12 | *Other income* 300.00 | *Receivables* (Alex Ash) 300.00 |
| 10.11. | the payment of 15.09. becomes a credit | *Receivables* (Alex Ash) 300.00 | *Credits of families* (Alex Ash) 300.00 |
| 05.12. | refund | *Credits of families* (Alex Ash) 300.00 | *Bank* 300.00 |

Result: the bank −300.00, the income of the period −300.00 (the cancellation), and Alex Ash has open items of 0 – receivables
0.00 and credits 0.00. (Before 0.33 the move of the old payment was not booked, and the open items showed −300.00 receivables and
−300.00 credits.)

More examples (also tests):

- **An invoice open at the start, paid later:** invoice of 250.00 in September, unpaid. Opening: *Receivables* (payer) 250.00 to
  *General fund* 250.00. Paid on 05.11.: *Bank* 250.00 to *Receivables* 250.00 – receivables 0.00, the general fund holds the
  250.00 that came in.
- **A credit at the start, used later:** invoice of 100.00 paid with 130.00 in September. Opening: *General fund* 30.00 to
  *Credits of families* (payer) 30.00. On 02.11. a new invoice of 80.00 is issued and the credit is used: *Credits* 30.00 to
  *Receivables* 30.00 – 50.00 are still open, the credit is 0.00, the bank does not move.
- **An expense claim approved before the start, paid later:** the first period was created in advance; Kim's receipt of 03.10.
  over 42.00 is approved on 10.10. – nothing is booked. On the start day the opening has *General fund* 42.00 to *Expenses to pay
  back* (Kim) 42.00. Paid out in cash on 05.11.: *Expenses to pay back* 42.00 to *Cash* 42.00. No expense is booked in the new
  period.

### Moving the start

The start can move only while the first period is open (then all periods are open). Kasmin then **makes the opening anew**: the
opening, what was added to it and what was booked from the start states are removed, and the opening is made again for the new
start – as if the first period had been created with it today.

- **Earlier** (*Change name and dates*, or a new period before the first one): the documents of the days that are now inside are
  booked on their days – a payment from before the old start with its current state in one booking, an expense claim of the old
  opening with its expense (and its payout) –, and what is older than the new start is the new opening. A payout or waiver from
  the new start on of a claim that is still part of the opening is booked as well (it was made while nothing was booked).
- **Later**: only while no document of the days in between is booked (the opening itself does not count); its documents then
  belong to the opening.

### Limits and advantages

- The opening takes the documents **as they are when it is made**, not as they were on the start day: whether a payment is
  assigned, a credit or unclear has no date in Kasmin. If such a payment moved between the start day and the day the opening was
  made (e.g. an invoice from before the start was cancelled in that time), the opening already has the new state – the receivable
  of the cancelled invoice and the credit both appear on the start day, until the credit note is booked on its day. The final
  balances are right; create the first period on or before its start day to keep the start day exact.
- The expenses and income from before the start are not in Kasmin's results; only the open items and what you type in for the
  start are.
- An installation that started its accounting before 0.33 gets the opening on the next night (or with *Book missing documents*)
  – unless its first period is closed. If you typed in an opening of the open items by hand, reverse it first.
- Advantages: no opening of open items has to be typed in, and every later change of an old document is booked by itself – the
  open items per person, the bank and the result of the new period stay right without corrections by hand.

The dates of an **open** period can be changed later (*Change name and dates*): bookings belong to a period by their date, so they
move along, and the neighbouring period moves with it. Kasmin shows beforehand how many bookings will belong to another
period. Opening values are never stored but computed, so they are always right.

A **closed** period is locked: nothing with a date in it can be booked, changed or deleted. *Reopen* lists the periods
that are reopened with it – every later closed period, because their opening values change – and asks for a reason.

## Bookings

*Accounting → Bookings → New booking*: date, text, receipt number and receipt (photo or PDF), and any number of lines –
e.g. one shop receipt for food and material paid in cash:

| Account | Debit | Credit |
|---|---|---|
| Food | 30.00 | |
| Material | 12.50 | |
| Cash | | 42.50 |

Income and expenses always get a cost centre; without one, the standard cost centre of the account or the standard cost
centre is taken. Numbers run over all years. A booking is never changed or deleted: **Reverse** books the same amounts on the
opposite sides, so everything stays traceable – on the day in the field *Date*, by default the day of the booking while its
period is open, else today (it needs an open period, like every booking). Typed-in bookings, fund transfers and typed-in
openings are reversed here; bookings of documents and the opening of the open items are corrected through the documents.

## Cost centres

*Global settings → Use cost centres* switches them on. Internally every booking always has a cost centre; there is always one
standard cost centre, *General*. Switched off, everything is booked on it and the field is hidden. It can be switched off again
only while there is just one cost centre and it carries its result.

A cost centre is **one over all years** and is **active or not per period**: a new period takes over the active ones, inactive
ones disappear from the selection but keep their bookings in earlier periods, and a project that comes back is simply activated
again – its fund carries on. Every cost centre is of one kind:

- **Carries its result**: at the closing its result goes into its fund.
- **Is allocated**: it has no fund; at the closing its costs are spread over cost centres that carry their result, by the
  allocation key of the period. Allocations never go to a cost centre that is allocated itself.

**Deleting** is not possible for the standard cost centre, while a key of an open period gives it an allocation, or while it has
bookings in closed periods (reopen them, or deactivate it instead). Its bookings are moved to another cost centre; typed-in bookings
in open periods can instead be deleted for good after typing the sentence Kasmin shows, e.g. *3 bookings shall be deleted for good.*
A backup is made before.

## Funds

Funds are also called **reserves** (in German *Rücklagen*, in an Austrian balance sheet often *zweckgebundene Rücklagen*). Think of
them as **pots**: each fund collects the results of the cost centres that carry their result into it, over the years, and money
moved to it by a decision of the board (*Move money to another fund*, e.g. to put money aside for new tents). A fund can become
negative after a year with a loss; the closing then shows a warning.

Funds are **optional**: *Global settings → Use funds* (only with cost centres). Switched off, all results go to the *General fund*,
the free equity. A fund can be assigned to a bank or cash account; Kasmin then compares the account with the sum of its funds and
shows the difference. A fund can be deleted when it holds nothing and no cost centre uses it.

## Allocation, step by step

1. **The administration has costs.** During the year there are costs that belong to no project: website, software, bank fees,
   postage – say **2,000.00**. They are booked on the cost centre *Administration*.
2. **The administration has no fund**, so it is *allocated* and must be at 0 after the closing: its costs are spread over the
   projects by the **key** of the period (*Periods → Allocation keys*).
3. **A key can hold fixed amounts.** For example: *the weekend pays a fixed 300.00, the youth group a fixed 100.00, the rest goes
   to the summer camp.* In a normal year: weekend 300.00, youth group 100.00, summer camp 2,000.00 − 400.00 = 1,600.00.
4. **Fixed amounts come first, then percentages of what is left; what is left then goes to the one "rest" cost centre or is
   shared in proportion to the income** of the cost centres marked so.
5. **The costs are smaller than the fixed amounts.** If the administration cost only **200.00**, the fixed amounts (400.00) would
   be more than the costs – the administration would end in the plus and the weekend would pay for the camp. Kasmin therefore
   **cuts every fixed amount in the same proportion** (here to one half: weekend 150.00, youth group 50.00, camp 0.00) and says so
   in its own message when closing. If you do not want that, cancel and change the key of this period. The next period takes over
   the key **as it was set**, not the cut amounts.
6. **The administration is in the plus** (e.g. after a large donation of 500.00 more than its costs): the fixed amounts pay nothing
   and get nothing; the surplus goes to the percentages and the rest – here the camp gets +500.00.

| Costs of the administration | Weekend (fixed 300) | Youth group (fixed 100) | Summer camp (rest) |
|---|---|---|---|
| 2,000.00 | 300.00 | 100.00 | 1,600.00 |
| 400.00 | 300.00 | 100.00 | 0.00 |
| 200.00 | 150.00 (cut) | 50.00 (cut) | 0.00 |
| surplus 500.00 | 0.00 | 0.00 | −500.00 (gets 500.00) |

Amounts are whole cents; what is left over by rounding goes to the largest share, so the sum is always exact. These examples are
tests of Kasmin.

## Budget

*Periods → Budget* takes the planned result of every cost centre that is active in the period: income minus costs, so planned costs
are negative. Example: the summer camp plans 1,500.00 surplus, the administration −300.00. The report *Cost centres* shows the budget
next to the result after the allocation and the difference (result − budget; positive = better than planned). A budget books nothing,
so it can be changed at any time, also in a closed period. An empty field means no budget.

## Closing

*Periods → Close* first shows a preview: per cost centre the result, the allocation and the result after it; per fund the value
before, the result and the value after; and every warning (cut fixed amounts, a cost centre with income that is in no key, a fund
that becomes negative). Errors (an allocated cost centre without a key, an earlier period still open) block the closing. Closing books
the allocations, carries every result into its fund, sets income and expenses back to 0 and locks the period. Periods are closed in
the order of their dates.

## Bank and cash accounts

*Accounting → Bank and cash accounts* shows the balance of every money account. Type in the balance of the bank statement to compare,
and see the funds assigned to the account. *Ledger* opens all lines of the account with the running balance.

The balance of a bank account matches the statement also while payments are not assigned yet: every imported payment is booked
on the day it was paid, the ones nobody has assigned yet against the system account **Unclear payments** (see
[Invoices and payments → Unclear payments](invoices.md#unclear-payments)). Below the accounts the page shows how much is still
unclear and how many payments wait, with a link to the payments. Nothing is typed in on *Unclear payments* by hand.

## Reports

*Accounting → Reports*: balance sheet on a day, income statement of a period (optionally of one cost centre), cost centres (income,
expenses, allocation, result, budget and difference), statement of funds (opening, result, transfers, end – provisional while the
period is open), ledger of an account and open items per person (with the unclear payments as *not assigned yet*). Every report can
be downloaded as Excel, CSV or PDF.
