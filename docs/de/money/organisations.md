# Organisationen und Eingangsrechnungen

## Wofür ist das?

Nicht jeder, der dem Verein etwas zahlt oder ihm eine Rechnung schickt, ist eine Person: Eine Firma bucht einen Auftritt, die
Gemeinde zahlt das Kinderprogramm, die Unterkunft und das Busunternehmen schicken Rechnungen. Kasmin führt sie alle in einem
**Adressbuch** der Organisationen. Eine Organisation kann **Kund:in** sein (sie bekommt Rechnungen vom Verein), **Lieferant:in**
(sie schickt dem Verein Rechnungen) oder beides.

Die **Eingangsrechnungen** sind die Rechnungen, die der Verein bekommt. Kasmin hebt Beleg und Fälligkeit auf, bucht den Aufwand
sofort und bezahlt – ganz, in Teilen oder mehrere auf einmal mit einer SEPA-Datei fürs Online-Banking.

Damit arbeiten dürfen *Administration*, *Vorstand* und *Finanzen*; die *Rechnungsprüfung* sieht nur. Das Adressbuch gibt es auch
ohne Buchhaltung, die Eingangsrechnungen brauchen sie mit einer ersten Periode ([Buchhaltung](../accounting/do-i-need-it.md)).

## Wann nehme ich es, wann etwas anderes?

- **Jemand aus dem Team hat selbst gezahlt:** eine [Auslage](expenses.md), das Geld bekommt die Person.
- **Der Verein schreibt einer Firma oder Gemeinde eine Rechnung:** eine Einzelrechnung an die Organisation.
- **Eine Familie zahlt für eine Veranstaltung:** [Rechnungen](invoices.md), nicht das Adressbuch. Rechnungsläufe gehen immer an
  Personen; zahlt eine Organisation für mehrere Teilnehmende, bekommt sie eine Einzelrechnung.
- Organisationen sind keine Personen: Sie haben kein Portal und bekommen keine Aussendungen.

## Beispiel

Der Musikverein Musterdorf mietet den Saal der *Gemeinde Hügeldorf* (Lieferantin) und spielt beim Stadtfest für sie (Kundin): ein
Eintrag im Adressbuch. Am 10. März schreibt der Verein ihr die Rechnung *Auftritt beim Stadtfest* über 1.200,00 €. Die Gemeinde
überweist am 20. März 1.250,00 €; 1.200,00 € bezahlen die Rechnung, 50,00 € werden ein Guthaben, das der Verein am 25. März zurückzahlt.

Der Verein bekommt außerdem vom *Gasthof Zur Linde* die Rechnung 118/2027 vom 3. März über 2.400,00 €, fällig am 2. April. Er zahlt am
10. März 1.000,00 € und am 28. März die restlichen 1.400,00 €.

## So geht’s

### Eine Organisation anlegen

*Finanzen → Rechnungen → Lieferant:innen & Organisationen → Neue Organisation* (oder mit **+** neben dem Feld im Formular einer
Rechnung):

| Feld | Bedeutung |
|---|---|
| **Name** | eindeutig; steht als erste Zeile auf Rechnung und Kuvert |
| **Kund:in**, **Lieferant:in** | mindestens eines; Kasmin setzt es selbst, wenn die Organisation eine Rechnung bekommt oder schickt |
| **Ansprechperson**, **Anschrift**, **E-Mail** | stehen auf der Rechnung (*z. H. Robin Clerk*); dorthin gehen Rechnung, Mahnung und Zahlungsbestätigung |
| **Rechnungen per Post** | nur mit [Briefen per Post](../communication/letters.md): Die Rechnung kommt unter *Kommunikation → Zu drucken* |
| **UID-Nummer** | steht als *UID der Empfänger:in* auf Rechnungen |
| **IBAN**, **BIC** | nötig, um eine Lieferant:in mit SEPA-Datei zu bezahlen; verschlüsselt gespeichert und nur maskiert angezeigt |
| **Unsere Kundennummer** | die Nummer des Vereins bei der Lieferant:in; steht im Text jeder Überweisung |
| **Notiz**, **Aktiv** | ausgeschaltet wird die Organisation für Neues nicht mehr angeboten |

Die Liste zeigt, was jede Organisation **schuldet** und was sie **bekommt**. Löschen geht nur, solange es weder Rechnungen noch
Zahlungen oder Buchungen gibt; sonst schalten Sie sie aus. Umsatzsteuer rechnet Kasmin nicht.

### Eine Rechnung an eine Organisation schreiben

1. *Finanzen → Rechnungen → Einzelrechnung*, **Rechnung an** *eine Organisation*, die Organisation wählen.
2. Positionen eintragen, **Entwurf anlegen**, prüfen, **Ausstellen und senden** ([Rechnungen](invoices.md)).

Name, Anschrift und UID-Nummer übernimmt Kasmin beim Schreiben des Entwurfs; eine neue Anschrift im Adressbuch gilt erst für die
nächste Rechnung. Die Rechnung geht an die E-Mail-Adresse, sonst unter *Zu drucken*. Gutschriften, Mahnungen und
Zahlungsbestätigungen gehen an dieselbe Organisation. Zahlt sie zu viel, wird der Rest ihr Guthaben.

### Eine Eingangsrechnung eintragen

1. *Finanzen → Buchungen → Eingangsrechnungen → Eingangsrechnung eintragen*.
2. **Lieferant:in** wählen oder mit **+** neu anlegen. **Rechnungsnr.** ist die Nummer der Lieferant:in; dieselbe Nummer derselben
   Lieferant:in nimmt Kasmin kein zweites Mal an, damit nichts doppelt bezahlt wird.
3. **Rechnungsdatum**, **Fällig am** (voreingestellt in 14 Tagen), **Betrag**, **Konto** (der Aufwand, z. B. *Sonstige Ausgaben*),
   bei Kostenstellen die **Kostenstelle**, auf Wunsch die **Veranstaltung** und **Wofür**.
4. **Rechnung (PDF oder Foto)** anhängen, bis 10 MB, und den Dialog bestätigen.

Kasmin bucht den Aufwand sofort mit dem Rechnungsdatum als Schuld gegenüber der Lieferant:in. Kostet etwas mehrere Jahre lang
(ein Zelt, ein Beamer), wählen Sie ein Anlagenkonto und geben die Nutzungsdauer an ([Anlagen](../accounting/advanced.md)).
Nachträglich ändern Sie mit **Bearbeiten** nur die Fälligkeit und fügen einen fehlenden Beleg hinzu. Alles andere korrigieren Sie
mit **Rest stornieren** und neuem Eintrag.

### Eingangsrechnungen bezahlen

1. *Finanzen → Buchungen → Eingangsrechnungen*: bei einer Rechnung **Bezahlen**, oder mehrere anhaken und **Ausgewählte bezahlen**.
2. Bei einer einzelnen Rechnung gilt der **Betrag**; ein Teilbetrag ist möglich. Bei mehreren zahlt Kasmin jeweils den offenen Rest.
3. **Bezahlt von** (Bank- oder Kassakonto), **Bezahlt am**, bei einem Bankkonto der Haken **SEPA-Datei erstellen**.
4. Die Bestätigung nennt jede Lieferant:in mit der **ganzen IBAN**. Vergleichen Sie sie mit der Rechnung, bevor Sie die Datei im
   Online-Banking hochladen: So fällt eine geänderte IBAN auf.

Kasmin macht für jede Rechnung eine eigene Überweisung mit der Rechnungsnummer im Text, damit die Lieferant:in jede Zahlung findet.
Ohne Haken bucht Kasmin nur die Zahlung; das ist für Lastschrift, Karte oder eine Überweisung, die Sie selbst tippen. Eine Zahlung
gilt als geleistet, sobald sie erfasst ist; der Kontoauszug bestätigt sie später ([Zahlungen und Bankabgleich](payments.md)).

### Eine Zahlung oder den Rest stornieren

- **Zahlung stornieren** bei einer Zahlung, die nicht stattgefunden hat (die SEPA-Datei blieb liegen, die Bank lehnte ab), mit
  einem **Grund**: Der Betrag ist wieder offen. Das geht nicht mehr, wenn der Kontoauszug die Zahlung schon bestätigt hat.
- **Rest stornieren** für eine Gutschrift der Lieferant:in, einen Skonto-Abzug oder eine irrtümlich eingetragene Rechnung:
  Kasmin bucht zurück, was noch offen ist, und die Rechnung ist erledigt. Das ist endgültig; die Nummer lässt sich neu eintragen.

### Sehen, was noch zu zahlen ist

Die Liste *Eingangsrechnungen* zeigt zuerst die offenen, die früheste Fälligkeit oben; überfällige sind rot. *Finanzen → Berichte*
bietet **Offene Eingangsrechnungen** (je Lieferant:in, mit überfälligen Tagen) und **Offene Posten** (zusammen mit dem, was
Personen schulden). Mehrere Fälligkeitstermine ändern Sie gemeinsam mit **N ändern**.

## Typische Fehler

- **Die Nummer wird abgelehnt.** Diese Lieferant:in hat die Rechnungsnummer schon: Es ist dieselbe Rechnung.
- **Die SEPA-Datei kommt nicht zustande.** Der Lieferant:in fehlt die IBAN; Kasmin nennt, wem.
- **Die Organisation lässt sich nicht löschen.** Sie hat Rechnungen, Zahlungen oder Buchungen: ausschalten.
- **Eine Rechnung über Verschiedenes.** Eine Rechnung hat ein Konto und eine Kostenstelle. Tragen Sie sie als zwei Rechnungen ein,
  die zweite mit einem Zusatz in der Nummer (`118/2027/2`).
- **Die Gutschrift kommt nach der ganzen Zahlung.** Dann schuldet die Lieferant:in Geld: Buchen Sie es von Hand, sobald es da ist
  ([Fehler korrigieren](correcting-mistakes.md)).
- **Mahnungen für Eingangsrechnungen.** Die gibt es nicht; die Zahl in der Navigation und der Bericht zeigen, was fällig ist.

## Verwandte Themen

- [Rechnungen](invoices.md)
- [Zahlungen und Bankabgleich](payments.md)
- [Auslagen](expenses.md)
- [Fehler korrigieren](correcting-mistakes.md)
- [Anlagen und Anzahlungen](../accounting/advanced.md)
