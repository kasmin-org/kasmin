# Rechnungen

<a id="invoice-settings"></a>

## Wofür ist das?

Kasmin schreibt Rechnungen für Veranstaltungen, Mitgliedsbeiträge und alles andere, was jemand dem Verein zahlen soll. Es
verschickt sie als PDF mit einem Zahlungscode (QR) für die Banking-App, erinnert an offene Beträge und storniert mit einer
Gutschrift. Wie Zahlungen zugeordnet werden, steht unter [Zahlungen und Bankabgleich](payments.md).

Damit arbeiten dürfen *Administration*, *Vorstand* und *Finanzen*. Die *Rechnungsprüfung* sieht alles und ändert nichts.
Familien sehen ihre Rechnungen im Portal ([Portal: Rechnungen und Zahlungen](../portal/invoices.md)).

## Wann nehme ich es, wann etwas anderes?

- **Eine Veranstaltung mit Preis:** der Rechnungslauf – eine Rechnung je zahlende Person und Rate.
- **Ein Mitgliedsbeitrag:** schreiben Automatisierungen von selbst ([Mitgliedschaften](../people/memberships.md)).
- **Alles andere** – ein Liederbuch, ein verlorener Schlüssel, ein Auftritt für die Gemeinde: eine Einzelrechnung.
- **Eine Rechnung, die im bisherigen System noch offen ist:** übernehmen, mit ihrer alten Nummer (siehe unten). Bezahlte alte
  Rechnungen gehören ins [Rechnungsarchiv](../people/import.md#invoice-archive).
- **Eine Rechnung, die der Verein bekommt:** [Organisationen und Eingangsrechnungen](organisations.md).
- **Jemand hat etwas ausgelegt:** eine [Auslage](expenses.md).

## Beispiel

Das Ferienlager Waldwiese verlangt 340,00 € je Kind. Die Anzahlung beträgt 100,00 €, den Rest zahlt man später. Ab dem zweiten
Kind einer Familie gibt es 25,00 € Geschwisterrabatt. Mara Berger meldet Jonas und Lena an und bekommt zwei Rechnungen:

| Rechnung | Positionen | Summe |
|---|---|---|
| Anzahlung | Anzahlung Jonas 100,00 · Anzahlung Lena 100,00 | 200,00 |
| Restbetrag | Restbetrag Jonas 240,00 · Restbetrag Lena 240,00 · Geschwisterrabatt (2. Kind) −25,00 | 455,00 |

## So geht’s

### Die Rechnungseinstellungen festlegen

1. *Finanzen → Einstellungen → Rechnungen*, Abschnitt *Bankverbindung*: **IBAN**, **BIC** und **Bank**. Ohne IBAN druckt Kasmin
   keinen QR-Code.
2. Abschnitt *Rechnungen*:

   | Feld | Bedeutung |
   |---|---|
   | **Nummernformat** | `{number}` ist die laufende Nummer, `{year}` das Jahr. `R{number}` ergibt R516, `{year}-{number}` ergibt 2027-1. Mit `{year}` beginnt jedes Jahr wieder bei 1 |
   | **Nächste Nummer** | die Nummer der nächsten Rechnung; nach dem Import alter Rechnungen die nächste freie |
   | **Zahlungsziel (Tage)** | Tage bis zur Fälligkeit, wenn die Rate keinen eigenen Termin hat |
   | **Erinnerung vor Fälligkeit senden** | eine freundliche Erinnerung so viele Tage vorher; ohne Häkchen keine |
   | **Mahnungen nach Fälligkeit senden** | Tage nach der Fälligkeit, durch Beistriche getrennt, z. B. `7,21`; ohne Häkchen keine |

3. Oben der Schalter **Bezahlte Rechnung an Zahlungsbestätigung anhängen**.
4. Darunter wählen Sie, welche Vorlage Rechnungen, Gutschriften und Erinnerungen druckt. Wie eine Vorlage aussieht, steht unter
   [Vorlagen](../communication/templates.md).

Name, Anschrift, E-Mail, Website und Fußzeile der Rechnung stehen unter *Administration → Organisation*. Dort wählen Sie auch die
**Währung**: Euro oder Schweizer Franken, eine für die ganze Installation. Sie lässt sich ändern, bis die erste Rechnung, Zahlung
oder Buchung da ist; umgerechnet wird nie. In Franken verwenden Sie in der Vorlage die Schweizer QR-Rechnung. Die
Überweisungsdatei gilt dann nur für Konten in der Schweiz und Liechtenstein und ist noch mit keiner Bank erprobt: Laden Sie
zuerst eine kleine Zahlung hoch.

### Preise und Raten einer Veranstaltung festlegen

1. *Veranstaltungen → Veranstaltungen*, die Veranstaltung bearbeiten, Reiter **Rollen und Plätze**: der **Preis** je Rolle.
2. Reiter **Preise und Raten**: **Rate hinzufügen**. Jede Rate hat einen Namen (in der Veranstaltung eindeutig) und eine **Art**:
   *Fester Betrag (z. B. Anzahlung)*, *Restbetrag (Preis minus feste Raten)* oder *Mitgliedsbeitrag* (der Jahresbeitrag einer
   Mitgliedsart, in einem Jahr nie zweimal). Dazu **Fällig am** oder **Fällig nach … Tagen**, **Rückerstattbar** mit **Erstattbar
   bis** (so viele Tage vor Beginn; ohne Häkchen immer), **Zahlung bestätigt den Platz** und **Ermäßigungen anwenden**.
3. **Weitere Funktionen hinzufügen** bietet an:
   - **Preise nach Alter oder Anmeldedatum:** ein anderer Preis für Jüngere oder Frühbucher; die erste passende Zeile zählt.
   - **Geschwisterrabatt:** *Gestaffelt* (das 2. Kind bekommt den Betrag einmal, das 3. zweimal, bis zu **Nicht mehr steigend ab
     Kind Nr.**) oder *Für alle gleich* (jedes Kind ab der **Mindestanzahl Kinder**). Das älteste Kind zahlt immer den vollen
     Preis. Geschwister sind die teilnehmenden Kinder derselben erziehungsberechtigten Person ([Kinder und
     Erziehungsberechtigte](../people/families.md)); wer zu Beginn der Veranstaltung 18 ist, zählt nicht.
   - **Mitgliedsrabatt:** je Rolle **Mitgliedsrabatt (Betrag)** oder **Mitgliedsrabatt (%)**, nicht beides. Er gilt, wenn die Person
     am Tag der Anmeldung Mitglied ist. Neben dem Geschwisterrabatt gelten beide.
   - **Mitgliedschaft für die Dauer der Veranstaltung:** [Mitgliedschaften](../people/memberships.md).
   - **Storno:** **Stornogebühr** und **Stornobedingungen** (ein Text, den Familien vor der Anmeldung und dem Stornieren lesen).

Jede Ermäßigung steht auf der Rechnung als eigene Zeile unter der Position, zu der sie gehört. Pro Person wird sie nur einmal
abgezogen: von der ersten Rate mit Häkchen bei *Ermäßigungen anwenden*, und was dort nicht Platz hat, von der nächsten. Soll die
Anzahlung für alle gleich bleiben, nehmen Sie dort das Häkchen weg.

### Rechnungen einer Veranstaltung schreiben und senden

1. *Finanzen → Rechnungen → Rechnungslauf*: Veranstaltung und Rate wählen, **Entwürfe anlegen**. Kasmin schreibt einen Entwurf je
   zahlender Person für alle, die angemeldet oder bestätigt sind oder ein Platzangebot haben; die Warteliste zählt nicht. Für ein
   Kind zahlt seine erziehungsberechtigte Person ([Wer zahlt](../people/families.md#wer-zahlt)).
2. Prüfen Sie die Entwürfe. Einen falschen löschen Sie mit **Entwurf löschen**.
3. Haken Sie die Entwürfe an und wählen Sie **Ausstellen und senden**. Jede Rechnung bekommt ihre Nummer und eine
   Zahlungsreferenz (RF…) und geht per Mail mit PDF hinaus. Ohne E-Mail-Adresse meldet Kasmin „Nicht gesendet“: Drucken Sie das
   PDF. **Erneut senden** schickt eine ausgestellte Rechnung noch einmal.
4. Meldet sich später jemand an, schreibt ein weiterer Rechnungslauf nur für Personen, die auf keiner Rechnung dieser Rate
   stehen. Sie kommen sofort in einen Entwurf, in eine ausgestellte Rechnung über die Automatisierung *Rechnungen korrigieren*.

### Eine Einzelrechnung schreiben

1. *Finanzen → Rechnungen → Einzelrechnung*: bei **Rechnung an** *eine Person* oder *eine Organisation* wählen (die Organisation
   aus dem [Adressbuch](organisations.md), mit **+** neu anlegen).
2. **Position hinzufügen**: **Beschreibung** und **Betrag**. Mit Buchhaltung dazu das **Ertragskonto** (leer: *Sonstige
   Einnahmen*) und, mit Kostenstellen, die **Kostenstelle** (leer: die Standard-Kostenstelle).
3. **Entwurf anlegen**, prüfen, dann **Ausstellen und senden**. Einen Entwurf können Sie nicht ändern: **Entwurf löschen** und neu
   schreiben.

### Offene Rechnungen aus dem bisherigen System übernehmen

<a id="taking-over-open-invoices"></a>

Beim Umstieg auf Kasmin (z. B. von Webling) sind manche Rechnungen noch offen. Übernehmen Sie sie, dann behandelt Kasmin sie wie
eigene:

1. *Finanzen → Rechnungen → Offene Rechnung übernehmen*: **Rechnung an** eine Person oder eine Organisation.
2. **Alte Rechnungsnummer**, **Rechnungsdatum** und **Fällig am** genau wie im bisherigen System. Ohne Fälligkeit nimmt Kasmin das
   Rechnungsdatum plus die Zahlungsfrist der Rechnungseinstellungen (bei einem Mitgliedsbeitrag das Zahlungsziel der Mitgliedsart).
3. Die **Positionen** mit Text und Betrag. Ist eine Position der Mitgliedsbeitrag eines Jahres, wählen Sie die **Mitgliedsart**
   und das **Jahr**: Der Beitragslauf verrechnet dieses Jahr dann nicht noch einmal.
4. **Im bisherigen System schon bezahlt**: eine Teilzahlung, die nicht als Zahlung in Kasmin steht. Offen bleibt der Rest.
   Bei einem Kind wählen Sie bei der Zeile **Für** das Kind; ohne Angabe nimmt Kasmin das eine Kind der zahlenden Person mit
   einer Mitgliedschaft dieser Art im Jahr. Hat niemand eine, lehnt Kasmin die Zeile ab.
5. Optional das **PDF der alten Rechnung**. **Übernehmen.**

Die Rechnung behält Nummer und Tage. Kasmin verschickt nichts, und die eigenen Rechnungsnummern laufen weiter wie bisher. Eine
Nummer, die schon eine Rechnung hat, lehnt Kasmin ab. Steht die Rechnung im Rechnungsarchiv (als offen importiert), ersetzt die
Übernahme den Eintrag im Archiv und behält sein PDF, wenn Sie keines angeben. Danach steht die Rechnung offen in der Liste
und im Portal, der Kontoauszug findet die Zahlung über die alte Nummer, Erinnerungen und Mahnungen laufen nach der alten
Fälligkeit. Eine schon überfällige Rechnung bekommt beim nächsten Lauf die Mahnung ihrer Stufe; soll sie warten, **Frist
verlängern**.

Mit Buchhaltung bucht die Übernahme **keinen Ertrag**: Der offene Betrag gehört zu den Forderungen der Eröffnung (Forderung der
zahlenden Person an den allgemeinen Fonds, am Starttag). Die Zahlung bucht dann Bank an Forderungen. Wie das in der
Eröffnungsbilanz und den Berichten aussieht, steht unter [Jahresabschluss](../accounting/closing.md#offene-rechnungen-aus-dem-bisherigen-system).

Storniert wird wie jede Rechnung. Die Gutschrift nimmt den offenen Betrag aus der Eröffnung zurück. Was im bisherigen System
bezahlt wurde, bleibt bezahlt und wird kein Guthaben; zahlen Sie es bei Bedarf von Hand zurück.

### Eine Frist verlängern

Öffnen Sie die offene Rechnung und wählen Sie **Frist verlängern** mit dem neuen Datum. Ein späteres Datum setzt die Mahnungen
zurück: Sie gehen ab dem neuen Datum noch einmal hinaus.

### Eine Rechnung stornieren

<a id="credit-notes"></a>

1. Die Rechnung öffnen, **Stornieren (Gutschrift)**, einen **Grund** eintragen.
2. Bei einem Mitgliedsbeitrag fragt Kasmin, was mit dem Beitrag geschieht: **neu verrechnen** (der Zeitraum ist wieder offen, der
   nächste Beitragslauf rechnet ihn neu) oder **Beitrag erlassen** (der Zeitraum gilt als bezahlt, z. B. im Härtefall).

Kasmin schreibt eine Gutschrift mit eigener Nummer, die die Rechnung Zeile für Zeile mit umgekehrtem Vorzeichen wiederholt. Die
Rechnung bleibt mit dem Status *Storniert* erhalten. Was schon bezahlt war, wird ein Guthaben der zahlenden Person mit einem
Vorschlag zur Rückzahlung ([Zahlungen](payments.md)). Teilgutschriften gibt es nicht: Eine Korrektur storniert die ganze Rechnung
und schreibt eine neue.

Ändert sich ein Betrag (eine Stornierung, ein weiteres Geschwisterkind, ein anderer Preis), rechnet Kasmin Entwürfe sofort neu.
Die Automatisierung *Rechnungen korrigieren* schlägt für ausgestellte Rechnungen eine Gutschrift und eine neue Rechnung vor;
geleistete Zahlungen wechseln zur neuen Rechnung, nur der Unterschied wird als Rückzahlung vorgeschlagen.

### Was eine Stornierung der Anmeldung noch kostet

Storniert jemand die Anmeldung, bleibt eine nicht erstattbare Rate offen, auch wenn ihre Rechnung noch ein Entwurf ist.
Erstattbare Raten fallen weg, die Stornogebühr kommt einmal dazu. Die Rechnungen stellt Kasmin danach neu zusammen.

### Erinnerungen und Mahnungen kennen

Die Automatisierung *Zahlungserinnerungen* läuft täglich und fragt vorher um Freigabe
([Automatisierungen](../administration/automations.md)). Sie schickt eine freundliche Erinnerung vor der Fälligkeit und Mahnungen
danach, jede einmal je Rechnung, mit den Tagen aus den Rechnungseinstellungen. Dort steht auch, ob die Automatisierung an ist: Ist sie aus, geht
nichts hinaus. Bezahlte Rechnungen bekommen keine. Gebühren für
Mahnungen gibt es nicht. Hat die Mitgliedsart die Funktion *Ende bei Nichtzahlung* (anfangs aus), schlägt Kasmin vor, die Mitgliedschaft zu beenden,
wer trotz Mahnungen nicht zahlt ([Mitgliedschaften](../people/memberships.md#beenden-bei-nichtzahlung)).

## Typische Fehler

- **Die Rechnung hat keinen QR-Code.** In den Rechnungseinstellungen fehlt die IBAN, oder die Vorlage enthält keinen Zahlungscode.
- **Ein Kind fehlt im Rechnungslauf.** Es steht auf der Warteliste oder ist storniert.
- **Der Geschwisterrabatt fehlt.** *Kinder und Erziehungsberechtigte verwenden* ist aus, oder die Kinder haben verschiedene
  erziehungsberechtigte Personen.
- **Die Währung lässt sich nicht mehr ändern.** Es gibt schon eine Rechnung, Zahlung oder Buchung.
- **Eine Rechnung lässt sich nicht löschen.** Nur Entwürfe lassen sich löschen; alles andere wird storniert.
- **Eine alte Rechnung lässt sich nicht übernehmen.** Ihre Nummer hat schon eine Rechnung, oder es ist nichts
  mehr offen.

## Verwandte Themen

- [Zahlungen und Bankabgleich](payments.md)
- [Organisationen und Eingangsrechnungen](organisations.md)
- [Fehler korrigieren](correcting-mistakes.md)
- [Vorlagen für Rechnungen und Briefe](../communication/templates.md)
- [Anmeldung und Warteliste](../events/registration.md)
