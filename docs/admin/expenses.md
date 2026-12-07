# Expense claims and advances

Somebody of the team pays for the organisation – craft material, train tickets, the shopping for the camp – and gets
the money back. Kasmin takes the receipt (a photo from the phone or a PDF), lets the treasurer approve it, pays it out
by bank transfer or in cash and books every step in the [accounting](accounting.md). Somebody who waives the refund
makes a donation. A **flat rate** (e.g. mileage per km) belongs to an event and is assigned by the administration, with a
quantity, instead of a receipt. An **advance** is money handed out before; it is settled with the receipts.

Who can use it: in the portal every person with a role in the team (e.g. *Counsellor*) and everybody who already has a
claim or an advance – each person sees only their own. In the admin interface *Accounting → Expense claims & advances → Expense claims* and
*Advances* for the roles with the right *Finance* (*Administrator*, *Board*, *Treasurer*; *Auditors* only read). The
accounting needs a first period (*Accounting → Periods*). With *Use accounting* switched off there are no expense claims,
advances and flat rates at all – also not in the portal (see [Accounting → Use accounting](accounting.md#use-accounting-or-only-invoicing)).

## 1. Settings

| Setting | Where | Meaning |
|---|---|---|
| Approval by a second person | *Accounting → Settings → Accounting → Expense claims* | four-eyes principle: nobody approves a claim they entered or that is their own (see below) |
| Retention of receipts and IBAN copies | *Accounting → Settings → Accounting* | see [Accounting](accounting.md#retention-of-receipts-and-iban-copies) |
| Flat rates | at each event | see [section 4](#4-flat-rates-of-an-event) |

The *Accounting settings* are a page of their own in the area *Accounting*, for the roles that may edit *Finance*
(*Administrator*, *Board*, *Treasurer*). The finance roles get a mail about new claims under *My notifications →
Expense claims* (immediately or as a digest).

### Approval by a second person (four-eyes principle)

**How it works.** With the switch on, Kasmin refuses an approval when the approving person entered the claim (centrally,
or in the portal for themselves) or when the claim is their own. The same holds for **writing off the rest of an advance**
(section 8): not by the person who has the advance, not by the one who handed it out – a write-off is an expense like an
approved claim. This holds for the buttons, for REST and for the MCP tools alike; a token acts for its owner. Every change
of the switch is in the audit log with the old and the new value.

**Who can approve.** Every person who may log in (a login address, not locked, not anonymised – see
[Login](login.md#who-may-log-in)) and whose roles give *Finance – Edit* for everything: the built-in roles *Administrator*, *Board*
and *Treasurer*, and every role of your own with this permission. Not counted: *Finance – View* (e.g. *Auditors*), roles that
count only for the own events, roles that have ended or start later, people without a login address, locked and anonymised
people. The page lists the people who can approve below the switch.

**Why at least two.** With only one person who can approve, the claims of this person – and every claim they entered for
somebody else – could never be approved: the principle would block the work instead of protecting it. That is why it can
be switched on only while at least two people can approve, e.g. an administrator and a treasurer, or two people with
*Finance – Edit*. Otherwise the page shows a message and the switch stays off; `PATCH /settings` answers `422` with the
same message.

**When later fewer than two remain** – a role ends on its date or is removed, a login address is removed, a login is locked, a
role loses *Finance – Edit* – Kasmin shows the administrators a **system notification** (*Expense claims: a second approval is no
longer possible*) and mails it to them once. Changes of roles, login addresses and locks are checked at once, roles that end on
their date every hour. The principle stays on – Kasmin never switches a safeguard off by itself: give a second person such a role,
or switch the principle off. The notification disappears as soon as two people can approve again or the switch is off.

```text
Switch on "Approval by a second person"
          │
          ▼
  At least two people can approve? ──── no ───► message, the switch stays off
          │ yes
          ▼
  switched on ──► after every change of roles, login addresses or locks, and every hour:
                    fewer than two? ── yes ──► system notification (the switch stays on)
                          │ no
                          ▼
                  notification resolved
```

**Example.** Toni (*Treasurer*) and Ada (*Administrator*) can approve, so the principle can be switched on.

| Claim | Entered by | Who may approve |
|---|---|---|
| Kim's train ticket, 25.00 | Toni (centrally) | Ada |
| Toni's own postage, 18.00 | Toni in the portal | Ada |
| Ada's own craft material, 42.00 | Ada in the portal | Toni |

Toni's role ends on 30 June. From 1 July only Ada can approve: Ada's claims and those she entered can no longer be
approved, and the administrators get the system notification until somebody else gets *Finance – Edit* or the principle is
switched off.

**Advantages and limits.** Nobody can approve money for themselves or what they typed in themselves. The principle does
not stop two people who work together, and the payout itself is done by any person who may edit *Finance* – it pays only
claims that were approved before.

## 2. Submitting in the portal

> For the team, in simple words: [Portal → Expenses and advances](../portal/expenses.md).

In the portal the link **Expenses and advances** opens the page of the person:

1. **Date of the receipt**, **amount** and **what for**. Flat rates (e.g. mileage) are not submitted here: the
   administration assigns them at the event (section 4), and the claim appears in the list below.
2. Optional: the **event** (its cost centre is used), the **category** (expense account, default *Other expenses*),
   the cost centre (when cost centres are switched on) and the open **advance** the receipt settles.
3. **Receipt**: on a phone the field offers the camera and the files; photos and PDFs up to 10 MB. Once the claim is done,
   the file is kept for the retention period of the accounting (default 7 years) and then deleted – the claim stays (see
   [Retention](accounting.md#retention-of-receipts-and-iban-copies)).
4. *I waive the refund* makes the amount a donation once it is approved.

Below the form the person sees all own claims with their status (submitted, approved, rejected with the reason, paid,
donated) and the own advances with what is still open. The **IBAN for refunds** is entered once; it is stored encrypted,
shown only masked (`AT** **** **** **** 5864`) and never written into mails or the audit log. A claim that is
submitted or approved can still be turned into a donation (*Waive the refund*).

## 3. Entering centrally

For somebody who does not use the portal: *Accounting → Expense claims & advances → Expense claims → Enter expense claim* with person, date, amount
and purpose, account, event, cost centre, advance and optionally the receipt and the IBAN of the person.
From there it is the same as a claim from the portal; the list marks it *entered centrally*.

## 4. Flat rates of an event

Some costs are paid back as a fixed amount instead of a receipt: mileage per kilometre, an extra night, meals per day, a
travel allowance. These **flat rates belong to the event** – every event has its own list – and **only the administration
assigns them**; nobody chooses a flat rate in the portal.

**The list.** *Events → (the event) → Flat rates → Add flat rate*: the name (e.g. *Mileage*), the amount per unit, the unit
(typed freely, with suggestions – see *Units* below; empty: a fixed amount), the expense account (default *Other
expenses*) and, with cost centres, a cost centre (empty: the cost centre of the series of the event). An event can have
any number of flat rates; a name is used once per event. **Copy from …** takes over the list of the latest event of the same
series – only the names that are missing –, and then you adapt it. Copying an event (also from a template or for a new
season) copies its flat rates as well, but never who has one.

**Units.** The field *Unit* takes any text and suggests the standard units – *km*, *day*, *night*, *hour*, *piece* – and every
unit already used by a flat rate of any event (e.g. *meal* or *bag*), so the same unit is written the same way everywhere. The
standard units are stored as such and shown in the language of the installation (typed as *Tag* or *days*, it is the unit
*day*: *0,42 € per km*, *25,00 € per night*, *2 nights*); any other unit is shown as typed (*12,00 € per meal*, *3 meal*).
**Empty** means a fixed amount without a quantity: *90,00 € once* – assigning asks for no quantity. Up to 30 characters.

```text
Unit  [ meal          ▾ ]   suggestions: km · day · night · hour · piece · bag · meal (used before)
Meals  12,00 € per meal  ──► assigned with quantity 3 ──► expense claim 36,00 "Meals: 3 meal × 12,00 €"
Travel allowance (empty unit)  90,00 € once  ──► assigned ──► expense claim 90,00
```

**Who.** The people who may edit the event (e.g. its camp leader) and the finance roles that may edit set up the list and
assign. Everybody else who may open the event sees the rates; who got which amount (the column *Assigned to*) only those
who manage the event and the finance roles (also *Auditors*).

**Assigning.** *Assign* in the row of a rate asks for the person (the team of the event is suggested; anybody else can be
searched by the finance roles and those who may see the people – somebody who may only edit the event chooses from its team,
and REST and MCP refuse anybody else for them too), the **quantity** (e.g. 230 km; not for a fixed amount), the day (default: the last day of the event, at most
today) and an optional note. Kasmin makes an **expense claim** of rate × quantity without a receipt, on the account and cost
centre of the rate, with a purpose like *Mileage: 230 km × 0,42 € – to the camp and back*. A person gets **each rate once**:
a second time is refused. A rejected claim does not count – a wrong quantity is corrected by rejecting the claim and
assigning the rate again.

**Approved at once – or not.** The claim is approved (and booked) at once when the person who assigns may approve it: a
role with *Finance – Edit*, and only while the [four-eyes principle](#approval-by-a-second-person-four-eyes-principle) is
off. With the principle on, the one who assigns – who entered the claim – never approves it, so a second person approves it
under *Expense claims*. Assigned by somebody without finance rights (e.g. the camp leader), it waits for the approval like a
claim from the portal, and the finance roles get the notification *Expense claims*. After that it is paid out or waived as
a donation like every other claim, and the person sees it in the portal with its status.

```text
Event → Flat rates: the list (copied from the latest event of the series, then adapted)
        │
        ▼
Assign: person + quantity ──► expense claim of rate × quantity, without a receipt
        │
        ├── the one who assigns may approve (Finance – Edit, four-eyes off) ──► approved and booked
        └── otherwise ──► submitted; a finance role approves it
                                   │
                                   ▼
              paid out (SEPA file, payment code, cash) or waived as a donation
```

**Why.** Rates differ from event to event (another place, another year), and the administration knows who drove or stayed
longer. Assigned centrally, with the quantity, nobody has to fill in a form for a flat rate, nothing is claimed twice, and
every flat rate lands on the right account and cost centre.

**Example** – *Summer camp 2027*, 24 to 31 July 2027, cost centre *Summer camp* through its series:

| Flat rate | Rate | Account |
|---|---|---|
| Mileage | 0.42 per km | Travel |
| Extra night | 25.00 per night | Accommodation |
| Meals | 15.00 per day | Food |

On 2 August 2027 Toni (*Treasurer*, four-eyes principle off) assigns:

| Person | Flat rate | Quantity | Claim | Purpose | Status |
|---|---|---|---|---|---|
| Kim | Mileage | 230 | 96.60 | *Mileage: 230 km × 0,42 € – to the camp and back* | approved |
| Kim | Extra night | 3 | 75.00 | *Extra night: 3 nights × 25,00 €* | approved |
| Kim | Meals | 7 | 105.00 | *Meals: 7 days × 15,00 €* | approved |

Each approval books on the day of the claim, 31 July 2027, e.g. *Travel (Summer camp)* to *Expenses to pay back (Kim)*
96.60. Paid out with *One transfer per person*, Kim gets one transfer of 276.60. A second *Mileage* for Kim is refused. Had
Lou, the camp leader of this event, assigned the extra nights, the claim would wait for Toni's approval; with the four-eyes
principle on, Toni's own assignments wait for a second person (e.g. Bo of the board). These examples are tests of Kasmin.

**Limits.** A change of a rate (amount, account) counts for the next assignments only; claims keep their amount. A rate
somebody has cannot be deleted – reject the claims first, or keep it. A rate whose expense account was switched off cannot
be assigned until another account is chosen in the rate – Kasmin does not book it silently elsewhere. Once per rate means once per person: for two trips,
add both distances into one quantity or a second rate (e.g. *Mileage, second trip*).

**Existing installations.** Until 0.32 there was one list of flat rates in the invoice settings, chosen by the people in the
portal. It is no longer used: after the update the administrators see a system notification with its lines, so that they can
enter them at the events. Claims made with it keep their amounts.

## 5. Approving and rejecting

The list shows the open claims (submitted and approved) first; the filter shows the others. *Receipt* opens the photo or
PDF. **Approve** can still correct the expense account and the cost centre and books:

- the expense on its account and cost centre, against **Expenses to pay back** of the person;
- for a receipt against an advance: against **Advances** of the person instead (status *settled with the advance*).

**Which cost centre** (package 15, 95A): the form proposes the cost centre the approval books on –

1. a claim **of an event** whose series has a cost centre: that cost centre **as it is at the moment of the booking** – also
   when the claim was entered while the series still booked on another one (the claim remembers the cost centre of the
   day it was entered; the series has changed since, and its other lines moved along, see
   [Accounting → A series that gets a cost centre later](accounting.md#a-series-that-gets-a-cost-centre-later));
2. a claim of a [flat rate](#4-flat-rates-of-an-event) with a cost centre of its own: that one;
3. else the one the claim was entered on, else the standard cost centre of the account, else the standard cost centre.

Left as proposed, Kasmin reads it **again when booking**, after locking the series of the event: if somebody changes the cost centre
of the series while the form is open, the expense follows the change instead of landing on the old cost centre (where nothing would
move it any more). Another cost centre chosen in the form is booked as chosen. Via REST and MCP the same: without `cost_center` the
rule above, with `cost_center` that one.

```text
 2 Jul   Kim enters 61.70 for "Camp 2027" – series Camp books on "Camp A": the claim remembers Camp A
 10 Jul  series Camp → "Camp B" (the lines of the camp move onto B; Kim's claim has no line yet)
 15 Jul  Approve, cost centre as proposed: Camp B     Material / Camp B 61.70     Camp A 0.00, Camp B 61.70
         (before 0.66: booked on Camp A, which kept 61.70 that belongs to Camp B)
```

The booking gets the day in the field **Booked on**: it starts with the date of the
receipt – or today, if that period is closed or before the first period – and can be changed. Next to it Kasmin shows the period
of the day; a day without an open period is refused at once with the period in the way and its dates (see
[Accounting → Which period a date belongs to](accounting.md#which-period-a-date-belongs-to)). Kasmin never creates the period by
itself. **Reject** needs a reason; it goes to the person by mail. The person gets a mail at the approval and at the payout as
well.

**Receipts from before the start of the accounting** (the first day of the first period) that are still owed on the start day
are part of the opening: *Expenses to pay back* of the person against the general fund (see
[Accounting → Start of the accounting](accounting.md#start-of-the-accounting-the-opening)). Their expense belongs to the time
before, so approving them books nothing – the form says so instead of asking for *Booked on* –, paying them out books only the
payment, waiving only the donation, and rejecting them takes them out of the opening again (*Expenses to pay back* to *General
fund*). In the income and expenditure account, such a claim paid out after the start is expenditure of its expense account in the
year it is paid (cash basis, package 08; see [Accounting](accounting.md#income-and-expenditure-account-money-in-money-out)). The payout form also takes a day before the start for them: such a payout belongs to the time before and is not booked
(if the opening already lists the claim as owed, Kasmin takes it out again). A receipt from before the start that is submitted only after the opening was made is booked as usual, on the day of the
approval.

### Taking back an approval

An approved claim that is **not paid out yet** – approved by mistake, on the wrong account or cost centre, or twice for the same
receipt – is corrected with **Cancel approval** in its row (package 08, BH4):

- the expense is booked the other way round **today** (*Expenses to pay back* of the person / the expense account, in the cost
  centre the line is on now – that of the approval, or the one its series moved it to since, PR2/73B; a line approved by hand on
  the cost centre the series moves to later was not moved and is taken back there; a deposit moved into the result since its
  event began is followed there, e.g. approved in 2027 on A, in the result of 2028 on A, moved by the series onto B: taken back on
  B; today needs an open period). Since 0.66 every counter-booking follows the moves this way, see
  [Accounting → Counter-bookings after a series changed its cost centre](accounting.md#counter-bookings-after-a-series-changed-its-cost-centre);
- the claim is **submitted** again: approve it anew – also on another account, cost centre or day – or reject it. A claim **with an
  event** forgets the cost centre of the first approval (package 12c, 78B): the new approval follows the series of the event as it
  is now – e.g. the series got its own cost centre since ([A series that gets a cost centre later](accounting.md#a-series-that-gets-a-cost-centre-later)).
  The account stays; a claim without an event, of an event whose series has no cost centre, or of a flat rate with a cost centre of
  its own (that one, since 0.66), keeps its cost centre;
- a reason is optional and goes into the audit log (`expense_claim.approval_cancelled` with the number of the booking);
- the person gets a **short mail** (package 12c, 74B), as for the approval – *Your expense claim is being checked again*: "The
  approval of your expense claim of 02/07/2027 over 61.70 (Craft material) has been taken back. The claim is being checked again;
  you will hear from us once it is decided." The reason is not in it (it may be an internal note), nor an IBAN. Without an e-mail
  address no mail.

The rule of the approval applies: with the [four-eyes principle](#approval-by-a-second-person-four-eyes-principle) on, not
the person who entered the claim and not the person it is for – the button is not shown to them. A claim of the opening (a receipt
from before the start) booked nothing at its approval, so nothing is booked back; it is only submitted again. Not offered for a
paid claim (see [A payout that came back](#a-payout-that-came-back) and [A cash payout recorded by mistake](#a-cash-payout-recorded-by-mistake)),
for a donated one, or for the rest of an advance (it comes from the settlement). A double click or two people at once cancel it
once: the claim is locked and checked again.

```text
 2 Jul  receipt Kim, craft material 61.70
14 Jul  Approve on "Material"          Material 61.70 / Expenses to pay back (Kim) 61.70     approved
15 Jul  Cancel approval ("wrong account")
        booked today                   Expenses to pay back (Kim) 61.70 / Material 61.70     submitted
15 Jul  Approve on "Food"              Food 61.70 / Expenses to pay back (Kim) 61.70         approved
        ───────────────────────────────────────────────────────────────────────────────
        Material 0.00, Food 61.70, Kim is owed 61.70
```

Via REST `POST /expense-claims/{id}/cancel-approval` with an optional `reason`, via MCP `cancel_expense_claim_approval`. As
approving, it needs `approvals:decide` in addition to `finance:write` for every token.

## 6. Paying out

- **Pay out** a single claim or select several and **Pay out selected**: choose **how** (0.41), the bank or cash account and
  the day (with its period shown next to it; it must lie in an open period). The claims are booked (*Expenses to pay back* to
  the bank or cash account) and marked as paid.

  | How | Account | Day | What Kasmin does |
  |---|---|---|---|
  | *Create a SEPA file* | a bank account | up to a month ahead (execution date) | books, downloads the SEPA file (below) |
  | *Already transferred (online banking)* | a bank account | up to today | books, **no file**; the statement line is matched with the payout later (by IBAN and amount, or as a suggestion) |
  | *Paid in cash* | a cash account | up to today | books from the cash box |

  The same right as every payout (*Finance – Edit*), the same mail to the people, the same check: the claims are locked and
  checked again, so a double click or two people at once pay a claim once. The four-eyes principle applies to the approval,
  as for every payout. Example: Kim's claim of 61.70 was transferred in the banking app on 10 July → *Already transferred*,
  *Bank*, 10 July: booked *Expenses to pay back (Kim) / Bank 61.70*; the statement line of 11 July with Kim's IBAN is matched
  with it automatically.
- From a **bank account** Kasmin downloads a **SEPA file** (pain.001.001.09) to upload in online banking: one transfer
  per claim, or with *One transfer per person* the sum per person. The debtor is the IBAN of the bank account (or the
  IBAN of the invoice settings) and the name of the organisation. Every person needs an IBAN for refunds; Kasmin names
  who has none. The IBAN is copied into the claim at the payout; the copy is deleted after its retention period, by default
  in the night after the payout (see [Retention](accounting.md#retention-of-receipts-and-iban-copies)).
- **Payment code**: for one claim a QR code for banking apps (IBAN, amount and text filled in); then *Pay out* to book.
- From a **cash account** no IBAN is needed.
- A payout **counts as paid as soon as it is triggered** – with the SEPA file, the payment code or the cash. The bank
  statement confirms it later without booking it again; a claim transferred in online banking only is paid out from the
  line of the statement (or beforehand with *Already transferred*). See [Bank reconciliation](bank-reconciliation.md).

### A payout that came back

The bank did not carry out a payout (a SEPA file never uploaded, a transfer refused) or sent the money back (wrong IBAN,
account closed). **Payout came back** on the paid claim, with the reason, books it back – like *Reverse a payment* for
supplier invoices (0.41):

- the payout is booked back (*Bank / Expenses to pay back* of the person) – on the day the money came back, else the day of
  the payout, while that period is open; otherwise today;
- the claim is **approved** again: open, without the copied IBAN, ready to be paid out anew – correct the IBAN for refunds
  of the person first if it was wrong; the new payout copies the new one;
- the person gets a mail (*Your refund could not be transferred*), and the audit log has `expense_claim.payout_returned`.

**If the statement shows the payout** (a line confirms it), the money did leave the account and came back as an incoming
payment. Choose it in *Money that came back (incoming payment)* – offered are incoming payments not assigned yet with the
amount of the claim, from the day of the payout on; without it the payout is refused. A line that is only **suggested**
for the payout is decided first: confirm it if it is this payout (or match or ignore it otherwise) – until then Kasmin
refuses, because a payout booked back can no longer be matched with its line. Kasmin takes that incoming payment
off *Unclear payments* and keeps it in the list *Payments* as *Payout that came back* – not deleted, so that importing the
statement again recognises it instead of bringing the money in twice; it can no longer be assigned. The outgoing line keeps
confirming the first payout. Both lines of the statement are then in the books and the bank still matches the statement:

```text
                                   Bank      Expenses to pay back (Kim)   Unclear payments
 1 Jul  payout (SEPA file)        −61.70       0.00
 2 Jul  statement −61.70 matched     –           –
 6 Jul  statement +61.70 imported  +61.70                                   61.70 waiting
 7 Jul  Payout came back:
        payout booked back (6 Jul) +61.70      61.70 owed again
        incoming payment taken off −61.70                                    0.00
        ────────────────────────────────────────────────────────────────────────────
        balance                     0.00 = statement (−61.70 + 61.70)       0.00
12 Jul  paid out anew (new IBAN)   −61.70       0.00          → confirmed by the next statement
```

**One transfer for several claims** (package 08, BK6) – *One transfer per person* in the SEPA file, or a line of the statement
booked or matched for several claims: the bank sends the whole transfer back, so *Payout came back* on any of these claims books
**all of them** back together, and the money that came back is **their sum**. The dialog lists the claims of the transfer and the
sum and offers only incoming payments of the sum; each claim is approved again, each person gets the mail, and the audit log names
the claims that came back together. A line of the statement that confirms other bookings as well (e.g. a payout and bank fees)
is no transfer of claims alone: *Payout came back* is refused until the line is reset (*Accounting → Bank → Outgoing payments*). A
transfer goes to **one person**: when the bank books a whole SEPA file as one line with its total, the payouts of the other people
in it are transfers of their own – only the claims of the same person come back together, the others stay paid.

```text
                                   Bank      Expenses to pay back (Kim)   Unclear payments
 1 Jul  glue 10.00 + tape 5.00, one transfer per person
        payouts (SEPA file)        −15.00       0.00
 2 Jul  statement −15.00 matched with both payouts
 6 Jul  statement +15.00 imported  +15.00                                   15.00 waiting
 7 Jul  Payout came back (on "tape", account closed):
        both payouts booked back    +15.00      15.00 owed again (10.00 + 5.00)
        incoming payment taken off  −15.00                                   0.00
        ────────────────────────────────────────────────────────────────────────────
        balance                     −15.00 = statement (−15.00 + 15.00)     0.00
```

Via REST `POST /expense-claims/{id}/return` with `reason` and `payment` (the answer lists the claims that came back in
`returned`), via MCP `return_expense_payout`. A payout from
before the start of the accounting is not in the books: nothing to book back. A payout **in cash** (from a cash account)
cannot come back from the bank: *Payout came back* is not offered and is refused (REST/MCP `422`); a cash payout recorded by
mistake is cancelled, see [below](#a-cash-payout-recorded-by-mistake). A claim paid out twice by mistake is not a
payout that came back: see [Correcting mistakes](correcting-mistakes.md).

### A cash payout recorded by mistake

A claim was marked as **paid in cash** but the money was never handed over – the wrong claim ticked, or the person was not
there. **Cancel cash payout** in the row of the paid claim (package 08, BK8):

- the payout is booked the other way round **today** (*Cash* / *Expenses to pay back* of the person; today needs an open
  period) – the cash box in Kasmin has the money again, as the real one;
- the claim is **approved** again: open, to be paid out anew (in cash or by bank) or waived;
- a reason is optional and goes into the audit log (`expense_claim.cash_payout_cancelled` with the number of the booking);
- the person gets a **short mail** (package 12c, 74B) – *Your cash payout has been cancelled*: "The cash payout of 40.00 for your
  expense claim of 02/07/2027 (Bus tickets) has been cancelled. The claim is open again; you will be paid out anew." Without the
  reason and without an IBAN.

Only for a payout from a **cash account**: one from a bank account that did not happen is a [payout that came
back](#a-payout-that-came-back). Like paying out, it releases money: with the
[four-eyes principle](#approval-by-a-second-person-four-eyes-principle) on, a **second person** cancels – not the person the
claim is for and not the one who recorded the payout (nobody undoes their own payout and pays it out again to themselves); the
button is not shown to them. A double click or two people at once cancel it once: the claim is locked and checked again. A payout
from before the start of the accounting is not in the books: refused.

```text
14 Jul  Pay out, in cash (Toni)       Expenses to pay back (Kim) 40.00 / Cash 40.00     paid
15 Jul  Cancel cash payout (Bo, "Kim was not there")
        booked today                  Cash 40.00 / Expenses to pay back (Kim) 40.00     approved
20 Jul  Pay out, in cash (Toni)       Expenses to pay back (Kim) 40.00 / Cash 40.00     paid
        ──────────────────────────────────────────────────────────────────────────
        the cash box counts −40.00 once, Kim owed 0.00
```

Via REST `POST /expense-claims/{id}/cancel-cash-payout` with an optional `reason`, via MCP `cancel_cash_payout`. As paying out,
it needs `approvals:decide` in addition to `finance:write` for every token.

## 7. Waiving as a donation

*Waived (donation)* on an approved claim – or *Waive the refund* by the person in the portal – books the amount from
*Expenses to pay back* to **Donations** in the cost centre of the expense. Expense and donation even out there; the
donation stays visible with the person (for a donation confirmation later).

The cost centre of the expense is the one it is on **now** (package 15, 94A): if the series of the event changed its cost centre
after the approval and moved the expense, the donation goes onto the new one as well:

```text
 approved 61.70 on Camp A ─► series → Camp B: Material A → B ─► waived: Donations Camp B −61.70
 Camp A: 0.00            Camp B: Material 61.70, Donations −61.70 = 0.00
```

## 8. Advances

<a id="advances"></a>

A return or a write-off recorded by mistake, or money paid too much to a person: see [Correcting mistakes](correcting-mistakes.md).

*Accounting → Expense claims & advances → Advances → Hand out advance*: person, amount, bank or cash account, day (in an open period, shown next to it,
as for *Settle*) and purpose. The person submits the receipts against the advance (portal or centrally); every approved
receipt lowers what is **open**:

```text
open = advance − approved receipts − returns − written off
```

What is left comes back in one of three ways, all in the row of the advance:

- **Record return** books what the person gives back now – a part or all of it – into a bank or cash account. The advance
  **stays open** with the rest. Several returns are possible, at any time, but never more than is open. The optional
  *receipt no.* (e.g. the number in the cash book) is unique per advance: saved twice by mistake, the return is booked once;
  the same number with another amount is refused.
- **Settle** closes the advance once all receipts are decided. Enter what the person gives back now – the whole rest,
  less, or 0. After the settlement nothing may be open:
  - a rest that does not come back is **written off** as an expense: with a reason (e.g. *receipt lost*), on an expense
    account (default *Other expenses*) and a cost centre (default the cost centre of the last receipt of the advance, else
    the standard cost centre). The reason is kept with the advance and shown to the person in the portal. With the
    [four-eyes principle](#approval-by-a-second-person-four-eyes-principle) on, a second person writes off: not the person
    who has the advance and not the one who handed it out;
  - if the receipts are more than the advance, the difference becomes an approved claim of the person and is paid out like
    every other.
- To keep a rest open because the person brings it later, use *Record return* now and *Settle* later – not *Settle*.

```text
Hand out advance ── Advances (person) ← Bank or Cash
        │
        ▼
Receipts approved against it ── expense ← Advances (person)      open goes down
        │
        ├──► Record return (any time, in parts) ── Cash/Bank ← Advances (person); the advance stays open
        │
        ▼
Settle (all receipts decided), with what comes back now:
        ├── nothing open after it ─────────────────────────────────────► settled
        ├── a rest is open ── write it off: expense ← Advances (person) ─► settled
        └── receipts above the advance ── a claim of the person ───────► settled, paid out like every claim
```

**Why.** Money from a camp rarely comes back in one go: the cash box is counted after the camp, a team member pays the
rest a week later, and sometimes a receipt is lost. Returns in parts keep the advance open and correct at every moment; the
write-off makes a loss visible in the books, with its reason and in the right cost centre, instead of a rest that stays on
the person forever. Afterwards *Advances* is 0 for the person, so the open items are right.

**Limits.** A return or a write-off cannot be changed or undone in Kasmin – check the amount before saving. If written-off
money turns up later, book it as a typed booking (*Cash* to *Other income*, or to the expense account of the write-off, in
the same cost centre). The person gets no mail about returns or the settlement; the portal shows the state.

## 9. Bookings, step by step

An example with invented numbers: Kim buys craft material for the summer camp, Robin waives the postage, Sam gets
300.00 in cash for the shopping of the camp.

| Step | Debit | Credit | Amount |
|---|---|---|---|
| Kim's claim approved | Material (Summer camp) | Expenses to pay back (Kim) | 61.70 |
| Paid out with the SEPA file | Expenses to pay back (Kim) | Bank | 61.70 |
| Robin's claim approved | Postage (Summer camp) | Expenses to pay back (Robin) | 18.30 |
| Robin waives the refund | Expenses to pay back (Robin) | Donations (Summer camp) | 18.30 |
| Advance to Sam | Advances (Sam) | Cash | 300.00 |
| Sam's receipt for food approved | Food (Summer camp) | Advances (Sam) | 184.50 |
| Sam's bus tickets approved | Travel (Summer camp) | Advances (Sam) | 43.00 |
| Sam gives back the rest | Cash | Advances (Sam) | 72.50 |

Afterwards *Expenses to pay back* and *Advances* are 0 again; the summer camp has costs of 307.50 and a donation of
18.30, a result of −289.20. Had Sam's receipts been 325.00, the 25.00 above the advance would become a claim of Sam (*Advances* to *Expenses
to pay back*, 25.00) and be paid out like any other (*Expenses to pay back* to *Cash*, 25.00).

In the **income and expenditure account** (see [Accounting](accounting.md#income-and-expenditure-account-money-in-money-out)) only
money counts. When all of this happens in one period, material 61.70, food 184.50 and travel 43.00 are expenditure (289.20 – the same
as the result above); the waived postage is neither expenditure nor income, because no money moved; and the advance does not show at
all: its 300.00 became food and travel, and the 72.50 that came back cancel the rest. An advance that is settled only in the next
period stays under *Advances* in the year it was handed out.

### Advances: returns in parts and a write-off

The same advance of 300.00 in cash to Sam on 1 July, with the receipts of 8 July – 72.50 are open. These examples are tests
of Kasmin.

**A – the rest comes back in two parts.**

| Day | Step | Debit | Credit | Amount | Open |
|---|---|---|---|---|---|
| 1 July | Advance to Sam | Advances (Sam) | Cash | 300.00 | 300.00 |
| 8 July | Receipt for food approved | Food (Summer camp) | Advances (Sam) | 184.50 | 115.50 |
| 8 July | Bus tickets approved | Travel (Summer camp) | Advances (Sam) | 43.00 | 72.50 |
| 20 July | *Record return* 50.00 | Cash | Advances (Sam) | 50.00 | 22.50, still open |
| 27 July | *Settle*, given back now 22.50 | Cash | Advances (Sam) | 22.50 | 0, settled |

A second return of 30.00 on 21 July is refused: only 22.50 are open. The advance lists both returns.

**B – the rest does not come back.** As in A until 20 July. On 27 July the receipt for drinks of 22.50 is lost:
*Settle* with *given back now* 0 shows *22.50 do not come back* and asks for the reason, the expense account (*Other
expenses*) and the cost centre (*Summer camp*, the one of the receipts).

| Day | Step | Debit | Credit | Amount |
|---|---|---|---|---|
| 27 July | Write-off: *Receipt for drinks lost* | Other expenses (Summer camp) | Advances (Sam) | 22.50 |

*Advances* is 0, the cash box is 250.00 lower (300.00 out, 50.00 back), and the summer camp has costs of 184.50 + 43.00 +
22.50 = 250.00 – exactly the money that is gone. The income and expenditure account shows the same: food 184.50, travel
43.00 and *Other expenses* 22.50 are expenditure, nothing stays under *Advances* – the write-off takes the money that left
with the advance, the returns cancel the rest.

**C – a part at the settlement, the rest written off elsewhere.** Sam brings 70.00 at the settlement and 2.50 in coins are
lost: *Settle* with 70.00 given back books *Cash* to *Advances (Sam)* 70.00 and the write-off of 2.50 on the account and cost
centre chosen in the form, e.g. *Food* in the standard cost centre.

REST and MCP: see [REST API](api.md) (`/expense-claims`, `/advances`, `/advances/{id}/returns`). IBANs are only shown
masked. Since 0.40 the same token decides alike on both ways:

- **Approving and paying out releases money** and needs `approvals:decide` in addition to `finance:write`, for every token
  (Q43). Assigning a flat rate with a token without it makes a claim that waits for the approval in the admin interface.
- **Handing out an advance and writing off its rest** need `approvals:decide` as well (package 08, PA2): money leaves or is
  written off as an expense. So does booking a line of the statement as money paid too much (an advance) or as a refund, and
  marking a refund as done. Recording a return and settling without a write-off need `finance:write` only. Example: a token with
  `finance:write` alone gets `403` for `POST /advances` (*Releasing money needs the scope approvals:decide in addition to
  finance:write: handing out an advance.*); `settle_advance` with `returned` 20.00 and nothing left works, with a rest and
  `write_off_reason` it is refused.
- **The SEPA file** of a payout from a bank account comes back in `sepa_xml` only when the token has `finance:sepa`, which a
  human gives it when creating it (`way` `sepa`, 0.41: `403` without it). Without it and without `way`, a payout from a bank
  account is recorded as *already transferred* (a human has paid it in online banking; a day up to today, 0.41) – a file
  nobody uploads would leave the claims paid in Kasmin and the money never sent. `way` `transferred` and `cash` need no
  `finance:sepa`.
- **Booking back a payout that came back** (`return_expense_payout`, 0.41) needs `finance:write` only: it releases no money,
  the claim is approved again and paying it out anew needs `approvals:decide` again.
- A **new or other IBAN** of a person (`create_expense_claim` with `iban`) needs `approvals:decide` for a token for AI
  assistants.

Example: Kim's claim of 61.70 is approved. A token with `finance:write` alone gets `403` for `POST /expense-claims/pay`; with
`approvals:decide` the payout is booked (*Expenses to pay back (Kim)* to *Bank* 61.70) without a file; with `finance:sepa` as
well the answer also has the SEPA file with one transfer of 61.70.
