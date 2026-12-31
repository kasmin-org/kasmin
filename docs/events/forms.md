# Forms

## What is it for?

With forms you ask for what you need to know for an event: allergies, health insurance, how people travel, emergency contacts,
consent for photos. There are two kinds:

- **Person** (e.g. the **health form**): kept for all events, filled in in the portal and confirmed once a year.
- **Questions of an event**: answered when registering, for that event only.

All answers are stored encrypted. Fields with the tick *Confidential* are seen only by whoever may see health data ([Who sees health data?](../administration/roles.md#who-sees-health-data)).

## When do I use it, when something else?

- **You need the same information for every event** (allergies, vaccinations)? Use a form of the kind *Person*: the family fills it in once,
  confirms it every year, and it is already prefilled.
- **Only one event asks it** (travel, room wish, “I authorise … to vote for me”)? Use *Questions of an event*.
- **A value should stay with the person** (e.g. *First aid until*)? Use a [custom field](../people/person-fields.md); a question can write
  into such a field (below).
- Whoever only wants to know who comes needs no form: the registration is enough.

## Example

Ferienlager Waldwiese has the health form of the installation (emergency contacts, health insurance, food, allergies, medication,
photo consent) and asks one question of the event for the camp 2027: *Travel by bus or on your own?* The legal guardians of Kim (9)
fill in the health form in the portal and answer the travel question when registering. Whoever may see health data reads *Yes, namely: Nuts* in the list for the kitchen;
the travel answer is in the list *Answers*.

## How to

### Create a form

1. *People → Forms → Forms*, **New**. **Kind**: *Person (kept for all events)* or *Questions of an event* (cannot be changed later).
2. **Name** and, if you like, **Description**.
3. For the kind *Person*:
   - **For**: who fills it in ([see below](#decide-who-a-form-is-for)).
   - **Maximum age**: the form applies up to and including this age (empty: no limit).
   - **Confirm every … days**: e.g. 365 for yearly.
   - **Show the emergency contacts**: shows the emergency contacts of the person at the top.
   - **Contains health data**: in the administration the answers are seen only by who may see health data.
   - **Ask for it for events**: whoever has not filled in or confirmed it is on the list *Forms still missing*, in the dashboard and
     as a task in the portal, and Kasmin reminds them by mail (below).
4. Under **Fields** use **Add field**, then **Save**.

If you do not want to build the health form and the lists by hand, create them with **Create children content** or **Create camp
content** (*Administration → Global settings*; the camp also asks for vaccinations, co-insurance and swimming). What exists stays unchanged.

### Add questions

Every field has a **Type**, a **Label**, a **Help text (tooltip)** and the ticks **Required** and **Confidential**. The fields are
collapsed; **Clone** copies one. Every change saves a new **version**; existing answers keep theirs. A label may occur once in a form.

| Type | For |
|---|---|
| **Text** | a word, a sentence or – with *Several lines* – several lines. *Check number* checks the check digit of an Austrian, German or Swiss insurance number |
| **Choice** | Yes/No, sizes, health insurances; *Several possible* allows more than one |
| **Number**, **Date** | with *Smallest value* and *Largest value* |
| **Year since birth (e.g. vaccinations)** | person forms only: the person chooses a year from birth to today, or *No* or *Unknown*; shown as “2010 (Vincent was 3 years old)” |
| **Phone**, **E-mail** | are checked when saving |
| **Consent** | yes or no, e.g. for photos |
| **Custom field (writes into the field)** | questions of an event only: the answer goes into the field of the person (below) |

There are no repeatable groups and no person pickers: several rows are a text with several lines, another person is a text with their name.

#### Define the choices of a Choice field

1. Choose the type **Choice**. Under **Choices** use **Add choice**, or **Insert Yes/No** and **Insert health insurances** for ready lists.
2. **With a text field** asks for a text as well (*Yes, namely:* → “Nuts”). **Nothing to report** marks a real answer that nobody has to act
   on (*None*): it is missing from lists with *Only people with something to report*.
3. **Renaming changes no answer** (*Swimmer* becomes *Can swim* everywhere). If something should mean something else, add a new choice.
4. **Removing:** if there are answers, the choice stays grey as *no longer offered*; whoever chose it keeps it. **Offer again** brings it back.

*None* is an answer, not a missing answer: whoever has not answered shows **Still missing** in the lists.

#### Let questions write into custom fields

For a question of an event choose the type **Custom field** and the field, e.g. *Power name* or *First aid until*. In a public form the
answer fills only an empty field; in the portal it replaces the value if the person may change the field there.

### Use questions of an event

1. Create a form of the kind **Questions of an event** (steps above).
2. In the event, tab *Roles and places*, choose the form at the role under **Questions when registering**. Every role can have its own. Every
   question is asked of every participant; consents marked *Required* must be given.
3. Under *More details*, **Answers can be changed until** sets how long the family may change its answers: until the start of the event, or until another day.

The answers are in the list *Answers*, in the row of the registration (**Answers**) and, chosen as a column, in own lists. Confidential
questions appear in no mail. Before registering the family sees places, price, instalments and cancellation terms.

### Decide who a form is for

For a person form, **For** decides who fills it in:

| For | Applies to | Filled in by |
|---|---|---|
| **Everybody** | everybody | children: the legal guardians; otherwise the person |
| **Children (filled in by the legal guardians)** | people with a running legal guardian | the legal guardians |
| **Adults (filled in by the person itself)** | everybody else | the person in the portal, under *My registrations* |
| **Only members of chosen groups** | whoever is a member of one of the chosen **Groups** today (subgroups do not count) | as above |

The **Maximum age** counts in addition. Where a form does not apply, the person page says *Does not apply* (never meant for them) or *No
longer needed* (meant once, not any more). Without children the choice *Children* does not exist.

Example Kleingartenverein Sonnenwiese: a form *Swimming permission* applies only to the groups *Swimming course spring* and *Swimming
course autumn*; the members of the board do not see it.

### Emergency contacts in the health form

A form with **Show the emergency contacts** begins with a numbered list: 1. the legal guardian (fixed, with the data of their profile), then
**Add more** with name, relation, phone and an optional e-mail address. With two or more children a contact with **Applies to all my
children** is on the health forms of all of them. Adults keep their own contacts from number 1. Who else keeps the contacts: [Children and legal guardians](../people/families.md#emergency-contacts).

### Fill in, confirm, remind

In the portal a form is always **prefilled** with the existing answers. The family checks it and clicks **Save and confirm** at the bottom;
sent unchanged it counts as *confirmed unchanged*. Every save is a version with date and person (**History**). Kasmin does not send
a mail with the answers.

If a form has **Ask for it for events**:

1. The list **Forms still missing** (*Events → Events → Lists*) shows who is missing. Tick rows, **Send reminder**: every family gets
   one mail per missing form (the template *Reminder of a form*).
2. The automation **Form reminders** writes by itself, per family and form.
3. Under *More details* of an event, **Health data not older than … days** demands that the form was confirmed at most that long before the start.

## Typical mistakes

- **A form does not appear in the portal.** *For* does not fit the person (e.g. *Children* for an adult), the maximum age is exceeded or the person is in none of the chosen groups.
- **The kitchen does not see an allergy.** The list is not set up for the question: choose the question as a column ([Lists](lists.md#create-an-own-list)).
- **A choice cannot be deleted.** There are answers; it stays as *no longer offered*.
- **A label is refused.** It already occurs in the form (upper and lower case do not matter).
- **Confidential fields cannot be changed.** With answers only people with access to health data may remove them or make them less confidential.

## Related topics

- [Lists and event folder](lists.md)
- [Registration and waitlist](registration.md)
- [Custom fields](../people/person-fields.md)
- [Children and legal guardians](../people/families.md)
- [Portal: Forms](../portal/forms.md)
