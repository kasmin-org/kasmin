# Registration: questions, public forms, legal guardians

## Questions of an event

1. *Events → Forms → New*: kind **Questions of an event**. Each question is asked *per participant* or *once per family* (shared by the children of the same legal guardian, see [families.md](families.md)); consents that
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
| Application | waits under *Events → Forms → Submissions*; after approval: membership, group and welcome mail. Without approval it is done at once. Who has a running or later open-ended membership (of any type) gets no new one: a form never changes the type of a member ([Memberships](memberships.md#everywhere-the-same)) |
| Newsletter | the person is subscribed to the newsletter (only while the newsletter is on, see [Newsletter](newsletter.md)), optionally a group |
| Sign-up (legal guardians) | a legal guardian signs up (name, e-mail, consent); after the confirmation (link or code) the person exists with this address as its confirmed login address and is logged in, optionally in a group. Children are added in the portal |

**Signing up** is only possible through a form of the kind *Sign-up (legal guardians)* (called *Sign-up (family account)* up to 0.49;
the update renames an unchanged title *Create a family account* to *Sign up as a legal guardian*). Every installation has one, and it
is **switched off** – also after the update from an older version, where everybody could sign up before. Switch it on (and
set opening and closing times if you like): only while it is switched on and open, the start page shows *Sign up for the
first time*, and the old address `/register` forwards to it; otherwise it says that signing up is not possible at the
moment.

**Start page.** *Show on the start page* lists a form there (while it is switched on and open), below the public events.

Nothing happens before the link in the mail is opened **and** confirmed with the button (valid 3 days). Known people are
recognised by address **and** name; their data is never overwritten. The page never shows whether an address is known.
Submitted data is encrypted and deleted once it is carried out, declined or expired.

### Confirming a sign-up (legal guardians)

Since 02b the confirmation mail of a sign-up carries a **link and a code**, like the login mail ([Login](login.md#login-mail-and-code)):

```text
 Subject: Confirmation code RZN-FR6 and confirmation link for demo.example.org
 … [ Confirm ] …   ┌ Your confirmation code ┐
                   │      R Z N - F R 6      │
                   └─────────────────────────┘
 Either click the link above OR enter the code on the page "Enter code" in the same browser in which you signed up.
```

The page after the form says: **"Please confirm your e-mail address. We have sent you an e-mail. You have to *either* click the
link in the e-mail *OR* enter the code here."** with the field for the code below. It looks the same whether or not the address
was known (a known address gets a login mail with link and code instead; its code works on the same page).

- The **code** works only in the browser that filled in the form (the confirmation mail shows it in the subject, so it is readable on
  a locked phone). Five wrong codes for an address – over all its sign-ups, so a new sign-up gives no new guesses – close
  the code entry for 30 minutes; the link keeps working.
- The **link** works in every browser: its page asks for the button *Confirm* (mail scanners confirm nothing).
- **Confirming logs the person in** and leads to the portal, where *Add child* follows. The usual rules apply: the minimum age, a
  lock, administrative roles (an address that already belongs to an administrator gets the login with its report and is never
  remembered). The login is a full login, remembered for 30 days from the last use ([Login](login.md#how-long-a-login-lasts)).
- **Somebody else logged in** in the browser where the link is confirmed: the address is confirmed anyway, then the page says
  "This confirmation belongs to Robin Example; Kim Example is logged in in this browser." with a code for the browser that signed up
  and – only in the browser that signed up (19B) – the button *Log in here in this browser instead*, elsewhere the hint *Log out
  first* ([Login](login.md#a-link-in-a-browser-where-somebody-else-is-logged-in)).
- A sign-up through the API (`POST /api/v1/public/forms/{slug}`) has no browser: its confirmation mail carries only the link, with
  the subject *Confirmation link for demo.example.org* (the host of the public address, since 30B; before: *Please confirm your
  registration – &lt;organisation&gt;*).

```text
 form sent ──► page "Please confirm your e-mail address" (code field)
     │
     ├── code typed on this page (same browser) ─────────────────► confirmed + logged in ──► portal
     ├── link opened anywhere → Confirm, nobody logged in ───────► confirmed + logged in ──► portal
     └── link opened → Confirm, another person logged in ───────► confirmed; choice: code for the first browser,
                                                                    or "Log in here in this browser instead"
```

### Address

**Address** (*Ask for the address*: *No* – the default –, *Optional* or *Required*; for forms of the kinds *Register for an
event* and *Application*, since 0.37). The form then asks for street, postal code and town (and a country from the list of
ISO countries, empty for the own country). Optional means: all three or none. The address becomes the **address of the person**: a new
person gets it, a known person (e-mail address and name) without an address gets it, a known person with an address keeps
its own – a public form never overwrites data. With the address, invoices of people who registered through a form have the
address on them, and letters by post reach them (see [Letters](letters.md)).

`GET /public-forms` names `ask_address`; applications that wait for an approval show the address under *Events → Forms →
Submissions* and in `GET /public-submissions`.

### Minimum age of public forms

Every public form has a **minimum age** (*Minimum age*, 0 to 99 years, since 0.44). A new form starts with the age of
majority of the installation – *Guardianship ends at age*, by default **18**; 0 means everybody. Whoever is younger is **not
taken**: nothing is sent, no mail goes out, and the page says

> This form is for people aged 18 or older. Please let your legal guardian register you.

with the link *To the login of the portal (for your legal guardian)*. Children are registered by their legal guardian in the
portal – the one person that registers, pays and sees the child (see [Children and their legal guardian](families.md)).

**Without children and legal guardians** (switch *Use children and legal guardians* off, e.g. the template *Club without
children*) nobody registers anybody else: the page only says *This form is for people aged 18 or older.*, without a word about
legal guardians and without the link to the portal. Set the minimum age the club wants (e.g. 16 for a youth group that signs
up itself, or 0).

| Kind of form | How the age is checked |
|---|---|
| Register for an event, Application | by the **date of birth** (required): younger than the minimum age on the day of sending → refused. The page names the minimum age above the date of birth |
| Newsletter, Sign-up (legal guardians) | these forms ask no date of birth: a required tick **"I am at least 18 years old."** (with the minimum age of the form); without it the form is refused with the same message |

The minimum age counts on the **birthday**: with minimum age 18, somebody born on 1 March 2009 is taken on 1 March 2027, not on
28 February. It is checked **again when the address is confirmed**: if the form's minimum age was raised between sending and
confirming and the person is too young now, the submission ends as *failed* with the message as note (in the audit log:
*public_form.too_young*), and no person is made. A person Kasmin **already knows** (same e-mail address and name) counts with
the **date of birth stored** for it too: a child cannot pass the minimum age with an older date on the form.

```text
Mia (12) sends the registration form (minimum age 18)
   └─► refused: "… Please let your legal guardian register you."   (nothing sent, no mail)
          └─► Mia's legal guardian logs in to the portal ──► Add a child (Mia) ──► registers Mia
Alex (36) sends the same form ──► confirmation link ──► Alex is registered
```

Example of a youth event: a weekend for young people from 14, where they register themselves. Set *Minimum age* to **14**:
Kai (15) is taken and registers himself – he is a person of his own without a legal guardian and pays himself, like any
adult; Mia (12) is refused. For children who are registered by their legal guardians, keep the default (18) or link the form
not at all – the portal is the way for them.

**What was before (0.37–0.43):** minors named a legal guardian on the form (name, e-mail address, consent); the legal guardian
confirmed by mail and was then linked with the minor. That way is **gone** (0.44, BREAKING): with exactly one legal guardian
per child (P38) a form must never make somebody the legal guardian of a child, and a child's registration belongs in the hands
of its legal guardian. Open confirmations of such legal guardians lead nowhere after the update; fields `guardian_…` sent to a
form are ignored.

**In the admin interface** the forms list shows the minimum age (*from 18*, *everybody*). **REST and MCP:** `GET
/public-forms` / `list_public_forms` have `min_age`. **Public API** for websites (`GET /api/v1/public/forms/{slug}`):
`min_age`, `asks_birth_date`, `asks_age_confirmation` and `login_url`; `POST /api/v1/public/forms/{slug}` refuses a person
who is too young with 422 and the error `too_young` (with the message above), a missing tick with the error `age_confirmed`;
send `age_confirmed: true` where `asks_age_confirmation` is true. `minors_born_after` and the fields `guardian_…` are gone.

## Adults and guests

Roles that are registered by *the person itself* appear in the portal under *My registrations*.

**External guests** – people who are not in Kasmin yet, e.g. friends of the members at an alumni weekend – register
themselves through a [public form](#public-forms) of the kind *Event*, in a role of the event meant for them (e.g. *Guest*,
see [Participant roles](participant-roles.md)). Each guest confirms the own address, gets an own invoice and, when the role
names a membership type for the duration of an event, is a member for the duration of the event – the part of the price for
it counts as membership fee ([Membership for the duration of an event](event-memberships.md)). Members of the team register
in the portal as usual. Participants cannot invite guests by a personal link (the "+1" invitations of earlier versions are
gone): share the link of the public form instead.

```text
  Alumni weekend: roles "Alumni" (portal) and "Guest" (public form /f/alumni-guests, membership type "Guest (event)")
  Robin (alumna)  portal → role Alumni                    → invoice 80.00
  Sam (friend)    /f/alumni-guests → confirms the address → role Guest, member 4–6 July → invoice 95.00 (of it 5.00 fee)
```

When a role makes non-members members for the duration of the event, the portal and public forms ask for the **consent** to
that membership (required) and keep it with the registration – see
[Membership for the duration of an event](event-memberships.md#the-consent).

## Children and legal guardians

Every child has exactly one legal guardian, who registers it, pays for it and sees it in the portal; the other legal guardian is an
emergency contact of the child. A family is a legal guardian and its children, and every person has its own address and
emergency contacts – see [Children and their legal guardian](families.md).

*Administration → Organisation → Children and legal guardians*:

| Setting | Default |
|---|---|
| Own login from age | 14 (6 to 18) – from this age the legal guardian gives the child an own login address in the portal; the child sees its safety sheet but cannot change it, and does not cancel or change the registrations its legal guardian made. The administration can allow the login of one child earlier ([Login](login.md#children-and-the-minimum-age)) |
| Guardianship ends at age | 18 – both sides get a mail; future invoices go to the person. Also the minimum age of new public forms |
| What a child registers itself | hidden; or the legal guardian is told that there is a registration; or visible |

Without children (global switch *Use children and legal guardians* off) the settings for children are hidden; see
[families.md](families.md#switch-use-children-and-legal-guardians).

## Person page

*People → (person)* shows the master data with the address and an **overview**: legal guardian, children, roles,
groups, memberships, events with role and status, invoices, consents and the **login**: may log in or why not, every login address
with *confirmed* / *not confirmed yet*, a lock, an early login of a child, last login, second factor ([Login](login.md#login-status)).
Events, invoices and consents appear only for roles with the right for them; answers of forms such as the safety sheet stay
with the safety role. Below, people who may edit people set, change and end the **legal guardian** (see
[Changing the legal guardian](families.md#changing-the-legal-guardian)), link **children**; the role for safety data keeps the
further **emergency contacts** of the person (e.g. the other legal guardian of a child).

**Age as of today** (package 12b): below the birth date – on the person page and in the form of the person – Kasmin shows the
age the person has today, e.g. *Age today: 10 years* (*under 1 year*, *1 year*). In the form it changes at once while the date
is chosen, without saving; a date in the future shows *This date is in the future – please check it.* instead (it cannot be
saved). The portal (*Add a child*, the page of a child) and the public forms that ask for the date of birth show the same
line; there it appears at once with JavaScript, and without JavaScript after sending the form.

```
  Date of birth  [ 01/05/2016 ]          Date of birth  [ 06/12/2026 ]   (today: 5 December 2026)
  Age today: 10 years                    This date is in the future – please check it.
```

## Duplicate entries

*People → Duplicate entries* (administrator, board) lists probable duplicates: same name, similar name and same date of birth, or the same
e-mail address (an address belongs to one person only, so two people with it are always listed – also when the update to N6
left one of them in another spelling, see [Login](login.md#e-mail-addresses-in-small-letters)). **Merge** lets you choose each field; everything else moves to the kept record. This cannot
be undone. A merge never gives more rights, and it is refused if both have an invoiced registration for the same event or
different legal guardians (every child has exactly one).

## Portal: my data

> For the people themselves: [Portal → My data](../portal/my-data.md), [Children](../portal/children.md) and [Emergency contacts](../portal/emergency-contacts.md).

Legal guardians change phone numbers, e-mail addresses, their own address and those of their children, and the emergency
contacts – their own and those of each child – themselves; subscribers of the topic
*profile updates* are notified. A new e-mail address counts after it was confirmed with a link (24 hours) and then **replaces** the
one address of the person (N3); the old address is told. Links sent to the old login address end. The mail with the link and the
page it opens both say which address is replaced by which. This is the way to change a confirmed login address: the administration
cannot change it (only while the login is locked), and the address cannot be removed in the portal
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
