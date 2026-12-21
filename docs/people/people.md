# People

## Contact data and country – technical details

Every person has **one e-mail address and one mobile number**, every country of an address is a **valid ISO 3166-1 code**, and
every e-mail address in Kasmin is stored in small letters. This page explains why, the rules behind it, and the limits. The short
version for daily work is on the pages [Login](../administration/login.md), [Import](import.md) and [My data](../portal/my-data.md).

### Why one address and one number

One address and one number cover almost everybody. Several of them, each with a purpose, would make every form, list and
interface more complicated – and the question "which address does Kasmin use for this mail?" hard to answer.

The special cases are covered elsewhere:

| Special case | How it works now |
|---|---|
| Invoices to another person | the paying person or the legal guardian ([Families](families.md)) |
| A child with an own address | the child gets its own e-mail address (portal from the minimum age, or the administration) |
| Further numbers for emergencies | emergency contacts of the person or the child |
| Two legal guardians with one mailbox | one of them keeps it; the other gets an own address or none |

### The rules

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

### Merging duplicates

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

### E-mail addresses in small letters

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

### Country

Every country of an address is a **valid ISO 3166-1 alpha-2 code**, stored in capitals (`AT`, `DE`, `CH`).

- **Names from a maintained source:** `symfony/intl` (the data of the Unicode CLDR, updated with the package) gives the names of
  all countries in German and English; Kasmin shows them as "AT – Österreich" or "AT – Austria", sorted by the code
  (`App\Support\Countries`).
- **Admin interface:** a searchable choice in the person form (search by code or name).
- **Portal and public forms:** a list of the same codes (a native `<select>`: it works without JavaScript, typing the code jumps
  to it); in public forms an empty choice means the own country.
- **REST, MCP and import** check the code: `country` with anything else answers `422` ("… is not a valid country code (ISO
  3166-1, two letters, e.g. AT – Austria)"); in the import it is an error of the row. Small letters are fine (`at` → `AT`).

### Limits

- One address per person also means one mailbox for all mails of that person; a family address is the address of one person.
- The portal does not show the **notes**, but they are part of the copy of the data the person can download (right of access,
  GDPR). Whatever is written there, the person may read.
- A mobile number consists of digits, spaces and `+ ( ) / . -` (up to 40 characters) – checked the same way everywhere,
  on the value without spaces at the beginning and end: the person form, the portal, public forms, REST (also `guardian1_mobile`
  and `guardian2_mobile`), MCP and the import (a row with another mobile number is refused, as one with an invalid e-mail
  address). `ContactDetails::validMobile()` and `mobileRules()`. It is not checked against a numbering plan; the phone numbers of
  emergency contacts stay free text (*"(02133) 40421, evenings"*).
- Countries that are not in the ISO list (e.g. user-assigned codes) cannot be chosen.

## Choosing people: the one field

The short version is in [Groups → Choosing people in forms](groups.md#choosing-people-in-forms). This page explains
what the field lists, whom it shows to whom, and why it stays fast with thousands of people.

### 1. Where it is used

Every field of the administration that asks for people uses it: payer of a single invoice, person of an
expense claim, the person of a booking in the journal, participants (add, offer a
place), members and waitlist of a group, legal guardians and children, the organiser of an event, and the single
recipients of a mailing. Only the last one chooses several people; there the field also offers the events.

### 2. What it lists

```text
 field opened, nothing typed                       typing "ma"
 ┌─────────────────────────────────────┐           ┌──────────────────────────────────────────┐
 │ EVENTS (choosing several only)      │           │ Event: Holiday camp 2027 · 48 participants│
 │  Holiday camp 2027 · 48 participants ▸│           │ Ben _Ma_ier · Board, Counsellors         │
 │ Board                 choose all 7  │           │ _Ma_ra Ash                               │
 │  ✓ Ben Maier                        │           └──────────────────────────────────────────┘
 │    Ann Zed                          │             every person once, groups in grey,
 │ Counsellors           choose all 12 │             the found part underlined
 │  ✓ Ben Maier   (in both groups)     │
 │ No group                            │
 │    Dan Moor … show 100 more …       │
 └─────────────────────────────────────┘
```

- **Headings are the groups kept by hand** (kind *manual*, not belonging to an event), sorted by name. Groups with rules and
  groups of an event are no headings: groups with rules can be large and overlap with everything; groups of an event appear
  under the event.
- **Within a group** people are sorted by last name, then first name. A person in several groups appears in each; a chosen
  person is ticked wherever it appears. *No group* holds everybody without a group by hand.
- **Per group 20 people**, then *show N more …* adds up to 100 at a time.
- **The search** looks for every word in the first name, the last name or the e-mail address (all words must match:
  "ann mai" finds Anna Maier, not every Anna). At most 30 people; more hits say "please search more precisely".
- **Events** (only when choosing several people): running ones first, then coming ones, then those that ended in the last 12
  months (newest first), at most 30. The search finds older events as well ("Event: …"). The number counts participants with
  the statuses registered, confirmed and attended. The arrow shows the statuses that occur (with their number, including
  waitlist or cancelled) and the groups of the event.

### 3. A fixed list – and the dynamic fields of a mailing

A click on a group, an event, a status or a group of an event takes the people who are in it **at that moment**, one by one.
Who joins the group later is not added; everybody taken can be removed again on its own.

The mailing form keeps its dynamic fields: *Groups*, *Event* and *Status* (with OR/AND) work out the recipients only when the
mailing is prepared and sent ([Mailings](../communication/mailings.md)). The field *Single people* adds people on top:

| Way | When the recipients are worked out | Example |
|---|---|---|
| *Groups* / *Event* / *Status* | when preparing and sending | a registration made tomorrow still gets the mailing |
| *Single people* (also by clicking a group or event in it) | at the click | the 48 participants of today, nobody added later |

### 4. Rights: no names and no numbers beyond them

- A role with *People: view* sees everybody. Fields of other areas also show everybody to a role with full access to that
  area: the finance fields (invoices, expense claims, journal) with *Finance*, the organiser of an
  event with *Events*, the mailing recipients with *Mailings* – as before this field existed.
- Every other role sees the people of its own events (the same rule as the list of people) and itself.
- Groups and events count only the people the role may see. A group without any of them is left out entirely – its name
  would already tell something. Events are only those the role may see (as in the list of events).
- Anonymised people are never offered.
- The browser only sends ids. When the form is saved, every id is checked against the same rules again; a forged id is
  refused with "The choice contains people you may not choose here".

### 5. Safe display

Names, groups and event titles are always shown as text (Alpine `x-text`), never as HTML. The underlined part of a hit comes
from the server as a separate piece of text with a flag; the browser only underlines it. A person called `<b>Jürgen</b>`
is shown exactly like that.

### 6. Speed with many people

Simple hosting allows 30 seconds and 128 MB per request; the field needs far less, whatever the number of groups:

| Request | Queries | What is loaded |
|---|---|---|
| open (no search) | 4 + 2 for events | ids of the people in alphabetical order; the groups by hand; the memberships of today (two numbers per row); names only of the people shown (at most 20 per group); events with their number of participants in one query |
| show N more | 4 | as above, names only of the next 100 |
| search | 3 + 1 for events | at most 31 people with their groups and e-mail address, each in one query |
| whole group / event | 3–4 | ids, then the names of these people |

Example: 3,000 people in 25 groups load 3,000 ids and about 4,500 pairs of numbers (a few hundred kilobytes) and the names of
at most 500 people. Nothing is loaded per group, person or event; a test makes sure the number of queries does not grow with
the number of groups and people.

### 7. Keyboard, screen readers, phone

- The search field is a combo box with a panel of buttons. Arrow down opens the panel and moves to the first entry; arrow
  up and down move through it, arrow up on the first entry returns to the field; Enter or space chooses; Escape closes and
  returns to the field.
- Chosen people appear above the field, each with a button *Remove: name*. People in the list say whether they are chosen
  (`aria-pressed`). Added, removed and the number of hits are announced (`aria-live`).
- Every entry is at least 44 pixels high; the panel scrolls within 60 % of the screen height.
