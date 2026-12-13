# Public forms and portal – technical details

The short pages for users are [Public forms](../portal/public-forms.md) and [The portal](../portal/overview.md). This page
explains how the public forms and the portal show errors, required fields and the privacy policy, and why (GUI review of
December 2026, findings G2, G9, G12, G27, G33, G37, G38).

## Messages at the field (G2)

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
| Names of the fields | the names the form shows: the own names of the fixed fields ([Fixed fields](fixed-person-fields.md)), *Street*, *Postcode*, *Town*, and `public.attributes` in the language files for the ticks (*privacy policy*, *confirmation of age*). `App\Support\Events\PublicForms::attributes()` |
| Own messages | `PublicForms::messages()`: an invalid e-mail address, the consent to the privacy policy and the tick of the minimum age say what to do ("Please confirm that you have read the privacy policy.") |
| E-mail address | Laravel's rule `email` and `App\Support\Input\EmailWithDomain`: a domain with a dot and a top-level domain of two or more letters (also with umlauts, e.g. `jürgen@müller.de`). Also for the sign-up and the public API, which use the same rules |
| Messages above the form | only those that belong to no field: the check against spam (`pow`). The preview of the portal shows its own |
| Embedded forms (`?embed=1`) | the messages come with the page itself (no session in a frame); the paragraphs below the fields are includes (`public.field-error`), not components, so they see these messages |

Custom questions of a form (`portal.forms.field`, also in the portal) have the same paragraph below the question and mark
their field.

## Required fields (G9)

A required field has the red star of the administration (`<x-required-mark />`, `aria-hidden`: screen readers read the
attribute `required` of the field). Above the form: *Fields marked \* are required.* The address has stars only when the form
requires it; optional ticks (newsletter) have none.

## Check when a field is left (G12)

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

## Age and form of address (G37)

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

## Privacy policy and organisation (G38)

Before, the tick *I have read the privacy policy …* had no link: people agreed to something they could not read. And
neither the portal nor the forms showed whose page it was – only the Kasmin logo.

| What | Where | How |
|---|---|---|
| Address of the privacy policy | *Administration → Organisation*, setting `privacy_policy_url`; REST `PATCH /settings`, MCP `update_settings` (also `clear`) | an address (`url`, at most 500 characters). Kasmin does not write a privacy policy: it is a page of the organisation (its website), as it depends on the organisation and the law of its country |
| Link at the tick | every public form and the sign-up (`public.privacy-consent`, `PublicForms::privacyConsentHtml()`) | the words *privacy policy* link it, `target="_blank"` with `rel="noopener"`: what is typed stays in the form |
| Without an address | system status: **warning** *Privacy policy* with a link to the setting | the text without a link, as before; the form works |
| Name of the organisation | the head of every page of the portal and of the public forms (`layouts.plain`), next to the Kasmin logo | the setting *Name* of the organisation; not during the installation and the upgrade (no database yet), not when the name is still "Kasmin" |
| Invoices in the portal | start page and page of a child | the link says *Invoice R1 (PDF)*: it opens a PDF in a new tab |

### The public logo (247B)

The logo of the mails is private (embedded in each mail). For the head of the portal and the public forms there is a logo of
its own, decided in 247B: *Administration → Organisation → Public logo*.

| What | How |
|---|---|
| Where it is shown | the head of every page of the portal and of the public forms (`layouts.plain`), between the Kasmin logo and the name of the organisation; its `alt` is empty beside the name (decorative) and the name without one |
| Only real images | PNG, JPEG or WebP, recognised by their **content** (finfo and an image the server can read, `PublicLogo::imageType()`), at most 1 MB, at least 16 × 16 px. **No SVG**: an SVG can carry script. The upload field goes through the check of the uploads of 0.65.2 (`Uploads::allowStored`, only its own folder) |
| Storage | the private disk, folder `public-logo/`, a random name of 32 letters and digits with the extension of the type; a replaced or removed logo is deleted |
| Public address | `/logo/<name>` (route `public.logo`, no login): only names of that form in that folder, served with its image type, `X-Content-Type-Options: nosniff` and a cache of one day |
| REST / MCP | `GET /settings` gives `public_logo` as its address (or `null`); `PATCH /settings` / `update_settings` take `public_logo` as base64 (also a data URI) with the same checks, `null` (MCP: `clear`) removes it. The change is in the audit log (`settings.public_logo`) |

## The start page of the portal (G27)

```text
 ┌ Please do ─────────────────────────────────────────┐   all open tasks, most urgent first:
 │ Safety sheet of Kim is missing …       (bold)       │   · forms asked for for events, while registered
 │ General information of Kim is missing …             │   · since N9a also the other forms of each child and of
 │ Pay invoice R1 (50,00 €) by 15.01.2027              │     the adult itself, always (e.g. "General information")
 └─────────────────────────────────────────────────────┘   · invoices, missing phone numbers, the address
 ┌ Kim Ash                          Details → ┐
 │ Safety sheet: Confirmed                     │  the card is a link and says so; below the name
 │ General information: Still missing          │  every other missing form of the child
 └─────────────────────────────────────────────┘
 My data · Own registrations (adults) · Expenses …
```

- **Own registrations (adults)**: the own page of a legal guardian (their registrations and forms). With children the link is
  named so, and shown only when there is something on it: own registrations, events open for adults (`registered_by` *self*)
  or own forms that apply to the person. Without children it stays *My registrations* and is always there.
- `App\Support\People\Tasks` builds the list; `PortalController::childForms()` the lines of the cards.

## Touch targets on phones (G33)

| Control | Before | Now |
|---|---|---|
| ticks and radio buttons | 13 × 13 px | 20 × 20 px, the whole row (the label) 44 px high and tappable |
| links on their own (profile, emergency contacts, mails, help, logout) | 16–20 px high | `inline-flex min-h-11 items-center`: 44 px |
| invoice in the list of the start page | the number (19 × 16 px) | the whole row; the *Payment data* stay above it |
| invoice on the page of a child | the number | the whole row, 44 px |
| buttons | 48 px (py-3) | unchanged |
| `<details>` summaries | 16 px | 44 px |

The rules are in `resources/css/app.css` (layer `base`), so they hold for every page of the portal and of the public forms;
the administration (Filament) follows in N9c.

## Limits

- The check in the browser does not know the custom questions of a form (choices, numbers): they are checked by the server
  and show their message below the question after sending.
- The messages of Laravel for other rules (e.g. "may not be greater than 120 characters") stay general; the fields limit the
  length while typing (`maxlength`).
