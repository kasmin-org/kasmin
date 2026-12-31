# Log in

## What is it for?

Kasmin has **no passwords** and no separate user accounts. Everyone logs in with their **e-mail address**: Kasmin sends a **link** and a
**code** of six characters (for example `K7M-2QX`) to this address. There is no second factor. Person and login are one: whether
somebody may log in follows from the data of the person.

A login opens only the **person's own data in the portal**. The admin interface opens only through a [role](roles.md). How families and
members log in is described in the [portal](../portal/login.md). This page covers what the administration can know and do.

## Who may log in?

There is no switch "can log in". A person may log in when all of this is true:

1. They have an **e-mail address** (the person's form, section *Contact data*). A person has at most one, and an address belongs to
   exactly one person. Families do not share an address; invoices go to the paying person.
2. They are **not anonymised**.
3. Their login is **not locked** (see below).
4. They have reached the **minimum age** – only while *Use children and legal guardians* is on. A person without a date of birth
   counts as old enough.

On the page of the person, the line *Login* shows *May log in* or the reason why not, the address as *confirmed* or *not confirmed
yet (with the first login)*, and the last login.

## Example

The Sportverein Beispieltal has left the minimum age at 14:

| Person | E-mail address | Age | The page of the person shows |
|---|---|---|---|
| Ada Beispiel | `ada.beispiel@example.org` | 41 | May log in |
| Ben Muster | none | 38 | No login: no e-mail address |
| Kim Muster | `kim.muster@example.org` | 12 | No login yet: younger than the minimum age |
| Lou Muster | `lou.muster@example.org` | no date of birth | May log in |
| Max Beispiel | `max.beispiel@example.org` | 35 | No login: locked by an administrator |

## How to do it

### Let a person log in

1. *People → Person → Edit*: Enter the e-mail address under *Contact data* and save.
2. On the page of the person: **Send login link**. The link goes only to this address. You need this only to invite the person;
   otherwise they enter their address on the login page themselves.

The address you entered becomes confirmed when the person logs in with a link or code for the first time. Until then you can still fix a
typing error. An import sends no mails: Whoever is in Kasmin with an imported address can log in at once: they enter their address on the login page and get the link.

### Change the minimum age

*Administration → Global settings → Children and legal guardians → Own login from age* (administrators only; 6 to 18, preset 14). It is the same for all
children; there is no exception for a single child. Once the child is old enough, the legal guardian gives it an address of its own in the
portal ([Children](../portal/children.md)).

### Change an address

- **Not confirmed yet** (the person has never logged in): You change it in the form of the person.
- **Confirmed:** Only the person changes it, in the portal under *My data*, with a confirmation link to the new address. The form, the
  import and the interfaces do not allow it; otherwise somebody with rights for people could take another person's login away.
- **The mailbox is lost or taken over:** Lock the login (see below). While it is locked, administrators may replace the confirmed
  address in the form of the person. Then lift the lock; the new address is unconfirmed until the person logs in with it.
- **A person with an admin role:** Only administrators and the person themselves change the address – never a token and never an import.

### Make all links in older mails invalid

If somebody forwarded a mail with a personal link: on the page of the person, **Make links in mails invalid** (*People – Edit*). The person
does the same in the portal under *My data*. Afterwards the person can log in again at any time.

### Lock the login of a person

This is an emergency action for **administrators** only, for example when strangers read the person's mailbox or a login is misused.

1. Page of the person: **Lock the login for now**.
2. Enter a **reason** (required, at most 500 characters) and confirm with **Lock now**.

The person is logged out everywhere at once; their devices, links, codes and API tokens stop working. On the login page they get the same
answer as everybody and no mail; mails to them keep going out. Only administrators see the reason. You cannot lock your own login or the
last administrator who can log in.

**Lift the lock** (with a note if you like) lets the person log in again – with a new link or code. What ended with the lock stays
invalid. A locked person keeps their GDPR rights: copy and deletion go by mail or letter, and you do them under [Privacy](privacy.md).

## What Kasmin does to protect it

- **Same answer for everybody.** The login page answers the same for every address, known or not. So nobody finds out who is in the club.
- **Link and code.** Both are valid for 30 minutes and once. The link works in every browser; the code only in the browser that
  requested the mail. After five wrong codes, entering a code is blocked for 30 minutes; the link stays valid. At most three login mails
  go to one address in 15 minutes.
- **Staying logged in.** A device stays logged in for **30 days from its last use**. *My data* in the portal lists all devices; **Log out
  everywhere else** ends the others.
- **Admin roles.** Their devices are not remembered; the session ends after 120 minutes without use. **Every login of a person with an
  admin role is reported to all administrators by mail** (person, time, kind, IP address, browser). You cannot switch this off.
- **Links in other mails** (invoice, reminder, offered place, newsletter) are valid for 30 days, for an event until its end (at most a
  year). They give only restricted access: start page, invoices and offered places. For anything else Kasmin asks for a new confirmation
  with a link or code.
- **A link in somebody else's browser.** If another person is logged in there, Kasmin never logs anybody out by itself. The page asks you
  to log out first or to open the link in another browser.
- **Anonymising and merging** end the login of the person; an address of the duplicate is only taken over if you choose it in the dialog.
- **Log.** Every login, failed attempt, logout and lock is in the [audit log](privacy.md#the-audit-log).

The mailbox is the key: Whoever can read an administrator's mail can log in as them. Protect these mailboxes with a strong password and
the second factor of your mail provider.

## Typical mistakes

- **"Another person already logs in with …".** An address belongs to one person. Give each person their own or remove the address from
  the other.
- **A person gets no mail.** Check the address on the page of the person: *not confirmed yet* means nobody has logged in with it. Look
  in the spam folder and in the [mail log](../communication/mail.md).
- **A child cannot log in.** It is younger than the minimum age or has no address of its own.
- **The confirmed address cannot be changed.** That is intended; see "Change an address".

## Related topics

- [Roles and permissions](roles.md)
- [Portal: Log in](../portal/login.md)
- [Children and legal guardians](../people/families.md)
- [Privacy and audit log](privacy.md)
