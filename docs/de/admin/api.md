# REST-API, MCP und Webhooks

Alles, was eine Anbindung oder ein KI-Assistent braucht, läuft über **API-Tokens**. Ein Token handelt im Namen der
Administratorin oder des Administrators, die oder der es erstellt hat, begrenzt auf die dafür gewählten **Berechtigungen (Scopes)**.
Es funktioniert nicht mehr, sobald diese Person die Rolle Administration verliert oder sich nicht mehr anmelden darf (z. B. weil
ihre Anmeldung gesperrt ist: Die Sperre widerruft alle ihre Tokens, siehe [Anmelden](login.md#notfall-sperre)).

## Was derzeit fehlt

Neue Funktionen kommen vorerst nur in die Oberfläche, damit die Entwicklung schneller vorangeht. REST und MCP folgen später; was es dort schon
gibt, bleibt nutzbar. REST und MCP bieten immer dasselbe. Gegenüber der Oberfläche fehlt derzeit:

- noch nichts – diese Liste wächst mit jeder neuen Funktion.

## API-Tokens

*Administration → API-Tokens* (Administratorinnen und Administratoren): **Token anlegen**, dann einen Namen, die Scopes und ein Ablaufdatum wählen. Das Token
(`kas_…`) wird **einmal** angezeigt – kopieren Sie es in das andere System. Widerrufen Sie Tokens, die Sie nicht mehr brauchen; die Liste zeigt, wann
jedes Token zuletzt verwendet wurde. Jeder schreibende Zugriff über die API steht im Audit-Protokoll, mit dem Token als Akteur.

| Scope | Erlaubt |
|---|---|
| `people:read` / `people:write` | Personen, Kontaktdaten, die erziehungsberechtigte Person, Mitgliedschaften, Gruppen, Mitgliedsarten und die Werte von Stammdatenfeldern lesen / anlegen und ändern; Rollen lesen; doppelte Einträge anführen / zusammenführen; öffentliche Einsendungen lesen / entscheiden; ob eine Person einen persönlichen Kalender-Link hat / ihn widerrufen; Adressetiketten als PDF (Etiketten der Briefe brauchen zusätzlich `mail:read` oder `finance:read`) |
| `events:read` / `events:write` | Veranstaltungen, Teilnehmende, Dokumente, Vorlagen, Wiederholungen, die Adressen der Kalender-Feeds, Listen, Gruppen und Zimmer, Statistik und Dashboard lesen / Veranstaltungen (inkl. Preise und Ratenplan, Absagen), Reihen, Vorlagen, Wiederholungen und Dokumente anlegen und ändern, anmelden, Teilnahmen ändern, Plätze anbieten, Gruppen und Zimmer |
| `finance:read` / `finance:write` | Rechnungen (inkl. PDF), Zahlungen, Rückzahlungen, das Rechnungsarchiv, Auslagen, die Organisationen des Adressbuchs, die Briefe zu Rechnungen und an Organisationen (inkl. PDF) lesen; die Buchhaltung lesen (Konten, Kostenstellen, Fonds, Perioden, Budgets, Buchungen, Berichte, Anzahlungen, Eingangsrechnungen, Anlagen, Zahlungsausgänge des Kontoauszugs) / Einzelrechnungen schreiben (auch an eine Organisation), Rechnungen ausstellen, senden und stornieren, Zahlungen erfassen und zuordnen, eine Zahlung auf ein anderes Konto buchen, Rückzahlungen erledigen, Auslagen eintragen, freigeben, ablehnen und auszahlen, Organisationen des Adressbuchs anlegen, ändern und löschen, diese Briefe als gedruckt markieren; buchen und stornieren, Perioden abschließen und wiedereröffnen, Budgets planen, Kontenplan, Kostenstellen, Fonds und Umlageschlüssel ändern, Anzahlungen anhalten und ins Ergebnis buchen, Eingangsrechnungen erfassen, bezahlen und stornieren, Anlagen erfassen, ausscheiden und löschen, Zahlungsausgänge des Kontoauszugs zuordnen und buchen. Geld freigeben (Auslagen freigeben und auszahlen, Eingangsrechnungen bezahlen, auch durch Buchen eines Zahlungsausgangs als ihre Zahlung) braucht zusätzlich `approvals:decide`, ebenso Anzahlungen ins Ergebnis buchen, eine Rückzahlung als erledigt markieren und zu viel Überwiesenes buchen |
| `finance:sepa` | SEPA-Dateien (pain.001) für Auszahlungen von Auslagen und Zahlungen an Lieferant:innen, in `sepa_xml`. Ohne den Scope wird die Auszahlung nur erfasst. Geben Sie ihn nur Tokens, über die ein Mensch bestimmt |
| `mail:read` / `mail:write` | Mailvorlagen und ihre Versionen, Aussendungen, das Mailprotokoll, unzustellbare Adressen, Absenderprofile und die Briefe zum Drucken (inkl. PDF) lesen / Vorlagen ändern und wiederherstellen, Aussendungen anlegen, vorbereiten und freigeben, Briefe als gedruckt markieren |
| `automations:read` | Automatisierungen und Läufe lesen, Probeläufe |
| `automations:write` | Automatisierungen ändern: aktiv, Modus, Auslöser, Einstellungen, Freigebende. Damit lässt sich eine Freigabe abschalten – geben Sie den Scope nur Tokens, über die ein Mensch bestimmt. Ein Token für KI-Assistenten braucht für Änderungen an einer Freigabe zusätzlich `approvals:decide` (REST und MCP) |
| `automations:run` | Läufe starten – **als Freigabe-Anfragen** (die Freigebenden entscheiden) |
| `approvals:decide` | Freigaben entscheiden (und Läufe direkt starten); mit `finance:write` Geld freigeben und Anzahlungen ins Ergebnis buchen; die Sonderrechte eines Tokens für KI-Assistenten (siehe [Parität](#parität-von-rest-und-mcp-sonderrechte)). Geben Sie den Scope nur Tokens, über die ein Mensch bestimmt |
| `import:write` | Personen importieren, Importe zurückrollen |
| `audit:read` | das Audit-Protokoll, Einwilligungen und Löschanfragen lesen; mit `people:read` die Daten einer Person exportieren |
| `health:read` | nur mit dem Schalter **Gesundheitsdaten** des Tokens: vertrauliche Werte von Formularen, z. B. des Sicherheitsblatts, und die vertraulichen Listen einer Veranstaltung (absichtlich getrennt; jeder Lesezugriff wird protokolliert); mit `people:read` die Notfallkontakte einer Person; die Werte von Stammdatenfeldern des Bereichs *Gesundheitsdaten* (`health:write` zum Ändern) |
| `health:write` | nur mit dem Schalter **Gesundheitsdaten**: vertrauliche Werte ändern; die Erziehungsberechtigten müssen sie im Portal bestätigen; mit `people:write` die Notfallkontakte einer Person |
| `settings:write` | Einstellungen lesen und ändern – nicht die [Einstellungen nur in der Verwaltung](#einstellungen-nur-in-der-verwaltung) (Bankdaten, Aufbewahrungsfristen …); Absenderprofile ändern; Webhooks; Stammdatenfelder anlegen, ändern und löschen |
| `roles:write` | Rollen geben und nehmen – nie die Rolle Administration. Geben Sie den Scope nur Tokens, über die ein Mensch bestimmt |
| `privacy:write` | Personen anonymisieren (kann nicht rückgängig gemacht werden). Geben Sie den Scope nur Tokens, über die ein Mensch bestimmt |
| `logins:write` | die Anmeldung einer Person sperren und die Sperre aufheben (Notfall-Aktion). Ein Token für KI-Assistenten braucht zusätzlich `approvals:decide` (REST und MCP). Geben Sie den Scope nur Tokens, über die ein Mensch bestimmt |

Die Briefe (`GET /letters`, `GET /letters/pdf`, `POST /letters/printed`, die PDFs im Hintergrund `/letters/jobs`) gehen mit
`mail:*` oder `finance:*`; nur mit `finance:*` nur die Briefe zu Rechnungen und an Organisationen. Über MCP (`list_letters`,
`mark_letters_printed`, `start_letters_pdf` …) ebenso.

Begrenzung: 120 Anfragen pro Minute und Token.

### Scopes wählen: das Raster nach Bereichen

Der Dialog zeigt die Scopes als Raster – Bereiche in Zeilen, **Lesen / Schreiben / Admin** in Spalten. Jeder Scope steht in
genau einer Zelle (ein Test sorgt dafür, dass kein neuer Scope fehlt):

| Bereich | Lesen | Schreiben | Admin |
|---|---|---|---|
| Global / Alles | jedes *Lesen* unten | jedes *Schreiben* unten | jedes *Admin* unten |
| Personen | `people:read` | `people:write`, `import:write` | `logins:write`, `privacy:write` |
| Veranstaltungen | `events:read` | `events:write` | – |
| Gesundheitsdaten | `health:read` ⚠ | `health:write` ⚠ | – |
| Kommunikation | `mail:read` | `mail:write` | – |
| Buchhaltung | `finance:read` | `finance:write` | `finance:sepa` ⚠ |
| Automationen | `automations:read` | `automations:write`, `automations:run` | `approvals:decide` |
| Administration | `audit:read` | – | `settings:write`, `roles:write` |

Regeln der Häkchen – jedes Häkchen setzt oder entfernt sofort genau diese Scopes:

- **Schreiben setzt Lesen, Admin setzt Lesen und Schreiben** desselben Bereichs. Wer *Lesen* abwählt, entfernt *Schreiben* und
  *Admin* des Bereichs; wer *Schreiben* abwählt, entfernt *Admin*.
- **Das Kästchen vor einem Bereich** setzt oder entfernt den ganzen Bereich. Es zeigt einen Strich (teilweise gesetzt), wenn nur
  einige seiner Scopes angekreuzt sind; die Spaltenkästchen ebenso.
- **Einzelrechte zeigen** unter einem Bereich listet seine Scopes mit dem, was sie erlauben; jeder lässt sich einzeln ankreuzen
  (ein einzelner Schreib- oder Admin-Scope setzt das Lesen seines Bereichs mit).
- **Global / Alles** setzt eine Spalte in allen Bereichen **außer Gesundheitsdaten und SEPA-Dateien** (⚠): `health:read`,
  `health:write` und `finance:sepa` werden nur einzeln angekreuzt, in ihrer Zeile, die einen Warnhinweis zeigt. Eine globale
  Spalte abwählen entfernt sie überall außer bei den Gesundheitsdaten.
- Das Kästchen des Bereichs *Buchhaltung* setzt Lesen und Schreiben, nie `finance:sepa`; das Kästchen von *Sicherheitsblatt /
  Gesundheitsdaten* ist die bewusste Wahl genau dieser beiden Scopes.

**Vorlagen** über dem Raster füllen die Häkchen aus (danach nach Bedarf ändern); keine enthält Gesundheitsdaten oder
SEPA-Dateien:

| Vorlage | Scopes | MCP-Schalter |
|---|---|---|
| *Nur lesen* | `people:read`, `events:read`, `finance:read`, `mail:read`, `automations:read`, `audit:read` | aus |
| *Website (öffentliche Termine und Formulare)* | `events:read` – öffentliche Termine und Formulare gehen [ohne Token](#öffentliche-veranstaltungen-und-formulare); das Token liest zusätzlich z. B. die internen Veranstaltungen | aus |
| *KI-Assistent* | `people:read`, `events:read`, `finance:read`, `mail:read`, `automations:read`, `automations:run` (Läufe nur als Freigabe-Anfrage) | an |

Unter dem Raster folgt jedem Häkchen eine **Zusammenfassung in Klartext**, z. B. für *Personen: Schreiben* und *Buchhaltung:
Schreiben*:

```text
Dieser Token darf:
• Personen: lesen, anlegen und ändern, importieren
• Buchhaltung: lesen, buchen, Rechnungen stellen, Zahlungen erfassen
Er darf keine Gesundheitsdaten sehen.
Er darf keine SEPA-Dateien erstellen.
Er darf nicht von KI-Assistenten (MCP) verwendet werden.
```

Das Token speichert wie bisher die einzelnen Scopes; die REST-API und `GET /me` bleiben gleich. Beim Erstellen ergänzt Kasmin
das Lesen jedes Bereichs mit einem Schreib- oder Admin-Scope (z. B. wird `finance:sepa` allein als `finance:read`,
`finance:sepa` gespeichert).

### Schalter eines Tokens

Neben den Scopes hat ein Token drei Schalter. Sie gehören zum Token und gelten auf jedem Weg, auf dem es verwendet wird (REST
und MCP gleich):

- **Darf von KI-Assistenten (MCP) verwendet werden** – das Token darf den MCP-Endpunkt aufrufen. Ein solches Token ist überall
  ein *Token für KI-Assistenten*: Solange *Globale Einstellungen → KI-Assistenten → KI-Verarbeitung erlaubt* auf „Keine“ steht,
  wird es auch in der REST-API abgelehnt (403); für die [Sonderrechte](#parität-von-rest-und-mcp-sonderrechte) braucht es
  `approvals:decide`; es legt nie Webhooks an und sieht nie die Begründung einer Anmeldesperre.
- **Gesundheitsdaten** – nur mit diesem Schalter zählen die Scopes `health:read` und `health:write`. Der
Dialog hat dafür kein eigenes Kästchen: Der Schalter ist genau dann an, wenn im Raster Gesundheitsdaten
  angekreuzt sind. Bei einem
  Token für KI-Assistenten außerdem nur, solange „KI-Verarbeitung erlaubt“ auf „Alle Daten“ steht. Die Liste der Tokens zeigt
  den Schalter in einer eigenen Spalte.
- **Mails erst nach Freigabe senden** – Mails und Briefe, die eine Anfrage mit dem Token auslöst, warten unter *Kommunikation →
  Mails zur Freigabe*, bis sie jemand gelesen hat ([Mail](mail.md#mails-die-ein-ki-assistent-auslöst)). Bei einem Token für
  KI-Assistenten standardmäßig an, sonst aus; in der Liste der Tokens lässt sich der Schalter später ändern. Die Antwort sagt es
  dann auch: `"mails_held": 1, "mails_held_note": "1 mail waits for an approval in Kasmin …"`. Mit `approvals:decide` kann ein
  Token Mails selbst freigeben – lassen Sie den Scope weg, wenn immer ein Mensch entscheiden soll.

```
         health:read / health:write in den Scopes?
                     │ nein ────────────────────────► keine Gesundheitsdaten
                     ▼ ja
         Schalter „Gesundheitsdaten“ an?
                     │ nein ────────────────────────► keine Gesundheitsdaten
                     ▼ ja
         Schalter „Darf von KI-Assistenten verwendet werden“ an?
          │ nein                         │ ja
          ▼                              ▼
   Gesundheitsdaten            „KI-Verarbeitung erlaubt“ = „Alle Daten“?
                                 │ ja                    │ nein
                                 ▼                       ▼
                          Gesundheitsdaten        keine Gesundheitsdaten
```

Scopes und Schalter werden beim Erstellen gewählt; um sie zu ändern, erstellen Sie ein neues Token und widerrufen das alte.
`GET /me` (MCP `whoami`) zeigt `scopes`, `mcp` und `health_data`.

## REST-API v1

Basisadresse `https://your-kasmin.example/api/v1`, Header `Authorization: Bearer kas_…`, JSON hinein und heraus.

- **Dokumentation** mit jedem Endpunkt, jedem Parameter und jeder Antwort: `https://your-kasmin.example/docs/api`
  (OpenAPI 3.1 als JSON: `/docs/api.json`; jede Version liefert außerdem `openapi.json` mit).
- Alles, was die Verwaltung kann, gibt es auch hier (siehe den [Vergleich](#vergleich-verwaltung-rest-und-mcp)
  am Ende). Ein Endpunkt ruft dieselbe Funktion auf wie die Seite. Mails, Einträge im Audit-Protokoll und Regeln sind also dieselben.
- Listen, die lang werden können (`/people`, `/events`, `/invoices`, `/payments`, `/refunds`,
  `/invoice-archive`, `/accounting/bookings`, `/automation-runs`, `/outgoing-mails`, `/public-submissions`, `/consents`), kommen in Seiten:
  `page` und `per_page` (Voreinstellung 50, höchstens 200) in der Anfrage und `meta` mit `total`, `page` und `last_page` in
  der Antwort. Sie sind nach dem Neuesten sortiert, Personen nach Namen.
- **Beträge** sind in der [Währung der Installation](invoices.md#die-währung), mit höchstens zwei Nachkommastellen, als JSON-Zahl oder als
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
  `template` einer Aussendung, `registration_form`, `membership_type`, die Mailvorlagen, das Formular und `approver_roles`
  einer Automatisierung) –, senden Sie die **ID** oder den **genauen Namen**. Groß- und Kleinschreibung sowie Leerzeichen am
  Anfang und Ende spielen keine Rolle. Eine Zahl gilt als ID; nur wenn kein Eintrag diese ID hat, als Name (für einen Namen
  wie `2027` besser die ID verwenden).
- Einen Namen, den mehrere Einträge haben, lehnt die API mit `422` und dem Hinweis ab, dass der Name nicht eindeutig ist;
  verwenden Sie dann die ID. Nichts gefunden: `404` im Pfad, `422` in einem Feld.
- Die internen Schlüssel dieser Einträge sind kein Verweis und stehen in keiner Antwort – außer in den Dateien von
  Formulardefinitionen (siehe unten) und von `kasmin:config:export`, die von einer Installation zur anderen gehen, wo die
  IDs andere sind.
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
  nichts angelegt). Beispiel: `{"first_name": "Kim", "last_name": "Ash", "country": "AT", "fields": {"Eintrittsdatum":
  "2027-03-01"}}`. Ein `membership_type` legt die Mitgliedschaft wie ein Import an, **ohne Beitrittsgebühr** (wie für Mitglieder,
  die schon früher beigetreten sind); für ein neues Mitglied, das die Gebühr schuldet, zuerst die Person anlegen und dann die
  Mitgliedschaft mit `POST /people/{id}/memberships`.
- Kontaktdaten: Jede Person hat **eine E-Mail-Adresse und eine Mobilnummer** – `email`, `mobile` in `POST /people`
  und `PATCH /people/{id}` (`null` entfernt sie), angezeigt von `GET /people/{id}` mit `email_confirmed` und den Notizen
  `notes` (auch `PATCH`). Die Adresse ist die Anmeldung genau dieser Person ([Anmelden](login.md#wer-sich-anmelden-darf)): Die
  Adresse einer anderen Person antwortet mit `422`; eine **bestätigte** Adresse ändert die Person im Portal (hier `422`;
  Administrator:innen ersetzen sie in der Verwaltung, solange die Anmeldung gesperrt ist); ein Token gibt einer Person mit einer
  Rolle für die Verwaltung (auch einer, die erst später beginnt) nie eine neue Adresse (`403`).
  Details: [Kontaktdaten und Land](../operations/contact-details.md).
- Anmeldung einer Person ([Anmelden](login.md#stand-der-anmeldung)): `GET /people/{id}/login` (`people:read`) – `may_log_in`,
  `refusal` (`locked`, `no_address` oder `too_young`; eine anonymisierte Person antwortet mit `404`), `addresses` (`address`, `confirmed`), `last_login_at`,
  `second_factor`, `locked` (`at`, `reason`, `by` oder `null`; die Begründung nicht für ein Token für KI-Assistenten), `early_login_allowed_at` und `minimum_age`.
  `POST /people/{id}/login/early` (`people:write`, `allowed` `true` oder `false`) erlaubt einem Kind die Anmeldung vor dem
  Mindestalter der Einstellungen oder nimmt sie zurück (das Kind wird überall abgemeldet); `422`, wenn die Person das Mindestalter
  erreicht hat. Die Notfall-Sperre braucht den eigenen Scope `logins:write`: `POST /people/{id}/login/lock` (`reason`, Pflicht,
  höchstens 500 Zeichen) beendet sofort alle Sitzungen, Links in Mails, Anmeldecodes, Freigabe-Links und API-Tokens der Person;
  `POST /people/{id}/login/unlock` (freiwillig `note`) hebt sie auf. Die eigene Anmeldung und die letzte Administration, die sich
  anmelden kann, werden abgelehnt (`403`), eine zweite Sperre oder ein Aufheben ohne Sperre antwortet mit `422`. Alle vier
  antworten mit der Anmeldung, wie `GET /people/{id}/login` sie zeigt.
- Die erziehungsberechtigte Person (genau eine je Kind, die anmeldet, zahlt und das Kind im Portal sieht – siehe
  [Kinder und ihre erziehungsberechtigte Person](families.md)): `GET /people/{id}/guardians` – `data` ist die erziehungsberechtigte
  Person (`id`, `name`, `since`: der Tag, ab dem sie nach einem Wechsel gilt, sonst `null`) oder `null`. `POST /people/{id}/guardians`
  (`guardian` = ID der Person) legt sie für eine Person ohne erziehungsberechtigte Person fest (`201`; `200`, wenn sie es schon ist).
  `PUT /people/{id}/guardian` (`guardian` = ID der neuen erziehungsberechtigten Person) **wechselt** sie – das macht nur die
  Verwaltung: Die bisherige Erziehungsberechtigung endet gestern, die neue gilt ab heute, die nächsten Rechnungen des Kindes gehen an
  die neue Person, ausgestellte Rechnungen bleiben; im Audit-Protokoll als *guardian.changed*. `DELETE /people/{id}/guardians/{guardian
  id}` beendet die Erziehungsberechtigung heute. `POST` und `PUT` antworten mit `422` und der Meldung, wo die Verwaltung ablehnt:
  eine zweite erziehungsberechtigte Person (`POST`, solange die Person eine hat), eine Person, die *Erziehungsberechtigung endet mit
  Alter* erreicht hat, die Person selbst oder ihr eigenes Kind – und immer, solange *Kinder und Erziehungsberechtigte verwenden* aus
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
  beendet die Mitgliedschaften mehrerer Personen zu einem Tag. Siehe [Mitgliedschaften](memberships.md).
- Mitgliedsarten: `GET|POST /membership-types`, `PATCH /membership-types/{type}` (`{type}` = ID oder Name; `name`,
  eindeutig, `validity` – das Feld *Dauer* – `year` = unbefristet oder `event` = für die Dauer einer Veranstaltung (siehe
  [Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md)), `pays_fee` – der Schalter *Mitgliedsbeitrag* –,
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
  [Mitgliedschaften](memberships.md#das-beitragsintervall) und [Beenden bei Nichtzahlung](memberships.md#beenden-bei-nichtzahlung).
- Newsletter einer Person: `GET|PUT /people/{id}/newsletter` (`subscribed`), siehe [Newsletter](newsletter.md).
- Stammdatenfelder ([Stammdatenfelder](person-fields.md)): `GET /person-fields` führt die Felder mit ihren
  Einstellungen an, mit den Scopes, die ihre Werte brauchen, und dem Platzhalter für Mails; `POST /person-fields`,
  `PATCH /person-fields/{field}` und `DELETE /person-fields/{field}` (`{field}` = ID oder Name; ein Feld mit Werten zu
  löschen braucht `"confirm": true`) brauchen `settings:write`. Die Werte einer Person: `GET /people/{id}/fields` (auch
  Teil von `GET /people/{id}` als `fields`) und `PATCH /people/{id}/fields` mit `{"values": {"Mitgliedsnummer": "M-0042",
  "Dienste": ["Küche"], "Ausweis gültig bis": "2029-05-31"}}` – alle werden zuerst geprüft, nichts wird gespeichert,
  wenn einer falsch ist; `null` leert ein Feld, das kein Pflichtfeld ist. Eine Auswahl nennen Sie mit der ID oder der Bezeichnung der
  Möglichkeit ([Auswahl: Möglichkeiten](#auswahl-möglichkeiten)). Ein Feld, dessen Bereich nicht *Personen* ist,
  braucht zusätzlich dessen Scope (*Gesundheitsdaten* → `health:read` / `health:write`, *Finanzen* → `finance:…`).
  `POST /person-fields/{field}/numbers` (`people:write`) vergibt die nächsten automatischen Nummern an `people` (IDs)
  oder an alle ohne Nummer; bei einem Datum, das sich mit der Mitgliedschaft einträgt, füllt es die leeren. `GET /people` filtert mit `field` (ID oder Name) und `field_value` (bei einer Auswahl die
  Bezeichnung oder ID einer Möglichkeit, auch einer nicht mehr angebotenen), oder `field_from` /
  `field_to` für Zahlen und Datumswerte, z. B. `?field=Erste Hilfe bis&field_to=2027-06-30`;
  mit `age_from`, `age_to` und `age_on` (Voreinstellung heute); und mit `events_min`, `events_max`, `events_series` (ID) und
  `events_kind` (`participant`, `team`) nach der Zahl vergangener Veranstaltungen – die Antwort hat dann `past_events`; und mit `newsletter` (`subscribed`, `not`, oder `only` für Personen, die
  [nur den Newsletter bekommen](newsletter.md#personen-die-nur-den-newsletter-bekommen)). `portal` (`hidden` – die
  Voreinstellung –, `visible`, `editable`) sagt, ob die Person das Feld im Portal sieht und ändert; eine automatische
  Nummer ist nie `editable` (sie wird `visible`). `auto_assign` einer automatischen Nummer ist `new`, `year_membership`
  (Voreinstellung; *erster unbefristeter Mitgliedschaft*), `any_membership` oder `manual`; bei einem Datum trägt
  `year_membership` oder `any_membership` den ersten Tag der ersten solchen Mitgliedschaft ein, solange es leer ist (Voreinstellung
  `manual`).
  `applies_to` (`all`, `groups`) mit `groups` (IDs oder Namen) macht ein Feld zu einem Feld nur für Mitglieder
  bestimmter Gruppen: `PATCH /people/{id}/fields` lehnt einen Wert für alle anderen mit 422 ab (Leeren geht), und
  `GET /people/{id}/fields` liefert ein solches Feld mit `"applies": false` und `value: null`. `section` (ID oder Name)
  stellt ein Feld unter eine Überschrift; die Feldgruppen: `GET /person-field-sections` (`people:read`),
  `POST /person-field-sections`, `PATCH|DELETE /person-field-sections/{section}` (`settings:write`; `name`, `sort`). Die festen
  Felder: `GET /person-core-fields` (`people:read`), `PATCH /person-core-fields/{key}` (`settings:write`; `name`, `sort`,
  `section`, `shown_in_admin`, `portal` visible/hidden, `required`; [Regeln](../operations/fixed-person-fields.md#die-regeln));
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
  eine andere Installation passt. Ein Feld ohne `key` ist ein neues Feld. Die elf Typen eines Felds: `text` (mit `options.multiline`
  mehrzeilig), `choice` (mit `options.multiple` mehrere), `number`, `date`, `year_since_birth`, `phone`, `email`, `repeater`, `person`,
  `consent`, `person_field`. Ein anderer Typ wird mit `422` abgelehnt. Die Spalten eines `repeater` (`options.fields`) sind eine Liste von
  Bezeichnungen oder, wie sie gelesen werden, `{"schlüssel": "Bezeichnung"}`.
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
- Rollen von Gruppen, die von Hand gepflegt werden ([Rollen über Gruppen](roles.md#rollen-über-gruppen)): `GET /groups/{number}/roles`,
  `POST /groups/{number}/roles` (`role`, `event`), `DELETE /groups/{number}/roles/{assignment}` – mit `roles:write`, ein Token für
  KI-Assistenten zusätzlich `approvals:decide`; die Rolle Administrator:in wird abgelehnt (403), Gruppen nach Regeln oder mit Warteliste antworten
  mit 422. `GET /people/{id}/roles` zeigt die Rollen über Gruppen in `via_groups`.

### Veranstaltungen und Teilnehmende

Scopes `events:read` / `events:write`.

- `GET|POST /events`, `GET|PATCH /events/{id}` mit den Feldern des Veranstaltungsformulars: Grunddaten (Titel, Termine,
  Status – auch `cancelled` –, `series_id`, `organiser` = die ID einer Person oder `null`, Anmeldezeitraum, Ort, Kontakt,
  `bus_seats`, `membership_fee`) und `roles` (`id`, `name`, `kind`, `capacity`, `reserve_places`,
  `waitlist_first`, `min_age`, `max_age`, `price`, `member_discount`, `member_discount_percent`, `event_membership_type`, `registration_form` = ID
  oder Name eines Formulars mit Fragen einer Veranstaltung …; siehe [Teilnehmerrollen](participant-roles.md#rest-api-und-mcp)).
  Überall sonst ist eine Rolle ihre ID oder ihr genauer Name in der Veranstaltung. Der Mitgliedsrabatt ist ein Betrag oder
  ein Prozentsatz: Der gesendete ersetzt den anderen (z. B. `member_discount: 5` an eine Rolle mit 10 % ergibt 5,00 und 0 %),
  `null` leert ihn.
  Ein Bus ist gebucht, sobald `bus_seats` gesetzt ist (`null`: keiner). Die Antwort hat dann `bus` mit `seats`, `riders`, `free`,
  `over` und `not_on_bus`. Ohne `registration_closes_at` schließt die Anmeldung mit dem Beginn und wandert mit; ein Ende nach dem
  Beginn wird gespeichert, und die Antwort hat einen Text in `warnings` (sonst eine leere Liste). Das Bild wird in der Verwaltung gesetzt.
- Preise und Ratenplan, in denselben Anfragen: `sibling_mode` (`none`, `staggered`, `all`), `sibling_amount`, `sibling_cap_position`, `sibling_min_children`,
  `cancellation_fee`, `cancellation_text`, `reminder_days_before` (Liste von Tagen), `prices` (Preise nach
  Alter oder Datum: `role`, `min_age`, `max_age`, `from_date`, `until_date`, `price` – die Liste ersetzt die
  gespeicherte) und `installments` (`id`, `label` = der Name, eindeutig innerhalb der Veranstaltung, `kind` = `fixed`, `rest`
  oder `member`, `amount`, `due_date`, `due_days`, `membership_type` = ID oder Name, `refundable`, `refund_until_days`,
  `confirms_place`, `paid_add_group`, `paid_remove_group`, `discounts_apply`, `revenue_account`, `cost_center`). Raten werden wie Rollen geführt: Ein Eintrag mit
  der `id` einer Rate ändert sie, ein Eintrag ohne `id` ändert die Rate mit demselben Namen oder legt eine neue an, und die Raten,
  die nicht angeführt sind, werden entfernt. Wie im Veranstaltungsformular können Preise geändert werden, während es Rechnungen gibt:
  Ausgestellte Rechnungen bleiben, wie sie sind. Eine Rate, zu der es schon Rechnungen gibt, kann nicht
  entfernt werden (422). `currency` ist die [Währung](invoices.md#die-währung) der Installation; eine Veranstaltung hat keine eigene.
- Buchhaltung: `revenue_account` / `cost_center` einer Rate sagen, worauf ihre Rechnungen gebucht werden (siehe
  [Rechnungen – Buchungen](invoices.md)). Senden Sie die ID oder den genauen Namen; `null` leert das Feld. Die Antwort hat den
  Namen und die ID (`cost_center_id`, `revenue_account_id`). Ein unbekannter Name wird abgelehnt (422). Die Veranstaltung selbst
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
  abgelehnt. Bekommt eine Reihe mit `PATCH` eine andere Kostenstelle (auch von einer Kostenstelle auf eine andere), werden
ihre Buchungszeilen mit Veranstaltung in offenen Perioden von der Kostenstelle, auf die sie gebucht hat (ihrer
  eigenen oder der Standard-Kostenstelle), auf die neue umgebucht – mit umzubuchenden Zeilen nur mit `confirm` `true`, sonst `422` mit der
  Vorschau `moved` (`lines`, `income`, `expense`, `deferred`); die Antwort nennt `moved` (`bookings`, `lines`)
  ([Buchhaltung](accounting.md#eine-reihe-bekommt-später-eine-kostenstelle)). Löschen: `GET /event-series/{number}/deletion` zeigt, was geschieht – `events`, `from` und `to` (die
  Kostenstellen), `lines`, `income`, `expense`, `deferred` –, `DELETE /event-series/{number}` löscht; beide nehmen `into` = die ID einer
  anderen Reihe, in die ihre Veranstaltungen kommen (ohne: keine Reihe, sie buchen auf die Standard-Kostenstelle). Die Buchungszeilen
  ihrer Veranstaltungen in offenen Perioden werden auf diese Kostenstelle umgebucht (Buchungen der Art `cost_center_move`),
  abgeschlossene Perioden bleiben ([Buchhaltung → Eine Reihe löschen](accounting.md#eine-reihe-löschen)). MCP
  `preview_event_series_deletion`, `delete_event_series`.
- `POST /events/{id}/cancel` sagt eine Veranstaltung ab: Kasmin hält ihre abgegrenzten Anzahlungen an;
  `deposits_into_result` = `"all"` oder eine Liste von `{real_account, cost_center}` (IDs oder Objekte einer Zeile aus
  `GET /accounting/deferrals`, die unverändert geschickt werden kann) bucht diese sofort ins Ergebnis, mit `reason` und `date` (braucht zusätzlich `finance:write` und `approvals:decide`, sonst 403); ein
  Schritt – lässt sich eine Anzahlung nicht buchen, bleibt die Veranstaltung, wie sie war.
  `confirm: true` ist Pflicht (sonst 422, die Meldung nennt die Folgen), die Angemeldeten bekommen die Nachricht
  *Absage der Veranstaltung*, außer `notify` ist `false`, und `dry_run: true` antwortet mit `registrations`, `mails`, `letters`
  und `open_invoices`, ohne etwas zu ändern. Die Antwort enthält `event`, `deposits_held`, `booking`, `mails_queued` und
  `letters_queued`. `cancel_registrations: true` storniert auch die Anmeldungen, die noch in der Veranstaltung sind,
  und die offenen Rechnungen mit einer Gutschrift (mit offenen Rechnungen zusätzlich `finance:write`, sonst 403); die Antwort nennt
  `registrations_cancelled` und `invoices_cancelled`. MCP `cancel_event`. Siehe [Kalender → Eine Veranstaltung absagen](calendar.md#eine-veranstaltung-absagen).
- `POST /events/{id}/reinstate`: Eine abgesagte Veranstaltung **findet doch statt** – die Aktion *Findet doch
  statt* der Verwaltung. `status` = der Status, den sie bekommt (`draft`, `announced`, `open`, `closed`, `running`, `finished`,
  `archived`; Standard `announced`; `cancelled` oder ein unbekannter Status: 422). Ihre Anzahlungen werden nicht mehr
  festgehalten, die Erinnerungen ihrer offenen Rechnungen und die Warteliste laufen weiter; mit der Veranstaltung stornierte
  Anmeldungen und Rechnungen bleiben storniert, und es geht **keine Mail** hinaus. Die Antwort ist die Veranstaltung; das
  Protokoll hält *event.reinstated* fest. 422, wenn die Veranstaltung nicht abgesagt ist.
  `PATCH /events/{id}` lehnt einen anderen Status für eine abgesagte Veranstaltung ab (422). MCP `reinstate_event`.
- `GET /events/{id}/participations` (`status`, `role`), `POST /events/{id}/registrations` (`person`, `role`).
- `PATCH /participations/{number}` ändert `status` oder `bus` (`true` oder `false`: hat einen Platz im Bus; `422` ohne gebuchten Bus) oder trägt eine später gegebene Zustimmung zur Mitgliedschaft für die Dauer ein (`membership_consent: true`, RL8; 422 ohne solche Mitgliedschaft oder mit Zustimmung). Mit `status` `cancelled` wird ein
  optionaler `reason` gespeichert; die Familie wird informiert, der Platz geht an die Warteliste, und Rechnungsentwürfe werden
  neu berechnet. Eine Teilnahme mit dem Status Storniert, Abgesagt, Teilgenommen oder Nicht erschienen kann nicht storniert werden.
  Auf der Warteliste: `priority` `true` mit `priority_reason` reiht die Person nach vorne, `skip_reason` nimmt sie von den Angeboten
  aus (`null`: nicht mehr). Die Antwort hat `priority` und `skipped`; die Gründe zeigt nur die Verwaltung. Ermäßigter Platz: `price` mit
  `price_reason` setzt den Preis dieses Platzes von Hand (0 = gratis, `null` = wieder der normale Preis) und braucht zusätzlich
  `finance:write`. Rechnungsentwürfe werden neu berechnet, ausgestellte bleiben. Die Antwort nennt ihn in `reduced_price` (mit
  `finance:read`). MCP: `set_reduced_place`.
- `POST /events/{id}/registrations` nimmt auch `membership_consent` (eine anderswo gegebene Zustimmung zur Mitgliedschaft für die
  Dauer, siehe [Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md)).
- Plätze anbieten ([Einzelheiten](events.md#plätze-anbieten)): `POST /events/{id}/offers` mit `people` (IDs, höchstens 200), `role`,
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
  geprüft ([Einzelheiten](calendar.md#die-veranstaltende-person)).
- Wiederkehrende Termine (V14, [Einzelheiten](calendar.md#rest-api-und-mcp)): `GET|POST /recurrences` (`event`, `frequency`,
  `interval`, `weekdays`, `monthly_by`, `month_day`, `week_of_month`, `weekday`, `until` oder `count`, `dry_run`),
  `GET|PATCH|DELETE /recurrences/{number}` (`PATCH`: `from` und die Regel – antwortet `added`, `removed`, `kept`; `DELETE`: wieder
  einzelne Veranstaltungen), `POST /recurrences/{number}/apply` (`event`, `scope` = `following` oder `all`, `fields`,
  `configuration`, `dry_run`).
- Kalender (V14, [Einzelheiten](calendar.md#kalender-feeds)): `GET /calendar` – die Adressen des öffentlichen Feeds und der
  Terminliste, für alle und je Reihe; `GET /people/{id}/calendar-link` (`people:read`) – ob die Person einen persönlichen Feed
  hat und wann er zuletzt abgerufen wurde; `DELETE /people/{id}/calendar-link` (`people:write`) beendet ihn. Die geheime Adresse
  wird nie gezeigt und nur von der Person im Portal erstellt.

### Teilnehmende übernehmen

`POST /events` mit `copy_of` nimmt auf Wunsch die Teilnehmenden mit, nach denselben Regeln wie der zweite Schritt von *Kopieren*
([Vorlagen und Kopien](event-planning.md#teilnehmende-übernehmen)):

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
  [eigenen Listen](lists.md#eigene-listen) der Organisation mit ihrer ID als Schlüssel.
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
- Die Anwesenheitsliste (`attendance`, V12, [Einzelheiten](lists.md#anwesenheitsliste-zum-unterschreiben)) nimmt `columns` (die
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
- **Mappe der Veranstaltung im Hintergrund** (`events:read` und `health:read`, [wie es funktioniert](lists.md#bis-30-kinder-sofort-mehr-im-hintergrund)):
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
  Hintergrund), siehe [Dateien über MCP](#dateien-über-mcp). Die Gesundheitsdaten darin gehen dann an den Anbieter
  des Assistenten.

### Gruppen

Scopes `people:read` / `people:write`: `GET|POST /groups`, `GET|PATCH|DELETE /groups/{number}`,
`POST /groups/{number}/members` (`person`), `DELETE /groups/{number}/members/{person}`. `parent` (ID oder genauer Name) macht eine
Gruppe zur [Untergruppe](groups.md) einer anderen, `null` zu einer eigenständigen; die Antwort hat ihre ID und den `path` (*Team ›
Küche*). Ein Kreis antwortet mit `422`. Eine Gruppe zeigt ihre `roles`; die
Mitglieder einer Gruppe mit Rollen ändert nur ein Token einer Administratorin oder eines Administrators, das zusätzlich `roles:write`
hat (ein Token für KI-Assistenten auch `approvals:decide`), sonst 403 – dasselbe gilt fürs Löschen einer solchen Gruppe. Die
Mitglieder von Regelgruppen folgen jeder Änderung sofort (auch über die API), siehe
[Gruppen](groups.md#wann-regelgruppen-neu-berechnet-werden).

`DELETE /groups/{number}` (MCP: `delete_group`): Eine Gruppe, für die Stammdatenfelder oder Personenformulare gelten,
antwortet mit **409** und diesen Feldern und Formularen, gelöscht wird nichts; `last: true` heißt, die Gruppe ist ihre einzige –
sie gelten danach für alle. Mit `confirm=true` noch einmal gesendet, wird die Gruppe gelöscht, fällt aus deren Einstellung weg,
und die Antwort (`200`) nennt sie genauso ([Gruppe löschen](groups.md#gruppe-löschen)):

```json
{"message": "The group is used by custom fields or forms …",
 "data": {"affected": {"fields": [{"id": 4, "name": "Hoodie-Größe", "last": true},
                                  {"id": 7, "name": "Messerkurs", "last": false}],
                       "forms":  [{"id": 2, "name": "Infoblatt der Veranstaltung", "last": true}]},
          "documentation": "https://www.kasmin.org/de/docs/…/admin/groups/#gruppe-löschen"}}
```

Die **Regeln** einer Gruppe (`kind` `dynamic`) stehen in `filter`, die einer eigenen Automation in `config.conditions`
([Regeln](groups.md#regeln)). Ein Block hat `match` (`all` = UND, der Standard, oder `any` = ODER) und `rules`; ein Eintrag von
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
| `newsletter` | `value` = `subscribed` (eingetragen) oder `only` ([nur Newsletter](newsletter.md#personen-die-nur-den-newsletter-bekommen)) |
| `person_field` (ein [Stammdatenfeld](person-fields.md)) | `person_field` = seine ID oder sein genauer Name; `op` = `filled`, `equals` oder `contains` (mit `field_value`; bei einer Auswahl die ID oder Bezeichnung einer Möglichkeit, die Antwort zeigt die ID), oder `range` (Zahlen und Datumswerte, mit `from`, `to` oder beidem; Datumswerte auch als `today`, `today+30`, `today-7`) |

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
  oder stattdessen `organisation` (Nummer oder genauer Name einer Organisation aus dem [Adressbuch](organisations.md);
  genau eines der beiden) – und `lines` (1 bis 50) mit `description`, `amount` und optional `revenue_account` (ID oder genauer Name eines Ertragskontos;
  Vorgabe *Sonstige Einnahmen*) und `cost_center` (ID oder genauer Name; Vorgabe die Standard-Kostenstelle des Kontos, sonst die
  Standard-Kostenstelle). Die Antwort ist der Entwurf; ausgestellt wird er mit `POST /invoices/{number}/issue`. MCP: `create_invoice`.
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
- Vorlagen für Rechnungen und Briefe ([Vorlagen](templates.md#10-rest-api-und-mcp)): `GET /document-templates`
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

Scopes `finance:read` / `finance:write`; Begriffe und Regeln stehen unter [Buchhaltung](accounting.md).

- Konten, Kostenstellen, Fonds und Perioden werden mit ihrer `id` oder ihrem genauen Namen (`name`) angegeben – Konten auch mit
  ihrer Kontonummer (`number`) –, im Pfad wie im Inhalt; jede Liste enthält beides. Ein Name, der auf zwei Einträge passt (ein
  doppelt vergebener Periodenname, ein Name, der zugleich die ID eines anderen Eintrags ist), antwortet mit `422`: Nehmen Sie dann
  die ID. Beträge sind Dezimalzahlen in der Währung der Installation. Was die Verwaltung ablehnt (eine abgeschlossene Periode, Soll
  und Haben nicht gleich, eine inaktive Kostenstelle …), antwortet mit `422` und derselben `message`.
- **Kontenplan:** `GET|POST /accounting/accounts` (Filter `type`, `money` = `bank`, `cash` oder `any`, `active`),
  `PATCH|DELETE /accounting/accounts/{id}` mit `name`, `number`, `type`, `group`, `money`, `iban`, `default_cost_center`, `active` und
  `sort` (der Platz in seiner Gruppe; der Kontenplan wird danach in Zehnerschritten neu nummeriert). Jedes Konto
  ist in einer `group` seiner Art (`{id, name}` in der Antwort); `group` (ID oder genauer Name – mit `type`, wo zwei Arten eine Gruppe
  dieses Namens haben) legt es dorthin und gibt ihm die Art der Gruppe, ein `type`, der nicht zur Gruppe passt, antwortet mit `422`;
  ein neues Konto – und ein Konto, das seine Art wechselt – braucht seine `group`: ohne sie antwortet der Aufruf
  mit `422` *Die Gruppe fehlt …* und `groups`, der Liste der Gruppen der Art (`{id, name}`) zur Auswahl. Die Liste enthält den Stand von heute, Bank- und Kassakonten auch
  die Fonds darauf und die Differenz, wie im Kasten *Bank- und Kassakonten* auf der Seite der Zahlungen. Systemkonten behalten ihre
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
  (wird umgelegt), `fund`, `sort`; eine neue ist in allen offenen Perioden aktiv), `PATCH /accounting/cost-centers/{id}` (`name`,
  `fund`, `sort`), `POST /accounting/cost-centers/{id}/kind` (`kind`, `fund`), `PUT /accounting/cost-centers/{id}/periods/{period}`
  mit `active` `true` oder `false` (die Antwort enthält `warnings`, z. B. Geld, das noch im Fonds liegt),
  `POST /accounting/cost-centers/{id}/default` macht sie zur Standard-Kostenstelle. Nachträglich einschalten (`settings:write`): `GET /accounting/cost-centers/switch-on` (Vorschau: `series` mit `create` und `cost_center`, `moves` je Reihe,
  `total`, `bookings`; `create` = IDs der Reihen, die eine Kostenstelle bekommen, ohne Angabe alle ohne) und
  `POST /accounting/cost-centers/switch-on` mit `create` (MCP `cost_centers_switch_on_preview`, `switch_on_cost_centers`), siehe
  [Buchhaltung → Kostenstellen nachträglich einschalten](accounting.md#kostenstellen-nachträglich-einschalten).
  `DELETE /accounting/cost-centers/{id}` mit
  `move_to` (die Kostenstelle, die die Buchungen bekommt) oder mit `delete_bookings` `true` und `confirm_count` – der Zahl ihrer
  Buchungen (`bookings` in der Liste) statt des Satzes, den man in der Verwaltung eintippt; löschen lassen sich nur eingegebene
  Buchungen in offenen Perioden, und vorher wird eine Datensicherung erstellt. `cannot_delete` in der Liste nennt die Gründe, warum
  eine Kostenstelle nicht gelöscht werden kann.
- **Fonds:** `GET|POST /accounting/funds` (`name`, `account` = ein Bank- oder Kassakonto, `note`, `sort`),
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
- **Budget:** `GET /accounting/periods/{id}/budgets` – je Kostenstelle `amount` (das geplante Ergebnis), `per_account` und `accounts`
  (`account`, `type`, `amount`: das Budget je Konto, wie die Erfolgsrechnung es zeigt – Erträge und Kosten positiv).
  `PUT /accounting/periods/{id}/budgets` mit `budgets`: `cost_center` (ID oder genauer Name) und `amount` setzt das geplante Ergebnis
  (ein geplanter Verlust mit Minus); mit `account` (ID, genauer Name oder Kontonummer eines Ertrags- oder Aufwandskontos) setzt es das
  Budget dieses Kontos, z. B. `{"cost_center": "Ferienlager", "account": "Verpflegung", "amount": 2000}`. `0` entfernt eines; was
  nicht angeführt ist, bleibt. Eine Kostenstelle mit Budgets je Konto hat deren Summe als geplantes Ergebnis: ein vorher eingetipptes
  wird entfernt, ein anderes mit `422` abgelehnt. Eine abgeschlossene Periode behält ihr Budget, wie sie abgeschlossen wurde: `422` (P30; zuerst
  wiedereröffnen). MCP: `get_budgets`, `save_budgets`.
  `POST /accounting/periods/{id}/budgets/copy` übernimmt das Budget der Periode davor (für die in der Periode aktiven Kostenstellen):
  es ersetzt das ganze Budget der Periode. Sofort, solange das keinen Wert überschreibt; ändern sich Werte der Periode oder fallen sie
  weg, nur mit `confirm_overwrite` `true` – ohne antwortet es mit `422`, deren Zahl (`values`) und Liste (`changes`:
  `cost_center`, `account` – `null` für ein geplantes Ergebnis –, `old`, `new` wie im Dialog, `new` `null` für einen Wert, der
  wegfällt), und nichts ändert sich, z. B. `{"message": "Das Übernehmen würde Budget-Werte der Periode 2028 überschreiben (2). …",
  "values": 2, "changes": [{"cost_center": "Verwaltung", "account": null, "old": -400, "new": -300}, {"cost_center": "Jugendgruppe",
  "account": null, "old": 100, "new": null}]}`. Die Antwort ist das Budget mit `from`, `copied`, `replaced` (die überschriebenen Werte)
  und `changes`.
  Abgelehnt (`422`) bei einer abgeschlossenen Periode, ohne Periode davor oder wenn diese kein Budget für die aktiven Kostenstellen
  hat. MCP: `copy_budgets` (fragen Sie den Menschen, bevor Sie `confirm_overwrite` senden). Solange *Budgets verwenden* aus ist
  (`use_budgets`), antworten diese drei Endpunkte und `GET /accounting/reports/budget` mit **`409`** und dem Grund, und der Bericht
  `cost_centers` hat keine Spalten Budget und Differenz; gespeicherte Budgets bleiben (siehe [Budgets verwenden](accounting.md#budgets-verwenden)).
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
  [Buchhaltung → Start der Buchhaltung](accounting.md#start-der-buchhaltung-die-eröffnung)).
- **Berichte:** `GET /accounting/reports/{report}` – `balance` (Bilanz, `date`), `income` (Erfolgsrechnung, `period`,
  `cost_center`), `cash` (Einnahmen-Ausgaben-Rechnung, `period`, `cost_center`), `assets` (Vermögensübersicht, `date`, `compare` =
  ein zweiter Tag zum Vergleich), `cost_centers` (`period`), `budget` (`period`, `cost_center`: Plan, Ist und Differenz je Konto),
  `funds` (Fondsspiegel, `period`), `ledger` (Kontoblatt, `account`, `from`, `to`), `open_items` (offene Posten, `date`),
  `payables` (offene Eingangsrechnungen, `date`), `fixed_assets` (Anlagenspiegel, `period`) oder `journal` (`period`); ohne Angabe
  gelten heute und die aktuelle Periode. Die Antwort enthält `title`, `headers` und `rows` wie auf der Seite; mit `format` `csv`, `xlsx` oder `pdf` ist sie die Datei von *Export* (protokolliert).
- **Berichtspaket für die Rechnungsprüfung:** `GET /accounting/report-pack` (`period`, sonst die aktuelle): das Deckblatt (`period`,
  `status`, `created_at`, `created_by`, `figures` – Einnahmen, Ausgaben, Überschuss, Ergebnis, Geldbestand am Anfang und am Ende,
  Reinvermögen, Buchungen – und `checks`, die alle 0 sein müssen) und alle Berichte des Pakets in `reports`; mit `format` `pdf` das
  PDF der Verwaltung. Jedes Paket wird protokolliert (`accounting.report_pack_created`).
- **Export für die Steuerberatung:** `GET /accounting/journal-export` (`period` oder `from` und `to`; `layout` = `kasmin` oder
  `bmd_datev`; `names` = `true` für Namen von Personen und die Notizen der Zeilen, sonst öffentliche IDs): die CSV-Datei der
  Verwaltung, mit `format` `json` ihre `headers` und `rows`. Die Aufbauten beschreibt [Buchhaltung](accounting.md#export-für-die-steuerberatung).
  Jeder Export wird protokolliert (`accounting.journal_exported`).
- **Buchhaltung verwenden:** `use_accounting` in `GET|PATCH /settings` (`settings:write`, MCP `update_settings`; eine Anfrage,
  die nur `use_accounting` ändert, geht auch mit `finance:write`, wie Kassier:innen den Schalter auf der Seite
  *Finanzen → Einstellungen* umlegen): `false` = nur
  Rechnungen (siehe [Buchhaltung → Buchhaltung verwenden](accounting.md#buchhaltung-verwenden--oder-nur-rechnungen)); ausschalten nur,
  solange nichts gebucht ist und keine Auslage oder Eingangsrechnung offen ist, sonst `422` mit dem Grund. Solange sie aus ist,
  antworten alle Endpunkte unter `/accounting/` und die der Auslagen und `POST /payments/{id}/book-elsewhere`
  mit **`409`** und dem Grund (MCP: der Fehler `HTTP 409`); Rechnungen, Zahlungen, Rückzahlungen und das Rechnungsarchiv gehen wie
  gewohnt.
- **Schalter:** `use_expenses` und `use_balance_sheet` (Anlagen und Abgrenzungen) sind in einer neuen Installation aus; dann antworten
  ihre Endpunkte mit `409`. Ausschalten geht nur, solange nichts davon offen ist (`422` mit dem Grund). `use_cost_centers`, `use_funds`,
  `use_budgets` und `use_account_numbers` (alle auch mit `finance:write`; aus,
  bleiben die Kontonummern gespeichert, werden aber nicht angezeigt) in `GET|PATCH /settings` (`settings:write`, MCP
  `update_settings`), mit den Regeln der globalen Einstellungen (`use_cost_centers` `true` antwortet mit `422`, solange eine
  Reihe keine Kostenstelle hat oder eine Buchungszeile umzubuchen wäre – einschalten mit `POST /accounting/cost-centers/switch-on`;
  `use_budgets` lässt sich immer ändern; mit altem und neuem Wert im
  Änderungsprotokoll); dort auch `expense_four_eyes` (Freigabe von Auslagen durch eine zweite Person), einschaltbar nur, solange
  mindestens zwei Personen freigeben können – sonst `422` mit dem Grund (siehe [Auslagen](expenses.md#freigabe-durch-eine-zweite-person-vier-augen-prinzip)).
- **Aufbewahrung:** `retention_receipt_years` und `retention_iban_days` (`null` = unbegrenzt aufbewahrt) stehen in
  `GET /settings` (MCP `get_settings`) – nur zum Lesen. Geändert werden sie nur in der Verwaltung
  ([Aufbewahrung](accounting.md#aufbewahrung-von-belegen-und-iban-kopien)); `PATCH /settings` damit antwortet mit `422`
  (siehe [Einstellungen nur in der Verwaltung](#einstellungen-nur-in-der-verwaltung)).
- **Belegdatei** einer Buchung: `GET /accounting/bookings/{id}/receipt` (Foto oder PDF, wie hochgeladen; protokolliert als
  `journal.receipt_viewed`; 404 ohne Datei oder nach ihrer Aufbewahrungsfrist). Die Buchung sagt `has_receipt_file` und,
  sobald die Datei nach der Aufbewahrungsfrist gelöscht wurde, `receipt_file_deleted_at`.

Beispiel: `POST /accounting/bookings` mit `{"date": "2027-03-01", "text": "Einkauf", "lines": [{"account": "Verpflegung", "debit": 30},
{"account": "Material", "debit": 12.5}, {"account": "Kasse", "credit": 42.5}]}`.

### Auslagen

Scopes `finance:read` / `finance:write`. Siehe [Auslagen](expenses.md). IBANs erscheinen nur maskiert.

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
- `POST /expense-claims/pay` mit `claims` (IDs), `account` (ID oder `bank` / `cash`), `date`, `per_person` und `way`: `sepa` (von einem Bankkonto, die Antwort enthält die SEPA-Datei in `sepa_xml`; braucht `finance:sepa`, ohne den Scope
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
  zugeordnet; braucht `approvals:decide` ([Fehler korrigieren](correcting-mistakes.md)).

Beispiel: `POST /expense-claims/pay` mit `{"claims": [12, 13], "account": "bank", "date": "2027-07-20"}`.

### Lieferant:innen und Eingangsrechnungen

Scopes `finance:read` / `finance:write`. Siehe [Eingangsrechnungen](supplier-invoices.md). Lieferant:innen werden mit ID oder
genauem Namen angesprochen; IBANs erscheinen nur maskiert.

- Lieferant:innen sind Einträge im Adressbuch (auch ohne Buchhaltung; siehe [Adressbuch](organisations.md)):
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

Scopes `finance:read` / `finance:write`. Siehe [Anlagen und Abschreibungen](fixed-assets.md).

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

Scopes `finance:read` / `finance:write`. Siehe [Buchhaltung → Anzahlungen für spätere Veranstaltungen](accounting.md#anzahlungen-für-spätere-veranstaltungen).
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

Scopes `finance:read` / `finance:write`. Siehe [Bankabgleich](bank-reconciliation.md). Der Auszug kommt über die Verwaltung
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
  (`{template}` = ID oder Name). Eine Vorlage hat einen Text: `subject`, `html` und optional `text`. Eine neue hat einen `name` und eine
  `group` (`general` – die Vorgabe –, `newsletter`, `event`, `form`, `registration`, `invoice`, `membership`): worum es geht und welche
  Platzhalter sie hat; ein anderer Platzhalter wird abgelehnt (`422`).
- **Texte sind einzelne Werte.** Namen, Bezeichnungen und Texte (Formulare mit ihren Feldern und Auswahlmöglichkeiten, Mitgliedsarten,
  Automatisierungen, Bezeichnungen von Raten, Stornobedingungen, Mailvorlagen) sind einfache Zeichenketten.
- Versionen: `GET /mail-templates/{template}/versions` und `POST /mail-templates/{template}/versions/{version}/restore`.
  Das Wiederherstellen erzeugt eine neue Version; nichts geht verloren.
- Newsletter ([Newsletter](newsletter.md)): `GET /newsletter`, `PATCH /newsletter` (`settings:write`: `enabled`, `form`, `ask`),
  `GET /newsletter/subscribers`; eine Aussendung mit `"newsletter": true` geht nur an Eingetragene.
- `GET|POST /mailings` (`template` = ID oder Name der Vorlage; `combine` = `or` (Standard) oder `and` für Gruppen und
  Veranstaltung, `by_email` und `by_post` (Standard beide `true`, mindestens einer; ein Newsletter nur per E-Mail),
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
- Mails, die auf eine Freigabe warten ([Mail](mail.md#mails-die-ein-ki-assistent-auslöst)): `GET /held-mails` (die ältesten zuerst,
  mit dem `token`, das sie ausgelöst hat, und in `changed_since`, was sich seither geändert hat), `POST /held-mails/{id}/approve` und
  `POST /held-mails/{id}/discard` (beide brauchen zusätzlich `approvals:decide`; `409`, wenn schon jemand entschieden hat).
- Briefe für Personen ohne E-Mail ([Briefe](letters.md); `mail:*` oder `finance:*`): `GET /letters` (`status` =
  `print` (Vorgabe), `printed`, `held`, `all`) – der Druckstapel mit der Anschrift, mit der jeder Brief gedruckt wird;
  `GET /letters/pdf` (`ids`, Vorgabe alle wartenden) – ein PDF fürs Fensterkuvert, markiert nichts; `POST /letters/printed`
  (`ids`, `printed` true/false) markiert sie als gedruckt oder legt sie zurück. `GET /labels` (`people:read`: `people` = öffentliche
  IDs, `group` oder `letters` = true; `layout` = `3x8`, `3x7`, `2x8`, `2x7`; `start`) – Adressetiketten als PDF. Das Mailprotokoll
  listet Briefe mit dem Status `print` oder `printed`; `postal_mail` einer Person schaltet sie ein.
- Briefe-PDF im Hintergrund ([Briefe](letters.md#2a-mehr-als-40-briefe-im-hintergrund)):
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
  `config`, `approver_roles`, `approvals_needed`, `max_items` und `name`, mit den Prüfungen des Formulars der Automatisierung.
  `trigger_config` und `config` ersetzen das gespeicherte Objekt. Die Aktion kann nicht geändert werden. `approver_roles` sind
  IDs von Rollen (in einer Anfrage IDs oder Namen); `approver_roles_default` ist `true`, solange keine Freigebenden gespeichert
  sind: `approver_roles` zeigt dann die voreingestellten Rollen. Eine leere Liste für `approver_roles` stellt die Voreinstellung
  wieder her.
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
  (wie viele) und die Automatisierung, deren `left_out` die gemerkten Einträge zählt ([Automatisierungen](automations.md)).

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
- `GET /accounting/reports/journal?format=pdf`: ein langes Journal kommt in Teilen nach Datum (etwa 12.000 gedruckte
  Zeilen, etwa 3.000 Buchungen, je PDF): `part` (ab 1) wählt einen, der Header `X-Journal-Parts` sagt, wie viele. Das
  Berichtspaket als PDF nennt dann die Teile statt des Journals.
- `GET|PATCH /settings` (`settings:write`; `use_accounting` allein auch mit `finance:write`). `use_children` (*Kinder und Erziehungsberechtigte verwenden*) lässt sich nur
  ausschalten, solange niemand eine laufende erziehungsberechtigte Person hat, sonst `422` mit der Meldung; `use_letters` (*[Briefe per Post](letters.md) verwenden*) nur, solange kein Brief wartet. `currency` (`EUR`, `CHF`) lässt sich ändern,
  bis etwas verrechnet, bezahlt oder gebucht ist.
- `GET /audit` (`audit:read`; `category` – ein oder mehrere Schlüssel wie `finance` oder `security,privacy`, siehe
  [Datenschutz](privacy.md#kategorien-des-protokolls) –, `action` als Anfang, z. B. `login.`, `actor_type`, `from`, `to`). Jeder
  Eintrag hat seine `category`; nur die Kategorien, die die Person des Tokens sehen darf, werden gezeigt. Personen haben die
  Akteursart `person`.
- `GET /system/updates` (`audit:read`): der [Update-Verlauf](../operations/update-history.md), das neueste zuerst, `limit`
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
nie neu, und ein Assistent würde den Schlüssel an seinen Anbieter weitergeben ([System → Schlüssel sichern](system.md#warum-nicht-über-die-rest-api-oder-mcp)).

## Anfragen sicher wiederholen

Senden Sie bei einer schreibenden Anfrage den Header `Idempotency-Key: <your unique key>` mit. Kommt dieselbe Anfrage innerhalb von 24 Stunden noch einmal, wird sie nicht
noch einmal ausgeführt; Sie bekommen die erste Antwort mit `Idempotent-Replayed: true`. Derselbe Schlüssel mit einer anderen Anfrage wird abgelehnt (422); solange
die erste noch läuft, bekommen Sie 409.

## Öffentliche Veranstaltungen und Formulare

Ohne Token, für Ihre eigene Website: `GET /api/v1/public/events`, `GET /api/v1/public/forms/{name}` und
`POST /api/v1/public/forms/{name}`. Verfügbar sind nur Veranstaltungen mit öffentlicher Seite und aktive Formulare. Die
Veranstaltungen haben `organiser`, `series`, `series_id` und `recurrence` und lassen sich mit `?series=3,5` und `?recurrence=7`
filtern; dieselben Veranstaltungen als Kalender-Feed und als Liste zum Einbetten: [Kalender](calendar.md#kalender-feeds). Das Absenden eines Formulars sendet nur die
Mail zur Bestätigung, und die Antwort ist für bekannte und unbekannte Adressen dieselbe. Eine Frage auf ein
Stammdatenfeld wird wie eine Frage der Art des Felds beschrieben (`text`, `number`, `date`, `choice`). Eine Auswahl hat `multiple` und
`choices` (`id`, `label`, `with_text`); die Antworten in `values` haben [dieselbe Form](#auswahl-möglichkeiten) wie oben. `GET /api/v1/public/forms/{name}` nennt auch `ask_address` und das **Mindestalter** des Formulars: `min_age` (0: alle), `asks_birth_date`, `asks_age_confirmation` und `login_url`. Wer jünger als `min_age` ist, wird mit `422`
und dem Fehler `too_young` abgelehnt – Kinder meldet ihre erziehungsberechtigte Person im Portal an (`login_url`); wo
`asks_age_confirmation` wahr ist, `age_confirmed: true` mitsenden (sonst `422`, Fehler `age_confirmed`)
([Registrierung](registration.md#mindestalter-öffentlicher-formulare)).

## MCP für KI-Assistenten

Kasmin hat einen eingebauten MCP-Server (Model Context Protocol, Streamable HTTP) unter `https://your-kasmin.example/mcp`.
Er bietet die REST-API als Tools an, mit demselben Token und denselben Scopes. Ein Tool ruft den REST-Endpunkt auf. Es gelten also dieselben
Prüfungen, und das Audit-Protokoll zeigt die Änderung mit „mcp“. Jeder Endpunkt für die Verwaltung hat genau ein Tool
(die Teilnahme hat mehrere, z. B. für Status und Bus); ein Test geht die Routen der API durch und schlägt fehl, wenn eine
vergessen wurde (`tests/Feature/Api/McpParityTest.php`). Tools nennen Mitgliedsarten, Rollen, Formulare, Mailvorlagen und
Automatisierungen über ihre ID oder ihren genauen Namen, wie die REST-API (`automation`, `template`, `type`, `form`, `role`).

| Bereich | Tools | Scopes |
|---|---|---|
| Token | `whoami` | – |
| Personen | `search_people`, `get_person` / `create_person`, `update_person` | `people:read` / `people:write` |
| Kontaktdaten (`email`, `mobile`, `notes` der Person) | `get_person` / `update_person` | `people:read` / `people:write` |
| Anmeldung einer Person | `get_login` / `set_early_login` / `lock_login`, `unlock_login` | `people:read` / `people:write` / `logins:write` **und** `approvals:decide` |
| Die erziehungsberechtigte Person (die auch zahlt) | `list_guardians` / `add_guardian`, `change_guardian`, `end_guardianship` | `people:read` / `people:write` |
| Notfallkontakte | `get_emergency_contacts` / `save_emergency_contacts` | `people:read` und `health:read` / `people:write` und `health:write` (mit dem Schalter *Gesundheitsdaten*; ein Token für KI-Assistenten nur mit „Alle Daten“) |
| Mitgliedschaften | `list_membership_types`, `list_memberships` / `create_membership_type`, `update_membership_type`, `add_membership`, `update_membership`, `delete_membership`, `end_memberships` | `people:read` / `people:write` |
| Stammdatenfelder | `list_person_fields`, `list_person_field_sections`, `list_person_core_fields`, `update_person_core_field` (`settings:write`), `get_person_field_values` / `set_person_field_values`, `assign_person_numbers` / `create_person_field`, `update_person_field`, `delete_person_field`, `create_person_field_section`, `update_person_field_section`, `delete_person_field_section` | `people:read` / `people:write` / `settings:write` (Felder des Bereichs *Gesundheitsdaten*: `health:read`, `health:write` mit dem Schalter *Gesundheitsdaten*) |
| Rollen | `list_roles`, `list_person_roles`, `list_group_roles` / `assign_role`, `remove_role`, `assign_group_role`, `remove_group_role` | `people:read` / `roles:write` **und** `approvals:decide` |
| Doppelte Einträge | `list_duplicates` / `merge_duplicates`, `dismiss_duplicate` | `people:read` / `people:write` |
| Gruppen | `list_groups`, `get_group` / `create_group`, `update_group`, `add_group_member`, `remove_group_member` | `people:read` / `people:write` |
| Veranstaltungen | `list_events`, `get_event`, `get_event_schedule` / `create_event`, `update_event` (das ganze Veranstaltungsformular: Bus, Preise, Ratenplan) | `events:read` / `events:write` |
| Veranstaltungsreihen und Vorlagen | `list_event_series`, `list_event_templates` / `create_event_series`, `update_event_series`, `preview_event_series_deletion`, `delete_event_series`, `cancel_event`, `create_event_template`, `update_event_template`, `delete_event_template` | `events:read` / `events:write` |
| Wiederkehrende Termine | `list_recurrences`, `get_recurrence` / `create_recurrence`, `update_recurrence`, `apply_to_recurrence`, `delete_recurrence` | `events:read` / `events:write` |
| Kalender | `get_calendar_addresses` / `get_calendar_link` / `revoke_calendar_link` | `events:read` / `people:read` / `people:write` |
| Dokumente der Veranstaltungen | `list_event_documents`, `download_event_document` / `delete_event_document` | `events:read` / `events:write` |
| Teilnehmende und Plätze | `list_participants` / `register_participant`, `update_participation_status`, `set_participation_bus`, `offer_places`, `assign_reserve_place`, `release_reserve_places` / `set_reduced_place` | `events:read` / `events:write` / `events:write` **und** `finance:write` |
| Gruppen, Zimmer, Dienste einer Veranstaltung | `list_divisions` / `create_division`, `delete_division`, `propose_division`, `move_division_member`, `add_division_unit`, `update_division_unit`, `delete_division_unit` | `events:read` / `events:write` |
| Listen und Auswertungen | `list_own_lists`, `create_own_list`, `update_own_list`, `delete_own_list` (die letzten drei: `settings:write`), `list_event_lists`, `get_event_list`, `export_event_list` (die Datei: PDF, XLSX oder CSV), `get_statistics`, `get_age_group_members`, `get_dashboard` | `events:read` (vertrauliche Listen: `health:read`; Geld: `finance:read`; Mitglieder der Altersgruppen: `people:read`) |
| Mappe der Veranstaltung | `download_event_folder` (sofort, bis 30 Teilnehmende oder eine Person), `start_event_folder_job`, `get_event_folder_job`, `continue_event_folder_job`, `download_event_folder_job` | `events:read` und `health:read` |
| Rechnungen | `list_invoices`, `get_invoice`, `download_invoice_pdf`, `list_document_templates`, `get_document_template`, `preview_document_template` / `create_invoice`, `record_payment`, `issue_invoice`, `send_invoice`, `cancel_invoice` | `finance:read` / `finance:write` |
| Zahlungen, Rückzahlungen, Archiv | `list_payments`, `list_refunds`, `list_archived_invoices` / `import_bank_statement`, `assign_payment`, `book_payment_elsewhere`, `ignore_payment`, `mark_refund_done`, `keep_refund_as_credit` | `finance:read` / `finance:write` |
| Buchhaltung: Kontenplan mit Gruppen, Eröffnungsbilanz, Kostenstellen, Fonds | `list_accounts`, `list_account_groups`, `get_opening_balance`, `list_cost_centers`, `list_funds` / `create_account`, `update_account`, `delete_account`, `create_account_group`, `update_account_group`, `delete_account_group`, `set_opening_balance` (zuerst mit `preview`), `create_cost_center`, `update_cost_center`, `change_cost_center_kind`, `set_cost_center_active`, `make_default_cost_center`, `delete_cost_center`, `create_fund`, `update_fund`, `transfer_between_funds`, `delete_fund` | `finance:read` / `finance:write` |
| Buchhaltung: Perioden, Schlüssel, Budgets, Abschluss | `list_periods`, `check_booking_date`, `get_allocation_keys`, `get_budgets`, `close_period_preview` / `create_period`, `update_period`, `save_allocation_key`, `save_budgets`, `copy_budgets`, `close_period`, `reopen_period` | `finance:read` / `finance:write` |
| Buchhaltung: Buchungen, Berichte | `list_bookings`, `get_booking`, `download_receipt` (die Belegdatei), `get_report`, `get_report_pack`, `export_journal` / `create_booking`, `reverse_booking`, `book_documents` | `finance:read` / `finance:write` |
| Auslagen | `list_expense_claims` / `create_expense_claim`, `approve_expense_claim`, `cancel_expense_claim_approval`, `reject_expense_claim`, `donate_expense_claim`, `pay_expense_claims`, `return_expense_payout`, `cancel_cash_payout` | `finance:read` / `finance:write` (Geld freigeben: auch `approvals:decide`; SEPA-Datei: auch `finance:sepa`) |
| Adressbuch (Lieferant:innen und Kund:innen), Eingangsrechnungen | `list_organisations`, `get_organisation`, `list_supplier_invoices` / `create_organisation`, `update_organisation`, `delete_organisation`, `create_supplier_invoice`, `pay_supplier_invoice`, `pay_supplier_invoices`, `cancel_supplier_invoice`, `reverse_supplier_payment` | `finance:read` / `finance:write` (Geld freigeben: auch `approvals:decide`; SEPA-Datei: auch `finance:sepa`) |
| Anlagen | `list_fixed_assets` / `create_fixed_asset`, `update_fixed_asset`, `delete_fixed_asset`, `dispose_fixed_asset`, `undo_asset_disposal` | `finance:read` / `finance:write` |
| Anzahlungen für spätere Veranstaltungen | `list_deferrals` / `hold_deferrals`, `write_off_deferrals` | `finance:read` / `finance:write` (ins Ergebnis buchen: zusätzlich `approvals:decide`) |
| Kostenstellen nachträglich einschalten | `cost_centers_switch_on_preview` / `switch_on_cost_centers` | `settings:write` |
| Zahlungsausgänge des Kontoauszugs | `list_outgoing_payments`, `list_outgoing_payment_candidates`, `list_payouts_not_on_statement` / `match_outgoing_payment`, `book_outgoing_payment`, `ignore_outgoing_payment`, `reset_outgoing_payment`, `rematch_outgoing_payments` | `finance:read` / `finance:write` |
| Automatisierungen | `list_automations`, `get_automation`, `preview_automation`, `list_approvals`, `get_automation_run` / `create_automation`, `update_automation`, `delete_automation` / `request_automation_run` / `decide_approval` | `automations:read` / `automations:write` / `automations:run` / `approvals:decide` |
| Importe | `import_preview`, `suggest_import_families`, `import_people`, `continue_import`, `list_imports`, `rollback_import` | `import:write` |
| Formulare | `list_forms`, `get_form_definition`, `get_person_forms`, `get_person_form` / `update_person_form` / `save_form_definition` | `people:read` / `people:write` / `settings:write` (vertrauliche Antworten: `health:read`, `health:write`) |
| Öffentliche Formulare | `list_public_forms`, `list_public_submissions` / `accept_public_submission`, `reject_public_submission` | `people:read` / `people:write` |
| Mailvorlagen | `list_mail_templates`, `get_mail_template`, `preview_mail_template`, `list_mail_template_versions` / `create_mail_template`, `update_mail_template`, `restore_mail_template_version` | `mail:read` / `mail:write` |
| Aussendungen | `list_mailings`, `get_mailing` / `create_mailing`, `update_mailing`, `delete_mailing`, `add_mailing_file`, `remove_mailing_file`, `prepare_mailing`, `request_mailing_release` | `mail:read` / `mail:write` |
| Newsletter | `get_newsletter`, `list_newsletter_subscribers`, `get_person_newsletter` / `set_person_newsletter` / `update_newsletter` | `people:read` / `people:write` / `settings:write` |
| Mailprotokoll, Absenderprofile | `list_outgoing_mails`, `list_bad_addresses`, `list_sender_profiles` / `clear_bad_address` / `create_sender_profile`, `update_sender_profile` | `mail:read` / `mail:write` / `settings:write` |
| Mails, die auf eine Freigabe warten | `list_held_mails` / `approve_held_mail`, `discard_held_mail` | `mail:read` / `mail:write` **und** `approvals:decide` |
| Briefe für Personen ohne E-Mail | `list_letters`, `download_letters_part` (`GET /letters/pdf`), `download_labels` (`GET /labels`, `people:read`) / `mark_letters_printed` | `mail:read` oder `finance:read` / `mail:write` oder `finance:write` (nur mit `finance:*` nur die Briefe zu Rechnungen und an Organisationen) |
| Briefe-PDF im Hintergrund | `start_letters_pdf`, `get_letters_pdf`, `continue_letters_pdf`, `download_letters_pdf` (die Datei als eingebettete Ressource, höchstens 8 MB – größere über REST; das PDF mit Namen, Anschriften und Rechnungen geht dann an den Anbieter des Assistenten) / `mark_letters_pdf_printed` (die Briefe der Datei, einmal) | `mail:read` oder `finance:read` (Etiketten zusätzlich `people:read`) / `mail:write` oder `finance:write` |
| Datenschutz | `list_consents`, `list_deletion_requests`, `list_update_history` / `export_person_data` / `anonymise_person` | `audit:read` / `audit:read` und `people:read` / `privacy:write` |
| Einstellungen, Webhooks | `get_settings`, `update_settings`, `list_webhooks`, `update_webhook`, `delete_webhook` | `settings:write` (`update_settings` nur mit `use_accounting`: auch `finance:write`) |
| Audit-Protokoll | `read_audit_log` | `audit:read` |

Tools, die nur lesen, sind als nur lesend gekennzeichnet. Tools, die löschen, nicht rückgängig gemacht werden können oder Mails an Familien senden, sind als
destruktiv gekennzeichnet. So kann ein MCP-Client nachfragen, bevor er sie aufruft. Optionale Felder werden mit `clear` über ihren Namen geleert.

Absichtlich nicht über MCP verfügbar:

- **Eine Datei hochladen**: Ein Dokument einer Veranstaltung oder einen Beleg fügen Sie in der Verwaltung oder über REST hinzu
  (ein Tool-Aufruf überträgt nur JSON).
- **Die Dateien der Berichte der Buchhaltung**, des Berichtspakets und des Exports für die Steuerberatung: `get_report`,
  `get_report_pack` und `export_journal` antworten mit den Tabellen.
- **Einen Webhook anlegen, ein neues Signatur-Geheimnis, eine neue Adresse eines Webhooks**: Das Geheimnis wird einmal angezeigt und gehört
  der Person, die das empfangende System einrichtet, und ein Assistent darf Daten der Organisation nicht an eine
  Adresse seiner Wahl senden. Ein Token für KI-Assistenten wird dafür auch in der REST-API abgelehnt. `update_webhook` benennt
  einen Webhook um, ändert die Ereignisse und schaltet ihn ein oder aus.
- Die [Einstellungen nur in der Verwaltung](#einstellungen-nur-in-der-verwaltung) (Bankdaten, Aufbewahrungsfristen,
  öffentliche Adresse, Mail-Testmodus, die KI-Einstellung selbst), API-Tokens und die eigenen Einstellungen einer
  Person für Benachrichtigungen.
- **Die geheime Adresse eines persönlichen Kalender-Feeds**: Nur die Person erstellt sie im Portal; `get_calendar_link` sagt, ob es
  eine gibt, `revoke_calendar_link` beendet sie.

### Dateien über MCP

Jede Datei der REST-API gibt es auch über MCP, mit **genau den Rechten von
REST**: Das Tool reicht den Aufruf mit demselben Token weiter, und die API entscheidet – Berechtigungen, der Schalter
*Gesundheitsdaten*, die KI-Einstellung der Organisation, welche Briefe ein Token sieht. Eine Ablehnung ist
dieselbe (`HTTP 403: …`), und was REST ins Protokoll schreibt, schreibt es für das Tool ebenso, mit „mcp“ als Akteur
(`list.exported`, `event_folder.exported`, `journal.receipt_viewed`).

**Jeder Download wird protokolliert.** Dazu gehören das PDF einer Rechnung (`invoice.pdf_downloaded`, mit
ihrer Nummer), das Dokument einer Veranstaltung (`event.document_downloaded`, mit Veranstaltung und Titel), das Briefe-PDF sofort
(`letters.pdf_downloaded`, mit der Zahl der Briefe und dem Teil) und das PDF aus dem Hintergrund (`letters.pdf_downloaded` oder, bei
Adressetiketten, `labels.pdf_downloaded`, mit dem Auftrag und seinen Seiten) – auf beiden Wegen, mit `channel` `api` oder `mcp`
und dem Token als Akteur; ohne Namen, Adressen oder Beträge. Über MCP geht die Datei an den Anbieter des KI-Assistenten, das
Protokoll zeigt also, wer welche Datei wohin geholt hat. Ein abgelehnter Download (Berechtigung, Rechte) schreibt nichts. Beispiel:
Ein Assistent holt die Rechnung `2027-0042` →

```text
Audit-Protokoll  05.12.2027 10:14  MCP-Token „Assistent“ (für Ada Admin)  invoice.pdf_downloaded  Rechnung 2027-0042
                 Details: Nummer 2027-0042, Kanal mcp
```

**Auch in der Verwaltung.** Dieselben Downloads in der Verwaltung werden mit **denselben Aktionen** und `channel`
`admin` protokolliert, mit der angemeldeten Person als Akteur – so beantwortet das Protokoll „Wer hatte die Rechnung 2027-0042?“
für jeden Weg, nicht nur für Tokens:

| Download in der Verwaltung | Aktion | Details |
|---|---|---|
| *Rechnungen → PDF* | `invoice.pdf_downloaded` | Nummer |
| *Rechnungsarchiv → PDF* | `invoice_archive.downloaded` (wie bisher) | Nummer |
| ein Dokument einer Veranstaltung, von jemandem, der die Veranstaltung in der Verwaltung hat | `event.document_downloaded` | Veranstaltung, Titel |
| *Zu drucken → PDF herunterladen* (bis 40 Briefe sofort) | `letters.pdf_downloaded` | Zahl der Briefe, Teil 1 |
| das PDF der Briefe oder Etiketten aus dem Hintergrund – aus der Liste der Aufträge oder sofort mit dem Klick, der seinen letzten Block machte | `letters.pdf_downloaded` / `labels.pdf_downloaded` | Auftrag, Seiten |
| Adressetiketten sofort (Briefe, eine Gruppe, Personen) | `labels.printed` (wie bisher) | Zahl der Adressen, Format |

```text
Audit-Protokoll  05.12.2027 10:20  Ada Admin  invoice.pdf_downloaded  Rechnung 2027-0042
                 Details: Nummer 2027-0042, Kanal admin
```

Nicht protokolliert: ein Dokument einer Veranstaltung, das jemand von der **öffentlichen Seite** der Veranstaltung lädt (es ist
öffentlich), und Dokumente und Rechnungen, die Teilnehmende und Erziehungsberechtigte im **Portal** holen – das sind ihre eigenen
Daten (das Portal protokolliert die Rechnung wie bisher als `invoice.downloaded`). Namen, Adressen und Beträge werden nicht
geschrieben, wie bei REST und MCP.

| Datei | Tool | REST | Berechtigungen |
|---|---|---|---|
| Dokument einer Veranstaltung | `download_event_document` | `GET /event-documents/{id}/download` | `events:read` |
| PDF einer Rechnung | `download_invoice_pdf` | `GET /invoices/{id}/pdf` | `finance:read` |
| PDF einer Vorlage (Beispieldaten oder eine echte Rechnung) | `preview_document_template` | `GET /document-templates/{id}/preview` | `finance:read` |
| Liste einer Veranstaltung als PDF, XLSX oder CSV | `export_event_list` | `GET /events/{id}/lists/{key}/export` | `events:read` (vertrauliche Listen: `health:read`) |
| Mappe der Veranstaltung sofort | `download_event_folder` | `GET /events/{id}/folder` | `events:read` und `health:read` |
| Mappe der Veranstaltung aus dem Hintergrund | `download_event_folder_job` | `GET /event-folder/jobs/{id}/download` | `events:read` und `health:read` |
| Belegdatei einer Buchung (auch von Eingangsrechnungen und Auslagen) | `download_receipt` | `GET /accounting/bookings/{id}/receipt` | `finance:read` |
| Briefe-PDF sofort (Teile zu 40) | `download_letters_part` | `GET /letters/pdf` | `mail:read` oder `finance:read` |
| Briefe-PDF oder Etiketten aus dem Hintergrund | `download_letters_pdf` | `GET /letters/jobs/{id}/download` | `mail:read` oder `finance:read` |
| Adressetiketten | `download_labels` | `GET /labels` | `people:read` (Etiketten der Briefe: zusätzlich `mail:read` oder `finance:read`) |

**Die Antwort.** Das Ergebnis des Tools hat zwei Teile: zuerst einen Text mit den Daten der Datei, dann die Datei selbst als
*eingebettete Ressource* von MCP (Inhaltstyp `resource`, Teil jeder Protokollversion, die der Server spricht: 2025-06-18,
2025-11-25 und 2026-07-28). Ihre `uri` ist die Adresse derselben Datei in der REST-API. Eine CSV kommt als Text (ohne die
Markierung für Tabellenprogramme am Anfang), jede andere Datei als Base64 (`blob`). Die Kopfzeilen der Briefe und Etiketten
kommen mit (`letters_total`, `letters_parts`, `labels_total`, `labels_parts`, `labels_missing`). Beispiel:

```text
export_event_list {"id": "ev_7Kq2", "key": "bus", "format": "csv"}
→ content[0] text:     {"data": {"file_name": "Ferienlager-2027-Bus.csv", "content_type": "text/csv", "size": 1840,
                        "encoding": "text", "uri": "https://ihr-kasmin.example/api/v1/events/ev_7Kq2/lists/bus/export?format=csv"}}
→ content[1] resource: {"uri": "…/lists/bus/export?format=csv", "mimeType": "text/csv", "text": "Name;Haltestelle;…"}

download_invoice_pdf {"id": 812}
→ content[0] text:     {"data": {"file_name": "rechnung-2027-0042.pdf", "content_type": "application/pdf", "size": 48213,
                        "encoding": "base64", "uri": "https://ihr-kasmin.example/api/v1/invoices/812/pdf"}}
→ content[1] resource: {"uri": "…/invoices/812/pdf", "mimeType": "application/pdf", "blob": "JVBERi0xLjQK…"}
```

Wie der Assistent die Datei zeigt, hängt vom MCP-Client ab: Viele geben ein PDF oder ein Bild an das Modell weiter oder bieten
es zum Speichern an; ein Client, der eingebettete Ressourcen nicht kennt, zeigt nur den Text.

**Höchstens 8 MB.** Die Datei, ihr Base64 und das JSON der Antwort liegen gleichzeitig im Speicher – im ungünstigsten Fall
etwa das Fünffache der Datei. 8 MB bleiben damit in den 128 MB eines kleinen Webhostings (gemessen: ein Dokument von 8 MB über
MCP bringt den Prozess auf etwa 42 MB). Eine größere Datei wird abgelehnt, **bevor** sie in den Speicher gelesen wird – eine
Datei von der Platte nach ihrer Größe, eine gestreamte (Dokumente, Belege) in Stücken zu 64 KB, die verworfen werden, sobald
sie zu groß ist –, mit der Größe und der REST-Adresse, die sie streamt:

```text
download_event_document {"id": 31}
→ Fehler: "The file has 9.6 MB, more than MCP hands over (8.0 MB): download it via REST
           (GET https://ihr-kasmin.example/api/v1/event-documents/31/download) or in the admin interface."
```

Die hochgeladenen Dateien sind ohnehin kleiner: Dokumente einer Veranstaltung und Belege bis 10 MB, das Briefe-PDF in Teilen
zu 40 Briefen (etwa 2 MB), Etiketten in Teilen zu 200.

**Datenschutz: Die Datei geht an den Anbieter des Assistenten.** Alles in einer Datei – Namen, Anschriften, Beträge und in der
Mappe der Veranstaltung und den vertraulichen Listen Gesundheitsdaten – geht über den Assistenten an seinen Anbieter, so
wie die Zeilen von `get_event_list`. Die Regeln für Gesundheitsdaten gelten unverändert: Die Mappe der Veranstaltung und die vertraulichen
Listen brauchen `health:read`, den Schalter *Gesundheitsdaten* des Tokens **und** die Einstellung
*KI-Verarbeitung* = *Alle Daten*; mit *Nicht vertrauliche Daten* werden sie abgelehnt (für ein Token für KI-Assistenten auch
über REST), mit *Keine KI-Verarbeitung* ist MCP geschlossen. Ein Dokument einer Veranstaltung oder ein Beleg kann alles
enthalten, was hochgeladen wurde – Kasmin schaut nicht hinein: Geben Sie dem Token `events:read` oder `finance:read` nur, wenn
das in Ordnung ist. Die Beschreibungen der Tools sagen dem Assistenten, eine Datei nur herunterzuladen, wenn der Mensch sie
haben will.

### Was ein Assistent nicht kann

Die folgenden Grenzen gehören zum **Token**, nicht zu MCP: Ein Token mit dem Schalter *Darf von KI-Assistenten verwendet
werden* trifft sie in der REST-API genauso (siehe [Parität](#parität-von-rest-und-mcp-sonderrechte)).

**Ein Assistent kann eine Freigabe nicht abschalten.** `automations:write` allein erlaubt, mit `update_automation`
den Namen, den Auslöser und die Einstellungen einer Automatisierung zu ändern und sie ein- oder auszuschalten. Ein Token für
KI-Assistenten ohne `approvals:decide` wird abgelehnt (403), wenn es versucht,

- zu ändern, wer wann freigibt: `mode`, `max_items`, `approvals_needed` oder `approver_roles` – auch bei einer neuen
  Automatisierung: `create_automation` ohne diese Felder legt eine Automatisierung an, die ausgeschaltet ist und vor jedem Lauf
  die Freigebenden fragt (Modus *confirm*). Eine eigene Automatisierung zu löschen und neu anzulegen ist daher kein
  Weg an einer Freigabe vorbei;
- den Auslöser oder die Einstellungen einer Automatisierung im Modus *automatic* zu ändern (sie läuft ohne Freigabe) oder
  eine solche Automatisierung einzuschalten. Ausschalten und Umbenennen bleiben möglich;
- die Einstellung `mailing_approval_above` (ab wie vielen Mails eine Aussendung eine Freigabe braucht) oder
  `expense_four_eyes` (Freigabe von Auslagen durch eine zweite Person) mit `update_settings` zu ändern;
- eine Rolle zu geben oder zu nehmen (`assign_role`, `remove_role`, `assign_group_role`, `remove_group_role`, Mitglieder einer
  Gruppe mit Rollen): Eine Rolle kann jemanden zur Freigabe berechtigen oder die Verwaltung öffnen. Die Tools werden nur mit
  `roles:write` **und** `approvals:decide` angeboten. Die Rolle *administrator* kann mit einem Token nie gegeben oder genommen werden;
- einer Lieferant:in oder einer Person eine IBAN oder eine andere zu geben (`create_organisation`, `update_organisation`,
  `create_expense_claim` und `merge_duplicates`, wenn die Person, die bleibt, die IBAN des doppelten Eintrags übernimmt): Die IBAN entscheidet, wohin Geld geht;
- eine Anmeldung zu sperren oder die Sperre aufzuheben (`lock_login`, `unlock_login`): Ein Assistent darf niemanden von sich aus
  aussperren. Die zwei Tools werden nur mit `logins:write` **und** `approvals:decide` angeboten, und der Assistent wird angewiesen,
  nur auf ausdrücklichen Wunsch eines Menschen zu handeln.

Ein Token für KI-Assistenten legt außerdem keinen Webhook an, gibt keinem eine neue Adresse oder ein neues Geheimnis und sieht die
Begründung einer Anmeldesperre nicht (Freitext einer Administratorin oder eines Administrators).

**Geld wird nur mit `approvals:decide` freigegeben** – bei jedem Token: `approve_expense_claim` (und die Freigabe zurücknehmen, `cancel_expense_claim_approval`),
`pay_expense_claims` (und eine Barauszahlung stornieren, `cancel_cash_payout`) und `pay_supplier_invoice(s)` werden nur mit `finance:write` **und** `approvals:decide` angeboten und
erlaubt; `book_outgoing_payment` mit `kind` `supplier_invoice`, `expense_claims`, `refund` oder `overpaid` braucht den Scope ebenso,
ebenso `mark_refund_done`; Anzahlungen ins Ergebnis
zu buchen ist ebenfalls eine Entscheidung über Geld: `write_off_deferrals` wird nur damit angeboten, und `cancel_event` mit
`deposits_into_result` braucht ihn. **SEPA-Dateien brauchen
`finance:sepa`**, den ein Mensch einem Token beim Erstellen gibt: Ohne den Scope erfasst `pay_expense_claims` von einem Bankkonto nur die
Auszahlung als *bereits überwiesen* (ein Tag bis heute), und `way` `sepa` wird abgelehnt (403), ebenso
`pay_supplier_invoice(s)` mit `sepa`. Der Assistent wird angewiesen, eine Datei nur auf ausdrücklichen Wunsch des Menschen zu
erstellen. Eine zurückgekommene Auszahlung zurückbuchen (`return_expense_payout`) und einen Eingang ignorieren
(`ignore_payment`) geben kein Geld frei und brauchen nur `finance:write`, wie `reverse_supplier_payment` und
`ignore_outgoing_payment`; eine Auslage, die nach einem Rückläufer wieder freigegeben ist, braucht für die neue Auszahlung
`approvals:decide`.

**Gesundheitsdaten folgen dem Token und der Einstellung „KI-Verarbeitung erlaubt“.** `health:read` und
`health:write` zählen nur mit dem Schalter *Gesundheitsdaten* des Tokens, bei einem Token für KI-Assistenten
außerdem nur, solange die Einstellung auf „Alle Daten“ steht. Sonst

- lehnt `get_event_list` die vertraulichen Listen ab (Notfallkontakte, Änderungen, eigene Listen mit Gesundheitsdaten), und `list_event_lists` nennt sie nicht;
- werden `get_emergency_contacts` und `save_emergency_contacts` abgelehnt;
- werden `start_event_folder_job`, `get_event_folder_job`, `continue_event_folder_job`, `download_event_folder_job` und
  `download_event_folder` nicht angeboten, `export_event_list` lehnt die vertraulichen Listen ab, und eine Mappe der Veranstaltung, die
  ein Assistent gestartet hat, scheitert beim nächsten Block;
- lässt `get_person_form` die Antworten auf vertrauliche Fragen weg (ihre Felder stehen in `hidden`), und
  `update_person_form` lehnt es ab, sie zu schreiben;
- wird `export_person_data` abgelehnt, wenn der Export Antworten auf vertrauliche Fragen oder Notfallkontakte
  enthält, die die Person eingetragen hat;
- zeigt `list_public_submissions` nie Antworten auf vertrauliche Fragen, bei jeder Einstellung.

Mit dem Schalter und „Alle Daten“ zählen die Scopes, und jeder Lesezugriff auf vertrauliche Daten steht im Audit-Protokoll.

**Die Buchhaltung fragt zweimal.** `reopen_period` wird ohne `confirm` `true` abgelehnt und nennt die Perioden, die mitgeöffnet
würden; `delete_cost_center` löscht Buchungen nur mit `confirm_count`, der Zahl dieser Buchungen. Der Assistent soll dem Menschen
`close_period_preview` vor `close_period` und die Zeilen vor `create_booking` zeigen; `close_period`, `reopen_period`,
`reverse_booking` und die Tools zum Löschen sind als destruktiv markiert.

**Was nicht rückgängig gemacht werden kann, braucht einen eigenen Scope und einen Menschen.** `anonymise_person` braucht `privacy:write`
(nichts anderes schließt es ein), und der Assistent wird angewiesen, es zuerst mit `preview` aufzurufen und erst nach der
Freigabe durch einen Menschen zu handeln; dasselbe gilt für `merge_duplicates`, `cancel_invoice`, `issue_invoice` und die Tools, die
löschen.

Voraussetzungen:

1. *Administration → Globale Einstellungen → KI-Assistenten*: **KI-Verarbeitung erlaubt** darf nicht auf „Keine“ stehen (mit
   „Keine“ wird ein Token für KI-Assistenten auch in der REST-API abgelehnt). Mit „Nicht vertrauliche Daten“ bleiben
   Gesundheitsdaten für es gesperrt, auch mit dem Scope `health:read` und dem Schalter *Gesundheitsdaten*.
   Erlauben Sie nur, was Ihre Datenschutzerklärung und ein Vertrag zur Auftragsverarbeitung mit dem KI-Anbieter abdecken.
2. Ein Token, bei dem **Darf von KI-Assistenten (MCP) verwendet werden** eingeschaltet ist, und nur mit den Scopes, die der Assistent braucht
   (und dem Schalter *Gesundheitsdaten* nur, wenn er sie lesen muss).
   Der Assistent sieht nur die Tools, die seine Scopes erlauben.

Beispiel für die Konfiguration eines MCP-Clients (das genaue Format hängt vom Client ab):

```json
{
  "mcpServers": {
    "kasmin": {
      "type": "http",
      "url": "https://your-kasmin.example/mcp",
      "headers": { "Authorization": "Bearer kas_…" }
    }
  }
}
```

Empfehlung: Geben Sie einem KI-Assistenten `automations:run`, aber nicht `approvals:decide` – er kann Läufe vorbereiten, die
Freigebenden entscheiden per E-Mail – und lassen Sie *Mails erst nach Freigabe senden* an: Dann verlässt keine Mail Kasmin, die
niemand gelesen hat. Geben Sie ihm `automations:write` nur, wenn er Automatisierungen einrichten soll; ohne
`approvals:decide` bleiben die Freigaben, wie sie sind, und es wird kein Geld freigegeben. Geben Sie `finance:write`, `finance:sepa`, `privacy:write`, `settings:write`,
`roles:write` und `logins:write` nur für die jeweilige Aufgabe und mit einem Ablaufdatum: Damit kann ein Assistent ohne eine zweite
Person Rechnungen ausstellen und stornieren, Personen anonymisieren, Einstellungen ändern und Anmeldungen sperren.


## Parität von REST und MCP: Sonderrechte

Ein Token entscheidet auf beiden Wegen gleich: Jede Prüfung sitzt in der REST-API und hängt am **Token** – an
seinen Scopes und seinen Schaltern –, nie daran, ob die Anfrage über MCP kam. Ein MCP-Tool reicht den Aufruf nur durch:

```
 KI-Assistent ──tools/call──► MCP-Endpunkt /mcp ──► Tool (reicht durch, prüft nichts)
                                                      │ dasselbe Token, für das Audit-Protokoll als „mcp“ markiert
 Anbindung ──────────────────────────────────────────► REST-API /api/v1 ──► Prüfungen: Scopes, Schalter des Tokens
                                                                              │
                                                  dieselbe Antwort: 200 / 403 / 422 … mit derselben Meldung
```

Das Tool macht aus einer Ablehnung einen Fehler mit Status und Antwort, z. B. `HTTP 403: {"message":"A token for AI assistants
needs the scope approvals:decide to give or take roles."}` – dieselbe Meldung, die die REST-API demselben Token gibt. Der Weg zeigt
sich nur im Audit-Protokoll (Akteurtyp `mcp` oder `api`). Ein Test (`tests/Feature/Api/RestMcpParityTest.php`) ruft jedes Tool
über MCP auf, schickt die REST-Anfrage, die das Tool gemacht hat, mit demselben Token noch einmal direkt und vergleicht Status
und Grund – neue Tools sind ohne Änderung dabei. Außerdem liest er jede Datei der Anwendung: Nur das Audit-Protokoll darf fragen,
auf welchem Weg eine Anfrage kam, und ein Tool enthält keine eigene Prüfung.

Was mehr braucht als den Scope des Bereichs:

| Aktion | Scopes für jedes Token | Zusätzlich für ein Token für KI-Assistenten |
|---|---|---|
| Auslage freigeben, Auslagen auszahlen, Eingangsrechnungen bezahlen (auch durch Buchen eines Zahlungsausgangs des Kontoauszugs als ihre Zahlung) | `finance:write` **und** `approvals:decide` | – |
| Die Freigabe einer Auslage zurücknehmen (`cancel_expense_claim_approval`), eine Barauszahlung stornieren (`cancel_cash_payout`) – dieselbe Regel wie Freigeben und Auszahlen | `finance:write` **und** `approvals:decide` | – |
| Auslagen als bereits überwiesen oder bar auszahlen (`way` `transferred` / `cash`; ohne `finance:sepa` und ohne `way` wird eine Auszahlung vom Bankkonto als bereits überwiesen erfasst) | `finance:write` **und** `approvals:decide` | – |
| SEPA-Datei (`sepa_xml`) einer Auszahlung oder Zahlung an Lieferant:innen (`way` `sepa`, `sepa` true) | `finance:write`, `approvals:decide` **und** `finance:sepa` (ohne den Scope `403`) | – |
| Zurückgekommene Auszahlung zurückbuchen, Eingang ignorieren – geben kein Geld frei | `finance:write` | – |
| Eine Rückzahlung als erledigt markieren (`POST /refunds/{id}/done`, `mark_refund_done`, oder ein Zahlungsausgang als `refund` gebucht), zu viel Überwiesenes buchen (ein Zahlungsausgang als `overpaid` gebucht) – Geld ging hinaus | `finance:write` **und** `approvals:decide` | – |
| Anzahlungen ins Ergebnis buchen: beim Absagen einer Veranstaltung (`POST /events/{id}/cancel` mit `deposits_into_result`, MCP `cancel_event`) oder auf der Seite *Anzahlungen* (`POST /accounting/deferrals/{event}/write-off`, MCP `write_off_deferrals`) – eine Entscheidung über Geld, endgültig | `events:write` (Absagen), `finance:write` **und** `approvals:decide` (Absagen ohne Anzahlungen: `events:write`) | – |
| Kostenstellen nachträglich einschalten (`GET\|POST /accounting/cost-centers/switch-on`, MCP `cost_centers_switch_on_preview`, `switch_on_cost_centers`) – eine globale Einstellung; bucht Zeilen um, kein Geld | `settings:write` (nicht `finance:write`) | – |
| Reihe mit `into` löschen (`GET /event-series/{id}/deletion`, `DELETE /event-series/{id}`, MCP `preview_event_series_deletion`, `delete_event_series`) – bucht Zeilen auf die neue Kostenstelle um, kein Geld | `events:write` | – |
| Gesundheitsdaten lesen oder ändern | `health:read` / `health:write` **und** der Schalter *Gesundheitsdaten* | „KI-Verarbeitung erlaubt“ = „Alle Daten“ |
| Schalter „Buchhaltung verwenden“ | `settings:write` **oder** `finance:write` | – |
| Rollen geben oder nehmen (auch über eine Gruppe mit Rollen) | `roles:write` | `approvals:decide` |
| Anmeldung sperren, Sperre aufheben | `logins:write` | `approvals:decide` |
| Lieferant:in oder Person eine IBAN oder eine andere geben | `finance:write` (Zusammenführen: `people:write`) | `approvals:decide` |
| Ändern, wer eine Automatisierung freigibt, oder eine, die ohne Freigabe läuft | `automations:write` | `approvals:decide` |
| `mailing_approval_above`, `expense_four_eyes` ändern | `settings:write` | `approvals:decide` |
| Eine wartende Mail freigeben oder verwerfen (`POST /held-mails/{id}/approve`, MCP `approve_held_mail`) | `mail:write` **und** `approvals:decide` | – |
| Webhook anlegen, neue Adresse oder neues Geheimnis | `settings:write` | nicht möglich |
| Begründung einer Anmeldesperre lesen | `people:read` (im Audit-Protokoll: `audit:read`) | nicht gezeigt (`null`, auch im Audit-Protokoll) |
| Das Token überhaupt verwenden | – | „KI-Verarbeitung erlaubt“ nicht „Keine“ |
| Aufbewahrungsfristen und die anderen [Einstellungen nur in der Verwaltung](#einstellungen-nur-in-der-verwaltung) | lesen: `settings:write` (Aufbewahrung von Belegen und IBAN-Kopien) | – |

Beispiel: Die Kassier:in erstellt das Token *Assistent* mit `finance:read`, `finance:write` und dem Schalter *Darf von
KI-Assistenten verwendet werden*. Der Assistent darf für Kim eine Auslage über 61,70 € eintragen (`create_expense_claim`, 201),
aber `approve_expense_claim` wird nicht angeboten, und eine Anbindung, die dasselbe Token für
`POST /expense-claims/12/approve` verwendet, bekommt `403` *„Releasing money needs the scope approvals:decide in addition to
finance:write: approving an expense claim.“* Die Kassier:in gibt in der Verwaltung frei oder erstellt für eine Anbindung, über die
ein Mensch bestimmt, ein zweites Token mit `approvals:decide`. Soll diese Anbindung auch die SEPA-Datei der Auszahlung bekommen,
braucht ihr Token `finance:sepa`; ohne den Scope erfasst `POST /expense-claims/pay` vom Bankkonto nur die Auszahlung (als
bereits überwiesen, ein Tag bis heute) – das passt, wenn das Geld im Online-Banking schon überwiesen wurde.

## Webhooks

*Administration → Webhooks* (Administratorinnen und Administratoren): Kasmin ruft Ihre HTTPS-Adresse auf, wenn etwas passiert. Ereignisse:
`participation.created`, `participation.status_changed`, `person.created`, `invoice.issued`, `invoice.paid`,
`payment.received`, `form.confirmed`, `automation.approval_requested`, `automation.run_finished`, `import.finished`.

Jeder Aufruf ist ein `POST` mit JSON (`event`, `occurred_at`, `data`, `delivery`) und den Headern `X-Kasmin-Event`,
`X-Kasmin-Delivery`, `X-Kasmin-Timestamp` und `X-Kasmin-Signature: sha256=<HMAC-SHA256 of "timestamp.body" with
the secret>`. Prüfen Sie die Signatur und lehnen Sie alte Zeitstempel ab (z. B. älter als 5 Minuten):

```php
$expected = 'sha256='.hash_hmac('sha256', $_SERVER['HTTP_X_KASMIN_TIMESTAMP'].'.'.$body, $secret);
$valid = hash_equals($expected, $_SERVER['HTTP_X_KASMIN_SIGNATURE'])
    && abs(time() - (int) $_SERVER['HTTP_X_KASMIN_TIMESTAMP']) < 300;
```

Antworten Sie mit einem Status 2xx. Fehlgeschlagene Zustellungen werden nach 1, 5, 30, 120 und 720 Minuten wiederholt; das Protokoll der Zustellungen
zeigt jeden Versuch und erlaubt, erneut zu senden. Die Inhalte enthalten keine Gesundheitsdaten.

## Vorlagen und Automatisierungen als Dateien

```
php artisan kasmin:config:export kasmin-config.json         # templates and automations
php artisan kasmin:config:import kasmin-config.json --dry-run
php artisan kasmin:config:import kasmin-config.json [--update]
```

Der Import legt an, was fehlt, und lässt bestehende Einträge in Ruhe, außer `--update` ist angegeben (Vorlagen bekommen dann eine
neue Version). Vorlagen werden zuerst in der abgeschotteten Umgebung für Vorlagen geprüft; importierte Automatisierungen sind ausgeschaltet.
Die Datei ordnet Vorlagen und Automatisierungen über ihren internen Schlüssel zu, der bei den Standard-Einträgen in jeder
Installation gleich ist und in der Verwaltung nie angezeigt wird.

## Vergleich: Verwaltung, REST und MCP

Legende: ja / teils / nein / entfällt (absichtlich nur in der Verwaltung). MCP-Tools rufen die REST-API auf, MCP kann also nie mehr
als REST; was REST anbietet und MCP absichtlich nicht (Dateien, Geheimnisse von Webhooks), steht im Abschnitt zu MCP.

| Bereich | Browser | REST | MCP | Lücke |
|---|---|---|---|---|
| Personen: suchen, lesen, anlegen, ändern | ja | ja | ja | – |
| Kontaktdaten, die erziehungsberechtigte Person | ja | ja | ja | – |
| Anmeldung einer Person: Stand, frühe Anmeldung eines Kindes, Notfall-Sperre | ja | ja (Sperre mit `logins:write`; Sperren und Aufheben: ein Token für KI-Assistenten braucht zusätzlich approvals:decide) | ja (wie REST) | – |
| Erziehungsberechtigte Person wechseln, Adresse, Notfallkontakte | ja | ja (Notfallkontakte brauchen health:read) | ja (wie REST; ein Token für KI-Assistenten nur mit „Alle Daten“) | – |
| Doppelte Einträge: anführen, zusammenführen, als verschieden markieren | ja | ja | ja | – |
| Mitgliedschaften einer Person (Art zuweisen) | ja | ja | ja | – |
| Mitgliedschaft für die Dauer einer Veranstaltung (Art je Rolle, Zustimmung), Mitgliedsrabatt einer Rolle | ja | ja | ja | – |
| Mitgliedsarten | ja | ja | ja | – |
| Stammdatenfelder: Felder, Werte, Filter, automatische Nummern | ja | ja | ja | – |
| Schlüssel der Installation sichern | ja | nein | nein | n/a: bewusst nur in der Verwaltung (siehe [System](system.md#warum-nicht-über-die-rest-api-oder-mcp)) |
| Rollen: anführen, einer Person zuweisen | ja | ja (nicht die Rolle Administration; ein Token für KI-Assistenten braucht zusätzlich approvals:decide) | ja (wie REST) | – |
| Rollen von Gruppen (nicht Administration) | ja | ja (ein Token für KI-Assistenten braucht zusätzlich approvals:decide) | ja (wie REST) | – |
| Newsletter: Einstellungen, Eingetragene, Person eintragen | ja | ja | ja | – |
| Gruppen, Mitglieder | ja | ja | ja | – |
| Warteliste einer Gruppe | ja | nein | nein | beide |
| Veranstaltungsreihen, Veranstaltungsvorlagen | ja | ja | ja | – |
| Veranstaltende Person, Recht „eigene Veranstaltungen anlegen“ | ja | ja (ein Token ist Administrator:in: jede Person) | ja | der Schalter einer Rolle nur in der Verwaltung, wie alle ihre Rechte |
| Wiederkehrende Termine: wiederholen, für mehrere Termine ändern, neue Regel, einzelne Veranstaltungen | ja | ja | ja | – |
| Kalender-Feeds, Terminliste für Websites | ja | ja (Adressen; der persönliche Link: Stand und beenden) | ja (wie REST) | n/a: die persönliche Adresse erstellt nur die Person im Portal |
| Veranstaltungen: Grunddaten, Rollen | ja | ja | ja | – |
| Veranstaltungen: absagen, findet doch statt | ja | ja (`POST /events/{id}/cancel` mit den Anzahlungen; `POST /events/{id}/reinstate`; ein `PATCH /events/{id}` des Status nach oder von `cancelled` wird abgelehnt) | ja (`cancel_event`, `reinstate_event`) | – |
| Veranstaltungen: Sitzplätze im Bus | ja | ja | ja | – |
| Veranstaltungen: Preise, Raten, Dokumente | ja | ja (Bild in der Verwaltung) | teils (Dokumente: anführen, herunterladen und löschen) | MCP: Dokumente hochladen |
| Anmeldung, Teilnehmende, Bus | ja | ja | ja | – |
| Angebote, Reserveplätze, Vorrang und Überspringen auf der Warteliste | ja | ja (die Gründe werden nur geschrieben, nicht gelesen) | ja (wie REST) | – |
| Gruppen, Zimmer, Dienste einer Veranstaltung | ja | ja | ja | – |
| Listen einer Veranstaltung (Teilnehmende, Anwesenheitsliste, Bus, Küche …) | ja | ja (JSON und Dateien; Gesundheitslisten brauchen health:read) | ja (JSON und Dateien; Gesundheitslisten wie REST, ein Token für KI-Assistenten nur mit „Alle Daten“) | – |
| Teilnahmebestätigung (PDF) | ja | nein | nein | REST |
| Formulare: Definition | ja | ja | ja | – |
| Formulare: Antworten einer Person | ja | ja | ja (vertrauliche Antworten wie REST, ein Token für KI-Assistenten nur mit „Alle Daten“) | – |
| Öffentliche Formulare und ihre Einsendungen | ja | teils (lesen, annehmen, ablehnen) | teils (wie REST) | REST und MCP: ein öffentliches Formular anlegen und ändern |
| Rechnungen: anführen, lesen, PDF, Zahlung erfassen | ja | ja | ja | – |
| Rechnungen: ausstellen, senden, stornieren/Gutschrift, Einzelrechnung | ja | ja | ja | – |
| Ermäßigter Platz | ja | ja (braucht zusätzlich `finance:write`) | ja (wie REST) | – |
| Rechnungen an Organisationen des Adressbuchs (Einzelrechnung, ihre Rechnungen und Guthaben) | ja | ja | ja | – |
| Zahlungen: anführen, Bankimport, zuordnen | ja | teils (anführen, Bankimport, zuordnen) | teils (wie REST; Bankimport als CSV) | REST und MCP: aufteilen, ein Guthaben verwenden |
| Rückzahlungen, Guthaben | ja | ja | ja | – |
| Rechnungsarchiv | ja | ja (lesen; Import in der Verwaltung) | ja (lesen) | – |
| Buchhaltung: Kontenplan, Kostenstellen, Fonds, Umbuchungen zwischen Fonds | ja | ja | ja | – |
| Buchhaltung: Perioden, Umlageschlüssel, Abschluss, Wiedereröffnen | ja | ja | ja | – |
| Buchhaltung: Buchungen (eingeben, stornieren), Journal | ja | ja (Belegdatei als Download) | ja (Belegdatei bis 8 MB) | MCP: einen Beleg hochladen |
| Buchhaltung: Bank- und Kassakonten, Berichte | ja | ja (JSON, CSV, XLSX, PDF) | ja (Tabelle) | n/a für MCP: Dateien |
| Buchhaltung: Berichtspaket, Export für die Steuerberatung | ja | ja (JSON, PDF, CSV) | ja (Tabellen) | n/a für MCP: Dateien |
| Buchhaltung: Schalter (Buchhaltung verwenden, Kostenstellen, Fonds), Vier-Augen-Prinzip der Auslagen, Aufbewahrung von Belegen und IBAN-Kopien | ja | ja (`use_accounting` allein auch mit `finance:write`; Kostenstellen nachträglich einschalten mit `POST /accounting/cost-centers/switch-on`; Vier-Augen-Prinzip: ein Token für KI-Assistenten braucht zusätzlich `approvals:decide`; Aufbewahrungsfristen nur lesen) | ja (wie REST: `update_settings`, `switch_on_cost_centers`) | REST und MCP: Aufbewahrungsfristen (bewusst nur in der Verwaltung, Q42) |
| Buchhaltung: Budgets (je Kostenstelle und je Konto, aus der vorigen Periode übernommen), die Periode eines gebuchten Tages | ja | ja | ja | – |
| Buchhaltung: Anzahlungen (Liste, anhalten, ins Ergebnis buchen) | ja | ja (ins Ergebnis buchen: zusätzlich `approvals:decide`) | ja (wie REST) | – |
| Noch nicht zugeordnete Zahlungen: auf ein anderes Konto buchen, ignorieren | ja | ja (`POST /payments/{id}/book-elsewhere`, `POST /payments/{id}/ignore`) | ja (wie REST) | – |
| Auslagen | ja | ja (ohne Belegdateien; SEPA-Datei als Text mit `finance:sepa`) | ja (wie REST, IBAN maskiert) | MCP: keine Dateien |
| Adressbuch (Organisationen), Eingangsrechnungen | ja | ja (ohne Rechnungsdateien; SEPA-Datei als Text mit `finance:sepa`) | ja (wie REST, IBAN maskiert) | REST und MCP: Rechnungsdatei, Fälligkeit ändern |
| Anlagen, Abschreibungen | ja | ja | ja | – |
| Zahlungsausgänge des Kontoauszugs: zuordnen, buchen, ignorieren, nicht auf dem Auszug | ja | ja | ja | – |
| Mailvorlagen: lesen, Vorschau, anlegen, ändern | ja | ja | ja | – |
| Versionen von Mailvorlagen, wiederherstellen | ja | ja | ja | – |
| Aussendungen: anlegen, ändern, löschen, Dateien anhängen, vorbereiten, freigeben | ja | ja | ja | – |
| Gesendete Mails, unzustellbare Adressen | ja | ja | ja | – |
| Mails, die auf eine Freigabe warten: anführen, freigeben, verwerfen | ja | ja (entscheiden braucht zusätzlich approvals:decide) | ja (wie REST) | – |
| Briefe für Personen ohne E-Mail (Zu drucken), Adressetiketten | ja | ja (Briefe, PDF, als gedruckt markieren, Etiketten als PDF; das PDF im Hintergrund mit eigenem Aufruf zum Markieren) | teils (anführen, als gedruckt markieren; das PDF im Hintergrund: starten, Stand, weitermachen, herunterladen bis 8 MB, als gedruckt markieren) | entfällt für MCP: die Dateien von `GET /letters/pdf` und `GET /labels` |
| Mailkonten, Absenderprofile | ja | teils (Absenderprofile) | teils (Absenderprofile) | entfällt für Konten und Passwörter |
| Automatisierungen: lesen, ändern, Probelauf, ausführen, Freigaben | ja | ja | ja | – |
| Eigene Automatisierungen: anlegen, löschen | ja | ja (Einstellungen zur Freigabe: ein Token für KI-Assistenten braucht zusätzlich approvals:decide) | ja (wie REST) | – |
| Veranstaltung mit ihren Teilnehmenden kopieren (mit Vorschau), Zeitplan einer Veranstaltung | ja | ja | ja | – |
| Import von Personen | ja | ja | ja | – |
| Statistik, Zahlen des Dashboards | ja | ja | ja | – |
| Einstellungen | ja | ja (mailing_approval_above: ein Token für KI-Assistenten braucht zusätzlich approvals:decide; Einstellungen, die etwas löschen oder Geld oder Daten umleiten, nur in der Verwaltung) | ja (wie REST) | – |
| Audit-Protokoll (mit den Kategorien und ihrem Filter) | ja | ja | ja | – |
| Einwilligungen, Löschanfragen, Datenexport, anonymisieren | ja | ja (Lauf zur Aufbewahrung in der Verwaltung) | ja (Export mit Gesundheitsdaten wie REST; ein Token für KI-Assistenten nur mit „Alle Daten“) | – |
| Benachrichtigungen (eigene Abonnements) | ja | entfällt (nur in der Verwaltung) | nein | gehören der angemeldeten Person |
| Webhooks | ja | ja | teils (anführen, umbenennen, Ereignisse, schalten, löschen) | entfällt für MCP: anlegen, Adresse und Signatur-Geheimnis (absichtlich nicht für einen Assistenten) |
| API-Tokens, Systemstatus, Datensicherungen, Update, Upgrade | ja | nein | nein | entfällt (absichtlich nur in der Verwaltung) |
| Portal (eigene Daten, Kinder, Sicherheitsblatt) | ja | entfällt | entfällt | entschieden: Die API ist nur für die Verwaltung gedacht |
