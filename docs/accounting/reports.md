# Reports and exports

## Reports

<a id="reports"></a>

Reports turn the bookings into the overviews the board, the auditors and the tax adviser need. *Finance → Reports* opens with the income
and expenditure account of the [booking period](do-i-need-it.md#booking-period) of the menu; at the top you choose the report and the period or
the day.

| Report | Shows | For |
|---|---|---|
| **Income and expenditure account** | money that came in and went out, by purpose | a period, if you like one cost centre |
| **Statement of assets** | what the club has and owes, and what the assets are there for (the funds) | a day, if you like compared with a second one |
| Ledger of an account | all lines of an account with the running balance | from – to |
| Open items | what people owe and what is owed to them (confidential) | a day |
| Open supplier invoices | what the club still owes suppliers | a day |
| **Journal** | every booking with its lines (confidential) | a period |
| Cost centres | income, expenses, allocation, result per cost centre – only with cost centres | a period |
| Budget (plan and actual) | only with [budgets](chart-of-accounts.md#budget) | a period |
| Statement of funds | start, result, transfers, end per fund – only with funds | a period |
| Balance sheet, Income statement, Fixed assets | only with [fixed assets and deferrals](chart-of-accounts.md#fixed-assets-and-deferrals-for-the-balance-sheet) | a day or a period |

Every report can be downloaded as Excel, CSV or PDF; the download is recorded in the audit log. The journal comes only as Excel or CSV (a year
has too many bookings for a PDF) and appears on the page in pages of 100 bookings. Of every other report the page shows at most 1,000 rows; the
downloads have all of them. A period that is still open is *provisional*; bookings can still be added.

Two more buttons at the top: **Report pack (PDF)** and **Export for the tax adviser**, see below.

## Income and expenditure account and statement of assets

### Which statements does an organisation need?

That depends on the country and on the size. For **associations in Austria** (Vereinsgesetz 2002), as we understand the law:

| Size | Statements | In Kasmin |
|---|---|---|
| ordinary income **or** expenses up to 1 million euros – most associations | **income and expenditure account** and **statement of assets**, within five months after the end of the financial year | *Income and expenditure account*, *Statement of assets* |
| more than 1 million in two years in a row | **annual financial statement**: balance sheet and profit and loss account | *Balance sheet*, *Income statement* (with *Fixed assets and deferrals*) |
| more than 3 million in two years in a row | extended annual financial statement with notes, audited by an auditor | balance sheet and income statement (with *Fixed assets and deferrals*) as the basis; notes and audit are outside Kasmin |

The auditors (*Rechnungsprüfer:innen*) check within four months after the income and expenditure account – the
[report pack](#report-pack-for-the-audit) is made for that. **Please confirm with your tax adviser** which statements you need: the
thresholds are our reading of the law, VAT and other countries have rules of their own.

### Income and expenditure account: money in, money out

It counts **money when it moves**: what came onto the bank and cash accounts in the period and went from them, and what for. Kasmin keeps no second
set of books for it; it is derived from the normal bookings. A paid invoice counts with its income and discounts in the year of the payment, a
paid-out expense claim as an expense on its account. Money movements that are neither income nor expense (a loan, a credit nobody has used yet,
money between own accounts) stand apart as *other receipts and payments*, so that the account adds up:

> money at the start + income − expenses ± other receipts and payments = money at the end

The last line, *Check (must be 0)*, shows exactly that.

**Example, one year in two views:** A small club, period 2027. It invoices three membership fees of 50.00, two are paid; in December it approves
an expense claim of 80.00, which it refunds only in January 2028.

| | Income statement (when invoiced) | Income and expenditure account (when paid) |
|---|---:|---:|
| Membership fees | 150.00 | 100.00 |
| Material | 80.00 | – |
| **Result** | **70.00** | **100.00** |

The difference (30.00) is exactly what is still open: the unpaid fee (−50.00) and the claim not yet refunded (+80.00). In 2028 the refund is an
expense of 2028. Both views always exist; which one you hand in depends on the statement (table above).

**Deposits:** With [fixed assets and deferrals](advanced.md#deposits-for-later-events) a deposit for a later event is income or an expense of
the year in which the money moves in the income and expenditure account, and of the year of the event in the income statement.
**Have your tax adviser confirm this treatment.**

### Statement of assets

It shows on a day what the club **has** and what it **owes**: money (every bank and cash account), receivables and other assets, debts
(expenses to pay back, credits, liabilities). **Net assets** = assets − debts. Below stands what they are there for: the funds and the result not
yet closed. Net assets and funds are always equal. *Compare with* adds a second day, e.g. the day before the period began. The **balance sheet**
has the same figures in the formal order of double-entry bookkeeping.

### Limits

- If a booking pays only part of an open item, the part is split proportionally.
- A credit that is used only in a later period stays under *other receipts and payments* in the year the money came.
- A purchase kept as a fixed asset stands under other payments; depreciation is never an expense. If small equipment is to appear as an expense,
  book it on an expense account.
- An invoice or expense claim from **before the start of the accounting** that is paid afterwards is income or an expense in the year the money
  moves – on the account of its items. The income statement does not change. Your tax adviser confirms this too.
- **VAT** is not part of Kasmin's accounting.

## Report pack for the audit

*Finance → Reports → Report pack (PDF)*, choose the period: a PDF with

- a **cover page**: organisation, period, status (closed on … by …, or *open – provisional*), key figures (income, expenses and surplus, money at
  the start and end, net assets, number of bookings), **checks** that must add up, and the contents;
- the income and expenditure account, the statement of assets at the start and end, the open items and – if they exist – cost centres, budget,
  statement of funds, fixed assets, open supplier invoices, and with fixed assets and deferrals also balance sheet and income statement. The journal
  itself comes as Excel or CSV; the pack states the number of bookings.

Every page carries the title, the date of the pack and *Page n / m*. It contains names of persons (open items) and is marked confidential; making
it is recorded in the audit log. Best make it after the [closing](closing.md#closing) – before that the cover page says all figures are provisional. Receipt files
are not part of the pack: the auditors open them under *Finance → Bookings*. Whoever audits gets the role **Auditor**: it reads everything and
changes nothing ([Roles and rights](../administration/roles.md)).

## Export for the tax adviser

*Finance → Reports → Export for the tax adviser*: all bookings of a period as a CSV file (semicolons). You choose the **period**, the **layout**
and whether **With names of persons**. Every export is recorded in the audit log.

- **Kasmin:** one row per booking line with all columns (date, booking number, receipt, account and account number, counter account, debit,
  credit, cost centre, fund, person, text, note of the line, kind, reverses booking, event). UTF-8 with byte order mark; Excel shows umlauts
  correctly. New columns would only be added at the end.
- **Accounting software:** one row per account and counter account, amount always positive, with the column names of the DATEV booking batch
  (*Umsatz*, *Soll/Haben-Kennzeichen*, *Konto*, *Gegenkonto (ohne BU-Schlüssel)*, *Belegdatum*, *Belegfeld 1*, *Buchungstext*, *KOST1 - Kostenstelle*);
  BMD names the same fields similarly. Windows-1252 with Windows line ends.

**Limits – please agree the import with your tax adviser; we could not test it with these programs:**

- It is **not** the DATEV format with a header (*EXTF*). The tax adviser sets up a field mapping once.
- The import needs the **account numbers from the chart of accounts of your tax adviser** ([numbers](chart-of-accounts.md#editing-accounts-and-groups)); the
  export window says how many accounts of the period have none.
- **No VAT:** the tax code stays empty.
- Texts over 60 characters and receipt numbers over 36 are shortened; characters Windows-1252 does not know become `?`.
- Closing and allocation bookings are part of the file, but tax advisers usually book the annual closing themselves: export before the
  closing or leave out the rows of the kinds *Closing* and *Allocation*.

### Names of persons

Without **With names of persons** the column *Person* has the **public id** of the person, and the notes of the lines are left out. The texts of
the bookings stay as booked; automatic bookings name the payer there, as a bank statement does. Choose names only if the tax adviser needs them.

## Related topics

- [A club year as an example](example-year.md)
- [Opening and closing](closing.md)
- [Chart of accounts, cost centres and funds](chart-of-accounts.md)
- [Roles and rights](../administration/roles.md)
