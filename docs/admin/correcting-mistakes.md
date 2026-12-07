# Correcting mistakes

Bookings in Kasmin are never changed or deleted: the books must show what happened, also a mistake and its correction
(that is what an audit checks). A mistake is corrected with a **second booking** – a cancellation (counter-booking), a credit
note or a booking of the difference. Which one depends on one question:

```text
                         Did money really flow wrongly?
                    ┌──────────────┴──────────────┐
                   no                             yes
   only Kasmin is wrong (typo, wrong person,      the bank shows it (paid too much, twice,
   recorded twice, wrong invoice)                 to the wrong person)
                    │                              │
                    ▼                              ▼
     cancel it and record it anew        the booking stays – it is true;
     (counter-booking, credit note)      the difference is a receivable or an advance
                                         until the money comes back or is settled
```

## 1. Only Kasmin is wrong: cancel and record anew

| Mistake | Correction | Where |
|---|---|---|
| A typed booking (wrong account, amount, cost centre) | *Reverse* – a counter-booking with the same lines the other way round – and book it anew | *Accounting → Bookings → Reverse* ([Accounting](accounting.md#bookings)) |
| An invoice with a wrong amount or payer | *Cancel* – a credit note with its own number that names the invoice – and a new invoice; a PDF once sent stays as it is | *Finance → Invoices → Cancel* ([Invoices](invoices.md)) |
| A payment assigned to the wrong invoice | assign it to the right one: Kasmin books the move on the day of the change | *Finance → Payments* ([Invoices](invoices.md)) |
| A return of an advance recorded by mistake (no money came back) | **Cancel a return** | *Accounting → Expense claims & advances → Advances → … → Cancel a return* (below) |
| An advance handed out by mistake (wrong person or amount, e.g. *paid too much* booked for the wrong person) | **Cancel the advance** – only while it has no receipts, returns or write-off | *Accounting → Expense claims & advances → Advances → … → Cancel the advance* (below) |
| A write-off of an advance, and the receipt is found after all | **Cancel the write-off**, then enter the receipt and settle anew | *Accounting → Expense claims & advances → Advances → … → Cancel the write-off* (below) |
| An expense claim approved by mistake (wrong account, cost centre, or twice), not paid out yet | **Cancel approval** – the expense is booked back today and the claim is submitted again (package 08) | *Accounting → Expense claims & advances → Expense claims → … → Cancel approval* ([Expense claims](expenses.md#taking-back-an-approval)) |
| A payment of a supplier invoice that did not happen | *Reverse payment* (not once the bank statement confirms it) | *Accounting → Bookings → Supplier invoices* ([Supplier invoices](supplier-invoices.md)) |
| A payout of an expense claim that the bank did not carry out (a SEPA file never uploaded, a transfer refused) | **Payout came back** – the payout is booked back, the claim is open again and is paid out anew (0.41) | *Accounting → Expense claims & advances → Expense claims → … → Payout came back* ([Expense claims](expenses.md#a-payout-that-came-back)) |
| A payout of an expense claim **in cash** recorded by mistake (no money handed over) | **Cancel cash payout** – the payout is booked back today, the claim is open again (package 08; with the four-eyes principle on, a second person). Not *Payout came back*: cash does not come back from the bank | *Accounting → Expense claims & advances → Expense claims → … → Cancel cash payout* ([Expense claims](expenses.md#a-cash-payout-recorded-by-mistake)) |
| An outgoing line of the statement that is no payment of this account (the wrong statement imported) | *Ignore* with a reason – it is booked off *Unclear payments* again; *Reset* undoes it | *Accounting → Bank → Outgoing payments* ([Bank reconciliation](bank-reconciliation.md)) |
| An incoming payment of the wrong statement | *Ignore* – booked back from *Unclear payments* and removed (also REST/MCP); importing the statement again brings it back | *Finance → Payments* ([Invoices](invoices.md)) |
| A line of the bank statement matched with the wrong booking | *Reset* – the line is open again, its bookings stay | *Accounting → Bank → Outgoing payments* ([Bank reconciliation](bank-reconciliation.md)) |
| A fixed asset disposed of by mistake | *Undo disposal* | *Accounting → Bookings → Fixed assets* ([Fixed assets](fixed-assets.md)) |

**Why a counter-booking and not deleting:** a period that is closed, a report that was printed or an export the tax adviser
has must not change afterwards. The counter-booking is dated **today** (in an open period) when the original lies in a closed
period; the report of the closed period stays as it was, and the correction shows in the current one.

### Cancelling a return or a write-off of an advance

*Accounting → Expense claims & advances → Advances*, in the row of the advance (menu ⋮):

- **Cancel a return** – choose the return (date, amount, receipt number). Kasmin books it the other way round today: *Advances*
  of the person to *Cash* (or *Bank*). The advance is open again by the amount, also when it was settled already; the receipt
  number can be used again for the real return. With the four-eyes principle on, a second person cancels it: not the person who has
  the advance, not the one who recorded the return. If the receipts were more than the advance and the person still has the **rest
  claim** open (approved, not paid out), the dialog says so with the amount and needs the box *Yes, cancel the return anyway*: the
  claim stays and would be paid out although the person owes the return again – reject it first when it is no longer owed.
- **Cancel the advance** – for an advance handed out by mistake, while it has no receipts, returns or write-off. The handing out
  is booked the other way round today (*Cash* or *Bank* / *Advances* of the person); a line of the bank statement it confirmed (e.g.
  of *paid too much*) is open again and can be booked anew for the right person. The advance is closed (*cancelled on*) and takes
  no receipts any more. The same rights as for handing out an advance.
- **Cancel the write-off** – the write-off of the settlement (an expense) is booked the other way round today; the advance is open
  again by the amount and can be settled anew, e.g. with the receipt that was found. With the [four-eyes
  principle](expenses.md#approval-by-a-second-person-four-eyes-principle) on, as for the write-off itself: not by the person who
  has the advance or the one who handed it out. If an advance was written off a second time after a return was cancelled, both
  write-offs count together; *Cancel the write-off* takes back the last one.

All three are only for the roles that may edit *Finance*, and all are in the audit log (category *Finance and accounting*).

Example (invented numbers, a test of Kasmin): Sam gets 300.00 in cash on 1 July, receipts of 227.50 are approved – 72.50 are
open. On 12 July a return of 50.00 is recorded for Sam, but it was somebody else's money.

```text
12 July   return 50.00 (receipt K-17)        Cash 50.00 / Advances Sam 50.00        open 22.50
15 July   Cancel a return → counter-booking  Advances Sam 50.00 / Cash 50.00        open 72.50
15 July   the real return, receipt K-17      Cash 50.00 / Advances Sam 50.00        open 22.50
```

With the write-off: settled on 20 July with 50.00 back and 22.50 written off (*Receipt lost*) – the result of the summer camp is
−250.00 (227.50 + 22.50). On 25 July the receipt is found: *Cancel the write-off* books *Advances Sam 22.50 / Other expenses
22.50*, the result is −227.50 again and the advance is open with 22.50; the receipt of 22.50 is entered and approved, and the
advance is settled with nothing left.

Through REST and MCP: `POST /advances/{id}/returns/{entry}/cancel` (`cancel_advance_return`; with an open rest claim only with
`confirm: true`, otherwise `422` with its amount), `POST /advances/{id}/write-off/cancel` (`cancel_advance_write_off`) and
`POST /advances/{id}/cancel` (`cancel_advance`), see [API](api.md).

## 2. Money really flowed wrongly: the booking stays, the difference is open

When the bank shows the mistake, the money really left (or came in). The booking of what happened is **true** and stays; what
is wrong is that somebody has money that is not theirs. That is an open item until it comes back or is settled.

| What happened | In Kasmin |
|---|---|
| **Too much paid to a person** (expense claim of 50.00, 80.00 transferred) | the line of the statement: *Book → paid too much to a person*: the payout and the difference of 30.00 as an **advance** to the person |
| A person paid too much on an invoice, or twice | the money becomes a **credit** of the person: used for the next invoice or paid back as a refund ([Invoices](invoices.md)) |
| **A payout of an expense claim came back** (wrong IBAN: −61.70 and a few days later +61.70 on the statement) | the payout did happen and stays confirmed by its line; **Payout came back** with the incoming payment of +61.70 books the payout back on the day the money came back and takes the incoming payment off *Unclear payments*; the claim is open again and is paid out anew ([Expense claims](expenses.md#a-payout-that-came-back)) |
| **Paid twice to a supplier** | the second line of the statement: *Book → on an account*, **Other receivables** – and the return on the same account when it comes ([below](#paid-twice-to-a-supplier-other-receivables)); or a credit note of the supplier for the next invoice |

### Paid too much to a person: the difference as an advance

*Accounting → Bank → Outgoing payments*, the line of the statement that does not match (80.00 for a payout of 50.00): **Book → paid
too much to a person (the difference as an advance)**:

1. *Bookings that are part of it*: the payout of 50.00 (the bookings near the day of the line are offered; none is possible, then
   the whole line is the advance).
2. *Person*: who got the money.
3. *Text*: what it was, e.g. *typo in the online banking* – the purpose of the advance.

Kasmin hands out an advance of the difference to the person on the day of the line from its bank account (*Advances* of the
person / *Bank* 30.00) and matches the line with the payout and the advance together – the bank account and the statement agree.
The advance is then an ordinary [advance](expenses.md#8-advances): the person **gives it back** (*Record return*, e.g. by transfer)
or brings **receipts** that are settled against it (*Settle*), or both; a rest that does not come back is written off with a
reason.

```text
10 July  payout of the claim      Open expenses Kim 50.00 / Bank 50.00
11 July  bank statement: 80.00 out ── does not match 50.00
         Book → paid too much     Advances Kim 30.00 / Bank 30.00   (line = payout 50.00 + advance 30.00)
20 July  Kim gives back 20.00     Bank 20.00 / Advances Kim 20.00   open 10.00
21 July  receipt Glue 10.00 against the advance                     open 0.00 → settled
```

Through REST and MCP: `POST /accounting/outgoing-payments/{id}/book` with `kind` `overpaid`, `person`, `bookings` and `text`
(`book_outgoing_payment`).

Booked for the **wrong person** or with the wrong bookings: *Cancel the advance* (above) – the line is open again – and book it anew.

### Paid twice to a supplier: Other receivables

The chart of accounts has the system account **Other receivables** (an asset, package 08) for money others owe back that is no
invoice of Kasmin – a supplier paid twice, a deposit for a hall that comes back, an insurance payment that is due. Existing
installations got it with the update; an own account named *Other receivables* (or *Sonstige Forderungen*) of the type asset
became that system account instead of a second one. Its name can be changed; it cannot be deleted.

Example: the invoice of the Hillside Lodge of 480.00 is paid by SEPA file on 3 March and – by mistake – a second time in online
banking on 4 March. The lodge pays the money back on 20 March.

1. *Accounting → Bank → Outgoing payments*, the line of 4 March (−480.00, not matched): **Book → on an account**, account *Other
   receivables*, text *Hillside Lodge paid twice, invoice 2027-118*. Booked on the day of the line: *Other receivables / Bank 480.00*.
2. The incoming payment of 20 March (+480.00) waits on *Unclear payments*: *Payments → Book on another account*, account *Other
   receivables*, the same text. Booked: *Unclear payments / Other receivables 480.00*.

```text
                                   Bank      Other receivables   Supplier payables (Hillside)
 3 Mar  invoice paid (SEPA)       −480.00                             0.00
 4 Mar  paid again, line booked   −480.00       480.00 owed back
20 Mar  money back, booked         +480.00        0.00
        ─────────────────────────────────────────────────────────────────────
        balance                   −480.00 = what the invoice cost; nothing open, no expense twice
```

Until the money is back, the balance sheet shows the 480.00 on *Other receivables*; the income
statement shows nothing (no expense was booked twice). If the money never comes back, book it off with a booking *Other expenses /
Other receivables* and a reason. Through REST and MCP: `POST /accounting/outgoing-payments/{id}/book` with `kind` `account` and
`account` `Other receivables` (`book_outgoing_payment`), and `POST /payments/{id}/book-elsewhere` (`book_payment_elsewhere`).

## 3. Good to know – and the limits

- **The audit log** shows every correction with who and when; the journal shows the original and the counter-booking with its
  number (*Cancelled: return of the advance of Sam Stone (booking 41)*).
- **Closed periods** are never changed: a correction goes into an open period. If it must be in the closed one (e.g. before the
  audit), reopen the period with a reason ([Accounting](accounting.md#closing)).
- **An approved expense claim** cannot be taken back: an approval is booked as an expense. A wrong amount that was not paid out yet
  needs a booking of the difference by hand; one that was paid out is the case *paid too much* above.
- **A payout confirmed by the bank statement** cannot be cancelled: the money left. Use the ways of section 2 – for a payout
  of an expense claim that came back from the bank, *Payout came back* with the incoming payment.
- When unsure which way fits, ask your tax adviser – and write the reason into the text of the booking: the audit reads it.
