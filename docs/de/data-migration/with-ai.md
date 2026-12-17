# Import mit einem KI-Assistenten

Der Umstieg von einem anderen Programm (einer Tabelle, Webling, einer anderen Vereinssoftware) ist vor allem Zuordnungsarbeit:
Welche Spalte ist welches Feld, wer ist für wen erziehungsberechtigt, welche Zeilen sind doppelt, welche Werte müssen übersetzt
werden. Ein KI-Assistent, der über **MCP** mit Kasmin verbunden ist (oder ein Skript mit der REST-API), kann das meiste davon
erledigen: Ihre Dateien lesen, zuordnen, Probeläufe starten, Ihnen das Ergebnis erklären – und erst importieren, nachdem Sie
zugestimmt haben. Kasmin selbst entscheidet für einen KI-Assistenten nichts anders: derselbe Import, dieselben Prüfungen,
dasselbe Zurückrollen wie im [Import-Assistenten](../admin/import.md) (alle Wege: [Datenmigration / Import](overview.md)).

## Zuerst die eigene Datenschutzerklärung beachten

Ein Umstieg gibt personenbezogene Daten an den KI-Dienst weiter. Prüfen Sie, bevor Sie beginnen:

- [ ] **Rechtsgrundlage und Datenschutzerklärung**: Erlaubt Ihre Datenschutzerklärung, Mitgliederdaten mit diesem KI-Dienst
      zu verarbeiten (Anbieter, Land, Zweck)? Wenn nicht, passen Sie sie zuerst an oder steigen Sie ohne KI um.
- [ ] **Vertrag zur Auftragsverarbeitung** mit dem KI-Anbieter (in der EU: Art. 28 DSGVO), und der Anbieter verwendet
      Ihre Daten nicht zum Trainieren.
- [ ] **Datenminimierung**: Exportieren Sie nur die Felder, die Sie übernehmen; lassen Sie weg, was Kasmin nicht braucht.
- [ ] **Gesundheits- und Sicherheitsdaten** (Allergien, Medikamente …) werden **nicht** an die KI weitergegeben, außer Ihre
      Organisation hat das ausdrücklich beschlossen. Importieren Sie sie getrennt (z. B. indem die Erziehungsberechtigten sie im
      Portal eintragen).
- [ ] **Einstellung** *KI-Verarbeitung erlaubt* in Kasmin: „Nicht vertrauliche Daten“ für einen gewöhnlichen Umstieg.
- [ ] **Token** für den Assistenten: MCP eingeschaltet, nur `people:read`, `events:read`, `import:write` (und was Sie
      wirklich brauchen), eine kurze Laufzeit; widerrufen Sie es nach dem Umstieg.
- [ ] Löschen Sie die Exportdateien und die Unterhaltung mit der KI, wenn Sie fertig sind, soweit Ihr Anbieter das erlaubt.

## Was Sie brauchen

1. **Ein API-Token für den Assistenten.** Wie Sie eines erstellen, die Berechtigungen und den Schalter *Darf von KI-Assistenten
   (MCP) verwendet werden*: [REST-API, MCP und Webhooks → API-Tokens](../admin/api.md#api-tokens). Für einen Import von
   Personen kreuzen Sie `import:write`, `people:read` und `events:read` an (um Namen, Gruppen und Veranstaltungen zu prüfen),
   schalten *Darf von KI-Assistenten (MCP) verwendet werden* ein und wählen eine Laufzeit von wenigen Tagen. Nicht nötig:
   Gesundheitsdaten, `people:write`, alles rund ums Geld.
2. **Die Einstellung** *Globale Einstellungen → KI-Assistenten → KI-Verarbeitung erlaubt*: „Nicht vertrauliche Daten“ (mit
   „Keine“ wird jedes Token für KI-Assistenten abgelehnt).
3. **Einen KI-Assistenten, der MCP spricht und Ihre Dateien lesen kann** – eine Desktop-App, die Dateien auf Ihrem Computer
   öffnen darf, oder ein Chat, an den Sie die Dateien anhängen. Fügen Sie Kasmin als entfernten MCP-Server hinzu: Adresse
   `https://your-kasmin.example/mcp`, Header `Authorization: Bearer kas_…` (das Token aus Schritt 1). Wo genau das eingetragen
   wird, hängt vom Assistenten ab; MCP selbst beschreibt [MCP für KI-Assistenten](../admin/api.md#mcp-für-ki-assistenten).
4. **Ihre Dateien**: CSV oder Excel (XLSX), auch mehrere Tabellen oder Blätter. Ein Assistent, der kein Excel lesen kann,
   bekommt jedes Blatt als CSV (UTF-8) gespeichert.

## Schritt für Schritt: lokale Dateien und Excel-Tabellen

```text
Ihre Dateien ──► KI-Assistent ──(MCP: import_preview)──► Kasmin: Probelauf, nichts geändert
                    │   ▲                                       │
                    │   └──────── Fehler, Familien ◄────────────┘
                    ▼
              Zuordnungstabelle + Liste der Probleme ──► Sie prüfen und entscheiden
                    │
                    ▼  „importieren“
              (MCP: import_people) ──► Kasmin: Import 17, angelegt 287, aktualisiert 0, abgelehnt 3
                    │
                    ▼  bei Bedarf: rollback_import 17
```

1. **Dateien vorbereiten**: eine Tabelle pro Art (Personen, frühere Teilnahmen). Entfernen Sie Spalten, die Kasmin nicht
   braucht. Behalten Sie eine Spalte mit einer festen ID des alten Systems (Mitgliedsnummer) – sie wird zur `source_id`, und ein
   späterer Import aktualisiert, statt zu verdoppeln.
2. **Verbinden** Sie den Assistenten (oben) und lassen Sie ihn `whoami` aufrufen: Es zeigt die Berechtigungen des Tokens –
   prüfen Sie, dass nur die aus Schritt 1 dabei sind.
3. **Geben Sie ihm die Dateien und die Beispiel-Anweisung unten.** Er liest die Spalten, ordnet sie den
   [Importfeldern](../admin/import.md#felder) zu, übersetzt Werte (Datum `03.04.2015` → `2015-04-03`, `w`/`m` →
   `female`/`male`, `Mama: Anna Huber` → `guardian1_first_name` + `guardian1_last_name`) und zeigt Ihnen die Zuordnung als
   Tabelle.
4. **Probelauf**: Er ruft `import_preview` mit einem gleichbleibenden Namen der Quelle (z. B. `old-list`) und den Zeilen auf.
   Kasmin antwortet für jede Zeile *anlegen*, *aktualisieren* oder *Fehler* mit dem Grund und mit Vorschlägen für Familien
   (*hoch*: dieselbe E-Mail-Adresse oder Telefonnummer; *mittel*: nur dieselben Namen oder dieselbe Adresse).
5. **Gemeinsam prüfen**: Lassen Sie ihn die Fehler und die Familienvorschläge mit *mittel* auflisten und Korrekturen vorschlagen
   (ein `family`-Schlüssel für Geschwister, ein korrigiertes Datum). Korrigieren Sie die Quelle oder lassen Sie ihn die Zeilen
   korrigieren; wiederholen Sie den Probelauf, bis er sauber ist.
6. **Importieren**: Erst nach Ihrem ausdrücklichen „importieren“ ruft er `import_people` auf. Ein langer Import antwortet mit
   *running*; er ruft `continue_import` auf, bis der Import *imported* ist (oder der Cron-Job ihn fertig macht).
7. **Prüfen** Sie einige Kinder in Kasmin: die erziehungsberechtigte Person (die zahlt), die Notfallkontakte, die Adresse, die
   Gruppen.
8. Wenn etwas schiefgegangen ist: `rollback_import` (oder *Personen → Importe → Zurückrollen*), korrigieren, noch einmal
   importieren.
9. Solange beide Systeme nebeneinander laufen, wiederholen Sie die Schritte 4–7 mit **demselben Namen der Quelle**; Zeilen
   werden aktualisiert, nicht verdoppelt.
10. Wenn Sie fertig sind: Widerrufen Sie das Token (*Administration → API-Tokens*), löschen Sie die Unterhaltung und die Dateien,
    soweit Ihr Anbieter das erlaubt.

## Beispiel-Anweisung

Kopieren Sie sie mit den Dateien in den Assistenten und passen Sie die Teile in spitzen Klammern an:

```text
Du hilfst mir, unsere Mitglieder nach Kasmin zu übernehmen. Kasmin ist als MCP-Server verbunden; verwende nur seine Tools.

Dateien: <mitglieder.xlsx> (Blatt „Mitglieder“), <ferienlager.csv> (frühere Ferienlager).

1. Ruf whoami auf und nenne mir die Berechtigungen des Tokens. Hat es mehr als import:write, people:read und events:read,
   hör auf.
2. Lies die Dateien. Ordne jede Spalte einem Importfeld von Kasmin zu (first_name, last_name, birth_date, gender, email,
   mobile, street, postal_code, city, guardian1_first_name, guardian1_last_name, guardian1_email, guardian1_mobile,
   guardian2_…, groups, membership_type, membership_start, participations, source_id). Verwende die Spalte <Mitgliedsnr.>
   als source_id. Zeig mir die Zuordnung als Tabelle: Spalte → Feld, mit drei Beispielwerten. Lass Spalten mit
   Gesundheitsdaten (Allergien, Medikamente, Ernährung) ganz weg – lies ihre Werte nicht einmal in die Zeilen ein.
3. Übersetze Werte: Datum nach JJJJ-MM-TT, Geschlecht w/m/d nach female/male/diverse, „Ja“/„Nein“ nach yes/no; teile
   volle Namen der Erziehungsberechtigten in Vor- und Nachname. Nenne jeden Wert, den du nicht übersetzen konntest.
4. Ruf import_preview mit der Quelle „<old-list>“ auf. Zeig mir: wie viele Zeilen angelegt, aktualisiert werden und
   Fehler haben; jeden Fehler mit Zeile, Name und Grund; jeden Familienvorschlag mit der Sicherheit „medium“.
5. Schlag Korrekturen vor, aber ändere nichts in Kasmin. Warte auf meine Antwort.
6. Erst wenn ich „importieren“ schreibe: Ruf import_people mit derselben Quelle und den korrigierten Zeilen auf, dann
   continue_import, bis der Import fertig ist, und nenne mir die Nummer des Imports und was angelegt, aktualisiert und
   abgelehnt wurde.
Ruf nie rollback_import oder ein anderes Tool auf, das Daten ändert, ohne mich vorher zu fragen.
```

## Weitere Beispiele für Anweisungen

- „Hier ist unsere Mitgliederliste als CSV. Ordne die Spalten den Importfeldern von Kasmin zu und zeig mir die Zuordnung als
  Tabelle. Importiere noch nichts.“
- „Führe import_preview mit der Quelle `old-list` aus. Nenne alle Zeilen mit Fehlern und alle Vorschläge für Familien mit der
  Sicherheit mittel, und sag mir, was du ändern würdest.“
- „Der Probelauf sieht gut aus – importiere mit import_people und nenne mir die Nummer des Imports.“
- „Rolle Import 12 zurück, wir haben die falsche Datei verwendet.“
- „Im Blatt *Ferienlager 2024* ist jede Zeile ein Kind mit dem Ferienlager, an dem es teilgenommen hat. Prüfe mit list_events, dass es die
  Veranstaltungen gibt, und bilde dann die Spalte participations (`<Titel>:child:attended`) für die Personen, die wir mit der
  Quelle `old-list` importiert haben.“

## Ohne KI: die REST-API

Ein Skript macht dasselbe über die REST-API, mit einem Token ohne den KI-Schalter (Berechtigung `import:write`):

```sh
curl -H "Authorization: Bearer kas_…" -H "Content-Type: application/json" \
  -d '{"source": "old-list", "rows": [{"source_id": "17", "first_name": "Kim", "last_name": "Huber",
       "birth_date": "2015-04-03", "guardian1_first_name": "Anna", "guardian1_last_name": "Huber",
       "guardian1_email": "anna.huber@example.org"}]}' \
  https://your-kasmin.example/api/v1/imports/people/preview
```

`POST /api/v1/imports/people` mit demselben Inhalt importiert; höchstens 5.000 Zeilen pro Anfrage. Details:
[REST-API → Import](../admin/api.md#import-einstellungen-und-audit-protokoll).

## Grenzen

- **Der Assistent bereitet vor, Kasmin entscheidet.** Alles, was ein Assistent schickt, durchläuft dieselben Prüfungen wie der
  Import-Assistent: Ein falsches Datum oder eine Regelgruppe lehnt die Zeile ab, ein Token ohne das Recht für ein
  Stammdatenfeld kann es nicht füllen. Was der Assistent falsch zuordnet (eine Spalte mit der Handynummer als `email`), kann
  Kasmin nicht wissen – prüfen Sie die Zuordnungstabelle.
- **Höchstens 5.000 Zeilen pro Aufruf**; größere Dateien teilt der Assistent auf (jeder Aufruf ist ein eigener Import, jeder
  lässt sich zurückrollen).
- **Keine Gesundheits- und Sicherheitsdaten** über den Import (auch nicht mit dem Schalter des Tokens).
- **Die Dateien gehen an den KI-Anbieter.** Deshalb die Prüfliste oben; ohne Vertrag verwenden Sie den
  [Import-Assistenten](../admin/import.md#import-assistent) – er liest die Datei nur in Kasmin.
- **Antworten eines Assistenten können falsch sein.** Kasmin zeigt die wahren Zahlen unter *Personen → Importe*; das Protokoll
  hält jeden Aufruf mit dem Token als Akteur fest (`mcp`).
