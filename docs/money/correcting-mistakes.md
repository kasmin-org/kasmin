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
     (counter-booking, credit note)      the difference is a receivable
                                         until the money comes back
```

## 1. Only Kasmin is wrong: cancel and record anew

| Mistake | Correction | Where |
|---|---|---|
| A typed booking (wrong account, amount, cost centre) | *Reverse* – a counter-booking with the same lines the other way round – and book it anew | *Finance → Bookings → Reverse* ([Accounting](../accounting/bookings.md#bookings)) |
| An invoice with a wrong amount or payer | *Cancel* – a credit note with its own number that names the invoice – and a new invoice; a PDF once sent stays as it is | *Finance → Invoices → Cancel* ([Invoices](invoices.md)) |
| A payment assigned to the wrong invoice | assign it to the right one: Kasmin books the move on the day of the change | *Finance → Payments* ([Invoices](invoices.md)) |
| An expense claim approved by mistake (wrong account, cost centre, or twice), not paid out yet | **Cancel approval** – the expense is booked back today and the claim is submitted again | *Finance → Expense claims → … → Cancel approval* ([Expense claims](expenses.md#taking-back-an-approval)) |
| A payment of a supplier invoice that did not happen | *Reverse payment* (not once the bank statement confirms it) | *Finance → Bookings → Supplier invoices* ([Supplier invoices](organisations.md)) |
| A payout of an expense claim that the bank did not carry out (a SEPA file never uploaded, a transfer refused) | **Payout came back** – the payout is booked back, the claim is open again and is paid out anew | *Finance → Expense claims → … → Payout came back* ([Expense claims](expenses.md#a-payout-that-came-back)) |
| A payout of an expense claim **in cash** recorded by mistake (no money handed over) | **Cancel cash payout** – the payout is booked back today, the claim is open again (with the four-eyes principle on, a second person). Not *Payout came back*: cash does not come back from the bank | *Finance → Expense claims → … → Cancel cash payout* ([Expense claims](expenses.md#a-cash-payout-recorded-by-mistake)) |
| An outgoing line of the statement that is no payment of this account (the wrong statement imported) | *Ignore* with a reason – it is booked off *Unclear payments* again; *Reset* undoes it | *Finance → Payments → Outgoing* ([Bank reconciliation](payments.md)) |
| An incoming payment of the wrong statement | *Ignore* – booked back from *Unclear payments* and removed (also REST/MCP); importing the statement again brings it back | *Finance → Payments* ([Invoices](invoices.md)) |
| A line of the bank statement matched with the wrong booking | *Reset* – the line is open again, its bookings stay | *Finance → Payments → Outgoing* ([Bank reconciliation](payments.md)) |
| A fixed asset disposed of by mistake | *Undo disposal* | *Finance → Bookings → Fixed assets* ([Fixed assets](../accounting/advanced.md)) |

**Why a counter-booking and not deleting:** a period that is closed, a report that was printed or an export the tax adviser
has must not change afterwards. The counter-booking is dated **today** (in an open period) when the original lies in a closed
period; the report of the closed period stays as it was, and the correction shows in the current one.

## 2. Money really flowed wrongly: the booking stays, the difference is open

When the bank shows the mistake, the money really left (or came in). The booking of what happened is **true** and stays; what
is wrong is that somebody has money that is not theirs. That is an open item until it comes back.

| What happened | In Kasmin |
|---|---|
| **More transferred than booked** (expense claim of 50.00, 80.00 transferred) | the line of the statement: *Book → more transferred than booked*: the payout, and the difference of 30.00 on **Other receivables** until it comes back ([below](#more-transferred-than-booked-the-difference-comes-back)) |
| A person paid too much on an invoice, or twice | the money becomes a **credit** of the person: used for the next invoice or paid back as a refund ([Invoices](invoices.md)) |
| **A payout of an expense claim came back** (wrong IBAN: −61.70 and a few days later +61.70 on the statement) | the payout did happen and stays confirmed by its line; **Payout came back** with the incoming payment of +61.70 books the payout back on the day the money came back and takes the incoming payment off *Unclear payments*; the claim is open again and is paid out anew ([Expense claims](expenses.md#a-payout-that-came-back)) |
| **Paid twice to a supplier** | the second line of the statement: *Book → on an account*, **Other receivables** – and the return on the same account when it comes ([below](#paid-twice-to-a-supplier-other-receivables)); or a credit note of the supplier for the next invoice |

### More transferred than booked: the difference comes back

*Finance → Payments → Outgoing*, the line of the statement that does not match (80.00 for a payout of 50.00): **Book → more
transferred than booked (the difference comes back)**:

1. *Bookings that are part of it*: the payout of 50.00 (the bookings near the day of the line are offered; without one, the whole
   line is the difference).
2. *Text*: what it was, e.g. *Kim: typo in the online banking*; filled in with the payee and the reference of the line.

Kasmin books the difference of 30.00 on the day of the line as *Other receivables / Bank* and matches the line with both bookings:
the bank account and the statement agree. When Kim sends the money back, the incoming payment waits on *Unclear payments*:
*Payments → Book on another account*, account *Other receivables*.

```text
                                   Bank      Other receivables   Expenses to pay back (Kim)
10 July  payout of the claim      −50.00                             0.00
11 July  statement: 80.00 out, the difference booked
                                  −30.00       30.00 owed back
20 July  Kim sends 30.00 back     +30.00        0.00
         ────────────────────────────────────────────────────────────────
         balance                  −50.00 = what the claim cost
```

If the money never comes back, book it off as for a supplier (below). Wrong bookings chosen: *Reverse* the booking of the difference –
the line is open again. Through REST and MCP: `POST /accounting/outgoing-payments/{id}/book` with `kind` `overpaid`, `bookings` and
`text` (`book_outgoing_payment`).

### Paid twice to a supplier: Other receivables

The chart of accounts has the system account **Other receivables** (an asset) for money others owe back that is no
invoice of Kasmin – a supplier paid twice, a deposit for a hall that comes back, an insurance payment that is due. Its name can be changed; it cannot be deleted.

Example: the invoice of the Hillside Lodge of 480.00 is paid by SEPA file on 3 March and – by mistake – a second time in online
banking on 4 March. The lodge pays the money back on 20 March.

1. *Finance → Payments → Outgoing*, the line of 4 March (−480.00, not matched): **Book → on an account**, account *Other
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
  number (*Cancelled: approval of the expense claim Kim Kale: Craft material (booking 41)*).
- **Closed periods** are never changed: a correction goes into an open period. If it must be in the closed one (e.g. before the
  audit), reopen the period with a reason ([Accounting](../accounting/closing.md#closing)).
- **An approved expense claim** cannot be taken back: an approval is booked as an expense. A wrong amount that was not paid out yet
  needs a booking of the difference by hand; one that was paid out is the case *more transferred than booked* above.
- **A payout confirmed by the bank statement** cannot be cancelled: the money left. Use the ways of section 2 – for a payout
  of an expense claim that came back from the bank, *Payout came back* with the incoming payment.
- When unsure which way fits, ask your tax adviser – and write the reason into the text of the booking: the audit reads it.
