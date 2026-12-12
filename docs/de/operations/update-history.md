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

Der Bericht kann Namen von Personen enthalten. Die Seite *Updates* ist nur für Administrator:innen (Rolle *Administrator*),
der Verlauf ebenso:

- REST `GET /system/updates` (`audit:read`; jedes Token gehört einer Administratorin oder einem Administrator), das neueste
  zuerst, `limit` 1–500 (100);
- MCP `list_update_history` reicht es durch.

## Grenzen

- Updates vor N7 stehen nicht im Verlauf; er beginnt mit dem Update, das N7 bringt (es ist sein erster Eintrag).
- Scheitert die Migration, die die Tabelle anlegt, lässt sich dieses Update nicht festhalten; das nächste schon.
