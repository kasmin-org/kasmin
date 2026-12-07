# Voraussetzungen, Cronjob und Hosting ohne Kommandozeile

> **Mindestanforderungen (seit 0.45)**
>
> | | Mindestens | Empfohlen |
> |---|---|---|
> | **PHP** | 8.3 – auch 8.4, 8.5 und 8.6 (8.6 wird getestet, ist aber noch als experimentell markiert) | die neueste davon, die der Hoster anbietet |
> | **Speicher** (`memory_limit`) | **128 MB** – für jede Funktion (seit 0.49 auch die Lagermappe) | **256 MB** als Reserve, verlangt von der mitgelieferten `public/.user.ini` ([Einzelheiten](#256-mb-als-reserve-publicuserini)) |
> | **Zeit je Anfrage** (`max_execution_time`) | **30 Sekunden** | 60 Sekunden oder mehr |
> | **Datenbank** | **MariaDB 10.11** oder **MySQL 8.4** oder neuer (seit 0.46.2), mit der Speicher-Engine **InnoDB** (automatisch getestet: MariaDB 11 und MySQL 8.4, jede Woche auch MariaDB 10.11) | die neueste Version, die das Hosting anbietet |
> | **Cronjob** | **Pflicht**: alle 5 Minuten, als Befehl oder als Webadresse | jede Minute |
> | **Browser** | **JavaScript** für die Verwaltung; im Portal und in öffentlichen Formularen für Selbstregistrierung, E-Mail-Felder und einige Feldarten ([Einzelheiten](#javascript)) | alles andere im Portal und in den öffentlichen Formularen geht ohne |
>
> Die Einzelheiten, die PHP-Erweiterungen und wofür jeder Punkt da ist: unten. *Administration → System → Systemstatus*
> prüft sie auf Ihrem Server.

## Warum 128 MB und 30 Sekunden reichen

Die kleinsten Pakete üblicher Webhoster geben PHP **128 MB** Speicher und **30 Sekunden** je Anfrage, größere Pakete 256 MB
oder mehr. Manche Hoster legen die Grenze des Pakets fest, andere lassen ein Skript bis zur Grenze des Pakets mehr verlangen;
auf einem virtuellen oder eigenen Server stellen Sie sie selbst ein. Kasmin ist für den kleinsten Fall gebaut: Seit 0.45 führt
der CI-Job *Webhoster limits* jeden schweren Vorgang mit 128 MB und 30 s aus und schlägt fehl, wenn einer mehr braucht (siehe
[CI](../../development/ci.md#webhoster-limits-since-045)). Gemessen auf dem Testrechner (Spitzenspeicher des ganzen
Testprozesses, der auch das Framework und die Testdaten hält – eine echte Anfrage braucht weniger):

| Vorgang | Zeit | Spitzenspeicher |
|---|---:|---:|
| Briefe-PDF: 40 Briefe mit ihren Rechnungen (das meiste auf einmal) | 9 s | 61 MB |
| Briefe-PDF im Hintergrund: ein Block zu 40 Briefen mit Rechnung (120 Briefe: 3 Blöcke, dann zusammengefügt) | 8 s je Block | 62 MB |
| Briefe-PDF im Hintergrund: eine Anfrage mit dem Zeitbudget (zwei Blöcke zu 40) | 17 s | 63 MB |
| Paket 20: Briefe-PDF, wenn Brief- und Rechnungsvorlagen verschiedene Seiteneinstellungen haben – jeder Brief und jede Rechnung ein eigenes Dokument, daher 15 je PDF (40 dauerten 31 s) | etwa 12 s | +26 MB |
| Paket 20: dasselbe mit Schweizer Zahlteil oder österreichischem Zahlschein auf den Rechnungen (zweimal erstellt) – 10 je PDF (40 dauerten 50 s) | etwa 13 s | +22 MB |
| Paket 20: ein Rechnungs-PDF oder eine Aktualisierung der Live-Vorschau im Editor | 0,7–1 s | +10 MB |
| Paket 20: Briefe-PDF mit 40 Briefen und ihren Rechnungen, 1 MB großes Logo im Briefkopf (das Logo geht einmal an DomPDF, nicht 80-mal) | etwa 7 s | +38 MB |
| Lagermappe: die Seite eines Kindes | 0,6 s | 32 MB |
| Lagermappe im Hintergrund: ein Block zu 30 Kindern mit Sicherheitsblatt (300 Kinder: 10 Blöcke, dann zusammengefügt) | 3 s je Block | 49 MB |
| Lagermappe im Hintergrund: eine Anfrage mit dem Zeitbudget (sechs Blöcke zu 30) | 17 s | 49 MB |
| Etiketten: 200 Personen | 1 s | 43 MB |
| Anwesenheitsliste von 400 Teilnehmenden als PDF | 4 s | 51 MB |
| Teilnehmendenliste von 400 Teilnehmenden als PDF | 7 s | 79 MB |
| Rechnungslauf: 400 Teilnehmende, 250 zahlende Personen (Entwürfe) | 12 s | 31 MB |
| *Ausstellen und senden* von 250 Rechnungen auf einmal | 9 s | 56 MB |
| ein Lauf der Mail-Warteschlange mit Rechnungs-PDFs | 20 s (hört dann auf, siehe unten) | 50 MB |
| 10.000 Buchungen: Journal als PDF (ein Teil, siehe unten) | 16 s | 74 MB |
| 10.000 Buchungen: Berichtspaket als PDF | 3 s | 48 MB |
| 10.000 Buchungen: Journal als XLSX / JSON | 14 s / 9 s | 33 MB |
| Import von 2.000 Personen (mit drei Regelgruppen, seit 0.50) | 6 Anfragen zu etwa 23 s (20 s Import, 3 s Gruppen) | 46 MB |
| Regelgruppen der in einer Anfrage geänderten Personen (seit 0.50) | höchstens 5 s, der Rest im Cronjob | 21 MB |
| Nummern für 4.000 Personen | 10 s | 21 MB |
| Gruppen mit Regeln, 4.000 Personen (stündlicher Lauf) | 4 s | 24 MB |
| tägliche Datensicherung (10.000 Buchungen) | 1 s | 24 MB |

**Warum trotzdem 256 MB empfohlen sind:** Platz für das, was mit Ihrem Verein wächst – große Exporte und Berichte der
Buchhaltung verlangen für ihre Anfrage 256 MB von PHP, wo der Hoster es erlaubt – und für die nächsten Versionen. **Keine
Funktion braucht sie** (seit 0.49; 0.48 brauchte sie für die Lagermappe, die jetzt in Blöcken zu 30 Kindern entsteht – siehe
[Listen → Lagermappe](lists.md#bis-30-kinder-sofort-mehr-im-hintergrund-seit-049)). Unter 128 MB warnt der Systemstatus; ab
128 MB ist alles in Ordnung, und er empfiehlt 256 MB, bis sie erreicht sind.

### Wie viele Teilnehmende in 128 MB passen

Eine Grenze wächst mit der Größe einer Veranstaltung: Die **Anwesenheitsliste und die Teilnehmendenliste als PDF** entstehen in
einer Anfrage, und ihr Speicher wächst mit der Zahl der Teilnehmenden (etwa 0,13 MB je Person; die Teilnehmendenliste mit
allen Spalten ist die größere). Gemessen im Dezember 2026 mit 128 MB, PHP 8.3 und MariaDB (Test `CampOf400PeopleTest`, Kinder in
Familien, Spitze des ganzen Testprozesses):

| Teilnehmende der Veranstaltung | Teilnehmendenliste als PDF | Anwesenheitsliste als PDF | in 128 MB? |
|---:|---:|---:|---|
| 400 | 82 MB | 52 MB | ja – in jedem vollen Lauf der CI getestet |
| 700 | 120 MB | 65 MB | ja, knapp |
| 800 | 132 MB | 70 MB | **nein** – die Teilnehmendenliste scheitert |

Mit 128 MB gehen diese Listen also **bis etwa 650 Teilnehmende je Veranstaltung** (die gemessene Grenze von etwa 760, abzüglich
etwa 10 % Reserve); Rechnungslauf, *Ausstellen und senden* und die Mail-Warteschlange einer solchen Veranstaltung bleiben
ebenfalls in den Grenzen (bei 700 Teilnehmenden: 38, 75 und 54 MB). Mit **256 MB** (empfohlen, `public/.user.ini`) ist Platz
für etwa doppelt so viele. Für eine größere Veranstaltung wählen Sie für das PDF weniger Spalten oder exportieren die Liste als
XLSX oder CSV.

### 256 MB als Reserve: public/.user.ini

**`public/.user.ini`** (seit 0.48 in jedem Paket, im Ordner des Einstiegsskripts `index.php`) enthält `memory_limit = 256M`.
Hoster, die PHP als **FastCGI / PHP-FPM** betreiben – fast alle Webhoster, z. B. all-inkl.com –, lesen diese Datei und nehmen
den Wert für jede Anfrage von Kasmin. PHP merkt sie sich bis zu **5 Minuten** (`user_ini.cache_ttl`): Nach einer Installation
oder einem Update ändert sich die Grenze womöglich erst dann. Wo die Datei nicht wirkt – mit **`mod_php`** (PHP als Modul von
Apache), wenn der Hoster **den Wert festlegt** (`php_admin_value`, eine Grenze des Pakets, `ini_set()` abgeschaltet) oder wenn
das Paket selbst weniger hat –, **fehlt nichts**: Jede Funktion arbeitet mit 128 MB, der Systemstatus vermerkt nur *der Server
lässt Kasmin für große PDFs nicht mehr belegen; das ist in Ordnung*.

**Warum die Datei bleibt (entschieden in 0.49):** Seit die Lagermappe in Blöcken entsteht, braucht keine Funktion sie mehr. Sie
bleibt, weil sie harmlos und weiter nützlich ist: Sie ist nur eine Obergrenze (PHP nimmt Speicher, wie es ihn braucht, nicht die
256 MB auf einmal), sie gibt den großen Exporten und Berichten Platz, die mehr verlangen, wo sie dürfen, und ein Update würde sie
ohnehin nicht entfernen (ein Update ersetzt die Dateien des Pakets; eine Datei, die nicht mehr darin ist, bliebe auf dem Server
liegen). Jedes **Update ersetzt** die Datei: Eine eigene Änderung geht verloren (sie enthält nur diesen einen Wert). Gibt Ihr
Server PHP mehr als 256 MB, senkt die Datei das auf 256 MB – das ist für Kasmin reichlich; wer mehr behalten will, stellt es im
Kundenmenü des Hosters ein und entfernt die Zeile.

**Bis 0.48** entstand die Lagermappe in einem Stück und brauchte diese 256 MB (ab etwa 200 Kindern auch mehr als 30 Sekunden);
ohne sie war ihr Knopf ausgegraut, und REST antwortete `503`. Seit 0.49 entsteht eine Lagermappe von mehr als 30 Kindern im
Hintergrund in Blöcken zu 30, jeder Block etwa 3 Sekunden und 50 MB von 128 auf dem Testserver: 300 Kinder sind 10 Blöcke,
alle innerhalb von 128 MB und 30 Sekunden je Anfrage.

## Lange Aufgaben arbeiten in Blöcken

Keine Anfrage von Kasmin soll an die Zeitgrenze des Hosters stoßen. Eine Aufgabe, die länger dauern kann, arbeitet in
**Blöcken** etwa zwei Drittel von `max_execution_time` lang – **20 Sekunden** bei den üblichen 30, nie mehr als 20 – und macht
mit der nächsten Anfrage oder dem nächsten Lauf des Cronjobs weiter. In einem Aufruf des Cronjobs teilen sich alle Aufgaben
stattdessen das **Budget des Aufrufs** (seit 0.48, beim Hoster gemessen; [unten](#ein-aufruf-ein-zeitbudget-für-alle-aufgaben-seit-048)):

| Aufgabe | Block | Weiter mit |
|---|---|---|
| Import von Personen | 25 Zeilen je Transaktion; etwa 400 Zeilen je Anfrage | der Importseite (sie fragt selbst nach dem nächsten Block und zeigt „1250 von 2000 Zeilen importiert“), `POST /imports/{nummer}/continue`, dem Cronjob |
| Nummern eines automatischen Feldes | 100 Personen je Transaktion | dem nächsten Klick oder API-Aufruf, dem Cronjob |
| Mail-Warteschlange | bis zu 100 Mails je Lauf, hört auf, wenn das Budget des Aufrufs aufgebraucht ist | dem nächsten Lauf des Cronjobs |
| Bankimport | hört nach einer Zeile auf, wenn die Zeit um ist | derselben Datei, noch einmal hochgeladen (siehe [Bankabgleich](bank-reconciliation.md)) |
| Journal als PDF | ein Teil hat höchstens etwa 12.000 gedruckte Zeilen (etwa 3.000 Buchungen) | dem nächsten Teil, auf der Berichtsseite gewählt (*Teil*) oder mit `?part=` |
| Briefe-PDF und Etiketten von Briefen (seit 0.46) | 40 Briefe (Etiketten: ganze Bögen mit höchstens 200); ein weiterer Block nur, wenn er in die restliche Zeit und den Speicher passt; am Ende zu einer Datei zusammengefügt | der Seite *Zu drucken* (sie fragt selbst alle 5 Sekunden nach), `POST /letters/jobs/{nummer}/continue`, dem Cronjob |
| Lagermappe von mehr als 30 Kindern (seit 0.49) | 30 Kinder (Seiten); ein weiterer Block nur, wenn er in die restliche Zeit und den Speicher passt; am Ende zu einer Datei zusammengefügt | der Seite *Listen* (sie fragt selbst alle 5 Sekunden nach), `POST /camp-folder/jobs/{nummer}/continue`, dem Cronjob |

**Beispiel – Import von 2.000 Personen:** etwa 47 ms je Zeile → 5 Anfragen zu 20 s. Mit offener Importseite: nach etwa zwei
Minuten fertig. Seite geschlossen: Der Cronjob importiert, solange das Budget eines Aufrufs reicht (25 s, bis es gemessen ist) –
mit einem Cronjob alle **5 Minuten** dauert der Rest etwa 20 Minuten, jede **Minute** etwa 4 Minuten; ein Hoster, der einen
Aufruf länger laufen lässt (das gemessene Budget), braucht weniger Aufrufe. Die noch offenen Zeilen warten verschlüsselt im
Import und werden mit dem letzten Block gelöscht; ein laufender Import lässt sich jederzeit zurückrollen (*Import → Importe*).

**Beispiel – Briefe-PDF:** Ein Druck von mehr als 40 Briefen entsteht im Hintergrund in Blöcken zu 40 und wird zu einer Datei
zusammengefügt (siehe [Briefe](letters.md#2a-mehr-als-40-briefe-im-hintergrund-seit-046)). 120 Briefe mit ihren Rechnungen =
**3 Blöcke zu 40**, auf dem Testserver je etwa 8 Sekunden:

```text
Klick „Alle drucken“   Block 1 (8 s)                          „PDF wird erstellt … (Block 2 von 3)“
Seite offen            alle 5 s: Blöcke 2 und 3, zusammenfügen  fertig nach etwa 30 Sekunden
Seite zu               der nächste Lauf des Cronjobs:         Blöcke 2 und 3 (16 s seines Budgets), zusammenfügen
                         alle 5 Minuten                       fertig nach etwa 5–10 Minuten
                         jede Minute                          fertig nach etwa 1–2 Minuten
```

Ein Lauf macht so viele Blöcke, wie in sein Budget passen (was die anderen Aufgaben davon übrig lassen) – bei 25 s auf dem
Testserver zwei; auf einem langsameren Server (etwa
12 s je Block) einen je Lauf, dann brauchen 120 Briefe zwei Läufe: etwa **10 Minuten** mit einem Cronjob alle 5 Minuten. Die
Glocke oben in der Verwaltung meldet der Person, die das PDF gestartet hat, wenn es fertig ist. Jeder Block bleibt weit unter den
Grenzen (8 s, 62 MB von 128). Bis 0.45 druckten Sie sie selbst in Teilen zu 40.

**Beispiel – Lagermappe:** 300 Kinder mit Sicherheitsblatt = **10 Blöcke zu 30**, je etwa 3 Sekunden auf dem Testserver. Der
Klick auf *Lagermappe erstellen* macht sechs davon in seinen 20 Sekunden, die offene Seite *Listen* die anderen vier mit ihrer
nächsten Nachfrage – fertig nach etwa 30 Sekunden; bei geschlossener Seite macht der nächste Lauf des Cronjobs sie fertig. Jeder
Block bleibt weit unter den Grenzen (3 s, 49 MB von 128); siehe [Listen → Lagermappe](lists.md#bis-30-kinder-sofort-mehr-im-hintergrund-seit-049).

## Der Cronjob (erforderlich)

Kasmin braucht **einen Cronjob, der alle 5 Minuten läuft** (jede Minute geht auch und ist schneller). Er ist **Pflicht** –
[unten](#ohne-cronjob-funktioniert-kasmin-nicht) steht, was ohne ihn ausfällt.

### Ohne Cronjob funktioniert Kasmin nicht

Zwischen zwei Klicks tut Kasmin nichts von selbst: Alles, was später, regelmäßig oder im Hintergrund geschehen muss, erledigt
der Cronjob. Ohne ihn:

- **verlässt keine Mail Kasmin** – nicht die Anmeldecodes des Portals (wer nicht schon angemeldet ist, kann sich nicht
  anmelden), nicht die Bestätigungen von Anmeldungen, Rechnungen, Mahnungen, Newsletter oder die Mails von
  Automatisierungen; sie warten alle in der Warteschlange;
- **bleibt lange Arbeit auf halbem Weg stehen:** ein Import von Personen, dessen Seite geschlossen wurde, Briefe-PDFs mit mehr
  als 40 Briefen, Lagermappen mit mehr als 30 Kindern, Nummern eines automatischen Feldes für viele Personen;
- **geschieht nichts rechtzeitig:** Anmeldungen öffnen und schließen nicht von selbst (Status der Veranstaltungen), Gruppen mit
  Regeln bleiben, wie sie sind, Automatisierungen und Erinnerungen laufen nicht, Antworten und Rückläufer werden nicht abgeholt,
  Webhooks nicht zugestellt;
- **gibt es keine tägliche Datensicherung**, kein Löschen von Daten, deren Frist um ist (Aufbewahrung), kein Buchen von Belegen;
- **gibt es kein automatisches Update** und keinen Hinweis auf eine neue Version (GitHub wird nicht gefragt).

Der Systemstatus zeigt einen Fehler, und Administratorinnen und Administratoren bekommen nach 15 Minuten ohne Aufruf die
Benachrichtigung **„Cronjob nicht eingerichtet“** (siehe *Lebenszeichen* unten).

### Was er tut: jede Aufgabe

Jeder Aufruf führt Kasmins eigene Ablaufsteuerung einmal aus. Sie sieht auf die Uhr und startet, was fällig ist:

| Aufgabe | Wofür | Wann |
|---|---|---|
| `kasmin-release-check` | fragt GitHub nach neuen Versionen (eine Abfrage; nie, solange das Limit von GitHub erreicht ist, [warum](upgrading.md#nach-neuen-versionen-fragen-seit-0471)) | täglich, wenige Minuten vor der Uhrzeit des automatischen Updates (05:00: zwischen 4:40 und 4:54, je Installation fest); ein Fehlschlag eine Stunde später noch einmal |
| `kasmin-auto-update` | das automatische Update (wenn eingeschaltet), und das Fertigstellen eines, das die Dateien ersetzt hat | bei jedem Aufruf, wenn eines fällig ist (ab seiner Uhrzeit – gleich nach der Prüfung bei GitHub) |
| `kasmin:mail:send` | sendet die Mail-Warteschlange: Anmeldecodes, Bestätigungen, Rechnungen mit ihren PDFs, Newsletter (bis zu 100 Mails je Aufruf, im Budget) | bei jedem Aufruf |
| `kasmin:mail:fetch` | holt Antworten und Rückläufer aus dem Postfach (falsche Adressen werden markiert) | alle 5 Minuten |
| `kasmin:notifications:digest` | die tägliche Zusammenfassung der Benachrichtigungen per Mail | täglich zu ihrer Uhrzeit (7:00) |
| `kasmin:system:check` | Systemprüfung: PHP-Version, die gespeicherte Versionsliste, Cronjob, Fehlerdetails, Datenbank-Version (Systembenachrichtigungen) | stündlich |
| `kasmin:backup` | die tägliche Sicherung der Datenbank (und die Kopie außerhalb des Servers, wenn eingerichtet) | täglich ab 2:30 |
| `kasmin:groups:update` | Gruppen mit Regeln: wer jetzt dazugehört (Änderungen zählen seit 0.50 sofort; dieser Lauf ist für Daten und das Sicherheitsnetz) | stündlich; beim nächsten Aufruf, wenn eine Anfrage Personen übergeben hat ([Gruppen](groups.md#wann-regelgruppen-neu-berechnet-werden)) |
| `kasmin:events:status` | Status der Veranstaltungen: Anmeldung öffnet, schließt, die Veranstaltung endet | bei jedem Aufruf |
| `kasmin:book-documents` | bucht fällige Belege (Buchhaltung) | täglich ab 3:15 |
| `kasmin:automations:run` | Automatisierungen, deren Zeit gekommen ist (Erinnerungen vor einer Veranstaltung …) | stündlich |
| `kasmin:webhooks:deliver` | stellt wartende Webhooks zu | bei jedem Aufruf |
| `kasmin:continue` | lange Arbeit in Blöcken: Importe von Personen, Nummern automatischer Felder, Briefe-PDFs und Lagermappen (0.49); löscht ihre Dateien nach 24 Stunden | bei jedem Aufruf, im Budget (mindestens ein Block) |
| `kasmin:privacy:retention` | löscht oder anonymisiert Daten, deren Aufbewahrungsfrist um ist | täglich ab 3:30 |
| `kasmin:accounting:retention` | Aufbewahrung der Buchhaltungsdaten und Belege | täglich ab 3:40 |
| `kasmin:person-fields:remind` | Erinnerungen an Daten von Stammdatenfeldern (z. B. ein Nachweis, der abläuft) | täglich ab 6:45 |
| `kasmin:proxy:check` | die Adressliste von Cloudflare (einmal am Tag; nach einem Fehlschlag eine Stunde später wieder) und die kompilierten Proxy-Einstellungen; in der Nacht, ob die [Proxy-Einstellung](#reverse-proxy) zu den Anfragen des letzten Tages passt | stündlich; die Prüfung ab 04:20 |

Jeder Aufruf merkt sich außerdem seine Uhrzeit (das **Lebenszeichen**). Eine tägliche oder stündliche Aufgabe läuft einmal beim
ersten Aufruf nach ihrer Uhrzeit; ein Aufruf, der ein paar Minuten zu spät kommt, schadet also nicht, und eine Aufgabe, die auf
den nächsten Aufruf wartet (siehe unten), verliert nichts. Jede Aufgabe läuft höchstens einmal gleichzeitig (ein Aufruf, der
kommt, während der vorige noch daran arbeitet, lässt sie aus). Bricht der Hoster einen Aufruf mitten drin ab, wird die Sperre
der laufenden Aufgabe nicht entfernt; sie endet von selbst – nach **10 Minuten** für die Mail-Warteschlange und die lange Arbeit
in Blöcken, nach einer Stunde für die anderen Aufgaben jedes Aufrufs oder jeder Stunde, nach einem Tag für die Sicherung, das
Buchen der Belege und die Aufbewahrung der Buchhaltungsdaten.

**Lebenszeichen:** Der Systemstatus zeigt *Cronjob: zuletzt vor 3 Minuten*; nach **15 Minuten** ohne Aufruf bekommen
Administratorinnen und Administratoren die Benachrichtigung **„Cronjob nicht eingerichtet“**, und der Systemstatus zeigt einen
Fehler, bis zum nächsten Aufruf.

### Ein Aufruf: ein Zeitbudget für alle Aufgaben (seit 0.48)

Alle Aufgaben eines Aufrufs teilen sich **ein Zeitbudget**. Vor 0.48 hatte jede Aufgabe eigene 20 Sekunden, ein Aufruf dauerte
also ihre Summe – 40 bis 50 Sekunden –, länger als viele Hoster erlauben. Jetzt:

```text
Aufruf des Cronjobs (alle 5 Minuten)
 │
 ├─ Lebenszeichen, Abstand der Aufrufe, Ergebnis der letzten Messung
 ├─ Budget dieses Aufrufs: beim Hoster gemessen (25 s bis zur ersten Messung)
 │
 ├─ 1. kasmin-release-check, kasmin-auto-update        immer zuerst
 ├─ 2. die anderen Aufgaben, abwechselnd               eine Aufgabe startet nur, solange 5 s des Budgets übrig sind;
 │      kasmin:continue (12 s)  ← zuerst gestartet,     eine Aufgabe in Blöcken hört nach dem Block auf, in dem das
 │      kasmin:mail:send (6 s)    sie musste warten     Budget aufgebraucht wurde
 │      kasmin:events:status …
 │      kasmin:webhooks:deliver ✗ nicht gestartet: weniger als 5 s übrig → der nächste Aufruf beginnt damit
 │
 └─ 3. einmal täglich, in einem ruhigen Aufruf: die Messung (unten)
```

- **Abwechselnd:** Der nächste Aufruf beginnt mit der Aufgabe, die der vorige nicht mehr starten konnte, dann folgen die anderen;
  keine Aufgabe wartet für immer. Die Prüfung bei GitHub und das automatische Update kommen immer zuerst (ein Update, das noch
  fertigzustellen ist, darf nicht auf Aufgaben treffen, die die neue Datenbank brauchen); hat das automatische Update gerade die
  Dateien ersetzt, laufen die anderen Aufgaben im nächsten Aufruf, mit dem neuen Code. Solange ein Upgrade der Datenbank wartet
  (Dateien einer neuen Version hochgeladen, Upgrade noch nicht ausgeführt), laufen nur diese beiden; die anderen warten, bis das
  Upgrade fertig ist ([system.md](system.md#die-umstellung-auf-utc-update-auf-paket-11)).
- **Im Budget:** Die Mail-Warteschlange, die Importe, die Nummern und die PDFs im Hintergrund (Briefe, Lagermappen) arbeiten, solange das Budget reicht, und
  hören nach der Mail bzw. dem Block auf, in dem es aufgebraucht wurde; ein begonnener Block wird fertig (ein Importblock dauert
  1–2 s, ein Block von 40 Briefen etwa 8 s). Dafür sind die 10 % der Messung da.

**Beispiel (Budget 29 s, alle 5 Minuten):** ein Import von 2.000 Personen bei geschlossener Seite und 100 wartende Mails. Ein
Aufruf sendet etwa 6 s lang Mails, importiert Blöcke zu 25 Personen, bis das Budget aufgebraucht ist (etwa 500 Zeilen), und
lässt die Webhooks dem nächsten Aufruf. Mit den alten 20 s je Aufgabe dauerte der Aufruf 40 s, und der Hoster brach ihn bei 30 s
ab.

### Wie Kasmin das Budget misst

Wie lange ein Hoster eine Anfrage laufen lässt, steht nirgends: `max_execution_time` zählt auf Linux nur die Rechenzeit von PHP,
und der Webserver oder PHP-FPM brechen eine Anfrage nach der Uhr ab. Deshalb misst Kasmin es:

1. Einmal täglich, im ersten **ruhigen** Aufruf (keine Mails, Importe, Nummern oder PDFs im Hintergrund warten – sonst am nächsten Tag),
   macht der Aufruf nach seinen Aufgaben weiter und **wartet nur**, ohne den Server zu belasten, und notiert **jede Sekunde** die
   Uhrzeit.
2. Bricht der Hoster ihn ab, liest der nächste Aufruf die zuletzt notierte Zeit: **So lange darf ein Aufruf laufen.** Das Budget
   ist diese Zeit **minus 10 %, auf ganze Sekunden abgerundet** – aber nie weniger als **20 Sekunden** (seit 0.51; vorher 10):
   Eine Messung, die etwas anderes kurz nach ihrem Beginn beendet hat (ein Neustart von PHP-FPM oder des Servers), ließe sonst
   bis zur nächsten Messung ein Budget von wenigen Sekunden. Ein Hoster, der Aufrufe wirklich vor 20 Sekunden abbricht, erfüllt
   die Mindestanforderungen nicht (30 Sekunden je Anfrage): Der Systemstatus zeigt das rot an
   ([unten](#ein-hoster-der-aufrufe-vor-20-sekunden-abbricht)).
3. Das Warten hört an der **Obergrenze von selbst auf: 80 % des Abstands zweier Aufrufe** (Kasmin erkennt ihn an den Aufrufen),
   nie mehr als 5 Minuten – so endet ein Aufruf immer, bevor der nächste beginnt. Lässt der Hoster ihn bis dahin warten, ist die
   Obergrenze das Budget.
4. Bis zur ersten Messung ist das Budget **25 Sekunden**. Lässt sich `max_execution_time` von PHP selbst nicht aufheben
   (`set_time_limit()` abgeschaltet), bleibt das Budget auch 10 % darunter.
5. Neu gemessen wird: jeden Tag; **sofort**, wenn ein Aufruf nicht fertig wurde (der Hoster hat ihn unerwartet abgebrochen –
   seine Markierung war noch da, und er hat 90 Sekunden lang kein Lebenszeichen gegeben, [siehe unten](#nur-echte-abbrüche-zählen);
   nicht, wenn die letzte Messung jünger als eine Stunde ist); und wenn eine Administratorin oder
   ein Administrator auf der Systemseite **Jetzt messen** klickt (mit dem nächsten Aufruf, auch wenn er nicht ruhig ist). Jede
   Messung wartet, bis Kasmin vier Aufrufe gesehen hat und ihren Abstand kennt – sonst wäre die Obergrenze nicht bekannt. Es
   läuft immer nur **eine** Messung: Aufrufe, die sich mit ihr überschneiden (ein zweiter Cron-Dienst, ein Dienst, der nach
   seinem eigenen Zeitlimit noch einmal fragt), starten keine weitere.

Mit der Webadresse wartet die Messung **nach** der Antwort: Der Cron-Dienst bekommt sein `"ok":true` sofort (PHP-FPM sendet
die Antwort und macht weiter; Apache mit `mod_php` bekommt die Länge der Antwort und `Connection: close`, so hat auch dort der
Cron-Dienst die ganze Antwort sofort – geprüft mit `php:8.3-apache`: 0,2 s statt der ganzen Wartezeit).

| Hoster | Cronjob | Gemessen | Budget | Der Systemstatus sagt |
|---|---|---|---|---|
| bricht Anfragen nach 30 s ab | alle 5 Minuten | Abbruch nach 33 s | 29 s | „Hoster bricht nach 33 s ab → Budget 29 s“ |
| bricht Anfragen nach 120 s ab | jede Minute | kein Abbruch bis 48 s (80 % von 60 s) | 48 s | „kein Abbruch bis zur Obergrenze gemessen – Cron läuft alle 1 Min., deshalb endet ein Lauf nach 48 s“ |
| keine Grenze (Kommandozeile, eigener Server) | alle 5 Minuten | kein Abbruch bis 240 s | 240 s | „… alle 5 Min., deshalb endet ein Lauf nach 240 s“ |
| `max_execution_time` 30 s, `set_time_limit()` abgeschaltet | alle 5 Minuten | kein Abbruch bis 240 s | 27 s | „max_execution_time ist 30 s und lässt sich nicht aufheben … → Budget 27 s“ |
| noch nicht gemessen (neue Installation, erste Aufrufe) | – | – | 25 s | „noch nicht gemessen – Startwert 25 s“ |

*Administration → System → Systemstatus* zeigt im Abschnitt **Cronjob: Zeitbudget je Aufruf**, woher das Budget kommt (die
Sätze der Tabelle), den Abstand der Aufrufe und die Obergrenze, `max_execution_time`, wie der Cron-Aufruf es sieht, wie die
Aufgaben laufen (unten), die letzten zehn Messungen und den Knopf **Jetzt messen** (Administrator:innen). Jede Änderung des
Budgets steht im Audit-Log (Kategorie System), mit der Messung, aus der sie kommt.

#### Nur echte Abbrüche zählen

Jeder Aufruf hinterlässt eine Markierung, solange er läuft, und entfernt sie am Ende. Eine Markierung, die lange nach ihrem
Budget noch da ist, heißt: Der Hoster (oder PHP, oder der Speicher) hat den Aufruf mittendrin abgebrochen. Bis 0.50 sah ein
Aufruf, der einfach beschäftigt war – eine Aufgabe, die länger als Budget plus 90 Sekunden brauchte, etwa ein großer Importblock
auf einem langsamen Server –, genauso aus und löste eine neue Messung aus. Seit 0.51 gibt ein arbeitender Aufruf
**Lebenszeichen**: alle 10 Sekunden, solange eine Aufgabe als eigener PHP-Befehl läuft, und immer dann, wenn eine Aufgabe im
Aufruf selbst fragt, wie viel von ihrem Budget übrig ist (zwischen ihren Blöcken). Als abgebrochen gilt ein Aufruf nur, wenn
sein Budget vorbei ist **und** sein letztes Lebenszeichen älter als 90 Sekunden ist.

```
  Aufruf A beginnt 10:00:00, Budget 29 s ── Aufgabe „Import“ läuft als eigener Befehl ────────► endet 10:04:10
           Markierung: lebt 10:00:10, 10:00:20, … 10:04:00                                       Markierung entfernt
  Aufruf B   10:05:00 ── die Markierung von A ist weg: nichts zu tun
  Aufruf B'  10:02:00 (während A noch arbeitet) ── Budget von A vorbei, aber A lebte um 10:01:50 → beschäftigt, kein Abbruch

  Aufruf C beginnt 11:00:00 ── der Hoster beendet ihn um 11:00:31 (kein Lebenszeichen mehr nach 11:00:30)
  Aufruf D   11:05:00 ── Budget von C endete 11:00:29, letztes Lebenszeichen 11:00:30 + 90 s < 11:05:00 → abgebrochen: neu messen
```

#### Ein Hoster, der Aufrufe vor 20 Sekunden abbricht

Die Mindestanforderung sind 30 Sekunden je Anfrage. Finden **zwei Messungen nacheinander**, dass der Hoster einen Aufruf des
Cronjobs **vor 20 Sekunden** abbricht (oder liegt `max_execution_time` von PHP unter 20 Sekunden und lässt sich nicht aufheben), arbeitet Kasmin
trotzdem mit einem Budget von 20 Sekunden – mit einem kleineren könnte kaum eine Aufgabe beginnen –, aber solche Aufrufe werden
oft mitten in der Arbeit abgebrochen, und Mails, Importe und PDFs gehen nur in sehr kleinen Schritten weiter. Der Systemstatus
zeigt dann eine rote Zeile **Cronjob: Hoster bricht Aufrufe zu früh ab**, und alle Administrator:innen bekommen eine
Systembenachrichtigung (Glocke und Mail). Beide enthalten einen Text zum Weiterleiten an den Hoster, zum Beispiel:

> Guten Tag, unsere Webanwendung Kasmin ruft als Cronjob alle 5 Minuten die Adresse https://lager.example.org/system/cron auf
> (HTTP-GET). Der Server bricht diese Aufrufe nach etwa 14 Sekunden ab. Die Anwendung braucht mindestens 30 Sekunden je Aufruf
> (max_execution_time von PHP und das Zeitlimit des Webservers bzw. von PHP-FPM, z. B. request_terminate_timeout). Könnten Sie
> das Limit für diese Adresse auf mindestens 30 Sekunden erhöhen oder uns sagen, welches Paket das bietet? Vielen Dank.

Die Adresse im Text enthält nie den Token. Findet eine spätere Messung 20 Sekunden oder mehr, verschwindet die Zeile, und die
Benachrichtigung ist erledigt.

**Eine kurze Messung wird nachgemessen (seit Entscheidung 9B).** Einer einzelnen Messung unter 20 Sekunden traut Kasmin nicht
sofort: Auch etwas anderes kann die Messung beendet haben (ein Neustart von PHP-FPM oder des Servers). Kasmin misst dann **eine
Stunde später** nach (nicht früher, auch nicht durch die tägliche Messung); bis dahin sagt das die Zeile *Cronjob:
Zeitbudget*, ohne Rot und ohne Mail, z. B. *Eine Messung endete nach 12 s, unter den 20 s, die Kasmin mindestens braucht. Kasmin
misst um 11:00 nach …*. Das Protokoll hält *system.cron_budget_short_once* fest. Erst wenn auch die zweite Messung unter 20
Sekunden liegt, kommt die rote Zeile mit der Benachrichtigung und ihrer Mail:

```text
10:00  Messung: Abbruch nach 12 s       → Budget 20 s, „Kasmin misst um 11:00 nach“, kein Rot, keine Mail
11:00  Messung: Abbruch nach 13 s       → rote Zeile „Hoster bricht Aufrufe zu früh ab“, Benachrichtigung + Mail
       (oder: kein Abbruch bis 240 s    → Budget 240 s, nichts rot – die erste war ein Zufall)
```

Eine einzelne kurze Messung von **vor dem Update auf 0.61** (sie war damals rot) wird genauso nachgemessen, eine Stunde nach
ihr; bis dahin nennt die Zeile diese Uhrzeit.

### Mit oder ohne `proc_open()`

Wo PHP Prozesse starten darf – die Funktion `proc_open()` und ein PHP für die Kommandozeile –, läuft jeder Befehl als **eigener
PHP-Befehl** mit frischem Speicher. Manche Hoster schalten `proc_open()` ab. Seit 0.48 laufen die Aufgaben dann **nacheinander im
Aufruf selbst**, im selben Budget (vorher lief nur das Lebenszeichen: Der Cronjob wirkte in Ordnung, aber keine Mail ging hinaus).
Jede Aufgabe bleibt für sich in 128 MB, und der CI-Job *Grenzen eines Webhosters* führt einen solchen Aufruf mit 128 MB aus: ein
Import von 2.000 Personen und 100 wartende Mails, Budget 20 s – der Aufruf dauerte 20,3 s und brauchte 36 MB. Der Systemstatus
sagt, welchen Weg der letzte Aufruf genommen hat („Jede Aufgabe läuft als eigener PHP-Befehl.“ oder „Ohne proc_open() … laufen
alle Aufgaben nacheinander im Aufruf selbst.“). `KASMIN_CRON_MODE=in_process` in `.env` wählt den zweiten Weg absichtlich. Im
Aufruf selbst hält eine Aufgabe, die scheitert, die anderen nicht auf (eine offene Transaktion von ihr wird zurückgerollt), und
sobald die **Hälfte von `memory_limit`** belegt ist, warten die Aufgaben nach der ersten auf den nächsten Aufruf, der mit ihnen
in frischem Speicher beginnt.

**Das falsche PHP für die Kommandozeile (seit 0.51).** Um einen Befehl zu starten, braucht Kasmin das PHP für die Kommandozeile.
In einer Webanfrage kennt PHP sein eigenes Kommandozeilenprogramm nicht und nimmt das erste `php`, das es auf dem Server findet –
bei manchen Hostern eine alte Version (PHP 7.4 neben dem PHP 8.3 der Domain) oder `php-cgi`. Bis 0.50 scheiterte damit jede
Aufgabe, und der Cronjob wirkte in Ordnung. Seit 0.51 fragt Kasmin dieses `php` einmal täglich (und immer, wenn sich sein Pfad
oder das PHP der Domain ändert) nach Art und Version: Es muss das PHP **für die Kommandozeile** (`cli`) mit **derselben Haupt- und
Nebenversion** wie der Aufruf selbst sein. Wenn nicht, oder wenn es nicht innerhalb von 15 Sekunden antwortet, laufen die Aufgaben
im Aufruf selbst (wie ohne `proc_open()`), und der Systemstatus zeigt eine gelbe Zeile **Cronjob: PHP für die Kommandozeile**,
zum Beispiel: „Das PHP für die Kommandozeile, das der Server findet (/usr/bin/php), ist PHP 7.4 (cgi-fcgi) und nicht PHP 8.3 für
die Kommandozeile wie der Aufruf selbst …“. Abhilfe: den Hoster nach dem Pfad des richtigen PHP fragen (oft `/usr/bin/php8.3` oder
`/usr/local/bin/php83`) und ihn in `.env` als `PHP_BINARY=/usr/bin/php8.3` eintragen; die nächste Prüfung (spätestens einen Tag
später, sofort, wenn sich der Pfad geändert hat) findet es, und die Befehle laufen wieder als eigene Prozesse. Ein `PHP_BINARY`,
das kein Programm ist (Tippfehler im Pfad), nennt die gelbe Zeile als PHP, das nicht antwortet. Ein PHP, das gar nicht
geantwortet hat (etwa bei hoher Last), fragt Kasmin schon nach einer Stunde wieder. Laufen die Aufgaben aus einem anderen Grund
im Aufruf selbst (kein `proc_open()`, `KASMIN_CRON_MODE=in_process`), verschwindet die Zeile.

### Webadresse oder Kommandozeile

| | Kommandozeile (crontab) | Webadresse (`/system/cron`) |
|---|---|---|
| braucht | SSH oder einen Cronjob, der Befehle ausführt | `KASMIN_HOOK_TOKEN` in `.env`; einen Cronjob, der Webadressen aufruft |
| üblich bei | eigenem oder virtuellem Server | Webhosting ohne SSH (die meisten Hoster) |
| Grenzen | die von PHP auf der Kommandozeile (oft ohne Zeitgrenze) | die Anfrage läuft mit den Grenzen des Webservers; jede fällige Aufgabe wird von ihr als eigener PHP-Befehl gestartet – oder, ohne die PHP-Funktion `proc_open()`, in der Anfrage selbst ausgeführt (seit 0.48) |

Kasmins Aufgaben teilen sich auf beiden Wegen das gemessene Budget eines Aufrufs, es geht also beides. Der Unterschied ist vor
allem, was Ihr Hoster anbietet.

**Kommandozeile** (`crontab -e` als der Benutzer, dem die Dateien von Kasmin gehören):

```
*/5 * * * * cd /path/to/kasmin && php artisan schedule:run >> /dev/null 2>&1
```

**Docker:** nicht nötig, der Container führt den Scheduler jede Minute selbst aus.

**Webadresse:** Setzen Sie `KASMIN_HOOK_TOKEN` in `.env` (mindestens 32 zufällige Zeichen, etwa aus einem Passwortmanager)
und legen Sie einen Cronjob an, der alle 5 Minuten diese Adresse aufruft:

```
https://your-kasmin-domain.example/system/cron?token=YOUR_TOKEN
```

Bei all-inkl.com zum Beispiel: KAS → *Tools* → *Cronjobs* → *Neuen Cronjob anlegen*: Protokoll `https`, die Adresse oben
(ohne `https://`), eine Beschreibung wie „Kasmin scheduler“, alle 5 Minuten (`*/5` für die Minute, `*` für Stunde, Tag, Monat
und Wochentag; manche Pakete lehnen „jede Minute“ ab). Die Antwort der Adresse ist ein kurzer JSON-Text mit `"ok":true` und
dem, was der Aufruf getan hat: `mode` (`processes` oder `in_process`), `budget` und `source` (Sekunden und woher sie kommen),
`ran`, `failed` und `deferred` (die Aufgaben; zurückgestellte beginnen den nächsten Aufruf) und `probe` (ob er nach der Antwort
misst). Kasmin macht einen Aufruf auch dann fertig, wenn der Cron-Dienst nicht mehr auf die Antwort
wartet.

### Alle 5 Minuten oder jede Minute

Alle 5 Minuten reichen für alles, was Kasmin von selbst tut. Jede Minute ist schneller, wo Sie auf etwas warten: Mails (ein
Anmeldecode kommt innerhalb einer Minute statt bis zu fünf), lange Importe bei geschlossener Seite (ein Block je Minute statt
je fünf Minuten) und Briefe-PDFs mit mehr als 40 Briefen oder Lagermappen mit mehr als 30 Kindern bei geschlossener Seite. Wenn Ihr Paket es erlaubt, wählen Sie jede Minute; nichts
läuft doppelt.

### Typische Fehler

| Anzeichen | Ursache | Abhilfe |
|---|---|---|
| Benachrichtigung „Cronjob nicht eingerichtet“, der Cron-Dienst zeigt **404 Not Found** | falscher oder fehlender Token, oder `KASMIN_HOOK_TOKEN` ist leer oder kürzer als 32 Zeichen (dann ist die Adresse abgeschaltet) | den Token genau aus `.env` in die Adresse übernehmen (`?token=…`, keine Leerzeichen); einen mit mindestens 32 Zeichen setzen |
| der Cron-Dienst zeigt **301/302**, und „ok“ erscheint nie | die Adresse beginnt mit `http://`, und der Server leitet auf `https://` um (viele Cron-Dienste folgen keiner Umleitung oder verlieren dabei den Token) | `https://…` direkt aufrufen |
| der Cron-Dienst zeigt **200**, aber die Antwort ist eine HTML-Seite (die Anmeldeseite) | die Adresse ist falsch (z. B. `/admin/system/cron` oder ein fehlendes `/system/`), oder eine Umleitung führt zur Anmeldung | genau `https://<domain>/system/cron?token=…` verwenden; die richtige Antwort ist JSON mit `"ok":true` |
| Zeitüberschreitungen oder **500/504** im Protokoll des Cron-Dienstes, Mails gehen verspätet hinaus | der Hoster oder der Cron-Dienst bricht Aufrufe nach wenigen Sekunden ab, oder der Server ist langsam | ein Aufruf hält sich an sein Budget und wird auch fertig, wenn der Aufrufer aufgibt; bricht der Hoster den PHP-Prozess selbst ab, bemerkt Kasmin das beim nächsten Aufruf und misst neu (das Budget wird kürzer); eine so abgebrochene Aufgabe macht nach höchstens 10 Minuten (Mails, Importe) bzw. einer Stunde weiter. *Systemstatus → Cronjob: Zeitbudget je Aufruf* zeigt, was gemessen wurde |
| Systemstatus: letzter Lauf vor Stunden oder Tagen | der Cronjob ist ausgeschaltet oder pausiert (manche Hoster pausieren ihn nach Fehlern oder bei einem Paketwechsel) | in der Oberfläche des Hosters wieder einschalten; die Adresse einmal im Browser prüfen |
| „Not installed.“ (503) oder die Antwort einer anderen Seite | die Adresse nennt eine andere Domain oder Subdomain als diese Installation (z. B. die alte Domain nach einem Umzug) | die Domain verwenden, unter der Kasmin läuft |
| das Lebenszeichen ist in Ordnung, aber Mails bleiben in der Warteschlange (vor 0.48) | die PHP-Funktion `proc_open()` ist abgeschaltet: der Scheduler konnte seine Aufgaben nicht starten | auf 0.48 oder neuer aktualisieren: Die Aufgaben laufen dann im Aufruf selbst; der Systemstatus sagt „Ohne proc_open() … im Aufruf selbst“ |

Zum Testen öffnen Sie die Adresse einmal im Browser: Die Antwort muss JSON mit `"ok":true` sein. Der Token ist ein Passwort:
nicht in Tickets, Bildschirmfotos oder Chats schreiben.

## JavaScript

Die Verwaltung (`/admin`) braucht **JavaScript** im Browser: Sie ist mit Filament und Livewire gebaut, ihre Knöpfe, Formulare
und Listen funktionieren darüber. Ohne JavaScript ist jede Seite der Verwaltung – und die Anmeldung, wenn sie von dort kommt –
von einem Hinweis „Bitte schalten Sie JavaScript ein“ bedeckt statt von Knöpfen, die nichts tun. Das **Portal** für
Erziehungsberechtigte und Teilnehmende und die **öffentlichen Formulare** funktionieren größtenteils ohne JavaScript; auf der
Anmeldeseite bekommen sie nur einen Hinweis.

**Ausnahmen – diese Teile von Portal und öffentlichen Formularen brauchen JavaScript** (entschieden in 0.48, Review 0.45 / 2B:
dokumentiert statt ein zweites Mal ohne JavaScript gebaut):

| Was | Warum | Ohne JavaScript |
|---|---|---|
| **Selbstregistrierung** und jedes öffentliche oder Portal-Formular mit **E-Mail-Feld** | eine kleine Rechnung im Browser gegen Spam (Proof of Work, [Registrierung](registration.md)) | das Formular lässt sich nicht absenden, solange der Schutz eingeschaltet ist (`KASMIN_PROOF_OF_WORK=false` schaltet ihn ab) |
| Felder der Art **Keine / Text** (z. B. Allergien: „Keine“ oder eine Beschreibung) | das Textfeld erscheint erst, wenn der Text gewählt ist | der eingegebene Text geht verloren |
| Felder der Art **Person** mit der Wahl **Andere Person** | das Feld für den Namen der anderen Person erscheint erst mit dieser Wahl | das Namensfeld bleibt verborgen; der Name lässt sich nicht angeben |

Alles andere – Anmelden mit Code, die Übersicht, Rechnungen, die anderen Formulare – geht ohne JavaScript.

## Was der Server bieten muss

*Administration → System → Systemstatus* führt jeden Punkt unten mit einem Haken oder einem Kreuz an (*Jeden Punkt anzeigen*). So können Sie Ihr Hosting damit vergleichen.

| Was | Wofür |
|---|---|
| PHP 8.3 oder neuer (8.3–8.6) | die unterstützten Versionen stehen im README |
| **MariaDB 10.11** oder **MySQL 8.4** oder neuer ([warum](#datenbank-versionen-seit-0462)) | die Daten. Die Installer lehnen einen älteren Server ab; eine bestehende Installation bekommt einen roten Fehler und eine Benachrichtigung im Systemstatus |
| eine Datenbank – **am besten eine eigene**; eine mit anderen Anwendungen geteilte Datenbank geht auch (seit 0.66) | der Präfix der Tabellen (`kasmin_`, von den Installern vorgeschlagen) hält die Tabellen von Kasmin auseinander; Sichern und Wiederherstellen betreffen nur sie – [Datenbank](database.md) |
| MariaDB oder MySQL mit der Speicher-Engine **InnoDB** | die Daten. InnoDB ist der Standard beider; Kasmin braucht seine Transaktionen, Zeilensperren und Fremdschlüssel. Die Installer lehnen einen Server ohne InnoDB ab, und der Systemstatus meldet Tabellen, die nicht InnoDB sind (siehe [System → InnoDB](system.md#innodb-die-speicher-engine-der-tabellen)) |
| **128 MB** Speicher für PHP (`memory_limit`), **256 MB empfohlen** | genug für alle Seiten und jeden schweren Vorgang (siehe [oben](#warum-128-mb-und-30-sekunden-reichen)). Seit 0.49 ohne Ausnahme – die Lagermappe entsteht in Blöcken. Die mitgelieferte `public/.user.ini` verlangt 256 MB als Reserve ([Einzelheiten](#256-mb-als-reserve-publicuserini)). |
| **30 Sekunden** je Anfrage (`max_execution_time`) | lange Aufgaben arbeiten in Blöcken zu 20 Sekunden; der Cronjob misst, wie lange ein Aufruf laufen darf ([oben](#wie-kasmin-das-budget-misst)) |
| ein Cronjob, jede Minute oder alle 5 Minuten (**Pflicht**) | Mail-Warteschlange, Erinnerungen, Automatisierungen, Datensicherungen, automatische Updates, lange Aufgaben in Blöcken ([oben](#der-cronjob-erforderlich)) |
| JavaScript im Browser der Administrator:innen | die Verwaltung ([oben](#javascript)) |
| beliebige Zeitzone von Server, PHP oder Datenbank | nichts: Kasmin arbeitet auf jeder Verbindung in UTC und speichert Zeiten in UTC (Paket 11); angezeigt werden sie in der Zeitzone der Einstellungen ([System → Zeitzone](system.md#zeitzone)) |

Erforderliche PHP-Erweiterungen:

| Erweiterung | Wofür |
|---|---|
| `pdo_mysql` | Datenbank (MySQL, MariaDB) |
| `intl` | Datumsangaben, Zahlen und Beträge in Deutsch und Englisch |
| `mbstring` | Texte mit Umlauten und anderen Zeichen |
| `openssl` | Verschlüsselung vertraulicher Daten, Mail über TLS, Datensicherungen |
| `zip` | Updates, Export als XLSX, Hochladen mehrerer Dateien |
| `gd` | QR-Code auf Rechnungen, Bilder |
| `bcmath` | genaue Geldbeträge |
| `fileinfo` | prüft, was eine hochgeladene Datei wirklich ist |
| `xml`, `dom` | PDFs (Rechnungen, Listen, Lagermappe), Dateien von Banken |
| `xmlreader` | Import aus Excel-Dateien |
| `iconv` | Mails und Dateien in anderen Zeichensätzen |
| `zlib` | komprimierte Datensicherungen |
| `tokenizer`, `ctype`, `json` | braucht das Framework |

Empfohlen (Kasmin funktioniert ohne sie, mit den genannten Einschränkungen):

| Punkt | Ohne ihn |
|---|---|
| Erweiterung `curl` | die Suche nach neuen Versionen, die Sicherung außerhalb des Servers und Webhooks funktionieren möglicherweise nicht |
| Erweiterung `sodium` | der Schlüssel der Installation lässt sich nur anzeigen, nicht als verschlüsselte Datei herunterladen ([Schlüssel sichern](system.md#schlüssel-sichern)); seit PHP 7.2 Teil von PHP, fast jedes Hosting hat sie |
| Funktion `proc_open()` | der Cronjob startet jede Aufgabe als eigenen PHP-Befehl, mit frischem Speicher für jede – mit der Kommandozeile wie mit der Webadresse; ohne sie (seit 0.48) laufen alle Aufgaben nacheinander im Aufruf selbst, im gemeinsamen Budget ([Einzelheiten](#mit-oder-ohne-proc_open)) |
| Funktion `set_time_limit()` | ein langes Upgrade oder ein großer Import kann an die Zeitgrenze des Servers stoßen |
| Funktion `dns_get_record()` | die DNS-Einträge für Mail (SPF, DKIM, DMARC) können nicht geprüft werden |

Ordner, in die Kasmin schreiben können muss: `storage/` (hochgeladene Dateien, Datensicherungen, Protokolle, Sitzungen) und `bootstrap/cache/`.

Wenn Ihr Hoster fragt, was installiert ist: *Administration → System → Systemstatus → PHP-Konfiguration (phpinfo)* zeigt die Versionen, Erweiterungen und Grenzen des
Servers. Nur Administratorinnen und Administratoren sehen sie, jede Ansicht wird protokolliert, und die Schlüssel und Passwörter der Installation werden weggelassen.

# Hosting ohne Kommandozeile

Viele Webhosting-Pakete bieten keinen SSH-Zugang und führen Cronjobs nur als HTTP-Aufrufe aus. Kasmin bietet deshalb
geschützte HTTP-Hooks. Sie sind **abgeschaltet**, solange `KASMIN_HOOK_TOKEN` nicht in `.env` gesetzt ist (mindestens 32 zufällige
Zeichen). Das Token wird als `Authorization: Bearer <token>` gesendet; Dienste, die keine Header senden können, dürfen
`?token=<token>` verwenden (nur Cron).

| Hook | Zweck |
|---|---|
| `POST /system/hooks/upgrade` | Führt das Upgrade aus (`kasmin:upgrade`, mit Datensicherung) – rufen Sie ihn auf, nachdem Sie eine neue Version hochgeladen haben |
| `GET or POST /system/cron` | Führt den Scheduler einmal aus (Mail-Warteschlange, Automatisierungen, Erinnerungen, lange Aufgaben in Blöcken) – rufen Sie ihn alle 5 Minuten oder jede Minute über die Cronjob-Funktion des Hostings auf ([Der Cronjob](#der-cronjob-erforderlich)) |
| `POST /system/hooks/update` | Die Installation aktualisiert sich selbst, wie *Aktualisieren* auf der Systemseite: lädt die Version herunter und prüft sie, sichert, ersetzt die Dateien. `version=1.2.3` nennt die Version, ohne Angabe die neueste; dafür fragt er GitHub immer nach der Liste (gezählt; seit 0.47.2 bei jedem Aufruf, vorher höchstens einmal pro Minute – eine vor einer Minute veröffentlichte Version wird gefunden), nicht solange das Limit von GitHub erreicht ist: dann gilt die Liste der letzten Prüfung, und die Antwort sagt das in `github` – seit 0.48 auch jede andere gescheiterte Prüfung (HTTP-Fehler, keine Antwort, eine Antwort, die keine Liste ist; [Details](upgrading.md#nach-neuen-versionen-fragen-seit-0471)). Die Antwort (JSON) enthält `finish`: Rufen Sie diese Adresse als Nächstes auf, sie aktualisiert die Datenbank mit den neuen Dateien. `updated: false` heißt, es gab nichts Neueres. Nicht in Docker. |
| `POST /system/hooks/demo` | Nur Demo-Instanzen (`APP_ENV=demo`): installiert Kasmin mit erfundenen Demodaten, wenn die Datenbank leer ist |

Verwenden Sie nur HTTPS. Ein falsches oder fehlendes Token ergibt die Antwort „404 Not Found“. So lassen sich die Hooks nicht entdecken.


### Datenbank-Versionen (seit 0.46.2)

Kasmin unterstützt **MariaDB ab 10.11** und **MySQL ab 8.4**. Das sind die ältesten Versionen, die von ihren Herstellern
noch Sicherheitsupdates bekommen (MariaDB 10.6 und MySQL 8.0 nicht mehr), und die ältesten, die die CI testet: jede Änderung
läuft gegen MariaDB 11 und MySQL 8.4, der wöchentliche Lauf auch gegen MariaDB 10.11.

Ältere Server bekommen nicht nur keine Sicherheitsupdates mehr, sie speichern Daten auch anders. Der Fall, der zum Minimum
geführt hat: Vor **MariaDB 10.10** ist die Server-Option `explicit_defaults_for_timestamp` standardmäßig aus. Dann bekommt
die erste Zeitspalte einer neuen Tabelle (Typ `TIMESTAMP`) stillschweigend die Regel *„bei jeder Änderung der Zeile auf
jetzt setzen“*. In Kasmin waren acht Spalten betroffen – etwa der Anmeldezeitpunkt einer Teilnahme, der die Reihenfolge der
Warteliste bestimmt: Sobald sich an einer Teilnahme etwas änderte (ein Status, eine Notiz), rutschte das Kind ans Ende der
Liste. Ein Login-Link bekam mit jedem falschen Code eine neue Ablaufzeit.

Was Kasmin dagegen tut:

- **Jede Verbindung** zu MariaDB oder MySQL setzt für sich `explicit_defaults_for_timestamp = 1`, damit Tabellen auf jedem
  Server gleich angelegt werden – auch wo ein Hosting die Option ausgeschaltet hat.
- **Das Update auf 0.46.2 repariert** die acht Spalten, wo sie mit dem alten Verhalten angelegt wurden (es liest zuerst die
  Definition jeder Spalte und ändert nur die, die es brauchen; auf einem gesunden Server ändert es nichts).
- **Eine neue Installation** auf einem älteren Server wird mit einer klaren Meldung abgelehnt: vom Setup-Skript
  `kasmin-setup.php`, von `/install` und von `php artisan kasmin:install`; `php artisan kasmin:requirements` scheitert.
- **Eine bestehende Installation** auf einem älteren Server läuft weiter. Der Systemstatus zeigt einen roten **Fehler**
  *Version des Datenbankservers* mit der Meldung unten (seit 0.47.2; vorher eine gelbe Warnung – aber ein solcher Server
  bekommt keine Sicherheitsupdates, und Kasmin dort auch nicht mehr, siehe unten), und die Administrator:innen bekommen eine
  **Systembenachrichtigung** mit demselben Text: an der Glocke und einmal per Mail. Sie erledigt sich von selbst bei der
  nächsten stündlichen Prüfung, nachdem die Datenbank auf einen neueren Server umgezogen ist. Bitten Sie Ihr Hosting, die Datenbank auf
  einen neueren Server zu verschieben (die meisten bieten MariaDB 10.11 oder 11.x); eine Sicherung von Kasmin lässt sich
  dort wiederherstellen ([Aktualisieren → Sicherung wiederherstellen](upgrading.md)).
  **Updates halten dort an:** Das Selbst-Update prüft den Datenbankserver, den eine neuere Version braucht (ihre
  `requirements.json`), und startet nicht – die Liste der Prüfungen zeigt z. B. *MariaDB 10.6.28 >= 10.11* als nicht
  erfüllt –, bis die Datenbank auf einem neueren Server liegt. Ohne `requirements.json` gilt, was die installierte Version
  braucht (eine neuere braucht nie weniger). Das Update auf 0.46.2 selbst läuft noch (die Version davor kennt die Prüfung
  nicht).

**Die Meldung für das Hosting (seit 0.47.1).** Lösen kann das nur das Hosting, deshalb sagt Kasmin es so, dass Sie es
unverändert weiterleiten können – die Update-Seite zeigt es in einem roten Kasten statt des Knopfs *Jetzt auf … aktualisieren*
(gut für einen Screenshot), der Systemstatus und die Systembenachrichtigung (seit 0.47.2) zeigen denselben Text, und ein abgelehntes automatisches Update mailt ihn an die
Administrator:innen:

```text
Das Update ist nicht möglich: Der Datenbankserver ist zu alt

Der Datenbankserver ist für neue Versionen von Kasmin zu alt. Datenbankserver: MariaDB 10.6.28. Nötig: mindestens
MariaDB 10.11 oder MySQL 8.4. Warum: MariaDB 10.6 erhält von seinen Herstellern keine Sicherheitsupdates mehr – gefundene
Sicherheitslücken bleiben offen, und neuere Versionen von Kasmin werden damit nicht getestet. Außerdem hat MariaDB vor
10.10 einen bekannten Fehler mit Zeitstempeln: Es setzt manche Zeitspalten bei jeder Änderung einer Zeile von selbst auf
die aktuelle Zeit, was Wartelisten durcheinanderbringt und Login-Links ungültig macht. Was zu tun ist: Das lässt sich
weder in Kasmin noch von seinen Administrator:innen lösen. Das Hosting (der Betreiber des Webspace) muss den
Datenbankserver aktualisieren oder eine neuere Datenbank anbieten – MariaDB 10.11 oder neuer bzw. MySQL 8.4 oder neuer;
die Daten kommen dann mit einer Sicherung von Kasmin hinüber. Bitte leiten Sie diese Meldung oder einen Screenshot davon
an Ihr Hosting weiter. Bis dahin installiert das Selbst-Update keine neuere Version von Kasmin, auch keinen
Sicherheits-Patch; diese Installation läuft so weiter, wie sie ist.
```

Der Satz zu den Zeitstempeln erscheint nur bei MariaDB vor 10.10 (MySQL 8.0 hat diesen Fehler nicht); das Minimum ist das
der Version, die installiert werden soll. In englischen Installationen ist der Text englisch.

Beispiel: Ein Hosting mit MariaDB 10.6.28 → das Setup-Skript bricht ab mit *Der Datenbankserver ist MariaDB 10.6.28. Kasmin
braucht MariaDB 10.11 oder MySQL 8.4 oder neuer …*; mit MariaDB 10.11.9 oder MySQL 8.4.3 geht die Installation weiter.

| Server | Unterstützt | Hinweis |
|---|---|---|
| MariaDB 10.6, 10.10 und älter | nein | keine Sicherheitsupdates (10.6: seit 2026); Zeitspalten wie oben beschrieben |
| MariaDB 10.11, 11.4, 11.8 und neuer | ja | 10.11 ist die älteste noch gepflegte Langzeitversion |
| MySQL 8.0 und älter | nein | keine Sicherheitsupdates seit April 2026 |
| MySQL 8.4 und neuer | ja | 8.4 ist die aktuelle Langzeitversion |

## Der Ordner der Domain (public/)

Kasmin besteht aus dem Ordner `public/` – dem einzigen, aus dem der Webserver ausliefern darf – und allem daneben: der
Konfiguration `.env` (der Schlüssel der Installation und das Passwort der Datenbank), `storage/` (Protokolle,
Sicherungen, hochgeladene Belege, Importe), `vendor/` und dem Code. Seit Paket 02f **zeigt die Domain auf den Ordner von
Kasmin**, und seine `.htaccess` gibt jede Anfrage **intern** an `public/` weiter – nie mit einer Weiterleitung, in keiner
Adresse steht also `/public`:

```
kasmin/                     ← HIERHER zeigt die Domain (hier wurde das Setup-Skript hochgeladen)
├── .htaccess               gibt /install, /admin … intern an public/ weiter, verweigert alles andere
├── .env                    nie öffentlich: Schlüssel der Installation, Datenbankpasswort
├── storage/                nie öffentlich: Protokolle, Sicherungen, Uploads
├── vendor/, app/, config/ …
└── public/                 was der Webserver ausliefert
    └── index.php

https://kasmin.example.org/install   →   kasmin/public/index.php   (die Adresse bleibt /install)
https://kasmin.example.org/.env      →   403 Forbidden
https://kasmin.example.org/storage/… →   an public/storage/… weitergegeben – nicht der Ordner kasmin/storage/
```

**Für Fachleute: die Domain auf `public/`.** Die Domain stattdessen auf `kasmin/public/` zu richten, funktioniert genauso und
ist der Weg für Webserver, die `.htaccess`-Dateien nicht beachten (nginx): Dann erreicht der Webserver gar nichts anderes. Die
Adressen sind dieselben, `APP_URL` bleibt ohne `/public`. Installieren Sie wie üblich (das Skript in den leeren Ordner
`kasmin/`) und stellen Sie danach den Ordner der Domain auf `kasmin/public/`.

Seit 0.46.2 schützt Kasmin den Ordner für Apache (den Webserver der meisten Webhostings):

- `kasmin/.htaccess` reicht jede Anfrage an `public/` weiter und verweigert versteckte Dateien wie `.env` – nichts außerhalb
  von `public/` wird ausgeliefert. Dateien, die in
  `kasmin/.well-known/` liegen (dort legt das Hosting die Prüfdatei für die Verlängerung des HTTPS-Zertifikats ab), werden
  so ausgeliefert, wie sie sind. Ohne das Apache-Modul `mod_rewrite` (das Kasmin ohnehin braucht) verweigert die Datei
  alles (Apache 2.4 und seit 0.46.3 auch das alte Apache 2.2) – auch wenn die Domain auf `public/` zeigt und das Hosting
  die `.htaccess`-Dateien der Ordner darüber liest.
  Lag im Ordner vorher eine `.htaccess` des Hostings (z. B. `AddHandler php83-cgi .php` für die PHP-Version), behält das
  Setup-Skript ihre Zeilen **unter** den Regeln von Kasmin und lässt die Zeile `kasmin-managed` weg (seit 02f), damit kein Update
  die Datei ersetzt. Seit 0.52.1 werden ihre `Rewrite…`-Zeilen zu Kommentaren (`# switched off by kasmin-setup.php: …`): Eine
  von einem CMS übrig gebliebene Regel, die vorhandene Dateien unverändert ausliefert, würde sonst `.env` ausliefern, und
  `RewriteEngine Off` oder `RewriteBase` würden die Regeln von Kasmin abschalten. Andere Zeilen (PHP-Version, Header) wirken wie
  bisher. Eine Weiterleitung auf `https://` aus der alten Datei gilt nicht mehr – stellen Sie sie im Kundenmenü Ihres Hostings
  ein (meist *HTTPS erzwingen*).

  ```text
  vorher (0.52.0)                     seit 0.52.1
  ---------------------------------   ------------------------------------------------
  alte Zeilen (RewriteRule ^ - [L])   Regeln von Kasmin: .env → 403, alles → public/
  Regeln von Kasmin                   alte Zeilen, Rewrite… als Kommentar
  GET /.env → 200 (ausgeliefert)      GET /.env → 403
  ```

- `.htaccess`-Dateien mit *alles verweigern* in `app/`, `bootstrap/`, `config/`, `database/`, `docker/`, `docs/`,
  `installer/`, `lang/`, `resources/`, `routes/`, `storage/` und `vendor/` – mit `Require all denied` (Apache 2.4),
  `Deny from all` (Apache 2.2) und seit 0.46.3 einer Rewrite-Regel, die alles verweigert (für OpenLiteSpeed, siehe unten).
  Sobald eine neue Version ankommt, schreibt Kasmin fehlende selbst (auch in `vendor/`, das Composer anlegt) und ersetzt
  seine eigenen älteren – die mit der Zeile `kasmin-managed` und die von 0.46.2. Eine Datei ohne diese Zeile ändert es nie:
  Braucht Ihr Hosting in `kasmin/.htaccess` eigene Zeilen (z. B. die PHP-Version), entfernen Sie die Zeile, und weder das
  Update noch Kasmin rühren die Datei an. Kann ein Ordner nicht beschrieben werden, überspringt Kasmin ihn ohne Fehler; die
  Prüfung im Systemstatus unten zeigt trotzdem, was ausgeliefert wird.
- **LiteSpeed und OpenLiteSpeed** (viele Webhostings, CyberPanel): LiteSpeed liest `.htaccess`-Dateien wie Apache.
  **OpenLiteSpeed** liest aus `.htaccess`-Dateien nur die Rewrite-Regeln, und nur, wenn für die Website *Auto Load from
  .htaccess* eingeschaltet ist (CyberPanel schaltet es ein). Dann wirkt `kasmin/.htaccess` wie beschrieben, und die Dateien
  in den anderen Ordnern verweigern mit ihrer Rewrite-Regel alles. Mit OpenLiteSpeed 1.9 getestet: Bei ausgeschalteter
  Option wurden `.env` und `storage/` ausgeliefert – dann muss die Domain auf `public/` zeigen.
- **nginx beachtet keine `.htaccess`-Dateien** (ebenso Apache mit `AllowOverride None`). Dort muss die Domain auf `public/`
  zeigen; die Konfiguration für nginx und was das Setup-Skript auf so einem Server sagt, stehen in
  [Typische Probleme bei der Installation](installation-problems.md#server-die-htaccess-nicht-beachten-nginx).

**Der Systemstatus prüft es** (*Dateien außerhalb von public/*): etwa einmal pro Stunde fragt Kasmin seine eigene Adresse
nach `/.env`, `/composer.json`, `/vendor/composer/installed.json` und einer Testdatei, die es kurz in `storage/` legt. Kommt
eine davon zurück – auch nach einer Weiterleitung des Servers selbst, z. B. von `http://` auf `https://` oder auf `www.`
(seit 0.46.3; einer Weiterleitung auf einen anderen Host folgt Kasmin nicht) –, zeigt der Status einen **Fehler**, und die Administrator:innen bekommen eine Benachrichtigung: *Der
Webserver liefert Dateien aus, die nie öffentlich sein dürfen: /.env, /storage/… Er beachtet die .htaccess-Dateien von Kasmin
nicht (zum Beispiel nginx …)* – seit 02f mit dem, was zu tun ist, und einem Link auf
[Typische Probleme bei der Installation](installation-problems.md#server-die-htaccess-nicht-beachten-nginx). Richten Sie die
Domain dann sofort auf `public/` (oder übernehmen Sie die Regeln für nginx) und legen Sie, weil Schlüssel und Datenbankpasswort gelesen worden sein können, bei Ihrem Hosting ein neues
Datenbankpasswort an (und tragen Sie es in `.env` ein). Im offiziellen Docker-Image (es liefert nur `public/` aus) und für
eine Adresse auf dem Server selbst (`localhost`) entfällt die Prüfung; ist die Adresse vom Server aus nicht erreichbar,
wird nichts angezeigt.

## Reverse-Proxys und Cloudflare

<a id="reverse-proxy"></a>

Ein **Reverse-Proxy** nimmt die Anfragen der Browser entgegen und reicht sie an Kasmin weiter: ein eigener Webserver davor (nginx,
Apache, Caddy, Traefik, HAProxy), der Frontserver eines Hosters oder **Cloudflare** (seit 02g auch vor kasmin.org und den
Demos). Kasmin sieht dann jede Verbindung vom Proxy kommen, nicht von den Besucher:innen. Ohne Einstellung hat das Folgen
(vollständige Konfigurationen jeder Art, Schritt für Schritt: [Proxy-Konfigurationen](proxies.md)):

- **Grenzen je Adresse** gelten für alle gemeinsam: Anmeldecodes senden (5 je Minute), Codes eingeben und Anmeldelinks öffnen
  (je 10 je Minute), öffentliche Formulare und Anmeldungen (5 je Minute), der Installer, der zweite Faktor, die REST-API ohne
  Token. Hinter Cloudflare teilt sich eine ganze Region einen oder wenige Server von Cloudflare – wer zehnmal einen falschen
  Code tippt, sperrt die anderen.
- Das **Audit-Log**, die Mail zu jeder Anmeldung einer Administratorin oder eines Administrators und die Sitzungen zeigen die
  Adresse des Proxys.
- Hinter einem Proxy, der HTTPS bereitstellt, sieht Kasmin `http`: Adressen in Seiten können mit `http://` beginnen.

Der Proxy teilt Kasmin die echten Werte in **Kopfzeilen** (Headern) mit. Kasmin darf ihnen nur glauben, wenn die Anfrage
wirklich vom Proxy kommt – sonst könnte jede:r dieselben Kopfzeilen senden und eine beliebige Adresse behaupten:

```
 Browser 203.0.113.7 ──► Cloudflare 173.245.48.10 ──► Kasmin
                          sendet CF-Connecting-IP: 203.0.113.7
                                 X-Forwarded-Proto: https

 Kasmin sieht eine Verbindung von 173.245.48.10
   ├─ Einstellung „Cloudflare“ und 173.245.48.10 in der Liste von Cloudflare → Besucher:in 203.0.113.7, https
   └─ sonst                                                                 → Besucher:in 173.245.48.10, http

 Angreifer 198.51.100.9 ─────────────────────────────► Kasmin   (direkt, mit CF-Connecting-IP: 10.0.0.1)
   198.51.100.9 ist keine Adresse von Cloudflare                  → die Kopfzeile wird ignoriert: 198.51.100.9
```

### Die Einstellung

*Administration → Globale Einstellungen → Proxy* (Administrator:innen; eine Warnung verlinkt direkt dorthin):

1. **Betrieb hinter einem Proxy?** – aus: Kasmin vertraut keiner Kopfzeile (nur `KASMIN_TRUSTED_PROXIES`, [unten](#kasmin_trusted_proxies-und-die-einstellung)).
2. **Art des Proxys** (durchsuchbar): Cloudflare, nginx, Apache (mod_proxy), Caddy, Traefik, HAProxy, Sonstiger Reverse-Proxy.
   Unter der Auswahl sagt ein kurzer Text, welchen Kopfzeilen Kasmin dann vertraut, was der Proxy senden muss, und verlinkt
   hierher.
3. **Adressen des Proxys** – für jede Art außer Cloudflare: die IP-Adressen oder Bereiche (CIDR), von denen der Proxy verbindet,
   durch Beistriche getrennt, z. B. `127.0.0.1` (der Proxy läuft auf demselben Server), `10.0.0.5, 10.0.0.6` oder
   `172.16.0.0/12` (ein Docker-Netz). Höchstens 50 Einträge; ein Bereich weiter als `/8` (IPv4) oder `/16` (IPv6) wird
   abgelehnt – er würde den Kopfzeilen fast aller vertrauen. Für Cloudflare verwendet Kasmin die Liste von Cloudflare
   ([unten](#die-adressliste-von-cloudflare)).

Jede Änderung kommt ins **Audit-Log** (Kategorie System, Aktion `settings.proxy_changed`) mit dem alten und dem neuen Wert. Die
Einstellung gibt es **nicht über die REST-API und MCP** (Antwort 422 „nur in der Verwaltung änderbar“, wie die öffentliche
Adresse): Ein falscher Wert ließe jede:n eine beliebige Adresse behaupten.

### Welche Kopfzeilen jede Art sendet

Kasmin vertraut genau den Kopfzeilen, die der Proxy **von selbst** sendet (oder mit der angegebenen Zeile), und nur von seinen
Adressen:

| Art | Kasmin vertraut | Was der Proxy tun muss |
|---|---|---|
| Cloudflare | `CF-Connecting-IP` (Adresse), `X-Forwarded-Proto` | nichts – Cloudflare setzt beide und überschreibt, was der Browser gesendet hat. SSL/TLS-Modus „Vollständig (streng)“ |
| nginx | `X-Forwarded-For` (ohne sie `X-Real-IP`), `X-Forwarded-Proto` | nginx sendet **keine** von selbst: die `proxy_set_header`-Zeilen unten |
| Apache (mod_proxy) | `X-Forwarded-For`, `X-Forwarded-Host`, `X-Forwarded-Proto` | mod_proxy sendet `X-Forwarded-For`, `-Host` und `-Server` (Kasmin braucht `-Server` nicht), aber **nicht** das Schema: `RequestHeader set X-Forwarded-Proto "https"` |
| Caddy | `X-Forwarded-For`, `X-Forwarded-Proto`, `X-Forwarded-Host` | nichts – `reverse_proxy` sendet sie |
| Traefik | `X-Forwarded-For`, `X-Forwarded-Proto`, `X-Forwarded-Host` | nichts – Traefik sendet sie |
| HAProxy | `X-Forwarded-For`, `X-Forwarded-Proto` | `option forwardfor`; für das Schema `http-request set-header X-Forwarded-Proto https if { ssl_fc }`. Das **PROXY-Protokoll** (`send-proxy`) wird **nicht unterstützt** |
| Sonstiger Reverse-Proxy | `X-Forwarded-For`, `X-Forwarded-Proto`, `X-Forwarded-Host`, `X-Forwarded-Port` | diese Kopfzeilen selbst setzen und ersetzen, was der Browser gesendet hat |

Die Standard-Kopfzeile `Forwarded` (RFC 7239) wird nicht gelesen. Beispiele (Kasmin hört auf `127.0.0.1:8080`, der Proxy stellt
HTTPS bereit):

```
# nginx – im server-Block der Website
location / {
    proxy_pass http://127.0.0.1:8080;
    proxy_set_header Host              $host;
    proxy_set_header X-Real-IP         $remote_addr;
    proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
}
```

```
# Apache (mod_proxy, mod_proxy_http, mod_headers) – im <VirtualHost *:443>
ProxyPreserveHost On
ProxyPass        / http://127.0.0.1:8080/
ProxyPassReverse / http://127.0.0.1:8080/
RequestHeader set X-Forwarded-Proto "https"
```

```
# Caddy (Caddyfile)
camp.example.org {
    reverse_proxy 127.0.0.1:8080
}
```

```
# HAProxy
frontend web
    bind :443 ssl crt /etc/haproxy/camp.pem
    default_backend kasmin
backend kasmin
    option forwardfor
    http-request set-header X-Forwarded-Proto https if { ssl_fc }
    server kasmin 127.0.0.1:8080
```

Traefik braucht für Kasmin nichts; die Einstellung bekommt die Adresse des Traefik-Containers oder seines Docker-Netzes.

### Wie Kasmin die Kopfzeilen liest

- **Nur von den Adressen des Proxys.** Von jeder anderen Adresse wird jede weitergeleitete Kopfzeile ignoriert – auch eine,
  die richtig aussieht. Eine Anfrage direkt an den Server (am Proxy vorbei) zählt mit ihrer eigenen Adresse.
- **`X-Forwarded-For`** wird von rechts gelesen: Adressen des Proxys werden übersprungen, die erste andere ist die
  Besucherin oder der Besucher. Was der Browser selbst davorgesetzt hat, wird nie verwendet:

  ```
  Browser sendet    X-Forwarded-For: 198.51.100.1          (erfunden)
  nginx (127.0.0.1) X-Forwarded-For: 198.51.100.1, 203.0.113.7
  Kasmin            von rechts: 203.0.113.7 ist nicht der Proxy → Besucher:in 203.0.113.7
  ```

- **nginx:** Ohne `X-Forwarded-For` zählt `X-Real-IP`. Mit beiden müssen sie dieselbe Person nennen (`X-Real-IP` = die letzte
  Adresse in `X-Forwarded-For`, wie mit den Zeilen unten); sonst kam einer davon vom Browser an einem Proxy vorbei, der nur den
  anderen setzt, und es zählt die Adresse der Verbindung.
- **Cloudflare:** `CF-Connecting-IP` ist die Besucherin oder der Besucher (sie ersetzt `X-Forwarded-For`, das Cloudflare mit
  dem weiterreicht, was der Browser gesendet hat). Ohne sie zählt die Adresse der Verbindung.
- **Schema, Host und Port mit mehreren Werten** (Apache *hängt an*, was der Browser gesendet hat): Der **letzte** Wert zählt –
  der, den der nächste Proxy angefügt hat. `X-Forwarded-Proto: http, https` von Apache bedeutet `https`.

### KASMIN_TRUSTED_PROXIES und die Einstellung

Die Umgebungsvariable `KASMIN_TRUSTED_PROXIES` (durch Beistriche getrennt, für den
[Container](docker.md#hinter-einem-reverse-proxy) oder einen eigenen Server) wirkt wie bisher und wird mit der Einstellung
**kombiniert**:

| Einstellung | `KASMIN_TRUSTED_PROXIES` | Vertraute Adressen | Vertraute Kopfzeilen |
|---|---|---|---|
| aus | leer | keine | keine |
| aus | `10.0.0.5` | 10.0.0.5 | jede `X-Forwarded-*` (For, Host, Port, Proto, Prefix, AWS ELB) – wie vor 02g |
| nginx, `127.0.0.1` | leer | 127.0.0.1 | die von nginx |
| nginx, `127.0.0.1` | `10.0.0.5` | 127.0.0.1 **und** 10.0.0.5 | die von nginx (auch von 10.0.0.5) |
| Cloudflare | leer | die Liste von Cloudflare | die von Cloudflare |
| Cloudflare | `172.18.0.2` | die Liste von Cloudflare **und** 172.18.0.2 | die von Cloudflare (auch von 172.18.0.2) |

Die Einstellung entscheidet also über die **Kopfzeilen**, die Variable fügt nur **Adressen** hinzu. Die Variable nimmt auch
weitere Bereiche (bis `0.0.0.0/0`, das allen vertraut – nie auf einem Server, der aus dem Internet erreichbar ist) und
`PRIVATE_SUBNETS` (jeder private Bereich); Einträge, die keine Adressen sind, werden ignoriert und im Systemstatus genannt
(Warnung).

**Cloudflare vor einem eigenen Proxy** (Cloudflare → nginx oder Traefik → Kasmin) – zwei Wege (eine vollständige nginx-Konfiguration
für beide: [Proxy-Konfigurationen → Cloudflare → eigenes nginx → Kasmin](proxies.md#cloudflare--eigenes-nginx--kasmin)):

- **Cloudflare** wählen und die Adresse des eigenen Proxys in `KASMIN_TRUSTED_PROXIES` eintragen: Er reicht
  `CF-Connecting-IP` unverändert weiter und hängt die Adresse, von der er die Anfrage bekam, an `X-Forwarded-For` an (Traefik
  und Caddy tun das; nginx mit `$proxy_add_x_forwarded_for` – oder, mit `real_ip` in nginx, mit `$realip_remote_addr`). Kasmin nimmt `CF-Connecting-IP` nur, wenn diese Adresse eine von
  Cloudflare ist; eine Anfrage, die Ihren Proxy an Cloudflare vorbei erreicht, zählt mit der Adresse Ihres Proxys. Besser
  noch: Nur Cloudflare darf Ihren Proxy erreichen (Firewall: nur die [Bereiche von Cloudflare](https://www.cloudflare.com/ips/)).
- Den eigenen Proxy die Besucher:innen ermitteln lassen (nginx: `set_real_ip_from` mit den Bereichen von Cloudflare und
  `real_ip_header CF-Connecting-IP`; er sendet die Adresse dann in `X-Real-IP` und `X-Forwarded-For`) und diesen Proxy in der
  Einstellung wählen.

### Die Adressliste von Cloudflare

Die Bereiche von Cloudflare sind **nicht Teil von Kasmin**; sie ändern sich ab und zu. Der Cronjob (Aufgabe
`kasmin:proxy:check`, stündlich) fragt `https://api.cloudflare.com/client/v4/ips` danach:

- **einmal am Tag** (wenn die gespeicherte Liste älter als 20 Stunden ist), und **sofort**, wenn eine Administratorin oder ein
  Administrator Cloudflare wählt und die Liste fehlt oder älter als einen Tag ist (die Seite sagt, ob es geklappt hat);
- die Antwort wird **geprüft**: nur IPv4- und IPv6-Bereiche mit Präfix, keiner weiter als `/8` oder `/16`, keiner, der einen
  internen Bereich überschneidet (`10.0.0.0/8`, `192.168.0.0/16`, `fc00::/7` und die anderen privaten, Loopback- und
  reservierten), mindestens ein IPv4-Bereich, höchstens 200, höchstens 64 KB und ohne Weiterleitung (seit 0.52.1) – alles
  andere verwirft die ganze Antwort;
- sie wird mit ihrer Uhrzeit in der Datenbank gespeichert (Systemstatus: *Cloudflare: 22 Adressbereiche vom 03.12.2026*);
- eine **fehlgeschlagene** Abfrage behält die letzte Liste; der nächste Versuch kommt eine Stunde später (Cloudflare gewählt)
  oder sechs Stunden später (nicht gewählt). Nach **3 Tagen** ohne neue Liste warnt der Systemstatus, und mit Cloudflare
  gewählt bekommen die Administrator:innen eine Benachrichtigung. Neuen Bereichen von Cloudflare wird bis dahin nicht
  vertraut;
- **ohne jede Liste** vertraut Kasmin keiner Kopfzeile von Cloudflare: Alle zählen mit der Adresse des Cloudflare-Servers. Der
  Systemstatus sagt das (Warnung).

Die Liste wird auch abgerufen, wenn Cloudflare nicht gewählt ist – sie wird für die Prüfung unten gebraucht. Das ist eine
Abfrage am Tag bei Cloudflare, das die Adresse des Servers sieht (wie GitHub bei der
[Prüfung auf neue Versionen](upgrading.md#nach-neuen-versionen-fragen-seit-0471)). Der Server muss `api.cloudflare.com` über
HTTPS erreichen.

### Passt die Einstellung? Die Prüfungen

Nicht bei jeder Anfrage. Einmal in der Nacht (ab 04:20) vergleicht der Cronjob die Adressen, die Kasmin am letzten Tag
festgehalten hat – das Audit-Log und, mit Sitzungen in der Datenbank, die Sitzungen –, mit der Liste von Cloudflare; und die
**Anmeldung einer Administratorin oder eines Administrators** prüft die Adresse ihrer eigenen Anfrage sofort.

| Lage | Warnung | Behoben, wenn |
|---|---|---|
| Anfragen kommen von Cloudflare, die Einstellung ist nicht „Cloudflare“ (auch nginx ohne die echte Adresse) | **Anfragen kommen über Cloudflare** – Grenzen gelten für viele gemeinsam, das Audit-Log zeigt Cloudflare | Cloudflare gewählt ist (sofort beim Speichern), oder einen Tag lang keine Adresse von Cloudflare festgehalten wurde |
| Einstellung „Cloudflare“; am letzten Tag kamen Anfragen von außen **direkt**, aber **keine über Cloudflare** (seit Paket 16) | **Anfragen kommen direkt statt über Cloudflare – liegt die Website nicht mehr hinter Cloudflare?** – den Kopfzeilen von Cloudflare wird unnötig vertraut, oder der Server ist an Cloudflare vorbei erreichbar | eine Anfrage oder die Anmeldung einer Administratorin oder eines Administrators über Cloudflare, ein Tag ohne direkte Anfragen, oder eine andere Art gewählt |
| Einstellung „Cloudflare“, Liste fehlt oder ist älter als 3 Tage | **Keine Adressliste von Cloudflare** / **Adressliste von Cloudflare veraltet** | eine neue Liste abgerufen ist, oder eine andere Art gewählt |

Eine Warnung ist eine **Systembenachrichtigung** (**einmal** an die Administrator:innen gemailt,
[Systembenachrichtigungen](system.md#systembenachrichtigungen)), ein **gelber Hinweis auf jeder Seite** der Verwaltung für
Administrator:innen (auf dem Dashboard nur, solange die Meldung dort nicht schon als Karte steht) und eine Zeile im
[Systemstatus](system.md#systemstatus) – vom Erkennen bis zur Behebung, mit dem Knopf *Proxy-Einstellungen öffnen*. Sie
erledigt sich von selbst.

**Über Cloudflare oder direkt (seit Paket 16).** Bis Paket 16 war ein Tag ohne Anfrage über Cloudflare eine Warnung (*Keine
Anfrage über Cloudflare*). Kasmin wird aber oft selten genutzt – die Installation eines Vereins sieht manchmal tagelang
niemanden –, daher ist „gar keine Anfrage“ kein Fehler mehr. Stattdessen hält Kasmin zwei Dinge fest, jeweils ohne Datenbank:
als Uhrzeit einer kleinen Datei neben den kompilierten Einstellungen, höchstens einmal je Stunde berührt:

- **über Cloudflare** (`kasmin-proxy.php.cloudflare`): eine Anfrage von einer Adresse von Cloudflare, deren `CF-Connecting-IP`
  übernommen wurde;
- **direkt gesehen** (`kasmin-proxy.php.direct`): eine Anfrage **nicht** über Cloudflare von einer Adresse, die **nicht lokal**
  ist – kein Loopback (`127.0.0.1`, `::1`), kein privates Netz (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `fc00::/7`),
  nicht Link-Local, nicht der gemeinsame Bereich der Provider (`100.64.0.0/10`), nicht die Adresse des Servers selbst. Hinter
  einem Proxy aus `KASMIN_TRUSTED_PROXIES` zählt die Adresse, die dieser Proxy gesehen hat (die letzte, die er an
  `X-Forwarded-For` angehängt hat). Und die Anfrage muss den **Host der Installation** nennen (der öffentlichen Adresse oder von
  `APP_URL`, z. B. `lager.example.org`; hinter einem Proxy aus `KASMIN_TRUSTED_PROXIES` auch dessen letzten `X-Forwarded-Host`):
  Roboter, die das Internet absuchen, rufen jede Adresse eines Servers auf und nennen diese Adresse (`198.51.100.7`) oder einen
  anderen Namen als Host – sie würden eine Installation, die niemand nutzt, jede Nacht warnen, obwohl nichts falsch ist. Auch
  Kasmins eigene Prüfung seiner Adresse (*Dateien außerhalb von public/*, User-Agent `kasmin-self-check`) zählt nie als direkt: Bei
  einem Webhoster geht sie womöglich über eine andere Adresse als die des Servers hinaus und kommt an Cloudflare vorbei zurück.
  Über Cloudflare zählt sie – sie zeigt, dass die Adresse noch dorthin führt.

**Der Cronjob zählt nie** – weder über Cloudflare noch direkt: Aufrufe von `/system/cron`, der Hooks (`/system/hooks/…`) und
des zweiten Schritts der Selbstaktualisierung bleiben außen vor, weil ein Cron-Dienst die Adresse des Servers oft absichtlich an
Cloudflare vorbei aufruft (für das [längere Budget](#hinter-cloudflare-100-sekunden)). Die Nacht entscheidet:

```
 Cloudflare gewählt, am letzten Tag (oder seit der Änderung der Einstellung, wenn die später war):

 über Cloudflare   direkt   Ergebnis
 ja                nein     in Ordnung – eine offene Warnung erledigt sich
 ja                ja       in Ordnung, dazu ein leiser Hinweis im Systemstatus: „An Cloudflare vorbei erreichbar“
                            (keine Meldung)
 nein              nein     keine Warnung – niemand hat Kasmin verwendet
 nein              ja       Warnung „Anfragen kommen direkt statt über Cloudflare –
                            liegt die Website nicht mehr hinter Cloudflare?“
```

Beispiel: Der DNS-Eintrag von `lager.example.org` wurde von *Proxied* (orange Wolke) auf *Nur DNS* (graue Wolke) umgestellt. Ab
dann verbinden sich die Browser direkt mit dem Server, von ihren eigenen Adressen (z. B. `198.51.100.23`); keine Anfrage kommt
über Cloudflare. In der nächsten Nacht warnt Kasmin. Stellen Sie den Eintrag entweder zurück auf *Proxied*, oder – wenn die
Website jetzt ohne Cloudflare laufen soll – schalten Sie die Proxy-Einstellung aus: Sonst glaubt Kasmin `CF-Connecting-IP`
jeder Anfrage, die von einer Adresse von Cloudflare kommt. Der Hinweis *An Cloudflare vorbei erreichbar* (beides) ist kein
Fehler: Wer die Adresse des Servers kennt, erreicht ihn ohne den Schutz und den Zwischenspeicher von Cloudflare. Wer das nicht
will, lässt in der Firewall des Servers nur die [Bereiche von Cloudflare](https://www.cloudflare.com/ips/) zu.

### Aufwand je Anfrage

Die Einstellungen werden bei jeder Anfrage gebraucht, vor allem anderen. Kasmin schreibt sie in eine kleine PHP-Datei,
`storage/framework/kasmin-proxy.php` (Art, Adressen, die Liste von Cloudflare), die PHP im OPcache hält. Sie wird neu
geschrieben, wenn die Einstellungen gespeichert werden, wenn eine neue Liste von Cloudflare kommt, und jede Stunde vom Cronjob
(z. B. nach einem wiederhergestellten Backup). Gemessen mit dem PHP des Docker-Images (20.000 Durchläufe, 22 Bereiche von
Cloudflare): die Datei lesen **0,03 ms**, dieselbe Abfrage der Einstellungen in SQLite **0,06 ms** – mit MariaDB auf einem
anderen Server meist 0,1–0,5 ms. Ohne die Datei (nicht beschreibbar, oder vor der Installation) fragt jede Anfrage stattdessen
einmal die Datenbank.

### Hinter Cloudflare: 100 Sekunden

Cloudflare beendet eine Anfrage, die nach **100 Sekunden** keine Antwort hat (Fehler 524). Seiten von Kasmin antworten in
30 Sekunden. Der **Cronjob über seine Webadresse** führt seine Aufgaben aus, bevor er antwortet, im Rahmen seines
[Budgets](#ein-aufruf-ein-zeitbudget-für-alle-aufgaben-seit-048) – bis zu 240 Sekunden, wo der Hoster nicht abbricht. Kasmin
passt sich selbst an: Ein Aufruf, der **über Cloudflare** kommt (von einer Adresse seiner Liste, oder mit Cloudflare gewählt
über Ihren eigenen Proxy), bekommt **höchstens 90 Sekunden** (100 minus 10 %, wie ein gemessener Abbruch eines Hosters); seine
Antwort sagt `"source":"proxy"`. Die [Messung des Budgets](#wie-kasmin-das-budget-misst) wartet nach der Antwort und ist nicht
betroffen; ein Aufruf, der direkt kommt (der Cron-Dienst ruft die Adresse des Servers auf, an Cloudflare vorbei, oder die
Kommandozeile), behält das volle Budget.

```
 Cron-Dienst ──► Cloudflare ──► /system/cron   Budget min(240 s gemessen, 90 s) = 90 s → antwortet rechtzeitig
 Cron-Dienst ─────────────────► /system/cron   Budget 240 s (direkt zum Server)
```

### Das Einrichtungsskript

[kasmin-setup.php](installation.md) beantwortet einen falschen Zugangscode nach einer Wartezeit, die je Adresse wächst. Es kann
die Einstellungen nicht lesen (sie stehen in der Datenbank, die es installiert), daher:

- eine Anfrage mit `CF-Connecting-IP` aus einem Bereich von Cloudflare zählt mit der Adresse der Besucherin oder des Besuchers.
  Das Skript fragt Cloudflare nur bei einer solchen Anfrage nach den Bereichen (höchstens 5 Sekunden), hält sie einen Tag in
  `kasmin-setup-cloudflare.php` neben sich (eine PHP-Datei, die über HTTP nichts zeigt) und löscht sie am Ende mit dem
  Zugangscode;
- die Kopfzeile von allen anderen wird ignoriert; ohne Liste (Cloudflare nicht erreichbar) zählt die Adresse der Verbindung;
- hinter einem eigenen Proxy zählt die Adresse des Proxys: Alle teilen sich die Wartezeit. Das macht das Skript für sie
  langsamer, nie leichter zu erraten – der Code hat 60 Bit, und höchstens drei falsche Codes warten gleichzeitig.

## Demo-Instanzen

Demo-Instanzen verwenden `APP_ENV=demo` und diese Einstellungen:

| Einstellung | Bedeutung |
|---|---|
| `KASMIN_DEMO_LOCALE` | `de` oder `en`: Sprache der Demodaten und der Standardinhalte |
| `KASMIN_DEMO_ADMIN_EMAIL` | Adresse der ersten Person mit Administrationsrechten |
| `KASMIN_DEMO_EMAIL_DOMAIN` | Domain der E-Mail-Adressen der erfundenen Personen – mit einem Sammelpostfach (Catch-all) für diese Domain lassen sich dort alle Anmeldelinks der Demo lesen |

Demo-Instanzen aktualisieren sich selbst: Die Release-Pipeline ruft `POST /system/hooks/update` auf und prüft das Ergebnis, und
ihre automatische Aktualisierung steht auf **einen Tag** nach einer Veröffentlichung, sodass sie auch ohne Pipeline nachziehen.
