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

| Bereich | Administration | Vorstand | Finanzen | Gesundheitsdaten | Leitung | Rechnungsprüfung | Veranstalter:in |
|---|---|---|---|---|---|---|---|
| Personen und Gruppen | bearbeiten | bearbeiten | ansehen | ansehen | ansehen | – | ansehen (nur eigene) |
| Veranstaltungen und Teilnehmende | bearbeiten | bearbeiten | nur Preise | ansehen | bearbeiten | ansehen | bearbeiten (nur eigene, darf sie anlegen) |
| Formulare | bearbeiten | bearbeiten | – | – | – | – | – |
| Finanzen | bearbeiten | bearbeiten | bearbeiten | – | – | ansehen | – |
| Aussendungen und Mailprotokoll | bearbeiten | bearbeiten | – | – | – | – | – |
| Automatisierungen | bearbeiten | bearbeiten | – | – | – | – | – |
| Einstellungen | bearbeiten | bearbeiten | Rechnungs- und Buchhaltungseinstellungen | – | – | – | – |
| Datenschutz und Einwilligungen | bearbeiten | bearbeiten | – | – | – | – | – |
| Gesundheitsdaten | bearbeiten | – | – | bearbeiten | – | – | – |
| Protokoll | bearbeiten | – | – | – | ansehen (*Veranstaltungen und Anmeldungen*, eigene Veranstaltungen, nur im Verlauf) | ansehen (*Finanzen und Buchhaltung*) | – |

Die **Mailkonten** (*Administration → E-Mail-Versand*: Server, Zugang, Absender) bearbeitet nur die Rolle **Administration**, auch wenn
eine andere Rolle *Einstellungen: bearbeiten* hat. Wer ein Mailkonto ändern kann, könnte den Server auf einen eigenen umstellen – Kasmin
würde ihm beim nächsten Versand das gespeicherte Passwort schicken.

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
[API → Scopes wählen](../api/tokens.md#scopes-wählen-das-raster-nach-bereichen).

*Ansehen* heißt ansehen: Kein Knopf, der etwas ändert, wird gezeigt – auch kein Löschen –, und der Server lehnt eine Änderung ohnehin ab.

## Protokoll: die Kategorien der Bereiche

Jeder Eintrag des Protokolls hat eine von zehn Kategorien – von *Anmeldung und Sicherheit* bis *Einstellungen und System* (die Liste mit
Beispielen: [Datenschutz](privacy.md#kategorien-des-protokolls)). Eine Rolle mit dem Recht *Protokoll* sieht die Kategorien der **Bereiche,
die sie sehen darf**; Einträge der anderen Kategorien sieht sie **nicht**: nicht in der Liste, nicht in den Details, nicht im Filter, nicht in
einem Export (Excel, CSV, PDF) und nicht über REST und MCP.

| Kategorie | Sichtbar mit dem Bereich |
|---|---|
| *Anmeldung und Sicherheit*, *Einstellungen und System* | Einstellungen |
| *Personen und Mitgliedschaften* | Personen und Gruppen |
| *Veranstaltungen und Anmeldungen* | Veranstaltungen und Teilnehmende |
| *Formulare* | Formulare |
| *Gesundheitsdaten* | Gesundheitsdaten |
| *Finanzen und Buchhaltung* | Finanzen |
| *Mail und Aussendungen* | Aussendungen und Mailprotokoll |
| *Automatisierungen und Freigaben* | Automatisierungen |
| *Datenschutz* | Datenschutz und Einwilligungen |

```text
Rolle „Gesundheitsdaten“   Personen: ansehen, Veranstaltungen: ansehen, Gesundheitsdaten: bearbeiten, Protokoll: ansehen
  sieht:       form.viewed (Sicherheitsblatt), EmergencyContact.updated, Person.updated, Participation.updated …
  sieht nicht: login.succeeded, journal.posted, privacy.data_exported …
```

Wer mehrere Rollen hat, sieht, was sie zusammen öffnen. Eine Rolle nur für eigene Veranstaltungen sieht die Änderungen der Anmeldungen zu
ihren Veranstaltungen im Verlauf einer Person. Administratorinnen und Administratoren sehen immer alles. Die Liste der Rollen nennt die
Kategorien, z. B. *Protokoll (Ansehen: Finanzen und Buchhaltung)*.

## Rechnungsprüfung

Die Rolle **Rechnungsprüfung** ist für die Rechnungsprüfer:innen eines Vereins gedacht, die jedes Jahr die Finanzen prüfen (siehe
[Buchhaltung](../accounting/reports.md#welche-abschlüsse-braucht-eine-organisation)). Sie hat *Finanzen: ansehen* und *Protokoll: ansehen* – wer prüft,
liest die ganze Buchhaltung und ihren Teil des Protokolls und ändert nichts:

| Kann lesen | Wo |
|---|---|
| jede Buchung mit ihren Zeilen, wer sie wann gebucht hat, und ihre **Belegdatei** (Foto oder PDF) | *Finanzen → Buchungen* (*Anzeigen*, *Beleg*) |
| die Perioden: Daten, Stand, abgeschlossen am und von, Grund der letzten Wiedereröffnung, aktive Kostenstellen, Umlageschlüssel und – solange eine Periode offen ist – was ein Abschluss jetzt buchen würde | *Finanzen → Perioden → Details* |
| jeden Bericht als Excel, CSV oder PDF, das **Berichtspaket** und den **Export für die Steuerberatung** | *Finanzen → Berichte* |
| Auslagen mit ihren Belegen, Kontenplan (mit den Ständen der Bank- und Kassakonten und der Eröffnungsbilanz), Kostenstellen, Fonds | *Buchhaltung* |
| Rechnungen (auch als PDF), Zahlungen, Rückzahlungen, das Rechnungsarchiv | *Buchhaltung* |
| Veranstaltungen mit Preisen, Raten und Teilnehmenden, um sie mit den Rechnungen zu vergleichen | *Veranstaltungen* |
| wer wann was gebucht, storniert, bezahlt, abgeschlossen oder wieder geöffnet hat, wer den Kontenplan oder ein Budget geändert hat, jeden Bericht, Export und geöffneten Beleg (`journal.posted`, `Invoice.updated`, `Budget.created`, `journal.receipt_viewed` …) | *Administration → Protokoll*, Kategorie *Finanzen und Buchhaltung* |

**Personenbezogene Daten** sieht die Rechnungsprüfung so weit, wie diese Seiten sie zeigen: Namen der Zahlenden und ihre Adresse im PDF
der Rechnung, Zahlungen, wie sie von der Bank kamen (Name, IBAN, Verwendungszweck), Namen und IBANs bei Rückzahlungen, Namen, Zwecke und
Belege von Auslagen, Namen in den offenen Posten und im Journal, Teilnehmende von Veranstaltungen mit Stand und ermäßigten
Plätzen. Die Rechnungsprüfung sieht **nicht** die Personenseiten mit Kontaktdaten, Erziehungsberechtigten, Gruppen, Formulare und Sicherheitsblätter,
Gesundheitsdaten, Mails und Aussendungen, den Rest des Protokolls (Anmeldungen, Änderungen an Personen, Gesundheitsdaten, Mails), die Datenschutzseiten (Löschanträge, Einwilligungen) und die Einstellungen, und
sie kann nicht nach Personen suchen.

Jede Ansicht eines Belegs und jeder Download – Bericht, Berichtspaket, Export – wird im Protokoll vermerkt.

Ohne Protokoll: *Protokoll* der Rolle auf *Kein Zugriff* stellen.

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
- an denen die Person in einer Rolle der Art *Team* teilnimmt ([Teilnehmerrollen](../events/events.md)), z. B.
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
Personen](../events/calendar.md#delegieren-das-recht-darf-eigene-veranstaltungen-anlegen).
