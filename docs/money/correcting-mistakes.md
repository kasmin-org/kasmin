# Correcting mistakes

## What is it for?

Kasmin does not change or delete a booking. The books must show what happened, also a mistake and its correction. A mistake is
therefore fixed with a **second booking**: a reversal, a credit note or a booking of the difference. This page says which way fits
which mistake.

## When do I use it, when something else?

One question decides: **Did money really flow wrongly?**

- **No, only in Kasmin something is wrong** (a typo, a wrong person, entered twice): reverse and enter anew.
- **Yes, the bank statement shows it** (transferred too much or twice, to the wrong person): The booking is right and stays. The
  difference is open until the money is back.

## Example

Kim Example is to get 50.00 € for an expense claim but types 80.00 € in online banking. The statement shows 80.00 €. Kasmin has
booked 50.00 €, and the booking stays. You book the difference of 30.00 € on *Other receivables* until Kim transfers it back.

## How to

### Correct a mistake that exists only in Kasmin

| Mistake | Correction | Where |
|---|---|---|
| A typed booking has a wrong account, amount or cost centre | **Reverse**, then book anew | *Finance → Bookings* ([Booking](../accounting/bookings.md)) |
| In several bookings account or cost centre is wrong | **Change N** in the list; a **Reason** is required and stays at every booking | *Finance → Bookings* |
| An invoice has the wrong amount or the wrong paying person | **Cancel (credit note)**, then a new invoice | *Finance → Invoices* ([Invoices](invoices.md)) |
| A payment was assigned to the wrong invoice | assign it to the right one | *Finance → Payments → Incoming* ([Payments](payments.md)) |
| An expense claim was approved by mistake, not paid out yet | **Cancel approval** | *Finance → Expense claims* ([Expense claims](expenses.md)) |
| A cash payout was recorded but never handed over | **Cancel cash payout** | *Finance → Expense claims* |
| The bank did not carry out a payout or sent it back | **Payout came back** | *Finance → Expense claims* |
| The payment of a supplier invoice did not happen | **Reverse a payment** (no longer once the statement confirmed it) | *Finance → Bookings → Supplier invoices* ([Supplier invoices](organisations.md)) |
| An incoming or outgoing line comes from the wrong statement | **Ignore** with a reason | *Finance → Payments* |
| A line of the statement was matched with the wrong booking | **Reset**: the line is open again, the bookings stay | *Finance → Payments → Outgoing* |
| A fixed asset was disposed of by mistake | **Undo the disposal** | *Finance → Bookings → Fixed assets* ([Fixed assets](../accounting/advanced.md)) |

If the original lies in a closed period, Kasmin books the correction with today’s date into an open period. The closed report stays
as it was. If the correction must go into the closed period, reopen it with a reason ([Opening and closing](../accounting/closing.md)).

### More transferred than booked

1. *Finance → Payments → Outgoing*, the line that does not fit (80.00 for a payout of 50.00): **Book**.
2. At **What is it?** choose *more transferred than booked (the difference comes back)*.
3. At **Bookings that are part of it** choose the payout of 50.00. Write in the **Text of the booking** what it was.
4. Kasmin books the 30.00 on the day of the line on the account *Other receivables* and matches the line with both bookings.
5. When Kim transfers back, the incoming payment waits on *Unclear payments*: *Finance → Payments → Incoming*, **Book on another
   account**, account *Other receivables*.

### Paid a supplier twice

The same account fits if you paid an invoice twice. You book the second line of the statement (−480.00) under *Finance → Payments →
Outgoing* with **Book** and *a booking on an account* on *Other receivables*. When the supplier pays back, you book the incoming payment
under *Payments* with **Book on another account** on the same account. If the money never comes back, book it out with a reason
as *Other expenses*.

*Other receivables* is a system account for money that others must pay back and that is no invoice of Kasmin: a deposit, an insurance
benefit, a double payment. It can be renamed but not deleted.

### Use a credit instead of a double payment

If a person pays an invoice too much or twice, the rest becomes their **credit**. Use it for the next invoice or pay it back
([Payments](payments.md)).

## Typical mistakes

- **The payment to a supplier cannot be reversed.** The statement confirmed it, the money is gone. Reset the line first if the
  payment really did not happen.
- **The correction is in the wrong period.** It counts from today; if you want it earlier, reopen the period.
- **You look for a button to delete.** There is none: choose **Reverse**.
- **It is unclear which way fits.** Ask your tax adviser and write the reason into the text of the booking; the auditors read it.

## Related topics

- [Invoices](invoices.md)
- [Payments and bank reconciliation](payments.md)
- [Expense claims](expenses.md)
- [Organisations and supplier invoices](organisations.md)
- [Booking](../accounting/bookings.md)
