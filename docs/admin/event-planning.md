# Templates, copies, dates and public pages

## Templates and copies

- *Events → Event templates*: everything a new event starts with (roles, ages, prices, payment plan, cancellation rules,
  questions, documents). Which ones there are to begin with: [templates of the installation](../operations/installation.md#templates).
- *Events → Create event* (one button with a choice): *Start empty*, *From a template …* or *Use an existing event as
  the template …* (as *Copy*). The empty form also has *Template (optional)* on top: it fills the form, and roles, prices,
  payment plan and documents come with the new event. *Copy* at an event makes the next one; *Save as template* keeps
  it as a type.
- All dates move by the same number of days – local calendar days, also for an event that starts after midnight; a time keeps
  its local time of day across summer time. Invoices and bookings are never copied, participants only if you want it
  ([below](#taking-participants-along)). A new event is a draft.

## Taking participants along

*Copy* and *Use an existing event as the template …* ask in a second step who is registered in the new event at once – e.g. the children of
the last camp with its waitlist, or everybody of the course before. Without a tick nobody is taken over.

1. **Tick the roles.** Next to each you see how many have a place and how many wait. Who cancelled or did not come is not there.
2. **Check the names.** Everybody whose age fits on the new date is ticked. Take ticks away, or set them for people who are too old or too
   young.
3. **Read what will happen**: who gets a place and who goes to the waitlist. Nothing is created before the last button, e.g. *Create and take over
   38 people* – all or nothing.

| Before | In the new event |
|---|---|
| a place (registered, confirmed or attended) | a place, in the order of the registrations before; without a free place the waitlist. Reserve places stay free |
| waitlist | waitlist, with the date and the priority from before: nobody loses the place in the queue |
| too old, too young, without a date of birth | only when you tick the person |
| anonymised, asked for the deletion of the data, a child without a legal guardian | never; the reason is shown |

**It happens quietly.** Nobody gets a mail or an invoice, and automations that start at a registration do not run. As long as the new event is a
draft, the people taken over do not see it in the portal either. With *Send a confirmation*, everybody taken over (for a child its legal guardian)
gets the usual confirmation of the registration with the status, and the registration is in the portal at once.

The prices and instalments are those of the new event. A reduced price, a reserve place and the answers to the questions of the registration are
not taken over. Nothing changes in the old event.

Who may edit the old event can take its participants along. REST and MCP do the same, with a preview (`dry_run`,
[API](api.md#taking-participants-along)).

## Status by date

*Announce on*, *Registration opens* and *Registration closes* change the status, and so do the start (*running*) and the end
(*finished*). Each date acts once: a change by hand afterwards stays. Every change is in the audit log. Cancelled events are
left alone; a date that passed while the event was cancelled does not act after *Take place after all* ([Calendar](calendar.md#cancelling-an-event)).

**Without an end of its own the registration closes at the start of the event.** *Registration closes* takes over the start as soon as you
enter it and moves with it until you enter another time; an emptied field means the start again. The same holds for copies, recurring
dates, REST and MCP; a template simply stays without an end.

You can also let people register after the start (late registrations). The form then shows a yellow warning, which does not stop
you from saving, REST and MCP answer with `warnings`, and the registration stays open until then; afterwards the event is *Running*.

**Finished and archived events are left alone as well.** If you set one back to an active status by hand – in the form, with
`PATCH /api/v1/events/{id}` or MCP `update_event` – it counts as checked at that moment: the dates that passed
while it was finished or archived do not act afterwards and do not override the status you chose; later dates act as always:

```text
 20 Mar "Finished" by mistake │ 1 Apr "registration opens" │ 15 Apr set back by hand: Announced │ 30 Jun closes │ 17 Jul start
                              │ (finished: no effect)       │ stays Announced                     │ (only from Open) │ → Running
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

**Which pages may be embedded** (before, only the websites of the setting *Websites that may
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
