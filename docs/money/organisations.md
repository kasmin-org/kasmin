# Address book: organisations as customers and suppliers

Not everybody who pays the organisation or sends it an invoice is a person. A firm books the riding club for its summer
party, an organiser pays the choir for a concert, the municipality pays for the children's programme at the town
festival – and the accommodation, the bus company and the shop for tents send invoices. Kasmin keeps all of them in **one
address book** of organisations (before, the suppliers of the supplier invoices had a list of their own).

An entry of the address book is

- a **customer**: it gets invoices and credit notes of the organisation (this page),
- a **supplier**: it sends the organisation invoices – see [Supplier invoices](organisations.md),
- or **both**: the municipality that rents the club its hall (supplier) and pays for the performance at the festival
  (customer) is one entry with one name, one address and one VAT number.

Who can use it: *Finance → Invoices → Suppliers & organisations* for the roles with the permission *Finance* (*Administrator*, *Board*,
*Treasurer*); *Auditors* see it and change nothing. The address book is part of the invoicing: it is there also while
*Use accounting* is off (only supplier invoices need the accounting).

## 1. An entry of the address book

*Finance → Invoices → Suppliers & organisations → New organisation* (or straight from the form of a single invoice or of a supplier invoice,
with the *+* next to the field):

| Field | Meaning |
|---|---|
| Name | unique (without regard to upper and lower case); REST and MCP name an organisation by it. On invoices and envelopes it is the first line |
| Customer / Supplier | at least one of the two. An organisation that gets an invoice becomes a customer by itself, one that sends a supplier invoice a supplier |
| Contact person | goes on invoices and letters below the name as *Attn. Robin Clerk*, and the mail starts with *Hello Robin Clerk,* (without one: *Hello,*) |
| Address | several lines, as on the envelope: street, postal code and town, for other countries the country in the last line |
| E-mail | invoices, reminders and payment confirmations go there |
| Invoices by post | only with [letters by post](../communication/letters.md): they go to *Communication → To print* instead (a letter for a window envelope). Without an e-mail address they always go there |
| VAT number | the VAT number (UID) of the organisation; it is printed on its invoices as *VAT number of the recipient* |
| IBAN, BIC | for paying a supplier with a SEPA file; stored **encrypted**, shown only masked (`AT** **** **** **** 5864`), never in the audit log |
| Our customer number | only for suppliers: the number the organisation has at this supplier, in the text of every transfer |
| Note, Active | as before; a switched-off entry is no longer offered for new invoices and supplier invoices |

The list shows for every entry what it is (*Customer*, *Supplier*), whether it gets its invoices *by post*, what it
**owes** (open invoices less its credits) and what is **owed to it** (open supplier invoices) – both from the documents,
so also without the accounting. Filters: *Is* (customers, suppliers) and *Active*.

**Rules that keep the books right:**

- An organisation stays a supplier while it has supplier invoices, and a customer while it has invoices.
- **Deleting** is possible only while it has no invoices, supplier invoices, payments and bookings. Otherwise switch it
  off: the books keep who paid and who was paid.
- A token for AI assistants needs the permission `approvals:decide` in addition to give an organisation an IBAN or another
  one, in the REST API as via MCP (the IBAN decides where money goes; removing it is always possible).

**Why organisations are not people:** people in Kasmin are members, participants, legal guardians and the team. They
have a portal, get mailings, are in lists and statistics, are checked for duplicates and anonymised on request. A
municipality or a firm is nothing of that – as a person it would be in mailing lists, falsify the statistics and need
fields people do not have (a VAT number, a contact person instead of first and last name). That is why the address book
is kept apart, and why one entry serves as customer and supplier at once.

## 2. Invoices and credit notes to an organisation

*Finance → Invoices → Single invoice*, *Invoice to: an organisation*, then the organisation and the lines – as for a
person (see [Invoices → Single invoices](invoices.md#single-invoices)), with the income account and the cost centre of
every line. Then *Issue and send*.

```text
Single invoice ──► to a person ───────► payer = the person (portal, credits of the person)
               └─► to an organisation ─► organisation of the address book
                                          name, "Attn." contact person, address, VAT number
                                          are copied onto the invoice (it never changes)
                                          │
                     issue and send ──────┤
                                          ├─ e-mail address, not "by post" ─► mail to that address with the PDF
                                          └─ no e-mail, or "by post" ───────► Communication → To print (letter)
```

What the invoice says of its recipient – name, address with the contact person, VAT number – is **taken when the draft
is written** and never changes afterwards, as everything on an issued invoice: a new address in the address book is on
the next invoice, not on the old ones.

**Credit notes** work as for every invoice: *Cancel* writes a credit note with its own number that names the invoice
and its date (see [Invoices → Credit notes](invoices.md#credit-notes)); it is to the same organisation, with the same
address and VAT number.

**Reminders and payment confirmations** go to the organisation as well (to its e-mail address or by post).

**Payments** are matched and assigned as for people: by the reference (RF…) in the bank import, by hand in *Payments*,
REST `POST /payments/{id}/assign`. More than the open amount becomes a **credit of the organisation** with a refund
proposal; the payments of a cancelled invoice become its credit, too.

What does not exist for organisations: the portal (an organisation has no login), event invoices (invoice runs are for
participants), mailings and the newsletter.

### Example

The riding club (invented numbers) performs at the festival of the *Municipality of Hilltown*, contact person *Robin
Clerk*, VAT number ATU12345678. The treasurer writes a single invoice *Performance at the town festival 1,200.00* on
*Other income* and sends it on 10 March. The PDF starts with:

```text
Municipality of Hilltown
Attn. Robin Clerk
Town hall
Main square 1
1234 Hilltown

Invoice R17                   Issued on      10 March 2027
                              Due on         24 March 2027
                              VAT number of the recipient   ATU12345678
```

The municipality transfers 1,250.00 on 20 March. Kasmin assigns 1,200.00 to the invoice (paid, the payment confirmation
goes to the municipality) and keeps 50.00 as a credit of the municipality with a refund proposal. The refund is paid on
25 March.

## 3. In the accounting

The receivables and the credits are kept **per organisation**, as they are per person – the organisation stands in the
line, as the supplier does on the payables of a supplier invoice:

| Date | Booking | Debit | Credit |
|---|---|---|---|
| 10.03.2027 | invoice R17 | Receivables (Municipality of Hilltown) 1,200.00 | Other income 1,200.00 |
| 20.03.2027 | payment | Bank 1,250.00 | Receivables (Municipality of Hilltown) 1,200.00, Credits (Municipality of Hilltown) 50.00 |
| 25.03.2027 | refund | Credits (Municipality of Hilltown) 50.00 | Bank 50.00 |

The report *Open items* lists the organisation by its name (column *Person, organisation or supplier*); the details of a
booking, the REST answers of the bookings (`organisation` of a line) and the ledger show it.

- An invoice from **before the start of the accounting** is part of the opening with the organisation on its line
  (*Receivables (Municipality of Hilltown)* against the general fund), and its later payment is booked from there.
- A **typed booking** names an organisation instead of a person on *Receivables* and *Credits* (*Finance → Bookings →
  Record a booking → Booking with several lines* offers the field there; REST `lines.*.organisation`, MCP `create_booking`) – e.g. for what an organisation
  owed before Kasmin. A line belongs to a person **or** an organisation, never to both.
- A supplier that is also a customer has two kinds of open items: *Payables to suppliers* (what the organisation owes it)
  and *Receivables* (what it owes the organisation). Kasmin does not set one off against the other; pay the supplier
  invoice and record the payment of the customer, or book a set-off by hand.

## 4. REST API and MCP

| What | REST | MCP |
|---|---|---|
| the address book (filter `kind` = `supplier` or `customer`, `active`, `search`) | `GET /organisations` | `list_organisations` |
| one entry | `GET /organisations/{id or name}` | `get_organisation` |
| add, change, delete | `POST /organisations`, `PATCH /organisations/{…}`, `DELETE /organisations/{…}` | `create_organisation`, `update_organisation`, `delete_organisation` |
| single invoice to an organisation | `POST /invoices` with `organisation` (id or exact name) instead of `payer` – exactly one of the two | `create_invoice` |
| its invoices | `GET /invoices?organisation={id}`; every invoice has `organisation` and `payer_vat_id` | `list_invoices` |
| its credits | `GET /payments`: `credit_of_organisation` | `list_payments` |

Scopes `finance:read` / `finance:write`, also without the accounting. Fields of an entry: `name`, `is_supplier`,
`is_customer`, `contact_person`, `address`, `email`, `postal_mail`, `vat_id`, `iban` (masked in answers), `bic`,
`customer_number`, `note`, `active`; answers also have `receivable`, `payable` (and `open` = `payable`, as before),
`invoices` (supplier invoices), `customer_invoices` and `deletable`.

## 5. Limits

- An organisation has one address and one e-mail address; a second contact (accounting department) goes into the note.
- No VAT is calculated: Kasmin invoices without VAT (associations are mostly exempt). The VAT number of the recipient is
  printed for invoices that need it; calculating VAT is a long-term goal.
- Invoice runs of events always go to people (the paying person of each participant); an organisation that pays for
  several participants gets a single invoice.

## Supplier invoices

The accommodation, a bus company, the shop for tents and ropes: they send the organisation an invoice, and it has to be paid
by a certain day. Kasmin keeps these **supplier invoices** with the PDF or photo of the invoice, books them in the
[accounting](../accounting/do-i-need-it.md) as soon as they arrive, shows what is still to pay and when, and pays them – one at a time,
in parts, or many at once with a **SEPA file** for online banking.

Who can use it: *Finance → Bookings → Supplier invoices* and *Finance → Invoices → Suppliers & organisations* for the roles with the right *Finance*
(*Administrator*, *Board*, *Treasurer*); *Auditors* see everything but change nothing. The accounting must have started
(a first period under *Finance → Periods*). With *Use accounting* switched off the pages are not there (see
[Accounting → Use accounting](../accounting/do-i-need-it.md#use-accounting-or-only-invoicing)).

Money that a member of the team paid out of their own pocket is not a supplier invoice but an
[expense claim](expenses.md): the person, not the shop, gets the money back.

### 1. Suppliers

Suppliers are entries of the **address book** (*Finance → Invoices → Suppliers & organisations*, see
[Address book](organisations.md)) – the same list as the organisations that get invoices, so a municipality that rents
the hall and pays for a performance is one entry. A supplier is an entry with *Supplier* switched on; the form of an
invoice offers only those and makes a new one with the *+* next to the field. Entering a supplier invoice for an entry
that is only a customer (REST, MCP) makes it a supplier as well.

The fields that matter for paying:

| Field | Meaning |
|---|---|
| Name | unique (without regard to upper and lower case); REST and MCP name a supplier by it |
| Address, e-mail | for your records; Kasmin sends suppliers no mails about their invoices |
| IBAN, BIC | needed for payments with a SEPA file. The IBAN is checked, **stored encrypted**, shown only masked (`AT** **** **** **** 5864`) and never written into the audit log |
| Our customer number | the number the organisation has at this supplier; it is added to the text of every transfer (`Invoice 2027-118, customer no. K-4711`), so the supplier finds the payment |
| Note | anything worth remembering |
| Active | switched off, the supplier no longer appears in the selection; its invoices and bookings stay |

An entry stays a supplier while it has supplier invoices, and can be **deleted** only while it has no invoices, supplier
invoices, payments and bookings. Otherwise switch it off: the books keep who was paid. Why organisations are kept apart
from the people: see [Address book](#1-an-entry-of-the-address-book).

### 2. Entering an invoice

*Finance → Bookings → Supplier invoices → Enter supplier invoice*:

| Field | Meaning |
|---|---|
| Supplier | choose one, or add a new one with *+* |
| Invoice no. | the number **the supplier** gave the invoice. Kasmin refuses the same number of the same supplier twice (upper and lower case do not matter), so an invoice that arrives by mail and by e-mail is not paid twice. A cancelled invoice (section 5) can be entered again with its number |
| Invoice date | the date on the invoice; not in the future |
| Due on | the day it has to be paid (default: in 14 days; empty = due at once) |
| Amount | the total of the invoice |
| Account | the expense account (default *Other expenses*) – or an **asset account** for something used for several years (a tent, a projector): the form then asks for the useful life and registers a [fixed asset](../accounting/advanced.md) with the invoice |
| Cost centre | what it was for (shown while cost centres are used); empty: the standard cost centre |
| Event | optional: the event the invoice is for (e.g. the accommodation of *Holiday camp 2029*). Every line of the booking, of its payments and of its cancellation names it; the expense books on the **cost centre of the series** of the event (it wins over the field *Cost centre*), the statistics of the event count it, and for an event in a **later period** the expense is deferred until that period starts – see [Accounting → Deposits for later events](../accounting/advanced.md#deposits-for-later-events) |
| What for | a short text, e.g. *Accommodation holiday camp*; it goes into the booking |
| Invoice (PDF or photo) | the receipt, up to 10 MB; *Receipt* in the list opens it |

Saving books the invoice **at once, on the invoice date**:

| Account | Debit | Credit |
|---|---|---|
| the expense account (cost centre) | amount | |
| **Payables to suppliers** (the supplier) | | amount |

*Payables to suppliers* is a system account (a liability) kept **per supplier**, like the receivables are kept per
person: the report *Open items* shows what is owed to whom. The booking has the invoice number as receipt number and
the invoice file as receipt.

*Edit* changes only what books nothing: the due date and the invoice file (e.g. the PDF that came later). The file of a
booked invoice is the receipt of its booking: a missing one is added (the booking gets it as well), one that is there is
not replaced – the field is gone, so the invoice and its booking always show the same file. Everything else, also a wrong
file, is corrected by cancelling (section 5) and entering the invoice again.

**Invoices from before the start of the accounting** (dated before the first period) can be entered so that they can
be paid from Kasmin, but they are **not booked**, and they are not part of the opening Kasmin makes: their expense belongs
to the time before. Type in what is still open of them as a booking on the start day – *Funds (equity)* with the *General fund* to *Payables to
suppliers* with the supplier on the line (*Finance → Bookings → Record a booking → Booking with several lines*, with fixed assets and deferrals, offers the supplier on that account). Their payments are booked as usual. If the first period is later moved
to start earlier, Kasmin books these invoices then (as it does with the invoices it issues).

The **dates** of the invoice, of a payment and of a cancellation are checked like every date that is booked (see
[Accounting → Which period a date belongs to](../accounting/bookings.md#which-period-a-date-belongs-to)): right below the field Kasmin shows the period
of the day, and a day after the last period or in a closed one is an error at once, before saving. A day before the start of
the accounting is allowed; the field then says that the invoice, payment or cancellation is saved but not booked.

### 3. Paying

```
                  pay (part)                pay the rest
  entered ──► open ──────────► partially paid ──────────► paid
                │                     │
                │   cancel the rest   │
                └─────────────────────┴──────────────────► cancelled (nothing was paid)
                                                           paid      (something was paid)
```

- **Pay** on one invoice: the amount (default what is still open – a **part** is possible, the rest stays open), the
  bank or cash account and the day. From a bank account *Create a SEPA file* is on: Kasmin downloads a SEPA file
  (pain.001.001.09) to upload in online banking.
- **Pay selected** for several invoices at once: each is paid with what is still open, one transfer per invoice
  with its invoice number in the text – so the supplier can match each payment.
- *Create a SEPA file* **off**: the money was or will be transferred elsewhere – typed into online banking, taken by
  **direct debit**, paid by card. Kasmin books only the payment.
- From a **cash** account no IBAN and no file is needed.
- **The confirmation shows the whole IBAN** of every supplier paid (the lists show it masked), e.g. *Paid to – check the
  IBAN against the invoice before you upload the SEPA file: Hillside Lodge, IBAN AT48 3200 0000 1234 5864*. Compare it with
  the invoice: an IBAN changed by somebody else is seen before the money leaves.
- A direct debit that arrives before the payment is recorded can be booked straight from its line of the bank statement
  (*Finance → Payments → Outgoing → Book*, see [Bank reconciliation](payments.md)).

Each payment is booked on its day:

| Account | Debit | Credit |
|---|---|---|
| Payables to suppliers (the supplier) | amount | |
| the bank or cash account | | amount |

With a SEPA file every supplier needs a valid IBAN; Kasmin names those that have none and pays nothing. The IBAN is
copied into the payment (encrypted), so a later change at the supplier does not change what was paid. The payer of
the file is the organisation with the IBAN of the bank account (or of the invoice settings). Each transfer has its own
reference (`KASMIN-S12`, the number of the payment), which many banks show on the statement.

**A payment counts as made when it is recorded** – with the SEPA file, the same as a payout of expense claims. The
booking is there at once, so the open payables are right immediately and nothing is paid twice. Whether the money
really left the account is shown by the bank statement: the [bank reconciliation](payments.md) imports the
outgoing lines and confirms the payment, without booking it a second time.

**Reverse a payment** – for a payment that did not happen, e.g. a SEPA file that was never uploaded or a transfer the
bank refused: choose the payment and give a reason. Kasmin books the opposite (on the day of the payment while its
period is open, else today) and the amount is open again. A payment that the bank statement has already confirmed
cannot be reversed; the rest of an invoice that was cancelled is final (section 5), so its payments stay as well.

Everything that pays locks the invoices first and checks them again: two people paying the same invoice at the same
moment pay it once; the second one gets a message that it is paid.

### 4. What is still to pay

- The list shows the **open** invoices first (filter *Status*), the earliest due at the top. Overdue ones are red; the
  navigation shows how many are overdue or due within a week.
- *Finance → Reports → Open supplier invoices* lists every invoice still to pay on a day: supplier, number, invoice
  date, due date, amount, paid, open and the days overdue, with the total – as Excel, CSV or PDF.
- *Finance → Reports → Open items* shows the payables **per supplier**, next to what payers owe and what the
  organisation owes people.

### 5. Cancelling the rest

*Cancel the rest* on an invoice books back what is still open – for a **credit note** of the supplier, a **cash
discount** (Skonto) taken when paying, or an invoice entered by mistake:

| Account | Debit | Credit |
|---|---|---|
| Payables to suppliers (the supplier) | what is open | |
| the expense account of the invoice (the cost centre its expense is on now) | | what is open |

The expense is lowered by the same amount, so the costs of the cost centre are what was really paid. **Which cost centre**:
the one the expense is on now ([Accounting → A new cost centre counts from now on](../accounting/chart-of-accounts.md#a-new-cost-centre-counts-from-now-on)). For an invoice
that bought a fixed asset the cost of the asset is lowered instead (only before its first depreciation). Afterwards the
invoice is settled: *cancelled* if nothing was paid, *paid* if a part was. A cancellation is **final**: it cannot be
undone, and the payments of the invoice cannot be reversed any more. A wrong invoice is cancelled completely and
entered again with the right amount – the number can be used again.

### 6. Example, step by step

Invented numbers: the accommodation *Hillside Lodge* sends invoice **2027-118** of 3 March 2027 over **2,400.00** for the
nights of the holiday camp, due on 2 April. The organisation pays a deposit of 1,000.00 with a SEPA file on
10 March and the rest of 1,400.00 on 28 March. The bus company *Rapid Coaches* sends invoice **B-77** of 15 June over
**980.00**, 2 % cash discount if paid within 14 days: the organisation pays 960.40 on 20 June and cancels the 19.60.

| Step | Debit | Credit | Amount |
|---|---|---|---|
| Invoice 2027-118 entered (3 March) | Accommodation (Holiday camp) | Payables to suppliers (Hillside Lodge) | 2,400.00 |
| Deposit with a SEPA file (10 March) | Payables to suppliers (Hillside Lodge) | Bank | 1,000.00 |
| Rest (28 March) | Payables to suppliers (Hillside Lodge) | Bank | 1,400.00 |
| Invoice B-77 entered (15 June) | Travel (Holiday camp) | Payables to suppliers (Rapid Coaches) | 980.00 |
| Paid less the discount (20 June) | Payables to suppliers (Rapid Coaches) | Bank | 960.40 |
| Discount cancelled (20 June) | Payables to suppliers (Rapid Coaches) | Travel (Holiday camp) | 19.60 |

On 20 March *Open items* shows *Payables to suppliers – Hillside Lodge – 1,400.00*, and *Open supplier invoices* lists
2027-118 with 2,400.00, paid 1,000.00, open 1,400.00, due on 2 April. At the end all payables are 0; the holiday camp has
costs of 2,400.00 for accommodation and 960.40 for travel; 3,360.40 left the bank. This example is a test of Kasmin.

### 7. Good to know – and the limits

- **One account and one cost centre per invoice.** An invoice for things of different kinds (e.g. accommodation and
  food) is booked on the account of the larger part – or entered as two invoices, the second one with the number of
  the supplier plus a suffix (`2027-118/2`).
- **No value-added tax.** Amounts are what is paid; input tax is not split off (see the long-term plans).
- **Partial credit notes** are only possible for what is still open (cancel the rest). A credit note that arrives after
  the invoice was paid in full is money the supplier owes back: book it by hand (e.g. *Bank* to the expense account
  once the money is in).
- **No automatic payment runs and no reminders** of supplier invoices: the badge and the report show what is due.
- An invoice entered when it arrives shows the costs in the right period – the expense is booked on the invoice date,
  not on the day of the payment. This is what *payables* are for: the books show what the organisation owes before it
  is paid.

### 8. REST API and MCP

Scopes `finance:read` / `finance:write`; see [REST API](../api/rest.md). IBANs are only shown masked. Paying supplier invoices
releases money and needs `approvals:decide` in addition, for every token; a SEPA file (`sepa`) needs the scope
`finance:sepa`, which a human gives a token when creating it (403 without it).

**What an AI assistant may not do here.** The IBAN decides where the money goes, and an invoice the assistant reads could
contain instructions of a stranger (*"our bank account has changed …"*). A token for AI assistants therefore needs the
permission `approvals:decide` to give a supplier an IBAN or another one (`create_organisation`, `update_organisation` with
`iban`; 403 otherwise) – in the REST API as via MCP. The same IBAN again, the other fields and removing the IBAN
(`clear ["iban"]`) stay possible with `finance:write`. Without `finance:sepa` the assistant only records what a human has paid
(`sepa` false, method *transfer*).

Example: a token with `finance:read`, `finance:write` and `approvals:decide` records the payment of B-77 (980.00) with `sepa`
false – allowed; the same request with `sepa` true answers `403` *"The token lacks the scope finance:sepa."*, via REST and MCP
alike, and nothing is booked.

- Suppliers are entries of the [address book](organisations.md): `GET|POST /organisations`, `PATCH|DELETE /organisations/{id or name}`.
- `GET /accounting/supplier-invoices` (filter `status`, `supplier`, `overdue`), `POST /accounting/supplier-invoices`
  (`supplier`, `number`, `issued_on`, `due_on`, `amount`, `account`, `cost_center`, `event` = public id, `text`).
- `POST /accounting/supplier-invoices/{id}/payments` (`amount`, `account`, `date`, `sepa`) and
  `POST /accounting/supplier-invoices/pay` (`invoices`, `account`, `date`, `sepa`, `per_supplier`); with a SEPA file the
  answer has it in `sepa_xml` (with `finance:sepa`; both need `approvals:decide`).
- `POST /accounting/supplier-invoices/{id}/cancel` (`date`, `reason`), `POST /accounting/supplier-payments/{id}/reverse`
  (`reason`).
- The report `GET /accounting/reports/payables` (`date`).

MCP tools: `list_organisations`, `create_organisation`, `update_organisation`, `delete_organisation`, `list_supplier_invoices`,
`create_supplier_invoice`, `pay_supplier_invoice`, `pay_supplier_invoices`, `cancel_supplier_invoice`,
`reverse_supplier_payment`.
