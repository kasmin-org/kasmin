# Children and their legal guardian

Since 0.44 every child in Kasmin has **exactly one legal guardian**. This person registers the child, pays for it, changes
its data and its safety sheet and sees it in the portal. If a child has two legal guardians in real life, only one of them
is its legal guardian in Kasmin; the other one is an **emergency contact** of the child (name, relation, phone, e-mail
address) – without access to the child. Kasmin stores no families: a family is a legal guardian and its children. A global
switch turns everything about children and legal guardians off for clubs without children.

```
  Alex Ash ──┬── Kim (12)          Alex is the legal guardian of Kim and Sam:
  (logs in,  └── Sam (9)           registers, pays, changes data and safety sheets,
   pays)                           sees both in the portal.

  Robin Birch ··· emergency contact of Kim and of Sam (name, phone, e-mail) –
                  no login for the children, no invoices
```

## The legal guardian of a child

| What | Who |
|---|---|
| Registers the child for events, answers the questions, cancels | the legal guardian |
| Gets and pays the invoices for the child, owns its credits | the legal guardian |
| Changes the data, the address, the forms and the safety sheet of the child | the legal guardian |
| Sees the child in the portal (registrations, invoices, forms) | the legal guardian – and the child itself from the minimum age of an own login |
| Is called in an emergency | the legal guardian first, then the emergency contacts of the child (e.g. the other legal guardian) |
| Changes who the legal guardian is | **only the administration** (see [Changing the legal guardian](#changing-the-legal-guardian)) |

Where the legal guardian is set:

- **Portal:** whoever adds a child (*Add a child*) is its legal guardian.
- **Administration:** on the person page of the child, section *Legal guardian* – *Set the legal guardian* while it has
  none, *Change the legal guardian* while it has one, *End guardianship*. On the page of an adult, section *Children*, *Add
  child* links a person without a legal guardian as child.
- **Import:** the first legal guardian of a row (`guardian1_…`); a second one (`guardian2_…`) becomes an emergency contact of
  the child (see [Import](import.md)).
- **REST and MCP:** `POST /people/{id}/guardians` / `add_guardian` for a child without one, `PUT /people/{id}/guardian` /
  `change_guardian` to change it, `DELETE /people/{id}/guardians/{guardian}` / `end_guardianship`, `GET
  /people/{id}/guardians` / `list_guardians` (see [API](api.md)).

Rules that always apply (portal, administration, import, REST and MCP):

- a child has at most one running legal guardian – a second one is refused with *The child already has a legal guardian
  (…). Every child has exactly one; only the administration changes it, on the page of the child.*;
- nobody is its own legal guardian or the legal guardian of its own legal guardian;
- a person who has reached *Guardianship ends at age* (default 18) gets no legal guardian; on that birthday the
  guardianship ends by itself and both are told;
- only administrators link a person with an administrative role as child (a legal guardian sees and changes the data of the
  child in the portal);
- two records of a child with different legal guardians are not merged as duplicates – end or change one guardianship first.

**Why only one?** In practice one person registers and pays, and everything else followed from that: who gets the invoice,
whose children count as siblings, who may answer the questions "once per family", in which order the legal guardians are called. Two
legal guardians with equal rights needed rules for all of this – who pays (and that the other one cannot change it unseen),
invitations and a highest number per child, answers shared only between children with the same legal guardians,
patchwork families that reached across several households. Kasmin was meant to work with one responsible person from the
start; 0.44 makes it so. The other legal guardian is still on the safety sheet, where it matters in an emergency.

## The family: a legal guardian and its children

Kasmin stores no families. A family is a legal guardian and the children it is the legal guardian of; a person without a
legal guardian is a family of its own (with its children, if it has some). Only running guardianships count.

```
  Alex ──┬── Kim                 family "Alex": Alex, Kim, Sam
         └── Sam
  Robin ──── Lou                 family "Robin": Robin, Lou   (Lou is no sibling of Sam)
  Pat                            family "Pat": Pat alone
```

Half and step siblings with different legal guardians are different families – also when they live together. If they are
to count as siblings (e.g. for the sibling discount), the administration gives them the same legal guardian.

What uses the family:

| Where | What the family does |
|---|---|
| Sibling discount | the children of the same legal guardian who take part in the event count – as the family was on the first day of the event (a guardianship that ends or changes later changes no invoice afterwards) |
| Waitlist | with the criterion *priority*, whoever has a sibling (same legal guardian) taking part gets the priority *Sibling takes part* |
| Group division | "siblings apart / together" treats the children of the same legal guardian as siblings |
| Registration rounds | one offer per family, listing its children |
| Questions "once per family" | answered for the first child of a legal guardian, not asked again for its other children in the event |
| Mails to families | one mail per recipient listing its children (see [Mailings](mail.md#mailings)) |

## Who pays

The legal guardian of a child pays for it. There is nothing to choose: who registers a child is its legal guardian, and so
the invoices go to the person who registered.

- Who registers itself, has no legal guardian or is of the age at which guardianships end, pays itself.
- **Invoices:** everything one person pays for in an event is **one invoice per instalment** – all its children together,
  and its own registration if it takes part itself. The invoice carries the payer's name and address; in the portal only the
  payer sees it.
- **Credits** (overpayments, cancelled invoices) belong to the paying person of the invoice: they are offered back to it and
  used for its invoices. The accounting books them on the payer.

### Example: one legal guardian, three children

Participation fee 300.00, sibling discount *staggered* 25.00 per position (the oldest pays the full price). Alex is the legal
guardian of Kim (born 2015), Sam (2016) and Lou (2017); Robin is the legal guardian of Max (2016).

```
  Invoice to Alex                        Invoice to Robin
  Participation fee Kim        300.00    Participation fee Max     300.00
  Participation fee Sam        300.00    Total                     300.00
  Sibling discount (2nd)       −25.00
  Participation fee Lou        300.00    Max is Robin's only child: no discount,
  Sibling discount (3rd)       −50.00    even if Max and Sam are half brothers
  Total                        825.00    (different legal guardians, different families).
```

## Changing the legal guardian

Only the administration changes the legal guardian of a child – a legal guardian cannot pass a child on, and nobody can take
it over in the portal. Nobody but an **administrator** can make **itself** the legal guardian of a child – in the admin
interface and in the import (with REST and MCP only administrators have tokens anyway): the legal guardian sees the safety sheet
of the child in the portal, also without the right for safety data. In the portal a person still adds its own new child. On the person page of the child, section *Legal guardian*: *Change the legal guardian*, choose the
new person, confirm. The same with REST `PUT /people/{id}/guardian` (`guardian` = id of the new legal guardian, scope
`people:write`) and MCP `change_guardian`; both answer with the new legal guardian and the day it runs from.

What happens:

1. The guardianship of the previous legal guardian ends **yesterday**, the new one runs **from today**. Both people stay;
   the previous one keeps its own login, its own data and its own other children.
2. The child and its **future invoices** go to the new legal guardian: the next instalment, the next invoice run, the next
   membership fee. **Invoices already issued stay** with the previous legal guardian – also their payments and credits. A
   child already on a valid invoice of an instalment is not invoiced twice.
3. From today the new legal guardian sees the child in the portal; the previous one no longer does.
4. The change is in the **audit log** (*guardian.changed*, with the old and the new person and where it was made: admin
   interface, REST or MCP).

Example: Kim's legal guardian is Alex. On 15 March the administration changes it to Robin. The camp (1–8 August) has two
instalments: the deposit was issued to Alex on 1 February, the balance is invoiced on 1 June.

```
  1 Feb            15 Mar                    1 Jun              1 Aug
  │ deposit        │ change: Alex → Robin    │ balance          │ camp
  │ to Alex        │ (Alex ended 14 Mar,     │ to Robin         │
  │ 100.00         │  Robin from 15 Mar)     │ 200.00           │
  ▼                ▼                         ▼                  ▼
  stays with Alex (issued)                   follows the new legal guardian
```

The sibling discount counts the family on the first day of the event (1 August): Kim is then a child of Robin, so Robin's
other children who take part count as siblings – Alex's children no longer do. If the event had already begun before the
change, Kim would still count in Alex's family for that event.

**An issued invoice stays exactly as it was issued.** The check of the invoices (*proposals of corrections*) compares an invoice
issued before the event with the family on the **day it was issued**: a change of the legal guardian afterwards proposes no
correction of it. Example: Alex has Kim and Sam; the balance is issued to Alex (Kim 350.00, Sam 330.00 with the sibling
discount). The administration then changes Sam to Robin. Alex's invoice stays at 680.00 – no proposal; the next invoices count
Sam in Robin's family. A cancellation, a new child or a new price still proposes a correction (if Sam cancels, Alex's invoice
becomes 350.00).

To keep the previous legal guardian reachable in an emergency, enter it as an emergency contact of the child (see below).

## Address

Every person has an own address (street, postcode, city, country as ISO code, e.g. AT). It goes on the invoices the
person pays. A child added in the portal gets the address of its legal guardian; the import gives the address of a row to
the child and to its new legal guardian without one; afterwards each address is changed on its own:

- in the portal under *My data* (own address) and on the page of each own child,
- in the administration on the person page (*Edit*),
- with REST `PATCH /people/{id}` or MCP `update_person` (fields `street`, `postal_code`, `city`, `country`).

The portal reminds a person without address who pays invoices or has children.

## Emergency contacts

The legal guardian of a child is its first emergency contact automatically, with its phone numbers and e-mail address.
Further contacts have a name, a relation, a phone number and – optionally – an e-mail address, and belong to the person they
are entered for:

- contacts of the **child itself** – e.g. the **other legal guardian** – apply to this child only;
- contacts of the **legal guardian** (grandparents, neighbours …) apply to the legal guardian and to all its children.

A person can have up to ten. On the safety sheet:

```
  Safety sheet of Kim
  1. Alex Ash      (legal guardian)   +43 …   alex@…   ← automatically
  2. Robin Birch   (legal guardian)   +43 …   robin@…  ← contact of Kim only
  3. Grandma       (grandmother)      +43 …            ← entered by Alex, for all of Alex's children
```

Sam's sheet shows Alex, Sam's own contacts and Grandma – Robin only if Robin is entered for Sam too (or for Alex, then for
all of Alex's children). A contact entered twice appears once.

Where: in the portal *Emergency contacts* – the legal guardian's own contacts (*For me and all my children*) and the contacts
of each own child (*Only for Kim*); in the administration on the person page (section *Emergency contacts*, with the right
for safety data – like the emergency list); with REST `GET/PUT /people/{id}/emergency-contacts` or MCP
`get_emergency_contacts` / `save_emergency_contacts` (fields `name`, `relation`, `phone`, `email`, `note`; scopes
`people:read` / `people:write` and `health:read` / `health:write` with the switch *Health and safety data* of the token; a
token for AI assistants only while AI processing of all data is allowed). Name and phone are required, the e-mail address is
optional. The lists *Emergency contacts*, the event folder and the safety sheets show the same order.

**The note of a contact is for the administration only** (P44, package 09): it is written on the person page or through REST/MCP
(`note`) and never shown in the portal – neither on the page *Emergency contacts* nor in the safety sheet. When the legal
guardian saves the contacts in the portal, each contact keeps its note: the stored contact with the same name and phone number,
else the same name, else the same phone number. Example: the office notes "only reachable in the afternoon" for Grandma; Alex
changes Grandma's phone number in the portal – the note stays, and Alex never sees it. A note sent from the portal is ignored.

**A contact without a phone number is asked for it** (review 0.44, 10A; package 09). The phone number stays required. Contacts
made before without one – e.g. the other legal guardian with only an e-mail address from the change to one legal guardian in
0.44 – show *Please add a phone number: an emergency contact needs one.* at the field on the page *Emergency contacts*, and the
start page of the portal lists the task *Please add the phone number of the emergency contact Robin Birch*. Saving the contacts
again requires the number; the e-mail address stays.

**A contact made from a person stays linked to it** (review 0.44, 8B; package 09): the other legal guardian, when a child got
exactly one legal guardian (the update links such contacts: a former legal guardian of the child with exactly the name of the
contact, else exactly one person with its e-mail address and name). Saving the contacts again keeps the link with the contact of
the same name or e-mail address. The **copy of the data** of that person lists where it is an emergency contact
(`emergency_contact_of`: child, name, relation, phone, e-mail address). When the person is **anonymised**, the contact is
removed from the child – it would name somebody who no longer exists – and the administration gets a notice (notice *Safety sheets*,
without the name of the anonymised person): *An emergency contact of Kim Ash was removed: the person was anonymised. Please ask
Alex Ash (legal guardian) for another one.*

Since package 02c the legal guardian also keeps the contacts **in the safety sheet itself**, as a numbered list: 1. itself
(fixed), then the contacts of the child and its own ones, with *Applies to all my children* to choose where a contact
belongs (shown with two or more children). The **relation** is a choice with suggestions (*legal guardian, grandparent,
relative, acquaintance, neighbour*) and free text – in the portal, on the person page and in the sheet; REST and MCP keep
sending a text. The e-mail address is optional; its help text says why it may be useful: *Only needed so that the person can
request access to their data (GDPR) without an ID document.* Details: [Forms – on the safety sheet](forms.md#on-the-safety-sheet-package-02c).

## Own login of a child

*Administration → Organisation → Children and legal guardians → Own login from age* (6 to 18, default **14**): from this age a
child may log in itself ([Login](login.md#children-and-the-minimum-age)).

- From the minimum age, its legal guardian gives the child an own login address in the portal, on the page of the child. The
  child gets a login mail at once; its first login confirms the address. The address must not be one another person already
  logs in with – a shared family address stays with the legal guardian.
- A child with an own login reads its forms, also the safety sheet, but does not change them. Registrations its legal guardian
  made it does not cancel, it does not change their answers and does not answer a place offered for them (its own registrations
  it still changes). The legal guardian keeps seeing and doing everything for it.
- Before the minimum age the child cannot log in, even with a login address. **The administration can allow it for one child**:
  *Allow the login before the minimum age* on the person page (*People – Edit*), with a warning that this differs from the global
  setting; *Withdraw the early login* logs the child out everywhere. Both are in the audit log. Legal guardians cannot allow it.
- The minimum age is reached on the birthday; a child without a date of birth counts as old enough.

Example: minimum age 14, Kim is 12. Alex cannot give Kim an own login address yet. The administration enters
`kim@example.org` as e-mail address of Kim and allows the early login: Kim logs in at 12. From the 14th birthday the exception no
longer matters.

## Switch "Use children and legal guardians"

*Administration → Global settings → Children and legal guardians* (administrators only), **on** by default. The installation
installation without the box *With children* ([templates](../operations/installation.md#templates)) switches it off. For a
club without children (e.g. historical re-enactment, allotment garden) Kasmin then is a plain club management. While it is
on, **Create children content** below it creates the safety sheet, membership types, automations and the camp with sibling
discount that an installation with children would have – only what is still missing.

| Area | While the switch is off |
|---|---|
| People | no sections *Legal guardian* and *Children* on the person page, no filters for them |
| Settings | *Own login from age*, *Guardianship ends at age* and the notes on the gender of a child are hidden (their values are kept) |
| Portal | no children, no *Add a child*; the start page shows the own registrations, data, invoices and expense claims; the own emergency contacts stay |
| Events | "registered by" offers only *the person* and *team only*; no sibling discount and no "counts as sibling"; group divisions have no sibling option; the waitlist flag *sibling* is not set |
| Automations | *Notice when a child reaches an age* plans nothing; *Start season* proposes no move to the next role (e.g. junior counsellor) |
| Mails | no choice "legal guardian / person / both" in templates and mailings – everything goes to the person |
| Import | rows with legal guardian columns are refused with a message |
| REST / MCP | setting or changing a legal guardian answers 422 "Children and legal guardians are not used" |
| Lists | contact columns show the person's own phone and e-mail (there are no legal guardians) |
| Forms | everybody fills in its own forms, the safety sheet included (see [Forms](forms.md#for-children-for-adults-or-for-everybody)); forms *for children* apply to nobody |

What stays: dates of birth and ages, age limits per role, birthday list, confirmations of participation, health questions
and confidential lists, waitlist, divisions, bus.

**Switching off** works only while nobody has a running legal guardian; otherwise the page (and the API) says how many links
still exist – end them first on the person pages. **Switching on** is always possible. Nothing is deleted; both changes
are in the audit log. REST: `GET/PATCH /settings` with `use_children` (scope `settings:write`), MCP `get_settings` /
`update_settings`.

## What 0.44 removed, and why

| Gone | Instead | Why |
|---|---|---|
| Several legal guardians per child, setting *Legal guardians per child (at most)* (`max_guardians`) | exactly one; the other legal guardian is an emergency contact | one person is responsible; no highest number, no exceptions |
| Choosing the paying legal guardian (*Pays*, *Pays from now on*, REST `PUT /people/{id}/payer`, MCP `set_payer`, `payer` and `legal_guardians` of a person in the API) | the legal guardian pays; the person has `legal_guardian` | nobody can make another person pay unseen (review 0.34, no. 38) |
| Invitations of further legal guardians in the portal, and their links | the administration changes the legal guardian | no access to a child by an invitation |
| Suggesting the other legal guardians when a child is added | – | there are none |
| Order of the legal guardians as emergency contacts | the legal guardian first, then the contacts in their order | one legal guardian has no order |
| Sharing answers "once per family" only between children with exactly the same legal guardians | shared between the children of the same legal guardian | that is the family now |
| Patchwork families across several legal guardians (everybody linked counts as one family) | a legal guardian and its children | the family follows from one link, not from a chain |
| Minors naming a legal guardian on a public form, who confirmed by mail (0.37) | every public form has a minimum age ([Registration](registration.md#minimum-age-of-public-forms)) | a stranger must never become the legal guardian of a child by a form |

## Upgrade to 0.44 (BREAKING)

The update makes sure that every child has one legal guardian (best effort, it never stops):

1. A child with **several** running legal guardians keeps its **paying** legal guardian (the one who paid until 0.43; if that
   one was no longer a legal guardian, the one linked first).
2. Each **other** legal guardian becomes an **emergency contact of the child**: its name, its first phone number, its first
   e-mail address and the relation "legal guardian". If the child already had a contact with this name and phone number,
   only the e-mail address is added.
3. The guardianship of the others **ends yesterday**. Their own person stays, with its login, its address, its own data and
   the children it is the only legal guardian of.
4. A **system notification** (shown to administrators in the admin interface and on *System → Status*) lists the children
   that were changed – "Kim Ash → Alex Ash (emergency contact: Robin Birch)" – with their number; above 100 children it says
   how many more there are.
5. Gone: the paying legal guardian of a child, the order of the legal guardians as emergency contacts, open invitations of
   further legal guardians and open confirmations of legal guardians named on public forms (their links lead nowhere), the
   setting *Legal guardians per child (at most)*.
6. Every existing public form gets a **minimum age**: the value of *Guardianship ends at age* (default 18).

Example: Kim had Alex (paying) and Robin as legal guardians; Sam had only Alex.

```
  before 0.44                         after the update
  Alex ──┬── Kim (Alex pays)          Alex ──┬── Kim       Kim's emergency contacts:
  Robin ─┘                                   └── Sam         Robin Birch, legal guardian,
  Alex ───── Sam                                              +43 …, robin@…
                                      Robin: own person, no children, still logs in
```

Invoices already issued stay as they are (Robin keeps the invoices and credits Robin paid). Afterwards: read the system
notification; where Robin should be the legal guardian instead, change it on Kim's page.

The upgrade from 0.33 to 0.34 converted the stored families into links between children and legal guardians; families,
the menu *Families*, the REST endpoints `/households` and the MCP tools `*_household*` were removed then.
