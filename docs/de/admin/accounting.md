# Buchhaltung

Kasmin führt eine doppelte Buchhaltung: Jede Buchung hat Zeilen mit Soll und Haben, und beide Seiten ergeben denselben Betrag.
Rechnungen, Zahlungen, Rückzahlungen und Auslagen werden automatisch gebucht; alles andere geben Sie unter *Buchhaltung →
Buchungen* ein. Alles finden Sie im Bereich **Buchhaltung**.

Auslagen des Teams und Vorschüsse: siehe [Auslagen und Vorschüsse](expenses.md).

## Grundbegriffe

| Begriff | Beantwortet | Beispiel |
|---|---|---|
| **Konto** | *was* gebucht wurde | Verpflegung, Bank, Mitgliedsbeiträge |
| **Kostenstelle** | *wofür* | Sommerlager, Alumni-Wochenende, Allgemein |
| **Fonds** | *wem das Geld* über die Jahre gehört | Fonds Sommerlager, Allgemeiner Fonds |

Konten der Art *Vermögen* (Bank, Kasse, Forderungen) sagen, **wo das Geld liegt**; Fonds sind Teil des **Eigenkapitals** und
sagen, **wofür es gehört**. Beide Seiten sind gleich groß, aber unabhängig voneinander – das Geld des Fonds Sommerlager kann
teils auf der Bank, teils in der Kasse liegen:

| Wo liegt es? | | Wofür gehört es? | |
|---|---|---|---|
| Bank | 6.000 | Fonds Sommerlager | 5.200 |
| Kasse | 200 | Fonds Wochenende | 1.200 |
| Offene Rechnungen | 300 | | |
| Offene Auslagen | −100 | | |
| **Summe** | **6.400** | **Summe** | **6.400** |

Darum ist der Stand eines Fonds nicht der Stand eines Kontos: Offene Rechnungen und noch nicht erstattete Auslagen zählen mit.

## Perioden

Eine Periode ist ein Zeitraum, z. B. 19. Oktober bis 18. Oktober, damit ein im Herbst verrechneter Mitgliedsbeitrag zum Jahr des
nächsten Sommerlagers gehört. *Buchhaltung → Einstellungen → Buchungsperioden → Neue Periode*: Die erste Periode startet die
Buchhaltung; jede weitere folgt lückenlos auf die vorige und übernimmt deren aktive Kostenstellen und Umlageschlüssel. Belege nach
der letzten Periode legen die nächste selbst an (höchstens zwei Jahre im Voraus).

Wird die erste Periode angelegt – oder ihr Beginn nach vorne verschoben –, bucht Kasmin jede Rechnung, Gutschrift, Zahlung und
Rückzahlung ab ihrem Beginn. *Fehlende Belege buchen* auf derselben Seite macht das jederzeit noch einmal (z. B. nachdem eine Buchung
fehlgeschlagen ist, weil ihre Periode abgeschlossen war); Kasmin versucht es außerdem jede Nacht. Belege von **vor dem Start** werden
nicht gebucht: Was zum Start offen ist (Forderungen und Guthaben je Familie, noch zu erstattende Auslagen), kommt in eine
**Eröffnungsbuchung**, eingegeben mit der Person in jeder Zeile. Auch Zahlungen von vor dem Start, die später umgebucht werden (z. B. auf
ein Guthaben nach einer Stornierung), werden nicht gebucht – prüfen Sie danach die offenen Posten und korrigieren Sie sie mit einer
eingegebenen Buchung für die Person.

Die erste Periode kann nicht nach ihrer ersten Buchung beginnen und die letzte nicht vor ihrer letzten Buchung enden: Keine Buchung
darf ohne Periode bleiben. Eine Periode vor einer abgeschlossenen lässt sich erst nach deren Wiedereröffnung anlegen.

Die Daten einer **offenen** Periode lassen sich nachträglich ändern (*Name und Daten ändern*): Buchungen gehören über ihr Datum zu
einer Periode, also wandern sie mit, und die Nachbarperiode zieht mit. Kasmin zeigt vorher, wie viele Buchungen danach zu einer
anderen Periode gehören. Eröffnungswerte werden nie gespeichert, sondern berechnet – sie stimmen daher immer.

Eine **abgeschlossene** Periode ist gesperrt: Nichts mit einem Datum darin kann gebucht, geändert oder gelöscht werden.
*Wiedereröffnen* zeigt die Perioden, die mitgeöffnet werden – jede spätere abgeschlossene, weil sich ihre Eröffnungswerte ändern –,
und fragt nach einer Begründung.

## Buchungen

*Buchhaltung → Buchungen → Neue Buchung*: Datum, Text, Belegnummer und Beleg (Foto oder PDF) und beliebig viele Zeilen – z. B. ein
Einkauf für Verpflegung und Material, bar bezahlt:

| Konto | Soll | Haben |
|---|---|---|
| Verpflegung | 30,00 | |
| Material | 12,50 | |
| Kasse | | 42,50 |

Erträge und Aufwände bekommen immer eine Kostenstelle; ohne Angabe die Standard-Kostenstelle des Kontos oder die
Standard-Kostenstelle. Die Nummern laufen über alle Jahre. Eine Buchung wird nie geändert oder gelöscht: **Stornieren** bucht dieselben
Beträge auf den Gegenseiten, so bleibt alles nachvollziehbar.

## Kostenstellen

*Globale Einstellungen → Kostenstellen verwenden* schaltet sie ein. Intern hat jede Buchung immer eine Kostenstelle; es gibt immer eine
Standard-Kostenstelle, *Allgemein*. Ausgeschaltet wird alles auf sie gebucht, und das Feld ist ausgeblendet. Wieder ausschalten geht
nur, solange es genau eine Kostenstelle gibt und sie ihr Ergebnis trägt.

Eine Kostenstelle ist **eine über alle Jahre** und **je Periode aktiv oder nicht**: Eine neue Periode übernimmt die aktiven, inaktive
verschwinden aus der Auswahl, behalten aber ihre Buchungen in früheren Perioden, und ein Projekt, das wiederkommt, wird einfach wieder
aktiviert – sein Fonds läuft weiter. Jede Kostenstelle hat eine Art:

- **Trägt ihr Ergebnis**: Beim Abschluss geht ihr Ergebnis in ihren Fonds.
- **Wird umgelegt**: Sie hat keinen Fonds; beim Abschluss werden ihre Kosten nach dem Umlageschlüssel der Periode auf Kostenstellen
  verteilt, die ihr Ergebnis tragen. Umlagen gehen nie an eine Kostenstelle, die selbst umgelegt wird.

**Löschen** geht nicht bei der Standard-Kostenstelle, solange ein Schlüssel einer offenen Periode ihr eine Umlage gibt, und solange sie
Buchungen in abgeschlossenen Perioden hat (diese wiedereröffnen oder die Kostenstelle stattdessen inaktiv schalten). Ihre Buchungen werden in
eine andere Kostenstelle verschoben; eingegebene Buchungen in offenen Perioden lassen sich stattdessen endgültig löschen, nachdem Sie den
angezeigten Satz eingetippt haben, z. B. *3 Buchungen sollen endgültig gelöscht werden.* Vorher wird eine Sicherung erstellt.

## Fonds

Fonds heißen auch **Rücklagen** (in einer österreichischen Vereinsbilanz meist *zweckgebundene Rücklagen*). Stellen Sie sie sich als
**Töpfe** vor: Jeder Fonds sammelt über die Jahre die Ergebnisse der Kostenstellen, die ihr Ergebnis in ihn tragen, und Geld, das per
Vorstandsbeschluss hineingebucht wird (*Geld in einen anderen Fonds umbuchen*, z. B. um für neue Zelte zu sparen). Ein Fonds kann nach
einem Verlustjahr negativ werden; der Abschluss zeigt dann eine Warnung.

Fonds sind **optional**: *Globale Einstellungen → Fonds verwenden* (nur mit Kostenstellen). Ausgeschaltet gehen alle Ergebnisse in den
*Allgemeinen Fonds*, das freie Eigenkapital. Ein Fonds kann einem Bank- oder Kassakonto zugeordnet werden; Kasmin vergleicht dann das
Konto mit der Summe seiner Fonds und zeigt die Differenz. Löschen lässt sich ein Fonds, wenn er nichts enthält und keine Kostenstelle ihn
verwendet.

## Umlage, Schritt für Schritt

1. **Die Verwaltung hat Kosten.** Während des Jahres fallen Kosten an, die keinem Projekt gehören: Website, Software, Bankspesen, Porto –
   sagen wir **2.000,00**. Sie werden auf die Kostenstelle *Verwaltung* gebucht.
2. **Die Verwaltung hat keinen Fonds**, also *wird sie umgelegt* und muss nach dem Abschluss auf 0 stehen: Ihre Kosten werden nach dem
   **Schlüssel** der Periode auf die Projekte verteilt (*Buchungsperioden → Umlageschlüssel*).
3. **Ein Schlüssel kann Fixbeträge enthalten.** Zum Beispiel: *Das Wochenende zahlt fix 300,00, die Jugendgruppe fix 100,00, den Rest
   trägt das Sommerlager.* Im normalen Jahr: Wochenende 300,00, Jugendgruppe 100,00, Sommerlager 2.000,00 − 400,00 = 1.600,00.
4. **Zuerst die Fixbeträge, dann Prozente vom verbleibenden Betrag; was dann übrig ist, bekommt die eine Rest-Kostenstelle, oder es
   verteilt sich anteilig am Ertrag** der so markierten Kostenstellen.
5. **Die Kosten sind kleiner als die Fixbeträge.** Hat die Verwaltung nur **200,00** gekostet, wären die Fixbeträge (400,00) mehr als die
   Kosten – die Verwaltung stünde im Plus, und das Wochenende würde für das Lager zahlen. Kasmin **kürzt deshalb jeden Fixbetrag im
   selben Verhältnis** (hier auf die Hälfte: Wochenende 150,00, Jugendgruppe 50,00, Lager 0,00) und meldet das beim Abschließen in einer
   eigenen Meldung. Wollen Sie das nicht, brechen Sie ab und ändern den Schlüssel dieser Periode. Die nächste Periode übernimmt den
   Schlüssel **wie eingestellt**, nicht die gekürzten Beträge.
6. **Die Verwaltung ist im Plus** (z. B. nach einer großen Spende von 500,00 mehr als ihre Kosten): Die Fixbeträge zahlen nichts und
   bekommen nichts; der Überschuss geht an die Prozente und den Rest – hier bekommt das Lager +500,00.

| Kosten der Verwaltung | Wochenende (fix 300) | Jugendgruppe (fix 100) | Sommerlager (Rest) |
|---|---|---|---|
| 2.000,00 | 300,00 | 100,00 | 1.600,00 |
| 400,00 | 300,00 | 100,00 | 0,00 |
| 200,00 | 150,00 (gekürzt) | 50,00 (gekürzt) | 0,00 |
| Überschuss 500,00 | 0,00 | 0,00 | −500,00 (bekommt 500,00) |

Beträge sind ganze Cent; was beim Runden übrig bleibt, geht an den größten Anteil, so stimmt die Summe immer genau. Diese Beispiele sind
Tests von Kasmin.

## Budget

Ein Budget ist der Plan einer Periode: was jede Kostenstelle einnehmen und ausgeben soll. Es bucht nichts, darum lässt es sich jederzeit
ändern, auch in einer abgeschlossenen Periode. *Buchungsperioden → Budget* plant jede Kostenstelle, die in der Periode aktiv ist, auf
**eine von zwei Arten**:

1. **Geplantes Ergebnis** – ein Betrag: Erträge minus Kosten, ein geplanter Verlust also mit Minus. Beispiel: Die Verwaltung plant
   −300,00.
2. **Budget je Konto** (*Konto hinzufügen*) – der geplante Betrag jedes Ertrags- und Aufwandskontos, so wie die Erfolgsrechnung ihn
   zeigt: geplante Erträge und geplante Kosten sind beide positiv (Verpflegung 2.000,00, nicht −2.000,00). Das geplante Ergebnis der
   Kostenstelle ist dann **ihre Summe: geplante Erträge minus geplante Kosten**. Der Dialog zeigt es unter den Konten; zusätzlich
   eintippen lässt es sich nicht.

```text
Sommerlager 2027, Budget je Konto
  Einnahmen aus Veranstaltungen   9.000,00  (Ertrag)   ┐
  Verpflegung                     2.000,00  (Kosten)   ├──► geplantes Ergebnis = 9.000,00 − 2.000,00 − 1.800,00 = 5.200,00
  Fahrtkosten                     1.800,00  (Kosten)   ┘
```

**Warum zwei Arten:** Eine kleine Kostenstelle braucht eine Zahl; ein Projekt wie das Sommerlager plant man besser je Konto – der
Vorstand sieht früh, wo es vom Plan abweicht (Verpflegung teurer als geplant), und der Plan des nächsten Jahres kann bei echten Zahlen
beginnen.

Regeln:

- **Eine Art je Kostenstelle und Periode.** Bekommt eine Kostenstelle mit geplantem Ergebnis Konten, ersetzt deren Summe das Ergebnis.
  Nimmt man alle Konten heraus (oder setzt sie auf 0), lässt sich wieder ein geplantes Ergebnis eintippen. Über REST und MCP wird ein
  geplantes Ergebnis neben Budgets je Konto abgelehnt, außer es ist genau ihre Summe.
- Ein Budget haben nur **Ertrags- und Aufwandskonten**. In einer Kostenstelle, die je Konto geplant ist, gilt ein Konto ohne Budget als
  mit 0 geplant: alles, was darauf gebucht ist, ist eine Differenz.
- *Gewährte Ermäßigungen* ist ein Ertragskonto, das die Erträge senkt: Planen Sie es negativ (z. B. −150,00), so wie die Erfolgsrechnung
  es zeigt.
- **Umlagen** werden beim Abschluss auf das Aufwandskonto *Interne Umlagen* gebucht. Um sie zu vergleichen, planen Sie sie dort: Das
  Sommerlager, das die Kosten der Verwaltung trägt, plant *Interne Umlagen* 300,00; die Verwaltung plant ihre Kosten (z. B. Porto 300,00)
  und *Interne Umlagen* −300,00 – ihr geplantes Ergebnis ist 0,00, wie ihr Ergebnis nach jedem Abschluss.
- Ein Budget gehört zu einer Periode. Eine neue Periode beginnt ohne.
- **Wird eine Kostenstelle gelöscht,** wandert ihr Budget mit ihren Buchungen zu der Kostenstelle, die Sie wählen: Konto für Konto,
  wo beide gleich geplant sind, als ein geplantes Ergebnis – die Summe beider –, wo eine je Konto und die andere mit einem geplanten
  Ergebnis geplant ist. Das geplante Ergebnis beider zusammen bleibt gleich.
- Ein Konto ohne Buchungen kann seine Art noch ändern; als Vermögens- oder Schuldenkonto zählt sein Budget nicht mehr.

### Plan und Ist

Der Bericht **Kostenstellen** zeigt das geplante Ergebnis jeder Kostenstelle neben ihrem Ergebnis nach der Umlage und die Differenz
(Ergebnis − Plan; positiv = besser als geplant).

Der Bericht **Budget (Plan und Ist)** zeigt je Kostenstelle – oder für die gewählte – jedes Ertrags- und Aufwandskonto, das ein Budget
oder Buchungen in der Periode hat, mit Plan, Ist und Differenz, die Summen der Erträge und Aufwände und das Ergebnis. Die Beträge stehen
wie in der Erfolgsrechnung (Erträge und Kosten positiv); die **Differenz ist positiv, wo es besser ist als geplant**: mehr Erträge,
weniger Kosten. Umlagen zählen, sobald sie gebucht sind (beim Abschluss), die Abschlussbuchungen nicht. Eine Kostenstelle mit nur einem
geplanten Ergebnis zeigt ihre Konten ohne Plan und vergleicht das Ergebnis.

Beispiel (erfundene Zahlen): Das Sommerlager ist wie oben geplant. Gebucht wurden 2027: Teilnahmebeiträge 9.350,00 mit 150,00
Ermäßigungen, Verpflegung 2.140,00 und Fahrtkosten 1.800,00.

| Konto | Plan | Ist | Differenz |
|---|---|---|---|
| **Sommerlager** | | | |
| *Erträge* | | | |
| Einnahmen aus Veranstaltungen | 9.000,00 | 9.350,00 | 350,00 |
| Gewährte Ermäßigungen | 0,00 | −150,00 | −150,00 |
| Summe Erträge | 9.000,00 | 9.200,00 | 200,00 |
| *Aufwände* | | | |
| Verpflegung | 2.000,00 | 2.140,00 | −140,00 |
| Fahrtkosten | 1.800,00 | 1.800,00 | 0,00 |
| Summe Aufwände | 3.800,00 | 3.940,00 | −140,00 |
| **Ergebnis** | 5.200,00 | 5.260,00 | 60,00 |

Gelesen: Das Lager hat 200,00 mehr eingenommen als geplant (mehr Teilnehmende, abzüglich Ermäßigungen, die niemand geplant hat) und
140,00 mehr für Verpflegung ausgegeben – insgesamt 60,00 besser als geplant. Der Bericht *Kostenstellen* sagt dasselbe in einer Zeile:
Ergebnis 5.260,00, Budget 5.200,00, Differenz 60,00.

Dasselbe mit der Umlage: Das Sommerlager plant zusätzlich *Interne Umlagen* 300,00 (geplantes Ergebnis 4.900,00), die Verwaltung plant
Porto 300,00 und *Interne Umlagen* −300,00 (geplantes Ergebnis 0,00). Die Verwaltung gibt 280,00 für Porto aus; der Abschluss legt sie
auf das Lager um (Schlüssel: der Rest an das Sommerlager):

| Kostenstelle | Konto | Plan | Ist | Differenz |
|---|---|---|---|---|
| Sommerlager | Interne Umlagen | 300,00 | 280,00 | 20,00 |
| Sommerlager | Ergebnis | 4.900,00 | 4.980,00 | 80,00 |
| Verwaltung | Porto | 300,00 | 280,00 | 20,00 |
| Verwaltung | Interne Umlagen | −300,00 | −280,00 | −20,00 |
| Verwaltung | Ergebnis | 0,00 | 0,00 | 0,00 |

Gut zu wissen:

- **Grenzen:** Ein Budget gilt je Kostenstelle und Periode – nicht je Veranstaltung und nicht über mehrere Perioden; es wird nicht in die
  nächste Periode übernommen. Ohne Kostenstellen gibt es ein Budget, das der Standard-Kostenstelle.
- **Vorteile:** Nichts doppelt tippen – das Ist kommt aus den Buchungen; der Plan lässt sich jederzeit ändern, ohne Spuren in den Büchern;
  der Bericht lässt sich als Excel, CSV oder PDF für den Vorstand oder die Generalversammlung exportieren.
- REST und MCP: siehe [API](api.md) (`get_budgets`, `save_budgets`, `get_report` mit `budget`).

Diese Beispiele sind Tests von Kasmin.

## Abschluss

*Buchungsperioden → Abschließen* zeigt zuerst eine Vorschau: je Kostenstelle das Ergebnis, die Umlage und das Ergebnis danach; je Fonds
den Wert vorher, das Ergebnis und den Wert danach; und jede Warnung (gekürzte Fixbeträge, eine Kostenstelle mit Erträgen, die in keinem
Schlüssel vorkommt, ein Fonds, der negativ wird). Fehler (eine umgelegte Kostenstelle ohne Schlüssel, eine frühere Periode noch offen)
verhindern den Abschluss. Das Abschließen bucht die Umlagen, überträgt jedes Ergebnis in seinen Fonds, stellt Erträge und Aufwände auf 0
und sperrt die Periode. Perioden werden in der Reihenfolge ihrer Daten abgeschlossen.

## Bank- und Kassakonten

*Buchhaltung → Bank- und Kassakonten* zeigt den Stand jedes Geldkontos. Tippen Sie den Stand laut Kontoauszug ein, um zu vergleichen, und
sehen Sie die Fonds, die dem Konto zugeordnet sind. *Kontoblatt* öffnet alle Zeilen des Kontos mit dem laufenden Stand.

## Berichte

*Buchhaltung → Berichte*: Bilanz an einem Tag, Erfolgsrechnung einer Periode (auf Wunsch einer Kostenstelle), Kostenstellen (Erträge,
Aufwände, Umlage, Ergebnis, Budget und Differenz), Budget (Plan, Ist und Differenz je Konto, auf Wunsch einer Kostenstelle; siehe
*Budget*), Fondsspiegel (Anfang, Ergebnis, Umbuchungen, Ende – vorläufig, solange die Periode offen ist), Kontoblatt eines Kontos und
offene Posten je Person. Jeder Bericht lässt sich als Excel, CSV oder PDF herunterladen.
