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
| For | plain details that are used a lot: member number, driving licence, car, "valid until" | confidential details: health, medication, allergies, emergency contacts, consents for an emergency |
| Stored | **unencrypted** | encrypted with the key of the installation |
| Versions | one value; the audit log only names the changed field | **every saved version is kept**: who changed what and when |
| Confirmation and status | none – a value is simply there or not | **confirmed** once a year or before an event; status *missing*, *expired*, *confirmed*, reminders and tasks in the portal |
| Filter, column, export, mail | yes | no (only special lists of an event; never in mails) |
| For whom | everybody | children, adults, everybody or the members of some groups ([Forms](../events/forms.md#only-for-members-of-some-groups)) |
| Who fills it in | the administration (person page, import, API); the person in the portal or in a form, where the field allows it | the person (adults) or the legal guardians (children) in the portal |

**Rule of thumb:** whatever you would not write on a list that hangs on the wall of the kitchen belongs into a
form, not into a custom field. Health data never go into a custom field.

| Detail | Where | Why |
|---|---|---|
| Member number | **custom field** (automatic number) | given out by Kasmin, unique, needed in lists, mails, invoices and the export |
| Date of joining, date of leaving | **neither** | Kasmin works them out from the [memberships](memberships.md#member-date-of-joining-date-of-leaving); filter "member for at least 25 years", rule *Years of membership* |
| Driving licence | **custom field** (choice) | one value, needed as a column of the list of the team and to plan the trips |
| Car (number plate, seats) | **custom field** (text) | needed for the plan of the drives; not confidential |
| First aid course valid until | **custom field** (date) | the filter and a group "course runs out" find who needs a new one |
| Allergies | **form** (safety sheet) | health data: encrypted, confirmed before each camp, every version kept – who said what, when |
| Medication | **form** (safety sheet) | health data that changes; the camp needs the confirmed, current version |
| Consents for an emergency (treatment, transport) | **form** (safety sheet) | a consent needs the text it was given to, the version, the date and the confirmation of the legal guardians |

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

[Technical details →](person-fields.md)

## 1. Creating a field

*People → Custom fields → New* (roles with the right to edit *Settings*: administrators and the board; the others do
not see the page). A field of another area than *People* (e.g. *Health data*) is moved to another area, shown in the portal or
deleted only by who may change the field itself – otherwise the board could open a field of the area *Health data* to itself
(in the API the token needs the scopes of the area, `health:read` and `health:write`):

| Setting | Meaning |
|---|---|
| Name | unique, as it is shown everywhere, e.g. *Member number*. It can be renamed later; the placeholder of mails keeps the internal key that was made from the first name |
| Type | see below; cannot be changed while people have a value (make a new field instead) |
| Choices | for *Choice*: what can be chosen, in the order offered – with the same settings and buttons as in forms, see [below](#choices-of-a-field) |
| Several possible | for *Choice*: to tick several instead of one. Back to one only while nobody has chosen several |
| Help text | shown below the field when it is edited |
| Required | the field cannot be left empty on the person page and in the API. Imports and the portal do not ask for it |
| Who sees and edits it | everybody with access to people, only who may see health data, or only who may see finance (see below) |
| Format, next number, given out | automatic numbers, see section 4 |
| Section | the heading the field is shown under on the person page and in the portal, see section 16; empty: *More details* |
| Active | switched off, the field disappears everywhere; its values stay (also in the copy of a person's data) |

The order of the fields is set by dragging the rows of the list; the person page, the columns and the export follow it.

| Type | Example | Stored as |
|---|---|---|
| Text | *Spirit name*: Swift Otter | up to 255 characters |
| Number | *Shoe size*: 42.5, *Plot*: 17 | up to 14 digits and 4 decimals; `41,5` and `41.5` are both understood |
| Date | *First aid course until*: 31.05.2029 | a day |
| Choice | *Rank*: Private / Corporal / Sergeant; with *Several possible* e.g. *Duties*: Kitchen, Tents | which choice was taken, with its text – not its label |
| Automatic number | *Member number*: M-0042 | given out by Kasmin, unique |

**Deleting** a field deletes its values for every person; the dialogue says how many people have one. To keep the
values, switch the field off instead.

### Choices of a field

The choices work exactly as in forms: [Choices of a field](../events/forms.md#choices-of-a-field) describes the editor, *With a text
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

### Who sees and edits a field

One choice, *Who sees and edits it*, with three options. Who sees the field follows from the rights of the roles under
*Administration → Roles*; who may also edit that area edits the field:

| Option | Typical use |
|---|---|
| Everybody with access to people | the default, e.g. *Spirit name* or the member number |
| Only who may see health data | e.g. *Lifeguard badge until*. Allergies, medication or diagnoses still belong into a form (fields are stored unencrypted) |
| Only who may see finance | e.g. *Direct debit mandate since* |

Administrators always see and edit every field. Example with three fields and four roles:

```
                         Spirit name        Lifeguard badge until    Direct debit mandate since
                         everybody          health data              finance
  ─────────────────────  ─────────────────  ───────────────────────  ──────────────────────────
  Administrator          sees, edits        sees, edits              sees, edits
  Board                  sees, edits        –                        sees, edits
  Health officer         sees               sees, edits              –
  Treasurer              sees               –                        sees, edits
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
[section of fields](#16-sections-headings) (e.g. *For the camp*); *Edit* has the same sections with the fields to fill in. A new person gets its automatic numbers when it is saved (with the mode *to every new person*).

An automatic number that is still empty has a button *Give out the next number*.

## 3. In the list of people: columns, filter, export

*People* has one column per field; they are hidden until they are chosen under the columns button (top right of the
table) and can be sorted – a choice in the order of its choices. **Export** (Excel, CSV, PDF) takes what the table shows – with the chosen columns, the custom
fields are in the file.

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
| *with the first membership (not one for the duration of an event)* (default) | a person gets a number with its first lasting membership | the member number of a club |
| *with the first membership, also one for the duration of an event* | as above, but also a membership for the duration of an event (see [Memberships for an event](memberships.md)) counts | a club whose guests become members for the camp and shall get their number then |
| *only by hand* | with the button on the person page, the bulk action of the list, *Give numbers to everybody without one* in the list of fields, or `POST /person-fields/{field}/numbers` | numbers from an earlier system, lockers |

```
  Ann: 01.03. guest membership for "Holiday camp" (for the event)   → 15.04. lasting membership "Regular member"

  first membership (not for event)  –                                  M-0042 on 15.04.
  first membership, also event      M-0042 on 01.03.                   (keeps M-0042, no second number)
  every new person                  M-0042 when Ann was added
  only by hand                      –                                  –   (button, bulk action)
```

A person gets a number only once per field: a later membership gives no second number. *Give numbers to everybody
without one* follows the setting too: with the setting *with the first membership (not one for the duration of an event)* it numbers every person with a
lasting membership, with *with the first membership, also one for the duration of an event* every person with any
membership (API: `year_membership` and `any_membership`). The number is given out
by this setting alone.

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
the order they were added to Kasmin (with the default setting: all people with a
lasting membership).

**Many people at once:** numbers are given in **blocks of 100 people**, each in one transaction (the people of
the block are locked first, then the field – the same order as a single number, so the two never block each other), for at
most about 20 seconds per click or API call. 4,000 people take about 9 seconds and are done at once. If more people wait than fit into the time of one request, the message says
"… people still wait for their number", the list of fields shows *… still open* under the count, and the **cron job** gives
the rest in the next minutes (one block of 20 seconds per run) – or click again to go on at once. A selection of the bulk
action waits as this selection; *Give numbers to everybody* wins over a selection. The API answers `remaining`.

### The date of joining is no field

No date field fills itself in. Since when somebody is a member – and until when – Kasmin works out from the memberships and
shows it on the person page, in lists, filters, rules and mails: see
[Memberships](memberships.md#member-date-of-joining-date-of-leaving).

## 5. Dates that expire

Kasmin reminds nobody of a date that expires. To see whose first aid course runs out soon, filter the list of people by the
field (*in the next 2 months*), or make a [group](groups.md#rules-on-custom-fields) with the rule *First aid course until* from `today` to
`today+30` and send it a mailing.

## 6. In mails

Every field for everybody with access to people (the default) is a placeholder: `{{ recipient.fields.member_number|default('') }}` for the recipient,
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

The area of a field (*Who sees and edits it*) counts everywhere: a field of the area *Health data* is missing for the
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

In the tab *Lists* of an event, list *Participants*, *Custom fields as columns*: see [Lists](../events/lists.md#custom-fields-in-the-list-of-participants).

### 11. In the rules of groups

A rule *Custom field* with *has a value*, *is*, *contains* or *from … to* (dates also `today+30`): see
[Groups](groups.md#rules-on-custom-fields).

### 12. In the import

Columns `field:<field>`, in the wizard a section *Custom fields*: see [Import](import.md#custom-fields).

### 13. As questions of forms

A question of the type *Custom field* in the questions of an event or of a public form writes the answer into the field
– into an empty field always, over a value only in the portal and only if the person may change the field there: see
[Forms](../events/forms.md#questions-that-write-into-custom-fields). **Example:** the membership application (public form, kind
*application*) asks *Spirit name* and *First aid until*; after the confirmation the new member has both fields filled and,
with the mode *with the first membership*, its member number.

## 14. REST API and MCP

Everything is also possible via the REST API and MCP – see [API](../api/rest.md#people): `GET /person-fields` (with the scopes
the values need and the placeholder), changing fields with `settings:write`, the values of a person with
`GET|PATCH /people/{id}/fields`, the filter `GET /people?field=…&field_value=…` (or `field_from`, `field_to`) and
`POST /person-fields/{field}/numbers`. MCP: `list_person_fields`, `get_person_field_values`, `set_person_field_values`,
`assign_person_numbers`, `create_person_field`, `update_person_field`, `delete_person_field` (with `portal`). The other
places take fields as well: `get_event_list` (`fields`), `create_group` / `update_group` (rules), `import_preview` /
`import_people` (columns `field:…`), `save_form_definition` (questions of the type `person_field`). A field of the area
*Health data* needs `health:read` / `health:write` with the switch *Health data* of the token, and for a token for AI
assistants also the AI setting "All data" (REST and MCP alike).

## 15. For some people only: a form for a group

A custom field is **for everybody**: where it does not concern somebody, it simply stays empty (*Driving licence* of a
child). *Who sees and edits it* decides who works with the field, not whom it is about.

For a question that only some people **must answer**, make a [form for their group](../events/forms.md#only-for-members-of-some-groups)
instead – it is asked only of the members, with status, reminders and a task in the portal. Example: the form *Team sheet*
(*For: Only members of chosen groups* → *Team*) with the questions *Car* and *First aid course until*.

## 16. Sections (headings)

*People → Custom fields → Sections* keeps headings in an order, e.g. *For the camp* or *Board*. Each field gets a
**Section** (or none: then it is under *More details*). The person page shows *More details* first, then each section in its
order, each with its fields in their order; the portal does the same. A section without a field the person sees is not shown.

```
  Sections:  1. For the camp   2. Board

  More details        Member number, Driving licence          (fields without a section)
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
- Text up to 255 characters, numbers up to 14 digits with 4 decimals.

## Fixed fields of a person

> German version: [docs/de/people/person-fields.md](../de/people/person-fields.md).

The fixed fields of a person – first name, last name, date of birth, gender, e-mail address, mobile number, address
and country – are on the page of the custom fields, in one order with them. This page explains how that works, the rules that
keep what Kasmin needs, and the limits. The short version is in [Custom fields](#fixed-fields-of-kasmin).

### How it is stored

Each fixed field is a row of the table `person_fields` with the type `core` and the key `core:<field>` (`core:birth_date`).
Its values stay where they always were (the columns of `people` and the contact points). The model of the custom fields
leaves these rows out with a global scope, so nothing that works with custom fields sees them: values, the list of people,
exports, mail placeholders, filters, forms, groups by rules and the REST endpoints `/person-fields`. Only the page of the
fields (`PersonFieldResource`) and `App\Support\People\CoreFields` read them.

| Column | Meaning for a fixed field |
|---|---|
| `name` | own name; empty = the standard name in the language of the installation |
| `sort`, `section_id` | place in the one order and the section (heading) |
| `active` | shown in the administration (person form and view) |
| `portal` | `visible` or `hidden`: whether the portal asks for it |
| `required` | required where it is shown |

Every installation begins with the eight rows in the usual order of a form (shown everywhere, only the names
required); custom fields come behind them. A new custom field goes to the end.

### The rules

`CoreFields::guard()` runs on every save of a fixed field – the dialog, the switches of the list, REST and MCP alike:

```text
  first_name, last_name   always shown (admin and portal), always required
  email                   always shown (it is the login); never required while children are used (they often have none)
  required                needs the field shown somewhere (admin or portal)
  type                    stays "core"; a fixed field is never deleted
```

Where a setting is locked, the dialog and the switch of the list say why. Without children (*Use children and legal guardians* off)
the e-mail address can be made required. Switching children on ends that; what was set is kept and counts again without them.

Required counts only where the field is shown: a date of birth required but hidden in the portal is required in the person
form and not asked in the portal. That way hiding never leaves a form that cannot be sent.

Hiding a field that Kasmin uses is allowed, after a question that names what stops working:

| Field | What it is for | Hidden |
|---|---|---|
| Date of birth | age limits, age groups, children and adults | a person without one cannot register for a role with an age limit |
| Gender | rooms, groups, statistics; required for a new child in the portal | missing for rooms and statistics |
| Mobile number | emergency and participant lists | missing in these lists |
| Address | letters instead of mails, invoices, labels | no letters, invoices without an address |
| Country | addresses abroad | every address counts as one at home |

### Where it applies

- **Person form:** the fixed and the custom fields in the one order – first those without a section under *Person*, then each
  section. A field hidden for the administration is not in the form; its value stays as it is when the person is saved.
- **View of a person:** the names, and the hidden fields are left out.
- **Portal:** the own data (e-mail, mobile number, address in their order), adding a child (first and last name, date of birth,
  gender) and the page of a child. What the portal does not show it does not ask for and does not take from a request (the
  server answers 404 to a mobile number or an address that is hidden, and ignores date of birth and gender of a new child). A
  date of birth or gender shown there stays required for a new child, as before. The custom fields of the portal come after
  the fixed ones, in their own order.
- **REST and MCP:** `GET /person-core-fields` (`people:read`) and `PATCH /person-core-fields/{key}` (`settings:write`) with
  `name`, `sort`, `section`, `shown_in_admin`, `portal`, `required`; MCP `list_person_core_fields` and
  `update_person_core_field` pass them through; `locked_because` says why `hide` or `required` is locked. `PATCH /people/{id}` refuses to empty a required fixed field (422). Values
  stay readable and writable over REST whatever is hidden: an integration does not lose data because a field is hidden on a
  page.

<a id="lists-export-import-and-public-forms-n8"></a>

### Lists, export, import and public forms

These follow the names and the hiding as well. Technical names (REST, MCP, the columns of an import file) stay the
same – an integration never depends on a name chosen in the interface.

| Where | Names | Hidden field |
|---|---|---|
| List of people (*People*) | column headings and the filters (query builder) by the own names; the city by its part, after the own name of the address when it has one (*Home address – City*) | hidden in the administration: no column, no filter (date of birth: also *Age* and the age filter; address: *City*) |
| Export of the list (CSV, XLSX, PDF) | the headings of the list | not exported – the export takes the columns of the list |
| Event lists (participants, figures, contacts, bus, cars, groups, missing, emergency) and the attendance list | headings by the own names | hidden in the administration: **no column** – gender (also the four columns of the figures), date of birth (also *Age*), mobile number (*Phone*); the attendance list does not offer them as columns. The birthday list stays |
| Import wizard | *Own name (technical name)*, e.g. *Given name (first_name)*; a column of the file is also guessed by the own name | hidden in the administration: **not offered** for the assignment; a column of the file named like it (`birth_date`) is **still assigned and imported** |
| Public forms (page and REST `GET /public/forms/{slug}`) | labels by the own names (address: its name above street, postal code, city) | hidden in the portal: not asked and not taken from a request – date of birth (a minimum age is then confirmed with the tick), mobile number (`asks_phone`), address (`ask_address` = `no`), country (`asks_country`) |
| Registration in the portal | first and last name by the own names | – (always shown) |

Why the import still reads a hidden field: hiding is about pages, not about data. A file that brings a date of birth keeps
it, as REST does, and nothing is lost when the field is shown again. Who does not want it leaves the column out of the file.

Why the public forms follow the portal and not the administration: they ask the person itself, as the portal does.

### Permissions

The page is for roles that may edit the settings, as for the custom fields. Changing a fixed field is recorded in the audit
log (the model of the fields). The portal shows a person only its own data and that of its children, as before.

### Limits

- The statistics and the birthday list of an event do not follow the hiding; see
  [Lists, export, import and public forms](#lists-export-import-and-public-forms).
- The address is one field (street, postal code and city together); the country is a field of its own, asked in the portal
  only together with the address.
- In the portal the custom fields come after the fixed ones; the order applies within each.
