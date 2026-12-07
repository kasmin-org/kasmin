# Datenmigration / Import

Der Umstieg auf Kasmin aus einer Tabelle, aus Webling oder aus einer anderen Vereinssoftware heißt: Personen,
Erziehungsberechtigte, Gruppen, Mitgliedschaften und – wo gewünscht – alte Rechnungen übernehmen. Diese Rubrik bündelt alle
Wege dafür. Wählen Sie den Weg, der zu Ihrer Quelle passt; alle enden im selben Import von Kasmin, zuerst mit einem Probelauf
und danach mit der Möglichkeit, zurückzurollen.

| Weg | Quelle | Wo in Kasmin | Wer | Details |
|---|---|---|---|---|
| **Import-Assistent** | eine CSV- oder Excel-Datei (XLSX) mit einer Person pro Zeile | *Personen → Personen importieren* | wer Personen bearbeiten darf (*Personen: bearbeiten*) | [Import-Assistent](../admin/import.md#import-assistent), [Felder](../admin/import.md#felder) |
| **Webling** | Mitglieder und Mitgliedergruppen eines Webling-Kontos, über dessen API gelesen | *Personen → Personen importieren*, Quelle *Webling* | ebenso | [Aus Webling übernehmen](webling.md) |
| **Rechnungen aus dem bisherigen System** | eine Tabelle der Rechnungen, auf Wunsch ein ZIP mit ihren PDFs | *Buchhaltung → Rechnungen → Archiv → Rechnungen importieren* | Finanzen und Administration | [Rechnungen aus dem bisherigen System](../admin/import.md#rechnungen-aus-dem-bisherigen-system) |
| **KI-Assistent mit lokalen Dateien** | Ihre Dateien (CSV, Excel, mehrere Tabellen, Exporte anderer Programme), die ein KI-Assistent liest und zuordnet | MCP (`import_preview`, `import_people` …) | ein Token mit `import:write` | [Import mit einem KI-Assistenten](with-ai.md) |
| **REST-API** | Ihr eigenes Skript oder ein anderes Programm | `POST /api/v1/imports/people/preview`, `POST /api/v1/imports/people` | ein Token mit `import:write` | [REST-API → Import](../admin/api.md#import-einstellungen-und-audit-protokoll) |
| **Kommandozeile** (optional, nur mit Shell-Zugang) | eine Datei oder Webling | `php artisan kasmin:import:people` | wer den Server hat | [Webling → Kommandozeile](webling.md#kommandozeile) |

Jeder Weg funktioniert **in der Weboberfläche** oder über die API; die Kommandozeile ist nur eine Alternative für alle, die eine
Shell haben. Gesundheits- und Sicherheitsdaten (Allergien, Medikamente …) importiert keiner dieser Wege – die
Erziehungsberechtigten tragen sie im Portal ein.

## Welcher Weg passt

```text
Wo sind Ihre Daten jetzt?
   │
   ├── in Webling ─────────────────────────────────────► Webling (Assistent, Quelle „Webling“)
   │                                                       – keine Datei, nichts zu exportieren, wiederholbar
   │
   ├── in EINER Tabelle, eine Person pro Zeile,
   │   Spaltennamen in der ersten Zeile ──────────────► Import-Assistent (CSV/Excel)
   │
   ├── in mehreren Tabellen, anders aufgebaut,
   │   mit Werten zum Übersetzen (z. B. „w“/„m“, „3. Jän.“) ► KI-Assistent mit den Dateien (MCP)
   │                                                       – ordnet zu, bereinigt, erklärt; importiert erst nach Ihrem OK
   │
   ├── in einem anderen Programm mit Schnittstelle ───► REST-API (ein Skript) oder ein KI-Assistent
   │
   └── alte Rechnungen (zum Nachschlagen) ────────────► Rechnungsarchiv → Rechnungen importieren
```

Ein Beispiel: Ein Lagerverein führt seine Mitglieder in Webling und die Lageranmeldungen der letzten Jahre in einer
Excel-Datei mit einem Blatt pro Jahr. Er übernimmt die Mitglieder mit dem **Webling**-Import (Quelle `webling`), lässt dann
einen **KI-Assistenten** die Excel-Datei lesen und die früheren Teilnahmen derselben Personen importieren (die Veranstaltungen
dieser Jahre werden vorher angelegt; Zeilen mit der Webling-Nummer als `source_id` und der Quelle `webling` aktualisieren die
Personen, statt sie neu anzulegen) und importiert zuletzt die Rechnungen der letzten zwei Jahre ins **Rechnungsarchiv**.

## Was jeder Import von Personen gemeinsam hat

- **Zuerst ein Probelauf.** Der Assistent, `import_preview` (MCP) und `POST /imports/people/preview` zeigen für jede Zeile, ob
  sie angelegt, aktualisiert oder abgelehnt würde, mit dem Grund, und schlagen Familien vor – geändert wird noch nichts.
- **Wiederholbar.** Jede Zeile behält ihre Quelle (z. B. `webling`, `old-list`) und ihre ID in der Quelle (`source_id`).
  Derselbe Export, noch einmal importiert, aktualisiert die Personen, statt sie zu verdoppeln – das alte System kann also bis
  zum Umstieg nebenher laufen (z. B. ein Import pro Woche).
- **Zurückrollen.** Jeder Import ist ein Paket, das zurückgerollt werden kann (*Personen → Importe → Zurückrollen*, MCP
  `rollback_import`), solange danach nichts geändert wurde – es stellt die Werte wieder her, die die Personen vorher hatten.
- **Lange Importe in Blöcken.** 25 Zeilen pro Block, etwa 20 Sekunden pro Anfrage; die Seite, `continue_import` oder der
  Cron-Job machen weiter ([Lange Importe](../admin/import.md#lange-importe-arbeiten-in-blöcken-seit-045)). Immer nur ein
  Import von Personen zugleich.
- **Es gelten die Regeln der Verwaltung:** eine erziehungsberechtigte Person pro Kind, die Rechte für Stammdatenfelder, die
  Regelgruppen (in einer Datei abgelehnt, aus Webling mit Hinweis übersprungen), das Trimmen jeder Zelle.

## Ein Umstieg Schritt für Schritt

```text
1. vorbereiten   Quelle exportieren oder verbinden; festlegen, welche Felder Sie brauchen (Datenminimierung)
2. Probelauf     Assistent / import_preview: Fehler und Doppelte in der Quelle beheben, Familienschlüssel ergänzen
3. Import        ein Paket; einige Familien in Kasmin prüfen (erziehungsberechtigte Person, Notfallkontakte, Adresse)
4. parallel      wöchentlich mit derselben Quelle neu importieren – aktualisiert, keine Doppelten
5. Umstiegstag   letzter Import, danach neue Daten nur mehr in Kasmin; alte Rechnungen ins Archiv importieren
6. aufräumen     Token eines KI-Assistenten widerrufen, Exportdateien löschen
```

Bei 300 Mitgliedern und 2 Importen vor dem Umstieg sieht das typischerweise so aus: ein erster Probelauf mit 20 Fehlern
(Datumsangaben in einem anderen Format, zwei Zeilen pro Familie), in der Quelle innerhalb einer Stunde behoben; der Import der
300 Zeilen in etwa 15 Sekunden; die wöchentliche Wiederholung aktualisiert die 5 bis 10 Personen, die sich geändert haben.

## Grenzen

- **Nur Personen, in eine Richtung.** Die Importe übernehmen Personen, Erziehungsberechtigte, Gruppen, Mitgliedschaften und
  frühere Teilnahmen nach Kasmin; in die Quelle wird nichts zurückgeschrieben, und es gibt keinen Abgleich, der von selbst
  läuft.
- **Keine Gesundheits- und Sicherheitsdaten** über irgendeinen Import (absichtlich: sie sind vertraulich und brauchen die
  Bestätigung der Erziehungsberechtigten).
- **Alte Rechnungen sind im Rechnungsarchiv nur lesbar:** keine Mahnungen, keine Buchungen. Offene Beträge, die Sie noch
  einheben wollen, sind neue Rechnungen von Kasmin.
- **Keine Tabelle zum Übersetzen von Werten** im Assistenten: Werte werden übernommen, wie sie sind (z. B. das Geschlecht `w`).
  Übersetzen Sie sie vorher in der Quelle, oder lassen Sie das einen KI-Assistenten machen
  ([Import mit einem KI-Assistenten](with-ai.md)).
