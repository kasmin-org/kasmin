# Opening and closing

## Start of the accounting: the opening

The first day of the first period is the **start of the accounting**. Documents from before it – invoices, credit notes,
payments, refunds, expense claims – belong to the time before (the bookkeeping used until then) and are not booked one by
one. What is still **open** of them on the start day, Kasmin books by itself as one **opening booking**, dated on the start day,
made by the system (no person), of the kind *Opening*:

| Open item on the start day | From | Account, per person |
|---|---|---|
| what is still to be paid of invoices issued before the start | invoices and credit notes, less their payments from before the start | *Receivables* of the payer |
| credits not used yet | overpayments, payments of cancelled invoices, less refunds from before the start | *Credits* of the paying person |
| payments not assigned yet | bank import before the start | *Unclear payments* |
| expenses still to pay back | expense claims with a receipt before the start that are submitted or approved, and not paid out (or waived) before the start | *Expenses to pay back* of the person |

The counter line is the **General fund** (the free equity). Each line names the documents it comes from, e.g. *Invoice R12,
Payment 15.09.2026 Alex Ash*. Not in the opening: the balances of bank and cash accounts, the funds and anything else Kasmin has
no documents for – type them into the [opening balance sheet](#opening-balance) (before, they were typed in as a
booking on the start day). Not in it either, although Kasmin knows them: what is still open of [supplier invoices](../money/organisations.md)
from before the start and the book value at the start of [fixed assets](advanced.md) – type them into the opening balance
sheet as well (*Payables to suppliers*, *Equipment (fixed assets)*).

**When:** right when the first period is created, if its start day has come; for a first period that starts in the future, on
the start day (by the nightly run, *Book missing documents* or the next booking). The opening is corrected through the documents,
never reversed in the journal.

### Opening balance sheet

<a id="opening-balance"></a>

What the organisation **had and owed on the start day** – the balances of the bank and the cash box, equipment, debts, the funds –
is typed in as **one form**: *Chart of accounts → Edit opening balance sheet* (118; also reached from the
periods). Usually these are the closing figures of the bookkeeping used before, e.g. its statement of assets of the last year.

```text
 Opening balance sheet on 01/01/2027
 Assets                                │ Liabilities, funds and equity
   Bank                 [ 6,000.00 ]   │   Payables to suppliers      [   300.00 ]
   Cash                 [   200.00 ]   │   Liabilities                [ 1,000.00 ]
   Equipment            [ 1,500.00 ]   │   Credits (from the documents)    80.00
   Receivables (from the documents) 120.00   General fund            [ 5,000.00 ]
                                       │   Tents fund                 [ 1,500.00 ]
 Total assets             7,820.00     │ Total liabilities, funds and equity 7,880.00
 → Assets and liabilities differ by −60.00. The difference goes to the general fund: it will hold 4,940.00.
```

- One field per account of the **assets** and the **liabilities** in the order of the chart, and one per **fund** (only the
  general fund while *Use funds* is off – and every other fund that holds something in the opening, so that its amount is not
  taken for a difference). Amounts as people type them: `6000`, `6.000,00`, `6,000.00`; negative with a minus; an empty field is
  0. A field that is no amount (e.g. `6.000,00 EUR`) is refused by the name of its line when booking – nothing is booked.
- The page adds up **while you type** and says whether it adds up. If not, the **difference goes to the general fund** – the hint
  says how much the general fund will hold then. In the example the general fund typed in is 60.00 too high: it is booked with
  4,940.00.
- Lines marked **from the documents** are the open items Kasmin finds itself on the start day (receivables, credits, unclear
  payments, expenses to pay back, see above): only shown, corrected through their documents. Deposits for later events
  (*Prepaid expenses*, *Deferred income*) are not typed in here.
- **Book opening balance sheet** books only what **changed** against what the opening holds already – as **one booking of the
  kind *Opening*** on the start day, text *Opening balance sheet 01/01/2027*, with the person who booked it and an entry in the
  audit log (each line old → new). Saved again unchanged, nothing is booked. A correction later books only its difference, so every
  change stays in the journal – nothing is ever overwritten silently:

```text
 1st save   Bank 6,000 · Cash 200 · Equipment 1,500 | Payables 300 · Liabilities 1,000 · General fund 4,940 · Tents fund 1,500
 2nd save   the bank had 6,500.00, everything else unchanged:
            Bank 500.00 to Funds (equity) / General fund 500.00      → the general fund holds 5,440.00
```

- **Changeable while the first period is open.** Once it is closed, the page only shows the opening balance sheet (reopen the
  first period to correct it). Without the accounting (*only invoicing*) the page is not there.
- **The opening holds** every booking of the kind *Opening* on the start day: the opening from the documents, the bookings made
  here and opening bookings typed in by hand in earlier versions. What such a booking typed in by hand holds on an account that has
  no field here (e.g. an income account) stays as it is: it is neither shown as a difference nor booked again.
- **Before the start day:** the opening balance sheet can be typed in as soon as the first period exists, also before its first
  day. The opening from the documents follows on the start day as described above and adds its open items (and their counterpart
  on the general fund) to it; saving the form again then books nothing.
- **The start moves:** when the first period gets another first day (only while nothing is closed), the opening bookings typed in
  on the old start day move to the new one (audit log *opening balance moved*) – the opening balance sheet is always that of the
  first day; the opening from the documents is made anew.
- Payables to suppliers typed in here are one amount; to keep them per supplier (report *Open items*), book them as a booking of
  the kind *Opening* on the start day with the supplier on each line instead.

REST and MCP: `GET /accounting/opening-balance` (`get_opening_balance`), `PUT /accounting/opening-balance` with `values` (key of a
line → amount) and optionally `preview: true` (`set_opening_balance`) – see [API](../api/rest.md).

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
| a payment from before the start becomes a credit (cancellation, correction) | *Receivables* to *Credits* (day of the change) |
| a credit from before the start is paid back / used for an invoice | *Credits* to *Bank* / *Credits* to *Receivables* |
| a payment from before the start that was not assigned is assigned / booked on another account | *Unclear payments* to *Receivables* / to that account |
| an expense claim from before the start is approved | nothing: the expense belongs to the time before |
| … paid out / waived | only the payment: *Expenses to pay back* to *Bank* or *Cash* / to *Donations* (from the start on) |
| … paid out with a day before the start (recorded only after the opening was made) | the payout belongs to the time before and is not booked; the claim was not owed on the start day after all: *Expenses to pay back* to *General fund*, on the start day while the first period is open, else today |
| … rejected | *Expenses to pay back* to *General fund* (day of the rejection): it was in the opening, it is no longer owed. Against the fund, not the result: the claim belongs to the time before, so the result of the new period stays untouched (e.g. a rejected claim of 15.00: the general fund grows by 15.00, the income statement shows nothing) |
| a payment or refund dated before the start is recorded only after the opening was made (e.g. an old statement imported later) | it is **added** to the opening: its open item against the *General fund*, on the start day while the first period is open, else today |
| an expense claim with a receipt from before the start is submitted only after the opening was made | as usual: the expense on the day of the approval – and it stays out of every opening made later, because it is booked |

**The example of the decision** (invented numbers; it is a test of Kasmin): invoice R12 of 300.00 to Alex Ash on 10.09.2026,
paid on 15.09.2026; the accounting starts on 19.10.2026; on 10.11.2026 the invoice is cancelled, on 05.12.2026 the money is paid
back.

| Day | Booking | Debit | Credit |
|---|---|---|---|
| 19.10. | opening: nothing is open (paid in full) | – | – |
| 10.11. | credit note of R12 | *Other income* 300.00 | *Receivables* (Alex Ash) 300.00 |
| 10.11. | the payment of 15.09. becomes a credit | *Receivables* (Alex Ash) 300.00 | *Credits* (Alex Ash) 300.00 |
| 05.12. | refund | *Credits* (Alex Ash) 300.00 | *Bank* 300.00 |

Result: the bank −300.00, the income of the period −300.00 (the cancellation), and Alex Ash has open items of 0 – receivables
0.00 and credits 0.00.

More examples (also tests):

- **An invoice open at the start, paid later:** invoice of 250.00 in September, unpaid. Opening: *Receivables* (payer) 250.00 to
  *General fund* 250.00. Paid on 05.11.: *Bank* 250.00 to *Receivables* 250.00 – receivables 0.00, the general fund holds the
  250.00 that came in.
- **A credit at the start, used later:** invoice of 100.00 paid with 130.00 in September. Opening: *General fund* 30.00 to
  *Credits* (payer) 30.00. On 02.11. a new invoice of 80.00 is issued and the credit is used: *Credits* 30.00 to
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
- Either way only while no fixed asset has a *book value at the start* (it is the value on the old first day); see
  [Fixed assets](advanced.md#6-assets-bought-before-the-start-of-the-accounting).

### Limits and advantages

- The opening takes the documents **as they are when it is made**, not as they were on the start day: whether a payment is
  assigned, a credit or unclear has no date in Kasmin. If such a payment moved between the start day and the day the opening was
  made (e.g. an invoice from before the start was cancelled in that time), the opening already has the new state – the receivable
  of the cancelled invoice and the credit both appear on the start day, until the credit note is booked on its day. The final
  balances are right; create the first period on or before its start day to keep the start day exact.
- The expenses and income from before the start are not in Kasmin's results; only the open items and what you type in for the
  start are.
- Advantages: no opening of open items has to be typed in, and every later change of an old document is booked by itself – the
  open items per person, the bank and the result of the new period stay right without corrections by hand.

The dates of an **open** period can be changed later (*Change name and dates*): bookings belong to a period by their date, so they
move along, and the neighbouring period moves with it. Kasmin shows beforehand how many bookings will belong to another
period. Opening values are never stored but computed, so they are always right.

A **closed** period is locked: nothing with a date in it can be booked, changed or deleted. *Reopen* lists the periods
that are reopened with it – every later closed period, because their opening values change – and asks for a reason.

## Closing

*Periods → Close* first shows a preview: per cost centre the result, the allocation and the result after it; per fund the value
before, the result and the value after; and every warning (cut fixed amounts, a cost centre with income that is in no key, a fund
that becomes negative, an event of the period whose deposits are held); the deposits moved into the period and those deferred into
later ones (see [Deposits for later events](advanced.md#deposits-for-later-events)). Errors (an allocated cost centre without a key, an earlier
period still open) block the closing. Closing first moves the deposits for events of the period into it, then books the depreciation
and the allocations, carries every result into its fund, sets income and expenses back to 0 and locks the period. Periods are closed
in the order of their dates.

What the closing books is worked out once more **at the moment it locks the period**, not taken from the preview: a booking made in
between – by another person, an import or the nightly run – is depreciated, allocated and carried into the fund like every other one.
While a closing runs, bookings into the period wait for it and are then refused (the period is closed); a closing waits for the bookings
in progress.

## Balances of bank and cash

<a id="money-accounts"></a>

| What | Where |
|---|---|
| the balance of every bank and cash account | *Finance → Overview* ([chart of accounts](chart-of-accounts.md#chart-of-accounts)), balance sheet, group *Cash and bank* of the assets |
| the ledger of an account | a click on the account in the overview, or on an account in the list of the bookings |
| the balance on the bank statement to compare, the unclear payments | *Finance → Payments → Incoming*, the page of the **bank import**: the box *Bank and cash accounts* above the list |

On the page of the payments, the box *Bank and cash accounts* shows per bank and cash account the balance today; type in the
**balance on the bank statement** (as you type amounts: `5700`, `5.700,00` or `5,700.00`) and it says whether it matches or how
much the difference is. With funds it lists the funds
assigned to the account. *Ledger* opens all lines of the account with the running balance.

The bank import matches the lines of the statement with the bookings: incoming money with the invoices, outgoing money with the
payouts already booked (*Finance → Payments → Outgoing*) – see [Bank reconciliation](../money/payments.md).

The balance of a bank account matches the statement also while payments are not assigned yet: every imported payment is booked
on the day it was paid, the ones nobody has assigned yet against the system account **Unclear payments** (see
[Invoices and payments → Unclear payments](../money/payments.md#clear-unclear-payments)). Below the accounts the box shows how much is still
unclear and how many payments wait. Nothing is typed in on *Unclear payments* by hand.
