# Dashboard, Suche und Statistik

## Navigation

Die Verwaltung hat fünf **Bereiche**, oben neben dem Logo: **Personen**, **Veranstaltungen**, **Kommunikation**,
**Finanzen** und **Administration**. Die Navigation links zeigt nur die Seiten des geöffneten Bereichs:

| Bereich | Seiten |
|---|---|
| Personen | Personen, Gruppen, Mitgliedsarten, Stammdatenfelder; *Pflege:* Doppelte Einträge, Personen importieren, Importe; *Formulare:* Formulare, Öffentliche Formulare, Einsendungen |
| Veranstaltungen | Veranstaltungen, Veranstaltungsreihen, Listen, Kalender und Website, Statistik; *Vorlagen:* Veranstaltungsvorlagen |
| Kommunikation | Aussendungen, Mailvorlagen, Mailprotokoll, Mails zur Freigabe (nur mit [einem Token, das Mails zurückhält](../communication/mail.md#mails-die-ein-ki-assistent-auslöst)), Zu drucken (nur mit [Briefen per Post](../communication/letters.md)), Unzustellbare Adressen, Newsletter |
| Finanzen | Übersicht, Kontenplan, Budget, Buchungen, Rechnungen, Zahlungen (Reiter *Eingänge*, *Ausgänge*), Auslagen, Berichte, Perioden, Einstellungen ([das Menü der Finanzen](../accounting/do-i-need-it.md#menu)). Mit *Buchhaltung verwenden* aus nur Rechnungen, Zahlungen und Einstellungen (siehe [Buchhaltung](../accounting/do-i-need-it.md#buchhaltung-verwenden--oder-nur-rechnungen)) |
| Administration | Globale Einstellungen, Organisation, Rollen, E-Mail-Versand, Löschung und Aufbewahrung, Audit-Protokoll, API-Tokens, Webhooks; *Automatisierungen:* Automatisierungen, Läufe und Freigaben; *System:* Systemstatus, Datensicherungen, Aktualisierung |

Das **Logo** oben links öffnet die Startseite (das Dashboard); unter den Bereichen hat es keinen eigenen Eintrag, damit die Leiste auf
jeden Bildschirm passt. Einen Bereich sehen nur Personen, die mindestens eine seiner Seiten öffnen
dürfen – *Administration* nur, wer für eine ihrer Seiten ein Recht hat; die globalen Einstellungen, die Systemseiten, Datensicherungen und
die Aktualisierung nur Administratorinnen und Administratoren. *Meine Benachrichtigungen* ist im Benutzermenü oben rechts. Auf dem Telefon
stehen die Bereiche oben im Menü, mit **Dashboard** als erstem Eintrag; am Computer steht dieselbe Liste links auf dem Dashboard.

Die Leiste oben passt sich der Breite des Fensters an und lässt sich nie seitlich scrollen:

```
ab 1440 px        [Logo]  Personen  Veranstaltungen  Kommunikation  Finanzen  Administration   [Suchen …   ]  Glocke  Person
1024–1439 px      [Logo]  Personen  Veranstaltungen  Kommunikation  Finanzen  Administration             (Q)  Glocke  Person
unter 1024 px     (Menü)  [Suchen …]  Glocke  Person        – die Bereiche stehen im Menü
```

Zwischen 1024 und 1279 px zeigen die Bereiche ihre Namen ohne Symbole. `(Q)` ist die Such-Schaltfläche: ein Klick, `Strg+K`
(Mac: `⌘K`) oder die Tabulatortaste öffnet das Suchfeld über der Leiste; ein Klick daneben schließt es wieder. Die Navigation links ist
kompakt, damit ein Bereich mit üblich vielen Seiten auf einen Laptop-Bildschirm (1366 × 768) ohne Bildlaufleiste passt; nur ein langer
Bereich wie *Finanzen* scrollt auf kleinen Bildschirmen.

## Dashboard

Die Startseite der Verwaltung zeigt:

- **Einen Block pro Veranstaltungsreihe** mit ihrer nächsten Veranstaltung (oder der letzten, wenn keine bevorsteht): Tage bis zum Beginn,
  Anmeldungen, Warteliste, freie Plätze vor der Warteliste, freie Reserveplätze, Plätze pro Rolle ausgeschrieben (*Kind: 19 von
  20 Plätzen, 26 auf der Warteliste*), die letzten drei Anmeldungen (*Noch keine Anmeldung.*, solange es keine gibt) und – für
  Finanzrollen – Rechnungen bezahlt / offen / überfällig mit Summen. Titel und Zahl der Anmeldungen öffnen die
  [Anmeldungen der Veranstaltung](../events/events.md#die-seiten-einer-veranstaltung-kennen).
- **Heute zu tun**: zuerst die **Warnungen** der Veranstaltungen – *Bus überbucht: Ferienlager 2027 – 2 zu viel*,
  *Anmeldeschluss in 3 Tagen: Ferienlager 2027* (innerhalb von 7 Tagen; nicht, wenn sie einfach mit dem Beginn schließt) –, dann nur die Aufgaben mit einer Zahl über 0: wartende
  Freigaben, *Mails zur Freigabe*, Anmeldeanfragen zu bestätigen, *Einsendungen zu prüfen*, *Mögliche doppelte Einträge*, *Unzustellbare Adressen*,
  Löschanfragen, *Mailprotokoll: unzustellbar (30 Tage)* und *Zahlungen zuordnen*. Alles andere fasst *Sonst ist alles erledigt.*
  zusammen; gibt es nichts zu tun, sagt die Kachel *Alles erledigt – nichts wartet.* Jede Zeile führt zur Liste und heißt wie ihr
  Menüpunkt; *Mailprotokoll: unzustellbar (30 Tage)* öffnet das Mailprotokoll schon mit dem Filter *Unzustellbar (30 Tage)*.
- **Finanzen** (Finanzrollen): offene und überfällige Rechnungen, Zahlungen zuordnen, letzter Bankimport.
- **Formulare für Veranstaltungen** der nächsten Veranstaltungen: bestätigt / fehlen – nur Zahlen, kein Inhalt; entfällt,
  solange kein Formular für Veranstaltungen abgefragt wird.
- **Nächste Automatisierungen** in den kommenden 14 Tagen und fehlgeschlagene Läufe.

## Globale Suche

`Strg+K` (Mac: `⌘K`) oder das Suchfeld oben findet Personen (auch nach E-Mail-Adresse), Veranstaltungen und
Rechnungen (nach Nummer, Zahlungsreferenz oder zahlungspflichtiger Person). Auf Bildschirmen schmaler als 1440 px ist das Feld eine
Lupen-Schaltfläche neben der Glocke (siehe [Navigation](#navigation)).

## Portal dieser Person ansehen

Auf der Seite einer Person können Administratorinnen und Administratoren (nur diese Rolle, weil Sicherheitsblätter sichtbar sind)
**Portal dieser Person ansehen** verwenden. Das öffnet das Portal genau so, wie diese Person es sieht – nur zum Lesen; in der Vorschau
kann nichts geändert werden. Ein Balken zeigt die Vorschau an und beendet sie. Beginn und Ende stehen im Audit-Protokoll.

## Statistik

*Veranstaltungen → Statistik*, pro Veranstaltung und Rolle:

- **Altersverteilung** zu Beginn der Veranstaltung (oder zum Stichtag der Veranstaltung).
- **Altersgruppen für Aktivitäten**: teilt die Teilnehmenden in 2–5 etwa gleich große Gruppen, die Jüngsten zuerst,
  mit Altersspanne, Geburtsdaten und den Namen (Kinder, die am selben Tag geboren sind, bleiben zusammen). **Export** neben der
  Anzahl der Gruppen öffnet ein Menü: Felder je Person ankreuzen (Gruppe, Vorname, Nachname, Alter bei Beginn,
  Geburtsdatum, Geschlecht, Rolle) und Excel, CSV oder PDF wählen. Dafür braucht es das Recht, Personen zu sehen, und der Export wird protokolliert;
  vertrauliche Daten wie Gesundheitsangaben lassen sich hier nicht exportieren.
- **Kosten und Einnahmen** (Finanzrollen): verrechnete Beträge, davon noch offen, gewährte Ermäßigungen, die **für die Veranstaltung
  gebuchten Kosten** je Aufwandskonto, das Ergebnis und die Kosten pro teilnehmender Person. Es zählen nur gültige Rechnungen: eine
  stornierte oder korrigierte nicht mehr und ihre Gutschrift nicht ein zweites Mal. Siehe *Kosten einer Veranstaltung* unten.
- **Ermäßigungen** (Finanzrollen): Geschwisterrabatte nach Stufe des Kindes und Mitgliedsrabatte, mit Summen.
- **Teilnehmende pro Veranstaltung** jeder Reihe: wiederkehrende und neue Teilnehmende. *Wiederkehrend* heißt: war schon bei einer
  früheren Veranstaltung derselben Reihe dabei, egal in welchem Jahr – nicht nur im Vorjahr. Das Fragezeichen neben dem Wort zeigt
  das, wenn die Maus darüber steht (am Telefon: antippen).

### Kosten einer Veranstaltung

Die Kosten kommen **aus der Buchhaltung**: jede Zeile einer Buchung auf einem **Aufwandskonto**, die die Veranstaltung nennt
(siehe [Buchhaltung → Die Veranstaltung einer Buchung](../accounting/bookings.md#die-veranstaltung-einer-buchung)). Was Kosten sind, buchen Sie einmal:

| Gebucht als | Zählt für die Veranstaltung |
|---|---|
| eine Auslage der Veranstaltung | ihr Aufwand, am Tag der Freigabe |
| eine Eingangsrechnung mit der Veranstaltung | ihr Aufwand; eine Stornierung des Rests nimmt ihn zurück |
| eine eingegebene Buchung mit der Veranstaltung in einer Aufwandszeile | diese Zeile (eine mit der Veranstaltung gebuchte Rückzahlung nimmt sie zurück) |
| eine Anzahlung für die Veranstaltung in einer früheren Periode | **sobald Kasmin sie** in die Periode der Veranstaltung **umbucht**; bis dahin nennt die Statistik sie unter der Tabelle (*… im Voraus bezahlt und abgegrenzt*) |
| die Umlage der Verwaltung beim Abschluss | **nein** – sie geht an Kostenstellen, nicht an Veranstaltungen |

Beispiel (ein Test von Kasmin): *Ferienlager 2029*, 20 Teilnehmende. Die Anzahlung von 1.000,00 für die Unterkunft wurde 2027 bezahlt
und am 1. Jänner 2029 nach 2029 umgebucht; im Juli wurden ein Beleg für Verpflegung über 1.840,00 und Kilometergeld über 96,60
gebucht; die Rechnungen ergeben 8.400,00.

```text
 Kosten und Einnahmen – Ferienlager 2029
   Verrechnet                             8.400,00
   Kosten (für die Veranstaltung gebucht) 2.936,60
     – Unterkunft                         1.000,00   ◄── die Anzahlung von 2027, umgebucht am 01.01.2029
     – Verpflegung                        1.840,00
     – Fahrtkosten                           96,60
   Ergebnis                               5.463,40
   Kosten pro teilnehmender Person (20)     146,83
```

**Warum:** Die Zahlen werden einmal gebucht und stimmen mit der Erfolgsrechnung überein; mehrere Veranstaltungen einer Reihe im selben
Jahr unterscheidet die Veranstaltung ihrer Zeilen, nicht ihre Kostenstelle. **Grenzen:** nur, solange die Buchhaltung verwendet wird –
ohne sie zeigt der Abschnitt die Einnahmen und sagt, dass die Kosten aus den Buchungen kommen; Kosten, die ohne Veranstaltung gebucht
sind (z. B. eine eingegebene Buchung nur auf der Kostenstelle), zählen für keine Veranstaltung; der Anteil an den Kosten der Verwaltung
steht nur im Bericht der Kostenstellen. Die Einnahmen kommen weiter aus den Rechnungen der Veranstaltung (wie bisher), nicht aus den
Buchungen.

## Formulare der Verwaltung – technische Details

> English version: [docs/administration/dashboard.md](../../administration/dashboard.md).

Wie die Formulare der Verwaltung Eingaben prüfen, Datumsfelder zeigen und Einträge benennen, und warum. Die öffentlichen
Formulare und das Portal haben eine eigene Seite:
[Öffentliche Formulare und Portal](../events/registration.md).

### Meldungen am Feld

Früher prüfte der Browser ein Formular, bevor Kasmin es sah: Ein leeres Pflichtfeld zeigte die Blase des Browsers – in der
Sprache des Browsers, nur für das erste Feld und nur ein paar Sekunden. Jetzt hat jedes Formular der Verwaltung `novalidate`
(`resources/views/filament/no-browser-validation.blade.php`, ein Render-Hook am Ende der Seite). Kasmin prüft auf dem Server
und zeigt **jede** Meldung sofort unter ihrem Feld; sie bleibt, bis der Wert stimmt.

- Livewire setzt die Attribute eines Formulars neu, wenn es die Seite aktualisiert; ein `MutationObserver` gibt jedem neuen
  oder geänderten Formular wieder `novalidate`.
- Ohne JavaScript funktioniert die Verwaltung gar nicht (ein Hinweis deckt sie ab), einen Fall ohne die Prüfungen von Kasmin
  gibt es also nicht.

### Prüfung beim Verlassen des Feldes

| Feld | Regel |
|---|---|
| E-Mail-Adresse | Laravels `email` und `EmailWithDomain` – eine Domain mit Punkt (*eva@x* wird abgelehnt), wie in den öffentlichen Formularen |
| Mobilnummer | die Regel der Kontaktdaten (`ContactDetails::mobileRules()`) |
| PLZ | Buchstaben, Ziffern, Leerzeichen und Bindestriche |
| Geburtsdatum | ein Datum, das nicht in der Zukunft liegt |

`App\Filament\Support\CheckOnBlur` macht ein Feld `live(onBlur: true)` und prüft beim Verlassen nur dieses Feld auf dem Server
(`validateOnly`). Ein falscher Wert hat sofort seine Meldung; sie verschwindet, sobald der Wert stimmt. Speichern prüft alle
Felder noch einmal. Eine Anfrage je verlassenem Feld – nur für diese Felder, nicht für jedes Feld eines Formulars.

### Datumsfelder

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

### Namen und Aufbau

- **Ganzer Name.** Eine Person heißt im Titel (*Julian Baumgartner bearbeiten*), in den Brotkrumen, in Dialogen und in der
  globalen Suche mit Vor- und Nachnamen (`PersonResource::getRecordTitle()`).
- **Ganze Breite.** Die Abschnitte des Personenformulars gehen wie *Notizen* über die ganze Breite; ab Tablet zweispaltig.
- **Keine Abkürzungen.** *Land* statt *Land (ISO)* (das Feld nimmt weiterhin den ISO-Code und den Namen, siehe
  [Kontaktdaten und Land](../people/people.md)); die Veranstaltungsliste sagt *Warteliste 26* statt *WL 26*.

### Knöpfe, Dialoge und leere Listen

| Wo | Vorher | Jetzt |
|---|---|---|
| Seite, die einen Eintrag anlegt | *Anlegen* | *Person anlegen*, *Veranstaltung anlegen* … (`NamedCreateButton`) |
| neue Aussendung | *Anlegen*, *Anlegen & weiteren Eintrag anlegen* | nur **Als Entwurf speichern** – gesendet wird erst nach der Vorschau |
| Sammelaktion *Mitgliedschaft beenden zum …* | Überschrift ohne Anzahl, *Bestätigen* | *Mitgliedschaft von 3 Personen beenden*, bis fünf Namen, **3 Mitgliedschaften beenden** |
| Seite der Veranstaltung | *Wiederholen* | **Als weitere Termine kopieren** – was es tut: weitere Termine als Kopien der Veranstaltung |
| leere Liste | graues *X* und *Keine Aussendungen* | ein neutrales Symbol für jede Liste; Aussendungen, Veranstaltungen und Personen sagen, wofür sie da sind, und bieten den ersten Eintrag an |
| Auswahlfelder von Aussendungen und Veranstaltungen | *Wählen Sie eine Option* | was eine leere Auswahl bedeutet (*Keine Gruppe*, *Alle Status*, *Mailvorlage wählen*) |

Der Text zum Empfängerkreis einer Aussendung ist ein Satz mit *Mehr* (die [technische Seite](../communication/mailings.md)); die Vorschau sagt
in Worten, wer die Aussendung bekommt.

### Entwürfe im Browser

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

### Die Seiten einer Veranstaltung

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

## Listen der Verwaltung – technische Details

> English version: [docs/administration/dashboard.md](../../administration/dashboard.md).

Wie die Listen (Tabellen) der Verwaltung behalten, was gesucht wurde, ihre Filter und die Auswahl zeigen und am Handy
funktionieren, und wie das Theme Tastatur und kleinen Bildschirmen hilft Die Formulare
haben eine eigene Seite: [Formulare der Verwaltung](dashboard.md).

### Suche, Filter und Sortierung bleiben

Jede Filament-Liste behält Suche, Filter und Sortierung **für die Sitzung** – nach dem Neuladen, nach dem Öffnen einer Person und
der Rückkehr, nach einem Besuch einer anderen Seite. `App\Filament\Support\ListDefaults` setzt das für jede Tabelle
(`Table::configureUsing`, aufgerufen in `AppServiceProvider`):

```php
$table->persistSearchInSession()->persistFiltersInSession()->persistSortInSession();
```

- Der Stand liegt je Liste in der Sitzung (Filaments Sitzungsschlüssel), nicht in der Datenbank. Nach dem Abmelden oder in einer
  neuen Sitzung beginnen die Listen wieder leer.
- Eine Adresse mit eigener Suche oder eigenen Filtern (z. B. ein Link des Dashboards: *Mögliche doppelte Einträge*, *Zahlungen
  zuordnen*) hat Vorrang vor dem gespeicherten Stand und wird dann zum gespeicherten Stand.
- Grenze: Die angezeigten Spalten gehören nicht dazu (sie bleiben, wie Filament sie behält); die mit Blade gebauten Listen
  (Reiter *Listen* einer Veranstaltung, Statistik) behalten ihre Auswahl wie bisher in der Adresse.

### Filter verständlich

- Der Mitgliedschaftsfilter bei *Personen* heißt **Mitgliedsstatus** und **Stichtag** (leer: heute) statt *Stand* und *Am*; eine
  Auswahl ohne Wert zeigt **Alle**.
- **Filter zurücksetzen** ist grau – es entfernt Filter, es löscht nichts.
- Die Zahl am Filterknopf erscheint nur, solange mindestens ein Filter an ist. `ListDefaults` gibt dem Knopf
  `data-active-filters` mit der Zahl; das Theme blendet sie bei 0 aus. Damit ist auch die sichtbare „0“ weg, die wie eine
  Meldung wirkte.
- Jeder aktive Filter ist ein **Chip über der Liste** mit eigenem ×; *Alle Filter löschen* entfernt alle (Filaments
  Indikatoren). Filter mit eigenen Feldern nennen ihre Werte im Chip (Alter, Mitgliedschaft, Audit-Protokoll: Aktion und Daten).

### Mehrfachaktionen nennen die Anzahl

Der Knopf der Mehrfachaktionen heißt **Aktionen für 3 Personen** (bzw. *Anmeldungen*, sonst *Einträge*) statt
*Mehrfachaktionen*; sein Menü ist 24 rem breit, ein Eintrag bricht um, statt abgeschnitten zu werden.

- Die Auswahl zählt der Browser (Filament hält sie dort, auch *Alle 117 auswählen*). `ListDefaults::bulkAttributes()` gibt dem
  Knopf das Muster (`Aktionen für 1 Person|Aktionen für :count Personen`) und ein kleines Alpine-Skript, das den Text in den Knopf
  schreibt – als Text (`textContent`), nie als HTML –, wenn sich die Auswahl ändert und wieder, wenn Livewire die Liste neu
  zeichnet (Sortieren, Blättern). Ohne JavaScript ändert sich nichts: Die Verwaltung braucht ohnehin JavaScript.
- Das Wort kommt aus der Bezeichnung der Tabelle (`modelLabel`); eine Tabelle ohne zählt *Einträge*.

### Ja und Nein

Eine Ja/Nein-Spalte, bei der *Nein* der Normalfall ist (Reserveplatz einer Anmeldung, bearbeitete Mail einer Aussendung,
Verwaltungsrolle, MCP und Gesundheitsdaten eines API-Tokens), verwendet `App\Filament\Support\FlagColumn`: *Ja* ist ein graues
Abzeichen (*Reserveplatz*, *Bearbeitet*, *Ja*), *Nein* lässt die Zelle leer. Vorher zeigte jede Zeile ein rotes X – die Farbe
eines Fehlers für einen normalen Zustand.

- Die leere Zelle sagt Screenreadern *Nein* (`sr-only`); der Export schreibt *Nein*.
- Spalten, bei denen beide Antworten zählen (Einwilligung erteilt oder verweigert, Mitgliedsart mit Beitrag), behalten ihre
  Symbole.

### Listen am Handy

Unter 768 px (Tailwind `md`) zeigt eine Liste nur, was man zum Finden einer Zeile braucht: den Namen, ein Statusabzeichen und die
wichtigste Zahl. Die übrigen Spalten erscheinen ab 768 px (`visibleFrom('md')`); am Computer fehlt nichts.

| Liste | Am Handy | Ab 768 px zusätzlich |
|---|---|---|
| Personen | **Person** (Nach- und Vorname, darunter *Alter 12*) und die Mitgliedschaft | Nachname, Vorname, Alter; Geburtsdatum, Ort, Eintritts- und Austrittsdatum zuschaltbar |
| Veranstaltungen | Titel, Status, Plätze | Reihe, Veranstalter, Beginn |
| Rechnungen | Zahlungspflichtig, offen, Status | Nummer, Veranstaltung, Rate, Gesamt, fällig |
| Anmeldungen einer Veranstaltung | Person, Status, Häkchen *Fährt mit dem Bus* | Rolle, Warteliste, Reserveplatz, angemeldet |

- Die Spalte *Person* gibt es nur am Handy (`hiddenFrom('md')`); Suche und Sortierung wirken auf sie wie auf Nach- und Vorname.
  Der Export lässt sie weg – er exportiert die Spalten des Computers.
- **Weniger Spalten zu Beginn:** Die Personenliste zeigt das Alter, nicht das Geburtsdatum; *Eintrittsdatum* und *Austrittsdatum*
  sind aus und im Spaltenmenü zuschaltbar.
- *Anzeigen* und *Bearbeiten* in einer Personenzeile und *Anzeigen* in einer Rechnungszeile fehlen am Handy: Die Zeile selbst
  öffnet den Eintrag.
- Ein langes Abzeichen (z. B. *Ordentliches Mitglied (Team, Vorstand)*) bricht am Handy um, statt die Liste zur Seite zu schieben.

### Reiter unter einer Person am Handy

Die Reiter unter einer Person (*Mitgliedschaften*, *Rollen*, *Erziehungsberechtigte Person*, *Kinder*, *Notfallkontakte*) liefen
aus dem Bild. Am Handy sind sie eine **Auswahlliste** *Abschnitt*; ab 768 px bleiben die Reiter.
`App\Filament\Support\RelationTabsAsSelect` (verwendet von *Person bearbeiten* und *Person anzeigen*) setzt die Liste vor
Filaments Reiter; beide setzen dasselbe `activeRelationManager`, die Seite zeigt also so oder so denselben Abschnitt. Eine Seite
mit nur einem Relation Manager hat weder Reiter noch Liste.

### Tastatur, Kontrast und Berührung

Alles in `resources/css/filament/admin/theme.css` (von Vite gebaut: `npm run build`, das erledigen das Docker-Image, das Release
und die CI – `public/build` liegt nicht im Repository).

- **Fokus:** Links, Knöpfe, Menüs, Reiter, Optionen und Kontrollkästchen bekommen bei `:focus-visible` einen Ring von 2 px
  in der Primärfarbe mit 2 px Abstand – nach der Tab-Taste, nicht nach einem Klick. Felder behalten den Ring ihres Rahmens.
- **Platzhalter:** Grau 500 auf Weiß (etwa 4,8:1) statt Grau 400 (etwa 2,6:1); Grau 400 auf dunklem Hintergrund.
- **Klickflächen:** Unter 768 px sind Knöpfe, Symbolknöpfe (Menü, Glocke, Benutzermenü, Zeilenaktionen), Links, Einträge
  von Menüs, das Menü links, Reiter und Seitenzahlen mindestens 44 × 44 px; Kontrollkästchen 22 px (die Zelle darum ist größer);
  ein Link einer Zeile ist mindestens 44 px hoch. Die Glocke der Benachrichtigungen hat überall 44 px.

Gemessen an der Personenliste bei 390 px: vorher waren 63 von 133 Bedienelementen kleiner als 44 px, nachher 18 von 81 – der
Rest sind die Kontrollkästchen (22 px in einer größeren Zelle), die Sortierknöpfe im Tabellenkopf und Links im Fließtext
(Systemhinweis).

### Listen einer Veranstaltung

Der Reiter *Listen* (`EventListsPage`), REST und MCP bekommen jede Liste von `App\Support\Lists\EventLists`: `offered()` nennt die Listen, die eine
Veranstaltung hat und die jemand sehen darf, `whyNot()` den Grund, warum eine fehlt, `build()` den Inhalt als `ListTable`.

- **Eigene Listen** stehen in `own_lists` (Name, Personen, *Nur Personen mit Angabe*, *Vertraulich*) und `own_list_columns`: je Spalte genau eines von `field` (feste
  Angabe, `ListColumns::FIXED`), `person_field_id` (Stammdatenfeld) und `form_field_id` (Frage). Wird ein Feld gelöscht, geht die Spalte mit. In Adressen, REST
  und MCP ist eine eigene Liste ihre ID, eine eingebaute ihr Name.
- **Vertraulich** wird nie gespeichert, sondern bei jedem Zugriff aus den Spalten berechnet (`OwnList::isConfidential()`): Das Häkchen kann eine Liste nur
  zusätzlich vertraulich machen. Wird eine Frage später vertraulich, gilt es beim nächsten Aufruf.
- **Gewöhnliche Antworten eines Formulars mit Gesundheitsdaten** (*Mein Kind kann schwimmen*) öffnet für andere nur, wer Gesundheitsdaten sehen darf (`OwnLists::save()`). Von selbst
  angehakt wird eine Liste, wenn so eine Frage neben einer vertraulichen steht, wenn ihr Formular *Enthält Gesundheitsdaten* bekommt und wenn eine Frage darauf nicht mehr vertraulich ist
  (`OwnLists::close()`): Sie geht nie auf, weil sich anderswo etwas geändert hat.
- **Eine Zelle** (`ListCell`) weiß, ob die Person gefragt ist, ob ihre Antwort fehlt und ob sie etwas meldet – nach `FormValue::missing()` und `reports()`, wie überall.
- **Alles auf einmal:** `ListPeople` liest Formulare, Antworten, Stammdatenfelder, Gruppen und Aufteilung für alle Teilnehmenden zusammen. Eine Liste fragt die
  Datenbank für 50 Personen so oft wie für 5 (`ListQueriesTest`).
- **Vorbereitete Listen** legt `OwnListDefaults` mit den Kinder- und Ferienlager-Inhalten an; vorhandene – nach ihrem Namen –
  bekommen nur die neuen Fragen des Blatts, und nur, wenn sie schon andere davon zeigen.

### Tests

`tests/Feature/Lists/AdminListsTest.php`: das Behalten jeder Liste und seine Wirkung, die Filterbeschriftungen, das neutrale
Zurücksetzen, der Zähler und die Chips, Beschriftung und Breite der Mehrfachaktionen, die Ja/Nein-Spalten, die Spalten am Handy
und der Export ohne sie, die Auswahlliste der Reiter und die Regeln des Themes.
