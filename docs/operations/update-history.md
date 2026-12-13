# Update history

> German version: [docs/de/operations/update-history.md](../de/operations/update-history.md).

Since N7 Kasmin keeps every update of an installation with its report. The short version is in
[Updates](../admin/upgrading.md#update-history).

## One place that writes it

Every way of updating ends in `kasmin:upgrade`, so that command writes the entry – after the migrations, or when it stops:

```text
  automatic update     cron job → files replaced → finish step → kasmin:upgrade   kind: automatic
  update in Kasmin     page or hook of a pipeline → finish step → kasmin:upgrade   kind: self_update
  files by hand        upgrade page after login, or kasmin:upgrade on the shell    kind: manual
```

An entry holds `from_version` (the version the database had; empty when unknown), `to_version`, `kind`, `status` (`done` or
`failed`), `started_at` (the start of an automatic update or of an update in Kasmin), `finished_at` and the lines of the report
in the language of the installation: the name of the backup file (not its path), *Database is at version …*, what the
migrations changed in the data (for example how many values were trimmed, or which people now have the same address), and
what changed in `.env`. Running `kasmin:upgrade` again without a change writes nothing. A failed update is written with the
kind of the error only – an error of the database can quote values; the log has the details. The changes of the versions in
between are not stored: the page reads them from `CHANGELOG.md` of the installed version.

The table `update_history` is never cleaned up; an entry is a few hundred bytes, a weekly update fills a few kilobytes a year.

## Who sees it

The report can name people (see [Anonymising a person](#anonymising-a-person)). The page *Updates* is only for administrators (the role *Administrator*), and so is the history:

- REST `GET /system/updates` (`audit:read`; every token belongs to an administrator), newest first, `limit` 1–500 (100);
- MCP `list_update_history` passes it through.

## Anonymising a person

Since N8 the anonymisation of a person (page, REST, MCP: `Privacy::anonymise()`) also cleans the stored reports: every
mention of the person becomes *Anonymised #&lt;id&gt;*, in every entry, in one go within the anonymisation.

| What is replaced | Example in a report | Becomes |
|---|---|---|
| a name with the number of the person, also an older spelling | `Zoë Quil (#4)` | `Anonymised #4` |
| the current full name, in any capitals | `ZOE QUILL` | `Anonymised #4` |
| each e-mail address of the person, in any capitals, as a whole address | `Zoe.Quill@example.org` | `Anonymised #4` |

What stays, so that no data of others is touched:

- the name of another person, also one with the same name: `Zoe Quill (#9)` stays (a name followed by another number is not
  the person);
- an address only as a whole: `xzoe.quill@example.org` or `zoe.quill@example.org.at` stay;
- an address that another person has in another spelling (the report *e-mail addresses in small letters* lists exactly such
  addresses): it is also the address of the other person; the name of the anonymised person next to it goes;
- `#4` without a name (e.g. *people: #4, #9*) – a number names nobody once the person is anonymised.

The reports name no postal addresses or phone numbers, so there is nothing of those to replace.

## Limits

- Updates before N7 are not in the history; it begins with the update that brings N7 (that update is its first entry).
- When the migration that creates the table fails, that update cannot be written; the next one is.
