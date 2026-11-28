# Accounting

Kasmin keeps a double-entry bookkeeping: every booking has lines with debit and credit, and both sides add up to the
same amount. Invoices, payments, refunds and expenses are booked automatically; everything else is typed in under
*Accounting → Bookings*. You find everything in the area **Accounting**.

Expense claims of the team and advances: see [Expense claims and advances](expenses.md).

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

## Periods

A period is a span of dates, e.g. 19 October to 18 October, so that a membership fee invoiced in autumn belongs to the
year of the next summer camp. *Accounting → Settings → Periods → New period*: the first period starts the accounting; every
further one follows the one before without a gap and takes over its active cost centres and allocation keys. Documents
after the last period make the next one by themselves (at most two years ahead).

When the first period is created – or its start is moved earlier – Kasmin books every invoice, credit note, payment and refund
dated from its start on. *Book missing documents* on the same page does this again at any time (e.g. after a booking failed
because its period was closed); Kasmin also tries every night. Documents from **before the start** are not booked: what is open
at the start (receivables and credits per family, expenses to pay back) goes into an **opening booking** typed in with the person
on each line. Payments made before the start that move later (e.g. to a credit after a cancellation) are not booked either –
check open items after such a change and correct them with a typed booking for the person.

The first period cannot start after its first booking, nor the last one end before its last booking: no booking may be left
without a period. A period before a closed one can only be added after reopening it.

The dates of an **open** period can be changed later (*Change name and dates*): bookings belong to a period by their date, so they
move along, and the neighbouring period moves with it. Kasmin shows beforehand how many bookings will belong to another
period. Opening values are never stored but computed, so they are always right.

A **closed** period is locked: nothing with a date in it can be booked, changed or deleted. *Reopen* lists the periods
that are reopened with it – every later closed period, because their opening values change – and asks for a reason.

## Bookings

*Accounting → Bookings → New booking*: date, text, receipt number and receipt (photo or PDF), and any number of lines –
e.g. one shop receipt for food and material paid in cash:

| Account | Debit | Credit |
|---|---|---|
| Food | 30.00 | |
| Material | 12.50 | |
| Cash | | 42.50 |

Income and expenses always get a cost centre; without one, the standard cost centre of the account or the standard cost
centre is taken. Numbers run over all years. A booking is never changed or deleted: **Reverse** books the same amounts on the
opposite sides, so everything stays traceable.

## Cost centres

*Global settings → Use cost centres* switches them on. Internally every booking always has a cost centre; there is always one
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

## Funds

Funds are also called **reserves** (in German *Rücklagen*, in an Austrian balance sheet often *zweckgebundene Rücklagen*). Think of
them as **pots**: each fund collects the results of the cost centres that carry their result into it, over the years, and money
moved to it by a decision of the board (*Move money to another fund*, e.g. to put money aside for new tents). A fund can become
negative after a year with a loss; the closing then shows a warning.

Funds are **optional**: *Global settings → Use funds* (only with cost centres). Switched off, all results go to the *General fund*,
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

*Periods → Budget* takes the planned result of every cost centre that is active in the period: income minus costs, so planned costs
are negative. Example: the summer camp plans 1,500.00 surplus, the administration −300.00. The report *Cost centres* shows the budget
next to the result after the allocation and the difference (result − budget; positive = better than planned). A budget books nothing,
so it can be changed at any time, also in a closed period. An empty field means no budget.

## Closing

*Periods → Close* first shows a preview: per cost centre the result, the allocation and the result after it; per fund the value
before, the result and the value after; and every warning (cut fixed amounts, a cost centre with income that is in no key, a fund
that becomes negative). Errors (an allocated cost centre without a key, an earlier period still open) block the closing. Closing books
the allocations, carries every result into its fund, sets income and expenses back to 0 and locks the period. Periods are closed in
the order of their dates.

## Bank and cash accounts

*Accounting → Bank and cash accounts* shows the balance of every money account. Type in the balance of the bank statement to compare,
and see the funds assigned to the account. *Ledger* opens all lines of the account with the running balance.

## Reports

*Accounting → Reports*: balance sheet on a day, income statement of a period (optionally of one cost centre), cost centres (income,
expenses, allocation, result, budget and difference), statement of funds (opening, result, transfers, end – provisional while the
period is open), ledger of an account and open items per person. Every report can be downloaded as Excel, CSV or PDF.

## Accounting settings

*Accounting → Settings → Accounting settings* holds the settings that belong to the accounting, for the roles that may
edit *Finance* (*Administrator*, *Board*, *Treasurer*); the switches *Use cost centres* and *Use funds* stay in the global
settings, the bank account, numbers and reminders of invoices in the invoice settings.

| Setting | Meaning |
|---|---|
| Approval by a second person | the four-eyes principle of expense claims, switched on only while at least two people can approve – see [Expense claims](expenses.md#approval-by-a-second-person-four-eyes-principle) |
| Delete receipt files after a period | on, **7 years** – see below |
| Delete IBAN copies of paid expense claims | on, **0 days**: in the night after the payout – see below |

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
receipts are ever deleted, and a file that another claim or booking still needs stays until that one is due as well.

**How long.** A receipt file is kept for the years set, counted from the **end of the calendar year in which the
accounting period of its booking ends** – the way the legal retention of accounting documents is counted in many
countries (in Austria 7 years, § 132 BAO; other countries differ – check it with your tax advisor). The day of the booking is the latest booking of the
claim (approval, payout, donation) or the date of a typed booking; a rejected claim counts with its date. Without a period
the calendar year of that day counts. An IBAN copy is kept for the days set after the day the payout was **recorded** in Kasmin – not
the day of the payout typed in, which can lie in the past or the future; 0 deletes it in the night after, because it is
needed only for the SEPA file of the payout.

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

```text
Payout by bank ──► IBAN copied into the claim ──► SEPA file
                                          │
                          days after the payout (0 = the next night)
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
| Kim's craft material, 61.70, paid out by bank on 5 November 2026 – IBAN copy | 5 Nov 2026 | – | 5 Nov 2026 (0 days) | 6 Nov 2026 |
| Kim's craft material – receipt file | 5 Nov 2026 (payout) | 18 Oct 2027 | 31 Dec 2034 | 1 Jan 2035 |
| Typed booking *Shop*, 42.50 cash, with receipt | 15 Mar 2027 | 18 Oct 2027 | 31 Dec 2034 | 1 Jan 2035 |
| Robin's postage, 18.30, paid on 26 October 2027 – receipt file | 26 Oct 2027 | 18 Oct 2028 | 31 Dec 2035 | 1 Jan 2036 |
| A rejected claim of 2 November 2027 | 2 Nov 2027 | 18 Oct 2028 | 31 Dec 2035 | 1 Jan 2036 |
| A claim of 10 November 2027 still waiting for a decision | – | – | while it is open | – |

On 2 January 2030 the treasurer shortens the period of receipt files from 7 to 2 years and switches the IBAN copies on
again (they had been kept for good): the page names *2 receipt files and 2 IBAN copies* – Kim's receipt and the typed
booking (period ending 2027, so kept until 31 December 2029) and the two IBAN copies – and saves only after *2 receipt files
and 2 IBAN copies will be deleted.* is typed in. They are deleted in the following night. These examples are tests of
Kasmin.

**Existing installations.** An installation that already had receipt files or paid claims before this version gets both
periods **switched off** (kept for good) by the update, and the administrators a system notification *Choose the retention
of receipts and IBAN copies*: nothing is deleted before somebody has chosen the periods on the page. A new installation
starts with 7 years and 0 days.

**Advantages and limits.** Personal data is kept no longer than needed (IBANs) or than the law asks (receipts), without
anybody having to remember it. The books stay complete: amounts, texts and receipt numbers remain, so reports and the
closing never change. Kasmin cannot know the period your law asks for – the default of 7 years matches Austria. Files that other programs keep (e.g. the bank) are not touched.
