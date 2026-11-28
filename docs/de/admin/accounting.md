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

## Berichte

*Buchhaltung → Berichte*: Bilanz an einem Tag, Erfolgsrechnung einer Periode (auf Wunsch einer Kostenstelle), Kostenstellen (Erträge,
Aufwände, Umlage, Ergebnis, Budget und Differenz), Fondsspiegel (Anfang, Ergebnis, Umbuchungen, Ende – vorläufig, solange die Periode
offen ist), Kontoblatt eines Kontos und offene Posten je Person. Jeder Bericht lässt sich als Excel, CSV oder PDF herunterladen.

## Buchhaltungseinstellungen

*Buchhaltung → Einstellungen → Buchhaltungseinstellungen* enthält die Einstellungen, die zur Buchhaltung gehören, für die
Rollen, die *Finanzen* bearbeiten dürfen (*Administration*, *Vorstand*, *Finanzen*); die Schalter *Kostenstellen
verwenden* und *Fonds verwenden* bleiben in den globalen Einstellungen, Bankkonto, Nummern und Erinnerungen der Rechnungen
in den Rechnungseinstellungen.

| Einstellung | Bedeutung |
|---|---|
| Freigabe durch eine zweite Person | das Vier-Augen-Prinzip der Auslagen, einschaltbar nur, solange mindestens zwei Personen freigeben können – siehe [Auslagen](expenses.md#freigabe-durch-eine-zweite-person-vier-augen-prinzip) |
| Belegdateien nach einer Frist löschen | ein, **7 Jahre** – siehe unten |
| IBAN-Kopien ausbezahlter Auslagen löschen | ein, **0 Tage**: in der Nacht nach der Auszahlung – siehe unten |

### Aufbewahrung von Belegen und IBAN-Kopien

**Was gelöscht wird.** Zwei Arten von Dateien und Daten, jede mit ihrer eigenen Frist, und **sonst nichts** – nie eine
Buchung, ein Betrag, ein Datum oder ein Text:

| | Was | Bleibt | Wird gelöscht |
|---|---|---|---|
| Belegdateien | das Foto oder PDF einer erledigten Auslage (ausbezahlt, gespendet, mit einem Vorschuss abgerechnet oder abgelehnt) und einer eingegebenen Buchung | Auslage und Buchung mit allem anderen, die Belegnummer | die Datei; Auslage und Buchung zeigen *Beleg nach der Aufbewahrungsfrist gelöscht am …* |
| IBAN-Kopien | die IBAN, die Kasmin bei der Auszahlung per Bank in die Auslage kopiert | die Auslage, der Name der Kontoinhaberin oder des Kontoinhabers, die IBAN, die die Person für Erstattungen gespeichert hat | die Kopie in der Auslage |

Eine Auslage, die auf eine Entscheidung oder die Auszahlung wartet, behält ihren Beleg, egal wie alt er ist. Belegdateien
eingegebener Buchungen zählen mit: Sie sind Belege der Buchhaltung wie die Belege der Auslagen, und eine Regel für alle ist
leichter einzuhalten. Jede Frist lässt sich ausschalten – dann bleiben die Dateien oder Kopien unbegrenzt. Gelöscht werden
nur Dateien in den Ordnern der Belege, und eine Datei, die eine andere Auslage oder Buchung noch braucht, bleibt, bis auch
diese fällig ist.

**Wie lange.** Eine Belegdatei bleibt die eingestellten Jahre, gezählt ab dem **Ende des Kalenderjahres, in dem die
Buchungsperiode ihrer Buchung endet** – so wird die gesetzliche Aufbewahrung von Buchhaltungsbelegen in vielen Ländern
gezählt (in Österreich 7 Jahre, § 132 BAO; andere Länder anders – klären Sie es mit Ihrer Steuerberatung). Der Tag der
Buchung ist die letzte Buchung der Auslage (Freigabe, Auszahlung, Spende) oder das Datum einer eingegebenen Buchung; eine
abgelehnte Auslage zählt mit ihrem Datum. Ohne Periode zählt das Kalenderjahr dieses Tages. Eine IBAN-Kopie bleibt die
eingestellten Tage nach dem Tag, an dem die Auszahlung in Kasmin **erfasst** wurde – nicht nach dem eingetragenen Tag der
Auszahlung, der in der Vergangenheit oder Zukunft liegen kann; 0 löscht sie in der Nacht danach, denn sie wird nur für die
SEPA-Datei der Auszahlung gebraucht.

**Wann.** Jede Nacht (um 03:40, mit den anderen Nachtläufen) löscht Kasmin, was fällig ist, und schreibt es ins
Audit-Protokoll: ein Eintrag je geänderter Auslage und einer für den Lauf mit den Zahlen. Beim Speichern einer Einstellung
wird nichts gelöscht. Der Befehl `php artisan kasmin:accounting:retention --dry-run` zeigt, was fällig ist, ohne
`--dry-run` löscht er sofort – nur als Alternative; nichts braucht die Kommandozeile.

**Eine kürzere Frist.** Lässt eine Änderung den nächsten Nachtlauf mehr löschen als die gespeicherten Fristen – eine Frist
verkürzt oder wieder eingeschaltet –, zeigt die Seite, was gelöscht wird, z. B. *Mit diesen Fristen löscht der nächste
Nachtlauf 38 Belegdateien und 12 IBAN-Kopien*, und speichert erst, wenn der genannte Satz eingetippt ist, z. B. *38
Belegdateien und 12 IBAN-Kopien werden gelöscht.* Eine längere Frist oder das Ausschalten braucht keine Bestätigung.
Gelöschte Dateien lassen sich nicht wiederherstellen: Die Datensicherungen von Kasmin enthalten die Datenbank, nicht die
Dateien, und IBAN-Kopien nur, bis die Sicherung ausgetauscht wird (standardmäßig nach 7 Tagen). Brauchen Sie Dateien länger
als eingestellt, bewahren Sie anderswo eine Kopie auf.

```text
Auszahlung per Bank ──► IBAN in die Auslage kopiert ──► SEPA-Datei
                                          │
                        Tage nach der Auszahlung (0 = die nächste Nacht)
                                          ▼
                          Nachtlauf: IBAN-Kopie gelöscht

Buchung mit Beleg (Auslage erledigt oder eingegebene Buchung)
        │
        ▼
Ende des Kalenderjahres, in dem ihre Periode endet + Jahre (7)
        │
        ▼
Nachtlauf am Tag danach: Datei gelöscht, Buchung und Auslage bleiben
```

**Beispiel** (Perioden vom 19. Oktober bis 18. Oktober, wie im Beispiel der Perioden oben):

| Beleg | Gebucht | Seine Periode endet | Aufbewahrt bis | Gelöscht in der Nacht zum |
|---|---|---|---|---|
| Kims Bastelmaterial, 61,70, ausbezahlt per Bank am 5. November 2026 – IBAN-Kopie | 5.11.2026 | – | 5.11.2026 (0 Tage) | 6.11.2026 |
| Kims Bastelmaterial – Belegdatei | 5.11.2026 (Auszahlung) | 18.10.2027 | 31.12.2034 | 1.1.2035 |
| Eingegebene Buchung *Einkauf*, 42,50 bar, mit Beleg | 15.3.2027 | 18.10.2027 | 31.12.2034 | 1.1.2035 |
| Robins Porto, 18,30, ausbezahlt am 26. Oktober 2027 – Belegdatei | 26.10.2027 | 18.10.2028 | 31.12.2035 | 1.1.2036 |
| Eine abgelehnte Auslage vom 2. November 2027 | 2.11.2027 | 18.10.2028 | 31.12.2035 | 1.1.2036 |
| Eine Auslage vom 10. November 2027, die noch auf die Entscheidung wartet | – | – | solange sie offen ist | – |

Am 2. Jänner 2030 verkürzt die Kassierin die Frist der Belegdateien von 7 auf 2 Jahre und schaltet die IBAN-Kopien wieder
ein (sie waren unbegrenzt aufbewahrt): Die Seite nennt *2 Belegdateien und 2 IBAN-Kopien* – Kims Beleg und die eingegebene
Buchung (Periode endet 2027, also aufbewahrt bis 31. Dezember 2029) und die zwei IBAN-Kopien – und speichert erst, wenn *2
Belegdateien und 2 IBAN-Kopien werden gelöscht.* eingetippt ist. Gelöscht wird in der folgenden Nacht. Diese Beispiele sind
Tests von Kasmin.

**Bestehende Installationen.** Eine Installation, die vor dieser Version schon Belegdateien oder ausbezahlte Auslagen hatte,
bekommt mit dem Update beide Fristen **ausgeschaltet** (unbegrenzt aufbewahrt), und die Administration eine Systemmeldung
*Aufbewahrung von Belegen und IBAN-Kopien festlegen*: Gelöscht wird nichts, bevor jemand die Fristen auf der Seite gewählt
hat. Eine neue Installation beginnt mit 7 Jahren und 0 Tagen.

**Vorteile und Grenzen.** Personenbezogene Daten bleiben nicht länger als nötig (IBANs) oder als das Gesetz verlangt
(Belege), ohne dass jemand daran denken muss. Die Bücher bleiben vollständig: Beträge, Texte und Belegnummern bleiben,
Berichte und Abschluss ändern sich nie. Kasmin kann nicht wissen, welche Frist Ihr Recht verlangt – die Voreinstellung von
7 Jahren passt zu Österreich. Dateien, die andere Programme aufbewahren (z. B. die Bank), berührt Kasmin nicht.
