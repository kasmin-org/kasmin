# Sichern und Wiederherstellen

## Schlüssel sichern

Jede Installation hat **einen Schlüssel**: die Zeile `APP_KEY=base64:…` in der Datei `.env` (in Docker die Variable
`APP_KEY` oder die Datei im Speicher-Volume). Er entsteht bei der Installation aus 32 zufälligen Bytes und verschlüsselt,
was für niemanden lesbar sein darf, der nur an die Datenbank kommt:

| Mit dem Schlüssel verschlüsselt | Beispiele |
|---|---|
| Antworten von Formularen mit vertraulichen Feldern | Sicherheitsblatt: Allergien, Medikamente, Versicherung, Notfallkontakte |
| IBANs | Rückzahlungen an Personen, Lieferanten, Auslagen, ausgehende Zahlungen |
| Geheimnisse der Einstellungen | Passwörter des Mailkontos, der DKIM-Schlüssel, Passwort und Passphrase des Backups außerhalb des Servers, Signaturgeheimnisse der Webhooks |
| Daten, die auf eine Bestätigung warten | öffentliche Formulare und Registrierungen, bevor die E-Mail-Adresse bestätigt ist |

Der Schlüssel selbst liegt **nicht in der Datenbank** – und damit **in keinem Backup**. Das ist Absicht: Ein Backup, das
verloren geht, oder eine Kopie der Datenbank, die abfließt, verrät die Sicherheitsblätter und IBANs nicht. Die Kehrseite:

```
  Backup der Datenbank ─┐
                        ├──►  alles, auch Sicherheitsblätter und IBANs
  Schlüssel (APP_KEY) ──┘

  Backup der Datenbank allein ──►  Personen, Veranstaltungen, Rechnungen … – aber jeder verschlüsselte Wert ist
                                   unlesbar, für immer (niemand kann ihn wiederherstellen, auch nicht die Entwickler:innen von Kasmin)
```

**Beispiel.** Der Server eines Vereins mit 240 Personen fällt aus; die nächtlichen Backups wurden in eine Nextcloud
kopiert. Auf einem neuen Server stellt das Backup 240 Personen, 3 Jahre Veranstaltungen und 1.150 Rechnungen wieder her.
Ohne den alten Schlüssel lassen sich die 180 Sicherheitsblätter, die 35 IBANs für Rückzahlungen und das Passwort des
Mailkontos nicht lesen: Alle Familien müssen die Sicherheitsblätter neu ausfüllen, die IBANs werden neu erfragt, das
Mailkonto neu eingerichtet. Mit dem gesicherten Schlüssel liest die neue Installation alles wie vorher.

### Sichern

*Administration → System → Datensicherungen → Schlüssel sichern* (nur Administrator:innen; andere Rollen sehen die Seite
nicht). Er steht bei den Datensicherungen, weil der Schlüssel zu ihnen gehört: Eine Sicherung öffnet Sicherheitsblätter, IBANs und die Passwörter der
Einstellungen nur zusammen mit dem Schlüssel. Der Systemstatus prüft weiterhin, ob der Schlüssel gesichert wurde, und
verlinkt auf die Seite *Datensicherungen*:

```
  Systemstatus: „Schlüssel sichern – noch nie gesichert“ ── Sichern auf der Seite Datensicherungen ──┐
  Benachrichtigung „Schlüssel der Installation sichern“ ── Klick ─────────────────────────────────────┤
                                                                                                      ▼
  Administration → System → Datensicherungen:  Sicherungen … · Schlüssel sichern (Datei oder einmal anzeigen)
```

Die Schritte:

1. Wählen Sie, **wie**:
   - **Als Datei herunterladen, verschlüsselt mit einem selbst gewählten Passwort** (empfohlen). Das Passwort hat
     mindestens 12 Zeichen; Kasmin speichert es nirgends und kann es Ihnen später nicht sagen.
   - **Einmal am Bildschirm anzeigen**, um die Zeilen in einen Passwort-Tresor zu kopieren. Sie erscheinen auf einer
     eigenen Seite, die weder zwischengespeichert noch gespeichert wird; sobald Sie sie verlassen, sind sie weg.
2. **Noch einmal bestätigen**: *Code per Mail senden* schickt einen Einmal-Code an die
   Anmelde-Adresse der Administratorin oder des Administrators – 10 Minuten und einmal gültig, direkt gesendet und nicht im
   Mailprotokoll gespeichert.
3. Bewahren Sie die Datei oder die Zeilen **getrennt von den Backups** auf: in einem Passwort-Tresor, auf einem
   USB-Stick im Safe des Vereins, bei einer zweiten Person aus dem Vorstand. Ein Schlüssel neben den Backups schützt nichts.

Fünf falsche Codes innerhalb von 15 Minuten schließen die Bestätigung für diese Person für 15 Minuten. Jedes Sichern
(*system.key_shown*, *system.key_downloaded*), jeder gesendete Code und jede fehlgeschlagene Bestätigung steht im
Protokoll – mit dem Fingerabdruck des Schlüssels, nie dem Schlüssel selbst.

**Kasmin merkt sich**, wann und von wem der Schlüssel zuletzt gesichert wurde; die Seite *Datensicherungen* und der Systemstatus
zeigen es. Solange er **noch nie** gesichert wurde, bekommen die Administrator:innen die Systembenachrichtigung
*Schlüssel der Installation sichern* (einmal per Mail, oben in der Verwaltung, bis sie ausgeblendet wird). Das Datum
gehört zum Schlüssel, der gerade verwendet wird: Gespeichert wird der **Fingerabdruck** (die ersten 16 Zeichen des
SHA-256 des Schlüssels, z. B. `bc052dc5801396d8`). Ändert sich der Schlüssel – eine neue Installation, die ein Backup
übernimmt, ein von Hand ersetzter Schlüssel –, gilt er wieder als nicht gesichert, und die Erinnerung kommt wieder.

Die Zeilen enthalten den Schlüssel und, falls vorhanden, die früheren Schlüssel (`APP_PREVIOUS_KEYS`), mit denen nach
einem Wechsel ältere Daten noch lesbar sind:

```
APP_KEY=base64:x1y2…=
APP_PREVIOUS_KEYS=base64:a9b8…=
```

### Die Datei und wie man sie ohne Kasmin öffnet

Die Datei (`kasmin-key-<domain>-<datum>.json`) ist einfaches JSON:

```json
{
    "format": "kasmin-app-key",
    "version": 1,
    "organisation": "Beispielverein",
    "url": "https://kasmin.example.org",
    "created_at": "2027-03-01T10:15:00+01:00",
    "fingerprint": "bc052dc5801396d8",
    "kdf": "argon2id13",
    "opslimit": 3,
    "memlimit": 67108864,
    "salt": "h4pGOoBXF6mqvfWDgYCDIQ==",
    "cipher": "xchacha20poly1305-ietf",
    "nonce": "TXfQIjNZMMzBQbyx93nlOOmj9HnM8y+9",
    "ciphertext": "1U/nzdWi3sfd…"
}
```

So entsteht sie (libsodium, in jeder Programmiersprache gleich):

```
  Passwort ──► Argon2id (Salt: 16 zufällige Bytes, 3 Durchläufe, 64 MiB) ──► Schlüssel mit 32 Bytes
                                                                                  │
  Zeilen für .env ──► XChaCha20-Poly1305 IETF (Nonce: 24 zufällige Bytes) ◄──────┘ ──► ciphertext (+16 Byte Prüfwert)
```

`salt`, `nonce` und `ciphertext` sind Base64. Argon2id macht das Raten langsam: Jeder Versuch kostet etwa eine Sekunde
und 64 MiB Speicher, ein Passwort aus 12 zufälligen Zeichen lässt sich so nicht erraten. Der Prüfwert am Ende erkennt ein
falsches Passwort und jede Änderung der Datei: Das Entschlüsseln schlägt dann fehl, statt falsche Zeilen zu liefern.

**Öffnen mit PHP** (auf dem neuen Server oder jedem Rechner mit PHP 7.2 oder neuer), im Ordner der Datei:

```sh
php -r '$d = json_decode(file_get_contents("kasmin-key.json"), true);
  $k = sodium_crypto_pwhash(32, readline("Passwort: "), base64_decode($d["salt"]), $d["opslimit"], $d["memlimit"], SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
  echo sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(base64_decode($d["ciphertext"]), "", base64_decode($d["nonce"]), $k) ?: "Falsches Passwort oder beschädigte Datei\n";'
```

**Öffnen mit Python** (`pip install pynacl`):

```python
import base64, getpass, json
from nacl import bindings, pwhash

data = json.load(open('kasmin-key.json'))
key = pwhash.argon2id.kdf(32, getpass.getpass('Passwort: ').encode(), base64.b64decode(data['salt']),
                          opslimit=data['opslimit'], memlimit=data['memlimit'])
print(bindings.crypto_aead_xchacha20poly1305_ietf_decrypt(
    base64.b64decode(data['ciphertext']), None, base64.b64decode(data['nonce']), key).decode(), end='')
```

Beide geben die Zeilen für `.env` aus.

### Wiederherstellen mit Backup und Schlüssel

```
  1. neuer Server: dieselbe (oder eine neuere) Kasmin-Version installieren, leere Datenbank
  2. die gesicherten Zeilen in .env eintragen (APP_KEY ersetzen, APP_PREVIOUS_KEYS ergänzen, falls vorhanden)
  3. Backup wiederherstellen: Administration → System → Backups → Backup wiederherstellen
     (oder phpMyAdmin / mysql, siehe Aktualisieren → Backup wiederherstellen)
  4. neu anmelden; ist das Backup älter, auf der Systemseite das Upgrade starten
  5. prüfen: Der Fingerabdruck auf der Systemseite ist der der Datei, ein Sicherheitsblatt lässt sich öffnen
```

In Docker geben Sie den Schlüssel als Variable `APP_KEY` (oder `APP_KEY_FILE`) an, bevor der Container startet. Die
Reihenfolge von Schritt 2 und 3 zählt nur in einer Hinsicht: Der Schlüssel muss da sein, bevor jemand verschlüsselte
Daten öffnet – mit einem falschen Schlüssel schlägt das Entschlüsseln fehl, die Daten werden nicht beschädigt.

### Was die Verschlüsselung schützt – und was nicht

| Schützt gegen | Schützt nicht gegen |
|---|---|
| ein Backup oder eine Kopie der Datenbank, die verloren geht oder gestohlen wird | jemanden, der die Dateien des Servers lesen kann (dort liegt `.env` neben dem Datenbankzugang) |
| ein Datenleck der Datenbank (z. B. ein Datenbankserver, den sich mehrere Kund:innen des Hostings teilen) | Administrator:innen oder jemanden, der als eine von ihnen angemeldet ist – Kasmin zeigt ihnen die Daten |
| den Blick in die Tabellen mit phpMyAdmin | einen Schlüssel, der neben den Backups liegt |
| | den Verlust des Schlüssels: dann sind die verschlüsselten Daten weg, auch für Sie |

Ein **neuer Schlüssel** (z. B. neu erzeugt in `.env`) macht jeden verschlüsselten Wert unlesbar, der mit dem alten
geschrieben wurde – außer der alte Schlüssel kommt nach `APP_PREVIOUS_KEYS`. Er beendet außerdem alle Sitzungen und macht
die Links in Mails ungültig. Ändern Sie den Schlüssel nicht ohne Grund.

### Warum nicht über die REST-API oder MCP

Der Schlüssel öffnet jeden verschlüsselten Wert der Installation, auch für jemanden, der nur eine Kopie der Datenbank
hat. Ein API-Token wird in Programmen gespeichert und an Assistenten gegeben; es bestätigt nie neu, und ein
KI-Assistent würde den Schlüssel an seinen Anbieter weitergeben. Den Schlüssel sichert ein Mensch, einmal, nach der
Bestätigung mit einem Code per Mail – deshalb gibt es dafür bewusst **keinen Endpunkt und kein
Werkzeug**, und `GET /settings` enthält ihn nie. Wann er zuletzt gesichert wurde, steht im Protokoll (`audit:read`).

## Datensicherungen

Kasmin schreibt jede Nacht (02:30, braucht den Cronjob) eine Sicherung der Datenbank nach `storage/app/private/backups` und behält die letzten 7 täglichen
(*Administration → Globale Einstellungen → Tägliche Sicherungen behalten (Tage)*); Sicherungen vor Upgrades bleiben erhalten. *Administration → System → Systemstatus* zeigt die letzte. `php artisan kasmin:backup`
erstellt sofort eine. **Kopieren Sie die Sicherungen auch an einen anderen Ort**: Sie liegen auf demselben Server, und sie enthalten personenbezogene Daten. Hochgeladene Dateien
und die Datei `.env` mit dem `APP_KEY` sind nicht enthalten; ohne diesen Schlüssel können verschlüsselte Daten wie Sicherheitsblätter nicht gelesen werden.
**Sichern Sie den Schlüssel einmal, getrennt von den Backups**: *Administration → System → Datensicherungen → Schlüssel sichern* zeigt ihn
an oder lädt ihn als Datei herunter, verschlüsselt mit einem selbst gewählten Passwort – siehe [System → Schlüssel sichern](#schlüssel-sichern).

### Datensicherungen im Browser

*Administration → System → Datensicherungen* (Administratorinnen und Administratoren): **Jetzt sichern**, eine Sicherung **Herunterladen** und – sobald eine Passphrase gesetzt ist –
**Verschlüsselt herunterladen**. Jeder Download steht im Audit-Protokoll.

### Eine Kopie außerhalb des Servers

Eine Sicherung auf demselben Server hilft nicht, wenn der Server verloren geht. *Administration → Globale Einstellungen → Sicherung außerhalb des Servers*:

| Einstellung | Bedeutung |
|---|---|
| Adresse des Ordners | ein Ordner eines Speicherdienstes, der **WebDAV** spricht, nur `https://` – z. B. Nextcloud (`https://cloud.example.org/remote.php/dav/files/NAME/backups`) oder eine Storage-Box |
| Benutzername, Passwort | des Speichers; verwenden Sie ein App-Passwort, wenn der Dienst eines anbietet |
| Passphrase | mindestens 12 Zeichen; **notieren Sie sie außerhalb von Kasmin** – ohne sie lassen sich die Kopien nicht öffnen |

Jede Nacht (und mit *Jetzt sichern*) wird die Sicherung mit der Passphrase verschlüsselt und dorthin gesendet; es bleiben so viele Kopien erhalten wie tägliche Sicherungen.
Der Systemstatus zeigt, wann die letzte Kopie gesendet wurde, und einen Fehler, wenn es fehlgeschlagen ist. Passwort und Passphrase werden verschlüsselt gespeichert und nie
wieder angezeigt.

**Eine Kopie wieder öffnen**: *Systemstatus → Datensicherungen → Verschlüsselte Sicherung öffnen*: Laden Sie die `.enc`-Datei hoch, Sie bekommen die `.sql.gz` zurück.

**Das Format:** AES-256 mit einem Schlüssel, der per PBKDF2-SHA256 mit **600.000 Runden** aus der Passphrase
entsteht (die Empfehlung von OWASP), und ein **HMAC-SHA256 über die ganze Datei** (erst verschlüsseln, dann MAC): Eine
veränderte Datei – ein Bit genügt – wird abgelehnt, bevor irgendetwas entschlüsselt wird, mit der Meldung *falsche
Passphrase, eine veränderte oder beschädigte Datei …* (mit einer falschen Passphrase scheitert die Prüfung genauso). Die
Datei beginnt mit der Zeile `KASMIN-BACKUP-2` und der Prüfsumme (81 Bytes), danach folgt eine gewöhnliche OpenSSL-Datei.
Ohne Kasmin (das überspringt die Prüfung):

```
tail -c +82 FILE.sql.gz.enc | openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -md sha256 -out FILE.sql.gz
```

### Eine Sicherung wiederherstellen

**Im Browser** (Administratorinnen und Administratoren, MySQL und MariaDB): *Administration → System → Datensicherungen → Sicherung wiederherstellen*. Wählen Sie eine Sicherung des
Servers oder laden Sie eine Datei hoch (`.sql.gz` oder eine verschlüsselte `.enc` mit ihrer Passphrase), tippen Sie das angezeigte Wort und bestätigen Sie. Kasmin prüft, ob die
Datei eine vollständige Sicherung derselben Art von Datenbank ist, speichert den aktuellen Stand als Sicherung mit dem Namen `before-restore`, ersetzt alles in
der Datenbank und bittet alle, sich neu anzumelden. Ist die Sicherung älter als die installierte Version, erscheint der Hinweis auf das Upgrade, und eine
Administratorin oder ein Administrator startet das Upgrade wie gewohnt. Eine Sicherung einer Version vor 0.66 wird abgelehnt
([warum](upgrading.md#von-einer-version-vor-066-neu-installieren)). Hochgeladene Dateien und die Datei `.env` mit dem `APP_KEY` sind nicht Teil einer Sicherung: Das Wiederherstellen auf
einem anderen Server braucht denselben Schlüssel, sonst können verschlüsselte Daten wie Sicherheitsblätter nicht gelesen werden.

**Nur die Tabellen von Kasmin.** Eine Sicherung enthält nur die Tabellen der Installation, und das
Wiederherstellen löscht und erstellt nur diese: In einer mit anderen Anwendungen geteilten Datenbank bleiben deren Tabellen,
wie sie sind. Eine Sicherung einer Installation mit anderem [Präfix der Tabellen](technical/database.md) wird abgelehnt, ebenso eine
Datei, die auch Tabellen anderer Anwendungen enthält (nie teilweise wiederhergestellt; von Hand bereinigen oder in eine
eigene Datenbank einspielen). Siehe
[Datenbank → Sicherungen und Wiederherstellen in einer geteilten Datenbank](technical/database.md#sicherungen-und-wiederherstellen-in-einer-geteilten-datenbank).

**Nur, was eine Sicherung von Kasmin enthält.** Bevor irgendetwas geändert wird, liest Kasmin die ganze Datei
und prüft jede Anweisung gegen die Liste dessen, woraus seine Sicherungen bestehen: `SET NAMES`, `SET FOREIGN_KEY_CHECKS`,
`SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'`, `DROP TABLE IF EXISTS`, `CREATE TABLE` (InnoDB, MyISAM oder Aria, einmal genannt – ohne `SELECT`, Ordner oder Verbindungen zu
anderen Servern) und `INSERT INTO` mit einfachen Werten. Alles andere – `GRANT`, `CREATE TRIGGER`, `SELECT … INTO OUTFILE`,
eine Tabelle, die Dateien des Servers liest – bricht ab mit *Das ist keine Sicherung von Kasmin: Anweisung 7 („GRANT ALL …“)
schreibt Kasmin nicht. Es wurde nichts geändert.* Eine präparierte oder einer Administratorin untergeschobene Datei kann
deshalb nicht mehr als eine Sicherung. Die Prüfung liest jede Anweisung so, wie der Datenbankserver sie liest: Ein Kommentar,
ein Text in doppelten Anführungszeichen oder ein anderer SQL-Modus (damit ließe sich SQL vor der Prüfung verstecken) wird
ebenfalls abgelehnt – Kasmin schreibt so etwas nie. Ebenso eine zweite Speicher-Engine in einem `CREATE TABLE`, wie auch
immer sie geschrieben ist (`ENGINE=InnoDB ENGINE 'CONNECT'`: der Server nimmt die letzte). Eine von Hand bearbeitete Sicherung (z. B. mit phpMyAdmin) kann aus demselben Grund
abgelehnt werden; stellen Sie sie dann mit den Werkzeugen der Datenbank wieder her. Ein Fremdschlüssel einer
Tabelle von Kasmin darf nur auf eine andere Tabelle von Kasmin derselben Installation verweisen
([Datenbank](technical/database.md#sicherungen-und-wiederherstellen-in-einer-geteilten-datenbank)).

**Ohne Kasmin** (z. B. wenn die Installation nicht startet):

Das Wiederherstellen ersetzt **alle** Daten der Zieldatenbank. Halten Sie Kasmin zuerst an (Wartungsmodus, oder stoppen Sie den Container), und behalten Sie eine Kopie des
aktuellen Stands. Eine vollständige Sicherung endet mit der Zeile `-- End of backup`.

```
zcat kasmin-daily-….sql.gz | mysql -u USER -p DATABASE          # or mariadb; phpMyAdmin: Import
```

Führen Sie danach `php artisan kasmin:upgrade` aus. Der `APP_KEY` in `.env` muss derjenige sein, mit dem die Sicherung erstellt wurde – der
gesicherte Schlüssel (siehe [Wiederherstellen mit Backup und Schlüssel](#wiederherstellen-mit-backup-und-schlüssel)).
