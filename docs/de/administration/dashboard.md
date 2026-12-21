# Dashboard und Statistik

## Wofür ist das?

Das **Dashboard** ist die Startseite der Verwaltung: Es zeigt, was heute ansteht, wie die nächsten Veranstaltungen gebucht sind und
was Ihre Aufmerksamkeit braucht. Die **Suche** findet Personen, Veranstaltungen und Rechnungen. Die **Statistik** zählt Teilnehmende,
Altersgruppen, Kosten und Einnahmen je Veranstaltung. Wer wie viel davon sieht, hängt von der [Rolle](roles.md) ab.

## Beispiel

Am Montagmorgen öffnet Lena Beispiel vom **Ferienlager Waldwiese** das Dashboard. Der Block der Reihe *Ferienlager* sagt: Beginn in
41 Tagen, 62 Anmeldungen, 3 auf der Warteliste, 6 freie Plätze. Unter *Heute zu tun* stehen *Wartende Freigaben: 2* und
*Zahlungen zuordnen: 5*. Darüber warnt eine rote Zeile: *Bus überbucht: Ferienlager 2027 – 2 zu viel*. Lena öffnet die Freigaben,
dann die Zahlungen, und die Zeile *Alles erledigt – nichts wartet.* ersetzt die Liste.

## So geht’s

### Sich in der Verwaltung zurechtfinden

Oben stehen die fünf **Bereiche**: **Personen**, **Veranstaltungen**, **Kommunikation**, **Finanzen** und **Administration**. Links steht
die Navigation des geöffneten Bereichs. Sie sehen nur Bereiche, deren Seiten Sie öffnen dürfen. Das Logo oben links führt zum Dashboard;
*Meine Benachrichtigungen* finden Sie im Benutzermenü oben rechts. Am Handy stehen die Bereiche im Menü, mit **Dashboard** als erstem
Eintrag.

| Bereich | Enthält |
|---|---|
| Personen | Personen, Gruppen, Mitgliedsarten, Stammdatenfelder; Doppelte Einträge und Importe; Formulare, öffentliche Formulare, Einsendungen |
| Veranstaltungen | Veranstaltungen und Reihen, Kalender, Statistik, Vorlagen |
| Kommunikation | Aussendungen, Mailvorlagen, Mailprotokoll, Zu drucken (Briefe per Post), unzustellbare Adressen, Newsletter |
| Finanzen | Rechnungen, Zahlungen, Auslagen und – wenn eingeschaltet – die Buchhaltung ([Menü](../accounting/do-i-need-it.md)) |
| Administration | Einstellungen, Rollen, E-Mail-Versand, Datenschutz, Audit-Protokoll, API-Tokens, Webhooks, Automatisierungen, Systemstatus, Datensicherungen, Aktualisierung |

### Das Dashboard lesen

- **Ein Block je Veranstaltungsreihe** mit der nächsten Veranstaltung: Tage bis zum Beginn, Anmeldungen, Warteliste, freie Plätze, Plätze
  je Rolle und die letzten drei Anmeldungen. Wer Finanzen sieht, sieht auch bezahlte, offene und überfällige Rechnungen. Der Titel
  öffnet die Anmeldungen der Veranstaltung.
- **Heute zu tun:** zuerst die Warnungen (zum Beispiel *Bus überbucht*, *Anmeldeschluss in 3 Tagen*), dann nur, was eine Zahl über 0 hat:
  *Wartende Freigaben*, *Mails zur Freigabe*, *Anmeldungen der letzten 7 Tage*, *Einsendungen zu prüfen*, *Mögliche doppelte Einträge*,
  *Unzustellbare Adressen*, *Löschanfragen*, *Mailprotokoll: unzustellbar (30 Tage)* und *Zahlungen zuordnen*. Jede Zeile führt zur Liste.
- **Finanzen** (nur mit Recht für Finanzen): offene und überfällige Rechnungen, Zahlungen zuordnen, letzter Bankimport.
- **Formulare für Veranstaltungen:** wie viele bestätigt sind und wie viele fehlen – nur Zahlen, kein Inhalt.
- **Nächste Automatisierungen** der kommenden 14 Tage und fehlgeschlagene Läufe ([Automatisierungen](automations.md)).
- **Systemhinweise** für Administrator:innen ([Systemstatus](system.md)).

### Suchen

Drücken Sie `Strg+K` (Mac: `⌘K`) oder klicken Sie auf das Suchfeld bzw. die Lupe oben. Kasmin findet **Personen** (auch nach E-Mail-Adresse),
**Veranstaltungen** und **Rechnungen** (nach Nummer, Zahlungsreferenz oder zahlungspflichtiger Person).

### Das Portal einer Person ansehen

Auf der Seite einer Person: **Portal dieser Person ansehen** (nur Administrator:innen, weil auch Sicherheitsblätter sichtbar sind). Das Portal
öffnet sich so, wie die Person es sieht, nur zum Lesen. Ein Balken zeigt die Vorschau an und beendet sie. Beginn und Ende stehen im
[Audit-Protokoll](privacy.md#das-audit-protokoll).

### Die Statistik verwenden

*Veranstaltungen → Statistik*. Wählen Sie eine **Veranstaltung** und eine **Rolle**; Sie sehen:

1. **Altersverteilung** zu Beginn der Veranstaltung.
2. **Altersgruppen für Aktivitäten:** Kasmin teilt die Teilnehmenden in 2 bis 5 etwa gleich große Gruppen, die Jüngsten zuerst. Mit
   **Export** wählen Sie die Felder je Person (zum Beispiel Gruppe, Vorname, Nachname, Alter bei Beginn) und Excel, CSV oder PDF.
   Dazu brauchen Sie das Recht, Personen zu sehen; der Export wird protokolliert, Gesundheitsangaben gibt es hier nicht.
3. **Kosten und Einnahmen** und **Ermäßigungen** (nur mit Recht für Finanzen), siehe unten.
4. **Teilnehmende pro Veranstaltung** einer Reihe: *wiederkehrend* (schon bei einer früheren Veranstaltung der Reihe dabei, in
   irgendeinem Jahr) und *neu*.
5. **Mitglieder an einem Stichtag** oder in einem Zeitraum.

### Die Kosten einer Veranstaltung verstehen

Die **Einnahmen** kommen aus den gültigen Rechnungen der Veranstaltung; eine stornierte oder korrigierte zählt nicht. Die **Kosten**
kommen aus der Buchhaltung: jede Buchungszeile auf einem Aufwandskonto, die die Veranstaltung nennt – Auslagen, Eingangsrechnungen und
eingegebene Buchungen, bei denen Sie die **Veranstaltung** gewählt haben. Eine Anzahlung aus einer früheren Periode zählt, sobald Kasmin sie
in die Periode der Veranstaltung umbucht; bis dahin steht sie unter der Tabelle. Die Umlage der Verwaltung zählt nicht.

Beispiel *Ferienlager Waldwiese 2029*, 20 Teilnehmende:

```text
 Verrechnet                               8.400,00
 Kosten (für die Veranstaltung gebucht)   2.936,60
   – Unterkunft                           1.000,00   (Anzahlung von 2027, umgebucht)
   – Verpflegung                          1.840,00
   – Fahrtkosten                             96,60
 Ergebnis                                 5.463,40
 Kosten pro teilnehmender Person (20)       146,83
```

Kosten ohne Veranstaltung zählen für keine. Ohne Buchhaltung zeigt der Abschnitt nur die Einnahmen.

### Mit Listen und Formularen arbeiten

- **Listen merken sich** Suche, Filter und Sortierung für die Sitzung. Aktive Filter stehen als Chips über der Liste.
- **Datumsfelder** nehmen getippte Daten in vielen Schreibweisen: `18.12.2026`, `18.12.26`, `18122026` oder `2026-12-18`. Der Tag steht immer zuerst.
- **Entwürfe:** Beim Anlegen oder Bearbeiten einer Veranstaltung und einer Aussendung speichert der Browser alle paar Sekunden einen
  Entwurf. Nach einem Absturz bietet die Leiste *Ungespeicherter Entwurf vom …* **Wiederherstellen** oder **Verwerfen** an. Der Entwurf liegt nur in
  diesem Browser; verwerfen Sie ihn an einem gemeinsamen Computer.
- **Am Handy** zeigen Listen nur Name, Status und die wichtigste Zahl.

## Typische Fehler

- **Ein Bereich oder eine Seite fehlt.** Ihre Rolle darf sie nicht öffnen ([Rollen](roles.md)). Die Buchhaltung gibt es nur, wenn sie
  eingeschaltet ist.
- **Die Kosten der Veranstaltung sind 0.** Bei der Buchung fehlt die Veranstaltung; wählen Sie sie in der Auslage, der Eingangsrechnung
  oder der Buchungszeile.
- **Die Suche findet eine Person nicht.** Wer nur für eigene Veranstaltungen eine Rolle hat, findet nur deren Personen.
- **Ein Filter „klebt“.** Die Liste merkt ihn sich; entfernen Sie ihn mit dem × am Chip über der Liste.

## Verwandte Themen

- [Rollen und Rechte](roles.md)
- [Automatisierungen und Freigaben](automations.md)
- [Systemstatus](system.md)
- [Veranstaltungen](../events/events.md)
- [Buchen](../accounting/bookings.md)
