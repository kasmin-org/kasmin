# Form settings – technical details

No form of Kasmin is special because of its internal key. What the safety sheet does – confidential lists, reminders, the dashboard – are **settings of every person form**. This page explains the
settings, where each one acts and the limits. The short version for daily work is on the page
[Forms and safety sheet](../admin/forms.md).

## Why settings instead of a fixed safety sheet

The reminder automation, the list *Forms still missing*, the dashboard, the notification *Health data*, the
confidential lists and the tasks in the portal all ask for a setting of the form, never for a certain form. So
an organisation can have a second form with reminders – say a bike check before a cycling tour – or call its sheet
differently; the safety sheet simply has all of these settings switched on.

## The settings and where they act

| Setting | Where it acts |
|---|---|
| **Contains health data** | in the administration the answers are seen only by who may see health data: page of the person, event folder, list *Changes*; only such a person puts them onto an [own list](../admin/lists.md#own-lists) that is not confidential; a change goes to the topic *Health data* (otherwise *Updated information*); a child with its own login sees the form only once it is filled in; the list *Answers* shows the other forms |
| **Ask for it for events** | list *Forms still missing*, the dashboard box *Forms for events*, the task in the portal, the period *confirm again … days before the event* of an event |
| **Send reminders** | the automation *Form reminders* and the button *Remind* of the list *Forms still missing* |
| **Mail templates** | first request, yearly confirmation, reminder (see below) |
| **Minimum / maximum age** | the status of the form: younger or older → *does not apply* / *no longer needed* |
| **Emergency contacts on top** | unchanged: the contacts in the form and on the person page |

Confidentiality does **not** depend on *Contains health data*: every field keeps its own tick *Confidential*,
is stored encrypted and shown only to people with the right *Health data* – in every form, with or without
the setting. Switching the setting off once there are answers needs that right too (REST and MCP: scope `health:write`), so
moving a form out of the confidential lists never opens anything.

```text
  form ──► Contains health data ──► confidential lists, notification "Health data", child sees it only when filled in
       ──► Ask for it for events ─► "Forms still missing", dashboard, portal task, confirmation period of the event,
                                     automation "Form reminders", button "Remind" (one mail template for all forms)
```

## Mail templates and placeholders

One standard template, **Reminder of a form** (`form_reminder`, group **Forms**), serves all forms: it names the form by a
placeholder and asks to fill it in or to confirm the prefilled answers – the same mail for a first request, a yearly
confirmation and a reminder. Change its text under *Communication → Mail templates*; without an active template no mail is sent.
The placeholders of the group **Forms**:

| Placeholder | Value | Example |
|---|---|---|
| `{{ form.title }}` | name of the form | Safety sheet |
| `{{ form.link }}` | the form in the portal (first child of the mail, or the recipient; login needed) | `https://…/portal/children/01J…/forms/12` |
| `{{ form.due }}` | start of the event the mail is about, empty without one | 10 April 2027 |

Confidential answers never appear in a mail; the placeholders carry only the name, the address and a date.

## Ages

The *maximum age* is included: a form up to 12 applies up to the day before the thirteenth birthday. Without a birth date the form
applies (it is better to ask once too often). Whoever needs a form only "from age 16" takes the form for the members of a group by rules.

A person older than the maximum age sees *No longer needed*. On the person page of the administration only forms that apply are shown; answers to a form that no longer applies
are under **Earlier forms** (collapsed).

## REST and MCP

The form definition (`GET/PUT /api/v1/forms/{form}/definition`, MCP `get_form_definition` / `save_form_definition`) carries
`max_age`, `health_data` and `track_missing`; `min_age` is refused with `422`, as a form that ignored it would be asked of younger people. An older definition that still sends `mail_templates` or
`send_reminders: true` is accepted and the values are ignored; `send_reminders: false` together with `track_missing: true` is refused
with 422, because reminders now go for every form that is asked for for events.
The list of forms (`GET /api/v1/forms`)
shows the ages and the three settings. The action of the automation is `form_reminder`; without `config.form` it
reminds of every form that is asked for for events, with `config.form` only of that form – and only while it is asked for:
switching that off stops its reminders either way.

## Limits

- One mail per family **and form**: with two forms missing, a family gets two mails – also by the button *Remind*. The 12-hour pause of the button counts the mails of
  earlier clicks only:

  ```text
  10:00  Remind ──► "Bike check" (form_reminder) ✓   "Photo consent" (form_reminder) ✓
  14:00  Remind ──► both skipped (pause: a mail with this template within 12 hours)
  ```

- `{{ form.due }}` is the start of the event; a deadline of its own per form does not exist.
- The dashboard counts the next four events within 120 days, per form.
