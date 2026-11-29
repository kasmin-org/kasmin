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

## Waitlists of groups

Groups by hand can have a **waitlist** and a number of places, e.g. for future junior counsellors. People are listed by the team; the
order works like for events (see [Events](events.md)). The automation *Offer free places in groups* (off by default) or the team offers
a place until a deadline; legal guardians accept or decline in the portal. A person can be on several waitlists.
