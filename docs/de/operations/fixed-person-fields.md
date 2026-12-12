# Feste Felder einer Person

> English version: [docs/operations/fixed-person-fields.md](../../operations/fixed-person-fields.md).

Seit N7 stehen die festen Felder einer Person – Vorname, Nachname, Geburtsdatum, Geschlecht, E-Mail-Adresse, Mobilnummer,
Adresse und Land – auf der Seite der Stammdatenfelder, in einer Reihenfolge mit ihnen. Diese Seite erklärt, wie das
funktioniert, welche Regeln sichern, was Kasmin braucht, und die Grenzen. Die Kurzfassung steht unter
[Stammdatenfelder](../admin/person-fields.md#feste-felder-von-kasmin).

## Wie es gespeichert ist

Jedes feste Feld ist eine Zeile der Tabelle `person_fields` mit dem Typ `core` und dem Schlüssel `core:<feld>`
(`core:birth_date`). Seine Werte bleiben, wo sie immer waren (Spalten von `people` und die Kontaktdaten). Das Modell der
Stammdatenfelder lässt diese Zeilen mit einem globalen Scope weg; nichts, was mit Stammdatenfeldern arbeitet, sieht sie: Werte,
Personenliste, Exporte, Platzhalter in Mails, Filter, Formulare, Gruppen mit Regeln und die REST-Endpunkte `/person-fields`.
Nur die Seite der Felder (`PersonFieldResource`) und `App\Support\People\CoreFields` lesen sie.

| Spalte | Bedeutung für ein festes Feld |
|---|---|
| `name` | eigener Name; leer = Standardname in der Sprache der Installation |
| `sort`, `section_id` | Platz in der gemeinsamen Reihenfolge und Feldgruppe (Überschrift) |
| `active` | in der Verwaltung angezeigt (Personenformular und Ansicht) |
| `portal` | `visible` oder `hidden`: ob das Portal danach fragt |
| `required` | Pflicht, wo es angezeigt wird |

Das Update schreibt die acht Zeilen einmal, in der Reihenfolge des bisherigen Formulars und mit allem wie bisher (überall
angezeigt, nur die Namen Pflicht); eigene Felder behalten ihre Reihenfolge dahinter (ihr `sort` + 100). Ein neues eigenes Feld
kommt ans Ende.

## Die Regeln

`CoreFields::guard()` läuft bei jedem Speichern eines festen Felds – Dialog, Schalter der Liste, REST und MCP gleich:

```text
  first_name, last_name   immer angezeigt (Verwaltung und Portal), immer Pflicht
  email                   immer angezeigt (die Anmeldung), nie Pflicht (Kinder haben oft keine)
  required                verlangt, dass das Feld irgendwo angezeigt wird (Verwaltung oder Portal)
  type                    bleibt "core"; ein festes Feld wird nie gelöscht
```

Pflicht gilt nur, wo das Feld angezeigt wird: Ein Geburtsdatum, das Pflicht, aber im Portal ausgeblendet ist, ist im
Personenformular Pflicht und wird im Portal nicht gefragt. So hinterlässt Ausblenden nie ein Formular, das sich nicht absenden
lässt.

Ein Feld auszublenden, das Kasmin verwendet, geht – nach einer Frage, die nennt, was dann nicht mehr geht:

| Feld | Wofür | Ausgeblendet |
|---|---|---|
| Geburtsdatum | Altersgrenzen, Altersgruppen, Kinder und Erwachsene | eine Person ohne Geburtsdatum kann sich nicht für eine Rolle mit Altersgrenze anmelden |
| Geschlecht | Zimmer, Gruppen, Statistik; Pflicht beim Anlegen eines Kindes im Portal | fehlt für Zimmer und Statistik |
| Mobilnummer | Notfall- und Teilnehmendenlisten | fehlt in diesen Listen |
| Adresse | Briefe statt Mails, Rechnungen, Etiketten | keine Briefe, Rechnungen ohne Anschrift |
| Land | Adressen im Ausland | jede Adresse gilt als Inland |

## Wo es gilt

- **Personenformular:** feste und eigene Felder in der einen Reihenfolge – zuerst die ohne Feldgruppe unter *Person*, dann
  jede Feldgruppe. Ein für die Verwaltung ausgeblendetes Feld fehlt im Formular; sein Wert bleibt beim Speichern, wie er ist.
- **Ansicht einer Person:** die Namen; ausgeblendete Felder fehlen.
- **Portal:** eigene Daten (E-Mail, Mobilnummer, Adresse in ihrer Reihenfolge), Kind anlegen (Vor- und Nachname,
  Geburtsdatum, Geschlecht) und die Seite eines Kindes. Was das Portal nicht zeigt, fragt es nicht und übernimmt es nicht aus
  einer Anfrage (der Server antwortet bei ausgeblendeter Mobilnummer oder Adresse mit 404 und ignoriert Geburtsdatum und
  Geschlecht eines neuen Kindes). Ein dort angezeigtes Geburtsdatum oder Geschlecht bleibt beim neuen Kind Pflicht, wie bisher.
  Die Stammdatenfelder des Portals folgen nach den festen, in ihrer eigenen Reihenfolge.
- **REST und MCP:** `GET /person-core-fields` (`people:read`) und `PATCH /person-core-fields/{key}` (`settings:write`) mit
  `name`, `sort`, `section`, `shown_in_admin`, `portal`, `required`; MCP `list_person_core_fields` und
  `update_person_core_field` reichen sie durch. `PATCH /people/{id}` lehnt ab, ein Pflichtfeld zu leeren (422). Werte bleiben
  über REST lesbar und schreibbar, egal was ausgeblendet ist: Eine Anbindung verliert keine Daten, weil ein Feld auf einer
  Seite fehlt.

## Rechte

Die Seite ist für Rollen mit dem Recht, Einstellungen zu ändern, wie bei den Stammdatenfeldern. Änderungen an einem festen
Feld stehen im Audit-Log (Modell der Felder). Das Portal zeigt einer Person nur die eigenen Daten und die ihrer Kinder, wie
bisher.

## Grenzen

- Listen, Exporte, Import, öffentliche Formulare und Statistik folgen den Namen und dem Ausblenden der festen Felder nicht;
  sie behalten ihre Spalten.
- Die Adresse ist ein Feld (Straße, PLZ und Ort zusammen); das Land ist ein eigenes Feld und wird im Portal nur zusammen mit
  der Adresse gefragt.
- Im Portal folgen die Stammdatenfelder nach den festen; die Reihenfolge gilt jeweils innerhalb.
