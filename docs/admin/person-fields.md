# Custom fields for people

Every organisation keeps a few details about its people that no software knows in advance: the spirit name in a
shamanic circle, the plot of an allotment garden, the rank and the size of the uniform in a re-enactment club, until
when a first aid course or a passport is valid – and almost always a **member number**. *Custom fields* add such
details to every person: they appear on the person page, as a column and a filter of the list of people, in the
export, as placeholders in mails, in the REST API and MCP, in the copy of a person's data and they are deleted when a
person is anonymised.

## What goes where – custom field or form?

Kasmin has two ways to store more about a person, side by side:

| | Custom field | Form (e.g. safety sheet) |
|---|---|---|
| For | plain details that are used a lot: member number, date of joining, driving licence, car, "valid until" | confidential details: health, medication, allergies, emergency contacts, consents for an emergency |
| Stored | **unencrypted** | encrypted with the key of the installation |
| Versions | one value; the audit log only names the changed field | **every saved version is kept**: who changed what and when |
| Confirmation and status | none – a value is simply there or not | **confirmed** once a year or before an event; status *missing*, *expired*, *confirmed*, reminders and tasks in the portal |
| Filter, column, export, mail | yes | no (only special lists of an event; never in mails) |
| For whom | everybody or the members of some groups (section 15) | children, adults, everybody or the members of some groups ([Forms](forms.md#only-for-members-of-some-groups)) |
| Who fills it in | the administration (person page, import, API); the person in the portal or in a form, where the field allows it | the person (adults) or the legal guardians (children) in the portal |

**Rule of thumb:** whatever you would not write on a list that hangs on the wall of the kitchen belongs into a
form, not into a custom field. Health data never go into a custom field.

| Detail | Where | Why |
|---|---|---|
| Member number | **custom field** (automatic number) | given out by Kasmin, unique, needed in lists, mails, invoices and the export |
| Date of joining (*Member since*) | **custom field** (date) | a plain date that [fills itself in](#a-date-from-the-first-membership-member-since) with the first membership; filter "members for 25 years", rules of groups |
| Driving licence | **custom field** (choice) | one value, needed as a column of the list of the team and to plan the trips |
| Car (number plate, seats) | **custom field** (text), only for the team | needed for the plan of the drives; not confidential |
| First aid course valid until | **custom field** (date with reminder) | Kasmin reminds before it expires; filter and group "course runs out" |
| Allergies | **form** (safety sheet) | health data: encrypted, confirmed before each camp, every version kept – who said what, when |
| Medication | **form** (safety sheet) | health data that changes; the camp needs the confirmed, current version |
| Consents for an emergency (treatment, transport) | **form** (safety sheet) | a consent needs the text it was given to, the version, the date and the confirmation of the legal guardians |

### Example: children and counsellors with groups by rules

A camp has children and a team. With two **groups by rules** both get exactly what they need, on the person page, in
the portal and in the lists:

- group *Children*: rule *Age* up to 17;
- group *Counsellors*: rule *Role* is *Team* (also through a group).

| Field / form | For whom | Section |
|---|---|---|
| Member number (automatic, with the first open-ended membership) | all people | – (*More details*) |
| Sleeps in | all people | *For the camp* |
| School class | group *Children* | *For the camp* |
| Car, First aid course until (reminder 60 days) | group *Counsellors* | *For the camp* |
| Safety sheet (allergies, medication, consents) | form *For: children*, filled in by the legal guardians | – |
| Team sheet (health, emergency contact, consents) | form *For: Only members of chosen groups* → *Counsellors* | – |

```
  Person page of Kim (10, group Children)        Person page of Alex (31, group Counsellors)
  ┌ More details ───────────────────────┐        ┌ More details ───────────────────────┐
  │ Member number   M-0107              │        │ Member number   M-0012              │
  └─────────────────────────────────────┘        └─────────────────────────────────────┘
  ┌ For the camp ───────────────────────┐        ┌ For the camp ───────────────────────┐
  │ Sleeps in       tent                │        │ Sleeps in       room                │
  │ School class    4b                  │        │ Car             VW Touran, 7 seats  │
  └─────────────────────────────────────┘        │ First aid until 31.05.2028          │
  Safety sheet: confirmed (legal guardian)       └─────────────────────────────────────┘
                                                 Team sheet: missing
```

Kim never sees *Car*; Alex never sees *School class* – not on the person page, not in the portal, and their columns stay
empty for them in the lists. When Kim joins the team (and once 18), the groups move Kim from *Children* to *Counsellors*:
*School class* is hidden (its value is kept), *Car* appears – at once when the team is changed, with the hourly
run on the birthday itself.

## Fixed fields of Kasmin

The same page *People → Custom fields* lists the **fixed fields** as well – first name, last name, date of birth,
gender, e-mail address, mobile number, address and country – marked with a lock and the type *Fixed (Kasmin)*, in **one
order** with the custom fields. Under each name it says what Kasmin needs the field for.

- **Order:** drag the rows. The order is the order of the person form and of the portal; fields without a section come
  first under *Person*, then each [section](#16-sections-headings). A fixed field can be put into a section as well.
- **Rename:** *Edit* → *Name*; empty gives the standard name back.
- **Help text:** *Edit* → *Help text*; it stands with the field where somebody fills it in, e.g. with the *Gender* of a child: "We plan the
  rooms with it. Please write to us if you have questions." Empty to begin with.
- **Show or hide:** *Active* (in the list) or *Shown in the administration*, and *In the portal* (in the dialog) – apart.
  Hiding a field Kasmin uses asks first and names what stops working, for example *date of birth → age limits*.
- **Required:** the switch *Required* – it counts wherever the field is shown (person form, portal); REST and MCP refuse to
  empty it.
- **Locked:** first and last name and the e-mail address are always shown; the names are always required, the e-mail address
  never (children often have none). The type never changes, and a fixed field cannot be deleted.
- **Everywhere else:** the list of people and its export, the import wizard and the public forms use the own names. A
  field hidden in the administration has no column and is not offered in the import (a column of the file named like it is
  still imported); a field hidden in the portal is not asked in public forms.

[Technical details →](../operations/fixed-person-fields.md)

## 1. Creating a field

*People → Custom fields → New* (roles with the right to edit *Settings*: administrators and the board; the others do
not see the page). A field of another area than *People* (e.g. *Health data*) is moved to another area, shown in the portal or
deleted only by who may change the field itself – otherwise the board could open a field of the area *Health data* to itself
(in the API the token needs the scopes of the area, e.g. `health:read` and `health:write`):

| Setting | Meaning |
|---|---|
| Name | unique, as it is shown everywhere, e.g. *Member number*. It can be renamed later; the placeholder of mails keeps the internal key that was made from the first name |
| Type | see below; cannot be changed while people have a value (make a new field instead) |
| Choices | for *Choice*: what can be chosen, in the order offered – with the same settings and buttons as in forms, see [below](#choices-of-a-field) |
| Several possible | for *Choice*: to tick several instead of one. Back to one only while nobody has chosen several |
| Help text | shown below the field when it is edited |
| Required | the field cannot be left empty on the person page and in the API. Imports and the portal do not ask for it |
| Unique | text and number: no two people have the same value (upper and lower case do not count) |
| Who sees it / Who edits it | an area of the permissions of the roles (see below) |
| Reminder before expiry | dates: a notification this many days before the date |
| Filled in automatically | dates: the first day of the first membership, see [section 4](#a-date-from-the-first-membership-member-since) |
| Format, next number, given out | automatic numbers, see section 4 |
| For whom, groups | *All people* (default) or *Only members of chosen groups*, see section 15 |
| Section | the heading the field is shown under on the person page and in the portal, see section 16; empty: *More details* |
| Active | switched off, the field disappears everywhere; its values stay (also in the copy of a person's data) |

The order of the fields is set by dragging the rows of the list; the person page, the columns and the export follow it.

| Type | Example | Stored as |
|---|---|---|
| Text | *Spirit name*: Swift Otter | up to 255 characters |
| Number | *Shoe size*: 42.5, *Plot*: 17 | up to 14 digits and 4 decimals; `41,5` and `41.5` are both understood |
| Date | *First aid course until*: 31.05.2029 | a day; optionally with a reminder, or from the first membership |
| Choice | *Rank*: Private / Corporal / Sergeant; with *Several possible* e.g. *Duties*: Kitchen, Tents | which choice was taken, with its text – not its label |
| Automatic number | *Member number*: M-0042 | given out by Kasmin, unique |

**Deleting** a field deletes its values for every person; the dialogue says how many people have one. To keep the
values, switch the field off instead.

### Choices of a field

The choices work exactly as in forms: [Choices of a field](forms.md#choices-of-a-field) describes the editor, *With a text
field*, *Nothing to report* and the buttons *Insert Yes/No* and *Insert health insurances*. For custom fields this means:

| What you do | What happens to the people |
|---|---|
| rename *Corporal* to *Lance corporal* | every corporal is a lance corporal: in the list, in filters, in rules of groups, in mails |
| take out *Private*, nobody has chosen it | the choice is gone |
| take out *Private*, three people have chosen it | it stands grey at the end (*no longer offered*); the three keep it, and the filter still finds them; nobody else can choose it |
| change the order | the column of the list of people sorts by the new order |

If the field is asked as a question in a form that already has answers, a choice that is taken out is kept as well, even when nobody
has chosen it at the moment: otherwise the old answers could not be read any more.

When two people have the same field open at the same time, Kasmin saves only the first change of the choices. The second one
is refused and says to open the field again – otherwise it would take out again what was added in the other window.

### Who sees and who edits a field

Both are an **area of the permissions** of the roles, the same as under *Administration → Roles*:

| Area | Typical use |
|---|---|
| People | everybody who sees people may see the field (default) |
| Health data | only the health officer and administrators, e.g. *Lifeguard badge until* |
| Finance | only the finance roles, e.g. *Direct debit mandate since* |
| Settings | only administration, e.g. a member number that nobody else may change |

Administrators always see and edit every field. Example with three fields and four roles:

```
                         Spirit name        Member number        Lifeguard badge until
                         sees: People       sees: People         sees: Health data
                         edits: People      edits: Settings      edits: Health data
  ─────────────────────  ─────────────────  ───────────────────  ──────────────────────
  Administrator          sees, edits        sees, edits          sees, edits
  Board                  sees, edits        sees, edits          –
  Health officer         sees               sees                 sees, edits
  Treasurer              sees               sees                 –
```

A field that a role does not see is missing for it everywhere: on the person page, in the columns and filters, in the
export and in the notifications. A field it sees but may not edit is shown locked in the form; Kasmin does not take a
changed value of a locked field, whatever the browser sends. Editing needs the person form, i.e. the right to edit
*People*. Roles for their own events see a field of their area only in the
lists of their events (the list of participants and its questions), not on the person page and not in the list of people.
Example: a board member (without *Health data*) with a role with *Health data* for the holiday camp sees *Lifeguard badge until* in the
list of participants of the holiday camp, but not in the one of another camp.

## 2. On the person page

The person page shows a section **More details** with the fields the user may see, followed by one section per
[section of fields](#16-sections-headings) (e.g. *For the camp*); *Edit* has the same sections with the fields to fill in. A
field only for some groups is missing for everybody else (section 15) – also on a new person, which is in no group yet. A new person gets its automatic numbers when it is saved (with the mode *to every new person*).

Dates with a reminder are coloured: **orange** with *expires in 12 days* within the days of the reminder, **red** with
*expired* when the date has passed, green otherwise. An automatic number that is still empty has a button *Give out the
next number*.

## 3. In the list of people: columns, filter, export

*People* has one column per field; they are hidden until they are chosen under the columns button (top right of the
table) and can be sorted – a choice in the order of its choices. **Export** (Excel, CSV, PDF) takes what the table shows – with the chosen columns, the custom
fields are in the file. Saved views keep the chosen columns and filters.

The filter (*Filter → Add rule*) has one condition per field in the group *Custom fields*:

| Type | Conditions |
|---|---|
| Text, automatic number | contains, starts with, ends with, equals (each also negated) |
| Number | equals, at least, at most |
| Date | is, before, after, in month, in year – also relative (*in the next 2 months*) |
| Choice | is one of the chosen options, also one that is no longer offered |

Conditions combine with *and*, *or* and *not* and with all other conditions (age, groups, memberships, events).
**Example:** "members of the team whose first aid course expires before the holiday camp" = *Role is Team*
**and** *First aid course until before 01.07.2027*. The result goes to a mailing with the bulk action *Mailing*.

## 4. Automatic numbers (member number)

An automatic number is a text that Kasmin makes from a **format** and a counter:

| Format | Next number | Gives out |
|---|---|---|
| `{number}` (default) | 1 | 1, 2, 3 … |
| `M-{number:4}` | 42 | M-0042, M-0043 … (at least 4 digits; 10000 stays 10000) |
| `{year}-{number:3}` | 7 | 2027-007, 2027-008 … (the year it is given out; the counter does not start again each year) |

The format needs `{number}` or `{number:N}` exactly once. **Given out** (0.43: four choices):

| Setting | Who gets a number, and when | Typical use |
|---|---|---|
| *to every new person* | whoever is added (form of the admin interface, import, API, public form, portal), at once | a customer or participant number |
| *with the first open-ended membership* (default) | a person gets a number with its first membership of a type with the duration **open-ended** | the member number of a club |
| *with the first membership, also one for the duration of an event* | as above, but also a membership that is only valid for the duration of an event (see [Memberships for an event](event-memberships.md)) counts | a club whose guests become members for the camp and shall get their number then |
| *only by hand* | with the button on the person page, the bulk action of the list, *Give numbers to everybody without one* in the list of fields, or `POST /person-fields/{field}/numbers` | numbers from an earlier system, lockers |

```
  Ann: 01.03. guest membership for "Holiday camp" (for the event)   → 15.04. open-ended membership "Member"

  first open-ended membership       –                                  M-0042 on 15.04.
  first membership, also event      M-0042 on 01.03.                   (keeps M-0042, no second number)
  every new person                  M-0042 when Ann was added
  only by hand                      –                                  –   (button, bulk action)
```

A person gets a number only once per field: a later membership gives no second number. *Give numbers to everybody
without one* follows the setting too: with the setting *with the first open-ended membership* it numbers every person with an
open-ended membership, with *with the first membership, also one for the duration of an event* every person with any
membership (API: `year_membership` and `any_membership`). The number is given out
by this setting alone, also for a field only for some groups (section 15): *For whom* decides who sees the number, not who
gets one – a member number must not depend on how groups by rules are calculated.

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
the order they were added to Kasmin (with the setting *with the first open-ended membership*: all people with an
open-ended membership).

**Many people at once:** numbers are given in **blocks of 100 people**, each in one transaction (the people of
the block are locked first, then the field – the same order as a single number, so the two never block each other), for at
most about 20 seconds per click or API call. 4,000 people take about 9 seconds and are done at once. If more people wait than fit into the time of one request, the message says
"… people still wait for their number", the list of fields shows *… still open* under the count, and the **cron job** gives
the rest in the next minutes (one block of 20 seconds per run) – or click again to go on at once. A selection of the bulk
action waits as this selection; *Give numbers to everybody* wins over a selection. The API answers `remaining`.

### A date from the first membership (Member since)

A **date** can fill itself in, too. That is what *Filled in automatically* is for:

| Setting | What Kasmin fills in |
|---|---|
| *not automatically* (default) | nothing |
| *first day of the first open-ended membership* | the first day of the earliest membership of a type with the duration **open-ended**. *Member since* of the standard content is set to this |
| *first day of the first membership, also one for the duration of an event* | as above, but a membership for one event only counts as well |

Kasmin fills in the date as soon as a membership is added and the field is **empty** – on the person page, with a membership
application, an import or by the API alike. A date that is there already is **never** changed: not when the type of the membership
changes or it ends, and not when you correct its first day later. Change the date by hand then.

```
  Ann   member from 01.03.2027                              → Member since 01.03.2027
        honorary member from 01.01.2031                     → stays 01.03.2027
  Ben   import: field:Member since 12.05.2001,
        membership_start 01.01.2027                         → 12.05.2001 (what the file says counts)
```

*Fill in for everybody without a date* in the list of fields fills the field for everybody who is a member already – e.g. when you add
it later (API: `POST /person-fields/{field}/numbers`). Whoever installs Kasmin has no membership yet and gets the day of the
installation; it can be changed on the person page.

## 5. Reminders before a date expires

A date field with *Reminder before expiry: 30* sends **one notification** per person and date 30 days before the date,
in the topic *Expiring dates (custom fields)* (*My notifications*: at once, daily or weekly digest). It only reaches
people who may see people **and** the field – a lifeguard badge of the area *Health data* is not announced to the board.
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

**Fields of other areas are never in mails** (e.g. *Health data*, *Finance*), nor answers to questions that are such a field.
A mail is seen by more people than its recipient – the preview of the editor, the review of a prepared mailing, the mail log
and REST/MCP – and the area limits who sees a field everywhere. A badge of the area *Health data* in a mail of the board would show
it to the board.

Values in mails: dates as `01.03.2027` (German) or `1 March 2027` (English), numbers with the decimal separator of the
language (`42,5` / `42.5`), a choice by its label with its text (`Yes, namely: nuts`), several with semicolons
(`Kitchen; Tents`). Example:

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
| **Portal** | shown or changed by the person (section 9) | the person, the legal guardian of a child |
| **Lists of an event** | further columns of the list of participants (also PDF, XLSX, CSV) | who may see the field |
| **Rules of groups** and conditions of automations | has a value, is, contains, from–to | who may see the field |
| **Import** (file, Webling, API) | columns `field:<field>` | who may change the field |
| **Questions** of events and public forms | the answer goes into the field | who may change the field sets the question up |

The area of a field (*Who sees it*, *Who edits it*) counts everywhere: a field of the area *Health data* is missing for the
board on the person page, in the list of participants, in the rules of groups, in the wizard of the import and in the
form builder – and in the REST API and MCP the token needs the scope of the area.

### 9. In the portal

Per field, *In the portal*:

| Setting | The person sees | The person changes |
|---|---|---|
| not shown (default) | – | – |
| shown to the person | under *My data* (a child's on the page of the child) | – |
| changed by the person | as above | yes, checked like on the person page (required, unique, choices) |

The legal guardian of a child sees and changes its fields on the page of the child, like its address. Automatic numbers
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

In the tab *Lists* of an event, list *Participants*, *Custom fields as columns*: see [Lists](lists.md#custom-fields-in-the-list-of-participants).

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
*Health data* needs `health:read` / `health:write` with the switch *Health data* of the token, and for a token for AI
assistants also the AI setting "All data" (REST and MCP alike).

## 15. For some people only: fields for groups

*For whom: Only members of chosen groups* with one or more **groups** makes a field one for these people only – groups kept
by hand and groups by rules alike (by rules: e.g. *Children* by age, *Counsellors* by role, a type of membership). A person
is a member when it is in **at least one** of the groups **today**; a member of a **subgroup** only is not (choose the subgroup
as well, see [Groups](groups.md#several-groups-subgroups-and-what-groups-decide)).

For a person the field is **not** for, it does not exist – everywhere alike:

| Where | For a person the field is not for |
|---|---|
| Person page (view and edit) | the field is missing, also its section when it has no other field; **not required** |
| Portal | missing; a value the browser sends anyway is ignored |
| List of people, export, lists of events | the column stays, its cell is empty |
| Filter of the list, `GET /people?field=…`, rules of groups and conditions of automations | the value is not found (as if empty) |
| Mails | the placeholder is empty |
| Reminders before a date expires | none |
| `GET /people/{id}/fields`, MCP `get_person_field_values` | the field with `"applies": false` and `value: null` |
| `PATCH /people/{id}/fields`, MCP `set_person_field_values` | a value is **refused** (422, *only for members of …*); `null` empties a kept value |
| Import | the value is **left out** and reported for the row; the other values of the row are imported |
| Questions of forms that write into the field | the answer is stored (the form decides who is asked) – hidden until the person is in one of the groups |
| Copy of the data (Art. 15 GDPR), anonymising | every stored value, also a hidden one |

**Values are kept.** When a person leaves the group (or no longer fits its rules), its value is only hidden; when it joins
again, the value is back. Example: Alex was a counsellor in 2026 with *Car: VW Touran*; in 2027 Alex pauses – the car is
hidden; in 2028 Alex is back in the team and the car is there again.

```
  can the user see the value of field F for person P?

  user may see the area of F? ── no ──► missing
          │ yes
  F for all people? ── yes ──► shown
          │ no (for groups)
  P a member of a group of F today? ── no ──► missing / empty, kept in the database
          │ yes
        shown
```

**Groups by rules follow every change at once** (see
[Groups](groups.md#when-groups-with-rules-are-recalculated)): a new birth date, a membership, a role, a group kept by hand or
a value of another custom field moves the person into or out of the groups with the same save – on the person page, in the
portal, through REST/MCP and the import; the hourly run is left for birthdays and other dates. In addition
`PATCH /people/{id}/fields` and MCP recalculate the groups by rules of the field for this person **before** they check the
values: a counsellor entered a minute ago joins the group (its automations *Person joins a group* run) and gets *Car* in the
same request. The import **checks** the rules row by row (it runs without automations) and puts the people into the groups
at the end of its block of rows; the automations of the groups then run as for everybody:

```
 import row "Gina, born 1990, Car: VW"   (field Car only for the group by rules "Adults")
   row:            checks the rule Adults → fits → the value VW is kept
   end of block:   Gina joins Adults → automation "Welcome" runs → Car shows "VW"
```

A person is never in a group twice, also when two requests add it at the same moment. The person page and the portal show
the memberships as now. The rights per field stay as they are: *Who sees it* and *Who edits it* count in addition – a field of the area
*Health data* for the group *Counsellors* is seen only by the health officer, and there only for counsellors.

A group that a field is for **can be deleted**: it drops out of the field; a field whose last group it was
applies to everybody from then on, and its stored values become visible for everybody. The delete dialog names the fields
first ([Deleting a group](groups.md#deleting-a-group)). REST and MCP: `applies_to` (`all`, `groups`) and `groups` (ids or
names) when creating or changing a field.

## 16. Sections (headings)

*People → Custom fields → Sections* keeps headings in an order, e.g. *For the camp* or *Board*. Each field gets a
**Section** (or none: then it is under *More details*). The person page shows *More details* first, then each section in its
order, each with its fields in their order; the portal does the same. A section without a field the person sees is not shown.

```
  Sections:  1. For the camp   2. Board

  More details        Member number, Date of joining          (fields without a section)
  For the camp        Sleeps in, Car, First aid until
  Board               Board function                          (area Settings: only who may see it)
```

Removing a section keeps its fields; they are under *More details* afterwards. REST: `GET /person-field-sections`
(`people:read`), `POST`, `PATCH`, `DELETE /person-field-sections/{section}` (`settings:write`), the field with
`"section": "For the camp"`; MCP: `list_person_field_sections`, `create_person_field_section`, `update_person_field_section`,
`delete_person_field_section`.

## Limits

- Custom fields are not yet available in the statistics.
- A public form never overwrites a value that is known, and an import never empties one.
- One value per field and person (several only for *Choice (several)*); no history of earlier values.
- A field for groups counts the members of the groups **today**; groups by rules follow changes at once and dates with
  the hourly run. Subgroups do not count.
- Text up to 255 characters, numbers up to 14 digits with 4 decimals.
