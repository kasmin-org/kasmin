# Aus Webling übernehmen

Kasmin liest die Mitglieder eines Webling-Kontos und ihre Mitgliedergruppen direkt über die Webling-API – kein Export, keine
Datei. Der Import ist derselbe wie für eine Datei ([Import-Assistent](../admin/import.md#import-assistent)): Probelauf,
Familienvorschläge, wiederholbar, zurückrollbar. Andere Wege: [Datenmigration / Import](overview.md).

```text
Webling (Ihr Konto)                            Kasmin
───────────────────────                        ──────────────────────────────────────────────
Mitglieder ─── API-Schlüssel (nur Lesen) ────► Assistent: Felder zuordnen ─► Probelauf ─► Import
Mitgliedergruppen                               Quelle „webling“, source_id = Webling-Mitgliedsnummer (ID)
        ▲                                                     │
        └──────────── es wird nie etwas zurückgeschrieben ────┘
```

## Schritt für Schritt im Assistenten

1. **API-Schlüssel in Webling**: Legen Sie in Webling einen API-Schlüssel **nur mit Leserecht** an (in Webling unter
   *Administration → API*). Mehr braucht Kasmin nicht, und ein Schlüssel, der nur lesen kann, kann Ihre Webling-Daten nicht
   ändern, auch wenn er in falsche Hände gerät. Kasmin **speichert** den Schlüssel **nicht**: Er wird für dieses eine Einlesen
   verwendet und ist danach weg (mitkopierte Leerzeichen und Zeilenumbrüche entfernt Kasmin seit 0.62).
2. *Personen → Personen importieren*, Quelle **Webling**: die Adresse Ihres Kontos (`https://<ihre-organisation>.webling.eu`)
   und der Schlüssel. *Einlesen* lädt die Mitglieder und ihre Gruppen und behält sie höchstens eine Stunde, während Sie im
   Assistenten arbeiten.
3. **Felder zuordnen**: Die Standardfelder von Webling (*Vorname*, *Name*, *Geburtstag*, *Geschlecht*, *E-Mail*, *Mobile*,
   *Strasse*, *PLZ*, *Ort*) werden von selbst zugeordnet; Felder, die Ihre Organisation in Webling angelegt hat (z. B.
   *Erziehungsberechtigte 1*, *Mitgliedsnummer*), ordnen Sie von Hand zu – den Importfeldern oder
   [Stammdatenfeldern](../admin/import.md#stammdatenfelder).
4. **Probelauf**: pro Mitglied *anlegen*, *aktualisieren* oder *Fehler*, dazu die Familienvorschläge; dann **Importieren**.

**Werte** werden übernommen, wie Webling sie hat – ein Geschlecht `w` bleibt `w`, ein Datum in einem anderen Format wird mit
einer Meldung abgelehnt. Eine Tabelle zum Übersetzen von Werten gibt es im Assistenten nicht: Ändern Sie sie in Webling, oder
gehen Sie den Weg über einen [KI-Assistenten](with-ai.md), der sie übersetzen kann.

## Gruppen

Die Mitgliedergruppen von Webling werden in Kasmin zu **Gruppen von Hand** mit denselben Namen; eine Gruppe, die es noch nicht
gibt, wird angelegt. Ein Mitglied in drei Webling-Gruppen ist in Kasmin in den drei Gruppen.

**Eine Webling-Gruppe mit dem Namen einer Regelgruppe** (einer Gruppe *nach Regeln* oder der *Teilnehmenden einer
Veranstaltung* in Kasmin) wird für dieses Mitglied **übersprungen**, mit einem Hinweis in der Zeile, und das Mitglied wird
trotzdem importiert oder aktualisiert (93B, ab 0.65) – die Spalte der Gruppen lässt sich aus einem Webling-Import nicht
herausnehmen. Beispiel: Webling-Gruppe *Junioren*, in Kasmin ist *Junioren* eine Gruppe nach Regeln (*Alter unter 14*):

```text
 Mitglied 201  Ivo Lake, Gruppen „Küchenteam, Junioren“
   → importiert, in „Küchenteam“; Hinweis: Webling group "Junioren" skipped: in Kasmin it is a group with rules (by rules),
     its members are calculated – the person is imported without it
```

Ob Ivo danach in *Junioren* ist, hängt von den Regeln der Gruppe ab. Eine Datei oder die REST-API lehnen eine solche Zeile
stattdessen ab ([Regelgruppen in der Spalte groups](../admin/import.md#regelgruppen-in-der-spalte-groups)).

## Erneut importieren aktualisiert

Jedes Mitglied behält seine Webling-ID als `source_id`, mit der Quelle `webling`. Ein erneuter Import – in der nächsten Woche,
am Tag vor dem Umstieg – **aktualisiert** die Personen, die sich in Webling geändert haben, und legt die neuen an; niemand wird
verdoppelt. Eine in Webling gelöschte Person bleibt in Kasmin (ein Import löscht nie). Beispiel: 300 Mitglieder im März
importiert; im April 4 neue Mitglieder und 6 geänderte Adressen → der Probelauf sagt *anlegen 4, aktualisieren 296* (auch
unveränderte Personen zählen als *aktualisieren*), und der Import ändert die 6 Adressen.

Ein KI-Assistent oder ein Skript kann dieselben Personen später ergänzen: Zeilen mit der Quelle `webling` und der Webling-ID als
`source_id` aktualisieren sie (z. B. mit den früheren Teilnahmen aus einer Excel-Datei, siehe [KI-Assistent](with-ai.md)).

## Nur in eine Richtung, nur von Hand

- **Nur Webling → Kasmin.** Kasmin schreibt nie in Webling. Was nach dem Import in Kasmin geändert wird, bleibt in Kasmin; ein
  späterer Import aus Webling überschreibt die Felder, die er mitbringt (ein nur in Kasmin korrigierter Name kommt aus Webling
  zurück) – korrigieren Sie Daten während der Parallelphase in Webling.
- **Nur von Hand gestartet.** Es gibt keinen automatischen Abgleich: Jeden Import startet eine Person im Assistenten (oder auf
  der Kommandozeile). So steht vor jeder Änderung der Probelauf.

## Kommandozeile

Nur für alle mit Shell-Zugang – der Assistent macht dasselbe:

```sh
KASMIN_WEBLING_KEY=… php artisan kasmin:import:people --webling=https://example.webling.eu [--mapping=fields.json] [--import]
```

Ohne `--import` zeigt der Befehl nur den Probelauf. `fields.json` ordnet Kasmin-Felder den Feldern in Webling zu, z. B.
`{"first_name": "Vorname", "last_name": "Name", "guardian1_name": "Erziehungsberechtigte/r 1", "field:member_number": "Mitgliedsnummer"}`.

## Grenzen

- Nur Mitglieder und Mitgliedergruppen: keine Dokumente, keine Rechnungen oder Zahlungen aus Webling (für alte Rechnungen siehe
  [Rechnungen aus dem bisherigen System](../admin/import.md#rechnungen-aus-dem-bisherigen-system)), keine Buchhaltung.
- Höchstens 5.000 Mitglieder pro Einlesen.
- Keine Übersetzung von Werten im Assistenten (oben).
- Gesundheits- und Sicherheitsdaten werden nicht importiert.
