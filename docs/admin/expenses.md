# Expense claims and advances

Somebody of the team pays for the organisation – craft material, train tickets, the shopping for the camp – and gets
the money back. Kasmin takes the receipt (a photo from the phone or a PDF), lets the treasurer approve it, pays it out
by bank transfer or in cash and books every step in the [accounting](accounting.md). Somebody who waives the refund
makes a donation. An **advance** is money handed out before; it is settled with the receipts.

Who can use it: in the portal every person with a role in the team (e.g. *Counsellor*) and everybody who already has a
claim or an advance – each person sees only their own. In the admin interface *Accounting → Expense claims* and
*Advances* for the roles with the right *Finance* (*Administrator*, *Board*, *Treasurer*; *Auditors* only read). The
accounting needs a first period (*Accounting → Settings → Periods*).

## 1. Settings

| Setting | Where | Meaning |
|---|---|---|
| Approval by a second person | *Accounting → Settings → Accounting settings → Expense claims* | four-eyes principle: nobody approves a claim they entered or that is their own (see below) |
| Flat rates | *Accounting → Settings → Invoice settings → Expense claims* | one per line as `name: amount`, e.g. `Travel allowance per event: 90` or `Mileage: 0.42`. A flat rate needs no receipt and is claimed once per person and event; with a quantity (e.g. kilometres) the amount is rate × quantity. Empty by default |

The *Accounting settings* are a page of their own in the area *Accounting*, for the roles that may edit *Finance*
(*Administrator*, *Board*, *Treasurer*). The finance roles get a mail about new claims under *My notifications →
Expense claims* (immediately or as a digest).

### Approval by a second person (four-eyes principle)

**How it works.** With the switch on, Kasmin refuses an approval when the approving person entered the claim (centrally,
or in the portal for themselves) or when the claim is their own. This holds for the button *Approve*, for
`POST /expense-claims/{id}/approve` and for the MCP tool `approve_expense_claim` alike; a token acts for its owner.

**Who can approve.** Every person with a login whose roles give *Finance – Edit* for everything: the built-in roles
*Administrator*, *Board* and *Treasurer*, and every role of your own with this permission. Not counted: *Finance – View*
(e.g. *Auditors*), roles that count only for the own events, roles that have ended or start later, people without a
login and anonymised people. The page lists the people who can approve below the switch.

**Why at least two.** With only one person who can approve, the claims of this person – and every claim they entered for
somebody else – could never be approved: the principle would block the work instead of protecting it. That is why it can
be switched on only while at least two people can approve, e.g. an administrator and a treasurer, or two people with
*Finance – Edit*. Otherwise the page shows a message and the switch stays off; `PATCH /settings` answers `422` with the
same message.

**When later fewer than two remain** – a role ends on its date or is removed, a login is removed, a role loses
*Finance – Edit* – Kasmin shows the administrators a **system notification** (*Expense claims: a second approval is no
longer possible*) and mails it to them once. Changes of roles and logins are checked at once, roles that end on their date
every hour. The principle stays on – Kasmin never switches a safeguard off by itself: give a second person such a role, or
switch the principle off. The notification disappears as soon as two people can approve again or the switch is off.

```text
Switch on "Approval by a second person"
          │
          ▼
  At least two people can approve? ──── no ───► message, the switch stays off
          │ yes
          ▼
  switched on ──► after every change of roles or logins, and every hour:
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

In the portal the link **Expenses and advances** opens the page of the person:

1. **Date of the receipt**, **amount** and **what for** – or a flat rate and the quantity.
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

For somebody who does not use the portal: *Accounting → Expense claims → Enter expense claim* with person, date, amount
and purpose (or flat rate), account, event, cost centre, advance and optionally the receipt and the IBAN of the person.
From there it is the same as a claim from the portal; the list marks it *entered centrally*.

## 4. Approving and rejecting

The list shows the open claims (submitted and approved) first; the filter shows the others. *Receipt* opens the photo or
PDF. **Approve** can still correct the expense account and the cost centre and books:

- the expense on its account and cost centre, against **Expenses to pay back** of the person;
- for a receipt against an advance: against **Advances** of the person instead (status *settled with the advance*).

The cost centre is the one of the event (or of its series), else the one chosen, else the standard cost centre of the
account, else the standard cost centre. The booking gets the date of the receipt – or today, if that period is closed.
**Reject** needs a reason; it goes to the person by mail. The person gets a mail at the approval and at the payout as
well.

## 5. Paying out

- **Pay out** a single claim or select several and **Pay out selected**: choose the bank or cash account and the day.
  The claims are booked (*Expenses to pay back* to the bank or cash account) and marked as paid.
- From a **bank account** Kasmin downloads a **SEPA file** (pain.001.001.09) to upload in online banking: one transfer
  per claim, or with *One transfer per person* the sum per person. The debtor is the IBAN of the bank account (or the
  IBAN of the invoice settings) and the name of the organisation. Every person needs an IBAN for refunds; Kasmin names
  who has none. The IBAN is copied into the claim at the payout; the copy is deleted after its retention period, by default
  in the night after the payout (see [Retention](accounting.md#retention-of-receipts-and-iban-copies)).
- **Payment code**: for one claim a QR code for banking apps (IBAN, amount and text filled in); then *Pay out* to book.
- From a **cash account** no IBAN is needed.

## 6. Waiving as a donation

*Waived (donation)* on an approved claim – or *Waive the refund* by the person in the portal – books the amount from
*Expenses to pay back* to **Donations** in the cost centre of the expense. Expense and donation even out there; the
donation stays visible with the person (for a donation confirmation later).

## 7. Advances

*Accounting → Advances → Hand out advance*: person, amount, bank or cash account, day and purpose. The person submits
the receipts against the advance (portal or centrally); every approved receipt lowers what is **open**:

```text
open = advance − approved receipts − returns − written off
```

What is left comes back in one of three ways, all in the row of the advance:

- **Record return** books what the person gives back now – a part or all of it – into a bank or cash account. The advance
  **stays open** with the rest. Several returns are possible, at any time, but never more than is open.
- **Settle** closes the advance once all receipts are decided. Enter what the person gives back now – the whole rest,
  less, or 0. After the settlement nothing may be open:
  - a rest that does not come back is **written off** as an expense: with a reason (e.g. *receipt lost*), on an expense
    account (default *Other expenses*) and a cost centre (default the cost centre of the last receipt of the advance, else
    the standard cost centre). The reason is kept with the advance and shown to the person in the portal;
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

## 8. Bookings, step by step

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
22.50 = 250.00 – exactly the money that is gone.

**C – a part at the settlement, the rest written off elsewhere.** Sam brings 70.00 at the settlement and 2.50 in coins are
lost: *Settle* with 70.00 given back books *Cash* to *Advances (Sam)* 70.00 and the write-off of 2.50 on the account and cost
centre chosen in the form, e.g. *Food* in the standard cost centre.

REST and MCP: see [REST API](api.md) (`/expense-claims`, `/advances`, `/advances/{id}/returns`). An AI assistant never
gets the SEPA file and sees IBANs only masked.
