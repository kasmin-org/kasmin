# Settings and switches

> German version: [docs/de/operations/settings-switches.md](../de/operations/settings-switches.md).

Every settings page of the administration follows one rule. This page explains it, why it is so, and its
limits. The short version for users is on the pages of the settings themselves ([accounting](../admin/accounting.md#accounting-settings)).

## The rule

| Element | Behaviour |
|---|---|
| **Switch** (toggle) | takes effect at once: flipped, it is saved; *Saved* with *Undo* at the top right for about 5 seconds |
| Switch **with consequences** | a dialog names the consequences first; the switch keeps its position until the dialog is confirmed; *Cancel* leaves it as it was |
| **Dependent** switch | locked while the switch it depends on is off, with the hint what to switch on first (e.g. *Ask on other public forms* needs *Use the newsletter*) |
| **Locked** switch | pale and grey; where a switch cannot work it shows *off* and says what to do instead (automatic updates in Docker: *Not available in Docker – update the container image*) |
| Switch **with a value** | switching on opens a dialog with the value, filled in with a proposal; switch and value are saved together; while on, the value and *change* stand next to it; switching off asks briefly |
| **Form** (text, choice, check box) | *Save* per section (Enter in a field saves all sections); *Saved* at the top right, without *Undo*; leaving with unsaved changes asks *Discard changes?* |
| **Floating Save** | as soon as a form or a settings page holds something unsaved, *Unsaved changes* with *Save* appears at the bottom right and moves along while scrolling; it sends the form as its own *Save* (settings pages: every section) and disappears once everything is saved |
| Column **Active** in a list | a switch: one click, saved at once, *Saved* with *Undo*; only with the right to edit the record |
| Error | stays at the top right until it is closed; the reason is the one the REST API gives as well |

Notifications are in a region with `role="status"`: screen readers announce *Saved* and errors. All dialogs are opened and
closed with the keyboard; the focus goes into the dialog and back to the switch.

The floating *Save* is on every page that creates or edits a record and on every settings page – not on lists,
whose dialogs have their own buttons, and not for switches, which are saved at once: the fields of the switches are left out
of its check (`instantSwitchKeys` of the page), so it never appears for a switch, also not while a dialog asks first. It uses the same check as the warning
before leaving the page (the data of the form against the hash of what was saved) and looks again about twice a second. It is
a normal button in the tab order after the form, with a visible focus; a screen reader hears *Unsaved changes* once when it
appears (a separate region with `role="status"`). While saving it is disabled, like the button of the form. When it disappears after saving while it had the focus, the focus goes to the heading of the page.

```text
 flip switch ──► consequences? ──yes──► dialog ──Cancel──► springs back
        │                │                └──Switch on/off──┐
        │                no                                  ▼
        └─ with value? ──yes──► dialog with proposal ──► service (checks, audit log)
                                                          │            │
                                                      refused        saved
                                                          │            │
                                               error stays,     "Saved" + "Undo" (5 s)
                                               switch back      menu rebuilt if parts appear/disappear
```

## Which settings are switches

| Page | Switches that take effect at once | Switches with a value |
|---|---|---|
| Finance → Settings → Accounting | Use accounting (asks), Use cost centres (set-up dialog on, asks off), Use funds, Use budgets, Use expense claims, Fixed assets and deferrals (asks on), account numbers, four-eyes principle (asks off) | delete receipt files after (years, proposal 7), delete IBAN copies after (days, proposal 60) |
| Administration → Global settings | Use children and legal guardians (asks), letters by post (off: asks), automatic updates | behind a proxy (kind and addresses) |
| Finance → Settings → Invoices | attach the paid invoice | numbers per year (number format, proposal `{year}-…`) |
| Communication → Newsletter | ask on public forms | newsletter (sign-up form) |
| Communication → Mail | – | mail test mode (address) |

Lists with the column *Active* as a switch: forms, public forms (asks before switching off a form with open submissions:
links not yet confirmed or waiting for approval), automations, webhooks, organisations, own fields of people (also
*Required*; never for automatic numbers). Not switches on purpose: API tokens (security data), roles (administrator),
consents, membership types (fee), mail templates (standard), cost centres (calculated), participations (reserved place),
mails (edited) – there a click has consequences that need the form.

Inside forms (create and edit) there are no switches any more, only check boxes – they are saved with the form.

## Undo

*Undo* sends only a random token; what it undoes is kept on the server in the session for five minutes, once, for the page
that made the change. It goes through the same checks as a switch by hand: an undo never allows more (example: switching
the accounting back off after something was booked is refused with the reason). A retention period that would let the
nightly run delete more needs the typed sentence again – undoing such a change is refused; use the dialog. The message
says so: *Undo is not possible here: with the earlier period, the nightly run would delete 2 receipt files and no IBAN copies.
That needs your confirmation – flip the switch by hand and type the sentence the dialog shows.*

## Rights

Every switch is checked again on the server for each click (the page, the record, the rule of the service). The
switches *Use cost centres*, *Use funds*, *Use budgets*, *Use expense claims* and *Fixed assets and deferrals* belong to the accounting settings: whoever may edit them
(*Finance – edit*) switches them – in the admin interface, over REST (`finance:write` or `settings:write`, also
`POST /accounting/cost-centers/switch-on`) and over MCP. Before, they were in the global settings (administrators).

A field of a section is checked against the switch **as stored**, not as the browser shows it: while *numbers per year*
is on, a number format without `{year}` is refused (example: `R-{number}` → error; `{year}-R-{number}` → saved). The
column *Active* of webhooks is switched only by administrators, like the page.

## Switched-off parts are gone

| Switch off | Admin interface (menu and address) | REST / MCP |
|---|---|---|
| Use accounting | pages of the accounting 403 | 409 |
| Use cost centres | *Cost centres* 403 | `/accounting/cost-centers…` 409 (switch-on stays open) |
| Use funds | *Funds* 403 | `/accounting/funds…` 409 |
| Use budgets | budget report and dialogs gone | budget endpoints 409 |
| Use expense claims | *Expense claims* 403, not in the portal | `/expense-claims…` 409 |
| Fixed assets and deferrals | *Fixed assets*, *Deposits* 403, no report of the assets | `/accounting/assets…`, `/accounting/deferrals…` 409 |
| Use letters by post | *To print*, labels, *by post* not there | print queue and labels 409, `postal_mail` and `by_post` 422 |
| Use children and legal guardians | guardians and children not offered | linking a legal guardian 422 |
| Newsletter | no mailing as newsletter | 422 |

A switch that makes pages appear or disappear loads the page again, so that the menu is right at once.

**All of them at a glance:** *Administration → Global settings* has the switches for everybody and, below *Further functions*, every
function that is switched on another page, with its state and a link to its switch.

## Limits

- The warning about unsaved changes is the browser's question; it cannot be worded by Kasmin.
- *Undo* is offered only while the notification is shown (about 5 seconds; hover pauses it).
