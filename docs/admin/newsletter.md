# Newsletter

*Communication → Newsletter*. The newsletter is a mailing to everybody who **subscribed** to it – people from outside, members,
legal guardians, participants alike. It goes **only**
to people who subscribed, and everybody can subscribe and unsubscribe in several places.

## Switching it on

*Communication → Newsletter* (people with *Settings: edit*):

| Setting | Meaning |
|---|---|
| *Use the newsletter* | Off: nobody can subscribe, no newsletter mailing is prepared, and newsletter mails still waiting are not sent. The portal shows the switch only to people who are still subscribed, so that they can unsubscribe. People who subscribed stay subscribed for later. |
| *Sign-up form* | The public form of the kind **Newsletter** where people subscribe. Needed to switch on; only active forms of that kind are offered. |
| *Ask for the newsletter on other public forms* | Public forms of other kinds (event, application, sign-up of legal guardians) show the question *I would like to receive the newsletter by e-mail. I can unsubscribe at any time.* where their switch *Ask for the newsletter* is on. Locked while the newsletter is off (*Switch on "Use the newsletter" first.*). |

The page also shows how many people are subscribed. While the newsletter is on, its sign-up form cannot be deactivated, deleted
or changed to another kind – switch the newsletter off or link another form first. A form of the kind *Newsletter* is open only
while the newsletter is on; otherwise it shows that it is closed. Like every public form it has a minimum age (by default 18):
as it asks no date of birth, it asks for a tick *I am at least 18 years old.* (see
[Minimum age of public forms](registration.md#minimum-age-of-public-forms)).

Each change of these settings is in the audit log (*newsletter.settings_changed*, with the old and the new values).

## People who only get the newsletter

Somebody from outside who subscribes becomes a person in Kasmin, but no member: there is no membership type for it, so nobody counts as
a member, gets a fee or a member number only because of the newsletter. *Newsletter only* is whoever is subscribed and **nothing
else** – never had a membership, never registered for an event, has no role and no family in Kasmin.

The list *People* leaves them out, and says so above the list:

```
 12 people only get the newsletter and are not shown here.  Show
```

*Show* brings them in for the session, with the badge *Newsletter only*. A search finds them as well, so nobody is entered twice. The
filter *Newsletter* shows who is *subscribed*, *not subscribed* or *Newsletter only*; the [rules of a group](groups.md#rules) know the
same.

## Who is subscribed

A person is subscribed when its **latest newsletter consent** says *yes*. Every subscription and every unsubscription is a new
consent with the date, the source and – for a subscription – the text the person agreed to, so the history can always be shown
(*Communication → Consents and opt-outs*, the data copy of the person). Every change is in the audit log as well
(*newsletter.subscribed*, *newsletter.unsubscribed*).

```
 public form ──(confirmation link)──┐
 question on other forms ───────────┤
 portal profile ────────────────────┼──▶ consent "newsletter: yes" ──▶ subscribed
 person page (with consent) ────────┤                                      │
 REST / MCP (with consent) ─────────┘                                      │
                                                                           ▼
 link in every newsletter ─┐                                        newsletter mailings
 one-click of mail program ┼──▶ consent "newsletter: no" ──▶ not subscribed
 portal, person page, API ─┘
```

| Where | Who | Source in the consent | Confirmation |
|---|---|---|---|
| Public form of the kind *Newsletter* | anybody | `public_form` | double opt-in: nothing happens before the link in the confirmation mail is used (3 days valid) |
| Question on another public form | anybody | `public_form` / `sign_up` | the same confirmation as the form itself |
| Portal profile, section *Newsletter* | the person itself | `portal` | none needed: the person is logged in with its own login address ([Login](login.md#confirmed-addresses)) |
| Person page, action *Subscribe to the newsletter* / *Unsubscribe* | people (edit) | `admin` | only with the consent of the person, e.g. given on paper or by phone |
| `PUT /people/{id}/newsletter`, MCP `set_person_newsletter` | tokens with `people:write` | `api` | as on the person page |
| Link in every newsletter | the recipient | `mail_link` / `one_click` | page with a button, then a confirmation |

The legal basis is the consent of the person (GDPR Art. 6 (1) a). Whoever subscribes a person by hand or by the API must have this
consent; Kasmin records who did it and when.

## A mailing becomes a newsletter

*Communication → Mailings → New*: switch **Newsletter** on (shown while the newsletter is on; choosing a template of the group
*Newsletter* switches it on). Then:

- **Recipients**: without groups, event or people, the mailing goes to **everybody subscribed**. With groups, an event or people,
  it goes to those of them who are subscribed; the others are listed in the review as *not subscribed to the newsletter*.
- **To the person itself**: routing, *Siblings in one mail* and *By post* do not apply – a newsletter goes to the subscribed person, one mail
  each, also to a subscribed child with its own address (and not to its legal guardians).
- **Link to unsubscribe**: every newsletter mail carries, below the text, *You get this newsletter because you subscribed to it.
  Unsubscribe* – a signed link without login, valid as long as the mail is kept. Mail programs get the same address as
  *List-Unsubscribe* with one-click (RFC 8058), so *Unsubscribe* in the mail program ends just the newsletter.
- Undeliverable addresses, missing addresses and the approval of large mailings work as for every mailing.

Example: 240 people are in the group *Members*, 95 of them subscribed. A newsletter to the group goes to the 95; the review lists
145 people as *not subscribed*. A newsletter without recipients goes to all subscribers, e.g. 95 members and 60 people from
outside who subscribed with the public form: 155 mails.

Ordinary mailings (switch off) respect *Receive no more information about events* and the opt-outs per event series and group
– and with a template of the group *Newsletter* also a refusal of the newsletter: who unsubscribed does not get it.

**Changes after preparing:** a newsletter checks the subscription again when each mail is sent. Who unsubscribes while the mails
wait in the queue – or everybody, when the newsletter is switched off meanwhile – does not get it; the mail is cancelled (*not
subscribed to the newsletter (any more)*). A prepared mailing that is changed (e.g. switched to a newsletter, other recipients or
template) is a draft again: the held mails are deleted and it is prepared anew.

## The link to unsubscribe

```
 newsletter mail ──▶ link ──▶ page "You are subscribed to our newsletter"   (nothing changed yet)
                                   │
                                   └─ button "Unsubscribe" ──▶ "You are unsubscribed" (consent no, audit log)
                                                                   │
                                                                   └─ button "Subscribe again" (only while it is on)
```

Opening the link changes nothing: mail scanners of companies open links in mails, and an unsubscription would happen without the
person. Only the button does. The link is signed: changing a character of it gives *403*. It works without login and is not
bound to a time, so it also works in a newsletter from last year. Mails about the own registrations and invoices are always
sent – the link ends only the newsletter. The footer of every mail keeps its link *Notifications and data* as well (all
information mails, single event series and groups, deletion of the data).

## In the portal

> For subscribers: [Portal → My data → Newsletter](../portal/my-data.md#newsletter).

*Portal → Profile → Newsletter*: *You get the newsletter* / *You do not get the newsletter* with a button to change it. While the
newsletter is off the section is shown only to people who are still subscribed, so they can unsubscribe. A preview of the portal
by an administrator (*View the portal of this person*) changes nothing.

## Limits

- One newsletter per installation; there are no lists or topics within the newsletter (for topics: groups and their opt-outs).
- Kasmin does not check whether a subscription by hand or by the API has a consent – it records who made it.
- Somebody without an e-mail address can be subscribed but gets nothing (listed as *no e-mail address*).

## REST API and MCP

- `GET /newsletter` (`people:read`): `enabled`, `form`, `form_title`, `form_url`, `ask`, `subscribers` (number).
- `PATCH /newsletter` (`settings:write`): `enabled`, `form` (id of an active public form of the kind newsletter), `ask`. On without
  such a form answers 422 (field `form`).
- `GET /newsletter/subscribers` (`people:read`): id, name and the day of the latest subscription.
- `GET|PUT /people/{id}/newsletter` (`people:read` / `people:write`): `subscribed` (`true` only while the newsletter is on).
- `POST /mailings` with `"newsletter": true` makes a newsletter (422 while it is off); `GET /mailings/{number}` shows `newsletter`.
- MCP: `get_newsletter`, `update_newsletter`, `list_newsletter_subscribers`, `get_person_newsletter`, `set_person_newsletter`,
  `create_mailing` with `newsletter`.

Example: `PATCH /newsletter` with `{"enabled": true, "form": 7}`, then `POST /mailings` with
`{"name": "Spring news", "template": "Newsletter", "newsletter": true}`.
