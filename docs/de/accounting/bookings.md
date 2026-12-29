# Buchen

## Wofür ist das?

Hier legen Sie Buchungsperioden an und tragen Einnahmen, Ausgaben und andere Buchungen ein. Die meisten Buchungen macht Kasmin selbst aus Rechnungen, Zahlungen und Auslagen; von Hand buchen Sie nur, was Kasmin nicht kennt, etwa eine Spende, Bankspesen oder ein Darlehen.

## Perioden

<a id="periods"></a>

Eine Buchungsperiode ist der Zeitraum, für den Sie Bücher führen und abschließen – meist das Kalenderjahr, möglich ist jeder Zeitraum,
z. B. 19. Oktober bis 18. Oktober. Jeder Beleg und jede Buchung gehört über sein Datum zu genau einer Periode. Die erste Periode
startet die Buchhaltung.

**Kasmin legt nie selbst eine Periode an**, auch nicht für eine Rechnung oder Zahlung. Legen Sie die nächste einige Wochen vor dem
Ende der laufenden an. So geht's:

1. *Finanzen → Perioden → Neue Periode*: *Name*, *Von*, *Bis* (nach der ersten Periode schließt *Von* lückenlos an die vorige an).
2. Die neue Periode übernimmt die Umlageschlüssel der vorigen. Ihr Budget nur, wenn *Budgets der vorigen Periode übernehmen* angekreuzt
   ist ([Budget](chart-of-accounts.md#budget)).
3. *Periode anlegen*. In der Zeile jeder Periode stehen weitere Knöpfe: *Name und Daten ändern* (nur solange sie offen ist),
   *Umlageschlüssel*, *Budget*, *Abschließen*, *Wiedereröffnen* ([Abschluss](closing.md#abschluss)).

Die erste Periode kann nicht nach ihrer ersten Buchung beginnen und die letzte nicht vor ihrer letzten Buchung enden.

### Zu welcher Periode ein Datum gehört

Unter jedem Datumsfeld, das gebucht wird, zeigt Kasmin schon beim Tippen die Periode, z. B. *Periode „2027“: 01.01.2027 – 31.12.2027*.
Ein Tag, an dem nicht gebucht werden kann, ist sofort ein Fehler, noch vor dem Speichern:

| Der Tag liegt … | Was tun |
|---|---|
| vor der ersten Periode | einen späteren Tag wählen, oder eine Periode davor anlegen (nur solange die erste offen ist) |
| nach der letzten Periode | die nächste Periode anlegen |
| in einer abgeschlossenen Periode | einen anderen Tag wählen, oder die Periode wiedereröffnen |
| es gibt noch gar keine Periode | die erste Periode anlegen |

Das Datum eines **Belegs** – der Tag einer Zahlung oder Rückzahlung – wird nie abgelehnt, denn der Beleg wird in jedem Fall gespeichert.
Das Feld warnt dann: *… Es wird trotzdem gespeichert: Kasmin bucht es, sobald der Tag in einer offenen Periode liegt.*

### Belege warten auf ihre Periode

Wenn Kasmin aus einem Beleg bucht (Rechnung, Gutschrift, Zahlung, Rückzahlung) und der Tag keine offene Periode hat, wird der Beleg
**trotzdem gespeichert**: Die Rechnung ist ausgestellt, die Zahlung hat die Rechnung bezahlt. Nur seine **Buchung wartet**, und die
Administration bekommt die Systemmeldung *Eine Buchung ist fehlgeschlagen* mit dem Grund. Sobald die Periode angelegt (oder die
abgeschlossene wiedereröffnet) ist, bucht Kasmin alles, was gewartet hat – mit dem Tag des Belegs. Auch ein Druck auf *Finanzen →
Perioden → Fehlende Belege buchen* stößt es an; nachts versucht Kasmin es von selbst.

**Beispiel:** Am 03.01.2028 wird eine Zahlung über 300,00 erfasst; die letzte Periode ist „2027“. Die Zahlung ist gespeichert, die
Rechnung bezahlt, die Buchung wartet. Am 10.01. legen Sie die Periode „2028“ an: Kasmin bucht *Bank 300,00 an Forderungen 300,00* mit dem
Datum 03.01.2028.

- Bis alles gebucht ist, sind Berichte unvollständig, und keine Periode lässt sich abschließen. Das Anlegen der ersten Periode mit vielen
  alten Belegen dauert ein, zwei Minuten; die Seiten der *Finanzen* zeigen oben den Fortschritt, Sie können weiterarbeiten.
- Wird eine Zahlung später einer Rechnung zugeordnet oder aufgeteilt, wartet diese Umbuchung ebenso und behält ihren eigenen Tag.

## Buchungen

<a id="bookings"></a>

*Finanzen → Buchungen* ist die eine Liste aller Buchungen – eingegebene und die, die Kasmin aus Rechnungen, Zahlungen, Auslagen,
Eingangsrechnungen und dem Abschluss macht. Sie öffnet mit der [Buchungsperiode](do-i-need-it.md#booking-period) des Menüs, die neueste
Buchung zuerst.

| Spalte | Was sie zeigt |
|---|---|
| **Herkunft** | ein Symbol: eingegeben, Rechnung, Zahlung, Rückzahlung, Auslage, Eingangsrechnung, Bank, Anlage, Abgrenzung, Eröffnung, Abschluss. Ein Klick öffnet den Beleg dahinter. |
| **Nr.** | die Nummer der Buchung; sie läuft über alle Jahre |
| **Datum**, **Text**, **Belegnummer** | wie gebucht |
| **Betrag** | die Summe der Buchung |
| **Soll**, **Haben** | die Konten der beiden Seiten; ein Klick auf ein Konto öffnet sein Kontoblatt. Mehrere Konten erscheinen als *mehrere (2)* und klappen auf. |
| **Art** | die Art im Detail (z. B. *Anzahlung umgebucht*); standardmäßig ausgeblendet |

Die **Suche** findet Text, Belegnummer, Nummer der Buchung, Notizen der Zeilen und Namen oder Nummern von Konten. **Filter:** *Periode*
(die Buchungsperiode des Menüs; entfernen, um alle Jahre zu sehen), *Herkunft*, *Art*, *Veranstaltung*, *Konto*, *Kostenstelle*. *Export*
(Excel, CSV, PDF) nimmt, was die Liste zeigt – bis 5.000 Zeilen, PDF bis 1.000; *Drucken* druckt die Liste ohne Menü und Knöpfe. Ein Klick auf
das Auge öffnet die Buchung mit allen Zeilen, Beleg und der Angabe, wer sie wann gebucht hat.

### Buchung erfassen

*Finanzen → Buchungen → Buchung erfassen ▾* (Rollen mit *Finanzen – Bearbeiten*) bietet jede Art von Buchung an einer Stelle:

| Punkt | Wofür |
|---|---|
| **Einnahme oder Ausgabe** | Geld kam herein oder ging hinaus, oder wanderte zwischen eigenen Geldkonten – ohne Soll und Haben |
| **Eingangsrechnung** | die Rechnung von Lieferant:innen, die Sie bezahlen ([Eingangsrechnungen](../money/organisations.md)) |
| **Auslage** | was jemand für den Verein vorgestreckt hat, nur mit *Auslagen verwenden* ([Auslagen](../money/expenses.md)) |
| **Anlage** | Zelt, Beamer …, nur mit *Anlagen und Abgrenzungen* ([Für Fortgeschrittene](advanced.md)) |
| **Weitere Buchungsarten …** (zuletzt, abgesetzt) | die Buchung mit mehreren Zeilen – für Darlehen, durchlaufendes Geld und aufgeteilte Belege |

#### Eine Einnahme oder Ausgabe buchen

*Einnahme oder Ausgabe* fragt:

- **Einnahme oder Ausgabe?** oder **Zwischen eigenen Geldkonten**
- **Betrag**
- **Wofür** – bei einer Einnahme ein Ertragskonto (z. B. *Spenden*), bei einer Ausgabe ein Aufwandskonto (z. B. *Verpflegung*); bei Geld
  zwischen eigenen Konten *Woher* und *Wohin*. Konten, die Kasmin selbst führt (Ermäßigungen, Abschreibungen, Umlagen), stehen nicht zur Wahl.
- **Kassa oder Bank** – das Geldkonto, auf das das Geld kam oder von dem es ging
- **Kostenstelle** (nur mit Kostenstellen; leer: die Standard-Kostenstelle), **Datum**, **Text**, **Belegnummer**, **Beleg** (Foto oder PDF)

Kasmin macht daraus die Buchung mit ihren zwei Seiten. Eine Ausgabe von 42,50 für *Verpflegung* aus der *Kasse* wird *Verpflegung 42,50 im
Soll, Kasse 42,50 im Haben*; eine Einnahme von 50,00 *Spenden* auf die *Bank*: *Bank im Soll, Spenden im Haben*. Geld zwischen eigenen Konten
ist weder Ertrag noch Aufwand und hat keine Kostenstelle.

#### Eine Buchung mit mehreren Zeilen buchen

*Weitere Buchungsarten …* ist die einzige Stelle, an der Sie Soll und Haben selbst eintragen – für ein Darlehen, Geld, das der Verein
nur weitergibt, oder einen Beleg, der auf mehrere Konten aufgeteilt wird. Neben *Datum*, *Text*, *Belegnummer* und *Beleg* gibt es
beliebig viele Zeilen mit *Konto*, *Soll* oder *Haben*, auf Wunsch *Kostenstelle*, *Veranstaltung* und einer Notiz. **Beide Seiten müssen
gleich viel ergeben.** Der Einkauf aus dem [Beispiel](example-year.md) – Material 78,30 und Sonstige Ausgaben 16,00 bar bezahlt:

| Konto | Soll | Haben |
|---|---|---|
| Material | 78,30 | |
| Sonstige Ausgaben | 16,00 | |
| Kasse | | 94,30 |

Aufwände und Erträge bekommen immer eine Kostenstelle, ohne Angabe die Standard-Kostenstelle. Auf ein Konto einer Person (Forderungen, Guthaben,
Offene Auslagen) und eine Lieferant:in fragt die Zeile zusätzlich nach ihr. Auf *Ungeklärte Zahlungen* und die Konten der Anzahlungen
lässt sich nicht von Hand buchen.

#### Ein Darlehen erhalten und zurückzahlen

Ein Darlehen ist weder Einnahme noch Ausgabe: Das Geld muss zurück. Der Kleingartenverein Sonnenwiese bekommt am 15.03.2027 von seinem Mitglied
Franz Aigner 3.000,00 € für den neuen Geräteschuppen. Das Konto für die Schuld ist in der Standardeinstellung *Verbindlichkeiten*; wollen Sie
sie getrennt sehen, legen Sie ein eigenes Konto *Darlehen* an (*Finanzen → Kontenplan → Konto anlegen* in der Gruppe *Kurzfristige
Verbindlichkeiten*, siehe [Kontenplan](chart-of-accounts.md#konten-und-gruppen-bearbeiten)).

1. *Finanzen → Buchungen → Buchung erfassen ▾ → Weitere Buchungsarten …*. Datum *15.03.2027*, Text *Darlehen Franz Aigner*.
2. Erste Zeile: *Bank*, Soll *3.000,00*. Zweite Zeile: *Verbindlichkeiten*, Haben *3.000,00*. Buchen.
3. Bei jeder Rückzahlung dasselbe umgekehrt: am 30.09.2027 zahlt der Verein 1.000,00 zurück. Zeile *Verbindlichkeiten*, Soll *1.000,00*; Zeile
   *Bank*, Haben *1.000,00*. Die Schuld sinkt auf 2.000,00.
4. Zinsen sind eine Ausgabe: *Buchung erfassen ▾ → Einnahme oder Ausgabe*, *Ausgabe*, *Wofür*: *Sonstige Ausgaben*, *Bank*, z. B. 30,00.

Die Schuld steht in der [Vermögensübersicht](reports.md#vermögensübersicht) bei den Verbindlichkeiten, nie im Ergebnis.

#### Eine Buchung stornieren

Eine Buchung wird nie gelöscht und ändert nie Betrag, Datum, Text oder Geldseite. Ist sie falsch, **stornieren** Sie sie: das Symbol
*Stornieren* in der Zeile, mit dem Tag des Stornos (voreingestellt der Tag der Buchung, solange ihre Periode offen ist, sonst heute). Kasmin
bucht dieselben Beträge auf den Gegenseiten; die Buchung bleibt sichtbar. Stornieren lassen sich eingegebene Buchungen, Umbuchungen
zwischen Fonds und eingegebene Eröffnungsbuchungen; Buchungen aus Belegen korrigieren Sie über den Beleg ([Fehler korrigieren](../money/correcting-mistakes.md)).

#### Mehrere Buchungen auf einmal ändern

Falsches Konto oder falsche Kostenstelle bei vielen Buchungen? Haken Sie in der Liste die Buchungen an und klicken Sie **N ändern**.
Wählen Sie *Kostenstelle* und/oder *Konto* (*Konto ersetzen … durch …*), nennen Sie einen kurzen *Grund* für alle und prüfen Sie unter
*Was passiert*, welche Buchungen sich nicht ändern (mit dem Grund). Es ändern sich nur Ertrags- und Aufwandszeilen, nie Betrag, Datum,
Text, Beleg oder die Geldseite. An jeder Buchung bleibt ein Vermerk, der festhält, was wann von wem geändert wurde.

**Nicht geändert werden:** Buchungen in abgeschlossenen Perioden (zuerst wiedereröffnen), stornierte Buchungen und Stornos, Buchungen
mit Gutschrift oder Storno zum Beleg, Buchungen, die Kasmin nach eigenen Regeln macht (Abschluss, Umlage, Eröffnung, Abschreibung,
Abgrenzung), und Zeilen auf Konten mit eigener Bedeutung (Ermäßigungen, Gebühren, Abschreibung, Umlagen, Anlagenverkäufe). Ein Konto wird nur
durch ein aktives derselben Art ersetzt. Eine Zeile einer Veranstaltung bleibt auf der Kostenstelle der Reihe der Veranstaltung. Höchstens 500
auf einmal.

### Typische Fehler

- Ein Beleg fehlt in den Berichten: Seine Periode wurde nicht angelegt oder ist abgeschlossen – siehe [Belege warten auf ihre Periode](#belege-warten-auf-ihre-periode).
- Soll und Haben sind nicht gleich: Kasmin bucht nichts, bis beide Seiten dieselbe Summe haben.
- Eine Rückerstattung an eine Person: Ohne *Auslagen verwenden* buchen Sie sie hier als Ausgabe.

## Die Veranstaltung einer Buchung

Jede Zeile mit Ertrag oder Aufwand kann die **Veranstaltung** nennen, für die sie war. Kasmin füllt sie bei Belegen selbst aus – bei
Rechnungen, Zahlungen und Auslagen mit der Veranstaltung des Belegs, bei Eingangsrechnungen mit der beim Eintragen gewählten. In einer Buchung
mit mehreren Zeilen wählen Sie sie selbst; das Feld bietet nur Veranstaltungen der Kostenstelle der Zeile an (ohne gewählte Kostenstelle
alle, und die Zeile bekommt die der Veranstaltung). Die Kostenstelle einer Veranstaltung ist die ihrer Reihe, siehe
[Eine Kostenstelle je Veranstaltungsreihe](chart-of-accounts.md#eine-kostenstelle-je-veranstaltungsreihe).

**Wozu:** Die Statistik einer Veranstaltung nimmt ihre Kosten aus diesen Zeilen (siehe [Startseite und Berichte](../administration/dashboard.md));
im Filter *Veranstaltung* der Buchungen, im Journal und im Export finden Sie sie wieder. Liegt die Veranstaltung in einer späteren Periode,
ist die Zeile eine Anzahlung, die Kasmin abgrenzt ([Anzahlungen für spätere Veranstaltungen](advanced.md#anzahlungen-für-spätere-veranstaltungen)).

**Grenzen:** Eine Anlage bekommt keine Veranstaltung; Abschlüsse, Umlagen und Eröffnungen auch nicht. Eine Veranstaltung, die Buchungen
nennen, lässt sich nicht mehr löschen (archivieren Sie sie).

## Verwandte Themen

- [Ein Vereinsjahr als Beispiel](example-year.md)
- [Kontenplan, Kostenstellen und Fonds](chart-of-accounts.md)
- [Eröffnung und Abschluss](closing.md)
- [Fehler korrigieren](../money/correcting-mistakes.md)
- [Bankabgleich](../money/payments.md)
