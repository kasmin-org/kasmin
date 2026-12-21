# Invoices

<a id="invoice-settings"></a>

## What is it for?

Kasmin writes invoices for events, membership fees and everything else somebody should pay the club. It sends them as a PDF with a
payment code (QR) for banking apps, reminds people of open amounts and cancels with a credit note. How payments are matched is
described in [Payments and bank reconciliation](payments.md).

*Administrator*, *Board* and *Treasurer* can work with it. *Auditors* see everything and change nothing. Families see their
invoices in the portal ([Portal: Invoices and payments](../portal/invoices.md)).

## When do I use it, when something else?

- **An event with a price:** the invoice run – one invoice per paying person and instalment.
- **A membership fee:** automations write it by themselves ([Memberships](../people/memberships.md)).
- **Everything else** – a songbook, a lost key, a performance for the municipality: a single invoice.
- **An invoice the club receives:** [Organisations and supplier invoices](organisations.md).
- **Somebody paid something for the club:** an [expense claim](expenses.md).

## Example

Ferienlager Waldwiese charges 340.00 € per child. The deposit is 100.00 €, the rest is paid later. From the second child of a family
on there is a sibling discount of 25.00 €. Mara Berger registers Jonas and Lena and gets two invoices:

| Invoice | Lines | Total |
|---|---|---|
| Deposit | Deposit Jonas 100.00 · Deposit Lena 100.00 | 200.00 |
| Remaining amount | Remaining amount Jonas 240.00 · Remaining amount Lena 240.00 · Sibling discount (2nd child) −25.00 | 455.00 |

## How to

### Set the invoice settings

1. *Finance → Settings → Invoices*, section *Bank account*: **IBAN**, **BIC** and **Bank**. Without an IBAN Kasmin prints no QR
   code.
2. Section *Invoices*:

   | Field | Meaning |
   |---|---|
   | **Number format** | `{number}` is the sequential number, `{year}` the year. `R{number}` gives R516, `{year}-{number}` gives 2027-1. With `{year}` every year starts at 1 again |
   | **Next number** | the number of the next invoice; after importing old invoices, the next free one |
   | **Payment term (days)** | days until the due date when the instalment has no date of its own |
   | **Reminder before due date (days)** | a friendly reminder this many days before (0 = none) |
   | **Reminders after … days** | reminders after the due date, separated by commas, e.g. `7,21` |

3. At the top the switch **Attach the paid invoice to the payment confirmation**.
4. Below you choose which template prints invoices, credit notes and reminders. What a template looks like is described in
   [Templates](../communication/templates.md).

Name, address, e-mail, website and footer of the invoice are under *Administration → Organisation*. There you also choose the
**Currency**: euro or Swiss franc, one for the whole installation. It can be changed until the first invoice, payment or booking
exists; nothing is ever converted. In francs, use the Swiss QR bill in the template. The transfer file then only works for
accounts in Switzerland and Liechtenstein and has not been tried with any bank yet: upload a small payment first.

### Set prices and instalments of an event

1. *Events → Events*, edit the event, tab **Roles and places**: the **Price** of each role.
2. Tab **Prices and instalments**: **Add instalment**. Every instalment has a name (unique in the event) and a **Kind**: *Fixed
   amount (e.g. deposit)*, *Remaining amount (price minus fixed instalments)* or *Membership fee* (the yearly fee of a membership
   type, never twice in one year). Then **Due on** or **Due after … days**, **Refundable** with **Refundable until … days before
   the start**, **Payment confirms the place** and **Apply discounts**.
3. **Add more functions** offers:
   - **Prices by age or registration date:** another price for younger people or early birds; the first line that fits counts.
   - **Sibling discount:** *Staggered* (the 2nd child gets the amount once, the 3rd twice, up to **No longer rising from child
     no.**) or *The same for all* (every child from the **Minimum number of children** on). The oldest child always pays the full
     price. Siblings are the participating children of the same legal guardian ([Children and their legal
     guardian](../people/families.md)); somebody who is 18 at the start of the event does not count.
   - **Member discount:** per role **Member discount (amount)** or **Member discount (%)**, not both. It applies when the person is
     a member on the day of the registration. Together with the sibling discount both apply.
   - **Membership for the duration of the event:** [Memberships](../people/memberships.md).
   - **Cancellation:** **Cancellation fee** and **Cancellation terms** (a text that families read before registering and before
     cancelling).

Every discount stands on the invoice as a line of its own below the line it belongs to. It is taken off only once per person: from
the first instalment with a tick at *Apply discounts*, and what does not fit there from the next one. If the deposit should stay
the same for everybody, remove the tick there.

### Write and send the invoices of an event

1. *Finance → Invoices → Invoice run*: choose the event and the instalment, **Create drafts**. Kasmin writes one draft per paying
   person for everybody who is registered or confirmed or has an offer of a place; the waitlist does not count. For a child its
   legal guardian pays, somebody who is 18 at the start pays themselves. An invoice is never split between several people.
2. Check the drafts. Delete a wrong one with **Delete draft**.
3. Tick the drafts and choose **Issue and send**. Every invoice gets its number and a payment reference (RF…) and goes out by mail
   with the PDF. Without an e-mail address Kasmin says “Not sent”: print the PDF. **Send again** sends an issued invoice once more.
4. If somebody registers later, another invoice run writes only for people who are on no invoice of this instalment. They go into a
   draft at once, into an issued invoice through the automation *Correct invoices*.

### Write a single invoice

1. *Finance → Invoices → Single invoice*: at **Invoice to** choose *a person* or *an organisation* (the organisation from the
   [address book](organisations.md), create a new one with **+**).
2. **Add line**: **Description** and **Amount**. With the accounting also the **Income account** (empty: *Other income*) and, with
   cost centres, the **Cost centre** (empty: the default cost centre).
3. **Create draft**, check, then **Issue and send**. You cannot change a draft: **Delete draft** and write it again.

### Extend a deadline

Open the open invoice and choose **Extend deadline** with the new date. A later date resets the reminders: they go out again from
the new date.

### Cancel an invoice

<a id="credit-notes"></a>

1. Open the invoice, **Cancel (credit note)**, enter a **Reason**.
2. For a membership fee Kasmin asks what happens to the fee: **invoice again** (the period is open again, the next fee run invoices
   it anew) or **waive the fee** (the period counts as paid, e.g. in a hardship case).

Kasmin writes a credit note with its own number that repeats the invoice line by line with the opposite sign. The invoice stays
with the status *Cancelled*. What was already paid becomes a credit of the paying person with a proposal to pay it back
([Payments](payments.md)). There are no partial credit notes: a correction cancels the whole invoice and writes a new one.

If an amount changes (a cancellation, another sibling, another price), Kasmin recalculates drafts at once. The automation *Correct
invoices* proposes a credit note and a new invoice for issued ones; payments already made move to the new invoice, and only the
difference is proposed as a refund.

If somebody cancels the registration, an instalment that is not refundable stays owed, even if its invoice is still a draft.
Refundable instalments drop out, the cancellation fee is added once. Kasmin then puts the invoices together anew.

### Know reminders

The automation *Payment reminders* runs daily and asks for approval first ([Automations](../administration/automations.md)). It
sends a friendly reminder before the due date and reminders after it, each once per invoice, with the days from the invoice
settings. Paid invoices get none. There are no fees for reminders. If the membership type has the function *End on non-payment* (off at first), Kasmin proposes ending the membership of whoever does not pay despite reminders ([Memberships](../people/memberships.md#ending-on-non-payment)).

## Typical mistakes

- **The invoice has no QR code.** The IBAN is missing in the invoice settings, or the template contains no payment code.
- **A child is missing in the invoice run.** It is on the waitlist or cancelled.
- **The sibling discount is missing.** *Use children and legal guardians* is off, or the children have different legal guardians.
- **The currency can no longer be changed.** There is already an invoice, payment or booking.
- **An invoice cannot be deleted.** Only drafts can be deleted; everything else is cancelled.

## Related topics

- [Payments and bank reconciliation](payments.md)
- [Organisations and supplier invoices](organisations.md)
- [Correcting mistakes](correcting-mistakes.md)
- [Templates of invoices and letters](../communication/templates.md)
- [Registration and waitlist](../events/registration.md)
