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
Rückzahlung ab ihrem Beginn und legt für das Ältere die **Eröffnung der offenen Posten** an (nächster Abschnitt).

Die erste Periode kann nicht nach ihrer ersten Buchung beginnen und die letzte nicht vor ihrer letzten Buchung enden: Keine Buchung
darf ohne Periode bleiben. Eine Periode vor einer abgeschlossenen lässt sich erst nach deren Wiedereröffnung anlegen.

## Start der Buchhaltung: die Eröffnung

Der erste Tag der ersten Periode ist der **Start der Buchhaltung**. Belege von davor – Rechnungen, Gutschriften, Zahlungen,
Rückzahlungen, Auslagen – gehören zur Zeit davor (zur bisherigen Buchhaltung) und werden nicht einzeln gebucht. Was von ihnen am
Starttag noch **offen** ist, bucht Kasmin selbst als eine **Eröffnungsbuchung**, mit dem Datum des Starttags, vom System angelegt
(ohne Person), von der Art *Eröffnung*:

| Offener Posten am Starttag | Aus | Konto, je Person |
|---|---|---|
| was von Rechnungen von vor dem Start noch zu zahlen ist | Rechnungen und Gutschriften, abzüglich ihrer Zahlungen von vor dem Start | *Forderungen* der zahlenden Person |
| noch nicht verwendete Guthaben | Überzahlungen, Zahlungen stornierter Rechnungen, abzüglich Rückzahlungen von vor dem Start | *Guthaben von Familien* der Person |
| noch nicht zugeordnete Zahlungen | Bankimport von vor dem Start | *Ungeklärte Zahlungen* |
| noch zu erstattende Auslagen | Auslagen mit einem Beleg von vor dem Start, eingereicht oder freigegeben und nicht vor dem Start ausbezahlt (oder gespendet) | *Offene Auslagen* der Person |

Die Gegenzeile ist der **Allgemeine Fonds** (das freie Eigenkapital). Jede Zeile nennt die Belege, aus denen sie kommt, z. B.
*Rechnung R12, Zahlung 15.09.2026 Alex Ash*. Nicht in der Eröffnung: die Stände der Bank- und Kassakonten, die Fonds und alles, wofür
Kasmin keine Belege hat – geben Sie sie selbst als Buchung am Starttag ein (z. B. *Bank* 6.000,00 an *Fonds (Eigenkapital)* 6.000,00).

**Wann:** gleich beim Anlegen der ersten Periode, wenn ihr Starttag gekommen ist; bei einer ersten Periode, die in der Zukunft
beginnt, am Starttag (durch den Nachtlauf, *Fehlende Belege buchen* oder die nächste Buchung). Die Eröffnung wird über die Belege
korrigiert, nie in der Buchungsliste storniert.

### Spätere Änderungen werden vom Startstand aus gebucht

Für jeden Beleg von vor dem Start merkt sich Kasmin, wie er stand, als die Eröffnung angelegt wurde – seinen **Startstand** –, und
behandelt ihn als schon gebucht. Eine spätere Änderung bucht nur noch den Unterschied, an dem Tag, an dem sie passiert. So stimmen die
offenen Posten, und auch die Bank und das Ergebnis der neuen Periode:

```
 Zeit davor                      │ Start (19.10.)      │ die neue Periode
 ────────────────────────────────┼─────────────────────┼────────────────────────────────────────────────
 10.09. Rechnung R12 300,00      │                     │ 10.11. storniert: Gutschrift R31
 15.09. bezahlt 300,00           │ offene Posten:      │        Ertrag 300,00 an Forderungen 300,00
                                 │ keine (Startstand:  │        die Zahlung wird ein Guthaben:
                                 │  Zahlung auf R12)   │        Forderungen 300,00 an Guthaben 300,00
                                 │                     │ 05.12. zurückgezahlt: Guthaben 300,00 an Bank 300,00
```

| Nach dem Start … | Kasmin bucht |
|---|---|
| eine zum Start offene Rechnung wird bezahlt | *Bank* an *Forderungen* (Zahlungstag), wie jede Zahlung |
| eine Rechnung von vor dem Start wird storniert | die Gutschrift: *Ertrag* an *Forderungen* an ihrem Tag – sie mindert den Ertrag der neuen Periode |
| eine Zahlung von vor dem Start wird ein Guthaben (Stornierung, Korrektur) | *Forderungen* an *Guthaben von Familien* (Tag der Änderung) |
| ein Guthaben von vor dem Start wird zurückgezahlt / für eine Rechnung verwendet | *Guthaben* an *Bank* / *Guthaben* an *Forderungen* |
| eine nicht zugeordnete Zahlung von vor dem Start wird zugeordnet / auf ein anderes Konto gebucht | *Ungeklärte Zahlungen* an *Forderungen* / an dieses Konto |
| eine Auslage von vor dem Start wird freigegeben | nichts: der Aufwand gehört zur Zeit davor |
| … ausbezahlt / gespendet | nur die Zahlung: *Offene Auslagen* an *Bank* oder *Kasse* / an *Spenden* (ab dem Start) |
| … mit einem Tag vor dem Start ausbezahlt (erst nach der Eröffnung erfasst) | die Auszahlung gehört zur Zeit davor und wird nicht gebucht; die Auslage war am Starttag also doch nicht offen: *Offene Auslagen* an *Allgemeiner Fonds*, am Starttag, solange die erste Periode offen ist, sonst heute |
| … abgelehnt | *Offene Auslagen* an *Allgemeiner Fonds* (Tag der Ablehnung): sie war in der Eröffnung und ist nicht mehr offen |
| eine Zahlung oder Rückzahlung mit Datum vor dem Start wird erst nach der Eröffnung erfasst (z. B. ein alter Auszug später importiert) | sie wird zur Eröffnung **ergänzt**: ihr offener Posten gegen den *Allgemeinen Fonds*, am Starttag, solange die erste Periode offen ist, sonst heute |
| eine Auslage mit einem Beleg von vor dem Start wird erst nach der Eröffnung eingereicht | wie üblich: der Aufwand am Tag der Freigabe – und sie bleibt aus jeder später angelegten Eröffnung draußen, weil sie gebucht ist |

**Das Beispiel der Entscheidung** (erfundene Zahlen; es ist ein Test von Kasmin): Rechnung R12 über 300,00 an Alex Ash am 10.09.2026,
bezahlt am 15.09.2026; die Buchhaltung startet am 19.10.2026; am 10.11.2026 wird die Rechnung storniert, am 05.12.2026 das Geld
zurückgezahlt.

| Tag | Buchung | Soll | Haben |
|---|---|---|---|
| 19.10. | Eröffnung: nichts ist offen (voll bezahlt) | – | – |
| 10.11. | Gutschrift zu R12 | *Sonstige Einnahmen* 300,00 | *Forderungen* (Alex Ash) 300,00 |
| 10.11. | die Zahlung vom 15.09. wird ein Guthaben | *Forderungen* (Alex Ash) 300,00 | *Guthaben von Familien* (Alex Ash) 300,00 |
| 05.12. | Rückzahlung | *Guthaben von Familien* (Alex Ash) 300,00 | *Bank* 300,00 |

Ergebnis: die Bank −300,00, der Ertrag der Periode −300,00 (die Stornierung), und Alex Ash hat offene Posten von 0 – Forderungen 0,00
und Guthaben 0,00. (Vor 0.33 wurde das Umbuchen der alten Zahlung nicht gebucht, und die offenen Posten zeigten −300,00 Forderung und
−300,00 Guthaben.)

Weitere Beispiele (ebenfalls Tests):

- **Eine zum Start offene Rechnung, später bezahlt:** Rechnung über 250,00 im September, unbezahlt. Eröffnung: *Forderungen* (zahlende
  Person) 250,00 an *Allgemeiner Fonds* 250,00. Bezahlt am 05.11.: *Bank* 250,00 an *Forderungen* 250,00 – Forderungen 0,00, der
  Allgemeine Fonds hält die 250,00, die eingegangen sind.
- **Ein Guthaben zum Start, später verwendet:** Rechnung über 100,00, im September mit 130,00 bezahlt. Eröffnung: *Allgemeiner Fonds*
  30,00 an *Guthaben von Familien* (zahlende Person) 30,00. Am 02.11. wird eine neue Rechnung über 80,00 ausgestellt und das Guthaben
  verwendet: *Guthaben* 30,00 an *Forderungen* 30,00 – 50,00 sind noch offen, das Guthaben ist 0,00, die Bank bewegt sich nicht.
- **Eine Auslage, vor dem Start freigegeben und später ausbezahlt:** Die erste Periode wurde im Voraus angelegt; Kims Beleg vom
  03.10. über 42,00 wird am 10.10. freigegeben – gebucht wird nichts. Am Starttag hat die Eröffnung *Allgemeiner Fonds* 42,00 an
  *Offene Auslagen* (Kim) 42,00. Bar ausbezahlt am 05.11.: *Offene Auslagen* 42,00 an *Kasse* 42,00. In der neuen Periode wird kein
  Aufwand gebucht.

### Den Start verschieben

Der Start lässt sich nur verschieben, solange die erste Periode offen ist (dann sind alle Perioden offen). Kasmin **legt die Eröffnung
dann neu an**: Die Eröffnung, was zu ihr ergänzt und was vom Startstand aus gebucht wurde, wird entfernt, und die Eröffnung wird für den
neuen Start neu angelegt – so, als wäre die erste Periode heute mit ihm angelegt worden.

- **Früher** (*Name und Daten ändern* oder eine neue Periode vor der ersten): Die Belege der Tage, die jetzt dazugehören, werden an
  ihren Tagen gebucht – eine Zahlung von vor dem alten Start mit ihrem jetzigen Stand in einer Buchung, eine Auslage der alten
  Eröffnung mit ihrem Aufwand (und ihrer Auszahlung) –, und was älter ist als der neue Start, ist die neue Eröffnung. Eine Auszahlung
  oder ein Verzicht ab dem neuen Start bei einer Auslage, die weiter zur Eröffnung gehört, wird ebenfalls gebucht (sie geschah, als noch
  nichts gebucht wurde).
- **Später:** nur, solange kein Beleg der Tage dazwischen gebucht ist (die Eröffnung selbst zählt nicht); deren Belege gehören dann zur
  Eröffnung.

### Grenzen und Vorteile

- Die Eröffnung nimmt die Belege **so, wie sie beim Anlegen sind**, nicht wie am Starttag: Ob eine Zahlung zugeordnet, ein Guthaben oder
  ungeklärt ist, hat in Kasmin kein Datum. Hat sich so eine Zahlung zwischen Starttag und Anlegen der Eröffnung geändert (z. B. eine
  Rechnung von vor dem Start wurde in dieser Zeit storniert), hat die Eröffnung schon den neuen Stand – die Forderung der stornierten
  Rechnung und das Guthaben stehen beide am Starttag, bis die Gutschrift an ihrem Tag gebucht ist. Die Endstände stimmen; legen Sie die
  erste Periode am oder vor ihrem Starttag an, dann stimmt auch der Starttag genau.
- Aufwände und Erträge von vor dem Start stehen nicht in den Ergebnissen von Kasmin; nur die offenen Posten und was Sie für den Start
  selbst eingeben.
- Eine Installation, deren Buchhaltung vor 0.33 begonnen hat, bekommt die Eröffnung in der nächsten Nacht (oder mit *Fehlende Belege
  buchen*) – außer ihre erste Periode ist abgeschlossen. Haben Sie eine Eröffnung der offenen Posten von Hand eingegeben, stornieren Sie
  sie vorher.
- Vorteile: Keine Eröffnung der offenen Posten muss eingegeben werden, und jede spätere Änderung eines alten Belegs wird von selbst
  gebucht – die offenen Posten je Person, die Bank und das Ergebnis der neuen Periode stimmen ohne Korrektur von Hand.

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
Beträge auf den Gegenseiten, so bleibt alles nachvollziehbar – am Tag im Feld *Datum*, ohne Änderung der Tag der Buchung, solange ihre
Periode offen ist, sonst heute (er braucht wie jede Buchung eine offene Periode). Hier storniert werden eingegebene Buchungen,
Umbuchungen zwischen Fonds und eingegebene Eröffnungen; Buchungen aus Belegen und die Eröffnung der offenen Posten werden über die Belege
korrigiert.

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
