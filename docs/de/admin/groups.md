# Gruppen

*Personen → Gruppen*. Eine Person kann in beliebig vielen Gruppen sein; eine Gruppe kann zu einer anderen gehören, und Aussendungen
an eine Gruppe gehen auch an ihre Untergruppen.

| Art | Mitglieder |
|---|---|
| Von Hand | werden auf der Seite der Gruppe hinzugefügt und entfernt, durch Importe, öffentliche Formulare oder nach Zahlungen. Eine Gruppe von Hand kann ihren Mitgliedern auch **Rollen** geben (siehe [Rollen](roles.md#rollen-über-gruppen)); ihre Mitglieder ändern dann nur Administrator:innen |
| Nach Regeln | Personen, die zu allen Regeln passen (oder zu mindestens einer): Alter, Mitgliedschaft (läuft heute: begonnen und nicht beendet, siehe [Mitgliedschaften](memberships.md)), Rolle (auch über eine Gruppe), Mitglied einer anderen Gruppe, Anzahl bisheriger Veranstaltungen, ein [Stammdatenfeld](person-fields.md); jede Regel lässt sich mit *Nicht* umkehren. Mit einer Veranstaltung zählt das Alter bei dieser Veranstaltung, und nur Veranstaltungen ihrer Reihe werden gezählt |
| Teilnehmende einer Veranstaltung | nach Status und Rolle |

Gruppen nach Regeln und von Veranstaltungen werden neu berechnet: jede Stunde, beim Speichern, mit *Neu berechnen* und vor jeder
Aussendung. Eine Gruppe ohne Regeln hat keine Mitglieder. Mitgliedschaften werden beendet und nicht gelöscht. So zeigt der Verlauf,
wer wann und warum in einer Gruppe war.

Die Liste zeigt, wie viele Personen in den letzten 30 Tagen dazugekommen und ausgeschieden sind.

### Regeln auf Stammdatenfelder

Eine Regel *Stammdatenfeld* prüft ein [Stammdatenfeld](person-fields.md) der Person:

| Bedingung | Passt, wenn | Beispiel |
|---|---|---|
| hat einen Wert | das Feld ausgefüllt ist | *Mitgliedsnummer* hat einen Wert = alle mit Nummer |
| ist | der Wert der angegebene ist (Groß- und Kleinschreibung zählen nicht; mehrere Auswahlen: eine davon) | *Dienstgrad* ist *Korporal* |
| enthält | der Text den angegebenen Teil enthält | *Parzelle* enthält *B-* |
| von … bis | Zahlen und Datumswerte innerhalb der Grenzen; eine Seite darf leer bleiben; Datumswerte auch relativ: `today`, `today+30`, `today-7` | *Erste-Hilfe-Kurs bis* von `today` bis `today+60` |

**Beispiel:** Die Gruppe „Erste-Hilfe-Kurs läuft ab“ mit der Regel *Erste-Hilfe-Kurs bis* von `today` bis `today+60`
enthält immer, wer in den nächsten zwei Monaten erneuern muss – stündlich neu berechnet, eine Aussendung an die Gruppe geht
also an die Richtigen. Mit *Nicht* und *Mitgliedsnummer hat einen Wert* findet sie Mitglieder ohne Nummer. Wählbar sind nur
Felder, die der Benutzer sehen darf (sonst verriete eine Gruppe, wer welchen Wert hat); ein ausgeschaltetes Feld passt auf
niemanden. Dieselben Regeln sind die Bedingungen eigener Automationen. REST und MCP: siehe [API](api.md#gruppen).

## Mehrere Gruppen, Untergruppen und was Gruppen entscheiden

Eine Person kann **gleichzeitig in beliebig vielen Gruppen** sein, und jede Mitgliedschaft zählt für sich: Alex kann zugleich in
*Team*, *Team Sommerlager*, *Vorstand* und der Regelgruppe *Erwachsene* sein. Alles, was eine Gruppe entscheidet, entscheidet sie
für jedes ihrer Mitglieder, egal in welchen Gruppen es sonst noch ist:

| Eine Gruppe entscheidet … | für eine Person in mehreren Gruppen | für Mitglieder einer Untergruppe |
|---|---|---|
| **Rollen** (von Hand gepflegte Gruppen, siehe [Rollen](roles.md#mehrere-gruppen-und-untergruppen)) | die Rollen **aller** ihrer Gruppen zusammen | **nichts** – eine Untergruppe gibt die Rollen der übergeordneten Gruppe nicht weiter |
| **Stammdatenfelder** für die Gruppe ([Stammdatenfelder](person-fields.md#15-nur-für-manche-personen-felder-für-gruppen)) | das Feld wird gezeigt, wenn die Person in **mindestens einer** Gruppe des Felds ist | nicht gezeigt, außer die Untergruppe ist mit ausgewählt |
| **Personenformulare** für die Gruppe ([Formulare](forms.md#nur-für-mitglieder-bestimmter-gruppen)) | das Formular gilt, wenn die Person in mindestens einer seiner Gruppen ist | gilt nicht, außer die Untergruppe ist mit ausgewählt |
| die Regel *Mitglied der Gruppe* einer anderen Gruppe oder einer Automation | passt, wenn die Person in dieser Gruppe ist | passt nicht |
| **Aussendungen** an die Gruppe | eine Mail je Person, auch wenn sie in mehreren der Gruppen ist | **eingeschlossen** – eine Aussendung an eine Gruppe geht auch an ihre Untergruppen |

**Beispiel:** Die Gruppe *Team* (von Hand gepflegt) gibt die Rolle *Betreuung*; ihre Untergruppe *Team Sommerlager* (von Hand
gepflegt) gibt die Rolle *Lagerleitung – nur für „Sommerlager 2027“*:

```
 Team                         ── Rolle Betreuung
 └─ Team Sommerlager          ── Rolle Lagerleitung (Sommerlager 2027)

            Mitglied von                     Rollen                                     Aussendung an „Team“ erreicht
 Alex       Team, Team Sommerlager           Betreuung + Lagerleitung (Sommerlager)     ja
 Bo         Team Sommerlager                 Lagerleitung (Sommerlager) – NICHT Betreuung ja (Untergruppe)
 Cleo       Team                             Betreuung                                  ja
```

Bo ist nur in der Untergruppe und bekommt deshalb nur ihre Rolle. Soll Bo auch Betreuung sein, nehmen Sie Bo zusätzlich in *Team*
auf (oder geben Sie auch *Team Sommerlager* die Rolle *Betreuung*). Das ist Absicht: Wer welche Rechte bekommt, steht immer bei der
Gruppe, die sie gibt, und eine Gruppe unter eine andere zu verschieben, verteilt nie von selbst Rechte.

Eine Gruppe, für die ein Stammdatenfeld oder ein Personenformular gilt, **lässt sich nicht löschen** (der Knopf fehlt), bis sie aus
dem Feld bzw. Formular genommen ist – sonst gälte ein Sicherheitsblatt für „Kinder“ stillschweigend für niemanden.

## Wartelisten von Gruppen

Gruppen von Hand können eine **Warteliste** und eine Zahl an Plätzen haben, z. B. für künftige Nachwuchs-Betreuung. Das Team setzt
die Personen auf die Liste; die Reihung funktioniert wie bei Veranstaltungen (siehe [Veranstaltungen](events.md)). Die
Automatisierung *Freie Plätze in Gruppen anbieten* (standardmäßig aus) oder das Team bietet einen Platz bis zu einer Frist an;
Erziehungsberechtigte nehmen im Portal an oder lehnen ab. Eine Person kann auf mehreren Wartelisten stehen.
