# Adressbuch: Organisationen als Kund:innen und Lieferant:innen

Nicht jede, die dem Verein etwas zahlt oder ihm eine Rechnung schickt, ist eine Person. Eine Firma bucht den Reitverein für
ihr Sommerfest, ein Veranstalter zahlt den Chor für ein Konzert, die Gemeinde zahlt das Kinderprogramm beim Stadtfest – und
das Lagerhaus, das Busunternehmen und das Geschäft für Zelte schicken Rechnungen. Kasmin führt sie alle in **einem
Adressbuch** der Organisationen (seit 0.37; vorher hatten die Lieferant:innen der Eingangsrechnungen eine eigene Liste).

Ein Eintrag im Adressbuch ist

- **Kund:in**: bekommt Rechnungen und Gutschriften des Vereins (diese Seite),
- **Lieferant:in**: schickt dem Verein Rechnungen – siehe [Eingangsrechnungen](supplier-invoices.md),
- oder **beides**: Die Gemeinde, die dem Verein ihren Saal vermietet (Lieferantin) und den Auftritt beim Stadtfest bezahlt
  (Kundin), ist ein Eintrag mit einem Namen, einer Anschrift und einer UID-Nummer.

Wer es nutzen kann: *Buchhaltung → Rechnungen → Lieferant:innen & Organisationen* für die Rollen mit dem Recht *Finanzen* (*Administration*, *Vorstand*,
*Finanzen*); die *Rechnungsprüfung* sieht es und ändert nichts. Das Adressbuch gehört zur Rechnungsstellung: Es gibt es auch,
solange *Buchhaltung verwenden* ausgeschaltet ist (nur Eingangsrechnungen brauchen die Buchhaltung).

## 1. Ein Eintrag im Adressbuch

*Buchhaltung → Rechnungen → Lieferant:innen & Organisationen → Neue Organisation* (oder direkt im Formular einer Einzelrechnung oder einer Eingangsrechnung, mit
dem *+* neben dem Feld):

| Feld | Bedeutung |
|---|---|
| Name | eindeutig (ohne Rücksicht auf Groß- und Kleinschreibung); REST und MCP nennen eine Organisation damit. Auf Rechnungen und Kuverts ist er die erste Zeile |
| Kund:in / Lieferant:in | mindestens eines der beiden. Eine Organisation, die eine Rechnung bekommt, wird von selbst Kund:in, eine, die eine Eingangsrechnung schickt, Lieferant:in |
| Ansprechperson | steht auf Rechnungen und Briefen unter dem Namen als *z. H. Robin Clerk*, und die Mail beginnt mit *Guten Tag Robin Clerk,* (ohne: *Guten Tag,*) |
| Anschrift | mehrere Zeilen, wie auf dem Kuvert: Straße, Postleitzahl und Ort, bei anderen Ländern das Land in der letzten Zeile |
| E-Mail | dorthin gehen Rechnungen, Mahnungen und Zahlungsbestätigungen |
| Rechnungen per Post | sie kommen stattdessen unter *Kommunikation → Zu drucken* (ein Brief fürs Fensterkuvert, siehe [Briefe](letters.md)). Ohne E-Mail-Adresse kommen sie immer dorthin |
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
Team. Sie haben ein Portal, bekommen Aussendungen, stehen in Listen und Statistiken, werden auf Dubletten geprüft und auf
Wunsch anonymisiert. Eine Gemeinde oder eine Firma ist nichts davon – als Person angelegt, stünde sie in Verteilerlisten,
verfälschte die Statistik und bräuchte Felder, die Personen nicht haben (eine UID-Nummer, eine Ansprechperson statt Vor- und
Nachname). Darum ist das Adressbuch getrennt, und darum dient ein Eintrag zugleich als Kund:in und Lieferant:in.

## 2. Rechnungen und Gutschriften an eine Organisation

*Buchhaltung → Rechnungen → Einzelrechnung*, *Rechnung an: eine Organisation*, dann die Organisation und die Positionen – wie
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

**Mahnungen und Zahlungsbestätigungen** gehen ebenfalls an die Organisation (an ihre E-Mail-Adresse oder per Post); eine
Mahngebühr ist eine Rechnung an die Organisation.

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
- Eine **getippte Buchung** nennt auf *Forderungen* und *Guthaben* eine Organisation statt einer Person (*Buchhaltung →
  Buchungen → Buchung erfassen → Einfache Buchung* bietet dort das Feld an; REST `lines.*.organisation`, MCP `create_booking`) – z. B. für das, was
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

**Geändert in 0.37 (BREAKING):** `GET|POST /accounting/suppliers`, `PATCH|DELETE /accounting/suppliers/{supplier}` und die
MCP-Werkzeuge `list_suppliers`, `create_supplier`, `update_supplier`, `delete_supplier` gibt es nicht mehr – verwenden Sie die
Endpunkte und Werkzeuge des Adressbuchs. `POST /organisations` braucht `is_supplier` oder `is_customer`. Das Update hat jede
bisherige Lieferant:in zu einer Organisation gemacht, die Lieferant:in ist (gleiche Nummer, Name, IBAN und Kundennummer);
Eingangsrechnungen, ihre Zahlungen und Buchungen behalten sie.

## 5. Grenzen

- Eine Organisation hat eine Anschrift und eine E-Mail-Adresse; eine zweite Stelle (Buchhaltung) kommt in die Notiz.
- Umsatzsteuer wird nicht berechnet: Kasmin stellt Rechnungen ohne Umsatzsteuer aus (Vereine sind meist befreit). Die
  UID-Nummer der Empfänger:in steht für Rechnungen, die sie brauchen, darauf; die Umsatzsteuer ist ein Fernziel.
- Rechnungsläufe von Veranstaltungen gehen immer an Personen (die zahlende Person jeder Teilnahme); eine Organisation, die für
  mehrere Teilnehmende zahlt, bekommt eine Einzelrechnung.
