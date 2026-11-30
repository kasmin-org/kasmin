# Families, legal guardians and who pays

Since 0.34 Kasmin stores no families. A family is what the links between children and their legal guardians make of it:
everybody who is connected through such links belongs to one family. Each child has exactly one **paying legal guardian**,
and every person has its own **address** and its own **emergency contacts**. A global switch turns everything about
children and legal guardians off for clubs without children.

## The family is worked out, not entered

Kasmin follows the links *child ↔ legal guardian*. Whoever can be reached from a person over such links is in the same
family – siblings, half and step siblings, as far as the links are entered. Only running guardianships count: an ended one
(e.g. at the age set in *Guardianship ends at age*) links nobody any more.

```
  Alex ──┬── Kim                Alex is the legal guardian of Kim and Sam,
         └── Sam ──┬── Robin    Robin of Sam and Lou.
                   │
             Lou ──┘            → Alex, Kim, Sam, Robin and Lou are one family.
                                  Pat and Max (Pat ── Max) are another one.
```

Large patchwork families are intended: the sibling discount is meant to relieve families, and the more children are
linked, the more it helps.

What uses the family:

| Where | What the family does |
|---|---|
| Sibling discount | all children of the family who take part in the event count, whoever pays for them – the family as it is on the first day of the event (a guardianship that ends later, e.g. at the age limit, changes no invoice afterwards) |
| Waitlist | with the criterion *priority*, whoever has somebody of the family taking part gets the priority *Sibling takes part* |
| Group division | "siblings apart / together" treats everybody of the family as siblings |
| Registration rounds | one offer per family, listing its children |
| Questions "once per family" | answered for the first child, not asked again for its siblings with **exactly the same legal guardians**; a half sibling with another legal guardian is asked again (its legal guardians must not read or overwrite what the other side answered) |
| Mails to families | one mail per recipient, listing *its* children (see [Mailings](mail.md#mailings)) |

**Why:** a stored family had to be kept up to date by hand (new partner, separated legal guardians, a child of two
households) and was often wrong. The links are entered anyway, for the portal and the safety sheet; the family follows
from them.

**Limits:** Kasmin does not know families without links. Two siblings whose legal guardians are not entered are two
families. A legal guardian who is not entered (e.g. one who has no contact with the club) does not connect anybody.

## Who pays

Every child has exactly one paying legal guardian – one of its running legal guardians:

- **Default:** whoever adds the child in the portal, or the first legal guardian linked by the administration or the
  import. A legal guardian who registers a child without a paying legal guardian becomes the payer.
- **Change:** on the page of the child – in the portal by any of its legal guardians (*Pays*), in the administration in
  the section *Legal guardians* (*Pays from now on*), with REST `PUT /people/{id}/payer` or MCP `set_payer`.
- **Guardianship ends:** if the payer's guardianship ends (or the payer is anonymised), the next legal guardian pays, in
  the order they were linked.

Who registers itself, or is of the age at which guardianships end, pays itself.

**Invoices:** everything one person pays for in an event is **one invoice per instalment** – all its children together,
and its own registration if it takes part itself. There is no splitting of an invoice between legal guardians. The
invoice carries the payer's name and address; in the portal only the payer sees it.

**Credits** (overpayments, cancelled invoices) belong to the paying person of the invoice: they are offered back to them
and used for their invoices. The accounting books them on the payer as before.

### Example: one family, two payers

Camp fee 300.00, sibling discount *staggered* 25.00 per position (oldest pays the full price). Kim (born 2015, payer Alex),
Sam (2016, payer Robin) and Lou (2017, payer Robin) are one family (see the drawing above).

```
  Family:  Kim (1st child)  Sam (2nd)  Lou (3rd)
  Payer:   Alex             Robin      Robin

  Invoice to Alex                 Invoice to Robin
  Camp fee Kim        300.00      Camp fee Sam               300.00
                                  Sibling discount (2nd)     −25.00
                                  Camp fee Lou               300.00
                                  Sibling discount (3rd)     −50.00
  Total               300.00      Total                      525.00
```

The family pays 825.00 instead of 900.00, as if one person paid for all three. If Alex pays for Sam too from now on (Alex
is a legal guardian of Sam; only a running legal guardian of a child can pay for it), invoices already issued stay as they
are (Sam is never invoiced twice); the next instalment puts Kim and Sam on one invoice to Alex and Lou on Robin's, with the
same discounts – the whole family counts, whoever pays.

## Address

Every person has an own address (street, postcode, city, country as two letters, e.g. AT). It goes on the invoices the
person pays. A child added in the portal gets the address of the legal guardian who adds it, the import gives the address
of a row to the child and to its new legal guardians without one; afterwards each address is changed on its own:

- in the portal under *My data* (own address) and on the page of each own child,
- in the administration on the person page (*Edit*),
- with REST `PATCH /people/{id}` or MCP `update_person` (fields `street`, `postal_code`, `city`, `country`).

The portal reminds a person without address who pays invoices or has children.

## Emergency contacts

The legal guardians of a child are its emergency contacts automatically, with their phone numbers, in the order the
legal guardians choose. Further contacts (grandparents, neighbours …) are entered by a person and belong to that person;
they apply to the person itself and to its children. A person can enter up to ten.

```
  Safety sheet of Sam
  1. Robin Ash   (legal guardian)   +43 …     ← order chosen by the legal guardians
  2. Alex Ash    (legal guardian)   +43 …
  3. Neighbour   (own contact of Sam)
  4. Grandma     (entered by Robin – applies to Sam and Lou)
  5. Aunt        (entered by Alex – applies to Kim and Sam)
```

A contact that two legal guardians both entered appears once. Lou's sheet shows Robin, Robin's contacts and Lou's own
ones – not Alex's, because Alex is no legal guardian of Lou.

Where: in the portal *Emergency contacts* (own contacts and the order of the legal guardians of each own child), in the
administration on the person page (section *Emergency contacts*, with the right for safety data – like the emergency list),
with REST `GET/PUT /people/{id}/emergency-contacts` or MCP `get_emergency_contacts` / `save_emergency_contacts` (scopes
`people:read` / `people:write` and `health:read` / `health:write` with the switch *Health and safety data* of the token; a token
for AI assistants only while AI processing of all data is allowed).
The lists *Emergency contacts*, the camp folder and the safety sheets show the same order.

## How many legal guardians

*Administration → Organisation → Children and legal guardians → Legal guardians per child (at most)*, **3** by default.
The number applies to **every child alike; there is no exception for a single child**. If one child needs more (e.g. a
foster family), raise the global number. Open invitations count until they are used or expire.

Legal guardians invite further ones in the portal for some or all of their children (*Invite a further legal guardian*);
accepting the invitation, the invited person becomes a legal guardian of the chosen children, as far as they are not full
by then.

Rules that always apply (portal, administration, import, REST and MCP):

- nobody is its own legal guardian or the legal guardian of its own legal guardian;
- a person who has reached *Guardianship ends at age* gets no legal guardians;
- only administrators link a person with an administrative role as a child (a legal guardian sees and changes the data
  of the child in the portal).

## Own login of a child

*Administration → Organisation → Children and legal guardians → Own login from age* (6 to 18, default **14**): from this age a
child may log in itself ([Login](login.md#children-and-the-minimum-age)).

- From the minimum age, a legal guardian gives the child an own login address in the portal, on the page of the child. The
  child gets a login mail at once; its first login confirms the address. The address must not be one another person already
  logs in with – a shared family address stays with the legal guardian.
- A child with an own login reads its forms, also the safety sheet, but does not change them. Registrations its legal guardians
  made it does not cancel, it does not change their answers and does not answer a place offered for them (its own registrations
  it still changes). The legal guardians keep seeing and doing everything for it.
- Before the minimum age the child cannot log in, even with a login address. **The administration can allow it for one child**:
  *Allow the login before the minimum age* on the person page (*People – Edit*), with a warning that this differs from the global
  setting; *Withdraw the early login* logs the child out everywhere. Both are in the audit log. Legal guardians cannot allow it.
- The minimum age is reached on the birthday; a child without a date of birth counts as old enough.

Example: minimum age 14, Kim is 12. The legal guardians cannot give Kim an own login address yet. The administration enters
`kim@example.org` with *Used for → Login* and allows the early login: Kim logs in at 12. From the 14th birthday the exception no
longer matters.

## Switch "Use children and legal guardians"

*Administration → Global settings → Children and legal guardians* (administrators only), **on** by default. The installation
[template](installation.md#templates) *Club without children* switches it off. For a club
without children (e.g. historical re-enactment, allotment garden) Kasmin then is a plain club management.

| Area | While the switch is off |
|---|---|
| People | no sections *Legal guardians* and *Children* on the person page, no filters for them, no "pays" |
| Settings | *Legal guardians per child*, *Own login from age*, *Guardianship ends at age* and the notes on the gender of a child are hidden (their values are kept) |
| Portal | no children, no *Add a child*, no invitation of legal guardians; the start page shows the own registrations, data, invoices and expense claims; the own emergency contacts stay |
| Events | "registered by" offers only *the person* and *team only*; no sibling discount and no "counts as sibling"; group divisions have no sibling option; the waitlist flag *sibling* is not set |
| Automations | *Notice when a child reaches an age* plans nothing; *Start season* proposes no move to the next role (e.g. junior counsellor) |
| Mails | no choice "legal guardians / person / both" in templates and mailings – everything goes to the person |
| Import | rows with legal guardian columns are refused with a message |
| REST / MCP | adding a legal guardian answers 422 "Children and legal guardians are not used" |
| Lists | contact columns show the person's own phone and e-mail (there are no legal guardians) |
| Forms | everybody fills in its own forms, the safety sheet included (see [Forms](forms.md#for-children-for-adults-or-for-everybody)); forms *for children* apply to nobody |

What stays: dates of birth and ages, age limits per role, birthday list, confirmations of participation, health questions
and confidential lists, waitlist, divisions, bus.

**Switching off** works only while nobody has a running legal guardian; otherwise the page (and the API) says how many links
still exist – end them first on the person pages. **Switching on** is always possible. Nothing is deleted; both changes
are in the audit log. REST: `GET/PATCH /settings` with `use_children` (scope `settings:write`), MCP `get_settings` /
`update_settings`.

## Upgrade from 0.33 (BREAKING)

The update converts every family once (best effort):

1. the legal guardians of the family become legal guardians of its children (ended guardianships stay ended);
2. the invoice recipient pays for the children, otherwise the first legal guardian;
3. the family address goes to every member without an own address;
4. the further emergency contacts go to the invoice recipient (or the first legal guardian) and so apply to the children;
5. credits of the family belong to the payer of its last invoice; answers "once per family" go to a child that takes part;
6. *Legal guardians per family* 5 (the old default) becomes *per child* 3; the placeholder `{{ family.name }}` in mail
   templates becomes `{{ recipient.last_name }}`.

Then families, the menu *Families* and the REST endpoints `/households` and MCP tools `*_household*` are gone. A family that
cannot be converted is skipped; the update does not stop.
