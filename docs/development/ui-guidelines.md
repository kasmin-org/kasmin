# User interface guidelines

This page says how the user interface of Kasmin is built and what every change to it follows: the administration, the
portal and the public forms. The
[development guidelines](guidelines.md) still apply alongside; technical details are on the linked pages under
*Operations*.

At the end there is a [checklist](#checklist-before-every-commit) to go through before every commit that touches the
user interface.

## 1. Principles

- **Built for volunteers:** someone who opens Kasmin once a month finds their way without training. Every page explains
  in one sentence with an example what it is for, and has *Help for this page*.
- **The frequent first:** frequent tasks take few clicks; rare things are collapsed, dangerous things tucked away.
- **Nothing gets lost:** no input, no search, no filter.
- **Undo instead of asking:** only actions with consequences ask first, and then they name the consequences.
- **One term per thing:** the [glossary](guidelines.md#terms-glossary) applies. A link is named exactly like the menu
  item it leads to.
- **The same looks the same:** the reusable building blocks named below come before own solutions.

## 2. Language and texts

- Plain language, short sentences, no jargon and no abbreviations ("Warteliste", not "WL"; "Land", not "Land (ISO)").
  Numbers like "19/20 (+26)" are written out or explained by a tooltip.
- **Form of address:** the formal "Sie" everywhere, also in the mails that come with Kasmin; who wants another one changes the template.
- **Buttons say what happens:** "Person anlegen", "Als Entwurf speichern", "3 Mitgliedschaften beenden", "Als weitere
  Termine kopieren" – not "Erstellen", "Bestätigen" or "Wiederholen". "Create & create another" only where several are
  really created in a row.
- **Help texts:** one sentence, with an example if needed; more behind *More*. No logical operators (AND/OR) but words
  ("Alle zusammen", "Nur wer beides ist") or a preview in words ("Geht an 27 Erziehungsberechtigte …").
- **Placeholders** fit the field ("Mailvorlage wählen", "Alle" for filters), never "Select an option".
- **Titles** name the record in full ("Julian Baumgartner bearbeiten"); the page that shows a record has its name alone ("R1").
- All texts are in `lang/de` and `lang/en`; new standard texts of Filament are adapted in `lang/vendor`.

## 3. Forms

- **Required fields** carry the red asterisk, in the administration as in public forms.
- **Errors are at the field:** the message right below the field, the field outlined in red (`aria-invalid`,
  `aria-describedby`), focus on the first field with an error, all errors at once. Field names in messages are the names
  shown and written as shown ("Passphrase", not "passphrase"), never the technical ones. The administration uses Kasmin's validation, not the bubbles of the browser
  (`novalidate`).
- **Every field whose value has a form is checked when it is left:** e-mail (with a dot in the domain), telephone, postcode, date and time, number and amount,
  IBAN and BIC, web address, password, code, length, required, and two fields that belong together (from – to, end after start; the other one is
  checked again as well). In plain words, with an example; never red at the first character; an empty required field is said when it is left; the
  message goes as soon as the value is right. The server checks everything again.
  - *Administration:* nothing to add. The rules of a field (`email()`, `tel()`, `url()`, `numeric()`, `minValue()`, `afterOrEqual()` …) are checked in the browser
    as well, without a request (`FieldChecks`). A rule of its own is a class with `BrowserCheck`, not a closure; `regex()` always comes with a message
    (`validationMessages()`). What only the server knows, such as an address somebody else has, takes `CheckOnBlur::apply()`: one request, only when the value
    has changed. A name that is taken is said when saving. `FieldChecksTest` names every field that misses this.
  - *Portal, public forms, login, installer:* the layout brings the check (`resources/js/field-check.js`). It reads `type`, `required`, `min`, `max`, `pattern` with
    `data-message`, and `data-check` (`iban`).
  - **Two fields never share a name** with values of different kinds (a number and a date): Filament reads the one as the other and loses it.
  - **What is stored stays:** a rule that comes later never complains about a value nobody has changed, and never keeps the rest of a record from being saved
    (`StoredValue`, the argument `$stored` of `PhoneNumber`, `EmailWithDomain` …). A pair (`FieldChecks::notBelow()`) counts as unchanged while both values are.
  - **Telephone numbers** have one rule everywhere, also in REST, MCP and the import (`PhoneNumber`): digits, spaces and `/ ( ) - .`, a `+` only at the
    beginning, never letters. Copied signs that look the same are read as the ordinary ones, also in IBAN and BIC (`PlainText`).
- **When an empty field means something special** (no end, never, at once, until the start of the event), it says so or
  is a choice of its own; it never stands for something on its own. An optional end is a check box with the value to the
  right of it (below it on a phone) and, without the tick, one sentence about what holds instead: `OptionalEnd::make()`,
  and `OptionalEnd::choice()` where another rule applies without a value. Stored values keep their meaning (`null`, `0`,
  `''`); with the tick the value is required. Legal periods have no check box.
- **Codes from a mail** always have six characters (`K7M-2QX`, `Base32H`) and the field `<x-code-field>`: it takes nothing but a code and finds it in a pasted
  line. On the server `Base32H::code()` reads what was typed.
- **A new password** has the fields `<x-password-fields>`: they say while somebody types how many characters are missing, and turn red only once something
  is really wrong (too short when the field is left, the repetition as soon as it differs). Where the password may stay empty, a note says what that
  means while it is.
- **Sensible defaults:** the country of the organisation, usual values, proposals instead of empty fields.
- **Date fields** are typed or picked, everywhere the same field, shown as `DD/MM/YYYY` (German `TT.MM.JJJJ`) whatever the language of
  the browser ([Date fields](../administration/dashboard.md)).
- **Long forms** have tabs or sections; rare fields are collapsed under *Weitere Angaben*; repeated blocks (e.g. roles)
  are collapsed and show a summary.
- Forms use the **full width** where fields would otherwise be cut off.
- **Saving:** with *Save* and *Cancel*; forms contain no switches, only check boxes. As soon as something is unsaved, the
  floating button "Ungespeicherte Änderungen · Speichern" appears at the bottom right (`FloatingSave`). Leaving the page
  with unsaved changes asks first (`unsavedChangesAlerts()`).
- **Drafts:** long forms (event, mailing) keep a draft in the browser and offer "Entwurf vom … wiederherstellen?"
  (`FormDraft`).
- Details: [forms of the administration](../administration/dashboard.md).

## 4. Switches and settings

- **A switch takes effect at once:** saved when flipped, *Saved* with *Undo* at the top right (`InstantSwitch`,
  `HasInstantSwitches`, `Undo`). Switches never trigger the floating save button.
- **Switches with consequences** ask first in a dialog that names them; the switch only flips after confirming. A switch
  with a value opens a dialog with the value (with a proposal).
- **What belongs together stands together.** A switch with settings of its own is in the same section, directly above them. They are shown
  only while it is on (`SettingsPage::settingsOf()`), also a switch that depends on another one: flipped, they appear or disappear at once,
  without loading the page again. Only switches without settings are collected in a section at the top. A section with fields has its own
  *Save*, a section that shows only switches has none.

  ```text
  Automatic updates
  (o) Install new versions automatically          switch: saved at once
      Days after the release [10]  Time [05:00]    fields: shown only while it is on, saved with "Save"
  ```

- **Switched off, nothing is lost:** stored values stay and are there again when it is switched on. A hidden field is never checked, so it
  cannot stop the page from being saved; what was typed into it and not saved is forgotten. What is typed in other fields stays: a switch
  that rebuilds the menu loads the page again only once nothing is unsaved.
- What a switch says must be true: a function that is on but still needs something (an address, a passphrase) says so where it is
  switched on, on its page and in the system status. A setting that works only with something elsewhere names that with its state and a link.
- **No field without effect.** A choice in a form that does nothing at the moment is hidden; where something is entered already, it stays
  with a note that says why it has no effect. **Help texts** name the real values ("at 05:00, once it has been out for 10 days") and the
  place as the page shows it.
- **Locked switches** (the person may not change them, or this server cannot do it) look pale, show their actual state and say why.
- A switch never allows more than the form before it and is checked on the server for every click; a switch that hides a
  part rebuilds the menu at once, and the part is gone by address and REST/MCP as well (a test per switch). A setting that hides fields
  is part of the key of the settings search (`SettingsSearch::cacheKey()`). It calls the same service as
  REST, and *Undo* only goes through `Undo`.
- Error messages stay until they are closed (`TimedNotification`).
- Details: [settings and switches](../administration/system.md).

## 5. Actions and confirmations

- **Dangerous actions** (delete, cancel) are under *Weitere Aktionen*, never large red buttons next to the actual work.
- **Confirmations** only for actions with consequences; they name the consequences, the count and, for up to 5 records,
  the names. The confirm button repeats the action with the count ("3 Mitgliedschaften beenden").
- **The button of a dialog** has the name of the action by itself (`AppServiceProvider`), never "Absenden" or "Bestätigen". Where
  that name is a noun ("Rechnungslauf"), say what happens with `modalSubmitActionLabel()` ("Entwürfe anlegen", texts in `admin.do`).
- **Bulk actions:** the button names the count ("Aktionen für 3 Personen"); the menu cuts no entry off (`ListDefaults`).
- Where possible, *Undo* instead of asking.

## 6. Lists

- Search, filters and sorting stay for the session (`ListDefaults`; do not switch it off per table). Active filters are
  removable chips above the table; the counter at the filter icon appears only while filters are active; *Reset* is
  neutral, not red.
- Filters have understandable names ("Mitgliedsstatus", "Stichtag").
- **Yes/no columns** where *no* is the normal case are a `FlagColumn`: an empty cell for no, a neutral badge for yes. Never
  a red X for a normal state. Where both answers matter equally, icons stay.
- **Empty lists** explain in one sentence what the list is for and offer the first entry (`emptyStateDescription`,
  `emptyStateActions`), with a fitting icon.
- Hidden fixed person fields do not appear as a column either.
- Number badges in the menu have a tooltip saying what they count (`navigationBadgeTooltip`).
- Details: [lists of the administration](../administration/dashboard.md).

## 7. Navigation, dashboard and page structure

- **One level per purpose:** the top menu for areas, the sidebar for pages, tabs below the page title only within a page.
  No sticky, cut-off tab bars.
- **Sub-pages of a record:** a record with several parts has a sub-navigation (e.g. event: Anmeldungen · Bearbeiten ·
  Zeitplan · Gruppen). The most frequent task can be reached directly from the list.
- **Dashboard "Heute zu tun":** warnings first (e.g. bus overbooked, registration closing within 7 days), then only rows
  with a count above 0; the rest becomes "Alles andere erledigt". Empty tiles say so or are left out.
- **Blocks of the dashboard** (`App\Support\Dashboard`): a new one gets its entry in `BlockTypes` with the right it needs, its figures in
  `BlockData` – always worked out for the viewer – and a view; figures that take long are loaded after the page (`later`).
- **System notices** take one line on ordinary pages; in full only on the dashboard and the system status. *Remind me
  later* hides them for 7 days, never for good.

## 8. Public forms and portal

- A header with the name and the logo of the organisation.
- The consent to data protection links the privacy policy of the organisation (`http`/`https` only); if it is missing,
  the system status warns.
- Links to files say so ("Rechnung R1 (PDF)").
- Notes about age only when they apply: an empty tick asks for the confirmation; the text for children only for a date of
  birth below the minimum age.
- **Portal:** the start page shows "Bitte erledigen" at the top with all missing details and open invoices per child;
  cards that lead to a page look clickable ("Details →"); areas without content do not appear.
- Every public form keeps working without JavaScript (checked by the browser and the server).
- The installer, the portal and public forms stay without Filament and Livewire. A searchable field there uses a small
  own script and stays a normal field without JavaScript.
- Details: [public forms and portal](../events/registration.md).

## 9. Phones

- No tables that scroll sideways: on a phone every row shows the name, a status badge and the key number; further columns
  only from `md` (`visibleFrom('md')`). A column only for phones (`hiddenFrom('md')`) is left out of the export.
- Touch targets of at least 44 px below a width of 768 px; check boxes 20–24 px; whole rows tappable where they lead to a
  record.
- Tabs that do not fit the width become a select list on phones (`RelationTabsAsSelect`).
- Every new page is checked at 390 × 844.

## 10. Accessibility

- Goal WCAG 2.2 AA for the portal, public forms and login; the administration as far as possible.
- Visible focus: one ring of 3 px with a gap of 2 px in the focus colour (`:focus-visible`) for links, menus, buttons, table
  rows and fields – in the admin interface, the portal, the public forms and the installer.
- Colours: the named tokens of `resources/css/app.css` (the installer: `ks_palette_css()`, the admin interface: the shades
  of `primary`), no colour values in views: text with a meaning takes `var(--kasmin-bad)`, `--kasmin-warn`, `--kasmin-good` or
  `--kasmin-muted`, which fit the light and the dark theme. The Kasmin green `#1da029` is for the logo only, never text or a button.

  | Role | Token | Value |
  |---|---|---|
  | Button / hover | `bg-kasmin-600` / `hover:bg-kasmin-700` | `#187f22` / `#0e5216` |
  | Page / surface | `bg-kasmin-page` / `bg-white` | `#f4f5f4` / `#ffffff` |
  | Text / grey text | `text-kasmin-text` / `text-kasmin-muted` | `#18241a` / `#4d5a4f` |
  | Link | `text-kasmin-link` | `#0e5216` |
  | Frame of a field (3:1) / decorative line | `border-kasmin-field` / `border-kasmin-line` | `#6f7a70` / `#d5dad5` |
  | Focus ring | `--color-kasmin-focus` | `#0b3d10` |
  | Hints with an edge on the left | `notice-success`, `notice-info`, `notice-warning`, `notice-error` | |

- Contrast: text and placeholders at least 4.5:1, controls and focus at least 3:1. A plain field in a Blade view of the admin area gets its
  frame from the class `kasmin-input`.
- Every field has a visible label; information never only by colour or icon (screen readers and the export get the text,
  e.g. "Nein").
- Messages like *Saved* with `role="status"`; *Skip to content*, `lang`, landmarks.

## 11. Security in templates

- Output with `{{ }}`; `{!! !!}` only for checked HTML from an `HtmlString` of escaped parts, listed in
  `TemplateEscapingTest`. Never attributes with `{!! !!}`.
- Texts in JavaScript with `@js()`, never `'{{ … }}'`.
- Links from settings only with `http`/`https`.

## Checklist before every commit

Before a commit that changes the user interface, check these points (pull requests: tick "UI checklist checked"):

1. Terms follow the glossary; links are named like their target.
2. Buttons say what happens; titles name the record.
3. Required fields with an asterisk; errors at the field, in plain words, with the name as shown; every field with a recognisable form (e-mail, telephone, date,
   number, IBAN, web address, length, from – to …) is checked when it is left and never red at the first character; stored values are left alone.
4. Sensible defaults; dates as the language writes them.
5. Rare things collapsed; long forms with tabs or sections and a draft.
6. Saving: switches at once with *Undo*, forms with *Save*, floating button, warning when leaving.
7. Switches with consequences ask first and flip only after confirming; a switch stands directly above its settings, which are shown only
   while it is on; no field without effect.
8. Dangerous actions under *Weitere Aktionen*; confirmations name consequences, count and names.
9. Lists: search and filters stay, chips, `FlagColumn` instead of a red X, empty state with explanation and action.
10. Phone (390 px): no sideways scrolling, touch targets of 44 px.
11. Keyboard: everything reachable, focus visible; contrast 4.5:1.
12. Form of address "Sie"; texts in `lang/de` and `lang/en`.
13. Public pages: name and logo of the organisation, privacy policy linked, works without JavaScript.
14. No `{!! !!}` without a check; texts in JavaScript with `@js()`.
15. Tests for the behaviour; documentation where it helps; CHANGELOG.
