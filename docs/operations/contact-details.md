# Contact data and country – technical details

Since package N3 every person has **one e-mail address and one mobile number**, and every country of an address is a **valid
ISO 3166-1 code**; since N6 every e-mail address in Kasmin is stored in small letters. This page explains why, the rules behind it, what the update did with older data, and the limits. The short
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

## E-mail addresses in small letters

Since package N6 **every** e-mail address in Kasmin is stored in one spelling: without spaces at its ends, in Unicode NFC and in
small letters. Before, only the address of a person was (N3); the address of an organisation, the sender, the settings and the
others kept what was typed.

**Why:** `Max.Muster@Example.org` and `max.muster@example.org` reach the same mailbox. The part before the `@` may be
case-sensitive by the standard (RFC 5321), but no common provider makes use of it. One spelling makes lists, exports, the
search for duplicates and comparisons in PHP (and on SQLite) simple and exact; MariaDB and MySQL compare without regard to
capitals anyway (collation `utf8mb4_unicode_ci`).

**Where – one place, not per form:**

| What | Where it is normalised |
|---|---|
| The function itself | `App\Support\Input\EmailAddress::normalise()` (trim, NFC, `mb_strtolower`) |
| Address of a person (admin, portal, public forms, sign-up, import, REST, MCP, installer) | model `ContactPoint` |
| Organisations, sender and reply-to address, contact address of an event, emergency contacts, pending change of an address | trait `NormalisesEmails` of the model |
| Address of the organisation, address of the mail test mode | `Settings::set()` (`Settings::EMAILS`) |
| Answers of a form field of the type *e-mail*, addresses in a list of contacts of a form | `Forms::save()` |
| Lookups (login, sign-up, "taken by another person", links and codes, duplicates, import) | the same function on what is typed |

Only a new or changed value is normalised. A value nobody touches stays as it is – that matters for the addresses the update left
unchanged (below): confirming such an address or a bounce does not change it.

Unicode: `mb_strtolower` writes `Ä` as `ä` and the capital `ẞ` as `ß`; `ß` stays `ß` (it is never turned into `ss`). Note that
MariaDB/MySQL with `utf8mb4_unicode_ci` compare `ß` and `ss` as equal – a person with `straße@…` and one with `strasse@…` cannot
both be stored there, on SQLite they can.

Not changed: the mail log (`to_address` of sent mails, `from_address` of received ones) – it records what was sent and received.

### The update

The migration `2028_04_30_000100_email_addresses_in_small_letters` normalises the stored addresses once (in PHP: SQL `LOWER()`
knows no NFC). For the addresses of people one rule decides:

```text
 before                          after                         why
 Kim  Kim@Example.ORG            Kim  kim@example.org          nobody else has it
 Max  Max@example.org            Max  Max@example.org  (kept)  in small letters it would be Maxi's
 Maxi max@example.org            Maxi max@example.org
```

- An address that would become the address of **another person** stays as it is. Nothing is merged and no person gets the
  spelling of another one – the login of each stays where it was (MariaDB/MySQL: the older entry, as before; SQLite: the exact
  spelling).
- The report of the update says how many addresses were changed and names the addresses left unchanged with their people (the
  first 20). A system notification (key `email_case_collisions`) says the same; its button opens *People → Duplicate entries*, which
  lists every pair of people with the same address, whatever their names and birth dates. Merge them there, or give one of them
  another address; then the remaining address is written in small letters with the next save.
- Organisations, sender, events, emergency contacts and the settings have no such conflict and are all normalised.
- Pending changes of an address (encrypted, valid for a short time) are not touched; the confirmation stores the new address
  normalised.
- Running it again changes nothing.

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
- A mobile number consists of digits, spaces and `+ ( ) / . -` (up to 40 characters) – since N7 checked the same way everywhere,
  on the value without spaces at the beginning and end: the person form, the portal, public forms, REST (also `guardian1_mobile`
  and `guardian2_mobile`), MCP and the import (a row with another mobile number is refused, as one with an invalid e-mail
  address). `ContactDetails::validMobile()` and `mobileRules()`. It is not checked against a numbering plan; the phone numbers of
  emergency contacts stay free text (*"(02133) 40421, evenings"*).
- Countries that are not in the ISO list (e.g. user-assigned codes) cannot be chosen.
