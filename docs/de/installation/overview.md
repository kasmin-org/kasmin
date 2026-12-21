# Kasmin installieren

Kasmin wird in einem Assistenten mit sieben Schritten installiert, ganz im Browser – ohne Kommandozeile. Wählen Sie Ihren Weg:

## Auf Webhosting (empfohlen)

Laden Sie `kasmin-setup.php` hoch und öffnen Sie es im Browser; es führt durch die Schritte 1–3 (Voraussetzungen, Datenbank,
Version) und öffnet dann den Installationsassistenten mit den Schritten 4–7 (Organisation, Mailserver, erste Person mit
Administrationsrechten, Inhalte). Jeder Klick: [Installation auf Webhosting](web-hosting.md). Die neueste
Version des Skripts: [kasmin-setup.php](https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php).

Das ZIP-Paket schon selbst entpackt? Öffnen Sie `https://<Ihre Domain>/setup.php` – es prüft die Dateien und macht mit der
Datenbank weiter.

## Mit Docker

Starten Sie den Container mit den Variablen aus [Docker](docker.md); er installiert sich selbst oder zeigt die Adresse des
Installers in seinem Protokoll.

## Auf der Kommandozeile

`php kasmin-setup.php --target=… --db-host=…` entpackt, `php artisan kasmin:install` installiert – beides in den
[technischen Details](technical/installer.md#auf-der-kommandozeile).

## Nach der Installation

Richten Sie den **Cronjob** ein – die letzte Seite des Installers zeigt die fertigen Befehle
([Hosting](#der-cronjob-erforderlich)) – und melden Sie sich mit dem Link aus der Mail an
([Erste Anmeldung](../getting-started/first-setup.md)).

[Technische Details →](technical/installer.md)

## Hosting

Was Ihr Webhosting für Kasmin braucht, und die zwei Dinge, die Sie dort selbst einrichten: den Ordner der Domain und den
Cronjob. Gründe, Messwerte und alle Grenzen stehen unter [Betrieb & Technik → Hosting](technical/requirements.md).

### Was der Server bieten muss

- **PHP 8.3** oder neuer mit den üblichen Erweiterungen – das Setup-Skript prüft sie in Schritt 1, danach der Systemstatus
- **`memory_limit` 128 MB** (256 MB empfohlen) und **`max_execution_time` 30 Sekunden**
- **MariaDB 10.11 oder MySQL 8.4** oder neuer mit **InnoDB**
- einen **Cronjob** alle 5 Minuten (siehe unten) und **HTTPS** für die Domain

Die vollständige Liste, wofür jede Erweiterung gebraucht wird: [Technische Details](technical/requirements.md#was-der-server-bieten-muss).

### Der Ordner der Domain (public/)

Das Setup-Skript entpackt Kasmin in den Ordner, auf den Ihre Domain zeigt; seine `.htaccess` leitet jede Anfrage an den
Unterordner `public/` weiter. Auf Apache und LiteSpeed ist nichts zu tun. Auf **nginx** (oder einem anderen Server, der
`.htaccess` nicht beachtet) stellen Sie die Domain auf `…/public` – [wie](technical/requirements.md#der-ordner-der-domain-public).

### Der Cronjob (erforderlich)

<a id="cron"></a>

Ohne Cronjob **verlässt keine Mail Kasmin**. Kasmin zeigt die fertigen Befehle Ihrer Installation mit Kopier-Knopf: auf der
letzten Seite des Installers und unter *Administration → Systemstatus → Cronjob → Cronjob einrichten*.

1. Öffnen Sie die Cronjob-Verwaltung Ihres Hostings (oft *Cronjobs*, *Zeitgesteuerte Aufgaben* oder *Geplante Aufgaben*).
2. **Mit Befehl:** Fügen Sie die kopierte Zeile ein, oder – wenn es nur ein Feld für den Befehl gibt – den Teil nach
   `*/5 * * * *` und wählen Sie *alle 5 Minuten*. **Mit Adresse (URL):** Fügen Sie die kopierte Web-Cron-Adresse ein und wählen
   Sie *alle 5 Minuten*.
3. Nach 5 Minuten zeigt der Systemstatus *Cronjob: zuletzt vor …*.

Keine Cronjob-Verwaltung in Ihrem Paket? Ein kostenloser Web-Cron-Dienst (z. B. cron-job.org) ruft die Adresse für Sie auf.

[Technische Details →](cron.md)
