# Mitgliedschaft für die Dauer einer Veranstaltung

Viele Vereine lassen Personen, die nicht Mitglied sind, an einer Veranstaltung teilnehmen – einer Visionssuche, einem offenen
Abend, einem Kurs –, aber aus rechtlichen Gründen müssen die Teilnehmenden **für die Dauer der Veranstaltung** Mitglied sein,
oft gegen einen kleinen Beitrag. Kasmin macht sie automatisch zu Mitgliedern, genau für die Tage der Veranstaltung, und hält ihre
Zustimmung fest – statt einer Papierliste und eines Austrittsdatums, das danach von Hand nachgetragen wird.

## So funktioniert es in Kürze

1. *Personen → Mitgliedsarten*: eine Art mit **Dauer: für die Dauer einer Veranstaltung** (bis Paket 16 *Gilt für*), z. B.
   *Außerordentliches Mitglied (Veranstaltung)*, mit ihrem Beitrag (z. B. 5,00), dem Ertragskonto und der Kostenstelle des
   Beitrags und dem **Text der Zustimmung**.
2. *Veranstaltungen → Veranstaltung bearbeiten → Rollen*: je Rolle **Mitgliedschaft für die Dauer** = diese Art. Wer am **ersten
   Tag** der Veranstaltung **kein Mitglied** ist (keine laufende unbefristete Mitgliedschaft – auch beitragsfreie wie
   Ehrenmitglieder zählen als Mitglied), wird vom ersten bis zum letzten Tag Mitglied dieser Art.
3. Je Veranstaltung **Beitrag der Mitgliedschaft für die Dauer**: *im Preis enthalten* (der Rest des Preises ist Preis − Beitrag)
   oder *zusätzlich zum Preis*.
4. Das Anmeldeformular fragt die **Zustimmung** ab (Pflicht); der Beitrag steht als eigene Zeile auf der Rechnung der **ersten
   Rate**.

```
Anmeldung             Rechnung der            erster Tag                letzter Tag
angenommen            ersten Rate             der Veranstaltung         der Veranstaltung
   │                      │                       │                          │
───●──────────────────────●───────────────────────●══════ Mitglied ══════════●──────────▶ Zeit
   │ die Mitgliedschaft   │ „Mitgliedsbeitrag für │ die Mitgliedschaft       │ sie endet mit
   │ entsteht (beginnt    │  die Dauer … 5,00“    │ gilt                     │ der Veranstaltung
   │ später)              │                       │                          │
```

## Wann die Mitgliedschaft entsteht, wandert und geht

| Was passiert | Die Mitgliedschaft |
|---|---|
| Die Anmeldung wird **angenommen** (angemeldet, bestätigt) | entsteht sofort, vom ersten bis zum letzten Tag der Veranstaltung; bis zum ersten Tag *beginnt sie später* |
| Auf der **Warteliste**, ein **Angebot**, eine offene **Anfrage** | noch keine – sie entsteht, wenn der Platz genommen oder die Anfrage bestätigt wird |
| **Storno vor** dem ersten Tag | wird **gelöscht** (sie galt nie) |
| **Storno am oder nach** dem ersten Tag | **endet am Storno-Tag** |
| Die Veranstaltung wird **verschoben** | wandert mit (erster und letzter Tag); ist die Person am neuen ersten Tag Mitglied und hat die Veranstaltung nicht begonnen, wird sie gelöscht; beginnt in den neuen Tagen eine andere Mitgliedschaft, endet sie am Tag davor |
| Eine andere Mitgliedschaft der Person **beginnt während der Veranstaltung** (auch eine, die es bei der Annahme der Anmeldung schon gab) | endet am Tag davor; fällt die andere wieder weg, läuft sie wieder bis zum letzten Tag – auch während die Veranstaltung läuft (84B), siehe unten |
| Die Person wird **vor** der Veranstaltung Mitglied einer unbefristeten Art (am oder vor ihrem ersten Tag) | wird gelöscht: Ein Mitglied braucht keine |
| Die Person wird **während** der Veranstaltung Mitglied einer unbefristeten Art (sie hat begonnen) | endet am Tag vor dem Beginn der unbefristeten Mitgliedschaft – ein [Wechsel der Art](memberships.md#ein-wechsel-der-art) |
| Die Rolle bekommt eine andere Art oder keine | folgt bei jeder Anmeldung der Rolle |
| Die Person kommt zu **einer weiteren Veranstaltung** | bekommt eine weitere Mitgliedschaft: Jede Veranstaltung macht ihre eigene (mit eigenem Beitrag) |

Jede Mitgliedschaft steht im Protokoll (*Membership.created*, *membership.for_event*, *.updated*, *.deleted*). Die Personenseite
zeigt sie im Reiter *Mitgliedschaften* mit *für &lt;Veranstaltung&gt;*; eine solche Art lässt sich dort nicht von Hand wählen –
Mitgliedschaften dieser Art entstehen nur durch Anmeldungen (ein Mitgliedsantrag und der Import von Personen nehmen nur
unbefristete Arten).

Mitgliedschaften für die Dauer einer Veranstaltung kommen **nie** in den Jahreslauf der Mitgliedsbeiträge, schulden **keine
Beitrittsgebühr** (die Art hat keine) und zählen **nicht** als *erste unbefristete Mitgliedschaft* für eine automatische
Mitgliedsnummer (wohl aber bei der Einstellung *erster Mitgliedschaft, auch für die Dauer einer Veranstaltung*, siehe
[Stammdatenfelder](person-fields.md)).

**Eine Mitgliedschaft zur selben Zeit.** Eine Person hat an jedem Tag höchstens eine Mitgliedschaft, gleich welcher Art (siehe
[Mitgliedschaften](memberships.md#eine-mitgliedschaft-zur-selben-zeit)). Eine Mitgliedschaft für die Dauer einer Veranstaltung
entsteht daher **nicht, wenn eine andere Mitgliedschaft den ersten Tag abdeckt** – einer unbefristeten Art oder einer anderen
Veranstaltung, auch einer anderen Art: Wer an denselben Tagen bei zwei Veranstaltungen ist, bekommt eine Mitgliedschaft (und zahlt
den Beitrag jeder Veranstaltung). **Beginnt während der Veranstaltung eine andere Mitgliedschaft, endet sie am Tag davor** – beim
Anlegen, beim Verschieben der Veranstaltung und wenn die andere Mitgliedschaft hinzukommt; fällt die andere wieder weg, läuft sie
wieder bis zum letzten Tag der Veranstaltung – auch wenn die andere die Mitgliedschaft einer anderen Veranstaltung ist, die
abgesagt oder weggeschoben wird, und (ab 0.65, 84B) auch, wenn die Veranstaltung **schon läuft**. Das Protokoll hält
*membership.ended_before_other* mit dem letzten Tag, der anderen Mitgliedschaft und der Veranstaltung fest. Ein Beispiel mit
Zahlen:

```text
Robin, kein Mitglied; zwei Veranstaltungen mit Mitgliedschaft für ihre Dauer
  Visionssuche  2027-06-10 – 2027-06-13   Art „Außerordentlich (Veranst.)" → Mitgliedschaft 2027-06-10 – 2027-06-13, Beitrag 5,00
  Kurs          2027-06-12 – 2027-06-14   Art „Kursgast (Veranst.)"        → keine Mitgliedschaft (12. und 13. Juni abgedeckt), Beitrag 3,00
Robin wird Mitglied ab 2027-06-12 (während der Visionssuche, die begonnen hat)
                                                                           → die Mitgliedschaft der Veranstaltung endet am 2027-06-11
```

Eine Veranstaltung, die über eine unbefristete Mitgliedschaft verschoben wird, die in ihrer Mitte beginnt, behält ihre
Mitgliedschaft für die Dauer bis zum Tag davor:

```text
Sam, angemeldet für das Ferienlager 2027-07-10 – 2027-07-20  → Mitgliedschaft für die Dauer 2027-07-10 – 2027-07-20
Sam wird Mitglied ab 2027-09-01
Das Ferienlager wird auf 2027-08-25 – 2027-09-05 verschoben  → Mitgliedschaft für die Dauer 2027-08-25 – 2027-08-31
                                                         (Protokoll: membership.ended_before_other)
Das Ferienlager wird zurück in den Juli verschoben           → wieder 2027-07-10 – 2027-07-20
```

**Während die Veranstaltung läuft (84B, ab 0.65).** Bis 0.64 folgte nur eine Veranstaltung, die noch nicht begonnen hatte, wenn
die andere Mitgliedschaft wegfiel: Lief die Veranstaltung schon, blieb die Mitgliedschaft gekürzt, und die Person war für den Rest
der Veranstaltung ohne Mitgliedschaft dabei (z. B. ohne den Versicherungsschutz der Mitglieder). Jetzt wird auch dann die Kürzung
zurückgenommen – die Mitgliedschaft läuft wieder bis zum letzten Tag der Veranstaltung oder bis zum Tag vor einer Mitgliedschaft,
die weiterhin während der Veranstaltung beginnt. Das Protokoll hält *membership.cut_taken_back* mit dem neuen und dem alten letzten
Tag und der Veranstaltung fest.

```text
Kim, kein Mitglied; Ferienlager 2027-07-10 – 2027-07-20 mit Mitgliedschaft für die Dauer
  2027-07-12  (Ferienlager läuft) die Verwaltung trägt „Mitglied“ ab 2027-07-12 ein
                → Ferienlager-Mitgliedschaft 2027-07-10 – 2027-07-11 (Wechsel der Art)
  2027-07-13  die unbefristete Mitgliedschaft war ein Irrtum und wird gelöscht
                → Ferienlager-Mitgliedschaft wieder 2027-07-10 – 2027-07-20 (membership.cut_taken_back)

Lou, „Mitglied“ ab 2027-07-15; Ferienlager 2027-07-10 – 2027-07-20
  angemeldet      → Ferienlager-Mitgliedschaft 2027-07-10 – 2027-07-14 (membership.ended_before_other)
  2027-07-12      die unbefristete Mitgliedschaft wird auf Beginn 2027-07-18 verschoben
                  → Ferienlager-Mitgliedschaft 2027-07-10 – 2027-07-17
```

Grenzen – zurückgenommen wird nur eine **Kürzung**. Kasmin nimmt ein Ende nur zurück, wenn die Mitgliedschaft genau dort endet, wo
die letzte Kürzung durch eine andere Mitgliedschaft sie beendet hat (Protokoll *membership.ended_before_other* oder
*membership.type_changed*):

- Eine Mitgliedschaft, die die Verwaltung während der Veranstaltung **von Hand beendet** hat, bleibt beendet.
- Eine während der Veranstaltung **abgesagte** Anmeldung behält ihr Ende am Tag der Absage.
- Eine **beendete** Veranstaltung wird nachträglich nicht geändert: Die Geschichte der Mitgliedschaften bleibt, wie sie am letzten
  Tag war.
- Während die Veranstaltung läuft, wird nichts angelegt, gelöscht oder auf andere Tage verschoben; andere Überschneidungen zeigt der
  Systemstatus.

Ältere Versionen ließen solche Überschneidungen stehen; das Update mit dieser Regel beendet jede davon ebenso und nennt die Zahl im
Bericht des Updates (*Mitgliedschaften für die Dauer einer Veranstaltung, die sich mit einer während der Veranstaltung beginnenden
Mitgliedschaft überschnitten: 3 enden jetzt am Tag vor deren Beginn*). Überschneidungen anderer Art zeigt weiter der Systemstatus
([Gleichzeitige Mitgliedschaften](memberships.md#gleichzeitige-mitgliedschaften-aus-älteren-versionen)); sie werden von Hand
korrigiert.

## Der Beitrag auf der Rechnung

Der Beitrag der Art steht als **eigene Zeile auf der Rechnung der ersten Rate** des Zahlungsplans, unter der Zeile der Person,
gebucht auf das **Ertragskonto und die Kostenstelle der Mitgliedsart** (nicht auf die der Rate):

```
Visionssuche 2027: Preis 150,00, Anzahlung 50,00 (erste Rate), Rest = der Restbetrag; Mitgliedsbeitrag 5,00

                                 im Preis enthalten            zusätzlich zum Preis
Rechnung „Anzahlung“
  Anzahlung – Robin Quest .......... 50,00 ..................... 50,00
  Mitgliedsbeitrag für die Dauer
  der Veranstaltung – Robin Quest ... 5,00 ...................... 5,00
                                    ─────                       ─────
                                     55,00                       55,00
Rechnung „Restbetrag“
  Restbetrag – Robin Quest ......... 95,00   (150 − 5 − 50) ..... 100,00  (150 − 50)
                                   ═══════                     ═══════
Robin zahlt insgesamt               150,00                      155,00
```

- **Keine Zeile für Mitglieder**: Wer am ersten Tag Mitglied ist, zahlt nur den Preis (*im Preis enthalten*: der Restbetrag ist
  dann 100,00).
- **Keine Zeile bei einem Platz um 0** – eine Rolle mit Preis 0 oder ein reduzierter Platz um 0 (z. B. ein Fonds zahlt): Die
  Person ist trotzdem für die Dauer Mitglied.
- Ein offener Abend mit 5,00 Beitrag: Preis der Rolle 5,00, *im Preis enthalten*, eine Rate *Rest*: Die Rechnung enthält nur
  den Mitgliedsbeitrag (5,00).
- *Im Preis enthalten* ist **nie mehr als der Preis**: Ein reduzierter Platz um 3,00 mit 5,00 Beitrag kostet 3,00, alles davon
  Beitrag (Anzahlung 0,00, Beitrag 3,00). *Zusätzlich zum Preis* ist es immer der Beitrag der Art (3,00 + 5,00).
- **Storno vor dem ersten Tag** (RL7, Paket 09): Die Mitgliedschaft wird gelöscht und ihre Zeile **fällt mit weg** – auch auf
  einer ersten Rate, die nicht zurückgezahlt wird. Die Korrektur der Rechnung (vorgeschlagen unter *Automatisierungen*)
  enthält die Rate ohne den Beitrag: aus einer Anzahlung von 50,00 + 5,00 wird 50,00.
- **Storno am oder nach dem ersten Tag**: Die Mitgliedschaft galt, die Zeile bleibt, solange die Rate nicht zurückgezahlt wird;
  mit einer erstattbaren ersten Rate geht sie mit ihr.
- Den Beitrag einer Art ändern Sie unter *Mitgliedsarten*; schon verrechnete Zeilen bleiben.

## Die Zustimmung

Der Text der Art (leer = der Standardtext *Mit der Anmeldung bin ich für die Dauer der Veranstaltung Mitglied des Vereins (…).
Die Statuten habe ich erhalten.*) ist ein **Pflicht-Häkchen** überall, wo sich jemand anmeldet, der am ersten Tag kein Mitglied
ist:

- im **Portal** (sich selbst oder ein Kind anmelden – dann stimmt die erziehungsberechtigte Person zu),
- in **öffentlichen Formularen** der Art *Veranstaltung* – immer, weil die Person noch nicht bekannt ist; für jemanden, der sich als
  Mitglied herausstellt, wird keine Zustimmung gespeichert (und keine Mitgliedschaft angelegt),
- in der öffentlichen API (`GET /public/forms/{slug}` zeigt `membership_consent`, `POST` braucht `"membership_consent": true`).

Kasmin speichert bei der Anmeldung, **wann** zugestimmt wurde (bei einem öffentlichen Formular: als es abgeschickt wurde), **von
wem** und den **Text, wie er angezeigt wurde**. Meldet das Team jemanden in der Verwaltung oder über die API an, hält *Die Person
hat der Mitgliedschaft für die Dauer zugestimmt (z. B. auf Papier)* sie genauso fest.

Die Liste **Mitglieder für die Dauer der Veranstaltung** (*Veranstaltungen → Listen*) zeigt alle in einer solchen Rolle: Name,
Rolle, die Mitgliedschaft (Art, erster und letzter Tag – oder *schon Mitglied*), wann und von wem zugestimmt wurde, und den Text.
Sie ersetzt die Papierliste; sie lässt sich wie jede Liste als PDF, XLSX oder CSV exportieren.

**Zustimmung fehlt** (Review der Rollen, RL8; Paket 09): In Sonderfällen entsteht eine Mitgliedschaft ohne Zustimmung – die
unbefristete Mitgliedschaft endet vor dem ersten Tag, die Rolle bekommt ihre Art erst nach den Anmeldungen, das Team meldet ohne den
Haken *Die Person hat zugestimmt* an, ein angebotener Platz wird angenommen, die Rolle wird geändert. Die Liste zeigt dann in
der Spalte *Zugestimmt am* den Hinweis *Zustimmung fehlt*. Fragen Sie die Person (oder ihre Erziehungsberechtigten) und tragen
Sie die Zustimmung mit *Zustimmung eintragen* im Menü der Anmeldung ein (*Veranstaltungen → Teilnehmende*; REST `PATCH
/participations/{id}` mit `membership_consent: true`, MCP `update_participation_status`): der Text der Art, jetzt, von Ihnen.
Eine Bitte um Zustimmung im Portal oder per Mail gibt es noch nicht.

## In Listen und Zahlen ausblenden

- *Personen → Personen*, Filter **Mitgliedschaft**: *Art der Mitgliedschaft* = *nur unbefristete* blendet Mitglieder für
  die Dauer einer Veranstaltung aus (oder zeigt nur sie).
- *Statistik → Mitglieder am Stichtag*: Mitglieder je Art an einem Tag; Mitglieder für die Dauer einer Veranstaltung nur mit
  *Mitglieder für die Dauer einer Veranstaltung mitzählen*.
- Die Gruppenregel *Mitgliedschaft* gilt für eine Art: Wählen Sie eine unbefristete Art, dann sind Mitglieder für die Dauer
  nicht in der Gruppe.

## REST-API und MCP

- Mitgliedsarten: `validity` – das Feld *Dauer* – (`year` = unbefristet, `event` = für die Dauer einer Veranstaltung; fest,
  sobald die Art Mitgliedschaften hat), `consent_text` und der angezeigte `consent` in `GET|POST /membership-types`,
  `PATCH /membership-types/{type}`; MCP `create_membership_type`, `update_membership_type`.
- Veranstaltungen: `membership_fee` (`included`, `extra`) und je Rolle `event_membership_type` (ID oder genauer Name einer solchen
  Art) in `GET|POST /events`, `PATCH /events/{id}`; MCP `create_event`, `update_event`.
- `GET /people/{id}/memberships` zeigt `validity`, `participation`, `event` und `event_title`; `POST` lehnt eine Art für die Dauer
  einer Veranstaltung ab (422).
- `POST /events/{id}/registrations` mit `"membership_consent": true` hält eine anderswo gegebene Zustimmung fest; Teilnahmen zeigen
  `membership_consent_at`. MCP `register_participant` (`membership_consent`).
- `GET /events/{id}/lists/event_members` (MCP `get_event_list` mit `event_members`); `GET /statistics` mit `members_on` und
  `event_members` (`people:read`; MCP `get_statistics`).
- Rechnungszeilen des Beitrags haben `kind` = `event_membership`.

## Beispiel: Visionssuche

Ein Verein hält eine Visionssuche über vier Tage (10.–13. Juni 2027) um 150,00; wer nicht Mitglied ist, zahlt davon 5,00 als
Beitrag einer außerordentlichen Mitgliedschaft für die Dauer.

1. Mitgliedsart *Außerordentlich (Veranstaltung)*: für die Dauer einer Veranstaltung, Beitrag 5,00, Ertragskonto
   *Außerordentliche Mitglieder*, Zustimmung *Mit der Anmeldung bin ich für die Dauer der Visionssuche außerordentliches Mitglied
   des Vereins. Die Statuten habe ich erhalten.*
2. Veranstaltung *Visionssuche 2027*: Rolle *Visionssuchende* (meldet sich selbst an, 150,00, *Mitgliedschaft für die Dauer* =
   *Außerordentlich (Veranstaltung)*), Rolle *Team* (nur Team, keine Art); Beitrag *im Preis enthalten*; Zahlungsplan Anzahlung
   50,00 und der Rest.
3. Robin (kein Mitglied) meldet sich im öffentlichen Formular an, setzt das Häkchen und bestätigt die Adresse: Robin ist vom 10.
   bis 13. Juni Mitglied; die Anzahlungsrechnung enthält 50,00 + 5,00, der Restbetrag 95,00. Ann (Mitglied des Vereins) zahlt
   50,00 und 100,00 und bekommt keine Mitgliedschaft.
4. Robin storniert am 11. Juni: Die Mitgliedschaft endet am 11. Juni, der Beitrag von 5,00 bleibt auf der Anzahlungsrechnung.
   Hätte Robin im Mai storniert, wäre die Mitgliedschaft gelöscht worden und die Korrektur der Anzahlungsrechnung enthielte 50,00
   ohne den Beitrag.
