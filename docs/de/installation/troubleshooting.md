# Typische Probleme bei der Installation

Die übliche Installation auf Webhosting ist kurz: `kasmin-setup.php` in den leeren Ordner der Domain hochladen, innerhalb von
60 Minuten öffnen, fertig ([Kasmin installieren](technical/installer.md#auf-gewöhnlichem-webhosting-empfohlener-weg)). Diese Seite
erklärt, was passiert, wenn es anders läuft – mit den Meldungen, die Sie dann sehen, und was zu tun ist.

## Überblick

| Was Sie sehen | Ursache | Abschnitt |
|---|---|---|
| *Dieses Skript wurde vor mehr als 60 Minuten hochgeladen, deshalb braucht es den Zugangscode* | die 60 Minuten nach dem Hochladen sind vorbei | [Die 60 Minuten nach dem Hochladen](#die-60-minuten-nach-dem-hochladen) |
| *Für diese Datenbank ist der Zugangscode nötig* | die Datenbank liegt nicht auf dem Webserver oder im internen Netz des Hostings | [Die Regel der lokalen Datenbank](#die-regel-der-lokalen-datenbank) |
| *Dieser Webserver (nginx …) beachtet keine .htaccess-Dateien*, oder im Systemstatus *Der Webserver liefert Dateien aus, die nie öffentlich sein dürfen* | nginx, oder Apache mit `AllowOverride None` | [Server, die .htaccess nicht beachten (nginx)](#server-die-htaccess-nicht-beachten-nginx) |
| *Der Ordner ist nicht leer* oder *Dieses Skript wird im Ordner /… der Domain aufgerufen* | eine andere Website im Ordner, oder keine eigene Domain | [Der Ordner der Domain](#der-ordner-der-domain) |
| ein rotes ✗ bei *PHP >= 8.3.0* | eine alte PHP-Version | [PHP-Version](#php-version) |
| ein rotes ✗ bei *PHP-Erweiterung …* | eine Erweiterung ist ausgeschaltet | [PHP-Erweiterungen](#php-erweiterungen) |
| *Allowed memory size … exhausted*, eine weiße Seite | zu wenig Arbeitsspeicher | [Arbeitsspeicher](#arbeitsspeicher) |
| *Der Datenbankserver ist MariaDB 10.6 …* | ein alter Datenbankserver | [Datenbank-Version und `explicit_defaults_for_timestamp`](#datenbank-version-und-explicit_defaults_for_timestamp) |
| *Der Mailserver hat die Verbindung oder die Anmeldung nicht angenommen* | Server, Port, Verschlüsselung oder Anmeldung des Mailservers | [Der Test des Mailservers schlägt fehl](#der-test-des-mailservers-schlägt-fehl) |
| `/install` fragt nach dem *Einmal-Token* | die Übergabe aus dem Skript hat nicht geklappt | [/install fragt nach dem Token](#install-fragt-nach-dem-token) |
| *Datenbank gerade nicht erreichbar* (jede Seite, Status 503) | der Datenbankserver antwortet nicht oder lehnt die Anmeldung ab | [Datenbank gerade nicht erreichbar](#datenbank-gerade-nicht-erreichbar) |

## Der Zugangscode: wann das Skript danach fragt

Im üblichen Fall braucht das Setup-Skript **keinen Zugangscode**. Es fragt nur danach, wenn eine von zwei Bedingungen nicht
erfüllt ist:

```text
kasmin-setup.php öffnen
        │
        ▼
 vor weniger als 60 Minuten hochgeladen? ── nein ──▶ Zugangscode nötig („vor mehr als 60 Minuten hochgeladen“)
        │ ja
        ▼
 Formular: Version, Datenbank, Mailserver ── „Herunterladen, prüfen und entpacken“
        │
        ▼
 Datenbank lokal? ── nein ──▶ Zugangscode nötig („Für diese Datenbank ist der Zugangscode nötig“ + warum)
        │ ja                          │
        ▼                             ▼
 herunterladen, prüfen,     Code aus kasmin-setup-code.php (FTP) ──▶ herunterladen, prüfen, entpacken
 entpacken
```

Warum überhaupt: Das Skript ist eine Seite im Internet. Wer sie als Erstes aufruft, könnte Kasmin installieren – mit einer
**eigenen** Datenbank irgendwo im Internet: eine Installation unter der Adresse Ihrer Organisation, die diese Person steuert
und die die Daten aller speichert, die sich dort anmelden. Beide Bedingungen zusammen halten Fremde ohne Code fern:

- in der **ersten Stunde** nach dem Hochladen kennt kaum jemand sonst die Adresse des Skripts, und
- eine **lokale Datenbank** lässt sich nur mit Benutzer und Passwort aus dem Kundenmenü Ihres Webhostings verwenden – die nur
  Sie haben. Eine fremde Person kann auf Ihrem Webspace keine anlegen.

### Die 60 Minuten nach dem Hochladen

Das Skript zählt ab der **Änderungszeit der Datei** `kasmin-setup.php`, die das Hochladen setzt. Beispiele:

| Hochgeladen | Geöffnet | Ergebnis |
|---|---|---|
| 14:00 | 14:20 | kein Code nötig; die Seite sagt *Noch 40 Minuten ist kein Zugangscode nötig* |
| 14:00 | 14:59 | kein Code nötig (1 Minute übrig) |
| 14:00 | 15:00 | der Code ist nötig |
| 14:00, das FTP-Programm hat die Zeit der Datei auf Ihrem Rechner übernommen (gestern) | 14:05 | der Code ist nötig – die Zeit ist nicht die des Hochladens |

Es zählt der **Klick auf „Herunterladen, prüfen und entpacken“**, nicht das Laden der Seite: Bleibt die Seite länger offen,
fragt sie in diesem Moment nach dem Code.

Was tun, wenn die Zeit vorbei ist:

- **`kasmin-setup.php` erneut hochladen** – die 60 Minuten beginnen von vorn (in FileZilla darauf achten, dass *Zeitstempel
  der übertragenen Dateien beibehalten* ausgeschaltet ist; das ist die Voreinstellung), oder
- den **Zugangscode** eingeben – siehe [Den Zugangscode per FTP(S) lesen](#den-zugangscode-per-ftps-lesen).

### Die Regel der lokalen Datenbank

Die Datenbank ist **lokal**, wenn ihr Host eines davon ist:

| Host | Beispiel | Lokal, weil |
|---|---|---|
| `localhost` | `localhost` | der Datenbankserver dieses Rechners (ein Unix-Socket) |
| ein Unix-Socket (ein Pfad) | `/var/run/mysqld/mysqld.sock` | eine Datei auf diesem Rechner; in `.env` als `DB_SOCKET` geschrieben |
| eine Loopback-Adresse | `127.0.0.1`, `::1` | dieser Rechner |
| eine private Adresse | `10.0.3.17`, `172.16.5.2` … `172.31.x.x`, `192.168.1.20`, `fd00::17` (fc00::/7) | das interne Netz des Hostings, aus dem Internet nicht erreichbar |
| eine Link-local-Adresse | `fe80::1` (fe80::/10) | das lokale Netzsegment |
| eine Adresse dieses Webservers | die öffentliche Adresse des Webservers selbst | manche Hoster (z. B. all-inkl.com) geben der Datenbank einen Hostnamen, der zum Webserver führt |
| ein Hostname | `mysql.internal.example` | wenn **jede** Adresse, zu der er führt (IPv4 und IPv6), eine der obigen ist |

Alles andere ist **nicht lokal**: eine öffentliche Adresse eines anderen Servers, ein Hostname, der zu einer führt – auch wenn
nur **eine** seiner Adressen das tut –, und ein Hostname, der sich gar **nicht auflösen** lässt (dann kann das Skript nicht
erkennen, wo die Datenbank liegt).

Welche Adressen als „dieser Webserver“ zählen: die Adresse, auf der der Webserver antwortet (`SERVER_ADDR`), und die Adressen
des Rechnernamens. Der Hostname der Website (der `Host`-Header) zählt nie: Ihn wählt, wer die Seite aufruft – auf einem Server,
der für jeden Namen antwortet, würde sonst der Name einer fremden Person, der zu diesem Server und zu ihrer Datenbank führt, diese
Datenbank zur „eigenen“ machen. Ohne Code prüft das Skript die Datenbank genau an der Adresse, die es als lokal erkannt hat – ein
Name, dessen Antwort sich zwischen Prüfung und Verbindung ändert, kann es nicht zu einer Datenbank im Internet führen.

Was die Seite sagt (Beispiel mit einer Datenbank auf einem anderen Server):

```text
Für diese Datenbank ist der Zugangscode nötig. Der Datenbankserver „db.example.net“ führt zu 203.0.113.10
(eine öffentliche Adresse im Internet, nicht dieser Webserver).

Warum: In den ersten 60 Minuten nach dem Hochladen installiert dieses Skript ohne Zugangscode nur mit einer lokalen
Datenbank – einer auf diesem Webserver oder im internen Netz Ihres Hostings. […] Nähme das Skript sie ohne Code an,
könnte eine fremde Person, die diese Seite vor Ihnen findet, Kasmin mit ihrer eigenen Datenbank in Ihren Ordner
installieren […]

Was als lokal gilt: localhost, 127.0.0.1, ::1, ein Unix-Socket […] oder eine Adresse dieses Webservers
(hier: 198.51.100.20).

Was jetzt zu tun ist: Geben Sie unten den Zugangscode ein. Er steht in der Datei kasmin-setup-code.php in diesem Ordner […]
```

Weitere Beispiele:

| Eingetragener Host | Adressen | Ergebnis |
|---|---|---|
| `localhost` | – | lokal |
| `127.0.0.1` | 127.0.0.1 | lokal |
| `mysql5.webhost.example` | 198.51.100.20 (dieser Webserver) | lokal |
| `db.internal.example` | 10.0.0.5 | lokal |
| `db.internal.example` | 10.0.0.5 und 203.0.113.10 | **Code nötig** – die Verbindung könnte zu 203.0.113.10 gehen |
| `db.example.net` | 203.0.113.10 | **Code nötig** |
| `db.exmaple.net` (vertippt) | keine | **Code nötig** – *lässt sich nicht auflösen* |

Liegt Ihre Datenbank wirklich auf dem Webserver: Prüfen Sie den Hostnamen in der Datenbank-Verwaltung im Kundenmenü Ihres
Hostings – meist ist es einfach `localhost` – und versuchen Sie es erneut. Die Seite behält, was Sie eingegeben haben, außer den
Passwörtern.

### Den Zugangscode per FTP(S) lesen

Der Code steht in der Datei **`kasmin-setup-code.php`**, die das Skript beim ersten Aufruf neben sich schreibt. Lesen Sie sie mit
einem FTP-Programm (FileZilla, WinSCP, Cyberduck – am besten mit **FTPS** oder **SFTP**, damit der Code nicht unverschlüsselt
übertragen wird) oder mit dem Dateimanager im Kundenmenü Ihres Hostings. Im Browser geöffnet zeigt die Datei nichts. Sie sieht
so aus:

```text
<?php exit; /* Kasmin set-up – this file shows nothing in the browser. Read it via FTP.
Access code: K7QD-M3XA-9PWR
…
*/
```

Geben Sie den Code in das Feld ein, das die Seite zeigt (Groß- und Kleinschreibung und Bindestriche spielen keine Rolle). Ein
falscher Code wird erst nach einigen Sekunden beantwortet; Einzelheiten in
[Kasmin installieren → Der Zugangscode](technical/installer.md#der-zugangscode-des-setup-skripts). Mit dem richtigen Code bleibt die
Seite 30 Minuten offen, auch nach Ablauf der 60 Minuten.

## Server, die .htaccess nicht beachten (nginx)

Der Ordner von Kasmin ist sicher, weil seine `.htaccess` jede Anfrage an `public/` weitergibt und alles andere abweist
([Hosting → Der Ordner der Domain](overview.md#der-ordner-der-domain-public)). **nginx** liest keine `.htaccess`-Dateien, ebenso
wenig Apache mit `AllowOverride None`, Caddy, lighttpd oder IIS. Liefert so ein Server den Ordner von Kasmin aus, kann jede
Person `.env` herunterladen – den Schlüssel der Installation und das Passwort der Datenbank.

**Vor der Installation** erkennt das Setup-Skript nginx, Caddy, lighttpd und IIS an dem Namen, den der Webserver angibt
(`SERVER_SOFTWARE`), und zeigt einen roten Kasten: *Dieser Webserver beachtet keine .htaccess-Dateien …*. Es installiert erst,
wenn Sie *Der Webserver ist eingerichtet wie oben beschrieben* angekreuzt haben.

**Nach der Installation** prüft der Systemstatus es etwa einmal pro Stunde: Er fragt seine eigene Adresse nach `/.env`,
`/composer.json`, `/vendor/composer/installed.json` und einer Testdatei in `storage/`. Kommt eine davon zurück, zeigt er einen
roten **Fehler** (*Dateien außerhalb von public/*), und die Administrator:innen bekommen eine Benachrichtigung:

```text
Der Webserver liefert Dateien aus, die nie öffentlich sein dürfen: /.env, /storage/…. Er beachtet die .htaccess-Dateien
von Kasmin nicht (zum Beispiel nginx, oder Apache mit „AllowOverride None“) […] Tun Sie jetzt eines davon: Stellen Sie
die Domain in der Verwaltung Ihres Hostings auf den Ordner public/ von Kasmin, oder übernehmen Sie – auf einem eigenen
Server mit nginx – die Regeln aus der Dokumentation […]. Legen Sie danach bei Ihrem Hoster ein neues Passwort für die
Datenbank an und tragen Sie es in die Datei .env ein.
```

Was zu tun ist:

1. **Auf Webhosting:** Stellen Sie die Domain im Kundenmenü auf den Unterordner `public/` von Kasmin (z. B. `kasmin/public`).
   Die Adressen bleiben gleich.
2. **Auf einem eigenen Server mit nginx:** Lassen Sie das Wurzelverzeichnis den Ordner `public/` sein – die Konfiguration, die
   Laravel empfiehlt, mit den Pfaden Ihres Servers:

   ```nginx
   server {
       listen 443 ssl;
       server_name kasmin.example.org;
       root /var/www/kasmin/public;          # der Unterordner public/, nie der Ordner von Kasmin selbst

       index index.php;
       charset utf-8;
       add_header X-Content-Type-Options "nosniff";

       location / {
           try_files $uri $uri/ /index.php?$query_string;
       }

       location = /favicon.ico { access_log off; log_not_found off; }
       location = /robots.txt  { access_log off; log_not_found off; }

       error_page 404 /index.php;

       location ~ ^/index\.php(/|$) {
           fastcgi_pass unix:/run/php/php8.3-fpm.sock;   # der Socket Ihres PHP-FPM
           fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
           include fastcgi_params;
           fastcgi_hide_header X-Powered-By;
       }

       location ~ /\.(?!well-known).* {
           deny all;
       }
   }
   ```

3. Weil `.env` gelesen worden sein kann: Legen Sie bei Ihrem Hoster ein **neues Passwort für die Datenbank** an und tragen Sie
   es in `.env` ein.
4. Öffnen Sie *Administration → System → Systemstatus*: Der Punkt *Dateien außerhalb von public/* wird bei der nächsten Prüfung
   grün (spätestens nach einer Stunde).

Das offizielle [Docker-Image](docker.md) liefert nur `public/` aus; dort entfällt die Prüfung.

## Der Ordner der Domain

Das Setup-Skript entpackt Kasmin nur in einen **leeren Ordner** – es landet nie über einer anderen Website. Außer dem Skript
selbst darf der Ordner nur enthalten, was Hoster in einen neuen Ordner legen: `.well-known/`, `cgi-bin/`, `.user.ini`,
`php.ini`, `.ftpquota`, `error_log`, eine Platzhalterseite `index.html` oder `index.htm` und eine `.htaccess` (ihre Zeilen
bleiben über den Regeln von Kasmin erhalten). Alles andere:

```text
Der Ordner ist nicht leer: /home/www/kasmin enthält wp-config.php, wp-content. Kasmin wird nur in einen leeren Ordner
entpackt (außer dem Setup-Skript) – legen Sie einen neuen, leeren Ordner für die Domain an und laden Sie das Skript
dorthin hoch, oder löschen Sie diese Dateien per FTP.
```

**Eine eigene Domain.** Kasmin braucht eine Domain oder Subdomain, deren Ordner der des Skripts ist, z. B. `kasmin.example.org`
→ `kasmin/`. In einem Ordner unterhalb einer anderen Website (`https://example.org/kasmin/kasmin-setup.php`) würden seine Seiten
nicht gefunden; das Skript sagt das (*Dieses Skript wird im Ordner /kasmin der Domain aufgerufen*) und installiert nicht. Legen
Sie im Kundenmenü Ihres Hostings eine Subdomain an, die auf den Ordner zeigt.

**Nach einem Fehler beim Entpacken** (z. B. hat die Zeitgrenze von PHP die Anfrage beendet): Der Arbeitsordner des Skripts
(`.kasmin-setup-…`) wird beim nächsten Aufruf entfernt. Liegen schon Dateien von Kasmin im Ordner, löschen Sie per FTP alles
außer `kasmin-setup.php` und beginnen Sie erneut.

## PHP-Version

Kasmin braucht **PHP 8.3** oder neuer (8.3 bis 8.6). Das Skript zeigt es in seiner Liste der Voraussetzungen, z. B. *✗ PHP >=
8.3.0 (8.2.27)*. Wählen Sie im Kundenmenü Ihres Hostings eine neuere PHP-Version (oft *PHP-Einstellungen* oder *PHP-Version*,
je Domain oder je Ordner) und laden Sie die Seite neu. Bei manchen Hostern setzt eine Zeile in `.htaccess` die Version (z. B.
`AddHandler php83-cgi .php`); das Skript behält diese Zeile.

## PHP-Erweiterungen

Das Skript und `/install` führen jede Erweiterung an, die Kasmin braucht (`pdo_mysql`, `intl`, `mbstring`, `openssl`, `zip`,
`gd`, `bcmath`, `fileinfo`, `tokenizer`, `xml`, `dom`, `xmlreader`, `ctype`, `json`, `iconv`, `zlib`). Die meisten Hoster
schalten sie in den PHP-Einstellungen des Kundenmenüs ein; sonst fragen Sie das Hosting. Wofür jede gebraucht wird:
[Hosting → Was der Server bieten muss](overview.md#was-der-server-bieten-muss). Das Herunterladen braucht `curl` oder
`allow_url_fopen`.

## Arbeitsspeicher

Kasmin braucht ein `memory_limit` von **128 MB**; 256 MB sind als Reserve empfohlen. Die mitgelieferte `public/.user.ini`
verlangt 256 MB – Hoster, die sie nicht beachten, behalten ihren eigenen Wert. Zu wenig Speicher zeigt sich als *Allowed memory
size of … bytes exhausted* im Log oder als weiße Seite. Erhöhen Sie die Grenze in den PHP-Einstellungen Ihres Hostings;
Einzelheiten: [Hosting → 256 MB als Reserve](technical/requirements.md#256-mb-als-reserve-publicuserini).

## Datenbank-Version und `explicit_defaults_for_timestamp`

Kasmin braucht **MariaDB 10.11** oder **MySQL 8.4** oder neuer mit **InnoDB**. Das Skript prüft das, bevor es etwas
herunterlädt:

```text
Der Datenbankserver ist MariaDB 10.6.28. Kasmin braucht MariaDB 10.11 oder MySQL 8.4 oder neuer (ältere Versionen
erhalten keine Sicherheitsupdates mehr). Fragen Sie Ihr Hosting nach einem neueren Datenbankserver.
```

Ältere Server haben nicht nur keine Sicherheitsupdates: Vor MariaDB 10.10 ist die Option `explicit_defaults_for_timestamp`
standardmäßig aus, und dann ändern sich Zeitspalten bei jeder Änderung einer Zeile von selbst (Wartelisten geraten
durcheinander, Anmeldelinks laufen immer wieder neu ab). Kasmin setzt die Option bei jeder Verbindung selbst, ein Hoster, der
sie ausgeschaltet hat, ist also kein Problem – auf einem zu alten Server installiert es aber nicht. Fragen Sie Ihr Hosting nach
einer Datenbank auf einem neueren Server (die meisten bieten MariaDB 10.11 oder 11.x); Einzelheiten:
[Hosting → Datenbank-Versionen](technical/requirements.md#datenbank-versionen).

## Der Test des Mailservers schlägt fehl

Das Skript und `/install` melden sich beim Mailserver an und schicken der ersten Person mit Administrationsrechten eine Testmail,
bevor etwas installiert wird. Typische Antworten:

| Meldung | Ursache | Was tun |
|---|---|---|
| *535 5.7.8 Authentication failed* | Benutzer oder Passwort falsch | der Benutzer ist oft die vollständige Mailadresse |
| *Connection could not be established*, *no answer within 10 seconds* | Server, Port oder Verschlüsselung falsch, oder das Hosting sperrt den Port | TLS auf 465 oder STARTTLS auf 587; fragen Sie das Hosting, ob der Webserver sich verbinden darf |
| *the server offers no STARTTLS – try TLS on port 465* | STARTTLS gewählt, der Server spricht von Anfang an TLS | *TLS (SSL)* und Port 465 wählen |
| *… hat die Testmail … abgelehnt … Sender address rejected* | der Absender ist nicht die Adresse des Postfachs | die Adresse des Postfachs als Absender verwenden |
| *is the certificate valid for …?* | das Zertifikat gilt für einen anderen Namen | den Hostnamen des Zertifikats verwenden (oft den des Hosters, z. B. `smtp.webhost.example`) |

Sind Sie sicher, dass die Daten stimmen, kreuzen Sie *Ohne Prüfung weiter* an; `/install` prüft erneut. Alles zum Mailserver:
[Kasmin installieren → Mailserver](technical/installer.md#mailserver).

## /install fragt nach dem Token

Das Skript übergibt das Einmal-Token selbst an `/install`. Fragt `/install` trotzdem danach – der Browser blockiert Cookies, oder
JavaScript ist aus und die Schaltfläche *Weiter zur Installation* wurde nicht gedrückt –, steht das Token in der Datei `.env`
des Ordners von Kasmin als `KASMIN_INSTALL_TOKEN=…` (per FTP lesen); tippen Sie es in das Feld der Seite. Mehr:
[Kasmin installieren → Das Einmal-Token](technical/installer.md#das-einmal-token-von-install).

## Datenbank gerade nicht erreichbar

Kasmin unterscheidet eine Datenbank, die **nicht antwortet**, von einer **leeren**:

```text
Datenbank                                          was jede Seite zeigt
───────────────────────────────────────────────    ──────────────────────────────────────────────────────
antwortet, hat die Tabellen von Kasmin             Kasmin (oder das Upgrade, oder „Datenbank ist neuer“)
antwortet, ist aber leer                           den Installer /install
antwortet nicht: Verbindung abgelehnt, Server      „Datenbank gerade nicht erreichbar“ (503, Deutsch und
aus, falsches Passwort, unbekannter Host           Englisch, lädt jede Minute neu); die API antwortet 503
```

Vorher führte jeder Fehler der Verbindung zu `/install` – das dann nach dem Einmal-Token einer neuen Installation fragte, als
wären die Daten weg. Jetzt sagt die Seite *Datenbank gerade nicht erreichbar – Kasmin erreicht seine Datenbank gerade nicht …*,
mit dem Status 503 und `Retry-After: 60`, damit Suchmaschinen und Überwachung es als kurze Störung erkennen. Kasmin schickt dazu
keine Mail (die Administratorinnen und Administratoren stünden ohnehin in der Datenbank) und installiert nichts in eine solche
Datenbank: `kasmin:install`, `kasmin:upgrade` und der Start des Docker-Containers brechen mit einer Meldung ab.

Was tun: Meist ist es eine kurze Störung des Hostings – ein paar Minuten warten. Bleibt es so: Prüfen Sie im Kundenmenü des
Hostings, ob der Datenbankserver läuft und die Datenbank noch besteht, und vergleichen Sie die Daten mit der Datei `.env` im
Ordner von Kasmin (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`; per FTP lesen und ändern). Ein im
Kundenmenü geändertes Passwort muss auch in `.env` geändert werden.

**Der Grund im Fehlerprotokoll.** Die Seite nennt absichtlich keinen Grund – wer die Seite besucht, muss nicht
wissen, ob das Passwort oder der Server falsch ist. Kasmin schreibt den Grund ins **Fehlerprotokoll**
(`storage/logs/laravel-<Datum>.log`, per FTP im Ordner von Kasmin lesbar), **höchstens eine Zeile alle 10 Minuten**, egal wie
viele Besucherinnen und Besucher inzwischen kommen:

```text
[2027-03-01 08:14:02] production.ERROR: Database not reachable {"class":"Illuminate\\Database\\QueryException",
  "sqlstate":"HY000","driver_code":2002,"previous":"PDOException"}
```

Die Zeile enthält nur die **Klasse** des Fehlers, den **SQLSTATE** und die **Fehlernummer** des Datenbanktreibers – nie den
Host, den Port, den Benutzer, den Namen der Datenbank oder das Passwort (die Meldung des Treibers nennt einiges davon, deshalb
bleibt sie weg; ein Protokoll, das man jemandem zur Hilfe schickt, verrät nichts über den Zugang). Was die Nummern bedeuten
(MariaDB/MySQL):

| `driver_code` | Bedeutung | Was prüfen |
|---|---|---|
| 2002 | Verbindung abgelehnt / kein solcher Socket | ob der Datenbankserver läuft; `DB_HOST` und `DB_PORT` in `.env` |
| 2005 | unbekannter Host | `DB_HOST` (Schreibweise, der Name, den das Hosting angibt) |
| 2006, 2013 | Server weg / Verbindung verloren | meist eine kurze Störung des Hostings – warten |
| 1045 | Zugriff verweigert | `DB_USERNAME` und `DB_PASSWORD` (im Kundenmenü geändert?) |
| 1049 | unbekannte Datenbank | `DB_DATABASE`, und ob die Datenbank noch besteht |
| 1040 | zu viele Verbindungen | die Grenze des Hostings; warten oder beim Hosting nachfragen |

Warum nur eine Zeile alle 10 Minuten: Solange die Datenbank nicht antwortet, würde jede Anfrage eine Zeile schreiben –
tausende pro Stunde auf einer belebten Seite, und das Protokoll füllte den Webspace. Die Zeit der letzten Zeile steht in der Datei
`storage/framework/kasmin-db-unreachable` (nicht in der Datenbank, die ja nicht antwortet); wer sie löscht, lässt die nächste
Anfrage sofort wieder eine Zeile schreiben. Auch Anfragen im selben Augenblick schreiben nicht jede eine Zeile: Nur die, die die
Sperre dieser Datei hält, prüft und schreibt, die anderen lassen es aus.

## Fehlerdetails und Protokoll

**Datenbankfehler ohne Daten.** Scheitert eine Abfrage, enthält der Fehler des Frameworks die Abfrage mit
allen eingesetzten Werten – Namen, E-Mail-Adressen, Geburtsdaten –, und die Datenbank wiederholt oft einen davon
(*Duplicate entry 'alex@example.org'*). Kasmin schreibt das nie ins Protokoll. Eine gescheiterte Abfrage wird so
protokolliert:

```
Database error (SQLSTATE 23000, error 1062): Duplicate entry '?' for key '?' in: insert into `people` (`first_name`, …) values (?, …)
{"connection":"mariadb","at":["app/Support/People/PersonFields.php:412", …]}
```

– der Code des Fehlers, die Meldung des Servers mit `?` statt jedes Werts in Anführungszeichen, die Abfrage mit ihren
Platzhaltern und die Stelle in Kasmin. Dasselbe gilt, wenn ein anderer Fehler den Datenbankfehler umschließt – z. B. einer
in einer Seitenvorlage, dessen Meldung die Abfrage mit ihren Werten wiederholen würde: Das Protokoll nennt den
äußeren Fehler und seine Meldung, mit dem Datenbankfehler wie oben beschrieben. Vertrauliche Felder standen ohnehin nie im
Klartext im Protokoll (sie sind in der Datenbank verschlüsselt).

**Eine fehlgeschlagene Buchung** (Buchhaltung) zeigt Kasmin der Administration als Systemmeldung *Eine Buchung ist
fehlgeschlagen*, die auch in der Sammelmail steht. Sie nennt den Grund, wenn eine Regel der Buchhaltung die Buchung
verhindert hat (z. B. *die Periode ist abgeschlossen*); bei jedem anderen Fehler sagt sie nur *Ein technischer Fehler ist
aufgetreten* – die Einzelheiten stehen im Protokoll, das den Beleg mit Art und Nummer nennt (z. B.
`payment id 7`) und nicht mit der zahlenden Person. Auch die Systemmeldung und ihre Mail nennen **keinen Namen**:
nur die Art des Belegs mit Nummer oder Datum, also *die Rechnung R17*, *die Zahlung vom 01.03.2027*, *die Rückzahlung vom
02.03.2027* oder *die Auslage Nr. 42 vom 01.03.2027* (der Zweck einer Auslage ist freier Text und kann Namen enthalten, er
fehlt deshalb ebenfalls). Wer der Beleg ist, zeigt Kasmin selbst: Auf der Seite *Buchungsperioden* listet *Fehlende Belege
buchen* jeden Beleg, der wieder scheitert, mit Namen (*die Zahlung vom 01.03.2027 (Kim Krause): …*). Grund: Die Sammelmail
geht durch fremde Mailserver und liegt in Postfächern, die Kasmin nicht schützt.

**Das Protokoll (`storage/logs/`).** Im Echtbetrieb schreibt Kasmin **eine Datei pro Tag** (`laravel-2027-03-01.log`),
bewahrt sie **14 Tage** auf und schreibt nur **Warnungen und Fehler**. Das Setup-Skript schreibt diese Werte in
die `.env`:

```
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning
```

Zeigt der Systemstatus die **Warnung** *Protokoll* – eine Datei, die ohne Grenze wächst, oder mehr als Warnungen im Echtbetrieb –,
ändern Sie die Zeilen in der `.env` über FTP oder den Dateimanager Ihres Hostings (keine Shell nötig). Ohne die Zeilen gelten im
Echtbetrieb die Werte oben. Docker hat keine `.env`: Dort gelten die Variablen des Containers.

**Wie Kasmin die `.env` ändert.** Das macht nur die Installation (das Präfix der Tabellen, das Token des Web-Cronjobs und die Zeilen
des Setup-Skripts, die nicht mehr gebraucht werden). Jede andere Zeile bleibt genau wie sie war:

- die neue Datei bekommt die Rechte der `.env`, **bevor** der Inhalt hineinkommt – die Geheimnisse darin (`APP_KEY`,
  Passwörter) sind nie für mehr Personen lesbar, auch nicht für einen Augenblick;
- eine `.env`, die ein **Link** ist (ein Deployment hält sie in einem gemeinsamen Ordner), bleibt ein Link; geändert wird die
  Datei, auf die er zeigt;
- eine absichtlich **schreibgeschützte** `.env` bleibt unverändert, auch wenn der Ordner beschreibbar ist;
- eine `.env`, die **einem anderen Benutzer oder einer anderen Gruppe** gehört (dem FTP-Benutzer, einer Gruppe, über die der
  Webserver sie liest), wird an Ort und Stelle geschrieben, damit Eigentümer und Gruppe bleiben;
- jede Änderung läuft unter einer Sperre (`storage/framework/kasmin-env.lock`), damit zwei gleichzeitige Änderungen
  einander nicht aufheben; ist eine Zeile zu lang für das Suchmuster, wird nichts geschrieben.

**Fehlerdetails (`APP_DEBUG`).** Mit `APP_DEBUG=true` zeigt eine Fehlerseite ihre Details **allen**: den Code, die
Abfrage, Daten von Personen. Das Setup-Skript schreibt `APP_DEBUG=false`; wer `.env.example` von Hand kopiert, bekommt
`APP_DEBUG=true` und `APP_ENV=local`. Der Systemstatus zeigt einen roten **Fehler**, wenn Fehlerdetails im Echtbetrieb
eingeschaltet sind oder auf einer anderen Adresse als diesem Computer (`localhost`) – der zweite Fall findet die kopierte
`.env.example`. Die Administrator:innen bekommen außerdem die Systembenachrichtigung
*Fehlerdetails sind eingeschaltet (APP_DEBUG)*: Die stündliche Prüfung meldet sie, solange es so ist, sie wird **einmal**
gemailt (nicht bei jedem Lauf des Cronjobs) und erledigt sich von selbst, sobald die Einstellung aus ist. Setzen Sie
`APP_DEBUG=false` und `APP_ENV=production` in der `.env` (per FTP oder im Dateimanager Ihres Hostings); Kasmin ändert diese
Zeile nicht selbst – vielleicht hat sie jemand absichtlich kurz eingeschaltet.
