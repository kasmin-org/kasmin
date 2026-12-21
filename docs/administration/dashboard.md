# Dashboard, search and statistics

## Navigation

The admin interface has five **areas**, shown at the top next to the logo: **People**, **Events**, **Communication**,
**Finance** and **Administration**. The navigation on the left shows only the pages of the open area:

| Area | Pages |
|---|---|
| People | People, Groups, Membership types, Custom fields; *Maintenance:* Duplicate entries, Import people, Imports; *Forms:* Forms, Public forms, Submissions |
| Events | Events, Event series, Lists, Calendar and website, Statistics; *Templates:* Event templates |
| Communication | Mailings, Mail templates, Mail log, Mails to approve (only with [a token that holds mails back](../communication/mail.md#mails-that-an-ai-assistant-sets-off)), To print (only with [letters by post](../communication/letters.md)), Undeliverable addresses, Newsletter |
| Finance | Overview, Chart of accounts, Budget, Bookings, Invoices, Payments (tabs *Incoming*, *Outgoing*), Expense claims, Reports, Periods, Settings ([the menu of the area Finance](../accounting/do-i-need-it.md#menu)). With *Use accounting* off only Invoices, Payments and Settings (see [Accounting](../accounting/do-i-need-it.md#use-accounting-or-only-invoicing)) |
| Administration | Global settings, Organisation, Roles, E-mail sending, Deletion and retention, Audit log, API tokens, Webhooks; *Automations:* Automations, Runs and approvals; *System:* System status, Backups, Update |

The **logo** at the top left opens the start page (the dashboard); there is no entry for it among the areas, so that
the bar fits on every screen. An area is shown only to people who may open at least
one of its pages – *Administration* only to those with a right for one of its pages; the global settings, the system
pages, backups and the update only to administrators. *My notifications* is in the user menu at the top right. On a
phone, the areas are at the top of the menu, with **Dashboard** as the first entry; on a computer the same list is on
the left of the dashboard.

The bar at the top adapts to the width of the window, so it never scrolls sideways:

```
from 1440 px    [logo]  People  Events  Communication  Finance  Administration   [Search …    ]  bell  user
1024–1439 px    [logo]  People  Events  Communication  Finance  Administration              (Q)  bell  user
below 1024 px   (menu)  [Search …]  bell  user        – the areas are in the menu
```

Between 1024 and 1279 px the areas show their names without icons. `(Q)` is the search button: a click, `Ctrl+K`
(Mac: `⌘K`) or the Tab key opens the search field over the bar; it closes again when you click elsewhere. The
navigation on the left is compact, so that an area with a usual number of pages fits on a laptop screen
(1366 × 768) without a scroll bar; only a long area such as *Finance* scrolls on small screens.

## Dashboard

The start page of the admin interface shows:

- **One block per event series** with its next event (or the latest, if none is coming): days until the start,
  registrations, waitlist, places still open before the waitlist starts, free reserve places, places per role written out
  (*Child: 19 of 20 places, 26 on the waiting list*), the last three registrations (*No registration yet.* while there is
  none) and – for finance roles – invoices paid / open / overdue with sums. The title and the number of registrations open
  the [registrations of the event](../events/events.md#know-the-pages-of-an-event).
- **To do today**: first the **warnings** of the events – *Bus overbooked: Camp 2027 – 2 too many*, *Registration closes in
  3 days: Camp 2027* (within 7 days; not when it simply closes at the start) –, then only the tasks with a number above 0: approvals waiting, *Mails to approve*, registration
  requests to confirm, *Submissions to review*, *Possible duplicate entries*, *Undeliverable addresses*, deletion requests, *Mail log:
  undeliverable (30 days)* and *Assign payments*. Everything else is summed up as *Everything else is done.*; with nothing to
  do the tile says *All done – nothing is waiting.* Every line links to the list and is named like its menu entry; *Mail log:
  undeliverable (30 days)* opens the mail log with the filter *Undeliverable (30 days)* already set.
- **Finance** (finance roles): open and overdue invoices, assign payments, last bank import.
- **Forms for events** of the next events: confirmed / missing – counts only, no content; left out while no form is asked
  for events.
- **Next automation runs** in the coming 14 days and failed runs.

## Global search

`Ctrl+K` (Mac: `⌘K`) or the search field at the top finds people (also by e-mail address), events and
invoices (by number, payment reference or payer). On screens narrower than 1440 px the field is a magnifier button
next to the bell (see [Navigation](#navigation)).

## View the portal of this person

On a person's page, administrators (only this role, because safety sheets are visible) can use **View the portal
of this person**. It opens the portal exactly as this person sees it – read only; nothing
can be changed in the preview. A banner shows the preview and ends it. Start and end are recorded in the audit log.

## Statistics

*Events → Statistics*, per event and role:

- **Age distribution** at the start of the event (or the reference date of the event).
- **Age groups for activities**: splits the participants into 2–5 groups of about the same size, youngest first,
  with age range, birth dates and the names (children born on the same day stay together). **Export** next to the
  number of groups opens a menu: tick the fields per person (group, first name, last name, age at the start, date of
  birth, gender, role) and choose Excel, CSV or PDF. It needs the right to see people and is recorded in the log;
  confidential data such as health information cannot be exported here.
- **Costs and income** (finance roles): invoiced amounts, still open, discounts given, the **costs booked for the event** per
  expense account, the result and the costs per participant. Only valid invoices count: a cancelled or corrected invoice no
  longer, and its credit note not a second time. See *Costs of an event* below.
- **Discounts** (finance roles): sibling discounts by child position and member discounts, with sums.
- **Participants per event** of every series: returning and new participants. *Returning* means: was already at an
  earlier event of the same series, in any year – not only the year before. The question mark next to the word shows
  this when the mouse is over it (on a phone: tap it).

### Costs of an event

The costs come **from the accounting**: every line of a booking on an **expense account** that names the event (see
[Accounting → The event of a booking](../accounting/bookings.md#the-event-of-a-booking)). What a cost is, you book once:

| Booked as | Counts for the event |
|---|---|
| an expense claim of the event | its expense, on the day it is approved |
| a supplier invoice with the event | its expense; a cancellation of the rest takes it back |
| a typed booking with the event on an expense line | that line (a refund booked with the event takes it back) |
| a deposit for the event in an earlier period | **once Kasmin moves it** into the period of the event; until then the statistics name it below the table (*… paid in advance are deferred*) |
| the allocation of the administration at the closing | **no** – it goes to cost centres, not to events |

Example (a test of Kasmin): *Holiday camp 2029*, 20 participants. The deposit of 1,000.00 for the accommodation was paid in 2027 and moved
into 2029 on 1 January 2029; in July a receipt for food of 1,840.00 and mileage of 96.60 were booked; the invoices total
8,400.00.

```text
 Costs and income – Holiday camp 2029
   Invoiced                           8,400.00
   Costs (booked for the event)       2,936.60
     – Accommodation                  1,000.00   ◄── the deposit of 2027, moved on 01.01.2029
     – Food                           1,840.00
     – Travel                            96.60
   Result                             5,463.40
   Costs per participant (20)           146.83
```

**Why:** the figures are booked once and agree with the income statement; several events of one series in the same year are told
apart by the event of their lines, not by their cost centre. **Limits:** only while the accounting is used – without it the section
shows the income and says that costs come from the bookings; costs booked without the event (e.g. a typed booking on the cost
centre only) are not counted for any event; the share of the administration's costs is only in the cost centre report. Income is
still taken from the invoices of the event (as before), not from the bookings.

## Forms of the administration – technical details

> German version: [docs/de/administration/dashboard.md](../de/administration/dashboard.md).

How the forms of the administration check what is typed in, show dates and name records, and why. The public
forms and the portal have their own page: [Public forms and portal](../events/registration.md).

### Messages at the field

The browser used to check a form before Kasmin saw it: an empty required field showed the browser's bubble – in the language
of the browser, only for the first field and only for a few seconds. Now every form of the administration has `novalidate`
(`resources/views/filament/no-browser-validation.blade.php`, a render hook at the end of the page). Kasmin checks on the
server and shows **every** message below its field at once; it stays until the value is right.

- Livewire sets the attributes of a form again when it updates the page; a `MutationObserver` gives every new or changed
  form `novalidate` again.
- Without JavaScript the administration does not work at all (a notice covers it), so there is no case without the checks of
  Kasmin.

### Check when a field is left

| Field | Rule |
|---|---|
| e-mail address | Laravel's `email` and `EmailWithDomain` – a domain with a dot (*eva@x* is refused), as in the public forms |
| mobile number | the rule of the contact data (`ContactDetails::mobileRules()`) |
| postcode | letters, digits, spaces and hyphens |
| date of birth | a date not in the future |

`App\Filament\Support\CheckOnBlur` makes a field `live(onBlur: true)` and checks only this field on the server
(`validateOnly`) when it is left. A wrong value has its message at once; it disappears as soon as the value is right. Saving
checks every field again. One request per field left – only for these fields, not for every field of a form.

### Dates

Every date in Kasmin is **typed or picked** – in the administration, in the portal and in the public forms. The button in the
field opens the calendar of the device.

| Typed | Kasmin reads |
|---|---|
| `18.12.2026`, `18.12.26`, `18/12/2026`, `18-12-2026`, `18 12 2026` | 18 December 2026 |
| `18122026`, `181226` | 18 December 2026 |
| `2026-12-18` | 18 December 2026 |
| `3.5.48` as a date of birth | 3 May 1948 – never in the future |
| `3.5.48` in any other field | 3 May 2048 |

- The day always comes first, also in English: `12/18/2026` is no date. Times: `14:30`, `14.30`, `1430`, `930` or `14`.
- When you leave the field, the date is shown as the language writes it. A text that is no date stays as you typed it, with a
  message at the field; it is never saved.
- On a page without a form (reports, statistics) the page keeps the last date until the new one is right.
- The portal and the public forms also work without JavaScript: the server reads the same texts.
- REST and MCP take `2026-12-18` only.

For developers: `DatePicker`, `DateTimePicker` and `TimePicker` are declared as usual; `App\Filament\Support\DateField` sets the
view, the rule and the message for all of them. A date of birth is `DateField::birthDate()`. In Blade pages:
`<x-admin-date>` (administration) and `<x-date-input>` (portal, public forms) with `DateText::merge()` in the controller. The
browser (`resources/js/date-text.js`) and the server (`App\Support\Input\DateText`) are tested with the same cases
(`tests/Fixtures/date-texts.json`).

### Names and layout

- **Whole name.** A person is named with first and last name in the title (*Edit Julian Baumgartner*), the breadcrumbs, the
  dialogs and the global search (`PersonResource::getRecordTitle()`).
- **Whole width.** The sections of the person form span the whole width like *Notes*; two columns from a tablet on.
- **No abbreviations.** *Country* instead of *Country (ISO)* (the field still takes the ISO code and the name, see
  [Contact data and country](../people/people.md)); the event list says *Waiting list 26* instead of *WL 26*.

<a id="buttons-dialogs-and-empty-lists-g4-g14-g35-g36"></a>

### Buttons, dialogs and empty lists

| Where | Before | Now |
|---|---|---|
| page that creates a record | *Create* | *Create person*, *Create event* … (`NamedCreateButton`; the German title says *Person anlegen*) |
| new mailing | *Create*, *Create & create another* | **Save as draft** only – nothing is sent before the preview |
| bulk action *End membership on …* | heading without a number, *Confirm* | *End the membership of 3 people*, up to five names, **End 3 memberships** |
| event page | *Repeat* | **Copy as further dates** – what it does: further dates as copies of the event |
| empty list | grey *X* and *No mailings* | a neutral symbol for every list; mailings, events and people say what they are for and offer the first one |
| choice fields of mailings and events | *Select an option* | what an empty choice means (*No group*, *All statuses*, *Choose a mail template*) |

The texts of the recipients of a mailing are one sentence with *More* (the [technical page](../communication/mailings.md)); the preview says
in words who gets the mailing.

<a id="drafts-in-the-browser-g13"></a>

### Drafts in the browser

The form of an event and the one of a mailing take time. The warning before leaving the page helped, but not when the session
ran out, the browser crashed or the battery of the phone was empty. Now (`resources/views/filament/form-draft.blade.php`,
`App\Filament\Support\FormDraft`):

```text
 form changed, not saved ──► every 3 s: draft in localStorage   (key: page · record or "new" · person)
 saved                    ──► draft removed
 page opened again, draft differs from the form ──► bar "Unsaved draft of 13 Dec 2026, 20:15 in this browser."
                                                     [Restore] ─► the form gets the draft, still to be saved
                                                     [Discard] ─► draft removed
```

- **Pages:** create and edit an event, create and edit a mailing.
- **Not in a draft:** files chosen for upload (the picture and the documents of an event, the attachments of a mailing) – a
  browser cannot keep them.
- **Only in this browser:** nothing goes to the server before *Save*; another device or browser does not see the draft. The
  key names the person, so that two people on one computer do not get each other's draft. A draft stays until it is saved,
  restored or discarded – on a shared computer, discard it.
- While a draft is offered, the form does not overwrite it.

### The pages of an event

- **Sub-navigation** (`EventResource::getRecordSubNavigation()`, at the top): *Registrations* (`EventRegistrations`, a view
  page with only the lists of registrations and of the waiting list, for everybody who may open the event), *Edit*,
  *Schedule*, *Groups, rooms, duties* and, for a date of a recurrence, *Recurring dates*. The row action *Registrations* of the
  list and the dashboard lead there. There is no separate overview page: the tile of the event on the dashboard is the
  overview.
- **Tabs** in the form (`Tabs`, `persistTabInQueryString`): *General*, *Roles and places*, *Prices and instalments*.
  Filament opens the tab of the first field with an error. The key of a tab must not be the name of a list in it (`tab-roles`, not
  `roles`): the buttons of the list would not be found.
- **Collapsed:** *More details* and every saved role and instalment (`EventForm::roleSummary()` and `installmentSummary()` as labels).
- **Functions that few events need** (`App\Filament\Support\MoreFunctions`, `FormFunction`): a button adds the section with its fields, what is
  filled in is always shown. Nothing about it is stored. While a function is not shown, hidden fields store its empty values, without the
  rules of the fields and only for who may change them, so no error can stand in a field that nobody sees.
- **More actions** (`ActionGroup`): cancel, take place after all, delete – also *Delete* of a person.

## Lists of the administration – technical details

> German version: [docs/de/administration/dashboard.md](../de/administration/dashboard.md).

How the lists (tables) of the administration keep what was searched, show their filters and selection, and work on a phone,
and how the theme helps keyboard users and small screens The forms have their own page: [Forms of the administration](dashboard.md).

<a id="search-filters-and-sorting-stay-g16"></a>

### Search, filters and sorting stay

Every Filament list keeps its search, its filters and its sorting **for the session** – after reloading the page, after
opening a person and coming back, after a visit to another page. `App\Filament\Support\ListDefaults` sets this for every table
(`Table::configureUsing`, called in `AppServiceProvider`):

```php
$table->persistSearchInSession()->persistFiltersInSession()->persistSortInSession();
```

- The state is stored per list in the session (Filament's session keys), not in the database. Logging out or a new session
  starts with empty lists again.
- An address with its own search or filters (e.g. a link of the dashboard: *Possible duplicate entries*, *Assign payments*)
  wins over the stored state and then becomes the stored state.
- Limit: the columns shown are not part of it (they stay as Filament keeps them); the lists of the pages built with Blade
  (tab *Lists* of an event, statistics) keep their choice in the address as before.

### Filters plainly

- The membership filter of *People* says **Membership status** and **Reference date** (empty: today) instead of *State* and
  *On*; a choice without a value says **All**.
- **Reset** in the filter panel is grey – it removes filters, it deletes nothing.
- The number at the filter button only shows while at least one filter is on. `ListDefaults` gives the button
  `data-active-filters` with the number; the theme hides the number at 0. This also ends the visible "0" that read like a message.
- Every active filter is a **chip above the list** with its own ×; *Remove all filters* removes them together (Filament's
  indicators). Filters with their own fields name their values in the chip (age, membership, audit log: action and dates).

### Bulk actions name the count

The button of the bulk actions says **Actions for 3 people** (or *registrations*, otherwise *entries*) instead of *Bulk actions*;
its menu is 24 rem wide and an entry wraps instead of being cut off.

- The selection is counted in the browser (Filament keeps it there, also *Select all 117*). `ListDefaults::bulkAttributes()` gives
  the button the pattern (`Actions for 1 person|Actions for :count people`) and a small Alpine script that writes the text into
  the button – as text (`textContent`), never as HTML – when the selection changes and again when Livewire renders the list
  (sorting, paging). Without JavaScript nothing changes: the administration needs JavaScript anyway.
- The word comes from the label of the table (`modelLabel`); a table without one counts *entries*.

### Yes and no

A yes/no column where *no* is the normal case (reserve place of a registration, an edited mail of a mailing, administrator role,
MCP and health data of an API token) uses `App\Filament\Support\FlagColumn`: *yes* is a grey badge (*Reserve place*, *Edited*,
*Yes*), *no* leaves the cell empty. Before, every row showed a red X – the colour of an error for a normal state.

- The empty cell says *No* to screen readers (`sr-only`); the export writes *No*.
- Columns where both answers matter (a consent given or refused, a membership type with fee) keep their icons.

### Lists on a phone

Below 768 px (Tailwind `md`) a list shows only what is needed to find a row: the name, a status badge and the key number. The
other columns appear from 768 px on (`visibleFrom('md')`); on a computer nothing is missing.

| List | On a phone | From 768 px on, in addition |
|---|---|---|
| People | **Person** (last and first name, *Age 12* below) and the membership | last name, first name, age; date of birth, city, date of joining and of leaving can be switched on |
| Events | title, status, places | series, organiser, start |
| Invoices | payer, open, status | number, event, instalment, total, due |
| Registrations of an event | person, status, tick *Takes the bus* | role, waiting list, reserve place, registered |

- The column *Person* exists only on a phone (`hiddenFrom('md')`); search and sorting work on it as on last and first name. The
  export leaves it out – it exports the columns of a computer.
- **Fewer columns at first:** the list of people shows the age, not the date of birth; *Date of joining* and *Date of leaving* are
  off and can be switched on in the column menu.
- *View* and *Edit* in a row of people and *View* in a row of invoices are left out on a phone: the row itself opens the record.
- A long badge (e.g. *Ordinary member (team, board)*) wraps on a phone instead of pushing the list sideways.

### Tabs below a person on a phone

The tabs below a person (*Memberships*, *Roles*, *Legal guardian*, *Children*, *Emergency contacts*) ran out of the screen. On a
phone they are a **select list** *Section*; from 768 px on the tabs stay. `App\Filament\Support\RelationTabsAsSelect` (used by
*Edit person* and *View person*) puts the list before Filament's tabs; both set the same `activeRelationManager`, so the page
shows the same section either way. A page with one relation manager has no tabs and no list.

<a id="keyboard-contrast-and-touch-g28-g29-g33"></a>

### Keyboard, contrast and touch

All in `resources/css/filament/admin/theme.css` (built by Vite: `npm run build`, done by the Docker image, the release and CI –
`public/build` is not in the repository).

- **Focus:** links, buttons, menus, tabs, options and check boxes get a ring of 2 px in the primary colour with a gap of
  2 px on `:focus-visible` – after the Tab key, not after a click. Fields keep the ring of their frame.
- **Placeholders:** grey 500 on white (about 4.8:1) instead of grey 400 (about 2.6:1); grey 400 on the dark background.
- **Touch targets:** below 768 px buttons, icon buttons (menu, bell, user menu, row actions), links, entries of menus, the
  menu on the left, tabs and page numbers are at least 44 × 44 px; check boxes 22 px (the cell around them is larger); a link of a
  row is at least 44 px high. The bell of the notifications is 44 px everywhere.

Measured on the list of people at 390 px: before, 63 of 133 controls were smaller than 44 px; after, 18 of 81 – the rest are the
check boxes (22 px in a larger cell), the sort buttons in the head of the table and links in running text (system notice).

### Lists of an event

The tab *Lists* (`EventListsPage`), REST and MCP get every list from `App\Support\Lists\EventLists`: `offered()` names the lists an event has and somebody may
see, `whyNot()` the reason why one is missing, `build()` the content as a `ListTable`.

- **Own lists** are in `own_lists` (name, people, *only people with something to report*, *confidential*) and `own_list_columns`: each column has exactly one of
  `field` (a fixed detail, `ListColumns::FIXED`), `person_field_id` (a custom field) and `form_field_id` (a question). When a field is deleted, its column goes
  too. In addresses, REST and MCP an own list is its id, a built-in one its name.
- **Confidential** is never stored but worked out from the columns at every access (`OwnList::isConfidential()`): the tick can only make a list confidential in
  addition. When a question becomes confidential later, it counts from the next request on.
- **Ordinary answers of a form with health data** (*My child can swim*) are opened to others only by who may see health data (`OwnLists::save()`). A list is ticked by itself
  when such a question stands beside a confidential one, when its form gets *Contains health data* and when a question on it is no longer confidential (`OwnLists::close()`): it never
  opens because something else has changed.
- **A cell** (`ListCell`) knows whether the person is asked, whether the answer is missing and whether it reports something – by `FormValue::missing()` and `reports()`,
  as everywhere.
- **Everything at once:** `ListPeople` reads forms, answers, custom fields, groups and the division for all participants together. A list asks the database as often
  for 50 people as for 5 (`ListQueriesTest`).
- **Prepared lists** are created by `OwnListDefaults` with the content for clubs with children and for camps; those that are there – by their name – get only
  the new questions of the sheet, and only when they show others of it already.

### Tests

`tests/Feature/Lists/AdminListsTest.php`: the persistence of every list and its effect, the filter labels, the neutral reset, the
counter and the chips, the label and width of the bulk actions, the yes/no columns, the columns of a phone and the export without
them, the select list of the tabs, and the rules of the theme.
