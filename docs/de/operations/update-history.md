# Update-Verlauf

> English version: [docs/operations/update-history.md](../../operations/update-history.md).

Seit N7 hält Kasmin jedes Update einer Installation mit seinem Bericht fest. Die Kurzfassung steht unter
[Updates](../admin/upgrading.md#update-verlauf).

## Eine Stelle, die ihn schreibt

Jeder Weg zu einem Update endet in `kasmin:upgrade`; deshalb schreibt dieser Befehl den Eintrag – nach den Migrationen oder
wenn er abbricht:

```text
  automatisches Update   Cronjob → Dateien ersetzt → Abschluss → kasmin:upgrade        Art: automatic
  Update in Kasmin       Seite oder Hook einer Pipeline → Abschluss → kasmin:upgrade    Art: self_update
  Dateien von Hand       Upgrade-Seite nach der Anmeldung oder kasmin:upgrade in der Shell   Art: manual
```

Ein Eintrag enthält `from_version` (die Version der Datenbank; leer, wenn unbekannt), `to_version`, `kind`, `status` (`done`
oder `failed`), `started_at` (Beginn eines automatischen Updates oder eines Updates in Kasmin), `finished_at` und die Zeilen
des Berichts in der Sprache der Installation: den Namen der Sicherungsdatei (nicht ihren Pfad), *Database is at version …*, was
die Migrationen an den Daten geändert haben (z. B. wie viele Werte gekürzt wurden oder welche Personen jetzt dieselbe Adresse
haben) und was sich in `.env` geändert hat. Ein weiterer Lauf von `kasmin:upgrade` ohne Änderung schreibt nichts. Ein
fehlgeschlagenes Update wird nur mit der Art des Fehlers geschrieben – ein Fehler der Datenbank kann Werte zitieren; das Log
hat die Einzelheiten. Die Änderungen der Versionen dazwischen werden nicht gespeichert: Die Seite liest sie aus `CHANGELOG.md`
der installierten Version.

Die Tabelle `update_history` wird nie aufgeräumt; ein Eintrag hat einige hundert Bytes, ein wöchentliches Update füllt ein paar
Kilobyte im Jahr.

## Wer ihn sieht

Der Bericht kann Namen von Personen enthalten (siehe [Eine Person anonymisieren](#eine-person-anonymisieren)). Die Seite *Updates* ist nur für Administrator:innen (Rolle *Administrator*),
der Verlauf ebenso:

- REST `GET /system/updates` (`audit:read`; jedes Token gehört einer Administratorin oder einem Administrator), das neueste
  zuerst, `limit` 1–500 (100);
- MCP `list_update_history` reicht es durch.

## Eine Person anonymisieren

Seit N8 bereinigt das Anonymisieren einer Person (Seite, REST, MCP: `Privacy::anonymise()`) auch die gespeicherten Berichte:
Jede Nennung der Person wird zu *Anonymisiert #&lt;id&gt;*, in allen Einträgen, in einem Schritt mit dem Anonymisieren.

| Was ersetzt wird | Beispiel im Bericht | Wird zu |
|---|---|---|
| ein Name mit der Nummer der Person, auch eine ältere Schreibweise | `Zoë Quil (#4)` | `Anonymisiert #4` |
| der aktuelle ganze Name, in jeder Groß-/Kleinschreibung | `ZOE QUILL` | `Anonymisiert #4` |
| jede E-Mail-Adresse der Person, in jeder Groß-/Kleinschreibung, als ganze Adresse | `Zoe.Quill@example.org` | `Anonymisiert #4` |

Was bleibt, damit keine Daten anderer berührt werden:

- der Name einer anderen Person, auch einer gleichnamigen: `Zoe Quill (#9)` bleibt (ein Name mit einer anderen Nummer ist
  nicht die Person);
- eine Adresse nur als Ganzes: `xzoe.quill@example.org` oder `zoe.quill@example.org.at` bleiben;
- eine Adresse, die eine andere Person in anderer Schreibweise hat (der Bericht *E-Mail-Adressen in Kleinbuchstaben* nennt
  genau solche): Sie ist auch die Adresse der anderen Person; der Name der anonymisierten Person daneben verschwindet;
- `#4` ohne Namen (z. B. *Personen: #4, #9*) – eine Nummer nennt niemanden mehr, sobald die Person anonymisiert ist.

Postanschriften oder Telefonnummern stehen in den Berichten nicht, davon ist nichts zu ersetzen.

## Grenzen

- Updates vor N7 stehen nicht im Verlauf; er beginnt mit dem Update, das N7 bringt (es ist sein erster Eintrag).
- Scheitert die Migration, die die Tabelle anlegt, lässt sich dieses Update nicht festhalten; das nächste schon.
