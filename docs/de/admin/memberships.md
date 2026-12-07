# Mitgliedschaften

*Personen → Person → Mitgliedschaften* und *Personen → Mitgliedsarten*. Eine Mitgliedschaft sagt, dass eine Person von einem
ersten bis zu einem letzten Tag Mitglied einer **Mitgliedsart** ist (z. B. *Mitglied*, *Förderndes Mitglied*, *Ehrenmitglied*) –
eine Mitgliedschaft zur selben Zeit.
Mitgliedschaften entscheiden, wer den Mitgliedsbeitrag zahlt, wer in Gruppen mit der Regel *Mitgliedschaft* ist und was die
Personenseite und die Personenliste zeigen.

## Eine Mitgliedschaft vom ersten bis zum letzten Tag

```
          erster Tag (starts_on)                      letzter Tag (ends_on)
               │                                            │
  ─────────────┼──────────────── läuft ─────────────────────┼─────────── beendet ──────▶ Zeit
  beginnt      │                                            │
  später       2026-01-01                                   2027-06-30
```

- **Läuft** an einem Tag heißt: begonnen (erster Tag an oder vor diesem Tag) und nicht beendet (kein letzter Tag, oder der letzte
  Tag an oder nach diesem Tag). Der letzte Tag zählt ganz: Eine Mitgliedschaft, die am 30. Juni endet, läuft am 30. Juni und ist
  am 1. Juli beendet.
- **Beginnt später**: Der erste Tag kommt noch, z. B. eine heute eingetragene Mitgliedschaft ab 1. Jänner.
- **Beendet**: Der letzte Tag ist vorbei. Beenden löscht nichts – die Personenseite behält den ganzen Verlauf.

## Eine Mitgliedschaft zur selben Zeit

Eine Person hat **an jedem Tag höchstens eine Mitgliedschaft**, gleich welcher Art – auch eine Mitgliedschaft für die Dauer einer
Veranstaltung (siehe [Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md)). So steht es meist in den
Statuten: Ein Ehrenmitglied ist eine eigene Art (*Ehrenmitglied*), kein Zusatz zu *Mitglied*; Funktionen wie der Vorstand sind
[Rollen](roles.md), keine Mitgliedschaften. Wer am 30. Juni austritt und am 1. September wieder eintritt, hat zwei
Mitgliedschaften nacheinander: 2020-01-01 bis 2027-06-30 und ab 2027-09-01.

### Ein Wechsel der Art

Wird eine Mitgliedschaft einer **anderen Art** hinzugefügt, während an ihrem ersten Tag eine läuft, **wechselt die Art**: Die
laufende Mitgliedschaft endet **am Tag davor**, die neue beginnt an ihrem ersten Tag. Sonst ist nichts zu tun.

```text
Kim: Mitglied seit 2020-01-01; ab 2027-04-01 ist Kim Ehrenmitglied

vorher   Mitglied          2020-01-01 ────────────────────────────────────────▶ (offen)

         Mitgliedschaft hinzufügen: Ehrenmitglied, erster Tag 2027-04-01

nachher  Mitglied          2020-01-01 ──────────────── 2027-03-31
         Ehrenmitglied                                  2027-04-01 ───────────▶ (offen)
```

- Die Personenseite sagt, welche Mitgliedschaft wann endet: *Wechsel der Art: Die Mitgliedschaft Mitglied endet am 31.03.2027.*
  Das Protokoll hält *membership.type_changed* bei der alten Mitgliedschaft fest.
- Eine Mitgliedschaft, die später enden würde (z. B. gekündigt zum 31. Dezember), endet ebenso am Tag vor der neuen.
- Beiträge: Der Jahreslauf zählt einen Jahresbeitrag je Person und Jahr, den der zuerst begonnenen Mitgliedschaft (siehe
  [Grenzen](#grenzen)): Kim zahlt für 2027 den Beitrag von *Mitglied* und ab 2028 den von *Ehrenmitglied* (hier keinen).
- **Ein Wechsel der Art schuldet keine Beitrittsgebühr** – die Person tritt nicht bei, sie ist schon Mitglied. Das gilt immer,
  wenn am Tag vor dem neuen ersten Tag eine unbefristete Mitgliedschaft läuft: die, die jetzt endet, oder eine,
  die an diesem Tag schon geendet hat (z. B. *Mitglied* beendet zum 31.12.2026, *Förderndes Mitglied*
  ab 01.01.2027). Der Betrag bei *Mitgliedschaft hinzufügen*, in REST (`joining_fee`) und MCP wird dann nicht verwendet; die
  Personenseite meldet *Wechsel der Art: keine Beitrittsgebühr*. Das gilt auf jedem Weg: Personenseite, REST/MCP,
  Bewerbungsformular, Import (der nie eine verrechnet) und Automationen. Ein **neuer Eintritt** – am Tag davor keine
  unbefristete Mitgliedschaft, auch nach einer Lücke von einem Tag oder nach einer Mitgliedschaft für die Dauer einer
  Veranstaltung – schuldet die Beitrittsgebühr seiner Art:

  ```text
  Mitglied 2020-01-01 – (offen)        + Förderndes Mitglied ab 2027-04-01  → Wechsel der Art, Beitrittsgebühr 0
  Mitglied 2020-01-01 – 2026-12-31     + Förderndes Mitglied ab 2027-01-01  → Wechsel der Art, Beitrittsgebühr 0
  Mitglied 2020-01-01 – 2026-12-30     + Förderndes Mitglied ab 2027-01-01  → neuer Eintritt, Beitrittsgebühr von Förderndes Mitglied
  ```

### Was abgelehnt wird

Alles andere, wodurch eine Person an einem Tag zwei Mitgliedschaften hätte, wird abgelehnt – in der Verwaltung mit einer
Meldung, in der REST-API und über MCP mit 422 (Feld `type`). Nichts wird von selbst beendet oder gelöscht. Kim ist *Mitglied*
ab 2020-01-01 (offen):

| Kim fügt hinzu oder ändert … | Antwort |
|---|---|
| noch einmal *Mitglied* ab 2027-06-01 | abgelehnt: *Die Person hat in diesem Zeitraum schon eine Mitgliedschaft dieser Art.* (wie bisher) |
| *Ehrenmitglied* ab 2020-01-01 (dem ersten Tag der laufenden) | abgelehnt: Die laufende würde enden, bevor sie begonnen hat – korrigieren oder löschen Sie sie |
| *Ehrenmitglied* von 2019-01-01 bis 2020-06-30 (bevor die laufende begann) | abgelehnt, mit *Mitglied vom 01.01.2020 bis offen* |
| *Bearbeiten* einer beendeten Mitgliedschaft mit leerem letztem Tag, während die nächste folgt | abgelehnt: Das Korrigieren der Tage beendet nie eine andere Mitgliedschaft |

Auch eine Mitgliedschaft, die **später beginnt**, wird nie von selbst beendet. Lee hat *Mitglied* ab 2027-09-01:

```text
Lee      Mitglied                                     2027-09-01 ──────▶ (offen)
         Ehrenmitglied ab 2027-04-01, offen         → abgelehnt: „… die Mitgliedschaft Mitglied vom 01.09.2027 bis offen …"
         Ehrenmitglied 2027-04-01 bis 2027-08-31    → angenommen (endet am Tag davor)
```

### Überall gleich

Die Regel steht an einer Stelle der Geschäftslogik, und jeder Weg hinein verwendet sie:

| Weg | Was passiert |
|---|---|
| Personenseite, *Mitgliedschaft hinzufügen* | Wechsel der Art mit Meldung, oder eine Ablehnung als Meldung |
| REST `POST /people/{id}/memberships`, MCP `add_membership` | Wechsel der Art – die Antwort listet alle Mitgliedschaften, die beendete mit ihrem neuen `ends_on`; sonst 422 |
| Personenseite *Bearbeiten*, REST `PATCH /people/{id}/memberships/{nummer}`, MCP `update_membership` | beendet nichts; eine Überschneidung antwortet 422 |
| Import (Datei, Webling, REST `POST /people`, MCP) | eine Art, die die Person hat (oder hatte), wird wie bisher nicht noch einmal importiert; eine andere Art ist ein Wechsel der Art, und ein [Rückgängigmachen](import.md) des Imports lässt die alte Mitgliedschaft wieder laufen; ein Konflikt ist eine Meldung der Zeile (*membership_type Ehrenmitglied: Die Person hat in diesem Zeitraum die Mitgliedschaft Mitglied vom …*), der Rest der Zeile wird importiert |
| Formular *Bewerbung* ([Anmeldung und öffentliche Formulare](registration.md)) | wer eine laufende oder später beginnende unbefristete Mitgliedschaft hat – gleich welcher Art –, bekommt keine neue: Ein Formular wechselt nie die Art eines Mitglieds, das tut das Büro |
| Anmeldung zu einer Veranstaltung mit Mitgliedschaft für ihre Dauer | nur für Nicht-Mitglieder, nie an Tagen, die eine andere Mitgliedschaft abdeckt ([Details](event-memberships.md)) |
| *Mitgliedschaft beenden zum …*, *Löschen* | entfernen nur Tage, machen nie eine Überschneidung |

### Gleichzeitige Mitgliedschaften aus älteren Versionen

Ältere Versionen erlaubten Mitgliedschaften **verschiedener** Arten zur selben Zeit (z. B. *Mitglied* und *Vorstandsmitglied*).
Das Update **ändert keine davon** – welche richtig ist, weiß nur die Organisation. Es hält fest, wie viele Personen es gefunden
hat, und ab dann:

- zeigt *Verwaltung → Systemstatus* die Warnung **Gleichzeitige Mitgliedschaften** mit der Zahl der Personen und listet sie
  (höchstens 50) mit ihren gleichzeitigen Mitgliedschaften und einem Link zur Person auf;
- meldet eine **Systembenachrichtigung** es den Administratorinnen und Administratoren (die Glocke, einmal auch per Mail); sie
  verschwindet von selbst, sobald die letzte Person korrigiert ist.

```text
Gleichzeitige Mitgliedschaften – 2 Personen haben gleichzeitige Mitgliedschaften …     [Warnung]
  Das Update am 12.01.2028 hat 2 gefunden.
  Ann Beispiel
    • Mitglied 01.01.2020 – offen
    • Vorstandsmitglied 01.01.2024 – offen
  Ben Beispiel
    • Mitglied 01.01.2020 – 01.01.2024
    • Ehrenmitglied 01.01.2024 – offen               (beide am 1. Jänner 2024)
```

Korrigieren Sie jede Person auf der Personenseite, Reiter *Mitgliedschaften*: Beenden Sie die ältere Mitgliedschaft am Tag vor
dem Beginn der neueren (Ann: *Mitglied* → *Bearbeiten* → letzter Tag 2023-12-31; Ben ebenso), oder löschen Sie eine irrtümlich
eingetragene. Eine Funktion wie *Vorstandsmitglied* gehört in eine [Rolle](roles.md): Rolle vergeben, dann die Mitgliedschaft
löschen. Die Liste wird bei jedem Aufruf der Seite berechnet – eine korrigierte Person verschwindet sofort daraus. Auch eine
Eine Mitgliedschaft für die Dauer einer Veranstaltung erscheint nicht, wenn während der Veranstaltung eine andere Mitgliedschaft
beginnt: Sie endet von selbst am Tag davor, und das Update mit dieser Regel hat die älteren Fälle dieser Art beendet (siehe
[Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md#wann-die-mitgliedschaft-entsteht-wandert-und-geht)).

## Auf der Personenseite

Der Reiter *Mitgliedschaften* zeigt jede Mitgliedschaft mit Art, erstem Tag, letztem Tag und Stand (läuft, beginnt später,
beendet). Wer Personen sehen darf (Ansehen), sieht ihn; wer Personen ändern darf (Bearbeiten), kann

| Aktion | Was passiert |
|---|---|
| *Mitgliedschaft hinzufügen* | Art, erster Tag (vorbelegt heute), optional letzter Tag und – bei Arten mit Beitrittsgebühr – die Beitrittsgebühr dieser Mitgliedschaft (siehe unten). Eine laufende Mitgliedschaft einer anderen Art endet am Tag davor ([Wechsel der Art](#ein-wechsel-der-art)) |
| *Mitgliedschaft beenden* | der letzte Tag, vorbelegt heute; sichtbar, solange eine Mitgliedschaft keinen oder einen künftigen letzten Tag hat |
| *Bearbeiten* | korrigiert den ersten oder letzten Tag (ein leerer letzter Tag lässt eine beendete Mitgliedschaft wieder laufen – wenn keine weitere Mitgliedschaft folgt) |
| *Löschen* | für eine irrtümlich eingetragene Mitgliedschaft; sie verschwindet aus dem Verlauf. Zum Beenden einen letzten Tag eintragen |

Jede Änderung steht im Protokoll (*Membership.created*, *.updated*, *.deleted*).

Eine **Mitgliedsnummer** ist ein Stammdatenfeld der Art *automatische Nummer*; bei *Nummer vergeben bei: erster
unbefristeter Mitgliedschaft* (Voreinstellung) bekommt eine Person die nächste Nummer, sobald ihre erste unbefristete
Mitgliedschaft eingetragen wird – auf der Personenseite, über die API, MCP oder einen Import gleichermaßen (siehe
[Stammdatenfelder](person-fields.md), Abschnitt *Automatische Nummern*).

## In der Personenliste

*Personen → Personen* zeigt drei Spalten, die sich ausblenden lassen: **Mitgliedschaft** (die Art; *(beendet)* oder *(beginnt
später)*, wenn sie nicht läuft), **Mitglied seit** und **Mitglied bis**. Eine Zeile zeigt eine Mitgliedschaft: die laufende (von
mehreren aus älteren Versionen die zuerst begonnene), sonst die als Nächstes beginnende, sonst die zuletzt beendete.

Der Filter **Mitgliedschaft** findet Personen nach dem Stand ihrer Mitgliedschaft **an einem Tag** (leer = heute), einer Art oder
aller Arten:

| Stand | Wer gefunden wird |
|---|---|
| läuft | an dem Tag läuft eine Mitgliedschaft |
| beendet | eine Mitgliedschaft endete vor dem Tag, und keine läuft an ihm |
| beginnt später | eine Mitgliedschaft beginnt nach dem Tag |
| keine Mitgliedschaft | an dem Tag läuft keine Mitgliedschaft (auch Personen, die nie eine hatten) |

Beispiel: *läuft · Mitglied · 31.12.2026* zeigt alle, die Ende 2026 Mitglied waren – auch die, die seither ausgetreten sind.

### Mitgliedschaft beenden zum …

Personen in der Liste auswählen, *Sammelaktionen → Mitgliedschaft beenden zum …*: ein Tag und optional eine Art. Jede
Mitgliedschaft, die an diesem Tag noch läuft (der Art oder aller Arten), bekommt den Tag als letzten Tag. Mitgliedschaften, die
nach dem Tag beginnen, bleiben unverändert und werden in der Meldung gezählt (*2 Mitgliedschaften beendet. 1 beginnt nach diesem
Tag und bleibt unverändert.*); früher beendete werden nicht geändert. Typischer Fall: wer bis zur Frist nicht gezahlt hat,
*Mitgliedschaft beenden zum 31.12.*

## Gruppen mit der Regel „Mitgliedschaft“

Eine Gruppe nach Regeln mit der Regel *Mitgliedschaft: Mitglied* enthält alle, deren Mitgliedschaft dieser Art **heute läuft**:
Der erste Tag muss gekommen und der letzte Tag darf nicht vorbei sein (bis 0.33 zählte nur der letzte Tag, sodass jemand, dessen
Mitgliedschaft im nächsten Monat beginnt, schon in der Gruppe war). Gruppen nach Regeln folgen einer neuen, geänderten oder beendeten
Mitgliedschaft sofort (seit 0.50) und werden stündlich, beim Speichern und vor jeder Aussendung neu berechnet – eine
Mitgliedschaft ab 1. Jänner bringt die Person mit dem ersten stündlichen Lauf am 1. Jänner in die Gruppe.

## Mitgliedsarten und Beiträge

*Personen → Mitgliedsarten*: der Name (eindeutig), die **Dauer**, ob Mitglieder dieser Art einen Beitrag zahlen
(**Mitgliedsbeitrag**) mit seinem **Beitragsintervall**, der **Beitrag** eines Zeitraums, **wann die Rechnungen entstehen** und das
**Zahlungsziel**, worauf er gebucht wird (das **Ertragskonto** und die Kostenstelle, siehe [Buchhaltung](accounting.md)), der
**Beitrag im Eintrittsjahr** und die **Beitrittsgebühr** mit eigenem Schalter und Zahlungsziel.

Jede Rechnung über Mitgliedsbeiträge geht an die zahlende Person (für ein Kind seine erziehungsberechtigte Person, siehe
[Familien](families.md), sonst das Mitglied) – zwei Kinder derselben erziehungsberechtigten Person stehen auf einer Rechnung. Kasmin
erstellt sie auf einem von zwei Wegen (Paket 17):

| Weg | Für | Wie |
|---|---|---|
| **Von Hand für ein gewähltes Jahr** | jährliche Arten | die Automation *Mitgliedsbeiträge* (*Veranstaltungen → Automationen*, per Schaltfläche mit Bestätigung; Einstellung *Jahr*, leer = aktuelles Jahr) – z. B. im Jänner oder im Herbst als Vorauszahlung für das nächste Jahr. Sie lässt sich beliebig oft wieder starten: Sie verrechnet nur, was noch fehlt (z. B. wer seit dem letzten Lauf eingetreten ist). |
| **Von Kasmin an einem Tag** | Arten, deren Rechnungen *am 1. des Zeitraums* oder *einige Tage vorher* entstehen | die Automation *Mitgliedsbeiträge je Zeitraum* (täglich 06:30, **mit Freigabe**, aktiv): Sie listet jeden Tag die Zeiträume, deren Tag gekommen ist, die Freigebenden entscheiden wie bei den Zahlungserinnerungen; im Modus *Automatisch* verrechnet sie ohne Rückfrage. |

Die **Dauer** einer Art ist *unbefristet* oder *für die Dauer einer Veranstaltung* (seit Paket 16; davor hieß das Feld *Gilt
für*, mit *ein Kalenderjahr* und *die Dauer einer Veranstaltung* – die Arten und ihre Mitgliedschaften bleiben, wie sie waren).
Eine **unbefristete** Mitgliedschaft läuft, bis sie beendet wird (alles in diesem Abschnitt); mit *Mitgliedsbeitrag* wird je
Zeitraum ein Beitrag verrechnet. Mitglieder einer Art **für die Dauer einer Veranstaltung** (seit 0.38) entstehen nur durch
Anmeldungen, für die Tage einer Veranstaltung, nie in den Beitragsläufen und ohne Beitrittsgebühr – siehe
[Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md). Die Dauer lässt sich nicht mehr ändern, sobald die Art
Mitgliedschaften hat. Der Filter *Mitgliedschaft* der Personenliste kann sie ausblenden (*Art der Mitgliedschaft*: *nur
unbefristete*).

**Mitgliedsbeitrag** (seit Paket 16; davor *Zahlt Beitrag*): Mitglieder dieser Art zahlen einen Beitrag – bei einer unbefristeten
Art je Zeitraum, bei einer Art für die Dauer einer Veranstaltung je Veranstaltung. Wer nicht zahlt, **bleibt Mitglied**: Kasmin
erinnert und mahnt wie bei jeder Rechnung ([Rechnungen](invoices.md)), beendet die Mitgliedschaft aber nicht von selbst. Beenden
Sie sie dann von Hand – auf der Personenseite unter *Mitgliedschaften*, für mehrere Personen mit der Sammelaktion *Mitgliedschaft
beenden zum …* der Personenliste (siehe oben) –, am besten zum Ende des letzten bezahlten Zeitraums: 2026 bezahlt, 2027 nicht,
*Mitgliedschaft beenden zum 31.12.2026*.

Das **Ertragskonto** ist Pflicht (seit Paket 16): Eine neue Art hat *Mitgliedsbeiträge* vorausgewählt, ein leeres Ertragskonto
wird nicht angenommen – in der Verwaltung und über REST (422); MCP lässt einen leeren Wert weg, das Konto bleibt. Eine Art, die
über REST oder MCP ohne `revenue_account` angelegt wird, bekommt *Mitgliedsbeiträge*. Das Update auf Paket 16 setzt jede Art ohne
Ertragskonto (oder mit einem, das es nicht mehr gibt) auf *Mitgliedsbeiträge*; solche Arten wurden schon bisher auf
*Mitgliedsbeiträge* gebucht, die Buchungen ändern sich also nicht. Wird später ein Ertragskonto gelöscht (das geht nur ohne
Buchungen), gilt dasselbe für die Arten, die es verwendet haben: Sie bekommen wieder *Mitgliedsbeiträge*. Beispiel: Die Art
*Fördermitglied* bucht auf das Konto *Fördermitglieder*; dieses wird gelöscht, bevor darauf gebucht wurde → die Art bucht ab dann
auf *Mitgliedsbeiträge*. Die Beitrittsgebühr wird auf dasselbe Konto gebucht – das Feld steht deshalb auch bei einer Art, die nur
eine Beitrittsgebühr hat.

### Das Beitragsintervall

Seit Paket 17 hat jede unbefristete Art ein **Beitragsintervall**: *monatlich*, *vierteljährlich*, *halbjährlich* oder *jährlich*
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
Rechnung ([Rechnungen](invoices.md)) und rechnen ab der Fälligkeit der Rechnung des Zeitraums.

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

Mit Freigabe (Voreinstellung) wird nichts verrechnet, bevor jemand freigibt; jede zahlende Person ist ein Eintrag, der sich
abwählen lässt. Die Automation lässt sich auf *Automatisch* stellen (*Veranstaltungen → Automationen → Mitgliedsbeiträge je
Zeitraum → Modus*) – dann verrechnet sie ohne Rückfrage, sobald der Tag gekommen ist (bis zu *Höchstens … Aktionen ohne Freigabe*
Rechnungen je Lauf; eine längere Liste fragt nach Freigabe). Das ist eine Einstellung für alle Arten; ob eine Art überhaupt
automatisch verrechnet wird, ist die Einstellung der Art.

Eine Freigabe-Anfrage behält ihre Zeiträume auch über den Jahreswechsel: Die Liste vom 28. Dezember mit *Mitgliedsbeitrag
Dezember 2027*, freigegeben am 3. Jänner, verrechnet den Dezember trotzdem (höchstens aus dem vorigen Kalenderjahr; eine Anfrage
läuft nach den Tagen der Freigaben ab). Was niemand rechtzeitig freigibt, schlägt Kasmin im neuen Jahr nicht noch einmal vor – die
letzten Anfragen im Dezember also vor ihrem Ablauf entscheiden oder den Monat mit einer Einzelrechnung verrechnen.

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

Alle weiteren Zeiträume werden voll verrechnet. Beträge werden auf den Cent gerundet (vierteljährlich 25,00, 2 von 3 Monaten: 16,67).

### Nie doppelt

Ein Tag wird höchstens einmal bezahlt. Ein Zeitraum schuldet nur seine Monate, die noch **nicht gedeckt** sind:

- durch eine gültige Rechnung über einen Mitgliedsbeitrag der Person – jeder Art und jedes Intervalls, auch ein Jahresbeitrag von
  vor Paket 17 und der Beitrag als Rate einer Veranstaltung (eine stornierte Rechnung deckt nicht mehr: ihr Zeitraum ist wieder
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
| kein Beitrag im Eintrittsjahr (erst ab dem nächsten vollen Jahr) | nichts; der erste Beitrag ist der des nächsten Jahres (seit Paket 17) | Eintritt am 15. März 2027: nichts für 2027, 60,00 für 2028 |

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

Eine Art kann eine **Beitrittsgebühr** haben – mit eigenem Schalter *Beitrittsgebühr verrechnen*, **unabhängig vom
Mitgliedsbeitrag** (seit Paket 17; auch eine Art ohne Mitgliedsbeitrag kann eine haben). Ihre Felder (Betrag, Raten,
Zahlungsziel) erscheinen erst, wenn der Schalter an ist; ausgeschaltet ist die Beitrittsgebühr 0. Sie wird beim Eintritt einmal
verrechnet, **in einer oder in bis zu 20 Raten**; die Raten sind gleich groß, Cent, die sich nicht teilen lassen, kommen in die
erste Rate.

**Die Rechnung kommt sofort** (seit Paket 17): Die Standard-Automation *Rechnung Beitrittsgebühr* (Auslöser *Neue Mitgliedschaft*,
Modus *Automatisch*, aktiv) erstellt eine eigene Rechnung über die Beitrittsgebühr, sobald die Mitgliedschaft hinzugefügt wird –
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
- **Ausgeschaltet** (*Veranstaltungen → Automationen → Rechnung Beitrittsgebühr*): Die erste Rate kommt mit der ersten Rechnung über
  Mitgliedsbeiträge, wie vor Paket 17. Per Schaltfläche gestartet, listet die Automation jede Mitgliedschaft, deren erste Rate noch
  nicht verrechnet ist, und verrechnet sie nach der Bestätigung.
- **Was eine Mitgliedschaft schuldet, steht beim Hinzufügen fest**: Die Mitgliedschaft übernimmt Beitrittsgebühr und Ratenzahl
  ihrer Art, wie sie an diesem Tag sind. Wird die Art später geändert, ändert das bestehende Mitgliedschaften nicht. Bei
  *Mitgliedschaft hinzufügen* (und in der API) lässt sich der Betrag für diese Mitgliedschaft ändern oder auf 0 setzen, z. B. bei
  einem Wiedereintritt oder einem Ehrenmitglied. Ein [Wechsel der Art](#ein-wechsel-der-art) schuldet keine.
- **Mitgliedschaften von vor Version 0.34 und importierte Mitgliedschaften schulden keine Beitrittsgebühr** – sie sind früher
  eingetreten. Das Update auf Paket 17 setzt die Beitrittsgebühr von Arten ohne Mitgliedsbeitrag auf 0: Sie haben bisher keine
  verrechnet. Ebenso bei den Mitgliedschaften solcher Arten, die noch eine eigene Beitrittsgebühr hatten (aus der Zeit, als die Art
  einen Mitgliedsbeitrag hatte, oder eingetippt): 0, oder – wenn schon Raten verrechnet sind – keine weitere Rate. Beispiel:
  *Ehrenmitglied* ohne Mitgliedsbeitrag, Una mit 40,00, nie verrechnet → 0; Vic mit 30,00 in 3 Raten, die erste 2025 verrechnet →
  keine zweite. Nach dem Update wird nichts verrechnet, was vorher nicht verrechnet worden wäre.
- Wer austritt, bevor alle Raten verrechnet sind, bekommt die restlichen Raten nicht automatisch: Das Jahr des Austritts bekommt
  noch seine Rate, die Jahre danach keine. Wenn die Statuten es vorsehen, den Rest mit einer Einzelrechnung verrechnen.

### Zahlungsziel je Art

*Zahlungsziel Mitgliedsbeitrag* und *Zahlungsziel Beitrittsgebühr* (Tage bis zur Fälligkeit, 0–365) stehen je Art und sind aus der
Einstellung der Rechnungen vorbelegt (*Buchhaltung → Rechnungseinstellungen*, *Zahlungsziel (Tage)*); leer heißt diese
Einstellung. Erinnerungen und Mahnungen rechnen ab der Fälligkeit ([Rechnungen](invoices.md)). Beispiel: Mitgliedsbeitrag 14 Tage,
Beitrittsgebühr 30 Tage – Eintritt am 1. April: Die Rechnung der Beitrittsgebühr ist am 1. Mai fällig, der Beitrag für April am
15. April. Eine Rechnung mit Beiträgen mehrerer Arten (zwei Kinder einer erziehungsberechtigten Person) nimmt das längste dieser
Zahlungsziele.

### Die Beiträge in der Buchhaltung

Mit Buchhaltung ist ein Beitrag Ertrag der **Buchungsperiode seines Beitragszeitraums**: Eine Rechnung, die vor ihrem Zeitraum
entsteht und deren Zeitraum in einer späteren Buchungsperiode liegt – der Jänner-Beitrag, am 27. Dezember verrechnet, der
Jahresbeitrag 2028, im Herbst 2027 verrechnet –, bucht den Ertrag auf *Erhaltene Anzahlungen* und bucht ihn am ersten Tag
dieser Buchungsperiode auf das Ertragskonto um, wie eine Anzahlung für eine spätere Veranstaltung (siehe
[Buchhaltung](accounting.md#mitgliedsbeiträge-für-eine-spätere-periode)). Beiträge, deren Zeitraum in derselben Buchungsperiode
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
- Kasmin beendet Mitgliedschaften nicht von selbst (z. B. nach einem nicht bezahlten Beitrag) – nur ein
  [Wechsel der Art](#ein-wechsel-der-art) beendet die laufende Mitgliedschaft; dafür gibt es *Mitgliedschaft beenden zum …*.

## REST-API und MCP

Scopes `people:read` / `people:write`:

- `GET /people/{id}/memberships` – alle Mitgliedschaften einer Person mit `status` (`running`, `future`, `ended`), `joining_fee`
  und `joining_fee_installments`.
- `POST /people/{id}/memberships` (`type` = ID oder Name, `starts_on` vorbelegt heute, `ends_on`, optional `joining_fee` und
  `joining_fee_installments`; vorbelegt die der Art, `0` erlässt sie). Eine laufende Mitgliedschaft einer anderen Art endet am Tag
  davor (Wechsel der Art; die Antwort listet sie mit ihrem neuen `ends_on`); dieselbe Art noch einmal oder eine Mitgliedschaft, die
  an oder nach `starts_on` beginnt, antwortet 422 (Feld `type`).
- `PATCH /people/{id}/memberships/{nummer}` (`ends_on` = der letzte Tag, `null` lässt sie wieder laufen; `starts_on` korrigiert den
  ersten Tag; eine Überschneidung mit irgendeiner anderen Mitgliedschaft antwortet 422), `DELETE /people/{id}/memberships/{nummer}`
  (eine irrtümlich eingetragene Mitgliedschaft).
- `POST /memberships/end` (`people` = Liste von Personen-IDs, `ends_on`, optional `type`): *Mitgliedschaft beenden zum …*; die
  Antwort zählt `ended`, `later` und `people`.
- Mitgliedsarten: `joining_fee`, `joining_fee_installments`, `first_year` (`full`, `cutoff`, `monthly`, `none`), `first_year_from`
  (`MM-TT`, z. B. `07-01`) und `first_year_percent` in `GET|POST /membership-types` und `PATCH /membership-types/{type}`; seit Paket 17
  `fee_interval` (`month`, `quarter`, `half_year`, `year`), `fee_run` (`manual` – nur jährlich –, `start`, `before`),
  `fee_run_days`, `fee_due_days` und `joining_fee_due_days` (`null` = Einstellung der Rechnungen). `fee_run` `manual` bei einem
  kürzeren Intervall antwortet 422 (Feld `fee_run`), `before` ohne Tage 422 (Feld `fee_run_days`). Beispiel:
  `PATCH /membership-types/Mitglied` mit `{"fee_interval": "quarter", "fee": 30, "fee_run": "before", "fee_run_days": 14,
  "fee_due_days": 21}` – 30,00 je Quartal, 14 Tage vor jedem Quartal verrechnet, fällig nach 21 Tagen.
- Automationen (Scope `automations:write`): Die Standard-Automationen *Mitgliedsbeiträge je Zeitraum* (`membership_period_invoices`,
  Einstellung `send`) und *Rechnung Beitrittsgebühr* (`joining_fee_invoices`, Auslöser `on_membership_added`, Einstellung `send`)
  werden wie jede andere geändert und gestartet ([Automationen](automations.md)).
- MCP: `list_memberships`, `add_membership`, `update_membership`, `delete_membership`, `end_memberships`,
  `list_membership_types`, `create_membership_type`, `update_membership_type`.

Beispiel: `POST /memberships/end` mit `{"people": ["01J…", "01K…"], "ends_on": "2027-12-31", "type": "Mitglied"}`.

Beispiel eines Wechsels der Art: `POST /people/01J…/memberships` mit `{"type": "Ehrenmitglied", "starts_on": "2027-04-01"}`
am 15. März 2027 antwortet 201 mit

```json
{"data": [
  {"id": 42, "name": "Ehrenmitglied", "starts_on": "2027-04-01", "ends_on": null, "status": "future"},
  {"id": 17, "name": "Mitglied", "starts_on": "2020-01-01", "ends_on": "2027-03-31", "status": "running"}
]}
```

(gekürzt: jeder Eintrag hat alle Felder von `GET`).
