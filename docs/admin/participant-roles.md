# Participant roles

*Events → edit event → Roles, places and age limits.* Everybody who takes part in an event takes part **in a role**. A role
has a **free name** – *Child*, *Vision seeker*, *Supporter*, *Rider*, *On foot*, *Kitchen* –, and an event has as many roles as
it needs, each with its own price, places and age limits. Since version 0.38 the roles are no longer the four fixed ones of
earlier versions; those four are **templates** now.

```
Event "Vision quest 2027"
 ├─ Vision seekers   participant · registers itself · 18+ · 450.00 · 12 places · member discount 20.00
 ├─ Supporters       care        · registers itself · 18+ · 200.00 ·  6 places
 └─ Team             team        · only the team    ·       0.00
```

## What a role has

| Field | Meaning |
|---|---|
| **Template** (new roles only) | fills in name, kind, *Registered by* and *Counts as sibling* like the roles of earlier versions: *Child*, *Junior counsellor*, *Team*, *Guest*. Everything can be changed afterwards. While *Use children and legal guardians* is off, *Child* and *Junior counsellor* (registered by the legal guardian) are not offered. |
| **Name** | free, at most 100 characters, unique within the event (regardless of upper and lower case). Shown in the portal, on the public page, in lists, mails (`{{ registration.role }}`), invoices and the API. |
| **Kind of role** | *Participant*, *Care* or *Team* – what Kasmin does with the role, see below. |
| **Places**, **reserve places** | as before: empty = unlimited; the waitlist starts when the bookable places (places − reserve places) are taken. |
| **Minimum and maximum age** | at the start of the event or at its reference date. |
| **Registered by** | *legal guardians* (children), *the person* (adults register themselves) or *team only*. While *Use children and legal guardians* is off, only *the person* and *team only*. |
| **Price**, **role discount**, **member discount** | the price of the role; a role discount replaces the sibling discount ([Invoices](invoices.md)); the member discount is for members with an open-ended membership ([Invoices → Member discount](invoices.md#member-discount)). |
| **Counts as sibling** | whether the role counts for the sibling discount (only with children and legal guardians). |
| **Waitlist order**, **questions** | per role, as before. |
| **Membership for the duration** | who is no member on the first day becomes a member of this type for the duration of the event ([Membership for the duration of an event](event-memberships.md)). |

The order of the roles in the form is the order everywhere (drag the roles to change it). A role that has registrations
cannot be removed – the delete button is not shown, and the API refuses it.

## The kinds: what depends on them

Earlier versions recognised the fixed roles by their names (*staff* and *junior counsellor* belonged to the team, *child* was
the role of the selection, …). Now the **kind** decides, whatever the name:

| | Participant | Care | Team |
|---|:-:|:-:|:-:|
| Access to the event with a role for *own events only* ([Roles](roles.md)) | – | ✓ | ✓ |
| Suggested for flat rates of the event ([Expense claims](expenses.md)) | – | ✓ | ✓ |
| Divisions into **groups**: divided by default | ✓ | ✓ | – |
| Divisions into **rooms** and **duties**: divided by default | ✓ | – | – |
| Spread first in divisions (one per group before a second one) | – | ✓ | ✓ |
| Counted as events in the series for the round *Selection* | ✓ | – | – |
| Statistics: the default *All roles of the kind participant* | ✓ | – | – |

Further properties of a role decide the rest:

- **Sibling discount** – *Counts as sibling* (not the name).
- **Who pays** – *Registered by*: who is registered by legal guardians and is a minor is paid for by its legal guardian;
  everybody else pays itself ([Children and their legal guardian](families.md)).
- **Bus** – without a date of birth, who is registered by legal guardians counts as a minor.
- **Registration rounds**, **waitlist**, **reserve places**, **questions** and **prices by age or date** belong to one role
  of the event, chosen by its name.

## The same role across a series

Every role has an **internal key** that is never shown. Copies of an event, event templates and the wizard of a new season keep
it, so Kasmin knows that *Vision seekers* of 2028 is the role *Vision seekers* of 2027 – even after it was renamed:

```
Vision quest 2027             copy / template            Vision quest 2028
  Vision seekers  ─────────── same role ───────────────▶   Vision seekers (renamed to "Seekers": still the same role)
  Supporters      ─────────── same role ───────────────▶   Supporters
```

This is what the round *Returning participants* (who was in this role at the previous event of the series), the automation
*Start season* (role and next role), the group rule *Number of past events* (in a role) and own automations (*roles*) use.
A **new** role takes the key of a role with the **same name** in another event or template – or of a template (*Child*,
*Team*, …) – so roles of the same name are the same role, also when they were added by hand.

Where a role is chosen for all events (automations, groups by rules), the choice lists every role Kasmin knows: the templates
and the roles of all events and event templates, each once with its newest name.

## Portal and public pages

- The portal offers **every role that fits** (age and who registers): when two roles of an event fit, both appear, each with
  its name – e.g. *Vision quest 2027 · Vision seekers* and *Vision quest 2027 · Supporters*. The registration page names the
  role.
- **One role per event**: who registers in the portal or in a public form takes one role of an event. A
  second registration of the same person in another role is refused (*This person is already registered for this event.*) as
  long as the first is not cancelled – no second place, invoice line or membership fee. The team can register somebody in a
  second role on purpose (*Register* in the list of participants, REST/MCP).
- The public page of an event lists the roles that can register (not *team only*) with name, ages and price.
- A public form of the kind *Event* registers in one role of its event (chosen in the form).

## Installations of earlier versions

The update to 0.38 names the roles of every event and template in the language of the installation and gives them their kind:

| Role before | Name (German / English) | Kind |
|---|---|---|
| child | Kind / Child | Participant |
| junior_counsellor | Nachwuchs-Betreuung / Junior counsellor | Care |
| staff | Team / Team | Team |
| guest | Gast / Guest | Participant |

Everything else stays as it was: prices, places, rounds, the automation *Start season* and the registrations keep their role.

With the removal of the guest invitations the switch *Guests register in this role* is gone (on existing installations together
with its value). The role *Guest* stays an ordinary role of the kind *Participant*, e.g. for external guests who register
through a public form ([Adults and guests](registration.md#adults-and-guests)).

## REST API and MCP

- An event (`GET /events/{id}`, `GET /event-templates`) lists its roles with `id`, `name`, `kind` (`participant`, `care`,
  `team`), `capacity`, `reserve_places`, `occupied`, `bookable_left`, `waitlist`, `min_age`, `max_age`, `price`,
  `role_discount`, `member_discount`, `member_discount_percent`, `registered_by`, `counts_as_sibling`, `waitlist_order`,
  `registration_form` and `event_membership_type`.
- `POST /events` and `PATCH /events/{id}` take `roles` as in the form: an item with `id` changes that role (also its name), an
  item with `name` changes the role of that name or adds it; roles that are not listed are removed (422 if they have
  registrations). For older clients `role` may name a template key (`child`, `junior_counsellor`, `staff`, `guest`): a new role
  then starts from that template. Two roles of one name, an unknown `id` or a new role without a name
  answer 422.
- Everywhere else a role is given by its **id or exact name** within the event – `role` of registrations, offers, released
  reserve places, prices (`prices.*.role`, also a role of the same request), rounds, lists, divisions (`options.roles`) and the
  statistics (there also `participants` and `all`). Participations, prices, rounds, divisions, public forms and the dashboard
  answer with `role` (the name) and `role_id`.
- Automations (`trigger_config.roles`, `config.role`, `config.next_role`, `config.target.roles`) and groups (`filter.roles` of a
  group of an event – there the roles of its event –, the rule `events`) take roles by their exact name (or the old keys) and
  answer with names.
- MCP: the same fields in `create_event`, `update_event`, `register_participant`, `offer_place`, `release_reserve_places`,
  `list_participants`, `get_event_list`, `save_registration_rounds`, `create_division`, `get_statistics` and
  `get_age_group_members`.

**Breaking (0.38):** roles no longer answer with `role` = `child` etc.: the event lists `id` and `name`, participations,
webhooks (`participation.*`) and lists name the role by its name.
