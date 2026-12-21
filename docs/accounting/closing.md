# Opening and closing

## Start of the accounting: the opening

When a club starts with Kasmin, it already had money, receivables and debts. The first day of the first period is the **start of the
accounting**; what lies before belongs to the books used so far. The **opening** brings the state of that day into Kasmin, in two parts:

1. **Open items from the documents** Kasmin creates itself, as a booking of the kind *Opening* on the start day: invoices not yet paid (*Receivables*
   of the paying person), credits not yet used, payments not yet assigned (*Unclear payments*) and expense claims not yet refunded (*Expenses
   to pay back*). The other line is the *General fund*. This happens when you create the first period; with a period in the
   future, on the start day.
2. **Everything else you enter:** the balances of bank and cash, equipment, debts, funds – in the opening balance sheet (next
   section). Open [supplier invoices](../money/organisations.md) from before the start and the book value of [fixed assets](advanced.md) belong
   there too, not in part 1.

### Opening balance sheet

<a id="opening-balance"></a>

**Example:** Sportverein Beispieltal starts with Kasmin on 01.01.2027. Bank 6,000.00, cash 200.00, equipment 1,500.00; payables to suppliers
300.00, liabilities 1,000.00; the general fund is to hold 5,000.00, the tent fund 1,500.00. From the documents come receivables of 120.00 and
credits of 80.00.

**How:**

1. *Finance → Overview → Edit opening balance sheet* (also from *Periods*).
2. For each account of the **assets** and the **liabilities, funds and equity** enter the balance of the start day, and for each **fund** its amount. Usually these
   are the closing figures of the books so far. Write amounts as you type them: `6000`, `6,000.00`; an empty field is 0.
3. The page adds up as you type and says whether it balances. If not, **the difference goes to the general fund**; the note says how much it
   then holds. In the example assets are 7,820.00 and liabilities and funds 7,880.00: the general fund is booked 60.00 lower.
4. *Book opening balance sheet.*

Lines marked *from the documents* are the open items of part 1: they are read-only and are corrected through their documents. Every further
save books only what has **changed** against the opening, as one booking under your name, so every change stays in the journal. You can
change the opening balance sheet **while the first period is open**; after that, reopen the period.

### Later changes to old documents

For every document from before the start Kasmin remembers its state at the start. If something about it changes later, Kasmin books only the
difference, on the day it happens: when an invoice that was open at the start is paid, Kasmin books the payment like any other. If an old invoice
is reversed, the credit note reduces the income of the new period, and the payment of back then becomes a credit. An expense claim from before
the start does not burden the result of the new period; only its payout is booked. So open items, bank and result are right without
correcting by hand.

### Moving the start

The start can be moved (*Finance → Periods → Change name and dates*, or create a period before it) **while the first period is open**.
Kasmin then makes the opening again for the new start. Earlier: documents of the days that now belong are booked on their days. Later: only
while no document of the days in between is booked. In neither direction while a fixed asset has a *book value at the start*
([fixed assets](advanced.md#assets-from-before-the-start-of-the-accounting)).

## Closing

The closing settles the year, carries the results into the funds and locks the period against changes. Do it when all documents of the year are
booked and you have checked the reports ([Reports](reports.md)).

**How:**

1. *Finance → Periods*, in the row of the period click *Close*.
2. Read the **preview**: per cost centre the result, the allocation and the result after it, per fund the value before, the result and the
   value after – and every warning (e.g. cut fixed amounts, a fund that becomes negative). **Errors** prevent the closing, e.g. an allocated cost
   centre without a key or an earlier period that is still open: periods are closed in order.
3. *Close the period*.

Kasmin then books, in this order: the deposits for events of the period into it and the depreciation of the fixed assets (only with
[fixed assets and deferrals](advanced.md)), the allocations ([cost centres](chart-of-accounts.md#allocating-at-the-end-of-the-year)), then it sets income and
expenses to 0 and carries each result into its fund. All of it is worked out again **at the moment of the closing**, not taken from the preview.

A **closed period is locked**: nothing dated in it can be booked, changed or deleted. *Reopen* shows the periods that are reopened with it (every
later closed one, because their starting balances change) and asks for a reason; the closing bookings are removed, the next closing books
them again. The dates of an **open** period can be changed (*Change name and dates*): bookings move along through their date.

**Typical mistakes:** The closing cannot start because documents still wait for their booking ([Documents wait for their period](bookings.md#documents-wait-for-their-period))
or an earlier period is open. A fund becomes negative: that is allowed, the closing only warns.

## Balances of bank and cash

<a id="money-accounts"></a>

The balances of all bank and cash accounts are in the *Overview* in the group *Cash and bank*; a click on the account opens its ledger. To
compare with the bank statement open *Finance → Payments → Incoming*: the box *Bank and cash accounts* shows each account's balance of today. Type
the **balance on the bank statement** (`5700` or `5,700.00`), and Kasmin says whether it matches or how large the difference is. The
balance matches even when payments are not yet assigned: they stand on *Unclear payments*, and the box says how many wait
([Bank reconciliation](../money/payments.md)).

## Related topics

- [A club year as an example](example-year.md)
- [Booking](bookings.md)
- [Chart of accounts, cost centres and funds](chart-of-accounts.md)
- [Reports and exports](reports.md)
- [Bank reconciliation](../money/payments.md)
