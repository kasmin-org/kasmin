# Groups

*People → Groups*. A person can be in any number of groups.

**Subgroups.** A group can be a *subgroup of* another one, as deep as you like. What that means is simple: **mailings** and address
labels of a group also go to its subgroups. **Nothing else** is passed on – no roles, no custom fields, no forms, no rules
([what groups decide](#several-groups-subgroups-and-what-groups-decide)). Leave the field empty for a group of its own.

```
 Groups                        Members
 ▾ Team                             12      a mailing to "Team" reaches
   ▾ Kitchen                         4      Team + Kitchen + Washing up + Medical
       Washing up                    2
     Medical                         3
   Board                             5
```

The list shows the groups as this tree, in alphabetical order on every level; the arrow opens and closes a branch, *Close all* and
*Open all* do it for all of them. As soon as you search or sort by another column, every group stands alone with the groups above it
(*Team › Kitchen › Washing up*) – as in every field where a group is chosen. The export of the list has all groups and the column
*Subgroup of*. A group can never be a subgroup of itself or of one of its own subgroups. When a group is deleted, its subgroups stay
as groups of their own.

| Kind | Members |
|---|---|
| By hand | added and removed on the page of the group, by imports, public forms or after payments. A group by hand can also give its members **roles** (see [Roles](roles.md#roles-through-groups)); its members are then changed only by administrators |
| By rules | people who fit the [rules](#rules): age, membership (running today: begun and not ended, see [Memberships](memberships.md)), role (also through a group), member of another group, number of past events, the [newsletter](newsletter.md#people-who-only-get-the-newsletter) (subscribed, or newsletter only), a [custom field](person-fields.md). With an event, the age counts at that event and only events of its series are counted |
| Participants of an event | by status and role |

Groups by rules and of events follow every change of their people **at once** (see
[When groups with rules are recalculated](#when-groups-with-rules-are-recalculated)); in addition they are recalculated every
hour, when they are saved, with *Recalculate*, and before every mailing. A group without rules has no members. Memberships are
ended and not deleted, so the history shows who was in a group, when and why.

The list shows how many people joined and left in the last 30 days.

### Rules

*People must fit* says whether **all** rules have to be met (AND) or **at least one** (OR); *Not* turns a rule round: whoever does
not meet it fits. Another field empties the values of the rule, so nothing of the old one is left.

**Blocks** put several rules together, like brackets. *Add block* adds one with its own *all* or *at least one* and its own *Not*;
a block can hold further blocks, at most three levels in all.

```
 People must fit: all rules (AND)
   Age                from 18
   Block: at least one rule (OR)
     Role             Team
     Member of group  Kitchen

 In words:  Age from 18 AND (Role Team OR Group Kitchen)
 23 people fit at the moment.
```

Below the rules stand the same rules **in words**, and how many people they fit **before you save**. A block without rules says
nothing and is not saved.

### Rules on custom fields

A rule *Custom field* checks a [custom field](person-fields.md) of the person:

| Condition | Fits when | Example |
|---|---|---|
| has a value | the field is filled | *Member number* has a value = everybody with a number |
| is | the value is the given one (upper and lower case do not count). For a choice you pick it from a list; when the person has chosen several, one of them is enough | *Rank* is *Corporal* |
| contains | the text contains the given part | *Plot* contains *B-* |
| from … to | numbers and dates within the limits; one side may stay empty; dates also relative: `today`, `today+30`, `today-7` | *First aid course until* from `today` to `today+60` |

Whoever may not see the field (e.g. health data) only sees that there is such a rule, and cannot change the rules of the group. The
audit log does not have the value either.

**Example:** the group "First aid course runs out" with the rule *First aid course until* from `today` to `today+60`
always holds who has to renew within two months – recalculated every hour, so a mailing to the group goes to the right
people. A rule on a choice remembers the choice, not its label: when *Corporal* is renamed, the group stays right. When the choice was
deleted, the rule fits nobody, also with *Not*, and the sentence in words says so. Combined with *Not* and *Member number has a value* a
rule finds members without a number. Only fields the user may
see can be chosen (a group would otherwise tell who has which value). A field that is deleted or switched off fits nobody, also
with *Not* and inside a block with *Not*: otherwise switching a field off would put everybody into the group. The
same rules are the conditions of own automations. REST and MCP: see [API](api.md#groups).

## When groups with rules are recalculated

A group with rules (and a group of an event) is recalculated for a person **at once** when something changes that a
rule reads – on every way: the person page, a list or mass action, the portal, a public form, a form that writes into a
custom field, REST and MCP, the import, payments and automations.

| Change | Examples |
|---|---|
| data of the person | birth date (rule *Age*), the person is anonymised (leaves every group) |
| values of [custom fields](person-fields.md) | changed on the person page, in the portal, through a form, REST/MCP or the import |
| memberships | added, changed, ended or deleted (rule *Membership*) |
| registrations | registered, status changed, cancelled (groups of events, rule *Past events*) |
| newsletter | subscribed or unsubscribed |
| roles | a role of the person; a role given to or taken from a group kept by hand (all its members) |
| groups | joining or leaving a group – by hand, mass action, import, public form, payment, waitlist or automation; deleting a group (rule *Member of group*) |
| merging duplicates | the kept person, with everything it took over |

**How it works.** Every such change only *notes* the person. At the end – after the action on the page (so the page already
shows the new groups), after the response of REST and MCP, at the end of a command or a call of the cron job – the groups
with rules are recalculated for the noted people only, and only after the database has saved the change: a change that fails
and is rolled back moves nobody.

```
 change ──► note the person ──► … further changes in the same request …
                                                     │
                       end of the action / request   ▼   (after the commit)
         ┌─────────────────────────────────────────────────────────────────┐
         │ for 200 people at a time: every group with rules, in its order  │
         │   joins and leaves run the automations of the group at once     │
         └─────────────────────────────────────────────────────────────────┘
                                                     │ an automation changed people again
                                                     ▼
                                   once more for them (at most 3 rounds)
```

**Automations that keep triggering each other** – e.g. *joins R → put into M* and *leaves R → remove from M* with R = "not in
group M" – would move a person back and forth for ever. After 3 rounds the recalculation stops and leaves the rest to the
**normal hourly run** of the cron job (which again stops after 3 rounds), not to its next call: such a mistake in the settings
runs the automations and sends their mails at most once an hour, not every 5 minutes.

```
 round 1: joins R ─► into M     round 2: leaves R ─► out of M     round 3: joins R ─► into M
 round 4: stop – the hourly run goes on (at 11:00, 12:00 …; a cron call at 10:05 does nothing for it)
```

**Groups that depend on others** ("Member of group" of a group with rules) come after the groups they name, whatever order they
were made in – one change is enough for the whole chain:

```
 Adults (age ≥ 18) ─┐
                    ├──► Adult team (Adults + Team) ──► Adult team with car (Adult team + field "Car" has a value)
 Team (by hand) ────┘

 Kim's birth date is corrected from 2015 to 1990:
   Adults ✓ joined ─► Adult team ✓ joined ─► Adult team with car ✓ joined   (one save, one recalculation)
```

Groups that name each other (A needs B, B needs A) are recalculated once each, in the order of their numbers, never in a
circle; the next change or the hourly run catches up. A rule on a [custom field](person-fields.md) that is only for some groups
depends on these groups in the same way – only the values of their members count –, so it comes after them as well.

**Many changes at once** – an import, an invoice run, participants taken over, a mass action – are recalculated **once at the end**
of the request for all the people they changed, not row by row. The import works in blocks of about 20 seconds; each block
recalculates the people it imported at its end. Automations of the groups ("joins the group", "leaves the group") run as for
every other change – also after an import, which itself runs without automations.

**Time limit.** A request at a web hoster may take 30 seconds. The recalculation at its end takes **at most 5 seconds**; who is
left is handed to the cron job: its hourly recalculation of all groups then runs at its **next call** (normally within a few
minutes), not only in the next hour. Within a call of the cron job the recalculation never goes beyond the time budget of the
call. Measured with 128 MB and 30 s (the webhoster suite, SQLite, 4,000 people, three groups with
rules):

| Situation | Time | Peak memory | Recalculated in the request |
|---|---:|---:|---|
| mass action, 200 people changed | 0.2 s | 21 MB | all 200 |
| 4,000 people changed, nobody joins or leaves | 5.0 s | 21 MB | all 4,000 |
| 4,000 people changed, all 1,107 memberships made anew | 5.1 s | 21 MB | 2,000 – the other 2,000 by the next call of the cron job (6.9 s) |
| import of 2,000 people (6 requests, three groups with rules) | 23 s per request: 20 s import + about 3 s groups | 46 MB | all, nothing left for the cron job |
| hourly run of all groups, 4,000 people | 4.8 s (8.6 s the first time) | 24 MB | – |

Roughly 1–2.5 ms per person and three groups with rules; more groups take longer in proportion.

**What the hourly run still does.** Some things change without anybody changing anything: a birthday (rule *Age*), a
membership or role that begins or ends on a date, a date rule like `today+30`, an event that ends (rule *Number of past
events*). Changed rules of a group, switched off or deleted custom fields and changed dates of events also wait for it (a
group is recalculated when it is saved). And it is the safety net for anything else – every hour all groups with rules are
recalculated for everybody, as before.

## Several groups, subgroups and what groups decide

A person can be in **any number of groups at the same time**, and every membership counts on its own: Alex can be in *Team*,
*Team holiday camp*, *Board* and the group by rules *Adults* at once. Everything a group decides is decided for each of its
members, whatever other groups they are in:

| A group decides … | for a person in several groups | for members of a subgroup |
|---|---|---|
| **roles** (groups kept by hand, see [Roles](roles.md#several-groups-and-subgroups)) | the roles of **all** their groups together | **nothing** – a subgroup does not pass on the roles of its parent group |
| **custom fields** for the group ([Custom fields](person-fields.md#15-for-some-people-only-fields-for-groups)) | the field is shown when the person is in **at least one** of the groups of the field | not shown, unless the subgroup is chosen as well |
| **person forms** for the group ([Forms](forms.md#only-for-members-of-some-groups)) | the form applies when the person is in at least one of its groups | does not apply, unless the subgroup is chosen as well |
| the rule *Member of group* of another group or of an automation | fits when the person is in that group | does not fit |
| **mailings** to the group | one mail per person, even when it is in several of the groups | **included** – a mailing to a group also goes to its subgroups |

**Example:** the group *Team* (kept by hand) gives the role *Team*; its subgroup *Team holiday camp* (kept by hand) gives
the role *Leader – only for "Holiday camp 2027"*:

```
 Team                         ── role Team
 └─ Team holiday camp          ── role Leader (Holiday camp 2027)

            member of                        roles                                    a mailing to "Team" reaches
 Alex       Team, Team holiday camp           Team + Leader (holiday camp)         yes
 Bo         Team holiday camp                 Leader (holiday camp) – NOT role Team yes (subgroup)
 Cleo       Team                             Team                                     yes
```

Bo is only in the subgroup and therefore gets only its role. If Bo shall have the role *Team* too, add Bo to the group *Team* as
well (or give *Team holiday camp* the role *Team* too). This is on purpose: who gets which rights is always visible on the group that
gives them, and moving a group under another one never hands out rights by itself.

## Deleting a group

*Delete* on the page of a group (or several at once in the list). Its members leave it; groups with the rule *Member of group*
follow at once, and a group with roles takes these roles from its members (only administrators delete such a group).

A group that [custom fields](person-fields.md#15-for-some-people-only-fields-for-groups) or
[person forms](forms.md#only-for-members-of-some-groups) are "only for" **can be deleted as well**: it **drops out
of their setting**. The dialog says which fields and forms, with a link to this page. A field or form whose **last** group it
was **applies to everybody** from then on – check it before, if it shall stay for some people only:

```
 Delete the group "Team"?

 The group "Team" is used by these custom fields and forms ("only for members of chosen groups").
 It drops out of their setting:
 - Custom field "Hoodie size" – its last group: it then applies to everybody
 - Custom field "Knife course"
 - Form "Event info sheet" – its last group: it then applies to everybody
```

| Before | After deleting "Team" |
|---|---|
| *Hoodie size* only for Team | *Hoodie size* for **everybody** |
| *Knife course* only for Team, Kitchen | *Knife course* only for Kitchen |
| form *Event info sheet* only for Team | *Event info sheet* for **everybody** |

The stored values stay; for everybody a field now shows them, and groups with rules on the field take them into account at
once. Each change is in the audit log (the field, the form and the
group). Through REST and MCP the same list comes as answer `409` until the deletion is confirmed (see
[API](api.md#groups)).

## Waitlists of groups

Groups by hand can have a **waitlist** and a number of places, e.g. for future junior counsellors. People are listed by the team; the
order is the one of events: priority first, then the date ([Waitlist](events.md#waitlist)). The automation *Offer free places in groups* (off by default) or the team offers
a place until a deadline; legal guardians accept or decline in the portal. A person can be on several waitlists.

## Choosing people in forms

Wherever a form asks for a person (payer of an invoice, expense claim, participant, member of a group, legal
guardian, organiser, single recipients of a mailing …), the same field **Choose people** opens:

- **Without typing**, the list appears at once: the **groups by hand** as headings, their people below in alphabetical
  order, and **No group** at the end. A person in two groups appears in both; once chosen, it is ticked everywhere. Large
  groups show 20 people first, then *show N more …*.
- **Typing** gives a flat list of hits: every person once, its groups in grey behind it ("Board, Counsellors"), the found part
  of the name underlined. Several words narrow the search ("ann mai" finds Anna Maier); the e-mail address is searched as
  well.
- **Choosing several people** (e.g. single recipients of a mailing): a click on a group heading takes all its people, each
  one removable afterwards. On top are the **events** (running, coming and those of the last 12 months; older ones by the
  search) with the number of participants: a click takes all participants, the arrow shows them by **status** (registered,
  waitlist …) and by the **groups of the event** (rooms, duties, small groups). This is a fixed list of the moment of the
  click.
- Keyboard: arrow down opens the list and moves through it, Enter chooses, Escape closes. Screen readers announce what was
  added or removed.

The field lists only people your role may see; groups and events without any of them do not appear, and the numbers count
only these people. [Technical details →](../operations/person-picker.md)
