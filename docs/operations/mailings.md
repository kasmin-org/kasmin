# Mailings: recipients, ways and preview

The short version is in [Mail → Mailings](../admin/mail.md#mailings). This page explains how Kasmin works out who gets a
mailing, by which way, who is left out and why – with examples.

## 1. From the form to the recipients

```text
 groups ──┐                       event ── status filter ──┐
          │                                                │
          └──────────── OR: add up  /  AND: intersect ─────┘
                                    │
                              + single people (REST/MCP)
                                    │
                         the people the mailing is about
                                    │
                    Send to: legal guardians / person / both
                                    │
              opt-outs, newsletter subscription, private registrations
                                    │
                  way per recipient: mail · letter · left out
                                    │
                       one mail per person (siblings)
```

### OR and AND

| Choice | Who | Example: group *Choir* = Ann, Ben, Cyd; event participants Ann (registered), Ben (waitlist), Dan (registered) |
|---|---|---|
| OR (default) | everybody in one of the groups **plus** the participants | Ann, Ben, Cyd, Dan |
| OR, status *registered* | the groups plus the registered participants | Ann, Ben, Cyd, Dan (Ben and Cyd come through the group) |
| AND | the participants who are also in one of the groups | Ann, Ben |
| AND, status *registered* | the registered participants who are also in one of the groups | Ann |

- The **status filters only the participants of the event**, never the members of the groups.
- AND only means something with groups **and** an event chosen; with only one of them the form does not offer it and Kasmin
  takes the one chosen.
- Single people (`people` in REST/MCP) always come in addition, also with AND.
- The statuses offered are the ones that occur at the chosen event, with their number ("Registered (48)"). Choosing another
  event drops the statuses it does not have from the choice; without an event there is no status.
- The form names the two choices with what they do, not with the operators: *All together* (OR) and *Only who is
  both* (AND). Below the choice the preview says it in words (`MailingForm::audience()`): *Goes to: people registered for
  "Holiday camp" (Confirmed) who are also members of "Choir"; for children to their legal guardians.* – the groups, the event
  with its statuses, the number of single people, the newsletter and, with children, the way to the legal guardians.

## 2. The way to each recipient

With [letters by post](../admin/letters.md) there are two check boxes, **By e-mail** and **By post**; at least one must be on (form, REST and
MCP refuse none). Without letters every mailing goes by e-mail, and who has no address is left out (*no e-mail address*).

| Recipient | both on (default) | only e-mail | only post |
|---|---|---|---|
| e-mail address, complete postal address | mail | mail | letter |
| *by post*, e-mail address, complete postal address | letter | left out: *only e-mail* | letter |
| *by post*, e-mail address, no postal address | mail | left out: *only e-mail* | left out: *no address* |
| no e-mail address, complete postal address | letter | left out: *only e-mail* | letter |
| no e-mail address, no complete postal address | left out: *no address* | left out: *only e-mail* | left out: *no address* |
| e-mail address marked undeliverable | left out: *bad address* | left out: *bad address* | letter (with address) |

- A **complete postal address** has a street, a postal code and a town.
- Letters are held with the mailing and go to *Communication → To print* when it is sent; cancelling the mailing takes them
  out again ([Letters](../admin/letters.md)).
- A **newsletter** goes only by e-mail (ticking *Newsletter* ticks *By e-mail* and unticks *By post*; both are locked);
  without e-mail address: *no e-mail address*.
- **Opt-outs** count for both ways: who unsubscribed from mailings (or from the series of the event, or from the one group)
  gets neither a mail nor a letter (*unsubscribed*).
- With **Send to: both** a child without e-mail address gets nothing of its own while its legal guardians get the mailing
  (*no e-mail address*), as before.

## 3. Siblings in one mail

Kasmin sends **one mail per person** (one e-mail address per person). Only when a legal guardian has **two or more
children among the recipients** is there a choice:

```text
 Gina ── Kim ─┐
      └─ Kai ─┤  on (default): Gina gets 1 mail, {{ children }} = "Kim, Kai"
 Olaf ── Kat ─┘  off: Gina gets 2 mails (one about Kim, one about Kai); Olaf 1
```

- The check box appears only then, live, with the number ("concerns 4 families"); otherwise it is hidden and has no effect.
- If a legal guardian is also a recipient itself (e.g. registered for the event), it is one mail with the children – or,
  with the check box off, one about itself and one per child.
- *Send to: the person* and newsletters never combine anything.

## 4. Send from and the quick choice

*Send from* holds a real point in time; empty means at once when the mailing is sent. The quick choice next to it fills the
field in the **time zone of the settings** (stored in UTC, see [Settings](settings-switches.md)):

| Choice | Example on Friday, 5 March, 18:30 |
|---|---|
| Now | Fri 5 March 18:30 |
| Today 19:00 | Fri 5 March 19:00 (not offered after 19:00) |
| Tomorrow 08:00 / 19:00 | Sat 6 March 08:00 / 19:00 |
| Next Saturday 10:00 | Sat 6 March 10:00 (on a Saturday: the one of next week) |
| Next Sunday 19:00 | Sun 7 March 19:00 |
| In a week | Fri 12 March 18:30 – the same local time also across the change to summer time |

## 5. Documents and attachments

- **Attachments**: your own files (PDF, JPG, PNG; at most 5 with 5 MB) for this mailing only.
- **Say something about the registration.** With an event chosen, the templates of the group *Event* are offered as well. They know the
  event (`{{ event.title }}`, `{{ event.starts_at }}` …) and the registration of each recipient (`{{ registration.status }}`,
  `{{ registration.waitlist_position }}` …), for a child that of the child:

  ```
   Template                                                  Mail to Paula (Anna confirmed, Ben on the waitlist)
   {{ event.title }}: {{ registration.child }}               Holiday camp 2027: Anna Muster and Ben Muster
   Status: {{ registration.status }}                         Status: Anna: Confirmed, Ben: Waitlist
  ```

  Only the registrations with the chosen statuses count. Who gets the mailing without being registered (a member of a group, a single
  person) has an empty place there; `{% if registration %} … {% endif %}` (*Insert condition*) leaves the sentence out.
- **Attach documents of an event**: the files uploaded with an event (field *Documents*). The documents of the chosen event
  come first, the others follow by event. One document serves many mailings and the event page.

## 6. Preview and REST/MCP

The form counts **mails · letters · left out** while it is changed; *Prepare* and *Review* show the same numbers and the
people left out with their reason. `GET /mailings/{number}` (MCP `get_mailing`) returns each recipient with its
`channel` (`mail` or `post`), `excluded` with the `reason` (`opt_out`, `no_email`, `no_address`, `only_email`,
`bad_address`, `not_subscribed`) and `counts` (`mails`, `letters`, `excluded`, `families`). `POST /mailings` (MCP
`create_mailing`) takes `combine`, `by_email`, `by_post`, `one_per_family` and `scheduled_at`.

Rights stay as they were: who may see and create mailings is set by the role (*Mailings*); nothing in the logs names the
recipients.

## The frame of a mail

Every mail – about a login or an address, made of a template, a newsletter, an approval – has the same frame: the colour and the
logo of the organisation on top (*Administration → Organisation*), dark text on white, the footer below.

- **Buttons** are in the colour of the organisation, with black or white text, whichever is easier to read on it. A link alone in its
  paragraph becomes a button. Mails about a login or an address also show the address of the button as text.
- **The logo** is part of the mail (nothing is loaded from the internet), at most 220 × 80 pixels.
- **Why tables:** the classic Outlook draws mails with Word and ignores padding, backgrounds and widths of modern HTML. A button made
  of them was green text on green there. The frame and the buttons are tables with the old attributes; rounded corners are the only
  thing missing in the classic Outlook.
- **Dark mode:** mail programs that tell the mail about it (e.g. Apple Mail) get dark colours of their own.

For developers: `<x-mail.frame>` and `App\Support\Mail\MailHtml` (button, code, note). Do not write inline styles for a button
elsewhere.
