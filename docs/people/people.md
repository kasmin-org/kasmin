# People

## What is it for?

*People → People* is your club's address book: members, parents, children, helpers, guests. Every person has one entry with
name, contact data, memberships, groups, registrations and invoices. Events, invoices and mailings use these entries.

## When do I use it, when something else?

- **Record, change or find one person:** this page.
- **Create many people at once:** [Importing](import.md).
- **Who belongs to which circle?** [Groups](groups.md) for groups of people, [Memberships](memberships.md) for members,
  [Custom fields](person-fields.md) for details like a plot number. [Terms](../getting-started/terms.md) explains the difference.
- **Children:** [Children and legal guardians](families.md).

## Example

Sportverein Beispieltal admits Lena Berger (lena.berger@example.org) as a member. The secretary creates her, chooses *Regular
member* with the date of joining 01/03/2027 and saves. From that day Lena is a member, gets her member number and appears in the list.

## How it works

### Create a person

1. *People → People*, **Create person**.
2. First name and last name are required. Enter date of birth, e-mail address, mobile number and address as far as you have them.
3. In the section *Membership* choose the *Membership type* and the *Date of joining*. Without a type the person is not a
   member. You enter the last day and further memberships later on the page of the person ([Memberships](memberships.md)).
4. Save. Kasmin gives out the member number itself; whoever may edit people can also change it by hand.

### Search and filter people

Search by name or town at the top of the list. **Filter** narrows it down: by membership (also on a reference date or in a year), age,
group, role, event or a custom field. Conditions can be combined with *and*, *or* and *not*. The column button shows more columns,
**Export** writes the list to a file (Excel, CSV or PDF).

### Change several people at once

1. Tick the people in the list. **Change N** (for example "Change 12") and *Actions for N people* appear at the top.
2. **Change N** changes the same detail for all: *Letters by post* (only if you use [letters](../communication/letters.md)) and your
   custom fields of the type text, number, date or choice. Tick what is to change, enter the value, and read under *What happens*
   whom it affects. Then **Change**. At most 200 people at a time.
3. *Actions for N people* offers *Add to a group*, *Remove from a group* (groups filled by hand only), *Write to the selected* (creates a
   [mailing](../communication/mailings.md) as a draft) and *End membership on …*.

### Merge duplicate entries

1. *People → Maintenance → Duplicate entries*. Kasmin lists pairs with the same name, a similar name and the same date of birth, or the same e-mail address.
2. **Different people** remembers that they are two people. **Merge** opens the dialog.
3. Choose which entry stays, and for details that differ the value of each field. For the e-mail address nothing is preselected:
   without a choice the kept entry keeps its own.
4. Confirm. Registrations, invoices, mails, forms and emergency contacts of the other entry move to the kept one; what is not taken
   over stands in its *Notes*. **This cannot be undone.**

Kasmin refuses to merge if the other entry has roles for the administration (remove them first), both have different legal
guardians (end one first) or both are invoiced for the same event (cancel one first).

### Work on the page of a person

The page shows details, memberships, groups, registrations and invoices. At the top: **Timeline** (what happened when),
**Send login link**, **View the portal of this person** and, for administrators, **Download data**. Anonymising and deleting are
described under [Data protection](../administration/privacy.md).

## Contact data and country

Every person has **one e-mail address and one mobile number**. More would make every list and every mail unclear. Special cases have
other ways: invoices for somebody else go to the paying person (see [Who pays](families.md#who-pays)), further numbers for emergencies
are [emergency contacts](families.md#emergency-contacts).

- **An address belongs to one person.** The person logs in with it; a second person cannot get the same address.
- **Only the person changes a confirmed address**, in the portal, with a confirmation link to the new address. The administration
  cannot replace it; administrators can only while the login of the person is locked. This protects against somebody else taking over an account.
- <a id="e-mail-addresses-in-small-letters"></a>**Small letters:** Kasmin stores every e-mail address without spaces at the edges and in small letters.
  `Lena.Berger@Example.org` and `lena.berger@example.org` are the same address.
- **Mobile number:** digits, spaces and `/ ( ) - .`, a `+` only at the beginning, up to 40 characters. The same holds for every telephone number in
  Kasmin. Older numbers with words stay; Kasmin only asks for another form when you change them.
- **Country:** a valid two-letter country code (`AT`, `DE`, `CH`). In the form you search by code or name; the usual countries are at the top
  (German: Austria, Germany, Switzerland; English: United States, United Kingdom, Ireland).
- **All or nothing:** if one detail is rejected, the rest is not saved either.

The portal does not show the *Notes*, but they are part of the copy of the data that a person can download: write nothing in them the person may not read.

### Postcode and town

While you type an address, Kasmin fills in the town for the postcode. If there are several towns, you choose one. It also works the
other way round: type the beginning of the town and choose the postcode. This applies to every address: people, organisations, the
portal and public forms, for addresses in Austria, Germany, Switzerland and Liechtenstein.

- **It is only a suggestion.** Kasmin never changes what you typed, and any other town can be entered, for example a village that is
  not in the list. An import takes exactly what the file says.
- **Nothing leaves your server.** The lists are part of Kasmin. No address is sent anywhere. The cron job renews the official lists of
  Austria, Switzerland and Liechtenstein every 30 days; the one of Germany comes with updates of Kasmin.
- **Switching it off:** *Administration → Global settings → Suggest postcode and town*. How old the lists are is on the system status.

| Country | Source |
| --- | --- |
| Austria | [Postal codes](https://www.data.gv.at/katalog/dataset/f76ed887-00d6-450f-a158-9f8b1cbbeebf), RTR-GmbH – data.rtr.at, [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) |
| Switzerland, Liechtenstein | [Official directory of towns and cities](https://www.swisstopo.admin.ch/en/official-directory-of-towns-and-cities), © swisstopo |
| Germany | Contains information from [OpenPLZ API Data](https://github.com/openpotato/openplzapi.data), © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright), made available under the [Open Database License (ODbL)](https://opendatacommons.org/licenses/odbl/1-0/) |

## Typical mistakes

- **"Another person already logs in with this address."** A shared family address stays with the legal guardian; the child gets an address of its own or none.
- **The address of a person cannot be changed.** It is confirmed. The person changes it in the portal under *My data*.
- **Kept the wrong entry when merging.** Kasmin cannot take it back. Check both entries carefully in the dialog.

## Related topics

- [Memberships](memberships.md)
- [Groups](groups.md)
- [Custom fields](person-fields.md)
- [Importing](import.md)
- [Logging in](../administration/login.md)
