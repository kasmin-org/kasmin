# Formulare der Verwaltung – technische Details

> English version: [docs/operations/admin-forms.md](../../operations/admin-forms.md).

Wie die Formulare der Verwaltung Eingaben prüfen, Datumsfelder zeigen und Einträge benennen, und warum. Die öffentlichen
Formulare und das Portal haben eine eigene Seite:
[Öffentliche Formulare und Portal](public-forms.md).

## Meldungen am Feld

Früher prüfte der Browser ein Formular, bevor Kasmin es sah: Ein leeres Pflichtfeld zeigte die Blase des Browsers – in der
Sprache des Browsers, nur für das erste Feld und nur ein paar Sekunden. Jetzt hat jedes Formular der Verwaltung `novalidate`
(`resources/views/filament/no-browser-validation.blade.php`, ein Render-Hook am Ende der Seite). Kasmin prüft auf dem Server
und zeigt **jede** Meldung sofort unter ihrem Feld; sie bleibt, bis der Wert stimmt.

- Livewire setzt die Attribute eines Formulars neu, wenn es die Seite aktualisiert; ein `MutationObserver` gibt jedem neuen
  oder geänderten Formular wieder `novalidate`.
- Ohne JavaScript funktioniert die Verwaltung gar nicht (ein Hinweis deckt sie ab), einen Fall ohne die Prüfungen von Kasmin
  gibt es also nicht.

## Prüfung beim Verlassen des Feldes

| Feld | Regel |
|---|---|
| E-Mail-Adresse | Laravels `email` und `EmailWithDomain` – eine Domain mit Punkt (*eva@x* wird abgelehnt), wie in den öffentlichen Formularen |
| Mobilnummer | die Regel der Kontaktdaten (`ContactDetails::mobileRules()`) |
| PLZ | Buchstaben, Ziffern, Leerzeichen und Bindestriche |
| Geburtsdatum | ein Datum, das nicht in der Zukunft liegt |

`App\Filament\Support\CheckOnBlur` macht ein Feld `live(onBlur: true)` und prüft beim Verlassen nur dieses Feld auf dem Server
(`validateOnly`). Ein falscher Wert hat sofort seine Meldung; sie verschwindet, sobald der Wert stimmt. Speichern prüft alle
Felder noch einmal. Eine Anfrage je verlassenem Feld – nur für diese Felder, nicht für jedes Feld eines Formulars.

## Datumsfelder

Jedes Datum in Kasmin wird **getippt oder ausgewählt** – in der Verwaltung, im Portal und in den öffentlichen Formularen. Der
Knopf im Feld öffnet den Kalender des Geräts.

| Getippt | Kasmin versteht |
|---|---|
| `18.12.2026`, `18.12.26`, `18/12/2026`, `18-12-2026`, `18 12 2026` | 18. Dezember 2026 |
| `18122026`, `181226` | 18. Dezember 2026 |
| `2026-12-18` | 18. Dezember 2026 |
| `3.5.48` als Geburtsdatum | 3. Mai 1948 – nie in der Zukunft |
| `3.5.48` in jedem anderen Feld | 3. Mai 2048 |

- Der Tag steht immer zuerst, auch auf Englisch: `12/18/2026` ist kein Datum. Uhrzeiten: `14:30`, `14.30`, `1430`, `930` oder `14`.
- Beim Verlassen des Feldes erscheint das Datum in der Schreibweise der Sprache. Ein Text, der kein Datum ist, bleibt stehen, wie
  Sie ihn getippt haben, mit einer Meldung am Feld; gespeichert wird er nie.
- Auf einer Seite ohne Formular (Berichte, Statistik) bleibt das letzte Datum, bis das neue stimmt.
- Portal und öffentliche Formulare gehen auch ohne JavaScript: Der Server versteht dieselben Schreibweisen.
- REST und MCP nehmen nur `2026-12-18`.

Für die Entwicklung: `DatePicker`, `DateTimePicker` und `TimePicker` werden wie gewohnt verwendet;
`App\Filament\Support\DateField` setzt für alle die Ansicht, die Regel und die Meldung. Ein Geburtsdatum ist
`DateField::birthDate()`. In Blade-Seiten: `<x-admin-date>` (Verwaltung) und `<x-date-input>` (Portal, öffentliche Formulare) mit
`DateText::merge()` im Controller. Browser (`resources/js/date-text.js`) und Server (`App\Support\Input\DateText`) werden mit
denselben Fällen getestet (`tests/Fixtures/date-texts.json`).

## Namen und Aufbau

- **Ganzer Name.** Eine Person heißt im Titel (*Julian Baumgartner bearbeiten*), in den Brotkrumen, in Dialogen und in der
  globalen Suche mit Vor- und Nachnamen (`PersonResource::getRecordTitle()`).
- **Ganze Breite.** Die Abschnitte des Personenformulars gehen wie *Notizen* über die ganze Breite; ab Tablet zweispaltig.
- **Keine Abkürzungen.** *Land* statt *Land (ISO)* (das Feld nimmt weiterhin den ISO-Code und den Namen, siehe
  [Kontaktdaten und Land](contact-details.md)); die Veranstaltungsliste sagt *Warteliste 26* statt *WL 26*.

## Knöpfe, Dialoge und leere Listen

| Wo | Vorher | Jetzt |
|---|---|---|
| Seite, die einen Eintrag anlegt | *Anlegen* | *Person anlegen*, *Veranstaltung anlegen* … (`NamedCreateButton`) |
| neue Aussendung | *Anlegen*, *Anlegen & weiteren Eintrag anlegen* | nur **Als Entwurf speichern** – gesendet wird erst nach der Vorschau |
| Sammelaktion *Mitgliedschaft beenden zum …* | Überschrift ohne Anzahl, *Bestätigen* | *Mitgliedschaft von 3 Personen beenden*, bis fünf Namen, **3 Mitgliedschaften beenden** |
| Seite der Veranstaltung | *Wiederholen* | **Als weitere Termine kopieren** – was es tut: weitere Termine als Kopien der Veranstaltung |
| leere Liste | graues *X* und *Keine Aussendungen* | ein neutrales Symbol für jede Liste; Aussendungen, Veranstaltungen und Personen sagen, wofür sie da sind, und bieten den ersten Eintrag an |
| Auswahlfelder von Aussendungen und Veranstaltungen | *Wählen Sie eine Option* | was eine leere Auswahl bedeutet (*Keine Gruppe*, *Alle Status*, *Mailvorlage wählen*) |

Der Text zum Empfängerkreis einer Aussendung ist ein Satz mit *Mehr* (die [technische Seite](mailings.md)); die Vorschau sagt
in Worten, wer die Aussendung bekommt.

## Entwürfe im Browser

Das Formular einer Veranstaltung und das einer Aussendung brauchen Zeit. Die Warnung vor dem Verlassen der Seite half, aber
nicht, wenn die Sitzung ablief, der Browser abstürzte oder der Akku des Handys leer war. Jetzt
(`resources/views/filament/form-draft.blade.php`, `App\Filament\Support\FormDraft`):

```text
 Formular geändert, nicht gespeichert ──► alle 3 s: Entwurf in localStorage   (Schlüssel: Seite · Eintrag oder „new“ · Person)
 gespeichert                          ──► Entwurf entfernt
 Seite wieder geöffnet, Entwurf anders als das Formular ──► Leiste „Ungespeicherter Entwurf vom 13.12.2026, 20:15 in diesem Browser.“
                                                             [Wiederherstellen] ─► das Formular bekommt den Entwurf, noch zu speichern
                                                             [Verwerfen]        ─► Entwurf entfernt
```

- **Seiten:** Veranstaltung anlegen und bearbeiten, Aussendung anlegen und bearbeiten.
- **Nicht im Entwurf:** Dateien, die zum Hochladen gewählt sind (Bild und Dokumente einer Veranstaltung, Anhänge einer
  Aussendung) – ein Browser kann sie nicht aufbewahren.
- **Nur in diesem Browser:** Vor *Speichern* geht nichts an den Server; ein anderes Gerät oder ein anderer Browser sieht den
  Entwurf nicht. Der Schlüssel nennt die Person, damit zwei Personen an einem Computer nicht den Entwurf der anderen bekommen.
  Ein Entwurf bleibt, bis er gespeichert, wiederhergestellt oder verworfen ist – an einem gemeinsamen Computer verwerfen.
- Solange ein Entwurf angeboten wird, überschreibt das Formular ihn nicht.

## Die Seiten einer Veranstaltung

- **Unternavigation** (`EventResource::getRecordSubNavigation()`, oben): *Anmeldungen* (`EventRegistrations`, eine
  Ansichtsseite nur mit den Listen der Anmeldungen und der Warteliste, für alle, die die Veranstaltung öffnen dürfen),
  *Bearbeiten*, *Zeitplan*, *Gruppen, Zimmer, Dienste* und bei einem Termin einer Wiederholung *Wiederkehrende Termine*. Die
  Zeilenaktion *Anmeldungen* der Liste und das Dashboard führen dorthin. Eine eigene Übersichtsseite gibt es nicht: Die Kachel
  der Veranstaltung auf dem Dashboard ist die Übersicht.
- **Reiter** im Formular (`Tabs`, `persistTabInQueryString`): *Allgemein*, *Rollen und Plätze*, *Preise und Raten*.
  Filament öffnet den Reiter des ersten Felds mit Fehler. Der Schlüssel eines Reiters darf nicht so heißen wie eine Liste darin
  (`tab-roles`, nicht `roles`): Die Knöpfe der Liste würden sonst nicht gefunden.
- **Eingeklappt:** *Weitere Angaben* und jede gespeicherte Rolle und Rate (`EventForm::roleSummary()` und `installmentSummary()` als Titel).
- **Funktionen, die wenige Veranstaltungen brauchen** (`App\Filament\Support\MoreFunctions`, `FormFunction`): Ein Knopf fügt den Abschnitt mit
  seinen Feldern hinzu, Ausgefülltes ist immer sichtbar. Gespeichert wird darüber nichts. Solange eine Funktion nicht gezeigt wird,
  speichern versteckte Felder ihre leeren Werte, ohne die Regeln der Felder und nur für Berechtigte; so kann kein Fehler in einem Feld
  stehen, das niemand sieht.
- **Weitere Aktionen** (`ActionGroup`): Absagen, Findet doch statt, Löschen – auch *Löschen* einer Person.
