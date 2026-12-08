# Accounting

Kasmin keeps a double-entry bookkeeping: every booking has lines with debit and credit, and both sides add up to the
same amount. Invoices, payments, refunds and expenses are booked automatically; everything else is typed in under
*Accounting → Bookings → Record a booking*. You find everything in the area **Accounting** – its menu is explained in
[The menu of the accounting](#menu).

Expense claims of the team and advances: see [Expense claims and advances](expenses.md). Invoices of suppliers (camp houses,
bus companies, shops): see [Supplier invoices](supplier-invoices.md). Tents, a projector, a trailer: see [Fixed assets and
depreciation](fixed-assets.md). Matching the outgoing lines of the bank statement: see [Bank reconciliation](bank-reconciliation.md). A booking, an invoice or a
return that was wrong: see [Correcting mistakes](correcting-mistakes.md).

**The button *Guide* (since package 16).** Every page of the area Accounting – invoices, payments, refunds, the invoice
archive, bookings, expense claims, advances, supplier invoices, the address book, fixed assets,
deposits, reports, the chart of accounts, the opening balance sheet, cost centres, funds, periods (with the budget) and the invoice
and accounting settings – has a button **Guide** at the top right. It opens the matching section of this documentation in a new
tab, in the language of the installation (German or English), and for the version installed: *Accounting → Periods* opens
[Periods](#periods), *Accounting → Overview* opens [Chart of accounts](#chart-of-accounts), *Edit opening balance sheet*
opens [Opening balance sheet](#opening-balance). These pages have no link *Help for this page* under the heading (since December
2026): one way to the documentation is enough, and the button leads straight to the section that fits, whereas the link would
only lead to the top of the page of the documentation. All other pages of the admin interface keep the link.

## The menu of the accounting

<a id="menu"></a>

Since package 19b the area **Accounting** has **ten entries** instead of about twenty. Pages that belong together are
**tabs** at the top of each of them – e.g. *Bank* with the incoming and the outgoing payments – and the **booking period** you
work in stands at the top of the menu:

```text
 Accounting
 ├─ Booking period 2027 ▾        ← the period you work in, see below
 ├─ Overview                     balance sheet and income statement of the period
 ├─ Chart of accounts            edit groups and accounts
 ├─ Budget                       plan and actual
 ├─ Bookings ───────────────── [Bookings] [Supplier invoices] [Fixed assets] [Deposits]
 ├─ Invoices ───────────────── [Invoices] [Refunds] [Archive] [Suppliers & organisations]
 ├─ Bank ───────────────────── [Incoming payments] [Outgoing payments]
 ├─ Expense claims & advances ─ [Expense claims] [Advances]
 ├─ Reports
 ├─ Periods
 └─ Settings ───────────────── [Invoices] [Accounting] [Cost centres] [Funds]
```

| Entry | What you find there | Without *Use accounting* |
|---|---|---|
| **Overview** | balance sheet and income statement of the booking period, grouped ([Chart of accounts](#chart-of-accounts)); *Edit opening balance sheet* in the first period | – |
| **Chart of accounts** | the view to edit the chart: groups, accounts, active or not, order ([Editing the chart of accounts](#editing-the-chart-of-accounts)); roles that may edit *Finance* | – |
| **Budget** | plan and actual of the booking period ([Budget](#budget)); only while *Use budgets* is on | – |
| **Bookings** | the list of all bookings and *Record a booking* ([Bookings](#bookings)); tabs *Supplier invoices*, *Fixed assets*, *Deposits* | – |
| **Invoices** | invoices and credit notes; tabs *Refunds*, *Archive* (the invoice archive), *Suppliers & organisations* (the address book) | ✓ |
| **Bank** | *Incoming payments* with the bank import and the balances compared with the bank statement; *Outgoing payments* | ✓ (incoming payments only) |
| **Expense claims & advances** | tabs *Expense claims* and *Advances* | – |
| **Reports** | all reports, the report pack and the export for the tax adviser ([Reports](#reports)) | – |
| **Periods** | periods, closing, allocation keys, entering the budget ([Periods](#periods)) | – |
| **Settings** | tabs *Invoices* (invoice settings), *Accounting* (accounting settings), *Cost centres* (with *Use cost centres*), *Funds* (with *Use funds*) | ✓ (*Invoices*, *Accounting*) |

**Where the pages of the old menu are:**

| Before | Now |
|---|---|
| Payments | *Bank → Incoming payments* |
| Outgoing payments | *Bank → Outgoing payments* |
| Refunds, Invoice archive, Address book | *Invoices → Refunds*, *→ Archive*, *→ Suppliers & organisations* |
| Supplier invoices, Fixed assets, Deposits | *Bookings → Supplier invoices*, *→ Fixed assets*, *→ Deposits* |
| Expense claims, Advances | *Expense claims & advances* |
| Chart of accounts (overview) | *Overview* |
| Edit chart of accounts | *Chart of accounts* |
| Budget (report) | *Budget* (and still under *Reports*) |
| Settings → Periods | *Periods* |
| Settings → Chart of accounts, Cost centres, Funds, Invoice settings, Accounting settings | *Chart of accounts*; *Settings → Cost centres*, *→ Funds*, *→ Invoices*, *→ Accounting* |

- **The addresses stay.** Every page keeps its address (e.g. `/admin/payments`, `/admin/outgoing-payments`): bookmarks, links in
  mails and in this documentation keep working, and the page marks the entry of the menu it belongs to now. Only the page *Bank
  and cash accounts* of before package 19 is gone; its address leads to *Bank → Incoming payments*.
- **The rights stay.** Every page checks the permissions of the role as before; an entry, and a tab, is shown only to whom may
  open it. Auditors (*Finance: view*) see no *Chart of accounts* (the editing view), no *Record a booking*, and under
  *Settings* only the cost centres and funds, to read; a role without *Finance* sees no area *Accounting* at all. A number at an entry adds up the numbers of its tabs – e.g. at *Bank* the payments to assign
  and the outgoing lines to look at.
- **Without *Use accounting*** only *Invoices*, *Bank* and *Settings* remain, with the tabs that work without the accounting.
- **On the phone** the menu opens with the button at the top left; a row of tabs that is wider than the screen scrolls sideways.
- **One accounting per installation.** Kasmin has no clients in one installation: an organisation that keeps two separate sets
  of books (e.g. a club and its foundation) installs Kasmin twice – also in the same database, with another
  [prefix of the tables](database.md#the-prefix-of-the-tables).

### The booking period

<a id="booking-period"></a>

At the top of the menu stands **Booking period 2027** – the period you work in. By default it is the **earliest period that is not
closed** (follow-up N1, answer 180) – the year you still book and close comes first; when all are closed, the latest period. A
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
- **Why the earliest open period** (N1): in January and February the old year is usually still being finished – receipts,
  depreciation, the closing. Example on 10 February 2028, periods 2027 (open) and 2028 (open): the menu starts with *2027* and its
  warning *This period is over* with *To the current period 2028*; once 2027 is closed, every new session starts with *2028*.
- **Limits:** the choice is not stored with the person (a new session starts with the standard); REST and MCP have no
  booking period – they name the period or the dates in every call, as before.

## Use accounting, or only invoicing

*Accounting → Settings → Accounting → Use accounting* (on by default). Some organisations keep their books in another
program and only want Kasmin's invoices. Switched **off**, Kasmin only invoices:

| Stays | Is gone (pages, REST, MCP) |
|---|---|
| invoices, credit notes, reminders, payments, refunds, credits, the invoice archive, the invoice settings, the bank import of incoming payments | periods, bookings, chart of accounts, cost centres, funds, budgets, closing, reports, report pack and export, bank and cash accounts, expense claims (also in the portal), advances, flat rates, suppliers and supplier invoices, fixed assets, deposits, outgoing payments, *book a payment on another account* |

- **Nothing is booked, also not in the background**: no period, no opening, no nightly booking. The income account and cost centre
  fields of instalments, membership types, single invoices and series are hidden; the statistics show income and discounts, but no
  costs (they come from the bookings).
- The **bank import** takes the incoming payments only; the outgoing lines of the statement are skipped (there is no bank
  reconciliation to match them with). Switched on later, importing the same file again brings them in – the payments are not taken
  twice.
- Invoice numbers are set freely in the invoice settings (format, next number, a counter per year), so they can follow the numbers of
  the other program.
- The switches *Use cost centres*, *Use funds* and *Use budgets* of the accounting settings are hidden while it is off.

```text
 Use accounting: off ──────────────► invoices, payments, refunds as always; nothing is booked
        │ switch on
        ▼
 Accounting → Periods → New period (e.g. from 01.04.2027)
        │  Kasmin books every document dated from 01.04.2027 on
        │  and makes the opening of what was open on that day
        ▼
 the accounting runs; it cannot be switched off any more once something is booked
```

**Switching on later:** create the first period. Kasmin books every invoice, credit note, payment and refund from its start on and
makes the **opening** of what is open on the start day (see [Start of the accounting](#start-of-the-accounting-the-opening)) – the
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
| **Cost centre** | *what for* | Summer camp, Alumni weekend, General |
| **Fund** | *whose money it is* over the years | Summer camp fund, General fund |

Accounts of the type *assets* (bank, cash, receivables) say **where the money is**; funds are part of the **equity** and
say **what it is for**. Both sides are equal, but independent of each other – the money of the summer camp fund can be
partly in the bank and partly in the cash box:

| Where is it? | | What is it for? | |
|---|---|---|---|
| Bank | 6,000 | Summer camp fund | 5,200 |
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
installation (with a number if the name is taken by an account of another type, e.g. *Deferred income 2*). The account *Credits*
was called *Credits of families* up to 0.33; an existing installation keeps its name until you change it. Credits belong to the
paying person (see [Families](families.md#who-pays)).

## Chart of accounts

<a id="chart-of-accounts"></a>

*Accounting → Overview* (since package 19; up to 19b the page was called *Chart of accounts*) shows the accounts the way
organisations know them from their bookkeeping: **two columns side by side**, for the period chosen at the top – first the
[booking period](#booking-period) of the menu.

- **Income statement:** *Expenses* on the left, *Income* on the right – what came in and went out in the period (without the
  closing). Below both, the **result**: *Surplus* or *Deficit*.
- **Balance sheet:** *Assets* on the left, *Liabilities* and *Equity* (with the funds) on the right – the balances on the last day
  of the period, with the result not closed yet as a line of its own and the totals *Total assets* and *Total liabilities and
  equity*, which are always equal (a red line *Difference* would show an error).

Under each of the five fixed types the accounts are in **groups**, one level deep, each with its total – for example:

```text
 Income statement 2027
 Expenses                              │ Income
   Events                              │   Members and donations
     Accommodation          4,200.00   │     Membership fees        3,000.00
     Food                   1,300.00   │     Donations              1,000.00
     Bus                    1,500.00   │   Total Members and don.   4,000.00
   Total Events             7,000.00   │   Events
   Administration                      │     Income from events     6,000.00
     Insurance                400.00   │   Total Events             6,000.00
   Total Administration       400.00   │
 Total Expenses             7,400.00   │ Total Income              10,000.00
 Surplus: 2,600.00

 Balance sheet on 31/12/2027
 Assets                                │ Liabilities · Equity
   Cash and bank                       │   Current liabilities
     Bank                   6,700.00   │     Liabilities            1,000.00
     Cash                     200.00   │   Total Current liab.      1,000.00
   Total Cash and bank      6,900.00   │   Funds and equity
   Fixed assets                        │     Funds (equity)         4,500.00
     Tents                  1,200.00   │       of it General fund   2,500.00
   Total Fixed assets       1,200.00   │       of it Tents fund     2,000.00
                                       │   Total Funds and equity   4,500.00
                                       │   Result not closed yet    2,600.00
 Total assets               8,100.00   │ Total liabilities and eq.  8,100.00   ← always equal
```

Click an account to open its **ledger** for the period (*Reports → Ledger* with the dates of the period). Inactive accounts are
left out while they have no balance. The page **Bank and cash accounts** is gone (package 19): the balances of the bank and cash
accounts are in the group *Cash and bank* of the assets, their ledger is a click away, and the comparison with the bank statement
is on the page of the bank import – see [Balances of bank and cash](#money-accounts).

### Groups

Every account belongs to exactly one group of its type; a group belongs to one type for good. A new installation has these
groups (names in the language of the installation, all of them can be renamed, sorted, added to and deleted when empty):

| Type | Groups and the accounts of Kasmin in them |
|---|---|
| Assets | **Cash and bank** (Bank, Cash) · **Current assets** (Receivables, Advances, Other receivables, Prepaid expenses) · **Fixed assets** (Equipment) |
| Liabilities | **Current liabilities** (Payables to suppliers, Liabilities, Expenses to pay back, Credits) · **Deferrals and unclear items** (Deferred income, Unclear payments) |
| Equity | **Funds and equity** (Funds (equity)) |
| Income | **Members and donations** (Membership fees, Donations) · **Events** (Income from events, Cancellation fees, Discounts given) · **Further income** (Reminder fees, Interest, Other income, Income from the sale of assets) |
| Expenses | **Events** (Accommodation, Food, Travel, Material, Activities, Team) · **Administration** (Advertising, Insurance, Software and website, Postage, Bank fees, Other expenses) · **Depreciation and allocations** (Depreciation, Book value of disposed assets, Internal allocations) |

The name of a group is unique within its type – *Events* can be a group of the income and one of the expenses. **The update to
package 19** puts every account of an existing installation into a group: the accounts of Kasmin (by their internal key, or by
their standard name in German or English) into the groups above, own accounts into a group **General** of their type – move them
afterwards. The order of the accounts stays as it was.

The reports follow the groups: the **income statement**, the **balance sheet**, the **income and expenditure account**, the
**statement of assets** and the **budget** list every group with its accounts and a line *Total &lt;group&gt;*; groups whose accounts
are all 0 are left out.

**Funds.** The funds (pots of the equity, see [Funds](#funds)) are not accounts: they are shown one by one under the account
*Funds (equity)* (*of it General fund …*), not as groups of their own. An organisation with many funds keeps them apart with the
funds themselves; groups of the equity are for other equity accounts (e.g. one typed in for a reserve).

### Editing the chart of accounts

*Accounting → Chart of accounts* (roles that may edit *Finance*; also *Overview → Edit chart of accounts*) lists per type its
groups with their accounts:

```text
 Expenses                                                         [+ Group]
 ⠿ Events                                         ↑ ↓  ✎  🗑
   ⠿ Accommodation      12 bookings   [✓] Active   ↑ ↓  ✎
   ⠿ Food               31 bookings   [✓] Active   ↑ ↓  ✎
   ⠿ Bus                 0 bookings   [ ] Active   ↑ ↓  ✎  🗑
   + Create account
 ⠿ Administration                                 ↑ ↓  ✎
   …
```

- **Sorting by drag and drop:** drag a group or an account at its handle ⠿ – an account also into another group of **the same
  type** (into a group of another type it does not go). With the keyboard or on a small screen the arrows ↑ ↓ do the same, one
  step at a time: at the top of a group ↑ moves the account to the end of the group before, at the bottom ↓ to the start of the
  group after. The field *Order* of earlier versions is gone: the order comes from here.
- **Active:** the tick switches an account on and off. Inactive accounts are hidden in the overview (while they have no balance)
  and in every choice of an account (bookings, expense claims, membership types …); their bookings stay. *Show only active
  accounts* hides them here as well.
- **Bookings** shows how many bookings an account has. An account with bookings or a system account cannot be deleted – switch it
  off instead; the bin is only offered where deleting is possible.
- **Create account** at the end of a group asks only for the **name** (and the number, while numbers are used): the type is that
  of the group, the account comes last in the group and is active. **+ Group** adds a group to a type, at its end.
- **✎** of an account changes the name, the number, the group (a group of another type changes its type), money account and
  IBAN (assets), the standard cost centre (income and expenses) and active. ✎ of a group renames it; a group is deleted only
  while it is empty and not the last of its type.

**The type of an account stays** (since 145B) while it is a system account, has bookings, or a membership type, an instalment of
an event, a flat rate, a budget, a document not booked yet, an outgoing line of a bank statement not matched yet, a SEPA file, an
advance or a payment of a supplier invoice names it – they would book on an account of the wrong type. The
form then offers only the groups of the same type and says why; REST answers `422` with the reason, e.g. *The type cannot change
while membership types book their fees on this account (Youth). Choose another income account for them first.*

### Account numbers

*Accounting → Settings → Accounting → Use account numbers* is **off** in a new installation: the chart works with names
only – no field *Number*, no number in front of the name. Switch it on when your tax adviser takes the bookings into accounting
software (the [export](#export-for-the-tax-adviser) in the layout *BMD/DATEV* needs the account numbers of their chart of
accounts); then every account has the field *Number*, the lists show it in front of the name and the overview can **sort by
account number** within each group. Numbers typed in are kept while it is off. The update to package 19 switches it on where
accounts have numbers already.

### Limits

- One level of groups – no groups within groups; the five types are fixed.
- Funds are not grouped (see above).
- The overview shows a period; for a day in between use the reports *Balance sheet* and *Statement of assets*.

REST and MCP: `GET /accounting/account-groups` (`list_account_groups`, with `period` also balances and totals),
`POST|PATCH|DELETE /accounting/account-groups` (`create_account_group`, `update_account_group` – name, `sort`, `accounts` in their
new order –, `delete_account_group`), the account with `group` – see [API](api.md).

## Periods

<a id="periods"></a>

A period is a span of dates, e.g. 19 October to 18 October, so that a membership fee invoiced in autumn belongs to the
year of the next summer camp. *Accounting → Periods → New period*: the first period starts the accounting; every
further one follows the one before without a gap and takes over its active cost centres and allocation keys – its budget only
when *Take over the budgets of the previous period* is ticked ([Budget](#taking-over-the-budget-of-the-previous-period); the box is
only there while [budgets are used](#use-budgets)).

**Kasmin never creates a period by itself** – not for a typed-in booking and not for an invoice, a payment or an expense
claim. Create the next period in time, e.g. a few weeks before the current one ends. Why: periods (name, length, active cost
centres, allocation keys) are a decision of the treasurer, and a typing error in a date (2072 instead of 2027) must never
create years of periods.

### Which period a date belongs to

Wherever a date that is booked is typed in – *New booking*, *Move money to another fund*, *Reverse*, approving (*Booked on*) and
paying out expense claims, handing out and settling advances, booking a payment on another account, entering, paying and cancelling a
supplier invoice – Kasmin shows right below the
field, while you type, the period the day belongs to, e.g. *Period “2027”: 01.01.2027 – 31.12.2027*. A day that cannot be booked is
an error at once, before you save, and the message names the period in the way with its start and end:

| The day is … | Message (example) | What to do |
|---|---|---|
| before the first period | *12.10.2026 is before the first period “2027” (19.10.2026 – 18.10.2027). Choose a day from 19.10.2026 on, or create an earlier period first …* | choose a later day; or create a period before the first one (only while it is open) |
| after the last period | *03.01.2028 is after the last period “2027” (01.01.2027 – 31.12.2027). Create the next period first …* | create the next period |
| in a closed period | *The period “2026” (01.01.2026 – 31.12.2026) is closed. Reopen it first to book anything in it.* | choose a day in an open period, or reopen the period |
| there is no period at all | *There is no period for 03.01.2028 yet: the accounting starts with its first period …* | create the first period |

Saving checks the same, and the REST API and MCP answer with the same message (HTTP 422). Before booking, a program or an AI
assistant can ask `GET /accounting/booking-date?date=2028-01-03` (MCP `check_booking_date`), which answers `bookable`, the period
and the message.

The date of a **document** – the day of a payment (*Record payment*) or of a refund (*Paid back*) – is never refused, because the
document is saved in any case (see the next section). For such a day the field shows the reason as a warning: *… It is saved
anyway: Kasmin books it as soon as the day lies in an open period.*

### Documents wait for their period

Every booking needs an **open period on its day**. What happens when there is none depends on who books:

| Who books | No open period on the day | Then |
|---|---|---|
| You type it in: a booking, a fund transfer, a reversal, approving or paying out an expense claim, handing out or settling an advance | refused at once, nothing changes; the message names the period in the way and its dates | choose another day, or create (reopen) the period first |
| Kasmin, from a document: an invoice, a credit note, a payment, a refund | the document is **saved anyway** (an invoice is issued, a payment marks the invoice as paid) and its booking **waits**; administrators get the system notification *A booking failed* with the reason and a link to the periods | create the missing period (or reopen the closed one): Kasmin books the waiting documents |
| You enter a supplier invoice, its payment or its cancellation | after the last period or in a closed one: refused at once; **before the first period**: saved, not booked (it belongs to the time before, see [Supplier invoices](supplier-invoices.md)) | choose another day, or create (reopen) the period first |

```
 03.01.2028  payment of 300.00 is recorded
              │  last period: "2027" (01.01.2027 – 31.12.2027)
              ▼
 not booked: "03.01.2028 is after the last period “2027” (01.01.2027 – 31.12.2027) …"
              │  the payment is saved, the invoice is paid, the notification links to Periods
              ▼
 10.01.2028  New period "2028" (01.01.2028 – 31.12.2028)
              │  Kasmin books every document of these days that waited
              ▼
 booking "Payment …" on 03.01.2028: Bank 300.00 to Receivables 300.00 – notification solved
```

- **The period is missing** (the year has started, but nobody created the period yet): *Accounting → Periods →
  New period*. Creating it books every waiting document of its days at once. Moving the last period's end later, or the first
  period's start earlier (*Change name and dates*), books the documents of the days it covers now in the same way.
- **The period is closed** (e.g. a payment with a date in a year that is already closed): Kasmin never moves the booking to
  another day by itself. If the document belongs into that year, reopen the period and use *Book missing documents*; otherwise
  leave it unbooked.
- *Book missing documents* (*Periods*; also REST `POST /accounting/book-documents` and MCP `book_documents`) books everything
  that waits, from the first period on. Kasmin also tries every night (as an alternative on the command line:
  `php artisan kasmin:book-documents`). Every document is booked only once, so it can run at any time.

Limitation: as long as a period is missing, the documents of its days are in no report – create the period in time.

#### A move waits with its own day

Some bookings of a payment are not made on the day it was paid but on the day its money **moves**: it is assigned to an invoice
(*Unclear payments* to *Receivables*), split, becomes a credit, or its invoice is cancelled. When that day has no open period yet
(typically in the first days of a year, before the new period is created), the move waits like a document – and **Kasmin keeps
its day** (since 0.42). Creating the period books the move with the day it was made, not with the day the period was created:

```
 22.12.2027  payment 300.00 arrives, nobody knows yet what for
              │  Bank 300.00 to Unclear payments 300.00             (period 2027)
              ▼
 05.01.2028  the treasurer assigns it to invoice 2027-031
              │  no period 2028 yet: not booked, Kasmin keeps "05.01.2028" with the payment
              ▼
 08.01.2028  nightly run: still no period – nothing changes, the day stays 05.01.2028
              ▼
 12.01.2028  New period "2028"
              │
              ▼
 booking "Payment of 22.12.2027, …: now …" on 05.01.2028: Unclear payments 300.00 to Receivables 300.00
```

| Situation | Day of the move |
|---|---|
| the day of the change has an open period | that day, at once (as before) |
| the period of the day is created later | **the day of the change** (kept with the payment) |
| the payment changes again while it waits | the day of the **latest** change: one booking takes the money where it is now |
| the day kept lies in a period that was **closed** in the meantime | today (Kasmin never books into a closed period) |
| a booking elsewhere (*Book on another account*) | the day chosen for it, as always |

So the open items per person and the *Unclear payments* are right on every day of the new year as soon as the period exists – a
report for 10 January shows the invoice as paid since 5 January. The REST API shows the day a move waits with as `move_due_on` of
the payment (`GET /payments`, MCP `list_payments`; null when nothing waits). **Limits:** when a payment changes several times while it
waits (e.g. assigned to one invoice, then to another), only its last state is booked, with the day of the last change. Moves that
waited before the update to 0.42 have no day kept: they are booked on the day the period is created, as before.

When the first period is created – or its start is moved earlier – Kasmin books every invoice, credit note, payment and refund
dated from its start on, and makes the **opening of the open items** for what is older (next section).

The first period cannot start after its first booking, nor the last one end before its last booking: no booking may be left
without a period. A period before a closed one can only be added after reopening it.

## Start of the accounting: the opening

The first day of the first period is the **start of the accounting**. Documents from before it – invoices, credit notes,
payments, refunds, expense claims – belong to the time before (the bookkeeping used until then) and are not booked one by
one. What is still **open** of them on the start day, Kasmin books by itself as one **opening booking**, dated on the start day,
made by the system (no person), of the kind *Opening*:

| Open item on the start day | From | Account, per person |
|---|---|---|
| what is still to be paid of invoices issued before the start | invoices and credit notes, less their payments from before the start | *Receivables* of the payer |
| credits not used yet | overpayments, payments of cancelled invoices, less refunds from before the start | *Credits* of the paying person |
| payments not assigned yet | bank import before the start | *Unclear payments* |
| expenses still to pay back | expense claims with a receipt before the start that are submitted or approved, and not paid out (or waived) before the start | *Expenses to pay back* of the person |

The counter line is the **General fund** (the free equity). Each line names the documents it comes from, e.g. *Invoice R12,
Payment 15.09.2026 Alex Ash*. Not in the opening: the balances of bank and cash accounts, the funds and anything else Kasmin has
no documents for – type them into the [opening balance sheet](#opening-balance) (since package 19; before, they were typed in as a
booking on the start day). Not in it either, although Kasmin knows them: what is still open of [supplier invoices](supplier-invoices.md)
from before the start and the book value at the start of [fixed assets](fixed-assets.md) – type them into the opening balance
sheet as well (*Payables to suppliers*, *Equipment (fixed assets)*). Expense claims
against an advance are not in the opening (the advance settles them).

**When:** right when the first period is created, if its start day has come; for a first period that starts in the future, on
the start day (by the nightly run, *Book missing documents* or the next booking). The opening is corrected through the documents,
never reversed in the journal.

### Opening balance sheet

<a id="opening-balance"></a>

What the organisation **had and owed on the start day** – the balances of the bank and the cash box, equipment, debts, the funds –
is typed in as **one form**: *Chart of accounts → Edit opening balance sheet* (since package 19, 118; also reached from the
periods). Usually these are the closing figures of the bookkeeping used before, e.g. its statement of assets of the last year.

```text
 Opening balance sheet on 01/01/2027
 Assets                                │ Liabilities, funds and equity
   Bank                 [ 6,000.00 ]   │   Payables to suppliers      [   300.00 ]
   Cash                 [   200.00 ]   │   Liabilities                [ 1,000.00 ]
   Equipment            [ 1,500.00 ]   │   Credits (from the documents)    80.00
   Receivables (from the documents) 120.00   General fund            [ 5,000.00 ]
                                       │   Tents fund                 [ 1,500.00 ]
 Total assets             7,820.00     │ Total liabilities, funds and equity 7,880.00
 → Assets and liabilities differ by −60.00. The difference goes to the general fund: it will hold 4,940.00.
```

- One field per account of the **assets** and the **liabilities** in the order of the chart, and one per **fund** (only the
  general fund while *Use funds* is off – and every other fund that holds something in the opening, so that its amount is not
  taken for a difference). Amounts as people type them: `6000`, `6.000,00`, `6,000.00`; negative with a minus; an empty field is
  0. A field that is no amount (e.g. `6.000,00 EUR`) is refused by the name of its line when booking – nothing is booked.
- The page adds up **while you type** and says whether it adds up. If not, the **difference goes to the general fund** – the hint
  says how much the general fund will hold then. In the example the general fund typed in is 60.00 too high: it is booked with
  4,940.00.
- Lines marked **from the documents** are the open items Kasmin finds itself on the start day (receivables, credits, unclear
  payments, expenses to pay back, advances, see above): only shown, corrected through their documents. Deposits for later events
  (*Prepaid expenses*, *Deferred income*) are not typed in here.
- **Book opening balance sheet** books only what **changed** against what the opening holds already – as **one booking of the
  kind *Opening*** on the start day, text *Opening balance sheet 01/01/2027*, with the person who booked it and an entry in the
  audit log (each line old → new). Saved again unchanged, nothing is booked. A correction later books only its difference, so every
  change stays in the journal – nothing is ever overwritten silently:

```text
 1st save   Bank 6,000 · Cash 200 · Equipment 1,500 | Payables 300 · Liabilities 1,000 · General fund 4,940 · Tents fund 1,500
 2nd save   the bank had 6,500.00, everything else unchanged:
            Bank 500.00 to Funds (equity) / General fund 500.00      → the general fund holds 5,440.00
```

- **Changeable while the first period is open.** Once it is closed, the page only shows the opening balance sheet (reopen the
  first period to correct it). Without the accounting (*only invoicing*) the page is not there.
- **The opening holds** every booking of the kind *Opening* on the start day: the opening from the documents, the bookings made
  here and opening bookings typed in by hand in earlier versions. What such a booking typed in by hand holds on an account that has
  no field here (e.g. an income account) stays as it is: it is neither shown as a difference nor booked again.
- **Before the start day:** the opening balance sheet can be typed in as soon as the first period exists, also before its first
  day. The opening from the documents follows on the start day as described above and adds its open items (and their counterpart
  on the general fund) to it; saving the form again then books nothing.
- **The start moves:** when the first period gets another first day (only while nothing is closed), the opening bookings typed in
  on the old start day move to the new one (audit log *opening balance moved*) – the opening balance sheet is always that of the
  first day; the opening from the documents is made anew.
- Payables to suppliers typed in here are one amount; to keep them per supplier (report *Open items*), book them as a booking of
  the kind *Opening* on the start day with the supplier on each line instead.

REST and MCP: `GET /accounting/opening-balance` (`get_opening_balance`), `PUT /accounting/opening-balance` with `values` (key of a
line → amount) and optionally `preview: true` (`set_opening_balance`) – see [API](api.md).

### Later changes are booked from the start state

For every document from before the start Kasmin records how it stood when the opening was made – its **start state** – and
treats it as already booked. A later change books only the difference, on the day it happens. So the open items stay right, and
the bank and the result of the new period too:

```
 time before                     │ start (19.10.)      │ the new period
 ────────────────────────────────┼─────────────────────┼────────────────────────────────────────────────
 10.09. invoice R12 300.00       │                     │ 10.11. cancelled: credit note R31
 15.09. paid 300.00              │ open items: none    │        Income 300.00 to Receivables 300.00
                                 │ (start state:       │        the payment becomes a credit:
                                 │  payment on R12)    │        Receivables 300.00 to Credits 300.00
                                 │                     │ 05.12. paid back: Credits 300.00 to Bank 300.00
```

| After the start … | Kasmin books |
|---|---|
| an invoice open at the start is paid | *Bank* to *Receivables* (day of payment), as every payment |
| an invoice from before the start is cancelled | the credit note: *Income* to *Receivables* on its day – it reduces the income of the new period |
| a payment from before the start becomes a credit (cancellation, correction) | *Receivables* to *Credits* (day of the change) |
| a credit from before the start is paid back / used for an invoice | *Credits* to *Bank* / *Credits* to *Receivables* |
| a payment from before the start that was not assigned is assigned / booked on another account | *Unclear payments* to *Receivables* / to that account |
| an expense claim from before the start is approved | nothing: the expense belongs to the time before |
| … paid out / waived | only the payment: *Expenses to pay back* to *Bank* or *Cash* / to *Donations* (from the start on) |
| … paid out with a day before the start (recorded only after the opening was made) | the payout belongs to the time before and is not booked; the claim was not owed on the start day after all: *Expenses to pay back* to *General fund*, on the start day while the first period is open, else today |
| … rejected | *Expenses to pay back* to *General fund* (day of the rejection): it was in the opening, it is no longer owed. Against the fund, not the result: the claim belongs to the time before, so the result of the new period stays untouched (e.g. a rejected claim of 15.00: the general fund grows by 15.00, the income statement shows nothing) |
| a payment or refund dated before the start is recorded only after the opening was made (e.g. an old statement imported later) | it is **added** to the opening: its open item against the *General fund*, on the start day while the first period is open, else today |
| an expense claim with a receipt from before the start is submitted only after the opening was made | as usual: the expense on the day of the approval – and it stays out of every opening made later, because it is booked |

**The example of the decision** (invented numbers; it is a test of Kasmin): invoice R12 of 300.00 to Alex Ash on 10.09.2026,
paid on 15.09.2026; the accounting starts on 19.10.2026; on 10.11.2026 the invoice is cancelled, on 05.12.2026 the money is paid
back.

| Day | Booking | Debit | Credit |
|---|---|---|---|
| 19.10. | opening: nothing is open (paid in full) | – | – |
| 10.11. | credit note of R12 | *Other income* 300.00 | *Receivables* (Alex Ash) 300.00 |
| 10.11. | the payment of 15.09. becomes a credit | *Receivables* (Alex Ash) 300.00 | *Credits* (Alex Ash) 300.00 |
| 05.12. | refund | *Credits* (Alex Ash) 300.00 | *Bank* 300.00 |

Result: the bank −300.00, the income of the period −300.00 (the cancellation), and Alex Ash has open items of 0 – receivables
0.00 and credits 0.00. (Before 0.33 the move of the old payment was not booked, and the open items showed −300.00 receivables and
−300.00 credits.)

More examples (also tests):

- **An invoice open at the start, paid later:** invoice of 250.00 in September, unpaid. Opening: *Receivables* (payer) 250.00 to
  *General fund* 250.00. Paid on 05.11.: *Bank* 250.00 to *Receivables* 250.00 – receivables 0.00, the general fund holds the
  250.00 that came in.
- **A credit at the start, used later:** invoice of 100.00 paid with 130.00 in September. Opening: *General fund* 30.00 to
  *Credits* (payer) 30.00. On 02.11. a new invoice of 80.00 is issued and the credit is used: *Credits* 30.00 to
  *Receivables* 30.00 – 50.00 are still open, the credit is 0.00, the bank does not move.
- **An expense claim approved before the start, paid later:** the first period was created in advance; Kim's receipt of 03.10.
  over 42.00 is approved on 10.10. – nothing is booked. On the start day the opening has *General fund* 42.00 to *Expenses to pay
  back* (Kim) 42.00. Paid out in cash on 05.11.: *Expenses to pay back* 42.00 to *Cash* 42.00. No expense is booked in the new
  period.

### Moving the start

The start can move only while the first period is open (then all periods are open). Kasmin then **makes the opening anew**: the
opening, what was added to it and what was booked from the start states are removed, and the opening is made again for the new
start – as if the first period had been created with it today.

- **Earlier** (*Change name and dates*, or a new period before the first one): the documents of the days that are now inside are
  booked on their days – a payment from before the old start with its current state in one booking, an expense claim of the old
  opening with its expense (and its payout) –, and what is older than the new start is the new opening. A payout or waiver from
  the new start on of a claim that is still part of the opening is booked as well (it was made while nothing was booked).
- **Later**: only while no document of the days in between is booked (the opening itself does not count); its documents then
  belong to the opening.
- Either way only while no fixed asset has a *book value at the start* (it is the value on the old first day); see
  [Fixed assets](fixed-assets.md#6-assets-bought-before-the-start-of-the-accounting).

### Limits and advantages

- The opening takes the documents **as they are when it is made**, not as they were on the start day: whether a payment is
  assigned, a credit or unclear has no date in Kasmin. If such a payment moved between the start day and the day the opening was
  made (e.g. an invoice from before the start was cancelled in that time), the opening already has the new state – the receivable
  of the cancelled invoice and the credit both appear on the start day, until the credit note is booked on its day. The final
  balances are right; create the first period on or before its start day to keep the start day exact.
- The expenses and income from before the start are not in Kasmin's results; only the open items and what you type in for the
  start are.
- An installation that started its accounting before 0.33 gets the opening on the next night (or with *Book missing documents*)
  – unless its first period is closed. If you typed in an opening of the open items by hand, reverse it first.
- Advantages: no opening of open items has to be typed in, and every later change of an old document is booked by itself – the
  open items per person, the bank and the result of the new period stay right without corrections by hand.

The dates of an **open** period can be changed later (*Change name and dates*): bookings belong to a period by their date, so they
move along, and the neighbouring period moves with it. Kasmin shows beforehand how many bookings will belong to another
period. Opening values are never stored but computed, so they are always right.

A **closed** period is locked: nothing with a date in it can be booked, changed or deleted. *Reopen* lists the periods
that are reopened with it – every later closed period, because their opening values change – and asks for a reason.

## Bookings

<a id="bookings"></a>

*Accounting → Bookings* (since package 19b) is the one list of all bookings – typed in or made by Kasmin from invoices,
payments, expense claims, supplier invoices and the closing. It opens with the [booking period](#booking-period) of the menu,
the newest booking first:

```text
 Origin     No.  Date        Text                  Receipt  Amount  Debit            Credit
 [typed]    214  01/03/2027  Shop                  B-17     42.50   > several (2)    Cash
                                                                      Food     30.00
                                                                      Material 12.50
 [invoice]  213  01/03/2027  Invoice R-2027-0012   R-2027…  450.00  Receivables      Income from events
 [bank]     212  28/02/2027  Bank fees February             3.90    Bank fees        Unclear payments
```

| Column | What it shows |
|---|---|
| **Origin** | a symbol for where the booking comes from (table below); a click opens the document – the invoice, the expense claim, the supplier invoice, the fixed asset … The tooltip names the target – *Open Invoice “R-2027-0012”* – and screen readers read out the same text (follow-up N1, 183B); without a document only the origin, e.g. *Typed in*. |
| **No.** | the number of the booking; numbers run over all years |
| **Date**, **Text**, **Receipt** | as booked; *Receipt* is the receipt number |
| **Amount** | the total of the booking (the sum of the debit side) |
| **Debit**, **Credit** | the accounts on each side. One account is a link to its **ledger** for the period of the booking. Several accounts on one side show as *several (2)*; a click unfolds them with their amounts, each again a link. |
| **Kind** | the kind of the booking in detail (e.g. *Deposit moved*); hidden by default, switch it on under the columns button |

| Origin | Symbol | Opens |
|---|---|---|
| Typed in | pencil | – (the receipt file is on the booking itself: *Show receipt*) |
| Invoice | document | the invoice (also credit notes) |
| Payment | banknotes | the invoice of the payment, else the list of the incoming payments |
| Refund | arrow back | the refunds |
| Expense claim | receipt | the expense claims, searched for the purpose (also payouts and donations) |
| Advance | hand | the advances, searched for the person (also returns and write-offs) |
| Supplier invoice | inbox | the supplier invoices, searched for the number (also their payments and cancellations) |
| Bank | bank building | the outgoing payments (an outgoing line booked on *Unclear payments*) |
| Fixed asset | truck | the fixed assets, searched for the asset (purchase booked from its form, depreciation, disposal) |
| Deferral | clock | the deposits for later events |
| Opening | flag | the opening balance sheet, or the document of an opened item |
| Closing | lock | the periods (closing, allocation, moves between cost centres) |

A link is only shown to whom may open the page it leads to; an auditor sees all of them but changes nothing there.

- **Search** finds the text, the receipt number, the number of the booking, the notes of the lines and the names and numbers of
  the accounts – e.g. *Food* finds every booking with a line on *Food*.
- **Filters:** *Period* (set to the booking period of the menu – remove it to see all years), *Origin*, *Kind*, *Event*,
  *Account*. **Sort** by number, date, receipt number or amount.
- **Columns** to show or hide with the columns button; **Views** saves filters, sorting, search and columns under a name (also
  shared with others).
- **Export** (Excel, CSV, PDF) takes what the list shows, all rows that match (up to 5,000; PDF 1,000); *Debit* and *Credit* are
  the names of the accounts, separated by commas (*Food, Material*), *Origin* its name.
- **Print** prints the list as shown – without the menu, the buttons and the filters; unfolded accounts stay unfolded. For a
  long list use *Export → PDF*, which has all rows.
- A **click on a row** shows the booking with all its lines, its origin with the link to the document, who booked it and when,
  and the receipt; there it is reversed when it may be (see below).

**Record a booking ▾** (roles that may edit *Finance*) offers every kind of booking at one place:

| Item | What happens |
|---|---|
| Simple booking | the form below on this page |
| Supplier invoice | *Bookings → Supplier invoices* opens with its form *Enter supplier invoice* ([Supplier invoices](supplier-invoices.md)) |
| Expense claim | *Expense claims & advances → Expense claims* with *Enter expense claim* ([Expense claims](expenses.md)) |
| Advance | *Expense claims & advances → Advances* with *Hand out advance* |
| Fixed asset | *Bookings → Fixed assets* with *Register asset* ([Fixed assets](fixed-assets.md)) |

The documents keep their own pages and checks (approvals, payouts, depreciation): the menu only leads there with the form open.
REST and MCP give the same per booking – `origin`, `source` (the document) and the accounts of each side, see
[API](api.md).

### A simple booking

*Accounting → Bookings → Record a booking → Simple booking*: date, text, receipt number and receipt (photo or PDF), and any number of lines –
e.g. one shop receipt for food and material paid in cash:

| Account | Debit | Credit |
|---|---|---|
| Food | 30.00 | |
| Material | 12.50 | |
| Cash | | 42.50 |

Income and expenses always get a cost centre; without one, the standard cost centre of the account or the standard cost
centre is taken. Numbers run over all years. A booking is never changed or deleted: **Reverse** books the same amounts on the
opposite sides, so everything stays traceable – on the day in the field *Date*, by default the day of the booking while its
period is open, else today (it needs an open period, like every booking). Typed-in bookings, fund transfers and typed-in
openings are reversed here; bookings of documents and the opening of the open items are corrected through the documents. A reversal takes every line back on the cost centre it is
on now: if the series of its event changed its cost centre since, on the new one ([Counter-bookings after a series changed its
cost centre](#counter-bookings-after-a-series-changed-its-cost-centre)).

**The receipt file** is always a file uploaded in the form: Kasmin keeps it in the folder of receipts and opens only files of
the receipt folders (typed bookings, expense claims, supplier invoices) as the receipt of a booking – never another private file
of the installation such as a backup or an import, also not when somebody sends a path of their own instead of an upload. A
booking with such a path is refused (*The receipt file must be a file uploaded for the receipt*), and a booking whose stored path
points elsewhere answers *not found*.

## The event of a booking

Every line of a booking can name the **event** it is for. Kasmin fills it in by itself and you can choose it in a typed booking:

| Where the line comes from | Its event |
|---|---|
| an invoice of an event, its credit note, a reminder fee for it | the event of the invoice – on every line, also the receivable |
| a payment, the move of a payment (credit, another invoice), a refund | the event of the invoices it pays – when they are all of one event; a payment for two events gets none. Only the money, the receivables and the credits get it: a part of a split payment booked on another account (e.g. 200.00 of 500.00 as a donation) is not for the event and stays without it |
| an expense claim, a flat rate, a receipt against an advance | the event of the claim – the expense, the payout, a donation |
| a supplier invoice, its payment, its cancellation | the event chosen when it was entered (*Event*, optional) |
| a typed booking | the one you choose on a line of income or expenses (optional) |
| an opening, a closing, an allocation, a depreciation, a fixed asset | none – they are about the year or a cost centre, not one event |

In a **typed booking** the field *Event* is on every line of income or expenses, and it offers only the events of the cost centre
chosen on the line (the cost centre of an event is the one of its series, see [A cost centre per event series](#a-cost-centre-per-event-series));
with no cost centre chosen, every event is offered and the line gets the cost centre of the event. An event of another cost centre is
refused, and so is an event on a line of money, receivables or another balance-sheet account. A reversal keeps the events.

```text
 Typed booking 12.03.2027 "Bread for the camp"
   Food     15.00  cost centre: (empty)   event: Summer camp 2027 ──► cost centre Summer camp (of its series)
   Cash             15.00
```

**Where you see it:** in the details of a booking (*Event: …* on the line), the filter *Event* of the bookings, the ledger (after
the text), the journal and the report pack, the export for the tax adviser (the last column *Event* / *Veranstaltung*), and in REST
and MCP (`event` with the public id and the title on every line; `GET /accounting/bookings?event=…`). The statistics of an event
take its costs from these lines (see [Dashboard and reports](dashboard-and-reports.md)), and a line for an event in a later period
is a deposit that Kasmin defers (see [Deposits for later events](#deposits-for-later-events)).

**Limits:** bookings made before 0.33 have no event. Fixed assets get none, because a tent serves many events: their purchase can
name one through its supplier invoice, their depreciation never does. A payment of invoices of two events names neither. An event that
bookings name cannot be deleted any more (archive it instead): its statistics and its deposits need it. The same holds while a supplier
invoice or an expense claim names it that is not booked yet (entered before the start of the accounting, a claim not decided): it books
with the event later.

## Cost centres

<a id="cost-centres"></a>

*Finance → Settings → Accounting → Use cost centres* (since N5; before in the global settings) is a toggle like *Use budgets* and *Use funds* (since the feedback round
02e; before, a button *Switch on cost centres …* at the top of the page). Switching it on opens the set-up with a preview (see
[Switching cost centres on later](#switching-cost-centres-on-later)); switching it off is saved with the page. Internally every booking always has a cost centre; there is always one
standard cost centre, *General*. Switched off, everything is booked on it and the field is hidden. It can be switched off again
only while there is just one cost centre and it carries its result.

A cost centre is **one over all years** and is **active or not per period**: a new period takes over the active ones, inactive
ones disappear from the selection but keep their bookings in earlier periods, and a project that comes back is simply activated
again – its fund carries on. Every cost centre is of one kind:

- **Carries its result**: at the closing its result goes into its fund.
- **Is allocated**: it has no fund; at the closing its costs are spread over cost centres that carry their result, by the
  allocation key of the period. Allocations never go to a cost centre that is allocated itself.

**Deleting** is not possible for the standard cost centre, while a key of an open period gives it an allocation, or while it has
bookings in closed periods (reopen them, or deactivate it instead). Its bookings are moved to another cost centre; typed-in bookings
in open periods can instead be deleted for good after typing the sentence Kasmin shows, e.g. *3 bookings shall be deleted for good.*
A backup is made before.

Everything that names the cost centre moves with the bookings: event series, instalments, membership types, lines of single
invoices, the start states of the opening, budgets, the standard cost centre of accounts – and the documents that book on it later:
expense claims, supplier invoices (their payments and a cancellation book the invoice's cost centre), fixed assets (depreciation and
disposal) and flat rates. Deleting *with* the bookings is refused while open documents still name it, e.g. *Documents that still book
name this cost centre (1 open expense claim, 1 fixed asset)*: they would otherwise book on the standard cost centre later. Move them
together with the bookings, or finish them first (decide the claim, dispose of the asset, delete the flat rate); finished documents
just lose the cost centre.

### A cost centre per event series

Every **event series** books on one cost centre, and every event of the series books on it – there is **no cost centre per
event**. *Events → Event series → New*: the field *Cost centre* suggests **New cost centre with the name of the series**; saving
creates it (it carries its result into the general fund and is active in every open period), or reuses the cost centre that
already has this name. Choose an existing one instead when two series belong to the same project.

```text
 series "Summer camp" ───────────────► cost centre "Summer camp"
   ├─ Summer camp 2027  ─┐               ▲
   ├─ Summer camp 2028  ─┼── invoices, expense claims, flat rates and supplier invoices of the event
   └─ Summer camp 2029  ─┘
 series "Alumni weekend" ────────────► cost centre "Alumni weekend"
 an event without a series ──────────► the standard cost centre of the account, else the standard cost centre
```

What a booking of an event lands on, in this order: the cost centre of the instalment or of the membership type (for fees),
then the one of the **series** of the event, then the standard cost centre of the account, then the standard cost centre.

**Why one per series:** the years of a project are compared on one cost centre and its fund collects them over the years; a
cost centre per event would make a new one every year. The statistics per event and the field *Event* on the lines of a booking
still tell the events of a series apart (see [The event of a booking](#the-event-of-a-booking)).

**Limits:** the field is only there while the accounting and cost centres are used; a series created before (or while they were
switched off) has none – choose one when editing it. Renaming a series does not rename its cost centre. **BREAKING (0.33):** the
cost centre of a single event is gone; the update gave a series without a cost centre the one of its latest event that had one.
REST and MCP refuse `cost_center` on an event and show the one of its series. Switched on later, Kasmin creates the cost centres
of the series for you (next section).

### Switching cost centres on later

While *Use cost centres* is off, everything is booked on the standard cost centre and a new series gets no cost centre. Switching
them on later moves booking lines, so it goes through a set-up dialog (since 0.42): switch on the toggle *Use cost centres* in the
accounting settings (since N5 for everybody who may edit the accounting settings; before administrators in the global settings). The setting is saved **only when the dialog is finished**:

```text
 Accounting                                     Set-up "Switch on cost centres"
 Use cost centres  [off] ── switched on ──▶    series ticked, preview …
                     ▲                          [Switch on] ──▶ saved, the page reloads with the toggle on
                     └──── [Cancel], Escape ────┘  nothing saved, the toggle springs back to off
```

Saving the page with the toggle on but without the dialog is refused (*Cost centres are switched on with the set-up …*).
Switching off has no dialog: switch the toggle off and save the page – allowed only under the rules above (just one cost
centre, which carries its result); otherwise the reason is shown at the toggle. The dialog shows

1. **the series without a cost centre**, each with a tick *Create a cost centre for these series* (all ticked) – with the name of
   the series, or the cost centre that already has that name;
2. **the preview:** per cost centre how many booking lines move and their sums – income, expenses and deposits still deferred.

Switching on then

- creates the cost centres ticked (they carry their result into the general fund and are active in every open period) and gives
  them to their series;
- **moves the booking lines with an event** of a series with a cost centre – from invoices, payments, expense claims, supplier
  invoices and typed bookings with an event – from the standard cost centre onto the cost centre of the series, in **open periods**,
  by one booking per period of the kind *Moved to another cost centre*, dated today (or on the last day of the period, never before
  the latest line it moves);
- leaves **lines without an event** (e.g. the insurance of the organisation) on the standard cost centre, and **closed periods**
  unchanged: their result and the funds stay as they were closed;
- writes the audit log (*cost centres switched on*, with the series, the bookings and the number of lines).

Example – period 2026 closed, 2027 open, two series without a cost centre; *Summer camp* is ticked, *Alumni weekend* not:

```text
 2027, all on "General" before                      after switching on (04.03.2027)
   Income from events  Summer camp 2027  −400.00      Income from events  Summer camp     −400.00
   Income from events  Alumni weekend     −50.00      Income from events  General          −50.00   (no cost centre: stays)
   Food                Summer camp 2027    100.00     Food                Summer camp       100.00
   Insurance           (no event)           50.00     Insurance           General            50.00   (no event: stays)
   Prepaid → Accommodation Summer camp 2028 200.00    Prepaid → Accommodation Summer camp 200.00   (deposit, moved later)
 2026 (closed): Income from events Summer camp 2026 −300.00 stays on "General"

 Preview: "Summer camp": 3 lines – income 400.00, expenses 100.00, deposits still deferred 200.00
 Booking 04.03.2027 "Moved to another cost centre":
   Income from events (General) 400.00 to Income from events (Summer camp) 400.00
   Food (Summer camp) 100.00 to Food (General) 100.00
   Prepaid → Accommodation (Summer camp) 200.00 to Prepaid → Accommodation (General) 200.00
```

Debit and credit stay equal on every account: the bank, the open items and the total result do not change, only the cost centre.
When the period of the camp of 2028 begins, the deposit goes into the result on *Summer camp*.

**Limits:** lines whose cost centre is not the standard one are left alone. A series not ticked keeps no cost centre: its events
book on the standard cost centre until you choose one when editing it – then its lines in open periods move onto it after a preview
([below](#a-series-that-gets-a-cost-centre-later)). Without an open period (e.g. the year is closed and the next one not created yet) nothing is moved:
deposits still deferred then stay on the standard cost centre and go into the result there. The **income and expenditure account
per cost centre** follows these moves (package 08, PR5): money with an event follows the cost centre of its series – what was paid
or received in the period of the move, and what is still open and paid later ([below](#income-and-expenditure-per-cost-centre-follows-the-moves)). REST: `GET /accounting/cost-centers/switch-on` (preview, `create` = ids of the series) and
`POST /accounting/cost-centers/switch-on`, scope `settings:write`; MCP `cost_centers_switch_on_preview`, `switch_on_cost_centers`.
`PATCH /settings` with `use_cost_centers` `true` only works while there is nothing to create or move (otherwise `422`).

### A series that gets a cost centre later

A series without a cost centre – created while cost centres were off and not ticked when they were switched on – books its events
on the standard cost centre. When it gets one later (*Event series → Edit → Cost centre*, package 08, PR2), Kasmin moves the booking
lines **with an event of the series** in **open** periods from the standard cost centre onto it, as switching on does: one booking per
open period (kind *Moved to another cost centre*), deposits still deferred included; lines without an event and closed periods stay.
The form shows the preview below the field and asks for a box before saving:

```text
Event series "Alumni weekend" → Edit → Cost centre: "Alumni weekend"
  This series books on the standard cost centre "General" so far. With the cost centre "Alumni weekend", 1 booking lines of its
  1 events in open periods move onto it (income 50.00, expenses 0.00, deposits still deferred 0.00). Closed periods stay as they are.
  [x] Yes, move 1 booking lines onto "Alumni weekend"            ── Save ──►  Income from events / General      +50.00
                                                                              Income from events / Alumni weekend −50.00
```

Nothing to move (no line in an open period): saved at once, without the box. The series is locked and read again when saving – a
double click or two people at once move the lines once; the audit log has `event.series_cost_center_assigned` with the bookings.
**Name and cost centre are saved together** (package 12c, 76B): the new name, a new cost centre *with the name of the series* and the
moves are one transaction – if moving is refused (e.g. a line came in between and the box was not ticked, or the period was closed
meanwhile), nothing is saved: the series keeps its old name and no new cost centre is left behind.

**From one cost centre to another** (package 12c, 73B): a series that **has** a cost centre and gets another one does the same – its
lines with an event in open periods on the **old** cost centre move onto the new one, after the same preview and box (before 12c
nothing moved). Lines without an event, closed periods and lines of its events on a third cost centre stay. Example: *Summer camp*
books on *Summer camp* and moves to *Camps*; in the open 2027 it has income 400.00, food 100.00 and a deposit of 200.00 for 2028:

```text
Event series "Summer camp" → Edit → Cost centre: "Camps"
  This series books on the cost centre "Summer camp" so far. With the cost centre "Camps", 3 booking lines of its 3 events in open
  periods move from "Summer camp" onto it (income 400.00, expenses 100.00, deposits still deferred 200.00). Lines on other cost
  centres and closed periods stay as they are.
  [x] Yes, move 3 booking lines onto "Camps"   ── Save ──►  one booking "Moved to another cost centre" in 2027:
        Income from events  Summer camp +400.00 / Camps −400.00
        Food                Summer camp −100.00 / Camps +100.00
        Prepaid expenses    Summer camp −200.00 / Camps +200.00   (the deposit goes into the result of 2028 on Camps)
```

The same cost centre again moves nothing. *A new cost centre with the name of the series* takes the one of that name if it exists
(as saving does), and the preview names it. REST: `PATCH
/event-series/{id}` with `cost_center` answers `422` with the preview (`moved`: `lines`, `income`, `expense`, `deferred`) until
`confirm` is `true`; MCP `update_event_series` with `confirm`. Scope `events:write`, as for deleting a series.

### Deleting a series

A series whose events book on its cost centre can be deleted since 0.42 (Q45) – with a dialog on its page (*Delete*), not in the list
with several at once. There is no cost centre per event, so the dialog asks **where the events go**:

| Choice | The events then | Their booking lines in open periods |
|---|---|---|
| *No series* (preselected) | have no series | move to the standard cost centre |
| another series, e.g. *Alumni weekend – cost centre "Alumni weekend"* | belong to that series | move to its cost centre |

The dialog shows the number of events and the lines that move with their sums, e.g. *3 events. In open periods 3 booking lines move
from "Summer camp" to "Alumni weekend" (income 400.00, expenses 100.00, deposits still deferred 200.00). Closed periods stay as they
are.* Deleting books one booking per open period (kind *Moved to another cost centre*), as switching on does, and writes the audit
log. The cost centre of the series stays – with its bookings of closed years and its fund; delete or deactivate it on its own if it
is no longer needed. The limits of switching on apply here too: without an open period nothing is moved; the income and expenditure account
per cost centre follows the moves (PR5). The cost centre of the series the events go into is
read when deleting (not when the dialog was opened); if that series was deleted meanwhile, nothing happens and Kasmin asks again.

```text
 series "Summer camp" ─── deleted, events into "Alumni weekend"
   Summer camp 2026 (closed period) ── lines stay on "Summer camp"
   Summer camp 2027 (open period) ──── Income, Food: "Summer camp" ──► "Alumni weekend"
   Summer camp 2028 (deposit) ──────── Prepaid → Accommodation: "Summer camp" ──► "Alumni weekend"
```

REST: `GET /event-series/{id}/deletion` (preview) and `DELETE /event-series/{id}`, both with `into`; scope `events:write`; MCP
`preview_event_series_deletion`, `delete_event_series`.

### Counter-bookings after a series changed its cost centre

A move (kind *Moved to another cost centre*) never changes the booking it moves: the invoice, the expense claim or the typed
booking keeps the cost centre it was booked on, and the move books the amount from the old cost centre onto the new one. Every
**counter-booking** of such a booking – a reversal, a credit note, *Cancel approval*, *Cancel the rest* of a supplier invoice, a
donation – therefore takes the amount back on the cost centre the line is on **now**, not on the one written in the booking
(package 15, 94A). Otherwise the old cost centre would end below zero and the new one would keep the cancelled amount:

```text
 10 Jul  typed booking: Material 120.00 on "Camp A" (series Camp) / Cash
 15 Jul  the series changes to "Camp B": move  Material  Camp A −120.00 / Camp B +120.00
 20 Jul  Reverse the booking of 10 Jul
                                   Camp A      Camp B
   on the cost centre of the booking:  −120.00     +120.00    wrong: both off, the total is right
   on the cost centre it is on now:       0.00        0.00    right (Kasmin since 0.66)
```

Kasmin follows the moves of the line from one to the next: the event and the account of the line, in the period of its booking,
every move **away** from its cost centre after the booking. A chain is followed to its end (A → B → C: taken back on C), also back
again (A → B → A: on A). A move **onto** the cost centre of the line (from another cost centre the series booked on) did not take the
line along – it is taken back where it is.

| Counter-booking | Where | What follows the moves |
|---|---|---|
| *Reverse* a typed booking, a fund transfer (REST `POST /accounting/bookings/{id}/reverse`, MCP `reverse_booking`) | [Bookings](#bookings) | every line with an event |
| Credit note of an invoice (*Cancel*, *Correct*, cancelling an event with its registrations) | [Invoices → Credit notes](invoices.md#credit-notes) | the income and the discounts |
| *Cancel approval* of an expense claim | [Expense claims](expenses.md#taking-back-an-approval) | the expense |
| Waiving a claim as a donation after the approval | [Expense claims](expenses.md#7-waiving-as-a-donation) | the donation goes onto the cost centre of the expense |
| *Cancel the rest* of a supplier invoice | [Supplier invoices](supplier-invoices.md#5-cancelling-the-rest) | the expense |
| Payout came back, cash payout cancelled, payment of a supplier invoice reversed, advance cancelled, disposal undone | – | nothing to follow: money, open items, lines without an event |

**Deposits** (lines for an event of a later period, on *Prepaid expenses* or *Deferred income*) are followed in the same way: a move of
the deposit still deferred (in the open period of the move), then the step into the result when the event begins, then the moves in
the period of the event. Example with an invoice of 200.00 for the camp of 2028, issued in 2027:

```text
 2027  invoice 200.00          Deferred income (Income from events) Camp A   −200.00
 2027  series → Camp B         Deferred income  Camp A +200.00 / Camp B −200.00
 2028  the camp begins         Deferred income  Camp B +200.00 / Income from events Camp B −200.00
 2028  series → Camp C         Income from events  Camp B +200.00 / Camp C −200.00
 2028  credit note             Income from events  Camp C +200.00                → A, B and C all 0.00
```

**Closed periods keep their result.** A move only moves lines of open periods (see above), so:

- a line moved **before** its period was closed is on the new cost centre; reversed in a later year (today, the old year is
  closed), the reversal goes there;
- a line of a closed period that was not moved – the series changed only after the closing – stays on its cost centre; its
  reversal (today) goes onto that cost centre too, not onto the one the series has now.

```text
 2027  typed 100.00 on A; series → B (moved); typed 50.00 on B; 2027 closed: Material B 150.00
 2028  series → C (nothing of 2027 moves)
 2028  both reversed (today)     Material B −150.00   → B 0.00 over both years, A and C untouched
```

**At the same moment as a change of the series (95A).** A booking that reads the cost centre of a series – approving an expense claim,
taking an approval back, a reversal, a credit note, cancelling the rest of a supplier invoice, a donation – first locks the series of
its event and reads the cost centre only then, inside its transaction. Changing the cost centre of a series (73B/76B) and deleting a
series lock it in the same order (the series first), so the two never wait for each other in a circle:

```text
 approval (Bo)                       series change (Toni, A → B)
 lock series "Camp" ───────────────► waits for the lock
 read cost centre: A, book on A
 save ─────────────────────────────► lock series, plan the moves: sees the expense on A, moves it onto B
                    or, the other way round:
 waits for the lock ◄──────────────── lock series, save B (nothing of the claim to move yet)
 lock series, read cost centre: B, book on B
```

Either way the expense ends on B and A on zero. Before 0.66 the approval read the cost centre before its transaction: in the short
moment between, the expense could land on A and stay there.

**"Please try again".** MariaDB and MySQL read without a lock from a *snapshot* of the transaction, taken at its first read – which
can be before the lock of the series was granted, i.e. before the change it waited for was saved. A plain read would then miss the
move: the counter-booking would go onto the old cost centre after all (MySQL), or a move would leave the booking it waited for on the
old one. So a counter-booking and a move lock the open periods and the numbering of the bookings first (no other booking is saved
until they are done) and check whether something was booked for the same event after their snapshot – a move (for a
counter-booking) or any booking (for a move). If so, **nothing is booked** and Kasmin says: *While this was being booked, something
was booked or moved for the same event (e.g. a new cost centre of its series). Nothing has been booked – please try again.* The
second attempt reads the books as they are. It only happens when two people work on the same event in the same moment. On MariaDB
from 11.6 the database itself can stop such a booking with *Record has changed since last read* – nothing is booked there either;
try again. The form of a series locks the series before it reads anything else, so a change of its cost centre normally just waits
for a booking in progress and then moves it along.

```text
 Cancel approval (Bo)                 series change (Toni, A → B)
                                      lock series, move the expense A → B, save
 read the booking (snapshot)
 lock series (waited) ─ lock numbering: a move of the camp after the snapshot?
   yes → "please try again", nothing booked
 second attempt: taken back on B → A 0.00, B 0.00
```

Limits: invoices, supplier invoices and payments that are **booked for the first time** take the cost centre of the series when the
document is booked (as before), without a lock of the series. A change of the series waits for such a booking once it holds the
numbering and then moves it along; one that read the old cost centre a few milliseconds before the change locked the numbering can
still land on the old cost centre – compare the cost centres in [Reports](#reports) after changing a series while documents are being
booked, and correct a line left behind with a typed booking. The cost centre an expense claim remembers when it is entered is not
changed by a move – its approval reads the series again ([Expense claims](expenses.md#5-approving-and-rejecting)).

## Funds

<a id="funds"></a>

Funds are also called **reserves** (in German *Rücklagen*, in an Austrian balance sheet often *zweckgebundene Rücklagen*). Think of
them as **pots**: each fund collects the results of the cost centres that carry their result into it, over the years, and money
moved to it by a decision of the board (*Move money to another fund*, e.g. to put money aside for new tents). A fund can become
negative after a year with a loss; the closing then shows a warning.

Funds are **optional**: *Finance → Settings → Accounting → Use funds* (only with cost centres). Switched off, all results go to the *General fund*,
the free equity. A fund can be assigned to a bank or cash account; Kasmin then compares the account with the sum of its funds and
shows the difference. A fund can be deleted when it holds nothing and no cost centre uses it.

## Allocation, step by step

1. **The administration has costs.** During the year there are costs that belong to no project: website, software, bank fees,
   postage – say **2,000.00**. They are booked on the cost centre *Administration*.
2. **The administration has no fund**, so it is *allocated* and must be at 0 after the closing: its costs are spread over the
   projects by the **key** of the period (*Periods → Allocation keys*).
3. **A key can hold fixed amounts.** For example: *the weekend pays a fixed 300.00, the youth group a fixed 100.00, the rest goes
   to the summer camp.* In a normal year: weekend 300.00, youth group 100.00, summer camp 2,000.00 − 400.00 = 1,600.00.
4. **Fixed amounts come first, then percentages of what is left; what is left then goes to the one "rest" cost centre or is
   shared in proportion to the income** of the cost centres marked so.
5. **The costs are smaller than the fixed amounts.** If the administration cost only **200.00**, the fixed amounts (400.00) would
   be more than the costs – the administration would end in the plus and the weekend would pay for the camp. Kasmin therefore
   **cuts every fixed amount in the same proportion** (here to one half: weekend 150.00, youth group 50.00, camp 0.00) and says so
   in its own message when closing. If you do not want that, cancel and change the key of this period. The next period takes over
   the key **as it was set**, not the cut amounts.
6. **The administration is in the plus** (e.g. after a large donation of 500.00 more than its costs): the fixed amounts pay nothing
   and get nothing; the surplus goes to the percentages and the rest – here the camp gets +500.00.

| Costs of the administration | Weekend (fixed 300) | Youth group (fixed 100) | Summer camp (rest) |
|---|---|---|---|
| 2,000.00 | 300.00 | 100.00 | 1,600.00 |
| 400.00 | 300.00 | 100.00 | 0.00 |
| 200.00 | 150.00 (cut) | 50.00 (cut) | 0.00 |
| surplus 500.00 | 0.00 | 0.00 | −500.00 (gets 500.00) |

Amounts are whole cents; what is left over by rounding goes to the largest share, so the sum is always exact. These examples are
tests of Kasmin.

## Budget

<a id="budget"></a>

A budget is the plan of a period: what each cost centre should earn and spend. It books nothing and can be changed at any time
while the period is open. Budgets are optional: they are only there while *Use budgets* is on ([below](#use-budgets)).
*Periods → Budget* plans every cost centre that is active in the period in **one of two ways**:

1. **Planned result** – one amount: income minus costs, so a planned loss is negative. Example: the administration plans −300.00.
2. **Budget per account** (*Add account*) – the planned amount of each income and expense account, as the income statement shows
   it: planned income and planned costs are both positive (food 2,000.00, not −2,000.00). The planned result of the cost centre is
   then **their sum: planned income minus planned costs**. The dialog shows it below the accounts; it cannot be typed in as well.

```text
Summer camp 2027, budget per account
  Income from events   9,000.00  (income)   ┐
  Food                 2,000.00  (costs)    ├──► planned result = 9,000.00 − 2,000.00 − 1,800.00 = 5,200.00
  Travel               1,800.00  (costs)    ┘
```

**Why two ways:** a small cost centre needs one number; a project like the summer camp is better planned per account – the board sees
early where it goes off plan (food more expensive than planned), and the plan of the next year can start from real figures.

Rules:

- **One way per cost centre and period.** Adding accounts to a cost centre with a planned result replaces it by the sum of the
  accounts. Taking all accounts out (or setting them to 0) lets you type in a planned result again. Through REST and MCP a planned
  result next to account budgets is refused, unless it is exactly their sum.
- Only **income and expense accounts** have a budget. In a cost centre planned per account, an account without a budget counts as
  planned with 0: everything booked on it is a difference.
- *Discounts given* is an income account that lowers the income: plan it negative (e.g. −150.00), as the income statement shows it.
- **Allocations** are booked at the closing on the expense account *Internal allocations*. To compare them, plan them there: the
  summer camp that bears the costs of the administration plans *Internal allocations* 300.00; the administration plans its costs
  (e.g. postage 300.00) and *Internal allocations* −300.00 – its planned result is 0.00, as its result is after every closing.
- A budget belongs to one period. A new period starts without one; the one of the previous period can be taken over (below).
- **Deleting a cost centre** moves its budget with its bookings to the cost centre you choose: account by account where both
  are planned the same way, as one planned result – the sum of both – where one is planned per account and the other with a
  planned result. The planned result of the two together stays the same.
- An account without bookings can still change its type; as an asset or liability account its budget no longer counts.
- **A closed period keeps its budget as it was closed** (P30, package 08): *Budget* shows it read only, with the hint *The period
  2027 is closed: its budget stays as it was closed*, and has no *Save*; REST and MCP (`save_budgets`, `copy_budgets`) answer `422`
  (*The period 2027 is closed. Reopen it first to change anything in it.*). A cost centre with a budget in a closed period cannot be
  deleted (its budget would move along). To correct it, reopen the period, change the budget and close it again – the
  reopening is in the audit log with its reason.

```text
2027 closed with "Summer camp: planned result 1,500.00"
   │
   ├── Budget → change to 1,200.00 ──────────────────► read only, nothing saved (REST/MCP 422)
   │
   └── Reopen 2027 (reason "Budget corrected") ──► Budget 1,200.00 ──► close 2027 again
```

### Taking over the budget of the previous period

A new period starts with **no budget** – Kasmin never copies one by itself, because last year's plan is rarely this year's. When it
fits as a start, take it over and change what is different:

- **When creating the period:** tick *Take over the budgets of the previous period* (off by default) in *Periods → New period*.
- **Later:** *Periods → Budget from previous period* in the row of the period. While taking over **overwrites no value** – the period
  has none, or only gets values where it has none, or has the same ones already –, it is taken over at once. When values of the period
  **change or go**, a dialog lists them and asks for the box *Yes, I want to overwrite N values*; without it nothing changes
  (P31, package 08). Only the values that really change count: up to five are listed directly as *cost centre / account: old → new*
  (*removed* for a value the previous period did not plan); with more, the first five and a line *… and N more* that opens the
  others on a tap (no hover – it works on the phone as well).

What is taken over: the planned results and the budgets per account of every cost centre that is **active in the new period**, as they
were planned – per account stays per account. Taking over **replaces the whole budget** of the period: also values the previous period
did not plan are removed. The previous period stays as it is. **Closed periods** cannot take over a budget (the button is not shown,
REST and MCP answer 422); reopen the period first. Every value that goes and comes is in the audit log, and the take-over itself as
`period.budgets_copied` (with the period it came from and the number of values).

Example (the budget of 2027 above, invented numbers):

```text
2027 (closed or open)                      2028 before            2028 after "Budget from previous period"
  Summer camp  Income from events 9,000.00   Administration −400.00   Summer camp  Income from events 9,000.00
               Food               2,000.00   Youth group     100.00                Food               2,000.00
               Travel             1,800.00                                         Travel             1,800.00
  Administration  planned result   −300.00                            Administration  planned result   −300.00
                                             = 2 values change ──► dialog: "These 2 values change:
                                                                 • Administration / Planned result: −400.00 → −300.00
                                                                 • Youth group / Planned result: 100.00 → removed
                                                                 [ ] Yes, I want to overwrite 2 values" ──► 4 values taken over
```

The youth group had 100.00 in 2028 and nothing in 2027: after taking over it has no budget. Had 2028 been empty – or had it held only
*Administration −300.00*, the same value as 2027 –, the four values would have been taken over without a dialog: nothing is
overwritten. Had 2028 planned eight accounts of the summer camp differently, the dialog would list five of them and *… and 3 more*;
the box then says *Yes, I want to overwrite 8 values*.

Through REST and MCP the same rule applies: `POST /accounting/periods/{period}/budgets/copy` (`copy_budgets`) answers **422 with the
number of values that change** (`values`) and their list (`changes`, see [API](api.md)) while `confirm_overwrite` is not `true`; with it, the
answer names `from`, `copied`, `replaced` (the values overwritten) and `changes`. `POST /accounting/periods` takes `copy_budgets: true` (`create_period`).

### Plan and actual

The report **Cost centres** shows the planned result of every cost centre next to its result after the allocation and the
difference (result − plan; positive = better than planned).

The report **Budget (plan and actual)** shows per cost centre – or for the one chosen – every income and expense account that has a
budget or bookings in the period, with plan, actual and difference, the totals of income and expenses and the result. Amounts are
shown as in the income statement (income and costs positive); the **difference is positive where it is better than planned**: more
income, fewer costs. Allocations count once they are booked (at the closing), the closing bookings do not. A cost centre with only a
planned result shows its accounts without a plan and compares the result.

Example (invented numbers): the summer camp is planned as above. Booked in 2027: participation fees 9,350.00 with 150.00 discounts,
food 2,140.00 and travel 1,800.00.

| Account | Plan | Actual | Difference |
|---|---|---|---|
| **Summer camp** | | | |
| *Income* | | | |
| Income from events | 9,000.00 | 9,350.00 | 350.00 |
| Discounts given | 0.00 | −150.00 | −150.00 |
| Total Income | 9,000.00 | 9,200.00 | 200.00 |
| *Expenses* | | | |
| Food | 2,000.00 | 2,140.00 | −140.00 |
| Travel | 1,800.00 | 1,800.00 | 0.00 |
| Total Expenses | 3,800.00 | 3,940.00 | −140.00 |
| **Result** | 5,200.00 | 5,260.00 | 60.00 |

Read: the camp took in 200.00 more than planned (more participants, minus discounts nobody planned) and spent 140.00 more on food –
all in all 60.00 better than planned. The report *Cost centres* says the same in one line: result 5,260.00, budget 5,200.00,
difference 60.00.

The same with the allocation: the summer camp also plans *Internal allocations* 300.00 (planned result 4,900.00), the administration
plans postage 300.00 and *Internal allocations* −300.00 (planned result 0.00). The administration spends 280.00 on postage; the
closing allocates them to the camp (key: the rest to the summer camp):

| Cost centre | Account | Plan | Actual | Difference |
|---|---|---|---|---|
| Summer camp | Internal allocations | 300.00 | 280.00 | 20.00 |
| Summer camp | Result | 4,900.00 | 4,980.00 | 80.00 |
| Administration | Postage | 300.00 | 280.00 | 20.00 |
| Administration | Internal allocations | −300.00 | −280.00 | −20.00 |
| Administration | Result | 0.00 | 0.00 | 0.00 |

Good to know:

- **Limitations:** a budget is per cost centre and period – not per event and not over several periods; it is only taken over into the
  next period when asked (above). Without cost centres there is one budget, the one of the standard cost centre.
- **Advantages:** nothing to type twice – the actual figures come from the bookings; the plan can be changed at any time without a
  trace in the books; the report can be exported as Excel, CSV or PDF for the board or the general assembly.
- REST and MCP: see [API](api.md) (`get_budgets`, `save_budgets`, `copy_budgets`, `get_report` with `budget`).

These examples are tests of Kasmin.

### Use budgets

*Finance → Settings → Accounting → Use budgets* switches the budgets on and off – next to *Use cost centres* and
*Use funds*, and like them only shown while the [accounting is used](#use-accounting-or-only-invoicing). A new installation has
them **off** unless the box *Budgets* was ticked in the [installer](../operations/installation.md#accounting); an installation of an earlier
version that has budgets keeps them **on** after the update, one without budgets has them off.

**Why a switch:** many organisations never plan a budget in Kasmin – they keep it in a spreadsheet or not at all. For them the
dialog, the button, the checkbox, the report and two empty columns are only noise. Switched off, nothing of the budgets is shown;
switched on, everything is there again.

| Use budgets | on | off |
|---|---|---|
| *Periods → Budget* and *Budget from previous period* | shown | not shown |
| *Periods → New period*: *Take over the budgets of the previous period* | shown (off by default) | not shown, nothing is taken over |
| Report *Budget (plan and actual)* | in the list of reports | not in the list |
| Report *Cost centres* | with *Budget* and *Difference* | without these two columns |
| [Report pack](#report-pack-for-the-audit) | with the budget when the period has one | without the budget |
| REST and MCP (`get_budgets`, `save_budgets`, `copy_budgets`, `get_report` with `budget`, `copy_budgets: true` when creating a period) | as described above | **`409`** with the reason (MCP: the error `HTTP 409`) |
| Budgets entered before | used | **kept**, only not shown |

```text
 2027: Use budgets on ──► summer camp planned 5,200.00, administration −300.00 (3 + 1 values stored)
          │ switch off
          ▼
 2028: no dialog, no report, no columns ──► the 4 values of 2027 stay in the database
          │ switch on again
          ▼
       report Budget 2027: plan 5,200.00, actual 5,260.00, difference 60.00 – as before
```

Good to know:

- **Switching is always possible**, in both directions and also with budgets: nothing is deleted, the budgets are only hidden.
- A cost centre deleted while budgets are off still takes its budget along to the cost centre you choose (see the rules above),
  so the budgets are complete when they are switched on again.
- Without the accounting budgets are off too, whatever the switch says; it is kept for when the accounting is switched on.
- The change is in the audit log as `accounting.budgets_changed` (category *Finance and accounting*) with the old and the new value
  and where it was changed (`global` in the admin interface, `api` through REST or MCP).
- REST and MCP: `use_budgets` in `GET|PATCH /settings` (`update_settings`), see [API](api.md).

## Deposits for later events

<a id="deferrals"></a>

A camp house is often booked one to three years ahead, with a deposit. Booked as an expense in the year it is paid, it would make
that year look worse and the year of the camp better than they are – and the fund of the camp would carry costs of the wrong year.
The same happens the other way round when families pay for an event of a later year. Kasmin therefore **defers** such amounts by
itself:

- A line on an **expense account** whose **event** starts after the end of the period of the booking is booked on the system account
  **Prepaid expenses** (an asset) instead. A line on an **income account** goes on **Deferred income** (a liability). The line keeps its
  real account, its cost centre and its event (the journal shows *Prepaid expenses → Accommodation*).
- On the **first day of the period of the event** – as soon as that period exists – Kasmin moves it to the real account and cost
  centre: one booking per event, of the kind *Deposit moved*, made by the system, dated on that first day. The result, the fund and
  the statistics of the event then have it in the year of the event.

It does not matter where the line comes from: a supplier invoice or an expense claim with the event, a typed booking with the event
on an expense line, an invoice for the event. Without an event nothing is deferred – choose the event (see
[The event of a booking](#the-event-of-a-booking)).

### The example: a deposit of 1,000.00 two years ahead (a test of Kasmin)

Periods are calendar years. *Summer camp 2029* starts on 22 July 2029, its series books on the cost centre *Summer camp*.

```text
 2027                              2028                       2029
 ──┬───────────────────────────────┬──────────────────────────┬──────────────────────────────────────
   │10.03. supplier invoice 1,000   │ nothing moves: the       │01.01. Kasmin moves the deposits
   │       Prepaid expenses 1,000   │ period 2029 does not     │       Accommodation 1,000 (Summer camp)
   │         → Accommodation        │ exist yet                │         to Prepaid expenses 1,000
   │       to Payables 1,000        │                          │       Deferred income 400 to
   │15.03. paid from the bank       │ closing 2028:            │         Income from events 400
   │15.11. invoice to a payer 400   │  still deferred          │22.07. the camp
   │       Receivables to           │                          │31.12. closing 2029: both in the result
   │       Deferred income 400      │                          │       of 2029, the fund of the camp
   │closing 2027: result 0          │                          │       carries them
   │       balance sheet: prepaid   │                          │
   │       1,000, deferred 400      │                          │
```

| Day | Booking | Debit | Credit |
|---|---|---|---|
| 10.03.2027 | supplier invoice *Hillside Lodge* with the event | *Prepaid expenses* (→ Accommodation, Summer camp) 1,000.00 | *Payables to suppliers* 1,000.00 |
| 15.03.2027 | payment | *Payables to suppliers* 1,000.00 | *Bank* 1,000.00 |
| 15.11.2027 | invoice to a payer for the camp 2029 | *Receivables* 400.00 | *Deferred income* (→ Income from events) 400.00 |
| 01.01.2029 | deposit moved (Kasmin) | *Accommodation* (Summer camp) 1,000.00 | *Prepaid expenses* 1,000.00 |
| 01.01.2029 | deposit moved (Kasmin, same booking) | *Deferred income* 400.00 | *Income from events* (Summer camp) 400.00 |

Result: the income statements of 2027 and 2028 have neither the 1,000.00 nor the 400.00; their balance sheets show *Prepaid
expenses* 1,000.00 and *Deferred income* 400.00. 2029 has the expense and the income, and the statistics of *Summer camp 2029* count
the 1,000.00 as accommodation. In this example the period 2029 was created on 5 January 2029: creating it moved the deposits at once,
dated 1 January. Created in advance (e.g. in November 2028), the nightly run moves them on 1 January.

### When Kasmin moves them

| Situation | What happens |
|---|---|
| The period of the event exists and its first day has come | moved by the nightly run, by *Book missing documents*, by creating the period – and at the latest by the **closing** of that period, which moves what is due before it books anything |
| The period of the event does not exist yet | they wait; the page *Deposits* says *when its period is created* |
| The event is **moved** before they were moved | they follow the new date (nothing is booked) |
| The event is moved into a period that **has begun** (or into the year of the payment) | moved at once, dated on the first day of that period – never before the latest booking of the deposit |
| The event is **postponed** into a later period after they were moved | the move is taken back, dated today (*Deposit … deferred again*), and they wait for the new period |
| The event is **postponed** into a later period after income or expenses were booked with it **straight into the result** (the event was in the period of the booking then) | they are deferred in their period – dated today, or on its last day if today is later, never before the latest of them – (kind *Deferred: event postponed*) and wait for the new period like a deposit; moved back into that period, they are moved back. Only open periods: a closed period keeps its result |
| The event is **cancelled** | since 0.42 the dialog of cancelling asks *Book deposits into the result now?* with a tick per deposit and holds the others ([Calendar → Deposits of a cancelled event](calendar.md#deposits-of-a-cancelled-event)); held, Kasmin no longer moves them, *Take place after all* takes the hold back. Also by hand: *Accounting → Bookings → Deposits → Hold*. A refund booked **with the event** while it is still in a later period takes the deposit back by itself (the credit goes on *Prepaid expenses* too). What is lost: **Book into the result now** (date and reason) – on the real account and cost centre, final |
| A booking for an event whose period has begun already (an old receipt booked late) | deferred in its own year and moved at once into the year of the event |

*Accounting → Bookings → Deposits* lists every event with something deferred: the amounts on both accounts, the day they will be moved and the
hold. The **closing preview** shows *Deposits moved into this period* (booked, or *when closing*) and *Deposits deferred into later
periods*, and warns when an event of the period is held.

**Corrections go through the documents**, as always: the credit note of a deferred invoice is deferred as well (or, once the
deposits were moved, takes the income back in the year of the event), the reversal of a typed booking goes back through the real
account. Nothing is typed in on the two system accounts – Kasmin keeps them.

### Limits and advantages

- **Advantages:** the result of every year, the funds and the statistics per event are right without any booking by hand; the
  balance sheet shows the claim (prepaid) and the obligation (deferred income) in between.
- **Only with an event:** the event must exist when the deposit is booked – create the event of the year after next early, as a
  draft. A deposit booked without the event is an expense of its year.
- **Cash basis (since 0.42):** the income and expenditure account counts money when it moves: the deposit is money that left in 2027,
  so it is **expenditure of 2027** on the account it goes into the result on (*Accommodation*, cost centre *Summer camp*) – a deposit
  received is income of the year it comes in. The deferral stays in the balance sheet, the statement of assets, the journal and the
  statistics of the event; see [Deposits on a cash basis](#deposits-on-a-cash-basis).
- **Dates of periods:** if the dates of a period are changed after Kasmin moved deposits into it, the move keeps its day.
- Documents from before the start of the accounting are not deferred (they belong to the time before, see the opening). Fixed
  assets, allocations and closings are never deferred.
- REST and MCP: `GET /accounting/deferrals` (`list_deferrals`), `POST /accounting/deferrals/{event}/hold` with `hold` true or false
  (`hold_deferrals`), `POST /accounting/deferrals/{event}/write-off` with `date` and `reason` (`write_off_deferrals`; also needs `approvals:decide`, 0.42); every line of a
  booking has `real_account`; the closing preview has `deferrals` with `moved` and `carried`.

### Membership fees for a later period

Since package 17 a membership fee names its period (a month, quarter, half year or year, see
[Memberships](memberships.md#the-fee-interval)). An invoice made **before its period**, whose period lies in a **later accounting
period** than the day of the invoice, is deferred the same way – without an event: the income goes on **Deferred income** with the
first day of the fee period, and Kasmin moves it to the income account of the membership type (and its cost centre) on the **first
day of the accounting period** of that day, one booking per day, kind *Deposit moved*, text *Membership fees for the period from
01/01/2028 moved into its accounting period 2028*. The nightly run, *Book missing documents* and the closing move them, as for events.

```text
 periods are calendar years; monthly fee 10.00, invoiced 5 days before the month

 27.12.2027  invoice "Membership fee January 2028"   Receivables 10.00 to Deferred income 10.00 (→ Membership fees, from 01.01.2028)
 26.11.2027  invoice "Membership fee December 2027"  Receivables 10.00 to Membership fees 10.00   (same accounting period: income at once)
 31.12.2027  closing 2027: the January fee is on the balance sheet (Deferred income 10.00), not in the result of 2027
 01.01.2028  Kasmin moves it                         Deferred income 10.00 to Membership fees 10.00
```

- Nothing is deferred when the fee period lies in the accounting period of the invoice – with periods from October to September a
  January fee invoiced in December is income of that period at once.
- A **credit note** before the move is deferred on the same day and takes the deferral back; after the move it takes the income
  back in the period of the fee.
- The move waits while the accounting period of the fee does not exist (create it in time); the joining fee and invoices of
  membership fees from before package 17 (a whole year without days) are never deferred.
- The page *Deposits* and the preview of the closing show the deferred membership fees as a row of their own per first day of their
  period – *Membership fees from 01/01/2028*, with the day they are moved (since 154B, package 19); REST: `membership_fees` in
  `GET /accounting/deferrals` and in the preview of the closing.

## Closing

*Periods → Close* first shows a preview: per cost centre the result, the allocation and the result after it; per fund the value
before, the result and the value after; and every warning (cut fixed amounts, a cost centre with income that is in no key, a fund
that becomes negative, an event of the period whose deposits are held); the deposits moved into the period and those deferred into
later ones (see [Deposits for later events](#deposits-for-later-events)). Errors (an allocated cost centre without a key, an earlier
period still open) block the closing. Closing first moves the deposits for events of the period into it, then books the depreciation
and the allocations, carries every result into its fund, sets income and expenses back to 0 and locks the period. Periods are closed
in the order of their dates.

What the closing books is worked out once more **at the moment it locks the period**, not taken from the preview: a booking made in
between – by another person, an import or the nightly run – is depreciated, allocated and carried into the fund like every other one.
While a closing runs, bookings into the period wait for it and are then refused (the period is closed); a closing waits for the bookings
in progress.

## Balances of bank and cash

<a id="money-accounts"></a>

The page *Accounting → Bank and cash accounts* is gone since package 19 (its old address leads to the page of the bank import):

| Before on *Bank and cash accounts* | Now |
|---|---|
| the balance of every bank and cash account | *Accounting → Overview* ([chart of accounts](#chart-of-accounts)), balance sheet, group *Cash and bank* of the assets |
| the ledger of an account | a click on the account in the overview, or on an account in the list of the bookings |
| the balance on the bank statement to compare, the funds assigned to an account, the unclear payments | *Accounting → Bank → Incoming payments*, the page of the **bank import**: the box *Bank and cash accounts* above the list |

On the page of the payments, the box *Bank and cash accounts* shows per bank and cash account the balance today; type in the
**balance on the bank statement** (as you type amounts: `5700`, `5.700,00` or `5,700.00`) and it says whether it matches or how
much the difference is. With funds it lists the funds
assigned to the account. *Ledger* opens all lines of the account with the running balance.

The bank import matches the lines of the statement with the bookings: incoming money with the invoices, outgoing money with the
payouts already booked (*Accounting → Bank → Outgoing payments*) – see [Bank reconciliation](bank-reconciliation.md).

The balance of a bank account matches the statement also while payments are not assigned yet: every imported payment is booked
on the day it was paid, the ones nobody has assigned yet against the system account **Unclear payments** (see
[Invoices and payments → Unclear payments](invoices.md#unclear-payments)). Below the accounts the box shows how much is still
unclear and how many payments wait. Nothing is typed in on *Unclear payments* by hand.

## Reports

<a id="reports"></a>

*Accounting → Reports*:

| Report | Shows | Of |
|---|---|---|
| Balance sheet | assets, liabilities and equity (funds and the result not closed yet), by the groups of the chart | a day |
| Income statement | income and expenses per account by the groups of the chart, optionally of one cost centre | a period |
| **Income and expenditure account** | money that came in and went out, by what it was for (cash basis) – see below | a period |
| **Statement of assets** | assets and debts by the groups of the chart, net assets and the funds – see below | a day, optionally compared with a second day |
| Cost centres | income, expenses, allocation, result – with [budgets](#use-budgets) also budget and difference | a period |
| **Budget (plan and actual)** – only with [budgets](#use-budgets) | plan, actual and difference per income and expense account, the totals and the result per cost centre, optionally of one cost centre – see [Plan and actual](#plan-and-actual) | a period |
| Statement of funds | opening, result, transfers, end – provisional while the period is open | a period |
| Ledger | all lines of an account with the running balance | from – to |
| Open items | what people owe and what is owed to them, per person (confidential), with the unclear payments as *not assigned yet* | a day |
| **Open advances** | every advance handed out by the day with what is still open of it on that day: person (confidential), handed out on, purpose, amount, open, and the total – from the books (receipts, returns and write-offs up to the day) | a day |
| **Journal** | every booking of the period with its lines (confidential) | a period |

**By the groups of the chart (package 19).** Balance sheet, income statement, income and expenditure account, statement of
assets and budget list the accounts under their [groups](#groups), each group with a line *Total &lt;group&gt;*, then the total of
the type:

```text
 Expenses
   Events
     Accommodation                 4,200.00
     Food                          1,300.00
   Total Events                    5,500.00
   Administration
     Insurance                       400.00
   Total Administration              400.00
 Total Expenses                    5,900.00
```

Every report can be downloaded as Excel, CSV or PDF; every download is recorded in the audit log. The journal comes as a PDF in
aligned columns of plain text instead of a table: a year has a few thousand lines, and as a table the PDF would need more memory
than a small web hosting gives.

**A long journal comes in parts (since 0.45).** One PDF holds at most about **12,000 printed lines** – about 3,000 bookings of
three lines, about 15 seconds and 80 MB on a small web hosting. A longer journal is printed in **parts by whole days** (a day
is never split): the page shows *Part* next to the buttons (*Part 2: 01/04/2026 – 30/06/2026*), PDF prints the chosen one; each
part has its own title ("Journal 2026, part 2 of 4 (…)"). The sums run on from part to part, as on the pages of a paper
journal: part 2 and later start with *Brought forward from the parts before*, every part ends with *Total of this part* and
*Carried forward to the next part* – the last part with the *Total* of the whole period:

```
Part 1 (Jan–Mar)                       Debit     Credit
  … bookings …
  Total of this part                 10,000.00  10,000.00
  Carried forward to the next part   10,000.00  10,000.00
Part 2 (Apr–Jun)
  Brought forward from the parts before 10,000.00 10,000.00
  … bookings …
  Total of this part                  4,000.00   4,000.00
  Total                              14,000.00  14,000.00   (last part: the whole period)
```

Excel and CSV always have the whole journal.
Example: 10,000 bookings of three lines (about 50,000 printed lines) → 4–5 parts of about 15 s each; as one PDF they took
several minutes and more than 256 MB. The **report pack** then contains every report but lists the parts instead of the
journal ("The journal of this period is long: it is printed in 5 parts …"). REST: `?format=pdf&part=2`, the header
`X-Journal-Parts` says how many.

The page shows at most **1,000 rows** of a report (a note says how many there are); the downloads have all of them – the
journal of 10,000 bookings as a page needed more memory than a small web hosting gives.

Two more buttons at the top of the page: **Report pack (PDF)** for the audit and **Export for the tax adviser** – both below.

## Income and expenditure account and statement of assets

### Which statements does an organisation need?

That depends on the country and on the size of the organisation. For **associations in Austria** (Vereinsgesetz 2002), as we
understand the law:

| Size | Statements | In Kasmin |
|---|---|---|
| Ordinary income **or** ordinary expenses up to 1 million euros – most associations | an **income and expenditure account** with a **statement of assets**, within five months after the end of the financial year (§ 21) | *Income and expenditure account*, *Statement of assets* |
| More than 1 million euros in two financial years in a row | from the following year an **annual financial statement**: balance sheet and income statement (§ 22) | *Balance sheet*, *Income statement* |
| More than 3 million euros in two financial years in a row (or more than 1 million euros a year of donations collected from the public) | an **extended annual financial statement** with notes, **audited** by an auditor (§ 22) | balance sheet and income statement as the basis; the notes and the audit are outside Kasmin |

The auditors of the association (*Rechnungsprüfer:innen*) check the finances within four months after the income and expenditure
account is ready (§ 21) – the [report pack](#report-pack-for-the-audit) is made for that.

**Please confirm with your tax adviser** which statements you need: the thresholds above are our reading of the law and can
change, tax law (e.g. VAT) has rules of its own, and other countries have other rules and thresholds – in Germany and Switzerland,
too, it depends on the legal form, the size and whether the organisation runs a business. Kasmin always has all four statements, so
you can hand in what is asked for.

### Income and expenditure account: money in, money out

The income and expenditure account counts **money when it moves** (cash basis): what came into and went out of the bank and cash
accounts in the period, and what it was for. Kasmin does not need a second set of bookings for it – it is derived from the normal
double-entry bookings:

```text
 a booking that moves money on a bank or cash account
   │
   │  what was it for? – the other lines of the booking:
   │
   ├─ an income or expense account ............ that account (with its cost centre)
   ├─ an open item: an invoice, an expense
   │  claim, a credit, an advance .............. what the open item stands for – Kasmin follows it
   │                                             back to the booking that made it
   ├─ another bank or cash account ............ a transfer between own accounts: left out
   └─ equipment, a loan, the equity ........... "other receipts and payments" with that account
```

**Following open items back.** An invoice books the receivable of the payer against its income lines; the payment then books the
bank against the receivable. The payment line only says "receivables", so Kasmin looks at what the receivable of this invoice
stands for:

```text
 1 April: invoice 2027-014 (Alex Ash)            15 April: payment of 400.00
 Receivables  Alex Ash        400.00   debit      Bank                    400.00   debit
   Income from events         450.00   credit       Receivables Alex Ash  400.00   credit
   Discounts given             50.00   debit        (receipt: 2027-014)
            │                                                │
            └──────── the open item "2027-014" ──────────────┘
                                   │
                                   ▼
   income and expenditure account:  Income from events  +450.00,  Discounts given  −50.00
```

The same way, the payout of an expense claim is an expense of the account and cost centre the claim was approved on, and the refund
of a cancelled invoice takes back the income of that invoice.

**Money that waits in an open item** – an advance handed out, a person paying in advance (a credit), a payment not assigned yet (on
*Unclear payments*) – first stays with its account. When the open item is settled later in the same period, the money takes the categories of what settled
it:

```text
 1 June: advance of 300.00 by transfer       20 August: receipts for food 250.00      20 August: 50.00 back in cash
 Bank −300.00  ──▶  "Advances"  ───────────▶ settle 250.00 of the advance  ─────────▶ settles the rest of 50.00
                                             → the 300.00 of June are now             → +50.00 and the last −50.00
                                               Food −250.00 and Advances −50.00          of June cancel out
 result in the account of the year:  Food  250.00 expenditure, nothing under "Advances"
```

**Other receipts and payments** are money movements that are neither income nor expenditure: a credit of a payer that is not used
yet, an advance that is not settled by the end of the period, a loan, the purchase of equipment kept as an asset, and in the first
year the payments of other open items from before the start of the accounting (e.g. *Credits from before the start*). They have their
own section, so that the account always adds up:

> money at the start + income − expenditure ± other receipts and payments = money at the end

The last line, *Check (must be 0)*, shows exactly that. Opening bookings are no movement: their money counts as the money at the
start. With a **cost centre** chosen, the report shows only the income and expenditure of that cost centre (money is not kept per cost
centre, so the money and the other receipts and payments are left out).

#### Income and expenditure per cost centre follows the moves

Since package 08 (PR5) **money with an event follows the cost centre of its series**: when the booking lines of events move onto
another cost centre – cost centres switched on later, a series that gets a cost centre later, a series deleted –, the money of those
events moves with them in the income and expenditure account per cost centre: what was paid or received in the period of the move,
and what is still open (an invoice paid after the move counts on the new cost centre). Money without an event (a typed booking of
the organisation) stays. So the income and expenditure account per cost centre shows the same cost centre as the income statement.
The total of all cost centres does not change; closed periods stay as they were closed (moves are booked only in open periods).

```text
 1 Mar 2027  invoice camp 2027: 400.00 (cost centres off: "General")
 4 Mar       paid 300.00; food 100.00 paid in cash
 4 Mar       cost centres switched on, "Summer camp" for the series ── the lines move: Income 400.00, Food 100.00
 1 Apr       paid 100.00
 Income and expenditure 2027, cost centre "Summer camp":  Income from events 400.00 (300.00 + 100.00), Food 100.00
 Income and expenditure 2027, cost centre "General":      only what has no event (e.g. insurance 50.00)
```

### Example: one year, two views

A small association, period 1 January – 31 December 2027:

1. 1 January: 1,000.00 on the bank from before the start (opening booking).
2. 1 February: insurance of 120.00 paid from the bank.
3. 10 March: three membership fees of 50.00 invoiced; two are paid on 20 March, one is still open at the end of the year.
4. 1 April: the summer camp, 450.00 with a sibling discount of 50.00 – invoice of 400.00, paid on 15 April.
5. 1 June: an advance of 300.00 by transfer for the food of the camp; 20 August: receipts for 250.00, 50.00 come back in cash.
6. 10 July: a donation of 200.00.
7. 1 December: an expense claim for material of 80.00 is approved; it is paid back on 15 January 2028.

| | Income statement (accrual) | Income and expenditure account (cash) |
|---|---:|---:|
| Membership fees | 150.00 | 100.00 |
| Income from events | 450.00 | 450.00 |
| Donations | 200.00 | 200.00 |
| Discounts given | −50.00 | −50.00 |
| **Total income** | **750.00** | **700.00** |
| Food | 250.00 | 250.00 |
| Material | 80.00 | – |
| Insurance | 120.00 | 120.00 |
| **Total expenses / expenditure** | **450.00** | **370.00** |
| **Result / surplus** | **300.00** | **330.00** |

The income and expenditure account goes on: money at the start 1,000.00 (bank), money at the end 1,330.00 (bank 1,280.00, cash
50.00), check 0.00. The difference of 30.00 between the two results is exactly what is still open: the membership fee that is not paid
yet (−50.00) and the material that is not paid back yet (+80.00). In 2028 the 80.00 are expenditure of 2028, the account of 2027 stays
as it is.

| | Income and expenditure account | Income statement |
|---|---|---|
| Counts | money that came in or went out | what was earned or used up, paid or not |
| A fee invoiced in December, paid in January | next year | this year |
| An expense claim approved in December, paid back in January | next year | this year |
| Equipment for 1,200.00 kept as an asset | 1,200.00 under other payments when paid | its depreciation over the years |
| Goes together with | the statement of assets | the balance sheet |

### Deposits on a cash basis

A [deposit for a later event](#deposits-for-later-events) is **expenditure or income of the year the money moves** in the income and
expenditure account (since 0.42, Q37) – on its real account and cost centre, the account it goes into the result on later. That is
the cash principle (*Zufluss-Abfluss-Prinzip*): what is paid in a year is expenditure of that year, what comes in is income of that
year. Kasmin books internally always double-entry; the income and expenditure account is only a view of the money – **no switch**,
both views are always there:

| View | Deposit of 1,000.00 paid in 2027 for the camp of 2029 |
|---|---|
| Income and expenditure account 2027 | *Accommodation* (Summer camp) 1,000.00 expenditure |
| Income and expenditure account 2029 | nothing – no money moves when Kasmin moves the deposit into its period |
| Balance sheet / statement of assets 31.12.2027 and 2028 | *Prepaid expenses* 1,000.00 |
| Income statement 2027 / 2029 | – / *Accommodation* 1,000.00 |
| Journal | the deposit on *Prepaid expenses → Accommodation*, the move on 1 January 2029 |
| Statistics of *Summer camp 2029* | *Accommodation* 1,000.00 |

The example of [Deposits for later events](#the-example-a-deposit-of-100000-two-years-ahead-a-test-of-kasmin), with 200.00 of food
for 2029 paid in cash on 1 April 2027 and the invoice of 400.00 paid on 20 November 2027:

```text
 Income and expenditure account 2027                     Income statement 2027
   Income from events (Summer camp)      400.00            Income from events          –
   Accommodation (Summer camp)        −1,000.00            Accommodation               –
   Food (Summer camp)                   −200.00            Food                        –
   surplus or deficit                   −800.00            result                    0.00
                                                         Statement of assets 31.12.2027
                                                           Prepaid expenses       1,200.00
                                                           Deferred income          400.00
 Income and expenditure account 2029                     Income statement 2029
   (the move of 01.01.2029 is no money)                    Accommodation          1,000.00
                                                           Food                     200.00
                                                           Income from events       400.00
```

Over the years both views come to the same sum (−800.00); they only put it into different years. Chosen with a cost centre, the
income and expenditure account shows the deposits on the cost centre of their series: a move in the period they were paid in takes
them along (PR5, [above](#income-and-expenditure-per-cost-centre-follows-the-moves)); paid in an earlier period, they stay there. A refund of a deposit (e.g. the camp house
pays it back after a cancellation) is money that comes back: it reduces the expenditure of the year it comes in.

**Have your tax adviser confirm this treatment** when checking the export (see [Export for the tax adviser](#export-for-the-tax-adviser)):
it is our reading of the cash principle for associations in Austria.

**Closed periods stay as they were presented.** Before 0.42 deposits stood under *other receipts and payments* (a supplier invoice
as *Payables to suppliers*, a typed booking as *Prepaid expenses*). A period that was already **closed** when the update to 0.42 ran
keeps exactly that view – a closing that was presented never changes. Periods that were open then, and every period created later,
show deposits as expenditure or income. The bookings themselves are the same either way; a closed period reopened later keeps its
earlier view.

| Period at the update to 0.42 | Deposit of 1,000.00 paid in it |
|---|---|
| closed (e.g. 2026) | *other receipts and payments*: *Payables to suppliers* −1,000.00 – as presented |
| open (e.g. 2027) or created later | *Accommodation* 1,000.00 expenditure |

**The year of the update:** a deposit paid in a period that was already closed then, for an event of a later period (the usual
case: paid in autumn 2026 for the camp of 2027), stands in the closed year as *other receipts and payments* and – as on a cash
basis no money moves when it goes into the result of 2027 – in no later income and expenditure account as income or
expenditure. Over the years the sums of income and expenditure then differ from the income statement by such deposits. Note it
for the tax adviser; from the deposits paid after the update on, both views come to the same sum again.

### Statement of assets

The statement of assets lists on a day what the organisation **has** and what it **owes**:

- **Money:** every bank and cash account;
- **Receivables and other assets:** open invoices, advances not settled, equipment and every other asset account;
- **Debts:** expenses to pay back, credits, liabilities, loans and every other liability account;
- **Net assets** = assets − debts;
- **Funds and equity:** what the net assets are for – the funds, other equity accounts and the result not closed yet. Net assets and
  funds are always equal; *Check (must be 0)* shows it.

*Compare with* adds a second day, e.g. the day before the period started, as a second column. In the example above, on
31 December 2027: bank 1,280.00, cash 50.00 (money 1,330.00), receivables 50.00 (total assets 1,380.00), expenses to pay back 80.00
(debts 80.00), net assets 1,300.00 = General fund 1,000.00 + result not yet closed 300.00.

The **balance sheet** has the same numbers in the formal arrangement of double-entry bookkeeping (assets = liabilities + equity);
the statement of assets arranges them as the Associations Act expects them next to an income and expenditure account. Use the one
your organisation needs (see the table above).

### Limits

- **Part of a document paid:** when a booking pays only part of an open item, the part is split in proportion – a payment of 200.00
  on the invoice of the example counts as 225.00 income from events and −25.00 discount. A payment that names no document (typed in
  without a receipt number) is split over all open items of the person in proportion.
- **Money that waits beyond the period:** an advance or a credit that is settled only in a later period stays under *other receipts
  and payments* (e.g. *Advances*) in the year the money moved – the report of a closed period never changes afterwards. Settle
  advances before the end of the period if you want their receipts shown as expenditure.
- **Equipment and loans** stay with their account under other receipts and payments; a depreciation is never expenditure. If you want
  small equipment as expenditure, book it on an expense account.
- **Invoices from before the start (cash basis):** an invoice issued before the start of the accounting and paid afterwards is
  **income in the year the money comes in**, on the income account and cost centre of its lines – as if it had been booked. Only what
  was open on the start day counts: the invoice less its payments and credit notes from before the start. The income statement is not
  changed (the income belongs to the time before the start; the opening books the receivable against the general fund).

  ```text
  Sept. 2026  invoice R12: Income from events 200.00 + Membership fees 50.00 = 250.00   (before the start: not booked)
  19.10.2026  start of the accounting – opening: Receivables Alex Ash 250.00 against the general fund
  05.11.2026  payment 250.00
  Income and expenditure account 2026/27:  Income from events 200.00, Membership fees 50.00   (income, not "other receipts")
  ```

  With 100.00 of a camp invoice of 300.00 paid in September, the payment of the remaining 200.00 in November is income of 200.00 –
  the 100.00 belong to the time before. The same when the 100.00 of September are only recorded later (e.g. an old bank statement
  imported after the start): they are added to the opening and settle the camp invoice, not the other open items of the person.
  **Have your tax adviser confirm this treatment** when checking the export (it follows the
  cash principle: income in the year it is received).
- **Expense claims from before the start (cash basis, package 08, BH3):** a claim with a receipt from before the start that is still
  owed on the start day and paid out afterwards is **expenditure in the year it is paid**, on the expense account and cost centre of
  the claim – the same logic as for invoices. The income statement is not changed (the expense belongs to the time before; the
  opening books what is owed against the general fund). A claim rejected after the start moves no money and shows nowhere.

  ```text
  10.09.2026  receipt Kim: craft material 61.70 (account Material)            (before the start: not booked)
  19.10.2026  start of the accounting – opening: Expenses to pay back Kim 61.70 against the general fund
  05.11.2026  approved (books nothing), paid out 61.70
  Income and expenditure account 2026/27:  Material 61.70 expenditure   (not "Expenses to pay back from before the start")
  ```

- **Other open items from before the start** (credits, unclear payments) are shown as *… from before the start* when they are
  settled.
- **Open periods** are provisional: the title says so, and bookings can still be added.
- **VAT** is not part of the accounting of Kasmin.

## Report pack for the audit

*Accounting → Reports → Report pack (PDF)*, choose the period: one PDF for the auditors with

1. a **cover page**: organisation, period with its dates and status (closed on … by …, or *open – provisional*), the reason of the
   last reopening, when and by whom the pack was made, key figures (income, expenditure and surplus on a cash basis, result of the
   income statement, money at the start and at the end, net assets, number of bookings), **checks** that must add up (income and
   expenditure account, statement of assets, journal: debit = credit) and the contents;
2. the income and expenditure account, the statement of assets at the start and at the end of the period, the balance sheet, the
   income statement, the cost centres (when switched on), the **budget** (when budgets are used and the period has one), the statement of funds (when
   switched on), the **fixed assets** (when there are any), the open items, the **open advances** on the last day (when there are any), the **open supplier invoices** on the last day (when there
   are supplier invoices) and the journal.

A report without anything in it is left out, so the pack of a small organisation stays short; the contents on the cover say what is
in it.

Every page has the title, the date of the pack and *Page n / m*. The pack contains names of people (open items, journal) and is
marked confidential. Creating it is recorded in the audit log (*accounting.report_pack_created*), also through REST
(`GET /accounting/report-pack`, as JSON or PDF) and MCP (`get_report_pack`, the content as tables). Best made after the period is
closed – before, the cover says that every figure is provisional. Receipt files are not part of the pack: the auditors open them in
*Accounting → Bookings* (*Receipt*), each view is logged.

Who audits gets the role **Auditor** – it reads everything of the accounting and changes nothing; see
[Roles and permissions](roles.md#auditors).

## Export for the tax adviser

*Accounting → Reports → Export for the tax adviser*: all bookings of a period as a CSV file (semicolons), in one of two layouts.
Every export is recorded in the audit log (*accounting.journal_exported*, with the layout and whether names were included); also
through REST (`GET /accounting/journal-export`) and MCP (`export_journal`).

### Layout "Kasmin": one row per line

Every line of every booking, in the order of the date, with these columns – stable: new columns would only ever be added at the end.
The file is UTF-8 with a byte order mark (Excel shows umlauts correctly); dates are `YYYY-MM-DD`; amounts have two decimals without
thousands separator, with a decimal comma in German and a decimal point in English installations.

| # | Column | Content |
|---|---|---|
| 1 | Date | date of the booking |
| 2 | Booking number | numbers run over all years; the lines of one booking share it |
| 3 | Receipt | receipt number, e.g. the invoice number |
| 4–5 | Account number, Account | the account of the line |
| 6–7 | Counter account number, Counter account | the account on the other side **when that side has exactly one line** (always for bookings of two lines); empty otherwise |
| 8–9 | Debit, Credit | the amount on its side, the other one empty |
| 10 | Cost centre | for income and expenses |
| 11 | Fund | for the equity of the funds |
| 12 | Person | for receivables, credits, expenses to pay back and advances: the **public id** of the person, the name only if chosen |
| 13 | Text | the text of the booking |
| 14 | Note of the line | only with names (notes of invoice lines often name participants) |
| 15 | Kind | typed in, invoice, payment, closing … |
| 16 | Reverses booking | for a reversal: the number of the booking it reverses |
| 17 | Event | the title of the event of the line (0.33), see [The event of a booking](#the-event-of-a-booking) |

The shop receipt of [Bookings](#bookings) – food 30.00 and material 12.50 paid in cash, receipt S-17, on the cost centre *Summer
camp*, with the account numbers 5000 for food and 2700 for cash, material without a number – becomes:

```text
Date;Booking number;Receipt;Account number;Account;Counter account number;Counter account;Debit;Credit;Cost centre;Fund;Person;Text;Note of the line;Kind;Reverses booking;Event
2027-03-01;1;S-17;5000;Food;2700;Cash;30.00;;Summer camp;;;Shop;;Typed in;;
2027-03-01;1;S-17;;Material;2700;Cash;12.50;;Summer camp;;;Shop;;Typed in;;
2027-03-01;1;S-17;2700;Cash;;;;42.50;;;;Shop;;Typed in;;
```

The cash line has no counter account: its other side has two lines.

### Layout for accounting software (BMD, DATEV)

Accounting programs import bookings as **account against counter account**: one row per pair, the amount always positive. Kasmin
pairs the debit lines of a booking with its credit lines in their order; a booking with more lines becomes several rows with the same
receipt, and the amounts add up to the booking. The invoice of the example (receivables 400.00 and discount 50.00 against income
450.00) becomes two rows: 400.00 receivables / income and 50.00 discounts / income.

The columns carry the names of the DATEV booking batch; for BMD the same fields have their German names in the import (account,
counter account, amount, booking code, receipt number, receipt date, text, cost centre):

| Column | Content | DATEV | BMD |
|---|---|---|---|
| Umsatz | amount, always positive, decimal comma, e.g. `400,00` | Umsatz (ohne Soll/Haben-Kz) | Betrag |
| Soll/Haben-Kennzeichen | always `S`: *Konto* is debited, *Gegenkonto* credited | Soll/Haben-Kennzeichen | Buchungscode (Soll) |
| WKZ Umsatz | `EUR` | WKZ Umsatz | – |
| Konto | number of the debit account (the name if it has none) | Konto | Konto |
| Gegenkonto (ohne BU-Schlüssel) | number of the credit account | Gegenkonto | Gegenkonto |
| BU-Schlüssel | empty: Kasmin has no VAT | BU-Schlüssel | Steuercode |
| Belegdatum | date of the booking, `DD.MM.YYYY` | Belegdatum | Belegdatum |
| Belegfeld 1 | receipt number, else the booking number (36 characters) | Belegfeld 1 | Belegnummer |
| Buchungstext | text of the booking (60 characters) | Buchungstext | Text |
| KOST1 - Kostenstelle | name of the cost centre (36 characters) | KOST1 | Kostenstelle |
| Kontobezeichnung … Veranstaltung | names of the accounts, fund, person, Kasmin's booking number and kind, the event – for people; leave them out of the import | – | – |

The file is in **Windows-1252 (ANSI)** with Windows line ends, as these programs usually read it.

```text
Umsatz;Soll/Haben-Kennzeichen;WKZ Umsatz;Konto;Gegenkonto (ohne BU-Schlüssel);BU-Schlüssel;Belegdatum;Belegfeld 1;Buchungstext;KOST1 - Kostenstelle;…
30,00;S;EUR;5000;2700;;01.03.2027;S-17;Shop;Summer camp;…
12,50;S;EUR;Material;2700;;01.03.2027;S-17;Shop;Summer camp;…
```

**Limits – please agree on the import with your tax adviser; we could not test it against these programs:**

- It is **not** the DATEV format with its header line (*EXTF*) and fixed columns, which needs the numbers of the tax adviser and the
  client. Both programs import a CSV file with a **field assignment** that the tax adviser sets up once with the table above.
- The import needs the **account numbers of the chart of accounts of your tax adviser**. Give your accounts these numbers
  (switch on *Use account numbers* in the accounting settings, then *Accounting → Chart of accounts → ✎ → Number*); an account without a number appears with its name and the import will
  refuse the row. The export window says how many accounts of the period have no number – and, while *Use account numbers* is
  off, that it has to be switched on for them (numbers typed in before go into the export anyway; they are only not shown).
- **No VAT:** the tax code stays empty. If the organisation is liable for VAT, the tax adviser adds it.
- **Cost centres** go by their name; a program that expects numbers needs them named that way or a mapping.
- Texts longer than 60 characters and receipts longer than 36 are cut; characters that Windows-1252 does not have become `?` (the
  layout "Kasmin" keeps everything in UTF-8).
- **Closings and allocations** are bookings of Kasmin's own year-end (results into the funds, see [Closing](#closing)); tax advisers
  usually book the year-end themselves. Export before the closing, or leave out the rows of the kinds *Closing* and *Allocation*.
- Which debit line is paired with which credit line is a convention (in the order of the lines); the amounts and the accounts are
  always right.

### Names of persons

Without **With names of persons** the export contains no names that Kasmin adds itself: the person column has the **public id** of
the person (the same as in the REST API), and the notes of the lines – which on invoice lines often name participants – are left out.
The **texts of the bookings** stay as they were booked; automatic bookings name the payer there, as a bank statement does, because the
tax adviser needs it to match the receipts. Only choose names if the tax adviser needs them; the audit log records it.

## Accounting settings

<a id="accounting-settings"></a>

*Accounting → Settings → Accounting* holds the settings that belong to the accounting, for the roles that may
edit *Finance* (*Administrator*, *Board*, *Treasurer*). Since N5 the switches *Use cost centres*, *Use funds* and *Use budgets*
are here too, right below *Use accounting* (only while it is on; funds need cost centres); the global settings only point
here. The bank account, numbers and reminders of invoices are in the invoice settings.

Every switch on this page takes effect at once: flipped, it is saved, *Saved* with *Undo* shows at the top right for about
five seconds, and the menu is built again when pages appear or disappear. *Use accounting*, switching off cost centres and
the four-eyes principle ask first and name the consequences. The retention periods are switches with a value: switching
on opens a dialog with the period (proposed: 7 years for receipt files, 60 days for IBAN copies); while on, the period and
*change* stand next to the switch. Switched-off parts are gone also by address and through REST and MCP (409). Details:
[Settings and switches](../operations/settings-switches.md).

| Setting | Meaning |
|---|---|
| Use accounting | on; off = only invoicing – see [Use accounting, or only invoicing](#use-accounting-or-only-invoicing). While it is off, the page shows only this switch |
| Use account numbers | off: the chart works with names only; on: every account has a number, shown in front of its name – for the export to accounting software. See [Account numbers](#account-numbers) |
| Approval by a second person | the four-eyes principle of expense claims, switched on only while at least two people can approve – see [Expense claims](expenses.md#approval-by-a-second-person-four-eyes-principle) |
| Delete receipt files after a period | on, **7 years** – see below |
| Delete IBAN copies of paid expense claims | on: as soon as the bank statement confirms the payout, **at the latest after 60 days** – see below |

### Retention of receipts and IBAN copies

**What is deleted.** Two kinds of files and data, each with its own period, and **nothing else** – never a booking, an
amount, a date or a text:

| | What | Kept | Deleted |
|---|---|---|---|
| Receipt files | the photo or PDF of an expense claim that is done (paid, donated, settled with an advance or rejected) and of a typed booking | the claim and the booking with everything else, the receipt number | the file; claim and booking say *Receipt deleted after the retention period on …* |
| IBAN copies | the IBAN Kasmin copies into a claim when it is paid out by bank | the claim, the name of the account holder, the IBAN the person saved for refunds | the copy in the claim |

A claim that waits for a decision or for the payout keeps its receipt, however old it is. Receipt files of typed bookings
count as well: they are documents of the accounting like the receipts of expense claims, and one rule for all of them is
easier to keep. Every period can be switched off – then the files or copies are kept for good. Only files in the folders of
receipts are ever deleted, and a file that another claim or booking still needs stays until that one is due as well. Not
part of the retention (kept for good): the files of [supplier invoices](supplier-invoices.md) and the IBAN copies of supplier
payments.

**How long.** A receipt file is kept for the years set, counted from the **end of the calendar year in which the
accounting period of its booking ends** – the way the legal retention of accounting documents is counted in many
countries (in Austria 7 years, § 132 BAO; other countries differ – check it with your tax adviser). The day of the booking is the latest booking of the
claim (approval, payout, donation) or the date of a typed booking; a rejected claim counts with its date. Without a period
the calendar year of that day counts. An IBAN copy is deleted **as soon as the bank statement confirms the payout** – a line of an
imported statement is matched with it in the [bank reconciliation](bank-reconciliation.md): the money has arrived, the copy is no
longer needed to check it. Without that, it is deleted **at the latest** the days set (default 60) after the day the payout was
**recorded** in Kasmin – not the day of the payout typed in, which can lie in the past or the future; 0 deletes it in the night
after. Why not at once: until the money has arrived, the copy shows which IBAN the transfer went to, e.g. when a payout comes back
(wrong IBAN, account closed). Installations that had the old default (0 days) get the new one with the update; another number or
*kept for good* stays.

**When.** Every night (at 03:40, with the other nightly jobs) Kasmin deletes what is due and writes it into the audit log:
one entry per claim that changes and one for the run with the numbers. Nothing is deleted at the moment a setting is saved.
The command `php artisan kasmin:accounting:retention --dry-run` shows what is due, without it it deletes at once – an
alternative only; nothing needs the command line.

**A shorter period.** When a change lets the next nightly run delete more than the saved periods – a period shortened,
or switched on again – the page shows what will be deleted, e.g. *With these periods the next nightly run deletes 38
receipt files and 12 IBAN copies*, and saves only after the sentence it names is typed in, e.g. *38 receipt files and 12
IBAN copies will be deleted.* A longer period or switching a period off needs no confirmation. Deleted files cannot be
restored: the backups of Kasmin hold the database, not the files, and IBAN copies only until the backup is rotated out
(7 days by default). Keep a copy of the files elsewhere if you need them longer than set.

The periods are changed **only here, in the admin interface** (since 0.40, Q42): the REST API and MCP read them
(`GET /settings`, `get_settings`) but refuse to change them with `422` – a setting that deletes data needs a person who sees the
numbers and types the sentence (see [REST API → Settings only in the admin interface](api.md#settings-only-in-the-admin-interface)).

```text
Payout by bank ──► IBAN copied into the claim ──► SEPA file
                                          │
              bank statement confirms the payout ── or ── 60 days after the payout (at the latest)
                                          ▼
                             nightly run: IBAN copy deleted

Booking with receipt (claim done, or typed booking)
        │
        ▼
end of the calendar year in which its period ends + years (7)
        │
        ▼
nightly run on the day after: file deleted, booking and claim stay
```

**Example** (periods from 19 October to 18 October, as in the example of the periods above):

| Document | Booked | Its period ends | Kept until | Deleted in the night to |
|---|---|---|---|---|
| Kim's craft material, 61.70, paid out by bank on 5 November 2026 – IBAN copy | 5 Nov 2026 | – | until the statement of 7 Nov 2026 is matched (at the latest 4 Jan 2027, 60 days) | the night after the match, e.g. 8 Nov 2026 |
| Kim's craft material – receipt file | 5 Nov 2026 (payout) | 18 Oct 2027 | 31 Dec 2034 | 1 Jan 2035 |
| A typed booking, 42.50 cash, with receipt | 15 Mar 2027 | 18 Oct 2027 | 31 Dec 2034 | 1 Jan 2035 |
| Robin's postage, 18.30, paid on 26 October 2027 – receipt file | 26 Oct 2027 | 18 Oct 2028 | 31 Dec 2035 | 1 Jan 2036 |
| A rejected claim of 2 November 2027 | 2 Nov 2027 | 18 Oct 2028 | 31 Dec 2035 | 1 Jan 2036 |
| A claim of 10 November 2027 still waiting for a decision | – | – | while it is open | – |

Another case with the same documents: the IBAN copies had been kept for good so far (switched off, e.g. after an update).
On 2 January 2030 the treasurer shortens the period of receipt files from 7 to 2 years and switches the IBAN copies on
with 0 days: the page names *2 receipt files and 2 IBAN copies* – Kim's receipt and the typed booking (period ending 2027,
so kept until 31 December 2029) and the IBAN copies of Kim's and Robin's payouts – and saves only after *2 receipt files
and 2 IBAN copies will be deleted.* is typed in. They are deleted in the following night. These examples are tests of
Kasmin.

**Existing installations.** An installation that already had receipt files or paid claims before this version gets both
periods **switched off** (kept for good) by the update, and the administrators a system notification *Choose the retention
of receipts and IBAN copies*: nothing is deleted before somebody has chosen the periods on the page. A new installation
starts with 7 years and 0 days.

**Advantages and limits.** Personal data is kept no longer than needed (IBANs) or than the law asks (receipts), without
anybody having to remember it. The books stay complete: amounts, texts and receipt numbers remain, so reports and the
closing never change. Kasmin cannot know the period your law asks for – the default of 7 years matches Austria. Files that other programs keep (e.g. the bank) are not touched.
