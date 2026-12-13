# Forms of the administration – technical details

> German version: [docs/de/operations/admin-forms.md](../de/operations/admin-forms.md).

How the forms of the administration check what is typed in, show dates and name records, and why (GUI review of December
2026, package N9b). The public forms and the portal have their own page: [Public forms and portal](public-forms.md).

## Messages at the field (G3)

The browser used to check a form before Kasmin saw it: an empty required field showed the browser's bubble – in the language
of the browser, only for the first field and only for a few seconds. Now every form of the administration has `novalidate`
(`resources/views/filament/no-browser-validation.blade.php`, a render hook at the end of the page). Kasmin checks on the
server and shows **every** message below its field at once; it stays until the value is right.

- Livewire sets the attributes of a form again when it updates the page; a `MutationObserver` gives every new or changed
  form `novalidate` again.
- Without JavaScript the administration does not work at all (a notice covers it), so there is no case without the checks of
  Kasmin.

## Check when a field is left (G12)

| Field | Rule |
|---|---|
| e-mail address | Laravel's `email` and `EmailWithDomain` – a domain with a dot (*eva@x* is refused), as in the public forms |
| mobile number | the rule of the contact data (`ContactDetails::mobileRules()`, 215A) |
| postcode | letters, digits, spaces and hyphens |
| date of birth | a date not in the future |

`App\Filament\Support\CheckOnBlur` makes a field `live(onBlur: true)` and checks only this field on the server
(`validateOnly`) when it is left. A wrong value has its message at once; it disappears as soon as the value is right. Saving
checks every field again. One request per field left – only for these fields, not for every field of a form.

## Dates (G7)

Date fields use Filament's own picker (`native(false)`, set for every `DateTimePicker` and `DatePicker` in
`AppServiceProvider`). It shows the date as the language of the installation writes it (*31.12.2026*, *31 Dec 2026*) – the
browser's field showed the format of the browser (*12/31/2026* with an English browser) and was cut off in narrow columns.
The value stored is the same (`Y-m-d`, date and time in the time zone of the settings).

Limit: a few simple date fields outside Filament's forms (statistics, reports, the season wizard) are still the browser's.

## Names and layout (G11, G20, G22)

- **Whole name.** A person is named with first and last name in the title (*Edit Julian Baumgartner*), the breadcrumbs, the
  dialogs and the global search (`PersonResource::getRecordTitle()`).
- **Whole width.** The sections of the person form span the whole width like *Notes*; two columns from a tablet on.
- **No abbreviations.** *Country* instead of *Country (ISO)* (the field still takes the ISO code and the name, see
  [Contact data and country](contact-details.md)); the event list says *Waiting list 26* instead of *WL 26*.

## Buttons, dialogs and empty lists (G4, G14, G35, G36)

| Where | Before | Now |
|---|---|---|
| page that creates a record | *Create* | *Create person*, *Create event* … (`NamedCreateButton`; the German title says *Person anlegen*) |
| new mailing | *Create*, *Create & create another* | **Save as draft** only – nothing is sent before the preview |
| bulk action *End membership on …* | heading without a number, *Confirm* | *End the membership of 3 people*, up to five names, **End 3 memberships** |
| event page | *Repeat* | **Copy as further dates** – what it does: further dates as copies of the event |
| empty list | grey *X* and *No mailings* | a neutral symbol for every list; mailings, events and people say what they are for and offer the first one |
| choice fields of mailings and events | *Select an option* | what an empty choice means (*No group*, *All statuses*, *Choose a mail template*) |

The texts of the recipients of a mailing are one sentence with *More* (the [technical page](mailings.md)); the preview says
in words who gets the mailing.
