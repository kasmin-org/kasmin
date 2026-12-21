# Chart of accounts, cost centres and funds

## Chart of accounts

<a id="chart-of-accounts"></a>

The chart of accounts is the list of accounts Kasmin books on – like the compartments of a filing cabinet: *Membership fees*, *Bank*,
*Insurance*. A new installation already has a complete one; you only add what your club needs in addition.

*Finance → Overview* shows the accounts for the [booking period](do-i-need-it.md#booking-period) of the menu in two columns:

- **Income statement:** *Expenses* on the left, *Income* on the right, below them the **result** (*Surplus* or *Deficit*). It counts what
  is invoiced and booked, even if it is not paid yet.
- **Balance sheet:** *Assets* on the left, *Liabilities* and *Equity* with the funds on the right, on the last day of the period. *Total
  assets* and *Total liabilities* are always equal; a red line *Difference* would be an error.

The accounts stand in **groups**, each with a total; a click on an account opens its **ledger**. Example, Kleingartenverein Sonnenwiese
2027 (the expenses):

```text
 Expenses
   Events
     Food                      186.40
     Material                   78.30
   Total Events                264.70
   Administration
     Insurance                 265.00
     Bank fees                  38.40
     Other expenses             16.00
     Water                   1,180.00
   Total Administration      1,499.40
 Total Expenses              1,764.10
```

There are five fixed **types** (assets, liabilities, equity, income, expenses) and below them one level of groups, e.g. *Cash and bank*,
*Current assets*, *Members and donations*, *Events*, *Administration*. Groups can be renamed, added and – when empty – deleted. The reports
follow the groups.

### Editing accounts and groups

*Finance → Chart of accounts* (roles with *Finance – Edit*; also *Overview → Edit chart of accounts*) lists the groups of each type with
their accounts.

1. **New account:** in the group click *Create account*, enter the *Name*. The type is that of the group; the account is added at the end and is active.
2. **New group:** at the type click *Group*.
3. **Sorting:** drag a group or an account by its handle (an account also into another group of the same type), or use the arrows ↑ ↓.
4. **Changing:** ✎ at the account: *Name*, *Number*, *Group*, *Money account* (*Bank account* or *Cash*, assets only), *IBAN*, *Active*.
5. **Hiding:** untick *Active*. The account disappears from the overview (as long as it has no balance) and from every choice; its
   bookings stay.

An account with bookings and every system account cannot be deleted – make it inactive. A group can be deleted while it is empty and not
the last of its type.

**Money accounts:** The forms offer only accounts with *Money account* as *Cash or bank*. Create a second bank account in the group
*Cash and bank* with *Money account: Bank account*.

**Numbers:** You need the field *Number (optional)* only if your tax adviser takes the bookings into their program – with the numbers of
their chart of accounts ([export](reports.md#export-for-the-tax-adviser)). An account with a number shows it before its name.

### Typical mistakes

- *The type cannot be changed:* An account keeps its type while it has bookings, is a system account or something names it (a
  membership type, an instalment, a budget, an open document). Choose another account there first.
- A new bank account is missing in *Cash or bank*: *Money account* is not set on it.

## Cost centres

<a id="cost-centres"></a>

A cost centre says **what** a booking was **for**: *summer camp*, *garden party*, *administration*. With them you see income, expenses
and result per project. A cost centre holds over all years. Internally every booking has one; the standard cost centre is called *General*.

**When do I use them?** A club with one purpose does not need them: *Use cost centres* is off in a new installation, and everything goes
to *General*. Switch them on ([settings](#accounting-settings)) if you account for several projects separately, best at the start of a
period. Switching off again works only with exactly one cost centre that carries its result.

**Example:** Ferienlager Waldwiese has the cost centres *Ferienlager* and *Administration*. The camp 2027 takes in 40,800.00 and spends
27,600.00: result 13,200.00 for the camp. What the administration costs (website, postage) stays separate.

**How:** *Finance → Settings → Cost centres* (roles with *Finance – Edit*), *New cost centre*: *Name*, *Kind* and, with funds, the *Fund*.
Every cost centre has a kind, which can only be changed with *Change kind*:

- **Carries its result:** At the closing its result goes into its fund.
- **Is allocated:** It has no fund; at the closing its costs are spread over other cost centres by the allocation key (below).

Untick *Active* to take a cost centre out of the choice; its bookings stay (a project that comes back is activated again). *Delete* asks which
cost centre takes over whatever still names it (bookings, budgets, series, open documents): bookings are never deleted. The standard
cost centre can be renamed but not deleted.

### A cost centre per event series

Every **event series** books on one cost centre, and all events of the series book on it. A cost centre per single event does not exist. When
you create a series, the field *Cost centre* suggests **New cost centre named after the series**; choose an existing one instead if two
series belong to the same project. Which cost centre a booking from a document gets: the one chosen on the line, else that of the
membership type, else that of the event's series, else *General*.

### A new cost centre counts from now on

Kasmin never rebooks by itself: What is booked stays on the cost centre it was booked on. If you switch cost centres on later or give a series
another one, it holds for everything new. Bookings already made you move with
[Changing several bookings at once](bookings.md#changing-several-bookings-at-once). Counter-bookings (reversal, credit note) take a line
back where it stands.

### Allocating at the end of the year

Costs that belong to no project (website, postage, bank fees) you book on a cost centre *Administration* that is *allocated*. At the
closing Kasmin spreads them by the **allocation key** of the period (*Finance → Periods*, in the row *Allocation keys*): first fixed
amounts, then percentages of the rest; what is left goes to the one rest cost centre or is shared in proportion to income.

Example: The administration cost 2,000.00. Key: *Weekend* fixed 300.00, *Youth club* fixed 100.00, *Ferienlager* the rest.

| Costs of the administration | Weekend | Youth club | Ferienlager |
|---|---|---|---|
| 2,000.00 | 300.00 | 100.00 | 1,600.00 |
| 200.00 | 150.00 (cut) | 50.00 (cut) | 0.00 |

If the costs are smaller than the fixed amounts, Kasmin cuts them all in the same proportion and tells you when closing; if you do not want that,
change the key. The next period takes over the key as set.

## Funds

<a id="funds"></a>

A fund (also **reserve**) is a pot of the equity: Over the years it collects the results of the cost centres that carry their result into
it, and money the board puts in – say to save for new tents. A fund is not a bank account: open invoices count in its balance. It can
become negative after a year with a loss; the closing then warns.

**When do I use it?** *Use funds* is off (possible only with cost centres): All results go to the *General fund*, the free equity. Switch
it on if projects are to save their results separately.

**How:** *Finance → Settings → Funds → New fund* (*Name*, *Note*), then choose the *Fund* at the cost centre. Move money from one fund to
another with **Move money to another fund** in the row of the fund: *To fund*, *Amount*, *Date*, *Reason (e.g. decision of the board)*. A fund
can be deleted if it is empty and no cost centre uses it.

## Budget

<a id="budget"></a>

A budget is the plan of a period: what each cost centre is to take in and spend. It books nothing and can be changed while the period is
open. It exists only with *Use budgets* ([below](#use-budgets)).

**How:**

1. *Finance → Periods*, in the row of the period click *Budget*.
2. For each cost centre click *Add account* and enter the planned amount per income and expense account – income and costs both
   positive. The planned result is income minus costs. Plan *Discounts given* as a negative amount.
3. A new period starts without a budget. Take over that of the previous one when creating the period (*Take over the budgets of the previous
   period*) or later with *Budget from previous period* – only while the period has none yet.

*Finance → Budget* shows **plan and actual**: per account the plan, what was actually booked and the difference, **positive where it is
better than planned**. Example, Ferienlager Waldwiese 2027:

| Account | Plan | Actual | Difference |
|---|---|---|---|
| Income from events | 40,000.00 | 40,800.00 | 800.00 |
| Accommodation | 18,000.00 | 18,000.00 | 0.00 |
| Food | 9,000.00 | 9,600.00 | −600.00 |
| **Result** | 13,000.00 | 13,200.00 | 200.00 |

The camp took in 800.00 more and spent 600.00 more on food: altogether 200.00 better than planned. The report *Cost centres* shows the same
in one line per cost centre. A budget holds per cost centre and period, not per event. A closed period keeps its budget as it was closed;
to change it, reopen the period.

### Use budgets

*Finance → Settings → Accounting → Use budgets* is off in a new installation. Off, nothing of the budgets is to be seen (button *Budget*,
report, columns); budgets already entered stay stored and are there again when you switch on. You can switch at any time.

## Accounting settings

<a id="accounting-settings"></a>

*Finance → Settings → Accounting* (roles with *Finance – Edit*). Every switch takes effect at once; at the top right *Saved* appears for a
moment with *Undo*, and the menu rebuilds itself when pages are added or removed. The switches below *Use accounting* exist only while it
is on.

| Setting | Default | What it does |
|---|---|---|
| Use accounting | on | off: only invoices, see [Use accounting, or only invoicing](do-i-need-it.md#use-accounting-or-only-invoicing) |
| Use cost centres | off | see [Cost centres](#cost-centres) |
| Use funds | off | see [Funds](#funds); only with cost centres |
| Use budgets | off | see [Budget](#budget) |
| Use expense claims | off | see below |
| Fixed assets and deferrals (for the balance sheet) | off | see below |
| Approval by a second person | off | the four-eyes principle of expense claims, only with *Use expense claims* ([Expense claims](../money/expenses.md)) |
| Delete receipt files after a period | on, 7 years | see below |
| Delete IBAN copies of paid expense claims | on, at the latest 60 days | see below |

### Use expense claims

On, the team submits receipts in the portal, and the treasurer approves and pays them out ([Expense claims](../money/expenses.md)). Off, there
is none of that; you book a refund as an expense. Switching off works only while no claim waits for approval or payout; decided claims stay
stored.

### Fixed assets and deferrals, for the balance sheet

Most clubs need an income and expenditure account: There every amount counts when the money moves. Switch this on only if your tax adviser
prepares a **balance sheet**. Then there are [fixed assets](advanced.md#fixed-assets-and-depreciation) (what is used for many years is written
off over those years) and [deferrals](advanced.md#deposits-for-later-events) (amounts for a later period count only there), and the reports
*Balance sheet*, *Income statement* and *Fixed assets* appear. Switching off works only without fixed assets and without deferrals. Switched on
later, Kasmin defers the next night what is already booked for later events in open periods; closed periods stay.

### Retention of receipts and IBAN copies

Kasmin can delete receipt files and IBAN copies after a period – never bookings, amounts or texts. Deleting runs every night.

- **Receipt files:** the photo or PDF of a finished expense claim (paid, donated, rejected) and of a typed-in booking. They stay for the
  years set (default 7), counted from the end of the calendar year in which the period of the booking ends. The claim and the booking stay,
  with the note *Receipt deleted after the retention period on …*. Files of supplier invoices stay for good.
- **IBAN copies:** the IBAN copied into the claim at a payout by bank. It is deleted as soon as the bank statement confirms the payout, at the
  latest after the days set (default 60). The IBAN the person saved for refunds stays.

Both periods can be switched off (then everything stays for good). Switching on opens a dialog for the period. If a change would let the next
night delete more, the page shows what (e.g. *38 receipt files and 12 IBAN copies*) and saves only when you type the sentence it names.
**Deleted files cannot be restored**; Kasmin's backups hold no receipt files. Only people in the administration change the periods, not REST
or MCP. The legal retention (in Austria 7 years) you clarify with your tax adviser.

## Related topics

- [A club year as an example](example-year.md)
- [Booking](bookings.md)
- [Opening and closing](closing.md)
- [Reports and exports](reports.md)
- [Expense claims](../money/expenses.md)
