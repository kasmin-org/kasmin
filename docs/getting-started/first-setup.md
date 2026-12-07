# First setup

This page sets up the basics step by step: a membership type and a group, the first member, an event series with an
event, and a registration form whose link you send to your members and put on your website. Every step names the exact
place in the administration (area in the top bar → page on the left → button). It takes about half an hour.

If you installed the **standard content**, some things exist already – e.g. membership types such as *Regular member*
and the forms *Safety sheet* and *General information*. Use them, change them or make your own as shown here.

## Membership type or group?

Both put people together, but for different purposes:

| | **Membership type** | **Group** |
|---|---|---|
| What it is | a **legal membership** of your organisation | a **set of people** |
| Examples | *Regular member*, *Supporting member*, *Associate member (event)* | *Team*, *Board*, *Kitchen*, *Children 8–12*, *Members with a member number* |
| Has | a first and a last day, a **fee** per month, quarter, half year or year (or a fee per event), a joining fee | members by hand, or by **rules** (age, membership, role, custom field …) |
| A person has | one running membership of a type at a time (memberships of the same type never overlap) – usually just one | **any number** of groups at the same time |
| Used for | who is a member, the yearly fee invoices, the member number | mailings, rights in the administration, forms and fields for some people only, lists, registration rounds |

```text
                     Alex                      Kim (10)                  Robin
 Membership type     Regular member            –                         Supporting member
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
2. **Duration**: *open-ended* (the usual case: the membership runs until it is ended). *For the duration of an event* is for
   people who become members only for one event ([Membership for the duration of an event](../admin/event-memberships.md)).
   This cannot be changed once the type has memberships. (Until package 16 the field was called *Valid for*.)
3. **Membership fee** (until package 16 *Pays a fee*): on, then **Yearly fee**, e.g. `30.00`. The **income account** is
   required; leave the preselected *Membership fees*. Leave *Fee in the year of joining* at *full fee* for now.
4. **Create**.

The yearly fee is invoiced later by the automation *Membership fees* ([Memberships](../admin/memberships.md#membership-types-and-fees)).

## 2. The first group

*People → Groups → New group*:

1. **Name**: e.g. `Team`.
2. **Kind**: *By hand* – you add the members yourself. (*By rules* fills the group by itself, e.g. *Membership* is
   *Regular member*, or *Age* from 8 to 12.)
3. **Create**. The page of the group opens; below it is the list **Members** with **Add person**.

You add people to it in step 3. More: [Groups](../admin/groups.md).

## 3. The first member

*People → People → New person*:

1. **Person**: *First name*, *Last name*, *Date of birth*, *Gender*.
2. **Address**: street, postcode, city, country (two letters, e.g. `AT`).
3. **Contact data → Add contact**: *Type* *E-mail*, the address, *Used for* keeps *Login*, *Information* and *Invoices*
   (with *Login* the person can log in to the portal). Add a phone number the same way.
4. **Create**. The page of the person opens.

Now give the person the membership: on the person page, list **Memberships** → **Add membership** → *Membership type*
`Regular member`, *First day* (today is filled in), no *Last day* → save.

And into the group: on the page of the group (*People → Groups → Team*) **Add person** and choose the person – or select
several people in *People → People* and use the bulk action **Add to a group**.

```text
 Alex Example ── membership: Regular member, from 1 Jan 2027, no last day ── pays 30.00 a year
              └─ groups: Team
```

Many members at once come with the import ([Import](../admin/import.md)).

## 4. Event series and event

An **event series** holds the events that repeat, e.g. every year's *Summer camp*; Kasmin uses it for statistics,
"took part last time" on the waitlist and groups by rules.

*Events → Event series → New event series*: **Name** `Summer camp` → **Create**.

The event itself comes in step 6, after its registration form – so that you can choose the form right away.

## 5. The registration form with the cancellation conditions

The questions that are asked when somebody registers are a form of the kind *Questions of an event*.

*Events → Forms → Forms → New form*:

1. **Kind**: *Questions of an event* (cannot be changed later). **Name**: e.g. `Questions summer camp`.
2. **Fields → Add field** for each question. For the cancellation conditions:
   - **Type** *Consent*,
   - **Label** `I accept the cancellation conditions.`,
   - **Help text (tooltip)** a short summary, e.g. `Free cancellation until 1 June; after that the deposit is not refunded.`,
   - **Asked** *per participant* (or *once per family*),
   - **Required** on – a required consent must be answered with *yes*, otherwise the registration is not sent.
3. Further questions as you like, e.g. *Arrives by bus?* (*Yes / No*).
4. **Create**.

The text of a consent is stored with the answer exactly as it was shown, so you can always prove what was accepted.

## 6. The event: date, price, places

*Events → Events → New event*:

1. **Event**: **Title** `Summer camp 2027`, **Series** `Summer camp`, **Start** and **End**, **Location**.
2. **Status**: *Registration open* – only open events can be registered for (keep *Draft* while you prepare). With
   *Registration opens* and *Registration closes* the status changes by itself at these times.
3. **Roles, places and age limits** – one role is there already:
   - **Name**: e.g. `Child` (or `Participant`), **Kind of role** *Participant*;
   - **Places**: e.g. `40` (empty = unlimited) – when they are taken, further registrations go to the waitlist;
   - **Minimum age** / **Maximum age**: e.g. `8` and `12`;
   - **Registered by**: *Legal guardians* for children (they register in the portal), *The person* for adults;
   - **Price**: e.g. `300.00`;
   - **Questions when registering**: the form of step 5.
4. **Prices, payment plan and sibling discount** (fold out): **Cancellation fee** and **Cancellation conditions** (the
   text shown before registering and when cancelling); a **payment plan** with instalments (deposit and balance) if you
   want ([Invoices](../admin/invoices.md)).
5. **Create**.

```text
 Summer camp 2027 · 5–12 Aug 2027 · Registration open
   role Child: 40 places, age 8–12, registered by legal guardians, 300.00, questions "Questions summer camp"
   cancellation conditions: "Free cancellation until 1 June …"
```

More: [Events](../admin/events.md), [Participant roles](../admin/participant-roles.md).

## 7. The link: public form or portal

How people register depends on who registers:

| Who registers | Way | Link to send |
|---|---|---|
| **adults themselves** (members, team, a club without children) | a **public form** *Register for an event* – no login needed | `https://camp.example.org/f/summer-camp-2027` |
| **children, by their legal guardian** | the **portal**: the legal guardian logs in, adds the child and registers it (public forms do not take children) | `https://camp.example.org/` (start page with *Log in* and *Sign up for the first time*) |

**Public form** – *Events → Forms → Public forms → New public form*:

1. **Kind** *Register for an event*, **Title** `Summer camp 2027`.
2. **Address**: suggested from the title; below it *Address of the form:* shows the full address with **Copy**.
3. **Event** `Summer camp 2027`, **Role** the role of step 6. The questions of the role (step 5, with the consent to the
   cancellation conditions) are asked on the form.
4. **Minimum age**: 18 by default; **Opens** / **Closes** if you like.
5. Switch on **Active** – a new form starts switched off – and **Create**.

Whoever sends the form confirms the address with a link in a mail; only then is the registration saved
([Registration → Public forms](../admin/registration.md#public-forms)).

**Portal for families** – families who are not in Kasmin yet sign up themselves with the form *Sign-up (family
account)*. Every installation has one, switched off: *Events → Forms → Public forms → Sign-up (family account)* → switch
on **Active**. Then the start page shows *Sign up for the first time*. Families you imported or entered just log in. The
[portal handbook](../portal/registrations.md) explains the registration to them.

## 8. Send the link

**By mail to your members:**

1. *Communication → Mail templates → New mail template*: **Name** `Registration summer camp`, **Group** *General*,
   **Subject** and **Body** with the link – a link alone in a paragraph becomes a button. **Create**.
2. *Communication → Mailings → New mailing*: **Name**, **Mail template** of step 1, **Recipients** → **Groups**: a group
   by rules *Membership is Regular member* (or *Team* of step 2). With children, **Send to** decides whether the legal
   guardians, the person or both get it. **Create**.
3. In the list of mailings: **Prepare** makes all mails and holds them, **Review** shows them one by one and who is left
   out, **Send** sends them. Large mailings (by default more than 50 mails) wait for an approval first
   ([Mail → Approval of large mailings](../admin/mail.md#approval-of-large-mailings)).

Instead of a group you can filter *People → People* (e.g. by membership type), select the people and use **Write to the
selected**: it makes a draft mailing for them.

**On your website:** put the address of the public form (or of the start page) as a link or button on your website. A
public form can also be shown inside a page of your website (add your website under *Administration → Global settings →
Websites that may embed public pages*, then use the address with `?embed=1`, see
[Event planning → Public page and embedding](../admin/event-planning.md#public-page-and-embedding)).

## What next

- [Roles](../admin/roles.md): give your team access to the administration.
- [Forms and safety sheet](../admin/forms.md): the safety sheet and the forms kept from year to year.
- [Invoices](../admin/invoices.md): organisation data, the invoice run, payments.
- [Automations](../admin/automations.md): reminders, membership fees, safety sheet reminders.
- The [portal handbook](../portal/overview.md) for your families and members.
