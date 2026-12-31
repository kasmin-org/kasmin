# Voraussetzungen und Hosting

Diese Seite sagt, was ein Server für Kasmin bieten muss, warum die Grenzen reichen und wie Sie hinter einem Reverse-Proxy
oder Cloudflare arbeiten. Die Schritte der Installation stehen unter [Webspace Schritt für Schritt](../web-hosting.md).
*Administration → Systemstatus* prüft jeden Punkt auf Ihrem Server.

Mindestens: PHP 8.3 (auch 8.4 und 8.5), 128 MB `memory_limit` (empfohlen 256 MB), 30 Sekunden je Anfrage, MariaDB 10.11 oder MySQL 8.4 mit InnoDB, ein
Cronjob alle 5 Minuten ([Cronjob](../cron.md)), JavaScript im Browser der Verwaltung.

## Warum 128 MB und 30 Sekunden reichen

Die kleinsten Pakete üblicher Webhoster geben PHP 128 MB und 30 Sekunden je Anfrage. Kasmin ist für diesen Fall gebaut: Der
CI-Job *Webhoster limits* führt jeden schweren Vorgang mit diesen Grenzen aus und schlägt fehl, wenn einer mehr braucht. Gemessen auf dem
Testrechner (Spitze des ganzen Testprozesses; eine echte Anfrage braucht weniger). Beispiele: ein Block Briefe-PDF (40 Briefe samt Rechnungen) 9 s und 62 MB, ein Import von 2.000 Personen 6 Anfragen zu etwa 23 s und 46 MB.

### Wie viele Teilnehmende in 128 MB passen

Die PDF-Listen einer Veranstaltung entstehen in einer Anfrage; ihr Speicher wächst mit etwa 0,13 MB je Person. Gemessen: 400 Teilnehmende
brauchen 82 MB (Teilnehmendenliste) bzw. 52 MB (Anwesenheitsliste), 700 brauchen 120 bzw. 65 MB, bei 800 scheitert die Teilnehmendenliste in
128 MB. Mit 128 MB gehen die Listen also bis etwa 650 Teilnehmende, mit 256 MB bis etwa doppelt so viele; darüber wählen Sie weniger Spalten
oder exportieren als XLSX oder CSV.

### 256 MB als Reserve: public/.user.ini

`public/.user.ini` enthält `memory_limit = 256M`. Hoster mit FastCGI oder PHP-FPM lesen sie (PHP merkt sich den Wert bis zu 5 Minuten). Wirkt sie nicht (`mod_php`, ein fester
Wert des Hosters), fehlt nichts: Jede Funktion arbeitet mit 128 MB. Jedes Update ersetzt die Datei.

## Lange Aufgaben arbeiten in Blöcken

Eine lange Aufgabe arbeitet höchstens 20 Sekunden und macht mit der nächsten Anfrage oder dem nächsten Lauf des Cronjobs weiter; im Cronjob teilen sich alle Aufgaben das
[gemessene Budget](../cron.md#wie-kasmin-das-budget-misst). Die Blöcke: Import von Personen 25 Zeilen je Transaktion (etwa 400 je Anfrage), Nummern eines automatischen Feldes 100 Personen, Briefe-PDF und Etiketten 40
Briefe, Mappe der Veranstaltung 30 Kinder (am Ende zu einer Datei zusammengefügt). Ein Bankimport hört nach einer Zeile auf, wenn die Zeit um ist:
dieselbe Datei erneut hochladen.

Mit offener Seite fragt die Seite selbst nach dem nächsten Block, sonst macht ihn der Cronjob.

## JavaScript

Die Verwaltung braucht JavaScript. Portal und öffentliche Formulare gehen größtenteils ohne; nur Selbstregistrierung und Formulare mit E-Mail-Feld rechnen eine kleine
Aufgabe gegen Spam (Proof of Work; `KASMIN_PROOF_OF_WORK=false` schaltet sie ab).

## Was der Server bieten muss

- PHP 8.3 oder neuer; bei 8.3 den JIT von OPcache aus lassen (`opcache.jit=off`, fast überall so), sonst kann PHP abstürzen ([Fehler von PHP](https://github.com/php/php-src/issues/26124), ab 8.4 behoben).
- MariaDB 10.11 / MySQL 8.4 mit InnoDB ([Datenbank-Versionen](#datenbank-versionen), [InnoDB](database.md#innodb-die-speicher-engine-der-tabellen)). Eine eigene Datenbank ist besser, eine geteilte geht mit Präfix ([Datenbank](database.md)).
- Die Zeitzone von Server und Datenbank ist gleichgültig: Kasmin rechnet in UTC.
- Beschreibbar: `storage/` und `bootstrap/cache/`.
- Erweiterungen: `pdo_mysql`, `intl`, `mbstring`, `openssl`, `zip`, `gd`, `bcmath`, `fileinfo`, `xml`, `dom`, `xmlreader`, `iconv`, `zlib`, `tokenizer`, `ctype`, `json`.

Empfohlen, Kasmin läuft auch ohne:

- `curl`: ohne sie gehen Versionssuche, Sicherung außerhalb des Servers und Webhooks womöglich nicht.
- `sodium`: ohne sie prüft Kasmin keine Signaturen und installiert keine Updates ([Signatur](signature.md)); der Schlüssel der Installation lässt sich nicht als Datei laden.
- `proc_open()`: Der Cronjob führt die Aufgaben nacheinander im Aufruf selbst aus. `set_time_limit()`, `dns_get_record()`: ohne sie stoßen lange Vorgänge an die Zeitgrenze, und Kasmin kann keinen Mailserver vorschlagen.

*Administration → Systemstatus → PHP-Konfiguration (phpinfo)* zeigt Ihrem Hoster, was installiert ist; nur Administrator:innen sehen es.

## Hosting ohne Kommandozeile

Viele Pakete haben kein SSH und führen Cronjobs nur als Webaufruf aus. Dafür gibt es HTTP-Adressen. Nur HTTPS.

- `GET` oder `POST /system/cron` führt aus, was fällig ist ([Cronjob](../cron.md)). Die Adresse braucht kein Token. Über sie startet höchstens einmal in der Minute ein Durchgang (50 Sekunden von Start zu Start,
  damit ein Cronjob jede Minute keinen Aufruf verliert) und keiner, solange einer noch arbeitet; jeder andere Aufruf endet sofort mit `{"ok":true}`. Mit `KASMIN_HOOK_TOKEN` nennt die Antwort auch die Aufgaben
  und das Zeitbudget. Für die Kommandozeile gilt diese Grenze nicht; lief dort in den letzten 10 Minuten ein Cronjob, tut die Adresse nichts. Zeitbudget und Messung werden für beide getrennt geführt.

Die Hooks für Deployments sind ohne `KASMIN_HOOK_TOKEN` in `.env` abgeschaltet (mindestens 32 zufällige Zeichen); senden Sie es als `Authorization: Bearer <Token>` (oder `?token=<Token>`). Ein falsches Token ergibt
„404 Not Found“.

- `POST /system/hooks/upgrade` führt `kasmin:upgrade` mit Sicherung aus, nach dem Hochladen einer neuen Version.
- `POST /system/hooks/update` lädt, prüft und installiert eine Version (`version=1.2.3`, sonst die neueste; nicht in Docker). Die JSON-Antwort enthält `finish`, die
  Adresse, die danach die Datenbank aktualisiert; `updated: false` heißt: nichts Neueres.

### Datenbank-Versionen

Unterstützt sind MariaDB ab 10.11 und MySQL ab 8.4: die ältesten Versionen mit Sicherheitsupdates und die ältesten, gegen die die CI läuft. Ältere
MariaDB (vor 10.10) ändern ohne die Option `explicit_defaults_for_timestamp` Zeitspalten bei jeder Änderung einer Zeile von selbst – Wartelisten geraten
durcheinander, Anmeldelinks laufen ab. Kasmin setzt die Option auf jeder Verbindung selbst, ebenso `innodb_snapshot_isolation = OFF` (MariaDB ab
11.6.2); der Datenbankbenutzer braucht dafür kein Recht.

Eine neue Installation auf einem älteren Server lehnen Setup-Skript, `/install` und `kasmin:install` ab. Eine bestehende läuft weiter, mit rotem Fehler im Systemstatus,
Benachrichtigung der Administrator:innen und angehaltenen Updates; die Update-Seite zeigt einen Text zum Weiterleiten an das Hosting.

## Der Ordner der Domain (public/)

Der Webserver darf nur `public/` ausliefern; daneben liegen `.env` (Schlüssel, Datenbankpasswort), `storage/`, `vendor/` und der Code. Auf Apache und LiteSpeed zeigt die Domain auf den
Ordner von Kasmin, und seine `.htaccess` gibt jede Anfrage intern an `public/` weiter (in keiner Adresse steht `/public`):

Der Ordner von Kasmin enthält `.htaccess`, `.env`, `storage/`, `vendor/`, `app/` … und `public/index.php`; nur `public/` wird ausgeliefert.

- Die Domain stattdessen auf `public/` zu richten geht genauso (gleiche Adressen, `APP_URL` ohne `/public`; so installieren und danach den Ordner
  umstellen); auf nginx ist es der einzige Weg.
- `kasmin/.htaccess` verweigert versteckte Dateien und alles ohne `mod_rewrite`, reicht `.well-known/` unverändert aus. Eine vorhandene `.htaccess` des Hosters (z. B. die PHP-Version) behält das Setup-Skript unter den Regeln von Kasmin; ihre `Rewrite…`-Zeilen werden Kommentare.
- LiteSpeed liest `.htaccess` wie Apache; OpenLiteSpeed nur Rewrite-Regeln und nur mit *Auto Load from .htaccess* (sonst werden `.env` und `storage/`
  ausgeliefert: Domain auf `public/`). nginx und Apache mit `AllowOverride None` ignorieren `.htaccess`:
  [Konfiguration für nginx](../troubleshooting.md#server-die-htaccess-nicht-beachten-nginx).

**Der Systemstatus prüft es** (*Dateien außerhalb von public/*): Etwa stündlich ruft Kasmin seine eigene Adresse nach `/.env`, `/composer.json`,
`/vendor/composer/installed.json` und einer Testdatei in `storage/` ab. Kommt eine zurück, zeigt er einen Fehler und benachrichtigt die
Administrator:innen: Domain auf `public/` stellen und, weil `.env` gelesen worden sein kann, das Datenbankpasswort ändern. Im Docker-Image und
für `localhost` entfällt die Prüfung.

<a id="reverse-proxy"></a>

## Reverse-Proxys und Cloudflare

Ein Reverse-Proxy (nginx, Apache, Caddy, Traefik, HAProxy, ein Frontserver des Hosters, Cloudflare) reicht die Anfragen an Kasmin weiter; Kasmin sieht dann jede
Verbindung vom Proxy kommen. Ohne Einstellung gelten die Grenzen je Adresse (Anmeldecodes, öffentliche Formulare, REST-API ohne Token) für alle gemeinsam, und
Audit-Protokoll und Sitzungen zeigen die Adresse des Proxys. Der Proxy meldet die echten Werte in Kopfzeilen; Kasmin glaubt ihnen nur, wenn die Verbindung
von einer Adresse des Proxys kommt, sonst könnte jede:r eine beliebige Adresse behaupten: Ein Angreifer, der Kasmin direkt mit `CF-Connecting-IP: 10.0.0.1`
anspricht, zählt mit seiner eigenen Adresse. Fertige Konfigurationen: [Proxy-Konfigurationen](proxies.md).

### Die Einstellung

*Administration → Globale Einstellungen*, Abschnitt **Technik** (nur Administrator:innen):

1. **Betrieb hinter einem Proxy?** – aus: Kasmin vertraut keiner Kopfzeile (außer über `KASMIN_TRUSTED_PROXIES`).
2. **Art des Proxys**: *Cloudflare* oder *Eigener Proxy (z. B. nginx, Apache, Caddy, Traefik, HAProxy)*.
3. **Adressen des Proxys** (nur bei einem eigenen Proxy): IP-Adressen oder Bereiche (CIDR) durch Beistriche getrennt, z. B. `127.0.0.1`,
   `10.0.0.5, 10.0.0.6` oder `172.16.0.0/12`. Höchstens 50 Einträge; ein Bereich weiter als `/8` (IPv4) oder `/16` (IPv6) wird abgelehnt.

Im selben Abschnitt steht der Schalter für [Webhooks](../../../api/webhooks.md); er hat damit nichts zu tun. Änderungen stehen im Audit-Protokoll. Die Einstellung gibt es nicht über REST-API und MCP.

### Welche Kopfzeilen jede Art sendet

- **Cloudflare:** Kasmin vertraut `CF-Connecting-IP` und `X-Forwarded-Proto`. Der Proxy muss nichts tun; SSL/TLS-Modus „Vollständig (streng)“.
- **Eigener Proxy:** Kasmin vertraut `X-Forwarded-For` (ohne ihn `X-Real-IP`) und `X-Forwarded-Proto`. Der Proxy setzt beide selbst und gibt `Host` unverändert
  weiter. nginx sendet keine von selbst; Apache sendet `X-Forwarded-For`, aber nicht das Schema; Caddy und Traefik senden alles; HAProxy braucht `option forwardfor`
  und eine Zeile für das Schema (Konfigurationen: [Proxy-Konfigurationen](proxies.md)).

`X-Forwarded-For` liest Kasmin von rechts und überspringt Adressen des Proxys; was der Browser davorgesetzt hat, zählt nie. Bei mehreren Werten im Schema gilt der
letzte. `X-Forwarded-Host`, `X-Forwarded-Port`, `Forwarded` (RFC 7239) und das PROXY-Protokoll liest Kasmin nicht.

### KASMIN_TRUSTED_PROXIES und die Einstellung

Die Variable `KASMIN_TRUSTED_PROXIES` (Beistriche; für Container oder eigene Server, wirkt schon vor der ersten Anmeldung) wird mit der Einstellung kombiniert: Die
Einstellung entscheidet über die **Kopfzeilen**, die Variable fügt **Adressen** hinzu. Ist die Einstellung aus, vertraut Kasmin den Adressen der Variable mit jeder
`X-Forwarded-*`-Kopfzeile. Die Variable nimmt auch weitere Bereiche (`0.0.0.0/0` vertraut allen – nie auf einem Server im Internet) und `PRIVATE_SUBNETS`; Einträge, die keine
Adressen sind, ignoriert Kasmin und nennt sie im Systemstatus.

**Cloudflare vor einem eigenen Proxy:** Art *Cloudflare* wählen und die Adresse des Proxys in die Variable eintragen; der Proxy reicht `CF-Connecting-IP` weiter und hängt die
Adresse, von der er die Anfrage bekam, an `X-Forwarded-For` an ([Konfiguration](proxies.md#cloudflare--eigenes-nginx--kasmin)).

### Die Adressliste von Cloudflare

Die Bereiche von Cloudflare gehören nicht zu Kasmin. Die Aufgabe `kasmin:proxy:check` holt sie von `api.cloudflare.com` (HTTPS nötig): täglich, sofort beim
Wählen von *Cloudflare*, nach einem Fehler nach einer Stunde (sonst sechs). Die Antwort wird geprüft (nur Bereiche mit Präfix, keiner weiter als `/8` bzw. `/16`
oder privat, mindestens ein IPv4-Bereich, höchstens 200 Bereiche und 64 KB, keine Weiterleitung); sonst bleibt die letzte Liste. Nach 3 Tagen ohne neue Liste warnt der
Systemstatus; ohne jede Liste vertraut Kasmin keiner Kopfzeile von Cloudflare.

### Passt die Einstellung? Die Prüfungen

Nachts ab 04:20 vergleicht der Cronjob die Adressen des letzten Tages (Audit-Protokoll, Sitzungen) mit der Liste von Cloudflare; die Anmeldung einer
Administratorin oder eines Administrators prüft ihre eigene Adresse sofort. Eine Warnung ist eine Systembenachrichtigung (einmal gemailt), ein gelber Hinweis in der
Verwaltung und eine Zeile im Systemstatus mit dem Knopf *Proxy-Einstellungen öffnen*; sie erledigt sich von selbst.

- **Anfragen kommen über Cloudflare**, die Einstellung ist aber nicht „Cloudflare“: Die Grenzen gelten für viele gemeinsam. Behoben mit der Wahl von Cloudflare.
- **Anfragen kommen direkt statt über Cloudflare** (liegt die Website noch dahinter?): „Cloudflare“ ist gewählt, am letzten Tag kamen aber nur direkte Anfragen von
  außen. Behoben, wenn eine Anfrage über Cloudflare kommt oder die Art geändert wird.
- **Keine Adressliste** oder **veraltet** (älter als 3 Tage): behoben mit einer neuen Liste.
- *An Cloudflare vorbei erreichbar* (nur Hinweis): Anfragen kamen über Cloudflare und direkt; Schutz und Zwischenspeicher gelten für die direkten nicht. Die Firewall kann
  Port 443 auf [die Bereiche von Cloudflare](https://www.cloudflare.com/ips/) beschränken.

### Hinter Cloudflare: 100 Sekunden

Cloudflare beendet eine Anfrage nach 100 Sekunden (Fehler 524). Ein Aufruf des Web-Crons, der über Cloudflare kommt (Art *Cloudflare*), bekommt deshalb höchstens
90 Sekunden Budget (`"source":"proxy"`); ein direkter Aufruf behält das volle Budget. Die Messung ist nicht betroffen.
