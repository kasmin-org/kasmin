# Registration: questions, public forms, legal guardians

## Questions of an event

1. *Events → Forms → New*: kind **Questions of an event**. Each question is asked *per participant* or *once per family* (shared by the children with exactly the same legal guardians, see [families.md](families.md)); consents that
   are marked required must be given.
2. *Events → edit → Roles*: choose the form under **Questions when registering**. Every role can have its own form.

Answers can be changed until **Answers can be changed until** (default: start of the event). They appear on the list
*Answers*, at the participant (*Answers*) and in mails: *Insert placeholder* in the template editor lists every question
by its label (*Answer: …*) and inserts it in the right form. Fields with the sensitivity
*health* or *identity* are encrypted, visible only to the safety role and never part of mails or of that list. The text of
a consent is stored as it was shown.

Before registering, legal guardians see places, price, instalments and cancellation conditions.

## Public forms

*Events → Forms → Public forms*: address `/f/<name>`, title and text, opening and closing time.

**Address.** The field *Address* is the last part of the web address. Below it, the full address appears while you type
(with a button to copy it), exactly as it will be saved: Kasmin suggests it from the title, writes everything in lower case,
spells out umlauts (ä → ae, ß → ss), drops other accents and turns spaces and other characters into a hyphen – so
*Anmeldung für Kinder* becomes `/f/anmeldung-fuer-kinder`. Each address belongs to one form. If you change the address of a
published form, the old one keeps forwarding to it; still change the links on your website.

| Kind | After the confirmation |
|---|---|
| Register for an event | the person is registered in the chosen role (age rule, places and waitlist apply) |
| Application | waits under *Events → Forms → Submissions*; after approval: membership, group and welcome mail. Without approval it is done at once |
| Newsletter | the person is subscribed to the newsletter (only while the newsletter is on, see [Newsletter](newsletter.md)), optionally a group |
| Sign-up (family account) | a legal guardian signs up (name, e-mail, consent); after the confirmation the person exists with this address as its confirmed login address and is logged in, optionally in a group. Children are added in the portal |

**Signing up** is only possible through a form of the kind *Sign-up (family account)*. Every installation has one, and it
is **switched off** – also after the update from an older version, where everybody could sign up before. Switch it on (and
set opening and closing times if you like): only while it is switched on and open, the start page shows *Sign up for the
first time*, and the old address `/register` forwards to it; otherwise it says that signing up is not possible at the
moment.

**Start page.** *Show on the start page* lists a form there (while it is switched on and open), below the public events.

Nothing happens before the link in the mail is opened **and** confirmed with the button (valid 3 days). Known people are
recognised by address **and** name; their data is never overwritten. The page never shows whether an address is known.
Submitted data is encrypted and deleted once it is carried out, declined or expired.

### Address and minors

**Address** (*Ask for the address*: *No* – the default –, *Optional* or *Required*; for forms of the kinds *Register for an
event* and *Application*, since 0.37). The form then asks for street, postal code and town (and a country in two letters,
empty for the own country). Optional means: all three or none. The address becomes the **address of the person**: a new
person gets it, a known person (e-mail address and name) without an address gets it, a known person with an address keeps
its own – a public form never overwrites data. With the address, invoices of people who registered through a form have the
address on them, and letters by post reach them (see [Letters](letters.md)).

**Minors** name a legal guardian – on every form with a date of birth (event, application) while *Use children and legal
guardians* is on, without a setting of the form. Who is younger than the age at which guardianships end (*Guardianship ends at
age*, by default 18) on the day of sending sees the box *Legal guardian (under 18)* as soon as the date of birth is
entered (without JavaScript the box is always there, with the hint): first and last name, e-mail address and the box
*My legal guardian agrees to the registration and to the processing of my data*. All four are required for a minor.

```text
Mia (13) sends the form ──► confirms her e-mail address (link, 3 days)
                              │
                              ├─ Mia is found or made (e-mail address + name), her address is filled in,
                              │  she is registered (age rule, places, waitlist as always)
                              ├─ the consent Mia gave is saved with its text (Communication → Consents and opt-outs)
                              └─ mail to the legal guardian Sam Lee: "<organisation>: please confirm …" (14 days)
                                    │
                                    ├─ Sam confirms ──► Sam is found or made (e-mail address + name),
                                    │                   linked with Mia as legal guardian, pays for Mia from now on,
                                    │                   gets Mia's address if Sam has none, can log in with the address
                                    └─ Sam does nothing ─► nothing is linked; the link expires
```

Rules, so that nobody becomes the legal guardian of a stranger:

- **Only the confirmation links.** The form itself links nobody; the mail proves the mailbox of the legal guardian (double
  opt-in), and the consent is saved twice: the one the minor gave in the form, and the one of the legal guardian with the link.
- **People are found as with every public form:** by e-mail address **and** name; otherwise a new person. The address of
  somebody else is never taken over as a login: a legal guardian with an address that another person logs in with gets the
  address without *Login*. The e-mail address of a minor never becomes a login address (it is often the mailbox of the legal
  guardians); the legal guardians give the child an own login from the minimum age, as always.
- **A minor that already has legal guardians gets none from a form.** Kasmin asks nobody, notes it in the audit log and tells
  the administration (notification *Registrations*) – add the legal guardian on the person page if it is right. The same when
  the minor cannot get another legal guardian (the most legal guardians per child, a role for the admin interface).
- **No mail with a subject a stranger chose, and at most 3 a day.** The mail to the legal guardian has a neutral subject
  with the name of the organisation ("Club: please confirm a legal guardianship"); the name typed into the form is only in
  the text, with letters, spaces, apostrophes and hyphens only (no address or link a mail program would make clickable).
  At most **3** such mails a day go to one address and come from one address of a form; above that Kasmin sends nothing,
  the sender sees no difference, and the administration is told (notification *Registrations*). Example: somebody sends
  the form four times on one day and names `boss@example.org` each time – three mails go out, the fourth not.
- **Only a person the form made new gets a legal guardian from it.** If the form finds a person who was known before (same
  e-mail address and name), Kasmin asks nobody either and tells the administration. The link of the form proves only that
  somebody reads the mailbox – a shared family mailbox or an old address –, not that it is this person. Example: Mia (13) was
  imported without legal guardians with the family address `lee@example.org`; somebody else who reads that mailbox sends the
  form as "Mia Lee" and names themselves – Mia keeps no new legal guardian, the administration checks and links on Mia's page.
- When the legal guardian confirms, the rules of every link count again: if the date of birth was corrected meanwhile so that
  the person is of age, or the minor got a legal guardian in another way, the page says why nothing is linked.
- A minor's registration does not wait for the legal guardian: it is made when the minor confirms, under the rules of the
  role (minimum age, places). Invoices made before the legal guardian confirmed are to the minor; later ones to the legal
  guardian: with the confirmation the registrations the minor made through a form count as made by the legal guardian
  (since 0.39.1), so Sam sees them in the portal and the next invoice run bills Sam – also with the sibling discount, like
  any registration of a child by its legal guardians. Example: Mia's deposit invoice was issued before Sam confirmed and
  stays Mia's; the invoice of the balance goes to Sam.

Applications that wait for an approval show the address and the named legal guardian under *Events → Forms → Submissions*
and in `GET /public-submissions` (`answers.guardian`); `GET /public-forms` has `ask_address`. A website that sends the form
through the public API (`POST /api/v1/public/forms/{slug}`) is asked the same since 0.39.1: `GET /api/v1/public/forms/{slug}`
names `ask_address` and `minors_born_after`, and a minor's submission without `guardian_first_name`, `guardian_last_name`,
`guardian_email` and `guardian_consent` – or a required address – is refused with 422 (before, the API took both without).

## Adults and guests

Roles that are registered by *the person itself* appear in the portal under *My registrations*. With **Guests** in the event, a
participant can invite that many guests: each gets a personal link, registers personally and gets an own invoice. Guests are
registered in the role marked *Guests register in this role*; without such a role nobody can invite guests
([Participant roles](participant-roles.md)).

When a role makes non-members members for the duration of the event, the portal, public forms and the form of a guest ask
for the **consent** to that membership (required) and keep it with the registration – see
[Membership for the duration of an event](event-memberships.md#the-consent).

## Children and legal guardians

Families are not stored: everybody linked through legal guardians is one family, every child has one paying legal guardian,
and every person has its own address and emergency contacts – see [Families, legal guardians and who pays](families.md).

*Administration → Organisation → Children and legal guardians*:

| Setting | Default |
|---|---|
| Legal guardians per child (at most) | 3 – the same for every child, no exception for a single child; guardians invite each other in the portal; administrators are notified |
| Own login from age | 14 (6 to 18) – from this age the legal guardians give their child an own login address in the portal; the child sees its safety sheet but cannot change it, and does not cancel or change the registrations its legal guardians made. The administration can allow the login of one child earlier ([Login](login.md#children-and-the-minimum-age)) |
| Guardianship ends at age | 18 – both sides get a mail; future invoices go to the person |
| What a child registers itself | hidden; or the legal guardians are told that there is a registration; or visible |

Without children (global switch *Use children and legal guardians* off) the settings for children are hidden; see
[families.md](families.md#switch-use-children-and-legal-guardians).

## Person page

*People → (person)* shows the master data with the address and an **overview**: legal guardians, who pays, children, roles,
groups, memberships, events with role and status, invoices, consents and the **login**: may log in or why not, every login address
with *confirmed* / *not confirmed yet*, a lock, an early login of a child, last login, second factor ([Login](login.md#login-status)).
Events, invoices and consents appear only for roles with the right for them; answers of forms such as the safety sheet stay
with the safety role. Below, people who may edit people add and end **legal guardians** (and choose who pays), link
**children**; the role for safety data keeps the further **emergency contacts** of the person.

## Duplicates

*People → Duplicates* (administrator, board) lists probable duplicates: same name, similar name and same date of birth, or same
address and similar first name. **Merge** lets you choose each field; everything else moves to the kept record. This cannot
be undone. A merge never gives more rights, and it is refused if both have an invoiced registration for the same event.

## Portal: my data

Legal guardians change phone numbers, e-mail addresses, their own address and those of their children, who of them pays for a child and
their emergency contacts themselves; subscribers of the topic
*profile updates* are notified. A new e-mail address counts after it was confirmed with a link (24 hours); all other addresses of the person
are told. Links sent to the old login address end. The mail with the link and the page it opens both say which address is replaced by
which, or that an address is added. This is the way to change a confirmed login address: the administration cannot remove it (only
while the login is locked), and nobody can remove the last login address in the portal
([Login](login.md#protected-login-addresses)).

Who works in the administration and has no children is led to the admin interface: the start page goes there, and the portal says so.

### Gender of a child

When legal guardians add a child, they must choose the gender: female, male or diverse – rooms are planned with it, so "not specified" is
not offered there. *Administration → Organisation → Children and legal guardians* holds an optional note per gender that appears below the choice as soon as this
gender is picked. Female and male have none by default; diverse has this one, which you can change or empty:

> We separate the children by gender per room. Please contact us directly and tell us in which room the child wants to sleep, so that we
> can plan properly. If there are enough diverse children, they share a room.

*Download data* gives a file with everything stored about the person and the children (Art. 15 and 20 GDPR), without data that is hidden from
the person. Administrators can create it on the person page. *Delete my data* asks the administration for the deletion, with a
confirmation checkbox and a full login ([Data protection](privacy.md#deletion-requests)).

## Cancellations and confirmations

- When a registration is cancelled – by the legal guardians, by the team or because an invoice was not paid – the family gets the mail
  *Confirmation of the cancellation*. An offer that was not answered in time ends with the mail *Offer expired*. Both texts are
  mail templates and can be changed.
- After the event, the **confirmation of participation** is available as a PDF: for the team in the participants of the event
  (*Confirmation of participation*), and for the person or the legal guardians in the portal next to the registration. It names the
  person, the event, the period and the amount paid, e.g. for employers or insurers who refund a part of the costs.

## Spam protection

Public forms have a hidden field for bots, a limit per address and a proof of work: the browser solves a small task (about a second) before it
sends. It needs JavaScript and HTTPS, and no third party is involved. `KASMIN_PROOF_OF_WORK=false` switches it off. For the API, the form
definition contains a `challenge`; send `pow` as `<challenge>:<number>` so that the SHA-256 of this text starts with 14 zero bits.
