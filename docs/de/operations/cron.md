# Der Cronjob – technische Details

Kasmin braucht **einen Cronjob, der alle 5 Minuten läuft** (jede Minute geht auch und ist schneller). Er ist **Pflicht** –
[unten](#ohne-cronjob-funktioniert-kasmin-nicht) steht, was ohne ihn ausfällt.

## Die fertigen Befehle dieser Installation

Kasmin zeigt die Befehle **dieser** Installation mit Kopier-Knopf – auf der letzten Seite des Installers, auf der Seite
*Administration → Systemstatus* (Prüfung *Cronjob*, *Cronjob einrichten*) und genannt in der Meldung *Cronjob nicht
eingerichtet*:

- **Kommandozeile:** `*/5 * * * * cd /pfad/zu/kasmin && /usr/bin/php8.4 artisan schedule:run >/dev/null 2>&1` – mit dem echten
  Ordner der Installation und dem PHP-Programm des Servers. Eine Webanfrage läuft in PHP-FPM, CGI oder LiteSpeed, deren Programm
  `artisan` nicht ausführen kann; Kasmin nennt dann das `php` derselben Version daneben (`php8.4` vor `php`, `PHP_BINDIR` – auf
  einem Server mit mehreren PHP-Versionen ist einfaches `php` oft eine ältere), sonst einfach `php`
  (`App\Support\System\CronCommands`).
- **Web-Cron:** `https://ferienlager.example.org/system/cron?token=…` – die Adresse mit dem Token des Web-Crons `KASMIN_CRON_TOKEN`.
  Der Installer schreibt auf Webhosting ein zufälliges Token mit 48 Zeichen in `.env`, wenn keines gesetzt ist. Es öffnet
  **nur** den Web-Cron: Die Adresse geht an einen Cron-Dienst, der damit keine Updates starten darf (`KASMIN_HOOK_TOKEN`, das der
  Web-Cron ebenfalls annimmt, öffnet die Hooks für Updates; der Installer schreibt es nie – Prüfung von N2). Die Adresse ist
  geheim: Die Meldungs-Mail nennt nur die Kommandozeile, die Adresse steht auf der Seite Systemstatus.

In einem Container läuft der Zeitplaner von selbst; dort ist nichts einzurichten.

## Ohne Cronjob funktioniert Kasmin nicht

Zwischen zwei Klicks tut Kasmin nichts von selbst: Alles, was später, regelmäßig oder im Hintergrund geschehen muss, erledigt
der Cronjob. Ohne ihn:

- **verlässt keine Mail Kasmin** – nicht die Anmeldecodes des Portals (wer nicht schon angemeldet ist, kann sich nicht
  anmelden), nicht die Bestätigungen von Anmeldungen, Rechnungen, Mahnungen, Newsletter oder die Mails von
  Automatisierungen; sie warten alle in der Warteschlange;
- **bleibt lange Arbeit auf halbem Weg stehen:** ein Import von Personen, dessen Seite geschlossen wurde, Briefe-PDFs mit mehr
  als 40 Briefen, Mappen der Veranstaltung mit mehr als 30 Kindern, Nummern eines automatischen Feldes für viele Personen;
- **geschieht nichts rechtzeitig:** Anmeldungen öffnen und schließen nicht von selbst (Status der Veranstaltungen), Gruppen mit
  Regeln bleiben, wie sie sind, Automatisierungen und Erinnerungen laufen nicht, Antworten und Rückläufer werden nicht abgeholt,
  Webhooks nicht zugestellt;
- **gibt es keine tägliche Datensicherung**, kein Löschen von Daten, deren Frist um ist (Aufbewahrung), kein Buchen von Belegen;
- **gibt es kein automatisches Update** und keinen Hinweis auf eine neue Version (GitHub wird nicht gefragt).

Der Systemstatus zeigt einen Fehler, und Administratorinnen und Administratoren bekommen nach 15 Minuten ohne Aufruf die
Benachrichtigung **„Cronjob nicht eingerichtet“** (siehe *Lebenszeichen* unten).

## Was er tut: jede Aufgabe

Jeder Aufruf führt Kasmins eigene Ablaufsteuerung einmal aus. Sie sieht auf die Uhr und startet, was fällig ist:

| Aufgabe | Wofür | Wann |
|---|---|---|
| `kasmin-release-check` | fragt GitHub nach neuen Versionen (eine Abfrage; nie, solange das Limit von GitHub erreicht ist, [warum](../admin/upgrading.md#nach-neuen-versionen-fragen-seit-0471)) | täglich, wenige Minuten vor der Uhrzeit des automatischen Updates (05:00: zwischen 4:40 und 4:54, je Installation fest); ein Fehlschlag eine Stunde später noch einmal |
| `kasmin-auto-update` | das automatische Update (wenn eingeschaltet), und das Fertigstellen eines, das die Dateien ersetzt hat | bei jedem Aufruf, wenn eines fällig ist (ab seiner Uhrzeit – gleich nach der Prüfung bei GitHub) |
| `kasmin:mail:send` | sendet die Mail-Warteschlange: Anmeldecodes, Bestätigungen, Rechnungen mit ihren PDFs, Newsletter (bis zu 100 Mails je Aufruf, im Budget) | bei jedem Aufruf |
| `kasmin:mail:fetch` | holt Antworten und Rückläufer aus dem Postfach (falsche Adressen werden markiert) | alle 5 Minuten |
| `kasmin:notifications:digest` | die tägliche Zusammenfassung der Benachrichtigungen per Mail | täglich zu ihrer Uhrzeit (7:00) |
| `kasmin:system:check` | Systemprüfung: PHP-Version, die gespeicherte Versionsliste, Cronjob, Fehlerdetails, Datenbank-Version (Systembenachrichtigungen) | stündlich |
| `kasmin:backup` | die tägliche Sicherung der Datenbank (und die Kopie außerhalb des Servers, wenn eingerichtet) | täglich ab 2:30 |
| `kasmin:groups:update` | Gruppen mit Regeln: wer jetzt dazugehört (Änderungen zählen seit 0.50 sofort; dieser Lauf ist für Daten und das Sicherheitsnetz) | stündlich; beim nächsten Aufruf, wenn eine Anfrage Personen übergeben hat ([Gruppen](../admin/groups.md#wann-regelgruppen-neu-berechnet-werden)) |
| `kasmin:events:status` | Status der Veranstaltungen: Anmeldung öffnet, schließt, die Veranstaltung endet | bei jedem Aufruf |
| `kasmin:book-documents` | bucht fällige Belege (Buchhaltung) | täglich ab 3:15 |
| `kasmin:automations:run` | Automatisierungen, deren Zeit gekommen ist (Erinnerungen vor einer Veranstaltung …) | stündlich |
| `kasmin:webhooks:deliver` | stellt wartende Webhooks zu | bei jedem Aufruf |
| `kasmin:continue` | lange Arbeit in Blöcken: Importe von Personen, Nummern automatischer Felder, Briefe-PDFs und Mappen der Veranstaltung (0.49); löscht ihre Dateien nach 24 Stunden | bei jedem Aufruf, im Budget (mindestens ein Block) |
| `kasmin:privacy:retention` | löscht oder anonymisiert Daten, deren Aufbewahrungsfrist um ist | täglich ab 3:30 |
| `kasmin:accounting:retention` | Aufbewahrung der Buchhaltungsdaten und Belege | täglich ab 3:40 |
| `kasmin:person-fields:remind` | Erinnerungen an Daten von Stammdatenfeldern (z. B. ein Nachweis, der abläuft) | täglich ab 6:45 |
| `kasmin:proxy:check` | die Adressliste von Cloudflare (einmal am Tag; nach einem Fehlschlag eine Stunde später wieder) und die kompilierten Proxy-Einstellungen; in der Nacht, ob die [Proxy-Einstellung](hosting.md#reverse-proxy) zu den Anfragen des letzten Tages passt | stündlich; die Prüfung ab 04:20 |

Jeder Aufruf merkt sich außerdem seine Uhrzeit (das **Lebenszeichen**). Eine tägliche oder stündliche Aufgabe läuft einmal beim
ersten Aufruf nach ihrer Uhrzeit; ein Aufruf, der ein paar Minuten zu spät kommt, schadet also nicht, und eine Aufgabe, die auf
den nächsten Aufruf wartet (siehe unten), verliert nichts. Jede Aufgabe läuft höchstens einmal gleichzeitig (ein Aufruf, der
kommt, während der vorige noch daran arbeitet, lässt sie aus). Bricht der Hoster einen Aufruf mitten drin ab, wird die Sperre
der laufenden Aufgabe nicht entfernt; sie endet von selbst – nach **10 Minuten** für die Mail-Warteschlange und die lange Arbeit
in Blöcken, nach einer Stunde für die anderen Aufgaben jedes Aufrufs oder jeder Stunde, nach einem Tag für die Sicherung, das
Buchen der Belege und die Aufbewahrung der Buchhaltungsdaten.

**Lebenszeichen:** Der Systemstatus zeigt *Cronjob: zuletzt vor 3 Minuten*; nach **15 Minuten** ohne Aufruf bekommen
Administratorinnen und Administratoren die Benachrichtigung **„Cronjob nicht eingerichtet“**, und der Systemstatus zeigt einen
Fehler, bis zum nächsten Aufruf.

## Ein Aufruf: ein Zeitbudget für alle Aufgaben (seit 0.48)

Alle Aufgaben eines Aufrufs teilen sich **ein Zeitbudget**. Vor 0.48 hatte jede Aufgabe eigene 20 Sekunden, ein Aufruf dauerte
also ihre Summe – 40 bis 50 Sekunden –, länger als viele Hoster erlauben. Jetzt:

```text
Aufruf des Cronjobs (alle 5 Minuten)
 │
 ├─ Lebenszeichen, Abstand der Aufrufe, Ergebnis der letzten Messung
 ├─ Budget dieses Aufrufs: beim Hoster gemessen (25 s bis zur ersten Messung)
 │
 ├─ 1. kasmin-release-check, kasmin-auto-update        immer zuerst
 ├─ 2. die anderen Aufgaben, abwechselnd               eine Aufgabe startet nur, solange 5 s des Budgets übrig sind;
 │      kasmin:continue (12 s)  ← zuerst gestartet,     eine Aufgabe in Blöcken hört nach dem Block auf, in dem das
 │      kasmin:mail:send (6 s)    sie musste warten     Budget aufgebraucht wurde
 │      kasmin:events:status …
 │      kasmin:webhooks:deliver ✗ nicht gestartet: weniger als 5 s übrig → der nächste Aufruf beginnt damit
 │
 └─ 3. einmal täglich, in einem ruhigen Aufruf: die Messung (unten)
```

- **Abwechselnd:** Der nächste Aufruf beginnt mit der Aufgabe, die der vorige nicht mehr starten konnte, dann folgen die anderen;
  keine Aufgabe wartet für immer. Die Prüfung bei GitHub und das automatische Update kommen immer zuerst (ein Update, das noch
  fertigzustellen ist, darf nicht auf Aufgaben treffen, die die neue Datenbank brauchen); hat das automatische Update gerade die
  Dateien ersetzt, laufen die anderen Aufgaben im nächsten Aufruf, mit dem neuen Code. Solange ein Upgrade der Datenbank wartet
  (Dateien einer neuen Version hochgeladen, Upgrade noch nicht ausgeführt), laufen nur diese beiden; die anderen warten, bis das
  Upgrade fertig ist ([system.md](../admin/system.md#die-umstellung-auf-utc-update-auf-paket-11)).
- **Im Budget:** Die Mail-Warteschlange, die Importe, die Nummern und die PDFs im Hintergrund (Briefe, Mappen der Veranstaltung) arbeiten, solange das Budget reicht, und
  hören nach der Mail bzw. dem Block auf, in dem es aufgebraucht wurde; ein begonnener Block wird fertig (ein Importblock dauert
  1–2 s, ein Block von 40 Briefen etwa 8 s). Dafür sind die 10 % der Messung da.

**Beispiel (Budget 29 s, alle 5 Minuten):** ein Import von 2.000 Personen bei geschlossener Seite und 100 wartende Mails. Ein
Aufruf sendet etwa 6 s lang Mails, importiert Blöcke zu 25 Personen, bis das Budget aufgebraucht ist (etwa 500 Zeilen), und
lässt die Webhooks dem nächsten Aufruf. Mit den alten 20 s je Aufgabe dauerte der Aufruf 40 s, und der Hoster brach ihn bei 30 s
ab.

## Wie Kasmin das Budget misst

Wie lange ein Hoster eine Anfrage laufen lässt, steht nirgends: `max_execution_time` zählt auf Linux nur die Rechenzeit von PHP,
und der Webserver oder PHP-FPM brechen eine Anfrage nach der Uhr ab. Deshalb misst Kasmin es:

1. Einmal täglich, im ersten **ruhigen** Aufruf (keine Mails, Importe, Nummern oder PDFs im Hintergrund warten – sonst am nächsten Tag),
   macht der Aufruf nach seinen Aufgaben weiter und **wartet nur**, ohne den Server zu belasten, und notiert **jede Sekunde** die
   Uhrzeit.
2. Bricht der Hoster ihn ab, liest der nächste Aufruf die zuletzt notierte Zeit: **So lange darf ein Aufruf laufen.** Das Budget
   ist diese Zeit **minus 10 %, auf ganze Sekunden abgerundet** – aber nie weniger als **20 Sekunden** (seit 0.51; vorher 10):
   Eine Messung, die etwas anderes kurz nach ihrem Beginn beendet hat (ein Neustart von PHP-FPM oder des Servers), ließe sonst
   bis zur nächsten Messung ein Budget von wenigen Sekunden. Ein Hoster, der Aufrufe wirklich vor 20 Sekunden abbricht, erfüllt
   die Mindestanforderungen nicht (30 Sekunden je Anfrage): Der Systemstatus zeigt das rot an
   ([unten](#ein-hoster-der-aufrufe-vor-20-sekunden-abbricht)).
3. Das Warten hört an der **Obergrenze von selbst auf: 80 % des Abstands zweier Aufrufe** (Kasmin erkennt ihn an den Aufrufen),
   nie mehr als 5 Minuten – so endet ein Aufruf immer, bevor der nächste beginnt. Lässt der Hoster ihn bis dahin warten, ist die
   Obergrenze das Budget.
4. Bis zur ersten Messung ist das Budget **25 Sekunden**. Lässt sich `max_execution_time` von PHP selbst nicht aufheben
   (`set_time_limit()` abgeschaltet), bleibt das Budget auch 10 % darunter.
5. Neu gemessen wird: jeden Tag; **sofort**, wenn ein Aufruf nicht fertig wurde (der Hoster hat ihn unerwartet abgebrochen –
   seine Markierung war noch da, und er hat 90 Sekunden lang kein Lebenszeichen gegeben, [siehe unten](#nur-echte-abbrüche-zählen);
   nicht, wenn die letzte Messung jünger als eine Stunde ist); und wenn eine Administratorin oder
   ein Administrator auf der Systemseite **Jetzt messen** klickt (mit dem nächsten Aufruf, auch wenn er nicht ruhig ist). Jede
   Messung wartet, bis Kasmin vier Aufrufe gesehen hat und ihren Abstand kennt – sonst wäre die Obergrenze nicht bekannt. Es
   läuft immer nur **eine** Messung: Aufrufe, die sich mit ihr überschneiden (ein zweiter Cron-Dienst, ein Dienst, der nach
   seinem eigenen Zeitlimit noch einmal fragt), starten keine weitere.

Mit der Webadresse wartet die Messung **nach** der Antwort: Der Cron-Dienst bekommt sein `"ok":true` sofort (PHP-FPM sendet
die Antwort und macht weiter; Apache mit `mod_php` bekommt die Länge der Antwort und `Connection: close`, so hat auch dort der
Cron-Dienst die ganze Antwort sofort – geprüft mit `php:8.3-apache`: 0,2 s statt der ganzen Wartezeit).

| Hoster | Cronjob | Gemessen | Budget | Der Systemstatus sagt |
|---|---|---|---|---|
| bricht Anfragen nach 30 s ab | alle 5 Minuten | Abbruch nach 33 s | 29 s | „Hoster bricht nach 33 s ab → Budget 29 s“ |
| bricht Anfragen nach 120 s ab | jede Minute | kein Abbruch bis 48 s (80 % von 60 s) | 48 s | „kein Abbruch bis zur Obergrenze gemessen – Cron läuft alle 1 Min., deshalb endet ein Lauf nach 48 s“ |
| keine Grenze (Kommandozeile, eigener Server) | alle 5 Minuten | kein Abbruch bis 240 s | 240 s | „… alle 5 Min., deshalb endet ein Lauf nach 240 s“ |
| `max_execution_time` 30 s, `set_time_limit()` abgeschaltet | alle 5 Minuten | kein Abbruch bis 240 s | 27 s | „max_execution_time ist 30 s und lässt sich nicht aufheben … → Budget 27 s“ |
| noch nicht gemessen (neue Installation, erste Aufrufe) | – | – | 25 s | „noch nicht gemessen – Startwert 25 s“ |

*Administration → System → Systemstatus* zeigt im Abschnitt **Cronjob: Zeitbudget je Aufruf**, woher das Budget kommt (die
Sätze der Tabelle), den Abstand der Aufrufe und die Obergrenze, `max_execution_time`, wie der Cron-Aufruf es sieht, wie die
Aufgaben laufen (unten), die letzten zehn Messungen und den Knopf **Jetzt messen** (Administrator:innen). Jede Änderung des
Budgets steht im Audit-Log (Kategorie System), mit der Messung, aus der sie kommt.

#### Nur echte Abbrüche zählen

Jeder Aufruf hinterlässt eine Markierung, solange er läuft, und entfernt sie am Ende. Eine Markierung, die lange nach ihrem
Budget noch da ist, heißt: Der Hoster (oder PHP, oder der Speicher) hat den Aufruf mittendrin abgebrochen. Bis 0.50 sah ein
Aufruf, der einfach beschäftigt war – eine Aufgabe, die länger als Budget plus 90 Sekunden brauchte, etwa ein großer Importblock
auf einem langsamen Server –, genauso aus und löste eine neue Messung aus. Seit 0.51 gibt ein arbeitender Aufruf
**Lebenszeichen**: alle 10 Sekunden, solange eine Aufgabe als eigener PHP-Befehl läuft, und immer dann, wenn eine Aufgabe im
Aufruf selbst fragt, wie viel von ihrem Budget übrig ist (zwischen ihren Blöcken). Als abgebrochen gilt ein Aufruf nur, wenn
sein Budget vorbei ist **und** sein letztes Lebenszeichen älter als 90 Sekunden ist.

```
  Aufruf A beginnt 10:00:00, Budget 29 s ── Aufgabe „Import“ läuft als eigener Befehl ────────► endet 10:04:10
           Markierung: lebt 10:00:10, 10:00:20, … 10:04:00                                       Markierung entfernt
  Aufruf B   10:05:00 ── die Markierung von A ist weg: nichts zu tun
  Aufruf B'  10:02:00 (während A noch arbeitet) ── Budget von A vorbei, aber A lebte um 10:01:50 → beschäftigt, kein Abbruch

  Aufruf C beginnt 11:00:00 ── der Hoster beendet ihn um 11:00:31 (kein Lebenszeichen mehr nach 11:00:30)
  Aufruf D   11:05:00 ── Budget von C endete 11:00:29, letztes Lebenszeichen 11:00:30 + 90 s < 11:05:00 → abgebrochen: neu messen
```

#### Ein Hoster, der Aufrufe vor 20 Sekunden abbricht

Die Mindestanforderung sind 30 Sekunden je Anfrage. Finden **zwei Messungen nacheinander**, dass der Hoster einen Aufruf des
Cronjobs **vor 20 Sekunden** abbricht (oder liegt `max_execution_time` von PHP unter 20 Sekunden und lässt sich nicht aufheben), arbeitet Kasmin
trotzdem mit einem Budget von 20 Sekunden – mit einem kleineren könnte kaum eine Aufgabe beginnen –, aber solche Aufrufe werden
oft mitten in der Arbeit abgebrochen, und Mails, Importe und PDFs gehen nur in sehr kleinen Schritten weiter. Der Systemstatus
zeigt dann eine rote Zeile **Cronjob: Hoster bricht Aufrufe zu früh ab**, und alle Administrator:innen bekommen eine
Systembenachrichtigung (Glocke und Mail). Beide enthalten einen Text zum Weiterleiten an den Hoster, zum Beispiel:

> Guten Tag, unsere Webanwendung Kasmin ruft als Cronjob alle 5 Minuten die Adresse https://ferienlager.example.org/system/cron auf
> (HTTP-GET). Der Server bricht diese Aufrufe nach etwa 14 Sekunden ab. Die Anwendung braucht mindestens 30 Sekunden je Aufruf
> (max_execution_time von PHP und das Zeitlimit des Webservers bzw. von PHP-FPM, z. B. request_terminate_timeout). Könnten Sie
> das Limit für diese Adresse auf mindestens 30 Sekunden erhöhen oder uns sagen, welches Paket das bietet? Vielen Dank.

Die Adresse im Text enthält nie den Token. Findet eine spätere Messung 20 Sekunden oder mehr, verschwindet die Zeile, und die
Benachrichtigung ist erledigt.

**Eine kurze Messung wird nachgemessen (seit Entscheidung 9B).** Einer einzelnen Messung unter 20 Sekunden traut Kasmin nicht
sofort: Auch etwas anderes kann die Messung beendet haben (ein Neustart von PHP-FPM oder des Servers). Kasmin misst dann **eine
Stunde später** nach (nicht früher, auch nicht durch die tägliche Messung); bis dahin sagt das die Zeile *Cronjob:
Zeitbudget*, ohne Rot und ohne Mail, z. B. *Eine Messung endete nach 12 s, unter den 20 s, die Kasmin mindestens braucht. Kasmin
misst um 11:00 nach …*. Das Protokoll hält *system.cron_budget_short_once* fest. Erst wenn auch die zweite Messung unter 20
Sekunden liegt, kommt die rote Zeile mit der Benachrichtigung und ihrer Mail:

```text
10:00  Messung: Abbruch nach 12 s       → Budget 20 s, „Kasmin misst um 11:00 nach“, kein Rot, keine Mail
11:00  Messung: Abbruch nach 13 s       → rote Zeile „Hoster bricht Aufrufe zu früh ab“, Benachrichtigung + Mail
       (oder: kein Abbruch bis 240 s    → Budget 240 s, nichts rot – die erste war ein Zufall)
```

Eine einzelne kurze Messung von **vor dem Update auf 0.61** (sie war damals rot) wird genauso nachgemessen, eine Stunde nach
ihr; bis dahin nennt die Zeile diese Uhrzeit.

## Mit oder ohne `proc_open()`

Wo PHP Prozesse starten darf – die Funktion `proc_open()` und ein PHP für die Kommandozeile –, läuft jeder Befehl als **eigener
PHP-Befehl** mit frischem Speicher. Manche Hoster schalten `proc_open()` ab. Seit 0.48 laufen die Aufgaben dann **nacheinander im
Aufruf selbst**, im selben Budget (vorher lief nur das Lebenszeichen: Der Cronjob wirkte in Ordnung, aber keine Mail ging hinaus).
Jede Aufgabe bleibt für sich in 128 MB, und der CI-Job *Grenzen eines Webhosters* führt einen solchen Aufruf mit 128 MB aus: ein
Import von 2.000 Personen und 100 wartende Mails, Budget 20 s – der Aufruf dauerte 20,3 s und brauchte 36 MB. Der Systemstatus
sagt, welchen Weg der letzte Aufruf genommen hat („Jede Aufgabe läuft als eigener PHP-Befehl.“ oder „Ohne proc_open() … laufen
alle Aufgaben nacheinander im Aufruf selbst.“). `KASMIN_CRON_MODE=in_process` in `.env` wählt den zweiten Weg absichtlich. Im
Aufruf selbst hält eine Aufgabe, die scheitert, die anderen nicht auf (eine offene Transaktion von ihr wird zurückgerollt), und
sobald die **Hälfte von `memory_limit`** belegt ist, warten die Aufgaben nach der ersten auf den nächsten Aufruf, der mit ihnen
in frischem Speicher beginnt.

**Das falsche PHP für die Kommandozeile (seit 0.51).** Um einen Befehl zu starten, braucht Kasmin das PHP für die Kommandozeile.
In einer Webanfrage kennt PHP sein eigenes Kommandozeilenprogramm nicht und nimmt das erste `php`, das es auf dem Server findet –
bei manchen Hostern eine alte Version (PHP 7.4 neben dem PHP 8.3 der Domain) oder `php-cgi`. Bis 0.50 scheiterte damit jede
Aufgabe, und der Cronjob wirkte in Ordnung. Seit 0.51 fragt Kasmin dieses `php` einmal täglich (und immer, wenn sich sein Pfad
oder das PHP der Domain ändert) nach Art und Version: Es muss das PHP **für die Kommandozeile** (`cli`) mit **derselben Haupt- und
Nebenversion** wie der Aufruf selbst sein. Wenn nicht, oder wenn es nicht innerhalb von 15 Sekunden antwortet, laufen die Aufgaben
im Aufruf selbst (wie ohne `proc_open()`), und der Systemstatus zeigt eine gelbe Zeile **Cronjob: PHP für die Kommandozeile**,
zum Beispiel: „Das PHP für die Kommandozeile, das der Server findet (/usr/bin/php), ist PHP 7.4 (cgi-fcgi) und nicht PHP 8.3 für
die Kommandozeile wie der Aufruf selbst …“. Abhilfe: den Hoster nach dem Pfad des richtigen PHP fragen (oft `/usr/bin/php8.3` oder
`/usr/local/bin/php83`) und ihn in `.env` als `PHP_BINARY=/usr/bin/php8.3` eintragen; die nächste Prüfung (spätestens einen Tag
später, sofort, wenn sich der Pfad geändert hat) findet es, und die Befehle laufen wieder als eigene Prozesse. Ein `PHP_BINARY`,
das kein Programm ist (Tippfehler im Pfad), nennt die gelbe Zeile als PHP, das nicht antwortet. Ein PHP, das gar nicht
geantwortet hat (etwa bei hoher Last), fragt Kasmin schon nach einer Stunde wieder. Laufen die Aufgaben aus einem anderen Grund
im Aufruf selbst (kein `proc_open()`, `KASMIN_CRON_MODE=in_process`), verschwindet die Zeile.

## Webadresse oder Kommandozeile

| | Kommandozeile (crontab) | Webadresse (`/system/cron`) |
|---|---|---|
| braucht | SSH oder einen Cronjob, der Befehle ausführt | `KASMIN_CRON_TOKEN` (oder `KASMIN_HOOK_TOKEN`) in `.env`; einen Cronjob, der Webadressen aufruft |
| üblich bei | eigenem oder virtuellem Server | Webhosting ohne SSH (die meisten Hoster) |
| Grenzen | die von PHP auf der Kommandozeile (oft ohne Zeitgrenze) | die Anfrage läuft mit den Grenzen des Webservers; jede fällige Aufgabe wird von ihr als eigener PHP-Befehl gestartet – oder, ohne die PHP-Funktion `proc_open()`, in der Anfrage selbst ausgeführt (seit 0.48) |

Kasmins Aufgaben teilen sich auf beiden Wegen das gemessene Budget eines Aufrufs, es geht also beides. Der Unterschied ist vor
allem, was Ihr Hoster anbietet.

**Kommandozeile** (`crontab -e` als der Benutzer, dem die Dateien von Kasmin gehören):

```
*/5 * * * * cd /path/to/kasmin && php artisan schedule:run >> /dev/null 2>&1
```

**Docker:** nicht nötig, der Container führt den Scheduler jede Minute selbst aus.

**Webadresse:** Der Installer setzt `KASMIN_CRON_TOKEN` in `.env`; sonst setzen Sie es selbst (mindestens 32 zufällige Zeichen,
etwa aus einem Passwortmanager). Besser nicht `KASMIN_HOOK_TOKEN`: Es geht auch, aber wer es kennt, kann auch Updates starten.
Legen Sie dann einen Cronjob an, der alle 5 Minuten diese Adresse aufruft:

```
https://your-kasmin-domain.example/system/cron?token=YOUR_TOKEN
```

Bei all-inkl.com zum Beispiel: KAS → *Tools* → *Cronjobs* → *Neuen Cronjob anlegen*: Protokoll `https`, die Adresse oben
(ohne `https://`), eine Beschreibung wie „Kasmin scheduler“, alle 5 Minuten (`*/5` für die Minute, `*` für Stunde, Tag, Monat
und Wochentag; manche Pakete lehnen „jede Minute“ ab). Die Antwort der Adresse ist ein kurzer JSON-Text mit `"ok":true` und
dem, was der Aufruf getan hat: `mode` (`processes` oder `in_process`), `budget` und `source` (Sekunden und woher sie kommen),
`ran`, `failed` und `deferred` (die Aufgaben; zurückgestellte beginnen den nächsten Aufruf) und `probe` (ob er nach der Antwort
misst). Kasmin macht einen Aufruf auch dann fertig, wenn der Cron-Dienst nicht mehr auf die Antwort
wartet.

## Alle 5 Minuten oder jede Minute

Alle 5 Minuten reichen für alles, was Kasmin von selbst tut. Jede Minute ist schneller, wo Sie auf etwas warten: Mails (ein
Anmeldecode kommt innerhalb einer Minute statt bis zu fünf), lange Importe bei geschlossener Seite (ein Block je Minute statt
je fünf Minuten) und Briefe-PDFs mit mehr als 40 Briefen oder Mappen der Veranstaltung mit mehr als 30 Kindern bei geschlossener Seite. Wenn Ihr Paket es erlaubt, wählen Sie jede Minute; nichts
läuft doppelt.

## Typische Fehler

| Anzeichen | Ursache | Abhilfe |
|---|---|---|
| Benachrichtigung „Cronjob nicht eingerichtet“, der Cron-Dienst zeigt **404 Not Found** | falscher oder fehlender Token, oder `KASMIN_CRON_TOKEN` (und `KASMIN_HOOK_TOKEN`) ist leer oder kürzer als 32 Zeichen (dann ist die Adresse abgeschaltet) | den Token genau aus `.env` in die Adresse übernehmen (`?token=…`, keine Leerzeichen); einen mit mindestens 32 Zeichen setzen |
| der Cron-Dienst zeigt **301/302**, und „ok“ erscheint nie | die Adresse beginnt mit `http://`, und der Server leitet auf `https://` um (viele Cron-Dienste folgen keiner Umleitung oder verlieren dabei den Token) | `https://…` direkt aufrufen |
| der Cron-Dienst zeigt **200**, aber die Antwort ist eine HTML-Seite (die Anmeldeseite) | die Adresse ist falsch (z. B. `/admin/system/cron` oder ein fehlendes `/system/`), oder eine Umleitung führt zur Anmeldung | genau `https://<domain>/system/cron?token=…` verwenden; die richtige Antwort ist JSON mit `"ok":true` |
| Zeitüberschreitungen oder **500/504** im Protokoll des Cron-Dienstes, Mails gehen verspätet hinaus | der Hoster oder der Cron-Dienst bricht Aufrufe nach wenigen Sekunden ab, oder der Server ist langsam | ein Aufruf hält sich an sein Budget und wird auch fertig, wenn der Aufrufer aufgibt; bricht der Hoster den PHP-Prozess selbst ab, bemerkt Kasmin das beim nächsten Aufruf und misst neu (das Budget wird kürzer); eine so abgebrochene Aufgabe macht nach höchstens 10 Minuten (Mails, Importe) bzw. einer Stunde weiter. *Systemstatus → Cronjob: Zeitbudget je Aufruf* zeigt, was gemessen wurde |
| Systemstatus: letzter Lauf vor Stunden oder Tagen | der Cronjob ist ausgeschaltet oder pausiert (manche Hoster pausieren ihn nach Fehlern oder bei einem Paketwechsel) | in der Oberfläche des Hosters wieder einschalten; die Adresse einmal im Browser prüfen |
| „Not installed.“ (503) oder die Antwort einer anderen Seite | die Adresse nennt eine andere Domain oder Subdomain als diese Installation (z. B. die alte Domain nach einem Umzug) | die Domain verwenden, unter der Kasmin läuft |
| das Lebenszeichen ist in Ordnung, aber Mails bleiben in der Warteschlange (vor 0.48) | die PHP-Funktion `proc_open()` ist abgeschaltet: der Scheduler konnte seine Aufgaben nicht starten | auf 0.48 oder neuer aktualisieren: Die Aufgaben laufen dann im Aufruf selbst; der Systemstatus sagt „Ohne proc_open() … im Aufruf selbst“ |

Zum Testen öffnen Sie die Adresse einmal im Browser: Die Antwort muss JSON mit `"ok":true` sein. Der Token ist ein Passwort:
nicht in Tickets, Bildschirmfotos oder Chats schreiben.
