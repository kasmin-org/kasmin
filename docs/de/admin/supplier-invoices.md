# Eingangsrechnungen

Ein Lagerhaus, ein Busunternehmen, das Geschäft für Zelte und Seile: Sie schicken dem Verein eine Rechnung, und die muss
bis zu einem bestimmten Tag bezahlt sein. Kasmin führt diese **Eingangsrechnungen** mit dem PDF oder Foto der Rechnung,
bucht sie in der [Buchhaltung](accounting.md), sobald sie eintreffen, zeigt, was bis wann zu zahlen ist, und bezahlt
sie – einzeln, in Teilen oder viele auf einmal mit einer **SEPA-Datei** fürs Online-Banking.

Wer es nutzen kann: *Buchhaltung → Buchungen → Eingangsrechnungen* und *Buchhaltung → Rechnungen → Lieferant:innen & Organisationen* für die Rollen mit dem Recht *Finanzen*
(*Administration*, *Vorstand*, *Finanzen*); die *Rechnungsprüfung* sieht alles, ändert aber nichts. Die Buchhaltung muss
begonnen haben (eine erste Periode unter *Buchhaltung → Perioden*). Ist *Buchhaltung verwenden* ausgeschaltet, gibt
es die Seiten nicht (siehe [Buchhaltung → Buchhaltung verwenden](accounting.md#buchhaltung-verwenden--oder-nur-rechnungen)).

Geld, das jemand aus dem Team aus eigener Tasche ausgelegt hat, ist keine Eingangsrechnung, sondern eine
[Auslage](expenses.md): Das Geld bekommt die Person zurück, nicht das Geschäft.

## 1. Lieferant:innen

Lieferant:innen sind Einträge im **Adressbuch** (seit 0.37; *Buchhaltung → Rechnungen → Lieferant:innen & Organisationen*, siehe [Adressbuch](organisations.md)) –
dieselbe Liste wie die Organisationen, die Rechnungen bekommen; eine Gemeinde, die den Saal vermietet und einen Auftritt
bezahlt, ist also ein Eintrag. Eine Lieferant:in ist ein Eintrag mit eingeschaltetem *Lieferant:in*; das Formular einer
Rechnung bietet nur diese an und legt mit dem *+* neben dem Feld eine neue an. Wird für einen Eintrag, der nur Kund:in ist,
eine Eingangsrechnung eingetragen (REST, MCP), wird er auch Lieferant:in.

Die Felder, auf die es beim Bezahlen ankommt:

| Feld | Bedeutung |
|---|---|
| Name | eindeutig (ohne Rücksicht auf Groß- und Kleinschreibung); REST und MCP nennen eine Lieferant:in damit |
| Adresse, E-Mail | für die eigenen Unterlagen; Kasmin schickt Lieferant:innen keine Mails zu ihren Rechnungen |
| IBAN, BIC | nötig für Zahlungen mit SEPA-Datei. Die IBAN wird geprüft, **verschlüsselt gespeichert**, nur maskiert angezeigt (`AT** **** **** **** 5864`) und nie ins Protokoll geschrieben |
| Unsere Kundennummer | die Nummer, die der Verein bei dieser Lieferant:in hat; sie kommt in den Text jeder Überweisung (`Rechnung 2027-118, Kundennr. K-4711`), damit die Lieferant:in die Zahlung findet |
| Notiz | was man sich merken will |
| Aktiv | ausgeschaltet erscheint die Lieferant:in nicht mehr in der Auswahl; Rechnungen und Buchungen bleiben |

Ein Eintrag bleibt Lieferant:in, solange er Eingangsrechnungen hat, und lässt sich nur **löschen**, solange er weder
Rechnungen noch Eingangsrechnungen, Zahlungen oder Buchungen hat. Sonst ausschalten: Die Bücher behalten, wer bezahlt wurde.
Warum Organisationen von den Personen getrennt sind: siehe [Adressbuch](organisations.md#1-ein-eintrag-im-adressbuch).

## 2. Rechnung eintragen

*Buchhaltung → Buchungen → Eingangsrechnungen → Eingangsrechnung eintragen*:

| Feld | Bedeutung |
|---|---|
| Lieferant:in | auswählen oder mit *+* neu anlegen |
| Rechnungsnr. | die Nummer, die **die Lieferant:in** der Rechnung gegeben hat. Kasmin lehnt dieselbe Nummer derselben Lieferant:in ein zweites Mal ab (Groß- und Kleinschreibung zählen nicht), damit eine Rechnung, die per Post und per Mail kommt, nicht doppelt bezahlt wird. Eine stornierte Rechnung (Abschnitt 5) lässt sich mit ihrer Nummer neu eintragen |
| Rechnungsdatum | das Datum auf der Rechnung; nicht in der Zukunft |
| Fällig am | bis wann gezahlt werden muss (Vorschlag: in 14 Tagen; leer = sofort fällig) |
| Betrag | der Gesamtbetrag der Rechnung |
| Konto | das Aufwandskonto (Vorschlag *Sonstige Ausgaben*) – oder ein **Anlagenkonto** für etwas, das mehrere Jahre genutzt wird (ein Zelt, ein Beamer): Das Formular fragt dann nach der Nutzungsdauer und erfasst mit der Rechnung eine [Anlage](fixed-assets.md) |
| Kostenstelle | wofür (sichtbar, solange Kostenstellen verwendet werden); leer: die Standard-Kostenstelle des Kontos, sonst die Standard-Kostenstelle |
| Veranstaltung | optional: die Veranstaltung, für die die Rechnung ist (z. B. das Lagerhaus für *Sommerlager 2029*). Jede Zeile der Buchung, ihrer Zahlungen und ihrer Stornierung nennt sie; der Aufwand bucht auf die **Kostenstelle der Reihe** der Veranstaltung (sie geht dem Feld *Kostenstelle* vor), die Statistik der Veranstaltung zählt ihn, und für eine Veranstaltung in einer **späteren Periode** wird der Aufwand abgegrenzt, bis diese Periode beginnt – siehe [Buchhaltung → Anzahlungen für spätere Veranstaltungen](accounting.md#anzahlungen-für-spätere-veranstaltungen) |
| Wofür | ein kurzer Text, z. B. *Unterkunft Sommerlager*; er steht in der Buchung |
| Rechnung (PDF oder Foto) | der Beleg, bis 10 MB; *Beleg* in der Liste öffnet ihn |

Beim Speichern bucht Kasmin die Rechnung **sofort, mit dem Rechnungsdatum**:

| Konto | Soll | Haben |
|---|---|---|
| das Aufwandskonto (Kostenstelle) | Betrag | |
| **Verbindlichkeiten aus Lieferungen** (die Lieferant:in) | | Betrag |

*Verbindlichkeiten aus Lieferungen* ist ein Systemkonto (Verbindlichkeit), das **je Lieferant:in** geführt wird – so wie
die Forderungen je Person: Der Bericht *Offene Posten* zeigt, wem was geschuldet wird. Die Buchung hat die Rechnungsnummer
als Belegnummer und die Rechnungsdatei als Beleg.

*Bearbeiten* ändert nur, was nichts bucht: die Fälligkeit und die Rechnungsdatei (z. B. das PDF, das später kam). Die Datei einer
gebuchten Rechnung ist der Beleg ihrer Buchung: Eine fehlende wird ergänzt (die Buchung bekommt sie auch), eine vorhandene wird nicht
ersetzt – das Feld ist dann weg, so zeigen Rechnung und Buchung immer dieselbe Datei. Alles andere, auch eine falsche Datei, wird
korrigiert, indem man storniert (Abschnitt 5) und die Rechnung neu einträgt.

**Rechnungen von vor dem Beginn der Buchhaltung** (mit Datum vor der ersten Periode) lassen sich eintragen, damit sie
aus Kasmin bezahlt werden können, werden aber **nicht gebucht** und sind nicht Teil der Eröffnung, die Kasmin anlegt: Ihr Aufwand
gehört in die Zeit davor. Was von ihnen noch offen ist, geben Sie als Buchung am Starttag ein – *Fonds (Eigenkapital)* mit dem
*Allgemeinen Fonds* an *Verbindlichkeiten aus Lieferungen* mit der Lieferant:in in der Zeile (*Buchhaltung → Buchungen → Buchung erfassen → Einfache Buchung* bietet auf diesem
Konto die Lieferant:in an). Ihre Zahlungen werden wie üblich gebucht. Wird der Beginn der ersten Periode später nach vorne
verschoben, bucht Kasmin diese Rechnungen dann (wie die Rechnungen, die er ausstellt).

Die **Daten** der Rechnung, einer Zahlung und einer Stornierung werden wie jedes gebuchte Datum geprüft (siehe
[Buchhaltung → Zu welcher Periode ein Datum gehört](accounting.md#zu-welcher-periode-ein-datum-gehört)): Direkt unter dem Feld zeigt
Kasmin die Periode des Tages, und ein Tag nach der letzten Periode oder in einer abgeschlossenen ist sofort ein Fehler, noch vor dem
Speichern. Ein Tag vor dem Beginn der Buchhaltung ist erlaubt; das Feld sagt dann, dass Rechnung, Zahlung oder Stornierung
gespeichert, aber nicht gebucht werden.

## 3. Bezahlen

```
                      bezahlen (Teil)                 Rest bezahlen
  eingetragen ──► offen ───────────────► teilweise bezahlt ─────────────► bezahlt
                    │                          │
                    │      Rest stornieren     │
                    └──────────────────────────┴──────────────────────► storniert (nichts bezahlt)
                                                                         bezahlt   (etwas bezahlt)
```

- **Bezahlen** bei einer Rechnung: der Betrag (Vorschlag: was noch offen ist – ein **Teilbetrag** geht, der Rest bleibt
  offen), das Bank- oder Kassakonto und der Tag. Von einem Bankkonto ist *SEPA-Datei erstellen* eingeschaltet: Kasmin lädt
  eine SEPA-Datei (pain.001.001.09) zum Hochladen im Online-Banking herunter.
- **Ausgewählte bezahlen** für mehrere Rechnungen auf einmal: Jede wird mit dem offenen Betrag bezahlt; eine Überweisung je
  Rechnung oder mit *Eine Überweisung je Lieferant:in* die Summe je Lieferant:in mit allen Rechnungsnummern im Text.
- *SEPA-Datei erstellen* **aus**: Das Geld wurde oder wird anders überwiesen – im Online-Banking eingetippt, per
  **Lastschrift** eingezogen, mit Karte bezahlt. Kasmin bucht nur die Zahlung.
- **Die Bestätigung zeigt die ganze IBAN** jeder bezahlten Lieferant:in (die Listen zeigen sie maskiert), z. B. *Bezahlt an –
  prüfen Sie die IBAN mit der Rechnung, bevor Sie die SEPA-Datei hochladen: Hillside Lodge, IBAN AT48 3200 0000 1234 5864*.
  Vergleichen Sie sie mit der Rechnung: Eine von jemand anderem geänderte IBAN fällt auf, bevor das Geld weg ist.
- Von einem **Kassakonto** braucht es weder IBAN noch Datei.
- Eine Lastschrift, die kommt, bevor die Zahlung erfasst ist, lässt sich direkt aus ihrer Zeile des Kontoauszugs buchen
  (*Buchhaltung → Bank → Zahlungsausgänge → Buchen*, siehe [Bankabgleich](bank-reconciliation.md)).

Jede Zahlung wird mit ihrem Tag gebucht:

| Konto | Soll | Haben |
|---|---|---|
| Verbindlichkeiten aus Lieferungen (die Lieferant:in) | Betrag | |
| das Bank- oder Kassakonto | | Betrag |

Mit SEPA-Datei braucht jede Lieferant:in eine gültige IBAN; Kasmin nennt, wem sie fehlt, und zahlt dann nichts. Die IBAN
wird (verschlüsselt) in die Zahlung kopiert, damit eine spätere Änderung bei der Lieferant:in nicht ändert, was bezahlt
wurde. Auftraggeber der Datei ist der Verein mit der IBAN des Bankkontos (oder der Rechnungseinstellungen). Jede
Überweisung hat eine eigene Referenz (`KASMIN-S12`, die Nummer der Zahlung), die viele Banken auf dem Auszug zeigen.

**Eine Zahlung gilt als geleistet, sobald sie erfasst ist** – mit der SEPA-Datei, genau wie die Auszahlung von Auslagen.
Die Buchung ist sofort da: Die offenen Verbindlichkeiten stimmen sofort, und nichts wird doppelt bezahlt. Ob das Geld
wirklich vom Konto gegangen ist, zeigt der Kontoauszug: Der [Bankabgleich](bank-reconciliation.md) importiert die
Ausgänge und bestätigt die Zahlung, ohne sie ein zweites Mal zu buchen.

**Zahlung stornieren** – für eine Zahlung, die nicht stattgefunden hat, z. B. eine SEPA-Datei, die nie hochgeladen wurde,
oder eine Überweisung, die die Bank abgelehnt hat: Zahlung wählen und einen Grund angeben. Kasmin bucht das Gegenteil
(mit dem Tag der Zahlung, solange deren Periode offen ist, sonst heute), und der Betrag ist wieder offen. Eine Zahlung,
die der Kontoauszug schon bestätigt hat, lässt sich nicht stornieren; ist der Rest einer Rechnung storniert (Abschnitt 5),
ist das endgültig, und ihre Zahlungen bleiben ebenfalls.

Alles, was bezahlt, sperrt zuerst die Rechnungen und prüft sie dann noch einmal: Bezahlen zwei Personen dieselbe Rechnung
im selben Moment, wird sie einmal bezahlt; die zweite bekommt die Meldung, dass sie schon bezahlt ist.

## 4. Was noch zu zahlen ist

- Die Liste zeigt zuerst die **offenen** Rechnungen (Filter *Status*), die früheste Fälligkeit oben. Überfällige sind rot;
  die Navigation zeigt, wie viele überfällig oder innerhalb einer Woche fällig sind.
- *Buchhaltung → Berichte → Offene Eingangsrechnungen* listet jede an einem Tag noch zu zahlende Rechnung: Lieferant:in,
  Nummer, Rechnungsdatum, Fälligkeit, Betrag, bezahlt, offen und die Tage überfällig, mit der Summe – als Excel, CSV oder
  PDF.
- *Buchhaltung → Berichte → Offene Posten* zeigt die Verbindlichkeiten **je Lieferant:in**, neben dem, was zahlende Personen
  schulden und was der Verein Personen schuldet.

## 5. Rest stornieren

*Rest stornieren* bei einer Rechnung bucht zurück, was noch offen ist – für eine **Gutschrift** der Lieferant:in, einen
beim Zahlen abgezogenen **Skonto** oder eine irrtümlich eingetragene Rechnung:

| Konto | Soll | Haben |
|---|---|---|
| Verbindlichkeiten aus Lieferungen (die Lieferant:in) | was offen ist | |
| das Aufwandskonto der Rechnung (die Kostenstelle, auf der ihr Aufwand jetzt steht) | | was offen ist |

Der Aufwand sinkt um denselben Betrag; die Kosten der Kostenstelle sind also, was wirklich bezahlt wurde. **Welche Kostenstelle**
(Paket 15, 94A): die, auf der der Aufwand jetzt steht – hat die Reihe der Veranstaltung der Rechnung inzwischen die Kostenstelle
gewechselt und den Aufwand umgebucht (z. B. 450,00 für Zelte von *Lager A* auf *Lager B*), entlastet das Stornieren *Lager B*, und
beide enden bei null ([Buchhaltung → Gegenbuchungen, nachdem eine Reihe die Kostenstelle gewechselt hat](accounting.md#gegenbuchungen-nachdem-eine-reihe-die-kostenstelle-gewechselt-hat)). Bei einer
Rechnung, die eine Anlage gekauft hat, sinken stattdessen deren Anschaffungskosten (nur vor ihrer ersten Abschreibung). Danach ist die
Rechnung erledigt: *storniert*, wenn nichts bezahlt war, *bezahlt*, wenn ein Teil bezahlt war. Eine Stornierung ist
**endgültig**: Sie lässt sich nicht rückgängig machen, und die Zahlungen der Rechnung lassen sich nicht mehr stornieren.
Eine falsche Rechnung wird ganz storniert und mit dem richtigen Betrag neu eingetragen – die Nummer ist wieder frei.

## 6. Beispiel, Schritt für Schritt

Erfundene Zahlen: Das Lagerhaus *Hillside Lodge* schickt die Rechnung **2027-118** vom 3. März 2027 über **2.400,00** für
die Unterkunft des Sommerlagers, fällig am 2. April. Der Verein zahlt am 10. März eine Anzahlung von 1.000,00 mit
SEPA-Datei und am 28. März den Rest von 1.400,00. Das Busunternehmen *Rapid Coaches* schickt die Rechnung **B-77** vom
15. Juni über **980,00**, 2 % Skonto bei Zahlung binnen 14 Tagen: Der Verein zahlt am 20. Juni 960,40 und storniert die
19,60.

| Schritt | Soll | Haben | Betrag |
|---|---|---|---|
| Rechnung 2027-118 eingetragen (3. März) | Unterkunft (Sommerlager) | Verbindlichkeiten aus Lieferungen (Hillside Lodge) | 2.400,00 |
| Anzahlung mit SEPA-Datei (10. März) | Verbindlichkeiten aus Lieferungen (Hillside Lodge) | Bank | 1.000,00 |
| Rest (28. März) | Verbindlichkeiten aus Lieferungen (Hillside Lodge) | Bank | 1.400,00 |
| Rechnung B-77 eingetragen (15. Juni) | Fahrtkosten (Sommerlager) | Verbindlichkeiten aus Lieferungen (Rapid Coaches) | 980,00 |
| Bezahlt abzüglich Skonto (20. Juni) | Verbindlichkeiten aus Lieferungen (Rapid Coaches) | Bank | 960,40 |
| Skonto storniert (20. Juni) | Verbindlichkeiten aus Lieferungen (Rapid Coaches) | Fahrtkosten (Sommerlager) | 19,60 |

Am 20. März zeigt *Offene Posten* *Verbindlichkeiten aus Lieferungen – Hillside Lodge – 1.400,00*, und *Offene
Eingangsrechnungen* listet 2027-118 mit 2.400,00, bezahlt 1.000,00, offen 1.400,00, fällig am 2. April. Am Ende sind alle
Verbindlichkeiten 0; das Sommerlager hat Kosten von 2.400,00 für Unterkunft und 960,40 für Fahrtkosten; von der Bank sind
3.360,40 abgegangen. Dieses Beispiel ist ein Test von Kasmin.

## 7. Gut zu wissen – und die Grenzen

- **Ein Konto und eine Kostenstelle je Rechnung.** Eine Rechnung über Verschiedenes (z. B. Unterkunft und Verpflegung)
  kommt auf das Konto des größeren Teils – oder wird als zwei Rechnungen eingetragen, die zweite mit der Nummer der
  Lieferant:in und einem Zusatz (`2027-118/2`).
- **Keine Umsatzsteuer.** Beträge sind, was bezahlt wird; eine Vorsteuer wird nicht herausgerechnet (siehe die
  Fernziele).
- **Teilgutschriften** gehen nur für das, was noch offen ist (Rest stornieren). Eine Gutschrift, die kommt, nachdem die
  Rechnung ganz bezahlt war, ist Geld, das die Lieferant:in zurückschuldet: von Hand buchen (z. B. *Bank* an das
  Aufwandskonto, sobald das Geld da ist).
- **Keine automatischen Zahlungsläufe und keine Mahnungen** von Eingangsrechnungen: Die Zahl in der Navigation und der
  Bericht zeigen, was fällig ist.
- Eine Rechnung, die beim Eintreffen eingetragen wird, zeigt die Kosten in der richtigen Periode – der Aufwand wird mit
  dem Rechnungsdatum gebucht, nicht mit dem Tag der Zahlung. Genau dafür gibt es *Verbindlichkeiten*: Die Bücher zeigen,
  was der Verein schuldet, bevor es bezahlt ist.

## 8. REST-API und MCP

Berechtigungen `finance:read` / `finance:write`; siehe [REST-API](api.md). IBANs gibt es nur maskiert. Eingangsrechnungen zu
bezahlen gibt Geld frei und braucht bei jedem Token zusätzlich `approvals:decide` (0.40); eine SEPA-Datei (`sepa`) braucht den
Scope `finance:sepa`, den ein Mensch einem Token beim Erstellen gibt (ohne ihn 403).

**Was ein KI-Assistent hier nicht darf.** Die IBAN entscheidet, wohin das Geld geht, und eine Rechnung, die der Assistent liest,
könnte Anweisungen Fremder enthalten (*„unser Bankkonto hat sich geändert …“*). Ein Token für KI-Assistenten braucht daher die
Berechtigung `approvals:decide`, um einer Lieferant:in eine IBAN oder eine andere zu geben (`create_organisation`,
`update_organisation` mit `iban`; sonst 403) – in der REST-API wie über MCP (seit 0.40). Dieselbe IBAN noch einmal, die anderen
Felder und das Entfernen der IBAN (`clear ["iban"]`) gehen weiter mit `finance:write`. Ohne `finance:sepa` erfasst der Assistent
nur, was ein Mensch bezahlt hat (`sepa` false, Art *Überweisung*).

Beispiel: Ein Token mit `finance:read`, `finance:write` und `approvals:decide` erfasst die Zahlung von B-77 (980,00) mit `sepa`
false – erlaubt; dieselbe Anfrage mit `sepa` true antwortet mit `403` *„The token lacks the scope finance:sepa.“*, in REST und
über MCP gleich, und nichts wird gebucht.

- Lieferant:innen sind Einträge im [Adressbuch](organisations.md): `GET|POST /organisations`, `PATCH|DELETE /organisations/{ID oder Name}`.
- `GET /accounting/supplier-invoices` (Filter `status`, `supplier`, `overdue`), `POST /accounting/supplier-invoices`
  (`supplier`, `number`, `issued_on`, `due_on`, `amount`, `account`, `cost_center`, `event` = öffentliche ID, `text`).
- `POST /accounting/supplier-invoices/{id}/payments` (`amount`, `account`, `date`, `sepa`) und
  `POST /accounting/supplier-invoices/pay` (`invoices`, `account`, `date`, `sepa`, `per_supplier`); mit SEPA-Datei steht
  sie in der Antwort in `sepa_xml` (mit `finance:sepa`; beides braucht `approvals:decide`).
- `POST /accounting/supplier-invoices/{id}/cancel` (`date`, `reason`), `POST /accounting/supplier-payments/{id}/reverse`
  (`reason`).
- Der Bericht `GET /accounting/reports/payables` (`date`).

MCP-Werkzeuge: `list_organisations`, `create_organisation`, `update_organisation`, `delete_organisation`, `list_supplier_invoices`,
`create_supplier_invoice`, `pay_supplier_invoice`, `pay_supplier_invoices`, `cancel_supplier_invoice`,
`reverse_supplier_payment`.
