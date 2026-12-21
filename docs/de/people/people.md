# Personen

## Kontaktdaten und Land – technische Details

Jede Person hat **eine E-Mail-Adresse und eine Mobilnummer**, jedes Land einer Adresse ist ein **gültiger ISO-3166-1-Code**, und
jede E-Mail-Adresse in Kasmin wird in Kleinbuchstaben gespeichert. Diese Seite erklärt, warum, welche Regeln dahinterstehen, und die
Grenzen. Die Kurzfassung für die tägliche Arbeit steht auf den Seiten [Anmelden](../administration/login.md), [Import](import.md)
und [Meine Daten](../portal/my-data.md).

### Warum eine Adresse und eine Nummer

Fast allen genügen eine Adresse und eine Nummer. Mehrere davon, jede mit einer Verwendung, würden jedes Formular, jede Liste und
jede Schnittstelle komplizierter machen – und die Frage „Welche Adresse nimmt Kasmin für diese Mail?“ schwer zu beantworten.

Die Sonderfälle sind anders gelöst:

| Sonderfall | So geht es jetzt |
|---|---|
| Rechnungen an eine andere Person | die zahlende Person oder die erziehungsberechtigte Person ([Familien](families.md)) |
| Ein Kind mit eigener Adresse | das Kind bekommt eine eigene E-Mail-Adresse (Portal ab dem Mindestalter oder die Verwaltung) |
| Weitere Nummern für den Notfall | Notfallkontakte der Person oder des Kindes |
| Zwei Erziehungsberechtigte mit einem Postfach | eine Person behält es; die andere bekommt eine eigene Adresse oder keine |

### Die Regeln

```text
 Person ──► E-Mail-Adresse (0 oder 1) ──► Anmeldung · Informationen · Rechnungen
        └─► Mobilnummer    (0 oder 1) ──► Listen, Sicherheitsblatt, Notfall
```

- **Eine Person je Adresse.** Eine Adresse ist die Anmeldung genau einer Person (anonymisierte Personen zählen nicht). Das Formular
  der Person, REST/MCP und das Portal lehnen die Adresse einer anderen Person ab; öffentliche Formulare und der Import speichern
  die Person ohne sie und sagen es (der Import in der Zeile).
- **Eine bestätigte Adresse gehört der Person.** Ist sie bestätigt (durch einen Link oder die erste Anmeldung), ändert nur die
  Person sie – im Portal, mit einem Bestätigungslink an die neue Adresse, die die alte dann **ersetzt**. Die Verwaltung, REST/MCP
  und der Import können sie nicht ersetzen oder entfernen – auch nicht die Person selbst im Formular der Verwaltung (eine
  Sitzung oder ein Token in falschen Händen soll die Anmeldung nicht ohne Bestätigung umleiten). Administrator:innen können es,
  solange die Anmeldung der Person gesperrt ist (Postfach übernommen).
- **Eine Adresse, eine Schreibweise.** Gespeichert und gesucht wird ohne Leerzeichen am Rand, in Kleinbuchstaben und in Unicode
  NFC: `Jürgen@Example.org` mit einem zusammengesetzten „ü“ (u + Trema) ist dieselbe Adresse wie mit dem fertigen „ü“ und kann
  keiner zweiten Person gegeben werden.
- **Alles oder nichts.** Wird die Adresse abgelehnt, bleibt auch der Rest der Anfrage ungespeichert (Name, Adresse … in REST, MCP
  und den Formularen): Die Person wird nie halb geändert.
- **Tokens geben einer Person mit Verwaltungsrolle nie eine neue Adresse** (`403`): Wer dieses Postfach liest, käme sonst in die
  Verwaltung.
- **Links enden mit ihrer Adresse.** Ändert sich die Adresse oder wird sie entfernt, gelten die Links und Codes nicht mehr, die an
  sie geschickt wurden.
- Eine Stelle prüft alles: das Modell `ContactPoint` (und für die Formulare dieselbe Regel als Meldung am Feld,
  `ContactDetails::emailRule`). Die Datenbank hat zusätzlich einen eindeutigen Index auf Person und Art, damit keine zweite
  Adresse durchrutscht.

Wofür Adresse und Nummer gelten: die Anmeldung, jede Mail an die Person (auch Rechnungen und Mahnungen), Briefe (eine Person ohne
Adresse bekommt Briefe), die Listen einer Veranstaltung (Teilnehmende, Kontakte, Notfall), das Sicherheitsblatt (die
erziehungsberechtigte Person als erster Notfallkontakt), die Suche nach doppelten Einträgen, der Datenexport und die API.

### Doppelte Einträge zusammenführen

Der Dialog des Zusammenführens bietet E-Mail-Adresse und Mobilnummer wie den Namen an: Unterscheiden sich die beiden Einträge,
wählt die Verwaltung, welche bleibt. Bei der E-Mail-Adresse ist **nichts vorgewählt** (bei den anderen Feldern der erste Eintrag
bzw. der mit einem Wert): Sonst nähme ein Klick auf „Zusammenführen“ die Adresse des anderen Eintrags, sobald der erste keine hat
oder der zweite behalten wird. Regeln:

- Ohne Wahl (z. B. REST ohne `fields`) behält die behaltene Person ihre Adresse. Eine **Adresse des doppelten Eintrags kommt nie
  von selbst mit**: Ein Eintrag, den jemand anderer angelegt hat – eine Registrierung mit dem Namen der Person –, darf kein Weg in
  die Anmeldung der behaltenen Person werden. Im Dialog gewählt, kommt sie als nicht bestätigt mit.
- Eine **bestätigte** Adresse der behaltenen Person ersetzt ein Zusammenführen nie (es wird mit einer Meldung abgelehnt).
- Die Mobilnummer des doppelten Eintrags wird übernommen, wenn die behaltene Person keine hat.
- Was nicht bleibt, steht danach in den **Notizen** der behaltenen Person.

Beispiel: Kim (kim@example.org, +43 1 1) und der doppelte Eintrag Kim (kim.ash@example.org, +43 1 2); die Verwaltung wählt
kim.ash@example.org. Ergebnis: kim.ash@example.org (nicht bestätigt), +43 1 1; Notizen: „Beim Zusammenführen mit #42 nicht
übernommen: E-Mail: kim@example.org, Telefon: +43 1 2“.

### E-Mail-Adressen in Kleinbuchstaben

**Jede** E-Mail-Adresse in Kasmin – von Personen, Organisationen, Absendern, in den Einstellungen – wird in einer Schreibweise
gespeichert: ohne Leerzeichen am Rand, in Unicode NFC und in Kleinbuchstaben.

**Warum:** `Max.Muster@Example.org` und `max.muster@example.org` erreichen dasselbe Postfach. Der Teil vor dem `@` darf laut
Standard (RFC 5321) Groß und Klein unterscheiden, kein gängiger Anbieter macht davon aber Gebrauch. Eine Schreibweise macht
Listen, Exporte, die Suche nach doppelten Einträgen und Vergleiche in PHP (und auf SQLite) einfach und genau; MariaDB und MySQL
vergleichen ohnehin ohne Groß/Klein (Kollation `utf8mb4_unicode_ci`).

**Wo – an einer Stelle, nicht je Formular:**

| Was | Wo es vereinheitlicht wird |
|---|---|
| Die Funktion selbst | `App\Support\Input\EmailAddress::normalise()` (Trim, NFC, `mb_strtolower`) |
| Adresse einer Person (Verwaltung, Portal, öffentliche Formulare, Registrierung, Import, REST, MCP, Installer) | Modell `ContactPoint` |
| Organisationen, Absender und Antwortadresse, Kontaktadresse einer Veranstaltung, Notfallkontakte, offene Adressänderung | Trait `NormalisesEmails` des Modells |
| Adresse der Organisation, Adresse des Testmodus der Mails | `Settings::set()` (`Settings::EMAILS`) |
| Antworten eines Formularfelds vom Typ *E-Mail*, Adressen in einer Kontaktliste eines Formulars | `Forms::save()` |
| Suchen (Anmeldung, Registrierung, „hat schon eine andere Person“, Links und Codes, doppelte Einträge, Import) | dieselbe Funktion auf das Eingegebene |

Unicode: `mb_strtolower` schreibt `Ä` als `ä` und das große `ẞ` als `ß`; `ß` bleibt `ß` (es wird nie zu `ss`). Achtung: MariaDB/MySQL
mit `utf8mb4_unicode_ci` vergleichen `ß` und `ss` als gleich – eine Person mit `straße@…` und eine mit `strasse@…` lassen sich
dort nicht beide speichern, auf SQLite schon.

Nicht geändert: das Mailprotokoll (`to_address` gesendeter, `from_address` empfangener Mails) – es hält fest, was gesendet und
empfangen wurde.

### Land

Jedes Land einer Adresse ist ein **gültiger ISO-3166-1-Alpha-2-Code**, gespeichert in Großbuchstaben (`AT`, `DE`, `CH`).

- **Namen aus einer gepflegten Quelle:** `symfony/intl` (die Daten des Unicode CLDR, aktualisiert mit dem Paket) liefert die Namen
  aller Länder auf Deutsch und Englisch; Kasmin zeigt sie als „AT – Österreich“ bzw. „AT – Austria“, sortiert nach dem Code
  (`App\Support\Countries`).
- **Verwaltung:** eine durchsuchbare Auswahl im Formular der Person (Suche nach Code oder Name).
- **Portal und öffentliche Formulare:** eine Liste derselben Codes (ein natives `<select>`: Es funktioniert ohne JavaScript, das
  Kürzel tippen springt hin); in öffentlichen Formularen heißt eine leere Wahl das eigene Land.
- **REST, MCP und Import** prüfen den Code: `country` mit etwas anderem antwortet mit `422` („… ist kein gültiger Ländercode (ISO
  3166-1, zwei Buchstaben, z. B. AT – Österreich)“); im Import ist es ein Fehler der Zeile. Kleinbuchstaben sind in Ordnung (`at`
  → `AT`).

### Grenzen

- Eine Adresse je Person heißt auch ein Postfach für alle Mails dieser Person; eine Familienadresse ist die Adresse einer Person.
- Die **Notizen** zeigt das Portal nicht, sie sind aber Teil der Kopie der Daten, die die Person herunterladen kann (Auskunft nach
  der DSGVO). Was dort steht, sollte die Person lesen dürfen.
- Eine Mobilnummer besteht aus Ziffern, Leerzeichen und `+ ( ) / . -` (bis 40 Zeichen) – überall gleich geprüft, am Wert
  ohne Leerzeichen am Anfang und Ende: Formular der Person, Portal, öffentliche Formulare, REST (auch `guardian1_mobile` und
  `guardian2_mobile`), MCP und Import (eine Zeile mit anderer Mobilnummer wird abgelehnt, wie eine mit ungültiger
  E-Mail-Adresse). `ContactDetails::validMobile()` und `mobileRules()`. Gegen einen Nummernplan wird nicht geprüft; die
  Telefonnummern von Notfallkontakten bleiben freier Text (*„(02133) 40421, abends“*).
- Länder, die nicht in der ISO-Liste stehen (z. B. frei vergebene Codes), lassen sich nicht wählen.

## Personenauswahl: das eine Feld

Die Kurzfassung steht unter [Gruppen → Personen in Formularen auswählen](groups.md#personen-in-formularen-auswählen).
Diese Seite erklärt, was das Feld zeigt, wem es wen zeigt und warum es auch mit Tausenden Personen schnell bleibt.

### 1. Wo es vorkommt

Jedes Feld der Verwaltung, das nach Personen fragt, verwendet es: zahlende Person einer Einzelrechnung, Person einer
Auslage, die Person einer Buchung im Journal, Teilnehmende
(hinzufügen, Platz anbieten), Mitglieder und Warteliste einer Gruppe, Erziehungsberechtigte und Kinder, die Organisation einer
Veranstaltung und die einzelnen Empfänger:innen einer Aussendung. Nur das letzte wählt mehrere Personen; dort bietet das Feld
auch die Veranstaltungen an.

### 2. Was es zeigt

```text
 Feld geöffnet, nichts getippt                     Eingabe „ma"
 ┌──────────────────────────────────────┐          ┌──────────────────────────────────────────┐
 │ VERANSTALTUNGEN (nur Mehrfachauswahl)│          │ Veranstaltung: Ferienlager 2027 · 48 Tn. │
 │  Ferienlager 2027 · 48 Teilnehmende ▸│          │ Ben _Ma_ier · Vorstand, Betreuer:innen   │
 │ Vorstand                alle 7 wählen│          │ _Ma_ra Ash                               │
 │  ✓ Ben Maier                         │          └──────────────────────────────────────────┘
 │    Ann Zed                           │            jede Person einmal, Gruppen grau,
 │ Betreuer:innen         alle 12 wählen│            die Fundstelle unterstrichen
 │  ✓ Ben Maier   (in beiden Gruppen)   │
 │ Ohne Gruppe                          │
 │    Dan Moor … weitere 100 anzeigen … │
 └──────────────────────────────────────┘
```

- **Überschriften sind die Gruppen von Hand** (Art *von Hand*, keiner Veranstaltung zugeordnet), nach Namen sortiert.
  Regelgruppen und Gruppen einer Veranstaltung sind keine Überschriften: Regelgruppen können groß sein und überschneiden sich
  mit allem; Gruppen einer Veranstaltung erscheinen unter der Veranstaltung.
- **Innerhalb einer Gruppe** sind die Personen nach Nachname, dann Vorname sortiert. Eine Person in mehreren Gruppen steht in
  jeder; gewählt ist sie überall angehakt. *Ohne Gruppe* enthält alle ohne Gruppe von Hand.
- **Je Gruppe 20 Personen**, dann fügt *weitere N anzeigen …* jeweils bis zu 100 hinzu.
- **Die Suche** sucht jedes Wort in Vorname, Nachname oder E-Mail-Adresse (alle Wörter müssen passen: „ann mai“ findet Anna
  Maier, nicht jede Anna). Höchstens 30 Personen; bei mehr Treffern steht „bitte genauer suchen“.
- **Veranstaltungen** (nur bei Mehrfachauswahl): zuerst laufende, dann kommende, dann die in den letzten 12 Monaten beendeten
  (neueste zuerst), höchstens 30. Die Suche findet auch ältere („Veranstaltung: …“). Die Zahl zählt Teilnehmende mit den
  Status angemeldet, bestätigt und teilgenommen. Der Pfeil zeigt die vorkommenden Status (mit Anzahl, auch Warteliste oder
  storniert) und die Gruppen der Veranstaltung.

### 3. Eine feste Liste – und die dynamischen Felder einer Aussendung

Ein Klick auf eine Gruppe, eine Veranstaltung, einen Status oder eine Gruppe einer Veranstaltung übernimmt die Personen, die
**in diesem Moment** dabei sind, einzeln. Wer später in die Gruppe kommt, kommt nicht dazu; jede übernommene Person lässt sich
wieder einzeln entfernen.

Das Aussendungsformular behält seine dynamischen Felder: *Gruppen*, *Veranstaltung* und *Status* (mit ODER/UND) ermitteln die
Empfänger:innen erst beim Vorbereiten und Senden ([Aussendungen](../communication/mailings.md)). Das Feld *Einzelne Personen* fügt Personen
zusätzlich hinzu:

| Weg | Wann die Empfänger:innen feststehen | Beispiel |
|---|---|---|
| *Gruppen* / *Veranstaltung* / *Status* | beim Vorbereiten und Senden | eine Anmeldung von morgen bekommt die Aussendung noch |
| *Einzelne Personen* (auch per Klick auf Gruppe oder Veranstaltung darin) | beim Klick | die 48 Teilnehmenden von heute, niemand, der später dazukommt |

### 4. Rechte: keine Namen und keine Zahlen darüber hinaus

- Eine Rolle mit *Personen: ansehen* sieht alle. Felder anderer Bereiche zeigen alle auch einer Rolle mit vollem Zugriff auf
  diesen Bereich: die Finanzfelder (Rechnungen, Auslagen, Journal) mit *Finanzen*, die
  Organisation einer Veranstaltung mit *Veranstaltungen*, die Empfänger:innen einer Aussendung mit *Aussendungen* – wie vor
  diesem Feld.
- Jede andere Rolle sieht die Personen ihrer eigenen Veranstaltungen (dieselbe Regel wie die Personenliste) und sich selbst.
- Gruppen und Veranstaltungen zählen nur die Personen, die die Rolle sehen darf. Eine Gruppe ohne solche Personen fehlt ganz
  – schon ihr Name würde etwas verraten. Veranstaltungen sind nur die, die die Rolle sehen darf (wie in der Liste der
  Veranstaltungen).
- Anonymisierte Personen werden nie angeboten.
- Der Browser schickt nur Nummern. Beim Speichern wird jede Nummer nochmals nach denselben Regeln geprüft; eine gefälschte
  wird mit „Die Auswahl enthält Personen, die Sie hier nicht wählen dürfen“ abgelehnt.

### 5. Sichere Anzeige

Namen, Gruppen und Titel von Veranstaltungen werden immer als Text gezeigt (Alpine `x-text`), nie als HTML. Der
unterstrichene Teil eines Treffers kommt vom Server als eigenes Textstück mit einer Markierung; der Browser unterstreicht es
nur. Eine Person namens `<b>Jürgen</b>` erscheint genau so.

### 6. Schnell auch bei vielen Personen

Ein einfaches Webhosting erlaubt 30 Sekunden und 128 MB je Anfrage; das Feld braucht weit weniger, egal wie viele Gruppen:

| Anfrage | Abfragen | Was geladen wird |
|---|---|---|
| öffnen (ohne Suche) | 4 + 2 für Veranstaltungen | Nummern der Personen alphabetisch; die Gruppen von Hand; die heutigen Mitgliedschaften (zwei Zahlen je Zeile); Namen nur der gezeigten Personen (höchstens 20 je Gruppe); Veranstaltungen mit der Zahl der Teilnehmenden in einer Abfrage |
| weitere N anzeigen | 4 | wie oben, Namen nur der nächsten 100 |
| Suche | 3 + 1 für Veranstaltungen | höchstens 31 Personen mit ihren Gruppen und ihrer E-Mail-Adresse, je in einer Abfrage |
| ganze Gruppe / Veranstaltung | 3–4 | Nummern, dann die Namen dieser Personen |

Beispiel: 3.000 Personen in 25 Gruppen laden 3.000 Nummern und etwa 4.500 Zahlenpaare (einige hundert Kilobyte) und die Namen
von höchstens 500 Personen. Nichts wird je Gruppe, Person oder Veranstaltung geladen; ein Test sichert, dass die Zahl der
Abfragen nicht mit der Zahl der Gruppen und Personen wächst.

### 7. Tastatur, Screenreader, Handy

- Das Suchfeld ist ein Kombinationsfeld mit einem Bereich aus Knöpfen. Pfeil nach unten öffnet den Bereich und springt zum
  ersten Eintrag; Pfeil nach oben und unten bewegen sich darin, Pfeil nach oben am ersten Eintrag führt zurück ins Feld;
  Enter oder Leertaste wählt; Escape schließt und führt zurück ins Feld.
- Gewählte Personen stehen über dem Feld, jede mit einem Knopf *Entfernen: Name*. Personen in der Liste sagen, ob sie gewählt
  sind (`aria-pressed`). Hinzugefügt, entfernt und die Zahl der Treffer werden angesagt (`aria-live`).
- Jeder Eintrag ist mindestens 44 Pixel hoch; der Bereich scrollt innerhalb von 60 % der Bildschirmhöhe.
