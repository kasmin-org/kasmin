# Automations and approvals

Automations do recurring work: offering free places to the waitlist, sending invoices and reminders, information
before an event, closing an event. Each automation has a **trigger**, an **action** with settings and an
**execution mode**. Everything is recorded: what was planned, who decided, what happened.

*Events → Automations → Automations* (administrators and board can edit; the list is visible to all administrative roles).

## Execution modes

| Mode | Behaviour |
|---|---|
| **Approval required** (default for everything that sends mails or invoices) | The approvers get an e-mail "Automation X would now do Y" with the list of planned actions. Nothing happens until someone decides. |
| **Automatic** | Runs on its own. Safety limit: if a run has more actions than *Maximum actions without approval* (default 200), it waits for an approval anyway. |
| **Manual only** | Runs only with the button *Run now*. |

*End memberships on non-payment* (package 18) always asks the approvers: the mode *automatic* is not offered for it (REST/MCP
answer 422), and even set by other means it waits for the approval – a human decides whether a membership ends.

**Approvers** are everyone with one of the selected roles (default: board and administrator). One approval is enough by default; with
*Approvals needed*, more people have to approve (what one of them leaves out stays out), and one denial cancels. The other
approvers are told who decided.

## Approval by e-mail

- The e-mail contains the planned actions and the buttons **Yes, run it** and **No, cancel**. Each button opens a
  page – **nothing is decided by opening a link** (mail scanners open links automatically). On that page you
  confirm, can untick single actions ("approve with changes") and add a comment.
- Each link is personal, works **once** and expires with the request (default 7 days, `KASMIN_APPROVAL_DAYS`).
  If the second factor is switched on, approvers enter their authenticator code on the page.
- Halfway through, the approvers get one reminder. A request that expires without decision does nothing; the
  approvers are informed (notification topic *Approvals*).
- While a request is open, the scheduler does not create a second one for the same automation and event.
- **Left out stays out** (package 18, 152B) for *Membership fees per period* and *End memberships on non-payment*: an action
  unticked in an approval is remembered and not proposed again day after day – as long as it reads the same (its names, its
  period, its details). An item that changes comes back: a fee left out returns when another member joins the group of the same
  paying person for that period (both are proposed then), and with its next period; a membership left out of the non-payment list
  returns when its last day would change or a further invoice is unpaid or would be cancelled.
- **Propose the ones left out again** (follow-up N1, 163B): if you change your mind – an item was left out by mistake –, the button
  *Propose the ones left out again* on the page of the automation (shown only while it remembers something, with the number in
  the confirmation) forgets every item left out. The next list – dry run, *Run now* or the daily approval request – proposes them
  again **if they are still due**; nothing is done by the button itself, each item needs an approval again. Example: Lou was left
  out of the non-payment list on 23 February; on 1 March the button → the request of 2 March lists Lou again (if still unpaid).
  Recorded in the audit log; over REST `POST /automations/{automation}/left-out/propose-again` and MCP `propose_left_out_again`
  (scope `automations:write`), the number remembered is `left_out` of the automation.
- **Approval per item** (package 17b, 148B): *Membership fees per period* runs in the mode *automatic* and asks the approvers only
  for the membership types with the switch *Approve the invoices before they are sent*; the others are invoiced at once in the
  same run ([Memberships](memberships.md#when-the-invoices-are-made)).

The same decisions are possible in *Events → Automations → Runs and approvals* (the menu shows the number of open requests).
Every run shows its plan and, after execution, the result per action.

## Dry run and "Run now"

- **Dry run** shows what the automation would do now, without changing anything.
- **Run now** starts it at once. If you may approve this automation, it runs directly (you saw the plan);
  otherwise the approvers are asked. Starting it by hand replaces an open approval request of the same automation.

## Triggers

| Trigger | When |
|---|---|
| Only by button | never on its own |
| Daily | once a day after the configured time |
| Days before an event starts | once per event, from *n* days before the start until the start (optionally only one event series) |
| Days after an event ended | once per event, from *n* days after the end, for one week |
| Weekly, monthly, once on a date | after the configured time; day 31 means the last day in shorter months |
| Status of a registration changes | to one of the chosen statuses, optionally only a series and roles |
| Person joins or leaves a group | the chosen group |
| New person, field of a person changes | not for imports and demo data |
| New membership | a membership is added (person page, REST/MCP, confirmed application form; not imports and demo data) – package 17 |
| When a place becomes free | after a cancellation, a declined or expired offer |

The scheduler (cron job, see [Hosting](hosting.md)) checks the automations every hour (`kasmin:automations:run`).

## Own automations

*Events → Automations → Own automation*. They are always created switched off; check them with the dry run first.

1. **Trigger** (see above).
2. **For whom**: the person of the trigger (for changes), participants of the event, members of a group, or all people that fit
   the conditions. Without conditions, *all people* means nobody.
3. **Conditions**: the same rules as for groups (age, membership, role, group, number of events), and *only once per person*.
4. **What happens**, step by step: send a mail, add to or remove from a group, change the status of the registration (confirmed,
   attended, not shown up, cancelled – never past the waitlist), a task for the team (notification topic *Tasks from automations*),
   call webhooks (`automation.custom`), create an invoice draft on an income account and a cost centre of its own (only people with the right to make invoices can add this
   step, see below).

Automations can start other automations; chains are cut after three steps, so nothing runs in circles. A problem in an automation
never stops the change that started it. Shipped automations can be switched off, but not deleted.

### Invoice drafts of an own automation

The step *Create invoice draft* makes a single invoice for the person (to its legal guardian, if it has one – see [Families](families.md)) with one line:
description and amount. Like every line of a single invoice ([Invoices](invoices.md)) the line is booked on an **income account** and a
**cost centre** of the step:

| Field | Suggested (and when empty) | Shown |
|---|---|---|
| *Income account* | *Other income* | while the accounting is used |
| *Cost centre* | the standard cost centre of the income account, otherwise the standard cost centre; it follows the account until another one is chosen | while cost centres are used |

Only active income accounts can be chosen, not *Discounts given*. What the form does not show is not in effect: without the accounting
the draft is booked on *Other income*, without cost centres on the standard cost centre of the account. The dry run names both, e.g.
`Create invoice draft: T-shirt 15 € (T-shirts · Holiday camp)`.

Example: the automation *T-shirts* (participants of an event, by button) creates for 12 participants a draft of 15.00 each on the own
income account *T-shirts* and the cost centre *Holiday camp*. After the approval there are 12 drafts of 180.00 in all; each is checked and
issued as usual, and once issued the camp shows 180.00 income on *T-shirts*:

```text
automation "T-shirts" ──► 12 × draft "T-shirt 15.00" ──► check, issue ──► booking: Receivables 15.00 / T-shirts 15.00 [Holiday camp]
```

The draft is made when the step runs: an account switched off or a cost centre deleted since then **stops the step with an error** (the
run is marked as failed, the team gets the notification *Automation errors*) instead of booking somewhere else unnoticed – choose
another one in the automation. Automations from before 0.34 have neither field and keep the suggestion.

REST and MCP: in `config.steps` of `POST|PATCH /automations` (`create_automation`, `update_automation`) the step `invoice` takes
`revenue_account` and `cost_center` – id or exact name, empty for the suggestion. `GET` shows both with name and id
(`revenue_account`, `revenue_account_id`, `cost_center`, `cost_center_id`); what it answers can be sent back unchanged.

## Schedule

*Events → Schedule* shows everything around an event: its dates, rounds, due dates, automations before and after it (also those that
are switched off) and the runs so far. The dashboard shows the runs of the next 14 days.

## New season

*Events → New season* copies an event and shows before anything is created what will happen: dates, places, prices, schedule, and who
*Start season* would register. The season can be started in the same step; people who may not approve this only send the request.

## Approvals by e-mail

Approvers get **one e-mail with everything that waits for them** instead of one e-mail per request: all requests that came in since the last
summary, each with what would happen and its own buttons *Yes, run it* / *No, cancel*. A request that is still open half-way to its end is
named once more in the next summary.

*Administration → Global settings → Approvals: summary by e-mail at*: the time of day (default 07:00). Several times are possible
(`07:00, 17:00`). Leave the field empty to get every request at once in an e-mail of its own, as before. Open approvals are always
visible on the dashboard and under *Events → Automations → Runs and approvals*, also before the summary is sent.

## Standard automations

Installed with the standard content, **switched off** except *Payment reminders*,
*Correct invoices*, *Registration rounds* and *Membership fees per period* (they only propose, nothing is sent without approval) and
*Joining fee invoice* (package 17: it invoices the joining fee at once, as the switch of the membership type promises) and *End
memberships on non-payment* (package 18: only proposes, always with approval) – review the settings and activate what you need.
*Membership fees per period* only has something to do once a membership type invoices by itself, *End memberships on non-payment*
once a membership type has days for it.

| Automation | Action | Default trigger and mode |
|---|---|---|
| Offer free places to the waitlist | the next person on the waitlist gets an offer with a deadline (default 7 days); mail *Place offered from the waitlist* | when a place becomes free · approval |
| Check the waitlist daily | the same, e.g. after the capacity was raised | daily 08:00 · approval |
| Expire unanswered offers | after the deadline the offer is declined and the place goes to the next person | daily 07:30 · automatic |
| Start season | children of the previous event of the same series are registered if their age still fits; those too old are proposed for the next role (e.g. junior counsellor) or for leaving – as a notice to the team. Children on the waitlist of the previous event stay on the waitlist of the new one, with the date of their first registration, so nobody loses the position | by button · manual |
| Deposit invoices / Balance invoices | invoices of the first / last instalment of the payment plan per paying person, issued and sent ([Invoices](invoices.md)) | by button / 90 days before · approval |
| Registration rounds | offers in the rounds of an event ([Event planning](event-planning.md)); **active** | daily · approval |
| Payment reminders | reminders before and after the due date as set under *Invoice settings* ([Invoices](invoices.md)); **active** | daily · approval |
| Correct invoices | credit note and new invoice where an issued invoice no longer fits; **active** | daily · approval |
| Release places of unpaid invoices | cancels places still unpaid some days (default 14) after the last reminder | daily · approval |
| Membership fees | the yearly membership fees of a chosen year per paying person ([Memberships](memberships.md#membership-types-and-fees)) | by button · approval |
| Membership fees per period | the invoices of the periods (month, quarter, half year, year) of the membership types that invoice by themselves – on the first day of the period or some days before –, one per paying person, membership type and period (package 17, 17b); **active** | daily 06:30 · automatic, approval per membership type |
| Joining fee invoice | the invoice of the joining fee (with instalments: the first one) at once when somebody joins – person page, REST/MCP, confirmed application form (package 17); **active** on a new installation, switched off on one updated to package 17 (151B) | new membership · automatic |
| End memberships on non-payment | ends memberships whose fee invoice is still unpaid the days of their type after the last reminder – on the last day of the last period paid, later unpaid fee invoices cancelled; mail *Membership ended on non-payment* to the member or its legal guardians, a summary to the administrators ([Memberships](memberships.md#ending-on-non-payment), package 18); **active** | daily 09:45 · approval (always) |
| Form reminders | participants (or their legal guardians) with a missing or unconfirmed form – every form with *Send reminders* (e.g. the safety sheet; N4), one mail per family and form with the template of the form –, every 7 days, at most 4 times, for events in the next 60 days; then a "still missing" notification to the team | daily 18:00 · approval |
| Information before the event | template *Event information* to all participants (or their legal guardians) | 14 days before · approval |
| Close the event | registered participants become "attended" | 1 day after · approval |
| Notice: child turns 14 | one notification per child to the team | daily 07:00 · automatic |

While *Use children and legal guardians* is off ([Families](families.md)), *Notice: child turns 14* plans nothing and
*Start season* proposes no next role; mails of all automations go to the person itself.

An invoice run does not name one instalment, as it runs for whatever event it is started with: its setting
*Instalment* is the position in the payment plan of that event – *1st instalment*, *2nd instalment*, *3rd instalment*
or *Last instalment*, in the order of the plan. The form reminders choose their form by its name; a chosen form is reminded of only while it has *Send reminders* (N4).

### Invoice runs of installations from before 0.31

Up to version 0.30 the setting *Instalment* was the internal key of an instalment: the standard automation *Deposit
invoices* had `deposit`, *Balance invoices* had `balance`. Since 0.31 every new instalment gets its key from its name (an
instalment *First payment* gets `first_payment`), so in a payment plan made since then the old setting finds nothing and
the automation plans no invoice. The setting is shown as *Previous setting (deposit)*.

**The update to 0.33 changes this by itself:** where *Deposit invoices* still has `deposit` and *Balance invoices* still has
`balance` – exactly the setting the installation came with –, the setting becomes *1st instalment* and *Last instalment*,
as in a new installation. Nothing else of the automation changes (trigger, mode, *Send*, switched on or off).

```text
Standard automation "Deposit invoices", setting Instalment
        │
        ├── still "deposit" (as installed before 0.31) ──► 1st instalment   (changed by the update)
        ├── another key you chose, e.g. "second" ───────► stays, shown as "Previous setting (second)"
        └── already a position (1st, 2nd … last) ───────► stays

"Balance invoices": "balance" ──► Last instalment; everything else stays.
Own automations with an invoice run always stay as they are.
```

Example: the holiday camp has the payment plan *First payment* 100.00, *Second payment* 100.00 and *Rest*. Before the
update *Deposit invoices* (`deposit`) and *Balance invoices* (`balance`) found no instalment of this plan. After the update
they invoice *First payment* and *Rest*.

Good to know:

- **Why only the unchanged default:** a setting you chose yourself says what you wanted; Kasmin does not guess which
  position of a plan it means. Own automations are never changed. Such settings keep working as long as an instalment with
  that key exists; choose a position in the automation to make them work for every event.
- **Limitation:** the position counts in the order of the plan. If a plan of yours starts with another instalment – e.g. a
  membership fee before the deposit –, *1st instalment* is that one: choose *2nd instalment* in *Deposit invoices* then.
  The same at the end: if an instalment follows the balance (e.g. a bus fee), *Last instalment* is that one – check
  *Balance invoices* after the update if a plan of yours looks like that. By default both automations ask for approval before they
  send anything, and the approval shows the instalment of every invoice.
- **Advantage:** one automation fits every event and every language, whatever the instalments are called.

The update makes the change once; running it again changes nothing.

## Offers in the portal

When a place is offered, the legal guardian sees it on the child's page with **Accept the place** and
**Decline**. Accepting books the place (or makes it a request if the event confirms registrations by hand);
declining or not answering passes it on to the next person on the waitlist.
