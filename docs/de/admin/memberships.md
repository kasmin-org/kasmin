# Mitgliedschaften

*Personen → Person → Mitgliedschaften* und *Personen → Mitgliedsarten*. Eine Mitgliedschaft sagt, dass eine Person von einem
ersten bis zu einem letzten Tag Mitglied einer **Mitgliedsart** ist (z. B. *Mitglied*, *Förderndes Mitglied*, *Vorstand*).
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

Zwei Mitgliedschaften **derselben Art** überschneiden sich nie. Wer am 30. Juni austritt und am 1. September wieder eintritt, hat
zwei Mitgliedschaften dieser Art: 2020-01-01 bis 2027-06-30 und ab 2027-09-01. Mitgliedschaften **verschiedener** Arten dürfen
gleichzeitig laufen (*Mitglied* und *Vorstand*). Eine Überschneidung wird in der Verwaltung mit einer Meldung und in der API mit
422 (Feld `type`) abgelehnt.

## Auf der Personenseite

Der Reiter *Mitgliedschaften* zeigt jede Mitgliedschaft mit Art, erstem Tag, letztem Tag und Stand (läuft, beginnt später,
beendet). Wer Personen sehen darf (Ansehen), sieht ihn; wer Personen ändern darf (Bearbeiten), kann

| Aktion | Was passiert |
|---|---|
| *Mitgliedschaft hinzufügen* | Art, erster Tag (vorbelegt heute), optional letzter Tag und – bei Arten mit Beitrittsgebühr – die Beitrittsgebühr dieser Mitgliedschaft (siehe unten) |
| *Mitgliedschaft beenden* | der letzte Tag, vorbelegt heute; sichtbar, solange eine Mitgliedschaft keinen oder einen künftigen letzten Tag hat |
| *Bearbeiten* | korrigiert den ersten oder letzten Tag (ein leerer letzter Tag lässt eine beendete Mitgliedschaft wieder laufen – wenn keine weitere dieser Art folgt) |
| *Löschen* | für eine irrtümlich eingetragene Mitgliedschaft; sie verschwindet aus dem Verlauf. Zum Beenden einen letzten Tag eintragen |

Jede Änderung steht im Protokoll (*Membership.created*, *.updated*, *.deleted*).

Eine **Mitgliedsnummer** ist ein Stammdatenfeld der Art *automatische Nummer*; bei *Nummer vergeben bei: erster
Jahres-Mitgliedschaft* (Voreinstellung) bekommt eine Person die nächste Nummer, sobald ihre erste Mitgliedschaft einer Art, die
nach Jahren gilt, eingetragen wird – auf der Personenseite, über die API,
MCP oder einen Import gleichermaßen (siehe [Stammdatenfelder](person-fields.md), Abschnitt *Automatische Nummern*).

## In der Personenliste

*Personen → Personen* zeigt drei Spalten, die sich ausblenden lassen: **Mitgliedschaft** (die Art; *(beendet)* oder *(beginnt
später)*, wenn sie nicht läuft), **Mitglied seit** und **Mitglied bis**. Eine Zeile zeigt eine Mitgliedschaft: die laufende (von
mehreren die zuerst begonnene), sonst die als Nächstes beginnende, sonst die zuletzt beendete.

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
Mitgliedschaft im nächsten Monat beginnt, schon in der Gruppe war). Gruppen nach Regeln werden stündlich, beim Speichern und vor
jeder Aussendung neu berechnet – eine Mitgliedschaft ab 1. Jänner bringt die Person am 1. Jänner in die Gruppe.

## Mitgliedsarten und Beiträge

*Personen → Mitgliedsarten*: der Name (eindeutig), ob Mitglieder dieser Art einen Beitrag zahlen, der **Jahresbeitrag**, worauf er
gebucht wird (Ertragskonto und Kostenstelle, siehe [Buchhaltung](accounting.md)), der **Beitrag im Eintrittsjahr** und die
**Beitrittsgebühr**. Die Automation *Mitgliedsbeiträge* (*Veranstaltungen → Automationen*, von Hand mit Bestätigung gestartet)
erstellt für ein Jahr je zahlender Person (für ein Kind seine zahlende erziehungsberechtigte Person, siehe [Familien](families.md),
sonst das Mitglied) eine Rechnung mit allem, was fällig und noch nicht verrechnet ist – zwei Kinder mit derselben zahlenden
erziehungsberechtigten Person stehen auf einer Rechnung. Sie lässt sich im Lauf des Jahres beliebig oft wieder starten: Sie
verrechnet nur, was noch fehlt (z. B. wer seit dem letzten Lauf eingetreten ist).

Eine Art **gilt für** *ein Kalenderjahr* (alles in diesem Abschnitt) oder *die Dauer einer Veranstaltung* (seit 0.38): Mitglieder
einer solchen Art entstehen nur durch Anmeldungen, für die Tage einer Veranstaltung, nie im Jahreslauf und ohne Beitrittsgebühr –
siehe [Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md). *Gilt für* lässt sich nicht mehr ändern, sobald die
Art Mitgliedschaften hat. Der Filter *Mitgliedschaft* der Personenliste kann sie ausblenden (*Art der Mitgliedschaft*).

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
  einem Wiedereintritt oder einem Ehrenmitglied.
- **Mitgliedschaften von vor Version 0.34 und importierte Mitgliedschaften schulden keine Beitrittsgebühr** – sie sind früher
  eingetreten. Eine Art ohne Beitrag (*Zahlt Beitrag* aus) verrechnet auch keine Beitrittsgebühr.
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
- Kasmin beendet Mitgliedschaften nicht von selbst (z. B. nach einem nicht bezahlten Beitrag); dafür gibt es *Mitgliedschaft beenden
  zum …*.

## REST-API und MCP

Scopes `people:read` / `people:write`:

- `GET /people/{id}/memberships` – alle Mitgliedschaften einer Person mit `status` (`running`, `future`, `ended`), `joining_fee`
  und `joining_fee_installments`.
- `POST /people/{id}/memberships` (`type` = ID oder Name, `starts_on` vorbelegt heute, `ends_on`, optional `joining_fee` und
  `joining_fee_installments`; vorbelegt die der Art, `0` erlässt sie). Eine Überschneidung mit einer Mitgliedschaft derselben Art
  antwortet 422.
- `PATCH /people/{id}/memberships/{nummer}` (`ends_on` = der letzte Tag, `null` lässt sie wieder laufen; `starts_on` korrigiert den
  ersten Tag), `DELETE /people/{id}/memberships/{nummer}` (eine irrtümlich eingetragene Mitgliedschaft).
- `POST /memberships/end` (`people` = Liste von Personen-IDs, `ends_on`, optional `type`): *Mitgliedschaft beenden zum …*; die
  Antwort zählt `ended`, `later` und `people`.
- Mitgliedsarten: `joining_fee`, `joining_fee_installments`, `first_year` (`full`, `cutoff`, `monthly`), `first_year_from` (`MM-TT`,
  z. B. `07-01`) und `first_year_percent` in `GET|POST /membership-types` und `PATCH /membership-types/{type}`.
- MCP: `list_memberships`, `add_membership`, `update_membership`, `delete_membership`, `end_memberships`,
  `list_membership_types`, `create_membership_type`, `update_membership_type`.

Beispiel: `POST /memberships/end` mit `{"people": ["01J…", "01K…"], "ends_on": "2027-12-31", "type": "Mitglied"}`.
