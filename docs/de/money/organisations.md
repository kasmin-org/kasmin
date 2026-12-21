# Adressbuch: Organisationen als Kund:innen und Lieferant:innen

Nicht jede, die dem Verein etwas zahlt oder ihm eine Rechnung schickt, ist eine Person. Eine Firma bucht den Reitverein für
ihr Sommerfest, ein Veranstalter zahlt den Chor für ein Konzert, die Gemeinde zahlt das Kinderprogramm beim Stadtfest – und
die Unterkunft, das Busunternehmen und das Geschäft für Zelte schicken Rechnungen. Kasmin führt sie alle in **einem
Adressbuch** der Organisationen (vorher hatten die Lieferant:innen der Eingangsrechnungen eine eigene Liste).

Ein Eintrag im Adressbuch ist

- **Kund:in**: bekommt Rechnungen und Gutschriften des Vereins (diese Seite),
- **Lieferant:in**: schickt dem Verein Rechnungen – siehe [Eingangsrechnungen](organisations.md),
- oder **beides**: Die Gemeinde, die dem Verein ihren Saal vermietet (Lieferantin) und den Auftritt beim Stadtfest bezahlt
  (Kundin), ist ein Eintrag mit einem Namen, einer Anschrift und einer UID-Nummer.

Wer es nutzen kann: *Finanzen → Rechnungen → Lieferant:innen & Organisationen* für die Rollen mit dem Recht *Finanzen* (*Administration*, *Vorstand*,
*Finanzen*); die *Rechnungsprüfung* sieht es und ändert nichts. Das Adressbuch gehört zur Rechnungsstellung: Es gibt es auch,
solange *Buchhaltung verwenden* ausgeschaltet ist (nur Eingangsrechnungen brauchen die Buchhaltung).

## 1. Ein Eintrag im Adressbuch

*Finanzen → Rechnungen → Lieferant:innen & Organisationen → Neue Organisation* (oder direkt im Formular einer Einzelrechnung oder einer Eingangsrechnung, mit
dem *+* neben dem Feld):

| Feld | Bedeutung |
|---|---|
| Name | eindeutig (ohne Rücksicht auf Groß- und Kleinschreibung); REST und MCP nennen eine Organisation damit. Auf Rechnungen und Kuverts ist er die erste Zeile |
| Kund:in / Lieferant:in | mindestens eines der beiden. Eine Organisation, die eine Rechnung bekommt, wird von selbst Kund:in, eine, die eine Eingangsrechnung schickt, Lieferant:in |
| Ansprechperson | steht auf Rechnungen und Briefen unter dem Namen als *z. H. Robin Clerk*, und die Mail beginnt mit *Guten Tag Robin Clerk,* (ohne: *Guten Tag,*) |
| Anschrift | mehrere Zeilen, wie auf dem Kuvert: Straße, Postleitzahl und Ort, bei anderen Ländern das Land in der letzten Zeile |
| E-Mail | dorthin gehen Rechnungen, Mahnungen und Zahlungsbestätigungen |
| Rechnungen per Post | nur mit [Briefen per Post](../communication/letters.md): sie kommen stattdessen unter *Kommunikation → Zu drucken* (ein Brief fürs Fensterkuvert). Ohne E-Mail-Adresse kommen sie immer dorthin |
| UID-Nummer | die Umsatzsteuer-Identifikationsnummer der Organisation; sie steht auf ihren Rechnungen als *UID der Empfänger:in* |
| IBAN, BIC | um eine Lieferant:in mit SEPA-Datei zu bezahlen; **verschlüsselt gespeichert**, nur maskiert angezeigt (`AT** **** **** **** 5864`), nie im Protokoll |
| Unsere Kundennummer | nur für Lieferant:innen: die Nummer des Vereins bei dieser Lieferant:in, im Text jeder Überweisung |
| Notiz, Aktiv | wie bisher; ein ausgeschalteter Eintrag wird für neue Rechnungen und Eingangsrechnungen nicht mehr angeboten |

Die Liste zeigt bei jedem Eintrag, was er ist (*Kund:in*, *Lieferant:in*), ob er seine Rechnungen *per Post* bekommt, was er
**schuldet** (offene Rechnungen abzüglich seiner Guthaben) und was er **bekommt** (offene Eingangsrechnungen) – beides aus den
Belegen, also auch ohne Buchhaltung. Filter: *Ist* (Kund:innen, Lieferant:innen) und *Aktiv*.

**Regeln, die die Bücher richtig halten:**

- Eine Organisation bleibt Lieferant:in, solange sie Eingangsrechnungen hat, und Kund:in, solange sie Rechnungen hat.
- **Löschen** geht nur, solange sie weder Rechnungen noch Eingangsrechnungen, Zahlungen oder Buchungen hat. Sonst ausschalten:
  Die Bücher behalten, wer gezahlt hat und wer bezahlt wurde.
- Ein Token für KI-Assistenten braucht zusätzlich das Recht `approvals:decide`, um einer Organisation eine IBAN oder eine
  andere zu geben, in der REST-API wie über MCP (die IBAN entscheidet, wohin Geld geht; Entfernen geht immer).

**Warum Organisationen keine Personen sind:** Personen sind in Kasmin Mitglieder, Teilnehmende, Erziehungsberechtigte und das
Team. Sie haben ein Portal, bekommen Aussendungen, stehen in Listen und Statistiken, werden auf doppelte Einträge geprüft und auf
Wunsch anonymisiert. Eine Gemeinde oder eine Firma ist nichts davon – als Person angelegt, stünde sie in Verteilerlisten,
verfälschte die Statistik und bräuchte Felder, die Personen nicht haben (eine UID-Nummer, eine Ansprechperson statt Vor- und
Nachname). Darum ist das Adressbuch getrennt, und darum dient ein Eintrag zugleich als Kund:in und Lieferant:in.

## 2. Rechnungen und Gutschriften an eine Organisation

*Finanzen → Rechnungen → Einzelrechnung*, *Rechnung an: eine Organisation*, dann die Organisation und die Positionen – wie
für eine Person (siehe [Rechnungen → Einzelrechnungen](invoices.md#einzelrechnungen)), mit Ertragskonto und Kostenstelle jeder
Position. Danach *Ausstellen und senden*.

```text
Einzelrechnung ──► an eine Person ───────► zahlende Person (Portal, Guthaben der Person)
               └─► an eine Organisation ─► Organisation aus dem Adressbuch
                                            Name, „z. H.“ Ansprechperson, Anschrift, UID-Nummer
                                            werden auf die Rechnung übernommen (sie ändert sich nie)
                                            │
                  ausstellen und senden ────┤
                                            ├─ E-Mail-Adresse, nicht „per Post“ ─► Mail an diese Adresse mit PDF
                                            └─ keine E-Mail oder „per Post“ ─────► Kommunikation → Zu drucken (Brief)
```

Was die Rechnung über die Empfänger:in sagt – Name, Anschrift mit Ansprechperson, UID-Nummer –, wird **beim Schreiben des
Entwurfs übernommen** und ändert sich danach nie mehr, wie alles auf einer ausgestellten Rechnung: Eine neue Anschrift im
Adressbuch steht auf der nächsten Rechnung, nicht auf den alten.

**Gutschriften** funktionieren wie bei jeder Rechnung: *Stornieren* schreibt eine Gutschrift mit eigener Nummer, die die
Rechnung und ihr Datum nennt (siehe [Rechnungen → Gutschriften](invoices.md#gutschriften)); sie geht an dieselbe Organisation,
mit derselben Anschrift und UID-Nummer.

**Mahnungen und Zahlungsbestätigungen** gehen ebenfalls an die Organisation (an ihre E-Mail-Adresse oder per Post).

**Zahlungen** werden wie bei Personen erkannt und zugeordnet: über die Referenz (RF…) im Bankimport, von Hand unter
*Zahlungen*, REST `POST /payments/{id}/assign`. Was über den offenen Betrag hinausgeht, wird ein **Guthaben der Organisation**
mit Rückzahlungsvorschlag; auch die Zahlungen einer stornierten Rechnung werden ihr Guthaben.

Was es für Organisationen nicht gibt: das Portal (eine Organisation hat keinen Login), Rechnungen von Veranstaltungen
(Rechnungsläufe sind für Teilnehmende), Aussendungen und den Newsletter.

### Beispiel

Der Reitverein (erfundene Zahlen) tritt beim Fest der *Gemeinde Hügeldorf* auf, Ansprechperson *Robin Clerk*, UID-Nummer
ATU12345678. Die Kassierin schreibt eine Einzelrechnung *Auftritt beim Stadtfest 1.200,00* auf *Sonstige Einnahmen* und
schickt sie am 10. März. Das PDF beginnt so:

```text
Gemeinde Hügeldorf
z. H. Robin Clerk
Rathaus
Hauptplatz 1
1234 Hügeldorf

Rechnung R17                  Ausgestellt am   10.03.2027
                              Fällig am        24.03.2027
                              UID der Empfänger:in   ATU12345678
```

Die Gemeinde überweist am 20. März 1.250,00. Kasmin ordnet 1.200,00 der Rechnung zu (bezahlt, die Zahlungsbestätigung geht an
die Gemeinde) und führt 50,00 als Guthaben der Gemeinde mit Rückzahlungsvorschlag. Die Rückzahlung erfolgt am 25. März.

## 3. In der Buchhaltung

Forderungen und Guthaben werden **je Organisation** geführt, wie je Person – die Organisation steht in der Zeile, so wie die
Lieferant:in bei den Verbindlichkeiten einer Eingangsrechnung:

| Datum | Buchung | Soll | Haben |
|---|---|---|---|
| 10.03.2027 | Rechnung R17 | Forderungen (Gemeinde Hügeldorf) 1.200,00 | Sonstige Einnahmen 1.200,00 |
| 20.03.2027 | Zahlung | Bank 1.250,00 | Forderungen (Gemeinde Hügeldorf) 1.200,00, Guthaben (Gemeinde Hügeldorf) 50,00 |
| 25.03.2027 | Rückzahlung | Guthaben (Gemeinde Hügeldorf) 50,00 | Bank 50,00 |

Der Bericht *Offene Posten* nennt die Organisation mit ihrem Namen (Spalte *Person, Organisation oder Lieferant:in*); die
Details einer Buchung, die REST-Antworten der Buchungen (`organisation` einer Zeile) und das Kontoblatt zeigen sie.

- Eine Rechnung von **vor dem Beginn der Buchhaltung** ist Teil der Eröffnung, mit der Organisation in ihrer Zeile
  (*Forderungen (Gemeinde Hügeldorf)* an den Allgemeinen Fonds), und ihre spätere Zahlung wird von dort aus gebucht.
- Eine **getippte Buchung** nennt auf *Forderungen* und *Guthaben* eine Organisation statt einer Person (*Finanzen →
  Buchungen → Buchung erfassen → Buchung mit mehreren Zeilen* bietet dort das Feld an; REST `lines.*.organisation`, MCP `create_booking`) – z. B. für das, was
  eine Organisation vor Kasmin schuldete. Eine Zeile gehört einer Person **oder** einer Organisation, nie beiden.
- Eine Lieferant:in, die auch Kund:in ist, hat zwei Arten offener Posten: *Verbindlichkeiten aus Lieferungen* (was der Verein
  ihr schuldet) und *Forderungen* (was sie dem Verein schuldet). Kasmin rechnet sie nicht gegeneinander auf; zahlen Sie die
  Eingangsrechnung und erfassen Sie die Zahlung der Kundin, oder buchen Sie eine Aufrechnung von Hand.

## 4. REST-API und MCP

| Was | REST | MCP |
|---|---|---|
| das Adressbuch (Filter `kind` = `supplier` oder `customer`, `active`, `search`) | `GET /organisations` | `list_organisations` |
| ein Eintrag | `GET /organisations/{Nummer oder Name}` | `get_organisation` |
| anlegen, ändern, löschen | `POST /organisations`, `PATCH /organisations/{…}`, `DELETE /organisations/{…}` | `create_organisation`, `update_organisation`, `delete_organisation` |
| Einzelrechnung an eine Organisation | `POST /invoices` mit `organisation` (Nummer oder genauer Name) statt `payer` – genau eines der beiden | `create_invoice` |
| ihre Rechnungen | `GET /invoices?organisation={Nummer}`; jede Rechnung hat `organisation` und `payer_vat_id` | `list_invoices` |
| ihre Guthaben | `GET /payments`: `credit_of_organisation` | `list_payments` |

Berechtigungen `finance:read` / `finance:write`, auch ohne Buchhaltung. Felder eines Eintrags: `name`, `is_supplier`,
`is_customer`, `contact_person`, `address`, `email`, `postal_mail`, `vat_id`, `iban` (in Antworten maskiert), `bic`,
`customer_number`, `note`, `active`; Antworten haben zusätzlich `receivable`, `payable` (und `open` = `payable`, wie bisher),
`invoices` (Eingangsrechnungen), `customer_invoices` und `deletable`.

## 5. Grenzen

- Eine Organisation hat eine Anschrift und eine E-Mail-Adresse; eine zweite Stelle (Buchhaltung) kommt in die Notiz.
- Umsatzsteuer wird nicht berechnet: Kasmin stellt Rechnungen ohne Umsatzsteuer aus (Vereine sind meist befreit). Die
  UID-Nummer der Empfänger:in steht für Rechnungen, die sie brauchen, darauf; die Umsatzsteuer ist ein Fernziel.
- Rechnungsläufe von Veranstaltungen gehen immer an Personen (die zahlende Person jeder Teilnahme); eine Organisation, die für
  mehrere Teilnehmende zahlt, bekommt eine Einzelrechnung.

## Eingangsrechnungen

Eine Unterkunft, ein Busunternehmen, das Geschäft für Zelte und Seile: Sie schicken dem Verein eine Rechnung, und die muss
bis zu einem bestimmten Tag bezahlt sein. Kasmin führt diese **Eingangsrechnungen** mit dem PDF oder Foto der Rechnung,
bucht sie in der [Buchhaltung](../accounting/do-i-need-it.md), sobald sie eintreffen, zeigt, was bis wann zu zahlen ist, und bezahlt
sie – einzeln, in Teilen oder viele auf einmal mit einer **SEPA-Datei** fürs Online-Banking.

Wer es nutzen kann: *Finanzen → Buchungen → Eingangsrechnungen* und *Finanzen → Rechnungen → Lieferant:innen & Organisationen* für die Rollen mit dem Recht *Finanzen*
(*Administration*, *Vorstand*, *Finanzen*); die *Rechnungsprüfung* sieht alles, ändert aber nichts. Die Buchhaltung muss
begonnen haben (eine erste Periode unter *Finanzen → Perioden*). Ist *Buchhaltung verwenden* ausgeschaltet, gibt
es die Seiten nicht (siehe [Buchhaltung → Buchhaltung verwenden](../accounting/do-i-need-it.md#buchhaltung-verwenden--oder-nur-rechnungen)).

Geld, das jemand aus dem Team aus eigener Tasche ausgelegt hat, ist keine Eingangsrechnung, sondern eine
[Auslage](expenses.md): Das Geld bekommt die Person zurück, nicht das Geschäft.

### 1. Lieferant:innen

Lieferant:innen sind Einträge im **Adressbuch** (*Finanzen → Rechnungen → Lieferant:innen & Organisationen*, siehe [Adressbuch](organisations.md)) –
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
Warum Organisationen von den Personen getrennt sind: siehe [Adressbuch](#1-ein-eintrag-im-adressbuch).

### 2. Rechnung eintragen

*Finanzen → Buchungen → Eingangsrechnungen → Eingangsrechnung eintragen*:

| Feld | Bedeutung |
|---|---|
| Lieferant:in | auswählen oder mit *+* neu anlegen |
| Rechnungsnr. | die Nummer, die **die Lieferant:in** der Rechnung gegeben hat. Kasmin lehnt dieselbe Nummer derselben Lieferant:in ein zweites Mal ab (Groß- und Kleinschreibung zählen nicht), damit eine Rechnung, die per Post und per Mail kommt, nicht doppelt bezahlt wird. Eine stornierte Rechnung (Abschnitt 5) lässt sich mit ihrer Nummer neu eintragen |
| Rechnungsdatum | das Datum auf der Rechnung; nicht in der Zukunft |
| Fällig am | bis wann gezahlt werden muss (Vorschlag: in 14 Tagen; leer = sofort fällig) |
| Betrag | der Gesamtbetrag der Rechnung |
| Konto | das Aufwandskonto (Vorschlag *Sonstige Ausgaben*) – oder ein **Anlagenkonto** für etwas, das mehrere Jahre genutzt wird (ein Zelt, ein Beamer): Das Formular fragt dann nach der Nutzungsdauer und erfasst mit der Rechnung eine [Anlage](../accounting/advanced.md) |
| Kostenstelle | wofür (sichtbar, solange Kostenstellen verwendet werden); leer: die Standard-Kostenstelle |
| Veranstaltung | optional: die Veranstaltung, für die die Rechnung ist (z. B. die Unterkunft für *Ferienlager 2029*). Jede Zeile der Buchung, ihrer Zahlungen und ihrer Stornierung nennt sie; der Aufwand bucht auf die **Kostenstelle der Reihe** der Veranstaltung (sie geht dem Feld *Kostenstelle* vor), die Statistik der Veranstaltung zählt ihn, und für eine Veranstaltung in einer **späteren Periode** wird der Aufwand abgegrenzt, bis diese Periode beginnt – siehe [Buchhaltung → Anzahlungen für spätere Veranstaltungen](../accounting/advanced.md#anzahlungen-für-spätere-veranstaltungen) |
| Wofür | ein kurzer Text, z. B. *Unterkunft Ferienlager*; er steht in der Buchung |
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
*Allgemeinen Fonds* an *Verbindlichkeiten aus Lieferungen* mit der Lieferant:in in der Zeile (*Finanzen → Buchungen → Buchung erfassen → Buchung mit mehreren Zeilen*, mit Anlagen und
Abgrenzungen, bietet auf diesem Konto die Lieferant:in an). Ihre Zahlungen werden wie üblich gebucht. Wird der Beginn der ersten Periode später nach vorne
verschoben, bucht Kasmin diese Rechnungen dann (wie die Rechnungen, die er ausstellt).

Die **Daten** der Rechnung, einer Zahlung und einer Stornierung werden wie jedes gebuchte Datum geprüft (siehe
[Buchhaltung → Zu welcher Periode ein Datum gehört](../accounting/bookings.md#zu-welcher-periode-ein-datum-gehört)): Direkt unter dem Feld zeigt
Kasmin die Periode des Tages, und ein Tag nach der letzten Periode oder in einer abgeschlossenen ist sofort ein Fehler, noch vor dem
Speichern. Ein Tag vor dem Beginn der Buchhaltung ist erlaubt; das Feld sagt dann, dass Rechnung, Zahlung oder Stornierung
gespeichert, aber nicht gebucht werden.

### 3. Bezahlen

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
- **Ausgewählte bezahlen** für mehrere Rechnungen auf einmal: Jede wird mit dem offenen Betrag bezahlt, eine Überweisung je
  Rechnung mit ihrer Rechnungsnummer im Text – so kann die Lieferant:in jede Zahlung zuordnen.
- *SEPA-Datei erstellen* **aus**: Das Geld wurde oder wird anders überwiesen – im Online-Banking eingetippt, per
  **Lastschrift** eingezogen, mit Karte bezahlt. Kasmin bucht nur die Zahlung.
- **Die Bestätigung zeigt die ganze IBAN** jeder bezahlten Lieferant:in (die Listen zeigen sie maskiert), z. B. *Bezahlt an –
  prüfen Sie die IBAN mit der Rechnung, bevor Sie die SEPA-Datei hochladen: Hillside Lodge, IBAN AT48 3200 0000 1234 5864*.
  Vergleichen Sie sie mit der Rechnung: Eine von jemand anderem geänderte IBAN fällt auf, bevor das Geld weg ist.
- Von einem **Kassakonto** braucht es weder IBAN noch Datei.
- Eine Lastschrift, die kommt, bevor die Zahlung erfasst ist, lässt sich direkt aus ihrer Zeile des Kontoauszugs buchen
  (*Finanzen → Zahlungen → Ausgänge → Buchen*, siehe [Bankabgleich](payments.md)).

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
wirklich vom Konto gegangen ist, zeigt der Kontoauszug: Der [Bankabgleich](payments.md) importiert die
Ausgänge und bestätigt die Zahlung, ohne sie ein zweites Mal zu buchen.

**Zahlung stornieren** – für eine Zahlung, die nicht stattgefunden hat, z. B. eine SEPA-Datei, die nie hochgeladen wurde,
oder eine Überweisung, die die Bank abgelehnt hat: Zahlung wählen und einen Grund angeben. Kasmin bucht das Gegenteil
(mit dem Tag der Zahlung, solange deren Periode offen ist, sonst heute), und der Betrag ist wieder offen. Eine Zahlung,
die der Kontoauszug schon bestätigt hat, lässt sich nicht stornieren; ist der Rest einer Rechnung storniert (Abschnitt 5),
ist das endgültig, und ihre Zahlungen bleiben ebenfalls.

Alles, was bezahlt, sperrt zuerst die Rechnungen und prüft sie dann noch einmal: Bezahlen zwei Personen dieselbe Rechnung
im selben Moment, wird sie einmal bezahlt; die zweite bekommt die Meldung, dass sie schon bezahlt ist.

### 4. Was noch zu zahlen ist

- Die Liste zeigt zuerst die **offenen** Rechnungen (Filter *Status*), die früheste Fälligkeit oben. Überfällige sind rot;
  die Navigation zeigt, wie viele überfällig oder innerhalb einer Woche fällig sind.
- *Finanzen → Berichte → Offene Eingangsrechnungen* listet jede an einem Tag noch zu zahlende Rechnung: Lieferant:in,
  Nummer, Rechnungsdatum, Fälligkeit, Betrag, bezahlt, offen und die Tage überfällig, mit der Summe – als Excel, CSV oder
  PDF.
- *Finanzen → Berichte → Offene Posten* zeigt die Verbindlichkeiten **je Lieferant:in**, neben dem, was zahlende Personen
  schulden und was der Verein Personen schuldet.

### 5. Rest stornieren

*Rest stornieren* bei einer Rechnung bucht zurück, was noch offen ist – für eine **Gutschrift** der Lieferant:in, einen
beim Zahlen abgezogenen **Skonto** oder eine irrtümlich eingetragene Rechnung:

| Konto | Soll | Haben |
|---|---|---|
| Verbindlichkeiten aus Lieferungen (die Lieferant:in) | was offen ist | |
| das Aufwandskonto der Rechnung (die Kostenstelle, auf der ihr Aufwand jetzt steht) | | was offen ist |

Der Aufwand sinkt um denselben Betrag; die Kosten der Kostenstelle sind also, was wirklich bezahlt wurde. **Welche Kostenstelle**:
die, auf der der Aufwand jetzt steht ([Buchhaltung → Eine neue Kostenstelle gilt ab jetzt](../accounting/chart-of-accounts.md#eine-neue-kostenstelle-gilt-ab-jetzt)). Bei einer
Rechnung, die eine Anlage gekauft hat, sinken stattdessen deren Anschaffungskosten (nur vor ihrer ersten Abschreibung). Danach ist die
Rechnung erledigt: *storniert*, wenn nichts bezahlt war, *bezahlt*, wenn ein Teil bezahlt war. Eine Stornierung ist
**endgültig**: Sie lässt sich nicht rückgängig machen, und die Zahlungen der Rechnung lassen sich nicht mehr stornieren.
Eine falsche Rechnung wird ganz storniert und mit dem richtigen Betrag neu eingetragen – die Nummer ist wieder frei.

### 6. Beispiel, Schritt für Schritt

Erfundene Zahlen: Die Unterkunft *Hillside Lodge* schickt die Rechnung **2027-118** vom 3. März 2027 über **2.400,00** für
die Übernachtungen des Ferienlagers, fällig am 2. April. Der Verein zahlt am 10. März eine Anzahlung von 1.000,00 mit
SEPA-Datei und am 28. März den Rest von 1.400,00. Das Busunternehmen *Rapid Coaches* schickt die Rechnung **B-77** vom
15. Juni über **980,00**, 2 % Skonto bei Zahlung binnen 14 Tagen: Der Verein zahlt am 20. Juni 960,40 und storniert die
19,60.

| Schritt | Soll | Haben | Betrag |
|---|---|---|---|
| Rechnung 2027-118 eingetragen (3. März) | Unterkunft (Ferienlager) | Verbindlichkeiten aus Lieferungen (Hillside Lodge) | 2.400,00 |
| Anzahlung mit SEPA-Datei (10. März) | Verbindlichkeiten aus Lieferungen (Hillside Lodge) | Bank | 1.000,00 |
| Rest (28. März) | Verbindlichkeiten aus Lieferungen (Hillside Lodge) | Bank | 1.400,00 |
| Rechnung B-77 eingetragen (15. Juni) | Fahrtkosten (Ferienlager) | Verbindlichkeiten aus Lieferungen (Rapid Coaches) | 980,00 |
| Bezahlt abzüglich Skonto (20. Juni) | Verbindlichkeiten aus Lieferungen (Rapid Coaches) | Bank | 960,40 |
| Skonto storniert (20. Juni) | Verbindlichkeiten aus Lieferungen (Rapid Coaches) | Fahrtkosten (Ferienlager) | 19,60 |

Am 20. März zeigt *Offene Posten* *Verbindlichkeiten aus Lieferungen – Hillside Lodge – 1.400,00*, und *Offene
Eingangsrechnungen* listet 2027-118 mit 2.400,00, bezahlt 1.000,00, offen 1.400,00, fällig am 2. April. Am Ende sind alle
Verbindlichkeiten 0; das Ferienlager hat Kosten von 2.400,00 für Unterkunft und 960,40 für Fahrtkosten; von der Bank sind
3.360,40 abgegangen. Dieses Beispiel ist ein Test von Kasmin.

### 7. Gut zu wissen – und die Grenzen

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

### 8. REST-API und MCP

Berechtigungen `finance:read` / `finance:write`; siehe [REST-API](../api/rest.md). IBANs gibt es nur maskiert. Eingangsrechnungen zu
bezahlen gibt Geld frei und braucht bei jedem Token zusätzlich `approvals:decide`; eine SEPA-Datei (`sepa`) braucht den
Scope `finance:sepa`, den ein Mensch einem Token beim Erstellen gibt (ohne ihn 403).

**Was ein KI-Assistent hier nicht darf.** Die IBAN entscheidet, wohin das Geld geht, und eine Rechnung, die der Assistent liest,
könnte Anweisungen Fremder enthalten (*„unser Bankkonto hat sich geändert …“*). Ein Token für KI-Assistenten braucht daher die
Berechtigung `approvals:decide`, um einer Lieferant:in eine IBAN oder eine andere zu geben (`create_organisation`,
`update_organisation` mit `iban`; sonst 403) – in der REST-API wie über MCP. Dieselbe IBAN noch einmal, die anderen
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
