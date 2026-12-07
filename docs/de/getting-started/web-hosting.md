# Installation auf Webhosting

Der empfohlene Weg: gewöhnliches Webhosting, keine Kommandozeile. Sie brauchen FTP-Zugang (oder den Dateimanager Ihres
Hostings), das Kundenmenü für Datenbank, Domain und Cronjob und etwa 20 Minuten. Ein Assistent führt durch sieben Schritte; eine
Leiste oben zeigt, wo Sie stehen – zurück geht immer, weiter erst, wenn ein Schritt stimmt.

```text
 kasmin-setup.php:  1 Voraussetzungen · 2 Datenbank · 3 Version   →   /install:  4 Organisation · 5 Mailserver · 6 Administrator:in · 7 Inhalte
```

**Vorher:** Legen Sie einen leeren Ordner für eine eigene Domain oder Subdomain an (z. B. `kasmin.example.org`, mit HTTPS) und
eine leere **MariaDB- oder MySQL-Datenbank** im Kundenmenü Ihres Hostings; notieren Sie Server (oft `localhost`), Name,
Benutzer und Passwort.

## 1. Voraussetzungen

1. Laden Sie [`kasmin-setup.php`](https://github.com/kasmin-org/kasmin/releases/latest/download/kasmin-setup.php) herunter –
   diese Adresse liefert immer die neueste Version.
2. Laden Sie es per FTP in den leeren Ordner der Domain und öffnen Sie `https://kasmin.example.org/kasmin-setup.php`.
3. Die Seite zeigt PHP, die PHP-Erweiterungen und die Schreibrechte – alles grün? Haken Sie den **Haftungsausschluss** an und
   klicken Sie **Weiter**. Etwas rot: im Kundenmenü einschalten (z. B. die PHP-Version) oder den Support fragen.

## 2. Datenbank

<a id="database"></a>Tragen Sie Server und Port (`localhost`, `3306`), Name der Datenbank, Benutzer und Passwort ein; lassen
Sie den Präfix `kasmin_`. Eine Datenbank auf einem anderen Server: wählen Sie **verschlüsselte Verbindung (TLS)**. Klicken Sie
**Prüfen und weiter**.

<a id="access-code"></a>**Die Seite fragt nach einem Zugangscode** (nach 60 Minuten oder für eine Datenbank, die nicht auf
diesem Server liegt): Laden Sie die Datei `kasmin-setup-code.php` neben dem Skript **per FTP** herunter, öffnen Sie sie mit
einem Texteditor und tippen Sie den Code ab. Im Browser zeigt die Datei nur „Diese Datei ist nur per FTP abrufbar“.

## 3. Version

Die neueste Version ist gewählt. Klicken Sie **Herunterladen, prüfen und entpacken** – ein Balken zeigt den Fortschritt (in
Stücken von 5 MB geladen, dann geprüft und entpackt). Bricht es ab oder schließen Sie den Browser, öffnen Sie das Skript
erneut: Es macht dort weiter, wo es stand. Am Ende löscht sich das Skript und öffnet Schritt 4. Eine rot angezeigte Version
passt nicht zu Ihrem Server; der Text sagt, warum.

Das ZIP-Paket stattdessen selbst entpackt? Öffnen Sie `https://kasmin.example.org/setup.php`: Es prüft die Dateien, statt sie
herunterzuladen.

## 4. Organisation

Der Name Ihrer Organisation, die Adresse von Kasmin (vorausgefüllt, bitte prüfen) und die Sprache. **Weiter.**

## 5. Mailserver

Kasmin schickt den Anmeldelink per E-Mail, tragen Sie also den Postausgangsserver (SMTP) des Postfachs ein, von dem Kasmin
sendet:

- **Server** – oder klicken Sie einen Vorschlag neben dem Feld an (z. B. `mail.example.org` oder den Namen des Servers Ihres
  Hostings); der **Port** daneben (anfangs 25).
- **Verschlüsselung:** SSL/TLS (meist 465), STARTTLS (meist 25 oder 587) oder keine – nur für den Mailserver Ihres Hostings auf
  demselben Server; sonst warnt ein gelber Hinweis.
- Benutzername, Passwort, Absender (vorgeschlagen: `kasmin@` und Ihre Domain, „Organisation via Kasmin“).

**Prüfen und weiter** meldet sich am Server an; mit einer Adresse in *Testmail senden an* schickt es auch eine Testmail.

## 6. Erste Person mit Administrationsrechten

Ihr Name und Ihre E-Mail-Adresse – dorthin geht der Anmeldelink. **Weiter.**

## 7. Standardinhalte und Buchhaltung

Mit oder ohne Kinder, Standardinhalte (empfohlen) und die Buchhaltung (*Nein, nur Rechnungen* ist gewählt; *Ja* zeigt Budgets,
Kostenstellen und Fonds). Klicken Sie **Installieren**.

## Den Cronjob einrichten

Die letzte Seite zeigt **die fertigen Befehle Ihrer Installation** mit Kopier-Knopf. Tragen Sie einen davon in der
Cronjob-Verwaltung Ihres Hostings ein, alle 5 Minuten – [wo und wie](../admin/hosting.md#der-cronjob-erforderlich). Ohne ihn
verlässt keine Mail Kasmin.

## Nächster Schritt

Melden Sie sich mit dem Link aus der Mail an: [Erste Anmeldung](first-login.md). Etwas klappt nicht:
[Typische Probleme bei der Installation](../admin/installation-problems.md).

[Technische Details →](../operations/installation.md)
