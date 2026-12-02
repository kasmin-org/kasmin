# Voraussetzungen, Cronjob und Hosting ohne Kommandozeile

> **Mindestanforderungen (seit 0.45)**
>
> | | Mindestens | Empfohlen |
> |---|---|---|
> | **PHP** | 8.3 – auch 8.4, 8.5 und 8.6 (8.6 wird getestet, ist aber noch als experimentell markiert) | die neueste davon, die der Hoster anbietet |
> | **Speicher** (`memory_limit`) | **128 MB** | **256 MB** |
> | **Zeit je Anfrage** (`max_execution_time`) | **30 Sekunden** | 60 Sekunden oder mehr |
> | **Datenbank** | **MariaDB 10.11** oder **MySQL 8.4** oder neuer (seit 0.46.2), mit der Speicher-Engine **InnoDB** (automatisch getestet: MariaDB 11 und MySQL 8.4, jede Woche auch MariaDB 10.11) | die neueste Version, die das Hosting anbietet |
> | **Cronjob** | **Pflicht**: alle 5 Minuten, als Befehl oder als Webadresse | jede Minute |
> | **Browser** | **JavaScript** für die Verwaltung | das Portal und die öffentlichen Formulare funktionieren auch ohne |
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
| Etiketten: 200 Personen | 1 s | 43 MB |
| Anwesenheitsliste von 400 Kindern als PDF | 4 s | 51 MB |
| Teilnehmendenliste von 400 Kindern als PDF | 7 s | 79 MB |
| Rechnungslauf: 400 Kinder, 250 zahlende Personen (Entwürfe) | 12 s | 31 MB |
| *Ausstellen und senden* von 250 Rechnungen auf einmal | 9 s | 56 MB |
| ein Lauf der Mail-Warteschlange mit Rechnungs-PDFs | 20 s (hört dann auf, siehe unten) | 50 MB |
| 10.000 Buchungen: Journal als PDF (ein Teil, siehe unten) | 16 s | 74 MB |
| 10.000 Buchungen: Berichtspaket als PDF | 3 s | 48 MB |
| 10.000 Buchungen: Journal als XLSX / JSON | 14 s / 9 s | 33 MB |
| Import von 2.000 Personen | 5 Anfragen zu etwa 20 s | 46 MB |
| Nummern für 4.000 Personen | 10 s | 21 MB |
| Gruppen mit Regeln, 4.000 Personen (stündlicher Lauf) | 4 s | 24 MB |
| tägliche Datensicherung (10.000 Buchungen) | 1 s | 24 MB |

**Warum trotzdem 256 MB empfohlen sind:** Platz für das, was mit Ihrem Verein wächst und nicht in Teile geteilt wird – vor
allem die **Lagermappe** (eine Seite je Person; mehr als etwa 60 Personen brauchen mehr als 128 MB). Für solche PDFs verlangt
Kasmin für diese eine Anfrage 256 MB von PHP; wo der Hoster das erlaubt, reichen 128 MB in `memory_limit` auch dafür. Der
Systemstatus sagt, ob Ihr Server es erlaubt. Unter 128 MB warnt der Systemstatus; ab 128 MB ist alles in Ordnung, und er
empfiehlt 256 MB, bis sie erreicht sind.

## Lange Aufgaben arbeiten in Blöcken

Keine Anfrage von Kasmin soll an die Zeitgrenze des Hosters stoßen. Eine Aufgabe, die länger dauern kann, arbeitet in
**Blöcken** etwa zwei Drittel von `max_execution_time` lang – **20 Sekunden** bei den üblichen 30, nie mehr als 20 – und macht
mit der nächsten Anfrage oder dem nächsten Lauf des Cronjobs weiter:

| Aufgabe | Block | Weiter mit |
|---|---|---|
| Import von Personen | 25 Zeilen je Transaktion; etwa 400 Zeilen je Anfrage | der Importseite (sie fragt selbst nach dem nächsten Block und zeigt „1250 von 2000 Zeilen importiert“), `POST /imports/{nummer}/continue`, dem Cronjob |
| Nummern eines automatischen Feldes | 100 Personen je Transaktion | dem nächsten Klick oder API-Aufruf, dem Cronjob |
| Mail-Warteschlange | bis zu 100 Mails je Lauf, hört auf, wenn die 20 Sekunden um sind | dem nächsten Lauf des Cronjobs |
| Bankimport | hört nach einer Zeile auf, wenn die Zeit um ist | derselben Datei, noch einmal hochgeladen (siehe [Bankabgleich](bank-reconciliation.md)) |
| Journal als PDF | ein Teil hat höchstens etwa 12.000 gedruckte Zeilen (etwa 3.000 Buchungen) | dem nächsten Teil, auf der Berichtsseite gewählt (*Teil*) oder mit `?part=` |
| Briefe-PDF und Etiketten von Briefen (seit 0.46) | 40 Briefe (Etiketten: ganze Bögen mit höchstens 200); ein weiterer Block nur, wenn er in die restliche Zeit und den Speicher passt; am Ende zu einer Datei zusammengefügt | der Seite *Zu drucken* (sie fragt selbst alle 5 Sekunden nach), `POST /letters/jobs/{nummer}/continue`, dem Cronjob |

**Beispiel – Import von 2.000 Personen:** etwa 47 ms je Zeile → 5 Anfragen zu 20 s. Mit offener Importseite: nach etwa zwei
Minuten fertig. Seite geschlossen: Der Cronjob importiert je Lauf einen Block von etwa 20 Sekunden – mit einem Cronjob alle
**5 Minuten** dauert der Rest etwa 25 Minuten, jede **Minute** etwa 5 Minuten. Die noch offenen Zeilen warten verschlüsselt im
Import und werden mit dem letzten Block gelöscht; ein laufender Import lässt sich jederzeit zurückrollen (*Import → Importe*).

**Beispiel – Briefe-PDF:** Ein Druck von mehr als 40 Briefen entsteht im Hintergrund in Blöcken zu 40 und wird zu einer Datei
zusammengefügt (siehe [Briefe](letters.md#2a-mehr-als-40-briefe-im-hintergrund-seit-046)). 120 Briefe mit ihren Rechnungen =
**3 Blöcke zu 40**, auf dem Testserver je etwa 8 Sekunden:

```text
Klick „Alle drucken“   Block 1 (8 s)                          „PDF wird erstellt … (Block 2 von 3)“
Seite offen            alle 5 s: Blöcke 2 und 3, zusammenfügen  fertig nach etwa 30 Sekunden
Seite zu               der nächste Lauf des Cronjobs:         Blöcke 2 und 3 (16 s seiner 20), zusammenfügen
                         alle 5 Minuten                       fertig nach etwa 5–10 Minuten
                         jede Minute                          fertig nach etwa 1–2 Minuten
```

Ein Lauf macht so viele Blöcke, wie in seine 20 Sekunden passen – auf dem Testserver zwei; auf einem langsameren Server (etwa
12 s je Block) einen je Lauf, dann brauchen 120 Briefe zwei Läufe: etwa **10 Minuten** mit einem Cronjob alle 5 Minuten. Die
Glocke oben in der Verwaltung meldet der Person, die das PDF gestartet hat, wenn es fertig ist. Jeder Block bleibt weit unter den
Grenzen (8 s, 62 MB von 128). Bis 0.45 druckten Sie sie selbst in Teilen zu 40.

## Der Cronjob (erforderlich)

Kasmin braucht **einen Cronjob, der alle 5 Minuten läuft** (jede Minute geht auch und ist schneller). Er ist **Pflicht**: Ohne
ihn wird keine Mail gesendet – auch nicht die Anmeldecodes des Portals, die in der Warteschlange warten.

### Was er tut

Jeder Aufruf führt den Scheduler einmal aus. Er sieht auf die Uhr und startet, was fällig ist:

| Aufgabe | Wann |
|---|---|
| Mail-Warteschlange (`kasmin:mail:send`) | bei jedem Aufruf: bis zu 100 Mails, höchstens 20 Sekunden |
| lange Aufgaben in Blöcken (`kasmin:continue`: Importe, Nummern, Briefe-PDFs; löscht Briefe-PDFs nach 24 Stunden) | bei jedem Aufruf, höchstens 20 Sekunden (mindestens ein Block) |
| Veranstaltungen: Status (Anmeldung öffnet, schließt, endet) | bei jedem Aufruf |
| Webhooks | bei jedem Aufruf |
| GitHub nach neuen Versionen fragen (eine Abfrage; nie, solange das Limit von GitHub erreicht ist, [warum](upgrading.md#nach-neuen-versionen-fragen-seit-0471)) | täglich, wenige Minuten vor der Uhrzeit des automatischen Updates (bei neuen Installationen 05:00: zwischen 4:40 und 4:54, je Installation fest); ein Fehlschlag eine Stunde später noch einmal (seit 0.47.2; in 0.47.1 stündlich) |
| automatisches Update (wenn eingeschaltet) | bei jedem Aufruf, wenn eines fällig ist (ab seiner Uhrzeit – gleich nach der Prüfung bei GitHub) |
| Mails abholen (Antworten, Rückläufer) | alle 5 Minuten |
| Systemprüfung (PHP, die gespeicherte Versionsliste, Cronjob) | stündlich |
| Gruppen mit Regeln, Automatisierungen | stündlich |
| Zusammenfassung der Benachrichtigungen | täglich zu ihrer Uhrzeit (7:00) |
| Datensicherung | täglich ab 2:30 |
| Buchen der Belege, Aufbewahrung von Daten | täglich ab 3:15 / 3:30 / 3:40 |
| Erinnerungen an Daten von Stammdatenfeldern | täglich ab 6:45 |

Eine tägliche oder stündliche Aufgabe läuft einmal beim ersten Aufruf nach ihrer Uhrzeit; ein Aufruf, der ein paar Minuten zu
spät kommt, schadet also nicht. Jede Aufgabe läuft höchstens einmal gleichzeitig (ein Aufruf, der kommt, während der vorige
noch arbeitet, lässt sie aus). Bricht der Hoster einen Aufruf mitten drin ab, wird die Sperre der laufenden Aufgabe nicht
entfernt; sie endet von selbst – nach **10 Minuten** für die Mail-Warteschlange und die langen Aufgaben in Blöcken, nach einer
Stunde für die anderen Aufgaben jedes Aufrufs oder jeder Stunde (seit 0.45.1; vorher fiel eine solche Aufgabe 24 Stunden aus).

**Lebenszeichen:** Jeder Aufruf merkt sich seine Uhrzeit. Der Systemstatus zeigt *Cronjob: zuletzt vor 3 Minuten*; nach
**15 Minuten** ohne Aufruf bekommen Administratorinnen und Administratoren die Benachrichtigung **„Cronjob nicht
eingerichtet“**, und der Systemstatus zeigt einen Fehler, bis zum nächsten Aufruf.

### Webadresse oder Kommandozeile

| | Kommandozeile (crontab) | Webadresse (`/system/cron`) |
|---|---|---|
| braucht | SSH oder einen Cronjob, der Befehle ausführt | `KASMIN_HOOK_TOKEN` in `.env`; einen Cronjob, der Webadressen aufruft |
| üblich bei | eigenem oder virtuellem Server | Webhosting ohne SSH (die meisten Hoster) |
| Grenzen | die von PHP auf der Kommandozeile (oft ohne Zeitgrenze) | die Anfrage läuft mit den Grenzen des Webservers; jede fällige Aufgabe wird von ihr als eigener PHP-Befehl gestartet (das braucht die PHP-Funktion `proc_open()`) |

Kasmins Aufgaben halten sich auf beiden Wegen an 20 Sekunden je Lauf, es geht also beides. Der Unterschied ist vor allem, was
Ihr Hoster anbietet.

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
dem, was der Scheduler getan hat. Kasmin macht einen Aufruf auch dann fertig, wenn der Cron-Dienst nicht mehr auf die Antwort
wartet.

### Alle 5 Minuten oder jede Minute

Alle 5 Minuten reichen für alles, was Kasmin von selbst tut. Jede Minute ist schneller, wo Sie auf etwas warten: Mails (ein
Anmeldecode kommt innerhalb einer Minute statt bis zu fünf), lange Importe bei geschlossener Seite (ein Block je Minute statt
je fünf Minuten) und Briefe-PDFs mit mehr als 40 Briefen bei geschlossener Seite. Wenn Ihr Paket es erlaubt, wählen Sie jede Minute; nichts
läuft doppelt.

### Typische Fehler

| Anzeichen | Ursache | Abhilfe |
|---|---|---|
| Benachrichtigung „Cronjob nicht eingerichtet“, der Cron-Dienst zeigt **404 Not Found** | falscher oder fehlender Token, oder `KASMIN_HOOK_TOKEN` ist leer oder kürzer als 32 Zeichen (dann ist die Adresse abgeschaltet) | den Token genau aus `.env` in die Adresse übernehmen (`?token=…`, keine Leerzeichen); einen mit mindestens 32 Zeichen setzen |
| der Cron-Dienst zeigt **301/302**, und „ok“ erscheint nie | die Adresse beginnt mit `http://`, und der Server leitet auf `https://` um (viele Cron-Dienste folgen keiner Umleitung oder verlieren dabei den Token) | `https://…` direkt aufrufen |
| der Cron-Dienst zeigt **200**, aber die Antwort ist eine HTML-Seite (die Anmeldeseite) | die Adresse ist falsch (z. B. `/admin/system/cron` oder ein fehlendes `/system/`), oder eine Umleitung führt zur Anmeldung | genau `https://<domain>/system/cron?token=…` verwenden; die richtige Antwort ist JSON mit `"ok":true` |
| Zeitüberschreitungen oder **500/504** im Protokoll des Cron-Dienstes, Mails gehen verspätet hinaus | der Hoster oder der Cron-Dienst bricht Aufrufe nach wenigen Sekunden ab, oder der Server ist langsam | Kasmins Aufgaben halten sich an je 20 s und werden auch fertig, wenn der Aufrufer aufgibt; bricht der Hoster den PHP-Prozess selbst ab, um eine längere Grenze bitten oder jede Minute aufrufen (weniger Arbeit je Aufruf); eine so abgebrochene Aufgabe macht nach höchstens 10 Minuten (Mails, Importe) bzw. einer Stunde weiter |
| Systemstatus: letzter Lauf vor Stunden oder Tagen | der Cronjob ist ausgeschaltet oder pausiert (manche Hoster pausieren ihn nach Fehlern oder bei einem Paketwechsel) | in der Oberfläche des Hosters wieder einschalten; die Adresse einmal im Browser prüfen |
| „Not installed.“ (503) oder die Antwort einer anderen Seite | die Adresse nennt eine andere Domain oder Subdomain als diese Installation (z. B. die alte Domain nach einem Umzug) | die Domain verwenden, unter der Kasmin läuft |
| das Lebenszeichen ist in Ordnung, aber Mails bleiben in der Warteschlange | die PHP-Funktion `proc_open()` ist abgeschaltet: der Scheduler kann seine Aufgaben nicht starten | den Hoster bitten, `proc_open()` zu erlauben (der Systemstatus führt sie unter *Voraussetzungen*) |

Zum Testen öffnen Sie die Adresse einmal im Browser: Die Antwort muss JSON mit `"ok":true` sein. Der Token ist ein Passwort:
nicht in Tickets, Bildschirmfotos oder Chats schreiben.

## JavaScript

Die Verwaltung (`/admin`) braucht **JavaScript** im Browser: Sie ist mit Filament und Livewire gebaut, ihre Knöpfe, Formulare
und Listen funktionieren darüber. Ohne JavaScript ist jede Seite der Verwaltung – und die Anmeldung, wenn sie von dort kommt –
von einem Hinweis „Bitte schalten Sie JavaScript ein“ bedeckt statt von Knöpfen, die nichts tun. Das **Portal** für
Erziehungsberechtigte und Teilnehmende und die **öffentlichen Formulare** funktionieren ohne JavaScript; auf der
Anmeldeseite bekommen sie nur einen Hinweis. Ausnahme: Formulare, die nach einer E-Mail-Adresse fragen (Selbstregistrierung,
öffentliche Formulare mit E-Mail-Feld), rechnen gegen Spam kurz im Browser (Proof of Work) und lassen sich ohne JavaScript nicht
absenden, solange das eingeschaltet ist.

## Was der Server bieten muss

*Administration → System → Systemstatus* führt jeden Punkt unten mit einem Haken oder einem Kreuz an (*Jeden Punkt anzeigen*). So können Sie Ihr Hosting damit vergleichen.

| Was | Wofür |
|---|---|
| PHP 8.3 oder neuer (8.3–8.6) | die unterstützten Versionen stehen im README |
| **MariaDB 10.11** oder **MySQL 8.4** oder neuer ([warum](#datenbank-versionen-seit-0462)) | die Daten. Die Installer lehnen einen älteren Server ab; eine bestehende Installation bekommt einen roten Fehler und eine Benachrichtigung im Systemstatus |
| MariaDB oder MySQL mit der Speicher-Engine **InnoDB** | die Daten. InnoDB ist der Standard beider; Kasmin braucht seine Transaktionen, Zeilensperren und Fremdschlüssel. Die Installer lehnen einen Server ohne InnoDB ab, und der Systemstatus meldet Tabellen, die nicht InnoDB sind (siehe [System → InnoDB](system.md#innodb-die-speicher-engine-der-tabellen)) |
| **128 MB** Speicher für PHP (`memory_limit`), **256 MB empfohlen** | genug für alle Seiten und jeden schweren Vorgang (siehe [oben](#warum-128-mb-und-30-sekunden-reichen)). Nur große PDFs (eine Lagermappe für mehr als etwa 60 Personen) brauchen mehr; Kasmin verlangt dann für diese eine Anfrage 256 MB, was die meisten Hoster erlauben. Eine `.user.ini` ist nicht nötig. |
| **30 Sekunden** je Anfrage (`max_execution_time`) | lange Aufgaben arbeiten in Blöcken zu 20 Sekunden ([oben](#lange-aufgaben-arbeiten-in-blöcken)) |
| ein Cronjob, jede Minute oder alle 5 Minuten (**Pflicht**) | Mail-Warteschlange, Erinnerungen, Automatisierungen, Datensicherungen, automatische Updates, lange Aufgaben in Blöcken ([oben](#der-cronjob-erforderlich)) |
| JavaScript im Browser der Administrator:innen | die Verwaltung ([oben](#javascript)) |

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
| Funktion `proc_open()` | der Scheduler startet jede Aufgabe als eigenen PHP-Befehl – mit der Kommandozeile wie mit der Webadresse; ohne sie läuft nur das Lebenszeichen, und Mails bleiben in der Warteschlange |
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
Sicherungen, hochgeladene Belege, Importe), `vendor/` und dem Code. **Die Domain muss auf `public/` zeigen**:

```
kasmin/                     ← der Ordner von Kasmin (Zielverzeichnis des Setup-Skripts)
├── .env                    nie öffentlich: Schlüssel der Installation, Datenbankpasswort
├── storage/                nie öffentlich: Protokolle, Sicherungen, Uploads
├── vendor/, app/, config/ …
└── public/                 ← HIERHER zeigt die Domain (Wurzelverzeichnis)
    └── index.php
```

Auf Webhosting ist das leicht falsch eingestellt, und manche Hostings können eine Domain nicht auf einen Unterordner
richten. Seit 0.46.2 hat Kasmin dafür eine **zweite Verteidigungslinie** für Apache (den Webserver der meisten
Webhostings):

- `kasmin/.htaccess` reicht jede Anfrage an `public/` weiter und verweigert versteckte Dateien wie `.env` – zeigt die Domain
  auf `kasmin/`, funktioniert Kasmin trotzdem und nichts außerhalb von `public/` wird ausgeliefert. Dateien, die in
  `kasmin/.well-known/` liegen (dort legt das Hosting die Prüfdatei für die Verlängerung des HTTPS-Zertifikats ab), werden
  so ausgeliefert, wie sie sind. Ohne das Apache-Modul `mod_rewrite` (das Kasmin ohnehin braucht) verweigert die Datei
  alles (Apache 2.4 und seit 0.46.3 auch das alte Apache 2.2) – auch wenn die Domain auf `public/` zeigt und das Hosting
  die `.htaccess`-Dateien der Ordner darüber liest.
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
- **nginx beachtet keine `.htaccess`-Dateien.** Dort muss die Domain auf `public/` zeigen, oder die Konfiguration muss den
  Rest verweigern, zum Beispiel `location ~ ^/(?!public/) { deny all; }`, wenn die Wurzel der Ordner von Kasmin ist.

**Der Systemstatus prüft es** (*Dateien außerhalb von public/*): etwa einmal pro Stunde fragt Kasmin seine eigene Adresse
nach `/.env`, `/composer.json`, `/vendor/composer/installed.json` und einer Testdatei, die es kurz in `storage/` legt. Kommt
eine davon zurück – auch nach einer Weiterleitung des Servers selbst, z. B. von `http://` auf `https://` oder auf `www.`
(seit 0.46.3; einer Weiterleitung auf einen anderen Host folgt Kasmin nicht) –, zeigt der Status einen **Fehler**, und die Administrator:innen bekommen eine Benachrichtigung: *Der
Webserver liefert Dateien aus, die nie öffentlich sein dürfen: /.env, /storage/…*. Richten Sie die Domain dann sofort auf
`public/` und legen Sie, weil Schlüssel und Datenbankpasswort gelesen worden sein können, bei Ihrem Hosting ein neues
Datenbankpasswort an (und tragen Sie es in `.env` ein). Im offiziellen Docker-Image (es liefert nur `public/` aus) und für
eine Adresse auf dem Server selbst (`localhost`) entfällt die Prüfung; ist die Adresse vom Server aus nicht erreichbar,
wird nichts angezeigt.

## Demo-Instanzen

Demo-Instanzen verwenden `APP_ENV=demo` und diese Einstellungen:

| Einstellung | Bedeutung |
|---|---|
| `KASMIN_DEMO_LOCALE` | `de` oder `en`: Sprache der Demodaten und der Standardinhalte |
| `KASMIN_DEMO_ADMIN_EMAIL` | Adresse der ersten Person mit Administrationsrechten |
| `KASMIN_DEMO_EMAIL_DOMAIN` | Domain der E-Mail-Adressen der erfundenen Personen – mit einem Sammelpostfach (Catch-all) für diese Domain lassen sich dort alle Anmeldelinks der Demo lesen |

Demo-Instanzen aktualisieren sich selbst: Die Release-Pipeline ruft `POST /system/hooks/update` auf und prüft das Ergebnis, und
ihre automatische Aktualisierung steht auf **einen Tag** nach einer Veröffentlichung, sodass sie auch ohne Pipeline nachziehen.
