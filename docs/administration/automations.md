# Automations and approvals

## What is it for?

Automations do recurring work: offer free places from the waitlist, send invoices and payment reminders, invoice membership fees. Each
has a **trigger** (when), an **action** (what) and a **mode** (with or without asking first). Kasmin records what was planned, who
decided and what happened.

*Administration → Automations → Automations*. All roles for the admin interface see the list; *Administrator* and *Board* may change
it (area *Automations* with *Edit*).

## When do I use it, when something else?

- **Something should happen regularly by itself:** an automation. The ones that come with Kasmin cover the waitlist, payment
  reminders, membership fees and form reminders (see below).
- **You want to send something to many people once:** a [mailing](../communication/mailings.md).
- **You want to change the status of many registrations:** the bulk action *Change status* in the list of registrations.
- **A mail should go out when something happens** (new person, registration confirmed, joined a group): an own automation.

## Example

The **Sportverein Beispieltal** switches on *Payment reminders*. Every day at 09:00 Kasmin checks the open invoices. On 8 March three are
overdue. The approvers get a mail: "The automation Payment reminders would now carry out 3 actions". Clara Muster opens the request,
deselects one invoice because the payment is already on its way, and approves the other two. Two reminders go out. Everything is in
*Runs and approvals*.

## How to do it

### Check and switch on an automation

1. *Administration → Automations → Automations*, open an automation.
2. Check the trigger, the settings and the **mode**:
   - **Asks first** (preset for everything that sends mails or invoices): Kasmin plans, the approvers decide.
   - **Runs by itself:** without asking. A run with more than 200 actions waits for an approval anyway.
3. **Dry run** shows what would happen now, without changing anything.
4. Switch **Active** on and save. To stop an automation, switch it off.

**Run now** starts it at once, also a switched-off one. If you may approve this automation, it runs directly because you have seen the
plan; otherwise Kasmin asks the approvers. A start by hand replaces an open request of the same automation.

*End memberships on non-payment* always asks first; a human decides whether a membership ends.

### Approve or deny a request

**Approvers** are everyone who may change automations. One approval is enough, and one denial cancels. The other approvers learn who
decided.

1. The mail lists the planned actions. Click **Review and decide**. The mail decides nothing; after the normal login you land in the
   admin interface, even if the mail was forwarded.
2. *Administration → Automations → Runs and approvals*: Open the request. The menu shows the number of open ones.
3. Deselect single actions, add a **comment** if you like, and click **Approve** or **Approve the selected items**, or **Deny**.

After the run, each run shows its result per action. A request expires after **7 days** (*Administration → Global settings → Notifications and approvals →
Days an approval request stays open*). Halfway, the approvers are reminded once. A request without a decision does nothing. While one is
open, Kasmin does not create a second one for the same automation and event.

Approvers get **one mail with everything that waits** instead of one mail per request: *Administration → Global settings → Notifications and approvals →
Approvals collected by e-mail at* (preset 07:00; several times separated by commas; without the tick every request is sent at once,
and what still waits for the summary when you switch it off comes in one mail right away). Open approvals are always on the
dashboard too.

### Propose items you left out again

With *Membership fees per period* and *End memberships on non-payment*, Kasmin remembers what you deselected and does not propose it
again every day – as long as it is unchanged. If you deselected something by mistake: on the page of the automation, **Propose the ones left
out again** (only visible while it remembers something). The next list names them again if they are still due; each needs an approval again.

### Create an own automation

*Administration → Automations → Own automation*. It is created switched off; check it with the dry run first.

1. Choose the **trigger** (table below).
2. **For whom:** the person of the trigger, participants of an event, members of a group, or all people who fit the **conditions** (the same
   [rules as for groups](../people/groups.md#rules); without conditions, *all people* means nobody). *Only once per person* prevents repeats.
3. Add **steps**: *Send a mail*, *Add to group*, *Remove from group*, *Change status of the registration*, *Task for the team*, *Call
   webhook*, *Create invoice draft*. *Call webhook* is there only while [webhooks](../api/webhooks.md) are used.
   Only somebody who may create invoices can add an invoice draft. It books to a **revenue account** (preset
   *Other income*) and a **cost centre**, if accounting and cost centres are in use.
4. Save, **dry run**, then **Active**.

Automations can start others; chains are cut after three steps. A failure never stops the change that triggered it. If a chosen revenue
account or cost centre is gone later, the step stops with an error (*Errors in automations*) instead of booking elsewhere. The automations
that come with Kasmin can be switched off but not deleted.

## The triggers

| Trigger | When |
|---|---|
| Only by button | never by itself |
| Daily, Weekly, Monthly, Once on a date | at the set time; day 31 means the last day in shorter months |
| Days before an event starts | once per event, from *n* days before the start (on request only one series) |
| Days after an event ended | once per event, from *n* days after the end, for a week |
| Status of a registration changes | to a chosen status, on request only a series and certain roles |
| Person joins / leaves a group | the chosen group |
| New person | not for imports |
| New membership | person page, interface or confirmed joining form; not for imports |
| When a place becomes free | after a cancellation, a declined or expired offer |

The cron job checks the automations every hour ([Cron job](../installation/cron.md)). The dashboard shows the runs of the next 14 days.

## The automations that come with Kasmin

They are there after the installation. Only those marked **active** are switched on; switch on what you need.

| Automation | What it does | Trigger · mode |
|---|---|---|
| Offer free places to the waitlist | the next person gets an offer with a deadline (7 days) | when a place becomes free · asks |
| Check the waitlist daily | the same, e.g. after more places were added | daily 08:00 · asks |
| Offer free places in groups | the same for groups with a waitlist (14 days) | daily 09:30 · asks |
| Expire unanswered offers | after the deadline the place is free; Kasmin does this even when the automation is off | daily 07:30 · automatic |
| Payment reminders (**active**) | reminders before and dunning after the due date ([Invoices](../money/invoices.md)) | daily 09:00 · asks |
| Correct invoices (**active**) | credit note and new invoice where an invoice no longer fits | daily 09:30 · asks |
| Membership fees | the yearly fees of a year per paying person | button · asks |
| Membership fees per period (**active**) | invoices for month, quarter, half-year or year, on the 1st of the period or earlier | daily 06:30 · automatic; approval per membership type |
| Joining fee invoice (**active**) | the invoice at once on joining | new membership · automatic |
| End memberships on non-payment (**active**) | ends memberships with an open fee invoice after the last reminder | daily 09:45 · always asks |
| Form reminders | reminds families of missing forms, every 7 days, at most 4 times | daily 18:00 · asks |
| Approve mailings of AI assistants (**active**) | a mailing set off by an AI assistant without the right to approve goes out only after approval | button · asks |

More on membership fees is in [Memberships](../people/memberships.md). When a place is offered, the legal guardian sees it on the page of
the child in the portal with **Accept the place** and **Decline**.

## Typical mistakes

- **Nothing happens.** Check *Active* and whether the cron job runs (*Administration → System status*).
- **A fee shows up again every day.** Deselect it at the approval; then Kasmin remembers.
- **The request has expired.** Start the automation again with **Run now**.
- **An own automation sends nothing.** Without conditions *all people* means nobody, and in the mode *Asks first* it waits for approval.

## Related topics

- [Memberships and fees](../people/memberships.md)
- [Invoices](../money/invoices.md)
- [Registration and waitlist](../events/registration.md)
- [Roles and permissions](roles.md)
- [Cron job](../installation/cron.md)
