# Fehler korrigieren

## Wofür ist das?

Kasmin ändert oder löscht keine Buchung. Die Bücher müssen zeigen, was geschehen ist, auch einen Fehler und seine Korrektur. Ein
Fehler wird deshalb mit einer **zweiten Buchung** behoben: einem Storno, einer Gutschrift oder einer Buchung des Unterschieds.
Diese Seite sagt, welcher Weg zu welchem Fehler passt.

## Wann nehme ich es, wann etwas anderes?

Eine Frage entscheidet: **Ist wirklich Geld falsch geflossen?**

- **Nein, nur in Kasmin ist etwas falsch** (Tippfehler, falsche Person, doppelt erfasst): stornieren und neu erfassen.
- **Ja, der Kontoauszug zeigt es** (zu viel oder doppelt überwiesen, an die falsche Person): Die Buchung stimmt und bleibt. Der
  Unterschied ist offen, bis das Geld zurück ist.

## Beispiel

Kim Example bekommt 50,00 € für eine Auslage, tippt im Online-Banking aber 80,00 € ein. Der Auszug zeigt 80,00 €. Kasmin hat 50,00 €
gebucht, die Buchung bleibt. Die 30,00 € Unterschied buchen Sie auf *Sonstige Forderungen*, bis Kim sie zurücküberweist.

## So geht’s

### Einen Fehler nur in Kasmin korrigieren

| Fehler | Korrektur | Wo |
|---|---|---|
| Eine eingegebene Buchung hat ein falsches Konto, einen falschen Betrag oder eine falsche Kostenstelle | **Stornieren**, dann neu buchen | *Finanzen → Buchungen* ([Buchen](../accounting/bookings.md)) |
| Bei mehreren Buchungen stimmen Konto oder Kostenstelle nicht | **N ändern** in der Liste; ein **Grund** ist Pflicht und bleibt an jeder Buchung | *Finanzen → Buchungen* |
| Eine Rechnung hat den falschen Betrag oder die falsche zahlende Person | **Stornieren (Gutschrift)**, dann eine neue Rechnung | *Finanzen → Rechnungen* ([Rechnungen](invoices.md)) |
| Eine Zahlung wurde der falschen Rechnung zugeordnet | der richtigen zuordnen | *Finanzen → Zahlungen → Eingänge* ([Zahlungen](payments.md)) |
| Eine Auslage wurde irrtümlich freigegeben, noch nicht ausbezahlt | **Freigabe stornieren** | *Finanzen → Auslagen* ([Auslagen](expenses.md)) |
| Eine Barauszahlung wurde erfasst, aber nie übergeben | **Barauszahlung stornieren** | *Finanzen → Auslagen* |
| Die Bank hat eine Auszahlung nicht ausgeführt oder zurückgeschickt | **Rückläufer: Auszahlung kam zurück** | *Finanzen → Auslagen* |
| Die Zahlung einer Eingangsrechnung hat nicht stattgefunden | **Zahlung stornieren** (nicht mehr, wenn der Auszug sie bestätigt hat) | *Finanzen → Buchungen → Eingangsrechnungen* ([Eingangsrechnungen](organisations.md)) |
| Ein Eingang oder Ausgang stammt aus dem falschen Auszug | **Ignorieren** mit Grund | *Finanzen → Zahlungen* |
| Eine Zeile des Auszugs wurde der falschen Buchung zugeordnet | **Zurücksetzen**: Die Zeile ist wieder offen, die Buchungen bleiben | *Finanzen → Zahlungen → Ausgänge* |
| Eine Anlage wurde irrtümlich ausgeschieden | **Abgang rückgängig machen** | *Finanzen → Buchungen → Anlagen* ([Anlagen](../accounting/advanced.md)) |

Liegt das Original in einer abgeschlossenen Periode, bucht Kasmin die Korrektur mit dem Datum von heute in eine offene Periode.
Der abgeschlossene Bericht bleibt, wie er war. Muss die Korrektur in die abgeschlossene Periode, öffnen Sie sie mit Grund wieder
([Eröffnung und Jahresabschluss](../accounting/closing.md)).

### Mehr überwiesen als gebucht

1. *Finanzen → Zahlungen → Ausgänge*, die Zeile, die nicht passt (80,00 für eine Auszahlung von 50,00): **Buchen**.
2. Bei **Was ist es?** wählen Sie *mehr überwiesen als gebucht (der Unterschied kommt zurück)*.
3. Bei **Buchungen, die dazugehören** wählen Sie die Auszahlung über 50,00. Schreiben Sie in den **Text**, was es war.
4. Kasmin bucht die 30,00 am Tag der Zeile auf das Konto *Sonstige Forderungen* und ordnet die Zeile beiden Buchungen zu.
5. Überweist Kim zurück, wartet der Eingang auf *Ungeklärte Zahlungen*: *Finanzen → Zahlungen → Eingänge*, **Auf ein anderes
   Konto buchen**, Konto *Sonstige Forderungen*.

### Doppelt an eine Lieferantin gezahlt

Dasselbe Konto passt, wenn Sie eine Rechnung zweimal bezahlt haben. Die zweite Zeile des Auszugs (−480,00) buchen Sie unter
*Finanzen → Zahlungen → Ausgänge* mit **Buchen** und *eine Buchung auf ein Konto* auf *Sonstige Forderungen*. Zahlt die Lieferantin
zurück, buchen Sie den Eingang unter *Zahlungen* mit **Auf ein anderes Konto buchen** auf dasselbe Konto. Kommt das Geld nie zurück,
buchen Sie es mit einem Grund als *Sonstige Ausgaben* aus.

*Sonstige Forderungen* ist ein Systemkonto für Geld, das andere zurückzahlen müssen und das keine Rechnung von Kasmin ist: eine
Kaution, eine Versicherungsleistung, eine doppelte Zahlung. Es lässt sich umbenennen, aber nicht löschen.

### Ein Guthaben statt einer Doppelzahlung

Zahlt eine Person eine Rechnung zu viel oder doppelt, wird der Rest ihr **Guthaben**. Verwenden Sie es für die nächste Rechnung oder
zahlen Sie es zurück ([Zahlungen](payments.md)).

## Typische Fehler

- **Die Zahlung an eine Lieferant:in lässt sich nicht stornieren.** Der Auszug hat sie bestätigt, das Geld ist weg. Setzen Sie die
  Zeile zuerst zurück, wenn die Zahlung wirklich nicht stattgefunden hat.
- **Die Korrektur steht in der falschen Periode.** Sie gilt ab heute; wollen Sie sie früher, öffnen Sie die Periode wieder.
- **Sie suchen einen Knopf zum Löschen.** Es gibt keinen: Wählen Sie **Stornieren**.
- **Unklar, welcher Weg passt.** Fragen Sie Ihre Steuerberatung und schreiben Sie den Grund in den Text der Buchung; die
  Rechnungsprüfung liest ihn.

## Verwandte Themen

- [Rechnungen](invoices.md)
- [Zahlungen und Bankabgleich](payments.md)
- [Auslagen](expenses.md)
- [Organisationen und Eingangsrechnungen](organisations.md)
- [Buchen](../accounting/bookings.md)
