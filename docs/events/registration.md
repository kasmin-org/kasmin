# Registration: questions, public forms, legal guardians

## Questions of an event

1. *People → Forms → New*: kind **Questions of an event**. Every question is asked at each participant; consents that are marked required must be given.
2. *Events → edit → Roles*: choose the form under **Questions when registering**. Every role can have its own form.

Answers can be changed until **Answers can be changed until** (default: start of the event). They appear on the list
*Answers*, at the participant (*Answers*) and in mails: *Insert placeholder* in the template editor lists every question
by its label (*Answer: …*) and inserts it in the right form. Fields ticked
*Confidential* are encrypted, visible only to the health officer and never part of mails or of that list. The text of
a consent is stored as it was shown.

Before registering, legal guardians see places, price, instalments and cancellation conditions.

## Public forms

*People → Forms → Public forms*: address `/f/<name>`, title and text, opening and closing time.

**Address.** The field *Address* is the last part of the web address. Below it, the full address appears while you type
(with a button to copy it), exactly as it will be saved: Kasmin suggests it from the title, writes everything in lower case,
spells out umlauts (ä → ae, ß → ss), drops other accents and turns spaces and other characters into a hyphen – so
*Anmeldung für Kinder* becomes `/f/anmeldung-fuer-kinder`. Each address belongs to one form. If you change the address of a
published form, the old one keeps forwarding to it; still change the links on your website.

| Kind | After the confirmation |
|---|---|
| Register for an event | the person is registered in the chosen role (age rule, places and waitlist apply) |
| Application | waits under *People → Forms → Submissions*; after approval: membership, group and welcome mail. Without approval it is done at once. Who has a running or later membership (of any type, not one for the duration of an event) gets no new one: a form never changes the type of a member ([Memberships](../people/memberships.md#one-membership-at-a-time)) |
| Newsletter | the person is subscribed to the newsletter (only while the newsletter is on, see [Newsletter](../communication/newsletter.md)), optionally a group |
| Sign-up for the portal | a legal guardian signs up (name, e-mail, consent); after the confirmation (link or code) the person exists with this address as its confirmed login address and is logged in, optionally in a group. Children are added in the portal |

**Signing up** is only possible through a form of the kind *Sign-up for the portal*. Every installation has one, and it
is **switched off**. Switch it on (and set opening and closing times if you like): only while it is switched on and open, the
start page shows *Sign up for the first time* and the page of an event leads people without a login to it; otherwise the start
page says that signing up is not possible at the moment.

**Start page.** *Show on the start page* lists a form there (while it is switched on and open), below the public events.

Nothing happens before the link in the mail is opened **and** confirmed with the button (valid 3 days). Known people are
recognised by address **and** name; their data is never overwritten. The page never shows whether an address is known.
Submitted data is encrypted and deleted once it is carried out, declined or expired.

### Confirming a sign-up (legal guardians)

The confirmation mail of a sign-up carries a **link and a code**, like the login mail ([Login](../administration/login.md#login-mail-and-code)):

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
  remembered). The login is a full login, remembered for 30 days from the last use ([Login](../administration/login.md#how-long-a-login-lasts)).
- **Somebody else logged in** in the browser where the link is confirmed: the address is confirmed anyway, then the page says
  "This confirmation belongs to Robin Example; Kim Example is logged in in this browser." with a code for the browser that signed up
  and the hint *Please log out first* ([Login](../administration/login.md#a-link-in-a-browser-where-somebody-else-is-logged-in)).
- A sign-up through the API (`POST /api/v1/public/forms/{slug}`) has no browser: its confirmation mail carries only the link, with
  the subject *Confirmation link for demo.example.org* (the host of the public address).

```text
 form sent ──► page "Please confirm your e-mail address" (code field)
     │
     ├── code typed on this page (same browser) ─────────────────► confirmed + logged in ──► portal
     ├── link opened anywhere → Confirm, nobody logged in ───────► confirmed + logged in ──► portal
     └── link opened → Confirm, another person logged in ───────► confirmed; choice: code for the first browser,
                                                                    or "Please log out first"
```

### Address

**Address** (*Ask for the address*: *No* – the default –, *Optional* or *Required*; for forms of the kinds *Register for an
event* and *Application*). The form then asks for street, postal code and town (and a country from the list of
ISO countries, empty for the own country). Optional means: all three or none. The address becomes the **address of the person**: a new
person gets it, a known person (e-mail address and name) without an address gets it, a known person with an address keeps
its own – a public form never overwrites data. With the address, invoices of people who registered through a form have the
address on them, and [letters by post](../communication/letters.md), if you use them, reach them.

`GET /public-forms` names `ask_address`; applications that wait for an approval show the address under *People → Forms →
Submissions* and in `GET /public-submissions`.

### Minimum age of public forms

Every public form has a **minimum age** (*Minimum age*, 0 to 99 years). A new form starts with the age of
majority, **18**, when a guardianship ends; 0 means everybody. Whoever is younger is **not
taken**: nothing is sent, no mail goes out, and the page says

> This form is for people aged 18 or older. Please let your legal guardian register you.

with the link *To the login of the portal (for your legal guardian)*. Children are registered by their legal guardian in the
portal – the one person that registers, pays and sees the child (see [Children and their legal guardian](../people/families.md)).

**Without children and legal guardians** (switch *Use children and legal guardians* off, e.g. the template *Club without
children*) nobody registers anybody else: the page only says *This form is for people aged 18 or older.*, without a word about
legal guardians and without the link to the portal. Set the minimum age the club wants (e.g. 16 for a youth group that signs
up itself, or 0).

| Kind of form | How the age is checked |
|---|---|
| Register for an event, Application | by the **date of birth** (required): younger than the minimum age on the day of sending → refused. The page names the minimum age above the date of birth |
| Newsletter, Sign-up for the portal | these forms ask no date of birth: a required tick **"I am at least 18 years old."** (with the minimum age of the form); without it the form is refused with the same message |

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

**In the admin interface** the forms list shows the minimum age (*from 18*, *everybody*). **REST and MCP:** `GET
/public-forms` / `list_public_forms` have `min_age`. **Public API** for websites (`GET /api/v1/public/forms/{slug}`):
`min_age`, `asks_birth_date`, `asks_age_confirmation` and `login_url`; `POST /api/v1/public/forms/{slug}` refuses a person
who is too young with 422 and the error `too_young` (with the message above), a missing tick with the error `age_confirmed`;
send `age_confirmed: true` where `asks_age_confirmation` is true. `minors_born_after` and the fields `guardian_…` are gone.

## Adults and guests

Roles that are registered by *the person itself* appear in the portal under *My registrations*.

**External guests** – people who are not in Kasmin yet, e.g. friends of the members at an alumni weekend – register
themselves through a [public form](#public-forms) of the kind *Event*, in a role of the event meant for them (e.g. *Guest*,
see [Participant roles](events.md)). Each guest confirms the own address, gets an own invoice and, when the role
names a membership type for the duration of an event, is a member for the duration of the event – the part of the price for
it counts as membership fee ([Membership for the duration of an event](../people/memberships.md)). Members of the team register
in the portal as usual. Participants cannot invite guests by a personal link (the "+1" invitations of earlier versions are
gone): share the link of the public form instead.

```text
  Alumni weekend: roles "Alumni" (portal) and "Guest" (public form /f/alumni-guests, membership type "Guest (event)")
  Robin (alumna)  portal → role Alumni                    → invoice 80.00
  Sam (friend)    /f/alumni-guests → confirms the address → role Guest, member 4–6 July → invoice 95.00 (of it 5.00 fee)
```

When a role makes non-members members for the duration of the event, the portal and public forms ask for the **consent** to
that membership (required) and keep it with the registration – see
[Membership for the duration of an event](../people/memberships.md#the-consent).

## Children and legal guardians

Every child has exactly one legal guardian, who registers it, pays for it and sees it in the portal; the other legal guardian is an
emergency contact of the child. A family is a legal guardian and its children, and every person has its own address and
emergency contacts – see [Children and their legal guardian](../people/families.md).

*Administration → Organisation → Children and legal guardians*:

| Setting | Default |
|---|---|
| Own login from age | 14 (6 to 18) – from this age the legal guardian gives the child an own login address in the portal; the child sees its safety sheet but cannot change it, and does not cancel or change the registrations its legal guardian made. Who wants younger children to log in lowers this age ([Login](../administration/login.md#children-and-the-minimum-age)) |

Without children (global switch *Use children and legal guardians* off) the settings for children are hidden; see
[families.md](../people/families.md#switch-use-children-and-legal-guardians).

## Person page

*People → (person)* shows the master data with the address and an **overview**: legal guardian, children, roles,
groups, memberships, events with role and status, invoices, consents and the **login**: may log in or why not, every login address
with *confirmed* / *not confirmed yet*, a lock, last login ([Login](../administration/login.md#login-status)).
Events, invoices and consents appear only for roles with the right for them; answers of forms such as the safety sheet only
for the right *Health data*. Below, people who may edit people set, change and end the **legal guardian** (see
[Changing the legal guardian](../people/families.md#changing-the-legal-guardian)), link **children**; the role for health data keeps the
further **emergency contacts** of the person (e.g. the other legal guardian of a child).

**Age as of today**: below the birth date – on the person page and in the form of the person – Kasmin shows the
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
e-mail address (an address belongs to one person only, so two people with it are always listed). **Merge**
lets you choose each field; everything else moves to the kept record. This cannot
be undone. A merge never gives more rights, and it is refused if both have an invoiced registration for the same event or
different legal guardians (every child has exactly one).

## Portal: my data

> For the people themselves: [Portal → My data](../portal/my-data.md), [Children](../portal/children.md) and [Emergency contacts](../portal/emergency-contacts.md).

Legal guardians change phone numbers, e-mail addresses, their own address and those of their children, and the emergency
contacts – their own and those of each child – themselves; subscribers of the topic
*profile updates* are notified. A new e-mail address counts after it was confirmed with a link (24 hours) and then **replaces** the
one address of the person; the old address is told. Links sent to the old login address end. The mail with the link and the
page it opens both say which address is replaced by which. This is the way to change a confirmed login address: the administration
cannot change it (only while the login is locked), and the address cannot be removed in the portal
([Login](../administration/login.md#protected-login-addresses)).

Who works in the administration and has no children is led to the admin interface: the start page goes there, and the portal says so.

### Gender of a child

When legal guardians add a child, they must choose the gender: female, male or diverse – rooms are planned with it, so "not specified" is
not offered there. *Administration → Organisation → Children and legal guardians* holds an optional note per gender that appears below the choice as soon as this
gender is picked. Female and male have none by default; diverse has this one, which you can change or empty:

> We separate the children by gender per room. Please contact us directly and tell us in which room the child wants to sleep, so that we
> can plan properly. If there are enough diverse children, they share a room.

*Download data* gives a file with everything stored about the person and the children (Art. 15 and 20 GDPR), without data that is hidden from
the person. Administrators can create it on the person page. *Delete my data* asks the administration for the deletion, with a
confirmation checkbox and a full login ([Data protection](../administration/privacy.md#deletion-requests)).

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

## Public forms and portal – technical details

The short pages for users are [Public forms](../portal/public-forms.md) and [The portal](../portal/overview.md). This page
explains how the public forms and the portal show errors, required fields and the privacy policy, and why.

### Messages at the field

Before, a public form showed every error in a red box above the form, with the technical names of the fields ("The **last
name** field is required.", "The **privacy** field must be accepted.") and without marking the fields. "eva@x" was taken as
an e-mail address. Now:

```text
 sent ──► server checks ──► error? ──► page again, with:
                                        · above: "Please check the marked fields." (role="alert")
                                        · below each wrong field: its message  <p id="<field>-error">
                                        · the field: aria-invalid="true", aria-describedby="<field>-error", red frame
                                        · the focus on the first wrong field
```

| What | How |
|---|---|
| Names of the fields | the names the form shows: the own names of the fixed fields ([Fixed fields](../people/person-fields.md)), *Street*, *Postcode*, *Town*, and `public.attributes` in the language files for the ticks (*privacy policy*, *confirmation of age*). `App\Support\Events\PublicForms::attributes()` |
| Own messages | `PublicForms::messages()`: an invalid e-mail address, the consent to the privacy policy and the tick of the minimum age say what to do ("Please confirm that you have read the privacy policy.") |
| E-mail address | Laravel's rule `email` and `App\Support\Input\EmailWithDomain`: a domain with a dot and a top-level domain of two or more letters (also with umlauts, e.g. `jürgen@müller.de`). Also for the sign-up and the public API, which use the same rules |
| Messages above the form | only those that belong to no field: the check against spam (`pow`). The preview of the portal shows its own |
| Embedded forms (`?embed=1`) | the messages come with the page itself (no session in a frame); the paragraphs below the fields are includes (`public.field-error`), not components, so they see these messages |

Custom questions of a form (`portal.forms.field`, also in the portal) have the same paragraph below the question and mark
their field.

### Required fields

A required field has the red star of the administration (`<x-required-mark />`, `aria-hidden`: screen readers read the
attribute `required` of the field). Above the form: *Fields marked \* are required.* The address has stars only when the form
requires it; optional ticks (newsletter) have none.

### Check when a field is left

`<x-public-form-check />` (inside the form) checks in the browser, when a field is left and before sending:

| Field | Rule | Message |
|---|---|---|
| every required field and tick | not empty / ticked | *Please fill in this field.* or the message of the tick (`data-required-message`) |
| e-mail address | `EmailWithDomain::JS_PATTERN` – the same rule as the server | *Please enter a valid e-mail address, e.g. name@example.org.* |
| mobile number | digits, spaces, `+ ( ) / . -`, at most 40 characters – the rule of the server (`ContactDetails::MOBILE_PATTERN`) | the message of the administration |
| date | a date the browser can read | *Please enter a valid date.* |

- A field with a message is checked again while it is typed in, so the message goes as soon as it is right.
- Sending with errors stops in the capture phase (before the proof of work against spam starts) and puts the focus on the
  first wrong field.
- The script switches off the bubbles of the browser (`noValidate`), which appear in the language of the browser, only for
  the first field and only for a few seconds. **Without JavaScript** the bubbles stay; the forms with an e-mail field need
  JavaScript anyway for the check against spam.
- The server checks everything again: the script only saves a round trip.

### Age and form of address

```text
 form with a date of birth                       form without (newsletter, sign-up)
 ───────────────────────────                     ────────────────────────────────────
 date of birth under the minimum age             tick "I am at least 18 years old" empty
   → below the date of birth:                      → below the tick:
     "This form is for people aged 18 or older.      "Please confirm that you are at least
      Please let your legal guardian register          18 years old."
      you." + link to the portal
```

Before, an empty tick also got the text for children – a wrong assumption for an adult who only forgot it. German addresses
everybody on these pages with "Sie", also in the text for children (before: "Bitte lass dich …"); the guidelines keep "du"
for the pages a child sees after logging in.

### Privacy policy and organisation

Before, the tick *I have read the privacy policy …* had no link: people agreed to something they could not read. And
neither the portal nor the forms showed whose page it was – only the Kasmin logo.

| What | Where | How |
|---|---|---|
| Address of the privacy policy | *Administration → Organisation*, setting `privacy_policy_url`; REST `PATCH /settings`, MCP `update_settings` (also `clear`) | an address (`url`, at most 500 characters). Kasmin does not write a privacy policy: it is a page of the organisation (its website), as it depends on the organisation and the law of its country |
| Link at the tick | every public form and the sign-up (`public.privacy-consent`, `PublicForms::privacyConsentHtml()`) | the words *privacy policy* link it, `target="_blank"` with `rel="noopener"`: what is typed stays in the form |
| Without an address | system status: **warning** *Privacy policy* with a link to the setting | the text without a link, as before; the form works |
| Name of the organisation | the head of every page of the portal and of the public forms (`layouts.plain`), next to the Kasmin logo | the setting *Name* of the organisation; not during the installation and the upgrade (no database yet), not when the name is still "Kasmin" |
| Invoices in the portal | start page and page of a child | the link says *Invoice R1 (PDF)*: it opens a PDF in a new tab |

<a id="the-public-logo-247b"></a>

#### The logo

One logo for everything: *Administration → Organisation → Logo*. It is in the head of the portal and the public forms, in every
mail (embedded, so mail programs load nothing) and on the documents whose template shows it (letterhead *Logo* or an image
block).

| What | How |
|---|---|
| Where it is shown | the head of every page of the portal and of the public forms (`layouts.plain`), between the Kasmin logo and the name of the organisation; its `alt` is empty beside the name (decorative) and the name without one |
| Only real images | PNG or JPEG – what every mail program and the PDF documents show –, recognised by their **content** (finfo and an image the server can read, `Logo::imageType()`), at most 1 MB, at least 16 × 16 px. **No SVG**: an SVG can carry script. The upload field goes through the check of the uploads (`Uploads::allowStored`, only its own folder) |
| Storage | the private disk, folder `logo/`, a random name of 32 letters and digits with the extension of the type; a replaced or removed logo is deleted |
| Public address | `/logo/<name>` (route `public.logo`, no login): only names of that form in that folder, served with its image type, `X-Content-Type-Options: nosniff` and a cache of one day |
| REST / MCP | `GET /settings` gives `logo` as its address (or `null`); `PATCH /settings` / `update_settings` take `logo` as base64 (also a data URI) with the same checks, `null` (MCP: `clear`) removes it. The change is in the audit log (`settings.logo`) |

### The start page of the portal

```text
 ┌ Please do ─────────────────────────────────────────┐   all open tasks, most urgent first:
 │ Safety sheet of Kim is missing …       (bold)       │   · forms asked for for events, while registered
 │ Travel details of Kim is missing …                  │   · also the other forms of each child and of
 │ Pay invoice R1 (50,00 €) by 15.01.2027              │     the adult itself, always (e.g. "Travel details")
 └─────────────────────────────────────────────────────┘   · invoices, missing phone numbers, the address
 ┌ Kim Ash                          Details → ┐
 │ Safety sheet: Confirmed                     │  the card is a link and says so; below the name
 │ Travel details: Still missing               │  every other missing form of the child
 └─────────────────────────────────────────────┘
 My data · Own registrations (adults) · Expenses …
```

- **Own registrations (adults)**: the own page of a legal guardian (their registrations and forms). With children the link is
  named so, and shown only when there is something on it: own registrations, events open for adults (`registered_by` *self*)
  or own forms that apply to the person. Without children it stays *My registrations* and is always there.
- `App\Support\People\Tasks` builds the list; `PortalController::childForms()` the lines of the cards.

### Touch targets on phones

| Control | Before | Now |
|---|---|---|
| ticks and radio buttons | 13 × 13 px | 20 × 20 px, the whole row (the label) 44 px high and tappable |
| links on their own (profile, emergency contacts, mails, help, logout) | 16–20 px high | `inline-flex min-h-11 items-center`: 44 px |
| invoice in the list of the start page | the number (19 × 16 px) | the whole row; the *Payment data* stay above it |
| invoice on the page of a child | the number | the whole row, 44 px |
| buttons | 48 px (py-3) | unchanged |
| `<details>` summaries | 16 px | 44 px |

The rules are in `resources/css/app.css` (layer `base`), so they hold for every page of the portal and of the public forms;
the administration has its own ([Lists on a phone](../administration/dashboard.md#lists-on-a-phone)).

### Limits

- The check in the browser does not know the custom questions of a form (choices, numbers): they are checked by the server
  and show their message below the question after sending.
- The messages of Laravel for other rules (e.g. "may not be greater than 120 characters") stay general; the fields limit the
  length while typing (`maxlength`).
