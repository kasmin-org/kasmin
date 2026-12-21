# Berichte und Exporte

## Berichte

<a id="reports"></a>

*Finanzen → Berichte* öffnet mit der Einnahmen-Ausgaben-Rechnung. Bilanz und Erfolgsrechnung zählen offene Rechnungen mit und zeigen
daher ein anderes Ergebnis; sie erscheinen nur, solange [Anlagen und Abgrenzungen](chart-of-accounts.md#anlagen-und-abgrenzungen-für-die-bilanz)
eingeschaltet ist (ebenso im Berichtspaket):

| Bericht | Zeigt | Für |
|---|---|---|
| **Einnahmen-Ausgaben-Rechnung** | Geld, das herein- und hinausging, nach dem, wofür es war (nach Zahlung) – siehe unten | eine Periode |
| **Vermögensübersicht** | Vermögen und Schulden nach den Gruppen des Kontenplans, Reinvermögen und die Fonds – siehe unten | einen Tag, auf Wunsch im Vergleich mit einem zweiten Tag |
| Kostenstellen | Erträge, Aufwände, Umlage, Ergebnis – mit [Budgets](chart-of-accounts.md#budgets-verwenden) auch Budget und Differenz | eine Periode |
| **Budget (Plan und Ist)** – nur mit [Budgets](chart-of-accounts.md#budgets-verwenden) | Plan, Ist und Differenz je Ertrags- und Aufwandskonto, die Summen und das Ergebnis je Kostenstelle, auf Wunsch nur einer – siehe [Plan und Ist](chart-of-accounts.md#plan-und-ist) | eine Periode |
| Fondsspiegel | Anfang, Ergebnis, Umbuchungen, Ende – vorläufig, solange die Periode offen ist | eine Periode |
| Kontoblatt | alle Zeilen eines Kontos mit laufendem Stand | von – bis |
| Offene Posten | was Personen schulden und was ihnen geschuldet wird, je Person (vertraulich), mit den ungeklärten Zahlungen als *noch nicht zugeordnet* | einen Tag |
| **Journal** | jede Buchung der Periode mit ihren Zeilen (vertraulich) | eine Periode |
| Bilanz – nur mit [Anlagen und Abgrenzungen](chart-of-accounts.md#anlagen-und-abgrenzungen-für-die-bilanz) | Vermögen, Verbindlichkeiten und Eigenkapital (Fonds und noch nicht abgeschlossenes Ergebnis), nach den Gruppen des Kontenplans | einen Tag |
| Erfolgsrechnung – nur mit [Anlagen und Abgrenzungen](chart-of-accounts.md#anlagen-und-abgrenzungen-für-die-bilanz) | Erträge und Aufwände je Konto nach den Gruppen des Kontenplans, auf Wunsch einer Kostenstelle | eine Periode |

**Nach den Gruppen des Kontenplans.** Bilanz, Erfolgsrechnung, Einnahmen-Ausgaben-Rechnung, Vermögensübersicht und Budget
zeigen die Konten unter ihren [Gruppen](chart-of-accounts.md#gruppen), jede Gruppe mit einer Zeile *Summe &lt;Gruppe&gt;*, danach die Summe der Art:

```text
 Aufwände
   Veranstaltungen
     Unterkunft                    4.200,00
     Verpflegung                   1.300,00
   Summe Veranstaltungen           5.500,00
   Verwaltung
     Versicherungen                  400,00
   Summe Verwaltung                  400,00
 Summe Aufwände                    5.900,00
```

Jeder Bericht lässt sich als Excel, CSV oder PDF herunterladen; jeder Download wird im Protokoll vermerkt. Das Journal gibt es nur als
Excel oder CSV: Ein Jahr hat einige Tausend Buchungen, zu viele für ein PDF auf einem kleinen Webhosting und zum Lesen auf Papier.

**Auf der Seite kommt das Journal seitenweise**, je 100 Buchungen (eine Buchung wird nie geteilt): *Zurück*, *Weiter* oder die
Nummer der Seite, über und unter der Tabelle. Die Summen laufen weiter wie bei den Teilen: Seite 2 und die weiteren beginnen mit
*Übertrag von den Seiten davor*, jede Seite endet mit *Übertrag auf die nächste Seite*, die letzte mit der *Summe* der Periode.
Beispiel: 340 Buchungen → 4 Seiten; die Downloads enthalten alle 340.

Von jedem anderen Bericht zeigt die Seite höchstens **1.000 Zeilen** (ein Hinweis sagt, wie viele es sind); die Downloads haben alle.

Oben auf der Seite gibt es zwei weitere Knöpfe: **Berichtspaket (PDF)** für die Rechnungsprüfung und **Export für die Steuerberatung**
– beide weiter unten.

## Einnahmen-Ausgaben-Rechnung und Vermögensübersicht

### Welche Abschlüsse braucht eine Organisation?

Das hängt vom Land und von der Größe der Organisation ab. Für **Vereine in Österreich** (Vereinsgesetz 2002), so wie wir das Gesetz
verstehen:

| Größe | Abschluss | In Kasmin |
|---|---|---|
| Gewöhnliche Einnahmen **oder** gewöhnliche Ausgaben bis 1 Million Euro – die meisten Vereine | eine **Einnahmen-Ausgaben-Rechnung** samt **Vermögensübersicht**, innerhalb von fünf Monaten nach dem Ende des Rechnungsjahres (§ 21) | *Einnahmen-Ausgaben-Rechnung*, *Vermögensübersicht* |
| Mehr als 1 Million Euro in zwei Rechnungsjahren hintereinander | ab dem folgenden Jahr ein **Jahresabschluss**: Bilanz und Gewinn- und Verlustrechnung (§ 22) | *Bilanz*, *Erfolgsrechnung* |
| Mehr als 3 Millionen Euro in zwei Rechnungsjahren hintereinander (oder mehr als 1 Million Euro im Jahr an öffentlich gesammelten Spenden) | ein **erweiterter Jahresabschluss** mit Anhang, **geprüft** von einer Abschlussprüferin oder einem Abschlussprüfer (§ 22) | Bilanz und Erfolgsrechnung als Grundlage; Anhang und Prüfung liegen außerhalb von Kasmin |

Die Rechnungsprüfer:innen des Vereins prüfen die Finanzen innerhalb von vier Monaten, nachdem die Einnahmen-Ausgaben-Rechnung erstellt
ist (§ 21) – dafür ist das [Berichtspaket](#berichtspaket-für-die-rechnungsprüfung) gedacht.

**Bitte klären Sie mit Ihrer Steuerberatung**, welche Abschlüsse Sie brauchen: Die Grenzen oben sind unser Verständnis des Gesetzes und
können sich ändern, das Steuerrecht (z. B. die Umsatzsteuer) hat eigene Regeln, und andere Länder haben andere Regeln und Grenzen –
auch in Deutschland und der Schweiz hängt es von der Rechtsform, der Größe und davon ab, ob die Organisation ein Unternehmen betreibt.
Kasmin hat immer alle vier Abschlüsse, Sie können also abgeben, was verlangt wird.

### Einnahmen-Ausgaben-Rechnung: Geld herein, Geld hinaus

Die Einnahmen-Ausgaben-Rechnung zählt **Geld, wenn es fließt** (nach Zahlung): was in der Periode auf die Bank- und Kassakonten kam und
von ihnen wegging, und wofür. Kasmin braucht dafür keine zweite Buchhaltung – sie wird aus den normalen doppelten Buchungen abgeleitet:

```text
 eine Buchung, die Geld auf einem Bank- oder Kassakonto bewegt
   │
   │  wofür war es? – die anderen Zeilen der Buchung sagen es:
   │
   ├─ ein Ertrags- oder Aufwandskonto ......... dieses Konto (mit seiner Kostenstelle)
   ├─ ein offener Posten: eine Rechnung, eine
   │  Auslage, ein Guthaben ................... wofür der offene Posten steht – Kasmin verfolgt ihn
   │                                            zurück zur Buchung, die ihn angelegt hat
   ├─ ein anderes Bank- oder Kassakonto ....... eine Umbuchung zwischen eigenen Konten: bleibt weg
   └─ Ausrüstung, ein Darlehen, Eigenkapital .. „sonstige Ein- und Auszahlungen“ mit diesem Konto
```

**Offene Posten zurückverfolgen.** Eine Rechnung bucht die Forderung an die zahlende Person gegen ihre Ertragszeilen; die Zahlung bucht
dann die Bank gegen die Forderung. In der Zahlungszeile steht nur „Forderungen“, also sieht Kasmin nach, wofür die Forderung dieser
Rechnung steht:

```text
 1. April: Rechnung 2027-014 (Alex Ash)          15. April: Zahlung von 400,00
 Forderungen  Alex Ash          400,00  Soll      Bank                      400,00  Soll
   Einnahmen aus Veranstaltungen 450,00 Haben       Forderungen Alex Ash    400,00  Haben
   Gewährte Ermäßigungen         50,00  Soll        (Beleg: 2027-014)
            │                                                │
            └──────── der offene Posten „2027-014“ ──────────┘
                                   │
                                   ▼
   Einnahmen-Ausgaben-Rechnung:  Einnahmen aus Veranstaltungen  +450,00,  Gewährte Ermäßigungen  −50,00
```

Ebenso ist die Auszahlung einer Auslage eine Ausgabe auf dem Konto und der Kostenstelle, mit denen die Auslage freigegeben wurde, und die
Rückzahlung einer stornierten Rechnung nimmt die Einnahmen dieser Rechnung zurück.

**Geld, das in einem offenen Posten wartet** – eine Person, die zu viel zahlt (ein Guthaben), eine noch nicht zugeordnete Zahlung (auf
*Ungeklärte Zahlungen*) –, bleibt zuerst bei seinem Konto. Wird der offene Posten später in derselben Periode erledigt, bekommt das
Geld die Kategorien dessen, was ihn erledigt hat:

```text
 1. März: Zahlung von 130,00 für eine Rechnung über 100,00    1. Juni: das Guthaben von 30,00 bezahlt die nächste Rechnung
 Bank +130,00  ──▶  100,00 der Rechnung                       Guthaben 30,00  ──▶  die Rechnung über 30,00
                    30,00 warten auf „Guthaben“               → die 30,00 vom März sind jetzt Einnahmen dieser Rechnung
 Ergebnis in der Rechnung des Jahres:  Einnahmen aus Veranstaltungen 130,00, nichts unter „Guthaben“
```

**Sonstige Ein- und Auszahlungen** sind Geldbewegungen, die weder Einnahme noch Ausgabe sind: ein noch nicht verwendetes Guthaben einer
zahlenden Person, eine am Ende der Periode nicht zugeordnete Zahlung, ein Darlehen, der Kauf von Ausrüstung, die als Vermögen
geführt wird, und im ersten Jahr die Zahlungen anderer offener Posten aus der Zeit vor dem Start der Buchhaltung (z. B. *Guthaben aus der
Zeit vor dem Start*). Sie stehen in einem eigenen Abschnitt, damit die Rechnung immer aufgeht:

> Geldbestand am Anfang + Einnahmen − Ausgaben ± sonstige Ein- und Auszahlungen = Geldbestand am Ende

Die letzte Zeile, *Kontrolle (muss 0 sein)*, zeigt genau das. Eröffnungsbuchungen sind keine Bewegung: Ihr Geld zählt zum Geldbestand am
Anfang. Mit einer gewählten **Kostenstelle** zeigt der Bericht nur die Einnahmen und Ausgaben dieser Kostenstelle (Geld wird nicht je
Kostenstelle geführt, darum fehlen Geldbestand und sonstige Ein- und Auszahlungen).

### Beispiel: ein Jahr, zwei Sichten

Ein kleiner Verein, Periode 1. Jänner bis 31. Dezember 2027:

1. 1\. Jänner: 1.000,00 auf der Bank aus der Zeit vor dem Start (Eröffnungsbuchung).
2. 1\. Februar: Versicherung 120,00 von der Bank bezahlt.
3. 10\. März: drei Mitgliedsbeiträge zu 50,00 verrechnet; zwei werden am 20. März bezahlt, einer ist am Jahresende noch offen.
4. 1\. April: das Ferienlager, 450,00 mit 50,00 Geschwisterrabatt – Rechnung über 400,00, bezahlt am 15. April.
5. 1\. Juni: 300,00 von der Bank in die Kassa für die Verpflegung im Ferienlager; 20. August: Lebensmittel um 250,00 werden daraus
   bezahlt.
6. 10\. Juli: eine Spende von 200,00.
7. 1\. Dezember: eine Auslage für Material über 80,00 wird freigegeben; erstattet wird sie am 15. Jänner 2028.

| | Erfolgsrechnung (nach Entstehung) | Einnahmen-Ausgaben-Rechnung (nach Zahlung) |
|---|---:|---:|
| Mitgliedsbeiträge | 150,00 | 100,00 |
| Einnahmen aus Veranstaltungen | 450,00 | 450,00 |
| Spenden | 200,00 | 200,00 |
| Gewährte Ermäßigungen | −50,00 | −50,00 |
| **Summe Erträge / Einnahmen** | **750,00** | **700,00** |
| Verpflegung | 250,00 | 250,00 |
| Material | 80,00 | – |
| Versicherungen | 120,00 | 120,00 |
| **Summe Aufwände / Ausgaben** | **450,00** | **370,00** |
| **Ergebnis / Überschuss** | **300,00** | **330,00** |

Die Einnahmen-Ausgaben-Rechnung geht weiter: Geldbestand am Anfang 1.000,00 (Bank), Geldbestand am Ende 1.330,00 (Bank 1.280,00, Kasse
50,00), Kontrolle 0,00. Der Unterschied von 30,00 zwischen den beiden Ergebnissen ist genau das, was noch offen ist: der noch nicht
bezahlte Mitgliedsbeitrag (−50,00) und das noch nicht erstattete Material (+80,00). 2028 sind die 80,00 eine Ausgabe von 2028, die
Rechnung von 2027 bleibt, wie sie ist.

| | Einnahmen-Ausgaben-Rechnung | Erfolgsrechnung |
|---|---|---|
| Zählt | Geld, das herein- oder hinausging | was verdient oder verbraucht wurde, bezahlt oder nicht |
| Ein Beitrag, im Dezember verrechnet, im Jänner bezahlt | nächstes Jahr | dieses Jahr |
| Eine Auslage, im Dezember freigegeben, im Jänner erstattet | nächstes Jahr | dieses Jahr |
| Ausrüstung um 1.200,00, als Vermögen geführt | 1.200,00 unter sonstigen Auszahlungen, wenn bezahlt | ihre Abschreibung über die Jahre |
| Gehört zusammen mit | der Vermögensübersicht | der Bilanz |

### Anzahlungen nach dem Zufluss-Prinzip

Eine [Anzahlung für eine spätere Veranstaltung](advanced.md#anzahlungen-für-spätere-veranstaltungen) ist in der Einnahmen-Ausgaben-Rechnung
**Ausgabe oder Einnahme des Jahres, in dem das Geld fließt** (Q37) – auf ihrem eigentlichen Konto und ihrer Kostenstelle, also
dem Konto, auf das sie später ins Ergebnis geht. Das ist das Zufluss-Abfluss-Prinzip: Was in einem Jahr bezahlt wird, ist Ausgabe dieses
Jahres, was hereinkommt, Einnahme dieses Jahres. Kasmin bucht intern immer doppelt; die Einnahmen-Ausgaben-Rechnung ist nur eine Sicht auf
das Geld – **kein Schalter**, beide Sichten gibt es immer:

| Sicht | Anzahlung von 1.000,00, 2027 bezahlt, für das Ferienlager 2029 |
|---|---|
| Einnahmen-Ausgaben-Rechnung 2027 | *Unterkunft* (Ferienlager) 1.000,00 Ausgabe |
| Einnahmen-Ausgaben-Rechnung 2029 | nichts – beim Umbuchen in ihre Periode fließt kein Geld |
| Bilanz / Vermögensübersicht 31.12.2027 und 2028 | *Geleistete Anzahlungen* 1.000,00 |
| Gewinn- und Verlustrechnung 2027 / 2029 | – / *Unterkunft* 1.000,00 |
| Journal | die Anzahlung auf *Geleistete Anzahlungen → Unterkunft*, die Umbuchung am 1. Jänner 2029 |
| Statistik von *Ferienlager 2029* | *Unterkunft* 1.000,00 |

Das Beispiel aus [Anzahlungen für spätere Veranstaltungen](advanced.md#das-beispiel-eine-anzahlung-von-100000-zwei-jahre-im-voraus-ein-test-von-kasmin),
dazu 200,00 Verpflegung für 2029, am 1. April 2027 bar bezahlt, und die Rechnung über 400,00, bezahlt am 20. November 2027:

```text
 Einnahmen-Ausgaben-Rechnung 2027                        Gewinn- und Verlustrechnung 2027
   Einnahmen aus Veranstaltungen (Ferienlager) 400,00       Einnahmen aus Veranstaltungen –
   Unterkunft (Ferienlager)                −1.000,00       Unterkunft                    –
   Verpflegung (Ferienlager)                 −200,00       Verpflegung                   –
   Überschuss oder Fehlbetrag                −800,00       Ergebnis                   0,00
                                                         Vermögensübersicht 31.12.2027
                                                           Geleistete Anzahlungen  1.200,00
                                                           Erhaltene Anzahlungen     400,00
 Einnahmen-Ausgaben-Rechnung 2029                        Gewinn- und Verlustrechnung 2029
   (die Umbuchung vom 01.01.2029 ist kein Geld)            Unterkunft              1.000,00
                                                           Verpflegung               200,00
                                                           Einnahmen aus Veranstaltungen 400,00
```

Über die Jahre ergeben beide Sichten dieselbe Summe (−800,00); sie legen sie nur in verschiedene Jahre. Mit einer Kostenstelle gewählt,
zeigt die Einnahmen-Ausgaben-Rechnung die Anzahlungen auf der Kostenstelle, auf die sie gebucht wurden. Eine Rückzahlung einer Anzahlung (z. B. zahlt die
Unterkunft sie nach einer Absage zurück) ist Geld, das zurückkommt: Sie vermindert die Ausgaben des Jahres, in dem sie eingeht.

**Lassen Sie diese Behandlung von Ihrer Steuerberatung bestätigen**, wenn sie den Export prüft (siehe
[Export für die Steuerberatung](#export-für-die-steuerberatung)): Sie ist unser Verständnis des Zufluss-Prinzips für Vereine in
Österreich.

### Vermögensübersicht

Die Vermögensübersicht zeigt an einem Tag, was die Organisation **hat** und was sie **schuldet**:

- **Geld:** jedes Bank- und Kassakonto;
- **Forderungen und sonstiges Vermögen:** offene Rechnungen, Ausrüstung und jedes andere Vermögenskonto;
- **Schulden:** offene Auslagen, Guthaben, Verbindlichkeiten, Darlehen und jedes andere Verbindlichkeitskonto;
- **Reinvermögen** = Vermögen − Schulden;
- **Fonds und Eigenkapital:** wofür das Reinvermögen da ist – die Fonds, andere Eigenkapitalkonten und das noch nicht abgeschlossene
  Ergebnis. Reinvermögen und Fonds sind immer gleich; *Kontrolle (muss 0 sein)* zeigt es.

*Vergleichen mit* fügt einen zweiten Tag als zweite Spalte hinzu, z. B. den Tag vor dem Beginn der Periode. Im Beispiel oben am
31. Dezember 2027: Bank 1.280,00, Kasse 50,00 (Geld 1.330,00), Forderungen 50,00 (Summe Vermögen 1.380,00), offene Auslagen 80,00
(Schulden 80,00), Reinvermögen 1.300,00 = Allgemeiner Fonds 1.000,00 + noch nicht abgeschlossenes Ergebnis 300,00.

Die **Bilanz** hat dieselben Zahlen in der formalen Ordnung der doppelten Buchhaltung (Vermögen = Verbindlichkeiten + Eigenkapital); die
Vermögensübersicht ordnet sie so, wie das Vereinsgesetz sie neben einer Einnahmen-Ausgaben-Rechnung erwartet. Verwenden Sie die, die Ihre
Organisation braucht (siehe Tabelle oben).

### Grenzen

- **Ein Beleg teilweise bezahlt:** Bezahlt eine Buchung nur einen Teil eines offenen Postens, wird der Teil anteilig aufgeteilt – eine
  Zahlung von 200,00 auf die Rechnung aus dem Beispiel zählt als 225,00 Einnahmen aus Veranstaltungen und −25,00 Ermäßigung. Eine Zahlung,
  die keinen Beleg nennt (eingegeben ohne Belegnummer), wird anteilig auf alle offenen Posten der Person aufgeteilt.
- **Geld, das über die Periode hinaus wartet:** Ein Guthaben, das erst in einer späteren Periode verwendet wird, bleibt unter *sonstige
  Ein- und Auszahlungen* (*Guthaben*) im Jahr, in dem das Geld kam – der Bericht einer abgeschlossenen Periode ändert sich danach nie
  mehr.
- **Ausrüstung und Darlehen** bleiben mit ihrem Konto unter den sonstigen Ein- und Auszahlungen; eine Abschreibung ist nie eine Ausgabe.
  Soll kleine Ausrüstung als Ausgabe erscheinen, buchen Sie sie auf ein Aufwandskonto.
- **Rechnungen aus der Zeit vor dem Start (Zufluss-Prinzip):** Eine Rechnung, die vor dem Start der Buchhaltung ausgestellt und danach
  bezahlt wird, ist eine **Einnahme in dem Jahr, in dem das Geld eingeht** – auf dem Ertragskonto und der Kostenstelle ihrer Positionen,
  als wäre sie gebucht worden. Es zählt nur, was am Starttag offen war: die Rechnung abzüglich ihrer Zahlungen und Gutschriften aus der
  Zeit vor dem Start. Die Erfolgsrechnung ändert sich nicht (der Ertrag gehört in die Zeit vor dem Start; die Eröffnung bucht die
  Forderung gegen den Allgemeinen Fonds).

  ```text
  Sept. 2026  Rechnung R12: Einnahmen aus Veranstaltungen 200,00 + Mitgliedsbeiträge 50,00 = 250,00   (vor dem Start: nicht gebucht)
  19.10.2026  Start der Buchhaltung – Eröffnung: Forderungen Alex Ash 250,00 gegen den Allgemeinen Fonds
  05.11.2026  Zahlung 250,00
  Einnahmen-Ausgaben-Rechnung 2026/27:  Einnahmen aus Veranstaltungen 200,00, Mitgliedsbeiträge 50,00   (Einnahmen, nicht „sonstige“)
  ```

  Sind von einer Rechnung der Veranstaltung über 300,00 schon im September 100,00 bezahlt, ist die Zahlung der restlichen 200,00 im November eine
  Einnahme von 200,00 – die 100,00 gehören in die Zeit davor. Ebenso, wenn die 100,00 vom September erst später erfasst werden (z. B.
  ein alter Kontoauszug, nach dem Start importiert): Sie kommen in die Eröffnung und gleichen die Rechnung der Veranstaltung aus, nicht die anderen
  offenen Posten der Person. **Lassen Sie diese Behandlung von Ihrer Steuerberatung bestätigen**, wenn
  sie den Export prüft (sie folgt dem Zufluss-Prinzip: Einnahme im Jahr des Zuflusses).
- **Auslagen aus der Zeit vor dem Start (Zufluss-Prinzip):** Eine Auslage mit einem Beleg von vor dem Start, die am
  Starttag noch offen ist und danach ausbezahlt wird, ist eine **Ausgabe in dem Jahr, in dem sie ausbezahlt wird** – auf dem
  Aufwandskonto und der Kostenstelle der Auslage, wie bei Rechnungen. Die Erfolgsrechnung ändert sich nicht (der Aufwand gehört in die
  Zeit davor; die Eröffnung bucht das Geschuldete gegen den Allgemeinen Fonds). Eine nach dem Start abgelehnte Auslage bewegt kein Geld
  und erscheint nirgends.

  ```text
  10.09.2026  Beleg Kim: Bastelmaterial 61,70 (Konto Material)                (vor dem Start: nicht gebucht)
  19.10.2026  Start der Buchhaltung – Eröffnung: Offene Auslagen Kim 61,70 gegen den Allgemeinen Fonds
  05.11.2026  freigegeben (bucht nichts), ausbezahlt 61,70
  Einnahmen-Ausgaben-Rechnung 2026/27:  Material 61,70 Ausgabe   (nicht „Offene Auslagen aus der Zeit vor dem Start“)
  ```

- **Andere offene Posten aus der Zeit vor dem Start** (Guthaben, ungeklärte Zahlungen) erscheinen beim Ausgleich als *… aus der Zeit vor
  dem Start*.
- **Offene Perioden** sind vorläufig: Der Titel sagt es, und es können noch Buchungen dazukommen.
- Die **Umsatzsteuer** ist nicht Teil der Buchhaltung von Kasmin.

## Berichtspaket für die Rechnungsprüfung

*Finanzen → Berichte → Berichtspaket (PDF)*, Periode wählen: ein PDF für die Rechnungsprüfer:innen mit

1. einem **Deckblatt**: Organisation, Periode mit Daten und Stand (abgeschlossen am … von …, oder *offen – vorläufig*), Grund der letzten
   Wiedereröffnung, wann und von wem das Paket erstellt wurde, Kennzahlen (Einnahmen, Ausgaben und Überschuss nach Zahlung, mit Bilanz
   auch das Ergebnis der Erfolgsrechnung, Geldbestand am Anfang und am Ende, Reinvermögen, Zahl der Buchungen), **Kontrollen**, die aufgehen müssen
   (Einnahmen-Ausgaben-Rechnung, Vermögensübersicht, Journal: Soll = Haben), und dem Inhalt;
2. der Einnahmen-Ausgaben-Rechnung, der Vermögensübersicht am Anfang und am Ende der Periode, der Bilanz und der Erfolgsrechnung (nur mit
   Anlagen und Abgrenzungen), den Kostenstellen (wenn eingeschaltet), dem **Budget** (wenn Budgets verwendet werden und die Periode eines hat), dem Fondsspiegel (wenn eingeschaltet), dem
   **Anlagenspiegel** (wenn es Anlagen gibt), den offenen Posten, den **offenen Eingangsrechnungen** am letzten Tag (wenn es
   Eingangsrechnungen gibt) und der Zahl der Buchungen – das Journal selbst gibt es als Excel oder CSV.

Ein Bericht ohne Inhalt bleibt weg, damit das Paket eines kleinen Vereins kurz bleibt; der Inhalt auf dem Deckblatt sagt, was drin ist.

Jede Seite trägt den Titel, das Datum des Pakets und *Seite n / m*. Das Paket enthält Namen von Personen (offene Posten) und ist
als vertraulich gekennzeichnet. Das Erstellen wird im Protokoll vermerkt (*accounting.report_pack_created*), auch über REST
(`GET /accounting/report-pack`, als JSON oder PDF) und MCP (`get_report_pack`, der Inhalt als Tabellen). Am besten erstellen Sie es nach
dem Abschluss der Periode – davor sagt das Deckblatt, dass alle Zahlen vorläufig sind. Belegdateien sind nicht Teil des Pakets: Die
Rechnungsprüfer:innen öffnen sie unter *Finanzen → Buchungen* (*Beleg*), jede Ansicht wird protokolliert.

Wer prüft, bekommt die Rolle **Rechnungsprüfung** – sie liest die ganze Buchhaltung und ändert nichts; siehe
[Rollen und Rechte](../administration/roles.md#rechnungsprüfung).

## Export für die Steuerberatung

*Finanzen → Berichte → Export für die Steuerberatung*: alle Buchungen einer Periode als CSV-Datei (Strichpunkte), in einem von zwei
Aufbauten. Jeder Export wird im Protokoll vermerkt (*accounting.journal_exported*, mit dem Aufbau und ob Namen dabei waren); auch über
REST (`GET /accounting/journal-export`) und MCP (`export_journal`).

### Aufbau „Kasmin“: eine Zeile je Buchungszeile

Jede Zeile jeder Buchung, nach dem Datum geordnet, mit diesen Spalten – stabil: Neue Spalten kämen nur je hinten dazu. Die Datei ist
UTF-8 mit Byte-Order-Mark (Excel zeigt Umlaute richtig); Daten als `JJJJ-MM-TT`; Beträge mit zwei Nachkommastellen ohne
Tausendertrennzeichen, mit Dezimalkomma in deutschen und Dezimalpunkt in englischen Installationen.

| Nr. | Spalte | Inhalt |
|---|---|---|
| 1 | Datum | Datum der Buchung |
| 2 | Buchungsnummer | Nummern laufen über alle Jahre; die Zeilen einer Buchung haben dieselbe |
| 3 | Beleg | Belegnummer, z. B. die Rechnungsnummer |
| 4–5 | Kontonummer, Konto | das Konto der Zeile |
| 6–7 | Gegenkontonummer, Gegenkonto | das Konto auf der anderen Seite, **wenn diese Seite genau eine Zeile hat** (bei Buchungen mit zwei Zeilen immer); sonst leer |
| 8–9 | Soll, Haben | der Betrag auf seiner Seite, die andere leer |
| 10 | Kostenstelle | bei Erträgen und Aufwänden |
| 11 | Fonds | beim Eigenkapital der Fonds |
| 12 | Person | bei Forderungen, Guthaben und offenen Auslagen: die **öffentliche ID** der Person, der Name nur, wenn gewählt |
| 13 | Text | der Text der Buchung |
| 14 | Notiz der Zeile | nur mit Namen (Notizen von Rechnungszeilen nennen oft Teilnehmende) |
| 15 | Art | Eingegeben, Rechnung, Zahlung, Abschluss … |
| 16 | Storniert Buchung | bei einem Storno: die Nummer der stornierten Buchung |
| 17 | Veranstaltung | der Titel der Veranstaltung der Zeile, siehe [Die Veranstaltung einer Buchung](bookings.md#die-veranstaltung-einer-buchung) |

Der Einkauf aus [Buchungen](bookings.md#buchungen) – Verpflegung 30,00 und Material 12,50 bar bezahlt, Beleg S-17, auf der Kostenstelle
*Ferienlager*, mit den Kontonummern 5000 für Verpflegung und 2700 für die Kasse, Material ohne Nummer – wird zu:

```text
Datum;Buchungsnummer;Beleg;Kontonummer;Konto;Gegenkontonummer;Gegenkonto;Soll;Haben;Kostenstelle;Fonds;Person;Text;Notiz der Zeile;Art;Storniert Buchung;Veranstaltung
2027-03-01;1;S-17;5000;Verpflegung;2700;Kasse;30,00;;Ferienlager;;;Einkauf;;Eingegeben;;
2027-03-01;1;S-17;;Material;2700;Kasse;12,50;;Ferienlager;;;Einkauf;;Eingegeben;;
2027-03-01;1;S-17;2700;Kasse;;;;42,50;;;;Einkauf;;Eingegeben;;
```

Die Zeile der Kasse hat kein Gegenkonto: Ihre andere Seite hat zwei Zeilen.

### Aufbau für Buchhaltungsprogramme (BMD, DATEV)

Buchhaltungsprogramme importieren Buchungen als **Konto gegen Gegenkonto**: eine Zeile je Paar, der Betrag immer positiv. Kasmin ordnet die
Sollzeilen einer Buchung ihren Habenzeilen in ihrer Reihenfolge zu; eine Buchung mit mehr Zeilen wird zu mehreren Zeilen mit demselben Beleg,
und die Beträge ergeben zusammen die Buchung. Die Rechnung aus dem Beispiel (Forderungen 400,00 und Ermäßigung 50,00 gegen Einnahmen 450,00)
wird zu zwei Zeilen: 400,00 Forderungen / Einnahmen und 50,00 Ermäßigungen / Einnahmen.

Die Spalten tragen die Namen des DATEV-Buchungsstapels; bei BMD heißen dieselben Felder im Import ähnlich (Konto, Gegenkonto, Betrag,
Buchungscode, Belegnummer, Belegdatum, Text, Kostenstelle):

| Spalte | Inhalt | DATEV | BMD |
|---|---|---|---|
| Umsatz | Betrag, immer positiv, Dezimalkomma, z. B. `400,00` | Umsatz (ohne Soll/Haben-Kz) | Betrag |
| Soll/Haben-Kennzeichen | immer `S`: *Konto* im Soll, *Gegenkonto* im Haben | Soll/Haben-Kennzeichen | Buchungscode (Soll) |
| WKZ Umsatz | `EUR` | WKZ Umsatz | – |
| Konto | Nummer des Sollkontos (der Name, wenn es keine hat) | Konto | Konto |
| Gegenkonto (ohne BU-Schlüssel) | Nummer des Habenkontos | Gegenkonto | Gegenkonto |
| BU-Schlüssel | leer: Kasmin hat keine Umsatzsteuer | BU-Schlüssel | Steuercode |
| Belegdatum | Datum der Buchung, `TT.MM.JJJJ` | Belegdatum | Belegdatum |
| Belegfeld 1 | Belegnummer, sonst die Buchungsnummer (36 Zeichen) | Belegfeld 1 | Belegnummer |
| Buchungstext | Text der Buchung (60 Zeichen) | Buchungstext | Text |
| KOST1 - Kostenstelle | Name der Kostenstelle (36 Zeichen) | KOST1 | Kostenstelle |
| Kontobezeichnung … Veranstaltung | Namen der Konten, Fonds, Person, Buchungsnummer und Art von Kasmin, die Veranstaltung – für Menschen; im Import weglassen | – | – |

Die Datei ist in **Windows-1252 (ANSI)** mit Windows-Zeilenenden, wie diese Programme sie meist lesen.

```text
Umsatz;Soll/Haben-Kennzeichen;WKZ Umsatz;Konto;Gegenkonto (ohne BU-Schlüssel);BU-Schlüssel;Belegdatum;Belegfeld 1;Buchungstext;KOST1 - Kostenstelle;…
30,00;S;EUR;5000;2700;;01.03.2027;S-17;Einkauf;Ferienlager;…
12,50;S;EUR;Material;2700;;01.03.2027;S-17;Einkauf;Ferienlager;…
```

**Grenzen – bitte stimmen Sie den Import mit Ihrer Steuerberatung ab; wir konnten ihn mit diesen Programmen nicht testen:**

- Es ist **nicht** das DATEV-Format mit Kopfzeile (*EXTF*) und festen Spalten, das die Nummern der Steuerberatung und der Mandantin
  bzw. des Mandanten braucht. Beide Programme importieren eine CSV-Datei mit einer **Feldzuordnung**, die die Steuerberatung einmal mit der
  Tabelle oben einrichtet.
- Der Import braucht die **Kontonummern aus dem Kontenplan Ihrer Steuerberatung**. Geben Sie Ihren Konten diese Nummern (*Finanzen → Kontenplan → ✎ →
  Nummer*); ein Konto ohne Nummer erscheint mit seinem Namen, und der Import lehnt die Zeile ab. Das Exportfenster sagt, wie viele Konten
  der Periode keine Nummer haben.
- **Keine Umsatzsteuer:** Der Steuercode bleibt leer. Ist die Organisation umsatzsteuerpflichtig, ergänzt ihn die Steuerberatung.
- **Kostenstellen** gehen mit ihrem Namen; ein Programm, das Nummern erwartet, braucht entsprechend benannte Kostenstellen oder eine
  Zuordnung.
- Texte über 60 Zeichen und Belegnummern über 36 werden gekürzt; Zeichen, die es in Windows-1252 nicht gibt, werden zu `?` (der Aufbau
  „Kasmin“ behält alles in UTF-8).
- **Abschlüsse und Umlagen** sind Buchungen des Jahresabschlusses von Kasmin (Ergebnisse in die Fonds, siehe [Abschluss](closing.md#abschluss));
  Steuerberatungen buchen den Jahresabschluss meist selbst. Exportieren Sie vor dem Abschluss oder lassen Sie die Zeilen der Arten
  *Abschluss* und *Umlage* weg.
- Welche Sollzeile mit welcher Habenzeile ein Paar bildet, ist eine Festlegung (in der Reihenfolge der Zeilen); Beträge und Konten stimmen
  immer.

### Namen von Personen

Ohne **Mit Namen von Personen** enthält der Export keine Namen, die Kasmin selbst einfügt: In der Spalte Person steht die **öffentliche
ID** der Person (dieselbe wie in der REST-API), und die Notizen der Zeilen – die auf Rechnungszeilen oft Teilnehmende nennen – fehlen. Die
**Texte der Buchungen** bleiben, wie sie gebucht wurden; automatische Buchungen nennen dort die zahlende Person, wie es ein Kontoauszug tut,
weil die Steuerberatung sie zum Abgleich mit den Belegen braucht. Wählen Sie Namen nur, wenn die Steuerberatung sie braucht; das Protokoll
vermerkt es.
