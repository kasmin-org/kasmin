# Mitgliedschaft für die Dauer einer Veranstaltung

Viele Vereine lassen Personen, die keine Mitglieder sind, an einer Veranstaltung teilnehmen – einem Lager, einem offenen
Abend, einem Kurs –, aus rechtlichen Gründen müssen die Teilnehmenden aber **für die Dauer der Veranstaltung** Mitglieder
sein, oft gegen einen kleinen Beitrag. Kasmin macht sie automatisch zu Mitgliedern, genau für die Tage der Veranstaltung,
und bewahrt ihre Zustimmung auf.

## So funktioniert es in Kürze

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

## Wann die Mitgliedschaft entsteht, wandert und geht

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
([Mitgliedschaften](memberships.md#eine-mitgliedschaft-zur-selben-zeit)): Wer an denselben Tagen an zwei Veranstaltungen
teilnimmt, bekommt eine Mitgliedschaft und zahlt den Beitrag jeder Veranstaltung. Die Personenseite listet die Mitgliedschaft
mit dem Namen der Veranstaltung; geändert wird sie über die Anmeldung, nicht von Hand. Eine Veranstaltung, die vorbei ist,
wird nachträglich nicht mehr verändert.

## Der Beitrag auf der Rechnung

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

## Die Zustimmung

Der Text kommt von der Mitgliedsart (*Weitere Funktionen hinzufügen → Zustimmungstext für Veranstaltungen*; leer = der
Standardtext). Er ist ein **Pflichtkästchen** überall, wo sich jemand anmeldet, der am ersten Tag kein Mitglied ist: im
Portal (für ein Kind stimmt die erziehungsberechtigte Person zu) und in öffentlichen Formularen der Art *Veranstaltung*.
Kasmin bewahrt mit der Anmeldung auf, wann zugestimmt wurde, von wem, und den Text, wie er gezeigt wurde. Meldet das Team
jemanden an, hält *Die Person hat der Mitgliedschaft für die Dauer zugestimmt (z. B. auf Papier)* dasselbe fest.

Die Liste **Mitglieder für die Dauer der Veranstaltung** (Reiter *Listen* der Veranstaltung) zeigt alle in so einer Rolle:
die Mitgliedschaft, wann und von wem zugestimmt wurde, und den Text. *Zustimmung fehlt* heißt dort, dass die Mitgliedschaft
ohne Zustimmung entstand (z. B. bekam die Rolle ihre Art erst nach den Anmeldungen); tragen Sie sie mit *Zustimmung
eintragen* im Menü der Anmeldung ein.

## In Listen und Zahlen unterscheiden

- *Personen → Personen*, Filter **Mitgliedschaft**: *Mitgliedschaften für die Dauer einer Veranstaltung* zählen mit, bleiben
  weg oder werden allein gezeigt; die Spalte nennt die Veranstaltung. Mit einem Zeitraum beantwortet der Filter „Wer war
  2015 Mitglied?“ ([Mitgliedschaften](memberships.md#in-der-personenliste)).
- *Veranstaltungen → Statistik*, Block *Mitglieder*: eigene Zeilen und eine Zeile für alle, die nur für die Dauer einer
  Veranstaltung Mitglied waren.
- Gruppen mit der Regel *Mitgliedschaft* enthalten sie nie.

## REST-API und MCP

- Veranstaltungen: `membership_fee` (`included`, `extra`) und je Rolle `event_membership_type` (ID oder genauer Name einer
  Mitgliedsart) und `event_membership_fee` in `GET|POST /events`, `PATCH /events/{id}`; MCP `create_event`, `update_event`.
- Mitgliedsarten: `consent_text` und das angezeigte `consent`.
- `GET /people/{id}/memberships` zeigt für so eine Mitgliedschaft `participation`, `event` und `event_title`.
- `POST /events/{id}/registrations` mit `"membership_consent": true` hält eine anderswo gegebene Zustimmung fest; `PATCH
  /participations/{id}` mit `membership_consent: true` hält sie später fest.
- `GET /events/{id}/lists/event_members`; `GET /statistics` mit `members_on` und `event_members`.
- Rechnungszeilen des Beitrags haben `kind` = `event_membership`.

## Beispiel: Ferienlager

Ein Verein veranstaltet ein Lager von acht Tagen (1.–8. August 2027) um 150,00; wer kein Mitglied ist, zahlt davon 5,00 als
Beitrag einer außerordentlichen Mitgliedschaft für die Dauer.

1. Veranstaltung *Ferienlager 2027*: Rolle *Kinder* (150,00); *Mitgliedschaft für die Dauer der Veranstaltung*: Art
   *Außerordentliches Mitglied*, Beitrag 5,00, *im Preis enthalten*; Zahlungsplan Anzahlung 50,00 und Rest.
2. Robin (kein Mitglied) wird angemeldet, die erziehungsberechtigte Person stimmt zu: Robin ist vom 1. bis 8. August
   außerordentliches Mitglied; die Anzahlungsrechnung enthält 50,00 + 5,00, der Rest 95,00. Ann, ordentliches Mitglied,
   zahlt 50,00 und 100,00 und bekommt keine Mitgliedschaft.
3. Jahre später beantwortet die Personenliste noch, wer 2027 Mitglied war: Robin wird gefunden, mit *Außerordentliches
   Mitglied – Ferienlager 2027*.
