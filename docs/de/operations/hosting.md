# Voraussetzungen, Cronjob und Hosting ohne Kommandozeile

> **Mindestanforderungen (seit 0.45)**
>
> | | Mindestens | Empfohlen |
> |---|---|---|
> | **PHP** | 8.3 – auch 8.4, 8.5 und 8.6 (8.6 wird getestet, ist aber noch als experimentell markiert) | die neueste davon, die der Hoster anbietet |
> | **Speicher** (`memory_limit`) | **128 MB** – für jede Funktion (seit 0.49 auch die Mappe der Veranstaltung) | **256 MB** als Reserve, verlangt von der mitgelieferten `public/.user.ini` ([Einzelheiten](#256-mb-als-reserve-publicuserini)) |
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
| Mappe der Veranstaltung: die Seite eines Kindes | 0,6 s | 32 MB |
| Mappe der Veranstaltung im Hintergrund: ein Block zu 30 Kindern mit Sicherheitsblatt (300 Kinder: 10 Blöcke, dann zusammengefügt) | 3 s je Block | 49 MB |
| Mappe der Veranstaltung im Hintergrund: eine Anfrage mit dem Zeitbudget (sechs Blöcke zu 30) | 17 s | 49 MB |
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
Funktion braucht sie** (seit 0.49; 0.48 brauchte sie für die Mappe der Veranstaltung, die jetzt in Blöcken zu 30 Kindern entsteht – siehe
[Listen → Mappe der Veranstaltung](../admin/lists.md#bis-30-kinder-sofort-mehr-im-hintergrund-seit-049)). Unter 128 MB warnt der Systemstatus; ab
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

**Warum die Datei bleibt (entschieden in 0.49):** Seit die Mappe der Veranstaltung in Blöcken entsteht, braucht keine Funktion sie mehr. Sie
bleibt, weil sie harmlos und weiter nützlich ist: Sie ist nur eine Obergrenze (PHP nimmt Speicher, wie es ihn braucht, nicht die
256 MB auf einmal), sie gibt den großen Exporten und Berichten Platz, die mehr verlangen, wo sie dürfen, und ein Update würde sie
ohnehin nicht entfernen (ein Update ersetzt die Dateien des Pakets; eine Datei, die nicht mehr darin ist, bliebe auf dem Server
liegen). Jedes **Update ersetzt** die Datei: Eine eigene Änderung geht verloren (sie enthält nur diesen einen Wert). Gibt Ihr
Server PHP mehr als 256 MB, senkt die Datei das auf 256 MB – das ist für Kasmin reichlich; wer mehr behalten will, stellt es im
Kundenmenü des Hosters ein und entfernt die Zeile.

**Bis 0.48** entstand die Mappe der Veranstaltung in einem Stück und brauchte diese 256 MB (ab etwa 200 Kindern auch mehr als 30 Sekunden);
ohne sie war ihr Knopf ausgegraut, und REST antwortete `503`. Seit 0.49 entsteht eine Mappe der Veranstaltung mit mehr als 30 Kindern im
Hintergrund in Blöcken zu 30, jeder Block etwa 3 Sekunden und 50 MB von 128 auf dem Testserver: 300 Kinder sind 10 Blöcke,
alle innerhalb von 128 MB und 30 Sekunden je Anfrage.

## Lange Aufgaben arbeiten in Blöcken

Keine Anfrage von Kasmin soll an die Zeitgrenze des Hosters stoßen. Eine Aufgabe, die länger dauern kann, arbeitet in
**Blöcken** etwa zwei Drittel von `max_execution_time` lang – **20 Sekunden** bei den üblichen 30, nie mehr als 20 – und macht
mit der nächsten Anfrage oder dem nächsten Lauf des Cronjobs weiter. In einem Aufruf des Cronjobs teilen sich alle Aufgaben
stattdessen das **Budget des Aufrufs** (seit 0.48, beim Hoster gemessen; [unten](cron.md#ein-aufruf-ein-zeitbudget-für-alle-aufgaben-seit-048)):

| Aufgabe | Block | Weiter mit |
|---|---|---|
| Import von Personen | 25 Zeilen je Transaktion; etwa 400 Zeilen je Anfrage | der Importseite (sie fragt selbst nach dem nächsten Block und zeigt „1250 von 2000 Zeilen importiert“), `POST /imports/{nummer}/continue`, dem Cronjob |
| Nummern eines automatischen Feldes | 100 Personen je Transaktion | dem nächsten Klick oder API-Aufruf, dem Cronjob |
| Mail-Warteschlange | bis zu 100 Mails je Lauf, hört auf, wenn das Budget des Aufrufs aufgebraucht ist | dem nächsten Lauf des Cronjobs |
| Bankimport | hört nach einer Zeile auf, wenn die Zeit um ist | derselben Datei, noch einmal hochgeladen (siehe [Bankabgleich](../admin/bank-reconciliation.md)) |
| Journal als PDF | ein Teil hat höchstens etwa 12.000 gedruckte Zeilen (etwa 3.000 Buchungen) | dem nächsten Teil, auf der Berichtsseite gewählt (*Teil*) oder mit `?part=` |
| Briefe-PDF und Etiketten von Briefen (seit 0.46) | 40 Briefe (Etiketten: ganze Bögen mit höchstens 200); ein weiterer Block nur, wenn er in die restliche Zeit und den Speicher passt; am Ende zu einer Datei zusammengefügt | der Seite *Zu drucken* (sie fragt selbst alle 5 Sekunden nach), `POST /letters/jobs/{nummer}/continue`, dem Cronjob |
| Mappe der Veranstaltung mit mehr als 30 Kindern (seit 0.49) | 30 Kinder (Seiten); ein weiterer Block nur, wenn er in die restliche Zeit und den Speicher passt; am Ende zu einer Datei zusammengefügt | der Seite *Listen* (sie fragt selbst alle 5 Sekunden nach), `POST /camp-folder/jobs/{nummer}/continue`, dem Cronjob |

**Beispiel – Import von 2.000 Personen:** etwa 47 ms je Zeile → 5 Anfragen zu 20 s. Mit offener Importseite: nach etwa zwei
Minuten fertig. Seite geschlossen: Der Cronjob importiert, solange das Budget eines Aufrufs reicht (25 s, bis es gemessen ist) –
mit einem Cronjob alle **5 Minuten** dauert der Rest etwa 20 Minuten, jede **Minute** etwa 4 Minuten; ein Hoster, der einen
Aufruf länger laufen lässt (das gemessene Budget), braucht weniger Aufrufe. Die noch offenen Zeilen warten verschlüsselt im
Import und werden mit dem letzten Block gelöscht; ein laufender Import lässt sich jederzeit zurückrollen (*Import → Importe*).

**Beispiel – Briefe-PDF:** Ein Druck von mehr als 40 Briefen entsteht im Hintergrund in Blöcken zu 40 und wird zu einer Datei
zusammengefügt (siehe [Briefe](../admin/letters.md#2a-mehr-als-40-briefe-im-hintergrund-seit-046)). 120 Briefe mit ihren Rechnungen =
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

**Beispiel – Mappe der Veranstaltung:** 300 Kinder mit Sicherheitsblatt = **10 Blöcke zu 30**, je etwa 3 Sekunden auf dem Testserver. Der
Klick auf *Mappe der Veranstaltung erstellen* macht sechs davon in seinen 20 Sekunden, die offene Seite *Listen* die anderen vier mit ihrer
nächsten Nachfrage – fertig nach etwa 30 Sekunden; bei geschlossener Seite macht der nächste Lauf des Cronjobs sie fertig. Jeder
Block bleibt weit unter den Grenzen (3 s, 49 MB von 128); siehe [Listen → Mappe der Veranstaltung](../admin/lists.md#bis-30-kinder-sofort-mehr-im-hintergrund-seit-049).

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
| **Selbstregistrierung** und jedes öffentliche oder Portal-Formular mit **E-Mail-Feld** | eine kleine Rechnung im Browser gegen Spam (Proof of Work, [Registrierung](../admin/registration.md)) | das Formular lässt sich nicht absenden, solange der Schutz eingeschaltet ist (`KASMIN_PROOF_OF_WORK=false` schaltet ihn ab) |
| Felder der Art **Keine / Text** (z. B. Allergien: „Keine“ oder eine Beschreibung) | das Textfeld erscheint erst, wenn der Text gewählt ist | der eingegebene Text geht verloren |
| Felder der Art **Person** mit der Wahl **Andere Person** | das Feld für den Namen der anderen Person erscheint erst mit dieser Wahl | das Namensfeld bleibt verborgen; der Name lässt sich nicht angeben |

Alles andere – Anmelden mit Code, die Übersicht, Rechnungen, die anderen Formulare – geht ohne JavaScript.

## Was der Server bieten muss

*Administration → System → Systemstatus* führt jeden Punkt unten mit einem Haken oder einem Kreuz an (*Jeden Punkt anzeigen*). So können Sie Ihr Hosting damit vergleichen.

| Was | Wofür |
|---|---|
| PHP 8.3 oder neuer (8.3–8.6) | die unterstützten Versionen stehen im README |
| **MariaDB 10.11** oder **MySQL 8.4** oder neuer ([warum](#datenbank-versionen-seit-0462)) | die Daten. Die Installer lehnen einen älteren Server ab; eine bestehende Installation bekommt einen roten Fehler und eine Benachrichtigung im Systemstatus |
| eine Datenbank – **am besten eine eigene**; eine mit anderen Anwendungen geteilte Datenbank geht auch (seit 0.66) | der Präfix der Tabellen (`kasmin_`, von den Installern vorgeschlagen) hält die Tabellen von Kasmin auseinander; Sichern und Wiederherstellen betreffen nur sie – [Datenbank](../admin/database.md) |
| MariaDB oder MySQL mit der Speicher-Engine **InnoDB** | die Daten. InnoDB ist der Standard beider; Kasmin braucht seine Transaktionen, Zeilensperren und Fremdschlüssel. Die Installer lehnen einen Server ohne InnoDB ab, und der Systemstatus meldet Tabellen, die nicht InnoDB sind (siehe [System → InnoDB](../admin/system.md#innodb-die-speicher-engine-der-tabellen)) |
| **128 MB** Speicher für PHP (`memory_limit`), **256 MB empfohlen** | genug für alle Seiten und jeden schweren Vorgang (siehe [oben](#warum-128-mb-und-30-sekunden-reichen)). Seit 0.49 ohne Ausnahme – die Mappe der Veranstaltung entsteht in Blöcken. Die mitgelieferte `public/.user.ini` verlangt 256 MB als Reserve ([Einzelheiten](#256-mb-als-reserve-publicuserini)). |
| **30 Sekunden** je Anfrage (`max_execution_time`) | lange Aufgaben arbeiten in Blöcken zu 20 Sekunden; der Cronjob misst, wie lange ein Aufruf laufen darf ([oben](cron.md#wie-kasmin-das-budget-misst)) |
| ein Cronjob, jede Minute oder alle 5 Minuten (**Pflicht**) | Mail-Warteschlange, Erinnerungen, Automatisierungen, Datensicherungen, automatische Updates, lange Aufgaben in Blöcken ([oben](cron.md)) |
| JavaScript im Browser der Administrator:innen | die Verwaltung ([oben](#javascript)) |
| beliebige Zeitzone von Server, PHP oder Datenbank | nichts: Kasmin arbeitet auf jeder Verbindung in UTC und speichert Zeiten in UTC (Paket 11); angezeigt werden sie in der Zeitzone der Einstellungen ([System → Zeitzone](../admin/system.md#zeitzone)) |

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
| `xml`, `dom` | PDFs (Rechnungen, Listen, Mappe der Veranstaltung), Dateien von Banken |
| `xmlreader` | Import aus Excel-Dateien |
| `iconv` | Mails und Dateien in anderen Zeichensätzen |
| `zlib` | komprimierte Datensicherungen |
| `tokenizer`, `ctype`, `json` | braucht das Framework |

Empfohlen (Kasmin funktioniert ohne sie, mit den genannten Einschränkungen):

| Punkt | Ohne ihn |
|---|---|
| Erweiterung `curl` | die Suche nach neuen Versionen, die Sicherung außerhalb des Servers und Webhooks funktionieren möglicherweise nicht |
| Erweiterung `sodium` | der Schlüssel der Installation lässt sich nur anzeigen, nicht als verschlüsselte Datei herunterladen ([Schlüssel sichern](../admin/system.md#schlüssel-sichern)); seit PHP 7.2 Teil von PHP, fast jedes Hosting hat sie |
| Funktion `proc_open()` | der Cronjob startet jede Aufgabe als eigenen PHP-Befehl, mit frischem Speicher für jede – mit der Kommandozeile wie mit der Webadresse; ohne sie (seit 0.48) laufen alle Aufgaben nacheinander im Aufruf selbst, im gemeinsamen Budget ([Einzelheiten](cron.md#mit-oder-ohne-proc_open)) |
| Funktion `set_time_limit()` | ein langes Upgrade oder ein großer Import kann an die Zeitgrenze des Servers stoßen |
| Funktion `dns_get_record()` | die DNS-Einträge für Mail (SPF, DKIM, DMARC) können nicht geprüft werden |

Ordner, in die Kasmin schreiben können muss: `storage/` (hochgeladene Dateien, Datensicherungen, Protokolle, Sitzungen) und `bootstrap/cache/`.

Wenn Ihr Hoster fragt, was installiert ist: *Administration → System → Systemstatus → PHP-Konfiguration (phpinfo)* zeigt die Versionen, Erweiterungen und Grenzen des
Servers. Nur Administratorinnen und Administratoren sehen sie, jede Ansicht wird protokolliert, und die Schlüssel und Passwörter der Installation werden weggelassen.

# Hosting ohne Kommandozeile

Viele Webhosting-Pakete bieten keinen SSH-Zugang und führen Cronjobs nur als HTTP-Aufrufe aus. Kasmin bietet deshalb
geschützte HTTP-Hooks. Sie sind **abgeschaltet**, solange `KASMIN_HOOK_TOKEN` nicht in `.env` gesetzt ist (mindestens 32 zufällige
Zeichen). Das Token wird als `Authorization: Bearer <token>` gesendet; Dienste, die keine Header senden können, dürfen
`?token=<token>` verwenden (nur Cron). Der Web-Cron `/system/cron` öffnet sich auch mit seinem eigenen Token `KASMIN_CRON_TOKEN`,
das der Installer schreibt und das sonst nichts öffnet – geben Sie einem Cron-Dienst dieses, nicht `KASMIN_HOOK_TOKEN` (Prüfung
von N2).

| Hook | Zweck |
|---|---|
| `POST /system/hooks/upgrade` | Führt das Upgrade aus (`kasmin:upgrade`, mit Datensicherung) – rufen Sie ihn auf, nachdem Sie eine neue Version hochgeladen haben |
| `GET or POST /system/cron` | Führt den Scheduler einmal aus (Mail-Warteschlange, Automatisierungen, Erinnerungen, lange Aufgaben in Blöcken) – rufen Sie ihn alle 5 Minuten oder jede Minute über die Cronjob-Funktion des Hostings auf ([Der Cronjob](cron.md)) |
| `POST /system/hooks/update` | Die Installation aktualisiert sich selbst, wie *Aktualisieren* auf der Systemseite: lädt die Version herunter und prüft sie, sichert, ersetzt die Dateien. `version=1.2.3` nennt die Version, ohne Angabe die neueste; dafür fragt er GitHub immer nach der Liste (gezählt; seit 0.47.2 bei jedem Aufruf, vorher höchstens einmal pro Minute – eine vor einer Minute veröffentlichte Version wird gefunden), nicht solange das Limit von GitHub erreicht ist: dann gilt die Liste der letzten Prüfung, und die Antwort sagt das in `github` – seit 0.48 auch jede andere gescheiterte Prüfung (HTTP-Fehler, keine Antwort, eine Antwort, die keine Liste ist; [Details](../admin/upgrading.md#nach-neuen-versionen-fragen-seit-0471)). Die Antwort (JSON) enthält `finish`: Rufen Sie diese Adresse als Nächstes auf, sie aktualisiert die Datenbank mit den neuen Dateien. `updated: false` heißt, es gab nichts Neueres. Nicht in Docker. |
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
  dort wiederherstellen ([Aktualisieren → Sicherung wiederherstellen](../admin/upgrading.md)).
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
  [Typische Probleme bei der Installation](../admin/installation-problems.md#server-die-htaccess-nicht-beachten-nginx).

**Der Systemstatus prüft es** (*Dateien außerhalb von public/*): etwa einmal pro Stunde fragt Kasmin seine eigene Adresse
nach `/.env`, `/composer.json`, `/vendor/composer/installed.json` und einer Testdatei, die es kurz in `storage/` legt. Kommt
eine davon zurück – auch nach einer Weiterleitung des Servers selbst, z. B. von `http://` auf `https://` oder auf `www.`
(seit 0.46.3; einer Weiterleitung auf einen anderen Host folgt Kasmin nicht) –, zeigt der Status einen **Fehler**, und die Administrator:innen bekommen eine Benachrichtigung: *Der
Webserver liefert Dateien aus, die nie öffentlich sein dürfen: /.env, /storage/… Er beachtet die .htaccess-Dateien von Kasmin
nicht (zum Beispiel nginx …)* – seit 02f mit dem, was zu tun ist, und einem Link auf
[Typische Probleme bei der Installation](../admin/installation-problems.md#server-die-htaccess-nicht-beachten-nginx). Richten Sie die
Domain dann sofort auf `public/` (oder übernehmen Sie die Regeln für nginx) und legen Sie, weil Schlüssel und Datenbankpasswort gelesen worden sein können, bei Ihrem Hosting ein neues
Datenbankpasswort an (und tragen Sie es in `.env` ein). Im offiziellen Docker-Image (es liefert nur `public/` aus) und für
eine Adresse auf dem Server selbst (`localhost`) entfällt die Prüfung; ist die Adresse vom Server aus nicht erreichbar,
wird nichts angezeigt.

## Reverse-Proxys und Cloudflare

<a id="reverse-proxy"></a>

Ein **Reverse-Proxy** nimmt die Anfragen der Browser entgegen und reicht sie an Kasmin weiter: ein eigener Webserver davor (nginx,
Apache, Caddy, Traefik, HAProxy), der Frontserver eines Hosters oder **Cloudflare** (seit 02g auch vor kasmin.org und den
Demos). Kasmin sieht dann jede Verbindung vom Proxy kommen, nicht von den Besucher:innen. Ohne Einstellung hat das Folgen
(vollständige Konfigurationen jeder Art, Schritt für Schritt: [Proxy-Konfigurationen](../admin/proxies.md)):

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
[Container](../admin/docker.md#hinter-einem-reverse-proxy) oder einen eigenen Server) wirkt wie bisher und wird mit der Einstellung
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
für beide: [Proxy-Konfigurationen → Cloudflare → eigenes nginx → Kasmin](../admin/proxies.md#cloudflare--eigenes-nginx--kasmin)):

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
[Prüfung auf neue Versionen](../admin/upgrading.md#nach-neuen-versionen-fragen-seit-0471)). Der Server muss `api.cloudflare.com` über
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
[Systembenachrichtigungen](../admin/system.md#systembenachrichtigungen)), ein **gelber Hinweis auf jeder Seite** der Verwaltung für
Administrator:innen (auf dem Dashboard nur, solange die Meldung dort nicht schon als Karte steht) und eine Zeile im
[Systemstatus](../admin/system.md#systemstatus) – vom Erkennen bis zur Behebung, mit dem Knopf *Proxy-Einstellungen öffnen*. Sie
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
  `APP_URL`, z. B. `ferienlager.example.org`; hinter einem Proxy aus `KASMIN_TRUSTED_PROXIES` auch dessen letzten `X-Forwarded-Host`):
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

Beispiel: Der DNS-Eintrag von `ferienlager.example.org` wurde von *Proxied* (orange Wolke) auf *Nur DNS* (graue Wolke) umgestellt. Ab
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
[Budgets](cron.md#ein-aufruf-ein-zeitbudget-für-alle-aufgaben-seit-048) – bis zu 240 Sekunden, wo der Hoster nicht abbricht. Kasmin
passt sich selbst an: Ein Aufruf, der **über Cloudflare** kommt (von einer Adresse seiner Liste, oder mit Cloudflare gewählt
über Ihren eigenen Proxy), bekommt **höchstens 90 Sekunden** (100 minus 10 %, wie ein gemessener Abbruch eines Hosters); seine
Antwort sagt `"source":"proxy"`. Die [Messung des Budgets](cron.md#wie-kasmin-das-budget-misst) wartet nach der Antwort und ist nicht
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
