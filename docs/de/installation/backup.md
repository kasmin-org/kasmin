# Sichern und Wiederherstellen

## Wofür ist das?

Kasmin sichert Ihre Datenbank jede Nacht. Damit ein Server-Ausfall Sie nicht um alle Daten bringt, brauchen Sie zusätzlich zwei Dinge: eine **Kopie außerhalb des Servers** und den **Schlüssel der Installation**, getrennt aufbewahrt.

Der Schlüssel (die Zeile `APP_KEY=…` in der Datei `.env`, in Docker eine Variable oder eine Datei im Volume `storage`) verschlüsselt, was niemand lesen darf, der nur die Datenbank hat: Gesundheitsbögen mit Gesundheitsdaten, IBANs und die Passwörter der Einstellungen. Er steht **absichtlich in keiner Sicherung**.

```text
Sicherung der Datenbank + Schlüssel  →  alles lesbar
Sicherung der Datenbank allein       →  Personen, Veranstaltungen, Rechnungen – aber jeder verschlüsselte Wert
                                         bleibt für immer unlesbar (auch für die Entwickler von Kasmin)
```

Nicht in der Sicherung sind außerdem **hochgeladene Dateien**: Belege, PDFs von Eingangsrechnungen, Dokumente, Logo und Bilder. Sie brauchen eine eigene Kopie ([Hochgeladene Dateien sichern](#hochgeladene-dateien-sichern)).

## Wann nehme ich was?

| Ich will … | Dann … |
| --- | --- |
| nachts gesichert sein | nichts tun: Kasmin sichert um 2:30 ([Cronjob](cron.md) nötig) und behält die letzten 7 Tage |
| nicht alles verlieren, wenn der Server ausfällt | eine [Kopie außerhalb des Servers](#eine-kopie-außerhalb-des-servers-einrichten) einrichten |
| im Notfall alles lesen können | den [Schlüssel sichern](#schlüssel-sichern) |
| Belege und andere Uploads nicht verlieren | den Ordner `storage/app/private` [regelmäßig kopieren](#hochgeladene-dateien-sichern) |
| vor einem Eingriff einen Stand festhalten | **Jetzt sichern** |

## Beispiel

Der Server des Sportvereins Beispieltal mit 240 Personen fällt aus. Die nächtlichen Sicherungen liegen in einer Nextcloud. Auf einem neuen Server stellt die Sicherung 240 Personen, 3 Jahre Veranstaltungen und 1.150 Rechnungen wieder her. Ohne den alten Schlüssel wären die 180 Gesundheitsbögen, die 35 IBANs und das Passwort des Mailkontos nicht lesbar: Alle Familien müssten die Bögen neu ausfüllen. Mit dem gesicherten Schlüssel liest die neue Installation alles wie vorher. Die gescannten Belege kommen nur zurück, wenn der Verein auch den Ordner mit den Uploads kopiert hat.

## So geht’s

### Sicherungen ansehen und jetzt sichern

1. Öffnen Sie *Administration → Datensicherungen*.
2. Klicken Sie **Jetzt sichern**, um sofort eine Sicherung zu schreiben. Mit **Herunterladen** laden Sie eine auf Ihren Computer. Jeder Download steht im Protokoll.
3. Wie viele tägliche Sicherungen bleiben, stellen Sie unter *Administration → Globale Einstellungen → Datensicherung* bei *Tägliche Sicherungen behalten (Tage)* ein. Sicherungen vor einem Update bleiben immer. Der Systemstatus zeigt die letzte.

### Eine Kopie außerhalb des Servers einrichten

Eine Sicherung auf demselben Server hilft nicht, wenn der Server verloren geht. Kasmin kann jede Nacht eine verschlüsselte Kopie in einen Ordner eines Speicherdienstes senden, der **WebDAV** spricht (z. B. Nextcloud oder eine Storage Box).

1. Öffnen Sie *Administration → Globale Einstellungen → Datensicherung* und schalten Sie **Kopie außerhalb des Servers** ein. Darunter erscheinen die Felder dafür.
2. Tragen Sie die *Adresse des Ordners (WebDAV, https)* ein, z. B. `https://cloud.example.org/remote.php/dav/files/verein/backups`, dazu *Benutzername* und *Passwort oder App-Passwort*.
3. Wählen Sie eine *Passphrase für die Verschlüsselung* mit mindestens 12 Zeichen und **notieren Sie sie außerhalb von Kasmin**. Ohne sie geht keine Kopie hinaus, und die Kopien lassen sich nicht öffnen. Dieselbe Passphrase gilt für **Verschlüsselt herunterladen** auf der Seite *Datensicherungen*, auch ohne Kopie außerhalb.
4. Speichern Sie. Die erste Kopie geht mit der nächsten Sicherung hinaus. Der Systemstatus zeigt, wann die letzte gesendet wurde, oder den Fehler.

Ist eine Adresse gespeichert, der Schalter aber aus, geht keine Kopie hinaus. Kasmin sagt das auf der Seite und fragt nach dem Speichern einer Passphrase, ob die Kopie eingeschaltet werden soll.

Ausschalten beendet die Kopien; Adresse, Zugangsdaten und Passphrase bleiben gespeichert, ebenso die Kopien beim Speicherdienst.

Eine Kopie wieder öffnen: *Administration → Datensicherungen → Verschlüsselte Sicherung öffnen*. Laden Sie die Datei mit der Endung `.enc` hoch, Sie bekommen die Sicherung (`.sql.gz`) zurück.

### Hochgeladene Dateien sichern

Alles, was Sie in Kasmin hochladen, liegt im Ordner `storage/app/private` von Kasmin: Belege von Auslagen und Eingangsrechnungen, Dokumente und Bilder von Veranstaltungen, Anhänge von Aussendungen, das Logo. Die Datenbanksicherung enthält nur die Verweise darauf, nicht die Dateien. In Docker liegt der Ordner im Volume `storage`.

1. Verbinden Sie sich per FTP oder SFTP mit Ihrem Webspace und öffnen Sie den Ordner von Kasmin.
2. Laden Sie `storage/app/private` auf Ihren Computer oder in einen Speicher außerhalb des Servers herunter. Das erste Mal dauert, danach genügen die geänderten Dateien.
3. Wiederholen Sie das regelmäßig, am besten nach jedem Monatsabschluss. Viele Hoster können einen Ordner auch selbst täglich sichern: Fragen Sie nach einer Dateisicherung.

Zum Wiederherstellen legen Sie den Ordner an derselben Stelle wieder ab, bevor Sie die Datenbanksicherung einspielen.

### Schlüssel sichern

Sichern Sie den Schlüssel **einmal** und bewahren Sie ihn **getrennt von den Sicherungen** auf: in einem Passwort-Tresor, auf einem USB-Stick im Safe des Vereins oder bei einer zweiten Person im Vorstand. Ein Schlüssel neben den Sicherungen schützt nichts.

1. Öffnen Sie *Administration → Datensicherungen* und gehen Sie zu **Schlüssel sichern** (nur für Administratorinnen und Administratoren).
2. Wählen Sie bei *Wie*: **Als Datei herunterladen** (empfohlen) oder **Einmal am Bildschirm anzeigen**, um die Zeilen in einen Passwort-Tresor zu kopieren.
3. Für die Datei können Sie ein Passwort wählen (mindestens 12 Zeichen, Kasmin speichert es nirgends). Damit ist sie verschlüsselt. **Ohne Passwort** kann jeder, der die Datei und eine Kopie der Datenbank hat, die verschlüsselten Daten lesen: Legen Sie sie dann nur an einen Ort, der selbst geschützt ist, zum Beispiel in einen Passwort-Tresor.
4. Haben Sie sich in den letzten 10 Minuten mit Link oder Code angemeldet, klicken Sie **Schlüssel herunterladen** (oder **Schlüssel anzeigen**). Fertig.
5. Sonst klicken Sie **Code senden, um den Schlüssel zu sichern**. Der Code geht an die Adresse Ihres Logins und gilt 10 Minuten und einmal. Tippen Sie den *Code aus der Mail* ein und klicken Sie **Bestätigen und Schlüssel sichern**.

Kasmin merkt sich, wann der Schlüssel zuletzt gesichert wurde. Solange er noch nie gesichert wurde, erinnern der Systemstatus und eine Benachrichtigung die Administratorinnen und Administratoren. Ändert sich der Schlüssel, gilt er wieder als nicht gesichert.

<details>
<summary>Die Datei ohne Kasmin öffnen</summary>

**Ohne Passwort** heißt die Datei `kasmin-key-<Domain>-<Datum>.txt`. Öffnen Sie sie mit einem Texteditor: Die Zeilen mit `#` erklären, wozu sie gehört, die Zeile `APP_KEY=base64:…` ist der Schlüssel.

**Mit Passwort** heißt sie `kasmin-key-<Domain>-<Datum>.json` und ist einfaches JSON: Das Passwort wird mit Argon2id zu einem Schlüssel (Salt, `opslimit`, `memlimit` stehen in der Datei), mit dem die Zeilen für die `.env` per XChaCha20-Poly1305 verschlüsselt sind. Mit PHP 7.2 oder neuer:

```sh
php -r '$d = json_decode(file_get_contents("kasmin-key.json"), true);
  $k = sodium_crypto_pwhash(32, readline("Passwort: "), base64_decode($d["salt"]), $d["opslimit"], $d["memlimit"], SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
  echo sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(base64_decode($d["ciphertext"]), "", base64_decode($d["nonce"]), $k) ?: "Falsches Passwort oder beschädigte Datei\n";'
```

Die Ausgabe sind die Zeilen `APP_KEY=base64:…` (und, falls vorhanden, `APP_PREVIOUS_KEYS=…`).

</details>

### Eine Sicherung wiederherstellen

Das Wiederherstellen ersetzt **alles** in der Datenbank. Der aktuelle Stand wird vorher als Sicherung `before-restore` gespeichert.

1. Auf einem neuen Server: Installieren Sie dieselbe oder eine neuere Version von Kasmin in eine leere Datenbank ([Webspace](web-hosting.md)) und tragen Sie den gesicherten Schlüssel in die Datei `.env` ein (`APP_KEY` ersetzen, `APP_PREVIOUS_KEYS` ergänzen). In Docker setzen Sie `APP_KEY` oder `APP_KEY_FILE` vor dem Start.
2. Öffnen Sie *Administration → Datensicherungen → Sicherung wiederherstellen*.
3. Wählen Sie *Eine Sicherung dieses Servers* oder laden Sie eine Datei hoch (`.sql.gz` oder eine verschlüsselte `.enc` mit ihrer Passphrase).
4. Tippen Sie zur Bestätigung das Wort *wiederherstellen* und klicken Sie **Datenbank durch diese Sicherung ersetzen**.
5. Melden Sie sich neu an. Ist die Sicherung älter als die installierte Version, startet eine Person mit Administrationsrechten das Upgrade wie gewohnt ([Aktualisieren](upgrading.md)).
6. Prüfen Sie, ob sich ein Gesundheitsbogen öffnen lässt.

Kasmin prüft vorher die ganze Datei: Sie muss eine vollständige Sicherung von Kasmin sein. Eine von Hand bearbeitete Datei kann abgelehnt werden. Eine Sicherung einer Version vor 0.66 wird abgelehnt ([Aktualisieren](upgrading.md#wichtig-version-066-braucht-eine-neue-installation)). In einer Datenbank, die Sie mit anderen Anwendungen teilen, ersetzt Kasmin nur seine eigenen Tabellen ([Datenbank](technical/database.md#sicherungen-und-wiederherstellen-in-einer-geteilten-datenbank)).

**Ohne Kasmin** (wenn die Installation nicht startet): Halten Sie Kasmin zuerst an und behalten Sie eine Kopie des aktuellen Stands. Dann importieren Sie die Sicherung mit phpMyAdmin (*Importieren*) oder `zcat kasmin-daily-….sql.gz | mysql -u USER -p DATABASE`. Starten Sie danach `php artisan kasmin:upgrade`. Der Schlüssel in `.env` muss der sein, mit dem die Sicherung entstand.

### Warum nicht über die REST-API oder MCP

Der Schlüssel öffnet jeden verschlüsselten Wert. Ein API-Token wird in Programmen gespeichert und an KI-Assistenten gegeben, bestätigt nie neu und gäbe den Schlüssel an deren Anbieter weiter. Deshalb sichert ihn nur ein Mensch, der sich gerade mit einer Mail angemeldet hat oder einen Code aus einer Mail eingibt. Es gibt dafür bewusst keinen Endpunkt und kein Werkzeug.

## Typische Fehler

- **Verschlüsselte Daten nach dem Umzug unlesbar.** Der alte Schlüssel fehlt in der neuen `.env`. Tragen Sie ihn ein, bevor jemand verschlüsselte Daten öffnet. Mit einem falschen Schlüssel werden Daten nicht beschädigt, nur nicht gelesen.
- **Einen neuen Schlüssel erzeugen.** Das macht alles unlesbar, was mit dem alten verschlüsselt wurde, und beendet alle Sitzungen. Ändern Sie den Schlüssel nicht ohne Grund.
- **Das Passwort der Schlüsseldatei oder die Passphrase der Kopien vergessen.** Beides kann niemand wiederherstellen.
- **Keine Kopie außerhalb des Servers.** Dann geht mit dem Server auch die Sicherung verloren.
- **Nur die Datenbank gesichert.** Nach einem Ausfall fehlen die Belege: Die Buchungen zeigen auf Dateien, die es nicht mehr gibt.

## Verwandte Themen

- [Aktualisieren](upgrading.md)
- [Cronjob](cron.md)
- [Datenbank](technical/database.md)
- [Systemstatus](../administration/system.md)
