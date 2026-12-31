# Children and legal guardians

## What is it for?

Every child in Kasmin has **exactly one legal guardian**. The guardian registers the child, pays for it, changes its data and health
form and sees all that in the portal. The other mother or father is an **emergency contact** of the child, without access to the child. Kasmin does
not store families: a family is a legal guardian with their children.

## When do I use it, when something else?

- **A club with children** (parents' association, holiday camp, youth sport): this page.
- **A club with adults only:** switch [everything about children off](#switch-use-children-and-legal-guardians).
- **A second person for emergencies:** an [emergency contact](#emergency-contacts), not a second legal guardian.
- **Invoices for a child to somebody else:** change the legal guardian.

```text
  Petra Lindner ──┬── Tim (12)     Petra registers, pays, changes data and sees both in the portal.
  (legal          └── Nele (9)
   guardian)
  Georg Lindner ··· emergency contact of Tim and Nele: name, phone, e-mail – no access, no invoices
```

## Example

In the Elternverein Volksschule Musterstadt Petra Lindner registers her children Tim and Nele for the summer party in the portal.
Both registrations are on **one** invoice to Petra. Georg, the father, becomes emergency contact of both children and can be reached in an emergency.

## How it works

### Set the legal guardian

- **In the portal:** whoever adds a child (*Add a child*) is its legal guardian.
- **In the administration:** *People → People*, open the child, section *Legal guardian*, **Set the legal guardian**. On the page of an adult,
  **Add child** (section *Children*) links a person without a legal guardian as a child.
- **In the import:** the first legal guardian of a row (see [Importing](import.md)).

These rules always hold: a child has at most one running legal guardian. Nobody is their own legal guardian. Whoever is 18 or older has none; on the **18th birthday the
guardianship ends by itself**, and both are notified. Until then the guardians also see the registrations that the child made itself with its own login.
Only administrators make themselves the legal guardian of a child.

### Change the legal guardian

<a id="changing-the-legal-guardian"></a>Only the administration changes it, not the parents in the portal. On the page of the child, section *Legal guardian*,
**Change the legal guardian**, choose the new person, confirm. Then:

1. The guardianship of the previous person ends **yesterday**, the new one applies **from today**. Both people stay.
2. The child and its **future** invoices go to the new person. **Invoices already issued stay** with the previous one, with their payments and credits.
3. From today the new person sees the child in the portal, the previous one no longer does.
4. The change is in the audit log.

If the previous person should stay reachable in an emergency, enter them as an [emergency contact](#emergency-contacts) of the child. **End guardianship** ends it
altogether; the child then pays itself until it has a legal guardian again.

### Change an address

Every person has an address of their own; it stands on the invoices that the person pays. A child added in the portal gets the address of
its legal guardian, afterwards every address is changed by itself: in the portal under *My data* and on the page of the child, in the administration with *Edit*.

### Emergency contacts

The legal guardian is automatically the first emergency contact of their children. Further contacts have name, relationship, phone number
(required) and, if you like, an e-mail address. A person can have up to ten.

- Contacts of the **child** (for example the other parent) apply to this child only.
- Contacts of the **legal guardian** (grandparents, neighbours) apply to them and all their children.

```text
  Health form of Tim
  1. Petra Lindner  (legal guardian)  ← automatic
  2. Georg Lindner  (legal guardian)  ← contact of Tim only
  3. Grandma Lindner (grandmother)    ← entered by Petra, for all her children
```

**Where:** in the portal under *Emergency contacts* and in the health form (*For me and all my children* or *Only for Tim*); in the administration
on the page of the person in the section *Emergency contacts* (only with the right for health data). The note on a contact is seen only by you in the
administration, never in the portal. If a contact has no phone number, for example after an import, the portal asks for it.

### Allow a child its own login

*Administration → Global settings → Children and legal guardians → Own login from age* (administrators only; 6 to 18, default **14**). From this age the legal
guardian gives the child its own login address on the page of the child in the portal. The child then reads its forms but does not change them and
does not cancel registrations of its parents. Before that age no child can log in; there is no exception for a single child. A child without a date of birth counts as old enough.
More under [Logging in](../administration/login.md#change-the-minimum-age).

## The family and what it does

A family is a legal guardian with the children they are responsible for. Half and step siblings with different legal guardians are different
families, even when they live together; if they should count as siblings, give them the same guardian.

- **Sibling discount:** the children of the same legal guardian who take part in the event count, as the family was on the **first day** of the event.
- **Waitlist:** shows *Sibling takes part*; whether that gives priority is the team's decision.
- **Dividing into groups:** "separate / keep siblings together" uses the same family.
- **Mailings:** one mail per recipient with their children.

## Who pays

The legal guardian pays for their child; there is nothing to choose. Whoever has none, or is 18 at the start of the event, pays themselves.
Everything a person pays for an event is **one invoice per instalment**: all their children together and their own registration. The invoice carries name and address
of the paying person. **Credits** (overpayments, cancelled invoices) are theirs too.

### Example: one legal guardian, three children

Participation fee €300.00, sibling discount *graded* €25.00 for each further child. Petra is legal guardian of Tim, Nele and Lena, Georg of
Max (half-brother of Tim).

```text
  Invoice to Petra Lindner             Invoice to Georg Lindner
  Participation Tim           300.00   Participation Max         300.00
  Participation Nele          300.00   Total                     300.00
  Sibling discount (2nd)      −25.00   (Max is Georg's only child: no discount)
  Participation Lena          300.00
  Sibling discount (3rd)      −50.00
  Total                       825.00
```

## Switch "Use children and legal guardians"

*Administration → Global settings → Use children and legal guardians* (administrators only), default **on**. For a club without children, for example an
allotment society, Kasmin with **off** is an ordinary club management: no sections and filters for children, no *Add a child* in the portal, no sibling discount, mails go to the person,
every person fills in their own forms. Date of birth, age limits and waitlists stay. The import then refuses rows with legal guardians. A sibling discount entered at an event before stays there with a note and counts again once the switch is on.

**Switching off** works only while nobody has a running legal guardian; otherwise Kasmin names the number of links, which you end on the pages of
the people first. **Switching on** always works. Nothing is deleted. While it is on, the [age for the own login](#allow-a-child-its-own-login) and two buttons stand below: **Create children content** (health form,
event template *Event for children*) and **Create camp content** (plus vaccinations, swimming, the template *Camp (children, overnight)* with sibling discount); they create only what is missing.

## Typical mistakes

- **"The child already has a legal guardian."** Only the administration changes it, on the page of the child.
- **The invoice went to the wrong person.** Issued invoices stay with the previous recipient; after a change the new person applies to future ones only.
- **Siblings get no discount.** They have different legal guardians.
- **The switch cannot be turned off.** There are still running guardianships.

## Related topics

- [People](people.md)
- [Emergency contacts in the portal](../portal/emergency-contacts.md)
- [Children in the portal](../portal/children.md)
- [Logging in](../administration/login.md)
- [Importing](import.md)
