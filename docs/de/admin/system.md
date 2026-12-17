# Systemstatus, Benachrichtigungen und Updates

## Sprache

Eine Installation arbeitet in **einer Sprache** – Deutsch oder Englisch – für alle: Verwaltung, Portal, öffentliche
Seiten, Mails und Dokumente. Sie wird bei der Installation gewählt; Administratorinnen und Administratoren ändern sie unter *Administration → Globale Einstellungen →
System → Sprache*. Es gibt keine Umschaltung pro Person oder pro Besuch.

Die Sprache bestimmt die Texte der Software. Alles, was **eingegeben** wurde – Formulare und ihre Felder, Mailvorlagen,
Namen von Rollen und Mitgliedsarten, Automatisierungen, Texte von Veranstaltungen –, gibt es einmal, und es wird nicht übersetzt:
Es bleibt genau so, wie es ist, wenn die Sprache geändert wird.

Eine Installation einer Version bis 0.27 hat solche Texte einmal pro Sprache gespeichert. Das Upgrade behält den Text in der
Sprache der Installation (den anderen, wenn dieser leer war). Bei Mailvorlagen bleibt der Text der anderen Sprache
in den Versionen der Vorlage erhalten.

## Öffentliche Adresse

*Administration → Globale Einstellungen → System → Öffentliche Adresse* ist die Adresse der Installation, z. B.
`https://ferienlager.example.org`. **Jeder Link in einer E-Mail** führt dorthin – Anmeldelinks und -codes, das Portal, Freigaben,
Abmelden, die Einstellungen für E-Mails –, ebenso die Links des Cronjobs und von Befehlen. Seit Paket 02e ist sie
**Pflicht**:

- Sie muss mit `https://` beginnen; `http://` nur für `localhost`, `127.x.x.x`, `[::1]` und `*.localhost` (Entwicklung auf dem
  eigenen Computer). Ein Port ist erlaubt (`https://ferienlager.example.org:8443`), ein Ordner auch (`https://example.org/ferienlager`,
  für Docker hinter einem Proxy); ein Schrägstrich am Ende wird entfernt.
- Nicht erlaubt: Benutzer oder Passwort, `?…`, `#…`, Leerzeichen und die Adresse einer Seite oder des Ordners `public/` statt
  der Installation (`…/admin`, `…/install`, `…/login`, `…/portal`, `…/public`, `…/index.php`) – das Feld sagt, warum.

**Was gilt – öffentliche Adresse oder `APP_URL`?** Die öffentliche Adresse (sie steht in der Datenbank, und die Datenbank gilt
vor der Umgebung, DK02). `APP_URL` in `.env` zählt nur, solange keine öffentliche Adresse eingetragen ist: als Vorschlag und für
die Links von Befehlen. Eine neue Installation setzt beide auf dieselbe Adresse: Das Einrichtungsskript schreibt die bestätigte
Adresse als `APP_URL`, und `/install` speichert sie als öffentliche Adresse. Weichen sie später voneinander ab, nennt der
Systemstatus `APP_URL` als nicht verwendet (grün); korrigieren Sie sie bei Gelegenheit in `.env`. In Docker füllt
`KASMIN_PUBLIC_URL` die öffentliche Adresse einmal bei der Einrichtung ([Docker](docker.md)).

**Bestehende Installationen ohne öffentliche Adresse** bekommen einen Vorschlag und werden erinnert, bis er bestätigt ist:

```text
öffentliche Adresse eingetragen? ──ja──► Links verwenden sie              Systemstatus: grün
        │ nein
        ▼
Vorschlag = Adresse, mit der eine Administratorin oder ein Administrator die Verwaltung zuletzt geöffnet hat
            (nur so lange gemerkt), sonst APP_URL
        │
        ├─► Systemstatus: rote Zeile „Öffentliche Adresse“ mit dem Vorschlag und einem Link zum Feld
        ├─► eine Benachrichtigung an die Administration (einmal per Mail)
        └─► Globale Einstellungen: Das Feld ist mit dem Vorschlag ausgefüllt und als „Vorgeschlagen …“ markiert
                 │
                 └─ Seite speichern ──► bestätigt: rote Zeile und Benachrichtigung verschwinden
```

Bis zur Bestätigung verwenden die Links der E-Mails den Vorschlag (Befehle und der Web-Cronjob) – E-Mails gehen also nie still
mit einer Adresse hinaus, die niemand geprüft hat: Der Systemstatus ist rot, und die Administration wurde benachrichtigt.
Beispiel: Die Administration öffnet die Installation unter `https://ferienlager.example.org`, in `.env` steht noch
`APP_URL=http://localhost`: Der Vorschlag ist `https://ferienlager.example.org`; Speichern der globalen Einstellungen bestätigt ihn.

Eine vor 02e gespeicherte Adresse, die die Regeln ablehnen (z. B. `http://ferienlager.example.org`), wird weiter verwendet, aber der
Systemstatus ist rot, bis sie korrigiert ist. Seiten der Verwaltung verwenden immer die Adresse, mit der sie geöffnet wurden;
der Web-Cronjob (`/system/cron`) bildet seine Links mit der öffentlichen Adresse, nicht mit der Adresse, die der Cron-Dienst
aufgerufen hat.

## Zeitzone

*Administration → Globale Einstellungen → Zeitzone*: die Zeitzone, in der Kasmin Uhrzeiten **anzeigt** und **entgegennimmt** und
nach der sich tägliche Läufe richten (das automatische Update um 05:00, die Sammelmail um 07:00, tägliche Automationen, „heute“
für Fälligkeiten, Alter und Buchungsdaten). Ohne Auswahl ist es UTC.

Seit Paket 11 wird jeder Zeitpunkt **in UTC gespeichert** (Spalten vom Typ `DATETIME`, ohne die Grenze 19. Jänner 2038 von
`TIMESTAMP`). Die Zeitzone kann jederzeit geändert werden: Eine Änderung ändert nur die Anzeige, nie den gespeicherten
Zeitpunkt – ein Login-Link, der in 30 Minuten abläuft, läuft weiter in 30 Minuten ab.

```
 gespeichert (UTC)       angezeigt in Europe/Vienna      nach Wechsel auf Europe/London
 2027-01-05 18:00        05.01.2027 19:00 (UTC+1)        05.01.2027 18:00
 2027-07-06 17:00        06.07.2027 19:00 (UTC+2)        06.07.2027 18:00
```

- **Daten** (Geburtstage, Buchungsdaten, Fälligkeiten) haben keine Zeitzone: Der 1. August bleibt der 1. August, egal was
  eingestellt ist.
- **Sommerzeit:** Eine Uhrzeit in der Stunde, die im Frühling übersprungen wird (02:30 am letzten Sonntag im März in Wien), gilt
  als 03:30 Sommerzeit; eine in der Stunde, die es im Herbst doppelt gibt, als die zweite (Winterzeit).
- **REST/MCP** antworten mit dem Versatz der Zeitzone (`2027-07-06T19:00:00+02:00`) und lesen Zeiten ohne Versatz als Ortszeit –
  siehe [die API](api.md#datum-und-uhrzeit).
- **Datenbank:** Kasmin arbeitet auf jeder Verbindung in UTC (MariaDB/MySQL: `time_zone = '+00:00'`); die Zeitzone des Servers
  oder des Hosters spielt keine Rolle.

### Die Umstellung auf UTC (Update auf Paket 11)

Das Update rechnet das Gespeicherte einmal aus der Zeitzone der Einstellungen nach UTC um; der Bericht des Updates nennt, wie
viele Werte es umgerechnet hat (*Zeiten werden ab jetzt in UTC gespeichert: 12 345 gespeicherte Zeiten … aus der Zeitzone
Europe/Vienna nach UTC umgerechnet*).

- MariaDB/MySQL: Jede `TIMESTAMP`-Spalte wird `DATETIME` (NULL / NOT NULL und Vorgabewerte bleiben). Die Datenbank kopiert dafür
  jede Tabelle; bei großen Tabellen (Audit-Log, Mail-Protokoll) dauert das etwa eine Minute je Million Zeilen. Die Werte werden
  mit der Zeitzone gelesen, die der Server den Verbindungen bisher gab, damit sich keiner verschiebt.
- Danach wird jeder Datum-Zeit-Wert um den Versatz seines eigenen Tages (Sommer- oder Winterzeit) verschoben, in Blöcken zu 5000
  Zeilen. Ein abgebrochener Lauf (Zeitlimit des Hosters) macht beim nächsten `kasmin:upgrade` dort weiter, wo er stehen blieb;
  kein Wert wird doppelt verschoben.
- Solange das Upgrade wartet (Dateien der neuen Version, Datenbank noch nicht aktualisiert), sucht der Cronjob nur nach
  Releases und führt das automatische Update aus; Mails, Erinnerungen, Automationen, Sicherungen und die übrigen Aufgaben
  warten, bis das Upgrade fertig ist. Sonst schriebe der neue Code Zeiten in UTC in Zeilen, die die Umrechnung danach
  verschiebt. Nur eine Anmeldung in dieser Zeit (Administratorinnen und Administratoren, die das Upgrade starten) wird
  geschrieben: ihre Zeit der letzten Anmeldung kann dann um den Versatz abweichen.
- Nicht umgerechnet: Daten sowie Zeiten in Texten oder JSON (sie tragen ihren Versatz oder bleiben Ortszeiten). Zeiten, die
  frühere Migrationen desselben Updates geschrieben haben, können um den Versatz abweichen (einige Zeilen der Einstellungen).
- Ohne Zeitzone in den Einstellungen (UTC) verschiebt sich nichts.
- **Sicherungen von vor der Umstellung** (ab 0.64.2): Eine Sicherung einer älteren Version lässt sich wie gewohnt
  wiederherstellen (*Sicherung wiederherstellen*); das folgende Upgrade rechnet sie um. Ihre `TIMESTAMP`-Spalten werden in der
  Zeitzone des Servers zurückgeschrieben, in der die alte Version sie las und in der das Update sie wieder liest – 0.64.0 und
  0.64.1 schrieben sie in UTC, sodass auf einem Server, der nicht in UTC läuft, jede Zeit um den Versatz des Servers daneben
  lag (2 Stunden in mitteleuropäischer Sommerzeit). Kasmin erkennt eine solche Sicherung an ihrer ersten Zeile, die die
  Ortszeit der Einstellungen zeigt (`… 2027-08-01T12:00:00+02:00`); eine Sicherung ab 0.64 zeigt UTC (`+00:00`). War die
  Zeitzone der Einstellungen zur Zeit der Sicherung gerade UTC (z. B. `Europe/London` im Winter), gilt eine alte Sicherung als
  eine von 0.64 – auf einem Datenbankserver in UTC (z. B. Docker) macht das keinen Unterschied.

  ```
  Sicherung von 0.63 (Server +02:00)   wiederhergestellt von 0.64.0   ab 0.64.2
  expires_at 12:00 (Ortszeit)          12:00 als UTC gelesen          12:00 in der Zone des Servers
  nach dem Update                      12:00 UTC = 14:00 Ortszeit     10:00 UTC = 12:00 Ortszeit
  ```

- Eine Sicherung, die noch `TIMESTAMP`-Spalten hat (von `kasmin:upgrade` direkt vor der Umstellung), beginnt ab 0.64.2 mit
  `SET time_zone='+00:00';`, damit auch das Wiederherstellen mit `mysql` oder phpMyAdmin ihre Zeiten behält.

## Systemstatus

*Administration → System → Systemstatus* (nur Administratorinnen und Administratoren) zeigt:

- die PHP-Version und das Datum, bis zu dem sie Sicherheitsupdates bekommt
- **Fehlerdetails** (`APP_DEBUG`): eine **Warnung**, wenn sie im Echtbetrieb oder auf einer anderen Adresse als diesem
  Computer eingeschaltet sind – siehe [Fehlerdetails und Protokoll](#fehlerdetails-und-protokoll)
- **Protokoll**: im Echtbetrieb eine **Warnung**, wenn es eine einzige, ohne Grenze wachsende Datei ist oder mehr als
  Warnungen schreibt – siehe [Fehlerdetails und Protokoll](#fehlerdetails-und-protokoll)
- **Dateien außerhalb von public/**: ein **Fehler**, wenn der Webserver `.env`, `composer.json`, `vendor/` oder `storage/`
  über die Adresse der Installation ausliefert – siehe [Hosting → Der Ordner der Domain](hosting.md#der-ordner-der-domain-public)
- **OPcache**: an oder aus, ob der Server geänderte Dateien selbst erkennt und ob Kasmin ihn nach einem Update leeren kann –
  siehe [Aktualisieren → OPcache](upgrading.md#opcache-nach-einem-update)
- PHP-Erweiterungen, Funktionen und Schreibrechte: *Jeden Punkt anzeigen* führt jeden einzeln an, mit seinem Zweck und
  ob er vorhanden ist (die ganze Liste: [Hosting](hosting.md#was-der-server-bieten-muss))
- den Speicher, den PHP verwenden darf: eine **Warnung unter 128 MB**; ab 128 MB in Ordnung, mit **256 MB empfohlen**, bis sie
  erreicht sind, und ob der Server Kasmin für große PDFs 256 MB belegen lässt – nur als Reserve, jede Funktion arbeitet mit
  128 MB (siehe [Hosting](../operations/hosting.md#warum-128-mb-und-30-sekunden-reichen)). Die Zeile *Mappe der Veranstaltung* von 0.48 entfällt mit 0.49:
  Die Mappe der Veranstaltung entsteht in Blöcken und braucht keinen zusätzlichen Speicher ([Listen](lists.md#bis-30-kinder-sofort-mehr-im-hintergrund-seit-049))
- ob der Cronjob läuft (letzter Lauf des Schedulers; ein **Fehler nach 15 Minuten** ohne Lauf, siehe
  [Hosting → Der Cronjob](hosting.md#der-cronjob-erforderlich))
- **das Zeitbudget des Cronjobs** (seit 0.48), als Zeile der Prüfungen und als Abschnitt **Cronjob: Zeitbudget je Aufruf**:
  woher das Budget kommt („Hoster bricht nach 33 s ab → Budget 29 s“, „kein Abbruch bis zur Obergrenze gemessen – Cron läuft
  alle 5 Min., deshalb endet ein Lauf nach 240 s“ oder der Startwert von 25 s), wann gemessen wurde, der Abstand der Aufrufe und
  die Obergrenze, `max_execution_time`, wie der Cron-Aufruf es sieht, ob die Aufgaben als eigene PHP-Befehle oder im Aufruf
  selbst laufen (ohne `proc_open()`), die letzten zehn Messungen und der Knopf **Jetzt messen**: Der nächste Aufruf des Cronjobs
  misst, auch wenn Mails oder Importe warten. Der Knopf steht im Audit-Log, wie jede Änderung des Budgets. Wie die Messung
  geht: [Hosting → Wie Kasmin das Budget misst](../operations/cron.md#wie-kasmin-das-budget-misst)
- alte Mails, die in der Warteschlange warten
- **Datenschutzerklärung** (seit N9a): eine **Warnung**, solange *Administration → Organisation → Adresse der
  Datenschutzerklärung* leer ist – öffentliche Formulare können sie dann nicht verlinken (siehe
  [Datenschutz](privacy.md#datenschutzerklärung-in-öffentlichen-formularen))
- **Mail-Testmodus**: eine Warnung mit der Adresse, solange jede Mail an eine Testadresse geht – ein- und ausgeschaltet unter
  [E-Mail-Versand → Testmodus](mail.md#testmodus) (seit der Feedback-Runde 02e; vorher in den globalen Einstellungen)
- Datenbank: Produkt und Version des Servers (zum Beispiel „MariaDB 11.4“) und die Schemaversion; ein **Fehler** (rot, seit
  0.47.2; vorher eine Warnung) bei einem Server älter als MariaDB 10.11 oder MySQL 8.4, mit einer Systembenachrichtigung an
  die Administrator:innen – Kasmin läuft dort weiter, bekommt aber keine Updates mehr, siehe
  [Hosting → Datenbank-Versionen](../operations/hosting.md#datenbank-versionen-seit-0462)
- **Speicher-Engine der Tabellen** (nur MariaDB/MySQL): ein **Fehler**, wenn eine Tabelle nicht InnoDB verwendet –
  siehe [InnoDB](#innodb-die-speicher-engine-der-tabellen) unten
- **der Schlüssel der Installation**: eine Warnung, solange er noch nie gesichert wurde, mit dem Link *Sichern auf der
  Seite Datensicherungen* (seit der Feedback-Runde 02e wird der Schlüssel auf der Seite *Datensicherungen* gesichert,
  vorher auf dieser Seite) – siehe [Schlüssel sichern](#schlüssel-sichern)
- installierte und neueste Version von Kasmin
- **Reverse-Proxy** (seit 02g): ob Kasmin einem Proxy vertraut und welchen Kopfzeilen – „Kein Proxy eingestellt“, „nginx unter
  127.0.0.1; vertraute Kopfzeilen: …“, „Cloudflare: 22 Adressbereiche vom 03.12.2026 …“ –, `KASMIN_TRUSTED_PROXIES` und
  Einträge darin, die keine Adressen sind (Warnung), eine **Warnung**, wenn Cloudflare ohne Liste seiner Adressen oder mit
  einer älter als 3 Tage gewählt ist, und jede offene Warnung der Proxy-Einstellung (Anfragen über Cloudflare ohne die
  Einstellung, Cloudflare gewählt, aber nicht verwendet) – siehe [Hosting → Reverse-Proxys und Cloudflare](../operations/hosting.md#reverse-proxy)
- **DNS-Einträge für Mail** jeder Absenderdomain: SPF und DMARC immer, DKIM nur, wo Kasmin selbst signiert – jeweils mit
  einem konkreten Vorschlag für den DNS-Eintrag. DMARC sollte `p=reject` verwenden; alles Schwächere wird als Warnung
  angezeigt. Die Überschrift nennt das Konto und den Versandweg (*Mailserver des Anbieters*, *SMTP-Relay ohne Signatur*,
  *Direkt an den Mailserver der Empfänger*). Seit der Feedback-Runde 02e erscheint die **DKIM-Zeile** nur bei *SMTP-Relay
  ohne Signatur* und *direkter Zustellung*: Kasmin liest den TXT-Eintrag unter `<Selektor>._domainkey.<DKIM-Domain>` und
  vergleicht ihn mit dem öffentlichen Schlüssel des Mailkontos – grün, wenn sie übereinstimmen, rot, wenn der Eintrag fehlt,
  abweicht (z. B. nach einem neuen Schlüssel) oder noch kein Schlüssel erzeugt ist. Beim *Mailserver des Anbieters* gibt es
  keine DKIM-Zeile: Der Anbieter signiert mit eigenem Schlüssel und Selektor, die Kasmin weder kennt noch braucht – siehe
  [Mail → Wer mit DKIM signiert](mail.md#wer-mit-dkim-signiert).

Am Ende der Seite zeigt *PHP-Konfiguration (phpinfo)*, was der Server bietet – Versionen, Erweiterungen, Grenzen. Hoster fragen danach.
Die Schlüssel und Passwörter der Installation werden weggelassen; jede Ansicht wird protokolliert.

## Systembenachrichtigungen

Systembenachrichtigungen gehen **nur an Personen mit der Rolle Administration, die sich anmelden dürfen** (nicht gesperrt, siehe
[Anmelden](login.md#wer-sich-anmelden-darf)). Sie erscheinen als Karten auf dem Dashboard und auf jeder anderen Seite als **eine
Zeile** oben (*2 Hinweise zum System offen – Anzeigen – Systemstatus →*, N9b), damit der Inhalt der Seite auf dem ersten
Bildschirm bleibt, und werden **einmal** per E-Mail gesendet:

- der Cronjob läuft nicht
- die installierte PHP-Version ist die niedrigste, die noch unterstützt wird (mit dem Datum ihres Supportendes) – aktualisieren Sie PHP, bevor
  neuere Versionen von Kasmin ein neueres PHP verlangen (siehe [Versionierung](../../development/versioning.md))
- eine neuere Version von Kasmin ist verfügbar
- der Schlüssel der Installation wurde noch nie gesichert (bis er es ist; die Benachrichtigung verlinkt auf die Seite
  *Datensicherungen*, siehe [Schlüssel sichern](#schlüssel-sichern))
- Tabellen der Datenbank verwenden nicht InnoDB (siehe [InnoDB](#innodb-die-speicher-engine-der-tabellen))
- die Proxy-Einstellung passt nicht zu den Anfragen (seit 02g): *Anfragen kommen über Cloudflare*, *Anfragen kommen direkt
  statt über Cloudflare* (seit Paket 16; davor: *Keine Anfrage über Cloudflare*), *Keine Adressliste von Cloudflare* / *Adressliste von Cloudflare veraltet*. Sie bleiben außerdem als **gelber
  Hinweis auf jeder Seite** der Verwaltung für Administrator:innen, bis sie behoben sind, und erledigen sich von selbst – siehe
  [Hosting → Passt die Einstellung?](../operations/hosting.md#passt-die-einstellung-die-prüfungen)

<a id="buttons-of-the-notifications"></a>

### Knöpfe: wohin eine Meldung führt (seit Paket 16)

Jede Meldung hat einen **Knopf, der ihr Ziel nennt** – die Einstellung oder Seite in Kasmin, wo die Ursache behoben wird –
statt *Mehr erfahren*. Die Dokumentation ist höchstens ein kleiner zweiter Link *Anleitung*. Wo sich in Kasmin selbst nichts
beheben lässt (das Hosting muss handeln), heißt der Knopf *Anleitung öffnen* und der zweite Link *Systemstatus öffnen*. Die Mail
an die Administrator:innen hat dieselben Links mit denselben Beschriftungen.

| Meldung | Knopf | Zweiter Link |
|---|---|---|
| Proxy-Einstellung (alle drei: über Cloudflare, direkt statt über Cloudflare, Adressliste) | *Proxy-Einstellungen öffnen* | *Anleitung* |
| keine (gültige) öffentliche Adresse | *Öffentliche Adresse prüfen* | *Anleitung* |
| der Schlüssel der Installation wurde nie gesichert | *Schlüssel sichern* (Seite *Datensicherungen*) | *Anleitung* |
| Tabellen ohne InnoDB | *Systemstatus öffnen* (dort der Knopf *Tabellen auf InnoDB umstellen*) | *Anleitung* |
| weniger als zwei Freigebende beim Vier-Augen-Prinzip; Aufbewahrung der Belege nicht gewählt | *Buchhaltungs-Einstellungen öffnen* | *Anleitung* |
| ein Beleg konnte nicht gebucht werden | *Perioden öffnen* | *Anleitung* |
| ein Formular mit einer Bezeichnung doppelt | *Formulare öffnen* | *Anleitung* |
| gleichzeitige Mitgliedschaften | *Betroffene Personen anzeigen* – die Personenliste mit dem Filter *Gleichzeitige Mitgliedschaften* | *Systemstatus öffnen* (die Liste mit den Mitgliedschaften) |
| eine neue Version von Kasmin | *Aktualisierung öffnen* – die Seite *Aktualisierung* in Kasmin (davor: das Release auf GitHub) | – |
| Cronjob fehlt oder wird zu früh abgebrochen, PHP zu alt, APP_DEBUG an, Datenbankserver zu alt, herunterladbare Dateien | *Anleitung öffnen* | *Systemstatus öffnen* |

Meldungen, die beim Update auf Paket 16 offen waren, bekommen ihren Knopf sofort (das Update stellt die mit ihnen gespeicherte
Adresse um); die alte Warnung *Keine Anfrage über Cloudflare* erledigt sich dabei.

<a id="dismissed-notifications"></a>

### Später erinnern und wieder einblenden (seit Paket 16)

**Später erinnern** (bis N9b *Ausblenden*) auf einer Karte gilt nur für **Sie** und für **sieben Tage**: Die Meldung bleibt für
die anderen Administrator:innen und im Systemstatus offen, bis ihre Ursache behoben ist, und ist für Sie nach einer Woche wieder
eine Karte, wenn sie noch offen ist. Damit sie in der Zwischenzeit nicht vergessen wird:

- das **Dashboard** sagt *2 ausgeblendete Meldungen sind noch offen – anzeigen*. *anzeigen* listet sie darunter auf, gedämpft
  dargestellt, jede mit ihren Knöpfen und **Einblenden**: Das hebt das Ausblenden für Sie auf – sie ist wieder eine normale
  Karte, auf jeder Seite;
- der Menüpunkt **Systemstatus** hat einen **Zähler** mit der Zahl der offenen Meldungen, die Sie ausgeblendet haben (Tooltip:
  *2 ausgeblendete Systemmeldungen sind noch offen*);
- die Seite **Systemstatus** listet oben **alle** offenen Meldungen, mit ihren Knöpfen und **Später erinnern** bzw. **Einblenden**
  (eine ausgeblendete ist gedämpft und mit *ausgeblendet* markiert). Die Karten oben auf den Seiten erscheinen dort nicht, damit
  nichts doppelt steht.

Was gleich bleibt: Eine **erledigte** Meldung (Ursache behoben) verschwindet für alle; eine Meldung, die später **wieder
auftritt** (nach dem Erledigen neu erkannt), ist wieder für alle eine Karte, auch für die, die sie vorher ausgeblendet hatten. Eine
Meldung wird einmal gemailt; das Einblenden schickt keine zweite Mail.

```
 Cronjob fehlt     ─► Karte für Ada und Ben, Mail an beide
 Ada: Ausblenden   ─► Ada: keine Karte; Dashboard „1 ausgeblendete Meldung ist noch offen – anzeigen“; Zähler 1 bei Systemstatus
                      Ben: Karte wie bisher
 Ada: Einblenden   ─► Ada: wieder eine Karte (keine Mail)
 Cronjob läuft     ─► erledigt: für beide weg, Zähler 0
 Cronjob fehlt     ─► wieder eine Karte für beide (und eine Mail)
```

**Dashboard und das gelbe Band.** Die Warnungen zur Proxy-Einstellung stehen außerdem als gelbes Band auf jeder Seite. Auf dem
**Dashboard** entfällt das Band, solange dieselbe Meldung dort als Karte steht (nicht ausgeblendet) – es würde dasselbe zweimal
sagen. Auf jeder anderen Seite, und auf dem Dashboard, nachdem Sie die Karte ausgeblendet haben, bleibt das Band, bis die
Einstellung behoben ist.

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
| der zweite Faktor | das Geheimnis der Authenticator-App jeder Verwaltungsrolle |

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
nicht). Bis zur Feedback-Runde 02e stand dieser Abschnitt auf der Seite *Systemstatus*; er ist zu den Datensicherungen
gewandert, weil der Schlüssel zu ihnen gehört: Eine Sicherung öffnet Sicherheitsblätter, IBANs und die Passwörter der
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
2. **Noch einmal bestätigen**: Administrator:innen mit zweitem Faktor geben den aktuellen Code ihrer Authenticator-App
   ein; ohne zweiten Faktor (z. B. `KASMIN_SECOND_FACTOR` aus) schickt *Code per Mail senden* einen Einmal-Code an die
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
geschrieben wurde – außer der alte Schlüssel kommt nach `APP_PREVIOUS_KEYS`. Er beendet außerdem alle Sitzungen, macht
die Links in Mails ungültig, und der zweite Faktor der Administrator:innen ist nicht mehr lesbar (sie richten ihn neu
ein). Ändern Sie den Schlüssel nicht ohne Grund.

### Warum nicht über die REST-API oder MCP

Der Schlüssel öffnet jeden verschlüsselten Wert der Installation, auch für jemanden, der nur eine Kopie der Datenbank
hat. Ein API-Token wird in Programmen gespeichert und an Assistenten gegeben; es bestätigt nie neu, und ein
KI-Assistent würde den Schlüssel an seinen Anbieter weitergeben. Den Schlüssel sichert ein Mensch, einmal, nach der
Bestätigung mit dem zweiten Faktor oder einem Code per Mail – deshalb gibt es dafür bewusst **keinen Endpunkt und kein
Werkzeug**, und `GET /settings` enthält ihn nie. Wann er zuletzt gesichert wurde, steht im Protokoll (`audit:read`).

## Fehlerdetails und Protokoll

**Datenbankfehler ohne Daten (seit 0.46.2).** Scheitert eine Abfrage, enthält der Fehler des Frameworks die Abfrage mit
allen eingesetzten Werten – Namen, E-Mail-Adressen, Geburtsdaten –, und die Datenbank wiederholt oft einen davon
(*Duplicate entry 'alex@example.org'*). Kasmin schreibt das nie ins Protokoll. Eine gescheiterte Abfrage wird so
protokolliert:

```
Database error (SQLSTATE 23000, error 1062): Duplicate entry '?' for key '?' in: insert into `people` (`first_name`, …) values (?, …)
{"connection":"mariadb","at":["app/Support/People/PersonFields.php:412", …]}
```

– der Code des Fehlers, die Meldung des Servers mit `?` statt jedes Werts in Anführungszeichen, die Abfrage mit ihren
Platzhaltern und die Stelle in Kasmin. Dasselbe gilt, wenn ein anderer Fehler den Datenbankfehler umschließt – z. B. einer
in einer Seitenvorlage, dessen Meldung die Abfrage mit ihren Werten wiederholen würde (seit 0.46.3): Das Protokoll nennt den
äußeren Fehler und seine Meldung, mit dem Datenbankfehler wie oben beschrieben. Vertrauliche Felder standen ohnehin nie im
Klartext im Protokoll (sie sind in der Datenbank verschlüsselt).

**Eine fehlgeschlagene Buchung** (Buchhaltung) zeigt Kasmin der Administration als Systemmeldung *Eine Buchung ist
fehlgeschlagen*, die auch in der Sammelmail steht. Sie nennt den Grund, wenn eine Regel der Buchhaltung die Buchung
verhindert hat (z. B. *die Periode ist abgeschlossen*); bei jedem anderen Fehler sagt sie nur *Ein technischer Fehler ist
aufgetreten* (seit 0.46.3) – die Einzelheiten stehen im Protokoll, das den Beleg mit Art und Nummer nennt (z. B.
`payment id 7`) und nicht mit der zahlenden Person. Seit 0.47.1 nennen auch die Systemmeldung und ihre Mail **keinen Namen**:
nur die Art des Belegs mit Nummer oder Datum, also *die Rechnung R17*, *die Zahlung vom 01.03.2027*, *die Rückzahlung vom
02.03.2027* oder *die Auslage Nr. 42 vom 01.03.2027* (der Zweck einer Auslage ist freier Text und kann Namen enthalten, er
fehlt deshalb ebenfalls). Wer der Beleg ist, zeigt Kasmin selbst: Auf der Seite *Buchungsperioden* listet *Fehlende Belege
buchen* jeden Beleg, der wieder scheitert, mit Namen (*die Zahlung vom 01.03.2027 (Kim Krause): …*). Grund: Die Sammelmail
geht durch fremde Mailserver und liegt in Postfächern, die Kasmin nicht schützt.

**Das Protokoll (`storage/logs/`).** Im Echtbetrieb schreibt Kasmin **eine Datei pro Tag** (`laravel-2027-03-01.log`),
bewahrt sie **14 Tage** auf und schreibt nur **Warnungen und Fehler**. Das Setup-Skript schreibt diese Werte seit 0.46.2 in
die `.env`:

```
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning
```

Eine vor 0.46.2 eingerichtete Installation hat `LOG_STACK=single` und `LOG_LEVEL=debug` in ihrer `.env` – eine Datei, die
ohne Grenze wächst und alles schreibt. **Seit 0.47.1 ändert das Update sie selbst** (in seinem Abschluss-Schritt: das
Selbst-Update, das automatische Update und *Jetzt aktualisieren* nach von Hand hochgeladenen Dateien) – aber nur genau diese
alten Vorgabewerte und nur im Echtbetrieb (`APP_ENV=production`):

```text
.env vor dem Update               .env nach dem Update
LOG_STACK=single          ──►     LOG_STACK=daily
LOG_LEVEL=debug           ──►     LOG_LEVEL=warning
LOG_LEVEL=info                    LOG_LEVEL=info          (von jemandem gewählt: bleibt)
LOG_STACK=single,slack            LOG_STACK=single,slack  (bleibt)
# LOG_LEVEL=debug                 # LOG_LEVEL=debug       (ein Kommentar: bleibt)
```

Jede andere Zeile der Datei bleibt genau wie sie war – Kommentare, Reihenfolge, Leerzeilen, Anführungszeichen,
Zeilenenden, die anderen Werte; die Datei wird in einem Schritt mit ihren Rechten ersetzt. Wie die Datei geschrieben wird,
seit der Prüfung vor 0.47.1:

- die neue Datei bekommt die Rechte der `.env`, **bevor** der Inhalt hineinkommt – die Geheimnisse darin (`APP_KEY`,
  Passwörter) sind nie für mehr Personen lesbar, auch nicht für einen Augenblick;
- eine `.env`, die ein **Link** ist (ein Deployment hält sie in einem gemeinsamen Ordner), bleibt ein Link; geändert wird die
  Datei, auf die er zeigt;
- eine absichtlich **schreibgeschützte** `.env` bleibt unverändert, auch wenn der Ordner beschreibbar ist (der Bericht sagt
  das, siehe unten);
- eine `.env`, die **einem anderen Benutzer oder einer anderen Gruppe** gehört (dem FTP-Benutzer, einer Gruppe, über die der
  Webserver sie liest), wird an Ort und Stelle geschrieben, damit Eigentümer und Gruppe bleiben;
- jede Änderung läuft unter einer Sperre (`storage/framework/kasmin-env.lock`), damit zwei gleichzeitige Änderungen (Cronjob
  und ein Update im Browser) einander nicht aufheben; ist eine Zeile zu lang für das Suchmuster, wird nichts geschrieben.

Der Bericht des Updates nennt die
Änderung (*Datei .env: LOG_STACK von single auf daily geändert …*) – auf der Seite am Ende des Updates, in der Mail des
automatischen Updates, im Audit-Protokoll und im Protokoll des Servers. Ein zweites Update ändert nichts mehr. Lässt sich die
Datei nicht schreiben (keine Rechte), sagt der Bericht das, und der Systemstatus behält seine **Warnung** *Protokoll*: Ändern
Sie die zwei Zeilen in der `.env` über FTP oder den Dateimanager Ihres Hostings (keine Shell nötig). Ohne die Zeilen gelten im
Echtbetrieb die Werte oben. Docker hat keine `.env` (es gelten die Variablen des Containers): Dort wird nichts geändert.

**Fehlerdetails (`APP_DEBUG`).** Mit `APP_DEBUG=true` zeigt eine Fehlerseite ihre Details **allen**: den Code, die
Abfrage, Daten von Personen. Das Setup-Skript schreibt `APP_DEBUG=false`; wer `.env.example` von Hand kopiert, bekommt
`APP_DEBUG=true` und `APP_ENV=local`. Der Systemstatus zeigt einen roten **Fehler**, wenn Fehlerdetails im Echtbetrieb
eingeschaltet sind oder auf einer anderen Adresse als diesem Computer (`localhost`) – der zweite Fall findet die kopierte
`.env.example` (seit 0.47.1; vorher eine gelbe Warnung). Die Administrator:innen bekommen außerdem die Systembenachrichtigung
*Fehlerdetails sind eingeschaltet (APP_DEBUG)*: Die stündliche Prüfung meldet sie, solange es so ist, sie wird **einmal**
gemailt (nicht bei jedem Lauf des Cronjobs) und erledigt sich von selbst, sobald die Einstellung aus ist. Setzen Sie
`APP_DEBUG=false` und `APP_ENV=production` in der `.env` (per FTP oder im Dateimanager Ihres Hostings); Kasmin ändert diese
Zeile nicht selbst – vielleicht hat sie jemand absichtlich kurz eingeschaltet.

## InnoDB: die Speicher-Engine der Tabellen

MariaDB und MySQL können eine Tabelle in verschiedenen **Speicher-Engines** ablegen. Kasmin braucht **InnoDB** – seit
vielen Jahren der Standard beider: Es hat Transaktionen (eine Rechnung und ihre Buchung werden gemeinsam gespeichert
oder gar nicht), Zeilensperren (zwei Personen, die im selben Moment eine Rechnung stellen, bekommen nicht dieselbe
Nummer) und Fremdschlüssel. Die ältere Engine **MyISAM** hat nichts davon, und die Datenbank beschwert sich nicht – sie
übergeht es stillschweigend.

- Kasmin legt jede Tabelle mit InnoDB an, egal, was der Server als Standard hat.
- Die Installer (`kasmin-setup.php`, `/install`, `php artisan kasmin:install`) prüfen, dass der Server InnoDB kann, und
  brechen mit einer klaren Meldung ab, wenn nicht – dann wird nichts installiert.
- Der **Systemstatus** prüft jede Tabelle: *Speicher-Engine der Tabellen – alle 128 Tabellen verwenden InnoDB*, oder
  ein **Fehler** mit den Tabellen, die es nicht tun, z. B. *2 Tabellen verwenden nicht InnoDB: payments (MyISAM), people
  (MyISAM)*, dazu eine Systembenachrichtigung. Das passiert nach einem Umzug auf einen anderen Server, wenn die Tabellen
  in eine Datenbank mit dem Standard MyISAM importiert wurden.
- **Tabellen auf InnoDB umstellen** (Knopf unter dem Fehler, Administrator:innen): Kasmin macht zuerst ein Backup und
  stellt die Tabellen nacheinander um (`ALTER TABLE … ENGINE = InnoDB`); die Daten bleiben, wie sie sind. Fremdschlüssel,
  die MyISAM übergangen hat, werden nicht nachträglich angelegt. In phpMyAdmin geht dasselbe mit *Operationen →
  Tabellenoptionen → Speicher-Engine → InnoDB* für jede angezeigte Tabelle.
- **Das Update auf 0.34** stellt solche Tabellen selbst um, nach dem Backup des Updates und vor seinen neuen Tabellen: Diese
  haben Fremdschlüssel auf *people*, *groups*, *roles* und *events*, und InnoDB lehnt sie zu einer MyISAM-Tabelle ab (das Update
  bliebe auf halbem Weg stehen, und der Knopf oben ist während eines ausstehenden Updates nicht erreichbar).

SQLite (Tests, kleine Probeinstallationen) hat keine Speicher-Engines; die Prüfungen entfallen dort.

## Über Kasmin und der Haftungsausschluss

Am Ende der Seite Systemstatus zeigt *Über Kasmin* die Version, die Lizenz (GNU AGPL-3.0), den Quellcode, diese
Dokumentation und den **Haftungsausschluss**:

> Kasmin ist freie Software unter der GNU Affero General Public License v3.0 (AGPL-3.0): Alle dürfen Kasmin nach den
> Bedingungen dieser Lizenz verwenden, ändern und weitergeben. Kasmin wird so bereitgestellt, wie es ist, ohne jede
> Gewährleistung (Abschnitte 15 und 16 der AGPL). Es besteht kein Anspruch auf Support, Ersatz, Schadenersatz,
> Gewährleistung oder Garantie – weder gegenüber den Entwickler:innen noch gegenüber allen, die an Kasmin mitwirken. Die
> Nutzung erfolgt auf eigene Gefahr, auch bei Datenverlust. Regelmäßige Backups, die außerhalb des Servers aufbewahrt
> werden, und die sichere Aufbewahrung des Schlüssels der Installation sind Sache der Betreiber:innen. Was gesetzlich
> nicht ausgeschlossen werden kann (z. B. die Haftung für Vorsatz oder grobe Fahrlässigkeit), bleibt unberührt.

Der Web-Installer verlangt die Bestätigung, bevor er installiert; wer wann wo bestätigt hat (Web-Installer,
Kommandozeile, Systemseite), wird mit der Installation gespeichert und hier angezeigt. Eine Installation durch ein
Skript oder einen Container ohne Bestätigung zeigt *Für diese Installation noch nicht bestätigt* und einen Knopf für
Administrator:innen. Der Text ist derselbe wie im [README](https://github.com/kasmin-org/kasmin#disclaimer) und auf der
[Installationsseite](../operations/installation.md#haftungsausschluss). Ändert er sich einmal inhaltlich, wird erneut danach gefragt.

## Aktualisieren

Auf gewöhnlichem Webhosting kann jede Administratorin und jeder Administrator Kasmin auf der Systemseite aktualisieren. *Auf Aktualisierung prüfen* listet **jede
neuere Version** auf – gibt es mehrere, wählen Sie, auf welche aktualisiert wird (zu Beginn ist die neueste gewählt; die Versionen
dazwischen müssen nicht zuerst installiert werden, und eine ältere Version lässt sich nicht wieder installieren). Unter der Auswahl zeigt die Seite
**alles, was sich** zwischen der installierten und der gewählten Version **ändert**, aus dem Changelog, sowie die
Voraussetzungen dieser Version (PHP-Version, Erweiterungen, Funktionen, Schreibrechte, Speicherplatz und seit 0.46.2 die
Version des Datenbankservers, die die neue Version braucht). *Jetzt auf … aktualisieren* lädt das Paket herunter – nur aus
den Releases von Kasmin auf GitHub (`https://github.com/kasmin-org/kasmin/releases/download/…`) und nur über HTTPS, auch
wenn GitHub den Download weiterleitet (seit 0.46.3, wie das Setup-Skript) – und prüft seine Prüfsumme, sichert die Datenbank und die Programmdateien, ersetzt die Dateien (und stellt die alten wieder her, wenn
etwas fehlschlägt), leert OPcache ([warum](upgrading.md#opcache-nach-einem-update)) und aktualisiert dann in einem zweiten
Schritt die Datenbank.

**GitHub nach neuen Versionen fragen (seit 0.47.1).** GitHub beantwortet ohne Anmeldung höchstens **60 Abfragen pro Stunde
von einer IP-Adresse**, und bei Shared Hosting gehen die Installationen vieler Kundinnen und Kunden über dieselbe Adresse
hinaus. Kasmin fragt deshalb sparsam: Seit 0.47.2 fragt der Cronjob **einmal täglich, wenige Minuten vor der Uhrzeit des
automatischen Updates** (05:00 bei neuen Installationen) – Einzelheiten unter
[Aktualisieren → Nach neuen Versionen fragen](upgrading.md#nach-neuen-versionen-fragen-seit-0471). Der Systemstatus zeigt es
als *Update-Prüfung (GitHub)*: *Zuletzt gefragt vor 9 Stunden. 1 Abfrage in den letzten 24 Stunden. GitHub erlaubt von
dieser Adresse in dieser Stunde noch 59. Nächste Prüfung um 04.03.2027 04:47 (einmal täglich, kurz vor der Uhrzeit der
automatischen Updates 05:00).* – nach einem Fehlschlag ist die nächste Prüfung eine Stunde später (am selben Tag noch einmal) –,
oder als Warnung *GitHub-Limit erreicht (gemeinsame
IP-Adresse des Hosters), nächste Prüfung um 15:10.*

**Docker:** Die Aktualisierung an Ort und Stelle ist abgeschaltet. Holen Sie das neue Image (z. B. `ghcr.io/kasmin-org/kasmin:latest`) und
erstellen Sie den Container neu; das Upgrade der Datenbank läuft mit `php artisan kasmin:upgrade` (oder dem Upgrade-Hook).

## Eine Einstellung finden

Jede Einstellungsseite hat oben ein Suchfeld: *Administration → Globale Einstellungen*, *Administration → Organisation*,
*Administration → E-Mail-Versand*, *Kommunikation → Newsletter*, *Finanzen → Einstellungen → Rechnungen* und
*Finanzen → Einstellungen → Buchhaltung*. Tippen Sie ein Wort (z. B. *IBAN* oder *Aufbewahrung*):

1. **Zuerst die offene Seite.** Nur die passenden Einstellungen und Abschnitte bleiben sichtbar; nichts geht an den Server.
2. **Dann alle Einstellungsseiten** (seit Paket 02e). Passt auf der offenen Seite nichts, zeigt das Feld die Treffer auf den
   anderen Einstellungsseiten – höchstens 8 –, jeweils als *Gefunden in: Seite → Abschnitt* mit dem Namen des Felds. Ein
   Klick öffnet die Seite, scrollt zum Feld und rahmt es einige Sekunden orange ein (und setzt den Cursor hinein). Passt ein
   ganzer Abschnitt (seine Überschrift oder Beschreibung), öffnet sich der Abschnitt. *Administration → Löschung und
   Aufbewahrung* wird mit durchsucht (nach den Überschriften ihrer Abschnitte).

Beispiel: Auf *Administration → Organisation* findet das Wort *Adresse* die Adresse der Organisation auf der Seite selbst.
Die Wörter *Links Zertifikat* finden dort nichts; dann zeigt das Feld *Gefunden in: Globale Einstellungen → System –
Öffentliche Adresse*. Jedes Wort muss vorkommen (in der Bezeichnung, im Hinweis hinter dem Fragezeichen, im Text unter dem
Feld oder in Überschrift und Beschreibung des Abschnitts); Groß- und Kleinschreibung spielen keine Rolle.

```text
Suchfeld ──► Treffer auf der offenen Seite? ──ja──► nur sie bleiben sichtbar
                         │ nein
                         ▼
          Verzeichnis der anderen Einstellungsseiten (nur die, die die Person öffnen darf)
                         │
                         ▼
   „Gefunden in: Globale Einstellungen → System – Öffentliche Adresse“ ──Klick──► Seite#in=System&find=…
                                                                                (scrollt hin, hebt das Feld hervor)
```

Nur Seiten, die die Person öffnen darf, erscheinen: Wer die Rolle Finanzen hat, findet die Rechnungs- und
Buchhaltungseinstellungen, nie die globalen Einstellungen oder den E-Mail-Versand. Ein Abschnitt, der auf seiner Seite
ausgeblendet ist (z. B. *Buchhaltung* in den globalen Einstellungen, solange die Buchhaltung aus ist), öffnet die Seite ohne
Sprung.

Das Verzeichnis der anderen Seiten liest Kasmin aus den Formularen der Seiten (Überschriften, Bezeichnungen, Hinweise,
Hilfetexte) – für eine Suche wird keine Seite aufgebaut. Es entsteht einmal je Sprache und Version (und neu, wenn *Kinder und
Erziehungsberechtigte verwenden* oder *Buchhaltung verwenden* sich ändern, die Abschnitte umbenennen) und bleibt im Cache;
ein Update auf eine neue Version baut es neu. Der Browser bekommt das Verzeichnis der Seiten, die die Person öffnen darf, mit
der Seite und sucht darin, ohne den Server zu fragen.

## Hilfe

*Hilfe zu dieser Seite* unter dem Titel jeder Seite der Verwaltung öffnet die passende Seite dieser Dokumentation, in der
Version, die installiert ist, und in der Sprache der Oberfläche. Die Seiten des Bereichs Buchhaltung haben stattdessen oben
rechts den Knopf **Anleitung**, der den passenden Abschnitt öffnet ([Buchhaltung](accounting.md)).

Jede Seite der Navigation erklärt sich außerdem selbst: Zwischen ihrem Titel und *Hilfe zu dieser Seite* steht in ein bis drei
Sätzen, wozu die Seite da ist, mit zwei Beispielen aus verschiedenen Bereichen – auf *Veranstaltungen → Veranstaltungsreihen*
etwa: „Eine Reihe fasst Veranstaltungen zusammen, die sich wiederholen – z. B. das Ferienlager jedes Jahr oder die wöchentliche
Chorprobe.“ Das Dashboard ebenso; Seiten zum Anlegen, Bearbeiten oder Ansehen eines einzelnen Eintrags nicht, ihr Titel sagt,
was sie sind. Die Texte werden übersetzt wie jeder andere Text der Oberfläche (`lang/<Sprache>/admin.php`, Schlüssel
`explanations`).
