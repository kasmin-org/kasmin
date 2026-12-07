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
(**Mitgliedsbeitrag**), der **Jahresbeitrag**, worauf er gebucht wird (das **Ertragskonto** und die Kostenstelle, siehe
[Buchhaltung](accounting.md)), der **Beitrag im Eintrittsjahr** und die **Beitrittsgebühr**. Die Automation
*Mitgliedsbeiträge* (*Veranstaltungen → Automationen*, von Hand mit Bestätigung gestartet) erstellt für ein Jahr je
zahlender Person (für ein Kind seine erziehungsberechtigte Person, siehe [Familien](families.md), sonst das Mitglied) eine Rechnung mit allem, was fällig und noch nicht verrechnet ist – zwei Kinder derselben
erziehungsberechtigten Person stehen auf einer Rechnung. Sie lässt sich im Lauf des Jahres beliebig oft wieder starten: Sie
verrechnet nur, was noch fehlt (z. B. wer seit dem letzten Lauf eingetreten ist).

Die **Dauer** einer Art ist *unbefristet* oder *für die Dauer einer Veranstaltung* (seit Paket 16; davor hieß das Feld *Gilt
für*, mit *ein Kalenderjahr* und *die Dauer einer Veranstaltung* – die Arten und ihre Mitgliedschaften bleiben, wie sie waren).
Eine **unbefristete** Mitgliedschaft läuft, bis sie beendet wird (alles in diesem Abschnitt); mit *Mitgliedsbeitrag* wird je
Kalenderjahr ein Beitrag verrechnet (Beitragslauf). Mitglieder einer Art **für die Dauer einer Veranstaltung** (seit 0.38)
entstehen nur durch Anmeldungen, für die Tage einer Veranstaltung, nie im Jahreslauf und ohne Beitrittsgebühr – siehe
[Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md). Die Dauer lässt sich nicht mehr ändern, sobald die Art
Mitgliedschaften hat. Der Filter *Mitgliedschaft* der Personenliste kann sie ausblenden (*Art der Mitgliedschaft*: *nur
unbefristete*).

**Mitgliedsbeitrag** (seit Paket 16; davor *Zahlt Beitrag*): Mitglieder dieser Art zahlen einen Beitrag – bei einer unbefristeten
Art je Kalenderjahr im Beitragslauf, bei einer Art für die Dauer einer Veranstaltung je Veranstaltung. Wer nicht zahlt, **bleibt
Mitglied**: Kasmin erinnert und mahnt wie bei jeder Rechnung ([Rechnungen](invoices.md)), beendet die Mitgliedschaft aber nicht
von selbst. Beenden Sie sie dann von Hand – auf der Personenseite unter *Mitgliedschaften*, für mehrere Personen mit der
Sammelaktion *Mitgliedschaft beenden zum …* der Personenliste (siehe oben) –, am besten zum Ende des letzten bezahlten Jahres:
2026 bezahlt, 2027 nicht, *Mitgliedschaft beenden zum 31.12.2026*.

Das **Ertragskonto** ist Pflicht (seit Paket 16): Eine neue Art hat *Mitgliedsbeiträge* vorausgewählt, ein leeres Ertragskonto
wird nicht angenommen – in der Verwaltung und über REST (422); MCP lässt einen leeren Wert weg, das Konto bleibt. Eine Art, die
über REST oder MCP ohne `revenue_account` angelegt wird, bekommt *Mitgliedsbeiträge*. Das Update auf Paket 16 setzt jede Art ohne
Ertragskonto (oder mit einem, das es nicht mehr gibt) auf *Mitgliedsbeiträge*; solche Arten wurden schon bisher auf
*Mitgliedsbeiträge* gebucht, die Buchungen ändern sich also nicht. Wird später ein Ertragskonto gelöscht (das geht nur ohne
Buchungen), gilt dasselbe für die Arten, die es verwendet haben: Sie bekommen wieder *Mitgliedsbeiträge*. Beispiel: Die Art
*Fördermitglied* bucht auf das Konto *Fördermitglieder*; dieses wird gelöscht, bevor darauf gebucht wurde → die Art bucht ab dann
auf *Mitgliedsbeiträge*.

### Der Beitrag im Eintrittsjahr

Die Regel der Art entscheidet, was jemand für das Jahr zahlt, in dem die Mitgliedschaft **beginnt** (ihr erster Tag). Alle späteren
Jahre zahlen den vollen Jahresbeitrag. Der letzte Tag einer Mitgliedschaft ändert den Beitrag nicht: Ein Beitrag gilt je
begonnenem Jahr.

| Regel | Im Eintrittsjahr | Beispiel: Jahresbeitrag 60,00 |
|---|---|---|
| voller Beitrag | der ganze Beitrag | Eintritt am 20. November: 60,00 |
| ein Anteil ab einem Tag im Jahr | ab diesem Tag der Anteil in Prozent, davor der volle Beitrag | *50 % ab 01.07*: Eintritt am 30. Juni: 60,00 · am 1. Juli: 30,00 · am 15. Dezember: 30,00 |
| nach Monaten | die Monate vom Eintrittsmonat bis Dezember | Eintritt am 20. Jänner: 12/12 = 60,00 · am 15. März: 10/12 = 50,00 · am 1. Dezember: 1/12 = 5,00 |

Der Anteil ab einem Tag kann auch 0 % sein: *0 % ab 01.10* heißt, wer im letzten Quartal eintritt, zahlt für dieses Jahr nichts.
Beträge werden auf den Cent gerundet: Ein Jahresbeitrag von 50,00 nach Monaten ab März ist 10/12 × 50,00 = 41,67. Die
Rechnungszeile nennt den Anteil: *Mitgliedsbeitrag 2027 – Kim Beispiel (50 % ab 1. Juli)* oder *(10 von 12 Monaten)*.

**Monate oder ein Tag?** Nach Monaten ist am gerechtesten und braucht keine Entscheidung über einen Tag; ein Tag (oft „halber
Beitrag ab 1. Juli“) ist bei der Generalversammlung leichter zu erklären und steht so in vielen Statuten. Beides lässt sich je Art
wählen.

### Die Beitrittsgebühr

Eine Art kann eine **Beitrittsgebühr** haben: einen Betrag, der beim Eintritt einmal verrechnet wird, **in einer oder in bis zu 20
Jahresraten**. Die Raten sind gleich groß; Cent, die sich nicht teilen lassen, kommen in die erste Rate:

```
Beitrittsgebühr 2.500,00 in 3 Jahresraten (erster Tag der Mitgliedschaft: 1. April 2027)

  Jahreslauf 2027 ──▶ Mitgliedsbeitrag 2027 ...............  60,00
                      Beitrittsgebühr (Rate 1 von 3) ...... 833,34
  Jahreslauf 2028 ──▶ Mitgliedsbeitrag 2028 ...............  60,00
                      Beitrittsgebühr (Rate 2 von 3) ...... 833,33
  Jahreslauf 2029 ──▶ Mitgliedsbeitrag 2029 ...............  60,00
                      Beitrittsgebühr (Rate 3 von 3) ...... 833,33
  Jahreslauf 2030 ──▶ Mitgliedsbeitrag 2030 ...............  60,00      (Beitrittsgebühr bezahlt: 2.500,00)
```

- Die Beitrittsgebühr ist eine **eigene Zeile** auf der Rechnung der Mitgliedsbeiträge (Art *Beitrittsgebühr*), gebucht auf das
  Ertragskonto und die Kostenstelle der Mitgliedsart – wie der Jahresbeitrag. Eine Beitrittsgebühr ohne Jahresbeitrag
  (Jahresbeitrag 0) geht auch: Die Rechnung hat dann nur die Beitrittsgebühr.
- **Höchstens eine Rate pro Jahr.** Wurde der Lauf eines Jahres ausgelassen, verrechnet der nächste Lauf die nächste Rate – es geht
  nichts verloren, es dauert nur ein Jahr länger. Eine stornierte Rechnung (Gutschrift) macht ihre Rate wieder fällig.
- **Was eine Mitgliedschaft schuldet, steht beim Hinzufügen fest**: Die Mitgliedschaft übernimmt Beitrittsgebühr und Ratenzahl
  ihrer Art, wie sie an diesem Tag sind. Wird die Art später geändert, ändert das bestehende Mitgliedschaften nicht. Bei
  *Mitgliedschaft hinzufügen* (und in der API) lässt sich der Betrag für diese Mitgliedschaft ändern oder auf 0 setzen, z. B. bei
  einem Wiedereintritt oder einem Ehrenmitglied. Ein [Wechsel der Art](#ein-wechsel-der-art) schuldet keine.
- **Mitgliedschaften von vor Version 0.34 und importierte Mitgliedschaften schulden keine Beitrittsgebühr** – sie sind früher
  eingetreten. Eine Art ohne Beitrag (*Mitgliedsbeitrag* aus) verrechnet auch keine Beitrittsgebühr.
- Wer austritt, bevor alle Raten verrechnet sind, bekommt die restlichen Raten nicht automatisch: Der Lauf eines Jahres verrechnet
  die Mitgliedschaften, die an mindestens einem Tag dieses Jahres laufen – das Jahr des Austritts bekommt noch seine Rate, die
  Jahre danach keine. Wenn die Statuten es vorsehen, den Rest mit einer Einzelrechnung verrechnen.

### Beispiel eines ganzen Jahres

Art *Mitglied*: Jahresbeitrag 40,00, *50 % ab 01.07*, Beitrittsgebühr 30,00 in einer Rate. Der Lauf 2027 im Oktober findet:

| Person | Erster Tag | Zeilen der Rechnung 2027 |
|---|---|---|
| Alex (Mitglied seit 2019) | 2019-03-01 | Mitgliedsbeitrag 2027: 40,00 |
| Bo (im Frühling eingetreten) | 2027-04-15 | Mitgliedsbeitrag 2027: 40,00 · Beitrittsgebühr: 30,00 |
| Cleo (im Sommer eingetreten) | 2027-08-01 | Mitgliedsbeitrag 2027 (50 % ab 1. Juli): 20,00 · Beitrittsgebühr: 30,00 |
| Dana (tritt nächstes Jahr ein) | 2028-01-01 | – (die Mitgliedschaft hat 2027 noch nicht begonnen) |

2028 zahlen alle vier 40,00, Dana zusätzlich die Beitrittsgebühr von 30,00.

### Grenzen

- Die Beiträge eines Jahres zählen **einen Jahresbeitrag je Person**: den der Mitgliedschaft, die unter denen mit Jahresbeitrag
  zuerst begonnen hat. Wer mitten im Jahr von *Kind* zu *Mitglied* wechselt, zahlt für dieses Jahr den Beitrag der ersten Art und
  ab dem nächsten Jahr den der neuen. Eine Mitgliedschaft ohne Jahresbeitrag (z. B. *auf Lebenszeit bezahlt*) verdeckt nie den
  Beitrag einer anderen Art. Eine **Beitrittsgebühr** schuldet jede Mitgliedschaft, die eine hat, auch eine zweite im selben Jahr.
- Der Beitrag als Rate einer Veranstaltung (*Art: Mitgliedsbeitrag* in den Raten einer Veranstaltung) ist immer der volle
  Jahresbeitrag; Regel des Eintrittsjahres und Beitrittsgebühr gehören zum Jahreslauf.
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
- Mitgliedsarten: `joining_fee`, `joining_fee_installments`, `first_year` (`full`, `cutoff`, `monthly`), `first_year_from` (`MM-TT`,
  z. B. `07-01`) und `first_year_percent` in `GET|POST /membership-types` und `PATCH /membership-types/{type}`.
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
