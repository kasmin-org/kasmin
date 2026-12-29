# Mailings

## What is it for?

A **mailing** writes to many people at once: everybody registered for a course, a group, single people. It is saved as a draft first and **prepared**: Kasmin makes every mail, you look
them through, and only then do you **send**. Nobody gets a mailing twice.

## When do I use it, when something else?

| You want to … | Use … |
|---|---|
| inform many people once (invitation, meeting point, cancellation) | a mailing |
| write only to those who want it, with an unsubscribe link | the [newsletter](newsletter.md) (a mailing with the box *Newsletter*) |
| change the text of an automatic mail | a [mail template](mail.md) |
| write to one person | the page of the person ([People](../people/people.md)) |

## Example

The Musikverein Musterdorf invites to the spring concert. The group *Orchestra* has 38 members, 45 people are registered for the concert, 30 of them play in the orchestra. The club chooses the group
*Orchestra* **and** the event *Spring concert*. The preview says: *Goes to: members of "Orchestra" and people registered for "Spring concert".* 38 + 15 = 53 mails, everybody once.

## How it works

### Create a mailing

1. *Communication → Mailings*, **New mailing**. Enter a *Name* (only for your list, recipients never see it, e.g. *Newsletter 2026-12-25*) and choose the *Mail template* (group *General* or *Newsletter*; with an event also *Event*). If the text should be yours,
   [change the template](mail.md#change-a-template) first.
2. *Send from*: date and time when the mails should go out. Empty means at once when sent.
3. *Attachments* (PDF, JPG, PNG; at most five of 5 MB) are for this mailing only. **Attach documents of an event** offers the documents uploaded with events; those of the chosen event come first.
4. In the block *Recipients* choose *Groups*, an *Event*, if you like its *Status*, and single people. Below the choice the preview says in words who gets the mailing and counts mails, letters and people left out.
5. With [children and legal guardians](../people/families.md) choose at *Send to*: *Legal guardians*, *The person* or *Both*. If the mailing reaches several children of one family,
   **Siblings in one mail** appears ("concerns 4 families"). On, the legal guardian gets one mail naming all children; off, one mail per child (useful when the text holds data of one child).
6. With [letters by post](letters.md) choose **By e-mail** and **By post**; both on (default) means: a mail, and a letter for those without an address or who want paper.
7. **Save as draft.** Nothing is sent yet.

### Prepare, review and send

1. In the list of mailings in the row **Prepare**. Kasmin makes all mails and holds them back.
2. **Review** shows the finished mails one after the other and who is left out, with the reason. You can edit single mails.
3. **Send** releases them. Letters go to *Communication → To print*. While reviewing you can **pause** sending, **continue** it and end it with **Cancel**; what is not sent yet never goes out.

If you change a prepared mailing (template, recipients, attachments …), it is a draft again: the held mails are deleted and **Prepare** makes them again.

## Who gets a mailing

**Groups and event add up.** Whoever is in one of the groups or takes part in the event gets the mailing once. A mailing to a group also reaches its subgroups. The *Status* chooses only among the
participants of the event, never among the groups; the statuses offered are those that occur at the event, with their number. To reach only those **in both**, filter the list of people by *Groups* and *Event*,
tick all and choose **Write to the selected** ([People](../people/people.md)). Groups by rules are recalculated before preparing.

**Whoever is registered always gets mails about their event.** A mailing to an event reaches everybody who is registered (the person themselves or, for a child, the legal guardian), also on the waitlist, also with
*Receive no more information about events*. After a cancellation, no more. A general mailing to a group leaves out people with that choice.

**Who is left out** is listed in the preview with the reason:

| Reason | Meaning |
|---|---|
| *unsubscribed* | has switched off information mails (see above) |
| *no e-mail address* | no address and (without letters) not reachable |
| *no address* | neither an e-mail address nor a complete postal address (street, postal code, town) |
| *only e-mail* | the mailing goes only by e-mail and the person has no address or is *by post* |
| *bad address* | the address is under [Undeliverable addresses](mail.md#check-undeliverable-addresses) |
| *not subscribed to the newsletter* | newsletter mailings only |

With *Both* a child without an address of its own gets nothing of its own; its legal guardians get the mailing. How every mail looks (logo, colour, footer) is under
[Mails and templates](mail.md#set-logo-footer-and-colour).

## Typical mistakes

- **People are missing.** Read the reasons under *Review* or in the preview: mostly no address, unsubscribed or undeliverable.
- **Too many mails go out.** Groups and event add up, they do not intersect. For "only those in both": list of people, *Write to the selected*.
- **The placeholder for the registration is empty.** Whoever gets the mailing without a registration (a group member) has nothing there; **Insert condition** leaves the sentence out.
- **The mailing is a draft again.** It was changed after preparing; prepare it once more.

## Related topics

- [Mails and templates](mail.md)
- [Newsletter](newsletter.md)
- [Letters by post](letters.md)
- [Groups](../people/groups.md)
- [Registration and waitlist](../events/registration.md)
