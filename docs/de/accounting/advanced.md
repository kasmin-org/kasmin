# Für Fortgeschrittene: Anzahlungen und Anlagen

## Anzahlungen für spätere Veranstaltungen

<a id="deferrals"></a>

Nur, solange [*Anlagen und Abgrenzungen (für die Bilanz)*](chart-of-accounts.md#anlagen-und-abgrenzungen-für-die-bilanz) eingeschaltet ist.

Eine Unterkunft wird oft ein bis drei Jahre im Voraus gebucht, mit einer Anzahlung. Als Aufwand im Jahr der Zahlung gebucht, ließe sie
dieses Jahr schlechter und das Veranstaltungsjahr besser aussehen, als sie sind – und der Fonds des Ferienlagers trüge Kosten des falschen Jahres.
Umgekehrt passiert dasselbe, wenn Familien für eine Veranstaltung eines späteren Jahres bezahlen. Kasmin **grenzt** solche Beträge
deshalb selbst **ab**:

- Eine Zeile auf einem **Aufwandskonto**, deren **Veranstaltung** nach dem Ende der Periode der Buchung beginnt, wird stattdessen auf das
  Systemkonto **Geleistete Anzahlungen** (Vermögen) gebucht. Eine Zeile auf einem **Ertragskonto** kommt auf **Erhaltene Anzahlungen**
  (Verbindlichkeit). Die Zeile behält ihr eigentliches Konto, ihre Kostenstelle und ihre Veranstaltung (das Journal zeigt
  *Geleistete Anzahlungen → Unterkunft*).
- Am **ersten Tag der Periode der Veranstaltung** – sobald es diese Periode gibt – bucht Kasmin sie auf das eigentliche Konto und die
  Kostenstelle um: eine Buchung je Veranstaltung, der Art *Anzahlung umgebucht*, vom System, mit dem Datum dieses ersten Tages. Ergebnis,
  Fonds und Statistik der Veranstaltung haben sie dann im Jahr der Veranstaltung.

Woher die Zeile kommt, ist gleich: eine Eingangsrechnung oder eine Auslage mit der Veranstaltung, eine eingegebene Buchung mit der
Veranstaltung in einer Aufwandszeile, eine Rechnung für die Veranstaltung. Ohne Veranstaltung wird nichts abgegrenzt –
wählen Sie die Veranstaltung (siehe [Die Veranstaltung einer Buchung](bookings.md#die-veranstaltung-einer-buchung)).

### Das Beispiel: eine Anzahlung von 1.000,00 zwei Jahre im Voraus (ein Test von Kasmin)

Die Perioden sind Kalenderjahre. *Ferienlager 2029* beginnt am 22. Juli 2029, seine Reihe bucht auf die Kostenstelle *Ferienlager*.

```text
 2027                              2028                       2029
 ──┬───────────────────────────────┬──────────────────────────┬──────────────────────────────────────
   │10.03. Eingangsrechnung 1.000   │ nichts wird umgebucht:   │01.01. Kasmin bucht die Anzahlungen um
   │       Geleistete Anzahlungen   │ die Periode 2029 gibt    │       Unterkunft 1.000 (Ferienlager)
   │       1.000 → Unterkunft       │ es noch nicht            │         an Geleistete Anzahlungen 1.000
   │       an Verbindl. 1.000       │                          │       Erhaltene Anzahlungen 400 an
   │15.03. von der Bank bezahlt     │ Abschluss 2028:          │         Einnahmen aus Veranstaltungen 400
   │15.11. Rechnung an Zahlende 400 │  noch abgegrenzt         │22.07. das Ferienlager
   │       Forderungen an           │                          │31.12. Abschluss 2029: beides im Ergebnis
   │       Erhaltene Anzahlungen 400│                          │       von 2029, der Fonds des Ferienlagers
   │Abschluss 2027: Ergebnis        │                          │       trägt es
   │       0, Bilanz: geleistete    │                          │
   │       1.000, erhaltene 400     │                          │
```

| Tag | Buchung | Soll | Haben |
|---|---|---|---|
| 10.03.2027 | Eingangsrechnung *Hillside Lodge* mit der Veranstaltung | *Geleistete Anzahlungen* (→ Unterkunft, Ferienlager) 1.000,00 | *Verbindlichkeiten aus Lieferungen* 1.000,00 |
| 15.03.2027 | Zahlung | *Verbindlichkeiten aus Lieferungen* 1.000,00 | *Bank* 1.000,00 |
| 15.11.2027 | Rechnung an eine zahlende Person für das Ferienlager 2029 | *Forderungen* 400,00 | *Erhaltene Anzahlungen* (→ Einnahmen aus Veranstaltungen) 400,00 |
| 01.01.2029 | Anzahlung umgebucht (Kasmin) | *Unterkunft* (Ferienlager) 1.000,00 | *Geleistete Anzahlungen* 1.000,00 |
| 01.01.2029 | Anzahlung umgebucht (Kasmin, dieselbe Buchung) | *Erhaltene Anzahlungen* 400,00 | *Einnahmen aus Veranstaltungen* (Ferienlager) 400,00 |

Ergebnis: Die Erfolgsrechnungen 2027 und 2028 haben weder die 1.000,00 noch die 400,00; ihre Bilanzen zeigen *Geleistete Anzahlungen*
1.000,00 und *Erhaltene Anzahlungen* 400,00. 2029 hat Aufwand und Ertrag, und die Statistik von *Ferienlager 2029* zählt die 1.000,00
als Unterkunft. In diesem Beispiel wurde die Periode 2029 am 5. Jänner 2029 angelegt: Das Anlegen hat die Anzahlungen sofort umgebucht,
mit Datum 1. Jänner. Im Voraus angelegt (z. B. im November 2028), bucht der Nachtlauf sie am 1. Jänner um.

### Wann Kasmin umbucht

| Lage | Was passiert |
|---|---|
| Die Periode der Veranstaltung gibt es, und ihr erster Tag ist gekommen | umgebucht vom Nachtlauf, von *Fehlende Belege buchen*, beim Anlegen der Periode – und spätestens beim **Abschluss** dieser Periode, der zuerst umbucht, was fällig ist |
| Die Periode der Veranstaltung gibt es noch nicht | sie warten; die Seite *Anzahlungen* sagt *wenn ihre Periode angelegt wird* |
| Die Veranstaltung wird **verschoben**, bevor umgebucht wurde | sie folgen dem neuen Datum (gebucht wird nichts) |
| Die Veranstaltung wird in eine Periode verschoben, die **begonnen hat** (oder ins Jahr der Zahlung) | sofort umgebucht, mit dem ersten Tag dieser Periode – nie vor der letzten Buchung der Anzahlung |
| Die Veranstaltung wird nach dem Umbuchen in eine spätere Periode **verschoben** | die Umbuchung wird zurückgenommen, mit Datum heute (*Anzahlung … wieder abgegrenzt*), und sie warten auf die neue Periode |
| Die Veranstaltung wird in eine spätere Periode **verschoben**, nachdem Erträge oder Aufwände mit ihr **direkt ins Ergebnis** gebucht wurden (die Veranstaltung lag damals in der Periode der Buchung) | sie werden in ihrer Periode abgegrenzt – mit Datum heute oder, wenn heute später ist, dem letzten Tag der Periode, nie vor der letzten von ihnen – (Art *Abgegrenzt: Veranstaltung verschoben*) und warten wie eine Anzahlung auf die neue Periode; zurück in diese Periode verschoben, werden sie zurückgebucht. Nur offene Perioden: Eine abgeschlossene Periode behält ihr Ergebnis |
| Die Veranstaltung wird **abgesagt** | der Dialog beim Absagen fragt *Anzahlungen sofort ins Ergebnis buchen?* mit einem Häkchen je Anzahlung und hält die anderen an ([Kalender → Anzahlungen einer abgesagten Veranstaltung](../events/calendar.md#anzahlungen-einer-abgesagten-veranstaltung)); angehalten bucht Kasmin sie nicht mehr um, *Findet doch statt* hebt das auf. Auch von Hand: *Finanzen → Buchungen → Anzahlungen → Anhalten*. Eine Rückzahlung, **mit der Veranstaltung** gebucht, solange sie noch in einer späteren Periode liegt, nimmt die Anzahlung von selbst zurück (die Gutschrift kommt auch auf *Geleistete Anzahlungen*). Was verloren ist: **Jetzt ins Ergebnis buchen** (Datum und Grund) – auf das eigentliche Konto und die Kostenstelle, endgültig |
| Eine Buchung für eine Veranstaltung, deren Periode schon begonnen hat (ein alter Beleg, spät gebucht) | in ihrem eigenen Jahr abgegrenzt und sofort ins Jahr der Veranstaltung umgebucht |

*Finanzen → Buchungen → Anzahlungen* zeigt jede Veranstaltung mit Abgrenzungen: die Beträge auf beiden Konten, den Tag der Umbuchung und das
Anhalten. Die **Abschlussvorschau** zeigt *In diese Periode umgebuchte Anzahlungen* (gebucht oder *beim Abschluss*) und *In spätere
Perioden abgegrenzte Anzahlungen* und warnt, wenn eine Veranstaltung der Periode angehalten ist.

**Korrigiert wird über die Belege**, wie immer: Die Gutschrift einer abgegrenzten Rechnung wird ebenfalls abgegrenzt (oder nimmt, wenn
schon umgebucht wurde, den Ertrag im Jahr der Veranstaltung zurück), das Storno einer eingegebenen Buchung geht über das eigentliche
Konto zurück. Auf den beiden Systemkonten wird nichts eingegeben – Kasmin führt sie.

### Grenzen und Vorteile

- **Vorteile:** Das Ergebnis jedes Jahres, die Fonds und die Statistik je Veranstaltung stimmen ohne eine Buchung von Hand; die Bilanz
  zeigt dazwischen den Anspruch (geleistete) und die Verpflichtung (erhaltene Anzahlungen).
- **Nur mit Veranstaltung:** Die Veranstaltung muss es geben, wenn die Anzahlung gebucht wird – legen Sie die Veranstaltung des
  übernächsten Jahres früh an, als Entwurf. Eine Anzahlung ohne Veranstaltung ist Aufwand ihres Jahres.
- **Nach Zahlung:** Die Einnahmen-Ausgaben-Rechnung zählt Geld, wenn es fließt: Die Anzahlung ist Geld, das 2027 gegangen ist,
  also **Ausgabe von 2027** auf dem Konto, auf das sie im Ergebnis geht (*Unterkunft*, Kostenstelle *Ferienlager*) – eine erhaltene
  Anzahlung ist Einnahme des Jahres, in dem sie eingeht. Die Abgrenzung bleibt in Bilanz, Vermögensübersicht, Journal und Statistik der
  Veranstaltung; siehe [Anzahlungen nach dem Zufluss-Prinzip](reports.md#anzahlungen-nach-dem-zufluss-prinzip).
- **Daten der Perioden:** Ändern sich die Daten einer Periode, nachdem Kasmin Anzahlungen in sie umgebucht hat, behält die Umbuchung
  ihren Tag.
- Belege von vor dem Beginn der Buchhaltung werden nicht abgegrenzt (sie gehören in die Zeit davor, siehe die Eröffnung). Anlagen,
  Umlagen und Abschlüsse werden nie abgegrenzt.
- REST und MCP: `GET /accounting/deferrals` (`list_deferrals`), `POST /accounting/deferrals/{event}/hold` mit `hold` true oder false
  (`hold_deferrals`), `POST /accounting/deferrals/{event}/write-off` mit `date` und `reason` (`write_off_deferrals`; braucht zusätzlich `approvals:decide`, 0.42); jede Zeile einer
  Buchung hat `real_account`; die Abschlussvorschau hat `deferrals` mit `moved` und `carried`.

### Mitgliedsbeiträge für eine spätere Periode

Ein Mitgliedsbeitrag nennt seinen Zeitraum (Monat, Quartal, Halbjahr oder Jahr, siehe
[Mitgliedschaften](../people/memberships.md#das-beitragsintervall)). Eine Rechnung, die **vor ihrem Zeitraum** entsteht und deren Zeitraum in
einer **späteren Buchungsperiode** liegt als der Tag der Rechnung, wird genauso abgegrenzt – ohne Veranstaltung: Der Ertrag geht auf
**Erhaltene Anzahlungen** mit dem ersten Tag des Beitragszeitraums, und Kasmin bucht ihn am **ersten Tag der Buchungsperiode**
dieses Tages auf das Ertragskonto der Mitgliedsart (und ihre Kostenstelle) um, eine Buchung je Tag, Art *Anzahlung umgebucht*,
Text *Mitgliedsbeiträge für den Zeitraum ab 01.01.2028 in ihre Buchungsperiode 2028 umgebucht*. Der nächtliche Lauf, *Fehlende
Belege buchen* und der Abschluss buchen sie um, wie bei Veranstaltungen.

```text
 Perioden sind Kalenderjahre; Monatsbeitrag 10,00, 5 Tage vor dem Monat verrechnet

 27.12.2027  Rechnung „Mitgliedsbeitrag Jänner 2028“    Forderungen 10,00 an Erhaltene Anzahlungen 10,00 (→ Mitgliedsbeiträge, ab 01.01.2028)
 26.11.2027  Rechnung „Mitgliedsbeitrag Dezember 2027“  Forderungen 10,00 an Mitgliedsbeiträge 10,00   (gleiche Buchungsperiode: sofort Ertrag)
 31.12.2027  Abschluss 2027: der Jänner-Beitrag steht in der Bilanz (Erhaltene Anzahlungen 10,00), nicht im Ergebnis 2027
 01.01.2028  Kasmin bucht um                            Erhaltene Anzahlungen 10,00 an Mitgliedsbeiträge 10,00
```

- Nichts wird abgegrenzt, wenn der Beitragszeitraum in der Buchungsperiode der Rechnung liegt – mit Perioden von Oktober bis
  September ist ein im Dezember verrechneter Jänner-Beitrag sofort Ertrag dieser Periode.
- Eine **Gutschrift** vor dem Umbuchen wird mit demselben Tag abgegrenzt und hebt die Abgrenzung auf; nach dem Umbuchen nimmt sie den
  Ertrag in der Periode des Beitrags zurück.
- Das Umbuchen wartet, solange es die Buchungsperiode des Beitrags nicht gibt (rechtzeitig anlegen); die Beitrittsgebühr und
eine Rechnung über ein ganzes Jahr ohne Tage werden nie abgegrenzt.
- Die Seite *Anzahlungen* und die Vorschau des Abschlusses zeigen die abgegrenzten Mitgliedsbeiträge als eigene Zeile je erstem Tag
  ihres Zeitraums – *Mitgliedsbeiträge ab 01.01.2028*, mit dem Tag der Umbuchung; REST: `membership_fees` in
  `GET /accounting/deferrals` und in der Vorschau des Abschlusses.

## Anlagen und Abschreibungen

Zelte, ein Beamer, ein Anhänger, die Küchenausstattung des Ferienlagers: Dinge, die der Verein einmal kauft und viele Jahre
nutzt. Ihren ganzen Preis im Jahr des Kaufs als Aufwand zu buchen, ließe dieses Jahr sehr teuer und die folgenden zu
billig aussehen. Kasmin führt sie darum in einem **Anlagenverzeichnis** und verteilt die Anschaffungskosten auf die Jahre
der Nutzung – die **Abschreibung**. Ein Zelt um 1.200,00, das fünf Jahre hält, kostet jedes Jahr 240,00, und die Bilanz
zeigt, was das Zelt noch wert ist.

Wer es nutzen kann: *Finanzen → Buchungen → Anlagen* für die Rollen mit dem Recht *Finanzen*; die *Rechnungsprüfung* sieht alles,
ändert aber nichts. Die Buchhaltung muss begonnen haben (eine erste Periode).

**Zuerst einschalten:** *Finanzen → Einstellungen → Buchhaltung → Anlagen und Abgrenzungen (für die Bilanz)*; in einer neuen
Installation aus, weil nur eine Bilanz sie braucht ([Buchhaltung](chart-of-accounts.md#anlagen-und-abgrenzungen-für-die-bilanz)).

### 1. Was ist eine Anlage?

Etwas, das der Verein **länger als ein Jahr nutzt** und das **genug wert** ist, um es zu führen: ein großes Zelt, ein
Beamer, ein Boot, ein Anhänger. Kleines – ein Seil, ein Ball, ein billiger Campingkocher – ist einfach Aufwand (eine
Auslage oder eine Eingangsrechnung auf ein Aufwandskonto).

Viele Länder erlauben, **geringwertige Wirtschaftsgüter** sofort als Aufwand zu buchen (in Österreich bis 1.000 € ohne
Umsatzsteuer, in Deutschland bis 800 €; andere Länder anders). Kasmin entscheidet das nicht: Buchen Sie solche Dinge auf
ein Aufwandskonto. Klären Sie die für Sie geltenden Grenzen mit Ihrer Steuerberatung.

### 2. Eine Anlage erfassen

*Finanzen → Buchungen → Anlagen → Anlage erfassen*:

| Feld | Bedeutung |
|---|---|
| Bezeichnung | z. B. *Zelt „Big Top“*; mit Inventarnummer, wenn es eine gibt |
| Angeschafft am | der Tag des Kaufs; die Abschreibung beginnt in diesem Monat |
| Anschaffungskosten | der Preis samt allem, was nötig ist, um sie zu nutzen (Lieferung, Aufbau) |
| Nutzungsdauer (Jahre) | wie lange sie genutzt wird, 1 bis 100 Jahre (Abschreibungstabellen geben Anhaltspunkte, z. B. Zelte 5, ein Beamer 3) |
| Anlagenkonto | wo sie in der Bilanz steht: *Ausstattung (Anlagen)* oder ein eigenes Anlagenkonto (z. B. *Zelte*) |
| Abschreibungskonto | das Aufwandskonto der Abschreibung, Vorschlag *Abschreibungen* |
| Kostenstelle | wofür sie genutzt wird (z. B. *Ferienlager*); ihre Abschreibung wird jedes Jahr dort gebucht |
| Die Anschaffung | wie der Kauf in den Büchern steht (siehe unten) |
| Buchwert zu Beginn der Buchhaltung | nur für etwas, das vor der ersten Periode gekauft wurde (Abschnitt 6) |
| Notiz | was man sich merken will (wo sie gelagert ist, Seriennummer) |

**Wie der Kauf in die Bücher kommt** – es gibt drei Wege, damit nichts doppelt gebucht wird:

1. **Mit einer Eingangsrechnung** (der übliche Weg): Tragen Sie die Rechnung unter *Eingangsrechnungen* ein und wählen Sie
   statt eines Aufwandskontos das **Anlagenkonto**. Das Formular fragt dann nach Bezeichnung, Nutzungsdauer und
   Abschreibungskonto und erfasst die Anlage mit der Rechnung: angeschafft am Rechnungsdatum, Anschaffungskosten = Betrag
   der Rechnung. Gebucht wird *Ausstattung an Verbindlichkeiten aus Lieferungen*; die Zahlung folgt wie bei jeder
   Eingangsrechnung.
2. **Jetzt von einem Bank- oder Kassakonto gebucht**: für etwas, das direkt bezahlt wurde (im Geschäft, mit Karte). Kasmin
   tippt die Buchung *Ausstattung an Bank* (oder *Kasse*) für Sie ein. Es ist eine gewöhnliche eingegebene Buchung: Sie
   finden sie unter *Buchungen*. Storniert wird sie nur zusammen mit der Anlage – *Löschen* bei der Anlage storniert sie;
   allein stornieren wird abgelehnt, weil das Verzeichnis sonst eine Anlage behielte, deren Kauf nicht mehr in den Büchern steht.
3. **Schon gebucht**: Der Kauf steht schon in den Büchern – eine früher eingegebene Buchung, eine korrigierte Auslage oder
   die **Eröffnungsbuchung** für Dinge von vor dem Beginn der Buchhaltung. Kasmin bucht dann für den Kauf nichts.

Warum sowohl Eingangsrechnung als auch eingegebene Buchung: Die meisten Käufe kommen mit einer Rechnung, und die muss
ohnehin bezahlt werden – einmal eingetragen, ist der Kauf gebucht und die Anlage erfasst. Was gleich bezahlt wurde, hat
keine Eingangsrechnung, und was vor Kasmin gekauft wurde, steht in der Eröffnungsbuchung; dafür genügt der Eintrag im
Verzeichnis. Wie auch immer: Der Anlagenspiegel (Abschnitt 7) vergleicht das Verzeichnis mit den Anlagenkonten und zeigt
einen Unterschied, wenn ein Kauf fehlt oder doppelt gebucht ist.

### 3. Wie Kasmin abschreibt: monatsweise

Die Anschaffungskosten werden **gleichmäßig auf die Monate** der Nutzungsdauer verteilt (lineare Abschreibung):

- Nutzungsdauer × 12 Monate; jeder Monat bekommt denselben Anteil;
- der **Monat der Anschaffung zählt voll**, egal an welchem Tag gekauft wurde;
- der **Monat eines Abgangs zählt nicht mehr** (Abschnitt 5);
- ein Monat gehört zu der Periode, die seinen **ersten Tag** enthält – der Monat der Anschaffung zur Periode des
  Anschaffungstags.

```
Zelt, gekauft am 15. März 2027 um 1.200,00, Nutzungsdauer 5 Jahre = 60 Monate zu 20,00

2027  Mär ████ Apr ████ … Dez ████    10 Monate  200,00   Buchwert 31.12.2027  1.000,00
2028  Jän ████ …          Dez ████    12 Monate  240,00                          760,00
2029                                  12 Monate  240,00                          520,00
2030                                  12 Monate  240,00                          280,00
2031                                  12 Monate  240,00                           40,00
2032  Jän ████ Feb ████                2 Monate   40,00                            0,00
                                                1.200,00
```

**Cent:** Was bis zu einem Tag fällig ist, ist immer *Anschaffungskosten × bisherige Monate / alle Monate*, auf den Cent
gerundet. Darum geht nie ein Cent verloren: Ein Beamer um 1.000,00 auf 3 Jahre wird mit 333,33, 333,34 und 333,33
abgeschrieben – genau 1.000,00.

**Warum monatsweise** (und nicht in ganzen Jahren): Perioden können in Kasmin an jedem Tag beginnen, und die erste kann
kurz sein; gekauft wird mitten im Jahr. Monate geben für jede Periode den genauen Betrag, wie lang sie auch ist, und sind
leicht nachzurechnen. Das deutsche Steuerrecht schreibt im Jahr der Anschaffung die monatsgenaue Abschreibung vor; das
österreichische erlaubt eine Vereinfachung (ein ganzes Jahr, wenn die Anlage mehr als sechs Monate des Jahres genutzt
wurde, sonst ein halbes – die *Halbjahresregel*), die Kasmin nicht anwendet. Für die Bücher eines Vereins ist die
monatsweise Abschreibung der genaue Wert; fragen Sie Ihre Steuerberatung, ob Sie für die Steuer die Halbjahresregel
brauchen.

**Perioden, die mitten im Monat beginnen:** Mit Perioden vom 19. Oktober bis 18. Oktober beginnt der November am 1.
November und gehört zur Periode dieses Tages; ein am 25. Oktober gekauftes Zelt zählt den Oktober in der Periode des 25.
Oktober. Diese Periode bekommt dann 13 Monate des Zelts (Oktober bis Oktober), alle späteren 12 – die Summe sind
trotzdem die Anschaffungskosten.

### 4. Abschreibung beim Abschluss

Die Abschreibung einer Periode wird **beim Abschluss** gebucht, eine Buchung je Anlage, mit dem letzten Tag der Periode:

| Konto | Soll | Haben |
|---|---|---|
| das Abschreibungskonto (Kostenstelle der Anlage) | Betrag | |
| das Anlagenkonto | | Betrag |

Die **Abschlussvorschau** (*Buchungsperioden → Abschließen*) zeigt sie zuerst – jede Anlage mit Betrag und Kostenstelle –, und
die Ergebnisse der Kostenstellen in der Vorschau enthalten sie schon:

```
Periode abschließen
  0. Anzahlungen der Veranstaltungen       zuerst in die Periode umgebucht (siehe Finanzen → Buchungen → Anzahlungen)
  1. Abschreibung der Anlagen              gebucht auf die Kostenstelle jeder Anlage
  2. Umlage der umgelegten Kostenstellen   auch die Abschreibung der Verwaltung wird umgelegt
  3. Ergebnisse in die Fonds               Erträge und Aufwände wieder auf 0
```

Ein Beamer der *Verwaltung* (eine Kostenstelle, die umgelegt wird) wird darum wie ihre anderen Kosten auf die Projekte
verteilt. **Wiedereröffnen** einer Periode entfernt ihre Abschreibung mit den anderen Buchungen des Abschlusses; der
nächste Abschluss bucht sie neu. Zwischen zwei Abschlüssen stehen die Anlagenkonten wie beim letzten Abschluss; das
Verzeichnis zeigt schon den Buchwert von heute.

**Nachholen.** Der Abschluss bucht alles, was **seit dem Beginn der Buchhaltung** fällig und noch nicht gebucht ist – meist nur
die Monate der Periode. Eine Anlage, die erst nach dem Abschluss ihres Anschaffungsjahres erfasst wird (die Anschaffung war
*schon gebucht*, der Eintrag ins Verzeichnis vergessen), bekommt die Abschreibung der abgeschlossenen Jahre mit dem nächsten
Abschluss, auf der Kostenstelle der Anlage; ein Abgang holt genauso nach. In eine abgeschlossene Periode wird nichts gebucht.

```
Zelt, gekauft am 15. März 2027 um 1.200,00 (5 Jahre, 20,00 im Monat); 2027 am 15. Jänner 2028 ohne es abgeschlossen;
erfasst am 1. März 2028 mit „schon gebucht“

Abschluss 2028   Abschreibung 440,00 = 200,00 (März bis Dezember 2027) + 240,00 (2028)    Buchwert 760,00
Abschluss 2029   Abschreibung 240,00                                                 Buchwert 520,00
```

Der Anlagenspiegel 2027 zeigt das Zelt nach Plan (Ende 1.000,00) und darunter den Unterschied zum Anlagenkonto, das bis zum
Abschluss 2028 die ganzen 1.200,00 hat.

### 5. Abgang und Verkauf

*Abgang / Verkauf* bei einer Anlage – sie wurde verkauft, verschenkt, ist kaputt oder verloren: der Tag, der Erlös eines
Verkaufs (falls es einen gibt) mit dem Bank- oder Kassakonto, auf dem er eingegangen ist, und was passiert ist. Kasmin
bucht sofort:

| Was | Soll | Haben |
|---|---|---|
| Abschreibung dieser Periode bis zum Monat vor dem Abgang | Abschreibungen (Kostenstelle) | Anlagenkonto |
| der restliche Buchwert | Buchwert ausgeschiedener Anlagen (Kostenstelle) | Anlagenkonto |
| der Erlös eines Verkaufs | das Bank- oder Kassakonto | Erlöse aus Anlagenverkäufen (Kostenstelle) |

Danach ist das Anlagenkonto frei von der Anlage, und der Abschluss bucht für sie nichts mehr. Dass der Erlös ein Ertrag
und der Buchwert ein Aufwand ist (statt nur des Unterschieds), zeigt beides in der Erfolgsrechnung, wie es üblich ist.
*Abgang rückgängig machen* storniert diese Buchungen, solange die Periode des Abgangs offen ist; die Anlage wird dann beim
Abschluss wieder abgeschrieben.

### 6. Anlagen von vor dem Beginn der Buchhaltung

Was der Verein schon besitzt, wenn er mit Kasmin beginnt, wird mit dem echten Anschaffungsdatum und den
Anschaffungskosten erfasst und *schon gebucht*:

- **Nach dem Plan** (*Buchwert zu Beginn* leer): Was vor der ersten Periode fällig war, gilt als damals abgeschrieben; das
  Verzeichnis zeigt den **Buchwert zu Beginn**, den Sie als Buchung am Starttag eingeben (*Ausstattung* an *Fonds*; die
  Eröffnung, die Kasmin anlegt, enthält ihn nicht).
- **Mit Eröffnungswert**: Wenn die bisherigen Bücher einen anderen Wert zeigen (z. B. eine andere Software, die
  Halbjahresregel), tragen Sie ihn als *Buchwert zu Beginn der Buchhaltung* ein. Kasmin schreibt diesen Wert gleichmäßig
  über die restlichen Monate der Nutzungsdauer ab.

Beispiel: ein Anhänger, gekauft am 1. Juli 2024 um 3.000,00, Nutzungsdauer 10 Jahre (120 Monate zu 25,00), Buchhaltung
ab 1. Jänner 2027. Nach dem Plan waren davor 30 Monate fällig (750,00): Der Buchwert zu Beginn ist 2.250,00, und 2027
bekommt 300,00. Mit einem Eröffnungswert von 2.000,00 werden die 2.000,00 auf die 90 restlichen Monate verteilt: 2027
bekommt 266,67.

**Den Beginn verschieben** (eine frühere erste Periode oder andere Daten der ersten): Ein Eröffnungswert ist der Wert am ersten
Tag der Buchhaltung – mit einem anderen ersten Tag bedeutete er etwas anderes oder gar nichts mehr, bei einer Anlage, die nun
innerhalb der Buchhaltung gekauft ist. Kasmin lehnt das Verschieben darum ab, solange eine Anlage einen hat, und nennt die
Anlagen. Leeren Sie bei ihnen *Buchwert zu Beginn*, verschieben Sie den Beginn und tragen Sie den Wert am neuen ersten Tag ein
(nach dem Plan zeigt ihn das Verzeichnis sofort). Im Beispiel: Mit der Buchhaltung ab 1. Jänner 2026 ergibt der Plan 18 Monate
davor (450,00) und einen Buchwert zu Beginn von 2.550,00.

### 7. Der Bericht: Anlagenspiegel

*Finanzen → Berichte → Anlagenspiegel* für eine Periode zeigt jede Anlage mit **Buchwert zu Beginn**, **Zugängen**
(in der Periode gekauft), **Abschreibung**, **Abgängen** (Buchwert, der ausgeschieden ist) und **Buchwert am Ende** – den
*Anlagenspiegel*, den die Rechnungsprüfung erwartet. Unter der Summe steht der **Stand jedes Anlagenkontos** in den
Büchern und, wenn er vom Verzeichnis abweicht, der Unterschied. Solange die Periode offen ist, ist der Bericht
*vorläufig*: Ihre Abschreibung wird beim Abschluss gebucht, die Konten sind also noch um sie höher. Excel, CSV und PDF wie
bei jedem Bericht.

### 8. Beispiel, Schritt für Schritt

Erfundene Zahlen; die Perioden sind Kalenderjahre, der Verein hat die Kostenstellen *Ferienlager* (trägt sein Ergebnis)
und *Verwaltung* (wird umgelegt, der Rest an das Ferienlager).

1. Am 15. März 2027 kauft der Verein ein **Zelt** um 1.200,00 (5 Jahre, *Ferienlager*), bezahlt von der Bank: *Anlage
   erfassen*, *jetzt von Bank gebucht*: **Ausstattung 1.200,00 an Bank 1.200,00**.
2. Am 1. Jänner 2027 hat er einen **Beamer** um 1.000,00 gekauft (3 Jahre, *Verwaltung*), ebenfalls von der Bank.
3. Die Verwaltung hat außerdem Porto um 66,67 bezahlt.
4. **Abschluss 2027**: Die Vorschau zeigt die Abschreibung *Zelt 200,00* und *Beamer 333,33*. Die Verwaltung hat Kosten
   von 400,00 (66,67 + 333,33), die auf das Ferienlager umgelegt werden; das Ferienlager endet mit −600,00 (200,00 eigene und
   400,00 umgelegte), die in seinen Fonds gehen. Gebucht wird **Abschreibungen (Ferienlager) 200,00 an Ausstattung** und
   **Abschreibungen (Verwaltung) 333,33 an Ausstattung**. Die Ausstattung ist jetzt 1.666,67 wert – der Bericht zeigt
   1.000,00 für das Zelt und 666,67 für den Beamer, und das Konto stimmt damit überein.
5. 2028: Das Zelt bekommt 240,00.
6. Am 10. Juli 2029 wird das Zelt **um 500,00 bar verkauft**. Kasmin bucht **Abschreibungen 120,00** (Jänner bis Juni),
   **Buchwert ausgeschiedener Anlagen 640,00** (1.200,00 abzüglich 28 Monaten zu 20,00) und **Kasse 500,00 an Erlöse aus
   Anlagenverkäufen**. Das Ferienlager zeigt den Verlust: 120,00 + 640,00 − 500,00 = 260,00. Der Bericht 2029 zeigt für
   das Zelt: Beginn 760,00, Abschreibung 120,00, Abgang 640,00, Ende 0,00.

Diese Beispiele sind Tests von Kasmin.

### 9. Gut zu wissen – und die Grenzen

- **Nur lineare Abschreibung nach Monaten.** Keine degressive oder Sonderabschreibung, keine Zuschreibung, keine
  Halbjahresregel (Abschnitt 3).
- **Kein Teilabgang.** Geht nur ein Teil einer Anlage (zwei von fünf Zelten), erfassen Sie die Teile als eigene Anlagen.
- **Änderungen:** Bezeichnung, Notiz, Kostenstelle und Abschreibungskonto lassen sich immer ändern (sie gelten für das,
  was ab dann gebucht wird). Datum, Anschaffungskosten und Anlagenkonto nur, solange Kasmin für den Kauf nichts gebucht hat;
  Nutzungsdauer und Eröffnungswert nur, solange keine Abschreibung gebucht ist. Eine falsche Anlage lässt sich nur löschen,
  solange für sie nichts gebucht ist – eine Buchung des Kaufs, die Kasmin eingetippt hat, wird mit storniert; eine aus einer
  Eingangsrechnung geht mit der Stornierung der Rechnung.
- Ein **Skonto oder eine Gutschrift** auf die Rechnung einer Anlage senkt ihre Anschaffungskosten – nur vor ihrer ersten
  Abschreibung.
- **Keine Umsatzsteuer:** Anschaffungskosten sind, was bezahlt wurde.

### 10. REST-API und MCP

Berechtigungen `finance:read` / `finance:write`; siehe [REST-API](../api/rest.md).

- `GET /accounting/assets` (`disposed`, `account`): mit `book_value` (heute, nach dem Plan), `start_value`,
  `depreciation_per_year` und der Anschaffung.
- `POST /accounting/assets` (`name`, `acquired_on`, `cost`, `useful_life_years`, `account`, `depreciation_account`,
  `cost_center`, `acquisition` = `existing` oder `booking` mit `paid_from`, `opening_value`, `note`),
  `PATCH /accounting/assets/{id}`, `DELETE /accounting/assets/{id}`.
- `POST /accounting/assets/{id}/dispose` (`date`, `proceeds`, `account`, `note`), `POST /accounting/assets/{id}/undo-disposal`.
- Eine Eingangsrechnung auf ein Anlagenkonto: `POST /accounting/supplier-invoices` mit `asset` (`useful_life_years`,
  `name`, `depreciation_account`).
- Die Abschlussvorschau `GET /accounting/periods/{id}/closing` enthält `depreciation`; der Bericht
  `GET /accounting/reports/fixed_assets` (`period`).

MCP-Werkzeuge: `list_fixed_assets`, `create_fixed_asset`, `update_fixed_asset`, `delete_fixed_asset`, `dispose_fixed_asset`,
`undo_asset_disposal`.
