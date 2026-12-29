# For advanced users: deposits and fixed assets

## What is it for?

This page is for clubs whose tax adviser prepares a balance sheet. It shows how deposits for later events and large purchases are booked so that every year has only its own income and expenses.

Both exist only if *Finance → Settings → Accounting → Fixed assets and deferrals (for the balance sheet)* is on
([settings](chart-of-accounts.md#fixed-assets-and-deferrals-for-the-balance-sheet)). You need it if your tax adviser prepares a **balance sheet**;
for an income and expenditure account it is not necessary.

## Deposits for later events

<a id="deferrals"></a>

A lodging is often booked a year ahead with a deposit, and families pay when they register. Booked as an expense or income in the year of the
payment, that year would look worse or better than it is. Kasmin therefore **defers** such amounts: A line with an expense or income whose **event** begins
after the end of the period of the booking waits on the system account *Prepaid expenses* (expense) or *Deferred income* (income). On the
**first day of the period of the event** Kasmin moves it to its real account and cost centre. **Without an event nothing is deferred** – choose it when you
enter ([The event of a booking](bookings.md#the-event-of-a-booking)).

**Example:** Ferienlager Waldwiese 2027 begins on 31 July 2027; the periods are calendar years.

| Day | Booking | Debit | Credit |
|---|---|---|---|
| 10.03.2026 | supplier invoice of the lodging, with the event | *Prepaid expenses* (→ Accommodation) 1,000.00 | *Payables to suppliers* 1,000.00 |
| 15.11.2026 | invoices for a deposit of 100.00 for 120 children | *Receivables* 12,000.00 | *Deferred income* (→ Income from events) 12,000.00 |
| 01.01.2027 | moved by Kasmin | *Accommodation* 1,000.00 and *Deferred income* 12,000.00 | *Prepaid expenses* 1,000.00 and *Income from events* 12,000.00 |

The result of 2026 has neither the 1,000.00 nor the 12,000.00 (the balance sheet shows them as a claim and an obligation); 2027 has expense and income, and the
statistics of *Ferienlager 2027* count them.

**When Kasmin moves them:** as soon as the period of the event exists and its first day has come – at night, when you create the period, with
*Book missing documents*, at the latest at the [closing](closing.md#closing) of that period. If the period does not exist yet, the amounts wait
(*when its period is created*); create it in time. If the event is **postponed**, they follow the new date.

**If an event is cancelled:** The dialog when cancelling ([Cancel an event](../events/events.md#cancel-an-event)) asks *Book deposits into the result now?*. Otherwise you
find everything under *Finance → Bookings → Deposits*, with the amounts per event and the day of moving:

1. **Hold:** Kasmin no longer moves the deposits. A refund booked with the event takes them back by itself. *Take back the hold* undoes it.
2. **Book into the result now** (*Booked on*, *Reason*): what is lost is booked for good on its account and cost centre.

### Membership fees for a later period

A membership fee names its period ([Memberships](../people/memberships.md)). An invoice that arises before its period and whose period lies in a
later booking period is deferred in the same way, without an event: The income waits on *Deferred income* and goes on the first day of the period
to the income account of the membership type. Example: The January fee of 2028 (10.00), invoiced in December 2027, is in the balance sheet at the
end of 2027 and is income of 2028. If the period lies in the booking period of the invoice, nothing is deferred.

**Limits:** Documents from before the start of the accounting, fixed assets, allocations and closings are never deferred.

## Fixed assets and depreciation

Tents, a projector, a trailer: things the club buys once and uses for many years. Booking the whole price as an expense in the year of purchase would make that
year look too expensive and the following ones too cheap. Kasmin keeps them in a **register of fixed assets** and spreads the cost over the years of use
(**depreciation**); the balance sheet shows what the asset is still worth.

**When do I use it, when something else?** A fixed asset is what the club uses for **longer than a year** and what is **worth enough**. Small things – a rope, a ball –
are simply expenses. Many countries allow low-value assets to be booked as an expense at once (Austria up to €1,000, Germany up to €800);
Kasmin does not decide that, clarify the limit with your tax adviser.

**Example:** A tent bought on 15 March 2027 for 1,200.00, useful life 5 years = 60 months at 20.00:

| Year | Months | Depreciation | Book value on 31.12. |
|---|---|---|---|
| 2027 | 10 (March to December) | 200.00 | 1,000.00 |
| 2028 to 2031 | 12 each | 240.00 each | 760.00 / 520.00 / 280.00 / 40.00 |
| 2032 | 2 | 40.00 | 0.00 |

### Registering an asset

*Finance → Bookings → Fixed assets → Register asset* (roles with *Finance – Edit*):

| Field | Meaning |
|---|---|
| Name | e.g. *Tent “Big Top”* |
| Acquired on | the day of purchase; depreciation begins in this month |
| Cost | the price including delivery and set-up |
| Useful life (years) | 1 to 100 years; guides: tents 5, a projector 3 |
| Asset account, Depreciation account | where the asset stands in the balance sheet (e.g. *Equipment (fixed assets)*) and the expense account of the depreciation |
| Cost centre | what it is used for; its depreciation is booked there |
| The acquisition | how the purchase stands in the books (below) |
| Book value at the start of the accounting | only for something bought before the first period |

**How the purchase gets into the books** – three ways, so that nothing is booked twice:

1. **With a supplier invoice** (the usual way): Enter the invoice under *Supplier invoices* and choose the **asset account** instead of an expense account.
   The form asks for name, useful life and depreciation account and registers the asset with the invoice.
2. **Booked now from a bank or cash account** (*Paid from*): for something paid directly. Kasmin books *Equipment against bank* (or cash). This booking is
   reversed only together with the asset (*Delete*).
3. **Already booked**: The purchase is already in the books, e.g. in the opening booking. Kasmin books nothing for it.

### How Kasmin depreciates

The cost is spread **evenly over the months** of the useful life. The **month of purchase counts fully**, the month of a disposal no longer; a month belongs to the
period that contains its first day. No cent is lost (1,000.00 over 3 years: 333.33 + 333.34 + 333.33). Kasmin does not apply the Austrian half-year rule; ask your
tax adviser whether you need it for tax.

Depreciation is booked **at the [closing](closing.md#closing)**, one booking per asset dated the last day of the period: depreciation account against asset account, on the
cost centre of the asset. The closing preview shows it already; if the cost centre is allocated, the depreciation is allocated too. Reopening removes it with the
other closing bookings. What is due and not booked (a late registered asset) is made up by the next closing. The report *Fixed assets* shows per asset book value at the start, additions, depreciation, disposals and book value at the end.

### Disposal and sale

*Dispose of / sell* at an asset – sold, given away, broken, lost: *Date*, *Proceeds of a sale* with the account it came in on, and *What happened*. Kasmin books at once the
depreciation up to the month before, the remaining book value as an expense (*Book value of disposed assets*) and the proceeds as income (*Income from the sale of assets*).
*Undo the disposal* reverses that while the period of the disposal is open.

### Assets from before the start of the accounting

What the club already owns you register with the real date of purchase and the cost, as *already booked*. Kasmin calculates the **book value at the start** by the plan; you
enter the amount in the [opening balance sheet](closing.md#opening-balance-sheet). If your books so far show another value, enter it as *Book value at the start of the
accounting*; Kasmin depreciates it over the remaining months. Example: A trailer bought on 1 July 2024 for 3,000.00 (10 years = 120 months at 25.00), accounting from 1 January
2027: 30 months (750.00) were already due, the book value at the start is 2,250.00, 2027 gets 300.00.

### Typical mistakes

- The asset cannot be changed: date, cost and asset account only while Kasmin has booked nothing for the purchase; useful life and book value at the start only while no
  depreciation is booked. Name, note, cost centre and depreciation account always work.
- One of five tents goes: there is no partial disposal. Register parts as assets of their own.

There is only straight-line depreciation by months (no declining balance, no special depreciation); the cost is what was paid, without VAT. REST and MCP: [API](../api/rest.md).

## Related topics

- [Booking](bookings.md)
- [Opening and closing](closing.md)
- [Reports and exports](reports.md)
- [Supplier invoices](../money/organisations.md)
- [Memberships](../people/memberships.md)
