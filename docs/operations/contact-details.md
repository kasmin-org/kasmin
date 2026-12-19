# Contact data and country – technical details

Every person has **one e-mail address and one mobile number**, every country of an address is a **valid ISO 3166-1 code**, and
every e-mail address in Kasmin is stored in small letters. This page explains why, the rules behind it, and the limits. The short
version for daily work is on the pages [Login](../admin/login.md), [Import](../admin/import.md) and [My data](../portal/my-data.md).

## Why one address and one number

One address and one number cover almost everybody. Several of them, each with a purpose, would make every form, list and
interface more complicated – and the question "which address does Kasmin use for this mail?" hard to answer.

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

## E-mail addresses in small letters

**Every** e-mail address in Kasmin – of people, organisations, senders, the settings – is stored in one spelling: without spaces
at its ends, in Unicode NFC and in small letters.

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

Unicode: `mb_strtolower` writes `Ä` as `ä` and the capital `ẞ` as `ß`; `ß` stays `ß` (it is never turned into `ss`). Note that
MariaDB/MySQL with `utf8mb4_unicode_ci` compare `ß` and `ss` as equal – a person with `straße@…` and one with `strasse@…` cannot
both be stored there, on SQLite they can.

Not changed: the mail log (`to_address` of sent mails, `from_address` of received ones) – it records what was sent and received.

## Country

Every country of an address is a **valid ISO 3166-1 alpha-2 code**, stored in capitals (`AT`, `DE`, `CH`).

- **Names from a maintained source:** `symfony/intl` (the data of the Unicode CLDR, updated with the package) gives the names of
  all countries in German and English; Kasmin shows them as "AT – Österreich" or "AT – Austria", sorted by the code
  (`App\Support\Countries`).
- **Admin interface:** a searchable choice in the person form (search by code or name).
- **Portal and public forms:** a list of the same codes (a native `<select>`: it works without JavaScript, typing the code jumps
  to it); in public forms an empty choice means the own country.
- **REST, MCP and import** check the code: `country` with anything else answers `422` ("… is not a valid country code (ISO
  3166-1, two letters, e.g. AT – Austria)"); in the import it is an error of the row. Small letters are fine (`at` → `AT`).

## Limits

- One address per person also means one mailbox for all mails of that person; a family address is the address of one person.
- The portal does not show the **notes**, but they are part of the copy of the data the person can download (right of access,
  GDPR). Whatever is written there, the person may read.
- A mobile number consists of digits, spaces and `+ ( ) / . -` (up to 40 characters) – checked the same way everywhere,
  on the value without spaces at the beginning and end: the person form, the portal, public forms, REST (also `guardian1_mobile`
  and `guardian2_mobile`), MCP and the import (a row with another mobile number is refused, as one with an invalid e-mail
  address). `ContactDetails::validMobile()` and `mobileRules()`. It is not checked against a numbering plan; the phone numbers of
  emergency contacts stay free text (*"(02133) 40421, evenings"*).
- Countries that are not in the ISO list (e.g. user-assigned codes) cannot be chosen.
