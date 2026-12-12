# Vorlagen, Kopien, Termine, öffentliche Seiten und Runden

## Vorlagen und Kopien

- *Veranstaltungen → Veranstaltungsvorlagen*: alles, womit eine neue Veranstaltung beginnt (Rollen, Altersgrenzen, Preise, Ratenplan,
  Stornobedingungen, Fragen, Dokumente, Runden). Mit den Standardinhalten werden drei Arten angelegt.
- *Veranstaltungen → Veranstaltung erstellen* (seit N4 ein Knopf mit Auswahl): *Leer beginnen*, *Aus Vorlage …* oder *Bestehende
  Veranstaltung als Vorlage verwenden …* (wie *Kopieren*). Das leere Formular hat oben auch *Vorlage (optional)*: Sie füllt das
  Formular vor, und Rollen, Preise, Ratenplan, Runden und Dokumente kommen mit der neuen Veranstaltung. *Kopieren* bei einer
  Veranstaltung erstellt die nächste; *Als Vorlage speichern* behält sie als Art.
- Alle Termine verschieben sich um gleich viele Tage – Kalendertage der eigenen Zeitzone, auch bei einer Veranstaltung, die nach
  Mitternacht beginnt; eine Uhrzeit bleibt über die Sommerzeit gleich (seit N7). Personen, Rechnungen und Buchungen werden nie kopiert. Eine neue Veranstaltung ist
  ein Entwurf.

## Status nach Termin

*Ankündigen am*, *Anmeldung öffnet* und *Anmeldung schließt* ändern den Status, ebenso der Beginn (*Läuft*) und das Ende
(*Beendet*). Jeder Termin wirkt einmal: Eine spätere Änderung von Hand bleibt. Jede Änderung steht im Audit-Protokoll.
Abgesagte Veranstaltungen bleiben unberührt; ein Termin, der während der Absage vergangen ist, wirkt nach *Findet doch statt*
nicht mehr (ab 0.65.1, [Kalender](calendar.md#eine-veranstaltung-absagen)).

**Auch beendete und archivierte Veranstaltungen bleiben unberührt.** Setzen Sie eine von Hand auf einen aktiven Status zurück – im
Formular, mit `PATCH /api/v1/events/{id}` oder MCP `update_event` –, gilt sie in diesem Moment als geprüft (ab 0.66, 105A): Die
Termine, die vergangen sind, während sie beendet oder archiviert war, wirken danach nicht mehr und überschreiben den gewählten Status
nicht; spätere Termine wirken wie immer. Vor 0.66 wirkten sie alle beim nächsten Lauf des Cron-Jobs:

```text
 20. März irrtümlich „Beendet“ │ 1. April „Anmeldung öffnet“ │ 15. April von Hand zurück: Angekündigt │ 30. Juni schließt │ 17. Juli Beginn
                               │ (beendet: keine Wirkung)    │ bleibt Angekündigt (vor 0.66: Offen)   │ (nur ab Offen)    │ → Läuft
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
<iframe src="https://camp.example.org/f/alumni?embed=1" style="width:100%;height:900px;border:0"></iframe>
```

**Welche Seiten eingebettet werden dürfen** (seit der Feedback-Runde 02e; vorher nur auf den Websites der Einstellung *Websites,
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

## Anmelderunden

Ohne Runden hängt die Anmeldung nur vom Status ab. Mit Runden für eine Rolle:

| Runde | Was passiert |
|---|---|
| Wiederkehrende | Personen, die bei der vorigen Veranstaltung der Reihe in dieser Rolle dabei waren, bekommen ein Angebot (das Alter muss passen) |
| Auswahl | Personen mit mindestens *n* Teilnahmen in der Reihe in einer Rolle der Art *Teilnahme* (vor 0.38: als Kind; siehe [Teilnehmerrollen](participant-roles.md)) bekommen Angebote: zuerst das Vorjahr, dann die Anzahl der Teilnahmen, dann die früheste Anmeldung; auf Wunsch nur Mitglieder einer Gruppe |
| Warteliste | ab ihrem Beginn werden freie Plätze der Warteliste angeboten |
| Offen für alle | Plätze werden direkt vergeben; davor kommen neue Anmeldungen auf die Warteliste |

Die Automatisierung *Anmelderunden* läuft täglich und **bittet um Freigabe**, bevor etwas gesendet wird; jede Empfängerin
und jeder Empfänger bekommt eine Mail mit den eigenen Kindern (und den Rechnungen, die sie oder er zahlt, siehe unten).

- *Antwort im Portal*: annehmen oder absagen, bis die Runde schließt.
- *Bezahlung der ersten Rate*: Die Rechnung wird mit dem Angebot gesendet, die Zahlung nimmt den Platz an. Unbezahlte Plätze werden
  drei Tage nach der Frist freigegeben, weil Überweisungen Zeit brauchen; die Rechnung wird dann zur Korrektur vorgeschlagen.

Wer abgesagt hat, bekommt kein zweites Angebot. *Teilnehmende → Platz anbieten* bietet außer der Reihe an, mit Begründung.
