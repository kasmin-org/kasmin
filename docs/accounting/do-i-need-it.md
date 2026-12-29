# Do I need the accounting?

## What is it for?

The accounting records where the club's money came from and where it went. Kasmin does most of it by itself: invoices, payments,
refunds and expense claims are booked automatically. Whatever goes beyond that – a donation, a shopping trip to the hardware store,
the insurance – you enter under *Finance → Bookings → Record a booking*. At the end of the year it gives you the reports for the
auditors and the tax adviser.

Everything is in the area **Finance**. Each of its pages has a **Guide** button at the top right; it opens the matching section of this
documentation in a new tab.

## When do I use it, when something else?

- **You only write invoices** and keep the books elsewhere (tax adviser, spreadsheet, another program)? Switch *Use accounting* off
  ([below](#use-accounting-or-only-invoicing)).
- **You want to know at the end of the year what came in and what went out?** Leave *Use accounting* on. A small club needs nothing
  more.
- **Further switches** you take only if the club needs them (table in the
  [accounting settings](chart-of-accounts.md#accounting-settings)): *cost centres* and *funds* if you want to look at several projects
  separately, *budgets* for a plan, *expense claims* for receipts of the team, *fixed assets and deferrals* if your tax adviser
  prepares a balance sheet.

**Example:** The treasurer of Kleingartenverein Sonnenwiese, Renate Fuchs, needs only the basic setting. What a whole year looks like
with it is shown in [A club year as an example](example-year.md).

## The menu of Finance

<a id="menu"></a>

The area has ten entries; pages that belong together are **tabs** at the top of the page.

| Entry | What you find there |
|---|---|
| **Overview** | income statement and balance sheet of the booking period ([chart of accounts](chart-of-accounts.md#chart-of-accounts)); also *Edit opening balance sheet* |
| **Chart of accounts** | edit accounts and groups |
| **Budget** | plan and actual, only with *Use budgets* |
| **Bookings** | all bookings and *Record a booking* ([Booking](bookings.md#bookings)); tabs *Supplier invoices*, *Fixed assets*, *Deposits* |
| **Invoices** | invoices, refunds, archive, suppliers and organisations ([Invoices](../money/invoices.md)) |
| **Payments** | incoming payments with the bank import, outgoing payments ([Bank reconciliation](../money/payments.md)) |
| **Expense claims** | what people paid out of their own pockets ([Expense claims](../money/expenses.md)) |
| **Reports** | all reports, report pack, export for the tax adviser ([Reports](reports.md#reports)) |
| **Periods** | create and close booking periods, allocation keys ([Periods](bookings.md#periods)) |
| **Settings** | invoices, accounting, cost centres, funds |

- **Who sees what:** Roles with the right *Finance – Edit* (*Administrator*, *Board*, *Treasurer*) may do everything; the
  *Auditor* role reads everything and changes nothing. An entry or tab appears only if you may open the page.
- **Without *Use accounting*** only *Invoices*, *Payments* (*Incoming* only) and *Settings* (*Invoices*, *Accounting*) remain.
- **One accounting per installation:** Two separate accounting books (say club and foundation) need two installations.

### Choosing the booking period

<a id="booking-period"></a>

At the top of the menu you see e.g. **Booking period 2027**. The *Overview*, the *Reports* and the list of *Bookings* open with it. A click
shows the periods that exist; your choice holds for your session. By default it is the earliest period that is not closed – in
January usually last year, which is still being finished.

The choice only decides what you see. **A booking always goes to the period of the date of its document:** a receipt of 20 December 2027
goes to 2027, one of 15 January 2028 to 2028 – even while 2027 is chosen. If the chosen period is over, the menu says so and offers
*To the current period*.

## Use accounting, or only invoicing

*Finance → Settings → Accounting → Use accounting* is on in a new installation. **Off**, Kasmin provides only invoices: invoices,
credit notes, reminders, incoming payments, refunds, credits and the archive stay; periods, bookings, accounts, reports, expense claims,
supplier invoices and fixed assets do not exist then. Nothing is booked in the background either. The bank import takes only the
incoming payments.

- **Switching on:** Create the first period under *Finance → Periods → New period*. From its start Kasmin books every invoice and
  payment and creates the opening, see [Start of the accounting](closing.md#start-of-the-accounting-the-opening).
- **Switching off** works only while nothing is booked yet and no expense claim or supplier invoice is open. The switch says why it
  does not work. The books must have no gap.

## Account, cost centre, fund

| Term | Answers | Example |
|---|---|---|
| **Account** | *what* was booked | membership fees, bank, insurance |
| **Cost centre** | *what for* | garden party, summer camp, general |
| **Fund** | *what the money is set aside for over the years* | general fund, fence fund |

Accounts say **where the money is** and **where it came from**; funds say **what it is for**. Both sides always add up to the same sum
but are independent: The money of the fence fund can lie partly in the bank, partly in the cash box.

**System accounts** are accounts Kasmin books on itself (bank, cash, receivables, unclear payments, credits …). They can be renamed
but not deleted. Nobody books by hand on *Unclear payments* or the accounts of the deposits.

**Kasmin does not replace a tax adviser.** The formal annual financial statements and the tax return are done by your tax adviser;
Kasmin provides the figures for them.

## Related topics

- [A club year as an example](example-year.md)
- [Booking](bookings.md)
- [Chart of accounts, cost centres and funds](chart-of-accounts.md)
- [Reports and exports](reports.md)
- [Invoices](../money/invoices.md)
