<?php

return [
    'title' => 'Personen importieren', 'batch' => 'Import', 'batches' => 'Importe',
    'step_source' => '1. Quelle', 'step_mapping' => '2. Felder zuordnen',
    'mapping_hint' => 'Für jedes Kasmin-Feld die Spalte (oder das Webling-Feld) wählen, aus der es kommt. Leer lassen, was nicht importiert wird. Gesundheitsdaten werden hier nicht importiert.',
    'source_type' => 'Quelle', 'type_file' => 'CSV- oder Excel-Datei', 'locale' => 'Sprache neuer Personen',
    'source' => 'Name der Quelle', 'source_hint' => 'Kleinbuchstaben, z. B. alte-liste. Ein erneuter Import derselben Quelle aktualisiert statt zu verdoppeln (braucht eine Spalte source_id).',
    'file' => 'Datei (erste Zeile: Spaltennamen)', 'webling_url' => 'Webling-Adresse', 'webling_key' => 'Webling-API-Schlüssel',
    'webling_key_hint' => 'Ein API-Schlüssel mit Leserecht. Er wird nur für diesen Import verwendet und nicht gespeichert.',
    'read' => 'Quelle einlesen', 'preview' => 'Probelauf', 'import' => 'Importieren', 'need_file' => 'Datei und Namen der Quelle wählen.',
    'read_failed' => 'Die Quelle konnte nicht gelesen werden', 'read_done' => ':count Datensätze gelesen – Feldzuordnung prüfen, dann Probelauf starten.',
    'confirm' => 'Jetzt importieren? :create neu, :update aktualisiert. Der Import kann zurückgerollt werden, solange danach nichts geändert wird.',
    'imported' => 'Import :batch: :created neu, :updated aktualisiert, :skipped übersprungen.',
    'result' => 'Ergebnis', 'summary' => ':create neu, :update aktualisiert, :error mit Fehlern (übersprungen).',
    'action' => 'Aktion', 'name' => 'Name', 'messages' => 'Hinweise', 'actions' => ['create' => 'neu', 'update' => 'aktualisieren', 'error' => 'Fehler'],
    'families' => 'Familien', 'families_hint' => 'Zeilen einer Familie teilen sich ihre erziehungsberechtigte Person. Hoch: gleiche E-Mail oder Telefonnummer – die Erziehungsberechtigten werden als dieselben Personen erkannt. Mittel: nur gleiche Namen der Erziehungsberechtigten oder gleiche Adresse – bitte selbst prüfen (zum Zusammenführen eine Spalte „family“ ergänzen). Familien selbst werden nicht gespeichert: Eine erziehungsberechtigte Person und ihre Kinder sind eine Familie. Ein Kind bekommt eine erziehungsberechtigte Person (die erste der Zeile); eine zweite wird Notfallkontakt des Kindes.',
    'confidence' => ['high' => 'hoch', 'medium' => 'mittel'], 'rows' => 'Zeilen', 'no_families' => 'Keine Familien gefunden.',
    'time' => 'Zeit', 'by' => 'Durch', 'by_api' => 'API', 'status' => 'Status', 'statuses' => ['imported' => 'Importiert', 'rolled_back' => 'Zurückgerollt', 'running' => 'Läuft', 'failed' => 'Fehlgeschlagen'],
    'stats' => ':created neu, :updated aktualisiert, :skipped übersprungen', 'rollback' => 'Zurückrollen',
    'rollback_hint' => 'Löscht, was dieser Import angelegt hat, und stellt wieder her, was er geändert hat. Nicht möglich, wenn Datensätze danach geändert wurden.',
    'rolled_back' => 'Import zurückgerollt.',
    'custom_fields' => 'Stammdatenfelder', 'custom_fields_hint' => 'Spalten für die Stammdatenfelder, die Sie ändern dürfen. Eine leere Zelle lässt den Wert der Person, wie er ist; eine automatische Nummer aus der Datei wird so übernommen.',
    // 0.45: long imports in blocks
    'running_title' => 'Import läuft …',
    'running' => ':done von :rows Zeilen importiert.',
    'running_hint' => 'Ein langer Import arbeitet in Blöcken von wenigen Sekunden, damit keine Anfrage länger dauert, als Ihr Hosting erlaubt. Lassen Sie diese Seite offen, dann ist er schnell fertig; schließen Sie sie, macht der Cronjob im Hintergrund weiter (einige hundert Zeilen je Lauf), und die Liste der Importe zeigt, wie weit er ist.',
    'failed' => 'Import :batch ist nach :created neuen und :updated aktualisierten Personen mit einem Fehler stehen geblieben; das Importierte können Sie in der Liste der Importe zurückrollen.',
];
