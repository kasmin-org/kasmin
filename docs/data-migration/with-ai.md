# Import with an AI assistant

Moving from another program (a spreadsheet, Webling, another association software) is mostly mapping work: which column is
which field, who is the legal guardian of whom, which rows are duplicates, which values have to be translated. An AI
assistant connected to Kasmin via **MCP** (or a script using the REST API) can do most of it: read your files, map them, run
dry runs, explain the result to you – and import only after you agreed. Kasmin itself decides nothing differently for an AI
assistant: the same import, the same checks, the same rollback as in the [import wizard](../admin/import.md) (see
[Data migration and import](overview.md) for all ways).

## Respect your privacy policy first

A migration passes personal data to the AI service. Before you start, check:

- [ ] **Legal basis and privacy policy**: does your privacy policy allow processing member data with this AI
      service (provider, country, purpose)? If not, update it first or do the migration without AI.
- [ ] **Data processing agreement** with the AI provider (in the EU: Art. 28 GDPR), and the provider does not use
      your data for training.
- [ ] **Data minimisation**: export only the fields you migrate; leave out what Kasmin does not need.
- [ ] **Health and safety data** (allergies, medication …) are **not** passed to the AI unless your organisation
      explicitly decided so. Import them separately (e.g. let the legal guardians enter them in the portal).
- [ ] **Setting** *AI processing allowed* in Kasmin: "Non-confidential data" for a normal migration.
- [ ] **Token** for the assistant: MCP switched on, only `people:read`, `events:read`, `import:write` (plus what you
      really need), a short expiry; revoke it after the migration.
- [ ] Delete the export files and the AI conversation when you are done, as far as your provider allows.

## What you need

1. **An API token for the assistant.** How to create one, the scopes and the switch *May be used by AI assistants (MCP)*:
   [REST API, MCP and webhooks → API tokens](../admin/api.md#api-tokens). For an import of people tick `import:write`,
   `people:read` and `events:read` (to check names, groups and events), switch on *May be used by AI assistants* and choose
   an expiry of a few days. Not needed: health data, `people:write`, anything about money.
2. **The setting** *Global settings → AI assistants → AI processing allowed*: "Non-confidential data" (with "None" every
   token for AI assistants is refused).
3. **An AI assistant that speaks MCP and can read your files** – a desktop app that may open files on your computer, or a
   chat in which you attach the files. Add Kasmin as a remote MCP server: address `https://your-kasmin.example/mcp`, header
   `Authorization: Bearer kas_…` (the token of step 1). Where exactly that is entered depends on the assistant; MCP itself is
   described in [MCP for AI assistants](../admin/api.md#mcp-for-ai-assistants).
4. **Your files**: CSV or Excel (XLSX), also several tables or sheets. An assistant that cannot read Excel gets each sheet
   saved as CSV (UTF-8).

## Step by step: local files and Excel tables

```text
your files ──► AI assistant ──(MCP: import_preview)──► Kasmin: dry run, nothing changed
                  │   ▲                                       │
                  │   └──────── errors, families ◄────────────┘
                  ▼
            mapping table + list of problems ──► you check and decide
                  │
                  ▼  "import"
            (MCP: import_people) ──► Kasmin: batch 17, created 287, updated 0, refused 3
                  │
                  ▼  if needed: rollback_import 17
```

1. **Prepare the files**: one table per kind (people, past participations). Remove columns Kasmin does not need. Keep a
   column with a stable id of the old system (member number) – it becomes `source_id`, and a later import updates instead of
   doubling.
2. **Connect** the assistant (above) and let it call `whoami`: it shows the scopes of the token – check that only the ones of
   step 1 are there.
3. **Give it the files and the example prompt below.** It reads the columns, maps them to the
   [import fields](../admin/import.md#fields), translates values (dates `03.04.2015` → `2015-04-03`, `w`/`m` →
   `female`/`male`, `Mama: Anna Huber` → `guardian1_first_name` + `guardian1_last_name`) and shows you the mapping as a table.
4. **Dry run**: it calls `import_preview` with a stable source name (e.g. `old-list`) and the rows. Kasmin answers per row
   *create*, *update* or *error* with the reason, and with family suggestions (*high*: the same e-mail address or phone;
   *medium*: only the same names or the same address).
5. **Review together**: let it list the errors and the *medium* family suggestions and propose corrections (a `family` key for
   siblings, a fixed date). Correct the source or let it correct the rows; run the dry run again until it is clean.
6. **Import**: only after your explicit "import" it calls `import_people`. A long import answers *running*; it calls
   `continue_import` until the batch is *imported* (or the cron job finishes it).
7. **Check** a few children in Kasmin: the legal guardian (who pays), the emergency contacts, the address, the groups.
8. If something went wrong: `rollback_import` (or *People → Imports → Roll back*), correct, import again.
9. While both systems run in parallel, repeat steps 4–7 with the **same source name**; rows are updated, not doubled.
10. When you are done: revoke the token (*Administration → API tokens*), delete the conversation and the files as far as your
    provider allows.

## Example prompt

Copy it into the assistant together with the files and adapt the parts in angle brackets:

```text
You help me move our members to Kasmin. Kasmin is connected as MCP server; use only its tools.

Files: <members.xlsx> (sheet "Members"), <camps.csv> (past camps).

1. Call whoami and tell me the scopes of the token. If it has more than import:write, people:read and events:read, stop.
2. Read the files. Map every column to the import fields of Kasmin (first_name, last_name, birth_date, gender, email,
   mobile, street, postal_code, city, guardian1_first_name, guardian1_last_name, guardian1_email, guardian1_mobile,
   guardian2_…, groups, membership_type, membership_start, participations, source_id). Use the column <Member no.> as
   source_id. Show me the mapping as a table: column → field, with three example values. Leave out columns with health
   data (allergies, medication, diet) completely – do not even read their values into the rows.
3. Translate values: dates to YYYY-MM-DD, gender w/m/d to female/male/diverse, "Yes"/"No" to yes/no; split
   full names of legal guardians into first and last name. List every value you could not translate.
4. Call import_preview with source "<old-list>". Show me: the number of rows to create, to update and with errors; every
   error with row, name and reason; every family suggestion with confidence "medium".
5. Propose corrections, but change nothing in Kasmin. Wait for my answer.
6. Only when I write "import": call import_people with the same source and the corrected rows, then continue_import until
   the batch is imported, and tell me the number of the batch and what was created, updated and refused.
Never call rollback_import or any other tool that changes data without asking me first.
```

## Further example prompts

- "Here is our member list as CSV. Map the columns to Kasmin's import fields and show me the mapping as a table.
  Don't import anything yet."
- "Run import_preview with source `old-list`. List all rows with errors and all family suggestions with
  confidence medium, and tell me what you would change."
- "The preview looks good – import it with import_people and tell me the batch number."
- "Roll back batch 12, we used the wrong file."
- "In the sheet *Camps 2024* every row is a child with the camp it attended. Check with list_events that the events exist,
  then build the column participations (`<title>:child:attended`) for the people we imported with source `old-list`."

## Without an AI: the REST API

A script does the same through the REST API with a token without the AI switch (scope `import:write`):

```sh
curl -H "Authorization: Bearer kas_…" -H "Content-Type: application/json" \
  -d '{"source": "old-list", "rows": [{"source_id": "17", "first_name": "Kim", "last_name": "Huber",
       "birth_date": "2015-04-03", "guardian1_first_name": "Anna", "guardian1_last_name": "Huber",
       "guardian1_email": "anna.huber@example.org"}]}' \
  https://your-kasmin.example/api/v1/imports/people/preview
```

`POST /api/v1/imports/people` with the same body imports; at most 5,000 rows per request. Details:
[REST API → Import](../admin/api.md#import-settings-and-audit-log).

## Limits

- **The assistant prepares, Kasmin decides.** Everything an assistant sends goes through the same checks as the wizard: a
  wrong date or a group with rules refuses the row, a token without the right to a custom field cannot fill it. What the
  assistant maps wrongly (a column of the mobile number as `email`) Kasmin cannot know – check the mapping table.
- **At most 5,000 rows per call**; the assistant splits larger files (each call is a batch of its own, each can be rolled back).
- **No health and safety data** through the import (also not with the switch of the token).
- **The files go to the AI provider.** That is the reason for the checklist above; without an agreement use the
  [import wizard](../admin/import.md#import-wizard) – it reads the file in Kasmin only.
- **Answers of an assistant can be wrong.** Kasmin shows the true numbers in *People → Imports*; the audit log records every
  call with the token as actor (`mcp`).
