# Eröffnung und Jahresabschluss

## Wofür ist das?

Diese Seite zeigt, wie Sie die Buchhaltung beginnen (Eröffnung) und am Jahresende abschließen. Der Abschluss sperrt die Periode, damit sich keine Zahl mehr ändert.

## Start der Buchhaltung: die Eröffnung

Beginnt ein Verein mit Kasmin, hatte er schon Geld, Forderungen und Schulden. Der erste Tag der ersten Periode ist der **Start der Buchhaltung**;
was davor liegt, gehört zur bisherigen Buchhaltung. Die **Eröffnung** bringt den Stand dieses Tages in Kasmin, in zwei Teilen:

1. **Offene Posten aus den Belegen** legt Kasmin selbst an, als Buchung der Art *Eröffnung* am Starttag: noch nicht bezahlte Rechnungen (*Forderungen*
   der zahlenden Person), noch nicht verbrauchte Guthaben, noch nicht zugeordnete Zahlungen (*Ungeklärte Zahlungen*) und noch nicht erstattete
   Auslagen (*Offene Auslagen*). Die Gegenzeile ist der *Allgemeine Fonds*. Das geschieht beim Anlegen der ersten Periode, bei einer Periode in der
   Zukunft am Starttag.
2. **Alles andere tragen Sie ein:** die Stände von Bank und Kasse, Ausstattung, Schulden, Fonds – in der Eröffnungsbilanz (nächster
   Abschnitt). Auch offene [Eingangsrechnungen](../money/organisations.md) von vor dem Start und der Buchwert von [Anlagen](advanced.md) gehören
   dorthin, nicht in Teil 1.

### Eröffnungsbilanz

<a id="opening-balance"></a>

**Beispiel:** Der Sportverein Beispieltal beginnt am 01.01.2027 mit Kasmin. Bank 6.000,00, Kasse 200,00, Ausstattung 1.500,00; Verbindlichkeiten
aus Lieferungen 300,00, Verbindlichkeiten 1.000,00; der Allgemeine Fonds soll 5.000,00 haben, der Zeltfonds 1.500,00. Aus den Belegen kommen Forderungen 120,00 und Guthaben 80,00 dazu.

**So geht's:**

1. *Finanzen → Übersicht → Eröffnungsbilanz bearbeiten* (auch von *Perioden* aus).
2. Tragen Sie je Konto der **Aktiva** und der **Passiva** den Stand vom Starttag ein, und je **Fonds** seinen Betrag. Meist sind das die
   Schlusszahlen der bisherigen Buchhaltung. Schreiben Sie Beträge, wie Sie sie tippen: `6000`, `6.000,00`; ein leeres Feld ist 0.
3. Die Seite rechnet mit und sagt, ob es aufgeht. Wenn nicht, **geht die Differenz auf den Allgemeinen Fonds**; der Hinweis nennt, wie viel er
   dann hat. Im Beispiel sind Aktiva 7.820,00 und Passiva 7.880,00: Der Allgemeine Fonds wird um 60,00 niedriger gebucht.
4. *Eröffnungsbilanz buchen.*

Zeilen mit *aus den Belegen* sind die offenen Posten aus Teil 1: Sie sind nur zu lesen und werden über ihre Belege korrigiert. Jedes
weitere Speichern bucht nur, was sich gegenüber der Eröffnung **geändert** hat, als eine Buchung mit Ihrem Namen, so bleibt jede Änderung im
Journal. Ändern lässt sich die Eröffnungsbilanz, **solange die erste Periode offen ist**; danach öffnen Sie die Periode wieder.

### Spätere Änderungen alter Belege

Für jeden Beleg von vor dem Start merkt sich Kasmin seinen Stand zum Start. Ändert sich später etwas an ihm, bucht Kasmin nur den Unterschied,
an dem Tag, an dem es passiert: Wird eine zum Start offene Rechnung bezahlt, bucht Kasmin die Zahlung wie jede andere. Wird eine alte Rechnung
storniert, mindert die Gutschrift den Ertrag der neuen Periode. Eine Auslage von vor dem Start belastet das Ergebnis der neuen Periode nicht; gebucht wird nur ihre Auszahlung.

### Offene Rechnungen aus dem bisherigen System

Rechnungen, die im bisherigen System noch offen sind, übernehmen Sie mit ihrer alten Nummer
([Rechnungen](../money/invoices.md#taking-over-open-invoices)). Sie gehören zur Eröffnung, egal welches Datum sie tragen: Ihr
offener Betrag ist eine *Forderung* der zahlenden Person gegen den *Allgemeinen Fonds*, als eigene Buchung der Art *Eröffnung* –
am Starttag, solange die erste Periode offen ist, sonst am Tag der Übernahme. Die Eröffnungsbilanz geht deshalb weiter auf: Die
Forderung steht in der Zeile *aus den Belegen*, der Allgemeine Fonds ist um denselben Betrag höher. Ohne Buchhaltung bucht Kasmin
nichts; die Rechnung kommt in die Eröffnung, sobald Sie die Buchhaltung einschalten und die erste Periode anlegen.

**Beispiel:** Start am 01.01.2027. Die Rechnung 2026-15 über 340,00 ist offen und wird übernommen, am 03.02.2027 kommen 340,00:

| Tag | Buchung | Soll | Haben |
|---|---|---|---|
| 01.01.2027 | Eröffnung: offene Rechnung 2026-15 übernommen | Forderungen (zahlende Person) 340,00 | Allgemeiner Fonds 340,00 |
| 03.02.2027 | Zahlung | Bank 340,00 | Forderungen (zahlende Person) 340,00 |

Von einer Rechnung über 340,00, von der im bisherigen System schon 100,00 bezahlt sind, ist 240,00 offen: Die Eröffnung bucht
Forderungen 240,00 an Allgemeiner Fonds 240,00, die Zahlung von 240,00 Bank an Forderungen.

Die **Erfolgsrechnung** zählt eine übernommene Rechnung nie als Ertrag: Er gehört zur bisherigen Buchhaltung. Die
**Einnahmen-Ausgaben-Rechnung** zählt ihre Zahlung wie bei jeder Rechnung von vor dem Start als Einnahme des Jahres, in dem das
Geld kommt, auf dem Ertragskonto ihrer Zeilen (ohne Angabe *Sonstige Einnahmen*, bei einem Mitgliedsbeitrag das Konto der
Mitgliedsart). Eine Gutschrift dazu nimmt die Forderung gegen den Allgemeinen Fonds zurück und bucht ebenfalls keinen Ertrag.

### Den Start verschieben

Der Start lässt sich verschieben (*Finanzen → Perioden → Name und Daten ändern* oder eine Periode davor anlegen), **solange die erste Periode
offen ist**. Kasmin legt die Eröffnung dann für den neuen Start neu an. Früher: Belege der nun dazugehörigen Tage werden an ihren Tagen gebucht.
Später: nur, solange kein Beleg der Tage dazwischen gebucht ist. In beide Richtungen nicht, solange eine Anlage einen *Buchwert zu Beginn* hat
([Anlagen](advanced.md#anlagen-von-vor-dem-beginn-der-buchhaltung)).

## Abschluss

Der Abschluss rechnet das Jahr ab, überträgt die Ergebnisse in die Fonds und sperrt die Periode gegen Änderungen. Machen Sie ihn, wenn alle
Belege des Jahres gebucht sind und Sie die Berichte geprüft haben ([Berichte](reports.md)).

**So geht's:**

1. *Finanzen → Perioden*, in der Zeile der Periode auf *Abschließen*.
2. Lesen Sie die **Vorschau**: je Kostenstelle das Ergebnis, die Umlage und das Ergebnis danach, je Fonds der Wert vorher, das Ergebnis
   und der Wert danach – und jede Warnung (z. B. gekürzte Fixbeträge, ein Fonds, der negativ wird). **Fehler** verhindern den Abschluss, etwa
   eine umgelegte Kostenstelle ohne Schlüssel oder eine frühere Periode, die noch offen ist: Perioden werden der Reihe nach abgeschlossen.
3. *Periode abschließen*.

Kasmin bucht dann, in dieser Reihenfolge: die Anzahlungen für Veranstaltungen der Periode in sie hinein und die Abschreibung der Anlagen (nur mit
[Anlagen und Abgrenzungen](advanced.md)), die Umlagen ([Kostenstellen](chart-of-accounts.md#am-jahresende-umlegen)), dann stellt es Erträge und Aufwände
auf 0 und überträgt jedes Ergebnis in seinen Fonds. Alles wird **im Moment des Abschlusses** neu berechnet, nicht aus der Vorschau übernommen.

Eine **abgeschlossene Periode ist gesperrt**: Nichts mit einem Datum darin kann gebucht, geändert oder gelöscht werden. *Wiedereröffnen* zeigt die
Perioden, die mitgeöffnet werden (jede spätere abgeschlossene, weil sich ihre Anfangsstände ändern), und fragt nach einer Begründung; die
Abschlussbuchungen werden entfernt, der nächste Abschluss bucht sie neu. Die Daten einer **offenen** Periode lassen sich ändern (*Name und Daten
ändern*): Buchungen wandern über ihr Datum mit.

**Typischer Fehler:** Der Abschluss lässt sich nicht starten, weil noch Belege auf ihre Buchung warten ([Belege warten auf ihre Periode](bookings.md#belege-warten-auf-ihre-periode)).

## Stände von Bank und Kasse

<a id="money-accounts"></a>

Die Stände aller Bank- und Kassakonten stehen in der *Übersicht* in der Gruppe *Flüssige Mittel*; ein Klick auf das Konto öffnet sein Kontoblatt. Zum
Vergleich mit dem Kontoauszug öffnen Sie *Finanzen → Zahlungen → Eingänge*: Der Kasten *Bank- und Kassakonten* zeigt je Konto den Stand von heute. Tippen Sie
den **Stand laut Kontoauszug** ein (`5700` oder `5.700,00`), und Kasmin sagt, ob er übereinstimmt oder wie groß die Differenz ist. Der Stand
stimmt auch, wenn Zahlungen noch nicht zugeordnet sind: Sie stehen auf *Ungeklärte Zahlungen*, und der Kasten sagt, wie viele warten
([Bankabgleich](../money/payments.md)).

## Verwandte Themen

- [Ein Vereinsjahr als Beispiel](example-year.md)
- [Buchen](bookings.md)
- [Kontenplan, Kostenstellen und Fonds](chart-of-accounts.md)
- [Berichte und Exporte](reports.md)
- [Bankabgleich](../money/payments.md)
