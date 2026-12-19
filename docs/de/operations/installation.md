# Installation – technische Details

> **⚠️ Kasmin ist in Entwicklung und sollte noch nicht verwendet werden.** Eine erste Version, die sich für Tests und den
> Echtbetrieb eignet, ist spätestens für Jänner 2027 geplant; ab welcher Version das gilt, steht dann im
> [README](https://github.com/kasmin-org/kasmin#readme). Bis dahin kann eine Version Datenstrukturen ändern oder
> entfernen, ohne dass ein Update möglich ist.

Kasmin ist eine Open-Source-**Vereinsverwaltung für Vereine mit Veranstaltungen, besonders Ferienlager für Kinder und Jugendliche**:
Personen, Erziehungsberechtigte und Kinder, Mitgliedschaften, Veranstaltungen mit Anmeldungen, Wartelisten und Sicherheitsblättern,
Rechnungen, Buchhaltung und Aussendungen. Auch Vereine ohne Ferienlager verwenden es – das Ferienlager ist seine Stärke,
keine Bedingung.

> **Mindestanforderungen**
>
> - **PHP 8.3** oder neuer (8.3–8.6; 8.6 ist noch experimentell) mit den üblichen Erweiterungen
> - **`memory_limit` 128 MB** – **256 MB empfohlen** als Reserve (die mitgelieferte `public/.user.ini` verlangt sie); jede
>   Funktion arbeitet mit 128 MB – automatisch getestet; die Anwesenheits- und die
>   Teilnehmendenliste einer Veranstaltung als PDF bis etwa **650 Teilnehmende**
>   ([gemessen](hosting.md#wie-viele-teilnehmende-in-128-mb-passen))
> - **`max_execution_time` 30 Sekunden** – lange Aufgaben (Importe, Nummern, die Mail-Warteschlange) arbeiten in Blöcken zu
>   20 Sekunden
> - **MariaDB 10.11 oder MySQL 8.4** oder neuer mit **InnoDB** (der Standard beider; die Installer lehnen einen älteren
>   Server und einen Server ohne InnoDB ab – [warum](hosting.md#datenbank-versionen))
> - ein **Cronjob – Pflicht**: alle 5 Minuten (jede Minute ist schneller), als Befehl oder als Webadresse; ohne ihn verlässt
>   keine Mail Kasmin ([was ausfällt](cron.md#ohne-cronjob-funktioniert-kasmin-nicht))
> - **JavaScript** im Browser für die Verwaltung, und im Portal und in öffentlichen Formularen für die Selbstregistrierung,
>   E-Mail-Felder und einige Feldarten ([welche](hosting.md#javascript)); der Rest des Portals geht ohne
>
> Warum, mit gemessenen Zahlen, und die ganze Liste der Erweiterungen: [Hosting](hosting.md#was-der-server-bieten-muss); das
> Skript zur Einrichtung prüft sie, bevor es beginnt, der Systemstatus danach.

## Auf gewöhnlichem Webhosting (empfohlener Weg)

Die kurze Anleitung mit jedem Klick steht unter [Installation auf Webhosting](../getting-started/web-hosting.md). Dieser
Abschnitt erklärt, wie die Installation darunter funktioniert – der Assistent, seine sieben Schritte, warum jeder so gebaut ist
und wo seine Grenzen liegen.

### Ein Assistent, zwei Teile

Die Installation ist **ein Assistent mit einer Leiste aus sieben Schritten**. Die Schritte 1–3 laufen im Setup-Skript
`kasmin-setup.php`, weil es noch kein Kasmin gibt, das sie zeigen könnte; die Schritte 4–7 laufen im Web-Installer `/install`
des gerade entpackten Kasmin. Jede Angabe wird **einmal** gefragt.

```text
 kasmin-setup.php                                   /install (Kasmin)
 ┌─────────────────┬───────────────┬───────────┐    ┌──────────────┬──────────────┬─────────────────┬──────────────────────┐
 │ 1 Voraussetzungen│ 2 Datenbank   │ 3 Version │ ─▶ │ 4 Organisation│ 5 Mailserver │ 6 Administrator:in│ 7 Inhalte, Buchhaltung│
 │  + Haftungs-     │  + Zugangs-   │  Download │    │  Name,        │  Vorschläge, │  Name, E-Mail    │  mit/ohne Kinder;     │
 │    ausschluss    │    code       │  in Teilen│    │  Adresse      │  Anmeldung   │                  │  „Nein“               │
 └─────────────────┴───────────────┴───────────┘    └──────────────┴──────────────┴─────────────────┴──────────────────────┘
                        schreibt .env + Einmal-Token ──▶ POST /install/handover
```

- **Weiter nur nach einem gültigen Schritt, zurück jederzeit.** Ein Schritt, dessen Schritte davor nicht erledigt sind, ist in
  der Leiste kein Link und lässt sich auch über seine Adresse nicht öffnen (das Skript prüft es in seiner Sitzung, der
  Web-Installer in seiner).
- **Jeder Schritt erklärt sich** (ein kurzer Text auf Deutsch oder Englisch) und verlinkt auf diese Dokumentation.
- Das Setup-Skript löscht sich am Ende und übergibt das **Einmal-Token** per POST an `/install`; danach zeigt die Leiste die
  Schritte 1–3 als erledigt, ohne Links (das Skript ist weg).

### Schritt 1: Voraussetzungen und Haftungsausschluss

Die Liste ist kompakt: **PHP mit Version**, die **PHP-Erweiterungen** (eine Zeile „17 von 17 vorhanden“, die Einzelheiten
klappen per Klick auf und von selbst, wenn eine fehlt) und die **Schreibrechte** für den Ordner. Darunter wird der
**Haftungsausschluss** bestätigt – schon im allerersten Installer; `/install` speichert die Bestätigung mit der ersten Person
mit Administrationsrechten (die Zeile `KASMIN_DISCLAIMER_ACCEPTED` in `.env` trägt sie hinüber und wird danach entfernt).

**Eine Quelle für die Voraussetzungen:** `requirements.json` im Hauptordner des Codes (PHP-Version, Erweiterungen, Speicher,
die ältesten MariaDB- und MySQL-Versionen). Kasmin liest sie (`App\Support\Install\Requirements`), `php artisan
kasmin:requirements` gibt sie aus, und der Release-Workflow **baut sie in das Setup-Skript** des Releases ein
(`installer/build-setup.php`, zusammen mit den Texten der Seiten aus `lang/*/setup.php`). Damit ist die Henne-Ei-Frage gelöst:
Das Skript prüft Schritt 1 mit den Voraussetzungen der eigenen Version, bevor es etwas heruntergeladen hat. Wird in Schritt 3
eine **andere Version** gewählt, lädt das Skript deren `requirements.json` (signiert wie das Paket) und prüft erneut. Diese
Datei zählt nur mit gültiger Signatur, sobald ein Release-Schlüssel eingetragen ist (im Zweifel abgelehnt, gleich im
Setup-Skript und beim Update in Kasmin): Ohne Signatur, mit einer, die nicht passt, oder mit der Version eines anderen Releases
gelten die Voraussetzungen der eigenen Version. Entwicklungsstände und Vorabversionen sind nie signiert.

### Schritt 2: Datenbank, Verschlüsselung und Zugangscode

Server und **Port nebeneinander**, Name, Benutzer, Passwort, der Präfix der Tabellen – und die **Verschlüsselung der
Verbindung**: ein Auswahlfeld *keine* / *verschlüsselte Verbindung (TLS)*. Erst bei TLS erscheint das optionale Feld für ein
**CA-Zertifikat** (der vollständige Pfad einer Datei auf dem Server). Mit TLS wird das Zertifikat des Datenbankservers immer
geprüft – mit der CA-Datei oder sonst mit der CA-Datei des Systems (`openssl.cafile` der `php.ini`, `SSL_CERT_FILE` oder die
Datei, mit der OpenSSL gebaut wurde, z. B. `/etc/ssl/certs/ca-certificates.crt`) –, und das Skript fragt den Server, ob die
Sitzung wirklich verschlüsselt ist (`Ssl_cipher`); ein Server ohne TLS wird abgewiesen statt unverschlüsselt verwendet. `.env`
bekommt `DB_SSL=tls` (und `MYSQL_ATTR_SSL_CA`), was `config/database.php` liest.

PHP (PDO) verlangt TLS nur, wenn es eine CA-Datei bekommt – „Zertifikat prüfen“ allein verbindet unverschlüsselt. Deshalb gibt es
immer eine: Hat der Server keine eigene CA-Datei (selten), fragt das Skript nach dem Pfad des CA-Zertifikats Ihres
Datenbankservers, und Kasmin nimmt mit `DB_SSL=tls` ohne gefundene CA-Datei `storage/app/private/database-ca.pem` – eine
Verbindung, die scheitert, bis diese Datei da ist, nie eine unverschlüsselte.

**Prüfen und weiter** meldet sich an der Datenbank an und prüft die **Speicher-Engine InnoDB** und die **Version** – mit
derselben Funktion, die Kasmin verwendet (`ks_check_database_server()` und `ks_database_version()` in
`installer/kasmin-setup.php`, geladen über `App\Support\System\SetupFunctions`). Erst danach fragt die Seite GitHub nach der
Liste der Versionen: Niemand ohne gültige Datenbankdaten verbraucht die 60 Abfragen pro Stunde, die GitHub der Adresse eines
geteilten Servers erlaubt.

Der **Zugangscode** wird hier gefragt, wenn er nötig ist: nach den ersten 60 Minuten nach dem Hochladen oder für eine Datenbank,
die nicht lokal ist. Das Banner sagt, dass die Datei `kasmin-setup-code.php` **per FTP** (oder im Dateimanager des Hostings)
heruntergeladen und mit einem Texteditor geöffnet wird. Im Browser geöffnet sagt die Datei nur *„Diese Datei ist nur per FTP
abrufbar“* mit einem Link auf diese Dokumentation – nie den Code (Status 403). Einzelheiten:
[der Zugangscode](#der-zugangscode-des-setup-skripts).

### Schritt 3: Version – in Etappen herunterladen, prüfen und entpacken

Die Liste der Versionen kommt erst nach Schritt 2. Gewählt ist die neueste; eine Version, deren `requirements.json` nicht zum
Server passt (PHP, Erweiterungen oder der aus Schritt 2 bekannte Datenbankserver), steht **rot mit dem Grund** da, und eine
ältere lässt sich wählen. Dann wird das Paket **in Etappen installiert, jede eine eigene kurze Anfrage** – Webhosting bricht
eine Anfrage nach 30 Sekunden ab, ein Paket von etwa 40 MB und 20.000 Dateien passt nicht in eine:

| Etappe | Je Anfrage | Warum |
|---|---|---|
| Herunterladen | 5 MB (HTTP-Range-Anfrage), an die Datei angehängt | geht nach einem Abbruch bei der Größe der Datei weiter |
| Prüfen | SHA-256-Prüfsumme und minisign-Signatur | ein beschädigtes oder verändertes Paket wird gelöscht und neu geladen |
| Entpacken | 500 Einträge der ZIP-Datei (mehrere Blöcke, solange 8 s übrig sind) | 128 MB und 30 s reichen |
| Verschieben | die obersten Ordner in den Ordner der Domain (Umbenennen) | `.htaccess` zuerst, damit nie etwas außerhalb von `public/` ausgeliefert wird |

Die Seite treibt die Etappen mit JavaScript an (`fetch`, ein Fortschrittsbalken, das Token des Formulars und eine Sperre auf
der Statusdatei, damit nie zwei Tabs gleichzeitig arbeiten). **Ohne JavaScript** lädt sich die Seite für jede Etappe selbst neu
(mit einem Einmal-Wert in der Adresse). Der Stand liegt in `kasmin-setup-state.php` neben dem Skript – einer PHP-Datei, die
gleich am Anfang endet, sodass der Webserver nichts davon zeigt; sie hält die Datenbankdaten aus Schritt 2 und den Auftrag und
gehört dem Browser, der die Datenbank geprüft hat. **Browser schließen oder eine abgebrochene Anfrage verliert nichts:** Wer
Schritt 3 wieder öffnet, macht dort weiter, wo es stand. *Abbrechen* löscht den begonnenen Download.

Das **Selbst-Update** von Kasmin verwendet dieselben Etappen (eine Implementierung: `ks_job_step()`): Die Update-Seite zeigt
einen Fortschrittsbalken und bietet an, ein begonnenes, nicht beendetes Update fortzusetzen.

### Der ZIP-Weg: das Paket selbst entpackt

Wer das entpackte Paket hochlädt (oder es im Dateimanager des Hostings entpackt), öffnet `https://<domain>/setup.php`: Das
Paket enthält das Skript als `public/setup.php`. Es **findet Kasmin im Ordner**, zeigt die Version und **prüft** statt
herunterzuladen **jede Datei gegen die Liste der Prüfsummen des Pakets** (`installer/files.sha256`, 500 Dateien je Anfrage): Ein
unvollständiger Upload fällt auf und wird genannt; ohne diese Liste (ein unvollständiges Paket oder keines eines Releases) wird
nichts übernommen. Die Liste prüft nur gegen einen unvollständigen oder beschädigten Upload – wer die Dateien per FTP ändern
kann, kann auch die Liste ändern. Danach derselbe Schritt 2 (Datenbank) und die Übergabe an `/install`. Sobald Kasmin
eingerichtet ist – die Einrichtung schrieb `.env` und die Markierung `storage/app/private/kasmin-configured.txt`, in einem
installierten Kasmin, in einem Container –, öffnet `setup.php` nichts mehr (Status 403), auch nachdem ein Update die Datei
zurückbringt und auch, wenn `.env` später fehlt (etwa nach einem Umzug des Webspace per FTP ohne versteckte Dateien: ohne die
Markierung begännen mit der neuen Änderungszeit wieder die 60 Minuten ohne Zugangscode). Auch die Installation selbst
schreibt die Markierung (`Installer::complete()`: Web-Installer, `kasmin:install`, Container) und jedes Update (`kasmin:upgrade`,
das auch das Update in Kasmin und das automatische Update ausführen) – eine Installation ohne Setup-Skript bekommt sie mit
dem nächsten Update. Um den Ordner ganz von vorn einzurichten, löschen Sie `.env` und die Markierung per FTP.

### Schritte 4–7 in /install

- **4 Organisation:** Name, Land und [Währung](../admin/invoices.md#die-währung) (das Land kommt aus der Sprache des Browsers, die
  Währung aus dem Land), öffentliche Adresse (mit der Adresse der Seite vorausgefüllt, zum Bestätigen) und die Sprache.
  Eine kompakte Zeile zeigt die Prüfung des Servers noch einmal (PHP, Erweiterungen, Ordner, Datenbank mit Version und InnoDB;
  die Einzelheiten klappen per Klick auf).
- **5 Mailserver:** siehe [Mailserver](#mailserver) – Port neben dem Server (anfangs 587), Vorschläge mit Herkunft, ein
  Hinweis ohne Verschlüsselung, Absender zum Anklicken. *Prüfen* meldet sich am Server an (mit einer Adresse in *Testmail
  senden an* auch mit einer Testmail) und zeigt das Ergebnis bei den Knöpfen, ohne die Seite neu zu laden; *Weiter* übernimmt
  geprüfte Daten, ungeprüfte erst nach einer Rückfrage (*Jetzt prüfen* / *Ohne Prüfung weiter*). Einen Mailserver, den das Setup-Skript oder ein Container schon mitgebracht
  hat, zeigt der Schritt nur (*So übernehmen* / *Ändern*) – er wird nie ein zweites Mal gefragt.
- **6 Administrator:in:** Name und E-Mail-Adresse der ersten Person mit Administrationsrechten – einmal gefragt.
- **7 Standardinhalte und Buchhaltung:** womit Sie beginnen – *Verein*, *Verein mit Kindern*, *Ferienlager* oder *Ohne
  Standardinhalte* (siehe [Vorlagen](#vorlagen)) – und die Buchhaltung: **„Nein, nur Rechnungen“ ist vorausgewählt**; Budgets, Kostenstellen und Fonds klappen erst bei *Ja*
  auf. Das Tabellen-Präfix zeigt der Schritt nur, wenn es nicht schon das Setup-Skript gesetzt hat; der schon bestätigte
  Haftungsausschluss steht nur noch klein mit Datum da. Dann *Installieren*.

**In Etappen.** *Installieren* legt die Datenbank in kurzen Aufrufen an – Webhosting bricht einen Aufruf oft nach 30 Sekunden
ab, Proxys wie Cloudflare nach 100. Die Seite schickt sie wie Schritt 3 des Setup-Skripts an `/install/run`: jeder führt einige Sekunden Migrationen aus (*Datenbank einrichten 4/9*),
der letzte legt die Inhalte in einer Transaktion an (Einstellungen, Rollen, Standardinhalte, die erste Person mit
Administrationsrechten, das Mailkonto). Die Antworten des Assistenten liegen bis dahin in
`storage/app/private/install-running.json` (das Passwort des Mailservers verschlüsselt); solange die Datei besteht, gilt die
Datenbank als nicht installiert, `/install` bleibt offen. Neu laden, ein anderer Browser (mit dem Token) oder ein
abgebrochener Aufruf gehen dort weiter, wo es stand; eine Sperrdatei lässt nur eine Etappe gleichzeitig laufen. Ohne
JavaScript schickt sich die Seite per Knopf selbst weiter.

**Gleich angemeldet.** Die letzte Seite führt mit *Kasmin öffnen* als erste Person mit Administrationsrechten in die Verwaltung – nur
in dem Browser, der installiert hat, einmal und eine Stunde lang; bis dahin kommt die Seite beim Neuladen wieder. Eine zweite Stufe
der Anmeldung wird dabei nicht übersprungen, das Gerät nicht gemerkt. Die Adresse gilt damit noch nicht als bestätigt: Kasmin schickt
eine Mail dorthin – erst nach der Anmeldung, damit ein Mailserver, der nicht antwortet, niemanden aufhält – und erinnert auf jeder
Seite daran, bis ihr Link geöffnet wurde. `kasmin:install` und ein Container melden niemanden an.

**Ein Installations-Dienst:** Der Web-Installer, `php artisan kasmin:install` und der Start eines Containers sammeln nur die
Angaben; `App\Support\Install\Installer::complete()` prüft Voraussetzungen und Datenbankserver und Tabellen, die im Weg sind,
installiert, speichert die öffentliche Adresse und den Haftungsausschluss, entfernt das Einmal-Token und die Zeilen des
Setup-Skripts aus `.env` und legt – auf Webhosting – das Token des Web-Crons an. Die letzte Seite zeigt die **fertigen Befehle
des Cronjobs** dieser Installation mit Kopier-Knopf ([Cronjob](cron.md#die-fertigen-befehle-dieser-installation)). Der
Web-Installer ruft dieselben Teile in Etappen auf: `prepare()` (die Prüfungen) bei *Installieren*, dann die Migrationen und
`setUp()` über `App\Support\Install\StagedInstallation`, zuletzt `conclude()`.

### Die neueste Version des Setup-Skripts

Das Skript des neuesten stabilen Releases hat immer dieselbe Adresse:
`https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php` (seine Signatur:
`…/latest/download/kasmin-setup.php.minisig`). Vorabversionen sind nie „latest“.

### Der Zugangscode des Setup-Skripts

Das Skript fragt nur in zwei Fällen nach dem Code: **mehr als 60 Minuten nach dem Hochladen** oder mit einer
**Datenbank, die nicht lokal ist** – die Regeln und was die Seite dann sagt, stehen in
[Typische Probleme bei der Installation](../admin/installation-problems.md#der-zugangscode-wann-das-skript-danach-fragt). Ohne den
Code könnte eine fremde Person, die die Seite findet, Kasmin mit einer eigenen Datenbank in Ihren Ordner entpacken.

Der Code steht in einer **PHP-Datei** (`kasmin-setup-code.php`), die gleich an ihrem Anfang endet: Ruft jemand
sie im Browser auf, führt der Webserver sie aus und zeigt **nichts**. Über FTP gelesen sieht sie so aus:

```
<?php exit; /* Kasmin set-up – this file shows nothing in the browser. Read it via FTP.
Access code: K7QD-M3XA-9PWR
A wrong code is answered after a delay (2 seconds, longer for more wrong codes from the same address); delete this file for a new code.
Wrong: 368ad6c3d201d3b3 2 1796210400
*/
```

- Groß- und Kleinschreibung und die Bindestriche spielen beim Eintippen keine Rolle.
- **Ein falscher Code wird erst nach einer Wartezeit beantwortet**: 2 Sekunden beim ersten falschen Code
  einer Adresse, eine Sekunde mehr für jeden weiteren innerhalb einer Stunde, höchstens 10 Sekunden. Der richtige Code wird
  sofort beantwortet und setzt den Zähler seiner Adresse zurück. Die Zeilen `Wrong:` zählen die falschen Codes je Adresse –
  als kurzer Hashwert, nicht die Adresse selbst – und werden nach einer Stunde vergessen.
- **Niemand kann das Skript für andere sperren:** Falsche Codes einer Adresse halten den richtigen Code einer anderen nie
  auf. Der Code hat 12 Zeichen aus 32 (60 Bit); bei einem Versuch alle paar Sekunden dauerte das Erraten selbst von
  tausend Adressen gleichzeitig zig Millionen Jahre, deshalb reicht die Wartezeit. Mehrere gleichzeitige Anfragen werden alle gezählt.
- **Warten belegt einen PHP-Prozess** – und ein Webhoster gibt einer Website nur wenige (oft 5 bis 20). Damit viele falsche
  Codes auf einmal die Website und die anderen Websites des Webspace nicht lahmlegen, wartet eine Adresse immer nur einmal
  gleichzeitig, und höchstens 3 falsche Codes warten zur selben Zeit; die anderen werden sofort beantwortet (sie werden
  trotzdem gezählt, und der Code ist trotzdem nicht zu erraten: selbst 1.000 Versuche pro Sekunde bräuchten mehr als
  30 Millionen Jahre). Wer sich vertippt und nach der Antwort erneut versucht, wartet wie in der Tabelle.

  ```text
  falscher Code von 203.0.113.9   1.    2.    3.    4.   …  ab 9.     richtiger Code
  Antwort nach                    2 s   3 s   4 s   5 s     10 s      sofort, Zähler zurückgesetzt
  andere Adresse                  nicht gebremst durch die falschen Codes von 203.0.113.9
  ```

- Ein neuer Code: Löschen Sie `kasmin-setup-code.php` über FTP; der nächste Aufruf des Skripts erzeugt einen neuen. Seiten,
  die mit dem alten Code geöffnet wurden, fragen dann ebenfalls wieder nach dem Code (vorher blieben sie bis zu
  30 Minuten offen) – so sperren Sie einen Code aus, den jemand anderer gesehen hat.
- Ältere Versionen schrieben den Code in `kasmin-setup-code.txt`, eine Datei, die der Webserver jeder Person auslieferte,
  die danach fragte. Das Skript löscht eine solche Datei, wenn es startet.
- Sobald Kasmin entpackt ist, **löscht das Skript sich selbst und die Code-Datei immer** (vorher ein Häkchen,
  das standardmäßig gesetzt war). Im Ordner von Kasmin gibt dessen `.htaccess` ohnehin jede Anfrage an `public/` weiter,
  beide wären also nicht mehr aufrufbar; lässt der Webspace das Löschen nicht zu, nennt die Seite sie und bittet, sie per
  FTP zu löschen.

#### Die Release-Liste und das Limit von GitHub

**Seit 0.47.1.** Das Skript liest die Liste der Versionen von GitHub. GitHub
beantwortet ohne Anmeldung höchstens **60 Abfragen pro Stunde von einer IP-Adresse** – und bei Shared Hosting gehen viele
Kundinnen und Kunden über dieselbe Adresse hinaus, das Limit können also andere aufbrauchen. Das Skript fragt GitHub deshalb
**erst nach dem richtigen Zugangscode** oder in den ersten 60 Minuten nach dem Hochladen (wenn die Seite ohne Code arbeitet)
**erst, wenn die Datenbank geantwortet hat**, höchstens **einmal je Aufruf** der Seite und merkt sich die Liste **10 Minuten** in der PHP-Sitzung Ihres Browsers (nicht in
einer Datei: dort kann sie niemand sonst ändern); Neuladen, Sprachwechsel oder Installieren in dieser Zeit fragen niemanden.
Ist das Limit erreicht, sagt die Seite das mit der Uhrzeit, zu der es endet, z. B. *GitHub erlaubt wieder Abfragen um 14:37
(13:37 UTC), in etwa 23 Minuten; laden Sie die Seite dann neu* – und sie fragt vorher nicht noch einmal. Die Kommandozeile
fragt einmal je Lauf.

```text
Aufruf der Seite                    Zugangscode              GitHub
────────────────────────────────    ─────────────────────    ─────────────────────────────────────
jemand öffnet die Seite         →   Formular für den Code →  nicht gefragt
falscher Code                   →   Antwort nach 2 s      →  nicht gefragt (Wartezeit wächst, s. o.)
richtiger Code                  →   Seite 30 Min. offen   →  einmal gefragt, Liste 10 Min. gemerkt
Neuladen / Sprache / Installieren → noch offen            →  Liste der Sitzung (oder nach 10 Min.
                                                             erneut gefragt)
nach 30 Minuten                 →   Code erneut           →  –
neuer Code (Datei gelöscht)     →   Code erneut           →  –
```

**In den 60 Minuten ohne Code: zuerst die Datenbank.** Sonst könnte auch eine fremde Person, die nur die Adresse errät,
Abfragen bei GitHub auslösen. Deshalb prüft die Seite zuerst die Datenbank (lokal, sie antwortet, InnoDB, Version) und lädt die Liste erst danach; ein falsches Passwort oder
eine Datenbank, die nicht antwortet, führt nie zu einer Abfrage bei GitHub. Bis dahin bietet das Formular *Neueste Version* an;
*Herunterladen, prüfen und entpacken* prüft die Datenbank, lädt dann die Liste und installiert die neueste Version. Hat die
Datenbank einmal geantwortet, merkt sich die Sitzung das für den Rest der 60 Minuten, und die Seite zeigt die ganze Liste
(z. B. nach einer gescheiterten Prüfung des Mailservers).

```text
in 60 Minuten, ohne Code            Datenbank                        GitHub
────────────────────────────────    ─────────────────────────────    ─────────────────────────────────
jemand öffnet die Seite         →   Formular, „Neueste Version“  →   nicht gefragt
abgeschickt, falsches Passwort  →   „Access denied for user …“   →   nicht gefragt
abgeschickt, Datenbank antwortet →  geprüft, in der Sitzung      →   einmal gefragt, neueste Version installiert
später ein Fehler (z. B. Mail)  →   weiter geprüft               →   Liste der Sitzung (ganze Liste)
```

**Höchstens 10 Tests der Datenbank in 5 Minuten.** Ohne Code testet die Seite die Datenbank, die jemand
eingibt – nur eine lokale, aber eine fremde Person, die die Seite in diesen 60 Minuten findet, könnte darüber sonst Passwörter
des lokalen Datenbankservers durchprobieren, so schnell der Server antwortet. Deshalb hat jede Adresse (IP-Adresse des
Besuchs; hinter Cloudflare die Adresse, die Cloudflare nennt) **10 Tests innerhalb von 5 Minuten**; der 11. wird abgelehnt,
**bevor** die Datenbank gefragt wird, mit einer Meldung, wann es wieder geht:

> Zu viele Tests der Datenbank: höchstens 10 innerhalb von 5 Minuten ohne Zugangscode (30 von allen Adressen zusammen). Bitte
> prüfen Sie die Daten und versuchen Sie es ab 14:37 Uhr wieder (in 3 Min.) – oder geben Sie den Zugangscode ein (Datei
> kasmin-setup-code.php neben diesem Skript, per FTP); damit gibt es keine Grenze.

Das Fenster gleitet: Der nächste Test ist 5 Minuten nach dem ältesten der letzten 10 möglich, nicht erst nach 5 Minuten Pause.
Ein Beispiel: Tests um 14:30:00, :10, :20 … 14:31:30 (10 Tests) – der 11. um 14:32 wird bis 14:35:00 abgelehnt, dann ist
wieder einer möglich, der nächste um 14:35:10. Wer zehnmal hintereinander ein falsches Passwort tippt, wartet also höchstens ein
paar Minuten; ein Programm, das Passwörter durchprobiert, schafft 120 pro Stunde statt tausender pro Minute.

**Eine Adresse, und alle zusammen.** Eine IPv6-Adresse zählt nach ihrem Netz (`/64`, der Teil, den ein
Anbieter einem Anschluss gibt) – wer eines hat, kann 2^64 Adressen verwenden und bekäme sonst mit jeder 10 Tests. Und alle
Adressen zusammen haben höchstens **30 Tests innerhalb von 5 Minuten**, damit sich auch viele Adressen (ein Botnetz, ein
größeres IPv6-Netz) nicht aufsummieren:

```text
von                                      gezählt als              Grenze innerhalb von 5 Minuten
192.0.2.10                               192.0.2.10               10
2001:db8:1:2::1, 2001:db8:1:2:ffff::9    2001:db8:1:2::/64        10 zusammen
alle Adressen                            –                        30 zusammen
```

Wer die Grenze aller Adressen auslöst, sperrt die Tests ohne Code für ein paar Minuten – nicht die Installation: Mit dem
Zugangscode gibt es keine Grenze.

Wie gezählt wird: in der Datei `kasmin-setup-dbtests.php` neben dem Skript, wie die falschen Zugangscodes – eine PHP-Datei, die
im Browser nichts zeigt, mit einem kurzen Hash der Adresse (mit dem Zugangscode gesalzen; keine IP-Adresse im Klartext) und den
Zeiten der letzten 5 Minuten. Das Skript löscht sie nach der Installation mit sich selbst. Grenzen: Mit dem **Zugangscode** gibt
es keine Grenze (wer ihn hat, darf ohnehin installieren); Besuche hinter einer Adresse oder einem IPv6-Netz (ein Büro, eine
Schule) teilen sich die 10 Tests; wer die Datei per FTP löscht, setzt die Zählung zurück.

Warum: Der Code ist der einzige Schutz des Skripts. Mit ihm könnte eine fremde Person Kasmin in einen Ordner Ihres
Webspace entpacken, mit **ihrer eigenen** Datenbank – eine Installation, die sie steuert, unter der Adresse Ihrer
Organisation.

### Das Einmal-Token von /install

Zwischen dem Entpacken und dem Installieren gibt es die Konfiguration mit dem Datenbankzugang schon. Ohne Schutz könnte
jede Person, die in dieser Zeit die Adresse `/install` findet (Scanner suchen danach), die Organisation anlegen und sich
selbst zur ersten Administratorin oder zum ersten Administrator machen. Deshalb braucht `/install` ein
**Einmal-Token**:

| Wie Kasmin entpackt wurde | Wo das Token steht |
|---|---|
| Setup-Skript im Browser | übergibt das Skript selbst an `/install` (in einer POST-Anfrage an `/install/handover`, nie in einer Adresse – also weder im Zugriffsprotokoll des Webservers noch im Verlauf des Browsers oder in einem Referer); auch `KASMIN_INSTALL_TOKEN` in der Datei `.env` des Ordners von Kasmin (FTP) |
| Setup-Skript auf der Kommandozeile | die letzte Zeile seiner Ausgabe; auch in `.env` |
| ZIP von Hand hochgeladen, ohne das Skript | Kasmin schreibt beim ersten Aufruf von `/install` eines in `storage/app/private/install-token.txt` – lesen Sie es über FTP oder den Dateimanager Ihres Hostings |
| Docker | das Protokoll des Containers: `docker logs kasmin` zeigt `Not installed yet: open https://…/install?token=…`; oder setzen Sie die Variable `KASMIN_INSTALL_TOKEN` selbst |

Ohne Token zeigt `/install` eine Seite, die erklärt, wo es steht, mit einem Feld zum Eintippen (Antwort `403`; auch das Feld
wird per POST gesendet). Mit dem
richtigen Token öffnet sich das Formular; das Token gilt, bis die Installation fertig ist, danach ist `/install` für immer
geschlossen (es leitet nur noch auf die Startseite um), die Datei `install-token.txt` wird gelöscht und die Zeile
`KASMIN_INSTALL_TOKEN` aus der `.env` entfernt (jede andere Zeile der Datei bleibt, wie sie ist). Für all das ist keine Shell nötig.

### Mailserver

Schritt 5 des Assistenten, gleich unter *Einstellungen → Mail*:

- **Port neben dem Server**, anfangs 587 mit STARTTLS; ein Wechsel der Verschlüsselung setzt den üblichen Port (465, 587, 25),
  solange das Feld einen solchen enthält. Passt ein eingetippter Port nicht zur Verschlüsselung, sagt ein Hinweis welcher
  üblich wäre.
- **Verschlüsselung:** *STARTTLS* (meist Port 587, auch 25, nie zurück auf unverschlüsselt), *SSL/TLS* (meist Port 465) oder
  **keine Verschlüsselung** – nur für einen Mailserver auf demselben Rechner oder im internen Netz (z. B. Port 25 auf
  `localhost`), wo es kein Zertifikat zu prüfen gibt.
- **Vorschläge mit Herkunft** unter dem Feld: der **Mailserver der Domain** (MX-Eintrag der Domain der öffentlichen
  Adresse, sonst der übergeordneten Domain – `ferienlager.verein.or.at`, dann `verein.or.at`) und der **Name dieses Servers** (die
  Adressen des Servers im DNS rückwärts, PTR). Ein MX von Microsoft 365 (`*.mail.protection.outlook.com`) wird zu
  `smtp.office365.com`, einer von Google (`aspmx.l.google.com`, `*.google.com`) zu `smtp.gmail.com`, beide Port 587 mit
  STARTTLS. Vorgeschlagen werden nur Namen, die sich auflösen lassen; der erste füllt das Feld vor. Abgefragt werden nur die
  eigene Domain und die eigenen Adressen, nie ein eingetippter Name.
- Ein **Hinweis** „Verschlüsselung dringend empfohlen“, wenn *keine Verschlüsselung* für einen Server gewählt ist, der nicht
  dieser ist (nicht `localhost`, `127.0.0.1`, `::1`, und keine Adresse dieses Servers – auch ein eingetippter Name wird dafür
  aufgelöst; der MX der Domain zeigt oft auf denselben Server).
- **Absender zum Anklicken:** `kasmin@<domäne>`, `no-reply@<domäne>` und der Benutzername, wenn er eine Mailadresse ist; der
  Name „Organisation via Kasmin“.


Bei Kasmin melden Sie sich mit einem Link oder Code per Mail an – auch die erste Person mit Administrationsrechten, gleich nach
der Installation. Auf Webhosting braucht diese Mail den **Postausgangsserver (SMTP)** eines Postfachs; die Daten nennt Ihr
Hosting oder Mail-Anbieter (oft in der Hilfe für Mailprogramme). Deshalb fragt `/install` danach (optional
auch schon das Setup-Skript), **prüft ihn, bevor etwas installiert wird**, und speichert ihn als Mailkonto der
Installation – dasselbe wie unter *Verwaltung → E-Mail-Versand* ([Mail](../admin/mail.md#versand-mailkonto-und-absender)), das
Passwort verschlüsselt mit dem Schlüssel der Installation.

| Feld | Beispiel | Hinweis |
|---|---|---|
| Server (Host) | `smtp.example.org` | ein Hostname, ohne `https://` und ohne Port |
| Verschlüsselung | *STARTTLS, meist Port 587 (auch 25)*, *TLS (SSL), meist Port 465* oder *keine Verschlüsselung* | mit Verschlüsselung wird das Zertifikat geprüft, ohne Rückfall auf unverschlüsselt; *keine Verschlüsselung* nur für einen Mailserver des Hostings auf diesem Rechner oder in seinem internen Netz (sonst eine gelbe Warnung) |
| Port | `587` | anfangs 587; leer: 465 bei TLS, 587 bei STARTTLS, 25 ohne Verschlüsselung |
| Benutzername | `ferienlager@example.org` | oft die Mailadresse; leer, wenn der Server keine Anmeldung braucht |
| Passwort | | wird verschlüsselt gespeichert und nie zurückgeschickt |
| Absenderadresse | `ferienlager@example.org` | viele Server senden nur mit der Adresse des Postfachs |
| Absendername | `Beispiel-Ferienlager` | leer: der Name der Organisation |

**Die Prüfung.** *Prüfen* in Schritt 5 verbindet sich mit dem Server, meldet sich an und schickt – mit einer Adresse in *Testmail
senden an* – eine **Testmail**. Das dauert höchstens 25 Sekunden (5 für die Verbindung, 10 je Antwort), auch wenn ein Server
absichtlich langsam antwortet. Das Ergebnis steht bei den Knöpfen; die Seite lädt nicht neu, das Passwort bleibt im Feld.

Stimmt etwas nicht, sagt ein Satz, was zu tun ist; was der Server geantwortet hat, steht unter *Technische Details*:

| Meldung | Meist hilft |
|---|---|
| Den Server gibt es nicht | die Schreibweise |
| Keine Verbindung, keine Antwort auf dem Port | 587 mit STARTTLS oder 465 mit SSL/TLS; sonst sperrt das Hosting den Port |
| Port und Verschlüsselung passen nicht zusammen, kein STARTTLS | das andere Paar nehmen |
| Zertifikat gilt nicht für den Namen | der Name, den das Hosting für den Mailserver nennt |
| Benutzername oder Passwort stimmt nicht (535) | als Benutzername die ganze Adresse |
| Anbieter lässt die Anmeldung nicht zu | Microsoft 365: *SMTP AUTH* für das Postfach einschalten; Google: App-Passwort |
| Absender oder Empfänger abgelehnt | die Adresse des Postfachs als Absender; die Adresse der Testmail |
| Nimmt gerade nichts an (4xx) | einige Minuten warten |

Dieselbe Prüfung macht die *Testmail* unter *Administration → E-Mail-Versand*.

- Geprüfte Daten bleiben geprüft, auch nach *Zurück*; das Passwort-Feld darf dann leer bleiben. Wer ein Feld ändert, prüft neu.
- **Ohne Prüfung weiter:** *Weiter* mit ungeprüften Daten fragt einmal nach; nur, wenn Sie sicher sind, dass die Daten
  stimmen, z. B. wenn der Server den Webserver nicht hereinlässt, für andere aber funktioniert. Die Seite nach der Installation
  warnt dann, dass die Anmeldemail womöglich nicht ankommt.
- **Jetzt keinen Mailserver:** Die zweite Wahl installiert ohne. Auf Webhosting geht die Anmeldemail dann nirgendwohin – die
  Seite nach der Installation sagt das; siehe *Danach* unten.
- **Direkter Versand** (ohne SMTP, an den Mailserver jeder Empfängerin und jedes Empfängers) ist eine Einstellung unter
  *E-Mail-Versand*, nicht des Installers: Er lässt sich nicht verlässlich prüfen – ob solche Mails ankommen oder im Spam landen,
  entscheiden die empfangenden Server, und viele Hoster sperren den Port –, und die Mails mit Anmeldelinks brauchen immer SMTP.

**Aus dem Setup-Skript.** Haben Sie den Mailserver in `kasmin-setup.php` eingetragen, hat es ihn schon geprüft (Anmeldung und
Testmail, vor dem Herunterladen) und als `KASMIN_MAIL_HOST`, `KASMIN_MAIL_PORT`, `KASMIN_MAIL_ENCRYPTION`,
`KASMIN_MAIL_USERNAME`, `KASMIN_MAIL_PASSWORD`, `KASMIN_MAIL_FROM_ADDRESS`, `KASMIN_MAIL_FROM_NAME` und `KASMIN_ADMIN_EMAIL`
in `.env` geschrieben. `/install` füllt seine Felder damit (das Passwort nur als *vorhanden*: Feld leer lassen, um es zu
verwenden), prüft noch einmal und entfernt die Zeilen nach der Installation aus `.env` – ab dann zählt nur die Datenbank. Ein
Passwort, das `.env` nicht halten kann (Zeilenumbrüche, `true`, `false`, `empty`, `null`, ein Wert in Anführungszeichen),
lehnt das Skript ab, mit dem Hinweis, den Mailserver stattdessen in `/install` einzutragen, wo jedes Zeichen möglich ist.

**Danach.** Nach der ersten Anmeldung ändert *Verwaltung → E-Mail-Versand* alles (auch IMAP, Grenzen, DKIM). Kann sich noch
niemand anmelden:

- *Kein Mailserver* wurde gewählt: Tragen Sie ihn per FTP in die Datei `.env` im Ordner von Kasmin ein – er gilt, solange in
  der Datenbank kein Mailkonto gespeichert ist:

  ```ini
  MAIL_MAILER=smtp
  MAIL_SCHEME=smtps
  MAIL_HOST=smtp.example.org
  MAIL_PORT=465
  MAIL_USERNAME=ferienlager@example.org
  MAIL_PASSWORD="das Passwort"
  MAIL_FROM_ADDRESS=ferienlager@example.org
  MAIL_FROM_NAME="Beispiel-Ferienlager"
  ```

  Für STARTTLS auf Port 587: `MAIL_SCHEME=smtp` und `MAIL_PORT=587`. Fordern Sie dann den Anmeldelink erneut an und tragen Sie
  den Mailserver nach der Anmeldung unter *E-Mail-Versand* ein (die Zeilen in `.env` braucht es dann nicht mehr).
- Der Mailserver wurde *ohne Prüfung* gespeichert und ist falsch: siehe den nächsten Abschnitt.

<a id="ein-ohne-prüfung-gespeicherter-mailserver-ist-falsch"></a>
**Ein ohne Prüfung gespeicherter Mailserver ist falsch – der Ausweg.** Der Anmeldelink kommt nicht an, und niemand kann sich
anmelden, um ihn unter *E-Mail-Versand* zu korrigieren. (Wer nach der Installation noch angemeldet ist, korrigiert ihn einfach dort.) Das gespeicherte Mailkonto zählt **vor** `.env`, Zeilen in `.env` allein
ändern also nichts. Drei Wege, vom kleinsten an:

1. **In der Datenbank korrigieren** – in der Datenbank-Verwaltung Ihres Hostings (meist **phpMyAdmin**; der Zugang steht im
   Kundenbereich des Hostings, mit dem Datenbank-Benutzer aus `.env`). Tabelle **`mail_accounts`** (nach der Installation eine
   Zeile):

   | Spalte | Wert |
   |---|---|
   | `smtp_host` | der Mailserver, z. B. `smtp.example.org` |
   | `smtp_port` | `465` (SSL/TLS) oder `587` (STARTTLS) |
   | `smtp_encryption` | `ssl` für 465, `tls` für 587 – sonst nichts |
   | `smtp_username` | der Benutzername des Postfachs, meist seine Adresse |

   Die Absenderadresse steht in der Tabelle **`sender_profiles`**, Spalte `from_address` (bei *Sender address rejected*: die
   Adresse des Postfachs). Fordern Sie danach auf der Anmeldeseite den Anmeldelink erneut an: Eine fehlgeschlagene Mail wird
   höchstens 5-mal versucht (nach 2, 4, 8 und 16 Minuten), und ihr Link kann bis dahin abgelaufen sein.
2. **Das Passwort ist falsch** (*535 Authentication failed*): Es ist **verschlüsselt** gespeichert (Spalte `smtp_password`, mit dem
   Schlüssel aus `.env`) und lässt sich in phpMyAdmin nicht eintippen. Löschen Sie zuerst die Zeile von `sender_profiles` und danach
   die von `mail_accounts` (in dieser Reihenfolge: ein Absender gehört zu einem Konto), tragen Sie die Zeilen in `.env` wie oben mit
   dem richtigen Passwort ein und fordern Sie den Anmeldelink erneut an. Kasmin verschickt dann mit `.env`; tragen Sie nach der
   Anmeldung den Mailserver unter *E-Mail-Versand* ein (mit seiner Prüfung) und entfernen Sie die Zeilen aus `.env`.
3. **Mit dem Setup-Skript neu installieren** – nur gleich nach der Installation, solange noch nichts gespeichert ist: Das Skript
   entpackt nur in einen **leeren** Ordner, und `/install` installiert nur in eine **leere** Datenbank. Löschen Sie per FTP alle
   Dateien im Ordner von Kasmin und alle Tabellen von Kasmin in seiner Datenbank (phpMyAdmin: die Tabellen auswählen → *Löschen*;
   in einer mit anderen Anwendungen geteilten Datenbank **nur die mit dem Präfix von Kasmin**, z. B. `kasmin_…` – nie die Tabellen
   der anderen, siehe [Datenbank](../admin/database.md)), laden Sie
   `kasmin-setup.php` erneut hoch und tragen Sie dort den Mailserver ein – das Skript prüft ihn (Anmeldung und Testmail), bevor es
   etwas herunterlädt.

```text
Anmeldelink kommt nicht an ──► Mailserver „ohne Prüfung“ gespeichert
   ├─ Server, Port, Verschlüsselung, Benutzer oder Absender falsch ──► phpMyAdmin: mail_accounts / sender_profiles ──► Link erneut anfordern
   ├─ Passwort falsch ──► sender_profiles, dann mail_accounts löschen ──► Zeilen in .env ──► Link erneut anfordern
   └─ noch nichts gespeichert ──► leerer Ordner + leere Datenbank ──► kasmin-setup.php erneut (prüft den Mailserver)
```

Mit einer Kommandozeile (z. B. im [Container](../admin/docker.md)) gibt `php artisan kasmin:login-link admin@example.org` einen
Anmeldelink ohne Mail aus, und der Mailserver wird nach der Anmeldung unter *E-Mail-Versand* korrigiert.

## Mit Docker

Das Image beruht auf Alpine Linux (derzeit 3.24) mit Apache und PHP 8.5 und ist so klein wie möglich; jeder Build
installiert alle verfügbaren Sicherheitsupdates. `bash` und `vim` sind für die Wartung enthalten (`docker exec -it <container> bash`).

Images: `ghcr.io/kasmin-org/kasmin:<version>` (und `latest` für die neueste Version; `<branch>` (für
Feature-Branches aus ihrem Pull-Request; `branch-<branch>`, wenn der Name des Branches auch ein Tag eines Release-Images ist,
z. B. `latest`) und `sha-<commit>` (Commits von `develop` und `main`) für Test-Builds). Alles lässt sich mit Umgebungsvariablen einstellen, auch das Zertifikat: siehe [Docker](../admin/docker.md).

## Auf der Kommandozeile

```sh
php kasmin-setup.php --target=/srv/kasmin --db-host=localhost --db-name=kasmin --db-user=kasmin --db-password=…
cd /srv/kasmin && php artisan kasmin:install
```

Der Zielordner muss leer sein oder darf noch nicht bestehen. Richten Sie die Domain auf ihn (seine `.htaccess` gibt jede
Anfrage an `public/` weiter) oder, bei nginx, auf seinen Unterordner `public/`
([warum](../admin/installation-problems.md#server-die-htaccess-nicht-beachten-nginx)). Auf der Kommandozeile ist kein Zugangscode
nötig: Wer sie ausführen kann, hat den Webspace ohnehin. `--db-host` nimmt auch einen Unix-Socket als Pfad
(`--db-host=/run/mysqld/mysqld.sock`; in `.env` als `DB_SOCKET` geschrieben). `--db-prefix` legt den
[Präfix der Tabellen](../admin/database.md) fest (`kasmin_`, wenn die Option fehlt, `--db-prefix=` für keinen); eine Datenbank mit
Tabellen wird trotzdem verwendet, mit einem Hinweis, der sie auflistet. `kasmin:install` listet sie ebenfalls auf und
bricht ab, wenn eine Tabelle, die es anlegen will, schon besteht.

`kasmin:install` fragt nach der [Vorlage](#vorlagen) (`--template=club`, `children`, `camp` oder `none` ohne Frage; ein Skript ohne
Terminal bekommt das Ferienlager), nach der [Buchhaltung](#buchhaltung) (`--accounting`, `--budgets`, `--cost-centers`, `--funds` mit
`yes` oder `no` ohne Fragen), nach dem [Mailserver](#mailserver) (`--smtp-host`, `--smtp-port`, `--smtp-encryption=ssl|tls`,
`--smtp-username`, `--smtp-password`, `--mail-from`, `--mail-from-name`; geprüft wie in `/install` – eine fehlgeschlagene
Prüfung hält ein Skript an und bietet im Terminal an, die Daten zu korrigieren, sie ohne Prüfung zu speichern oder ohne
weiterzumachen; `--skip-mail-test` speichert sie ungeprüft, `--no-mail` installiert ohne Mailserver; ein Skript ohne Terminal
und ohne `--smtp-host` installiert ohne, mit einer Warnung), zeigt den Haftungsausschluss und fragt nach der Bestätigung; `--accept-disclaimer` bestätigt
ihn ohne Frage (für Skripte). Ein Skript ohne Terminal, das die Option nicht mitgibt, installiert trotzdem, und eine
Administratorin oder ein Administrator bestätigt den Haftungsausschluss auf der Systemseite (*Über Kasmin*).

Das Setup-Skript nimmt den Mailserver mit denselben Optionen und `--admin-email` (die Adresse der Testmail) und schreibt ihn
für `/install` und `kasmin:install` in `.env` (beide übernehmen ihn von dort).

`php kasmin-setup.php --list` zeigt die Versionen, `--list-branches` die Entwicklungs-Builds (derzeit keine),
`--release=v0.1.0` oder `--branch=<branch>` wählt eine aus, `--source=file.zip` installiert ein lokales Paket (das verwenden die CI-Tests). Ein
lokales Paket braucht seine Prüfsumme: die Datei `file.zip.sha256` daneben oder `--sha256=` mit einer Datei, einer
`https://`-Adresse oder der Prüfsumme selbst (64 Hexadezimalzeichen) – ohne sie lehnt das Skript es ab. Die Ausgabe endet
mit der Adresse von `/install` samt [Einmal-Token](#das-einmal-token-von-install); `kasmin:install` auf der Kommandozeile
braucht kein Token.

### Die Signatur des Pakets

Die Releases von Kasmin sind signiert (minisign, Ed25519), und im Setup-Skript steckt der öffentliche Schlüssel des Projekts.
Sobald es einen hat, prüft es nach der Prüfsumme die Signatur (`kasmin-v1.2.0.zip.minisig`): Ein Paket, das nach dem
Signieren verändert wurde, die Signatur einer anderen Version oder eine Signatur mit einem unbekannten Schlüssel werden mit
*Signatur ungültig – …* abgelehnt, und es wird nichts installiert. Die Prüfsumme findet einen beschädigten Download; die
Signatur stellt sicher, dass das Paket unverändert vom Kasmin-Projekt stammt, auch wenn jemand Dateien eines Releases auf
GitHub ausgetauscht hat. Mehr: [Kasmin aktualisieren → Signatur der Pakete](../admin/upgrading.md#signatur-der-pakete).

- Die Prüfung braucht die PHP-Erweiterung **sodium** (seit PHP 7.2 Teil jedes PHP; manche Hostings schalten sie ab). Die
  Liste der Voraussetzungen des Skripts nennt sie; ohne sie wird nichts installiert – bitten Sie Ihr Hosting, sie
  einzuschalten.
- **Ältere Versionen** wurden veröffentlicht, bevor die Releases signiert wurden. Das Formular markiert sie mit *nicht
  signiert* und installiert eine davon nur, wenn Sie *Eine Version ohne Signatur trotzdem installieren* ankreuzen; auf der
  Kommandozeile `--allow-unsigned`. Ein neueres stabiles Release ohne Signatur wird nie installiert – seine Signatur könnte
  entfernt worden sein.
- **Entwicklungs-Builds und Vorabversionen sind nicht signiert**: Nur stabile Releases (`v1.2.0`, von `main`)
  sind es. Ein Entwicklungs-Build (*Entwicklungsmodus*, `--branch=<branch>`) und Vorabversionen
(`v1.3.0-rc.1`) sind für Tests; das Skript installiert einen
  Entwicklungs-Build nur mit demselben Kästchen oder `--allow-unsigned`, nach einer Warnung – nur mit der Prüfsumme geprüft. Vorabversionen stehen gar nicht in seiner Liste (nur Tags `vX.Y.Z`, auch wenn einem
  Release auf GitHub die Markierung als Vorabversion fehlt); zum Testen laden Sie ZIP und `.sha256` herunter und installieren
  sie als lokales Paket mit `--source=… --allow-unsigned`. Warum: Sie enthalten Code, den noch kein Pull Request auf `main` getestet hat, und eine Signatur würde
  für ihn bürgen wie für ein Release. Verwenden Sie sie nie für die Daten Ihrer Organisation.

  ```text
  gewählte Version          signiert  ohne Kästchen / --allow-unsigned          mit
  v1.2.0 (stabil)           ja        nach Prüfung der Signatur installiert     ebenso (die Signatur wird weiter geprüft)
  dev-<branch>              nein      abgelehnt: „Das Paket hat keine Signatur“ installiert, Warnung, nur Prüfsumme
  v1.3.0-rc.1               nein      nicht in der Liste („Release not found“)  nur als lokales Paket (--source)
  ```

- **Ein lokales Paket** (`--source=file.zip`) braucht ebenfalls seine Signatur: die Datei `file.zip.minisig` daneben oder
  `--signature=` mit einer Datei oder einer `https://`-Adresse. Die Signatur muss das Paket mit dem Namen nennen, den es hat:
  Behalten Sie den Namen des Downloads (`kasmin-v1.2.0.zip`) – ein umbenanntes Paket wird mit *the signature belongs
  to another package* abgelehnt, damit das signierte Paket einer älteren Version nicht als neuere durchgeht. Ein selbst
  gebautes Paket hat keine: `--allow-unsigned` installiert es mit einer Warnung (das macht die CI).
- Ein Setup-Skript von vor dem ersten signierten Release hat keinen Schlüssel und prüft nur die Prüfsumme. Laden Sie das
  aktuelle Skript herunter (Schritt 3), um die Prüfung zu haben.

### Das Setup-Skript prüfen (optional)

Im Setup-Skript steckt der öffentliche Schlüssel, mit dem es das Paket prüft – es ist der Vertrauensanker der Installation. An jedem stabilen Release auf GitHub hängt das Skript dieser Version, **signiert** wie das Paket: `kasmin-setup.php` und
`kasmin-setup.php.minisig`. Wer eine Kommandozeile hat, kann es **vor dem Hochladen** prüfen, mit
[minisign](https://jedisct1.github.io/minisign/) und dem öffentlichen Schlüssel des Projekts aus
[Signing releases](../../development/signing.md#the-set-up-script-is-signed-too-101b):

```sh
# beide Dateien aus demselben Release, z. B. v1.2.0, in einem Ordner
minisign -Vm kasmin-setup.php -P <öffentlicher Schlüssel des Projekts>
# Signature and comment signature verified
# Trusted comment: timestamp:1767711627 file:kasmin-setup.php tag:v1.2.0
```

Laden Sie es nur hoch, wenn minisign *verified* meldet und der Trusted Comment `file:kasmin-setup.php` und das Release nennt,
das Sie heruntergeladen haben. Wogegen das schützt: ein Skript, das auf dem Weg zu Ihnen oder auf einer Website, die es
anbietet, verändert wurde – ein solches Skript könnte einen fremden Schlüssel enthalten und dann dessen Paket annehmen.

**Die Prüfung ist optional.** Ohne Kommandozeile (die meisten Kundinnen und Kunden eines Webhostings) lassen Sie sie weg: Laden
Sie das Skript über HTTPS aus dem Release auf GitHub (oder aus dem Repository) – es prüft das **Paket** in jedem Fall mit seinem
eingebauten Schlüssel. Die Seite des Skripts zeigt nichts über seine eigene Signatur; ein Skript kann sich nicht selbst prüfen.

Upgrades: siehe [upgrading.md](../admin/upgrading.md).

## Vorlagen

Kasmin ist eine Vereinsverwaltung mit Schwerpunkt Veranstaltungen; Ferienlager für Kinder und Jugendliche sind seine Stärke. Schritt 7
fragt, **womit Sie beginnen möchten**. Jede Vorlage enthält alles der vorigen:

| | Verein (`club`) | dazu: Verein mit Kindern (`children`) | dazu: Ferienlager (`camp`) |
|---|---|---|---|
| Kinder und Erziehungsberechtigte | **aus** ([Schalter](../admin/families.md#schalter-kinder-und-erziehungsberechtigte-verwenden)) | an | an |
| Personenformulare | – | *Sicherheitsblatt*, kurz: Krankenversicherung, Ernährung, Unverträglichkeiten, Allergien, Medikamente, medizinische Bedürfnisse, Fotos, Sonstiges – für Kinder, mit seinen vier Mailvorlagen | darin auch Impfungen, Mitversicherung und Schwimmen; für alle bis 15 |
| Stammdatenfelder | *Mitgliedsnummer* (`M-0001`, mit der ersten unbefristeten Mitgliedschaft, im Portal sichtbar) und *Eintrittsdatum* ([trägt sich mit dieser Mitgliedschaft ein](../admin/person-fields.md#ein-datum-aus-der-ersten-mitgliedschaft-eintrittsdatum); bei der Person, die Kasmin installiert, der Tag der Installation) | – | – |
| Mitgliedsarten | Ordentliches Mitglied, Unterstützendes Mitglied, Ehrenmitglied, Ehemaliges Mitglied | Kind (außerordentliches Mitglied) | Nachwuchs-Betreuung |
| Veranstaltungsvorlagen | Veranstaltung mit Anmeldung (Rollen *Teilnahme* und *Team*, Preis); Treffen (gratis); Generalversammlung (Rolle *Mitglied*) | Veranstaltung für Kinder (Rollen *Kind* und *Team*, ohne Altersgrenzen, ein Preis) | Ferienlager (Rollen *Kind* 8–13, *Nachwuchs-Betreuung* 14–15 und *Team* ab 16, Anzahlung und Restbetrag, gestaffelter Geschwisterrabatt) |
| Automationen (alle ausgeschaltet) | die Standard-Automationen | – | – |

**Immer** angelegt, auch *Ohne Standardinhalte* (`none`): die Rollen der Verwaltung (*Administration*, *Vorstand*, *Finanzen*, *Leitung*,
*Team* …), der Kontenplan, die Vorlagen für Rechnungen und Briefe und das Registrierungsformular. Die Demo-Daten sind immer ein
Ferienlager.

Die **Krankenversicherungen** zur Auswahl und das Format der Versicherungsnummer richten sich nach dem Land der Organisation (Österreich,
Deutschland, Schweiz); bei jedem anderen Land sind es Textfelder.

**Alles lässt sich später ändern** – die Vorlage ist kein Modus, alles, was sie anlegt, ist eine normale Einstellung oder ein normaler
Datensatz:

- *Nachträglich anlegen:* *Administration → Globale Einstellungen → Kinder und Erziehungsberechtigte verwenden* einschalten, dann darunter
  **Kinder-Inhalte anlegen** oder **Ferienlager-Inhalte anlegen**. Beide legen nur an, was noch fehlt, nie doppelt. Bestehendes bleibt, wie
  es ist: Ein Sicherheitsblatt, das schon ausgefüllt wurde, bekommt die fehlenden Fragen dazu und behält alle Antworten; gefragt
  wird danach bei der nächsten Bestätigung.
- *Ohne Kinder weiter:* *Kinder und Erziehungsberechtigte verwenden* aus (nur, solange niemand eine laufende
  erziehungsberechtigte Person hat); Veranstaltungsvorlagen, Formulare und Mitgliedsarten lassen sich umbenennen oder löschen.

Die Vorlage wird mit der Installation gespeichert (`installed_template`, `KASMIN_TEMPLATE` in einem [Container](../admin/docker.md)).

## Buchhaltung

Die Installer fragen, ob Kasmin die Bücher führt und was von der Buchhaltung verwendet wird:

| Frage | Standard | Aus bedeutet | Später |
|---|---|---|---|
| **Buchhaltung verwenden?** | ja | Kasmin stellt nur Rechnungen: Rechnungen, Zahlungen, Rückzahlungen; keine Perioden, Buchungen, Auslagen, Berichte ([Details](../admin/accounting.md#buchhaltung-verwenden--oder-nur-rechnungen)) | *Finanzen → Einstellungen → Buchhaltung* |
| **Budgets** (nur mit Buchhaltung) | aus | kein Budget-Dialog, kein Bericht *Budget (Plan und Ist)*, keine Budget-Spalten ([Details](../admin/accounting.md#budgets-verwenden)) | *Finanzen → Einstellungen → Buchhaltung* |
| **Kostenstellen** (nur mit Buchhaltung) | aus | alles wird auf die Standard-Kostenstelle gebucht, das Feld ist ausgeblendet ([Details](../admin/accounting.md#kostenstellen)) | *Finanzen → Einstellungen → Buchhaltung* |
| **Fonds** (nur mit Kostenstellen) | aus | alle Ergebnisse gehen in den Allgemeinen Fonds ([Details](../admin/accounting.md#fonds)) | *Finanzen → Einstellungen → Buchhaltung* |

```text
 Buchhaltung verwenden? ── nein ──► nur Rechnungen (Budgets, Kostenstellen und Fonds bleiben aus)
        │ ja
        ▼
 [ ] Budgets   [ ] Kostenstellen   [ ] Fonds  (Fonds brauchen Kostenstellen)
```

Ohne Buchhaltung zählen die drei Häkchen nicht, egal was angekreuzt ist. Fonds ohne Kostenstellen werden mit einer klaren Meldung
abgelehnt, es wird nichts installiert. Nichts davon ist endgültig – jede Antwort ist eine normale Einstellung:

- Die Buchhaltung lässt sich jederzeit einschalten; **ausschalten** nur, solange nichts gebucht ist.
- Budgets lassen sich jederzeit ein- und ausschalten; eingegebene Budgets bleiben gespeichert, solange sie aus sind.
- Kostenstellen lassen sich nur mit einer Kostenstelle, die ihr Ergebnis trägt, und ohne Fonds ausschalten; Fonds nur mit dem
  Allgemeinen Fonds allein.

Auf der Kommandozeile kommen dieselben Fragen (`yes`/`no`); die Optionen beantworten sie für Skripte:

```sh
php artisan kasmin:install --organisation="Beispiel-Ferienlager" --locale=de --template=camp \
    --accounting=yes --budgets=yes --cost-centers=yes --funds=no --admin-name="Alex Beispiel" --admin-email=admin@example.org
```

Ein Skript **ohne Terminal**, das sie weglässt, bekommt die Standards – Buchhaltung ein, Budgets, Kostenstellen und Fonds aus –, so wie
Kasmin bisher installiert wurde. In einem [Container](../admin/docker.md) beantworten die Variablen `KASMIN_ACCOUNTING`, `KASMIN_BUDGETS`,
`KASMIN_COST_CENTERS` und `KASMIN_FUNDS` (`true`/`false`) die Fragen.

## Haftungsausschluss

> Kasmin ist freie Software unter der GNU Affero General Public License v3.0 (AGPL-3.0): Alle dürfen Kasmin nach den
> Bedingungen dieser Lizenz verwenden, ändern und weitergeben. Kasmin wird so bereitgestellt, wie es ist, ohne jede
> Gewährleistung (Abschnitte 15 und 16 der AGPL). Es besteht kein Anspruch auf Support, Ersatz, Schadenersatz,
> Gewährleistung oder Garantie – weder gegenüber den Entwickler:innen noch gegenüber allen, die an Kasmin mitwirken. Die
> Nutzung erfolgt auf eigene Gefahr, auch bei Datenverlust. Regelmäßige Backups, die außerhalb des Servers aufbewahrt
> werden, und die sichere Aufbewahrung des Schlüssels der Installation sind Sache der Betreiber:innen. Was gesetzlich
> nicht ausgeschlossen werden kann (z. B. die Haftung für Vorsatz oder grobe Fahrlässigkeit), bleibt unberührt.

Wo er steht: hier, im [README](https://github.com/kasmin-org/kasmin#disclaimer), im Einrichtungsskript, im Web-Installer
(vor dem Installieren bestätigt; die Bestätigung wird mit der Installation gespeichert) und in der Verwaltung unter
*Administration → System → Systemstatus → Über Kasmin*, wo auch steht, wer ihn wann bestätigt hat (siehe
[System](../admin/system.md#über-kasmin-und-der-haftungsausschluss)). Die Lizenz schließt Gewährleistung und Haftung schon aus,
soweit das Gesetz es erlaubt; dieser Text sagt es noch einmal deutlich. Er ist keine Rechtsberatung – wer Sicherheit
braucht, lässt ihn juristisch prüfen.

Was der Betrieb von Kasmin praktisch bedeutet: das [Backup außerhalb des Servers](../admin/upgrading.md#eine-kopie-außerhalb-des-servers)
einrichten, [den Schlüssel sichern](../admin/system.md#schlüssel-sichern), PHP und Kasmin aktuell halten und einmal eine
Wiederherstellung ausprobieren.
