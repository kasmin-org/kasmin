# Auslagen

## Wofür ist das?

Jemand aus dem Team zahlt für den Verein – Bastelmaterial, Zugtickets, den Einkauf fürs Ferienlager – und bekommt das Geld
zurück. Kasmin nimmt den Beleg (ein Foto oder ein PDF) entgegen, die Kassa gibt ihn frei, Kasmin zahlt per Überweisung oder bar
aus und bucht jeden Schritt. Wer auf die Erstattung verzichtet, spendet.

Im Portal reicht jede Person ihre Auslagen ein, die eine Rolle hat oder schon Auslagen eingereicht hat – solange *Auslagen verwenden* eingeschaltet ist. Sie sieht nur ihre eigenen ([Portal: Auslagen](../portal/expenses.md)).
Die Verwaltung arbeitet unter *Finanzen → Auslagen*: *Administration*, *Vorstand* und *Finanzen*; die *Rechnungsprüfung* sieht nur.

**Zuerst einschalten:** *Finanzen → Einstellungen → Buchhaltung*, der Schalter **Auslagen verwenden**. Dazu muss die Buchhaltung mit
einer ersten Periode laufen ([Buchhaltung](../accounting/do-i-need-it.md)).

## Wann nehme ich es, wann etwas anderes?

- **Eine Person hat etwas ausgelegt und will das Geld zurück:** eine Auslage.
- **Eine Firma schickt dem Verein eine Rechnung:** eine Eingangsrechnung ([Organisationen und Eingangsrechnungen](organisations.md)).
- **Das Team braucht vor dem Lager Geld für den Einkauf:** eine eigene Kassa (unten).
- **Kilometergeld oder ein fester Satz:** eine gewöhnliche Auslage. Schreiben Sie ins Feld *Wofür?*, wie der Betrag zustande kommt.

## Beispiel

Beim Ferienlager Waldwiese kauft Kim Example Bastelmaterial für 61,70 €. Robin Example zahlt 18,30 € Porto und verzichtet auf die
Erstattung. Die Küche bekommt 300,00 € in eine eigene Kassa.

| Schritt | Soll | Haben | Betrag |
|---|---|---|---|
| Kims Auslage freigegeben | Material (Ferienlager) | Offene Auslagen (Kim) | 61,70 |
| Per SEPA-Datei ausbezahlt | Offene Auslagen (Kim) | Bank | 61,70 |
| Robins Auslage freigegeben | Porto (Ferienlager) | Offene Auslagen (Robin) | 18,30 |
| Robin verzichtet | Offene Auslagen (Robin) | Spenden (Ferienlager) | 18,30 |
| Geld für die Küche | Kassa Küche | Kasse | 300,00 |

Danach stehen *Offene Auslagen* wieder auf 0,00.

## So geht’s

### Eine Auslage im Portal einreichen

1. Im Portal **Auslagen** öffnen.
2. **Datum des Belegs**, **Betrag** und **Wofür?** ausfüllen; wenn es zu einer Veranstaltung gehört, die **Veranstaltung** wählen.
3. **Beleg** hochladen (Foto oder PDF, bis 10 MB). Gibt es keinen, etwa bei Kilometergeld, kreuzen Sie *Dafür gibt es keinen Beleg* an.
4. Wer nichts zurückhaben will: *Ich verzichte auf die Erstattung – der Betrag ist eine Spende.*
5. **Auslage einreichen**. Die **IBAN für Erstattungen** trägt die Person einmal ein.

### Eine Auslage zentral eintragen

*Finanzen → Auslagen → Auslage eintragen* für jemanden, der das Portal nicht nutzt: **Person**, **Datum**, **Betrag**, **Zweck**,
**Aufwandskonto**, **Veranstaltung**, **Kostenstelle**, auf Wunsch Beleg und IBAN. Danach läuft alles wie im Portal; die Liste
kennzeichnet sie mit *zentral eingetragen*.

### Eine Auslage freigeben oder ablehnen

1. *Finanzen → Auslagen*: Die Liste zeigt zuerst, was offen ist; der Filter **Status** zeigt den Rest. **Beleg** öffnet das Foto.
2. **Freigeben**: Prüfen Sie **Aufwandskonto**, **Kostenstelle** und **Gebucht am**. Der Vorschlag für den Tag ist das Datum des
   Belegs, oder heute, wenn dessen Periode abgeschlossen ist. Gehört die Auslage zu einer Veranstaltung, schlägt Kasmin die
   Kostenstelle ihrer Reihe vor, sonst die Standard-Kostenstelle.
3. Oder **Ablehnen** mit einem **Grund**; er geht per Mail an die Person. Auch bei der Freigabe und der Auszahlung bekommt sie eine Mail.

Mehrere noch nicht entschiedene Auslagen ändern Sie gemeinsam: Haken Sie sie an und wählen Sie **N ändern** (Konto, Kostenstelle
oder Veranstaltung).

Eine freigegebene, noch nicht ausbezahlte Auslage nehmen Sie mit **Freigabe stornieren** zurück, etwa bei einem falschen Konto:
Kasmin bucht den Aufwand heute zurück, die Auslage ist wieder eingereicht, und die Person bekommt eine kurze Mail.

### Die Freigabe durch eine zweite Person einschalten

Mit dieser Einstellung gibt niemand eine Auslage frei, die er oder sie selbst eingetragen hat oder die die eigene ist.

1. *Finanzen → Einstellungen → Buchhaltung*, Abschnitt *Auslagen*: **Freigabe durch eine zweite Person** einschalten.
2. Das geht nur, solange mindestens zwei Personen freigeben können: *Administration*, *Vorstand*, *Finanzen* oder eine eigene
   Rolle mit *Finanzen – Bearbeiten*. Der Schalter zeigt, wer das ist.

Fällt später eine Person weg (eine Rolle läuft ab, eine Anmeldung wird gesperrt), bleibt die Einstellung an, und die Verwaltung
bekommt eine Systemmeldung. Geben Sie dann einer zweiten Person das Recht, oder schalten Sie die Einstellung aus.
Beispiel: Toni (*Finanzen*) und Ada (*Administration*) können freigeben. Tonis Auslagen gibt Ada frei, Adas gibt Toni frei.

### Auslagen auszahlen

1. *Finanzen → Auslagen*: eine freigegebene Auslage mit **Auszahlen**, oder mehrere anhaken und **Ausgewählte auszahlen**.
2. Wählen Sie **Wie**:

   | Wie | Konto und Tag | Was Kasmin tut |
   |---|---|---|
   | **SEPA-Datei erstellen** | ein Bankkonto, bis einen Monat im Voraus | bucht und lädt die Datei herunter, die Sie im Online-Banking hochladen |
   | **Bereits überwiesen (Online-Banking)** | ein Bankkonto, höchstens heute | bucht, ohne Datei |
   | **Bar ausbezahlt** | ein Kassakonto, höchstens heute | bucht aus der Kassa |

3. Wählen Sie **Ausbezahlt von** und **Ausbezahlt am**.

Die SEPA-Datei enthält eine Überweisung je Person mit der Summe ihrer Auslagen. Jede Person braucht eine IBAN für Erstattungen;
Kasmin nennt, wem sie fehlt. Statt der Datei kann **Zahlungscode** einen QR-Code zeigen, den Sie mit der Banking-App scannen;
danach wählen Sie **Auszahlen**. Eine Auszahlung gilt als bezahlt, sobald sie ausgelöst ist; der Kontoauszug bestätigt sie später
([Zahlungen und Bankabgleich](payments.md)).

Die IBAN wird bei der Auszahlung in die Auslage kopiert. Diese Kopie löscht Kasmin, sobald der Auszug die Auszahlung bestätigt,
spätestens nach der Frist, die Sie unter *Finanzen → Einstellungen → Buchhaltung*, Abschnitt *Aufbewahrung von Belegen und
IBAN-Kopien*, festlegen (60 Tage sind voreingestellt). Dort legen Sie auch fest, wie lange Belegdateien bleiben.

### Auf die Erstattung verzichten

Wählen Sie bei einer freigegebenen Auslage **Verzicht (Spende)**. Kasmin bucht den Betrag als Spende in dieselbe Kostenstelle wie
den Aufwand. Die Person kann im Portal auch selbst **Auf Erstattung verzichten (Spende)**.

### Eine Auszahlung zurücknehmen

- **Die Bank hat sie zurückgeschickt** (falsche IBAN, Konto aufgelöst): In der Zeile **Rückläufer: Auszahlung kam zurück**, mit
  einem Grund und, wenn der Auszug das Geld zeigt, dem Eingang unter **Zurückgekommenes Geld (Eingang)**. Die Auslage ist wieder
  freigegeben, die Person bekommt eine Mail; korrigieren Sie vorher die IBAN. Bei einer Überweisung für mehrere Auslagen einer
  Person kommen alle gemeinsam zurück.
- **Bargeld wurde nie übergeben:** **Barauszahlung stornieren**. Mit der Freigabe durch eine zweite Person macht das eine andere
  Person als die, für die die Auslage ist, und als die, die die Auszahlung erfasst hat.

Ist eine Auslage doppelt ausbezahlt worden, steht der Weg unter [Fehler korrigieren](correcting-mistakes.md).

### Geld im Voraus in eine eigene Kassa geben

1. *Finanzen → Kontenplan → Konto anlegen*: z. B. *Kassa Küche* mit **Geldkonto** *Kasse*.
2. *Finanzen → Buchungen → Buchung erfassen → Einnahme oder Ausgabe*, **Zwischen eigenen Geldkonten**: von der Bank in die
   *Kassa Küche*.
3. Buchen Sie jeden Beleg aus dieser Kassa, mit Foto und der Kostenstelle des Lagers.
4. Buchen Sie den Rest zurück auf die Bank. Fehlt etwas, buchen Sie die Differenz mit Grund auf *Sonstige Ausgaben*.

Beispiel mit 300,00 €: Lebensmittel 184,50, Bustickets 43,00; zurück kommen 72,50. Am Jahresende zählt Geld in der Kassa als
Geld des Vereins; Ausgaben sind nur die Belege.

## Typische Fehler

- **Kasmin lehnt die Freigabe ab.** Mit der Freigabe durch eine zweite Person gibt niemand eine Auslage frei, die er oder sie
  selbst eingetragen hat oder die die eigene ist.
- **Die Auszahlung wird abgelehnt.** Dem Tag fehlt eine offene Periode, oder der Person fehlt die IBAN.
- **Der Schalter *Freigabe durch eine zweite Person* lässt sich nicht einschalten.** Es können noch keine zwei Personen freigeben.
- **Die Person bekommt keine Mail.** Sie hat keine E-Mail-Adresse.
- **Der Auszug zeigt die Auszahlung nicht.** Siehe [Zahlungen und Bankabgleich](payments.md): *Nicht auf dem Auszug*.

## Verwandte Themen

- [Zahlungen und Bankabgleich](payments.md)
- [Fehler korrigieren](correcting-mistakes.md)
- [Portal: Auslagen](../portal/expenses.md)
- [Buchen](../accounting/bookings.md)
- [Kontenplan, Kostenstellen und Fonds](../accounting/chart-of-accounts.md)
