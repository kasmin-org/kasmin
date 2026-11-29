# Rollen und Rechte

## Rollen zuweisen

*Personen → Person → Rollen* (nur Administratorinnen und Administratoren): Rolle, von, bis. Eine Person mit E-Mail-Adresse bekommt
automatisch einen Zugang. Bitte ernennen Sie mindestens **zwei Administratorinnen oder Administratoren**, damit die Organisation
nicht von einer Person abhängt. Die letzte Administration kann nicht entfernt werden.

## Rechte

*Administration → Rollen* (nur Administratorinnen und Administratoren): Zugriff pro Bereich – kein Zugriff, ansehen oder bearbeiten –
und eigene Rollen, jede mit einem eigenen Namen (zwei Rollen können nicht denselben Namen haben). Voreinstellung:

| Bereich | Administration | Vorstand | Finanzen | Sicherheitsdaten | Lagerleitung | Rechnungsprüfung |
|---|---|---|---|---|---|---|
| Personen, Familien, Gruppen | bearbeiten | bearbeiten | ansehen | ansehen | ansehen | – |
| Veranstaltungen und Teilnehmende | bearbeiten | bearbeiten | nur Preise | ansehen | bearbeiten | ansehen |
| Formulare | bearbeiten | bearbeiten | – | – | – | – |
| Finanzen | bearbeiten | bearbeiten | bearbeiten | – | – | ansehen |
| Aussendungen und Mailprotokoll | bearbeiten | bearbeiten | – | – | – | – |
| Mailkonten und Absender | bearbeiten | – | – | – | – | – |
| Automatisierungen | bearbeiten | bearbeiten | – | – | – | – |
| Einstellungen | bearbeiten | bearbeiten | Rechnungs- und Buchhaltungseinstellungen | – | – | – |
| Datenschutz und Einwilligungen | bearbeiten | bearbeiten | – | – | – | – |
| Sicherheitsblätter und Gesundheitsdaten | bearbeiten | – | – | bearbeiten | – | – |
| Protokoll | bearbeiten | – | – | – | – | – |

Nur für Administratorinnen und Administratoren, gleich welche Rechte eine Rolle hat: Rollen, API-Tokens, Webhooks, Systemstatus,
öffentliche Adresse, Websites für die Einbettung, Zeitzone und KI-Einstellungen.

*Ansehen* heißt ansehen: Kein Knopf, der etwas ändert, wird gezeigt – auch kein Löschen –, und der Server lehnt eine Änderung ohnehin ab.

## Rechnungsprüfung

Die Rolle **Rechnungsprüfung** ist für die Rechnungsprüfer:innen eines Vereins gedacht, die jedes Jahr die Finanzen prüfen (siehe
[Buchhaltung](accounting.md#welche-abschlüsse-braucht-eine-organisation)). Sie hat *Finanzen: ansehen* und sonst nichts – wer prüft, liest
die ganze Buchhaltung und ändert nichts:

| Kann lesen | Wo |
|---|---|
| jede Buchung mit ihren Zeilen, wer sie wann gebucht hat, und ihre **Belegdatei** (Foto oder PDF) | *Buchhaltung → Buchungen* (*Anzeigen*, *Beleg*) |
| die Perioden: Daten, Stand, abgeschlossen am und von, Grund der letzten Wiedereröffnung, aktive Kostenstellen, Umlageschlüssel und – solange eine Periode offen ist – was ein Abschluss jetzt buchen würde | *Buchhaltung → Einstellungen → Buchungsperioden → Details* |
| jeden Bericht als Excel, CSV oder PDF, das **Berichtspaket** und den **Export für die Steuerberatung** | *Buchhaltung → Berichte* |
| Auslagen mit ihren Belegen, Vorschüsse, Bank- und Kassakonten, Kontenplan, Kostenstellen, Fonds | *Buchhaltung* |
| Rechnungen (auch als PDF), Zahlungen, Rückzahlungen, das Rechnungsarchiv | *Buchhaltung* |
| Veranstaltungen mit Preisen, Raten und Teilnehmenden, um sie mit den Rechnungen zu vergleichen | *Veranstaltungen* |

**Personenbezogene Daten** sieht die Rechnungsprüfung so weit, wie diese Seiten sie zeigen: Namen der Zahlenden und ihre Adresse im PDF
der Rechnung, Zahlungen, wie sie von der Bank kamen (Name, IBAN, Verwendungszweck), Namen und IBANs bei Rückzahlungen, Namen, Zwecke und
Belege von Auslagen und Vorschüssen, Namen in den offenen Posten und im Journal, Teilnehmende von Veranstaltungen mit Stand und ermäßigten
Plätzen. Die Rechnungsprüfung sieht **nicht** die Personenseiten mit Kontaktdaten, Familien, Gruppen, Formulare und Sicherheitsblätter,
Gesundheitsdaten, Mails und Aussendungen, das Protokoll, die Datenschutzseiten (Löschanträge, Einwilligungen) und die Einstellungen, und
sie kann nicht nach Personen suchen.

Jede Ansicht eines Belegs und jeder Download – Bericht, Berichtspaket, Export – wird im Protokoll vermerkt. Wie die anderen Rollen der
Verwaltung verlangt die Rolle beim Anmelden den zweiten Faktor, wo die Installation ihn verwendet.

Bis Version 0.32 konnte die Rolle auch das Protokoll und die Datenschutzseiten lesen; das Update auf 0.33 gibt bestehenden Installationen die
neue Voreinstellung. Hat eine Administratorin oder ein Administrator die Rechte der Rolle geändert, bleiben sie – prüfen Sie sie unter
*Administration → Rollen*.

## Geschützte Zugänge

Die E-Mail-Adresse einer Person mit Verwaltungsrolle ist der Schlüssel zur Verwaltung. Nur Administratorinnen und Administratoren
und die Person selbst können sie ändern. Das gilt auch für Importe und für das Zusammenführen doppelter Einträge. Nur
Administratorinnen und Administratoren können eine solche Person löschen.

## Nur eigene Veranstaltungen

Eine Rolle kann für **Alles** gelten oder **Nur eigene Veranstaltungen** (*Administration → Rollen → Gilt für*). Lagerleitung und
Betreuung sind auf eigene Veranstaltungen eingestellt, auch in bestehenden Installationen; eine Administratorin oder ein
Administrator kann das ändern.

Eigene Veranstaltungen sind Veranstaltungen,

- für die die Rolle zugewiesen wurde (*Person → Rollen → Veranstaltung*), und
- an denen die Person im Team oder als Nachwuchs-Betreuung teilnimmt. Wer sich nur selbst angemeldet hat, zählt erst, wenn das Team
  die Anmeldung bestätigt.

Sie zählen bis 180 Tage nach dem Ende (*Administration → Organisation → Eigene Veranstaltungen: Tage Zugriff nach dem Ende*). Personen mit einer solchen Rolle sehen diese Veranstaltungen, deren Teilnehmende und die Erziehungsberechtigten dieser Teilnehmenden,
die Listen und den Zeitplan. Hat sich ein Kind selbst angemeldet, werden seine Erziehungsberechtigten nicht angezeigt. Alles andere ist gesperrt: andere
Veranstaltungen, Familien, Gruppen, Importe, Statistik, Aussendungen, die Liste „Zu erledigen“ und die Suche nach anderen Personen.
Gesundheitsdaten brauchen zusätzlich das Recht *Sicherheitsblätter und Gesundheitsdaten* in der Rolle und gelten dann ebenfalls nur
für die eigenen Veranstaltungen.

**Betreuende** haben keinen Zugang zur Verwaltung. Sie finden *Meine Veranstaltungen (Team)* im Portal, mit Teilnehmenden, Kontakten,
Busliste und Geburtstagen. Jede Ansicht wird protokolliert, und ein Link in einer Mail reicht nicht, um sie zu öffnen.
