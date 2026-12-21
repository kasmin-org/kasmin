# Chart of accounts, cost centres and funds

## Chart of accounts

<a id="chart-of-accounts"></a>

*Finance → Overview* (up to 19b the page was called *Chart of accounts*) shows the accounts the way
organisations know them from their bookkeeping: **two columns side by side**, for the period chosen at the top – first the
[booking period](do-i-need-it.md#booking-period) of the menu.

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
left out while they have no balance. The page **Bank and cash accounts** is gone: the balances of the bank and cash
accounts are in the group *Cash and bank* of the assets, their ledger is a click away, and the comparison with the bank statement
is on the page of the bank import – see [Balances of bank and cash](closing.md#money-accounts).

### Groups

Every account belongs to exactly one group of its type; a group belongs to one type for good. A new installation has these
groups (names in the language of the installation, all of them can be renamed, sorted, added to and deleted when empty):

| Type | Groups and the accounts of Kasmin in them |
|---|---|
| Assets | **Cash and bank** (Bank, Cash) · **Current assets** (Receivables, Other receivables, Prepaid expenses) · **Fixed assets** (Equipment) |
| Liabilities | **Current liabilities** (Payables to suppliers, Liabilities, Expenses to pay back, Credits) · **Deferrals and unclear items** (Deferred income, Unclear payments) |
| Equity | **Funds and equity** (Funds (equity)) |
| Income | **Members and donations** (Membership fees, Donations) · **Events** (Income from events, Cancellation fees, Discounts given) · **Further income** (Interest, Other income, Income from the sale of assets) |
| Expenses | **Events** (Accommodation, Food, Travel, Material, Activities, Team) · **Administration** (Advertising, Insurance, Software and website, Postage, Bank fees, Other expenses) · **Depreciation and allocations** (Depreciation, Book value of disposed assets, Internal allocations) |

The name of a group is unique within its type – *Events* can be a group of the income and one of the expenses.

The reports follow the groups: the **income statement**, the **balance sheet**, the **income and expenditure account**, the
**statement of assets** and the **budget** list every group with its accounts and a line *Total &lt;group&gt;*; groups whose accounts
are all 0 are left out.

**Funds.** The funds (pots of the equity, see [Funds](#funds)) are not accounts: they are shown one by one under the account
*Funds (equity)* (*of it General fund …*), not as groups of their own. An organisation with many funds keeps them apart with the
funds themselves; groups of the equity are for other equity accounts (e.g. one typed in for a reserve).

### Editing the chart of accounts

*Finance → Chart of accounts* (roles that may edit *Finance*; also *Overview → Edit chart of accounts*) lists per type its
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
  IBAN (assets) and active. ✎ of a group renames it; a group is deleted only
  while it is empty and not the last of its type.

**The type of an account stays** while it is a system account, has bookings, or a membership type, an instalment of
an event, a budget, a document not booked yet, an outgoing line of a bank statement not matched yet, a SEPA file
or a payment of a supplier invoice names it – they would book on an account of the wrong type. The
form then offers only the groups of the same type and says why; REST answers `422` with the reason, e.g. *The type cannot change
while membership types book their fees on this account (Youth). Choose another income account for them first.*

### Account numbers

Every account has the field *Number (optional)*. Leave it empty while the chart works with names only. A number is needed when your
tax adviser takes the bookings into accounting software (the [export](reports.md#export-for-the-tax-adviser) in the layout *BMD/DATEV* needs the
account numbers of their chart of accounts). An account with a number shows it in front of its name (*6100 Food*), and once an account
has a number the overview can **sort by account number** within each group.

### Limits

- One level of groups – no groups within groups; the five types are fixed.
- Funds are not grouped (see above).
- The overview shows a period; for a day in between use the reports *Balance sheet* and *Statement of assets*.

REST and MCP: `GET /accounting/account-groups` (`list_account_groups`, with `period` also balances and totals),
`POST|PATCH|DELETE /accounting/account-groups` (`create_account_group`, `update_account_group` – name, `sort`, `accounts` in their
new order –, `delete_account_group`), the account with `group` – see [API](../api/rest.md).

## Cost centres

<a id="cost-centres"></a>

*Finance → Settings → Accounting → Use cost centres* is a toggle like *Use budgets* and *Use funds*. Switching it on and off asks once
and takes effect at once; switched on later, everything booked stays where it is (see
[A new cost centre counts from now on](#a-new-cost-centre-counts-from-now-on)). Internally every booking always has a cost centre; there is always one
standard cost centre, *General*. Switched off, everything is booked on it and the field is hidden. It can be switched off again
only while there is just one cost centre and it carries its result.

A cost centre is **one over all years** and is **active** or not (✎ *Active*, like an account): an inactive one is no longer
offered for new bookings and documents, keeps its bookings, and what already names it (an expense claim not approved yet, a fixed
asset) still books on it. A project that comes back is simply activated again – its fund carries on. The standard cost centre is
always active and cannot be deleted; rename it if *General* does not fit. Every cost centre is of one kind:

- **Carries its result**: at the closing its result goes into its fund.
- **Is allocated**: it has no fund; at the closing its costs are spread over cost centres that carry their result, by the
  allocation key of the period. Allocations never go to a cost centre that is allocated itself.

**Deleting** is not possible for the standard cost centre, while a key of an open period gives it an allocation, or while it has
bookings in closed periods (reopen them, or deactivate it instead). **Bookings are never deleted:** as long as anything names the
cost centre, *Delete* asks for the cost centre everything moves to – bookings, budgets, event series, membership types, lines of
single invoices, the start states of the opening, payments booked elsewhere and the documents that book on it later (expense
claims, supplier invoices, fixed assets). A backup is made before. A cost centre nothing names is deleted at once.

Example: *Hike 2026* has 12 bookings and a budget. *Delete* → *Move to: Hiking* → the 12 bookings and the budget are on *Hiking*,
*Hike 2026* is gone. Whoever only wants it out of the selection sets it inactive instead.

### A cost centre per event series

Every **event series** books on one cost centre, and every event of the series books on it – there is **no cost centre per
event**. *Events → Event series → New*: the field *Cost centre* suggests **New cost centre with the name of the series**; saving
creates it (it carries its result into the general fund), or reuses the cost centre that
already has this name. Choose an existing one instead when two series belong to the same project.

```text
 series "Holiday camp" ───────────────► cost centre "Holiday camp"
   ├─ Holiday camp 2027  ─┐               ▲
   ├─ Holiday camp 2028  ─┼── invoices, expense claims and supplier invoices of the event
   └─ Holiday camp 2029  ─┘
 series "Alumni weekend" ────────────► cost centre "Alumni weekend"
 an event without a series ──────────► the standard cost centre
```

**One rule decides the cost centre** of a booking that comes from a document, in this order: the one chosen on the line (single
invoices, expense claims, supplier invoices, fixed assets, typed-in bookings), else the one of the membership type (membership
fees), else the one of the **series** of the event, else the standard cost centre. There is no cost centre per instalment and
none per account.

**Why one per series:** the years of a project are compared on one cost centre and its fund collects them over the years; a
cost centre per event would make a new one every year. The statistics per event and the field *Event* on the lines of a booking
still tell the events of a series apart (see [The event of a booking](bookings.md#the-event-of-a-booking)).

**Limits:** the field is only there while the accounting and cost centres are used; a series created before (or while they were
switched off) has none – choose one when editing it. Renaming a series does not rename its cost centre. A single event has no cost centre of its own:
REST and MCP refuse `cost_center` on an event and show the one of its series.

### A new cost centre counts from now on

Kasmin never moves bookings by itself. What is booked stays on the cost centre it was booked on:

| What you do | What happens |
|---|---|
| Switch *Use cost centres* on later | Everything booked so far stays on the standard cost centre. Series without a cost centre keep booking on it until you choose one when editing the series. |
| Give a series a(nother) cost centre | From now on its events book on it. Their bookings so far stay on the old one. |
| Delete a series | The dialog asks where its events go: to no series (standard cost centre) or into another series. From then on they book there; what is booked stays. |

**It is easiest** to change at the beginning of a period: then every year is on one cost centre as a whole. Bookings already made
are moved, if wanted, with [Change several bookings at once](#changing-several-bookings-at-once): filter by the event or the
cost centre, tick all, *Change* → *Cost centre*.

**Counter-bookings** – a reversal, a credit note, a cancelled approval of an expense claim, a cancelled supplier invoice – always
take a line back where it is. Example: craft material of 61.70 was booked on *General*, then the series gets the cost centre
*Alumni*. The approval is cancelled: *General* is at 0.00 again. Approved anew, the 61.70 are on *Alumni*.

### Changing several bookings at once

In *Bookings*, tick the bookings and click **Change 3**. Tick *Cost centre* and/or *Account* (*Replace the account* … *by* …),
give a short reason for all of them, and look at *What happens*: it names the bookings that do not change and why. Only income and
expense lines change; amount, date, text, receipt and the bank or cash side never. The document behind the booking (an expense
claim, a supplier invoice, a payment booked elsewhere, the line of a single invoice) changes with it.

Example: booking no. 412 of 14/03/2027, craft material 61.70, was booked on *7600 Other expenses* and *General*.

```text
before   debit  7600 Other expenses   61.70   General      credit  2800 Bank  61.70
after    debit  7200 Material         61.70   Holiday camp credit  2800 Bank  61.70
         Changed on 20/12/2027 by Alex Ash: cost centre General → Holiday camp, account 7600 Other expenses → 7200 Material.
         Reason: wrong account
```

The note stays at the booking for good (in its own table, not deleted with the audit log). A later reversal, credit note,
cancelled approval or cancelled supplier invoice takes the line back where it is now: 7200 and *Holiday camp* are at 0.00 again.

**What does not change:** bookings in closed periods (reopen first; the new closing counts anew), reversed bookings and reversals,
credit notes and cancellations of supplier invoices, and bookings whose document has one (the pair must cancel out), bookings Kasmin makes by its own rules
(closing, allocation, opening, depreciation, disposal of assets, deferrals) and lines on accounts with a meaning of their own
(discounts, reminder and cancellation fees, depreciation, allocations, sales of assets). An account is only replaced by an active
one of the same type (expense by expense, income by income); the new cost centre is active. All bookings of the same document
change together, and only the parts of the document that the changed lines were on follow (a line of a single invoice on
another account keeps its values). **A line of an event keeps the cost centre of the series of the event** (without a series the
standard one) – the same rule as for a typed-in booking; its account may change. To move such lines, give the series the cost
centre first, then choose that one. A booking that fails to save is named with the reason; the others are changed. At most 500 at once; only who may edit the finances. A period exported for the tax adviser before shows the old
values in that file – export it again.

## Funds

<a id="funds"></a>

Funds are also called **reserves** (in German *Rücklagen*, in an Austrian balance sheet often *zweckgebundene Rücklagen*). Think of
them as **pots**: each fund collects the results of the cost centres that carry their result into it, over the years, and money
moved to it by a decision of the board (*Move money to another fund*, e.g. to put money aside for new tents). A fund can become
negative after a year with a loss; the closing then shows a warning.

Funds are **optional**: *Finance → Settings → Accounting → Use funds* (only with cost centres). Switched off, all results go to the *General fund*,
the free equity. A fund is no bank account: its balance includes open invoices and claims; where the money of a reserve lies (e.g. a
savings account) the chart of accounts shows. A fund can be deleted when it holds nothing and no cost centre uses it.

## Allocation, step by step

1. **The administration has costs.** During the year there are costs that belong to no project: website, software, bank fees,
   postage – say **2,000.00**. They are booked on the cost centre *Administration*.
2. **The administration has no fund**, so it is *allocated* and must be at 0 after the closing: its costs are spread over the
   projects by the **key** of the period (*Periods → Allocation keys*).
3. **A key can hold fixed amounts.** For example: *the weekend pays a fixed 300.00, the youth group a fixed 100.00, the rest goes
   to the holiday camp.* In a normal year: weekend 300.00, youth group 100.00, holiday camp 2,000.00 − 400.00 = 1,600.00.
4. **Fixed amounts come first, then percentages of what is left; what is left then goes to the one "rest" cost centre or is
   shared in proportion to the income** of the cost centres marked so.
5. **The costs are smaller than the fixed amounts.** If the administration cost only **200.00**, the fixed amounts (400.00) would
   be more than the costs – the administration would end in the plus and the weekend would pay for the camp. Kasmin therefore
   **cuts every fixed amount in the same proportion** (here to one half: weekend 150.00, youth group 50.00, camp 0.00) and says so
   in its own message when closing. If you do not want that, cancel and change the key of this period. The next period takes over
   the key **as it was set**, not the cut amounts.
6. **The administration is in the plus** (e.g. after a large donation of 500.00 more than its costs): the fixed amounts pay nothing
   and get nothing; the surplus goes to the percentages and the rest – here the camp gets +500.00.

| Costs of the administration | Weekend (fixed 300) | Youth group (fixed 100) | Holiday camp (rest) |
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
*Periods → Budget* plans every cost centre that is active or has bookings or a budget in the period **per account** (*Add
account*): the planned amount of each income and expense account, as the income statement shows it – planned income and planned
costs are both positive (food 2,000.00, not −2,000.00). The planned result of the cost centre is **their sum: planned income minus
planned costs**; the dialog shows it below the accounts.

```text
Holiday camp 2027
  Income from events   9,000.00  (income)   ┐
  Food                 2,000.00  (costs)    ├──► planned result = 9,000.00 − 2,000.00 − 1,800.00 = 5,200.00
  Travel               1,800.00  (costs)    ┘
```

Rules:

- Only **income and expense accounts** have a budget. In a cost centre with a budget, an account without one counts as planned with 0: everything booked on it is a difference.
- *Discounts given* is an income account that lowers the income: plan it negative (e.g. −150.00), as the income statement shows it.
- **Allocations** are booked at the closing on the expense account *Internal allocations*. To compare them, plan them there: the
  holiday camp that bears the costs of the administration plans *Internal allocations* 300.00; the administration plans its costs
  (e.g. postage 300.00) and *Internal allocations* −300.00 – its planned result is 0.00, as its result is after every closing.
- A budget belongs to one period. A new period starts without one; the one of the previous period can be taken over (below).
- **Deleting a cost centre** moves its budget with its bookings to the cost centre you choose, account by account; where both
  planned the same account, the amounts are added. The planned result of the two together stays the same.
- An account without bookings can still change its type; as an asset or liability account its budget no longer counts.
- **A closed period keeps its budget as it was closed**: *Budget* shows it read only, with the hint *The period
  2027 is closed: its budget stays as it was closed*, and has no *Save*; REST and MCP (`save_budgets`, `copy_budgets`) answer `422`
  (*The period 2027 is closed. Reopen it first to change anything in it.*). A cost centre with a budget in a closed period cannot be
  deleted (its budget would move along). To correct it, reopen the period, change the budget and close it again – the
  reopening is in the audit log with its reason.

```text
2027 closed with "Holiday camp: food 2,000.00"
   │
   ├── Budget → change to 2,200.00 ──────────────────► read only, nothing saved (REST/MCP 422)
   │
   └── Reopen 2027 (reason "Budget corrected") ──► Budget 2,200.00 ──► close 2027 again
```

### Taking over the budget of the previous period

A new period starts with **no budget** – Kasmin never copies one by itself, because last year's plan is rarely this year's. When it
fits as a start, take it over and change what is different:

- **When creating the period:** tick *Take over the budgets of the previous period* (off by default) in *Periods → New period*.
- **Later:** *Periods → Budget from previous period* in the row of the period – only while the period has **no budget yet**. A budget
  that is there already is changed directly under *Budget*.

What is taken over: the budgets per account of every **active** cost centre, as they were planned. The previous period stays as it
is. **Closed periods** cannot take over a budget (the button is not shown, REST and MCP answer 422); reopen the period first. Every
value that comes is in the audit log, and the take-over itself as `period.budgets_copied` (with the period it came from and the number
of values). Through REST and MCP: `POST /accounting/periods/{period}/budgets/copy` (`copy_budgets`), `422` for a period with a budget;
`POST /accounting/periods` takes `copy_budgets: true` (`create_period`).

### Plan and actual

The report **Cost centres** shows the planned result of every cost centre next to its result after the allocation and the
difference (result − plan; positive = better than planned).

The report **Budget (plan and actual)** shows per cost centre – or for the one chosen – every income and expense account that has a
budget or bookings in the period, with plan, actual and difference, the totals of income and expenses and the result. Amounts are
shown as in the income statement (income and costs positive); the **difference is positive where it is better than planned**: more
income, fewer costs. Allocations count once they are booked (at the closing), the closing bookings do not.

Example (invented numbers): the holiday camp is planned as above. Booked in 2027: participation fees 9,350.00 with 150.00 discounts,
food 2,140.00 and travel 1,800.00.

| Account | Plan | Actual | Difference |
|---|---|---|---|
| **Holiday camp** | | | |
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

The same with the allocation: the holiday camp also plans *Internal allocations* 300.00 (planned result 4,900.00), the administration
plans postage 300.00 and *Internal allocations* −300.00 (planned result 0.00). The administration spends 280.00 on postage; the
closing allocates them to the camp (key: the rest to the holiday camp):

| Cost centre | Account | Plan | Actual | Difference |
|---|---|---|---|---|
| Holiday camp | Internal allocations | 300.00 | 280.00 | 20.00 |
| Holiday camp | Result | 4,900.00 | 4,980.00 | 80.00 |
| Administration | Postage | 300.00 | 280.00 | 20.00 |
| Administration | Internal allocations | −300.00 | −280.00 | −20.00 |
| Administration | Result | 0.00 | 0.00 | 0.00 |

Good to know:

- **Limitations:** a budget is per cost centre and period – not per event and not over several periods; it is only taken over into the
  next period when asked (above). Without cost centres there is one budget, the one of the standard cost centre.
- **Advantages:** nothing to type twice – the actual figures come from the bookings; the plan can be changed at any time without a
  trace in the books; the report can be exported as Excel, CSV or PDF for the board or the general assembly.
- REST and MCP: see [API](../api/rest.md) (`get_budgets`, `save_budgets`, `copy_budgets`, `get_report` with `budget`).

These examples are tests of Kasmin.

### Use budgets

*Finance → Settings → Accounting → Use budgets* switches the budgets on and off – next to *Use cost centres* and
*Use funds*, and like them only shown while the [accounting is used](do-i-need-it.md#use-accounting-or-only-invoicing). A new installation has
them **off** unless the box *Budgets* was ticked in the [installer](../installation/technical/installer.md#accounting).

**Why a switch:** many organisations never plan a budget in Kasmin – they keep it in a spreadsheet or not at all. For them the
dialog, the button, the checkbox, the report and two empty columns are only noise. Switched off, nothing of the budgets is shown;
switched on, everything is there again.

| Use budgets | on | off |
|---|---|---|
| *Periods → Budget* and *Budget from previous period* | shown | not shown |
| *Periods → New period*: *Take over the budgets of the previous period* | shown (off by default) | not shown, nothing is taken over |
| Report *Budget (plan and actual)* | in the list of reports | not in the list |
| Report *Cost centres* | with *Budget* and *Difference* | without these two columns |
| [Report pack](reports.md#report-pack-for-the-audit) | with the budget when the period has one | without the budget |
| REST and MCP (`get_budgets`, `save_budgets`, `copy_budgets`, `get_report` with `budget`, `copy_budgets: true` when creating a period) | as described above | **`409`** with the reason (MCP: the error `HTTP 409`) |
| Budgets entered before | used | **kept**, only not shown |

```text
 2027: Use budgets on ──► holiday camp planned 5,200.00, administration postage 300.00 (3 + 1 values stored)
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
- REST and MCP: `use_budgets` in `GET|PATCH /settings` (`update_settings`), see [API](../api/rest.md).

### Use expense claims

*Finance → Settings → Accounting → Use expense claims* is **off** in a new installation. On, the team sends in its receipts in the portal,
and the treasurer approves and pays them ([Expense claims](../money/expenses.md)). Off, there is nothing of it: no page in the portal and in the
finances, no notifications about it, and REST and MCP answer `409`. Without expense claims you enter a reimbursement as a typed booking.

It can be switched off only while no claim waits for its approval or payout. Claims that were decided stay stored and are back when it is
switched on again. REST and MCP: `use_expenses`.

### Fixed assets and deferrals, for the balance sheet

*Finance → Settings → Accounting → Fixed assets and deferrals (for the balance sheet)* is **off** in a new installation. Most clubs need a
statement of income and expenditure: there, every amount counts when it is booked. Only a **balance sheet** needs the two things this
switch brings:

- **[Fixed assets](advanced.md)**: what is used for many years is written off over these years.
- **[Deferrals](advanced.md#deposits-for-later-events)**: amounts for an event or a membership fee of a later period count only in that period.

```text
 Deposit of 1,000.00 in 2027 for the camp of 2028
   off: costs of 2027: 1,000.00     costs of 2028: 0.00
   on:  costs of 2027: 0.00         costs of 2028: 1,000.00     (in 2027 on "Prepaid expenses")
```

- **Switched on later**, Kasmin defers in the coming night what is booked for later events in open periods already. Closed periods stay
  as they are.
- **Switched off** only while there is no fixed asset and nothing is deferred any more; the message says what is left.
- REST and MCP: `use_balance_sheet`; while it is off, the endpoints of the fixed assets and deferrals answer `409`.

**Kasmin does not replace a tax adviser.** The formal annual statement – the balance sheet with notes, what the law of your country asks of
it, and the tax return – is made by your tax adviser; Kasmin gives the figures for it ([report pack](reports.md#report-pack-for-the-audit)).

## Accounting settings

<a id="accounting-settings"></a>

*Finance → Settings → Accounting* holds the settings that belong to the accounting, for the roles that may
edit *Finance* (*Administrator*, *Board*, *Treasurer*). The switches *Use cost centres*, *Use funds* and *Use budgets*
are here too, right below *Use accounting* (only while it is on; funds need cost centres); the global settings only point
here. The bank account, numbers and reminders of invoices are in the invoice settings.

Every switch on this page takes effect at once: flipped, it is saved, *Saved* with *Undo* shows at the top right for about
five seconds, and the menu is built again when pages appear or disappear. *Use accounting*, switching off cost centres and
the four-eyes principle ask first and name the consequences. The retention periods are switches with a value: switching
on opens a dialog with the period (proposed: 7 years for receipt files, 60 days for IBAN copies); while on, the period and
*change* stand next to the switch. Switched-off parts are gone also by address and through REST and MCP (409). Details:
[Settings and switches](../administration/system.md).

| Setting | Meaning |
|---|---|
| Use accounting | on; off = only invoicing – see [Use accounting, or only invoicing](do-i-need-it.md#use-accounting-or-only-invoicing). While it is off, the page shows only this switch |
| Approval by a second person | the four-eyes principle of expense claims, switched on only while at least two people can approve – see [Expense claims](../money/expenses.md#approval-by-a-second-person-four-eyes-principle) |
| Delete receipt files after a period | on, **7 years** – see below |
| Delete IBAN copies of paid expense claims | on: as soon as the bank statement confirms the payout, **at the latest after 60 days** – see below |

### Retention of receipts and IBAN copies

**What is deleted.** Two kinds of files and data, each with its own period, and **nothing else** – never a booking, an
amount, a date or a text:

| | What | Kept | Deleted |
|---|---|---|---|
| Receipt files | the photo or PDF of an expense claim that is done (paid, donated or rejected) and of a typed booking | the claim and the booking with everything else, the receipt number | the file; claim and booking say *Receipt deleted after the retention period on …* |
| IBAN copies | the IBAN Kasmin copies into a claim when it is paid out by bank | the claim, the name of the account holder, the IBAN the person saved for refunds | the copy in the claim |

A claim that waits for a decision or for the payout keeps its receipt, however old it is. Receipt files of typed bookings
count as well: they are documents of the accounting like the receipts of expense claims, and one rule for all of them is
easier to keep. Every period can be switched off – then the files or copies are kept for good. Only files in the folders of
receipts are ever deleted, and a file that another claim or booking still needs stays until that one is due as well. Not
part of the retention (kept for good): the files of [supplier invoices](../money/organisations.md) and the IBAN copies of supplier
payments.

**How long.** A receipt file is kept for the years set, counted from the **end of the calendar year in which the
accounting period of its booking ends** – the way the legal retention of accounting documents is counted in many
countries (in Austria 7 years, § 132 BAO; other countries differ – check it with your tax adviser). The day of the booking is the latest booking of the
claim (approval, payout, donation) or the date of a typed booking; a rejected claim counts with its date. Without a period
the calendar year of that day counts. An IBAN copy is deleted **as soon as the bank statement confirms the payout** – a line of an
imported statement is matched with it in the [bank reconciliation](../money/payments.md): the money has arrived, the copy is no
longer needed to check it. Without that, it is deleted **at the latest** the days set (default 60) after the day the payout was
**recorded** in Kasmin – not the day of the payout typed in, which can lie in the past or the future; 0 deletes it in the night
after. Why not at once: until the money has arrived, the copy shows which IBAN the transfer went to, e.g. when a payout comes back
(wrong IBAN, account closed).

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

The periods are changed **only here, in the admin interface** (Q42): the REST API and MCP read them
(`GET /settings`, `get_settings`) but refuse to change them with `422` – a setting that deletes data needs a person who sees the
numbers and types the sentence (see [REST API → Settings only in the admin interface](../api/rest.md#settings-only-in-the-admin-interface)).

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

**Advantages and limits.** Personal data is kept no longer than needed (IBANs) or than the law asks (receipts), without
anybody having to remember it. The books stay complete: amounts, texts and receipt numbers remain, so reports and the
closing never change. Kasmin cannot know the period your law asks for – the default of 7 years matches Austria. Files that other programs keep (e.g. the bank) are not touched.
