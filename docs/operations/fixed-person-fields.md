# Fixed fields of a person

> German version: [docs/de/operations/fixed-person-fields.md](../de/operations/fixed-person-fields.md).

The fixed fields of a person – first name, last name, date of birth, gender, e-mail address, mobile number, address
and country – are on the page of the custom fields, in one order with them. This page explains how that works, the rules that
keep what Kasmin needs, and the limits. The short version is in [Custom fields](../admin/person-fields.md#fixed-fields-of-kasmin).

## How it is stored

Each fixed field is a row of the table `person_fields` with the type `core` and the key `core:<field>` (`core:birth_date`).
Its values stay where they always were (the columns of `people` and the contact points). The model of the custom fields
leaves these rows out with a global scope, so nothing that works with custom fields sees them: values, the list of people,
exports, mail placeholders, filters, forms, groups by rules and the REST endpoints `/person-fields`. Only the page of the
fields (`PersonFieldResource`) and `App\Support\People\CoreFields` read them.

| Column | Meaning for a fixed field |
|---|---|
| `name` | own name; empty = the standard name in the language of the installation |
| `sort`, `section_id` | place in the one order and the section (heading) |
| `active` | shown in the administration (person form and view) |
| `portal` | `visible` or `hidden`: whether the portal asks for it |
| `required` | required where it is shown |

Every installation begins with the eight rows in the usual order of a form (shown everywhere, only the names
required); custom fields come behind them. A new custom field goes to the end.

## The rules

`CoreFields::guard()` runs on every save of a fixed field – the dialog, the switches of the list, REST and MCP alike:

```text
  first_name, last_name   always shown (admin and portal), always required
  email                   always shown (it is the login); never required while children are used (they often have none)
  required                needs the field shown somewhere (admin or portal)
  type                    stays "core"; a fixed field is never deleted
```

Where a setting is locked, the dialog and the switch of the list say why. Without children (*Use children and legal guardians* off)
the e-mail address can be made required. Switching children on ends that; what was set is kept and counts again without them.

Required counts only where the field is shown: a date of birth required but hidden in the portal is required in the person
form and not asked in the portal. That way hiding never leaves a form that cannot be sent.

Hiding a field that Kasmin uses is allowed, after a question that names what stops working:

| Field | What it is for | Hidden |
|---|---|---|
| Date of birth | age limits, age groups, children and adults | a person without one cannot register for a role with an age limit |
| Gender | rooms, groups, statistics; required for a new child in the portal | missing for rooms and statistics |
| Mobile number | emergency and participant lists | missing in these lists |
| Address | letters instead of mails, invoices, labels | no letters, invoices without an address |
| Country | addresses abroad | every address counts as one at home |

## Where it applies

- **Person form:** the fixed and the custom fields in the one order – first those without a section under *Person*, then each
  section. A field hidden for the administration is not in the form; its value stays as it is when the person is saved.
- **View of a person:** the names, and the hidden fields are left out.
- **Portal:** the own data (e-mail, mobile number, address in their order), adding a child (first and last name, date of birth,
  gender) and the page of a child. What the portal does not show it does not ask for and does not take from a request (the
  server answers 404 to a mobile number or an address that is hidden, and ignores date of birth and gender of a new child). A
  date of birth or gender shown there stays required for a new child, as before. The custom fields of the portal come after
  the fixed ones, in their own order.
- **REST and MCP:** `GET /person-core-fields` (`people:read`) and `PATCH /person-core-fields/{key}` (`settings:write`) with
  `name`, `sort`, `section`, `shown_in_admin`, `portal`, `required`; MCP `list_person_core_fields` and
  `update_person_core_field` pass them through; `locked_because` says why `hide` or `required` is locked. `PATCH /people/{id}` refuses to empty a required fixed field (422). Values
  stay readable and writable over REST whatever is hidden: an integration does not lose data because a field is hidden on a
  page.

<a id="lists-export-import-and-public-forms-n8"></a>

## Lists, export, import and public forms

These follow the names and the hiding as well. Technical names (REST, MCP, the columns of an import file) stay the
same – an integration never depends on a name chosen in the interface.

| Where | Names | Hidden field |
|---|---|---|
| List of people (*People*) | column headings and the filters (query builder) by the own names; the city by its part, after the own name of the address when it has one (*Home address – City*) | hidden in the administration: no column, no filter (date of birth: also *Age* and the age filter; address: *City*) |
| Export of the list (CSV, XLSX, PDF) | the headings of the list | not exported – the export takes the columns of the list |
| Event lists (participants, figures, contacts, bus, cars, groups, missing, emergency) and the attendance list | headings by the own names | hidden in the administration: **no column** – gender (also the four columns of the figures), date of birth (also *Age*), mobile number (*Phone*); the attendance list does not offer them as columns. The birthday list stays |
| Import wizard | *Own name (technical name)*, e.g. *Given name (first_name)*; a column of the file is also guessed by the own name | hidden in the administration: **not offered** for the assignment; a column of the file named like it (`birth_date`) is **still assigned and imported** |
| Public forms (page and REST `GET /public/forms/{slug}`) | labels by the own names (address: its name above street, postal code, city) | hidden in the portal: not asked and not taken from a request – date of birth (a minimum age is then confirmed with the tick), mobile number (`asks_phone`), address (`ask_address` = `no`), country (`asks_country`) |
| Registration in the portal | first and last name by the own names | – (always shown) |

Why the import still reads a hidden field: hiding is about pages, not about data. A file that brings a date of birth keeps
it, as REST does, and nothing is lost when the field is shown again. Who does not want it leaves the column out of the file.

Why the public forms follow the portal and not the administration: they ask the person itself, as the portal does.

## Permissions

The page is for roles that may edit the settings, as for the custom fields. Changing a fixed field is recorded in the audit
log (the model of the fields). The portal shows a person only its own data and that of its children, as before.

## Limits

- The statistics and the birthday list of an event do not follow the hiding; see
  [Lists, export, import and public forms](#lists-export-import-and-public-forms).
- The address is one field (street, postal code and city together); the country is a field of its own, asked in the portal
  only together with the address.
- In the portal the custom fields come after the fixed ones; the order applies within each.
