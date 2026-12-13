# Formulare der Verwaltung – technische Details

> English version: [docs/operations/admin-forms.md](../../operations/admin-forms.md).

Wie die Formulare der Verwaltung Eingaben prüfen, Datumsfelder zeigen und Einträge benennen, und warum (GUI-Review vom
Dezember 2026, Paket N9b). Die öffentlichen Formulare und das Portal haben eine eigene Seite:
[Öffentliche Formulare und Portal](public-forms.md).

## Meldungen am Feld (G3)

Früher prüfte der Browser ein Formular, bevor Kasmin es sah: Ein leeres Pflichtfeld zeigte die Blase des Browsers – in der
Sprache des Browsers, nur für das erste Feld und nur ein paar Sekunden. Jetzt hat jedes Formular der Verwaltung `novalidate`
(`resources/views/filament/no-browser-validation.blade.php`, ein Render-Hook am Ende der Seite). Kasmin prüft auf dem Server
und zeigt **jede** Meldung sofort unter ihrem Feld; sie bleibt, bis der Wert stimmt.

- Livewire setzt die Attribute eines Formulars neu, wenn es die Seite aktualisiert; ein `MutationObserver` gibt jedem neuen
  oder geänderten Formular wieder `novalidate`.
- Ohne JavaScript funktioniert die Verwaltung gar nicht (ein Hinweis deckt sie ab), einen Fall ohne die Prüfungen von Kasmin
  gibt es also nicht.

## Prüfung beim Verlassen des Feldes (G12)

| Feld | Regel |
|---|---|
| E-Mail-Adresse | Laravels `email` und `EmailWithDomain` – eine Domain mit Punkt (*eva@x* wird abgelehnt), wie in den öffentlichen Formularen |
| Mobilnummer | die Regel der Kontaktdaten (`ContactDetails::mobileRules()`, 215A) |
| PLZ | Buchstaben, Ziffern, Leerzeichen und Bindestriche |
| Geburtsdatum | ein Datum, das nicht in der Zukunft liegt |

`App\Filament\Support\CheckOnBlur` macht ein Feld `live(onBlur: true)` und prüft beim Verlassen nur dieses Feld auf dem Server
(`validateOnly`). Ein falscher Wert hat sofort seine Meldung; sie verschwindet, sobald der Wert stimmt. Speichern prüft alle
Felder noch einmal. Eine Anfrage je verlassenem Feld – nur für diese Felder, nicht für jedes Feld eines Formulars.

## Datumsfelder (G7)

Datumsfelder verwenden die eigene Auswahl von Filament (`native(false)`, für jeden `DateTimePicker` und `DatePicker` in
`AppServiceProvider` gesetzt). Sie zeigt das Datum so, wie die Sprache der Installation es schreibt (*31.12.2026*,
*31 Dec 2026*) – das Feld des Browsers zeigte das Format des Browsers (*12/31/2026* bei englischem Browser) und wurde in
schmalen Spalten abgeschnitten. Gespeichert wird dasselbe (`Y-m-d`, Datum mit Uhrzeit in der Zeitzone der Einstellungen).

Grenze: einige einfache Datumsfelder außerhalb der Filament-Formulare (Statistik, Berichte, Saison-Assistent) sind weiterhin
die des Browsers.

## Namen und Aufbau (G11, G20, G22)

- **Ganzer Name.** Eine Person heißt im Titel (*Julian Baumgartner bearbeiten*), in den Brotkrumen, in Dialogen und in der
  globalen Suche mit Vor- und Nachnamen (`PersonResource::getRecordTitle()`).
- **Ganze Breite.** Die Abschnitte des Personenformulars gehen wie *Notizen* über die ganze Breite; ab Tablet zweispaltig.
- **Keine Abkürzungen.** *Land* statt *Land (ISO)* (das Feld nimmt weiterhin den ISO-Code und den Namen, siehe
  [Kontaktdaten und Land](contact-details.md)); die Veranstaltungsliste sagt *Warteliste 26* statt *WL 26*.

## Knöpfe, Dialoge und leere Listen (G4, G14, G35, G36)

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
