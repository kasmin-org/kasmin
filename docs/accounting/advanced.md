# For advanced users: deposits and fixed assets

## Deposits for later events

<a id="deferrals"></a>

Only while [*Fixed assets and deferrals (for the balance sheet)*](chart-of-accounts.md#fixed-assets-and-deferrals-for-the-balance-sheet) is on.

Accommodation is often booked one to three years ahead, with a deposit. Booked as an expense in the year it is paid, it would make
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
[The event of a booking](bookings.md#the-event-of-a-booking)).

### The example: a deposit of 1,000.00 two years ahead (a test of Kasmin)

Periods are calendar years. *Holiday camp 2029* starts on 22 July 2029, its series books on the cost centre *Holiday camp*.

```text
 2027                              2028                       2029
 ──┬───────────────────────────────┬──────────────────────────┬──────────────────────────────────────
   │10.03. supplier invoice 1,000   │ nothing moves: the       │01.01. Kasmin moves the deposits
   │       Prepaid expenses 1,000   │ period 2029 does not     │       Accommodation 1,000 (Holiday camp)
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
| 10.03.2027 | supplier invoice *Hillside Lodge* with the event | *Prepaid expenses* (→ Accommodation, Holiday camp) 1,000.00 | *Payables to suppliers* 1,000.00 |
| 15.03.2027 | payment | *Payables to suppliers* 1,000.00 | *Bank* 1,000.00 |
| 15.11.2027 | invoice to a payer for the camp 2029 | *Receivables* 400.00 | *Deferred income* (→ Income from events) 400.00 |
| 01.01.2029 | deposit moved (Kasmin) | *Accommodation* (Holiday camp) 1,000.00 | *Prepaid expenses* 1,000.00 |
| 01.01.2029 | deposit moved (Kasmin, same booking) | *Deferred income* 400.00 | *Income from events* (Holiday camp) 400.00 |

Result: the income statements of 2027 and 2028 have neither the 1,000.00 nor the 400.00; their balance sheets show *Prepaid
expenses* 1,000.00 and *Deferred income* 400.00. 2029 has the expense and the income, and the statistics of *Holiday camp 2029* count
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
| The event is **cancelled** | the dialog of cancelling asks *Book deposits into the result now?* with a tick per deposit and holds the others ([Calendar → Deposits of a cancelled event](../events/calendar.md#deposits-of-a-cancelled-event)); held, Kasmin no longer moves them, *Take place after all* takes the hold back. Also by hand: *Finance → Bookings → Deposits → Hold*. A refund booked **with the event** while it is still in a later period takes the deposit back by itself (the credit goes on *Prepaid expenses* too). What is lost: **Book into the result now** (date and reason) – on the real account and cost centre, final |
| A booking for an event whose period has begun already (an old receipt booked late) | deferred in its own year and moved at once into the year of the event |

*Finance → Bookings → Deposits* lists every event with something deferred: the amounts on both accounts, the day they will be moved and the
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
- **Cash basis:** the income and expenditure account counts money when it moves: the deposit is money that left in 2027,
  so it is **expenditure of 2027** on the account it goes into the result on (*Accommodation*, cost centre *Holiday camp*) – a deposit
  received is income of the year it comes in. The deferral stays in the balance sheet, the statement of assets, the journal and the
  statistics of the event; see [Deposits on a cash basis](reports.md#deposits-on-a-cash-basis).
- **Dates of periods:** if the dates of a period are changed after Kasmin moved deposits into it, the move keeps its day.
- Documents from before the start of the accounting are not deferred (they belong to the time before, see the opening). Fixed
  assets, allocations and closings are never deferred.
- REST and MCP: `GET /accounting/deferrals` (`list_deferrals`), `POST /accounting/deferrals/{event}/hold` with `hold` true or false
  (`hold_deferrals`), `POST /accounting/deferrals/{event}/write-off` with `date` and `reason` (`write_off_deferrals`; also needs `approvals:decide`, 0.42); every line of a
  booking has `real_account`; the closing preview has `deferrals` with `moved` and `carried`.

### Membership fees for a later period

A membership fee names its period (a month, quarter, half year or year, see
[Memberships](../people/memberships.md#the-fee-interval)). An invoice made **before its period**, whose period lies in a **later accounting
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
- The move waits while the accounting period of the fee does not exist (create it in time); the joining fee and an invoice of
a whole year without days are never deferred.
- The page *Deposits* and the preview of the closing show the deferred membership fees as a row of their own per first day of their
  period – *Membership fees from 01/01/2028*, with the day they are moved; REST: `membership_fees` in
  `GET /accounting/deferrals` and in the preview of the closing.

## Fixed assets and depreciation

Tents, a projector, a trailer, the kitchen equipment of the camp: things the organisation buys once and uses for many
years. Booking their whole price as an expense in the year of the purchase would make that year look very expensive
and the following ones too cheap. Kasmin therefore keeps them in an **asset register** and spreads their cost over the
years of use – the **depreciation**. A tent for 1,200.00 that lasts five years costs each year 240.00, and the balance
sheet shows what the tent is still worth.

Who can use it: *Finance → Bookings → Fixed assets* for the roles with the right *Finance*; *Auditors* see everything but change
nothing. The accounting must have started (a first period).

**Switch them on first:** *Finance → Settings → Accounting → Fixed assets and deferrals (for the balance sheet)*; off in a new
installation, because only a balance sheet needs them ([Accounting](chart-of-accounts.md#fixed-assets-and-deferrals-for-the-balance-sheet)).

### 1. What is a fixed asset?

Something the organisation **uses for longer than a year** and that is **worth enough** to be listed: a large tent, a
projector, a boat, a trailer. Small things – a rope, a ball, a cheap camping stove – are simply an expense (an expense
claim or a supplier invoice on an expense account).

Many countries let **low-value assets** be booked as an expense at once (in Austria up to 1,000 € without VAT, in
Germany up to 800 €; other countries differ). Kasmin does not decide this: book such things on an expense account.
Confirm the limits that apply to you with your tax adviser.

### 2. Registering an asset

*Finance → Bookings → Fixed assets → Register asset*:

| Field | Meaning |
|---|---|
| Name | e.g. *Tent "Big top"*; with an inventory number if you have one |
| Acquired on | the day of the purchase; depreciation starts in this month |
| Cost | the price including everything needed to use it (delivery, assembly) |
| Useful life (years) | how long it is used, 1 to 100 years (tax tables give guidance, e.g. tents 5, a projector 3) |
| Asset account | where it is kept in the balance sheet: *Equipment (fixed assets)* or an asset account of your own (e.g. *Tents*) |
| Depreciation account | the expense account of the depreciation, default *Depreciation* |
| Cost centre | what it is used for (e.g. *Holiday camp*); its depreciation is booked there every year |
| The acquisition | how the purchase is in the books (see below) |
| Book value at the start of the accounting | only for something bought before the first period (section 6) |
| Note | anything worth remembering (where it is stored, serial number) |

**How the purchase gets into the books** – there are three ways, so that nothing is booked twice:

1. **With a supplier invoice** (the usual way): enter the invoice under *Supplier invoices* and choose the **asset
   account** instead of an expense account. The form then asks for the name, the useful life and the depreciation
   account, and registers the asset with the invoice: acquired on the invoice date, the cost is the amount of the
   invoice. The booking is *Equipment to Payables to suppliers*; the payment follows as for every supplier invoice.
2. **Booked now from a bank or cash account**: for something paid directly (at the shop, by card). Kasmin types the
   booking *Equipment to Bank* (or *Cash*) for you. It is an ordinary typed booking: you find it under *Bookings*. It is
   reversed only together with the asset – *Delete* on the asset reverses it; reversing it alone is refused, because the
   register would keep an asset whose purchase is no longer in the books.
3. **Already booked**: the purchase is already in the books – a booking typed in earlier, an expense claim that you
   corrected, or the **opening booking** for things bought before the accounting started. Kasmin then books nothing for
   the purchase.

Why both a supplier invoice and a typed booking: most purchases come with an invoice, and the invoice has to be paid
anyway – entering it once books the purchase and registers the asset in one step. Things paid on the spot have no
supplier invoice, and things bought before Kasmin are in the opening booking; for them the register entry is enough.
Whichever way: the report of the fixed assets (section 7) compares the register with the asset accounts and shows a
difference if a purchase is missing or booked twice.

### 3. How Kasmin depreciates: by months

The cost is spread **evenly over the months** of the useful life (straight-line depreciation):

- useful life × 12 months; each month gets the same share;
- the **month of the acquisition counts in full**, wherever in the month it was bought;
- the **month of a disposal no longer counts** (section 5);
- a month belongs to the period that contains its **first day** – the month of the acquisition to the period of the
  acquisition day.

```
Tent, bought on 15 March 2027 for 1,200.00, useful life 5 years = 60 months of 20.00

2027  Mar ████ Apr ████ … Dec ████    10 months  200.00   book value 31 Dec 2027  1,000.00
2028  Jan ████ …          Dec ████    12 months  240.00                             760.00
2029                                  12 months  240.00                             520.00
2030                                  12 months  240.00                             280.00
2031                                  12 months  240.00                              40.00
2032  Jan ████ Feb ████                2 months   40.00                               0.00
                                                1,200.00
```

**Cents:** what has fallen due by a day is always *cost × months so far / all months*, rounded to the cent. The cents
therefore never get lost: a projector for 1,000.00 over 3 years is depreciated with 333.33, 333.34 and 333.33 – exactly
1,000.00.

**Why by months** (and not in full years): periods in Kasmin can start on any day and the first one can be short;
things are bought in the middle of a year. Months give the exact amount for every period, whatever its length, and are
easy to check by hand. German tax law prescribes monthly depreciation in the year of the purchase; Austrian tax law
allows a simplification (a full year if the asset was used more than six months of the year, otherwise a half year –
the *Halbjahresregel*), which Kasmin does not apply. For the books of a club monthly depreciation is the exact value;
ask your tax adviser whether you need the half-year rule for taxes.

**Periods that start in the middle of a month:** with periods from 19 October to 18 October, the month of November
starts on 1 November and belongs to the period of that day; a tent bought on 25 October counts October in the period of
25 October. That period then gets 13 months of the tent (October to October), all later ones 12 – the sum is still
the cost.

### 4. Depreciation at the closing

The depreciation of a period is booked **at its closing**, one booking per asset, on the last day of the period:

| Account | Debit | Credit |
|---|---|---|
| the depreciation account (cost centre of the asset) | amount | |
| the asset account | | amount |

The **closing preview** (*Periods → Close*) lists it first – every asset with its amount and cost centre – and the
results of the cost centres in the preview already contain it:

```
Close the period
  0. deposits of events of the period      moved into it first (see Finance → Bookings → Deposits)
  1. depreciation of the fixed assets      booked on the cost centre of each asset
  2. allocation of the allocated cost centres  depreciation of the administration is allocated too
  3. results into the funds                    income and expenses back to 0
```

A projector of the *Administration* (a cost centre that is allocated) is therefore spread over the projects like its
other costs. **Reopening** a period removes its depreciation together with the other bookings of the closing; the next
closing books it again. Between two closings the asset accounts are as at the last closing; the register already shows
the book value of today.

**Catching up.** The closing books everything that has fallen due **since the start of the accounting** and is not booked
yet – normally just the months of the period. An asset registered only after the year it was bought in was closed (the
purchase was *already booked*, the register entry forgotten) gets the depreciation of the closed years with the next
closing, on the cost centre of the asset; a disposal catches up the same way. Nothing is booked into a closed period.

```
Tent, bought 15 March 2027 for 1,200.00 (5 years, 20.00 a month); 2027 closed on 15 January 2028 without it;
registered on 1 March 2028 with "already booked"

Closing 2028   depreciation 440.00 = 200.00 (March to December 2027) + 240.00 (2028)    book value 760.00
Closing 2029   depreciation 240.00                                                  book value 520.00
```

The asset schedule of 2027 shows the tent by the plan (end 1,000.00) and, below, the difference to the asset account,
which has the whole 1,200.00 until the closing of 2028.

### 5. Disposal and sale

*Dispose of / sell* on an asset – it was sold, given away, broken or lost: the day, the proceeds of a sale (if any) with
the bank or cash account they came into, and what happened. Kasmin books at once:

| What | Debit | Credit |
|---|---|---|
| depreciation of this period up to the month before the disposal | Depreciation (cost centre) | asset account |
| what is left of the book value | Book value of disposed assets (cost centre) | asset account |
| the proceeds of a sale | the bank or cash account | Income from the sale of assets (cost centre) |

Afterwards the asset account is free of the asset and the closing books nothing more for it. That the proceeds are
income and the book value an expense (instead of only the difference) shows both in the income statement, as is usual.
*Undo the disposal* reverses these bookings while the period of the disposal is open; the asset is then depreciated
again at the closing.

### 6. Assets bought before the start of the accounting

Things the organisation already owns when it starts with Kasmin are registered with their real acquisition date and
cost and *already booked*:

- **By the plan** (*Book value at the start* empty): what fell due before the first period is taken as depreciated then;
  the register shows the **book value at the start**, which you type in as a booking on the start day (*Equipment* to *Funds*;
  the opening Kasmin makes does not contain it).
- **With an opening value**: if your previous books show another value (e.g. other software, the half-year rule), enter
  it as *Book value at the start of the accounting*. Kasmin depreciates this value evenly over the months of the useful
  life that are left.

Example: a trailer bought on 1 July 2024 for 3,000.00, useful life 10 years (120 months of 25.00), accounting from
1 January 2027. By the plan, 30 months fell due before (750.00): the book value at the start is 2,250.00 and 2027
gets 300.00. With an opening value of 2,000.00 the 2,000.00 are spread over the 90 months left: 2027 gets 266.67.

**Moving the start** (an earlier first period, or other dates of the first one): an opening value is the value on the
first day of the accounting – with another first day it would mean something else, or nothing at all for an asset that
is now bought within the accounting. Kasmin therefore refuses to move the start while an asset has one and names the
assets. Empty *Book value at the start* at them, move the start, and enter the value on the new first day (by the plan
the register shows it at once). In the example: with the accounting from 1 January 2026 instead, the plan gives 18
months before (450.00) and a book value at the start of 2,550.00.

### 7. The report: asset schedule

*Finance → Reports → Fixed assets* for a period lists every asset with **book value at the start**, **additions**
(bought in the period), **depreciation**, **disposals** (book value that left) and **book value at the end** – the
*asset schedule* (*Anlagenspiegel*) an auditor expects. Below the total it shows the **balance of each asset account**
in the books and, if it differs from the register, the difference. While the period is open the report is
*provisional*: its depreciation is booked at the closing, so the accounts are still higher by it. Excel, CSV and PDF as
for every report.

### 8. Example, step by step

Invented numbers; the periods are calendar years, the organisation has the cost centres *Holiday camp* (carries its
result) and *Administration* (allocated, the rest to the holiday camp).

1. On 15 March 2027 the organisation buys a **tent** for 1,200.00 (5 years, *Holiday camp*), paid from the bank: *Register
   asset*, *booked now from Bank*: **Equipment 1,200.00 to Bank 1,200.00**.
2. On 1 January 2027 it bought a **projector** for 1,000.00 (3 years, *Administration*), also from the bank.
3. The administration also paid stamps for 66.67.
4. **Closing 2027**: the preview shows the depreciation *Tent 200.00* and *Projector 333.33*. The administration has costs
   of 400.00 (66.67 + 333.33), which are allocated to the holiday camp; the holiday camp ends with −600.00 (200.00 of its
   own and 400.00 allocated), which goes into its fund. Booked: **Depreciation (Holiday camp) 200.00 to Equipment** and
   **Depreciation (Administration) 333.33 to Equipment**. The equipment is now worth 1,666.67 – the report shows
   1,000.00 for the tent and 666.67 for the projector, and the account matches.
5. 2028: the tent gets 240.00.
6. On 10 July 2029 the tent is **sold for 500.00 in cash**. Kasmin books **Depreciation 120.00** (January to June),
   **Book value of disposed assets 640.00** (1,200.00 less 28 months of 20.00) and **Cash 500.00 to Income from the
   sale of assets**. The holiday camp shows the loss: 120.00 + 640.00 − 500.00 = 260.00. The report 2029 shows for the
   tent: start 760.00, depreciation 120.00, disposal 640.00, end 0.00.

These examples are tests of Kasmin.

### 9. Good to know – and the limits

- **Only straight-line depreciation by months.** No declining-balance or special depreciation, no write-up, no half-year
  rule (section 3).
- **No partial disposal.** If only part of an asset goes (two of five tents), register the parts as separate assets.
- **Changes:** name, note, cost centre and depreciation account can always change (they apply to what is booked from
  then on). Date, cost and asset account only while Kasmin has booked nothing for the purchase; useful life and opening
  value only while no depreciation is booked. A wrong asset is deleted only while nothing is booked for it – a booking of
  the purchase that Kasmin typed in is reversed with it; one from a supplier invoice goes with the cancellation of the
  invoice.
- A **cash discount or credit note** on the invoice of an asset lowers its cost – only before its first depreciation.
- **No value-added tax:** the cost is what was paid.

### 10. REST API and MCP

Scopes `finance:read` / `finance:write`; see [REST API](../api/rest.md).

- `GET /accounting/assets` (`disposed`, `account`): with `book_value` (today, by the plan), `start_value`, the
  `depreciation_per_year` and the acquisition.
- `POST /accounting/assets` (`name`, `acquired_on`, `cost`, `useful_life_years`, `account`, `depreciation_account`,
  `cost_center`, `acquisition` = `existing` or `booking` with `paid_from`, `opening_value`, `note`),
  `PATCH /accounting/assets/{id}`, `DELETE /accounting/assets/{id}`.
- `POST /accounting/assets/{id}/dispose` (`date`, `proceeds`, `account`, `note`), `POST /accounting/assets/{id}/undo-disposal`.
- A supplier invoice on an asset account: `POST /accounting/supplier-invoices` with `asset` (`useful_life_years`, `name`,
  `depreciation_account`).
- The closing preview `GET /accounting/periods/{id}/closing` has `depreciation`; the report
  `GET /accounting/reports/fixed_assets` (`period`).

MCP tools: `list_fixed_assets`, `create_fixed_asset`, `update_fixed_asset`, `delete_fixed_asset`, `dispose_fixed_asset`,
`undo_asset_disposal`.
