# First setup

This page sets up the basics step by step: a membership type and a group, the first member, an event series with an
event, and a registration form whose link you send to your members and put on your website. Every step names the exact
place in the administration (area in the top bar → page on the left → button). It takes about half an hour.

If you installed the **standard content**, some things exist already – e.g. membership types such as *Regular member*
and, with children, the form *Safety sheet*. Use them, change them or make your own as shown here.

## Membership type or group?

Both put people together, but for different purposes:

| | **Membership type** | **Group** |
|---|---|---|
| What it is | a **legal membership** of your organisation | a **set of people** |
| Examples | *Regular member*, *Associate member*, *Honorary member* | *Team*, *Board*, *Kitchen*, *Children 8–12*, *Members with a member number* |
| Has | a first and a last day, a **fee** per month, quarter, half year or year, a joining fee | members by hand, or by **rules** (age, membership, role, custom field …) |
| A person has | one running membership of a type at a time (memberships of the same type never overlap) – usually just one | **any number** of groups at the same time |
| Used for | who is a member, the yearly fee invoices, the member number | mailings, rights in the administration, forms and fields for some people only, lists |

```text
                     Alex                      Kim (10)                  Robin
 Membership type     Regular member            –                         Associate member 
                     since 2024, pays 30.00                              since 2026, pays 15.00
 Groups              Team, Board,              Children 8–12             Members (by rule)
                     Members (by rule)         (by rule: age)
```

**Rule of thumb:** if it is about *being a member* (with a fee and dates that count legally), it is a membership type.
For everything else – who gets a mail, who may do what, who sees a form – use a group. A group **by rules** can follow
the memberships: the rule *Membership* puts everybody with a running membership of a type into the group, and it stays
up to date by itself.

## 1. The first membership type

*People → Membership types → New membership type* (a window opens):

1. **Name**: e.g. `Regular member`.
2. **Membership fee**: ticked, then **Yearly fee**, e.g. `30.00`.
3. **Create**. Everything else (fee interval, joining fee, income account …) can be added later with *Add more functions*.

The standard content already brings *Regular member*, *Associate member* and *Honorary member*; rename or delete them as you
like. People who are members only for one event need no type of their own
([Membership for the duration of an event](../people/memberships.md)).

The yearly fee is invoiced later by the automation *Membership fees* ([Memberships](../people/memberships.md#membership-types-and-fees)).

## 2. The first group

*People → Groups → New group*:

1. **Name**: e.g. `Team`.
2. **Kind**: *By hand* – you add the members yourself. (*By rules* fills the group by itself, e.g. *Membership* is
   *Regular member*, or *Age* from 8 to 12.)
3. **Create group**. The page of the group opens; below it is the list **Members** with **Add person**.

You add people to it in step 3. More: [Groups](../people/groups.md).

## 3. The first member

*People → People → New person*:

1. **Person**: *First name*, *Last name*, *Date of birth*, *Gender*.
2. **Address**: street, postcode, city, country (searchable list, e.g. *AT – Austria*).
3. **Contact data**: *E-mail* and *Mobile number* – one of each per person. The address is used for the login to the portal,
   information and invoices.
4. **Create person**. The page of the person opens.

Now give the person the membership: on the person page, list **Memberships** → **Add membership** → *Membership type*
`Regular member`, *First day* (today is filled in), no *Last day* → save.

And into the group: on the page of the group (*People → Groups → Team*) **Add person** and choose the person – or select
several people in *People → People* and use the bulk action **Add to a group**.

```text
 Alex Example ── membership: Regular member, from 1 Jan 2027, no last day ── pays 30.00 a year
              └─ groups: Team
```

Many members at once come with the import ([Import](../people/import.md)).

## 4. Event series and event

An **event series** holds the events that repeat, e.g. every year's *Holiday camp*; Kasmin uses it for statistics,
"took part last time" on the waitlist and groups by rules.

*Events → Event series → New event series*: **Name** `Holiday camp` → **Create event series**.

The event itself comes in step 6, after its registration form – so that you can choose the form right away.

## 5. The registration form with the cancellation conditions

The questions that are asked when somebody registers are a form of the kind *Questions of an event*.

*People → Forms → Forms → New form*:

1. **Kind**: *Questions of an event* (cannot be changed later). **Name**: e.g. `Questions holiday camp`.
2. **Fields → Add field** for each question. For the cancellation conditions:
   - **Type** *Consent*,
   - **Label** `I accept the cancellation conditions.`,
   - **Help text (tooltip)** a short summary, e.g. `Free cancellation until 1 June; after that the deposit is not refunded.`,
   - **Required** on – a required consent must be answered with *yes*, otherwise the registration is not sent.
3. Further questions as you like, e.g. *Arrives by bus?* (*Yes / No*).
4. **Create form**.

The text of a consent is stored with the answer exactly as it was shown, so you can always prove what was accepted.

## 6. The event: date, price, places

*Events → Events → Create event → Start empty*:

1. **Event**: **Title** `Holiday camp 2027`, **Series** `Holiday camp`, **Start** and **End**, **Location**.
2. **Status**: *Registration open* – only open events can be registered for (keep *Draft* while you prepare). With
   *Registration opens* and *Registration closes* the status changes by itself at these times.
3. Tab **Roles and places**, *Add role*:
   - **Name**: e.g. `Child` (or `Participant`), **Kind of role** *Participant*;
   - **Places**: e.g. `40` (empty = unlimited) – when they are taken, further registrations go to the waitlist;
   - **Minimum age** / **Maximum age**: e.g. `8` and `12`;
   - **Registered by**: *Legal guardians* for children (they register in the portal), *The person* for adults;
   - **Price**: e.g. `300.00`;
   - **Questions when registering**: the form of step 5.
4. Tab **Prices and instalments**: a **payment plan** with instalments (deposit and balance) if you want, and under *Add more functions* →
   *Cancellation* the **cancellation fee** and **terms** (the text shown before registering and when cancelling)
   ([Invoices](../money/invoices.md)).
5. **Create event**.

```text
 Holiday camp 2027 · 5–12 Aug 2027 · Registration open
   role Child: 40 places, age 8–12, registered by legal guardians, 300.00, questions "Questions holiday camp"
   cancellation conditions: "Free cancellation until 1 June …"
```

More: [Events](../events/events.md), [Participant roles](../events/events.md).

## 7. The link: public form or portal

How people register depends on who registers:

| Who registers | Way | Link to send |
|---|---|---|
| **adults themselves** (members, team, a club without children) | a **public form** *Register for an event* – no login needed | `https://club.example.org/f/summer-camp-2027` |
| **children, by their legal guardian** | the **portal**: the legal guardian logs in, adds the child and registers it (public forms do not take children) | `https://club.example.org/` (start page with *Log in* and *Sign up for the first time*) |

**Public form** – *People → Forms → Public forms → New public form*:

1. **Kind** *Register for an event*, **Title** `Holiday camp 2027`.
2. **Address**: suggested from the title; below it *Address of the form:* shows the full address with **Copy**.
3. **Event** `Holiday camp 2027`, **Role** the role of step 6. The questions of the role (step 5, with the consent to the
   cancellation conditions) are asked on the form.
4. **Minimum age**: 18 by default; **Opens** / **Closes** if you like.
5. Switch on **Active** – a new form starts switched off – and **Create**.

Whoever sends the form confirms the address with a link in a mail; only then is the registration saved
([Registration → Public forms](../events/registration.md#set-up-public-forms)).

**Portal for families** – families who are not in Kasmin yet sign up themselves with the form *Sign-up (family
account)*. Every installation has one, switched off: *People → Forms → Public forms → Sign-up (family account)* → switch
on **Active**. Then the start page shows *Sign up for the first time*. Families you imported or entered just log in. The
[portal handbook](../portal/registrations.md) explains the registration to them.

## 8. Send the link

**By mail to your members:**

1. *Communication → Mail templates → New mail template*: **Name** `Registration holiday camp`, **Group** *General*,
   **Subject** and **Body** with the link – a link alone in a paragraph becomes a button. **Create mail template**.
2. *Communication → Mailings → New mailing*: **Name**, **Mail template** of step 1, **Recipients** → **Groups**: a group
   by rules *Membership is Regular member* (or *Team* of step 2). With children, **Send to** decides whether the legal
   guardians, the person or both get it. **Save as draft**.
3. In the list of mailings: **Prepare** makes all mails and holds them, **Review** shows them one by one and who is left
   out, **Send** asks once more and then sends them.

Instead of a group you can filter *People → People* (e.g. by membership type), select the people and use **Write to the
selected**: it makes a draft mailing for them.

**On your website:** put the address of the public form (or of the start page) as a link or button on your website. A
public form can also be shown inside a page of your website: add `?embed=1` to the address; nothing has to be set up in
Kasmin ([Event planning → Public page and embedding](../events/templates.md#embed-pages-on-a-website)).

## What next

- [Roles](../administration/roles.md): give your team access to the administration.
- [Forms and safety sheet](../events/forms.md): the safety sheet and the forms kept from year to year.
- [Invoices](../money/invoices.md): organisation data, the invoice run, payments.
- [Automations](../administration/automations.md): reminders, membership fees, safety sheet reminders.
- The [portal handbook](../portal/overview.md) for your families and members.

## First login

Kasmin has two doors, both at the address of your installation:

| Address | For | What it is |
|---|---|---|
| `https://club.example.org/admin` | the office: administrators, board, leaders, team with rights | the **administration**: people, events, mails, invoices, settings |
| `https://club.example.org/portal` | legal guardians, participants, members, team | the **portal**: everybody's own data, children, registrations, invoices ([portal handbook](../portal/overview.md)) |

The start page `https://club.example.org/` leads everybody who is logged in to the right door: people with a role in
the administration go to `/admin`, everybody else to `/portal`. There is one login for both.

### 1. Log in

**Right after the installation on web hosting**, click **Open Kasmin** on the last page: you are logged in. Then open the link in the mail
that Kasmin sends you – that confirms your address, and the yellow note goes. If no mail arrives, correct the mail server under
*Administration → E-mail sending* **before** you log out.

Later, and with Docker:

1. Open `https://club.example.org/admin`. You land on the page **Log in**.
2. Enter the **e-mail address of the first administrator** that you gave in the installation, and press **Send login
   link**.
3. Kasmin sends a mail *Your login link for …* with a link and a code of six characters, e.g. `K7M-2QX`. Open the link
   and press **Continue**, or type the code on the page *Enter code*. Both are valid for 30 minutes and once.
4. You are in the administration. Your first login also confirms your address.

Administrators always log in with a fresh link (they are never remembered on a device), and every login of an
administrative role is reported to all administrators by mail. The details: [Login](../administration/login.md).

**No mail?** Look into the spam folder. If nothing arrives within a few minutes, the mail server is wrong: on web hosting
[this way out](../installation/technical/installer.md#a-mail-server-stored-without-the-test-is-wrong) helps, in Docker the `KASMIN_MAIL_`
variables and `docker logs kasmin`. The login page says the same for every address on purpose, so it cannot tell you
what went wrong.

### 2. Find your way in the administration

The bar at the top has the areas **People**, **Events**, **Communication**, **Finance** and **Administration**; the
navigation on the left shows the pages of the area that is open. Every page has a link **Help for this page** below its
title that opens the matching page of this documentation; the pages of the area **Finance** have a button **Guide** at the
top right instead. The area **Finance** has a menu of its own with ten entries – pages that belong together are tabs – and the
booking period you work in at its top ([The menu of the accounting](../accounting/do-i-need-it.md#menu)).

### 3. Check that mails arrive

Logins, confirmations, invoices and reminders all go by mail. Enter the mail account once in the administration:

1. *Administration → E-mail sending*.
2. **Sender**: *From name* (e.g. the name of your organisation), *From address*, optionally a *Reply-to* address.
3. **Mail account**: *Delivery* *Via SMTP server*; under *SMTP* the server, port (465 with SSL, 587 with STARTTLS),
   encryption, user name and password of the mailbox. In Docker these are filled in from the variables already.
4. Save, then press **Test mail** at the top and send it to your own address.

The mail account in the administration counts from now on (on web hosting it replaces the `MAIL_` lines of `.env`). All
other mails go through a queue that the **cron job** works off every 5 minutes – so a confirmation can take up to five
minutes. More: [Mail](../communication/mail.md).

### 4. Look at the system status

*Administration → System → System status* (administrators only) checks the installation. Go through the **Checks** at
the top; red and yellow lines say what to do. Most important after an installation:

| Check | Fine when | If not |
|---|---|---|
| Cron job | it ran within the last 15 minutes | set it up: [Hosting → The cron job](../installation/overview.md#the-cron-job-required) (not needed in Docker) |
| Files outside public/ | the web server does not deliver `.env` | point the domain to `public/`: [Hosting](../installation/overview.md#the-folder-of-the-domain-public) |
| Memory, PHP version, database | green | ask your hoster; [what the server must offer](../installation/overview.md#what-the-server-must-offer) |
| Key of the installation | saved | see the next step |
| Mail: DNS records | SPF, DKIM and DMARC found | publish the records shown, so your mails do not end in spam |

All checks and what they mean: [System status](../administration/system.md#system-status).

### 5. Save the key of the installation

Safety sheets and IBANs are stored encrypted with the **key of the installation**. The key is not part of any backup:
without it, these data cannot be read after a loss of the server. On the system page, section **Save the key**, choose
**Download as a file, encrypted with a password of your choice** (recommended), confirm with the code Kasmin sends you
by mail (*Send the code by mail*), and keep the file **apart from the backups**, e.g. in your password safe. Kasmin reminds all administrators until it is done. Details:
[System → Saving the key](../installation/backup.md#saving-the-key).

### 6. The portal

Open `https://club.example.org/portal`. As the first administrator you have no children, so the portal says that your
account is for the administration and offers **To the admin interface**. To see the portal as a family sees it, open a
person in the administration (*People → People*) and press **View the portal of this person**: the portal opens read-only,
exactly as this person sees it, and the preview is recorded in the audit log.

### Next step

[First setup](first-setup.md): the first membership type and group, a member, an event and a registration form.
