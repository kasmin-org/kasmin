# Taking over from Webling

Kasmin reads the members of a Webling account and their member groups directly through the Webling API – no export, no
file. The import is the same as for a file ([Import wizard](../admin/import.md#import-wizard)): dry run, family
suggestions, repeatable, rollback. Other ways: [Data migration and import](overview.md).

```text
Webling (your account)                         Kasmin
───────────────────────                        ──────────────────────────────────────────────
members  ──── API key (read only) ───────────► wizard: assign fields ─► dry run ─► import
member groups                                   source "webling", source_id = Webling member id
        ▲                                                     │
        └──────────── nothing is ever written back ───────────┘
```

## Step by step in the wizard

1. **API key in Webling**: in Webling create an API key with **read permission only** (*Administration → API* in Webling).
   Kasmin needs nothing else, and a key that can only read cannot change your Webling data, even if it leaks. Kasmin does
   **not store** the key: it is used for this one reading and is gone afterwards (spaces and line breaks copied with it are
   removed, since 0.62).
2. *People → Import people*, source **Webling**: the address of your account (`https://<your-organisation>.webling.eu`) and the
   key. *Read* loads the members and their groups and keeps them for at most one hour while you work in the wizard.
3. **Assign the fields**: Webling's standard fields (*Vorname*, *Name*, *Geburtstag*, *Geschlecht*, *E-Mail*, *Mobile*,
   *Strasse*, *PLZ*, *Ort*) are assigned by themselves; fields your organisation added in Webling (e.g. *Erziehungsberechtigte 1*,
   *Mitgliedsnummer*) you assign by hand – to the import fields or to [custom fields](../admin/import.md#custom-fields).
4. **Dry run**: per member *create*, *update* or *error*, plus the family suggestions; then **Import**.

**Values** are taken as Webling has them – a gender `w` stays `w`, a date in another format is refused with a message.
There is no table to translate values in the wizard: change them in Webling, or take the way of an
[AI assistant](with-ai.md), which can translate them.

## Groups

The member groups of Webling become **groups by hand** in Kasmin, with the same names; a group that does not exist yet is
created. A member in three Webling groups is in the three groups in Kasmin.

**A Webling group with the name of a group with rules** (a group *by rules* or of the *participants of an event* in Kasmin) is
**skipped** for that member, with a note in the row, and the member is imported or updated all the same (93B, since 0.65) –
the column of the groups cannot be left out of a Webling import. Example: Webling group *Juniors*, in Kasmin *Juniors* is a
group by rules (*age under 14*):

```text
 member 201  Ivo Lake, groups "Kitchen team, Juniors"
   → imported, in "Kitchen team"; note: Webling group "Juniors" skipped: in Kasmin it is a group with rules (by rules),
     its members are calculated – the person is imported without it
```

Whether Ivo is in *Juniors* then depends on the rules of the group. A file or the REST API refuse such a row instead
([Groups with rules in the column groups](../admin/import.md#groups-with-rules-in-the-column-groups)).

## Importing again updates

Every member keeps its Webling member id as `source_id`, with the source `webling`. Importing again – the next week, the day
before the switch – **updates** the people that changed in Webling and adds the new ones; nobody is doubled. A person deleted
in Webling stays in Kasmin (an import never deletes). Example: 300 members imported in March; in April 4 new members and 6
changed addresses → the dry run says *create 4, update 296* (also unchanged people count as *update*), and the import changes
the 6 addresses.

An AI assistant or a script can add to the same people later: rows with the source `webling` and the Webling member id as
`source_id` update them (e.g. with the past participations from an Excel file, see [AI assistant](with-ai.md)).

## Only one direction, only by hand

- **Webling → Kasmin only.** Kasmin never writes to Webling. Changes made in Kasmin after the import stay in Kasmin; a later
  import from Webling overwrites the fields it brings (a name corrected only in Kasmin comes back from Webling) – during the
  parallel phase correct data in Webling.
- **Only started by hand.** There is no automatic synchronisation: every import is started by a person in the wizard (or on
  the command line). That keeps the dry run in front of every change.

## Command line

Only for whoever has shell access – the wizard does the same:

```sh
KASMIN_WEBLING_KEY=… php artisan kasmin:import:people --webling=https://example.webling.eu [--mapping=fields.json] [--import]
```

Without `--import` the command only shows the dry run. `fields.json` assigns Kasmin fields to Webling fields, e.g.
`{"first_name": "Vorname", "last_name": "Name", "guardian1_name": "Erziehungsberechtigte/r 1", "field:member_number": "Mitgliedsnummer"}`.

## Limits

- Members and member groups only: no documents, no invoices or payments of Webling (for old invoices see
  [Invoices from the system used before](../admin/import.md#invoices-from-the-system-used-before)), no accounting.
- At most 5,000 members per reading.
- No value translation in the wizard (above).
- Health and safety data are not imported.
