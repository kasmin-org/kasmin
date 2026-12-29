# Examples

Three short calls with `curl`. Replace `your-kasmin.example` and the token; the token needs the scopes named in each example
([Tokens](tokens.md)). The names below are invented. Add `-H "Idempotency-Key: some-unique-text"` to a write call that must not run twice.

```bash
export KASMIN=https://your-kasmin.example/api/v1
export TOKEN=kas_…
```

## List the people of a group

Scope `people:read`. The Sportverein Beispieltal wants the members of its group *Trainers*.

1. Find the group: `GET /groups` lists all groups with their `id`.

   ```bash
   curl -s -H "Authorization: Bearer $TOKEN" $KASMIN/groups
   ```

2. Read the members of group 4 (`GET /groups/{id}` has a `members` list), or filter the people:

   ```bash
   curl -s -H "Authorization: Bearer $TOKEN" "$KASMIN/people?group=4&per_page=100"
   ```

The answer holds `data` (one entry per person with `id`, `first_name`, `last_name`, `birth_date` …) and `meta` with `total`, `page` and
`last_page`. Ask for `page=2` until `page` equals `last_page`.

## Register a person for an event

Scope `events:write`. The Ferienlager Waldwiese registers Mia Beispiel as a participant.

1. Look up the ids: `GET /events` gives the event's public id, `GET /people?search=Beispiel` the person's. The roles of the event are in `GET /events/{id}`.
2. Send the registration:

   ```bash
   curl -s -X POST -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
     -H "Idempotency-Key: waldwiese-mia-2027" \
     -d '{"person": "01JQ…", "role": "Participant"}' \
     $KASMIN/events/01JP…/registrations
   ```

`201` with the participation (`status`, `waitlist_position`) means it worked. `422` carries the reason the admin interface would give, for
example that the event is full or the person is too young. `role` is the id or the exact name of a role of the event.

## Read open invoices

Scope `finance:read`. The Musikverein Musterdorf wants everything that is overdue.

```bash
curl -s -H "Authorization: Bearer $TOKEN" "$KASMIN/invoices?status=overdue&per_page=50"
```

Every invoice has `number`, `payer`, `total`, `paid`, `open`, `due_on` and `status`. `status=issued` and `status=partially_paid` give the
open ones that are not yet due. Fetch `GET /invoices/{id}/pdf` for the PDF.

## Related topics

- [REST API](rest.md)
- [Tokens and rights](tokens.md)
