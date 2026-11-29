# Lists, exports and saved views

## Lists of an event

*Events → Lists*: choose the event, the list and, if needed, one role. Every list can be opened as PDF (for printing), XLSX
or CSV. Only people who take part are listed (registered, confirmed, attended).

| List | Content | Visible for |
|---|---|---|
| Participants | name, gender, date of birth, age, role, status, legal guardians – and the [custom fields](person-fields.md) you choose | administrator, board, camp leader, safety officer |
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
- *Emergency contacts* shows per person its legal guardians first (in the order they chose), then the further contacts of
  the person and those its legal guardians entered, each once – the same as the camp folder and the safety sheet (see
  [Families](families.md#emergency-contacts)).
- Someone **without a safety sheet stays on the kitchen and medical lists as "Still missing"** – so a missing sheet never
  looks like "no allergies".
- Values that changed since the person's last event are highlighted.
- From the age limit of the safety sheet on, people no longer appear on these lists.
- Every view and export of a confidential list is logged (without the values).

### Questions of the event in the kitchen and medical lists

Clubs without a safety sheet – or camps that ask something only for one event – ask *Diet* or *Allergies* as a question
of the event. In the form builder of the questions, *Used in lists* says on which list a question appears (*Kitchen*,
*Medical*, *Insurance*); it then appears as a column of that list, after the columns of the safety sheet, for the roles
whose registration asks it (others show "–"). The kitchen list shows a person when one of its columns says something –
"no restrictions" and "none" do not count:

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
