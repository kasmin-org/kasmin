# Do I need the accounting?

Kasmin keeps a double-entry bookkeeping: every booking has lines with debit and credit, and both sides add up to the
same amount. Invoices, payments, refunds and expenses are booked automatically; everything else is typed in under
*Finance → Bookings → Record a booking*. You find everything in the area **Finance** – its menu is explained in
[The menu of the area Finance](#menu).

Expense claims of the team: see [Expense claims](../money/expenses.md). Invoices of suppliers (accommodation,
bus companies, shops): see [Supplier invoices](../money/organisations.md). Tents, a projector, a trailer: see [Fixed assets and
depreciation](advanced.md). Matching the outgoing lines of the bank statement: see [Bank reconciliation](../money/payments.md). A booking, an invoice or a
return that was wrong: see [Correcting mistakes](../money/correcting-mistakes.md).

**The button *Guide*.** Every page of the area Finance – invoices, payments, refunds, the invoice
archive, bookings, expense claims, supplier invoices, the address book, fixed assets,
deposits, reports, the chart of accounts, the opening balance sheet, cost centres, funds, periods (with the budget) and the invoice
and accounting settings – has a button **Guide** at the top right. It opens the matching section of this documentation in a new
tab, in the language of the installation (German or English), and for the version installed: *Finance → Periods* opens
[Periods](bookings.md#periods), *Finance → Overview* opens [Chart of accounts](chart-of-accounts.md#chart-of-accounts), *Edit opening balance sheet*
opens [Opening balance sheet](closing.md#opening-balance). These pages have no link *Help for this page* under the heading (since December
2026): one way to the documentation is enough, and the button leads straight to the section that fits, whereas the link would
only lead to the top of the page of the documentation. All other pages of the admin interface keep the link.

## The menu of the area Finance

<a id="menu"></a>

The area **Finance** has **ten entries**. Pages that belong together are
**tabs** at the top of each of them – e.g. *Payments* with the tabs *Incoming* and *Outgoing* – and the **booking period** you
work in stands at the top of the menu:

```text
 Finance
 ├─ Booking period 2027 ▾        ← the period you work in, see below
 ├─ Overview                     balance sheet and income statement of the period
 ├─ Chart of accounts            edit groups and accounts
 ├─ Budget                       plan and actual
 ├─ Bookings ───────────────── [Bookings] [Supplier invoices] [Fixed assets] [Deposits]
 ├─ Invoices ───────────────── [Invoices] [Refunds] [Archive] [Suppliers & organisations]
 ├─ Payments ───────────────── [Incoming] [Outgoing]
 ├─ Expense claims
 ├─ Reports
 ├─ Periods
 └─ Settings ───────────────── [Invoices] [Accounting] [Cost centres] [Funds]
```

| Entry | What you find there | Without *Use accounting* |
|---|---|---|
| **Overview** | balance sheet and income statement of the booking period, grouped ([Chart of accounts](chart-of-accounts.md#chart-of-accounts)); *Edit opening balance sheet* in the first period | – |
| **Chart of accounts** | the view to edit the chart: groups, accounts, active or not, order ([Editing the chart of accounts](chart-of-accounts.md#editing-the-chart-of-accounts)); roles that may edit *Finance* | – |
| **Budget** | plan and actual of the booking period ([Budget](chart-of-accounts.md#budget)); only while *Use budgets* is on | – |
| **Bookings** | the list of all bookings and *Record a booking* ([Bookings](bookings.md#bookings)); tabs *Supplier invoices*, *Fixed assets*, *Deposits* | – |
| **Invoices** | invoices and credit notes; tabs *Refunds*, *Archive* (the invoice archive), *Suppliers & organisations* (the address book) | ✓ |
| **Payments** | tabs *Incoming* with the bank import and the balances compared with the bank statement, *Outgoing* | ✓ (*Incoming* only) |
| **Expense claims** | what people paid and get back ([Expense claims](../money/expenses.md)) | – |
| **Reports** | all reports, the report pack and the export for the tax adviser ([Reports](reports.md#reports)) | – |
| **Periods** | periods, closing, allocation keys, entering the budget ([Periods](bookings.md#periods)) | – |
| **Settings** | tabs *Invoices* (invoice settings), *Accounting* (accounting settings), *Cost centres* (with *Use cost centres*), *Funds* (with *Use funds*) | ✓ (*Invoices*, *Accounting*) |

**Where the pages of the old menu are:**

| Before | Now |
|---|---|
| Payments | *Payments → Incoming* |
| Outgoing payments | *Payments → Outgoing* |
| Refunds, Invoice archive, Address book | *Invoices → Refunds*, *→ Archive* (once there is something in it; until then *Invoices → Import old invoices*), *→ Suppliers & organisations* |
| Supplier invoices, Fixed assets, Deposits | *Bookings → Supplier invoices*, *→ Fixed assets*, *→ Deposits* |
| Expense claims | *Expense claims* |
| Chart of accounts (overview) | *Overview* |
| Edit chart of accounts | *Chart of accounts* |
| Budget (report) | *Budget* (and still under *Reports*) |
| Settings → Periods | *Periods* |
| Settings → Chart of accounts, Cost centres, Funds, Invoice settings, Accounting settings | *Chart of accounts*; *Settings → Cost centres*, *→ Funds*, *→ Invoices*, *→ Accounting* |

- **The addresses stay.** Every page keeps its address (e.g. `/admin/payments`, `/admin/outgoing-payments`): bookmarks, links in
  mails and in this documentation keep working, and the page marks the entry of the menu it belongs to.
- **The rights stay.** Every page checks the permissions of the role as before; an entry, and a tab, is shown only to whom may
  open it. Auditors (*Finance: view*) see no *Chart of accounts* (the editing view), no *Record a booking*, and under
  *Settings* only the cost centres and funds, to read; a role without *Finance* sees no area *Accounting* at all. A number at an entry adds up the numbers of its tabs – e.g. at *Bank* the payments to assign
  and the outgoing lines to look at.
- **Without *Use accounting*** only *Invoices*, *Bank* and *Settings* remain, with the tabs that work without the accounting.
- **On the phone** the menu opens with the button at the top left; a row of tabs that is wider than the screen scrolls sideways.
- **One accounting per installation.** Kasmin has no clients in one installation: an organisation that keeps two separate sets
  of books (e.g. a club and its foundation) installs Kasmin twice – also in the same database, with another
  [prefix of the tables](../installation/technical/database.md#the-prefix-of-the-tables).

### The booking period

<a id="booking-period"></a>

At the top of the menu stands **Booking period 2027** – the period you work in. By default it is the **earliest period that is not
closed** – the year you still book and close comes first; when all are closed, the latest period. A
click shows the periods (the current and the closed ones are marked); the one you choose holds for your session – other people
keep theirs, and after logging in again it is the standard again. The **overview**, the **reports** (from
and to, the day of the balance sheet) and the list of the **bookings** open with it.

```text
 Booking period 2027 ▾          normal: 2026 is closed, 2027 the earliest open one
 ───────────────────────────────────────────────────────────────────
 Booking period 2026 ▾          2026 not closed yet (standard), or chosen
 ! This period is over (until 31/12/2026). The overview, the reports
   and the bookings show it; a booking always goes into the period
   of its date.   [To the current period 2027]
```

- **A warning for the past:** while the chosen period ended before today, the menu says so and offers the way back to the current
  period. When there is no period for today, it says that documents of today are booked only once the period is created, with a
  link *Create period* for the roles that may. Without any period: *There is no booking period yet*.
- **It only chooses what is shown.** A booking always goes into the period of its **date** – the booking period does not move it.
  Example: on 15 January 2028 you finish the year 2027. You choose *2027*: the overview shows the balance sheet on 31/12/2027,
  *Reports* end on 31/12/2027, *Bookings* lists the bookings of 2027. A receipt typed in with the date 20/12/2027 goes into 2027;
  one dated 15/01/2028 into 2028 – also while 2027 is chosen.
- **A period that has not begun yet** (e.g. *2028* chosen in December 2027 to plan its budget) has no warning; the reports open
  with its whole time, 01/01/2028 to 31/12/2028 (up to today would end before it begins). The period of today opens up to today,
  a period in the past up to its last day.
- **Why the earliest open period**: in January and February the old year is usually still being finished – receipts,
  depreciation, the closing. Example on 10 February 2028, periods 2027 (open) and 2028 (open): the menu starts with *2027* and its
  warning *This period is over* with *To the current period 2028*; once 2027 is closed, every new session starts with *2028*.
- **Limits:** the choice is not stored with the person (a new session starts with the standard); REST and MCP have no
  booking period – they name the period or the dates in every call, as before.

## Use accounting, or only invoicing

*Finance → Settings → Accounting → Use accounting* (on by default). Some organisations keep their books in another
program and only want Kasmin's invoices. Switched **off**, Kasmin only invoices:

| Stays | Is gone (pages, REST, MCP) |
|---|---|
| invoices, credit notes, reminders, payments, refunds, credits, the invoice archive, the invoice settings, the bank import of incoming payments | periods, bookings, chart of accounts, cost centres, funds, budgets, closing, reports, report pack and export, bank and cash accounts, expense claims (also in the portal), suppliers and supplier invoices, fixed assets, deposits, outgoing payments, *book a payment on another account* |

- **Nothing is booked, also not in the background**: no period, no opening, no nightly booking. The income account and cost centre
  fields of instalments, membership types, single invoices and series are hidden; the statistics show income and discounts, but no
  costs (they come from the bookings).
- The **bank import** takes the incoming payments only; the outgoing lines of the statement are skipped (there is no bank
  reconciliation to match them with). Switched on later, importing the same file again brings them in – the payments are not taken
  twice.
- Invoice numbers are set freely in the invoice settings (format, next number, a counter per year), so they can follow the numbers of
  the other program.
- The other switches of the accounting settings (*Use cost centres*, *Use funds*, *Use budgets*, *Use expense claims*, *Fixed assets and
  deferrals*) are hidden while it is off.

```text
 Use accounting: off ──────────────► invoices, payments, refunds as always; nothing is booked
        │ switch on
        ▼
 Finance → Periods → New period (e.g. from 01.04.2027)
        │  Kasmin books every document dated from 01.04.2027 on
        │  and makes the opening of what was open on that day
        ▼
 the accounting runs; it cannot be switched off any more once something is booked
```

**Switching on later:** create the first period. Kasmin books every invoice, credit note, payment and refund from its start on and
makes the **opening** of what is open on the start day (see [Start of the accounting](closing.md#start-of-the-accounting-the-opening)) – the
same as for an organisation that starts with Kasmin. If a period exists already (it had no bookings when the accounting was switched
off), switching on books what waits at once.

**Switching off** is possible only while **nothing is booked** – the books must never have a gap, and the data stays – and while no
expense claim (submitted or approved) or supplier invoice is open, because nobody could handle them while it is off. Otherwise the
switch says why. Every change is in the audit log (*accounting.use_changed* with the old and the new value).

**How the expense and supplier features behave while it is off:** they are not there. The portal has no page *Expense claims*; claims
entered before stay stored and come back when the accounting is switched on. The REST endpoints answer `409` with the reason.

## Basic terms

| Term | Answers | Example |
|---|---|---|
| **Account** | *what* was booked | Food, Bank, Membership fees |
| **Cost centre** | *what for* | Holiday camp, Alumni weekend, General |
| **Fund** | *whose money it is* over the years | Holiday camp fund, General fund |

Accounts of the type *assets* (bank, cash, receivables) say **where the money is**; funds are part of the **equity** and
say **what it is for**. Both sides are equal, but independent of each other – the money of the holiday camp fund can be
partly in the bank and partly in the cash box:

| Where is it? | | What is it for? | |
|---|---|---|---|
| Bank | 6,000 | Holiday camp fund | 5,200 |
| Cash | 200 | Weekend fund | 1,200 |
| Open invoices | 300 | | |
| Expenses to pay back | −100 | | |
| **Total** | **6,400** | **Total** | **6,400** |

That is also why the balance of a fund is not the balance of an account: open invoices and expenses that are not paid
back yet count as well.

**System accounts** are the accounts Kasmin books by itself (bank, cash, receivables, unclear payments, payables to suppliers,
prepaid expenses, depreciation …); their names can be changed. An update that brings a new one first looks at the own accounts:
one with its standard name (in German or English) and its type becomes the system account, with its bookings – e.g. an own asset
account *Prepaid expenses* of an earlier version. Only when there is none, Kasmin adds the account in the language of the
installation (with a number if the name is taken by an account of another type, e.g. *Deferred income 2*). Credits belong to the
paying person (see [Families](../people/families.md#who-pays)).
