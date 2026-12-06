# Installation auf Webhosting

Das ist der empfohlene Weg: gewöhnliches Webhosting, keine Kommandozeile. Sie brauchen FTP-Zugang (oder den Dateimanager
Ihres Hosters), die Verwaltung Ihres Hostings für Datenbank, Domain und Cronjob und etwa 30 Minuten. Die
Mindestanforderungen stehen in [Erste Schritte](overview.md#was-sie-brauchen); alle Einzelheiten der Installation in
[Installation](../admin/installation.md).

```text
 1 Datenbank  2 Skript hochladen  3 Zugangscode  4 entpacken  5 Domain → public/  6 Mail in .env  7 /install  8 Cronjob
   Verwaltung       FTP              FTP          Browser        Verwaltung          FTP          Browser    Verwaltung
```

## 1. Eine Datenbank anlegen

Legen Sie in der Verwaltung Ihres Hostings eine **leere MariaDB- oder MySQL-Datenbank** an (MariaDB 10.11 / MySQL 8.4
oder neuer) und notieren Sie **Host** (oft `localhost`), **Name der Datenbank**, **Benutzer** und **Passwort**. Ein
Passwortmanager, der 20 oder mehr zufällige Buchstaben und Ziffern erzeugt, ist eine gute Wahl; vermeiden Sie
Anführungszeichen, Zeilenumbrüche und die Wörter `true`, `false`, `empty` und `null` als Passwort.

**Nur eine Datenbank im Paket?** Kasmin läuft am besten in einer eigenen Datenbank – legen Sie eine weitere an, wenn Ihr
Hosting das zulässt. Wenn nicht, kann Kasmin die Datenbank mit Ihrer Website oder einer anderen Anwendung teilen: Das
Setup-Skript schlägt den **Präfix der Tabellen** `kasmin_` vor (lassen Sie ihn so), Kasmin fasst dann nur seine eigenen
Tabellen an, auch beim Sichern und Wiederherstellen. Einzelheiten, Gründe und Grenzen: [Datenbank](../admin/database.md).

## 2. Das Setup-Skript hochladen

1. Laden Sie [`kasmin-setup.php`](https://raw.githubusercontent.com/kasmin-org/kasmin/main/installer/kasmin-setup.php)
   herunter (die Datei `installer/kasmin-setup.php` des Repositorys).
2. Laden Sie sie per FTP in den Ordner, den Ihre Domain zeigt, z. B. `htdocs/` oder `www/`.
3. Öffnen Sie sie im Browser: `https://lager.example.org/kasmin-setup.php`. Die Seite *Kasmin Setup* prüft die
   **Voraussetzungen** (PHP-Version, Erweiterungen, Schreibrechte) und zeigt für jede ein ✓ oder ✗. Oben rechts wechseln
   Sie zwischen *Deutsch* und *English*.

## 3. Den Zugangscode per FTP lesen

Die Seite fragt nach einem **Zugangscode**. Das Skript hat ihn gerade in die Datei `kasmin-setup-code.php` neben sich
geschrieben. Laden Sie diese Datei per FTP herunter (oder öffnen Sie sie im Dateimanager Ihres Hosters) – im Browser zeigt
sie nichts:

```
<?php exit; /* Kasmin set-up – this file shows nothing in the browser. Read it via FTP.
Access code: K7QD-M3XA-9PWR
…
```

Geben Sie den Code ein (Groß- und Kleinschreibung und die Bindestriche spielen keine Rolle) und tippen Sie auf
**Weiter**. Nur wer Zugang zu Ihrem Webspace hat, kann ihn lesen – das ist der Schutz des Skripts. Ein falscher Code wird
erst nach einigen Sekunden beantwortet. Die Seite bleibt 30 Minuten offen; danach fragt sie wieder nach dem Code. Mehr:
[Der Zugangscode des Setup-Skripts](../admin/installation.md#der-zugangscode-des-setup-skripts).

## 4. Herunterladen, prüfen und entpacken

Jetzt lädt die Seite die Versionen von Kasmin von GitHub und zeigt das Formular:

| Feld | Was Sie eintragen |
|---|---|
| **Version** | die neueste (ganz oben); die Links darunter zeigen die Änderungen. Der *Entwicklungsmodus* ist nur für Tests |
| **Zielverzeichnis** | wohin Kasmin kommt; vorgeschlagen ist ein Ordner `kasmin` neben dem Ordner des Skripts. Besser **außerhalb** des Ordners, den die Domain zeigt; der Ordner muss leer sein |
| **Driver**, **Host**, **Port** | MariaDB oder MySQL, der Host aus Schritt 1 (oft `localhost`), Port `3306` |
| **Datenbankname**, **Benutzer**, **Passwort** | aus Schritt 1 |
| **Adresse der Installation (URL)** | z. B. `https://lager.example.org` – mit `https://`, ohne `/` am Ende |
| *Dieses Setup-Skript danach löschen* | angehakt lassen |

Tippen Sie auf **Herunterladen, prüfen und entpacken**. Das Skript prüft die Datenbank, lädt das Paket über HTTPS aus den
Releases von Kasmin auf GitHub, **prüft seine Prüfsumme**, entpackt es und schreibt die Konfigurationsdatei `.env`. Am
Ende sagt es *Kasmin wurde entpackt nach:* und zeigt eine Adresse wie

```
https://lager.example.org/install?token=3f9c0a…
```

**Notieren Sie diese Adresse.** Sie enthält das **Einmal-Token**, ohne das `/install` nicht startet. Geht sie verloren:
Bis zur Installation steht es auch in der Datei `.env` im Zielverzeichnis, in der Zeile `KASMIN_INSTALL_TOKEN=…` (per FTP
lesbar).

## 5. Die Domain auf den Ordner public zeigen lassen

Stellen Sie in der Verwaltung Ihres Hostings das **Dokumentverzeichnis** (den Ordner der Domain) auf den Ordner `public`
im Zielverzeichnis, z. B. `kasmin/public`. Nur dieser Ordner darf aus dem Internet erreichbar sein: Die Konfiguration mit
dem Datenbank-Passwort liegt eine Ebene darüber. Kann Ihr Hoster das nicht, siehe
[Hosting → Der Ordner der Domain](../admin/hosting.md#der-ordner-der-domain-public).

## 6. Den Mailserver in .env eintragen

Kasmin hat keine Passwörter: Sie melden sich mit einem Link und einem Code an, die Kasmin per Mail schickt. Vor der
ersten Anmeldung braucht Kasmin darum einen Mailserver. Laden Sie die Datei `.env` aus dem Zielverzeichnis per FTP
herunter, öffnen Sie sie mit einem Texteditor und **ändern** Sie die Zeilen, die mit `MAIL_` beginnen (sie sind schon da
– ändern Sie sie, fügen Sie sie nicht ein zweites Mal hinzu):

```ini
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.example.org
MAIL_PORT=465
MAIL_USERNAME=office@example.org
MAIL_PASSWORD="Ihr Postfach-Passwort"
MAIL_FROM_ADDRESS=office@example.org
MAIL_FROM_NAME="Beispiel-Lager"
```

- `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`: der SMTP-Zugang Ihres Postfachs (Ihr Hoster oder Mailanbieter nennt
  ihn, oft in der Hilfe für Mailprogramme).
- Port **465** mit `MAIL_SCHEME=smtps`; für Port **587** (STARTTLS) schreiben Sie `MAIL_SCHEME=smtp` und `MAIL_PORT=587`.
- Setzen Sie das Passwort in doppelte Anführungszeichen; darin schreiben Sie `\"` für ein Anführungszeichen und `\\` für
  einen Backslash.

Laden Sie die Datei wieder hoch (sie behält ihren Namen `.env`). Nach der ersten Anmeldung tragen Sie das Mailkonto in der
Verwaltung ein ([Erste Anmeldung](first-login.md#3-prüfen-dass-mails-ankommen)); ab dann gilt dieses.

## 7. Im Browser installieren

Öffnen Sie die Adresse mit dem Token aus Schritt 4. Die Seite *Kasmin installieren* zeigt die Voraussetzungen des
Servers und fragt nach:

| Feld | Bedeutung |
|---|---|
| **Name der Organisation** | z. B. *Beispiel-Lager*; auf Rechnungen, Mails und der Startseite |
| **Sprache** | Deutsch oder Englisch – die eine Sprache der Installation (Oberfläche, Mails, Dokumente) |
| **Vorlage** | *Kinder- und Jugendlager* (Kinder, Erziehungsberechtigte, Sicherheitsblatt) oder *Verein ohne Kinder* – beides lässt sich später ändern ([Vorlagen](../admin/installation.md#vorlagen)) |
| **Standardinhalte** | *Standardinhalte in der gewählten Sprache einrichten* (Formulare wie das Sicherheitsblatt, Mailvorlagen, Automatisierungen, Rollen); *Keine Standardinhalte* ist nicht empfohlen |
| **Buchhaltung verwenden?** | *Ja* führt die Bücher (Perioden, Buchungen, Auslagen); *Nein, nur Rechnungen*, wenn Sie die Bücher anderswo führen ([Buchhaltung](../admin/installation.md#buchhaltung)) |
| **Name der ersten Person mit Administrationsrechten**, **E-Mail-Adresse der ersten Person mit Administrationsrechten** | Sie: Mit dieser Adresse melden Sie sich an |

Lesen Sie den **Haftungsausschluss** unter dem Formular, haken Sie ihn an und tippen Sie auf **Installieren**. Es folgt
die Seite *Kasmin ist installiert*; das Token ist verbraucht und `/install` für immer geschlossen.

## 8. Den Cronjob einrichten

**Ohne Cronjob verlässt keine Mail Kasmin** (außer den Anmeldemails), und nichts passiert rechtzeitig. Richten Sie ihn
jetzt ein:

1. Erzeugen Sie ein Token: mindestens **32 zufällige Zeichen** (Buchstaben und Ziffern, z. B. aus einem Passwortmanager).
2. Tragen Sie es in `.env` (per FTP wie in Schritt 6) als neue Zeile ein: `KASMIN_HOOK_TOKEN=…`.
3. Legen Sie in der Verwaltung Ihres Hostings einen Cronjob an, der diese Adresse **alle 5 Minuten** aufruft (jede
   Minute ist schneller):

   ```
   https://lager.example.org/system/cron?token=IHR_TOKEN
   ```

4. Öffnen Sie die Adresse einmal im Browser: Die Antwort muss ein kurzer JSON-Text mit `"ok":true` sein.

Die Einzelheiten, ein Beispiel für all-inkl.com und die typischen Fehler (404, 301/302, die Anmeldeseite statt JSON)
stehen in [Hosting → Der Cronjob](../admin/hosting.md#der-cronjob-erforderlich). Das Token ist ein Passwort: Schreiben Sie
es nicht in Tickets, Screenshots oder Chats.

## Nächster Schritt

[Erste Anmeldung](first-login.md): anmelden, Mails und Systemstatus prüfen und den Schlüssel der Installation sichern.
