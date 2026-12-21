# Reports and exports

## Reports

<a id="reports"></a>

*Finance → Reports* opens with the income and expenditure account. Balance sheet and income statement count open invoices and so
show another result; they appear only while [fixed assets and deferrals](chart-of-accounts.md#fixed-assets-and-deferrals-for-the-balance-sheet) is
switched on (in the report pack as well):

| Report | Shows | Of |
|---|---|---|
| **Income and expenditure account** | money that came in and went out, by what it was for (cash basis) – see below | a period |
| **Statement of assets** | assets and debts by the groups of the chart, net assets and the funds – see below | a day, optionally compared with a second day |
| Cost centres | income, expenses, allocation, result – with [budgets](chart-of-accounts.md#use-budgets) also budget and difference | a period |
| **Budget (plan and actual)** – only with [budgets](chart-of-accounts.md#use-budgets) | plan, actual and difference per income and expense account, the totals and the result per cost centre, optionally of one cost centre – see [Plan and actual](chart-of-accounts.md#plan-and-actual) | a period |
| Statement of funds | opening, result, transfers, end – provisional while the period is open | a period |
| Ledger | all lines of an account with the running balance | from – to |
| Open items | what people owe and what is owed to them, per person (confidential), with the unclear payments as *not assigned yet* | a day |
| **Journal** | every booking of the period with its lines (confidential) | a period |
| Balance sheet – only with [fixed assets and deferrals](chart-of-accounts.md#fixed-assets-and-deferrals-for-the-balance-sheet) | assets, liabilities and equity (funds and the result not closed yet), by the groups of the chart | a day |
| Income statement – only with [fixed assets and deferrals](chart-of-accounts.md#fixed-assets-and-deferrals-for-the-balance-sheet) | income and expenses per account by the groups of the chart, optionally of one cost centre | a period |

**By the groups of the chart.** Balance sheet, income statement, income and expenditure account, statement of
assets and budget list the accounts under their [groups](chart-of-accounts.md#groups), each group with a line *Total &lt;group&gt;*, then the total of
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

Every report can be downloaded as Excel, CSV or PDF; every download is recorded in the audit log. The journal comes as Excel or
CSV only: a year has a few thousand bookings, too many for a PDF on a small web hosting and for anybody to read on paper.

**On the page the journal comes in pages** of 100 bookings (a booking is never split): *Back*, *Next* or the number of the page,
above and below the table. The sums run on as in the parts: page 2 and later start with *Brought forward from the pages
before*, every page ends with *Carried forward to the next page*, the last one with the *Total* of the period. Example: 340
bookings → 4 pages; the downloads contain all 340.

Of every other report the page shows at most **1,000 rows** (a note says how many there are); the downloads have all of them.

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
   │  claim, a credit .......................... what the open item stands for – Kasmin follows it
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

**Money that waits in an open item** – a person paying too much (a credit), a payment not assigned yet (on *Unclear payments*) –
first stays with its account. When the open item is settled later in the same period, the money takes the categories of what settled
it:

```text
 1 March: payment of 130.00 for an invoice of 100.00       1 June: the credit of 30.00 pays the next invoice
 Bank +130.00  ──▶  100.00 of the invoice                  Credits 30.00  ──▶  the invoice of 30.00
                    30.00 waiting on "Credits"             → the 30.00 of March are now income of that invoice
 result in the account of the year:  Income from events  130.00, nothing under "Credits"
```

**Other receipts and payments** are money movements that are neither income nor expenditure: a credit of a payer that is not used
yet, a payment not assigned by the end of the period, a loan, the purchase of equipment kept as an asset, and in the first
year the payments of other open items from before the start of the accounting (e.g. *Credits from before the start*). They have their
own section, so that the account always adds up:

> money at the start + income − expenditure ± other receipts and payments = money at the end

The last line, *Check (must be 0)*, shows exactly that. Opening bookings are no movement: their money counts as the money at the
start. With a **cost centre** chosen, the report shows only the income and expenditure of that cost centre (money is not kept per cost
centre, so the money and the other receipts and payments are left out).

### Example: one year, two views

A small association, period 1 January – 31 December 2027:

1. 1 January: 1,000.00 on the bank from before the start (opening booking).
2. 1 February: insurance of 120.00 paid from the bank.
3. 10 March: three membership fees of 50.00 invoiced; two are paid on 20 March, one is still open at the end of the year.
4. 1 April: the holiday camp, 450.00 with a sibling discount of 50.00 – invoice of 400.00, paid on 15 April.
5. 1 June: 300.00 from the bank into the cash box for the food of the camp; 20 August: food of 250.00 is paid from it.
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

A [deposit for a later event](advanced.md#deposits-for-later-events) is **expenditure or income of the year the money moves** in the income and
expenditure account (Q37) – on its real account and cost centre, the account it goes into the result on later. That is
the cash principle (*Zufluss-Abfluss-Prinzip*): what is paid in a year is expenditure of that year, what comes in is income of that
year. Kasmin books internally always double-entry; the income and expenditure account is only a view of the money – **no switch**,
both views are always there:

| View | Deposit of 1,000.00 paid in 2027 for the camp of 2029 |
|---|---|
| Income and expenditure account 2027 | *Accommodation* (Holiday camp) 1,000.00 expenditure |
| Income and expenditure account 2029 | nothing – no money moves when Kasmin moves the deposit into its period |
| Balance sheet / statement of assets 31.12.2027 and 2028 | *Prepaid expenses* 1,000.00 |
| Income statement 2027 / 2029 | – / *Accommodation* 1,000.00 |
| Journal | the deposit on *Prepaid expenses → Accommodation*, the move on 1 January 2029 |
| Statistics of *Holiday camp 2029* | *Accommodation* 1,000.00 |

The example of [Deposits for later events](advanced.md#the-example-a-deposit-of-100000-two-years-ahead-a-test-of-kasmin), with 200.00 of food
for 2029 paid in cash on 1 April 2027 and the invoice of 400.00 paid on 20 November 2027:

```text
 Income and expenditure account 2027                     Income statement 2027
   Income from events (Holiday camp)      400.00            Income from events          –
   Accommodation (Holiday camp)        −1,000.00            Accommodation               –
   Food (Holiday camp)                   −200.00            Food                        –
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
income and expenditure account shows the deposits on the cost centre they were booked on. A refund of a deposit (e.g. the accommodation
pays it back after a cancellation) is money that comes back: it reduces the expenditure of the year it comes in.

**Have your tax adviser confirm this treatment** when checking the export (see [Export for the tax adviser](#export-for-the-tax-adviser)):
it is our reading of the cash principle for associations in Austria.

### Statement of assets

The statement of assets lists on a day what the organisation **has** and what it **owes**:

- **Money:** every bank and cash account;
- **Receivables and other assets:** open invoices, equipment and every other asset account;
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
- **Money that waits beyond the period:** a credit that is used only in a later period stays under *other receipts and payments*
  (*Credits*) in the year the money came in – the report of a closed period never changes afterwards.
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

  With 100.00 of an event invoice of 300.00 paid in September, the payment of the remaining 200.00 in November is income of 200.00 –
  the 100.00 belong to the time before. The same when the 100.00 of September are only recorded later (e.g. an old bank statement
  imported after the start): they are added to the opening and settle the event invoice, not the other open items of the person.
  **Have your tax adviser confirm this treatment** when checking the export (it follows the
  cash principle: income in the year it is received).
- **Expense claims from before the start (cash basis):** a claim with a receipt from before the start that is still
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

*Finance → Reports → Report pack (PDF)*, choose the period: one PDF for the auditors with

1. a **cover page**: organisation, period with its dates and status (closed on … by …, or *open – provisional*), the reason of the
   last reopening, when and by whom the pack was made, key figures (income, expenditure and surplus on a cash basis, with a balance
   sheet also the result of the income statement, money at the start and at the end, net assets, number of bookings), **checks** that must add up (income and
   expenditure account, statement of assets, journal: debit = credit) and the contents;
2. the income and expenditure account, the statement of assets at the start and at the end of the period, the balance sheet and the
   income statement (only with fixed assets and deferrals), the cost centres (when switched on), the **budget** (when budgets are used and the period has one), the statement of funds (when
   switched on), the **fixed assets** (when there are any), the open items, the **open supplier invoices** on the last day (when there
   are supplier invoices) and the number of bookings – the journal itself is downloaded as Excel or CSV.

A report without anything in it is left out, so the pack of a small organisation stays short; the contents on the cover say what is
in it.

Every page has the title, the date of the pack and *Page n / m*. The pack contains names of people (open items) and is
marked confidential. Creating it is recorded in the audit log (*accounting.report_pack_created*), also through REST
(`GET /accounting/report-pack`, as JSON or PDF) and MCP (`get_report_pack`, the content as tables). Best made after the period is
closed – before, the cover says that every figure is provisional. Receipt files are not part of the pack: the auditors open them in
*Finance → Bookings* (*Receipt*), each view is logged.

Who audits gets the role **Auditor** – it reads everything of the accounting and changes nothing; see
[Roles and permissions](../administration/roles.md#good-to-know).

## Export for the tax adviser

*Finance → Reports → Export for the tax adviser*: all bookings of a period as a CSV file (semicolons), in one of two layouts.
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
| 12 | Person | for receivables, credits and expenses to pay back: the **public id** of the person, the name only if chosen |
| 13 | Text | the text of the booking |
| 14 | Note of the line | only with names (notes of invoice lines often name participants) |
| 15 | Kind | typed in, invoice, payment, closing … |
| 16 | Reverses booking | for a reversal: the number of the booking it reverses |
| 17 | Event | the title of the event of the line, see [The event of a booking](bookings.md#the-event-of-a-booking) |

The shop receipt of [Bookings](bookings.md#bookings) – food 30.00 and material 12.50 paid in cash, receipt S-17, on the cost centre *Summer
camp*, with the account numbers 5000 for food and 2700 for cash, material without a number – becomes:

```text
Date;Booking number;Receipt;Account number;Account;Counter account number;Counter account;Debit;Credit;Cost centre;Fund;Person;Text;Note of the line;Kind;Reverses booking;Event
2027-03-01;1;S-17;5000;Food;2700;Cash;30.00;;Holiday camp;;;Shop;;Typed in;;
2027-03-01;1;S-17;;Material;2700;Cash;12.50;;Holiday camp;;;Shop;;Typed in;;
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
30,00;S;EUR;5000;2700;;01.03.2027;S-17;Shop;Holiday camp;…
12,50;S;EUR;Material;2700;;01.03.2027;S-17;Shop;Holiday camp;…
```

**Limits – please agree on the import with your tax adviser; we could not test it against these programs:**

- It is **not** the DATEV format with its header line (*EXTF*) and fixed columns, which needs the numbers of the tax adviser and the
  client. Both programs import a CSV file with a **field assignment** that the tax adviser sets up once with the table above.
- The import needs the **account numbers of the chart of accounts of your tax adviser**. Give your accounts these numbers
  (*Finance → Chart of accounts → ✎ → Number*); an account without a number appears with its name and the import will refuse
  the row. The export window says how many accounts of the period have no number.
- **No VAT:** the tax code stays empty. If the organisation is liable for VAT, the tax adviser adds it.
- **Cost centres** go by their name; a program that expects numbers needs them named that way or a mapping.
- Texts longer than 60 characters and receipts longer than 36 are cut; characters that Windows-1252 does not have become `?` (the
  layout "Kasmin" keeps everything in UTF-8).
- **Closings and allocations** are bookings of Kasmin's own year-end (results into the funds, see [Closing](closing.md#closing)); tax advisers
  usually book the year-end themselves. Export before the closing, or leave out the rows of the kinds *Closing* and *Allocation*.
- Which debit line is paired with which credit line is a convention (in the order of the lines); the amounts and the accounts are
  always right.

### Names of persons

Without **With names of persons** the export contains no names that Kasmin adds itself: the person column has the **public id** of
the person (the same as in the REST API), and the notes of the lines – which on invoice lines often name participants – are left out.
The **texts of the bookings** stay as they were booked; automatic bookings name the payer there, as a bank statement does, because the
tax adviser needs it to match the receipts. Only choose names if the tax adviser needs them; the audit log records it.
