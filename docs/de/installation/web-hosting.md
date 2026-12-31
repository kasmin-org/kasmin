# Webspace Schritt für Schritt

## Wofür ist das?

So installieren Sie Kasmin auf normalem Webspace, im Browser und ohne Kommandozeile. Ein Assistent führt Sie durch sieben Schritte. Eine Leiste oben zeigt, wo Sie stehen. Zurück geht immer, weiter erst, wenn ein Schritt stimmt.

## Was brauche ich vorher?

- einen **FTP-Zugang** (oder den Dateimanager Ihres Hosters) und das **Kundenmenü** des Hosters
- eine **eigene Domain oder Subdomain mit HTTPS** und einen **leeren Ordner**, auf den sie zeigt (z. B. `kasmin.example.org`)
- eine **leere Datenbank** (MariaDB oder MySQL). Legen Sie sie im Kundenmenü an, oft unter *Datenbanken* oder *MySQL*. Notieren Sie Server (meist `localhost`), Name, Benutzer und Passwort.
- die Zugangsdaten eines **Postfachs**, von dem Kasmin Mails senden soll: Postausgangsserver, Benutzername, Passwort
- etwa 20 Minuten

## Beispiel

Der Sportverein Beispieltal installiert auf `kasmin.example.org`. Die Datenbank heißt `kasmin01`, der Benutzer `kasmin01`, der Server `localhost`. Gesendet wird über das Postfach `kasmin@example.org`.

## So geht’s

### 1. Das Setup-Skript hochladen

1. Laden Sie [`kasmin-setup.php`](https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php) herunter. Diese Adresse liefert immer die neueste Version.
2. Laden Sie die Datei per FTP in den leeren Ordner der Domain.
3. Öffnen Sie `https://kasmin.example.org/kasmin-setup.php` im Browser.
4. Die Seite prüft PHP, die PHP-Erweiterungen und die Schreibrechte. Ist alles grün, kreuzen Sie *Ich habe den Haftungsausschluss gelesen und akzeptiere ihn.* an und klicken Sie **Weiter**.
5. Steht etwas rot da, schalten Sie es im Kundenmenü ein (z. B. eine neuere PHP-Version) oder fragen Sie den Support Ihres Hosters. Danach laden Sie die Seite neu.

### 2. Die Datenbank eintragen

1. Tragen Sie *Server (Host)* und *Port* ein (meist `localhost` und `3306`), den *Namen der Datenbank*, den *Benutzer* und das *Passwort*.
2. Lassen Sie den *Präfix der Tabellen* auf `kasmin_` (mehr: [Datenbank](technical/database.md)).
3. Liegt die Datenbank auf einem anderen Server, wählen Sie bei *Verschlüsselung der Verbindung* **verschlüsselte Verbindung (TLS)**.
4. Klicken Sie **Prüfen und weiter**.

<a id="access-code"></a>**Die Seite fragt nach einem Zugangscode?** Das passiert, wenn das Skript vor mehr als 60 Minuten hochgeladen wurde oder die Datenbank nicht auf diesem Server liegt. Der Code schützt davor, dass Fremde Kasmin in Ihrem Ordner einrichten. So kommen Sie dazu:

1. Laden Sie die Datei `kasmin-setup-code.php` aus demselben Ordner per FTP herunter (oder öffnen Sie sie im Dateimanager des Hosters). Im Browser zeigt sie nichts.
2. Öffnen Sie sie mit einem Texteditor und tippen Sie den Code (z. B. `K7QD-M3XA-9PWR`) ab.

Einfacher: Laden Sie `kasmin-setup.php` noch einmal hoch. Dann zählen die 60 Minuten von vorn.

### 3. Kasmin herunterladen

1. Die neueste Version ist schon gewählt. Klicken Sie **Herunterladen, prüfen und entpacken**. *Entwicklerversionen* sind nur zum Testen; die Liste zeigt dann Branches mit Entwicklungspaket.
2. Das Skript lädt Kasmin in Stücken von GitHub, prüft Prüfsumme und Signatur (auch [von Hand möglich](technical/signature.md)) und entpackt es. Ein Balken zeigt den Fortschritt. Das dauert einige Minuten.
3. Bricht es ab oder schließen Sie den Browser, öffnen Sie das Skript noch einmal. Es macht dort weiter, wo es stand.
4. Am Ende speichert das Skript die Einstellungen (Datei `.env`) und löscht sich. Nach einem kurzen Countdown öffnet sich Schritt 4; **Weiter** öffnet ihn sofort.

Haben Sie das ZIP-Paket von Kasmin schon selbst entpackt? Öffnen Sie dann `https://kasmin.example.org/setup.php`. Es prüft die Dateien, statt sie herunterzuladen.

### 4. Die Organisation eintragen

Tragen Sie den *Namen der Organisation*, das *Land*, die *Währung* und die *Sprache* ein. Die *Öffentliche Adresse dieser Installation* ist vorausgefüllt: Prüfen Sie sie. Alle Links in Mails führen dorthin. Klicken Sie **Weiter**.

### 5. Die erste Person mit Administrationsrechten anlegen

Tragen Sie Ihren Vornamen, Ihren Nachnamen und Ihre E-Mail-Adresse ein. Mit dieser Adresse melden Sie sich später an. Klicken Sie **Weiter**.

### 6. Den E-Mail-Versand einrichten

Kasmin hat keine Passwörter: Alle melden sich mit einem Link oder Code aus einer Mail an. Darum muss der Versand funktionieren, bevor es weitergeht. Kasmin schickt Ihnen einen Code und prüft so den Versand und Ihre Adresse zugleich.

Lassen Sie **Über einen Mailserver** gewählt, und tragen Sie den Postausgangsserver (SMTP) des Postfachs ein:

1. *Server (Host)*: Kasmin schlägt den Mailserver Ihrer Domain vor, mit Herkunft unter dem Feld. Die Daten nennt Ihr Hoster, oft in der Hilfe für Mailprogramme.
2. *Verschlüsselung*: Nehmen Sie **STARTTLS** mit Port 587 oder **SSL/TLS** mit Port 465. Der Port passt sich an. „Keine Verschlüsselung“ nur, wenn der Mailserver auf demselben Server liegt.
3. Tragen Sie *Benutzername* (oft die Mailadresse), *Passwort*, *Absenderadresse* und *Absendername* ein.
4. Klicken Sie **Code senden**. Stimmt etwas nicht, sagt Kasmin, was. Sonst bekommen Sie eine Mail mit einem Code aus sechs Zeichen, zum Beispiel `K7M-2QX`.
5. Tragen Sie ihn bei *Code aus der Mail* ein, und klicken Sie **Weiter**. Der Code gilt 30 Minuten.

**Es kommt keine Mail an?** Sehen Sie im Spam-Ordner nach, und warten Sie ein paar Minuten: Manche Mailserver nehmen Mails von neuen Absendern erst beim zweiten Versuch an. Nach einer Minute geht **Neu senden**. Ist Ihre Adresse falsch geschrieben, klicken Sie **Adresse ändern**. Was Sie eingetragen haben, bleibt.

**Direkt von diesem Server** ist nur für Fachleute mit eigenem Server. Kasmin prüft dann zuerst Port 25, den Servernamen, SPF und DKIM und sagt, was fehlt ([Direkt versenden](mail-server.md#direkt-versenden)). Ein neuer Eintrag im DNS braucht manchmal Stunden. Sie können die Seite schließen und bis zu einem Tag später im selben Browser weitermachen: Öffnen Sie `https://kasmin.example.org/install`. Fragt die Seite dann nach dem Einmal-Token, steht es in der Datei `.env` ([das Einmal-Token](technical/installer.md#das-einmal-token-von-install)). Der DKIM-Schlüssel bleibt in jedem Fall derselbe.

### 7. Die Inhalte wählen und installieren

1. Wählen Sie, womit Sie beginnen: **Verein**, **Verein mit Kindern** oder **Ferienlager**. Alles lässt sich später ändern. Was jede Wahl anlegt, steht unter [Vorlagen](technical/installer.md#vorlagen).
2. Wählen Sie bei *Buchhaltung verwenden?*, ob Sie die Buchhaltung in Kasmin führen. *Nein, nur Rechnungen* ist vorgewählt und lässt sich später ändern.
3. Klicken Sie **Installieren**. Die Seite richtet die Datenbank in Etappen ein (*Datenbank einrichten 4/9*, dann *Inhalte anlegen*). Lassen Sie sie offen, bis *Kasmin ist installiert* erscheint. Bricht etwas ab, laden Sie die Seite neu: Es geht dort weiter, wo es stand.

### Danach: den Cronjob einrichten

Die letzte Seite zeigt die fertigen Befehle Ihrer Installation mit Kopier-Knopf. Richten Sie damit den [Cronjob](cron.md) ein. Ohne ihn verlässt keine Mail Kasmin.

### Danach: Kasmin öffnen

Klicken Sie **Kasmin öffnen**. Sie sind gleich angemeldet. Der Knopf gilt einmal und eine Stunde lang. Weiter mit [Ihr Verein in einer Stunde](../getting-started/first-setup.md). Sichern Sie auch den [Schlüssel der Installation](backup.md#schlüssel-sichern).

## Typische Fehler

- **Zugangscode verlangt, aber die Datei zeigt nichts.** Das ist richtig: Laden Sie sie per FTP herunter, statt sie im Browser zu öffnen.
- **„Der Ordner ist nicht leer“.** Kasmin entpackt nur in einen leeren Ordner. Legen Sie einen neuen an.
- **Nichts passiert nach „Installieren“.** Lassen Sie die Seite offen oder laden Sie sie neu.
- **Der Code kommt nicht an.** Sehen Sie im Spam-Ordner nach, warten Sie ein paar Minuten, und prüfen Sie die Adresse aus Schritt 5. Mehr: [Typische Fehler beim E-Mail-Versand](mail-server.md#typische-fehler).

Mehr unter [Probleme und Lösungen](troubleshooting.md).

## Verwandte Themen

- [Cronjob](cron.md)
- [E-Mail-Versand](mail-server.md)
- [Probleme und Lösungen](troubleshooting.md)
- [Für Techniker:innen: der Installer](technical/installer.md)
