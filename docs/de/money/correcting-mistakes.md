# Fehler korrigieren

Buchungen werden in Kasmin nie geändert oder gelöscht: Die Bücher müssen zeigen, was geschehen ist – auch einen Fehler und
seine Korrektur (genau das prüft die Rechnungsprüfung). Ein Fehler wird mit einer **zweiten Buchung** korrigiert – einem Storno
(Gegenbuchung), einer Gutschrift oder einer Buchung des Unterschieds. Welche, entscheidet eine Frage:

```text
                         Ist wirklich Geld falsch geflossen?
                    ┌──────────────┴──────────────┐
                  nein                            ja
   nur in Kasmin falsch (Tippfehler, falsche      der Kontoauszug zeigt es (zu viel, doppelt,
   Person, doppelt erfasst, falsche Rechnung)     an die falsche Person überwiesen)
                    │                              │
                    ▼                              ▼
     stornieren und neu erfassen          die Buchung bleibt – sie stimmt;
     (Gegenbuchung, Gutschrift)           der Unterschied ist eine Forderung,
                                          bis das Geld zurück ist
```

## 1. Nur in Kasmin falsch: stornieren und neu erfassen

| Fehler | Korrektur | Wo |
|---|---|---|
| Eine eingegebene Buchung (falsches Konto, Betrag, Kostenstelle) | *Stornieren* – eine Gegenbuchung mit denselben Zeilen in die Gegenrichtung – und neu buchen | *Finanzen → Buchungen → Stornieren* ([Buchhaltung](../accounting/bookings.md#buchungen)) |
| Eine Rechnung mit falschem Betrag oder falscher zahlender Person | *Stornieren* – eine Gutschrift mit eigener Nummer, die die Rechnung nennt – und eine neue Rechnung; ein einmal versendetes PDF bleibt, wie es ist | *Finanzen → Rechnungen → Stornieren* ([Rechnungen](invoices.md)) |
| Eine Zahlung der falschen Rechnung zugeordnet | der richtigen zuordnen: Kasmin bucht die Umbuchung am Tag der Änderung | *Finanzen → Zahlungen* ([Rechnungen](invoices.md)) |
| Eine Auslage irrtümlich freigegeben (falsches Konto, falsche Kostenstelle oder doppelt), noch nicht ausbezahlt | **Freigabe stornieren** – der Aufwand wird heute zurückgebucht, die Auslage ist wieder eingereicht | *Finanzen → Auslagen → … → Freigabe stornieren* ([Auslagen](expenses.md#eine-freigabe-stornieren)) |
| Eine Zahlung einer Eingangsrechnung, die nicht stattgefunden hat | *Zahlung stornieren* (nicht mehr, sobald der Kontoauszug sie bestätigt) | *Finanzen → Buchungen → Eingangsrechnungen* ([Eingangsrechnungen](organisations.md)) |
| Eine Auszahlung einer Auslage, die die Bank nicht ausgeführt hat (SEPA-Datei nie hochgeladen, Überweisung abgelehnt) | **Rückläufer: Auszahlung kam zurück** – die Auszahlung wird zurückgebucht, die Auslage ist wieder offen und wird neu ausbezahlt | *Finanzen → Auslagen → … → Rückläufer* ([Auslagen](expenses.md#eine-auszahlung-kam-zurück-rückläufer)) |
| Eine **Barauszahlung** einer Auslage irrtümlich erfasst (kein Geld übergeben) | **Barauszahlung stornieren** – die Auszahlung wird heute zurückgebucht, die Auslage ist wieder offen (mit Vier-Augen-Prinzip eine zweite Person). Nicht der *Rückläufer*: Bargeld kommt nicht von der Bank zurück | *Finanzen → Auslagen → … → Barauszahlung stornieren* ([Auslagen](expenses.md#eine-barauszahlung-irrtümlich-erfasst)) |
| Ein Ausgang des Kontoauszugs, der keine Zahlung dieses Kontos ist (der falsche Auszug importiert) | *Ignorieren* mit Grund – er wird wieder von *Ungeklärte Zahlungen* gebucht; *Zurücksetzen* macht es rückgängig | *Finanzen → Zahlungen → Ausgänge* ([Bankabgleich](payments.md)) |
| Ein Eingang aus dem falschen Auszug | *Ignorieren* – von *Ungeklärte Zahlungen* zurückgebucht und entfernt (auch REST/MCP); ein neuer Import des Auszugs bringt ihn zurück | *Finanzen → Zahlungen* ([Rechnungen](invoices.md)) |
| Eine Zeile des Kontoauszugs der falschen Buchung zugeordnet | *Zurücksetzen* – die Zeile ist wieder offen, ihre Buchungen bleiben | *Finanzen → Zahlungen → Ausgänge* ([Bankabgleich](payments.md)) |
| Eine Anlage irrtümlich ausgeschieden | *Ausscheiden rückgängig machen* | *Finanzen → Buchungen → Anlagen* ([Anlagen](../accounting/advanced.md)) |

**Warum eine Gegenbuchung und nicht Löschen:** Eine abgeschlossene Periode, ein gedruckter Bericht oder ein Export, den die
Steuerberatung hat, dürfen sich nachher nicht ändern. Die Gegenbuchung trägt das Datum von **heute** (in einer offenen Periode),
wenn das Original in einer abgeschlossenen Periode liegt; der Bericht der abgeschlossenen Periode bleibt, wie er war, die Korrektur
steht in der laufenden.

## 2. Geld ist wirklich falsch geflossen: Die Buchung bleibt, der Unterschied ist offen

Zeigt der Kontoauszug den Fehler, ist das Geld wirklich abgeflossen (oder eingegangen). Die Buchung dessen, was geschehen ist,
**stimmt** und bleibt; falsch ist, dass jemand Geld hat, das ihm nicht gehört. Das ist ein offener Posten, bis es zurück ist.

| Was geschehen ist | In Kasmin |
|---|---|
| **Mehr überwiesen als gebucht** (Auslage über 50,00, überwiesen 80,00) | die Zeile des Kontoauszugs: *Buchen → mehr überwiesen als gebucht*: die Auszahlung, und der Unterschied von 30,00 auf **Sonstige Forderungen**, bis er zurückkommt ([unten](#mehr-überwiesen-als-gebucht-der-unterschied-kommt-zurück)) |
| Eine Person hat auf eine Rechnung zu viel oder doppelt gezahlt | das Geld wird ein **Guthaben** der Person: für die nächste Rechnung verwendet oder als Rückzahlung zurücküberwiesen ([Rechnungen](invoices.md)) |
| **Eine Auszahlung einer Auslage kam zurück** (falsche IBAN: −61,70 und ein paar Tage später +61,70 auf dem Auszug) | die Auszahlung hat stattgefunden und bleibt von ihrer Zeile bestätigt; **Rückläufer** mit dem Eingang über +61,70 bucht die Auszahlung an dem Tag zurück, an dem das Geld zurückkam, und nimmt den Eingang von *Ungeklärte Zahlungen*; die Auslage ist wieder offen und wird neu ausbezahlt ([Auslagen](expenses.md#eine-auszahlung-kam-zurück-rückläufer)) |
| **Doppelt an eine Lieferantin oder einen Lieferanten gezahlt** | die zweite Zeile des Kontoauszugs: *Buchen → auf ein Konto*, **Sonstige Forderungen** – und die Rückzahlung auf dasselbe Konto, wenn sie kommt ([unten](#doppelt-an-lieferantinnen-gezahlt-sonstige-forderungen)); oder eine Gutschrift für die nächste Rechnung |

### Mehr überwiesen als gebucht: Der Unterschied kommt zurück

*Finanzen → Zahlungen → Ausgänge*, die Zeile des Kontoauszugs, die nicht passt (80,00 für eine Auszahlung von 50,00): **Buchen →
mehr überwiesen als gebucht (der Unterschied kommt zurück)**:

1. *Buchungen, die dazugehören*: die Auszahlung über 50,00 (angeboten werden die Buchungen um den Tag der Zeile; ohne eine ist die ganze
   Zeile der Unterschied).
2. *Text*: was es war, z. B. *Kim: Tippfehler im Online-Banking*; ausgefüllt mit Empfänger:in und Verwendungszweck der Zeile.

Kasmin bucht den Unterschied von 30,00 am Tag der Zeile als *Sonstige Forderungen / Bank* und ordnet die Zeile beiden Buchungen zu:
Bankkonto und Kontoauszug stimmen überein. Überweist Kim das Geld zurück, wartet der Eingang auf *Ungeklärte Zahlungen*:
*Zahlungen → Auf ein anderes Konto buchen*, Konto *Sonstige Forderungen*.

```text
                                     Bank      Sonstige Forderungen   Offene Auslagen (Kim)
10. Juli  Auszahlung der Auslage    −50,00                                0,00
11. Juli  Auszug: 80,00 hinaus, der Unterschied gebucht
                                    −30,00       30,00 zurückzuzahlen
20. Juli  Kim überweist 30,00 zurück +30,00        0,00
          ────────────────────────────────────────────────────────────────
          Saldo                     −50,00 = was die Auslage gekostet hat
```

Kommt das Geld nie zurück, buchen Sie es aus wie bei Lieferant:innen (unten). Falsche Buchungen gewählt: die Buchung des Unterschieds
*stornieren* – die Zeile ist wieder offen. Über REST und MCP: `POST /accounting/outgoing-payments/{id}/book` mit `kind` `overpaid`,
`bookings` und `text` (`book_outgoing_payment`).

### Doppelt an Lieferant:innen gezahlt: Sonstige Forderungen

Der Kontenplan hat das Systemkonto **Sonstige Forderungen** (ein Vermögenskonto) für Geld, das andere zurückzahlen müssen und
das keine Rechnung von Kasmin ist – doppelt an eine Lieferantin gezahlt, eine Kaution für einen Saal, die zurückkommt, eine fällige
Versicherungsleistung. Sein Name lässt sich ändern; löschen lässt es sich
nicht.

Beispiel: Die Rechnung des Hüttenwirts über 480,00 wird am 3. März per SEPA-Datei bezahlt und – irrtümlich – am 4. März noch einmal im
Online-Banking. Der Hüttenwirt zahlt das Geld am 20. März zurück.

1. *Finanzen → Zahlungen → Ausgänge*, die Zeile vom 4. März (−480,00, nicht zugeordnet): **Buchen → auf ein Konto**, Konto *Sonstige
   Forderungen*, Text *Hüttenwirt doppelt bezahlt, Rechnung 2027-118*. Gebucht am Tag der Zeile: *Sonstige Forderungen / Bank 480,00*.
2. Der Zahlungseingang vom 20. März (+480,00) wartet auf *Ungeklärte Zahlungen*: *Zahlungen → Auf ein anderes Konto buchen*, Konto
   *Sonstige Forderungen*, derselbe Text. Gebucht: *Ungeklärte Zahlungen / Sonstige Forderungen 480,00*.

```text
                                    Bank      Sonstige Forderungen   Verbindlichkeiten (Hüttenwirt)
 3. März  Rechnung bezahlt (SEPA)  −480,00                               0,00
 4. März  nochmals, Zeile gebucht  −480,00       480,00 zurückzuzahlen
20. März  Geld zurück, gebucht     +480,00         0,00
          ─────────────────────────────────────────────────────────────────────
          Saldo                    −480,00 = was die Rechnung gekostet hat; nichts offen, kein Aufwand doppelt
```

Bis das Geld zurück ist, zeigt die Bilanz die 480,00 auf *Sonstige Forderungen*; die Erfolgsrechnung zeigt nichts (kein Aufwand wurde doppelt gebucht). Kommt das Geld nie zurück, buchen Sie es mit einer Buchung *Sonstige Ausgaben /
Sonstige Forderungen* und einem Grund aus. Über REST und MCP: `POST /accounting/outgoing-payments/{id}/book` mit `kind` `account` und
`account` `Sonstige Forderungen` (`book_outgoing_payment`) und `POST /payments/{id}/book-elsewhere` (`book_payment_elsewhere`).

## 3. Gut zu wissen – und die Grenzen

- **Das Änderungsprotokoll** zeigt jede Korrektur mit wer und wann; das Journal zeigt das Original und die Gegenbuchung mit ihrer
  Nummer (*Storniert: Freigabe der Auslage Kim Kale: Bastelmaterial (Buchung 41)*).
- **Abgeschlossene Perioden** ändern sich nie: Eine Korrektur kommt in eine offene Periode. Muss sie in die abgeschlossene (z. B. vor
  der Rechnungsprüfung), eröffnen Sie die Periode mit Grund wieder ([Buchhaltung](../accounting/closing.md#abschluss)).
- **Eine freigegebene Auslage** lässt sich nicht zurücknehmen: Die Freigabe ist als Aufwand gebucht. Ein falscher Betrag, der noch
  nicht ausbezahlt ist, braucht eine Buchung des Unterschieds von Hand; einer, der ausbezahlt ist, ist der Fall *mehr
  überwiesen als gebucht* oben.
- **Eine Auszahlung, die der Kontoauszug bestätigt**, lässt sich nicht stornieren: Das Geld ist weg. Dann gelten die Wege aus
  Abschnitt 2 – für eine Auszahlung einer Auslage, die von der Bank zurückkam, der *Rückläufer* mit dem Eingang.
- Wenn unklar ist, welcher Weg passt, fragen Sie Ihre Steuerberatung – und schreiben Sie den Grund in den Text der Buchung: Die
  Rechnungsprüfung liest ihn.
