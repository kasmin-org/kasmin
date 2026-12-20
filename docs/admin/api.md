# REST API, MCP and webhooks

Everything an integration or an AI assistant needs goes through **API tokens**. A token acts on behalf of the
administrator who created it, limited to the **scopes** chosen for it. It stops working when that person loses the
administrator role or may no longer log in (e.g. its login is locked: the lock revokes all its tokens, see
[Login](login.md#emergency-lock)).

## What is missing at present

New functions come to the user interface first, so that development is faster. REST and MCP follow later; what they offer already keeps
working. REST and MCP always offer the same. Missing at present compared with the user interface:

- nothing yet – this list grows with every new function.

## API tokens

*Administration → API tokens* (administrators): **Create token**, choose a name, the scopes and an expiry. The token
(`kas_…`) is shown **once** – copy it into the other system. Revoke tokens you no longer need; the list shows when
each token was last used. Every write via the API is recorded in the audit log with the token as actor.

| Scope | Allows |
|---|---|
| `people:read` / `people:write` | read / create and change people, contact data, the legal guardian, memberships, groups, membership types and the values of custom fields; read roles; list / merge duplicates; read / decide public submissions; whether a person has a personal calendar link / revoke it; address labels as PDF (labels of the letters also need `mail:read` or `finance:read`) |
| `events:read` / `events:write` | read events, participants, documents, templates, recurring dates, the addresses of the calendar feeds, lists, groups and rooms, statistics and the dashboard / create and change events (incl. prices and payment plan, cancelling), series, templates, recurring dates and documents, register, change participations, offer places, groups and rooms |
| `finance:read` / `finance:write` | read invoices (incl. PDF), payments, refunds, the invoice archive, expense claims, the organisations of the address book, the letters about invoices and to organisations (incl. PDF); read the accounting (accounts, cost centres, funds, periods, budgets, bookings, reports, deposits, supplier invoices, fixed assets, outgoing payments of the bank statement) / write single invoices (also to an organisation), issue, send and cancel invoices, record and assign payments, book a payment on another account, settle refunds, enter, approve, reject and pay out expense claims, create, change and delete organisations of the address book, mark those letters as printed; book and reverse, close and reopen periods, plan budgets, change the chart of accounts, cost centres, funds and allocation keys, hold deposits and book them into the result, enter, pay and cancel supplier invoices, register, dispose of and delete fixed assets, match and book the outgoing payments of the bank statement. Releasing money (approving and paying out expense claims, paying supplier invoices, also by booking an outgoing line as their payment) also needs `approvals:decide`, as does booking deposits into the result, marking a refund as done and booking money paid too much |
| `finance:sepa` | SEPA files (pain.001) of payouts of expense claims and of supplier payments, in `sepa_xml`. Without it the payout is only recorded. Give it only to tokens a person controls |
| `mail:read` / `mail:write` | read mail templates and their versions, mailings, the mail log, undeliverable addresses, sender profiles and the letters to print (incl. PDF) / change and restore templates, create, prepare and release mailings, mark letters as printed |
| `automations:read` | read automations and runs, dry runs |
| `automations:write` | change automations: active, mode, trigger, settings, approvers. It can switch an approval off – give it only to tokens a person controls. A token for AI assistants also needs `approvals:decide` for changes to an approval (REST and MCP) |
| `automations:run` | start runs – **as approval requests** (the approvers decide) |
| `approvals:decide` | decide approvals (and start runs directly); release money with `finance:write` and book deposits into the result; the special rights of a token for AI assistants (see [Parity](#parity-of-rest-and-mcp-special-rights)). Give it only to tokens a person controls |
| `import:write` | import people, roll imports back |
| `audit:read` | read the audit log, consents and deletion requests; with `people:read` export the data of a person |
| `health:read` | only with the switch **Health data** of the token: confidential values of forms, e.g. the safety sheet, and the confidential lists of an event (separate on purpose; every read is logged); with `people:read` the emergency contacts of a person; the values of custom fields of the area *Health data* (`health:write` to change them) |
| `health:write` | only with the switch **Health data**: change confidential values; the legal guardians have to confirm them in the portal; with `people:write` the emergency contacts of a person |
| `settings:write` | read and change settings – not the [settings of the admin interface only](#settings-only-in-the-admin-interface) (bank data, retention periods …); change sender profiles; webhooks; create, change and delete custom fields |
| `roles:write` | give and take roles – never the role administrator. Give it only to tokens a person controls |
| `privacy:write` | anonymise people (cannot be undone). Give it only to tokens a person controls |
| `logins:write` | lock the login of a person and lift the lock (emergency action). A token for AI assistants also needs `approvals:decide` (REST and MCP). Give it only to tokens a person controls |

The letters (`GET /letters`, `GET /letters/pdf`, `POST /letters/printed`, the PDFs in the background `/letters/jobs`) need
`mail:*` or `finance:*`; with `finance:*` alone only the letters about invoices and to organisations. Via MCP (`list_letters`,
`mark_letters_printed`, `start_letters_pdf` …) the same.

Rate limit: 120 requests per minute per token.

<a id="choosing-the-scopes-the-grid-by-area-since-package-02e"></a>

### Choosing the scopes: the grid by area

The dialog shows the scopes as a grid – areas in rows, **Read / Write / Admin** in columns. Every scope sits in exactly one
cell (a test makes sure that a new scope cannot be left out):

| Area | Read | Write | Admin |
|---|---|---|---|
| Global / everything | every *Read* below | every *Write* below | every *Admin* below |
| People | `people:read` | `people:write`, `import:write` | `logins:write`, `privacy:write` |
| Events | `events:read` | `events:write` | – |
| Health data | `health:read` ⚠ | `health:write` ⚠ | – |
| Communication | `mail:read` | `mail:write` | – |
| Accounting | `finance:read` | `finance:write` | `finance:sepa` ⚠ |
| Automations | `automations:read` | `automations:write`, `automations:run` | `approvals:decide` |
| Administration | `audit:read` | – | `settings:write`, `roles:write` |

Rules of the ticks – each tick sets or removes exactly these scopes at once:

- **Writing ticks reading, admin ticks reading and writing** of the same area. Unticking *Read* removes *Write* and *Admin* of
  the area; unticking *Write* removes *Admin*.
- **The box in front of an area** ticks or unticks the whole area. It shows a dash (partly set) when only some of its scopes
  are ticked; so do the column boxes.
- **Show single permissions** under an area lists its scopes with what they allow; each can be ticked on its own (a single
  write or admin scope ticks the reading of its area as well).
- **Global / everything** sets a column in every area **except health data and SEPA files** (⚠): `health:read`,
  `health:write` and `finance:sepa` are only ticked on their own, in their row, which shows a warning. Unticking a global
  column removes it everywhere except in health data.
- The box of the area *Accounting* sets reading and writing, never `finance:sepa`; the box of *Health data* is
  the deliberate choice of exactly these two scopes.

**Presets** above the grid fill in the ticks (change them afterwards as needed); none contains health data or SEPA files:

| Preset | Scopes | MCP switch |
|---|---|---|
| *Read only* | `people:read`, `events:read`, `finance:read`, `mail:read`, `automations:read`, `audit:read` | off |
| *Website (public dates and forms)* | `events:read` – public dates and forms work [without a token](#public-events-and-forms); the token adds e.g. the internal events | off |
| *AI assistant* | `people:read`, `events:read`, `finance:read`, `mail:read`, `automations:read`, `automations:run` (runs only as approval requests) | on |

Below the grid a **summary in plain words** follows every tick, e.g. for *People: Write* and *Accounting: Write*:

```text
This token may:
• People: read, create and change, import
• Accounting: read, book, issue invoices, record payments
It may not see any health data.
It may not make SEPA files.
It may not be used by AI assistants (MCP).
```

The token stores the single scopes as before; the REST API and `GET /me` are unchanged. When the token is created, Kasmin
adds the reading of every area with a write or admin scope (e.g. `finance:sepa` alone is stored as `finance:read`,
`finance:sepa`).

### Switches of a token

Besides the scopes, a token has three switches. They belong to the token and count on every way it is used (REST and MCP
alike):

- **May be used by AI assistants (MCP)** – the token may call the MCP endpoint. Such a token is a *token for AI assistants*
  everywhere: while *Global settings → AI assistants → AI processing allowed* is "None" it is refused (403) in the REST API as
  well; it needs `approvals:decide` for the [special rights](#parity-of-rest-and-mcp-special-rights); it never creates
  webhooks and never sees the reason of a login lock.
- **Health data** – only with this switch do the scopes `health:read` and `health:write` count. The dialog has no box of its own for it: the switch is on exactly when health data are ticked in the grid. For a token for AI
  assistants, also only while "AI processing allowed" is "All data". The list of tokens shows the switch in its own column.
- **Send mails only after approval** – mails and letters that a request with the token sets off wait under *Communication → Mails to
  approve* until a human has read them ([Mail](mail.md#mails-that-an-ai-assistant-sets-off)). On by default for a token of AI
  assistants, off for the others; it can be changed later in the list of tokens. The answer then says so:
  `"mails_held": 1, "mails_held_note": "1 mail waits for an approval in Kasmin …"`. With `approvals:decide` a token can approve
  mails itself – leave the scope out if a human shall always decide.

```
         health:read / health:write in the scopes?
                     │ no ──────────────────────────► no health data
                     ▼ yes
         switch "Health data" on?
                     │ no ──────────────────────────► no health data
                     ▼ yes
         switch "May be used by AI assistants" on?
          │ no                      │ yes
          ▼                         ▼
   health data        "AI processing allowed" = "All data"?
                              │ yes              │ no
                              ▼                  ▼
                         health data       no health data
```

Scopes and switches are chosen when the token is created; to change them, create a new token and revoke the old one.
`GET /me` (MCP `whoami`) shows `scopes`, `mcp` and `health_data`.

## REST API v1

Base URL `https://your-kasmin.example/api/v1`, header `Authorization: Bearer kas_…`, JSON in and out.

- **Documentation** with every endpoint, parameter and response: `https://your-kasmin.example/docs/api`
  (OpenAPI 3.1 as JSON: `/docs/api.json`; every release also ships `openapi.json`).
- Everything the admin interface can do is also available here (see the [parity table](#parity-interface-rest-and-mcp)
  at the end). An endpoint calls the same function as the page, so mails, audit entries and rules are the same.
- Lists that can get long (`/people`, `/events`, `/invoices`, `/payments`, `/refunds`,
  `/invoice-archive`, `/accounting/bookings`, `/automation-runs`, `/outgoing-mails`, `/public-submissions`, `/consents`) come in pages:
  `page` and `per_page` (default 50, at most 200) in the query, and `meta` with `total`, `page` and `last_page` in
  the answer. They are sorted newest first, people by name.
- **Amounts** are in the [currency of the installation](invoices.md#the-currency), with at most two decimal places, as a JSON number or a
  string: `120`, `120.5`, `"120.50"` (zeros at the end change nothing: `"120.500"` is 120.50). More decimal places are refused with `422` and the message *"The field … is an amount with at most two decimal places (whole
  cents); 120.005 is not rounded."* The rule is the same for every field that takes money (prices, discounts, fees, instalments, invoice lines,
  payments, bookings, budgets, allocation keys, expense claims, supplier invoices, fixed assets) and for
  MCP.
- Creating answers with `201`. Where the entry already existed (a person that already is a member of the group
  in `POST /groups/{id}/members`, or already is a legal guardian) the answer is `200` and nothing
  changes. A request the admin interface would refuse answers with `422` and a `message`; a missing scope with `403`.
- The API is for administrative use only: a token always acts for an administrator, and there is no API for
  legal guardians or other portal users.
- Ids of people and events are their public ids (ULIDs), not database numbers. Everything else
  (participations, invoices, payments, groups, divisions, units, membership types, roles, forms, mail templates,
  automations, instalments …) has a number – see [Ids and names](#ids-and-names).
- `GET /me` shows the token in use: name, scopes, expiry and the person it acts for (`person` with `id` and `name`).

### Dates and times

Kasmin stores every point in time in UTC; the API speaks in the time zone of the settings
(*Administration → Global settings → Time zone*, readable as `timezone` via `GET /settings`).

- **Answers:** points in time are ISO 8601 with the **offset of the time zone** on that day – the same moment as stored,
  as people see it in the admin interface: `"starts_at": "2027-07-06T19:00:00+02:00"` (summer), `"2027-01-05T19:00:00+01:00"`
  (winter). This is the format of the versions before; only the payload of webhooks (`occurred_at`) and the data export
  (`exported_at`) now also carry the offset of the time zone instead of `+00:00`. Programs compare the moment, not the text.
- **Requests:** a time **with an offset** or `Z` is taken as it is (`2027-07-06T17:00:00Z` = `2027-07-06T19:00:00+02:00`);
  a time **without an offset** (`2027-07-06 19:00`, `2027-07-06T19:00`) is a local time in the time zone of the settings.
  This is how the versions before read it, too.
- **Dates** (`birth_date`, `due_on`, `date` of a booking …) are `YYYY-MM-DD` without a time zone.
- Summer time: a local time in the hour skipped in spring counts as the time after it (02:30 → 03:30+02:00), one in the
  hour that happens twice in autumn as the second one (+01:00). Send an offset to be exact.

```
 timezone Europe/Vienna    request                         stored (UTC)          answer
                           "2027-07-06 19:00"         →    2027-07-06 17:00  →   "2027-07-06T19:00:00+02:00"
                           "2027-07-06T17:00:00Z"     →    2027-07-06 17:00  →   "2027-07-06T19:00:00+02:00"
 timezone changed to Europe/London                         2027-07-06 17:00  →   "2027-07-06T18:00:00+01:00"
```

### Ids and names

Membership types, roles, forms, mail templates, automations and the instalments of a payment plan have a **name**
that is unique per type (instalments: per event), and are referred to by their **database id**. Every list returns
`id` and `name` (instalments: `id` and `label`).

- Where such a record is addressed – in the path (`/membership-types/{type}`, `/forms/{form}`,
  `/mail-templates/{template}`, `/automations/{automation}`) or in a field (`type` of a membership, `role`,
  `template` of a mailing, `registration_form`, `membership_type`, the mail templates, the form and `approver_roles`
  of an automation) – send the **id** or the **exact name**. Upper and lower case and spaces at the start and end do
  not matter. A number is taken as an id; only when no record has that id, as a name (use the id for a name such as
  `2027`).
- A name that several records have is refused with `422` and the message that the name is not unique; use the id
  then. Nothing found: `404` in
  the path, `422` in a field.
- The internal keys of these records are no reference and no part of any answer, except in the files of form definitions (see
  below) and of `kasmin:config:export`, which go from one installation to another, where ids differ.
- Creating or renaming a record with a name that is taken is refused (`422`), as in the admin interface.
- Fields of a form keep their key: the answers of a person (`values`) and the placeholders of mail templates refer
  to it. It is made from the label when the field is added and does not change when the label changes. `GET /forms`
  lists the fields with `id`, `key` and `label`; `values` may name a field by its key or its id.

```
curl -H "Authorization: Bearer kas_…" https://your-kasmin.example/api/v1/events
```

**Dangerous actions need a human** (X05): starting an automation via the API (invoice runs, mailings …) creates an
approval request unless the token has `approvals:decide`.

### People

Scopes `people:read` / `people:write`.

- `GET|POST /people`, `GET|PATCH /people/{id}` – search (`search`, `group`, `updated_since`), read, create (the
  fields of one import row, recorded as an import that can be rolled back) and change name, date of birth, gender
  and address (`street`, `postal_code`, `city`, `country`: a valid ISO 3166-1 code, e.g. `AT`, otherwise `422`). `GET /people/{id}` shows
  `address` and `legal_guardian` (id and name of the legal guardian, who also pays; `null` without one).
  `POST /people` also takes the `country` and custom fields as `fields` – an object of field id or exact name => value, checked
  as by `PATCH /people/{id}/fields` (scope of the area of the field; nothing is created when one is wrong). Example:
`{"first_name": "Kim", "last_name": "Ash", "country": "AT", "fields": {"Member since": "2027-03-01"}}`. A
  `membership_type` creates the membership as an import does, **without a joining fee** (as for members who joined before); for a
  new member who owes the fee create the person first and then the membership with `POST /people/{id}/memberships`.
- Contact data: every person has **one e-mail address and one mobile number** – `email`, `mobile` in `POST /people`
  and `PATCH /people/{id}` (`null` removes it), shown by `GET /people/{id}` with `email_confirmed` and the `notes`
  (also `PATCH`). The address is the login of this one person ([Login](login.md#who-may-log-in)): the address of another
  person answers `422`; a **confirmed** address is changed by the person in the portal (`422` here; administrators replace it
  in the admin interface while the login is locked); a token never gives a person with a role for the admin interface (also
  one that begins later) a new address (`403`). Details: [Contact data and
  country](../operations/contact-details.md).
- Login of a person ([Login](login.md#login-status)): `GET /people/{id}/login` (`people:read`) – `may_log_in`, `refusal`
  (`locked`, `no_address` or `too_young`; an anonymised person answers `404`), `addresses` (`address`, `confirmed`), `last_login_at`, `second_factor`,
  `locked` (`at`, `reason`, `by`, or `null`; the reason not for a token for AI assistants), `early_login_allowed_at` and `minimum_age`. `POST /people/{id}/login/early`
  (`people:write`, `allowed` `true` or `false`) lets a child log in before the minimum age of the settings or withdraws it (the
  child is logged out everywhere); `422` if the person has reached the minimum age. The emergency lock needs the own scope
  `logins:write`: `POST /people/{id}/login/lock` (`reason`, required, at most 500 characters) ends at once all sessions, links in
  mails, login codes, approval links and API tokens of the person; `POST /people/{id}/login/unlock` (optional `note`) lifts it.
  The own login and the last administrator who can log in are refused (`403`), a second lock or an unlock without lock answers
  `422`. All four answer with the login as `GET /people/{id}/login` shows it.
- The legal guardian (exactly one per child, who registers, pays and sees the child in the portal – see
  [Children and their legal guardian](families.md)): `GET /people/{id}/guardians` – `data` is the legal guardian (`id`,
  `name`, `since`: the day it runs from after a change, otherwise `null`) or `null`. `POST /people/{id}/guardians`
  (`guardian` = id of the person) sets it for a person that has none (`201`; `200` if it is that one already).
  `PUT /people/{id}/guardian` (`guardian` = id of the new legal guardian) **changes** it – only the administration
  does that: the old guardianship ends yesterday, the new one runs from today, the next invoices of the child go to
  the new one, issued invoices stay; in the audit log as *guardian.changed*. `DELETE /people/{id}/guardians/{guardian
  id}` ends the guardianship today. `POST` and `PUT` answer `422` with the message where the admin interface refuses:
  a second legal guardian (`POST` while the person has one), a person who has reached *Guardianship ends at age*, the
  person itself or its own child – and always while *Use children and legal guardians* is off.
- Emergency contacts – health data like the list *Emergency contacts* of an event, so they also need `health:read` /
  `health:write`: `GET /people/{id}/emergency-contacts` – `all` as on the safety sheet (the legal guardian first,
  then the further contacts of the person and of its legal guardian) and `own`, the further contacts the person
  entered. `PUT /people/{id}/emergency-contacts` with `contacts` (each with `name` and `phone`, optionally
  `relation`, `email` and `note`; `[]` removes them) replaces the own ones; they apply to the person and to its
  children. The other legal guardian of a child is entered here, at the child. More than 10, a contact without `name`
  or `phone` or an `email` that is no e-mail address answers `422`.
- Memberships of a person: `GET|POST /people/{id}/memberships` (`type` = id or name of a membership type, `starts_on`,
  `ends_on`, `joining_fee`, `joining_fee_installments`; the answer has `status` `running`, `future` or `ended`),
  `PATCH /people/{id}/memberships/{number}` with `ends_on` ends a membership (`null` lets it run again), `starts_on`
  corrects the first day (`ends_on` may be the day before `starts_on` at the earliest – the membership never came into
effect), `DELETE /people/{id}/memberships/{number}` deletes one entered by mistake. A person has at most
  one membership on any day: `POST` with a membership of another type running on `starts_on` ends it the day before (change of
  the type, listed in the answer); the same type again, a membership that begins on or after `starts_on`, or a `PATCH` that
  would overlap another membership answers 422 (field `type`). `POST /memberships/end` (`people`, `ends_on`, optional `type`) ends the memberships of
  several people on a day. See [Memberships](memberships.md).
- Membership types: `GET|POST /membership-types`, `PATCH /membership-types/{type}` (`{type}` = id or name; `name`,
  unique, `validity` – the field *Duration* – `year` = open-ended or `event` = for the duration of an event (see
  [Membership for the duration of an event](event-memberships.md)), `pays_fee` – the switch *Membership fee* –, `fee`,
  `revenue_account` and `cost_center`: what the fee is booked on in the accounting, the id or the exact name.
  `revenue_account` is **required**: a type created without it gets *Membership fees*, `null` or an
  empty value answers 422; `null` empties `cost_center`; `joining_fee`, `joining_fee_installments`, `first_year` =
  `full`, `cutoff`, `monthly` or `none`, `first_year_from` = `MM-DD`, `first_year_percent`; `fee_interval` =
  `month`, `quarter`, `half_year` or `year`, `fee_run` = `manual` (only `year`), `start` or `before` with `fee_run_days` (1–365),
  `fee_due_days` and `joining_fee_due_days` (0–365, `null` = the setting of the invoices); a shorter interval without `fee_run` is
  invoiced on the first day of the period, `manual` with it answers 422; `nonpayment_end_days` = days after the last
  reminder until an unpaid fee ends the membership, 1–365, `null` or `0` = off; `first_period` = `months` or `full`
  – joining in the middle of a shorter period –, `fee_approval` – the invoices Kasmin makes by itself wait for the approvers). See [Memberships](memberships.md#the-fee-interval)
  and [Ending on non-payment](memberships.md#ending-on-non-payment).
- Newsletter of a person: `GET|PUT /people/{id}/newsletter` (`subscribed`), see [Newsletter](newsletter.md).
- Custom fields ([Custom fields](person-fields.md)): `GET /person-fields` lists the fields with their settings, the
  scopes their values need and the placeholder for mails; `POST /person-fields`, `PATCH /person-fields/{field}` and
  `DELETE /person-fields/{field}` (`{field}` = id or name; deleting a field with values needs `"confirm": true`) need
  `settings:write`. The values of a person: `GET /people/{id}/fields` (also part of `GET /people/{id}` as `fields`) and
  `PATCH /people/{id}/fields` with `{"values": {"Member number": "M-0042", "Duties": ["Kitchen"], "Passport until":
  "2029-05-31"}}` – all are checked first, nothing is stored when one is wrong; `null` empties a field that is not
  required. A choice is named by its id or its label ([Choices](#choices)). A field whose area is not *People* needs its scope as well (*Health data* → `health:read` / `health:write`,
  *Finance* → `finance:…`). `POST /person-fields/{field}/numbers` (`people:write`) gives out the next automatic
  numbers to `people` (ids) or to everybody without one; for a date that comes with the membership it fills in the empty ones. `GET /people` filters with `field` (id or name) and
  `field_value` (for a choice its label or id, also of one that is no longer offered), or `field_from` / `field_to` for numbers and dates, e.g. `?field=First aid until&field_to=2027-06-30`;
  with `age_from`, `age_to` and `age_on` (default today); and with `events_min`, `events_max`, `events_series` (id) and
  `events_kind` (`participant`, `team`) by the number of past events – the answer then has `past_events`;
  and with `newsletter` (`subscribed`, `not`, or `only` for people who get [nothing but the newsletter](newsletter.md#people-who-only-get-the-newsletter)).
  `portal` (`hidden` – the default –, `visible`, `editable`) says whether the person sees and changes the field in the
  portal; an automatic number is never `editable` (it becomes `visible`). `auto_assign` of an automatic number is `new`,
  `year_membership` (the default; *with the first open-ended membership*), `any_membership` or `manual`; for a date `year_membership` or
  `any_membership` fills in the first day of the first such membership while it is empty (default `manual`). `applies_to` (`all`, `groups`) with `groups` (ids or names) makes a
  field one for the members of some groups only: `PATCH /people/{id}/fields` refuses a value for anybody else with 422 (emptying is allowed), and
  `GET /people/{id}/fields` gives such a field with `"applies": false` and `value: null`. `section` (id or name) puts a
  field under a heading; the sections: `GET /person-field-sections` (`people:read`), `POST /person-field-sections`,
  `PATCH|DELETE /person-field-sections/{section}` (`settings:write`; `name`, `sort`). The fixed fields: `GET /person-core-fields`
  (`people:read`), `PATCH /person-core-fields/{key}` (`settings:write`; `name`, `sort`, `section`, `shown_in_admin`, `portal`
  visible/hidden, `required`; [rules](../operations/fixed-person-fields.md#the-rules)); `PATCH /people/{id}` refuses to empty a
  required fixed field (`422`).
- Duplicates: `GET /duplicates` lists the pairs that are probably the same person with the reason.
  `POST /duplicates/merge` (`keep`, `duplicate`, and `fields` such as `{"birth_date": "duplicate"}` for the values
  that should come from the duplicate) moves everything to the person to keep and deletes the duplicate – this
  cannot be undone. It is refused when the merge would give somebody more rights or both have an invoiced
  registration for the same event. The person to keep takes the IBAN for payouts of the duplicate when it has none: a token for
  AI assistants needs `approvals:decide` for such a merge. `POST /duplicates/dismiss` (`first`, `second`) marks two
  people as different.
- Forms: `GET /forms`, `GET /people/{id}/forms`, `GET|PATCH /people/{id}/forms/{form}` (`{form}` = id or name).
  Confidential values need `health:read` / `health:write`. `GET|PUT /forms/{form}/definition` reads and replaces
  the definition of a form (`settings:write` to replace); `PUT` with a name that no form has creates a new form. The
  definition holds the internal keys of the form and of its fields, and the ids of the [choices](#choices). With `?ids=0` it
  is the same file as *Export* in the admin interface: without ids, so that it fits another installation. A field without
  `key` is a new field. The eleven types of a field: `text` (with `options.multiline` several lines), `choice` (with
  `options.multiple` several), `number`, `date`, `year_since_birth`, `phone`, `email`, `repeater`, `person`, `consent`,
  `person_field`. Another type is refused with `422`. The columns of a `repeater` (`options.fields`) are a list of labels or, as they
  are read, `{"key": "label"}`. A person form has `applies_to`
  (`all`, `children` – people with a running legal guardian –, `adults`, `groups` – with `groups`, the names of the
  groups, which must exist in the installation); a question of an event can be of the type
  `person_field` with `options.person_field` = the internal key of a custom field (`GET /person-fields`): saving it
  needs the right to change that field, and automatic numbers cannot be asked.

Example: `POST /people/{id}/memberships` with `{"type": "Regular member (team, board)", "starts_on": "2027-01-01"}`
(or the `id` from `GET /membership-types`).

#### Choices

The same holds for forms and custom fields. Stored is the **id** of the choice taken, shown are id and label.

| | Reading | Writing |
|---|---|---|
| one choice | `{"option": 12, "label": "Vegan"}` | `12`, `"Vegan"` or `{"option": 12}` |
| with a text | `{"option": 15, "label": "Yes, namely:", "text": "nuts"}` | `{"option": 15, "text": "nuts"}` or `{"option": "Yes, namely:", "text": "nuts"}` |
| several (`multiple`) | a list of them | a list of them |
| year since birth | `{"year": 2019}` or a choice | `2019`, `"2019"`, `{"year": 2019}` or a choice (a number is always a year here) |
| no answer | not in `values` | `null` |

- A **number** is the id, a **text** the exact label (upper and lower case do not count). Only when no choice has this label, a text
  of digits is taken as an id: so for shoe sizes send `"42"` rather than `42`.
- What was read may be sent back unchanged; `label` is ignored then.
- A choice that is **no longer offered** (`"active": false`) is only accepted for the person who has it already. Otherwise `422`.
- Messages name the question and its choices, never the value that was sent.

The choices of a field are in `choices` (`GET /forms`, `GET /forms/{form}/definition`, `GET /person-fields`). To change them, always
send the **whole list in its order**, each as a text or as an object:

```json
{"choices": [
   {"id": 31, "label": "None", "means_none": true},
   {"id": 32, "label": "Yes, that is:", "with_text": true},
   "Do not know"]}
```

| Entry | What happens |
|---|---|
| with an `id` | that choice; another label renames it and changes no answer |
| without an `id` | the choice with this label, also one that is no longer offered – else a new one |
| not in the list | is deleted; when there are answers, it is only no longer offered |
| an `id` of another field | `422` – never is a choice taken that happens to have this id |

Without `choices` they stay as they are.

### Roles

Reading with `people:read`, changing with the own scope `roles:write`.

- `GET /roles` – all roles; `admin` says whether the role may use the admin interface, `own_events_only` whether it counts for
  the own events only, `create_own_events` whether it may create own events (V14).
- `GET /people/{id}/roles` – the roles of a person with their period.
- `POST /people/{id}/roles` (`role` = id or name, `event` only for roles that count for the own events, `starts_on`,
  `ends_on`) and `DELETE /people/{id}/roles/{number}`.
- **A token can never give or take the role `administrator`** (403). In the admin interface only administrators
  may change roles; a token is not a person, so this role stays with a person there. The last administrator
  cannot be removed anywhere.
- A person who gets a role for the admin interface logs in with its e-mail address (every address is a login address).
  Give `roles:write` only to tokens a person controls.
- Roles of groups kept by hand ([Roles through groups](roles.md#roles-through-groups)): `GET /groups/{number}/roles`,
  `POST /groups/{number}/roles` (`role`, `event`), `DELETE /groups/{number}/roles/{assignment}` – with `roles:write`, a token for AI assistants also
  `approvals:decide`; the role administrator is refused (403), groups by rules or with a waitlist answer 422.
  `GET /people/{id}/roles` lists the roles through groups in `via_groups`.

### Events and participants

Scopes `events:read` / `events:write`.

- `GET|POST /events`, `GET|PATCH /events/{id}` with the fields of the event form: basic data (title, dates,
  status – also `cancelled` –, `series_id`, `organiser` = the id of a person or `null`, registration window, place, contact,
  `bus_seats`, `membership_fee`) and `roles` (`id`, `name`, `kind`, `capacity`, `reserve_places`,
  `waitlist_first`, `min_age`, `max_age`, `price`, `member_discount`, `member_discount_percent`, `event_membership_type`, `registration_form` = id
  or name of a form with questions …; see [Participant roles](participant-roles.md#rest-api-and-mcp)). Everywhere else a role
  is its id or exact name within the event. The member discount is an amount or a percentage: the one sent replaces the
  other (e.g. `member_discount: 5` to a role with 10 % gives 5.00 and 0 %), `null` empties it.
  A bus is booked once it has `bus_seats` (`null`: none). The answer then has `bus` with `seats`, `riders`, `free`, `over` and
  `not_on_bus`. Without `registration_closes_at` the registration closes at the start and moves with it; an end after the start is
  saved, and the answer has a text in `warnings` (else an empty list). The image is set in the admin interface.
- Prices and payment plan, in the same requests: `sibling_mode` (`none`, `staggered`, `all`), `sibling_amount`, `sibling_cap_position`, `sibling_min_children`,
  `cancellation_fee`, `cancellation_text`, `reminder_days_before` (list of days), `prices` (prices by
  age or date: `role`, `min_age`, `max_age`, `from_date`, `until_date`, `price` – the list replaces the stored
  one) and `installments` (`id`, `label` = the name, unique within the event, `kind` = `fixed`, `rest` or `member`,
  `amount`, `due_date`, `due_days`, `membership_type` = id or name, `refundable`, `refund_until_days`,
  `confirms_place`, `paid_add_group`, `paid_remove_group`, `discounts_apply`, `revenue_account`, `cost_center`). Instalments go like roles: an entry
  with the `id` of an instalment changes it, an entry without `id` changes the instalment with the same name or
  creates a new one, and the instalments that are not listed are removed. As in the event form, prices can be changed while invoices exist: invoices
  that are issued stay as they are. An instalment that already has invoices cannot
  be removed (422). `currency` is the [currency](invoices.md#the-currency) of the installation; an event has none of its own.
- Accounting: `revenue_account` / `cost_center` of an instalment say what its invoices are booked on (see
  [Invoices – Bookings](invoices.md)). Send the id or the exact name; `null` empties the field. The answer has the name and
  the id (`cost_center_id`, `revenue_account_id`). An unknown name is refused (422). The event itself books on the cost
  centre of its **series**: `cost_center` of an event is only in the answer (sending it is refused, 422).
- Documents: `GET /events/{id}/documents`; `POST /events/{id}/documents` as `multipart/form-data` with `title`,
  `visibility` (`participants` or `public`) and `file` (PDF, JPEG or PNG, at most 10 MB, as in the form);
  `GET /event-documents/{number}/download` (`events:read`); `DELETE /event-documents/{number}`.
- Event templates: `GET /event-templates`; `POST /event-templates` with `event` and `title` saves an event as a
  template (or send the fields of an event to create one from scratch); `PATCH /event-templates/{id}`,
  `DELETE /event-templates/{id}`. `POST /events` with `template` (or `copy_of` = an event), `title` and
  `starts_at` creates an event as a copy with everything that is configured and all dates moved, as
  *From a template* and *Copy* do; invoices and bookings are not copied, people only with `take_over`
  ([below](#taking-participants-along)).
- Event series: `GET|POST /event-series` (`name`, `cost_center` = id or exact name of the cost centre its events are
  booked on), `PATCH /event-series/{number}`. While the accounting and cost centres are used, `POST` without `cost_center`
  creates a cost centre with the name of the series (or takes the one with that name); `null` is refused. A series that gets
  another cost centre with `PATCH` (also from one cost centre to another): its booking lines with an
  event in open periods move from the cost centre it booked on (its own, or the standard one) onto the new one – with lines to move only with `confirm` `true`, otherwise `422` with the preview `moved` (`lines`, `income`, `expense`,
  `deferred`); the answer names `moved` (`bookings`, `lines`) ([Accounting](accounting.md#a-series-that-gets-a-cost-centre-later)).
  Deleting: `GET /event-series/{number}/deletion` shows what happens – `events`, `from` and `to` (the cost centres), `lines`,
  `income`, `expense`, `deferred` – and `DELETE /event-series/{number}` deletes; both take `into` = the id of another series its
  events go into (default none: they book on the standard cost centre). The booking lines of its events in open periods are moved
  onto that cost centre (bookings of the kind `cost_center_move`), closed periods stay
  ([Accounting → Deleting a series](accounting.md#deleting-a-series)). MCP `preview_event_series_deletion`, `delete_event_series`.
- `POST /events/{id}/cancel` cancels an event: Kasmin holds its deferred deposits; `deposits_into_result` = `"all"` or a list
  of `{real_account, cost_center}` (ids or objects of a line of `GET /accounting/deferrals`, which can be sent as it is) books those into the result
  now, with `reason` and `date` (needs `finance:write` and `approvals:decide` as well, 403 without); one step – a deposit that cannot be booked leaves the event as it
  was. `confirm: true` is required (422 without, the message names the
  consequences), the people registered get the message *Event cancelled* unless `notify` is `false`, and `dry_run: true`
  answers with `registrations`, `mails`, `letters` and `open_invoices` without changing anything. The answer has `event`,
  `deposits_held`, `booking`, `mails_queued` and `letters_queued`. `cancel_registrations: true` also cancels
  the registrations still in the event and the open invoices with a credit note (with open invoices `finance:write` as well, 403
  without); the answer names `registrations_cancelled` and `invoices_cancelled`. MCP `cancel_event`. See [Calendar → Cancel an event](calendar.md#cancelling-an-event).
- `POST /events/{id}/reinstate`: a cancelled event **takes place after all** – the action *Take place after
  all* of the admin interface. `status` = the status it gets (`draft`, `announced`, `open`, `closed`, `running`, `finished`,
  `archived`; default `announced`; `cancelled` or an unknown status: 422). Its deposits are no longer held, the reminders of its
  open invoices and the waitlist go on; registrations and invoices cancelled with the event stay cancelled, and **no mail** goes
  out. The answer is the event; the audit log records *event.reinstated*. 422 when the event is not cancelled.
  `PATCH /events/{id}` refuses another status for a cancelled event (422). MCP `reinstate_event`.
- `GET /events/{id}/participations` (`status`, `role`), `POST /events/{id}/registrations` (`person`, `role`).
- `PATCH /participations/{number}` changes `status` or `bus` (`true` or `false`: has a seat on the bus; `422` without a booked bus), or records a consent to the membership for the duration given later (`membership_consent: true`, RL8; 422 without such a membership or with a consent). With `status` `cancelled` an
  optional `reason` is stored; the family is told, the place goes to the waitlist and draft invoices are
  recalculated. A participation that is cancelled, declined, attended or a no-show cannot be cancelled. On the waitlist:
  `priority` `true` with `priority_reason` puts the person first, `skip_reason` leaves it out of the offers (`null`: no longer). The
  answer has `priority` and `skipped`; the reasons are shown in the admin interface only. A reduced place: `price` with
  `price_reason` sets the price of this place by hand (0 = free, `null` = the normal price again); it also needs `finance:write`. Draft
  invoices are recalculated, issued ones stay. The answer has it in `reduced_price` (with `finance:read`). MCP: `set_reduced_place`.
- Offer places ([details](events.md#offering-places)): `POST /events/{id}/offers` with `people` (ids, at most 200), `role`, `until`
  (date) and `reason` (required, only for the team). Each person gets an offer and a mail of its own. The answer has `offers` (how many
  were made), `free` and `waiting` (before), and for every person in `people` the `result` `offered` (with `mail` and
  `participation`) or `skipped` with the `reason`: `already`, `offered`, `declined`, `age`, `anonymised`, `no_place`. `dry_run: true`
  changes nothing and shows the same (`would_offer`). More offers than free places: `422` unless `more_than_free` is `true`.
- Reserve places: `POST /participations/{number}/reserve-place` (`reason` required) gives a free reserve place to
  somebody on the waitlist; `POST /events/{id}/reserve-places/release` (`role`, `count`, `reason`) gives reserve
  places that are not needed to the waitlist.
- `GET /events/{id}/schedule` – the dates of the event, the automations planned before and after it and their runs.
- Organiser (V14): `GET /events?organiser={person}` and `?series={number}` filter the list; the answer has `organiser`
  (`id`, `name`) and `recurrence` (`id`, `day`). A token acts for an administrator and may enter any person; the rules of
  the right *May create own events* are checked when the event is saved ([details](calendar.md#the-organiser-of-an-event)).
- Recurring dates (V14, [details](calendar.md#rest-api-and-mcp)): `GET|POST /recurrences` (`event`, `frequency`, `interval`,
  `weekdays`, `monthly_by`, `month_day`, `week_of_month`, `weekday`, `until` or `count`, `dry_run`),
  `GET|PATCH|DELETE /recurrences/{number}` (`PATCH`: `from` and the rule – answers `added`, `removed`, `kept`; `DELETE`: single
  events again), `POST /recurrences/{number}/apply` (`event`, `scope` = `following` or `all`, `fields`, `configuration`,
  `dry_run`).
- Calendars (V14, [details](calendar.md#calendar-feeds)): `GET /calendar` – the addresses of the public feed and of the list of
  dates, in all and per series; `GET /people/{id}/calendar-link` (`people:read`) – whether the person has a personal feed and
  when it was last used; `DELETE /people/{id}/calendar-link` (`people:write`) ends it. The secret address is never shown and
  only made by the person in the portal.

- `POST /events/{id}/registrations` also takes `membership_consent` (a consent to the membership for the duration given
  elsewhere, see [Membership for the duration of an event](event-memberships.md)).

Example: `POST /events/{id}/offers` with `{"people": ["01JA…", "01JB…"], "role": "Junior counsellor", "until": "2027-01-15", "reason":
"Board 12.12."}` → `201 {"data": {"offers": 1, "free": 4, "waiting": 0, "people": [{"person": "01JA…", "name": "Kim Ash", "result":
"offered", "reason": null, "mail": true, …}, {"person": "01JB…", "name": "Lou Ash", "result": "skipped", "reason": "age"}]}}`.

### Taking participants along

`POST /events` with `copy_of` takes the participants along if you want it, by the same rules as the second step of *Copy*
([Templates and copies](event-planning.md#taking-participants-along)):

| Field | Meaning |
|---|---|
| `take_over` | roles of the copied event (id or exact name): everybody in them whose age fits on the new date |
| `take_over_also` | ids of people in these roles who come along although they are too old or too young or have no date of birth |
| `take_over_not` | ids of people in these roles who do not come along |
| `send_confirmation` | `true`: everybody gets the confirmation of the registration (default `false`: nobody is told) |
| `dry_run` | `true`: only say what would become of everybody; nothing is created |

```http
POST /api/v1/events
{"copy_of": "01J…", "title": "Holiday camp 2028", "starts_at": "2028-07-30", "take_over": ["Child"], "take_over_not": ["01K…"], "dry_run": true}
```

```json
{"data": {"dry_run": true, "take_over": [{"role": "Child", "places": 40, "people": [
  {"person": "01H…", "name": "Kim Example", "age": 11, "was": "attended", "registered_at": "2027-01-10T09:00:00+00:00", "result": "place", "reason": null},
  {"person": "01G…", "name": "Robin Example", "age": 14, "was": "attended", "registered_at": "2027-01-11T09:00:00+00:00", "result": "left_out", "reason": "too_old"}]}]}}
```

`result` is `place`, `waitlist` or `left_out`; `reason` says why somebody does not come along or what does not fit: `too_old`, `too_young`, `no_birth_date`,
`no_guardian` (a child without a legal guardian), `deletion` (asked for the deletion of the data), `anonymised`, `not_chosen`. Without `dry_run` the request
answers with the new event (201), next to it `take_over` in the same form and `mails_queued`. Somebody who is not in these roles or can never come along is
refused (422), not passed over; so is `dry_run` without `copy_of` and `take_over`. It needs `events:read` as well as `events:write`, because the answer names
people. MCP: the same fields in `create_event`.

### Groups, rooms and duties of an event

Scopes `events:read` / `events:write`.

- `GET /events/{id}/divisions` – the divisions with their units, the people in each unit, who is not placed yet
  (`not_placed`) and what to check by hand (`warnings`).
- `POST /events/{id}/divisions` with `kind` (`groups`, `rooms`, `duty`), `name`, `units` (how many), `capacity`
  (per unit) and `options` (`roles`, `balance_age`, `balance_gender`, `separate_gender`, `siblings` = `apart`,
  `together` or `any`; the defaults depend on the kind). `DELETE /divisions/{number}` removes a division.
- `POST /divisions/{number}/propose` places everybody who has no unit yet; with `restart` `true` everybody is placed
  again.
- `PUT /divisions/{number}/members/{participation}` with `unit` (number, or `null` to take the person out).
- `POST /divisions/{number}/units` adds a unit, `PATCH /units/{number}` changes `name`, `note` and `capacity`,
  `DELETE /units/{number}` removes a unit that has nobody in it.

### Lists of an event

- `GET /events/{id}/lists` – the lists the token may read, with `key`, `title`, `own` and `confidential`: the built-in ones, and the
  [own lists](lists.md#own-lists) of the organisation with their id as key.
- `GET /events/{id}/lists/{key}` (`role` optional: the id or exact name of a role of the event) – `headers` and `rows` as in the tab *Lists*;
  an own list also by its exact name. `events:read` is enough for `participants`, `attendance`, `figures`, `contacts`, `bus`, `not_on_bus`, `groups`,
  `birthdays`, `answers`, `missing` and `event_members`, and for own lists that are not confidential. A list without a basis in the event is
  not offered and answers `404` with the reason, e.g. the bus list without a booked bus. `marks` names the cells that changed since the last
  event; `notes` says how many people have not answered yet, and how many are not on the list because nothing of it is asked of them; `empty` says
  why there are no rows. *Still missing* in a cell means that there is no answer yet, never that there is nothing to report.
- `fields` (ids or names of custom fields, `fields=Size,Rank` or `fields[]=…`) adds them as columns of `participants`.
  Each needs the scope of its area as well (*People* → `people:read`, *Health data* → `health:read` …): `403` otherwise,
  `422` for an unknown field or another list.
- `emergency`, `changes` and confidential own lists, e.g. *Kitchen*, need `health:read` in addition, and every read is recorded in the audit log
  (`list.viewed`), as in the admin interface.
- The attendance list (`attendance`, V12, [details](lists.md#attendance-list-to-sign)) takes `columns` (the keys are in
  `columns` of the answer), `groups` and `members` (with `people:read`, else 403) and `blank`; its parts are in `sections`.
- **Own lists** – how they are made up: `GET /own-lists` (`events:read`) gives them with their columns, and with `settings:write` or `people:read`
  also, in `columns`, everything that can be chosen as one, with its key: `first_name`, `phone`, `role` …, `field:<id>` for a custom field, `question:<form>:<key>` for a question of a form.
  `POST /own-lists`, `PATCH|DELETE /own-lists/{id}` (`settings:write`): `name`, `columns` (always the whole list, in its order), `kind` (`all`,
  `participant`, `team`), `only_filled`, `confidential`. With a confidential column a list is confidential in any case (`confidential_because`
  names it): then it needs `health:read` with the switch *Health data* of the token, and every read is logged. Answers of a form with
  health data come onto a list that is not confidential only with a token that has `health:read`. MCP: `list_own_lists`, `create_own_list`,
  `update_own_list`, `delete_own_list`.
- `GET /events/{id}/lists/{key}/export?format=pdf` (or `xlsx`, `csv`) – the list as a file, with the same choices (also `role`
  as id or name); logged as `list.exported`.
- `GET /events/{id}/folder` (`events:read` and `health:read`) – the event folder as PDF, one page per
  participant; `?person=<id>` only that participant's page. Logged as `event_folder.exported`. At once only up to
  30 participants (one block); for more `422` with `"error": "too_large"`, `"participants"` and `"limit": 30` – such a camp is
  made in the background (below). The page of one participant always comes at once.
- **Event folder in the background** (`events:read` and `health:read`, [how it works](lists.md#up-to-30-children-at-once-more-in-the-background)):
  - `POST /events/{id}/folder/jobs` – starts the event folder of the whole event (any size) or gives the one that is being
    made for the event. Works within the time limit of the request: `201` when the file is done, `202` with `"status":
    "running"` otherwise; `422` when nobody takes part.
  - `GET /event-folder/jobs/{number}` – how far it is: `status` (`running`, `done`, `failed`, `expired`), `block` of `blocks`,
    `people` (participants when it started), `children` (pages made), `without_sheet`, `pages`, `size`, `error`,
    `expires_at`, `file_available`. Counts only – no names, no health data.
  - `POST /event-folder/jobs/{number}/continue` – makes the next blocks within the time limit of the request (`202` while it
    is still running, `200` when done); the cron job goes on by itself as well. Every block uses the rights of the token or
    person that started it.
  - `GET /event-folder/jobs/{number}/download` – the file (`409` while it is being made or when it failed, `410` after it was
    deleted – 24 hours after it was finished). Every download is logged as `event_folder.exported`.
  - Example: `POST /events/ev_7Kq2/folder/jobs` → `202 {"data": {"id": 17, "kind": "event_folder", "status": "running",
    "block": 7, "blocks": 10, "people": 300, "children": 180, …}}`; `POST /event-folder/jobs/17/continue` → `200 {"data":
    {"status": "done", "pages": 300, "file_available": true, …}}`; `GET /event-folder/jobs/17/download` → the PDF.
- **MCP:** `start_event_folder_job`, `get_event_folder_job` and `continue_event_folder_job` pass these calls through (also only with
  `health:read`, the switch *Health data* and the AI processing of all data). The PDF itself
  comes over MCP as well, with the same rights: `download_event_folder` (at once) and `download_event_folder_job` (from
  the background), see [Files over MCP](#files-over-mcp). The health data in it then go to the provider of the
  assistant.

### Groups

Scopes `people:read` / `people:write`: `GET|POST /groups`, `GET|PATCH|DELETE /groups/{number}`,
`POST /groups/{number}/members` (`person`), `DELETE /groups/{number}/members/{person}`. `parent` (id or exact name) makes a group a
[subgroup](groups.md) of another one, `null` a group of its own; the answer has its id and the `path` (*Team › Kitchen*). A circle
answers `422`. A group shows its `roles`; the members of a
group with roles are changed only with a token of an administrator that also has `roles:write` (a token for AI assistants also `approvals:decide`),
otherwise 403 – the same holds for deleting such a group. Members of groups with rules follow every change at once (also
through the API), see [Groups](groups.md#when-groups-with-rules-are-recalculated).

`DELETE /groups/{number}` (MCP: `delete_group`): a group that custom fields or person forms are only for answers
**409** with these fields and forms and nothing is deleted; `last: true` means the group is their only one – they apply to
everybody afterwards. Sent again with `confirm=true`, the group is deleted, drops out of their settings, and the answer
(`200`) names them the same way ([Deleting a group](groups.md#deleting-a-group)):

```json
{"message": "The group is used by custom fields or forms …",
 "data": {"affected": {"fields": [{"id": 4, "name": "Hoodie size", "last": true},
                                  {"id": 7, "name": "Knife course", "last": false}],
                       "forms":  [{"id": 2, "name": "Event info sheet", "last": true}]},
          "documentation": "https://www.kasmin.org/docs/…/admin/groups/#deleting-a-group"}}
```

The **rules** of a group (`kind` `dynamic`) stand in `filter`, those of an own automation in `config.conditions`
([Rules](groups.md#rules)). A block has `match` (`all` = AND, the default, or `any` = OR) and `rules`; an entry of `rules` is a rule
or again a block, which can also have `not` – at most three levels and 50 rules. Over 17, and in the team or in the kitchen:

```json
{"match": "all", "rules": [
   {"field": "age", "min": 18},
   {"match": "any", "rules": [{"field": "role", "value": "Team"}, {"field": "group", "value": "Kitchen"}]}]}
```

| `field` | Values |
|---|---|
| `age` | `min`, `max` or both |
| `events` (number of past events) | `min`, `max` or both; `value` = the exact name of a participant role |
| `membership`, `role`, `group` | `value` = the id or the exact name; the answer shows the id |
| `newsletter` | `value` = `subscribed`, or `only` (gets [nothing but the newsletter](newsletter.md#people-who-only-get-the-newsletter)) |
| `person_field` (a [custom field](person-fields.md)) | `person_field` = its id or exact name; `op` = `filled`, `equals` or `contains` (with `field_value`; for a choice its id or label, the answer shows the id), or `range` (numbers and dates, with `from`, `to` or both; dates also as `today`, `today+30`, `today-7`) |

Every rule can have `not`. Whatever does not fit – an unknown key, a value of another field, a name that does not exist – is refused
with `422` and its place (`filter.rules.1.rules.0.value`). The token must see a custom field (`403` otherwise). Of a stored rule on a
field it may not see, the answer only has `{"field": "person_field", "hidden": true}`; leave the rules out of a change to keep them.

### Invoices, payments and refunds

Scopes `finance:read` / `finance:write`.

- `GET /invoices` (`status`, `event`), `GET /invoices/{number}`, `GET /invoices/{number}/pdf`. `installment` is the
  id of the instalment of the payment plan (`null` for single invoices and membership fees), `installment_name`
  what it is for. Every line has `revenue_account` and `cost_center` (name and `…_id`) – what a line of a single
  invoice is booked on; `null` for lines that are booked by the rules of events and membership fees. The lines of a
  credit note mirror its invoice: `amount`, `gross` and `discount` with the opposite sign.
- `POST /invoices` writes a **single invoice** as a draft, as *Single invoice* does: `payer` (public id of the person) –
  or instead `organisation` (id or exact name of an organisation of the [address book](organisations.md);
  exactly one of the two) – and `lines` (1 to 50) with `description`, `amount` and optionally `revenue_account` (id or exact name of an income
  account; default *Other income*) and `cost_center` (id or exact name; default the standard cost centre of the account,
  else the standard cost centre). The answer is the draft; issue it with `POST /invoices/{number}/issue`. MCP:
  `create_invoice`.
- `POST /invoices/{number}/issue` issues a draft (number, reference, due date) and sends it to the payer, as
  *Issue and send* does; with `send` `false` it is only issued. `POST /invoices/{number}/send` sends an issued
  invoice again. Only drafts can be issued, and drafts cannot be sent.
- `POST /invoices/{number}/cancel` with `reason` (**required**, printed on the credit note) cancels an issued
  invoice with a credit note. Payments of the invoice become a credit of its payer with a refund proposal. The
  answer is the credit note.
- `POST /invoices/{number}/payments` (`amount`, `paid_on`, `method`, `note`) records a payment.
- `GET /payments` (`match` = `auto`, `manual`, `suggested`, `unmatched`, `credit`, `refunded`, `other`). `unclear` `true`
  marks a payment that is not assigned yet: it is booked on the account *Unclear payments* until it is assigned.
  `POST /payments/{number}/assign` assigns a payment that is not assigned yet (or was booked on another account) to an
  open invoice (`invoice` = its number; without it the suggested invoice is confirmed); the accounting books it from
  *Unclear payments* to the receivables on the day of the assignment. What is paid too much becomes a credit with a
  refund proposal. `credit_of` is the id of the person a credit belongs to – the payer of the invoice.
- `POST /bank-statements` takes in the export of a bank account like *Import bank statement* in the admin interface:
  `multipart/form-data` with `file` (CSV or XLSX, at most 10 MB), or the text of a CSV file in `content`. `columns` (`date`, `amount`,
  `reference`, `name`, `iban`, each counted from 1), `skip_rows`, `delimiter` (`;`, `,` or `tab`) and `date_format` (`d.m.Y`, `Y-m-d`,
  `d/m/Y`, `m/d/Y`) say how the file is made; without them it counts as the last file of the interface. With several bank accounts,
  `account` (id, name or IBAN) is needed. The same file with other columns or another date format is refused (`422`): its payments would
  come in a second time. The answer counts the lines: `imported`, of them `matched` and `suggested`, `duplicates`
  (known already), `outgoing`, `outgoing_matched`, `ambiguous` (an amount like 0.125, not taken in) and `remaining` – not reached in time:
  send the same file again. MCP: `import_bank_statement` (CSV). **Bank data then goes to the provider of the assistant.**
- `POST /payments/{number}/book-elsewhere` books a payment that is no invoice payment – a donation, a grant, a transfer
  from an own account – on another account: `account` (id, exact name or account number; income, expense, liability,
  other asset or another own bank or cash account), `cost_center` (for income and expenses), `text` and `date` (default
  the day of the payment, or today when its period is closed; it needs an open period). The answer has
  `booked_elsewhere`. MCP: `book_payment_elsewhere`.
- `POST /payments/{number}/ignore` removes a payment that is no payment of this account – imported from the wrong
  statement, or money the bank sent back –, as *Ignore* in the admin interface, with the same right (`finance:write`): only
  a payment that is not assigned yet (`match` `unmatched` or `suggested`), not a part split off another one. Its booking on
  *Unclear payments* is booked back first (on its day while that period is open, else today; `422` when that day has no open
  period). Logged as `payment.ignored`. Importing the statement again brings it back. The answer has `id`, `amount`,
  `paid_on` and `ignored`. MCP: `ignore_payment`.
- `GET /refunds` (`status` = `proposed`, `done`, `declined`), `POST /refunds/{number}/done` with `date` (the day of
  the bank transfer, not in the future; marks money as paid out: needs `approvals:decide`), `POST /refunds/{number}/keep`
  when the payer keeps the credit.
  `credit_of` is the person the credit belongs to, as for payments.
- `GET /invoice-archive` (`search`, `status`) – the invoices of the system used before, read-only.
- Templates of invoices and letters ([Templates](templates.md#10-rest-api-and-mcp)): `GET /document-templates`
  lists them (id, name, kind, design, `used_for`, `standard`), `GET /document-templates/{id}` gives one with `page`,
  `blocks` and `problems` (what the editor notes), `GET /document-templates/{id}/preview` its PDF with sample data
  (`variant` = `open`, `paid`, `credit_note`) or with a real invoice (`invoice` = its id; logged as
  `invoice.pdf_downloaded`). Read only (`finance:read`); templates are changed in the editor. MCP: `list_document_templates`,
  `get_document_template`, `preview_document_template`.
- Interface only: splitting one payment over several invoices, and using a credit for another invoice.

Example: `POST /invoices/{number}/cancel` with `{"reason": "Camp cancelled"}`. A single invoice: `POST /invoices` with
`{"payer": "<public id>", "lines": [{"description": "Songbook", "amount": 15, "revenue_account": "Sales"},
{"description": "Replacement for a lost key", "amount": 20}]}`.

### Accounting

Scopes `finance:read` / `finance:write`; see [Accounting](accounting.md) for the terms and rules.

- Accounts, cost centres, funds and periods are named by their `id` or their exact `name` – accounts also by their
  account `number` – in the path and in the body; every list has both. A name that fits two records (a period name used
  twice, a name that is also the id of another record) answers `422`: use the id then. Amounts are decimals in the
  currency of the installation. What the admin interface refuses (a closed period, debit and credit not equal, an
  inactive cost centre …) answers `422` with the same `message`.
- **Chart of accounts:** `GET|POST /accounting/accounts` (filter `type`, `money` = `bank`, `cash` or `any`, `active`),
  `PATCH|DELETE /accounting/accounts/{id}` with `name`, `number`, `type`, `group`, `money`, `iban`, `default_cost_center`, `active`
  and `sort` (the place within its group: the chart is numbered again in steps of 10 afterwards). Every account is in a
`group` of its type (`{id, name}` in the answer); `group` (id, or exact name – with `type` where two types have a
  group of that name) puts it there and gives it the type of the group, a `type` that does not match the group answers `422`; a new
  account – and an account that changes its type – needs its `group`: without it the answer is `422`
  *The group is missing …* with `groups`, the list of the groups of the type (`{id, name}`) to choose from. The list has the balance today; bank and cash accounts also the
  funds on them and the difference, as in the box *Bank and cash accounts* of the page of the payments. System accounts keep their
  type, and so does an account with bookings or one that a membership type, an instalment, a budget, an open
  document, a statement line not matched yet or a SEPA file names (`type_locked`); only own accounts without bookings can be deleted (switch the others off with `active`
  `false`).
- **Groups of the chart:** `GET /accounting/account-groups` (filter `type`; with `period` – id or name – also the
  `balance` of every account and the `total` of every group for that period, as the overview of the chart shows them),
  `POST /accounting/account-groups` (`type`, `name` unique within the type, `sort`), `PATCH /accounting/account-groups/{id}`
  (`name`, `sort` = its place among the groups of the type, `accounts` = all accounts of the group in their new order – an
  account of another group of the same type moves into it, one of another type answers `422`; the type never changes),
  `DELETE /accounting/account-groups/{id}` (only an empty group that is not the last of its type, else `422`).
- **Opening balance sheet:** `GET /accounting/opening-balance`: `start`, `editable` (the first period is open), the
  `lines` (`key`, `side` = `assets` or `liabilities`, `label`, `account`, `fund`, `amount`, `automatic` = an open item from the
  documents, read only) and `assets`, `liabilities`, `difference`, `general_fund`. `PUT /accounting/opening-balance` with `values`
  (`key` → amount on the start day; lines not sent keep theirs) books the change as one booking of the kind `opening` on the start
  day and answers the opening balance sheet and `booking` (`id`, `number`; `null` when nothing changed); a difference between the
  sides goes to the general fund. With `preview` `true` nothing is booked (`finance:read` is enough). Refused with `422` once the
  first period is closed, for an `automatic` line with another amount and for an unknown key.
- **Cost centres:** `GET|POST /accounting/cost-centers` (`name`, `kind` = `carries` or `allocated`, `fund`, `sort`; a new one
  is active in all open periods), `PATCH /accounting/cost-centers/{id}` (`name`, `fund`, `sort`),
  `POST /accounting/cost-centers/{id}/kind` (`kind`, `fund`), `PUT /accounting/cost-centers/{id}/periods/{period}` with
  `active` `true` or `false` (the answer has `warnings`, e.g. money left in its fund), `POST /accounting/cost-centers/{id}/default`
  makes it the standard one. Switching them on later (`settings:write`): `GET /accounting/cost-centers/switch-on` (preview:
  `series` with `create` and `cost_center`, `moves` per series, `total`, `bookings`; `create` = ids of the series that get a cost
  centre, default all without) and `POST /accounting/cost-centers/switch-on` with `create` (MCP `cost_centers_switch_on_preview`,
  `switch_on_cost_centers`), see [Accounting → Switching cost centres on later](accounting.md#switching-cost-centres-on-later).
  `DELETE /accounting/cost-centers/{id}` with `move_to` (the cost centre that gets the bookings) or
  with `delete_bookings` `true` and `confirm_count` – the number of its bookings (`bookings` in the list) instead of the sentence
  typed in the admin interface; only typed-in bookings in open periods can be deleted, and a backup is made before.
  `cannot_delete` in the list gives the reasons why a cost centre cannot be deleted.
- **Funds:** `GET|POST /accounting/funds` (`name`, `account` = a bank or cash account, `note`, `sort`),
  `PATCH|DELETE /accounting/funds/{id}`; `POST /accounting/funds/{id}/transfers` (`to`, `amount`, `text` = the decision,
  `date`) moves money to another fund with a booking of the kind `fund_transfer`. Only a fund that holds nothing and that no
  cost centre uses can be deleted, never the general fund. Creating cost centres and funds needs the switches below.
- **Periods:** `GET|POST /accounting/periods` (`name`, `starts_on` – only for the first period, later the day after the last –,
  `ends_on`). `PATCH /accounting/periods/{id}` changes `name`, `starts_on` and `ends_on` of an open period; `moved` says how
  many bookings now belong to another period, with `dry_run` `true` nothing is saved. Kasmin never creates a period by itself.
  A new period starts without a budget; `copy_budgets` `true` (default `false`) takes over the budget of the last period (only while
  budgets are used, otherwise `409`).
- **Booking date:** `GET /accounting/booking-date?date=2028-01-03` says whether something can be booked on the day, as the date
  fields of the admin interface show it: `bookable`, the `period` (the one of the day, else the first or last one in the way) and
  the `message` a booking on that day gets (`null` when it can be booked). Every endpoint that books on a day without an open
  period answers `422` with this message. MCP: `check_booking_date`.
- **Missing documents:** `POST /accounting/book-documents` books every invoice, credit note, payment and refund from the start of
  the first period on that has no booking yet; the answer has `booked` (how many), `failures` (the first 20 texts) and `failed` (how many). Many documents are booked in blocks:
  while the answer is `202` with `pending: true` (`done` of `total` documents), send the request again – or leave the rest to the cron
  job; no period can be closed until then. MCP: `book_documents`.
- **Budget:** `GET /accounting/periods/{id}/budgets` – per cost centre `amount` (the planned result), `per_account` and `accounts`
  (`account`, `type`, `amount`: the budget per account, as the income statement shows it – income and costs positive).
  `PUT /accounting/periods/{id}/budgets` with `budgets`: `cost_center` (id or exact name) and `amount` sets the planned result
  (negative for a planned loss); with `account` (id, exact name or account number of an income or expense account) it sets the
  budget of that account, e.g. `{"cost_center": "Holiday camp", "account": "Food", "amount": 2000}`. `0` removes one; what is not
  listed stays. A cost centre with account budgets has their sum as its planned result: one typed in before is removed, a different
  one is refused with `422`. A closed period keeps its budget as it was closed: `422` (P30; reopen it first). MCP: `get_budgets`, `save_budgets`.
  `POST /accounting/periods/{id}/budgets/copy` takes over the budget of the period before (the cost centres active in the period):
  it replaces the whole budget of the period. At once while that overwrites no value; when values of the period change or go,
  only with `confirm_overwrite` `true` – without it the answer is `422` with their number (`values`) and their list (`changes`:
  `cost_center`, `account` – `null` for a planned result –, `old`, `new` as the dialog shows them, `new` `null` for a value that goes),
  and nothing changes, e.g. `{"message": "Taking over the budget would overwrite values of the period 2028 (2). …", "values": 2,
  "changes": [{"cost_center": "Administration", "account": null, "old": -400, "new": -300}, {"cost_center": "Youth group",
  "account": null, "old": 100, "new": null}]}`. The answer is the budget with `from`, `copied`, `replaced` (the values overwritten)
  and `changes`.
  Refused (`422`) for a closed period, without a period before, or when that has no budget for the active cost centres. MCP:
  `copy_budgets` (ask the human before sending `confirm_overwrite`). While *Use budgets* is off (`use_budgets`), these three
  endpoints and `GET /accounting/reports/budget` answer **`409`** with the reason, and the report `cost_centers` has no columns
  budget and difference; the budgets stored stay (see [Use budgets](accounting.md#use-budgets)).
- **Allocation keys:** `GET /accounting/periods/{id}/allocation-keys` (one per allocated cost centre),
  `PUT /accounting/periods/{id}/allocation-keys/{cost_center}` with `rules` (`target`, `kind` = `fixed`, `percent`, `rest` or
  `share`, `amount` for `fixed`, `percent` for `percent`) replaces the key of one allocated cost centre in an open period, with the
  checks of the page; an empty list removes it.
- **Closing:** `GET /accounting/periods/{id}/closing` is the preview: `rows` per cost centre (`before`, `allocation`, `after`),
  `allocations`, `funds` (`before`, `result`, `after`), `warnings`, `errors` and `can_close`. `POST /accounting/periods/{id}/close`
  closes as the preview shows. `POST /accounting/periods/{id}/reopen` with `reason` and `confirm` `true` reopens the period and
  every later closed one; without `confirm` the answer is `422` with the `periods` that would be reopened.
- **Bookings:** `GET /accounting/bookings` (`from`, `to`, `period`, `account`, `cost_center`, `event` = public id, `kind`, `origin`,
  `search` in the text and the receipt number; in pages, with the lines – every line has `event` with `id` and `title`, or `null`),
  `GET /accounting/bookings/{id}` (the `id`, not the booking `number`). Every booking also has `origin` (where it
  comes from: `manual` = typed in, `invoice`, `payment`, `refund`, `expense`, `supplier_invoice`, `bank`, `asset`,
  `deferral`, `opening`, `closing` – the same as the symbol of the list of bookings), `source` (the document: `type` one of
  `invoice`, `payment`, `refund`, `expense_claim`, `supplier_invoice`, `supplier_payment`, `fixed_asset`, `event`,
  `outgoing_payment` and `period` – the opening of the open items on the start day comes from the first period –, and its `id` –
  for an event its public id; only type and id, no names: what the document holds is read at its own address with its own
  permission; `null` for a typed-in booking or a closing) and `debit_accounts` / `credit_accounts` (the accounts of each side with `id` and
  `name`, each once). `POST /accounting/bookings` (`date`,
  `text`, `receipt`, `lines` with `account`, `debit` or `credit`, `cost_center`, `fund`, `person` = public id, for receivables,
  credits and expenses to pay back, `supplier` = id or exact name, for the payables to suppliers, `event` = public id of
  the event, only on income and expenses and only an event of the cost centre of the line, `text`),
  `POST /accounting/bookings/{id}/reverse` (`text`, `date` in an open period; only typed-in bookings, fund transfers and opening
  bookings typed in – a booking of a document, and the opening of the open items Kasmin makes, is corrected through the documents,
  allocations and closings by reopening). The opening of the open items is a booking of the kind `opening` with `automatic`
  `true`, dated on the start day (see [Accounting → Start of the accounting](accounting.md#start-of-the-accounting-the-opening)).
- **Reports:** `GET /accounting/reports/{report}` – `balance` (`date`), `income` (`period`, `cost_center`), `cash` (the income and
  expenditure account, `period`, `cost_center`), `assets` (the statement of assets, `date`, `compare` = a second day),
  `cost_centers` (`period`), `budget` (`period`, `cost_center`: plan, actual and difference per account), `funds` (`period`),
  `ledger` (`account`, `from`, `to`), `open_items` (`date`), `payables` (open supplier invoices, `date`), `fixed_assets` (asset
  schedule, `period`) or `journal` (`period`); the date is today and the period the current one unless given. The answer has `title`, `headers` and `rows` as on the page; with `format` `csv`, `xlsx` or `pdf` it is the file
  of *Export* (logged).
- **Report pack for the audit:** `GET /accounting/report-pack` (`period`, default the current one): the cover (`period`, `status`,
  `created_at`, `created_by`, `figures` – income, expenditure, surplus, result, money at the start and at the end, net assets,
  bookings – and `checks`, which must all be 0) and every report of the pack in `reports`; with `format` `pdf` the PDF of the
  admin interface. Every pack is logged (`accounting.report_pack_created`).
- **Export for the tax adviser:** `GET /accounting/journal-export` (`period`, or `from` and `to`; `layout` = `kasmin` or
  `bmd_datev`; `names` = `true` for names of persons and the notes of the lines, otherwise public ids): the CSV file of the admin
  interface, with `format` `json` its `headers` and `rows`. The layouts are described in [Accounting](accounting.md#export-for-the-tax-adviser).
  Every export is logged (`accounting.journal_exported`).
- **Use accounting:** `use_accounting` in `GET|PATCH /settings` (`settings:write`, MCP `update_settings`; a request that only
  changes `use_accounting` also works with `finance:write`, as treasurers switch it on the page *Finance → Settings*): `false` = only invoicing
  (see [Accounting → Use accounting](accounting.md#use-accounting-or-only-invoicing)); switched off only while nothing is booked and no
  expense claim or supplier invoice is open, else `422` with the reason. While it is off, every endpoint under `/accounting/` and
  those of expense claims and `POST /payments/{id}/book-elsewhere` answer **`409`** with the reason (MCP: the
  error `HTTP 409`); invoices, payments, refunds and the invoice archive work as usual.
- **Switches:** `use_expenses` and `use_balance_sheet` (fixed assets and deferrals) are off in a new installation; off, their endpoints
  answer `409`. They are switched off only while nothing of them is open (`422` with the reason). `use_cost_centers`, `use_funds`,
  `use_budgets` and `use_account_numbers` (all of them also with `finance:write`;
  off, the numbers of the accounts are kept but not shown) in `GET|PATCH /settings` (`settings:write`, MCP
  `update_settings`), with the rules of the global settings (`use_cost_centers` `true` answers `422` while a series has
  no cost centre or a booking line would move – switch them on with `POST /accounting/cost-centers/switch-on`) (`use_budgets` can always be changed; with the old and the new value
  in the audit log); `expense_four_eyes` (approval of expense claims by a second person) there too, switched on only while at least two
  people can approve – otherwise `422` with the reason (see [Expense claims](expenses.md#approval-by-a-second-person-four-eyes-principle)).
- **Retention:** `retention_receipt_years` and `retention_iban_days` (`null` = kept for good) are part of `GET /settings`
  (MCP `get_settings`) – to read only. They are changed only in the admin interface
  ([Retention](accounting.md#retention-of-receipts-and-iban-copies)); `PATCH /settings` with them answers `422`
  (see [Settings only in the admin interface](#settings-only-in-the-admin-interface)).
- **Receipt file** of a booking: `GET /accounting/bookings/{id}/receipt` (photo or PDF as it was uploaded; logged as
  `journal.receipt_viewed`; 404 without a file or after its retention period). The booking says `has_receipt_file` and, once
  the file was deleted after the retention period, `receipt_file_deleted_at`.

Example: `POST /accounting/bookings` with `{"date": "2027-03-01", "text": "Shop", "lines": [{"account": "Food", "debit": 30},
{"account": "Material", "debit": 12.5}, {"account": "Cash", "credit": 42.5}]}`.

### Expense claims

Scopes `finance:read` / `finance:write`. See [Expense claims](expenses.md). IBANs are only shown masked.

- `GET /expense-claims` (`status` = `submitted`, `approved`, `rejected`, `paid`, `donated`; `person`).
- `POST /expense-claims` enters a claim for a person, as *Enter expense claim* does: `person`, `date`, `amount` and
  `purpose`; optional `account`, `cost_center`, `event`, `waived` and `iban` (stored for the refunds of the
  person; a token for AI assistants needs `approvals:decide` for a new or other IBAN, on REST as on MCP). Receipt files only in the interface.
- `POST /expense-claims/{id}/approve` (optional `account`, `cost_center` and `date` – the day of the booking, by default the date
  of the receipt or today when its period is closed; needs `approvals:decide`), `POST /expense-claims/{id}/reject` with
  `reason` (mailed to the person), `POST /expense-claims/{id}/donate` (the person waives the refund).
- `POST /expense-claims/{id}/cancel-approval` with an optional `reason` (audit log): takes back the approval of a
  claim that is not paid out yet – the expense is booked the other way round today, the claim is `submitted` again. The four-eyes
  rule of the approval applies (`422`). As approving, it needs `approvals:decide`. MCP:
  `cancel_expense_claim_approval`.
- `POST /expense-claims/pay` with `claims` (ids), `account` (id, or `bank` / `cash`), `date`, `per_person` and `way`: `sepa` (from a bank account, the answer has the SEPA file in `sepa_xml`; needs `finance:sepa`, `403` without it),
  `transferred` (from a bank account, already transferred in online banking: no file, `date` up to today) or `cash` (from a
  cash account, `date` up to today); without `way` it follows from the account: `cash` from a cash account, from a bank
  account `sepa` when the token has `finance:sepa`, else `transferred`. Books the payout and mails the people (needs
  `approvals:decide`). A way that does not fit the account answers `422`. The same on REST and MCP
  (`pay_expense_claims`).
- `POST /expense-claims/{id}/return` with `reason` and `payment`: a payout that came back (the bank did not carry it
  out, or sent the money back). The payout is booked back, the claim is `approved` again and can be paid out anew (also to a
  corrected IBAN). If the statement shows the payout, `payment` is required: the id of the incoming payment with which the
  money came back (not assigned, the same amount, the bank account of the payout); it is taken off *Unclear payments* and
  kept with `match` `returned` (a new import of the statement recognises it; it cannot be assigned). `finance:write` is
  enough, as for reversing a supplier payment: it releases no money, paying the claim out anew needs `approvals:decide`
  again. One transfer for several claims: all claims of the same person in the line come back together, `payment` is their sum; the
  answer lists them in `returned`, a refusal names them in `claims`. MCP: `return_expense_payout`.
- `POST /expense-claims/{id}/cancel-cash-payout` with an optional `reason`: a payout **in cash** recorded by mistake
  is booked back today, the claim is `approved` again. Only for a payout from a cash account (`422` otherwise – a bank payout is
  `/return`); with the four-eyes principle on, not by the person the claim is for or who recorded the payout (`422`). As paying
  out, it needs `approvals:decide`. MCP: `cancel_cash_payout`.
- More was transferred than is booked: `POST /accounting/outgoing-payments/{id}/book` with `kind` `overpaid`, `bookings` (ids of the
  bookings that are part of the line, e.g. the payout; may be empty) and `text` – the difference is booked on *Other receivables* and
  the line is matched; it needs `approvals:decide` ([Correcting mistakes](correcting-mistakes.md)).

Example: `POST /expense-claims/pay` with `{"claims": [12, 13], "account": "bank", "date": "2027-07-20"}`.

### Suppliers and supplier invoices

Scopes `finance:read` / `finance:write`. See [Supplier invoices](supplier-invoices.md). Suppliers are named by id or exact
name; IBANs are only shown masked.

- Suppliers are entries of the address book (also without the accounting; see [Address book](organisations.md)):
  `GET /organisations` (`kind` = `supplier` or `customer`, `active`, `search`): with `receivable`, `payable` (`open`, as before:
  what is still owed to it) and `invoices` (their number), `GET /organisations/{id or name}`, `POST /organisations` (`name`,
  `is_supplier` and/or `is_customer`, `contact_person`, `address`, `email`, `postal_mail`, `vat_id`, `iban`, `bic`,
  `customer_number`, `note`, `active`), `PATCH /organisations/{id}` (only the fields sent; `iban` `null` removes it),
  `DELETE /organisations/{id}` (only without invoices, supplier invoices, payments and bookings – otherwise `active` `false`).
- `GET /accounting/supplier-invoices` (`status` = `open`, `partially_paid`, `paid`, `cancelled`; `supplier`; `overdue`; in
  pages, the earliest due first, with the `payments`), `POST /accounting/supplier-invoices` (`supplier`, `number`, `issued_on`,
  `due_on`, `amount`, `account`, `cost_center`, `event` = public id of the event it is for, `text`; booked at once, without the file).
- `POST /accounting/supplier-invoices/{id}/payments` (`amount` – default what is open, a part is possible –, `account` = id,
  name, `bank` or `cash`, `date`, `sepa`) and `POST /accounting/supplier-invoices/pay` (`invoices`, `account`, `date`, `sepa`,
  `per_supplier`): book the payments (need `approvals:decide`); with `sepa` from a bank account the answer has the SEPA
  file in `sepa_xml` – `sepa` needs `finance:sepa` (403 without it, on REST as on MCP).
- `POST /accounting/supplier-invoices/{id}/cancel` (`date`, `reason`: cancels what is still open, final) and
  `POST /accounting/supplier-payments/{id}/reverse` (`reason`: a payment that did not happen).

A supplier invoice on an asset account registers the fixed asset it buys: add `asset` with `useful_life_years`, `name` and
`depreciation_account`.

Example: `POST /accounting/supplier-invoices` with `{"supplier": "Hillside Lodge", "number": "2027-118", "issued_on":
"2027-03-03", "due_on": "2027-04-02", "amount": 2400, "account": "Accommodation", "cost_center": "Holiday camp", "text":
"Accommodation holiday camp"}`.

### Fixed assets

Scopes `finance:read` / `finance:write`. See [Fixed assets and depreciation](fixed-assets.md).

- `GET /accounting/assets` (`disposed`, `account`): with `book_value` (today, by the plan), `start_value` (at the start of the
  accounting, for older assets), `depreciation_per_year`, `acquisition` and `has_bookings`.
- `POST /accounting/assets` (`name`, `acquired_on`, `cost`, `useful_life_years`, `account`, `depreciation_account`, `cost_center`,
  `acquisition` = `existing` or `booking` with `paid_from`, `opening_value`, `note`), `PATCH /accounting/assets/{id}` (with the
  rules of the admin interface) and `DELETE /accounting/assets/{id}` (only without bookings).
- `POST /accounting/assets/{id}/dispose` (`date`, `proceeds`, `account`, `note`) and `POST /accounting/assets/{id}/undo-disposal`.
- The depreciation of a period is in the closing preview (`GET /accounting/periods/{id}/closing`, `depreciation`) and booked by
  `POST /accounting/periods/{id}/close`; the asset schedule is the report `fixed_assets` (`period`).

Example: `POST /accounting/assets` with `{"name": "Tent", "acquired_on": "2027-03-15", "cost": 1200, "useful_life_years": 5,
"cost_center": "Holiday camp", "acquisition": "booking", "paid_from": "bank"}`.

### Deposits for later events

Scopes `finance:read` / `finance:write`. See [Accounting → Deposits for later events](accounting.md#deposits-for-later-events).
Events by their public id.

- `GET /accounting/deferrals`: every event with something deferred – `event` (`id`, `title`, `starts_on`), `held`, `moves_on` (the
  first day of the period of the event; `null` while that period does not exist), `period`, `prepaid_expenses`, `deferred_income`
  and `lines` (`account`, `real_account`, `cost_center`, `amount`).
  Next to `data`, `membership_fees`: the membership fees for a period in a later accounting period, one per
  first day of the period of the fee – `period_starts_on`, `moves_on`, `period`, `prepaid_expenses`, `deferred_income`; the same
  in `deferrals.membership_fees` of the preview of the closing.
- `POST /accounting/deferrals/{event}/hold` with `hold` = `true` (Kasmin no longer moves them, e.g. the event is cancelled) or
  `false` (moved at once if the period of the event has begun).
- `POST /accounting/deferrals/{event}/write-off` with `reason` and `date` (in an open period, default today, not before the latest
  booking of the deposit): books everything deferred into the result on its real accounts; final; needs `approvals:decide` as well. The answer is the booking.
- Every line of a booking has `real_account` (the account a deferred line is moved to, else `null`); the closing preview has
  `deferrals` with `moved` (into the period: `booked` or by the closing) and `carried` (into later periods).

### Outgoing payments (bank reconciliation)

Scopes `finance:read` / `finance:write`. See [Bank reconciliation](bank-reconciliation.md). The statement comes in by the
admin interface or `POST /bank-statements`; its outgoing lines are matched with the bookings that paid them – a payout counts as paid when it is
triggered, a matched line only confirms its booking. Bookings are named by their id; IBANs are only shown masked.

- `GET /accounting/outgoing-payments` (`status` = `unmatched`, `suggested`, `matched`, `ignored` or `open`; `account` = a bank
  account; `from`, `to`; in pages, the newest first): each line with `amount`, `name`, `iban`, `reference`, `account`, `status`,
  `match` (`auto`, `confirmed`, `manual`, `booked`), `bookings` (the bookings it confirms, with the amount each takes out of the
  account) and `suggestion`.
- `GET /accounting/outgoing-payments/{id}/candidates`: the bookings the line can be matched with (from a year before to a month
  after it, not more than the line, the nearest first) and the ids of the `suggestion`.
- `POST /accounting/outgoing-payments/{id}/match` with `bookings` (ids; together exactly the amount of the line) – without them the
  suggestion is confirmed. Nothing is booked.
- `POST /accounting/outgoing-payments/{id}/book` books a line Kasmin has no booking for, on its day and from its bank account:
  `kind` = `account` (`account`, `cost_center`, `text`), `supplier_invoice` (id of an open supplier invoice, e.g. a direct
  debit), `expense_claims` (ids of approved claims transferred in online banking, together the amount; no SEPA file) or `refund`
  (id of a proposed refund with the same amount). `supplier_invoice` and `expense_claims` mark money as paid out, so they also
  need `approvals:decide` (403 without it, for every token).
- `POST /accounting/outgoing-payments/{id}/ignore` (`reason`) and `POST /accounting/outgoing-payments/{id}/reset` (open again;
  the bookings stay, the line is only suggested from then on).
- `POST /accounting/outgoing-payments/match` (`account`): every open line once more; the answer has `matched`.
- `GET /accounting/outgoing-payments/not-on-statement` (`account`): payouts and typed bookings up to the last imported line that
  no line confirms, with `days_before_last_line`.

Example: `POST /accounting/outgoing-payments/41/book` with `{"kind": "account", "account": "Bank fees", "text": "Account fees June"}`.

### Mail

Scopes `mail:read` / `mail:write`.

- `GET|POST /mail-templates`, `GET|PATCH /mail-templates/{template}`, `POST /mail-templates/{template}/preview`
  (`{template}` = id or name). A template has one text: `subject`, `html` and optionally `text`. A new one has a `name` and a `group`
  (`general` – the default –, `newsletter`, `event`, `form`, `registration`, `invoice`, `membership`): what it is about and which
  placeholders it has; another placeholder is refused (`422`).
- **Texts are single values.** Names, labels and texts (forms and their fields and choices, membership types,
  automations, labels of instalments, cancellation conditions, mail templates) are plain strings.
- Versions: `GET /mail-templates/{template}/versions` and `POST /mail-templates/{template}/versions/{version}/restore`.
  Restoring makes a new version; nothing is lost.
- Newsletter ([Newsletter](newsletter.md)): `GET /newsletter`, `PATCH /newsletter` (`settings:write`: `enabled`, `form`, `ask`),
  `GET /newsletter/subscribers`; a mailing with `"newsletter": true` goes only to subscribed people.
- `GET|POST /mailings` (`template` = id or name of the template; `combine` = `or` (default) or `and` for groups and event,
  `by_email` and `by_post` (default both `true`, at least one; a newsletter only by e-mail), `one_per_family`, `scheduled_at`),
  `GET /mailings/{number}` (recipients with their `channel` `mail` or `post`, `excluded` with the reason, `counts` of mails,
  letters, excluded and families), `POST /mailings/{number}/prepare`,
  `POST /mailings/{number}/release` (asks for the approval unless the token has `approvals:decide`). `template` can be one of the
  groups general and newsletter, with an event also event. `documents` (ids) attaches documents of events.
- While a mailing is not sent: `PATCH /mailings/{number}` changes it (what is left out stays; `null` empties `event`, `groups`,
  `people`, `statuses`, `documents`, `scheduled_at`) and makes a prepared one a draft again when its mails would be different;
  `DELETE /mailings/{number}`; `POST /mailings/{number}/files` attaches a PDF, JPEG or PNG (at most 5 MB, five files) – as
  `multipart/form-data` (`file`) or as JSON with `file_name` and the file in base64 in `content`;
  `DELETE /mailings/{number}/files/{file}` (the name as in `files`) takes it off.
- `GET /outgoing-mails` (`status`, `person`) – the mail log with the stored text. **Personal login and approval
  links are never part of the answer**: stored mails hold a placeholder, the link is only made when a mail is sent.
- Mails that wait for an approval ([Mail](mail.md#mails-that-an-ai-assistant-sets-off)): `GET /held-mails` (the oldest first, with the
  `token` that set each off and in `changed_since` what has changed since it was written), `POST /held-mails/{id}/approve` and
  `POST /held-mails/{id}/discard` (both also need `approvals:decide`; `409` when somebody has decided already).
- Letters for people without e-mail ([Letters](letters.md); `mail:*` or `finance:*`): `GET /letters` (`status` =
  `print` (default), `printed`, `held`, `all`) – the print queue with the address each letter is printed with;
  `GET /letters/pdf` (`ids`, default all waiting) – one PDF for window envelopes, marks nothing; `POST /letters/printed`
  (`ids`, `printed` true/false) marks them as printed or puts them back. `GET /labels` (`people:read`: `people` = public ids,
  `group`, or `letters` = true; `layout` = `3x8`, `3x7`, `2x8`, `2x7`; `start`) – address labels as PDF. The mail log lists
  letters with the status `print` or `printed`; `postal_mail` of a person switches them on.
- Letters PDF in the background ([Letters](letters.md#2a-more-than-40-letters-in-the-background)):
  `POST /letters/jobs` (`kind` = `letters` (default) or `labels` (also `people:read`); `ids`, default all waiting; for labels
  `layout`, `start`) starts a PDF that is made in blocks of 40 letters and joined into one file; `201` when it is done within the
  request, `202` with `status` `running` and `block`/`blocks` otherwise. The same letters while a job runs give that job.
  `GET /letters/jobs/{number}` – how far it is (`running`, `done`, `failed`, `expired`); `POST /letters/jobs/{number}/continue`
  makes the next blocks (`202` while running, `200` when done) – the cron job goes on by itself; `GET /letters/jobs/{number}/download`
  – the file (`409` while it is made or when it failed, `410` after it was deleted, a day after it was finished). None of these
  marks anything: `printed_ids` are the letters in the file. Once they are printed, `POST /letters/jobs/{number}/printed`
  (`mail:write` or `finance:write`) marks exactly those of them that still wait – not letters added to the queue since –
  and only once per file: called again it answers `changed` 0 and `already_marked` true (`marked_at` in the job says when). `409`
  while the PDF is made or when it failed, `422` for labels, `404` when the token does not see every letter of the file. The
  letters count as printed by the person of the token. Every block runs with the rights of the token that started the job; a
  token that was revoked meanwhile ends it (`failed`). The status says `file_available` (the file can be
  downloaded) and `awaits_marking` (its letters still wait for `/printed` – also after the file was deleted, as the button on
  the page; the `410` of the download then names the call).
- `GET /bad-addresses` – addresses that came back as not existing; `POST /bad-addresses/{number}/clear` when an
  address works again.
- `GET /sender-profiles` – the one sender of the installation (name, from, reply-to, name of the mail account).
  `POST /sender-profiles` creates it if there is none yet (a second one is refused);
  `PATCH /sender-profiles/{number}` (`name`, `from_name`, `from_address`, `reply_to`, `mail_account`) need
  `settings:write`, as the mail settings in the admin interface are a separate permission.
- Interface only: mail accounts. Their passwords and DKIM keys are never part of an answer.

### Public forms

Scopes `people:read` / `people:write`.

- `GET /public-forms` – the forms with their address, where they lead, `ask_address` and `min_age` (the minimum age).
- `GET /public-submissions` (`status` = `pending`, `done`, `declined`, `failed`) – what was sent and confirmed.
  Answers to confidential questions are never part of the answer (`hidden` names them).
- `POST /public-submissions/{number}/accept` carries a pending application out,
  `POST /public-submissions/{number}/reject` (`note`) declines it and deletes its answers.

### Privacy

Reading with `audit:read`, anonymising with the own scope `privacy:write`.

- `GET /consents` (`kind`, `person`) – consents and opt-outs with their proof.
- `GET /deletion-requests` – people who asked for deletion, with what would be deleted and kept.
- `GET /people/{id}/export` – the copy of the data of a person and the children it is a legal guardian of, the
  same as in the admin interface. Needs `audit:read` and `people:read`, and `health:read` when the export holds
  answers to confidential questions (e.g. a safety sheet) or emergency contacts the person entered. Every export is
  recorded in the audit log.
- `POST /people/{id}/anonymise` with `reason`. It cannot be undone. With `preview` `true` nothing is changed and
  the answer shows what would be deleted and kept. Where the admin interface refuses – e.g. the person still has a
  role – the answer is `422` with `reasons`.
- Interface only: the retention run for old confidential answers.

### Reports

- `GET /statistics` (`event`, `role` = `participants` (default), `all` or a role of the event, `groups`, `members_on`,
  `event_members`) – what the page *Statistics* shows: age distribution, age groups, participants per year, with `people:read`
  the members on a day by type (`members`), and with `finance:read` income, discounts (also `member`) and the costs (`costs` = the expense lines booked for the event,
  `costs_by_account` per expense account; `null` while the accounting is switched off).
  Scope `events:read`.
- `GET /statistics/age-groups` (`event`, `role`, `groups`, `fields[]`) – the members of the age groups, one row per person
  with the chosen fields (`group`, `first_name`, `last_name`, `age`, `birth_date`, `gender`, `role`; default all), as
  `headers` and `rows` – what *Export* on the page *Statistics* holds. Scopes `events:read` and `people:read`; logged.
- `GET /dashboard` – the next event of every series (registrations, free places, waitlist, bus), to-dos and the
  forms asked for for events: confirmed and missing (`forms`, counts only). Scope `events:read`; figures about money only with `finance:read`,
  automation runs only with `automations:read`.

### Automations

- `GET /automations`, `GET|PATCH /automations/{automation}` (id or name) for `active`, `mode`, `trigger`,
  `trigger_config`, `config`, `approver_roles`, `approvals_needed`, `max_items` and `name`, with the checks of the
  automation form. `trigger_config` and `config` replace the stored object. The action cannot be changed.
  `approver_roles` are ids of roles (ids or names in a request); `approver_roles_default` is `true` while no
  approvers are stored: `approver_roles` then shows the default roles. An empty list for `approver_roles` goes back
  to the default.
- In `config`, mail templates (`template`, `steps[].template`) and the form of the safety sheet reminder (`form`) are
  ids in the answer; a request may send ids or names. A step `invoice` books on `revenue_account` and `cost_center` (id or
  exact name of an active income account and of a cost centre; empty for *Other income* and its standard cost centre); the
  answer shows both with name and id (`revenue_account_id`, `cost_center_id`). The instalment of an invoice run (`installment`) is its
  position in the payment plan of the event the automation runs for: `pos:1`, `pos:2`, `pos:3` … or `pos:last`.
- Own automations (`automations:write`): `POST /automations` with `name` (unique), `trigger` and `config`
  (`target`, `conditions`, `steps`) creates one with the action `custom`; it is created switched off, as in the
  admin interface. `DELETE /automations/{automation}` deletes an own automation. **Standard automations cannot be
  deleted** (403); switch them off instead.
- `POST /automations/{automation}/preview` (dry run), `POST /automations/{automation}/run`, `GET /automation-runs`,
  `GET /automation-runs/{number}`, `POST /automation-runs/{number}/decision`. A run names its automation by
  `automation` (id) and `automation_name`.
- `POST /automations/{automation}/left-out/propose-again` (`automations:write`): the approval automations that
  remember items left out forget them – *Propose the ones left out again*; the answer has `proposed_again` (how many) and the
  automation, whose `left_out` counts the items remembered ([Automations](automations.md)).

### Import, settings and audit log

- `GET /imports`, `POST /imports/people/preview`, `POST /imports/people/families`, `POST /imports/people`,
  `POST /imports/{number}/continue`, `POST /imports/{number}/rollback` (`import:write`). Custom fields are columns `field:<internal key, id or name>`, e.g.
  `{"first_name": "Ann", "last_name": "Ash", "field:member_number": "M-0042"}`; the token needs the right to change
  them (`people:write`, `health:write` for *Health data* …), otherwise the row is an error.
  **Long imports work in blocks:** `POST /imports/people` imports as many rows as fit into the time limit of the
  request (about 20 seconds at the usual 30) and answers `202` with `"status": "running"` and `stats.done` of `stats.rows`;
  `POST /imports/{number}/continue` goes on with the next blocks (`202` while running, `200` when `"imported"`), and the cron
  job goes on by itself every minute. `201` as before when everything fit into the first request. Example: 2,000 people took
  five requests of about 20 seconds each. A batch that stops with an error is `"failed"` (`stats.error`); what it imported
  can be rolled back. The rows still to import are kept in the batch, encrypted, and removed with the last block. Every
  block – also with `continue` from another token or with the cron job – runs with the rights of the token that started the
  import (its scopes decide which custom fields it may change); a revoked or expired token stops the import (`"failed"`).
  **One import at a time:** while an import of people runs, `POST /imports/people` answers `409` with
  `"error": "import_running"`, a message and `data` = `batch`, `status`, `block`, `blocks`, `done`, `rows` of the running one;
  MCP (`import_people`) passes the same answer on. A block that meets a deadlock or a lock wait timeout of the database is
  started again up to three times before the import fails.
- `POST /person-fields/{id}/numbers` gives as many numbers as fit into the time limit of the request; `remaining` > 0: the
  cron job gives the rest in the next minutes (or call again). It works in blocks of 100 people: 4,000 numbers about 9 s.
- `GET /accounting/reports/journal?format=pdf`: a long journal comes in parts by date (about 12,000 printed lines,
  about 3,000 bookings, per PDF): `part` (from 1) chooses one, the header `X-Journal-Parts` says how many. The report pack as
  PDF then lists the parts instead of the journal.
- `GET|PATCH /settings` (`settings:write`; `use_accounting` alone also with `finance:write`). `use_children` (*Use children and legal guardians*) is switched off only
  while nobody has a running legal guardian, else `422` with the message; `use_letters` (*Use [letters by post](letters.md)*) only while no letter waits. `currency` (`EUR`, `CHF`) can be changed until
  something is invoiced, paid or booked.
- `GET /audit` (`audit:read`; `category` – one or several keys such as `finance` or `security,privacy`, see
  [Data protection](privacy.md#categories-of-the-audit-log) –, `action` as a prefix, e.g. `login.`, `actor_type`, `from`, `to`).
  Every entry has its `category`; only the categories the person of the token may see are listed. People are the actor type
  `person`.
- `GET /system/updates` (`audit:read`): the [update history](../operations/update-history.md), newest first, `limit` 1–500
  (100); each with `from`, `to`, `kind`, `status`, `started_at`, `finished_at`, `report`.

  **`from` and `to`.** Without an offset both are read in the time zone of the settings. A
  **date alone** in `to` (`2027-08-01`) includes **that whole local day** – up to the next local midnight, as the filter of the
  page *Audit log* does; with a time (`2027-08-01T12:00`) or an offset (`2027-08-01T21:30:00Z`) `to` is that moment, included.
  `from` as a date starts at its local midnight. MCP `read_audit_log` the same. Example in Vienna (UTC+2 in
  summer):

  ```text
  entry at 1 Aug 2027 23:30 local (21:30 UTC)        to=2027-08-01         → included (before: not)
  entry at 2 Aug 2027 00:10 local (1 Aug 22:10 UTC)  to=2027-08-01         → not included (another local day)
  entry at 1 Aug 2027 23:30 local                    to=2027-08-01T12:00   → not included (after 12:00 local)
  ```

### Webhooks via the API

Scope `settings:write` (in the admin interface: administrators).

- `GET|POST /webhooks` (`name`, `url` with https, `events`, `active`), `PATCH /webhooks/{number}`,
  `DELETE /webhooks/{number}`.
- **The signing secret is shown once**: in the answer to `POST /webhooks`, and to `POST /webhooks/{number}/secret`,
  which replaces it. No other answer contains it, and it cannot be set or read.

### Settings only in the admin interface

Some settings are changed only in the admin interface, by a person who sees what happens – a token reads at most a part of
them, and `PATCH /settings` (MCP `update_settings`) with one of them answers `422` with
`{"message": "These settings are changed only in the admin interface: retention_iban_days.", "interface_only": ["retention_iban_days"]}`
and saves nothing of the request:

| Setting | Where in the admin interface | Why only there | Readable via the API |
|---|---|---|---|
| `retention_receipt_years` | Finance → Settings → Retention | deletes receipt files | yes |
| `retention_iban_days` | Finance → Settings → Retention | deletes IBAN copies | yes |
| `retention_health_years`, `retention_invoice_years` | Organisation (also Data protection) | delete health data, invoices of anonymised people | no |
| `retention_audit_years`, `audit_ip_days` | Organisation | delete the audit log, its IP addresses | no |
| `retention_mail_years` | Organisation | deletes the mail log | no |
| `backup_keep`, `backup_remote_url`, `backup_remote_user` | Global settings | deletes backups, sends them elsewhere | no |
| `organisation_iban`, `organisation_bic`, `organisation_bank` | Invoice settings | payments would go elsewhere | no |
| `public_url` | Global settings | logins and links would go elsewhere | no |
| `mail_test_address` | E-mail sending (test mode) | every mail would go there | no |
| `timezone` | Global settings | the time zone of all times shown and entered (stored times stay) | no |
| `ai_processing` | Global settings → AI assistants | the limit of AI assistants itself | no |

Example: a token with `settings:write` sends `{"organisation_name": "Camp Birch", "retention_receipt_years": 2}` – the
answer is `422` with `interface_only: ["retention_receipt_years"]`, and the name stays as it was. Without the retention period
the same request changes the name.

### Interface only

Own notifications (which events a person is told about) belong to the person who is logged in, so there is no
endpoint for them. API tokens, system status, backups and updates are deliberately only in the admin interface – and
so is saving the key of the installation (APP_KEY): it opens every encrypted value, a token never confirms anew, and
an assistant would pass the key on to its provider ([System → Saving the key](system.md#why-not-in-the-rest-api-or-mcp)).

## Repeating requests safely

Send the header `Idempotency-Key: <your unique key>` with a write request. If the same request arrives again within 24 hours, it is not
carried out again; you get the first answer with `Idempotent-Replayed: true`. The same key with another request is refused (422), while
the first one is still running you get 409.

## Public events and forms

Without a token, for your own website: `GET /api/v1/public/events`, `GET /api/v1/public/forms/{name}` and
`POST /api/v1/public/forms/{name}`. Only events with a public page and active forms are available. The events have
`organiser`, `series`, `series_id` and `recurrence` and can be filtered with `?series=3,5` and `?recurrence=7`; the same events
as a calendar feed and as a list to embed: [Calendars](calendar.md#calendar-feeds). Sending a form only sends the
confirmation mail, and the answer is the same for known and unknown addresses. A question on a custom field is
described like a question of the field's type (`text`, `number`, `date`, `choice`). A choice has `multiple` and `choices`
(`id`, `label`, `with_text`); the answers in `values` have [the same form](#choices) as above.
`GET /api/v1/public/forms/{name}` also names `ask_address` and the **minimum age** of the form: `min_age`
(0: everybody), `asks_birth_date`, `asks_age_confirmation` and `login_url`. A person younger than `min_age` is refused
with `422` and the error `too_young` – children are registered by their legal guardian in the portal (`login_url`); where
`asks_age_confirmation` is true, send `age_confirmed: true` (otherwise `422`, error `age_confirmed`). ([Registration](registration.md#minimum-age-of-public-forms)).

## MCP for AI assistants

Kasmin has a built-in MCP server (Model Context Protocol, streamable HTTP) at `https://your-kasmin.example/mcp`.
It offers the REST API as tools with the same token and scopes. A tool calls the REST endpoint, so the same checks
apply and the audit log shows the change with "mcp". Every endpoint for administrative use has exactly one tool
(the participation has several, e.g. for the status and the bus); a test walks the routes of the API and fails when one is
forgotten (`tests/Feature/Api/McpParityTest.php`). Tools name membership types, roles, forms, mail templates and
automations by their id or exact name, as the REST API does (`automation`, `template`, `type`, `form`, `role`).

| Area | Tools | Scopes |
|---|---|---|
| Token | `whoami` | – |
| People | `search_people`, `get_person` / `create_person`, `update_person` | `people:read` / `people:write` |
| Contact data (`email`, `mobile`, `notes` of the person) | `get_person` / `update_person` | `people:read` / `people:write` |
| Login of a person | `get_login` / `set_early_login` / `lock_login`, `unlock_login` | `people:read` / `people:write` / `logins:write` **and** `approvals:decide` |
| The legal guardian (who also pays) | `list_guardians` / `add_guardian`, `change_guardian`, `end_guardianship` | `people:read` / `people:write` |
| Emergency contacts | `get_emergency_contacts` / `save_emergency_contacts` | `people:read` and `health:read` / `people:write` and `health:write` (with the switch *Health data*; a token for AI assistants only with "All data") |
| Memberships | `list_membership_types`, `list_memberships` / `create_membership_type`, `update_membership_type`, `add_membership`, `update_membership`, `delete_membership`, `end_memberships` | `people:read` / `people:write` |
| Custom fields | `list_person_fields`, `list_person_field_sections`, `list_person_core_fields`, `update_person_core_field` (`settings:write`), `get_person_field_values` / `set_person_field_values`, `assign_person_numbers` / `create_person_field`, `update_person_field`, `delete_person_field`, `create_person_field_section`, `update_person_field_section`, `delete_person_field_section` | `people:read` / `people:write` / `settings:write` (fields of the area *Health data*: `health:read`, `health:write` with the switch *Health data*) |
| Roles | `list_roles`, `list_person_roles`, `list_group_roles` / `assign_role`, `remove_role`, `assign_group_role`, `remove_group_role` | `people:read` / `roles:write` **and** `approvals:decide` |
| Duplicates | `list_duplicates` / `merge_duplicates`, `dismiss_duplicate` | `people:read` / `people:write` |
| Groups | `list_groups`, `get_group` / `create_group`, `update_group`, `add_group_member`, `remove_group_member` | `people:read` / `people:write` |
| Events | `list_events`, `get_event`, `get_event_schedule` / `create_event`, `update_event` (whole event form: bus, prices, payment plan) | `events:read` / `events:write` |
| Event series and templates | `list_event_series`, `list_event_templates` / `create_event_series`, `update_event_series`, `preview_event_series_deletion`, `delete_event_series`, `cancel_event`, `create_event_template`, `update_event_template`, `delete_event_template` | `events:read` / `events:write` |
| Recurring dates | `list_recurrences`, `get_recurrence` / `create_recurrence`, `update_recurrence`, `apply_to_recurrence`, `delete_recurrence` | `events:read` / `events:write` |
| Calendars | `get_calendar_addresses` / `get_calendar_link` / `revoke_calendar_link` | `events:read` / `people:read` / `people:write` |
| Documents of events | `list_event_documents`, `download_event_document` / `delete_event_document` | `events:read` / `events:write` |
| Participants and places | `list_participants` / `register_participant`, `update_participation_status`, `set_participation_bus`, `offer_places`, `assign_reserve_place`, `release_reserve_places` / `set_reduced_place` | `events:read` / `events:write` / `events:write` **and** `finance:write` |
| Groups, rooms, duties of an event | `list_divisions` / `create_division`, `delete_division`, `propose_division`, `move_division_member`, `add_division_unit`, `update_division_unit`, `delete_division_unit` | `events:read` / `events:write` |
| Lists and reports | `list_own_lists`, `create_own_list`, `update_own_list`, `delete_own_list` (the last three: `settings:write`), `list_event_lists`, `get_event_list`, `export_event_list` (the file: PDF, XLSX or CSV), `get_statistics`, `get_age_group_members`, `get_dashboard` | `events:read` (confidential lists: `health:read`; money: `finance:read`; members of age groups: `people:read`) |
| Event folder | `download_event_folder` (at once, up to 30 participants or one participant), `start_event_folder_job`, `get_event_folder_job`, `continue_event_folder_job`, `download_event_folder_job` | `events:read` and `health:read` |
| Invoices | `list_invoices`, `get_invoice`, `download_invoice_pdf`, `list_document_templates`, `get_document_template`, `preview_document_template` / `create_invoice`, `record_payment`, `issue_invoice`, `send_invoice`, `cancel_invoice` | `finance:read` / `finance:write` |
| Payments, refunds, archive | `list_payments`, `list_refunds`, `list_archived_invoices` / `import_bank_statement`, `assign_payment`, `book_payment_elsewhere`, `ignore_payment`, `mark_refund_done`, `keep_refund_as_credit` | `finance:read` / `finance:write` |
| Accounting: chart of accounts with its groups, opening balance sheet, cost centres, funds | `list_accounts`, `list_account_groups`, `get_opening_balance`, `list_cost_centers`, `list_funds` / `create_account`, `update_account`, `delete_account`, `create_account_group`, `update_account_group`, `delete_account_group`, `set_opening_balance` (with `preview` first), `create_cost_center`, `update_cost_center`, `change_cost_center_kind`, `set_cost_center_active`, `make_default_cost_center`, `delete_cost_center`, `create_fund`, `update_fund`, `transfer_between_funds`, `delete_fund` | `finance:read` / `finance:write` |
| Accounting: periods, keys, budgets, closing | `list_periods`, `check_booking_date`, `get_allocation_keys`, `get_budgets`, `close_period_preview` / `create_period`, `update_period`, `save_allocation_key`, `save_budgets`, `copy_budgets`, `close_period`, `reopen_period` | `finance:read` / `finance:write` |
| Accounting: bookings, reports | `list_bookings`, `get_booking`, `download_receipt` (the receipt file), `get_report`, `get_report_pack`, `export_journal` / `create_booking`, `reverse_booking`, `book_documents` | `finance:read` / `finance:write` |
| Expense claims | `list_expense_claims` / `create_expense_claim`, `approve_expense_claim`, `cancel_expense_claim_approval`, `reject_expense_claim`, `donate_expense_claim`, `pay_expense_claims`, `return_expense_payout`, `cancel_cash_payout` | `finance:read` / `finance:write` (releasing money: also `approvals:decide`; SEPA file: also `finance:sepa`) |
| Address book (suppliers and customers), supplier invoices | `list_organisations`, `get_organisation`, `list_supplier_invoices` / `create_organisation`, `update_organisation`, `delete_organisation`, `create_supplier_invoice`, `pay_supplier_invoice`, `pay_supplier_invoices`, `cancel_supplier_invoice`, `reverse_supplier_payment` | `finance:read` / `finance:write` (releasing money: also `approvals:decide`; SEPA file: also `finance:sepa`) |
| Fixed assets | `list_fixed_assets` / `create_fixed_asset`, `update_fixed_asset`, `delete_fixed_asset`, `dispose_fixed_asset`, `undo_asset_disposal` | `finance:read` / `finance:write` |
| Deposits for later events | `list_deferrals` / `hold_deferrals`, `write_off_deferrals` | `finance:read` / `finance:write` (book into the result: also `approvals:decide`) |
| Switching cost centres on later | `cost_centers_switch_on_preview` / `switch_on_cost_centers` | `settings:write` |
| Outgoing payments of the bank statement | `list_outgoing_payments`, `list_outgoing_payment_candidates`, `list_payouts_not_on_statement` / `match_outgoing_payment`, `book_outgoing_payment`, `ignore_outgoing_payment`, `reset_outgoing_payment`, `rematch_outgoing_payments` | `finance:read` / `finance:write` |
| Automations | `list_automations`, `get_automation`, `preview_automation`, `list_approvals`, `get_automation_run` / `create_automation`, `update_automation`, `delete_automation` / `request_automation_run` / `decide_approval` | `automations:read` / `automations:write` / `automations:run` / `approvals:decide` |
| Imports | `import_preview`, `suggest_import_families`, `import_people`, `continue_import`, `list_imports`, `rollback_import` | `import:write` |
| Forms | `list_forms`, `get_form_definition`, `get_person_forms`, `get_person_form` / `update_person_form` / `save_form_definition` | `people:read` / `people:write` / `settings:write` (confidential answers: `health:read`, `health:write`) |
| Public forms | `list_public_forms`, `list_public_submissions` / `accept_public_submission`, `reject_public_submission` | `people:read` / `people:write` |
| Mail templates | `list_mail_templates`, `get_mail_template`, `preview_mail_template`, `list_mail_template_versions` / `create_mail_template`, `update_mail_template`, `restore_mail_template_version` | `mail:read` / `mail:write` |
| Mailings | `list_mailings`, `get_mailing` / `create_mailing`, `update_mailing`, `delete_mailing`, `add_mailing_file`, `remove_mailing_file`, `prepare_mailing`, `request_mailing_release` | `mail:read` / `mail:write` |
| Newsletter | `get_newsletter`, `list_newsletter_subscribers`, `get_person_newsletter` / `set_person_newsletter` / `update_newsletter` | `people:read` / `people:write` / `settings:write` |
| Mail log, sender profiles | `list_outgoing_mails`, `list_bad_addresses`, `list_sender_profiles` / `clear_bad_address` / `create_sender_profile`, `update_sender_profile` | `mail:read` / `mail:write` / `settings:write` |
| Mails that wait for an approval | `list_held_mails` / `approve_held_mail`, `discard_held_mail` | `mail:read` / `mail:write` **and** `approvals:decide` |
| Letters for people without e-mail | `list_letters`, `download_letters_part` (`GET /letters/pdf`), `download_labels` (`GET /labels`, `people:read`) / `mark_letters_printed` | `mail:read` or `finance:read` / `mail:write` or `finance:write` (with `finance:*` alone only the letters about invoices and to organisations) |
| Letters PDF in the background | `start_letters_pdf`, `get_letters_pdf`, `continue_letters_pdf`, `download_letters_pdf` (the file as an embedded resource, at most 8 MB – larger via REST; the PDF with names, addresses and invoices then goes to the provider of the assistant) / `mark_letters_pdf_printed` (the letters of the file, once) | `mail:read` or `finance:read` (labels also `people:read`) / `mail:write` or `finance:write` |
| Privacy | `list_consents`, `list_deletion_requests`, `list_update_history` / `export_person_data` / `anonymise_person` | `audit:read` / `audit:read` and `people:read` / `privacy:write` |
| Settings, webhooks | `get_settings`, `update_settings`, `list_webhooks`, `update_webhook`, `delete_webhook` | `settings:write` (`update_settings` with only `use_accounting`: also `finance:write`) |
| Audit log | `read_audit_log` | `audit:read` |

Tools that only read are marked read-only, tools that delete, cannot be undone or send mails to families are marked
destructive, so that an MCP client can ask before it calls them. Optional fields are emptied by name with `clear`.

Not available via MCP, on purpose:

- **Uploading a file**: a document of an event or a receipt is added in the admin interface or via REST (a tool call
  carries JSON only).
- **The files of the accounting reports**, of the report pack and of the export for the tax adviser: `get_report`,
  `get_report_pack` and `export_journal` answer with the tables.
- **Creating a webhook, a new signing secret, a new address of a webhook**: the secret is shown once and belongs
  to the person who sets up the receiving system, and an assistant must not send data of the organisation to an
  address of its choice. A token for AI assistants is refused for this in the REST API as well. `update_webhook` renames,
  changes the events and switches a webhook on or off.
- The [settings of the admin interface only](#settings-only-in-the-admin-interface) (bank data, retention periods, public
  address, mail test mode, the AI setting itself), API tokens, and the own notification settings of a person.
- **The secret address of a personal calendar feed**: only the person makes it in the portal; `get_calendar_link` says whether
  there is one, `revoke_calendar_link` ends it.

<a id="files-over-mcp-package-05"></a>

### Files over MCP

Every file of the REST API also comes over MCP, with **exactly the rights of
REST**: the tool passes the call on with the same token, and the API decides – scopes, the switch *Health
data*, the AI setting of the organisation, which letters a token sees. A refusal is the same (`HTTP 403: …`), and what
REST writes into the audit log, it writes for the tool as well, with "mcp" as the actor (`list.exported`,
`event_folder.exported`, `journal.receipt_viewed`).

**Every download is logged.** The PDF of an invoice (`invoice.pdf_downloaded`, with its
number), the document of an event (`event.document_downloaded`, with the event and the title), the letters PDF at once
(`letters.pdf_downloaded`, with the number of letters and the part) and the PDF from the background (`letters.pdf_downloaded` or,
for address labels, `labels.pdf_downloaded`, with the job and its pages) are logged as well – on both ways, with `channel` `api` or
`mcp` and the token as the actor; no name, address or amount. Over MCP the file goes to the provider of the AI assistant, so the
log shows who took which file where. A refused download (scope, rights) writes nothing. Example: an assistant fetches the invoice
`2027-0042` →

```text
Audit log  05.12.2027 10:14  MCP token "Assistant" (for Ada Admin)  invoice.pdf_downloaded  Invoice 2027-0042
           details: number 2027-0042, channel mcp
```

**Also in the admin interface.** The same downloads in the admin interface are logged with the **same
actions** and `channel` `admin`, the logged-in person as the actor – so the audit log answers "who had the invoice 2027-0042?"
for every way, not only for tokens:

| Download in the admin interface | Action | Details |
|---|---|---|
| *Invoices → PDF* | `invoice.pdf_downloaded` | number |
| *Invoice archive → PDF* | `invoice_archive.downloaded` (as before) | number |
| a document of an event, by somebody who has the event in the administration | `event.document_downloaded` | event, title |
| *To print → Download PDF* (up to 40 letters at once) | `letters.pdf_downloaded` | number of letters, part 1 |
| the PDF of letters or labels from the background – from the list of jobs, or at once with the click that made its last block | `letters.pdf_downloaded` / `labels.pdf_downloaded` | job, pages |
| address labels at once (letters, a group, people) | `labels.printed` (as before) | number of addresses, layout |

```text
Audit log  05.12.2027 10:20  Ada Admin  invoice.pdf_downloaded  Invoice 2027-0042
           details: number 2027-0042, channel admin
```

Not logged: a document of an event downloaded from the **public page** of the event (it is public) and documents and invoices
that participants and legal guardians fetch in the **portal** – that is their own data (the portal logs the invoice as
`invoice.downloaded` as before). No name, address or amount is written, as for REST and MCP.

| File | Tool | REST | Scopes |
|---|---|---|---|
| Document of an event | `download_event_document` | `GET /event-documents/{id}/download` | `events:read` |
| PDF of an invoice | `download_invoice_pdf` | `GET /invoices/{id}/pdf` | `finance:read` |
| PDF of a template (sample data or a real invoice) | `preview_document_template` | `GET /document-templates/{id}/preview` | `finance:read` |
| List of an event as PDF, XLSX or CSV | `export_event_list` | `GET /events/{id}/lists/{key}/export` | `events:read` (confidential lists: `health:read`) |
| Event folder at once | `download_event_folder` | `GET /events/{id}/folder` | `events:read` and `health:read` |
| Event folder from the background | `download_event_folder_job` | `GET /event-folder/jobs/{id}/download` | `events:read` and `health:read` |
| Receipt file of a booking (also of supplier invoices and expense claims) | `download_receipt` | `GET /accounting/bookings/{id}/receipt` | `finance:read` |
| Letters PDF at once (parts of 40) | `download_letters_part` | `GET /letters/pdf` | `mail:read` or `finance:read` |
| Letters PDF or labels from the background | `download_letters_pdf` | `GET /letters/jobs/{id}/download` | `mail:read` or `finance:read` |
| Address labels | `download_labels` | `GET /labels` | `people:read` (labels of the letters: also `mail:read` or `finance:read`) |

**The answer.** The result of the tool has two parts: first a text with the data of the file, then the file itself as an
*embedded resource* of MCP (content type `resource`, part of every protocol version the server speaks: 2025-06-18,
2025-11-25 and 2026-07-28). Its `uri` is the address of the same file in the REST API. A CSV comes as text (without the
mark for spreadsheet programs at its start), every other file as base64 (`blob`). The headers of the letters and labels
come along (`letters_total`, `letters_parts`, `labels_total`, `labels_parts`, `labels_missing`). Example:

```text
export_event_list {"id": "ev_7Kq2", "key": "bus", "format": "csv"}
→ content[0] text:     {"data": {"file_name": "Camp-2027-Bus.csv", "content_type": "text/csv", "size": 1840,
                        "encoding": "text", "uri": "https://your-kasmin.example/api/v1/events/ev_7Kq2/lists/bus/export?format=csv"}}
→ content[1] resource: {"uri": "…/lists/bus/export?format=csv", "mimeType": "text/csv", "text": "Name;Stop;…"}

download_invoice_pdf {"id": 812}
→ content[0] text:     {"data": {"file_name": "invoice-2027-0042.pdf", "content_type": "application/pdf", "size": 48213,
                        "encoding": "base64", "uri": "https://your-kasmin.example/api/v1/invoices/812/pdf"}}
→ content[1] resource: {"uri": "…/invoices/812/pdf", "mimeType": "application/pdf", "blob": "JVBERi0xLjQK…"}
```

How the assistant shows the file depends on the MCP client: many pass a PDF or a picture on to the model or offer it for
saving; a client that does not know embedded resources shows only the text.

**At most 8 MB.** The file, its base64 and the JSON of the answer are in memory at once – about five times the file in
the worst case. 8 MB therefore stay within the 128 MB of a small web hosting (measured: a document of 8 MB over MCP takes
the process to about 42 MB). A larger file is refused **before** it is read into memory – a file from the disk by its
size, a streamed one (documents, receipts) in pieces of 64 KB that are dropped once it is too large – with the size and
the REST address, which streams it:

```text
download_event_document {"id": 31}
→ error: "The file has 9.6 MB, more than MCP hands over (8.0 MB): download it via REST
          (GET https://your-kasmin.example/api/v1/event-documents/31/download) or in the admin interface."
```

The uploads themselves are smaller anyway: documents of an event and receipts up to 10 MB, the letters PDF in parts of
40 letters (about 2 MB), labels in parts of 200.

**Data protection: the file goes to the provider of the assistant.** Everything in a file – names, addresses, amounts,
and in the event folder and the confidential lists health data – goes through the assistant to its provider,
as the rows of `get_event_list` do. The rules for health data apply unchanged: the event folder and the confidential lists
need `health:read`, the switch *Health data* of the token **and** the setting *AI processing* = *All data*;
with *Non-confidential data* they are refused (on REST as well, for a token for AI assistants), with *No AI processing*
MCP is closed. A document of an event or a receipt can hold anything that was uploaded – Kasmin does not look into it:
give the token `events:read` or `finance:read` only if that is acceptable. The descriptions of the tools tell the
assistant to download a file only when the human asks for it.

### What an assistant cannot do

The limits below belong to the **token**, not to MCP: a token with the switch *May be used by AI assistants* meets them in
the REST API just the same (see [Parity](#parity-of-rest-and-mcp-special-rights)).

**An assistant cannot switch an approval off.** `automations:write` alone allows `update_automation` to
change the name, trigger and settings of an automation and to switch it on or off. A token for AI assistants without
`approvals:decide` is refused (403) when it tries to

- change who approves and when: `mode`, `max_items`, `approvals_needed` or `approver_roles` – also for a new
  automation: `create_automation` without these fields creates an automation that is switched off and asks the
  approvers before every run (mode *confirm*). Deleting an own automation and creating it again is therefore no
  way around an approval;
- change the trigger or the settings of an automation in the mode *automatic* (it runs without approval), or
  switch such an automation on. Switching off and renaming stay possible;
- change the setting `mailing_approval_above` (from how many recipients a mailing needs an approval) or
  `expense_four_eyes` (approval of expense claims by a second person) with `update_settings`;
- give or take a role (`assign_role`, `remove_role`, `assign_group_role`, `remove_group_role`, members of a group with
  roles): a role can make somebody an approver or open the admin interface. The tools are only offered with `roles:write`
  **and** `approvals:decide`. The role *administrator* can never be given or taken with a token;
- give a supplier or a person an IBAN or another one (`create_organisation`, `update_organisation`, `create_expense_claim`, and
  `merge_duplicates` when the kept person takes the IBAN of the duplicate):
  the IBAN decides where money goes;
- lock a login or lift the lock (`lock_login`, `unlock_login`): an assistant must not lock somebody out on its own. The two
  tools are only offered with `logins:write` **and** `approvals:decide`, and the assistant is told to act only on the explicit
  wish of a human.

A token for AI assistants also creates no webhook, gives none a new address or signing secret, and does not see the reason
of a login lock (free text of an administrator).

**Money is released only with `approvals:decide`** – for every token: `approve_expense_claim` (and taking the approval back, `cancel_expense_claim_approval`),
`pay_expense_claims` (and cancelling a cash payout, `cancel_cash_payout`), `pay_supplier_invoice(s)` are offered and allowed only with `finance:write` **and** `approvals:decide`;
`book_outgoing_payment` with `kind` `supplier_invoice`, `expense_claims`, `refund` or `overpaid` needs it as well; so does `mark_refund_done`; booking deposits into the result is a
decision about money too: `write_off_deferrals` is offered only with it, and `cancel_event` with `deposits_into_result` needs it. **SEPA files need `finance:sepa`**, which a human
gives a token when creating it: without it `pay_expense_claims` from a bank account only records the payout as *already
transferred* (a day up to today) and `way` `sepa` is refused (403), as is `pay_supplier_invoice(s)` with `sepa`. The assistant is told to make a file only on the
explicit wish of the human. Booking back a payout that came back (`return_expense_payout`) and ignoring an incoming
payment (`ignore_payment`) release no money and need `finance:write` only, like `reverse_supplier_payment` and
`ignore_outgoing_payment`; a claim that is approved again after a return needs `approvals:decide` to be paid out anew.

**Health data follow the token and the setting "AI processing allowed".** `health:read` and `health:write`
count only with the switch *Health data* of the token, and for a token for AI assistants only while the setting is
"All data". Otherwise

- `get_event_list` refuses the confidential lists (emergency contacts, changes, own lists with health data), and `list_event_lists` does not name them;
- `get_emergency_contacts` and `save_emergency_contacts` are refused;
- `start_event_folder_job`, `get_event_folder_job`, `continue_event_folder_job`, `download_event_folder_job` and `download_event_folder` are
  not offered, `export_event_list` refuses the confidential lists, and an event folder an assistant started fails at its next
  block;
- `get_person_form` leaves out the answers to confidential questions (their fields are named in `hidden`), and
  `update_person_form` refuses to write them;
- `export_person_data` is refused when the export holds answers to confidential questions or emergency contacts
  the person entered;
- `list_public_submissions` never shows answers to confidential questions, with any setting.

With the switch and "All data" the scopes count, and every read of confidential data is recorded in the audit log.

**The accounting asks twice.** `reopen_period` is refused without `confirm` `true` and names the periods that would be
reopened with it; `delete_cost_center` deletes bookings only with `confirm_count`, the number of these bookings. The
assistant is told to show the human `close_period_preview` before `close_period` and the lines before `create_booking`;
`close_period`, `reopen_period`, `reverse_booking` and the deleting tools are marked destructive.

**Things that cannot be undone need their own scope and a human.** `anonymise_person` needs `privacy:write`
(nothing else includes it), and the assistant is told to call it with `preview` first and to act only after the
approval of a human; the same holds for `merge_duplicates`, `cancel_invoice`, `issue_invoice` and the tools that
delete.

Requirements:

1. *Administration → Global settings → AI assistants*: **AI processing allowed** must not be "None" (with "None" a token for
   AI assistants is refused in the REST API as well). With "Non-confidential data", health data stay unavailable
   to it even with the scope `health:read` and the switch *Health data*.
   Only allow what your privacy policy and a data processing agreement with the AI provider cover.
2. A token with **May be used by AI assistants (MCP)** switched on, and only the scopes the assistant needs (and the switch
   *Health data* only if it has to read them).
   The assistant only sees the tools its scopes allow.

Example configuration of an MCP client (the exact format depends on the client):

```json
{
  "mcpServers": {
    "kasmin": {
      "type": "http",
      "url": "https://your-kasmin.example/mcp",
      "headers": { "Authorization": "Bearer kas_…" }
    }
  }
}
```

Recommendation: give an AI assistant `automations:run` but not `approvals:decide` – it can prepare runs, the
approvers decide by e-mail – and leave *Send mails only after approval* on: then no mail leaves Kasmin that nobody has read. Give it `automations:write` only if it should set up automations; without
`approvals:decide` the approvals stay as they are and no money is released. Give `finance:write`, `finance:sepa`, `privacy:write`, `settings:write`,
`roles:write` and `logins:write` only for the task at hand and with an expiry date: with them an assistant can issue and cancel
invoices, anonymise people, change settings and lock logins without a second person.


## Parity of REST and MCP: special rights

A token decides the same on both ways: every check sits in the REST API and depends on the **token** – its
scopes and its switches –, never on whether the request came through MCP. An MCP tool only passes the call on:

```
 AI assistant ──tools/call──► MCP endpoint /mcp ──► tool (passes the call on, checks nothing)
                                                       │ same token, marked "mcp" for the audit log
 integration ─────────────────────────────────────────► REST API /api/v1 ──► checks: scopes, switches of the token
                                                                              │
                                                       same answer: 200 / 403 / 422 … with the same message
```

The tool turns a refusal into an error with the status and the answer, e.g. `HTTP 403: {"message":"A token for AI assistants
needs the scope approvals:decide to give or take roles."}` – the same message the REST API gives to the same token. The
way only shows in the audit log (actor type `mcp` or `api`). A test (`tests/Feature/Api/RestMcpParityTest.php`) calls
every tool via MCP, sends the REST request the tool made again directly with the same token, and compares status and reason
– new tools are part of it without a change. It also reads every file of the application: only the audit log may ask how a
request came in, and a tool contains no check of its own.

What needs more than the scope of the area:

| Action | Scopes for every token | In addition for a token for AI assistants |
|---|---|---|
| Approve an expense claim, pay out expense claims, pay supplier invoices (also by booking an outgoing line of the bank statement as their payment) | `finance:write` **and** `approvals:decide` | – |
| Take back the approval of an expense claim (`cancel_expense_claim_approval`), cancel a cash payout (`cancel_cash_payout`) – the same rule as approving and paying out | `finance:write` **and** `approvals:decide` | – |
| Pay out expense claims already transferred or in cash (`way` `transferred` / `cash`; without `finance:sepa` and without `way` a payout from a bank account is recorded as already transferred) | `finance:write` **and** `approvals:decide` | – |
| SEPA file (`sepa_xml`) of a payout or supplier payment (`way` `sepa`, `sepa` true) | `finance:write`, `approvals:decide` **and** `finance:sepa` (`403` without it) | – |
| Book back a payout that came back, ignore an incoming payment – they release no money | `finance:write` | – |
| Mark a refund as done (`POST /refunds/{id}/done`, `mark_refund_done`, or an outgoing line booked as `refund`), book money paid too much (an outgoing line booked as `overpaid`) – money left the account | `finance:write` **and** `approvals:decide` | – |
| Book deposits into the result: when cancelling an event (`POST /events/{id}/cancel` with `deposits_into_result`, MCP `cancel_event`) or on the page *Deposits* (`POST /accounting/deferrals/{event}/write-off`, MCP `write_off_deferrals`) – a decision about money, final | `events:write` (cancelling), `finance:write` **and** `approvals:decide` (cancelling without deposits: `events:write`) | – |
| Switch cost centres on later (`GET\|POST /accounting/cost-centers/switch-on`, MCP `cost_centers_switch_on_preview`, `switch_on_cost_centers`) – a global setting; moves booking lines, no money | `settings:write` (not `finance:write`) | – |
| Delete an event series with `into` (`GET /event-series/{id}/deletion`, `DELETE /event-series/{id}`, MCP `preview_event_series_deletion`, `delete_event_series`) – moves booking lines onto the new cost centre, no money | `events:write` | – |
| Read or change health data | `health:read` / `health:write` **and** the switch *Health data* | "AI processing allowed" = "All data" |
| Switch "Use accounting" | `settings:write` **or** `finance:write` | – |
| Give or take roles (also through a group with roles) | `roles:write` | `approvals:decide` |
| Lock a login, lift the lock | `logins:write` | `approvals:decide` |
| Give a supplier or a person an IBAN or another one | `finance:write` (merging duplicates: `people:write`) | `approvals:decide` |
| Change who approves an automation, or one that runs without approval | `automations:write` | `approvals:decide` |
| Change `mailing_approval_above`, `expense_four_eyes` | `settings:write` | `approvals:decide` |
| Approve or discard a mail that waits (`POST /held-mails/{id}/approve`, MCP `approve_held_mail`) | `mail:write` **and** `approvals:decide` | – |
| Create a webhook, give it a new address or secret | `settings:write` | not possible |
| Read the reason of a login lock | `people:read` (in the audit log: `audit:read`) | not shown (`null`, also in the audit log) |
| Use the token at all | – | "AI processing allowed" not "None" |
| Retention periods and the other [settings of the admin interface only](#settings-only-in-the-admin-interface) | read: `settings:write` (retention of receipts and IBAN copies) | – |

Example: the treasurer creates the token *Assistant* with `finance:read`, `finance:write` and the switch *May be used by AI
assistants*. The assistant may enter a claim of 61.70 € for Kim (`create_expense_claim`, 201), but
`approve_expense_claim` is not offered, and an integration that uses the same token for `POST /expense-claims/12/approve`
gets `403` *"Releasing money needs the scope approvals:decide in addition to finance:write: approving an expense claim."* The
treasurer approves in the admin interface, or creates a second token with `approvals:decide` for a person-controlled
integration. If that integration should also get the SEPA file of the payout, its token needs `finance:sepa`; without it,
`POST /expense-claims/pay` from the bank account only records the payout (as already transferred, a day up
to today), which fits when the money was
already transferred in online banking.

## Webhooks

*Administration → Webhooks* (administrators): Kasmin calls your HTTPS address when something happens. Events:
`participation.created`, `participation.status_changed`, `person.created`, `invoice.issued`, `invoice.paid`,
`payment.received`, `form.confirmed`, `automation.approval_requested`, `automation.run_finished`, `import.finished`.

Each call is a `POST` with JSON (`event`, `occurred_at`, `data`, `delivery`) and the headers `X-Kasmin-Event`,
`X-Kasmin-Delivery`, `X-Kasmin-Timestamp` and `X-Kasmin-Signature: sha256=<HMAC-SHA256 of "timestamp.body" with
the secret>`. Check the signature and reject old timestamps (e.g. older than 5 minutes):

```php
$expected = 'sha256='.hash_hmac('sha256', $_SERVER['HTTP_X_KASMIN_TIMESTAMP'].'.'.$body, $secret);
$valid = hash_equals($expected, $_SERVER['HTTP_X_KASMIN_SIGNATURE'])
    && abs(time() - (int) $_SERVER['HTTP_X_KASMIN_TIMESTAMP']) < 300;
```

Answer with a 2xx status. Failed deliveries are retried after 1, 5, 30, 120 and 720 minutes; the delivery log
shows every attempt and allows sending again. Payloads contain no health data.

## Templates and automations as files

```
php artisan kasmin:config:export kasmin-config.json         # templates and automations
php artisan kasmin:config:import kasmin-config.json --dry-run
php artisan kasmin:config:import kasmin-config.json [--update]
```

Import creates what is missing and leaves existing entries alone unless `--update` is given (templates then get a
new version). Templates are checked with the template sandbox first; imported automations are switched off. The file
matches templates and automations by their internal key, which is the same in every installation for the standard
ones and is never shown in the admin interface.

## Parity: interface, REST and MCP

Legend: yes / part / no / n/a (deliberately interface only). MCP tools call the REST API, so MCP can never do more
than REST; what REST offers and MCP deliberately does not (files, webhook secrets) is listed in the MCP section.

| Area | Browser | REST | MCP | Gap |
|---|---|---|---|---|
| People: search, read, create, change | yes | yes | yes | – |
| Contact data, the legal guardian | yes | yes | yes | – |
| Login of a person: status, early login of a child, emergency lock | yes | yes (lock with `logins:write`; lock and unlock: a token for AI assistants also needs approvals:decide) | yes (as REST) | – |
| Changing the legal guardian, address, emergency contacts | yes | yes (emergency contacts need health:read) | yes (as REST; a token for AI assistants only with "All data") | – |
| Duplicates: list, merge, dismiss | yes | yes | yes | – |
| Memberships of a person (assign type) | yes | yes | yes | – |
| Membership for the duration of an event (type per role, consent), member discount of a role | yes | yes | yes | – |
| Membership types | yes | yes | yes | – |
| Custom fields: fields, values, filter, automatic numbers | yes | yes | yes | – |
| Saving the key of the installation | yes | no | no | n/a: deliberately interface only (see [System](system.md#why-not-in-the-rest-api-or-mcp)) |
| Roles: list, assign to a person | yes | yes (not the role administrator; a token for AI assistants also needs approvals:decide) | yes (as REST) | – |
| Roles of groups (not administrator) | yes | yes (a token for AI assistants also needs approvals:decide) | yes (as REST) | – |
| Newsletter: settings, subscribers, subscribe a person | yes | yes | yes | – |
| Groups, members | yes | yes | yes | – |
| Group waitlist | yes | no | no | both |
| Event series, event templates | yes | yes | yes | – |
| Organiser, right to create own events | yes | yes (a token is an administrator: any person) | yes | the switch of a role only in the interface, like all of its permissions |
| Recurring dates: repeat, change for several dates, new rule, single events | yes | yes | yes | – |
| Calendar feeds, list of dates for websites | yes | yes (addresses; the personal link: status and revoke) | yes (as REST) | n/a: the personal address is made only by the person in the portal |
| Events: basic data, roles | yes | yes | yes | – |
| Events: cancel, take place after all | yes | yes (`POST /events/{id}/cancel` with the deposits; `POST /events/{id}/reinstate`; a `PATCH /events/{id}` of the status to or from `cancelled` is refused) | yes (`cancel_event`, `reinstate_event`) | – |
| Events: seats of the bus | yes | yes | yes | – |
| Events: prices, instalments, documents | yes | yes (image in the interface) | part (documents: list, download and delete) | MCP: uploading documents |
| Registration, participants, bus | yes | yes | yes | – |
| Offers, reserve places, priority and skipping on the waitlist | yes | yes (the reasons are only written, not read) | yes (as REST) | – |
| Groups, rooms, duties of an event | yes | yes | yes | – |
| Lists of an event (participants, attendance list, bus, kitchen …) | yes | yes (JSON and files; health lists need health:read) | yes (JSON and files; health lists as REST, a token for AI assistants only with "All data") | – |
| Confirmation of participation (PDF) | yes | no | no | REST |
| Forms: definition | yes | yes | yes | – |
| Forms: answers of a person | yes | yes | yes (confidential answers as REST, a token for AI assistants only with "All data") | – |
| Public forms and their submissions | yes | part (read, accept, reject) | part (as REST) | REST and MCP: creating and changing a public form |
| Invoices: list, read, PDF, record payment | yes | yes | yes | – |
| Invoices: issue, send, cancel/credit note, single invoice | yes | yes | yes | – |
| Reduced place | yes | yes (also needs `finance:write`) | yes (as REST) | – |
| Invoices to organisations of the address book (single invoice, its invoices and credits) | yes | yes | yes | – |
| Payments: list, bank import, assign | yes | part (list, bank import, assign) | part (as REST; bank import as CSV) | REST and MCP: split, use a credit |
| Refunds, credits | yes | yes | yes | – |
| Invoice archive | yes | yes (read; import in the interface) | yes (read) | – |
| Accounting: chart of accounts, cost centres, funds, fund transfers | yes | yes | yes | – |
| Accounting: periods, allocation keys, closing, reopening | yes | yes | yes | – |
| Accounting: bookings (type in, reverse), journal | yes | yes (receipt file as a download) | yes (receipt file up to 8 MB) | MCP: uploading a receipt |
| Accounting: bank and cash accounts, reports | yes | yes (JSON, CSV, XLSX, PDF) | yes (table) | n/a for MCP: files |
| Accounting: report pack, export for the tax adviser | yes | yes (JSON, PDF, CSV) | yes (tables) | n/a for MCP: files |
| Accounting: switches (use accounting, cost centres, funds), four-eyes principle of expense claims, retention of receipts and IBAN copies | yes | yes (`use_accounting` alone also with `finance:write`; switching cost centres on later with `POST /accounting/cost-centers/switch-on`; four-eyes: a token for AI assistants also needs `approvals:decide`; retention periods read only) | yes (as REST: `update_settings`, `switch_on_cost_centers`) | REST and MCP: retention periods (deliberately interface only, Q42) |
| Accounting: budgets (per cost centre and per account, taken over from the previous period), the period of a booked day | yes | yes | yes | – |
| Accounting: deposits (list, hold, book into the result) | yes | yes (book into the result: also `approvals:decide`) | yes (as REST) | – |
| Payments not assigned yet: book on another account, ignore | yes | yes (`POST /payments/{id}/book-elsewhere`, `POST /payments/{id}/ignore`) | yes (as REST) | – |
| Expense claims | yes | yes (no receipt files; SEPA file as text with `finance:sepa`) | yes (as REST, IBAN masked) | MCP: no files |
| Address book (organisations), supplier invoices | yes | yes (no invoice files; SEPA file as text with `finance:sepa`) | yes (as REST, IBAN masked) | REST and MCP: invoice file, changing the due date |
| Fixed assets, depreciation | yes | yes | yes | – |
| Outgoing payments of the bank statement: match, book, ignore, not on the statement | yes | yes | yes | – |
| Mail templates: read, preview, create, change | yes | yes | yes | – |
| Mail template versions, restore | yes | yes | yes | – |
| Mailings: create, change, delete, attach files, prepare, release | yes | yes | yes | – |
| Sent mails, undeliverable addresses | yes | yes | yes | – |
| Mails that wait for an approval: list, approve, discard | yes | yes (deciding also needs approvals:decide) | yes (as REST) | – |
| Letters for people without e-mail (To print), address labels | yes | yes (letters, PDF, mark as printed, labels as PDF; the PDF in the background with its own call to mark it) | part (list, mark as printed; the PDF in the background: start, status, continue, download up to 8 MB, mark as printed) | n/a for MCP: the files of `GET /letters/pdf` and `GET /labels` |
| Mail accounts, sender profiles | yes | part (sender profiles) | part (sender profiles) | n/a for accounts and passwords |
| Automations: read, change, preview, run, approvals | yes | yes | yes | – |
| Own automations: create, delete | yes | yes (approval settings: a token for AI assistants also needs approvals:decide) | yes (as REST) | – |
| Copy an event with its participants (with a preview), schedule of an event | yes | yes | yes | – |
| Import of people | yes | yes | yes | – |
| Statistics, dashboard figures | yes | yes | yes | – |
| Settings | yes | yes (mailing_approval_above: a token for AI assistants also needs approvals:decide; settings that delete something or redirect money or data only in the interface) | yes (as REST) | – |
| Audit log (with the categories and their filter) | yes | yes | yes | – |
| Consents, deletion requests, data export, anonymise | yes | yes (retention run in the interface) | yes (export with health data as REST; a token for AI assistants only with "All data") | – |
| Notifications (own subscriptions) | yes | n/a (interface only) | no | personal to the person who is logged in |
| Webhooks | yes | yes | part (list, rename, events, switch, delete) | n/a for MCP: creating, address and signing secret (deliberately not for an assistant) |
| API tokens, system status, backups, update, upgrade | yes | no | no | n/a (deliberately interface only) |
| Portal (own data, children, safety sheet) | yes | n/a | n/a | decided: the API is for administrative use only |
