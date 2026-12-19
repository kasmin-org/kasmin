# Public forms

Some things work **without a login**: your organisation publishes forms with an address such as
`https://camp.example.org/f/summer-camp`, links them on its website or sends the link by mail. The start page of Kasmin
also lists the forms your organisation chose to show there.

## The kinds of forms

| Form | What happens after you confirm |
|---|---|
| **Register for an event** | you are registered for the event (places and waitlist count as in the portal) |
| **Application** (team, membership) | the office decides; you get an answer by mail |
| **Newsletter** | you get the newsletter |
| **Sign-up (family account)** | you have an access to the portal as legal guardian and are logged in |

## How it works: always with a confirmation

1. Fill in the form and press **Send**.
2. *Thank you! We have sent you an e-mail. Please open the link in it to confirm.*
3. Open the link in the mail (valid **3 days**) and press **Confirm**.

**Nothing is stored before you confirm.** So nobody can register you, or subscribe you to a newsletter, with your
address without your knowing. If you do not confirm, the data you sent is deleted.

If your organisation already knows you (same e-mail address **and** name), the form adds to what it knows – it never
overwrites your data. The page never says whether an address is known.

## Required fields and errors

Fields with a red **\*** must be filled in (above the form: *Fields marked \* are required.*). If something is wrong, the
message stands **directly below the field**, and the field has a red frame:

```text
 Last name *
 ┌──────────────────────────────┐
 │                              │   ← red frame
 └──────────────────────────────┘
 The last name field is required.

 E-mail address *
 ┌──────────────────────────────┐
 │ eva@x                        │
 └──────────────────────────────┘
 Please enter a valid e-mail address, e.g. name@example.org.
```

- The page checks the e-mail address, mobile number, dates and required fields **as soon as you leave a field**, not only
  when you send. When you send, the cursor jumps to the first field with an error.
- What you typed stays – the ticks too.
- Forgot the tick *I am at least 18 years old*? Then it says *Please confirm that you are at least 18 years old.*

## Registering without an account

With a form *Register for an event* you register **yourself** – without logging in first. The form asks for your name,
e-mail address and date of birth (below it your age of today, to check the date), perhaps your address and the questions of
the event, and shows when the registration opens and closes. After the confirmation you are registered and get the usual confirmation mail and invoice; afterwards
you can log in to the portal with the same address to see your registration.

**Children are not registered with a public form.** Every form has a minimum age (usually 18). Whoever is younger gets
below the date of birth *This form is for people aged 18 or older. Please let your legal guardian register you.* and a
link to the portal:
children are registered by their legal guardian in the portal (see [Registrations](registrations.md)).

## Signing up as a family

If you are a legal guardian and new to your organisation:

1. On the start page press **Sign up for the first time** (shown while your organisation accepts new families).
2. Enter your name and e-mail address, tick that you are at least 18 and the consent to the privacy policy, and
   **Send**.
3. Confirm with the link in the mail. You are logged in.
4. **Add a child** and register it (see [Children](children.md)).

If the start page says that signing up is not possible at the moment, please contact your organisation directly. If you
already have an access (e.g. from last year), do not sign up again – simply [log in](login.md).

## Forms that need JavaScript

Most of the portal works without JavaScript in the browser. These parts need it:

| What | Why | Without JavaScript |
|---|---|---|
| every public form with an **e-mail field** (also the sign-up and the newsletter) | the browser solves a small task against spam (about a second, *Checking, one moment please …*) | the form cannot be sent: *Please switch on JavaScript: it is needed for the protection against spam.* |
| questions with a text for a choice (e.g. *Yes, namely:*) | the text box appears only when you take the choice | every text box is always there; whoever types a text without taking the choice is asked about it when sending |
| questions of the kind **Person** with **Another person** | the field for the name appears only with this choice | the name cannot be given |

Every common browser has JavaScript switched on. If a form does not send, check that it is not blocked by an add-on.

## On the website of your organisation

Your organisation can show a form directly on its website. It works the same way: send, confirm the mail, done.

Technical details → [Public forms and portal](../operations/public-forms.md)
