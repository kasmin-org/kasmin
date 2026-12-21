# API-Tokens und Rechte

## API-Tokens

*Administration → API-Tokens* (Administratorinnen und Administratoren): **Token anlegen**, dann einen Namen, die Scopes und ein Ablaufdatum wählen. Das Token
(`kas_…`) wird **einmal** angezeigt – kopieren Sie es in das andere System. Widerrufen Sie Tokens, die Sie nicht mehr brauchen; die Liste zeigt, wann
jedes Token zuletzt verwendet wurde. Jeder schreibende Zugriff über die API steht im Audit-Protokoll, mit dem Token als Akteur.

| Scope | Erlaubt |
|---|---|
| `people:read` / `people:write` | Personen, Kontaktdaten, die erziehungsberechtigte Person, Mitgliedschaften, Gruppen, Mitgliedsarten und die Werte von Stammdatenfeldern lesen / anlegen und ändern; Rollen lesen; doppelte Einträge anführen / zusammenführen; öffentliche Einsendungen lesen / entscheiden; Adressetiketten als PDF (Etiketten der Briefe brauchen zusätzlich `mail:read` oder `finance:read`) |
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
| `settings:write` | Einstellungen lesen und ändern – nicht die [Einstellungen nur in der Verwaltung](rest.md#einstellungen-nur-in-der-verwaltung) (Bankdaten, Aufbewahrungsfristen …); Absenderprofile ändern; Webhooks; Stammdatenfelder anlegen, ändern und löschen |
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
| *Website (öffentliche Termine und Formulare)* | `events:read` – öffentliche Termine und Formulare gehen [ohne Token](rest.md#öffentliche-veranstaltungen-und-formulare); das Token liest zusätzlich z. B. die internen Veranstaltungen | aus |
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
  Mails zur Freigabe*, bis sie jemand gelesen hat ([Mail](../communication/mail.md#mails-die-ein-ki-assistent-auslöst)). Bei einem Token für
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
| Reihe mit `into` löschen (`DELETE /event-series/{id}`, MCP `delete_event_series`) – bucht nichts, kein Geld | `events:write` | – |
| Gesundheitsdaten lesen oder ändern | `health:read` / `health:write` **und** der Schalter *Gesundheitsdaten* | „KI-Verarbeitung erlaubt“ = „Alle Daten“ |
| Schalter „Buchhaltung verwenden“ | `settings:write` **oder** `finance:write` | – |
| Rollen geben oder nehmen | `roles:write` | `approvals:decide` |
| Anmeldung sperren, Sperre aufheben | `logins:write` | `approvals:decide` |
| Lieferant:in oder Person eine IBAN oder eine andere geben | `finance:write` (Zusammenführen: `people:write`) | `approvals:decide` |
| Ändern, wer eine Automatisierung freigibt, oder eine, die ohne Freigabe läuft | `automations:write` | `approvals:decide` |
| `expense_four_eyes` ändern | `settings:write` | `approvals:decide` |
| Eine wartende Mail freigeben oder verwerfen (`POST /held-mails/{id}/approve`, MCP `approve_held_mail`) | `mail:write` **und** `approvals:decide` | – |
| Webhook anlegen, neue Adresse oder neues Geheimnis | `settings:write` | nicht möglich |
| Begründung einer Anmeldesperre lesen | `people:read` (im Audit-Protokoll: `audit:read`) | nicht gezeigt (`null`, auch im Audit-Protokoll) |
| Das Token überhaupt verwenden | – | „KI-Verarbeitung erlaubt“ nicht „Keine“ |
| Aufbewahrungsfristen und die anderen [Einstellungen nur in der Verwaltung](rest.md#einstellungen-nur-in-der-verwaltung) | lesen: `settings:write` (Aufbewahrung von Belegen und IBAN-Kopien) | – |

Beispiel: Die Kassier:in erstellt das Token *Assistent* mit `finance:read`, `finance:write` und dem Schalter *Darf von
KI-Assistenten verwendet werden*. Der Assistent darf für Kim eine Auslage über 61,70 € eintragen (`create_expense_claim`, 201),
aber `approve_expense_claim` wird nicht angeboten, und eine Anbindung, die dasselbe Token für
`POST /expense-claims/12/approve` verwendet, bekommt `403` *„Releasing money needs the scope approvals:decide in addition to
finance:write: approving an expense claim.“* Die Kassier:in gibt in der Verwaltung frei oder erstellt für eine Anbindung, über die
ein Mensch bestimmt, ein zweites Token mit `approvals:decide`. Soll diese Anbindung auch die SEPA-Datei der Auszahlung bekommen,
braucht ihr Token `finance:sepa`; ohne den Scope erfasst `POST /expense-claims/pay` vom Bankkonto nur die Auszahlung (als
bereits überwiesen, ein Tag bis heute) – das passt, wenn das Geld im Online-Banking schon überwiesen wurde.
