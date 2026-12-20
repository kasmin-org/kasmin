# Listen der Verwaltung – technische Details

> English version: [docs/operations/admin-lists.md](../../operations/admin-lists.md).

Wie die Listen (Tabellen) der Verwaltung behalten, was gesucht wurde, ihre Filter und die Auswahl zeigen und am Handy
funktionieren, und wie das Theme Tastatur und kleinen Bildschirmen hilft Die Formulare
haben eine eigene Seite: [Formulare der Verwaltung](admin-forms.md).

## Suche, Filter und Sortierung bleiben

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
- Gespeicherte Ansichten (*Ansichten → Diese Ansicht speichern*) bleiben, wie sie sind: Sie behalten einen Stand unter einem
  Namen für später und für andere.
- Grenze: Die angezeigten Spalten gehören nicht dazu (sie bleiben, wie Filament sie behält); die mit Blade gebauten Listen
  (Reiter *Listen* einer Veranstaltung, Statistik) behalten ihre Auswahl wie bisher in der Adresse.

## Filter verständlich

- Der Mitgliedschaftsfilter bei *Personen* heißt **Mitgliedsstatus** und **Stichtag** (leer: heute) statt *Stand* und *Am*; eine
  Auswahl ohne Wert zeigt **Alle**.
- **Filter zurücksetzen** ist grau – es entfernt Filter, es löscht nichts.
- Die Zahl am Filterknopf erscheint nur, solange mindestens ein Filter an ist. `ListDefaults` gibt dem Knopf
  `data-active-filters` mit der Zahl; das Theme blendet sie bei 0 aus. Damit ist auch die sichtbare „0“ weg, die wie eine
  Meldung wirkte.
- Jeder aktive Filter ist ein **Chip über der Liste** mit eigenem ×; *Alle Filter löschen* entfernt alle (Filaments
  Indikatoren). Filter mit eigenen Feldern nennen ihre Werte im Chip (Alter, Mitgliedschaft, Audit-Protokoll: Aktion und Daten).

## Mehrfachaktionen nennen die Anzahl

Der Knopf der Mehrfachaktionen heißt **Aktionen für 3 Personen** (bzw. *Anmeldungen*, sonst *Einträge*) statt
*Mehrfachaktionen*; sein Menü ist 24 rem breit, ein Eintrag bricht um, statt abgeschnitten zu werden.

- Die Auswahl zählt der Browser (Filament hält sie dort, auch *Alle 117 auswählen*). `ListDefaults::bulkAttributes()` gibt dem
  Knopf das Muster (`Aktionen für 1 Person|Aktionen für :count Personen`) und ein kleines Alpine-Skript, das den Text in den Knopf
  schreibt – als Text (`textContent`), nie als HTML –, wenn sich die Auswahl ändert und wieder, wenn Livewire die Liste neu
  zeichnet (Sortieren, Blättern). Ohne JavaScript ändert sich nichts: Die Verwaltung braucht ohnehin JavaScript.
- Das Wort kommt aus der Bezeichnung der Tabelle (`modelLabel`); eine Tabelle ohne zählt *Einträge*.

## Ja und Nein

Eine Ja/Nein-Spalte, bei der *Nein* der Normalfall ist (Reserveplatz einer Anmeldung, bearbeitete Mail einer Aussendung,
Verwaltungsrolle, MCP und Gesundheitsdaten eines API-Tokens), verwendet `App\Filament\Support\FlagColumn`: *Ja* ist ein graues
Abzeichen (*Reserveplatz*, *Bearbeitet*, *Ja*), *Nein* lässt die Zelle leer. Vorher zeigte jede Zeile ein rotes X – die Farbe
eines Fehlers für einen normalen Zustand.

- Die leere Zelle sagt Screenreadern *Nein* (`sr-only`); der Export schreibt *Nein*.
- Spalten, bei denen beide Antworten zählen (Einwilligung erteilt oder verweigert, Mitgliedsart mit Beitrag), behalten ihre
  Symbole.

## Listen am Handy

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

## Reiter unter einer Person am Handy

Die Reiter unter einer Person (*Mitgliedschaften*, *Rollen*, *Erziehungsberechtigte Person*, *Kinder*, *Notfallkontakte*) liefen
aus dem Bild. Am Handy sind sie eine **Auswahlliste** *Abschnitt*; ab 768 px bleiben die Reiter.
`App\Filament\Support\RelationTabsAsSelect` (verwendet von *Person bearbeiten* und *Person anzeigen*) setzt die Liste vor
Filaments Reiter; beide setzen dasselbe `activeRelationManager`, die Seite zeigt also so oder so denselben Abschnitt. Eine Seite
mit nur einem Relation Manager hat weder Reiter noch Liste.

## Tastatur, Kontrast und Berührung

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

## Listen einer Veranstaltung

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

## Tests

`tests/Feature/Lists/AdminListsTest.php`: das Behalten jeder Liste und seine Wirkung, die Filterbeschriftungen, das neutrale
Zurücksetzen, der Zähler und die Chips, Beschriftung und Breite der Mehrfachaktionen, die Ja/Nein-Spalten, die Spalten am Handy
und der Export ohne sie, die Auswahlliste der Reiter und die Regeln des Themes.
