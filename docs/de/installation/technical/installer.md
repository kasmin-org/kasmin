# Installer im Detail

Die Anleitung mit jedem Klick steht unter [Webspace Schritt für Schritt](../web-hosting.md); hier steht, was darunter geschieht.

## Auf gewöhnlichem Webhosting (empfohlener Weg)

Die Installation ist **ein Assistent mit sieben Schritten**: 1–3 im Setup-Skript `kasmin-setup.php` (es gibt noch kein Kasmin, das sie
zeigen könnte), 4–7 im Web-Installer `/install` des entpackten Kasmin. Weiter geht es nur nach einem gültigen Schritt.

- **1 Voraussetzungen:** PHP, Erweiterungen, Schreibrechte, [Haftungsausschluss](#haftungsausschluss). Die Anforderungen stammen aus der
  `requirements.json` des Releases.
- **2 Datenbank:** Zugangsdaten, Präfix, optional TLS: Das Zertifikat wird immer geprüft und die Sitzung auf `Ssl_cipher`
  kontrolliert; ein Server ohne TLS wird abgewiesen. Geprüft werden Anmeldung, InnoDB und Version; erst danach fragt das Skript GitHub.
- **3 Version:** Das Paket kommt in kurzen Etappen (Webhosting bricht Anfragen oft nach 30 Sekunden ab): Herunterladen in Stücken zu
  5 MB, Prüfen ([Signatur](signature.md)), Entpacken in Blöcken zu 500 Einträgen, Verschieben (`.htaccess` zuerst). Der Stand liegt in
  `kasmin-setup-state.php`; nach einem Abbruch geht es dort weiter.

Am Ende löscht sich das Skript samt Code-Datei, schreibt `.env` und übergibt das Einmal-Token an `/install`.

### Der ZIP-Weg

Ein selbst entpacktes Paket enthält das Skript als `public/setup.php`. Es findet Kasmin im Ordner, prüft **jede Datei gegen
`installer/files.sha256`** (findet unvollständige Uploads, schützt nicht vor jemandem mit FTP-Zugang) und macht mit Schritt 2 weiter.
Ist Kasmin eingerichtet (`.env` und `storage/app/private/kasmin-configured.txt`), öffnet `setup.php` nichts mehr (403).

### Schritte 4–7 in /install

- **4 Organisation:** Name, Land (daraus die Währung; vorgewählt nach der Sprache der Seite), [Vorschläge für Postleitzahl und
  Ort](../../people/people.md#postleitzahl-und-ort) (angehakt, sichtbar, wo Kasmin die Postleitzahlen des Landes hat), öffentliche Adresse, Sprache.
- **5** Vorname, Nachname und E-Mail-Adresse der ersten Person mit Administrationsrechten, **6 [E-Mail-Versand](#e-mail-versand)**.
- **7** eine [Vorlage](#vorlagen) und die [Buchhaltung](#buchhaltung) (vorgewählt: *Nein, nur Rechnungen*), dann *Installieren*.

*Installieren* richtet die Datenbank in Etappen ein (*Datenbank einrichten 4/9*, zuletzt die Inhalte in einer Transaktion), weil
Webhosting und Proxys Anfragen früh abbrechen. Eine Anfrage führt höchstens ein Zehntel der Migrationen aus und beginnt nach 6 Sekunden keine neue mehr. Die Antworten liegen bis dahin in `storage/app/private/install-running.json`; solange
die Datei besteht, gilt die Datenbank als nicht installiert, und ein Neuladen macht dort weiter. *Kasmin öffnen* auf der letzten Seite
meldet die erste Person mit Administrationsrechten an (einmal, eine Stunde lang, nur in diesem Browser).

## Der Zugangscode des Setup-Skripts

Das Skript fragt nur in zwei Fällen nach einem Code: **mehr als 60 Minuten nach dem Hochladen** (Änderungszeit der Datei) oder bei
einer Datenbank, die **nicht lokal** ist. Sonst könnte eine fremde Person, die die Seite zuerst findet, Kasmin mit ihrer eigenen
Datenbank in Ihren Ordner installieren. Der Code steht in `kasmin-setup-code.php`, einer PHP-Datei, die im Browser nichts zeigt; lesen
Sie sie per FTP. Mit dem Code bleibt die Sitzung 30 Minuten offen; löschen Sie die Datei, entsteht ein neuer.

- **Falsche Codes** werden nach 2 Sekunden beantwortet, jeder weitere derselben Adresse eine Sekunde später (höchstens 10); höchstens
  3 warten gleichzeitig. Falsche Codes einer Adresse halten andere nie auf.
- **Ohne Code:** höchstens 10 Tests der Datenbank je Adresse und 30 insgesamt in 5 Minuten.
- **GitHub** wird erst nach dem Code oder einer geantworteten Datenbank gefragt, einmal je Aufruf; die Liste bleibt 10 Minuten in der
  Sitzung (GitHub erlaubt 60 Abfragen je Stunde und Adresse).

**Die Datenbank ist lokal**, wenn der Host `localhost`, ein Unix-Socket, eine Loopback-Adresse (`127.0.0.1`, `::1`), eine private
Adresse (`10.x`, `172.16–31.x`, `192.168.x`, `fc00::/7`, `fe80::/10`) oder eine Adresse dieses Webservers (`SERVER_ADDR`, Rechnername,
nie der `Host`-Header) ist. Ein Hostname zählt nur, wenn **jede** Adresse, zu der er führt, lokal ist; ein Name, der sich nicht
auflösen lässt, ist nicht lokal.

### Das Einmal-Token von /install

Zwischen Entpacken und Installieren besteht schon eine Konfiguration. Deshalb verlangt `/install` ein Token (sonst 403 mit einem Feld
dafür); es gilt bis zum Ende der Installation.

| Entpackt mit | Das Token steht |
|---|---|
| Setup-Skript | übergeben per POST an `/install/handover` (nie in einer Adresse); auch als `KASMIN_INSTALL_TOKEN` in `.env`, auf der Kommandozeile als letzte Ausgabezeile |
| ZIP von Hand | `storage/app/private/install-token.txt` (beim ersten Aufruf angelegt; per FTP lesen) |
| Docker | `docker logs kasmin` (`Not installed yet: open https://…/install?token=…`) oder die Variable `KASMIN_INSTALL_TOKEN` |

## E-Mail-Versand

Schritt 6. Ohne Mails kann sich niemand anmelden, darum ist der Schritt **Pflicht**: Weiter geht es nur mit einem Code, den Kasmin auf dem
gewählten Weg an die Adresse aus Schritt 5 geschickt hat. Er beweist den Versand und die Adresse zugleich; nach der Installation gibt es
keine Bestätigungsmail mehr. Gespeichert wird der Weg als Mailkonto; danach ändert ihn nur die Administration unter
*Administration → E-Mail-Versand* ([E-Mail-Versand einrichten](../mail-server.md)).

- **Mailserver:** Server (Hostname), Verschlüsselung (*STARTTLS*, meist 587; *SSL/TLS*, meist 465; *keine* nur für einen Mailserver dieses
  Rechners oder des internen Netzes, sonst Warnung), Port, Benutzername (leer ohne Anmeldung), Passwort (verschlüsselt gespeichert),
  Absender. Das Zertifikat wird immer geprüft. Vorgeschlagen werden der Mailserver der Domain (MX; Microsoft 365 und Google werden zu
  `smtp.office365.com` und `smtp.gmail.com`) und der Name dieses Servers (PTR).
- **Direkt:** Zuerst laufen die [Prüfungen des Direktversands](../mail-server.md#direkt-versenden). Einen Code gibt es erst, wenn Port 25 offen ist und SPF oder DKIM stimmt.
- **Code senden** verbindet, meldet sich an und sendet, höchstens 25 Sekunden lang. Ein Fehler sagt in einem Satz, was zu tun ist (Name, Port,
  Verschlüsselung, Zertifikat, Anmeldung – Microsoft 365: *SMTP AUTH*, Google: App-Passwort –, Absender); die Antwort des Servers steht
  unter *Technische Details*. Bestätigt der Server die Mail nicht rechtzeitig, gilt der Code trotzdem.
- **Der Code** hat sechs Zeichen wie der Anmelde-Code (zum Beispiel `K7M-2QX`) und gilt 30 Minuten, nur für diese Adresse und genau diese Angaben. Nach fünf falschen Versuchen braucht es
  einen neuen. Gespeichert ist nur sein Hash. Höchstens 5 Codes gehen in 15 Minuten an eine Adresse und 20 je Stunde insgesamt, auch über mehrere Browser hinweg.
- **Später weitermachen:** Die Sitzung des Installers hält einen Tag, weil ein Eintrag im DNS Stunden brauchen kann. Der DKIM-Schlüssel liegt
  verschlüsselt in `storage/app/private/install-dkim.json` und bleibt auch in einer neuen Sitzung derselbe. Nach der Installation werden diese Datei und die Sitzungen anderer Browser gelöscht.
- Ein Container füllt die Felder aus `KASMIN_MAIL_*` vor ([Docker](../docker.md)); dann fehlt nur noch der Code. Das
  Passwort daraus geht nur an den Server, für den es angegeben ist; für einen anderen fragt die Seite neu.

**Der Anmeldelink kommt nicht an:** Auf einer Kommandozeile gibt `php artisan kasmin:login-link admin@example.org` ihn aus. Sonst
ändern Sie in phpMyAdmin die Tabelle `mail_accounts` (mit Präfix: `smtp_host`, `smtp_port`, `smtp_encryption` = `ssl` oder `tls`,
`smtp_username`, `from_address`) und fordern den Link neu an. Ein falsches Passwort (verschlüsselt)
lässt sich dort nicht ändern: Installieren Sie neu, in einen leeren Ordner und eine leere Datenbank ([Datenbank](database.md)).

## Auf der Kommandozeile

```sh
php kasmin-setup.php --target=/srv/kasmin --db-host=localhost --db-name=kasmin --db-user=kasmin --db-password=…
cd /srv/kasmin && php artisan kasmin:install
```

Der Zielordner muss leer sein oder fehlen; richten Sie die Domain auf ihn (bei nginx auf `public/`,
[Probleme und Lösungen](../troubleshooting.md)). Einen Zugangscode braucht die Kommandozeile nicht.

- **Setup-Skript:** `--db-driver`, `--db-host` (auch ein Socket-Pfad), `--db-port`, `--db-name`, `--db-user`, `--db-password`,
  `--db-prefix` (`kasmin_`; leer für keinen), `--db-tls [--db-ca=…]`, `--app-url`. `--list` zeigt die Versionen, `--release=v…` wählt
  eine, `--source=datei.zip` installiert ein lokales Paket (mit `datei.zip.sha256` oder `--sha256=`, und wo ein Schlüssel eingetragen
  ist `.minisig` oder `--signature=`; sonst `--allow-unsigned`). Die Ausgabe endet mit der Adresse von `/install` samt
  [Token](#das-einmal-token-von-install).
- **`kasmin:install`:** `--organisation`, `--locale`, `--country`, `--currency`, `--place-directory=yes|no`, `--admin-first-name`, `--admin-last-name`, `--admin-email`,
  `--template=club|children|camp|none`, `--accounting=yes|no`, `--accept-disclaimer` und der Mailserver (`--smtp-host`, `--smtp-port`,
  `--smtp-encryption=ssl|tls|none`, `--smtp-username`, `--smtp-password`, `--mail-from`, `--mail-from-name`; geprüft mit einer Testmail
  an die Administration, `--skip-mail-test` speichert ungeprüft, `--no-mail` installiert ohne). Die Adresse ist damit noch nicht bestätigt: Kasmin erinnert nach der Anmeldung daran und schickt auf Klick eine Mail. Ohne Terminal gelten `camp` und *yes*; ohne
  `--accept-disclaimer` bestätigt die Administration später im Systemstatus.

## Vorlagen

Schritt 7 fragt, womit Sie beginnen. Jede Vorlage enthält die vorige.

| | Verein (`club`) | + Verein mit Kindern (`children`) | + Ferienlager (`camp`) |
|---|---|---|---|
| Kinder und Erziehungsberechtigte | aus | an | an |
| Gesundheitsbogen | – | kurz (Versicherung, Ernährung, Allergien, Medikamente, Fotos) | ausführlich (auch Impfungen, Schwimmen) |
| Sonst | *Mitgliedsnummer* (`M-0001`); Mitgliedsarten Ordentliches, Außerordentliches, Ehrenmitglied; Vorlagen für Veranstaltung mit Anmeldung, Treffen, Generalversammlung; Standard-Automationen (aus) | Veranstaltung für Kinder | Vorlage Ferienlager (Rollen nach Alter, Anzahlung, Geschwisterrabatt) |

Immer angelegt, auch bei *Ohne Standardinhalte* (`none`): Rollen, Kontenplan, Vorlagen für Rechnungen und Briefe, Registrierungsformular.
Alles ist normaler Inhalt; *Administration → Globale Einstellungen* legt Kinder- und Ferienlager-Inhalte später an. Ein Container wählt
mit `KASMIN_TEMPLATE` ([Docker](../docker.md)).

## Buchhaltung

Der Installer fragt nur: *Buchhaltung verwenden?* Bei *Nein* stellt Kasmin nur Rechnungen, Zahlungen und Rückzahlungen. Einschalten
geht jederzeit, ausschalten nur, solange nichts gebucht ist. Budgets, Kostenstellen und Fonds sind anfangs aus
([Kontenplan](../../accounting/chart-of-accounts.md)). Ein selbst installierender Container nimmt *Nein*.

## Haftungsausschluss

> Kasmin ist freie Software unter der GNU Affero General Public License v3.0 (AGPL-3.0): Alle dürfen Kasmin nach den
> Bedingungen dieser Lizenz verwenden, ändern und weitergeben. Kasmin wird so bereitgestellt, wie es ist, ohne jede
> Gewährleistung (Abschnitte 15 und 16 der AGPL). Es besteht kein Anspruch auf Support, Ersatz, Schadenersatz,
> Gewährleistung oder Garantie – weder gegenüber den Entwickler:innen noch gegenüber allen, die an Kasmin mitwirken. Die
> Nutzung erfolgt auf eigene Gefahr, auch bei Datenverlust. Regelmäßige Backups, die außerhalb des Servers aufbewahrt
> werden, und die sichere Aufbewahrung des Schlüssels der Installation sind Sache der Betreiber:innen. Was gesetzlich
> nicht ausgeschlossen werden kann (z. B. die Haftung für Vorsatz oder grobe Fahrlässigkeit), bleibt unberührt.

Alle Installer zeigen ihn vor dem Installieren; die Bestätigung wird gespeichert. Wer ihn wann bestätigt hat, steht unter *Administration → Systemstatus → Über Kasmin*. Er ist keine Rechtsberatung.
Praktisch: [Sicherung außerhalb des Servers](../backup.md) einrichten, [den Schlüssel
sichern](../backup.md#schlüssel-sichern), eine Wiederherstellung üben.
