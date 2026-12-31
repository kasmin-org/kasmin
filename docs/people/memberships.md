# Memberships

## What is it for?

A membership says: this person is a member of a **membership type** from a first to a last day. With the standard content there are
three types: *Regular member*, *Associate member* and *Honorary member*. Memberships decide who pays a membership fee, who is in groups
with the rule *Membership*, and what the page of a person and the list of people show.

## When do I use it, when something else?

- **Being a member for good** (runs until somebody ends it): a membership.
- **Being a member only for a camp or an evening:** [Membership for the duration of an event](#membership-for-the-duration-of-an-event).
- **A function like board member or treasurer:** that is a [role](../administration/roles.md), not a membership.
- **Belonging to a group** (choir, kitchen team): [Groups](groups.md). [Terms](../getting-started/terms.md) explains the difference.
- Somebody who has left needs no type of their own: the membership has a last day.

## Example

Musikverein Musterdorf has the type *Regular member* with a yearly fee of €25.00. Mira Gruber joins on 01/09/2018 as *Associate
member* and becomes *Regular member* on 01/03/2023. Kasmin shows: *Regular member – running*, date of joining 01/09/2018, no date of
leaving. The fee for 2027 goes to Mira as *Regular member*.

## How it works

### Create or change a membership type

1. *People → Membership types*, **Create membership type**.
2. Enter the *Name*. Tick *Membership fee* if the members pay, and enter the amount.
3. Save. Further settings come with **Add more functions** (see [Membership types and fees](#membership-types-and-fees)).

The three standard types are ordinary types: you can rename and delete them and add your own.

### Add, change or end a membership

1. Open the person (*People → People*) and the section *Memberships*. It shows all memberships, the newest first.
2. **Add membership**: *Membership type*, *First day* (default today) and, if known, tick *Ends (last day)*. If the type has a joining fee, it
   can be set for this membership, also to 0, for example for a re-entry.
3. **End membership**: the *Last day* still counts in full. Ending deletes nothing, the history stays.
4. *Edit* corrects type and days, *Delete* removes a membership entered by mistake.

A new person gets the first membership in the form *Create person* already (*Membership type* and *Date of joining*).

### Change the type

<a id="a-change-of-the-type"></a>If you add a membership of **another type** while one is running, the person changes type: the running one ends **on the day
before**, the new one begins on its first day. Kasmin says so in a message.

```text
before   Regular member   2020-01-01 ──────────────────────────────▶ (open)
         add: Honorary member, first day 2027-04-01
after    Regular member   2020-01-01 ──────────────── 2027-03-31
         Honorary member                                2027-04-01 ─▶ (open)
```

A change costs no joining fee: the person is a member already. After a gap of a day or more it is a new joining.

### End many memberships

1. *People → People*: tick the people (for example those who have not paid by the deadline).
2. *Actions for N people → End membership on …*, choose a day, confirm.

Every membership that is still running on that day gets it as its last day. Memberships that begin later stay unchanged.

### Find members

*People → People*, filter **Membership**: by status (*running*, *ended*, *begins later*, *no membership*), by type, on a **reference date**
(empty: today) or in a period (*Whole year*). "Who was a member in 2015?": status *running*, *Whole year* 2015. The filter
**Member for at least … years** finds anniversaries. The numbers per type are in *Events → Statistics*, block *Members*. The columns
*Membership*, *Date of joining* and *Date of leaving* are shown with the column button.

## Member, date of joining, date of leaving

Kasmin has no field for these but works them out from the memberships whenever it shows them:

| What | How it is calculated |
|---|---|
| **Member** | *running*, *begins on …*, *ended on …* or *never a member* |
| **Date of joining** | first day of the first lasting membership |
| **Date of leaving** | last day of the last lasting membership, only while none is open |

The dates are on the page of the person, in lists and as placeholders in mails (`{{ recipient.member_since }}`,
`{{ recipient.member_until }}`). Memberships only for an event do not count for them.

### One membership at a time

A person has **at most one membership** on any day, whatever the type. Somebody who leaves on 30 June and rejoins on 1 September has
two, one after the other. Kasmin refuses with a message anything that would give two on one day (also in the import). If older data
still has simultaneous memberships, *Administration → System → System status* warns and leads to the person, where you end one on the day
before the other.

## Membership types and fees

A type has a name and says whether its members pay. The form shows more only when you choose it with **Add more functions**:

| Function | What for |
|---|---|
| *Fee interval and invoice run* | interval, when the invoices are made, approval, payment term |
| *Fee in the year of joining* | full, a part from a day, by months or none |
| *End on non-payment* | Kasmin proposes ending the membership |
| *Joining fee* | once on joining, instalments possible |
| *Income account and cost centre* | only with [accounting](../accounting/do-i-need-it.md); otherwise *Membership fees* |
| *Text of the consent for events* | see [The consent](#the-consent) |

The invoice goes to the paying person (for a child the legal guardian, see [Who pays](families.md#who-pays)), one invoice per type. Only
**lasting** memberships are invoiced. Whoever does not pay is reminded like for any invoice ([Invoices](../money/invoices.md)) and
stays a member until somebody ends the membership – or until Kasmin proposes it with the function *End on non-payment* ([below](#ending-on-non-payment)).

### The fee interval

A type pays *monthly*, *quarterly*, *half-yearly* or *yearly* (default). The fee applies **per period**, and every period gets its own
invoice. Periods follow the calendar (quarters January–March, April–June …), whenever somebody joined. A period is owed if the
membership runs on at least one day of it: whoever leaves on 10 April and pays monthly owes April in full, May no more.

### When the invoices are made

The field *Make the invoices* of the type:

| Setting | When | For |
|---|---|---|
| *by hand for a chosen year* | when you start the automation *Membership fees* for a year in *Administration → Automations* | yearly only |
| *by itself on the first day of the period* | on the first day, e.g. 1 April for the 2nd quarter | every interval |
| *by itself some days before* | 1–365 days before the first day | every interval |

With *by itself* the automation *Membership fees per period* works (daily). It never invoices backwards for years before the current one.
With the switch *Approve the invoices before they are sent* (default) the invoices wait for the approvers: every paying person is an
entry you can untick, and an unticked entry is not proposed again ([Automations](../administration/automations.md)). Without the tick they go out at once.
What one way has invoiced, the other does not invoice again; Kasmin never invoices a day twice.

### Send the fee invoices for the year

Example: in January Sportverein Beispieltal sends the invoices for 2027 to all 240 members (type with *Create invoices*: *by hand for a chosen year*).

1. *Administration → Automations → Automations*: open **Membership fees**.
2. Enter the year at *Year* (empty = current year) and save.
3. Click **Dry run** to see who would get an invoice, or go straight to **Run now**.
4. Kasmin creates one invoice per paying person. If you chose *Approve the invoices before they are sent*, untick in *Runs and approvals* whoever is not to get one, and approve ([Automations](../administration/automations.md#approve-or-deny-a-request)).

Whoever already has an invoice for the year gets no second one.

### Fee paid until

Members from the system used before often have paid their fee already, e.g. until 2026. Enter the year with the membership at
**Fee paid until** (on the person page **Edit**, in the [import](import.md#fields) the column `fee_paid_until`, over REST and MCP
the field `fee_paid_until`). The fee runs – by hand for a year and by themselves per period – leave this year and every earlier one
out for the membership, also instalments of a joining fee of those years. From the next year on they invoice as usual.

Dry run, run and approval show under **Left out** who gets no invoice for this reason, e.g. "Mara Berger – Regular member · paid
until 2027". If a year is still open in the system used before, take the open invoice with the fee of that year over
([Invoices](../money/invoices.md#taking-over-open-invoices)): then too the fee run does not invoice the year again.

### Joining in the middle of a period

With shorter intervals the months from the month of joining count (it counts in full), or, if you choose *full first period*, the whole
period. Example quarterly 30.00: joining on 15 May gives for the 2nd quarter 2 of 3 months = 20.00 (full first period: 30.00). With the **yearly**
interval *Fee in the year of joining* decides (yearly fee 60.00):

| Rule | Example |
|---|---|
| full fee | joining on 20 November: 60.00 |
| a part from a day of the year (*50 % from 01.07*) | 30 June: 60.00 · 1 July: 30.00 |
| by months | 15 March: 10 of 12 months = 50.00 |
| no fee in the year of joining | joining 15 March 2027: nothing for 2027, 60.00 for 2028 |

### The joining fee

A type can have a joining fee, independent of the fee, in one up to 20 equal instalments. Kasmin makes the invoice at once when the
membership is added (automation *Joining fee invoice*). Every further instalment comes with the first fee invoice of the following
years. Imported memberships and a change of type owe none. Whoever leaves before the last instalment does not get the remaining ones
automatically: where the statutes say so, invoice them with a single invoice.

### Payment term and accounting

*Payment term of the membership fee* and *Payment term of the joining fee* apply per type; empty means the setting of the invoices. With
accounting a fee is income of the period it belongs to; what is invoiced earlier stands as a down payment until then
([Accounting for advanced users](../accounting/advanced.md)).

### Ending on non-payment

The function *End on non-payment* is off at first. Switch it on for a membership type with a fee (default 14 days), then the automation *End memberships on non-payment* proposes ending a membership if
a fee invoice is still open that many days after the **last reminder** (without reminders: after the due date). Without the function nothing happens.

- **Last day** is the last day of the last period paid (yearly 31 December of the year before, monthly the end of the month before). If nothing was
  ever paid, it ends on the day before its first day: it never came about and counts nowhere.
- **Cancelled** with a credit note are the open fee invoices from the unpaid period on. The member gets a mail.
- **Never without approval:** the approvers see the list with person, invoice, amount and consequences, untick who is to stay, and
  approve. An unticked membership is not proposed again as long as the entry stays the same.
- **Not affected:** invoices with a payment (also a part payment), a fee as an instalment of an event or of the joining fee, waived fees, unclear bank payments that could fit the
  invoice, and memberships that have ended already. A paid joining fee counts as a payment: the list warns, and a person decides.
- If the money still comes, reset the last day on the page of the person and invoice the fee again.

## Membership for the duration of an event

Some clubs may only let members take part, for example in a camp. Kasmin makes participants who are not members on the first day members
**for exactly the days of the event** and keeps their consent.

**Example:** Ferienlager Waldwiese (31 July to 7 August 2027) costs €340.00, of which €5.00 is the fee of an associate membership for the
duration. Robin Moser (no member) is registered, the mother consents: Robin is an associate member from 31 July to 7 August. The invoice of the
down payment contains €100.00 and €5.00 fee, the rest is €235.00. Ann Wagner, a regular member, pays €100.00 and €240.00 and gets no second membership.

### Set it up

1. *Events*, open the event, **Add more functions → Membership for the duration of the event**.
2. Choose per role the *Membership type* (an ordinary one, e.g. *Associate member*) and the *Fee for the duration*.
3. Choose whether the fee is *part of the price* (rest = price − fee) or *in addition to the price*.

### When it comes about and goes

| What happens | The membership |
|---|---|
| *Registered* or *Confirmed* | comes about, from the first to the last day |
| *Waitlist* or *Place offered* | none yet |
| *Cancelled* or *Declined* before the first day | is deleted |
| *Cancelled* or *Declined* on or after the first day | ends on the day of the cancellation |
| Event moved | moves with it |
| Person is a lasting member already on the first day | does not come about |
| A lasting membership begins during the event | ends on the day before |

The page of the person names the event and leads to it; the membership is changed there, through the registration. It is not a lasting
membership: no yearly fee, no joining fee, no date of joining, no member discount, not in groups with the rule *Membership*. In lists the
filter *Memberships for the duration of an event* decides (*count as well*, *without them*, *only them*).

### The fee on the invoice

The fee is **a line of its own on the invoice of the first instalment**, booked to the income account of the type. Members and places at 0
get no line. *Part of the price* is never more than the price. On a cancellation before the first day the line disappears with the membership.

### The consent

Whoever is not a member on the first day must agree to the membership: a mandatory tick box in the portal (for a child the legal guardian
agrees) and in public forms. The text comes from the type (*Text of the consent for events*; empty: standard text). Kasmin records when, by whom and with
which text it was agreed. If the team registers somebody, confirm with *Record the consent* in the menu of the registration that the person agreed (for example on
paper). The list *Members for the duration of the event* in the tab *Lists* shows everybody; *Consent missing* means it is still open.

## Typical mistakes

- **"The person already has a membership in this period."** A person has one on any day. End the other on the day before, or choose other days.
- **No invoices come.** The type is set to *by hand for a chosen year*: start the automation, or switch to *by itself*. With approval the invoices wait for the approvers.
- **The interval of a type cannot be changed.** An event uses the fee as an instalment and needs a yearly interval.
- **An honorary member gets an invoice.** The type has *Membership fee* ticked, or the joining fee is not 0.

## Related topics

- [People](people.md)
- [Custom fields](person-fields.md) (member number)
- [Automations](../administration/automations.md)
- [Invoices](../money/invoices.md)
- [Events](../events/events.md)
