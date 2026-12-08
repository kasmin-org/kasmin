# Contact data and country – technical details

Since package N3 every person has **one e-mail address and one mobile number**, and every country of an address is a **valid
ISO 3166-1 code**. This page explains why, the rules behind it, what the update did with older data, and the limits. The short
version for daily work is on the pages [Login](../admin/login.md), [Import](../admin/import.md) and [My data](../portal/my-data.md).

## Why one address and one number

Up to N3 a person could have any number of e-mail addresses and phone numbers, each with purposes (*Login*, *Information*,
*Invoices*, *Emergency*) and a primary one. That came from requirements for special cases: invoices to another address, an own
address for teenagers, several emergency numbers, imports with several addresses. In practice one address and one number cover
almost everybody, and the purposes made every form, list and interface more complicated – and the question "which address does
Kasmin use for this mail?" hard to answer.

The special cases are covered elsewhere:

| Special case | How it works now |
|---|---|
| Invoices to another person | the paying person or the legal guardian ([Families](../admin/families.md)) |
| A child with an own address | the child gets its own e-mail address (portal from the minimum age, or the administration) |
| Further numbers for emergencies | emergency contacts of the person or the child |
| Two legal guardians with one mailbox | one of them keeps it; the other gets an own address or none |

## The rules

```text
 Person ──► e-mail address (0 or 1) ──► login · information · invoices
        └─► mobile number  (0 or 1) ──► lists, safety sheet, emergency
```

- **One person per address.** An address is the login of one person only (people who are anonymised do not count). The person
  form, REST/MCP and the portal refuse the address of another person; public forms and the import store the person without it
  and say so (the import in the row).
- **A confirmed address belongs to the person.** Once confirmed (by a link or the first login), only the person changes it – in
  the portal, with a confirmation link to the new address, which then **replaces** the old one. The administration, REST/MCP and
  the import cannot replace or remove it – nor can the person itself in the form of the administration (a session or a token in
  wrong hands must not move the login without a confirmation). Administrators can while the login of the person is locked
  (mailbox taken over).
- **One address, one spelling.** It is stored and looked up without spaces at its ends, in small letters and in Unicode NFC:
  `Jürgen@Example.org` with a decomposed "ü" (u + diaeresis) is the same address as with the precomposed "ü" and cannot be given
  to a second person.
- **All or nothing.** When the address is refused, the rest of the request is not saved either (name, address … in REST, MCP and
  the forms): a person is never changed by half.
- **Tokens never give an administrative person a new address** (`403`): whoever reads that mailbox would get into the admin
  interface.
- **Links end with their address.** When the address changes or is removed, the links and codes sent to it stop working.
- One place checks all of it: the model `ContactPoint` (and for the forms the same rule as a message at the field,
  `ContactDetails::emailRule`). The database adds a unique index on person and kind, so a second address cannot slip in.

Where the address and the number are used: the login, every mail to the person (also invoices and reminders), letters (a person
without an address gets letters), the lists of an event (participants, contacts, emergency), the safety sheet (the legal guardian
as first emergency contact), the search for duplicates, the data export and the API.

## Merging duplicates

The dialog of the merge offers the e-mail address and the mobile number like the name: when the two records differ, the
administration chooses which one stays. For the e-mail address **nothing is chosen in advance** (for the other fields the first
record, or the one with a value): otherwise a click on "Merge" took the address of the other record whenever the first has none
or the second is kept. Rules:

- Without a choice (e.g. REST without `fields`), the kept person keeps its address. An **address of the duplicate never comes
  along by itself**: a record somebody else made – a sign-up with the name of the person – must not become a way into the kept
  person's login. Chosen in the dialog, it comes along as not confirmed.
- A **confirmed** address of the kept person is never replaced by a merge (the merge is refused with a message).
- The mobile number of the duplicate is taken over when the kept person has none.
- Whatever does not stay is written into the **notes** of the kept person.

Example: Kim (kim@example.org, +43 1 1) and the duplicate Kim (kim.ash@example.org, +43 1 2); the administration chooses
kim.ash@example.org. Result: kim.ash@example.org (not confirmed), +43 1 1; notes: "Not taken over when merging with #42: E-mail:
kim@example.org, Phone: +43 1 2".

## The update from earlier versions

The migration `2028_04_10_000200_one_email_and_one_mobile_per_person` runs once with the update and loses nothing:

1. **E-mail:** the address with the purpose *Login* stays (the confirmed one first, as the login chose it). A person without one
   keeps its primary address, otherwise the first – unless another person keeps that address (then the next one).
2. **Mobile:** the primary number stays, otherwise the first.
3. Every other address and number is written into the new **notes** of the person, with its purposes, and into the audit log
   (`person.contacts_reduced`, with type, value, purposes, primary and confirmed), then removed. A pending change of a removed
   address in the portal now replaces the kept address.
4. The purposes and the primary flag are dropped; a unique index allows one address and one number per person.
5. **New logins:** every address is a login now. A kept address without the purpose *Login* (an address for information, one from
   a merged record, one whose login the administration had taken away) opens the login of its person for the first time. The
   report names these people (the count and the first 20), so that the administration checks them and locks a login that should
   not be, or changes the address.

Until the update has run (the files are new, the database still has the purposes), only an address with *Login* logs in, as
before: administrators log in to start the update, and the same address may still be the information address of another person.

The report of the update says how many people and entries were affected, e.g. *"… 4 further addresses and numbers of 2 people
were removed. They are in the notes of each person …"*. Each person is done in its own transaction; running the migration again
changes nothing.

```text
 before                                           after
 Kim  kim.info@…   (Information, primary)          Kim  kim@…  (confirmed)       +43 660 2
      kim@…        (Login, confirmed)                   notes: kim.info@… (Information),
      kim.inv@…    (Invoices)                                  kim.inv@… (Invoices), +43 1 1 (Emergency)
      +43 1 1      (Emergency)
      +43 660 2    (primary)
 Lee  kim@…        (Information, primary)          Lee  lee@…
      lee@…        (Information)                        notes: kim@… (Information)
```

## Country

Every country of an address is a **valid ISO 3166-1 alpha-2 code**, stored in capitals (`AT`, `DE`, `CH`).

- **Names from a maintained source:** `symfony/intl` (the data of the Unicode CLDR, updated with the package) gives the names of
  all countries in German and English; Kasmin shows them as "AT – Österreich" or "AT – Austria", sorted by the code
  (`App\Support\Countries`).
- **Admin interface:** a searchable choice in the person form (search by code or name). A stored code that is not valid any more
  stays visible until somebody chooses the right country; the person can still be saved with it (REST, too), it just cannot be
  chosen anew.
- **Portal and public forms:** a list of the same codes (a native `<select>`: it works without JavaScript, typing the code jumps
  to it); in public forms an empty choice means the own country.
- **REST, MCP and import** check the code: `country` with anything else answers `422` ("… is not a valid country code (ISO
  3166-1, two letters, e.g. AT – Austria)"); in the import it is an error of the row. Small letters are fine (`at` → `AT`).
- **The update** (migration `2028_04_10_000100_normalise_countries`) writes stored values in capitals and empties empty ones.
  A value that is not a valid code is **kept**, not deleted – only the organisation knows what was meant – and reported with the
  count and the first 20 people.

## Limits

- One address per person also means one mailbox for all mails of that person; a family address is the address of one person.
- The portal does not show the **notes**, but they are part of the copy of the data the person can download (right of access,
  GDPR). Whatever is written there, the person may read.
- A mobile number is any text of digits and `+ ( ) / . -` (up to 40 characters) in the portal and the API; the person form takes
  any text up to 40 characters, as before. It is not checked against a numbering plan.
- Countries that are not in the ISO list (e.g. user-assigned codes) cannot be chosen.
