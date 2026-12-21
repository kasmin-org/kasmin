# Importing people and legal guardians

Kasmin imports people with their address, legal guardians, groups, memberships and past participations from a CSV or Excel
file, from **Webling**, via the REST API or through an AI assistant (MCP). Every import:

- can run as **dry run** first: what would be created, updated or skipped, with errors per row;
- recognises the **same legal guardians** in flat lists (see below); families are not stored, they follow from the legal
  guardians (see [Families](families.md));
- is **idempotent**: rows keep their source and `source_id`, so the same export can be imported again (e.g. weekly
  until the switch) without duplicates; changes in the source update the person;
- is an **import batch** that can be **rolled back** (*People → Imports → Roll back*) as long as nothing was changed
  afterwards.

Health data are not imported this way.

> All ways of taking data over – this wizard, Webling, an AI assistant with your own files, the REST API and the invoices of
> the system used before – are compared in the section [Data migration and import](import.md). This page
> is the reference of the import of people: the wizard, the fields and how families are recognised.

## Import wizard

*People → Import people*:

1. **Source**: a CSV or Excel file whose first row contains column names (its source is always `datei`: importing a file again updates the people of its `source_id` column); or
   Webling with its address and an API key with read permission (not stored; spaces and line breaks copied with it at its beginning or end are removed). Files are deleted right after reading; the rows are kept in the cache for at most one hour while you work in the wizard.
2. **Assign the fields**: for each Kasmin field choose the column. Columns named like the fields (or Webling's
   standard fields) are assigned automatically.
3. **Dry run**, check errors and family suggestions, then **Import**.

### Long imports work in blocks

A web hoster stops a request after 30 seconds, and an import needs about 50 ms per row – 2,000 people take up to two
minutes. Therefore an import works in **blocks of 25 rows**, each in one transaction, for about 20
seconds per request (two thirds of the time limit of your server), and then goes on:

```
Import 2,000 rows ─▶ request 1: rows    1–425  (20 s)  "425 of 2,000 rows imported"
                     request 2: rows  426–850  (20 s)   the page asks for the next block by itself
                     …
                     request 5: rows 1701–2000 (11 s)  ─▶ "Import 12: 2,000 new, 0 updated, 0 skipped"
```

- **Keep the page open** and the import is done quickly (2,000 people: about 2 minutes). The page shows how far it is.
- **Closed the page?** The cron job goes on with it – as long as the budget of a call lasts (shared with the other
  tasks of the call, see [Hosting](../installation/cron.md#one-call-one-time-budget-for-all-tasks)):
  with a cron job every 5 minutes about 20 minutes for the rest of 2,000 people, every minute about 4. *Import → Imports* shows *Running* and
  "1,250 of 2,000 rows imported".
- **The rows wait encrypted** in the import while it runs (the encryption of confidential data) and are deleted with the
  last block.
- **Roll back** works also while an import runs, and for an import that stopped with an error (*Failed*, the error is
  shown in the list): what it imported is removed, the rest is not imported any more.
- **Roll back after a long import overwrites changes made between the blocks.** The
  rollback refuses when a person was changed *after the import* – it compares with the end of the import, not with each
  block. If somebody changes a person that the import created or updated while later blocks still run (the cron job imports
  for 20 minutes with the page closed), a rollback afterwards restores what the person had before the import, and that change
  is lost without a question. Example: the import updates Kim's phone number in block 3 at 10:02; at 10:05 a colleague corrects
  Kim's address; the import ends at 10:20; a rollback at 10:30 brings back the old phone number **and** the old address. So:
  roll back soon, or wait with changes until the import is done (*Import → Imports* shows *Running*).
- **One import at a time**: while an import of people runs, the import page shows
  **"An import is running (block 2 of 80)"** with its progress instead of the form, and asks again every 5 seconds; the form
  comes back when it is done. REST and MCP refuse a second `POST /imports/people` (`import_people`) with **409** and
  `"error": "import_running"`, the number of the running import and how far it is (`block`, `blocks`, `done`, `rows`); the
  command line refuses as well. Two imports would change the same people block by block in turns. `POST /people` (one person)
  is not an import of many and still works.
- **A deadlock of the database is tried again**: when MariaDB/MySQL stops a block because
  another request locked the same rows at that moment (*deadlock*, or *lock wait timeout*), the block is rolled back and started
  again – up to **three times**, after 0.2, 0.4 and 0.6 seconds. Only a fourth failure ends the import as *Failed*. Other errors
  of the database end it at once, as before.
- **Every block runs with the rights of who started the import** – the person on the import page, or the token of REST and
  MCP – also the blocks the cron job imports. A custom field you may not change stays refused in every row. If that person
  may not change people any more (or the token is revoked or expired), the import stops as *Failed*.
- **A block that the server stops three times** (time or memory limit of the hoster, the block is never finished) ends the
  import as *Failed*, so that its rows do not wait for ever. An error of the database is shown with its code only
  (`Database error (SQLSTATE …)`), never with the values of the row.
- While the cron job works on a block, the open page waits a few seconds before it asks again.
- The REST API and MCP work the same way: `202` with `"status": "running"`, then `POST /imports/{number}/continue`
  (`continue_import`) – see [API](../api/rest.md).

## Fields

| Field | Meaning |
|---|---|
| `source_id` | id in the source system (needed for repeated imports) |
| `first_name`, `last_name` | required |
| `birth_date` | `YYYY-MM-DD` or `DD.MM.YYYY` |
| `gender` | |
| `email`, `mobile` | the one e-mail address and mobile number of the person (adults; the address is their login address, unless another person already logs in with it – see [Login](../administration/login.md#who-may-log-in)). A different value replaces the stored one, except a **confirmed** address (only the person changes it) – the row says so |
| `street`, `postal_code`, `city`, `country` | address of the person; in a child's row also of its new legal guardian without an address. `country` is a valid ISO 3166-1 code (`AT`, `de` …); anything else is an error of the row |
| `guardian1_first_name`, `guardian1_last_name`, `guardian1_email`, `guardian1_mobile` | the legal guardian (makes the row a child; the guardian gets an own record, its e-mail address as login address – unless another person already logs in with it – and pays for the child) |
| `guardian1_name` | alternatively the full name in one field ("First Last") |
| `guardian2_…` | a second legal guardian, same fields: it becomes an **emergency contact of the child** (name, relation "legal guardian", phone, e-mail address; first name and phone are needed, as for every emergency contact – otherwise the row says *guardian2 is no emergency contact … – left out*), not a person with access – every child has exactly one legal guardian ([Children and their legal guardian](families.md)) |
| `family` | optional family key: in rows with the same key, legal guardians without e-mail address are recognised by their name as the same person |
| `groups` | group names, comma-separated (created if missing); only groups kept by hand – a group with rules is refused ([below](#groups-with-rules-in-the-column-groups)) |
| `membership_type`, `membership_start`, `membership_end` | membership (the name of the membership type as in *People → Membership types*, e.g. `Associate member`). `membership_start` and `membership_end` are the days of joining and leaving; a row with them but without `membership_type` becomes a membership of the first type of the list (with the standard content: *Regular member*). Columns called e.g. *Date of joining*, *Member since* or *Eintrittsdatum* are assigned by themselves, also from Webling. A type the person already has or had is not imported again; a running membership of another type ends the day before `membership_start` (a [change of the type](memberships.md#a-change-of-the-type), undone by a rollback); an overlap that cannot be resolved so is a message of the row – a person has one membership on any day |
| `participations` | past participations: `Event title:role:status;…` with the name of the role, e.g. `Holiday camp 2026:Child:attended` (the event and its role must exist) |
| `field:<field>` | a [custom field](person-fields.md), by its internal key, id or name: `field:member_number`, `field:First aid until` |
| `postal_mail` | only with [letters by post](../communication/letters.md): letters instead of mails: `yes`/`no` (also `ja`/`nein`, `1`/`0`). Empty: a new person without e-mail address and without legal guardians gets *by post*, an existing one keeps what it has |

The import follows the rules of the admin interface: a person that has another legal guardian already gets no second one
(change it on the person page), nor does a person of 18 or older; the row is imported and the
result names them. While *Use children and legal guardians* is off, rows with legal guardian columns are refused with a
message. Imported e-mail addresses count as *not confirmed yet* until the person logs in with one of them for the first time
([Login](../administration/login.md#confirmed-addresses)); no extra confirmation mail is needed. A person who already has a confirmed login
address can log in with a further imported one only after confirming it in the portal.

<a id="groups-with-rules-in-the-column-groups"></a>
**Groups with rules in the column `groups`.** The members of a group *by rules* and of a group of the
*participants of an event* are calculated by Kasmin ([Groups](groups.md#when-groups-with-rules-are-recalculated)); the import
cannot put anybody into them. A row that names such a group is **refused** – in the preview and in the import – with a message
for that row; the other rows are imported. Take the group out of the cell, or make it a group by hand first. Example (*Juniors* is
a group by rules, *Kitchen team* by hand):

```text
 row 1  Ivo;Lake;Kitchen team, Juniors → refused: group "Juniors" is a group with rules (by rules): its members are
                                          calculated, the import cannot add anybody – remove it from groups
 row 2  Kai;Lake;Kitchen team, Choir   → imported, in "Kitchen team" and the new group "Choir"
```

**From Webling: only the group is skipped.** With Webling as the source the column `groups` holds the groups
of the member in Webling – it cannot be taken out of a cell, and refusing the whole row would leave the person out of every
import. So for Webling Kasmin **skips only this group**, writes a **note in the row** (in the preview and in the result of the
import) and imports or updates the person all the same, with its other groups. A file, the REST API and MCP stay with the rule
above (the row is refused): there the column can be corrected. What counts is the choice *Webling* in step 1 of the wizard.

```text
 Webling member 201  Ivo Lake, groups "Kitchen team, Juniors"
   → imported (or updated over the Webling number), in "Kitchen team";
     note: Webling group "Juniors" skipped: in Kasmin it is a group with rules (by rules), its members are calculated –
           the person is imported without it
```

Whether Ivo belongs to *Juniors* afterwards is up to the rules of the group – e.g. *age under 14* takes him in at the next
recalculation if they apply. Rename the group in Kasmin (or in Webling) if both should be different groups.

Every cell is trimmed: spaces, line breaks and invisible characters at its beginning and end (e.g. a no-break space or the
byte order mark of a spreadsheet) are removed, text inside it stays ([Data protection → Spaces at the beginning and end of
input](../administration/privacy.md#spaces-at-the-beginning-and-end-of-input)). The bank import does the same with the name and the purpose of
each line; a statement imported before still counts its lines as already imported.

### Custom fields

Step 2 of the wizard has a section *Custom fields* with the fields the user may change; a column named like a field is
assigned by itself. Values are checked like on the person page – dates also as `31.12.2027`, choices by their label
(upper and lower case do not matter; see below). An **empty cell leaves the value** the person has; a value is never emptied
by an import. An **automatic number** from the file is taken as it is, and the person gets no new number for that field
(the counter skips numbers that are taken). The values of a row are all set or none: a number that another person has
already is reported for the row, and the other fields of that row stay as they were.

```
  first_name;last_name;source_id;Member number;First aid until;Rank
  Ann;Ash;17;M-0500;01.03.2001;corporal      → M-0500, 2001-03-01, Corporal
  Ben;Ash;18;;;                               → gets the next free number (with "to every new person")
```

**Choices** stand in the file as the export of the list of people writes them. So an exported list can be imported again:

| Cell | Meaning |
|---|---|
| `Corporal` | the choice with this label |
| `Yes, namely: nuts` | a choice with a text field, and its text |
| `Kitchen; Tents` or `Kitchen, Tents` | several, when the field allows several |

In a table a number is never the id of a choice but always its label (e.g. the shoe size `42`). A cell that fits no choice is reported
for its row. A choice that is no longer offered is imported only for people who have it already.

The rollback of the import restores the values the people had before. Without the right for a field (e.g. *Health data* for
the board) its column is not offered; in the API the row is an error. Webling: assign the Webling fields to the custom
fields in step 2.

## Recognising families

Rows of one family share their legal guardian. Rows are joined into one family when they share an **e-mail address** or a **phone number** – confidence *high*. Rows
that only share the **names of the legal guardians** (with the same last name) or the **address** are shown as
suggestions with confidence *medium* and are not merged automatically; add a `family` column to merge them. Why: two
families can have a legal guardian of the same name (e.g. *Anna Huber*); merged, a child would be linked with a stranger. Nothing of this is stored as a family.

A legal guardian **without an e-mail address** is the same person only within one family – the rows of the same `family`
key, or of a family found by e-mail or phone. Otherwise each row gets its own person; two people of the same name then
appear under *People → Duplicate entries* and can be merged there if they are the same person.

**Legal guardians in another order**: rows of one family often name the two legal guardians in
another order – row 1 *Alex, Sam*, row 2 *Sam, Alex*. An e-mail address or phone of a legal guardian joins the rows whichever
column it is in, and the legal guardian chosen for the family first comes first in the later rows too: both children get Alex
(one family, sibling discount), and Sam becomes the emergency contact of both. Without a family, or in another family, the order
of the row counts.

## Webling

The wizard reads members and their member groups directly through the Webling API (source *Webling* in step 1, an API key with
read permission only, not stored). The groups become Kasmin groups; importing again updates over the Webling member id; nothing
is written back to Webling. Everything about it – the key, the fields, the groups, repeated imports, the command line and the
limits – is in [Taking over from Webling](webling.md).

For files of your own that do not fit the wizard (several tables, values to translate) see
[Import with an AI assistant](../api/ai-assistants.md).

## Invoices from the system used before

<a id="invoice-archive"></a>

*Finance → Invoices → Archive* keeps old invoices to look them up. They are **read-only**: nothing is sent, reminded or booked for them.

**Import invoices** (treasurers and administrators) takes

- a **table** (CSV or XLSX) with one invoice per row. Columns (English or German names): `number`, `date`, `name`, `e-mail`, `amount`,
  `status` (`paid`, `open`, `cancelled`), `paid` (date), `note`. Amounts such as `1.250,50 €` or `1250.50` are understood, dates as
  `03.03.2025` or `2025-03-03`. If the e-mail address belongs to a person in Kasmin, the invoice is linked to that person.
- optionally a **ZIP with the PDFs**, named like the invoice numbers (`R142.pdf`, `2025-0142.pdf`; case, spaces and signs do not matter).

The result names what was imported and what did not fit (rows without a number, PDFs without an invoice). An import can be repeated:
rows whose number exists are updated, nothing is doubled.

After the import **the own numbering continues after the highest imported number** – with `R142` as the last old invoice, the next
invoice of Kasmin gets 143. The number never goes back, and with a number range per year nothing is changed.

## Data migration and import

Moving to Kasmin from a spreadsheet, from Webling or from another association software means taking over people, legal
guardians, groups, memberships and – where you want them – old invoices. This section bundles every way to do it. Choose the
way that fits your source; all of them end in the same import of Kasmin, with a dry run first and a rollback afterwards.

| Way | Source | Where in Kasmin | Who | Details |
|---|---|---|---|---|
| **Import wizard** | a CSV or Excel file (XLSX) with one person per row | *People → Import people* | whoever may edit people (*People: edit*) | [Import wizard](#import-wizard), [fields](#fields) |
| **Webling** | members and member groups of a Webling account, read through its API | *People → Import people*, source *Webling* | the same | [Taking over from Webling](webling.md) |
| **Invoices from the system used before** | a table of invoices, optionally a ZIP with their PDFs | *Finance → Invoices → Archive → Import invoices* | treasurers and administrators | [Invoices from the system used before](#invoices-from-the-system-used-before) |
| **AI assistant with local files** | your files (CSV, Excel, several tables, exports of other programs) that an AI assistant reads and maps | MCP (`import_preview`, `import_people` …) | a token with `import:write` | [Import with an AI assistant](../api/ai-assistants.md) |
| **REST API** | your own script or another program | `POST /api/v1/imports/people/preview`, `POST /api/v1/imports/people` | a token with `import:write` | [REST API → Import](../api/rest.md#import-settings-and-audit-log) |

Every way works **in the web interface** or through the API. Health data (allergies, medication …) are not imported by any of these ways – the legal guardians enter
them in the portal.

### Which way fits

```text
Where are your data now?
   │
   ├── in Webling ─────────────────────────────────────► Webling (wizard, source "Webling")
   │                                                       – no file, nothing to export, repeatable
   │
   ├── in ONE table, one person per row,
   │   column names in the first row ─────────────────► Import wizard (CSV/Excel)
   │
   ├── in several tables, in another layout,
   │   with values to translate (e.g. "w"/"m", "Jan 3rd") ► AI assistant with the files (MCP)
   │                                                       – maps, cleans, explains; imports only after your OK
   │
   ├── in another program with an interface ──────────► REST API (a script) or an AI assistant
   │
   └── old invoices (to look them up) ────────────────► Invoice archive → Import invoices
```

An example: a camp association keeps its members in Webling and the registrations of the last years in an Excel file
with one sheet per year. It takes over the members with the **Webling** import (source `webling`), then lets an **AI
assistant** read the Excel file and import the past participations of the same people (the events of those years are created
first; rows with the Webling number as `source_id` and the source `webling` update the people instead of adding them again),
and finally imports the invoices of the last two years into the **invoice archive**.

### What every import of people has in common

- **Dry run first.** The wizard, `import_preview` (MCP) and `POST /imports/people/preview` show per row whether it would be
  created, updated or refused, with the reason, and suggest families – nothing is changed yet.
- **Repeatable.** Every row keeps its source (e.g. `webling`, `old-list`) and its id in the source (`source_id`). The same
  export imported again updates the people instead of doubling them, so the old system can run alongside until the switch
  (e.g. one import a week).
- **Rollback.** Every import is a batch that can be rolled back (*People → Imports → Roll back*, MCP `rollback_import`) as
  long as nothing was changed afterwards – it restores the values the people had before.
- **Long imports in blocks.** 25 rows per block, about 20 seconds per request; the page, `continue_import` or the cron job go
  on ([Long imports](#long-imports-work-in-blocks)). One import of people at a time.
- **The rules of the admin interface apply:** one legal guardian per child, the rights for custom fields, the groups with
  rules (refused in a file, skipped with a note from Webling), the trimming of every cell.

### A switch step by step

```text
1. prepare      export or connect the source; decide which fields you need (data minimisation)
2. dry run      wizard / import_preview: fix errors and duplicates in the source, add family keys
3. import       one batch; check a few families in Kasmin (legal guardian, emergency contacts, address)
4. parallel     re-import weekly with the same source – updates, no duplicates
5. switch day   last import, then enter new data only in Kasmin; import old invoices into the archive
6. clean up     revoke the token of an AI assistant, delete export files
```

With 300 members and 2 imports before the switch this is typically: a first dry run with 20 errors (dates in another format,
two rows per family), fixed in the source within an hour; the import of 300 rows in about 15 seconds; the weekly repetition
updates the 5 to 10 people that changed.

### Limits

- **People only, in one direction.** The imports take people, legal guardians, groups, memberships and past participations
  over into Kasmin; nothing is written back to the source, and there is no synchronisation that runs by itself.
- **No health data** through any import (on purpose: they are confidential and need the confirmation of the legal
  guardians).
- **Old invoices are read-only** in the invoice archive: no reminders, no bookings. Open amounts you still want to collect
  are new invoices of Kasmin.
- **No value translation table** in the wizard: values are taken as they are (e.g. the gender `w`). Translate them in the source
  before, or let an AI assistant do it ([Import with an AI assistant](../api/ai-assistants.md)).
