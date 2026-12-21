# Mitgliedschaften

*Personen → Person → Mitgliedschaften* und *Personen → Mitgliedsarten*. Eine Mitgliedschaft sagt, dass eine Person von einem
ersten bis zu einem letzten Tag Mitglied einer **Mitgliedsart** ist (mit den Standardinhalten: *Ordentliches Mitglied*,
*Außerordentliches Mitglied*, *Ehrenmitglied*). Mitgliedschaften entscheiden, wer den Mitgliedsbeitrag zahlt, wer in Gruppen
mit der Regel *Mitgliedschaft* ist und was die Personenseite und die Personenliste zeigen.

Eine Mitgliedschaft ist entweder **dauerhaft** – sie läuft, bis sie beendet wird – oder **für die Dauer einer
Veranstaltung**: Dann hat eine Anmeldung sie angelegt, nur für die Tage dieser Veranstaltung (siehe
[Mitgliedschaft für die Dauer einer Veranstaltung](memberships.md)). Beide verwenden dieselben Arten; eine Art genügt
für dauerhafte Mitglieder und für Mitglieder eines einzelnen Lagers.

## Mitglied, Eintrittsdatum, Austrittsdatum

Kasmin führt dafür kein Feld. Es rechnet sie bei jeder Anzeige aus den Mitgliedschaften aus; sie stimmen daher, sobald
eine Mitgliedschaft hinzugefügt, korrigiert oder gelöscht ist:

| Was | Wie es berechnet wird |
|---|---|
| **Mitglied** | *läuft* (eine Mitgliedschaft läuft heute, mit ihrer Art), *beginnt am …*, *beendet am …* oder *nie Mitglied* |
| **Eintrittsdatum** | der erste Tag der ersten dauerhaften Mitgliedschaft |
| **Austrittsdatum** | der letzte Tag der letzten dauerhaften Mitgliedschaft – nur solange keine dauerhafte mehr offen ist |

Mitgliedschaften für die Dauer einer Veranstaltung zählen für die beiden Daten nicht: Wer nur für ein Lager Mitglied war,
ist nie eingetreten. Eine Mitgliedschaft, die am Tag vor ihrem ersten Tag endet, kam nie zustande und zählt nirgends.

Beispiel: Kim war vom 01.09.2018 bis 28.02.2023 *Außerordentliches Mitglied* und ist seit 01.03.2023 *Ordentliches
Mitglied* → *Ordentliches Mitglied – läuft*, Eintrittsdatum 01.09.2018, kein Austrittsdatum.

Die Daten stehen auf der Personenseite, als Spalten in der Personenliste (und damit in ihrem Export), als Spalten in den
Listen einer Veranstaltung und in eigenen Listen und als Platzhalter in Mails (`{{ recipient.member_since }}`,
`{{ recipient.member_until }}`).

## Eine Mitgliedschaft zur selben Zeit

Eine Person hat **an jedem Tag höchstens eine Mitgliedschaft**, gleich welcher Art. Ein Ehrenmitglied ist eine eigene Art,
nichts Zusätzliches zu *Ordentliches Mitglied*; Funktionen wie der Vorstand sind [Rollen](../administration/roles.md), keine Mitgliedschaften.
Wer am 30. Juni austritt und am 1. September wieder eintritt, hat zwei Mitgliedschaften nacheinander.

Eine Mitgliedschaft **läuft** von ihrem ersten bis zu ihrem letzten Tag (der letzte Tag zählt ganz), **beginnt später**
davor und ist danach **beendet**. Beenden löscht nichts: Der Verlauf bleibt.

### Ein Wechsel der Art

Wer eine Mitgliedschaft einer **anderen Art** hinzufügt, während an deren erstem Tag eine läuft, wechselt die Art: Die
laufende Mitgliedschaft endet **am Tag davor**, die neue beginnt an ihrem ersten Tag.

```text
vorher   Ordentliches Mitglied   2020-01-01 ──────────────────────────────────▶ (offen)
         Mitgliedschaft hinzufügen: Ehrenmitglied, erster Tag 2027-04-01
nachher  Ordentliches Mitglied   2020-01-01 ──────────────── 2027-03-31
         Ehrenmitglied                                        2027-04-01 ─────▶ (offen)
```

Ein Wechsel der Art kostet **keine Beitrittsgebühr** – die Person ist schon Mitglied (am Tag vor dem neuen ersten Tag läuft
eine dauerhafte Mitgliedschaft). Nach einer Lücke von einem Tag oder mehr, oder nach einer Mitgliedschaft nur für die Dauer
einer Veranstaltung, ist es ein neuer Eintritt mit der Beitrittsgebühr der Art.

Alles andere, was einer Person an einem Tag zwei Mitgliedschaften gäbe, wird mit einer Meldung abgelehnt (REST und MCP: 422,
Feld `type`): dieselbe Art noch einmal im Zeitraum, oder eine Mitgliedschaft, die am oder vor dem ersten Tag einer
vorhandenen beginnt. Nichts wird von selbst beendet oder gelöscht. Das gilt auf jedem Weg – Personenseite, Import,
Beitrittsformular, REST und MCP. Eine Mitgliedschaft für die Dauer einer Veranstaltung entsteht nur für Personen, die an
deren erstem Tag kein Mitglied sind, und sie endet am Tag, bevor eine dauerhafte Mitgliedschaft während der Veranstaltung
beginnt.

*Verwaltung → Systemstatus* warnt vor Personen mit **gleichzeitigen Mitgliedschaften** (nur in Daten aus der Zeit vor
dieser Regel möglich) und listet sie; korrigieren Sie sie auf der Personenseite.

## Auf der Personenseite

Oben zeigt die Seite **Mitglied**, **Eintrittsdatum** und – bei Ausgetretenen – **Austrittsdatum**. Darunter listet
*Mitgliedschaften* jede Mitgliedschaft, die neueste zuerst:

```text
Ordentliches Mitglied                             seit 01.03.2023              läuft
Außerordentliches Mitglied                        01.09.2018 bis 28.02.2023    beendet
Ferienlager 2015 (Außerordentliches Mitglied)     01.08.2015 bis 08.08.2015    beendet
```

| Aktion | Was passiert |
|---|---|
| *Mitgliedschaft hinzufügen* | Art, erster Tag (Vorgabe heute), optional letzter Tag; bei einer Art mit Beitrittsgebühr auch die Beitrittsgebühr dieser Mitgliedschaft |
| *Mitgliedschaft beenden* | der letzte Tag, Vorgabe heute |
| *Bearbeiten* | korrigiert die Art, den ersten oder den letzten Tag |
| *Löschen* | für eine irrtümlich eingetragene Mitgliedschaft; zum Beenden geben Sie ihr einen letzten Tag |

Eine Mitgliedschaft für die Dauer einer Veranstaltung nennt die Veranstaltung und führt zu ihr. Sie folgt der Anmeldung und
wird dort geändert, nicht hier.

**Eine neue Person**: Das Formular *Person anlegen* hat *Mitgliedsart* und *Eintrittsdatum*. Die Art zu wählen genügt,
damit die neue Person ab diesem Tag Mitglied ist; ohne Art ist sie kein Mitglied.

Eine **Mitgliedsnummer** ist ein Stammdatenfeld der Art *Automatische Nummer*; mit den Standardinhalten bekommt eine Person
die nächste Nummer mit der ersten dauerhaften Mitgliedschaft (siehe [Stammdatenfelder](person-fields.md)).

## In der Personenliste

*Personen → Personen* hat die Spalte **Mitgliedschaft** (die Art; *(beendet)* oder *(beginnt später)*, wenn sie nicht läuft;
eine Mitgliedschaft für die Dauer einer Veranstaltung mit dem Namen der Veranstaltung) und, zunächst ausgeblendet,
**Eintrittsdatum** und **Austrittsdatum**.

Der Filter **Mitgliedschaft** findet Personen nach ihrem Mitgliedsstatus (*läuft*, *beendet*, *beginnt später*, *keine
Mitgliedschaft*), einer Art oder aller Arten, an einem **Stichtag** (leer = heute) oder in einem **Zeitraum**:

- **Wer war 2015 Mitglied?** Mitgliedsstatus *läuft*, *Ganzes Jahr* 2015 (trägt 01.01.2015 bis 31.12.2015 ein). Gefunden
  wird, wer an mindestens einem Tag des Jahres Mitglied war – auch wer in dem Jahr nur für die Dauer einer Veranstaltung
  Mitglied war; die Spalte nennt die Veranstaltung, so sind sie zu unterscheiden.
- *Mitgliedschaften für die Dauer einer Veranstaltung* zählen mit (Vorgabe), bleiben weg oder werden allein gezeigt.
- **Mitglied seit mindestens … Jahren** (ein eigener Filter, für Jubiläen): wer heute Mitglied ist und vor mindestens so
  vielen Jahren eingetreten ist.

**Mitgliedschaft beenden zum …**: Personen auswählen, *Aktionen für … Personen → Mitgliedschaft beenden zum …*, ein Tag und
optional eine Art. Jede Mitgliedschaft, die an diesem Tag noch läuft, bekommt ihn als letzten Tag; Mitgliedschaften, die
später beginnen, bleiben unverändert und werden in der Meldung gezählt. Typisch: die Mitglieder, die bis zur Frist nicht
gezahlt haben.

*Veranstaltungen → Statistik*, Block *Mitglieder*, zählt die Mitglieder je Art an einem Stichtag oder in einem Zeitraum
(auch *Ganzes Jahr*). Mitgliedschaften für die Dauer einer Veranstaltung sind eigene Zeilen, und eine letzte Zeile sagt,
wie viele Personen nur für die Dauer einer Veranstaltung Mitglied waren.

## Gruppen nach Regeln

- **Mitgliedschaft: Ordentliches Mitglied** – alle, deren dauerhafte Mitgliedschaft dieser Art heute läuft. Wer nur für die
  Dauer einer Veranstaltung Mitglied ist, kommt nicht in eine solche Gruppe.
- **Jahre der Mitgliedschaft** – von/bis volle Jahre seit dem Eintrittsdatum, für alle, die heute Mitglied sind. Beispiel:
  *ab 25* ist die Gruppe aller, die seit 25 Jahren oder länger Mitglied sind.

Gruppen nach Regeln folgen einer neuen, geänderten oder beendeten Mitgliedschaft sofort und werden stündlich neu berechnet.

## Mitgliedsarten und Beiträge

*Personen → Mitgliedsarten*. Eine Art braucht einen **Namen** und die Angabe, ob ihre Mitglieder einen **Mitgliedsbeitrag**
zahlen, mit dem Betrag. Mehr zeigt das Formular zunächst nicht. Alles Weitere kommt mit **Weitere Funktionen hinzufügen**
dazu und bleibt sichtbar, sobald es verwendet wird:

| Funktion | Wofür |
|---|---|
| *Beitragsintervall und Rechnungslauf* | das Beitragsintervall, wann die Rechnungen entstehen, ob sie auf eine Freigabe warten, das Zahlungsziel |
| *Beitrag im Eintrittsjahr* | voll, ein Anteil ab einem Tag im Jahr, nach Monaten oder keiner |
| *Ende bei Nichtzahlung* | schlägt vor, eine Mitgliedschaft zu beenden, deren Beitrag offen bleibt (aus, solange es nicht hinzugefügt ist) |
| *Beitrittsgebühr* | einmal beim Eintritt, in einer oder mehreren Raten |
| *Ertragskonto und Kostenstelle* | nur solange die [Buchhaltung](../accounting/do-i-need-it.md) verwendet wird; ohne Angabe bucht die Art auf *Mitgliedsbeiträge* |
| *Zustimmungstext für Veranstaltungen* | wozu Personen zustimmen, wenn eine Anmeldung sie für die Dauer einer Veranstaltung zu Mitgliedern dieser Art macht |

Die Standardinhalte bringen *Ordentliches Mitglied* und *Außerordentliches Mitglied* (mit Beitrag) und *Ehrenmitglied*
(ohne). Es sind gewöhnliche Arten: Sie können sie umbenennen, löschen und eigene hinzufügen.

Jede Rechnung über Mitgliedsbeiträge geht an die zahlende Person (bei einem Kind die erziehungsberechtigte Person, siehe
[Familien](families.md), sonst das Mitglied), eine Rechnung je Mitgliedsart. Verrechnet werden nur **dauerhafte**
Mitgliedschaften: Wer für die Dauer einer Veranstaltung Mitglied ist, zahlt, was die Veranstaltung festlegt, nie den Beitrag
der Art und nie eine Beitrittsgebühr. Wer nicht zahlt, wird wie bei jeder Rechnung erinnert ([Rechnungen](../money/invoices.md)) und
bleibt Mitglied, bis die Mitgliedschaft beendet wird – von Hand, oder vorgeschlagen durch
[Beenden bei Nichtzahlung](#beenden-bei-nichtzahlung).

Kasmin erstellt die Rechnungen auf einem von zwei Wegen:

| Weg | Für | Wie |
|---|---|---|
| **Von Hand für ein gewähltes Jahr** | Jahresbeiträge | die Automation *Mitgliedsbeiträge* (*Verwaltung → Automationen*; Einstellung *Jahr*, leer = das laufende Jahr). Sie kann jederzeit wieder laufen: Sie verrechnet nur, was noch fehlt. |
| **Von Kasmin an einem Tag** | Arten, deren Rechnungen *am ersten Tag des Zeitraums* oder *einige Tage davor* entstehen | die Automation *Mitgliedsbeiträge je Zeitraum* (täglich, mit Freigabe). |

### Das Beitragsintervall

Jede Art mit Mitgliedsbeitrag hat ein **Beitragsintervall**: *monatlich*, *vierteljährlich*, *halbjährlich* oder *jährlich*
(Voreinstellung; jede Art von früher bleibt jährlich). Der **Beitrag der Art gilt je Zeitraum** (das Feld heißt *Monatsbeitrag*,
*Beitrag je Quartal*, *Beitrag je Halbjahr* oder *Jahresbeitrag*), und **jeder Zeitraum bekommt eine eigene Rechnung**. Die
Zeiträume folgen dem Kalender, egal an welchem Tag jemand eingetreten ist:

```text
monatlich        Jän | Feb | Mär | Apr | Mai | Jun | Jul | Aug | Sep | Okt | Nov | Dez
vierteljährlich  Q1 Jän–Mär      | Q2 Apr–Jun      | Q3 Jul–Sep      | Q4 Okt–Dez
halbjährlich     H1 Jän–Jun                        | H2 Jul–Dez
jährlich         das Kalenderjahr Jän–Dez
```

Die Rechnungszeile nennt den Zeitraum: *Mitgliedsbeitrag März 2027 – Kim Beispiel*, *Mitgliedsbeitrag 2. Quartal 2027 – …*,
*Mitgliedsbeitrag 2. Halbjahr 2027 – …*, *Mitgliedsbeitrag 2027 – …*. Fälligkeit, Erinnerungen und Mahnungen gehen wie bei jeder
Rechnung ([Rechnungen](../money/invoices.md)) und rechnen ab der Fälligkeit der Rechnung des Zeitraums.

**Welche Zeiträume eine Mitgliedschaft schuldet:** jeden Zeitraum, in dem sie an mindestens einem Tag läuft – Kasmin rechnet nach
dem Zeitraum, in dem die Mitgliedschaft läuft, nie nach dem Tag des Laufs. Der letzte Tag ändert nichts: Ein Beitrag gilt je
begonnenem Zeitraum (Austritt am 10. April bei Monatsbeitrag: April ist ganz geschuldet, Mai nicht mehr).

### Wann die Rechnungen entstehen

Das Feld *Rechnungen erstellen* der Art:

| Einstellung | Wann | Für |
|---|---|---|
| *von Hand für ein gewähltes Jahr* | wenn Sie die Automation *Mitgliedsbeiträge* für ein Jahr starten | nur jährlich (Voreinstellung) |
| *automatisch am 1. des Zeitraums* | am ersten Tag des Zeitraums, z. B. am 1. April für das 2. Quartal | jedes Intervall |
| *automatisch einige Tage vorher* | so viele Tage (1–365) vor dem ersten Tag, z. B. 14 Tage vorher: am 18. März für das 2. Quartal | jedes Intervall |

Bei *automatisch* erstellt die Automation *Mitgliedsbeiträge je Zeitraum* die Rechnungen. Sie betrachtet die Zeiträume des
**laufenden Kalenderjahres**, deren Tag gekommen ist, und die nächsten, deren Tag vor ihnen liegt („30 Tage vor dem 1. Jänner“
verrechnet das nächste Jahr am 2. Dezember) – nie die Jahre davor: Eine Art, die im November auf *automatisch* umgestellt wird,
verrechnet keine vergangenen Jahre. Ein Zeitraum mit Rechnung wird nie noch einmal verrechnet; wer später im Zeitraum eintritt,
steht im Lauf des nächsten Tages.

```text
Art „Mitglied monatlich“, Beitrag 10,00, automatisch 5 Tage vorher; Automation mit Freigabe

 24. Feb  Lauf: März für 38 Mitglieder  ──▶ Freigabe-Anfrage (Liste der 38 zahlenden Personen)
 24. Feb  der Vorstand gibt frei        ──▶ 38 Rechnungen „Mitgliedsbeitrag März 2027“, versendet, fällig nach dem Zahlungsziel
 03. Mär  Lou tritt ein (erster Tag 3.3.) ──▶ der nächste Lauf listet Lou für März: 10,00 (ein Beitrag je begonnenem Monat)
 27. Mär  Lauf: April                   ──▶ Freigabe-Anfrage …
```

Ob die Rechnungen auf eine Freigabe warten, ist ein **Schalter der Art**: *Rechnungen vor dem Versand
freigeben* (sichtbar bei *automatisch …*, bei jeder Art an). Ein: Von dieser Art wird nichts verrechnet,
bevor jemand freigibt; jede zahlende Person ist ein Eintrag, der sich abwählen lässt, und **ein abgewählter Eintrag wird nicht
noch einmal vorgeschlagen** (siehe [Automatisierungen](../administration/automations.md#freigabe-per-e-mail)). Aus: Die Rechnungen der Art
werden sofort erstellt und versendet. Die Automatisierung *Mitgliedsbeiträge je Zeitraum* läuft deshalb im Modus *Läuft von selbst*
(von Hand auf *Fragt vorher* gestellt fragt sie für alles); in einem Lauf werden die
Arten ohne Freigabe verrechnet, die mit Freigabe warten in einer Anfrage. Mehr als 200 Rechnungen
in einem Lauf warten alle auf eine Freigabe.

```text
Art „Jugend“ vierteljährlich, Freigabe ein · Art „Erwachsene“ vierteljährlich, Freigabe aus · Lauf am 1. April

 01.04. 06:30  Erwachsene: 12 Rechnungen „2. Quartal“, sofort versendet
               Jugend: 30 zahlende Personen ──▶ eine Freigabe-Anfrage
 02.04.        der Vorstand gibt frei, wählt Kim ab ──▶ 29 Rechnungen; Kim wird für das 2. Quartal nicht mehr vorgeschlagen
```

Eine Freigabe-Anfrage behält ihre Zeiträume auch über den Jahreswechsel: Die Liste vom 28. Dezember mit *Mitgliedsbeitrag
Dezember 2027*, freigegeben am 3. Jänner, verrechnet den Dezember trotzdem (höchstens aus dem vorigen Kalenderjahr; eine Anfrage
läuft nach den Tagen der Freigaben ab). Der Lauf im **Jänner** schaut auch auf den **letzten Zeitraum des
Vorjahres**, aber nur für Mitgliedschaften, die **in den letzten 31 Tagen angelegt** wurden **und in diesem Zeitraum begonnen
haben** – wer am 20. Dezember eingetreten ist und am 5. Jänner erfasst wird, bekommt den Dezember auch; früher angelegte
Mitgliedschaften und solche, die vor diesem Zeitraum begonnen haben, bleiben einem Menschen überlassen: Eine auf *automatisch*
umgestellte Art verrechnet nie rückwirkend, und im Jänner importierte Mitglieder (vor Jahren eingetreten) bekommen keinen Dezember –
auch nicht das Geschwister des neuen Mitglieds auf derselben Rechnung (der Eintrag trägt `|late` und verrechnet nur die
Mitgliedschaften, für die er vorgeschlagen wurde).

```text
Monatliche Art, automatisch · Import am 5. Jänner 2028

 Ivy   eingetreten 01.03.2020, importiert 05.01.  ──▶ nur Jänner 2028
 Jon   eingetreten 20.12.2027, erfasst 05.01.     ──▶ Dezember 2027 (nachträglich) + Jänner 2028
 beide Kinder von Gil: eine Rechnung „Dezember 2027“ mit Jon, eine Rechnung „Jänner 2028“ mit Ivy und Jon
```

Eine **jährliche** Art lässt sich zusätzlich weiterhin **von Hand für ein gewähltes Jahr** verrechnen – für eine Vorauszahlung im
Herbst oder nach einer Unterbrechung: Was ein Weg verrechnet hat, verrechnet der andere nicht noch einmal.

### Eintritt mitten im Zeitraum

Beim **jährlichen** Intervall gilt die Regel der Art für das Eintrittsjahr (nächster Abschnitt). Bei einem **kürzeren** Intervall
wird der erste Zeitraum **nach Monaten ab dem Eintrittsmonat** verrechnet – der Eintrittsmonat zählt ganz:

| Intervall, Beitrag | Erster Tag | Erste Rechnung |
|---|---|---|
| monatlich, 10,00 | 20. März | März: 10,00 (der ganze Monat) |
| vierteljährlich, 30,00 | 15. Mai | 2. Quartal (April–Juni): 2 von 3 Monaten = 20,00, *Mitgliedsbeitrag 2. Quartal 2027 – Bea Beispiel (2 von 3 Monaten)* |
| vierteljährlich, 30,00 | 1. April | 2. Quartal: 30,00 |
| halbjährlich, 60,00 | 1. September | 2. Halbjahr (Juli–Dezember): 4 von 6 Monaten = 40,00 |

Das wählt die Art: *Eintritt mitten im Zeitraum* = *anteilig nach Monaten* (oben, Voreinstellung und Regel
jeder bisherigen Art) oder *voller erster Zeitraum* – der erste Zeitraum wird voll verrechnet, egal an welchem Tag der Eintritt ist
(vierteljährlich 30,00, Eintritt am 15. Mai: 30,00 für das 2. Quartal). Monate, die ein anderer Beitrag der Person deckt, werden in
beiden Fällen nie doppelt verrechnet.

Alle weiteren Zeiträume werden voll verrechnet. Beträge werden auf den Cent gerundet (vierteljährlich 25,00, 2 von 3 Monaten: 16,67).

### Nie doppelt

Ein Tag wird höchstens einmal bezahlt. Ein Zeitraum schuldet nur seine Monate, die noch **nicht gedeckt** sind:

- durch eine gültige Rechnung über einen Mitgliedsbeitrag der Person – jeder Art und jedes Intervalls, auch der Beitrag als
Rate einer Veranstaltung (eine stornierte Rechnung deckt nicht mehr: ihr Zeitraum ist wieder
  fällig);
- durch eine Mitgliedschaft der Person, **die früher begonnen hat** und in einem Zeitraum ihres eigenen Intervalls läuft – es zahlt
  die Mitgliedschaft, die zuerst begonnen hat, wie bisher „ein Jahresbeitrag je Person und Jahr“.

```text
Alex: Mitglied (jährlich) bis 31. März 2028, Jugend (monatlich) ab 1. April 2028
  2028   Mitglied zahlt das Jahr 2028 ──▶ die Monate April–Dezember 2028 von Jugend sind gedeckt, nichts zu zahlen
  2029   Jugend: Jänner 2029, Februar 2029, …

Cleo: Jugend (monatlich, 5,00) bis 15. Mai 2029, Mitglied (jährlich, 60,00) ab 16. Mai 2029
  2029   Jugend: Jänner–Mai 2029 (5 Rechnungen) ──▶ Mitglied schuldet die restlichen Monate: 7 von 12 = 35,00
         „Mitgliedsbeitrag 2029 – Cleo Beispiel (7 von 12 Monaten)“
```

Eine Änderung des **Intervalls einer Art** wirkt genauso: Eine Art, die jährlich war und 2027 bezahlt hat, wird im März monatlich –
die Monate 2027 sind gedeckt, die erste Monatsrechnung ist Jänner 2028. Ändern Sie das Intervall am besten zum Jahreswechsel.

### Der Beitrag im Eintrittsjahr

Nur beim **jährlichen** Intervall (das Feld steht nur dann). Die Regel der Art entscheidet, was jemand für das Jahr zahlt, in dem
die Mitgliedschaft **beginnt** (ihr erster Tag). Alle späteren Jahre zahlen den vollen Jahresbeitrag. Der letzte Tag einer
Mitgliedschaft ändert den Beitrag nicht: Ein Beitrag gilt je begonnenem Jahr.

| Regel | Im Eintrittsjahr | Beispiel: Jahresbeitrag 60,00 |
|---|---|---|
| voller Beitrag | der ganze Beitrag | Eintritt am 20. November: 60,00 |
| ein Anteil ab einem Tag im Jahr | ab diesem Tag der Anteil in Prozent, davor der volle Beitrag | *50 % ab 01.07*: Eintritt am 30. Juni: 60,00 · am 1. Juli: 30,00 · am 15. Dezember: 30,00 |
| nach Monaten (ab dem Eintrittsdatum) | die Monate vom Eintrittsmonat bis Dezember, der Eintrittsmonat ganz | Eintritt am 20. Jänner: 12/12 = 60,00 · am 15. März: 10/12 = 50,00 · am 1. Dezember: 1/12 = 5,00 |
| kein Beitrag im Eintrittsjahr (erst ab dem nächsten vollen Jahr) | nichts; der erste Beitrag ist der des nächsten Jahres | Eintritt am 15. März 2027: nichts für 2027, 60,00 für 2028 |

*Nach Monaten* noch einmal erklärt, weil der Name allein wenig sagt: Kasmin zählt die Kalendermonate vom Monat des ersten Tages bis
Dezember, und der Eintrittsmonat zählt als ganzer Monat. Eintritt am 15. März: März, April, …, Dezember = 10 Monate → 10/12 des
Jahresbeitrags. Eintritt am 31. März ergibt dieselben 10 Monate, Eintritt am 1. April 9.

Der Anteil ab einem Tag kann auch 0 % sein: *0 % ab 01.10* heißt, wer im letzten Quartal eintritt, zahlt für dieses Jahr nichts.
Beträge werden auf den Cent gerundet: Ein Jahresbeitrag von 50,00 nach Monaten ab März ist 10/12 × 50,00 = 41,67. Die
Rechnungszeile nennt den Anteil: *Mitgliedsbeitrag 2027 – Kim Beispiel (50 % ab 1. Juli)* oder *(10 von 12 Monaten)*.

**Monate, ein Tag oder nichts?** Nach Monaten ist am gerechtesten und braucht keine Entscheidung über einen Tag; ein Tag (oft
„halber Beitrag ab 1. Juli“) ist bei der Generalversammlung leichter zu erklären und steht so in vielen Statuten; *kein Beitrag im
Eintrittsjahr* passt zu Statuten, die ab dem nächsten vollen Jahr verrechnen. Alles lässt sich je Art wählen.

### Die Beitrittsgebühr

Eine Art kann eine **Beitrittsgebühr** haben – hinzugefügt mit *Weitere Funktionen hinzufügen → Beitrittsgebühr*, **unabhängig vom
Mitgliedsbeitrag** (auch eine Art ohne Mitgliedsbeitrag kann eine haben); entfernt ist die Beitrittsgebühr 0. Sie wird beim
dauerhaften Eintritt einmal verrechnet (nie für eine Mitgliedschaft für die Dauer einer Veranstaltung),
**in einer oder in bis zu 20 Raten**; die Raten sind gleich groß, Cent, die sich nicht teilen lassen, kommen in die
erste Rate.

**Die Rechnung kommt sofort**: Die Standard-Automation *Rechnung Beitrittsgebühr* (Auslöser *Neue Mitgliedschaft*,
Modus *Läuft von selbst*; aktiv) erstellt eine eigene Rechnung über die Beitrittsgebühr, sobald die Mitgliedschaft hinzugefügt wird –
auf der Personenseite, über REST/MCP oder wenn ein Beitrittsformular bestätigt wird (der Link in der Mail). Bei Raten ist es die
erste; jede weitere kommt mit der ersten Rechnung über Mitgliedsbeiträge jedes folgenden Jahres:

```text
Beitrittsgebühr 2.500,00 in 3 Raten, Monatsbeitrag 10,00, erster Tag der Mitgliedschaft: 1. April 2027

  1. Apr 2027  Mitgliedschaft hinzugefügt ──▶ Rechnung „Beitrittsgebühr – Kim Beispiel (Rate 1 von 3)“ 833,34, fällig nach ihrem Zahlungsziel
  1. Apr 2027  Lauf April      ──▶ Mitgliedsbeitrag April 2027 ........................ 10,00
  1. Jän 2028  Lauf Jänner     ──▶ Mitgliedsbeitrag Jänner 2028 ....................... 10,00
                                   Beitrittsgebühr – Kim Beispiel (Rate 2 von 3) ...... 833,33
  1. Jän 2029  Lauf Jänner     ──▶ Mitgliedsbeitrag Jänner 2029 ....................... 10,00
                                   Beitrittsgebühr – Kim Beispiel (Rate 3 von 3) ...... 833,33   (bezahlt: 2.500,00)
```

- Die Beitrittsgebühr wird auf das Ertragskonto und die Kostenstelle der Art gebucht – wie der Beitrag –, als Zeile der Art
  *Beitrittsgebühr*. Eine Art nur mit Beitrittsgebühr (ohne Mitgliedsbeitrag) bekommt eine Rechnung nur mit der Beitrittsgebühr;
  ihre weiteren Raten kommen mit dem Jahreslauf von Hand.
- **Höchstens eine Rate pro Jahr.** Wurden die Läufe eines Jahres ausgelassen, verrechnet der nächste Lauf die nächste Rate – es
  geht nichts verloren, es dauert nur ein Jahr länger. Eine stornierte Rechnung (Gutschrift) macht ihre Rate wieder fällig.
- **Ausgeschaltet** (*Administration → Automatisierungen → Rechnung Beitrittsgebühr*): Die erste Rate kommt mit der ersten Rechnung über
  Mitgliedsbeiträge. Per Schaltfläche gestartet, listet die Automation jede Mitgliedschaft, deren erste Rate noch
  nicht verrechnet ist, und verrechnet sie nach der Bestätigung.
- **Was eine Mitgliedschaft schuldet, steht beim Hinzufügen fest**: Die Mitgliedschaft übernimmt Beitrittsgebühr und Ratenzahl
  ihrer Art, wie sie an diesem Tag sind. Wird die Art später geändert, ändert das bestehende Mitgliedschaften nicht. Bei
  *Mitgliedschaft hinzufügen* (und in der API) lässt sich der Betrag für diese Mitgliedschaft ändern oder auf 0 setzen, z. B. bei
  einem Wiedereintritt oder einem Ehrenmitglied. Ein [Wechsel der Art](#ein-wechsel-der-art) schuldet keine.
- **Importierte Mitgliedschaften schulden keine Beitrittsgebühr** – diese Personen sind früher eingetreten.
- Wer austritt, bevor alle Raten verrechnet sind, bekommt die restlichen Raten nicht automatisch: Das Jahr des Austritts bekommt
  noch seine Rate, die Jahre danach keine. Wenn die Statuten es vorsehen, den Rest mit einer Einzelrechnung verrechnen.

### Zahlungsziel je Art

*Zahlungsziel Mitgliedsbeitrag* und *Zahlungsziel Beitrittsgebühr* (Tage bis zur Fälligkeit, 0–365) stehen je Art und sind aus der
Einstellung der Rechnungen vorbelegt (*Finanzen → Einstellungen → Rechnungen*, *Zahlungsziel (Tage)*); leer heißt diese
Einstellung. Erinnerungen und Mahnungen rechnen ab der Fälligkeit ([Rechnungen](../money/invoices.md)). Beispiel: Mitgliedsbeitrag 14 Tage,
Beitrittsgebühr 30 Tage – Eintritt am 1. April: Die Rechnung der Beitrittsgebühr ist am 1. Mai fällig, der Beitrag für April am
15. April. Da jede Art eine eigene Rechnung hat, ist jede Rechnung nach dem Zahlungsziel ihrer Art fällig.

### Die Beiträge in der Buchhaltung

Mit Buchhaltung ist ein Beitrag Ertrag der **Buchungsperiode seines Beitragszeitraums**: Eine Rechnung, die vor ihrem Zeitraum
entsteht und deren Zeitraum in einer späteren Buchungsperiode liegt – der Jänner-Beitrag, am 27. Dezember verrechnet, der
Jahresbeitrag 2028, im Herbst 2027 verrechnet –, bucht den Ertrag auf *Erhaltene Anzahlungen* und bucht ihn am ersten Tag
dieser Buchungsperiode auf das Ertragskonto um, wie eine Anzahlung für eine spätere Veranstaltung (siehe
[Buchhaltung](../accounting/advanced.md#mitgliedsbeiträge-für-eine-spätere-periode)). Beiträge, deren Zeitraum in derselben Buchungsperiode
liegt wie die Rechnung, sind sofort Ertrag.

### Beispiel eines ganzen Jahres

Art *Mitglied*: Jahresbeitrag 40,00, *50 % ab 01.07*, Beitrittsgebühr 30,00 in einer Rate, Jahreslauf von Hand. Der Lauf 2027 im
Oktober findet:

| Person | Erster Tag | Rechnungen |
|---|---|---|
| Alex (Mitglied seit 2019) | 2019-03-01 | Mitgliedsbeitrag 2027: 40,00 |
| Bo (im Frühling eingetreten) | 2027-04-15 | Beitrittsgebühr 30,00 sofort am 15. April · im Oktober: Mitgliedsbeitrag 2027: 40,00 |
| Cleo (im Sommer eingetreten) | 2027-08-01 | Beitrittsgebühr 30,00 sofort am 1. August · im Oktober: Mitgliedsbeitrag 2027 (50 % ab 1. Juli): 20,00 |
| Dana (tritt nächstes Jahr ein) | 2028-01-01 | Beitrittsgebühr sofort beim Hinzufügen der Mitgliedschaft · kein Beitrag für 2027 (die Mitgliedschaft hat 2027 noch nicht begonnen) |

2028 zahlen alle vier 40,00.

### Beenden bei Nichtzahlung

Wer nicht zahlt, wird wie bei jeder Rechnung erinnert und gemahnt ([Rechnungen](../money/invoices.md#erinnerungen-und-mahnungen-kennen)).
Mit der Funktion *Ende bei Nichtzahlung* einer Art (*Weitere Funktionen hinzufügen*) schlägt Kasmin vor,
die Mitgliedschaft zu beenden, wenn eine Rechnung ihres Beitrags so viele Tage nach der letzten Mahnung noch offen ist. Ohne die
Funktion ist das aus; beim Hinzufügen werden 14 Tage vorgeschlagen.

Zeitleiste (Jahresbeitrag 60,00, Mahnungen nach 7 und 21 Tagen, *Bei Nichtzahlung beenden nach 14 Tagen*):

```text
05.01.2027  Rechnung R17 „Mitgliedsbeitrag 2027“, 60,00, fällig 19.01.2027
19.01.2027  Fälligkeit
26.01.2027  Mahnung nach 7 Tagen
09.02.2027  letzte Mahnung (21 Tage nach der Fälligkeit)          ─┐
                                                                    │ 14 Tage
23.02.2027  noch offen → in der Liste der Automatisierung           ─┘
            „Mitgliedschaften bei Nichtzahlung beenden“ (täglich 09:45)
            freigegeben → die Mitgliedschaft endet mit 31.12.2026,
            R17 wird mit einer Gutschrift storniert, Mail an das Mitglied,
            Zusammenfassung an die Administrator:innen, Eintrag im Protokoll
```

**Ab wann.** Die Tage zählen ab dem Tag, an dem die **letzte Mahnung** verschickt wurde – die Mahnung der höchsten Stufe von
*Mahnungen nach der Fälligkeit* in den Rechnungseinstellungen ([Rechnungen](../money/invoices.md#erinnerungen-und-mahnungen-kennen)). Gibt
es in den Einstellungen keine Mahnungen, zählen sie ab der Fälligkeit. Ein später gelegtes Fälligkeitsdatum (*Frist verlängern*, z. B.
für eine vereinbarte Ratenzahlung) setzt die Mahnungen nach der Fälligkeit zurück: Es endet nichts, bis die letzte
Mahnung nach der neuen Fälligkeit **erneut** verschickt wurde, und die Tage zählen ab dieser neuen Mahnung – Fälligkeit auf den
31. März verlegt, Mahnungen nach 7 und 21 Tagen, 14 Tage → letzte Mahnung am 21. April, nicht vor dem 5. Mai. Die letzte Mahnung
zählt nie früher als ihr Tag nach der Fälligkeit. Eine Rechnung, die nicht zugestellt werden
kann (keine E-Mail-Adresse und keine Briefe), bekommt keine Mahnung und beendet daher nie eine Mitgliedschaft.

**Der letzte Tag** ist der letzte Tag des **letzten bezahlten Zeitraums** – der Tag vor Beginn des unbezahlten Zeitraums:

| Intervall | Unbezahlter Zeitraum | Letzter Tag |
|---|---|---|
| jährlich | 2027 | 31.12.2026 |
| halbjährlich | 2. Halbjahr 2027 | 30.06.2027 |
| vierteljährlich | 2. Quartal 2027 | 31.03.2027 |
| monatlich | März 2027 | 28.02.2027 |
| nie bezahlt (Eintritt 15.01.2027, monatlich, Jänner offen) | Jänner 2027 | 14.01.2027 – der Tag vor dem ersten Tag |

Eine Mitgliedschaft, die **nie bezahlt** wurde, endet mit dem Tag vor ihrem ersten Tag: Sie ist nicht zustande gekommen. Sie läuft
an keinem Tag, kein Beitragslauf und keine Beitrittsgebühr zählt sie, und sie überschneidet sich mit nichts – die Person kann ab
jedem Tag wieder Mitglied werden. Die Mail sagt das.

**Was storniert wird.** Jede offene Rechnung ihres Mitgliedsbeitrags für den unbezahlten und die späteren Zeiträume wird mit einer
Gutschrift storniert – auf demselben Weg wie *Stornieren (Gutschrift)* ([Rechnungen](../money/invoices.md#eine-rechnung-stornieren)): Die Gutschrift
spiegelt die Rechnung und wird auf die Kostenstellen gebucht, auf denen ihre Zeilen jetzt stehen; Umbuchungen von Kostenstellen
dazwischen werden also wie bei jedem Storno berücksichtigt. Ebenfalls storniert: bei einer
nie bezahlten Mitgliedschaft die offene Rechnung ihrer Beitrittsgebühr. Beispiel Monatsbeitrag 10,00, 5 Tage: Jänner bezahlt,
Februar offen (letzte Mahnung 22. Februar), die Liste vom 27. Februar nennt den Februar; der März wird am 1. März verrechnet, die
Freigabe kommt am 2. März → letzter Tag 31. Jänner, Februar und März werden storniert.

**Nie zustande gekommen im Formular**. Eine Mitgliedschaft, die am Tag vor ihrem ersten Tag endet, lässt sich
bearbeiten und so speichern – z. B. erster Tag 1. Februar, letzter Tag 31. Jänner. Das Formular erlaubt bei einer bestehenden
Mitgliedschaft genau diesen Tag als frühesten letzten Tag (*Der letzte Tag kann frühestens der Tag vor dem ersten Tag sein*); eine
neue Mitgliedschaft braucht weiterhin einen letzten Tag am oder nach ihrem ersten Tag. Ebenso über REST
(`PATCH /people/{id}/memberships/{number}`).

**Beitrittsgebühr bezahlt, Beitrag nie bezahlt**. Eine bezahlte Beitrittsgebühr – ganz oder teilweise – zählt
als Zahlung: Sie wird nie storniert, und die Mitgliedschaft gilt nicht stillschweigend als „nie zustande gekommen“. Sie steht
trotzdem in der Liste, mit einem Hinweis in ihrer Zeile: *⚠ Beitrittsgebühr R-2027-0031 bezahlt – sie zählt als Zahlung …*. Ein
Mensch entscheidet: freigeben (die Mitgliedschaft kam nie zustande, letzter Tag ist der Tag vor ihrem ersten Tag, die bezahlte
Beitrittsgebühr bleibt – bei Bedarf von Hand zurückzahlen) oder abwählen und von Hand entscheiden, z. B. im Formular der
Mitgliedschaft an einem anderen Tag beenden. Beispiel: Eintritt am 15. Jänner, Beitrittsgebühr 20,00 bezahlt, Jännerbeitrag 10,00
nie bezahlt → die Liste nennt das Mitglied mit dem Hinweis; nach der Freigabe wird nur die Jänner-Rechnung storniert.

**Nicht betroffen** – Kasmin prüft das, solche Mitgliedschaften stehen nie in der Liste:

- eine Rechnung mit einer **Zahlung** – auch einer Teilzahlung, auch auf einen späteren Zeitraum: Das Mitglied zahlt etwas, ein
  Mensch entscheidet;
- **Ratenpläne**: Der Beitrag als Rate einer Veranstaltung und die Raten der Beitrittsgebühr lösen nie etwas aus, und eine Rechnung
  mit verlegter Fälligkeit zählt ab der neuen Fälligkeit (oben);
- **erlassene Beiträge**: Eine stornierte Rechnung ist nicht offen. Beim Stornieren einer Rechnung über Mitgliedsbeiträge fragt
  Kasmin: *neu verrechnen* – der Zeitraum ist wieder offen und wird neu verrechnet – oder *Beitrag erlassen* – der Zeitraum
  gilt als bezahlt und wird nie mehr verrechnet oder vorgeschlagen, auch nicht als Rate *Mitgliedsbeitrag* einer Veranstaltung
  ([Rechnungen](../money/invoices.md#eine-rechnung-stornieren));
- eine **ungeklärte Zahlung** aus dem Bankimport, die für eine dieser Rechnungen **vorgeschlagen** ist (*Finanzen → Zahlungen*): Sie
  kann der Beitrag sein. Die Mitgliedschaft wartet, bis die Zahlung zugeordnet (dann ist sie bezahlt) oder anders verbucht ist – die
  nächste Liste zeigt den Stand; steht sie schon in einer Liste, beendet die Freigabe nichts („skipped: changed meanwhile“);
- eine Mitgliedschaft, die **schon geendet hat** (letzter Tag vor heute, z. B. Austritt Ende Jänner, der Beitrag des Jahres ist noch
  offen): Ihr letzter Tag wird nicht vorverlegt und ihre Rechnungen werden nicht storniert – die Forderung bleibt, ein Mensch
  entscheidet. Ein letzter Tag in der Zukunft (Austritt zum 31. Dezember) hält sie nicht auf;
- Rechnungen von Veranstaltungen und Einzelrechnungen.

**Die Freigabeliste.** Die Automatisierung *Mitgliedschaften bei Nichtzahlung beenden* (*Administration → Automatisierungen*,
täglich 09:45, aktiv) listet jede Mitgliedschaft mit ihrem letzten Tag, der offenen Rechnung mit ihrem offenen Betrag, dem Tag, ab dem
gezählt wurde, und dem, was storniert wird. Die Freigebenden entscheiden wie bei den Zahlungserinnerungen
([Automatisierungen](../administration/automations.md)): Ein Klick beendet alle, einzelne lassen sich abwählen – eine abgewählte Mitgliedschaft
merkt sich die Automatisierung und schlägt sie nicht mehr vor, solange der Eintrag gleich lautet – derselbe letzte Tag, dieselbe
offene Rechnung, dieselben zu stornierenden Rechnungen. Eine weitere offene Rechnung (nächstes Jahr, nächster Monat) ist ein
anderer Eintrag und kommt wieder. Sie läuft **nie ohne Freigabe** – den
Modus *automatisch* gibt es für sie nicht (REST/MCP: 422 bei `mode`). Wer freigeben darf und *Jetzt ausführen* drückt, sieht zuerst
die Liste und entscheidet damit; über REST/MCP ohne den Scope `approvals:decide` gestartet, wartet der Lauf auf die Freigebenden.

**Geschwister auf einer Rechnung.** Zwei Kinder einer erziehungsberechtigten Person stehen auf einer Rechnung und beide in der Liste.
Gemeinsam freigegeben, enden beide und die Rechnung wird einmal storniert. Wird eines abgewählt, bleibt es Mitglied und sein
Beitrag ist wieder offen – neu verrechnet von der Automatisierung *Mitgliedsbeiträge je Zeitraum* oder mit dem nächsten Jahreslauf
von Hand. Die Liste nennt das: „auf diesen Rechnungen auch: Jon Beispiel, Kai Beispiel (deren Beitrag wird neu verrechnet)“.

**Mails und Protokoll.** Das Mitglied bekommt die Mail *Mitgliedschaft wegen Nichtzahlung beendet* (Standardvorlage der Gruppe
*Mitgliedschaft und Gruppen*, bearbeitbar, siehe [Mail](../communication/mail.md#vorlagen)), bei einem Kind die Erziehungsberechtigten – per Post für
Personen, die Briefe bekommen. Die Administrator:innen bekommen je Lauf eine Zusammenfassung (Benachrichtigung *Beendete
Mitgliedschaften (Nichtzahlung)*, standardmäßig sofort, siehe [Mail](../communication/mail.md#benachrichtigungen-für-die-verwaltung)). Im Protokoll
steht je Mitgliedschaft `membership.ended_on_nonpayment` mit altem und neuem letztem Tag, der Rechnung, dem Tag, ab dem gezählt
wurde, den Tagen der Art und den stornierten Rechnungen.

**Nach dem Ende.** Kein Lauf verrechnet die beendete Mitgliedschaft wieder: Der Jahreslauf von Hand und *Mitgliedsbeiträge je
Zeitraum* verrechnen nur Zeiträume, in denen eine Mitgliedschaft läuft. Kommt das Geld doch noch: auf der Personenseite den
letzten Tag zurücksetzen (*Mitgliedschaften*, leer = offen) und den Beitrag neu verrechnen (Jahreslauf oder die Automatisierung der
Zeiträume); eine Zahlung auf eine stornierte Rechnung wird Guthaben der zahlenden Person mit Rückzahlungsvorschlag.

**Inzwischen geändert.** Zwischen Liste und Freigabe kann eine Zahlung eingehen. Jeder Eintrag wird beim Ausführen unter Sperren neu
berechnet (zuerst die Personen, wie bei den Beitragsläufen, dann die Rechnungen, wie bei einer Zahlung); mit einer Zahlung oder
einem anderen letzten Tag wird er übersprungen („skipped: changed meanwhile“), die nächste Liste zeigt den aktuellen Stand. Eine
Rechnung eines späteren Zeitraums, die seit der Liste entstanden ist (der Monatsbeitrag vom 1.), wird mit storniert.

**Tage später eintragen:** Tragen Sie Tage für eine Art ein, enthält die
nächste Liste alle, deren letzte Mahnung so lange zurückliegt – auch alte Fälle. Sehen Sie sie durch und wählen Sie ab, wer bleiben
soll.

### Grenzen

- Ein Eintritt mitten in einem kürzeren Zeitraum wird nach Monaten ab dem Eintrittsmonat verrechnet; eine Einstellung dafür gibt es
  (noch) nicht.
- Ein Wechsel zwischen Intervallen oder Arten mitten im Jahr kann Monate unbezahlt lassen, verrechnet aber nie einen Tag doppelt: Im
  Beispiel oben zahlt Cleo 7/12 für den Rest des Jahres; hätte die jährliche Mitgliedschaft zuerst begonnen, zahlte die monatliche
  für dieses Jahr nichts. Wo die Statuten mehr verlangen, den Unterschied mit einer Einzelrechnung verrechnen.
- Der Beitrag als Rate einer Veranstaltung (*Art: Mitgliedsbeitrag* in den Raten einer Veranstaltung) ist immer der volle
  Jahresbeitrag einer **jährlichen** Art (nur solche werden angeboten); Regel des Eintrittsjahres und Beitrittsgebühr gehören zu
  den Beitragsläufen. Solange eine noch nicht beendete Veranstaltung eine solche Rate hat, bleibt ihre Art jährlich: Ein
  Monatsbeitrag würde sonst mit dem Betrag eines Monats das ganze Jahr decken. Formular und REST/MCP lehnen den Wechsel ab (422,
  Feld `fee_interval`, mit dem Namen der Veranstaltung); nach dem Ende der Veranstaltung oder mit geänderter Rate geht er.
- Außer bei einem [Wechsel der Art](#ein-wechsel-der-art) beendet Kasmin eine Mitgliedschaft nur bei Nichtzahlung, mit Tagen bei
  ihrer Art und nach Freigabe ([Beenden bei Nichtzahlung](#beenden-bei-nichtzahlung)); für alles andere gibt es *Mitgliedschaft
  beenden zum …*.
- Das Beenden bei Nichtzahlung betrachtet nur die Rechnungen der Beitragsläufe (ein Jahr, ein Zeitraum); ein mit einer
  Einzelrechnung verrechneter Beitrag beendet nie eine Mitgliedschaft.

## REST-API und MCP

Die Entwicklung der REST-API und von MCP ist pausiert; sie bieten, was hier steht. Den Zeitraum des Filters, die aus den
Mitgliedschaften berechneten Daten und eine neue Person mit Mitgliedschaft gibt es nur in der Verwaltungsoberfläche.

Scopes `people:read` / `people:write`:

- `GET /people/{id}/memberships` – alle Mitgliedschaften einer Person mit `status` (`running`, `future`, `ended`),
  `joining_fee`, `joining_fee_installments` und, für die Dauer einer Veranstaltung, `participation`, `event` und
  `event_title`.
- `POST /people/{id}/memberships` (`type` = ID oder Name einer beliebigen Art, `starts_on` Vorgabe heute, `ends_on`,
  optional `joining_fee` und `joining_fee_installments`). Eine laufende Mitgliedschaft einer anderen Art endet am Tag davor;
  dieselbe Art noch einmal oder eine Mitgliedschaft, die an oder nach `starts_on` beginnt, antwortet 422 (Feld `type`).
- `PATCH /people/{id}/memberships/{number}` (`starts_on`, `ends_on`; eine Überschneidung antwortet 422),
  `DELETE /people/{id}/memberships/{number}`.
- `POST /memberships/end` (`people`, `ends_on`, optional `type`): *Mitgliedschaft beenden zum …*.
- Mitgliedsarten (`GET|POST /membership-types`, `PATCH /membership-types/{type}`): `name`, `pays_fee`, `fee`,
  `fee_interval` (`month`, `quarter`, `half_year`, `year`), `fee_run` (`manual` – nur jährlich –, `start`, `before`),
  `fee_run_days`, `fee_due_days`, `fee_approval`, `first_period` (`months`, `full`), `first_year` (`full`, `cutoff`,
  `monthly`, `none`), `first_year_from`, `first_year_percent`, `joining_fee`, `joining_fee_installments`,
  `joining_fee_due_days`, `nonpayment_end_days` (`null` oder `0` = aus), `revenue_account`, `cost_center`, `consent_text`.
  Eine Art hat keine Dauer (`validity`) mehr.
- `GET /statistics`: `members.types[]` mit `type`, `for_event` und `count`; `members.total` zählt Personen mit dauerhafter
  Mitgliedschaft, `members.event_only` (mit `event_members=1`) jene, die nur für die Dauer einer Veranstaltung Mitglied sind.
- Die Standard-Automationen *Mitgliedsbeiträge je Zeitraum* (`membership_period_invoices`), *Rechnung der Beitrittsgebühr*
  (`joining_fee_invoices`) und *Mitgliedschaften bei Nichtzahlung beenden* (`membership_nonpayment`, nie ohne Freigabe)
  werden wie jede andere gestartet ([Automationen](../administration/automations.md)).
- MCP: `list_memberships`, `add_membership`, `update_membership`, `delete_membership`, `end_memberships`,
  `list_membership_types`, `create_membership_type`, `update_membership_type`.

Beispiel für einen Wechsel der Art: `POST /people/01J…/memberships` mit `{"type": "Ehrenmitglied", "starts_on": "2027-04-01"}`
antwortet 201 mit der neuen Mitgliedschaft und jener, die am Tag davor endete.

## Mitgliedschaft für die Dauer einer Veranstaltung

Viele Vereine lassen Personen, die keine Mitglieder sind, an einer Veranstaltung teilnehmen – einem Lager, einem offenen
Abend, einem Kurs –, aus rechtlichen Gründen müssen die Teilnehmenden aber **für die Dauer der Veranstaltung** Mitglieder
sein, oft gegen einen kleinen Beitrag. Kasmin macht sie automatisch zu Mitgliedern, genau für die Tage der Veranstaltung,
und bewahrt ihre Zustimmung auf.

### So funktioniert es in Kürze

1. *Veranstaltungen → Veranstaltung bearbeiten → Weitere Funktionen hinzufügen → Mitgliedschaft für die Dauer der
   Veranstaltung*: je Rolle die **Mitgliedsart** und der **Beitrag für die Dauer**, und für die ganze Veranstaltung, ob der
   Beitrag *im Preis enthalten* ist oder *zusätzlich zum Preis* verrechnet wird.
2. Die Art ist eine gewöhnliche Mitgliedsart, z. B. *Außerordentliches Mitglied* – dieselbe Art, die andere dauerhaft haben.
   Eine eigene Art ist nicht nötig.
3. Wer **am ersten Tag** der Veranstaltung **kein Mitglied** ist, wird vom ersten bis zum letzten Tag Mitglied dieser Art.
   Wer schon Mitglied ist (auch ein Ehrenmitglied ohne Beitrag), bekommt nichts und zahlt dafür keinen Beitrag.
4. Die Anmeldung verlangt die **Zustimmung** (Pflicht); der Beitrag ist eine eigene Zeile auf der Rechnung der **ersten
   Rate**.

So eine Mitgliedschaft hängt an der Anmeldung. Sie ist **keine** dauerhafte Mitgliedschaft: kein Mitgliedsbeitrag der Art,
keine Beitrittsgebühr, kein Eintrittsdatum, kein Mitgliederrabatt, nicht in Gruppen mit der Regel *Mitgliedschaft* und keine
Mitgliedsnummer (außer die Nummer wird *bei erster Mitgliedschaft, auch für die Dauer einer Veranstaltung* vergeben, siehe
[Stammdatenfelder](person-fields.md)).

### Wann die Mitgliedschaft entsteht, wandert und geht

| Was passiert | Die Mitgliedschaft |
|---|---|
| Die Anmeldung ist **angenommen** (angemeldet, bestätigt) | entsteht sofort, vom ersten bis zum letzten Tag der Veranstaltung |
| Auf der **Warteliste**, ein **Angebot**, eine offene **Anfrage** | noch keine – sie entsteht, wenn der Platz angenommen ist |
| **Storniert vor** dem ersten Tag | wird **gelöscht** (sie galt nie) |
| **Storniert am oder nach** dem ersten Tag | **endet am Tag der Stornierung** |
| Die Veranstaltung wird **verschoben** | wandert mit |
| Die Person ist oder wird **am oder vor** dem ersten Tag dauerhaft Mitglied | entsteht nicht oder wird gelöscht: Ein Mitglied braucht keine |
| Eine dauerhafte Mitgliedschaft **beginnt während der Veranstaltung** | endet am Tag davor; fällt die andere wieder weg, läuft sie wieder bis zum letzten Tag |
| Die Rolle bekommt eine andere Art oder keine | folgt für jede Anmeldung der Rolle |
| Die Person kommt zu einer **weiteren Veranstaltung** | jede Veranstaltung legt ihre eigene Mitgliedschaft an (mit eigenem Beitrag) |

Eine Person hat an jedem Tag höchstens eine Mitgliedschaft
([Mitgliedschaften](#eine-mitgliedschaft-zur-selben-zeit)): Wer an denselben Tagen an zwei Veranstaltungen
teilnimmt, bekommt eine Mitgliedschaft und zahlt den Beitrag jeder Veranstaltung. Die Personenseite listet die Mitgliedschaft
mit dem Namen der Veranstaltung; geändert wird sie über die Anmeldung, nicht von Hand. Eine Veranstaltung, die vorbei ist,
wird nachträglich nicht mehr verändert.

### Der Beitrag auf der Rechnung

Der Beitrag der Rolle ist eine **eigene Zeile auf der Rechnung der ersten Rate**, gebucht auf Ertragskonto und Kostenstelle
der Mitgliedsart:

```text
Lager 2027: Preis 150,00, Anzahlung 50,00 (erste Rate), Rest = der Restbetrag; Beitrag für die Dauer 5,00

                                 im Preis enthalten            zusätzlich zum Preis
Rechnung „Anzahlung“
  Anzahlung – Robin Beispiel ....... 50,00 ..................... 50,00
  Mitgliedsbeitrag für die Dauer
  der Veranstaltung – Robin Beispiel  5,00 ...................... 5,00
Rechnung „Rest“
  Rest – Robin Beispiel ............ 95,00   (150 − 5 − 50) ..... 100,00  (150 − 50)
Robin zahlt insgesamt               150,00                      155,00
```

- **Keine Zeile für Mitglieder** und keine bei einem Platz um 0 (die Person ist trotzdem für die Dauer Mitglied).
- *Im Preis enthalten* ist nie mehr als der Preis: Ein ermäßigter Platz um 3,00 mit einem Beitrag von 5,00 kostet 3,00.
- **Storniert vor dem ersten Tag**: Die Zeile verschwindet mit der Mitgliedschaft; die Korrektur der Rechnung enthält die
  Rate ohne den Beitrag. Später storniert bleibt die Zeile, solange die Rate nicht zurückgezahlt wird.

### Die Zustimmung

Der Text kommt von der Mitgliedsart (*Weitere Funktionen hinzufügen → Zustimmungstext für Veranstaltungen*; leer = der
Standardtext). Er ist ein **Pflichtkästchen** überall, wo sich jemand anmeldet, der am ersten Tag kein Mitglied ist: im
Portal (für ein Kind stimmt die erziehungsberechtigte Person zu) und in öffentlichen Formularen der Art *Veranstaltung*.
Kasmin bewahrt mit der Anmeldung auf, wann zugestimmt wurde, von wem, und den Text, wie er gezeigt wurde. Meldet das Team
jemanden an, hält *Die Person hat der Mitgliedschaft für die Dauer zugestimmt (z. B. auf Papier)* dasselbe fest.

Die Liste **Mitglieder für die Dauer der Veranstaltung** (Reiter *Listen* der Veranstaltung) zeigt alle in so einer Rolle:
die Mitgliedschaft, wann und von wem zugestimmt wurde, und den Text. *Zustimmung fehlt* heißt dort, dass die Mitgliedschaft
ohne Zustimmung entstand (z. B. bekam die Rolle ihre Art erst nach den Anmeldungen); tragen Sie sie mit *Zustimmung
eintragen* im Menü der Anmeldung ein.

### In Listen und Zahlen unterscheiden

- *Personen → Personen*, Filter **Mitgliedschaft**: *Mitgliedschaften für die Dauer einer Veranstaltung* zählen mit, bleiben
  weg oder werden allein gezeigt; die Spalte nennt die Veranstaltung. Mit einem Zeitraum beantwortet der Filter „Wer war
  2015 Mitglied?“ ([Mitgliedschaften](#in-der-personenliste)).
- *Veranstaltungen → Statistik*, Block *Mitglieder*: eigene Zeilen und eine Zeile für alle, die nur für die Dauer einer
  Veranstaltung Mitglied waren.
- Gruppen mit der Regel *Mitgliedschaft* enthalten sie nie.

### REST-API und MCP

- Veranstaltungen: `membership_fee` (`included`, `extra`) und je Rolle `event_membership_type` (ID oder genauer Name einer
  Mitgliedsart) und `event_membership_fee` in `GET|POST /events`, `PATCH /events/{id}`; MCP `create_event`, `update_event`.
- Mitgliedsarten: `consent_text` und das angezeigte `consent`.
- `GET /people/{id}/memberships` zeigt für so eine Mitgliedschaft `participation`, `event` und `event_title`.
- `POST /events/{id}/registrations` mit `"membership_consent": true` hält eine anderswo gegebene Zustimmung fest; `PATCH
  /participations/{id}` mit `membership_consent: true` hält sie später fest.
- `GET /events/{id}/lists/event_members`; `GET /statistics` mit `members_on` und `event_members`.
- Rechnungszeilen des Beitrags haben `kind` = `event_membership`.

### Beispiel: Ferienlager

Ein Verein veranstaltet ein Lager von acht Tagen (1.–8. August 2027) um 150,00; wer kein Mitglied ist, zahlt davon 5,00 als
Beitrag einer außerordentlichen Mitgliedschaft für die Dauer.

1. Veranstaltung *Ferienlager 2027*: Rolle *Kinder* (150,00); *Mitgliedschaft für die Dauer der Veranstaltung*: Art
   *Außerordentliches Mitglied*, Beitrag 5,00, *im Preis enthalten*; Zahlungsplan Anzahlung 50,00 und Rest.
2. Robin (kein Mitglied) wird angemeldet, die erziehungsberechtigte Person stimmt zu: Robin ist vom 1. bis 8. August
   außerordentliches Mitglied; die Anzahlungsrechnung enthält 50,00 + 5,00, der Rest 95,00. Ann, ordentliches Mitglied,
   zahlt 50,00 und 100,00 und bekommt keine Mitgliedschaft.
3. Jahre später beantwortet die Personenliste noch, wer 2027 Mitglied war: Robin wird gefunden, mit *Außerordentliches
   Mitglied – Ferienlager 2027*.
