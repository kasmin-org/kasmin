# Kasmin installieren

Kasmin wird in einem Assistenten mit sieben Schritten installiert, ganz im Browser – ohne Kommandozeile. Wählen Sie Ihren Weg:

## Auf Webhosting (empfohlen)

Laden Sie `kasmin-setup.php` hoch und öffnen Sie es im Browser; es führt durch die Schritte 1–3 (Voraussetzungen, Datenbank,
Version) und öffnet dann den Installationsassistenten mit den Schritten 4–7 (Organisation, Mailserver, erste Person mit
Administrationsrechten, Inhalte). Jeder Klick: [Installation auf Webhosting](../getting-started/web-hosting.md). Die neueste
Version des Skripts: [kasmin-setup.php](https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php).

Das ZIP-Paket schon selbst entpackt? Öffnen Sie `https://<Ihre Domain>/setup.php` – es prüft die Dateien und macht mit der
Datenbank weiter.

## Mit Docker

Starten Sie den Container mit den Variablen aus [Docker](docker.md); er installiert sich selbst oder zeigt die Adresse des
Installers in seinem Protokoll.

## Auf der Kommandozeile

`php kasmin-setup.php --target=… --db-host=…` entpackt, `php artisan kasmin:install` installiert – beides in den
[technischen Details](../operations/installation.md#auf-der-kommandozeile).

## Nach der Installation

Richten Sie den **Cronjob** ein – die letzte Seite des Installers zeigt die fertigen Befehle
([Hosting](hosting.md#der-cronjob-erforderlich)) – und melden Sie sich mit dem Link aus der Mail an
([Erste Anmeldung](../getting-started/first-login.md)).

[Technische Details →](../operations/installation.md)
