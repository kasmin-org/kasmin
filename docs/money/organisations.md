# Organisations and supplier invoices

## What is it for?

Not everybody who pays the club or sends it an invoice is a person: a firm books a performance, the municipality pays for the
children’s programme, the accommodation and the bus company send invoices. Kasmin keeps all of them in one **address book** of
organisations. An organisation can be a **customer** (it gets invoices from the club), a **supplier** (it sends the club invoices) or
both.

**Supplier invoices** are the invoices the club receives. Kasmin keeps the receipt and the due date, books the expense at once and
pays – in full, in parts or several at once with a SEPA file for online banking.

*Administrator*, *Board* and *Treasurer* can work with it; *Auditors* only look. The address book exists also without the accounting;
supplier invoices need it with a first period ([Accounting](../accounting/do-i-need-it.md)).

## When do I use it, when something else?

- **Somebody from the team paid themselves:** an [expense claim](expenses.md), the person gets the money.
- **The club writes an invoice to a firm or a municipality:** a single invoice to the organisation.
- **A family pays for an event:** [Invoices](invoices.md), not the address book. Invoice runs always go to people; if an organisation
  pays for several participants, it gets a single invoice.
- Organisations are no people: they have no portal and get no mailings.

## Example

Musikverein Musterdorf rents the hall of the *Gemeinde Hügeldorf* (a supplier) and plays at the town fair for it (a customer): one
entry in the address book. On 10 March the club writes it the invoice *Performance at the town fair* for 1,200.00 €. The municipality
transfers 1,250.00 € on 20 March; 1,200.00 € pay the invoice, 50.00 € become a credit that the club pays back on 25 March.

The club also gets the invoice 118/2027 of 3 March for 2,400.00 € from *Gasthof Zur Linde*, due on 2 April. It pays 1,000.00 € on 10 March
and the remaining 1,400.00 € on 28 March.

## How to

### Create an organisation

*Finance → Invoices → Suppliers & organisations → New organisation* (or with **+** next to the field in the form of an invoice):

| Field | Meaning |
|---|---|
| **Name** | unique; it is the first line on the invoice and the envelope |
| **Customer**, **Supplier** | at least one; Kasmin sets it itself when the organisation gets or sends an invoice |
| **Contact person**, **Address**, **E-mail** | go on the invoice (*Attn. Robin Clerk*); invoice, reminder and payment confirmation go there |
| **Invoices by post** | only with [letters by post](../communication/letters.md): the invoice goes into *Communication → To print* |
| **VAT number** | printed as *VAT number of the recipient* on invoices |
| **IBAN**, **BIC** | needed to pay a supplier with a SEPA file; stored encrypted and shown only masked |
| **Our customer number** | the club’s number at the supplier; it goes into the text of every transfer |
| **Note**, **Active** | switched off, the organisation is no longer offered for new things |

The list shows what each organisation **owes** and what is **owed to it**. Deleting works only while there are no invoices,
payments or bookings; otherwise switch it off. Kasmin does not calculate VAT.

### Write an invoice to an organisation

1. *Finance → Invoices → Single invoice*, **Invoice to** *an organisation*, choose the organisation.
2. Enter the lines, **Create draft**, check, **Issue and send** ([Invoices](invoices.md)).

Kasmin takes name, address and VAT number when the draft is written; a new address in the address book counts only for the next
invoice. The invoice goes to the e-mail address, otherwise into *To print*. Credit notes, reminders and payment confirmations go to
the same organisation. If it pays too much, the rest becomes its credit.

### Enter a supplier invoice

1. *Finance → Bookings → Supplier invoices → Enter supplier invoice*.
2. Choose the **Supplier** or create one with **+**. **Invoice no.** is the number of the supplier; Kasmin does not accept the same
   number of the same supplier a second time, so that nothing is paid twice.
3. **Invoice date**, **Due on** (preset to 14 days), **Amount**, **Account** (the expense, e.g. *Other expenses*), with cost centres
   the **Cost centre**, if wanted the **Event** and **What for**.
4. Attach the **Invoice (PDF or photo)**, up to 10 MB, and confirm the dialog.

Kasmin books the expense at once with the invoice date as a debt to the supplier. If something is used for several years (a tent, a
projector), choose a fixed-asset account and give the useful life ([Deposits and fixed assets](../accounting/advanced.md)). Afterwards
**Edit** changes only the due date and adds a missing receipt. Everything else you correct with **Cancel the rest** and a new entry.

### Pay supplier invoices

1. *Finance → Bookings → Supplier invoices*: **Pay** at an invoice, or tick several and **Pay selected**.
2. For a single invoice the **Amount** counts; a part is possible. For several Kasmin pays what is open of each.
3. **Paid from** (bank or cash account), **Paid on**, for a bank account the tick **Create a SEPA file**.
4. The confirmation names every supplier with the **whole IBAN**. Compare it with the invoice before you upload the file in online
   banking: that way a changed IBAN is noticed.

Kasmin makes one transfer per invoice with the invoice number in the text, so that the supplier finds every payment. Without the
tick Kasmin books only the payment; that is for direct debit, card or a transfer you type yourself. A payment counts as made as soon
as it is recorded; the bank statement confirms it later ([Payments and bank reconciliation](payments.md)).

### Reverse a payment or cancel the rest

- **Reverse a payment** for a payment that did not happen (the SEPA file stayed unused, the bank refused), with a **Reason**: the
  amount is open again. That no longer works once the bank statement has confirmed the payment.
- **Cancel the rest** for a credit note of the supplier, a cash discount or an invoice entered by mistake: Kasmin books back what is
  still open, and the invoice is settled. This is final; the number can be entered anew.

### See what is still to pay

The list *Supplier invoices* shows the open ones first, the earliest due date on top; overdue ones are red. *Finance → Reports* offers
**Open supplier invoices** (per supplier, with days overdue) and **Open items** (together with what people owe). Several due dates
you change together with **Change N**.

## Typical mistakes

- **The number is refused.** This supplier already has the invoice number: it is the same invoice.
- **The SEPA file cannot be made.** The supplier lacks an IBAN; Kasmin names which.
- **The organisation cannot be deleted.** It has invoices, payments or bookings: switch it off.
- **An invoice about several things.** An invoice has one account and one cost centre. Enter it as two invoices, the second with an
  addition in the number (`118/2027/2`).
- **The credit note comes after full payment.** Then the supplier owes money: book it by hand once it arrives
  ([Correcting mistakes](correcting-mistakes.md)).
- **Reminders for supplier invoices.** There are none; the number in the navigation and the report show what is due.

## Related topics

- [Invoices](invoices.md)
- [Payments and bank reconciliation](payments.md)
- [Expense claims](expenses.md)
- [Correcting mistakes](correcting-mistakes.md)
- [Deposits and fixed assets](../accounting/advanced.md)
