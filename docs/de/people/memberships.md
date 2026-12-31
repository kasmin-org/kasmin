# Mitgliedschaften

## Wofür ist das?

Eine Mitgliedschaft sagt: Diese Person ist von einem ersten bis zu einem letzten Tag Mitglied einer **Mitgliedsart**. Mit den
Standardinhalten gibt es drei Arten: *Ordentliches Mitglied*, *Außerordentliches Mitglied* und *Ehrenmitglied*. Aus den
Mitgliedschaften folgt, wer einen Mitgliedsbeitrag zahlt, wer in Gruppen nach der Regel *Mitgliedschaft* ist und was Personenseite
und Personenliste zeigen.

## Wann nehme ich es, wann etwas anderes?

- **Dauerhaft Mitglied sein** (läuft, bis sie jemand beendet): eine Mitgliedschaft.
- **Nur für ein Lager oder einen Abend Mitglied sein:** [Mitgliedschaft für die Dauer einer Veranstaltung](#mitgliedschaft-für-die-dauer-einer-veranstaltung).
- **Eine Funktion wie Vorstand oder Kassier:in:** das ist eine [Rolle](../administration/roles.md), keine Mitgliedschaft.
- **Zu einer Gruppe gehören** (Chor, Küchenteam): [Gruppen](groups.md). Den Unterschied erklärt [Begriffe](../getting-started/terms.md).
- Wer ausgetreten ist, braucht keine eigene Art: Die Mitgliedschaft hat einen letzten Tag.

## Beispiel

Der Musikverein Musterdorf hat die Art *Ordentliches Mitglied* mit 25,00 € Jahresbeitrag. Mira Gruber tritt am
01.09.2018 als *Außerordentliches Mitglied* ein und wird am 01.03.2023 *Ordentliches Mitglied*. Kasmin zeigt: *Ordentliches
Mitglied – läuft*, Eintrittsdatum 01.09.2018, kein Austrittsdatum. Der Beitrag für 2027 geht an Mira als *Ordentliches Mitglied*.

## So geht's

### Mitgliedsart anlegen oder ändern

1. *Personen → Mitgliedsarten*, **Mitgliedsart anlegen**.
2. Geben Sie den *Namen* ein. Haken Sie *Mitgliedsbeitrag* an, wenn die Mitglieder zahlen, und tragen Sie den Betrag ein.
3. Speichern. Weitere Einstellungen kommen mit **Weitere Funktionen hinzufügen** dazu (siehe [Mitgliedsarten und Beiträge](#mitgliedsarten-und-beiträge)).

Die drei Standardarten sind gewöhnliche Arten: Sie können sie umbenennen, löschen und eigene hinzufügen.

### Mitgliedschaft hinzufügen, ändern oder beenden

1. Öffnen Sie die Person (*Personen → Personen*) und dann den Abschnitt *Mitgliedschaften*. Er zeigt alle Mitgliedschaften,
   die neueste zuerst.
2. **Mitgliedschaft hinzufügen**: *Mitgliedsart*, *Erster Tag* (Vorgabe heute) und, wenn schon bekannt, *Endet (letzter Tag)* ankreuzen. Hat die
   Art eine Beitrittsgebühr, steht sie für diese Mitgliedschaft zur Wahl und lässt sich auf 0 setzen, etwa bei einem Wiedereintritt.
3. **Mitgliedschaft beenden**: Der *Letzte Tag* zählt noch ganz. Beenden löscht nichts, der Verlauf bleibt.
4. *Bearbeiten* korrigiert Art und Tage, *Löschen* entfernt eine irrtümlich erfasste Mitgliedschaft.

Eine neue Person bekommt ihre erste Mitgliedschaft schon im Formular *Person anlegen* (*Mitgliedsart* und *Eintrittsdatum*).

### Die Art wechseln

<a id="ein-wechsel-der-art"></a>
Fügen Sie eine Mitgliedschaft einer **anderen Art** hinzu, während eine läuft, wechselt die Person: Die laufende endet
**am Tag davor**, die neue beginnt an ihrem ersten Tag. Kasmin sagt es in einer Meldung.

```text
vorher   Ordentliches Mitglied   2020-01-01 ──────────────────────────────▶ (offen)
         hinzufügen: Ehrenmitglied, erster Tag 2027-04-01
nachher  Ordentliches Mitglied   2020-01-01 ──────────────── 2027-03-31
         Ehrenmitglied                                        2027-04-01 ─▶ (offen)
```

Ein Wechsel kostet keine Beitrittsgebühr: Die Person ist schon Mitglied. Nach einer Lücke von einem Tag oder mehr ist es ein
neuer Eintritt.

### Viele Mitgliedschaften beenden

1. *Personen → Personen*: Personen anhaken (zum Beispiel, wer bis zur Frist nicht gezahlt hat).
2. *Aktionen für N Personen → Mitgliedschaft beenden zum …*, einen Tag wählen, bestätigen.

Jede Mitgliedschaft, die an diesem Tag noch läuft, bekommt ihn als letzten Tag. Mitgliedschaften, die später beginnen, bleiben unverändert.

### Mitglieder finden

*Personen → Personen*, Filter **Mitgliedschaft**: nach Stand (*läuft*, *beendet*, *beginnt später*, *keine Mitgliedschaft*), nach
Art, an einem **Stichtag** (leer: heute) oder in einem Zeitraum (*Ganzes Jahr*). „Wer war 2015 Mitglied?“: Stand *läuft*,
*Ganzes Jahr* 2015. Der Filter **Mitglied seit mindestens … Jahren** findet Jubilare. Die Zahlen je Art zeigt
*Veranstaltungen → Statistik*, Block *Mitglieder*. Die Spalten *Mitgliedschaft*, *Eintrittsdatum* und *Austrittsdatum*
blenden Sie über den Spaltenknopf ein.

## Mitglied, Eintrittsdatum, Austrittsdatum

Kasmin führt dafür kein eigenes Feld, sondern rechnet bei jeder Anzeige aus den Mitgliedschaften:

| Was | Wie es berechnet wird |
|---|---|
| **Mitglied** | *läuft*, *beginnt am …*, *beendet am …* oder *nie Mitglied* |
| **Eintrittsdatum** | erster Tag der ersten dauerhaften Mitgliedschaft |
| **Austrittsdatum** | letzter Tag der letzten dauerhaften Mitgliedschaft, nur solange keine mehr offen ist |

Die Daten stehen auf der Personenseite, in Listen und als Platzhalter in Mails (`{{ recipient.member_since }}`,
`{{ recipient.member_until }}`). Mitgliedschaften nur für eine Veranstaltung zählen dafür nicht.

### Eine Mitgliedschaft zur selben Zeit

Eine Person hat an jedem Tag **höchstens eine Mitgliedschaft**, gleich welcher Art. Wer am 30. Juni austritt und am 1. September
wieder eintritt, hat zwei nacheinander. Alles, was an einem Tag zwei ergäbe, lehnt Kasmin mit einer Meldung ab (auch im Import).
Gibt es in älteren Daten doch gleichzeitige Mitgliedschaften, warnt *Administration → System → Systemstatus* und führt zur Person, wo
Sie eine am Tag vor der anderen beenden.

## Mitgliedsarten und Beiträge

Eine Art hat einen Namen und die Angabe, ob ihre Mitglieder zahlen. Mehr zeigt das Formular erst, wenn Sie es mit **Weitere Funktionen hinzufügen** wählen:

| Funktion | Wofür |
|---|---|
| *Beitragsintervall und Rechnungslauf* | Intervall, wann die Rechnungen entstehen, Freigabe, Zahlungsziel |
| *Beitrag im Eintrittsjahr* | voll, Anteil ab einem Tag, nach Monaten oder keiner |
| *Ende bei Nichtzahlung* | Kasmin schlägt vor, die Mitgliedschaft zu beenden |
| *Beitrittsgebühr* | einmal beim Eintritt, in Raten möglich |
| *Ertragskonto und Kostenstelle* | nur mit [Buchhaltung](../accounting/do-i-need-it.md); sonst *Mitgliedsbeiträge* |
| *Zustimmungstext für Veranstaltungen* | siehe [Die Zustimmung](#die-zustimmung) |

Die Rechnung geht an die zahlende Person (bei einem Kind an die erziehungsberechtigte, siehe [Wer zahlt](families.md#wer-zahlt)),
eine Rechnung je Art. Verrechnet werden nur **dauerhafte** Mitgliedschaften. Wer nicht zahlt, wird wie bei jeder Rechnung
erinnert ([Rechnungen](../money/invoices.md)) und bleibt Mitglied, bis jemand die Mitgliedschaft beendet – oder bis Kasmin es bei der Funktion *Ende bei Nichtzahlung* vorschlägt ([unten](#beenden-bei-nichtzahlung)).

### Das Beitragsintervall

Eine Art zahlt *monatlich*, *vierteljährlich*, *halbjährlich* oder *jährlich* (Voreinstellung). Der Beitrag gilt **je Zeitraum**,
jeder Zeitraum bekommt eine eigene Rechnung. Die Zeiträume folgen dem Kalender (Quartale Jänner–März, April–Juni …), egal wann
jemand eintrat. Geschuldet ist jeder Zeitraum, in dem die Mitgliedschaft an mindestens einem Tag läuft: Wer am 10. April
austritt und monatlich zahlt, schuldet den April ganz, den Mai nicht mehr.

### Wann die Rechnungen entstehen

Das Feld *Rechnungen erstellen* der Art:

| Einstellung | Wann | Für |
|---|---|---|
| *von Hand für ein gewähltes Jahr* | wenn Sie in *Administration → Automatisierungen* die Automatisierung *Mitgliedsbeiträge* für ein Jahr starten | nur jährlich |
| *automatisch am 1. des Zeitraums* | am ersten Tag, z. B. 1. April für das 2. Quartal | jedes Intervall |
| *automatisch einige Tage vorher* | 1–365 Tage vor dem ersten Tag | jedes Intervall |

Bei *automatisch* arbeitet die Automatisierung *Mitgliedsbeiträge je Zeitraum* (täglich). Sie rechnet nie rückwirkend für Jahre
vor dem laufenden. Mit dem Schalter *Rechnungen vor dem Versand freigeben* (Voreinstellung) warten die Rechnungen auf die
Freigebenden: Jede zahlende Person ist ein Eintrag, den Sie abwählen können, und ein abgewählter Eintrag wird nicht noch
einmal vorgeschlagen ([Automatisierungen](../administration/automations.md)). Ohne Haken gehen sie sofort hinaus.
Was ein Weg verrechnet hat, verrechnet der andere nicht noch einmal; Kasmin verrechnet nie einen Tag doppelt.

### Die Beitragsrechnungen für das Jahr verschicken

Beispiel: Der Sportverein Beispieltal verschickt im Jänner die Rechnungen für 2027 an alle 240 Mitglieder (Art mit *Rechnungen erstellen*: *von Hand für ein gewähltes Jahr*).

1. *Administration → Automatisierungen → Automatisierungen*: Öffnen Sie **Mitgliedsbeiträge**.
2. Tragen Sie bei *Jahr* das Jahr ein (leer = aktuelles Jahr) und speichern Sie.
3. Klicken Sie **Probelauf**, um zu sehen, wer eine Rechnung bekäme, oder gleich **Jetzt ausführen**.
4. Kasmin legt je zahlende Person eine Rechnung an. Wer *Rechnungen vor dem Versand freigeben* gewählt hat, wählt in *Läufe und Freigaben* ab, wer keine bekommen soll, und gibt frei ([Automatisierungen](../administration/automations.md#eine-anfrage-freigeben-oder-ablehnen)).

Wer schon eine Rechnung für das Jahr hat, bekommt keine zweite.

### Beitrag bezahlt bis

Bei Mitgliedern aus dem bisherigen System ist der Beitrag oft schon bezahlt, z. B. bis 2026. Tragen Sie das Jahr bei der
Mitgliedschaft unter **Beitrag bezahlt bis** ein (auf der Personenseite **Bearbeiten**, beim [Import](import.md#felder) die
Spalte `fee_paid_until`, über REST und MCP das Feld `fee_paid_until`). Die Beitragsläufe – von Hand für ein Jahr und von selbst je
Zeitraum – lassen dieses und jedes frühere Jahr für die Mitgliedschaft aus, auch Raten einer Beitrittsgebühr dieser Jahre. Ab dem
nächsten Jahr verrechnen sie wie immer.

Probelauf, Lauf und Freigabe zeigen unter **Ausgelassen**, wer deshalb keine Rechnung bekommt, z. B. „Mara Berger – Ordentliches
Mitglied · bezahlt bis 2027“. Ist ein Jahr im bisherigen System noch offen, übernehmen Sie die offene Rechnung mit dem Beitrag
dieses Jahres ([Rechnungen](../money/invoices.md#taking-over-open-invoices)): Auch dann verrechnet der Beitragslauf das Jahr nicht
noch einmal.

### Eintritt mitten im Zeitraum

Bei kürzeren Intervallen zählen die Monate ab dem Eintrittsmonat (er zählt ganz), oder, wenn Sie *voller erster Zeitraum* wählen,
der ganze Zeitraum. Beispiel vierteljährlich 30,00: Eintritt am 15. Mai gibt für das 2. Quartal 2 von 3 Monaten = 20,00
(voller erster Zeitraum: 30,00). Beim **jährlichen** Intervall entscheidet *Beitrag im Eintrittsjahr* (Jahresbeitrag 60,00):

| Regel | Beispiel |
|---|---|
| voller Beitrag | Eintritt am 20. November: 60,00 |
| ein Anteil ab einem Tag im Jahr (*50 % ab 01.07*) | 30. Juni: 60,00 · 1. Juli: 30,00 |
| nach Monaten | 15. März: 10 von 12 Monaten = 50,00 |
| kein Beitrag im Eintrittsjahr | Eintritt 15. März 2027: nichts für 2027, 60,00 für 2028 |

### Die Beitrittsgebühr

Eine Art kann eine Beitrittsgebühr haben, unabhängig vom Beitrag, in einer bis zu 20 gleichen Raten. Kasmin erstellt die
Rechnung sofort, wenn die Mitgliedschaft hinzugefügt wird (Automatisierung *Rechnung Beitrittsgebühr*). Jede weitere Rate
kommt mit der ersten Beitragsrechnung der folgenden Jahre. Importierte Mitgliedschaften und ein Wechsel der Art schulden keine.
Wer vor der letzten Rate austritt, bekommt die restlichen nicht automatisch: Wo die Statuten es vorsehen, verrechnen Sie sie
mit einer Einzelrechnung.

### Zahlungsziel und Buchhaltung

*Zahlungsziel Mitgliedsbeitrag* und *Zahlungsziel Beitrittsgebühr* gelten je Art; leer heißt die Einstellung der Rechnungen. Mit
Buchhaltung ist ein Beitrag Ertrag der Periode seines Zeitraums; was früher verrechnet wird, steht bis dahin als Anzahlung
([Buchhaltung für Fortgeschrittene](../accounting/advanced.md)).

### Beenden bei Nichtzahlung

Die Funktion *Ende bei Nichtzahlung* ist anfangs aus. Schalten Sie sie bei einer Mitgliedsart mit Beitrag ein (Voreinstellung 14 Tage), dann schlägt die Automatisierung *Mitgliedschaften bei Nichtzahlung
beenden* vor, eine Mitgliedschaft zu beenden, wenn eine Beitragsrechnung so viele Tage nach der **letzten Mahnung** noch offen ist
(gibt es keine Mahnungen, ab der Fälligkeit). Ohne die Funktion geschieht nichts.

- **Letzter Tag** ist der letzte Tag des letzten bezahlten Zeitraums (jährlich 31.12. des Vorjahres, monatlich das Ende des
  Vormonats). Wurde nie bezahlt, endet sie am Tag vor ihrem ersten Tag: Sie kam nie zustande und zählt nirgends.
- **Storniert** werden die offenen Beitragsrechnungen ab dem unbezahlten Zeitraum, mit Gutschrift. Das Mitglied bekommt eine Mail.
- **Nie ohne Freigabe:** Die Freigebenden sehen die Liste mit Person, Rechnung, Betrag und Folgen, wählen ab, wer bleiben
  soll, und geben frei. Eine abgewählte Mitgliedschaft wird nicht noch einmal vorgeschlagen, solange der Eintrag gleich lautet.
- **Nicht betroffen:** Rechnungen mit Zahlung (auch Teilzahlung), eine Beitragsrate einer Veranstaltung oder der Beitrittsgebühr, erlassene Beiträge, ungeklärte Bankzahlungen, die zur
  Rechnung passen könnten, und bereits beendete Mitgliedschaften. Eine bezahlte Beitrittsgebühr zählt als Zahlung: Die Liste warnt
  dann, und ein Mensch entscheidet.
- Kommt das Geld doch noch, setzen Sie den letzten Tag auf der Personenseite zurück und verrechnen den Beitrag neu.

## Mitgliedschaft für die Dauer einer Veranstaltung

Manche Vereine dürfen nur Mitglieder teilnehmen lassen, etwa bei einem Lager. Kasmin macht Teilnehmende, die am ersten Tag
noch kein Mitglied sind, **für genau die Tage der Veranstaltung** zu Mitgliedern und bewahrt ihre Zustimmung auf.

**Beispiel:** Das Ferienlager Waldwiese (31. Juli bis 7. August 2027) kostet 340,00 €, davon 5,00 € Beitrag einer
außerordentlichen Mitgliedschaft für die Dauer. Robin Moser (kein Mitglied) wird angemeldet, die Mutter stimmt zu: Robin ist vom 31. Juli bis 7. August
außerordentliches Mitglied. Die Anzahlungsrechnung enthält 100,00 € und 5,00 € Beitrag, der Rest beträgt 235,00 €. Ann Wagner, ordentliches Mitglied, zahlt
100,00 € und 240,00 € und bekommt keine zweite Mitgliedschaft.

### So richten Sie es ein

1. *Veranstaltungen*, die Veranstaltung öffnen, **Weitere Funktionen hinzufügen → Mitgliedschaft für die Dauer der Veranstaltung**.
2. Wählen Sie je Rolle die *Mitgliedsart* (eine gewöhnliche, z. B. *Außerordentliches Mitglied*) und den *Beitrag für die Dauer*.
3. Wählen Sie, ob der Beitrag *im Preis enthalten* ist (Rest = Preis − Beitrag) oder *zusätzlich zum Preis* verrechnet wird.

### Wann sie entsteht und wieder geht

| Was passiert | Die Mitgliedschaft |
|---|---|
| *Angemeldet* oder *Bestätigt* | entsteht, vom ersten bis zum letzten Tag |
| *Warteliste* oder *Platz angeboten* | noch keine |
| *Storniert* oder *Abgesagt* vor dem ersten Tag | wird gelöscht |
| *Storniert* oder *Abgesagt* am oder nach dem ersten Tag | endet am Tag der Absage |
| Veranstaltung verschoben | wandert mit |
| Person ist am ersten Tag schon dauerhaft Mitglied | entsteht nicht |
| Dauerhafte Mitgliedschaft beginnt während der Veranstaltung | endet am Tag davor |

Die Personenseite nennt die Veranstaltung und führt zu ihr; geändert wird die Mitgliedschaft dort, über die Anmeldung. Sie ist
keine dauerhafte Mitgliedschaft: kein Jahresbeitrag, keine Beitrittsgebühr, kein Eintrittsdatum, kein Mitgliedsrabatt, nicht in Gruppen nach der
Regel *Mitgliedschaft*. In Listen unterscheidet der Filter *Mitgliedschaften für die Dauer einer Veranstaltung* (zählen mit, ohne sie, nur sie).

### Der Beitrag auf der Rechnung

Der Beitrag ist eine **eigene Zeile auf der Rechnung der ersten Rate**, gebucht auf das Ertragskonto der Art. Mitglieder und Plätze um
0 bekommen keine Zeile. *Im Preis enthalten* ist nie mehr als der Preis. Bei einer Stornierung vor dem ersten Tag verschwindet die Zeile mit der Mitgliedschaft.

### Die Zustimmung

Wer am ersten Tag kein Mitglied ist, muss der Mitgliedschaft zustimmen: ein Pflichtkästchen im Portal (bei einem Kind stimmt die
erziehungsberechtigte Person zu) und in öffentlichen Formularen. Der Text kommt von der Art (*Zustimmungstext für Veranstaltungen*; leer:
Standardtext). Kasmin hält fest, wann, von wem und mit welchem Text zugestimmt wurde. Meldet das Team jemanden an,
bestätigen Sie mit *Zustimmung eintragen* im Menü der Anmeldung, dass die Person zugestimmt hat (etwa auf Papier). Die
Liste *Mitglieder für die Dauer der Veranstaltung* im Reiter *Listen* zeigt alle; *Zustimmung fehlt* heißt, dass sie noch aussteht.

## Typische Fehler

- **„Die Person hat in diesem Zeitraum schon eine Mitgliedschaft.“** Eine Person hat an jedem Tag eine. Beenden Sie die
  andere am Tag davor, oder wählen Sie andere Tage.
- **Es kommen keine Rechnungen.** Die Art steht auf *von Hand für ein gewähltes Jahr*: Starten Sie die Automatisierung, oder stellen Sie auf *automatisch* um.
  Bei Freigabe warten die Rechnungen auf die Freigebenden.
- **Das Intervall einer Art lässt sich nicht ändern.** Eine Veranstaltung nutzt den Beitrag als Rate und verlangt ein jährliches Intervall.
- **Ein Ehrenmitglied bekommt eine Rechnung.** Die Art hat *Mitgliedsbeitrag* angehakt, oder die Beitrittsgebühr ist nicht auf 0 gesetzt.

## Verwandte Themen

- [Personen](people.md)
- [Stammdatenfelder](person-fields.md) (Mitgliedsnummer)
- [Automatisierungen](../administration/automations.md)
- [Rechnungen](../money/invoices.md)
- [Veranstaltung anlegen](../events/events.md)
