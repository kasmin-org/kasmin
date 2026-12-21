# Your club in one hour

## What is it for?

After the installation, this page leads you through the essentials: your organisation, membership types, groups, the first
people and a first event. After that Kasmin is set up far enough to work with. You build up everything else later.

The example is the **Sportverein Beispieltal** ([example clubs](example-clubs.md)). Replace the names and amounts with
your own.

## Before you start

- Kasmin is installed and you are logged in with your e-mail address (at `/admin`). During the installation you named
  your club and entered the mail server.
- If you created the **standard content**, there are already membership types (*Ordentliches Mitglied*,
  *Außerordentliches Mitglied*, *Ehrenmitglied*), a custom field *Mitgliedsnummer* and event templates. Change or delete
  what does not fit.
- The areas are in the bar at the top, the pages of the area on the left. "*People → Groups*" means: **People** at the
  top, **Groups** on the left.
- Mail sending is set up by a person with administrator rights (step 2). Everybody else does not see that page.

## How to set up

### 1. Check the organisation

1. *Administration → Organisation*: Check **Name of the organisation**, **E-mail address**, **Postal address** and **Website**.
   They appear on invoices and in mails.
2. Choose the **Country of the organisation** and, if you like, upload a **Logo**.
3. Tap **Save**.

### 2. Check the mail sending (administration)

Login links, invoices and reminders go out by mail. A person with administrator rights checks this once:

1. *Administration → E-mail sending*: Are the **Sender** (name and address) and the **Mail account** right?
2. Send a **Test mail** to your own address. If it arrives, mail sending is fine.

Mails go through a queue that the cron job works off every few minutes. A mail can therefore take a few minutes.

### 3. Create a membership type

1. *People → Membership types → Create membership type*. A window opens.
2. **Name**: `Erwachsene`.
3. Tick **Membership fee** and enter the **Yearly fee**: `60.00`.
4. Tap **Create**. Create `Jugend` with `30.00` the same way.

A joining fee, another fee interval or a fee in the year of joining are added with **Add more functions**. More:
[Memberships](../people/memberships.md).

### 4. Create a group

1. *People → Groups → Create group*.
2. **Name**: `Tennis`. **Kind**: *By hand* – you add the people yourself. (*By rules* fills a group by itself, for
   example with everybody whose membership is *Erwachsene*.)
3. Tap **Create group**. The group opens; under **Members** you add people later.

Which kind for what? [Terms](terms.md).

### 5. Create the first people

1. *People → People → Create person*.
2. Enter **First name**, **Last name**, **Date of birth**, the **Address** and the **E-mail**, for example `Thomas Wagner`,
   `thomas.wagner@example.org`. Whoever is to log in to the portal needs an e-mail address.
3. In the section **Membership**: **Membership type** `Erwachsene`, **Date of joining** (today is entered).
4. Tap **Create person**.
5. Add the person to the group: *People → Groups → Tennis*, under **Members** **Add person**.

You bring in many people at once with the [import](../people/import.md). You add several existing people to a group in
*People → People* with a tick in front of each row and the bulk action **Add to a group**.

### 6. Create a first event

1. *Events → Events → Create event → Start empty*. (With **From a template …** you start from a template, for example
   *Event with registration* from the standard content.)
2. **Title**: `Hallenturnier 2027`. Enter **Start**, **End** and **Place**.
3. **Status**: *Registration open*, as soon as people may register. With **Registration opens** and **Registration
   closes** the status changes by itself at those times.
4. Tab **Roles and places**, **Add role**: **Name** `Teilnahme`, **Kind of role** *Participant*, **Places** `48`,
   **Price** `15.00`, **Registered by** *The person*.
5. Tap **Create event**.

How people register, and how instalments, forms and the waiting list work: [Events](../events/events.md) and
[Registration](../events/registration.md).

## Typical mistakes

- **The yearly fee is missing.** The field only appears when **Membership fee** is ticked.
- **Nobody can register.** The event is still on *Draft*. Only with *Registration open* does it take registrations.
- **The test mail does not arrive.** Look in the spam folder and check *Administration → E-mail sending*; more under
  [Installation](../installation/overview.md).
- **A person cannot log in.** They have no e-mail address, or the address already belongs to another person.

## What comes next

- [Roles](../administration/roles.md): give your team access to the administration.
- [Invoices](../money/invoices.md): fee invoices and payments.
- [Mails and templates](../communication/mail.md): the first mailing.
- [The portal](../portal/overview.md): what your members and families see.
- [Import](../people/import.md): bring over your list.
