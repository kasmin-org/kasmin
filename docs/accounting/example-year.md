# A club year as an example

## What is it for?

This page shows, over a whole club year, which bookings come up and how Kasmin presents them.

Kleingartenverein Sonnenwiese has 62 members: 45 plot tenants pay €120.00 a year, 17 supporters €20.00. The treasurer Renate Fuchs
keeps the books for 2027 with Kasmin, from the first booking to the closing. All figures are invented; you can follow every step in a
test installation. Only the basic setting is on (no cost centres, funds, budgets, expense claims or fixed assets).

## In January: starting the accounting

1. *Finance → Periods → New period*: Name *2027*, From *01.01.2027*, To *31.12.2027*, then *Create period*.
2. *Finance → Overview → Edit opening balance sheet*: What the club had on 1 January is in the bank statement and the cash book of
   31 December 2026: Bank *8,420.00*, Cash *150.00*. The general fund is what of this belongs to the club: *8,570.00*. The page adds up
   as you type and says *Assets and liabilities, funds and equity are equal*. Then *Book opening balance sheet*.

The general fund is the free property of the club: what is left after the debts. More in [Opening](closing.md).

## In February and March: membership fees

Renate sends the fee invoices ([Invoices](../money/invoices.md)): 45 × 120.00 + 17 × 20.00 = **5,740.00**. Kasmin books every
invoice itself; Renate types nothing. By the end of March the money is in the bank, and the
[bank import](../money/payments.md) assigns the payments to the invoices: 43 plot tenants and all 17 supporters, together
**5,500.00**. Two tenants have not paid yet: 240.00 stay open.

## In April and May: the water bill

The municipality sends the water bill for 1,180.00. There is no fitting account yet:

1. *Finance → Chart of accounts*, in the group *Administration* click *Create account*: Name *Water*.
2. *Finance → Bookings → Record a booking → Supplier invoice* ([Supplier invoices](../money/organisations.md)): enter the invoice of
   the municipality with the account *Water*. On 12 May Renate pays it (*Pay*).

## In May and June: donation and garden party

What is not an invoice Renate books under *Finance → Bookings → Record a booking → Income or expense*. The form asks: *Income or
expense?*, *Amount*, *What for*, *Cash or bank*, *Date*, *Text* and, if you like, *Receipt no.* and *Receipt* (photo or PDF). Then *Book*.

| Date | What | Income or expense | Amount | What for | Cash or bank |
|---|---|---|---|---|---|
| 20.05. | Donation for the garden party | Income | 150.00 | Donations | Bank |
| 19.06. | Drinks bought | Expense | 186.40 | Food | Cash |
| 19.06. | Takings of the party cash box | Income | 420.00 | Other income | Cash |

On 21 June Renate takes 250.00 from the cash box to the bank. That is neither income nor expense: *Between own money accounts*,
*From* Cash, *To* Bank.

## In August: one receipt, two purposes

In the hardware store Renate pays 94.30 in cash: fence slats and screws for 78.30, and for 16.00 something that has nothing to do with
the fence. Two purposes on one receipt – that works only with *Record a booking → Other kinds of booking …*. There every line has a
debit or a credit; both sides must add up to the same amount. Expenses go in the debit, the money that left for them in the credit:

| Account | Debit | Credit |
|---|---|---|
| Material | 78.30 | |
| Other expenses | 16.00 | |
| Cash | | 94.30 |

Date *07.08.2027*, text *Hardware store fence repair*, receipt no. *B-17*. More: [Booking](bookings.md).

## In October and December: insurance and bank fees

Two expenses from the bank, booked as in June: on 1 October the insurance (265.00, What for *Insurance*), on 31 December the bank fees
(38.40, What for *Bank fees*).

## In December: checking that everything is right

1. *Finance → Payments → Incoming*, box *Bank and cash accounts*: Renate types the *Balance on the bank statement*, 12,836.60. Kasmin
   answers *Matches the bookings*. The cash box holds 39.30 and agrees with the cash book.
2. *Finance → Reports → Income and expenditure account* ([Reports](reports.md)) counts the money that moved in 2027:

| | 2027 |
|---|---:|
| Membership fees | 5,500.00 |
| Donations | 150.00 |
| Other income | 420.00 |
| **Income** | **6,070.00** |
| Food | 186.40 |
| Material | 78.30 |
| Water | 1,180.00 |
| Insurance | 265.00 |
| Bank fees | 38.40 |
| Other expenses | 16.00 |
| **Expenses** | **1,764.10** |
| **Surplus** | **4,305.90** |

The money rose from 8,570.00 to 12,875.90 (bank 12,836.60, cash 39.30); *Check (must be 0)* shows 0.00. The *Overview* shows a surplus
of 4,545.90: it already counts the 240.00 of unpaid fees, because the invoice has been sent. The *Statement of assets* on 31 December 2027
lists them as receivables.

## In January 2028: audit and closing

1. *Finance → Reports → Report pack (PDF)* gives the auditors everything in one file; the *Export for the tax adviser* is a CSV file
   of all bookings.
2. *Finance → Periods*, at *2027* click *Close*. The preview shows that the surplus of 4,545.90 goes into the general fund: from
   8,570.00 to 13,115.90. Then *Close the period*; from now on Kasmin locks 2027 against changes ([Closing](closing.md#closing)).
3. Renate creates the period 2028 before it is needed – Kasmin never creates one itself. Bank, cash and the open 240.00 pass over as
   starting balances by themselves.

## Related topics

- [Booking](bookings.md)
- [Reports and exports](reports.md)
- [Opening and closing](closing.md)
- [Chart of accounts, cost centres and funds](chart-of-accounts.md)
- [Invoices](../money/invoices.md)
