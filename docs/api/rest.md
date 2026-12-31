# REST API

## What is it for?

The REST API lets a script, a website or another program do what an administrator does in the admin interface: read and change
people, events, invoices, bookings and more. An endpoint calls the same function as the page, so mails, audit entries and rules are
the same. Access is by [API token](tokens.md); three worked calls are in [Examples](examples.md).

## Basics

- Base URL `https://your-kasmin.example/api/v1`, header `Authorization: Bearer kas_…`, JSON in and out.
- The full description of every endpoint, parameter and answer is served by your installation: `/docs/api` (readable) and
  `/docs/api.json` (OpenAPI 3.1). This page gives the rules and an overview of what exists.
- A token acts for the administrator who created it and only with its scopes. It stops working when that person loses the
  administrator role or may no longer log in. There is no API for legal guardians or other portal users.
- Limit: 120 requests per minute per token (`429` above).
- `GET /me` shows the token in use: name, scopes, expiry and the person it acts for, and `features` – which functions are switched on
  (`accounting`, `cost_centers`, `funds`, `budgets`, `expenses`, `balance_sheet`, `letters`, `children`, `webhooks`; what is off answers `409`), the level
  `ai_processing` and `hold_mails` of the token.
- Answers: `201` for creating; `200` when the entry already existed (adding a member who is one already) and nothing changed; `422` with a
  `message` where the admin interface would refuse; `403` for a missing scope; `404` for something that does not exist;
  `409` while a feature is switched off (accounting, expense claims, letters, budgets, webhooks) or an import is running.
- **Pages:** long lists (`/people`, `/events`, `/invoices`, `/payments`, `/refunds`, `/invoice-archive`, `/accounting/bookings`,
  `/automation-runs`, `/outgoing-mails`, `/public-submissions`, `/consents`) take `page` and `per_page` (default 50, at most 200) and
  answer with `meta` (`total`, `page`, `last_page`). Newest first, people by name.
- **Repeating safely:** send `Idempotency-Key: <your unique key>` with a write request. The same request within 24 hours is not carried
  out again; you get the first answer with `Idempotent-Replayed: true`. The same key with another request answers `422`, while the first
  is still running `409`.
- **Dangerous actions need a human:** starting an automation (invoice runs, mailings …) creates an approval request unless the token has
  `approvals:decide`.
- **Removed fields:** a field the admin interface no longer has is refused with `422`, whatever its value, and nothing of the request is
  done: `errors` names it as no longer supported, with what to do instead (`"roles.0.role_discount": ["role_discount is no longer
  supported: give the role its lower price (price)."]`). It is never ignored, so an older script does not silently get something
  else. The OpenAPI description lists these fields per endpoint; answers never contain them.

### Ids and names

People and events have a public id (a ULID); everything else has a number. Membership types, roles, forms, mail templates, automations,
accounts, cost centres, funds, periods and the instalments of a payment plan can be named by **id or exact name** (case and spaces at
the ends do not matter). A number is taken as an id first. A name that several records have answers `422`: use the id. Nothing found:
`404` in a path, `422` in a field.

### Amounts, dates and times

- **Amounts** are in the currency of the installation, at most two decimals, as number or string (`120`, `120.5`, `"120.50"`). More
  decimals are refused (`422`), never rounded.
- **Dates** are `YYYY-MM-DD`. **Points in time** in answers are ISO 8601 with the offset of the time zone of the settings
  (`2027-07-06T19:00:00+02:00`; readable as `timezone` in `GET /settings`). In requests a time with an offset or `Z` is taken as it is, one
  without (`2027-07-06 19:00`) is local time. In the hour skipped in spring the later time counts, in the doubled hour of autumn the
  second one; send an offset to be exact.

### Choices in forms and custom fields

A choice is stored by its **id**; reading shows `{"option": 12, "label": "Vegan"}`. Writing accepts the id, the exact label, or the object
read before (`label` is then ignored); a choice with a text is `{"option": 15, "text": "nuts"}`; several choices are a list; no answer is `null`.
A number is an id, a text a label (send `"42"` for a shoe size). A choice that is no longer offered is accepted only for a person who has it.
To change the choices of a field, send the **whole list in its order**: entries with an `id` keep that choice (a new label renames it), entries
without one take the choice with that label or create one, choices not listed are deleted (or no longer offered when answers exist).
Without `choices` they stay as they are.

## More request bodies

<details>
<summary>Four typical write calls</summary>

```text
POST /people/01JA…/memberships
{"type": "Regular member", "starts_on": "2027-01-01"}

POST /invoices                      (a single invoice as a draft; then POST /invoices/{number}/issue)
{"payer": "01JA…", "lines": [{"description": "Songbook", "amount": 15, "revenue_account": "Sales"}]}

POST /accounting/bookings
{"date": "2027-03-01", "text": "Shop", "lines": [{"account": "Food", "debit": 30},
 {"account": "Material", "debit": 12.5}, {"account": "Cash", "credit": 42.5}]}

POST /events/01JP…/cancel           (dry run first: nothing changes, the answer counts mails and open invoices)
{"confirm": true, "dry_run": true}
```

</details>

## What exists

Scopes are named per area (see [Tokens](tokens.md)); `{id}` stands for the id, number or name. Where a name is given as `{name}`, id or exact name works.
Every route is listed here; behaviour that is not obvious is noted.

### Account

`GET /me` · `GET|PATCH /settings` (`settings:write`; see [Settings only in the admin interface](#settings-only-in-the-admin-interface))
· `GET /audit` (`audit:read`; filters `category`, `action` as prefix, `actor_type`, `from`, `to`; a date alone in `to` includes that whole local day;
only the categories whose area the token reads: `people:read` for people, forms and privacy, `events:read`, `health:read`, `finance:read`,
`mail:read`, `automations:read`, `settings:write` for security and system; naming another category answers `403`)
· `GET /system/updates` (`audit:read`; the update history).

### People (`people:read` / `people:write`)

- `GET|POST /people`, `GET|PATCH /people/{id}`: search with `search`, `group`, `updated_since`, `age_from`, `age_to`, `age_on`, `newsletter`,
  `events_min`, `events_max`, `events_series`, `events_kind`, `field` with `field_value` or `field_from`/`field_to`, the filters of the list of
  people (`membership` `running`/`future`/`ended`/`none` on `member_on` or from `member_on` to `member_until`, `membership_type`,
  `membership_kind`, `member_years_min`, `children`, `guardians`, `reach` `post`/`email`/`unreachable`, `overlaps`) and `source` with
  `source_id` (the people an import made of these rows). Every person has `membership` (`status`, `day`, `joined_on`, `left_on`, worked out from
  the memberships); one person also `sources`. `POST` takes the fields of one import row, `email`, `mobile`, `country` (ISO 3166-1) and
  custom fields as `fields`; it is recorded as an import of the source `api` that can be rolled back. `membership_type` with
  `membership_start` and `membership_end` (or a history in `memberships`) creates the membership without a joining fee. Every person has
  one e-mail address, which is also the login: another person's address answers `422`, a confirmed address is changed by the person in the
  portal, and a token never gives a person with an admin role a new address.
- Change several: `POST /people/change` (`people`: up to 200 ids, `postal_mail`, `fields`, `dry_run`) – as *Change* in the list of people: only
  custom fields of the kinds text, number, date and choice of the area people, never unique ones; the answer has `changed` and `refused`
  (reason and names).
- Postal codes: `GET /places?country=AT&postal_code=3400` (the places of a postal code) or `?country=AT&city=Kloster` (the postal codes of a place) for
  Austria, Germany, Switzerland and Liechtenstein, at most 50, with the `source` of the data; only a help, an address may have another place.
- Legal guardian (one per child): `GET|POST /people/{id}/guardians`, `PUT /people/{id}/guardian` (change; the old guardianship ends yesterday),
  `DELETE /people/{id}/guardians/{guardian}`. Emergency contacts (also need `health:read` / `health:write`):
  `GET|PUT /people/{id}/emergency-contacts`.
- Memberships: `GET|POST /people/{id}/memberships`, `PATCH|DELETE /people/{id}/memberships/{number}`, `POST /memberships/end` (many people at once). A new
  membership of another type ends the running one the day before. `PATCH` corrects the days and the `type`; a membership for the duration of
  an event follows its registration (`422`). `fee_paid_until` (`POST`, `PATCH`, also `POST /people`; a year from 1900 to next year, `null`
  removes it): the last year whose fee was paid in the system used before – the fee runs leave it and every earlier year out. Types: `GET|POST /membership-types`, `PATCH /membership-types/{type}`.
- Roles (read `people:read`, change `roles:write`; never the role administrator): `GET /roles`, `GET|POST /people/{id}/roles`,
  `DELETE /people/{id}/roles/{number}`.
- Login (`people:read`; lock and unlock need `logins:write`): `GET /people/{id}/login`, `POST /people/{id}/login/lock` (`reason`, required),
  `POST /people/{id}/login/unlock`. The own login and the last administrator cannot be locked.
- Custom fields: `GET|POST /person-fields`, `PATCH|DELETE /person-fields/{field}` (`settings:write`; deleting a field with values needs
  `"confirm": true`), `GET|PATCH /people/{id}/fields` (`{"values": {"Member number": "M-0042"}}`, all checked first), `POST /person-fields/{field}/numbers`
  (next automatic numbers), sections `GET|POST /person-field-sections`, `PATCH|DELETE /person-field-sections/{section}`, fixed fields
  `GET /person-core-fields`, `PATCH /person-core-fields/{key}`. A field of the area *health* or *finance* also needs that area's scope.
- Duplicates: `GET /duplicates`, `POST /duplicates/merge` (cannot be undone), `POST /duplicates/dismiss`.
- Groups: `GET|POST /groups`, `GET|PATCH|DELETE /groups/{group}`, `POST /groups/{group}/members` (`person`, or `people` with up to 1000 ids),
  `DELETE /groups/{group}/members/{person}`.
  Groups with rules have `kind` `dynamic` and a `filter` (blocks with `match` `all`/`any`, `rules`, `not`; fields `age`, `events`, `membership`, `role`,
  `group`, `newsletter`, `person_field`; at most three levels and 50 rules). Deleting a group that forms are only for answers `409` naming them;
  send `confirm=true` to go on.
- Forms: `GET /forms`, `GET|PUT /forms/{form}/definition` (`PUT` needs `settings:write`; `?ids=0` gives the same file as *Export*),
  `GET /people/{id}/forms`, `GET|PATCH /people/{id}/forms/{form}` (confidential answers need `health:read` / `health:write`).
- Newsletter: `GET|PATCH /newsletter` (`settings:write`), `GET /newsletter/subscribers`, `GET|PUT /people/{id}/newsletter`.
- Import (`import:write`): `GET /imports`, `POST /imports/people/preview`, `POST /imports/people/families`, `POST /imports/people`,
  `POST /imports/{number}/continue`, `POST /imports/{number}/rollback`, `GET /imports/{number}/people` (also `people:read`: the person id of every
  `source_id`). Custom fields are columns `field:<key, id or name>`; the description of the dry run lists every column. The dry run answers a
  `preview_id` (kept 24 hours for the token): `POST /imports/people` takes it instead of the rows, and a dry run that ran out of time
  (`complete` `false`) goes on with `preview_id` and `from`; `only_problems` and `limit` shorten the answer. A long import works in blocks:
  `POST /imports/people` answers `202` with `status` `running`; call `continue` until it answers `200` (the cron job also goes on by itself).
  One import at a time: another `POST` answers `409`.
- Public forms (read, accept, reject): `GET /public-forms`, `GET /public-submissions`, `POST /public-submissions/{number}/accept`,
  `POST /public-submissions/{number}/reject`.
- Privacy: `GET /consents`, `GET /deletion-requests` (`audit:read`), `GET /people/{id}/export` (`audit:read` and `people:read`; `health:read` with health data, `finance:read` with invoices; logged),
  `POST /people/{id}/anonymise` (`privacy:write`; `preview` `true` changes nothing; cannot be undone).

### Events (`events:read` / `events:write`)

- Events: `GET|POST /events`, `GET|PATCH /events/{id}` with the fields of the event form: dates, status, place, `organiser`, registration window, `roles`,
  `bus_seats`, prices (`prices`, `sibling_*`, `cancellation_fee`) and the payment plan (`installments`). Roles and instalments are lists: an
  entry with an `id` changes it, one without creates or takes the same name, entries not listed are removed (an instalment with invoices
  cannot be removed). The image is set in the admin interface.
- `POST /events` with `template` or `copy_of` (plus `title`, `starts_at`) copies an event; `take_over`, `take_over_also`, `take_over_not`,
  `send_confirmation` and `dry_run` decide who comes along (needs `events:read` too). The answer or the dry run lists each person with
  `result` (`place`, `waitlist`, `left_out`) and the `reason`.
- `POST /events/{id}/cancel` needs `confirm: true`; `dry_run` shows registrations, mails and open invoices; `notify`, `cancel_registrations`
  and `deposits_into_result` (needs `finance:write` and `approvals:decide`) go with it. `POST /events/{id}/reinstate` takes a cancelled
  event back (no mail goes out). `PATCH` refuses to set or leave `cancelled`.
- Participants: `GET /events/{id}/participations`, `POST /events/{id}/registrations` (`person`, `role`, `membership_consent`;
  `quiet: true` for taking over history – no mails, any event status, with `status` set at once; only for the token of an administrator),
  `PATCH /participations/{number}` (`status`, `bus`, `priority`, `price` for a reduced place – also needs `finance:write`),
  `POST /events/{id}/participations/change` (`participations` – at most 500 –, `status` and/or `bus`, `dry_run`; answers `changed` and
  `refused` with the reason per registration; the same rules as *Change several* in the admin interface),
  `POST /events/{id}/offers` (`people`, `role`, `until`, `reason`; `dry_run`), `POST /participations/{number}/reserve-place`,
  `POST /events/{id}/reserve-places/release`.
- `GET /events/{id}/schedule`, `GET /event-series`, `POST /event-series`, `PATCH|DELETE /event-series/{number}` (`DELETE` with `into`),
  templates `GET|POST /event-templates`, `PATCH|DELETE /event-templates/{template}`.
- Documents: `GET|POST /events/{id}/documents` (`multipart/form-data`: `title`, `visibility`, `file`; PDF, JPEG or PNG up to 10 MB),
  `GET /event-documents/{number}/download`, `DELETE /event-documents/{number}`.
- Groups, rooms, duties: `GET|POST /events/{id}/divisions`, `DELETE /divisions/{number}`, `POST /divisions/{number}/propose`,
  `PUT /divisions/{number}/members/{participation}` (`unit`, or `null` to take out), `POST /divisions/{number}/units`,
  `PATCH|DELETE /units/{number}`.
- Recurring dates: `GET|POST /recurrences`, `GET|PATCH|DELETE /recurrences/{number}`, `POST /recurrences/{number}/apply`. Calendar feed addresses: `GET /calendar`.
- Lists: `GET /events/{id}/lists`, `GET /events/{id}/lists/{key}`, `GET /events/{id}/lists/{key}/export?format=pdf|xlsx|csv`. Confidential lists
  (emergency contacts, changes, confidential own lists) need `health:read`; every read is logged. Own lists: `GET /own-lists` (`events:read`),
  `POST /own-lists`, `PATCH|DELETE /own-lists/{list}` (`settings:write`).
- Event folder (PDF, one page per participant; `events:read` and `health:read`): `GET /events/{id}/folder` at once for up to 30
  participants (more: `422`, `too_large`), otherwise in the background: `POST /events/{id}/folder/jobs`, `GET /event-folder/jobs/{number}`,
  `POST /event-folder/jobs/{number}/continue`, `GET /event-folder/jobs/{number}/download` (`409` while it is made, `410` a day after it was finished).
- Reports: `GET /statistics` (members on `members_on`, or from `members_on` to `members_until`), `GET /statistics/age-groups` (also `people:read`),
  `GET /dashboard` (money figures only with `finance:read`).
- Arrangement of the dashboard: `GET /dashboard/layout` (`people:read`) gives the general area, the kinds of blocks and, only with `notes:read`, the
  personal area of the owner of the token (else `null`) – never that of somebody else. `PUT /dashboard/layout/{area}` sets a whole area, `general` (`settings:write`) or `personal`
  (`notes:write`): `blocks` is always the complete list, `{"standard": true}` restores the standard.

### Invoices and payments (`finance:read` / `finance:write`)

- Invoices: `GET /invoices` (`status` = `draft`, `issued`, `partially_paid`, `paid`, `cancelled`, `corrected` or `overdue`; `event`; `organisation`; `payer` – the
  public id of a person; `search` – in the number and the name of the payer), `GET /invoices/{number}`,
  `GET /invoices/{number}/pdf`. `POST /invoices` writes a single invoice as a draft (`payer` or `organisation`, `lines`). Then
  `POST /invoices/{number}/issue` (sends it unless `send` is `false`), `POST /invoices/{number}/send`, `POST /invoices/{number}/cancel`
  (`reason` required, makes a credit note), `POST /invoices/{number}/payments` (`amount`, `paid_on`, `method`; `quiet` `true`: no payment confirmation,
  for a payment of the past).
- Open invoices of the system used before: `POST /invoices/opening` takes one over with its old `number` (`422` when an invoice has it; an
  invoice of the archive with the number is replaced, its PDF kept), `issued_on` and `due_on`; the payer as `payer`, `organisation`, or `source` with `source_id` of the people import;
  `lines` (`description`, `amount`, optional `person` – for a fee the person with the membership, e.g. the child –, `membership_type` with `year`, `revenue_account`, `cost_center`); `paid` for a part
  paid there; the old PDF as `pdf` (multipart file or base64). Nothing is sent, the numbering stays, no income is booked (the open amount is
  a receivable of the opening). Every invoice answers `taken_over`, `paid_before` and `has_original_pdf`.
- Payments: `GET /payments` (`match`), `POST /bank-statements` (CSV or XLSX up to 10 MB, or `content`; send the same file again when the answer
  has `remaining`; `quiet` `true`: no payment confirmations, for a statement of the past), `POST /payments/{number}/assign`, `POST /payments/{number}/book-elsewhere` (accounting on), `POST /payments/{number}/ignore`.
- Refunds: `GET /refunds`, `POST /refunds/{number}/done` (needs `approvals:decide`), `POST /refunds/{number}/keep`. Old system: `GET /invoice-archive`.
- Templates (read only): `GET /document-templates`, `GET /document-templates/{id}`, `GET /document-templates/{id}/preview`.
- Address book: `GET|POST /organisations`, `GET|PATCH|DELETE /organisations/{organisation}`.
- Expense claims (while expense claims are in use): `GET|POST /expense-claims`, `POST /expense-claims/pay`, `POST /expense-claims/{id}/approve`,
  `POST /expense-claims/{id}/reject`, `POST /expense-claims/{id}/cancel-approval`, `POST /expense-claims/{id}/donate`, `POST /expense-claims/{id}/return`, `POST /expense-claims/{id}/cancel-cash-payout`. Approving and paying out need `approvals:decide`; a SEPA file
  (`way` `sepa`, in `sepa_xml`) also needs `finance:sepa`. Receipt files only in the interface. While a claim is submitted, `PATCH /expense-claims/{id}`
  changes `account`, `cost_center` or `event` (only what is given); `POST /expense-claims/change` does it for many (`claims`, see *Change several*).

### Accounting (`finance:read` / `finance:write`; `409` while *Use accounting* is off)

Paths start with `/accounting`. Accounts, cost centres, funds and periods are named by id or exact name (accounts also by number).

- Chart: `GET|POST /accounting/accounts`, `PATCH|DELETE /accounting/accounts/{account}`; groups `GET|POST /accounting/account-groups`,
  `PATCH|DELETE /accounting/account-groups/{group}`; `GET|PUT /accounting/opening-balance` (`preview` `true` books nothing).
- Cost centres and funds: `GET|POST /accounting/cost-centers`, `PATCH|DELETE /accounting/cost-centers/{center}` (`DELETE` needs `move_to` once anything names
  it), `POST /accounting/cost-centers/{center}/kind`; `GET|POST /accounting/funds`, `PATCH|DELETE /accounting/funds/{fund}`,
  `POST /accounting/funds/{fund}/transfers`.
- Periods: `GET|POST /accounting/periods`, `PATCH /accounting/periods/{period}`, `GET /accounting/booking-date?date=…` (can this day be booked?),
  `GET /accounting/periods/{period}/allocation-keys`, `PUT /accounting/periods/{period}/allocation-keys/{center}`, budgets `GET|PUT /accounting/periods/{period}/budgets`
  and `POST /accounting/periods/{period}/budgets/copy` (`409` while *Use budgets* is off), closing `GET /accounting/periods/{period}/closing` (preview),
  `POST /accounting/periods/{period}/close`, `POST /accounting/periods/{period}/reopen` (`reason`, `confirm` `true`). `POST /accounting/book-documents`
  books documents that have no booking yet (`202` while it works in blocks: send again).
- Bookings: `GET|POST /accounting/bookings` (`date`, `text`, `lines` with `account`, `debit` or `credit`, `cost_center`, …, debit and credit must be equal),
  `GET /accounting/bookings/{id}`, `GET /accounting/bookings/{id}/receipt`, `POST /accounting/bookings/{id}/reverse` (only typed-in bookings).
  `POST /accounting/bookings/simple` books income, an expense or money between own money accounts without debit and credit (`kind` `income`,
  `expense` or `transfer`, `amount`, `account` – what it was for, `money_account` – cash or bank, `cost_center`, `date`, `text`, `receipt`).
  `POST /accounting/bookings/change` changes the cost centre or an account of booked income and expense lines (`bookings`, `cost_center` and/or
  `account_from` with `account_to`, `reason` required; see *Change several*).
- Reports: `GET /accounting/reports/{report}` (`balance`, `income`, `cash`, `assets`, `cost_centers`, `budget`, `funds`, `ledger`, `open_items`, `payables`,
  `fixed_assets`, `journal`; `format` `csv`, `xlsx` or `pdf`), `GET /accounting/report-pack`, `GET /accounting/journal-export` (`layout` `kasmin` or `bmd_datev`).
  As on the page, a report of a part that is switched off answers `409`: `balance`, `income` and `fixed_assets` need *Fixed assets and deferrals*,
  `budget` budgets, `cost_centers` cost centres, `funds` funds. The `journal` as JSON comes in pages of 100 bookings (`page`; `meta` has `page` and
  `last_page`), each with what it brings and carries forward; CSV and XLSX have all of it.
- Supplier invoices: `GET|POST /accounting/supplier-invoices`, `POST /accounting/supplier-invoices/{id}/payments`, `POST /accounting/supplier-invoices/pay`
  (many invoices, one transfer per invoice), `PATCH /accounting/supplier-invoices/{id}` (`due_on`), `POST /accounting/supplier-invoices/change`
  (`invoices`, `due_on`; see *Change several*), `POST /accounting/supplier-invoices/{id}/cancel`, `POST /accounting/supplier-payments/{id}/reverse`.
  Paying needs `approvals:decide`, a SEPA file `finance:sepa`. A supplier invoice on an asset account can register the asset (`asset`).
- Fixed assets and deposits (while *Fixed assets and deferrals* is on): `GET|POST /accounting/assets`, `PATCH|DELETE /accounting/assets/{asset}`,
  `POST /accounting/assets/{asset}/dispose`, `POST /accounting/assets/{asset}/undo-disposal`, `GET /accounting/deferrals`,
  `POST /accounting/deferrals/{event}/hold`, `POST /accounting/deferrals/{event}/write-off` (needs `approvals:decide`; final).
- Bank reconciliation: `GET /accounting/outgoing-payments`, `POST /accounting/outgoing-payments/match`, `GET /accounting/outgoing-payments/not-on-statement`,
  `GET /accounting/outgoing-payments/{line}/candidates`, `POST /accounting/outgoing-payments/{line}/match`, `POST /accounting/outgoing-payments/{line}/book` (`kind` `account`,
  `supplier_invoice`, `expense_claims`, `refund`, `overpaid`), `POST /accounting/outgoing-payments/{line}/ignore`, `POST /accounting/outgoing-payments/{line}/reset`.

### Change several

As *Change* in the lists of the admin interface, for bookings, expense claims and supplier invoices: at most 500 ids, only the fields given
change, every record in a step of its own. `dry_run: true` only says what would happen. The answer is the same for both:

```json
{"changed": 2, "refused": {"decided already (approved)": [17]}, "dry_run": false}
```

`refused` names, per reason in the words of the interface, the ids (for bookings their numbers) of the records that stay as they are.

### Mail and letters (`mail:read` / `mail:write`)

- Templates: `GET|POST /mail-templates`, `GET|PATCH /mail-templates/{template}`, `POST /mail-templates/{template}/preview`, `GET /mail-templates/{template}/versions`,
  `POST /mail-templates/{template}/versions/{version}/restore`. A template has `subject` and `html` (the plain text is made from it).
- Mailings: `GET|POST /mailings`, `GET|PATCH|DELETE /mailings/{number}`, `POST /mailings/{number}/files`, `DELETE /mailings/{number}/files/{file}`,
  `POST /mailings/{number}/prepare`, `POST /mailings/{number}/release` (asks for approval unless the token has `approvals:decide`).
- Log and addresses: `GET /outgoing-mails` (login links are never in it), `GET /bad-addresses` (`marked_by_mistake`: the answer speaks of the
  sender or the mail, not of the address), `POST /bad-addresses/{address}/clear`,
  `GET /mail-sender` (who sends: from name and address, reply-to, name of the mail account; read only – the sender is part of the
  mail account, which only an administrator changes in the admin interface). `delivery` is `smtp` (a mail server) or `direct`,
  `signs_with_dkim` whether Kasmin signs now; `direct_delivery` holds what the last checks found (`can_send`, `checked_at`, and `checks` with
  `check` `port`, `name`, `mx`, `spf`, `dkim` or `dmarc`, `status` `ok`, `info`, `warning` or `error`, `code`, `message`, `notes`, the record in
  the DNS as `found` and the one it should be as `record_name` and `record_value`).
- `POST /mail-sender/check` runs these checks again ([Sending directly](../installation/mail-server.md#sending-directly)): up to 20 seconds, no mail is sent, and
  Kasmin begins to sign when the DKIM record is right. `409` while mails go through a mail server.
- Mails that wait for approval (a token with *Send mails only after approval*): `GET /held-mails`, `POST /held-mails/{id}/approve` and
  `POST /held-mails/{id}/discard` (both also need `approvals:decide`).
- Letters (`mail:*` or `finance:*`; `409` while *Use letters by post* is off): `GET /letters`, `GET /letters/pdf`, `POST /letters/printed`,
  `GET /labels` (also `people:read`). More than 40 letters are made in the background: `POST /letters/jobs`, `GET /letters/jobs/{number}`,
  `POST /letters/jobs/{number}/continue`, `GET /letters/jobs/{number}/download`, `POST /letters/jobs/{number}/printed` (once per file).

### Automations (`automations:read` / `automations:write` / `automations:run`)

`GET|POST /automations`, `GET|PATCH|DELETE /automations/{automation}` (`active`, `mode` `automatic` or `confirm`, `trigger`, `trigger_config`, `config`; the action
cannot be changed; standard automations cannot be deleted; a new one starts switched off), `POST /automations/{automation}/preview` (dry run; `skipped` lists who is left out on purpose and why, e.g. a fee paid until a year – a run has it too),
`POST /automations/{automation}/run` (an approval request unless `approvals:decide`), `POST /automations/{automation}/left-out/propose-again`,
`GET /automation-runs`, `GET /automation-runs/{number}`, `POST /automation-runs/{number}/decision`.

### Webhooks (`settings:write`)

`GET|POST /webhooks`, `PATCH|DELETE /webhooks/{number}`, `POST /webhooks/{number}/secret`; `409` while `use_webhooks` is off (`PATCH /settings`). See [Webhooks](webhooks.md).

### Public events and forms (no token, for your own website)

`GET /public/events`, `GET /public/forms/{slug}`, `POST /public/forms/{slug}` under `/api/v1`. Only events with a public page and active forms. Events can be filtered
with `?series=3,5` and `?recurrence=7`. Sending a form only sends the confirmation mail; the answer is the same for known and unknown addresses.
The form description names `min_age`, `asks_birth_date` and `asks_age_confirmation`; a person younger than `min_age` is refused (`too_young`),
and where `asks_age_confirmation` is true send `age_confirmed: true`.

## Settings only in the admin interface

`PATCH /settings` with one of these answers `422` with `interface_only` and `reasons` and saves nothing of the request: `retention_receipt_years`,
`retention_iban_days`, `retention_health_years`, `retention_invoice_years`, `retention_audit_years`, `audit_ip_days`, `retention_mail_years`,
`backup_keep`, `backup_remote_enabled`, `backup_remote_url`, `backup_remote_user`, `backup_passphrase`, `backup_remote_password`, `organisation_iban`, `organisation_bic`,
`organisation_bank`, `public_url`, `mail_test_address`, `timezone`, `ai_processing`, the reverse proxy (`proxy_enabled`, `proxy_type`,
`proxy_addresses`), `min_login_age`, `own_event_days`, `default_locale` and the updates (`auto_update`, `auto_update_days`,
`auto_update_time`). They delete data, redirect money, mail or logins, or decide who logs in, so a person sets them –
those of the global settings, also `min_login_age`, only an administrator.
API tokens, system status, backups, updates and saving the key of the installation are also interface only, as are the personal
notification settings. `newsletter_ask`, `newsletter_enabled` and `newsletter_form_id` answer `422` naming `PATCH /newsletter`.

The settings of the invoices – `invoice_number_format`, `invoice_next_number` (of the current year when the format has `{year}`; a number
taken already is skipped), due days, reminders, `invoice_attach_paid` and the templates by purpose (`document_template_invoice`,
`_membership`, `_event`, `_reminder`, `_credit_note`, `_letter`: the id of a template) – also work with `finance:write`, as the
switches of the accounting do. `mail_color` is the colour of the mails.

## Related topics

- [Tokens and rights](tokens.md)
- [Examples](examples.md)
- [AI assistants (MCP)](ai-assistants.md)
- [Webhooks](webhooks.md)
- [What the API cannot do](missing.md)
