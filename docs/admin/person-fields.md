# Custom fields for people

Every organisation keeps a few details about its people that no software knows in advance: the spirit name in a
shamanic circle, the plot of an allotment garden, the rank and the size of the uniform in a re-enactment club, until
when a first aid course or a passport is valid – and almost always a **member number**. *Custom fields* add such
details to every person: they appear on the person page, as a column and a filter of the list of people, in the
export, as placeholders in mails, in the REST API and MCP, in the copy of a person's data and they are deleted when a
person is anonymised.

## Custom field or form?

Kasmin has two ways to store more about a person, side by side:

| | Custom field | Form (e.g. safety sheet) |
|---|---|---|
| For | plain details that are used a lot: member number, spirit name, plot, rank, size, "valid until" | confidential details: health, medication, allergies, emergency contacts, insurance |
| Stored | **unencrypted** | encrypted with the key of the installation |
| Filter, column, export, mail | yes | no (only special lists of an event; never in mails) |
| History | the audit log names the changed fields | every saved version is kept, confirmed once a year |
| Who fills it in | the administration (person page, import, API); the person in the portal or in a form, where the field allows it | the person (adults) or the legal guardians (children) in the portal |

**Rule of thumb:** whatever you would not write on a list that hangs on the wall of the camp kitchen belongs into a
form, not into a custom field. Health data never go into a custom field.

## 1. Creating a field

*People → Custom fields → New* (roles with the right to edit *Settings*: administrators and the board; the others do
not see the page). A field of another area than *People* (e.g. *Safety*) is moved to another area, shown in the portal or
deleted only by who may change the field itself – otherwise the board could open a field of the area *Safety* to itself
(in the API the token needs the scopes of the area, e.g. `health:read` and `health:write`):

| Setting | Meaning |
|---|---|
| Name | unique, as it is shown everywhere, e.g. *Member number*. It can be renamed later; the placeholder of mails keeps the internal key that was made from the first name |
| Type | see below; cannot be changed while people have a value (make a new field instead) |
| Choices | for *Choice*: the options, in the order they are offered. An option that people have chosen cannot be removed |
| Help text | shown below the field when it is edited |
| Required | the field cannot be left empty on the person page and in the API. Imports and the portal do not ask for it |
| Unique | text and number: no two people have the same value (upper and lower case do not count) |
| Who sees it / Who edits it | an area of the permissions of the roles (see below) |
| Reminder before expiry | dates: a notification this many days before the date |
| Format, next number, given out | automatic numbers, see section 4 |
| Active | switched off, the field disappears everywhere; its values stay (also in the copy of a person's data) |

The order of the fields is set by dragging the rows of the list; the person page, the columns and the export follow it.

| Type | Example | Stored as |
|---|---|---|
| Text | *Spirit name*: Swift Otter | up to 255 characters |
| Number | *Shoe size*: 42.5, *Plot*: 17 | up to 14 digits and 4 decimals; `41,5` and `41.5` are both understood |
| Date | *First aid course until*: 31.05.2029 | a day; optionally with a reminder |
| Choice (one) | *Rank*: Private / Corporal / Sergeant | one of the choices |
| Choice (several) | *Duties*: Kitchen, Tents | any of the choices |
| Automatic number | *Member number*: M-0042 | given out by Kasmin, unique |

**Deleting** a field deletes its values for every person; the dialogue says how many people have one. To keep the
values, switch the field off instead.

### Who sees and who edits a field

Both are an **area of the permissions** of the roles, the same as under *Administration → Roles*:

| Area | Typical use |
|---|---|
| People | everybody who sees people may see the field (default) |
| Safety | only the safety role and administrators, e.g. *Lifeguard badge until* |
| Finance | only the finance roles, e.g. *Direct debit mandate since* |
| Settings | only administration, e.g. a member number that nobody else may change |

Administrators always see and edit every field. Example with three fields and four roles:

```
                         Spirit name        Member number        Lifeguard badge until
                         sees: People       sees: People         sees: Safety
                         edits: People      edits: Settings      edits: Safety
  ─────────────────────  ─────────────────  ───────────────────  ──────────────────────
  Administrator          sees, edits        sees, edits          sees, edits
  Board                  sees, edits        sees, edits          –
  Safety officer         sees               sees                 sees, edits
  Treasurer              sees               sees                 –
```

A field that a role does not see is missing for it everywhere: on the person page, in the columns and filters, in the
export and in the notifications. A field it sees but may not edit is shown locked in the form; Kasmin does not take a
changed value of a locked field, whatever the browser sends. Editing needs the person form, i.e. the right to edit
*People*. Roles for their own events see a field of their area only in the
lists of their events (the list of participants and its questions), not on the person page and not in the list of people.
Example: a board member (without *Safety*) with a role with *Safety* for the summer camp sees *Lifeguard badge until* in the
list of participants of the summer camp, but not in the one of another camp.

## 2. On the person page

The person page shows a section **More details** with the fields the user may see; *Edit* has the same section with the
fields to fill in. A new person gets its automatic numbers when it is saved (with the mode *to every new person*).

Dates with a reminder are coloured: **orange** with *expires in 12 days* within the days of the reminder, **red** with
*expired* when the date has passed, green otherwise. An automatic number that is still empty has a button *Give out the
next number*.

## 3. In the list of people: columns, filter, export

*People* has one column per field; they are hidden until they are chosen under the columns button (top right of the
table) and can be sorted. **Export** (Excel, CSV, PDF) takes what the table shows – with the chosen columns, the custom
fields are in the file. Saved views keep the chosen columns and filters.

The filter (*Filter → Add rule*) has one condition per field in the group *Custom fields*:

| Type | Conditions |
|---|---|
| Text, automatic number | contains, starts with, ends with, equals (each also negated) |
| Number | equals, at least, at most |
| Date | is, before, after, in month, in year – also relative (*in the next 2 months*) |
| Choice | is one of the chosen options |

Conditions combine with *and*, *or* and *not* and with all other conditions (age, groups, memberships, events).
**Example:** "members of the team whose first aid course expires before the summer camp" = *Role is Counsellor*
**and** *First aid course until before 01.07.2027*. The result goes to a mailing with the bulk action *Mailing*.

## 4. Automatic numbers (member number)

An automatic number is a text that Kasmin makes from a **format** and a counter:

| Format | Next number | Gives out |
|---|---|---|
| `{number}` (default) | 1 | 1, 2, 3 … |
| `M-{number:4}` | 42 | M-0042, M-0043 … (at least 4 digits; 10000 stays 10000) |
| `{year}-{number:3}` | 7 | 2027-007, 2027-008 … (the year it is given out; the counter does not start again each year) |

The format needs `{number}` or `{number:N}` exactly once. **Given out:**

- *to every new person* – whoever is added (form of the admin interface, import, API, public form, portal) gets the next number;
- *with the first membership* – a person gets a number when it gets its first membership (members only);
- *only by hand* – with the button on the person page, the bulk action of the list, *Give numbers to everybody without one* in the list of fields, or `POST /person-fields/{field}/numbers`.

**Never twice, also not at the same moment.** Kasmin locks the field while it chooses a number, and the database has a
unique index on the numbers of a field: two requests at the same second wait for each other, and even a mistake of the
code could not store a number twice.

```
  request A (new person Ann)            request B (new person Ben)
  lock field "Member number" ──┐
  next = 42 → M-0042 free      │        lock field … waits
  store M-0042, next = 43      │
  unlock ──────────────────────┘──────► next = 43 → M-0043 free
                                        store M-0043, next = 44, unlock
```

A number can be typed in by hand (e.g. the numbers of an earlier system): it must be free, and the counter **skips**
numbers that are taken. Example: the counter is at 42, a member got M-0043 by hand → the next new person gets M-0044.
Numbers are not given out again: when a person is anonymised, its number is deleted, the counter goes on. Emptying a
number in the form does nothing (a number is not taken away by mistake); the API empties it with `null`.

**Numbering everybody once**: after creating the field, *Give numbers to everybody without one* numbers the people in
the order they were added to Kasmin (with the mode *with the first membership*: all members).

## 5. Reminders before a date expires

A date field with *Reminder before expiry: 30* sends **one notification** per person and date 30 days before the date,
in the topic *Expiring dates (custom fields)* (*My notifications*: at once, daily or weekly digest). It only reaches
people who may see people **and** the field – a lifeguard badge of the area *Safety* is not announced to the board.
The check runs every morning (06:45, needs the cron job).

```
  First aid course until: 1 June 2027, reminder 30 days
  ───────┬───────────────────────────┬─────────────────────────────►
     2 May 2027                  1 June 2027
     notification: "First aid    expired: red on the person page
     course until of Kim Ash
     expires on 1 June 2027
     (in 30 days)."
     orange from now on
```

A date that is changed (the course was renewed until 2029) is reminded of again when its time comes. A date entered
when it is already within the days is reminded of the next morning; a date that has already passed is not reminded of
(the filter *before today* finds it).

## 6. In mails

Every field of the area *People* (*Who sees it: People*, the default) is a placeholder: `{{ recipient.fields.member_number|default('') }}` for the recipient,
`{{ children[0].fields.spirit_name|default('') }}` for the first child. *Insert placeholder* in the editor lists them as
*Field: Member number* – nobody has to know the internal key. With `|default('')` a template still works when the field
is deleted later. Conditions work too: *Insert condition → Field: Rank equals Corporal*.

**Fields of other areas are never in mails** (e.g. *Safety*, *Finance*), nor answers to questions that are such a field.
A mail is seen by more people than its recipient – the preview of the editor, the review of a prepared mailing, the mail log
and REST/MCP – and the area limits who sees a field everywhere. A badge of the area *Safety* in a mail of the board would show
it to the board.

Values in mails: dates as `01.03.2027` (German) or `1 March 2027` (English), numbers with the decimal separator of the
language (`42,5` / `42.5`), several choices with commas (`Kitchen, Tents`). Example:

```
Dear {{ recipient.full_name }},
your member number is {{ recipient.fields.member_number|default('') }}.
{% if recipient.fields.first_aid_course_until|default('') %}Your first aid course is valid until {{ recipient.fields.first_aid_course_until }}.{% endif %}
```

## 7. Privacy

- **Copy of the data** (Art. 15 GDPR): every value of the person, also of fields that are switched off, under `fields`.
- **Anonymising** deletes every value, the member number too; the plan before shows how many.
- **Merging duplicates**: the values move to the person that is kept; where both have a value, the kept person's wins.
- **Audit log**: *person.fields_changed* names the fields that changed, not their values; a number given out is logged
  with the number (*person.number_assigned*).
- Custom fields are not encrypted – see the rule of thumb at the top.

## 8. Everywhere people appear

| Where | What a field does there | Who |
|---|---|---|
| Person page, list of people, filter, export, mails | see sections 2–6 | who may see / edit the field |
| **Portal** | shown or changed by the person (section 9) | the person, the legal guardians of a child |
| **Lists of an event** | further columns of the list of participants (also PDF, XLSX, CSV) | who may see the field |
| **Rules of groups** and conditions of automations | has a value, is, contains, from–to | who may see the field |
| **Import** (file, Webling, API) | columns `field:<field>` | who may change the field |
| **Questions** of events and public forms | the answer goes into the field | who may change the field sets the question up |

The area of a field (*Who sees it*, *Who edits it*) counts everywhere: a field of the area *Safety* is missing for the
board on the person page, in the list of participants, in the rules of groups, in the wizard of the import and in the
form builder – and in the REST API and MCP the token needs the scope of the area.

### 9. In the portal

Per field, *In the portal*:

| Setting | The person sees | The person changes |
|---|---|---|
| not shown (default) | – | – |
| shown to the person | under *My data* (a child's on the page of the child) | – |
| changed by the person | as above | yes, checked like on the person page (required, unique, choices) |

The legal guardians of a child see and change its fields on the page of the child, like its address. Automatic numbers
are never changed in the portal (*changed by the person* is not offered for them); what a browser sends for a field that
may not be changed is ignored. Every change is in the audit log (*person.fields_changed*, names of the fields only) and
in the notifications *Updated information*.

```
  Field             In the portal            Portal "My data" of Sam
  Member number     shown to the person      Member number   M-0042
  Spirit name       changed by the person    Spirit name     [ Swift Otter  ]   ← can be changed
  Board note        not shown                (missing)
```

### 10. In the lists of an event

*Events → Lists → Participants → Custom fields as columns*: see [Lists](lists.md#custom-fields-in-the-list-of-participants).

### 11. In the rules of groups

A rule *Custom field* with *has a value*, *is*, *contains* or *from … to* (dates also `today+30`): see
[Groups](groups.md#rules-on-custom-fields).

### 12. In the import

Columns `field:<field>`, in the wizard a section *Custom fields*: see [Import](import.md#custom-fields).

### 13. As questions of forms

A question of the type *Custom field* in the questions of an event or of a public form writes the answer into the field
– into an empty field always, over a value only in the portal and only if the person may change the field there: see
[Forms](forms.md#questions-that-write-into-custom-fields). **Example:** the membership application (public form, kind
*application*) asks *Spirit name* and *Member since*; after the confirmation the new member has both fields filled and,
with the mode *with the first membership*, its member number.

## 14. REST API and MCP

Everything is also possible via the REST API and MCP – see [API](api.md#people): `GET /person-fields` (with the scopes
the values need and the placeholder), changing fields with `settings:write`, the values of a person with
`GET|PATCH /people/{id}/fields`, the filter `GET /people?field=…&field_value=…` (or `field_from`, `field_to`) and
`POST /person-fields/{field}/numbers`. MCP: `list_person_fields`, `get_person_field_values`, `set_person_field_values`,
`assign_person_numbers`, `create_person_field`, `update_person_field`, `delete_person_field` (with `portal`). The other
places take fields as well: `get_event_list` (`fields`), `create_group` / `update_group` (rules), `import_preview` /
`import_people` (columns `field:…`), `save_form_definition` (questions of the type `person_field`). A field of the area
*Safety* needs `health:read` / `health:write` with the switch *Health and safety data* of the token, and for a token for AI
assistants also the AI setting "All data" (REST and MCP alike, since 0.40).

## Limits

- Custom fields are not yet available in the statistics.
- A public form never overwrites a value that is known, and an import never empties one.
- One value per field and person (several only for *Choice (several)*); no history of earlier values.
- Text up to 255 characters, numbers up to 14 digits with 4 decimals.
