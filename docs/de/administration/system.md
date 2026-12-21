# Systemstatus, Benachrichtigungen und Updates

## Sprache

Eine Installation arbeitet in **einer Sprache** – Deutsch oder Englisch – für alle: Verwaltung, Portal, öffentliche
Seiten, Mails und Dokumente. Sie wird bei der Installation gewählt; Administratorinnen und Administratoren ändern sie unter *Administration → Globale Einstellungen →
System → Sprache*. Es gibt keine Umschaltung pro Person oder pro Besuch.

Die Sprache bestimmt die Texte der Software. Alles, was **eingegeben** wurde – Formulare und ihre Felder, Mailvorlagen,
Namen von Rollen und Mitgliedsarten, Automatisierungen, Texte von Veranstaltungen –, gibt es einmal, und es wird nicht übersetzt:
Es bleibt genau so, wie es ist, wenn die Sprache geändert wird.

## Öffentliche Adresse

*Administration → Globale Einstellungen → System → Öffentliche Adresse* ist die Adresse der Installation, z. B.
`https://verein.example.org`. **Jeder Link in einer E-Mail** führt dorthin – Anmeldelinks und -codes, das Portal, Freigaben,
Abmelden, die Einstellungen für E-Mails –, ebenso die Links des Cronjobs und von Befehlen. Sie ist
**Pflicht**:

- Sie muss mit `https://` beginnen; `http://` nur für `localhost`, `127.x.x.x`, `[::1]` und `*.localhost` (Entwicklung auf dem
  eigenen Computer). Ein Port ist erlaubt (`https://verein.example.org:8443`), ein Ordner auch (`https://example.org/verein`,
  für Docker hinter einem Proxy); ein Schrägstrich am Ende wird entfernt.
- Nicht erlaubt: Benutzer oder Passwort, `?…`, `#…`, Leerzeichen und die Adresse einer Seite oder des Ordners `public/` statt
  der Installation (`…/admin`, `…/install`, `…/login`, `…/portal`, `…/public`, `…/index.php`) – das Feld sagt, warum.

**Was gilt – öffentliche Adresse oder `APP_URL`?** Die öffentliche Adresse (sie steht in der Datenbank, und die Datenbank gilt
vor der Umgebung, DK02). `APP_URL` in `.env` zählt nur, solange keine öffentliche Adresse eingetragen ist: als Vorschlag und für
die Links von Befehlen. Eine neue Installation setzt beide auf dieselbe Adresse: Das Einrichtungsskript schreibt die bestätigte
Adresse als `APP_URL`, und `/install` speichert sie als öffentliche Adresse. Weichen sie später voneinander ab, nennt der
Systemstatus `APP_URL` als nicht verwendet (grün); korrigieren Sie sie bei Gelegenheit in `.env`. In Docker füllt
`KASMIN_PUBLIC_URL` die öffentliche Adresse einmal bei der Einrichtung ([Docker](../installation/docker.md)).

**Installationen ohne öffentliche Adresse** bekommen einen Vorschlag und werden erinnert, bis er bestätigt ist:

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
Beispiel: Die Administration öffnet die Installation unter `https://verein.example.org`, in `.env` steht noch
`APP_URL=http://localhost`: Der Vorschlag ist `https://verein.example.org`; Speichern der globalen Einstellungen bestätigt ihn.

Eine Adresse, die die Regeln ablehnen (z. B. `http://verein.example.org`, von Hand in `.env` gesetzt), wird verwendet, wie sie ist, aber der
Systemstatus ist rot, bis sie korrigiert ist. Seiten der Verwaltung verwenden immer die Adresse, mit der sie geöffnet wurden;
der Web-Cronjob (`/system/cron`) bildet seine Links mit der öffentlichen Adresse, nicht mit der Adresse, die der Cron-Dienst
aufgerufen hat.

## Zeitzone

*Administration → Globale Einstellungen → Zeitzone*: die Zeitzone, in der Kasmin Uhrzeiten **anzeigt** und **entgegennimmt** und
nach der sich tägliche Läufe richten (das automatische Update um 05:00, die Sammelmail um 07:00, tägliche Automationen, „heute“
für Fälligkeiten, Alter und Buchungsdaten). Ohne Auswahl ist es UTC.

Jeder Zeitpunkt wird **in UTC gespeichert** (Spalten vom Typ `DATETIME`, ohne die Grenze 19. Jänner 2038 von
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
  siehe [die API](../../api/rest.md#amounts-dates-and-times).
- **Datenbank:** Kasmin arbeitet auf jeder Verbindung in UTC (MariaDB/MySQL: `time_zone = '+00:00'`); die Zeitzone des Servers
  oder des Hosters spielt keine Rolle.

## Systemstatus

*Administration → System → Systemstatus* (nur Administratorinnen und Administratoren) zeigt:

- die PHP-Version und das Datum, bis zu dem sie Sicherheitsupdates bekommt
- **Fehlerdetails** (`APP_DEBUG`): eine **Warnung**, wenn sie im Echtbetrieb oder auf einer anderen Adresse als diesem
  Computer eingeschaltet sind – siehe [Fehlerdetails und Protokoll](../installation/troubleshooting.md#fehlerdetails-und-protokoll)
- **Protokoll**: im Echtbetrieb eine **Warnung**, wenn es eine einzige, ohne Grenze wachsende Datei ist oder mehr als
  Warnungen schreibt – siehe [Fehlerdetails und Protokoll](../installation/troubleshooting.md#fehlerdetails-und-protokoll)
- **Dateien außerhalb von public/**: ein **Fehler**, wenn der Webserver `.env`, `composer.json`, `vendor/` oder `storage/`
  über die Adresse der Installation ausliefert – siehe [Hosting → Der Ordner der Domain](../installation/overview.md#der-ordner-der-domain-public)
- **OPcache**: an oder aus, ob der Server geänderte Dateien selbst erkennt und ob Kasmin ihn nach einem Update leeren kann –
  siehe [Aktualisieren → OPcache](../installation/upgrading.md#opcache-nach-einem-update)
- PHP-Erweiterungen, Funktionen und Schreibrechte: *Jeden Punkt anzeigen* führt jeden einzeln an, mit seinem Zweck und
  ob er vorhanden ist (die ganze Liste: [Hosting](../installation/overview.md#was-der-server-bieten-muss))
- den Speicher, den PHP verwenden darf: eine **Warnung unter 128 MB**; ab 128 MB in Ordnung, mit **256 MB empfohlen**, bis sie
  erreicht sind, und ob der Server Kasmin für große PDFs 256 MB belegen lässt – nur als Reserve, jede Funktion arbeitet mit
  128 MB (siehe [Hosting](../installation/technical/requirements.md#warum-128-mb-und-30-sekunden-reichen)).
- ob der Cronjob läuft (letzter Lauf des Schedulers; ein **Fehler nach 15 Minuten** ohne Lauf, siehe
  [Hosting → Der Cronjob](../installation/overview.md#der-cronjob-erforderlich))
- **das Zeitbudget des Cronjobs**, als Zeile der Prüfungen und als Abschnitt **Cronjob: Zeitbudget je Aufruf**:
  woher das Budget kommt („Hoster bricht nach 33 s ab → Budget 29 s“, „kein Abbruch bis zur Obergrenze gemessen – Cron läuft
  alle 5 Min., deshalb endet ein Lauf nach 240 s“ oder der Startwert von 25 s), wann gemessen wurde, der Abstand der Aufrufe und
  die Obergrenze, `max_execution_time`, wie der Cron-Aufruf es sieht, ob die Aufgaben als eigene PHP-Befehle oder im Aufruf
  selbst laufen (ohne `proc_open()`), die letzten zehn Messungen und der Knopf **Jetzt messen**: Der nächste Aufruf des Cronjobs
  misst, auch wenn Mails oder Importe warten. Der Knopf steht im Audit-Log, wie jede Änderung des Budgets. Wie die Messung
  geht: [Hosting → Wie Kasmin das Budget misst](../installation/cron.md#wie-kasmin-das-budget-misst)
- alte Mails, die in der Warteschlange warten
- **Datenschutzerklärung**: eine **Warnung**, solange *Administration → Organisation → Adresse der
  Datenschutzerklärung* leer ist – öffentliche Formulare können sie dann nicht verlinken (siehe
  [Datenschutz](privacy.md#datenschutzerklärung-in-öffentlichen-formularen))
- **Mail-Testmodus**: eine Warnung mit der Adresse, solange jede Mail an eine Testadresse geht – ein- und ausgeschaltet unter
  [E-Mail-Versand → Testmodus](../communication/mail.md#den-testmodus-nutzen) (vorher in den globalen Einstellungen)
- Datenbank: Produkt und Version des Servers (zum Beispiel „MariaDB 11.4“) und die Schemaversion; ein **Fehler** (rot, seit
  0.47.2; vorher eine Warnung) bei einem Server älter als MariaDB 10.11 oder MySQL 8.4, mit einer Systembenachrichtigung an
  die Administrator:innen – Kasmin läuft dort weiter, bekommt aber keine Updates mehr, siehe
  [Hosting → Datenbank-Versionen](../installation/technical/requirements.md#datenbank-versionen)
- **Speicher-Engine der Tabellen** (nur MariaDB/MySQL): ein **Fehler**, wenn eine Tabelle nicht InnoDB verwendet –
  siehe [InnoDB](../installation/technical/database.md#innodb-die-speicher-engine-der-tabellen) unten
- **der Schlüssel der Installation**: eine Warnung, solange er noch nie gesichert wurde, mit dem Link *Sichern auf der Seite
Datensicherungen* – siehe [Schlüssel sichern](../installation/backup.md#schlüssel-sichern)
- installierte und neueste Version von Kasmin
- **Reverse-Proxy**: ob Kasmin einem Proxy vertraut und welchen Kopfzeilen – „Kein Proxy eingestellt“, „Eigener Proxy (…)
  unter 127.0.0.1; vertraute Kopfzeilen: …“, „Cloudflare: 22 Adressbereiche vom 03.12.2026 …“ –, `KASMIN_TRUSTED_PROXIES` und
  Einträge darin, die keine Adressen sind (Warnung), eine **Warnung**, wenn Cloudflare ohne Liste seiner Adressen oder mit
  einer älter als 3 Tage gewählt ist, und jede offene Warnung der Proxy-Einstellung (Anfragen über Cloudflare ohne die
  Einstellung, Cloudflare gewählt, aber nicht verwendet) – siehe [Hosting → Reverse-Proxys und Cloudflare](../installation/technical/requirements.md#reverse-proxy)
- **DNS-Einträge für Mail** jeder Absenderdomain: SPF und DMARC immer, DKIM nur bei direkter Zustellung – jeweils mit
  einem konkreten Vorschlag für den DNS-Eintrag. DMARC sollte `p=reject` verwenden; alles Schwächere wird als Warnung
  angezeigt. Die Überschrift nennt das Konto und den Versandweg (*Mailserver* oder *Direkt an den Mailserver der
  Empfänger*). Die **DKIM-Zeile** erscheint nur bei direkter Zustellung: Kasmin liest den TXT-Eintrag unter
  `<Selektor>._domainkey.<DKIM-Domain>` und vergleicht ihn mit dem öffentlichen Schlüssel des Mailkontos – grün, wenn sie
  übereinstimmen, rot, wenn der Eintrag fehlt oder abweicht (z. B. nach einem neuen Schlüssel), und eine Warnung, solange
  kein Schlüssel erzeugt ist (die Mails gehen dann unsigniert hinaus). Bei einem *Mailserver* gibt es keine DKIM-Zeile: Ob
  und womit er signiert, kennt Kasmin nicht und braucht es nicht – siehe
  [Mail → Zwei Versandwege](../installation/mail-server.md#zwei-versandwege).

Am Ende der Seite zeigt *PHP-Konfiguration (phpinfo)*, was der Server bietet – Versionen, Erweiterungen, Grenzen. Hoster fragen danach.
Die Schlüssel und Passwörter der Installation werden weggelassen; jede Ansicht wird protokolliert.

## Systembenachrichtigungen

Systembenachrichtigungen gehen **nur an Personen mit der Rolle Administration, die sich anmelden dürfen** (nicht gesperrt, siehe
[Anmelden](login.md#wer-sich-anmelden-darf)). Sie erscheinen als Karten auf dem Dashboard und auf jeder anderen Seite als **eine
Zeile** oben (*2 Hinweise zum System offen – Anzeigen – Systemstatus →*), damit der Inhalt der Seite auf dem ersten
Bildschirm bleibt, und werden **einmal** per E-Mail gesendet:

- der Cronjob läuft nicht
- die installierte PHP-Version ist die niedrigste, die noch unterstützt wird (mit dem Datum ihres Supportendes) – aktualisieren Sie PHP, bevor
  neuere Versionen von Kasmin ein neueres PHP verlangen (siehe [Versionierung](../../development/versioning.md))
- eine neuere Version von Kasmin ist verfügbar
- der Schlüssel der Installation wurde noch nie gesichert (bis er es ist; die Benachrichtigung verlinkt auf die Seite
  *Datensicherungen*, siehe [Schlüssel sichern](../installation/backup.md#schlüssel-sichern))
- Tabellen der Datenbank verwenden nicht InnoDB (siehe [InnoDB](../installation/technical/database.md#innodb-die-speicher-engine-der-tabellen))
- die Proxy-Einstellung passt nicht zu den Anfragen: *Anfragen kommen über Cloudflare*, *Anfragen kommen direkt
  statt über Cloudflare* (davor: *Keine Anfrage über Cloudflare*), *Keine Adressliste von Cloudflare* / *Adressliste von Cloudflare veraltet*. Sie bleiben außerdem als **gelber
  Hinweis auf jeder Seite** der Verwaltung für Administrator:innen, bis sie behoben sind, und erledigen sich von selbst – siehe
  [Hosting → Passt die Einstellung?](../installation/technical/requirements.md#passt-die-einstellung-die-prüfungen)

<a id="buttons-of-the-notifications"></a>

### Knöpfe: wohin eine Meldung führt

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

<a id="dismissed-notifications"></a>

### Später erinnern und wieder einblenden

**Später erinnern** auf einer Karte gilt nur für **Sie** und für **sieben Tage**: Die Meldung bleibt für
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
[Installationsseite](../installation/technical/installer.md#haftungsausschluss). Ändert er sich einmal inhaltlich, wird erneut danach gefragt.

## Eine Einstellung finden

Jede Einstellungsseite hat oben ein Suchfeld: *Administration → Globale Einstellungen*, *Administration → Organisation*,
*Administration → E-Mail-Versand*, *Kommunikation → Newsletter*, *Finanzen → Einstellungen → Rechnungen* und
*Finanzen → Einstellungen → Buchhaltung*. Tippen Sie ein Wort (z. B. *IBAN* oder *Aufbewahrung*):

1. **Zuerst die offene Seite.** Nur die passenden Einstellungen und Abschnitte bleiben sichtbar; nichts geht an den Server.
2. **Dann alle Einstellungsseiten**. Passt auf der offenen Seite nichts, zeigt das Feld die Treffer auf den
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
Version, die installiert ist, und in der Sprache der Oberfläche. Die Seiten des Bereichs Finanzen haben stattdessen oben
rechts den Knopf **Anleitung**, der den passenden Abschnitt öffnet ([Buchhaltung](../accounting/do-i-need-it.md)).

Jede Seite der Navigation erklärt sich außerdem selbst: Zwischen ihrem Titel und *Hilfe zu dieser Seite* steht in ein bis drei
Sätzen, wozu die Seite da ist, mit zwei Beispielen aus verschiedenen Bereichen – auf *Veranstaltungen → Veranstaltungsreihen*
etwa: „Eine Reihe fasst Veranstaltungen zusammen, die sich wiederholen – z. B. das Ferienlager jedes Jahr oder die wöchentliche
Chorprobe.“ Das Dashboard ebenso; Seiten zum Anlegen, Bearbeiten oder Ansehen eines einzelnen Eintrags nicht, ihr Titel sagt,
was sie sind. Die Texte werden übersetzt wie jeder andere Text der Oberfläche (`lang/<Sprache>/admin.php`, Schlüssel
`explanations`).

## Einstellungen und Schalter

> English version: [docs/administration/system.md](../../administration/system.md).

Jede Einstellungsseite der Verwaltung folgt einer Regel. Diese Seite erklärt sie, warum sie so ist, und ihre
Grenzen. Die Kurzfassung für Anwender:innen steht bei den Einstellungen selbst ([Buchhaltung](../accounting/chart-of-accounts.md#accounting-settings)).

### Die Regel

| Element | Verhalten |
|---|---|
| **Schalter** | wirkt sofort: umgelegt ist er gespeichert; rechts oben etwa 5 Sekunden *Gespeichert* mit *Rückgängig* |
| Schalter **mit Folgen** | ein Dialog nennt zuerst die Folgen; der Schalter bleibt stehen, bis der Dialog bestätigt ist; *Abbrechen* lässt ihn, wie er war |
| **Abhängiger** Schalter | gesperrt, solange der Schalter, von dem er abhängt, aus ist, mit dem Hinweis, was zuerst einzuschalten ist (z. B. *Auf anderen öffentlichen Formularen nach dem Newsletter fragen* braucht *Newsletter verwenden*) |
| **Gesperrter** Schalter | blass und grau; wo ein Schalter nicht wirken kann, zeigt er *aus* und sagt, was stattdessen zu tun ist (automatische Updates in Docker: *In Docker nicht verfügbar – aktualisieren Sie das Container-Image*) |
| Schalter **mit Wert** | Einschalten öffnet einen Dialog mit dem Wert, vorbelegt mit einem Vorschlag; Schalter und Wert werden zusammen gespeichert; eingeschaltet stehen Wert und *ändern* daneben; Ausschalten fragt kurz nach |
| **Formular** (Text, Auswahl, Kontrollkästchen) | *Speichern* je Abschnitt (Enter in einem Feld speichert alle Abschnitte); rechts oben *Gespeichert*, ohne *Rückgängig*; Verlassen mit ungespeicherten Änderungen fragt *Änderungen verwerfen?* |
| **Schwebendes Speichern** | sobald ein Formular oder eine Einstellungsseite Ungespeichertes enthält, erscheint rechts unten *Ungespeicherte Änderungen* mit *Speichern* und wandert beim Scrollen mit; es sendet das Formular wie sein eigenes *Speichern* (Einstellungsseiten: alle Abschnitte) und verschwindet, sobald alles gespeichert ist |
| Spalte **Aktiv** in einer Liste | ein Schalter: ein Klick, sofort gespeichert, *Gespeichert* mit *Rückgängig*; nur mit dem Recht, den Eintrag zu bearbeiten |
| Fehler | bleibt rechts oben stehen, bis er geschlossen wird; der Grund ist derselbe wie bei der REST-API |

Hinweise stehen in einem Bereich mit `role="status"`: Screenreader sagen *Gespeichert* und Fehler an. Alle Dialoge lassen
sich mit der Tastatur öffnen und schließen; der Fokus geht in den Dialog und zurück zum Schalter.

Das schwebende *Speichern* steht auf jeder Seite, die einen Eintrag anlegt oder bearbeitet, und auf jeder
Einstellungsseite – nicht in Listen, deren Dialoge eigene Knöpfe haben, und nicht für Schalter, die sofort gespeichert werden:
die Felder der Schalter lässt seine Prüfung aus (`instantSwitchKeys` der Seite), es erscheint also nie für einen Schalter, auch
nicht, während ein Dialog zuerst fragt. Es prüft wie die Warnung vor dem Verlassen der Seite (die Daten des Formulars gegen den Hash des Gespeicherten) und schaut etwa
zweimal je Sekunde nach. Es ist ein normaler Knopf in der Tab-Reihenfolge nach dem Formular, mit sichtbarem Fokus; ein
Screenreader hört einmal *Ungespeicherte Änderungen*, wenn es erscheint (eigener Bereich mit `role="status"`). Während des
Speicherns ist es gesperrt, wie der Knopf des Formulars. Verschwindet es nach dem Speichern, während
es den Fokus hatte, geht der Fokus auf die Überschrift der Seite.

```text
 Schalter umlegen ──► Folgen? ──ja──► Dialog ──Abbrechen──► springt zurück
        │                │              └──Ein-/Ausschalten──┐
        │               nein                                 ▼
        └─ mit Wert? ──ja──► Dialog mit Vorschlag ──► Dienst (Prüfungen, Protokoll)
                                                       │            │
                                                   abgelehnt    gespeichert
                                                       │            │
                                          Fehler bleibt,     „Gespeichert“ + „Rückgängig“ (5 s)
                                          Schalter zurück    Menü neu, wenn Teile erscheinen/verschwinden
```

### Welche Einstellungen Schalter sind

| Seite | Schalter, die sofort wirken | Schalter mit Wert |
|---|---|---|
| Finanzen → Einstellungen → Buchhaltung | Buchhaltung verwenden (fragt), Kostenstellen verwenden (Einrichtung beim Einschalten, fragt beim Ausschalten), Fonds verwenden, Budgets verwenden, Auslagen verwenden, Anlagen und Abgrenzungen (fragt beim Einschalten), Vier-Augen-Prinzip (fragt beim Ausschalten) | Belegdateien löschen nach (Jahre, Vorschlag 7), IBAN-Kopien löschen nach (Tage, Vorschlag 60) |
| Administration → Globale Einstellungen | Kinder und Erziehungsberechtigte verwenden (fragt), Briefe per Post (aus: fragt), automatische Updates | Betrieb hinter einem Proxy (Art und Adressen) |
| Finanzen → Einstellungen → Rechnungen | bezahlte Rechnung anhängen | – |
| Kommunikation → Newsletter | auf öffentlichen Formularen fragen | Newsletter (Anmeldeformular) |
| Kommunikation → Mail | – | Mail-Testmodus (Adresse) |

Listen mit der Spalte *Aktiv* als Schalter: Formulare, öffentliche Formulare (fragt vor dem Ausschalten eines Formulars
mit offenen Einsendungen: noch nicht bestätigte Links oder wartend auf Freigabe), Automationen, Webhooks,
Organisationen, eigene Felder von Personen (auch *Pflichtfeld*; nie bei automatischen Nummern). Bewusst keine Schalter:
API-Tokens (Gesundheitsdaten), Rollen (Administration), Einwilligungen, Mitgliedsarten (Beitrag), Mailvorlagen
(Standard), Kostenstellen (berechnet), Teilnahmen (Platz reserviert), Mails (bearbeitet) – dort hat ein Klick Folgen, die
das Formular braucht.

In Formularen (Anlegen und Bearbeiten) gibt es keine Schalter mehr, nur Kontrollkästchen – sie werden mit dem Formular
gespeichert.

### Rückgängig

*Rückgängig* schickt nur ein zufälliges Kennzeichen; was rückgängig gemacht wird, liegt fünf Minuten lang auf dem Server
in der Sitzung, einmal, für die Seite, die die Änderung gemacht hat. Es geht durch dieselben Prüfungen wie ein Schalter von
Hand: Rückgängig erlaubt nie mehr (Beispiel: die Buchhaltung wieder ausschalten, nachdem gebucht wurde, wird mit dem Grund
abgelehnt). Eine Aufbewahrungsfrist, durch die der Nachtlauf mehr löschen würde, braucht wieder den eingetippten Satz –
das Rückgängigmachen einer solchen Änderung wird abgelehnt; dafür den Dialog verwenden. Die Meldung sagt genau das:
*Rückgängig ist hier nicht möglich: Mit dem früheren Zeitraum würde der Nachtlauf 2 Belegdateien und keine IBAN-Kopien
löschen. Das braucht Ihre Bestätigung – schalten Sie den Schalter von Hand um und tippen Sie im Dialog den angezeigten Satz
ein.*

### Rechte

Jeder Schalter wird bei jedem Klick auf dem Server neu geprüft (die Seite, der Eintrag, die Regel des Dienstes).
*Kostenstellen verwenden*, *Fonds verwenden*, *Budgets verwenden*, *Auslagen verwenden* und *Anlagen und Abgrenzungen* gehören zu den Buchhaltungs-Einstellungen: Wer sie
bearbeiten darf (*Finanzen – bearbeiten*), schaltet sie – in der Verwaltung, über REST (`finance:write` oder
`settings:write`) und über MCP. Vorher lagen sie in den globalen
Einstellungen (Administration).

Die Spalte *Aktiv* der Webhooks schalten nur Administrator:innen, wie die Seite.

### Ausgeschaltete Teile sind weg

| Ausschalten | Verwaltung (Menü und Adresse) | REST / MCP |
|---|---|---|
| Buchhaltung verwenden | Seiten der Buchhaltung 403 | 409 |
| Kostenstellen verwenden | *Kostenstellen* 403 | `/accounting/cost-centers…` 409 |
| Fonds verwenden | *Fonds* 403 | `/accounting/funds…` 409 |
| Budgets verwenden | Budgetbericht und Dialoge weg | Budget-Endpunkte 409 |
| Auslagen verwenden | *Auslagen* 403, nicht im Portal | `/expense-claims…` 409 |
| Anlagen und Abgrenzungen | *Anlagen*, *Anzahlungen* 403, kein Bericht der Anlagen | `/accounting/assets…`, `/accounting/deferrals…` 409 |
| Briefe per Post verwenden | *Zu drucken*, Etiketten, *per Post* nicht da | Druckstapel und Etiketten 409, `postal_mail` und `by_post` 422 |
| Kinder und Erziehungsberechtigte verwenden | Erziehungsberechtigte und Kinder nicht angeboten | Verknüpfen einer erziehungsberechtigten Person 422 |
| Newsletter | keine Aussendung als Newsletter | 422 |

Ein Schalter, durch den Seiten erscheinen oder verschwinden, lädt die Seite neu, damit das Menü sofort stimmt.

**Alle auf einen Blick:** *Administration → Globale Einstellungen* hat die Schalter für alle und darunter, unter *Weitere Funktionen*, jede
Funktion, die auf einer anderen Seite geschaltet wird, mit ihrem Stand und einem Link zum Schalter.

### Grenzen

- Die Warnung bei ungespeicherten Änderungen ist die Frage des Browsers; ihren Wortlaut kann Kasmin nicht bestimmen.
- *Rückgängig* gibt es nur, solange der Hinweis zu sehen ist (etwa 5 Sekunden; mit der Maus darüber bleibt er stehen).
