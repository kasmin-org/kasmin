# Teilnehmerrollen

*Veranstaltungen → Veranstaltung bearbeiten → Rollen, Plätze und Altersgrenzen.* Wer an einer Veranstaltung teilnimmt, nimmt
**in einer Rolle** teil. Eine Rolle hat einen **freien Namen** – *Kind*, *Visionssuchende*, *Unterstützende*, *Reiter:in*,
*Zu Fuß*, *Küche* –, und eine Veranstaltung hat so viele Rollen, wie sie braucht, jede mit eigenem Preis, eigenen Plätzen und
Altersgrenzen. Seit Version 0.38 sind die Rollen nicht mehr die vier festen Rollen früherer Versionen; diese vier sind jetzt
**Vorlagen**.

```
Veranstaltung „Visionssuche 2027“
 ├─ Visionssuchende   Teilnahme  · meldet sich selbst an · ab 18 · 450,00 · 12 Plätze · Mitgliederrabatt 20,00
 ├─ Unterstützende    Betreuung  · meldet sich selbst an · ab 18 · 200,00 ·  6 Plätze
 └─ Team              Team       · nur das Team          ·          0,00
```

## Was eine Rolle hat

| Feld | Bedeutung |
|---|---|
| **Vorlage** (nur neue Rollen) | füllt Name, Art, *Anmeldung durch* und *Zählt als Geschwisterkind* aus wie bei den Rollen früherer Versionen: *Kind*, *Nachwuchs-Betreuung*, *Team*, *Gast*. Danach ist alles änderbar. Solange *Kinder und Erziehungsberechtigte verwenden* aus ist, werden *Kind* und *Nachwuchs-Betreuung* (Anmeldung durch die erziehungsberechtigte Person) nicht angeboten. |
| **Name** | frei, höchstens 100 Zeichen, innerhalb der Veranstaltung eindeutig (ohne Rücksicht auf Groß- und Kleinschreibung). Steht im Portal, auf der öffentlichen Seite, in Listen, Mails (`{{ registration.role }}`), Rechnungen und in der API. |
| **Art der Rolle** | *Teilnahme*, *Betreuung* oder *Team* – was Kasmin mit der Rolle macht, siehe unten. |
| **Plätze**, **Reserveplätze** | wie bisher: leer = unbegrenzt; die Warteliste beginnt, wenn die buchbaren Plätze (Plätze − Reserveplätze) vergeben sind. |
| **Mindest- und Höchstalter** | zum Beginn der Veranstaltung oder zu ihrem Stichtag. |
| **Anmeldung durch** | *Erziehungsberechtigte* (Kinder), *Person selbst* (Erwachsene melden sich selbst an) oder *Nur Team*. Solange *Kinder und Erziehungsberechtigte verwenden* aus ist, nur *Person selbst* und *Nur Team*. |
| **Preis**, **Rollen-Ermäßigung**, **Mitgliederrabatt** | der Preis der Rolle; die Rollen-Ermäßigung ersetzt den Geschwisterermäßigung ([Rechnungen](invoices.md)); der Mitgliederrabatt gilt für Mitglieder mit einer unbefristeten Mitgliedschaft ([Rechnungen → Mitgliederrabatt](invoices.md#mitgliederrabatt)). |
| **Zählt als Geschwisterkind** | ob die Rolle für den Geschwisterermäßigung zählt (nur mit Kindern und Erziehungsberechtigten). |
| **Reihung der Warteliste**, **Fragen** | je Rolle, wie bisher. |
| **Mitgliedschaft für die Dauer** | wer am ersten Tag kein Mitglied ist, wird für die Dauer der Veranstaltung Mitglied dieser Art ([Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md)). |

Die Reihenfolge der Rollen im Formular ist überall die Reihenfolge (zum Ändern die Rollen verschieben). Eine Rolle mit
Anmeldungen lässt sich nicht entfernen – der Knopf zum Löschen fehlt, und die API lehnt es ab.

## Die Arten: was davon abhängt

Frühere Versionen erkannten die festen Rollen an ihrem Namen (*Team* und *Nachwuchs-Betreuung* gehörten zum Team, *Kind* war
die Rolle der Auswahl, …). Jetzt entscheidet die **Art**, egal wie die Rolle heißt:

| | Teilnahme | Betreuung | Team |
|---|:-:|:-:|:-:|
| Zugriff auf die Veranstaltung mit einer Rolle für *Nur eigene Veranstaltungen* ([Rollen](roles.md)) | – | ✓ | ✓ |
| Vorschlag für Pauschalen der Veranstaltung ([Auslagen](expenses.md)) | – | ✓ | ✓ |
| Einteilung in **Gruppen**: standardmäßig eingeteilt | ✓ | ✓ | – |
| Einteilung in **Zimmer** und **Dienste**: standardmäßig eingeteilt | ✓ | – | – |
| Bei Einteilungen zuerst verteilt (eine Person je Gruppe vor einer zweiten) | – | ✓ | ✓ |
| Zählt als Veranstaltung der Reihe für die Runde *Auswahl* | ✓ | – | – |
| Statistik: die Vorauswahl *Alle Rollen der Art Teilnahme* | ✓ | – | – |

Weitere Eigenschaften einer Rolle entscheiden den Rest:

- **Geschwisterermäßigung** – *Zählt als Geschwisterkind* (nicht der Name).
- **Wer zahlt** – *Anmeldung durch*: Wer von Erziehungsberechtigten angemeldet wird und minderjährig ist, für den zahlt seine
  erziehungsberechtigte Person; alle anderen zahlen selbst ([Kinder und ihre erziehungsberechtigte Person](families.md)).
- **Bus** – ohne Geburtsdatum zählt als minderjährig, wer von Erziehungsberechtigten angemeldet wird.
- **Anmelderunden**, **Warteliste**, **Reserveplätze**, **Fragen** und **Preise nach Alter oder Datum** gehören zu einer Rolle
  der Veranstaltung, ausgewählt über ihren Namen.

## Dieselbe Rolle über eine Reihe

Jede Rolle hat eine **interne Kennung**, die nie angezeigt wird. Kopien einer Veranstaltung, Veranstaltungsvorlagen und der
Assistent für eine neue Saison behalten sie, so weiß Kasmin, dass *Visionssuchende* von 2028 die Rolle *Visionssuchende* von
2027 ist – auch nach einer Umbenennung:

```
Visionssuche 2027             Kopie / Vorlage             Visionssuche 2028
  Visionssuchende ─────────── dieselbe Rolle ────────────▶  Visionssuchende (umbenannt in „Suchende“: immer noch dieselbe Rolle)
  Unterstützende  ─────────── dieselbe Rolle ────────────▶  Unterstützende
```

Das verwenden die Runde *Wiederkehrende* (wer bei der vorigen Veranstaltung der Reihe in dieser Rolle war), die Automation
*Saison starten* (Rolle und nächste Rolle), die Gruppenregel *Anzahl bisheriger Veranstaltungen* (in einer Rolle) und eigene
Automationen (*Rollen*). Eine **neue** Rolle übernimmt die Kennung einer Rolle mit **gleichem Namen** in einer anderen
Veranstaltung oder Vorlage – oder einer Vorlage (*Kind*, *Team*, …) –, so sind Rollen mit gleichem Namen dieselbe Rolle, auch
wenn sie von Hand angelegt wurden.

Wo eine Rolle für alle Veranstaltungen gewählt wird (Automationen, Gruppen nach Regeln), stehen alle Rollen zur Wahl, die Kasmin
kennt: die Vorlagen und die Rollen aller Veranstaltungen und Vorlagen, jede einmal mit ihrem neuesten Namen.

## Portal und öffentliche Seiten

- Das Portal bietet **jede passende Rolle** an (Alter und wer anmeldet): Passen zwei Rollen einer Veranstaltung, erscheinen beide,
  jede mit ihrem Namen – z. B. *Visionssuche 2027 · Visionssuchende* und *Visionssuche 2027 · Unterstützende*. Die Anmeldeseite
  nennt die Rolle.
- **Eine Rolle je Veranstaltung**: Wer sich im Portal oder in einem öffentlichen Formular anmeldet, nimmt eine Rolle einer
  Veranstaltung. Eine zweite Anmeldung derselben Person in einer anderen Rolle wird abgelehnt (*Diese Person ist
  für diese Veranstaltung bereits angemeldet.*), solange die erste nicht storniert ist – kein zweiter Platz, keine zweite
  Rechnungszeile, kein zweiter Mitgliedsbeitrag. Das Team kann jemanden bewusst in einer zweiten Rolle anmelden (*Anmelden* in der
  Teilnehmerliste, REST/MCP).
- Die öffentliche Seite einer Veranstaltung zeigt die Rollen, in denen man sich anmelden kann (nicht *Nur Team*), mit Name, Alter
  und Preis.
- Ein öffentliches Formular der Art *Veranstaltung* meldet in einer Rolle seiner Veranstaltung an (im Formular gewählt).

## Installationen früherer Versionen

Das Update auf 0.38 benennt die Rollen jeder Veranstaltung und Vorlage in der Sprache der Installation und gibt ihnen ihre Art:

| Rolle vorher | Name (Deutsch / Englisch) | Art |
|---|---|---|
| child | Kind / Child | Teilnahme |
| junior_counsellor | Nachwuchs-Betreuung / Junior counsellor | Betreuung |
| staff | Team / Team | Team |
| guest | Gast / Guest | Teilnahme |

Alles andere bleibt: Preise, Plätze, Runden, die Automation *Saison starten* und die Anmeldungen behalten ihre Rolle.

Mit dem Entfernen der Gäste-Einladungen entfällt der Schalter *Gäste melden sich in dieser Rolle an* (bei bestehenden Installationen
samt seinem Wert). Die Rolle *Gast* bleibt eine gewöhnliche Rolle der Art *Teilnahme*, z. B. für externe Gäste, die sich über ein
öffentliches Formular anmelden ([Erwachsene und Gäste](registration.md#erwachsene-und-gäste)).

## REST-API und MCP

- Eine Veranstaltung (`GET /events/{id}`, `GET /event-templates`) zeigt ihre Rollen mit `id`, `name`, `kind` (`participant`,
  `care`, `team`), `capacity`, `reserve_places`, `occupied`, `bookable_left`, `waitlist`, `min_age`, `max_age`,
  `price`, `role_discount`, `member_discount`, `member_discount_percent`, `registered_by`, `counts_as_sibling`, `waitlist_order`,
  `registration_form` und `event_membership_type`.
- `POST /events` und `PATCH /events/{id}` nehmen `roles` wie das Formular: Ein Eintrag mit `id` ändert diese Rolle (auch ihren
  Namen), ein Eintrag mit `name` ändert die Rolle mit diesem Namen oder legt sie an; nicht genannte Rollen werden entfernt (422,
  wenn sie Anmeldungen haben). Für ältere Programme darf `role` eine Vorlage nennen (`child`, `junior_counsellor`, `staff`,
  `guest`): Eine neue Rolle beginnt dann mit dieser Vorlage. Zwei Rollen mit einem Namen, eine unbekannte `id`
  oder eine neue Rolle ohne Namen ergeben 422.
- Überall sonst wird eine Rolle mit ihrer **ID oder ihrem genauen Namen** innerhalb der Veranstaltung angegeben – `role` bei
  Anmeldungen, Angeboten, freigegebenen Reserveplätzen, Preisen (`prices.*.role`, auch eine Rolle derselben Anfrage), Runden,
  Listen, Einteilungen (`options.roles`) und der Statistik (dort auch `participants` und `all`). Teilnahmen, Preise, Runden,
  Einteilungen, öffentliche Formulare und das Dashboard antworten mit `role` (dem Namen) und `role_id`.
- Automationen (`trigger_config.roles`, `config.role`, `config.next_role`, `config.target.roles`) und Gruppen (`filter.roles` einer
  Gruppe einer Veranstaltung – dort die Rollen ihrer Veranstaltung –, die Regel `events`) nehmen Rollen mit ihrem genauen Namen
  (oder den alten Kennungen) und antworten mit Namen.
- MCP: dieselben Felder in `create_event`, `update_event`, `register_participant`, `offer_place`, `release_reserve_places`,
  `list_participants`, `get_event_list`, `save_registration_rounds`, `create_division`, `get_statistics` und
  `get_age_group_members`.

**Breaking (0.38):** Rollen antworten nicht mehr mit `role` = `child` usw.: Die Veranstaltung nennt `id` und `name`, Teilnahmen,
Webhooks (`participation.*`) und Listen nennen die Rolle mit ihrem Namen.
