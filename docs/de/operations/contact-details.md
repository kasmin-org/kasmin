# Kontaktdaten und Land – technische Details

Seit Paket N3 hat jede Person **eine E-Mail-Adresse und eine Mobilnummer**, und jedes Land einer Adresse ist ein **gültiger
ISO-3166-1-Code**; seit N6 wird jede E-Mail-Adresse in Kasmin in Kleinbuchstaben gespeichert. Diese Seite erklärt, warum, welche Regeln dahinterstehen, was das Update mit älteren Daten gemacht hat, und die
Grenzen. Die Kurzfassung für die tägliche Arbeit steht auf den Seiten [Anmelden](../admin/login.md), [Import](../admin/import.md)
und [Meine Daten](../portal/my-data.md).

## Warum eine Adresse und eine Nummer

Bis N3 konnte eine Person beliebig viele E-Mail-Adressen und Telefonnummern haben, jede mit Verwendungen (*Anmeldung*,
*Informationen*, *Rechnungen*, *Notfall*) und einer primären. Das kam aus Anforderungen für Sonderfälle: Rechnungen an eine andere
Adresse, eine eigene Adresse für Jugendliche, mehrere Notfallnummern, Importe mit mehreren Adressen. In der Praxis genügen fast
allen eine Adresse und eine Nummer, und die Verwendungen machten jedes Formular, jede Liste und jede Schnittstelle komplizierter –
und die Frage „Welche Adresse nimmt Kasmin für diese Mail?“ schwer zu beantworten.

Die Sonderfälle sind anders gelöst:

| Sonderfall | So geht es jetzt |
|---|---|
| Rechnungen an eine andere Person | die zahlende Person oder die erziehungsberechtigte Person ([Familien](../admin/families.md)) |
| Ein Kind mit eigener Adresse | das Kind bekommt eine eigene E-Mail-Adresse (Portal ab dem Mindestalter oder die Verwaltung) |
| Weitere Nummern für den Notfall | Notfallkontakte der Person oder des Kindes |
| Zwei Erziehungsberechtigte mit einem Postfach | eine Person behält es; die andere bekommt eine eigene Adresse oder keine |

## Die Regeln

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

## Doppelte Einträge zusammenführen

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

## Das Update von früheren Versionen

Die Migration `2028_04_10_000200_one_email_and_one_mobile_per_person` läuft einmal mit dem Update und verliert nichts:

1. **E-Mail:** Die Adresse mit der Verwendung *Anmeldung* bleibt (die bestätigte zuerst, wie die Anmeldung sie gewählt hat). Eine
   Person ohne so eine Adresse behält ihre primäre, sonst die erste – außer eine andere Person behält diese Adresse (dann die
   nächste).
2. **Mobilnummer:** Die primäre Nummer bleibt, sonst die erste.
3. Jede andere Adresse und Nummer kommt mit ihren Verwendungen in die neuen **Notizen** der Person und ins Audit-Protokoll
   (`person.contacts_reduced`, mit Art, Wert, Verwendungen, primär und bestätigt) und wird dann entfernt. Eine offene Änderung
   einer entfernten Adresse im Portal ersetzt jetzt die behaltene Adresse.
4. Die Verwendungen und das Merkmal „primär“ entfallen; ein eindeutiger Index erlaubt eine Adresse und eine Nummer je Person.
5. **Neue Anmeldungen:** Jede Adresse ist jetzt eine Anmeldung. Eine behaltene Adresse ohne die Verwendung *Anmeldung* (eine
   Adresse für Informationen, eine aus einem zusammengeführten Eintrag, eine, deren Anmeldung die Verwaltung entfernt hatte) öffnet
   die Anmeldung ihrer Person zum ersten Mal. Der Bericht nennt diese Personen (Anzahl und die ersten 20), damit die Verwaltung sie
   prüft und eine Anmeldung, die nicht sein soll, sperrt oder die Adresse ändert.

Bis das Update gelaufen ist (die Dateien sind neu, die Datenbank hat noch die Verwendungen), meldet nur eine Adresse mit
*Anmeldung* an, wie bisher: Administrator:innen melden sich an, um das Update zu starten, und dieselbe Adresse kann noch die
Informationsadresse einer anderen Person sein.

Der Bericht des Updates nennt, wie viele Personen und Einträge betroffen waren, z. B. *„… Bei 2 Personen wurden 4 weitere Adressen
und Nummern entfernt. Sie stehen in den Notizen der jeweiligen Person …“*. Jede Person wird in einer eigenen Transaktion
bearbeitet; ein zweiter Lauf der Migration ändert nichts.

```text
 vorher                                            nachher
 Kim  kim.info@…   (Informationen, primär)          Kim  kim@…  (bestätigt)       +43 660 2
      kim@…        (Anmeldung, bestätigt)                Notizen: kim.info@… (Informationen),
      kim.re@…     (Rechnungen)                                   kim.re@… (Rechnungen), +43 1 1 (Notfall)
      +43 1 1      (Notfall)
      +43 660 2    (primär)
 Lee  kim@…        (Informationen, primär)          Lee  lee@…
      lee@…        (Informationen)                       Notizen: kim@… (Informationen)
```

## E-Mail-Adressen in Kleinbuchstaben

Seit Paket N6 wird **jede** E-Mail-Adresse in Kasmin in einer Schreibweise gespeichert: ohne Leerzeichen am Rand, in Unicode NFC
und in Kleinbuchstaben. Vorher galt das nur für die Adresse einer Person (N3); die Adresse einer Organisation, der Absender, die
Einstellungen und die anderen behielten, was eingegeben wurde.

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

Vereinheitlicht wird nur ein neuer oder geänderter Wert. Ein Wert, den niemand anfasst, bleibt, wie er ist – wichtig für die
Adressen, die das Update unverändert gelassen hat (unten): Eine Bestätigung oder ein Bounce ändert sie nicht.

Unicode: `mb_strtolower` schreibt `Ä` als `ä` und das große `ẞ` als `ß`; `ß` bleibt `ß` (es wird nie zu `ss`). Achtung: MariaDB/MySQL
mit `utf8mb4_unicode_ci` vergleichen `ß` und `ss` als gleich – eine Person mit `straße@…` und eine mit `strasse@…` lassen sich
dort nicht beide speichern, auf SQLite schon.

Nicht geändert: das Mail-Protokoll (`to_address` gesendeter, `from_address` empfangener Mails) – es hält fest, was gesendet und
empfangen wurde.

### Das Update

Die Migration `2028_04_30_000100_email_addresses_in_small_letters` vereinheitlicht die gespeicherten Adressen einmal (in PHP: SQL
`LOWER()` kennt kein NFC). Für die Adressen von Personen entscheidet eine Regel:

```text
 vorher                          nachher                          warum
 Kim  Kim@Example.ORG            Kim  kim@example.org             niemand sonst hat sie
 Max  Max@example.org            Max  Max@example.org  (bleibt)   klein geschrieben wäre es Maxis
 Maxi max@example.org            Maxi max@example.org
```

- Eine Adresse, die dadurch die Adresse **einer anderen Person** würde, bleibt, wie sie ist. Nichts wird zusammengelegt, keine
  Person bekommt die Schreibweise einer anderen – die Anmeldung jeder Person bleibt, wo sie war (MariaDB/MySQL: wie bisher der
  ältere Eintrag; SQLite: die genaue Schreibweise).
- Der Update-Bericht sagt, wie viele Adressen geändert wurden, und nennt die unverändert gelassenen Adressen mit ihren Personen (die
  ersten 20). Eine Systemmeldung (Schlüssel `email_case_collisions`) sagt dasselbe; ihr Knopf öffnet *Personen → Doppelte
  Einträge*, wo jedes Paar von Personen mit derselben Adresse steht, egal welche Namen und Geburtsdaten. Dort zusammenführen
  oder einer der beiden eine andere Adresse geben; beim nächsten Speichern wird die verbleibende Adresse klein geschrieben.
- Organisationen, Absender, Veranstaltungen, Notfallkontakte und die Einstellungen haben keinen solchen Konflikt und werden alle
  vereinheitlicht.
- Offene Adressänderungen (verschlüsselt, kurz gültig) bleiben unberührt; die Bestätigung speichert die neue Adresse
  vereinheitlicht.
- Ein zweiter Lauf ändert nichts.

## Land

Jedes Land einer Adresse ist ein **gültiger ISO-3166-1-Alpha-2-Code**, gespeichert in Großbuchstaben (`AT`, `DE`, `CH`).

- **Namen aus einer gepflegten Quelle:** `symfony/intl` (die Daten des Unicode CLDR, aktualisiert mit dem Paket) liefert die Namen
  aller Länder auf Deutsch und Englisch; Kasmin zeigt sie als „AT – Österreich“ bzw. „AT – Austria“, sortiert nach dem Code
  (`App\Support\Countries`).
- **Verwaltung:** eine durchsuchbare Auswahl im Formular der Person (Suche nach Code oder Name). Ein gespeicherter Code, der nicht
  mehr gültig ist, bleibt sichtbar, bis jemand das richtige Land wählt; die Person lässt sich mit ihm weiter speichern (auch über
  REST), nur neu wählen lässt er sich nicht.
- **Portal und öffentliche Formulare:** eine Liste derselben Codes (ein natives `<select>`: Es funktioniert ohne JavaScript, das
  Kürzel tippen springt hin); in öffentlichen Formularen heißt eine leere Wahl das eigene Land.
- **REST, MCP und Import** prüfen den Code: `country` mit etwas anderem antwortet mit `422` („… ist kein gültiger Ländercode (ISO
  3166-1, zwei Buchstaben, z. B. AT – Österreich)“); im Import ist es ein Fehler der Zeile. Kleinbuchstaben sind in Ordnung (`at`
  → `AT`).
- **Das Update** (Migration `2028_04_10_000100_normalise_countries`) schreibt gespeicherte Werte in Großbuchstaben und leert leere.
  Ein Wert, der kein gültiger Code ist, **bleibt** und wird nicht gelöscht – nur die Organisation weiß, was gemeint war –, und wird
  mit der Anzahl und den ersten 20 Personen gemeldet.

## Grenzen

- Eine Adresse je Person heißt auch ein Postfach für alle Mails dieser Person; eine Familienadresse ist die Adresse einer Person.
- Die **Notizen** zeigt das Portal nicht, sie sind aber Teil der Kopie der Daten, die die Person herunterladen kann (Auskunft nach
  der DSGVO). Was dort steht, sollte die Person lesen dürfen.
- Eine Mobilnummer besteht aus Ziffern, Leerzeichen und `+ ( ) / . -` (bis 40 Zeichen) – seit N7 überall gleich geprüft, am Wert
  ohne Leerzeichen am Anfang und Ende: Formular der Person, Portal, öffentliche Formulare, REST (auch `guardian1_mobile` und
  `guardian2_mobile`), MCP und Import (eine Zeile mit anderer Mobilnummer wird abgelehnt, wie eine mit ungültiger
  E-Mail-Adresse). `ContactDetails::validMobile()` und `mobileRules()`. Gegen einen Nummernplan wird nicht geprüft; die
  Telefonnummern von Notfallkontakten bleiben freier Text (*„(02133) 40421, abends“*).
- Länder, die nicht in der ISO-Liste stehen (z. B. frei vergebene Codes), lassen sich nicht wählen.
