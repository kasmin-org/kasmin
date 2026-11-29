# Kasmin installieren

> **⚠️ Kasmin ist in Entwicklung und sollte noch nicht verwendet werden.** Eine erste Version, die sich für Tests und den
> Echtbetrieb eignet, ist spätestens für Jänner 2027 geplant; ab welcher Version das gilt, steht dann im
> [README](https://github.com/kasmin-org/kasmin#readme). Bis dahin kann eine Version Datenstrukturen ändern oder
> entfernen, ohne dass ein Update möglich ist.

Kasmin ist eine Open-Source-**Vereinsverwaltung für Vereine mit Veranstaltungen, besonders Kinder- und Jugendlager**:
Personen, Erziehungsberechtigte und Kinder, Mitgliedschaften, Veranstaltungen mit Anmeldungen, Wartelisten und Sicherheitsblättern,
Rechnungen, Buchhaltung und Aussendungen. Auch Vereine ohne Kinderlager verwenden es – das Lager ist seine Stärke,
keine Bedingung.

Voraussetzungen: PHP 8.3 oder neuer mit 128 MB Speicher und den üblichen Erweiterungen, MariaDB oder MySQL mit
**InnoDB** (der Standard beider; die Installer lehnen einen Server ohne InnoDB ab) und ein Cronjob. Die
ganze Liste, mit dem Zweck jedes Punktes, steht unter [Hosting](hosting.md#was-der-server-bieten-muss); das Skript zur
Einrichtung prüft sie, bevor es beginnt.

## Auf gewöhnlichem Webhosting (empfohlener Weg)

1. Legen Sie in der Verwaltungsoberfläche Ihres Hostings eine leere MariaDB-/MySQL-Datenbank an.
2. Laden Sie `installer/kasmin-setup.php` aus dem Repository herunter und laden Sie die Datei auf Ihren Webspace hoch.
3. Öffnen Sie sie im Browser. Sie zeigt, wo der Zugangscode liegt: in der Datei `kasmin-setup-code.txt` neben dem Skript
   (lesen Sie sie über FTP). So kann nur installieren, wer Zugriff auf den Webspace hat.
4. Wählen Sie eine Version (die letzten 10 Versionen werden mit Datum und Änderungen angeführt) – oder, nur zum Testen, haken Sie den
   *Entwicklungsmodus* an und wählen Sie einen Branch.
5. Geben Sie das Zielverzeichnis und die Daten der Datenbank ein. Das Skript lädt das Paket herunter, **prüft seine SHA-256-Prüfsumme**,
   entpackt es und schreibt die Konfigurationsdatei `.env`.
6. Richten Sie das Wurzelverzeichnis Ihrer Domain auf den Ordner `public` im Zielverzeichnis und öffnen Sie `/install`:
   Name der Organisation, **Sprache** (Deutsch oder Englisch – die eine Sprache der Installation, siehe
   [System](system.md#sprache)), **Standardinhalte** in dieser Sprache (oder keine – nicht empfohlen) und die erste
   Person mit Administrationsrechten. Bestätigen Sie unter dem Formular den [Haftungsausschluss](#haftungsausschluss);
   ohne Bestätigung wird nichts installiert. Der Installer prüft auch, dass die Datenbank InnoDB kann, und bricht sonst
   mit einer klaren Meldung ab.
7. Nach der ersten Anmeldung: **den Schlüssel der Installation sichern** (*Administration → System → Systemstatus →
   Schlüssel sichern*). Er ist in keinem Backup enthalten; ohne ihn lassen sich Sicherheitsblätter und IBANs nach dem
   Verlust des Servers nicht mehr lesen – siehe [System → Schlüssel sichern](system.md#schlüssel-sichern). Kasmin
   erinnert die Administrator:innen, bis es erledigt ist.

## Mit Docker

Das Image beruht auf Alpine Linux (derzeit 3.24) mit Apache und PHP 8.5 und ist so klein wie möglich; jeder Build
installiert alle verfügbaren Sicherheitsupdates. `bash` und `vim` sind für die Wartung enthalten (`docker exec -it <container> bash`).

Images: `ghcr.io/kasmin-org/kasmin:<version>` (und `latest` für die neueste Version; `<branch>` und `sha-<commit>`
für Test-Builds). Alles lässt sich mit Umgebungsvariablen einstellen, auch das Zertifikat: siehe [Docker](docker.md).

## Auf der Kommandozeile

```sh
php kasmin-setup.php --target=/srv/kasmin --db-host=localhost --db-name=kasmin --db-user=kasmin --db-password=…
cd /srv/kasmin && php artisan kasmin:install
```

`kasmin:install` zeigt den Haftungsausschluss und fragt nach der Bestätigung; `--accept-disclaimer` bestätigt ihn ohne
Frage (für Skripte). Ein Skript ohne Terminal, das die Option nicht mitgibt, installiert trotzdem, und eine
Administratorin oder ein Administrator bestätigt den Haftungsausschluss auf der Systemseite (*Über Kasmin*).

`php kasmin-setup.php --list` zeigt die Versionen, `--list-branches` die Entwicklungs-Builds, `--release=v0.1.0` oder
`--branch=develop` wählt eine aus, `--source=file.zip` installiert ein lokales Paket (das verwenden die CI-Tests).

Upgrades: siehe [upgrading.md](upgrading.md).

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
[System](system.md#über-kasmin-und-der-haftungsausschluss)). Die Lizenz schließt Gewährleistung und Haftung schon aus,
soweit das Gesetz es erlaubt; dieser Text sagt es noch einmal deutlich. Er ist keine Rechtsberatung – wer Sicherheit
braucht, lässt ihn juristisch prüfen.

Was der Betrieb von Kasmin praktisch bedeutet: das [Backup außerhalb des Servers](upgrading.md#eine-kopie-außerhalb-des-servers)
einrichten, [den Schlüssel sichern](system.md#schlüssel-sichern), PHP und Kasmin aktuell halten und einmal eine
Wiederherstellung ausprobieren.
