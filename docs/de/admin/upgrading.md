# Kasmin aktualisieren

Kasmin geht nur auf neuere Versionen; ein Zurück auf ältere gibt es nicht.

1. Installieren Sie die neue Version (*Administration → System → Aktualisierung*, das ZIP der Version über den Installer oder ein neues Tag des Docker-Images).
2. Bis die Datenbank aktualisiert ist, zeigt die Anmeldeseite einen Hinweis, und **nur Administratorinnen und Administratoren können sich anmelden**. Alles andere wartet.
3. Melden Sie sich mit einem neuen Anmeldelink als Administratorin oder Administrator an und drücken Sie **Jetzt aktualisieren**. Kasmin schreibt zuerst eine komprimierte Sicherung der Datenbank nach
   `storage/app/private/backups`, aktualisiert dann die Datenbank und hält die neue Version fest. Das kann einige Minuten dauern; es läuft immer nur ein
   Upgrade. Wird es nicht fertig, zeigt die Seite die Details, und Sie können es erneut versuchen.

Während die Dateien einer neuen Version eingespielt werden, sehen Besucherinnen und Besucher eine kurze Seite „Kasmin wird aktualisiert“ (HTTP 503) statt Fehlern aus
halb ersetzten Dateien; sie verschwindet von selbst.

Eine Kommandozeile ist nicht nötig. Wo es eine gibt, macht `php artisan kasmin:upgrade` dasselbe, `php artisan kasmin:status` zeigt die
Versionen, und Skripte für die Bereitstellung können `POST /system/hooks/upgrade` aufrufen (siehe [Hosting](hosting.md)). Docker aktualisiert beim Start von selbst.

**Upgrade auf 0.34 (BREAKING): Person und Zugang sind eins.** Die Tabelle der Konten verschwindet; ihre Felder und jeder Verweis gehen
zu den Personen ([Anmelden](login.md#update-von-033-breaking)). Administrator:innen melden sich während des ausstehenden Upgrades wie
gewohnt an und bleiben danach angemeldet. Alle anderen Sitzungen und gemerkten Geräte der Versionen davor enden: Alle anderen melden
sich mit einem neuen Link oder Code wieder an. Eine Kommandozeile ist nicht nötig.

**Upgrade auf 0.47.1.** Nichts zu tun. Das Update ändert die Datei `.env` selbst, wo sie noch enthält, was ältere Versionen
geschrieben haben, und nennt es in seinem Bericht (die Seite am Ende des Updates, die Mail des automatischen Updates, das
Audit-Protokoll): `LOG_STACK=single` → `daily` und `LOG_LEVEL=debug` → `warning` im Echtbetrieb, nur genau diese alten Werte
([System → Fehlerdetails und Protokoll](system.md#fehlerdetails-und-protokoll)), und die Zeile `KASMIN_INSTALL_TOKEN`, die
seit der Installation keinen Zweck mehr hat ([Installation → Das Einmal-Token](installation.md#das-einmal-token-von-install)).
Jede andere Zeile bleibt, wie sie ist. Ab dann wird GitHub höchstens einmal pro Stunde nach neuen Versionen gefragt
([unten](#nach-neuen-versionen-fragen-seit-0471)); direkt nach dem Update ist die Versionsliste leer, bis der Cronjob einmal
gefragt hat (innerhalb einer Minute).

**Upgrade auf 0.46.2: Sicherheits-Patch.** Im Browser ist außer *Jetzt aktualisieren* nichts zu tun. Was sich für eine
bestehende Installation ändert:

- Die Datenbank: Eine Migration repariert acht Zeitspalten auf Servern, die ihnen *„bei jeder Änderung auf jetzt setzen“*
  gegeben haben (MariaDB vor 10.10, siehe [Hosting → Datenbank-Versionen](hosting.md#datenbank-versionen-seit-0462)).
  **BREAKING:** MariaDB vor 10.11 und MySQL vor 8.4 werden nicht mehr unterstützt – eine solche Installation läuft mit einer
  Warnung im Systemstatus weiter, eine neue Installation dort wird abgelehnt.
- Die `.htaccess`-Dateien, die die Ordner außerhalb von `public/` schützen, entstehen beim ersten Aufruf der neuen Version von
  selbst ([Hosting → Der Ordner der Domain](hosting.md#der-ordner-der-domain-public)). Schauen Sie auf den neuen Punkt
  *Dateien außerhalb von public/* im Systemstatus.
- Das Protokoll: Zeigt der Systemstatus die Warnung *Protokoll*, ändern Sie `LOG_STACK=daily` und `LOG_LEVEL=warning` in der
  `.env` ([System → Fehlerdetails und Protokoll](system.md#fehlerdetails-und-protokoll)) – seit 0.47.1 macht das das Update
  selbst.
- Verschlüsselte Sicherungen werden in einem neuen Format mit Integritätsprüfung geschrieben; ältere `.enc`-Dateien lassen
  sich weiter öffnen (unten).

### OPcache nach einem Update

PHP hält die übersetzten Programmdateien im Speicher (**OPcache**). Viele Hostings schalten die Prüfung auf geänderte Dateien
ab (`opcache.validate_timestamps=0`) oder prüfen nur alle paar Minuten. Nach einem Update liefe dann der alte übersetzte Code
geänderter Dateien neben dem neuen weiter – Fehler, die kommen und gehen –, bis PHP neu startet, was auf Webhosting niemand
auslösen kann. Seit 0.46.2 **leert das Update OPcache** (`opcache_reset()`) gleich nach dem Austausch der Dateien und noch
einmal vor dem Upgrade der Datenbank. Der Systemstatus zeigt OPcache: *an, geänderte Dateien werden nach 2 s erkannt. Ein
Update leert ihn.* Hat das Hosting `opcache_reset()` abgeschaltet, sagt der Status das; bitten Sie das Hosting dann, PHP nach
einem Update neu zu starten, falls Fehler auftreten.

## Automatische Updates

*Administration → Globale Einstellungen → Automatische Updates* (Administratorinnen und Administratoren, nicht in Docker; **standardmäßig ein**, kann abgeschaltet werden): Eine neue Version wird vom
Cronjob installiert, sobald sie die eingestellte Zahl von Tagen veröffentlicht ist (Voreinstellung 10), zur eingestellten Uhrzeit (Voreinstellung 04:00, in der Zeitzone
der Einstellungen). Zuerst wird eine Sicherung der Datenbank und der Programmdateien erstellt.

- Zwei Tage davor bekommen alle Administratorinnen und Administratoren einen Hinweis mit dem Datum.
- Erscheint dazwischen eine neuere Version, wird das geplante Update abgesagt, die Administratorinnen und Administratoren werden informiert, und die Wartezeit beginnt
  für die neuere Version von vorn. So wird eine Version, die kurz danach korrigiert wird, nie installiert.
- Danach bekommen die Administratorinnen und Administratoren eine Mail mit den Änderungen. Hat das Update nicht funktioniert, läuft die bisherige Version weiter, die
  Administratorinnen und Administratoren werden informiert, und es wird in der nächsten Nacht erneut versucht.

### Nach neuen Versionen fragen (seit 0.47.1)

Kasmin erfährt von neuen Versionen aus der Liste der Releases auf GitHub. GitHub beantwortet ohne Anmeldung höchstens **60
Abfragen pro Stunde von einer IP-Adresse** – und bei Shared Hosting gehen die Websites vieler Kundinnen und Kunden über
dieselbe Adresse hinaus, die anderen verbrauchen also dieselben 60. Bis 0.47.0 wurde eine fehlgeschlagene Abfrage nicht
gemerkt: War das Limit erreicht, fragte jeder Lauf des Cronjobs wieder, jede Minute, und das Limit erholte sich nie. Jetzt:

- **Der Cronjob fragt höchstens einmal pro Stunde** – eine Abfrage für die ganze Liste, auch nach einem Fehlschlag (keine
  Antwort, ein Fehler von GitHub). Systemstatus, Update-Seite, automatisches Update und Benachrichtigungen lesen nur die Liste
  der letzten erfolgreichen Prüfung, die in der Datenbank steht; das Öffnen einer Seite fragt GitHub nie.
- **Die Limit-Angaben von GitHub werden gelesen** (`X-RateLimit-Remaining`, `X-RateLimit-Reset`). Ist keine Abfrage mehr
  übrig, fragt niemand vor der Uhrzeit, die GitHub nennt – nicht der Cronjob, nicht *Auf Aktualisierung prüfen*, nicht der
  Update-Hook einer Pipeline. GitHub zählt je Stunde, die Uhrzeit liegt also nie mehr als eine Stunde entfernt; eine spätere
  (die Uhr des Servers geht falsch) zählt als eine Stunde, und eine letzte Prüfung in der Zukunft (die Uhr wurde
  zurückgestellt) wird nicht abgewartet.
- **Jede Abfrage wird gezählt**, 24 Stunden lang. Der Systemstatus zeigt die Zahl, wie viele Abfragen GitHub noch erlaubt und
  wann die nächste Prüfung ist; ist das Limit erreicht, eine **Warnung** *GitHub-Limit erreicht (gemeinsame IP-Adresse des
  Hosters), nächste Prüfung um 15:37*.
- ***Auf Aktualisierung prüfen*** auf der Update-Seite und der Update-Hook (`POST /system/hooks/update`) fragen einmal mehr –
  eine Abfrage, gezählt, höchstens einmal pro Minute (ein Doppelklick fragt einmal), nie, solange das Limit erreicht ist; die
  Seite sagt das dann und zeigt die Versionen der letzten Prüfung.

```text
          12:00        13:00        14:00  14:10        15:10        16:10
Cronjob     fragt ─ 1 h ─► fragt ─ 1 h ─► fragt    ✗ Limit 0 ───────► fragt ─ 1 h ─► …
            200          500 (gemerkt) 200     (403, Reset 14:52)
Seite       liest die gespeicherte Liste – fragt nie
„Prüfen“                                 fragt (gezählt, ≥ 1 Min. Abstand; nicht während des Limits)
```

Beispiel: Ein Hosting, dessen Adresse sich 200 Websites teilen, 30 davon mit Kasmin – jede fragt 24-mal am Tag, 720 Abfragen
in 24 Stunden, etwa 30 pro Stunde: deutlich unter den 60. Vor 0.47.1 fragte eine einzige Installation nach dem ersten
Fehlschlag bis zu 60-mal pro Stunde. Das automatische Update wartet nicht auf eine Prüfung: Es installiert die neueste Version
der letzten erfolgreichen Prüfung, sobald ihre Tage um sind.

## Warum Kasmin nach einem Zurück auf eine ältere Version nicht startet

Wurde die Datenbank von einer neueren Version von Kasmin aktualisiert, darf älterer Code nicht mit ihr arbeiten: Er könnte Daten falsch lesen oder
beschädigen. In diesem Fall hält Kasmin alle Webanfragen und die meisten Befehle an und zeigt „Die Datenbank ist neuer als diese
Version“. Installieren Sie die neuere Version wieder. Befehle, die das Schema zurücksetzen würden (`migrate:rollback`,
`migrate:fresh`, …), sind außerhalb von Entwicklungs- und Testumgebungen abgeschaltet.

## Datensicherungen

Kasmin schreibt jede Nacht (02:30, braucht den Cronjob) eine Sicherung der Datenbank nach `storage/app/private/backups` und behält die letzten 7 täglichen
(*Administration → Globale Einstellungen → Tägliche Sicherungen behalten (Tage)*); Sicherungen vor Upgrades bleiben erhalten. *Administration → System → Systemstatus* zeigt die letzte. `php artisan kasmin:backup`
erstellt sofort eine. **Kopieren Sie die Sicherungen auch an einen anderen Ort**: Sie liegen auf demselben Server, und sie enthalten personenbezogene Daten. Hochgeladene Dateien
und die Datei `.env` mit dem `APP_KEY` sind nicht enthalten; ohne diesen Schlüssel können verschlüsselte Daten wie Sicherheitsblätter nicht gelesen werden.
**Sichern Sie den Schlüssel einmal, getrennt von den Backups**: *Administration → System → Systemstatus → Schlüssel sichern* zeigt ihn
an oder lädt ihn als Datei herunter, verschlüsselt mit einem selbst gewählten Passwort – siehe [System → Schlüssel sichern](system.md#schlüssel-sichern).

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

**Das Format (seit 0.46.2):** AES-256 mit einem Schlüssel, der per PBKDF2-SHA256 mit **600.000 Runden** aus der Passphrase
entsteht (die Empfehlung von OWASP), und ein **HMAC-SHA256 über die ganze Datei** (erst verschlüsseln, dann MAC): Eine
veränderte Datei – ein Bit genügt – wird abgelehnt, bevor irgendetwas entschlüsselt wird, mit der Meldung *falsche
Passphrase, eine veränderte oder beschädigte Datei …* (mit einer falschen Passphrase scheitert die Prüfung genauso). Die
Datei beginnt mit der Zeile `KASMIN-BACKUP-2` und der Prüfsumme (81 Bytes), danach folgt eine gewöhnliche OpenSSL-Datei.
Ohne Kasmin (das überspringt die Prüfung):

```
tail -c +82 FILE.sql.gz.enc | openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -md sha256 -out FILE.sql.gz
```

Kopien von vor 0.46.2 (100.000 Runden, ohne Prüfung) öffnet Kasmin weiterhin; ohne Kasmin:
`openssl enc -d -aes-256-cbc -pbkdf2 -iter 100000 -md sha256 -in FILE.sql.gz.enc -out FILE.sql.gz`.

### Eine Sicherung wiederherstellen

**Im Browser** (Administratorinnen und Administratoren, MySQL und MariaDB): *Administration → System → Datensicherungen → Sicherung wiederherstellen*. Wählen Sie eine Sicherung des
Servers oder laden Sie eine Datei hoch (`.sql.gz` oder eine verschlüsselte `.enc` mit ihrer Passphrase), tippen Sie das angezeigte Wort und bestätigen Sie. Kasmin prüft, ob die
Datei eine vollständige Sicherung derselben Art von Datenbank ist, speichert den aktuellen Stand als Sicherung mit dem Namen `before-restore`, ersetzt alles in
der Datenbank und bittet alle, sich neu anzumelden. Ist die Sicherung älter als die installierte Version, erscheint der Hinweis auf das Upgrade, und eine
Administratorin oder ein Administrator startet das Upgrade wie gewohnt. Hochgeladene Dateien und die Datei `.env` mit dem `APP_KEY` sind nicht Teil einer Sicherung: Das Wiederherstellen auf
einem anderen Server braucht denselben Schlüssel, sonst können verschlüsselte Daten wie Sicherheitsblätter nicht gelesen werden.

**Nur, was eine Sicherung von Kasmin enthält (seit 0.46.2).** Bevor irgendetwas geändert wird, liest Kasmin die ganze Datei
und prüft jede Anweisung gegen die Liste dessen, woraus seine Sicherungen bestehen: `SET NAMES`, `SET FOREIGN_KEY_CHECKS`,
`SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'`, `DROP TABLE IF EXISTS`, `CREATE TABLE` (InnoDB, MyISAM oder Aria, einmal genannt – ohne `SELECT`, Ordner oder Verbindungen zu
anderen Servern) und `INSERT INTO` mit einfachen Werten. Alles andere – `GRANT`, `CREATE TRIGGER`, `SELECT … INTO OUTFILE`,
eine Tabelle, die Dateien des Servers liest – bricht ab mit *Das ist keine Sicherung von Kasmin: Anweisung 7 („GRANT ALL …“)
schreibt Kasmin nicht. Es wurde nichts geändert.* Eine präparierte oder einer Administratorin untergeschobene Datei kann
deshalb nicht mehr als eine Sicherung. Die Prüfung liest jede Anweisung so, wie der Datenbankserver sie liest: Ein Kommentar,
ein Text in doppelten Anführungszeichen oder ein anderer SQL-Modus (damit ließe sich SQL vor der Prüfung verstecken) wird
ebenfalls abgelehnt – Kasmin schreibt so etwas nie. Ebenso eine zweite Speicher-Engine in einem `CREATE TABLE`, wie auch
immer sie geschrieben ist (`ENGINE=InnoDB ENGINE 'CONNECT'`: der Server nimmt die letzte; seit 0.46.3). Eine von Hand bearbeitete Sicherung (z. B. mit phpMyAdmin) kann aus demselben Grund
abgelehnt werden; stellen Sie sie dann mit den Werkzeugen der Datenbank wieder her.

**Ohne Kasmin** (z. B. wenn die Installation nicht startet):

Das Wiederherstellen ersetzt **alle** Daten der Zieldatenbank. Halten Sie Kasmin zuerst an (Wartungsmodus, oder stoppen Sie den Container), und behalten Sie eine Kopie des
aktuellen Stands. Eine vollständige Sicherung endet mit der Zeile `-- End of backup`.

```
zcat kasmin-daily-….sql.gz | mysql -u USER -p DATABASE          # or mariadb; phpMyAdmin: Import
```

Bei Sicherungen von vor 0.16 müssen die Fremdschlüsselprüfungen von Hand abgeschaltet werden:

```
(echo "SET FOREIGN_KEY_CHECKS=0;"; zcat kasmin-….sql.gz) | mysql -u USER -p DATABASE
```

Führen Sie danach `php artisan kasmin:upgrade` aus. Der `APP_KEY` in `.env` muss derjenige sein, mit dem die Sicherung erstellt wurde – der
gesicherte Schlüssel (siehe [Wiederherstellen mit Backup und Schlüssel](system.md#wiederherstellen-mit-backup-und-schlüssel)).
