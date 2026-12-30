# Probleme und Lösungen

## Wofür ist das?

Die Installation auf Webspace ist kurz. Diese Seite hilft, wenn es anders läuft: mit den Meldungen, die Sie dann sehen, und dem, was zu tun ist.

## Was sehe ich, was tue ich?

| Was Sie sehen | Weiter bei |
| --- | --- |
| *Dieses Skript wurde vor mehr als 60 Minuten hochgeladen …* oder *Für diese Datenbank ist der Zugangscode nötig* | [Zugangscode](web-hosting.md#access-code) |
| *Dieser Webserver beachtet keine .htaccess-Dateien* oder im Systemstatus *Dateien außerhalb von public/* | [nginx und .htaccess](#server-die-htaccess-nicht-beachten-nginx) |
| *Der Ordner ist nicht leer* oder *Dieses Skript wird im Ordner … der Domain aufgerufen* | [Der Ordner der Domain](#der-ordner-der-domain) |
| rotes ✗ bei PHP, einer PHP-Erweiterung, *Allowed memory size … exhausted* oder *Der Datenbankserver ist MariaDB 10.6 …* | [Der Server erfüllt die Voraussetzungen nicht](#der-server-erfüllt-die-voraussetzungen-nicht) |
| *Der Mailserver hat die Verbindung oder die Anmeldung nicht angenommen* | [Der Test des Mailservers schlägt fehl](#der-test-des-mailservers-schlägt-fehl) |
| Der Anmeldelink kommt nicht an, niemand kommt hinein | [Der Anmeldelink kommt nicht an](#der-anmeldelink-kommt-nicht-an) |
| Mails kommen nicht an | [Mails kommen nicht an](#mails-kommen-nicht-an) |
| `/install` fragt nach einem *Einmal-Token* | [Das Token](#install-fragt-nach-dem-token) |
| *Datenbank gerade nicht erreichbar* (jede Seite) | [Datenbank gerade nicht erreichbar](#datenbank-gerade-nicht-erreichbar) |
| eine weiße Seite oder ein Fehler | [Fehlerdetails und Protokoll](#fehlerdetails-und-protokoll) |

## Server, die .htaccess nicht beachten (nginx)

Kasmin schützt seinen Ordner mit einer `.htaccess`-Datei: Sie gibt jede Anfrage an den Unterordner `public/` weiter und weist alles andere ab. **nginx** liest keine `.htaccess`, ebenso wenig Apache mit `AllowOverride None`, Caddy, lighttpd oder IIS. Dann kann jede Person die Datei `.env` herunterladen, also den Schlüssel der Installation und das Passwort der Datenbank.

Das Setup-Skript erkennt solche Server und zeigt einen roten Kasten. Es installiert erst, wenn Sie *Ich habe den Webserver so eingerichtet.* ankreuzen. Nach der Installation prüft der Systemstatus etwa stündlich, ob `/.env` und andere private Dateien abrufbar sind. Dann zeigt er einen roten Fehler (*Dateien außerhalb von public/*), und die Administratorinnen und Administratoren bekommen eine Benachrichtigung.

So lösen Sie es:

1. **Webspace:** Stellen Sie im Kundenmenü die Domain auf den Unterordner `public/` von Kasmin (z. B. `kasmin/public`). Die Adressen bleiben gleich.
2. **Eigener Server mit nginx:** Machen Sie `public/` zum Wurzelverzeichnis (siehe unten).
3. Weil `.env` gelesen worden sein kann: Legen Sie beim Hoster ein **neues Passwort für die Datenbank** an und tragen Sie es in `.env` ein (`DB_PASSWORD`).
4. Öffnen Sie *Administration → Systemstatus*. Der Punkt wird bei der nächsten Prüfung grün, spätestens nach einer Stunde.

<details>
<summary>nginx-Konfiguration</summary>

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

</details>

Das offizielle [Docker-Image](docker.md) liefert nur `public/` aus. Dort entfällt die Prüfung.

## Der Ordner der Domain

Das Setup-Skript entpackt Kasmin nur in einen **leeren Ordner**. Erlaubt sind nur Dateien, die Hoster selbst in einen neuen Ordner legen (`.well-known/`, `cgi-bin/`, `.user.ini`, `php.ini`, eine Platzhalterseite `index.html`, eine `.htaccess`). Bei anderem Inhalt, etwa `wp-config.php`, bricht es ab. Legen Sie einen neuen, leeren Ordner an und laden Sie das Skript dorthin.

Kasmin braucht eine **eigene Domain oder Subdomain**, deren Ordner der des Skripts ist (z. B. `kasmin.example.org` → `kasmin/`). In einem Ordner unter einer anderen Website (`https://example.org/kasmin/kasmin-setup.php`) würden die Seiten nicht gefunden. Legen Sie im Kundenmenü eine Subdomain an, die auf den Ordner zeigt.

Brach das Entpacken ab und liegen schon Dateien von Kasmin im Ordner, löschen Sie per FTP alles außer `kasmin-setup.php` und beginnen Sie erneut.

## Der Server erfüllt die Voraussetzungen nicht

Das Setup-Skript zeigt rote Punkte, bevor es etwas herunterlädt:

- **PHP-Version** (*✗ PHP >= 8.3.0*): Wählen Sie im Kundenmenü eine neuere PHP-Version, oft unter *PHP-Einstellungen*, je Domain oder Ordner. Danach laden Sie die Seite neu.
- **PHP-Erweiterung** (*✗ PHP-Erweiterung …*): Schalten Sie sie in den PHP-Einstellungen ein oder fragen Sie den Support.
- **Arbeitsspeicher** (*Allowed memory size … exhausted* oder eine weiße Seite): Kasmin braucht `memory_limit` 128 MB, 256 MB sind empfohlen. Erhöhen Sie es in den PHP-Einstellungen.
- **Datenbank-Version** (*Der Datenbankserver ist MariaDB 10.6 …*): Kasmin braucht MariaDB 10.11 oder MySQL 8.4 oder neuer mit InnoDB. Fragen Sie den Hoster nach einem neueren Datenbankserver.

Was genau gebraucht wird: [Voraussetzungen](technical/requirements.md).

## Der Test des Mailservers schlägt fehl

Fehlermeldung und Abhilfe stehen unter [E-Mail-Versand → Typische Fehler](mail-server.md#typische-fehler). Bei der Installation geht es erst weiter, wenn der Code angekommen ist. Hilft nichts, nehmen Sie vorerst ein Postfach bei einem anderen Anbieter; später ändern Sie es unter *Administration → E-Mail-Versand*.

## Der Anmeldelink kommt nicht an

Kasmin kennt keine Passwörter: Wer sich anmeldet, bekommt einen Link per Mail. Ohne funktionierenden Mailversand kommt deshalb niemand hinein, auch Sie nicht.

1. Prüfen Sie den Spam-Ordner und die Adresse, mit der Sie sich anmelden.
2. Prüfen Sie den Mailversand: [E-Mail-Versand → Typische Fehler](mail-server.md#typische-fehler). Meist sind Server, Port, Benutzer oder Passwort falsch, oder der [Cronjob](cron.md) läuft nicht.
3. Haben Sie eine Kommandozeile (SSH), gibt `php artisan kasmin:login-link admin@example.org` einen Link aus, der 30 Minuten gilt. Mit dem melden Sie sich an und korrigieren den Mailversand.
4. Ohne Kommandozeile hilft die Datenbank: [Der E-Mail-Versand bei der Installation](technical/installer.md#e-mail-versand).

## Mails kommen nicht an

1. Öffnen Sie *Kommunikation → Mailprotokoll*. Dort steht je Mail ein Status. Bei *Warteschlange* läuft der [Cronjob](cron.md) nicht.
2. Steht dort ein Fehler, hilft [E-Mail-Versand → Typische Fehler](mail-server.md#typische-fehler).
3. Wurde die Mail gesendet, ist sie vermutlich im Spam gelandet oder die Adresse stimmt nicht: Siehe *Unzustellbare Adressen*.

## /install fragt nach dem Token

Das Setup-Skript übergibt das Token an `/install` selbst. Fragt die Seite trotzdem, blockiert Ihr Browser vielleicht Cookies. Das Token steht per FTP lesbar in der Datei `.env` im Ordner von Kasmin als `KASMIN_INSTALL_TOKEN=…`. Tippen Sie es in das Feld ein. Mehr: [Das Einmal-Token](technical/installer.md#das-einmal-token-von-install).

## Datenbank gerade nicht erreichbar

Antwortet die Datenbank nicht, zeigt jede Seite *Datenbank gerade nicht erreichbar* (Status 503) und lädt jede Minute neu. Kasmin installiert dann nichts. Eine **leere** Datenbank dagegen führt zum Installer.

Meist ist es eine kurze Störung des Hosters: Warten Sie einige Minuten. Bleibt es so, prüfen Sie im Kundenmenü, ob der Datenbankserver läuft und die Datenbank besteht, und vergleichen Sie die Daten mit der Datei `.env` (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). Ein im Kundenmenü geändertes Passwort muss auch in `.env` stehen.

Den Grund schreibt Kasmin ins Protokoll (siehe unten), höchstens eine Zeile alle 10 Minuten, ohne Host, Benutzer oder Passwort. Die `driver_code` bedeutet:

| `driver_code` | Bedeutung | Prüfen |
| --- | --- | --- |
| 2002 | Verbindung abgelehnt | läuft der Datenbankserver? `DB_HOST`, `DB_PORT` |
| 2005 | unbekannter Host | `DB_HOST` |
| 2006, 2013 | Verbindung verloren | meist kurze Störung: warten |
| 1045 | Zugriff verweigert | `DB_USERNAME`, `DB_PASSWORD` |
| 1049 | unbekannte Datenbank | `DB_DATABASE` |
| 1040 | zu viele Verbindungen | warten oder den Hoster fragen |

## Fehlerdetails und Protokoll

**Das Protokoll** liegt im Ordner `storage/logs/` (per FTP lesbar): eine Datei pro Tag (`laravel-2027-03-01.log`), 14 Tage lang aufbewahrt, nur Warnungen und Fehler. Es enthält nie Namen, E-Mail-Adressen oder andere Werte aus Abfragen: Bei Datenbankfehlern stehen nur Fehlercode, Abfrage mit Platzhaltern und die Stelle im Programm. Das Setup-Skript schreibt dazu `LOG_STACK=daily`, `LOG_DAILY_DAYS=14` und `LOG_LEVEL=warning` in die `.env`. Zeigt der Systemstatus die Warnung *Protokoll*, korrigieren Sie diese Zeilen per FTP.

**Fehlerdetails (`APP_DEBUG`).** Mit `APP_DEBUG=true` zeigt jede Fehlerseite ihre Details **allen** Besucherinnen und Besuchern, auch Daten von Personen. Das Setup-Skript schreibt `APP_DEBUG=false`. Wer `.env.example` von Hand kopiert, bekommt `true`. Der Systemstatus zeigt dann einen roten Fehler, und die Administratorinnen und Administratoren bekommen eine Benachrichtigung. Setzen Sie in der `.env` `APP_DEBUG=false` und `APP_ENV=production`. Kasmin ändert diese Zeile nie selbst.

**Eine fehlgeschlagene Buchung** zeigt Kasmin als Systemmeldung *Eine Buchung ist fehlgeschlagen*, mit dem Grund, wenn eine Regel der Buchhaltung sie verhindert hat (z. B. *die Periode ist abgeschlossen*). Die Meldung nennt nie Namen, nur Art und Nummer oder Datum des Belegs. Wer es ist, sehen Sie unter *Buchungsperioden* bei **Fehlende Belege buchen**.

## Verwandte Themen

- [Webspace Schritt für Schritt](web-hosting.md)
- [Cronjob](cron.md)
- [E-Mail-Versand](mail-server.md)
- [Voraussetzungen](technical/requirements.md)
