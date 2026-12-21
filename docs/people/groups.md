# Groups

## What is it for?

*People → Groups* puts together people you want to address or evaluate together: the choir, the kitchen team, all the young
members. A person can be in any number of groups. A group gives **no rights**; [roles](../administration/roles.md) do that.

## When do I use it, when something else?

| You want to … | Use … |
|---|---|
| put people together, for example for a mailing | a group |
| know who is a member and invoice fees | [Memberships](memberships.md) |
| store a detail for every person (plot, rank) | a [custom field](person-fields.md) |

[Terms](../getting-started/terms.md) explains the difference. There are three kinds of groups:

| Kind | Who is in |
|---|---|
| *By hand* | whom you add, also through imports, public forms or paid instalments |
| *By rules* | whoever fits the [rules](#rules), such as age, membership, role or a custom field |
| *Participants of an event* | the registered people of an event, by status and role |

## Example

Sportverein Beispieltal wants to remind the youth about training. It creates the group *Youth* *by rules*: *Age* up to 17 and
*Membership* *Regular member*. Under the rules it reads "23 people fit at the moment". When Lena turns 18 she leaves the group by
herself; whoever joins is in at once. A mailing to *Youth* always reaches the right people.

## How it works

### Create a group

1. *People → Groups*, **Create group**.
2. Enter the *Name* and choose the *Kind*. For *Participants of an event* choose the event, the statuses and the role.
3. Save. For a group by hand, add people on the page of the group with **Add person**; **Remove** takes them out. For many at once:
   tick them in the list of people and use *Add to a group* ([People](people.md)).

<a id="rules"></a>

### Set up a group by rules

1. Choose the kind *By rules*. In the block *Rules* choose under *People must fit* **all rules (AND)** or **at least one rule (OR)**.
2. **Add rule**: *Age*, *Membership*, *Years of membership*, *Role*, *Member of group*, *Past events*, *Newsletter* or *Custom field*.
   *Not* turns a rule around.
3. **Add block** groups rules like a bracket, up to three levels deep.
4. Under the rules the same rules stand **in words**, with how many people fit at the moment, **before you save**.

```text
 People must fit: all rules (AND)
   Age                    from 18
   Block: at least one rule (OR)
     Role                 Team
     Member of group      Kitchen
 In words: Age from 18 AND (Role Team OR Group Kitchen) · 23 people fit at the moment.
```

### Rules on custom fields

A rule *Custom field* checks a [custom field](person-fields.md):

| Condition | Fits when |
|---|---|
| *has a value* | the field is filled (with *Not*: who has none) |
| *is* | the value equals the given one; with several choices one is enough |
| *contains* | the text contains the part |
| *from … to* | number or date within the limits; one side may be empty; dates also `today`, `today+30`, `today-7` |

Example: the group "First aid course expires" with *First aid course until* from `today` to `today+60` always contains whoever has to renew
in the next two months. A deleted or switched-off field fits nobody. Only fields you may see can be chosen.

### Create subgroups

Choose the parent under *Subgroup of*. A **mailing to the group also reaches its subgroups**; otherwise nothing is passed on: no rules, no forms,
no fields. The list shows the groups as a tree (*Expand all*, *Collapse all*). If the parent is deleted, the subgroups stay as groups of their own.

### Waitlist of a group

For a group by hand switch on *Waitlist* and enter the places, for example for future helpers. The team puts people on the list (order:
priority first, then date, as for [events](../events/registration.md)) and uses **Offer a place** to offer a place until a deadline; the
automation *Offer free places in groups* (default off) can do it too. Legal guardians accept or decline in the portal.

## When groups with rules are recalculated

A group by rules (and one of an event) follows every change **at once**: date of birth, custom field, membership, registration, newsletter, role or
change of group, by any way (page of the person, portal, form, import, payment, automation, interface). In addition Kasmin recalculates **every hour**,
when the group is saved, with **Recalculate** and before every mailing. Time passing needs it: a birthday, a date like `today+30`, a membership that begins on
a day. After an import or a large invoice run the rest can take a few minutes. Groups that depend on other groups come after them. If automations trigger each other in a circle,
Kasmin stops after three rounds and leaves the rest to the hourly run.

## Several groups and what they decide

Every membership of a group counts by itself. A person in several groups gets a mailing only once. A person form "only for selected groups"
([Forms](../events/forms.md#only-for-members-of-some-groups)) applies if the person is in at least one of these groups; subgroups do not count for that.

## Deleting a group

*People → Groups*, open the group, **Delete** (several at once in the list). The members leave the group; groups with the rule *Member of group* follow at once.

If the group is used by a [person form](../events/forms.md#only-for-members-of-some-groups) "only for selected groups", the dialog says so: it drops out of that
setting. If it was the **last** group, **the form then applies to everybody**; change it first if it is to stay limited. Saved answers stay.

## Choosing people in forms

Wherever Kasmin asks for a person (paying person, participants, recipients of a mailing …) the same field opens: without input it shows the groups by hand as
headings with their people, while typing a list of hits. Several words narrow it down ("ann mai" finds Anna Maier); first name, last name and e-mail address are searched.
When you choose several people, a click on a group or an event takes all its people at that moment. The field shows only people your role may see.
A mailing to a *group*, in contrast, picks its recipients when it is sent ([Mailings](../communication/mailings.md)).

## Typical mistakes

- **A person is missing from the group by rules.** Check the rules "in words", whether *AND* or *OR* is chosen, and whether a custom field is still active.
- **The group cannot be filled by hand.** Only groups by hand take people; Kasmin calculates groups by rules and groups of an event.
- **The import refuses a row:** it names a group by rules. See [Importing](import.md#groups-with-rules-in-the-column-groups).

## Related topics

- [People](people.md)
- [Memberships](memberships.md)
- [Custom fields](person-fields.md)
- [Mailings](../communication/mailings.md)
- [Automations](../administration/automations.md)
