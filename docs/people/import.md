# Importing

## What is it for?

With the import you take over people from a table or from Webling into Kasmin: with address, legal guardian, groups, memberships and
earlier participation. In a **dry run** you see beforehand what would happen, and afterwards you can **roll the import back**. Health data is never
imported; the legal guardians enter it in the portal.

## When do I use it, when something else?

| Your data is … | Use … |
|---|---|
| a table (CSV or Excel), one person per row | the import wizard (this page) |
| in Webling | the wizard with the source *Webling*: [Moving from Webling](webling.md) |
| several tables or built differently | an AI assistant: [AI assistants](../api/ai-assistants.md) |
| in a program with an interface | the [REST API](../api/rest.md) |
| old invoices to look things up | [Invoices from the system used before](#invoices-from-the-system-used-before) |

Every import can be **repeated**: every row keeps its `source_id`. The same export imported again updates the people and duplicates nobody; the
old system can keep running until you switch over.

## Example

Musikverein Musterdorf keeps 60 members in an Excel table. The secretary saves it as `members.xlsx` (columns `source_id`, `first_name`, `last_name`,
`birth_date`, `email`, `membership_type`, `membership_start`), runs a dry run (3 errors: dates in the wrong format, fixed in the table within a minute)
and imports 60 new people. In autumn she imports the same file again: Kasmin updates the 5 people who changed.

## How it works

### <a id="import-wizard"></a>Import with the wizard

1. *People → Maintenance → Import people*. For *Source* choose **CSV or Excel file**. The first row holds the column names. Kasmin deletes the file right after reading it.
2. **Read source**. Under *Assign the fields* choose the column for every Kasmin field; Kasmin assigns columns with the same name itself. Leave empty
   what you do not import.
3. **Dry run**: every row says *new*, *update* or *error* with the reason, plus the suggestions for families. Rows with errors are skipped.
4. **Import** and confirm.
5. To undo: *People → Maintenance → Imports*, **Roll back** at the import. That works as long as the people have not been changed afterwards.

A long import works in blocks so that no hosting breaks it off. Keep the page open and it finishes quickly (about 2,000 people in two
minutes). If you close it, the cron job carries on; the list of imports shows the progress. Only one import of people runs at a time.
Rolling back after a long import also overwrites changes somebody made in between: roll back soon.

### <a id="fields"></a>The columns

| Column | Meaning |
|---|---|
| `source_id` | ID in the source system, needed for repeated imports |
| `first_name`, `last_name` | required |
| `birth_date`, `gender` | date as `2015-03-04` or `04.03.2015`; gender `female`, `male`, `diverse`, `unspecified` (also `f`, `w`, `m`, `d`) |
| `email`, `mobile` | the one address and number of the person. The import does not replace a **confirmed** address ([People](people.md#contact-data-and-country)). A number with letters (*0664 123, evenings*) is kept as it is and named in the row, so that you can correct it; a clean number the person has already stays |
| `street`, `postal_code`, `city`, `country` | `country` as a code like `AT` or `de` |
| `guardian1_first_name`, `guardian1_last_name`, `guardian1_email`, `guardian1_mobile` (or `guardian1_name`) | the legal guardian; the row becomes a child |
| `guardian2_…` | a second person: becomes an **emergency contact of the child** (first name and phone are needed) |
| `family` | key that joins the rows of a family |
| `groups` | names of groups separated by commas; missing ones are created |
| `membership_type`, `membership_start`, `membership_end` | name of the membership type and joining/leaving. Without a type Kasmin takes the first of the list. Imported again, the days correct the membership |
| `memberships` | a history: `Type:first day:last day;…`, e.g. `Regular member:2015-01-01:2018-12-31;Regular member:2021-01-01:` |
| `fee_paid_until` | the last year whose membership fee is paid in the system used before, e.g. `2026` (1900 to next year), for the latest membership of the person. The fee runs leave this year and every earlier one out ([Memberships](memberships.md#fee-paid-until)). Empty leaves the value as it is |
| `participations` | earlier participation: `Title:Role:Status;…`, e.g. `Ferienlager 2026:Kind:attended` (event and role must exist; if several events have the title, the id of the event instead) |
| `postal_mail` | only with [letters](../communication/letters.md): `yes` or `no` |
| `notes` | notes of the administration |
| `field:<field>` | a custom field, e.g. `field:member_number` |

The rules of the administration apply: a person with a legal guardian gets no second one, and whoever is 18 gets none. Without *Use children and legal guardians*
Kasmin refuses rows with such columns. Imported e-mail addresses count as *not yet confirmed* until the person logs in with them. Cells are stripped of spaces at the edges.
Some hints on rows appear in English.

### <a id="custom-fields"></a>Importing custom fields

The wizard has a section *Custom fields* with the fields you may change. Values are checked as on the page of the person, a date also as `31.12.2027`; write a choice
with its label (several separated by semicolon). An **empty cell leaves the value** of the person; an import never empties. An **automatic number** from the file is taken over, and the person
gets no new one. The values of a row are all set or none.

### Recognise families

Rows with the same **e-mail address** or **phone number** of a legal guardian are joined into a family by Kasmin (confidence *high*). The same names or the same address
are only suggestions in the dry run (*medium*): add a column `family` to join them. A legal guardian without e-mail address is the same person within the same `family` (also in a later file of the same source) or with the same mobile number.
If two entries of one person still arise, you find them under *Duplicate entries* ([People](people.md)).

### <a id="groups-with-rules-in-the-column-groups"></a>Groups by rules in the column `groups`

The import puts nobody into a group by rules or a group of an event; Kasmin calculates them ([Groups](groups.md)). A file naming such a group is **rejected** in that row; remove
the group from the cell. In an import from Webling only this group is **skipped** and the person is imported anyway, with a hint in the row.

### Invoices from the system used before

<a id="invoice-archive"></a>

*Finance → Invoices → Archive → Import invoices* takes a table (CSV or XLSX) with one invoice per row (number, date, name, e-mail, amount, status, paid, note) and
on request a ZIP with the PDFs named like the invoice numbers (`R142.pdf`). The invoices are then **read-only**: nothing is reminded, sent or booked. An import can be repeated;
existing numbers are updated. The next invoice from Kasmin gets the number after the highest imported one.

Invoices that are **still open** in the system used before do not belong into the archive: take them over after the import of the
people with *Take over open invoice* ([Invoices](../money/invoices.md#taking-over-open-invoices)), over REST or with an AI
assistant. They keep their old number and are paid, reminded and dunned like Kasmin's own invoices. So the import of the archive
skips rows with the status *open* or *unpaid* (or *paid* `no`) and rows whose number an invoice of Kasmin has already, and names
them with the reason. An open invoice that is in the archive already is replaced by the takeover (its PDF stays).

## Typical mistakes

- **"birth_date is not a date".** The date has another format; change it in the table to `DD.MM.YYYY`.
- **Values like `yes` or `Mrs` stay as they are.** The wizard translates only the gender (`w`, `m`, `d`). Change other values in the source first, or use an AI assistant.
- **Every row says "update".** The `source_id` matches an earlier import; that is intended.
- **Rolling back is not possible.** A person was changed after the import.
- **Two people with the name of a legal guardian.** Without e-mail address, mobile number or `family` Kasmin does not see them as the same; merge them. The same file imported again finds the legal guardian of the child.

## Related topics

- [Moving from Webling](webling.md)
- [People](people.md)
- [Children and legal guardians](families.md)
- [Custom fields](person-fields.md)
- [AI assistants](../api/ai-assistants.md)
