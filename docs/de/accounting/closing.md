# Eröffnung und Jahresabschluss

## Start der Buchhaltung: die Eröffnung

Der erste Tag der ersten Periode ist der **Start der Buchhaltung**. Belege von davor – Rechnungen, Gutschriften, Zahlungen,
Rückzahlungen, Auslagen – gehören zur Zeit davor (zur bisherigen Buchhaltung) und werden nicht einzeln gebucht. Was von ihnen am
Starttag noch **offen** ist, bucht Kasmin selbst als eine **Eröffnungsbuchung**, mit dem Datum des Starttags, vom System angelegt
(ohne Person), von der Art *Eröffnung*:

| Offener Posten am Starttag | Aus | Konto, je Person |
|---|---|---|
| was von Rechnungen von vor dem Start noch zu zahlen ist | Rechnungen und Gutschriften, abzüglich ihrer Zahlungen von vor dem Start | *Forderungen* der zahlenden Person |
| noch nicht verwendete Guthaben | Überzahlungen, Zahlungen stornierter Rechnungen, abzüglich Rückzahlungen von vor dem Start | *Guthaben* der zahlenden Person |
| noch nicht zugeordnete Zahlungen | Bankimport von vor dem Start | *Ungeklärte Zahlungen* |
| noch zu erstattende Auslagen | Auslagen mit einem Beleg von vor dem Start, eingereicht oder freigegeben und nicht vor dem Start ausbezahlt (oder gespendet) | *Offene Auslagen* der Person |

Die Gegenzeile ist der **Allgemeine Fonds** (das freie Eigenkapital). Jede Zeile nennt die Belege, aus denen sie kommt, z. B.
*Rechnung R12, Zahlung 15.09.2026 Alex Ash*. Nicht in der Eröffnung: die Stände der Bank- und Kassakonten, die Fonds und alles, wofür
Kasmin keine Belege hat – tragen Sie sie in die [Eröffnungsbilanz](#opening-balance) ein (davor als Buchung am
Starttag). Ebenfalls nicht darin, obwohl Kasmin sie kennt: was von [Eingangsrechnungen](../money/organisations.md) von vor dem Start noch
offen ist, und der Buchwert zu Beginn der [Anlagen](advanced.md) – tragen Sie auch sie in die Eröffnungsbilanz ein
(*Verbindlichkeiten aus Lieferungen*, *Ausstattung (Anlagen)*).

**Wann:** gleich beim Anlegen der ersten Periode, wenn ihr Starttag gekommen ist; bei einer ersten Periode, die in der Zukunft
beginnt, am Starttag (durch den Nachtlauf, *Fehlende Belege buchen* oder die nächste Buchung). Die Eröffnung wird über die Belege
korrigiert, nie in der Buchungsliste storniert.

### Eröffnungsbilanz

<a id="opening-balance"></a>

Was der Verein **am Starttag hatte und schuldete** – die Stände von Bank und Kasse, Ausstattung, Schulden, die Fonds – wird in
**einem Formular** eingetragen: *Kontenplan → Eröffnungsbilanz bearbeiten* (118; auch von den Perioden aus). Meist
sind das die Schlusszahlen der bisherigen Buchhaltung, z. B. ihre Vermögensübersicht des Vorjahres.

```text
 Eröffnungsbilanz am 01.01.2027
 Aktiva                                │ Passiva
   Bank                 [ 6.000,00 ]   │   Verbindlichkeiten aus Lieferungen [   300,00 ]
   Kasse                [   200,00 ]   │   Verbindlichkeiten          [ 1.000,00 ]
   Ausstattung          [ 1.500,00 ]   │   Guthaben (aus den Belegen)       80,00
   Forderungen (aus den Belegen) 120,00│   Allgemeiner Fonds          [ 5.000,00 ]
                                       │   Zeltfonds                  [ 1.500,00 ]
 Summe Aktiva             7.820,00     │ Summe Passiva                 7.880,00
 → Aktiva und Passiva unterscheiden sich um −60,00. Die Differenz geht auf den Allgemeinen Fonds: Er hat dann 4.940,00.
```

- Ein Feld je Konto der **Aktiva** und der **Passiva** in der Reihenfolge des Kontenplans und eines je **Fonds** (nur der Allgemeine
  Fonds, solange *Fonds verwenden* aus ist – und jeder andere Fonds, der in der Eröffnung etwas hat, damit sein Betrag nicht als
  Differenz gilt). Beträge so, wie man sie tippt: `6000`, `6.000,00`, `6,000.00`; negativ mit Minus; ein leeres Feld ist 0. Ein Feld,
  das kein Betrag ist (z. B. `6.000,00 EUR`), wird beim Buchen mit dem Namen seiner Zeile abgelehnt – gebucht wird dann nichts.
- Die Seite rechnet **beim Tippen** mit und sagt, ob es aufgeht. Wenn nicht, geht die **Differenz auf den Allgemeinen Fonds** – der
  Hinweis sagt, wie viel er dann hat. Im Beispiel ist der eingetragene Allgemeine Fonds um 60,00 zu hoch: Er wird mit 4.940,00 gebucht.
- Zeilen mit **aus den Belegen** sind die offenen Posten, die Kasmin am Starttag selbst findet (Forderungen, Guthaben, Ungeklärte
  Zahlungen, Offene Auslagen, siehe oben): nur angezeigt, korrigiert über ihre Belege. Anzahlungen für spätere
  Veranstaltungen (*Geleistete Anzahlungen*, *Erhaltene Anzahlungen*) werden hier nicht eingetragen.
- **Eröffnungsbilanz buchen** bucht nur, was sich gegenüber dem, was die Eröffnung schon enthält, **geändert** hat – als **eine
  Buchung der Art *Eröffnung*** am Starttag, Text *Eröffnungsbilanz 01.01.2027*, mit der Person, die gebucht hat, und einem Eintrag im
  Protokoll (jede Zeile alt → neu). Unverändert noch einmal gespeichert, wird nichts gebucht. Eine spätere Korrektur bucht nur ihre
  Differenz, so bleibt jede Änderung im Journal – nie wird still überschrieben:

```text
 1. Speichern  Bank 6.000 · Kasse 200 · Ausstattung 1.500 | Verb. a. L. 300 · Verbindlichkeiten 1.000 · Allg. Fonds 4.940 · Zeltfonds 1.500
 2. Speichern  die Bank hatte 6.500,00, sonst alles gleich:
               Bank 500,00 an Fonds (Eigenkapital) / Allgemeiner Fonds 500,00    → der Allgemeine Fonds hat 5.440,00
```

- **Änderbar, solange die erste Periode offen ist.** Danach zeigt die Seite die Eröffnungsbilanz nur noch an (öffnen Sie die erste
  Periode wieder, um sie zu korrigieren). Ohne Buchhaltung (*nur Rechnungen*) gibt es die Seite nicht.
- **Die Eröffnung enthält** jede Buchung der Art *Eröffnung* am Starttag: die Eröffnung aus den Belegen, die hier gemachten Buchungen
  und Eröffnungsbuchungen, die in früheren Versionen von Hand eingegeben wurden. Was eine solche Buchung auf einem Konto hat, das hier
  kein Feld hat (z. B. ein Ertragskonto), bleibt, wie es ist: Es gilt weder als Differenz, noch wird es noch einmal gebucht.
- **Vor dem Starttag:** Die Eröffnungsbilanz lässt sich eintragen, sobald es die erste Periode gibt, auch vor ihrem ersten Tag. Die
  Eröffnung aus den Belegen kommt wie oben beschrieben am Starttag dazu und fügt ihre offenen Posten (und deren Gegenbuchung auf dem
  Allgemeinen Fonds) hinzu; das Formular noch einmal zu speichern, bucht dann nichts.
- **Der Start verschiebt sich:** Bekommt die erste Periode einen anderen ersten Tag (nur, solange nichts abgeschlossen ist), wandern die
  am alten Starttag eingegebenen Eröffnungsbuchungen auf den neuen (Protokoll *Eröffnungsbilanz verschoben*) – die Eröffnungsbilanz
  ist immer die des ersten Tags; die Eröffnung aus den Belegen wird neu gemacht.
- Verbindlichkeiten aus Lieferungen, die hier eingetragen werden, sind ein Betrag; um sie je Lieferant:in zu führen (Bericht *Offene
  Posten*), buchen Sie sie stattdessen als Buchung der Art *Eröffnung* am Starttag mit der Lieferant:in in jeder Zeile.

REST und MCP: `GET /accounting/opening-balance` (`get_opening_balance`), `PUT /accounting/opening-balance` mit `values` (Schlüssel
einer Zeile → Betrag) und auf Wunsch `preview: true` (`set_opening_balance`) – siehe [API](../api/rest.md).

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
| eine Zahlung von vor dem Start wird ein Guthaben (Stornierung, Korrektur) | *Forderungen* an *Guthaben* (Tag der Änderung) |
| ein Guthaben von vor dem Start wird zurückgezahlt / für eine Rechnung verwendet | *Guthaben* an *Bank* / *Guthaben* an *Forderungen* |
| eine nicht zugeordnete Zahlung von vor dem Start wird zugeordnet / auf ein anderes Konto gebucht | *Ungeklärte Zahlungen* an *Forderungen* / an dieses Konto |
| eine Auslage von vor dem Start wird freigegeben | nichts: der Aufwand gehört zur Zeit davor |
| … ausbezahlt / gespendet | nur die Zahlung: *Offene Auslagen* an *Bank* oder *Kasse* / an *Spenden* (ab dem Start) |
| … mit einem Tag vor dem Start ausbezahlt (erst nach der Eröffnung erfasst) | die Auszahlung gehört zur Zeit davor und wird nicht gebucht; die Auslage war am Starttag also doch nicht offen: *Offene Auslagen* an *Allgemeiner Fonds*, am Starttag, solange die erste Periode offen ist, sonst heute |
| … abgelehnt | *Offene Auslagen* an *Allgemeiner Fonds* (Tag der Ablehnung): sie war in der Eröffnung und ist nicht mehr offen. Gegen den Fonds, nicht ins Ergebnis: Die Auslage gehört in die Zeit davor, das Ergebnis der neuen Periode bleibt unberührt (z. B. eine abgelehnte Auslage über 15,00: Der Allgemeine Fonds wächst um 15,00, die Erfolgsrechnung zeigt nichts) |
| eine Zahlung oder Rückzahlung mit Datum vor dem Start wird erst nach der Eröffnung erfasst (z. B. ein alter Auszug später importiert) | sie wird zur Eröffnung **ergänzt**: ihr offener Posten gegen den *Allgemeinen Fonds*, am Starttag, solange die erste Periode offen ist, sonst heute |
| eine Auslage mit einem Beleg von vor dem Start wird erst nach der Eröffnung eingereicht | wie üblich: der Aufwand am Tag der Freigabe – und sie bleibt aus jeder später angelegten Eröffnung draußen, weil sie gebucht ist |

**Das Beispiel der Entscheidung** (erfundene Zahlen; es ist ein Test von Kasmin): Rechnung R12 über 300,00 an Alex Ash am 10.09.2026,
bezahlt am 15.09.2026; die Buchhaltung startet am 19.10.2026; am 10.11.2026 wird die Rechnung storniert, am 05.12.2026 das Geld
zurückgezahlt.

| Tag | Buchung | Soll | Haben |
|---|---|---|---|
| 19.10. | Eröffnung: nichts ist offen (voll bezahlt) | – | – |
| 10.11. | Gutschrift zu R12 | *Sonstige Einnahmen* 300,00 | *Forderungen* (Alex Ash) 300,00 |
| 10.11. | die Zahlung vom 15.09. wird ein Guthaben | *Forderungen* (Alex Ash) 300,00 | *Guthaben* (Alex Ash) 300,00 |
| 05.12. | Rückzahlung | *Guthaben* (Alex Ash) 300,00 | *Bank* 300,00 |

Ergebnis: die Bank −300,00, der Ertrag der Periode −300,00 (die Stornierung), und Alex Ash hat offene Posten von 0 – Forderungen 0,00
und Guthaben 0,00.

Weitere Beispiele (ebenfalls Tests):

- **Eine zum Start offene Rechnung, später bezahlt:** Rechnung über 250,00 im September, unbezahlt. Eröffnung: *Forderungen* (zahlende
  Person) 250,00 an *Allgemeiner Fonds* 250,00. Bezahlt am 05.11.: *Bank* 250,00 an *Forderungen* 250,00 – Forderungen 0,00, der
  Allgemeine Fonds hält die 250,00, die eingegangen sind.
- **Ein Guthaben zum Start, später verwendet:** Rechnung über 100,00, im September mit 130,00 bezahlt. Eröffnung: *Allgemeiner Fonds*
  30,00 an *Guthaben* (zahlende Person) 30,00. Am 02.11. wird eine neue Rechnung über 80,00 ausgestellt und das Guthaben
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
- In beide Richtungen nur, solange keine Anlage einen *Buchwert zu Beginn* hat (er ist der Wert am alten ersten Tag); siehe
  [Anlagen](advanced.md#6-anlagen-von-vor-dem-beginn-der-buchhaltung).

### Grenzen und Vorteile

- Die Eröffnung nimmt die Belege **so, wie sie beim Anlegen sind**, nicht wie am Starttag: Ob eine Zahlung zugeordnet, ein Guthaben oder
  ungeklärt ist, hat in Kasmin kein Datum. Hat sich so eine Zahlung zwischen Starttag und Anlegen der Eröffnung geändert (z. B. eine
  Rechnung von vor dem Start wurde in dieser Zeit storniert), hat die Eröffnung schon den neuen Stand – die Forderung der stornierten
  Rechnung und das Guthaben stehen beide am Starttag, bis die Gutschrift an ihrem Tag gebucht ist. Die Endstände stimmen; legen Sie die
  erste Periode am oder vor ihrem Starttag an, dann stimmt auch der Starttag genau.
- Aufwände und Erträge von vor dem Start stehen nicht in den Ergebnissen von Kasmin; nur die offenen Posten und was Sie für den Start
  selbst eingeben.
- Vorteile: Keine Eröffnung der offenen Posten muss eingegeben werden, und jede spätere Änderung eines alten Belegs wird von selbst
  gebucht – die offenen Posten je Person, die Bank und das Ergebnis der neuen Periode stimmen ohne Korrektur von Hand.

Die Daten einer **offenen** Periode lassen sich nachträglich ändern (*Name und Daten ändern*): Buchungen gehören über ihr Datum zu
einer Periode, also wandern sie mit, und die Nachbarperiode zieht mit. Kasmin zeigt vorher, wie viele Buchungen danach zu einer
anderen Periode gehören. Eröffnungswerte werden nie gespeichert, sondern berechnet – sie stimmen daher immer.

Eine **abgeschlossene** Periode ist gesperrt: Nichts mit einem Datum darin kann gebucht, geändert oder gelöscht werden.
*Wiedereröffnen* zeigt die Perioden, die mitgeöffnet werden – jede spätere abgeschlossene, weil sich ihre Eröffnungswerte ändern –,
und fragt nach einer Begründung.

## Abschluss

*Buchungsperioden → Abschließen* zeigt zuerst eine Vorschau: je Kostenstelle das Ergebnis, die Umlage und das Ergebnis danach; je Fonds
den Wert vorher, das Ergebnis und den Wert danach; und jede Warnung (gekürzte Fixbeträge, eine Kostenstelle mit Erträgen, die in keinem
Schlüssel vorkommt, ein Fonds, der negativ wird, eine Veranstaltung der Periode, deren Anzahlungen angehalten sind); die in die Periode
umgebuchten und die in spätere abgegrenzten Anzahlungen (siehe [Anzahlungen für spätere Veranstaltungen](advanced.md#anzahlungen-für-spätere-veranstaltungen)).
Fehler (eine umgelegte Kostenstelle ohne Schlüssel, eine frühere Periode noch offen) verhindern den Abschluss. Das Abschließen bucht zuerst
die Anzahlungen für Veranstaltungen der Periode in sie um, dann die Abschreibungen und die Umlagen, überträgt jedes Ergebnis in seinen
Fonds, stellt Erträge und Aufwände auf 0 und sperrt die Periode. Perioden werden in der Reihenfolge ihrer Daten abgeschlossen.

Was der Abschluss bucht, wird **im Moment, in dem er die Periode sperrt,** noch einmal berechnet und nicht aus der Vorschau übernommen:
Eine Buchung, die dazwischen kommt – von einer anderen Person, einem Import oder dem Nachtlauf –, wird wie jede andere abgeschrieben,
umgelegt und in den Fonds übertragen. Während ein Abschluss läuft, warten Buchungen in die Periode auf ihn und werden dann abgelehnt
(die Periode ist abgeschlossen); ein Abschluss wartet auf die Buchungen, die gerade laufen.

## Stände von Bank und Kasse

<a id="money-accounts"></a>

| Was | Wo |
|---|---|
| der Stand jedes Bank- und Kassakontos | *Finanzen → Übersicht* ([Kontenplan](chart-of-accounts.md#chart-of-accounts)), Bilanz, Gruppe *Flüssige Mittel* der Aktiva |
| das Kontoblatt eines Kontos | ein Klick auf das Konto in der Übersicht oder auf ein Konto in der Liste der Buchungen |
| der Stand laut Kontoauszug zum Vergleich, die ungeklärten Zahlungen | *Finanzen → Zahlungen → Eingänge*, die Seite des **Bankimports**: der Kasten *Bank- und Kassakonten* über der Liste |

Auf der Seite der Zahlungen zeigt der Kasten *Bank- und Kassakonten* je Bank- und Kassakonto den Stand von heute; tippen Sie den
**Stand laut Kontoauszug** ein (so, wie man Beträge tippt: `5700`, `5.700,00` oder `5,700.00`), und er sagt, ob er übereinstimmt oder wie
groß die Differenz ist. Mit Fonds listet er die Fonds, die
dem Konto zugeordnet sind. *Kontoblatt* öffnet alle Zeilen des Kontos mit dem laufenden Stand.

Der Bankimport ordnet die Zeilen des Auszugs den Buchungen zu: Eingänge den Rechnungen, Ausgänge den schon gebuchten Auszahlungen
(*Finanzen → Zahlungen → Ausgänge*) – siehe [Bankabgleich](../money/payments.md).

Der Stand eines Bankkontos stimmt auch dann mit dem Auszug überein, wenn Zahlungen noch nicht zugeordnet sind: Jede importierte
Zahlung wird am Tag der Zahlung gebucht, die noch nicht zugeordneten gegen das Systemkonto **Ungeklärte Zahlungen** (siehe
[Rechnungen und Zahlungen → Ungeklärte Zahlungen](../money/payments.md#ungeklärte-zahlungen-klären)). Unter den Konten zeigt der Kasten, wie viel
noch ungeklärt ist und wie viele Zahlungen warten. Auf *Ungeklärte Zahlungen* wird nichts von Hand eingegeben.
