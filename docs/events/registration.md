# Registration and waitlist

## What is it for?

Here you see who is registered for an event, who is on the waitlist and which places you can offer. Legal guardians and adults
register themselves in the portal or with a public form ([Registrations in the portal](../portal/registrations.md)); the team can
also register people by hand.

## When do I use it, when something else?

- **Everybody should register themselves:** the event needs a role ([Create an event](events.md#set-up-roles)).
- **The team should choose who comes:** tick *New registrations go to the waitlist* at the role and offer the places from there.
- **Guests who are not in Kasmin yet:** a public form (below).
- **A registration is always binding.** There is no in-between state “requested”.

## Example

Ferienlager Waldwiese has 120 places for children. 120 children are registered, Kim and Lou are on the waitlist.

```text
 Ada cancels ──► a place becomes free ──► offer to Kim (answer until 12 May)
 Max registers now ──► position 2 on the waitlist (behind Lou), not the free place
 Kim declines ──► offer to Lou, then to Max
```

**Whoever waits comes first:** as long as somebody waits for a role, every new registration goes behind them, even if places are
free. Only the team gives a free place at once.

## How to

### Register a person

1. *Events → Events*, in the row **Registrations** (or in the event the tab *Registrations*).
2. **Register a person**: choose the person and the **Role**. If the role makes non-members members for the duration of the event,
   the consent belongs to it ([Membership for the duration of an event](../people/memberships.md#membership-for-the-duration-of-an-event)).
3. If there was a place, the person is **Registered**; otherwise they are on the waitlist. The form says how many already wait.

### Know and change the state of a registration

| State | Meaning |
|---|---|
| **Registered** | has a place |
| **Confirmed** | the team or a paid instalment confirmed the place (*Payment confirms the place* at the instalment) |
| **Waitlist** | no place yet |
| **Place offered** | a place waits for the answer until the deadline |
| **Cancelled** | the person or the team cancelled |
| **Declined** | the person turned down an offer of a place |
| **Attended**, **No-show** | after the event |

By hand you set only **Registered**, **Confirmed**, **Attended** and **No-show**: **Change status** in the row, or tick several rows and
**Change N → Status**. Waitlist, offer of a place and cancellation have actions of their own (below). The row also has **Answers**
(the answers to the questions of the registration), **Reduced place** (a total price of its own, with a reason; only for roles with the
finance right) and **Confirmation of participation** (a PDF, e.g. for an employer).

### Keep the waitlist

When the bookable places of a role are taken (places minus reserve places), further registrations go to the **waitlist**. In the
portal, legal guardians see their position, e.g. *Position 3 of 9 on the waitlist*. If somebody cancels, everybody behind moves up.

- **Order:** first whoever has **priority**, then the date of registration – the same for every role.
- **Set priority:** choose **Priority** in the row of the waitlist and enter the reason in your own words (e.g. “lives in the village”).
  The reason is for the team only; nobody sees it in the portal.
- **Siblings:** if a brother or sister of a waiting person has a place, Kasmin shows it. Whether that means priority is up to you.
- Free places are also offered **after registration has closed**.

### Offer places

A place is **offered** until a day: to the next person on the waitlist or – with a reason – to somebody else. The legal guardians (or the
person) get a mail and accept or decline in the portal. Until then the place is taken; after the deadline it is free again by itself.

1. **One person:** *Registrations →* **Offer a place** (or **Offer a place** in the row of the waitlist). Choose **Answer until**; for
   somebody out of turn enter a **Reason** (for the team only, no health data).
2. **Several people:** in *People → People* (or among the registrations of an event) tick rows, then **Actions for N people → Offer a
   place**. Choose event, role, last day and reason. Before anything is sent, the dialog shows who gets an offer, who is left out and why, and how
   many places are free.
3. There are never more offers than free places – unless you tick that there may be more.
4. Afterwards Kasmin names who has no e-mail address: tell these people yourself.

Places are offered for announced, open, closed and running events, not for drafts.

Example for the second way: Ferienlager Waldwiese looks for junior counsellors. Filter in *People*: *Age on* 31.07.2027 from 14 to 15,
*Participations* in the series Ferienlager at least 2. The board chooses 5 of 9 people and offers **Offer a place: Ferienlager 2027, Junior
counsellor, until 15.03.2027**. Only 4 places are free: it takes one person out or ticks the box for 5 offers.

The automation **Offer free places to the waitlist** makes offers by itself when a place becomes free. It is switched off after the
installation and asks first when you switch it on ([Automations](../administration/automations.md)). When it runs automatically,
it leaves out roles with the tick *New registrations go to the waitlist*.

### Assign reserve places

Kasmin never gives out **reserve places** by itself; the waitlist just starts earlier. The team gives one to somebody from the waitlist
(**Assign reserve place**, with an internal reason, e.g. the child of a team member) or releases free reserve places for the waitlist
(**Release reserve places**, with role, number and reason). The portal does not show reserve places.

### Cancel a registration

**By the family:** in the portal every registration has **Cancel registration**; before that the page shows what a cancellation
costs ([Portal → Cancelling](../portal/registrations.md#cancel-a-registration)). You set the terms:

- at every instalment in the tab *Prices and instalments*: **Refundable** and **Refundable until … days before the start**,
- under **Add more functions → Cancellation**: **Cancellation fee** and **Cancellation terms** (a text).

What the terms still ask for stays open after the cancellation: an instalment that is not refundable or cancelled too late has to be
paid, and the cancellation fee is added once. Kasmin then puts the invoices together again
([Invoices → Cancellation rules](../money/invoices.md#cancel-an-invoice)).

**By the team:** in the row **Cancel registration**, with a reason. The family gets the mail *Confirmation of the cancellation*. The
place becomes free and can be offered to the next person.

### Write to everybody registered

1. *Communication → Mailings → New mailing*: choose the event under **Event**, if you like a state (e.g. *Registered*).
2. The mailing reaches who is registered – the person or, for a child, the legal guardian –, also whoever is on the waitlist, also
   whoever chose *Receive no more information about events*. After a cancellation, no longer.

General mailings to groups leave these people out ([Mailings](../communication/mailings.md)).

### Set up public forms

With a **public form** people register without an account: guests, friends, interested people. It has an address like
`https://verein.example.org/f/sommerfest`. The page for visitors is described in [Portal → Public forms](../portal/public-forms.md).

1. *People → Forms → Public forms*, **New**. Choose the **Kind**:

   | Kind | After the confirmation |
   |---|---|
   | **Register for an event** | The person is registered in the chosen **Role** (age, places and waitlist apply). |
   | **Application (team, membership)** | The submission waits under *People → Forms → Submissions* for your decision (**Approve** or **Decline**) if *Needs approval* is set; then membership and group follow. |
   | **Newsletter** | The person is signed up for the newsletter. |
   | **Sign-up for the portal** | Legal guardians get access to the portal. Every installation has one; it is **off** at first: only when it is *Active* and open does the start page show *Register for the first time*. |

2. Enter the **Title**. Kasmin proposes the **Address** (*Anmeldung für Kinder* becomes `/f/anmeldung-fuer-kinder`); below it the
   whole address with **Copy**. If you change it later, the old one forwards – change the links on your website anyway.
3. For a registration: **Event** and **Role**. Optional **Opens** and **Closes**, **Ask for the newsletter**, **Ask for the address**
   (*No*, *Optional*, *Required*) and **Show on the start page**.
4. Check the **Minimum age** (below), set **Active**, save.

Nothing is stored before the person has confirmed the link in the mail (valid 3 days). Kasmin recognises known people by e-mail address
**and** name; a form never overwrites their data.

#### Minimum age of public forms

A new form begins with **18**. Whoever is younger is not accepted and nothing is stored; the page points to registration in the portal
by the legal guardian. For a youth group that registers itself, set the minimum age, e.g. to 14; **0** means everybody. For
registrations and applications the date of birth on the day of sending counts, for newsletter and sign-up a tick *I am at least … years old*.

#### Guests

If the role names a membership type for the duration of the event, the guest becomes a member for the event, and the membership share is on
their invoice ([Memberships](../people/memberships.md)). Every guest confirms their own address and gets an invoice of their own.
Participants cannot invite guests with a personal link: pass on the link of the form.

## Typical mistakes

- **The child is on the waitlist although places are free.** Either somebody already waits, or the role has *New registrations go to
  the waitlist*. Offer the place.
- **An offer of a place cannot be accepted.** The event is cancelled, or the deadline has passed. Offer it again.
- **The form does not accept a child.** The minimum age is 18: the legal guardian registers the child in the portal.
- **The state cannot be set to *Waitlist* by hand.** That works only through the actions of its own.
- **A mailing does not reach a person.** They have no e-mail address, or their registration is cancelled.

## Related topics

- [Create an event](events.md)
- [Forms](forms.md) – questions when registering
- [Portal: Registrations](../portal/registrations.md)
- [Mailings](../communication/mailings.md)
- [Invoices](../money/invoices.md)
