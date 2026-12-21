# Moving from Webling

## What is it for?

Kasmin reads the members and member groups of your Webling account directly through the Webling interface. You export nothing and need no file.
The import is the same as for a table ([Importing](import.md)): dry run, repeatable, can be rolled back. Kasmin **only reads** and never writes anything back to Webling.

## When do I use it, when something else?

- **Your members are in Webling:** this page.
- **Your members are in a table:** [Importing](import.md).
- **Old invoices** from Webling this way does not fetch; for them there is the [invoice archive](import.md#invoices-from-the-system-used-before).
  Documents and accounting from Webling are not taken over.

## Example

Kleingartenverein Sonnenwiese has 300 members in Webling. In March it imports them, in April once more: the dry run says *new 4, update 296* (unchanged
people count as *update* too), and the import changes the 6 changed addresses. On the day of the switch the last import runs; after that the club keeps everything only in Kasmin.

## How it works

### Create the key in Webling

In Webling create an API key **with read right only** (in Webling under *Administration → API*). Kasmin needs nothing more, and a key that can only read cannot change your data.
Kasmin does **not store** the key.

### Import the members

1. *People → Maintenance → Import people*, *Source*: **Webling**.
2. Enter the *Webling address* (`https://<your-organisation>.webling.eu`) and the *Webling API key*. Then **Read source** (at most 5,000 members).
3. Check the assignment under *Assign the fields*. Kasmin assigns the standard fields of Webling (first name, name, birthday, gender, e-mail, mobile, street, postcode, town)
   itself; fields of your own organisation (*Legal guardian 1*, *Member number*) you assign by hand to the import fields or to [custom fields](import.md#custom-fields).
4. **Dry run**, then **Import**.

The Webling groups become **groups by hand** with the same names; Kasmin creates missing ones. If a Webling group has the name of a group by rules, Kasmin skips only
this group for the member and says so in the row ([Groups](groups.md)).

### Import again

Every member keeps its Webling ID. A further import **updates** those who changed, creates new ones and duplicates nobody. Whoever was deleted in Webling stays in Kasmin. Kasmin
overwrites at the next import what you changed only in Kasmin: correct data in Webling during the parallel phase. There is no automatic comparison; you start every import yourself.

## Typical mistakes

- **The source cannot be read.** Check address and key (Kasmin removes spaces at the edges) and whether the key has the read right.
- **Values are wrong.** A gender `w` stays `w`, a date in another format is refused: Kasmin translates no values. Change them in Webling or use an
  [AI assistant](../api/ai-assistants.md).
- **Health data is missing.** It is never imported; the legal guardians enter it in the portal.

## Related topics

- [Importing](import.md)
- [People](people.md)
- [Groups](groups.md)
- [AI assistants](../api/ai-assistants.md)
- [Children and legal guardians](families.md)
