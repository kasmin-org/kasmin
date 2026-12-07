# Address book: organisations as customers and suppliers

Not everybody who pays the organisation or sends it an invoice is a person. A firm books the riding club for its summer
party, an organiser pays the choir for a concert, the municipality pays for the children's programme at the town
festival – and the camp house, the bus company and the shop for tents send invoices. Kasmin keeps all of them in **one
address book** of organisations (since 0.37; before, the suppliers of the supplier invoices had a list of their own).

An entry of the address book is

- a **customer**: it gets invoices and credit notes of the organisation (this page),
- a **supplier**: it sends the organisation invoices – see [Supplier invoices](supplier-invoices.md),
- or **both**: the municipality that rents the club its hall (supplier) and pays for the performance at the festival
  (customer) is one entry with one name, one address and one VAT number.

Who can use it: *Accounting → Invoices → Suppliers & organisations* for the roles with the permission *Finance* (*Administrator*, *Board*,
*Treasurer*); *Auditors* see it and change nothing. The address book is part of the invoicing: it is there also while
*Use accounting* is off (only supplier invoices need the accounting).

## 1. An entry of the address book

*Accounting → Invoices → Suppliers & organisations → New organisation* (or straight from the form of a single invoice or of a supplier invoice,
with the *+* next to the field):

| Field | Meaning |
|---|---|
| Name | unique (without regard to upper and lower case); REST and MCP name an organisation by it. On invoices and envelopes it is the first line |
| Customer / Supplier | at least one of the two. An organisation that gets an invoice becomes a customer by itself, one that sends a supplier invoice a supplier |
| Contact person | goes on invoices and letters below the name as *Attn. Robin Clerk*, and the mail starts with *Hello Robin Clerk,* (without one: *Hello,*) |
| Address | several lines, as on the envelope: street, postal code and town, for other countries the country in the last line |
| E-mail | invoices, reminders and payment confirmations go there |
| Invoices by post | they go to *Communication → To print* instead (a letter for a window envelope, see [Letters](letters.md)). Without an e-mail address they always go there |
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

*Accounting → Invoices → Single invoice*, *Invoice to: an organisation*, then the organisation and the lines – as for a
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

**Reminders and payment confirmations** go to the organisation as well (to its e-mail address or by post); a reminder fee
is an invoice to the organisation.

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
- A **typed booking** names an organisation instead of a person on *Receivables* and *Credits* (*Accounting → Bookings →
  New booking* offers the field there; REST `lines.*.organisation`, MCP `create_booking`) – e.g. for what an organisation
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

**Changed in 0.37 (BREAKING):** `GET|POST /accounting/suppliers`, `PATCH|DELETE /accounting/suppliers/{supplier}` and the MCP
tools `list_suppliers`, `create_supplier`, `update_supplier`, `delete_supplier` are gone – use the endpoints and tools of
the address book. `POST /organisations` needs `is_supplier` or `is_customer`. The update made every supplier of before an
organisation that is a supplier (same number, name, IBAN and customer number); supplier invoices, their payments and
bookings keep it.

## 5. Limits

- An organisation has one address and one e-mail address; a second contact (accounting department) goes into the note.
- No VAT is calculated: Kasmin invoices without VAT (associations are mostly exempt). The VAT number of the recipient is
  printed for invoices that need it; calculating VAT is a long-term goal.
- Invoice runs of events always go to people (the paying person of each participant); an organisation that pays for
  several participants gets a single invoice.
