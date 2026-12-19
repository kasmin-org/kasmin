# Teilnehmerrollen

*Veranstaltungen → Veranstaltung bearbeiten → Rollen, Plätze und Altersgrenzen.* Wer an einer Veranstaltung teilnimmt, nimmt
**in einer Rolle** teil. Eine Rolle hat einen **freien Namen** – *Kind*, *Visionssuchende*, *Unterstützende*, *Reiter:in*,
*Zu Fuß*, *Küche* –, und eine Veranstaltung hat so viele Rollen, wie sie braucht, jede mit eigenem Preis, eigenen Plätzen und
Altersgrenzen. Vier übliche Rollen stehen als **Vorlagen** bereit.

```
Veranstaltung „Visionssuche 2027“
 ├─ Visionssuchende   Teilnahme  · meldet sich selbst an · ab 18 · 450,00 · 12 Plätze · Mitgliederrabatt 20,00
 ├─ Unterstützende    Team       · meldet sich selbst an · ab 18 · 200,00 ·  6 Plätze
 └─ Team              Team       · nur das Team          ·          0,00
```

## Was eine Rolle hat

| Feld | Bedeutung |
|---|---|
| **Vorlage** (nur neue Rollen) | füllt Name, Art und *Anmeldung durch* einer üblichen Rolle aus: *Kind*, *Nachwuchs-Betreuung*, *Team*, *Gast*. Danach ist alles änderbar. Solange *Kinder und Erziehungsberechtigte verwenden* aus ist, werden *Kind* und *Nachwuchs-Betreuung* (Anmeldung durch die erziehungsberechtigte Person) nicht angeboten. |
| **Name** | frei, höchstens 100 Zeichen, innerhalb der Veranstaltung eindeutig (ohne Rücksicht auf Groß- und Kleinschreibung). Steht im Portal, auf der öffentlichen Seite, in Listen, Mails (`{{ registration.role }}`), Rechnungen und in der API. |
| **Art der Rolle** | *Teilnahme* oder *Team* – was Kasmin mit der Rolle macht, siehe unten. |
| **Plätze**, **Reserveplätze** | leer = unbegrenzt; die Warteliste beginnt, wenn die buchbaren Plätze (Plätze − Reserveplätze) vergeben sind. |
| **Neue Anmeldungen kommen auf die Warteliste** | niemand bekommt direkt einen Platz, das Team vergibt die Plätze ([Warteliste](events.md#warteliste)). |
| **Mindest- und Höchstalter** | zum Beginn der Veranstaltung oder zu ihrem Stichtag. |
| **Anmeldung durch** | *Erziehungsberechtigte* (Kinder), *Person selbst* (Erwachsene melden sich selbst an) oder *Nur Team*. Solange *Kinder und Erziehungsberechtigte verwenden* aus ist, nur *Person selbst* und *Nur Team*. Vorgeschlagen nach der Art: Teilnehmende melden ihre Erziehungsberechtigten an (ohne Kinder: sie selbst), Personen des Teams nur das Team. REST und MCP nehmen dasselbe, wenn `registered_by` fehlt. |
| **Preis**, **Mitgliederrabatt** | der Preis der Rolle ([Rechnungen](invoices.md)); der Mitgliederrabatt gilt für Mitglieder mit einer unbefristeten Mitgliedschaft ([Rechnungen → Mitgliederrabatt](invoices.md#mitgliederrabatt)). |
| **Fragen** | das Formular mit den Fragen bei der Anmeldung, je Rolle. |
| **Mitgliedschaft für die Dauer** | wer am ersten Tag kein Mitglied ist, wird für die Dauer der Veranstaltung Mitglied dieser Art ([Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md)). |

Die Reihenfolge der Rollen im Formular ist überall die Reihenfolge (zum Ändern die Rollen verschieben). Eine Rolle mit
Anmeldungen lässt sich nicht entfernen – der Knopf zum Löschen fehlt, und die API lehnt es ab.

## Die Arten: was davon abhängt

Die **Art** entscheidet, egal wie die Rolle heißt. Die Nachwuchs-Betreuung zum Beispiel ist *Team*:

| | Teilnahme | Team |
|---|:-:|:-:|
| Zugriff auf die Veranstaltung mit einer Rolle für *Nur eigene Veranstaltungen* ([Rollen](roles.md)) | – | ✓ |
| Bei Einteilungen zuerst verteilt (eine Person je Gruppe vor einer zweiten) | – | ✓ |
| Statistik: die Vorauswahl *Alle Rollen der Art Teilnahme* | ✓ | – |

Weitere Eigenschaften einer Rolle entscheiden den Rest:

- **Geschwisterermäßigung** und wer standardmäßig in Gruppen, Zimmer und Dienste eingeteilt wird – *Anmeldung durch*: wen
  Erziehungsberechtigte anmelden, Kinder und z. B. die Nachwuchs-Betreuung. Bei einer Veranstaltung für Erwachsene werden die
  Teilnehmenden eingeteilt.
- **Wer zahlt** – *Anmeldung durch*: Wer von Erziehungsberechtigten angemeldet wird und minderjährig ist, für den zahlt seine
  erziehungsberechtigte Person; alle anderen zahlen selbst ([Kinder und ihre erziehungsberechtigte Person](families.md)).
- **Bus** – ohne Geburtsdatum zählt als minderjährig, wer von Erziehungsberechtigten angemeldet wird.
- **Warteliste**, **Reserveplätze**, **Fragen** und **Preise nach Alter oder Datum** gehören zu einer Rolle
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

Das verwenden die Automation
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

## REST-API und MCP

- Eine Veranstaltung (`GET /events/{id}`, `GET /event-templates`) zeigt ihre Rollen mit `id`, `name`, `kind` (`participant`,
  `team`), `capacity`, `reserve_places`, `occupied`, `bookable_left`, `waitlist`, `min_age`, `max_age`,
  `price`, `member_discount`, `member_discount_percent`, `registered_by`, `waitlist_first`, `direct_left`,
  `registration_form` und `event_membership_type`.
- `POST /events` und `PATCH /events/{id}` nehmen `roles` wie das Formular: Ein Eintrag mit `id` ändert diese Rolle (auch ihren
  Namen), ein Eintrag mit `name` ändert die Rolle mit diesem Namen oder legt sie an; nicht genannte Rollen werden entfernt (422,
wenn sie Anmeldungen haben). Zwei Rollen mit einem Namen, eine unbekannte `id`
  oder eine neue Rolle ohne Namen ergeben 422.
- Überall sonst wird eine Rolle mit ihrer **ID oder ihrem genauen Namen** innerhalb der Veranstaltung angegeben – `role` bei
  Anmeldungen, Angeboten, freigegebenen Reserveplätzen, Preisen (`prices.*.role`, auch eine Rolle derselben Anfrage),
  Listen, Einteilungen (`options.roles`) und der Statistik (dort auch `participants` und `all`). Teilnahmen, Preise,
  Einteilungen, öffentliche Formulare und das Dashboard antworten mit `role` (dem Namen) und `role_id`.
- Automationen (`trigger_config.roles`, `config.role`, `config.next_role`, `config.target.roles`) und Gruppen (`filter.roles` einer
  Gruppe einer Veranstaltung – dort die Rollen ihrer Veranstaltung –, die Regel `events`) nehmen Rollen mit ihrem genauen
Namen und antworten mit Namen.
- MCP: dieselben Felder in `create_event`, `update_event`, `register_participant`, `offer_places`, `release_reserve_places`,
  `list_participants`, `get_event_list`, `create_division`, `get_statistics` und
  `get_age_group_members`.
- Auch Webhooks (`participation.*`) nennen die Rolle mit ihrem Namen.
