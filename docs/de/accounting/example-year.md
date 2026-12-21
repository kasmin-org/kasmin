# Ein Vereinsjahr als Beispiel

## Wofür ist das?

Diese Seite zeigt an einem ganzen Vereinsjahr, welche Buchungen anfallen und wie Kasmin sie darstellt.

Der Kleingartenverein Sonnenwiese hat 62 Mitglieder: 45 Pächter:innen zahlen 120,00 € im Jahr, 17 Fördernde 20,00 €. Die Kassierin
Renate Fuchs führt die Buchhaltung 2027 mit Kasmin, von der ersten Buchung bis zum Abschluss. Alle Zahlen sind erfunden; Sie können
jeden Schritt in einer Testinstallation nachmachen. Eingeschaltet ist nur die Grundeinstellung (keine Kostenstellen, Fonds, Budgets,
Auslagen oder Anlagen).

## Im Jänner: die Buchhaltung beginnen

1. *Finanzen → Perioden → Neue Periode*: Name *2027*, Von *01.01.2027*, Bis *31.12.2027*, dann *Periode anlegen*.
2. *Finanzen → Übersicht → Eröffnungsbilanz bearbeiten*: Was der Verein am 1. Jänner hatte, steht im Kontoauszug und im Kassabuch
   vom 31.12.2026: Bank *8.420,00*, Kasse *150,00*. Der Allgemeine Fonds ist das, was dem Verein davon gehört: *8.570,00*. Die Seite
   rechnet mit und meldet *Aktiva und Passiva sind gleich*. Dann *Eröffnungsbilanz buchen*.

Der Allgemeine Fonds ist das freie Vermögen des Vereins: das, was nach Abzug der Schulden übrig ist. Mehr dazu unter
[Eröffnung](closing.md).

## Im Februar und März: Mitgliedsbeiträge

Renate schickt die Beitragsrechnungen ([Rechnungen](../money/invoices.md)): 45 × 120,00 + 17 × 20,00 = **5.740,00**. Kasmin bucht jede
Rechnung selbst; Renate tippt nichts. Bis Ende März kommt das Geld auf die Bank, und der
[Bankimport](../money/payments.md) ordnet die Zahlungen den Rechnungen zu: 43 Pächter:innen und alle 17 Fördernden, zusammen
**5.500,00**. Zwei Pächter:innen haben noch nicht bezahlt: 240,00 bleiben offen.

## Im April und Mai: die Wasserrechnung

Die Gemeinde schickt die Wasserrechnung über 1.180,00. Dafür gibt es noch kein passendes Konto:

1. *Finanzen → Kontenplan*, in der Gruppe *Verwaltung* auf *Konto anlegen*: Name *Wasser*.
2. *Finanzen → Buchungen → Buchung erfassen → Eingangsrechnung* ([Eingangsrechnungen](../money/organisations.md)): Rechnung der Gemeinde
   mit dem Konto *Wasser* eintragen. Am 12. Mai bezahlt Renate sie (*Bezahlen*).

## Im Mai und Juni: Spende und Gartenfest

Was keine Rechnung ist, bucht Renate unter *Finanzen → Buchungen → Buchung erfassen → Einnahme oder Ausgabe*. Das Formular fragt:
*Einnahme oder Ausgabe?*, *Betrag*, *Wofür*, *Kassa oder Bank*, *Datum*, *Text* und auf Wunsch *Belegnummer* und *Beleg* (Foto oder PDF).
Dann *Buchen*.

| Datum | Was | Einnahme oder Ausgabe | Betrag | Wofür | Kassa oder Bank |
|---|---|---|---|---|---|
| 20.05. | Spende zum Gartenfest | Einnahme | 150,00 | Spenden | Bank |
| 19.06. | Einkauf Getränke | Ausgabe | 186,40 | Verpflegung | Kasse |
| 19.06. | Einnahmen der Festkasse | Einnahme | 420,00 | Sonstige Einnahmen | Kasse |

Am 21. Juni bringt Renate 250,00 aus der Kasse zur Bank. Das ist weder Einnahme noch Ausgabe: *Zwischen eigenen Geldkonten*, *Woher*
Kasse, *Wohin* Bank.

## Im August: ein Beleg, zwei Zwecke

Im Baumarkt kauft Renate bar für 94,30 ein: Zaunlatten und Schrauben für 78,30, dazu für 16,00 etwas, das nicht zum Zaun gehört. Zwei
Zwecke auf einem Beleg – das geht nur mit *Buchung erfassen → Weitere Buchungsarten …*. Dort steht jede Zeile mit Soll oder Haben; beide
Seiten müssen gleich viel ergeben. Aufwände stehen im Soll, das Geld, das dafür wegging, im Haben:

| Konto | Soll | Haben |
|---|---|---|
| Material | 78,30 | |
| Sonstige Ausgaben | 16,00 | |
| Kasse | | 94,30 |

Datum *07.08.2027*, Text *Baumarkt Zaunreparatur*, Belegnummer *B-17*. Mehr dazu: [Buchen](bookings.md).

## Im Oktober und Dezember: Versicherung und Bankspesen

Zwei Ausgaben von der Bank, wie im Juni gebucht: am 01.10. die Versicherung (265,00, Wofür *Versicherungen*), am 31.12. die Bankspesen
(38,40, Wofür *Bankspesen*).

## Im Dezember: nachsehen, ob alles stimmt

1. *Finanzen → Zahlungen → Eingänge*, Kasten *Bank- und Kassakonten*: Renate tippt den *Stand laut Kontoauszug* ein, 12.836,60. Kasmin
   antwortet *Stimmt mit den Buchungen überein*. Die Kasse hat 39,30 und stimmt mit dem Kassabuch.
2. *Finanzen → Berichte → Einnahmen-Ausgaben-Rechnung* ([Berichte](reports.md)) zählt das Geld, das 2027 floss:

| | 2027 |
|---|---:|
| Mitgliedsbeiträge | 5.500,00 |
| Spenden | 150,00 |
| Sonstige Einnahmen | 420,00 |
| **Einnahmen** | **6.070,00** |
| Verpflegung | 186,40 |
| Material | 78,30 |
| Wasser | 1.180,00 |
| Versicherungen | 265,00 |
| Bankspesen | 38,40 |
| Sonstige Ausgaben | 16,00 |
| **Ausgaben** | **1.764,10** |
| **Überschuss** | **4.305,90** |

Der Geldbestand stieg von 8.570,00 auf 12.875,90 (Bank 12.836,60, Kasse 39,30); *Kontrolle (muss 0 sein)* zeigt 0,00. Die *Übersicht*
zeigt 4.545,90 Überschuss: Sie rechnet die 240,00 offenen Beitrag schon mit, weil die Rechnung verschickt ist. Die *Vermögensübersicht*
am 31.12.2027 nennt sie als Forderungen.

## Im Jänner 2028: prüfen lassen und abschließen

1. *Finanzen → Berichte → Berichtspaket (PDF)* gibt der Rechnungsprüfung alles in einer Datei; der *Export für die Steuerberatung* ist
   eine CSV-Datei aller Buchungen.
2. *Finanzen → Perioden*, bei *2027* auf *Abschließen*. Die Vorschau zeigt, dass der Überschuss 4.545,90 in den Allgemeinen Fonds
   geht: von 8.570,00 auf 13.115,90. Dann *Periode abschließen*; ab jetzt sperrt Kasmin 2027 gegen Änderungen ([Abschluss](closing.md#abschluss)).
3. Die Periode 2028 legt Renate an, bevor sie gebraucht wird – Kasmin legt nie selbst eine an. Bank, Kasse und die offenen
   240,00 gehen von selbst als Anfangsstände hinüber.

## Verwandte Themen

- [Buchen](bookings.md)
- [Berichte und Exporte](reports.md)
- [Eröffnung und Abschluss](closing.md)
- [Kontenplan, Kostenstellen und Fonds](chart-of-accounts.md)
- [Rechnungen](../money/invoices.md)
