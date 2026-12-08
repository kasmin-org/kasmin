# Form settings – technical details

Since package N4 no form of Kasmin is special because of its internal key. What only the safety sheet did up to then – lists of
the safety team, reminders, the dashboard, the thank-you mail – are **settings of every person form**. This page explains the
settings, where each one acts, what the update did and the limits. The short version for daily work is on the page
[Forms and safety sheet](../admin/forms.md).

## Why settings instead of a fixed safety sheet

Up to N4 about two dozen places of the code asked "is this the form with the key `safety_sheet`?" or "does this form show
emergency contacts?": the reminder automation, the list *Forms still missing*, the dashboard, the notification *Safety sheets*,
the lists of the safety team, the tasks in the portal, the thank-you mail. An organisation that wanted a second form with
reminders – say a bike check before a cycling tour – or that called its sheet differently could not have it. Now each of these
places asks for a setting of the form, and the safety sheet simply has all of them switched on.

## The settings and where they act

| Setting | Where it acts |
|---|---|
| **Contains health data** | lists of the safety team (*Kitchen*, *Medical*, *Medication*, *Insurance*, *Swimmers*, *Consents*, *Changes*); a change goes to the topic *Safety sheets* (otherwise *Updated information*); a child with its own login sees the form only once it is filled in; the list *Answers* shows the other forms |
| **Ask for it for events** | list *Forms still missing*, the dashboard box *Forms for events*, the task in the portal, the period *confirm again … days before the event* of an event |
| **Send reminders** | the automation *Form reminders* and the button *Remind* of the list *Forms still missing* |
| **Mail templates** | first request, yearly confirmation, reminder, thank-you mail (see below) |
| **Minimum / maximum age** | the status of the form: younger or older → *does not apply* / *no longer needed* |
| **Emergency contacts on top** | unchanged: the contacts in the form and on the person page |

Confidentiality does **not** depend on *Contains health data*: every field keeps its own sensitivity (*health*, *identity*),
is stored encrypted and shown only to people with the right *Safety sheets and health data* – in every form, with or without
the setting. Switching the setting off once there are answers needs that right too (REST and MCP: scope `health:write`), so
moving a form out of the lists of the safety team never opens anything.

```text
  form ──► Contains health data ──► lists of the safety team, notification "Safety sheets", child sees it only when filled in
       ──► Ask for it for events ─► "Forms still missing", dashboard, portal task, confirmation period of the event
       ──► Send reminders ────────► automation "Form reminders", button "Remind"
                                     └─► template of the form, else the general template
```

## Mail templates and placeholders

The category *Safety sheet* of the mail templates is now **Forms**; the templates themselves keep their texts. Four general
standard templates name the form by a placeholder:

| Template | Key | Used for |
|---|---|---|
| Fill in a form | `form_request` | first mail of a reminder series, when something is missing |
| Yearly confirmation of a form | `form_confirm` | first mail, when every form of the family only has to be confirmed |
| Form reminder | `form_reminder` | every further mail; the button *Remind* |
| Thank you for a form | `form_thanks` | only when chosen at a form |

A form uses its own template when one is chosen, else the general one. A request or confirmation without an active template
becomes a reminder; without a reminder template no mail is sent. The placeholders of the group **Forms**:

| Placeholder | Value | Example |
|---|---|---|
| `{{ form.title }}` | name of the form | Safety sheet |
| `{{ form.link }}` | the form in the portal (first child of the mail, or the recipient; login needed) | `https://…/portal/children/01J…/forms/12` |
| `{{ form.due }}` | start of the event the mail is about, empty without one | 10 April 2027 |

Confidential answers never appear in a mail; the placeholders carry only the name, the address and a date.

## Ages

*Minimum age* and *maximum age* are both included: a form for 8 to 12 applies on the eighth birthday and up to the day before
the thirteenth. Without a birth date the form applies (it is better to ask once too often). *Applies until age* of earlier
versions was exclusive – the update writes it as maximum age minus one:

```text
  before N4: applies until age 16  ──►  maximum age 15
  age 15 ── applies       age 16 ── no longer needed
```

A person younger than the minimum age who never answered sees *Does not apply*; one older than the maximum age *No longer
needed*. On the person page of the administration only forms that apply are shown; answers to a form that no longer applies
are under **Earlier forms** (collapsed).

## The update to N4

- The safety sheet (key `safety_sheet`) and **every form with emergency contacts** (e.g. *Emergency contact and health* of the
  template *Club without children*) get *Contains health data*, *Ask for it for events* and *Send reminders*, and the four
  templates `safety_sheet_request`, `…_confirm`, `…_reminder`, `…_thanks` – they behave exactly as before.
- *Applies until age N* becomes *maximum age N − 1*.
- Mail templates of the category *Safety sheet* move to *Forms*; the four standard templates of the safety sheet move to the group
  *Forms* (they gain the placeholders `form.*`). Their texts stay, so *Compare with standard* still compares them with their own
  standard text (11B).
- The general templates `form_*` are installed.
- The counters of the reminder automation ("reminded twice already") get the form in their key, so a family is not reminded
  again from the start.
- A reminder automation that names **another form** (*Form* in the automation, e.g. *General information*) keeps reminding of
  it: that form gets *Send reminders* and the templates of the safety sheet for request, confirmation and reminder, the mails
  it sent so far (review N4). It does not get *Contains health data* or *Ask for it for events*.

Running the update again changes nothing.

## REST and MCP

The form definition (`GET/PUT /api/v1/forms/{form}/definition`, MCP `get_form_definition` / `save_form_definition`) carries
`min_age`, `max_age`, `health_data`, `send_reminders`, `track_missing` and `mail_templates`
(`{"request": "safety_sheet_request", "confirm": …, "reminder": …, "thanks": …}`, internal keys; `null` = general template). A
file of an older version with `applies_until_age` is read as maximum age minus one; if such a file has emergency contacts
(`family_emergency_contacts: true`, a safety sheet exported before N4) it also gets `health_data`, `send_reminders` and
`track_missing`, as the update gives them (review N4). The list of forms (`GET /api/v1/forms`)
shows the ages and the three settings. The automation keeps its action key `safety_sheet_reminder`; without `config.form` it
reminds of every form with *Send reminders*, with `config.form` only of that form – and only while it has *Send reminders*:
switching the setting off stops its reminders either way.

## Limits

- One mail per family **and form**: with two forms missing, a family gets two mails – also by the button *Remind*, even when
  both forms use the same template (e.g. the general *Form reminder*). The 12-hour pause of the button counts the mails of
  earlier clicks only:

  ```text
  10:00  Remind ──► "Bike check" (form_reminder) ✓   "Photo consent" (form_reminder) ✓
  14:00  Remind ──► both skipped (pause: a mail with this template within 12 hours)
  ```

- `{{ form.due }}` is the start of the event; a deadline of its own per form does not exist.
- The dashboard counts the next four events within 120 days, per form.
