# Listen, Exporte und gespeicherte Ansichten

## Listen einer Veranstaltung

*Veranstaltungen → Listen*: Wählen Sie die Veranstaltung, die Liste und bei Bedarf eine Rolle. Jede Liste lässt sich als PDF (zum Drucken), XLSX
oder CSV öffnen. Angeführt werden nur Personen, die teilnehmen (angemeldet, bestätigt, teilgenommen).

| Liste | Inhalt | Sichtbar für |
|---|---|---|
| Teilnehmende | Name, Geschlecht, Geburtsdatum, Alter, Rolle, Status, Erziehungsberechtigte – und die [Stammdatenfelder](person-fields.md), die Sie wählen | Administration, Vorstand, Lagerleitung, Sicherheitsdaten |
| Anwesenheitsliste (zum Unterschreiben) | Nummer, Name, die Spalten, die Sie wählen (z. B. eine Vollmacht), und eine Spalte zum Unterschreiben – siehe [unten](#anwesenheitsliste-zum-unterschreiben) | ebenso |
| Kennzahlen für die Teambesprechung | pro Rolle: Anzahl nach Geschlecht, gesamt, schon dabei gewesen, neu, Warteliste – nur Zahlen, keine Namen | dieselben |
| Kontakte | Erziehungsberechtigte mit Telefon und E-Mail; bei Personen ohne Erziehungsberechtigte ihre eigenen | dieselben |
| Busliste | alle, die mit dem Bus fahren: erziehungsberechtigte Person mit Telefon, Kästchen zum Abhaken für Hin- und Rückfahrt | dieselben |
| Anreise mit dem Auto | alle, die nicht mit dem Bus fahren: Erwachsene mit Telefon; Kinder mit der erziehungsberechtigten Person, die sie bringt, und deren Telefon | dieselben |
| Gruppen, Zimmer, Dienste | jede Einteilung der Veranstaltung mit ihren Gruppen oder Zimmern und den Personen darin | dieselben |
| Geburtstage während der Veranstaltung | Geburtstage während der Veranstaltung | dieselben |
| Antworten | nicht vertrauliche Antworten anderer Formulare, z. B. T-Shirt-Größen | dieselben |
| Fehlende Sicherheitsblätter | Status und Telefonnummer, keine Gesundheitsdaten | dieselben |
| Mitglieder für die Dauer der Veranstaltung | alle in einer Rolle, die Nicht-Mitglieder für die Dauer zu Mitgliedern macht: die Mitgliedschaft (oder *schon Mitglied*), wann und von wem zugestimmt wurde, und der Text ([Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md)) | dieselben |
| Notfallkontakte, Küche, Medizinisches, Medikamente, Versicherung, Schwimmen, Einwilligungen | aus dem Sicherheitsblatt (und den anderen Formularen mit Notfallkontakten); Küche, Medizinisches, Versicherung und Schwimmen auch aus den Fragen der Veranstaltung | **nur Administration und Sicherheitsdaten** |
| Änderungen seit der letzten Veranstaltung | Feld und neuer Wert | **nur Administration und Sicherheitsdaten** |

- Welches Feld auf welcher Liste erscheint, wird pro Feld im Formular eingestellt (*Verwendung in Listen*).
- *Notfallkontakte* zeigt pro Person zuerst ihre erziehungsberechtigte Person, dann die weiteren Kontakte der Person (z. B. die
  andere erziehungsberechtigte Person eines Kindes) und die, die ihre erziehungsberechtigte Person eingetragen hat, jeden einmal – wie die Lagermappe und das
  Sicherheitsblatt (siehe [Familien](families.md#notfallkontakte)).
- Wer **kein Sicherheitsblatt hat, bleibt auf den Listen Küche und Medizinisches mit „Fehlt noch“** stehen. So sieht ein fehlendes Blatt nie
  wie „keine Allergien“ aus.
- Werte, die sich seit der letzten Veranstaltung der Person geändert haben, sind hervorgehoben.
- Ab der Altersgrenze des Sicherheitsblatts erscheinen Personen nicht mehr auf diesen Listen.
- Jede Ansicht und jeder Export einer vertraulichen Liste wird protokolliert (ohne die Werte).

### Fragen der Veranstaltung in den Listen Küche und Medizinisches

Vereine ohne Sicherheitsblatt – oder Lager, die etwas nur für eine Veranstaltung fragen – fragen *Ernährung* oder
*Allergien* als Frage der Veranstaltung. Im Formular der Fragen sagt *Verwendung in Listen*, auf welcher Liste eine Frage
erscheint (*Küche*, *Medizin*, *Versicherung*, *Schwimmen*); sie ist dann eine Spalte dieser Liste, nach den Spalten des
Sicherheitsblatts, für die Rollen, deren Anmeldung sie fragt (andere zeigen „–“). Die Küchenliste führt eine Person an,
wenn eine ihrer Spalten etwas sagt – eine leere Antwort und die Auswahl *Keine* (die Antwort „nichts zu sagen“ einer Auswahl, z. B.
*Alles* oder *Keine Einschränkung*) zählen nicht:

```
  Küche – Klausur 2027                  Sicherheitsblatt      Fragen der Veranstaltung
  Name            Ernährung (Blatt)  Allergien (Blatt)  Essen (Frage)
  Sam Doe         –                  –                  Vegetarisch    ← Gast, bei der Anmeldung gefragt
  Tom Team        Vegan              Wespen             –              ← Team: nicht gefragt, eigenes Sicherheitsblatt
  (Pat Plain: Blatt gilt nicht, „Alles“ geantwortet → nicht angeführt)
```

Das gilt mit und ohne Kinder und Erziehungsberechtigte. Eine Frage auf ein [Stammdatenfeld](forms.md#fragen-die-in-stammdatenfelder-schreiben)
erscheint nur für Personen, die das Feld sehen dürfen.

### Stammdatenfelder in der Liste der Teilnehmenden

In der Liste *Teilnehmende* wählen Sie unter *Stammdatenfelder als Spalten* Felder aus (mehrere auf einmal); sie werden
weitere Spalten, auch im PDF, XLSX und CSV. Angeboten und exportiert werden nur Felder, die der Benutzer sehen darf – ein
Feld des Bereichs *Sicherheit* fehlt für den Vorstand. Beispiel: *Größe* und *Mitgliedsnummer* für die T-Shirt-Bestellung
eines Treffens. REST: `GET /api/v1/events/{id}/lists/participants?fields=Größe,Mitgliedsnummer` (mit den Scopes der
Felder), MCP `get_event_list` mit `fields`.

## Anwesenheitsliste zum Unterschreiben

Für **jede Veranstaltung** – die Generalversammlung, einen Kurs, das Sommerlager – druckt *Veranstaltungen → Listen →
Anwesenheitsliste (zum Unterschreiben)* die Teilnehmenden mit einer Spalte **Unterschrift**: als PDF (eine Zeile mit 8 mm je
Person, damit Platz zum Unterschreiben ist), XLSX oder CSV.

**Spalten.** Nummer und Name immer; unter *Spalten* wählen Sie weitere (mehrere auf einmal):

| Spalte | Zeigt |
|---|---|
| Rolle, Status | wie in der Liste der Teilnehmenden (*nicht angemeldet* für Mitglieder einer Gruppe, siehe unten) |
| Geburtsdatum, Alter, Geschlecht, Erziehungsberechtigte | der Person; das Alter bei der Veranstaltung |
| Telefon, E-Mail, Adresse | der Person selbst |
| Stammdatenfelder | nur Felder, die Sie sehen dürfen – ein Feld des Bereichs *Sicherheit* nur mit dem Recht *Sicherheit* |
| Fragen der Veranstaltung | die Antworten der Anmeldung, z. B. *Ich bevollmächtige … für mich abzustimmen* |

Ohne Auswahl hat die Liste die **Rolle** und die Fragen, die im Formular-Editor der Fragen für die **Anwesenheitsliste** markiert
sind (*In Listen verwendet*) – z. B. die Vollmacht der Generalversammlung. **Vertrauliche Fragen** (Gesundheit, Ausweis) werden
nie angeboten: Die Liste geht durch den Saal.

**Ein Teil je Gruppe.** Unter *Ein Teil je Gruppe* wählen Sie Gruppen von Personen (z. B. *Gruppe Nord*, *Gruppe Süd* einer
Kleingartenanlage): Jede Gruppe bekommt eine eigene Seite mit ihren Mitgliedern, die teilnehmen – Mitglieder am Tag der
Veranstaltung –, und angemeldete Personen, die in keiner dieser Gruppen sind, kommen zuletzt (*In keiner dieser Gruppen*). *Auch
Mitglieder dieser Gruppen, die nicht angemeldet sind* fügt sie mit dem Status *nicht angemeldet* dazu – so steht auf der Liste
einer Generalversammlung jedes stimmberechtigte Mitglied, und die Anmeldung bringt nur die Vollmacht dazu. **Leere Zeilen** (bis
50) am Ende jedes Teils lassen Platz für Personen, die unangemeldet kommen. Gruppen und ihre Mitglieder brauchen den Bereich
*Personen* (für alles); eine Lagerleitung einer Veranstaltung bekommt nur die Liste ihrer Teilnehmenden.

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
`get_event_list` mit denselben Auswahlen (keine Dateien).

## Lagermappe

*Veranstaltungen → Listen → Lagermappe*: eine Seite pro Kind mit Notfallkontakten und Sicherheitsblatt, als vertraulich gekennzeichnet und
protokolliert. Die Adresse `/admin/events/<event>/camp-folder/<person>` liefert die Seite eines Kindes.

## Exporte

Die Schaltfläche *Export* bei Personen, Gruppen, Veranstaltungen, Rechnungen, Zahlungen, Rückzahlungen, Einwilligungen, Aussendungen, Mailprotokoll und
Audit-Protokoll exportiert, was die Tabelle zeigt – mit der aktuellen Suche, den Filtern und Spalten. XLSX und CSV bis 5000 Einträge, PDF bis
1000. Exporte werden protokolliert. Eingegebener Text wird nie als Formel einer Tabellenkalkulation ausgeführt.

## Aktionen für ausgewählte Zeilen

Haken Sie Zeilen in *Personen* oder bei den Teilnehmenden einer Veranstaltung an und wählen Sie unter *Mehrfachaktionen*:

- **Zu einer Gruppe hinzufügen / Aus einer Gruppe entfernen** – für Gruppen, die von Hand gefüllt werden.
- **An die Auswahl schreiben** – legt eine Aussendung als Entwurf für genau diese Personen an; Vorschau, Freigabe und Versand folgen dort
  ([Mail](mail.md)).
- **Status ändern** (nur Teilnehmende) – z. B. mehrere als *Teilgenommen* markieren. Stornierungen erfolgen einzeln, weil sie einen
  Grund brauchen und die Familie informieren.

## Gespeicherte Ansichten und Filter

- *Ansichten → Diese Ansicht speichern* behält Suche, Filter, Sortierung und Spalten unter einem Namen; *Für alle mit Zugriff auf diese Seite sichtbar* teilt sie mit allen,
  die die Seite öffnen können.
- Personen lassen sich nach dem Alter an einem Datum filtern und mit jeder Kombination von Bedingungen (UND, ODER, NICHT): Name, Geburtsdatum, Gruppen,
  Ort, Mitgliedsart, Rolle, Veranstaltung und Status bei einer Veranstaltung; *Hat Erziehungsberechtigte* und *Ist erziehungsberechtigt*
  nur, solange *Kinder und Erziehungsberechtigte verwenden* an ist. Antworten aus Formularen sind verschlüsselt und lassen sich nicht filtern.
