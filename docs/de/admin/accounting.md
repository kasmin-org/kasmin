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
Buchhaltung; jede weitere folgt lückenlos auf die vorige und übernimmt deren aktive Kostenstellen und Umlageschlüssel.

**Kasmin legt nie selbst eine Periode an** – weder für eine eingegebene Buchung noch für eine Rechnung, Zahlung oder Auslage.
Legen Sie die nächste Periode rechtzeitig an, z. B. einige Wochen bevor die aktuelle endet. Warum: Perioden (Name, Länge, aktive
Kostenstellen, Umlageschlüssel) sind eine Entscheidung der Kassierin bzw. des Kassiers, und ein Tippfehler im Datum (2072 statt 2027)
darf nie Jahre an Perioden anlegen.

### Zu welcher Periode ein Datum gehört

Überall, wo ein Datum eingegeben wird, das gebucht wird – *Neue Buchung*, *Geld in einen anderen Fonds umbuchen*, *Stornieren*,
Freigeben (*Gebucht am*) und Auszahlen von Auslagen, Ausgeben und Abrechnen von Vorschüssen, eine Zahlung auf ein anderes Konto
buchen –, zeigt Kasmin direkt unter dem Feld schon beim Eintippen, zu welcher Periode der Tag gehört, z. B. *Periode „2027“:
01.01.2027 – 31.12.2027*. Ein Tag, an dem nicht gebucht werden kann, ist sofort ein Fehler, noch vor dem Speichern, und die Meldung
nennt die betroffene Periode mit Beginn und Ende:

| Der Tag liegt … | Meldung (Beispiel) | Was tun |
|---|---|---|
| vor der ersten Periode | *Der 12.10.2026 liegt vor der ersten Periode „2027“ (19.10.2026 – 18.10.2027). Wählen Sie einen Tag ab dem 19.10.2026 oder legen Sie zuerst eine frühere Periode an …* | einen späteren Tag wählen oder eine Periode vor der ersten anlegen (nur solange diese offen ist) |
| nach der letzten Periode | *Der 03.01.2028 liegt nach der letzten Periode „2027“ (01.01.2027 – 31.12.2027). Legen Sie zuerst die nächste Periode an …* | die nächste Periode anlegen |
| in einer abgeschlossenen Periode | *Die Periode „2026“ (01.01.2026 – 31.12.2026) ist abgeschlossen. Öffnen Sie sie zuerst wieder, um darin zu buchen.* | einen Tag in einer offenen Periode wählen oder die Periode wiedereröffnen |
| es gibt noch gar keine Periode | *Für den 03.01.2028 gibt es noch keine Periode: Die Buchhaltung beginnt mit ihrer ersten Periode …* | die erste Periode anlegen |

Beim Speichern prüft Kasmin dasselbe, und die REST-API und MCP antworten mit derselben Meldung (HTTP 422). Vor dem Buchen kann ein
Programm oder ein KI-Assistent `GET /accounting/booking-date?date=2028-01-03` fragen (MCP `check_booking_date`); die Antwort enthält
`bookable`, die Periode und die Meldung.

Das Datum eines **Belegs** – der Tag einer Zahlung (*Zahlung erfassen*) oder einer Rückzahlung (*Zurückgezahlt*) – wird nie
abgelehnt, denn der Beleg wird in jedem Fall gespeichert (siehe nächster Abschnitt). Für so einen Tag zeigt das Feld den Grund als
Warnung: *… Es wird trotzdem gespeichert: Kasmin bucht es, sobald der Tag in einer offenen Periode liegt.*

### Belege warten auf ihre Periode

Jede Buchung braucht eine **offene Periode an ihrem Tag**. Was passiert, wenn es keine gibt, hängt davon ab, wer bucht:

| Wer bucht | Keine offene Periode am Tag | Dann |
|---|---|---|
| Sie geben es ein: eine Buchung, eine Fonds-Umbuchung, ein Storno, Freigeben oder Auszahlen einer Auslage, Ausgeben oder Abrechnen eines Vorschusses | sofort abgelehnt, nichts ändert sich; die Meldung nennt die betroffene Periode mit ihren Daten | einen anderen Tag wählen oder zuerst die Periode anlegen (wiedereröffnen) |
| Kasmin, aus einem Beleg: Rechnung, Gutschrift, Zahlung, Rückzahlung | der Beleg wird **trotzdem gespeichert** (eine Rechnung wird ausgestellt, eine Zahlung macht die Rechnung bezahlt), seine Buchung **wartet**; die Administration bekommt die Systemmeldung *Eine Buchung ist fehlgeschlagen* mit dem Grund und einem Link zu den Buchungsperioden | die fehlende Periode anlegen (oder die abgeschlossene wiedereröffnen): Kasmin bucht die wartenden Belege |

```
 03.01.2028  Zahlung über 300,00 wird erfasst
              │  letzte Periode: „2027“ (01.01.2027 – 31.12.2027)
              ▼
 nicht gebucht: „Der 03.01.2028 liegt nach der letzten Periode „2027“ (01.01.2027 – 31.12.2027) …“
              │  die Zahlung ist gespeichert, die Rechnung bezahlt, die Systemmeldung verlinkt die Buchungsperioden
              ▼
 10.01.2028  Neue Periode „2028“ (01.01.2028 – 31.12.2028)
              │  Kasmin bucht jeden Beleg dieser Tage, der gewartet hat
              ▼
 Buchung „Zahlung …“ am 03.01.2028: Bank 300,00 an Forderungen 300,00 – Systemmeldung erledigt
```

- **Die Periode fehlt** (das Jahr hat begonnen, aber niemand hat die Periode angelegt): *Buchhaltung → Einstellungen →
  Buchungsperioden → Neue Periode*. Das Anlegen bucht sofort jeden wartenden Beleg ihrer Tage. Wird das Ende der letzten Periode
  nach hinten oder der Beginn der ersten nach vorne verschoben (*Name und Daten ändern*), bucht Kasmin genauso die Belege der Tage,
  die sie jetzt abdeckt.
- **Die Periode ist abgeschlossen** (z. B. eine Zahlung mit einem Datum in einem schon abgeschlossenen Jahr): Kasmin verschiebt die
  Buchung nie selbst auf einen anderen Tag. Gehört der Beleg in dieses Jahr, öffnen Sie die Periode wieder und verwenden Sie
  *Fehlende Belege buchen*; sonst bleibt er ungebucht.
- *Fehlende Belege buchen* (*Buchungsperioden*; auch REST `POST /accounting/book-documents` und MCP `book_documents`) bucht alles,
  was wartet, ab der ersten Periode. Kasmin versucht es außerdem jede Nacht (als Alternative auf der Kommandozeile:
  `php artisan kasmin:book-documents`). Jeder Beleg wird nur einmal gebucht, es kann also jederzeit laufen.

Grenze: Solange eine Periode fehlt, stehen die Belege ihrer Tage in keinem Bericht – legen Sie die Periode rechtzeitig an.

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

*Buchungsperioden → Budget* nimmt das geplante Ergebnis jeder Kostenstelle auf, die in der Periode aktiv ist: Erträge minus Kosten,
geplante Kosten also mit Minus. Beispiel: Das Sommerlager plant 1.500,00 Überschuss, die Verwaltung −300,00. Der Bericht *Kostenstellen*
zeigt das Budget neben dem Ergebnis nach der Umlage und die Differenz (Ergebnis − Budget; positiv = besser als geplant). Ein Budget bucht
nichts, darum lässt es sich jederzeit ändern, auch in einer abgeschlossenen Periode. Ein leeres Feld heißt: kein Budget.

## Abschluss

*Buchungsperioden → Abschließen* zeigt zuerst eine Vorschau: je Kostenstelle das Ergebnis, die Umlage und das Ergebnis danach; je Fonds
den Wert vorher, das Ergebnis und den Wert danach; und jede Warnung (gekürzte Fixbeträge, eine Kostenstelle mit Erträgen, die in keinem
Schlüssel vorkommt, ein Fonds, der negativ wird). Fehler (eine umgelegte Kostenstelle ohne Schlüssel, eine frühere Periode noch offen)
verhindern den Abschluss. Das Abschließen bucht die Umlagen, überträgt jedes Ergebnis in seinen Fonds, stellt Erträge und Aufwände auf 0
und sperrt die Periode. Perioden werden in der Reihenfolge ihrer Daten abgeschlossen.

## Bank- und Kassakonten

*Buchhaltung → Bank- und Kassakonten* zeigt den Stand jedes Geldkontos. Tippen Sie den Stand laut Kontoauszug ein, um zu vergleichen, und
sehen Sie die Fonds, die dem Konto zugeordnet sind. *Kontoblatt* öffnet alle Zeilen des Kontos mit dem laufenden Stand.

Der Stand eines Bankkontos stimmt auch dann mit dem Auszug überein, wenn Zahlungen noch nicht zugeordnet sind: Jede importierte
Zahlung wird am Tag der Zahlung gebucht, die noch nicht zugeordneten gegen das Systemkonto **Ungeklärte Zahlungen** (siehe
[Rechnungen und Zahlungen → Ungeklärte Zahlungen](invoices.md#ungeklärte-zahlungen)). Unter den Konten zeigt die Seite, wie viel noch
ungeklärt ist und wie viele Zahlungen warten, mit einem Link zu den Zahlungen. Auf *Ungeklärte Zahlungen* wird nichts von Hand
eingegeben.

## Berichte

*Buchhaltung → Berichte*: Bilanz an einem Tag, Erfolgsrechnung einer Periode (auf Wunsch einer Kostenstelle), Kostenstellen (Erträge,
Aufwände, Umlage, Ergebnis, Budget und Differenz), Fondsspiegel (Anfang, Ergebnis, Umbuchungen, Ende – vorläufig, solange die Periode
offen ist), Kontoblatt eines Kontos und offene Posten je Person (mit den ungeklärten Zahlungen als *noch nicht zugeordnet*). Jeder
Bericht lässt sich als Excel, CSV oder PDF herunterladen.
