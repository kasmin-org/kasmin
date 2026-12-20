# Rollen und Rechte

## Rollen zuweisen

*Personen → Person → Rollen* (nur Administratorinnen und Administratoren): Rolle, von, bis. Eine Person, die eine Rolle für die
Verwaltung bekommt, meldet sich mit ihrer E-Mail-Adresse an ([Anmelden](login.md#wer-sich-anmelden-darf)). Bitte ernennen Sie
mindestens **zwei Administratorinnen oder Administratoren**, damit die Organisation nicht von einer Person abhängt. Die letzte
Administration kann nicht entfernt werden.

Eine Rolle bekommt immer **eine Person**. Eine Gruppe gibt nie Rechte, egal wer darin ist. Dass eine Rolle nur für eine Zeit gilt, sagt
*bis*; eine Rolle, die [nur für eigene Veranstaltungen](#nur-eigene-veranstaltungen) gilt, lässt sich für eine Veranstaltung geben.

**Das Team einer Veranstaltung:** Geben Sie jeder Person einmal die Rolle *Team* (oder *Leitung*), ohne Veranstaltung, und melden Sie
sie im Team der Veranstaltung an. Die Rolle gilt dann für jede Veranstaltung, in deren Team die Person ist, bis einige Zeit nach
dem Ende – im nächsten Jahr reicht die Anmeldung:

```
 Alex   Rolle Team (ohne Veranstaltung)   im Team von „Ferienlager 2027“     → sieht Ferienlager 2027, sonst nichts
 Bo     Rolle Team (ohne Veranstaltung)   bei keiner Veranstaltung angemeldet → sieht nichts
 Cleo   keine Rolle                       im Team von „Ferienlager 2027“     → sieht nichts: Die Anmeldung allein gibt keine Rechte
```

## Rechte

*Administration → Rollen* (nur Administratorinnen und Administratoren): Zugriff pro Bereich – kein Zugriff, ansehen oder bearbeiten –
und eigene Rollen, jede mit einem eigenen Namen (zwei Rollen können nicht denselben Namen haben). Voreinstellung:

| Bereich | Administration | Vorstand | Finanzen | Gesundheitsdaten | Leitung | Rechnungsprüfung | Rechnungsprüfung mit Protokoll | Veranstalter:in |
|---|---|---|---|---|---|---|---|---|
| Personen und Gruppen | bearbeiten | bearbeiten | ansehen | ansehen | ansehen | – | – | ansehen (nur eigene) |
| Veranstaltungen und Teilnehmende | bearbeiten | bearbeiten | nur Preise | ansehen | bearbeiten | ansehen | ansehen | bearbeiten (nur eigene, darf sie anlegen) |
| Formulare | bearbeiten | bearbeiten | – | – | – | – | – | – |
| Finanzen | bearbeiten | bearbeiten | bearbeiten | – | – | ansehen | ansehen | – |
| Aussendungen und Mailprotokoll | bearbeiten | bearbeiten | – | – | – | – | – | – |
| Mailkonten und Absender | bearbeiten | – | – | – | – | – | – | – |
| Automatisierungen | bearbeiten | bearbeiten | – | – | – | – | – | – |
| Einstellungen | bearbeiten | bearbeiten | Rechnungs- und Buchhaltungseinstellungen | – | – | – | – | – |
| Datenschutz und Einwilligungen | bearbeiten | bearbeiten | – | – | – | – | – | – |
| Gesundheitsdaten | bearbeiten | – | – | bearbeiten | – | – | – | – |
| Protokoll | bearbeiten | – | – | – | ansehen (*Veranstaltungen und Anmeldungen*, eigene Veranstaltungen, nur im Verlauf) | – | ansehen (*Finanzen und Buchhaltung*) | – |

Die Spalte **Veranstalter:in** gilt **nur für eigene Veranstaltungen** ([unten](#nur-eigene-veranstaltungen)) und darf
Veranstaltungen anlegen (*Darf eigene Veranstaltungen anlegen*, [Delegieren](#eigene-veranstaltungen-anlegen-delegieren)).
Beispiel: Die Leiterin der Theatergruppe hat die Rolle. Sie legt das Probenwochenende im März mit sich als veranstaltender
Person an, bearbeitet es und sieht seine 14 Teilnehmenden und deren Erziehungsberechtigte (*Personen: ansehen*, nur diese). Das
Ferienlager, das sie nicht veranstaltet, sieht sie nicht; ebenso keine Sicherheitsblätter, Rechnungen oder Aussendungen. Für die
Gesundheitsdaten ihrer Teilnehmenden braucht sie zusätzlich *Gesundheitsdaten* in der Rolle und die Rolle für die Veranstaltung
(*Person → Rollen → Veranstaltung*) – veranstaltende Person zu sein genügt dafür nicht.

Nur für Administratorinnen und Administratoren, gleich welche Rechte eine Rolle hat: Rollen, API-Tokens, Webhooks, Systemstatus,
öffentliche Adresse, Zeitzone und KI-Einstellungen und die Notfall-Sperre einer Anmeldung.

**Rollen und API-Tokens.** Ein Token handelt für die Administratorin oder den Administrator, die oder der es erstellt hat, aber
nur mit den angekreuzten Scopes. Der Dialog *Token anlegen* zeigt sie nach Bereichen wie die Zeilen oben –
*Personen*, *Veranstaltungen*, *Gesundheitsdaten*, *Kommunikation*, *Buchhaltung*, *Automationen*,
*Administration* – mit den Spalten *Lesen*, *Schreiben* und *Admin* und einer Zeile *Global / Alles*, die nie Gesundheitsdaten
oder SEPA-Dateien enthält. Beispiel: Ein Token für die Website der Organisation braucht nur *Veranstaltungen: Lesen*, eines für
die Buchhaltungssoftware *Buchhaltung: Lesen*. Einzelheiten und die Vorlagen:
[API → Scopes wählen](api.md#scopes-wählen-das-raster-nach-bereichen).

*Ansehen* heißt ansehen: Kein Knopf, der etwas ändert, wird gezeigt – auch kein Löschen –, und der Server lehnt eine Änderung ohnehin ab.

## Protokoll: alle oder ausgewählte Kategorien

Jeder Eintrag des Protokolls hat eine von zehn Kategorien – von *Anmeldung und Sicherheit* bis *Einstellungen und System* (die Liste mit
Beispielen: [Datenschutz](privacy.md#kategorien-des-protokolls)). Das Recht *Protokoll* einer Rolle gilt für

- **Alle Kategorien** – die Voreinstellung; oder
- **Ausgewählte Kategorien** – unter *Protokoll: Kategorien* ankreuzen. Einträge der anderen Kategorien sieht die Rolle **nicht**: nicht in
  der Liste, nicht in den Details, nicht im Filter, nicht in einem Export (Excel, CSV, PDF) und nicht über REST und MCP.

```text
Rolle „Gesundheitsdaten“   Protokoll: ansehen   ── ausgewählt: 5 Gesundheitsdaten
  sieht:       form.viewed (Sicherheitsblatt), list.exported (Medizin), EmergencyContact.updated …
  sieht nicht: login.succeeded, journal.posted, privacy.data_exported …
```

Wer mehrere Rollen hat, sieht, was sie zusammen öffnen: *Finanzen und Buchhaltung* über eine Rolle und *Datenschutz* über eine andere ist
beides; eine Rolle, die für alle Kategorien gilt, öffnet alle. Administratorinnen und Administratoren sehen immer alles. Eine Rolle muss
mindestens eine Kategorie wählen; ohne das Recht *Protokoll* fällt die Auswahl weg. Die Liste der Rollen zeigt die Auswahl, z. B.
*Protokoll (Ansehen: Finanzen und Buchhaltung)*.

Beispiele: Die Sicherheitsbeauftragten prüfen, wer Gesundheitsdaten gelesen oder geändert hat
(*Gesundheitsdaten*); die Rechnungsprüfung prüft die Buchhaltung (*Finanzen und Buchhaltung*, die Standardrolle unten); Datenschutzbeauftragte
sehen Exporte, Einwilligungen und Löschungen (*Datenschutz*) und die Anmeldungen (*Anmeldung und Sicherheit*).

## Rechnungsprüfung

Die Rolle **Rechnungsprüfung** ist für die Rechnungsprüfer:innen eines Vereins gedacht, die jedes Jahr die Finanzen prüfen (siehe
[Buchhaltung](accounting.md#welche-abschlüsse-braucht-eine-organisation)). Sie hat *Finanzen: ansehen* und sonst nichts – wer prüft, liest
die ganze Buchhaltung und ändert nichts:

| Kann lesen | Wo |
|---|---|
| jede Buchung mit ihren Zeilen, wer sie wann gebucht hat, und ihre **Belegdatei** (Foto oder PDF) | *Finanzen → Buchungen* (*Anzeigen*, *Beleg*) |
| die Perioden: Daten, Stand, abgeschlossen am und von, Grund der letzten Wiedereröffnung, aktive Kostenstellen, Umlageschlüssel und – solange eine Periode offen ist – was ein Abschluss jetzt buchen würde | *Finanzen → Perioden → Details* |
| jeden Bericht als Excel, CSV oder PDF, das **Berichtspaket** und den **Export für die Steuerberatung** | *Finanzen → Berichte* |
| Auslagen mit ihren Belegen, Kontenplan (mit den Ständen der Bank- und Kassakonten und der Eröffnungsbilanz), Kostenstellen, Fonds | *Buchhaltung* |
| Rechnungen (auch als PDF), Zahlungen, Rückzahlungen, das Rechnungsarchiv | *Buchhaltung* |
| Veranstaltungen mit Preisen, Raten und Teilnehmenden, um sie mit den Rechnungen zu vergleichen | *Veranstaltungen* |

**Personenbezogene Daten** sieht die Rechnungsprüfung so weit, wie diese Seiten sie zeigen: Namen der Zahlenden und ihre Adresse im PDF
der Rechnung, Zahlungen, wie sie von der Bank kamen (Name, IBAN, Verwendungszweck), Namen und IBANs bei Rückzahlungen, Namen, Zwecke und
Belege von Auslagen, Namen in den offenen Posten und im Journal, Teilnehmende von Veranstaltungen mit Stand und ermäßigten
Plätzen. Die Rechnungsprüfung sieht **nicht** die Personenseiten mit Kontaktdaten, Erziehungsberechtigten, Gruppen, Formulare und Sicherheitsblätter,
Gesundheitsdaten, Mails und Aussendungen, das Protokoll, die Datenschutzseiten (Löschanträge, Einwilligungen) und die Einstellungen, und
sie kann nicht nach Personen suchen.

Jede Ansicht eines Belegs und jeder Download – Bericht, Berichtspaket, Export – wird im Protokoll vermerkt.

### Rechnungsprüfung mit Protokoll

Die Standardrolle **Rechnungsprüfung mit Protokoll** ist die Rechnungsprüfung plus der Teil des Protokolls, der die Buchhaltung betrifft:
*Finanzen: ansehen* und *Protokoll: ansehen* nur für die Kategorie *Finanzen und Buchhaltung*. Wer prüft, sieht dann auch, wer wann was
gebucht, storniert, bezahlt, abgeschlossen oder wieder geöffnet hat, wer den Kontenplan oder ein Budget geändert hat, und jeden Bericht,
Export und geöffneten Beleg – aber keine Anmeldungen, Änderungen an Personen, Gesundheitsdaten oder Mails.

| | Rechnungsprüfung | Rechnungsprüfung mit Protokoll |
|---|---|---|
| die ganze Buchhaltung, nur lesen | ✓ | ✓ |
| Protokoll: `journal.posted`, `Invoice.updated`, `Budget.created`, `accounting.report_exported`, `journal.receipt_viewed` … | – | ✓ |
| Protokoll: `login.succeeded`, `Person.updated`, `form.viewed`, `privacy.data_exported` … | – | – |

Geben Sie der Rechnungsprüfung eine der beiden, wie die Generalversammlung es beschlossen hat. Wie bei allen Rollen lassen sich Rechte und Kategorien ändern.

## Geschützte Anmelde-Adressen

Die E-Mail-Adresse einer Person mit Verwaltungsrolle ist der Schlüssel zur Verwaltung. Nur Administratorinnen und Administratoren
und die Person selbst können sie ändern. Das gilt auch für Importe und für das Zusammenführen doppelter Einträge. Nur
Administratorinnen und Administratoren können eine solche Person löschen.

Für alle, auch ohne Rolle: Eine **bestätigte** Anmelde-Adresse kann im Formular der Person und über REST, MCP und den Import nicht
geändert oder entfernt werden (`422`); die Person ändert sie im Portal mit einem Bestätigungslink. **Solange die Anmeldung
gesperrt ist**, dürfen Administrator:innen sie im Formular der Person entfernen oder ersetzen – für den Fall, dass jemand Fremdes das
Postfach übernommen hat. Siehe [Anmelden](login.md#geschützte-anmelde-adressen).

Die **Notfall-Sperre** (*Anmeldung vorübergehend sperren*) gibt es nur für Administrator:innen, gleich welche Rechte eine Rolle hat:
Sie beendet sofort alle Sitzungen, Links und API-Tokens der Person. Die eigene Anmeldung lässt sich nicht sperren, und die letzte
Administratorin oder der letzte Administrator, die oder der sich anmelden kann, auch nicht ([Anmelden](login.md#notfall-sperre)).

## Nur eigene Veranstaltungen

Eine Rolle kann für **Alles** gelten oder **Nur eigene Veranstaltungen** (*Administration → Rollen → Gilt für*). Die Rollen
*Leitung* und *Team* sind auf eigene Veranstaltungen eingestellt; eine Administratorin oder ein
Administrator kann das ändern.

Eigene Veranstaltungen sind Veranstaltungen,

- für die die Rolle zugewiesen wurde (*Person → Rollen → Veranstaltung*),
- an denen die Person in einer Rolle der Art *Team* teilnimmt ([Teilnehmerrollen](participant-roles.md)), z. B.
  im Team oder als Nachwuchs-Betreuung. Wer sich nur selbst angemeldet hat, zählt erst, wenn das Team die Anmeldung bestätigt, und
- die die Person **veranstaltet** (Feld *Veranstaltet von* der Veranstaltung, 0.36) – nur für die Bereiche *Veranstaltungen*
  und *Personen*; *Gesundheitsdaten*, *Finanzen* und die anderen brauchen die Rolle für die Veranstaltung oder einen bestätigten Platz
  im Team.

Sie zählen bis 180 Tage nach dem Ende (*Administration → Organisation → Eigene Veranstaltungen: Tage Zugriff nach dem Ende*). Personen mit einer solchen Rolle sehen diese Veranstaltungen, deren Teilnehmende und die Erziehungsberechtigten dieser Teilnehmenden,
die Listen und den Zeitplan. Hat sich ein Kind selbst angemeldet, wird seine erziehungsberechtigte Person nicht angezeigt. Alles andere ist gesperrt: andere
Veranstaltungen, Gruppen, Importe, Statistik, Aussendungen, die Liste „Zu erledigen“ und die Suche nach anderen Personen.
Gesundheitsdaten brauchen zusätzlich das Recht *Gesundheitsdaten* in der Rolle und gelten dann ebenfalls nur
für die eigenen Veranstaltungen.

**Personen mit der Rolle *Team*** haben keinen Zugang zur Verwaltung. Sie finden *Meine Veranstaltungen (Team)* im Portal, mit Teilnehmenden, Kontakten,
Busliste und Geburtstagen. Jede Ansicht wird protokolliert, und ein Link in einer Mail reicht nicht, um sie zu öffnen.

## Eigene Veranstaltungen anlegen (Delegieren)

Der Schalter **Darf eigene Veranstaltungen anlegen** einer Rolle (*Administration → Rollen*) lässt Personen Veranstaltungen mit
sich selbst als veranstaltender Person eintragen und nur diese bearbeiten – z. B. die Leitungen von Gruppen oder Kreisen. Die
Standardrolle **Veranstalter:in** hat ihn (nur eigene Veranstaltungen, *Personen: Ansehen*, *Veranstaltungen: Bearbeiten*).
**Alle** Veranstaltungen zu bearbeiten bleibt *Veranstaltungen: Bearbeiten* mit *Gilt für: alles*; Administrator:innen und diese
Rollen tragen jede Person als veranstaltende Person ein. Einzelheiten,
Beispiele und die Regeln für REST/MCP: [Wiederkehrende Termine, Kalender und veranstaltende
Personen](calendar.md#delegieren-das-recht-darf-eigene-veranstaltungen-anlegen).
