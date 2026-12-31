# Dashboard und Statistik

## Wofür ist das?

Das **Dashboard** ist die Startseite der Verwaltung: Es zeigt, was heute ansteht, wie die nächsten Veranstaltungen gebucht sind und
was Ihre Aufmerksamkeit braucht. Die **Suche** findet Personen, Veranstaltungen und Rechnungen. Die **Statistik** zählt Teilnehmende,
Altersgruppen, Kosten und Einnahmen je Veranstaltung. Wer wie viel davon sieht, hängt von der [Rolle](roles.md) ab.

## Beispiel

Am Montagmorgen öffnet Julia Steiner vom **Ferienlager Waldwiese** das Dashboard. Unter *Nächste Veranstaltungen* steht bei der Reihe
*Ferienlager*: Beginn in 41 Tagen, 114 Anmeldungen, 3 auf der Warteliste, 6 freie Plätze. Unter *Heute zu tun* stehen *Wartende Freigaben: 2* und
*Zahlungen zuordnen: 5*. Darüber warnt eine rote Zeile: *Bus überbucht: Ferienlager 2027 – 2 zu viel*. Julia öffnet die Freigaben,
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

Am Anfang sehen Sie diese Blöcke; Sie können sie [anordnen, wie Sie möchten](#das-dashboard-anpassen). Ein Block zeigt nur, was Ihre Rolle erlaubt.

- **Heute zu tun:** zuerst die Warnungen (zum Beispiel *Bus überbucht*, *Anmeldeschluss in 3 Tagen*), dann nur, was eine Zahl über 0 hat:
  *Wartende Freigaben*, *Mails zur Freigabe*, *Einsendungen zu prüfen*, *Mögliche doppelte Einträge*, *Unzustellbare Adressen*, *Löschanfragen*,
  *Mailprotokoll: unzustellbar (30 Tage)* und *Zahlungen zuordnen* – nur Listen, die Sie öffnen dürfen. Jede Zeile führt zu ihrer Liste.
- **Nächste Veranstaltungen:** je Veranstaltungsreihe die nächste Veranstaltung mit Tagen bis zum Beginn, Anmeldungen, Warteliste, freien
  Plätzen, Plätzen je Rolle und den letzten drei Anmeldungen. Wer Finanzen sieht, sieht auch bezahlte, offene und überfällige Rechnungen. Der
  Titel öffnet die Anmeldungen der Veranstaltung.
- **Finanzen:** offene und überfällige Rechnungen, Zahlungen zuordnen, letzter Bankimport.
- **Formulare für Veranstaltungen:** wie viele bestätigt sind und wie viele fehlen – nur Zahlen, kein Inhalt.
- **Nächste Automatisierungen** der kommenden 14 Tage und fehlgeschlagene Läufe ([Automatisierungen](automations.md)).

**Systemhinweise** für Administrator:innen stehen über den Blöcken ([Systemstatus](system.md)).

### Das Dashboard anpassen

Klicken Sie oben rechts auf **Dashboard anpassen** und am Ende auf **Fertig**. Jede Änderung ist sofort gespeichert; die Meldung hat
*Rückgängig*. Es gibt zwei Bereiche:

| Bereich | Wer sieht ihn | Wer ändert ihn |
|---|---|---|
| **Allgemeiner Bereich** | alle, die in der Verwaltung arbeiten | Administrator:innen |
| **Persönlicher Bereich** | nur Sie – auch Administrator:innen nicht | Sie |

Der allgemeine Bereich ist am Anfang leer und erscheint erst, wenn eine Administrator:in einen Block hineinstellt, z. B. einen Text mit einer
Ankündigung.

- **Block hinzufügen:** Wählen Sie aus der Liste, was Sie brauchen; bei jedem Eintrag steht, was er zeigt. Ein Bereich hat höchstens 20 Blöcke.
- **Verschieben:** Ziehen Sie den Block am Griff links oben. **Größe ändern:** Ziehen Sie an der Ecke rechts unten. Die anderen Blöcke machen Platz.
- **Mit der Tastatur oder am Tablet:** Das Menü **⋮** des Blocks hat *Nach oben*, *Nach unten*, *Nach links*, *Nach rechts*, *Breiter*, *Schmäler*,
  *Höher* und *Niedriger*. Auf dem Griff verschieben die Pfeiltasten den Block, mit der Umschalttaste ändern sie die Größe.
- **Einstellen** (Menü **⋮**): ein eigener Titel und je nach Block z. B. die Gruppe oder die Zahl der Tage.
- **Entfernen** (Menü **⋮**) oder **Standard wiederherstellen** für den ganzen Bereich.
- **Am Handy** stehen die Blöcke untereinander; das Menü schiebt sie nach oben und unten.

*Rückgängig* nimmt nur die eigene Änderung zurück; was seither jemand geändert hat, bleibt. Schreiben zwei Personen (oder zwei Fenster) in dieselbe
Notiz, wird nichts überschrieben: Kasmin zeigt die neuere Fassung unter Ihrem Text, und Sie wählen, welche bleibt.

Ein Block ist so hoch wie sein Inhalt, bis Sie ihm eine Höhe geben; was dann nicht hineinpasst, lässt sich im Block scrollen.

| Block | Zeigt | Wer sieht ihn |
|---|---|---|
| Text | einen eigenen Text mit Überschriften, Listen und Links (keine Bilder) | alle |
| Notizen, Aufgabenliste | eine Notiz; Aufgaben zum Abhaken. Im allgemeinen Bereich schreiben Administrator:innen, die anderen lesen | alle |
| Schnellzugriff | Links zu Seiten in Kasmin oder im Internet | alle |
| Nächste Geburtstage | Name, Tag und Alter; alle oder eine Gruppe, für bis zu 366 Tage | Recht *Personen* |
| Nächste Termine | die nächsten Veranstaltungen mit Datum und Ort | Recht *Veranstaltungen* |
| Personenzähler | Mitglieder, alle Personen oder die einer Gruppe, mit oder ohne Untergruppen | Recht *Personen* |
| Neue Anmeldungen | wer sich in den letzten Tagen angemeldet hat | Recht *Veranstaltungen* |
| Finanzen, Nächste Automatisierungen | siehe oben | Recht *Finanzen* bzw. *Automatisierungen* |
| Systemhinweise | die offenen Hinweise hier statt ganz oben auf der Seite | Administrator:innen |
| Neu in Kasmin | die letzten Versionen mit Links zu den Änderungen | alle |

Was ein Block im allgemeinen Bereich zeigt, hängt davon ab, wer schaut, nicht davon, wer ihn hingestellt hat: Wer nur für eigene Veranstaltungen
eine Rolle hat, sieht nur diese Veranstaltungen und deren Personen, und wer keine Rechnungen sehen darf, sieht den Block *Finanzen* gar nicht.
Kein Block zeigt Gesundheitsdaten.

Ihr persönlicher Bereich gehört zur Kopie Ihrer Daten, die Sie im Portal selbst herunterladen (*Kopie meiner Daten*). Er wird gelöscht, wenn Sie anonymisiert
oder gelöscht werden.

### Suchen

Drücken Sie `Strg+K` (Mac: `⌘K`) oder klicken Sie auf das Suchfeld bzw. die Lupe oben. Kasmin findet **Personen** (auch nach E-Mail-Adresse),
**Veranstaltungen** und **Rechnungen** (nach Nummer, Zahlungsreferenz oder zahlungspflichtiger Person).

### Das Portal einer Person ansehen

Auf der Seite einer Person: **Portal dieser Person ansehen** (nur Administrator:innen, weil auch Gesundheitsbögen sichtbar sind). Das Portal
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

Beispiel *Ferienlager Waldwiese 2027*, 120 Teilnehmende:

```text
 Verrechnet                              40.800,00
 Kosten (für die Veranstaltung gebucht)  27.600,00
   – Unterkunft                          18.000,00   (Anzahlung von 2026, umgebucht)
   – Verpflegung                          9.600,00
 Ergebnis                                13.200,00
 Kosten pro teilnehmender Person (120)      230,00
```

Kosten ohne Veranstaltung zählen für keine. Ohne Buchhaltung zeigt der Abschnitt nur die Einnahmen.

### Mit Listen und Formularen arbeiten

- **Listen merken sich** Suche, Filter und Sortierung für die Sitzung. Aktive Filter stehen als Chips über der Liste.
- **Felder werden geprüft, sobald Sie sie verlassen:** Was nicht stimmen kann, wird rot, mit einem Satz, was dort hingehört. Die Meldung verschwindet,
  während Sie korrigieren. Ältere Werte, die Sie nicht ändern, lässt Kasmin in Ruhe.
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
