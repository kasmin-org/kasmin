# Gruppen

## Wofür ist das?

*Personen → Gruppen* fasst Menschen zusammen, die Sie gemeinsam ansprechen oder auswerten wollen: den Chor, das Küchenteam, alle
Jugendlichen. Eine Person kann in beliebig vielen Gruppen sein. Eine Gruppe gibt **keine Rechte**; dafür gibt es [Rollen](../administration/roles.md).

## Wann nehme ich es, wann etwas anderes?

| Sie wollen … | Nehmen Sie … |
|---|---|
| Menschen zusammenfassen, zum Beispiel für eine Aussendung | eine Gruppe |
| wissen, wer Mitglied ist, und Beiträge verrechnen | [Mitgliedschaften](memberships.md) |
| eine Angabe zu jeder Person speichern (Parzelle, Dienstgrad) | ein [Stammdatenfeld](person-fields.md) |

Den Unterschied erklärt [Begriffe](../getting-started/terms.md). Es gibt drei Arten von Gruppen:

| Art | Wer drin ist |
|---|---|
| *Von Hand* | wer Sie hinzufügen, auch durch Importe, öffentliche Formulare oder bezahlte Raten |
| *Nach Regeln* | wer zu den [Regeln](#regeln) passt, etwa Alter, Mitgliedschaft, Rolle oder ein Stammdatenfeld |
| *Teilnehmende einer Veranstaltung* | die Angemeldeten einer Veranstaltung, nach Status und Rolle |

## Beispiel

Der Sportverein Beispieltal will die Jugend zum Training erinnern. Er legt die Gruppe *Jugend* *nach Regeln* an: *Alter* bis 17 und
*Mitgliedschaft* *Ordentliches Mitglied*. Unter den Regeln liest er „Zurzeit passen 23 Personen“. Wird Lena 18, verlässt sie
die Gruppe von selbst; wer neu eintritt, ist sofort dabei. Eine Aussendung an *Jugend* erreicht immer die Richtigen.

## So geht's

### Gruppe anlegen

1. *Personen → Gruppen*, **Gruppe anlegen**.
2. Geben Sie den *Namen* ein und wählen Sie die *Art*. Bei *Teilnehmende einer Veranstaltung* wählen Sie die Veranstaltung, die Status und die Rolle.
3. Speichern. Bei einer Gruppe von Hand fügen Sie auf der Seite der Gruppe mit **Person hinzufügen** Personen hinzu; **Entfernen** nimmt sie heraus.
   Für viele Personen auf einmal: in der Personenliste anhaken und *Zu einer Gruppe hinzufügen* ([Personen](people.md)).

<a id="regeln"></a>

### Eine Gruppe nach Regeln einrichten

1. Wählen Sie bei der Art *Nach Regeln*. Im Block *Regeln* wählen Sie bei *Personen müssen passen zu* **allen Regeln (UND)** oder
   **mindestens einer Regel (ODER)**.
2. **Regel hinzufügen**: *Alter*, *Mitgliedschaft*, *Jahre der Mitgliedschaft*, *Rolle*, *Mitglied der Gruppe*, *Bisherige
   Veranstaltungen*, *Newsletter* oder *Stammdatenfeld*. *Nicht* kehrt eine Regel um.
3. **Block hinzufügen** fasst Regeln zusammen wie eine Klammer, höchstens drei Ebenen tief.
4. Unter den Regeln stehen dieselben Regeln **in Worten** und wie viele Personen zurzeit passen, noch **vor dem Speichern**.

```text
 Personen müssen passen zu: allen Regeln (UND)
   Alter                  ab 18
   Block: mindestens einer Regel (ODER)
     Rolle                Team
     Mitglied der Gruppe  Küche
 In Worten: Alter ab 18 UND (Rolle Team ODER Gruppe Küche) · Zurzeit passen 23 Personen.
```

### Regeln auf Stammdatenfelder

Eine Regel *Stammdatenfeld* prüft ein [Stammdatenfeld](person-fields.md):

| Bedingung | Passt, wenn |
|---|---|
| *hat einen Wert* | das Feld ausgefüllt ist (mit *Nicht*: wer keinen hat) |
| *ist* | der Wert dem angegebenen gleicht; bei mehreren Möglichkeiten genügt eine |
| *enthält* | der Text den Teil enthält |
| *von … bis* | Zahl oder Datum in den Grenzen; eine Seite darf leer sein; Datum auch `today`, `today+30`, `today-7` |

Beispiel: Die Gruppe „Erste-Hilfe-Kurs läuft ab“ mit *Erste-Hilfe-Kurs bis* von `today` bis `today+60` enthält immer, wer in den
nächsten zwei Monaten erneuern muss. Ein gelöschtes oder ausgeschaltetes Feld passt auf niemanden. Wählbar sind nur Felder, die Sie sehen dürfen.

### Untergruppen anlegen

Wählen Sie bei *Untergruppe von* die übergeordnete Gruppe. Eine **Aussendung an die Gruppe erreicht auch ihre Untergruppen**;
sonst wird nichts weitergegeben: keine Regeln, keine Formulare, keine Felder. Die Liste zeigt die Gruppen als Baum
(*Alle aufklappen*, *Alle zuklappen*). Wird die obere Gruppe gelöscht, bleiben die Untergruppen als eigenständige Gruppen.

### Warteliste einer Gruppe

Bei einer Gruppe von Hand schalten Sie *Warteliste* ein und tragen die Plätze ein, etwa für künftige Betreuer:innen. Das Team
setzt Personen auf die Liste (Reihung: zuerst Vorrang, dann Datum, wie bei [Veranstaltungen](../events/registration.md)) und bietet
mit **Platz anbieten** bis zu einer Frist einen Platz an; die Automatisierung *Freie Plätze in Gruppen anbieten* (Voreinstellung aus)
kann das auch. Erziehungsberechtigte nehmen im Portal an oder lehnen ab.

## Wann Regelgruppen neu berechnet werden

Eine Gruppe nach Regeln (und eine einer Veranstaltung) folgt jeder Änderung **sofort**: Geburtsdatum, Stammdatenfeld, Mitgliedschaft,
Anmeldung, Newsletter, Rolle oder Gruppenwechsel, auf jedem Weg (Personenseite, Portal, Formular, Import, Zahlung, Automatisierung, Schnittstelle).
Zusätzlich rechnet Kasmin **jede Stunde**, beim Speichern der Gruppe, mit **Neu berechnen** und vor jeder Aussendung neu. Das braucht der Zeitablauf: ein Geburtstag, ein
Datum wie `today+30`, eine Mitgliedschaft, die an einem Tag beginnt. Nach einem Import oder einem großen Rechnungslauf kann der Rest
wenige Minuten dauern. Gruppen, die von anderen Gruppen abhängen, kommen nach diesen. Starten Automatisierungen einander im Kreis,
bricht Kasmin nach drei Runden ab und überlässt den Rest dem stündlichen Lauf.

## Mehrere Gruppen und was sie entscheiden

Jede Mitgliedschaft in einer Gruppe zählt für sich. Eine Person in mehreren Gruppen bekommt eine Aussendung nur einmal. Ein
Personenformular „nur für ausgewählte Gruppen“ ([Formulare](../events/forms.md#nur-für-mitglieder-bestimmter-gruppen)) gilt, wenn die Person in mindestens einer
dieser Gruppen ist; Untergruppen zählen dafür nicht mit.

## Gruppe löschen

*Personen → Gruppen*, die Gruppe öffnen, **Löschen** (mehrere gleichzeitig in der Liste). Die Mitglieder verlassen die Gruppe;
Gruppen mit der Regel *Mitglied der Gruppe* folgen sofort.

Wird die Gruppe von einem [Personenformular](../events/forms.md#nur-für-mitglieder-bestimmter-gruppen) mit „nur für ausgewählte Gruppen“ benutzt,
nennt der Dialog es: Sie fällt aus dessen Einstellung weg. War es die **letzte** Gruppe, **gilt das Formular dann für alle**; ändern Sie es
vorher, wenn es weiter nur für manche gelten soll. Gespeicherte Antworten bleiben.

## Personen in Formularen auswählen

Wo Kasmin nach einer Person fragt (zahlende Person, Teilnehmende, Empfänger:innen einer Aussendung …), öffnet sich dasselbe Feld:
Ohne Eingabe zeigt es die Gruppen von Hand als Überschriften mit ihren Personen, beim Tippen eine Trefferliste. Mehrere Wörter grenzen ein („ann mai“ findet Anna Maier);
durchsucht werden Vorname, Nachname und E-Mail-Adresse. Bei mehreren Personen übernimmt ein Klick auf eine Gruppe oder
Veranstaltung alle Personen zu diesem Zeitpunkt. Das Feld zeigt nur Personen, die Ihre Rolle sehen darf. Dagegen sucht eine
Aussendung an eine *Gruppe* ihre Empfänger:innen erst beim Senden aus ([Aussendungen](../communication/mailings.md)).

## Typische Fehler

- **Eine Person fehlt in der Gruppe nach Regeln.** Prüfen Sie die Regeln „in Worten“, ob *UND* oder *ODER* gewählt ist, und ob ein
  Stammdatenfeld noch aktiv ist.
- **Die Gruppe lässt sich nicht von Hand füllen.** Nur Gruppen von Hand nehmen Personen auf; Regelgruppen und Gruppen einer
  Veranstaltung berechnet Kasmin.
- **Der Import lehnt eine Zeile ab:** Sie nennt eine Gruppe nach Regeln. Siehe [Importieren](import.md#regelgruppen-in-der-spalte-groups).

## Verwandte Themen

- [Personen](people.md)
- [Mitgliedschaften](memberships.md)
- [Stammdatenfelder](person-fields.md)
- [Aussendungen](../communication/mailings.md)
- [Automatisierungen](../administration/automations.md)
