# Gruppen

*Personen → Gruppen*. Eine Person kann in beliebig vielen Gruppen sein.

**Untergruppen.** Eine Gruppe kann *Untergruppe von* einer anderen sein, beliebig tief. Das bedeutet genau eines: **Aussendungen** und
Adressetiketten einer Gruppe gehen auch an ihre Untergruppen. **Sonst** wird **nichts** weitergegeben – keine Rollen, keine
Stammdatenfelder, keine Formulare, keine Regeln ([was Gruppen entscheiden](#mehrere-gruppen-untergruppen-und-was-gruppen-entscheiden)).
Leer bedeutet: eine eigenständige Gruppe.

```
 Gruppen                       Mitglieder
 ▾ Team                             12      eine Aussendung an „Team“ erreicht
   ▾ Küche                           4      Team + Küche + Abwasch + Medizin
       Abwasch                       2
     Medizin                         3
   Vorstand                          5
```

Die Liste zeigt die Gruppen als diesen Baum, auf jeder Ebene alphabetisch. Der Pfeil klappt einen Ast auf und zu, *Alle zuklappen* und
*Alle aufklappen* alle zugleich. Sobald Sie suchen oder nach einer anderen Spalte sortieren, steht jede Gruppe für sich, mit den Gruppen
darüber (*Team › Küche › Abwasch*) – so wie in jedem Feld, in dem eine Gruppe gewählt wird. Der Export der Liste enthält alle Gruppen
und die Spalte *Untergruppe von*. Eine Gruppe kann nie Untergruppe von sich selbst oder einer ihrer Untergruppen sein. Wird eine Gruppe
gelöscht, bleiben ihre Untergruppen als eigenständige Gruppen.

| Art | Mitglieder |
|---|---|
| Von Hand | werden auf der Seite der Gruppe hinzugefügt und entfernt, durch Importe, öffentliche Formulare oder nach Zahlungen. Eine Gruppe von Hand kann ihren Mitgliedern auch **Rollen** geben (siehe [Rollen](roles.md#rollen-über-gruppen)); ihre Mitglieder ändern dann nur Administrator:innen |
| Nach Regeln | Personen, die zu den [Regeln](#regeln) passen: Alter, Mitgliedschaft (läuft heute: begonnen und nicht beendet, siehe [Mitgliedschaften](memberships.md)), Rolle (auch über eine Gruppe), Mitglied einer anderen Gruppe, Anzahl bisheriger Veranstaltungen, der [Newsletter](newsletter.md#personen-die-nur-den-newsletter-bekommen) (eingetragen, oder nur Newsletter), ein [Stammdatenfeld](person-fields.md). Mit einer Veranstaltung zählt das Alter bei dieser Veranstaltung, und nur Veranstaltungen ihrer Reihe werden gezählt |
| Teilnehmende einer Veranstaltung | nach Status und Rolle |

Gruppen nach Regeln und von Veranstaltungen folgen jeder Änderung ihrer Personen **sofort** (siehe
[Wann Regelgruppen neu berechnet werden](#wann-regelgruppen-neu-berechnet-werden)); zusätzlich werden sie jede Stunde, beim
Speichern, mit *Neu berechnen* und vor jeder Aussendung neu berechnet. Eine Gruppe ohne Regeln hat keine Mitglieder. Mitgliedschaften werden beendet und nicht gelöscht. So zeigt der Verlauf,
wer wann und warum in einer Gruppe war.

Die Liste zeigt, wie viele Personen in den letzten 30 Tagen dazugekommen und ausgeschieden sind.

### Regeln

*Personen müssen passen zu* legt fest, ob **alle** Regeln erfüllt sein müssen (UND) oder **mindestens eine** (ODER). *Nicht* kehrt
eine Regel um: Es passt, wer sie nicht erfüllt. Ein anderes Feld leert die Werte der Regel, vom alten bleibt nichts stehen.

**Blöcke** fassen mehrere Regeln zusammen, wie eine Klammer. *Block hinzufügen* legt einen an, mit eigenem *allen* oder *mindestens
einer* und eigenem *Nicht*. Ein Block kann weitere Blöcke enthalten, insgesamt höchstens drei Ebenen.

```
 Personen müssen passen zu: allen Regeln (UND)
   Alter                 von 18
   Block: mindestens einer Regel (ODER)
     Rolle               Team
     Mitglied der Gruppe Küche

 In Worten:  Alter ab 18 UND (Rolle Team ODER Gruppe Küche)
 Zurzeit passen 23 Personen.
```

Unter den Regeln stehen dieselben Regeln **in Worten** und wie viele Personen zurzeit passen, **bevor Sie speichern**. Ein Block
ohne Regeln sagt nichts aus und wird nicht gespeichert.

### Regeln auf Stammdatenfelder

Eine Regel *Stammdatenfeld* prüft ein [Stammdatenfeld](person-fields.md) der Person:

| Bedingung | Passt, wenn | Beispiel |
|---|---|---|
| hat einen Wert | das Feld ausgefüllt ist | *Mitgliedsnummer* hat einen Wert = alle mit Nummer |
| ist | der Wert der angegebene ist (Groß- und Kleinschreibung zählen nicht). Bei einer Auswahl wählen Sie die Möglichkeit aus einer Liste; hat die Person mehrere gewählt, genügt eine davon | *Dienstgrad* ist *Korporal* |
| enthält | der Text den angegebenen Teil enthält | *Parzelle* enthält *B-* |
| von … bis | Zahlen und Datumswerte innerhalb der Grenzen; eine Seite darf leer bleiben; Datumswerte auch relativ: `today`, `today+30`, `today-7` | *Erste-Hilfe-Kurs bis* von `today` bis `today+60` |

Wer das Feld nicht sehen darf (z. B. Gesundheitsdaten), sieht nur, dass es so eine Regel gibt, und kann die Regeln der Gruppe nicht
ändern. Auch im Audit-Protokoll steht der Wert nicht.

**Beispiel:** Die Gruppe „Erste-Hilfe-Kurs läuft ab“ mit der Regel *Erste-Hilfe-Kurs bis* von `today` bis `today+60`
enthält immer, wer in den nächsten zwei Monaten erneuern muss – stündlich neu berechnet, eine Aussendung an die Gruppe geht
also an die Richtigen. Eine Regel auf eine Auswahl merkt sich die Möglichkeit, nicht ihre Bezeichnung: Wird *Korporal* umbenannt, stimmt die
Gruppe weiter. Wurde die Möglichkeit gelöscht, passt die Regel auf niemanden, auch mit *Nicht*, und der Satz in Worten sagt es. Mit *Nicht* und
*Mitgliedsnummer hat einen Wert* findet sie Mitglieder ohne Nummer. Wählbar sind nur
Felder, die der Benutzer sehen darf (sonst verriete eine Gruppe, wer welchen Wert hat). Ein gelöschtes oder ausgeschaltetes Feld
passt auf niemanden, auch mit *Nicht* und in einem Block mit *Nicht*: Sonst kämen beim Ausschalten eines Feldes alle in die Gruppe. Dieselben Regeln sind die Bedingungen eigener Automationen. REST und MCP: siehe [API](api.md#gruppen).

## Wann Regelgruppen neu berechnet werden

Eine Gruppe nach Regeln (und eine Gruppe einer Veranstaltung) wird für eine Person **sofort** neu berechnet, wenn sich
etwas ändert, das eine Regel liest – auf jedem Weg: Personenseite, Liste oder Massenaktion, Portal, öffentliches Formular, ein
Formular, das in ein Stammdatenfeld schreibt, REST und MCP, Import, Zahlungen und Automationen.

| Änderung | Beispiele |
|---|---|
| Daten der Person | Geburtsdatum (Regel *Alter*), die Person wird anonymisiert (verlässt jede Gruppe) |
| Werte von [Stammdatenfeldern](person-fields.md) | geändert auf der Personenseite, im Portal, über ein Formular, REST/MCP oder den Import |
| Mitgliedschaften | angelegt, geändert, beendet oder gelöscht (Regel *Mitgliedschaft*) |
| Anmeldungen | angemeldet, Status geändert, storniert (Gruppen von Veranstaltungen, Regel *Bisherige Veranstaltungen*) |
| Newsletter | eingetragen oder abgemeldet |
| Rollen | eine Rolle der Person; eine Rolle, die eine von Hand gepflegte Gruppe bekommt oder verliert (alle ihre Mitglieder) |
| Gruppen | eine Gruppe betreten oder verlassen – von Hand, Massenaktion, Import, öffentliches Formular, Zahlung, Warteliste oder Automation; eine Gruppe löschen (Regel *Mitglied der Gruppe*) |
| Duplikate zusammenführen | die behaltene Person mit allem, was sie übernommen hat |

**So funktioniert es.** Jede solche Änderung *merkt* die Person nur vor. Am Ende – nach der Aktion auf der Seite (die Seite zeigt
also schon die neuen Gruppen), nach der Antwort von REST und MCP, am Ende eines Befehls oder eines Aufrufs des Cronjobs – werden
die Regelgruppen nur für die vorgemerkten Personen neu berechnet, und erst nachdem die Datenbank die Änderung gespeichert hat:
Eine Änderung, die fehlschlägt und zurückgerollt wird, verschiebt niemanden.

```
 Änderung ──► Person vormerken ──► … weitere Änderungen in derselben Anfrage …
                                                       │
                  Ende der Aktion / Anfrage            ▼   (nach dem Speichern)
         ┌──────────────────────────────────────────────────────────────────────┐
         │ je 200 Personen: jede Regelgruppe, in ihrer Reihenfolge              │
         │   Beitritte und Austritte starten die Automationen der Gruppe sofort │
         └──────────────────────────────────────────────────────────────────────┘
                                                       │ eine Automation hat wieder Personen geändert
                                                       ▼
                                     noch einmal für diese (höchstens 3 Runden)
```

**Automationen, die sich gegenseitig auslösen** – z. B. *tritt R bei → in M* und *verlässt R → aus M* mit R = „nicht in Gruppe M“ –
würden eine Person endlos hin und her schieben. Nach 3 Runden hört die Neuberechnung auf und überlässt den Rest dem **normalen
stündlichen Lauf** des Cronjobs (der wieder nach 3 Runden aufhört), nicht seinem nächsten Aufruf: Ein solcher Fehler in den
Einstellungen startet die Automationen und ihre Mails höchstens einmal pro Stunde, nicht alle 5 Minuten.

```
 Runde 1: tritt R bei ─► in M     Runde 2: verlässt R ─► aus M     Runde 3: tritt R bei ─► in M
 Runde 4: Schluss – der stündliche Lauf macht weiter (um 11:00, 12:00 …; ein Cron-Aufruf um 10:05 tut dafür nichts)
```

**Gruppen, die von anderen abhängen** („Mitglied der Gruppe“ einer Regelgruppe), kommen nach den Gruppen, die sie nennen – egal in
welcher Reihenfolge sie angelegt wurden; eine Änderung reicht für die ganze Kette:

```
 Erwachsene (Alter ≥ 18) ─┐
                          ├──► Erwachsenen-Team (Erwachsene + Team) ──► Erwachsenen-Team mit Auto (+ Feld „Auto“ hat einen Wert)
 Team (von Hand) ─────────┘

 Kims Geburtsdatum wird von 2015 auf 1990 korrigiert:
   Erwachsene ✓ beigetreten ─► Erwachsenen-Team ✓ beigetreten ─► Erwachsenen-Team mit Auto ✓ beigetreten
   (einmal speichern, eine Neuberechnung)
```

Gruppen, die einander nennen (A braucht B, B braucht A), werden je einmal neu berechnet, in der Reihenfolge ihrer Nummern, nie im
Kreis; die nächste Änderung oder der stündliche Lauf holt den Rest nach. Eine Regel auf ein [Stammdatenfeld](person-fields.md), das
nur für einige Gruppen gilt, hängt ebenso von diesen Gruppen ab – nur die Werte ihrer Mitglieder zählen –, und kommt deshalb auch
nach ihnen.

**Viele Änderungen auf einmal** – ein Import, ein Rechnungslauf, übernommene Teilnehmende, eine Massenaktion – werden **einmal am Ende**
der Anfrage für alle geänderten Personen neu berechnet, nicht Zeile für Zeile. Der Import arbeitet in Blöcken von etwa 20 Sekunden;
jeder Block berechnet am Ende die Personen neu, die er importiert hat. Automationen der Gruppen („tritt der Gruppe bei“, „verlässt die
Gruppe“) laufen wie bei jeder anderen Änderung – auch nach einem Import, der selbst ohne Automationen läuft.

**Zeitgrenze.** Eine Anfrage darf beim Webhoster 30 Sekunden dauern. Die Neuberechnung an ihrem Ende dauert **höchstens 5 Sekunden**;
wer übrig bleibt, geht an den Cronjob: Seine stündliche Neuberechnung aller Gruppen läuft dann beim **nächsten Aufruf** (meist
innerhalb weniger Minuten), nicht erst in der nächsten Stunde. In einem Aufruf des Cronjobs geht die Neuberechnung nie über dessen
Zeitbudget hinaus. Gemessen mit 128 MB und 30 s (Webhoster-Tests, SQLite, 4.000 Personen,
drei Regelgruppen):

| Fall | Zeit | Spitze Speicher | In der Anfrage neu berechnet |
|---|---:|---:|---|
| Massenaktion, 200 Personen geändert | 0,2 s | 21 MB | alle 200 |
| 4.000 Personen geändert, niemand tritt bei oder aus | 5,0 s | 21 MB | alle 4.000 |
| 4.000 Personen geändert, alle 1.107 Mitgliedschaften neu | 5,1 s | 21 MB | 2.000 – die anderen 2.000 beim nächsten Aufruf des Cronjobs (6,9 s) |
| Import von 2.000 Personen (6 Anfragen, drei Regelgruppen) | 23 s je Anfrage: 20 s Import + etwa 3 s Gruppen | 46 MB | alle, nichts bleibt für den Cronjob |
| stündlicher Lauf aller Gruppen, 4.000 Personen | 4,8 s (8,6 s beim ersten Mal) | 24 MB | – |

Grob 1–2,5 ms je Person und drei Regelgruppen; mehr Gruppen dauern entsprechend länger.

**Was der stündliche Lauf weiterhin macht.** Manches ändert sich, ohne dass jemand etwas ändert: ein Geburtstag (Regel *Alter*), eine
Mitgliedschaft oder Rolle, die an einem Datum beginnt oder endet, eine Datumsregel wie `today+30`, eine Veranstaltung, die endet
(Regel *Bisherige Veranstaltungen*). Geänderte Regeln einer Gruppe, ausgeschaltete oder gelöschte Stammdatenfelder und
geänderte Termine von Veranstaltungen warten ebenfalls auf ihn (eine Gruppe wird beim Speichern neu berechnet). Und er ist das
Sicherheitsnetz für alles andere – jede Stunde werden alle Regelgruppen für alle neu berechnet, wie bisher.

## Mehrere Gruppen, Untergruppen und was Gruppen entscheiden

Eine Person kann **gleichzeitig in beliebig vielen Gruppen** sein, und jede Mitgliedschaft zählt für sich: Alex kann zugleich in
*Team*, *Team Ferienlager*, *Vorstand* und der Regelgruppe *Erwachsene* sein. Alles, was eine Gruppe entscheidet, entscheidet sie
für jedes ihrer Mitglieder, egal in welchen Gruppen es sonst noch ist:

| Eine Gruppe entscheidet … | für eine Person in mehreren Gruppen | für Mitglieder einer Untergruppe |
|---|---|---|
| **Rollen** (von Hand gepflegte Gruppen, siehe [Rollen](roles.md#mehrere-gruppen-und-untergruppen)) | die Rollen **aller** ihrer Gruppen zusammen | **nichts** – eine Untergruppe gibt die Rollen der übergeordneten Gruppe nicht weiter |
| **Stammdatenfelder** für die Gruppe ([Stammdatenfelder](person-fields.md#15-nur-für-manche-personen-felder-für-gruppen)) | das Feld wird gezeigt, wenn die Person in **mindestens einer** Gruppe des Felds ist | nicht gezeigt, außer die Untergruppe ist mit ausgewählt |
| **Personenformulare** für die Gruppe ([Formulare](forms.md#nur-für-mitglieder-bestimmter-gruppen)) | das Formular gilt, wenn die Person in mindestens einer seiner Gruppen ist | gilt nicht, außer die Untergruppe ist mit ausgewählt |
| die Regel *Mitglied der Gruppe* einer anderen Gruppe oder einer Automation | passt, wenn die Person in dieser Gruppe ist | passt nicht |
| **Aussendungen** an die Gruppe | eine Mail je Person, auch wenn sie in mehreren der Gruppen ist | **eingeschlossen** – eine Aussendung an eine Gruppe geht auch an ihre Untergruppen |

**Beispiel:** Die Gruppe *Team* (von Hand gepflegt) gibt die Rolle *Team*; ihre Untergruppe *Team Ferienlager* (von Hand
gepflegt) gibt die Rolle *Leitung – nur für „Ferienlager 2027“*:

```
 Team                         ── Rolle Team
 └─ Team Ferienlager          ── Rolle Leitung (Ferienlager 2027)

            Mitglied von                     Rollen                                     Aussendung an „Team“ erreicht
 Alex       Team, Team Ferienlager           Team + Leitung (Ferienlager)          ja
 Bo         Team Ferienlager                 Leitung (Ferienlager) – NICHT Rolle Team ja (Untergruppe)
 Cleo       Team                             Team                                       ja
```

Bo ist nur in der Untergruppe und bekommt deshalb nur ihre Rolle. Soll Bo auch die Rolle *Team* haben, nehmen Sie Bo zusätzlich in die
Gruppe *Team* auf (oder geben Sie auch *Team Ferienlager* die Rolle *Team*). Das ist Absicht: Wer welche Rechte bekommt, steht immer bei der
Gruppe, die sie gibt, und eine Gruppe unter eine andere zu verschieben, verteilt nie von selbst Rechte.

## Gruppe löschen

*Löschen* auf der Seite einer Gruppe (oder mehrere auf einmal in der Liste). Ihre Mitglieder verlassen sie; Gruppen mit der Regel
*Mitglied der Gruppe* folgen sofort, und eine Gruppe mit Rollen nimmt ihren Mitgliedern diese Rollen (eine solche Gruppe löschen nur
Administrator:innen).

Auch eine Gruppe, für die [Stammdatenfelder](person-fields.md#15-nur-für-manche-personen-felder-für-gruppen) oder
[Personenformulare](forms.md#nur-für-mitglieder-bestimmter-gruppen) „nur gelten“, **lässt sich löschen**: Sie **fällt aus
deren Einstellung weg**. Der Dialog nennt, welche Felder und Formulare, mit einem Link auf diese Seite. Ein Feld oder Formular, dessen
**letzte** Gruppe sie war, **gilt dann für alle** – prüfen Sie es vorher, wenn es weiter nur für manche gelten soll:

```
 Gruppe „Team“ löschen?

 Die Gruppe „Team“ wird von diesen Stammdatenfeldern und Formularen verwendet („nur für Mitglieder ausgewählter Gruppen“).
 Sie fällt aus deren Einstellung weg:
 - Stammdatenfeld „Hoodie-Größe“ – ihre letzte Gruppe: gilt dann für alle
 - Stammdatenfeld „Messerkurs“
 - Formular „Infoblatt der Veranstaltung“ – ihre letzte Gruppe: gilt dann für alle
```

| Vorher | Nach dem Löschen von „Team“ |
|---|---|
| *Hoodie-Größe* nur für Team | *Hoodie-Größe* für **alle** |
| *Messerkurs* nur für Team, Küche | *Messerkurs* nur für Küche |
| Formular *Infoblatt der Veranstaltung* nur für Team | *Infoblatt der Veranstaltung* für **alle** |

Die gespeicherten Werte bleiben; ein Feld für alle zeigt sie nun bei allen, und Regelgruppen auf das Feld berücksichtigen sie
sofort. Jede Änderung steht im Änderungsprotokoll (das Feld, das
Formular und die Gruppe). Über REST und MCP kommt dieselbe Liste als Antwort `409`, bis das Löschen bestätigt wird (siehe
[API](api.md#gruppen)).

## Wartelisten von Gruppen

Gruppen von Hand können eine **Warteliste** und eine Zahl an Plätzen haben, z. B. für künftige Nachwuchs-Betreuung. Das Team setzt
die Personen auf die Liste; die Reihung ist die der Veranstaltungen: zuerst Vorrang, dann das Datum ([Warteliste](events.md#warteliste)). Die
Automatisierung *Freie Plätze in Gruppen anbieten* (standardmäßig aus) oder das Team bietet einen Platz bis zu einer Frist an;
Erziehungsberechtigte nehmen im Portal an oder lehnen ab. Eine Person kann auf mehreren Wartelisten stehen.

## Personen in Formularen auswählen

Wo ein Formular nach einer Person fragt (zahlende Person einer Rechnung, Auslage, Teilnahme, Mitglied einer
Gruppe, erziehungsberechtigte Person, Organisation einer Veranstaltung, einzelne Empfänger:innen einer Aussendung …), öffnet
sich dasselbe Feld **Personenauswahl**:

- **Ohne Eingabe** erscheint die Liste sofort: die **Gruppen von Hand** als Überschriften, darunter ihre Personen
  alphabetisch, am Ende **Ohne Gruppe**. Eine Person in zwei Gruppen steht in beiden; gewählt ist sie überall angehakt. Große
  Gruppen zeigen zuerst 20 Personen, dann *weitere N anzeigen …*.
- **Beim Tippen** kommt eine flache Trefferliste: jede Person einmal, dahinter grau ihre Gruppen („Vorstand,
  Betreuer:innen“), die Fundstelle im Namen unterstrichen. Mehrere Wörter grenzen ein („ann mai“ findet Anna Maier); auch die
  E-Mail-Adresse wird durchsucht.
- **Bei Mehrfachauswahl** (z. B. einzelne Empfänger:innen einer Aussendung): Ein Klick auf eine Gruppen-Überschrift übernimmt
  alle ihre Personen, jede danach einzeln entfernbar. Ganz oben stehen die **Veranstaltungen** (laufende, kommende und die der
  letzten 12 Monate; ältere über die Suche) mit der Zahl der Teilnehmenden: Ein Klick übernimmt alle Teilnehmenden, der Pfeil
  zeigt sie nach **Status** (angemeldet, Warteliste …) und nach den **Gruppen der Veranstaltung** (Zimmer, Dienste,
  Kleingruppen). Das ist eine feste Liste zum Zeitpunkt des Klicks.
- Tastatur: Pfeil nach unten öffnet die Liste und bewegt sich darin, Enter wählt, Escape schließt. Screenreader sagen an, was
  hinzugefügt oder entfernt wurde.

Das Feld zeigt nur Personen, die Ihre Rolle sehen darf; Gruppen und Veranstaltungen ohne solche Personen erscheinen nicht,
und die Zahlen zählen nur diese Personen. [Technische Details →](../operations/person-picker.md)
