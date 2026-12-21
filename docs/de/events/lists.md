# Listen und Exporte

## Listen einer Veranstaltung

Die Listen sind ein **Reiter der Veranstaltung**: Öffnen Sie ihn mit **Listen** in der Zeile der Veranstaltungsliste oder oben in der
Veranstaltung. Wählen Sie die Liste und bei Bedarf eine Rolle. Jede Liste lässt sich als PDF (zum Drucken), XLSX oder CSV öffnen. Angeführt
werden nur Personen, die teilnehmen (angemeldet, bestätigt, teilgenommen).

Wer nur die Gesundheitsdaten einer Veranstaltung sehen darf, findet sie ebenfalls in der Veranstaltungsliste, mit **Listen** als einziger
Aktion; von der Veranstaltung selbst sieht diese Person nichts weiter.

Angeboten wird eine Liste nur, **wenn es etwas zu zeigen gibt**: die Buslisten mit gebuchtem Bus, die Einteilungen, sobald es eine gibt. Öffnen
Sie eine andere über eine alte Adresse, steht dort, warum es sie nicht gibt. Auch eine leere Liste sagt, warum sie leer ist, z. B. *Alle fahren
mit dem Bus*.

| Liste | Inhalt | Sichtbar für |
|---|---|---|
| Teilnehmende | Name, Geschlecht, Geburtsdatum, Alter, Rolle, Status, Erziehungsberechtigte – und die [Stammdatenfelder](../people/person-fields.md), die Sie wählen | Administration, Vorstand, Leitung, Gesundheitsdaten |
| Anwesenheitsliste (zum Unterschreiben) | Nummer, Name, die Spalten, die Sie wählen (z. B. eine Vollmacht), und eine Spalte zum Unterschreiben – siehe [unten](#anwesenheitsliste-zum-unterschreiben) | ebenso |
| Kennzahlen für die Teambesprechung | pro Rolle: Anzahl nach Geschlecht, gesamt, schon dabei gewesen, neu, Warteliste – nur Zahlen, keine Namen | dieselben |
| Kontakte | Erziehungsberechtigte mit Telefon und E-Mail; bei Personen ohne Erziehungsberechtigte ihre eigenen | dieselben |
| Busliste (mit [gebuchtem Bus](events.md#bus)) | alle, die mit dem Bus fahren: erziehungsberechtigte Person mit Telefon, Kästchen zum Abhaken für Hin- und Rückfahrt | dieselben |
| Nicht im Bus (mit gebuchtem Bus) | alle, die nicht mit dem Bus fahren: erziehungsberechtigte Person mit Telefon, Erwachsene mit ihrem eigenen | dieselben |
| Gruppen, Zimmer, Dienste (sobald es eine [Einteilung](events.md#gruppen-zimmer-und-dienste) gibt) | jede Einteilung der Veranstaltung mit ihren Gruppen oder Zimmern und den Personen darin | dieselben |
| Geburtstage während der Veranstaltung | Geburtstage während der Veranstaltung | dieselben |
| Antworten (mit Fragen) | nicht vertrauliche Antworten auf die Fragen der Veranstaltung und der Formulare ohne Gesundheitsdaten, z. B. die Anreise; *Fehlt noch*, wo eine Antwort erwartet wird | dieselben |
| Fehlende Formulare (mit einem Formular, das für Veranstaltungen verlangt wird) | Status und Telefonnummer, keine Gesundheitsdaten | dieselben |
| Mitglieder für die Dauer der Veranstaltung (mit so einer Rolle) | alle in einer Rolle, die Nicht-Mitglieder für die Dauer zu Mitgliedern macht: die Mitgliedschaft (oder *schon Mitglied*), wann und von wem zugestimmt wurde, und der Text ([Mitgliedschaft für die Dauer einer Veranstaltung](../people/memberships.md)) | dieselben |
| Notfallkontakte (wenn danach gefragt wird oder jemand welche hat) | pro Person ihre Notfallkontakte mit Telefonnummer | **nur Administration und Gesundheitsdaten** |
| Änderungen seit der letzten Veranstaltung (wenn jemand schon bei einer früheren dabei war) | Feld und neuer Wert | **nur Administration und Gesundheitsdaten** |

- Alles andere – auch Küche, Medizinisches und Medikamente – sind [eigene Listen](#eigene-listen): vorbereitet und änderbar.
- *Notfallkontakte* zeigt pro Person zuerst ihre erziehungsberechtigte Person, dann die weiteren Kontakte der Person (z. B. die
  andere erziehungsberechtigte Person eines Kindes) und die, die ihre erziehungsberechtigte Person eingetragen hat, jeden einmal – wie die Mappe der Veranstaltung und das
  Sicherheitsblatt (siehe [Familien](../people/families.md#notfallkontakte)).
- Werte, die sich seit der letzten Veranstaltung der Person geändert haben, sind hervorgehoben.
- Jede Ansicht und jeder Export einer vertraulichen Liste wird protokolliert (ohne die Werte).

### Eigene Listen

Was die eingebauten Listen nicht zeigen, stellen Sie selbst zusammen: **Eigene Liste anlegen** im Reiter *Listen*, z. B. *Führerschein*, *Instrumente* oder
*Leihausrüstung*. Die Liste gibt es danach bei jeder Veranstaltung, jeweils mit deren Teilnehmenden. *Liste bearbeiten* und *Liste löschen* (unter *Weitere
Aktionen*) stehen dort, solange die Liste gewählt ist. Dafür braucht es das Recht *Einstellungen: Bearbeiten*.

**Vorbereitet** sind mit den Inhalten für Vereine mit Kindern *Küche*, *Medizinisches*, *Medikamente* und *Einwilligungen*, mit jenen für Ferienlager auch
*Versicherung* und *Schwimmen*, alle aus dem Sicherheitsblatt. Sie sind Listen wie alle anderen: Nehmen Sie Spalten dazu, benennen Sie sie um oder löschen Sie
sie. *Kinder-Inhalte anlegen* und *Ferienlager-Inhalte anlegen* (*Administration → Globale Einstellungen*) legen an, was mit diesem Namen fehlt, und nehmen neue
Fragen des Sicherheitsblatts in die vorbereiteten Listen auf; eine selbst angelegte Liste mit demselben Namen bleibt, wie sie ist.

Eine Liste, die bei einer Veranstaltung nichts zeigt, z. B. weil ihr Formular ausgeschaltet ist, steht nur für jene in der Auswahl, die Listen verwalten: hinter dem Namen mit
*(hier ohne Inhalt)*. Dort lässt sie sich ändern oder löschen.

- **Spalten** in Ihrer Reihenfolge (ziehen oder mit den Pfeilen verschieben): Angaben der Person und ihrer erziehungsberechtigten Person, Rolle, Status,
  Gruppe oder Zimmer, Notfallkontakte, [Stammdatenfelder](../people/person-fields.md) und die Fragen Ihrer Formulare. Eine Frage der Anmeldung erscheint nur bei
  Veranstaltungen, die sie stellen; ein Stammdatenfeld mit eigenem Leserecht sieht nur, wer das Recht hat.
- **Wer auf der Liste steht**: alle, nur Teilnehmende oder nur das Team.
- **Nur Personen mit Angabe**: Wer überall *Nichts zu melden* gewählt hat (z. B. *Keine*) oder eine freiwillige Frage leer lässt, fehlt. Wer **noch nicht
  geantwortet** hat, bleibt mit *Fehlt noch* auf der Liste ([„Keine“ ist nicht „keine Antwort“](forms.md#keine-ist-nicht-keine-antwort)).
- **Vertraulich** ist eine Liste von selbst, sobald eine Spalte vertraulich ist (Gesundheit, Ausweis- oder Versicherungsnummern, Notfallkontakte); der Dialog nennt
  den Grund. Sonst entscheidet das Häkchen. Eine vertrauliche Liste sieht nur, wer Gesundheitsdaten sehen darf, und jede Ansicht steht im Protokoll. Wird eine
  Frage später vertraulich, gilt das sofort auch für die Liste. Antworten aus einem Formular mit Gesundheitsdaten – auch gewöhnliche, z. B. zum Schwimmen –
  gibt nur frei, wer Gesundheitsdaten sehen darf; eine Liste damit geht nie von selbst auf, auch nicht, wenn eine Frage aus dem Formular entfernt wird.
- **Geändertes** seit der letzten Veranstaltung der Person ist hervorgehoben und bleibt auf der Liste, auch wenn jetzt *Keine* dort steht.

Unter der Liste steht, bei wie vielen Personen noch Angaben fehlen und wie viele nicht auf der Liste stehen, weil keine der Fragen sie betrifft (auch in PDF und XLSX;
eine CSV-Datei enthält nur die Tabelle):

```text
 Küche (nur Personen mit Angabe)
 Vorname   Nachname   Ernährung            Allergien
 Anna      Berger     Keine Einschränkung  Ja, und zwar: Nüsse
 Ben       Huber      Fehlt noch           Fehlt noch             ← hat noch nicht geantwortet: bitte nachfragen
 Eine Person hat noch nicht alles angegeben („Fehlt noch“).
 8 Personen stehen nicht auf der Liste: Keine dieser Fragen gilt für sie.   ← z. B. das Team: nicht gefragt, nicht „nichts“
```

REST und MCP: [Listen einer Veranstaltung](../api/rest.md#listen-einer-veranstaltung).

### Liste und Rolle wählen (durchsuchbar)

Die beiden Felder oben sind **durchsuchbare Auswahllisten**: Ein Klick oder die Tab-Taste ins
Feld öffnet die ganze Auswahl; Tippen filtert sie – *bus* findet *Busliste* und *Nicht im Bus*, Groß- und
Kleinschreibung und Akzente sind egal. Gewählt werden kann nur ein Eintrag der Liste: mit den Pfeiltasten und Enter, per Klick
oder am Handy durch Antippen. Escape, Tab oder das Verlassen des Felds ohne Auswahl stellen den gewählten Eintrag wieder her.
Beispiel:

```text
 Liste                         Rolle
 [ bus                    ]    [ Alle Rollen ]
 ┌──────────────────────────┐
 │ Busliste                 │  ← Pfeiltasten, Enter
 │ Nicht im Bus             │
 └──────────────────────────┘
```

Dieselbe durchsuchbare Auswahl gibt es
unter *Statistik* (Veranstaltung, Rolle), in der Vorschau einer Mailvorlage (Veranstaltung) und unter *Finanzen → Berichte*
(Periode, Kostenstelle, Konto); und jede Auswahl der Verwaltung,
deren Einträge mit den Jahren mehr werden – Veranstaltungen, Gruppen, Veranstaltungsreihen, Veranstaltungsvorlagen,
Mailvorlagen, Formulare, öffentliche Formulare, Mitgliedschaftsarten, Konten, Kostenstellen, Fonds, Perioden –,
lässt sich durch Tippen durchsuchen (ein Test prüft diese Regel auch für neue Auswahlfelder).

### Fragen der Veranstaltung in den Listen Küche und Medizinisches

Vereine ohne Sicherheitsblatt – oder Ferienlager, die etwas nur für eine Veranstaltung fragen – fragen *Ernährung* oder *Allergien* als Frage der Veranstaltung.
Nehmen Sie diese Frage als Spalte in die Liste *Küche* auf (*Liste bearbeiten*): Sie steht dort bei jeder Veranstaltung, deren Anmeldung sie stellt, für die Rollen,
die gefragt werden (andere zeigen „–“). Mit *Nur Personen mit Angabe* führt die Liste eine Person an, wenn eine ihrer Spalten etwas sagt **oder eine Antwort
fehlt**. Nicht dabei ist nur, wer überall *Nichts zu melden* gewählt hat, z. B. *Keine*, *Alles* oder *Keine Einschränkung*
([„Keine“ ist nicht „keine Antwort“](forms.md#keine-ist-nicht-keine-antwort)):

```
  Küche – Klausur 2027                          Sicherheitsblatt      Frage der Veranstaltung
  Vorname  Nachname   Ernährung (Blatt)  Allergien (Blatt)     Essen (Frage)
  Sam      Doe        –                  –                     Vegetarisch    ← Gast, bei der Anmeldung gefragt
  Tom      Team       Vegan              Ja, und zwar: Wespen  –              ← Team: nicht gefragt, eigenes Sicherheitsblatt
  Kim      Ash        Fehlt noch         Fehlt noch            –              ← noch nicht ausgefüllt: bitte nachfragen
  (Pat Plain: Blatt gilt nicht, „Alles“ geantwortet → nicht angeführt)
```

Das gilt mit und ohne Kinder und Erziehungsberechtigte. Eine Frage auf ein [Stammdatenfeld](forms.md#fragen-die-in-stammdatenfelder-schreiben)
erscheint nur für Personen, die das Feld sehen dürfen.

### Stammdatenfelder in der Liste der Teilnehmenden

In der Liste *Teilnehmende* wählen Sie unter *Stammdatenfelder als Spalten* Felder aus (mehrere auf einmal); sie werden
weitere Spalten, auch im PDF, XLSX und CSV. Angeboten und exportiert werden nur Felder, die der Benutzer sehen darf – ein
Feld des Bereichs *Gesundheitsdaten* fehlt für den Vorstand. Beispiel: *Schlafplatz* und *Mitgliedsnummer* für die Zimmerliste
eines Treffens. REST: `GET /api/v1/events/{id}/lists/participants?fields=Schlafplatz,Mitgliedsnummer` (mit den Scopes der
Felder), MCP `get_event_list` mit `fields`.

## Anwesenheitsliste zum Unterschreiben

Für **jede Veranstaltung** – die Generalversammlung, einen Kurs, das Ferienlager – druckt die Liste
*Anwesenheitsliste (zum Unterschreiben)* die Teilnehmenden mit einer Spalte **Unterschrift**: als PDF (eine Zeile mit 8 mm je
Person, damit Platz zum Unterschreiben ist), XLSX oder CSV.

**Spalten.** Nummer und Name immer; unter *Spalten* wählen Sie weitere (mehrere auf einmal):

| Spalte | Zeigt |
|---|---|
| Rolle, Status | wie in der Liste der Teilnehmenden (*nicht angemeldet* für Mitglieder einer Gruppe, siehe unten) |
| Geburtsdatum, Alter, Geschlecht, Erziehungsberechtigte | der Person; das Alter bei der Veranstaltung |
| Telefon, E-Mail, Adresse | der Person selbst |
| Stammdatenfelder | nur Felder, die Sie sehen dürfen – ein Feld des Bereichs *Gesundheitsdaten* nur mit dem Recht *Gesundheitsdaten* |
| Fragen der Veranstaltung | die Antworten der Anmeldung, z. B. *Ich bevollmächtige … für mich abzustimmen* |

Ohne Auswahl hat die Liste nur die **Rolle**. Für eine Vollmacht wählen Sie die Frage als Spalte dazu; die Auswahl bleibt in der Adresse der
Seite. **Vertrauliche Fragen** (Gesundheit, Ausweis) werden nie angeboten: Die Liste geht durch den Saal.

**Ein Teil je Gruppe.** Unter *Ein Teil je Gruppe* wählen Sie Gruppen von Personen (z. B. *Gruppe Nord*, *Gruppe Süd* einer
Kleingartenanlage): Jede Gruppe bekommt eine eigene Seite mit ihren Mitgliedern, die teilnehmen – Mitglieder am Tag der
Veranstaltung –, und angemeldete Personen, die in keiner dieser Gruppen sind, kommen zuletzt (*In keiner dieser Gruppen*). *Auch
Mitglieder dieser Gruppen, die nicht angemeldet sind* fügt sie mit dem Status *nicht angemeldet* dazu – so steht auf der Liste
einer Generalversammlung jedes stimmberechtigte Mitglied, und die Anmeldung bringt nur die Vollmacht dazu. **Leere Zeilen** (bis
50) am Ende jedes Teils lassen Platz für Personen, die unangemeldet kommen. Gruppen und ihre Mitglieder brauchen den Bereich
*Personen* (für alles); eine Leitung einer Veranstaltung bekommt nur die Liste ihrer Teilnehmenden.

```
 Anwesenheitsliste (zum Unterschreiben)
 Generalversammlung 2027 · 20. März 2027 18:00 · Vereinshaus · Veranstaltet von: Robin Birch

 Gruppe Nord
 Nr.  Name          Rolle     Ich bevollmächtige …   Unterschrift
 1    Example Ash   Mitglied  Bo Birch               ______________
 2    Example Bo    Mitglied                         ______________
 3    Absent Fay              (nicht angemeldet)     ______________
 4                                                   ______________   ← leere Zeile
 3 Personen
                                         ─── Seitenumbruch ───
 Gruppe Süd
 1    Example Cy    Mitglied                         ______________
```

Downloads stehen im Protokoll (`list.exported`). REST: `GET /api/v1/events/{id}/lists/attendance` mit `columns` (`role`,
`status`, `birth_date`, `age`, `gender`, `guardians`, `phone`, `email`, `address`, `field:<id>`, `question:<form>:<key>` – die
Antwort nennt sie in `columns`), `groups` und `members` (mit `people:read`) und `blank`; die Teile stehen in `sections`. Die Datei:
`GET /api/v1/events/{id}/lists/attendance/export?format=pdf` (auch `xlsx`, `csv`, und für jede andere Liste). MCP:
`get_event_list` mit denselben Auswahlen, die Datei mit `export_event_list` (`format` = `pdf`, `xlsx` oder `csv`, siehe
[Dateien über MCP](../api/ai-assistants.md#dateien-über-mcp)).

## Mappe der Veranstaltung

*Mappe der Veranstaltung* im Reiter *Listen*: eine Seite pro Kind mit Notfallkontakten und Sicherheitsblatt, als vertraulich gekennzeichnet und
protokolliert. Die Adresse `/admin/events/<event>/folder/<person>` liefert die Seite eines Kindes. Den Knopf sieht nur,
wer die Gesundheitsdaten der Veranstaltung sehen darf (Bereich *Gesundheitsdaten*).

### Bis 30 Kinder sofort, mehr im Hintergrund

Die PDF-Bibliothek baut ein PDF im Speicher und in der Zeit **einer Anfrage**; eine Mappe in einem Stück würde ab etwa 200 Kindern
länger als 30 Sekunden dauern. Deshalb entsteht die
Mappe der Veranstaltung mit **mehr als 30 Teilnehmenden** **im Hintergrund** in **Blöcken zu 30 Kindern**, jeder Block als eigenes PDF, und
am Ende werden die Blöcke zu **einer Datei** **zusammengefügt** – genauso wie das
[Briefe-PDF](../communication/letters.md#2a-mehr-als-40-briefe-im-hintergrund). Jeder Block bleibt weit unter den Grenzen eines
Webhosters (etwa 3 Sekunden und 50 MB von 128 auf dem Testserver); so funktioniert die Mappe der Veranstaltung für jede Zahl von Kindern
mit **128 MB** und **30 Sekunden** je Anfrage. Bis 30 Teilnehmende lädt der Knopf die Mappe wie bisher sofort herunter; die
**Seite eines Kindes** entsteht immer sofort.

```text
Mappe der Veranstaltung erstellen (300 Kinder)
  │
  ├─ der Klick: so viele Blöcke, wie in seine 20 Sekunden passen – auf dem Testserver 6 Blöcke (Kinder 1–180), ~17 s
  │                                            ──► „Mappe der Veranstaltung wird erstellt … (Block 7 von 10)“
  │
  ├─ wer zuerst kommt, macht die nächsten Blöcke, jeweils mit den Rechten der startenden Person:
  │     der Reiter „Listen“ (er fragt alle 5 Sekunden von selbst nach, solange er offen ist)
  │     der Cronjob (bei jedem Lauf, innerhalb seines Zeitbudgets)
  │     die API (POST /event-folder/jobs/{number}/continue)
  │
  ├─ Blöcke 7 … 10 (Kinder 181–300)
  ├─ Zusammenfügen: eine Datei, 300 Seiten
  │
  └─ fertig ──► der Reiter „Listen“ zeigt „Mappe der Veranstaltung herunterladen“ · die Glocke oben zeigt
                „Mappe der Veranstaltung fertig: Ferienlager 2027, 300 Seiten – herunterladen“
```

**Was Sie sehen:** Auf *Listen* steht unter den Knöpfen der Liste die Zeile **Mappe der Veranstaltung**; bei mehr als 30 Teilnehmenden
mit dem Hinweis *Mehr als 30 Teilnehmende: Die Mappe der Veranstaltung wird im Hintergrund … erstellt* und dem Knopf **Mappe der Veranstaltung
erstellen**. Der Klick selbst macht so viele Blöcke, wie in die Zeit seiner Anfrage passen; dann meldet Kasmin *Die
Mappe der Veranstaltung mit 300 Teilnehmenden wird im Hintergrund erstellt (10 Blöcke)*, und die Zeile zeigt *Mappe der Veranstaltung wird erstellt …
(Block 7 von 10)*; solange sie entsteht, fragt die Seite alle 5 Sekunden von selbst nach (kein Neuladen nötig) und macht den
nächsten Block selbst. Ist sie fertig: *Fertig: 300 Seiten von 300 Teilnehmenden. Die Datei wird am 15.07.2027 10:15
gelöscht* mit den Knöpfen **Mappe der Veranstaltung herunterladen** und **Neu erstellen** (für eine frische Mappe nach Änderungen an
Sicherheitsblättern).

**Die Glocke:** Wer die Mappe der Veranstaltung gestartet hat – und wer *Mappe der Veranstaltung erstellen* geklickt hat, während sie entstand –, findet
*Mappe der Veranstaltung fertig* (oder *gescheitert*) an der Glocke rechts oben, mit dem Link zum Herunterladen, auf jeder Seite der
Verwaltung (siehe [Briefe → die Glocke](../communication/letters.md#2a-mehr-als-40-briefe-im-hintergrund)). Der Text nennt die
Veranstaltung und die Zahl der Seiten, nie einen Namen oder Gesundheitsdaten.

**Eine Mappe der Veranstaltung je Veranstaltung:** Während die Mappe der Veranstaltung einer Veranstaltung entsteht, bekommt ein zweiter Klick – ein
Doppelklick, ein zweiter Tab, eine zweite Person, die API – die **laufende**, keine zweite. Alle, die die Gesundheitsdaten der
Veranstaltung sehen dürfen, sehen sie im Reiter *Listen* und dürfen sie herunterladen, egal wer sie gestartet hat.

**Welche Kinder:** Die Mappe der Veranstaltung nimmt die Teilnehmenden der Veranstaltung (angemeldet, bestätigt, teilgenommen) **beim
Start**, nach Namen, und behält diese Liste (nur ihre Nummern) für ihre Blöcke – ein Kind, das **abgemeldet** wird, bevor sein
Block entsteht, bekommt keine Seite; ein **inzwischen angemeldetes** Kind ist in der nächsten Mappe der Veranstaltung. **Endet** die
Mappe der Veranstaltung – fertig, gescheitert oder gelöscht –, wird die Liste sofort gelöscht, und nur die **Zahl** der Personen bleibt
(z. B. *300 Teilnehmende* auf der Seite und `people` in der API). Teilnehmende ohne ein
Sicherheitsblatt, das für sie gilt, bekommen keine Seite; die Zeile sagt dann z. B. *(2 Teilnehmende ohne
Sicherheitsblatt haben keine Seite)*.

**Rechte:** Jeder Block entsteht mit den Rechten **der Person, die die Mappe der Veranstaltung gestartet hat** – auch wenn der Cronjob oder
die Seite einer Kollegin ihn macht. Die Person braucht die Gesundheitsdaten der Veranstaltung (Bereich *Gesundheitsdaten*, für alle
Veranstaltungen oder als Leitung dieser einen); ein API-Token braucht `events:read` und `health:read` mit dem Schalter
*Gesundheitsdaten* (ein KI-Assistent zusätzlich die KI-Verarbeitung aller Daten). Wer sie verloren hat (Rolle
entzogen, Anmeldung gesperrt, Token widerrufen oder sein Schalter ausgeschaltet), beendet die Mappe der Veranstaltung: *gescheitert*.

**Wo die Datei liegt, und wie lange:** im **privaten Speicher** von Kasmin (`storage/app/private/print-jobs/`), nicht aus dem
Web erreichbar. Die Blöcke werden gelöscht, sobald sie zusammengefügt sind; die Datei **24 Stunden** nach dem Fertigstellen
(sie enthält Gesundheitsdaten); dann verschwindet die Zeile von der Seite, und die API antwortet *gelöscht* (`410`); nach 30
Tagen vergisst Kasmin den Auftrag. Wird ein Kind der Datei **anonymisiert** – oder seine **erziehungsberechtigte Person**, deren
Name, Telefon und E-Mail auf der Seite des Kindes stehen –, enden die Mappen der Veranstaltung mit dieser Seite sofort: Eine fertige Datei wird
gelöscht, eine entstehende scheitert (eine fertige Mappe der Veranstaltung kennt ihre Personen nicht mehr; ihre Datei wird gelöscht, wenn die
Person für ihre Veranstaltung in irgendeinem Status angemeldet ist – lieber einmal zu oft). Zwei weitere Fälle löschen eine Datei
sofort:

- **Neu erstellen:** Während die neue Mappe der Veranstaltung entsteht, lässt sich die vorherige noch herunterladen; sobald die neue
  **fertig** ist, wird die Datei der vorherigen gelöscht – nie zwei Kopien mit Gesundheitsdaten für einen Tag. Beispiel: Mappe A
  fertig am Montag 10:00, *Neu erstellen* am Dienstag 9:00, fertig um 9:02 → Datei A wird um 9:02 gelöscht (nicht erst Dienstag
  10:00).
- **Veranstaltung gelöscht:** Die Dateien ihrer Mappen der Veranstaltung – fertige und entstehende – werden mit ihr sofort gelöscht, nicht
  erst beim nächsten Lauf des Cronjobs.

```text
 Montag 10:00      Mappe A fertig ─────────────── Datei A (24 h)
 Dienstag 9:00     Neu erstellen: Mappe B entsteht   (A lässt sich noch herunterladen)
 Dienstag 9:02     Mappe B fertig ──► Datei A sofort gelöscht, nur Datei B bleibt
 Veranstaltung gelöscht ──────────► Dateien A und B sofort gelöscht
```

**Jeder Download** steht im Audit-Protokoll (`event_folder.exported`,
Bereich *Gesundheitsdaten*: wer, welche Veranstaltung, welche Datei und wie viele Seiten – keine Namen, keine Werte).

**Wenn es scheitert:** Ein Block, den der Server dreimal ohne Ende abbricht (seine Zeit- oder Speichergrenze), beendet die
Mappe der Veranstaltung als *gescheitert*, und ihre Dateien werden gelöscht – starten Sie sie neu. Das Zusammenfügen prüft jeden Teil: Ein
fehlender oder kaputter Teil oder eine volle Platte beendet sie als *gescheitert* – nie eine Datei, der Seiten fehlen.

**Wie lange es dauert** (gemessen im CI-Job *Webhoster limits* mit 128 MB und 30 Sekunden, ein Sicherheitsblatt mit fünf
Antworten je Kind: etwa 3 Sekunden und 50 MB je Block zu 30):

| | 100 Kinder (4 Blöcke) | 300 Kinder (10 Blöcke) | 1.000 Kinder (34 Blöcke) |
|---|---|---|---|
| Reiter *Listen* offen | fertig im Klick (etwa 12 Sekunden) | etwa 30 Sekunden | etwa 2 Minuten |
| Seite nach dem Klick geschlossen, Cronjob **jede Minute** | fertig im Klick | etwa 1 Minute | etwa 4–5 Minuten |
| Seite nach dem Klick geschlossen, Cronjob **alle 5 Minuten** | fertig im Klick | etwa 5 Minuten | etwa 20 Minuten |

Eine Anfrage oder ein Lauf des Cronjobs arbeitet höchstens ihr Zeitbudget lang (20 Sekunden bei den üblichen 30; ein Lauf des
Cronjobs das, was die anderen Aufgaben von seinem Budget übrig ließen) und macht einen weiteren Block nur, wenn er noch in die
Zeit und den Speicher passt: etwa sechs Blöcke je Anfrage auf dem Testserver, weniger auf einem langsameren – mindestens einen.
Längere Sicherheitsblätter (mehr Fragen, lange Antworten) machen einen Block langsamer; ein Block zu 30 hat dafür Platz
(dreimal so langsam sind immer noch etwa 10 Sekunden).

**REST-API und MCP:** `POST /api/v1/events/{id}/folder/jobs` startet sie (oder gibt die laufende), `GET
/api/v1/event-folder/jobs/{number}` sagt, wie weit sie ist, `POST …/continue` macht die nächsten Blöcke, `GET …/download` gibt
die Datei ([API](../api/rest.md#listen-einer-veranstaltung)). `GET /api/v1/events/{id}/folder` gibt die Mappe nur bis 30
Teilnehmende sofort (mehr: `422` mit `"error": "too_large"`); mit `?person=` die Seite eines Kindes. KI-Assistenten können die
Mappe der Veranstaltung starten und verfolgen (`start_event_folder_job`, `get_event_folder_job`, `continue_event_folder_job`); sie bekommen
auch die Datei (`download_event_folder_job`, sofort `download_event_folder`), mit denselben Rechten wie REST – die
Gesundheitsdaten gehen dann an den Anbieter des Assistenten ([Dateien über MCP](../api/ai-assistants.md#dateien-über-mcp)).

## Exporte

Die Schaltfläche *Export* bei Personen, Gruppen, Veranstaltungen, Rechnungen, Zahlungen, Rückzahlungen, Einwilligungen, Aussendungen, Mailprotokoll und
Audit-Protokoll exportiert, was die Tabelle zeigt – mit der aktuellen Suche, den Filtern und Spalten. XLSX und CSV bis 5000 Einträge, PDF bis
1000. Exporte werden protokolliert. Eingegebener Text wird nie als Formel einer Tabellenkalkulation ausgeführt.

## Aktionen für ausgewählte Zeilen

Haken Sie Zeilen in *Personen* oder bei den Anmeldungen einer Veranstaltung an; der Knopf über der Liste nennt dann die Auswahl
(*Aktionen für 3 Personen*). Wählen Sie dort:

- **Zu einer Gruppe hinzufügen / Aus einer Gruppe entfernen** – für Gruppen, die von Hand gefüllt werden.
- **An die Auswahl schreiben** – legt eine Aussendung als Entwurf für genau diese Personen an; Vorschau, Freigabe und Versand folgen dort
  ([Mail](../communication/mail.md)).
- **Platz anbieten** – bietet diesen Personen einen Platz einer Veranstaltung an, die Sie bearbeiten dürfen
  ([Plätze anbieten](events.md#plätze-anbieten)).

### Mehrere auf einmal ändern

Ein zweiter Knopf, **3 ändern**, setzt Eigenschaften für alle angehakten Zeilen zugleich. Das Fenster zeigt jede Eigenschaft, die
sich für alle setzen lässt; haken Sie an, was sich ändern soll – was nicht angehakt ist, bleibt, wie es ist. Vor dem Speichern sagt
*Was passiert*, wie viele Zeilen sich ändern und welche nicht, mit dem Grund (z. B. *1 nicht: Ben Child – Warteliste hat eine
eigene Aktion*). Höchstens 500 auf einmal (Personen: 200); bei mehr filtern Sie enger.

| Liste | Eigenschaften |
|---|---|
| Anmeldungen einer Veranstaltung | Status (*Angemeldet*, *Bestätigt*, *Teilgenommen*, *Nicht erschienen* – Automationen starten wie bei einer einzelnen Änderung), Bus |
| Personen | *Per Post*, eigene Felder der Arten Text, Zahl, Datum und Auswahl (keine eindeutigen, keine automatischen Nummern, keine Felder eines anderen Bereichs wie Gesundheit) |
| Buchungen | Kostenstelle, Konto – mit Grund ([Buchhaltung](../accounting/chart-of-accounts.md#mehrere-buchungen-auf-einmal-ändern)) |
| Auslagen (nur eingereichte) | Konto, Kostenstelle, Veranstaltung |
| Lieferantenrechnungen (nur offene) | Fälligkeit |

Beispiel: Nach dem Ferienlager die Anmeldungen nach der Rolle *Kind* filtern, alle anhaken, *60 ändern* → *Status* anhaken →
*Teilgenommen*. Warteliste, Platzangebote und Abmeldungen behalten ihre eigenen Aktionen. REST und MCP haben diese Funktion noch nicht.

## Filter

- **Suche, Filter und Sortierung bleiben**, solange Sie angemeldet sind: Laden Sie die Seite neu oder öffnen Sie eine Person und
  kehren zurück – die Liste ist, wie Sie sie verlassen haben. Jeder aktive Filter ist ein Chip über der Liste; sein × entfernt
  ihn, *Alle Filter löschen* entfernt alle. Die Zahl am Filterknopf zeigt, wie viele Filter an sind.
- **Am Handy** zeigt eine Liste je Zeile Namen, Status und die wichtigste Zahl (Personen: Name, Alter und Mitgliedschaft);
  tippen Sie auf die Zeile, um sie zu öffnen. Die übrigen Spalten erscheinen am Tablet oder Computer. Unter einer Person sind die
  Abschnitte (Mitgliedschaften, Rollen, …) eine Auswahlliste *Abschnitt*.

- Für eine dauerhafte Auswahl von Personen legen Sie eine [Gruppe mit Regeln](../people/groups.md) an: Sie enthält immer, wer gerade passt.
- Personen lassen sich nach dem **Alter an einem Tag** filtern (*Alter am*, von, bis; leer: heute) und nach ihren **Teilnahmen**:
  vergangene Veranstaltungen einer Reihe oder aller Reihen, als Teilnahme oder im Team, mindestens und höchstens. Die Spalte
  *Teilnahmen* (im Spaltenmenü einblenden) zählt genau, was der Filter zählt. Es zählen angemeldete, bestätigte und teilgenommene
  Anmeldungen vergangener Veranstaltungen, jede Veranstaltung einmal.
- Dazu geht jede Kombination von Bedingungen (UND, ODER, NICHT): Name, Geburtsdatum, Gruppen,
  Ort, Mitgliedsart, Rolle, Veranstaltung und Status bei einer Veranstaltung; *Hat Erziehungsberechtigte* und *Ist erziehungsberechtigt*
  nur, solange *Kinder und Erziehungsberechtigte verwenden* an ist. Antworten aus Formularen sind verschlüsselt und lassen sich nicht filtern.

[Technische Details →](../administration/dashboard.md)
