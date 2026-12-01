# Forms and safety sheet

Kasmin has configurable **person forms**. Every label and text is entered once, in the language of your installation.
With the standard content two forms are installed:

- **Safety sheet** – insurance, diet, intolerances, allergies (with severity), permanent medication (name, dose,
  time, who gives it), special medical needs, vaccinations (year / no / unknown), swimming, photo consents
  (internal and publication separately), notes for this year. Applies **until the age of 16** (configurable) and
  has to be **confirmed every year**.
- **General information** – T-shirt size and "I need new T-shirts".

With the [template](installation.md#templates) *Club without children* the form **Emergency contact and health** is
installed instead: insurance, diet, intolerances, allergies, permanent medication, special medical needs and notes, for
adults, confirmed every year.

## For children, for adults or for everybody

Every person form says whom it is for (*For*), and that decides who fills it in:

| For | Applies to | Filled in and confirmed by |
|---|---|---|
| Children | people with a running legal guardian | their legal guardians; the child itself only reads it |
| Adults | people without a running legal guardian | the person itself, in the portal |
| Everybody (default) | both | each as above |
| Only members of chosen groups (0.43) | people who are a member of at least one of the chosen groups today | as above: legal guardians for a child, the person itself otherwise |

*Applies until age* counts in addition: the safety sheet of the camp template is for everybody **until 16**, so it
applies to children and to the few people under 16 without a legal guardian. A person is an adult for its forms as soon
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

**Adults fill in their own forms** – the safety sheet included – in the portal under *My registrations* (their own page, with their forms),
see the values of the last year pre-filled, confirm them once a year with one click and keep their **emergency
contacts** under *Emergency contacts* (the form links there). The start page of the portal asks for a missing or
expired sheet before an event the person is registered for, and the automation *Safety sheet reminders* writes to the
person itself. Versions, encryption, rights and the audit log are the same as for children.

**Example:** a camp wants its team (adults) to fill in a safety sheet too. Set the safety sheet to *For: everybody* and
empty *Applies until age*. From then on the 40 counsellors see the sheet in the portal; the kitchen and medical lists of
the camp show children and counsellors in one list. A club without children uses *For: adults*.

### Only for members of some groups

*For: Only members of chosen groups* with one or more **groups** – groups kept by hand and groups by rules alike – makes a
form one for these people only. Everybody else sees nothing of it: no task in the portal, no reminder, the status *not
applicable* on the person page and in the API. Who fills it in is decided as always: the legal guardian for a child, the
person itself otherwise. *Applies until age* counts in addition. A member of a **subgroup** only is no member of the group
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

Groups by rules are recalculated every hour: a child that fits the rules of the group gets the form with the next
recalculation (or at once with *Recalculate* on the page of the group). A group that a form is for **cannot be deleted** –
take it out of the form first. In the definition of a form (export, `GET|PUT /forms/{form}/definition`, MCP) the groups
are named by their **names** (`"applies_to": "groups", "groups": ["Swimming spring"]`), because ids differ between
installations; every group must exist in the installation that imports it.

## Form builder

Administrators edit forms under *Forms*: fields with type (text, long text, choice, multiple choice, yes/no, number,
date, year or no/unknown, phone, e-mail, "none or text", repeatable group, person, consent, and in questions of an event
*custom field*), labels and **help texts (tooltips)**,
required, **confidentiality** (normal, health, ID/insurance number), carry-over to the next
year and use in lists. Every change creates a new **form version**; existing answers keep theirs.

"None" is a real answer and different from "not answered".

- **Choices** have a value and a text, can allow "Other" with text, and can use a ready-made list, e.g. the
  health insurance carriers of Austria, Germany or Switzerland.
- **Numbers and dates** can have a smallest and largest value.
- **Check number**: text fields can check the check digit of an Austrian, German or Swiss insurance number. Extensions
  add further formats and lists in a service provider (`Formats::register()`, `ChoiceLists::register()`).
- **Person**: the legal guardian of the child or another person, if wanted with their insurance number. A number already
  given for a sibling is filled in (siblings have the same legal guardian). If the person chosen is no longer the legal
  guardian (a change, or the other legal guardian after the upgrade to 0.44), the sheet keeps it as *another person* with its
  name and number.

- **Custom field** (questions of an event only): see [Questions that write into custom fields](#questions-that-write-into-custom-fields).

New installations whose time zone is Vienna, Berlin or Zurich get the carriers and the number format of that country.
Existing forms are not changed by an update; change the fields in the form builder if you want the new types.

Once there are answers, only people with access to the **safety sheets** can remove or rename confidential fields, make
them less confidential, or delete the safety sheet. Form rights alone never open health data.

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

*Events → Forms → Export* saves the definition of a form as a JSON file (no answers), *Import* reads it. The file holds an
internal key of the form and of each field, which Kasmin makes once from the name or label and never shows; ids are
different in every installation, the keys stay the same. A form that was exported from the same form – or, without
such a form, the form with the same name – gets a new version; fields are matched by their key, fields that are not in
the file are removed, answers stay. The same format works with the API (`GET`/`PUT /api/v1/forms/{form}/definition`,
`{form}` = id or name) and MCP (`get_form_definition`, `save_form_definition`).

Forms have unique names. A field keeps its internal key when its label changes, so answers given before and
placeholders in mail templates keep working.

### A label only once per form

Within one form every **label appears once** (0.34, R14): two fields *Allergies* could not be told apart in lists, the Excel export,
the summary, mail placeholders and the history. Labels count as the same without regard to case and spaces – *Allergies*,
*allergies* and *Allergies* with a space at the end are the same label. The form builder shows the error at the fields and saves nothing; the API
(`PUT /forms/{form}/definition`) and MCP (`save_form_definition`) answer 422 (field `fields`). Different forms may of course use
the same label.

Forms of earlier versions may still have a label twice. The update to 0.34 **renames nothing** – a changed label would change
what people see and what answers mean. Instead it raises the system notification *Forms with the same label twice* with the
names of the forms, and the system status lists the forms and the labels (*Labels of form fields*, warning) until one label of
each pair is changed; then the notification is resolved by itself.

```
 Form "Safety sheet"            update to 0.34                  after a label is changed
 ┌───────────────────┐          ┌──────────────────────────┐    ┌───────────────────────┐
 │ Allergies         │   ──▶    │ system notification      │ ─▶ │ notification resolved │
 │ ...               │          │ system status: warning   │    │ status: no warning    │
 │ allergies         │          │ nothing renamed          │    └───────────────────────┘
 └───────────────────┘          └──────────────────────────┘
```

## Emergency contacts

The **legal guardian is always the first emergency contact**, taken automatically with its phone numbers and e-mail
address (0.44: every child has exactly one). Further emergency contacts (e.g. the other legal guardian, grandparents) have
a name, a relation, a phone number and optionally an e-mail address and belong to the **person** they are entered for – in
the portal (by the legal guardian: its own ones and those of each child), or on the person page with the right *Safety
sheets and health data* (view to see them, edit to change them), up to ten – and appear on its own safety sheet and on that
of each of its children. A child's sheet shows its legal guardian, its own contacts and those of its legal guardian, each
contact once (see [Children and their legal guardian](families.md#emergency-contacts)).

## Confirmation and history

Legal guardians fill in the form in the portal with last year's values pre-filled, adults their own (see above). The address of a form in the portal names it
by its **number** (since 0.34, R15), e.g. `/portal/children/01J…/forms/12`; addresses with the internal name of earlier versions
(`…/forms/safety_sheet`) are not forwarded – open the form from the portal again. When the confirmation is due
they can confirm everything unchanged with one click. Every save or confirmation is a new version with date and
person; the history shows which fields changed.

An event can ask for a **newer confirmation** (*Events → Safety sheet not older than … days*): from that number of days
before the start, sheets confirmed earlier count as not confirmed.

## Mails and reminders

The automation *Safety sheet reminders* first sends the request to fill in the sheet, or the yearly confirmation if it
only has to be confirmed, and then reminders. After confirming, the legal guardian gets a thank-you mail; switch off a
mail template if you do not want it. Existing installations get the two new templates with the update.

*Events → Lists → Safety sheets still missing* lists the families (for an adult: its own phone number); select some and send them a reminder with one click –
each recipient gets one mail with its own children (needs the right to edit events or safety sheets; nobody is
reminded twice within 12 hours).

Webhook `form.confirmed`: form, person and time, never values or field names.

## Confidentiality

- Values are **encrypted** in the database.
- Health and ID fields are **confidential**: they never appear in mails, notifications or the audit log (the log
  records *which* fields changed, never the values). The only exception: a legal guardian can send **themselves** a
  summary after confirming, without insurance and ID numbers (default: no summary). The file is made when the mail is
  sent and is not stored with the mail; it can be sent for 48 hours.
- In the admin interface only the **safety role** and **administrators** see the safety data; every view is logged.
- Children with their own login see their safety sheet read-only; adults fill in their own.
