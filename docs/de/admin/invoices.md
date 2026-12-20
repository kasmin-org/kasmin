# Rechnungen und Zahlungen

Kasmin erstellt eine Rechnung pro zahlender Person und Rate, sendet sie als PDF mit einem QR-Code für Banking-Apps, importiert Kontoauszüge,
ordnet Zahlungen zu und sendet Erinnerungen und Zahlungsbestätigungen. Sobald die Buchhaltung begonnen hat, werden
Rechnungen, Zahlungen und Rückzahlungen darin von selbst gebucht (Abschnitt 7).

Wer damit arbeiten kann: die Rollen *Administration*, *Vorstand* und *Finanzen*; die *Rechnungsprüfung* kann alles ansehen, aber
nichts ändern. Im Portal sieht jede Person die Rechnungen, die sie zahlt.

## 1. Daten der Organisation

<a id="invoice-settings"></a>

*Finanzen → Einstellungen → Rechnungen*:

| Einstellung | Bedeutung |
|---|---|
| Name, Anschrift, E-Mail, Website | stehen auf jeder Rechnung |
| Fußzeile (Impressum) | z. B. Registernummer, Sitz, Kontakt – klein gedruckt am Ende jeder Rechnung |
| IBAN, BIC, Bank | Bankverbindung für Überweisungen; die IBAN wird geprüft. Ohne IBAN wird kein QR-Code gedruckt |
| Nummernformat | `{number}` = laufende Nummer, `{year}` = Jahr, z. B. `R{number}` → R516 oder `{year}-{number}` → 2027-516 |
| Nächste Nummer | die nächste Rechnung bekommt diese Nummer. Nach dem Import alter Rechnungen stellen Sie hier die nächste freie Nummer ein |
| Eigene Nummern pro Jahr | die Nummern beginnen jedes Jahr mit 1; das Nummernformat braucht dann `{year}` |
| Zahlungsziel | Tage, bis eine Rechnung fällig ist, wenn die Rate kein eigenes Fälligkeitsdatum hat |
| Erinnerung vor Fälligkeit | eine freundliche Erinnerung so viele Tage vor der Fälligkeit (Voreinstellung 3, 0 = keine) |
| Mahnungen nach … Tagen | Mahnungen nach der Fälligkeit, durch Beistriche getrennt (Voreinstellung `7,21`) |
| Mahnspesen | optional, standardmäßig aus: ein Betrag pro Mahnung nach der Fälligkeit, durch Strichpunkte getrennt in derselben Reihenfolge, z. B. `0;5` = keine Spesen für die erste, 5 € für die zweite Mahnung |
| Bezahlte Rechnung anhängen | die Zahlungsbestätigung enthält die Rechnung mit dem Vermerk „bezahlt“ |
| Vorlagen für Rechnungen und Briefe | welche Vorlage Rechnungen, Mitgliedsbeiträge, Rechnungen von Veranstaltungen, Zahlungserinnerungen, Gutschriften und Briefe druckt – siehe [Vorlagen](templates.md#8-welche-vorlage-druckt-was) |

**Wie die Rechnung aussieht**, ist eine Vorlage (*Finanzen → Einstellungen → Vorlagen*): Briefkopf, Adresse,
Posten, Zahlungshinweis, GiroCode, eine Schweizer QR-Rechnung oder der Inhalt eines vorgedruckten österreichischen
Zahlscheins, mit Live-Vorschau beim Bearbeiten.
Einzelheiten: [Vorlagen für Rechnungen und Briefe](templates.md).

### Die Währung

*Administration → Organisation → Währung*: **Euro** oder **Schweizer Franken**, eine für die ganze Installation. Beim Land Schweiz oder
Liechtenstein schlägt Kasmin Franken vor. Sie lässt sich ändern, bis die erste Rechnung, Zahlung oder Buchung da ist; umgerechnet wird
nie, und Beträge in einer zweiten Währung gibt es nicht.

| | Euro | Schweizer Franken |
|---|---|---|
| Schreibweise | `1.234,50 €` | `CHF 1’234.50` |
| Rechnung bezahlen | GiroCode, Schweizer QR-Rechnung, österreichischer Zahlschein | Schweizer QR-Rechnung – nehmen Sie diesen Block in die [Vorlage](templates.md) |
| Überweisungsdatei fürs Online-Banking | SEPA (pain.001) | Inlandszahlung der Swiss Payment Standards (pain.001, Zahlungsart D) |

**Die Überweisungsdatei in Franken** geht nur auf Konten in der Schweiz und in Liechtenstein. Lieferant:innen mit QR-IBAN brauchen die
Referenz ihrer QR-Rechnung, die Kasmin nicht kennt: Scannen Sie die Rechnung im Online-Banking, und erfassen Sie die Zahlung als bereits
überwiesen. Kasmin nennt in beiden Fällen, wen es betrifft, und bucht nichts. Die Datei ist nach der Richtlinie der SIX gebaut (Version
2.3, gültig seit November 2026) und noch mit keiner Bank erprobt – laden Sie zuerst eine einzelne kleine Zahlung hoch.

## 2. Preise, Ratenplan und Ermäßigungen (pro Veranstaltung)

*Veranstaltungen → Veranstaltung bearbeiten*:

- **Preis pro Rolle** (z. B. Kind, Nachwuchs-Betreuung, Visionssuchende – Rollen haben freie Namen, siehe
  [Teilnehmerrollen](participant-roles.md)) im Reiter *Rollen und Plätze*.
  Wer weniger zahlt, z. B. die Nachwuchs-Betreuung, bekommt eine Rolle mit niedrigerem Preis.
- **Ratenplan** (Reiter *Preise und Raten*): beliebig viele Raten, jede mit einem Namen, der innerhalb der
  Veranstaltung eindeutig ist, und entweder ein **fester Betrag** (z. B. Anzahlung 100 €) oder der **Restbetrag** (Preis minus alle
  festen Raten). Jede
  Rate hat ein festes Fälligkeitsdatum oder „Fällig nach … Tagen“, kann als erstattbar markiert werden und hat den Schalter
  *Ermäßigungen anwenden*. Eine Ermäßigung wird je Person nur einmal abgezogen: von der ersten Rate mit diesem Häkchen, und was dort
  nicht Platz hat, von der nächsten (Rabatt 25 €, Anzahlung 10 €: 10 € bei der Anzahlung, 15 € beim Restbetrag). Soll die Anzahlung
  für alle gleich bleiben, nehmen Sie das Häkchen dort weg.
- **Geschwisterrabatt** (*Weitere Funktionen hinzufügen → Geschwisterrabatt*):
  - *Gestaffelt*: Das 2. Kind bekommt den Betrag einmal, das 3. Kind zweimal und so weiter, bis zur **Obergrenze** (z. B. Obergrenze 3:
    Ab dem 3. Kind bleibt der Rabatt beim doppelten Betrag).
  - *Für alle gleich*: Jedes Kind bekommt den Betrag, sobald mindestens die Mindestanzahl Kinder teilnimmt.
  - Das **älteste Kind** ist immer das erste und zahlt bei *Gestaffelt* den vollen Preis.
  - Es zählt, wen Erziehungsberechtigte anmelden (*Anmeldung durch* der Rolle): Kinder und z. B. die Nachwuchs-Betreuung, nicht das
    Team und nicht, wer sich selbst anmeldet.

  Geschwister sind die Kinder derselben erziehungsberechtigten Person – die [Familie](families.md) –, die teilnehmen (siehe das
  Beispiel unter [Kinder und ihre erziehungsberechtigte Person](families.md#beispiel-eine-erziehungsberechtigte-person-drei-kinder));
  Kinder verschiedener erziehungsberechtigter Personen sind keine Geschwister. Wer sich selbst angemeldet hat oder das Alter
  erreicht hat, mit dem Erziehungsberechtigungen enden, ist kein Geschwisterkind. Solange *Kinder und Erziehungsberechtigte
  verwenden* aus ist, gibt es keinen Geschwisterrabatt.
- **Erinnerung … Tage vor Fälligkeit** pro Veranstaltung (optional, sonst die globale Einstellung).

Beispiel: Preis 420 €, Anzahlung 100 € (ohne Ermäßigungen), Restbetrag = 320 €, gestaffelt 25 € mit Obergrenze 3. Drei Geschwister zahlen
Anzahlungen von 3 × 100 € und Restbeträge von 320 €, 295 € und 270 €. Mit einer Nachwuchs-Betreuung (Preis der Rolle 270 €) als
ältestem Kind:

```
                                      Preis  Anzahlung  Restbetrag  Geschwisterrabatt  zu zahlen (Rest)
 Ann, 15, Nachwuchs-Betreuung (1.)     270      100        170               –                   170
 Ben, 12, Kind (2.)                    420      100        320             −25                   295
 Cat, 10, Kind (3.)                    420      100        320             −50                   270
```

Auf der Rechnung ist jede Ermäßigung eine **eigene Position** unter der Zeile, zu der sie gehört – z. B. *Restbetrag Ben 320,00* und
darunter *Geschwisterrabatt (2. Kind) −25,00* –, so muss niemand den Betrag nachrechnen, und die Statistik zählt die Ermäßigungen
nach Art.

- **Preise nach Alter oder Anmeldedatum**: z. B. ein niedrigerer Preis für jüngere Kinder, ein Frühbucherpreis bis zu einem Datum oder ein höherer
  Preis ab einem Datum. Die erste passende Zeile zählt; sonst der Preis der Rolle.
- **Ermäßigter Platz**: In der Liste der Teilnehmenden legt *Ermäßigter Platz* den Gesamtpreis einer Person fest (0 = gratis), mit einem
  Grund. Preis und Grund können nur Finanzrollen eintragen und sehen; ein ermäßigter Platz bekommt keinen Geschwisterrabatt.
- **Mitgliedsbeitrag als Rate**: Die Art *Mitgliedsbeitrag* verwendet den Jahresbeitrag einer Mitgliedsart (nur Arten für ein
  Kalenderjahr); er wird in einem Jahr nicht zweimal verrechnet.
- **Mitgliedschaft für die Dauer der Veranstaltung**: je Rolle werden Nicht-Mitglieder für die Dauer Mitglied; der Beitrag steht
  als eigene Zeile auf der Rechnung der ersten Rate, im Preis enthalten oder zusätzlich – siehe
  [Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md#der-beitrag-auf-der-rechnung).
- **Mitgliedsrabatt** je Rolle, siehe unten.
- **Storno** (*Weitere Funktionen hinzufügen → Storno*): die Gebühr und die Bedingungen, die man vor dem Anmelden und dem Stornieren liest.
- **Nach Zahlung** (pro Rate): den Platz bestätigen, die Person zu einer Gruppe hinzufügen, die Person aus einer Gruppe entfernen.

### Mitgliedsrabatt

Je Rolle einer Veranstaltung (*Preise und Raten → Weitere Funktionen hinzufügen → Mitgliedsrabatt*) **Mitgliedsrabatt (Betrag)** oder **Mitgliedsrabatt (%)** – eines davon, nicht
beides. Er gilt für alle, die **am Tag der Anmeldung eine laufende Mitgliedschaft** haben (das Anmeldedatum in der
Liste der Teilnehmenden): nicht für Personen, die nur für die Dauer einer Veranstaltung Mitglied sind, und nicht für wer erst
nach der Anmeldung Mitglied wird.

- **Betrag**: z. B. 20,00. **Prozent**: vom Preis der Person (dem Preis der Rolle oder dem passenden Preis nach Alter oder Datum),
  auf den Cent gerundet – 10 % von 420,00 sind 42,00.
- Er gilt für **dieselben Raten wie die anderen Ermäßigungen** (*Ermäßigungen anwenden*), insgesamt einmal, nie mehr, als von
  der Rate übrig ist, und nicht für einen ermäßigten Platz (dessen Preis von Hand festgelegt ist).
- **Zusammen mit dem Geschwisterrabatt gelten beide**, jeder als **eigene Position** unter der Zeile, der
  Mitgliedsrabatt nach der anderen. Im Rechnungslauf, bei Korrekturen und in Gutschriften (mit umgekehrtem Vorzeichen) gleich.
- Gebucht wird er wie die anderen Ermäßigungen: der Ertrag vor den Ermäßigungen, die Ermäßigung auf das Konto *Gewährte
  Ermäßigungen*, auf der Kostenstelle der Zeile. Die Statistik zählt ihn als *Mitgliedsrabatt*.

```
Visionssuchende: Preis 450,00, Anzahlung 100,00 (ohne Ermäßigungen), Restbetrag = der Rest, Mitgliedsrabatt 20,00
  Sky (Mitglied seit 2026)           Rain (kein Mitglied)
  Restbetrag – Sky Ash ... 350,00    Restbetrag – Rain Ash .. 350,00
  Mitgliedsrabatt ....... −20,00
                           ──────                            ──────
                           330,00                            350,00

Ferienlager, Kinder: Preis 420,00, Anzahlung 100,00, Restbetrag = 320,00, Geschwisterrabatt gestaffelt 25,00, Mitgliedsrabatt 10 %
  Restbetrag – Ann Ash .................. 320,00     (erstes Kind, kein Mitglied)
  Restbetrag – Ben Ash .................. 320,00     (zweites Kind, Mitglied)
  Geschwisterrabatt (2. Kind) ........ −25,00
  Mitgliedsrabatt (10 %) ................ −42,00
                                          ──────
  Summe der Rechnung                      573,00
```

REST/MCP: `member_discount` (Betrag) und `member_discount_percent` je Rolle einer Veranstaltung (beides angegeben: 422);
Rechnungszeilen zeigen `member_discount`, `member_discount_label` und `gross` (vor allen Ermäßigungen); `GET /statistics` zählt
`discounts.member`.

### Stornobedingungen

Pro Veranstaltung: Stornobedingungen (ein Text) und eine Stornogebühr; pro Rate: erstattbar oder nicht,
und bis wie viele Tage vor dem Beginn. Erziehungsberechtigte sehen, was heute gilt, **bevor** sie im Portal
stornieren. Administratorinnen und Administratoren stornieren in der Liste der Teilnehmenden und geben einen Grund an. Die Stornogebühr wird einmal
verrechnet, wenn eine erstattbare Rate erstattet wird.

### Mitgliedsbeiträge je Zeitraum

*Personen → Mitgliedsarten* enthält den Namen (eindeutig), den Beitrag und sein **Intervall** pro Art: monatlich, vierteljährlich,
halbjährlich oder jährlich. Jeder Zeitraum bekommt eine eigene Rechnung pro zahlender
Person (für ein Kind seine erziehungsberechtigte Person, sonst das Mitglied); Beiträge, die schon als Rate einer Veranstaltung
desselben Jahres verrechnet wurden, werden übersprungen, und kein Tag wird doppelt verrechnet. Zwei Automatisierungen erstellen sie
([Mitgliedschaften](memberships.md#mitgliedsarten-und-beiträge)):

| Automatisierung | Was | Auslöser und Modus |
|---|---|---|
| *Mitgliedsbeiträge* | die Jahresbeiträge eines gewählten Jahres (Einstellung *Jahr*), z. B. im Jänner oder im Herbst als Vorauszahlung | per Schaltfläche · Freigabe |
| *Mitgliedsbeiträge je Zeitraum* | die Zeiträume der Arten, die selbst verrechnen, am 1. des Zeitraums oder einige Tage vorher | täglich 06:30 · Freigabe (aktiv) |
| *Rechnung Beitrittsgebühr* | die Beitrittsgebühr (ihre erste Rate) sofort beim Eintritt | neue Mitgliedschaft · automatisch (aktiv) |

**Fälligkeit:** das Zahlungsziel der Art – *Zahlungsziel Mitgliedsbeitrag* oder *Zahlungsziel Beitrittsgebühr*, vorbelegt aus
*Zahlungsziel (Tage)* oben; leer = diese Einstellung. Erinnerungen und Mahnungen rechnen ab dieser Fälligkeit wie bei jeder Rechnung
(Abschnitt 5). Beispiel: Monatsbeitrag, am 27. Februar für März verrechnet, Zahlungsziel 14 Tage → fällig am 13. März; die erste
Mahnung danach folgt der Einstellung *Mahnungen nach … Tagen*.

```text
 27. Feb  Rechnung „Mitgliedsbeitrag März 2027“   ausgestellt, versendet   fällig 13. März (Zahlungsziel 14 Tage)
 13. Mär  Fälligkeit
 20. Mär  Mahnung 1 (7 Tage danach)               Zahlungserinnerungen (Freigabe)
 03. Apr  Mahnung 2 (21 Tage danach)
```

## 3. Rechnungslauf

*Finanzen → Rechnungen → Rechnungslauf*: Wählen Sie die Veranstaltung und die Rate. Kasmin erstellt einen **Entwurf** pro zahlender
Person (alle Teilnehmenden, die angemeldet oder bestätigt sind oder ein Platzangebot haben; Einträge auf der Warteliste werden nicht
verrechnet): alles, wofür diese Person bei der Rate zahlt – alle Kinder, für die sie zahlt, und die eigene Anmeldung, wenn sie selbst
teilnimmt. Eine Rechnung wird nie auf mehrere Personen aufgeteilt. Für ein Kind zahlt seine erziehungsberechtigte Person (siehe
[Wer zahlt](families.md#wer-zahlt)); wer sich selbst angemeldet hat oder das Alter erreicht hat, mit dem
Erziehungsberechtigungen enden, zahlt selbst. Die Rechnung trägt Name und Adresse der zahlenden Person. Ein weiterer Lauf ergänzt nur
Teilnehmende, die für diese Rate noch auf keiner Rechnung stehen; hat die zahlende Person schon eine, kommen sie dazu – in einen
Entwurf sofort, in eine ausgestellte Rechnung über *Rechnungen korrigieren* (siehe Abschnitt 5).

Prüfen Sie die Entwürfe (Positionen, Ermäßigungen), wählen Sie sie dann aus und verwenden Sie **Ausstellen und senden**: Jede Rechnung bekommt ihre Nummer und
eine **strukturierte Zahlungsreferenz** (RF-Referenz, ISO 11649, z. B. `RF32R2`) und wird mit der Vorlage
*Rechnung* und dem PDF im Anhang gesendet. Entwürfe können noch gelöscht werden; ausgestellte Rechnungen nicht – sie werden storniert.

Das PDF enthält bei Rechnungen in Euro einen **EPC-QR-Code** („GiroCode“/„Zahlen mit Code“): Banking-Apps füllen Empfänger,
IBAN, Betrag und Referenz automatisch aus. Die [Vorlage](templates.md#7-zahlungscodes) legt fest, wo er
steht (oder ob stattdessen eine Schweizer QR-Rechnung gedruckt wird).

### Einzelrechnungen

Für alles, was keine Rate einer Veranstaltung ist – ein Liederbuch, ein verlorener Schlüssel, Zelte, die eine andere Gruppe
ausborgt –, schreibt *Finanzen → Rechnungen → Einzelrechnung* einen **Entwurf** für eine Person – oder, mit *Rechnung an: eine
Organisation*, für eine Firma, einen Veranstalter oder eine Gemeinde aus dem [Adressbuch](organisations.md) –: die
Empfängerin bzw. den Empfänger und beliebig viele Positionen mit Beschreibung und Betrag. Prüfen Sie ihn und verwenden Sie dann
*Ausstellen und senden* wie bei jeder anderen Rechnung. Dasselbe geht über REST (`POST /invoices` mit `payer` oder `organisation`)
und MCP (`create_invoice`).

Jede Position sagt außerdem, **worauf sie gebucht wird** (Abschnitt 7):

| Feld | Vorgeschlagen | Bedeutung |
|---|---|---|
| **Ertragskonto** | *Sonstige Einnahmen* | das Ertragskonto der Position: jedes aktive Ertragskonto außer *Gewährte Ermäßigungen* (z. B. *Spenden* oder ein eigenes Konto *Verkauf*) |
| **Kostenstelle** – nur solange *Kostenstellen verwenden* eingeschaltet ist | die Standard-Kostenstelle des Ertragskontos, sonst die Standard-Kostenstelle | wofür die Position gebucht wird |

Ein leer gelassenes Feld bedeutet den Vorschlag.

Die vorgeschlagene Kostenstelle **folgt dem Ertragskonto**, solange Sie keine andere gewählt haben: Wählen Sie ein Ertragskonto mit
eigener Standard-Kostenstelle, wird diese vorgeschlagen; eine selbst gewählte Kostenstelle bleibt, wenn Sie das Konto ändern. Der
Entwurf zeigt unter jeder Position, worauf sie gebucht wird (*Gebucht auf Verkauf · Ferienlager*); das PDF für die zahlende Person nicht.

```text
Position einer Einzelrechnung
  Ertragskonto:  gewählt ───────────────────────────────► dieses Konto
                 leer ──────────────────────────────────► Sonstige Einnahmen
  Kostenstelle:  gewählt ───────────────────────────────► diese Kostenstelle
                 leer ──► Standard-Kostenstelle des Ertragskontos
                                   └── es hat keine ────► die Standard-Kostenstelle
```

Beispiel (erfundene Zahlen): Alex Ash kauft ein Liederbuch und bezahlt einen verlorenen Schlüssel. *Verkauf* ist ein eigenes
Ertragskonto mit der Standard-Kostenstelle *Ferienlager*.

| Position | Betrag | Ertragskonto | Kostenstelle |
|---|---|---|---|
| Liederbuch | 15,00 | Verkauf | Ferienlager (die des Kontos) |
| Ersatz für einen verlorenen Schlüssel | 20,00 | Sonstige Einnahmen (vorgeschlagen) | Allgemein (die Standard-Kostenstelle) |

Ausgestellt wird die Rechnung so gebucht:

| Konto | Soll | Haben | Kostenstelle |
|---|---|---|---|
| Forderungen (Alex Ash) | 35,00 | | |
| Verkauf | | 15,00 | Ferienlager |
| Sonstige Einnahmen | | 20,00 | Allgemein |

Mit dem Grund *Doppelt bestellt* storniert, bucht die Gutschrift dieselben Zeilen umgekehrt – *Verkauf* und *Ferienlager* stehen
wieder, wo sie waren. Das gilt auch, wenn die Rechnung vor dem Start der Buchhaltung ausgestellt wurde: Die Gutschrift nimmt die
Konten dann aus den Positionen der Rechnung.

Gut zu wissen:

- **Warum:** Der Ertrag landet dort, wo er hingehört, ohne händische Umbuchung; so zeigen die Erfolgsrechnung und der Bericht
  *Kostenstellen*, dass der Verkauf zum Ferienlager gehört.
- Rechnungen von Veranstaltungen und Mitgliedsbeiträgen werden nach den Regeln in Abschnitt 7 gebucht (Rate, Mitgliedsart,
  Veranstaltung, Veranstaltungsreihe); ihre Positionen haben kein eigenes Konto.
- Wird eine Kostenstelle gelöscht, wandern die Positionen von Einzelrechnungen mit ihren Buchungen zu der Kostenstelle, die Sie dort
  wählen (ohne eine: die Regel oben). Ein eigenes Ertragskonto lässt sich nur löschen, solange es keine Buchungen hat; eine Position
  eines Entwurfs darauf wird dann auf *Sonstige Einnahmen* gebucht.
- **Grenze:** Einen Entwurf kann man nicht bearbeiten – löschen und neu schreiben.
- Der Schritt *Rechnungsentwurf erstellen* einer eigenen Automatisierung hat ein eigenes Ertragskonto und eine eigene Kostenstelle, mit
  denselben Vorschlägen (vorher immer *Sonstige Einnahmen* und die Standard-Kostenstelle) – siehe
  [Automatisierungen](automations.md#rechnungsentwürfe-einer-eigenen-automatisierung).

## 4. Zahlungen und Bankimport

<a id="payments"></a>

- **Zahlung erfassen** bei einer Rechnung für Barzahlungen oder einzelne Überweisungen (Teilzahlungen sind möglich).
- **Bankimport** (*Finanzen → Zahlungen → Eingänge → Bankimport*): Laden Sie den CSV- oder Excel-Export (XLSX) Ihres Bankkontos hoch
  und geben Sie an, in welcher Spalte Datum, Betrag, Verwendungszweck und (optional) Name und IBAN stehen. Die Zuordnung der Spalten wird gemerkt.
  Eingänge werden hier den Rechnungen zugeordnet; Ausgänge (negative Beträge) kommen zu *Finanzen → Zahlungen → Ausgänge*
  und werden den schon gebuchten Auszahlungen zugeordnet, siehe [Bankabgleich](bank-reconciliation.md). Gibt es mehr als ein
  Bankkonto, fragt der Import, zu welchem der Auszug gehört. Eine Zeile wird übersprungen, wenn dieselbe Datei noch einmal importiert wird (gleiche Zeilen in einer Datei werden alle importiert). Mit anderen Spalten nimmt
  Kasmin dieselbe Datei nicht noch einmal an, sonst kämen ihre Zahlungen doppelt herein. Die Datei wird
  danach gelöscht.
- **Unklare Beträge werden abgelehnt** – überall: im Bankimport, im Import des Rechnungsarchivs, in der
  Eröffnungsbilanz, beim Stand laut Kontoauszug und in jedem Betragsfeld der Formulare (wie über REST). So wird ein Betrag gelesen:

  | Eingabe / in der Datei | gelesen als | warum |
  | --- | --- | --- |
  | `1234,50` · `1.234,50` · `1,234.50` | 1.234,50 | das letzte Trennzeichen mit einer oder zwei Ziffern trennt die Cent |
  | `1.234` · `12,345` · `1.234.567` | 1.234,00 · 12.345,00 · 1.234.567,00 | drei Ziffern danach, davor eine Ziffer ungleich 0: Tausender |
  | `0.125` · `,125` · `0,500` | abgelehnt | dritte Nachkommastelle oder Tausender? – wird nicht geraten |
  | `1.2345` · `1.234,567` · `1.2.3` | abgelehnt | kein Betrag |

  Der Bankimport nennt die Anzahl solcher Zeilen in seiner Meldung (*… Zeile(n) mit einem mehrdeutigen Betrag wie 0.125 … wurden
  nicht importiert*) – prüfen Sie das Exportformat der Bank oder erfassen Sie diese Zahlungen von Hand; der Archiv-Import listet sie
  mit ihrer Zeile. In einem Formular nimmt ein Betragsfeld höchstens zwei Nachkommastellen: `12.345` wird mit einer Meldung
  abgelehnt statt gerundet.
- Zuordnung:
  - **Automatisch zugeordnet** – der Verwendungszweck enthält die RF-Referenz oder die Rechnungsnummer, und der Betrag ist nicht
    höher als der offene Betrag;
  - **Vorschlag** – derselbe Betrag wie eine offene Rechnung, und der Nachname der zahlenden Person kommt im Namen vor; bestätigen Sie mit einem
    Klick (oder wählen Sie mehrere aus und *Vorschläge bestätigen*);
  - **Nicht zugeordnet** – von Hand *Zuordnen*, *Auf ein anderes Konto buchen* (Geld, das keine Rechnungszahlung ist: eine
    Spende, eine Förderung, eine Überweisung vom eigenen Sparkonto), *Rückzahlung vorschlagen* (doppelt oder irrtümlich bezahlt)
    oder *Ignorieren* (eine Zeile, die gar keine Zahlung dieses Kontos ist, z. B. aus dem Auszug eines anderen Kontos).
- **Mehrere Rechnungen in einer Überweisung**: werden automatisch gebucht, wenn alle Referenzen im Text stehen und die Summe passt;
  sonst verwenden Sie *Aufteilen*. Der Rest bleibt nicht zugeordnet.
- **Zu viel bezahlt**: Der Rest wird ein **Guthaben** der zahlenden Person der Rechnung mit einem Vorschlag zur Rückzahlung. Verwenden Sie es für eine andere
  Rechnung oder zahlen Sie es zurück.
- **Rückzahlungen** (*Finanzen → Rechnungen → Rückzahlungen*): Betrag, zahlungspflichtige Person, IBAN und Grund. Überweisen Sie bei der Bank und markieren Sie die Rückzahlung dann als
  *Zurückgezahlt* – oder *Als Guthaben behalten*. Kasmin überweist nie selbst Geld.
- Ist eine Rechnung vollständig bezahlt, bekommt die zahlende Person die **Zahlungsbestätigung** (Vorlage *Zahlungsbestätigung*,
  auf Wunsch mit der bezahlten Rechnung im Anhang), und wer das Benachrichtigungsthema *Zahlungen* abonniert hat, wird informiert.

### Ungeklärte Zahlungen

Sobald die Buchhaltung begonnen hat, bucht Kasmin jede importierte Zahlung **am Tag der Zahlung**, auch wenn noch niemand weiß,
wofür sie ist. Bis sie zugeordnet ist, steht ihr Geld auf dem Systemkonto **Ungeklärte Zahlungen** (eine Verbindlichkeit: Das Geld
ist auf der Bank, aber wem es gehört, ist noch offen). So ist der Stand der Bank in Kasmin immer der Stand des Kontoauszugs, und das
Konto zeigt jederzeit, wie viel noch ungeklärt ist.

```
 Bankimport ──► automatisch zugeordnet ─────────────────────────► Bank an Forderungen         (Zahlungstag)
      │
      └──────► Vorschlag / nicht zugeordnet ──► Bank an Ungeklärte Zahlungen                     (Zahlungstag)
                                                    │
                  Zuordnen / Vorschlag bestätigen ──┼──► Ungeklärte Zahlungen an Forderungen      (Tag der Zuordnung)
                  Aufteilen ────────────────────────┼──► … an die Forderungen jeder Rechnung, der Rest bleibt ungeklärt
                  Rückzahlung vorschlagen ──────────┼──► Ungeklärte Zahlungen an Guthaben (Rückzahlung: Guthaben an Bank)
                  Auf ein anderes Konto buchen ─────┼──► Ungeklärte Zahlungen an z. B. Spenden    (der gewählte Tag)
                  Ignorieren ───────────────────────┴──► zurückgebucht: Ungeklärte Zahlungen an Bank (keine Zahlung dieses Kontos)
```

Was mit einer ungeklärten Zahlung zu tun ist:

| Aktion | Wann | Buchung |
|---|---|---|
| *Vorschlag bestätigen* / *Zuordnen* | sie bezahlt eine Rechnung | *Ungeklärte Zahlungen* an *Forderungen* der zahlenden Person, am Tag der Zuordnung |
| *Aufteilen* | sie bezahlt mehrere Rechnungen | an die Forderungen jeder Rechnung; ein Rest bleibt auf *Ungeklärte Zahlungen* |
| *Rückzahlung vorschlagen* | doppelt oder irrtümlich bezahlt | an *Guthaben*; die Rückzahlung nimmt es aus der Bank |
| *Auf ein anderes Konto buchen* | Geld, das keine Rechnungszahlung ist: eine Spende, eine Förderung, Zinsen, eine Überweisung vom eigenen Sparkonto | *Ungeklärte Zahlungen* an das gewählte Konto (ein Ertrags- oder Aufwandskonto mit seiner Kostenstelle, eine Verbindlichkeit, ein anderes eigenes Bank- oder Kassakonto – nicht die Konten, die Kasmin selbst führt: je Person oder Lieferant:in, Anzahlungen, Anlagen, Fonds), am gewählten Tag – ohne Änderung der Zahlungstag, nie davor; die Kostenstelle dieses Tages bleibt |
| *Ignorieren* | eine Zeile, die keine Zahlung dieses Kontos ist (z. B. aus dem falschen Auszug importiert; für eine Überweisung, die die Bank zurückgeschickt hat, siehe [Bankabgleich](bank-reconciliation.md#5-nicht-auf-dem-auszug)) | die Zahlung wird entfernt; ihre Buchung wird an ihrem Tag zurückgebucht (heute, wenn diese Periode abgeschlossen ist), damit die Bank wieder zum Auszug passt |

Eine auf ein anderes Konto gebuchte Zahlung lässt sich später noch einer Rechnung zuordnen: Kasmin bucht sie von diesem Konto
zurück (*Spenden* an *Forderungen*, am Tag der Zuordnung). Eine Zahlung wird einmal zugeordnet: Ordnen oder teilen zwei Personen
dieselbe Zahlung im selben Moment, bekommt die zweite *Diese Zahlung wurde inzwischen einer Rechnung zugeordnet.*, und nichts
ändert sich. Auf *Ungeklärte Zahlungen* gibt niemand Buchungen von Hand ein – Kasmin
führt das Konto aus den Zahlungen und aus den noch nicht zugeordneten Zahlungsausgängen des Kontoauszugs (Geld, das
vom Konto gegangen ist, gebucht *Ungeklärte Zahlungen* an *Bank*; siehe
[Bankabgleich](bank-reconciliation.md#noch-nicht-zugeordnete-zeilen-auf-ungeklärte-zahlungen)), es ist also immer genau das,
was noch nicht zugeordnet ist; der Bericht *Offene Posten* zeigt beides in eigenen Zeilen. Die Seite *Finanzen → Bank- und
Kassakonten* zeigt den offenen Betrag und wie viele Zahlungen warten; der Bericht *Offene Posten* führt es als *noch nicht
zugeordnet*, die Bilanz unter den Verbindlichkeiten. Ordnen oder buchen Sie sie, bevor Sie eine Periode abschließen, damit das Jahr
mit den richtigen Forderungen und Erträgen schließt.

Beispiel (erfundene Zahlen) – ein Kontoauszug mit drei Eingängen:

| Tag | Zahlung | Kasmin | Bank | Ungeklärte Zahlungen |
|---|---|---|---|---|
| 05.03. | 300,00, Verwendungszweck *R12* (Rechnung von Alex Ash) | automatisch zugeordnet: *Bank* an *Forderungen* | 300,00 | 0,00 |
| 06.03. | 120,00 von der Pfarre, „Danke“ | nicht zugeordnet: *Bank* an *Ungeklärte Zahlungen* | 420,00 | 120,00 |
| 07.03. | 80,00 von Bo Birch, „Ferienlager Robin“ | Vorschlag: *Bank* an *Ungeklärte Zahlungen* | 500,00 | 200,00 |
| 15.03. | der Vorschlag wird bestätigt | *Ungeklärte Zahlungen* an *Forderungen* (Bo Birch) | 500,00 | 120,00 |
| 15.03. | die 120,00 werden auf *Spenden* gebucht (Tag 06.03.) | *Ungeklärte Zahlungen* an *Spenden* | 500,00 | 0,00 |

Die Bank zeigt vom ersten Tag an 500,00, genau wie der Auszug. Stellt sich heraus, dass die 120,00 doch eine Rechnung bezahlen, bucht
*Zuordnen* an diesem Tag *Spenden* 120,00 an *Forderungen* 120,00. Dieses Beispiel ist ein Test von Kasmin.

## 5. Erinnerungen, Fristen, Gutschriften

- Die Automatisierung *Zahlungserinnerungen* ([Automatisierungen](automations.md)) läuft täglich und **bittet zuerst um Freigabe**: eine freundliche
  Erinnerung vor der Fälligkeit (Vorlage *Zahlungserinnerung (vor Fälligkeit)*) und Mahnungen nach der Fälligkeit
  (Vorlage *Zahlungserinnerung (überfällig)*), jede einmal pro Rechnung. Bezahlte Rechnungen bekommen keine; Rechnungen, die innerhalb
  der Erinnerungsfrist ausgestellt wurden, bekommen keine Erinnerung „bald fällig“.
- **Mahnspesen** (optional) sind eine eigene Rechnung, die der Mahnung beiliegt; auf Mahnspesen gibt es keine weiteren Spesen.
- Die Automatisierung *Plätze unbezahlter Rechnungen freigeben* schlägt vor, Plätze zu stornieren, die einige Tage nach der letzten
  Mahnung noch unbezahlt sind.
- Die Automatisierung *Mitgliedschaften bei Nichtzahlung beenden* schlägt vor, eine Mitgliedschaft zu beenden, deren
  Beitragsrechnung einige Tage nach der letzten Mahnung noch offen ist (Tage je Mitgliedsart): Sie endet mit dem letzten Tag des
  letzten bezahlten Zeitraums, die offenen Beitragsrechnungen dieses und späterer Zeiträume werden mit Gutschriften storniert (mit
  ihren Mahnspesen). Rechnungen mit einer Zahlung – auch einer Teilzahlung – sind nie betroffen; eine verlegte Fälligkeit (*Frist
  verlängern*) zählt ab dem neuen Datum. Immer nach Freigabe; Einzelheiten unter
  [Mitgliedschaften](memberships.md#beenden-bei-nichtzahlung).
- **Frist verlängern** ändert das Fälligkeitsdatum einer einzelnen offenen Rechnung. Eine spätere Fälligkeit **setzt die
  Mahnungen nach der Fälligkeit zurück**: Sie werden ab dem neuen Datum erneut verschickt, und das Beenden einer Mitgliedschaft bei
  Nichtzahlung zählt ab der neuen letzten Mahnung. Mahnspesen, die schon verrechnet wurden, werden für dieselbe Stufe nicht noch
  einmal verrechnet. Beispiel: fällig am 19. Jänner, Mahnungen nach 7 und 21 Tagen (Spesen 0 und 5,00) am 26. Jänner und 9. Februar
  verschickt; verlängert auf den 31. März → Mahnungen wieder am 7. und 21. April, ohne zweite Spesen von 5,00. Eine frühere
  Fälligkeit lässt die verschickten Mahnungen stehen. Jede Änderung steht im Audit-Protokoll.
- **Stornieren (Gutschrift)** erstellt eine Gutschrift mit eigener Nummer und dem negativen Betrag; die Rechnung bleibt zur
  Nachvollziehbarkeit mit dem Status *Storniert* erhalten. Was schon bezahlt war, wird ein Guthaben mit einem Vorschlag zur Rückzahlung.
  Die Gutschrift spiegelt die Rechnung Zeile für Zeile, siehe unten.
- **Korrekturen**: Ausgestellte Rechnungen ändern sich nie. Wenn eine Stornierung, ein Geschwisterkind oder ein Preis den Betrag ändert, werden Entwürfe
  sofort neu berechnet, und die Automatisierung *Rechnungen korrigieren* schlägt eine Gutschrift und eine neue Rechnung vor. Zahlungen wechseln zur
  neuen Rechnung, nur die Differenz wird als Rückzahlung vorgeschlagen. Die zahlende Person sieht das alte und das neue Dokument.

### Gutschriften

<a id="credit-notes"></a>

**Rechnungen über Mitgliedsbeiträge** (ein Jahr, ein Zeitraum, die Beitrittsgebühr): Der Dialog *Stornieren
(Gutschrift)* fragt, was mit dem Beitrag geschieht. *Neu verrechnen* (Voreinstellung): Der Zeitraum ist wieder offen – der nächste
Beitragslauf verrechnet ihn neu, z. B. nach einem falschen Betrag. *Beitrag erlassen*: Der Zeitraum gilt als bezahlt – kein Lauf
verrechnet ihn neu, keine Automatisierung schlägt ihn vor (die stornierte Rechnung ist als *Beitrag erlassen* markiert, REST
`fee_waived`), z. B. in einem Härtefall. REST `POST /invoices/{id}/cancel` mit `"waive": true`, MCP `cancel_invoice` mit `waive`;
bei jeder anderen Rechnung antwortet `waive` mit 422.

Eine Gutschrift **spiegelt die Rechnung, die sie storniert**: jede Zeile mit ihrem Betrag *vor* der Ermäßigung und dem Grund in
Klammern, darunter ihre Ermäßigung als eigene Position mit umgekehrtem Vorzeichen. Sie liest sich Zeile für Zeile wie die Rechnung,
und ihre Summe ist die Summe der Rechnung, negativ.

Beispiel (erfundene Zahlen): Preis 450,00, Anzahlung 100,00, die Restzahlung ist also 350,00 für jedes von zwei Kindern, mit einer
Geschwisterrabatt von 25,00 für das zweite. Die Restzahlungsrechnung wird mit dem Grund *Ferienlager abgesagt* storniert:

```text
Rechnung R516                                   Gutschrift R517 · storniert die Rechnung R516
Restbetrag – Ann Muster            350,00       Restbetrag – Ann Muster (Ferienlager abgesagt)     -350,00
Restbetrag – Ben Muster            350,00       Restbetrag – Ben Muster (Ferienlager abgesagt)     -350,00
  Geschwisterrabatt (2. Kind)  −25,00         Geschwisterrabatt (2. Kind)             +25,00
Gesamt                             675,00       Gesamt                                       -675,00
```

```text
Rechnung R516 mit einem Grund stornieren
   ├── Gutschrift R517: die Zeilen von R516 mit umgekehrtem Vorzeichen, jede Ermäßigung wieder als eigene Position
   ├── R516 bekommt den Status „Storniert“ (oder „Korrigiert“, wenn eine Korrektur eine neue Rechnung schreibt)
   ├── was auf R516 bezahlt war, wird ein Guthaben der zahlenden Person, mit einem Vorschlag zur Rückzahlung
   └── Buchung (Abschnitt 7): die Buchung von R516 umgekehrt
```

Das PDF der Gutschrift nennt die Rechnung, die sie storniert (*Storniert die Rechnung R516* mit ihrem Datum), und sagt, dass sie diese
storniert und bereits bezahlte Beträge zurücküberwiesen oder verrechnet werden. Es hat keinen Stempel „Bezahlt“ und keinen
Verwendungszweck: Eine Gutschrift bezahlt niemand.

Gut zu wissen:

- **Buchung:** Die Gutschrift bucht die Konten ihrer Rechnung umgekehrt – den Ertrag mit dem Betrag vor der Ermäßigung, *Gewährte
  Ermäßigungen* mit der Ermäßigung. Ihre eigenen Zeilen tragen dieselben Beträge und dieselben Konten; Beleg und Buchung stimmen darum
  immer überein, auch bei einer Rechnung, die vor dem Start der Buchhaltung ausgestellt wurde.
- **Kostenstelle nach einem Wechsel der Reihe**: Die Gutschrift nimmt den Ertrag auf der Kostenstelle zurück, auf
  der er **jetzt** steht. Hat die Reihe der Veranstaltung nach der Rechnung die Kostenstelle gewechselt (die Umbuchung hat den Ertrag
  mitgenommen), bucht die Gutschrift auf die neue – beide Kostenstellen enden bei null:

  ```text
   01.07.  Rechnung 300,00, Ferienlager der Reihe „Ferienlager“ auf „Ferienlager A“    Einnahmen aus Veranstaltungen  Ferienlager A −300,00
   05.07.  Reihe → „Ferienlager B“    Umbuchung                           Ferienlager A +300,00 / Ferienlager B −300,00
   09.07.  Reihe → „Ferienlager C“    Umbuchung                           Ferienlager B +300,00 / Ferienlager C −300,00
   12.07.  Stornieren („doppelt angemeldet“) → Gutschrift            Einnahmen aus Veranstaltungen  Ferienlager C +300,00
           Ferienlager A 0,00, Ferienlager B 0,00, Ferienlager C 0,00
  ```

  Eine Rechnung für eine spätere Veranstaltung (Anzahlung auf *Erhaltene Anzahlungen*) wird genauso verfolgt, auch nachdem
  sie mit Beginn der Veranstaltung ins Ergebnis gegangen ist; eine Rechnung eines abgeschlossenen Jahres, die vor dem Abschluss nicht
  umgebucht wurde, wird auf ihrer eigenen Kostenstelle zurückgenommen
  ([Buchhaltung → Gegenbuchungen, nachdem eine Reihe die Kostenstelle gewechselt hat](accounting.md#gegenbuchungen-nachdem-eine-reihe-die-kostenstelle-gewechselt-hat)).
- **Statistik:** *Kosten und Einnahmen* einer Veranstaltung zählen nur die gültigen Rechnungen: eine stornierte oder korrigierte Rechnung
  nicht mehr und ihre Gutschrift nicht ein zweites Mal. Auch Ermäßigungen werden
  an den gültigen Rechnungen gezählt.
- Die Teilnahmebestätigung zählt bezahlte Rechnungen, nie Gutschriften.
- REST und MCP geben die Zeilen einer Gutschrift mit umgekehrtem Vorzeichen: `amount` (nach der Ermäßigung), `gross` und `discount`
  negativ, mit dem `discount_label` der Rechnung.
- Teilgutschriften gibt es nicht: Eine Korrektur storniert die ganze Rechnung und schreibt eine neue (*Korrekturen* oben).
- Stornieren zwei Personen dieselbe Rechnung im selben Moment, entsteht eine Gutschrift; die zweite Person erfährt, dass die Rechnung
  schon storniert ist.

## 6. Portal

> Was Zahlende sehen und wie sie bezahlen: [Portal → Rechnungen und Zahlungen](../portal/invoices.md).

Unter *Rechnungen* sieht jede Person die ausgestellten Rechnungen, die sie zahlt, mit offenem Betrag, Fälligkeitsdatum, Referenz
und Status (offen, teilweise bezahlt, bezahlt, überfällig) und kann das PDF öffnen. Nach einem Wechsel
der erziehungsberechtigten Person bleiben die vorher ausgestellten Rechnungen bei der bisherigen (und nur dort sichtbar); die nächsten
gehen an die neue ([Kinder und ihre erziehungsberechtigte Person](families.md)).

## 7. Buchungen

Sobald die Buchhaltung begonnen hat – mit ihrer ersten Periode (*Finanzen → Perioden*) –, bucht
Kasmin die Belege dieser Seite selbst in der doppelten Buchhaltung. Niemand tippt diese Buchungen, und sie werden nie
geändert: Was sich später ändert, ist eine eigene Buchung.

| Was passiert | Soll | Haben | Datum |
|---|---|---|---|
| Rechnung ausgestellt | *Forderungen* der zahlenden Person: der Gesamtbetrag; *Gewährte Ermäßigungen*: jede Ermäßigung | das Ertragskonto jeder Zeile: der Betrag vor der Ermäßigung | Rechnungsdatum |
| Gutschrift (Stornierung, Korrektur) | die Konten der Rechnung, umgekehrt | | Datum der Gutschrift |
| Zahlung einer Rechnung zugeordnet | *Bank* (Barzahlungen: *Kasse*) | *Forderungen* der zahlenden Person | Zahlungstag |
| Zahlung noch nicht zugeordnet (Bankimport) | *Bank* | *Ungeklärte Zahlungen* | Zahlungstag |
| ungeklärte Zahlung später zugeordnet | *Ungeklärte Zahlungen* | *Forderungen* der zahlenden Person | Tag der Zuordnung |
| ungeklärte Zahlung auf ein anderes Konto gebucht | *Ungeklärte Zahlungen* | das gewählte Konto (mit seiner Kostenstelle) | der gewählte Tag |
| ungeklärte Zahlung ignoriert | *Ungeklärte Zahlungen* | *Bank* | Zahlungstag (heute, wenn diese Periode abgeschlossen ist) |
| Mehr bezahlt als offen | *Bank* | *Forderungen*, der Rest *Guthaben* | Zahlungstag |
| Guthaben für eine Rechnung verwendet | *Guthaben* | *Forderungen* | Tag der Verwendung |
| Rechnung nach einer Zahlung storniert | *Forderungen* | *Guthaben* | Datum der Gutschrift |
| Rückzahlung überwiesen | *Guthaben* | *Bank* | Tag der Rückzahlung |

**Ertragskonto einer Zeile**: Mahnspesen gehen auf *Mahngebühren*, Stornogebühren auf *Stornogebühren*. Eine Position einer
Einzelrechnung geht auf ihr eigenes Ertragskonto (Abschnitt 3, *Einzelrechnungen*). Sonst das Ertragskonto der Rate
(*Veranstaltungen → bearbeiten → Preise und Raten*), wenn eines eingestellt ist; Mitgliedsbeiträge – eine
Rate der Art *Mitgliedsbeitrag* oder die jährliche Rechnung über den Mitgliedsbeitrag – auf das Ertragskonto der Mitgliedsart (*Personen →
Mitgliedsarten*; Pflicht, vorausgewählt ist *Mitgliedsbeiträge*); andere Zeilen einer Veranstaltung auf
*Einnahmen aus Veranstaltungen*; andere Rechnungen ohne Veranstaltung auf *Sonstige Einnahmen*.

**Kostenstelle einer Zeile** (das Feld erscheint, solange *Kostenstellen verwenden* eingeschaltet ist): die einer Position einer
Einzelrechnung, die der Rate, bei Mitgliedsbeiträgen die der Mitgliedsart (z. B. das Ferienlager, wenn der Beitrag ein fixer Teil seiner
Kosten ist), die der Reihe der Veranstaltung (eine Veranstaltung hat keine eigene); ohne all das die Standard-Kostenstelle des
Kontos, sonst die Standard-Kostenstelle.

Gut zu wissen:

- Zahlungen aus dem Bankimport, die **noch nicht zugeordnet sind**, bucht Kasmin am Zahlungstag auf *Ungeklärte Zahlungen*
  (siehe *Ungeklärte Zahlungen* oben); beim Zuordnen gehen sie am Tag der Zuordnung weiter auf die Forderungen. Ordnen Sie sie zu,
  bevor Sie eine Periode abschließen.
- Belege mit einem Datum **vor der ersten Periode** werden nicht einzeln gebucht: Was von ihnen am Starttag offen ist (Rechnungen,
  Guthaben, ungeklärte Zahlungen), ist die Eröffnungsbuchung, die Kasmin selbst anlegt, und spätere Änderungen – eine Stornierung, eine
  Rückzahlung, eine Zuordnung – werden von dort aus gebucht. Siehe
  [Buchhaltung → Start der Buchhaltung](accounting.md#start-der-buchhaltung-die-eröffnung).
- Das beim Bankimport gewählte Bankkonto (oder das mit der IBAN oder dem Namen, die der Import nennt) bekommt dessen
  Zahlungen; alle anderen Überweisungen gehen auf *Bank*.
- Schlägt eine Buchung fehl – z. B. weil noch keine Periode ihren Tag abdeckt oder ihre Periode abgeschlossen ist –, wird
  die Rechnung oder Zahlung trotzdem gespeichert, und ihre Buchung wartet; die Administration bekommt die Systemmeldung
  *Eine Buchung ist fehlgeschlagen*, die die betroffene Periode nennt und auf die Buchungsperioden verlinkt. Kasmin legt nie
  selbst eine Periode an: Legen Sie die fehlende Periode an (*Finanzen → Perioden → Neue
  Periode*) oder öffnen Sie die abgeschlossene wieder – beides bucht die wartenden Belege sofort (viele davon
  in Etappen, mit dem Fortschritt oben auf der Seite). **Fehlende Belege buchen**
  auf derselben Seite macht es jederzeit (auch REST `POST /accounting/book-documents`, MCP `book_documents`). Kasmin
  versucht es außerdem jede Nacht. Jeder Beleg wird nur einmal gebucht, all das kann also jederzeit laufen. Mit
  Kommandozeile macht `php artisan kasmin:book-documents` dasselbe – nur als Alternative. Siehe
  [Buchhaltung → Belege warten auf ihre Periode](accounting.md#belege-warten-auf-ihre-periode).

Beispiel (erfundene Zahlen): zwei Geschwister, Preis je 450,00, Anzahlung 100,00 schon verrechnet, Geschwisterrabatt
20,00 für das zweite Kind; die Reihe der Veranstaltung bucht auf die Kostenstelle *Ferienlager*. Die Restzahlung ist 350,00 + 330,00 = 680,00:

| Konto | Soll | Haben | Kostenstelle |
|---|---|---|---|
| Forderungen (zahlende Person) | 680,00 | | |
| Einnahmen aus Veranstaltungen | | 350,00 | Ferienlager |
| Einnahmen aus Veranstaltungen | | 350,00 | Ferienlager |
| Gewährte Ermäßigungen | 20,00 | | Ferienlager |

Die zahlende Person überweist 700,00; 20,00 sind zu viel und werden ein Guthaben:

| Konto | Soll | Haben |
|---|---|---|
| Bank | 700,00 | |
| Forderungen (zahlende Person) | | 680,00 |
| Guthaben | | 20,00 |

Die 20,00 werden zurücküberwiesen: *Guthaben* 20,00 an *Bank* 20,00. Danach schuldet die zahlende Person nichts mehr
(Forderungen 0,00), das Guthaben ist 0,00, auf der Bank sind 680,00 mehr, und *Ferienlager* zeigt Erträge von 700,00 abzüglich
20,00 Ermäßigungen.

## 8. Kommandozeile

| Befehl | Zweck |
|---|---|
| `php artisan kasmin:invoices:remind` | stellt alle fälligen Erinnerungen sofort in die Warteschlange, ohne Freigabe. Von selbst ruft ihn nichts auf: Normalerweise verschickt die Automatisierung *Zahlungserinnerungen* sie, nach ihrer Freigabe |
| `php artisan kasmin:book-documents [--from=2027-01-01]` | bucht die Rechnungen, Gutschriften, Zahlungen und Rückzahlungen, die noch keine Buchung haben (ab der ersten Periode oder ab dem angegebenen Tag) |
| `php artisan kasmin:login-link <e-mail>` | gibt einen einmaligen Anmeldelink für die Person aus, die sich mit dieser Anmelde-Adresse anmeldet (für die Unterstützung, oder wenn Mail noch nicht funktioniert); abgelehnt, wenn sich damit niemand anmelden darf (keine solche Adresse, gesperrt, anonymisiert oder zu jung). Der Link bestätigt die Adresse nicht |
