# REST-API

Alles, was eine Anbindung oder ein KI-Assistent braucht, läuft über **API-Tokens**. Ein Token handelt im Namen der
Administratorin oder des Administrators, die oder der es erstellt hat, begrenzt auf die dafür gewählten **Berechtigungen (Scopes)**.
Es funktioniert nicht mehr, sobald diese Person die Rolle Administration verliert oder sich nicht mehr anmelden darf (z. B. weil
ihre Anmeldung gesperrt ist: Die Sperre widerruft alle ihre Tokens, siehe [Anmelden](../administration/login.md#die-anmeldung-einer-person-sperren)).

## REST-API v1

Basisadresse `https://your-kasmin.example/api/v1`, Header `Authorization: Bearer kas_…`, JSON hinein und heraus.

- **Dokumentation** mit jedem Endpunkt, jedem Parameter und jeder Antwort: `https://your-kasmin.example/docs/api`
  (OpenAPI 3.1 als JSON: `/docs/api.json`; jede Version liefert außerdem `openapi.json` mit).
- Alles, was die Verwaltung kann, gibt es auch hier (siehe den [Vergleich](missing.md#vergleich-verwaltung-rest-und-mcp)
  am Ende). Ein Endpunkt ruft dieselbe Funktion auf wie die Seite. Mails, Einträge im Audit-Protokoll und Regeln sind also dieselben.
- Listen, die lang werden können (`/people`, `/events`, `/invoices`, `/payments`, `/refunds`,
  `/invoice-archive`, `/accounting/bookings`, `/automation-runs`, `/outgoing-mails`, `/public-submissions`, `/consents`), kommen in Seiten:
  `page` und `per_page` (Voreinstellung 50, höchstens 200) in der Anfrage und `meta` mit `total`, `page` und `last_page` in
  der Antwort. Sie sind nach dem Neuesten sortiert, Personen nach Namen.
- **Beträge** sind in der [Währung der Installation](../money/invoices.md#die-rechnungseinstellungen-festlegen), mit höchstens zwei Nachkommastellen, als JSON-Zahl oder als
  Text: `120`, `120.5`, `"120.50"` (Nullen am Ende ändern nichts: `"120.500"` ist 120,50). Mehr
  Nachkommastellen werden mit `422` und der Meldung *„Das Feld … ist ein Betrag mit höchstens zwei Nachkommastellen (ganze
  Cent); 120.005 wird nicht gerundet.“* abgelehnt. Die Regel ist für jedes Feld mit Geld dieselbe (Preise, Ermäßigungen, Gebühren, Raten, Rechnungszeilen,
  Zahlungen, Buchungen, Budgets, Umlageschlüssel, Auslagen, Eingangsrechnungen, Anlagen) und gilt auch
  für MCP.
- Anlegen antwortet mit `201`. Wo es den Eintrag schon gab (eine Person, die schon Mitglied der Gruppe
  in `POST /groups/{id}/members` ist oder schon erziehungsberechtigt ist), lautet die Antwort `200`, und nichts
  ändert sich. Eine Anfrage, die die Verwaltung ablehnen würde, antwortet mit `422` und einer `message`; ein fehlender Scope mit `403`.
- Die API ist nur für die Verwaltung gedacht: Ein Token handelt immer für eine Administratorin oder einen Administrator, und es gibt keine API für
  Erziehungsberechtigte oder andere Personen im Portal.
- IDs von Personen und Veranstaltungen sind ihre öffentlichen IDs (ULIDs), keine Nummern der Datenbank. Alles andere
  (Teilnahmen, Rechnungen, Zahlungen, Gruppen, Einteilungen, Einheiten, Mitgliedsarten, Rollen, Formulare, Mailvorlagen,
  Automatisierungen, Raten …) hat eine Nummer – siehe [IDs und Namen](#ids-und-namen).
- `GET /me` zeigt das verwendete Token: Name, Scopes, Ablauf und die Person, für die es handelt (`person` mit `id` und `name`).

### Datum und Uhrzeit

Kasmin speichert jeden Zeitpunkt in UTC; die API spricht in der Zeitzone der Einstellungen
(*Administration → Globale Einstellungen → Zeitzone*, lesbar als `timezone` über `GET /settings`).

- **Antworten:** Zeitpunkte sind ISO 8601 mit dem **Versatz der Zeitzone** an diesem Tag – derselbe Zeitpunkt wie gespeichert,
  so wie ihn die Verwaltung zeigt: `"starts_at": "2027-07-06T19:00:00+02:00"` (Sommer), `"2027-01-05T19:00:00+01:00"` (Winter).
  Das ist das Format der Versionen davor; nur die Nutzdaten der Webhooks (`occurred_at`) und der Datenauskunft (`exported_at`)
  tragen jetzt auch den Versatz der Zeitzone statt `+00:00`. Programme vergleichen den Zeitpunkt, nicht den Text.
- **Anfragen:** Eine Zeit **mit Versatz** oder `Z` gilt so, wie sie ist (`2027-07-06T17:00:00Z` = `2027-07-06T19:00:00+02:00`);
  eine Zeit **ohne Versatz** (`2027-07-06 19:00`, `2027-07-06T19:00`) ist Ortszeit in der Zeitzone der Einstellungen. So lasen
  sie auch die Versionen davor.
- **Daten** (`birth_date`, `due_on`, `date` einer Buchung …) sind `JJJJ-MM-TT` ohne Zeitzone.
- Sommerzeit: Eine Ortszeit in der Stunde, die im Frühling übersprungen wird, gilt als die Zeit danach (02:30 → 03:30+02:00), eine
  in der Stunde, die es im Herbst doppelt gibt, als die zweite (+01:00). Mit Versatz senden, um eindeutig zu sein.

```
 timezone Europe/Vienna    Anfrage                         gespeichert (UTC)     Antwort
                           "2027-07-06 19:00"         →    2027-07-06 17:00  →   "2027-07-06T19:00:00+02:00"
                           "2027-07-06T17:00:00Z"     →    2027-07-06 17:00  →   "2027-07-06T19:00:00+02:00"
 timezone auf Europe/London geändert                       2027-07-06 17:00  →   "2027-07-06T18:00:00+01:00"
```

### IDs und Namen

Mitgliedsarten, Rollen, Formulare, Mailvorlagen, Automatisierungen und die Raten eines Ratenplans haben einen **Namen**,
der pro Art eindeutig ist (Raten: pro Veranstaltung), und werden über ihre **Datenbank-ID** angesprochen. Jede Liste liefert
`id` und `name` (Raten: `id` und `label`).

- Wo ein solcher Eintrag angesprochen wird – im Pfad (`/membership-types/{type}`, `/forms/{form}`,
  `/mail-templates/{template}`, `/automations/{automation}`) oder in einem Feld (`type` einer Mitgliedschaft, `role`,
  `template` einer Aussendung, `registration_form`, `membership_type`, die Mailvorlagen, das Formular
  einer Automatisierung) –, senden Sie die **ID** oder den **genauen Namen**. Groß- und Kleinschreibung sowie Leerzeichen am
  Anfang und Ende spielen keine Rolle. Eine Zahl gilt als ID; nur wenn kein Eintrag diese ID hat, als Name (für einen Namen
  wie `2027` besser die ID verwenden).
- Einen Namen, den mehrere Einträge haben, lehnt die API mit `422` und dem Hinweis ab, dass der Name nicht eindeutig ist;
  verwenden Sie dann die ID. Nichts gefunden: `404` im Pfad, `422` in einem Feld.
- Die internen Schlüssel dieser Einträge sind kein Verweis und stehen in keiner Antwort – außer in den Dateien von
  Formulardefinitionen (siehe unten), die von einer Installation zur anderen gehen, wo die IDs andere sind.
- Einen Eintrag mit einem Namen anzulegen oder umzubenennen, der schon vergeben ist, lehnt die API ab (`422`), wie die Verwaltung.
- Felder eines Formulars behalten ihren Schlüssel: Die Antworten einer Person (`values`) und die Platzhalter von Mailvorlagen
  beziehen sich darauf. Er entsteht aus der Bezeichnung, wenn das Feld hinzugefügt wird, und ändert sich nicht, wenn die
  Bezeichnung geändert wird. `GET /forms` führt die Felder mit `id`, `key` und `label` an; `values` kann ein Feld über seinen
  Schlüssel oder seine ID nennen.

```
curl -H "Authorization: Bearer kas_…" https://your-kasmin.example/api/v1/events
```

**Gefährliche Aktionen brauchen einen Menschen** (X05): Wird eine Automatisierung über die API gestartet (Rechnungsläufe, Aussendungen …), entsteht eine
Freigabe-Anfrage, außer das Token hat `approvals:decide`.

### Personen

Scopes `people:read` / `people:write`.

- `GET|POST /people`, `GET|PATCH /people/{id}` – suchen (`search`, `group`, `updated_since`), lesen, anlegen (die
  Felder einer Importzeile, festgehalten als Import, der zurückgerollt werden kann) und Name, Geburtsdatum, Geschlecht
  und Adresse ändern (`street`, `postal_code`, `city`, `country`: ein gültiger ISO-3166-1-Code, z. B. `AT`, sonst `422`). `GET /people/{id}` zeigt
  `address` und `legal_guardian` (ID und Name der erziehungsberechtigten Person, die auch zahlt; `null` ohne).
  `POST /people` nimmt auch das Land (`country`) und Stammdatenfelder als `fields` – ein Objekt aus Feld-ID
  oder genauem Namen => Wert, geprüft wie bei `PATCH /people/{id}/fields` (Scope des Bereichs des Felds; ist eines falsch, wird
  nichts angelegt). Beispiel: `{"first_name": "Kim", "last_name": "Ash", "country": "AT", "fields": {"Erste Hilfe bis":
  "2027-03-01"}}`. Ein `membership_type` legt die Mitgliedschaft wie ein Import an, **ohne Beitrittsgebühr** (wie für Mitglieder,
  die schon früher beigetreten sind); für ein neues Mitglied, das die Gebühr schuldet, zuerst die Person anlegen und dann die
  Mitgliedschaft mit `POST /people/{id}/memberships`.
- Kontaktdaten: Jede Person hat **eine E-Mail-Adresse und eine Mobilnummer** – `email`, `mobile` in `POST /people`
  und `PATCH /people/{id}` (`null` entfernt sie), angezeigt von `GET /people/{id}` mit `email_confirmed` und den Notizen
  `notes` (auch `PATCH`). Die Adresse ist die Anmeldung genau dieser Person ([Anmelden](../administration/login.md#wer-darf-sich-anmelden)): Die
  Adresse einer anderen Person antwortet mit `422`; eine **bestätigte** Adresse ändert die Person im Portal (hier `422`;
  Administrator:innen ersetzen sie in der Verwaltung, solange die Anmeldung gesperrt ist); ein Token gibt einer Person mit einer
  Rolle für die Verwaltung (auch einer, die erst später beginnt) nie eine neue Adresse (`403`).
  Details: [Kontaktdaten und Land](../people/people.md).
- Anmeldung einer Person ([Anmelden](../administration/login.md#wer-darf-sich-anmelden)): `GET /people/{id}/login` (`people:read`) – `may_log_in`,
  `refusal` (`locked`, `no_address` oder `too_young`; eine anonymisierte Person antwortet mit `404`), `addresses` (`address`, `confirmed`), `last_login_at`,
  `locked` (`at`, `reason`, `by` oder `null`; die Begründung nicht für ein Token für KI-Assistenten) und `minimum_age`.
  Die Notfall-Sperre braucht den eigenen Scope `logins:write`: `POST /people/{id}/login/lock` (`reason`, Pflicht,
  höchstens 500 Zeichen) beendet sofort alle Sitzungen, Links in Mails, Anmeldecodes und API-Tokens der Person;
  `POST /people/{id}/login/unlock` (freiwillig `note`) hebt sie auf. Die eigene Anmeldung und die letzte Administration, die sich
  anmelden kann, werden abgelehnt (`403`), eine zweite Sperre oder ein Aufheben ohne Sperre antwortet mit `422`. Alle vier
  antworten mit der Anmeldung, wie `GET /people/{id}/login` sie zeigt.
- Die erziehungsberechtigte Person (genau eine je Kind, die anmeldet, zahlt und das Kind im Portal sieht – siehe
  [Kinder und ihre erziehungsberechtigte Person](../people/families.md)): `GET /people/{id}/guardians` – `data` ist die erziehungsberechtigte
  Person (`id`, `name`, `since`: der Tag, ab dem sie nach einem Wechsel gilt, sonst `null`) oder `null`. `POST /people/{id}/guardians`
  (`guardian` = ID der Person) legt sie für eine Person ohne erziehungsberechtigte Person fest (`201`; `200`, wenn sie es schon ist).
  `PUT /people/{id}/guardian` (`guardian` = ID der neuen erziehungsberechtigten Person) **wechselt** sie – das macht nur die
  Verwaltung: Die bisherige Erziehungsberechtigung endet gestern, die neue gilt ab heute, die nächsten Rechnungen des Kindes gehen an
  die neue Person, ausgestellte Rechnungen bleiben; im Audit-Protokoll als *guardian.changed*. `DELETE /people/{id}/guardians/{guardian
  id}` beendet die Erziehungsberechtigung heute. `POST` und `PUT` antworten mit `422` und der Meldung, wo die Verwaltung ablehnt:
  eine zweite erziehungsberechtigte Person (`POST`, solange die Person eine hat), eine Person ab 18, die Person selbst oder ihr eigenes Kind – und immer, solange *Kinder und Erziehungsberechtigte verwenden* aus
  ist.
- Notfallkontakte – Gesundheitsdaten wie die Liste *Notfallkontakte* einer Veranstaltung, sie brauchen also auch `health:read` /
  `health:write`: `GET /people/{id}/emergency-contacts` – `all` wie auf dem Sicherheitsblatt (zuerst die erziehungsberechtigte
  Person, dann die weiteren Kontakte der Person und ihrer erziehungsberechtigten Person) und `own`, die weiteren Kontakte, die die
  Person eingetragen hat. `PUT /people/{id}/emergency-contacts` mit `contacts` (jeder mit `name` und `phone`, wahlweise `relation`,
  `email` und `note`; `[]` entfernt sie) ersetzt die eigenen; sie gelten für die Person und für ihre Kinder. Die andere
  erziehungsberechtigte Person eines Kindes wird hier beim Kind eingetragen. Mehr als 10, ein Kontakt ohne `name` oder `phone` oder
  eine `email`, die keine E-Mail-Adresse ist, ergibt `422`.
- Mitgliedschaften einer Person: `GET|POST /people/{id}/memberships` (`type` = ID oder Name einer Mitgliedsart, `starts_on`,
  `ends_on`, `joining_fee`, `joining_fee_installments`; die Antwort hat `status` `running`, `future` oder `ended`),
  `PATCH /people/{id}/memberships/{number}` mit `ends_on` beendet eine Mitgliedschaft (`null` lässt sie wieder laufen),
  `starts_on` korrigiert den ersten Tag (`ends_on` frühestens der Tag vor `starts_on` – die Mitgliedschaft kam nie zustande),
`DELETE /people/{id}/memberships/{number}` löscht eine irrtümlich eingetragene. Eine Person hat
  an jedem Tag höchstens eine Mitgliedschaft: `POST` mit einer Mitgliedschaft einer anderen Art, die an `starts_on` läuft, beendet
  diese am Tag davor (Wechsel der Art, in der Antwort gelistet); dieselbe Art noch einmal, eine Mitgliedschaft, die an oder nach
  `starts_on` beginnt, oder ein `PATCH`, der eine andere Mitgliedschaft überschneiden würde, antwortet 422 (Feld `type`). `POST /memberships/end` (`people`, `ends_on`, optional `type`)
  beendet die Mitgliedschaften mehrerer Personen zu einem Tag. Siehe [Mitgliedschaften](../people/memberships.md).
- Mitgliedsarten: `GET|POST /membership-types`, `PATCH /membership-types/{type}` (`{type}` = ID oder Name; `name`,
  eindeutig, `pays_fee` – das Kästchen *Mitgliedsbeitrag* –,
  `fee`, `revenue_account` und `cost_center`: worauf der Beitrag in der Buchhaltung gebucht wird, die ID oder der genaue Name.
  `revenue_account` ist **Pflicht**: Eine ohne es angelegte Art bekommt *Mitgliedsbeiträge*, `null` oder ein
  leerer Wert antwortet 422; `null` leert `cost_center`; `joining_fee`, `joining_fee_installments`, `first_year` =
  `full`, `cutoff`, `monthly` oder `none`, `first_year_from` = `MM-TT`, `first_year_percent`; `fee_interval` =
  `month`, `quarter`, `half_year` oder `year`, `fee_run` = `manual` (nur `year`), `start` oder `before` mit `fee_run_days` (1–365),
  `fee_due_days` und `joining_fee_due_days` (0–365, `null` = Einstellung der Rechnungen); ein kürzeres Intervall ohne `fee_run`
  wird am 1. des Zeitraums verrechnet, `manual` dazu antwortet 422; `nonpayment_end_days` = Tage nach der letzten Mahnung,
  bis ein offener Beitrag die Mitgliedschaft beendet, 1–365, `null` oder `0` = aus; `first_period` = `months` oder
  `full` – Eintritt mitten in einem kürzeren Zeitraum –, `fee_approval` – die Rechnungen, die Kasmin selbst erstellt, warten auf die
  Freigebenden). Siehe
  [Mitgliedschaften](../people/memberships.md#das-beitragsintervall) und [Beenden bei Nichtzahlung](../people/memberships.md#beenden-bei-nichtzahlung).
- Newsletter einer Person: `GET|PUT /people/{id}/newsletter` (`subscribed`), siehe [Newsletter](../communication/newsletter.md).
- Stammdatenfelder ([Stammdatenfelder](../people/person-fields.md)): `GET /person-fields` führt die Felder mit ihren
  Einstellungen an, mit den Scopes, die ihre Werte brauchen, und dem Platzhalter für Mails; `POST /person-fields`,
  `PATCH /person-fields/{field}` und `DELETE /person-fields/{field}` (`{field}` = ID oder Name; ein Feld mit Werten zu
  löschen braucht `"confirm": true`) brauchen `settings:write`. Die Werte einer Person: `GET /people/{id}/fields` (auch
  Teil von `GET /people/{id}` als `fields`) und `PATCH /people/{id}/fields` mit `{"values": {"Mitgliedsnummer": "M-0042",
  "Dienste": ["Küche"], "Ausweis gültig bis": "2029-05-31"}}` – alle werden zuerst geprüft, nichts wird gespeichert,
  wenn einer falsch ist; `null` leert ein Feld, das kein Pflichtfeld ist. Eine Auswahl nennen Sie mit der ID oder der Bezeichnung der
  Möglichkeit ([Auswahl: Möglichkeiten](#auswahl-möglichkeiten)). `view_area` eines Felds ist `people`
  (Standard), `health` oder `finance`: Es regelt, wer das Feld sieht und bearbeitet. Ein Feld, dessen Bereich nicht `people` ist,
  braucht zusätzlich dessen Scope (`health:read` / `health:write`, `finance:read` / `finance:write`); `edit_area` gibt es nicht
  mehr, ein abweichender Wert wird mit `422` abgelehnt.
  `POST /person-fields/{field}/numbers` (`people:write`) vergibt die nächsten automatischen Nummern an `people` (IDs)
  oder an alle ohne Nummer; bei einem Datum, das sich mit der Mitgliedschaft einträgt, füllt es die leeren. `GET /people` filtert mit `field` (ID oder Name) und `field_value` (bei einer Auswahl die
  Bezeichnung oder ID einer Möglichkeit, auch einer nicht mehr angebotenen), oder `field_from` /
  `field_to` für Zahlen und Datumswerte, z. B. `?field=Erste Hilfe bis&field_to=2027-06-30`;
  mit `age_from`, `age_to` und `age_on` (Voreinstellung heute); und mit `events_min`, `events_max`, `events_series` (ID) und
  `events_kind` (`participant`, `team`) nach der Zahl vergangener Veranstaltungen – die Antwort hat dann `past_events`; und mit `newsletter` (`subscribed`, `not`, oder `only` für Personen, die
  [nur den Newsletter bekommen](../communication/newsletter.md#personen-die-nur-den-newsletter-bekommen)). `portal` (`hidden` – die
  Voreinstellung –, `visible`, `editable`) sagt, ob die Person das Feld im Portal sieht und ändert; eine automatische
  Nummer ist nie `editable` (sie wird `visible`). `auto_assign` einer automatischen Nummer ist `new`, `year_membership`
  (Voreinstellung; mit der ersten Mitgliedschaft, die nicht für die Dauer einer Veranstaltung gilt), `any_membership` oder
  `manual`; keine andere Feldart trägt sich selbst ein.
  `section` (ID oder Name)
  stellt ein Feld unter eine Überschrift; die Feldgruppen: `GET /person-field-sections` (`people:read`),
  `POST /person-field-sections`, `PATCH|DELETE /person-field-sections/{section}` (`settings:write`; `name`, `sort`). Die festen
  Felder: `GET /person-core-fields` (`people:read`), `PATCH /person-core-fields/{key}` (`settings:write`; `name`, `sort`,
  `section`, `shown_in_admin`, `portal` visible/hidden, `required`; [Regeln](../people/person-fields.md#die-regeln));
  `PATCH /people/{id}` lehnt ab, ein Pflichtfeld zu leeren (`422`).
- Doppelte Einträge: `GET /duplicates` führt die Paare an, die wahrscheinlich dieselbe Person sind, mit dem Grund.
  `POST /duplicates/merge` (`keep`, `duplicate` und `fields` wie `{"birth_date": "duplicate"}` für die Werte,
  die vom doppelten Eintrag kommen sollen) verschiebt alles zur Person, die bleibt, und löscht den doppelten Eintrag – das
  kann nicht rückgängig gemacht werden. Es wird abgelehnt, wenn das Zusammenführen jemandem mehr Rechte gäbe oder beide eine verrechnete
  Anmeldung zur selben Veranstaltung haben. Die Person, die bleibt, übernimmt die IBAN für Auszahlungen des doppelten Eintrags,
  wenn sie keine hat: Ein Token für KI-Assistenten braucht für ein solches Zusammenführen `approvals:decide`.
  `POST /duplicates/dismiss` (`first`, `second`) markiert zwei Personen als verschieden.
- Formulare: `GET /forms`, `GET /people/{id}/forms`, `GET|PATCH /people/{id}/forms/{form}` (`{form}` = ID oder Name).
  Vertrauliche Werte brauchen `health:read` / `health:write`. `GET|PUT /forms/{form}/definition` liest und ersetzt die
  Definition eines Formulars (`settings:write` zum Ersetzen); `PUT` mit einem Namen, den kein Formular hat, legt ein neues
  Formular an. Die Definition enthält die internen Schlüssel des Formulars und seiner Felder und die IDs der
  [Möglichkeiten](#auswahl-möglichkeiten). Mit `?ids=0` ist sie dieselbe Datei wie *Exportieren* in der Verwaltung: ohne IDs, damit sie in
  eine andere Installation passt. Ein Feld ohne `key` ist ein neues Feld. Die neun Typen eines Felds: `text` (mit `options.multiline`
  mehrzeilig), `choice` (mit `options.multiple` mehrere), `number`, `date`, `year_since_birth`, `phone`, `email`,
  `consent`, `person_field`. Ein anderer Typ wird mit `422` abgelehnt.
  Ein Personenformular hat `applies_to` (`all`, `children` – Personen mit einer laufenden Erziehungsberechtigung –,
  `adults`, `groups` – mit `groups`, den Namen der Gruppen, die es in der Installation geben muss); eine Frage einer Veranstaltung kann vom Typ `person_field` sein, mit `options.person_field` = dem internen
  Schlüssel eines Stammdatenfelds (`GET /person-fields`): Speichern braucht das Recht, dieses Feld zu ändern, und
  automatische Nummern lassen sich nicht abfragen.

Beispiel: `POST /people/{id}/memberships` mit `{"type": "Ordentliches Mitglied (Team, Vorstand)", "starts_on": "2027-01-01"}`
(oder der `id` aus `GET /membership-types`).

#### Auswahl: Möglichkeiten

Für Formulare und Stammdatenfelder gilt dasselbe. Gespeichert ist die **ID** der gewählten Möglichkeit, gezeigt werden ID und Bezeichnung.

| | Lesen | Schreiben |
|---|---|---|
| eine Auswahl | `{"option": 12, "label": "Vegan"}` | `12`, `"Vegan"` oder `{"option": 12}` |
| mit Text | `{"option": 15, "label": "Ja, und zwar:", "text": "Nüsse"}` | `{"option": 15, "text": "Nüsse"}` oder `{"option": "Ja, und zwar:", "text": "Nüsse"}` |
| mehrere (`multiple`) | Liste davon | Liste davon |
| Jahr seit Geburt | `{"year": 2019}` oder eine Möglichkeit | `2019`, `"2019"`, `{"year": 2019}` oder eine Möglichkeit (eine Zahl ist hier immer ein Jahr) |
| keine Antwort | fehlt in `values` | `null` |

- Eine **Zahl** ist die ID, ein **Text** die genaue Bezeichnung (Groß- und Kleinschreibung zählen nicht). Nur wenn keine Möglichkeit so heißt, gilt
  ein Text aus Ziffern als ID: Bei Schuhgrößen senden Sie darum besser `"42"` als `42`.
- Was gelesen wurde, darf unverändert zurückgeschickt werden; `label` wird dabei nicht beachtet.
- Eine **nicht mehr angebotene** Möglichkeit (`"active": false`) nimmt die API nur von der Person an, die sie schon hat. Sonst `422`.
- Meldungen nennen die Frage und ihre Möglichkeiten, nie den gesendeten Wert.

Die Liste der Möglichkeiten eines Felds steht in `choices` (`GET /forms`, `GET /forms/{form}/definition`, `GET /person-fields`). Beim Ändern
schicken Sie immer die **ganze Liste in ihrer Reihenfolge**, jede als Text oder als Objekt:

```json
{"choices": [
   {"id": 31, "label": "Keine", "means_none": true},
   {"id": 32, "label": "Ja, nämlich:", "with_text": true},
   "Weiß nicht"]}
```

| Eintrag | Was passiert |
|---|---|
| mit `id` | diese Möglichkeit; eine andere Bezeichnung benennt sie um und ändert keine Antwort |
| ohne `id` | die Möglichkeit mit dieser Bezeichnung, auch eine nicht mehr angebotene – sonst eine neue |
| fehlt in der Liste | wird gelöscht; gibt es schon Antworten, wird sie nur nicht mehr angeboten |
| `id` eines anderen Felds | `422` – nie wird eine Möglichkeit genommen, die zufällig diese ID hat |

Fehlt `choices` ganz, bleiben die Möglichkeiten, wie sie sind.

### Rollen

Lesen mit `people:read`, Ändern mit dem eigenen Scope `roles:write`.

- `GET /roles` – alle Rollen; `admin` sagt, ob die Rolle Zugang zur Verwaltung hat, `own_events_only`, ob sie nur für die eigenen
  Veranstaltungen gilt, `create_own_events`, ob sie eigene Veranstaltungen anlegen darf (V14).
- `GET /people/{id}/roles` – die Rollen einer Person mit ihrem Zeitraum.
- `POST /people/{id}/roles` (`role` = ID oder Name, `event` nur bei Rollen, die für die eigenen Veranstaltungen gelten, `starts_on`,
  `ends_on`) und `DELETE /people/{id}/roles/{number}`.
- **Ein Token kann die Rolle `administrator` nie geben oder nehmen** (403). In der Verwaltung dürfen nur Administratorinnen und Administratoren
  Rollen ändern; ein Token ist kein Mensch, deshalb bleibt diese Rolle dort bei einem Menschen. Die letzte Administration
  kann nirgends entfernt werden.
- Eine Person, die eine Rolle mit Zugang zur Verwaltung bekommt, meldet sich mit ihrer E-Mail-Adresse an (jede Adresse ist
eine Anmelde-Adresse). Geben Sie `roles:write` nur Tokens, über die ein Mensch bestimmt.

### Veranstaltungen und Teilnehmende

Scopes `events:read` / `events:write`.

- `GET|POST /events`, `GET|PATCH /events/{id}` mit den Feldern des Veranstaltungsformulars: Grunddaten (Titel, Termine,
  Status – auch `cancelled` –, `series_id`, `organiser` = die ID einer Person oder `null`, Anmeldezeitraum, Ort, Kontakt,
  `bus_seats`, `membership_fee`) und `roles` (`id`, `name`, `kind`, `capacity`, `reserve_places`,
  `waitlist_first`, `min_age`, `max_age`, `price`, `member_discount`, `member_discount_percent`, `event_membership_type`, `registration_form` = ID
  oder Name eines Formulars mit Fragen einer Veranstaltung …; siehe [Teilnehmerrollen](../events/events.md#rollen-festlegen)).
  Überall sonst ist eine Rolle ihre ID oder ihr genauer Name in der Veranstaltung. Der Mitgliedsrabatt ist ein Betrag oder
  ein Prozentsatz: Der gesendete ersetzt den anderen (z. B. `member_discount: 5` an eine Rolle mit 10 % ergibt 5,00 und 0 %),
  `null` leert ihn.
  Ein Bus ist gebucht, sobald `bus_seats` gesetzt ist (`null`: keiner). Die Antwort hat dann `bus` mit `seats`, `riders`, `free`,
  `over` und `not_on_bus`. Ohne `registration_closes_at` schließt die Anmeldung mit dem Beginn und wandert mit; ein Ende nach dem
  Beginn wird gespeichert, und die Antwort hat einen Text in `warnings` (sonst eine leere Liste). Das Bild wird in der Verwaltung gesetzt.
- Preise und Ratenplan, in denselben Anfragen: `sibling_mode` (`none`, `staggered`, `all`), `sibling_amount`, `sibling_cap_position`, `sibling_min_children`,
  `cancellation_fee`, `cancellation_text`, `prices` (Preise nach
  Alter oder Datum: `role`, `min_age`, `max_age`, `from_date`, `until_date`, `price` – die Liste ersetzt die
  gespeicherte) und `installments` (`id`, `label` = der Name, eindeutig innerhalb der Veranstaltung, `kind` = `fixed`, `rest`
  oder `member`, `amount`, `due_date`, `due_days`, `membership_type` = ID oder Name, `refundable`, `refund_until_days`,
  `confirms_place`, `discounts_apply` (an, wenn nichts angegeben ist), `revenue_account`). Raten werden wie Rollen geführt: Ein Eintrag mit
  der `id` einer Rate ändert sie, ein Eintrag ohne `id` ändert die Rate mit demselben Namen oder legt eine neue an, und die Raten,
  die nicht angeführt sind, werden entfernt. Wie im Veranstaltungsformular können Preise geändert werden, während es Rechnungen gibt:
  Ausgestellte Rechnungen bleiben, wie sie sind. Eine Rate, zu der es schon Rechnungen gibt, kann nicht
  entfernt werden (422). `currency` ist die [Währung](../money/invoices.md#die-rechnungseinstellungen-festlegen) der Installation; eine Veranstaltung hat keine eigene.
- Buchhaltung: `revenue_account` einer Rate sagt, auf welches Ertragskonto ihre Rechnungen gebucht werden (siehe
  [Rechnungen – Buchungen](../money/invoices.md)); eine Rate hat keine eigene Kostenstelle. Senden Sie die ID oder den genauen Namen;
  `null` leert das Feld. Die Antwort hat den Namen und die ID (`revenue_account_id`). Ein unbekannter Name wird abgelehnt (422). Die Veranstaltung selbst
  bucht auf die Kostenstelle ihrer **Reihe**: `cost_center` einer Veranstaltung steht nur in der Antwort (Senden wird
  abgelehnt, 422).
- Dokumente: `GET /events/{id}/documents`; `POST /events/{id}/documents` als `multipart/form-data` mit `title`,
  `visibility` (`participants` oder `public`) und `file` (PDF, JPEG oder PNG, höchstens 10 MB, wie im Formular);
  `GET /event-documents/{number}/download` (`events:read`); `DELETE /event-documents/{number}`.
- Veranstaltungsvorlagen: `GET /event-templates`; `POST /event-templates` mit `event` und `title` speichert eine Veranstaltung als
  Vorlage (oder senden Sie die Felder einer Veranstaltung, um eine Vorlage neu anzulegen); `PATCH /event-templates/{id}`,
  `DELETE /event-templates/{id}`. `POST /events` mit `template` (oder `copy_of` = eine Veranstaltung), `title` und
  `starts_at` legt eine Veranstaltung als Kopie an, mit allem, was eingestellt ist, und allen Terminen verschoben, wie es
  *Aus Vorlage* und *Kopieren* tun; Rechnungen und Buchungen werden nicht kopiert, Personen nur mit `take_over`
  ([unten](#teilnehmende-übernehmen)).
- Veranstaltungsreihen: `GET|POST /event-series` (`name`, `cost_center` = ID oder genauer Name der Kostenstelle, auf die
  ihre Veranstaltungen gebucht werden), `PATCH /event-series/{number}`. Solange Buchhaltung und Kostenstellen verwendet werden,
  legt `POST` ohne `cost_center` eine Kostenstelle mit dem Namen der Reihe an (oder nimmt die mit diesem Namen); `null` wird
  abgelehnt. Eine andere Kostenstelle per `PATCH` gilt ab
  jetzt; Gebuchtes bleibt ([Buchhaltung](../accounting/chart-of-accounts.md#eine-neue-kostenstelle-gilt-ab-jetzt)). `DELETE /event-series/{number}` löscht, mit `into` = die ID einer anderen
  Reihe, in die ihre Veranstaltungen kommen (ohne: keine Reihe, sie buchen auf die Standard-Kostenstelle); die Antwort nennt
  `events`. MCP `delete_event_series`.
- `POST /events/{id}/cancel` sagt eine Veranstaltung ab: Kasmin hält ihre abgegrenzten Anzahlungen an;
  `deposits_into_result` = `"all"` oder eine Liste von `{real_account, cost_center}` (IDs oder Objekte einer Zeile aus
  `GET /accounting/deferrals`, die unverändert geschickt werden kann) bucht diese sofort ins Ergebnis, mit `reason` und `date` (braucht zusätzlich `finance:write` und `approvals:decide`, sonst 403); ein
  Schritt – lässt sich eine Anzahlung nicht buchen, bleibt die Veranstaltung, wie sie war.
  `confirm: true` ist Pflicht (sonst 422, die Meldung nennt die Folgen), die Angemeldeten bekommen die Nachricht
  *Absage der Veranstaltung*, außer `notify` ist `false`, und `dry_run: true` antwortet mit `registrations`, `mails`, `letters`
  und `open_invoices`, ohne etwas zu ändern. Die Antwort enthält `event`, `deposits_held`, `booking`, `mails_queued` und
  `letters_queued`. `cancel_registrations: true` storniert auch die Anmeldungen, die noch in der Veranstaltung sind,
  und die offenen Rechnungen mit einer Gutschrift (mit offenen Rechnungen zusätzlich `finance:write`, sonst 403); die Antwort nennt
  `registrations_cancelled` und `invoices_cancelled`. MCP `cancel_event`. Siehe [Kalender → Eine Veranstaltung absagen](../events/events.md#eine-veranstaltung-absagen).
- `POST /events/{id}/reinstate`: Eine abgesagte Veranstaltung **findet doch statt** – die Aktion *Findet doch
  statt* der Verwaltung. `status` = der Status, den sie bekommt (`draft`, `announced`, `open`, `closed`, `running`, `finished`,
  `archived`; Standard `announced`; `cancelled` oder ein unbekannter Status: 422). Ihre Anzahlungen werden nicht mehr
  festgehalten, die Erinnerungen ihrer offenen Rechnungen und die Warteliste laufen weiter; mit der Veranstaltung stornierte
  Anmeldungen und Rechnungen bleiben storniert, und es geht **keine Mail** hinaus. Die Antwort ist die Veranstaltung; das
  Protokoll hält *event.reinstated* fest. 422, wenn die Veranstaltung nicht abgesagt ist.
  `PATCH /events/{id}` lehnt einen anderen Status für eine abgesagte Veranstaltung ab (422). MCP `reinstate_event`.
- `GET /events/{id}/participations` (`status`, `role`), `POST /events/{id}/registrations` (`person`, `role`).
- `PATCH /participations/{number}` ändert `status` (`registered`, `confirmed`, `attended`, `no_show` – nur von einem dieser aus, sonst `422` – oder `cancelled`) oder `bus` (`true` oder `false`: hat einen Platz im Bus; `422` ohne gebuchten Bus) oder trägt eine später gegebene Zustimmung zur Mitgliedschaft für die Dauer ein (`membership_consent: true`, RL8; 422 ohne solche Mitgliedschaft oder mit Zustimmung). Mit `status` `cancelled` wird ein
  optionaler `reason` gespeichert; die Familie wird informiert, der Platz geht an die Warteliste, und Rechnungsentwürfe werden
  neu berechnet. Eine Teilnahme mit dem Status Storniert, Abgesagt, Teilgenommen oder Nicht erschienen kann nicht storniert werden.
  Auf der Warteliste: `priority` `true` mit `priority_reason` reiht die Person nach vorne (`skip_reason` gibt es nicht mehr, es wird mit `422` abgelehnt). Die Antwort hat `priority`; die Gründe zeigt nur die Verwaltung. Ermäßigter Platz: `price` mit
  `price_reason` setzt den Preis dieses Platzes von Hand (0 = gratis, `null` = wieder der normale Preis) und braucht zusätzlich
  `finance:write`. Rechnungsentwürfe werden neu berechnet, ausgestellte bleiben. Die Antwort nennt ihn in `reduced_price` (mit
  `finance:read`). MCP: `set_reduced_place`.
- `POST /events/{id}/registrations` nimmt auch `membership_consent` (eine anderswo gegebene Zustimmung zur Mitgliedschaft für die
  Dauer, siehe [Mitgliedschaft für die Dauer einer Veranstaltung](../people/memberships.md)).
- Plätze anbieten ([Einzelheiten](../events/registration.md#plätze-anbieten)): `POST /events/{id}/offers` mit `people` (IDs, höchstens 200), `role`,
  `until` (Datum) und `reason` (Pflicht, nur für das Team). Jede Person bekommt ein eigenes Angebot und eine eigene Mail. Die Antwort
  hat `offers` (wie viele es wurden), `free` und `waiting` (davor) und für jede Person in `people` das `result` `offered` (mit `mail`
  und `participation`) oder `skipped` mit dem `reason`: `already`, `offered`, `declined`, `age`, `anonymised`, `no_place`. `dry_run:
  true` ändert nichts und zeigt dasselbe (`would_offer`). Mehr Angebote als freie Plätze: `422`, außer `more_than_free` ist `true`.
- Reserveplätze: `POST /participations/{number}/reserve-place` (`reason` ist Pflicht) gibt einen freien Reserveplatz an
  jemanden auf der Warteliste; `POST /events/{id}/reserve-places/release` (`role`, `count`, `reason`) gibt Reserveplätze,
  die nicht gebraucht werden, für die Warteliste frei.
- `GET /events/{id}/schedule` – die Termine der Veranstaltung, die davor und danach geplanten Automatisierungen und ihre Läufe.

Beispiel: `POST /events/{id}/offers` mit `{"people": ["01JA…", "01JB…"], "role": "Nachwuchs-Betreuung", "until": "2027-01-15",
"reason": "Vorstand 12.12."}` → `201 {"data": {"offers": 1, "free": 4, "waiting": 0, "people": [{"person": "01JA…", "name": "Kim
Esche", "result": "offered", "reason": null, "mail": true, …}, {"person": "01JB…", "name": "Lou Esche", "result": "skipped",
"reason": "age"}]}}`.

- Veranstaltende Person (V14): `GET /events?organiser={person}` und `?series={number}` filtern die Liste; die Antwort hat
  `organiser` (`id`, `name`) und `recurrence` (`id`, `day`). Ein Token handelt für eine Administratorin oder einen
  Administrator und darf jede Person eintragen; die Regeln des Rechts *Darf eigene Veranstaltungen anlegen* werden beim Speichern
  geprüft ([Einzelheiten](../events/calendar.md#die-veranstaltende-person-eintragen)).
- Wiederkehrende Termine (V14, [Einzelheiten](../events/calendar.md#eine-veranstaltung-wiederholen)): `GET|POST /recurrences` (`event`, `frequency`,
  `interval`, `weekdays`, `monthly_by`, `month_day`, `week_of_month`, `weekday`, `until` oder `count`, `dry_run`),
  `GET|PATCH|DELETE /recurrences/{number}` (`PATCH`: `from` und die Regel – antwortet `added`, `removed`, `kept`; `DELETE`: wieder
  einzelne Veranstaltungen), `POST /recurrences/{number}/apply` (`event`, `scope` = `following` oder `all`, `fields`,
  `configuration`, `dry_run`).
- Kalender (V14, [Einzelheiten](../events/calendar.md#kalender-abonnieren)): `GET /calendar` – die Adressen des öffentlichen Feeds und der
  Terminliste, für alle und je Reihe.

### Teilnehmende übernehmen

`POST /events` mit `copy_of` nimmt auf Wunsch die Teilnehmenden mit, nach denselben Regeln wie der zweite Schritt von *Kopieren*
([Vorlagen und Kopien](../events/templates.md#teilnehmende-übernehmen)):

| Feld | Bedeutung |
|---|---|
| `take_over` | Rollen der kopierten Veranstaltung (ID oder genauer Name): alle darin, deren Alter zum neuen Termin passt |
| `take_over_also` | IDs von Personen aus diesen Rollen, die mitkommen, obwohl sie zu alt oder zu jung sind oder kein Geburtsdatum haben |
| `take_over_not` | IDs von Personen aus diesen Rollen, die nicht mitkommen |
| `send_confirmation` | `true`: Alle bekommen die Bestätigung der Anmeldung (voreingestellt `false`: Niemand erfährt davon) |
| `dry_run` | `true`: nur sagen, was aus allen würde; angelegt wird nichts |

```http
POST /api/v1/events
{"copy_of": "01J…", "title": "Ferienlager 2028", "starts_at": "2028-07-30", "take_over": ["Kind"], "take_over_not": ["01K…"], "dry_run": true}
```

```json
{"data": {"dry_run": true, "take_over": [{"role": "Kind", "places": 40, "people": [
  {"person": "01H…", "name": "Kim Muster", "age": 11, "was": "attended", "registered_at": "2027-01-10T09:00:00+00:00", "result": "place", "reason": null},
  {"person": "01G…", "name": "Robin Muster", "age": 14, "was": "attended", "registered_at": "2027-01-11T09:00:00+00:00", "result": "left_out", "reason": "too_old"}]}]}}
```

`result` ist `place`, `waitlist` oder `left_out`; `reason` sagt, warum jemand nicht mitkommt oder was nicht passt: `too_old`, `too_young`, `no_birth_date`,
`no_guardian` (Kind ohne erziehungsberechtigte Person), `deletion` (Löschung der Daten verlangt), `anonymised`, `not_chosen`. Ohne `dry_run` antwortet die
Anfrage mit der neuen Veranstaltung (201), daneben stehen `take_over` in derselben Form und `mails_queued`. Wer nicht in diesen Rollen ist oder nie
mitkommen kann, wird abgelehnt (422) statt übergangen; ebenso `dry_run` ohne `copy_of` und `take_over`. Zusätzlich zu `events:write` braucht es
`events:read`, weil die Antwort Personen nennt. MCP: dieselben Felder in `create_event`.

### Gruppen, Zimmer und Dienste einer Veranstaltung

Scopes `events:read` / `events:write`.

- `GET /events/{id}/divisions` – die Einteilungen mit ihren Einheiten, den Personen in jeder Einheit, wer noch nicht eingeteilt ist
  (`not_placed`) und was von Hand zu prüfen ist (`warnings`).
- `POST /events/{id}/divisions` mit `kind` (`groups`, `rooms`, `duty`), `name`, `units` (wie viele), `capacity`
  (pro Einheit) und `options` (`roles`, `balance_age`, `balance_gender`, `separate_gender`, `siblings` = `apart`,
  `together` oder `any`; die Voreinstellungen hängen von der Art ab). `DELETE /divisions/{number}` entfernt eine Einteilung.
- `POST /divisions/{number}/propose` teilt alle ein, die noch keine Einheit haben; mit `restart` `true` werden alle neu
  eingeteilt.
- `PUT /divisions/{number}/members/{participation}` mit `unit` (Nummer, oder `null`, um die Person herauszunehmen).
- `POST /divisions/{number}/units` fügt eine Einheit hinzu, `PATCH /units/{number}` ändert `name`, `note` und `capacity`,
  `DELETE /units/{number}` entfernt eine Einheit, in der niemand ist.

### Listen einer Veranstaltung

- `GET /events/{id}/lists` – die Listen, die das Token lesen darf, mit `key`, `title`, `own` und `confidential`: die eingebauten und die
  [eigenen Listen](../events/lists.md#eine-eigene-liste-anlegen) der Organisation mit ihrer ID als Schlüssel.
- `GET /events/{id}/lists/{key}` (`role` optional: die ID oder der genaue Name einer Rolle der Veranstaltung) – `headers` und `rows` wie im Reiter
  *Listen*; eine eigene Liste auch über ihren genauen Namen. `events:read` genügt für `participants`, `attendance`, `figures`, `contacts`, `bus`,
  `not_on_bus`, `groups`, `birthdays`, `answers`, `missing` und `event_members` und für eigene Listen, die nicht vertraulich sind. Eine Liste ohne
  Grundlage in der Veranstaltung wird nicht angeboten und antwortet mit `404` und dem Grund, z. B. die Busliste ohne gebuchten Bus. `marks` nennt die
  Zellen, die sich seit der letzten Veranstaltung geändert haben; `notes` sagt, wie viele noch nicht geantwortet haben und wie viele nicht auf der Liste
  stehen, weil nichts davon sie betrifft; `empty` sagt, warum es keine Zeilen gibt. *Fehlt noch* in einer Zelle heißt, dass es noch keine Antwort gibt,
  nie, dass es nichts zu melden gibt.
- `fields` (IDs oder Namen von Stammdatenfeldern, `fields=Größe,Dienstgrad` oder `fields[]=…`) fügt sie als Spalten von
  `participants` hinzu. Jedes braucht zusätzlich den Scope seines Bereichs (*Personen* → `people:read`, *Gesundheitsdaten* →
  `health:read` …): sonst `403`, `422` für ein unbekanntes Feld oder eine andere Liste.
- `emergency` (Notfallkontakte), `changes` (Änderungen) und vertrauliche eigene Listen, z. B. *Küche*, brauchen zusätzlich `health:read`, und jeder
  Lesezugriff steht im Audit-Protokoll (`list.viewed`), wie in der Verwaltung.
- Die Anwesenheitsliste (`attendance`, V12, [Einzelheiten](../events/lists.md#eine-anwesenheitsliste-zum-unterschreiben-drucken)) nimmt `columns` (die
  Schlüssel stehen in `columns` der Antwort), `groups` und `members` (mit `people:read`, sonst 403) und `blank`; ihre Teile stehen
  in `sections`.
- **Eigene Listen** – woraus sie bestehen: `GET /own-lists` (`events:read`) gibt sie mit ihren Spalten, mit `settings:write` oder `people:read` auch in `columns`
  alles, was als Spalte wählbar ist, mit seinem Schlüssel: `first_name`, `phone`, `role` …, `field:<id>` für ein Stammdatenfeld, `question:<form>:<key>` für eine Frage eines
  Formulars. `POST /own-lists`, `PATCH|DELETE /own-lists/{id}` (`settings:write`): `name`, `columns` (immer die ganze Liste in ihrer Reihenfolge), `kind`
  (`all`, `participant`, `team`), `only_filled`, `confidential`. Mit einer vertraulichen Spalte ist eine Liste in jedem Fall vertraulich
  (`confidential_because` nennt sie): Dann braucht sie `health:read` mit dem Schalter *Gesundheitsdaten* des Tokens, und jeder
  Lesezugriff steht im Protokoll. Antworten eines Formulars mit Gesundheitsdaten kommen nur mit einem Token mit `health:read` auf eine Liste, die nicht
  vertraulich ist. MCP: `list_own_lists`, `create_own_list`, `update_own_list`, `delete_own_list`.
- `GET /events/{id}/lists/{key}/export?format=pdf` (oder `xlsx`, `csv`) – die Liste als Datei, mit denselben Auswahlen (auch
  `role` als ID oder Name); im Protokoll als `list.exported`.
- `GET /events/{id}/folder` (`events:read` und `health:read`) – die Mappe der Veranstaltung als PDF, eine Seite je
  Teilnehmer:in; `?person=<id>` nur die Seite dieser Person. Im Protokoll als `event_folder.exported`. Sofort nur
  bis 30 Teilnehmende (ein Block); bei mehr `422` mit `"error": "too_large"`, `"participants"` und `"limit": 30` – so ein Ferienlager
  entsteht im Hintergrund (unten). Die Seite einer Person kommt immer sofort.
- **Mappe der Veranstaltung im Hintergrund** (`events:read` und `health:read`, [wie es funktioniert](../events/lists.md#die-mappe-der-veranstaltung-erstellen)):
  - `POST /events/{id}/folder/jobs` – startet die Mappe der ganzen Veranstaltung (jeder Größe) oder gibt die, die
    für die Veranstaltung gerade entsteht. Arbeitet innerhalb der Zeitgrenze der Anfrage: `201`, wenn die Datei fertig ist,
    sonst `202` mit `"status": "running"`; `422`, wenn niemand teilnimmt.
  - `GET /event-folder/jobs/{number}` – wie weit sie ist: `status` (`running`, `done`, `failed`, `expired`), `block` von
    `blocks`, `people` (Teilnehmende beim Start), `children` (erstellte Seiten), `without_sheet`, `pages`, `size`, `error`,
    `expires_at`, `file_available`. Nur Zahlen – keine Namen, keine Gesundheitsdaten.
  - `POST /event-folder/jobs/{number}/continue` – macht die nächsten Blöcke innerhalb der Zeitgrenze der Anfrage (`202`, solange
    sie noch entsteht, `200`, wenn fertig); der Cronjob macht auch von selbst weiter. Jeder Block nutzt die Rechte des Tokens
    oder der Person, die sie gestartet hat.
  - `GET /event-folder/jobs/{number}/download` – die Datei (`409`, solange sie entsteht oder wenn sie gescheitert ist, `410`,
    wenn sie gelöscht wurde – 24 Stunden nach dem Fertigstellen). Jeder Download steht als `event_folder.exported` im
    Protokoll.
  - Beispiel: `POST /events/ev_7Kq2/folder/jobs` → `202 {"data": {"id": 17, "kind": "event_folder", "status": "running",
    "block": 7, "blocks": 10, "people": 300, "children": 180, …}}`; `POST /event-folder/jobs/17/continue` → `200 {"data":
    {"status": "done", "pages": 300, "file_available": true, …}}`; `GET /event-folder/jobs/17/download` → das PDF.
- **MCP:** `start_event_folder_job`, `get_event_folder_job` und `continue_event_folder_job` reichen diese Aufrufe durch (ebenfalls nur mit
  `health:read`, dem Schalter *Gesundheitsdaten* und der KI-Verarbeitung aller Daten). Das PDF selbst gibt
es auch über MCP, mit denselben Rechten: `download_event_folder` (sofort) und `download_event_folder_job` (aus dem
  Hintergrund), siehe [Dateien über MCP](ai-assistants.md#dateien-über-mcp). Die Gesundheitsdaten darin gehen dann an den Anbieter
  des Assistenten.

### Gruppen

Scopes `people:read` / `people:write`: `GET|POST /groups`, `GET|PATCH|DELETE /groups/{number}`,
`POST /groups/{number}/members` (`person`), `DELETE /groups/{number}/members/{person}`. `parent` (ID oder genauer Name) macht eine
Gruppe zur [Untergruppe](../people/groups.md) einer anderen, `null` zu einer eigenständigen; die Antwort hat ihre ID und den `path` (*Team ›
Küche*). Ein Kreis antwortet mit `422`. Die Mitglieder von Regelgruppen folgen jeder Änderung sofort (auch über die API), siehe
[Gruppen](../people/groups.md#wann-regelgruppen-neu-berechnet-werden).

`DELETE /groups/{number}` (MCP: `delete_group`): Eine Gruppe, für die Personenformulare gelten,
antwortet mit **409** und diesen Formularen, gelöscht wird nichts; `last: true` heißt, die Gruppe ist ihre einzige –
sie gelten danach für alle. Mit `confirm=true` noch einmal gesendet, wird die Gruppe gelöscht, fällt aus deren Einstellung weg,
und die Antwort (`200`) nennt sie genauso ([Gruppe löschen](../people/groups.md#gruppe-löschen)):

```json
{"message": "The group is used by forms …",
 "data": {"affected": {"forms": [{"id": 2, "name": "Infoblatt der Veranstaltung", "last": true},
                                 {"id": 7, "name": "Messerkurs", "last": false}]},
          "documentation": "https://www.kasmin.org/de/docs/…/people/groups/#gruppe-löschen"}}
```

Die **Regeln** einer Gruppe (`kind` `dynamic`) stehen in `filter`, die einer eigenen Automation in `config.conditions`
([Regeln](../people/groups.md#regeln)). Ein Block hat `match` (`all` = UND, der Standard, oder `any` = ODER) und `rules`; ein Eintrag von
`rules` ist eine Regel oder wieder ein Block, der auch `not` haben kann – höchstens drei Ebenen und 50 Regeln. Ab 18, und im Team
oder in der Küche:

```json
{"match": "all", "rules": [
   {"field": "age", "min": 18},
   {"match": "any", "rules": [{"field": "role", "value": "Team"}, {"field": "group", "value": "Küche"}]}]}
```

| `field` | Werte |
|---|---|
| `age` (Alter) | `min`, `max` oder beides |
| `events` (Anzahl bisheriger Veranstaltungen) | `min`, `max` oder beides; `value` = der genaue Name einer Rolle der Teilnehmenden |
| `membership`, `role`, `group` | `value` = die ID oder der genaue Name; die Antwort zeigt die ID |
| `newsletter` | `value` = `subscribed` (eingetragen) oder `only` ([nur Newsletter](../communication/newsletter.md#personen-die-nur-den-newsletter-bekommen)) |
| `person_field` (ein [Stammdatenfeld](../people/person-fields.md)) | `person_field` = seine ID oder sein genauer Name; `op` = `filled`, `equals` oder `contains` (mit `field_value`; bei einer Auswahl die ID oder Bezeichnung einer Möglichkeit, die Antwort zeigt die ID), oder `range` (Zahlen und Datumswerte, mit `from`, `to` oder beidem; Datumswerte auch als `today`, `today+30`, `today-7`) |

Jede Regel kann `not` haben. Was nicht passt – ein unbekannter Schlüssel, ein Wert eines anderen Feldes, ein Name, den es nicht
gibt –, wird mit `422` und seiner Stelle abgelehnt (`filter.rules.1.rules.0.value`). Ein Stammdatenfeld muss das Token sehen (sonst
`403`). Von einer gespeicherten Regel auf ein Feld, das es nicht sehen darf, steht in der Antwort nur `{"field": "person_field",
"hidden": true}`; lassen Sie die Regeln bei einer Änderung weg, dann bleiben sie.

### Rechnungen, Zahlungen und Rückzahlungen

Scopes `finance:read` / `finance:write`.

- `GET /invoices` (`status`, `event`), `GET /invoices/{number}`, `GET /invoices/{number}/pdf`. `installment` ist die
  ID der Rate aus dem Ratenplan (`null` bei Einzelrechnungen und Mitgliedsbeiträgen), `installment_name` das, wofür sie ist.
  Jede Position hat `revenue_account` und `cost_center` (Name und `…_id`) – worauf eine Position einer Einzelrechnung gebucht
  wird; `null` bei Positionen, die nach den Regeln für Veranstaltungen und Mitgliedsbeiträge gebucht werden. Die Positionen einer
  Gutschrift spiegeln ihre Rechnung: `amount`, `gross` und `discount` mit umgekehrtem Vorzeichen.
- `POST /invoices` schreibt eine **Einzelrechnung** als Entwurf, wie *Einzelrechnung*: `payer` (öffentliche ID der Person) –
  oder stattdessen `organisation` (Nummer oder genauer Name einer Organisation aus dem [Adressbuch](../money/organisations.md);
  genau eines der beiden) – und `lines` (1 bis 50) mit `description`, `amount` und optional `revenue_account` (ID oder genauer Name eines Ertragskontos;
  Vorgabe *Sonstige Einnahmen*) und `cost_center` (ID oder genauer Name; Vorgabe die Standard-Kostenstelle). Die Antwort ist der Entwurf; ausgestellt wird er mit `POST /invoices/{number}/issue`. MCP: `create_invoice`.
- `POST /invoices/{number}/issue` stellt einen Entwurf aus (Nummer, Referenz, Fälligkeitsdatum) und sendet ihn an die zahlungspflichtige Person, wie
  *Ausstellen und senden*; mit `send` `false` wird er nur ausgestellt. `POST /invoices/{number}/send` sendet eine ausgestellte
  Rechnung noch einmal. Nur Entwürfe können ausgestellt werden, und Entwürfe können nicht gesendet werden.
- `POST /invoices/{number}/cancel` mit `reason` (**Pflicht**, steht auf der Gutschrift) storniert eine ausgestellte
  Rechnung mit einer Gutschrift. Zahlungen zur Rechnung werden ein Guthaben der zahlenden Person mit einem Vorschlag zur Rückzahlung. Die
  Antwort ist die Gutschrift.
- `POST /invoices/{number}/payments` (`amount`, `paid_on`, `method`, `note`) erfasst eine Zahlung.
- `GET /payments` (`match` = `auto`, `manual`, `suggested`, `unmatched`, `credit`, `refunded`, `other`). `unclear` `true`
  kennzeichnet eine Zahlung, die noch nicht zugeordnet ist: Sie steht auf dem Konto *Ungeklärte Zahlungen*, bis sie zugeordnet
  wird. `POST /payments/{number}/assign` ordnet eine noch nicht zugeordnete (oder auf ein anderes Konto gebuchte) Zahlung einer
  offenen Rechnung zu (`invoice` = ihre Nummer; ohne sie wird die vorgeschlagene Rechnung bestätigt); die Buchhaltung bucht sie am
  Tag der Zuordnung von *Ungeklärte Zahlungen* auf die Forderungen. Was zu viel bezahlt wurde, wird ein Guthaben mit einem
  Vorschlag zur Rückzahlung. `credit_of` ist die ID der Person, der ein Guthaben gehört – die zahlende Person der Rechnung.
- `POST /bank-statements` liest den Export eines Bankkontos ein wie *Kontoauszug importieren* in der Verwaltung:
  `multipart/form-data` mit `file` (CSV oder XLSX, höchstens 10 MB) oder der Text einer CSV-Datei in `content`. `columns` (`date`,
  `amount`, `reference`, `name`, `iban`, je ab 1 gezählt), `skip_rows`, `delimiter` (`;`, `,` oder `tab`) und `date_format` (`d.m.Y`,
  `Y-m-d`, `d/m/Y`, `m/d/Y`) sagen, wie die Datei aufgebaut ist; ohne sie gilt der Aufbau der letzten Datei der Verwaltung. Bei
  mehreren Bankkonten ist `account` (ID, Name oder IBAN) nötig. Dieselbe Datei mit anderen Spalten oder einem anderen Datumsformat wird
  abgelehnt (`422`): Ihre Zahlungen kämen ein zweites Mal herein. Die Antwort zählt die Zeilen: `imported`, davon `matched` und
  `suggested`, `duplicates` (schon bekannt), `outgoing`, `outgoing_matched`, `ambiguous` (ein Betrag wie 0.125, nicht übernommen) und
  `remaining` – nicht rechtzeitig erreicht: dieselbe Datei noch einmal senden. MCP: `import_bank_statement` (CSV). **Bankdaten gehen
  dann an den Anbieter des Assistenten.**
- `POST /payments/{number}/book-elsewhere` bucht eine Zahlung, die keine Rechnungszahlung ist – eine Spende, eine Förderung, eine
  Überweisung von einem eigenen Konto –, auf ein anderes Konto: `account` (ID, genauer Name oder Kontonummer; Ertrags-, Aufwands-,
  Verbindlichkeits- oder sonstiges Vermögenskonto oder ein anderes eigenes Bank- oder Kassakonto), `cost_center` (bei Erträgen und
  Aufwänden), `text` und `date` (ohne Angabe der Zahlungstag bzw. heute, wenn dessen Periode abgeschlossen ist; er braucht eine
  offene Periode). Die Antwort enthält `booked_elsewhere`. MCP: `book_payment_elsewhere`.
- `POST /payments/{number}/ignore` entfernt eine Zahlung, die keine Zahlung dieses Kontos ist – aus dem falschen
  Auszug importiert oder Geld, das die Bank zurückgeschickt hat –, wie *Ignorieren* in der Verwaltung und mit demselben Recht
  (`finance:write`): nur eine Zahlung, die noch nicht zugeordnet ist (`match` `unmatched` oder `suggested`), kein abgeteilter
  Teil. Ihre Buchung auf *Ungeklärte Zahlungen* wird vorher zurückgebucht (an ihrem Tag, solange die Periode offen ist, sonst
  heute; `422`, wenn dieser Tag keine offene Periode hat). Protokolliert als `payment.ignored`. Ein neuer Import des Auszugs
  bringt sie zurück. Die Antwort enthält `id`, `amount`, `paid_on` und `ignored`. MCP: `ignore_payment`.
- `GET /refunds` (`status` = `proposed`, `done`, `declined`), `POST /refunds/{number}/done` mit `date` (der Tag der
  Überweisung, nicht in der Zukunft; markiert Geld als ausbezahlt: braucht `approvals:decide`), `POST /refunds/{number}/keep`,
  wenn die zahlende Person das Guthaben behält.
  `credit_of` ist die Person, der das Guthaben gehört, wie bei Zahlungen.
- `GET /invoice-archive` (`search`, `status`) – die Rechnungen aus dem bisherigen System, nur zum Lesen.
- Vorlagen für Rechnungen und Briefe ([Vorlagen](../communication/templates.md)): `GET /document-templates`
  listet sie (Id, Name, Art, Designvorlage, `used_for`, `standard`), `GET /document-templates/{id}` liefert eine mit `page`,
  `blocks` und `problems` (die Hinweise des Editors), `GET /document-templates/{id}/preview` ihr PDF mit Beispieldaten
  (`variant` = `open`, `paid`, `credit_note`) oder mit einer echten Rechnung (`invoice` = ihre Id;
  protokolliert als `invoice.pdf_downloaded`). Nur lesend (`finance:read`); geändert werden Vorlagen im Editor. MCP:
  `list_document_templates`, `get_document_template`, `preview_document_template`.
- Nur in der Verwaltung: das Aufteilen einer Zahlung auf mehrere Rechnungen und das Verwenden eines Guthabens für eine andere Rechnung.

Beispiel: `POST /invoices/{number}/cancel` mit `{"reason": "Ferienlager abgesagt"}`. Eine Einzelrechnung: `POST /invoices` mit
`{"payer": "<öffentliche ID>", "lines": [{"description": "Liederbuch", "amount": 15, "revenue_account": "Verkauf"},
{"description": "Ersatz für einen verlorenen Schlüssel", "amount": 20}]}`.

### Buchhaltung

Scopes `finance:read` / `finance:write`; Begriffe und Regeln stehen unter [Buchhaltung](../accounting/do-i-need-it.md).

- Konten, Kostenstellen, Fonds und Perioden werden mit ihrer `id` oder ihrem genauen Namen (`name`) angegeben – Konten auch mit
  ihrer Kontonummer (`number`) –, im Pfad wie im Inhalt; jede Liste enthält beides. Ein Name, der auf zwei Einträge passt (ein
  doppelt vergebener Periodenname, ein Name, der zugleich die ID eines anderen Eintrags ist), antwortet mit `422`: Nehmen Sie dann
  die ID. Beträge sind Dezimalzahlen in der Währung der Installation. Was die Verwaltung ablehnt (eine abgeschlossene Periode, Soll
  und Haben nicht gleich, eine inaktive Kostenstelle …), antwortet mit `422` und derselben `message`.
- **Kontenplan:** `GET|POST /accounting/accounts` (Filter `type`, `money` = `bank`, `cash` oder `any`, `active`),
  `PATCH|DELETE /accounting/accounts/{id}` mit `name`, `number`, `type`, `group`, `money`, `iban`, `active` und
  `sort` (der Platz in seiner Gruppe; der Kontenplan wird danach in Zehnerschritten neu nummeriert). Jedes Konto
  ist in einer `group` seiner Art (`{id, name}` in der Antwort); `group` (ID oder genauer Name – mit `type`, wo zwei Arten eine Gruppe
  dieses Namens haben) legt es dorthin und gibt ihm die Art der Gruppe, ein `type`, der nicht zur Gruppe passt, antwortet mit `422`;
  ein neues Konto – und ein Konto, das seine Art wechselt – braucht seine `group`: ohne sie antwortet der Aufruf
  mit `422` *Die Gruppe fehlt …* und `groups`, der Liste der Gruppen der Art (`{id, name}`) zur Auswahl. Die Liste enthält den Stand von heute. Systemkonten behalten ihre
  Art, ebenso Konten mit Buchungen oder solche, die eine Mitgliedsart, eine Rate, ein Budget, ein offener Beleg, ein
  noch nicht zugeordneter Ausgang eines Kontoauszugs oder eine SEPA-Datei nennt (`type_locked`); nur eigene Konten ohne Buchungen können gelöscht werden (die anderen schalten Sie mit `active`
  `false` ab).
- **Gruppen des Kontenplans:** `GET /accounting/account-groups` (Filter `type`; mit `period` – ID oder Name – auch der
  `balance` jedes Kontos und die `total` jeder Gruppe für diese Periode, wie die Übersicht des Kontenplans sie zeigt),
  `POST /accounting/account-groups` (`type`, `name` eindeutig innerhalb der Art, `sort`), `PATCH /accounting/account-groups/{id}`
  (`name`, `sort` = ihr Platz unter den Gruppen der Art, `accounts` = alle Konten der Gruppe in ihrer neuen Reihenfolge – ein Konto
  einer anderen Gruppe derselben Art wandert hinein, eines einer anderen Art antwortet mit `422`; die Art ändert sich nie),
  `DELETE /accounting/account-groups/{id}` (nur eine leere Gruppe, die nicht die letzte ihrer Art ist, sonst `422`).
- **Eröffnungsbilanz:** `GET /accounting/opening-balance`: `start`, `editable` (die erste Periode ist offen), die
  `lines` (`key`, `side` = `assets` oder `liabilities`, `label`, `account`, `fund`, `amount`, `automatic` = ein offener Posten aus
  den Belegen, nur lesbar) und `assets`, `liabilities`, `difference`, `general_fund`. `PUT /accounting/opening-balance` mit
  `values` (`key` → Betrag am Starttag; nicht geschickte Zeilen behalten ihren) bucht die Änderung als eine Buchung der Art
  `opening` am Starttag und antwortet mit der Eröffnungsbilanz und `booking` (`id`, `number`; `null`, wenn sich nichts geändert hat);
  eine Differenz zwischen den Seiten geht auf den Allgemeinen Fonds. Mit `preview` `true` wird nichts gebucht (`finance:read`
  genügt). Abgelehnt mit `422`, sobald die erste Periode abgeschlossen ist, für eine `automatic`-Zeile mit anderem Betrag und für
  einen unbekannten Schlüssel.
- **Kostenstellen:** `GET|POST /accounting/cost-centers` (`name`, `kind` = `carries` (trägt ihr Ergebnis) oder `allocated`
  (wird umgelegt), `fund`; eine neue ist aktiv), `PATCH /accounting/cost-centers/{id}` (`name`, `fund`, `active` – beim
  Ausschalten enthält die Antwort `warnings`, z. B. Geld, das noch im Fonds liegt; die Standard-Kostenstelle ist immer aktiv),
  `POST /accounting/cost-centers/{id}/kind` (`kind`, `fund`). `DELETE /accounting/cost-centers/{id}` mit `move_to` (die
  Kostenstelle, die Buchungen, Budgets und Belege bekommt; nötig, sobald etwas sie nennt – Buchungen werden nie gelöscht); vorher
  wird eine Datensicherung erstellt. `cannot_delete` in der Liste nennt die Gründe, warum
  eine Kostenstelle nicht gelöscht werden kann.
- **Fonds:** `GET|POST /accounting/funds` (`name`, `note`, `sort`),
  `PATCH|DELETE /accounting/funds/{id}`; `POST /accounting/funds/{id}/transfers` (`to`, `amount`, `text` = der Beschluss, `date`)
  verschiebt Geld in einen anderen Fonds, mit einer Buchung der Art `fund_transfer`. Löschen lässt sich nur ein Fonds, der nichts
  enthält und den keine Kostenstelle verwendet, nie der Allgemeine Fonds. Kostenstellen und Fonds anlegen geht nur mit den
  Schaltern unten.
- **Perioden:** `GET|POST /accounting/periods` (`name`, `starts_on` – nur bei der ersten Periode, später der Tag nach der letzten –,
  `ends_on`). `PATCH /accounting/periods/{id}` ändert `name`, `starts_on` und `ends_on` einer offenen Periode; `moved` sagt, wie
  viele Buchungen jetzt zu einer anderen Periode gehören, mit `dry_run` `true` wird nichts gespeichert. Kasmin legt nie selbst
  eine Periode an. Eine neue Periode beginnt ohne Budget; `copy_budgets` `true` (Standard `false`) übernimmt das Budget der letzten
  Periode (nur, solange Budgets verwendet werden, sonst `409`).
- **Buchungsdatum:** `GET /accounting/booking-date?date=2028-01-03` sagt, ob an dem Tag gebucht werden kann, so wie es die
  Datumsfelder der Verwaltung zeigen: `bookable`, die `period` (die des Tages, sonst die erste oder letzte, die im Weg ist) und die
  `message`, die eine Buchung an dem Tag bekommt (`null`, wenn gebucht werden kann). Jeder Endpunkt, der an einem Tag ohne offene
  Periode bucht, antwortet mit `422` und dieser Meldung. MCP: `check_booking_date`.
- **Fehlende Belege:** `POST /accounting/book-documents` bucht jede Rechnung, Gutschrift, Zahlung und Rückzahlung ab dem Beginn der
  ersten Periode, die noch keine Buchung hat; die Antwort enthält `booked` (wie viele), `failures` (die ersten 20 Texte) und `failed` (wie viele). Viele Belege werden in Etappen
  gebucht: Solange die Antwort `202` mit `pending: true` ist (`done` von `total` Belegen), senden Sie die Anfrage erneut – oder überlassen
  den Rest dem Cronjob; bis dahin kann keine Periode abgeschlossen werden. MCP: `book_documents`.
- **Budget:** `GET /accounting/periods/{id}/budgets` – je Kostenstelle `amount` (das geplante Ergebnis, die Summe ihrer Konten) und
  `accounts` (`account`, `type`, `amount`: das Budget je Konto, wie die Erfolgsrechnung es zeigt – Erträge und Kosten positiv).
  `PUT /accounting/periods/{id}/budgets` mit `budgets`: `cost_center` (ID oder genauer Name), `account` (ID, genauer Name oder
  Kontonummer eines Ertrags- oder Aufwandskontos) und `amount`, z. B. `{"cost_center": "Ferienlager", "account": "Verpflegung",
  "amount": 2000}`. `0` entfernt eines; was nicht angeführt ist, bleibt; ein Eintrag ohne `account` wird mit `422` abgelehnt. Eine
  abgeschlossene Periode behält ihr Budget, wie sie abgeschlossen wurde: `422` (zuerst wiedereröffnen). MCP: `get_budgets`, `save_budgets`.
  `POST /accounting/periods/{id}/budgets/copy` übernimmt das Budget der Periode davor (für die in der Periode aktiven Kostenstellen),
  nur solange die Periode noch kein Budget hat; die Antwort ist das Budget mit `from` und `copied`. Abgelehnt (`422`) bei einer Periode
  mit Budget, einer abgeschlossenen Periode, ohne Periode davor oder wenn diese kein Budget für die aktiven Kostenstellen hat. MCP:
  `copy_budgets`. Solange *Budgets verwenden* aus ist
  (`use_budgets`), antworten diese drei Endpunkte und `GET /accounting/reports/budget` mit **`409`** und dem Grund, und der Bericht
  `cost_centers` hat keine Spalten Budget und Differenz; gespeicherte Budgets bleiben (siehe [Budgets verwenden](../accounting/chart-of-accounts.md#budgets-verwenden)).
- **Umlageschlüssel:** `GET /accounting/periods/{id}/allocation-keys` (einer je umzulegender Kostenstelle),
  `PUT /accounting/periods/{id}/allocation-keys/{cost_center}` mit `rules` (`target`, `kind` = `fixed`, `percent`, `rest` oder
  `share`, `amount` bei `fixed`, `percent` bei `percent`) ersetzt den Schlüssel einer umzulegenden Kostenstelle in einer offenen
  Periode, mit den Prüfungen der Seite; eine leere Liste entfernt ihn.
- **Abschluss:** `GET /accounting/periods/{id}/closing` ist die Vorschau: `rows` je Kostenstelle (`before`, `allocation`, `after`),
  `allocations`, `funds` (`before`, `result`, `after`), `warnings`, `errors` und `can_close`. `POST /accounting/periods/{id}/close`
  schließt ab, wie die Vorschau es zeigt. `POST /accounting/periods/{id}/reopen` mit `reason` und `confirm` `true` öffnet die
  Periode und jede spätere abgeschlossene wieder; ohne `confirm` antwortet es mit `422` und den Perioden (`periods`), die
  mitgeöffnet würden.
- **Buchungen:** `GET /accounting/bookings` (`from`, `to`, `period`, `account`, `cost_center`, `event` = öffentliche ID, `kind`,
  `origin`, `search` in Text und Belegnummer; in Seiten, mit den Zeilen – jede Zeile hat `event` mit `id` und `title` oder `null`),
  `GET /accounting/bookings/{id}` (die `id`, nicht die Buchungsnummer `number`). Jede Buchung hat auch `origin` (woher
  sie kommt: `manual` = eingegeben, `invoice`, `payment`, `refund`, `expense`, `supplier_invoice`, `bank`, `asset`,
  `deferral`, `opening`, `closing` – wie das Symbol der Liste der Buchungen), `source` (der Beleg: `type` ist einer von
  `invoice`, `payment`, `refund`, `expense_claim`, `supplier_invoice`, `supplier_payment`, `fixed_asset`, `event`,
  `outgoing_payment` und `period` – die Eröffnung der offenen Posten am Starttag kommt von der ersten Periode –, und seine `id` –
  bei einer Veranstaltung die öffentliche ID; nur Art und ID, keine Namen: was der Beleg enthält, liest man unter seiner eigenen
  Adresse mit dem dort nötigen Recht; `null` bei einer eingegebenen Buchung oder einem Abschluss) und `debit_accounts` / `credit_accounts` (die Konten
  jeder Seite mit `id` und `name`, jedes einmal). `POST /accounting/bookings` (`date`,
  `text`, `receipt`, `lines` mit `account`, `debit` oder `credit`, `cost_center`, `fund`, `person` = öffentliche ID, für Forderungen,
  Guthaben und zu erstattende Auslagen, `supplier` = ID oder genauer Name, für die Verbindlichkeiten aus Lieferungen,
  `event` = öffentliche ID der Veranstaltung, nur bei Ertrag und Aufwand und nur eine Veranstaltung der Kostenstelle der Zeile,
  `text`),
  `POST /accounting/bookings/{id}/reverse` storniert (`text`, `date` in einer offenen Periode; nur eingegebene Buchungen, Umbuchungen
  zwischen Fonds und eingegebene Eröffnungsbuchungen – eine Buchung aus einem Beleg und die Eröffnung der offenen Posten, die Kasmin
  anlegt, werden über die Belege korrigiert, Umlagen und Abschlüsse durch Wiedereröffnen). Die Eröffnung der offenen Posten ist eine
  Buchung der Art `opening` mit `automatic` `true`, am Starttag (siehe
  [Buchhaltung → Start der Buchhaltung](../accounting/closing.md#start-der-buchhaltung-die-eröffnung)).
- **Berichte:** `GET /accounting/reports/{report}` – `balance` (Bilanz, `date`), `income` (Erfolgsrechnung, `period`,
  `cost_center`), `cash` (Einnahmen-Ausgaben-Rechnung, `period`, `cost_center`), `assets` (Vermögensübersicht, `date`, `compare` =
  ein zweiter Tag zum Vergleich), `cost_centers` (`period`), `budget` (`period`, `cost_center`: Plan, Ist und Differenz je Konto),
  `funds` (Fondsspiegel, `period`), `ledger` (Kontoblatt, `account`, `from`, `to`), `open_items` (offene Posten, `date`),
  `payables` (offene Eingangsrechnungen, `date`), `fixed_assets` (Anlagenspiegel, `period`) oder `journal` (`period`); ohne Angabe
  gelten heute und die aktuelle Periode. Die Antwort enthält `title`, `headers` und `rows` wie auf der Seite; mit `format` `csv`, `xlsx` oder `pdf` (das Journal nicht als `pdf`) ist sie die Datei von *Export* (protokolliert).
- **Berichtspaket für die Rechnungsprüfung:** `GET /accounting/report-pack` (`period`, sonst die aktuelle): das Deckblatt (`period`,
  `status`, `created_at`, `created_by`, `figures` – Einnahmen, Ausgaben, Überschuss, Ergebnis, Geldbestand am Anfang und am Ende,
  Reinvermögen, Buchungen – und `checks`, die alle 0 sein müssen) und alle Berichte des Pakets in `reports`; mit `format` `pdf` das
  PDF der Verwaltung. Jedes Paket wird protokolliert (`accounting.report_pack_created`).
- **Export für die Steuerberatung:** `GET /accounting/journal-export` (`period` oder `from` und `to`; `layout` = `kasmin` oder
  `bmd_datev`; `names` = `true` für Namen von Personen und die Notizen der Zeilen, sonst öffentliche IDs): die CSV-Datei der
  Verwaltung, mit `format` `json` ihre `headers` und `rows`. Die Aufbauten beschreibt [Buchhaltung](../accounting/reports.md#export-für-die-steuerberatung).
  Jeder Export wird protokolliert (`accounting.journal_exported`).
- **Buchhaltung verwenden:** `use_accounting` in `GET|PATCH /settings` (`settings:write`, MCP `update_settings`; eine Anfrage,
  die nur `use_accounting` ändert, geht auch mit `finance:write`, wie Kassier:innen den Schalter auf der Seite
  *Finanzen → Einstellungen* umlegen): `false` = nur
  Rechnungen (siehe [Buchhaltung → Buchhaltung verwenden](../accounting/do-i-need-it.md#buchhaltung-verwenden--oder-nur-rechnungen)); ausschalten nur,
  solange nichts gebucht ist und keine Auslage oder Eingangsrechnung offen ist, sonst `422` mit dem Grund. Solange sie aus ist,
  antworten alle Endpunkte unter `/accounting/` und die der Auslagen und `POST /payments/{id}/book-elsewhere`
  mit **`409`** und dem Grund (MCP: der Fehler `HTTP 409`); Rechnungen, Zahlungen, Rückzahlungen und das Rechnungsarchiv gehen wie
  gewohnt.
- **Schalter:** `use_expenses` und `use_balance_sheet` (Anlagen und Abgrenzungen) sind in einer neuen Installation aus; dann antworten
  ihre Endpunkte mit `409`. Ausschalten geht nur, solange nichts davon offen ist (`422` mit dem Grund). `use_cost_centers`, `use_funds`,
  `use_budgets` (alle auch mit `finance:write`) in `GET|PATCH /settings` (`settings:write`, MCP
  `update_settings`), mit den Regeln der globalen Einstellungen (`use_budgets` lässt sich immer ändern; mit altem und neuem Wert im
  Änderungsprotokoll); dort auch `expense_four_eyes` (Freigabe von Auslagen durch eine zweite Person), einschaltbar nur, solange
  mindestens zwei Personen freigeben können – sonst `422` mit dem Grund (siehe [Auslagen](../money/expenses.md#die-freigabe-durch-eine-zweite-person-einschalten)).
- **Aufbewahrung:** `retention_receipt_years` und `retention_iban_days` (`null` = unbegrenzt aufbewahrt) stehen in
  `GET /settings` (MCP `get_settings`) – nur zum Lesen. Geändert werden sie nur in der Verwaltung
  ([Aufbewahrung](../accounting/chart-of-accounts.md#aufbewahrung-von-belegen-und-iban-kopien)); `PATCH /settings` damit antwortet mit `422`
  (siehe [Einstellungen nur in der Verwaltung](#einstellungen-nur-in-der-verwaltung)).
- **Belegdatei** einer Buchung: `GET /accounting/bookings/{id}/receipt` (Foto oder PDF, wie hochgeladen; protokolliert als
  `journal.receipt_viewed`; 404 ohne Datei oder nach ihrer Aufbewahrungsfrist). Die Buchung sagt `has_receipt_file` und,
  sobald die Datei nach der Aufbewahrungsfrist gelöscht wurde, `receipt_file_deleted_at`.

Beispiel: `POST /accounting/bookings` mit `{"date": "2027-03-01", "text": "Einkauf", "lines": [{"account": "Verpflegung", "debit": 30},
{"account": "Material", "debit": 12.5}, {"account": "Kasse", "credit": 42.5}]}`.

### Auslagen

Scopes `finance:read` / `finance:write`. Siehe [Auslagen](../money/expenses.md). IBANs erscheinen nur maskiert.

- `GET /expense-claims` (`status` = `submitted`, `approved`, `rejected`, `paid`, `donated`; `person`).
- `POST /expense-claims` trägt eine Auslage für eine Person ein, wie *Auslage eintragen*: `person`, `date`, `amount` und
  `purpose`; optional `account`, `cost_center`, `event`, `waived` und `iban` (wird für die Erstattungen der
  Person gespeichert; ein Token für KI-Assistenten braucht für eine neue oder andere IBAN `approvals:decide`, in REST wie über MCP). Belegdateien nur in der Verwaltung.
- `POST /expense-claims/{id}/approve` (optional `account`, `cost_center` und `date` – der Tag der Buchung, ohne Angabe das Datum
  des Belegs bzw. heute, wenn dessen Periode abgeschlossen ist; braucht `approvals:decide`), `POST /expense-claims/{id}/reject` mit
  `reason` (geht per Mail an die Person), `POST /expense-claims/{id}/donate` (die Person verzichtet auf die Erstattung).
- `POST /expense-claims/{id}/cancel-approval` mit optionalem `reason` (Protokoll): nimmt die Freigabe einer noch nicht
  ausbezahlten Auslage zurück – der Aufwand wird heute in die Gegenrichtung gebucht, die Auslage ist wieder `submitted`. Es gilt die
  Vier-Augen-Regel der Freigabe (`422`). Wie das Freigeben braucht es `approvals:decide`.
  MCP: `cancel_expense_claim_approval`.
- `POST /expense-claims/pay` mit `claims` (IDs), `account` (ID oder `bank` / `cash`), `date` und `way`: `sepa` (von einem Bankkonto, die Antwort enthält die SEPA-Datei – eine Überweisung je Person – in `sepa_xml`; braucht `finance:sepa`, ohne den Scope
  `403`), `transferred` (von einem Bankkonto, bereits im Online-Banking überwiesen: keine Datei, `date` höchstens heute) oder
  `cash` (aus einem Kassakonto, `date` höchstens heute); ohne `way` ergibt er sich aus dem Konto: `cash` aus einem Kassakonto,
  von einem Bankkonto `sepa`, wenn das Token `finance:sepa` hat, sonst `transferred`. Bucht die Auszahlung und schickt den
  Personen eine Mail (braucht `approvals:decide`). Ein Weg, der nicht zum Konto passt, ergibt `422`. Über REST und MCP
  (`pay_expense_claims`) gleich.
- `POST /expense-claims/{id}/return` mit `reason` und `payment`: eine Auszahlung, die zurückkam (Rückläufer: die Bank
  hat sie nicht ausgeführt oder das Geld zurückgeschickt). Die Auszahlung wird zurückgebucht, die Auslage ist wieder
  `approved` und kann neu ausbezahlt werden (auch auf eine korrigierte IBAN). Zeigt der Kontoauszug die Auszahlung, ist
  `payment` nötig: die ID des Eingangs, mit dem das Geld zurückkam (nicht zugeordnet, derselbe Betrag, das Bankkonto der
  Auszahlung); er wird von *Ungeklärte Zahlungen* genommen und bleibt mit `match` `returned` (ein neuer Import des Auszugs
  erkennt ihn; zuordnen lässt er sich nicht). Es genügt `finance:write`, wie beim Stornieren einer Zahlung an Lieferant:innen:
  Damit wird kein Geld freigegeben, die neue Auszahlung braucht wieder `approvals:decide`. Eine Überweisung für mehrere Auslagen:
Alle Auslagen derselben Person in der Zeile kommen gemeinsam zurück, `payment` ist ihre Summe; die Antwort nennt sie in `returned`, eine
  Ablehnung in `claims`. MCP: `return_expense_payout`.
- `POST /expense-claims/{id}/cancel-cash-payout` mit optionalem `reason`: eine irrtümlich erfasste **Barauszahlung**
  wird heute zurückgebucht, die Auslage ist wieder `approved`. Nur für eine Auszahlung von einem Kassakonto (sonst `422` – eine
  Bankauszahlung ist `/return`); mit Vier-Augen-Prinzip nicht durch die Person, für die die Auslage ist, oder die, die die Auszahlung
  erfasst hat (`422`). Wie das Auszahlen braucht es `approvals:decide`. MCP: `cancel_cash_payout`.
- Mehr überwiesen als gebucht: `POST /accounting/outgoing-payments/{id}/book` mit `kind` `overpaid`, `bookings` (IDs der Buchungen, die
  zur Zeile gehören, z. B. die Auszahlung; auch leer) und `text` – der Unterschied wird auf *Sonstige Forderungen* gebucht, die Zeile ist
  zugeordnet; braucht `approvals:decide` ([Fehler korrigieren](../money/correcting-mistakes.md)).

Beispiel: `POST /expense-claims/pay` mit `{"claims": [12, 13], "account": "bank", "date": "2027-07-20"}`.

### Lieferant:innen und Eingangsrechnungen

Scopes `finance:read` / `finance:write`. Siehe [Eingangsrechnungen](../money/organisations.md). Lieferant:innen werden mit ID oder
genauem Namen angesprochen; IBANs erscheinen nur maskiert.

- Lieferant:innen sind Einträge im Adressbuch (auch ohne Buchhaltung; siehe [Adressbuch](../money/organisations.md)):
  `GET /organisations` (`kind` = `supplier` oder `customer`, `active`, `search`): mit `receivable`, `payable` (`open`, wie bisher:
  was ihr noch geschuldet wird) und `invoices` (ihre Anzahl), `GET /organisations/{Nummer oder Name}`, `POST /organisations`
  (`name`, `is_supplier` und/oder `is_customer`, `contact_person`, `address`, `email`, `postal_mail`, `vat_id`, `iban`, `bic`,
  `customer_number`, `note`, `active`), `PATCH /organisations/{id}` (nur die gesendeten Felder; `iban` `null` entfernt sie),
  `DELETE /organisations/{id}` (nur ohne Rechnungen, Eingangsrechnungen, Zahlungen und Buchungen – sonst `active` `false`).
- `GET /accounting/supplier-invoices` (`status` = `open`, `partially_paid`, `paid`, `cancelled`; `supplier`; `overdue`; in Seiten,
  die früheste Fälligkeit zuerst, mit den `payments`), `POST /accounting/supplier-invoices` (`supplier`, `number`, `issued_on`,
  `due_on`, `amount`, `account`, `cost_center`, `event` = öffentliche ID der Veranstaltung, für die sie ist, `text`; sofort gebucht, ohne Datei).
- `POST /accounting/supplier-invoices/{id}/payments` (`amount` – Vorschlag: was offen ist, ein Teil geht –, `account` = ID, Name,
  `bank` oder `cash`, `date`, `sepa`) und `POST /accounting/supplier-invoices/pay` (`invoices`, `account`, `date`, `sepa`,
  `per_supplier`): buchen die Zahlungen (brauchen `approvals:decide`); mit `sepa` von einem Bankkonto enthält die Antwort
  die SEPA-Datei in `sepa_xml` – `sepa` braucht `finance:sepa` (ohne den Scope 403, in REST wie über MCP).
- `POST /accounting/supplier-invoices/{id}/cancel` (`date`, `reason`: storniert, was noch offen ist, endgültig) und
  `POST /accounting/supplier-payments/{id}/reverse` (`reason`: eine Zahlung, die nicht stattgefunden hat).

Eine Eingangsrechnung auf ein Anlagenkonto erfasst die Anlage, die sie kauft: dazu `asset` mit `useful_life_years`, `name` und
`depreciation_account`.

Beispiel: `POST /accounting/supplier-invoices` mit `{"supplier": "Hillside Lodge", "number": "2027-118", "issued_on":
"2027-03-03", "due_on": "2027-04-02", "amount": 2400, "account": "Unterkunft", "cost_center": "Ferienlager", "text":
"Unterkunft Ferienlager"}`.

### Anlagen

Scopes `finance:read` / `finance:write`. Siehe [Anlagen und Abschreibungen](../accounting/advanced.md).

- `GET /accounting/assets` (`disposed`, `account`): mit `book_value` (heute, nach dem Plan), `start_value` (zu Beginn der
  Buchhaltung, für ältere Anlagen), `depreciation_per_year`, `acquisition` und `has_bookings`.
- `POST /accounting/assets` (`name`, `acquired_on`, `cost`, `useful_life_years`, `account`, `depreciation_account`, `cost_center`,
  `acquisition` = `existing` oder `booking` mit `paid_from`, `opening_value`, `note`), `PATCH /accounting/assets/{id}` (mit den
  Regeln der Verwaltung) und `DELETE /accounting/assets/{id}` (nur ohne Buchungen).
- `POST /accounting/assets/{id}/dispose` (`date`, `proceeds`, `account`, `note`) und `POST /accounting/assets/{id}/undo-disposal`.
- Die Abschreibung einer Periode steht in der Abschlussvorschau (`GET /accounting/periods/{id}/closing`, `depreciation`) und wird
  mit `POST /accounting/periods/{id}/close` gebucht; der Anlagenspiegel ist der Bericht `fixed_assets` (`period`).

Beispiel: `POST /accounting/assets` mit `{"name": "Zelt", "acquired_on": "2027-03-15", "cost": 1200, "useful_life_years": 5,
"cost_center": "Ferienlager", "acquisition": "booking", "paid_from": "bank"}`.

### Anzahlungen für spätere Veranstaltungen

Scopes `finance:read` / `finance:write`. Siehe [Buchhaltung → Anzahlungen für spätere Veranstaltungen](../accounting/advanced.md#anzahlungen-für-spätere-veranstaltungen).
Veranstaltungen über ihre öffentliche ID.

- `GET /accounting/deferrals`: jede Veranstaltung mit Abgrenzungen – `event` (`id`, `title`, `starts_on`), `held`, `moves_on` (der
  erste Tag der Periode der Veranstaltung; `null`, solange es diese Periode nicht gibt), `period`, `prepaid_expenses`,
  `deferred_income` und `lines` (`account`, `real_account`, `cost_center`, `amount`).
  Neben `data` steht `membership_fees`: die Mitgliedsbeiträge für einen Zeitraum in einer späteren
  Buchungsperiode, einer je erstem Tag des Zeitraums – `period_starts_on`, `moves_on`, `period`, `prepaid_expenses`,
  `deferred_income`; dasselbe in `deferrals.membership_fees` der Vorschau des Abschlusses.
- `POST /accounting/deferrals/{event}/hold` mit `hold` = `true` (Kasmin bucht sie nicht mehr um, z. B. weil die Veranstaltung
  abgesagt ist) oder `false` (sofort umgebucht, wenn die Periode der Veranstaltung begonnen hat).
- `POST /accounting/deferrals/{event}/write-off` mit `reason` und `date` (in einer offenen Periode, Vorschlag heute, nicht vor der
  letzten Buchung der Anzahlung): bucht alles Abgegrenzte auf seine eigentlichen Konten ins Ergebnis; endgültig; braucht zusätzlich `approvals:decide`. Die Antwort ist die
  Buchung.
- Jede Zeile einer Buchung hat `real_account` (das Konto, auf das eine abgegrenzte Zeile umgebucht wird, sonst `null`); die
  Abschlussvorschau hat `deferrals` mit `moved` (in die Periode: `booked` oder beim Abschluss) und `carried` (in spätere Perioden).

### Zahlungsausgänge (Bankabgleich)

Scopes `finance:read` / `finance:write`. Siehe [Bankabgleich](../money/payments.md). Der Auszug kommt über die Verwaltung
oder `POST /bank-statements` herein; seine Ausgänge werden den Buchungen zugeordnet, die sie bezahlt haben – eine Auszahlung gilt als
bezahlt, sobald sie ausgelöst ist, eine zugeordnete Zeile bestätigt nur ihre Buchung. Buchungen werden mit ihrer ID genannt;
IBANs werden nur maskiert gezeigt.

- `GET /accounting/outgoing-payments` (`status` = `unmatched`, `suggested`, `matched`, `ignored` oder `open`; `account` = ein
  Bankkonto; `from`, `to`; in Seiten, die neuesten zuerst): jede Zeile mit `amount`, `name`, `iban`, `reference`, `account`,
  `status`, `match` (`auto`, `confirmed`, `manual`, `booked`), `bookings` (die Buchungen, die sie bestätigt, mit dem Betrag, den
  jede vom Konto nimmt) und `suggestion`.
- `GET /accounting/outgoing-payments/{id}/candidates`: die Buchungen, denen die Zeile zugeordnet werden kann (von einem Jahr vor
  bis einem Monat nach ihr, nicht mehr als die Zeile, die nächste zuerst), und die IDs des Vorschlags (`suggestion`).
- `POST /accounting/outgoing-payments/{id}/match` mit `bookings` (IDs; zusammen genau der Betrag der Zeile) – ohne sie wird der
  Vorschlag bestätigt. Gebucht wird nichts.
- `POST /accounting/outgoing-payments/{id}/book` bucht eine Zeile, für die Kasmin keine Buchung hat, mit ihrem Tag und von ihrem
  Bankkonto: `kind` = `account` (`account`, `cost_center`, `text`), `supplier_invoice` (ID einer offenen Eingangsrechnung, z. B.
  eine Lastschrift), `expense_claims` (IDs genehmigter Auslagen, die im Online-Banking überwiesen wurden, zusammen der Betrag;
  keine SEPA-Datei) oder `refund` (ID einer vorgeschlagenen Rückzahlung mit demselben Betrag). `supplier_invoice` und
  `expense_claims` markieren Geld als ausbezahlt und brauchen daher zusätzlich `approvals:decide` (ohne den Scope 403,
  bei jedem Token).
- `POST /accounting/outgoing-payments/{id}/ignore` (`reason`) und `POST /accounting/outgoing-payments/{id}/reset` (wieder offen;
  die Buchungen bleiben, die Zeile bekommt ab dann nur Vorschläge).
- `POST /accounting/outgoing-payments/match` (`account`): jede offene Zeile noch einmal; die Antwort hat `matched`.
- `GET /accounting/outgoing-payments/not-on-statement` (`account`): Auszahlungen und eingetippte Buchungen bis zur letzten
  importierten Zeile, die keine Zeile bestätigt, mit `days_before_last_line`.

Beispiel: `POST /accounting/outgoing-payments/41/book` mit `{"kind": "account", "account": "Bankspesen", "text": "Kontoführung Juni"}`.

### Mail

Scopes `mail:read` / `mail:write`.

- `GET|POST /mail-templates`, `GET|PATCH /mail-templates/{template}`, `POST /mail-templates/{template}/preview`
  (`{template}` = ID oder Name). Eine Vorlage hat einen Text: `subject` und `html`; die Nur-Text-Fassung entsteht aus dem HTML (ein gesendetes `text` wird ignoriert). Eine neue hat einen `name` und eine
  `group` (`general` – die Vorgabe –, `newsletter`, `event`, `form`, `registration`, `invoice`, `membership`): worum es geht und welche
  Platzhalter sie hat; ein anderer Platzhalter wird abgelehnt (`422`).
- **Texte sind einzelne Werte.** Namen, Bezeichnungen und Texte (Formulare mit ihren Feldern und Auswahlmöglichkeiten, Mitgliedsarten,
  Automatisierungen, Bezeichnungen von Raten, Stornobedingungen, Mailvorlagen) sind einfache Zeichenketten.
- Versionen: `GET /mail-templates/{template}/versions` und `POST /mail-templates/{template}/versions/{version}/restore`.
  Das Wiederherstellen erzeugt eine neue Version; nichts geht verloren.
- Newsletter ([Newsletter](../communication/newsletter.md)): `GET /newsletter`, `PATCH /newsletter` (`settings:write`: `enabled`, `form`, `ask`),
  `GET /newsletter/subscribers`; eine Aussendung mit `"newsletter": true` geht nur an Eingetragene.
- `GET|POST /mailings` (`template` = ID oder Name der Vorlage; Gruppen und Veranstaltung zählen zusammen – `combine` = `and` wird mit 422 abgelehnt, `or` ignoriert;
  `by_email` und `by_post` (Standard beide `true`, mindestens einer; ein Newsletter nur per E-Mail),
  `one_per_family`, `scheduled_at`), `GET /mailings/{number}` (Empfänger:innen mit ihrem `channel` `mail` oder `post`,
  `excluded` mit Grund, `counts` mit Mails, Briefen, Ausgeschlossenen und Familien), `POST /mailings/{number}/prepare`,
  `POST /mailings/{number}/release` (bittet um die Freigabe, außer das Token hat `approvals:decide`). `template` kann eine Vorlage der
  Gruppen Allgemein und Newsletter sein, mit einer Veranstaltung auch Veranstaltung. `documents` (IDs) hängt Dokumente von
  Veranstaltungen an.
- Solange eine Aussendung nicht gesendet ist: `PATCH /mailings/{number}` ändert sie (was fehlt, bleibt; `null` leert `event`,
  `groups`, `people`, `statuses`, `documents`, `scheduled_at`) und macht eine vorbereitete wieder zum Entwurf, wenn ihre Mails anders
  würden; `DELETE /mailings/{number}`; `POST /mailings/{number}/files` hängt ein PDF, JPEG oder PNG an (höchstens 5 MB, fünf
  Dateien) – als `multipart/form-data` (`file`) oder als JSON mit `file_name` und der Datei in Base64 in `content`;
  `DELETE /mailings/{number}/files/{file}` (der Name wie in `files`) nimmt sie wieder weg.
- `GET /outgoing-mails` (`status`, `person`) – das Mailprotokoll mit dem gespeicherten Text. **Persönliche Links zur Anmeldung und zur
  Freigabe sind nie Teil der Antwort**: Gespeicherte Mails enthalten einen Platzhalter, der Link entsteht erst beim Senden einer Mail.
- Mails, die auf eine Freigabe warten ([Mail](../communication/mail.md#mails-die-ein-ki-assistent-auslöst)): `GET /held-mails` (die ältesten zuerst,
  mit dem `token`, das sie ausgelöst hat, und in `changed_since`, was sich seither geändert hat), `POST /held-mails/{id}/approve` und
  `POST /held-mails/{id}/discard` (beide brauchen zusätzlich `approvals:decide`; `409`, wenn schon jemand entschieden hat).
- Briefe für Personen ohne E-Mail ([Briefe](../communication/letters.md); `mail:*` oder `finance:*`): `GET /letters` (`status` =
  `print` (Vorgabe), `printed`, `held`, `all`) – der Druckstapel mit der Anschrift, mit der jeder Brief gedruckt wird;
  `GET /letters/pdf` (`ids`, Vorgabe alle wartenden) – ein PDF fürs Fensterkuvert, markiert nichts; `POST /letters/printed`
  (`ids`, `printed` true/false) markiert sie als gedruckt oder legt sie zurück. `GET /labels` (`people:read`: `people` = öffentliche
  IDs, `group` oder `letters` = true; `layout` = `3x8`, `3x7`, `2x8`, `2x7`; `start`) – Adressetiketten als PDF. Das Mailprotokoll
  listet Briefe mit dem Status `print` oder `printed`; `postal_mail` einer Person schaltet sie ein.
- Briefe-PDF im Hintergrund ([Briefe](../communication/letters.md#mehr-als-40-briefe-im-hintergrund-drucken)):
  `POST /letters/jobs` (`kind` = `letters` (Vorgabe) oder `labels` (zusätzlich `people:read`); `ids`, Vorgabe alle wartenden; für
  Etiketten `layout`, `start`) startet ein PDF, das in Blöcken zu 40 Briefen entsteht und zu einer Datei zusammengefügt wird;
  `201`, wenn es in der Anfrage fertig wird, sonst `202` mit `status` `running` und `block`/`blocks`. Dieselben Briefe, während ein
  Auftrag läuft, geben diesen Auftrag. `GET /letters/jobs/{number}` – wie weit er ist (`running`, `done`, `failed`, `expired`);
  `POST /letters/jobs/{number}/continue` macht die nächsten Blöcke (`202`, solange er läuft, `200`, wenn fertig) – der Cronjob macht
  von selbst weiter; `GET /letters/jobs/{number}/download` – die Datei (`409`, solange sie entsteht oder wenn sie fehlschlug,
  `410`, nachdem sie gelöscht wurde, einen Tag nach dem Fertigwerden). Keiner dieser Aufrufe markiert etwas: `printed_ids` sind
  die Briefe in der Datei. Sind sie gedruckt, markiert `POST /letters/jobs/{number}/printed` (`mail:write` oder
  `finance:write`) genau die davon, die noch warten – nicht die Briefe, die seither in den Stapel gekommen sind –, und nur einmal
  je Datei: erneut aufgerufen antwortet es mit `changed` 0 und `already_marked` true (`marked_at` im Auftrag sagt, wann). `409`,
  solange das PDF entsteht oder wenn es fehlschlug, `422` bei Etiketten, `404`, wenn der Token nicht jeden Brief der Datei sieht.
  Die Briefe gelten als von der Person des Tokens gedruckt. Jeder Block läuft mit den Rechten des Tokens, das den Auftrag
  gestartet hat; ein inzwischen widerrufenes Token beendet ihn (`failed`). Der Stand nennt `file_available` (die Datei
  lässt sich herunterladen) und `awaits_marking` (ihre Briefe warten noch auf `/printed` – auch nachdem die Datei gelöscht wurde,
  wie der Knopf auf der Seite; das `410` des Downloads nennt dann den Aufruf).
- `GET /bad-addresses` – Adressen, die als nicht vorhanden zurückgekommen sind; `POST /bad-addresses/{number}/clear`, wenn eine
  Adresse wieder funktioniert.
- `GET /sender-profiles` – der eine Absender der Installation (Name, Absender, Antwortadresse, Name des Mailkontos).
  `POST /sender-profiles` legt ihn an, wenn es noch keinen gibt (ein zweiter wird abgelehnt);
  `PATCH /sender-profiles/{number}` (`name`, `from_name`, `from_address`, `reply_to`, `mail_account`) brauchen
  `settings:write`, weil die Maileinstellungen in der Verwaltung ein eigenes Recht sind.
- Nur in der Verwaltung: Mailkonten. Ihre Passwörter und DKIM-Schlüssel sind nie Teil einer Antwort.

### Öffentliche Formulare

Scopes `people:read` / `people:write`.

- `GET /public-forms` – die Formulare mit ihrer Adresse, wohin sie führen, `ask_address` und `min_age` (das Mindestalter).
- `GET /public-submissions` (`status` = `pending`, `done`, `declined`, `failed`) – was gesendet und bestätigt wurde.
  Antworten auf vertrauliche Fragen sind nie Teil der Antwort (`hidden` nennt sie).
- `POST /public-submissions/{number}/accept` führt eine wartende Bewerbung aus,
  `POST /public-submissions/{number}/reject` (`note`) lehnt sie ab und löscht ihre Antworten.

### Datenschutz

Lesen mit `audit:read`, Anonymisieren mit dem eigenen Scope `privacy:write`.

- `GET /consents` (`kind`, `person`) – Einwilligungen und Abmeldungen mit ihrem Nachweis.
- `GET /deletion-requests` – Personen, die die Löschung beantragt haben, mit dem, was gelöscht würde und was erhalten bliebe.
- `GET /people/{id}/export` – die Kopie der Daten einer Person und der Kinder, für die sie erziehungsberechtigt ist,
  dieselbe wie in der Verwaltung. Braucht `audit:read` und `people:read`, und `health:read`, wenn der Export
  Antworten auf vertrauliche Fragen (z. B. ein Sicherheitsblatt) oder Notfallkontakte enthält, die die Person eingetragen hat.
  Jeder Export steht im Audit-Protokoll.
- `POST /people/{id}/anonymise` mit `reason`. Das kann nicht rückgängig gemacht werden. Mit `preview` `true` wird nichts geändert, und
  die Antwort zeigt, was gelöscht würde und was erhalten bliebe. Wo die Verwaltung ablehnt – z. B. weil die Person noch eine
  Rolle hat –, lautet die Antwort `422` mit `reasons`.
- Nur in der Verwaltung: der Lauf, der alte vertrauliche Angaben nach der Aufbewahrungsfrist löscht.

### Auswertungen

- `GET /statistics` (`event`, `role` = `participants` (Voreinstellung), `all` oder eine Rolle der Veranstaltung, `groups`,
  `members_on`, `event_members`) – was die Seite *Statistik* zeigt: Altersverteilung, Altersgruppen, Teilnehmende pro Jahr, mit
  `people:read` die Mitglieder am Stichtag je Art (`members`) und mit `finance:read` Einnahmen, Ermäßigungen (auch `member`) und die Kosten (`costs` = die für die Veranstaltung gebuchten
  Aufwandszeilen, `costs_by_account` je Aufwandskonto; `null`, solange die Buchhaltung ausgeschaltet ist). Scope `events:read`.
- `GET /statistics/age-groups` (`event`, `role`, `groups`, `fields[]`) – die Mitglieder der Altersgruppen, eine Zeile je Person
  mit den gewählten Feldern (`group`, `first_name`, `last_name`, `age`, `birth_date`, `gender`, `role`; Standard: alle), als
  `headers` und `rows` – das, was *Export* auf der Seite *Statistik* enthält. Scopes `events:read` und `people:read`; wird protokolliert.
- `GET /dashboard` – die nächste Veranstaltung jeder Reihe (Anmeldungen, freie Plätze, Warteliste, Bus), was zu erledigen ist, und
  Sicherheitsblätter bestätigt und fehlend (nur Zahlen). Scope `events:read`; Zahlen zu Geld nur mit `finance:read`,
  Läufe von Automatisierungen nur mit `automations:read`.

### Automatisierungen

- `GET /automations`, `GET|PATCH /automations/{automation}` (ID oder Name) für `active`, `mode`, `trigger`, `trigger_config`,
  `config` und `name`, mit den Prüfungen des Formulars der Automatisierung.
  `trigger_config` und `config` ersetzen das gespeicherte Objekt. Die Aktion kann nicht geändert werden. `mode` ist
  `automatic` oder `confirm`; `max_items`, `approvals_needed`, `approver_roles` und der Modus `manual` gibt es nicht mehr und werden
  mit 422 beantwortet.
- In `config` sind Mailvorlagen (`template`, `steps[].template`) und das Formular der Erinnerung an das Sicherheitsblatt
  (`form`) in der Antwort IDs; eine Anfrage kann IDs oder Namen senden. Ein Schritt `invoice` bucht auf `revenue_account` und
  `cost_center` (ID oder genauer Name eines aktiven Ertragskontos und einer Kostenstelle; leer für *Sonstige Einnahmen* und deren
  Standard-Kostenstelle); die Antwort zeigt beide mit Name und ID (`revenue_account_id`, `cost_center_id`). Die Rate eines
  Rechnungslaufs (`installment`) ist ihre
  Stelle im Ratenplan der Veranstaltung, für die die Automatisierung läuft: `pos:1`, `pos:2`, `pos:3` … oder `pos:last`.
- Eigene Automatisierungen (`automations:write`): `POST /automations` mit `name` (eindeutig), `trigger` und `config`
  (`target`, `conditions`, `steps`) legt eine mit der Aktion `custom` an; sie wird ausgeschaltet angelegt, wie in der
  Verwaltung. `DELETE /automations/{automation}` löscht eine eigene Automatisierung. **Standard-Automatisierungen können nicht
  gelöscht werden** (403); schalten Sie sie stattdessen aus.
- `POST /automations/{automation}/preview` (Probelauf), `POST /automations/{automation}/run`, `GET /automation-runs`,
  `GET /automation-runs/{number}`, `POST /automation-runs/{number}/decision`. Ein Lauf nennt seine Automatisierung mit
  `automation` (ID) und `automation_name`.
- `POST /automations/{automation}/left-out/propose-again` (`automations:write`): Die Freigabe-Automatisierungen,
  die sich abgewählte Einträge merken, vergessen sie – *Abgewählte wieder vorschlagen*; die Antwort enthält `proposed_again`
  (wie viele) und die Automatisierung, deren `left_out` die gemerkten Einträge zählt ([Automatisierungen](../administration/automations.md)).

### Import, Einstellungen und Audit-Protokoll

- `GET /imports`, `POST /imports/people/preview`, `POST /imports/people/families`, `POST /imports/people`,
  `POST /imports/{number}/continue`, `POST /imports/{number}/rollback` (`import:write`). Stammdatenfelder sind Spalten `field:<interner Schlüssel, ID oder
  Name>`, z. B. `{"first_name": "Ann", "last_name": "Ash", "field:member_number": "M-0042"}`; das Token braucht das Recht,
  sie zu ändern (`people:write`, `health:write` für *Gesundheitsdaten* …), sonst ist die Zeile ein Fehler.
  **Lange Importe arbeiten in Blöcken:** `POST /imports/people` importiert so viele Zeilen, wie in die Zeitgrenze der
  Anfrage passen (etwa 20 Sekunden bei den üblichen 30), und antwortet `202` mit `"status": "running"` und `stats.done` von
  `stats.rows`; `POST /imports/{number}/continue` macht mit den nächsten Blöcken weiter (`202`, solange er läuft, `200` bei
  `"imported"`), und der Cronjob macht jede Minute von selbst weiter. `201` wie bisher, wenn alles in die erste Anfrage
  passte. Beispiel: 2.000 Personen brauchten fünf Anfragen zu je etwa 20 Sekunden. Ein Import, der mit einem Fehler stehen
  bleibt, ist `"failed"` (`stats.error`); was er importiert hat, lässt sich zurückrollen. Die noch offenen Zeilen liegen
  verschlüsselt im Import und werden mit dem letzten Block gelöscht. Jeder Block – auch mit `continue` von einem anderen Token
  oder mit dem Cronjob – läuft mit den Rechten des Tokens, der den Import gestartet hat (seine Scopes entscheiden, welche
  Stammdatenfelder er ändern darf); ein widerrufener oder abgelaufener Token beendet den Import (`"failed"`).
  **Ein Import nach dem anderen:** Solange ein Import von Personen läuft, antwortet `POST /imports/people` mit `409`,
  `"error": "import_running"`, einer Meldung und `data` = `batch`, `status`, `block`, `blocks`, `done`, `rows` des laufenden;
  MCP (`import_people`) gibt dieselbe Antwort weiter. Ein Block, der auf einen Deadlock oder einen Lock wait timeout der
  Datenbank trifft, wird bis zu dreimal neu gestartet, bevor der Import scheitert.
- `POST /person-fields/{id}/numbers` vergibt so viele Nummern, wie in die Zeitgrenze der Anfrage passen; `remaining` > 0:
  den Rest vergibt der Cronjob in den nächsten Minuten (oder noch einmal aufrufen). Das geht in Blöcken zu 100 Personen:
  4.000 Nummern etwa 9 s.
- `GET /accounting/reports/journal`: als `json`, `xlsx` oder `csv`; `format=pdf` wird abgelehnt (422), ein Jahr an Buchungen
  ist für ein PDF zu lang. Das Berichtspaket als PDF nennt statt des Journals die Zahl der Buchungen.
- `GET|PATCH /settings` (`settings:write`; `use_accounting` allein auch mit `finance:write`). `use_children` (*Kinder und Erziehungsberechtigte verwenden*) lässt sich nur
  ausschalten, solange niemand eine laufende erziehungsberechtigte Person hat, sonst `422` mit der Meldung; `use_letters` (*[Briefe per Post](../communication/letters.md) verwenden*) nur, solange kein Brief wartet. `currency` (`EUR`, `CHF`) lässt sich ändern,
  bis etwas verrechnet, bezahlt oder gebucht ist.
- `GET /audit` (`audit:read`; `category` – ein oder mehrere Schlüssel wie `finance` oder `security,privacy`, siehe
  [Datenschutz](../administration/privacy.md#das-audit-protokoll) –, `action` als Anfang, z. B. `login.`, `actor_type`, `from`, `to`). Jeder
  Eintrag hat seine `category`; nur die Kategorien, die die Person des Tokens sehen darf, werden gezeigt. Personen haben die
  Akteursart `person`.
- `GET /system/updates` (`audit:read`): der [Update-Verlauf](../administration/privacy.md), das neueste zuerst, `limit`
  1–500 (100); je mit `from`, `to`, `kind`, `status`, `started_at`, `finished_at`, `report`.

  **`from` und `to`.** Ohne Offset werden beide in der Zeitzone der Einstellungen gelesen. Ein
  **Datum allein** in `to` (`2027-08-01`) schließt **den ganzen lokalen Tag** ein – bis zur nächsten lokalen Mitternacht, wie der
  Filter der Seite *Protokoll*; mit Uhrzeit (`2027-08-01T12:00`) oder Offset (`2027-08-01T21:30:00Z`) ist `to` dieser Zeitpunkt,
  eingeschlossen. `from` als Datum beginnt um seine lokale Mitternacht. MCP `read_audit_log` ebenso.
  Beispiel in Wien (Sommer UTC+2):

  ```text
  Eintrag am 1.8.2027 23:30 lokal (21:30 UTC)        to=2027-08-01         → enthalten (vorher: nicht)
  Eintrag am 2.8.2027 00:10 lokal (1.8. 22:10 UTC)   to=2027-08-01         → nicht enthalten (anderer lokaler Tag)
  Eintrag am 1.8.2027 23:30 lokal                    to=2027-08-01T12:00   → nicht enthalten (nach 12:00 lokal)
  ```

### Webhooks über die API

Scope `settings:write` (in der Verwaltung: Administratorinnen und Administratoren).

- `GET|POST /webhooks` (`name`, `url` mit https, `events`, `active`), `PATCH /webhooks/{number}`,
  `DELETE /webhooks/{number}`.
- **Das Signatur-Geheimnis wird einmal angezeigt**: in der Antwort auf `POST /webhooks` und auf `POST /webhooks/{number}/secret`,
  das es ersetzt. Keine andere Antwort enthält es, und es kann nicht gesetzt oder gelesen werden.

### Einstellungen nur in der Verwaltung

Manche Einstellungen werden nur in der Verwaltung geändert, von einer Person, die sieht, was passiert – ein Token liest
höchstens einen Teil davon, und `PATCH /settings` (MCP `update_settings`) mit einer davon antwortet mit `422`,
`{"message": "Diese Einstellungen werden nur in der Verwaltungsoberfläche geändert: retention_iban_days.", "interface_only": ["retention_iban_days"]}`,
und speichert nichts von der Anfrage:

| Einstellung | Wo in der Verwaltung | Warum nur dort | Über die API lesbar |
|---|---|---|---|
| `retention_receipt_years` | Finanzen → Einstellungen → Aufbewahrung | löscht Belegdateien | ja |
| `retention_iban_days` | Finanzen → Einstellungen → Aufbewahrung | löscht IBAN-Kopien | ja |
| `retention_health_years`, `retention_invoice_years` | Organisation (auch Datenschutz) | löschen Gesundheitsdaten, Rechnungen anonymisierter Personen | nein |
| `retention_audit_years`, `audit_ip_days` | Organisation | löschen das Audit-Protokoll, seine IP-Adressen | nein |
| `retention_mail_years` | Organisation | löscht das Mailprotokoll | nein |
| `backup_keep`, `backup_remote_url`, `backup_remote_user` | Globale Einstellungen | löscht Sicherungen, schickt sie anderswohin | nein |
| `organisation_iban`, `organisation_bic`, `organisation_bank` | Rechnungseinstellungen | Zahlungen gingen anderswohin | nein |
| `public_url` | Globale Einstellungen | Anmeldungen und Links gingen anderswohin | nein |
| `mail_test_address` | E-Mail-Versand (Testmodus) | jede Mail ginge dorthin | nein |
| `timezone` | Globale Einstellungen | die Zeitzone aller angezeigten und eingegebenen Zeiten (gespeicherte bleiben) | nein |
| `ai_processing` | Globale Einstellungen → KI-Assistenten | die Grenze für KI-Assistenten selbst | nein |

Beispiel: Ein Token mit `settings:write` schickt `{"organisation_name": "Ferienlager Birke", "retention_receipt_years": 2}` – die
Antwort ist `422` mit `interface_only: ["retention_receipt_years"]`, und der Name bleibt, wie er war. Ohne die Frist ändert
dieselbe Anfrage den Namen.

### Nur in der Verwaltung

Eigene Benachrichtigungen (über welche Ereignisse eine Person informiert wird) gehören der angemeldeten Person, deshalb gibt es dafür
keinen Endpunkt. API-Tokens, Systemstatus, Datensicherungen und Updates gibt es absichtlich nur in der Verwaltung – und
ebenso das Sichern des Schlüssels der Installation (APP_KEY): Er öffnet jeden verschlüsselten Wert, ein Token bestätigt
nie neu, und ein Assistent würde den Schlüssel an seinen Anbieter weitergeben ([System → Schlüssel sichern](../installation/backup.md#warum-nicht-über-die-rest-api-oder-mcp)).

## Anfragen sicher wiederholen

Senden Sie bei einer schreibenden Anfrage den Header `Idempotency-Key: <your unique key>` mit. Kommt dieselbe Anfrage innerhalb von 24 Stunden noch einmal, wird sie nicht
noch einmal ausgeführt; Sie bekommen die erste Antwort mit `Idempotent-Replayed: true`. Derselbe Schlüssel mit einer anderen Anfrage wird abgelehnt (422); solange
die erste noch läuft, bekommen Sie 409.

## Öffentliche Veranstaltungen und Formulare

Ohne Token, für Ihre eigene Website: `GET /api/v1/public/events`, `GET /api/v1/public/forms/{name}` und
`POST /api/v1/public/forms/{name}`. Verfügbar sind nur Veranstaltungen mit öffentlicher Seite und aktive Formulare. Die
Veranstaltungen haben `organiser`, `series`, `series_id` und `recurrence` und lassen sich mit `?series=3,5` und `?recurrence=7`
filtern; dieselben Veranstaltungen als Kalender-Feed und als Liste zum Einbetten: [Kalender](../events/calendar.md#kalender-abonnieren). Das Absenden eines Formulars sendet nur die
Mail zur Bestätigung, und die Antwort ist für bekannte und unbekannte Adressen dieselbe. Eine Frage auf ein
Stammdatenfeld wird wie eine Frage der Art des Felds beschrieben (`text`, `number`, `date`, `choice`). Eine Auswahl hat `multiple` und
`choices` (`id`, `label`, `with_text`); die Antworten in `values` haben [dieselbe Form](#auswahl-möglichkeiten) wie oben. `GET /api/v1/public/forms/{name}` nennt auch `ask_address` und das **Mindestalter** des Formulars: `min_age` (0: alle), `asks_birth_date`, `asks_age_confirmation` und `login_url`. Wer jünger als `min_age` ist, wird mit `422`
und dem Fehler `too_young` abgelehnt – Kinder meldet ihre erziehungsberechtigte Person im Portal an (`login_url`); wo
`asks_age_confirmation` wahr ist, `age_confirmed: true` mitsenden (sonst `422`, Fehler `age_confirmed`)
([Registrierung](../events/registration.md#mindestalter-öffentlicher-formulare)).
