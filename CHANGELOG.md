# Changelog

All notable changes to Kasmin are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and Kasmin follows
[Semantic Versioning](docs/development/versioning.md).

## [Unreleased]

### BREAKING: version 0.66 needs a new installation

**Version 0.66 cannot take over the database or a backup of version 0.65 or older.** Its database begins anew: nine files
create it in seconds, instead of 154 that repeated the whole history of Kasmin. From 0.66 on, updates work as before.

- **What you see:** the update of an installation up to 0.65.4 refuses this version before anything changes and names the reason
  (*Kasmin 0.66 needs a new installation, see docs/installation/upgrading.md*). If the files are there already – replaced by hand, or a
  newer Docker image – Kasmin says that the database is too old and leaves it alone: with the old files it works again. Restoring
  a backup of an older version is refused in the same way.
- **What to do:** install 0.66 next to the old installation – a folder of its own, and an empty database or the same one with
  another prefix of the tables –, export people and forms there and import them here. Switch off the automatic updates of the old
  installation, or it mails every night that the update did not work. Step by step:
  [Updating](docs/installation/upgrading.md#important-version-066-needs-a-new-installation).

### Changed: memberships

- **BREAKING: a membership type has no duration any more.** One type is enough: a membership is *for the duration of an event* when a
  registration made it, and lasting otherwise – the same type (e.g. *Associate member*) can be held for good by one person and for one camp by
  another. The fee for the duration is set per role of the event (*Add more functions → Membership for the duration of the event*), not by the
  type; the text of the consent stays with the type. Who is a member only for the duration of an event owes no membership fee of the type and no
  joining fee, gets no member discount and is not put into groups by the rule *Membership*
  ([Membership for the duration of an event](docs/people/memberships.md)). REST and MCP: `validity` of a membership type is gone; a role of
  an event has `event_membership_fee` besides `event_membership_type`, which takes any type; `POST /people/{id}/memberships` takes any type.
- **BREAKING: three membership types come with the standard content** – *Regular member* and *Associate member* (with a fee), *Honorary member*
  (without). *Supporting member*, *Former member*, *Child (associate member)* and the type *Junior counsellor* are no longer created; the content
  for children and for camps creates no membership type. Every type can be renamed, deleted, and others added.
- **The form of a membership type shows the name and the fee.** Fee interval and invoice run, the fee in the year of joining, the end on
  non-payment, the joining fee, income account and cost centre, and the text of the consent come with *Add more functions* and stay visible once
  they are used. **BREAKING:** a new type no longer ends memberships on non-payment unless that function is added (before: 14 days were preset).
- **BREAKING: the date of joining is no field any more.** Kasmin works out from the memberships whether somebody is a member (*running*, *begins
  on …*, *ended on …*, *never a member*), the **date of joining** (first day of the first lasting membership) and the **date of leaving** (last
  day of the last one, while none is open). They are on the person page, columns of the list of people (*Date of joining*, *Date of leaving*
  instead of *Member since* and *Member until*), columns of the lists of an event and of own lists, and placeholders in mails
  (`recipient.member_since`, `recipient.member_until`). The custom field *Member since* of the standard content is gone, and a date field no
  longer fills itself in from the memberships (`auto_assign` is for automatic numbers only; the button *Fill in for everybody without a date* is
  gone). The first administrator of an installation gets no date of joining ([Memberships](docs/people/memberships.md)).
- **Who was a member in 2015?** The filter *Membership* of the list of people and the block *Members* of the statistics take a period besides a
  reference day, with the quick choice *Whole year*. Memberships for the duration of an event count and are told apart: the list names the event,
  the statistics show them as rows of their own. A new filter *Member for at least … years* finds jubilees. **BREAKING** (REST): `members.types[]`
  of `GET /statistics` has `for_event`, `members.total` counts people with a lasting membership, and `members.event_only` those who are members
  only for the duration of an event.
- **The memberships of a person at a glance**: the newest first, e.g. *Regular member – since 01/03/2023 – running* and *Holiday camp 2015
  (Associate member) – 01/08/2015 to 08/08/2015*. A membership for the duration of an event links to the event and is changed there; of every
  other one the type, the first and the last day can be corrected. A new person becomes a member with *Membership type* and *Date of joining* in
  the form *Create person*.
- **Groups by rules**: the rule *Membership* counts lasting memberships only, and the new rule *Years of membership* (from/to) replaces a rule on
  a date field, e.g. for everybody who has been a member for 25 years.
- **Import**: a row with a date of joining or of leaving but without a membership type becomes a membership of the first type of the list;
  columns called *Date of joining*, *Member since*, *Eintrittsdatum* or *Austrittsdatum* are assigned by themselves, also from Webling
  ([Import](docs/people/import.md)).
- REST and MCP have it too: the filters of the list of people in `GET /people` (`search_people`), `membership` with `status`, `joined_on` and
  `left_on` in every person, the period of the statistics (`members_until`), a new person with a membership (`membership_start`,
  `membership_end`) and the correction of the type of a membership (`PATCH /people/{id}/memberships/{number}`, `update_membership`).

### Changed: cost centres

- **BREAKING: Kasmin no longer moves old bookings by itself.** When cost centres were switched on later, a series got a(nother) cost
  centre or a series was deleted, Kasmin moved the bookings of its events in open periods with bookings of its own, after a preview,
  and every reversal and credit note looked for the cost centre a line was on "now". All of this is gone: **a new cost centre counts
  from now on**, what is booked stays where it is, and a counter-booking takes a line back where it is. *Use cost centres* is an
  ordinary switch that asks once; it is easiest to switch at the beginning of a period
  ([accounting.md](docs/accounting/chart-of-accounts.md#a-new-cost-centre-counts-from-now-on)). REST and MCP: `GET|POST
  /accounting/cost-centers/switch-on` and `GET /event-series/{id}/deletion` are gone, with the tools
  `cost_centers_switch_on_preview`, `switch_on_cost_centers` and `preview_event_series_deletion`; `PATCH /event-series/{id}` has no
  `confirm` and answers without `moved`; `DELETE /event-series/{id}` answers with `events` only; `PATCH /settings` switches
  `use_cost_centers` on without conditions. The kind of booking `cost_center_move` no longer exists.
- **BREAKING: a cost centre is active or not, no longer per period.** One tick *Active*, like an account: an inactive one is not
  offered for new bookings and documents, what already names it still books on it, and the standard one is always active. The
  action *Active in periods*, *Make standard* and the field *Order* are gone (cost centres are listed by name; rename the standard
  one if *General* does not fit). Budgets and the period details show the active cost centres and those with bookings or a budget
  in the period.
- **BREAKING: bookings are never deleted with a cost centre.** A cost centre that bookings, budgets or documents name is deleted only
  by moving all of it to another one; *Delete for good* with a typed sentence is gone. One that nothing names goes at once.
- **BREAKING: one rule decides the cost centre.** The line (single invoices, expense claims, supplier invoices, fixed assets, typed
  in), else the membership type, else the series of the event, else the standard cost centre. The cost centre per instalment and the
  standard cost centre per account are gone, and the cost centre of a single invoice line no longer follows the income account.
- REST and MCP: `PUT /accounting/cost-centers/{id}/periods/{period}` and `POST /accounting/cost-centers/{id}/default` are gone, with
  `set_cost_center_active` and `make_default_cost_center`; `PATCH /accounting/cost-centers/{id}` takes `active` and answers with
  `warnings`; `sort` and `active_periods` give way to `active`; `DELETE` takes `move_to` only (no `delete_bookings`, `confirm_count`);
  `default_cost_center` of accounts and `installments[].cost_center` of events are gone.

### Added: change several at once

- **Tick rows, click *Change 3*, set what shall change for all.** The window lists every property that can be set for all ticked rows;
  each is ticked on its own, and what is not ticked stays. Before saving it says how many change and which do not, with the reason.
  At most 500 at once (people: 200). Registrations of an event: status and bus (the two bulk actions *Change the status* and *Takes the
  bus / does not* are gone in it, **BREAKING**); people: *By post* (instead of the bulk action *Letters by post on/off*) and own fields
  of the kinds text, number, date and choice; expense claims not yet decided: account, cost centre, event; supplier invoices still
  open: due date ([Lists](docs/events/lists.md)).
- **Bookings get another cost centre or account afterwards**, with a reason and a note that stays at the booking (who, when, old and
  new). Only income and expense lines in open periods; amount, date, text, receipt and the money side never change, and the document
  behind the booking changes with it, so that a later reversal, credit note or cancellation lands where the line is now
  ([Accounting](docs/accounting/bookings.md#changing-several-bookings-at-once)). Credit notes and cancellations stay with their original,
  a line of an event keeps the cost centre of its series, and the notes are anonymised with the person who made them. The list of
  bookings has a filter by cost centre.
- REST and MCP change people, bookings, expense claims and supplier invoices the same way as the interface, with the same rules and
  reasons: `POST /people/change`, `POST /accounting/bookings/change`, `POST /expense-claims/change`, `POST /accounting/supplier-invoices/change`
  (`dry_run` first) and the tools `change_people`, `change_bookings`, `change_expense_claims`, `change_supplier_invoices`.

### Changed: registrations

- **BREAKING: by hand a registration only gets the statuses *Registered*, *Confirmed*, *Attended* and *No-show*.** *Change status* is no
  longer offered on the waitlist, for an offer or a cancelled registration: an offer by hand had no deadline and no mail, and
  *Registered* from the waitlist went past the places. The waitlist, offers and cancellations keep their own actions. REST
  `PATCH /participations/{number}` and MCP `update_participation_status` take `registered`, `confirmed`, `attended`, `no_show` (only from one of
  them, `422` else) or `cancelled`.

### Changed (N11)

- **Installation:** the version step is short, shows a countdown before step 4, and the bar of the database fills evenly; going on
  without a mail server is shown as a warning.
- **First administrator:** first and last name are two fields. `kasmin:install` takes `--admin-first-name` and `--admin-last-name`
  instead of `--admin-name`, containers `KASMIN_ADMIN_FIRST_NAME` and `KASMIN_ADMIN_LAST_NAME` instead of `KASMIN_ADMIN_NAME`.
- **The page of a person** uses the full width and shows only what is filled in; one line names what is missing, and a child
  without a legal guardian gets a hint. The page that shows a record is titled with its name alone.
- **E-mail sending in one column** with short texts; proposed servers are clicked, the explanations are in
  [Setting up e-mail sending](docs/installation/mail-server.md).
- **The test mail keeps to the mail test mode**: it goes to the test address, and the dialog and the message say so.
- **A new mailing explains its name**: it is only for the list, with three examples.
- **The head of the portal on a phone:** the help link stands below a longer name of the organisation instead of on top of it.
- **No false "Unsaved changes"** on opening the e-mail sending page or a standard mail template with a list.
- **No error on the very first page:** two requests that opened a new installation at the same moment could end in an error 500 and mail a notice twice.
- **The dashboard can be arranged:** *Arrange dashboard* adds, moves, resizes and removes blocks in a general area (everybody sees it, administrators
  change it) and a personal one (only you), with new blocks such as text, notes, to-dos, birthdays, a people counter and quick links; each shows only
  what the viewer may see. REST `GET|PUT /dashboard/layout`, MCP `get_dashboard_layout`, `update_dashboard_layout`; private
  notes and to-dos only for tokens with the new scopes `notes:read` and `notes:write`
  ([Dashboard](docs/administration/dashboard.md#arrange-the-dashboard)).
- **The country is found by typing** – by its name or its code – in the installer, the portal and the public forms as well. Every list of
  countries begins with the usual ones (German: Austria, Germany, Switzerland; English: United States, United Kingdom, Ireland), then come all
  others by their name; the best match comes first (*IT* is Italy, not the British Virgin Islands); the installer proposes Germany on its German page and the United States on its English one.
- **Postcode and town fill each other in** wherever an address is typed, for Austria, Germany, Switzerland and Liechtenstein. Only a suggestion;
  the lists are on your own server; the official ones of Austria, Switzerland and Liechtenstein are renewed every 30 days, the one of Germany
  comes with updates of Kasmin. A tick in the installer, later a switch in the global settings; REST and MCP:
  `use_place_directory`, `GET /places`, `find_places` ([Postcode and town](docs/people/people.md#postcode-and-town)).
- The form with the health data of a person is now called **Gesundheitsbogen** (English: **health form**) everywhere.
- **Open invoices of the system used before can be taken over** with their old number, date and due date (*Finance → Invoices → Take over
  open invoice*, `POST /invoices/opening`, MCP `take_over_invoice`): nothing is sent, Kasmin's own numbering stays, a part paid there can be
  given. They book no income – the open amount is a receivable of the opening, a payment books bank to receivables – and are otherwise
  like Kasmin's own invoices: portal, bank import by the old number, reminders and dunning ([Invoices](docs/money/invoices.md#taking-over-open-invoices)).
  An invoice of the archive with the same number is replaced; the import of the archive skips open rows and numbers Kasmin has as invoices.
- **"Fee paid until" on a membership:** the fee runs leave the years paid in the system used before out (also instalments of a joining
  fee) and show who was left out and why in the dry run and the approval; set by the import (column `fee_paid_until`), REST, MCP and the
  person page ([Memberships](docs/people/memberships.md#fee-paid-until)).
- **Security:** eloquent-power-joins 4.4.1 closes an SQL injection through operator and sort arguments (high), league/commonmark 2.11.4
  closes a limit bypass, and later 2.12.0 a denial of service in an extension; openspout 4.33.1 no longer exhausts the memory with crafted
  ODS/XLSX files (high), Carbon 3.17.0 parses long texts in reasonable time. No exception for the audit is left in `composer.json`.
- **REST and MCP are developed with the admin interface again.** The pause is over: the documentation of the API lists what is still missing, and the guide for
  AI assistants has a step-by-step walkthrough for importing a whole club ([AI assistants](docs/api/ai-assistants.md)).
- **One description of the fields for REST and MCP.** Membership types, custom person fields and recurrences describe the fields of creating
  and changing once; the OpenAPI document and the MCP tools show the same text, and a test fails when they differ. Fields of a request body
  without a text of their own take the one of the matching MCP tool.
- **Payments of the past without a confirmation:** `POST /invoices/{id}/payments` and `POST /bank-statements` (MCP `record_payment`,
  `import_bank_statement`) take `quiet: true` – an invoice paid in full then sends no payment confirmation, e.g. when taking over a club
  from another system. **Invoices are found by payer and number:** `GET /invoices` (MCP `list_invoices`) filters by `payer` and `search`.
- **Reports over REST and MCP follow the switches, as the page does:** balance sheet, income statement and fixed assets answer `409`
  while *Fixed assets and deferrals* is off, the reports of cost centres, budgets and funds while they are off. The journal as JSON comes in
  pages of 100 bookings with what each page brings and carries forward (`page`); CSV and XLSX keep all bookings.
- **A single expense claim or supplier invoice is changed over REST and MCP too:** `PATCH /expense-claims/{id}` (account, cost centre,
  event while it is submitted) and `PATCH /accounting/supplier-invoices/{id}` (due date), tools `update_expense_claim` and
  `update_supplier_invoice`.
- **REST and MCP: change several registrations at once.** `POST /events/{id}/participations/change` and the tool `change_participations` set
  the status and/or the bus seat of up to 500 registrations, with a preview (`dry_run`) and the reasons why some do not change; the admin
  interface and the API use the same code.
- **MCP: one tool for a registration.** `update_participation` replaces `update_participation_status`, `set_reduced_place` and
  `set_participation_bus` (status, bus, priority, consent to the membership and the price of the place in one call).
- **MCP lists only what is switched on.** Tools of accounting and its parts, letters by post and legal guardians disappear while their switch
  is off; they are read from the same rule that makes REST answer `409`. `GET /me` (and `whoami`) says which functions are on, the level of
  AI processing and whether mails of the token wait for an approval.
- **MCP: repeating a call is safe.** Every tool that changes something takes an optional `idempotency_key`; the same key within 24 hours
  does not create anything twice. A tool call now counts once against the limit of 120 requests per minute, not twice.
- **Registering quietly over REST and MCP.** `quiet: true` (with an optional `status`) registers a person without any mail, whatever the
  status of the event, for taking over history; only for the token of an administrator. `register_participant`, `record_payment`,
  `send_invoice` and `offer_places` are marked as destructive for the clients, as they send mails.
- **An import can run again and in parts without duplicates.** A legal guardian without e-mail address is found again by the child, the mobile
  number or the column `family` (also in a later file of the same source); `membership_type` with its days corrects the membership when the
  file comes again, and the new column `memberships` takes a history (`type:first day:last day;…`); `participations` takes the id of an event
  and refuses a title several events have; the new column `notes`. The dry run finds values that are too long, an unknown gender (`f`, `w`,
  `m`, `d` and the words of the interface are taken) and e-mail addresses that will not be stored ([Import](docs/people/import.md)).
- **REST and MCP for a whole club**: the dry run answers a `preview_id` that the import takes instead of the rows, goes on where it ran out of
  time (`from`) and shows only the problems on request; `GET /imports/{number}/people` (`list_import_people`) gives the person id of every
  `source_id`, `GET /people` finds people by `source` and `source_id`; `POST /groups/{id}/members` takes up to 1000 people; the import tools
  describe every column. `add_membership` (MCP) owes no joining fee unless asked for. A membership for the duration of an event is no
  longer changed or deleted by REST, as in the interface ([AI assistants](docs/api/ai-assistants.md)).
- **BREAKING** (REST): `gender` of `PATCH /people/{id}` takes only `female`, `male`, `diverse` or `unspecified`; `GET /imports` comes in pages.

- **The documentation is new.** Written for board members with little technical knowledge, in ten areas (getting started,
  installation, people, events, money, accounting, communication, administration, portal, API), at about a third of the
  words: each page says what a feature is for, when to use it, an example with one of five invented clubs, and the steps
  with the buttons as the program names them. The API pages are in English only. Old addresses of the website will be
  redirected.
- **Security:** Twig 3.32.1 closes four advisories of 21 December 2026, among them a bypass of the sandbox in which the mail
  templates are rendered (CVE-2026-156287, high).
- **Paying several supplier invoices makes one transfer per invoice**, with its number in the text, so the supplier can match each
  payment; the box *One transfer per supplier* is gone, and REST and MCP no longer take `per_supplier`.
- **The booking with several lines is there for everybody.** It no longer needs *Fixed assets and deferrals*: *Record a booking ▾*
  ends, set apart, with *Other kinds of booking …* – for a loan, money the organisation only passes on and a receipt split over
  several accounts. The switch still decides on fixed assets, deferrals, balance sheet and income statement.
- **Only administrators edit the mail accounts.** Whoever edits one could point its server elsewhere, and Kasmin would send the
  stored password there with the next mail; the board keeps all other settings.
- **Booking without debit and credit.** *Record a booking → Income or expense* asks income or expense, amount, what for (an income or
  expense account), cash or bank, the cost centre (where cost centres are used), date, text and receipt – or money between own money
  accounts (from the bank to the cash box); Kasmin makes the two lines. The form with debit and credit is now *Booking with several
  lines* and is offered only while *Fixed assets and deferrals (for the balance sheet)* is on. Journal, ledger and exports show debit and
  credit as before; REST `POST /accounting/bookings/simple` and MCP `create_simple_booking` book the same way ([Income or an expense](docs/accounting/bookings.md#booking-income-or-an-expense)).
- **A SEPA file of expense claims has always one transfer per person**, with the sum and the purposes of their claims; the tick *One
  transfer per person* is gone. REST `POST /expense-claims/pay` and MCP `pay_expense_claims` ignore `per_person`
  ([Expense claims](docs/money/expenses.md)).
- **BREAKING: a budget is always planned per account.** The second way, a planned result typed in per cost centre (a loss with a minus sign), is
  gone; the planned result of a cost centre is the sum of its accounts. *Budget from previous period* only fills a period that has no budget
  yet – the list of values that change and the box *Yes, I want to overwrite N values* are gone; a budget that is there is changed directly.
  REST: in `PUT /accounting/periods/{id}/budgets` every item needs `account` (422 without); `POST …/budgets/copy` answers 422 for a period
  with a budget, ignores `confirm_overwrite` and no longer returns `replaced` and `changes`; `per_account` is gone from the budget list. MCP:
  `save_budgets`, `copy_budgets` (without `confirm_overwrite`) and `get_budgets` likewise ([Budget](docs/accounting/chart-of-accounts.md#budget)).
- **The invoice settings ask only for the templates of invoices and letters** while there is one invoice template: every invoice prints with
  it anyway. Membership fees, invoices of events, reminders and credit notes can be given a template of their own once there is a second
  invoice template; how a document finds its template is unchanged ([Templates](docs/communication/templates.md#assign-templates)).
- **BREAKING: the reports open with the income and expenditure account.** Balance sheet and income statement count open invoices and show
  another result; they are offered, also in the report pack, only while *Fixed assets and deferrals (for the balance sheet)* is on. The
  pack's figure *result of the income statement* needs the same switch (REST `GET /accounting/report-pack`, MCP `get_report_pack`:
  `figures.result` and the reports `balance` and `income` are left out while it is off) ([Reports](docs/accounting/reports.md#reports)).
- **A mailing to an event reaches who is signed up for it**, also a person who chose *Receive no more information* – itself or as the legal guardian of
  a registered child, also on the waitlist; not after a cancellation. General mailings to groups or members still leave these people out
  ([Mail](docs/communication/mail.md#who-gets-which-mails)).
- **Pages ask the database less.** The settings, the rights of the person, who gets the system notifications and the counters of the menu are
  asked once per page instead of up to forty times, and the dashboard counts the places of all roles at once: the dashboard needs 55 instead
  of 89 queries, the list of people 54 instead of 88, the global settings 23 instead of 86. Nothing is kept beyond one request, and a change
  of a role, a right or a setting counts at once. Assistants get the list of the MCP tools in pages of 50 instead of 15.
- **BREAKING: the greeting of a mail is normal text of its template**, e.g. *Guten Tag {{ recipient.full_name }},*. The placeholder `{{ salutation }}`, which chose
  between two greetings by age, is gone.
- **Reports, statistics and the list of people ask less:** the balance sheet and the statement of assets read the balances of all accounts
  in one query, the statistics all years of a series in one, and the list of people checks once whether somebody may see everybody.
- **Existing documents are booked in blocks.** The first period of an association with a few hundred invoices and payments took
  longer than the 30 seconds a web hosting allows, and the page broke off. Now the page answers at once (a small association is
  booked in the same moment) and Kasmin goes on booking: the pages of *Finance* show the progress (*120 of 560 documents booked*),
  and the cron job goes on when they are closed. The same holds for a period that is moved or reopened, for *Use accounting*, for
  *Book missing documents* and for the nightly run. Until all documents are booked, no period can be closed. A document that
  cannot be booked does not stop the others and is named with its reason on *Periods*; an error in one line of a bank statement
  no longer stops the nightly run. A database that is busy for a moment is no such reason: the document is booked a moment later.
  If the booking does not get further three times in a row, Kasmin gives up, tells the administrators and tries again at night.
  What is booked this way names no person in the journal. **Reopening a period now books the documents that waited for it** – before, *Book missing
  documents* was needed. **BREAKING (REST, MCP):** `POST /accounting/book-documents` answers `202` with `pending: true`, `done`
  and `total` while documents are left – send it again, or leave the rest to the cron job; the answer has `failed` in addition
  ([Accounting](docs/accounting/bookings.md#documents-wait-for-their-period)).
- **The journal on the reports page comes in pages** of 100 bookings with *Back* and *Next* – a year at once was a megabyte and slow
  on a phone. Every page starts with what the pages before brought forward and ends with what it carries forward, the last one
  with the total of the period; a page is never cut, however many lines its bookings have. Excel, CSV and PDF contain the whole journal as before ([Accounting](docs/accounting/reports.md#reports)).
- **BREAKING: the lists are a tab of the event.** The page *Events → Lists* is gone, and with it the choice of the event: *Lists* in each row of
  the list of events, or at the top of an event, opens them. Who may see only the health data of an event finds it in the list of events as well,
  with its lists and nothing else. The dashboard leads from the number of missing forms to the names. The actions of a row in the list of
  events are no longer cut off on a laptop, and a tap on the row always opens a page you may see ([Lists](docs/events/lists.md)).
- **Own lists**: *New own list* in the tab *Lists* of an event puts together what you need – e.g. *Driving licence* or *Instruments* – from the details of
  a person, custom fields and the questions of your forms, in your order; every event has it, with its own participants. *Only people with something to
  report* leaves out who chose *None*, never who has not answered yet: *Still missing* stays on the list and is counted below it. With a confidential
  column a list is confidential by itself, with the reason, also when a question becomes confidential later. REST: `/own-lists`, and `own` lists with their id
  among the lists of an event; MCP: `list_own_lists`, `create_own_list`, `update_own_list`, `delete_own_list` ([Own lists](docs/events/lists.md#create-an-own-list)).
- **BREAKING: kitchen, medical needs, medication, consents, insurance and swimmers are own lists now.** They are prepared with the content for clubs with children
  and for camps, with the same columns and answers, and can be changed, renamed and deleted; an installation without that content does not have them. *Used in
  lists* of a question is gone (`list_use` in REST, MCP and the file of a form, which is still read): choose the question as a column instead, also on the
  attendance list, which has only the role without a choice. REST and MCP: an id instead of `kitchen`, `medical`, `medication`, `consents`, `insurance` and
  `swimmers`, or the name of the list ([Own lists](docs/events/lists.md#create-an-own-list)).
- **Lists appear only where there is something to show**: the bus lists with a booked bus, *Groups, rooms, duties* once the event is divided, *Answers*
  with questions, *Forms still missing* with a form that is asked for for events, *Emergency contacts* when they are asked for or somebody has some,
  *Changes since the last event* when somebody was at an earlier one. Who opens another one all the same – an old link, REST, MCP – is told why it is
  not there, and a list without rows says why it is empty (REST: `empty`). Without children and legal guardians, no list speaks of them.
- **The lists of an event read everything at once**: a list, the event folder and the dashboard ask the database as often for 400 people as for
  five. The list *Answers* says *Still missing* where a question expects an answer, instead of "–".
- **BREAKING: the participants of an event come along into its copy.** *Copy* and *Create event → Use an existing event as the template* ask in a second step
  who is registered in the new event at once: role by role and by name, with the age on the new date. Before anything is created you see who
  gets a place and who goes to the waitlist; who waited keeps the date and the priority. Too old or too young: only when ticked one by one.
  Nobody gets a mail or an invoice unless *Send a confirmation* is ticked. REST and MCP do the same, with a preview (`take_over`, `dry_run`). The page
  *New season* and the automation *Start season* (`start_season`) are gone ([Taking participants along](docs/events/templates.md)).
- **BREAKING: `discount_kind` of the lines of an invoice is gone** from REST and MCP: there is only the sibling discount (`discount`, `discount_label`), and the
  member discount has fields of its own.
- **A draft stays quiet**: the automations of the waitlist offer no places in an event that is still a draft.
- **"Health data" instead of the name of one form** in the settings, the rights, the notifications and the form of an event, because any form can
  have health data. *Health data not older than … days* is there only with such a form. The standard form keeps its name.
- **BREAKING: general names in REST, MCP, `.env` and the rights** instead of those of a camp, all at once. Rights, role and the switch of a token say
  *Health data* everywhere; the role *Safety officer* is called *Health officer*.
  - Event folder: `/events/{id}/folder`, `/events/{id}/folder/jobs` and `/event-folder/jobs/{job}` (before `camp-folder`); MCP: `download_event_folder`,
    `start_event_folder_job`, `get_event_folder_job`, `continue_event_folder_job`, `download_event_folder_job`; audit log: `event_folder.exported`.
  - Area of the rights and of a custom field, category of the audit log: `health` (before `safety`). Switch of a token: `health_data` (before `safety_data`).
  - Roles: `leader`, `team`, `health_officer` (before `camp_leader`, `counsellor`, `safety_officer`).
  - Settings: `retention_health_years`, `KASMIN_RETENTION_HEALTH_YEARS` (before `retention_safety_years`, `KASMIN_RETENTION_SAFETY_YEARS`); event:
    `forms_confirm_days` (before `safety_confirm_days`); notification: `health_updates` (before `safety_updates`).
  - Automation `form_reminder` with the key `form_reminders` (renamed); `GET /dashboard`: `forms` (renamed).
- **A membership for the duration of an event** is mentioned only where it exists: the field of a role and the choice in the statistics with
  such a membership type, the list with a role that uses it ([Memberships for an event](docs/people/memberships.md)).
- **The form of an event is short**: it shows what every event needs. The bus, the sibling discount, the member discount and the cancellation fee
  with its terms come with *Add more functions* and stay while they are filled in; *Remove* empties them. Fields without a basis are gone, e.g. the
  amount without a sibling discount. A new event begins without a role: without one, nobody registers. Roles and instalments are
  collapsed with a summary ([Events](docs/events/events.md#know-the-pages-of-an-event)).
- **The registration closes at the start of the event** unless another time is entered. *Registration closes* shows the start at once and moves
  with it, also in copies, recurring dates, REST and MCP. A time after the start is possible for late registrations: the form warns in
  yellow, REST and MCP in `warnings`, and the registration really stays open until then. The fields *Announce on*, *Registration opens* and
  *Registration closes* say what they do ([Status by date](docs/events/templates.md#understand-the-status-by-date)).
- **BREAKING: the bus is one tick.** Everybody who takes part takes the bus; who does not is unticked in the list of registrations (*Takes the bus*),
  one by one or several at once. The line above it says *Bus: 48 of 50 seats taken, 2 free. Not on the bus: 6*, and the list *Travel by car* is now
  *Not on the bus*. A bus is booked once its seats are entered; without one, nothing about it is shown anywhere, also in the portal of the
  team, in REST and MCP. REST and MCP: `bus` (`true` or `false`) of a participation instead of `travel`, the tool `set_participation_bus`, the list
  `not_on_bus` instead of `cars`, and no `bus_booked` ([Bus](docs/events/events.md)).
- **Rules in blocks** for groups *By rules* and the conditions of automations: all rules (AND) or at least one (OR), and blocks inside
  each other like brackets, each of which can be turned round with *Not* – e.g. *Age from 18 AND (Role Team OR Group Kitchen)*. Below
  them stand the rules in words and how many people they fit, before anything is saved. Another field empties the values of a rule
  ([Groups](docs/people/groups.md#rules)).
- **Swiss francs**: an installation has one currency, euro or franc, chosen with the country of the organisation until the first amount is
  there. Amounts are written as in Switzerland (`CHF 1’234.50`), and the transfer file for online banking follows the Swiss Payment
  Standards. An event has no currency of its own any more, and the sample of a template is always in the currency of the installation
  (REST: `currency` in the settings, gone from the preview). `KASMIN_CURRENCY` for Docker
  ([Invoices](docs/money/invoices.md#set-the-invoice-settings)).
- **BREAKING: expense claims, and fixed assets with deferrals, are functions to switch on** – *Use expense claims* and *Fixed assets and
  deferrals (for the balance sheet)* in the accounting settings, both off in a new installation. Off, nothing of them is shown, an
  amount for a later event counts when it is booked, and their endpoints answer `409`. The second one is only needed for a balance
  sheet; the formal annual statement is made by your tax adviser ([Accounting](docs/accounting/chart-of-accounts.md#use-expense-claims)).
- **The menu**: *Forms* are in the area *People*, *Automations* in *Administration*, because both are not only about events. The global
  settings show every function that is switched on another page, with its state. The invoice archive has a tab once there is something in
  it; until then *Import old invoices* is on the list of invoices.
- **BREAKING: eleven types of fields in forms instead of sixteen, and choices that are records of their own.** *Choice* replaces choice, multiple
  choice, yes/no and "none or text"; *Text* can have several lines; *Year since birth* replaces "year or no/unknown". A choice has a label, may ask for
  a text (*Yes, namely:*) and may mean *Nothing to report*. Renaming one changes no answer; one with answers is not deleted but no longer
  offered. *Insert Yes/No* and *Insert health insurances* put ready choices into the list. No field shows an internal value or key any more. Custom
  fields have the same choices; *Choice (one)* and *Choice (several)* are one type with *Several possible*
  ([Forms](docs/events/forms.md#define-the-choices-of-a-choice-field), [Custom fields](docs/people/person-fields.md#create-a-field)).
- **"None" and "no answer" are told apart on every list of the safety team**: a question nobody has answered says *Still missing* and keeps the person
  on the kitchen list, instead of "–" or not being there at all ([Lists](docs/events/lists.md#create-an-own-list)).
- **BREAKING: choices in REST, MCP and the public API** are `{"option": 12, "label": "Vegan"}`, with `text` where one belongs to it, several as a list;
  they are written by id or label. A year since birth is `{"year": 2019}`. `GET /forms/{form}/definition` has the ids of the choices, `?ids=0` is
  the file for another installation ([API](docs/api/rest.md#choices-in-forms-and-custom-fields)).
- **Mails of AI assistants wait for an approval**: whatever a request with such a token sets off – an invoice, a place offered, the
  mail of an automation – is under *Communication → Mails to approve* with its full text and what has changed since, until somebody
  approves or discards it. The answer tells the assistant that the mail waits. On by default for tokens of AI assistants, can be
  switched per token; REST `/held-mails`, MCP `list_held_mails`, `approve_held_mail`, `discard_held_mail`
  ([Mail](docs/communication/mail.md#mails-that-an-ai-assistant-sets-off)).
- **What an assistant could not do yet**, by REST and MCP alike: create a mail template, change and delete a mailing that was not sent
  and attach files to it, take in a bank statement, and set a reduced place. A mailing only takes templates it can fill, as in the
  interface ([API](docs/api/rest.md)).
- **BREAKING: letters by post are optional and off by default.** *To print*, address labels, *by post* on people, organisations, mailings
  and in the import, and the templates of letters are there once *Use letters by post* is switched on in the global settings. Without
  letters Kasmin says whom it does not reach – on the person, in a mailing, at an invoice – and a payment reminder nobody got is no
  longer counted as sent. REST and MCP: `use_letters` in the settings; while it is off the print queue answers `409`, and `postal_mail`
  and `by_post` are refused ([Letters](docs/communication/letters.md)).
- **Mailings to an event know the event and the registrations**: templates of the group *Event* have the title and the dates, and for each
  recipient the status and the place on the waitlist. Before, such a mailing could not be prepared at all. Brothers and sisters in one
  mail are told apart ([Mailings](docs/communication/mailings.md)).
- **Installer: the mail server is checked without loading the page again.** The password stays in its field, one plain sentence next to the
  buttons says what is wrong (the answer of the server under *Technical details*), and the check ends after 25 seconds at the latest.
  *Continue* without a check asks: *Check now* or *Continue without a check*. The test mail in the settings makes the same check.
- **Installer: logged in at once.** *Open Kasmin* on the last page leads into the administration, once; until then the page comes back when
  it is loaded again. Until a mail has arrived at the address of the first administrator, Kasmin reminds of it on every page.
- **Installer: country and currency** of the organisation are asked in step 4 (`--country`, `--currency`; `KASMIN_ORGANISATION_COUNTRY` for
  Docker). The Enter key goes on to the next step instead of back.
- **BREAKING: one question instead of two – what an installation begins with**: *Club*, *Club with children*, *Camp* or *No standard content*,
  each with everything of the one before it. *Club with children* is slim now: a short health form, the membership type *Child* and an
  *Event for children* without limits of age; vaccinations, co-insurance, swimming, junior counsellors and the camp belong to *Camp*.
  *Create camp content* in the global settings adds that later; a health form that is filled in already keeps its answers. The form
  *General information* is gone. `--template` and `KASMIN_TEMPLATE` take `club`, `children`, `camp` or `none`; `--defaults` and
  `KASMIN_DEFAULTS` are gone ([Installation](docs/installation/technical/installer.md#templates)).
- **The health insurances of the health form follow the country of the organisation**, no longer the time zone.
- **BREAKING: a help text for every fixed field instead of notes about the gender of a child.** The notes of the organisation settings are
  gone, with their text about rooms; *Help text* in the dialog of a fixed field (REST and MCP: `help`) stands with it in the portal, in public
  forms and in the administration ([Custom fields](docs/people/person-fields.md#fixed-fields-of-kasmin)).
- **The button of a dialog says what happens** – *Create drafts*, *Offer a place*, *Cancel mailing* – instead of *Submit* or *Confirm*.
- **Locked settings say why**: in the custom fields, the dialog and the switches name the reason. Without children the e-mail address
  can be made required ([Fixed fields](docs/people/person-fields.md)).
- *Street* is now called **Street and number**, with an example, in the administration, the portal and the public forms; the import
  also recognises the columns *Straße*, *Anschrift* and *Address*.
- **Emergency contacts only where they are needed**: without children, the portal and the person page show them only when an active form
  asks for them or the person has some.
- **People who only get the newsletter** – subscribed, but never a member, never registered, without a role or family – are left out of
  the list of people, which says how many they are and shows them with a click. A search still finds them. New filter *Newsletter* in
  the list, in REST and MCP, and a rule for groups ([Newsletter](docs/communication/newsletter.md)).
- **Groups are shown as a tree**, with branches to open and close; a search shows the groups above each hit, and so does every field
  in which a group is chosen. *Belongs to* is now called *Subgroup of* and says what it does: only mailings and address labels go to
  subgroups as well. A group can no longer end up below itself ([Groups](docs/people/groups.md)).
- **BREAKING: REST API and MCP check the rules of groups and automations** completely: an unknown key, a value that does not belong to
  the field or a limit that is missing is refused with its place, and membership types, roles, groups and custom fields can be given by
  their exact name ([API](docs/api/rest.md#people-peopleread--peoplewrite)).
- **All mails of Kasmin in one clean frame**: logo and colour of the organisation on top, dark text on white, a real button that the
  classic Outlook shows as well, the address below it as text, and readable colours in dark mode. The logo is part of the mail, also in
  login mails ([Mail](docs/communication/mailings.md)).
- **Dates are typed or picked**, in the administration, the portal and the public forms: `18.12.2026`, `18.12.26`, `18122026` or the
  calendar of the device. A year of two digits in a date of birth is never in the future. A text that is no date stays in the field
  with a message ([Date fields](docs/administration/dashboard.md)).
- **BREAKING: REST API and MCP take the id or the exact name only.** Internal keys of older versions are no longer accepted:
  `role` in the `roles` of an event (give `name`), `key` in its `installments`, keys in place of the name of a role, form,
  membership type, mail template, automation or instalment, and the argument `key` of the MCP tools
  ([API](docs/api/rest.md)).
- **BREAKING: one text instead of one per language.** `cancellation_text`, the `label` of `installments`, the names of membership
  types and automations are plain text; `{"de": "…", "en": "…"}` is refused. Mail templates have `subject`, `html` and `text`, no
  `contents` per language, and `group` instead of `category`. Form files with texts per language or `applies_until_age`, and
  configuration files of `kasmin:config:export` before this version, can no longer be imported.
- **BREAKING: people have no language of their own.** Kasmin writes in the language of the installation. The field `locale` of
  people is gone from the REST API, MCP and the import (also the option `--locale` of `kasmin:import:people`).
- **BREAKING: import of people:** the fields are called `mobile`, `guardian1_mobile` and `guardian2_mobile` only, no longer
  `…phone`. A column with such a name is still recognised and proposed for them.
- **BREAKING: `/register` is gone.** The page of an event leads straight to its form; links to confirm a sign-up stay.
- **BREAKING: the web installer works in steps only.** `POST /install` with all answers in one request no longer installs; scripts
  use `php artisan kasmin:install`.
- **The installation is faster:** the database is built in under 2 seconds on MySQL (before about 25) and half a second on
  MariaDB (before 6).
- **Who waits comes first.** As long as somebody is on the waitlist of a role, a new registration goes behind, also while places
  are free; before, it took the free place. Only the team gives a place directly. New tick of a role: **New registrations go to the
  waitlist** – the team gives all places. The public page, portal, public forms, list of dates and API show the same; REST and MCP:
  `waitlist_first` and `direct_left` of a role ([Waitlist](docs/events/registration.md#keep-the-waitlist)).
- **Choose people by what they did and offer them a place.** The list of people has the filter and column *Participations* (past
  events of one series or all, as a participant or in the team) and *Age on* a day with from and to. The new bulk action **Offer a
  place** offers a place to all selected people at once; before sending it shows who is left out and why, and how many places are free
  ([Offering places](docs/events/registration.md#offer-places)). REST and MCP: the same filters of `GET /people` (`search_people`).
- **BREAKING: `POST /events/{id}/offers` takes a list `people`** instead of `person` and answers for every person; with `dry_run` and
  `more_than_free`. The MCP tool is called `offer_places`.
- **BREAKING: a line of the bank statement with more than is booked** (*Book → more transferred than booked*, `kind` `overpaid`) puts the
  difference on *Other receivables* until it comes back, no longer on an advance; the field `person` is gone
  ([Correcting mistakes](docs/money/correcting-mistakes.md#more-transferred-than-booked)).
- **An update no longer changes values in `.env`.**
- **Who registers for a role** is proposed by its kind when nothing is chosen: participants by their legal guardians (without
  children: by themselves), the team only by the team – the same in the form, the REST API and MCP.
- **The address of the web cron** never contains `KASMIN_HOOK_TOKEN`, which can also start updates. If the token of the web cron is
  missing, *System status → Set up the cron job* creates the address.
- **An update can name the oldest version it works from** (`minimum_from` in `requirements.json` of a release): Kasmin refuses it
  before anything is downloaded and says which version to install first ([Updating](docs/installation/upgrading.md#upgrade-by-hand)).
- **Prices by age or registration date** (a list that is empty for most events) come with *Add more functions* in the tab *Prices and instalments* and stay open
  once they have lines; *Remove* takes them out when the event is saved.
- **"Save for other dates" of recurring events asks one question: *Also for the following dates?*** The three questions (for this and the following or all dates, what
  I changed or all details, also roles and prices) are gone from the dialog: *Yes* carries what was changed to the following dates. All dates at once, all details and the
  roles, prices and payment plan stay with REST and MCP (`apply_to_recurrence`).
- **BREAKING: one logo and one footer.** *Administration → Organisation* has one field **Logo** instead of *Public logo* and the logo of
  the mails, and one field **Footer** instead of *Footer (legal notice)* and the footer of the mails. The logo is in the head of the portal and
  the public forms, in every mail and on documents whose template shows it; the footer is in every mail and at the bottom of invoices and
  letters. What should differ on invoices is written into the footer of their document template. The logo takes PNG or JPG (no more WebP or
  GIF: not every mail program and PDF shows them). REST and MCP: `logo` and `organisation_footer` instead of `public_logo` and
  `organisation_legal_footer`; the old keys answer `422`.
- **BREAKING: the form of a role is shorter.** The permission *Audit log* no longer chooses *all* or *selected* of ten categories: a role
  sees the categories of the areas it may see (who sees the finance sees its log; *Login and security* and *Settings and system* go with
  the settings), a role for the own events only the changes of the registrations of its events. The area *Mail accounts and senders* is part
  of *Settings*. One standard role **Auditor** (finance: view, with the log of the finance) replaces *Auditor* and *Auditor with audit
  log*. No standard role sees more of the log than before ([Roles and permissions](docs/administration/roles.md#good-to-know)).
- **BREAKING: a mail template has no field *Plain-text version* any more** – the plain text part of every mail is made from the formatted
  text. *Compare with standard* (lines of HTML with + and −) and the mark *New standard* are replaced by **View standard text**: the shipped
  text as a mail with example data, with *Take over the standard text* or *Keep own text*; the own text stays under *Versions*. REST and
  MCP: a template has no `text` any more; a `text` sent is ignored.
- **BREAKING: the Docker container reads only what must be fixed before the first login.** It keeps `KASMIN_PUBLIC_URL`, the
  set-up (`KASMIN_ORGANISATION`, `KASMIN_ADMIN_EMAIL`, `KASMIN_ADMIN_NAME`, `KASMIN_LOCALE`, `KASMIN_TEMPLATE`,
  `KASMIN_ORGANISATION_COUNTRY`), the mail server of the first start (`KASMIN_MAIL_HOST`, `_PORT`, `_ENCRYPTION`, `_USERNAME`,
  `_PASSWORD`, `KASMIN_MAIL_FROM_ADDRESS`, `KASMIN_MAIL_FROM_NAME`) and the technical variables of the container. Everything else is set
  in the interface after the first login: the currency (from the country), the accounting and its parts (the container begins like the
  web installer, with invoices only), the data of the organisation, invoices, retention, AI processing, time zone, digest time, approval
  days, reply-to, sending limits, IMAP and the mail test mode. A removed variable that is still set is named in the log at every start;
  `KASMIN_MAIL_TEST_ADDRESS` stops the set-up, so that no real mail goes out while somebody tests
  ([Docker](docs/installation/docker.md#good-to-know)).
- **Four things less to understand.** The menu item *Consents and opt-outs* is gone: the person page shows the consents of a person, the filter
  *Newsletter* of the list of people who gets it; every consent stays stored as proof (REST `GET /consents`, the data copy). Expense claims in
  the portal no longer ask for a *category* and a *cost centre*: the treasurer chooses them at the approval. The import of people from a file no
  longer asks for a *name of the source*: every file has the source `datei`. The buttons *Import* and *Export* of forms (JSON) are gone from the
  admin interface; REST and MCP keep the definition of a form.
- **Mails about a registration a minor made itself go to its legal guardians as well** – the confirmation, the offer of a place, the
  confirmation of the cancellation and the mails of automations about it, as the portal and the invoice already do. What somebody of legal
  age at the start of the event registered itself still goes to that person alone.
- **BREAKING: two kinds of reverse proxy instead of seven.** *Cloudflare* or *Own proxy* (nginx, Apache, Caddy, Traefik, HAProxy …, with the
  addresses it connects from); the switch moved from the top of the global settings to a section *Technical* at the end. An own proxy is
  believed the address of the visitor (`X-Forwarded-For`, or `X-Real-IP` without it) and the scheme, only from its addresses – never
  `X-Forwarded-Host` or `-Port`, so Apache needs `ProxyPreserveHost On` ([Proxy configurations](docs/installation/technical/proxies.md)).
- **BREAKING (REST, MCP): the sender is part of the mail account and can no longer be changed over the API.** Only an administrator
  changes name, address and reply-to, on the mail page; an API token could otherwise send every reply of the families elsewhere.
  `GET /mail-sender` (tool `get_mail_sender`, `mail:read`) reads who sends; `/sender-profiles` and the tools `list_sender_profiles`,
  `create_sender_profile` and `update_sender_profile` are gone. The table `sender_profiles` is gone, its columns are in `mail_accounts`.
- **REST, MCP: the audit log shows only the categories of the areas the token may read**, as a role sees only the log of its areas:
  besides `audit:read`, `people:read` for people, forms and privacy, `events:read`, `health:read`, `finance:read`, `mail:read`,
  `automations:read`, and `settings:write` for login and security and for the system. Naming another category answers `403`.
- **REST, MCP: the data copy of a person with invoices needs `finance:read`** as well (`GET /people/{id}/export`, `export_person_data`).
- **REST, MCP: `PATCH /settings` has the settings of the pages that were missing:** the number format and the next number of the invoices
  (to go on with the numbers of an earlier program; of the current year with `{year}`), which template prints what
  (`document_template_*`) and the colour of the mails; the settings of the invoices also with `finance:write`, as for treasurers. The age
  from which children log in themselves, how long a role for the own events keeps its rights, the updates, the language and the secrets
  of the backups stay in the admin interface: `422` with the reason; the settings of the newsletter name `PATCH /newsletter`.
- **BREAKING (REST, MCP): one rule for removed fields.** A field the admin interface no longer has is refused with `422`, whatever its
  value, named as no longer supported with what to do instead – no longer ignored: an older script gets a clear message instead of the
  full price for a role discount, a binding registration or another cost centre. This covers among others `registration_binding`,
  `role_discount`, `installments[].cost_center`, `paid_add_group`, `applies_to`, `groups`, `unique`, `reminder_days` and `edit_area` of a
  custom field, `carry_over`, `scope`, `sensitivity`, `list_use`, `send_reminders` and `mail_templates` of a form definition, `combine` of a
  mailing, `text` of a mail template, `use_account_numbers`, `per_person`, `per_supplier`, `confirm_overwrite` and `locale`
  ([REST API](docs/api/rest.md#basics)). `unique` is no longer in the answer of a custom field: only an automatic number is unique.

### Fixed (N11)

- **SQLite: two requests that write at the same time take turns.** With the database in a file (the Docker image without a database
  server) one of them failed at once with *database is locked* – a click while another person saved, or while Kasmin worked in the
  background. Now the second one waits for up to ten seconds until it is its turn. A failed booking names no values of its query in
  the log or on *Periods* when the database was locked either ([Database](docs/installation/technical/database.md#the-prefix-of-the-tables)).
- **A second role and a price by age can be added again** in the form of an event; the buttons *Add role* and *Add price* did nothing. The dates of
  such a price are no longer cut off on a small laptop.
- **An event from a template no longer gets a hundred times the sibling discount and the cancellation fee**, when the template was chosen in the form
  *Create event*.
- **Dates that a template fills into a new event keep their time.** Outside of UTC they were an hour or two later, and a day too early for an event
  that starts soon after midnight.
- **Registrations at the same moment no longer take more places than there are.** On MariaDB and MySQL, several registrations in
  the portal or through public forms within the same moment could all take the last place.
- **No error page when two people do something at the same moment** on MariaDB 11.6.2 or newer: who had to wait for the other one – for the next
  member number, a place, a booking – was refused with *Record has changed since last read* instead of going on
  ([Hosting](docs/installation/technical/requirements.md#database-versions)).
- **An invoice gets one number, also when two people issue it at the same moment.** It could get two, and the first one was missing in the
  numbers for ever; and of several invoices issued in the same second most failed. A draft that is being issued can no longer be deleted or
  recalculated by somebody else either.
- **Issuing invoices no longer gets stuck.** Saving the invoice settings while somebody issued an invoice set the next number back, and switching on
  numbers per year in the middle of a year began at 1 again: from then on no invoice could be issued. A number that is taken is skipped now. All
  settings pages keep what was changed elsewhere since they were opened.
- **An offered place can be accepted once, and only in time.** An offer that had just run out could still be accepted, and then two
  people had the same place; a double click sent two confirmations.
- **Rules of groups and automations tell nobody what a hidden field says.** REST and MCP showed the value of a rule on health data also to
  tokens without that right, and so did the form and the audit log. Whoever may not see the field now sees that there is such a rule,
  cannot change it, and gets no number of people who fit. The same holds for a field in the trash.
- **A mail server that says nothing no longer holds up a page for a minute.** Mails that a page sends itself, a login link for example, wait
  15 seconds at most for each answer, and the mails about notices of the system go out after the page.
- **A bank statement does not come in twice**: the same file with other columns is refused, also when its bank account was named only once, and two
  imports at the same moment no longer end with an error. Read with the wrong columns, it can be read again once its payments are gone.
- **Who was registered by the team does not disappear from the kitchen list.** Nobody had asked them the questions of the registration yet, e.g. about allergies, and the list
  took that for "nothing to report". Now it says *Still missing*.
- **The link *Help for this page* stays.** It was gone as soon as somebody sorted a table or opened a dialog.
- **Names of downloaded files keep umlauts readable**: `Kueche-….pdf` instead of `Kuche-….pdf`.
- **In francs an expense claim has no payment code.** The code is always in euro: a banking app would have paid CHF 50 as EUR 50.
- **A mailing that is prepared twice at the same moment writes to everybody once**, and nobody can send it while it is being prepared again: a part of
  the people never got it, and it counted as sent. Files taken off a mailing are deleted.
- **A mail that waits for an approval also says that its invoice was corrected or that the address has changed.**
- **An `Idempotency-Key` also covers the files of a request**: the same key with another file is refused instead of answered as the first one.
- **Dates copied from other programs** are read the same way in the browser and on the server, also with no-break spaces.
- **Notices of undeliverable mails are recognised more often**: also when a mail server quotes the mail only as an attachment.
- **Date fields of the administration show the date as the language writes it** (*31.12.2026*, *31 Dec 2026*), no longer *Dez. 31, 2026*.
- **The summary of a collapsed role in the event form showed a hundred times the price** (the price itself was right).
- **Anonymising a person also deletes the reason of an offer and of a reserve place.** They stayed with the anonymised registration. All
  fields for such reasons ask for no health data.
- **The reasons of an offer, a reserve place, a special price, a cancellation and of skipping somebody on a waitlist are no longer in the audit log**, only that there was one: the
  log stays when a person is anonymised. They are in the copy of the data of the person instead.
- **An expense claim without a receipt**, e.g. for mileage, can be submitted in the portal with a tick at *There is no receipt*.
- **The pages with the description of the REST API no longer keep the server busy.** Every call of `/docs/api` made it read the whole
  program for many seconds, and the pages are public. The Docker image now brings the finished description, as the release package
  does, and the address in it is the one from the settings, not the one of the request.
- **Without children, nothing speaks of children**: with *Use children and legal guardians* off, no page, hint, mail or automation of the standard
  content names legal guardians, siblings or families any more. Some words are simpler for everybody: *View the portal of this person*,
  *Sign-up for the portal*, the right *People and groups*.
- **The name of another person can be given without JavaScript** in forms that ask for a person.
- **An empty list says why it is empty**: *No person yet* only when there is none. When the search or a filter leaves nobody over, the list says
  that nothing matches, and *Reset search and filters* shows everything again.
- **The steps of the installer fit on a phone**: all seven numbers are visible on a narrow screen, and no name is broken in pieces.
- **The cross that empties a select with a search is easier to hit:** 24 px, on a phone 44 px, instead of 16 px.
- **Every field of the administration has a frame.** The columns of a list of an event, the filter of a person's timeline and the fields above the
  preview of a mail looked like plain text; the fields of the accounting reports and the backups had a very faint frame.
- **The set-up script says in plain words what is wrong with the database**: the user or the password, the name, or a server that does not answer.
  The message of the server stands below, for the hoster. Before, *SQLSTATE[HY000] [1045] Access denied …* was all.
- **A development build shows the date of its package** in the set-up script, no longer the day the branch was offered for the first time.
- **The lists of requirements are in the language of the page**, in the installer and before an update: *PHP-Erweiterung intl* instead of
  *PHP extension intl* on German pages.
- **Hints name the page where a setting really is**, e.g. *Administration → Global settings → Backup outside the server*. The guide *First steps* names
  the buttons as they are called now.
- **The preview of a mail template speaks one language.** Its example data and the examples next to the placeholders are in the language of the page:
  *Guten Tag Alex Muster … Sommerlager* on German pages, no longer *Guten Tag Alex Example … Summer camp*; dates look as in a real mail.
- **Confidential questions of an event stay confidential once there are answers.** With the right for forms alone they could be made less
  confidential, because only answers to person forms counted; answers to registrations and to public forms that still wait count now, too.
- **A form that was changed in another window is no longer overwritten.** The second window saves nothing and says so; what was entered there
  stays on the page. The same holds for the choices of a custom field.
- **The portal says which answers have to be looked at again** when a form could not be saved, with a way to each of them, and puts the focus
  on the first one.
- **A sibling or member discount is taken off once per person**, also when several instalments have *Apply discounts*: the first such
  instalment takes it, a later one only what did not fit. Before, each of them took the whole discount. The statistics count a
  discount on two invoices as one person.
- **BREAKING: *Apply discounts* is on for every new instalment, wherever it is created.** In the form it was on already; an instalment created
  through REST or MCP without `discounts_apply` had it off and gave no sibling discount although one was set up. Send `discounts_apply: false`
  for an instalment that is to stay the same for everybody.
- **An offer of a place ends after its deadline in every installation.** Before, it ended only with the automation *Expire unanswered offers*
  switched on, which is off after the installation: the offer kept the place and could not be accepted any more. The cron job ends it now; with
  the automation on as well nothing happens twice.
- **A reminder fee belongs to the day at the same place of the list**, also when the days are not entered in rising order: days `21,7` with
  fees `0;5` charge 5.00 after 7 days, no longer after 21.
- **The help of a custom field no longer suggests the area *Health data* as a place for health data.** It says that fields are stored
  unencrypted and that allergies, medication and diagnoses belong into a form; the documentation says the same next to its example.
- **Stored keys are no longer shown in place of words**: the portal says *Messages by e-mail: No* instead of *optout_all: No*, the list of consents
  names kind and source, and the members of a group and the timeline of a person say how somebody joined (*by hand, several at once* instead of *bulk*).
- **The trigger *A field of a person changes* no longer offers *Language***, which people have not had for a while: an automation with that field
  alone never started.
- **The help of *Scope* of a role names where the days after the end of an own event are set**, instead of a fixed 180 that may have been changed.
- **The public page of an event shows a contact telephone number also when neither a name nor an e-mail address is entered.**
- **Example addresses fit any club**: `club.example.org`, in German `verein.example.org` (before `camp.…` and `ferienlager.…`), in the field
  *Public address*, the set-up script, `compose.yaml` and the documentation. The documentation calls the area *Finance*, as the menu does,
  where it said *Accounting*.
- **The list of groups reads the column *Last 30 days* with two queries for the whole list**, no longer with two for every group.
- **The texts for AI assistants (MCP) fit**: Kasmin is described as software for any club, everybody is addressed formally, and `reminder_days_before`
  of an event is described as days before the due date of an invoice, not before the start.
- **The `.env` of a new installation has no lines for Redis, Memcached, AWS, broadcasting or Vite any more**: Kasmin uses none of them, and the
  set-up script copied them from `.env.example`. An existing `.env` stays as it is; the lines do no harm there.
- `php artisan kasmin:invoices:remind` describes itself correctly: nothing calls it, and it queues the reminders without an approval.

### Removed (N11)

- **BREAKING: the installers ask only *Use accounting?*** Budgets, cost centres and funds start off and are switched on when needed under
  *Finance → Settings → Accounting*. Gone: the three boxes of the web installer, the options `--budgets`, `--cost-centers` and `--funds` of
  `kasmin:install` and the container variables `KASMIN_BUDGETS`, `KASMIN_COST_CENTERS` and `KASMIN_FUNDS`
  ([Installation](docs/installation/technical/installer.md#accounting)).
- **BREAKING: a fund is no longer assigned to a bank or cash account.** The comparison of a fund with an account said little – a fund counts
  open invoices and claims, an account does not –, so the field, the column and the difference on the funds page and in the box *Bank and
  cash accounts* are gone. REST: `account` and `account_difference` of a fund and `funds`/`funds_difference` of a bank account are gone;
  `account` sent to `POST|PATCH /accounting/funds` is ignored. MCP `create_fund`, `update_fund`, `list_funds` likewise.
- **The switch *Own numbers per year* is gone: the number format decides.** With `{year}` in it the invoice numbers start with 1 every year
  (2027-1 … 2028-1), without it they run on over the years; *Next number* is then the next number of the current year. A number given
  once – also one of the invoice archive – is never given again; importing the archive continues every year after its highest number
  ([Invoices](docs/money/invoices.md#set-the-invoice-settings)).
- **BREAKING: the switch *Use account numbers* is gone.** Every account has the field *Number (optional)*; an account shows its number
  whenever it has one, and the overview offers *Sort by account number* once an account has a number. The export for the tax adviser
  still says how many accounts of the period have no number. REST: `use_account_numbers` is no longer in `GET /settings`; sent with
  `PATCH /settings` it is ignored ([Account numbers](docs/accounting/chart-of-accounts.md#editing-accounts-and-groups)).
- **Reminder fees are gone.** The setting *Reminder fees* (amounts per reminder level, separated by semicolons), the fee invoice that came with
  a reminder and the system account *Reminder fees* are removed; reminders themselves work as before. An association that charges a fee
  issues a single invoice for it ([Invoices](docs/money/invoices.md#know-reminders)).
- **BREAKING: the journal has no PDF any more.** A year of bookings had to be printed in parts on a small web hosting, and nobody reads thousands
  of rows on paper: the journal comes as Excel or CSV (the export for the tax adviser stays). The report pack names the number of bookings
  instead of printing the journal. REST: `GET /accounting/reports/journal?format=pdf` answers 422, `part` and the header `X-Journal-Parts`
  are gone ([Reports](docs/accounting/reports.md#reports)).
- **BREAKING: a form field has fewer settings.** *Carry over to next year* is gone: every answer is prefilled again, also after the yearly confirmation is
  due (an outdated note is changed when the form is confirmed). *Confidentiality* in three levels is one tick, **Confidential**: what was *health* or
  *ID/insurance number* is confidential, as before (encrypted, never in mails, notifications or logs, only for who may see health data), the standard health
  form keeps all its confidential fields. *Asked: once per family* is gone: the question of an event stands at each child, and nothing is stored for a family any
  more. REST and MCP: in a form definition `carry_over`, `scope` and `sensitivity` of a field are replaced by `confidential` (true/false); an older definition that
  still sends `carry_over` or `scope`, or `sensitivity: normal`, is read and the value is ignored, but `sensitivity: health` or `identity` without
  `confidential: true` answers 422, because ignoring it would show the answers to more people.
- **BREAKING: one mail template for all forms.** The four mail templates a form could choose (first request, yearly confirmation, reminder) and the
  six standard templates *Fill in a form*, *Yearly confirmation of a form*, *Health form …* are replaced by one, **Reminder of a form**: it names the form,
  asks to fill it in or to confirm the prefilled answers, and the association may edit it like any template. The two ticks *Ask for it for events* and
  *Send reminders* are one: the automation *Form reminders* and the button *Remind* of the list *Forms still missing* go for every form that is asked
  for for events. REST and MCP: `send_reminders` and `mail_templates` of the form definition (and `send_reminders` of `GET /forms`) are gone; an older
  definition that still sends `mail_templates` or `send_reminders: true` is read and the values are ignored, `send_reminders: false` for a form with
  `track_missing: true` answers 422 (ignoring it would send mails nobody wanted).
- **BREAKING: "Send" sends a large mailing at once.** The setting *Approval for mailings above … mails* is gone: after *Prepare*, *Review* and the question at
  *Send* nothing waits for a second decision any more. What an AI assistant without the right to approve sets off still waits for an approval (status
  *Waiting for approval*); the automation for it is now called *Approve mailings of AI assistants*. REST and MCP: `mailing_approval_above` of
  `PATCH /settings` and `update_settings` is gone (a request that still sends it answers 422).
- **BREAKING: a group gives no roles any more.** A role is given to a person, with its first and last day and, where it counts for the own
  events, for one event. The tab *Roles* of a group is gone, and with it the special rules for the members of such groups: whoever may edit
  people changes the members of every group kept by hand, and forms, payments, imports and automations may fill each of them. The team of an event has its rights as
  before through the role *Team* or *Leader* and the registration in the team. The rule *Role* of a group stays. REST: `/groups/{id}/roles`, `roles` of a group and
  `via_groups` of `GET /people/{id}/roles` are gone; MCP: `list_group_roles`, `assign_group_role`, `remove_group_role`
  ([Roles](docs/administration/roles.md#assign-a-role)).
- **BREAKING: the second factor** (authenticator app), which only the line `KASMIN_SECOND_FACTOR` in `.env` could switch on, is gone. Kasmin has
  one way to log in: the link or the code in a mail. Every login with an administrative role is still reported to all administrators, and
  saving the key still asks for a code by mail. REST `GET /people/{id}/login` and MCP `get_login` have no `second_factor` any more
  ([Login](docs/administration/login.md)).
- **Saved views of lists** (the button *Views*) are gone. Search, filters and sorting of a list stay while somebody is logged in; a lasting
  selection of people is a group with rules ([Lists](docs/events/lists.md#work-with-search-and-filters)).
- **BREAKING: no more unsubscribing from single event series or groups.** The page behind the link in every mail offers
  *Unsubscribe from the newsletter*, *Receive no more information about events*, and the deletion of the data; mail programs still unsubscribe
  with one click (RFC 8058). Mailings no longer leave out people per event series or group; mails about the own registrations and
  invoices still come to everybody. The consents have no columns `subject_type` and `subject_id` any more; a stored kind that
  Kasmin no longer knows is shown as it is stored ([Mail](docs/communication/mail.md#who-gets-which-mails)).
- **BREAKING: a custom field is for everybody.** The setting *For whom: Only members of chosen groups* of a custom field is gone; every
  place that read a value had to ask first whether the field "applies". A field that does not concern somebody stays empty; values that
  were hidden are shown again. For a question only a group must answer, make a
  [form for that group](docs/people/person-fields.md#when-do-i-use-it-when-something-else) – forms for chosen groups stay, and so does
  who may see and edit a field. The import no longer leaves out a value because of the groups of a person. REST and MCP: `applies_to` and
  `groups` of a custom field are gone (values sent are ignored), `GET /people/{id}/fields` has no `applies`, `PATCH /people/{id}/fields`
  no longer refuses a value because of groups, and `affected` of `DELETE /groups/{number}` names only `forms`.
- **BREAKING: no mail after a form.** The *thank-you mail after filling in* of a form and the *summary by e-mail* are gone: the summary
  sent the health data of a child as a PDF by unencrypted mail, which Kasmin avoids everywhere else. The portal says that the form is
  saved, and the answers can be read there at any time. The mail templates *Thank you for a form* and *Thank you, health form confirmed*
  are no longer installed. REST and MCP: `thanks` in `mail_templates` of a form definition is gone (refused with 422, as every unknown
  kind).
- **BREAKING: a registration is always binding.** The tick *Registration binding immediately* of an event and the state *Requested* are
  gone: such a request was on no list, got no invoice, and nobody was told when the team confirmed it. Where the team decides who takes
  part, tick *New registrations go to the waitlist* in the role and offer the places from the waitlist
  ([Waitlist](docs/events/registration.md#keep-the-waitlist)). The dashboard no longer counts *Registration requests to confirm*. REST and MCP:
  `registration_binding` of an event is gone (a value sent is ignored), and `requested` is no status of a participation any more (refused
  with 422).
- **The tick *Edit single mails before sending* of a mailing**: it was saved and had no effect. A single mail is edited in the list of mails of its mailing, as before.
- **BREAKING: a mailing has no second choice of sending times and no choice between groups and event.** *Send from* takes the date and
  time typed in; the *quick choice* next to it is gone. Groups and an event always add up, and the preview says so; the choice *Only who
  is both* is gone – filter the list of people by group and event and use *Write to the selected* instead. REST and MCP: `combine` of a
  mailing is gone and no longer returned; `combine` = `and` is refused with 422 (an older script would otherwise write to more people),
  `or` is ignored ([mailings.md](docs/communication/mailings.md#who-gets-a-mailing)).
- **BREAKING: the mail account has two ways of sending instead of three.** *Mail server* is the server of the provider or a relay; user name
  and password are optional (a relay without login works), and Kasmin never signs there. *Directly to the mail servers of the recipients*
  signs with DKIM when a key was generated and sends unsigned without one – the form and the system status (a warning instead of an error)
  say that many receivers then treat the mails as spam. The way *SMTP relay without signature*, where Kasmin signed for a relay, is gone
  ([mail.md](docs/installation/mail-server.md#two-ways-of-sending)).
- **BREAKING: an event has no meeting point and no place of return any more** (`meeting_point`, `return_point` in REST and MCP); only mails
  could show the first, nothing the second. Write them into the description or the mail. A mail template of your own that still contains
  `{{ event.meeting_point }}` is refused with a message that names it: take the line out.
- **BREAKING: registration rounds are gone** – the tab of the event, the automation, `GET|PUT /events/{id}/rounds`, the MCP tools
  `list_registration_rounds` and `save_registration_rounds`, and accepting an offer by paying (`registration.by_payment` in mail
  templates). Instead: new registrations go to the waitlist, and the team offers places. An instalment with *Payment confirms the
  place* still confirms it. The mail template *Place offered* has the key `place_offer`.
- **BREAKING: kinds of roles are only *Participant* and *Team*.** *Care* is now *Team*. Divisions into groups, rooms and duties propose
  the roles that legal guardians register for.
- **BREAKING: role discount, *Counts as sibling* and *Who pays the full price* are gone.** Give a role its lower price directly. For the
  sibling discount everybody counts whom legal guardians register, and the oldest child is always the first
  (`role_discount`, `counts_as_sibling`, `sibling_order` in REST and MCP).
- **BREAKING: one order for every waitlist:** priority first, then the date of the registration. Priority is a tick with a reason of
  your own; that a sibling takes part is shown, but changes nothing by itself. The order per role and group (`waitlist_order`) and the
  fixed reasons are gone. REST and MCP can give priority and skip somebody (`priority`, `priority_reason`, `skip_reason`).
- **BREAKING: the reminder and the automatic release of reserve places are gone** (`reserve_reminder_on`, `reserve_auto_release`).
  The team releases them by hand.
- **BREAKING: flat rates of an event are gone** – the tab of the event, `GET|PUT /events/{id}/flat-rates`, `…/flat-rates/copy`,
  `POST /flat-rates/{id}/assign`, four MCP tools, and `flat_rate` and `quantity` of an expense claim. Mileage and other fixed
  amounts are ordinary expense claims ([Expense claims](docs/money/expenses.md#enter-a-claim-centrally)).
- **BREAKING: advances are gone** – the page, the account *Advances*, the report *Open advances*, the choice in the portal, the REST
  endpoints `/advances…`, seven MCP tools, `advance` and the status `settled` of an expense claim, and the booking kinds `advance`,
  `advance_return` and `write_off`. Instead, give the kitchen or a team a cash box of its own
  ([example](docs/money/expenses.md#give-money-in-advance-into-a-cash-box-of-its-own)).
- **BREAKING: the automation *Notice: child turns 14* is gone** (`age_notice`).
- **Kasmin no longer reads or stores replies from the mailbox.** With IMAP it loads only the notices that a mail could not be delivered,
  and keeps only the answer of the server; undeliverable addresses are marked as before
  ([E-mail](docs/communication/mail.md#check-undeliverable-addresses)).
- **BREAKING: emergency contacts are no longer linked to the person they name.** The copy of the data has no `emergency_contact_of`
  any more; anonymising a person deletes the contacts it entered, not those of other people.
- **BREAKING: legal guardians always see what their minor child registers itself.** The setting *What a child registers itself*
  (hidden / informed / visible) and its mail template *Notice: own registration* are gone: the legal guardian sees such a registration in the
  portal, in the calendar feed and in the copy of the data, mailings to the event reach it, and the invoice goes to it as for any other
  registration of the child (before: to the child). The mails of the registration itself still go to who registered. The setting *Guardianship
  ends at age* (14–25) is gone too: a guardianship ends at 18 for everybody, a person of 18 or older gets no legal guardian, and new public forms
  start with the minimum age 18 ([Who pays](docs/people/families.md#who-pays)).
- **BREAKING: a custom field has one choice *Who sees and edits it*** instead of *Who sees it* and *Who edits it* with eleven areas each:
  everybody with access to people (default), only who may see health data, or only who may see finance. Who may edit that area edits the
  field. *Unique* is gone (an automatic number such as the member number stays unique), and so is *Reminder before expiry*: Kasmin reminds
  nobody of expiring dates any more – the notification topic *Expiring dates*, the command `kasmin:person-fields:remind` and its cron task and
  the colours *expires in … days* / *expired* on the person page are gone; a filter or a group with the rule `today` to `today+30` finds them
  ([Custom fields](docs/people/person-fields.md#decide-who-sees-and-changes-a-field)). REST and MCP: `view_area` takes `people`, `health` or `finance`;
  `edit_area` is gone and refused with `422` when it differs from `view_area`; `unique` and `reminder_days` are ignored; `reminder_days` is no longer returned, `unique` is true for automatic numbers only.
- **BREAKING: no login before the minimum age for a single child.** *Allow the login before the minimum age* and *Withdraw the early login*
  on the person page are gone; a child logs in from the minimum age of the settings, without exceptions. Who wants younger children to log in
  lowers the minimum age (*Administration → Organisation*). REST: `POST /people/{id}/login/early` is gone (`404`) and
  `GET /people/{id}/login` has no `early_login_allowed_at`; MCP: `set_early_login` is gone; the copy of the data has no early login
  ([Login](docs/administration/login.md#change-the-minimum-age)).
- The tables of a job queue and `QUEUE_CONNECTION` (Kasmin never used a queue worker), the developer tool `laravel/tinker`, 129
  texts that nothing used, and the code that read data, logins, settings, backups and files of versions before 0.66.
- **BREAKING: five shipped automations that repeat a button are gone** – *Close the event*, *New position on the waitlist*, *Release places of
  unpaid invoices*, *Deposit invoices* and *Balance invoices*, and *Information before the event*. What they did is a button: *Change status* in the
  list of registrations, the place on the waitlist in the portal, the filter *overdue* and cancelling by hand, *Invoice run* in the invoices, and a mailing with
  *Send from*. Whoever wants it automatic builds an own automation. With them go the actions, the column `participations.notified_position`, the mail
  template *New position on the waitlist* and the settings of these actions in the form. REST and MCP: the `action` values `close_event`,
  `waitlist_positions`, `payment_followup`, `invoice_run` and `send_template` and the settings `template`, `statuses`, `to`, `installment` and `days` of a
  standard automation are gone (a request that still sends one is answered with `422`).
- **BREAKING: the head of an automation is its name, *Active* and the mode** – *Runs by itself* or *Asks first*. The mode *Manual only*, *Maximum
  actions without approval* (fixed at 200), *Approvals needed* (one decision is enough, a denial cancels) and *Approved by* are gone; whoever has the right
  *Automations: Edit* decides about the requests and is asked by mail. The table of single approvals and the columns `automations.approver_roles`,
  `max_items` and `approvals_needed` are gone. The forced approval of mailings started by an AI token is unchanged. REST and MCP: `max_items`,
  `approvals_needed`, `approver_roles` and `approver_roles_default` are gone from `create_automation`, `update_automation` and the answers; a request that still
  sends one of them or `mode: manual` is answered with `422` instead of being ignored, so nobody gets one approval where it asked for two.
- **BREAKING: nobody approves from the mail without a login any more.** The mail about an automation that waits names what is planned and has one button,
  *Review and decide*; it opens the request in *Administration → Automations → Runs and approvals* after the normal login. The personal links with their own
  page (`/approvals/…`), the table `automation_approval_tokens` and the closing of such links when a login is locked are gone – a forwarded mail
  decides nothing. REST and MCP have no approval links; `POST /people/{id}/login/lock` no longer counts `approval_links`.
- **The trigger *Field of a person changes* and the choice of one form in the reminders of forms are gone.** Changes of a person are told to the team by the
  notification *Profile changes*; the reminders always cover every form that is asked for for events (the switch of each form stays). REST and MCP: the trigger
  `on_person_changed`, its setting `trigger_config.fields` and `config.form` of the form reminders are answered with `422`.
- **BREAKING: a person form has no minimum age.** *Maximum age* stays; who needs a form only from an age takes a form for a group by rules. REST and MCP: `min_age`
  of a form definition is gone from the answers and refused with `422` (a form that ignored it would be asked of younger people).
- **A login link opened where somebody else is logged in only says *Please log out first*.** The button *Log in here in this browser instead*, its route and the
  audit entry `login.switched` are gone; the code for the browser that asked for the login stays, and so does the protection against switching by accident.
- **A new event comes from a template in one way: *From a template …* (or copy).** The select *Template (optional)* in the empty form of an event is gone (it filled
  the form first and copied roles, prices and payment plan after saving), and so is the choice of four fixed role templates in each role – the kind of the role already
  proposes *Registered by*. REST and MCP are unchanged.
- **BREAKING: the instalment of an event no longer has *After payment: add to group / remove from group*.** The payment still confirms the place; whoever wants more builds
  an own automation (*Status of a registration changes* → *Confirmed* → *Add to group*). REST and MCP: `paid_add_group` and `paid_remove_group` of an instalment are gone.
- **The form of an event loses three fields nobody could explain: *Reminder … days before the due date* per event, *Announce on* and *Map*.** The days of the reminder are the
  setting of the invoices (*Reminder before the due date*), the status *Announced* is set by hand (registration opens and closes by date as before), and the address is the
  place. REST and MCP: `reminder_days_before`, `announce_at` and `map_url` of an event are gone from the answers and ignored in requests.
- **A person on a waitlist cannot be skipped any more** (events and groups): the action *Skip* and *No longer skip*, the columns `skipped_at` and `skip_reason` of
  participations and group waitlist entries and the mark *Skipped* are gone. The first in line gets the offer; the team can offer a place out of turn with a reason or give a reserve place.
  REST and MCP: `skip_reason` of `PATCH /participations/{id}` (and `update_participation_status`) and `skipped` in the answer are gone; a request that still sends a
  reason is answered with `422`, as ignoring it would offer the place to somebody who was to be left out.
- **BREAKING: the personal calendar address is gone.** The portal no longer makes a secret address with the own registrations, those of the children and
  the events one organises; it showed names of children and the state of every registration to whoever had it, for a few dates a year. The public
  calendar (all events or per series) and the confirmation mail stay. Gone with it: the button *End the calendar address* on the person page, the
  address `/calendar/{token}.ics`, REST `GET|DELETE /people/{id}/calendar-link` and the MCP tools `get_calendar_link` and `revoke_calendar_link`.
- **BREAKING: four commands only for the command line are gone**, each doubling a way of the interface: `kasmin:config:export` and
  `kasmin:config:import` (templates and automations as a file), `kasmin:import:people` with `KASMIN_WEBLING_KEY` (the wizard *People → Import
  people* reads files and Webling the same way), and `kasmin:invoices:remind`, which queued every due payment reminder without the approval
  of the automation *Payment reminders* – reminders now go out only through it.
- **BREAKING: the field types *Repeatable group* and *Person (choose one or enter a name)* are gone.** Rows of a question (e.g. medicines
  with dose and time) are a text with several lines, and a person is a text with the name. The health form of a camp asks *Co-insured with*
  as a name and *Insurance number* as its own text, checked like the number of the child; the own list *Insurance* shows both. REST and MCP:
  a form definition with a field of the type `repeater` or `person`, or with `options.fields` or `options.number`, is refused with 422
  ([Forms](docs/events/forms.md)).

<!-- N10 -->

Package N10: feedback on the installer (set-up script and `/install`).

### Changed (N10)

- **The database is set up in stages.** *Install* in step 7 no longer sets up the database in one request (Cloudflare stops a
request after 100 seconds): the page shows *Setting up the database 4/9*, then *Creating the
  content*, a few seconds per request, and goes on after a reload or in another browser with the token; one stage at a time
  ([Installation](docs/installation/technical/installer.md#steps-47-in-install)).
- **Mail server (step 5).** Proposals with their origin: the MX of the domain of the public address (else of its parent domain),
  turned into `smtp.office365.com` or `smtp.gmail.com` for Microsoft 365 and Google, and the names of this server's addresses
  (PTR); only names that resolve; the first fills in the field. Port 587 with STARTTLS to begin with; changing the encryption
  sets its port, a note names the usual port when a typed one does not fit. *Check* shows the result in the step, *Continue*
  goes on (unchecked data after one question); checked data stay checked after *Back*. The sender is no longer filled in by
  itself – `kasmin@`, `no-reply@` and the user name are proposed. The warning about no encryption also knows a typed name that
  points to this server ([Mail server](docs/installation/technical/installer.md#mail-server)).
- **Standard content: a base set and "With children".** The standard content always creates a base set for adults (member
  number, membership types, event types and automations of a club); the box *With children* adds the health form with its
  mail templates, *General information*, the children's membership types and automations and the camp with sibling discount.
  New installations no longer get the form *Emergency contact and health*; the role `camp_leader` is named *Leader* there
(before *Lagerleitung*/*Camp leader*). The role `counsellor` is named *Team* with and without children (before
*Betreuung*/*Counsellor* with children). The roles are always created, also without standard content; the hints say so
  ([Templates](docs/installation/technical/installer.md#templates)).
- **Create children content later:** *Global settings* has the action *Create children content* below the switch for children;
  it creates only what is missing ([Families](docs/people/families.md#switch-use-children-and-legal-guardians)).
- **Set-up script:** a step bar that shows what is done; neutral colours; links to the sections of the documentation; a
  development build without signature needs a confirmation (*Checksum ✓, signature: none (development version)*); a mail
  server on this server is recognised by the addresses of its network interfaces. It writes `KASMIN_SETUP=script` to `.env`, so
  `/install` no longer asks again for the table prefix it set.
- **Step 7:** the disclaimer confirmed in the set-up script is only shown small with its date; the hint on the accounting is
  shorter.
- **Colours (WCAG 2.2 AA).** The Kasmin green stays the main colour, but only for buttons, links and active elements; pages
  are neutral light grey and white with almost black text. Buttons `#187f22` (white text 5.1:1) get clearly darker on hover
  (`#0e5216`, 9.4:1) – also in the admin interface, where the primary buttons were light green with dark text. One focus ring
  everywhere: 3 px dark green (`#0b3d10`) with a gap of 2 px. Fields, check boxes and secondary buttons have a frame with
  4.5:1 (was 1.4:1). Hints have a coloured edge on the left: success green, info blue, warning amber, error red. In the step
  bar of the installer a done step is a filled green circle, the current one darker with a ring, an open one a white circle
  with a grey frame. The set-up script and `/install` take their colours from one place (`ks_palette_css()`), the portal and
  the public forms from named tokens in `resources/css/app.css` (`kasmin-page`, `kasmin-field`, `kasmin-muted`, `notice-*`,
  …) ([UI guidelines](docs/development/ui-guidelines.md#10-accessibility)).

- **"Ferienlager" instead of "Lager" (glossary B9).** The German texts, standard content and documentation say *Ferienlager*;
  compounds in general terms: *Mappe der Veranstaltung* (before *Lagermappe*), *Leitung* (*Lagerleitung*), *Unterkunft*
  (*Lagerhaus*), *Teilnahmebeitrag* (*Lagerbeitrag*), *Rechnung der Veranstaltung* (*Lagerrechnung*); the example *Sommerlager
  2027* is *Ferienlager 2027*. In English: *event folder* (before *camp folder*), *leader* (*camp leader*), *accommodation*
  (*camp house*), *participation fee* (*camp fee*), *Holiday camp 2027* (*Summer camp 2027*). The event type *Lager (Kinder,
mit Übernachtung)* is *Ferienlager (Kinder, mit Übernachtung)*. The German example mail address is
  `ferienlager@example.org` (before `lager@…`). Keys, addresses and the API (`camp_leader`, `camp-folder`,
  `start_camp_folder`) stay
  ([glossary](docs/development/guidelines.md#terms-glossary)).

### Fixed (N10)

- `/install` read settings of the set-up script only through `getenv()`; on hosting where `putenv()` is disabled it now also
  reads `$_ENV`/`$_SERVER` (the confirmed disclaimer was asked again).

<!-- N9c -->

Package N9c (GUI review 12/2026, part 3 of 3): lists, phones and accessibility of the administration (findings G16–G18, G28–G30,
G32–G34).

### CI

- **Container images are cleaned up.** The workflow *Clean up container images* deletes, once a week, images in `ghcr.io/kasmin-org/kasmin`
  that nobody needs: release images and the newest image of `main` and `develop` always stay, the image of a commit (`sha-…`) stays 180 days
  when it was pushed to `main` and 30 days otherwise, the image of a branch while its pull request is open; signatures go with their image. A
  manual run only lists what it would delete ([CI](docs/development/ci.md#cleaning-up-container-images)).
- **A push to `develop` publishes the image of its commit** as `:sha-…`. The tag `:develop` still comes from the nightly run.
- The pages [CI](docs/development/ci.md) and [Signing releases](docs/development/signing.md) are a third as long: what runs when, what is
  required, how to reproduce a failure, the settings of the repository, how to sign and verify.

### Documentation

- **The rules for development are shorter and describe how Kasmin is really developed** ([guidelines](docs/development/guidelines.md)): for every
  association, simple first, explanations where they help, work on `develop`. They are in English only now.
- New [user interface guidelines](docs/development/ui-guidelines.md) (German and English): how the user interface is built
  (rules of N5, N7 and N9) and a checklist for every commit; linked from the development guidelines, CONTRIBUTING and the
  pull request template.

### Dependencies

- **Livewire 4.4.14** (critical advisory of 29 December 2026: code execution on the server for everybody who can log in to the administration).
- nette/php-generator 4.2.6 (advisory, high; only commands for developers use it).
- With 0.65.6: egulias/email-validator 4.0.7 and masterminds/html5 2.14.0 (security).
- With 0.65.5 (Dependabot #232, #233): Laravel 13.49.0, Filament 5.12.7, ImapEngine 1.29.4, Guzzle 8.9.1; for the build and the
  tests Vite 8.4.6, TypeScript 7.1.2, Playwright 1.66.1.
- Updated Laravel 13.47, Filament 5.12.6, Livewire 4.4.13, laravel/mcp 1.4.0, ImapEngine 1.28.0, Larastan 3.16.0,
  Rector 2.9.4, Vite 8.4.2 and Playwright 1.66.0 (minor and patch updates, no security fixes). Larastan 3.16 knows the
  types better: the PHPStan baseline shrank accordingly.

### Changed (N9c)

- **Lists keep what you searched (G16).** Every list of the administration keeps its search, filters and sorting for the session
  – after reloading the page or coming back from a record. A link with its own filters (e.g. from the dashboard) still wins
  ([Lists of the administration](docs/administration/dashboard.md#work-with-lists-and-forms)).
- **Filters plainly (G17).** *State* and *On* of the membership filter are **Membership status** and **Reference date** (empty:
  today), an empty choice says **All**, *Reset* is grey instead of red, the number at the filter button only shows while a
  filter is on, and every active filter is a chip with its own × above the list (also the action and dates of the audit log).
- **Bulk actions name the count (G18).** The button says *Actions for 3 people* (*registrations*, otherwise *entries*) instead
  of *Bulk actions*; its menu is wider and no entry is cut off.
- **Yes/no columns (G30).** Where *no* is the normal case (reserve place, edited mail, administrator role, MCP and health data of
  an API token), *yes* is a grey badge and *no* an empty cell instead of a red X in every row.
- **Lists on a phone (G32).** People, events, invoices and the registrations of an event show on a phone the name, the status
  and the key number per row; the other columns from 768 px on. The list of people has a column *Person* with the age on a phone
  (not in the export) and shows fewer columns at first: the age instead of the date of birth, *Member since/until* only when
  switched on. *View*/*Edit* of a row are left out on a phone where the row opens the record.
- **Tabs below a person on a phone (G34)** are a select list *Section*.
- **Keyboard, contrast, touch (G28, G29, G33).** A ring of 2 px in the primary colour shows the focus of the keyboard on links,
  buttons, menus and tabs; placeholders are darker (about 4.8:1); on a phone buttons, icon buttons, menu entries, tabs and page
  numbers are at least 44 × 44 px and check boxes 22 px
  ([details](docs/administration/dashboard.md#work-with-lists-and-forms)).

<!-- N9b -->

Package N9b (GUI review 12/2026, part 2 of 3): events, navigation, dashboard and forms of the administration (findings G1, G3–G8,
G10–G15, G20–G26, G31, G35, G36), the event lists follow hidden fixed fields (243A) and a public logo (247B).

### Added (N9b)

- **Public logo and country of the organisation (247B, G6).** *Administration → Organisation → Public logo*: a PNG, JPG or
  WebP (checked by its content, at most 1 MB, no SVG) shown in the head of the portal and of the public forms next to the name
  of the organisation, served without login at `/logo/…` with `nosniff`. *Country of the organisation* is proposed as the
  country of a new person. REST/MCP: `public_logo` (address in `GET /settings`, base64 in `PATCH /settings` /
  `update_settings`, `null`/`clear` removes it) and `organisation_country` (ISO code)
  ([Public forms and portal](docs/events/registration.md)).

### Changed (N9b)

- **Dashboard: to do today (G15, G22, G24, G25, G26).** *To do* is **To do today**: first the warnings of the events (bus
  overbooked, registration closing within 7 days), then only the tasks with a number above 0; the rest is *Everything else is
  done.* (*All done – nothing is waiting.* with nothing to do). The registrations of the last 7 days are no task any more. The
  tile of an event writes the roles out (*Child: 19 of 20 places, 26 on the waiting list*), says *No registration yet.*
  instead of a dash and leads to the registrations of the event; *Forms for events* is left out while it is empty. The system
  notices are cards on the dashboard and one line (*2 system notices open – Show – System status →*) on every other page;
  *Dismiss* is **Remind me later** – a notice comes back after seven days while its cause is not fixed
  ([Dashboard](docs/administration/dashboard.md#read-the-dashboard), [System notifications](docs/administration/system.md#deal-with-notices)).
- **Navigation (G21, G23).** The tabs of a section of the finance (e.g. *Payments: Incoming / Outgoing*) stand below the title
  like normal tabs instead of above it. A number at a menu entry or tab says what it counts as its tooltip (*1 refund is
  waiting*, *3 payments to assign*).
- **Forms of the administration (G3, G7, G11, G12, G20, G22).** Sent with empty or wrong fields, every message stands at its
  field at once and stays – the browser's bubble (in the browser's language, first field only) is gone. E-mail address
  (with a dot in the domain), mobile number, postcode and date of birth are checked when the field is left. Date fields show
  the format of the language (*31.12.2026*) instead of the browser's. The person form uses the whole width; a person is named
  in full (*Edit Julian Baumgartner*); *Country (ISO)* is **Country**, *WL* in the event list **Waiting list**
  ([Forms of the administration](docs/administration/dashboard.md)).
- **Pages of an event (G5, G8, G13, G26).** Every event has tabs at the top: **Registrations** (the list of registrations
  and the waiting list, no longer below the form; also a row action of the event list and a link of the dashboard) · Edit ·
  Schedule · Groups, rooms, duties. The form is in tabs (*General*, *Roles & places*, *Prices & instalments*, *Registration
  rounds*); *More details* (address, map, contact, deadlines, reminders) is collapsed, and a saved role is collapsed with its
  summary (*Child · 20 places · 8–13 years · 420,00 €*). *Cancel the event*, *Take place after all* and *Delete* are under
  **More actions** (also *Delete* of a person). The forms of events and mailings keep a draft in the browser and offer
  *Restore* after a lost session ([Events](docs/events/events.md#know-the-pages-of-an-event),
  [Forms of the administration](docs/administration/dashboard.md#work-with-lists-and-forms)).
- **Event lists follow hidden fixed fields (243A).** As in the list of people since N8, the event lists and the attendance
  list leave out the columns of a fixed field hidden in the administration – gender, date of birth with the age, mobile
  number ([Fixed fields](docs/people/person-fields.md#fixed-fields-of-kasmin)).
- **Buttons say what they do (G4, G14, G35, G36).** The button of a create page names the record (*Create person*). A new
  mailing has only **Save as draft**; *End membership on …* for several people says *End the membership of 3 people* (up to
  five names) and **End 3 memberships**; *Repeat* of an event is **Copy as further dates**. The preview of a mailing says in words who gets it (*Goes to:
  members of "Choir" and people registered for "Summer camp" (Confirmed); for children to their legal guardians.*); its choice
  fields have their own placeholders and *Send from* the whole width. An empty list shows a neutral symbol instead of an *X*;
  mailings, events and people explain themselves and offer the first one
  ([Mailings](docs/communication/mailings.md#mailings), [Forms of the administration](docs/administration/dashboard.md#work-with-lists-and-forms)).

- **Switches (G1, G10, G31).** A switch that asks first keeps its position until the dialog is confirmed, and the floating
  *Save* never appears for a switch. A switch that depends on another is locked with a hint while that one is off (*Ask for
  the newsletter on other public forms* needs *Use the newsletter*). A locked switch is pale and grey; in Docker *Install new
  versions automatically* shows *off* with *Not available in Docker – update the container image*
  ([Settings and switches](docs/administration/system.md#change-the-basic-settings)).

<!-- N9a -->

Package N9a (GUI review 12/2026, part 1 of 3): public forms and portal, and one term per thing (findings G2, G9, G12, G19,
G27, G33, G37, G38).

### Added (N9a)

- **Privacy policy linked on public forms (G38).** New setting *Administration → Organisation → Address of the privacy
  policy* (REST/MCP `privacy_policy_url`): every public form and the sign-up link it at the tick *I have read the privacy
  policy …* (in a new tab). While it is missing, the system status shows a warning *Privacy policy*. The head of the portal and
  of the public forms shows the name of the organisation next to the Kasmin logo, and invoices in the portal say *Invoice R1
  (PDF)* ([Data protection](docs/administration/privacy.md#link-the-privacy-policy)).

### Changed (N9a)

- **Start page of the portal (G27, G33).** *Open tasks* is now **Please do** and also lists the other missing forms of each
  child and of the adult (e.g. *General information*), not only the forms asked for for an event. The card of a child says
  **Details →** and names its missing forms. With children, *My registrations* is **Own registrations (adults)** and shown
  only when there are own registrations, events open for adults or own forms. Links, ticks, invoice rows and expandable
  parts of the portal are at least 44 px high; an invoice row can be tapped as a whole
  ([The portal](docs/portal/overview.md#the-overview-page)).
- **Public forms: messages at the field (G2, G9, G12, G37).** After sending, each message stands below its field, which gets
  a red frame (`aria-invalid`, `aria-describedby`) and the focus; above the form only *Please check the marked fields.* The
  messages use the names the form shows (*Nachname*, *Datenschutzerklärung* instead of *last name*, *privacy*) and say what to
  do. An e-mail address needs a domain with a dot (*eva@x* is refused, also for the sign-up and the public API). Required
  fields have the red star, with a note above the form. The browser checks required fields, the e-mail address, the mobile
  number and dates when a field is left and before sending (without JavaScript the browser's own check stays). An empty tick
  *I am at least 18 years old* now says *Please confirm that you are at least 18 years old.*; the text for children comes only
  with a date of birth under the minimum age, in German now with *Sie* like the rest of the page. Ticks are 20 px and their
  whole row (44 px) can be tapped ([Public forms and portal](docs/events/registration.md)).
- **One term per thing (G19).** A glossary B1–B8 in the development guidelines
  ([Terms](docs/development/guidelines.md#terms-glossary)) and the texts follow it: the area at the top is **Finance**
  (German *Finanzen*); *Accounting* is only the part that can be switched on. The menu entry *Bank* is now **Payments** with
  the tabs **Incoming** / **Outgoing**, and both pages are titled *Payments*. *Duplicates* are **Duplicate entries**, *Bad
  addresses* **Undeliverable addresses**, the list of registrations of an event is titled **Registrations** (it also holds the
  waiting list). The rows of the dashboard are named like the menu entries they open (*Submissions to review*, *Possible
  duplicate entries*, *Undeliverable addresses*, *Assign payments*), and **Mail log: undeliverable (30 days)** opens the mail log
  with the new filter *Undeliverable (30 days)*. German only: *… anlegen* instead of *Erstellen* (button and title), *anzeigen*
  instead of *ansehen* (*R1 anzeigen*), *Suchen* in every search field. Menu paths in messages and in the documentation name
  the area (*Finance → Settings → Accounting*).

<!-- follow-up N8 -->

Follow-up package N8: anonymising also cleans the update history; lists, export, import and public forms follow the fixed
fields (numbers of the answers in brackets).

### Changed (follow-up N8)

- **Anonymising a person cleans the update history (240B).** The stored reports of *Administration → Updates* lose the
  name (also an older spelling next to the number of the person) and the e-mail addresses of the person, in any capitals;
  names and addresses of other people stay, also one of the same name or an address another person has in another spelling
  ([Update history](docs/administration/privacy.md#handle-a-deletion-request)).
- **Lists, export, import and public forms follow the fixed fields (241B).** The list of people, its filters and its export,
  the event lists, the import wizard (*Own name (technical name)*, also guessed by the own name), public forms and the
  registration use the own names. A field hidden in the administration has no column or filter in the list and is not offered
  in the import – a column of the file named like it is still imported; a field hidden in the portal is not asked in public
  forms (date of birth → the tick for the minimum age; public API: `asks_phone`, `asks_country`). REST and MCP keep their
  technical field names ([Fixed fields](docs/people/person-fields.md#fixed-fields-of-kasmin)).

<!-- follow-up N7 -->

Follow-up package N7: fixed fields on the page of the custom fields, update history, floating *Save* and answers to open
questions of N2–N5 (numbers of the answers in brackets).

### Added (follow-up N7)

- **Fixed fields on the page of the custom fields (204A).** *People → Custom fields* lists first name, last name, date of
  birth, gender, e-mail address, mobile number, address and country with a lock, in **one order** with the custom fields: drag
  them, rename them (empty: the standard name), put them into a section, show or hide them in the administration and in the
  portal apart, make them required. Under each name: what Kasmin needs it for; hiding one Kasmin uses (date of birth → age
  limits, …) asks first and names what stops working. Names and e-mail address are always shown, the names always required,
  the e-mail address never; a required field is shown somewhere; the type stays and a fixed field cannot be deleted. The
  person form follows the order and the settings (first the fields without a section under *Person*, then each section;
  custom fields between the fixed ones), the view of a person the names and the hiding, the portal (own data, adding a child,
  the page of a child) the order, names, hiding and required – what it does not show it neither asks for nor takes. REST
  `GET /person-core-fields`, `PATCH /person-core-fields/{key}`, MCP `list_person_core_fields`, `update_person_core_field`;
  `PATCH /people/{id}` refuses to empty a required fixed field
  ([Custom fields](docs/people/person-fields.md#fixed-fields-of-kasmin), [Fixed fields](docs/people/person-fields.md)).
- **Update history (238).** *Administration → Updates* lists every update with its date, from → to, how (automatic, in
  Kasmin, files by hand), done or failed, and the full report (backup, changes of the data and of `.env`, the changes of the
  versions in between) – kept for good, only for administrators (the report can name people). REST `GET /system/updates`
  (`audit:read`), MCP `list_update_history` ([Update history](docs/administration/privacy.md)).
- **Floating *Save* (229, supplement).** On every form of the administration (create, edit) and every settings page,
  *Unsaved changes* with *Save* appears at the bottom right as soon as something is unsaved, moves along while scrolling and
  disappears once it is saved; a normal button for the keyboard, announced once to screen readers, the focus goes to the
  heading when it disappears ([Settings and switches](docs/administration/system.md#change-the-basic-settings)).

### Changed (follow-up N7)

- **The marker "Kasmin is set up" (211B)** `storage/app/private/kasmin-configured.txt` is also written by the installation
  itself (web installer, `kasmin:install`, container) and by every update (`kasmin:upgrade`) – installations without the
set-up script get it with their next update ([Installation](docs/installation/technical/installer.md)).
- **`requirements.json` only with a valid signature (212B)** once a release key is configured – in the set-up script and the
  update in Kasmin; without a signature, with one that does not verify or with the version of another release, the
  requirements of the own version count (fail closed).
- **Mobile numbers are checked the same everywhere (215A):** digits, spaces and `+ ( ) / . -`, at most 40 characters, on the
  trimmed value – now also in the person form (before any text), public forms, the numbers of legal guardians over REST and
  the import (the row is refused) ([Contact data](docs/people/people.md)).
- **Mail templates of a form over REST/MCP (225B)** only from the groups *Forms* and *Event*, as in the admin interface;
  others are refused with 422.
- **Dates move by local calendar days (226B)** when an event is copied, made from *Template (optional)*, gets the parts of a
  template (prices, payment plan, registration rounds) or a series: an event that starts after local midnight no longer gets
  its parts a day off, and a time keeps its local time of day across summer time ([Event planning](docs/events/templates.md)).
- **Undo of a retention period (230A)** that would let the nightly run delete more now says so: how much it would delete, and
  to flip the switch by hand and type the sentence (before: "The confirmation sentence is wrong").
- CI: the job *Webhoster limits* runs its suite once more when PHP itself crashed (a segmentation fault in the kernel log);
  any other failure fails at once ([CI](docs/development/ci.md#webhoster-limits)).

<!-- package 22 -->

One field for choosing people (package 22).

### Added (package 22)

- **Choose people:** every field of the administration that asks for people (single invoice, advance, expense claim, flat
  rate, overpayment, journal, participants, members and waitlist of a group, legal guardians and children, organiser, single
  recipients of a mailing) is now the same field. Opened without typing it lists the **groups by hand** as headings with
  their people in alphabetical order (a person in several groups appears in each, "No group" at the end, 20 per group, then
  "show N more …"); typing gives a flat list with every person once, its groups in grey and the **found part underlined**
  (first name, last name, e-mail address; several words narrow the search).
- **Several people at once:** where several people are chosen, a click on a group heading takes all its people, each
  removable afterwards. **Events** are on top (running, coming, last 12 months; older ones by the search) with the number of
  participants; a click takes them all, the arrow shows them by status and by the groups of the event – a fixed list at the
  moment of the click.
- **Mailings:** new field *Single people* in the recipients, in addition to groups and event; its hint explains that the
  fields *Groups*, *Event* and *Status* still work out the recipients only when the mailing is sent.
- Documentation: [Groups → Choosing people in forms](docs/people/groups.md#choosing-people-in-forms), the new page
  [Choosing people](docs/people/people.md) under *Operations & technology*, and the mailing form in
  [Mail](docs/communication/mailings.md#mailings).

### Changed (package 22)

- The field shows only people the role may see: everybody with *People: view* or full access to the area of the field
  (finance fields with *Finance*, organiser with *Events*, mailing recipients with *Mailings*), otherwise the people of the
  own events and oneself. Groups and events without such people are left out and the numbers count only them; every id is
  checked again when the form is saved. Anonymised people are never offered (the field *Add participant* offered them
  before).
- Keyboard and screen readers: arrow keys move through the list, Escape closes, chosen people have a *Remove* button, added
  and removed people and the number of hits are announced; every entry is at least 44 pixels high.

<!-- package 21 -->

The form *Create mailing* (package 21).

### Added (package 21)

- **Ways e-mail and post:** two check boxes, both on by default (a mail, else a letter). Only e-mail leaves out who has no
  e-mail address or gets letters by post (reason *only e-mail*); only post sends a letter to everybody with a complete postal
  address, also with an e-mail address. At least one way; a newsletter only by e-mail. Opt-outs count for both ways.
  REST/MCP `by_email`, `by_post`.
- **Preview** of the numbers in the form – mails, letters, left out – and the same on *Prepare* and *Review*; REST/MCP
  `GET /mailings/{number}` has `counts` and the `channel` of each recipient.
- ***Send from* is a real point in time** in the time zone of the settings. REST/MCP `create_mailing` also takes `scheduled_at` and
  `one_per_family`.
- Documentation: [Mailings](docs/communication/mailings.md) in *Operations & technology* (de/en).

### Changed (package 21)

- **Without e-mail address a letter, without any address nobody:** in a mailing a person without e-mail address gets a letter
  if it has a complete postal address (street, postal code, town), also when it is not set to *by post*; who has neither is
  left out with the reason *no address* (before: *no e-mail address*). A person *by post* without postal address gets a mail.
- **Siblings in one mail** (before *One mail per recipient*) shows only when a family has two or more children among the
  recipients, with the number of families; otherwise it is hidden and has no effect – everybody gets one mail.
- **Status** offers only the statuses that occur at the chosen event, with their number; statuses that no longer fit drop out
  of the choice; without an event the field is hidden.
- **Attach documents of an event** (before *Documents*): the documents of the chosen event come first, with a hint and a link to
  the event; the difference to *Attachments* is explained.
- **Help texts completed:** *Status* says that it chooses only among the participants of the event, never among the groups;
  *Send to* says that whoever has neither an e-mail address nor a complete postal address is left out (*no address*), as
  *Prepare* shows by name. Ticking *Newsletter* also ticks *By e-mail*, so the locked check boxes show the way it really
  takes.

<!-- package N6 -->

E-mail addresses in small letters (package N6).

### Changed (package N6)

- **Every e-mail address is stored in small letters** – trimmed and in Unicode NFC as before for people (N3), now also for
  organisations, the sender and its reply-to address, the address of the organisation, the mail test mode, the contact address
  of events, emergency contacts, pending address changes and the answers of form fields of the type *e-mail*. In one place for
  every way in (admin interface, portal, public forms, sign-up, import, REST, MCP, installer): `EmailAddress::normalise()`, the
  model trait `NormalisesEmails`, `Settings::EMAILS`. The login and the search still find an address however it is typed
  ([contact-details.md](docs/people/people.md#e-mail-addresses-in-small-letters)).

- **Duplicates:** two people with the same e-mail address are always listed now, whatever their names and birth dates (before,
  their first names had to sound alike) – an address belongs to one person only.

<!-- package N5 -->

Settings in one way (package N5).

### Changed (package N5)

- **Switches take effect at once** on every settings page (accounting, invoices, global settings, newsletter, mail): saved
  when flipped, *Saved* with *Undo* at the top right for about five seconds; switches with consequences (use accounting,
  cost centres off, four-eyes principle off, children and legal guardians) ask first and name them. Sections of fields
  have their own *Save*; leaving a form with unsaved changes asks first; errors stay until they are closed.
- **Switches with a value**: the retention of receipt files and IBAN copies, the reverse proxy, numbers per year, the
  newsletter and the mail test mode open a dialog with the value (proposal filled in); while on, the value and *change*
  stand next to the switch.
- **BREAKING:** *Use cost centres*, *Use funds* and *Use budgets* moved from the global settings to *Finance → Settings →
  Accounting*, below *Use accounting*; whoever may edit the accounting settings switches them (REST: `finance:write` or
  `settings:write`).
- **BREAKING:** while cost centres or funds are switched off, their pages answer 403 and their REST/MCP endpoints 409.
- The column *Active* of forms, public forms, automations, webhooks and organisations, and *Active*/*Required* of own
  fields of people, are switches with one click (with the right to edit; switching off a public form with open
  submissions asks first).
- Forms contain no switches any more: 82 toggles in 27 forms and dialogs are check boxes.
- The menu is built again at once after a switch that shows or hides parts.

### Added (package N5)

- Documentation *Settings and switches* (operations, de/en) and the rule in the development guidelines.

### Fixed (review of package N5)

- The number format of the invoice settings is checked against *numbers per year* as stored: a browser showing the
  switch off no longer lets a format without `{year}` in while numbers per year are on.
- The column *Active* of webhooks is switched only by administrators (the resource had no edit right of its own).
- The installer and the installation guide name *Accounting → Settings → Accounting* for budgets, cost centres and funds;
  two translations that still named the global settings and were no longer used are removed.

<!-- package 14 -->

Prefix of the tables and databases shared with other applications (package 14).

### Added

- **Prefix of the tables (96A).** Kasmin can share its database with other applications – many web hosting packages offer only
  one. Every table gets a prefix (`DB_PREFIX` in `.env`, MariaDB and MySQL): new installations propose `kasmin_` in the set-up
  script (field *Prefix of the tables*, `--db-prefix=` on the command line), in `/install` (only where nobody set
  `DB_PREFIX`; written to `.env` before the first table) and in the example `compose.yaml`. Existing installations keep no
  prefix. Generated index names longer than the 64 characters of MariaDB/MySQL are shortened with a checksum (names without a
  prefix stay as they were). The prefix cannot be changed later. SQLite never uses one
  ([database.md](docs/installation/technical/database.md)).
- **Note on tables that are in the database already (83A).** A database with tables of other applications but without
  Kasmin's table of the migrations counts as empty, as before – but the set-up script (once, before it downloads anything),
  `/install` and `kasmin:install` now list them and recommend a prefix (without one) or say that they are left alone (with
  one). A table that Kasmin is about to create stops `/install` and `kasmin:install` before anything happens, with the way
  out; another installation of Kasmin with another prefix is named
  ([database.md](docs/installation/technical/database.md#before-the-installation-tables-that-are-there-already)).
- The CI runs the test suite of one matrix entry (PHP 8.5, MariaDB 11) with `DB_PREFIX=kasmin_`, and the job *Installer*
  installs with the proposed prefix ([ci.md](docs/development/ci.md)).

### Changed

- **Backups and restores only touch the tables of Kasmin (96A).** A backup asked the database for every table (`SHOW TABLES`):
  in a shared database it also took the tables of the other applications (with their user accounts), and a restore dropped
  every table of the database. Now a backup holds only the tables of the installation (with its prefix; without a prefix those
  its migrations create) and starts with `-- Table prefix: …`; a restore drops and creates only those and refuses a backup of an
  installation with another prefix. **A backup made before 0.66 that also contains tables of other applications is refused
  as a whole (107B)** – before anything changes, with the tables named and the way out (clean it by hand or import it into
  a database of its own); old backups with only Kasmin's tables are restored as before. The system status, the conversion
  to InnoDB, the merge of duplicates, the reset of the demos and the change to UTC of package 11 look only at the tables of
  Kasmin as well
  ([database.md](docs/installation/technical/database.md#backups-and-restores-in-a-shared-database),
  [upgrading.md](docs/installation/backup.md#restore-a-backup)).

### Fixed

- Raw SQL with table names (reports, journal print, deferrals, unclear payments, waiting lists, overlapping memberships) now
works with a prefix of the tables; without one it does exactly what it did before.

### Fixed (review before 0.66)

- **A prefix with a line break at the end was accepted.** `Tables::validPrefix()`, the set-up script and `EnvFile::set()`
  checked with `$`, which also matches before a final line break: `kasmin_` followed by a line break passed (on the command
  line of the set-up script it was written to `.env` in quotes, with the line break). Now refused everywhere.
- **Restore: a foreign key to a table that is not Kasmin's is refused.** A prepared backup could create a table of Kasmin with a
  foreign key to a table of another application in the same database (or of another database) – the other application could
  then no longer delete its own rows. Kasmin never writes such a backup; the restore now stops before anything changes
  ([database.md](docs/installation/technical/database.md#backups-and-restores-in-a-shared-database)).
- **Docker: no installation by itself next to another installation of Kasmin.** With `KASMIN_ORGANISATION` and
  `KASMIN_ADMIN_EMAIL` the container installed into every database without a table of the migrations *with its prefix*: an
  installation from before 0.66 (no prefix) that got `DB_PREFIX: kasmin_` with a newer example `compose.yaml` started as a
  new, empty installation next to its data. Now the container names the other installation (and tables in the way) in the
  log and leaves the installation to `/install`; the note there says to correct `DB_PREFIX` instead
  ([database.md](docs/installation/technical/database.md#before-the-installation-tables-that-are-there-already), [docker.md](docs/installation/docker.md)).
  The note of the set-up script on another installation of Kasmin now says how to use that one (enter its prefix).
- **Documentation:** reinstalling after a failed mail test said to drop *all* tables of the database – in a shared database
  that would delete the other applications. Now: only the tables with Kasmin's prefix ([installation.md](docs/installation/overview.md)).

<!-- package 15 -->

Counter-bookings after a series changed its cost centre, and bookings locked against such a change (package 15).

### Changed (package 15)

- **The approval of an expense claim reads the cost centre of the series when it books (95A).** A claim of an event books on the
  cost centre of its series as it is at the moment of the booking – also when it was entered while the series still booked on
  another one (before, it kept the cost centre of the day it was entered, which nothing moved afterwards). A flat rate with a cost
  centre of its own keeps it; a cost centre chosen in the form, or `cost_center` over REST/MCP, is booked as chosen. The form
  proposes the cost centre; left as proposed, it is read again under the lock below
  ([expenses.md](docs/money/expenses.md#approve-or-reject-a-claim)).

### Fixed (package 15)

- **An event set back from "Finished" or "Archived" keeps the status chosen (105A).** The status by date leaves finished and
  archived events alone, so their last check was from before: set back to an active status by hand (form, `PATCH
  /api/v1/events/{id}`, MCP `update_event`), every date that passed meanwhile acted at the next run of the cron job and overrode
  the status chosen – e.g. *Announced* became *Registration open* a few minutes later. Such a change now counts as the check of
  the dates, as *Take place after all* since 0.65.1; later dates act as always
  ([event-planning.md](docs/events/templates.md#understand-the-status-by-date)).

### Fixed (review before 0.66, package 15)

- **Two bookings at the same moment could fail with a deadlock.** Every booking inserted the row of the numbering with INSERT
  IGNORE before locking it; on an existing row that takes a shared lock (InnoDB), and two bookings that both held it waited for
  each other. The row is now only inserted while it is missing.
- **A flat rate with a cost centre of its own lost it after *Cancel approval*.** Taking an approval back forgets the cost centre
  of a claim of an event with a series (78B), also of such a flat rate (R39) – approved again, it went onto the cost centre of
  the series. It now keeps its own ([expenses.md](docs/money/expenses.md#approve-or-reject-a-claim)).
- **The backfill of a cancelled supplier invoice** reads the cost centre of its expense and books in one transaction, as
  *Cancel the rest* does; the credit note of an invoice locks the invoice first.
- The documentation of package 15 named 0.67 instead of 0.66.

<!-- test review -->

Test review: when the CI runs what, and the jobs that failed now and then (developers and CI only).

### Changed (test review)

- **No development release `dev-develop` any more.** Every push to `develop` replaced an installable, unsigned pre-release
  `dev-develop`; `release.yml` now builds packages for tags only. `develop` is tried out on the instance **demo-dev** instead:
  when the CI of a push to `develop` passed, *Deploy demo instances* builds a package of that commit and uploads it there – once
  a maintainer has set up the repository variable `DEMO_DEV_HOST` and the secrets of the environment `demo-dev`; without them it
  only notes that demo-dev is not set up ([ci.md](docs/development/ci.md#demo-dev-the-newest-commit-of-develop)). The set-up
  script offers its *development mode* only while GitHub lists a development build
  ([installation.md](docs/installation/overview.md)).
- **Documentation: how many participants fit into 128 MB.** The attendance and participant lists of one event as PDF work with
  128 MB up to about 650 participants (measured: 82 MB at 400, 120 MB at 700, 132 MB at 800 – the participant list then fails);
  with 256 MB about twice as many ([hosting.md](docs/installation/technical/requirements.md#how-many-participants-fit-into-128-mb)).

### CI and tests (test review)

- **A push to `develop` gets a quick run, `develop` a full run every night (decision of the product owner).** A push runs the
  documentation check, code style/static analysis/audit, the replay and **one** test job (PHP 8.5, MySQL 8.4, prefix
  `kasmin_`) – about 13 instead of 15–17 minutes and 6 instead of 25 jobs. The new workflow `nightly.yml` starts the full CI on
  `develop` every night at about 2:20 Vienna time (a manual run with the input `nightly`; nothing when the newest commit has
  passed a full run already): full matrix plus MariaDB 10.11, webhoster limits, installer, upgrade, Semgrep, ZAP, image
  `:develop`, container, GUI, Trivy, npm audit, badges of `develop`; a failure opens the issue *Nightly run of develop failed*,
  as the weekly run does. A pull request to `main` runs everything as before, so all twelve required checks report. It takes
  effect with the release that brings `nightly.yml` to `main` ([ci.md](docs/development/ci.md#the-quick-run-and-the-nightly-run)).
- The prefix of the tables is tested on both databases: both PHP 8.5 jobs run with `DB_PREFIX=kasmin_` (before: only MariaDB).
- **Webhoster limits on MariaDB** with the prefix `kasmin_` (before: a SQLite file), as at a web hoster. `CampOf400ChildrenTest`
  is now `CampOf400PeopleTest` (`WEBHOSTER_CAMP_SIZE` takes another number). It ended twice in about 100 runs with "child
  process ended unexpectedly"; it is no memory or time problem (82 of 128 MB, 10 of 30 s; 11 runs in a row with these limits
  passed), so a failed job now shows what the kernel logged (step *Crashed processes*).
- **GUI tests on MariaDB** (as the example `compose.yaml`, with the prefix): with a SQLite file the browser and the server wrote
  to the same file, and a test failed now and then with "database is locked". SQLite, the default of the Docker image, stays in
  the job *Container* and in one upgrade run (*Upgrade (latest, sqlite)*; the run from v0.10.0 on SQLite is gone).
- MySQL in the CI gets a redo log of 1 GB (`tests/ci/fast-database.php`): with 100 MB it was full about 25 times per test job,
  and every write waited.
- The test jobs write the time of every test as JUnit (`--log-junit`, artifact `junit-php<version>-<database>`, 14 days) and
  name the runner they got (cores, processor) in the summary; the job *Webhoster limits* keeps its JUnit file and measurements
  as well ([ci.md](docs/development/ci.md)).
- *Update develop after a release* no longer starts a development release; *Report a failed weekly or nightly run* also
  waits for the replay.

<!-- package 16 -->

System notifications with buttons that name their goal, a calmer Cloudflare check, the button *Guide* in the accounting, and the
membership type with *Duration*, *Membership fee* and a required income account (package 16).

### Added (package 16)

- **Dismissed system notifications can be shown again.** *Dismiss* hides a card only for the person itself; the notification
  stays open. The dashboard now says *2 dismissed notifications are still open – show*; *show* lists them dimmed, each with
  **Show again** (a normal card again, for this person only, no second mail). The menu item *System status* has a counter of the
  open notifications the person dismissed, and the page *System status* lists every open notification at the top with its
  buttons and *Dismiss* / *Show again* (the cards are not shown above it there). Resolved notifications disappear and ones that
  come again are cards for everybody, as before ([system.md](docs/administration/system.md#deal-with-notices)).
- **Button *Guide* on every page of the accounting** (invoices to the accounting settings, top right): opens the matching
  section of the documentation of the installed version in the language of the installation. The sections have anchors of their
  own, the same in German and English ([accounting.md](docs/accounting/do-i-need-it.md)).
- Filter *Memberships at the same time* in the list of people (offered while there are any) – the target of the notification
  about overlapping memberships.

### Changed (package 16)

- **Buttons that name their goal instead of "Learn more".** Every system notification has a button that leads to the setting or
  page in Kasmin where its cause is fixed – *Open the proxy settings*, *Check the public URL*, *Save the key*, *Open the system
  status* (tables without InnoDB), *Open the accounting settings* (four-eyes principle, retention of receipts), *Open the
  periods* (a receipt not booked), *Open the forms* (labels twice), *Show the people concerned* (memberships at the same time,
  the filtered list of people), *Open the update* (a new version: the update page in Kasmin, no longer GitHub). The guide is at
  most a small second link *Guide*. Without a target in Kasmin (cron job missing or stopped too early, PHP too old, APP_DEBUG,
  database server too old, files that can be downloaded): *Open the guide* + *Open the system status*. The mails to the
  administrators have the same labelled links ([system.md](docs/administration/system.md#deal-with-notices)).
- **No notification twice on the dashboard:** the yellow band of the proxy warnings is left out on the dashboard while the same
  notification stands there as a card; on the other pages, and after the card is dismissed, it stays.
- **Cloudflare check: "seen directly" instead of "no request".** No request through Cloudflare for a day is no fault any more
  (an installation may see no visitor for days); the warning *No request through Cloudflare* is gone. Kasmin now
also notes a request that comes **directly** – not through Cloudflare, from an address that is not local (loopback,
  private networks, link-local, the address of the server; behind a proxy of `KASMIN_TRUSTED_PROXIES` the address it saw) – in a
  file next to the proxy cache, touched at most once an hour, without the database. The cron job and the hooks never count,
  through Cloudflare or not. At night: through Cloudflare → ok; neither → nothing; only directly → warning *Requests come directly
  instead of through Cloudflare – is the website no longer behind Cloudflare?*; both → only a quiet hint *Reachable past
  Cloudflare* in the system status ([hosting.md](docs/installation/technical/requirements.md#does-the-setting-fit-the-checks)).
- **Membership type: *Duration* instead of *Valid for*.** The options are *open-ended* (runs until it is ended; with a
  membership fee one fee per calendar year) and *for the duration of an event*. "Calendar year" / "yearly type" as the kind of a
  type is replaced everywhere (admin interface, filter *open-ended only*, setting of automatic numbers *with the first open-ended
  membership*, API and MCP descriptions, documentation). The API values stay (`validity`: `year`, `event`; `year_membership`) –
  no breaking change ([memberships.md](docs/people/memberships.md#membership-types-and-fees)).
- **Membership type: *Membership fee* instead of *Pays a fee*,** with a help text on members who do not pay (they stay members;
  Kasmin reminds, the membership is ended by hand).
- **The income account of a membership type is required:** new types have *Membership fees* preselected; an empty one is refused
  in the admin interface and by REST (`revenue_account: null` or `""` → 422; MCP leaves empty arguments out); a type created over
  REST or MCP without `revenue_account` gets *Membership fees*.

### Fixed (review of package 16)

- **Cloudflare check: scanners are no direct requests.** A request past Cloudflare counts as *directly* only when it names the
  host of the installation (public address or `APP_URL`; behind a proxy of `KASMIN_TRUSTED_PROXIES` also its last
  `X-Forwarded-Host`). Robots that scan the internet call the address of the server with that address as the host – on a
  server reachable past Cloudflare they would have raised the warning *Requests come directly instead of through Cloudflare*
  every night for an installation nobody used. The address of the server itself is also recognised mapped to IPv6
  (`::ffff:192.0.2.80`), and Kasmin's own check of its address (user agent `kasmin-self-check`) never counts as direct – at a
  webhoster it may come back from another address than the one of the server
  ([hosting.md](docs/installation/technical/requirements.md#does-the-setting-fit-the-checks)).
- **Membership type: a deleted income account** (only one without bookings can be deleted, in the admin interface or by REST)
  hands the types that used it back to *Membership fees* – the required account is never missing afterwards
  ([memberships.md](docs/people/memberships.md#membership-types-and-fees)).
- The MCP descriptions of `revenue_account` said "empty is refused"; MCP leaves empty values out, so the account stays – the
  descriptions now say so.
- **Accessibility of the new notification parts:** dismissed cards on the dashboard are dimmed by grey text and a dashed border
  instead of opacity, and the marker *dismissed* in the system status uses a grey with enough contrast – before, grey text at 75 %
  opacity fell below 4.5:1, in the dark mode far below. Links to the documentation on the cards and the button *Guide* tell
  screen readers that they open a new tab (the button also has a tooltip).

<!-- package 17 -->

Membership fees per month, quarter, half year or year, invoiced by hand for a year or by Kasmin on a day; the joining fee with a
switch of its own and its invoice at once; payment terms per membership type (package 17).

### Added (package 17)

- **Fee interval per membership type:** *monthly*, *quarterly*, *half-yearly* or *yearly* (default; every existing type stays
  yearly). The fee of the type is the fee of one period, and every period has an invoice of its own per paying person; the periods
  follow the calendar (quarters January–March …, half years January–June and July–December). The invoice line names the period
  (*Membership fee March 2027 – …*, *quarter 2 2027*). A membership owes every period in which it runs on at least one day
  ([memberships.md](docs/people/memberships.md#the-fee-interval)).
- **When the invoices are made, per type:** *by hand for a chosen year* (yearly only – the automation *Membership fees* as
  before, e.g. in January or as a prepayment in autumn), *by itself on the first day of the period* or *by itself some days
  before* (1–365). The new standard automation **Membership fees per period** (daily 06:30, with approval like the payment
  reminders, active) invoices the periods whose day has come; it counts the period, never the day of the run, and never invoices
  the years before the current one ([memberships.md](docs/people/memberships.md#when-the-invoices-are-made)).
- **Joining in the middle of a period** of a shorter interval pays the months from the month of joining (quarter April–June,
  joining on 15 May: 2 of 3 months) – since package 17b a choice per type (*by months* or *full first period*).
- **Fee in the year of joining:** new rule *no fee in the year of joining (from the next full year)*; the rules are offered only
  for the yearly interval, with a help text and an example per rule (*by months* now says *from the day of joining* and explains
  10/12 for 15 March).
- **Payment terms per type:** *Payment term of the membership fee* and *Payment term of the joining fee* (days, preset from the
  invoice settings, empty = that setting); the invoices are due after them, reminders count from there
  ([memberships.md](docs/people/memberships.md#payment-term-and-accounting)).
- **New trigger *New membership*** (`on_membership_added`) for automations: a membership added on the person page, by REST/MCP or
  by a confirmed application form (not imports and demo data); own automations can use it with the subject person.
- **Deferral of membership fees:** with the accounting on, a fee invoiced before its period whose period lies in a later
  accounting period (January's fee invoiced in December, next year's fee in autumn) is booked on *Deferred income* and moved
  onto the income account on the first day of that accounting period, like a deposit for a later event – by the nightly run,
  *Book missing documents* and the closing; a credit note before takes it back
  ([accounting.md](docs/accounting/advanced.md#membership-fees-for-a-later-period)).
- REST and MCP: `fee_interval`, `fee_run`, `fee_run_days`, `fee_due_days`, `joining_fee_due_days` and `first_year: none` on the
  membership types (`manual` with a shorter interval → 422); the automations `membership_period_invoices` and
  `joining_fee_invoices` like every other.

### Changed (package 17)

- **The joining fee has its own switch, independent of the membership fee** (*Charge a joining fee*; its fields only when it is
  on). **Its invoice comes at once:** the new standard automation *Joining fee invoice* (trigger *New membership*, automatic,
  active) makes an invoice of its own for the joining fee (with instalments the first one) as soon as somebody joins – also after
  the confirmation of an application form. Until now it came with the yearly run. Further instalments come with the first fee
  invoice of each following year; switched off, the first one comes with the fee invoice as before ([memberships.md](docs/people/memberships.md#the-joining-fee)).
- **Never a day twice:** what a period owes are its months that no valid fee invoice of the person (any type and interval, also
  older yearly invoices) and no membership that began earlier covers – the rule "one yearly fee per person and year" extended to
  every interval and to changes of the type or the interval in the middle of a year
  ([memberships.md](docs/people/memberships.md#when-the-invoices-are-made)).
- The kind *Membership fee* in the payment plan of an event offers only yearly types.

### Fixed (review of package 17)

- **Approved after the turn of the year: December is no longer lost.** An item of *Membership fees per period* planned in
  December and approved in January was skipped as *already invoiced* (the automation only looks at the current calendar year)
  and never proposed again. Approving an item now invoices its own period – of the interval of the type, once its day has
  come, at most from the previous calendar year.
- **A type whose fee is an instalment of an event stays yearly.** Such an instalment invoices the fee once for the whole year of
  the event; with a monthly interval the fee of one month would have covered the whole year. While an event that has not ended
  has such an instalment, the form and REST/MCP refuse a shorter interval (422, field `fee_interval`, naming the event).
- MCP `update_membership_type`: `fee_due_days`/`joining_fee_due_days` left out stay unchanged (MCP cannot send an empty value;
  REST `null` = the setting of the invoices). Docs: the examples "5 days before" named 27 February and 27 November instead of
  24 February and 26 November.

<!-- package 18 -->

Memberships end when their fee is not paid – some days after the last reminder, always after an approval (package 18).

### Added (package 18)

- **End on non-payment, per membership type:** *End on non-payment after … days after the last reminder* in the section
  *Membership fee* (1–365; empty or 0 = off; a new type suggests 14, existing types stay off). When an invoice of the fee is still
  unpaid that many days after its last reminder (the highest level of *Reminders after the due date*; without levels the due date),
  the membership is proposed for ending ([memberships.md](docs/people/memberships.md#ending-on-non-payment)).
- **The last day is the last day of the last period paid:** 31.12. for a yearly fee, the end of the month for a monthly one …;
  never paid at all, the day before the first day – such a membership never came into effect (it runs on no day, owes no fee and
  no joining fee, overlaps nothing).
- **Later unpaid fee invoices are cancelled** with credit notes, the way of *Cancel (credit note)* (booked on the cost centres the
  lines are on now), with their reminder fees; never paid at all, also the unpaid joining fee invoice.
- **New standard automation *End memberships on non-payment*** (daily 09:45, active): an approval list like the payment reminders
  – one click ends all, single ones can be left out; it never runs without an approval (no mode *automatic*, REST/MCP 422). Every
  entry is computed again under locks when it is executed; with a payment meanwhile it is skipped.
- **Mails:** the new standard template *Membership ended on non-payment* (group *Membership and groups*, de/en, editable) to the
  member or its legal guardians, with the new placeholders `membership.member`, `.type`, `.starts_on`, `.ends_on`, `.invoice`,
  `.cancelled`, `.never_paid`; a summary per run to the administrators (new notification topic *Memberships ended (non-payment)*,
  at once by default); the audit entry `membership.ended_on_nonpayment`.
- Not affected (checked): invoices with a payment (also partial, also on a later period), the fee as an instalment of an event or
  of the joining fee, a moved due date (counts from the new one), cancelled (waived) invoices, single invoices.
- REST and MCP: `nonpayment_end_days` on the membership types; the list (`POST /automations/membership_nonpayment/preview`, MCP
  `preview_automation`) and the approval (`POST /automation-runs/{id}/decision` with `excluded`, MCP `decide_approval`) like every
  automation.

- **Cancelling an invoice of membership fees** (152B) asks *invoice again* (the period is owed again, as before) or *waive the
  fee* (the period counts as paid, no run invoices it again, no automation proposes it; REST/MCP `waive`, invoices show
  `fee_waived`) ([invoices.md](docs/money/invoices.md#credit-notes)).
- **Left out stays out** (152B): an item unticked in the approval of *Membership fees per period* or *End memberships on
  non-payment* is remembered and not proposed again day after day; a changed item (another last day, the next period) comes back.
- **January also looks at December** (153B): *Membership fees per period* invoices in January the last period of the previous
  year as well – only for memberships added in the last 31 days (joined in December, entered in January).

### Changed (package 17b – Felix's decisions 147C, 148B, 150B, 151B)

- **Joining in the middle of a shorter period, per type:** *by months* (as before, the default) or *full first period* (REST/MCP
  `first_period`) ([memberships.md](docs/people/memberships.md#joining-in-the-middle-of-a-period)).
- **Approval per membership type:** the switch *Approve the invoices before they are sent* (on for every type) replaces the mode of
  the automation *Membership fees per period*, which now runs *automatic*: the invoices of types with the switch off are made and
  sent at once, the others wait in one approval request (REST/MCP `fee_approval`).
- **One invoice per membership type:** fees of several types of one paying person are no longer on one invoice; each invoice is
  due after the payment term of its type. Approval items carry the type (`group:2027-03|type:3|payer:12`, yearly
`group:type:3|payer:12`).

### Changed (package 18)

- A membership that ended on the day before its first day runs in no period: the runs of the fees, the joining fee, the overlap
  checks and *is member from* leave it out.

### Fixed (review of package 18)

- **January no longer invoices December for imported members.** The look at the last period of the previous year (153B) took
  every membership added in the last 31 days – also members imported in January who joined years ago (a monthly type invoicing by
  itself would have charged all of them December, which the old system had charged already), and, on execution, every other
  membership of the same paying person whose December was open. Now only memberships that **began in that period** count, and the
  item (`…|payer:12|late`) invoices only them ([memberships.md](docs/people/memberships.md#when-the-invoices-are-made)).
- **A membership that has ended already is not ended on non-payment.** A member who resigned at the end of January and still owes
  the fee of the year was proposed for ending on 31 December of the year before: the last day moved back, the claim cancelled and
  a mail "we have ended your membership" sent. Memberships whose last day is before today are no longer proposed; a last day in the
  future still is.
- **An unclear payment holds the end.** A payment of the bank import that is suggested for the unpaid invoice (or one to be
  cancelled) may be the fee: the membership is no longer proposed, and an approval meanwhile ends nothing, until the payment is
  assigned or booked elsewhere.
- **Left out stays out – until the item changes.** A remembered item was recognised by its key only: when a second child of the
  same paying person joined, the group of that period kept its key and was never proposed again (the new child was never
  invoiced); a further unpaid invoice never brought a membership left out back. Now an item is remembered as it read (key, names,
  details); a changed item comes again.
- **A waived fee is not charged as the instalment *membership fee* of an event.** The instalment only knew valid invoices of the
  year, so a waived year was charged again with the next invoice run of an event.
- MCP `update_automation`: the description of `mode` names that *End memberships on non-payment* is never automatic; a test checks
  the 422 over MCP.

<!-- small package CI/docs -->

CI and documentation: faster installer tests, the security scan on MariaDB, one way to the documentation in the accounting
(Felix's decisions 136A, 138B, 146B; developers and CI, apart from the last item).

### Changed (CI and documentation)

- **The pages of the accounting show only the button *Guide*** (146B): the link *Help for this page* under the heading is gone
  there – the button leads to the matching section, the link only led to the top of the page. All other pages keep the link
  ([accounting.md](docs/accounting/do-i-need-it.md)).

### CI and tests (CI and documentation)

- **The dynamic security scan (OWASP ZAP) runs on MariaDB 11** (138B) instead of a SQLite file – the database type of a real
  installation; the replay stays on SQLite in memory ([setup.md](docs/development/setup.md#dynamic-security-scan-ci-job-dast)).

<!-- package 19a -->

The chart of accounts as an overview with groups, a view to edit it and the opening balance sheet (package 19, part A).

### Added (package 19a)

- **Overview of the chart of accounts:** *Accounting → Settings → Chart of accounts* shows the chosen period in two columns side
  by side – income statement (expenses | income, the surplus or deficit below) and balance sheet on the last day of the period
  (assets | liabilities, funds and equity, with the result not closed yet; both totals always equal). A click on an account
  opens its ledger for the period ([accounting.md](docs/accounting/chart-of-accounts.md#chart-of-accounts)).
- **Groups of accounts:** one level under the five fixed types (e.g. Expenses → *Events* → Accommodation, Food, Bus), freely
  named, sorted and added, each with its total in the overview and in the reports. New installations get standard groups
  (*Cash and bank*, *Current assets*, *Fixed assets*, *Current liabilities*, *Members and donations*, *Events*, *Administration* …).
  The funds are shown one by one under the account *Funds (equity)*, not as groups.
- **Editing the chart of accounts:** per type its groups with their accounts; **drag and drop** of groups and accounts (an account
  also into another group of the same type) and, for keyboard and phone, the arrows up and down (at the edge of a group into the
  group before or after); per account the tick *active*, the number of bookings, edit and – only without bookings – delete;
  *Create account* at the end of every group asks only for the name (the type is that of the group); *+ Group* per type; the
  filter *Show only active accounts*.
- **Use account numbers** (accounting settings): off by default, explained at the switch (the export for accounting software of
  the tax adviser needs the numbers of their chart); on, every account has the field *Number*, the lists show it and the overview
  sorts by it on request ([accounting.md](docs/accounting/chart-of-accounts.md#editing-accounts-and-groups)).
- **Opening balance sheet (118):** *Chart of accounts → Edit opening balance sheet* – one form with every account of the assets and
  liabilities and every fund on the first day of the accounting, adding up while typing; a difference goes to the general fund
  (with a hint how much it will hold). Every save books only the difference as a booking of the kind *Opening* on the start day
  (in the journal and the audit log, never a silent change); the open items from the documents are read only; changeable while the
  first period is open. Opening bookings typed in on the start day move with it when the start of the accounting moves
  ([accounting.md](docs/accounting/closing.md#opening-balance)).
- **Deferred membership fees as rows (154B):** the page *Deposits* and the preview of the closing show the membership fees for a
  later accounting period as a row of their own per first day of their period (*Membership fees from 01/01/2028*).
- REST and MCP: `GET|POST /accounting/account-groups`, `PATCH|DELETE /accounting/account-groups/{group}` (`list_account_groups`,
  `create_account_group`, `update_account_group`, `delete_account_group`), the account with `group`, `GET|PUT
  /accounting/opening-balance` with `preview` (`get_opening_balance`, `set_opening_balance`), `use_account_numbers` in the settings,
  `membership_fees` in `GET /accounting/deferrals` and in the preview of the closing ([api.md](docs/api/rest.md)).

### Changed (package 19a)

- **BREAKING: the page *Bank and cash accounts* is gone.** The balances are in the overview of the chart (group *Cash and bank*),
  the ledger is a click on the account, and the comparison with the bank statement, the funds of an account and the unclear
  payments are in the box *Bank and cash accounts* on the page of the payments (bank import). The old address leads there
  ([accounting.md](docs/accounting/closing.md#money-accounts)).
- **Reports by groups:** balance sheet, income statement, income and expenditure account, statement of assets and budget list the
  accounts under their groups with a total per group. **BREAKING:** the statement of assets has the groups of the assets instead of
  the sections *Money* and *Receivables and other assets*; REST answers the rows the same way.
- **The field *Order* of an account is gone** in the admin interface: the order comes from the view to edit the chart. REST keeps
  `sort` as the place within the group; the whole chart is numbered again in steps of 10 after every change.
- **The type of an account stays (145B)** while a membership type, an instalment of an event, a flat rate, a budget or a document
  not booked yet names it (before only for system accounts and accounts with bookings); REST answers `422` with the reason.

### Fixed (review of package 19a)

- The table of the groups has DATETIME columns, never TIMESTAMP (2038), and its changes have the audit category *Finance*.
- **Opening balance sheet: nothing booked twice.** An opening typed in by hand before on an account without a field in the form
  (e.g. an income account), or a fund switched off later, made every save – also of unchanged values – book a pointless entry
  (the general fund credited and debited at once), and the form showed a general fund the books did not hold. What such accounts
  hold now stays as it is, and a fund that holds something in the opening keeps its field while *Use funds* is off. Two saves at the
  same moment before the opening existed could also end in a database deadlock; the marker row is now made first.
- **145B without gaps:** the type of an account also stays while an outgoing line of a bank statement not matched yet, a SEPA
  file, an advance, a payment of a supplier invoice or an expense claim (as the account it is paid from) names it – e.g. an own
  bank account turned into an expense account would have booked the bank side of a statement line on it.
- **Export for the tax adviser:** while *Use account numbers* is off, the hint about accounts without a number says to switch it on
  (the field *Number* is hidden until then) instead of only asking for numbers.
- **Balance on the bank statement:** the box *Bank and cash accounts* reads the balance as people type it – `5.700,00` was taken as
  5.70 and showed a wrong difference.
- **Opening balance sheet: a field that is no amount** (e.g. `6.000,00 EUR`) is refused by the name of its line; before, it kept
  its old value silently and the other lines were booked.

<!-- package 19b -->

The accounting in a new order: one list of bookings, a menu of ten sections with tabs and the booking period at its top
(package 19, part B).

### Added (package 19b)

- **Bookings as one list:** *Accounting → Bookings* shows per booking origin, number, date, text, receipt number, amount and the
  accounts on the **debit** and the **credit** side – one account as a link to its ledger, several as *several (n)* that unfold
  with their amounts. The **origin** (typed in, invoice, payment, refund, expense claim, advance, supplier invoice, bank, fixed
  asset, deferral, opening, closing) is a symbol that opens the document. Search (also receipt number, line notes, account names
  and numbers), sorting (also by amount), filter *Origin*, columns to choose, saved views, export (the accounts as text) and
  **Print**; a click on a row shows the booking with its origin and the link to the document
  ([accounting.md](docs/accounting/bookings.md#bookings)).
- **Record a booking ▾:** a simple booking, a supplier invoice, an expense claim, an advance and a fixed asset from one place –
  the documents open on their own pages with their form, each only for whom may enter it.
- **Booking period at the top of the menu** (*Booking period 2027*): another period is chosen for the session; the overview, the
  reports and the bookings open with it. A period in the past gets a warning with the way back to the current one; without a
  period for today or without any period the menu says so, with *Create period* for whom may
  ([accounting.md](docs/accounting/do-i-need-it.md#booking-period)).
- REST and MCP: every booking has `origin`, `source` (type and id of the document) and `debit_accounts` / `credit_accounts`;
  `GET /accounting/bookings` and `list_bookings` filter by `origin`, `search` also finds the receipt number
  ([api.md](docs/api/rest.md)).

### Changed (package 19b)

- **A slim menu of the accounting:** *Overview*, *Chart of accounts*, *Budget*, *Bookings*, *Invoices*, *Bank*, *Expense claims &
  advances*, *Reports*, *Periods* and *Settings* instead of about twenty entries; pages that belong together are **tabs** at the top
  of each of them (*Bookings*: supplier invoices, fixed assets, deposits; *Invoices*: refunds, archive, suppliers & organisations;
  *Bank*: incoming and outgoing payments; *Settings*: invoices, accounting, cost centres, funds). Without *Use accounting* only
  *Invoices*, *Bank* and *Settings* remain. The addresses of the pages stay, every page keeps its permission check, and a number
  at an entry adds up those of its tabs ([accounting.md](docs/accounting/do-i-need-it.md#menu)).
- The overview of the chart of accounts is called **Overview**; *Chart of accounts* is the view to edit it. The area at the top
  leads to the overview (without accounting: to the invoices).
- No clients in one installation: separate accounting stays a separate installation (also in one database with another prefix
  of the tables).
- The documentation names the new places in the menu on every page (e.g. *Accounting → Bank → Outgoing payments*).
- `ListTools` (export and saved views of lists) has typed values, so its pages need no entries of the PHPStan baseline any more.

### Fixed (review of package 19b)

- **List of bookings: a fixed number of queries.** Every account of every row looked up its period for the link to the ledger, and
  every typed-in booking asked for its reversal and its fixed asset – two to four queries per row. Now the
  periods are read once per request and the reversal and the asset come with the rows; the search for account names no longer
  searches the accounts once per line.
- **Reports of a period that has not begun yet** (chosen as booking period, e.g. to plan the budget) ran from its first day to
  today – before it began, so they were empty. They now open with the whole period
  ([accounting.md](docs/accounting/do-i-need-it.md#booking-period)).
- **Origin *Opening*:** the opening of the open items on the start day opens the opening balance sheet, as documented; before, it
  had no link. The API documentation lists every `type` of `source` (also `payment`, `refund`, `advance`, `supplier_payment` and
  `period`) and says that `source` holds no names ([api.md](docs/api/rest.md)).
- **Accessibility test (CI):** the known exception for the filter button of Filament tables is also recognised by its markup – axe
  named the same button `.fi-force-enabled` on the outgoing payments, and the GUI job failed there.

<!-- package 20 -->

Templates of invoices and letters with a block editor and a live preview of the real PDF (package 20).

### Added (package 20)

- **Templates of invoices and letters:** *Accounting → Settings → Templates* – as many as wanted, each with a name, made from a
  design (blank, invoice with GiroCode, invoice without QR code, QR-bill Switzerland, invoice with Austrian payment slip, simple
  letter, letter with the address left, right, or right with the sender left). Page settings (font, size, margins, header and
  footer, fold marks) and **blocks** to add, remove, move and duplicate: letterhead, text and image with placeholders, address
  (in the text or in the window of an envelope, with sender line; empty lines are left out), details, invoice details, invoice
  items, payment information, GiroCode, Swiss payment part, Austrian payment slip, letter text, space, line, page break; every
  block with spacing and alignment, several in one row (½, ⅓, ¼ …) or at a fixed position on the page
  ([templates.md](docs/communication/templates.md)).
- **Editor with live preview (variant A):** the blocks on the left, on the right the real PDF of the form – also before saving –
  with sample data (open, paid invoice, credit note; EUR or CHF), made again 800 ms after the last change; notes say what is
  missing (IBAN, currency, address for the QR-bill, unknown placeholders). Placeholders are checked before saving.
- **Swiss QR-bill** (receipt and payment part at the bottom of the last page) with the free library *sprain/swiss-qr-bill*
  (MIT): QR-IBAN with the 27-digit QR reference made from the invoice (recognised by the import of payments), other Swiss IBANs
  with the RF reference, CHF and EUR, structured addresses.
- **Austrian payment slip (pre-printed):** prints only the content (recipient, IBAN, BIC, amount, payment reference or purpose)
  character by character on the grid of pre-printed slips, with offsets and rows/columns to adjust at the printer; a clear warning
  in the editor (only for pre-printed slips, test the alignment, banks often refuse slips printed on white paper).
- **Which template prints what** (*Accounting → Settings → Invoices*): invoices, membership fees, invoices of events, payment
  reminders, credit notes and letters; empty = as invoices ([templates.md](docs/communication/templates.md#assign-templates)).
- REST and MCP: `GET /document-templates`, `GET /document-templates/{id}`, `GET /document-templates/{id}/preview` (sample data or a
  real invoice) – `list_document_templates`, `get_document_template`, `preview_document_template` (`finance:read`,
  [api.md](docs/api/rest.md)).

### Changed (package 20)

- **Invoices and letters are printed with templates.** The fixed invoice and letter are now the standard templates *Standard
invoice* and *Standard letter*: what is printed does not change. The views `pdf.invoice` and `pdf.letters` are
  gone.
- A letters PDF whose letter and invoice templates have different page settings holds 15 letters (10 with a payment part at the
  bottom) instead of 40, so that it stays within 30 s ([hosting.md](docs/installation/overview.md)).
- New dependency `sprain/swiss-qr-bill` (MIT) with `endroid/qr-code` (MIT), `bacon/bacon-qr-code` and `dasprid/enum`
  (BSD-2-Clause), `kmukku/php-iso11649`, `symfony/intl`, `symfony/validator` and `symfony/polyfill-intl-icu` (MIT); no new PHP
  extension (bcmath and intl were required already).

### Fixed (review of package 20)

- **Security: an image block could point to any file of the private disk.** The browser sends the path of a stored image;
  a changed path (e.g. to a backup in `backups/`) was saved, and the editor then offered that file as a preview with a signed
  address – a role that may edit templates (finance) could download a backup. Only images of the templates are accepted now
  ([templates.md](docs/communication/templates.md)).
- **Mail templates and texts of document templates could fill the memory (question 189).** The sandbox refused ranges
  (`1..100000000`), but `{% set s = s ~ s %}` thirty times, a `join` or capture of a text with itself, or loops inside loops
  ended the PHP process with a fatal error or ran for minutes. Both now render with limits (1 MB per value, 16 MB of memory,
  10,000 passes of loops, no spread operator `...`) and say in the editor which one was exceeded
  ([mail.md](docs/communication/mail.md)). The check for `..` of the document texts, which a `%}` in a string got around, is gone:
  the sandbox refuses ranges itself.
- **Swiss QR-bill: code and text could differ, an unknown country dropped the payment part.** The library leaves characters a
  QR-bill does not allow out of the code only: a payer named `Иван Петров` had an empty name in the code and the Cyrillic one
  in the text beside it. Names and addresses are now written in Latin letters first (`Ivan Petrov`). A payer with an unknown
  country code made the whole bill invalid, so the invoice was printed without payment part; now only the debtor is left out
  ([templates.md](docs/communication/templates.md)).
- **Letters PDF over 30 s with a dated header.** With the same header or footer on the letter and invoice templates, a PDF held
  40 letters in one document – but a placeholder of the single document (`{{ document.date }}`, `{{ recipient.name }}` …)
  differs between a letter and its invoice in real data (not in the samples it was checked with), so every letter and invoice
  became a document of its own, which takes about three times as long. Such a header or footer now counts as other page
  settings: 15 letters per PDF ([templates.md](docs/communication/templates.md)).
- **Letters PDF over 128 MB with a logo in the letterhead.** Every letter and invoice embedded the logo as a data URI: with a
  logo of 1 MB, 40 letters and their invoices made 115 MB of HTML and stopped with *Allowed memory size exhausted* on a web
  host. Each image of a PDF is now written once to a temporary folder, the only one DomPDF may read (chroot); measured
  61 MB peak and 7 s, a new test in the web host job ([templates.md](docs/communication/templates.md)).
- **CI red after package 20:** the changes of templates (`DocumentTemplate.created/updated/deleted`) had no category of the
  audit log – they belong to *Finance and accounting* now ([privacy.md](docs/administration/privacy.md)); the check of unescaped Blade
  output still listed the removed view `pdf/letters.blade.php`.
- **Duplicating a template with a long name failed on MariaDB/MySQL:** the name of the copy (" (copy)", " (2)") is now
  shortened to the 120 characters of the column.

<!-- follow-up N1 -->

Follow-up package N1: answers to the open questions of packages 18–20 (numbers of the answers in brackets).

### Added (follow-up N1)

- **Propose the ones left out again (163B).** *Membership fees per period* and *End memberships on non-payment* remember the items
  left out of an approval; the button *Propose the ones left out again* on the page of the automation (shown while it remembers
  something) forgets them, and the next list proposes them again if they are still due – each needs an approval again. REST
  `POST /automations/{automation}/left-out/propose-again`, MCP `propose_left_out_again` (`automations:write`); `left_out` of an
  automation counts the items remembered ([automations.md](docs/administration/automations.md)).

### Changed (follow-up N1)

- **Extend deadline resets the reminders (162B).** A due date moved later deletes the reminders after the due date sent so far:
  they come again from the new date, and ending a membership on non-payment counts from the new last reminder, not from the old
  one. A reminder fee of a level invoiced already is not invoiced twice (fee invoices now remember their level). Every change of
  the due date is in the audit log (`invoice.due_extended`) ([invoices.md](docs/money/invoices.md),
  [memberships.md](docs/people/memberships.md#ending-on-non-payment)).

- **Joining fee paid, fee never paid (164B).** In *End memberships on non-payment* a joining fee paid (in full or in part) counts
  as a payment: it is never cancelled, and the membership is listed with a hint naming it (*⚠ joining fee … paid – it counts as
  a payment …*); a human approves (never came into effect, the joining fee stays) or leaves it out and decides by hand
  ([memberships.md](docs/people/memberships.md#ending-on-non-payment)).
- **A membership that never came into effect can be saved in the form (165B).** Last day = the day before the first day (as the
  end on non-payment sets it) is allowed when editing a membership, in the form and over REST; nothing earlier, and not for a new
  membership ([memberships.md](docs/people/memberships.md#ending-on-non-payment)).
- **Ambiguous amounts are refused everywhere (175B).** `0.125` was read as 125.00 (a thousands point). One reading for typed and
  imported amounts now: the last separator with one or two digits separates the cents, three digits after it are a thousand only
  with a digit other than 0 before it – `0.125`, `,125`, `1.2345`, `1.234,567` are refused with a clear message. Bank import
  (rows counted and named in the message, result field `ambiguous`), archive import (row skipped with its number), opening
  balance sheet, balance of a bank statement; every amount field of the admin forms takes at most two decimal places, as REST
  does (`12.345` refused, not rounded) ([invoices.md](docs/money/payments.md#import-a-bank-statement)).
- **Booking period: the earliest one not closed by default (180).** The booking period at the top of the menu of the accounting
  starts every session with the earliest period that is not closed (the year still being finished), no longer with the period of
  today; all closed: the latest one ([accounting.md](docs/accounting/do-i-need-it.md#booking-period)).
- **BREAKING (REST/MCP): an account without a group is refused (171).** `POST /accounting/accounts` (MCP `create_account`) without
  `group` – and a change of the type without one – no longer puts the account into the first group of the type: `422` *The group
  is missing …* with `groups`, the groups of the type (`{id, name}`) to choose from ([api.md](docs/api/rest.md)).
- **QR-IBAN: the QR reference everywhere (192B).** With a QR-IBAN the invoice details and payment information of the PDF,
  `{{ invoice.reference }}`, the portal and the page of the invoice show the QR reference of the payment part (in blocks) instead
  of the RF reference a bank refuses for a QR-IBAN; REST/MCP invoices have it as `payment_reference`
  ([templates.md](docs/communication/templates.md)).
- **The bank import always looks for QR references (194B),** also after the IBAN changed – payments of invoices sent with an old
  QR-IBAN are still matched ([templates.md](docs/communication/templates.md)).

### Fixed (follow-up N1)

- **Origin link of the bookings list: the name read out is the tooltip (183B).** Screen readers read *Open Invoice “R-2027-0012”*
  instead of only *Invoice* ([accounting.md](docs/accounting/do-i-need-it.md)).
- **Flaky tests (184B and the container test).** `SimpleInstallTest` starts the development server of PHP on a port the system
  gives (no random guess that another process may hold), waits until it accepts connections, starts it again on a new port if it
  stopped, and shows its output when the page is not as expected. `tests/docker/container.sh` waits for the log of a container
  that should stop (wrong key, wrong mail encryption) instead of a fixed `sleep`.

<!-- package N2 -->

Installer in steps and the documentation pilot "Operations & technology" (package N2).

### Added (package N2)

- **One installation wizard in seven steps** with one bar over the set-up script and the web installer: 1 requirements (compact:
  PHP, the extensions to open, write permissions) and the **disclaimer**, 2 database (*Check and continue*; the access code where
  it is needed), 3 version, then in `/install` 4 organisation, 5 mail server, 6 first administrator, 7 standard content and
  accounting. Forward only after a valid step, back at any time, locked steps are no links; every step explains itself (German and
  English) and links to the documentation ([web hosting](docs/installation/web-hosting.md),
  [technical details](docs/installation/technical/installer.md#on-ordinary-web-hosting-recommended-way)).
- **Download in stages with resume:** the set-up script downloads the package in pieces of 5 MB (Range requests), checks
  checksum and signature and unpacks 500 entries per request, with a progress bar (`fetch`, the token of the form, a lock), without
  JavaScript by reloading itself; a stopped request or a closed browser goes on where it stopped (state file
  `kasmin-setup-state.php`). The **self-update** uses the same stages (`ks_job_step()`), with a progress bar and *Go on* for an
  update that was started and not finished.
- **Encrypted connection to the database:** a dropdown *none* / *TLS*, with TLS an optional CA certificate; the certificate is
  checked and an unencrypted session refused; `.env` gets `DB_SSL` and `MYSQL_ATTR_SSL_CA` (`config/database.php`, `--db-tls`,
  `--db-ca=` on the command line).
- **The ZIP way:** the package contains the set-up script as `public/setup.php` and a list of checksums
  (`installer/files.sha256`): opened after an upload by hand, it finds Kasmin, checks the files (500 per request) and goes on
  with the database; once `.env` exists it opens nothing (403).
- **Mail server:** encryption **"none"** (for a mail server of the hoster on the same machine), port next to the server, 25 to
  begin with, STARTTLS "usually 25 or 587"; **proposals to click** – `mail.<domain>` (registrable domain, common second-level
  suffixes such as `.or.at`, `.co.uk`) and the **PTR name** of the address of the installation (only the own address, cached a
  day); a **yellow warning** without encryption for a foreign server; sender `kasmin@<domain>` and "Organisation via Kasmin"
  proposed. The same in *Settings → Mail* ([details](docs/installation/technical/installer.md#mail-server)).
- **Cron job with ready commands:** the last page of the installer, the system status (*Set up the cron job*) and the notice
  *Cron job not configured* show the command line of this installation (real PHP and folder) and the web cron address with its
  token, with a copy button; the installer creates the token on web hosting ([cron](docs/installation/cron.md#show-the-commands)).
- **Requirements from one source:** `requirements.json` (read by Kasmin and `kasmin:requirements`, built into the set-up script of
  a release with the texts of `lang/*/setup.php` by `installer/build-setup.php`, published **and signed** with every release); a
  version that does not fit the server (PHP, extensions, database server) is red with the reason, an older one can be chosen.
- **Documentation in three levels (pilot):** the new section **Operations & technology** (`docs/operations/`, German and
  English: overview, installation, hosting, cron job); the task pages *Installation on web hosting*, *Installing Kasmin* and
  *Hosting* are short and end with "Technical details →". The newest set-up script always at
  `https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php`.

### Changed (package N2)

- **BREAKING:** the set-up script no longer asks for the mail server, the organisation or the administrator – `/install` does
  (once); the options `--smtp-*`, `--mail-from*`, `--admin-email` and `--skip-mail-test` of its command line are gone (use
  `kasmin:install`). The web installer always starts at step 4; one form with every field (no `step`) still installs at once.
- **BREAKING:** `/install` asks in steps; "No, invoices only" is the accounting chosen to begin with (budgets, cost centres and
  funds only open under "Yes"), the first administrator is asked once, a mail server given by the set-up script or a container
  is only shown (*Take it like this* / *Change*). The standard content "without children" has no health form (as before); the
  page says so.
- **One installation service** for the web installer, `kasmin:install` and the start of a container
  (`Installer::complete()`); the check of the database server (version, InnoDB) is the function of the set-up script.
- The empty sender name of an installer is "Organisation via Kasmin"; a STARTTLS server without a port gets 25 (before 587).
- The file with the access code, opened in the browser, says that it can only be read via FTP (with a link), status 403.

### Fixed (review of package N2)

- **ZIP way: checking the database again deleted the unpacked package.** The check of the files of the ZIP way works in the
  folder of Kasmin itself; going back to step 2 and pressing *Check and continue* again (or choosing again after the check)
  dropped that "working folder" – the whole folder with every file of Kasmin. Only the folder of a download is dropped now
  (`ks_job_drop()`).
- **ZIP way: every package failed the check.** The names of the list of checksums lost the dot in front (`.htaccess`,
  `.env.example`), so these files counted as missing. A folder without the list (`installer/files.sha256`) is no longer taken
  unchecked.
- **Encrypted connection to the database was unencrypted without a CA file.** PDO asks for TLS only when it gets a CA file; the
  CA file of the system was looked up under a key that does not exist (`default_cafile`), so the set-up refused every TLS
  database without a file in the field, and Kasmin with `DB_SSL=tls` connected unencrypted (measured against MariaDB 11.8). Now
  always with a CA file: the one entered, else the one of the system (`openssl.cafile`, `SSL_CERT_FILE`, the file of OpenSSL);
  without any, the set-up asks for it and Kasmin fails instead of connecting unencrypted
  ([installation](docs/installation/technical/installer.md#the-access-code-of-the-set-up-script)).
- **Security: the web cron got the token of the hooks.** The installer wrote `KASMIN_HOOK_TOKEN` into every installation on web
  hosting and showed it in the address for a cron service – which then could also start updates and upgrades, and the hooks were
  switched on everywhere. The web cron now has a token of its own, **`KASMIN_CRON_TOKEN`**, which opens only `/system/cron`; the
  installer writes that one. An address with `KASMIN_HOOK_TOKEN` keeps working ([cron](docs/installation/cron.md)). Tests no longer
  write a token into the `.env` of the working copy.
- **Security: `setup.php` opened again when `.env` went missing.** Locked only by `.env`, the copy in the package opened the
  set-up of an installed Kasmin after a move of the web space by FTP without hidden files – with a new modification time, i.e.
  60 minutes without access code. The set-up also leaves the mark `storage/app/private/kasmin-configured.txt`; the script uploaded
  on its own is locked the same way.
- **Self-update: no downgrade and no lost run.** An update started in stages and continued later (*Go on*) was installed even when
  this or a newer version had been installed meanwhile; it now stops with "Kasmin is up to date". Starting or discarding an update
  waits for a stage of another one (the automatic update, the hook, a second page) instead of deleting its folder under it.
- **Requirements of a release:** a `requirements.json` must name the version of its release (the signature names only the file).
- **Cron job:** the command line names the PHP of the same version (`php8.4` before `php`, which is often an older one on servers
  with several versions); the link "Where do I enter this?" leads to the section of the cron job (anchor `#cron`).
- **CI on `develop`:** the tests of the release workflow (signed `requirements.json`, built set-up script), the prefix of the
  tables in step 7, the list of the cron tasks in `docs/operations/cron.md` and the bar of the steps among the checked
  unescaped outputs.

## [0.65.7] - 2026-12-29

### Security

- **Livewire 4.4.14** (advisory of 29 December 2026, critical): whoever could log in to the administration could run code of their own on the
  server. Pages without a login – the login itself, the portal, public forms – do not use Livewire and were not affected. Please update soon;
  if you distrust a former team login, change `APP_KEY` and the passwords in the configuration as well.
- nette/php-generator 4.2.6 (advisory of 28 December 2026, high: input could be printed as code). Only the commands of Filament that write
  code for developers use it; a running installation is not affected.

### CI

- **Dependency updates can run by themselves every night** ([Automatic dependency updates](docs/development/dependency-automation.md)):
  the updates Dependabot proposes and every published advisory are resolved, tested together, repaired where needed, reviewed for
  back doors and released as one patch version; `develop` and its test package follow. Versions younger than three days wait unless a
  high or critical advisory is open. Nothing starts by itself until the repository variable `KASMIN_DEPENDENCY_AUTOMATION` says so.
- `develop` – and so `dev-develop` – may hold packages nobody could read completely; they are listed in `tests/ci/unread.json`, and no release
  is built while one stands there ([A release from develop](docs/development/dependency-automation.md#a-release-from-develop)).
- The package no longer holds the `Dockerfile` and `docker/`: an image can be built from the repository only, and it is published ready to use.
- Releases, images and `dev-develop` compare their packages with those that were read before the update was taken over.
- Images of `main` and of a release are built without the cache of GitHub, and no other workflow uses it: code of a package that ran in
  another run can leave nothing there that would be released.
- Dependabot proposes version updates for `develop`; security updates still go to `main`.
- A release, `dev-develop` and the image are built without the tools for checks and tests (`package.json` separates them now), and code of
  packages runs in these builds without a network and can write only into the package. The unused web font
  *Instrument Sans*, which the build loaded from another server, is gone.

## [0.65.6] - 2026-12-28

### Security

- **egulias/email-validator 4.0.7** (two advisories of 28 December 2026, high): an email address with a line break in a quoted part, a
  comment or a domain literal could inject commands into the conversation with the mail server, and a long Unicode domain slowed the
  check down. **masterminds/html5 2.14.0** (medium): crafted HTML could change its meaning between parsing and writing and pass a
  filter. `composer audit` reports no advisories again.

## [0.65.5] - 2026-12-28

### Security

- Security updates that close 10 published advisories: **Twig 3.32.1** (four, among them a bypass of the sandbox that
  renders the mail templates, CVE-2026-156287, high), eloquent-power-joins 4.4.1 (SQL injection through sort and
  aggregation arguments, high), openspout 4.33.1 (memory exhaustion by a crafted spreadsheet, high), league/commonmark
  2.12.0 and Carbon 3.17.0. `composer audit` reports no advisories again.

### Changed

- Dependency updates from Dependabot (#232, #233): Laravel 13.49.0, Filament 5.12.7, Livewire 4.4.13, laravel/mcp 1.4.0,
  ImapEngine 1.29.3, Guzzle 8.9.1; for the build and the tests Vite 8.4.6, TypeScript 7.1.2, Playwright 1.66.1 and
  Larastan 3.16.0.

## [0.65.4] - 2026-12-17

### Security

- Security updates: Symfony components 7.4.27 (http-foundation, http-kernel, mime, mailer, routing, validator,
  html-sanitizer, error-handler and others), Guzzle 8.8.1 and nette/php-generator 4.2.5 (published advisories).
  `composer audit` reports no advisories again.

## [0.65.3] - 2026-12-12

### Security

- **Laravel 13.46.0** (and the dependencies it pulls): fixes an open-redirect bypass in `RedirectResponse::enforceSameOrigin()` (GHSA-fm9p-5jp3-v552, medium). Kasmin does not call the function itself; the update closes it in the framework.
- Dependency updates from Dependabot since 0.65.2 (#222: Filament 5.12.4, GitHub Actions, npm).

## [0.65.2] - 2026-12-07

<!-- security review of the uploads -->

Security review of all ways to upload a file (12/2026).

### Security (uploads)

- **Upload fields accept only their own files.** The administration keeps the path of an uploaded file in the state of the
  form, which the browser can change. Several upload fields (image and documents of an event, attachments of mail templates
  and mailings, logo of the mails, receipts of expense claims and supplier invoices, the imports of people, bank statements
  and archived invoices, the import of forms) took a changed path without a check, so a role that may use such a field could
  have a file of the private storage of another kind – up to a backup of the database – shown, served, mailed, read by an
  import or deleted. Every upload field now accepts only a file uploaded just now or a file its record has stored already
  (one central check for all fields, also for new ones), and shows a preview only of files in its own folder. Saved paths
  stay valid.
- **Defence in depth where stored files are used.** The public page of an event, the downloads of event documents (web,
  REST, MCP), mail attachments, the imports, the receipts and archived invoices read, serve or delete a stored file only
  when it lies in the folder of its kind (no `..`, no absolute paths, no symbolic link out of the folder); deleting an event
  document never deletes another file.
- Rule for developers: uploads only through the central check, stored files only through `StoredFiles`
  ([guidelines.md](docs/development/guidelines.md#6-security-and-data-protection)).

## [0.65.1] - 2026-12-06

### Fixed

- **"Take place after all" keeps the status chosen (review after 0.65).** The status by date skips cancelled events, so their
  last check was from before the cancellation: the dates that passed meanwhile (e.g. *Registration opens*) acted at the next run
  of the cron job and overrode the status chosen – an event taking place after all as *Announced* had its registration opened
  a few minutes later. Since 0.65.1 the action (admin interface, `POST /events/{id}/reinstate`, MCP `reinstate_event`) counts as
  the check of the dates; later dates act as always ([calendar.md](docs/events/events.md#cancel-an-event)).
- **CI: a branch can no longer overwrite a release image (review after 0.65).** The pull request of a branch of the repository
  publishes its image as `:<branch>`; a branch named `latest`, `main`, `develop`, `0.65.0`, `0.65`, `1`, `1.0.0-rc.1` or
  `sha-…` overwrote that image with code no review had accepted (unsigned, but pulled by `docker pull` without cosign). Since
  0.65.1 such a branch gets `branch-` in front ([ci.md](docs/development/ci.md)).

<!-- package N3 -->

Contact data and country (package N3, decision 200B).

### Changed (package N3)

- **BREAKING: one e-mail address and one mobile number per person (200B).** A person had any number of addresses and numbers,
  each with purposes (login, information, invoices, emergency) and a primary one. Now every person has exactly one e-mail
  address and one mobile number; the address is used for the login, information and invoices and is the login of this one
  person (one person per address, as before for login addresses). Special cases need no second address: invoices go to the
  paying person or the legal guardian, a child gets an own address, further numbers are emergency contacts. Person form
  (*E-mail*, *Mobile number*, *Notes*; the contact data over the full width, one below the other on a phone), person page,
  portal (*My data*: change the address with a confirmation link, which then replaces it; one mobile number), sign-up, public
  forms, import, merging duplicates (the address and the number are chosen like the name; what is not kept goes into the
  notes; an address of the duplicate never comes along by itself; a confirmed address of the kept person is never replaced),
  lists, letters and the data export follow ([technical details](docs/people/people.md)).
- **BREAKING REST and MCP:** `GET|POST /people/{id}/contact-points`, `DELETE /people/{id}/contact-points/{number}` and the MCP
  tools `list_contact_points`, `add_contact_point`, `remove_contact_point` are gone. `POST /people` and `PATCH /people/{id}`
  (`create_person`, `update_person`) take `email`, `mobile` and – with `PATCH` – `notes`; `GET /people/{id}` shows `email`,
  `email_confirmed`, `mobile` and `notes` instead of `contacts`; `phone`, `guardian1_phone`, `guardian2_phone` are now `mobile`,
  `guardian1_mobile`, `guardian2_mobile`. A confirmed address is changed by the person in the portal (`422`; administrators
  while the login is locked); the address of another person answers `422` ([api.md](docs/api/rest.md)).
- **BREAKING import:** the columns `phone`, `guardian1_phone`, `guardian2_phone` are now `mobile`, `guardian1_mobile`,
  `guardian2_mobile` (the old names are still read, also in saved Webling assignments); the Webling connector reads *E-Mail* and
  *Mobile*. A different address replaces one that is not confirmed yet; a confirmed address or the address of another person
  stays, and the row says so ([import.md](docs/people/import.md)).
- **Countries are valid ISO 3166-1 codes everywhere.** The person form has a searchable choice "AT – Austria" / "AT – Österreich"
  for every country (names from `symfony/intl`, the data of the Unicode CLDR); the portal and the public forms a list of the
  same codes (typing the code jumps to it, also without JavaScript). REST, MCP and the import refuse anything else (`422`, error
  of the row, with a hint) ([technical details](docs/people/people.md#contact-data-and-country)).
- A person with a new role for the admin interface no longer gets "its primary address as login address": every address is a
  login address.

### Removed (package N3)

- The notice "Logging in is not possible with this address" (P27): since every address is the login of its person, there is no
  known address without a login any more.

### Upgrade (package N3)

- The update keeps per person the address with the purpose *Login* (the confirmed one first), otherwise the primary or the
  first address that no other person keeps, and the primary or first number. Every other address and number is written into
  the new **notes** of the person (with its purposes) and into the audit log (`person.contacts_reduced`), then removed; the
  report of the update says how many. Then the purposes and the primary flag go, and the database allows one address and one
  number per person.
- Countries: stored values are written in capitals ("at" → "AT"); a value that is no valid code is kept and reported (count and
  the first people) until somebody chooses the right country.
- The report of the update names the people whose kept address had no purpose *Login* (an address for information, one from a
  merged duplicate, one whose login had been taken away): they can log in with it from now on – please check them.

### Fixed (review of package N3)

- **The merge dialog took the other record's address by default.** Its defaults (first record, or the one with a value) chose
  the address of the duplicate whenever the first record had none or the second was kept – a sign-up with the name of a person,
  made by somebody else, became that person's login with one click. The address now has no default; without a choice the kept
  person keeps its own ([contact-details.md](docs/people/people.md#merge-duplicate-entries)).
- **A person changed its own confirmed address in the person form** without a confirmation and without a message to the old
  address (a session in wrong hands could move the login to another mailbox). It does so in the portal only, like everybody
  else ([login.md](docs/administration/login.md#change-an-address)).
- **While the update to N3 is pending**, every address of a person logged in: an administrator whose login address was also the
  information address of another person (with a smaller number) got no login mail and could not start the update. Until the
  update has run, only addresses with the purpose *Login* count, as before.
- **A refused address left half a change:** `PATCH /people/{id}` (also `update_person`) with a new name and an address a token
  may not give answered `403` but kept the name. The person and its contact data are now saved together.
- **Unicode:** an address with a decomposed umlaut (u + combining diaeresis) was another address than the same one with "ü" and
  could be given to a second person. Addresses are stored and looked up in NFC.
- **A stored invalid country** (e.g. "UK" from before N3) blocked saving anything else of the person in the form and via REST.
  It may stay unchanged now; it still cannot be chosen anew.

<!-- package N4 -->

Forms without a fixed safety sheet (package N4).

### Changed (package N4)

- **What the safety sheet did by its key are settings of every person form.** Section *Behaviour* of a form: *Contains health
  data* (lists of the safety team, notification *Safety sheets*, a child sees the form only once it is filled in), *Ask for it
  for events* (list *Forms still missing*, dashboard box *Forms for events*, task in the portal, confirmation period of an event)
  and *Send reminders* (automation *Form reminders*, button *Remind*). Any form can now be asked for and reminded of like the
  safety sheet. Confidential fields stay encrypted and protected either way; switching *Contains health data* off once there are
  answers needs the right to see health data (REST/MCP: `health:write`)
  ([forms.md](docs/events/forms.md#fill-in-confirm-remind), [technical details](docs/events/forms.md)).
- **Mail templates per form.** *Mail template for reminders*, *for the first request*, *for the yearly confirmation* and the
  *thank-you mail* are chosen at the form; empty = the new general standard templates *Fill in a form*, *Yearly confirmation of
  a form*, *Form reminder* (empty thank-you mail = none). New placeholders `{{ form.title }}`, `{{ form.link }}`, `{{ form.due }}`
  in the new group *Forms*. **BREAKING:** the category *Safety sheet* of the mail templates is *Forms* (`forms` in the API); the
  group *Event and forms* is *Event*, and the four templates of the safety sheet are in the group *Forms* (no longer offered for
  mailings). Their texts are unchanged.
- **Minimum and maximum age per form.** **BREAKING:** *Applies until age* (`applies_until_age`, exclusive) is replaced by
  `min_age` and `max_age` (both included); the update writes *until 16* as *maximum age 15*. Older definition files with
  `applies_until_age` are still read.
- **The person page shows only forms that apply.** A form that does not apply (e.g. the safety sheet of an adult older than
  its maximum age) is no longer shown; answers to it are under *Earlier forms*, collapsed.
- **After saving, an edit page returns to the view page** of the record where the resource has one (people); all edit pages
  behave alike.
- **Form editor:** the fields start collapsed; the version is no field any more (it is in the history of the person and
  remains in every answer); in public forms *Active* is the first setting.
- **Create event** is one button with a choice: *Start empty*, *From a template …*, *Use an existing event as the template …*
  (as *Copy*). The form *Create event* has *Template (optional)* on top: it fills the form (dates move with the start) and
  the roles, prices, payment plan, rounds and documents come with the new event. The separate button *From template* is gone.
- The automation *Safety sheet reminders* is *Form reminders*; without a chosen form it reminds of every form with *Send
  reminders*, one mail per family and form. Its counters keep their count across the update.
- REST/MCP: the form definition carries `min_age`, `max_age`, `health_data`, `send_reminders`, `track_missing` and
  `mail_templates` (internal keys); `GET /forms` shows them; the dashboard (`GET /dashboard`) names the form of each
  row of `safety_sheets`.

### Fixed (package N4)

- **A form that no longer applied stayed on the person page.** An administrator who entered the birth date of an adult still
  saw its safety sheet ("No longer needed"): the person page listed every active form without asking whether it applies. The
  status was right; the page now hides such forms.

### Fixed (review of package N4)

- **The button *Remind* skipped the second form** when two missing forms used the same reminder template (e.g. the general
  *Form reminder*): the 12-hour pause found the mail just sent for the first form. The pause counts the mails of earlier
  clicks only; one mail per recipient and form.
- **Switching off *Send reminders* did not stop the automation** when it names its form, as every automation does after the
  update (`form: safety_sheet`). A chosen form is reminded of only while it has *Send reminders*. The update gives a form that a
  reminder automation names (other than the safety sheet) *Send reminders* and the templates it used so far.
- **A safety sheet from a definition file of an older version** (with `applies_until_age` and emergency contacts) was imported
  without *Contains health data*: its answers were missing from the lists of the safety team. It gets the three settings, as
  the update gives them. A new form showed its settings as `null` instead of `false` in REST/MCP.

## [0.65.0] - 2026-12-06

<!-- package 13 -->

Security, installation, audit log and documentation (package 13).

### Added

- **The set-up script is attached to every stable release with its own signature (101B).** `kasmin-setup.php` and
  `kasmin-setup.php.minisig` (trusted comment `file:kasmin-setup.php` and the tag), taken from the tag, signed and verified in
  the job *publish*. The installation guide shows how to check it with minisign before uploading it – optional without a command
  line ([installation.md](docs/installation/technical/signature.md#verify-a-package-or-the-set-up-script),
  [signing.md](docs/development/signing.md#what-is-signed)).
- **Downloads in the admin interface are in the audit log, too (91B).** The PDF of an invoice, a document of an event and the
  letters PDF (at once and from the background, also labels) were logged only over REST and MCP (15B). The admin interface now
  writes the same actions with `channel` `admin` – without name, address or amount
  ([api.md](docs/api/ai-assistants.md#files-over-mcp)).
- **Set-up script: at most 10 tests of the database in 5 minutes without the access code (86B).** In the 60 minutes after the
  upload the page tests a local database without the code; a stranger could try passwords of the local database server through
  it. Each address now gets 10 tests within 5 minutes (sliding window, counted in `kasmin-setup-dbtests.php` next to the script
  with a hash of the address); the 11th is refused before the database is asked, with a message that says from when it works
  again. The access code lifts the limit ([installation.md](docs/installation/technical/installer.md#the-access-code-of-the-set-up-script)).

### Changed

- **BREAKING: only stable releases are signed (97B).** The development release `dev-develop` and pre-releases (`vX.Y.Z-suffix`)
  are published by a job without the environment *release* and without a signature; the set-up script installs them only with
  `--allow-unsigned` (or the box in the form). A stable tag `vX.Y.Z` on `main` is signed without an approval click; the job with
  the key checks once more that the tag is on `main`. The environment *release* now only needs the tag pattern `v*`
  ([signing.md](docs/development/signing.md#what-is-signed),
  [installation.md](docs/installation/technical/signature.md)).
- **Docker: the image is signed in a job of its own (98B).** `id-token: write` only in the new job *Sign the Docker image*,
  which runs after the build, only for published images and never for a pull request; the job *Docker image* no longer has it
  ([signing.md](docs/development/signing.md#docker-images-cosign)).
- **BREAKING: `GET /api/v1/audit?to=<date>` includes that local day (100B).** A date without a time in `to` meant 00:00 of the
  day, so the day itself was missing, while the page *Audit log* includes it. It now means the end of that day in the time zone of
  the settings; with a time or an offset `to` is the moment as before. MCP `read_audit_log` the same
  ([api.md](docs/api/rest.md#people-peopleread--peoplewrite)).
- **Webling: a group with rules is skipped, the person is imported (93B).** A Webling group with the name of a group with rules
  or of the participants of an event refused the whole row (62B) – the column cannot be left out of a Webling import. From
  Webling only this group is now skipped, with a note in the row; files, REST and MCP still refuse the row
  ([import.md](docs/people/import.md#groups-with-rules-in-the-column-groups)).
- **BREAKING: back from "Cancelled" only with the action *Take place after all* (88B).** Like cancelling (45B), taking place
  again is now an action of its own – in the admin interface, `POST /api/v1/events/{id}/reinstate` (new) and MCP
  `reinstate_event` (new) – with the audit entry *event.reinstated*. The form of a cancelled event offers only *Cancelled*, and
  `PATCH /api/v1/events/{id}` (MCP `update_event`) with another status for it answers 422
  ([calendar.md](docs/events/events.md#cancel-an-event), [api.md](docs/api/rest.md#events-eventsread--eventswrite)).
- **"Database currently not reachable": the reason in the error log (85B).** The page names no reason (26B); the error log
  now gets one line with the class of the error, the SQLSTATE and the error number of the driver (e.g. 2002, 1045) – never host,
  port, user or password – at most every 10 minutes, throttled with a file because the cache may be in the database
  ([installation-problems.md](docs/installation/troubleshooting.md#database-not-reachable-right-now)).
- **A membership for the duration of an event follows also while the event is running (84B).** Another membership that
  begins during the event ends the one for the duration on the day before (4B). When that other membership went away or began
  later, only an event that had not begun followed; a running event kept the cut, and the person took part without a membership
  for the rest of it. Now the cut is taken back also while the event is running – only a cut: an end set by hand, a cancellation
  and events that are over stay as they are (audit log *membership.cut_taken_back*,
  [event-memberships.md](docs/people/memberships.md#when-it-comes-about-and-goes)).
- **The notice "no login with this address" goes through the mail queue (79B).** A login asked for with an address Kasmin
  knows but that opens no login (P27) was answered by sending the notice during the request – the page answered measurably more
  slowly for such an address than for an unknown one, so the time showed whether Kasmin knows an address. The notice is now
  put into the mail queue and sent by the cron job with its next run (usually within 1–5 minutes)
  ([login.md](docs/administration/login.md#change-an-address)).

### Fixed (review before 0.65)

- **Set-up script: the limit of the tests of the database could be bypassed with many addresses (86B).** Each IPv6 address
  counted on its own – whoever has a `/64` network has 2^64 of them. An IPv6 address now counts by its `/64` network, and all
  addresses together get at most 30 tests within 5 minutes; the access code still lifts the limits
  ([installation.md](docs/installation/technical/installer.md#the-access-code-of-the-set-up-script)).
- **Set-up script: a release with a suffix without the pre-release flag of GitHub was offered (97B).** Outside the development
  mode the list now takes only stable tags `vX.Y.Z` (as the self-update): a pre-release is not signed and could otherwise be
  installed, unsigned, as the newest version after the warning. To test a pre-release, install its ZIP as a local package
  ([installation.md](docs/installation/technical/signature.md)).

- **Release workflow: a signature from the artifact of the build could be published (97B, 101B).** The job *publish* took
  the `.minisig` files from the artifact of the job *package* (which runs Composer, npm and Vite) when it signed nothing itself
  – without the secret, while no public key is in the code. It now removes them before signing
  ([signing.md](docs/development/signing.md#what-is-signed)).

- **Admin interface: the letters PDF downloaded with the click that made its last block was not logged (91B).** A selection
  of more than 40 letters goes to the background; the click that finishes it downloads the file at once – without the audit
  entry the later download of the job writes. It now writes `letters.pdf_downloaded` / `labels.pdf_downloaded` with `channel`
  `admin` as well ([api.md](docs/api/ai-assistants.md#files-over-mcp)).

- **Membership for the duration: an event ending shortly after local midnight counted as over (84B).** Whether an event is
  still running compared its end with midnight UTC of the local day – east of UTC an event ending at 00:30 in Vienna on its
  last day was "over" from the local midnight on, and the cut was kept. It now compares with the local midnight.

- **"Database not reachable": requests at the same moment each wrote a line (85B).** The 10 minutes were checked by the time
  of the file without a lock – many requests at once all saw the old time. Now only the request that holds the lock of the file
  checks and writes ([installation-problems.md](docs/installation/troubleshooting.md#database-not-reachable-right-now)).

### Documentation

- **Login: what 79B does not cover (review before 0.65).** [login.md](docs/administration/login.md#change-an-address) no longer says
  that the answer takes the same time for every address: the notice of 79B differs by one row in the queue (milliseconds), and
  the login mail of a real login address is still sent during the request – its time still shows that the address logs in.

- **New section "Data migration and import" / "Datenmigration / Import" (Felix, 06.12.2026).** `docs/data-migration/` (de/en)
  bundles every way of taking data over: an overview with a table and a decision diagram (import wizard, Webling, invoices of
  the system used before, AI assistant, REST API, command line), **Import with an AI assistant** – step by step with local files
  and Excel tables, a complete example prompt, the token only linked ([api.md → API tokens](docs/api/tokens.md#create-a-token)) – and
  **Taking over from Webling** (read-only key, fields, groups, repeated imports over the Webling id, one direction, started by
  hand). `docs/admin/migrate-with-ai.md` moved to `docs/data-migration/with-ai.md`; `import.md` stays the reference of the
  wizard and points to the section ([overview](docs/people/import.md)).
- **"Year since birth": the different ranges are marked clearly (89A).** Without a birth date the portal and the admin
  interface offer the last 100 years, the REST API and MCP accept every year from 1900 (old data of an import) – now a box with
  a table and an example in [forms.md](docs/events/forms.md).

## [0.64.2] - 2026-12-06

### Fixed

- **Restoring a backup from before 0.64 kept its times only on a database server in UTC (review after 0.64.0).** The old
  versions read `TIMESTAMP` columns in the time zone of the server; the restore wrote them back in UTC, and the update to UTC
  then read them in the zone of the server again – on a server not in UTC (e.g. `SYSTEM` = Europe/Berlin at a hoster, or a
  database container with `TZ`) every login link, offer, registration date and time stamp ended up off by the offset of the
  server. The restore now writes a backup of an older version (its first line shows the local time of the settings) in the
  time zone of the server, and a backup that still has `TIMESTAMP` columns (the one `kasmin:upgrade` makes just before the
  change) says `SET time_zone='+00:00'`, so that `mysql` and phpMyAdmin keep its times as well
  ([system.md](docs/administration/system.md#change-the-basic-settings)).

## [0.64.1] - 2026-12-06

### Fixed

- **Self-update: one run at a time, each with its own package (security review after 0.63.0).** Two updates at the same time
  (the automatic update, the update hook of a pipeline that retries after a timeout, the update page) downloaded the package
  into the same file `storage/app/updates/kasmin-<tag>.zip`: the second download could replace the package the first run had
  already verified (checksum and signature) before the first run unpacked it, and both replaced the files at once. An update
  now holds a lock – a second one stops with *Another update is running right now* and changes nothing – and keeps its
  package in a folder of its own that is removed at the end ([upgrading.md](docs/installation/technical/signature.md)).
- **Set-up script: a local package must have the name its signature gives.** With `--source=` the name in the signature
  (`file:kasmin-v1.2.0.zip`) was not checked, so the signed package of an older version, renamed to `kasmin-v1.3.0.zip` (for
  example in a release on GitHub that somebody changed), was installed as 1.3.0. The script now requires the file name of the
  package, as `kasmin:release:verify` does ([installation.md](docs/installation/technical/signature.md)).
- **Release workflow: the job *publish* checks what the job *package* hands over.** The name of the release, the version and
  the pre-release flag came from the job that runs third-party code and were pasted into scripts of the job with write access
  as `${{ … }}`. They now reach every script through `env:` only, the job *publish* compares the name with the ref of the run
  and checks the version before it downloads the artifact, and the release gets only the files of a release
  ([signing.md](docs/development/signing.md#how-the-release-workflow-protects-the-key)).
- **`php artisan kasmin:release:verify` ends with code 1 when it verified nothing.** In a version without a public key it
  ended with code 0 and a warning, so a script that checks the code took an unverified package for a signed one
  ([upgrading.md](docs/installation/technical/signature.md)).

## [0.64.0] - 2026-12-06

<!-- package 11 utc -->

Times in UTC (P07 of the review "PHP: The Right Way"): every point in time is stored in UTC and shown and entered in the time
zone of the settings, which can now be changed at any time.

### Changed (package 11)

- **Times are stored in UTC; the time zone only decides how they are shown.** PHP, the database connections (MariaDB/MySQL:
  `time_zone = '+00:00'`) and the stored values work in UTC; the admin interface, the portal, mails, PDFs, iCal and the API show
  and take times in the time zone of *Global settings → Time zone*, and daily jobs (05:00 update, digest, daily automations,
  "today" for due dates, ages and booking dates) follow it. Changing the time zone no longer moves stored times – before, open
  login links and offers could expire up to two hours earlier or later ([system.md](docs/administration/system.md#change-the-basic-settings)).
- **The update converts what is stored once**: every `TIMESTAMP` column becomes `DATETIME` on MariaDB/MySQL (no limit in 2038;
  read with the time zone the server gave the connections, NULL and defaults stay; big tables take about a minute per million
  rows), then every date-time value moves from the time zone of the settings to UTC by the offset of its own day, in blocks, safe
  to run again and resumed after a break; dates are not touched. The report of the update gives the numbers
  ([system.md](docs/administration/system.md#change-the-basic-settings)).
- **REST/MCP: date and time format documented** – answers in ISO 8601 with the offset of the time zone
  (`2027-07-06T19:00:00+02:00`, as before), requests with an offset or `Z` as sent, without an offset as local time (as before)
  ([api.md](docs/api/rest.md#amounts-dates-and-times)).
- **BREAKING: `occurred_at` of webhooks and `exported_at` of the data export carry the offset of the time zone** (e.g.
  `+01:00`) instead of `+00:00` – the same moment; programs that compare the text instead of the moment need a change.

### Fixed (package 11)

- **Audit log and people: time filters in the time zone of the settings.** `GET /audit?from=…&to=…`, `read_audit_log` and
  `GET /people?updated_since=…` read a time without an offset as local time (they compared it with the UTC values); the
  date filter of the audit log page takes local days. That filter and the filter "Overdue" of the invoices did nothing
  before: the list showed every entry.
- **The UTC conversion does not move rows written after its first run** – a broken-off update (time limit of the hoster)
  waits while cron jobs and logins of the new version already write times in UTC. On SQLite each block of the conversion is
  now its own transaction as well: Laravel ran the whole migration in one, so a run that broke off forgot its progress.
- **Bookings and balances after local midnight take the local day.** A reversal of a booking in a closed period was dated
  with the day in UTC (from 00:00 to 01:00/02:00 in Vienna still the day before – on 1 January in the closed old year, so it
  was refused), the refund deadline of an instalment counted the day in UTC, and the balances "today" (money accounts, funds,
  accounts), the current period of the reports and the latest day of a payout did the same.
- **"Today" in the checks of forms and the API is the local day.** The rules "not after today" (receipts of expense claims
  in the portal and via REST/MCP, refunds, flat rates), "after today" (offers, new season) and "before today" (birthdays) and
  the minimum age for logins, the end of guardianships at the configured age, the age filter of the people list and the
  retention of invoices used the day in UTC: east of UTC a receipt of today was refused after local midnight, west of UTC one
  of tomorrow was taken. `GET /newsletter/subscribers` gives `since` as the local day, the portal the local day of a request
  for deletion. Weekly digests go out on the local Monday; the mail about a new administrator login names the local
  time and time zone instead of UTC.
- **REST/MCP: the audit log and the dashboard answer with the offset of the time zone** (`occurred_at`, `starts_at` and the
  times of the to-dos were UTC with `Z`), as every other answer ([api.md](docs/api/rest.md#amounts-dates-and-times)).
- **The age at the start of an event counts the local day.** The start of an event was compared with the birthday as a
  moment in UTC: an event at 20:00 in New York made a child one year older on the day before its birthday, one at 00:30 in
  Vienna one year younger on its birthday (age limits of the roles, prices by age, divisions, bus list, statistics).
- **A copy of an event starts on the day asked for.** `POST /events` with `copy_of` or `template` and a day without a time
  (`"starts_at": "2028-07-22"`) moved the copy one day too early east of UTC (local midnight is the day before in UTC); time
  zones 12 or more hours ahead of UTC were a day off in the admin interface and the season wizard as well.
- **While an upgrade waits, the cron job runs only the release check and the automatic update.** Files of a new version
  uploaded by hand (or an update that broke off) let mails, reminders, automations and the other tasks write with the new code
  into the database of the old version: times in UTC into existing rows that the UTC conversion then moved by the offset once
  more, on MariaDB/MySQL also into `TIMESTAMP` columns read afterwards in the time zone of the server
  ([hosting.md](docs/installation/cron.md#how-kasmin-measures-the-budget), [system.md](docs/administration/system.md#change-the-basic-settings)).

### For developers (package 11)

- `App\Support\LocalTime` (time zone, `now()`, `today()` as a date, `parse()` of input, `iso()` for answers); every model
  extends `App\Models\BaseModel` (date-time attributes read in local time, written in UTC); the connections bind points in time
  in UTC. New migrations use `datetimes()`, `dateTime()` and `softDeletesDatetime()` – a test refuses `timestamps()` and
  `timestamp()` after `2028_02_10_000100`, and also in a new migration dated before it (it would run after the conversion on
  installations that have it).

## [0.63.0] - 2026-12-06

### Added

- **Release packages are signed (minisign, Ed25519).** The release workflow signs every package and its checksum
  (`<zip>.minisig`, `<zip>.sha256.minisig`) with the secret key `KASMIN_SIGNING_KEY` of the GitHub environment *release*; the
  trusted comment names the file. `php artisan kasmin:release:verify` checks a package with the public keys of the installed
  version. The package is built in a job without the secret and without write access; a second job in the environment, which
  runs no dependency of Kasmin, signs it and checks the signature with the public key of the code before anything is
  published, so a secret that does not belong to the public key stops the release ([signing.md](docs/development/signing.md)).
- **The self-update checks the signature** with ext-sodium (both formats of minisign, `ED` and `Ed`) against the public keys in
  `config/kasmin.php` (`release_keys`, a list for key rotation). A release without `.minisig` is not offered, a package whose
  signature does not verify is deleted, nothing is changed, and the audit log has `system.update_signature_failed`
  ([upgrading.md](docs/installation/technical/signature.md)).
- **The set-up script checks the signature as well** (`KASMIN_RELEASE_KEYS`, the same list): new options `--signature=` and
  `--allow-unsigned`; a release older than `KASMIN_SIGNED_SINCE` (published before the signatures) only after a warning (box in
  the form), a local package (`--source`) only with `--allow-unsigned`; sodium is listed as a requirement. A release offers only
  the files named after its tag (`kasmin-<tag>.zip`, `.sha256`, `.minisig`), so the signed package of an older version cannot be
  installed under a newer tag ([installation.md](docs/installation/technical/signature.md)).
- **System status *Signature of updates*:** *not checked yet* while the code has no public key (the checksum alone decides, as
  before), green with the key id, red when sodium is missing or the key in the code is broken.
- **Docker images are signed with cosign** (keyless, GitHub OIDC, Sigstore): every image published from `main`, `develop` or a tag,
  by its digest. How to verify: [docker.md](docs/installation/technical/signature.md#verify-the-image).

### Changed

- The CI job *Installer* installs its own (unsigned) package with `--allow-unsigned`.

### Documentation

- **New page *Signing releases*** for the maintainers: the one-time set-up (key pair with minisign, the environment *release* with
  `KASMIN_SIGNING_KEY` and `KASMIN_SIGNING_KEY_PASSWORD`, where the public key goes), key rotation, verifying by hand, cosign
  ([signing.md](docs/development/signing.md)). Admin pages: signature of the packages and what each error means (upgrading,
  installation), verifying the image (docker).

## [0.62.1] - 2026-12-06

### Fixed

- **Cancel approval after a series changed its cost centre.** A claim of an event approved by hand on cost centre B while its
  series booked on A was taken back on A once the series moved from A to B (73B) – the move of the other lines of the event onto
  B was taken for a move of this line: A ended at −61.70 and B with the claim twice after the new approval. The reversal now
  follows only moves away from the cost centre the line is on ([expenses.md](docs/money/expenses.md)).
- **Cancel approval of a deposit that is in the result already.** A claim approved for an event of a later period (a deposit on
  *Prepaid expenses*) whose event has begun since (the deposit moved into the result) was taken back on its first cost centre
  even when its series had moved the expense onto another one since (73B). The reversal now follows the deposit into the result
  and the moves there ([expenses.md](docs/money/expenses.md)).

## [0.62.0] - 2026-12-05

### Added

- **The age as of today next to the birth date.** The form and the page of a person in the administration, *Add a child* and the
  page of a child in the portal and the public forms that ask for the date of birth show *Age today: 10 years* below the date –
  at once while it is chosen (a small script; Alpine in the administration), without JavaScript after sending the form. A date in
  the future shows *This date is in the future – please check it.* instead ([registration.md](docs/events/registration.md)).

- **"Done" at the bell entry "Bank import … incomplete" (65B).** At the bell and on *Notifications*: removes the own entry – e.g.
  when the bank's export was made again and imported completely, so the first file is never finished. The entries of others stay;
  a later incomplete upload of the same file brings it back
  ([bank-reconciliation.md](docs/money/payments.md#import-a-bank-statement)).

### Changed

- **The safety sheet mails lose the promise of "one click" where they are unchanged (11B).** The update gives the templates *Fill in
  the safety sheet* and *Yearly confirmation of the safety sheet* the current standard text (check and confirm the prefilled
  sheet) where their text is still exactly the old standard of up to 0.52 (German or English); the old text stays as a version.
  A changed template stays ([mail.md](docs/communication/mail.md#change-a-template)).
- **The prefill of a note "only for this year" follows the last confirmed version of the safety sheet (12B).** A change without a
  confirmation (person page, REST/MCP) no longer brings last year's note – a field without *Carry over*, or a note *for this year*
  from before package 02c – back into the prefilled form; a value changed after the last confirmation stays
  ([forms.md](docs/events/forms.md#fill-in-confirm-remind)).
- **Automations that keep triggering each other wait for the hourly run after 3 rounds (14B).** The recalculation of the groups
  with rules no longer asks the next call of the cron job to go on, which ran such automations (and sent their mails) at every
  call; the normal hourly run goes on. What does not fit into the time of a request still goes to the next call
  ([groups.md](docs/people/groups.md#when-groups-with-rules-are-recalculated)).
- **"Year since birth" without a birth date offers the last 100 years (40B)** instead of 30, so a vaccination of an adult can be
  chosen, too ([forms.md](docs/events/forms.md)).
- **BREAKING: the status *Cancelled* of an event only with the action *Cancel the event* (45B).** The form of the event no longer
  offers it (a hint names the action), `PATCH /api/v1/events/{id}` and `POST /api/v1/events` with `status` `cancelled` answer 422
  with a hint to `POST /api/v1/events/{id}/cancel`, MCP `update_event` the same (`cancel_event`) – so the people registered are
  told and the deposits asked about. A cancelled event keeps its status when saved; another status reinstates it as before
  ([calendar.md](docs/events/events.md#cancel-an-event)).
- **The mail test mode remembers its address when it is switched off (46B).** Switched on again, the field shows the address used
  last (new setting `mail_test_address_last`, administrators only); while off no mail goes there
  ([mail.md](docs/communication/mail.md#use-the-test-mode)).
- **"Does not apply" also for forms only for children or only for adults (61B).** The person page and the API (`status_text`) say
  *Does not apply* when such a form never was meant for the person (an adult never with a legal guardian, a child for a form for
  adults) and *No longer needed* when it was once (an ended guardianship, or answers to the form)
  ([forms.md](docs/events/forms.md#decide-who-a-form-is-for)).
- **Downloads of invoices, documents and letters through REST and MCP are in the audit log (15B).** `GET /invoices/{id}/pdf`
  (`invoice.pdf_downloaded`), `GET /event-documents/{id}/download` (`event.document_downloaded`), `GET /letters/pdf` and
  `GET /letters/jobs/{id}/download` (`letters.pdf_downloaded`, address labels `labels.pdf_downloaded`) and their MCP tools write an
  entry with `channel` `api` or `mcp` – no name, address or amount; over MCP the file goes to the provider of the AI assistant
  ([api.md](docs/api/ai-assistants.md#files-over-mcp)).
- **The bell entry "Bank import … incomplete" becomes unread again when its number changes (16B)** – at the bell of everybody who
  has it, so the new number is counted; the same number keeps it read
  ([bank-reconciliation.md](docs/money/payments.md#import-a-bank-statement)).
- **The import refuses a row that names a group with rules in `groups` (62B).** A group *by rules* or of the *participants of an
  event* is calculated; before, the import put the person in by hand until the next recalculation. Now the row is refused with
  the message *group "Juniors" is a group with rules …* – in the preview, the import, REST and MCP alike; groups by hand and new
  groups as before ([import.md](docs/people/import.md#groups-with-rules-in-the-column-groups)).
- **The API key of Webling is trimmed (71B).** A key copied with a space, a no-break space or a line break at its beginning or end
  works in the import wizard and on the command line; before, Webling refused it with 401
  ([privacy.md](docs/administration/privacy.md)).
- **A series that changes its cost centre from A to B moves its lines too (73B).** As a series that gets its first cost centre
  (PR2): its booking lines with an event in open periods on A move onto B after the preview (form: box; REST `PATCH
  /event-series/{id}` and MCP `update_event_series`: `422` with `moved` until `confirm` `true`); before, nothing moved. The audit
  entry `event.series_cost_center_assigned` names `from` ([accounting.md](docs/accounting/chart-of-accounts.md#a-new-cost-centre-counts-from-now-on)).
- **A short mail when an approval or a cash payout of an expense claim is cancelled (74B).** *Cancel approval* (BH4) sends *Your
  expense claim is being checked again*, *Cancel cash payout* (BK8) *Your cash payout has been cancelled* – as the mails of the
  approval and the payout (German and English, in the language of the person), with date, amount and purpose; never the reason or
  an IBAN. Also through REST and MCP ([expenses.md](docs/money/expenses.md#approve-or-reject-a-claim)).
- **The name and the cost centre of a series are saved in one transaction (76B).** *Event series → Edit* and `PATCH
  /event-series/{id}` (MCP `update_event_series`): when the moves of a series that gets a cost centre are refused, the new name and a
  new cost centre *with the name of the series* are not saved either; before, the name was saved first
  ([accounting.md](docs/accounting/chart-of-accounts.md#a-new-cost-centre-counts-from-now-on)).
- **After *Cancel approval* a claim of an event follows its series again (78B).** The cost centre of the first approval is cleared
  (the account stays), so the new approval books on the cost centre of the series as it is now – e.g. after the series got its own;
  a claim without an event keeps its cost centre ([expenses.md](docs/money/expenses.md#approve-or-reject-a-claim)).

### Fixed

- **Cancel approval after the series moved the lines.** When the series of the event got (another) cost centre after the approval,
  its preview moved the expense line onto it; *Cancel approval* booked the reversal on the old cost centre, so the old one stayed
  below zero and the new approval (78B) put the amount onto the new one twice. The reversal now follows the moves and books on the
  cost centre the line is on now ([expenses.md](docs/money/expenses.md#approve-or-reject-a-claim)).
- **Cancel approval keeps a cost centre chosen by hand when the series has none (78B).** A claim of an event whose series has no
  cost centre was entered on a cost centre of its own; *Cancel approval* cleared it and the new approval fell back to the cost centre
  of the account or the standard one. It is now cleared only when there is a cost centre of the series to follow.

### Documentation

- **A mail server stored "without the test" that is wrong – the way out (24A).** The installation guide names the table
  `mail_accounts` and its columns (`smtp_host`, `smtp_port`, `smtp_encryption`, `smtp_username`), the sender in `sender_profiles`,
  what to do with a wrong (encrypted) password, when installing again with the set-up script works (empty folder and empty
  database) and `kasmin:login-link` for a command line
  ([installation.md](docs/installation/technical/installer.md#mail-server)).
- **New page *Proxy configurations* (35A).** For every kind of proxy Kasmin knows (Cloudflare, nginx, Apache, Caddy, Traefik,
  HAProxy, another one): what to set in Kasmin (kind, addresses, `KASMIN_TRUSTED_PROXIES`) and a configuration to start from; in
  detail Cloudflare → own nginx → Kasmin – kind *Cloudflare*, `KASMIN_TRUSTED_PROXIES` with the address of nginx, a complete nginx
  configuration (`real_ip` from `CF-Connecting-IP` only from the ranges of Cloudflare, `X-Forwarded-For` ending with
  `$realip_remote_addr`, `X-Forwarded-Proto`, `Host`/`X-Forwarded-Host`, timeouts, a job that keeps the ranges up to date) and how to
  check it in the system status and the audit log. Linked from [hosting.md](docs/installation/technical/requirements.md#reverse-proxy) and below the kind
  of proxy in *Global settings → Proxy* ([proxies.md](docs/installation/technical/proxies.md)).
- **The documentation check is prepared as a required check (69A).** `docs/development/ci.md` lists *Documentation (Markdown lint,
  links, languages)* among the required checks of the rule sets of `main` and `develop` and explains why it reports in every pull
  request run (stable name, no matrix, no `needs`, runs in the fast path and the full run); the workflow says so at the job. The
  rule sets themselves are changed by a maintainer ([ci.md](docs/development/ci.md#required-checks)).

## [0.61.1] - 2026-12-05

### Fixed

- **A membership for the duration of an event follows when the membership of another event goes or moves (4B).** A camp
  whose membership ended the day before the one of a course during the camp kept that last day when the course was cancelled
  or moved – the person took part in the rest of the camp without a membership. The memberships of events that have not begun
  now follow, as after a change of a yearly membership ([event-memberships.md](docs/people/memberships.md#when-it-comes-about-and-goes)).
- **A short measurement of the cron budget from before 0.61 is measured again an hour after it (9B).** After the update from
  0.60, a single measurement below 20 seconds lost its red line but had no new measurement planned: it waited for the daily one
  (up to a day), and the system status said *Kasmin measures again at* the current time on every call. It is now measured an
  hour after it, and the page names that time ([hosting.md](docs/installation/overview.md)).

## [0.61.0] - 2026-12-05

### Changed

- **A change of the membership type owes no joining fee (3B).** Whenever a yearly membership runs on the day before the new
  first day – the one that ends now, or one that ended that day – the new membership owes no joining fee, whatever the form,
  REST `joining_fee` or MCP say; the person page says so. Same on every way in (person page, REST/MCP, application form, import,
  automations). A new entry (no yearly membership on the day before) owes it as before
  ([memberships.md](docs/people/memberships.md#a-change-of-the-type)).
- **A membership for the duration of an event ends the day before another membership begins during the event (4B).** When it is
  made, when the event is moved and when the other membership is added – with the audit entry `membership.ended_before_other`;
  without the other membership it runs to the last day again. Before, it was not made at all, or (event moved) overlapped. The
  update ends the older overlaps of this kind the same way and names the number in the report of the update; the system status
  lists only the remaining other overlaps ([event-memberships.md](docs/people/memberships.md#when-it-comes-about-and-goes)).
- **The set-up script checks the database before it asks GitHub (5B).** In the 60 minutes after the upload (no access code)
  the page no longer loads the release list when it is opened: it offers *Newest version*, checks the database first (local,
  it answers, InnoDB, version) and only then loads the list – a wrong password or a database that does not answer never leads
  to a request to GitHub, so a stranger cannot use up the 60 requests per hour of the shared IP address. Once the database has
  answered, the session keeps it for the rest of the 60 minutes and shows the full list
  ([installation.md](docs/installation/upgrading.md#asking-for-new-versions)).
- **One measurement of the cron job below 20 s is measured again an hour later (9B).** Only when the second measurement is below
  20 s too does the system status show the red line *the hoster stops calls too early* and the administrators get the
  notification with its mail; until then the line *Cron job: time budget* names the short measurement and the time of the next
  one (audit `system.cron_budget_short_once`). The daily measurement does not come earlier
  ([hosting.md](docs/installation/cron.md#how-kasmin-measures-the-budget)).
- **"Log in here instead" only in the browser that asked for the login (19B).** A login link opened where somebody else is logged
  in offers the switch only when the login mail was requested (or the sign-up made) in this very browser; a link asked for in
  another browser, one made by the administration and the long links of other mails (limited logins) never switch – the page says
  *Log out first*, and a POST of the switch is refused (audit `login.switch_refused`)
  ([login.md](docs/administration/login.md#what-kasmin-does-to-protect-it)).
- **A database that does not answer is no empty database (26B).** A connection error or a wrong password no longer sends every
  visitor to `/install`: the pages show *Database currently not reachable* (status 503, `Retry-After: 60`, German and English,
  reloads every minute), the API answers 503; only a database that answers and is empty leads to the installer.
  `SchemaGuard::status()` has the new state `unreachable` (also in `kasmin:status`); `kasmin:install`, `kasmin:upgrade` and the
  start of the container stop with a message. No mail to the administrators
  ([installation-problems.md](docs/installation/troubleshooting.md#database-not-reachable-right-now)).
- **The confirmation mail of a sign-up through the API names the host (30B).** Without a code its subject is now *Confirmation
  link for demo.example.org* / *Bestätigungs-Link für demo.example.org* (before: *Please confirm your registration –
  &lt;organisation&gt;*), like the mail with a code ([registration.md](docs/events/registration.md)).

## [0.60.0] - 2026-12-05

### Added

- **Cancelling an event can cancel the registrations and the open invoices too (review 0.35, K2).** New option *Also cancel the
  registrations and their open invoices* (off by default): the registrations still in the event become *cancelled* (no mail
  *Confirmation of the cancellation*, no place offered), its open invoices are cancelled with a credit note, what was paid becomes
  a credit with a refund proposal; with open invoices it needs *Finance: edit*. REST/MCP: `cancel_registrations` (with open
  invoices also `finance:write`), the answer names `registrations_cancelled` and `invoices_cancelled`
  ([calendar.md](docs/events/events.md#cancel-an-event)).
- **Address labels: one per address (review 0.36, B3).** New switch *Merge address labels – one per address* (with a help button
  to the docs) for the labels of people and groups: people at the same address share one label with all names, a child's label
  goes to its legal guardian. REST `GET /labels` and MCP `download_labels` take `merge`; labels of letters stay one per letter
  ([letters.md](docs/communication/letters.md#print-address-labels)).
- **"Consent missing" in the list of members for the duration (RL8, first part).** A membership for the duration without a
  consent is marked *Consent missing*; the consent given later is recorded with *Record the consent* at the registration, REST
  `PATCH /participations/{id}` with `membership_consent: true` or MCP `update_participation_status`. The request for the consent
  in the portal and by mail is not built yet ([event-memberships.md](docs/people/memberships.md#the-consent)).

### Changed

- **Safety sheet mails for adults and for the club (P20).** An adult who fills in its own sheet reads "your safety sheet"
  instead of "the safety sheet of" and the own name (new placeholder `{{ recipient.about_self }}`); with the installation template
  *Club without children* the four templates speak of the form *Emergency contact and health*. Existing templates show the new
  text as *New standard* ([mail.md](docs/communication/mail.md#change-a-template)).
- **A login with a known address that opens no login gets a notice (P27).** E.g. an address of a merged duplicate (it never
  brings *Login* along): a short mail to this address only, at most once a day, without the right address – "Logging in is not
  possible with this address …". Unknown addresses get nothing; the page answers the same for all
  ([login.md](docs/administration/login.md#change-an-address)).
- **The camp leader sees the changes of the registrations of its events again (P40).** The standard role *Camp leader* has the
  permission *Audit log* for *Events and registrations*; for a role of the own events it counts in the timeline of a person page
  for the registrations of its own events only, never on the page *Audit log*. Existing installations get it where the role still
  has its standard permissions ([privacy.md](docs/administration/privacy.md#the-audit-log)).
- **No "family account" and fewer "families" in the interface (P41).** Families are not stored since 0.34: the sign-up form is of
  the kind *Sign-up (legal guardians)*, titled *Sign up as a legal guardian* (an unchanged title *Create a family account* is
  renamed by the update); the lists remind *the selected (or their legal guardians)*, the bell says "safety sheets still missing
  for Ann, Ben"; the texts of the waitlist, the new season and the page explanations speak of legal guardians, participants and the people
  concerned. "Family" stays only for the automatic family (a legal guardian and its children)
  ([registration.md](docs/events/registration.md#set-up-public-forms)).
- **Without children no templates *Child* and *Junior counsellor* for a new role (P42).** While *Use children and legal guardians*
  is off, the event form offers only *Team* and *Guest*; REST and MCP still accept every template key
  ([participant-roles.md](docs/events/events.md)).
- **`POST /people` takes custom fields and the country (P43)** – `fields` (field id or exact name => value, checked as by
  `PATCH /people/{id}/fields`, with the scope of the field's area) and `country`; MCP `create_person` the same. A `membership_type`
  still creates the membership without a joining fee, as an import; the fee comes with `POST /people/{id}/memberships`
  ([api.md](docs/api/rest.md#people-peopleread--peoplewrite)).
- **The note of an emergency contact is for the administration only (P44).** The portal no longer shows or takes it (page
  *Emergency contacts* and the safety sheet); saving the contacts in the portal keeps the note of each stored contact (same name
  and phone, else name, else phone) ([families.md](docs/people/families.md#emergency-contacts)).
- **Docs: the role *Event organiser* in the table of permissions (K3).** [roles.md](docs/administration/roles.md#the-roles-at-a-glance) has a column
  *Event organiser* ("own events only", may create them) and an example: the leader of a drama group sees her rehearsal
  weekend with its participants, not the summer camp, and needs *Safety* and the role for the event for health data.
- **Cancelled before the first day, the fee of the membership for the duration goes too (RL7).** The membership was already
  deleted; its line now also goes from a first instalment that is not paid back – the correction of a deposit of 50.00 + 5.00
  holds 50.00. Cancelled on or after the first day the fee stays as before
  ([event-memberships.md](docs/people/memberships.md#the-fee-on-the-invoice)).
- **A legal guardian of children is not anonymised (review 0.44, 4B).** The children would have no legal guardian afterwards:
  the privacy page, REST and MCP refuse it (also in the preview, `refused`) and name the children and the way – first *Change
  the legal guardian* on the page of each child. A guardianship ends by itself at the age set for it
  ([privacy.md](docs/administration/privacy.md#handle-a-deletion-request)).
- **Emergency contacts without a phone number are asked for it (review 0.44, 10A).** The portal shows the task "Please add the
  phone number of the emergency contact …" and a hint at the field; saving requires the number
  ([families.md](docs/people/families.md#emergency-contacts)).
- **The import keeps the legal guardian of a family when the rows name them in another order (review 0.44, 12A).** Row 1 *Alex,
  Sam*, row 2 *Sam, Alex*: an e-mail address or phone of a legal guardian joins the rows whichever column it is in, both children
  get Alex, Sam becomes the emergency contact of both ([import.md](docs/people/import.md#recognise-families)).
- **An emergency contact made from a person stays linked to it (review 0.44, 8B).** New column
  `emergency_contacts.from_person_id`; the update links the contacts made by the change to one legal guardian. The copy of the data
  of the person lists them (`emergency_contact_of`); anonymising the person removes them from the children and tells the
  administration without naming the person ([families.md](docs/people/families.md#emergency-contacts)).

### Fixed

- **The accessibility test fails when a page it checks is missing.** `tests/e2e/accessibility.spec.ts` left the public form,
  the page of a child and the other portal pages out without a word when the start page linked no form, the portal no child or
  a page answered with another status; now the test fails, so that a page is never reported accessible without being checked.
- **Readable buttons in the mails and borders in the portal (WCAG 2.2 AA).** The standard colour of the mail buttons (white
  text) was the Kasmin green of the logo, #1da029, with a contrast of **3.4:1**; it is now **#187f22** with **5.1:1** (AA: 4.5:1),
  also in the login, confirmation and approval mails. The update replaces a stored #1da029, a colour of one's own stays; the
  settings page names the 4.5:1. The highlighted borders of the cards and choices of the portal, the mail settings and the
  newsletter page (`kasmin-500`, **2.7:1** against white) use `kasmin-600` (**5.1:1**; AA for components: 3:1). The logo and the
  brand green elsewhere stay ([mail.md](docs/communication/mail.md#set-logo-footer-and-colour)).
- **Typing the confirmation word in *Cancel event* no longer counts again.** The dialog counts the registrations, mails, letters
  and open invoices once, when it opens, and keeps the numbers with the dialog; before, every keystroke in the live field
  counted them again (slow with several hundred registrations). Cancelling still counts again and tells who is registered
  then.

## [0.59.1] - 2026-12-05

### Fixed

- **Payout came back from a SEPA file booked as its total (BK6)** – when the bank books a SEPA file as one line with its total,
  *Payout came back* took the claims of all people in the file as one transfer and asked for the sum of the file, so the
  bounced transfer of one person could not be booked back any more. A transfer goes to one person: only the claims of the same
  person in the line come back together, the payouts of the others stay ([expenses.md](docs/money/expenses.md)).

## [0.59.0] - 2026-12-05

### Added

- **System account *Other receivables* (BH5)** – an asset for money others owe back that is no invoice of Kasmin, e.g. a supplier
  paid twice: the second statement line is booked on it and the return as well. Existing installations get it with the migration
  `2028_01_25_000100_add_other_receivables`; an own asset account named *Other receivables* / *Sonstige Forderungen* becomes the
  system account instead of a second one ([correcting-mistakes.md](docs/money/correcting-mistakes.md#paid-a-supplier-twice)).
- **Cancel approval of an expense claim (BH4)** – for an approved claim that is not paid out yet: the expense is booked back
  today and the claim is submitted again, to be approved anew (e.g. on another account) or rejected. The four-eyes rule of the
  approval applies; a double click cancels once. REST `POST /expense-claims/{id}/cancel-approval`, MCP
  `cancel_expense_claim_approval` – both need `approvals:decide`, as approving ([expenses.md](docs/money/expenses.md#approve-or-reject-a-claim)).
- **Cancel cash payout (BK8)** – for a payout in cash recorded by mistake: booked back today, the claim is open (approved) again.
  Only from a cash account (a bank payout is *Payout came back*); with the four-eyes principle on, a second person – not the person
  the claim is for, not the one who recorded the payout; a double click cancels once. REST
  `POST /expense-claims/{id}/cancel-cash-payout`, MCP `cancel_cash_payout`, with `approvals:decide` as paying out
  ([expenses.md](docs/money/expenses.md#take-a-payout-back)).

### Changed

- **A payout that came back for one transfer of several claims (BK6)** – e.g. *one transfer per person*: *Payout came back* on
  any of its claims books all claims of the statement line back together, and the incoming payment is their sum (before, it had
  to be the amount of one claim, so there was no way). The dialog lists the claims and the sum; a line that confirms other
  bookings as well is refused until it is reset. REST `POST /expense-claims/{id}/return` (`return_expense_payout`) answers with
  `returned`, a refusal with `claims` ([expenses.md](docs/money/expenses.md#take-a-payout-back)).
- A *Payout came back* on a cash payout now points to *Cancel cash payout* (BK8).
- **Expense claims from before the start paid out afterwards are expenditure of the year of the payout (BH3)** – in the income and
  expenditure account on the expense account and cost centre of each claim, the same cash basis as invoices from before the start
  (Q9); before, they were *Expenses to pay back from before the start* under other payments. The income statement is unchanged
  ([accounting.md](docs/accounting/reports.md#income-and-expenditure-account-money-in-money-out)).
- **A series that gets a cost centre later moves the lines of its events (PR2).** A series without a cost centre (not ticked when
  cost centres were switched on) that gets one: its booking lines with an event in open periods move from the standard cost centre
  onto it, after a preview (*N booking lines, income/expenses/deposits*) and a box in the form; closed periods stay. REST
  `PATCH /event-series/{id}` answers `422` with `moved` until `confirm` is `true`; MCP `update_event_series` with `confirm`
  ([accounting.md](docs/accounting/chart-of-accounts.md#a-new-cost-centre-counts-from-now-on)).
- **The income and expenditure account per cost centre follows the moves of event lines (PR5).** Money with an event follows the
  cost centre of its series: when lines of events move onto another cost centre (switching cost centres on, a series that gets a
  cost centre, deleting a series), what was paid or received in the period of the move and what is still open move along – before,
  money paid before the move stayed on the old cost centre. The total and closed periods do not change
  ([accounting.md](docs/accounting/chart-of-accounts.md#a-new-cost-centre-counts-from-now-on)).
- **BREAKING (API): more ways of money need `approvals:decide` (PA2)** – for every token, on REST as on MCP, like releasing money
  (0.40): handing out an advance (`POST /advances`, `create_advance` – offered only with it), writing off the rest of an advance
  (`POST /advances/{id}/settle` with `write_off_reason`, `settle_advance`), marking a refund as done (`POST /refunds/{id}/done`,
  `mark_refund_done` – offered only with it), and booking an outgoing line as `refund` or `overpaid` (money paid too much as an
  advance; `book_outgoing_payment`). Without it: `403`. Booking deposits into the result needed it already (0.42)
  ([api.md](docs/api/tokens.md#what-needs-more-than-the-scope-of-the-area)).
- **BREAKING: the budget of a closed period is locked (P30).** It stays as the period was closed: the dialog *Budget* shows it
  read only, `PUT /accounting/periods/{id}/budgets` (`save_budgets`) answers `422`, and a cost centre with a budget in a closed
  period cannot be deleted (its budget would move along). To correct it, reopen the period
  ([accounting.md](docs/accounting/chart-of-accounts.md#budget)).
- **Taking over the budget of the previous period counts only the values that change (P31).** It still replaces the whole budget;
  the dialog appears only when values of the period change or go, lists them as *cost centre / account: old → new* (up to five,
  the others behind *… and N more*, which opens on a tap) and asks for *Yes, I want to overwrite N values* with N = the values
  that change. Taking over the same or only new values happens at once. **BREAKING (API):** `POST
  /accounting/periods/{id}/budgets/copy` (`copy_budgets`) answers `422` with `values` = the values that change and their list
  `changes`; `replaced` counts the values overwritten
  ([accounting.md](docs/accounting/chart-of-accounts.md#budget)).

## [0.58.0] - 2026-12-05

### Added

- **One-time migration `2028_01_20_000100_trim_stored_values`:** trims names and addresses, e-mail addresses and phone
  numbers, emergency contacts, custom field values (with their unique copy), form answers – plain and encrypted (decrypted and
  encrypted again; unreadable ones are counted and left) – and the names and purposes of bank lines, in blocks of 500 rows.
  A value that would then equal another e-mail address or unique field value is left and reported with the people. Public
  submissions (encrypted, deleted when carried out) and texts of the administration are not touched.

### Changed

- **Spaces, line breaks and invisible characters at the beginning and end of input are removed everywhere** (no-break space,
  zero-width space, byte order mark; text inside a value stays). Livewire switches Laravel's `TrimStrings` off for its
  requests, so the admin interface did not trim: every `TextInput`, `Textarea` and `TagsInput` of Filament now trims what it
  hands over and validates (nothing changes while typing). Portal, public forms, sign-up, REST and MCP keep `TrimStrings`; the
  people import (also Webling), the bank import (name, purpose) and custom field values trim with the same rule. One place
  describes it: `App\Support\Input\TrimInput` ([privacy.md](docs/administration/privacy.md)).
- **Exceptions:** password fields of the admin interface, the HTTP fields `passphrase`, `smtp_password`, `imap_password`,
  `backup_passphrase`, `backup_remote_password` (besides Laravel's `password*`), the texts *then/otherwise* of a template
  condition, and the rich text/Markdown editors.
- **The bank import keeps recognising statements imported before:** the key of a line is built from the texts as before, so a
  file imported again brings no payment twice.
- **The report of an update names what migrations changed in the data** (`App\Support\System\UpgradeReport`): kasmin:upgrade
  prints it, so it is on the upgrade page, on the page at the end of a self-update and in the mail of an automatic update.

### Fixed

- **Changing an existing e-mail address or phone number on the page of a person** gave an error (the suggestion of *by post*
  read the contact as the person), and a new contact on the page of an existing person could switch *by post*; the
  suggestion now follows only the creation of a person.

### Tests

- `TrimInputTest` (admin form incl. contacts and custom fields, the declared exceptions, HTTP secrets, portal, public form,
  REST, MCP, people import, bank import incl. a repeated file, custom fields, anonymisation reason) and
  `TrimStoredValuesMigrationTest` (new installation, plain and encrypted values, unreadable ones, a second run, conflicts of
  e-mail addresses and unique field values, the report of kasmin:upgrade).

## [0.57.0] - 2026-12-03

### Added

- **Rector** with rector-laravel (`rector.php`): PHP up to 8.3, Laravel up to 13 (properties stay properties, no move to
  attributes), dead code, code quality, Laravel code quality and collections. Applied once to `app/`, `config/`,
  `database/`, `routes/` and `tests/` (310 files: typed class constants, first-class callables, `latest()`/`oldest()`,
  `to_route()`, `??=`, removed unused variables, …); rules that change behaviour or only churn are skipped with their
  reason. The CI job *Code style, static analysis, audit* runs `vendor/bin/rector --dry-run`.
- **Accessibility checks** (WCAG 2.2 AA, axe-core via `@axe-core/playwright`) in the GUI tests at phone and desktop size:
  start page, login, code page, sign-up, a public form (also with errors), calendar, the portal of a legal guardian and
  pages of the admin interface. Known exceptions have one place (`EXCEPTIONS` in `tests/e2e/accessibility.spec.ts`);
  there are none.
- **Disallowed calls** (spaze/phpstan-disallowed-calls): debug output, `exit`/`die`, `env()` outside `config/`,
  `eval`/`extract`, program execution, `phpinfo`, `putenv` and starting processes, each allowed only where needed.

### Changed

- **PHPStan level 10** (was 8) with the **strict rules**; the 6,169 errors of the existing code are in
  `phpstan-baseline.neon`, which only shrinks (`reportUnmatchedIgnoredErrors`); new code is checked in full.
- **Contrast of the buttons:** white text on the Kasmin green had 3.4:1 (WCAG AA needs 4.5:1); the button greens of the
  portal and the public pages are darker (5.1:1, hover 6.7:1). The logo keeps its colour.
- Developer guidelines (de/en): Rector and axe-core are part of the CI (no longer *planned*), the PHPStan level, the
  baseline and how it is reduced, the disallowed calls. `ci.md`: what the quality and GUI jobs check, and why the
  fast path keeps the job `tests-docs-only` (the job *Documentation* cannot report the four required test checks).

## [0.56.0] - 2026-12-03

### Added

- **Files over MCP.** Eight new tools hand over the files that were REST only: `download_event_document`,
  `download_invoice_pdf`, `export_event_list` (PDF, XLSX, CSV), `download_event_camp_folder` and `download_camp_folder`
  (the camp folder at once and from the background), `download_receipt` (receipt file of a booking), `download_letters_part`
  (`GET /letters/pdf`) and `download_labels`. Each passes the call on to REST with the same token, so scopes, the switch
  *Health and safety data*, the AI setting of the organisation and the audit log (`list.exported`, `camp_folder.exported`,
  `journal.receipt_viewed`, now with "mcp" as actor and channel) apply unchanged. The file comes as an MCP embedded resource
  (a CSV as text, everything else as base64) after a text with `file_name`, `content_type`, `size`, `encoding` and `uri` (the
  REST address); at most 8 MB – a larger file is refused before it is read into memory, with a hint to REST (an 8 MB document
  over MCP: about 42 MB peak). The routes are gone from `NOT_FOR_MCP` (277 tools). Docs: the file goes to the provider of the
  assistant ([Files over MCP](docs/api/ai-assistants.md#files-over-mcp)).
- **Bell entry of an incomplete bank import.** A bank import stopped at the time limit leaves *Bank import of … incomplete, N
  rows missing* at the bell of who uploaded it; every further upload of the same file updates the number, and the entry is
  removed for everybody when the file is complete. Stored are only the number and a hash of the file with its bank account
  (migration `2028_01_15_000100`, column `notification_events.ref`)
  ([Bank reconciliation](docs/money/payments.md#import-a-bank-statement)).

### Changed

- **BREAKING (MCP):** `download_letters_pdf` answers like the other file tools: the PDF is an embedded resource, no longer a
  `base64` field in the JSON of the text.

### Fixed

- `export_event_list` over MCP now offers all options of the REST export of the attendance list (review of package 05).

### Tests

- `McpFilesTest` (every file tool against REST, CSV as text, refusal without a scope and with one of two, the switch and the
  AI setting for the camp folder and confidential lists, audit as "mcp", size limit with the REST hint, errors of the API),
  file tools in `McpParityTest` (listing by scope, only they hand over files) and `RestMcpParityTest` (walks them as every
  tool), `BankImportBellTest` (lifecycle over two persons, other file and other account, German text, no bank data);
  webhoster suite: a document of 8 MB over MCP.

## [0.55.0] - 2026-12-03

### Added

- **`DELETE /groups/{id}`** (MCP `delete_group`, people:write; a group with roles only with an administrator's token with
  roles:write): a group used by custom fields or forms answers `409` with them (`last`: they apply to everybody afterwards)
  until `confirm=true`; the answer names them the same way.
- **`status_text`** next to `status` in `GET /people/{id}/forms` and `GET /people/{id}/forms/{form}` (*Does not apply*, *No
  longer needed*, …).

### Changed

- **Groups with rules follow every change at once (G3 / 3A).** A change that a rule reads – birth date, anonymisation, a value
  of a custom field, a membership, a registration, a role (also through a group), joining or leaving a group, deleting a group,
  merging duplicates – marks the person, on every way (person page, lists and mass actions, portal, public forms, REST/MCP,
  import, payments, automations). At the end of the action, request or command, after the commit, the groups with rules are
  recalculated for the marked people only, groups with the rule *Member of group* after the groups they name (no circles).
  Many changes in one request (import block, invoice run, season wizard, mass action) are recalculated once at the end; the
  automations of the groups run at once, also after an import. At most 5 s per request (128 MB, 30 s: the import of 2,000
  people stays at 23 s per request); what is left goes to the next call of the cron job, which runs the hourly recalculation
  early. The hourly run stays for dates (birthdays, memberships and roles from/until a date, `today+30`, ended events) and as a
  safety net, and now also goes through the groups in their order. A new group with rules has its members when it is created
  in the admin interface; saving or *Recalculate* takes the dependent groups along
  ([groups.md](docs/people/groups.md#when-groups-with-rules-are-recalculated)).
- **A group that custom fields or person forms are only for can be deleted (G2).** It drops out of their setting; a field or
  form whose last group it was applies to everybody. The delete dialog (also in bulk) names the fields and forms, marks those
  that then apply to everybody and links to the documentation ([groups.md](docs/people/groups.md#deleting-a-group)). Each change
  is logged (`group.deleted_from_settings`).
- **Forms only for groups: "Does not apply" (G9).** A person who was never in the groups of such a form sees *Does not apply*
  (*Gilt nicht*) instead of *No longer needed*, which stays for people who left the groups or reached the age limit.

### Removed

- **BREAKING: guest invitations are gone.** Participants can no longer invite guests from the portal by a personal link: the
  invitation form on the page of a registration, the pages `/guest/{token}` (`public.guest`, `public.guest.store`), the portal
  route `POST /portal/children/{child}/participations/{participation}/guests` (`portal.child.guest`) and the invitation mail
  (*Invitation – organisation*, views `mail.public-guest*`) are removed. External guests register themselves through a public
  form of the kind *Event* in a role meant for them and, when the role names a membership type for the duration of an event,
  are members for the duration of the event ([registration.md](docs/events/registration.md)).
- **BREAKING: the setting *Guests per registration* of an event and the switch *Guests register in this role* of a role are
  removed** – in the event form, in REST (`max_guests` of `GET|POST|PATCH /events` and `/event-templates`, `roles.*.for_guests`)
  and in MCP (`create_event`, `update_event`, the event schema). Clients that still send the fields are not refused; the fields
  are ignored and no longer in the answers. *Two roles for guests* is no longer a reason for 422.
- **BREAKING: the data of the invitations is discarded.** A migration drops the table `guest_invitations`, the columns
  `events.max_guests`, `event_roles.for_guests` and `participations.guest_of_id` (the link of a guest's registration to the
  inviting one); the registrations of guests stay as ordinary registrations in their role. The role template *Guest* stays an
  ordinary participant role. The audit prefix `guest` (action `guest.invited`) and the language keys of the feature
  (`public.guest_intro`, `public.mail_guest_*`, `public.guests`, `public.guests_left`, `public.invite`, `public.invited`,
  `events.errors.no_guests`, `participant_roles.for_guests`, `participant_roles.for_guests_hint`,
  `participant_roles.one_for_guests`) are removed; the template *Alumni / team event* of new installations no longer allows one
  guest per registration.

### Fixed

- Removing people from a group in bulk now recalculates the groups with rules at once (the mass action bypassed it).
- A rule on a custom field that is only for some groups comes after these groups and follows them (recalculating, saving
  the group, the hourly run); deleting the last group of a field recalculates the groups with rules on the field for
  everybody with a value.
- In a call of the cron job the recalculation of groups with rules keeps to the time budget of the call.

### Tests

- `RemoveGuestInvitationsMigrationTest` (an installation with invitations, guests and a membership of a guest's registration:
  the table and the three columns are gone, registrations and memberships stay, the migration runs again without harm) and
  `GuestInvitationsRemovedTest` (routes and pages gone, REST ignores and no longer shows the fields, no MCP tool mentions them);
  the tests of the invitations are removed.

- `RuleGroupsNowTest` (person page, REST for person data, membership, role and registration, portal, dependent groups and
  circles, import once at the end with its automation, REST import, mass action, roles through a group, hourly run for an age,
  after the commit and not in a rolled back transaction, hand-over to the cron job), `GroupDeletionTest` (dialog, bulk, REST
  409/confirm and MCP, members and dependent groups), "Does not apply" in `PersonFieldGroupsTest`; webhoster suite: three groups
  with rules in the import of 2,000 people, and in `FourThousandPeopleTest` 200 and 4,000 changed people at the end of one
  request.

## [0.54.1] - 2026-12-03

### Security (review after the release of 0.52.0)

- **Set-up script: a semicolon in the database name or socket path could add a host.** PDO takes the last `host=` of its
  connection string, so a local host with the database name `kasmin;host=203.0.113.66` (or a socket path with `;host=…`, which
  counts as local) connected to that server – in the 60 minutes after the upload without the access code, with a database of a
  stranger. A `;` in the database server or name is now refused before any connection.
- **Set-up script: rules of an old `.htaccess` came before Kasmin's.** A `.htaccess` left in the folder (e.g. from a CMS) that
  delivers existing files as they are (`RewriteCond %{REQUEST_FILENAME} -f` + `RewriteRule ^ - [L]`) ran first and delivered
  `.env` – checked with Apache. Kasmin's rules now come first, and the `Rewrite…` lines of the old file become comments (also
  `RewriteEngine Off` and `RewriteBase`, which would switch Kasmin's off); other lines such as the PHP version stay. A redirect
  to `https://` in the old file no longer applies (set it at the hoster). An installation made with 0.52.0 and such a file:
  the system status shows `/.env` as delivered (*web protection*) – make the old `Rewrite…` lines in `.htaccess` comments via FTP.
- **The list of Cloudflare is checked more strictly** (hardening): a range that overlaps an internal one (private, loopback,
  reserved) refuses the answer – it would trust the headers of every computer in the own network –, the answer may have at most
  64 KB, and a redirect is not followed.
- **Links on the address of the installation everywhere.** After the login and confirmation mails (0.52.0), the remaining links
  that others get by mail no longer use the host of the request: the notifications of the administrators (a stranger who
  confirmed a sign-up with `Host: evil.example` put that host into the *new sign-up* mail), guest invitations, the mail about an
  expense claim, and the personal login and approval links of queued mails sent by the web cron. The web cron and the command
  line also take the **scheme** of the public address: with `APP_URL=http://…` and `https://…` as public address, mails from
  the command line had `http://` login links.

## [0.54.0] - 2026-12-03

### Changed

- **Top bar of the admin interface:** the entry *Dashboard* is gone from the areas at the top; the **logo** opens the
  dashboard and its text says so ("Kasmin – go to the dashboard" / "Kasmin – zum Dashboard", also as tooltip). On the phone
  the dashboard stays the first entry of the menu with the areas, on a computer the same list stays on the left of the
  dashboard.
- **Global search** from 1024 to 1439 px: a magnifier button next to the bell instead of the field; a click, `Ctrl+K` /
  `⌘K` or the Tab key opens the field over the bar. From 1440 px the field is shown as before. Between 1024 and 1279 px
  the areas show their names without icons.
- **Navigation on the left** (computers): less space above, between the groups and per entry, so that an area with a usual
  number of pages (e.g. *Events*) fits on a 1366 × 768 screen without a scroll bar.
- **BREAKING: the public address is required** (item 5). *Global settings → System → Public URL* must be filled in to save
  the page: `https://` (`http://` only for `localhost`, `127.x.x.x`, `[::1]`, `*.localhost`), optionally a port or folder,
  no user, `?`, `#` or the address of a page (`/admin`, `/install`, `/public` …). The set-up script and `/install` show the
  address they were opened with (corrected by the browser behind a proxy) for confirmation; `/install` stores it, the script
  writes it as `APP_URL`. Installations without one get a proposal (the address an administrator opened the admin interface
  with last, else `APP_URL`), a red line *Public URL* in the system status and one notification (mailed once) until the
  global settings are saved; until then links of commands and the web cron job use the proposal. The public address wins
  over `APP_URL`; the system status names `APP_URL` when it differs. The web cron job now makes the links of its mails with
  the public address instead of the address the cron service called ([system.md](docs/administration/system.md#change-the-basic-settings),
  [installation.md](docs/installation/technical/installer.md#on-ordinary-web-hosting-recommended-way)).
- **The dialog *Create token* has no box *Health and safety data* any more** (item 7): the switch of the token is on exactly
  when `health:read` or `health:write` is ticked; the reading of every area with a write or admin scope is added when the
  token is created (e.g. `finance:sepa` alone becomes `finance:read`, `finance:sepa`).
- **BREAKING (API): `POST /events/{id}/cancel` needs `confirm: true`** (422 without, the message names the consequences);
  `notify` (default `true`) sends the message *Event cancelled*, `dry_run: true` answers with `registrations`, `mails`,
  `letters` and `open_invoices`, and the answer names `mails_queued` and `letters_queued`. MCP `cancel_event` takes the same
  arguments.
- **Cost centres are switched on with a toggle** (item 3): *Use cost centres* is a toggle in the section *Accounting* of the
  global settings like budgets and funds (the button *Switch on cost centres …* at the top is gone); switching it on opens the
  set-up dialog, and only finishing it saves – cancelled, the toggle springs back. Switching off is saved with the page as
  before ([accounting.md](docs/accounting/chart-of-accounts.md#a-new-cost-centre-counts-from-now-on)).
- **Mail test mode on the page *E-mail sending*** (item 6), as a toggle: the address appears only while it is on and is then
  required and a valid e-mail address. An address set before is the toggle switched on; switching off clears it. The yellow
  bar and the warning of the system status stay; changes are in the audit log ([mail.md](docs/communication/mail.md#use-the-test-mode)).
- **Camp folders in the background** (item 8, review 0.49 / 7B, 8B, 9B): a job keeps the ids of its people only while it is
  made, then only their number (a migration clears jobs that ended before); *Make it again* deletes the file of the folder
  before as soon as the new one is ready; deleting an event deletes the files of its camp folders at once
  ([lists.md](docs/events/lists.md#make-the-event-folder)).
- **Saving the key of the installation is on the page *Backups*** (item 9), next to what it is needed for: a backup opens
  safety sheets, IBANs and the passwords of the settings only together with the key. Permissions, the confirmation (second
  factor or code by mail) and the audit log are unchanged; its form posts to `/admin/system/backups/key` (before
  `/admin/system/key`). The system status keeps the line *Save the key* with a link *Save it on the Backups page*, and the
  reminder *Save the key of the installation* says and links the same (open reminders are updated by the next system check)
  ([system.md](docs/installation/backup.md#saving-the-key)).
- **BREAKING: any website may embed the public pages in embed mode; the setting *Websites that may embed public pages* is
  gone** (item 12). Public event pages, public forms (also the answer after sending) and the list of dates with `?embed=1`
  send `Content-Security-Policy: frame-ancestors *` and no `X-Frame-Options`; every other page – administration, portal,
  login, installation, sign-up, system pages, the API, and the same public pages without `?embed=1` – keeps
  `frame-ancestors 'self'` and `X-Frame-Options: SAMEORIGIN`. The setting `embed_origins` is removed from the global
  settings, the settings of the API (`PATCH /settings` with it answers 422 *Not available*, before 422 *interface only*) and
  the stored values (migration). An embedded page always acts as a guest: the session cookie stays `SameSite=Lax` (`none`
  from `.env` is replaced by `lax`). Forms in a frame keep working without it (no CSRF token for `/f/…`; proof of work,
  honeypot and 5 per minute protect them); a sign-up form in a frame is now sent in the whole window (`target="_top"`)
  because its next page needs the session, and documents linked on an embedded event page open in the whole window. *Events
  → Calendar and website* says that any website may embed the list
  ([event-planning.md](docs/events/templates.md#embed-pages-on-a-website), [calendar.md](docs/events/calendar.md#show-the-list-of-dates-on-the-website)).
- **DKIM only where Kasmin signs** (item 10): the mail account chooses *Send through*: *Mail server of the provider (with
  login)*, *SMTP relay without signature* or *direct delivery*. Only the relay and direct delivery show the DKIM fields and
  *Generate DKIM key*, sign the mails and get a DKIM line in the system status, which now reads exactly
  `<selector>._domainkey.<DKIM domain>` and compares it with the public key of the account (red when missing, different or
  no key yet; long records in parts are joined). With the provider (it signs itself) there are no DKIM fields, no signature
  by Kasmin – also not with a key from before – and no DKIM line; the guessing of common selectors of providers is gone. SPF
  and DMARC stay for every way. A migration makes SMTP accounts with a key generated in Kasmin *SMTP relay without
  signature*; the others stay with the provider, their DKIM data kept but unused. Mail accounts are not in the REST API
  ([mail.md](docs/installation/mail-server.md#two-ways-of-sending), [system.md](docs/administration/system.md#read-the-system-status)).
- *Communication → To print*: its introduction is now the explanation of the page (the key `letters.intro` is gone).

### Fixed

- The areas at the top scrolled sideways and *Administration* was cut off (e.g. at 1280 px or with a scaled Windows
  display), and the left navigation of *Events* showed a scroll bar on laptop screens.

### Tests

- GUI test `tests/e2e/admin-nav.spec.ts`: no overflow of the top bar at 1024, 1280, 1366, 1440 and 1920 px, the search
  opens from its button and with `Ctrl+K`, the left navigation of *Events* fits at 1366 × 768, and on the phone the
  dashboard is in the menu (login links `KASMIN_NAV_DESKTOP` / `KASMIN_NAV_PHONE` in the CI job). `AreasTest`: no
  dashboard link among the areas, the logo links to the dashboard, the search button is there.

Feedback round of 2 December 2026.

- `EventCancellationNoticeTest` (numbers, button texts de/en, typed word, notices and letters, REST `confirm`/`dry_run`/`notify`,
  parity in `RestMcpParityTest`), `SearchableFiltersTest` (combobox on the lists page, role falls back, the rule for growing
  selects) and the GUI test `tests/e2e/combobox.spec.ts` (typing, keyboard, tapping on the phone; login links
  `KASMIN_COMBOBOX_DESKTOP` / `KASMIN_COMBOBOX_PHONE`), `CostCenterSwitchTest` (toggle opens the dialog, cancelling springs
  back, saving never switches on), `MailTestModeTest`, `CampFolderInBackgroundTest` (people forgotten, older file deleted,
  files of a deleted event), `SettingsSearchTest` (index of every settings page from the schemas, cache per language and
  version, only pages the person may open, results with page, section and field), `TokenScopeGridTest` (every scope in
  exactly one cell, presets without health data and SEPA, reading added, summary de/en, the dialog stores single scopes),
  `PublicUrlTest` (rules of the address, proposal from APP_URL and the last admin request, red status, one notification,
  required field, web cron links), `PublicUrlInstallTest` and `SetupScriptTest` (detected address, confirmation, refusals),
  `KeyBackupTest` (the form on the page *Backups*, the link of the system status and the reminder, the way back),
  `DkimSigningModesTest` (DKIM fields and action per way of sending, hidden data kept, signing only for relay and direct,
  DKIM line only there with the record compared, DKIM domain, missing key, migration),
  `EmbedFramingTest` (embeddable pages with and without `?embed`, all other pages, SameSite of the session cookie, forms in a
  frame without the session with proof of work and rate limit, CSRF for a POST from another website, sign-up in the whole
  window, migration).

Every page of the navigation says under its heading what it is for.

- `PageExplanationTest` (every page of the navigation and the dashboard has a text in German and English, short, with
  examples, without keys left over; the text stands under the heading before the help link on *Event series*, *New season*
  and *Lists*, in German on a German installation; none on a page of a single record).

### Added

- **Cancelling an event tells the people registered and asks for a typed confirmation** (item 1). The dialog of *Cancel the
  event* names the consequences with the real numbers – registrations (also waitlist and open offers), messages, open
  invoices – and its button says what happens, e.g. *Yes, cancel the event and send 38 e-mails* (*… without sending e-mails*
  when nobody is told); it is only active once **cancel** / **absagen** is typed (checked on the server too). New standard
  mail template *Event cancelled* / *Absage der Veranstaltung* (group *Registration*, routed like every registration mail; a
  migration adds it to installations with the standard texts); a switch in the dialog sends nothing, e.g. when everybody was
  told already. Changing the status in the form or with `PATCH` still sends nothing
  ([calendar.md](docs/events/events.md#cancel-an-event)).
- **Searchable selects** (item 2): the filters *Event*, *List* and *Role* of *Events → Lists* are a combobox – typing filters,
  only an existing entry can be chosen, arrow keys/Enter/Escape and tapping on the phone; the same on *Statistics*, *New
  season*, the preview of a mail template and *Accounting → Reports*. Every select of the administration with growing lists
  (events, groups, series, event and mail templates, forms, public forms, membership types, accounts, cost centres, funds,
  periods, advances) is searchable; a test keeps the rule for new selects ([lists.md](docs/events/lists.md#open-a-list)).
- **The settings search looks on all settings pages** (item 4): the field *Search in the settings* first filters the open
  page as before; when nothing matches there, it lists the matches on the other settings pages (global settings,
  organisation, e-mail sending, newsletter, invoice and accounting settings, deletion and retention) as *Found in: Global
  settings → System – Public URL*, at most 8, each a link that scrolls to the section and highlights the field. The index is
  read from the page schemas (headings, labels, hints, helper texts) once per language and version and cached; only pages the
  person may open are listed. The page *E-mail sending* has the search field now as well
  ([system.md](docs/administration/system.md#find-a-setting)).
- **API tokens: scopes in a grid by area** (item 7): the dialog *Create token* shows the scopes in rows (People, Events, Safety
  sheet / health data, Communication, Accounting, Automations, Administration) and columns Read / Write / Admin, with a row
  *Global / everything*, single scopes to expand, partly set boxes and presets *Read only*, *Website (public dates and forms)*
  and *AI assistant* (the last one also switches MCP on). Writing ticks reading, admin ticks both; unticking reading removes
  the others. Health data and `finance:sepa` are never set by *Global* or the box of a whole area – only on their own, with a
  warning. A summary in plain words follows every tick (*This token may: … It may not see any health data.*). Tokens still
  store single scopes; the REST API is unchanged ([api.md](docs/api/tokens.md#choose-the-scopes)).
- **Explanations under the heading** (feedback round of 2 December 2026, item 11): the list page of every resource and every
  page of its own in the navigation (57 pages) and the dashboard show under their title, in one to three sentences, what the
  page is for, with two examples from different areas – e.g. *Event series*: “A series brings together events that repeat –
  e.g. the summer camp every year or the weekly choir rehearsal.” The link *Help for this page* follows right after it. Pages
  to create, edit or view a record show none. One place for all of them: `PageExplanation` reads
  `admin.explanations.<key>` (the class name without *Resource*/*Page* in snake case) through the render hook of the page
  heading; a page without a text shows none ([system.md](docs/administration/system.md#find-a-setting)).

## [0.53.0] - 2026-12-03

### Added

- **Field type *Year since birth*** (`year_since_birth`) for person forms: a choice of *unknown*, *no* and the years from this
  year back to the birth year of the person, shown as "2010 (Vincent was 3 years old)" / "2010 (Vincent war 3 Jahre alt)";
  stored as the year (`"2010"`), `"unknown"` or `"no"` like *Year or no/unknown*. Checked against the birth year (without a
  birth date: the last 30 years in the portal, 1900 to this year by API). In the form builder (de/en label), in REST and MCP
  form definitions (refused for questions of an event, 422) and answers (a year as a number is stored as text); lists and
  exports show the year.
- **Emergency contacts in the safety sheet** as a numbered list: 1. the legal guardian filling in (fixed, from its profile),
  then further contacts with name, relation, phone and optional e-mail address (help text only: *Optional. Only needed so
  that the person can request access to their data (GDPR) without an ID document.*), *Applies to all my children* with two
  or more children, and *Add more*, which works without JavaScript (the form comes back with one more empty row). Saved
  together with the form; unchanged contacts are not written again.
- **Relation of an emergency contact** as a choice with suggestions and free text (0.44 item 11: *legal guardian,
  grandparent, relative, acquaintance, neighbour*) in the portal, on the person page and in the safety sheet; REST and MCP
  keep a text.
- **List use *Medication*** for text fields: one row per person in the list *Medication*.
- Demo data: every second family has a filled in safety sheet; relations of emergency contacts from the suggestions.

### Changed

- **BREAKING:** the one-click confirmation *Confirm unchanged* is gone, and with it the route
  `POST /portal/children/{child}/forms/{form}/confirm`. The form is always prefilled with the existing information (intro
  "We have prefilled all existing information – please check it and confirm." / without answers "Please fill in the form,
  check your information and confirm it at the very bottom.") and confirmed with the button at the bottom; the summary by
  e-mail stays.
- **BREAKING:** default safety sheet: *Severity of the allergy* removed; *Permanent medication* is one free text (type
  `textarea`, list use `medication`) instead of a repeatable group; *Tetanus* and *TBE* use *Year since birth*; *Other notes
  for this year* becomes *Other important information you would like to tell us* and is carried over. The form *Emergency
  contact and health* of the template *Club without children* gets the same medication and information fields.
- **Update:** an existing safety sheet (or club form) that is still exactly as installed – German or English, every country
  variant, also when only the form's own settings were saved again in the form builder – gets these changes and a new
  version; an edited form stays as it is. Stored answers stay; the latest answers of
  every person are adapted in place: medication rows become lines ("Inhaler, Dose: 2 puffs, Time: mornings"), a severity is
  added to the allergies text, a note given "for this year" before the update is not prefilled after its period.
- A form definition saved into an existing form (`PUT /forms/{form}/definition`, MCP, import in the builder) checks its
  questions against the kind of that form, not the kind named in the file: a definition claiming *person* can no longer
  put a year since birth into questions of an event, nor one claiming *registration* a custom field into a person form.
- When the safety sheet shows a contact entered both for all children and for this child only once, saving the sheet keeps
  the child's entry (with its own e-mail address and note) instead of deleting it.
- An answer to a question removed from the form no longer counts as a change when the form is saved (no "changed" entry, no
  notification).
- Mail templates *Fill in the safety sheet* and *Yearly confirmation of the safety sheet*: the standard text no longer
  promises one click but asks to check and confirm the prefilled information (standard version 11; existing templates are
  not changed, the template editor offers the new standard).
- Documentation: [Forms](docs/events/forms.md) (year since birth, emergency contacts on the safety sheet, confirmation, update
  to package 02c), [Children and their legal guardian](docs/people/families.md#emergency-contacts),
  [Data protection](docs/administration/privacy.md) (de/en).

## [0.52.0] - 2026-12-03

### Added

- **The installers ask for the mail server and test it.** `/install` and `kasmin:install` ask for the SMTP data (host, port,
  TLS or STARTTLS – never unencrypted –, user, password, sender address and name), log in to the server and send a test mail
  to the first administrator **before anything is installed**; a failed test names the step and the answer of the server and
  brings the form back (never with the password), or is skipped knowingly with a warning. The data become the mail account and
  the sender of *E-mail sending*, the password encrypted. Before, the mail with the first login link went nowhere on web
  hosting. Without a mail server the page after the installation says how to set one up in `.env`. Direct delivery without
  SMTP is not offered there: it cannot be checked reliably, and login mails need SMTP.
- **The set-up script can take the mail server already** (form and `--smtp-*` options): it tests it with a small client of its
  own (certificate checked, `AUTH PLAIN`/`LOGIN`) before downloading and writes it to `.env` as `KASMIN_MAIL_*`; `/install`
  shows it, tests it again and removes the lines after the installation. After an error the form of the script keeps what was
  entered (never a password).
- **System status: *Memberships at the same time*** – people whose memberships overlap (from older versions), with their
  memberships and a link, and a system notification for the administrators; nothing is changed by itself. The update notes how
  many it found.
- **A login link in a browser where somebody else is logged in** shows a page instead of being ignored: "This login link belongs
  to Robin Example; Kim Example is logged in in this browser." It shows the code of that login mail to type into the browser that
  asked for it, and a button *Log in here in this browser instead* (POST with the form token) that logs the other person out
  (session and remembered device end, the cookie is replaced) and logs in the person of the link. Showing the page uses nothing;
  the same person already logged in simply goes on. For login links and links in other mails (limited, without a code). Audit
  `login.link_other_person_shown`, `login.switched`, `logout` (reason `switched`).
- **The confirmation mail of a sign-up carries a code too**, like the login mail: in the subject ("Confirmation code RZN-FR6
  and confirmation link for demo.example.org") and in a large block, valid only in the browser that signed up (five wrong codes
  for an address close the entry for 30 minutes); the link works anywhere. The page after the form says "Please confirm your e-mail address …
  You have to *either* click the link in the e-mail *OR* enter the code here." with the code field below – the same page when
  the address was known. A sign-up through the API gets the link only.
- **Until when a device stays logged in:** *Where you are logged in* (portal, *My data*) shows it for every device, also for
  remembered devices whose browser was closed.
- **No access code in the first 60 minutes with a local database.** `kasmin-setup.php` installs without the code from
  `kasmin-setup-code.php` when it is called within 60 minutes after the upload (modification time of the script) **and** the
  database is local: `localhost`, a Unix socket, `127.0.0.1`/`::1`, a private (10/8, 172.16/12, 192.168/16, fc00::/7) or
  link-local (fe80::/10) address, an address of the web server itself, or a host name whose every IPv4 and IPv6 address is one
  of these. Otherwise – later, another public address, a mixed or an unresolvable name – the code is needed as before (with its
  delays), and the page explains in plain words which host and addresses, why that is a risk, what counts as local and where the
  code is ([Common installation problems](docs/installation/troubleshooting.md)). Without the code a host name is tested at the
  address that was found local (no second DNS answer).
- **The one-time token is handed over to /install by itself:** the script sends it in a POST request to the new route
  `/install/handover`, which keeps it in the session and opens `/install` – never in an address (access log, history,
  Referer). The token page sends a typed token the same way.
- **Unix sockets** as database host (a path, in the script and with `--db-host`), written to `.env` as `DB_SOCKET`.
- **The script warns on servers that ignore .htaccess** (nginx, Caddy, lighttpd, IIS) and installs there only after a
  confirmation; it refuses a folder below another website (Kasmin needs a domain or subdomain of its own).
- New page **Common installation problems** / *Typische Probleme bei der Installation* (`docs/admin/installation-problems.md`).
- **Global settings → Proxy:** *Running behind a proxy?* and the kind – Cloudflare, nginx, Apache (mod_proxy), Caddy, Traefik,
  HAProxy, other reverse proxy – with a short explanation (which headers, what the proxy must send, link to the
  documentation) and, for a local proxy, its addresses (IP addresses or CIDR ranges, at most /8 or /16, at most 50). Kasmin
  trusts exactly the headers of that kind (Cloudflare: `CF-Connecting-IP` and `X-Forwarded-Proto`; nginx: `X-Forwarded-For` or
  `X-Real-IP` and `-Proto`; Apache: `-For`, `-Host`, `-Proto`; Caddy, Traefik: `-For`, `-Proto`, `-Host`; HAProxy: `-For`,
  `-Proto`; other: `-For`, `-Proto`, `-Host`, `-Port`), and only from the addresses of the proxy; a scheme, host or port with
  several values counts with its last one. Changes are audit-logged (`settings.proxy_changed`, old and new values). Not
  available in REST and MCP (422, like the public address). New language file `proxy`.
- **The address list of Cloudflare** is fetched by the new cron task `kasmin:proxy:check` (hourly; the list once a day from
  `api.cloudflare.com`, at once when Cloudflare is chosen), checked (only ranges, none wider than /8 or /16, at most 200) and
  stored with its date; a failure keeps the last list. Without a list no header of Cloudflare is trusted.
- **Checks of the setting**, once a night (addresses of the audit log and the sessions of the last day) and at the login of an
  administrator: requests through Cloudflare without the setting, Cloudflare chosen but no request through it for a day, the
  list of Cloudflare missing or older than 3 days. Each is a system notification (mailed once), a yellow notice on every page
  of the admin interface for administrators and a line in the system status until it is fixed; it resolves itself.
- **System status:** the line *Reverse proxy* (kind, addresses, trusted headers, the list of Cloudflare, `KASMIN_TRUSTED_PROXIES`).
- **A web cron call through Cloudflare** runs at most 90 seconds (Cloudflare ends a request without an answer after 100
  seconds); its answer says `"source":"proxy"`. The measured budget is unchanged.
- **The set-up script** counts wrong access codes per visitor behind Cloudflare: `CF-Connecting-IP` only for a request from a
  range of Cloudflare, which it fetches when needed and keeps a day in `kasmin-setup-cloudflare.php` (deleted at the end).

### Changed

- **BREAKING: at most one membership per person on any day, whatever its type.** Adding a membership of another type while
  one runs on its first day is a change of the type: the running one ends the day before (message on the person page, the old
  membership with its new `ends_on` in the answer of `POST /people/{id}/memberships`, audit `membership.type_changed`). The
  same type again, a membership that begins on or after the new first day and every correction (`PATCH`) that would overlap
  another membership are refused (422, field `type`). Before, memberships of different types could run at the same time. One
  rule for the admin interface, REST and MCP, the import (a change of the type there is undone by a rollback; a conflict is a
  message of the row) and the application forms (a member of any type gets no second membership from a form).
- Memberships for the duration of an event are not made on days another membership covers (of any type; before: of the same
  type); a yearly membership that begins during an event ends the one of the event the day before; a moved event checks its
  registrations again (a member on the new first day needs none).
- `kasmin:install` asks for the mail server in a terminal: scripts that run it with a terminal and without the new options
  get one question more (`--no-mail` skips it).
- **BREAKING: a portal login is remembered for 30 days from the last use, not 400 days from the login.** Every use starts the
  30 days again (at most one renewal per device and day, with a new secret in the cookie – rotation; a device stays logged in 29 to
  30 days after its last use). Every remembered device has its own row (`remembered_devices`, only the hash of the secret):
  *Log out* ends only the device it is pressed on (before: every remembered device of the person), *Log out everywhere else*, the
  emergency lock, anonymising and merging end all. Administrators and logins with links from mails are never remembered, as
  before. Devices remembered by an older version are taken over at their next use with 30 days.
- **Confirming a sign-up logs the person in** (link or code) and leads to the portal, instead of a further login link page; the
  usual rules apply (minimum age, lock, administrators never remembered). Confirmed with the link where somebody else is logged in:
  the address is confirmed, then the page of a link elsewhere ("This confirmation belongs to …") with a code for the browser
  that signed up and *Log in here in this browser instead*.
- **BREAKING: the login code is in the subject of the login mail and works only in the browser that asked for it.** Subject
  "Login code RZN-FR6 and login link for demo.example.org" (host of the public address), in the body a large code block with
  where to enter it. The same code typed into another browser is refused ("requested in another browser", not counted as a
  guess); the link works in every browser. Login mails nobody asked for in a browser (sent by the administration, a child's
  first login set up by a legal guardian, a sign-up through the API) carry only the link. REST and MCP use API tokens and are
  not affected. The login mail is a view with texts of the language files (new keys), not a stored mail template, so no
  template of an installation is changed.

Simple installation on web hosting: upload the set-up script into the empty folder of the domain, open it within 60 minutes,
done – no access code with a local database, no "/public" in any address, /install opens by itself.

- **BREAKING: Kasmin is unpacked into the folder of the set-up script** – the folder the domain points to – instead of a
  folder `kasmin/` next to it; the browser form has no target directory any more. The root `.htaccess` passes every request
  internally to `public/`; pointing the domain to `public/` stays possible (expert option, the way for nginx). The folder must
  be empty except the script, its code file and what hosters put into a new folder (`.well-known/`, `cgi-bin/`, `.user.ini`,
  `php.ini`, `.ftpquota`, `error_log`, a placeholder `index.html`/`index.htm`, a `.htaccess` whose lines are kept above
  Kasmin's rules). Download and unpacking use a working folder inside the target, removed at the end and after errors (no
  longer the temporary folder of the server); the package's `.htaccess` is moved in first.
- **BREAKING: the script always deletes itself and `kasmin-setup-code.php`** after unpacking, and ends its session (the box
  *Delete this setup script afterwards* is gone). It no longer shows the address with the token.
- **System status, *Files outside public/*:** the error now says that the web server ignores `.htaccess`, names both ways out
  (domain to `public/`, or the nginx configuration) and links the new page (new language key `system.web_protection.ignored`).
- The command line (`--target`) says to point the domain to the target folder (or `public/` on nginx); it needs no code.

Kasmin behind a reverse proxy or Cloudflare: the real address of the visitor for limits, audit log and login notices – from
the headers of the chosen kind of proxy, and only from its addresses.

- Laravel's `TrustProxies` middleware is replaced by Kasmin's: the setting and `KASMIN_TRUSTED_PROXIES` are combined (the
  setting decides the headers, the variable adds addresses; without the setting the variable works as before). The variable is
  now read through `config('kasmin.trusted_proxies')` and accepts `PRIVATE_SUBNETS`; entries that are no addresses are ignored
  and named in the system status. The settings are compiled into `storage/framework/kasmin-proxy.php`, so a request needs no
  database query for them.
- Documentation: new section *Reverse proxies and Cloudflare* in [Hosting](docs/installation/technical/requirements.md#reverse-proxy) (de/en);
  [Docker](docs/installation/docker.md#good-to-know): the image has no web server in front of PHP, how to name the proxy;
  [System](docs/administration/system.md#read-the-system-status): the new status line and warnings.

### Fixed (review before the release)

- **Set-up script, simple install:** the addresses of the host name of the site (`Host` header) no longer count as addresses
  of the web server. On a server that answers for any host name, a stranger could send a name of their own that leads to the
  server and to their database, and install Kasmin without the access code with that database.
- **Proxy, Cloudflare in front of a proxy of `KASMIN_TRUSTED_PROXIES`:** `CF-Connecting-IP` counts only when that proxy got
  the request from Cloudflare (the last address in `X-Forwarded-For` is one of Cloudflare's). Before, anybody who reached the
  proxy past Cloudflare could claim any address (limits of logins and forms, audit log); such a request now counts with the
  address of the proxy and not as one through Cloudflare.
- **Proxy, nginx:** with both `X-Forwarded-For` and `X-Real-IP` that name different visitors (one of them sent by the browser
  past an nginx that sets only the other) the address of the connection counts, instead of the header of the browser.
- **Links in login and confirmation mails** (login, sign-up, public forms, a new address) are on the address of the
  installation (`public_url`, else `APP_URL`) instead of the host the request named. On a server that answers for any host
  name, a stranger could ask for the login mail of somebody else with a `Host` header of their own: the link with the token
  (and, since 02b, the host in the subject) led to their server.
- **Sign-up codes:** five wrong codes are counted per address over all its sign-ups, not per sign-up – before, signing up the
  same address again gave five more guesses each time (the login code counts per person in the same way).

## [0.51.0] - 2026-12-03

Faster test runs on MariaDB/MySQL (review 0.47 / 2B).

### Changed

- **Tests: a snapshot of the schema per test process.** The first `migrate:fresh` of a process runs the migrations, every later
  one replays what they built (statements of every table and index, every row) – 2.6 s instead of about 26 s on MySQL. The
  installer, upgrade and hook tests keep the real migrations. Whole suite on MySQL 8.4: 25 min 42 s → 23 min 1 s; MariaDB 11:
  11 min 33 s → 10 min 47 s ([ci.md](docs/development/ci.md#tests)).

Cron job: follow-ups of review 0.48 (5B, 7A, 8A).

- **The measured budget of a cron call is never below 20 s** (was 10 s). A hoster that stops calls before 20 s (or a
  `max_execution_time` below 20 s that cannot be lifted) does not meet the minimum requirement of 30 s: the system status shows
  a red line *Cron job: the hoster stops calls too early* with a text to forward to the hoster (address without the token), and
  administrators get a system notification; both disappear when a later measurement finds 20 s or more.
- **Only real stops start a new measurement.** A call gives signs of life while it works (every 10 s while a task runs as its
  own PHP command, and whenever a task in the call asks for its remaining budget); a call counts as stopped by the hoster only
  when its budget has ended and it was silent for 90 s. A long single task no longer triggers a measurement.

### Added

- **Wrong PHP for the command line detected.** Once a day (and when its path or the PHP of the call changes) the cron call asks
  the `php` it would start for its kind and version; another version than the call itself, `php-cgi` or no answer → the tasks
  run in the call itself (as without `proc_open()`) and the system status warns (*Cron job: PHP for the command line*), with the
  fix `PHP_BINARY=<path>` in `.env`. Before, every task failed with such a PHP. `php-cgi` (which knows no `-r`) is recognised
  by its `-v`; a `PHP_BINARY` that is no program is named in the warning; a PHP that did not answer at all is asked again
  after an hour; the warning disappears when the tasks run in the call for another reason (no `proc_open()`,
  `KASMIN_CRON_MODE=in_process`).

## [0.50.0] - 2026-12-02

### Added

- **Help links in the portal.** Every page of the portal shows a small link *Help for this page* next to the logo that
  opens its page of the new portal handbook in the documentation of the installed version, like the admin pages
  (`Docs::PORTAL_PAGES`, `Docs::forPortalRoute()`); a test makes sure every portal route has a page in English and German.
- **`compose.yaml`** in the repository: Kasmin with MariaDB 11, a certificate from Let's Encrypt and the passwords of the
  database and the mailbox as Docker secrets – `docker compose up -d`, then `/install` with the token from the log.

### Documentation

- **Getting started** (`docs/getting-started`, German `docs/de/getting-started`), the first section of the documentation:
  what Kasmin is and what it needs; the installation on web hosting with the set-up script step by step (upload, access
  code, unpack, domain, mail server for the first login, `/install` with its token, cron job); the installation with
  Docker with every line of `compose.yaml` explained; the first login (`/admin` and `/portal`, checking the mails, the
  system status, saving the key); the first setup with text diagrams – the difference between a membership type and a
  group, the first member, an event series and an event with price and places, a registration form with the consent to the
  cancellation conditions, a public form and sending its link.
- **Portal handbook** (`docs/portal`, German `docs/de/portal`) for legal guardians, participants, members and the team, in
  simple language: logging in, my data, children, registrations, forms and safety sheet, emergency contacts, invoices and
  payments, expenses, the team page, messages, copy and deletion of the own data, public forms (and which need
  JavaScript).
- The admin pages that describe the portal link to the handbook; *Docker* points to `compose.yaml`; *Events* names the
  sign-up form instead of `/register`. The documentation check and `DocsGermanTest` require the German counterpart for
  `getting-started` and `portal` as for `admin`.

## [0.49.0] - 2026-12-02

Camp folder in the background (review 0.48 / 1A).

### Added

- **Camp folder in the background, in blocks.** The camp folder of more than 30 participants is made like the letters PDF
  (0.46): blocks of 30 children, each a PDF of its own in the private storage, joined into one file at the end (`PdfJoin`).
  The blocks are made by the lists page (it asks every 5 seconds while it is open), the cron job (`kasmin:continue`) or
  `POST /camp-folder/jobs/{id}/continue`, each within the time budget of its request and with the rights of who started it
  (safety data of the event; for a token `events:read` + `health:read` with the switch for health data). One camp folder per
  event at a time (a double click, a second person or the API get the running one); the people are taken when it starts (ids
  only). The file is private, downloaded only by who may see the safety data of the event, deleted after 24 hours (the job
  after 30 days); a block stopped three times without an end fails the job and its files are deleted; anonymising a child ends
  the camp folders with their page at once. The bell tells the starter and who asked as well: "Camp folder ready: Summer camp 2027,
  300 pages – download" or that it failed. Every download is in the audit log (`camp_folder.exported` with event, job and
  pages, no values). Measured with 128 MB: about 3 s and 49 MB per block of 30 children; 300 children = 10 blocks.
- **REST:** `POST /events/{event}/camp-folder/jobs` (`201` done, `202` running, `422` nobody takes part),
  `GET /camp-folder/jobs/{job}`, `POST /camp-folder/jobs/{job}/continue`, `GET /camp-folder/jobs/{job}/download` (`409` while
  it is made or failed, `410` after it was deleted). **MCP:** `start_camp_folder`, `get_camp_folder`, `continue_camp_folder`
  (only with `health:read` and the AI processing of all data); the file itself is not handed over MCP until 0.53 (268 tools).
- Webhoster suite: the camp folder of 300 children in 10 blocks – start, every block by the cron job, joining, download, and
  the same with the time budget of a request (17 s for six blocks) – every request within 128 MB and 30 s; the page of one
  child.

### Changed

- **The camp folder no longer needs 256 MB.** With blocks of 30 it works with 128 MB like every other function: the greyed-out
  button and the line *Camp folder* of the system status (0.48) are gone; a server that does not let Kasmin take more memory
  is no warning any more ("every function works with 128 MB"). `public/.user.ini` stays in the package as room for large
  exports and reports (it is only an upper limit, and an update would not remove it anyway).
- **BREAKING:** `GET /events/{event}/camp-folder` and `/admin/events/{event}/camp-folder` give a whole camp at once only up to
  30 participants (one block); for more `422` with `"error": "too_large"`, `"participants"` and `"limit"` – start it in the
  background instead. The page of one participant (`?person=`) always comes at once. The `503` `"memory_limit"` of 0.48 is gone.
- Print jobs are one engine for every kind of PDF in the background (`PrintJobKind`): the camp folder says only what is its
  own (rights, blocks, file name, notification). The letters endpoints, the page *To print* and its download never show a
  camp folder (`404`/`403`).

### Fixed (review before the release)

- Anonymising a **legal guardian** now ends the camp folders with the pages of their children at once, as for the child
  itself: every page names the legal guardian with phone and e-mail (and their emergency contacts), which stayed in the
  finished file for a day and on the blocks of a running one.
- A database error that comes **wrapped** (e.g. from the template of a block as a `ViewException`) no longer puts the SQL with
  its values into the error of a print job (lists page, *To print*, REST, MCP): only the SQLSTATE, as for any other database
  error of a block (letters PDF and camp folder).

## [0.48.0] - 2026-12-02

Cron, import, memory: decisions of the review of 0.45 (1A, 2B, 5, 7A, 11B, 13B, 14B) and of 0.47.2 (1B, 5B, 6B).

### Added

- **One time budget per call of the cron job, measured at the hoster.** All tasks of a call share one budget instead of 20
  seconds each (a call took 40–50 s before). Once a day, in a quiet call, Kasmin waits after the tasks – without load – and
  notes the time every second; if the hoster stops the call, the next one reads how long it lived and takes that minus 10 %,
  rounded down, never below 10 s. The waiting stops at 80 % of the time between two calls (every 5 minutes → 240 s, at most 5
  minutes), which is then the budget; 25 s until the first measurement; below a `max_execution_time` that cannot be lifted.
  Measured again at once when a call ended without finishing, and with **Measure now** on the system page; one measurement at
  a time. The web cron answers before it measures – with PHP-FPM and with Apache `mod_php` (length of the answer,
  `Connection: close`). Tasks start in turns (the next call starts
  with the task the last one could not start), the release check and the automatic update always first; a task starts only
  while 5 s are left. The system status shows where the budget comes from ("the hoster stops a call after 33 s → budget 29 s"),
  the measurements, `max_execution_time` of the cron call and how the tasks run; every change of the budget is in the audit
  log (review 0.45 / 13B). Kasmin's own runner (`App\Support\System\Cron`, tasks in `CronTasks`) replaces the events of
  Laravel's scheduler; `schedule:run` and the web address stay the same.
- **Camp folder: `public/.user.ini` with `memory_limit = 256M`**, part of every package. The camp folder is the one function
  that needs 256 MB; where the limit stays below and cannot be raised, its button is greyed out with the reason and a link,
  the system status warns, and `GET /events/{event}/camp-folder` (new, `events:read` + `health:read`) answers `503`
  `"memory_limit"` instead of breaking off. One person's page works with 128 MB (review 0.45 / 5).
- **One import of people at a time:** while one runs, the import page shows "An import is running (block x of y)" with its
  progress instead of the form; REST, MCP and the command line refuse a second start with `409` `"import_running"`
  (review 0.45 / 14B).
- Webhoster suite: a web cron call without `proc_open()` with an import of 2,000 people and 100 mails waiting keeps to its
  budget of 20 s (20.3 s, 36 MB of 128); the camp folder of 100 children in 256 MB, refused at 128 MB.

### Changed

- **Web cron without `proc_open()`:** the tasks run in the call itself, one after the other, within the budget – before, only
  the heartbeat ran and the status said OK while no mail went out. A task that fails leaves no transaction open for the
  others; from half of `memory_limit` the remaining tasks wait for the next call. The status says which way the tasks run
  (review 0.45 / 1A).
- **Import of people:** a deadlock or lock wait timeout of the database in a block starts the block again up to three times
  before the import fails (review 0.45 / 11B).
- Installations that never chose the time of the automatic update move from 04:00 (stored by 0.47.2) to 05:00; a time an
  administrator saved stays (migration `2027_12_20_000100`, review 0.47.2 / 1B).
- The setup script says what to do when it refuses a database value: change the password (or name) in the database
  administration of the hoster, then run the setup again (review 0.47.2 / 5B).
- The update hook names every failed check of GitHub in `github` (HTTP error, no answer, an answer that is no list, a check
  running at the same moment), not only a reached rate limit (review 0.47.2 / 6B).

### Fixed

- An import block that failed inside another transaction kept the message of the database (with the values of the row) as
  its error; now only the code, as everywhere else.

### Documentation

- Hosting (de/en): the whole cron job – every task with its purpose and rhythm, one call with its shared budget (text diagram),
  how the budget is measured with examples, with or without `proc_open()`, and **"Without a cron job Kasmin does not work"**;
  the camp folder and its 256 MB (`.user.ini`, when it does not work); which parts of the portal and the public forms need
  JavaScript (self-registration and e-mail fields, "None / text", "Person → another person"; review 0.45 / 2B), also in the
  minimum requirements.
- Import (de/en): a rollback after a long import overwrites changes made between the blocks (review 0.45 / 7A); one import at
  a time; deadlocks. System status, API, installation and upgrading (de/en) updated.

## [0.47.2] - 2026-12-02

Decisions of the review of 0.47.1 and fixes of the review after it.

### Changed

- **GitHub is asked for new versions once a day, right before the automatic update.** Instead of once per hour, the cron
  job asks a few minutes before the time of the automatic update – 20 minutes before plus an offset of 0 to 14 minutes that
  is fixed per installation (so installations behind the same address of a hoster do not all ask in the same minute) –,
  and the automatic update right after it works with a fresh list. A failure is tried once more an hour later, then not
  before the next night; an installation that never asked asks at the next run. *Check for updates* and the update hook
  still ask at once. The system status names the next check (*Next check at … (once a day, shortly before the time of the
  automatic update, 05:00)*), and the setting of the time says that it is also the time of the check.
- **The time of the automatic update is 05:00 for new installations** (before 04:00). An existing installation keeps the
  time it had.
- **The update hook always asks GitHub.** `POST /system/hooks/update` asks for the list with every call (counted; before
  at most once a minute), so a release published a minute ago is found even if the cron job asked just before. Only a
  reached limit of GitHub stops it; then it uses the list of the last check, and the answer says so in `github`.
- **An old database server is a red error with a notification.** MariaDB before 10.11 or MySQL before 8.4 – no security
  updates, and the self-update installs nothing newer there – is now an error in the system status instead of a warning,
  and the administrators get a system notification with the message for the hoster (mailed once, resolved once the
  server is new enough).

### Security

- **The set-up script asks GitHub only after the right access code.** Before, every call of the page loaded the release
  list – also a stranger's, using up one of the 60 requests per hour that GitHub allows the IP address the customers of a
  hoster share. The code is now a step of its own; it opens the page in the browser (with a new session id) for 30 minutes,
  and only as long as the code is the current one: a new code (the file of the code deleted) closes it.

### Fixed

- **A database password with a backslash broke the set-up.** The set-up script wrote it so that `.env` could not be read,
  and Kasmin did not start. Every value is now written as it is.
- **The set-up script refuses database data that Kasmin would read differently** – line breaks and other control
  characters, `true`, `false`, `empty`, `null` and a value in matching quotes (Laravel reads them as other values) –
  before it connects to the database; before, the check passed and Kasmin then could not connect (error 500).
- **The mail of the automatic update names what it changed in `.env`.** The finish step had already changed the file, so
  the mail never listed it.
- **An answer of GitHub that is no list no longer empties the list of versions** (e.g. the login page of a proxy of the
  hoster); it counts as a failed check, and the last list stays.
- **The page *To print* no longer checks every old letters PDF with a query of its own** – also those of other people, on
  every poll while a PDF is made; one query for all, also for the buttons *Mark as printed* of its lines.

## [0.47.1] - 2026-12-02

Decisions of the reviews of 0.46 and 0.46.2.

### Dependencies

- Updated through Dependabot (#184): Composer minor and patch updates (3 packages), vite 8.4.0, and the GitHub Actions
  `actions/checkout` 7, `actions/setup-node` 6, `actions/upload-artifact` 7, `docker/build-push-action` 7.4.0 and
  `docker/metadata-action` 6.2.0 (Node.js 24).

### Security

- **Error details in production are an error with a notification.** `APP_DEBUG` switched on in production (or on any
  address other than this computer) shows the details of every error – with SQL and data of people – to everybody. The
  system status now shows a red error instead of a yellow warning, and the administrators get the system notification
  *Error details are switched on (APP_DEBUG)*, raised by the hourly check and mailed once until it is switched off.
- **The one-time token of `/install` is removed from `.env` after the installation.** The web installer removes the line
  `KASMIN_INSTALL_TOKEN` right after installing (and deletes `install-token.txt`, as before); an installation of 0.46.2 to
  0.47.0 loses the line with its next update. Every other line of `.env` stays as it is.
- **The set-up script can no longer be locked by others.** Until now 5 wrong access codes of anybody locked the script for
  everybody until the code file was deleted via FTP. Every wrong code is now answered after a delay – 2 seconds, one more
  for every further wrong code of the same address within an hour, at most 10 – counted per address as a short hash; the
  right code is answered at once. Waiting holds a PHP worker, so an address waits only once at a time and at most 3 wrong
  codes wait at the same time; the others are answered at once – many wrong codes at once cannot hold all PHP workers of
  the web space (review before the release).
- **"A booking failed" names no person.** The system notification, which is also part of the mail digest, names the
  document only by its kind and number or date (*the payment of 01.03.2027*, *the expense claim no. 42 of 01.03.2027*) – no
  payer, no person of an expense claim and not its purpose. The page *Periods* (*Book missing documents*) still shows the
  name.

### Changed

- **Updates fix the old log defaults in `.env` themselves.** In production the finish step of every update (self-update,
  automatic update, *Upgrade now*) changes `LOG_STACK=single` to `daily` and `LOG_LEVEL=debug` to `warning` – only these
  exact old defaults, never another value – without a shell. Only those lines change, the file is replaced in one step with
  its permissions, a second update changes nothing, and the report of the update names the change (page, mail of the
  automatic update, audit log, log). If `.env` cannot be written, the report says so and the warning *Log* stays.
  Review before the release: the new file gets the permissions of `.env` before the secrets go in; a linked `.env` stays a
  link, a read-only one is left alone, one of another user or group is written in place; changes run under a lock; a
  pattern that fails (very long lines) never writes – before, it could have emptied the file.
- **GitHub is asked for new versions at most once per hour.** Only the cron job asks, with one request for the whole
  list, also after a failure – until now a failed request was not remembered, and on a host whose shared IP address had
  used up GitHub's 60 requests per hour the automatic update asked every minute. The headers `X-RateLimit-Remaining` and
  `X-RateLimit-Reset` are read: when the limit is reached, nobody asks before its reset. The system status shows the new
  item *Update check (GitHub)* with the requests of the last 24 hours and the next check, and the warning *GitHub limit
  reached (IP address shared with other customers of the hoster), next check at …*. *Check for updates* and the update hook
  ask once more – counted, at most once a minute, never while the limit lasts. Pages never ask GitHub any more. A reset
  more than an hour away (GitHub counts per hour; the clock of the server is wrong) counts as one hour, and a last check
  stored in the future (the clock was set back) is not waited for (review before the release; also in the set-up script).
- **The set-up script keeps the release list for 10 minutes in the PHP session** (never in a file) and asks GitHub at most
  once per call; when GitHub's limit is reached it says so with the time it ends instead of *GitHub is not reachable*. The
  session has a cookie of its own (`kasmin_setup`: HttpOnly, SameSite=Strict, Secure over HTTPS, strict session ids).
- **An old database server gets a message for the hoster.** The self-update still refuses new versions on MariaDB before
  10.11 and MySQL before 8.4, now with a text to forward or to show as a screenshot: server and version, the minimum, why
  (no security updates; for MariaDB before 10.10 the known error with time stamps) and that the hoster has to upgrade the
  server or offer a newer database. The update page shows it in a red box, a refused automatic update mails it, and the
  system status shows the same text (de/en). Without a `requirements.json` the minimum of the installed version counts.

### Fixed

- **Letters PDF: "Mark as printed" stays after the file was deleted.** A finished letters PDF whose letters were not marked
  disappeared from *To print* with its file after 24 hours; marking was then only possible in the list. The line now stays
  without the download, with the button and a short note, until it is pressed, until no letter of the file waits any more,
  or for 30 days. REST and MCP say the same: `file_available` and `awaits_marking` in the status of the job, and the `410` of
  the download names `POST /letters/jobs/{id}/printed`.

## [0.47.0] - 2026-12-02

Technical release: release flow, CI and development guidelines. Nothing changes for installations.

### Changed (development)

- **Release flow until 1.0: feature branch → `main` → tag.** The maintainers branch from `main`, open a pull request to
  `main` whose last commit sets `VERSION` and the date in this changelog, and tag the merge commit `vX.Y.Z`. No release
  pull request from `develop`, no pull request back to `develop` and no `-dev` version any more: after every stable
  release the new workflow *Update develop after a release* fast-forwards `develop` to the tag (with the `GITHUB_TOKEN`,
  which starts no other run) or, if `develop` has commits of its own, opens a pull request `main` → `develop`. `develop`
  stays the branch for contributions from outside (pull requests to `develop`) and, from 1.0, the way of every change:
  feature → `develop` → development releases → release to `main`. Described in `docs/development/versioning.md`,
  `CONTRIBUTING.md` and `CLAUDE.md`.
- **CI once per commit.** Pull requests to `main` and to `develop` run every check with the small test matrix (PHP 8.3,
  the oldest supported, and 8.5, the PHP of the Docker image, × MariaDB, MySQL; PHP 8.6 stays experimental and runs only
  in the full matrix); a push to `develop` runs everything with the full matrix. A push to `main` and a tag no
  longer repeat the tests their pull request ran: they build and publish the Docker image, scan it (Trivy) and write the
  badges – the coverage of `main` comes from the run of its pull request. The weekly run keeps the full matrix with
  MariaDB 10.11 and now also runs `npm audit --audit-level=high`. Coverage is measured with PHP 8.3 and MariaDB 11, so
  every pull request has it. Pull requests to other branches get no CI. See `docs/development/ci.md`.
- **Packages only for tags and `develop`.** *Release packages* builds the release of a tag `vX.Y.Z` and the rolling
  development release `dev-develop` (on every push to `develop` and by hand), no longer a `dev-<branch>` pre-release for
  every pushed branch, so the development mode of the set-up script offers `develop` only (docs *Installation*,
  de/en). A stable tag must be on `main` and match `VERSION` and its changelog section, otherwise no package is built
  (pushes to `main` and tags skip the tests, so a tag elsewhere would publish untested code). *Deploy demo instances*
  still follows every stable release – only a pushed stable tag, no longer a pre-release tag or a run of the same name
  from elsewhere.
- **Faster CI:** the Docker image no longer waits for the tests (GUI, container and Trivy jobs start minutes earlier); the
  test databases of every job (tests, installer, upgrade) live in memory (`--tmpfs`) without durability
  (`innodb_flush_log_at_trx_commit=0`, `sync_binlog=0`, doublewrite off where the server allows it at runtime;
  `tests/ci/fast-database.php`); the tests keep 4 parallel processes (6 and 8 were measured and were not faster on the 4
  cores of a runner). The slowest tests were profiled: most of them build the schema (MySQL needs 25–30 s for it, MariaDB
  6 s); three did more than they prove needs and were made smaller – the demo hook test makes its two demos with 3 families
  instead of 30, the OpenAPI document is generated once per test process instead of once per test, the 1,203 people of the
  group block test are inserted at once. Measurements in `docs/development/ci.md`.
- **Dependabot** (`.github/dependabot.yml`): weekly pull requests for Composer, npm and GitHub Actions, minor and patch
  updates grouped per ecosystem, to `main` (the branch the maintainers release from until 1.0). Its pull requests build
  the Docker image without publishing it.
- **Development guidelines** `docs/development/guidelines.md` (German: `docs/de/development/guidelines.md`): principles,
  standards, code structure, database, security, tests, accessibility, dependencies, releases, documentation, commits.
  `CLAUDE.md`, `AGENTS.md`, `CONTRIBUTING.md` and the pull request template point to them. AI help is disclosed neutrally:
  a commit an AI helped write names it in a `Co-Authored-By` trailer, a pull request names the tool used.
- Third-party actions in the jobs that publish (Docker image, release packages) are pinned to a commit; Dependabot
  updates the pins. `docs/development/ci.md` lists the repository settings the flow relies on (required checks on
  `main`, tag rules, the right of the `GITHUB_TOKEN` to update `develop` and to open pull requests).
- **Fast path for changes of documentation only.** The first CI job lists the changed files of a pull request (or of a
  push to `main`); when all of them are documentation – Markdown and images under `docs/`, the Markdown files at the
  root, the issue and pull request templates, `CODEOWNERS` – the jobs that test or build the code are skipped (a skipped
  job counts as passed for the required checks; `paths-ignore` would have left them pending) and a run takes about 1–2
  minutes instead of 12–16. The job `tests-docs-only` reports the four required checks `Tests (PHP …)`, which a skipped
  matrix job cannot. `docs/.htaccess`, `LICENSE`, `VERSION`, the workflows and everything else get the full run; pushes
  to `develop`, tags, the weekly and the manual run always run everything. The list and its reasons:
  `docs/development/ci.md`.
- **Documentation check** (new CI job *Documentation*, in every run that verifies): Markdown lint
  (`.markdownlint-cli2.jsonc`, only rules that catch what renders wrong), relative links and anchors between the
  Markdown files (offline), the German counterpart and the sections of every page in `docs/admin`, and the help pages
  of the admin interface (`tests/ci/check-docs.php`). Its first run found Markdown that rendered wrong: German dates
  that became nested lists (accounting, bank reconciliation, fixed assets), the placeholders `<event>` and
  `<Veranstaltung>` that disappeared as HTML (event memberships), missing blank lines (calendar, changelog). No broken
  relative link.
- The workflows pass `actionlint` without findings. The check of the installer job that the access code of the set-up
  script is not delivered over HTTP could never fail (`! command` does not stop a script); it now fails if the code is
  delivered.

## [0.46.3] - 2026-12-02

Fixes of the review after 0.46.2.

### Security

- **Restoring a backup: a second storage engine is refused in any spelling.** The check of 0.46.2 counted only
  `ENGINE=`, but MariaDB and MySQL also take `ENGINE 'CONNECT'`, `ENGINE CONNECT` or ``ENGINE `CONNECT` `` and use the last
  engine named: `CREATE TABLE … ENGINE=InnoDB ENGINE 'CONNECT' …` passed the check and created a table of the second
  engine (found by fuzzing the check against MariaDB 10.11 and MySQL 8.4; with the CONNECT engine a table can read and
  write files of the database server). The word `ENGINE` may now appear once outside texts and names; a NUL byte outside a
  text is refused, too. Real backups are unaffected.
- **Self-update: downloads only from the releases of Kasmin, only over HTTPS.** The set-up script has taken the package,
  its checksum and the requirements only from `https://github.com/kasmin-org/kasmin/releases/download/<version>/` since
  0.46.2; the self-update took any address the release list named and followed redirects to plain HTTP. It now applies the
  same rule (a release with files elsewhere offers no package), checks the addresses again before it downloads, and follows
  redirects to HTTPS addresses only.
- **Database errors wrapped in another error are logged without values (P08).** An error in a page template reaches the
  error handler as a `ViewException` whose message repeats the SQL with every value put in; 0.46.2 masked only a database
  error that arrived as itself. Every error with a database error in its chain is now logged with its class, its message
  with the database error described without values, and where it happened.
- **A failed booking puts no values into its notification.** The system notification *A booking failed*, which is also
  part of the mail digest, contained the raw message of the error – for a database error the SQL with its values. It now
  gives the reason only for a rule of the accounting (e.g. *the period is closed*) and says *A technical error occurred*
  otherwise; the log names the document by its kind and id instead of the payer or the person.
- **`.htaccess` protection on OpenLiteSpeed and Apache 2.2 (P02).** OpenLiteSpeed reads only rewrite rules from `.htaccess`
  files: with the domain on the folder of Kasmin and without Kasmin's own `.htaccess` there, `storage/` and `vendor/` were
  delivered. The deny files now also refuse with a rewrite rule. On Apache 2.2 without `mod_rewrite` the `.htaccess` of the
  folder of Kasmin delivered `.env`; it now has the `Deny from all` fallback the other files have. Kasmin replaces its own
  older files (those with the line `kasmin-managed`, and the deny files of 0.46.2) when a new version arrives; files of the
  hoster stay as they are. Tested with Apache 2.4 and 2.2 and OpenLiteSpeed 1.9.

### Fixed

- **System status, *Files outside public/*: no false "OK" behind a redirect.** With `http://` in `APP_URL` most servers
  answer with a redirect to `https://`, and the check counted the redirect as "not delivered". It now follows up to three
  redirects of the same host (also to or from `www.`); a redirect to another host still counts as not delivered.
- **Encrypted backups need no extra memory for the integrity check.** The format of 0.46.2 copied the whole file for its
  HMAC and decrypting copied the encrypted part once more – three times the size of the backup instead of two, on servers
  with 128 MB for PHP. The HMAC is now computed in parts; the format is unchanged.

## [0.46.2] - 2026-12-02

Security patch after the review of Kasmin against *PHP The Right Way* (findings P01–P31; this release fixes those about
installation, hosting, logs and backups) and the test of older database servers.

### Security

- **Set-up script: the access code can no longer be downloaded (P01).** `kasmin-setup.php` kept its access code in
  `kasmin-setup-code.txt` next to itself, in the web folder: anybody could fetch it and unpack Kasmin with their own
  database under the address of the organisation. The code (now 12 characters, `XXXX-XXXX-XXXX`) is in
  `kasmin-setup-code.php`, a PHP file that shows nothing over HTTP; an old `.txt` file is deleted. **After 5 wrong codes the
  script is locked** (for everybody) until the file is deleted via FTP, which creates a new code.
- **Second line of defence when the domain points to the folder of Kasmin instead of `public/` (P02).** A `.htaccess` in
  the folder of Kasmin passes every request to `public/` and refuses hidden files such as `.env`; one in every other folder
  (`app/`, `bootstrap/`, `config/`, `database/`, `docker/`, `docs/`, `installer/`, `lang/`, `resources/`, `routes/`,
  `storage/`, `vendor/`) refuses everything. They are in the package (the build fails without them), and Kasmin writes
  missing ones whenever a new version arrives; an update replaces the one of the folder of Kasmin only while it contains the
  line `kasmin-managed`. **System status:** *Files outside public/* fetches `.env`, `composer.json`,
  `vendor/composer/installed.json` and a test file in `storage/` over the address of the installation (hourly) and shows an
  **error** and a notification when one is delivered (e.g. with nginx, which ignores `.htaccess`).
- **`/install` needs a one-time token (P03).** Between unpacking and installing, anybody who found `/install` could create
  the organisation and make themselves the first administrator. The set-up script writes `KASMIN_INSTALL_TOKEN` into `.env`
  and shows the address `/install?token=…`; without a configured token Kasmin writes one to
  `storage/app/private/install-token.txt` (readable via FTP), and the container prints the address into its log. Without
  the token `/install` answers `403` with a page that says where to find it. `kasmin:install` on the command line needs no
  token.
- **Set-up script: no release list in the shared temporary folder, HTTPS only, only downloads of Kasmin (P04).** The
  list of releases (and with it the addresses of package and checksum) was cached in `/tmp`, which other customers of a
  shared server can write to. It is now always fetched from GitHub; downloads use HTTPS only, also for every redirect; a
  package or checksum is only taken from `https://github.com/kasmin-org/kasmin/releases/download/<tag>/`.
- **The checksum is mandatory (P05).** The set-up script installed a release without a `.sha256` file unchecked; now it
  refuses it (`--source` needs `<file>.sha256` next to it or `--sha256=` with a file, an address or the checksum). The
  self-update already required it. Signed releases follow later.
- **OPcache after an update (P06).** The update empties OPcache (`opcache_reset()`, where the hoster allows it) after the
  files are replaced and before the migrations, so no compiled code of the old version keeps running next to the new one
  on servers that do not check files for changes. The system status shows OPcache.
- **Database errors are logged without the values of the query (P08).** Every `QueryException` – not only those of the
  import – is logged with its SQLSTATE, the error of the server with every quoted value replaced by `?`, the query with its
  placeholders and the places in Kasmin's code; never with names, e-mail addresses or dates of birth. In production the log
  now rotates daily (14 days) at level `warning` unless `.env` says otherwise; the set-up script writes `LOG_STACK=daily`,
  `LOG_DAILY_DAYS=14` and `LOG_LEVEL=warning`, and the system status warns about a log that grows without limit or records
  debug messages (installations set up before: change the two lines in `.env`).
- **Restoring a backup runs only what a backup of Kasmin contains (P10).** The restore executed every statement of the
  uploaded file; a prepared file could run `GRANT`, `CREATE TRIGGER`, `SELECT … INTO OUTFILE` or create a table that reads
  files of the server. Now the whole file is checked first against the statements Kasmin writes (`SET NAMES`, `SET
  FOREIGN_KEY_CHECKS`, `SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'`, `DROP TABLE IF EXISTS`, `CREATE TABLE` with InnoDB/MyISAM/Aria and
  without `SELECT`, folders or connections, `INSERT INTO` with quoted values or `NULL`), read the way the server reads them
  (no comments, no texts in double quotes, no other SQL mode); anything else stops it before anything is changed.
  **Encrypted backups** get an HMAC-SHA256 over the file (a changed file is refused before it is decrypted) and a key by
  PBKDF2-SHA256 with 600,000 instead of 100,000 rounds; the file starts with `KASMIN-BACKUP-2`, the rest is still an
  OpenSSL file (`tail -c +82 … | openssl enc -d … -iter 600000`). Backups of older versions are still opened.
- **`composer.json` names Kasmin and its licence (P11):** `kasmin-org/kasmin`, `AGPL-3.0-only` instead of the Laravel
  skeleton under MIT, which licence and SBOM tools reported; `composer validate --strict` runs in the CI.
- **Texts in JavaScript and translations with markup (P16).** Three confirmation dialogs put translations into JavaScript
  with HTML escaping (an apostrophe of a translation broke them, or could inject code); they use `@js()` now. Two templates
  printed translations unescaped; the translation is escaped now and only the bold value is markup. A test scans the
  templates for `confirm('{{`, unescaped translations and every `{!! !!}` that was not checked.
- **Warning when error details are on (P20).** The system status warns when `APP_DEBUG` is on in production or on an
  address other than this computer (a copied `.env.example`): error pages would show code, queries and data of people to
  everybody. `.env.example` names the application *Kasmin*.

### Fixed

- **BREAKING: MariaDB 10.11 or MySQL 8.4 or newer.** These are the oldest versions that still receive security updates
  (MariaDB 10.6 and MySQL 8.0 no longer do), and the oldest the CI tests (every week now also MariaDB 10.11 with PHP 8.3).
  A new installation on an older server is refused with a clear message by the set-up script `kasmin-setup.php`, `/install`
  and `kasmin:install`; `kasmin:requirements` fails there and names the minimum in its JSON (`database`), and the
  self-update of later versions checks it before it starts. **An existing installation on an older server keeps working**
  and shows a warning *Version of the database server* in the system status – ask your hoster to move the database to a
  newer server. Docs *Hosting* (new section *Database versions*), *Installation* and *System* (de/en).
- **MariaDB before 10.10: times that changed with every update of a row.** With `explicit_defaults_for_timestamp` off
  (the default of MariaDB before 10.10, and possible on any server by configuration) the first `TIMESTAMP` column without a
  default of a new table silently got `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`. Eight columns were affected:
  `participations.registered_at` (a place on the waiting list moved to the end whenever the participation changed),
  `login_tokens.expires_at`, `sign_ups.expires_at`, `email_changes.expires_at`, `guest_invitations.expires_at`,
  `public_submissions.expires_at`, `automation_approval_tokens.expires_at` (a link or code got a new expiry with every
  failed attempt) and `invoice_reminders.sent_at`. Every connection to MariaDB or MySQL now sets
  `explicit_defaults_for_timestamp = 1` for its session, and the migration `2027_11_30_000100` restores the intended
  definition of these columns where they carry a default or `ON UPDATE` (it reads `information_schema`, so it changes
  nothing on healthy servers and on SQLite).
- **Help links to the documentation:** the website now publishes every release under its full version number
  (`/docs/0.46.2/…`), so the links of the admin interface and the system page lead to the documentation of exactly the
  installed version instead of the minor version (`/docs/0.46/…`, which now redirects to its newest patch). Development
  versions keep linking to `/docs/dev/…`.

### Fixed (review before the release)

- **Restore: SQL could hide from the new allow list.** A text in double quotes, a comment, `SET SQL_MODE='NO_BACKSLASH_ESCAPES'`
  or a second `ENGINE=` let a prepared file run any statement past the check (tested on MariaDB 10.11). The check now reads
  a statement the way the server does and accepts only the SQL mode Kasmin writes; real backups of 0.46.1 and 0.46.2 still
  restore (MariaDB 10.6, 10.11, MySQL 8.4).
- **Root `.htaccess`: certificate renewal.** With the domain on the folder of Kasmin, the file passed the challenge that a
  hoster puts into `.well-known/acme-challenge/` on to `public/` (404), so the HTTPS certificate would not be renewed. Files
  that exist in `.well-known/` are delivered.
- **Log: values with a quote.** The server repeats a value without escaping its quotes (*Duplicate entry 'o'brien@…'*); the
  part after the quote reached the log. The values of the query are masked first.
- **Two more texts in JavaScript attributes** (upgrade page, key form of the system page) use `@js()`; the template scan
  covers every JavaScript attribute.
- Docs and status text: on a database server older than MariaDB 10.11 / MySQL 8.4 the self-update refuses later versions.

## [0.46.1] - 2026-12-02

### Changed

- **Letters PDF in the background: marked as printed with a button, never by the download (decision of the product owner,
  question 8B of the review list).** Until 0.46.0 the first download of a finished PDF marked its letters as printed when
  *Then mark them as printed* was chosen. The download is a GET link, and a link can be opened by a foreign page or mail in the
  browser of a logged-in person – letters would have left *To print* unprinted. Now *To print* shows **Mark as printed** next
  to the download of a finished letters PDF (a Livewire call, POST with the token of the page, after a question). It marks
  **exactly the letters in the file** that still wait – not letters added to the queue since, nor those marked or deleted in
  the meantime – **once per file** (a second click, a second person: nothing; a letter put back meanwhile stays put back), **by
  who presses it** (printed by that person; this also settles question 9: the choice of one person no longer marks for
  another). It needs the right to mark letters and to see every letter of the file, like the download. *Then mark them as
  printed* is offered only for up to 40 letters (the PDF made at once in the click, also a POST); for more the dialog says that
  the button marks them, and a print job no longer stores `options.mark`. REST `POST /letters/jobs/{job}/printed`
  (`mail:write` or `finance:write`; `changed`, `already_marked`, `waiting`, `job`; `409` while it is made or failed, `422` for
  labels, `404` when the token does not see every letter), MCP `mark_letters_pdf_printed` (passes the call through; 265
  tools). `GET /letters/jobs/{job}` answers `marked_at`. Docs *Letters* and *API* (de/en).

### Fixed

- **Letters PDF in the background, review after 0.46.0:**
  - A job of one block (the address labels of up to 200 letters, a PDF of up to 40 letters via REST) answered `pages: null`
    and its file was taken over unchecked; now every file goes through `PdfJoin`, which checks it and counts its pages.
  - Anonymising a person in the moment another process finished a job with its letters left the finished file for a day (the
    job was read as running, failing it did nothing); now its file is deleted as that of every finished job.
  - The reasons why a PDF failed were English also in a German installation (page *To print*, REST); now in the language of
    the installation.
  - The message *The PDF … is being made in the background* stayed until it was closed and covered the bell it points to (phone
    and desktop); now it goes after 10 seconds.
- *To print*: the messages of *Mark as printed* and *Back to “To print”* showed the whole plural rule ("{0} No letter
  marked|{1} 1 letter …") instead of the number.

## [0.46.0] - 2026-12-01

Theme of 0.46: **letters PDF in the background** (B10).

### Added

- **Letters PDF of more than 40 letters in the background:** *To print → Print all* and *Letters as PDF* no longer refuse or
  split a big selection. Up to 40 letters are downloaded at once as before; more are printed in **blocks of 40** (one in the
  click, the next ones by the page, the API or the cron job, each within the time budget of its request and only when another
  block still fits into the time and memory left) and **joined into one file** (`PdfJoin`, no new dependency). The *Address
  labels* of more than 40 letters the same way, in blocks of whole sheets (at most 200 labels), so that every sheet is full.
  New table `print_jobs` (migration `2027_11_20_000100`).
- **Status on *To print*:** "PDF is being made … (block 2 of 3)"; the page asks by itself every 5 seconds (Livewire poll, no
  websocket) and makes the next block itself; then *Download*. 120 letters with invoices: about 30 seconds with the page open,
  5–10 minutes with the page closed and a cron job every 5 minutes.
- **The bell** in the top bar of the administration: notifications for one person only, with the number of new ones – the
  starter (and whoever asked for the same PDF while it was made) is told when the PDF is ready, with the link to the download,
  or that it failed. Polling every 15 seconds only while one of the person's PDFs is being made; also under *Notifications*.
  `notification_events` gets `person_id` and `read_at`.
- **REST and MCP:** `POST /letters/jobs` (`kind` letters or labels, `ids`, `layout`, `start`; `201` done, `202` running),
  `GET /letters/jobs/{job}`, `POST /letters/jobs/{job}/continue`, `GET /letters/jobs/{job}/download` (`409` not ready, `410`
  deleted); MCP `start_letters_pdf`, `get_letters_pdf`, `continue_letters_pdf`, `download_letters_pdf` (the file as base64 in
  the answer, at most 8 MB – a tool answer cannot carry a file; the PDF then goes to the provider of the assistant). Scopes `mail:read` or `finance:read` (labels also `people:read`), checked in
  the REST layer; MCP passes the calls through (264 tools).
- **Webhoster limits:** 120 letters with their invoices in the background – each block 8 s and 62 MB of 128, a request with the
  time budget (two blocks) 17 s and 63 MB.

### Changed

- **Rules of a print job:** every block runs with the rights of who started it (the person of the page or the token); who lost
  the right to the letters, or a revoked token, ends the job. A block started three times without an end (time or memory
  limit of the server) ends it as failed. One job per selection: a double click, a second tab or a second person gets the
  running job (unique key in the database). The file lies in the private storage, is downloaded only by who may see every
  letter in it, and is deleted **24 hours** after it was finished; the parts as soon as they are joined, failed jobs at once.
- *Then mark them as printed* now marks the letters of a PDF from the background when it is **downloaded the first time** (by
  somebody who may mark letters), not when it is ready.
- The page *To print* no longer asks for a *Part*; `GET /letters/pdf?part=` and `GET /labels?part=` stay for scripts.
- `kasmin:continue` also goes on with letters PDFs and deletes their old files; `TimeBudget::remaining()`.

### Fixed

- The message "N letters have no address" showed both forms of the plural.
- MCP and files: only `download_letters_pdf` hands over a file (a PDF, up to 8 MB); every other tool refuses an answer of the
  API that is a file instead of reading it into memory (before, a PDF would have been passed on as a blob, which laravel/mcp
  refuses; no other tool points at a file of the API).

### Fixed (review before the release)

- **Joining the blocks:** a part whose cross-reference table points at the wrong object, a part without pages and a full disk
  gave a broken or cut file that counted as done; a process stopped while joining (or a lost part) gave a file without some
  letters, which the first download marked as printed. Now every block with a PDF must be there, the file is joined under a
  name of its own and becomes the file only together with *done*, every write is checked, and any error fails the job
  without leaving a half file. A second process after the lock ran out no longer turns a finished job into failed.
- **Rights:** a starter who may see only some of the letters any more (mailings taken away, finance kept) ends the job
  instead of a file that silently lacks them; a file with letters deleted since is only for who sees all letters (before,
  the finance alone was enough once the letters of a mailing were deleted).
- **Data protection:** anonymising a person ends the print jobs with its letters at once (file deleted, running job failed);
  the cron job deletes files of no running or finished job (a block that ended after its job failed).
- **The page:** the own job was missing after 20 jobs of others within a day; the bell of the page where a PDF was started
  did not poll and did not show that it was ready.
- Tests compare JSON options with `assertEquals` (MySQL orders the keys).

## [0.45.1] - 2026-12-01

### Fixed

- **Web cron stopped by the hoster (0.45):** the lock of the task that was running stayed for 24 hours, so the mail queue or
  the imports in blocks did not run for a day. The locks now end after 10 minutes (mail queue, `kasmin:continue`) or an hour
  (the other tasks of every call or hour); *Hosting* (de/en) says so.
- **Data protection:** a database error in a block of an import was written to the log with the values of the row (names,
  dates, custom fields – also health data); now with its code and the statement without values, as in `stats.error`.
- **Import in blocks (0.45):** a second process on the same import (after the lock of 10 minutes, e.g. a long import on the
  command line) could set the progress back and import rows twice; a second rollback that started before the first one ended
  restored the old values once more; a legal guardian anonymised between two blocks got further children of its family.
- Tests: `POST /imports/{batch}/continue` and `continue_import` answer 403 without `import:write` (`people:write` is not enough).

## [0.45.0] - 2026-12-01

Theme of 0.45: **the limits of a web hoster** – 128 MB and 30 seconds per request, a cron job that calls a web address.

### Added

- **CI job "Webhoster limits":** the suite `tests/Webhoster` (own configuration `phpunit.webhoster.xml`, one process, OPcache,
  one SQLite file) runs every heavy operation with `memory_limit` 128M and 30 seconds and asserts its peak memory and time:
  letters PDF of 40 letters with their invoices and labels, attendance and participant lists of 400 children, invoice run of
  400 children and *Issue and send* of 250 invoices, a run of the mail queue, 10,000 bookings (journal, report pack, reports page,
  backup), the import of 2,000 people, groups with rules and numbers for 4,000 people. The measurements are shown in the summary
  of the job and in *Hosting* (de/en). All of them fit into 128 MB; none needs 256 MB.
- **Long tasks in blocks** with a time budget of two thirds of `max_execution_time`, at most 20 seconds (`TimeBudget`), and the
  new cron task `kasmin:continue` (every minute) that goes on with them.
- **Import of people in blocks:** 25 rows per transaction, about 20 s per request; the import page asks for the next block
  itself and shows the progress ("1,250 of 2,000 rows imported"), the cron job goes on when the page is closed. The rows still
  to import wait encrypted in the import and are deleted with the last block. New statuses *Running* and *Failed*; both can be
  rolled back. REST answers `202` with `"status": "running"` and `stats.done`/`stats.rows`; new `POST /imports/{batch}/continue`
  and MCP tool `continue_import`. 2,000 people: one request of 100–140 s before → 5 requests of about 20 s.
- **JavaScript is required in the admin interface:** without it every page of the administration and the login on the way to
  it are covered by a notice (de/en); the login of the portal only shows a hint, the portal and the public forms are unchanged.
- **Documentation:** *Hosting* and *Installation* (de/en) start with a box of the minimum requirements (PHP 8.3–8.6,
  `memory_limit` 128 MB – 256 MB recommended –, 30 s, MariaDB 10.11/MySQL 8.0 with InnoDB, cron job mandatory, JavaScript for
  the administration); *Hosting* explains the cron job in detail (web address or command line, every 5 or every minute, what it
  does, the warning after 15 minutes, typical errors with symptom and fix) and the measured numbers.

### Changed

- **Numbers for many people** are given in blocks of 100 people in one transaction (people locked first, then the field)
  within the time of the request; the rest waits in the field for the cron job (*… still to give* in the list of fields, REST
  `remaining`). 4,000 numbers: 36 s → 9 s (SQLite), 57 s on MariaDB before.
- **Groups with rules** (`kasmin:groups:update`) are worked out in blocks of 500 people with only the relations the rules read:
  4,000 people 38 MB → 4 MB, the hourly run 7.5 s → 3.8 s (before over 128 MB from about 3,500 people with many relations).
- **Journal as PDF:** printed in blocks of 60 lines (one text block took quadratic time: 10,000 lines almost 3 minutes → 12 s);
  a journal of more than about 12,000 printed lines (about 3,000 bookings) is printed in **parts by days** – *Part* on the reports
  page, `?part=` and `X-Journal-Parts` in REST; the report pack then lists the parts instead of the journal and no longer builds
  the journal table it did not print. 10,000 bookings: journal PDF and report pack over 256 MB and minutes → 15 s / 77 MB per part,
  pack 3 s.
- The reports page shows at most 1,000 rows of a report (the downloads have all).
- PDF lists are tables of 30 rows (participant list of 400 children 86 → 57 MB).
- The mail queue stops after 20 seconds and goes on with the next run (100 invoice mails with their PDFs took longer than 30 s),
  and frees the memory every invoice PDF leaves behind (a run: 100 → 50 MB).
- The web cron finishes its tasks when the cron service stops waiting for the answer (`ignore_user_abort`).
- System status: below 128 MB a warning as before, from 128 MB 256 MB are recommended; `kasmin:requirements` names
  `memory_mb` and `recommended_memory_mb`. `KASMIN_MEMORY_RAISE=false` makes Kasmin behave like a hoster with a fixed limit.

### Fixed (review before the release)

- **Security:** the blocks of an import that the cron job imported ran without any user or token, so without any check of
  rights – a token without the scope of a custom field (or a person without the right of its area) could have the cron job set
  it, and a legal guardian could be linked over an administrative role. Every block now runs with the rights of who started the
  import (person or token); if they may not import any more (token revoked or expired, right taken away), the import fails.
- **Data protection:** a block that the server stops again and again (time or memory limit) kept the rows of the import
  encrypted in the batch for ever and was started every minute: after three starts without an answer the import fails and its
  rows are deleted. An error of the database is kept with its code only, without the values of the row (`stats.error`).
- The import page waits 5 seconds before it asks again while the cron job works on the block (before: request after request),
  and says so when the import was rolled back meanwhile (before: "imported").
- Numbers of automatic fields: people added to those who wait while the cron job gave numbers were dropped from the list.
- Journal in parts: every part brings the sums of the parts before forward and carries them on; the last part ends with the
  total of the period (before: only the sum of the part, labelled "Total").
- The help text of `proc_open()` in the system status said that the web cron works without it; without it only the heartbeat
  runs and mails stay in the queue (de/en).

## [0.44.1] - 2026-12-01

### Fixed

- **Safety sheet with "Co-insured with" the other legal guardian (0.44):** a field *Person* that names somebody who is no longer
  the legal guardian (the other legal guardian after the upgrade, or a change) is kept as *Another person* with its name and
  number; before, confirming the sheet unchanged failed ("The selected value is invalid") and the page showed no choice.
- **Minimum age of public forms without children (0.44):** with *Use children and legal guardians* off the form says only
  "This form is for people aged 18 or older." – no more "let your legal guardian register you" and no link to the portal,
  as nobody registers anybody else there. The help of the field says the same.
- **Import:** a second legal guardian (`guardian2_…`) becomes an emergency contact of the child only with first name and phone
  number, as every emergency contact; before, the import made contacts without a phone number that the portal, the person page,
  REST and MCP refuse to save again, and left out one given only by its e-mail address without a word. The preview and the result
  say so for the row.
- **Emergency contacts without a phone number** (e.g. the other legal guardian made a contact by the upgrade with only its
  e-mail address) show the e-mail address on the safety sheet in the portal, its summary and the camp folder; a contact without
  a relation no longer shows "()".
- **The list of emergency contacts of an event** uses the legal guardians and contacts it loads with the participants instead of
  reading them again per participant (2,000 children: 6,000 queries and 8.7 s on SQLite → 8 queries, 3.1 s). SQLite gets the
  indexes of `guardianships.child_id`, `emergency_contacts.person_id` and `contact_points.person_id` that MariaDB and MySQL have.
- Portal: the page of a child says *There is currently no matching event open for registration* when the child is registered
  for every open event already (the heading stood alone).
- Texts that still spoke of several legal guardians of one child (0.44): filter *Has a legal guardian*, the column *Legal
  guardian* of the lists of participants and of attendance, hints of forms (*Show the emergency contacts*, *For*), own fields,
  early logins, *What a child registers itself*, the import, MCP descriptions (`get_settings` named the removed number of legal
  guardians per child, `list_public_forms` now names `min_age`); documentation besides *Children and their legal guardian*
  (README, lists, mails, invoices, membership fees, automations, login, forms, own fields, import, letters, roles, migrating with
  AI) and the tick of the minimum age on the newsletter page.

## [0.44.0] - 2026-12-01

### Changed

- **BREAKING: exactly one legal guardian per child (P38).** The legal guardian registers the child, pays for it, changes its
  data and safety sheet and sees it in the portal. If a child has two legal guardians in real life, the other one is an
  **emergency contact** of the child (name, relation, phone, now also an e-mail address), without access. A family is a legal
  guardian and its children: the sibling discount, the waitlist priority *Sibling takes part*, siblings in group divisions,
  registration rounds, questions "once per family" and mails to families follow the children of the same legal guardian
  (no patchwork families across several legal guardians any more). Documentation *Children and their legal guardian*
  (`families.md`) rewritten, with examples, the change of a legal guardian and the upgrade.
- **Changing the legal guardian – only by the administration:** person page of the child, section *Legal guardian* → *Change
  the legal guardian*; REST `PUT /people/{id}/guardian`, MCP `change_guardian`. The old guardianship ends yesterday, the new one
  runs from today; the child and its future invoices go to the new legal guardian, issued invoices (with their payments and
  credits) stay; audit log *guardian.changed*. `POST /people/{id}/guardians` and the portal refuse a second legal guardian.
  A change after an invoice was issued proposes no correction of it: an issued invoice is compared with the family of the day it
  was issued. Nobody but an administrator makes itself the legal guardian of a child (admin interface, import; REST and MCP
  tokens are administrators' anyway); in the portal a person still adds its own new child.
- **BREAKING (API):** `GET|POST|DELETE /people/{id}/guardians` answer the legal guardian as one object (`id`, `name`, `since`) or
  `null`, no list with `pays`; `GET /people/{id}` has `legal_guardian` instead of `legal_guardians` and `payer`; emergency
  contacts have `email`. `PATCH /settings` refuses `max_guardians` (422). Public form API: `min_age`, `asks_birth_date`,
  `asks_age_confirmation`, `login_url`, `age_confirmed`; `minors_born_after` and `guardian_…` are gone.
- **BREAKING: minimum age for every public form (B1, B2).** *Minimum age* per form (0–99, 0 = everybody; new forms: the age at
  which guardianships end, default 18). Whoever is younger is not taken: "Please let your legal guardian register you" with a link
  to the login of the portal. Forms without a date of birth (newsletter, sign-up) ask for a tick "I am at least … years old".
  Checked again when the address is confirmed. The forms list, `GET /public-forms` and MCP show `min_age`.
- Import, REST `POST /people` and MCP `create_person`: `guardian1_…` is the legal guardian; `guardian2_…` becomes an emergency
  contact of the child. Two records of a child with different legal guardians are not merged as duplicates.
- The portal page *Emergency contacts* has the contacts of the legal guardian (*For me and all my children*) and those of each
  child (*Only for …*, e.g. the other legal guardian).

### Removed

- **BREAKING:** choosing the paying legal guardian (*Pays*, *Pays from now on*, `PUT /people/{id}/payer`, MCP `set_payer`,
  `people.payer_id`); invitations of further legal guardians in the portal and their links (`/guardian/{token}`); suggesting the
  other legal guardians when a child is added; the setting *Legal guardians per child (at most)* (`max_guardians`); the order of
  the legal guardians as emergency contacts; sharing answers only between children with exactly the same legal guardians.
- **BREAKING:** minors naming a legal guardian on a public form, who confirmed by mail (0.37, V9), with its mail and page.

### Upgrade

- Children with several running legal guardians keep the paying one (else the one linked first); the others become emergency
  contacts of the child (name, first phone, first e-mail address, relation "legal guardian"), their guardianship ends yesterday,
  their own person and login stay. A system notification lists the children that were changed. Every existing public form gets
  the minimum age *Guardianship ends at age*. Open invitations of further legal guardians and open confirmations of legal
  guardians named on forms are dropped. The update runs outside of one transaction (SQLite rebuilds the table of people).

## [0.43.1] - 2026-12-01

### Fixed

- **Bank import and nightly run within the limits of a web hoster:** a statement of 2,000 lines took 282 s on MariaDB (793 s
  on SQLite) in one request, the nightly run 30 s even with nothing to do. The import reads the open invoices once and looks
  at the numbers in a reference without a pattern per invoice; it stops after two thirds of the time limit of PHP and says how
  many lines are left – the same file imported again goes on where it stopped (documentation with an example). The nightly
  run reads what every line has on *Unclear payments* in one query and only books the lines that differ. SQLite (the Docker
  image) gets the indexes of the foreign keys bookings and payments are looked up by, which MariaDB and MySQL have already
  (matching 635 open lines again: 330 s → 11 s).
- **Custom fields at scale (0.43):** the list of people worked out all values of a person again for every column (all 2,112
  people with 40 fields: 252 s, 357 MB); the import read the groups of a field for groups again for every row and value
  (31,000 queries for 2,000 rows).
- **Income and expenditure account with outgoing lines on *Unclear payments* (0.41):** an outgoing line of the statement that
  waited on *Unclear payments* was set off against incoming money waiting there. A payment assigned to an invoice later was then
  no longer income: e.g. 100.00 received (not assigned yet), a fee of 30.00 not matched yet, the payment assigned – the report
  showed no income and 70.00 *Unclear payments* instead of income 100.00 and −30.00 *Unclear payments*; with an unclear payment
  from before the start it showed *Unclear payments from the time before the start* (check row and totals were right). The lines
  now wait apart.
- MCP: `write_off_deferrals` is offered only to a token with `approvals:decide`, like the other tools whose endpoint always
  needs it (booking deposits into the result, 0.42); before, it was offered and always answered 403. A test now checks this for
  every tool.
- Bank reconciliation: an outgoing line that still waited on *Unclear payments* when its year was closed (0.41, carried into the
  new year) can be booked again – on today, as its period is closed (the day of the line in the text); before, *Book* was
  refused and only *Ignore* was left, which takes money that did leave the account back into the bank.
- Groups: the bulk action *Remove from group* marks the membership as ended (`ended_id`, 0.43) like every other way out of a
  group; before, the next join had to tidy it up.
- The money of a payout that came back (0.41) is taken off *Unclear payments* with its own booking text (*a payout that came
  back*) instead of the text of *Ignore* (*removed – no payment of this account*).
- OpenAPI: `into` of `GET /event-series/{series}/deletion` and `DELETE /event-series/{series}`, `create` of
  `GET|POST /accounting/cost-centers/switch-on` and the body of `POST /events/{event}/cancel` are documented (0.42). MCP
  `pay_expense_claims` lists the values of `way`.
- Documentation: older pages that still described the behaviour before 0.40–0.42 (parity table, MCP and scope tables, switching
  cost centres on, *Unclear payments*, labels of automatic numbers, an import example).

## [0.43.0] - 2026-12-01

### Added

- **Custom fields for some people only (P8):** per field *For whom: All people / Only members of chosen groups* (groups kept by
  hand and groups by rules). For a person in none of the groups the field is hidden everywhere – person page, portal, columns and
  export of the list of people, lists of events, filters, rules of groups, mails, reminders – and not required; a stored value is
  kept (only hidden) and is back when the person joins a group again. `PATCH /people/{id}/fields` and MCP refuse a value for such
  a person (422; emptying is allowed) after recalculating the groups by rules of the field for the person (who fits joins at
  once, with the automations of the group); the import only checks these rules (the hourly run puts the person in) and leaves
  the value out for anybody else, reported for the row; `GET /people/{id}/fields` gives `applies`. REST/MCP: `applies_to`, `groups` when
  creating or changing a field. A group that a field or form is for cannot be deleted.
- **Sections of custom fields (P8):** headings in an order (*People → Custom fields → Sections*, e.g. *For the camp*); the
  person page and the portal show the fields under their section. REST `GET|POST /person-field-sections`,
  `PATCH|DELETE /person-field-sections/{section}`, `section` of a field; MCP `list_person_field_sections`,
  `create_person_field_section`, `update_person_field_section`, `delete_person_field_section`.
- **Person forms only for members of chosen groups (P8):** *For* has a fourth choice besides children, adults and everybody;
  in the definition of a form (`GET|PUT /forms/{form}/definition`, MCP) as `"applies_to": "groups"` with `"groups"` by name.
- **Member number per field (P7):** *Number given out at* every new person / first yearly membership (default) / first
  membership, also one for the duration of an event / only by hand.
- Documentation: *What goes where – custom field or form?* with examples (member number, date of joining, T-shirt size, car,
  first aid course → field; allergies, medication, consents for an emergency → form), children and counsellors with groups by
  rules; several groups and subgroups in *Groups* and *Roles* (P12: a person gets the roles of all its groups, subgroups pass
  on nothing).

### Changed

- **BREAKING (API): `auto_assign` of an automatic number:** `members` is now `year_membership` (as it always counted only yearly
  memberships); new `any_membership`. The update changes existing fields; the default of a new field is `year_membership`
  (was `new`).
- The import sets fields for groups after the groups, membership and participations of the row (the other fields as before).
- A person has at most one running membership of a group (a unique index; the update removes running doubles, the earliest
  stays): two requests at the same moment add it once and run the automations of the group once. An automatic number is chosen
  with the person locked, so a person never gets two numbers of a field.

## [0.42.0] - 2026-12-01

### Added

- **Cancelling an event asks about its deposits (Q36):** the dialog lists the deposits deferred for the event with a tick each –
  *Book deposits into the result now?* The ticked ones are booked into the result on their account and cost centre (day and
  reason), the others stay deferred and are held; *Take place after all* takes the hold back. Cancelling holds the deposits also
  via `PATCH /events/{id}`. REST `POST /events/{id}/cancel` with `deposits_into_result`, MCP `cancel_event`.
- **Switching cost centres on later (Q38):** *Global settings → Switch on cost centres …* lists the series without a cost centre
  with a tick *create a cost centre* and previews the booking lines with an event in open periods that move from the standard cost
  centre onto the cost centre of their series (number and sums per cost centre); switching on books the moves (kind
  `cost_center_move`), lines without an event stay, closed periods stay unchanged; audit log. REST
  `GET|POST /accounting/cost-centers/switch-on`, MCP `cost_centers_switch_on_preview`, `switch_on_cost_centers`.
- **Deleting an event series whose events book on its cost centre (Q45):** with confirmation; the dialog asks where the events go
  – no series (standard cost centre, preselected) or another series – and previews the lines of open periods that move onto that
  cost centre; closed periods stay; audit log. REST `GET /event-series/{id}/deletion`, `DELETE /event-series/{id}` with `into`;
  MCP `preview_event_series_deletion`, `delete_event_series`.

### Changed

- **BREAKING (API): `PATCH /settings` with `use_cost_centers` `true`** answers 422 while a series has no cost centre or booking
  lines would move – use `POST /accounting/cost-centers/switch-on` (Q38). In the global settings the toggle is only shown to
  switch them off; switching on is the new action.
- **BREAKING (report): deposits in the income and expenditure account by the cash principle (Q37):** a deposit for a later event
  is expenditure or income of the year the money moves, on the account and cost centre it goes into the result on – no longer
  under *other receipts and payments*. This applies to periods open at the update and every later one; periods already closed keep
  the earlier view, as presented (marked by the update: `periods.deposits_cash_basis`). The bookings, the balance sheet, the
  statement of assets, the journal and the statistics per event keep the deferral. To be confirmed with the tax adviser
  (documentation with an example).

- **A move of a payment that waits for its period keeps its day (Q28):** assigning, splitting or crediting a payment on a day
  without an open period (e.g. early January, before the new period exists) books the move with the day it was made once the
  period is created – no longer with the day the period was created. A day in a period closed meanwhile books today. The
  payment shows the day as `move_due_on` in REST (`GET /payments`) and MCP (`list_payments`).
- **BREAKING (API): booking deposits into the result needs `approvals:decide` (PA2):** a decision about money, like releasing
  money (0.40) – for every token, on REST as on MCP: `POST /events/{id}/cancel` with `deposits_into_result` (`cancel_event`)
  and `POST /accounting/deferrals/{event}/write-off` (`write_off_deferrals`) need it in addition to `finance:write`, else 403.
  Switching cost centres on needs `settings:write`, deleting a series with `into` `events:write`. The table *Parity of REST
  and MCP: special rights* (en, de) names them, `RestMcpParityTest` checks them on both ways.

## [0.41.0] - 2026-11-30

### Added

- **Ignore an incoming payment via REST and MCP (Q27):** `POST /payments/{id}/ignore` and the MCP tool `ignore_payment` do
  what *Ignore* on the page *Payments* does, with the same right (`finance:write`): a payment not assigned yet is booked back
  from *Unclear payments* and removed, logged as `payment.ignored`; importing the statement again brings it back. Ignoring
  an outgoing line of the statement is now logged as well (`bank_line.ignored`).
- **Pay out expense claims without a SEPA file (Q34):** *Pay out* asks how – *Create a SEPA file*, *Already transferred
  (online banking)* or *Paid in cash* – with the bank or cash account that fits and the day (up to today without a file).
  Booked and mailed like every payout; the bank reconciliation matches the statement line with it. REST and MCP: `way` (`sepa`,
  `transferred`, `cash`) on `POST /expense-claims/pay` and `pay_expense_claims`, with the same rights on both ways (Q41):
  `approvals:decide` as every payout (Q43), `way` `sepa` also `finance:sepa` (403 without it); without `way` a token without
  `finance:sepa` records a payout from a bank account as *already transferred*, so its day is today at the latest (before,
  any day was taken).
- **A payout of an expense claim that came back (Q33):** *Payout came back* (German *Rückläufer*) on a paid claim, with a
  reason, books the payout back – on the day the money came back, else of the payout, while that period is open, else
  today –; the claim is approved again and can be paid out anew, also to a corrected IBAN; the person gets a mail; logged as
  `expense_claim.payout_returned`. If the statement shows the payout, the incoming payment with which the money came back
  is chosen and taken off *Unclear payments* – kept as *Payout that came back* (`match` `returned`), so that importing the
  statement again recognises it; the outgoing line keeps confirming the payout. REST
  `POST /expense-claims/{id}/return`, MCP `return_expense_payout`, with `finance:write` like reversing a supplier payment
  (it releases no money: paying the claim out anew needs `approvals:decide` again). A payout in cash (from a cash account) cannot come back
  from the bank: refused, with a pointer to *Correcting mistakes* (counter-booking).

### Changed

- **BREAKING – outgoing lines not matched yet are booked on *Unclear payments* (Q29):** like incoming money not assigned yet
  (R18), an outgoing line of the bank statement that is not matched at the import is booked at once (*Unclear payments* to
  the bank, on the day of the line, new kind of booking *Outgoing payment on Unclear payments* / `bank_line`); matching,
  booking or ignoring it books it back (on the day of the line while its period is open, else today), resetting it or
  reversing the booking it confirmed books it there again. The bank in Kasmin follows the statement from the import on.
  The report *Open items* shows these lines on their own row, *Bank and cash accounts* their number with a link. On an
  existing installation the open lines of earlier imports are booked by the next nightly run or *Book missing documents* –
  in open periods only; lines of closed periods stay as they are. Bank balances of open periods change accordingly.
- **BREAKING – a line with the total of exactly one open SEPA file is matched automatically (Q30):** before, it was only a
  suggestion. With several files of the same total (or a single booking of that amount), or when the line names somebody
  else (the IBAN of a payee not in the file, another transfer or file of Kasmin), the nearest file is only suggested.

## [0.40.0] - 2026-11-30

### Changed

- **BREAKING – Parity of REST and MCP (Q41):** a token decides the same on both ways. Every check that only the MCP layer
  made now sits in the REST API and depends on the token; MCP tools only pass the call on. A token with the switch *May be
  used by AI assistants (MCP)* needs `approvals:decide` in the REST API as well to give or take roles (also through groups),
  to lock a login or lift the lock, to give a supplier or a person an IBAN or another one (also by merging a duplicate that has
  one into a person without), to change who approves an
  automation or one that runs without approval, and to change `mailing_approval_above` or `expense_four_eyes`; it cannot
  create webhooks or change their address or secret, does not see the reason of a login lock (also not in `GET /audit`), and is refused (403) while
  *AI processing allowed* is "None". New test `RestMcpParityTest`: every tool is called via MCP and the same request directly
  via REST with the same token – status and reason must be the same; new tools are covered without a change.
- **BREAKING – Health and safety data are a switch of the token:** `health:read` and `health:write` count only with the new
  switch *Health and safety data* (dialog *Create token*, column in the list, `safety_data` in `GET /me`), for a token for AI
  assistants also only while *AI processing allowed* is "All data" – on REST as on MCP. The update keeps what existing tokens
  could do: the switch is on when they have a health scope (a token for AI assistants still needs "All data" at the time of
  the request, also when the setting is changed after the update).
- **BREAKING – SEPA files need the new scope `finance:sepa`:** `sepa_xml` of `POST /expense-claims/pay` and `sepa` of the
  supplier payments only with it (without it the payout is only recorded, `sepa` is refused with 403), on REST as on MCP.
  Only a human gives it, when creating a token. The update gives it to existing tokens with `finance:write` and without the
  AI switch. `pay_supplier_invoice(s)` take `sepa` (and `per_supplier`), `pay_expense_claims` takes `per_person`.
- **BREAKING – Releasing money needs `approvals:decide` (Q43):** approving expense claims, paying them out and paying supplier
  invoices need `approvals:decide` in addition to `finance:write`, for every token (REST and MCP), also when an outgoing line
  of the bank statement is booked as the payout of expense claims or the payment of a supplier invoice
  (`POST /accounting/outgoing-payments/{id}/book` with `kind` `expense_claims` or `supplier_invoice`); a flat rate assigned
  with a token without it waits for the approval.
- **BREAKING – Amounts with more than two decimal places are refused (Q40):** every field of the REST API and MCP that takes
  money answers `422` with a clear message for e.g. `120.005` instead of rounding to whole cents (one central rule; zeros at the end such as `"120.500"` are fine).
- **BREAKING – Retention periods only in the admin interface (Q42):** `retention_receipt_years` and `retention_iban_days` are
  read only in `GET /settings`; `PATCH /settings` with them (or with any other setting of the new list *Settings only in the
  admin interface*: bank data, the other retention periods, backups, public address, test mode, embedding, time zone, AI
  setting) answers `422` with `interface_only`. `confirm_receipt_files` and `confirm_iban_copies` are gone.
- **"Use accounting" with `finance:write` (Q47):** a `PATCH /settings` that only changes `use_accounting` also works with
  `finance:write`, as treasurers switch it in the admin interface; MCP offers `update_settings` to such a token.
- Documentation: new sections *Switches of a token*, *Settings only in the admin interface* and *Parity of REST and MCP:
  special rights* (table of all special rights, examples) in the API documentation (en, de); expenses, supplier invoices,
  organisations, login, roles, families, custom fields and accounting follow.

## [0.39.1] - 2026-11-30

### Fixed

- **A cancelled event offers no place (0.36):** a registration cancelled after the event was cancelled no longer makes the
  automation *Offer free places to the waitlist* offer its place, and a place offered before the cancellation cannot be
  accepted while the event is cancelled. The proposal to release the places of unpaid invoices waits like the reminders.
- **The legal guardian a minor named on a public form pays from the confirmation on (0.37):** the registration the minor
  made through the form stayed the minor's own – later invoices still went to the minor and the legal guardian did not see
  it in the portal, although the documentation said otherwise. With the confirmation it counts as made by the legal guardian.
- **Carrying the configuration over to other dates of a recurrence no longer removes assigned flat rates (0.36 × R39):** a
  date whose flat rates somebody has – also a person who is not registered – keeps its configuration, like a date with
  registrations (*flat rates are assigned*); before, its rates were replaced and the claims lost the link to their rate.
- **REST/MCP: a member discount is an amount or a percentage, never both (0.38):** sending one to a role that had the other
  stored both (the invoice took the amount, the event form could not be saved any more); now the one sent replaces the
  other, and `null` empties it.
- **MCP: `list_letters` and `mark_letters_printed` with the finance scopes alone (0.37):** as REST and the page *To print*
  let the treasurer print the letters about invoices, the tools are now offered with `finance:read`/`finance:write` too
  (showing only those letters), not only with `mail:read`/`mail:write`.
- **OpenAPI: the choices of the attendance list (0.36):** `columns`, `groups`, `members` and `blank` of
  `GET /events/{event}/lists/{key}` and `…/export` are now in the document.
- **A person with a phone number such as "(02133) 40421" can be saved in the admin interface again (older):** the portal,
  forms, the import and REST take any phone number up to 40 characters, the person form refused those that did not fit its
  pattern – even when only the name was changed (also people of the demo data).
- **Pages of long recurrences no longer time out for people with rights for their own events only (0.36):** the rights of
  an organiser or a leader were worked out again for every date, field and row – the page *Dates of the recurrence* with 200
  dates took 75–97 s (over 15 000 queries), the event form of a date 22 s. They are now worked out once per request (and
  again after a change of events, registrations or roles): about 1 s.
- **At most 40 letters in one PDF (0.37):** 200 letters with invoices took 70 s and 140 MB in DomPDF – more than a web host
  allows (the request broke off with 128 MB). *Print all* and `GET /letters/pdf` now offer parts of 40 (`X-Letters-Parts`);
  address labels of people and groups keep parts of 200, those of the letters follow the parts of the letters.
- **The attendance list as PDF of a large event within the time of a web host (0.36):** one long table took DomPDF over 30 s
  and 130 MB for 300 people with all columns; it is now printed as tables of 25 rows (about a page), each with its header:
  15 s and 42 MB.
- **The attendance list reads the answers once per registration (0.36):** every question column read all answers of the
  registration again, every person its custom fields; 300 people with all columns took 6 s and 7 600 queries on each click
  of the page *Lists* – now 2 s and 1 500.
- **Invoice runs look up the membership type of a role and who is a member once per run (0.38):** a run for 300
  registrations asked for the role and its type 1 400 times; the deposit run now takes about 5.5 s instead of 9 s,
  recalculating the drafts (after every cancellation in the portal) about 8 s instead of 12.
- **Documentation:** the tables of the API documentation name every MCP tool (also `cancel_advance*` of 0.39 and
  `whoami`), the scopes and the parity of recurrences, calendar links, letters and the address book; the menu table has
  *Address book*, *To print* and *Calendar and website*.

### Security

- **The public API of the forms asks for the legal guardian of a minor and the address (0.37):**
  `POST /api/v1/public/forms/{slug}` (for websites) took a minor's registration without a legal guardian and a form with a
  required address without one, which the page of the form refuses. It now checks the same answers (422 otherwise);
  `GET /api/v1/public/forms/{slug}` names `ask_address` and `minors_born_after`.
- **Filament 5.12.3:** the update closes GHSA-qvqf-qc49-v7f8 (the authorization of an open action could be bypassed),
  GHSA-fr8x-76r5-v8vj and GHSA-qv43-q4qj-j3gv of Filament before 5.12.1; Laravel (13.44.1), Livewire (4.4.10) and other
  dependencies are updated with it. Filament now checks the type of text fields: the version shown in the editor of forms and
  mail templates is marked as a number, so saving them keeps working.

## [0.39.0] - 2026-11-30

### Added

- **Budgets are optional (Q3b):** *Global settings → Accounting → Use budgets* (next to cost centres and funds, only with the
  accounting). Off, there is no budget dialog, no *Budget from previous period*, no box *Take over the budgets of the previous
  period* when creating a period, no report *Budget (plan and actual)* (also not in the report pack) and no columns *Budget* and
  *Difference* in the report *Cost centres*; `GET|PUT /accounting/periods/{period}/budgets`, `POST …/budgets/copy`,
  `GET /accounting/reports/budget` and `copy_budgets: true` when creating a period answer **409** with the reason (MCP: the
  same tools answer `HTTP 409`). Budgets entered before are kept and are back when it is switched on. `use_budgets` in
  `GET|PATCH /settings` and in `update_settings` (which now also takes `use_cost_centers` and `use_funds`), with the old and the
  new value in the audit log (`accounting.budgets_changed`).
- **The installers ask about the accounting (Q3b):** the web installer, `kasmin:install` (`--accounting`, `--budgets`,
  `--cost-centers`, `--funds` with `yes`/`no`, asked otherwise) and the container (`KASMIN_ACCOUNTING`, `KASMIN_BUDGETS`,
  `KASMIN_COST_CENTERS`, `KASMIN_FUNDS`) ask *Use accounting?* and, with it, for budgets (off by default), cost centres and
  funds (funds need cost centres). Without an answer – a script without a terminal – Kasmin is installed as before: accounting on,
  the others off. Without the accounting the variables of its parts are ignored (no warning at the start of the container).
- **The variables of a container fill the web installer:** organisation, language, template, standard content, administrator and
  the answers about the accounting (`KASMIN_*`) are filled in on `/install`; what is changed there counts.

- **Correcting mistakes with advances (Q15):** *Cancel a return* and *Cancel the write-off* in the menu of an advance book the
  other way round today; the advance is open again by the amount (also a settled one), with the rights and the four-eyes principle
  as when recording; logged. REST `POST /advances/{id}/returns/{entry}/cancel` and `POST /advances/{id}/write-off/cancel`, MCP
  `cancel_advance_return` and `cancel_advance_write_off`; `returns` of an advance name their `id`. With the four-eyes principle on,
  a return is cancelled by a second person (not the person who has the advance, not the one who recorded the return); while the
  person has an open rest claim of the advance, only after confirming it (box in the dialog; REST/MCP `confirm: true`).
- **Cancel an advance handed out by mistake:** *Cancel the advance* while it has no receipts, returns or write-off – booked the other
  way round today, a line of the bank statement it confirmed (e.g. *paid too much* for the wrong person) is open again, the advance
  is closed (`cancelled_on`). REST `POST /advances/{id}/cancel`, MCP `cancel_advance`.
- **Money paid too much to a person (Q15):** a line of the bank statement is booked as *paid too much to a person*: the bookings
  that are part of it (e.g. the payout) and the difference as an advance to the person, given back or settled with the next
  receipts (REST/MCP `kind` `overpaid` of `book_outgoing_payment`).
- **New help page "Correcting mistakes" / "Fehler korrigieren"** with every case: only Kasmin is wrong → cancel and record anew;
  money really flowed wrongly → the booking stays, the difference is a credit, receivable or advance.

- **Report "Open advances on a day"** (*Accounting → Reports*): every advance handed out by the day with person, handed out on,
  purpose, amount and what is open on that day, from the books; in the report pack when there are open advances on the last day;
  REST `GET /accounting/reports/advances?date=…`, MCP `get_report` with `advances`.

### Changed

- **Income and expenditure account: invoices from before the start are income (Q9).** An invoice issued before the start of the
  accounting and paid afterwards is income of the year the money comes in (cash basis), on the income accounts and cost centres of
  its lines – no longer *Receivables from before the start* among the other receipts. Only what was open on the start day counts.
  Have the tax adviser confirm it with the export.
- **IBAN copies of expense claims (Q17):** deleted as soon as the bank statement confirms the payout (bank reconciliation), at the
  latest after 60 days – the new default instead of "the night after the payout". Installations with the old default (0 days) get
  the new one (migration); another number or *kept for good* stays.
- **BREAKING – units of flat rates are free text (Q18).** The field *Unit* takes any text (up to 30 characters) and suggests the
  standard units (km, day, night, hour, piece – stored as keys, shown translated; typed as *Tag* or *days* they are *day*) and
  every unit used so far. An empty unit is a fixed amount without a quantity: the unit `once` becomes empty (migration), REST
  and MCP answer `unit: null` for it (`once` is still accepted when saving) and add `unit_label`.
- **BREAKING – budgets are off unless chosen.** A new installation has budgets off unless they are chosen in the installer. An
  existing installation that has budgets keeps them on after the update (migration); one without budgets has them off – switch
  them on in the global settings when needed. `kasmin:install` in a terminal asks the new questions; scripts that run it in a
  terminal pass the new options (or `--no-interaction`).

## [0.38.0] - 2026-11-30

### Added

- **Own participant roles (V4).** A role of an event has a **free name** (unique within the event), a **kind** – *participant*,
  *care* or *team* –, the switch *Guests register in this role* and an order; an event has as many roles as it needs, each with
  its own price, places, reserve places, ages, *Registered by*, waitlist order, questions and discounts. The four roles of
  earlier versions (child, junior counsellor, team, guest) are **templates** that fill in the fields. Roles keep a hidden key
  across copies, templates and the season wizard (and a new role takes the key of a role of the same name), so returning
  participants, *Start season*, group rules and automations recognise the same role in every event of a series. The portal
  offers every role that fits (with its name), lists, PDFs, mails (`{{ registration.role }}`), the public page, divisions,
  statistics and the dashboard show the names. A role with registrations cannot be removed. Who registers in the portal, a public form or as a guest takes one role of an
  event (a second registration in another role is refused; the team may register somebody in a second role). Documentation: *Participant roles*
  (new page).
- **Membership for the duration of an event (V3/P2, decisions a–d).** A membership type is *valid for* a calendar year or *the
  duration of an event* (with the text of a consent); per role *Membership for the duration*: who is no member of a yearly type
  on the first day becomes a member of that type from the first to the last day, made as soon as the registration is accepted
  (not on the waitlist, as an offer or an open request), deleted when cancelled before the start, ended on the day of a later
  cancellation, moved with the event, made anew at every event. Never in the yearly run of the fees, no joining fee, not the
  *first membership* of an automatic member number. The fee is a line of its own on the invoice of the first instalment,
  booked on the income account and cost centre of the type; per event *part of the price* (rest = price − fee; the fee never more than the price,
  e.g. of a reduced place) or *in addition*; no line for members and for a place of 0. The **consent** is required in the portal, public forms, the form of a
  guest and the public API, and kept with the registration (when, by whom, the text); the team records a consent given on
  paper. New list *Members for the duration of the event*, the filter *Kind of membership* in the list of people and *Members on
  a day* on the statistics page (members for the duration only when asked for). REST/MCP: `validity`, `consent_text` of
  membership types; `membership_fee` of events and `event_membership_type` of roles; `validity`, `event` in the memberships of a
  person; `membership_consent` when registering; the list `event_members`; `members_on`, `event_members` and `members` in
  `GET /statistics`. The copy of the data (privacy) holds these consents with text, time and source; anonymising keeps them as
  proof like the other consents. Documentation: *Membership for the duration of an event* (new page, with a time line and the
  example of a vision quest).
- **Member discount per event and role (V5).** An amount or a percentage of the price for everybody with a running membership
  of a yearly type on the day of the registration (not for members only for the duration of an event, not for a reduced place);
  on the same instalments as the other discounts, at most what is left, as a **position of its own** (*Member discount −20.00*,
  *Member discount (10 %)*), together with a sibling or role discount (both apply, each its own position), in the invoice run,
  corrections and credit notes, booked on *Discounts granted*, counted in the statistics. REST/MCP: `member_discount`,
  `member_discount_percent` of roles; `member_discount`, `member_discount_label` of invoice lines. Documentation: *Invoices →
  Member discount* with worked examples.

### Changed

- **BREAKING (V4):** what depended on the fixed roles now depends on the properties of a role: access to *own events* and the
  flat rates of an event take roles of the kinds *care* and *team* (before: staff and junior counsellor); divisions divide
  participant and care roles (groups) or participant roles (rooms, duties) by default and spread care and team first; the round
  *Selection* counts events in roles of the kind *participant* (before: as a child); invited guests register in the role
  marked for guests (before: the role guest); the statistics default to all roles of the kind participant (before: child). The
  update names the existing roles in the language of the installation (child → *participant*, junior counsellor → *care*, staff →
  *team*, guest → *participant*, for guests). The installation template *Club without children* names its roles *Participant*,
  *Team* and *Member*.
- **BREAKING (REST/MCP, V4):** roles are given by their **id or exact name** within the event (the old keys `child`,
  `junior_counsellor`, `staff`, `guest` are still accepted for roles that have them); the roles of an event answer with `id`,
  `name`, `kind`, `for_guests` instead of `role`; participations, webhooks (`participation.*`), prices, rounds, divisions,
  public forms, the dashboard and the statistics answer with the **name** in `role` and the id in `role_id`. Automations and
  groups take and show roles of all events by name. `POST /events/{id}/registrations`, offers and released reserve places accept
  the id or the name.
- An instalment of the kind *Membership fee*, an application form and the import of people only take membership types for a
  calendar year.
- With 0.36 and 0.37: the attendance list shows the name of the role, `GET /events/{id}/lists/{key}` and its export take the
  role by id or name; recurring dates copy the own roles with name, kind, order, guests role, member discount and membership
  for the duration (each date makes its own memberships for its day); invoices printed as letters show the member discount as
  a position of its own; `validity` and `consent_text` of membership types are in the OpenAPI document.

### Fixed

- **CI:** merging the coverage of the parallel test processes needs more memory than PHP's default 512 MB; the tests run with 2 GB (`phpunit.xml`).
- **Demo data:** two legal guardians of the same name in one family got the same login address, so generating the demo could fail (an address is the login of one person only since 0.34); the address now carries the number of the legal guardian.

## [0.37.0] - 2026-11-30

### Added

- **Invoices to organisations (V11):** one **address book** of organisations (*Accounting → Address book*) – firms,
  organisers, municipalities –, each a *customer*, a *supplier* or both, with contact person, address, e-mail, VAT number
  (UID), *invoices by post*, IBAN (encrypted), BIC, customer number and note; also while *Use accounting* is off. A single
  invoice goes to a person or to an organisation (*Invoice to*); name, address with *Attn.* the contact person and the VAT
  number are copied onto the invoice (printed as *VAT number of the recipient*) and never change. Credit notes, reminders,
  reminder fees and payment confirmations go to the organisation (its e-mail address; mails without portal links); payments
  are assigned as for people, more than the open amount and the payments of a cancelled invoice become a **credit of the
  organisation**. The accounting keeps receivables and credits per organisation (the organisation in the line, also in the
  opening, the report *Open items* and typed bookings on receivables and credits). REST `GET|POST /organisations`,
  `GET|PATCH|DELETE /organisations/{organisation}`, `organisation` in `POST /invoices` and `GET /invoices`, `organisation` and
  `payer_vat_id` of invoices, `credit_of_organisation` of payments, `lines.*.organisation` of bookings; MCP
  `list_organisations`, `get_organisation`, `create_organisation`, `update_organisation`, `delete_organisation`, `create_invoice`
  with `organisation`. Documentation: *Address book* (new page).
- **Letters for people without e-mail (V10):** *Letters by post* on a person (person page, REST/MCP `postal_mail`, import column
  `postal_mail`; suggested for a new person without e-mail address – in the form while none is entered, in REST, MCP and the
  import for new people without e-mail and legal guardians) and *Invoices by post* on an organisation. What Kasmin would mail
  to them – invoices, reminders, payment confirmations, mailings and invitations, the mails of automations – becomes a
  **letter** instead (also with an e-mail address; never a newsletter): an entry of the mail log with the address *by post*
  and the status *To print*, never sent by the queue. The new page **Communication → To print** (with the number waiting in the
  menu; for the permissions *Mailings and mail log* or *Finance* – with *Finance* alone, also via REST, only the letters about
  invoices and to organisations) prints them as **one PDF** – every letter on its own pages
  with the address field for window envelopes (DIN 5008 form B / ÖNORM A 1080: 20 mm from the left, 45 mm from the top, fold
  and hole marks), the subject and the text of the mail with links written out and no personal login link, its invoices on
  pages of their own behind it – and marks them as printed (or puts them back); the address is the one at the time of
  printing, letters without an address stay in the queue. Mailings hold the letters with the mails and put them into the queue
  when they are sent; an adult by post without legal guardians gets the mails meant for the person itself instead of nobody.
  **Address labels** (A4 sheets 3 × 8, 3 × 7, 2 × 8, 2 × 7 without margins, starting at any label) for selected people, the
  members of a group and the letters to print. At most **200 letters or labels in one PDF** (the limits of web hosts); more
  are printed in parts (*Part* 1–200, 201–400 …; REST `part` with the headers `X-Letters-Parts` / `X-Labels-Parts`). The list of people filters *by post*, *no e-mail address and not by post* and
  *by e-mail* and switches *by post* for a selection. REST `GET /letters`, `GET /letters/pdf`, `POST /letters/printed`,
  `GET /labels`; MCP `list_letters`, `mark_letters_printed`; `postal_mail` of people. Documentation: *Letters for people
  without e-mail* (new page).
- **Public forms: address and minors (V9):** *Ask for the address* (*No*, *Optional*, *Required*) on forms for an event and
  applications – the address becomes the address of a new person and fills a missing one (never replaced). While children and
  legal guardians are used, a **minor** (younger than *Guardianship ends at age* on the day of sending) names a legal guardian:
  first and last name, e-mail address and consent (shown by the date of birth, required for minors). After the minor confirmed
  its address and is registered, the legal guardian gets a mail (double opt-in, 14 days); only its confirmation links the two –
  the legal guardian is found by e-mail address and name or made new (never with the login address of somebody else), pays for
  the minor from then on and gets its address if it has none. Both consents are saved with their text. The mail has a neutral subject with the name of the organisation (the name from the form only in
  the text, without links); at most 3 such mails a day go to one address or come from one address of a form – above that
  nothing is sent and the administration is notified. A minor that already
  has legal guardians, was known before (found by e-mail address and name – the link proves the mailbox, not the person) or
  cannot get another one gets none from a form; the administration is notified. The e-mail address of
  a minor from a public form is never a login address. `ask_address` in `GET /public-forms`; address and `guardian` in the
  answers of `GET /public-submissions`. Documentation: *Registration → Address and minors*.

### Changed

- **BREAKING – suppliers are part of the address book (V11):** the table `suppliers` is now `organisations`; every supplier of
  before is an organisation that is a supplier (same number, name, IBAN, customer number; supplier invoices, payments and
  bookings keep it). The page *Suppliers* is *Address book*; a supplier invoice for an entry that is only a customer makes it a
  supplier. REST `GET|POST /accounting/suppliers`, `PATCH|DELETE /accounting/suppliers/{supplier}` and the MCP tools
  `list_suppliers`, `create_supplier`, `update_supplier`, `delete_supplier` are gone – use `/organisations` and the tools of the
  address book (`POST /organisations` needs `is_supplier` or `is_customer`). An organisation stays a supplier while it has
  supplier invoices and a customer while it has invoices; deleting needs no invoices, supplier invoices, payments and bookings.
- The report *Open items* names its second column *Person, organisation or supplier*.
- **BREAKING – public forms for an event or an application require the legal guardian of a minor** (name, e-mail
  address, consent) while children and legal guardians are used; before, minors registered without one.
- The mail log has the statuses *To print* and *Printed* and the filter *Way* (e-mail or by post); `GET /outgoing-mails` lists
  letters with the status `print` or `printed`. The PDF of an invoice is built from two partial views (unchanged look), so a
  letter can print it behind itself.

## [0.36.0] - 2026-11-30

### Added

- **Recurring dates** (V14): *Repeat* on an event makes its further dates by a rule – every n days; every n weeks on chosen
  weekdays; every n months on a day of the month or on the first, second, third, fourth or last weekday – until a day or for a
  number of dates (at most 200, at most 5 years; a month without the day is left out). Every date is a copy of the event with
  roles, prices, payment plan, questions, registration rounds, documents and flat rates at the same time of day, and an event
  of its own: moved, changed or cancelled alone, with its own registrations; the status of a new date follows the event but not
  before its own dates. *Save for other dates* carries the changes (or all details: title, place, times, texts, settings) to
  *this and the following* or *all* dates, and on request roles, prices, payment plan and questions to the dates without
  registrations; cancelled and finished dates and dates the person may not edit stay. *Change the rule* from a day on extends,
  ends earlier or changes the pattern: dates that no longer fit are removed while nobody is registered and no invoice or booking
  names them, the others stay and are named; new days are copied from the last date before. *Make single events* dissolves it.
  Page *Recurring dates* with every date (moved, cancelled, registrations). REST `GET|POST /recurrences`,
  `GET|PATCH|DELETE /recurrences/{id}`, `POST /recurrences/{id}/apply` (all with `dry_run`), `recurrence` of an event; MCP
  `list_recurrences`, `get_recurrence`, `create_recurrence`, `update_recurrence`, `apply_to_recurrence`, `delete_recurrence`.
- **Cancelling an event**: the status *Cancelled* (*Cancel the event*, *Cancel this date*; *Take place after all*). The event
  stays in the lists, on its public page (marked), in the list of dates and in the calendar feeds (`STATUS:CANCELLED`); nobody
  can register, the status by date leaves it alone, registrations stay (the dialog says how many people to tell).
- **Calendar feeds and the list of dates for websites** (V14): `/calendar.ics` – the events with a public page (not drafts or
  archived; also cancelled ones), filters `series` and `recurrence`, times in UTC with the time zone of the settings
  (`X-WR-TIMEZONE`), a stable `UID` per event, from 90 days back, at most 500. `/calendar` – the upcoming public events by month
  with organiser and cancellations, to embed with `?embed=1` on the websites of the settings (like the public forms), the same
  filters and `limit`. Page *Events → Calendar and website* with the addresses per series and the code to embed.
  `GET /api/v1/public/events` has `organiser`, `series`, `series_id`, `recurrence` and the filters `series`, `recurrence`.
- **Personal calendar feed** (V14): in the portal (*Profile → Calendar subscription*) every person makes a secret address
  with its own registrations, those of its children, the events it organises and those it has a role for (tentative while
  requested, offered or on the waitlist). Shown once, only its hash is stored; a new address ends the old one; the person ends it
  in the portal, administrators and *People: edit* on the person page, REST `DELETE /people/{id}/calendar-link`, MCP
  `revoke_calendar_link`; the emergency lock and anonymising end it. `GET /people/{id}/calendar-link`, `GET /calendar`; MCP
  `get_calendar_link`, `get_calendar_addresses`. Every change in the audit log (category *Login and security*).
- **Organiser of an event and delegation** (V14): the field *Organiser* (a person) in the event form, the list of events, the
  public page, the list of dates, the calendar feeds and the attendance list. New right of a role **May create own events**: whoever
  has it enters events (new, from a template, as a copy) only with itself as organiser and sees and edits only the events it
  organises (with participants and lists), deletes them while nobody is registered; administrators and roles with *Events: edit*
  for everything enter any person. Checked whenever an event is saved, also via REST/MCP (`organiser` on events, filters
  `organiser` and `series` of `GET /events`, `create_own_events` in `GET /roles`). Also through roles of groups. New standard role
  **Event organiser** (own events, *People: view*, *Events: edit*, may create own events), also added to existing installations.
- **Attendance list to sign** (V12) for every event (*Lists → Attendance list (to sign)*): number, name, chosen columns – role,
  status, date of birth, age, gender, legal guardians, phone, e-mail, address, custom fields with the rights of their area,
  questions of the event (never confidential ones) – and a column *Signature*; by default the role and the questions marked
  *Attendance list* in the form (e.g. a proxy for the general meeting). Optionally one part per group of people (members on the day
  of the event) with the members who are not registered, and empty rows. PDF with a page per part, XLSX, CSV; REST
  `GET /events/{id}/lists/attendance` (`columns`, `groups`, `members`, `blank`, `sections`) and
  `GET /events/{id}/lists/{key}/export?format=pdf|xlsx|csv` for every list; MCP `get_event_list` with the choices.
- Documentation: *Recurring dates, calendars and organisers* (new page, de/en, with examples and drawings), the attendance list
  in *Lists*, the general meeting as an event in *Events*, delegation in *Roles*, the API.

### Changed

- Roles that count for the own events also count for the events the person **organises** (besides the events they were given
  for and those it takes part in as team member) – for the areas *Events* and *People* only; *Safety*, *Finance* and the
  other areas need the role for the event or a confirmed place in the team.
- **Payment reminders of cancelled events**: while an event is cancelled, its invoices get no automatic payment reminders and
  no reminder fees (the invoices stay; the cancel dialog names the open ones); with *Take place after all* they go on.
- *Copy* and *Save as template* of a date of a recurring event make a single event.

## [0.35.0] - 2026-11-30

### Changed (development)

- **Tests in parallel:** `php artisan test --parallel` (ParaTest, `brianium/paratest` as a development dependency) runs
  the suite in one process per core – in the CI and as the recommended call locally (SQLite and MariaDB). On
  MariaDB/MySQL every process has its own database `kasmin_test_<n>` (the CI gives the database user the right to create
  them; locally a one-time `GRANT`, see `docs/development/ci.md`), and `tests/TestCase.php` gives every process its own
  storage folder (locks, update files, backups, uploads, logs). Same tests, same results; coverage and badges as before.
- **The CI runs once per change.** `ci.yml` runs on pushes to `main` and `develop`, on tags
  `vX.Y.Z`, for pull requests, weekly and by hand – no longer for a push to any other branch, so a branch is tested
  through its pull request (a draft is enough) and no longer twice. A new commit cancels the run of the pull request (or
  of `develop`) before; runs of `main`, tags and the weekly run are never cancelled. The Docker image of a feature branch
  (`:<branch>`) now comes from its pull request (not for forks); the development package `dev-<branch>` is still built
  on every push.
- **Smaller test matrix for pull requests to `develop`:** PHP 8.3 and 8.6, each with MariaDB and MySQL (4 jobs instead
  of 7). The full matrix PHP 8.3–8.6 × MariaDB, MySQL (8 jobs; MySQL with PHP 8.6 is new) runs for pushes to `main` and
  `develop`, tags, pull requests to `main` or from/to `release/*` and `hotfix/*`, the weekly and manual runs. PHP 8.6
  stays experimental. All other jobs are unchanged.

## [0.34.1] - 2026-11-30

### Fixed

- **Invoice runs of an event with many paying people are fast again.** 0.34.0 loaded all participations and families of the
  event again for every paying person and worked out the age of every participant each time: 400 children with 162 paying
  people took 115 s instead of 5 s (the button *Create invoice drafts* ran into the time limit of the web server).
  Refreshing the drafts after a change of a registration (portal, list of participants, REST) took over 100 s, and the
  invoice automation worked out every pending payer again for every item. Now the event is loaded once per run (10 s,
  7 s for refreshing), with the same invoices and discounts.
- The step *Create invoice draft* of an own automation made the draft out to any legal guardian of a child (the first the
  database gave), not to its paying legal guardian (R2).
- Portal *Emergency contacts*: saving the contacts again deleted the note the administration had written for a contact (the
  page had no field for it; now it has), and a contact with a name but no phone number was left out without a word (now the
  page says that the phone number is missing).
- MCP `save_emergency_contacts` without the argument `contacts` removed all further emergency contacts of the person (which
  also apply to its children); it is now refused like the REST call. An empty list still removes them.
- `PUT /people/{id}/newsletter` (MCP `set_person_newsletter`) subscribed a person without an e-mail address (the person page
  offers it only with one): now 422. `PATCH /newsletter` with only `ask` changed the setting without an entry in the audit
  log.
- The tabs *Memberships* and *Emergency contacts* of the person page and *Roles* of the group page named their records by the
  class in the German interface (*Keine memberships*, *Group Role Assignment erstellen*); they have names in both languages
  now.
- With *Use children and legal guardians* switched off, some forms still offered choices about children: *What a child
  registers itself* in the organisation settings (under the heading *Children and legal guardians*), forms *for children*,
  *One mail per recipient (all children in one)* in mailings, *Legal guardians* as recipients of automations, the waitlist
  priority *Sibling takes part* and *Register a child* on the public page of an event. A choice stored before stays
  selectable.
- The form builder now offers the list *Swimmers* under *Used in lists* of a question (0.34.0 described it, but only REST/MCP
  could set it).
- Documentation (de/en): the example of a payer change in *Families* (only a legal guardian of the child can pay for it), what
  ordinary mailings with a newsletter template and changes after preparing do (*Newsletter*, *Mail*), the newsletter switch in
  the portal while it is off, the yearly fee and joining fee of several memberships, the year of leaving and the limit of 20
  instalments (*Memberships*), a child with an own login and the registrations of its legal guardians, further login addresses
  from an import or the API, the MCP tools of memberships, roles of groups and the newsletter (*API*), the key backup in the
  audit categories (*Data protection*).
- The hint of the template editor for the group *General* still listed the placeholder *family*, which 0.34.0 removed.
- OpenAPI: the request bodies of `POST /person-fields`, `PATCH /person-fields/{field}`, `POST|PATCH /membership-types` (with
  the joining fee and the first year of 0.34) and `use_children` of `PATCH /settings` were missing from the document (the
  validation lives in helpers Scramble does not read).
- Texts of the API (OpenAPI and MCP): the import no longer speaks of families, a request acts for the person of the token,
  `GET /people/{id}/login` and MCP `get_login` no longer promise a confirmation date, the refusal `anonymised` (an anonymised
  person answers 404) or the reason of a lock to AI assistants.
- Validation messages in German: a German installation showed every message of a form in English (*The name field is
  required.*), as Laravel brings them only in English – in the admin interface, the portal, the public forms and the
  installer. `lang/de/validation.php` has all rules now.
- Import wizard with *Use children and legal guardians* off: the columns of legal guardians and *family* were still offered
  and guessed from the file (every such row was then refused), and the section *Families* was shown.

### Security

- The list of public submissions in REST (`GET /public-submissions`, accept, reject) and MCP (`list_public_submissions`)
  showed the answer to a question on a custom field of a protected area (e.g. *Safety*) to every token with `people:read`; it
  is now listed under `hidden` unless the token has the scope of the field, as on the page of the submissions.
- Anonymising a child moved the answers its legal guardians gave *once per family* to any sibling in the event, also to a half
  sibling, whose other legal guardians could then read them (against the rule of 0.34.0 that only children with exactly the
  same legal guardians share them). They now go only to such a child, otherwise they are deleted.
- A token with `people:write` (REST, MCP, import through the API) could still give a login address to somebody whose role for
  the admin interface – directly or through a group – begins later; on that day the address opened the admin interface. Such
  people are now treated like those who have the role today.

## [0.34.0] - 2026-11-29

### Added

- **Adults keep their own details (V7):** every person form is *for children* (people with a running legal guardian,
  filled in by the legal guardians), *for adults* (filled in by the person itself) or *for everybody* (default); the age
  limit counts in addition. Adults fill in and confirm their own forms in the portal – the safety sheet included – with
  the same versions, yearly confirmation, encryption, rights and audit log as for children; the form links to the own
  emergency contacts, the start page asks for a missing sheet before an event, and the list *Still missing* shows the
  own phone. `applies_to` in the form definition (`GET|PUT /forms/{form}/definition`, `save_form_definition`) and in
  `GET /forms`.
- **Kitchen, medical, insurance and swimmers lists also from the questions of the event:** a question marked for a list
  (*Used in lists*) is a column of that list for the roles that ask it – with and without children and legal guardians.
- **Installation templates (V8):** the web installer, `kasmin:install` (`--template=camp|club`, asked otherwise) and the
  container (`KASMIN_TEMPLATE`) ask for *Children's and youth camp* (what Kasmin installed before) or *Club without
  children*: children and legal guardians off, a form *Emergency contact and health* for adults instead of the safety
  sheet, *Member number* and *Member since* as custom fields, club membership types, event types without children's roles
  (also a general meeting), the standard automations without those for children, roles *Event leader* and *Team*.
  Everything is an ordinary setting or record afterwards; the documentation shows what each template makes and how to
  switch. The demo data stay a camp.
- **Custom fields wherever people appear (V8):** the list of participants of an event takes chosen custom fields as
  columns (page, PDF/XLSX/CSV, `GET /events/{id}/lists/participants?fields=…`, `get_event_list`); rules of groups and
  conditions of automations on a custom field (*has a value*, *is*, *contains*, *from … to*, dates also `today+30`); the
  people import reads columns `field:<field>` (file, Webling, REST, MCP; the wizard maps them, the rollback restores the
  values before); per field *In the portal*: not shown (default), shown or changed by the person under *My data* (legal
  guardians for their children; `portal` in REST/MCP); a question of an event or of a public form can be a custom field
  – the answer fills an empty field, and in the portal also replaces a value the person may change. The area of a field
  limits who sees and changes it everywhere, also in the API (the scope of the area).

- **Memberships in the admin interface** (V2). The person page has a tab *Memberships* with the whole history: add a membership
  (type, first day, optional last day), end it on a day, correct its days or delete one entered by mistake; people (view) see it,
  people (edit) change it. Two memberships of the same type never overlap (different types may). The list of people shows the
  membership, *Member since* and *Member until* as columns and filters by state on a day (running, ended, begins later, none, of one
  type or any); the bulk action *End membership on …* gives every membership that still runs on that day this last day (of one
  type or all; later ones stay). The group rule *Membership* checks the first and the last day (before only the last). REST:
  `status` per membership, `starts_on` in `PATCH /people/{id}/memberships/{m}`, `DELETE /people/{id}/memberships/{m}`,
  `POST /memberships/end`; MCP `delete_membership`, `end_memberships`. Documentation: *Memberships* (new page).
- **Joining fee and the fee of the year of joining** (V18). A membership type has a *joining fee* – once, or in up to 20 yearly
  instalments (2,500.00 in 3: 833.34 + 833.33 + 833.33) – and a rule for the fee in the year of joining: the full fee, a share from a
  day of the year (e.g. 50 % from 1 July, or 0 % from 1 October) or by months (joining on 15 March pays 10/12). The yearly run of the
  membership fees charges the next instalment as a line of its own (*Joining fee – name (instalment 1 of 3)*) on the income account
  and cost centre of the type, at most one per year, and catches up a year that was skipped. A new membership takes the joining fee
  of its type as it is that day; on the person page and in the API it can be changed or waived (0). Memberships from before 0.34 and
  imported ones owe none. REST/MCP: `joining_fee`, `joining_fee_installments`, `first_year`, `first_year_from`, `first_year_percent`
  of membership types, `joining_fee` of memberships. The documentation has worked examples with numbers.
- **Roles through groups** (V17/R26, "rights through groups: A"). A role can be given to a group kept by hand – optionally only for
  one event, as to a person (e.g. *Team summer camp 2027* → *Counsellor* for that camp). Everybody in the group has the role while a
  member; whoever leaves the group loses it at once. Never the role administrator, never a group by rules or with a waitlist (such a
  group can then not change its kind or get a waitlist). Only administrators give and take these roles **and** add or remove the
  members of such a group (by hand, in bulk, by an import, by the API with `roles:write`, via MCP also `approvals:decide`);
  automations, public forms, payments and waitlists never add anybody to it. Members of a role for the admin interface get a login address.
  Rights, own events, approvers of automations and of expense claims and the group rule *Role* read both kinds of assignments with a
  fixed number of queries. Every change (role of a group, member joining or leaving) is in the audit log. Tab *Roles* on the page of
  the group, roles through groups on the person page; REST `GET|POST /groups/{g}/roles`, `DELETE /groups/{g}/roles/{a}`, `roles` in
  the groups, `via_groups` in `GET /people/{id}/roles`; MCP `list_group_roles`, `assign_group_role`, `remove_group_role`.
- **Newsletter** (R26). *Communication → Newsletter* switches it on for the installation; on, an active public form of the kind
  *Newsletter* must be linked as its sign-up (double opt-in by the link in the mail, as before). Every person – also members and
  participants – subscribes and unsubscribes: a switch in the portal profile, an action on the person page (with the consent of the
  person, saved with the source *admin*) and a signed link without login in **every** newsletter mail (a page with a button – opening
  the link changes nothing –, a confirmation, the one-click unsubscribe of mail programs). A mailing becomes a newsletter by its new
  switch *Newsletter*: it goes only to subscribed people, each to the person itself, one mail each; without groups, event or people
  to everybody subscribed; others chosen are listed as *not subscribed*. Every change is a consent with its source and is in the
  audit log. REST `GET|PATCH /newsletter`, `GET /newsletter/subscribers`, `GET|PUT /people/{id}/newsletter`, `newsletter` in
  `POST /mailings`; MCP `get_newsletter`, `update_newsletter`, `list_newsletter_subscribers`, `get_person_newsletter`,
  `set_person_newsletter`. Documentation: *Newsletter* (new page).
- **A label only once per form** (R14). The form builder, `PUT /forms/{form}/definition` and MCP refuse two fields with the same label
  in one form (without regard to case and spaces). Forms of earlier versions with a label twice are not renamed: the update raises a
  system notification, and the system status lists them until one label is changed.

- **Custom fields for people (V8)** – *People → Custom fields* (roles that edit the settings): text, number, date, a choice of one
  or of several, and an **automatic number** (member number) with an own format (`M-{number:4}`, `{year}-{number}`), given out to
  every new person, with the first membership or only by hand – under a lock of the field and a unique index, so never twice, also
  not by two requests at the same moment; numbers typed in by hand are skipped. Per field: required, unique, order, who sees and
  who edits it (an area of the permissions, e.g. *Safety*), and for dates a **reminder before expiry** (a notification of the new
  topic *Expiring dates* N days before, only to subscribers who may see the field; the person page colours the date). On the person
  page (section *More details*), as columns and filter conditions of the list of people (and so in its export), as placeholders in
  mails (`{{ recipient.fields.<key>|default('') }}`, listed by name in the editor; only fields of the area *People*: a mail is
  also seen in the preview, the review of a mailing and the mail log), in the copy of a person's data, deleted when a
  person is anonymised, kept when duplicates are merged. Unencrypted on purpose – confidential data stay in forms. REST
  `GET|POST /person-fields`, `PATCH|DELETE /person-fields/{field}`, `POST /person-fields/{field}/numbers`,
  `GET|PATCH /people/{id}/fields`, `fields` in `GET /people/{id}`, filter `field`/`field_value`/`field_from`/`field_to` of
  `GET /people`; MCP `list_person_fields`, `create_person_field`, `update_person_field`, `delete_person_field`,
  `assign_person_numbers`, `get_person_field_values`, `set_person_field_values` (fields of the area *Safety* need `health:read` /
  `health:write`). Documentation: *Custom fields* (en, de) with examples.
- **Save the key of the installation (S1)** – *Administration → System → System status → Save the key* (administrators only): after
  confirming again (code of the authenticator app, or a one-time code by mail), the `APP_KEY` is shown once or downloaded as a JSON
  file encrypted with an own password (Argon2id + XChaCha20-Poly1305 of libsodium; the documentation shows how to open it with PHP or
  Python, without Kasmin). Kasmin remembers when the key in use was saved (by its fingerprint – a new key counts as not saved),
  shows it in the system status and reminds the administrators with a system notification while it was never saved; every saving,
  code and failed confirmation is in the audit log. Deliberately not in the REST API or MCP (documented why). The documentation says
  what the encryption protects and what not, and how to restore with backup and key.
- **Disclaimer (N4)** in the README, on the installation page of the documentation, in the set-up script, in the web installer
  (confirmed before installing; who, when and where is stored with the installation), in `kasmin:install` (asked, or
  `--accept-disclaimer`) and on the system page under *About Kasmin*, where administrators confirm it when a script or a container
  installed Kasmin without the confirmation.
- **InnoDB is checked (R26):** the installers (`kasmin-setup.php`, `/install`, `kasmin:install`) refuse a database server without
  InnoDB with a clear message; the system status reports every table that is not InnoDB as an error (with a system notification)
  and converts them after a backup with *Convert the tables to InnoDB*. The update to 0.34 converts tables that are still
  MyISAM first (after its backup): the new tables have foreign keys to them, which InnoDB refuses. SQLite skips the checks.
- Notifications can need a right besides their topic (column `area` of `notification_events`); the PHP extension `sodium` is listed
  as recommended.

- **Switch "Use children and legal guardians"** (V6) in *Administration → Global settings* (administrators) and in REST/MCP
  (`use_children` in `GET|PATCH /settings`, `update_settings`); on by default. Off, Kasmin is a plain club management: no legal
  guardians and children on the person page and in the portal (no *Add a child*, no invitations), no sibling discount and no
  "counts as sibling", no sibling option in divisions and on the waitlist, no settings for children (legal guardians per child,
  own login from age, guardianship ends at age, notes on the gender of a child), the automations *Notice when a child reaches an
  age* and the junior step of *Start season* plan nothing, templates and mailings have no choice of recipients, the import refuses
  legal guardian columns, and adding a legal guardian answers 422. Switching off only while nobody has a running legal guardian
  (with the number of links in the message); switching on always; both in the audit log.
- **Paying legal guardian per child** (R2, R22): exactly one of the legal guardians pays – by default the one who adds or registers
  the child, or the first one linked; changed by the administration (*Pays from now on*), by any legal guardian on the child's page
  in the portal, REST `PUT /people/{id}/payer` and MCP `set_payer`. When that guardianship ends, the next legal guardian pays.
  Credits belong to the paying person (`payments.payer_id`).
- **Address and emergency contacts per person** (R2): every person has its own address (person page, portal profile, the page of
  each own child, `PATCH /people/{id}` / `update_person`); a child added in the portal takes the address of its paying legal
  guardian. Further emergency contacts (up to ten) belong to the person who enters them and apply to it and its children; the legal
  guardians are emergency contacts automatically, in the order they choose per child (portal *Emergency contacts*, the person page,
  `GET|PUT /people/{id}/emergency-contacts`, MCP `get_emergency_contacts`, `save_emergency_contacts`).
- **Legal guardians on the person page:** add, end and choose who pays (section *Legal guardians*), link children (section
  *Children*), keep the emergency contacts (section *Emergency contacts*). Invitations of further legal guardians in the portal are
  for chosen children.
- Documentation: *Families, legal guardians and who pays* (de/en) with drawings and a worked example of the sibling discount across
  two payers.

- **Login for every person with a confirmed e-mail address** (V17/R26 new). There is no switch *Can log in*: every person who
  has a login address (an e-mail address used for *Login*), is not locked or anonymised and – with children and legal guardians –
  has reached the minimum age for an own login may log in and look after itself in the portal. Addresses from outside (sign-up,
  public forms, invitations, change of address) are confirmed by their link before they are stored; an address the
  administration enters is confirmed by the first login with a code or the link of a login mail. An address is the login of one
  person only (422 for a second one; public forms and the import give a new person the address without *Login*; a sign-up with
  such an address logs in the person who has it).
  The person page shows the login: allowed or why not, the login addresses with *confirmed* / *not confirmed yet*, last login,
  second factor, a lock. REST `GET /people/{id}/login`, MCP `get_login`.
- **Emergency action *Lock the login for now*** (V17): administrators only (person page; REST `POST /people/{id}/login/lock` and
  `…/unlock` with the new scope `logins:write`, MCP `lock_login`/`unlock_login` also with `approvals:decide`). A reason is required
  and kept in the audit log, as is lifting the lock. Locking ends at once all sessions and remembered devices, login links and
  codes, links in mails, approval links, a pending change of the address and the API tokens of the person; the guard finds only
  people who may log in, so also sessions outside the database end at the next request. Administrators cannot lock themselves,
  the last administrator who can log in cannot be locked. The rights under the GDPR stay (by mail or letter). While a login is
  locked, administrators may replace a confirmed login address in the person form. The lock also ends open invitations of further
  legal guardians the person sent, and every session from before it stays ended after the lock is lifted (also in a session
  store outside the database).
- **Children before the minimum age** (R26): people (edit) can allow a child to log in before the minimum age of the settings –
  with a warning that it differs from them – and withdraw it (the child is logged out everywhere); REST
  `POST /people/{id}/login/early`, MCP `set_early_login`. Legal guardians give their children an own login address from the
  minimum age, as before.
- **Portal per link** (V17): *Delete my data* in the portal profile – the deletion request no longer needs the link of a mail; the
  start page shows members their memberships. Everybody who may log in sees the own data, the copy of the data and the newsletter
  switch; members also their invoices, legal guardians their children.
- Documentation: *Login* (de/en) with who may log in, confirmed addresses, the emergency lock, children and the upgrade, with
  examples and drawings.
- **Categories of the audit log** (Q6): every entry has exactly one of ten categories – login and security, people and
  memberships, events and registrations, forms, safety data, finance and accounting, mail and mailings, automations and
  approvals, data protection, settings and system –, given from its action when it is written (one list in
  `App\Support\Audit\AuditCategories`; a test makes sure every action in the code has one). Forms with confidential fields and
  lists with health data are safety data, an export of a table belongs to the area of its page. The update gives existing entries
  their category. Filter and column in *Audit log*, `GET /audit?category=finance,privacy` and `read_audit_log` (`category`); every
  entry has its `category`.
- **The permission *Audit log* for all or selected categories** (Q6): *Administration → Roles → Audit log: categories*. Entries of
  other categories are not shown to the role – in the list, the details, the filter, the exports and through REST/MCP. Roles that
  had the permission keep all categories.
- **Standard role *Auditor with audit log*** (Q6): the auditor (*Finance: view*) plus the audit log of the category *Finance and
  accounting*; also added to existing installations. The role *Auditor* stays without the audit log.
- **Budgets of the previous period on request** (Q3): a new period starts without a budget; *Take over the budgets of the previous
  period* when creating it (off by default) and the button *Budget from previous period* – at once while the period has no budget
  value, otherwise only after a dialog with their number and the box *Yes, I want to overwrite X values*; never into a closed period.
  REST `POST /accounting/periods/{period}/budgets/copy` (`422` with `values` without `confirm_overwrite`), `copy_budgets` on
  `POST /accounting/periods`, MCP `copy_budgets`; recorded in the audit log (`period.budgets_copied`).
- **Invoice drafts of own automations on an income account and a cost centre of their own** (Q2): the step *Create invoice draft* has
  *Income account* and *Cost centre* like the lines of single invoices (suggested *Other income* and its standard cost centre; shown
  while the accounting and the cost centres are used); an account switched off since stops the step with an error. REST/MCP:
  `revenue_account` and `cost_center` in the step (id or exact name).
- Documentation (de/en): categories of the audit log with examples (*Data protection*), all or selected categories and the new role
  (*Roles and permissions*), taking over a budget (*Accounting*), invoice drafts of automations (*Automations*), API.

### Changed

- **BREAKING – login and person are one** (R26, "Login and person merged: A"). The person is the login (`App\Models\Person`
  implements the login of Laravel and Filament); the table `users` and Laravel's unused password reset tokens are gone. Remember
  token, second factor, last login, lock and early login are fields of the person; sessions, login links and codes, API tokens,
  approval links and approvals, notifications, saved views, system notifications (`system_notification_person`) and every
  "created/changed/decided by" point to the person. The update moves the fields and every reference to the person of each old
  login (even with crossed numbers), keeps the address of each login as a login address of its person (confirmed if it was used)
  and turns audit entries of the actor `user` into `person`. Administrators log in during the pending upgrade with the old tables
  and stay logged in; all other sessions and remembered devices of the versions before end – everybody logs in again with a new
  link or code. REST: `GET /me` answers `person` (`id` – the public id –, `name`) instead of `user`; `decided_by`, `changed_by` are the name of the
  person; the audit log has the actor type `person` instead of `user`. `kasmin:login-link` looks up the person by its login address.
- A person who gets a role for the admin interface gets its primary address as login address instead of an own login; who may
  approve expense claims or automations and who gets system notifications are people who may log in (not locked). A confirmed
  login address can be removed neither in the person form nor via REST (the person changes it in the portal).
- The data export of a person has a section *login* (addresses, confirmed, last login, second factor, lock and reason).

- Children with their own login only read their forms, adults fill in theirs; before, a person under 18 without a legal
  guardian could not change its own forms and adults only read their safety sheet. Likewise a child with an own login no
  longer cancels a registration its legal guardians made, changes its answers or answers an offered place (its own
  registrations it still changes).
- Changes of a form with emergency contacts go to the notification topic *Safety sheets*, and the dashboard counts the
  safety sheet or else the first form with emergency contacts.

- **BREAKING – "Stay informed" is now "Newsletter".** The kind of public form `interest` is `newsletter` (in the admin interface,
  REST and MCP); existing forms are changed by the update. A form of this kind is open only while the newsletter is on, and other
  public forms ask for the newsletter only then. The setting *Ask for the newsletter on public forms* moved from the organisation
  settings to the newsletter page. An installation that has an active form of this kind gets the newsletter switched on with it.
- **BREAKING – who gets a newsletter.** Before, a mailing with a template of the category *Newsletter* went to all chosen recipients
  except those who had unsubscribed. Now a mailing is a newsletter only by its switch *Newsletter* and goes only to people who
  **subscribed** (their latest newsletter consent); mailings of earlier versions with such a template get the switch. Ordinary
  mailings respect *Receive no more information about events* and the opt-outs per series and group, as before, and with a
  template of the category *Newsletter* also a refusal of the newsletter. Who unsubscribes while a newsletter waits in the queue
  (or everybody when it is switched off) does not get it; a prepared mailing that is changed is a draft again.
- **BREAKING – portal addresses of forms use the number of the form** (R15): `/portal/children/{child}/forms/12` instead of
  `…/forms/safety_sheet`. Old addresses are not forwarded.
- **BREAKING – memberships of one type never overlap.** The API refused only a second *running* membership of a type; now any overlap
  of the periods is refused (422, field `type`), also in the admin interface.
- The membership fees of a year count one yearly fee per person – the one of the membership that began first among those whose
  type has a yearly fee (a membership without one, e.g. paid for life, never hides another); a joining fee is owed by each
  membership that has one. A run started twice, or two runs at the same moment, and an approval sent twice invoice once.

- **BREAKING:** a database server without **InnoDB** is no longer supported: MariaDB and MySQL always create tables with InnoDB
  (`engine` in `config/database.php`, no longer the default of the server), and the installers refuse a server without it.
- README and documentation: Kasmin is an association management for organisations with events, especially children's and youth
  camps (V1).

- **BREAKING: families are no longer stored** (R2). Everybody linked through child ↔ legal guardian is one family automatically
  (siblings, half and step siblings, large patchwork families); the sibling discount, the waitlist priority *Sibling takes part*,
  divisions, registration rounds and mails to families work with it; questions *once per family* are shared only by children
  with exactly the same legal guardians (a half sibling is asked again: privacy). Invoices: one per paying person
  and instalment of an event (all its children together, never split); the sibling discount counts the whole family whoever pays.
  Invoices in the portal are seen by their payer only. Mails to a family go to each recipient with its own children only. The
  update converts every family once (best effort: links stay, the invoice recipient pays, the family address goes to the members
  without one, the further emergency contacts to the invoice recipient, credits to the payer of the family's last invoice, family
  answers to a child that takes part) and then removes families: the menu *Families*, the family pages, the family address and
  invoice recipient in the portal profile.
- **BREAKING (REST/MCP):** `GET|POST|PATCH /households…` and the MCP tools `list_households`, `get_household`, `create_household`,
  `update_household`, `add_household_member`, `remove_household_member` are gone. A person (details) has `address` and `payer`
  instead of `families`; payments and refunds have `credit_of` (person id) instead of `family`. `GET /people/{id}/guardians` has
  `pays`; adding a legal guardian answers 422 with the reason (also: circle, too old, the highest number).
- **BREAKING: at most 3 legal guardians per child** (`max_guardians`, before: 5 per family) – one global number, no exception per
  child; an installation with the old default 5 gets 3. Open invitations count per child.
- **BREAKING (mail):** the placeholder `{{ family.name }}` is gone; the update replaces it in templates by `{{ recipient.last_name }}`.
- Import (also from Webling): no families any more – the address of a row goes to the person and to its new legal guardians
  without one, the first legal guardian of a row pays; the column `family` only recognises the same legal guardians without
  e-mail address.
- Data export and anonymisation: address, emergency contacts and who pays instead of families; an anonymised payer is replaced by
  the next legal guardian, family answers move to another child of the family.
- Only administrators link a person with an administrative role as a child.
- The audit log answers of `GET /audit` have the field `category`; the details of saved forms with confidential fields and of the
  summary of the safety sheet say `confidential: true`, exports of a table name their `area`.
- An invoice step of an automation shows `revenue_account`, `revenue_account_id`, `cost_center` and `cost_center_id` in `config`
  (null = the suggestion).

### Security

- The guard has a session and remember cookie of its own (`PersonGuard`): a session or cookie of the versions before, which held
  the number of an account, is never read as the number of a person. The provider finds only people who may log in (not locked,
  not anonymised, with a login address, old enough), for every request and every session driver; API tokens need an
  administrator who may log in. Login fields are never filled from input and never in the generic audit entries or exports; the
  import keeps no copy of them.
- A token (REST, MCP, an import through the API) never gives a person with a role for the admin interface a new login address
  (`403`, the import leaves out *Login*): a token with `people:write` must not open the admin interface to another mailbox.
- Merging duplicates moves the e-mail addresses of the duplicate without *Login*: a record made by somebody else (e.g. a sign-up
  with the name of a person) never becomes a way into the kept person.
- Links and codes sent to an address end when the address is removed or changed; the address confirmed first gets the mails about
  the login. The reason of a lock is neither in the data export of a legal guardian nor given to AI assistants (MCP); two locks
  at the same time cannot leave nobody who can log in.
- The update of the merged login runs without a transaction (SQLite rebuilds the table of people for its foreign keys and cannot
  switch off their checks inside one, which would delete the contact data and roles of everybody). It raises the numbers first, so
  moving them never collides with a unique index, records its progress and continues where it stopped if it was cut off; an
  address that several people had with *Login* stays the login of the person of the old account.
- The timeline of a person shows entries of the audit log (changes of registrations, logins, other changes) only to who may
  read the audit log, and only of its categories – as the audit log itself (Q6).
- Once a person has a confirmed login address, a further login address entered by somebody else (person form, REST/MCP,
  import) opens the login only after the person confirmed it in the portal: whoever may edit people cannot log in as a legal
  guardian with an address of their own. A changed address is no longer confirmed because the old one was.

## [0.33.1] - 2026-11-29

### Fixed

- **REST/MCP: the cost centre of an event series could be emptied** (`PATCH /event-series/{id}` with `cost_center: null`,
  `update_event_series` with `clear`) while the accounting and cost centres are used, although the form requires it; the events
  of the series then booked on the standard cost centre. It is refused now (422), as when a series is created.
- **MCP `update_settings`** refused `expense_four_eyes: false` when it was off already ("needs approvals:decide"), e.g. when an
  assistant sent all settings back to change only the name: the switch was compared as text. It is compared as a switch now.
- **Fixed assets: disposing of an asset after the last period** showed the raw text `accounting.errors.no_period`. It names the
  last period with its dates now, and the date field of *Dispose* shows the period of the day while it is typed, as every booked
  date does.
- **Deleting an event series** whose events book on its cost centre moved those events to the standard cost centre unnoticed:
  their later invoices, expense claims and supplier invoices booked there. Such a series has no delete button any more (also not
  in the bulk action) and is refused; move its events to another series first.
- **Supplier invoices, suppliers, fixed assets:** a form that Kasmin refused (e.g. the same invoice number of a supplier twice, a
  supplier name that is taken) closed with the message, and everything typed in was lost. The form stays open now, so it can be
  corrected.
- **"Use accounting" off:** the bank import still asked for the bank account of the statement (with more than one) and pointed
  to *Accounting → Outgoing payments*, which is not there then; and the receipt files of bookings, expense claims and supplier
  invoices could still be opened by their address. The import shows only what is used for invoices, the receipts answer 404.
- **The field *Event* of bookings, expense claims and supplier invoices** offered at most 200 events and left out the ones
  furthest ahead first – exactly those a deposit years before the camp is for. It offers all of them (the events not ended more
  than a year ago); the filter *Event* of the bookings offers the events the bookings name, also ones that ended long ago.
- **OpenAPI document:** `POST|PATCH /accounting/suppliers` and `POST|PATCH /event-series` had no request body, `PATCH /settings`
  did not name *Use accounting*, the four-eyes principle and the retention periods, and no endpoint of the accounting named its
  answer 409 while the accounting is switched off. All of them are described now.
- **Development:** tests run in the development container (`compose.dev.yaml`, which sets `MAIL_MAILER=smtp`) tried to send real
  mails; `phpunit.xml` now forces the array mailer.
- **REST: a failure of the database** while booking a payment on another account, assigning a payment, issuing an invoice or
  marking a refund as done was answered as a refusal (422) with its SQL message; it is an error of the server now (500, the
  message stays in the log), as for cancelling an invoice.
- **Documentation (de/en):** the cost centre of a line is the one of the series of the event (no longer "of the event"); the
  scopes of the API tokens without the gone list of costs and with suppliers, supplier invoices, fixed assets, deposits and
  budgets; the opening of the accounting does not contain supplier invoices and fixed assets from before the start (type them in
  on the start day); the parity table of interface, REST and MCP for deposits, flat rates, budgets and the switches; what the
  retention does not delete; links to the new pages; German menu names (*Buchungsperioden*, *Anlagenspiegel*).

### Security

- **Update to 0.33: auditors kept the audit log and the privacy pages** when an administrator had once saved the standard role
  *Auditor* unchanged: the role form stores every area (the ones without access as empty), and the update recognised only the
  three areas of the old standard. Such a role now gets the new standard (*Finance: view*) as well; a role an administrator
  changed keeps its permissions.
- **MCP: the IBAN for refunds of a person** could be changed by an AI assistant with `finance:write` alone: `create_expense_claim`
  passed an `iban` that is not one of its arguments on to `POST /expense-claims`, which stored it for the next payout (e.g. after
  a prompt injection in a receipt it read). Via MCP a new or other IBAN now needs `approvals:decide` (403), as for suppliers; the
  same IBAN again and the REST API are unchanged.
- **Import of people: a child could be linked with the legal guardian of another family.** Two rows whose legal guardians
  had the same name (and the children the same last name), without an e-mail address and without a column `family`, were taken
  as one family and the two legal guardians as one person. The names alone are a suggestion now (confidence *medium*, as the
  address), not merged; a legal guardian without an e-mail address is the same person only within one family (the column
  `family`, or a family found by e-mail or phone). Two people of the same name then appear under *People → Duplicates*.

## [0.33.0] - 2026-11-29

### Added

- **Switch "Use accounting"** (R10 a1) in *Accounting → Settings → Accounting settings* and in REST/MCP (`use_accounting` in
  `GET|PATCH /settings`, `update_settings`); on by default. Off, Kasmin only invoices: invoices, payments, refunds, the invoice
  archive and the invoice settings stay; periods, bookings, chart of accounts, cost centres, funds, reports, bank and cash accounts,
  expense claims (also in the portal), advances, flat rates, suppliers, fixed assets, deposits and outgoing payments are gone, nothing
  is booked in the background, the statistics show no costs, and their REST endpoints answer 409 with the reason (MCP the same).
  Switching on later: the first period books from its start and makes the opening; periods that exist already book what waits at
  once. Switching off only while nothing is booked and no expense claim or supplier invoice is open (422 with the reason otherwise);
  every change is in the audit log.
- **Deposits for later events are deferred automatically.** A line of expenses or income whose event starts after the end of the
  period of the booking goes on the new system accounts *Prepaid expenses* (asset) or *Deferred income* (liability), with its real
  account, cost centre and event; on the first day of the period of the event – as soon as that period exists – Kasmin moves it there
  (kind *Deposit moved*, by the nightly run, *Book missing documents*, a new period, at the latest the closing). An event that moves
  is followed (moved earlier: moved at once; postponed after the move: taken back, dated today); a cancelled event is held on the new
  page *Accounting → Deposits*, a refund booked with the event takes the deposit back, and the rest is booked into the result by hand.
  The closing preview shows the deposits moved into the period and those deferred into later ones; the statistics of an event count a
  deposit once it is moved. REST `GET /accounting/deferrals`, `POST /accounting/deferrals/{event}/hold` and `…/write-off`, MCP
  `list_deferrals`, `hold_deferrals`, `write_off_deferrals`; `real_account` on the lines of a booking; existing charts get the two
  accounts in the language of the installation (an account of the same name and type becomes the system account). The
  documentation has a worked example with a timeline: a deposit of 1,000.00 for the camp house two years ahead.
- **The event of a booking.** Every line of a booking can name its event: Kasmin fills it in from invoices, credit notes and reminder
  fees (the event of the invoice), payments and refunds (the event of the invoices paid, when there is one), expense claims, flat
  rates and supplier invoices – which now have an optional field *Event* (the expense then books on the cost centre of the series of
  the event). In a typed booking the field *Event* is offered on lines of income and expenses, only with the events of the cost
  centre of the line; without a cost centre the line gets the one of the event. Shown in the details of a booking, a filter of the
  bookings, the ledger, the journal and the report pack, the export for the tax adviser (new last column *Event* in both layouts),
  REST (`event` on every line, `GET /accounting/bookings?event=…`, `lines.*.event` in `POST /accounting/bookings`, `event` of
  `POST /accounting/supplier-invoices`) and MCP (`create_booking`, `list_bookings`, `create_supplier_invoice`). An event that bookings
  name can no longer be deleted (archive it).
- **Single invoices: income account and cost centre per line.** Every line of a single invoice says what it is booked on –
  suggested *Other income* and the standard cost centre of the account, else the standard cost centre; the cost centre
  field only while cost centres are used. The draft shows it below each line, the booking and the credit note use it
  (R20). REST `POST /invoices` and the MCP tool `create_invoice` write single invoices with `revenue_account` and
  `cost_center` per line; every invoice line in the API has them.
- **Budget per account** (R41): *Periods → Budget* plans a cost centre either with its planned result or per income and
  expense account (e.g. food 2,000.00, participation fees 9,000.00, as the income statement shows them); the planned result
  is then their sum – planned income minus planned costs. The new report *Budget (plan and actual)* shows plan, actual and
  difference per account, the totals and the result per cost centre (difference positive = better than planned); the
  report *Cost centres* compares the same planned result. REST `PUT /accounting/periods/{id}/budgets` takes `account`,
  `GET` answers with `per_account` and `accounts`; the report `budget` in `GET /accounting/reports/{report}` and the MCP
  tools `save_budgets`, `get_budgets` and `get_report`.
- Accounting: **income and expenditure account** and **statement of assets**, the statements of small associations (in Austria up to
  1 million euros of ordinary income or expenses, § 21 VerG). The income and expenditure account is derived from the bookings on a
  cash basis: money in and out of the bank and cash accounts by what it was for – open items are followed back to their documents (a
  payment is income of the accounts and cost centres of its invoice, a payout an expense of its claim), money waiting in an advance or a
  credit takes the categories of what settles it, transfers between own accounts are left out, the rest is shown as other receipts and
  payments, and it always adds up from the money at the start to the money at the end; optionally of one cost centre. The statement of
  assets shows money, receivables and other assets, debts, net assets and the funds on a day, optionally next to a second day. Both on
  the report page, as Excel, CSV and PDF, in REST (`cash`, `assets` with `compare`) and MCP (`get_report`). The documentation explains
  which statements an organisation needs by its size, with a worked example of cash basis against accrual.
- Accounting: the **journal** of a period as a report (Excel, CSV; the PDF in aligned columns of text, so that a whole year fits into the
  memory of a small hosting).
- Accounting: **report pack for the audit** – one PDF per period with a cover page (period and status, created at and by, key figures,
  checks that must add up) and every report: income and expenditure account, statement of assets, balance sheet, income statement, cost
  centres, budget, statement of funds, fixed assets, open items, open supplier invoices and journal (a report without anything in it is
  left out). REST `GET /accounting/report-pack` (JSON or PDF), MCP `get_report_pack`; logged.
- Accounting: **export for the tax adviser** – the journal of a period as CSV in two documented layouts: *Kasmin* (one row per line,
  every column, stable) and one for accounting software (account against counter account, close to the imports of BMD and DATEV, in
  Windows-1252). Persons only by their public id unless names are chosen. REST `GET /accounting/journal-export`, MCP `export_journal`;
  every export is logged.
- Accounting: the **receipt file of a booking** can be opened in *Bookings* (and `GET /accounting/bookings/{id}/receipt`; logged); a
  booking shows who booked it when; periods have **Details** (status, closed on and by, reason of the last reopening, active cost
  centres, allocation keys, and what a closing would book now) – also for roles that may only view.
- **Advances: returns in parts and write-offs.** *Record return* books what a person gives back of an advance – a part or
  all of it, several times, never more than is open; the advance stays open with the rest. *Settle* no longer needs the
  exact rest: what comes back now may be less or nothing, and a rest that does not come back is **written off** as an
  expense with a reason, on an expense account (default *Other expenses*) and a cost centre (default the one of the
  receipts). The advances list, the portal and the API show receipts, returns, the write-off and what is open. REST
  `POST /advances/{id}/returns`, `write_off_reason`, `write_off_account` and `write_off_cost_center` in
  `POST /advances/{id}/settle`; new MCP tool `record_advance_return`. New kind of booking *Write-off*. With the four-eyes
  principle on, a second person writes off – not the person who has the advance, not the one who handed it out. A return can
  carry a receipt number (`reference`), unique per advance: sent twice, it is booked once.
- **Retention of receipt files and IBAN copies** in *Accounting → Settings → Accounting settings*: receipt files of expense
  claims that are done and of typed bookings are deleted 7 years (by default) after the end of the calendar year in which
  the period of their booking ends, the IBAN copied into a claim at a payout by bank in the night after the payout (by
  default); each period can be switched off (kept for good). Only the files and the copies are deleted, never bookings,
  amounts or texts; claims and bookings say when the receipt was deleted. A change that lets the nightly run delete more
  shows the numbers (*38 receipt files and 12 IBAN copies*) and needs the typed sentence; in REST and MCP
  (`retention_receipt_years`, `retention_iban_days` in `PATCH /settings`) the numbers repeated in `confirm_receipt_files` and
  `confirm_iban_copies`. IBAN copies count from the moment the payout was recorded; only files in the folders of receipts are
  deleted, and none that another record still needs. The deletion runs every night (`kasmin:accounting:retention`, with
  `--dry-run`) and is in the audit log. **Existing installations** that already have receipt files or paid claims keep
  everything: the update switches both periods off and asks the administrators with a system notification to choose them; new
  installations start with 7 years and 0 days.
- **Flat rates belong to the event.** Every event has its own list of flat rates (tab *Flat rates*: name, amount per unit,
  unit – per km, day, night, hour, piece or once –, expense account and cost centre), copied from the latest event of the
  same series if wanted and with every copy of the event. Only the administration – who may edit the event, and the
  finance roles – assigns a rate to a person, once per rate, with a quantity; that makes an expense claim of rate ×
  quantity without a receipt, approved and booked at once when the person who assigns may approve it (never with the
  four-eyes principle on), and paid out or donated like every other. REST `GET|PUT /events/{id}/flat-rates`,
  `POST /events/{id}/flat-rates/copy`, `POST /flat-rates/{id}/assign`; MCP tools `list_event_flat_rates`,
  `save_event_flat_rates`, `copy_event_flat_rates`, `assign_flat_rate`. A rate whose expense account is no longer active is
  refused instead of booked on *Other expenses*; who got which amount is shown only to who manages the event and the finance
  roles.
- **Accounting: the period next to every booked date.** Wherever a date that is booked is typed in – new booking, fund
  transfer, reversal, approving and paying out expense claims, handing out and settling advances – the field shows the
  period of the day (name and dates) while you type, and a day before the first period, after the last one or in a closed
  one is an error at once that names the period in the way with its start and end; saving checks the same. For the day of
  a payment or a refund, which is saved anyway, it is a warning. Approving an expense claim and reversing a booking now
  have a date field (*Booked on*, default as before). REST `GET /accounting/booking-date` and MCP `check_booking_date` say
  whether a day can be booked; `POST /expense-claims/{id}/approve` and MCP `approve_expense_claim` take `date`.
- **Accounting: unclear payments** (R18). A payment that is not assigned to an invoice yet – from the bank import, or the
  rest of a split – is booked from the bank to the new system account *Unclear payments* (*Ungeklärte Zahlungen*, a
  liability) on the day it was paid, so the bank in the books always matches the statement. Assigning it books it on to
  the receivables on the day of the assignment; a split, a credit and a refund follow the same idea. New on the payments
  page: **Book on another account** for money that is no invoice payment (a donation, a grant, a transfer from an own
  account), on the day chosen; also REST `POST /payments/{id}/book-elsewhere` and MCP `book_payment_elsewhere`, and the
  payments have `unclear` and `booked_elsewhere`. *Ignore* now books an already booked row back before it removes it. The
  bank and cash accounts page shows the open amount and how many payments wait; the open items list them as *not assigned
  yet*. Nothing is typed in on the account by hand. Existing installations get the account in their language; their
  payments that are not assigned yet are booked by the next *Book missing documents* (every night).
- **Accounting: the opening of the open items is made by Kasmin** (R21, R47, R36). When the first period starts, what is
  still open of the documents from before it is one opening booking on the start day against the general fund: the open
  amounts of invoices (receivables per payer), unused credits (per person), payments not assigned yet (unclear payments)
  and expense claims with a receipt from before the start that are still owed (expenses to pay back per person). Kasmin
  records the start state of every such document, so later changes are booked from there on the day they happen: a payment
  that becomes a credit after a cancellation, a refund, a credit used for an invoice, the assignment of an unclear payment,
  the payout of an old expense claim (only the payment; approving it books nothing, rejecting it takes it out of the
  opening). Documents from before the start that are recorded only later are added to the opening. A first period that
  starts in the future gets its opening on the start day; moving the start of the first period (while it is open) makes the
  opening anew. The opening is corrected through the documents, not reversed in the journal; in the statement of funds it
  counts as the opening. See *Accounting → Start of the accounting: the opening*.
- **BREAKING:** an installation whose accounting started with 0.32 gets this opening automatically with the next run of
  *Book missing documents* (every night), unless its first period is closed. If an opening of the open items was typed in
  by hand, reverse it before.
- **Supplier invoices** (*Accounting → Supplier invoices* and *Suppliers*): invoices of camp houses, bus companies and shops with the PDF or photo, booked on the invoice date against the new system account *Payables to suppliers* (kept per supplier, shown in *Open items*); paid in full or in parts from a bank or cash account, several at once with a **SEPA file** (one transfer per invoice or per supplier, the customer number in the text), or recorded without a file for a transfer made elsewhere or a direct debit; a payment that did not happen is reversed, what is still open is cancelled (credit note, cash discount). The same invoice number of a supplier is refused twice. New report *Open supplier invoices* by due date. Suppliers are a small register of their own (IBAN stored encrypted, shown masked). See the new documentation page *Supplier invoices*.
- **Fixed assets and depreciation** (*Accounting → Fixed assets*): an asset register (tents, a projector, a trailer) with straight-line depreciation by months, booked at every closing before the allocation and removed again by reopening; the acquisition by a supplier invoice on an asset account, booked by Kasmin from a bank or cash account, or already booked (also assets bought before the start, with their value then); disposal and sale with the rest of the book value and the proceeds, undone while the period is open. New system accounts *Equipment (fixed assets)*, *Depreciation*, *Book value of disposed assets* and *Income from the sale of assets* (added to existing installations by the update); new report: the asset schedule. See the new documentation page *Fixed assets and depreciation*.
- **Bank reconciliation of outgoing payments** (*Accounting → Outgoing payments*): the bank import now also takes the outgoing lines of the statement (before, they were skipped) and matches each with the booking that already paid it – a payout of expense claims, a payment of a supplier invoice, a refund, an advance, a typed booking: automatically by Kasmin's own transfer or SEPA file in the reference, by IBAN and amount or by the invoice numbers in the reference; as a suggestion by the total of a SEPA file or the amount alone. A payout still counts as paid when it is triggered; a matched line only confirms its booking and books nothing. Lines without a booking are booked from the list on their day – on an account with cost centre and text, as the payment of a supplier invoice (a direct debit), or as the payout of approved expense claims or a refund that were transferred in online banking (no SEPA file) – or matched by hand, ignored with a reason, reset. *Not on the statement* lists the payouts and typed bookings no imported line confirms. With more than one bank account the import asks which one the statement belongs to. A payment of a supplier invoice that the statement confirms cannot be reversed (reset the line first). The IBAN of a line is stored encrypted and shown masked; anonymising a person removes name, IBAN and reference of the lines that paid them once their retention period is over. See the new documentation page *Bank reconciliation*.
- **REST API and MCP:** `/accounting/suppliers`, `/accounting/supplier-invoices` (pay one or several, cancel the rest, reverse a payment; the SEPA file via REST only), `/accounting/assets` (register, change, delete, dispose, undo a disposal), the reports `payables` and `fixed_assets`, and `/accounting/outgoing-payments` (list, candidates, match, book, ignore, reset, match again, not on the statement). 24 new MCP tools such as `create_supplier_invoice`, `pay_supplier_invoices`, `dispose_fixed_asset`, `match_outgoing_payment` and `book_outgoing_payment`.

### Changed

- **BREAKING – no list of costs on the event any more** (R10 B). The section *Costs* of the event form, its table, the REST endpoints
  `GET|POST /events/{id}/costs`, `PATCH|DELETE /costs/{id}` and the MCP tools `list_event_costs`, `add_event_cost`, `update_event_cost`,
  `delete_event_cost` are gone, with what was entered there. *Statistics → Costs and income* takes the costs from the bookings: every
  expense line that names the event (expense claims, flat rates, supplier invoices, typed bookings, deposits once moved into the
  period of the event), per expense account – only while the accounting is used; income as before from the invoices. REST and MCP
  `get_statistics`: `costs_by_account` instead of `costs_by_category`, `costs` and `result` are `null` without the accounting.
- **BREAKING – a cost centre per event series, none per event.** A new event series gets a cost centre with its name (or the one that
  has this name; *New cost centre with the name of the series* is suggested, an existing one can be chosen), active in the open
  periods; every event of the series books on it – invoices, expense claims, flat rates and supplier invoices. The field *Cost centre*
  of the event is gone: the update gives a series without a cost centre the one of its latest event that had one and drops the column.
  REST `POST /event-series` without `cost_center` creates the cost centre (MCP `create_event_series` the same); `cost_center` on an
  event is refused (422), the answer shows the one of its series; MCP `update_event` no longer has `cost_center`.
- **Standard invoice runs of older installations:** the update turns the setting *Instalment* of the standard automations
  *Deposit invoices* and *Balance invoices* from the old key `deposit` / `balance` (installations from before 0.31) into
  *1st instalment* / *Last instalment*, so they find the instalments of new payment plans again. Only where the setting is
  still that default; a setting chosen by hand and own automations stay (R13).
- **Credit notes mirror the invoice** (R5): every line with its amount before the discount and the reason, below it the
  discount as its own position with the opposite sign (e.g. *sibling discount (child no. 2) +25.00*); the total stays the
  same. The PDF names the cancelled invoice and says that it cancels it, without the "paid" stamp and without a payment
  reference. Credit notes issued before keep their look; one of an invoice from before 0.31 looks like that invoice. In
  REST and MCP the lines of a credit note have `amount`, `gross` and `discount` with the opposite sign.
- **Breaking:** the standard role **Auditor** reads the accounting and nothing else (*Finance: view*): bookings with receipts, periods,
  reports, report pack and export, expense claims, advances, invoices, payments and refunds. It no longer sees the audit log and the
  privacy pages. The update gives the new standard to the role if it still had the old one (a role changed by an administrator keeps
  its permissions) and creates the role where it is missing. See *Roles and permissions → Auditors*.
- **BREAKING – no flat rates in the portal and no global list any more.** People no longer choose flat rates when they
  submit a claim; the list *Flat rates* of the invoice settings is gone, and `POST /expense-claims` (MCP
  `create_expense_claim`) refuses `flat_rate` and `quantity`. Existing installations that had such a list get a system
  notification with its lines, to enter them at the events; claims made with it keep their amounts.
- **Expense claims: approval by a second person needs two people who can approve.** The switch moved to the new page
  *Accounting → Settings → Accounting settings* (for the roles that may edit *Finance*) and can be switched on only while
  at least two people can approve expense claims – administrators and roles with *Finance – Edit*; otherwise the page says
  why. When later fewer remain (a role ends or is removed, a login is removed), the administrators get a system
  notification until two can approve again or the switch is off. REST and MCP: `expense_four_eyes` in `GET|PATCH /settings`
  with the same rule; via MCP changing it needs `approvals:decide`. Every change of the switch is in the audit log with the old
  and the new value.
- **Accounting: Kasmin never creates a period by itself** (R12). Invoices, payments and refunds dated after the last period
  no longer make the next period: they are saved as always, their booking waits and administrators get the system
  notification *A booking failed*, which now names the period in the way with its dates, says what to do and links to the
  periods. Creating a period – any period, not only the first one – books the waiting documents of its days at once, and so
  does moving the last period's end later or the first period's start earlier. Typed-in bookings, fund transfers,
  reversals, expense claims and advances on a day without an open period are refused with the same message, which names
  the closed period, or the first or last period, with its start and end date (REST and MCP: HTTP 422).

### Fixed

- **Assigning a payment** did not lock it: two people assigning (or splitting) the same payment at the same moment could move it
  to a second invoice while the first one already counted it as paid. The payment is locked and read again; the second one is
  refused.
- **Supplier invoices:** *Edit* replaced the invoice file of a booked invoice while its booking kept the old one (or none). A file
  added to a booked invoice without one now goes on its booking as well; an existing one is no longer replaced (the field is
  hidden, the service refuses it).
- **Bank import with the accounting switched off** still recorded the outgoing lines for a bank reconciliation that is not there;
  they are skipped now (importing the file again after switching it on brings them in).
- *Accounting → Deposits*: **Hold** / **Take back the hold** switched the stored state when clicked, so a page shown before somebody
  else held the event released it again. The button now does what it said when the page was shown.
- **Update to 0.33:** an own account with the standard name and type of a new system account (e.g. *Prepaid expenses*) was meant
  to become the system account, but the first migration of the update already added all new system accounts, so a second one
  (*Prepaid expenses 2*) was made. Installing the standard accounts now takes over such an own account, whichever migration runs
  first.
- **Deleting an event** was refused only while bookings named it; a supplier invoice or an expense claim that named it but was not
  booked yet (entered before the start of the accounting, a claim not decided) was left with an event that no longer existed, and
  its booking failed later. Such documents keep the event as well (archive it instead).
- **Bank reconciliation: transfers between own accounts** – a payment booked on another own bank account (money from the savings
  account) could never be confirmed by the outgoing line of that account, and *Book* would have booked it twice. Such a move is now
  a candidate like a payout (suggested by its amount).
- **SEPA files:** the end-to-end id of one transfer for many expense claims or supplier invoices was cut at 35 characters, often
  in the middle of a number, which the bank reconciliation then read as the id of another payment. The id keeps only whole numbers
  and ends with `+` when not all fit; such a line is matched with the payments named and the others of the same file to the same
  IBAN.
- **Split payments for a later event:** the part booked on another account (e.g. the rest of the payment as a donation) got the
  event of the invoice, was deferred like a deposit and could then never be booked as wanted – the booking of the payment failed
  from then on. Only the money, the receivables and the credits of a payment name the event now.
- **Book on another account** (an unclear payment) offered *Payables to suppliers*, *Prepaid expenses*, *Deferred income* and
  *Equipment (fixed assets)*, and *Book* on an outgoing line of the statement offered the equipment (and the deferral accounts and
  *Unclear payments*, which it then refused): a booking there had no supplier invoice, event or asset behind it. They are no longer
  offered and are refused (also in REST and MCP).
- **Reversing a supplier payment** could miss a line of the bank statement matched with it at the same moment (on MariaDB/MySQL
  the check read the snapshot of before) and reverse a payment the bank had confirmed. The booking is locked before anything else is
  read and the statement is read with a lock; a reversed payment releases its statement line like every reversed booking.
- **Closing:** the depreciation, the allocations and the deposits were taken from the preview worked out before the period was
  locked, so a booking made in that moment was not allocated, and a booking could still slip into a period while it was being
  closed. The closing works them out again under the lock, and bookings read the period with a shared lock (they wait for a closing
  in progress).
- **Deposits: a postponed event** took back only what Kasmin had moved for it; income and expenses booked with the event straight
  into the result while it was still in that period (e.g. the house paid in March for a camp in July, then postponed by a year)
  stayed in the result of the old year. Kasmin now defers them in their open period (new kind *Deferred: event postponed*) and moves
  them into the period of the event like a deposit; a closed period keeps its result.
- **Fixed assets:** moving the start of the accounting (an earlier first period, other dates of the first one) kept the *book value
  at the start* of assets, which then meant the value on another day – or, for an asset now bought within the accounting, gave a
  wrong depreciation. Moving the start is refused while an asset has one; the message names the assets.
- **Fixed assets:** the booking of the purchase that Kasmin types in for an asset (*booked now from a bank or cash account*) could
  be reversed under *Bookings* (and `reverse_booking`) while the asset stayed in the register. It is refused now with the name of
  the asset; deleting the asset reverses it.
- **Fixed assets: depreciation of closed periods** was never booked for an asset registered after the year of its purchase was
  closed – the closing and a disposal booked only the months of their own period, so the asset account stayed too high for good.
  Both now book everything due since the start of the accounting that is not booked yet (see *Fixed assets → Catching up*).
- **Deleting a cost centre** moved its bookings but not the expense claims, supplier invoices, fixed assets and flat rates that
  name it: they lost it and booked their payments, cancellations, depreciation and claims on the standard cost centre later. They
  move with the bookings now; deleting the cost centre together with its bookings is refused while open documents name it (open
  claims and supplier invoices, assets not disposed of, flat rates).
- **Statistics:** *Costs and income* of an event subtracted a cancelled or corrected invoice twice – the invoice was left
  out and its credit note counted as well. Only valid invoices count now, for income and discounts.
- Two people cancelling the same invoice at the same moment could make two credit notes and two refund proposals; the
  invoice is now locked and checked again, the second one gets a message.
- Accounting reports: the amounts were left-aligned under right-aligned headings and broke before the currency on a phone;
  they are right-aligned now and stay on one line.
- Cancelling an invoice whose line has a long text with a long reason failed on MariaDB/MySQL (more than 255 characters);
  the text is shortened, the reason stays. A failure of the database while cancelling is no longer reported as "already
  cancelled" (admin interface) or with its SQL message (REST).
- The reminder fee of a single invoice is booked on the cost centre of the invoice's line instead of the standard one.
- Deleting a cost centre together with its bookings asked to type both forms of the sentence with the plural syntax of the
  translation (`{1} 1 booking shall be deleted for good.|[2,*] …`); it asks for the one sentence, e.g. *3 bookings shall be
  deleted for good.*
- *Record payment* on an invoice that was no longer open (e.g. paid in another window at the same moment) left the payment
  behind as not assigned; it is now refused as a whole.
- The amounts in the details of a booking and in the closing preview were left-aligned (the class for it is not in the compiled
  styles); they are right-aligned now and stay on one line, as in the reports.
- The dates of a supplier invoice, of its payment and of its cancellation are checked like every other date that is booked: the
  field shows the period of the day at once, and a day after the last period or in a closed one is an error before saving (a day
  before the start of the accounting is allowed and says that it is not booked).
- The German and English text *automations.event_needed* was defined twice; the unused one is gone, and a test makes sure that no
  key of the language files is given twice.
- **Bank import:** rows that are exactly alike within one file (e.g. two fees of the same amount on one day) were taken as one, and the second was lost. Every one of them is imported now; importing the same file again still skips them.

### Security

- **Flat rates:** the person field of *Assign* searched all people of the organisation, also for somebody who may only edit the
  event (e.g. the leader of one camp) and may not see the people. Without *People – View* (or *Finance – Edit*) it offers and accepts
  only the team of the event, in the admin interface, REST and MCP.
- **BREAKING (MCP) – supplier IBANs and SEPA files via MCP:** an AI assistant with `finance:write` could give a supplier another IBAN (e.g. after a
  prompt injection in an invoice it read) and trigger payments "with a SEPA file" that nobody ever got, while the invoices counted
  as paid. Via MCP a new or other IBAN (`create_supplier`, `update_supplier`) now also needs `approvals:decide` (403), `sepa` in
  `pay_supplier_invoice(s)` is refused (422) and `pay_expense_claims` only records the payout without a file; the tools no longer
  offer `sepa`, `per_supplier` and `per_person`. The confirmation of *Pay* and *Pay selected* shows the whole IBAN of every
  supplier paid. The REST API is unchanged.
- **Receipt files of typed bookings:** the file field of *New booking* took any path sent instead of an upload, and the receipt
  download (admin and `GET /accounting/bookings/{id}/receipt`) served it – a role that may book could download any private file of
  the installation, e.g. a database backup. A booking now keeps only a file of the receipt folders (`receipts/`, `expense-receipts/`,
  `supplier-invoices/`, no `..`; otherwise it is refused), the form refuses a path that was not uploaded, and the downloads of
  bookings, expense claims and supplier invoices serve only files of their receipt folder (404 otherwise).
- **Delete buttons ask the permission to delete.** The admin interface did not check it for its delete buttons: a role that may only
  view the accounting (e.g. auditors) could delete an unused account or an empty fund, and a treasurer, who may edit the prices of an
  event, could delete the event.

## [0.32.2] - 2026-11-28

### Changed

- **Notice: Kasmin is under development and should not be used yet.** README, documentation and website say so; a first
  version for tests and real use is planned for January 2027 at the latest, and the README will name it.

## [0.32.1] - 2026-11-28

### Fixed

- Accounting: moving the start of the first period through REST or MCP booked the documents inside one long transaction;
  they are now booked after it. Two payouts of the same claims at once, a receipt submitted while its advance is settled
  and the first booking of a new installation no longer wait for each other or fail.
- Accounting (REST/MCP): a person on a booking line that is unknown or on an account not kept per person is refused on the
  field (it answered 404); budgets only for cost centres active in the period, as in the admin interface.
- One reversal per booking also in databases that ran a development version of the accounting.

## [0.32.0] - 2026-11-28

### Added

- **Accounting** (double-entry): chart of accounts in the language of the installation, bookings with any number of lines (typed in, with receipt) that are reversed instead of changed, numbers over all years; **periods** as date ranges that can be changed while open (bookings move along) and are closed in order and reopened together with all later ones; **cost centres** (one over all years, active per period; "carries its result" or "is allocated") and **funds** (reserves, pots of the equity, optionally assigned to a bank or cash account) – both switchable in the global settings; **allocation keys** per period with fixed amounts (cut in proportion when the costs are smaller), percentages, rest and share of income; **closing** with a preview that allocates, carries the results into the funds and locks the period; bank and cash accounts with a check against the statement; a **budget** per period (planned result per cost centre); reports: balance sheet, income statement, cost centres with budget and difference, statement of funds, ledger and open items, as Excel, CSV or PDF. See the new documentation page *Accounting*.
- **REST API and MCP for the accounting:** chart of accounts, cost centres (kind, active per period, standard, deleting with `confirm_count`), funds with transfers, periods (dates with a dry run, allocation keys, budgets, closing preview, closing, reopening with `confirm`), bookings (list, book, reverse) and reports as JSON or CSV, XLSX and PDF under `/api/v1/accounting`, scopes `finance:read` / `finance:write`; references by id or exact name; the switches *Use cost centres* and *Use funds* in `PATCH /settings`. 31 new MCP tools such as `list_accounts`, `create_booking`, `close_period_preview`, `reopen_period` and `get_report`.
- Accounting: **invoices, credit notes, payments, credits and refunds are booked by themselves** from the first period on – the receivable of the payer and the income per line with the amount before the discount, the discount on *Discounts given*, on the cost centre of the instalment, the membership type, the event or its series; payments to *Bank* or *Cash* (or the bank account of the import), overpayments to *Credits of families*, a credit note as the mirror of its invoice. Every document is booked once; a failed booking never stops the invoice or payment and is shown as a system notification. `php artisan kasmin:book-documents` books what is missing. Events, event series and membership types get an income account and a cost centre in the forms, REST and MCP (`cost_center`, `revenue_account`, id or exact name). Payments of the bank import are booked when they are assigned. Missing ones are booked when the first period is created or starts earlier, with *Book missing documents* (also REST and MCP) and every night; what was open before the start goes into an opening booking with a person on each line.
- **Expense claims and advances.** Team members submit their expenses in the portal (*Expenses and advances*: photo or PDF of the receipt from the phone, event, category, or a flat rate from the settings) and keep their IBAN for refunds there, stored encrypted and shown only masked; the treasurer can also enter a claim for a person. *Accounting → Expense claims*: approve (expense on the account and cost centre of the event, owed to the person), reject with a reason, pay out one or many from a bank account with a **SEPA file** (pain.001.001.09, one transfer per claim or per person) or a payment code, or in cash, and book a waived refund as a donation; optional approval by a second person. *Accounting → Advances*: hand out in cash or by transfer, settle with the receipts submitted against it, the rest comes back or becomes a claim. Mails at submission (notification *Expense claims*), approval, rejection and payout. REST `/expense-claims`, `/advances` and MCP tools (without the SEPA file). See the new documentation page *Expense claims and advances*.

## [0.31.1] - 2026-11-28

### Security

- **Login:** five wrong codes made the link in the same login mail unusable as well, so anyone who knew an address could
  lock the person out. Wrong codes are still counted per person (the code entry closes for 30 minutes); the link of the
  mail keeps working.
- **Sign-up switched off means switched off:** a pending sign-up is confirmed only while its form is switched on, and in
  the portal someone without a family of their own (for example after a “stay informed” form) can add a child – which
  creates a family – only while a sign-up form is switched on.

### Fixed

- The **sign-up form** of an existing German installation was created in English when the language was set only in the
  configuration (`APP_LOCALE`). The update now uses that language, and a form that is still unchanged is translated.
- **Invoices issued before 0.31** keep the discount column also when they have no discount (issued invoices never change
  their look).
- The **portal copy of a mail** showed the placeholder of the link date instead of leaving the sentence out.
- **Public forms:** the address preview says when the address still forwards to another form (it then opens the new one).
- **REST and MCP:** a number is looked for as a name when no record has that id (e.g. a membership type named `2027`); a
  text that is the name of one record and the old key of another is refused instead of silently taking the name.

## [0.31.0] - 2026-11-28

### Changed

- **Navigation in five areas.** The admin interface has the areas *People*, *Events*, *Communication*, *Accounting* and *Administration* at the top next to the logo; the navigation on the left shows only the pages of the open area, the logo or *Dashboard* opens the start page, and *My notifications* moved to the user menu. Areas without any page a person may open are not shown. The settings are split into *Organisation* and *Global settings* (Administration, the latter for administrators only) and *Invoice settings* (Accounting, also for finance roles); *System status*, *Backups* and *Update* are separate pages.
- **Signing up only through a public form.** The sign-up of family accounts is now a public form of the new kind *Sign-up (family account)* with opening and closing times, text, group and newsletter question. **Breaking:** it is **switched off** on every installation, also after this update – until an administrator switches it on, nobody can sign up; a system notification says so after the update. `/register` forwards to the form while it is on and open; the start page shows *Sign up for the first time* only then. Public forms can also be shown on the start page (*Show on the start page*). The public API accepts the sign-up form as well.
- **Links in mails about an event** stay valid until the event has ended, if the person or one of their children is registered, on the waitlist or has an open offer – never shorter than 30 days, never longer than a year; other mails keep 30 days. A cancellation, a cancelled event or the end of the guardianship shortens such a link at once. Every mail with a personal link says until when it is valid. New: *Make all links in older e-mails invalid* in the portal (*My data*) and *Make links in mails invalid* on the person page.
- Invoices show every **discount as its own position** below the line it belongs to (e.g. *Sibling discount (2nd child) −25.00*), with the full amount in the line above. REST and MCP give each line `gross`, `discount`, `discount_kind` and `discount_label`. Invoices issued before keep their look.
- Public forms: below the field *Address* the **full web address** appears while typing, with a button to copy it. The address is suggested from the title and saved normalised – lower case, umlauts spelled out (ä → ae, ß → ss), other accents removed, only a–z, 0–9 and hyphens. Existing addresses are normalised by the update; an earlier or differently written address forwards to the form.
- The **login code** has six characters in [Base32H](https://base32h.github.io) instead of six digits, shown as `K7M-2QX`: about a billion possibilities instead of 900,000. Typing is forgiving (lower case, with or without hyphen, O for 0, I for 1, S for 5, U for V). Codes in mails sent before the update keep working until they expire.
- **No more "Key" fields.** Membership types, roles, forms and their fields, mail templates, automations and the instalments of a payment plan are shown and edited with their **name** only; the field *Key* is gone from the admin interface. Names are **unique** per type (instalments: per event), with a plain message when a name is taken. Records refer to each other by their database id; the records the software itself knows (the role administrator, standard templates, forms and automations) keep an internal key that is never shown. A new record gets its internal key from its name, once; a form field keeps it when its label changes, so answers and placeholders keep working. Membership types are labelled *Name* instead of *Key* and *Label*.
- Invoices refer to the instalment of the payment plan by its id (`installment_id`); the update fills it in for existing invoices. What issued invoices say does not change.
- The automation **invoice run** chooses its instalment by the **position in the payment plan** of the event it runs for (*1st*, *2nd*, *3rd* or *last instalment*) instead of a typed key. A key stored by an older version keeps working and is offered as *Previous setting*. New installations: *Deposit invoices* use the 1st, *Balance invoices* the last instalment. The safety sheet reminders choose their form from a list.
- *Insert placeholder* in the template editor lists the **answers to the questions of the events** by their label (*Answer: …*); before, the placeholders `registration.answers.…` had to be typed and were refused when saving. The person import accepts the **name** of a membership type in `membership_type`.
- Form files (*Export*, `GET|PUT /forms/{form}/definition`) keep the internal keys, so a form still fits another installation; an import without a matching key updates the form with the same name.
- **Breaking (API):** membership types, roles, forms, mail templates and automations are addressed by their **id or exact name** (`/membership-types/{type}`, `/forms/{form}`, `/mail-templates/{template}`, `/automations/{automation}`, `type` of a membership, `role`, `template` of a mailing, `registration_form`, `membership_type`, templates, form and `approver_roles` of an automation); a name that several records have is refused with 422. Old keys are still accepted. Answers give `id` and `name` and no longer `key` (except form definitions and the fields of `GET /forms`, whose `values` refer to the field key). Instalments of `GET|PATCH /events/{id}` have `id` instead of `key` and are matched by `id` or by their exact `label`; `membership_type`, `registration_form` and the mail templates and form in automation settings are ids; `approver_roles` are role ids; invoices give `installment` as the id of the instalment plus `installment_name` (also in webhooks); automation runs and the event schedule give the automation id plus `automation_name` (runs); mailings give `template` as id plus `template_name`; `POST /membership-types` no longer takes `key`. MCP tools take `automation`, `template`, `type`, `form` and `role` as id or name instead of `key`.

### Security

- **Guessing a login code with many requested mails is no longer easier.** Wrong codes were counted only on the newest of all open codes of a person, while a typed code was compared with all of them, and login mails were limited only per IP address. Now wrong codes are counted per person (five within 30 minutes close the code entry for 30 minutes; the link in the mail keeps working), a new code ends the codes of older mails (their links keep working), and an address gets at most three login or sign-up mails within 15 minutes, whatever the IP address.

### Removed

- Event series no longer have a **type** (camp, alumni, meeting, other). It was stored and shown but never used; what kind of event it is comes from the event template. **Breaking (API):** `type` is gone from `GET|POST|PATCH /event-series` and the MCP tools `create_event_series`, `update_event_series`, `list_event_series`.

### Fixed

- The confirmation of participation subtracted a sibling or role discount a second time from the amount paid.
- Public forms accepted an address with umlauts (e.g. `anmeldung-für`), whose page then answered "404 Not Found".
- Creating a series from the event form labelled its name "Title"; the series form showed the untranslated field "type".

## [0.30.0] - 2026-11-27

### Added

- Statistics: **Export** of the age groups for activities – choose the fields per person (group, name, age at the start, date of birth, gender, role) and download as Excel, CSV or PDF. Needs the right to see people; every export is logged. Also via REST (`GET /statistics/age-groups`) and MCP (`get_age_group_members`).
- Mail templates belong to one of five **groups** – General, Event and forms, Registration and waitlist, Invoice and payment, Membership and groups. The group decides which placeholders a template has: the list of templates is arranged by group, *Insert placeholder* and *Insert condition* offer only the placeholders of the group, saving refuses a placeholder of another group and names it, and the preview fills only what such a mail has. The group of a standard template is fixed. REST and MCP show the group.
- Statistics: a question mark next to "returning" explains the word on hover (on a phone: on tap): at an earlier event of the same series, in any year.

### Fixed

- Demo deployment: the upload fallback left files behind that a newer version no longer has, so the removed page "Sender profiles" stayed visible on the demos. The program folders are now made equal to the release (storage, `.env` and uploads are never touched). Installations that update themselves were not affected.
- Help links of a new version led to "404 Not Found" until the documentation website had been rebuilt. The website now notices a new release itself and, until its documentation is built, shows the latest one; the release job checks the help links.

### Changed

- Mailings offer only templates they can fill: the group *General*, with an event as recipients also *Event and forms*; never mails of the system.
- System status: the database line says "Installed Kasmin version … · Kasmin database level …", so it cannot be mistaken for the version of the database server.

## [0.29.0] - 2026-11-27

### Added

- Update: if several newer versions exist, the version to update to can be chosen (any newer one; versions in between need not be installed first).
- Update: everything that changes between the installed and the chosen version is shown on the page, taken from the changelog.
- `POST /system/hooks/update` lets an installation update itself from a deployment pipeline (latest or a named version) and names the address that finishes the update.

### Fixed

- Update: with PHP's memory limit of 128 MB the update ran out of memory (the package was held in memory and the list of all program files was built at once). The package is now written to disk while it arrives and the files are saved one by one; tested at 128 MB.

### Changed

- The demo instances update themselves: the release pipeline asks them to, finishes the update and checks that the release runs. The upload via FTPS remains as fallback (empty or old instance, or on demand). Their automatic update is set to one day after a release.

## [0.28.0] - 2026-11-26

### Changed

- **One language per installation.** The language (German or English) is chosen at the installation and changed only by administrators (*Settings → Organisation and invoices → System → Language*). The language switch on the pages, the language of a person or family and the choice at the sign-up are gone; interface, portal, mails and documents use the language of the installation.
- **Texts are entered once.** Forms, fields and choices, public forms, membership types, roles, automations, labels of instalments and cancellation conditions have one text instead of one per language. The upgrade keeps the text in the language of the installation (the other one if that was empty). Changing the language later leaves everything that was entered as it is.
- **A mail template has one text.** The upgrade keeps the text in the language of the installation and stores the other one in the version history of the template.
- **One mail account with one sender.** *Communication → E-mail sending* replaces the lists of mail accounts and sender profiles: one page with the sender (name, address, reply-to) and the account. Templates and mailings no longer choose a sender. An installation that had several keeps using its standard account and the first sender of it.
- Installer: the standard content is installed in the chosen language (or not at all); there is no separate choice of its language.
- REST API and MCP: names, labels and texts are plain strings (objects with `de` and `en` are still accepted, the text in the language of the installation is taken); `locale` of people and families is gone; a mail template has `subject`, `html`, `text` instead of `contents` per language; `/sender-profiles` returns the one sender and refuses a second one.

### Added

- Mail templates: **Insert placeholder** – every placeholder with a name and an example, inserted at the cursor (also for the subject and the HTML source).
- Mail templates: **Insert condition** – an "if" built from a field, a comparison, a value and the texts for "then" and "otherwise", written in the right syntax.
- Mail templates: mistakes are named in plain words and all at once (placeholder not closed, bracket without partner, `if` without `endif`, unknown placeholder); saving stays blocked until they are corrected. The plain text part is checked, too.
- Mail templates: the preview offers the people in a list right away; typing narrows it down.

## [0.27.0] - 2026-11-26

### Added

- System status: *Show every item* lists each PHP extension, function and folder with what it is needed for and whether it is there; the documentation has the same list. The database line names product and version of the server.
- System status: check of the memory PHP may use. Kasmin needs 128 MB; only large PDFs ask for 256 MB for their one request.
- System status: *PHP configuration (phpinfo)* for administrators, without the keys and passwords of the installation; every view is logged.
- An optional note per gender below the choice of the gender of a child (*Settings → Organisation and invoices → Families*), with a standard text for "diverse" about the rooms.
- The documentation for administrators is available in German (`docs/de/admin`), page by page like the English one; a test keeps the two in step.

### Changed

- Legal guardians must choose the gender of a child they add (female, male, diverse); "not specified" is no longer offered there.
- The mail that confirms a new e-mail address and the page it opens say which address is replaced by which.
- Help links open the documentation in the language of the interface.
- Who works in the administration is led from the start page to the admin interface; the portal no longer tells them that no family is linked.
- The set-up also checks the extensions `dom`, `xmlreader`, `iconv`, `zlib`, `tokenizer`, `xml` and `ctype`.

### Fixed

- Docker image: the PHP extension `xmlreader` was missing, so importing an Excel file failed there. The new check of the requirements found it.
- Errors (HTTP 500) while the files of a new version were being put in place: visitors now see "Kasmin is being updated" until the files are complete, during the update in the browser and during a deployment.

## [0.26.1] - 2026-11-26

### Fixed

- The start page still showed the text of the very first version and no way to log in. It now shows the organisation, the buttons to log in and to sign up, and the public events.

## [0.26.0] - 2026-11-26

### Changed

- Approvers get one e-mail with all approvals that came in since the last summary, at a time that can be set (default 07:00, several times possible), instead of one e-mail per request. Leave the time empty for the old behaviour.

### Security

- Symfony components updated to 7.4.24 (six advisories of 25 November 2026, among them two about mail delivery where an attacker in the network could get around the required encryption).

## [0.25.0] - 2026-11-26

### Added

- A backup can be restored in the browser (administrators, MySQL and MariaDB): from the list or from an uploaded, also encrypted, file. The state before is saved first. No phpMyAdmin or shell is needed any more.
- REST API: everything the admin interface can do is now also available via REST (requirement X01) – families (create, change, members, invoice recipient), memberships of a person, duplicates (list, merge, dismiss), roles of a person, event series, bus of an event (`bus_booked`, `bus_seats`, `bus`), offers out of turn and reserve places, the schedule of an event, groups, rooms and duties of an event, the lists of an event as JSON, issuing, sending and cancelling invoices, payments and refunds, the invoice archive, versions of mail templates, the mail log, addresses that do not work, sender profiles, public forms and their submissions, consents, deletion requests, the data export and anonymising, statistics and the dashboard, own automations (create, delete) and webhooks. `docs/admin/api.md` describes every group and ends with a table of what is available in the interface, via REST and via MCP.
- REST API: the whole event form – sibling discount, cancellation fee and text, reminder days, prices by age or date and the payment plan in `POST`/`PATCH /events`, the registration form of a role (`registration_form`), registration rounds (`/events/{id}/rounds`), costs (`/events/{id}/costs`), documents with upload and download (`/events/{id}/documents`), event templates (`/event-templates`) and events from a template or as a copy (`POST /events` with `template` or `copy_of`).
- REST API: new scopes `roles:write` (give and take roles; a token can never give or take the role administrator) and `privacy:write` (anonymise people).
- REST API: the confidential lists of an event (kitchen, medical, emergency …) need `health:read`, and every read is recorded in the audit log, as in the admin interface.
- MCP: everything the REST API offers for administrative use is now also an MCP tool (requirement AP01) – 87 new tools (139 in total) for families, memberships, roles, duplicates, changing people and groups, event series and templates, the whole event form (bus, prices, payment plan), registration rounds, costs, documents (list, delete), participation status, offers and reserve places, groups and rooms of an event, lists, statistics and dashboard, issuing, sending and cancelling invoices, payments, refunds, the invoice archive, own automations, single runs, family suggestions for imports, form answers, public forms and their submissions, mail template changes and versions, the mail log, bad addresses, sender profiles, consents, deletion requests, data export, anonymising, settings and webhooks. A test walks the routes of the API and fails when a route has neither a tool nor a documented reason (files and webhook secrets are deliberately not available via MCP).
- MCP: tools that only read are marked read-only and tools that delete, cannot be undone or send mails are marked destructive; optional fields can be emptied by name with `clear`.
- MCP: more that an AI assistant cannot do without the scope `approvals:decide` – choosing the approval settings of a new automation, changing the setting from how many recipients a mailing needs an approval, and giving or taking roles (the role administrator is never available). Via MCP a webhook cannot be created and its address and secret cannot be changed, and a data export that holds emergency contacts needs the setting "All data" like other health and safety data.

### Changed

- REST API: `PATCH /participations/{id}` with the status `cancelled` takes a `reason`, recalculates draft invoices as the admin interface does, and refuses participations that are already cancelled, declined, attended or a no-show.
- REST API: families (`GET /households`) also show `locale` and `invoice_recipient`.

### Fixed

- The check for invoice corrections worked out the family of every registration again for every invoice (4.4 s with two years of data, now 0.7 s).
- Every invoice PDF was about 880 KB because the whole font was embedded, so every invoice mail had 1.2 MB; PDFs carry only the characters they use now (about 25 KB). Found by really sending the mails of two replayed camp years.
- The mail *Event information* showed "Place:" and "Meeting point:" without a value; several children were listed as "Ann, Ben" instead of "Ann and Ben"; the sign-up mail addressed adults by the first name only.
- People who take part for free (e.g. the team) got an invoice for the fixed deposit, and a family with only free places got an invoice over 0. Found by replaying two real camp years.

## [0.24.0] - 2026-11-25

### Added

- Invoice archive: invoices from the system used before are imported from a table and a ZIP with the PDFs and kept read-only; the own numbering continues after the highest imported number.
- Groups, rooms and duties within an event: divisions with any number of groups or rooms, a proposal that spreads the people (equal sizes, ages and genders mixed or genders separated, siblings apart or together, junior counsellors spread, beds of a room respected), changes by hand, notes on what to check, and a list to print.
- Demo data has genders, a team that takes part, a booked bus that is a little too small, and groups and rooms.
- MCP tools for what the REST API already offered: contact data of a person (`list_contact_points`, `add_contact_point`, `remove_contact_point`), legal guardians (`list_guardians`, `add_guardian`, `end_guardianship`), membership types (`list_membership_types`, `create_membership_type`, `update_membership_type`), automations (`get_automation`, `update_automation`), events (`create_event`, `update_event`) and travel by bus or car (`set_participation_travel`).
- REST API: automations have `approver_roles_default` – `true` while no approvers are stored and `approver_roles` shows the default roles.
- Development: the CI scans the running application with OWASP ZAP (public pages, and admin interface and portal as administrator); findings of risk medium or higher fail the run unless `tests/zap/rules.tsv` lists them with a reason.

### Changed

- Travel by bus: children can be set to travel by car too, for legal guardians who bring them themselves. The list *Travel by car* names who brings a child, with phone.
- An AI assistant cannot switch an approval off: via MCP, changing the mode, the approvers, the number of approvals or the limit of an automation needs the scope `approvals:decide` in addition to `automations:write`; so does changing or switching on an automation that runs without approval.
- REST API: `GET /events` and `GET /automation-runs` come in pages like people, families and invoices (`page`, `per_page`, answer with `meta`). Before, they returned up to 200 events and 100 runs at once; now 50 per page unless `per_page` (at most 200) is sent. The MCP tools `list_events` and `list_approvals` take `page` and `per_page`.
- REST API: `POST /groups/{id}/members` answers `201` when the person was added and `200` when it already was a member (before: always `200`).

### Security

- Pages only load scripts, styles, images and fonts from Kasmin itself and only send forms to it (content security policy); features of the device such as camera and location are switched off, pages are not kept in the cache of the browser, and the PHP version is no longer sent.
- The admin interface no longer asks another website (ui-avatars.com) for the picture with the user's initials, and the health page `/up` no longer loads a script and fonts from other servers.

## [0.23.0] - 2026-11-25

### Added

- Setting for how long camp leaders and counsellors keep access to their own events after the end (default 180 days).
- Travel by bus: an event can have a booked bus with a number of seats. Participants and dashboard show how full it is and warn when it is overbooked; adults can be set to travel by car (children always go by bus); lists *Bus list* and *Travel by car*.
- Backups in the browser: back up now, download (also encrypted), and open an encrypted backup again – no shell needed.
- Backup outside the server: every night an encrypted copy goes to a storage folder by WebDAV (https); the system status shows the result.

### Changed

- **Automatic updates are switched on by default** (not in Docker): a new version is installed 10 days after its release, with a notice two days before. Installations that never saved this setting follow the new default; switch it off under *Settings → Organisation and invoices*.

### Fixed

- After a version without changes to the database, the system status kept showing the old database version.

## [0.22.0] - 2026-11-25

### Added

- Families get a confirmation when a registration is cancelled (by themselves, the team, or because an invoice was not paid) and when an offer of a place ran out.
- *Start season* keeps the children on the waitlist of the last event on the waitlist of the new one, with their date.
- Confirmation of participation as a PDF after the event, for the team and in the portal, with the amount paid.
- List *Figures for the team meeting* (roles by gender, new and returning, waitlist); the participants list shows the gender.
- Legal guardians can state the gender when they add a child in the portal.
- Search in *Organisation and invoices*: shows only the settings that match.
- Actions on selected rows: add people to a group or remove them, write to the selection (mailing as a draft), change the status of several registrations.
- Person page with an overview (legal guardians, children, families, roles, groups, memberships, events, invoices, consents, login); family page with invoice recipient, emergency contacts, invoices and mails – each part only with the right for it.
- Dashboard: forms to review, possible duplicates and addresses that do not work in the to-dos; safety sheets changed since the last event.
- *My data* in the portal lists the devices that are logged in, with *Log out everywhere else*.
- Audit log: IP address and browser are shortened after 30 days and entries are deleted after 10 years; both can be set.
- *Help for this page* next to the title of every admin page opens the documentation of the installed version.
- A whole camp year is tested in one run, from the registration to the next season.
- REST API: contact data of a person (`/people/{id}/contact-points`) can be read, added and removed.
- REST API: legal guardians of a person (`/people/{id}/guardians`) can be read, added and ended.
- REST API: membership types (`/membership-types`) can be read, created and changed.
- REST API: automations can be read one by one and changed (`PATCH /automations/{key}`) with the new scope `automations:write`.
- REST API: events can be created and changed (`POST /events`, `PATCH /events/{id}`) with their basic fields and roles.

### Fixed

- The timeline of a person linked sent mails to a page that does not exist; the link opens the mail now.
- The address of a login could be removed in the person form of the admin interface, which locked the person out.
- The proposed SPF entry named `mx` twice when no mail server is set.
- The token form showed a raw key for the scope `health:write`; the API accepted names only up to 100 characters (120 as in the interface).
- Resetting a demo instance failed on the first call when the cache is stored in the database.
- The dashboard and the import list showed links to pages that the role may not open.
- A mail with a long link was wider than the screen in the portal on phones.
- After a mail was written, dates in the same run were shown in the American order (month first) in English.
- When a place was released because an invoice was not paid, the unpaid invoice stayed open for good; it is cancelled with a credit note now if nobody on it takes part any more.
- *Start season* proposed children that are too old again with every run, and did not tell families whose waitlist entry was carried over.

## [0.21.0] - 2026-11-25

### Added

- Roles that count only for the own events: camp leaders see their events and their people, counsellors have lists of their events in the portal. This also applies to existing installations.
- *My notifications*: choose topics immediately or as a digest, and the latest notifications. Until now there was no page for it, so nobody could get notifications. Administrators get deletion requests immediately and errors of automations daily by default.
- Automatic updates (off by default): a version is installed in the night once it has been out for the configured days (default 10, 04:00), with a notice two days before, a notice if a newer version resets the waiting time, and a mail with the changes afterwards.

### Fixed

- Installations that started with a very old version never got the standard mail templates, automations and event types of later versions, so mails such as the registration confirmation were not sent. What is missing is installed with this update.

### Changed

- Upgrades are done in the browser: after the files of a new version are installed, the login page stays reachable with a notice, administrators log in and start the upgrade with a button. No command line is needed. Until now, Kasmin only showed a page with a command.
- The admin interface was not stopped while the database did not match the installed version (also after an accidental downgrade); now every request is checked.
- The API answers with 503 while the database does not match the installed version.

### Security

- Notifications are only sent to people who have the rights for the topic at that moment.

## [0.20.0] - 2026-11-25

Pre-release for testing. Not ready for production use.

### Added

- Waitlist: order by rules per role (priority, took part last time, number of events, registration date), page with reasons, offers and manual actions, skipping with a reason.
- Release of reserve places, reminder to all administrators at a date, automatic release (off by default).
- Waitlists of groups with offers in the portal.
- Own automations: trigger (also weekly, monthly, on a date, changes of status, group or field), people, conditions and steps.
- Approvals by several people; the others are told who decided.
- Schedule of an event, all automation runs of the next 14 days on the dashboard.
- New season: copy an event and start the season with a preview of everything that will happen.

### Security

- Stored approval mails no longer contain the link that decides without a login; it is made when the mail is sent. Until now, people with access to the mail log could decide about automations in the name of an approver, e.g. about their own large mailing.

### Changed

- Standard texts, automations and event types of an update are installed after all changes of the database. Every change is now tested with an upgrade from 0.10.0 and from the last release (SQLite and MariaDB).

### Fixed

- Free places were no longer offered to the waitlist by the daily automation once the registration was closed.

## [0.19.0] - 2026-11-25

Pre-release for testing. Not ready for production use.

### Added

- Mails: logo, colour and footer; images (embedded); HTML source; buttons.
- Mail templates: preview with a real person in all languages for computer and phone, test mail to oneself, restoring versions, comparison with the shipped text and notice of a new one.
- Mailings: review mail by mail, progress, pause and continue.
- List of bad addresses; mailings leave them out. A permanent error is not tried again.
- Retention of the mail log (off by default).

### Fixed

- Mail templates could not be saved in the interface, and the editor would have damaged conditions and buttons.
- Editing a single mail of a mailing removed the layout and the footer links.

## [0.18.0] - 2026-11-25

Pre-release for testing. Not ready for production use.

### Added

- Forms: number and person fields, choices with "Other", ready-made lists (health insurance carriers), smallest and largest values, check digits of insurance numbers (Austria, Germany, Switzerland).
- Export and import of forms as JSON, also by API and MCP.
- Order of the legal guardians as emergency contacts.
- Events: safety sheet not older than … days before the start.
- Safety sheet: mails for the yearly confirmation and thank you, summary to oneself (off by default, without numbers), one-click reminder to selected families, webhook `form.confirmed`.

### Security

- Stored mails no longer contain personal login links; a link is made when the mail is sent. Until now, people with access to the mail log or to the review of a mailing (and to backups) could use the links of others for a limited portal session; links that allow a full login or the admin interface were never stored. Links in mails already stored are removed, and in the test mode mails contain no personal link.
- The preview of mail templates is shown in a sandboxed frame. Until now, someone with the right to edit mail templates could place a script that ran in the session of whoever opened the preview.
- Once there are answers, only people with access to the safety sheets can remove or rename confidential fields, make them less confidential, or change or delete the safety sheet. Until now, form rights were enough to make health data readable.

### Fixed

- Vaccination fields accept "nein" and "unbekannt" in German; until now only the English words were accepted.
- The form builder replaced the English texts of choices with the German ones when saving.
- The API token of a request was not forgotten after the request (no effect with ordinary PHP hosting).

## [0.17.0] - 2026-11-25

Pre-release for testing. Not ready for production use.

### Added

- *My data* in the portal: phone numbers, e-mail addresses (confirmed, old addresses are told), family address, invoice recipient.
- Copy of the own data as a file (portal, and for administrators on the person page).
- Start page of the portal: open tasks, status of the safety sheet, payment data with QR code. Child page: invoices and consents.
- Newsletter question on public forms (can be switched off); the wording of a consent is stored.
- Unsubscribe from single event series and groups. Notice when a child moves up on the waitlist (automation, off by default).
- Spam protection of public forms without third parties (proof of work, `KASMIN_PROOF_OF_WORK`).

### Changed

- Sign-up of legal guardians: nothing is created before the address is confirmed; unconfirmed sign-ups expire after 3 days.
- Own registrations of children: hidden, told without details, or visible.
- Public forms by the API need the proof of work, too.

### Fixed

- Event form: wider sections, the public link no longer runs under the image, headings translated. Automations: the buttons are in a menu in front of each row and no longer cut off. Profile: visible labels for the address fields. Prices no longer break before the currency sign.
- People who had never made a choice could not unsubscribe from the newsletter with the link in the mail.
- One-click unsubscribe of mail programs did not work.

## [0.16.0] - 2026-11-25

Pre-release for testing. Not ready for production use.

### Added

- REST API and MCP: groups, forms (confidential values only with `health:read` / `health:write`), mail templates, mailings (sending always
  needs an approval unless the token has `approvals:decide`), settings, and public events and forms without a token.
- Idempotency keys for API requests.
- Timeline of a person; login link from the person page; single invoices.
- Daily database backups with status on the system page.
- Mails go to the recipients set in the template (legal guardians, the person, or both).
- Groups show who joined and left in the last 30 days.
- Groups: members can be added and removed; groups by rules (age, membership, role, other groups, number of past events) and of the
  participants of an event; subgroups; ended memberships stay as history.
- Mail test mode: all mails, also login links, go to one address; shown in the admin interface.
- Attachments for mail templates and mailings, also documents of events. A mail never goes out without a promised file.
- Large mailings (default: more than 50 mails) are sent after an approval.

### Changed

- Registrations by the API count as made by the team (registration rounds).

### Fixed

- Backups could not be restored with the usual commands, because they did not switch off the foreign key checks (the data in them was
  complete). Older backups: run `SET FOREIGN_KEY_CHECKS=0;` first, see *Upgrading*. Backups are now read at one point in time.
- Mailings about an event no longer go to the legal guardians of people who registered themselves.
- People whose group membership has ended no longer get its mailings.
- Newsletter: the latest choice counts; people who subscribed again stayed excluded.
- Resending a mail, running an automation and rolling back an import need the permission to edit.

## [0.15.0] - 2026-11-24

Pre-release for testing. Not ready for production use.

### Added

- Roles can be assigned to people with a period, and the permissions of every role can be edited (administrators only).
- Event templates (with three default types), copying an event with all dates moved, saving an event as a template.
- More event data, image and documents for participants or for everyone.
- Status by date: announce, open and close the registration, running, finished.
- Public event page; public pages and forms can be embedded in websites named in the settings.
- Registration rounds: returning participants, selection by number of events, waitlist, open. Places are accepted in the portal or
  by paying the first instalment; administrators can offer a place with a reason.

### Changed

- Every page of the admin interface checks the permissions of the role. Treasurers change prices and invoice data only, auditors
  only view finance, consents and the audit log; camp leaders no longer see finance, mailings or settings. Mail accounts,
  roles, API tokens, public address and AI settings are for administrators.
- There is always at least one administrator.
- Events become *running* and *finished* by themselves.

### Fixed

- An empty field for reserve places in an event no longer causes an error.

### Security

- Until 0.14.0 every administrative role, including auditors, could change people, mailings and mail accounts, and through them
  take over the login of an administrator. Pages are restricted now, and login addresses and roles of people with an
  administrative role can only be changed by administrators, whatever page or import is used.
- Pages can no longer be shown in frames of other websites (clickjacking); no addresses are passed on as referrer.

## [0.14.0] - 2026-11-24

Pre-release for testing. Not ready for production use.

### Added

- Questions and consents per event and role, per participant or once per family; changeable until a date; on lists, in mails
  and in the list of participants. Confidential answers are encrypted and never in mails.
- Conditions (price, instalments, cancellation) are shown before registering.
- Public forms: register for an event, apply for the team (with approval), stay informed – with confirmation by e-mail.
- Adults register themselves in the portal; guests with a personal invitation, own registration and own invoice.
- Legal guardians invite further legal guardians; own logins for children from a configurable age (safety sheet read-only).
- Duplicates: suggestions, merge with a choice per field, mark as different people.

### Changed

- What a child registers with its own login is private (can be changed in the settings); the person gets the mails and invoices.
- Guardianship ends at the legal age (setting, default 18); both sides are told.
- Legal guardians of a family become guardians of its children when the family is saved in the admin interface.

### Fixed

- Anonymising now also removes refund names and IBANs, and the reasons of reduced places and cancellations.

## [0.13.0] - 2026-11-24

Pre-release for testing. Not ready for production use.

### Added

- Lists per event: participants, contacts, bus, birthdays, answers, missing safety sheets; for the safety role also
  emergency contacts, kitchen, medical needs, medication, insurance, swimmers, consents and changes since the last event –
  on screen, as PDF, XLSX and CSV.
- Camp folder: one confidential PDF page per child, for the whole event or one child.
- Export of tables as XLSX, CSV and PDF; saved views, also shared; filters with AND, OR and NOT and by age at a date.
- Time zone in the settings; new installations start with the time zone of their language.
- Language switch on public pages and in the portal.

### Changed

- The interface uses the language of the logged-in person; guests get the language of their browser.

### Fixed

- MySQL: the order of choices and sub-fields of form questions was lost (MariaDB was not affected). Forms that already exist on
  MySQL keep the changed order; save the choices again in the form builder to correct it.

## [0.12.0] - 2026-11-24

Pre-release for testing. Not ready for production use.

### Added

- Prices by age and registration date, reduced and free places with reason (finance roles only).
- Cancellation rules per event: refundable until, cancellation fee, conditions shown in the portal before cancelling.
- Corrections: issued invoices that no longer fit are corrected with a credit note and a new invoice, after approval.
- Credits and refunds: overpayments and cancelled invoices become credits with a refund proposal (*Finance → Refunds*).
- One transfer for several invoices, automatically or by hand (*Split*).
- Yearly membership fees per membership type, also as an instalment of an event.
- After payment: confirm the place, change groups. Automation to release unpaid places.
- Optional reminder fees (off by default) and invoice numbers per year.

### Changed

- Issued invoices can no longer be changed.
- Payment reminders are an automation and need approval before they are sent; the daily command no longer sends them alone.
- Registrations are cancelled with a reason instead of changing the status.
- The paid invoice shows the date of the payment.

## [0.11.0] - 2026-11-24

Pre-release for testing. Not ready for production use.

### Added

- Docker: almost complete configuration by environment variables (also as files). They are written to the database at the
  set-up and ignored afterwards; variables that differ from the database are reported in the log.
- Docker: HTTPS with your own certificate, Let's Encrypt (automatic) or a self-signed certificate; port 80 redirects to 443.
- Docker: scheduler, automatic database upgrade with backup, health check and the command `kasmin` in the container.
- Weekly automatic check (tests, security advisories, image scan) with an issue if it fails.

### Changed

- Docker: port 80 redirects to HTTPS by default; behind a reverse proxy set `KASMIN_TLS=off`.
- Login mails use the default mail account of the database, if there is one.

### Security

- STARTTLS (port 587) no longer falls back to an unencrypted connection.

## [0.10.0] - 2026-11-24

Pre-release for testing. Not ready for production use.

### Changed

- Login only with the link or code sent by e-mail, for all roles; the second factor is off (`KASMIN_SECOND_FACTOR=true`
  switches it on).
- Every login of a person with an administrative role is reported to all administrators by e-mail.

### Security

- Twig updated to at least 3.31.1: the previous version had several ways around the sandbox that protects mail templates
  (e.g. CVE-2026-133764, CVE-2026-133770, CVE-2026-133772).
- Login links in mails (valid for 30 days) were meant to be limited, but gave full access, including safety sheets, and
  created a permanent login. They now only open the start page, invoices and offered places; everything else needs a
  fresh link. All remembered logins and sessions are ended once during the upgrade. Affects all versions up to 0.9.0.
- Approval requests and other notifications are no longer shown among the mails in the portal.

## [0.9.0] - 2026-11-24

Pre-release for testing. Not ready for production use.

### Fixed

- **The admin interface did not work in any release package or Docker image so far (0.4.0–0.8.1)**: the JavaScript,
  styles and fonts of Filament were missing. They are now included, and the build fails without them.

### Changed

- The recommended cron interval is every 5 minutes; daily and hourly jobs run at the first call after their time instead
  of only in the exact minute.
- English dates are written day first (the portal showed the due date in the ambiguous American order).
- Admin interface: dates in the format of the language, labels without English capitalisation, instalment names instead of
  keys, no internal requirement numbers.
- Own admin theme, so tables, headings and links in Kasmin's admin pages are styled; menu in a fixed order.

### Security

- API tokens stop working when their owner loses the administrator role (before, they stayed valid until they expired
  or were revoked; affects 0.8.0 and 0.8.1).
- Webhooks and the Webling connector no longer follow redirects.

### Added

- Dashboard: one block per event series with the next event (registrations, last three, waitlist, open and reserve
  places, invoices paid/open/overdue), to-dos, finance, safety sheets (counts only), next and failed automation runs.
- Global search for people (also by e-mail), families, events and invoices, keyboard shortcut Ctrl/Cmd+K.
- "View as legal guardian": read-only preview of the portal for administrators, logged.
- Statistics: age distribution, age groups of equal size for activities, costs and income per event with cost items,
  sibling and role discounts, participants per event (returning/new).
- Data protection: deletion requests with a preview of what is deleted and what must be kept, anonymisation (keeps
  statistics and invoices within the retention period), nightly retention run for health and identity data (default
  7 years after the last event), audit log viewer, consents overview.

## [0.8.1] - 2026-11-24

Pre-release for testing. Not ready for production use.

### Fixed

- Updates by uploading a new release (FTP, demo deployment) kept Laravel's cached package list, so packages added by
  the release were not loaded: invoice PDFs (since 0.7.0), API documentation and MCP (since 0.8.0). The cached files
  are now rebuilt automatically whenever the release changes. The update in the admin interface was not affected.

## [0.8.0] - 2026-11-24

Pre-release for testing. Not ready for production use.

### Added

- REST API v1 with API tokens (scopes, expiry, revoke, last use, shown once), OpenAPI 3.1 documentation at
  `/docs/api` generated from the code (also attached to every release), audit log with the token as actor.
- MCP endpoint `/mcp` for AI assistants on top of the REST API (same tokens and scopes; tools only for granted
  scopes); setting "AI processing allowed" (none / non-confidential / all) limits MCP and health data.
- Automation runs started via API/MCP wait for a human decision unless the token has `approvals:decide`.
- Webhooks: subscribed events signed with HMAC-SHA256, retries with backoff, delivery log, HTTPS only.
- Import of people and families: wizard (CSV/XLSX or Webling), REST API, MCP and command line; dry run, family
  builder (e-mail, phone, legal guardians; address only as suggestion), idempotent re-imports by source id, import
  batches with rollback, historical participations.
- Webling connector (members and member groups via the Webling API, configurable field assignment).
- Export and import of mail templates and automations as JSON (`kasmin:config:export`, `kasmin:config:import`).
- Documentation: API, MCP and webhooks; import; "Migrate with an AI assistant" with a privacy checklist.

### Changed

- Cron documentation: web hosts that do not allow "every minute" (e.g. all-inkl.com) work with every 5 minutes.

## [0.7.0] - 2026-11-23

Pre-release for testing. Not ready for production use. Contains the milestones 0.6 (invoices and payments) and
0.7 (automations); there is no separate 0.6.0 release.

### Added

- Invoices and payments (0.6): prices per role, payment plans with fixed and remaining instalments, sibling discounts
  (staggered with cap or all siblings, oldest pays full) and role discounts; invoice runs per family, numbering and
  RF creditor references, PDF with EPC QR code, invoice/reminder/payment confirmation templates (German and
  English), payments by hand or CSV/XLSX bank import with automatic matching and suggestions, reminders before and
  after the due date, credit notes, invoices in the portal; organisation and invoice settings page; finance demo data.
- `kasmin:login-link` prints a one-time login link (support, or before mail works).
- Automations (0.7): triggers (by button, daily, before/after events, when a place becomes free), modes automatic /
  approval required / manual, approval by e-mail with one-time links (decision only on the page, untick single
  actions, second-factor code), reminder and expiry of requests, approvals inbox and run history, dry run, safety
  limit; actions: waitlist offers with deadline (accept/decline in the portal), expiry of offers, invoice runs,
  mails to participants, safety sheet reminders with interval and maximum, start season, close event, age notice;
  standard automations (switched off) and the template "Place offered from the waitlist".

### Changed

- All login links except the long-lived links in mails can now be used only once.

### Fixed

- Rate limits are counted per purpose (login link request, code, link, approvals, sign-up …); before, all shared one
  counter per IP, so using links could block requesting a login link.
- SQLite: roles that start today were not active yet (date compared as text); role periods are now compared as dates.

### Changed (deployment)

- Demo deployment: concurrency per instance on the job level, so a skipped run cannot cancel a pending release
  deployment.

## [0.5.0] - 2026-11-23

Pre-release for testing. Not ready for production use.

### Added

- Mail: SMTP/IMAP accounts with rate limits and connection test, sender profiles, mail queue with retries, copy of
  sent mails via IMAP, replies and bounces read from IMAP and assigned to people.
- Mail templates in German and English with a formatted editor, sandboxed placeholders (no confidential fields),
  versions and preview; default templates (registration confirmation with waitlist position, safety sheet request
  and reminder, event information, newsletter).
- Mailings: recipients from groups and events, to legal guardians/the person/both, one mail per family, opt-outs,
  prepare → review/edit single mails → send; mail log with resend.
- Footer links in every mail: e-mail settings, unsubscribe, no more information, deletion request (signed links,
  action only after a button press).
- Admin notifications immediately or as daily/weekly digest; registration confirmation mails; mails in the portal.
- System status page for administrators: PHP support, extensions and write permissions, cron job, mail queue,
  database, Kasmin version, and a mail DNS check (SPF, DKIM, DMARC with suggested records; warning if DMARC is not
  `p=reject`).
- System notifications for administrators (shown after login, mailed once): cron job missing, lowest supported PHP
  version with end-of-support date, new Kasmin version available.
- Self-update in the admin interface for web hosting installations (requirement check, checksum, backups, rollback,
  database upgrade); disabled in Docker with a notice to update the image.
- Direct mail delivery to the recipients' mail servers with DKIM signing (key generated by Kasmin).

### Changed

- Docker image now based on **Alpine Linux 3.24** with its PHP 8.5 packages and Apache (345 MB instead of about 1 GB);
  all packages upgraded during the build, no package cache in the image; bash and vim included for maintenance.

## [0.4.0] - 2026-11-23

First public pre-release for testing. Not ready for production use.

### Added

- Laravel 13 application skeleton, licence (AGPL-3.0), contribution and security guidelines, versioning rules.
- Docker-based development environment (PHP 8.5, MariaDB 11, Mailpit), static analysis with Larastan (level 8).
- Kasmin logo, favicons and web manifest.
- Production Docker image (Apache + PHP 8.5) and CI pipeline: code style, static analysis, composer audit, tests on
  PHP 8.3–8.5 with MariaDB and MySQL (8.6 experimental), Semgrep, Trivy container scan, GUI tests with Playwright
  on phone and desktop, Docker images per branch, commit and release, coverage and security badges.
- Database version lock: Kasmin stops if the database is newer than the code; `kasmin:upgrade` (with PHP-only
  database backup and lock) and `kasmin:status`; backward migration commands disabled in production.
- Release packages: installable ZIP with checksum for every release tag and a rolling development build per branch.
- Installer: one-file bootstrap script (releases fetched live from GitHub, last 10 with date and changelog link,
  development mode per branch, SHA-256 verification, access code, writes `.env`), web installer (organisation,
  language, default content German/English/none, first administrator) and `kasmin:install`; tested in CI.
- Kasmin colours in the Tailwind theme; simple start page.
- People and families: persons with contact points (purposes login/information/invoices/emergency), legal
  guardianship, households with legal guardians and children, membership types and memberships, roles with
  periods; default roles and membership types (German/English) from the installer; the first administrator is a
  person with the administrator role.
- Passwordless login with one-time link (confirmation click, mail-scanner safe) and six-digit code, brute-force
  protection, same answer for unknown addresses; second factor (TOTP with QR code) for administrative roles.
- Append-only audit log for all changes (old/new values) and all login events (method, token ID).
- Admin interface (Filament 5) with people and families; portal start page for legal guardians with their children.
- Demo data generator `kasmin:demo` (German and English, fictitious, reproducible).
- Groups, event series and events with status, participant roles with places, reserve places, age limits (at event
  start or a reference date) and who registers; registrations binding immediately or as requests.
- Registration with waitlist (position and total length), cancellation, reserve places assigned by the team with a
  reason; participants board in the admin interface.
- Public sign-up for legal guardians (name, e-mail, privacy consent, honeypot) with login link; portal: add
  children, see matching open events, register or join the waitlist, cancel.
- Demo data now includes a camp series and an alumni series with an open camp and a waitlist.
- Form builder for person forms (12 field types, labels and help texts in German and English, confidentiality,
  carry-over, list use, versions); default safety sheet (until 16, yearly confirmation) and general information
  (T-shirt size, need for new T-shirts).
- Safety sheet in the portal: pre-filled, one-click confirmation of unchanged data, history of changed fields;
  family-wide emergency contacts after the legal guardians.
- Encrypted answers; confidential values never in the audit log; safety data in the admin interface only for the
  safety role and administrators, with logged views.
- HTTP hooks for hosting without a command line: upgrade after deployment, web cron, demo set-up (disabled without
  `KASMIN_HOOK_TOKEN`); `kasmin:demo --email-domain`.
- Deployment of the latest release to demo instances (German and English) via FTPS.

### Security

- Docker image: system packages updated and build packages removed after compiling the PHP extensions – the
  container scan reports no high or critical findings any more (previously 75 in Debian packages).

[Unreleased]: https://github.com/kasmin-org/kasmin/compare/v0.65.7...develop
[0.65.7]: https://github.com/kasmin-org/kasmin/releases/tag/v0.65.7
[0.65.6]: https://github.com/kasmin-org/kasmin/releases/tag/v0.65.6
[0.65.5]: https://github.com/kasmin-org/kasmin/releases/tag/v0.65.5
[0.65.4]: https://github.com/kasmin-org/kasmin/releases/tag/v0.65.4
[0.65.3]: https://github.com/kasmin-org/kasmin/releases/tag/v0.65.3
[0.65.2]: https://github.com/kasmin-org/kasmin/releases/tag/v0.65.2
[0.65.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.65.1
[0.65.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.65.0
[0.64.2]: https://github.com/kasmin-org/kasmin/releases/tag/v0.64.2
[0.64.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.64.1
[0.64.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.64.0
[0.63.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.63.0
[0.62.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.62.1
[0.62.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.62.0
[0.61.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.61.1
[0.61.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.61.0
[0.60.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.60.0
[0.59.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.59.1
[0.59.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.59.0
[0.58.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.58.0
[0.57.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.57.0
[0.56.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.56.0
[0.55.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.55.0
[0.54.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.54.1
[0.54.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.54.0
[0.53.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.53.0
[0.52.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.52.0
[0.51.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.51.0
[0.50.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.50.0
[0.49.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.49.0
[0.48.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.48.0
[0.47.2]: https://github.com/kasmin-org/kasmin/releases/tag/v0.47.2
[0.47.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.47.1
[0.47.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.47.0
[0.46.3]: https://github.com/kasmin-org/kasmin/releases/tag/v0.46.3
[0.46.2]: https://github.com/kasmin-org/kasmin/releases/tag/v0.46.2
[0.46.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.46.1
[0.46.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.46.0
[0.45.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.45.1
[0.45.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.45.0
[0.44.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.44.1
[0.44.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.44.0
[0.43.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.43.1
[0.43.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.43.0
[0.42.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.42.0
[0.41.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.41.0
[0.40.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.40.0
[0.39.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.39.1
[0.39.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.39.0
[0.38.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.38.0
[0.37.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.37.0
[0.36.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.36.0
[0.35.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.35.0
[0.34.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.34.1
[0.34.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.34.0
[0.33.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.33.1
[0.33.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.33.0
[0.32.2]: https://github.com/kasmin-org/kasmin/releases/tag/v0.32.2
[0.32.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.32.1
[0.32.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.32.0
[0.31.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.31.1
[0.31.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.31.0
[0.30.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.30.0
[0.29.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.29.0
[0.28.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.28.0
[0.27.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.27.0
[0.26.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.26.1
[0.26.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.26.0
[0.25.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.25.0
[0.24.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.24.0
[0.23.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.23.0
[0.22.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.22.0
[0.21.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.21.0
[0.20.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.20.0
[0.19.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.19.0
[0.18.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.18.0
[0.17.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.17.0
[0.16.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.16.0
[0.15.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.15.0
[0.14.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.14.0
[0.13.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.13.0
[0.12.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.12.0
[0.11.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.11.0
[0.10.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.10.0
[0.9.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.9.0
[0.8.1]: https://github.com/kasmin-org/kasmin/releases/tag/v0.8.1
[0.8.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.8.0
[0.7.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.7.0
[0.5.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.5.0
[0.4.0]: https://github.com/kasmin-org/kasmin/releases/tag/v0.4.0
