# Custom fields

## What is it for?

Every club keeps details about its people that no software knows in advance: the plot in an allotment society, a rank, until when a first aid
course is valid – and almost always a **member number**. *Custom fields* add such details to every person. They appear on the page of the
person, as column and filter in the list of people, in the export, in mails, in the rules of groups and in the import.

## When do I use it, when something else?

Kasmin has two ways to store more about a person. [Terms](../getting-started/terms.md) explains the difference to groups and memberships.

| | Custom field | Form (for example the safety sheet) |
|---|---|---|
| For | simple details that are often needed | confidential details: health, medication, consents |
| Stored | **unencrypted**, one value | encrypted, **every version stays** |
| Confirmation | none | once a year or before an event, with reminders |
| List, filter, export, mail | yes | no |

**Rule of thumb:** what you would not write on a list that hangs in the kitchen belongs in a [form](../events/forms.md), not in a custom field.
Health data never belong in a custom field. Date of joining and date of leaving are no fields at all: Kasmin works them out from the
[memberships](memberships.md#member-date-of-joining-date-of-leaving).

## Example

Kleingartenverein Sonnenwiese creates three fields: *Member number* (automatic number, `M-{number:4}`), *Plot* (number) and *Water meter
calibrated until* (date). The list of people can then show a column *Plot*, and the filter *Water meter calibrated until* in the next 2 months finds who needs a new meter.

## How it works

### Create a field

1. *People → Custom fields*, **Create custom field** (roles that may edit the settings: administrators and board).
2. *Name* (unique) and *Type*: *Text* (up to 255 characters), *Number* (up to 14 digits, 4 decimals), *Date*, *Choice* or *Automatic number*.
   The type cannot be changed once people have a value.
3. For *Choice* enter the choices and switch on *Several possible* if several may be chosen. Renaming works everywhere; a removed choice stays
   with the people who have it and is offered to nobody else.
4. Optional *Help text*, *Required* (the page of the person does not leave it empty; imports and the portal do not insist) and *Section*.
5. Save. Change the order by dragging the rows; the page of the person, columns and export follow it.

*Active* off hides a field everywhere, the values stay. **Delete** removes the values of all people too; the dialog names the number.

### Decide who sees and changes a field

*Who sees and edits it* has three options:

| Option | Typical for |
|---|---|
| *Everybody with access to people* (default) | spirit name, member number |
| *Only who may see health data* | lifeguard badge until |
| *Only who may see finance* | direct debit mandate since |

Who may see the field follows from the rights of the roles under *Administration → Roles*; whoever may also edit the area changes it, administrators always.
A field a role does not see is missing for it everywhere: on the page, in columns, filters, export, rules and imports. Changing works only in the person form,
that is with the right to edit *People*.

### Set up a member number

1. Create a field of the type *Automatic number*. The *Format of the number* needs `{number}` exactly once: `{number}` gives 1, 2, 3 …;
   `M-{number:4}` gives M-0042; `{year}-{number:3}` gives 2027-007. *Next number* is the one the next person gets.
2. Under *Given out* choose:
   - *to every new person*: at once on creating;
   - *with the first membership (not one for the duration of an event)* (default): with the first lasting membership, the usual member number;
   - *with the first membership, also one for the duration of an event*: guests of a camp get one too;
   - *only by hand*: with **Give out the next number** on the page of the person or a bulk action in the list.
3. For people you already have: **Give numbers to everybody without one** in the list of fields. It works in blocks; what does not fit into one request the
   cron job gives out in the next minutes, or you click again.

A number never occurs twice, and a person gets only one per field. Numbers entered by hand (for example from an old system) are skipped by the counter. Numbers are not
given out again; whoever is anonymised loses theirs. Emptying a number in the form does nothing.

### Show a field in the portal

*In the portal* has three levels: *not shown* (default), *shown to the person* (under *My data*, for a child on the page of the child) and *changed by the person*.
Automatic numbers can never be changed there.

### Order fields under headings

*People → Custom fields → Sections* creates headings, for example *For the camp*. Give every field a *Section*; the page of the person and the portal show *More details*
first, then every section. A removed section keeps its fields.

## Where a field appears

- **List and export:** columns with the column button, sortable. **Filter** has conditions per field (text: contains, begins with …; number: equal, at least, at most; date: before, after,
  in the month, also relative like *in the next 2 months*; choice: is one of the chosen). The result goes into a mailing with the bulk action *Write to the selected*.
- **Changing several people:** [Change N](people.md#change-several-people-at-once) sets a value for many (not for numbers and unique fields).
- **Groups:** the rule *Custom field* ([Rules on custom fields](groups.md#rules-on-custom-fields)).
- **Import:** columns `field:<field>` ([Importing](import.md#custom-fields)).
- **Lists of an event** as further columns ([Lists](../events/lists.md)) and as a question in forms ([Forms](../events/forms.md)).
- <a id="6-in-mails"></a>**Mails:** every field for everybody with access to people is a placeholder, for example
  `{{ recipient.fields.member_number|default('') }}`. *Insert placeholder* in the mail editor lists it as *Field: Member number*. Fields of the areas *Health data* and *Finance*
  never appear in mails. More: [Mail](../communication/mail.md).
- **Data protection:** the data access request names every value, anonymising deletes them, when merging the value of the kept person applies. Changes are logged, without the values.

Kasmin does not remind anybody of a date that expires. Use the filter or a [group](groups.md#rules-on-custom-fields) with the rule *from … to*
(`today` to `today+30`) and write to it.

## Fixed fields of Kasmin

The same page also shows the **fixed fields**: first name, last name, date of birth, gender, e-mail address, mobile number, address and country, with a lock and the type
*Fixed (Kasmin)*, in one order with your own. They cannot be deleted and keep their type, but you can:

- **rename** (empty = standard name) and set a **help text** that stands where somebody fills it in;
- **show and hide**, separately for *Shown in the administration* and *In the portal*. If you hide a field that Kasmin needs, Kasmin asks first and says what then no longer
  works (without a date of birth no age limits apply);
- **make required** (*Required*): this applies everywhere the field is shown.

### The rules

- First name and last name are always shown and always required.
- The e-mail address is always shown (it is the login) and not required while children are used: they often have none of their own.
- A required field must be shown in the administration or in the portal.
- Hidden fields are missing in the person form, the list and the export, but their values stay and are still imported.

## Typical mistakes

- **Allergies written into a field.** Fields are unencrypted. Use a form such as the safety sheet.
- **The type cannot be changed.** People already have values. Create a new field.
- **A number is given twice.** Kasmin refuses a number that another person already has.
- **A field is missing in the list.** Your role does not see the area of the field, or the column is hidden.

## Related topics

- [People](people.md)
- [Memberships](memberships.md)
- [Groups](groups.md)
- [Importing](import.md)
- [Roles](../administration/roles.md)
