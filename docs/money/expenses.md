# Expense claims

## What is it for?

Somebody from the team pays for the club – craft material, train tickets, the shopping for the camp – and gets the money back.
Kasmin takes the receipt (a photo or a PDF), the treasurer approves it, Kasmin pays out by transfer or in cash and books every
step. Whoever waives the refund donates.

In the portal every person who has a role or has already submitted claims submits their claims – as long as *Use expense claims* is on. They see only their own ([Portal: Expenses](../portal/expenses.md)).
The administration works under *Finance → Expense claims*: *Administrator*, *Board* and *Treasurer*; *Auditors* only look.

**Switch it on first:** *Finance → Settings → Accounting*, the switch **Use expense claims**. For that the accounting must run with a
first period ([Accounting](../accounting/do-i-need-it.md)).

## When do I use it, when something else?

- **A person paid something and wants the money back:** an expense claim.
- **A firm sends the club an invoice:** a supplier invoice ([Organisations and supplier invoices](organisations.md)).
- **The team needs money before the camp for the shopping:** a cash box of its own (below).
- **Mileage or a fixed rate:** an ordinary expense claim. Write in the field *What for?* how the amount comes about.

## Example

At Ferienlager Waldwiese Kim Example buys craft material for 61.70 €. Robin Example pays 18.30 € postage and waives the refund. The
kitchen gets 300.00 € in a cash box of its own.

| Step | Debit | Credit | Amount |
|---|---|---|---|
| Kim’s claim approved | Material (Ferienlager) | Expenses to pay back (Kim) | 61.70 |
| Paid out with a SEPA file | Expenses to pay back (Kim) | Bank | 61.70 |
| Robin’s claim approved | Postage (Ferienlager) | Expenses to pay back (Robin) | 18.30 |
| Robin waives | Expenses to pay back (Robin) | Donations (Ferienlager) | 18.30 |
| Money for the kitchen | Cash box kitchen | Cash | 300.00 |

After that *Expenses to pay back* are 0.00 again.

## How to

### Submit a claim in the portal

1. In the portal open **Expenses**.
2. Fill in **Date of the receipt**, **Amount** and **What for?**; if it belongs to an event, choose the **Event**.
3. Upload the **Receipt** (photo or PDF, up to 10 MB). If there is none, e.g. for mileage, tick *There is no receipt*.
4. Whoever wants nothing back ticks *I waive the refund – the amount is a donation.*
5. **Submit expense claim**. The **IBAN for refunds** the person enters once.

### Enter a claim centrally

*Finance → Expense claims → Enter expense claim* for somebody who does not use the portal: **Person**, **Date**, **Amount**,
**Purpose**, **Expense account**, **Event**, **Cost centre**, if wanted the receipt and the IBAN. After that everything runs as in
the portal; the list marks it with *entered centrally*.

### Approve or reject a claim

1. *Finance → Expense claims*: the list shows first what is open; the filter **Status** shows the rest. **Receipt** opens the photo.
2. **Approve**: check **Expense account**, **Cost centre** and **Booked on**. The suggested day is the date of the receipt, or today
   if its period is closed. If the claim belongs to an event, Kasmin suggests the cost centre of its series, otherwise the default
   cost centre.
3. Or **Reject** with a **Reason**; it goes to the person by mail. At approval and at payout the person also gets a mail.

You change several undecided claims together: tick them and choose **Change N** (account, cost centre or event).

An approved claim that is not paid out yet you take back with **Cancel approval**, e.g. for a wrong account: Kasmin books the expense
back today, the claim is submitted again, and the person gets a short mail.

### Switch on approval by a second person

With this setting nobody approves a claim they entered themselves or that is their own.

1. *Finance → Settings → Accounting*, section *Expense claims*: switch on **Approval by a second person**.
2. That works only while at least two people can approve: *Administrator*, *Board*, *Treasurer* or a role of your own with *Finance –
   Edit*. The switch shows who that is.

If a person drops out later (a role expires, a login is locked), the setting stays on, and the administration gets a system message.
Give a second person the right then, or switch the setting off. Example: Toni (*Treasurer*) and Ada (*Administrator*) can approve.
Ada approves Toni’s claims, Toni approves Ada’s.

### Pay out claims

1. *Finance → Expense claims*: an approved claim with **Pay out**, or tick several and **Pay out selected**.
2. Choose **How**:

   | How | Account and day | What Kasmin does |
   |---|---|---|
   | **Create a SEPA file** | a bank account, up to a month ahead | books and downloads the file you upload in online banking |
   | **Already transferred (online banking)** | a bank account, today at most | books, without a file |
   | **Paid in cash** | a cash account, today at most | books from the cash box |

3. Choose **Paid from** and **Paid on**.

The SEPA file holds one transfer per person with the sum of their claims. Every person needs an IBAN for refunds; Kasmin names who
lacks it. Instead of the file, **Payment code** can show a QR code that you scan with the banking app; afterwards choose **Pay out**.
A payout counts as paid as soon as it is triggered; the bank statement confirms it later ([Payments and bank
reconciliation](payments.md)).

The IBAN is copied into the claim at the payout. Kasmin deletes this copy as soon as the statement confirms the payout, at the
latest after the period you set under *Finance → Settings → Accounting*, section *Retention of receipts and IBAN copies* (60 days
by default). There you also set how long receipt files are kept.

### Waive the refund

Choose **Waived (donation)** at an approved claim. Kasmin books the amount as a donation in the same cost centre as the expense. The
person can also **Waive the refund (donation)** in the portal.

### Take a payout back

- **The bank sent it back** (wrong IBAN, account closed): in the row **Payout came back**, with a reason and, if the statement shows
  the money, the incoming payment under **Money that came back (incoming payment)**. The claim is approved again, the person gets a
  mail; correct the IBAN first. With a transfer for several claims of one person they all come back together.
- **Cash was never handed over:** **Cancel cash payout**. With approval by a second person a person other than the one the claim is
  for, and other than the one who recorded the payout, does it.

If a claim was paid out twice, the way is in [Correcting mistakes](correcting-mistakes.md).

### Give money in advance into a cash box of its own

1. *Finance → Chart of accounts → Create account*: e.g. *Cash box kitchen* with **Money account** *Cash*.
2. *Finance → Bookings → Record a booking → Income or expense*, **Between own money accounts**: from the bank into the *Cash box
   kitchen*.
3. Book every receipt from this cash box, with the photo and the cost centre of the camp.
4. Book the rest back to the bank. If something is missing, book the difference with a reason on *Other expenses*.

Example with 300.00 €: food 184.50, bus tickets 43.00; 72.50 come back. At the end of the year money in the cash box counts as money
of the club; expenses are only the receipts.

## Typical mistakes

- **Kasmin refuses the approval.** With approval by a second person nobody approves a claim they entered themselves or that is their own.
- **The payout is refused.** The day lacks an open period, or the person lacks an IBAN.
- **The switch *Approval by a second person* cannot be switched on.** Not yet two people can approve.
- **The person gets no mail.** They have no e-mail address.
- **The statement does not show the payout.** See [Payments and bank reconciliation](payments.md): *Not on the statement*.

## Related topics

- [Payments and bank reconciliation](payments.md)
- [Correcting mistakes](correcting-mistakes.md)
- [Portal: Expenses](../portal/expenses.md)
- [Booking](../accounting/bookings.md)
- [Chart of accounts, cost centres and funds](../accounting/chart-of-accounts.md)
