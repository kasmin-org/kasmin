# Mail

## Templates

*Communication → Mail templates*: one text per template, edited in a formatted editor; every save is a new
version. A template has no versions per language – an installation works in one language (see
[System](../administration/system.md#language)), and the text is simply what you wrote. Every template has a name of its own: two
templates cannot have the same name.

Every template belongs to a **group** that says what the mail is about – because that decides which placeholders
exist. A mail to everybody knows no invoice number:

| Group | For | Placeholders in addition to the general ones |
|---|---|---|
| General | mail to everybody or to a group, newsletter, mails about the login | none |
| Event | information about an event, mailings to its participants | event, registration |
| Forms | asking for a person form: the template *Reminder of a form* | event, form |
| Registration and waitlist | confirmation, offer of a place, cancellation | event, registration |
| Invoice and payment | invoice, payment reminder, overdue notice, payment confirmation | invoice, event |
| Membership and groups | offer of a place in a group, membership ended on non-payment | group, membership |

The general ones exist in every group: recipient, children, organisation, links. The list of
templates is arranged by group. *Insert placeholder* and *Insert condition* offer only the placeholders of the group
of the template, and saving refuses a placeholder of another group with a message that names it. The group of a
standard template is fixed; for your own templates you choose it.

Nobody has to know the placeholders or their syntax by heart:

- **Insert placeholder** (button of the editor, also next to the subject and the HTML source) lists every
  placeholder with a name and an example and puts the chosen one at the cursor.
- **Insert condition** builds an "if": choose the field (for example *Event: Place*), the comparison (filled in,
  empty, equal to, not equal to, greater than, less than), a value if needed, the text for "then" and optionally
  the text for "otherwise". Kasmin writes it into the template in the right syntax.
- **Mistakes block saving** and are named in red at the field, in plain words: a placeholder that is not closed,
  a bracket without its partner, an `if` without `endif`, an unknown placeholder. All mistakes are listed at once.

The placeholders (sandboxed, no code can be executed; confidential fields such as health data are not
available):

| Placeholder | Content |
|---|---|
| `{{ recipient.full_name }}` | first and last name, e.g. in *Hello {{ recipient.full_name }},* – the greeting is normal text of the template, change it as you like |
| `{{ recipient.first_name }}`, `.last_name`, `.full_name`, `.age` | the recipient |
| `{{ recipient.about_self }}` | yes when the mail is only about the recipient – e.g. an adult who fills in its own safety sheet (`{% if recipient.about_self %}your safety sheet{% else %}the safety sheet of …{% endif %}`) |
| `{{ recipient.fields.member_number\|default('') }}`, `{{ children[0].fields.… }}` | a [custom field](../people/person-fields.md#6-in-mails) of the recipient or of a child, listed by name under *Insert placeholder* |
| `{{ children }}` | list of the children the mail is about (`{% for child in children %}{{ child.first_name }}{% endfor %}`) |
| `{{ event.title }}`, `.starts_at`, `.ends_at`, `.location` | event |
| `{{ registration.status }}`, `.waitlist_position`, `.waitlist_total`, `.child`, `.role` | registration; in one mail about two children what differs is said per child (*Ann: Confirmed, Ben: Waitlist*) |
| `{{ invoice.number }}`, `.total`, `.open`, `.paid`, `.due_on`, `.reference`, `.iban`, `.overdue`, `.children` | invoice (invoice, reminder and payment mails), see [Invoices](../money/invoices.md) |
| `{{ form.title }}`, `{{ form.link }}`, `{{ form.due }}` | form (group *Forms*): its name, its address in the portal (login needed) and the start of the event it is needed for – see [Form settings](../events/forms.md#mail-templates-and-placeholders) |
| `{{ membership.member }}`, `.type`, `.starts_on`, `.ends_on`, `.invoice`, `.cancelled`, `.never_paid` | membership (template *Membership ended on non-payment*): the member, its type, first and last day, the unpaid invoice, the invoices cancelled with it (comma-separated) and whether it was never paid (ends on the day before its first day) – see [Memberships](../people/memberships.md#ending-on-non-payment) |
| `{{ organisation.name }}` | your organisation |
| `{{ links.login }}`, `{{ links.portal }}` | personal login link (limited, valid 30 days) and portal |

**Mails of the safety sheet** (request, yearly confirmation, reminder): for an adult who fills in its own sheet the
standard texts say "your safety sheet" instead of "the safety sheet of Kim"; for a legal guardian they name the children,
e.g. "the safety sheet of Ann and Ben".

Allowed: `{% if %}`, `{% for %}`, `{% set %}` and the filters `upper`, `lower`, `capitalize`, `title`, `default`,
`join`, `length`, `first`, `last`, `trim`, `nl2br`.

**Limits of a template** (the same for the texts of the [document templates](templates.md)): a template may not cost the
server more than a normal mail needs. Kasmin refuses it when saving – and stops it when sending, should it pass the check
with the sample data only by a condition – when

| Limit | Value | Example that goes over it |
|---|---|---|
| one value (a text, a joined list) | 1 MB | `{% set s = s ~ s %}` twenty times: the text doubles each time |
| memory of one rendering | 16 MB more than at its start | a long text printed in a loop |
| passes of all loops together | 10,000 | four loops inside each other over 11 entries: 11 + 121 + 1,331 + 14,641 |
| ranges and the spread operator | not allowed | `{% for i in 1..100000000 %}`, `[...list, ...list]` |

The note in the editor says which limit it was ("The template makes too much text …", "The loops of the template run too
often …"). Without these limits such a template would end the PHP process with a fatal error (*Allowed memory size
exhausted*) or run for minutes – on a web host for every mail made with it.

- **Buttons**: a link alone in a paragraph becomes a button in the colour of the organisation. `{{ links.login }}` can be
  entered as the target of a link.
- **Images** (PNG, JPG, GIF, 2 MB) are added in the editor and embedded in the mail when it is sent.
- **HTML source**: a switch below the editor, for everything the editor cannot do.
- **Preview**: choose a person from the list (typing narrows it down) and an event; the preview shows the mail as this
  person would get it, for computer and phone. *Test mail to me* sends it to yourself. Personal
  links of others are never shown or sent. Mail HTML is always shown in a sandboxed frame.
- **Versions** (in the template): view and restore earlier texts, including the first.
- **View standard text** (in the list, when your text differs from the shipped one): shows the shipped text as a mail with
  example data; *Take over the standard text* replaces yours, which stays under *Versions*. Updates never change your texts.
- The plain text part of every mail is made from the formatted text.

## Look

*Administration → Organisation*: the logo and the footer (the same as on invoices and letters) and, under *Look of the e-mails*, the colour of all mails.

The **colour** is the one of the buttons and of the line on top. The text on it is black or white, whichever is easier to read.
The logo is shown at most 220 × 80 pixels large. [Technical details →](mailings.md#the-frame-of-a-mail)

## Undeliverable addresses

*Communication → Undeliverable addresses* lists addresses that do not exist (permanent error or bounce; notices about a delay do not count).
Mailings leave them out; invoices and other single mails are still tried. The mark goes away when the address is changed or with
*Address works again*.

Notices of mail servers are found only with an account with IMAP. Every few minutes Kasmin looks at the **sender and the subject** of the
new messages in the mailbox and loads only the notices that a mail came back. It keeps the answer of the server (e.g. *550 5.1.1 User
unknown*), nothing else. **Replies stay in your mailbox**: Kasmin neither reads nor stores them.

## Retention

*Administration → Organisation → Retention → Mail log*: years after which finished mails are deleted (0 = as long as the person exists). Mails with
invoices stay at least as long as the invoices.

## Sending

Mails go through a queue processed by the scheduler at every run (every 5 minutes) (`php artisan schedule:run` via cron, or the web
cron URL, see [hosting](../installation/overview.md)). Failed attempts are retried with increasing waiting times; the mail log under
*Communication → Mail log* shows every mail with its status and can resend it. Legal guardians see the mails sent to
them in the portal.

## Footer links and consent

Every mail contains a link to the recipient's e-mail settings: unsubscribe from the newsletter, no more information
mails, or request deletion of the data. Every newsletter has in addition its own link to unsubscribe (see
[Newsletter](newsletter.md)). Opening the link changes nothing; a button has to be pressed. Deletion
requests are not executed automatically – administrators are notified and decide what has to be kept by law.

## Notifications for administrators

*My notifications* in the user menu (top right): everyone with access to the admin interface chooses per topic. Only topics with the needed rights are
offered, and the rights are checked again whenever something is sent. Administrators who have not chosen anything get deletion requests
immediately, errors of automations once a day and the summary of *Memberships ended (non-payment)* immediately (one
message per run of *End memberships on non-payment* with every membership, its last day and the cancelled invoices; the topic needs
the right to see people). The page also shows the latest notifications.

Topics (new registrations, waitlist, changed information, health data, bounces, deletion requests …) can be
received immediately or as a daily digest (07:00, last 24 hours) or weekly digest (Mondays, last 7 days). They never
contain confidential values.

**The bell:** at the top right of the administration, next to the user menu, the bell shows the notifications
for **you alone** – today when a letters PDF you started in the background is ready (with the link to the download) or could
not be made ([Letters](letters.md#2a-more-than-40-letters-in-the-background)). A red number counts the new ones;
opening the bell or this page marks them as seen. They are not mailed and are no topic to choose. The bell asks the server
every 15 seconds only while one of your PDFs is being made (polling, no permanent connection).

## Test mode

*Administration → E-mail sending → Mail test mode* (administrators): switch on
**Send every mail to one test address**, then the field **Send everything
to** appears and is required – a valid e-mail address. While it is on, **every** mail goes to this address, also login links.
The subject shows the real recipient (`[TEST → anna@example.org] Registration confirmed`), a yellow bar on every page of the
administration says *Test mode: all mails go to …*, and the [system status](../administration/system.md#system-status) shows a warning. Make sure
you can read that mailbox, otherwise nobody can log in.

```text
 Mail test mode
 [on ] Send every mail to one test address
 Send everything to: [ test@example.org        ]   ← only while on; required, a valid address
```

- Switching it off and saving ends the test mode at once; no mail goes to the address any more, but Kasmin **remembers** it:
 switched on again, the field shows the address used last, e.g. *test@example.org* – change it or save.
  Only administrators see it.
- An address set before the update (in the global settings) is the toggle switched on with
  that address – nothing to do.
- Changes are written to the audit log (*settings changed*, section *mail*, with the old and the new address).
- The REST API and MCP cannot change it (`mail_test_address` is a setting of the admin interface only, see
  [API](../api/rest.md)).

## Attachments

Templates and mailings can have up to five files (PDF, JPG, PNG, 5 MB each); mailings can also use documents of events. If a file is
missing, the mail is not sent and the error is shown in the mail log.

## Mails that an AI assistant sets off

A token with the switch **Send mails only after approval** – on by default for tokens of AI assistants, see
[API](../api/tokens.md#switches-of-a-token) – sends nothing on its own. Whatever its request sets off waits under *Communication → Mails to
approve*: an invoice, a place offered, a confirmation, a reminder, the mail of an automation, a letter.

```text
 request with the token ─► mail or letter ─► Mails to approve ─┬─ Approve and send ─► sent (a letter: To print)
                                                               └─ Discard ──────────► never sent, cancelled in the mail log
```

- **Read** shows the mail as the recipient will get it, and what has changed since it was written, e.g. *Changed since:
  registration of Anna Berger – cancelled*: registrations, invoices (paid, cancelled, corrected) and the address. Several mails are ticked and approved or discarded together.
- Who may edit mailings decides. Administrators get a notification with the first mail that waits (topic *Mails to approve*), and the
  dashboard counts the waiting mails under *To do today*. The page is in the menu only while a token holds mails or a mail waits.
- The assistant is told in the answer that the mail waits (`mails_held`), so that it does not report it as sent.
- **Not held:** mailings – they ask for an approval of their own when a token without `approvals:decide` sends them –, login codes and notifications to the team.
- **The limit:** only what happens during the request of the token is held. What Kasmin does on its own afterwards – the automations of
  the night, reminders, the hourly refresh of groups by rules – is sent as always, even if the assistant changed the data it is about.
  If a human shall look at that as well, give the [automation](../administration/automations.md) an approval.

Example: Claude is asked to issue the fee of Anna Berger as an invoice. The invoice A-2027-0012 is issued; its mail waits. The treasurer opens
*Mails to approve*, reads it and presses *Approve and send*.

## Registrations a child made itself

A mailing to an event reaches the legal guardian of a minor also for a registration the child made with its own login, as for any
other registration of the child. The mails of the registration itself (confirmation, offered place, cancellation, and the mails of automations about it) go to the
child and its legal guardians – as the portal and the invoice do. What somebody of legal age at the start of the event registered
itself goes to that person alone.

## Unsubscribing

The link in the footer offers: newsletter, all information mails (*Receive no more information about events*), deletion of the data. Mail programs can
unsubscribe with one click. The latest choice counts. Invoices and mails about own registrations are always sent, and so are mailings to an event the person or its child is signed up for (also on the waitlist; not after a cancellation). Example: whoever chose *Receive no more information* no longer gets the circular to all members, but does get the mail with the meeting point of the own camp.
