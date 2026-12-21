# Payments and bank reconciliation

<a id="payments"></a>

## What is it for?

Here lands the money that arrives on the club’s account, and here Kasmin checks what has left it. You upload the bank statement.
Kasmin matches **incoming** payments with invoices and brings **outgoing** payments together with the payouts it has already
booked – there the statement only confirms that the money is really gone.

*Administrator*, *Board* and *Treasurer* can work with it; *Auditors* see everything and change nothing. The outgoing payments need
the [accounting](../accounting/do-i-need-it.md) with a first period.

## When do I use it, when something else?

- **A single payment, in cash or by transfer:** **Record payment** at the invoice.
- **Many payments:** the bank import.
- **Money that pays no invoice** (a donation, a grant, interest): **Book on another account**.
- **Somebody paid too much:** a credit that you use or pay back.
- **Paying a supplier or an expense claim:** [Organisations and supplier invoices](organisations.md) and
  [Expense claims](expenses.md). The statement confirms them here afterwards.

## Example

Ferienlager Waldwiese imports the statement of 1 to 14 July 2027:

| Day | Amount | Reference | What Kasmin does |
|---|---|---|---|
| 3 July | +615.00 | 2027-12 Berger | matches the invoice 2027-12 (invoice number in the text) |
| 6 July | +120.00 | Thanks from the parish | leaves the payment unmatched; you book it on *Donations* |
| 2 July | −61.70 | Refund expenses, Kim Example | confirms the payout of 1 July, books nothing new |
| 5 July | −12.40 | Account fee June | finds no booking; you book it on *Bank fees* |

## How to

### Record a payment at an invoice

1. *Finance → Invoices*, open the open invoice, **Record payment**.
2. **Amount** (part payments are possible), **Paid on**, **Method** (*Bank transfer*, *Cash*, *Other*).

When the invoice is fully paid, the paying person gets a payment confirmation.

### Import a bank statement

1. *Finance → Payments → Incoming* (or *Outgoing*), **Bank import**. It is the same import.
2. Choose the CSV or Excel file (XLSX) of your bank. With more than one bank account choose the **Bank account**.
3. Under *Columns* give the number of the column for **Date**, **Amount**, **Reference** and, if present, **Name** and **IBAN**, and
   **Skip header rows**, **Delimiter** and **Date format**. Kasmin remembers them.
4. **Read file**. Rows with a positive amount are incoming, negative ones outgoing.

Kasmin recognises rows it already has and skips them; overlapping exports do no harm. The file is deleted afterwards. An amount
like `0.125` is ambiguous (a thousand or a third decimal place?): Kasmin does not import the row and names their number; record
them by hand.

A long statement does not always fit into the time limit of the server. Then Kasmin says how many rows are missing, and the bell
remembers it: upload **the same file again**, the import goes on where it stopped.

### Match incoming payments

*Finance → Payments → Incoming*. Kasmin sorts every payment by itself:

- **Matched automatically:** the reference names the payment reference (RF…) or the invoice number, and the amount is not higher than
  the open one. If a transfer names several invoices and the sum fits, Kasmin matches all of them.
- **Suggestion:** The reference names an invoice, but the amount is **higher** than the open one. Or: The amount is exactly that of
  an open invoice, and the name on the statement contains the **last name** (the last word of the name on the invoice) – but
  only if exactly **one** open invoice fits like that. Confirm with **Confirm
  suggestion**, or tick several and choose **Confirm suggestions**.
- **Not matched:** you choose in the row:
  - **Assign** to an invoice;
  - **Split** over several invoices (the rest stays unmatched);
  - **Book on another account** (with the accounting) for money that pays no invoice;
  - **Propose refund** if somebody paid twice or by mistake;
  - **Ignore** for a row that is no payment of this account at all (e.g. from the statement of another account).

If somebody pays more than is open, the rest becomes a credit of the paying person.

### Clear unclear payments

Once the accounting runs, Kasmin books every payment on the day the money came, even if nobody knows yet what it is for. Until it
is matched, it stands on the system account **Unclear payments**. So the bank in Kasmin always shows the balance of the statement,
and the account shows how much is still open. The box *Bank and cash accounts* on the page *Payments* names the open amount and
the number.

- **Assign** or **Confirm suggestion** takes the money from *Unclear payments* to the receivable of the paying person, on the day
  of the assignment.
- **Book on another account** takes it to the account you choose: an income or expense account (with cost centre), a liability or
  another own bank or cash account. The **Date** must not be before the payment day. Later the payment can still be assigned to an
  invoice; Kasmin then books it back from that account.
- **Ignore** removes the payment and books it back out of the bank.

Match everything before you close a period, so that the year ends with the right receivables and income.

### Pay back a credit

<a id="refunds"></a>

Whoever pays too much has a **credit**. You use it with **Use for an invoice** or pay it back: *Finance → Invoices → Refunds*, open
the proposed refund. Transfer the money at the bank and then choose **Paid back**, or leave the money with **Keep as credit**.
Kasmin never transfers money itself.

### Reconcile outgoing payments

<a id="outgoing"></a>

A payout counts as paid as soon as it is triggered in Kasmin: the SEPA file is downloaded, the payment code scanned or the cash
handed over. Kasmin books it at once; so nobody pays the same expense claim twice. The statement comes days later. Then Kasmin
matches the outgoing line with the booking and **confirms** it. Nothing is booked.

1. *Finance → Payments → Outgoing*, **Bank import**. The list shows the open lines first (filter **Status**: *not matched*,
   *suggestion*, *matched*, *ignored*).
2. Kasmin looks for bookings of the same bank account that lie 60 days before to 7 days after the line. It matches by itself if the
   reference names the mark of a Kasmin transfer (`KASMIN-…`), if IBAN and amount fit, if numbers of supplier invoices stand in the
   text or if the amount is the sum of a SEPA file that can only be one hit. If only the amount fits, Kasmin suggests a booking.
3. Decide in the row: **Confirm suggestion** (or tick several and **Confirm suggestions**), **Match with bookings** (one or more
   bookings by hand), **Ignore** with a reason or **Reset** if the match was wrong. **Match again** at the top applies the rules once
   more.
4. Lines without a booking – bank fees, a direct debit, a transfer typed only in online banking – you book with **Book**: *What is
   it?* offers *a booking on an account*, *the payment of a supplier invoice*, *the payout of expense claims*, *a refund paid back* and
   *more transferred than booked*. It is booked with the day of the line.

Until an outgoing line is matched or booked, it stands on *Unclear payments*, so that the bank in Kasmin fits the statement.

### Check what is not on the statement

**Not on the statement** (at the top) shows payouts and bookings that took money from a bank account without a line confirming
them. Mostly the transfer is still on its way. If it has stood there for long, perhaps the SEPA file was never uploaded: upload it,
or reverse the payment ([Correcting mistakes](correcting-mistakes.md)). The list is for bank accounts only; a cash box has no
statement.

## Typical mistakes

- **A line stays unmatched.** The reference names neither payment reference nor invoice number. Match it by hand.
- **Rows of another account were imported.** Choose the right **Bank account** at the import; *ignore* the wrong rows.
- **The same file is not accepted.** With other columns Kasmin does not accept an already imported file a second time, otherwise
  the payments would come in twice.
- **Rows are missing after the import.** The message says how many: import the same file again.
- **The year is closed but payments are unclear.** Match them before closing.
- **Two transfers for one payment.** A booking confirms only one line: for a supplier invoice record two part payments.

## Related topics

- [Invoices](invoices.md)
- [Expense claims](expenses.md)
- [Organisations and supplier invoices](organisations.md)
- [Correcting mistakes](correcting-mistakes.md)
- [Booking](../accounting/bookings.md)
