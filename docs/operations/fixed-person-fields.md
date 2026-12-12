# Fixed fields of a person

> German version: [docs/de/operations/fixed-person-fields.md](../de/operations/fixed-person-fields.md).

Since N7 the fixed fields of a person – first name, last name, date of birth, gender, e-mail address, mobile number, address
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

The update writes the eight rows once, in the order the form had, with everything as before (shown everywhere, only the names
required); custom fields keep their order behind them (their `sort` + 100). A new custom field goes to the end.

## The rules

`CoreFields::guard()` runs on every save of a fixed field – the dialog, the switches of the list, REST and MCP alike:

```text
  first_name, last_name   always shown (admin and portal), always required
  email                   always shown (it is the login), never required (children often have none)
  required                needs the field shown somewhere (admin or portal)
  type                    stays "core"; a fixed field is never deleted
```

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
  `update_person_core_field` pass them through. `PATCH /people/{id}` refuses to empty a required fixed field (422). Values
  stay readable and writable over REST whatever is hidden: an integration does not lose data because a field is hidden on a
  page.

## Permissions

The page is for roles that may edit the settings, as for the custom fields. Changing a fixed field is recorded in the audit
log (the model of the fields). The portal shows a person only its own data and that of its children, as before.

## Limits

- Lists, exports, the import, public forms and the statistics do not follow the names and the hiding of the fixed fields; they
  keep their columns.
- The address is one field (street, postal code and city together); the country is a field of its own, asked in the portal
  only together with the address.
- In the portal the custom fields come after the fixed ones; the order applies within each.
