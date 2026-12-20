# Vorlagen, Kopien, Termine und öffentliche Seiten

## Vorlagen und Kopien

- *Veranstaltungen → Veranstaltungsvorlagen*: alles, womit eine neue Veranstaltung beginnt (Rollen, Altersgrenzen, Preise, Ratenplan,
  Stornobedingungen, Fragen, Dokumente). Welche es am Anfang gibt, sagt die [Vorlage der Installation](../operations/installation.md#vorlagen).
- *Veranstaltungen → Veranstaltung anlegen* (ein Knopf mit Auswahl): *Leer beginnen*, *Aus Vorlage …* oder *Bestehende
  Veranstaltung als Vorlage verwenden …* (wie *Kopieren*). Das leere Formular hat oben auch *Vorlage (optional)*: Sie füllt das
  Formular vor, und Rollen, Preise, Ratenplan und Dokumente kommen mit der neuen Veranstaltung. *Kopieren* bei einer
  Veranstaltung erstellt die nächste; *Als Vorlage speichern* behält sie als Art.
- Alle Termine verschieben sich um gleich viele Tage – Kalendertage der eigenen Zeitzone, auch bei einer Veranstaltung, die nach
  Mitternacht beginnt; eine Uhrzeit bleibt über die Sommerzeit gleich. Rechnungen und Buchungen werden nie kopiert, Teilnehmende nur auf Wunsch
  ([unten](#teilnehmende-übernehmen)). Eine neue Veranstaltung ist ein Entwurf.

## Teilnehmende übernehmen

*Kopieren* und *Bestehende Veranstaltung als Vorlage verwenden …* fragen im zweiten Schritt, wer in der neuen Veranstaltung gleich angemeldet
sein soll – z. B. die Kinder des letzten Lagers samt Warteliste oder alle aus dem vorigen Kurs. Ohne Häkchen wird niemand übernommen.

1. **Rollen anhaken.** Daneben steht, wie viele einen Platz haben und wie viele warten. Wer abgesagt hat oder nicht erschienen ist, kommt nicht vor.
2. **Namen prüfen.** Angehakt sind alle, deren Alter zum neuen Termin passt. Haken lassen sich wegnehmen und bei zu alten oder zu jungen Personen
   setzen.
3. **Lesen, was passiert**: wer einen Platz bekommt und wer auf die Warteliste kommt. Angelegt wird erst mit dem letzten Knopf, z. B. *Anlegen und 38
   Personen übernehmen* – alles oder nichts.

| Bisher | In der neuen Veranstaltung |
|---|---|
| Platz (angemeldet, bestätigt oder teilgenommen) | ein Platz, in der Reihenfolge der bisherigen Anmeldung; sind alle vergeben, die Warteliste. Reserveplätze bleiben frei |
| Warteliste | Warteliste, mit dem bisherigen Datum und Vorrang: Niemand verliert den Platz in der Reihe |
| zu alt, zu jung, ohne Geburtsdatum | nur, wenn Sie die Person einzeln anhaken |
| anonymisiert, Löschung der Daten verlangt, Kind ohne erziehungsberechtigte Person | nie; der Grund steht dabei |

**Es geht leise zu.** Niemand bekommt eine Mail oder eine Rechnung, und Automatisierungen, die bei einer Anmeldung starten, laufen nicht. Solange die
neue Veranstaltung ein Entwurf ist, sehen die Übernommenen sie auch im Portal nicht. Mit dem Häkchen *Bestätigung senden* bekommt jede übernommene
Person (bei Kindern die erziehungsberechtigte) die übliche Bestätigung der Anmeldung mit ihrem Status, und die Anmeldung steht gleich im Portal.

Es gelten Preise und Raten der neuen Veranstaltung. Ein ermäßigter Preis, ein Reserveplatz und die Antworten auf Fragen der Anmeldung werden nicht
übernommen. An der alten Veranstaltung ändert sich nichts.

Teilnehmende übernehmen kann, wer die alte Veranstaltung bearbeiten darf. REST und MCP können dasselbe, mit Vorschau (`dry_run`,
[API](api.md#teilnehmende-übernehmen)).

## Status nach Termin

*Ankündigen am*, *Anmeldung öffnet* und *Anmeldung schließt* ändern den Status, ebenso der Beginn (*Läuft*) und das Ende
(*Beendet*). Jeder Termin wirkt einmal: Eine spätere Änderung von Hand bleibt. Jede Änderung steht im Audit-Protokoll.
Abgesagte Veranstaltungen bleiben unberührt; ein Termin, der während der Absage vergangen ist, wirkt nach *Findet doch statt*
nicht mehr ([Kalender](calendar.md#eine-veranstaltung-absagen)).

**Ohne eigenes Ende schließt die Anmeldung mit dem Beginn der Veranstaltung.** *Anmeldung schließt* übernimmt den Beginn, sobald Sie ihn
eintragen, und wandert mit, bis Sie eine andere Zeit eintragen; ein geleertes Feld heißt wieder: Beginn. Das gilt ebenso für Kopien,
wiederkehrende Termine, REST und MCP; eine Vorlage bleibt einfach ohne Ende.

Anmeldungen nach dem Beginn sind möglich (Nachmeldungen). Das Formular zeigt dann eine gelbe Warnung, die das Speichern nicht
verhindert, REST und MCP antworten mit `warnings`, und die Anmeldung bleibt bis dahin offen; danach gilt die Veranstaltung als *Läuft*.

**Auch beendete und archivierte Veranstaltungen bleiben unberührt.** Setzen Sie eine von Hand auf einen aktiven Status zurück – im
Formular, mit `PATCH /api/v1/events/{id}` oder MCP `update_event` –, gilt sie in diesem Moment als geprüft: Die
Termine, die vergangen sind, während sie beendet oder archiviert war, wirken danach nicht mehr und überschreiben den gewählten Status
nicht; spätere Termine wirken wie immer:

```text
 20. März irrtümlich „Beendet“ │ 1. April „Anmeldung öffnet“ │ 15. April von Hand zurück: Angekündigt │ 30. Juni schließt │ 17. Juli Beginn
                               │ (beendet: keine Wirkung)    │ bleibt Angekündigt                     │ (nur ab Offen)    │ → Läuft
```

Ein Wechsel zwischen zwei aktiven Status (z. B. *Offen* → *Angekündigt*) ist keine Prüfung: Die noch fälligen Termine wirken wie bisher.

## Dokumente und Bild

Dokumente (PDF, JPG, PNG, bis 10 MB) sind für Teilnehmende und ihre Erziehungsberechtigten im Portal sichtbar oder für alle auf
der öffentlichen Seite. Personen auf der Warteliste sehen sie nicht. Die Dateien werden nicht öffentlich gespeichert.

## Öffentliche Seite und Einbettung

*Öffentliche Seite* zeigt `/events/<id>`: Termine, Ort, Preise, Plätze, öffentliche Dokumente und die Schaltflächen zur Anmeldung.
Entwürfe und archivierte Veranstaltungen werden nie angezeigt.

Um die Seite oder ein öffentliches Formular auf Ihrer Website zu zeigen, hängen Sie `?embed=1` an die Adresse – in Kasmin ist
nichts einzurichten:

```html
<iframe src="https://club.example.org/f/alumni?embed=1" style="width:100%;height:900px;border:0"></iframe>
```

**Welche Seiten eingebettet werden dürfen** (vorher nur auf den Websites der Einstellung *Websites,
die öffentliche Seiten einbetten dürfen*, die es nicht mehr gibt). Mit `?embed=1` lässt die Seite das Logo und den Rahmen von
Kasmin weg, und der Browser erlaubt **jeder Website**, sie zu zeigen (`Content-Security-Policy: frame-ancestors *`, kein
`X-Frame-Options`):

| Seite | Mit `?embed=1` | Ohne `?embed=1` |
|---|---|---|
| öffentliche Veranstaltungsseite `/events/<id>` | jede Website | nur Kasmin selbst |
| öffentliches Formular `/f/<Adresse>`, auch die Antwort nach dem Absenden | jede Website | nur Kasmin selbst |
| Terminliste `/calendar` ([Kalender](calendar.md#terminliste-auf-der-website)) | jede Website | nur Kasmin selbst |
| alles andere: Anmeldung, Portal, Verwaltung, Installation, Registrierung, Bestätigungslinks, Systemseiten, API | nur Kasmin selbst | nur Kasmin selbst |

Warum dieselben öffentlichen Seiten ohne `?embed=1` bei Kasmin bleiben: Sie sind die vollständigen Seiten mit Logo und Links für
das Browserfenster; niemand braucht sie in einem Frame, und jede Seite, die nicht für Frames gedacht ist, aus ihnen
herauszuhalten, ist der einfachste Schutz gegen eine Website, die eine Seite von Kasmin unter ihre eigenen Knöpfe legt
(Clickjacking).

**Eine eingebettete Seite ist immer ein Gast.** Der Browser schickt das Sitzungs-Cookie von Kasmin nie in einen Frame einer
anderen Website: Das Cookie hat `SameSite=Lax` (Kasmin bleibt bei `lax`, auch wenn in `.env` `SESSION_SAME_SITE=none` steht).
Wer bei Kasmin angemeldet ist, sieht das eingebettete Formular genau wie eine fremde Person; es kann von der Anmeldung nichts
lesen oder ändern.

**Formulare im Frame** funktionieren ohne dieses Cookie:

```
  Website des Vereins ── iframe ──► /f/alumni?embed=1 (Gast, kein Cookie)
                                       │ absenden
                                       ▼
                 POST /f/alumni?embed=1 ── kein CSRF-Token nötig für /f/…
                                       ├─ Honeypot, Rechenaufgabe (etwa eine Sekunde), 5 pro Minute und Adresse
                                       ├─ Fehler → das Formular noch einmal, mit den Meldungen, im Frame
                                       └─ gut    → „Danke“, im Frame; die Bestätigungsmail folgt
```

Die öffentlichen Formulare brauchen kein CSRF-Token (es gibt keine Anmeldung, die missbraucht werden könnte); die Rechenaufgabe,
ein verstecktes Feld für Bots und die Grenze von 5 Sendungen pro Minute und Adresse schützen sie – im Frame wie überall. Ein
**Registrierungsformular** (Art *Registrierung*) geht mit der Seite des Codes weiter, die die Sitzung braucht: Eingebettet wird
es im ganzen Fenster gesendet (`target="_top"`), wo Kasmin selbst die Website ist. Auch die Anmeldung von Kindern öffnet sich
außerhalb des Frames, weil sie einen Zugang braucht.
