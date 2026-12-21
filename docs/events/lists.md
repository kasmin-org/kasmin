# Lists and event folder

## What is it for?

The **lists** of an event are ready-made extracts for everyday use: who comes, who takes the bus, who signs, what the kitchen has to
know. Every list can be viewed, printed as a PDF or downloaded as XLSX or CSV. The **event folder** is one page per child with emergency
contacts and safety sheet, to take along.

## When do I use it, when something else?

- **A ready-made list is enough?** Take it from the tab *Lists*.
- **The list needs other columns** (driving licence, instruments)? Create an **own list**.
- **Everybody should sign at the event** (general assembly, camp)? The **attendance list to sign**.
- **A selection of people across events** (all members over 65)? Use *People* with filters or a [group with rules](../people/groups.md).

## Example

The evening before departure, Ferienlager Waldwiese prints from the tab *Lists*: the **Bus list** to tick off, the list **Kitchen**
(allergies; whoever shows “Still missing” is phoned) and the **event folder** with 40 pages. Kleingartenverein Sonnenwiese prints the
**attendance list** per group for the general assembly.

## How to

### Open a list

1. *Events → Events*, in the row **Lists** (or in the event the tab *Lists*).
2. Choose the **List** and, if needed, a **Role**. Both fields are searchable: type *bus* and you find *Bus list* and *Not on the bus*.
3. Open it as **PDF**, **XLSX** or **CSV**. Only people who take part appear (registered, confirmed, attended).

A list is offered only if there is something to show (the bus list with a booked bus, *Groups, rooms, duties* once there is a division). An
empty list says why it is empty.

| List | Shows |
|---|---|
| **Participants** | name, gender, date of birth, age, role, status, legal guardians, and the custom fields you choose under *Custom fields as columns* |
| **Attendance list (to sign)** | see below |
| **Figures for the team meeting** | per role: number by gender, were there before, new, waitlist – figures only |
| **Contacts** | legal guardians with phone and e-mail |
| **Bus list**, **Not on the bus** | who rides, with boxes for outward and return trip; who does not, with phone number |
| **Groups, rooms, duties** | every division with its people |
| **Birthdays during the event** | names and day |
| **Answers** | the non-confidential answers to the questions of the registration; *Still missing* where one is expected |
| **Forms still missing** | who has not filled in a required form yet; with **Send reminder** ([Forms](forms.md#fill-in-confirm-remind)) |
| **Members for the duration of the event** | membership, when and by whom consent was given |
| **Emergency contacts**, **Changes since the last event** | only for administration and health data |

Kitchen, medical needs, medication, consents, insurance and swimmers are **own lists** that you may change. Every view and export of a
confidential list is logged (without values).

### Create an own list

1. In the tab *Lists*: **New own list** (needs the right *Settings: edit*).
2. **Name of the list** (e.g. *Driving licence*), **Who is on the list** (*Everybody who takes part*, *Only participants*, *Only the team*).
3. **Add a column**: details of the person, role, status, group or room, emergency contacts, custom fields and the questions of
   your forms. Drag the columns into your order.
4. **Only people with something to report** leaves out whoever chose *Nothing to report* everywhere (e.g. *None*); whoever has not answered
   stays on it with *Still missing*. Below the list it says for how many people answers are still missing.
5. A list is **Confidential** by itself as soon as a column is confidential; otherwise the tick decides. Only whoever may see health data sees a
   confidential list.

Afterwards every event has the list. **Edit list** and **Delete list** are under *More actions* while it is chosen. **Create children
content** and **Create camp content** (*Administration → Global settings*) create the prepared lists.

```text
 Kitchen (only people with something to report)
 First name   Last name   Food                 Allergies
 Anna         Berger       No restriction       Yes, namely: Nuts
 Ben          Huber        Still missing        Still missing        ← not answered yet: please ask
 8 people are not on the list: none of these questions is for them.   ← e.g. the team
```

### Print an attendance list to sign

1. In the tab *Lists* choose **Attendance list (to sign)**.
2. Under **Columns** choose more: role, status, date of birth, age, gender, legal guardians, phone, e-mail, address, custom fields and
   questions of the event (e.g. *I authorise … to vote for me*). Confidential questions are never offered, because the list goes through the room.
3. Under **One part per group** choose groups: each gets a page of its own with its members who take part. Whoever is in no group comes
   last. **Also members of these groups who are not registered** adds them with the state *not registered*.
4. **Empty rows for people who come unannounced** (up to 50) leave room at the end of every part.
5. Open it as PDF: every person has a row of 8 mm with the column **Signature**.

Example general assembly 2027 of Kleingartenverein Sonnenwiese, 20 March 18:00: the groups *North* and *South* have a page each; Absent Fay
is a member, not registered, and is on it as *not registered*. A general assembly is an ordinary event with the role *Member* (price 0) –
the template *General meeting* comes with the installation for clubs – and a question of its own *I authorise …* ([Forms](forms.md#use-questions-of-an-event)).

### Make the event folder

The folder shows one page per child with emergency contacts and the safety sheet, marked confidential. You see the button only with the
right to the health data of the event.

1. In the tab *Lists* under **Event folder**: up to 30 participants the button downloads the folder at once.
2. With **more than 30 participants**: **Make event folder**. Kasmin builds it in the background in blocks; the row shows *Block 7 of 10*. Keep
   the page open and it goes faster; otherwise the cron job goes on ([Cron job](../installation/cron.md)). The bell at the top tells you when it is ready.
3. **Download the event folder**. The file contains health data and is **deleted after 24 hours**. **Make it again** creates a fresh one after safety sheets changed.

Participants without a safety sheet that applies to them get no page; the row names their number. Every download is in the audit log.

### Change several rows at once

1. In *People* or among the registrations of an event, tick rows. The button above the list names the selection (*Actions for 3 people*).
2. **Change N** (e.g. *Change 60*) opens the properties you can set for all. Tick what should change; the rest stays. Before saving, *What
   happens* says how many rows change and which do not, with the reason.
3. For the registrations of an event: **Status** (*Registered*, *Confirmed*, *Attended*, *No-show*) and **Bus**. For people e.g. *By post* and
   own fields. At most 500 at once (people: 200).

Example: after the camp filter the registrations by the role *Child*, tick all, *Change 60* → *Status* → *Attended*. There are also **Add to a group**,
**Remove from a group**, **Write to the selection** (a mailing as a draft) and **Offer a place**.

### Work with search and filters

Search, filters and sorting of a list stay as long as you are logged in. Every filter is a chip above the list; its × removes it, *Clear all
filters* removes all. **Export** on a list gives what the table shows (XLSX and CSV up to 5,000 entries, PDF up to 1,000). People can be filtered by **Age on** a
day and by **Participations** (past events of a series, as a participant or in the team, at least and at most). There are no saved views; a lasting selection is a
[group with rules](../people/groups.md).

## Typical mistakes

- **A list is missing from the choice.** There is nothing to show: no bus booked, no division, no questions.
- **A person is missing from the list.** They are cancelled or on the waitlist: lists show only who takes part.
- **The kitchen overlooks somebody.** *Still missing* does not mean “no allergy” but “not answered”.
- **The folder cannot be loaded after a day.** It is deleted after 24 hours: **Make it again**.
- **The attendance list does not show a question.** It is confidential, or you did not choose it under *Columns*.

## Related topics

- [Forms](forms.md)
- [Create an event](events.md)
- [Registration and waitlist](registration.md)
- [Groups](../people/groups.md)
- [Cron job](../installation/cron.md)
