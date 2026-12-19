# Forms and safety sheet

Kasmin has configurable **person forms**. Every label and text is entered once, in the language of your installation.
With [children](../operations/installation.md#templates) one form is created, the **safety sheet**:

- **Club with children:** emergency contacts, health insurance, diet, intolerances, allergies, permanent medication (one free text),
  special medical needs, photo consents (internal and publication separately) and *Other important information you would like to tell us*
  (carried over). It is for children.
- **Camp:** also co-insurance, vaccinations against tetanus and TBE (a [year since birth](#year-since-birth), "No" or "Unknown") and
  swimming. It is for everybody **up to the age of 15** (*maximum age*, configurable).

It has to be **confirmed every year**. Make further forms yourself for whatever you would like to know.

## For children, for adults or for everybody

Every person form says whom it is for (*For*), and that decides who fills it in:

| For | Applies to | Filled in and confirmed by |
|---|---|---|
| Children | people with a running legal guardian | their legal guardians; the child itself only reads it |
| Adults | people without a running legal guardian | the person itself, in the portal |
| Everybody (default) | both | each as above |
| Only members of chosen groups | people who are a member of at least one of the chosen groups today | as above: legal guardians for a child, the person itself otherwise |

*Minimum age* and *maximum age* (both included) count in addition: the safety sheet of the camp template is for
everybody **up to 15**, so it applies to children and to the few people under 16 without a legal guardian. A person is an adult for its forms as soon
as no guardianship is running any more – also a 17-year-old whose guardianship ended with *Guardianship ends at age*.
While *Use children and legal guardians* is off, everybody is an adult.

```
                    Kim, 10                 Sam, 34                 Lou, 16
                    legal guardian Alex     no legal guardian       guardianship ended
  ────────────────  ──────────────────────  ──────────────────────  ──────────────────────
  For: children     applies – Alex fills    –                       –
  For: adults       –                       applies – Sam fills     applies – Lou fills
  For: everybody    applies – Alex fills    applies – Sam fills     applies – Lou fills
```

**Does not apply – or no longer needed**. Where a form does not apply, the person page and the API
(`status_text`) say *Does not apply* when it never was meant for the person, and *No longer needed* when it was once:

| Form | The person … | Status shown |
|---|---|---|
| For: children | an adult that never had a legal guardian in Kasmin (Sam) | *Does not apply* |
| For: children | a child once, its guardianship has ended (Lou), or it has answers to the form | *No longer needed* |
| For: adults | a child (Kim), without answers to the form | *Does not apply* |
| For: adults | has answers to the form (e.g. filled in before a legal guardian was added) | *No longer needed* |

Older than the *maximum age* is always *No longer needed*, younger than the *minimum age* (without answers) *Does not apply*;
groups: see below. The **person page** of the administration shows only forms that apply; answers to a form that no longer
applies are under *Earlier forms* (collapsed).

**Adults fill in their own forms** – the safety sheet included – in the portal under *My registrations* (their own page, with their forms),
see the values of the last year pre-filled, check and confirm them once a year at the bottom of the form and keep their
**emergency contacts** in the form itself (their own list starts at 1) or under *Emergency contacts*. The start page of the portal asks for a missing or
expired sheet before an event the person is registered for, and the automation *Form reminders* writes to the
person itself. Versions, encryption, rights and the audit log are the same as for children.

**Example:** a camp wants its team (adults) to fill in a safety sheet too. Set the safety sheet to *For: everybody* and
empty *Maximum age*. From then on the 40 counsellors see the sheet in the portal; the kitchen and medical lists of
the camp show children and counsellors in one list. A club without children uses *For: adults*.

### Only for members of some groups

*For: Only members of chosen groups* with one or more **groups** – groups kept by hand and groups by rules alike – makes a
form one for these people only. Everybody else sees nothing of it: no task in the portal, no reminder, the status *Does
not apply* on the person page (API: `status` `not_applicable`, `status_text` "Does not apply"). Who fills it in is decided as always: the legal guardian for a child, the
person itself otherwise. *Minimum* and *maximum age* count in addition. A member of a **subgroup** only is no member of the group
(choose the subgroup as well).

**Example:** the swimming course needs a form *Swimming permission*, the board needs none. With *For: Only members of chosen
groups* and the groups *Swimming course spring* and *Swimming course autumn* only the 30 participants (their legal
guardian) are asked:

```
                         Kim, 9                Ben, 11          Sam, 34
                         Swimming spring       no group         Board
  ─────────────────────  ────────────────────  ───────────────  ──────────────
  Swimming permission    applies – the legal   not applicable   not applicable
  (groups: Swimming      guardian fills in
  spring, autumn)
```

**Does not apply – or no longer needed**. The person page and the API (`status_text`) tell the two apart:

| The person … | Status shown |
|---|---|
| was **never** in one of the groups of the form | *Does not apply* |
| was in one of them once and left it (the membership has ended) | *No longer needed* |
| older than the *maximum age* (and was in the groups once) | *No longer needed* |
| is in one of the groups | *Still missing*, *Please confirm* or *Confirmed*, as for every form |

In the example above Ben and Sam see *Does not apply*. Kim leaves the group *Swimming spring* in June: from then on her
status is *No longer needed*, and her answers stay in the history.

Groups by rules follow every change at once (see
[Groups](groups.md#when-groups-with-rules-are-recalculated)): a child that comes to fit the rules of the group – e.g. its
birth date is corrected – gets the form with the same save; a birthday counts with the hourly run. A group that a form is
for **can be deleted**: it drops out of the form, and a form whose last group it was applies to everybody (see
[Deleting a group](groups.md#deleting-a-group)). In the definition of a form (export, `GET|PUT /forms/{form}/definition`, MCP) the groups
are named by their **names** (`"applies_to": "groups", "groups": ["Swimming spring"]`), because ids differ between
installations; every group must exist in the installation that imports it.

## Form builder

Administrators edit forms under *Forms*. Every field has a type, a label, a **help text (tooltip)**, *Required*, a
**confidentiality** (normal, health, ID/insurance number), the carry-over to the next year and its use in lists. The
fields start **collapsed**; their title shows label and type. Every change creates a new
**form version**; existing answers keep theirs – the version is shown in the history of the person, not in the editor.

There are eleven types:

| Type | For | Settings of its own |
|---|---|---|
| Text | a word, a sentence, a number to write down | *Several lines*; *Check number* |
| Choice | yes/no, "None" or "Yes, namely:", sizes, health insurances | [*Choices*](#choices-of-a-field), *Several possible* |
| Number | shoe size, how many | smallest and largest value |
| Date | passport valid until | smallest and largest value |
| Year since birth | vaccinations (person forms only) | [*Choices*](#choices-of-a-field) besides the years, see [below](#year-since-birth) |
| Phone, e-mail | checked when saving | – |
| Repeatable group | several rows with the same columns, e.g. medicine, dose, time | *Columns* |
| Person | the legal guardian or another person | *Also ask for the insurance number*, *Check number* |
| Consent | yes or no, e.g. to photos | – |
| Custom field | questions of an event only, see [Questions that write into custom fields](#questions-that-write-into-custom-fields) | the custom field |

- **Check number**: text fields can check the check digit of an Austrian, German or Swiss insurance number. Extensions
  add further formats in a service provider (`Formats::register()`).
- **Person**: the legal guardian of the child or another person, if wanted with their insurance number. A number already
  given for a sibling is filled in (siblings have the same legal guardian). If the person chosen is no longer the legal
  guardian, the sheet keeps it as *another person* with its
  name and number.
- **Columns** of a repeatable group have only a label. Renaming one changes no answer.
- **List use** *Medication*: a text field or a choice with this list use is a column of the list *Medication* – one row
  per person with its answer. Repeatable groups with the list use *Medical* still give one row per medicine.

### Choices of a field

What can be chosen is a list of **choices**. They work the same everywhere: in forms, in questions of an event and in
[custom fields](person-fields.md).

```
  Type  [ Choice             ▾ ]        [ ] Several possible

  Choices *
     Label *                                  With a text field   Nothing to report
  ⠿  [ None                               ]          [ ]                 [x]           🗑
  ⠿  [ Yes, namely:                       ]          [x]                 [ ]           🗑
  ⠿  [ Vegan            no longer offered ]          [ ]                 [ ]           ↺   ← grey, has answers

  [+ Add choice]  [Insert Yes/No]  [Insert health insurances ▾]
```

| Setting | What it does | Example |
|---|---|---|
| *Label* | how the choice is shown everywhere; each only once per field | *Vegetarian* |
| *With a text field* | asks for a text as well, which cannot stay empty | *Yes, namely:* → "nuts" |
| *Nothing to report* | answered, but nothing anybody has to look after: does not stand out on lists such as *Kitchen* | *None*, *No restrictions* |
| *Several possible* | to tick several instead of one | *Kitchen* and *Tents* |

- **Inserting:** *Insert Yes/No* and *Insert health insurances* (Austria, Germany, Switzerland; the own country first) put
  ready choices into the list. Afterwards they are ordinary choices: rename, add and take out as you like. What is in the
  list already is not added twice.
- **Renaming changes no answer.** Stored is which choice was taken, not its label. *Swimmer* becomes *Can swim*
  everywhere, also in last year's answers. So for something with **another meaning** add a new choice and take the old one
  out: whoever chose *Vegan* must not suddenly be *Vegetarian*.
- **Taking out:** without answers the choice is gone. Otherwise it is only **no longer offered** and stands grey at the end
  of the list. Whoever has chosen it keeps it and still sees it, with *(no longer offered)*; nobody else can choose it.
  *Offer again* (↺) brings it back. For a form every answer to the form counts: the answers are encrypted, and Kasmin does
  not read them to count.
- **Taking out the whole question** takes its choices out, too. Old versions in the history then only say *a choice that no
  longer exists* for it. If you still need the old answers, leave the question in and only take away its list use.
- **Cloning** a field: the copy has choices of its own. Those that are no longer offered stay behind.
- **Two open windows:** if the form was changed elsewhere meanwhile, Kasmin saves nothing and says so. What you entered is
  still on the page. So no choice is lost that was added in the other window.

#### "None" is not "no answer"

"None" is a real answer and different from a question nobody has answered. The lists of the safety team therefore say:

| On the list | Meaning | On the kitchen list |
|---|---|---|
| *None* | answered: there is nothing to report (a choice with *Nothing to report*) | not listed when all answers are like this |
| *Yes, namely: nuts* | answered, with a text | listed |
| *Still missing* | **not answered**, although it is a required question or *Nothing to report* could have been chosen | listed – please ask |
| – | a question that may stay empty was left empty | does not count |

Set *Nothing to report* only where nobody has to look after it. For swimming on the standard safety sheet, *No* does
**not** have it: a child that cannot swim should stand out.

### Year since birth

The type **Year since birth** asks for a year in the life of the person, e.g. the last vaccination against
tetanus. It offers a choice instead of a free entry:

- first the [**choices**](#choices-of-a-field) of the field – *No* and *Unknown* are proposed, and you can change them, add
  some or leave them out –,
- then every year **from this year back to the birth year**, each with the age the person reached in that year.

**Example:** Vincent was born on 30 November 2007; in 2026 the sheet of his legal guardian offers:

```
  Tetanus vaccination *
  ┌────────────────────────────────────────┐
  │ –                                      │
  │ No                                     │   ← choices of the field
  │ Unknown                                │
  │ 2026 (Vincent was 19 years old)        │
  │ …                                      │
  │ 2010 (Vincent was 3 years old)         │   ← stored: {"year": 2010}
  │ 2008 (Vincent was 1 year old)          │
  │ 2007 (the year Vincent was born)       │
  └────────────────────────────────────────┘
```

- **Stored** is the year (`{"year": 2010}`) or the choice taken (`{"option": 15}`), as for every choice.
- **Shown** with the age where the person is known: the portal, the read-only view of a child, the person page, the
  summary by e-mail and the event folder show "2010 (Vincent was 3 years old)". Lists and exports show the year ("2010")
  or "No" / "Unknown".
- **The age** is the year minus the birth year – the age the person reached in that year (Vincent turned 3 in 2010).
- **Checked:** a year from the birth year to this year, or one of the choices. A birth date in the future (a typing error)
  still offers this year.
- **Unknown birth date:** the choice offers the last 100 years without an age; the API accepts any year
  from 1900 to this year – see the box below.
- **Where:** person forms only (*Kind: Person*), which know the person; questions of an event cannot use it (the builder
  does not offer it, `PUT /forms/{form}/definition` answers 422). In definitions by REST and MCP the type is
  `year_since_birth`. As an answer they take the year (`2010`, `"2010"` or `{"year": 2010}`) or a choice, by its label
  (`"Unknown"`) or its id (`{"option": 15}`). A number alone is always a year.

> **⚠️ Different ranges on purpose: portal 100 years, API from 1900.** When the person has **no birth date**, the
> portal and the admin interface offer only the **last 100 years** – a longer list helps nobody who picks a year by hand.
> The **REST API and MCP** (and so an import done with them) accept **every year from 1900 to this year**, because old data
> taken over from another system may hold earlier years (e.g. a tetanus vaccination noted in 1921 for a person whose birth date
> was never entered). Such a value is stored and shown everywhere – also in the portal, where the selection then shows it as
> the chosen entry although it is older than the list; saving the form again keeps it. With a birth date both ways accept the
> same: from the birth year to this year.
>
> | Birth date | Portal and admin interface offer | REST API and MCP accept |
> |---|---|---|
> | known, e.g. 30 Nov 2007 | 2007 … this year, and the choices | 2007 … this year, and the choices |
> | unknown, in 2027 | 1928 … 2027, and the choices | **1900** … 2027, and the choices |
>
> Example: an import through the API writes `1921` for Robin (no birth date) – accepted. Robin's legal guardian sees *1921*
> as the chosen entry in the portal and can keep it or pick a year of the list; a new entry of 1921 by hand is not possible
> in the portal.

New installations whose time zone is Vienna, Berlin or Zurich get the insurances and the number format of that country.
Existing forms are not changed by an update.

Once there are answers, only people with access to the **safety sheets** can remove or rename confidential fields, make
them less confidential, let one of their choices mean *Nothing to report*, or delete the safety sheet. Form rights alone
never open health data.

### Questions that write into custom fields

A question of an event (or of a public form) can be a [custom field](person-fields.md), e.g. *Spirit name* on the form
of a vision quest or *Member since* on a membership application. It is asked like a question of the type of the field
(text, number, date, a choice with the choices of the field), is checked like the field, kept as an answer, and goes
into the field of the person:

| Where it is answered | Field still empty | Field has a value |
|---|---|---|
| Public form (also through the public API) | filled | stays – a public form never overwrites what is known |
| Portal (registration or *Change answers*) | filled | replaced, if the person may change the field in the portal (*In the portal: changed by the person*); otherwise it stays |

In the portal the question shows the current value of the field. Only fields the user may change can be chosen, no
automatic numbers; the lists of the event show such answers only to people who may see the field.

## Export and import

*People → Forms → Export* saves the definition of a form as a JSON file (no answers), *Import* reads it. The file holds an
internal key of the form and of each field, which Kasmin makes once from the name or label and never shows; ids are
different in every installation, the keys stay the same. A form that was exported from the same form – or, without
such a form, the form with the same name – gets a new version; fields are matched by their key, fields that are not in
the file are removed, answers stay. The **choices** of a field are in the file without ids and without those that are no
longer offered; on import they are matched by their label. So another label in the file is a new choice – rename one in
the form builder, or through the API with its id. The same format works with the API (`GET`/`PUT /api/v1/forms/{form}/definition`,
`{form}` = id or name) and MCP (`get_form_definition`, `save_form_definition`). The mail templates of a form
(`mail_templates`) come, as in the admin interface, only from the groups *Forms* and *Event*; another template (e.g. an invoice
template) is refused with 422.

Forms have unique names. A field keeps its internal key when its label changes, so answers given before and
placeholders in mail templates keep working.

### A label only once per form

Within one form every **label appears once**: two fields *Allergies* could not be told apart in lists, the Excel export,
the summary, mail placeholders and the history. Labels count as the same without regard to case and spaces – *Allergies*,
*allergies* and *Allergies* with a space at the end are the same label. The form builder shows the error at the fields and saves nothing; the API
(`PUT /forms/{form}/definition`) and MCP (`save_form_definition`) answer 422 (field `fields`). Different forms may of course use
the same label.

## Emergency contacts

The **legal guardian is always the first emergency contact**, taken automatically with its phone numbers and e-mail
address (0.44: every child has exactly one). Further emergency contacts (e.g. the other legal guardian, grandparents) have
a name, a relation, a phone number and optionally an e-mail address and belong to the **person** they are entered for – in
the portal (by the legal guardian: its own ones and those of each child), or on the person page with the right *Health
data* (view to see them, edit to change them), up to ten – and appear on its own safety sheet and on that
of each of its children. A child's sheet shows its legal guardian, its own contacts and those of its legal guardian, each
contact once (see [Children and their legal guardian](families.md#emergency-contacts)).

### On the safety sheet

The emergency contacts are the first part of a form with *Emergency contacts on top* (the safety sheet), as a **numbered
list**:

```
  Emergency contacts
  1. Alex Ash (legal guardian)                          ← the person filling in: fixed,
     +43 660 1234567 · alex@example.org                   changed in the own profile
  2. [Robin Birch     ] [legal guardian ▾] [+43 1 999 ] [robin@example.org]
                                                        Optional. Only needed so that …
     [x] Applies to all my children                     ← only with two or more children
  3. [Grandma Ash     ] [grandparent    ▾] [+43 1 234 ] [                 ]
  4. [                ] [               ▾] [          ] [                 ]  ← one empty row
  [ + Add more ]
```

- **1.** is the legal guardian who fills in the sheet, with the phone numbers and e-mail address of its profile; it
  cannot be changed here (link *Go to the profile*).
- **2., 3. …** are the further contacts: name, **relation**, phone and an optional **e-mail address**. The only help
  text at the e-mail address: *Optional. Only needed so that the person can request access to their data (GDPR) without
  an ID document.*
- **Relation** is a choice with suggestions and free text (0.44 item 11): *legal guardian, grandparent, relative,
  acquaintance, neighbour* – or anything typed. Stored is the text, as before; REST and MCP send and read a text. The same
  field is used on the page *Emergency contacts* of the portal and on the person page of the administration.
- **Applies to all my children** (shown when the legal guardian has two or more children; on by default for new rows):
  on, the contact belongs to the legal guardian and appears on the sheets of all its children; off, it belongs to this
  child only (e.g. the other legal guardian). With one child the rows keep where they belong, new ones go to the legal
  guardian.
- **Add more** without JavaScript sends the form back with everything entered and **one more empty row** – nothing is
  saved yet. With JavaScript the next prepared row appears at once. Up to ten further contacts.
- **Saved together** with the form when it is confirmed: rows without name and phone are left out, a name without a phone
  number is refused at the row. A note the administration wrote at a contact stays. Unchanged contacts are not written
  again (no entry in the audit log).
- An **adult** filling in its own sheet has no fixed row: its own contacts start at 1.

## Confirmation and history

Legal guardians fill in the form in the portal, adults their own (see above). The address of a form in the portal names it
by its **number**, e.g. `/portal/children/01J…/forms/12`.

There is **no confirmation with one click**: the form is always **prefilled** with the existing
information and is confirmed with the button at the bottom after a look at everything.

```
  existing answers?   intro at the top of the form
  ─────────────────   ──────────────────────────────────────────────────────────────────────────
  yes                 "We have prefilled all existing information – please check it and confirm."
  no                  "Please fill in the form, check your information and confirm it at the very bottom."

  … emergency contacts … questions … summary by e-mail … [ Save and confirm ]
```

Every save or confirmation is a new version with date and person; the history shows which fields changed. Sending the
prefilled form unchanged is recorded as *confirmed unchanged*. An answer to a question that was removed from the form
since does not count as a change. The **summary by e-mail** can still be chosen when the form is sent (see
*Confidentiality*).

**Carried over** fields are prefilled in the next period; a field without *Carry over* is empty again once the
confirmation is due. *Other important information you would like to tell us* is carried over.

Whether the new period has begun follows the **last confirmed version**. A change without a confirmation – on the person page
or through REST/MCP – does not bring last year's note back; a value of such a field that was changed after the last
confirmation is new and stays prefilled:

```
  confirmed 03/2026            changed 04/2027, not confirmed      prefilled in 2027
  ───────────────────────      ──────────────────────────────      ─────────────────────────────────
  note: "Broken arm"           allergies: "Pollen"                 allergies: "Pollen", note: empty
  note: "Broken arm"           note: "Afraid of the dark"          note: "Afraid of the dark"
```

An event can ask for a **newer confirmation** (*Events → edit → More details → Health data not older than … days*, there with an active
form with health data): from that number of days before the start, forms asked for for events that were confirmed earlier count as not
confirmed.

## Mails and reminders

Every person form has **settings** (section *Behaviour*) – the safety sheet has all of them switched on:

| Setting | What it does |
|---|---|
| *Contains health data* | the answers are in the lists of the safety team; changes go to the notification *Health data* |
| *Ask for it for events* | list *Forms still missing*, dashboard, task in the portal |
| *Send reminders* | automation *Form reminders* and the button *Remind*, with the **mail template for reminders** of the form (empty = the general template that names the form with `{{ form.title }}`) |
| *Thank-you mail after filling in* | mail to the legal guardian after confirming (empty = none) |

So a second form – e.g. a bike check before a cycling tour – can be asked for and reminded of like the safety sheet.
Confidential fields stay encrypted and protected with or without *Contains health data*.

The automation *Form reminders* first sends the request to fill in the form, or the yearly confirmation if it only has to
be confirmed, and then reminders – one mail per family and form.

The list *Forms still missing* in the tab *Lists* of the event names the families (for an adult: its own phone number); select some and send them a reminder with one click –
each recipient gets one mail per missing form with its own children (needs the right to edit events or safety sheets;
nobody is reminded twice with the same template within 12 hours).

Webhook `form.confirmed`: form, person and time, never values or field names.

## Confidentiality

- Values are **encrypted** in the database.
- Health and ID fields are **confidential**: they never appear in mails, notifications or the audit log (the log
  records *which* fields changed, never the values). The only exception: a legal guardian can send **themselves** a
  summary after confirming, without insurance and ID numbers (default: no summary). The file is made when the mail is
  sent and is not stored with the mail; it can be sent for 48 hours.
- In the admin interface only the **safety role** and **administrators** see the safety data; every view is logged.
- Children with their own login see their safety sheet read-only; adults fill in their own.

[Technical details →](../operations/forms.md)
