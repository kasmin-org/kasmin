# Lists, exports and saved views

## Lists of an event

*Events → Lists*: choose the event, the list and, if needed, one role. Every list can be opened as PDF (for printing), XLSX
or CSV. Only people who take part are listed (registered, confirmed, attended).

| List | Content | Visible for |
|---|---|---|
| Participants | name, gender, date of birth, age, role, status, legal guardians – and the [custom fields](person-fields.md) you choose | administrator, board, camp leader, safety officer |
| Attendance list (to sign) | number, name, the columns you choose (e.g. a proxy) and a column to sign – see [below](#attendance-list-to-sign) | same |
| Figures for the team meeting | per role: counts by gender, total, were there before, new, waitlist – numbers only, no names | same |
| Contacts | legal guardians with phone and e-mail; for people without legal guardians their own | same |
| Bus list | everybody who travels by bus: legal guardian with phone, boxes to tick for outward and return journey | same |
| Travel by car | everybody who does not take the bus: adults with phone; children with the legal guardian who brings them and that person's phone | same |
| Groups, rooms, duties | every division of the event with its groups or rooms and the people in them | same |
| Birthdays | birthdays during the event | same |
| Answers | non-confidential answers of other forms, e.g. T-shirt sizes | same |
| Safety sheets still missing | status and phone number, no health data | same |
| Members for the duration of the event | everybody in a role that makes non-members members for the duration: the membership (or *member already*), when and by whom the consent was given and its text ([Membership for the duration of an event](event-memberships.md)) | same |
| Emergency contacts, kitchen, medical needs, medication, insurance, swimmers, consents | from the safety sheet (and the other forms with emergency contacts); kitchen, medical needs, insurance and swimmers also from the questions of the event | **administrator and safety officer only** |
| Changes since the last event | field and new value | **administrator and safety officer only** |

- Which field appears on which list is set per field in the form builder (*list use*).
- *Emergency contacts* shows per person its legal guardian first, then the further contacts of the person (e.g. the other
  legal guardian of a child) and those its legal guardian entered, each once – the same as the camp folder and the safety sheet (see
  [Families](families.md#emergency-contacts)).
- Someone **without a safety sheet stays on the kitchen and medical lists as "Still missing"** – so a missing sheet never
  looks like "no allergies".
- Values that changed since the person's last event are highlighted.
- From the age limit of the safety sheet on, people no longer appear on these lists.
- Every view and export of a confidential list is logged (without the values).

### Questions of the event in the kitchen and medical lists

Clubs without a safety sheet – or camps that ask something only for one event – ask *Diet* or *Allergies* as a question
of the event. In the form builder of the questions, *Used in lists* says on which list a question appears (*Kitchen*,
*Medical*, *Insurance*, *Swimmers*); it then appears as a column of that list, after the columns of the safety sheet, for the roles
whose registration asks it (others show "–"). The kitchen list shows a person when one of its columns says something –
an empty answer and the choice *None* (the "nothing to say" answer of a choice, e.g. *Anything* or *No restrictions*) do not
count:

```
  Kitchen – Retreat 2027                Safety sheet          Questions of the event
  Name            Diet (sheet)  Allergies (sheet)   Food (question)
  Sam Doe         –             –                   Vegetarian        ← guest, asked at the registration
  Tom Team        Vegan         Wasps               –                 ← staff: not asked, own safety sheet
  (Pat Plain: sheet does not apply, "Anything" answered → not listed)
```

This works with and without children and legal guardians. A question on a [custom field](forms.md#questions-that-write-into-custom-fields)
appears only for people who may see the field.

### Custom fields in the list of participants

On the list *Participants* choose custom fields under *Custom fields as columns* (several at once); they become further
columns, also in the PDF, XLSX and CSV. Only fields the user may see are offered and exported – a field of the area
*Safety* is missing for the board. Example: *Size* and *Member number* for the T-shirt order of a meeting. REST:
`GET /api/v1/events/{id}/lists/participants?fields=Size,Member number` (with the scopes of the fields), MCP
`get_event_list` with `fields`.

## Attendance list (to sign)

For **every event** – the general meeting, a course, the summer camp – *Events → Lists → Attendance list (to sign)* prints the
people who take part with a column **Signature**: as PDF (one row of 8 mm per person, so there is room to sign), XLSX or CSV.

**Columns.** Number and name always; under *Columns* choose further ones (several at once):

| Column | Shows |
|---|---|
| Role, Status | as on the list of participants (*not registered* for members of a group, see below) |
| Date of birth, Age, Gender, Legal guardians | of the person; the age at the event |
| Phone, E-mail, Address | of the person itself |
| custom fields | only the fields you may see – a field of the area *Safety* only with the right *Safety* |
| questions of the event | the answers of the registration, e.g. *I authorise … to vote for me* |

Without a choice the list has the **role** and the questions marked **Attendance list** in the form builder of the questions
(*Used in lists*) – e.g. the proxy of the general meeting. **Confidential questions** (health, identity) are never offered:
the list goes round the room.

**One part per group.** Under *One part per group* choose groups of people (e.g. *Group north*, *Group south* of a garden
colony): each group gets a page of its own with its members who take part – members on the day of the event –, and the
registered people in none of these groups come last (*Not in these groups*). *Also members of these groups who are not
registered* adds them with the status *not registered* – so the list of a general meeting holds every member entitled to
vote, and the registration only adds the proxy. **Empty rows** (up to 50) at the end of each part leave room for people who
come unannounced. Groups and their members need the area *People* (counting for everything); a camp leader of an event only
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
other list). MCP: `get_event_list` with the same choices (no files).

## Camp folder

*Events → Lists → Camp folder*: one page per child with emergency contacts and safety sheet, marked confidential and
logged. The address `/admin/events/<event>/camp-folder/<person>` gives the page of one child.

## Exports

The button *Export* on people, groups, events, invoices, payments, refunds, consents, mailings, mail log and audit
log exports what the table shows – with the current search, filters and columns. XLSX and CSV up to 5000 entries, PDF up to
1000. Exports are logged. Entered text is never executed as a spreadsheet formula.

## Actions on selected rows

Tick rows in *People* or in the participants of an event and choose under *Bulk actions*:

- **Add to a group / Remove from a group** – for groups that are filled by hand.
- **Write to the selected** – creates a mailing as a draft for exactly these people; preview, approval and sending follow there
  ([Mail](mail.md)).
- **Change the status** (participants only) – e.g. mark several as *attended*. Cancellations are done one by one, because they need a
  reason and inform the family.

## Saved views and filters

- *Views → Save this view* keeps search, filters, sorting and columns under a name; *Visible to everyone* shares it with all
  who can open the page.
- People can be filtered by age at a date and with any combination of conditions (AND, OR, NOT): name, date of birth, groups,
  city, membership type, role, event and status at an event; *Has legal guardians* and *Is a legal guardian* only while
  *Use children and legal guardians* is on. Form answers are encrypted and cannot be filtered.
