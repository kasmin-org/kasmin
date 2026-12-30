# Cronjob einrichten

## Wofür ist das?

Zwischen zwei Klicks tut Kasmin nichts von selbst. Ein **Cronjob** ist eine Aufgabe, die Ihr Server alle 5 Minuten startet. Sie weckt Kasmin, und Kasmin erledigt, was fällig ist: Mails senden, Erinnerungen verschicken, die nächtliche Sicherung machen.

**Ohne Cronjob** verlässt keine Mail Kasmin, auch kein Anmeldelink. Anmeldungen öffnen und schließen nicht von selbst, Automatisierungen laufen nicht, es gibt keine tägliche Sicherung und kein automatisches Update. In Docker ist nichts einzurichten: Der Container startet die Zeitsteuerung selbst.

## Wann nehme ich welchen Weg?

Kasmin zeigt Ihnen zwei fertige Befehle mit Kopier-Knopf. Nehmen Sie den, den Ihr Hoster anbietet:

| Weg | Wann |
| --- | --- |
| **Web-Cron** (eine Adresse, die der Server alle 5 Minuten aufruft) | Webspace, die meisten Pakete. Oder ein kostenloser Dienst wie cron-job.org, wenn Ihr Paket keinen Cronjob hat. |
| **Befehl** (eine Zeile für die Kommandozeile) | eigener Server oder Hoster mit Feld „Befehl“ |

Alle 5 Minuten reichen. Jede Minute geht auch: Anmeldecodes kommen dann schneller an. Öfter bringt nichts: Über die Webadresse läuft Kasmin höchstens einmal in der Minute.

Einer der beiden Wege reicht. Solange ein Cronjob auf der Kommandozeile läuft (in Docker immer), tut die Webadresse nichts; fällt dieser Cronjob ganz aus, wirkt die Adresse nach 10 Minuten wieder.

## Beispiel

Der Kleingartenverein Sonnenwiese hat Webspace bei einem Hoster. Der Hoster bietet unter *Cronjobs* Aufrufe von Webadressen an. Der Kassier kopiert die Web-Cron-Adresse und lässt sie alle 5 Minuten aufrufen. Eine Viertelstunde später zeigt der Systemstatus: *Cronjob: zuletzt vor 3 Minuten*.

## So geht’s

### Die Befehle anzeigen

Die fertigen Befehle Ihrer Installation stehen auf der letzten Seite des Installers und unter *Administration → Systemstatus* bei *Cronjob* (**Cronjob einrichten**).

### Den Cronjob beim Hoster eintragen

1. Öffnen Sie die Cronjob-Verwaltung Ihres Hosters (oft *Cronjobs*, *Zeitgesteuerte Aufgaben* oder *Geplante Aufgaben*).
2. Legen Sie einen neuen Cronjob an. Mit **Adresse (URL)**: Fügen Sie die Web-Cron-Adresse ein. Mit **Befehl**: Fügen Sie die kopierte Zeile ein. Gibt es nur ein Feld für den Befehl, lassen Sie `*/5 * * * *` weg und wählen Sie *alle 5 Minuten*.
3. Speichern Sie. Nach 5 Minuten zeigt der Systemstatus *Cronjob: zuletzt vor …*.

Die Web-Cron-Adresse sieht so aus: `https://kasmin.example.org/system/cron`. Sie braucht kein Passwort, wie `wp-cron.php` bei WordPress: Ein Aufruf startet nur, was fällig ist, höchstens einmal in der Minute, und die Antwort verrät nichts über Ihre Installation.

Zum Testen öffnen Sie die Adresse einmal im Browser: Die Antwort ist ein kurzer Text mit `"ok":true`. Steht dort *Nothing to do now*, lief Kasmin gerade erst oder arbeitet noch – auch das ist in Ordnung.

Ein Cronjob mit einer älteren Adresse (`…/system/cron?token=…`) läuft weiter: Der Zusatz wird nicht beachtet.

## Was der Cronjob tut

Jeder Aufruf startet, was gerade fällig ist. Die Aufgaben, mit ihren Namen:

| Aufgabe | Wofür | Wann |
| --- | --- | --- |
| `kasmin:mail:send` | sendet die Mail-Warteschlange | jeder Aufruf |
| `kasmin:mail:fetch` | sucht unzustellbare Mails im Postfach | alle 5 Minuten |
| `kasmin:mail:check` | prüft den [Direktversand](mail-server.md#direkt-versenden): Port 25 und DNS-Einträge; signiert mit DKIM, sobald der Eintrag da ist | täglich ab 4:20, stündlich, solange der DKIM-Eintrag fehlt |
| `kasmin:notifications:digest` | tägliche Zusammenfassung der Benachrichtigungen | täglich 7:00 |
| `kasmin:system:check` | Systemprüfung für den Systemstatus | stündlich |
| `kasmin:backup` | tägliche Sicherung und Kopie außerhalb des Servers | täglich ab 2:30 |
| `kasmin:groups:update` | Gruppen mit Regeln neu berechnen | stündlich |
| `kasmin:events:status` | Anmeldungen öffnen und schließen, Veranstaltungen beenden, Platzangebote verfallen lassen | jeder Aufruf |
| `kasmin:book-documents` | fällige Belege buchen (Buchhaltung) | täglich ab 3:15 |
| `kasmin:automations:run` | Automatisierungen und Erinnerungen | stündlich |
| `kasmin:webhooks:deliver` | wartende Webhooks zustellen | jeder Aufruf |
| `kasmin:continue` | lange Arbeit in Blöcken: Importe, Briefe-PDFs, Mappen, Feldnummern | jeder Aufruf |
| `kasmin:privacy:retention` | Daten löschen, deren Aufbewahrungsfrist um ist | täglich ab 3:30 |
| `kasmin:accounting:retention` | Aufbewahrung der Buchhaltung | täglich ab 3:40 |
| `kasmin:proxy:check` | Adressliste von Cloudflare und Prüfung der Proxy-Einstellung | stündlich |
| `kasmin:places:update` | erneuert die amtlichen Verzeichnisse der Postleitzahlen und Orte von Österreich, der Schweiz und Liechtenstein ([Postleitzahl und Ort](../people/people.md#postleitzahl-und-ort)) | stündlich, jedes Verzeichnis alle 30 Tage |
| `kasmin-release-check` | fragt GitHub einmal täglich nach neuen Versionen ([Aktualisieren](upgrading.md#nach-neuen-versionen-fragen)) | täglich kurz vor dem automatischen Update |
| `kasmin-auto-update` | das automatische Update, wenn eingeschaltet | jeder Aufruf, wenn fällig |

Eine tägliche oder stündliche Aufgabe läuft beim ersten Aufruf nach ihrer Uhrzeit. Ein verspäteter Aufruf schadet also nicht.

## Typische Fehler

| Anzeichen | Ursache und Abhilfe |
| --- | --- |
| Benachrichtigung *Cronjob nicht eingerichtet* (nach 15 Minuten ohne Aufruf) | Der Cronjob fehlt oder ist pausiert. Manche Hoster pausieren ihn nach Fehlern oder einem Paketwechsel: Schalten Sie ihn wieder ein. |
| Der Cron-Dienst meldet **404** | Die Adresse ist falsch. Sie lautet genau `https://<Domain>/system/cron`; übernehmen Sie sie aus Kasmin. |
| **301/302**, und „ok“ erscheint nie | Die Adresse beginnt mit `http://`. Verwenden Sie `https://`. |
| **200**, aber eine Webseite statt `"ok":true` | Die Adresse ist falsch. Sie lautet genau `https://<Domain>/system/cron`. |
| **Zeitüberschreitung** oder 500/504 | Der Hoster bricht lange Aufrufe ab. Kasmin misst das und arbeitet in kleineren Schritten ([unten](#wie-kasmin-das-budget-misst)). Dauert es bei Mails zu lang, wählen Sie jede Minute. |
| *Not installed.* (503) | Die Adresse nennt eine andere Domain als die der Installation, z. B. die alte nach einem Umzug. |
| `"ok":false` (503) | Kasmin erreicht seine Datenbank nicht. Bleibt es dabei, öffnen Sie Kasmin im Browser und fragen Sie Ihren Hoster. |

## Für Techniker:innen

### Wie Kasmin das Budget misst

Alle Aufgaben eines Aufrufs teilen sich ein **Zeitbudget**, damit ein Aufruf nie länger dauert, als der Hoster erlaubt. Wie lange das ist, steht nirgends. Darum misst Kasmin es – für die Kommandozeile und die Webadresse getrennt, weil ein Webserver einen Aufruf meist viel früher abbricht:

1. Einmal täglich, im ersten ruhigen Aufruf, wartet Kasmin nach den Aufgaben und notiert jede Sekunde die Uhrzeit.
2. Bricht der Hoster den Aufruf ab, liest der nächste die letzte Zeit. Das Budget ist diese Zeit minus 10 %, mindestens 20 Sekunden. Das Warten endet von selbst nach 80 % des Abstands zweier Aufrufe, höchstens nach 5 Minuten.
3. Bis zur ersten Messung gelten 25 Sekunden. Neu gemessen wird täglich, sofort nach einem unerwarteten Abbruch und mit *Jetzt messen* im Systemstatus (**Cronjob: Zeitbudget je Aufruf**).

Bricht der Hoster Aufrufe vor 20 Sekunden ab (zwei Messungen nacheinander), zeigt der Systemstatus rot **Cronjob: Hoster bricht Aufrufe zu früh ab** mit einem Text zum Weiterleiten an den Hoster. Verlangen Sie mindestens 30 Sekunden je Anfrage.

### Wenn ein Aufruf abgebrochen wird

Ein laufender Aufruf hält eine Sperre auf eine Datei in `storage/framework/cron`, die das Betriebssystem freigibt, sobald der Prozess endet, auch wenn der Server ihn abbricht. Der nächste Aufruf sieht das und gibt frei, was der abgebrochene gesperrt hatte, etwa die Sperre der nächtlichen Sicherung. Eine abgebrochene Aufgabe läuft zu ihrem nächsten Zeitpunkt wieder. Kennt das Dateisystem solche Sperren nicht, laufen die Sperren von selbst ab, spätestens nach einem Tag.

### Ohne `proc_open()` oder mit dem falschen PHP

Wo PHP Prozesse starten darf, läuft jede Aufgabe als eigener PHP-Befehl. Sonst laufen die Aufgaben nacheinander im Aufruf selbst, im selben Budget; `KASMIN_CRON_MODE=in_process` in `.env` wählt das absichtlich. Findet der Server für die Kommandozeile ein anderes PHP als das der Domain, zeigt der Systemstatus gelb **Cronjob: PHP für die Kommandozeile**. Fragen Sie den Hoster nach dem Pfad des richtigen PHP und tragen Sie ihn als `PHP_BINARY=/usr/bin/php8.3` in `.env` ein.

## Verwandte Themen

- [Webspace Schritt für Schritt](web-hosting.md)
- [E-Mail-Versand](mail-server.md)
- [Aktualisieren](upgrading.md)
- [Probleme und Lösungen](troubleshooting.md)
