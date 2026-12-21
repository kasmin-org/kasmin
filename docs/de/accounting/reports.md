# Berichte und Exporte

## Berichte

<a id="reports"></a>

Berichte machen aus den Buchungen die Übersichten, die Vorstand, Rechnungsprüfung und Steuerberatung brauchen. *Finanzen → Berichte* öffnet
mit der Einnahmen-Ausgaben-Rechnung der [Buchungsperiode](do-i-need-it.md#booking-period) des Menüs; oben wählen Sie den Bericht und die
Periode oder den Stichtag.

| Bericht | Zeigt | Für |
|---|---|---|
| **Einnahmen-Ausgaben-Rechnung** | Geld, das herein- und hinausging, nach Zweck | eine Periode, auf Wunsch eine Kostenstelle |
| **Vermögensübersicht** | was der Verein hat und schuldet, und wofür das Vermögen da ist (die Fonds) | einen Tag, auf Wunsch im Vergleich mit einem zweiten |
| Kontoblatt | alle Zeilen eines Kontos mit laufendem Stand | von – bis |
| Offene Posten | was Personen schulden und was ihnen geschuldet wird (vertraulich) | einen Tag |
| Offene Eingangsrechnungen | was der Verein Lieferant:innen noch schuldet | einen Tag |
| **Journal** | jede Buchung mit ihren Zeilen (vertraulich) | eine Periode |
| Kostenstellen | Erträge, Aufwände, Umlage, Ergebnis je Kostenstelle – nur mit Kostenstellen | eine Periode |
| Budget (Plan und Ist) | nur mit [Budgets](chart-of-accounts.md#budget) | eine Periode |
| Fondsspiegel | Anfang, Ergebnis, Umbuchungen, Ende je Fonds – nur mit Fonds | eine Periode |
| Bilanz, Erfolgsrechnung, Anlagenspiegel | nur mit [Anlagen und Abgrenzungen](chart-of-accounts.md#anlagen-und-abgrenzungen-für-die-bilanz) | Tag bzw. Periode |

Jeder Bericht lässt sich als Excel, CSV oder PDF herunterladen; der Download steht im Protokoll. Das Journal gibt es nur als Excel oder CSV
(ein Jahr hat zu viele Buchungen für ein PDF) und erscheint auf der Seite seitenweise, je 100 Buchungen. Von jedem anderen Bericht zeigt die Seite
höchstens 1.000 Zeilen; die Downloads haben alle. Eine noch offene Periode ist *vorläufig*, es können Buchungen dazukommen.

Oben stehen zwei weitere Knöpfe: **Berichtspaket (PDF)** und **Export für die Steuerberatung**, siehe unten.

## Einnahmen-Ausgaben-Rechnung und Vermögensübersicht

### Welche Abschlüsse braucht eine Organisation?

Das hängt vom Land und von der Größe ab. Für **Vereine in Österreich** (Vereinsgesetz 2002), so wie wir das Gesetz verstehen:

| Größe | Abschluss | In Kasmin |
|---|---|---|
| gewöhnliche Einnahmen **oder** Ausgaben bis 1 Million Euro – die meisten Vereine | **Einnahmen-Ausgaben-Rechnung** und **Vermögensübersicht**, innerhalb von fünf Monaten nach Ende des Rechnungsjahres | *Einnahmen-Ausgaben-Rechnung*, *Vermögensübersicht* |
| mehr als 1 Million in zwei Jahren hintereinander | **Jahresabschluss**: Bilanz und Gewinn- und Verlustrechnung | *Bilanz*, *Erfolgsrechnung* (mit *Anlagen und Abgrenzungen*) |
| mehr als 3 Millionen in zwei Jahren hintereinander | erweiterter Jahresabschluss mit Anhang, von einer Abschlussprüferin geprüft | Bilanz und Erfolgsrechnung (mit *Anlagen und Abgrenzungen*) als Grundlage; Anhang und Prüfung außerhalb von Kasmin |

Die Rechnungsprüfer:innen prüfen binnen vier Monaten nach der Einnahmen-Ausgaben-Rechnung – dafür ist das [Berichtspaket](#berichtspaket-für-die-rechnungsprüfung)
da. **Bitte klären Sie mit Ihrer Steuerberatung**, welche Abschlüsse Sie brauchen: Die Grenzen sind unser Verständnis des Gesetzes,
Umsatzsteuer und andere Länder haben eigene Regeln.

### Einnahmen-Ausgaben-Rechnung: Geld herein, Geld hinaus

Sie zählt **Geld, wenn es fließt**: was in der Periode auf die Bank- und Kassakonten kam und von ihnen wegging, und wofür. Kasmin führt dafür
keine zweite Buchhaltung; sie wird aus den normalen Buchungen abgeleitet. Eine bezahlte Rechnung zählt mit ihren Erträgen und Ermäßigungen
im Jahr der Zahlung, eine ausbezahlte Auslage als Ausgabe auf ihrem Konto. Geldbewegungen, die weder Einnahme noch Ausgabe sind (ein Darlehen,
ein Guthaben, das noch niemand verbraucht hat, Geld zwischen eigenen Konten), stehen als *sonstige Ein- und Auszahlungen* getrennt, damit die
Rechnung aufgeht:

> Geldbestand am Anfang + Einnahmen − Ausgaben ± sonstige Ein- und Auszahlungen = Geldbestand am Ende

Die letzte Zeile, *Kontrolle (muss 0 sein)*, zeigt genau das.

**Beispiel, ein Jahr in zwei Sichten:** Ein kleiner Verein, Periode 2027. Er verrechnet drei Mitgliedsbeiträge zu 50,00, zwei werden bezahlt;
im Dezember gibt er eine Auslage über 80,00 frei, die er erst im Jänner 2028 erstattet.

| | Erfolgsrechnung (nach Verrechnung) | Einnahmen-Ausgaben-Rechnung (nach Zahlung) |
|---|---:|---:|
| Mitgliedsbeiträge | 150,00 | 100,00 |
| Material | 80,00 | – |
| **Ergebnis** | **70,00** | **100,00** |

Der Unterschied (30,00) ist genau das, was noch offen ist: der unbezahlte Beitrag (−50,00) und die noch nicht erstattete Auslage (+80,00). Im
Jahr 2028 ist die Erstattung eine Ausgabe von 2028. Beide Sichten gibt es immer; welche Sie abgeben, hängt vom Abschluss ab (Tabelle oben).

**Anzahlungen:** Mit [Anlagen und Abgrenzungen](advanced.md#anzahlungen-für-spätere-veranstaltungen) ist eine Anzahlung für eine spätere
Veranstaltung in der Einnahmen-Ausgaben-Rechnung Ausgabe oder Einnahme des Jahres, in dem das Geld fließt, in der Erfolgsrechnung erst im Jahr
der Veranstaltung. **Lassen Sie diese Behandlung von Ihrer Steuerberatung bestätigen.**

### Vermögensübersicht

Sie zeigt an einem Tag, was der Verein **hat** und was er **schuldet**: Geld (jedes Bank- und Kassakonto), Forderungen und anderes
Vermögen, Schulden (offene Auslagen, Guthaben, Verbindlichkeiten). **Reinvermögen** = Vermögen − Schulden. Darunter steht, wofür es da ist: die
Fonds und das noch nicht abgeschlossene Ergebnis. Reinvermögen und Fonds sind immer gleich. *Vergleichen mit* fügt einen zweiten Tag hinzu, z. B.
den Tag vor Beginn der Periode. Die **Bilanz** hat dieselben Zahlen in der formalen Ordnung der doppelten Buchhaltung.

### Grenzen

- Bezahlt eine Buchung nur einen Teil eines offenen Postens, wird der Teil anteilig aufgeteilt.
- Ein Guthaben, das erst in einer späteren Periode verwendet wird, bleibt unter *sonstige Ein- und Auszahlungen* im Jahr, in dem das Geld kam.
- Eine Anschaffung, die als Anlage geführt wird, steht unter den sonstigen Auszahlungen; eine Abschreibung ist nie eine Ausgabe. Soll
  kleine Ausrüstung als Ausgabe erscheinen, buchen Sie sie auf ein Aufwandskonto.
- Eine Rechnung oder Auslage aus der Zeit **vor dem Start der Buchhaltung**, die danach bezahlt wird, ist eine Einnahme bzw. Ausgabe in dem Jahr,
  in dem das Geld fließt – mit dem Konto ihrer Positionen. Die Erfolgsrechnung ändert sich nicht. Auch das bestätigt Ihre Steuerberatung.
- Die **Umsatzsteuer** ist nicht Teil der Buchhaltung von Kasmin.

## Berichtspaket für die Rechnungsprüfung

*Finanzen → Berichte → Berichtspaket (PDF)*, Periode wählen: ein PDF mit

- einem **Deckblatt**: Organisation, Periode, Stand (abgeschlossen am … von …, oder *offen – vorläufig*), Kennzahlen (Einnahmen, Ausgaben und
  Überschuss, Geldbestand am Anfang und Ende, Reinvermögen, Zahl der Buchungen), **Kontrollen**, die aufgehen müssen, und dem Inhalt;
- der Einnahmen-Ausgaben-Rechnung, der Vermögensübersicht am Anfang und Ende, den offenen Posten und – wenn es sie gibt – Kostenstellen, Budget,
  Fondsspiegel, Anlagenspiegel, offenen Eingangsrechnungen, und mit Anlagen und Abgrenzungen auch Bilanz und Erfolgsrechnung. Das Journal selbst
  gibt es als Excel oder CSV; das Paket nennt die Zahl der Buchungen.

Jede Seite trägt den Titel, das Datum des Pakets und *Seite n / m*. Es enthält Namen von Personen (offene Posten) und ist als vertraulich
gekennzeichnet; das Erstellen steht im Protokoll. Am besten erstellen Sie es nach dem [Abschluss](closing.md#abschluss) – davor sagt das Deckblatt,
dass alle Zahlen vorläufig sind. Belegdateien sind nicht Teil des Pakets: Die Rechnungsprüfung öffnet sie unter *Finanzen → Buchungen*. Wer
prüft, bekommt die Rolle **Rechnungsprüfung**: Sie liest alles und ändert nichts ([Rollen und Rechte](../administration/roles.md)).

## Export für die Steuerberatung

*Finanzen → Berichte → Export für die Steuerberatung*: alle Buchungen einer Periode als CSV-Datei (Strichpunkte). Sie wählen die **Periode**, den
**Aufbau** und ob **Mit Namen von Personen**. Jeder Export steht im Protokoll.

- **Kasmin:** eine Zeile je Buchungszeile mit allen Spalten (Datum, Buchungsnummer, Beleg, Konto und Kontonummer, Gegenkonto, Soll, Haben,
  Kostenstelle, Fonds, Person, Text, Notiz der Zeile, Art, Storniert Buchung, Veranstaltung). UTF-8 mit Byte-Order-Mark; Excel zeigt Umlaute
  richtig. Neue Spalten kämen nur hinten dazu.
- **Buchhaltungsprogramm:** eine Zeile je Konto und Gegenkonto, Betrag immer positiv, mit den Spaltennamen des DATEV-Buchungsstapels
  (*Umsatz*, *Soll/Haben-Kennzeichen*, *Konto*, *Gegenkonto (ohne BU-Schlüssel)*, *Belegdatum*, *Belegfeld 1*, *Buchungstext*, *KOST1 - Kostenstelle*);
  BMD nennt dieselben Felder ähnlich. Windows-1252 mit Windows-Zeilenenden.

**Grenzen – bitte stimmen Sie den Import mit Ihrer Steuerberatung ab; wir konnten ihn mit diesen Programmen nicht testen:**

- Es ist **nicht** das DATEV-Format mit Kopfzeile (*EXTF*). Die Steuerberatung richtet einmal eine Feldzuordnung ein.
- Der Import braucht die **Kontonummern aus dem Kontenplan Ihrer Steuerberatung** ([Nummern](chart-of-accounts.md#konten-und-gruppen-bearbeiten)); das
  Exportfenster nennt, wie viele Konten der Periode keine haben.
- **Keine Umsatzsteuer:** Der Steuercode bleibt leer.
- Texte über 60 Zeichen und Belegnummern über 36 werden gekürzt; Zeichen, die Windows-1252 nicht kennt, werden zu `?`.
- Abschluss- und Umlagebuchungen sind Teil der Datei, aber Steuerberatungen buchen den Jahresabschluss meist selbst: Exportieren Sie vor dem
  Abschluss oder lassen Sie die Zeilen der Arten *Abschluss* und *Umlage* weg.

### Namen von Personen

Ohne **Mit Namen von Personen** steht in der Spalte *Person* die **öffentliche ID** der Person, und die Notizen der Zeilen fehlen. Die Texte der
Buchungen bleiben, wie gebucht; automatische Buchungen nennen dort die zahlende Person, wie es ein Kontoauszug tut. Wählen Sie Namen nur, wenn die
Steuerberatung sie braucht.

## Verwandte Themen

- [Ein Vereinsjahr als Beispiel](example-year.md)
- [Eröffnung und Abschluss](closing.md)
- [Kontenplan, Kostenstellen und Fonds](chart-of-accounts.md)
- [Rollen und Rechte](../administration/roles.md)
