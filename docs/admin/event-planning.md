# Templates, copies, dates, public pages and rounds

## Templates and copies

- *Events → Event templates*: everything a new event starts with (roles, ages, prices, payment plan, cancellation rules,
  questions, documents, rounds). Three types are installed with the defaults.
- *Events → Create event* (since N4 one button with a choice): *Start empty*, *From a template …* or *Use an existing event as
  the template …* (as *Copy*). The empty form also has *Template (optional)* on top: it fills the form, and roles, prices,
  payment plan, rounds and documents come with the new event. *Copy* at an event makes the next one; *Save as template* keeps
  it as a type.
- All dates move by the same number of days – local calendar days, also for an event that starts after midnight; a time keeps
  its local time of day across summer time (since N7). People, invoices and bookings are never copied. A new event is a draft.

## Status by date

*Announce on*, *Registration opens* and *Registration closes* change the status, and so do the start (*running*) and the end
(*finished*). Each date acts once: a change by hand afterwards stays. Every change is in the audit log. Cancelled events are
left alone; a date that passed while the event was cancelled does not act after *Take place after all* (since 0.65.1,
[Calendar](calendar.md#cancelling-an-event)).

**Finished and archived events are left alone as well.** If you set one back to an active status by hand – in the form, with
`PATCH /api/v1/events/{id}` or MCP `update_event` – it counts as checked at that moment (since 0.66, 105A): the dates that passed
while it was finished or archived do not act afterwards and do not override the status you chose; later dates act as always.
Before 0.66 they all acted at the next run of the cron job:

```text
 20 Mar "Finished" by mistake │ 1 Apr "registration opens" │ 15 Apr set back by hand: Announced │ 30 Jun closes │ 17 Jul start
                              │ (finished: no effect)       │ stays Announced (before 0.66: Open) │ (only from Open) │ → Running
```

A change between two active statuses (e.g. *Open* → *Announced*) is not a check: the dates still due act as before.

## Documents and image

Documents (PDF, JPG, PNG, up to 10 MB) are visible for participants and their legal guardians in the portal, or for everyone on
the public page. People on the waitlist do not see them. Files are stored privately.

## Public page and embedding

*Public page* shows `/events/<id>`: dates, place, prices, places, public documents and the registration buttons. Drafts and
archived events are never shown.

To show the page or a public form on your website, add `?embed=1` to its address – nothing has to be set up in Kasmin:

```html
<iframe src="https://camp.example.org/f/alumni?embed=1" style="width:100%;height:900px;border:0"></iframe>
```

**Which pages may be embedded** (since the feedback round 02e; before, only the websites of the setting *Websites that may
embed public pages*, which is gone). With `?embed=1` the page leaves out the logo and the frame of Kasmin, and the browser
allows **any website** to show it (`Content-Security-Policy: frame-ancestors *`, no `X-Frame-Options`):

| Page | With `?embed=1` | Without `?embed=1` |
|---|---|---|
| public event page `/events/<id>` | any website | only Kasmin itself |
| public form `/f/<address>`, also the answer after sending it | any website | only Kasmin itself |
| list of dates `/calendar` ([Calendars](calendar.md#list-of-dates-on-the-website)) | any website | only Kasmin itself |
| everything else: login, portal, administration, installation, sign-up, confirmation links, system pages, API | only Kasmin itself | only Kasmin itself |

Why the same public pages without `?embed=1` stay with Kasmin: they are the full pages with the logo and links meant for
the browser window; nobody needs them in a frame, and keeping every page that is not meant for frames out of them is the
simplest protection against a website that lays a page of Kasmin under its own buttons (clickjacking).

**An embedded page always acts as a guest.** The browser never sends the session cookie of Kasmin into a frame of another
website: the cookie has `SameSite=Lax` (Kasmin keeps `lax` even if `SESSION_SAME_SITE=none` is set in `.env`). Somebody who
is logged in to Kasmin sees the embedded form exactly as a stranger does; it can neither read nor change anything of the
login.

**Forms in a frame** work without that cookie:

```
  website of the organisation ── iframe ──► /f/alumni?embed=1 (guest, no cookie)
                                               │ send
                                               ▼
                         POST /f/alumni?embed=1 ── no CSRF token needed for /f/…
                                               ├─ honeypot, proof of work (about a second), 5 per minute and address
                                               ├─ error  → the form again, with the messages, in the frame
                                               └─ ok     → "Thank you", in the frame; the confirmation mail follows
```

The public forms need no CSRF token (there is no login to misuse); the proof of work, a hidden field for bots and the limit of
5 sendings per minute and address protect them, in a frame as anywhere else. A **sign-up form** (kind *sign-up*) continues
with the page of the code, which needs the session: embedded, it is sent in the whole window (`target="_top"`), where Kasmin
is the website itself. The registration of children also opens outside the frame, because it needs a login.

## Registration rounds

Without rounds, registration depends on the status only. With rounds for a role:

| Round | What happens |
|---|---|
| Returning participants | people who were in this role at the previous event of the series get an offer (age must fit) |
| Selection | people with at least *n* events in the series in a role of the kind *participant* (before 0.38: as a child; see [Participant roles](participant-roles.md)) get offers: previous year first, then number of events, then earliest registration; optionally only members of a group |
| Waitlist | from its start on, free places are offered to the waitlist |
| Open for all | places are taken directly; before that, new registrations go to the waitlist |

The automation *Registration rounds* runs daily and **asks for approval** before anything is sent; every recipient gets one mail with
its own children (and the invoices it pays, see below).

- *Answer in the portal*: accept or decline until the round closes.
- *Paying the first instalment*: the invoice is sent with the offer, paying it takes the place. Unpaid places are released three
  days after the deadline, because transfers take time; the invoice is then proposed for correction.

People who declined get no second offer. *Participants → Offer a place* offers out of turn, with a reason.
