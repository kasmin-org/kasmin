# Data migration and import

Moving to Kasmin from a spreadsheet, from Webling or from another association software means taking over people, legal
guardians, groups, memberships and – where you want them – old invoices. This section bundles every way to do it. Choose the
way that fits your source; all of them end in the same import of Kasmin, with a dry run first and a rollback afterwards.

| Way | Source | Where in Kasmin | Who | Details |
|---|---|---|---|---|
| **Import wizard** | a CSV or Excel file (XLSX) with one person per row | *People → Import people* | whoever may edit people (*People: edit*) | [Import wizard](../admin/import.md#import-wizard), [fields](../admin/import.md#fields) |
| **Webling** | members and member groups of a Webling account, read through its API | *People → Import people*, source *Webling* | the same | [Taking over from Webling](webling.md) |
| **Invoices from the system used before** | a table of invoices, optionally a ZIP with their PDFs | *Accounting → Invoices → Archive → Import invoices* | treasurers and administrators | [Invoices from the system used before](../admin/import.md#invoices-from-the-system-used-before) |
| **AI assistant with local files** | your files (CSV, Excel, several tables, exports of other programs) that an AI assistant reads and maps | MCP (`import_preview`, `import_people` …) | a token with `import:write` | [Import with an AI assistant](with-ai.md) |
| **REST API** | your own script or another program | `POST /api/v1/imports/people/preview`, `POST /api/v1/imports/people` | a token with `import:write` | [REST API → Import](../admin/api.md#import-settings-and-audit-log) |
| **Command line** (optional, only with shell access) | a file or Webling | `php artisan kasmin:import:people` | whoever has the server | [Webling → Command line](webling.md#command-line) |

Every way works **in the web interface** or through the API; the command line is only an alternative for whoever has a
shell. Health and safety data (allergies, medication …) are not imported by any of these ways – the legal guardians enter
them in the portal.

## Which way fits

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

An example: a camp association keeps its members in Webling and the camp registrations of the last years in an Excel file
with one sheet per year. It takes over the members with the **Webling** import (source `webling`), then lets an **AI
assistant** read the Excel file and import the past participations of the same people (the events of those years are created
first; rows with the Webling number as `source_id` and the source `webling` update the people instead of adding them again),
and finally imports the invoices of the last two years into the **invoice archive**.

## What every import of people has in common

- **Dry run first.** The wizard, `import_preview` (MCP) and `POST /imports/people/preview` show per row whether it would be
  created, updated or refused, with the reason, and suggest families – nothing is changed yet.
- **Repeatable.** Every row keeps its source (e.g. `webling`, `old-list`) and its id in the source (`source_id`). The same
  export imported again updates the people instead of doubling them, so the old system can run alongside until the switch
  (e.g. one import a week).
- **Rollback.** Every import is a batch that can be rolled back (*People → Imports → Roll back*, MCP `rollback_import`) as
  long as nothing was changed afterwards – it restores the values the people had before.
- **Long imports in blocks.** 25 rows per block, about 20 seconds per request; the page, `continue_import` or the cron job go
  on ([Long imports](../admin/import.md#long-imports-work-in-blocks-since-045)). One import of people at a time.
- **The rules of the admin interface apply:** one legal guardian per child, the rights for custom fields, the groups with
  rules (refused in a file, skipped with a note from Webling), the trimming of every cell.

## A switch step by step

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

## Limits

- **People only, in one direction.** The imports take people, legal guardians, groups, memberships and past participations
  over into Kasmin; nothing is written back to the source, and there is no synchronisation that runs by itself.
- **No health and safety data** through any import (on purpose: they are confidential and need the confirmation of the legal
  guardians).
- **Old invoices are read-only** in the invoice archive: no reminders, no bookings. Open amounts you still want to collect
  are new invoices of Kasmin.
- **No value translation table** in the wizard: values are taken as they are (e.g. the gender `w`). Translate them in the source
  before, or let an AI assistant do it ([Import with an AI assistant](with-ai.md)).
