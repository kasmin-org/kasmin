# Bank reconciliation: outgoing payments

Kasmin books every payout the moment it is triggered – an expense claim paid with a SEPA file, a supplier invoice, a
refund, an advance. Days later the bank statement shows the money leaving the account. The **bank reconciliation**
brings both together: the bank import reads the outgoing lines of the statement and **matches** each one with the
booking that already paid it. A matched line only **confirms** that booking – nothing is booked a second time. Lines
without a booking (bank fees, a direct debit, a transfer typed into online banking only) are listed and booked from
the list; the other way round, Kasmin lists the payouts that no statement shows.

Who can use it: *Accounting → Bank → Outgoing payments* for the roles with the right *Finance* (*Administrator*, *Board*,
*Treasurer*); *Auditors* see everything but change nothing. The accounting must have started (a first period under
*Accounting → Periods*). Incoming money of the same statement is matched with invoices, see
[Invoices and payments](invoices.md).

## 1. Paid when triggered, confirmed by the statement

A payout **counts as paid as soon as it is triggered** in Kasmin: when the SEPA file is downloaded, when *Pay out* is
clicked after the payment code (QR) was scanned, when cash is handed over. The booking is made at that moment, with
the day of the payout:

```
 Kasmin                                                       bank account
 ──────                                                       ────────────
 1 Jul   Pay out (SEPA file)
         Expenses to pay back (Kim) → Bank   61.70  ◄── booked now, the claim is "paid"
         the file is uploaded in online banking  ───────►  2 Jul   −61.70  Kim Example
 15 Jul  Bank import of the statement  ◄──────────────────  statement 1–14 Jul
         line 2 Jul −61.70  ── matched ──►  booking no. 12   (confirmed – nothing booked)
```

**Why it is done this way:** the claim or the invoice is marked as paid at once, so nobody pays it a second time; the
person gets the mail about the payout; the open items (*Expenses to pay back*, *Payables to suppliers*) are right
immediately, not only after the next statement. The statement then is the **check**: did the money really leave the
account, with the right amount, to the right IBAN?

**Why a matched line books nothing:** the payout is booked already. Booking the line as well would take the money out
of the bank twice. The line is linked to the booking instead – the booking shows the money left, the line shows the
bank did it.

```
        bank statement                              Kasmin's books
 ┌──────────────────────────────┐          ┌──────────────────────────────────┐
 │ outgoing line                │ ◄──────► │ payout / payment / typed booking │   matched: confirmed
 │ outgoing line without match  │          │                                  │   → book it from the list (section 4)
 │                              │          │ payout no line shows             │   → "Not on the statement" (section 5)
 └──────────────────────────────┘          └──────────────────────────────────┘
```

When nothing is left under *Not on the statement*, the balance of the bank account in Kasmin (*Accounting → Bank and cash
accounts*) is the balance of the statement – from the import on, whether the lines are matched yet or not: the incoming
payments not assigned yet and the outgoing lines not matched yet wait on *Unclear payments* (see below and
[Invoices and payments → Unclear payments](invoices.md#unclear-payments)).

### Lines not matched yet: on *Unclear payments* (0.41)

An outgoing line that is **not matched at the import** (a suggestion, or nothing found) is booked at once on the day of the
line: *Unclear payments* to the bank account. The money left the account – what it paid is still open. This is the same
idea as for incoming money that is not assigned yet (R18): the bank in Kasmin always follows the statement, and *Unclear
payments* shows what still needs a decision.

As soon as the line is **matched, booked or ignored**, Kasmin books it back: the bank account to *Unclear payments* – on the
day of the line while its period is open, otherwise today. What the line paid is then in the booking it confirms (the
payout, the payment, the booking made from the line). **Reset** a line, or reverse the booking it confirmed, and it waits on
*Unclear payments* again.

```text
 statement                     Kasmin                                    Bank      Unclear payments
 ─────────                     ──────                                    ────      ────────────────
                               1 Jul  payout Kim (transferred, no file)  −61.70
 2 Jul  −61.70 "Refund"  ──►   2 Jul  line not matched (only suggested): −61.70    +61.70 (debit)
                                       Unclear payments / Bank 61.70     ──────
                                                                         −123.40   = statement −61.70 minus the payout of
                                                                                     1 July that no line confirms yet
 18 Jul  Confirm suggestion ►  2 Jul  Bank / Unclear payments 61.70      +61.70    −61.70
                                                                         ──────    ──────
                                                                         −61.70    0.00   = the statement, nothing open
```

In numbers: a statement with −12.40 bank fees and −45.00 for a direct debit, neither matched at the import. Right after
the import the bank in Kasmin is 57.40 lower and *Unclear payments* shows −57.40 under *outgoing payments of the statement
not matched yet* (report *Open items*; in the box *Bank and cash accounts* on the page of the payments with the number of lines and a link). Booking the fees
on *Bank fees* and the direct debit as the payment of the supplier invoice books both back from *Unclear payments*: the
bank stays 57.40 lower, *Unclear payments* is 0, the expenses are on their accounts.

| The line … | Booked |
|---|---|
| is imported and not matched | *Unclear payments* / bank, day of the line |
| is matched automatically at the import | nothing (it confirms its payout) |
| is confirmed, matched by hand, booked or ignored later | bank / *Unclear payments*, day of the line (today if its period is closed) |
| is reset, or the booking it confirmed is reversed | *Unclear payments* / bank again |

- The bookings have the kind *Outgoing payment on Unclear payments* and the payee and reference of the line in their text.
  They are made and reversed only by Kasmin; they never confirm a line themselves.
- A line **from before the start of the accounting** is never booked there (ignore it, as before). A line of a day **without
  a period yet** waits: once the period is created, Kasmin books it (as every document that waited).
- A line of a **closed period** that was never on *Unclear payments* (e.g. an old statement imported late) is not booked
  into the closed year either; match or ignore it.
- In the **income and expenditure account** (cash basis) a line that still waits counts as *other* money out; once it is
  matched or booked, it counts where its booking belongs (e.g. *Bank fees*).
- **Installations from before 0.41:** the open lines of earlier imports are booked by the next nightly run or by *Accounting
  → Settings → Periods → Book missing documents* – in open periods; lines of closed periods stay as they are.

## 2. Importing the statement

*Accounting → Bank → Incoming payments → Bank import* or *Accounting → Bank → Outgoing payments → Bank import* – it is the same import: upload
the CSV or Excel (XLSX) export of the bank account and give the columns of date, amount, reference and, if the bank
exports them, the name and the IBAN of the other side. The columns are remembered.

- Lines with a **negative amount** are outgoing payments and come to *Outgoing payments*; positive ones are incoming
  payments for the invoices.
- With **more than one bank account** in the chart of accounts the import asks which account the statement belongs to.
  Each account is reconciled on its own: a line of the savings account never confirms a payout from the current
  account.
- The **same line imported again** is recognised and skipped, so overlapping exports do no harm. Lines that are exactly
  alike within one file – e.g. two fees of 0.10 on the same day – are all imported.
- The file itself is deleted after the import. Kept are date, amount, reference and name of each line; the IBAN of the
  payee is stored encrypted and shown only masked (`AT** **** **** **** 5864`).

The message after the import says how many outgoing lines were imported and how many were matched at once.

**Long statements and the time limit of the server (0.43.1).** A web hoster stops a request after about 30 seconds; matching
and booking take some time per line (on a small hosting roughly 10–20 lines per second). The import therefore stops after
two thirds of the time limit of PHP (`max_execution_time`; 20 s at 30 s, 40 s without a limit) and says how many lines are
still to do. Import **the same file again**: the lines done are recognised and skipped, and the import goes on where it
stopped. Example: a statement of 2,000 lines on a hosting with 30 s needs a few uploads of the same file; a monthly export
of 150 lines goes through at once. Lines of earlier statements are matched again only when the file is done.

```text
 upload 1: lines    1–250 imported   → "1,750 lines are still to do"
 upload 2: lines    1–250 recognised, 251–500 imported
 …
 upload 8: lines 1–1,750 recognised, 1,751–2,000 imported → done, older open lines matched again
```

**The bell remembers an incomplete import (package 05).** A file that stopped before its end leaves an entry at the bell
(top right) of who uploaded it, so it is not forgotten when the message of the page is closed: *Bank import of 03/12/2026
incomplete, 1,750 rows missing – import the same file again*. The entry links to *Payments* and **stays until the same file
has been imported completely** – by the same person or anybody else; then it is removed for everybody. Every upload that is
still incomplete updates the number; the date stays that of the first upload, and whoever went on with the file gets the
entry as well. **A new number counts as news** (package 12c, 16B): an entry already seen becomes unread again, so the bell shows
it in its count – also for who did not upload this time.

```text
 03/12 upload 1 (Ada):  1,750 missing → bell of Ada: "Bank import of 03/12/2026 incomplete, 1,750 rows missing"   (1 new)
        Ada opens the bell                                                                                       (seen)
 04/12 upload 2 (Toni): 1,500 missing → bell of Ada and Toni: "… of 03/12/2026 incomplete, 1,500 rows missing"  (1 new each)
 …
 04/12 upload 8 (Ada):  done         → the entry is gone at both bells
```

Stored is **only the number** and a fingerprint of the file with its bank account (a SHA-256 hash, to recognise the same
file again; it cannot be turned back into the file) – no line, amount, name, IBAN or file name. "The same file" means the
same bytes: an export of the bank made again (e.g. one more day) is another file – import it completely, and the old
entry stays until the first file is done. Then remove it with **Done** next to the entry (package 12c, 65B), at the bell or on
*Notifications*: it removes **your** entry only – who else has it keeps theirs –, and a later upload of the first file that is
still incomplete brings it back. The same file as the statement of another bank account is another import with an entry of
its own.

```text
 03/12 export 1 (1–31 Dec), stops: 1,750 missing → bell: "Bank import of 03/12/2026 incomplete, 1,750 rows missing" [Done]
 04/12 export 2 (1 Dec–1 Jan), imported completely → export 1 will never be finished
       Ada clicks [Done]                            → the entry is gone at the bell of Ada (Toni's stays until he clicks)
```

## 3. How Kasmin matches – from certain to suggestion

Kasmin looks at the bookings that take money **out of the bank account of the line**, are not reversed, are not yet
confirmed by another line and are dated **from 60 days before to 7 days after** the line. It tries these rules in this
order:

| Rule | Example on the statement | Result |
|---|---|---|
| 1. The reference names a transfer or a SEPA file of Kasmin | `EREF: KASMIN-A12`, `KASMIN-S7-8`, `KASMIN-20270705101530-K3X9QZ` | matched automatically, if the amounts add up |
| 2. IBAN of the payee and amount | `AT48 3200 0000 1234 5864`, −61.70 | matched automatically; also several payouts to that IBAN on one day (one transfer per person or supplier) |
| 3. The numbers of supplier invoices in the reference | `Invoice 2027-118`, −1,000.00 | matched automatically, if their payments add up |
| 4. The total of one SEPA file whose payouts are all still open | −1,500.00, the total of the file of 5 July | matched automatically if it is the **only** such file, no single booking has the same amount and the line names nobody else (the IBAN of a payee who is not in the file – e.g. a direct debit of the same amount –, a Kasmin transfer of none of its payouts, another file); otherwise the nearest file is a **suggestion** (0.41) |
| 5. Only the amount | −99.00 | **suggestion**: the booking whose payee the line names, else the nearest in time |

- Every transfer in a SEPA file of Kasmin has its own reference (end-to-end id): `KASMIN-A` plus the number of the
  expense claim, `KASMIN-P` plus person and claims for one transfer per person, `KASMIN-S` plus the payments of supplier
  invoices. Many banks show it on the statement (often as *EREF*). Kasmin reads the reference with and without spaces,
  because banks break long references into lines. SEPA allows **35 characters**: one transfer for many claims or invoices
  keeps the numbers that fit whole and ends with `+`, e.g. `KASMIN-S10-11-12-13-14-15-16-17-18+` for the payments 10 to 24
  of one supplier – never a number cut in two (`…-18-1` would name payment 1). The line is then matched with the payments
  named and the others of the same file to the same IBAN, if together they make its amount.
- Banks often book a whole SEPA file as **one line** with its total (Kasmin's files ask for that). If the statement
  shows the identifier of the file, the line is matched automatically. With only the total it is matched automatically
  too when exactly **one** file of that bank account has this total and all its payouts are still unconfirmed (every
  payout of the file is then confirmed). Two files with the same total – e.g. 300.00 on 3 July and 300.00 on 8 July – give
  only a **suggestion**: the file whose payouts are nearest to the line; confirm it or choose the other one by hand. A single
  booking with the same amount (a typed booking of 300.00) makes it a suggestion as well.
- IBANs are known for payouts of expense claims (copied at the payout; once the retention has deleted that copy – by default
  the night after the payout – the IBAN the person saved for refunds), supplier payments (of the payment, else of the
  supplier), refunds (the IBAN the money came from) and advances (the IBAN for refunds of the person).
- A booking is confirmed by **one** line; one line can confirm **several** bookings (a SEPA file, one transfer per
  person).
- **Transfers between own accounts:** 200.00 that came into the bank from the savings account and was booked on *Savings*
  (*Payments → Book on another account*) takes the money out of the savings account. The outgoing line of the savings
  statement is matched with that booking – by its amount, so as a suggestion to confirm.

## 4. The list: confirm, match, book, ignore, reset

*Accounting → Bank → Outgoing payments* shows the open lines first (filter *Status*: not matched, suggestion, matched,
ignored); the navigation shows how many are open. Each line has:

- **Confirm suggestion** – one click; or select several lines and *Confirm suggestions*.
- **Match with bookings** – choose one or several bookings of the bank account from a year before to a month after the
  line (the nearest first; none that is more than the line). Together they must take exactly the amount of the line out
  of the account. Nothing is booked.
- **Book** – for money that left the account without a booking in Kasmin (see below).
- **Ignore** – for a line that needs no booking in Kasmin, e.g. from before the accounting started; with a reason.
- **Reset** – a matched or ignored line is open again (a wrong match). The bookings stay as they are; a booking made
  from the line is reversed under *Accounting → Bookings* if it was wrong. A line that was reset gets **only suggestions
  from then on**, so the same wrong booking is not matched again by itself.
- **Show bookings** – the bookings the line confirms or suggests, with their lines.

**Book** – for money that left the account without a booking in Kasmin. Booked on the **day of the line**, from **its bank
account**, and the line confirms the new booking. If the period of that day is closed – a line that still waited on *Unclear
payments* when its year was closed and was carried into the new year with it – the booking gets **today** (the day of the line
is added to its text), like the booking that takes the line off *Unclear payments* again. Example: a card payment of 20.00 on
30 December 2026, booked on *Bank fees* on 15 July 2027 after 2026 was closed, is an expense of 2027 and the bank stays the
statement.


| What is it? | What Kasmin does |
|---|---|
| a booking on an account | a typed booking: the account (e.g. *Bank fees*, *Food* for a card payment, *Cash* for money taken to the cash box), for income and expenses the cost centre, and the text (default: payee and reference of the line) |
| the payment of a supplier invoice | pays the open invoice with the amount of the line – e.g. a **direct debit** of the phone company |
| the payout of expense claims | pays approved claims that were transferred in online banking (together exactly the amount); **no SEPA file**, the people get the mail about the payout |
| a refund paid back | marks a proposed refund with the same amount as paid back on the day of the line |

A line from before the start of the accounting cannot be booked (ignore it), nor one in a closed period. The accounts Kasmin keeps
by itself are not offered: those per person or supplier (pay the supplier invoice instead), the funds, the allocations, *Unclear
payments*, *Prepaid expenses* and *Deferred income* (a deposit needs its event: book it with the supplier invoice or a typed booking
with the event) and *Equipment (fixed assets)* (register the asset with *booked now from Bank*, or book its supplier invoice).

**Match again** (at the top) runs the rules once more for every open line – e.g. after a payout was recorded only after
the import. Every import with outgoing lines does this as well.

Bookings follow their lines: a typed booking that a line confirms can be reversed – the line is open again. A payment
of a supplier invoice that the statement confirms cannot be reversed; reset the line first if the payment really did
not happen.

## 5. Not on the statement

**Not on the statement** (at the top, with the number) lists the payouts and typed bookings that took money out of a
bank account – from a week before its first imported line up to its last one – but that **no line confirms**. Each with
the number of days before the last line.

| Why it is listed | What to do |
|---|---|
| a payout of the last days | wait for the next statement – it may still be on its way |
| the SEPA file was never uploaded | upload it now (or transfer the money by hand); the next statement confirms the payout – more than 60 days after the payout, match the line by hand |
| a supplier payment that did not happen | *Supplier invoices → Reverse a payment*: the amount is open again |
| a typed booking that was wrong | reverse it under *Accounting → Bookings* |
| the statement of that time was not imported | import it |

A transfer the bank sent back (e.g. a wrong IBAN) shows on the statement twice: −61.70 and, a few days later, +61.70.

- **A payout of an expense claim:** *Expense claims → Payout came back* with the reason and the incoming payment of +61.70
  (0.41, see [Expense claims → A payout that came back](expenses.md#a-payout-that-came-back)). Kasmin books the payout back on
  the day the money came back, takes the incoming payment off *Unclear payments*, and the claim is open again – pay it out
  anew to the right IBAN. The outgoing line keeps confirming the first payout: the money did leave. One transfer for several
  claims (e.g. one transfer per person) comes back as a whole: all its claims are booked back together, the incoming payment is
  their sum (package 08).
- **Anything else** (a refund, an advance): reset the outgoing line if it was matched, then ignore it with the reason
  *returned by the bank*, and ignore the incoming line under *Payments* (*Ignore* books it back from *Unclear payments*;
  that booking is no payout and never confirms a line). Transfer the money again to the right IBAN; the new line confirms
  the payout. The payout stays booked once, as it should.

```text
 1 Jul  payout Kim 61.70               Open expenses Kim / Bank 61.70
 2 Jul  statement −61.70  ── matched with the payout
 6 Jul  statement +61.70  ── incoming, on Unclear payments          Bank / Unclear payments 61.70
 7 Jul  Payout came back (account closed, incoming of 6 Jul):
          payout booked back on 6 Jul   Bank / Open expenses Kim 61.70
          incoming payment taken off    Unclear payments / Bank 61.70 (kept as Payout that came back)
        → bank −61.70 + 61.70 = 0.00 = statement; Kim is owed 61.70 again
12 Jul  paid out anew to the right IBAN Open expenses Kim / Bank 61.70 → confirmed by the next statement
```

## 6. Example, step by step

Invented numbers – this example is a test of Kasmin. The camp has booked before the statement arrives:

- 1 July: the expense claims of Kim (craft material, **61.70**) and Robin (postage, **18.30**) paid out with one SEPA
  file, one transfer each;
- 2 July: invoice 2027-118 of *Hillside Lodge* over **1,000.00** (the deposit for the house) paid with a SEPA file;
- 3 July: a refund of **20.00** to Alex Ash (paid twice) marked as paid back;
- the invoice T-0707 of the phone company *Telco* over **45.00** entered; the company takes it by direct debit.

On 15 July the statement of 1–14 July is imported:

| Date | Amount | Reference | Payee | What happens |
|---|---|---|---|---|
| 2 Jul | −61.70 | KASMIN-A12 Refund of expenses: Craft material | Kim Example | matched automatically – Kasmin's transfer (rule 1) |
| 2 Jul | −18.30 | Refund of expenses: Postage | Robin Example, DE89… | matched automatically – IBAN and amount (rule 2) |
| 3 Jul | −1,000.00 | Invoice 2027-118 | Hillside Lodge, AT02… | matched automatically – IBAN and amount (rule 2) |
| 4 Jul | −20.00 | Refund | Alex Ash, AT13… | matched automatically – IBAN and amount (rule 2) |
| 5 Jul | −12.40 | Account fees June | – | not matched → **Book**: a booking on *Bank fees* |
| 10 Jul | −45.00 | Direct debit T-0707 | Telco | not matched → **Book**: the payment of T-0707 |
| 11 Jul | +150.00 | Donation | Friend | incoming – goes to *Payments*, booked on *Unclear payments* until it is assigned |

The four matched lines book **nothing**: their payouts were booked on 1–3 July. The two lines not matched wait on
*Unclear payments* from the import on (12.40 and 45.00, booked on 5 and 10 July). The two lines booked from the list make
two new bookings on the day of the line – and take the lines off *Unclear payments* again:

| Date | Debit | Credit | Amount |
|---|---|---|---|
| 5 Jul | Bank fees (General) | Bank | 12.40 |
| 10 Jul | Payables to suppliers (Telco) | Bank | 45.00 |

Afterwards no line is open, invoice T-0707 is paid, and the bank account in Kasmin has 57.40 less – the two lines that
had no booking yet – and 150.00 more: the donation, which waits on *Unclear payments* until it is assigned. Importing the same statement again changes nothing.

An advance of 250.00 for Sam is recorded as well, handed out by bank transfer on 6 July. The imported statement does
not show it: *Not on the statement* lists the advance, *4 days before the last line* (10 July) – time
to look in online banking whether the transfer was really made. If it was made later, the next statement confirms it.

## 7. Good to know – and the limits

- **Only outgoing lines** are reconciled here; incoming money is matched with invoices on the page *Payments*.
- **Cash accounts** have no statement; only bank accounts are reconciled.
- **Ignoring an outgoing line** books it off *Unclear payments*; it is logged (`bank_line.ignored`) and undone with
  *Reset*. Ignoring an incoming payment (*Payments → Ignore*, also `POST /payments/{id}/ignore` and the MCP tool
  `ignore_payment`) removes it; importing the statement again brings it back.
- **One booking, one line.** A payout split into two transfers (e.g. 100.00 as 60.00 and 40.00) does not match: for a
  supplier invoice record two partial payments; otherwise ignore the lines with a reason.
- **Bookings far from the line** (more than 60 days before or 7 days after) are not matched automatically; *Match with
  bookings* offers them from a year before to a month after the line.
- A **SEPA file paid only in part** by the bank (one transfer refused) does not match its total; match the line by hand
  with the transfers that were made.
- **Advances** handed out in online banking are not booked from the line: hand the advance out under *Accounting →
  Expense claims & advances → Advances* with the day of the line, then *Match again*.
- The rules never change a booking, and *Reset* never deletes one. Everything that matches, books or resets locks the
  line and checks it again, so two people working on the same line at once do it once.

## 8. REST API and MCP

Scopes `finance:read` / `finance:write`; see [REST API](api.md). The statement is imported in the admin interface (a
file); everything after that also works via REST and MCP. IBANs are only shown masked.

- `GET /accounting/outgoing-payments` (`status` = `unmatched`, `suggested`, `matched`, `ignored` or `open`; `account`,
  `from`, `to`; in pages) with the bookings each line confirms and the suggested ones.
- `GET /accounting/outgoing-payments/{id}/candidates`: the bookings a line can be matched with, and the suggestion.
- `POST /accounting/outgoing-payments/{id}/match` (`bookings` = ids; without them the suggestion is confirmed),
  `POST /accounting/outgoing-payments/{id}/book` (`kind` = `account` with `account`, `cost_center`, `text`;
  `supplier_invoice`; `expense_claims`; `refund`; `overpaid` – all but `account` mark money as paid out and need
  `approvals:decide` as well, package 08), `POST /accounting/outgoing-payments/{id}/ignore` (`reason`) and
  `POST /accounting/outgoing-payments/{id}/reset`.
- `POST /accounting/outgoing-payments/match` matches every open line again; `GET /accounting/outgoing-payments/not-on-statement`
  lists the payouts no line confirms.
- Incoming lines: `POST /payments/{id}/ignore` (0.41) as *Ignore* under *Payments* (MCP `ignore_payment`); a payout of an
  expense claim that came back: `POST /expense-claims/{id}/return` with `reason` and `payment` (MCP `return_expense_payout`).
- The bookings on *Unclear payments* are listed with `GET /accounting/bookings?kind=bank_line`.

MCP tools: `list_outgoing_payments`, `list_outgoing_payment_candidates`, `list_payouts_not_on_statement`,
`match_outgoing_payment`, `book_outgoing_payment`, `ignore_outgoing_payment`, `reset_outgoing_payment`,
`rematch_outgoing_payments`, `ignore_payment`, `return_expense_payout`.
