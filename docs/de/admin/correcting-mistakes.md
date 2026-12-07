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
     (Gegenbuchung, Gutschrift)           der Unterschied ist eine Forderung oder ein Vorschuss,
                                          bis das Geld zurück ist oder abgerechnet wurde
```

## 1. Nur in Kasmin falsch: stornieren und neu erfassen

| Fehler | Korrektur | Wo |
|---|---|---|
| Eine eingegebene Buchung (falsches Konto, Betrag, Kostenstelle) | *Stornieren* – eine Gegenbuchung mit denselben Zeilen in die Gegenrichtung – und neu buchen | *Buchhaltung → Buchungen → Stornieren* ([Buchhaltung](accounting.md#buchungen)) |
| Eine Rechnung mit falschem Betrag oder falscher zahlender Person | *Stornieren* – eine Gutschrift mit eigener Nummer, die die Rechnung nennt – und eine neue Rechnung; ein einmal versendetes PDF bleibt, wie es ist | *Finanzen → Rechnungen → Stornieren* ([Rechnungen](invoices.md)) |
| Eine Zahlung der falschen Rechnung zugeordnet | der richtigen zuordnen: Kasmin bucht die Umbuchung am Tag der Änderung | *Finanzen → Zahlungen* ([Rechnungen](invoices.md)) |
| Eine Rückzahlung eines Vorschusses irrtümlich erfasst (es kam kein Geld zurück) | **Rückzahlung stornieren** | *Buchhaltung → Auslagen & Vorschüsse → Vorschüsse → … → Rückzahlung stornieren* (unten) |
| Ein Vorschuss irrtümlich ausgegeben (falsche Person oder falscher Betrag, z. B. *zu viel überwiesen* für die falsche Person gebucht) | **Vorschuss stornieren** – nur solange er keine Belege, Rückzahlungen oder Ausbuchung hat | *Buchhaltung → Auslagen & Vorschüsse → Vorschüsse → … → Vorschuss stornieren* (unten) |
| Eine Ausbuchung eines Vorschusses, und der Beleg taucht doch auf | **Ausbuchung stornieren**, dann den Beleg eintragen und neu abrechnen | *Buchhaltung → Auslagen & Vorschüsse → Vorschüsse → … → Ausbuchung stornieren* (unten) |
| Eine Auslage irrtümlich freigegeben (falsches Konto, falsche Kostenstelle oder doppelt), noch nicht ausbezahlt | **Freigabe stornieren** – der Aufwand wird heute zurückgebucht, die Auslage ist wieder eingereicht (Paket 08) | *Buchhaltung → Auslagen & Vorschüsse → Auslagen → … → Freigabe stornieren* ([Auslagen](expenses.md#eine-freigabe-stornieren)) |
| Eine Zahlung einer Eingangsrechnung, die nicht stattgefunden hat | *Zahlung stornieren* (nicht mehr, sobald der Kontoauszug sie bestätigt) | *Buchhaltung → Buchungen → Eingangsrechnungen* ([Eingangsrechnungen](supplier-invoices.md)) |
| Eine Auszahlung einer Auslage, die die Bank nicht ausgeführt hat (SEPA-Datei nie hochgeladen, Überweisung abgelehnt) | **Rückläufer: Auszahlung kam zurück** – die Auszahlung wird zurückgebucht, die Auslage ist wieder offen und wird neu ausbezahlt (0.41) | *Buchhaltung → Auslagen & Vorschüsse → Auslagen → … → Rückläufer* ([Auslagen](expenses.md#eine-auszahlung-kam-zurück-rückläufer)) |
| Eine **Barauszahlung** einer Auslage irrtümlich erfasst (kein Geld übergeben) | **Barauszahlung stornieren** – die Auszahlung wird heute zurückgebucht, die Auslage ist wieder offen (Paket 08; mit Vier-Augen-Prinzip eine zweite Person). Nicht der *Rückläufer*: Bargeld kommt nicht von der Bank zurück | *Buchhaltung → Auslagen & Vorschüsse → Auslagen → … → Barauszahlung stornieren* ([Auslagen](expenses.md#eine-barauszahlung-irrtümlich-erfasst)) |
| Ein Ausgang des Kontoauszugs, der keine Zahlung dieses Kontos ist (der falsche Auszug importiert) | *Ignorieren* mit Grund – er wird wieder von *Ungeklärte Zahlungen* gebucht; *Zurücksetzen* macht es rückgängig | *Buchhaltung → Bank → Zahlungsausgänge* ([Bankabgleich](bank-reconciliation.md)) |
| Ein Eingang aus dem falschen Auszug | *Ignorieren* – von *Ungeklärte Zahlungen* zurückgebucht und entfernt (auch REST/MCP); ein neuer Import des Auszugs bringt ihn zurück | *Finanzen → Zahlungen* ([Rechnungen](invoices.md)) |
| Eine Zeile des Kontoauszugs der falschen Buchung zugeordnet | *Zurücksetzen* – die Zeile ist wieder offen, ihre Buchungen bleiben | *Buchhaltung → Bank → Zahlungsausgänge* ([Bankabgleich](bank-reconciliation.md)) |
| Eine Anlage irrtümlich ausgeschieden | *Ausscheiden rückgängig machen* | *Buchhaltung → Buchungen → Anlagen* ([Anlagen](fixed-assets.md)) |

**Warum eine Gegenbuchung und nicht Löschen:** Eine abgeschlossene Periode, ein gedruckter Bericht oder ein Export, den die
Steuerberatung hat, dürfen sich nachher nicht ändern. Die Gegenbuchung trägt das Datum von **heute** (in einer offenen Periode),
wenn das Original in einer abgeschlossenen Periode liegt; der Bericht der abgeschlossenen Periode bleibt, wie er war, die Korrektur
steht in der laufenden.

### Rückzahlung oder Ausbuchung eines Vorschusses stornieren

*Buchhaltung → Auslagen & Vorschüsse → Vorschüsse*, in der Zeile des Vorschusses (Menü ⋮):

- **Rückzahlung stornieren** – die Rückzahlung wählen (Datum, Betrag, Belegnummer). Kasmin bucht sie heute in die Gegenrichtung:
  *Vorschüsse* der Person an *Kassa* (oder *Bank*). Der Vorschuss ist wieder um den Betrag offen, auch wenn er schon abgerechnet
  war; die Belegnummer lässt sich für die echte Rückzahlung wieder verwenden. Mit eingeschaltetem Vier-Augen-Prinzip storniert eine
  zweite Person: nicht die Person mit dem Vorschuss und nicht die, die die Rückzahlung erfasst hat. Waren die Belege mehr als der
  Vorschuss und hat die Person die **Rest-Auslage** noch offen (freigegeben, nicht ausgezahlt), sagt das der Dialog mit dem Betrag
  und verlangt das Häkchen *Ja, die Rückzahlung trotzdem stornieren*: Die Auslage bleibt und würde ausgezahlt, obwohl die Person die
  Rückzahlung wieder schuldet – lehnen Sie sie zuerst ab, wenn sie nicht mehr geschuldet ist.
- **Vorschuss stornieren** – für einen irrtümlich ausgegebenen Vorschuss, solange er keine Belege, Rückzahlungen oder Ausbuchung hat.
  Die Ausgabe wird heute in die Gegenrichtung gebucht (*Kassa* oder *Bank* / *Vorschüsse* der Person); eine Zeile des Kontoauszugs,
  die sie bestätigt hat (z. B. von *zu viel überwiesen*), ist wieder offen und lässt sich für die richtige Person neu buchen. Der
  Vorschuss ist geschlossen (*storniert am*) und nimmt keine Belege mehr an. Dieselben Rechte wie beim Ausgeben eines Vorschusses.
- **Ausbuchung stornieren** – die Ausbuchung der Abrechnung (ein Aufwand) wird heute in die Gegenrichtung gebucht; der Vorschuss ist
  wieder um den Betrag offen und kann neu abgerechnet werden, z. B. mit dem aufgetauchten Beleg. Mit eingeschaltetem
  [Vier-Augen-Prinzip](expenses.md#freigabe-durch-eine-zweite-person-vier-augen-prinzip) wie beim Ausbuchen selbst: nicht durch die
  Person, die den Vorschuss hat, und nicht durch die, die ihn ausgegeben hat. Wurde ein Vorschuss nach einer stornierten Rückzahlung
  ein zweites Mal ausgebucht, zählen beide Ausbuchungen zusammen; *Ausbuchung stornieren* nimmt die letzte zurück.

Alle drei nur für die Rollen, die *Finanzen* bearbeiten dürfen, und alle stehen im Änderungsprotokoll (Kategorie *Finanzen und
Buchhaltung*).

Beispiel (erfundene Zahlen, ein Test von Kasmin): Sam bekommt am 1. Juli 300,00 bar, Belege über 227,50 sind freigegeben – 72,50
sind offen. Am 12. Juli wird für Sam eine Rückzahlung von 50,00 erfasst, es war aber das Geld von jemand anderem.

```text
12. Juli  Rückzahlung 50,00 (Beleg K-17)         Kassa 50,00 / Vorschüsse Sam 50,00     offen 22,50
15. Juli  Rückzahlung stornieren → Gegenbuchung   Vorschüsse Sam 50,00 / Kassa 50,00     offen 72,50
15. Juli  die echte Rückzahlung, Beleg K-17      Kassa 50,00 / Vorschüsse Sam 50,00     offen 22,50
```

Mit Ausbuchung: am 20. Juli abgerechnet mit 50,00 zurück und 22,50 ausgebucht (*Beleg verloren*) – das Ergebnis des Sommerlagers
ist −250,00 (227,50 + 22,50). Am 25. Juli taucht der Beleg auf: *Ausbuchung stornieren* bucht *Vorschüsse Sam 22,50 / Sonstige
Ausgaben 22,50*, das Ergebnis ist wieder −227,50 und der Vorschuss mit 22,50 offen; der Beleg über 22,50 wird eingetragen und
freigegeben, und der Vorschuss wird ohne Rest abgerechnet.

Über REST und MCP: `POST /advances/{id}/returns/{entry}/cancel` (`cancel_advance_return`; mit offener Rest-Auslage nur mit
`confirm: true`, sonst `422` mit ihrem Betrag), `POST /advances/{id}/cancel` (`cancel_advance`) und
`POST /advances/{id}/write-off/cancel` (`cancel_advance_write_off`), siehe [API](api.md).

## 2. Geld ist wirklich falsch geflossen: Die Buchung bleibt, der Unterschied ist offen

Zeigt der Kontoauszug den Fehler, ist das Geld wirklich abgeflossen (oder eingegangen). Die Buchung dessen, was geschehen ist,
**stimmt** und bleibt; falsch ist, dass jemand Geld hat, das ihm nicht gehört. Das ist ein offener Posten, bis es zurück ist
oder abgerechnet wurde.

| Was geschehen ist | In Kasmin |
|---|---|
| **Zu viel an eine Person überwiesen** (Auslage über 50,00, überwiesen 80,00) | die Zeile des Kontoauszugs: *Buchen → zu viel an eine Person überwiesen*: die Auszahlung und der Unterschied von 30,00 als **Vorschuss** an die Person |
| Eine Person hat auf eine Rechnung zu viel oder doppelt gezahlt | das Geld wird ein **Guthaben** der Person: für die nächste Rechnung verwendet oder als Rückzahlung zurücküberwiesen ([Rechnungen](invoices.md)) |
| **Eine Auszahlung einer Auslage kam zurück** (falsche IBAN: −61,70 und ein paar Tage später +61,70 auf dem Auszug) | die Auszahlung hat stattgefunden und bleibt von ihrer Zeile bestätigt; **Rückläufer** mit dem Eingang über +61,70 bucht die Auszahlung an dem Tag zurück, an dem das Geld zurückkam, und nimmt den Eingang von *Ungeklärte Zahlungen*; die Auslage ist wieder offen und wird neu ausbezahlt ([Auslagen](expenses.md#eine-auszahlung-kam-zurück-rückläufer)) |
| **Doppelt an eine Lieferantin oder einen Lieferanten gezahlt** | die zweite Zeile des Kontoauszugs: *Buchen → auf ein Konto*, **Sonstige Forderungen** – und die Rückzahlung auf dasselbe Konto, wenn sie kommt ([unten](#doppelt-an-lieferantinnen-gezahlt-sonstige-forderungen)); oder eine Gutschrift für die nächste Rechnung |

### Zu viel an eine Person überwiesen: der Unterschied als Vorschuss

*Buchhaltung → Bank → Zahlungsausgänge*, die Zeile des Kontoauszugs, die nicht passt (80,00 für eine Auszahlung von 50,00): **Buchen →
zu viel an eine Person überwiesen (der Unterschied als Vorschuss)**:

1. *Buchungen, die dazugehören*: die Auszahlung über 50,00 (angeboten werden die Buchungen um den Tag der Zeile; auch keine ist
   möglich, dann ist die ganze Zeile der Vorschuss).
2. *Person*: wer das Geld bekommen hat.
3. *Text*: was es war, z. B. *Tippfehler im Online-Banking* – der Zweck des Vorschusses.

Kasmin gibt der Person am Tag der Zeile einen Vorschuss über den Unterschied aus dem Bankkonto der Zeile (*Vorschüsse* der Person /
*Bank* 30,00) und ordnet die Zeile der Auszahlung und dem Vorschuss gemeinsam zu – Bankkonto und Kontoauszug stimmen überein. Der
Vorschuss ist danach ein gewöhnlicher [Vorschuss](expenses.md#8-vorschüsse): Die Person **zahlt ihn zurück** (*Rückzahlung erfassen*, z. B.
per Überweisung) oder bringt **Belege**, die damit abgerechnet werden (*Abrechnen*), oder beides; ein Rest, der nicht zurückkommt,
wird mit Grund ausgebucht.

```text
10. Juli  Auszahlung der Auslage      Offene Auslagen Kim 50,00 / Bank 50,00
11. Juli  Kontoauszug: 80,00 hinaus ── passt nicht zu 50,00
          Buchen → zu viel überwiesen Vorschüsse Kim 30,00 / Bank 30,00   (Zeile = Auszahlung 50,00 + Vorschuss 30,00)
20. Juli  Kim zahlt 20,00 zurück      Bank 20,00 / Vorschüsse Kim 20,00   offen 10,00
21. Juli  Beleg Klebstoff 10,00 gegen den Vorschuss                       offen 0,00 → abgerechnet
```

Über REST und MCP: `POST /accounting/outgoing-payments/{id}/book` mit `kind` `overpaid`, `person`, `bookings` und `text`
(`book_outgoing_payment`).

Für die **falsche Person** oder mit den falschen Buchungen gebucht: *Vorschuss stornieren* (oben) – die Zeile ist wieder offen – und neu
buchen.

### Doppelt an Lieferant:innen gezahlt: Sonstige Forderungen

Der Kontenplan hat das Systemkonto **Sonstige Forderungen** (ein Vermögenskonto, Paket 08) für Geld, das andere zurückzahlen müssen und
das keine Rechnung von Kasmin ist – doppelt an eine Lieferantin gezahlt, eine Kaution für einen Saal, die zurückkommt, eine fällige
Versicherungsleistung. Bestehende Installationen haben es mit dem Update bekommen; ein eigenes Konto namens *Sonstige Forderungen* (oder
*Other receivables*) der Art Vermögen wurde zu diesem Systemkonto statt eines zweiten. Sein Name lässt sich ändern; löschen lässt es sich
nicht.

Beispiel: Die Rechnung des Hüttenwirts über 480,00 wird am 3. März per SEPA-Datei bezahlt und – irrtümlich – am 4. März noch einmal im
Online-Banking. Der Hüttenwirt zahlt das Geld am 20. März zurück.

1. *Buchhaltung → Bank → Zahlungsausgänge*, die Zeile vom 4. März (−480,00, nicht zugeordnet): **Buchen → auf ein Konto**, Konto *Sonstige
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
  Nummer (*Storniert: Rückgabe des Vorschusses von Sam Stone (Buchung 41)*).
- **Abgeschlossene Perioden** ändern sich nie: Eine Korrektur kommt in eine offene Periode. Muss sie in die abgeschlossene (z. B. vor
  der Rechnungsprüfung), eröffnen Sie die Periode mit Grund wieder ([Buchhaltung](accounting.md#abschluss)).
- **Eine freigegebene Auslage** lässt sich nicht zurücknehmen: Die Freigabe ist als Aufwand gebucht. Ein falscher Betrag, der noch
  nicht ausbezahlt ist, braucht eine Buchung des Unterschieds von Hand; einer, der ausbezahlt ist, ist der Fall *zu viel überwiesen*
  oben.
- **Eine Auszahlung, die der Kontoauszug bestätigt**, lässt sich nicht stornieren: Das Geld ist weg. Dann gelten die Wege aus
  Abschnitt 2 – für eine Auszahlung einer Auslage, die von der Bank zurückkam, der *Rückläufer* mit dem Eingang.
- Wenn unklar ist, welcher Weg passt, fragen Sie Ihre Steuerberatung – und schreiben Sie den Grund in den Text der Buchung: Die
  Rechnungsprüfung liest ihn.
