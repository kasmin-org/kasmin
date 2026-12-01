# Groups

*People → Groups*. A person can be in any number of groups; a group can belong to another one, and mailings to a group include its
subgroups.

| Kind | Members |
|---|---|
| By hand | added and removed on the page of the group, by imports, public forms or after payments. A group by hand can also give its members **roles** (see [Roles](roles.md#roles-through-groups)); its members are then changed only by administrators |
| By rules | people who fit all rules (or at least one): age, membership (running today: begun and not ended, see [Memberships](memberships.md)), role (also through a group), member of another group, number of past events, a [custom field](person-fields.md); every rule can be turned around with *Not*. With an event, the age counts at that event and only events of its series are counted |
| Participants of an event | by status and role |

Groups by rules and of events are recalculated every hour, when they are saved, with *Recalculate*, and before every mailing. A group
without rules has no members. Memberships are ended and not deleted, so the history shows who was in a group, when and why.

The list shows how many people joined and left in the last 30 days.

### Rules on custom fields

A rule *Custom field* checks a [custom field](person-fields.md) of the person:

| Condition | Fits when | Example |
|---|---|---|
| has a value | the field is filled | *Member number* has a value = everybody with a number |
| is | the value is the given one (upper and lower case do not count; several choices: one of them) | *Rank* is *Corporal* |
| contains | the text contains the given part | *Plot* contains *B-* |
| from … to | numbers and dates within the limits; one side may stay empty; dates also relative: `today`, `today+30`, `today-7` | *First aid course until* from `today` to `today+60` |

**Example:** the group "First aid course runs out" with the rule *First aid course until* from `today` to `today+60`
always holds who has to renew within two months – recalculated every hour, so a mailing to the group goes to the right
people. Combined with *Not* and *Member number has a value* it finds members without a number. Only fields the user may
see can be chosen (a group would otherwise tell who has which value); a field that is switched off fits nobody. The
same rules are the conditions of own automations. REST and MCP: see [API](api.md#groups).

## Several groups, subgroups and what groups decide

A person can be in **any number of groups at the same time**, and every membership counts on its own: Alex can be in *Team*,
*Team summer camp*, *Board* and the group by rules *Adults* at once. Everything a group decides is decided for each of its
members, whatever other groups they are in:

| A group decides … | for a person in several groups | for members of a subgroup |
|---|---|---|
| **roles** (groups kept by hand, see [Roles](roles.md#several-groups-and-subgroups)) | the roles of **all** their groups together | **nothing** – a subgroup does not pass on the roles of its parent group |
| **custom fields** for the group ([Custom fields](person-fields.md#15-for-some-people-only-fields-for-groups)) | the field is shown when the person is in **at least one** of the groups of the field | not shown, unless the subgroup is chosen as well |
| **person forms** for the group ([Forms](forms.md#only-for-members-of-some-groups)) | the form applies when the person is in at least one of its groups | does not apply, unless the subgroup is chosen as well |
| the rule *Member of group* of another group or of an automation | fits when the person is in that group | does not fit |
| **mailings** to the group | one mail per person, even when it is in several of the groups | **included** – a mailing to a group also goes to its subgroups |

**Example:** the group *Team* (kept by hand) gives the role *Counsellor*; its subgroup *Team summer camp* (kept by hand) gives
the role *Camp leader – only for "Summer camp 2027"*:

```
 Team                         ── role Counsellor
 └─ Team summer camp          ── role Camp leader (Summer camp 2027)

            member of                        roles                                    a mailing to "Team" reaches
 Alex       Team, Team summer camp           Counsellor + Camp leader (summer camp)   yes
 Bo         Team summer camp                 Camp leader (summer camp) – NOT Counsellor yes (subgroup)
 Cleo       Team                             Counsellor                               yes
```

Bo is only in the subgroup and therefore gets only its role. If Bo shall be a counsellor too, add Bo to *Team* as well (or give
*Team summer camp* the role *Counsellor* too). This is on purpose: who gets which rights is always visible on the group that
gives them, and moving a group under another one never hands out rights by itself.

A group that a custom field or a person form is for **cannot be deleted** (the button is missing) until it is taken out of
the field or form – otherwise a safety sheet for "Children" would silently apply to nobody.

## Waitlists of groups

Groups by hand can have a **waitlist** and a number of places, e.g. for future junior counsellors. People are listed by the team; the
order works like for events (see [Events](events.md)). The automation *Offer free places in groups* (off by default) or the team offers
a place until a deadline; legal guardians accept or decline in the portal. A person can be on several waitlists.
