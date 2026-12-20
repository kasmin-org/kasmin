# Lists of the administration – technical details

> German version: [docs/de/operations/admin-lists.md](../de/operations/admin-lists.md).

How the lists (tables) of the administration keep what was searched, show their filters and selection, and work on a phone,
and how the theme helps keyboard users and small screens The forms have their own page: [Forms of the administration](admin-forms.md).

<a id="search-filters-and-sorting-stay-g16"></a>

## Search, filters and sorting stay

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
- Saved views (*Views → Save this view*) are unchanged: they keep a state under a name for later and for others.
- Limit: the columns shown are not part of it (they stay as Filament keeps them); the lists of the pages built with Blade
  (tab *Lists* of an event, statistics) keep their choice in the address as before.

## Filters plainly

- The membership filter of *People* says **Membership status** and **Reference date** (empty: today) instead of *State* and
  *On*; a choice without a value says **All**.
- **Reset** in the filter panel is grey – it removes filters, it deletes nothing.
- The number at the filter button only shows while at least one filter is on. `ListDefaults` gives the button
  `data-active-filters` with the number; the theme hides the number at 0. This also ends the visible "0" that read like a message.
- Every active filter is a **chip above the list** with its own ×; *Remove all filters* removes them together (Filament's
  indicators). Filters with their own fields name their values in the chip (age, membership, audit log: action and dates).

## Bulk actions name the count

The button of the bulk actions says **Actions for 3 people** (or *registrations*, otherwise *entries*) instead of *Bulk actions*;
its menu is 24 rem wide and an entry wraps instead of being cut off.

- The selection is counted in the browser (Filament keeps it there, also *Select all 117*). `ListDefaults::bulkAttributes()` gives
  the button the pattern (`Actions for 1 person|Actions for :count people`) and a small Alpine script that writes the text into
  the button – as text (`textContent`), never as HTML – when the selection changes and again when Livewire renders the list
  (sorting, paging). Without JavaScript nothing changes: the administration needs JavaScript anyway.
- The word comes from the label of the table (`modelLabel`); a table without one counts *entries*.

## Yes and no

A yes/no column where *no* is the normal case (reserve place of a registration, an edited mail of a mailing, administrator role,
MCP and health data of an API token) uses `App\Filament\Support\FlagColumn`: *yes* is a grey badge (*Reserve place*, *Edited*,
*Yes*), *no* leaves the cell empty. Before, every row showed a red X – the colour of an error for a normal state.

- The empty cell says *No* to screen readers (`sr-only`); the export writes *No*.
- Columns where both answers matter (a consent given or refused, a membership type with fee) keep their icons.

## Lists on a phone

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

## Tabs below a person on a phone

The tabs below a person (*Memberships*, *Roles*, *Legal guardian*, *Children*, *Emergency contacts*) ran out of the screen. On a
phone they are a **select list** *Section*; from 768 px on the tabs stay. `App\Filament\Support\RelationTabsAsSelect` (used by
*Edit person* and *View person*) puts the list before Filament's tabs; both set the same `activeRelationManager`, so the page
shows the same section either way. A page with one relation manager has no tabs and no list.

<a id="keyboard-contrast-and-touch-g28-g29-g33"></a>

## Keyboard, contrast and touch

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

## Lists of an event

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

## Tests

`tests/Feature/Lists/AdminListsTest.php`: the persistence of every list and its effect, the filter labels, the neutral reset, the
counter and the chips, the label and width of the bulk actions, the yes/no columns, the columns of a phone and the export without
them, the select list of the tabs, and the rules of the theme.
