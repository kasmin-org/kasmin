# Mail

## Sending: mail account and sender

*Administration → E-mail sending* is one page for the whole installation:

- **Sender**: the name and the address every mail goes out with, and optionally a reply-to address for the answers.
  There is one sender. Templates and mailings do not choose one.
- **Mail account**: how the mails are sent – *Send through* the mail server of the provider, an SMTP relay without
  signature (both SMTP: SSL/TLS on port 465 or STARTTLS on 587, certificate always checked) or direct delivery, see
  [Who signs with DKIM](#who-signs-with-dkim) – and optionally IMAP. Only with IMAP ("send and receive") Kasmin can store a copy
  of every sent mail in a folder (e.g. `Sent`) and notice which mails could not be delivered. Rate limits
  (per minute, hour, day) follow the limits of your provider – mails above the limit go out in the next run.
- *Send test mail* checks the connection; *Generate DKIM key* is there only where Kasmin signs (relay without signature,
  direct delivery).

The **installation** sets up the account and the sender already: `/install`, `kasmin:install` and optionally the set-up script
ask for the SMTP data, log in to the server and send a test mail to the first administrator before anything is installed, so
that the mail with the first login link arrives – see [Installation → Mail server](../operations/installation.md#mail-server). Whatever was
entered there is shown and changed on this page like anything entered here.

Why two parts on one page: the account is the technical connection (server, user, password), the sender is what
recipients see. One of each is enough for an organisation and easy to keep right.

### Who signs with DKIM

DKIM is a signature in the header of every mail; the receiving server checks it against a public key in the DNS of the
sender domain (TXT record at `<selector>._domainkey.<domain>`). Exactly **one** party signs – and that decides what
Kasmin has to do. The field *Send through* of the mail account says it:

| Send through | Who signs | DKIM fields at the account | DKIM line in the system status | SPF, DMARC |
|---|---|---|---|---|
| **Mail server of the provider (with login)** – the usual way: web hoster, mailbox provider, Microsoft 365, Google | the provider, with its own key and selector | hidden | none | checked |
| **SMTP relay without signature** – a server that only passes mails on (own network, a hoster without DKIM) | Kasmin | domain, selector, *Generate DKIM key* | record compared with the key | checked |
| **Direct delivery** – Kasmin hands every mail to the mail server of the recipient itself (port 25) | Kasmin | domain, selector, *Generate DKIM key* | record compared with the key | checked |

Kasmin has no delivery through PHP `mail()` or `sendmail`: on web hosting they send without encryption and without a
signature under the name of the hoster; the three ways above cover what Kasmin supports.

```
  Provider:          Kasmin ──login──► smtp.provider.example ──signs (s=provider1)──► recipient
  Relay:             Kasmin ──signs (s=kasmin202612)──► relay.example ──passes on──► recipient
  Direct delivery:   Kasmin ──signs (s=kasmin202612)──────────────────── port 25 ──► recipient
```

**Setting up the relay or direct delivery**, e.g. for the sender `office@camp.example`:

1. *Send through: SMTP relay without signature* (or *direct delivery*), save.
2. *Generate DKIM key* (top of the page) makes a 2048-bit RSA key, sets the selector to `kasmin` plus year and month
   (e.g. `kasmin202612`) if the field is empty, and shows the record:
   `kasmin202612._domainkey.camp.example TXT "v=DKIM1; k=rsa; p=MIIBIjAN…"`. The private key is stored encrypted with
   the key of the installation.
3. Publish the record at your domain. The field *DKIM domain* is only needed when it differs from the domain of the
   sender address (e.g. `mail.camp.example`).
4. *System → System status → Mail: DNS records* shows the DKIM line green once the record holds exactly this key. A new
   key replaces the old one at once: the line is red until the new record is published.

## Templates

*Communication → Mail templates*: one text per template, edited in a formatted editor; every save is a new
version. A template has no versions per language – an installation works in one language (see
[System](system.md#language)), and the text is simply what you wrote. Every template has a name of its own: two
templates cannot have the same name.

Every template belongs to a **group** that says what the mail is about – because that decides which placeholders
exist. A mail to everybody knows no invoice number:

| Group | For | Placeholders in addition to the general ones |
|---|---|---|
| General | mail to everybody or to a group, newsletter, mails about the login | none |
| Event | information about an event, mailings to its participants | event, registration |
| Forms | asking for a person form: request, yearly confirmation, reminder, thanks (the safety sheet and the general templates *Fill in a form* …) | event, form |
| Registration and waitlist | confirmation, waitlist position, offer of a place, cancellation | event, registration |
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
| `{{ recipient.fields.member_number\|default('') }}`, `{{ children[0].fields.… }}` | a [custom field](person-fields.md#6-in-mails) of the recipient or of a child, listed by name under *Insert placeholder* |
| `{{ children }}` | list of the children the mail is about (`{% for child in children %}{{ child.first_name }}{% endfor %}`) |
| `{{ event.title }}`, `.starts_at`, `.ends_at`, `.location` | event |
| `{{ registration.status }}`, `.waitlist_position`, `.waitlist_total`, `.child`, `.role` | registration; in one mail about two children what differs is said per child (*Ann: Confirmed, Ben: Waitlist*) |
| `{{ invoice.number }}`, `.total`, `.open`, `.paid`, `.due_on`, `.reference`, `.iban`, `.overdue`, `.children` | invoice (invoice, reminder and payment mails), see [Invoices](invoices.md) |
| `{{ form.title }}`, `{{ form.link }}`, `{{ form.due }}` | form (group *Forms*): its name, its address in the portal (login needed) and the start of the event it is needed for – see [Form settings](../operations/forms.md#mail-templates-and-placeholders) |
| `{{ membership.member }}`, `.type`, `.starts_on`, `.ends_on`, `.invoice`, `.cancelled`, `.never_paid` | membership (template *Membership ended on non-payment*): the member, its type, first and last day, the unpaid invoice, the invoices cancelled with it (comma-separated) and whether it was never paid (ends on the day before its first day) – see [Memberships](memberships.md#ending-on-non-payment) |
| `{{ organisation.name }}` | your organisation |
| `{{ links.login }}`, `{{ links.portal }}` | personal login link (limited, valid 30 days) and portal |

**Mails of the safety sheet** (request, yearly confirmation, thanks, reminder): for an adult who fills in its own sheet the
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
- **Compare with standard**: shows the difference to the shipped text. *New standard* appears if an update brought a new text;
  take it over or keep your own. Updates never change your texts.

## Look

*Administration → Organisation → Look of the e-mails*: logo, colour and footer of all mails.

The **colour** is the one of the buttons and of the line on top. The text on it is black or white, whichever is easier to read.
The logo is shown at most 220 × 80 pixels large. [Technical details →](../operations/mailings.md#the-frame-of-a-mail)

## Mailings

*Communication → Mailings → New mailing*, from top to bottom (while there is none, the empty list explains it and offers
the button):

1. **Template** (those of the group *General*; with an event also *Event*), **Send from** – type a time or pick one of the
   **quick choice** to its right (*Now*, *Today 19:00*, *Tomorrow 08:00*, *Tomorrow 19:00*, *Next Saturday 10:00*, *Next
   Sunday 19:00*, *In a week*; in the time zone of the settings; empty = at once when sent).
2. **Attachments** are your own files for this mailing only. **Attach documents of an event** offers the documents uploaded
   with an event (field *Documents* of the event); those of the chosen event come first.
3. **Recipients:** groups and an event are **added up (OR)** – everybody in one of the groups plus the participants of the
   event (*All together*, OR). The **status** (only the statuses that occur at the chosen event, with their number) filters only the
   participants, never the groups. With both chosen, **Groups and event** can be switched to **Only who is both** (AND): only participants
   (with the status) who are also in one of the groups. **Single people** come in addition, chosen with the
   [people field](groups.md#choosing-people-in-forms); a group or event clicked there takes the people who are in it now (a
   fixed list), while the fields *Groups*, *Event* and *Status* work out the recipients only when the mailing is sent.
4. **Send to** legal guardians / the person / both. With [letters by post](letters.md), who has no e-mail address or gets letters
   **by post** gets a letter instead; without letters, who has no e-mail address is left out; with *Both* a child without e-mail address gets nothing of its own – its legal guardians get the mailing. Who
   has neither an e-mail address nor a complete postal address (street, postal code, town) is left out and counted with the
   reason *no address*; *Prepare* lists these people by name.
5. **Siblings in one mail** appears only when a family has two or more children among the recipients ("concerns 4
   families"): one mail per legal guardian naming all children (`{{ children }}`); off, one mail per child (e.g. when the
   text holds data of one child).
6. **By e-mail** and **By post** (only with letters by post) – both on (default): a mail, else a letter; only e-mail: who has no address or is by
   post is left out; only post: everybody with a complete postal address gets a letter. A newsletter goes only by e-mail.
7. The **preview** says in words who gets the mailing (*Goes to: members of "Choir" and people registered for "Holiday camp"
   (Confirmed); for children to their legal guardians.*) and counts mails, letters and people left out while you change the
   form.

**Save as draft** saves the mailing – nothing is sent yet.

*Prepare* renders all mails and holds them: page through them, edit single mails if wanted, then *Send*. Nobody gets the
mailing twice. People left out are listed with the reason: *unsubscribed*, *no address* (neither e-mail nor a complete
postal address), *only e-mail*, *bad address*, *no e-mail address*, *not subscribed*. Letters go to *Communication → To print*
when the mailing is sent – see [Letters for people without e-mail](letters.md). REST and MCP have the same fields
(`combine`, `by_email`, `by_post`, `one_per_family`, `scheduled_at`; `GET /mailings/{number}` has the `counts`).

[Technical details →](../operations/mailings.md)

A prepared mailing that is changed afterwards (template, recipients, routing, newsletter, attachments) is a draft again: the held
mails are deleted, and *Prepare* makes them anew.

*Review* shows the finished mails one by one, who is left out, and the progress while sending. A mailing can be paused,
continued and cancelled there.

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
cron URL, see [hosting](hosting.md)). Failed attempts are retried with increasing waiting times; the mail log under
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
contain confidential values. *Expiring dates (custom fields)* announces dates of [custom fields](person-fields.md#5-reminders-before-a-date-expires)
with a reminder; it only reaches people who may also see the field.

**The bell:** at the top right of the administration, next to the user menu, the bell shows the notifications
for **you alone** – today when a letters PDF you started in the background is ready (with the link to the download) or could
not be made ([Letters](letters.md#2a-more-than-40-letters-in-the-background)). A red number counts the new ones;
opening the bell or this page marks them as seen. They are not mailed and are no topic to choose. The bell asks the server
every 15 seconds only while one of your PDFs is being made (polling, no permanent connection).

## Test mode

*Administration → E-mail sending → Mail test mode* (administrators; `KASMIN_MAIL_TEST_ADDRESS` for Docker): switch on
**Send every mail to one test address**, then the field **Send everything
to** appears and is required – a valid e-mail address. While it is on, **every** mail goes to this address, also login links.
The subject shows the real recipient (`[TEST → anna@example.org] Registration confirmed`), a yellow bar on every page of the
administration says *Test mode: all mails go to …*, and the [system status](system.md#system-status) shows a warning. Make sure
you can read that mailbox, otherwise nobody can log in.

```text
 Mail test mode
 [on ] Send every mail to one test address
 Send everything to: [ test@example.org        ]   ← only while on; required, a valid address
```

- Switching it off and saving ends the test mode at once; no mail goes to the address any more, but Kasmin **remembers** it:
 switched on again, the field shows the address used last, e.g. *test@example.org* – change it or save.
  Only administrators see it.
- An address set before the update (in the global settings or with `KASMIN_MAIL_TEST_ADDRESS`) is the toggle switched on with
  that address – nothing to do.
- Changes are written to the audit log (*settings changed*, section *mail*, with the old and the new address).
- The REST API and MCP cannot change it (`mail_test_address` is a setting of the admin interface only, see
  [API](api.md)).

## Attachments

Templates and mailings can have up to five files (PDF, JPG, PNG, 5 MB each); mailings can also use documents of events. If a file is
missing, the mail is not sent and the error is shown in the mail log.

## Approval of large mailings

Mailings with more mails than set under *Settings* (default 50, 0 = never) wait for an approval, like automations: the approvers get a
mail, and nothing is sent before somebody decides.

## Mails that an AI assistant sets off

A token with the switch **Send mails only after approval** – on by default for tokens of AI assistants, see
[API](api.md#switches-of-a-token) – sends nothing on its own. Whatever its request sets off waits under *Communication → Mails to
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
- **Not held:** mailings – they ask for [an approval of their own](#approval-of-large-mailings), which a token cannot give without
  `approvals:decide` –, login codes and notifications to the team.
- **The limit:** only what happens during the request of the token is held. What Kasmin does on its own afterwards – the automations of
  the night, reminders, the hourly refresh of groups by rules – is sent as always, even if the assistant changed the data it is about.
  If a human shall look at that as well, give the [automation](automations.md) an approval.

Example: Claude is asked to issue the fee of Anna Berger as an invoice. The invoice A-2027-0012 is issued; its mail waits. The treasurer opens
*Mails to approve*, reads it and presses *Approve and send*.

## Private registrations

If somebody is a recipient only because of a registration made with the own login, the mail goes to that person and not to the legal
guardian (unless *What a child registers itself* is set to "is visible for the legal guardian").

## Unsubscribing

The link in the footer offers: newsletter, all information mails, single event series and groups, deletion of the data. Mail programs can
unsubscribe with one click. The latest choice counts. Invoices and mails about own registrations are always sent.
