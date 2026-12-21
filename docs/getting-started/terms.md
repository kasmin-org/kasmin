# Terms: group, membership type or custom field?

## What is it for?

Kasmin has three ways to record something about a person. They look alike but do different things. If you pick the right
one at the start, you save yourself rearranging later.

- A **membership type** says *in which way* somebody is a member, from a first to a last day, usually with a fee.
  Examples: *Erwachsene* (adults), *Jugend* (youth), *Ehrenmitglied* (honorary member).
- A **group** collects people to whom you write together, to whom you give access, or whom you evaluate together.
  Examples: *Tennis*, *Vorstand* (board), *Klasse 3b*.
- A **custom field** is an extra detail about one single person, like an entry on their index card. Examples:
  *Instrument*, *Parzellennummer* (plot number), *Mitgliedsnummer* (member number).

## When do I take which?

| Your question | Take | Because |
|---|---|---|
| Who pays a membership fee? Since when is somebody a member? | Membership type | only memberships have a fee, a joining date and a leaving date |
| Who should get this mail? Whom do I evaluate together? | Group | mailings and evaluations are addressed to groups |
| What should be on the index card of the person? | Custom field | it belongs to one person, not to a set |

Three notes:

- A person has **at most one** membership on any day. They can be in **any number** of groups.
- A group can take people **by hand**, **by rules** (age, membership, a custom field …) or from the **participants of an
  event**. By rules it stays up to date by itself.
- What somebody *may do* in Kasmin is set by [roles](../administration/roles.md), not by a group.

## Example

In the **Musikverein Musterdorf**, Anna Berger plays the clarinet and has been an ordinary member since 2019.

- Membership type: *Erwachsene* – the fee of 25.00 € and the joining date follow from it.
- Group: *Klarinetten* – with it the register leader reaches all clarinet players with one mail. The group *Aktive*
  fills itself by the rule "membership is *Erwachsene*".
- Custom field: *Instrument* with the value *Klarinette in B* – with it the club can later find everybody who plays a
  certain instrument.

In the **Kleingartenverein Sonnenwiese** the plot number is a custom field because it belongs to one person only. Whoever
leases a plot is *Pächter:in* – a membership type with a fee of 120.00 €.

## Typical mistakes

- **Creating a board function as a membership type.** Chairman or treasurer is no kind of membership. Take a group
  *Vorstand*, and a role for the rights in Kasmin.
- **Keeping the group "Mitglieder" by hand.** It gets out of date. Take a group by rules that follows the membership.
- **Writing health data into a custom field.** Fields are not stored encrypted. Allergies and medication belong in a
  [form](../events/forms.md).

## Related topics

- [Memberships](../people/memberships.md)
- [Groups](../people/groups.md)
- [Custom fields](../people/person-fields.md)
- [Roles](../administration/roles.md)
- [Example clubs](example-clubs.md)
