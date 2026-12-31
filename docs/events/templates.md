# Templates and copying

## What is it for?

Whoever runs the same camp, course or assembly every year does not want to type everything again. A **template** remembers what an event
begins with: roles, age limits, prices, payment plan, cancellation terms, questions and documents. With **Copy** you turn an existing event into the
next one – on request together with the people registered.

## When do I use it, when something else?

- **The same event every year:** a template or Copy, here.
- **The same event every week:** [repeat it](calendar.md#repeat-an-event).
- **Once:** create the event empty ([Create an event](events.md)).
- **See last camp's children again:** Copy with participants (below).

## Example

Ferienlager Waldwiese has finished the camp 2026. For 2027 the treasurer chooses **Copy** in the menu of the camp 2026, enters 31 July 2027 as the
start and takes along the 120 children and 6 waiting ones. All dates move by the same number of days; the new event is a **draft**, nobody gets a mail or an invoice.

## How to

### Create and use a template

1. **Create a template:** in the list of events, in the menu of the row **Save as template** (enter a title), or *Events → Event templates* →
   **New**. Which templates exist after the installation depends on your choice (e.g. *Event with registration*, *Meeting (free)*, *General
   meeting*, for camps *Camp (children, overnight)*).
2. **Use it:** *Events → Events* → **Create event → From a template …**: choose the template, **Title** and **Start**. All dates move by
   the same number of days; the time stays.
3. The new event opens in the form: check it, **Save**.

Invoices and bookings are never copied. A role keeps an invisible identifier, so that statistics and group rules recognise *Child* of 2027 as
the same role as *Child* of 2026 – even after a rename.

### Copy an event

1. In the list of events, in the menu of the row **Copy**, or **Create event → Use an existing event as the template …**.
2. Enter title and start, **Continue**.
3. Second step **Take over participants** (only if there are any): see below.
4. The button names what is created, e.g. **Create and take over 38 people**.

### Take over participants

1. **Tick the roles**: next to them it says how many have a place and how many wait. Whoever declined or did not show up does not appear.
2. **Check the names**: everybody whose age fits the new date is ticked. You can untick; people who are too old or too young are ticked one by one.
3. **Read what happens**: who gets a place, who goes to the waitlist. Nothing is created until the last button – all or nothing.

| Before | In the new event |
|---|---|
| Place (registered, confirmed, attended) | a place, in the order of the earlier registration; if all are taken, the waitlist. Reserve places stay free |
| Waitlist | waitlist, with the earlier date and priority |
| too old, too young, no date of birth | only if you tick the person one by one |
| anonymised, deletion asked for, child without a legal guardian | never; the reason is shown |

**It happens quietly:** nobody gets a mail or an invoice, and automations do not start. As long as the new event is a draft, those taken over do not see it in the portal either. With the tick **Send
a confirmation**, everybody taken over (for children the legal guardian) gets the usual confirmation. The prices and instalments of the new event apply; a reduced price, a reserve place and the
answers to questions are not taken over. Nothing changes in the old event.

### Understand the status by date

*Registration opens*, *Registration closes*, the start and the end change the status by themselves; you see them in the tab **Schedule** of the event.
Every date acts once: what you change by hand afterwards stays. You set **Announced** yourself.

- **Without an end of its own, registration closes at the start.** *Registration closes* takes over the start and moves with it; **with the start of the event** chosen
  means the start again. A later time allows late registrations: the form warns in yellow.
- **Cancelled, finished and archived events stay untouched.** If you put one back by hand (or with **Take place after all**), dates that have
  passed no longer act; later ones do as always.

Example: on 20 March by mistake *Finished*, on 15 April back to *Announced*. That *Registration opens* was on 1 April no longer changes the status; the start on 17 July makes the event *Running*.

### Add documents and a public page

1. *More details → Documents* (PDF, JPG, PNG, up to 10 MB), **Visible for**: *Participants and their legal guardians* (in the portal) or *Everyone (public page)*.
   Whoever is on the waitlist does not see them.
2. Tab *General*: tick **Public page**. The address of the page is shown under the tick; the page shows date, place, prices, places left, public documents
   and the buttons to register. It never shows drafts or archived events.

### Embed pages on a website

Add `?embed=1` to the address of a public event page, a public form or the list of dates, and the page shows no logo and no frame, and any website may include it:

```html
<iframe src="https://verein.example.org/f/sommerfest?embed=1" style="width:100%;height:900px;border:0"></iframe>
```

Without `?embed=1`, and for all other pages (registration, portal, administration), it stays with Kasmin itself. An embedded page is always a guest, even if you are
logged in to Kasmin. An embedded form is protected against spam (hidden field, small calculation, 5 sends per minute and address). Links of the list of dates and the sign-up open in the whole window.

## Typical mistakes

- **The copy has no participants.** Without a tick in the second step nobody is taken over.
- **The copy is not visible.** A new event is a draft: set the status or let it change by date.
- **Those taken over got no mail.** That is intended; tick **Send a confirmation**, or write a mailing.
- **The embedded page stays empty.** Without `?embed=1` Kasmin shows the page only in its own window.

## Related topics

- [Create an event](events.md)
- [Recurring dates](calendar.md)
- [Registration and waitlist](registration.md)
- [Invoices](../money/invoices.md)
