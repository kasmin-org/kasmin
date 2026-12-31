# Veranstaltung anlegen

## Wofür ist das?

Eine Veranstaltung ist alles, wofür sich Personen anmelden oder was Sie im Kalender führen wollen: ein Ferienlager, ein
Kurs, ein Turnier, ein Sommerfest, eine Generalversammlung. Sie legen Termin, Ort, **Rollen** (wer kann teilnehmen, mit
welchem Preis und wie vielen Plätzen) und Fristen fest. Kasmin nimmt die Anmeldungen entgegen und führt die Warteliste.

## Wann nehme ich es, wann etwas anderes?

- **Einmalig oder jedes Jahr gleich?** Legen Sie die Veranstaltung neu an. Kommt sie jedes Jahr wieder, speichern Sie die
  erste als Vorlage ([Vorlagen und Kopieren](templates.md)).
- **Dieselbe Veranstaltung jede Woche oder jeden Monat?** Legen Sie den ersten Termin an und wiederholen Sie ihn
  ([Wiederkehrende Termine](calendar.md#eine-veranstaltung-wiederholen)).
- **Nur ein Termin im Kalender, ohne Anmeldung?** Legen Sie die Veranstaltung ohne Rolle an: Ohne Rolle gibt es keine
  Anmeldung.
- **Veranstaltungen derselben Art** (alle Ferienlager, alle Ehemaligentreffen) gehören in eine **Reihe**. Mit der
  Buchhaltung bucht jede Reihe auf eine eigene Kostenstelle
  ([Kostenstelle je Reihe](../accounting/chart-of-accounts.md#eine-kostenstelle-je-veranstaltungsreihe)).

## Beispiel

Das Ferienlager Waldwiese legt das Lager 2027 an, vom 31. Juli bis 7. August, in der Reihe *Ferienlager*. Es hat drei Rollen:

| Rolle | Art | Plätze | Alter | Preis | Anmeldung durch |
|---|---|---|---|---|---|
| Kind | Teilnahme | 120 | 8–13 | 340,00 € | Erziehungsberechtigte |
| Nachwuchs-Betreuung | Team | 5 | 14–15 | 270,00 € | Erziehungsberechtigte |
| Team | Team | unbegrenzt | ab 16 | 0,00 € | Nur Team |

Die Anmeldung öffnet am 1. März und schließt am 15. Mai. Ein Bus mit 50 Plätzen bringt die Gruppe hin.

## So geht’s

### Eine Veranstaltung anlegen

1. *Veranstaltungen → Veranstaltungen*: **Veranstaltung anlegen** wählen, dann **Leer beginnen**. (**Aus Vorlage …** und
   **Bestehende Veranstaltung als Vorlage verwenden …** stehen unter [Vorlagen und Kopieren](templates.md).)
2. Reiter **Allgemein**: Titel, **Reihe**, **Beginn**, **Ende**, **Ort**, **Anmeldung öffnet am** (ohne Häkchen öffnen Sie selbst über den
   Status), **Anmeldung schließt** (mit dem Beginn der Veranstaltung oder zu einem anderen Zeitpunkt). Mit dem Häkchen **Öffentliche Seite** bekommt die
   Veranstaltung eine Seite, die alle mit dem Link öffnen ([Öffentliche Seite](templates.md#seiten-auf-der-website-einbetten)).
3. Abschnitt **Weitere Angaben** (eingeklappt): Adresse, Kontakt, **Veranstaltet von**, Bild, Dokumente, **Antworten
   änderbar bis**, **Stichtag für das Alter**. Wer die Person eintragen darf, steht unter
   [Die veranstaltende Person](calendar.md#die-veranstaltende-person-eintragen).
4. Reiter **Rollen und Plätze**: **Rolle hinzufügen** (siehe unten).
5. Reiter **Preise und Raten**: Ratenplan, Rabatte, Stornogebühr und Stornobedingungen. Das beschreibt
   [Rechnungen](../money/invoices.md#preise-und-raten-einer-veranstaltung-festlegen).
6. **Speichern**.

Eine neue Veranstaltung ist ein **Entwurf**: Niemand sieht sie. Der Status wechselt mit den Terminen: *Anmeldung öffnet*
macht sie zu **Anmeldung offen**, *Anmeldung schließt* zu **Anmeldung geschlossen**, der Beginn zu **Läuft**, das Ende zu
**Beendet** ([Status nach Termin](templates.md#den-status-nach-terminen-verstehen)). **Angekündigt** und **Archiviert** stellen Sie selbst ein.
Eine Veranstaltung, zu der Buchungen, Auslagen oder Eingangsrechnungen gehören, lässt sich nicht löschen – archivieren Sie sie.

*Weitere Funktionen hinzufügen* am Ende eines Reiters zeigt, was nur manche Veranstaltungen brauchen: **Bus**,
**Geschwisterrabatt**, **Mitgliedsrabatt**, **Mitgliedschaft für die Dauer der Veranstaltung**, **Storno** und **Preise nach
Alter oder Anmeldedatum**. Was ausgefüllt ist, bleibt sichtbar. **Entfernen** leert die Funktion beim nächsten Speichern.

### Rollen festlegen

Wer teilnimmt, nimmt **in einer Rolle** teil. Der Name ist frei (*Kind*, *Gast*, *Küche*, *Reiter:in*) und innerhalb der
Veranstaltung nur einmal erlaubt. Reiter *Rollen und Plätze* → **Rolle hinzufügen**:

| Feld | Bedeutung |
|---|---|
| **Name** | steht im Portal, in Listen, Mails und auf Rechnungen |
| **Art der Rolle** | **Teilnahme** oder **Team**. Team: Wer so eingetragen ist, sieht die Veranstaltung auch mit einer Rolle „nur eigene Veranstaltungen“ ([Rollen](../administration/roles.md#gut-zu-wissen)) und wird bei Einteilungen zuerst verteilt |
| **Plätze** | leer = unbegrenzt |
| **Reserveplätze** | werden nicht vergeben; die Warteliste beginnt früher ([Reserveplätze](registration.md#reserveplätze-vergeben)) |
| **Mindestalter**, **Höchstalter** | zählen am Beginn der Veranstaltung oder am **Stichtag für das Alter** |
| **Anmeldung durch** | **Erziehungsberechtigte**, **Person selbst** oder **Nur Team**. Vorgeschlagen wird: Teilnehmende melden die Erziehungsberechtigten an, Team-Personen nur das Team. Ohne Kinder gibt es nur *Person selbst* und *Nur Team* |
| **Preis** | der Preis der Rolle |
| **Fragen bei der Anmeldung** | ein Formular mit Fragen ([Formulare](forms.md#fragen-einer-veranstaltung-verwenden)) |
| **Neue Anmeldungen kommen auf die Warteliste** | niemand bekommt direkt einen Platz; das Team vergibt sie ([Warteliste](registration.md#die-warteliste-führen)) |

Eine Rolle mit Anmeldungen lässt sich nicht löschen. Eine Anmeldung ist immer **verbindlich**: Wer einen Platz bekommt, ist
angemeldet. Soll das Team auswählen, setzen Sie bei der Rolle das Häkchen *Neue Anmeldungen kommen auf die Warteliste*.

Wer sich im Portal anmeldet, wählt eine passende Rolle (Alter und Anmeldung durch müssen stimmen). In einer Veranstaltung hat
eine Person eine Rolle: Eine zweite Anmeldung derselben Person wird abgelehnt, solange die erste nicht storniert ist. Das Team
kann sie bewusst in einer zweiten Rolle anmelden.

### Die Seiten einer Veranstaltung kennen

Oben in jeder Veranstaltung stehen Reiter (Sie sehen nur die, für die Sie das Recht haben):

- **Anmeldungen**: wer angemeldet ist, die Warteliste, Platzangebote ([Anmeldung und Warteliste](registration.md)).
- **Bearbeiten**: das Formular oben.
- **Zeitplan**: die Termine der Veranstaltung und die Automatisierungen davor und danach.
- **Gruppen, Zimmer, Dienste**: die Einteilung (unten).
- **Listen**: Teilnehmerlisten, Bus, Mappe ([Listen und Mappe](lists.md)).
- **Wiederkehrende Termine**: nur bei einem Termin einer Wiederholung.

In der Veranstaltungsliste öffnen **Anmeldungen** und **Listen** direkt aus der Zeile. *Veranstaltung absagen*, *Findet doch
statt* und *Löschen* stehen oben rechts unter **Weitere Aktionen**.

### Den Bus planen

1. Reiter *Allgemein* → **Weitere Funktionen hinzufügen → Bus**: **Sitzplätze im Bus** eintragen (ohne Fahrerin oder Fahrer).
2. Zuerst fahren alle mit, die einen Platz haben (angemeldet, bestätigt). Wer anders kommt, bei dem nehmen Sie in der Liste der
   Anmeldungen das Häkchen **Fährt mit dem Bus** weg. Für mehrere auf einmal: Zeilen anhaken, **N ändern**, *Bus* anhaken.
3. Über der Liste steht, wie voll der Bus ist: *Bus: 48 von 50 Plätzen belegt, 2 frei. Nicht im Bus: 6.* Sind es zu viele,
   steht dort *Bus überbucht*.
4. Im Reiter *Listen* gibt es die **Busliste** (zum Abhaken von Hin- und Rückfahrt) und **Nicht im Bus** (mit Telefonnummer).

Ohne Bus erscheint nirgends etwas davon.

### Gruppen, Zimmer und Dienste einteilen

Reiter **Gruppen, Zimmer, Dienste**: Kasmin schlägt vor, wer in welche Gruppe, welches Zimmer oder welchen Dienst kommt.

1. **Neue Einteilung**: Art (*Gruppen*, *Zimmer*, *Dienst*), Name, **Wie viele** und auf Wunsch die **Plätze je Einheit** (bei
   Zimmern die Betten). Unter **Wer eingeteilt wird** stehen die Rollen.
2. Einstellen, worauf der Vorschlag achtet: **Alter mischen**, **Geschlechter mischen** (Gruppen), **Geschlechter trennen**
   (Zimmer) und bei den Geschwistern *getrennt*, *zusammen* oder *wie es kommt*. Team-Personen werden zuerst verteilt, eine je Gruppe.
3. **Vorschlag für alle ohne Platz** füllt die Gruppen. Wer nicht hineinpasst, bleibt unter *Noch nicht eingeteilt*.
4. Von Hand ändern: Jede Person hat eine Auswahl, mit der sie in eine andere Gruppe wechselt. Im Kasten einer Gruppe ändern Sie
   Namen, **Notiz** (z. B. wer leitet) und Plätze. **Eine mehr** fügt eine Gruppe hinzu.
5. Spätere Anmeldungen teilt der Vorschlag nach; wer schon einen Platz hat, wird **nie verschoben**. **Neu beginnen** nimmt alle heraus.
6. **Listen drucken** gibt jede Einteilung als PDF, XLSX oder CSV aus. Gelbe Hinweise zeigen, was zu prüfen ist (Person ohne
   Platz, volles Zimmer, gemischtes Zimmer).

Der Vorschlag nutzt Geschlecht und Geburtsdatum; fehlt das Geschlecht, wird die Person ohne Rücksicht darauf eingeteilt.

### Eine Veranstaltung absagen

1. In der Veranstaltung oben rechts **Weitere Aktionen → Veranstaltung absagen** (bei einem Termin einer Wiederholung:
   **Diesen Termin absagen**).
2. Der Dialog nennt die Folgen mit den echten Zahlen, z. B. *38 Personen sind angemeldet … 12 offene Rechnungen*. Wählen Sie:
   - **Nachricht „Absage der Veranstaltung“ an die Angemeldeten schicken** (voreingestellt; ausschalten, wenn Sie alle schon
     angerufen haben),
   - **Auch die Anmeldungen und ihre offenen Rechnungen stornieren** (voreingestellt aus; braucht das Recht *Finanzen:
     bearbeiten*): Die Rechnungen werden mit einer Gutschrift storniert, Bezahltes wird ein Guthaben mit Vorschlag zur Rückzahlung,
   - bei bezahlten Anzahlungen **Anzahlungen sofort ins Ergebnis buchen?** (nur mit Buchhaltung, siehe
     [Anzahlungen](../accounting/advanced.md#anzahlungen-für-spätere-veranstaltungen)).
3. Tippen Sie zur Bestätigung das Wort **absagen** und klicken Sie auf den Knopf, z. B. **Ja, Veranstaltung absagen und 38
   E-Mails verschicken**.

Die Veranstaltung bleibt in den Listen, im Kalender und auf der öffentlichen Seite als abgesagt markiert; anmelden geht nicht mehr.
Automatische Zahlungserinnerungen und die Warteliste ruhen, solange sie abgesagt ist. **Weitere Aktionen → Findet doch
statt** (mit Wahl des neuen Status) holt sie zurück; abgesagte Anmeldungen bleiben storniert, und niemand bekommt eine Mail –
informieren Sie die Personen mit einer [Aussendung](../communication/mailings.md). Den Status *Abgesagt* gibt es im
Formular nicht: Nur diese Aktion informiert die Angemeldeten. Den Text bestimmt die Mailvorlage *Absage der Veranstaltung*.

## Typische Fehler

- **Niemand kann sich anmelden.** Meist fehlt eine Rolle, der Status ist noch *Entwurf* oder *Angekündigt*, oder die Anmeldung
  hat noch nicht geöffnet. *Anmeldung schließt* ohne eigene Zeit heißt: mit dem Beginn.
- **Das Kind erscheint im Portal nicht.** Das Alter passt nicht zu Mindest- und Höchstalter der Rolle, oder bei der Rolle steht
  *Anmeldung durch* auf *Person selbst* oder *Nur Team*.
- **Die Rolle lässt sich nicht löschen.** Es gibt schon Anmeldungen in dieser Rolle.
- **Eine Veranstaltung ist „abgesagt“, aber niemand weiß es.** Haben Sie die Nachricht abgewählt? Schicken Sie eine Aussendung.

## Verwandte Themen

- [Anmeldung und Warteliste](registration.md)
- [Formulare](forms.md)
- [Vorlagen und Kopieren](templates.md)
- [Rechnungen](../money/invoices.md) – Preise, Raten, Rabatte, Storno
- [Anmeldungen im Portal](../portal/registrations.md)
