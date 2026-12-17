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
seit der Installation keinen Zweck mehr hat ([Installation → Das Einmal-Token](../operations/installation.md#das-einmal-token-von-install)).
Jede andere Zeile bleibt, wie sie ist. Ab dann wird GitHub höchstens einmal pro Stunde nach neuen Versionen gefragt
([unten](#nach-neuen-versionen-fragen-seit-0471)); direkt nach dem Update ist die Versionsliste leer, bis der Cronjob einmal
gefragt hat (innerhalb einer Minute).

**Upgrade auf 0.47.2.** Nichts zu tun. Der Cronjob fragt GitHub **einmal täglich** statt stündlich nach neuen Versionen,
wenige Minuten vor der Uhrzeit des automatischen Updates ([unten](#nach-neuen-versionen-fragen-seit-0471)). Diese Uhrzeit ist
für **neue Installationen jetzt 05:00**; eine bestehende Installation behält ihre Uhrzeit (04:00, außer Sie haben eine andere
gewählt) – ändern lässt sie sich unter *Globale Einstellungen → Automatische Updates*. Ein alter Datenbankserver ist jetzt ein
roter Fehler mit Benachrichtigung ([Hosting → Datenbank-Versionen](../operations/hosting.md#datenbank-versionen-seit-0462)).

**Upgrade auf 0.49.** Nichts zu tun. Die Mappe der Veranstaltung mit mehr als 30 Teilnehmenden entsteht jetzt im Hintergrund in Blöcken
([Listen → Mappe der Veranstaltung](lists.md#bis-30-kinder-sofort-mehr-im-hintergrund-seit-049)) und braucht keine 256 MB mehr: Ihr Knopf ist
nie mehr ausgegraut, und die Zeile *Mappe der Veranstaltung* im Systemstatus entfällt. `public/.user.ini` bleibt als Reserve für große
Exporte ([warum](../operations/hosting.md#256-mb-als-reserve-publicuserini)). **BREAKING** für Skripte: `GET /events/{id}/camp-folder` einer
Veranstaltung mit mehr als 30 Teilnehmenden antwortet `422` (`"error": "too_large"`) – starten Sie sie mit
`POST /events/{id}/camp-folder/jobs` ([API](api.md#listen-einer-veranstaltung)).

**Upgrade nach 0.49: Leerzeichen am Anfang und Ende gespeicherter Werte.** Nichts zu tun. Eingaben werden ab jetzt auf jedem
Weg getrimmt, und eine Migration bereinigt, was vorher gespeichert wurde; ihr Bericht (die Ausgabe auf der Upgrade-Seite, die
Seite am Ende eines Selbst-Updates, die Mail des automatischen Updates) nennt, wie viele Werte sich geändert haben, und die
Personen, deren Wert blieb, weil er danach gleich wie eine andere E-Mail-Adresse oder ein anderer eindeutiger Feldwert wäre
([Datenschutz](privacy.md#leerzeichen-am-anfang-und-ende-von-eingaben)).

**Upgrade auf 0.48.** Nichts zu tun – der Cronjob bleibt, wie er ist (`php artisan schedule:run` oder die Webadresse). Seine
Aufgaben teilen sich jetzt ein Zeitbudget je Aufruf, das Kasmin einmal täglich bei Ihrem Hoster misst; bis zur ersten Messung
(nach einigen Aufrufen) ist das Budget 25 Sekunden ([Hosting → Der Cronjob](../operations/cron.md#ein-aufruf-ein-zeitbudget-für-alle-aufgaben-seit-048)).
Ohne `proc_open()` laufen die Aufgaben jetzt im Aufruf selbst statt gar nicht. Das Paket bringt `public/.user.ini` mit
(`memory_limit = 256M`, bis 0.49 für die Mappe der Veranstaltung, seitdem als Reserve; [warum](../operations/hosting.md#256-mb-als-reserve-publicuserini)) – PHP bemerkt sie unter Umständen
erst nach bis zu 5 Minuten. Eine Installation, die nie eine Uhrzeit für das automatische Update gewählt hat, wechselt von 04:00
auf **05:00** (eine gewählte Uhrzeit bleibt).

**Upgrade auf 0.46.2: Sicherheits-Patch.** Im Browser ist außer *Jetzt aktualisieren* nichts zu tun. Was sich für eine
bestehende Installation ändert:

- Die Datenbank: Eine Migration repariert acht Zeitspalten auf Servern, die ihnen *„bei jeder Änderung auf jetzt setzen“*
  gegeben haben (MariaDB vor 10.10, siehe [Hosting → Datenbank-Versionen](../operations/hosting.md#datenbank-versionen-seit-0462)).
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

### Signatur der Pakete

Jedes Release-Paket von Kasmin ist vom Release-Ablauf des Projekts **signiert** (minisign, Ed25519). Das Update prüft zwei
Dinge, bevor es etwas sichert oder eine Datei ersetzt:

```text
kasmin-v1.2.0.zip laden
  1. SHA-256-Prüfsumme (kasmin-v1.2.0.zip.sha256)  -> findet einen beschädigten Download
  2. Signatur          (kasmin-v1.2.0.zip.minisig) -> muss zum öffentlichen Schlüssel passen, der
                                                      in Ihrer installierten Version steckt: nur
                                                      das Projekt kann signieren, ein ausgetauschtes
                                                      Paket wird abgelehnt
sichern, Dateien ersetzen ...
```

**Immer nur ein Update** (ab 0.64.1): Das automatische Update, der Update-Hook und die Update-Seite laufen nie gleichzeitig.
Ein Update, das startet, während ein anderes läuft, bricht sofort mit *Gerade läuft schon ein Update – bitte in ein paar
Minuten noch einmal versuchen.* ab und ändert nichts. Jeder Lauf legt sein Paket in einen eigenen Ordner
(`storage/app/updates/run-…`, am Ende gelöscht) – so wird genau das Paket entpackt, das geprüft wurde. Vorher lud ein zweiter
Lauf in dieselbe Datei und konnte das geprüfte Paket austauschen, bevor der erste es entpackte.

Der öffentliche Schlüssel kommt mit dem Code von Kasmin, nicht von GitHub: Wer ein Paket auf GitHub austauscht, kann den
Schlüssel in Ihrer Installation nicht austauschen. Die Signatur nennt außerdem die Datei, für die sie gilt – auch das Paket
einer anderen Version wird abgelehnt.

**Der Systemstatus** zeigt die Zeile *Signatur der Updates*:

- *noch nicht geprüft* (Info): Ihre Version hat noch keinen öffentlichen Schlüssel – die Versionen vor dem ersten signierten
  Release. Das Update prüft wie bisher nur die Prüfsumme. Nichts zu tun; mit der ersten Version, die den Schlüssel hat, wird
  die Zeile grün.
- *an* (grün), mit der ID des Schlüssels: Jedes Update wird geprüft.
- rot, *Die PHP-Erweiterung sodium fehlt*: Kasmin kann keine Signaturen prüfen, daher **lässt sich kein Update
  installieren**. sodium gehört seit PHP 7.2 zu jedem PHP, manche Hostings schalten es aber ab – bitten Sie Ihres, es
  einzuschalten (oft ein Häkchen in den PHP-Einstellungen des Kundenmenüs).
- rot, *Der öffentliche Schlüssel … ist kein gültiger*: Die Dateien von Kasmin wurden verändert. Spielen Sie die Dateien
  Ihrer Version neu ein.

**Lehnt das Update ein Paket ab**, bricht es mit *Signatur ungültig – das Paket wurde nicht installiert:* und dem Grund ab.
Ihre Installation bleibt, wie sie war, und das Audit-Protokoll hat den Eintrag `system.update_signature_failed` (Version,
Grund, Schlüssel-ID); das automatische Update schickt die Meldung per Mail an die Administratorinnen und Administratoren.

| Grund | Was er bedeutet | Was tun |
| --- | --- | --- |
| die Signatur passt nicht zum Paket | das Paket wurde nach dem Signieren verändert (oder der Download ist so kaputt, dass die Prüfsumme es nicht bemerkt hat) | später erneut versuchen; bleibt es so, nicht installieren und dem Projekt melden (Sicherheitsmeldung auf GitHub) |
| mit einem Schlüssel signiert, den Kasmin nicht kennt | das Paket wurde mit einem anderen Schlüssel signiert – nach einem Schlüsselwechsel oder von jemand anderem | zuerst auf die Version dazwischen aktualisieren (die Update-Seite bietet jede neuere Version an); sonst dem Projekt melden |
| die Signatur gehört zu einem anderen Paket | neben dieses Paket wurde die Signatur einer anderen Version gelegt | wie oben: nicht installieren, dem Projekt melden |
| der vertrauenswürdige Kommentar wurde verändert | die Signaturdatei wurde bearbeitet | wie oben |
| die Signatur konnte nicht geladen werden | GitHub hat nicht geantwortet, oder das Release hat keine `.minisig` | später erneut versuchen; ein neues Release ohne Signatur wird gar nicht angeboten |

Ein Paket lässt sich auch von Hand prüfen: `php artisan kasmin:release:verify kasmin-v1.2.0.zip` (die Datei
`kasmin-v1.2.0.zip.minisig` daneben) oder mit minisign selbst – siehe
[Signing releases](../../development/signing.md#verify-a-package-by-hand) (englisch). Der Befehl endet nur bei gültiger
Signatur mit Code 0; eine Version ohne öffentlichen Schlüssel meldet *the package was not verified* und endet mit Code 1 (vor
0.64.1: Code 0 mit Warnung). Das Docker-Image ist anders signiert
(cosign): [Docker → Das Image prüfen](docker.md#das-image-prüfen).

## Automatische Updates

*Administration → Globale Einstellungen → Automatische Updates* (Administratorinnen und Administratoren, nicht in Docker – dort ist der Schalter gesperrt, zeigt *aus* und sagt *In Docker nicht verfügbar – aktualisieren Sie das Container-Image*; **standardmäßig ein**, kann abgeschaltet werden): Eine neue Version wird vom
Cronjob installiert, sobald sie die eingestellte Zahl von Tagen veröffentlicht ist (Voreinstellung 10), zur eingestellten Uhrzeit (Voreinstellung **05:00** für
alle Installationen seit 0.48, die keine andere gewählt haben; in der Zeitzone der Einstellungen). Wenige Minuten vor dieser Uhrzeit fragt der
Cronjob GitHub nach neuen Versionen (einmal täglich, auch wenn automatische Updates ausgeschaltet sind – die Benachrichtigung
über eine neue Version braucht das ebenso). Zuerst wird eine Sicherung der Datenbank und der Programmdateien erstellt.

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

- **Der Cronjob fragt einmal täglich** (seit 0.47.2; in 0.47.1 höchstens einmal pro Stunde) – eine Abfrage für die ganze
  Liste, **wenige Minuten vor der Uhrzeit des automatischen Updates** (siehe unten), damit das automatische Update gleich
  danach mit einer frischen Liste arbeitet. Ein Fehlschlag (keine Antwort, ein Fehler von GitHub, ein erreichtes Limit, eine Antwort, die keine
  Liste von Versionen ist – z. B. die Anmeldeseite eines Proxys; die letzte Liste bleibt dann) wird
  **am selben Tag noch einmal** versucht, eine Stunde später (oder wenn das Limit von GitHub endet, falls das später ist);
  danach erst wieder in der nächsten Nacht. Eine Installation, die noch nie gefragt hat (gerade installiert oder gerade von
  vor 0.47.1 aktualisiert), fragt beim nächsten Lauf des Cronjobs. Systemstatus, Update-Seite, automatisches Update und Benachrichtigungen lesen nur die Liste
  der letzten erfolgreichen Prüfung, die in der Datenbank steht; das Öffnen einer Seite fragt GitHub nie.
- **Die Limit-Angaben von GitHub werden gelesen** (`X-RateLimit-Remaining`, `X-RateLimit-Reset`). Ist keine Abfrage mehr
  übrig, fragt niemand vor der Uhrzeit, die GitHub nennt – nicht der Cronjob, nicht *Auf Aktualisierung prüfen*, nicht der
  Update-Hook einer Pipeline. GitHub zählt je Stunde, die Uhrzeit liegt also nie mehr als eine Stunde entfernt; eine spätere
  (die Uhr des Servers geht falsch) zählt als eine Stunde, und eine letzte Prüfung in der Zukunft (die Uhr wurde
  zurückgestellt) wird nicht abgewartet.
- **Jede Abfrage wird gezählt**, 24 Stunden lang. Der Systemstatus zeigt die Zahl, wie viele Abfragen GitHub noch erlaubt und
  wann die nächste Prüfung ist; ist das Limit erreicht, eine **Warnung** *GitHub-Limit erreicht (gemeinsame IP-Adresse des
  Hosters), nächste Prüfung um 15:10*.
- ***Auf Aktualisierung prüfen*** auf der Update-Seite fragt einmal mehr – eine Abfrage, gezählt, höchstens einmal pro Minute
  (ein Doppelklick fragt einmal), nie, solange das Limit erreicht ist; die Seite sagt das dann und zeigt die Versionen der
  letzten Prüfung. Eine beantwortete Prüfung von Hand **nach** der Zeit der nächtlichen Prüfung zählt als Prüfung dieser
  Nacht (eine fehlgeschlagene nächtliche Prüfung wird dann nicht wiederholt); eine **davor** nicht: Der Cronjob fragt
  trotzdem zu seiner Zeit, z. B. um 04:47 nach einer Prüfung von Hand um 23:00 – das automatische Update bekommt die
  frischeste Liste.
- **Der Update-Hook** (`POST /system/hooks/update`, für Pipelines) **fragt immer** (seit 0.47.2; vorher höchstens einmal pro
  Minute) – eine Abfrage, gezählt –, damit eine vor einer Minute veröffentlichte Version gefunden wird, auch wenn der Cronjob
  kurz davor gefragt hat. Nur ein erreichtes Limit von GitHub hält ihn auf; dann nimmt er die Liste der letzten Prüfung, und
  seine Antwort sagt das (`"github": "GitHub rate limit reached until …"`). Seit 0.48 nennt das Feld `github` **jede**
  Prüfung, die keine frische Liste gebracht hat, damit eine Pipeline sieht, warum nichts Neueres gefunden wurde (die Texte
  sind englisch, wie die ganze Antwort):

  | `github` in der Antwort | Bedeutung |
  |---|---|
  | `GitHub rate limit reached until 2027-03-01T13:20:00+00:00; …` | nicht gefragt: das Limit von GitHub für die Adresse des Servers ist verbraucht |
  | `Check of GitHub failed: GitHub answered with HTTP 500; …` | GitHub hat mit einem Fehler geantwortet (jeder HTTP-Status, z. B. 502, 503) |
  | `Check of GitHub failed: no answer from GitHub (timeout or no connection: ConnectionException); …` | keine Antwort in 10 Sekunden, oder der Server erreicht GitHub nicht (Firewall des Hosters, DNS) |
  | `Check of GitHub failed: GitHub answered with something that is no list of releases …; …` | eine Antwort, die keine Liste ist – ein Proxy oder eine Anmeldeseite im Netz dazwischen |
  | `GitHub was not asked (another check was running at the same time); …` | der Cronjob hat im selben Moment gefragt und war nicht in 15 Sekunden fertig |

  Jeder Text endet mit „the list of the last check was used“; ohne Problem fehlt das Feld.

**Wann genau (seit 0.47.2).** Die nächtliche Prüfung beginnt **20 Minuten vor der Uhrzeit des automatischen Updates, plus
einem Versatz von 0 bis 14 Minuten**, der für jede Installation fest ist (er wird aus dem Schlüssel der Installation
berechnet, ändert sich also nie und ist von Installation zu Installation verschieden). Mit der Voreinstellung 05:00 fragt
eine Installation zwischen 04:40 und 04:54 – immer in derselben Minute, z. B. 04:47 –, und der Cronjob (alle 5 Minuten) tut es
bei seinem ersten Lauf ab dieser Minute. So fragen die Installationen vieler Kundinnen und Kunden hinter derselben Adresse
eines Hostings GitHub nicht alle in derselben Minute. Ändern Sie die Uhrzeit des automatischen Updates, wandert die Prüfung
mit (22:30 → zwischen 22:10 und 22:24). Sie läuft auch, wenn automatische Updates ausgeschaltet sind: Systemstatus und
Benachrichtigung über eine neue Version brauchen die Liste ebenso.

```text
               04:47               05:00                          nächster Tag 04:47
Cronjob        fragt GitHub ──────► automatisches Update (wenn fällig) ── … ──► fragt GitHub …
               │ fehlgeschlagen?
               └──► 05:47 noch einmal ──► (wieder nicht: nächste Nacht)
Seite          liest die gespeicherte Liste – fragt nie
„Prüfen“       fragt (gezählt, ≥ 1 Min. Abstand; nicht während des Limits)
Update-Hook    fragt (gezählt, bei jedem Aufruf; nicht während des Limits)
```

Beispiel: Ein Hosting, dessen Adresse sich 200 Websites teilen, 30 davon mit Kasmin – jede fragt einmal am Tag, 30 Abfragen in
24 Stunden (höchstens 60 mit je einer Wiederholung), verteilt auf 15 Minuten: weit unter den 60 pro Stunde. Mit 0.47.1 waren es
720 Abfragen am Tag, vor 0.47.1 fragte eine einzige Installation nach dem ersten Fehlschlag bis zu 60-mal pro Stunde. Das
automatische Update wartet nicht auf eine Prüfung: Es installiert die neueste Version der letzten erfolgreichen Prüfung, sobald
ihre Tage um sind. Eine neue Version ist deshalb spätestens in der Nacht nach ihrer Veröffentlichung bekannt (oder sofort mit
*Auf Aktualisierung prüfen*).

## Update-Verlauf

*Administration → Updates* zeigt unter dem Update jedes Update dieser Installation, das neueste zuerst: **Datum**, **von →
nach**, **Art** (*Automatisches Update*, *Update in Kasmin*, *Dateien von Hand ersetzt*), **erledigt** oder **fehlgeschlagen**
und mit *Bericht anzeigen* den vollständigen Bericht – die Sicherung, was das Update an den Daten und in `.env` geändert hat,
und die Änderungen der Versionen dazwischen. Die Einträge bleiben dauerhaft. Der Bericht kann Namen von Personen enthalten;
deshalb sehen den Verlauf nur Administrator:innen.

[Technische Details →](../operations/update-history.md)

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
**Sichern Sie den Schlüssel einmal, getrennt von den Backups**: *Administration → System → Datensicherungen → Schlüssel sichern* (seit der Feedback-Runde 02e auf dieser Seite) zeigt ihn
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
Administratorin oder ein Administrator startet das Upgrade wie gewohnt. Eine Sicherung von vor 0.64 behält ihre Zeiten auch auf einem Datenbankserver, der nicht
in UTC läuft (ab 0.64.2, siehe [die Umstellung auf UTC](system.md#die-umstellung-auf-utc-update-auf-paket-11)). Hochgeladene Dateien und die Datei `.env` mit dem `APP_KEY` sind nicht Teil einer Sicherung: Das Wiederherstellen auf
einem anderen Server braucht denselben Schlüssel, sonst können verschlüsselte Daten wie Sicherheitsblätter nicht gelesen werden.

**Nur die Tabellen von Kasmin (seit 0.66).** Eine Sicherung enthält nur die Tabellen der Installation, und das
Wiederherstellen löscht und erstellt nur diese: In einer mit anderen Anwendungen geteilten Datenbank bleiben deren Tabellen,
wie sie sind. Eine Sicherung einer Installation mit anderem [Präfix der Tabellen](database.md) wird abgelehnt, ebenso eine
Sicherung von vor 0.66, die auch Tabellen anderer Anwendungen enthält (107B: nie teilweise wiederhergestellt; von Hand
bereinigen oder in eine eigene Datenbank einspielen). Siehe
[Datenbank → Sicherungen und Wiederherstellen in einer geteilten Datenbank](database.md#sicherungen-und-wiederherstellen-in-einer-geteilten-datenbank).

**Nur, was eine Sicherung von Kasmin enthält (seit 0.46.2).** Bevor irgendetwas geändert wird, liest Kasmin die ganze Datei
und prüft jede Anweisung gegen die Liste dessen, woraus seine Sicherungen bestehen: `SET NAMES`, `SET FOREIGN_KEY_CHECKS`,
`SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO'`, `SET time_zone='+00:00'` (ab 0.64.2), `DROP TABLE IF EXISTS`, `CREATE TABLE` (InnoDB, MyISAM oder Aria, einmal genannt – ohne `SELECT`, Ordner oder Verbindungen zu
anderen Servern) und `INSERT INTO` mit einfachen Werten. Alles andere – `GRANT`, `CREATE TRIGGER`, `SELECT … INTO OUTFILE`,
eine Tabelle, die Dateien des Servers liest – bricht ab mit *Das ist keine Sicherung von Kasmin: Anweisung 7 („GRANT ALL …“)
schreibt Kasmin nicht. Es wurde nichts geändert.* Eine präparierte oder einer Administratorin untergeschobene Datei kann
deshalb nicht mehr als eine Sicherung. Die Prüfung liest jede Anweisung so, wie der Datenbankserver sie liest: Ein Kommentar,
ein Text in doppelten Anführungszeichen oder ein anderer SQL-Modus (damit ließe sich SQL vor der Prüfung verstecken) wird
ebenfalls abgelehnt – Kasmin schreibt so etwas nie. Ebenso eine zweite Speicher-Engine in einem `CREATE TABLE`, wie auch
immer sie geschrieben ist (`ENGINE=InnoDB ENGINE 'CONNECT'`: der Server nimmt die letzte; seit 0.46.3). Eine von Hand bearbeitete Sicherung (z. B. mit phpMyAdmin) kann aus demselben Grund
abgelehnt werden; stellen Sie sie dann mit den Werkzeugen der Datenbank wieder her. Seit 0.66 darf ein Fremdschlüssel einer
Tabelle von Kasmin nur auf eine andere Tabelle von Kasmin derselben Installation verweisen
([Datenbank](database.md#sicherungen-und-wiederherstellen-in-einer-geteilten-datenbank)).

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
