# Richtlinien für die Oberfläche

Diese Seite sagt, wie die Oberfläche von Kasmin gebaut ist und woran sich jede Änderung an ihr hält: Verwaltung, Portal und
öffentliche Formulare. Sie fasst die Regeln aus den Paketen N5, N7 und N9 (GUI-Review 12/2026) zusammen. Die
[Entwicklungsrichtlinien](guidelines.md) gelten daneben weiter; technische Details stehen in den verlinkten Seiten unter
*Betrieb & Technik*.

Am Ende steht eine [Checkliste](#checkliste-vor-jedem-commit), die vor jedem Commit an der Oberfläche durchzugehen ist.

## 1. Grundsätze

- **Für Ehrenamtliche gebaut:** Wer Kasmin einmal im Monat öffnet, findet sich ohne Schulung zurecht. Jede Seite erklärt in
  einem Satz mit Beispiel, wofür sie da ist, und hat *Hilfe zu dieser Seite*.
- **Das Häufige zuerst:** Häufige Aufgaben brauchen wenige Klicks; Seltenes ist eingeklappt, Gefährliches versteckt.
- **Nichts geht verloren:** keine Eingabe, keine Suche, kein Filter.
- **Rückgängig statt Rückfrage:** Nur Folgenreiches fragt nach, und dann mit den konkreten Folgen.
- **Ein Begriff je Sache:** Es gilt das [Glossar](guidelines.md#begriffe-glossar). Ein Link heißt genau wie der Menüpunkt,
  zu dem er führt.
- **Gleiches sieht gleich aus:** Wiederverwendbare Bausteine (unten genannt) gehen vor eigenen Lösungen.

## 2. Sprache und Texte

- Einfache Sprache, kurze Sätze, keine Fachbegriffe und keine Abkürzungen („Warteliste“, nicht „WL“; „Land“, nicht
  „Land (ISO)“). Zahlen wie „19/20 (+26)“ werden ausgeschrieben oder per Hinweis erklärt.
- **Anrede:** Verwaltung, öffentliche Formulare und Mails sagen „Sie“. „Du“ nur für Kinder im Portal nach der Anmeldung.
  Innerhalb einer Seite wechselt die Anrede nie.
- **Knöpfe sagen, was passiert:** „Person anlegen“, „Als Entwurf speichern“, „3 Mitgliedschaften beenden“, „Als weitere
  Termine kopieren“, nicht „Erstellen“, „Bestätigen“ oder „Wiederholen“. „Erstellen & weiterer Eintrag“ nur, wo man
  wirklich mehrere hintereinander anlegt.
- **Hilfetexte:** ein Satz, wenn nötig mit Beispiel; mehr hinter *Mehr*. Keine logischen Operatoren (UND/ODER), sondern
  Worte („Alle zusammen“, „Nur wer beides ist“) oder eine Vorschau in Worten („Geht an 27 Erziehungsberechtigte …“).
- **Platzhalter** passen zum Feld („Mailvorlage wählen“, bei Filtern „Alle“), nie „Wählen Sie eine Option“.
- **Titel** nennen den Datensatz vollständig („Julian Baumgartner bearbeiten“, „R1 anzeigen“).
- Alle Texte stehen in `lang/de` und `lang/en`; neue Filament-Standardtexte werden in `lang/vendor` angepasst.

## 3. Formulare

- **Pflichtfelder** tragen den roten Stern, in der Verwaltung wie in öffentlichen Formularen.
- **Fehler stehen am Feld:** Meldung direkt unter dem Feld, Feld rot umrandet (`aria-invalid`, `aria-describedby`), Fokus
  auf das erste fehlerhafte Feld, alle Fehler gleichzeitig. Feldnamen in Meldungen sind die angezeigten Namen, nie die
  technischen. Die Verwaltung nutzt die Kasmin-Prüfung, nicht die Blasen des Browsers (`novalidate`).
- **Prüfung beim Verlassen** des Feldes für E-Mail (mit Punkt in der Domain), Mobilnummer, PLZ und Datum; der Server prüft
  trotzdem alles noch einmal.
- **Sinnvolle Vorbelegung:** Land der Organisation, übliche Werte, Vorschläge statt leerer Felder.
- **Datumsfelder** werden getippt oder ausgewählt, überall dasselbe Feld, angezeigt als `TT.MM.JJJJ`, unabhängig von der Sprache des
  Browsers ([Datumsfelder](../operations/admin-forms.md#datumsfelder)).
- **Lange Formulare** haben Reiter oder Abschnitte; Seltenes steht eingeklappt unter *Weitere Angaben*; wiederholte Blöcke
  (z. B. Rollen) sind eingeklappt und zeigen eine Zusammenfassung.
- Formulare nutzen die **volle Breite**, wo Felder sonst abgeschnitten würden.
- **Speichern:** mit *Speichern* und *Abbrechen*; Formulare enthalten keine Schalter, nur Kontrollkästchen. Sobald etwas
  ungespeichert ist, erscheint rechts unten der schwebende Knopf „Ungespeicherte Änderungen · Speichern“ (`FloatingSave`).
  Wer die Seite mit ungespeicherten Änderungen verlässt, wird gefragt (`unsavedChangesAlerts()`).
- **Entwürfe:** Lange Formulare (Veranstaltung, Aussendung) halten einen Entwurf im Browser und bieten „Entwurf vom …
  wiederherstellen?“ an (`FormDraft`).
- Details: [Formulare der Verwaltung](../operations/admin-forms.md).

## 4. Schalter und Einstellungen

- **Ein Schalter wirkt sofort:** gespeichert beim Umlegen, rechts oben „Gespeichert“ mit *Rückgängig* (`InstantSwitch`,
  `HasInstantSwitches`, `Undo`). Schalter lösen den schwebenden Speichern-Knopf nie aus.
- **Schalter mit Folgen** fragen vorher in einem Dialog, der die Folgen nennt; der Schalter springt erst nach der
  Bestätigung um. Ein Schalter mit Wert öffnet einen Dialog mit dem Wert (mit Vorschlag).
- **Abhängige Schalter** sind gesperrt, solange der Hauptschalter aus ist, mit dem Hinweis, was zuerst nötig ist.
  **Gesperrte Schalter** sehen blass aus und zeigen ihren tatsächlichen Zustand.
- **Einstellungsseiten:** Schalter oben, darunter Abschnitte mit eigenem *Speichern*.
- Ein Schalter erlaubt nie mehr als das Formular davor und wird bei jedem Klick am Server geprüft; ein Schalter, der einen
  Teil ausblendet, baut das Menü sofort neu, und der Teil ist auch per Adresse und REST/MCP weg.
- Fehlermeldungen bleiben stehen, bis man sie schließt (`TimedNotification`).
- Details: [Einstellungen und Schalter](../operations/settings-switches.md).

## 5. Aktionen und Rückfragen

- **Gefährliche Aktionen** (Löschen, Absagen) stehen unter *Weitere Aktionen* (`admin.more_actions`), nie als große rote
  Knöpfe neben der eigentlichen Arbeit.
- **Rückfragen** nur bei Folgenreichem; sie nennen die konkreten Folgen, die Anzahl und bei bis zu 5 Datensätzen die Namen.
  Der Bestätigungsknopf wiederholt die Aktion mit Anzahl („3 Mitgliedschaften beenden“).
- **Der Knopf eines Dialogs** trägt von selbst den Namen der Aktion (`AppServiceProvider`), nie „Absenden“ oder „Bestätigen“. Wo der
  Name ein Hauptwort ist („Rechnungslauf“), sagt `modalSubmitActionLabel()`, was passiert („Entwürfe anlegen“, Texte in `admin.do`).
- **Sammelaktionen:** Der Knopf nennt die Anzahl („Aktionen für 3 Personen“), das Menü schneidet keine Einträge ab
  (`ListDefaults`).
- Wo möglich gilt *Rückgängig* statt Rückfrage.

## 6. Listen

- Suche, Filter und Sortierung bleiben für die Sitzung erhalten (`ListDefaults`, nicht pro Tabelle abschalten). Aktive
  Filter stehen als löschbare Chips über der Tabelle; der Zähler am Filtersymbol erscheint nur bei aktiven Filtern;
  *Zurücksetzen* ist neutral, nicht rot.
- Filter haben verständliche Namen („Mitgliedsstatus“, „Stichtag“).
- **Ja/Nein-Spalten**, bei denen „Nein“ der Normalfall ist, sind eine `FlagColumn`: leere Zelle für Nein, neutrales Abzeichen
  für Ja. Nie ein rotes X für einen normalen Zustand. Wo beide Antworten gleich wichtig sind, bleiben Symbole.
- **Leere Listen** erklären in einem Satz, wofür die Liste da ist, und bieten den ersten Eintrag an
  (`emptyStateDescription`, `emptyStateActions`), mit passendem Symbol.
- Ausgeblendete feste Personenfelder erscheinen auch nicht als Spalte.
- Zahlen-Abzeichen im Menü haben einen Hinweis, was sie zählen (`navigationBadgeTooltip`).
- Details: [Listen der Verwaltung](../operations/admin-lists.md).

## 7. Navigation, Dashboard und Seitenaufbau

- **Eine Ebene je Zweck:** Kopfmenü für Bereiche, Seitenleiste für Seiten, Reiter unter dem Seitentitel nur innerhalb
  einer Seite. Keine klebenden, angeschnittenen Reiterleisten.
- **Unterseiten eines Datensatzes:** Ein Datensatz mit mehreren Teilen hat eine Unternavigation (z. B. Veranstaltung:
  Anmeldungen · Bearbeiten · Zeitplan · Gruppen). Die häufigste Aufgabe ist direkt aus der Liste erreichbar.
- **Dashboard „Heute zu tun“:** zuerst Warnungen (z. B. Bus überbucht, Anmeldeschluss in 7 Tagen), dann nur Zeilen mit
  einer Zahl größer 0; der Rest wird zu „Alles andere erledigt“. Leere Kacheln sagen das oder sind ausgeblendet.
- **Systemhinweise** nehmen auf normalen Seiten eine Zeile ein; ausführlich nur auf Dashboard und Systemstatus.
  *Später erinnern* blendet für 7 Tage aus, nie für immer.

## 8. Öffentliche Formulare und Portal

- Kopf mit Name und öffentlichem Logo der Organisation.
- Die Zustimmung zum Datenschutz verlinkt die Datenschutzerklärung der Organisation (nur `http`/`https`); fehlt sie, warnt
  der Systemstatus.
- Links auf Dateien sagen das („Rechnung R1 (PDF)“).
- Hinweise zum Alter nur, wenn sie zutreffen: ein leeres Häkchen fragt nach der Bestätigung; der Text für Kinder nur bei
  einem Geburtsdatum unter dem Mindestalter.
- **Portal:** Die Startseite zeigt oben „Bitte erledigen“ mit allen fehlenden Angaben und offenen Rechnungen je Kind;
  Karten, die zu einer Seite führen, sehen klickbar aus („Details →“); Bereiche ohne Inhalt erscheinen nicht.
- Ohne JavaScript funktioniert jedes öffentliche Formular weiter (Prüfung durch den Browser und den Server).
- Details: [Öffentliche Formulare und Portal](../operations/public-forms.md).

## 9. Handy

- Keine Tabellen, die quer scrollen: Am Handy zeigt jede Zeile Name, Status-Abzeichen und die wichtigste Zahl; weitere
  Spalten erst ab `md` (`visibleFrom('md')`). Eine Spalte nur fürs Handy (`hiddenFrom('md')`) fehlt im Export.
- Klickflächen mindestens 44 px unter 768 px Breite; Kontrollkästchen 20–24 px; ganze Zeilen antippbar, wo sie zu einem
  Datensatz führen.
- Reiter, die nicht in die Breite passen, werden am Handy zur Auswahlliste (`RelationTabsAsSelect`).
- Jede neue Seite wird bei 390 × 844 geprüft.

## 10. Barrierefreiheit

- Ziel WCAG 2.2 AA für Portal, öffentliche Formulare und Anmeldung; die Verwaltung so weit wie möglich.
- Sichtbarer Fokus: ein Ring von 3 px mit 2 px Abstand in der Fokusfarbe (`:focus-visible`) für Links, Menüs, Knöpfe,
  Tabellenzeilen und Felder – in der Verwaltung, im Portal, in den öffentlichen Formularen und im Installer.
- Farben: die benannten Tokens aus `resources/css/app.css` (Installer: `ks_palette_css()`, Verwaltung: die Stufen von
  `primary`), keine Farbwerte in Views: Text mit einer Bedeutung nimmt `var(--kasmin-bad)`, `--kasmin-warn`, `--kasmin-good` oder
  `--kasmin-muted`; sie passen zum hellen und zum dunklen Design. Das Kasmin-Grün `#1da029` ist nur für das Logo, nie Schrift oder Knopf.

  | Rolle | Token | Wert |
  |---|---|---|
  | Knopf / Hover | `bg-kasmin-600` / `hover:bg-kasmin-700` | `#187f22` / `#0e5216` |
  | Seite / Fläche | `bg-kasmin-page` / `bg-white` | `#f4f5f4` / `#ffffff` |
  | Text / grauer Text | `text-kasmin-text` / `text-kasmin-muted` | `#18241a` / `#4d5a4f` |
  | Link | `text-kasmin-link` | `#0e5216` |
  | Feldrahmen (3:1) / dekorative Linie | `border-kasmin-field` / `border-kasmin-line` | `#6f7a70` / `#d5dad5` |
  | Fokusring | `--color-kasmin-focus` | `#0b3d10` |
  | Hinweise mit Kante links | `notice-success`, `notice-info`, `notice-warning`, `notice-error` | |

- Kontrast: Text und Platzhalter mindestens 4,5:1, Bedienelemente und Fokus mindestens 3:1.
- Jedes Feld hat eine sichtbare Beschriftung; Information nie nur über Farbe oder Symbol (Bildschirmleser und Export
  bekommen den Text, z. B. „Nein“).
- Meldungen wie „Gespeichert“ mit `role="status"`; *Zum Inhalt springen*, `lang`, Landmarken.

## 11. Sicherheit in Vorlagen

- Ausgaben mit `{{ }}`; `{!! !!}` nur für geprüftes HTML aus einem `HtmlString` mit escapten Teilen, eingetragen in
  `TemplateEscapingTest`. Attribute nie mit `{!! !!}`.
- Texte in JavaScript mit `@js()`, nie `'{{ … }}'`.
- Links aus Einstellungen nur mit `http`/`https`.

## Checkliste vor jedem Commit

Vor einem Commit, der die Oberfläche ändert, diese Punkte prüfen (Pull Requests: Haken „UI-Checkliste geprüft“):

1. Begriffe nach dem Glossar; Links heißen wie ihr Ziel.
2. Knöpfe sagen, was passiert; Titel nennen den Datensatz.
3. Pflichtfelder mit Stern; Fehler am Feld mit Feldnamen; Prüfung beim Verlassen, wo sinnvoll.
4. Sinnvolle Vorbelegung; Datum `TT.MM.JJJJ`.
5. Seltenes eingeklappt; lange Formulare mit Reitern oder Abschnitten und Entwurf.
6. Speichern nach N5/N7: Schalter sofort mit *Rückgängig*, Formulare mit *Speichern*, schwebender Knopf, Warnung beim Verlassen.
7. Schalter mit Folgen fragen erst und springen erst nach Bestätigung um; abhängige Schalter gesperrt.
8. Gefährliches unter *Weitere Aktionen*; Rückfragen nennen Folgen, Anzahl und Namen.
9. Listen: Suche/Filter bleiben, Chips, `FlagColumn` statt rotem X, leerer Zustand mit Erklärung und Aktion.
10. Handy (390 px): kein Querscrollen, 44-px-Klickflächen.
11. Tastatur: alles erreichbar, Fokus sichtbar; Kontrast 4,5:1.
12. Anrede einheitlich („Sie“, „du“ nur für Kinder im Portal); Texte in `lang/de` und `lang/en`.
13. Öffentlich: Name/Logo der Organisation, Datenschutz verlinkt, funktioniert ohne JavaScript.
14. Keine `{!! !!}` ohne Prüfung; Texte in JavaScript mit `@js()`.
15. Tests für das Verhalten; Doku in den drei Ebenen; CHANGELOG.
