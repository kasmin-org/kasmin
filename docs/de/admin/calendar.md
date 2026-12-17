# Wiederkehrende Termine, Kalender und veranstaltende Personen

Diese Seite handelt von Veranstaltungen, die immer wieder stattfinden (ein offener Abend jeden Monat, ein Training jede
Woche), von den Personen, die sie veranstalten, und von den Kalendern zum Abonnieren und für die Website des Vereins. Die
Anwesenheitsliste zum Unterschreiben steht unter [Listen](lists.md#anwesenheitsliste-zum-unterschreiben), die
Generalversammlung als Veranstaltung unter [Veranstaltungen](events.md#beispiel-die-generalversammlung).

## Die veranstaltende Person

Jede Veranstaltung hat das Feld **Veranstaltet von** (*Veranstaltungen → Veranstaltung*, neben dem Status): die Person, die sie
veranstaltet. Sie steht

- in der Liste der Veranstaltungen (Spalte *Veranstaltet von*, ausblendbar),
- auf der öffentlichen Seite der Veranstaltung und in der [Terminliste für die Website](#terminliste-auf-der-website),
- in den [Kalender-Feeds](#kalender-feeds) (im Text des Eintrags),
- im Kopf der [Anwesenheitsliste](lists.md#anwesenheitsliste-zum-unterschreiben).

Öffentlich erscheint nur der Name, nie E-Mail-Adresse oder Telefonnummer – dafür gibt es die Felder *Kontakt*, *E-Mail* und
*Telefon* der Veranstaltung. Veranstaltungen früherer Versionen haben keine veranstaltende Person; wird die Person gelöscht,
bleibt die Veranstaltung ohne.

**Wer wen eintragen darf:**

| Wer die Veranstaltung speichert | Veranstaltet von |
|---|---|
| Administrator:innen und Rollen mit *Veranstaltungen: Bearbeiten*, die für **alles** gelten (z. B. Vorstand) | jede Person, auch niemand; jederzeit änderbar |
| Rollen mit dem Recht **Darf eigene Veranstaltungen anlegen** | immer die Person selbst: eine neue Veranstaltung bekommt sie, das Feld ist nicht änderbar |
| Rollen für die eigenen Veranstaltungen (z. B. Leitung einer Veranstaltung) | dürfen sich selbst eintragen, solange niemand eingetragen ist; eine eingetragene Person bleibt |

Die Regel gilt bei jedem Speichern einer Veranstaltung – im Formular, beim Kopieren, aus einer Vorlage, bei wiederkehrenden
Terminen und über REST-API und MCP –, nicht nur im Formular. Ein Token der API handelt für seine Person, eine Administratorin
oder einen Administrator, und darf daher jede Person eintragen (`organiser` = die ID einer Person, `null` leert das Feld).

## Delegieren: das Recht „Darf eigene Veranstaltungen anlegen“

Ein Verein kann Mitglieder ihre eigenen Veranstaltungen eintragen lassen, z. B. die Leitungen der Abendkreise, ohne ihnen die
Veranstaltungen aller anderen zu geben. *Administration → Rollen → Rolle* hat den Schalter **Darf eigene Veranstaltungen
anlegen** (für Rollen mit Verwaltungsoberfläche). Wer eine solche Rolle hat:

| Kann | Kann nicht |
|---|---|
| Veranstaltungen anlegen – mit *Veranstaltung anlegen* (leer, aus Vorlage oder aus einer bestehenden Veranstaltung) oder *Kopieren* –, immer mit sich selbst als veranstaltender Person | eine andere Person eintragen oder den eigenen Namen entfernen |
| die Veranstaltungen, die sie oder er veranstaltet, sehen und bearbeiten, mit Teilnehmenden, Warteliste, Listen und Ablauf | Veranstaltungen anderer bearbeiten (außer eine andere Rolle erlaubt es) |
| die eigenen Veranstaltungen [wiederholen](#wiederkehrende-termine) und für mehrere Termine ändern | eine Veranstaltung löschen, sobald jemand angemeldet ist |
| eine eigene Veranstaltung löschen, solange niemand angemeldet ist und keine Buchung sie nennt | Vorlagen, Reihen, Einstellungen ändern |

Wie jedes Recht gilt es **bis 180 Tage nach dem Ende einer Veranstaltung** (*Administration → Organisation → Eigene
Veranstaltungen: Tage Zugriff nach dem Ende*), danach ist die Veranstaltung keine eigene mehr.

Die Installation hat die Standardrolle **Veranstalter:in**: *gilt nur für eigene Veranstaltungen*, *Personen: Ansehen*,
*Veranstaltungen: Bearbeiten*, *Darf eigene Veranstaltungen anlegen*. Das Update auf 0.36 legt sie in bestehenden
Installationen an (eine eigene Rolle mit demselben Namen behält ihn, die neue bekommt eine Nummer). Wie jede Rolle lässt sie
sich ändern oder über eine [Gruppe](roles.md#rollen-über-gruppen) vergeben:

```
 Gruppe „Abendkreise“ (von Hand gepflegt)       Rolle der Gruppe: Veranstalter:in
 ┌──────────────────────────────┐
 │ Alex  │ Bo  │ Cleo          │ ───────▶  alle in der Gruppe tragen Veranstaltungen mit sich
 └──────────────────────────────┘            selbst ein und bearbeiten nur diese

 Alex legt „Trommelkreis, 5. März“ an   → veranstaltet von Alex, Alex bearbeitet ihn, Bo sieht ihn nicht
 Bo legt „Erzählabend, 9. März“ an      → veranstaltet von Bo
 der Vorstand trägt Cleo ein            → jetzt bearbeitet ihn Cleo, Bo nicht mehr
```

Kombinationen:

- *Gilt für: alles* mit *Veranstaltungen: Ansehen* und *Darf eigene Veranstaltungen anlegen*: die Person **sieht alle
  Veranstaltungen** (z. B. um Überschneidungen zu vermeiden) und **bearbeitet nur die eigenen**.
- *Gilt für: nur eigene Veranstaltungen* (Leitung, Veranstalter:in): die Veranstaltungen, die die Person veranstaltet,
  **zählen als ihre eigenen** – zusammen mit den Veranstaltungen, für die die Rolle vergeben wurde, und denen, an denen sie im
  Team teilnimmt –, aber nur für die Bereiche **Veranstaltungen** und **Personen** (Teilnehmende, Listen, Kontaktdaten).
  *Sicherheit*, *Finanzen* und die anderen Bereiche einer solchen Rolle zählen für eine veranstaltete Veranstaltung nur, wenn die
  Rolle für diese Veranstaltung vergeben ist (*Person → Rollen → Veranstaltung*) oder die Person bestätigt im Team ist: Wer
  eigene Veranstaltungen anlegen darf, soll nicht die Gesundheitsdaten aller bekommen, die sich für eine selbst eingetragene
  Veranstaltung anmelden.

  ```
  Lee: Rolle „Ferienlager-Sicherheit“ (nur eigene: Veranstaltungen bearbeiten, Personen ansehen, Sicherheit ansehen) + „Veranstalter:in“
                              Veranstaltungen   Personen   Sicherheit
  Lee legt „Wanderung“ an      ja                ja         nein   (nur veranstaltet)
  Ferienlager 2027, Rolle dafür      ja                ja         ja     (Person → Rollen → Veranstaltung: Ferienlager 2027)
  ```

- *Alle Veranstaltungen*: *Veranstaltungen: Bearbeiten* mit *Gilt für: alles* (Vorstand) – das ist das Recht „alle
  Veranstaltungen bearbeiten“.

**Grenzen:** Das Recht öffnet keine Personen außerhalb der eigenen Veranstaltungen; Vorlagen und Reihen bleiben bei den vollen
Rechten; die Rechnungen der Veranstaltung sieht die veranstaltende Person nicht (das ist der Bereich *Finanzen*).

## Wiederkehrende Termine

### Eine Veranstaltung wiederholen

Legen Sie den ersten Termin als normale Veranstaltung an – mit Rollen, Preisen, Zahlungsplan, Fragen und allem anderen – und
wählen Sie auf ihrer Seite **Als weitere Termine kopieren**. Dann die Regel:

| Wiederholung | Auswahl | Beispiel |
|---|---|---|
| alle … Tage | der Abstand | alle 3 Tage |
| alle … Wochen | der Abstand und die Wochentage | jede Woche am Montag und Donnerstag; jede zweite Woche am Mittwoch |
| alle … Monate | ein Wochentag (ersten, zweiten, dritten, vierten oder **letzten** Montag … Sonntag) oder ein Tag des Monats (1–31) | jeden ersten Dienstag; jeden Monat am 15.; am letzten Freitag jedes zweiten Monats |

und das Ende: **ein letzter Tag** oder **eine Anzahl von Terminen** (mit dem ersten). Der Dialog zeigt die Termine, bevor etwas
angelegt wird. Beispiele, alle mit einer Veranstaltung am Dienstag, 5. Jänner 2027, 19:00–21:30:

```
 jeden Monat am ersten Dienstag, 6 Termine
   5. Jän · 2. Feb · 2. März · 6. Apr · 4. Mai · 1. Juni 2027

 alle 2 Wochen am Montag und Donnerstag, bis 31. Jän 2027
   Di 5. Jän (die Veranstaltung selbst) · Do 7. Jän · Mo 18. Jän · Do 21. Jän

 jeden Monat am 31. (eine Veranstaltung am 31. Jän), 3 Termine
   31. Jän · 31. März · 31. Mai      ← Februar und April haben keinen 31.: ausgelassen, wie in Kalenderprogrammen
```

- **Der erste Termin ist immer die Veranstaltung selbst**, auch wenn sie nicht zum Muster passt (ein Dienstag, wiederholt am
  Montag).
- Höchstens **200 Termine** in einer Wiederholung – auch wenn die Regel später geändert oder verlängert wird – und höchstens
  **5 Jahre** im Voraus. Mehr nötig? Den letzten Termin *kopieren* (eine Kopie ist eine einzelne Veranstaltung) und die Kopie
  als neue Wiederholung wiederholen.
- Jeder weitere Termin ist eine **Kopie** der Veranstaltung, wie *Kopieren* sie macht: Rollen, Preise, Zahlungsplan, Fragen,
  Anmelderunden, Dokumente und Pauschalen, alle Daten (Anmeldung öffnet, schließt, Erinnerungen) um dieselbe Zahl an Tagen
  verschoben. Die Uhrzeit bleibt – 19:00 ist 19:00 im Winter wie im Sommer. Die [Rollen](participant-roles.md) behalten
  Namen, Art, Reihenfolge (und ihre verborgene Kennung, damit Wiederkehrende und Statistik in jedem
  Termin dieselbe Rolle sehen), ihren Mitgliederrabatt und ihre [Mitgliedschaft für die Dauer](event-memberships.md); ebenso
  *Mitgliedsbeitrag: im Preis enthalten / zusätzlich*. Eine Mitgliedschaft für die Dauer gilt für den Tag des Termins, für den
  sich jemand anmeldet – jeder Termin macht seine eigene, wie jede andere Veranstaltung.
- **Der Status eines neuen Termins** ist der Status der Veranstaltung, solange das Entwurf, angekündigt oder Anmeldung offen
  ist – aber nicht früher, als seine eigenen Daten es erlauben: Ein Termin, dessen Anmeldung später öffnet, ist *angekündigt*
  und öffnet an seinem Tag (Status nach Datum); ein Termin, der erst später angekündigt wird, ist ein *Entwurf*. Eine
  Veranstaltung, deren Anmeldung geschlossen ist, die läuft oder vorbei ist, ergibt *angekündigt*.
- Personen, Anmeldungen, Rechnungen und Buchungen werden nie kopiert.

### Nur ein Termin: verschieben, ändern, absagen

Jeder Termin ist eine eigene Veranstaltung. Ändern Sie ihn wie gewohnt in seinem Formular – **nur dieser Termin** ändert sich:

- **Verschieben**: Beginn und Ende ändern. Kasmin merkt sich den Tag nach der Regel; die Seite der Termine zeigt *verschoben
  vom 2.2.*
- **Absagen**: *Diesen Termin absagen* (siehe [Eine Veranstaltung absagen](#eine-veranstaltung-absagen)). Die anderen Termine
  finden statt.
- Anmeldungen, Warteliste, Rechnungen und Listen gelten je Termin: Wer am 2. Februar kommt, ist für den 2. Februar angemeldet.

### Dieser und die folgenden Termine, oder alle Termine

Ändern Sie den Termin in seinem Formular und wählen Sie statt *Speichern* **Für weitere Termine speichern**:

- **Für**: *diesen und die folgenden Termine* (ab diesem Termin) oder *alle Termine der Wiederholung*.
- **Was**: *was ich jetzt geändert habe* (z. B. nur den Ort) oder *alle Angaben dieses Termins* – Titel, Ort, Adresse,
  Treffpunkt, Kontakt, Beschreibung, Uhrzeit und Dauer, öffentliche Seite, Einstellungen der Anmeldung, Stornobedingungen. Der
  Tag jedes Termins bleibt; Daten wie *Anmeldung schließt* wandern mit dem Tag jedes Termins.
- **Auch Rollen, Preise, Zahlungsplan, Fragen, Anmelderunden, Dokumente und Pauschalen**: in die Termine, für die noch niemand
  angemeldet ist und die keine Rechnungen haben. Termine mit Anmeldungen behalten ihre – mit ihnen haben sich die Leute
  angemeldet. Ebenso Termine mit einer Pauschale, die jemand hat (seit 0.39.1; eine zugewiesene Pauschale wird nie entfernt,
  auch wenn die Person nicht angemeldet ist, z. B. ein:e Fahrer:in mit *Kilometergeld*): Die Meldung nennt *Pauschalen sind
  zugewiesen*.

Abgesagte und vergangene Termine werden nie geändert, ebenso Termine, die die Person nicht bearbeiten darf (z. B. weil sie jetzt
jemand anderer veranstaltet). Die Meldung nennt, welche Termine unverändert blieben und warum. Beispiel: sechs Abende im Monat,
der Abend am 4. Mai hat schon zwei Anmeldungen, der 6. April ist abgesagt. Am Termin vom 2. März ändern sich der Ort auf
*Garten*, die Zeit auf 18:30–22:00 und der Preis von 5,00 auf 6,00, gespeichert für *diesen und die folgenden Termine* mit
Rollen und Preisen:

```
 Termin    Status        Ort            Zeit          Preis   warum
 5. Jän    beendet       Vereinshaus    19:00–21:30   5,00    vor dem 2. März: unverändert
 2. Feb    beendet       Vereinshaus    19:00–21:30   5,00    vor dem 2. März: unverändert
 2. März   offen         Garten         18:30–22:00   6,00    der geänderte Termin
 6. Apr    abgesagt      Vereinshaus    19:00–21:30   5,00    abgesagt: bleibt, wie er ist
 4. Mai    offen         Garten         18:30–22:00   5,00    Anmeldungen: Angaben ja, Preis nein
 1. Juni   angekündigt   Garten         18:30–22:00   6,00
```

### Die Regel ab einem Tag ändern

Auf der Seite der Termine (*Wiederkehrende Termine* bei der Veranstaltung) nimmt **Regel ändern** einen Tag und eine neue Regel –
zum Verlängern, früher Beenden oder für ein anderes Muster. Ab diesem Tag:

- beginnt die neue Regel an ihrem ersten passenden Tag („ab 1. April jeden zweiten Mittwoch“ beginnt am 7. April);
- werden Termine, die nicht mehr passen, **entfernt, solange niemand angemeldet ist** und keine Rechnung oder Buchung sie nennt;
- **bleiben** Termine mit Anmeldungen, Rechnungen oder Buchungen – die Meldung nennt sie, damit Sie sie von Hand absagen und die
  Leute informieren;
- bekommen Tage ohne Termin einen, kopiert vom **letzten Termin vor** dem Tag (mit dessen Änderungen).

Der Dialog zeigt *Neu*, *Entfernt* und *Geblieben*, bevor etwas geschieht. Beispiel: die Abende von oben, ab 1. April jeden
zweiten Mittwoch bis 31. Mai; der 4. Mai hat Anmeldungen:

```
 vorher:   5. Jän · 2. Feb · 2. März · 6. Apr · 4. Mai · 1. Juni
 nachher:  5. Jän · 2. Feb · 2. März · 7. Apr · 21. Apr · 4. Mai (geblieben) · 5. Mai · 19. Mai
           neu: 7. Apr, 21. Apr, 5. Mai, 19. Mai (Kopien vom 2. März)   entfernt: 6. Apr, 1. Juni   geblieben: 4. Mai
```

**In einzelne Veranstaltungen auflösen** beendet die Wiederholung: Die Termine bleiben, wie sie sind, aber nichts ändert sich mehr
für mehrere Termine.

### Eine Reihe mit Vorlage

Für Veranstaltungen, die jedes Jahr mit derselben Einrichtung wiederkommen (die Generalversammlung, eine Ferienwoche), nehmen
Sie eine [Veranstaltungsreihe](events.md#veranstaltungsreihen-und-veranstaltungen) und eine
[Vorlage](event-planning.md#vorlagen-und-kopien) dieser Reihe: *Veranstaltung anlegen → Aus Vorlage …* legt die Veranstaltung dieses Jahres in der Reihe an,
mit ihren Rollen, Preisen und ihrem Anmeldeformular. Wiederkehrende Termine sind für Veranstaltungen, die sich innerhalb einer
Saison wiederholen; beides geht zusammen – den ersten Abend aus der Vorlage anlegen, dann wiederholen.

### REST-API und MCP

- `POST /api/v1/recurrences` mit `event` (die ID des ersten Termins), `frequency` (`daily`, `weekly`, `monthly`),
  `interval`, `weekdays` (ISO 1–7), `monthly_by` (`weekday` oder `day`), `month_day`, `week_of_month` (1–4, −1 = letzter),
  `weekday` und `until` oder `count`; `dry_run: true` antwortet nur mit den Tagen.
- `GET /api/v1/recurrences`, `GET /api/v1/recurrences/{id}` – die Regel (auch in Worten) und die Termine mit `day` (nach der
  Regel), `moved` und `registrations`. `GET /events/{id}` nennt die Wiederholung eines Termins.
- `POST /api/v1/recurrences/{id}/apply` mit `event`, `scope` (`following` oder `all`), `fields` (wie `GET /events/{id}` sie
  nennt, `time` für Uhrzeit und Dauer, oder `["*"]`), `configuration` und `dry_run`.
- `PATCH /api/v1/recurrences/{id}` mit `from` und den Feldern der Regel (was nicht geschickt wird, bleibt) – antwortet `added`,
  `removed`, `kept`; zuerst mit `dry_run`. `DELETE /api/v1/recurrences/{id}` löst in einzelne Veranstaltungen auf.
- Ein Termin allein: `PATCH /api/v1/events/{id}` (verschoben: `starts_at`, `ends_at`); abgesagt: `POST /api/v1/events/{id}/cancel`.
- MCP: `list_recurrences`, `get_recurrence` (`events:read`), `create_recurrence`, `update_recurrence`,
  `apply_to_recurrence`, `delete_recurrence` (`events:write`).

## Eine Veranstaltung absagen

*Veranstaltung absagen* (bei einem Termin einer Wiederholung: *Diesen Termin absagen*) setzt den Status **Abgesagt**:

- die Veranstaltung bleibt in den Listen, auf ihrer öffentlichen Seite (mit *Diese Veranstaltung ist abgesagt.*), in der
  Terminliste (durchgestrichen) und in den Kalender-Feeds (`STATUS:CANCELLED`, damit Kalenderprogramme sie markieren oder
  entfernen);
- anmelden ist nicht mehr möglich, und der Status nach Datum ändert sie nicht mehr;
- **Anmeldungen bleiben, wie sie sind, und die Angemeldeten werden informiert** (Feedback-Runde 02e): Wer noch in der
  Veranstaltung ist – angemeldet, angefragt, bestätigt, auf der Warteliste oder mit offenem Angebot –, bekommt die Nachricht
  **Absage der Veranstaltung** (gleichnamige Mailvorlage, Gruppe *Anmeldung*; wie jede Anmeldungs-Mail an die
  Erziehungsberechtigten einer minderjährigen Person und an die Person selbst bei der eigenen Anmeldung, per Post an
  Personen, die Briefe wollen). Stornieren oder erstatten Sie danach nach Bedarf – oder wählen Sie die Option darunter;
- **Option *Auch die Anmeldungen und ihre offenen Rechnungen stornieren*** (Review 0.35, K2; Paket 09; standardmäßig aus): Jede
  Anmeldung, die noch in der Veranstaltung ist, wird *storniert* (Grund *Veranstaltung abgesagt*; keine Mail *Bestätigung
  der Abmeldung* und kein Platzangebot – die Nachricht *Absage der Veranstaltung* sagt es), Mitgliedschaften für die Dauer folgen
  wie bei jeder Stornierung, und die offenen Rechnungen der Veranstaltung (ausgestellt oder teilweise bezahlt) werden **mit
  einer Gutschrift storniert**; Bezahltes wird ein Guthaben der zahlenden Person mit einem Vorschlag zur Rückzahlung
  (*Rückzahlungen*). Mit offenen Rechnungen braucht es *Finanzen: bearbeiten* (sonst ist der Schalter ausgegraut, mit Hinweis).
  Beispiel: 38 Anmeldungen, 12 offene Rechnungen zu 250,00, davon 3 mit 100,00 angezahlt – 38 Anmeldungen storniert, 12
  Gutschriften zu −250,00, 3 Vorschläge zur Rückzahlung über 100,00. Alles in einem Schritt: Lässt sich eine Gutschrift nicht
  buchen, bleibt die Veranstaltung, wie sie war;
- **Rechnungen bleiben, aber automatische Zahlungserinnerungen und Mahngebühren ruhen** für die Rechnungen der Veranstaltung,
  solange sie abgesagt ist; der Dialog nennt die Zahl der offenen Rechnungen. Mit *Findet doch statt* laufen sie weiter (eine
  inzwischen fällige Erinnerung geht dann hinaus). Beispiel: Anzahlung fällig am 29. Jänner, abgesagt am 2. Februar – keine
  Erinnerung am 5. Februar (7 Tage) und keine am 19. Februar (21 Tage, mit Gebühr); am 20. Februar findet sie doch statt, die
  Erinnerung nach 21 Tagen geht beim nächsten Lauf hinaus.
  Auch der Vorschlag, den Platz einer unbezahlten Rechnung freizugeben (Automation *Plätze unbezahlter Rechnungen
  freigeben*), wartet;
- **die Warteliste ruht** (seit 0.39.1): Eine jetzt stornierte Anmeldung macht einen Platz frei, aber keine Automation bietet
  ihn an, und ein vor der Absage angebotener Platz lässt sich nicht annehmen (das Portal sagt, dass eine Anmeldung derzeit
  nicht möglich ist) – das Angebot bleibt bis zu seiner Frist. Beispiel: 20 angemeldet, 3 auf der Warteliste; die
  Veranstaltung wird abgesagt, zwei Personen stornieren – niemand von der Warteliste bekommt eine Mail über einen Platz einer
  abgesagten Veranstaltung. Mit *Findet doch statt* bietet die tägliche Prüfung die freien Plätze wieder an;
- *Findet doch statt* gibt ihr wieder einen Status (z. B. *Anmeldung offen*) – ab 0.65 **nur** diese Aktion (88B, unten).
- Absagen und *Findet doch statt* brauchen *Veranstaltungen: bearbeiten* für die Veranstaltung (auch für die eigenen); Rollen
  der Finanzen, die jede Veranstaltung für ihre Preise öffnen, ändern ihren Status nicht.

### Der Dialog: Folgen mit Zahlen und ein Bestätigungswort

Eine Absage lässt sich für die Familien nicht zurücknehmen (die Mails sind weg). Deshalb nennt der Dialog die Folgen mit den
echten Zahlen, und der Knopf wird erst aktiv, wenn das Wort **absagen** (englische Installationen: **cancel**) eingetippt ist.
Beispiel: Ferienlager mit 36 Anmeldungen und 2 Kindern auf der Warteliste; ein Kind hat zwei Erziehungsberechtigte mit
Adresse, eine Familie will Briefe, eine erwachsene Person hat sich selbst angemeldet, eine erziehungsberechtigte Person hat
keine Adresse:

```text
 „Ferienlager 2028“ absagen?
 ┌──────────────────────────────────────────────────────────────────────────────────────────┐
 │ Die Veranstaltung findet nicht statt. […] 38 Personen sind angemeldet (mit Warteliste    │
 │ und offenen Angeboten); die Anmeldungen bleiben, wie sie sind. 38 Nachrichten „Absage    │
 │ der Veranstaltung“ gehen an sie bzw. ihre Erziehungsberechtigten. Es gibt 12 offene      │
 │ Rechnungen: […]                                                                          │
 │                                                                                          │
 │ [x] Nachricht „Absage der Veranstaltung“ an die Angemeldeten schicken                    │
 │ [ ] Auch die Anmeldungen und ihre offenen Rechnungen stornieren                          │
 │ Zur Bestätigung „absagen“ eintippen: [ absagen          ]                                │
 │                                                                                          │
 │ [ Ja, Veranstaltung absagen, 37 E-Mails verschicken und 1 Brief drucken ]  [ Abbrechen ] │
 └──────────────────────────────────────────────────────────────────────────────────────────┘
```

| Lage | Knopf |
|---|---|
| 38 Mails | *Ja, Veranstaltung absagen und 38 E-Mails verschicken* |
| 38 Mails und 1 Brief | *Ja, Veranstaltung absagen, 38 E-Mails verschicken und 1 Brief drucken* (der Brief wartet unter *Zu drucken*) |
| niemand angemeldet, Vorlage *Absage der Veranstaltung* ausgeschaltet, niemand mit Adresse oder Schalter aus | *Ja, Veranstaltung absagen, ohne E-Mails zu verschicken* |

- Gezählt wird so, wie die Mails verschickt werden: eine Nachricht je Anmeldung und Empfänger:in – zwei
  Erziehungsberechtigte mit Adresse sind zwei Mails, eine stornierte oder abgelehnte Anmeldung und eine Person ohne Adresse
  keine.
- Schalten Sie *Nachricht „Absage der Veranstaltung“ … schicken* aus, wenn Sie schon alle informiert haben (z. B. am
  Telefon); der Knopf sagt dann *ohne E-Mails zu verschicken*. Gibt es niemanden zu informieren, fehlt der Schalter.
- Das Wort prüft auch der Server; Groß- und Kleinschreibung und Leerzeichen davor und danach sind egal.
- Den Text bestimmt die Vorlage *Absage der Veranstaltung* unter *Kommunikation → Mailvorlagen* (Platzhalter der Gruppe
  *Anmeldung*, z. B. `{{ registration.child }}`). Ist sie dort ausgeschaltet, bekommt niemand eine Nachricht. Installationen
  mit den Standardtexten bekommen sie mit dem Update; sie sagt, dass die Veranstaltung nicht stattfindet und dass die
  Organisation gesondert mitteilt, was mit bezahlten Beträgen geschieht.
- **Nur mit der Aktion** (Paket 12b, 45B): Das Formular der Veranstaltung bietet den Status *Abgesagt* nicht mehr an (es nennt
  stattdessen die Aktion), und `PATCH /api/v1/events/{id}` oder `POST /api/v1/events` mit `status` `cancelled` antworten mit
  **422** und einem Hinweis auf `POST /api/v1/events/{id}/cancel`; MCP `update_event` ebenso (dafür gibt es `cancel_event`). So
  bleiben die Angemeldeten nie aus Versehen uninformiert, und die Anzahlungen werden immer abgefragt. Eine schon abgesagte
  Veranstaltung behält den Status beim Speichern.
- **Zurück nur mit *Findet doch statt*** (88B, ab 0.65): Für eine abgesagte Veranstaltung bietet das Formular nur den Status
  *Abgesagt* an (mit einem Hinweis auf die Aktion), und `PATCH /api/v1/events/{id}` mit einem anderen Status antwortet mit
  **422** und einem Hinweis auf `POST /api/v1/events/{id}/reinstate` (MCP `update_event` ebenso; dafür gibt es
  `reinstate_event`). Die Aktion fragt nach dem Status, den die Veranstaltung bekommt, sagt, was passiert, und hält
  **event.reinstated** im Protokoll fest (wer, wann, welcher Status) – vor 0.65 setzte auch ein geänderter Status im Formular
  oder ein `PATCH` die Veranstaltung wieder ein, und das Protokoll zeigte nur die Änderung eines Feldes. Warum: Wieder
  stattfinden ist eine ebenso gewichtige Entscheidung wie das Absagen (Anzahlungen, Erinnerungen, Warteliste laufen wieder an)
  und soll im Protokoll als solche zu finden sein.

  ```text
  Veranstaltung „Ferienlager“ am 2. Februar abgesagt (12 Anmeldungen mit storniert, 3 offene Rechnungen ruhen)
     │
     ├── Formular: Status „Anmeldung offen“ + Speichern  → abgelehnt: „Zurück nur mit der Aktion Findet doch statt“
     ├── PATCH /events/{id} {"status":"open"}            → 422, Hinweis auf POST /events/{id}/reinstate
     │
     └── Aktion „Findet doch statt“, Status „Anmeldung offen“
            → Status offen, Anzahlungen nicht mehr festgehalten, Erinnerungen und Warteliste laufen weiter
            → die 12 stornierten Anmeldungen bleiben storniert, keine Mail (Personen per Aussendung informieren)
            → Protokoll: event.reinstated {status: open}
  ```

  **Der gewählte Status bleibt** (Prüfung nach 0.65, ab 0.65.1). Der Status nach Termin ([Veranstaltungen planen → Status
  nach Termin](event-planning.md#status-nach-termin)) lässt abgesagte Veranstaltungen in Ruhe; die Termine, die während der
  Absage vergangen sind, wirken danach nicht mehr. Bis 0.65.0 taten sie es beim nächsten Lauf des Cron-Jobs: Eine Veranstaltung,
  am 10. März abgesagt und am 15. April mit *Angekündigt* wieder eingesetzt, stand wenige Minuten später auf *Anmeldung
  offen*, weil *Anmeldung öffnet* der 1. April war. Termine nach der Aktion wirken wie immer (hier: der Beginn macht sie zu
  *Läuft*). Ab 0.66 (105A) gilt dasselbe für eine Veranstaltung, die von Hand von *Beendet* oder *Archiviert* zurückgesetzt wird
  ([Veranstaltungen planen → Status nach Termin](event-planning.md#status-nach-termin)).

  ```text
  10. März abgesagt │ 1. April „Anmeldung öffnet“ │ 15. April Findet doch statt: Angekündigt │ 17. Juli Beginn
                    │ (abgesagt: keine Wirkung)    │ bleibt Angekündigt (bis 0.65.0: Offen)    │ → Läuft
  ```

Über die API: `POST /api/v1/events/{id}/cancel` mit `confirm: true` (seit der Feedback-Runde 02e Pflicht, **BREAKING**),
`notify` (Standard `true`; `false` schickt nichts) und den Anzahlungen (unten); die Antwort nennt `mails_queued` und
`letters_queued`. `dry_run: true` antwortet mit den Folgen und ändert nichts, z. B.
`{"dry_run": true, "registrations": 38, "mails": 37, "letters": 1, "open_invoices": 12}`; ohne `confirm` kommt 422 mit
denselben Zahlen in der Meldung. MCP `cancel_event` reicht dieselben Argumente durch (zuerst mit `dry_run`, nach der Freigabe
durch den Menschen mit `confirm`). `PATCH /api/v1/events/{id}` mit `status` `cancelled` wird abgelehnt (422).

### Anzahlungen einer abgesagten Veranstaltung

Mit der Buchhaltung wartet Geld, das für eine spätere Veranstaltung bezahlt oder verrechnet wurde, als **Anzahlung** (siehe
[Buchhaltung → Anzahlungen für spätere Veranstaltungen](accounting.md#anzahlungen-für-spätere-veranstaltungen)). Seit 0.42 listet
der Dialog beim Absagen die Anzahlungen der Veranstaltung und fragt **Anzahlungen sofort ins Ergebnis buchen?** – ein Häkchen je
Anzahlung (keines gesetzt):

```text
 Veranstaltung absagen „Ferienlager 2028“
 ┌─────────────────────────────────────────────────────────────────────────────────┐
 │ Anzahlungen sofort ins Ergebnis buchen?                                         │
 │ [x] Geleistete Anzahlungen → Unterkunft (Ferienlager): 1.000,00                 │
 │ [ ] Erhaltene Anzahlungen → Einnahmen aus Veranstaltungen (Ferienlager): 400,00 │
 │ Buchungsdatum: 01.04.2027   Grund: Veranstaltung abgesagt: Ferienlager 2028     │
 └─────────────────────────────────────────────────────────────────────────────────┘
```

| Anzahlung | Was geschieht |
|---|---|
| angehakt | wird **jetzt** ins Ergebnis gebucht, auf ihr eigentliches Konto und ihre Kostenstelle, am gewählten Tag (offene Periode) – z. B. die 1.000,00 für die Unterkunft, die verloren sind: *Unterkunft* (Ferienlager) 1.000,00 an *Geleistete Anzahlungen* 1.000,00, ein Aufwand von 2027 |
| nicht angehakt | bleibt abgegrenzt und wird **angehalten**: Kasmin bucht sie nicht mehr ins Ergebnis der Periode der Veranstaltung um – z. B. die 400,00 der Familien, die erstattet werden; die mit der Veranstaltung gebuchte Rückzahlung nimmt die Anzahlung von selbst zurück |
| keine vorhanden | der Dialog zeigt nichts zu Anzahlungen |

Was angehalten ist, lässt sich später unter *Finanzen → Buchungen → Anzahlungen* ins Ergebnis buchen (*Jetzt ins Ergebnis buchen*). Häkchen,
Tag und Grund gibt es nur für Personen, die die Finanzen bearbeiten dürfen (*Finanzen: bearbeiten*); ohne dieses Recht nennt der
Dialog die Anzahlungen, Kasmin hält sie an, und die Kassierin entscheidet unter *Finanzen → Buchungen → Anzahlungen*. Absagen und Buchung sind
ein Schritt: Hat der Tag keine offene Periode, ändert sich nichts – auch die Veranstaltung bleibt, wie sie war.

**Findet doch statt:** Das Anhalten wird aufgehoben, die noch nicht gebuchten Anzahlungen werden wie üblich in die Periode der
Veranstaltung umgebucht (sofort, wenn diese Periode begonnen hat). Was ins Ergebnis gebucht wurde, bleibt dort – es war eine
Entscheidung mit eigener Buchung. War die Anzahlung doch nicht verloren, korrigieren Sie das mit der Unterkunft (z. B. eine Gutschrift
der Lieferant:in) – Kasmin nimmt eine solche Buchung nie von selbst zurück.

REST: `POST /api/v1/events/{id}/cancel` mit `deposits_into_result` = `"all"` oder einer Liste von `{real_account, cost_center}` (die IDs
– oder die Objekte – einer Zeile aus `GET /api/v1/accounting/deferrals`; eine Zeile kann unverändert geschickt werden), `date` und `reason` – braucht `events:write`, für Anzahlungen
auch `finance:write` und `approvals:decide` (eine Entscheidung über Geld); MCP `cancel_event`. `PATCH /api/v1/events/{id}` mit einem anderen Status als `cancelled` (findet doch statt) hebt das
Anhalten auf.

## Kalender-Feeds

Ein Kalender-Feed (iCal, `.ics`) ist eine Adresse, die Kalenderprogramme abonnieren: Handy, Outlook, Google Kalender,
Apple Kalender und Thunderbird zeigen dann die Termine und holen Änderungen von selbst (Kasmin schlägt alle sechs Stunden vor;
Google entscheidet selbst und braucht bis zu einem Tag).

| | Öffentlicher Feed | Persönlicher Feed |
|---|---|---|
| Adresse | `https://ihr-kasmin.example/calendar.ics` | eine geheime Adresse je Person, im Portal erstellt |
| Zeigt | Veranstaltungen mit öffentlicher Seite – keine Entwürfe, keine archivierten; auch abgesagte | eigene Anmeldungen, die der eigenen Kinder, Veranstaltungen, die die Person veranstaltet oder für die sie eine Rolle hat – auch ohne öffentliche Seite |
| Filter | `?series=3` (mehrere: `?series=3,5`), `?recurrence=7` | – |
| Wer | alle | wer die Adresse hat |

Die Adressen des öffentlichen Feeds, für alle Veranstaltungen und je Reihe, stehen unter *Veranstaltungen → Kalender und
Website*.

**Was ein Eintrag zeigt:** Titel, Ort und Adresse, die veranstaltende Person, die Beschreibung, den Link zur öffentlichen Seite
(oder zum Portal), und im persönlichen Feed, was die Person damit zu tun hat (*Ihre Anmeldung: Angemeldet*, *Anmeldung von Kit:
Bestätigt*, *Sie veranstalten diese Veranstaltung.*, *Ihre Rolle: Leitung*). Eine Anmeldung, die erst angefragt, angeboten
oder auf der Warteliste ist, ist *vorläufig*. Veranstaltungen, die vor mehr als 90 Tagen endeten, fallen heraus; höchstens 500
Veranstaltungen je Feed.

**Zeitzone:** Kasmin speichert Zeiten in UTC und zeigt sie in der Zeitzone der Einstellungen (*Administration → Globale
Einstellungen*). Der Feed schreibt sie in UTC und nennt die Zeitzone (`X-WR-TIMEZONE`), damit jedes Kalenderprogramm sie in seiner eigenen Zeitzone
richtig zeigt:

```
 Veranstaltung 5. Jän 2027 19:00 (Europe/Vienna, Winter: UTC+1)   →  DTSTART:20270105T180000Z
 Veranstaltung 6. Juli 2027 19:00 (Europe/Vienna, Sommer: UTC+2)  →  DTSTART:20270706T170000Z
 in Wien angezeigt: beide Male 19:00; in London: beide Male 18:00
```

Jede Veranstaltung behält ihren Eintrag (ihre ID ist die `UID`): Ein verschobener Termin wandert im Kalender, ein abgesagter wird
markiert – nichts kommt doppelt dazu.

### Persönlicher Feed

> Für die Personen, die eine erstellen: [Portal → Meine Daten → Kalender-Abo](../portal/my-data.md#kalender-abo).

Im Portal unter *Profil → Kalender-Abo → Kalender-Adresse erstellen*. Die Adresse wird **nur einmal** angezeigt – kopieren Sie
sie in das Kalenderprogramm (*Kalender hinzufügen → Per URL*). Kasmin speichert nur einen Fingerabdruck (Hash) davon, wie bei
einem Passwort.

- **Neue Adresse erstellen** beendet die alte (z. B. bei einem verlorenen Handy); **Kalender-Adresse beenden** beendet sie ohne
  neue.
- Die Seite zeigt, seit wann es die Adresse gibt und wann ein Kalenderprogramm sie zuletzt abgerufen hat.
- Administrator:innen und *Personen: Bearbeiten* beenden sie auf der Personenseite (*Kalender-Adresse beenden*), z. B. wenn sie
  weitergegeben wurde; REST `DELETE /api/v1/people/{id}/calendar-link`, MCP `revoke_calendar_link`.
  `GET /api/v1/people/{id}/calendar-link` (MCP `get_calendar_link`) sagt, ob es eine gibt und wann sie zuletzt abgerufen wurde.
- Die [Notfall-Sperre](login.md#notfall-sperre) der Anmeldung und das Anonymisieren beenden sie sofort.
- Jedes Erstellen und Beenden steht im Protokoll (Kategorie *Anmeldung und Sicherheit*), nie die Adresse selbst.

**Warum die API keine erstellen kann:** Wer die Adresse hat, liest die Anmeldungen der Person und ihrer Kinder ohne Anmeldung.
Nur die Person entscheidet, wer sie bekommt; deshalb wird sie nur im Portal erstellt und nie wieder angezeigt.

## Terminliste auf der Website

`https://ihr-kasmin.example/calendar` ist eine Seite mit den kommenden öffentlichen Veranstaltungen nach Monaten – Datum und
Uhrzeit, Titel (verlinkt auf die öffentliche Seite), Ort, veranstaltende Person, *Anmeldung offen*, abgesagte durchgestrichen –
und einem Link zum Abonnieren des Feeds. Filter wie beim Feed (`?series=3`, `?recurrence=7`) und `?limit=20` (bis 200, Standard
50).

Um sie auf der Website des Vereins zu zeigen, fügen Sie den Code aus *Veranstaltungen → Kalender und Website* ein – jede Website
darf die Liste mit `?embed=1` einbetten, einzurichten ist nichts (seit der Feedback-Runde 02e; vorher musste die Website in den
globalen Einstellungen eingetragen sein). Eingebettet zeigt die Liste immer, was ein Gast sieht, ohne Anmeldung; welche Seiten
eingebettet werden dürfen und warum: [öffentliche Formulare](event-planning.md#öffentliche-seite-und-einbettung).

```html
<iframe src="https://ihr-kasmin.example/calendar?series=3&embed=1" style="width:100%;height:700px;border:0"></iframe>
```

Die Links der Liste öffnen im ganzen Fenster (`target="_top"`), wie die Anmeldung. Für ein eigenes Layout gibt es dieselben
Daten als JSON ohne Token: `GET /api/v1/public/events?series=3` mit `organiser`, `series`, `recurrence` und `status`.
