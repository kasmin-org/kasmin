# Form settings – technical details

No form of Kasmin is special because of its internal key. What the safety sheet does – lists of the safety team, reminders, the dashboard, the thank-you mail – are **settings of every person form**. This page explains the
settings, where each one acts and the limits. The short version for daily work is on the page
[Forms and safety sheet](../admin/forms.md).

## Why settings instead of a fixed safety sheet

The reminder automation, the list *Forms still missing*, the dashboard, the notification *Health data*, the lists of the
safety team, the tasks in the portal and the thank-you mail all ask for a setting of the form, never for a certain form. So
an organisation can have a second form with reminders – say a bike check before a cycling tour – or call its sheet
differently; the safety sheet simply has all of these settings switched on.

## The settings and where they act

| Setting | Where it acts |
|---|---|
| **Contains health data** | in the administration the answers are seen only by who may see health data: page of the person, event folder, list *Changes*; only such a person puts them onto an [own list](../admin/lists.md#own-lists) that is not confidential; a change goes to the topic *Health data* (otherwise *Updated information*); a child with its own login sees the form only once it is filled in; the list *Answers* shows the other forms |
| **Ask for it for events** | list *Forms still missing*, the dashboard box *Forms for events*, the task in the portal, the period *confirm again … days before the event* of an event |
| **Send reminders** | the automation *Form reminders* and the button *Remind* of the list *Forms still missing* |
| **Mail templates** | first request, yearly confirmation, reminder, thank-you mail (see below) |
| **Minimum / maximum age** | the status of the form: younger or older → *does not apply* / *no longer needed* |
| **Emergency contacts on top** | unchanged: the contacts in the form and on the person page |

Confidentiality does **not** depend on *Contains health data*: every field keeps its own sensitivity (*health*, *identity*),
is stored encrypted and shown only to people with the right *Health data* – in every form, with or without
the setting. Switching the setting off once there are answers needs that right too (REST and MCP: scope `health:write`), so
moving a form out of the lists of the safety team never opens anything.

```text
  form ──► Contains health data ──► lists of the safety team, notification "Health data", child sees it only when filled in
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
the thirteenth. Without a birth date the form applies (it is better to ask once too often).

A person younger than the minimum age who never answered sees *Does not apply*; one older than the maximum age *No longer
needed*. On the person page of the administration only forms that apply are shown; answers to a form that no longer applies
are under **Earlier forms** (collapsed).

## REST and MCP

The form definition (`GET/PUT /api/v1/forms/{form}/definition`, MCP `get_form_definition` / `save_form_definition`) carries
`min_age`, `max_age`, `health_data`, `send_reminders`, `track_missing` and `mail_templates`
(`{"request": "safety_sheet_request", "confirm": …, "reminder": …, "thanks": …}`, internal keys; `null` = general template).
The list of forms (`GET /api/v1/forms`)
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
