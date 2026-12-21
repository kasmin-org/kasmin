# Sending mailings

## Mailings

*Communication → Mailings → New mailing*, from top to bottom (while there is none, the empty list explains it and offers
the button):

1. **Template** (those of the group *General*; with an event also *Event*), **Send from** – type date and time
   (in the time zone of the settings; empty = at once when sent).
2. **Attachments** are your own files for this mailing only. **Attach documents of an event** offers the documents uploaded
   with an event (field *Documents* of the event); those of the chosen event come first.
3. **Recipients:** groups and an event are **added up** – everybody in one of the groups plus the participants of the
   event; the preview says so. The **status** (only the statuses that occur at the chosen event, with their number) filters only the
   participants, never the groups. Only who is both (e.g. the team that comes along): filter the list of people with the
   filter rules *Groups* and *Event*, select all and choose *Write to the selected*. **Single people** come in addition, chosen with the
   [people field](../people/groups.md#choosing-people-in-forms); a group or event clicked there takes the people who are in it now (a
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
(`by_email`, `by_post`, `one_per_family`, `scheduled_at`; `GET /mailings/{number}` has the `counts`).

[Technical details →](mailings.md)

A prepared mailing that is changed afterwards (template, recipients, routing, newsletter, attachments) is a draft again: the held
mails are deleted, and *Prepare* makes them anew.

*Review* shows the finished mails one by one, who is left out, and the progress while sending. A mailing can be paused,
continued and cancelled there.

## Mailings: recipients, ways and preview

The short version is in [Mail → Mailings](#mailings). This page explains how Kasmin works out who gets a
mailing, by which way, who is left out and why – with examples.

### 1. From the form to the recipients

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

#### Groups and event add up

| Choice | Who | Example: group *Choir* = Ann, Ben, Cyd; event participants Ann (registered), Ben (waitlist), Dan (registered) |
|---|---|---|
| group and event | everybody in one of the groups **plus** the participants | Ann, Ben, Cyd, Dan |
| with status *registered* | the groups plus the registered participants | Ann, Ben, Cyd, Dan (Ben and Cyd come through the group) |

- The **status filters only the participants of the event**, never the members of the groups.
- **Only who is both** (Ann and Ben in the example) is not a choice of the form: filter the list of people with the filter
  rules *Groups* and *Event*, select all, *Write to the selected* – a draft with exactly these people. The rule *Status at
  an event* next to them means the status at any event, not only at the chosen one.
- Single people (`people` in REST/MCP) always come in addition.
- The statuses offered are the ones that occur at the chosen event, with their number ("Registered (48)"). Choosing another
  event drops the statuses it does not have from the choice; without an event there is no status.
- Below the choice the preview says in words who gets the mailing (`MailingForm::audience()`): *Goes to: members of
  "Choir" and people registered for "Holiday camp" (Confirmed); for children to their legal guardians.* – the groups, the event
  with its statuses, the number of single people, the newsletter and, with children, the way to the legal guardians. With
  groups and an event chosen it adds that they add up.

### 2. The way to each recipient

With [letters by post](letters.md) there are two check boxes, **By e-mail** and **By post**; at least one must be on (form, REST and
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
  out again ([Letters](letters.md)).
- A **newsletter** goes only by e-mail (ticking *Newsletter* ticks *By e-mail* and unticks *By post*; both are locked);
  without e-mail address: *no e-mail address*.
- **Opt-outs** count for both ways: who unsubscribed from mailings (or from the series of the event, or from the one group)
  gets neither a mail nor a letter (*unsubscribed*).
- With **Send to: both** a child without e-mail address gets nothing of its own while its legal guardians get the mailing
  (*no e-mail address*), as before.

### 3. Siblings in one mail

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

### 4. Send from

*Send from* holds a real point in time in the **time zone of the settings** (stored in UTC, see
[Settings](../administration/system.md)); empty means at once when the mailing is sent.

### 5. Documents and attachments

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

### 6. Preview and REST/MCP

The form counts **mails · letters · left out** while it is changed; *Prepare* and *Review* show the same numbers and the
people left out with their reason. `GET /mailings/{number}` (MCP `get_mailing`) returns each recipient with its
`channel` (`mail` or `post`), `excluded` with the `reason` (`opt_out`, `no_email`, `no_address`, `only_email`,
`bad_address`, `not_subscribed`) and `counts` (`mails`, `letters`, `excluded`, `families`). `POST /mailings` (MCP
`create_mailing`) takes `by_email`, `by_post`, `one_per_family` and `scheduled_at`.

Rights stay as they were: who may see and create mailings is set by the role (*Mailings*); nothing in the logs names the
recipients.

### The frame of a mail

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
