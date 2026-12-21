# Zahlungen und Bankabgleich

<a id="payments"></a>

## Wofür ist das?

Hier landet das Geld, das auf dem Konto des Vereins eingeht, und hier prüft Kasmin, was vom Konto gegangen ist. Sie laden den
Kontoauszug Ihrer Bank hoch. Kasmin ordnet **Eingänge** den Rechnungen zu und bringt **Ausgänge** mit den Auszahlungen
zusammen, die es schon gebucht hat – dort bestätigt der Auszug nur, dass das Geld wirklich weg ist.

Damit arbeiten dürfen *Administration*, *Vorstand* und *Finanzen*; die *Rechnungsprüfung* sieht alles und ändert nichts. Die
Ausgänge brauchen die [Buchhaltung](../accounting/do-i-need-it.md) mit einer ersten Periode.

## Wann nehme ich es, wann etwas anderes?

- **Eine einzelne Zahlung, bar oder per Überweisung:** **Zahlung erfassen** bei der Rechnung.
- **Viele Zahlungen:** der Bankimport.
- **Geld, das keine Rechnung bezahlt** (Spende, Förderung, Zinsen): **Auf ein anderes Konto buchen**.
- **Jemand hat zu viel bezahlt:** ein Guthaben, das Sie verwenden oder zurückzahlen.
- **Eine Lieferantin oder eine Auslage bezahlen:** [Organisationen und Eingangsrechnungen](organisations.md) und [Auslagen](expenses.md).
  Der Kontoauszug bestätigt sie danach hier.

## Beispiel

Das Ferienlager Waldwiese importiert den Auszug vom 1. bis 14. Juli 2027:

| Tag | Betrag | Verwendungszweck | Was Kasmin tut |
|---|---|---|---|
| 3. Juli | +455,00 | 2027-12 Berger | ordnet der Rechnung 2027-12 zu (Rechnungsnummer im Text) |
| 6. Juli | +120,00 | Danke von der Pfarre | lässt die Zahlung nicht zugeordnet; Sie buchen sie auf *Spenden* |
| 2. Juli | −61,70 | Erstattung Auslagen, Kim Example | bestätigt die Auszahlung vom 1. Juli, bucht nichts neu |
| 5. Juli | −12,40 | Kontoführung Juni | findet keine Buchung; Sie buchen sie auf *Bankspesen* |

## So geht’s

### Eine Zahlung bei einer Rechnung erfassen

1. *Finanzen → Rechnungen*, die offene Rechnung öffnen, **Zahlung erfassen**.
2. **Betrag** (Teilzahlungen sind möglich), **Bezahlt am**, **Zahlungsart** (*Überweisung*, *Bar*, *Sonstiges*).

Ist die Rechnung vollständig bezahlt, bekommt die zahlende Person eine Zahlungsbestätigung.

### Einen Kontoauszug importieren

1. *Finanzen → Zahlungen → Eingänge* (oder *Ausgänge*), **Bankimport**. Es ist derselbe Import.
2. Wählen Sie die CSV- oder Excel-Datei (XLSX) Ihrer Bank. Bei mehr als einem Bankkonto wählen Sie das **Bankkonto**.
3. Geben Sie unter *Spalten* die Nummer der Spalte für **Datum**, **Betrag**, **Verwendungszweck** und, wenn vorhanden, **Name** und
   **IBAN** an, dazu **Kopfzeilen überspringen**, **Trennzeichen** und **Datumsformat**. Kasmin merkt sich die Angaben.
4. **Datei einlesen**. Zeilen mit positivem Betrag sind Eingänge, negative sind Ausgänge.

Kasmin erkennt Zeilen, die es schon hat, und überspringt sie; überlappende Exporte schaden nicht. Die Datei wird danach gelöscht.
Ein Betrag wie `0.125` ist nicht eindeutig (Tausender oder dritte Nachkommastelle?): Kasmin importiert die Zeile nicht und nennt
ihre Anzahl; erfassen Sie sie von Hand.

Ein langer Auszug passt nicht immer in das Zeitlimit des Servers. Dann sagt Kasmin, wie viele Zeilen fehlen, und die Glocke
merkt es sich: Laden Sie **dieselbe Datei noch einmal** hoch, der Import macht dort weiter.

### Eingänge zuordnen

*Finanzen → Zahlungen → Eingänge*. Kasmin sortiert jede Zahlung selbst:

- **Automatisch zugeordnet:** Der Verwendungszweck nennt die Zahlungsreferenz (RF…) oder die Rechnungsnummer, und der Betrag ist
  nicht höher als der offene. Nennt eine Überweisung mehrere Rechnungen und passt die Summe, ordnet Kasmin alle zu.
- **Vorschlag:** Der Verwendungszweck nennt eine Rechnung, aber der Betrag ist **höher** als der offene. Oder: Der Betrag ist
  genau der einer offenen Rechnung, und der Name auf dem Auszug enthält den **Nachnamen** (das letzte Wort des Namens auf der
  Rechnung) – aber nur, wenn genau **eine** offene Rechnung so passt. Bestätigen Sie
  mit **Vorschlag bestätigen**, oder haken Sie mehrere an und wählen Sie **Vorschläge bestätigen**.
- **Nicht zugeordnet:** Sie wählen in der Zeile:
  - **Zuordnen** zu einer Rechnung;
  - **Aufteilen** auf mehrere Rechnungen (der Rest bleibt nicht zugeordnet);
  - **Auf ein anderes Konto buchen** (mit Buchhaltung) für Geld, das keine Rechnung bezahlt;
  - **Rückzahlung vorschlagen**, wenn jemand doppelt oder irrtümlich gezahlt hat;
  - **Ignorieren** für eine Zeile, die gar keine Zahlung dieses Kontos ist (etwa aus dem Auszug eines anderen Kontos).

Zahlt jemand mehr, als offen ist, wird der Rest ein Guthaben der zahlenden Person.

### Ungeklärte Zahlungen klären

Sobald die Buchhaltung läuft, bucht Kasmin jede Zahlung am Tag, an dem das Geld kam, auch wenn noch niemand weiß, wofür es ist.
Bis zur Zuordnung steht es auf dem Systemkonto **Ungeklärte Zahlungen**. So zeigt die Bank in Kasmin immer den Stand des
Kontoauszugs, und das Konto zeigt, wie viel noch offen ist. Der Kasten *Bank- und Kassakonten* auf der Seite *Zahlungen*
nennt den offenen Betrag und die Anzahl.

- **Zuordnen** oder **Vorschlag bestätigen** nimmt das Geld von *Ungeklärte Zahlungen* auf die Forderung der zahlenden Person, am
  Tag der Zuordnung.
- **Auf ein anderes Konto buchen** nimmt es auf das gewählte Konto: ein Ertrags- oder Aufwandskonto (mit Kostenstelle), eine
  Verbindlichkeit oder ein anderes eigenes Bank- oder Kassakonto. Das **Datum** darf nicht vor dem Zahlungstag liegen.
  Später lässt sich die Zahlung noch einer Rechnung zuordnen; Kasmin bucht sie dann von diesem Konto zurück.
- **Ignorieren** nimmt die Zahlung weg und bucht sie aus der Bank zurück.

Ordnen Sie alles zu, bevor Sie eine Periode abschließen, damit das Jahr mit den richtigen Forderungen und Erträgen endet.

### Ein Guthaben zurückzahlen

<a id="refunds"></a>

Wer zu viel zahlt, hat ein **Guthaben**. Sie verwenden es mit **Für eine Rechnung verwenden** oder zahlen es zurück:
*Finanzen → Rechnungen → Rückzahlungen*, die vorgeschlagene Rückzahlung öffnen. Überweisen Sie bei der Bank und wählen Sie dann
**Zurückgezahlt**, oder lassen Sie das Geld mit **Als Guthaben behalten** stehen. Kasmin überweist nie selbst Geld.

### Ausgänge abgleichen

<a id="outgoing"></a>

Eine Auszahlung gilt als bezahlt, sobald sie in Kasmin ausgelöst ist: Die SEPA-Datei ist heruntergeladen, der Zahlungscode
gescannt oder das Bargeld übergeben. Kasmin bucht sie sofort; so zahlt niemand dieselbe Auslage zweimal. Der Auszug kommt Tage später.
Dann ordnet Kasmin die Ausgangszeile der Buchung zu und **bestätigt** sie. Gebucht wird dabei nichts.

1. *Finanzen → Zahlungen → Ausgänge*, **Bankimport**. Die Liste zeigt zuerst die offenen Zeilen (Filter **Status**:
   *nicht zugeordnet*, *Vorschlag*, *zugeordnet*, *ignoriert*).
2. Kasmin sucht Buchungen vom selben Bankkonto, die 60 Tage vor bis 7 Tage nach der Zeile liegen. Es ordnet selbst zu, wenn der
   Verwendungszweck die Kennung einer Kasmin-Überweisung nennt (`KASMIN-…`), wenn IBAN und Betrag passen, wenn Nummern von
   Eingangsrechnungen im Text stehen oder wenn der Betrag die Summe einer SEPA-Datei ist, die nur ein Treffer sein kann. Passt nur
   der Betrag, schlägt Kasmin eine Buchung vor.
3. Entscheiden Sie in der Zeile: **Vorschlag bestätigen** (oder mehrere anhaken und **Vorschläge bestätigen**), **Buchungen
   zuordnen** (eine oder mehrere Buchungen von Hand), **Ignorieren** mit einem Grund oder **Zurücksetzen**, wenn die Zuordnung
   falsch war. **Neu zuordnen** oben wendet die Regeln noch einmal an.
4. Zeilen ohne Buchung – Bankspesen, eine Lastschrift, eine nur im Online-Banking getippte Überweisung – buchen Sie mit **Buchen**:
   *Was ist es?* bietet *eine Buchung auf ein Konto*, *die Zahlung einer Eingangsrechnung*, *die Auszahlung von Auslagen*, *eine
   Rückzahlung* und *mehr überwiesen als gebucht*. Gebucht wird mit dem Tag der Zeile.

Bis eine Ausgangszeile zugeordnet oder gebucht ist, steht sie auf *Ungeklärte Zahlungen*, damit die Bank in Kasmin zum Auszug passt.

### Prüfen, was nicht auf dem Auszug steht

**Nicht auf dem Auszug** (oben) zeigt Auszahlungen und Buchungen, die Geld von einem Bankkonto genommen haben, ohne dass eine
Zeile sie bestätigt. Meist ist die Überweisung noch unterwegs. Stand sie zu lange dort, ist vielleicht die SEPA-Datei nie
hochgeladen worden: Laden Sie sie hoch, oder machen Sie die Zahlung rückgängig ([Fehler korrigieren](correcting-mistakes.md)).
Die Liste ist nur für Bankkonten; eine Kassa hat keinen Auszug.

## Typische Fehler

- **Eine Zeile bleibt nicht zugeordnet.** Der Verwendungszweck nennt weder Referenz noch Rechnungsnummer. Ordnen Sie von Hand zu.
- **Zeilen eines anderen Kontos wurden importiert.** Wählen Sie beim Import das richtige **Bankkonto**; falsche Zeilen *ignorieren*
  Sie.
- **Dieselbe Datei wird nicht angenommen.** Mit anderen Spalten nimmt Kasmin eine schon importierte Datei nicht noch einmal an,
  sonst kämen die Zahlungen doppelt.
- **Nach dem Import fehlen Zeilen.** Die Meldung nennt, wie viele: Importieren Sie dieselbe Datei noch einmal.
- **Das Jahr ist zu, aber Zahlungen sind ungeklärt.** Ordnen Sie sie vor dem Abschluss zu.
- **Zwei Überweisungen für eine Zahlung.** Eine Buchung bestätigt nur eine Zeile: Erfassen Sie bei einer Eingangsrechnung zwei
  Teilzahlungen.

## Verwandte Themen

- [Rechnungen](invoices.md)
- [Auslagen](expenses.md)
- [Organisationen und Eingangsrechnungen](organisations.md)
- [Fehler korrigieren](correcting-mistakes.md)
- [Buchen](../accounting/bookings.md)
