# Forms of the administration – technical details

> German version: [docs/de/operations/admin-forms.md](../de/operations/admin-forms.md).

How the forms of the administration check what is typed in, show dates and name records, and why. The public
forms and the portal have their own page: [Public forms and portal](public-forms.md).

## Messages at the field

The browser used to check a form before Kasmin saw it: an empty required field showed the browser's bubble – in the language
of the browser, only for the first field and only for a few seconds. Now every form of the administration has `novalidate`
(`resources/views/filament/no-browser-validation.blade.php`, a render hook at the end of the page). Kasmin checks on the
server and shows **every** message below its field at once; it stays until the value is right.

- Livewire sets the attributes of a form again when it updates the page; a `MutationObserver` gives every new or changed
  form `novalidate` again.
- Without JavaScript the administration does not work at all (a notice covers it), so there is no case without the checks of
  Kasmin.

## Check when a field is left

| Field | Rule |
|---|---|
| e-mail address | Laravel's `email` and `EmailWithDomain` – a domain with a dot (*eva@x* is refused), as in the public forms |
| mobile number | the rule of the contact data (`ContactDetails::mobileRules()`) |
| postcode | letters, digits, spaces and hyphens |
| date of birth | a date not in the future |

`App\Filament\Support\CheckOnBlur` makes a field `live(onBlur: true)` and checks only this field on the server
(`validateOnly`) when it is left. A wrong value has its message at once; it disappears as soon as the value is right. Saving
checks every field again. One request per field left – only for these fields, not for every field of a form.

## Dates

Every date in Kasmin is **typed or picked** – in the administration, in the portal and in the public forms. The button in the
field opens the calendar of the device.

| Typed | Kasmin reads |
|---|---|
| `18.12.2026`, `18.12.26`, `18/12/2026`, `18-12-2026`, `18 12 2026` | 18 December 2026 |
| `18122026`, `181226` | 18 December 2026 |
| `2026-12-18` | 18 December 2026 |
| `3.5.48` as a date of birth | 3 May 1948 – never in the future |
| `3.5.48` in any other field | 3 May 2048 |

- The day always comes first, also in English: `12/18/2026` is no date. Times: `14:30`, `14.30`, `1430`, `930` or `14`.
- When you leave the field, the date is shown as the language writes it. A text that is no date stays as you typed it, with a
  message at the field; it is never saved.
- On a page without a form (reports, statistics) the page keeps the last date until the new one is right.
- The portal and the public forms also work without JavaScript: the server reads the same texts.
- REST and MCP take `2026-12-18` only.

For developers: `DatePicker`, `DateTimePicker` and `TimePicker` are declared as usual; `App\Filament\Support\DateField` sets the
view, the rule and the message for all of them. A date of birth is `DateField::birthDate()`. In Blade pages:
`<x-admin-date>` (administration) and `<x-date-input>` (portal, public forms) with `DateText::merge()` in the controller. The
browser (`resources/js/date-text.js`) and the server (`App\Support\Input\DateText`) are tested with the same cases
(`tests/Fixtures/date-texts.json`).

## Names and layout

- **Whole name.** A person is named with first and last name in the title (*Edit Julian Baumgartner*), the breadcrumbs, the
  dialogs and the global search (`PersonResource::getRecordTitle()`).
- **Whole width.** The sections of the person form span the whole width like *Notes*; two columns from a tablet on.
- **No abbreviations.** *Country* instead of *Country (ISO)* (the field still takes the ISO code and the name, see
  [Contact data and country](contact-details.md)); the event list says *Waiting list 26* instead of *WL 26*.

<a id="buttons-dialogs-and-empty-lists-g4-g14-g35-g36"></a>

## Buttons, dialogs and empty lists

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

<a id="drafts-in-the-browser-g13"></a>

## Drafts in the browser

The form of an event and the one of a mailing take time. The warning before leaving the page helped, but not when the session
ran out, the browser crashed or the battery of the phone was empty. Now (`resources/views/filament/form-draft.blade.php`,
`App\Filament\Support\FormDraft`):

```text
 form changed, not saved ──► every 3 s: draft in localStorage   (key: page · record or "new" · person)
 saved                    ──► draft removed
 page opened again, draft differs from the form ──► bar "Unsaved draft of 13 Dec 2026, 20:15 in this browser."
                                                     [Restore] ─► the form gets the draft, still to be saved
                                                     [Discard] ─► draft removed
```

- **Pages:** create and edit an event, create and edit a mailing.
- **Not in a draft:** files chosen for upload (the picture and the documents of an event, the attachments of a mailing) – a
  browser cannot keep them.
- **Only in this browser:** nothing goes to the server before *Save*; another device or browser does not see the draft. The
  key names the person, so that two people on one computer do not get each other's draft. A draft stays until it is saved,
  restored or discarded – on a shared computer, discard it.
- While a draft is offered, the form does not overwrite it.

## The pages of an event

- **Sub-navigation** (`EventResource::getRecordSubNavigation()`, at the top): *Registrations* (`EventRegistrations`, a view
  page with only the lists of registrations and of the waiting list, for everybody who may open the event), *Edit*,
  *Schedule*, *Groups, rooms, duties* and, for a date of a recurrence, *Recurring dates*. The row action *Registrations* of the
  list and the dashboard lead there. There is no separate overview page: the tile of the event on the dashboard is the
  overview.
- **Tabs** in the form (`Tabs`, `persistTabInQueryString`): *General*, *Roles and places*, *Prices and instalments*.
  Filament opens the tab of the first field with an error. The key of a tab must not be the name of a list in it (`tab-roles`, not
  `roles`): the buttons of the list would not be found.
- **Collapsed:** *More details* and every saved role and instalment (`EventForm::roleSummary()` and `installmentSummary()` as labels).
- **Functions that few events need** (`App\Filament\Support\MoreFunctions`, `FormFunction`): a button adds the section with its fields, what is
  filled in is always shown. Nothing about it is stored. While a function is not shown, hidden fields store its empty values, without the
  rules of the fields and only for who may change them, so no error can stand in a field that nobody sees.
- **More actions** (`ActionGroup`): cancel, take place after all, delete – also *Delete* of a person.
