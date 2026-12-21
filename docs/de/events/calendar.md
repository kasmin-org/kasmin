# Wiederkehrende Termine und Kalender

## Wofür ist das?

Manche Veranstaltungen kommen immer wieder: das Training jede Woche, die Probe jeden Donnerstag, der offene Abend am ersten
Dienstag im Monat. Statt jeden Termin einzeln anzulegen, **wiederholen** Sie die erste. Außerdem veröffentlicht Kasmin Ihre
öffentlichen Veranstaltungen als **Kalender zum Abonnieren** und als **Terminliste** für die Website des Vereins.

## Wann nehme ich es, wann etwas anderes?

- **Dieselbe Veranstaltung in einer Saison mehrmals** (Wochentraining, Proben): Wiederholung, wie hier beschrieben.
- **Dieselbe Veranstaltung jedes Jahr** (Generalversammlung, Ferienlager): eine Reihe mit Vorlage ([Vorlagen und
  Kopieren](templates.md)). Beides geht zusammen: den ersten Abend aus der Vorlage anlegen, dann wiederholen.
- **Anmeldung nur für einen Termin?** Jeder Termin ist eine eigene Veranstaltung: Anmeldungen, Warteliste, Rechnungen und Listen
  gelten je Termin.

## Beispiel

Der Sportverein Beispieltal hat das Training der Jugend, montags und donnerstags 18:00–19:30, vom 11. Jänner bis 28. Februar 2027.
Die Trainerin legt das erste Training an und wiederholt es: **Alle … Wochen**, Abstand 1, Montag und Donnerstag, letzter Tag 28. Februar. Der Dialog zeigt
die Termine, bevor etwas entsteht. Am 15. Februar fällt das Training aus: Sie sagt nur diesen Termin ab.

## So geht’s

### Eine Veranstaltung wiederholen

1. Legen Sie den ersten Termin als normale Veranstaltung an, mit Rollen, Preisen und allem anderen.
2. In der Veranstaltung **Als weitere Termine kopieren**. Wählen Sie die **Wiederholung**:

   | Wiederholung | Auswahl | Beispiel |
   |---|---|---|
   | **Alle … Tage** | der Abstand | alle 3 Tage |
   | **Alle … Wochen** | Abstand und Wochentage | jede Woche am Montag und Donnerstag |
   | **Alle … Monate** | ein Wochentag (ersten, zweiten, … **letzten**) oder ein Tag des Monats | jeden ersten Dienstag; jeden Monat am 15. |

3. **Endet**: **an einem Tag** (*Letzter Tag*) oder **nach einer Anzahl von Terminen** (mit dem ersten). Der Dialog zeigt die Termine.
4. Bestätigen. Der erste Termin ist immer die Veranstaltung selbst; höchstens 200 Termine und 5 Jahre im Voraus.

Jeder weitere Termin ist eine **Kopie** mit Rollen, Preisen, Zahlungsplan, Fragen und Dokumenten; alle Daten (Anmeldung öffnet, schließt)
verschieben sich um dieselben Tage, die Uhrzeit bleibt (19:00 ist im Winter und im Sommer 19:00). Personen, Anmeldungen, Rechnungen
und Buchungen werden nie kopiert. Fällt ein Monatstag aus (der 31. im April), wird er ausgelassen. Der Status eines neuen Termins ist
der Status der Veranstaltung, aber nie früher, als seine Daten es erlauben.

### Einen Termin ändern oder absagen

Jeder Termin ist eine eigene Veranstaltung: Was Sie in seinem Formular ändern, gilt nur für ihn.

1. **Verschieben:** *Beginn* und *Ende* ändern. Die Seite der Termine zeigt *verschoben vom 2.2.*
2. **Absagen:** **Weitere Aktionen → Diesen Termin absagen** ([Eine Veranstaltung absagen](events.md#eine-veranstaltung-absagen)). Die
   anderen Termine finden statt.
3. **Auch die folgenden Termine ändern:** statt *Speichern* **Für weitere Termine speichern** wählen. Kasmin fragt **Auch für die
   folgenden Termine?**; mit *Ja* bekommen sie, was Sie geändert haben (z. B. den Ort; Daten wie *Anmeldung schließt* wandern
   mit dem Tag). Abgesagte und vergangene Termine bleiben, wie sie sind; die Meldung nennt, welche und warum.

Rollen, Preise und Zahlungsplan für viele Termine auf einmal ändern nur REST und MCP ([REST-API (englisch)](../../api/rest.md)).

### Die Regel ab einem Tag ändern

1. *Veranstaltungen → Veranstaltungen →* ein Termin → Reiter **Wiederkehrende Termine**, **Regel ändern**.
2. **Ab** einem Tag und die neue Regel wählen (verlängern, früher beenden, anderes Muster).
3. Der Dialog zeigt **Neu**, **Entfernt** und **Geblieben**, bevor etwas geschieht. Termine, die nicht mehr passen, werden entfernt, solange
   niemand angemeldet ist und keine Rechnung oder Buchung sie nennt; sonst bleiben sie, damit Sie sie von Hand absagen. Tage ohne Termin
   bekommen einen, kopiert vom letzten davor.

Wollen Sie die Termine nicht mehr gemeinsam führen: **In einzelne Veranstaltungen auflösen**. Sie bleiben, wie sie sind.

### Die veranstaltende Person eintragen

1. In der Veranstaltung, Reiter *Bearbeiten*, **Weitere Angaben → Veranstaltet von**.
2. Die Person steht in der Veranstaltungsliste (Spalte *Veranstaltet von*), auf der öffentlichen Seite, in der Terminliste, im
   Kalender und auf der Anwesenheitsliste. Öffentlich erscheint nur der Name; E-Mail und Telefon gehören in *Kontakt*.

Administratorinnen und Rollen mit *Veranstaltungen: Bearbeiten* für alles tragen jede Person ein. Wer die Rolle mit **Darf eigene
Veranstaltungen anlegen** hat, ist immer selbst eingetragen und kann nur eigene Veranstaltungen bearbeiten.

### Mitgliedern erlauben, eigene Veranstaltungen anzulegen

1. *Administration → Rollen*: Bei der Standardrolle **Veranstalter:in** (oder einer eigenen) ist **Darf eigene Veranstaltungen
   anlegen** gesetzt.
2. *Personen → (Person) → Rollen*: Geben Sie die Rolle den Personen, z. B. den Leiterinnen der Abendkreise.
3. Sie legen mit **Veranstaltung anlegen** oder **Kopieren** Veranstaltungen an, sehen und bearbeiten nur diese und können sie
   wiederholen und, solange niemand angemeldet ist, löschen. Rechnungen, Gesundheitsdaten, Vorlagen und Reihen bleiben ihnen verschlossen.

Mehr dazu: [Rollen und Rechte](../administration/roles.md#eine-eigene-rolle-anlegen-oder-ändern).

### Kalender abonnieren

Ein **Kalender-Feed** (iCal) ist eine Adresse, die Handy, Outlook, Google Kalender oder Thunderbird abonnieren: Die Termine erscheinen
und aktualisieren sich von selbst (Google braucht bis zu einen Tag).

1. *Veranstaltungen → Kalender und Website*: Dort stehen die Adressen für alle öffentlichen Veranstaltungen und für jede Reihe.
2. Kopieren Sie die Adresse in das Kalenderprogramm (*Kalender per URL hinzufügen*).

Der Feed zeigt Veranstaltungen **mit öffentlicher Seite** (keine Entwürfe, keine archivierten; abgesagte sind markiert) mit Titel, Ort,
veranstaltender Person, Beschreibung und Link; Veranstaltungen, die vor mehr als 90 Tagen endeten, fallen heraus. Die Zeiten stimmen in
jeder Zeitzone: 19:00 in Wien ist 18:00 in London. Ein verschobener Termin wandert im Kalender, nichts kommt doppelt dazu. Eine
persönliche Kalenderadresse mit den eigenen Anmeldungen gibt es nicht.

### Die Terminliste auf der Website zeigen

1. *Veranstaltungen → Kalender und Website*: Den Code für die Liste kopieren (alle Veranstaltungen oder eine Reihe).
2. Fügen Sie ihn auf Ihrer Website ein:

   ```html
   <iframe src="https://verein.example.org/calendar?series=3&embed=1" style="width:100%;height:700px;border:0"></iframe>
   ```

3. Die Liste zeigt die kommenden Veranstaltungen nach Monaten, mit *Anmeldung offen*; abgesagte sind durchgestrichen. Die Adresse
   `…/calendar` zeigt dieselbe Seite ohne Rahmen. Jede Website darf sie einbetten, einzurichten ist nichts
   ([Einbetten](templates.md#seiten-auf-der-website-einbetten)).

## Typische Fehler

- **Der letzte Termin fehlt.** Mehr als 200 Termine oder 5 Jahre sind nicht möglich: Kopieren Sie den letzten Termin und wiederholen Sie die Kopie.
- **Ein Termin hat sich nicht geändert.** Er ist abgesagt, vorbei oder gehört einer anderen Person; die Meldung nennt ihn.
- **Eine Veranstaltung fehlt im Kalender.** Sie hat keine *Öffentliche Seite* oder ist ein Entwurf.
- **Ein Monatstag fehlt.** Der 31. wird in kürzeren Monaten ausgelassen.

## Verwandte Themen

- [Veranstaltung anlegen](events.md)
- [Vorlagen und Kopieren](templates.md)
- [Rollen und Rechte](../administration/roles.md)
- [Listen und Mappe](lists.md#eine-anwesenheitsliste-zum-unterschreiben-drucken)
