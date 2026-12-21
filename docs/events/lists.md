# Lists and exports

## Lists of an event

The lists are a **tab of the event**: open it with **Lists** in its row of the list of events, or at the top of the event. Choose the list
and, if needed, one role. Every list can be opened as PDF (for printing), XLSX or CSV. Only people who take part are listed (registered,
confirmed, attended).

Who may see only the health data of an event finds it in the list of events as well, with **Lists** as the only action; this person sees
nothing else of the event.

A list is offered only **where there is something to show**: the bus lists with a booked bus, the divisions once there is one. Open another one
by an old address, and it says why it is not there. An empty list says why it is empty as well, e.g. *Everybody takes the bus*.

| List | Content | Visible for |
|---|---|---|
| Participants | name, gender, date of birth, age, role, status, legal guardians – and the [custom fields](../people/person-fields.md) you choose | administrator, board, leader, health officer |
| Attendance list (to sign) | number, name, the columns you choose (e.g. a proxy) and a column to sign – see [below](#attendance-list-to-sign) | same |
| Figures for the team meeting | per role: counts by gender, total, were there before, new, waitlist – numbers only, no names | same |
| Contacts | legal guardians with phone and e-mail; for people without legal guardians their own | same |
| Bus list (with a [booked bus](events.md#bus)) | everybody who takes the bus: legal guardian with phone, boxes to tick for outward and return journey | same |
| Not on the bus (with a booked bus) | everybody who does not take the bus: legal guardian with phone, adults with their own | same |
| Groups, rooms, duties (once there is a [division](events.md#groups-rooms-and-duties)) | every division of the event with its groups or rooms and the people in them | same |
| Birthdays | birthdays during the event | same |
| Answers (with questions) | non-confidential answers to the questions of the event and of the forms without health data, e.g. how people travel; *Still missing* where an answer is expected | same |
| Forms still missing (with a form that is asked for for events) | status and phone number, no health data | same |
| Members for the duration of the event (with such a role) | everybody in a role that makes non-members members for the duration: the membership (or *member already*), when and by whom the consent was given and its text ([Membership for the duration of an event](../people/memberships.md)) | same |
| Emergency contacts (when they are asked for, or somebody has some) | per person its emergency contacts with phone number | **administrator and health officer only** |
| Changes since the last event (when somebody was at an earlier one) | field and new value | **administrator and health officer only** |

- Everything else – also kitchen, medical needs and medication – are [own lists](#own-lists): prepared, and yours to change.
- *Emergency contacts* shows per person its legal guardian first, then the further contacts of the person (e.g. the other
  legal guardian of a child) and those its legal guardian entered, each once – the same as the event folder and the safety sheet (see
  [Families](../people/families.md#emergency-contacts)).
- Values that changed since the person's last event are highlighted.
- Every view and export of a confidential list is logged (without the values).

### Own lists

What the built-in lists do not show, you put together yourself: **New own list** in the tab *Lists*, e.g. *Driving licence*, *Instruments* or *Borrowed
equipment*. Every event has the list from then on, each with its own participants. *Edit list* and *Delete list* (under *More actions*) are there while the list is
chosen. It needs the right *Settings: edit*.

**Prepared** are, with the content for clubs with children, *Kitchen*, *Medical needs*, *Medication* and *Consents*, with the content for camps also *Insurance*
and *Swimmers*, all from the safety sheet. They are lists like any other: add columns, rename or delete them. *Create children content* and *Create camp content*
(*Administration → Global settings*) create what is missing by its name, and put new questions of the safety sheet onto the prepared lists; a list of your own with
the same name stays as it is.

A list that shows nothing in an event, e.g. because its form is switched off, is in the choice only for who manages lists: *(nothing to show here)* stands behind its
name, and you can change or delete it there.

- **Columns** in your order (drag them, or move them with the arrows): details of the person and its legal guardian, role, status, group or room, emergency
  contacts, [custom fields](../people/person-fields.md) and the questions of your forms. A question of a registration appears only at events that ask it; a custom field with a
  right of its own is seen only by who has that right.
- **Who is on the list**: everybody, only participants or only the team.
- **Only people with something to report**: who chose *Nothing to report* everywhere (e.g. *None*) or leaves a voluntary question empty is not on it. Who has **not
  answered yet** stays on the list with *Still missing* (["None" is not "no answer"](forms.md#none-is-not-no-answer)).
- A list is **confidential** by itself as soon as a column is (health, identity or insurance numbers, emergency contacts); the dialog names the reason. Otherwise the
  tick decides. Only who may see health data sees a confidential list, and every view is in the audit log. When a question becomes confidential later, this counts for
  the list at once. Answers from a form with health data – also ordinary ones, e.g. about swimming – are opened to others only by who may see health data; a
  list with them never opens by itself, also not when a question is taken out of the form.
- What **changed** since the last event of the person is highlighted and stays on the list, also when it says *None* now.

Below the list it says how many people have not answered everything yet, and how many are not on the list because none of the questions is for them (also in the PDF and
XLSX; a CSV file has only the table):

```text
 Kitchen (only people with something to report)
 First name   Last name   Diet              Allergies
 Ann          Ash         No restrictions   Yes, namely: nuts
 Ben          Birch       Still missing     Still missing          ← has not answered yet: please ask
 One person has not answered everything yet (“Still missing”).
 8 people are not on the list: none of these questions is for them.   ← e.g. the team: not asked, not "nothing"
```

REST and MCP: [Lists of an event](../api/rest.md#lists-of-an-event).

### Choosing the list and the role (searchable)

The two fields at the top are **searchable selects**: click or tab into the field, the
whole list opens; typing filters it – *bus* finds *Bus list* and *Not on the bus*, upper and lower case and
accents do not matter. Only an entry of the list can be chosen: with the arrow keys and Enter, by clicking or by tapping on a
phone. Escape, Tab or leaving the field without choosing puts the chosen entry back. Example:

```text
 List                          Role
 [ bus                    ]    [ All roles ]
 ┌──────────────────────────┐
 │ Bus list                 │  ← arrow keys, Enter
 │ Not on the bus           │
 └──────────────────────────┘
```

The same searchable select is used on *Statistics*
(event, role), the preview of a mail template (event) and *Finance → Reports*
(period, cost centre, account), and every select of the administration whose entries grow over the years – events, groups,
event series, event templates, mail templates, forms, public forms, membership types, accounts, cost centres, funds,
periods – can be searched by typing (a test checks this rule for new selects).

### Questions of the event in the kitchen and medical lists

Clubs without a safety sheet – or camps that ask something only for one event – ask *Diet* or *Allergies* as a question of the event. Put this question onto the
list *Kitchen* as a column (*Edit list*): it stands there at every event whose registration asks it, for the roles that are asked (others show "–"). With *Only people
with something to report* the list has a person when one of its columns says something **or an answer is missing**. Left out is only who chose *Nothing to report*
everywhere, e.g. *None*, *Anything* or *No restrictions* (["None" is not "no answer"](forms.md#none-is-not-no-answer)):

```
  Kitchen – Retreat 2027                        safety sheet          question of the event
  First name  Last name  Diet (sheet)   Allergies (sheet)     Food (question)
  Sam         Doe        –              –                     Vegetarian     ← guest, asked at the registration
  Tom         Team       Vegan          Yes, namely: wasps    –              ← team: not asked, own safety sheet
  Kim         Ash        Still missing  Still missing         –              ← not filled in yet: please ask
  (Pat Plain: the sheet does not apply, answered "Anything" → not listed)
```

This works with and without children and legal guardians. A question on a [custom field](forms.md#questions-that-write-into-custom-fields)
appears only for people who may see the field.

### Custom fields in the list of participants

On the list *Participants* choose custom fields under *Custom fields as columns* (several at once); they become further
columns, also in the PDF, XLSX and CSV. Only fields the user may see are offered and exported – a field of the area
*Health data* is missing for the board. Example: *Sleeps in* and *Member number* for the list of rooms of a meeting. REST:
`GET /api/v1/events/{id}/lists/participants?fields=Sleeps in,Member number` (with the scopes of the fields), MCP
`get_event_list` with `fields`.

## Attendance list (to sign)

For **every event** – the general meeting, a course, the holiday camp – the list *Attendance list (to sign)* prints the
people who take part with a column **Signature**: as PDF (one row of 8 mm per person, so there is room to sign), XLSX or CSV.

**Columns.** Number and name always; under *Columns* choose further ones (several at once):

| Column | Shows |
|---|---|
| Role, Status | as on the list of participants (*not registered* for members of a group, see below) |
| Date of birth, Age, Gender, Legal guardians | of the person; the age at the event |
| Phone, E-mail, Address | of the person itself |
| custom fields | only the fields you may see – a field of the area *Health data* only with the right *Health data* |
| questions of the event | the answers of the registration, e.g. *I authorise … to vote for me* |

Without a choice the list has only the **role**. For a proxy choose the question as a column as well; the choice stays in the address of the page.
**Confidential questions** (health, identity) are never offered: the list goes round the room.

**One part per group.** Under *One part per group* choose groups of people (e.g. *Group north*, *Group south* of a garden
colony): each group gets a page of its own with its members who take part – members on the day of the event –, and the
registered people in none of these groups come last (*Not in these groups*). *Also members of these groups who are not
registered* adds them with the status *not registered* – so the list of a general meeting holds every member entitled to
vote, and the registration only adds the proxy. **Empty rows** (up to 50) at the end of each part leave room for people who
come unannounced. Groups and their members need the area *People* (counting for everything); a leader of an event only
gets the list of its participants.

```
 Attendance list (to sign)
 General meeting 2027 · 20 March 2027 18:00 · Club house · Organiser: Robin Birch

 Group north
 No.  Name          Role    I authorise … to vote for me   Signature
 1    Example Ash   Member  Bo Birch                       ______________
 2    Example Bo    Member                                 ______________
 3    Absent Fay            (not registered)               ______________
 4                                                         ______________   ← empty row
 3 people
                                         ─── page break ───
 Group south
 1    Example Cy    Member                                 ______________
```

Downloads are in the audit log (`list.exported`). REST: `GET /api/v1/events/{id}/lists/attendance` with `columns`
(`role`, `status`, `birth_date`, `age`, `gender`, `guardians`, `phone`, `email`, `address`, `field:<id>`,
`question:<form>:<key>` – the answer lists them in `columns`), `groups` and `members` (with `people:read`) and `blank`; the parts
are in `sections`. The file: `GET /api/v1/events/{id}/lists/attendance/export?format=pdf` (also `xlsx`, `csv`, and for every
other list). MCP: `get_event_list` with the same choices, the file with `export_event_list` (`format` = `pdf`, `xlsx` or
`csv`, see [Files over MCP](../api/ai-assistants.md#files-over-mcp)).

## Event folder

*Event folder* in the tab *Lists*: one page per child with emergency contacts and safety sheet, marked confidential and
logged. The address `/admin/events/<event>/folder/<person>` gives the page of one child. Only who may see the health
data of the event (area *Health data*) sees the button.

### Up to 30 children at once, more in the background

The PDF library builds a PDF in the memory and the time of **one request**; an event folder in one piece would take longer than 30
seconds from about 200 children on. So the event folder with
**more than 30 participants** is made **in the background** in **blocks of 30 children**, each block a PDF of its own, and the
blocks are **joined** into **one file** at the end – the same way as the [letters PDF](../communication/letters.md#2a-more-than-40-letters-in-the-background).
Each block stays far below the limits of a web host (about 3 seconds and 50 MB of 128 on the test server), so the event folder
works for any number of children with **128 MB** and **30 seconds** per request. Up to 30 participants the button downloads
the folder at once; the **page of one child** is always made at once.

```text
Make event folder (300 children)
  │
  ├─ the click: as many blocks as fit into its 20 seconds – on the test server 6 blocks (children 1–180), ~17 s
  │                                            ──► "Event folder is being made … (block 7 of 10)"
  │
  ├─ whoever comes first makes the next blocks, each with the rights of who started:
  │     the tab "Lists" (it asks by itself every 5 seconds while it is open)
  │     the cron job (every run, within its time budget)
  │     the API (POST /event-folder/jobs/{number}/continue)
  │
  ├─ blocks 7 … 10 (children 181–300)
  ├─ joining: one file, 300 pages
  │
  └─ ready ──► the tab "Lists" shows "Download event folder" · the bell at the top shows
               "Event folder ready: Holiday camp 2027, 300 pages – download"
```

**What you see:** on *Lists*, below the buttons of the list, the line **Event folder** says for a camp of more than 30
participants *More than 30 participants: the event folder is made in the background …* with the button **Make event folder**.
The click itself makes as many blocks as fit into the time of its request; then a message says *The event folder with 300
participants is being made in the background (10 blocks)*, and the line shows *Event folder is being made … (block 7 of 10)*; while it is made the page asks by itself every 5 seconds (no reload
needed) and makes the next block itself. When it is ready: *Ready: 300 pages of 300 participants. The file is deleted on
15 July 2027 10:15* with the buttons **Download event folder** and **Make it again** (for a fresh folder after changes to
safety sheets).

**The bell:** who started the event folder – and who clicked *Make event folder* while it was being made – finds *Event folder
ready* (or *could not be made*) at the bell at the top right, with the link to the download, on every page of the
administration (see [Letters → the bell](../communication/letters.md#2a-more-than-40-letters-in-the-background)). The text names the
event and the number of pages, never a name or health data.

**One event folder per event:** while the event folder of an event is being made, a second click – a double click, a second tab,
a second person, the API – gets the **running** one, no second one. Everybody who may see the health data of the event sees it
in the tab *Lists* and may download it, whoever started it.

**Which children:** the event folder takes the participants of the event (registered, confirmed, attended) **when it starts**,
by name, and keeps this list (only their numbers) for its blocks – a child who **leaves** the event before its block is made
gets no page; a child **registered meanwhile** is in the next event folder. When the event folder **ends** – ready, failed or
deleted – the list goes at once and only the **number** of people stays (e.g. *300 participants* on the page and `people` in
the API). A participant without a safety sheet that applies gets no page; the line then says e.g. *(2 participants without a safety sheet have no page)*.

**Rights:** every block is made with the rights of **who started** the event folder – also when the cron job or a colleague's
page makes it. The person needs the health data of the event (area *Health data*, for all events or as the leader of this one); an
API token needs `events:read` and `health:read` with the switch *Health data* (an AI assistant also needs the AI
processing of all data). Who lost them (role taken, login locked, token revoked or its switch turned off) ends the camp
folder: *could not be made*.

**Where the file is, and for how long:** in the **private storage** of Kasmin (`storage/app/private/print-jobs/`), not
reachable from the web. The blocks are deleted as soon as they are joined; the file **24 hours** after it was finished (it
holds health data); the line then goes from the page and the API answers *deleted* (`410`); the job is forgotten after 30
days. When a child of the file is **anonymised** – or their **legal guardian**, whose name, phone and e-mail are on the
child's page –, the event folders with that page end at once: a finished file is deleted, one being made fails (a finished event folder no
longer knows its people, so its file goes when the person is registered for its event in any status – rather once too
often). Two more cases delete a file at once:

- **Make it again:** while the new event folder is being made, the one before can still be downloaded; as soon as the new one
  is **ready**, the file of the one before is deleted – never two copies with health data for a day. Example: folder A ready
  on Monday 10:00, *Make it again* on Tuesday 9:00, ready at 9:02 → file A is deleted at 9:02 (not on Tuesday 10:00).
- **Event deleted:** the files of its event folders – ready or still being made – are deleted with it at once, not at the next
  run of the cron job.

```text
 Monday 10:00     folder A ready ─────────────── file A (24 h)
 Tuesday 9:00     Make it again: folder B being made   (A can still be downloaded)
 Tuesday 9:02     folder B ready ──► file A deleted at once, only file B stays
 event deleted ─────────────────► files A and B deleted at once
```

**Every download** is in the audit log (`event_folder.exported`, area *Health data*: who, which event, which
file and how many pages – no names, no values).

**When it fails:** a block that the server stops three times without an end (its time or memory limit) ends the event folder as
*failed*, and its files are deleted – start it again. Joining checks every part: a part that is missing or broken, or a full
disk, ends it as *failed* – never a file that lacks pages.

**How long it takes** (measured in the CI job *Webhoster limits* with 128 MB and 30 seconds, a safety sheet with five answers
per child: about 3 seconds and 50 MB per block of 30):

| | 100 children (4 blocks) | 300 children (10 blocks) | 1,000 children (34 blocks) |
|---|---|---|---|
| tab *Lists* open | ready in the click (about 12 seconds) | about 30 seconds | about 2 minutes |
| page closed after the click, cron job every **minute** | ready in the click | about 1 minute | about 4–5 minutes |
| page closed after the click, cron job every **5 minutes** | ready in the click | about 5 minutes | about 20 minutes |

A request or a run of the cron job works for at most its time budget (20 seconds at the usual 30; a run of the cron job what
the other tasks left of its budget) and makes another block only if it still fits into the time and the memory left: about six
blocks per request on the test server, fewer on a slower one – at least one. Longer safety sheets (more questions, long answers)
make a block slower; a block of 30 has room for that (three times as slow is still about 10 seconds).

**REST API and MCP:** `POST /api/v1/events/{id}/folder/jobs` starts it (or gives the running one), `GET
/api/v1/event-folder/jobs/{number}` tells how far it is, `POST …/continue` makes the next blocks, `GET …/download` gives the
file ([API](../api/rest.md#lists-of-an-event)). `GET /api/v1/events/{id}/folder` gives the folder at once only up to 30
participants (more: `422` with `"error": "too_large"`); with `?person=` the page of one child. AI assistants can start the
event folder and follow it (`start_event_folder_job`, `get_event_folder_job`, `continue_event_folder_job`); they also get the file
(`download_event_folder_job`, at once `download_event_folder`), with the same rights as REST – the health data then
go to the provider of the assistant ([Files over MCP](../api/ai-assistants.md#files-over-mcp)).

## Exports

The button *Export* on people, groups, events, invoices, payments, refunds, consents, mailings, mail log and audit
log exports what the table shows – with the current search, filters and columns. XLSX and CSV up to 5000 entries, PDF up to
1000. Exports are logged. Entered text is never executed as a spreadsheet formula.

## Actions on selected rows

Tick rows in *People* or in the registrations of an event; the button above the list then names the selection (*Actions for 3
people*). Choose there:

- **Add to a group / Remove from a group** – for groups that are filled by hand.
- **Write to the selected** – creates a mailing as a draft for exactly these people; preview, approval and sending follow there
  ([Mail](../communication/mail.md)).
- **Offer a place** – offers these people a place of an event you may edit ([Offering places](events.md#offering-places)).

### Change several at once

A second button, **Change 3**, sets properties for all ticked rows at once. The window lists every property that can be set for all
of them; tick the ones to change – what is not ticked stays as it is. Before you save, *What happens* says how many rows change and
which do not, with the reason (e.g. *1 does not: Ben Child – Waitlist has an action of its own*). At most 500 at once (people: 200);
with more, filter more narrowly.

| List | Properties |
|---|---|
| Registrations of an event | status (*Registered*, *Confirmed*, *Attended*, *No-show* – automations start as for a single change), bus |
| People | *By post*, own fields of the kinds text, number, date and choice (not unique ones, automatic numbers or fields of another area such as health) |
| Bookings | cost centre, account – with a reason ([Accounting](../accounting/chart-of-accounts.md#changing-several-bookings-at-once)) |
| Expense claims (only submitted ones) | account, cost centre, event |
| Supplier invoices (only open ones) | due date |

Example: after the holiday camp, filter the registrations by the role *Child*, tick all, *Change 60* → tick *Status* → *Attended*. The
waitlist, offers and cancellations keep their own actions. REST and MCP have no such function yet.

## Filters

- **Search, filters and sorting stay** while you are logged in: reload the page or open a person and come back – the list is as
  you left it. Every active filter is a chip above the list; its × removes it, *Remove all filters* removes all. The number at
  the filter button shows how many filters are on.
- **On a phone** a list shows the name, the status and the key number of each row (people: name, age and membership); tap the
  row to open it. The other columns appear on a tablet or computer. Below a person the sections (memberships, roles, …) are a
  select list *Section*.

- For a lasting selection of people make a [group with rules](../people/groups.md): it always holds who fits now.
- People can be filtered by their **age on a day** (*Age on*, from, to; empty: today) and by their **participations**: past events
  of one series or all, as a participant or in the team, at least and at most. The column *Participations* (switch it on in the
  column menu) counts exactly what the filter counts. Registered, confirmed and attended registrations of events that are over
  count, each event once.
- They can also be filtered with any combination of conditions (AND, OR, NOT): name, date of birth, groups,
  city, membership type, role, event and status at an event; *Has legal guardians* and *Is a legal guardian* only while
  *Use children and legal guardians* is on. Form answers are encrypted and cannot be filtered.

[Technical details →](../administration/dashboard.md)
