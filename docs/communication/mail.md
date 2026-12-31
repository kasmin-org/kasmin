# Mails and templates

## What is it for?

Kasmin writes many mails itself: the registration confirmation, the invoice, the payment reminder, the offer of a place. Each one is made from a
**mail template**. Change the text once, and all future mails follow. The **mail log** shows what went to whom and when. The mail account and the sender are
set up by administrators, see [E-mail sending](../installation/mail-server.md).

## When do I use it, when something else?

| You want to … | Use … |
|---|---|
| change the text of an automatic mail | a mail template (this page) |
| write to many people at once | a [mailing](mailings.md) |
| send news to everybody who wants it | the [newsletter](newsletter.md) |
| reach people without an e-mail address | [letters by post](letters.md) |
| change how an invoice or letter looks as a PDF | a [document template](templates.md) |

## Example

The Ferienlager Waldwiese sends the mail *Event information* before the start. The leader wants to add the meeting point, but only if the event has a place
entered. She opens the template, chooses **Insert condition**, *Event: Place*, *filled in / yes*, and writes "Meeting point: " followed by the placeholder *Place*. The
**preview** shows the mail for a real family. Then she saves.

## How it works

### Change a template

1. *Communication → Mail templates*: in the row choose **Edit**. New ones: **New mail template**.
2. Change *Subject* and *Text* in the editor. A link alone in a paragraph becomes a button in the colour of your club. Insert images (PNG, JPG, GIF up to 2 MB)
   in the editor. Attachments: at most five files (PDF, JPG, PNG) of 5 MB each.
3. **Insert placeholder** puts, for example, the name or the place of the event where the cursor is. **Insert condition** builds an "if" for you. Both are also next to the subject.
4. Save. A mistake, such as a placeholder without its counterpart, is named at the field in plain words; saving works once they are fixed.

Every template belongs to a **group**; it decides which placeholders exist. A mail to everybody knows no invoice number. The group of a shipped template is fixed, for your own
you choose it. With [children and legal guardians](../people/families.md) the field *Recipients* decides who gets the mail: the legal guardians, the person or both.

| Group | Additional placeholders |
|---|---|
| General, Newsletter | none |
| Event | event, registration |
| Forms | event, form |
| Registration and waitlist | event, registration |
| Invoice and payment | invoice, event |
| Membership and groups | group, membership |

Every group has *Recipient* (e.g. `{{ recipient.full_name }}`), *Children*, *Organisation* and *Links* (`{{ links.login }}` is the personal login link, valid 30 days). The
greeting is ordinary text of the template. Confidential fields such as health data never exist.

### Look at a template and try it

1. In the row **Preview** (or in the template). Choose a person and an event: you see the mail as that person would get it, for computer or phone. Personal links are never shown.
2. **Test mail to me** sends it to you.

### Get the shipped text back

1. In the list **View standard text** (only when your text differs): the text appears as a mail with example data.
2. **Take over the standard text** replaces your text. Updates never change your texts.
3. Earlier texts are under **Versions** (in the template, once there are any): choose one, look at it, **Restore**.

### Set logo, footer and colour

*Administration → Organisation*: the **logo** and the **footer** serve portal, mails, invoices and letters (logo in mails at most 220 × 80 pixels). In the section *Logo and colour* you also choose the
**colour of the e-mails**: that of the buttons and the line on top. The text on it is black or white, whichever reads better.

### Read the mail log

*Communication → Mail log* shows every mail with status, kind and way (mail or letter). **Resend** sends a sent, failed or undeliverable mail again. Kasmin repeats failed
attempts by itself with growing waits; this needs the [cron job](../installation/cron.md). How long the log is kept is set under *Administration → Organisation → Retention*
(*Mail log: years*); mails with invoices stay at least as long as the invoices.

### Check undeliverable addresses

*Communication → Undeliverable addresses* lists addresses that do not exist. [Mailings](mailings.md) leave them out; invoices and other single mails are still tried. Once the address is right,
choose **Address works again**; change the address and the mark disappears by itself. Kasmin notices bounces only with a mail account with IMAP; it reads only sender and subject of
new messages and stores the answer of the server. Replies to you stay in your mailbox.

An address is marked only when the answer of the mail server clearly says that it does not exist. If a server refuses your sender address or takes the mail for spam, the
mail log shows that and the recipient stays unmarked. Until version 0.66.2 Kasmin marked such recipients too. If there are any, the page offers a button that releases all of
them at once.

<a id="mails-that-an-ai-assistant-sets-off"></a>

### Release mails from AI assistants

A [token](../api/tokens.md) can be set not to send mails itself (*Send mails only after approval*, on by default for AI assistants). What its request sets off – an invoice,
an offered place, a confirmation, a letter – waits under *Communication → Mails to approve*. The menu item appears only while such a token exists or a mail waits.

1. Open *Communication → Mails to approve* and choose **Read**. You see the mail and what has changed since, e.g. *Changed since: registration of Anna Berger – cancelled*.
2. **Approve and send** sends it (a letter goes to *To print*), **Discard** never sends it. You can tick several mails and decide together.

Only what happens during the request of the token is held. What Kasmin does later by itself (nightly automations, reminders) goes out as usual, and so do [mailings](mailings.md),
login codes and notifications to the team.

### Use the test mode

*Administration → E-mail sending → Mail test mode* (administrators only): switch on **Send every mail to one test address** and enter a valid address at **Send everything to**. Then
**every** mail goes there, login links and the test mail of the mail account too; the subject names the real recipient address. A yellow bar in the administration and the [system status](../administration/system.md#read-the-system-status) remind you.
Make sure you can read that mailbox, otherwise nobody can log in. Switching off ends the test mode at once.

### Choose your notifications

*My notifications* in the user menu (top right): for each topic – new registrations, waitlist, undeliverable mails, deletion requests, mails to approve … – choose whether you get the mail
**immediately**, as a **daily** (07:00) or **weekly** digest (Mondays), or not at all. You see only topics you have rights for; the mails never contain confidential values. The **bell** at the top shows
messages for you alone, for example when a [letters PDF](letters.md#print-more-than-40-letters-in-the-background) is ready.

## Who gets which mails

Every mail ends with a link to the e-mail settings of the recipient. There the newsletter can be unsubscribed, *Receive no more information about events* chosen, or the deletion of the data requested
(administrators decide what the law requires to keep). Opening the link changes nothing; a click on the button is needed. The last choice counts.

Always sent are invoices, mails about your own registrations and [mailings to an event](mailings.md#who-gets-a-mailing) for which the person or their child is registered. Mails about a registration made by a **minor child itself** go to the child and
its legal guardians; what a person of legal age registered goes only to that person.

## Typical mistakes

- **A placeholder is refused.** It belongs to another group. Choose the right group or take it out.
- **The mail does not arrive.** Check *Undeliverable addresses* and the status in the mail log; with *Queued* the cron job is not running.
- **Nobody can log in.** The test mode is on: every mail goes to the test address.
- **"The template produces too much text."** A loop runs too often or a text keeps doubling. Simplify the template.

## Related topics

- [Mailings](mailings.md)
- [Newsletter](newsletter.md)
- [Invoice and letter templates](templates.md)
- [Setting up e-mail sending](../installation/mail-server.md)
- [Roles](../administration/roles.md)
