# Kasmin installieren

> **⚠️ Kasmin ist in Entwicklung und sollte noch nicht verwendet werden.** Eine erste Version, die sich für Tests und den
> Echtbetrieb eignet, ist spätestens für Jänner 2027 geplant; ab welcher Version das gilt, steht dann im
> [README](https://github.com/kasmin-org/kasmin#readme). Bis dahin kann eine Version Datenstrukturen ändern oder
> entfernen, ohne dass ein Update möglich ist.

Kasmin ist eine Open-Source-**Vereinsverwaltung für Vereine mit Veranstaltungen, besonders Kinder- und Jugendlager**:
Personen, Erziehungsberechtigte und Kinder, Mitgliedschaften, Veranstaltungen mit Anmeldungen, Wartelisten und Sicherheitsblättern,
Rechnungen, Buchhaltung und Aussendungen. Auch Vereine ohne Kinderlager verwenden es – das Lager ist seine Stärke,
keine Bedingung.

> **Mindestanforderungen**
>
> - **PHP 8.3** oder neuer (8.3–8.6; 8.6 ist noch experimentell) mit den üblichen Erweiterungen
> - **`memory_limit` 128 MB** – **256 MB empfohlen** als Reserve (die mitgelieferte `public/.user.ini` verlangt sie); seit 0.49
>   arbeitet jede Funktion mit 128 MB, auch die Lagermappe (in Blöcken) – automatisch getestet; die Anwesenheits- und die
>   Teilnehmendenliste einer Veranstaltung als PDF bis etwa **650 Teilnehmende**
>   ([gemessen](hosting.md#wie-viele-teilnehmende-in-128-mb-passen))
> - **`max_execution_time` 30 Sekunden** – lange Aufgaben (Importe, Nummern, die Mail-Warteschlange) arbeiten in Blöcken zu
>   20 Sekunden
> - **MariaDB 10.11 oder MySQL 8.4** oder neuer mit **InnoDB** (der Standard beider; die Installer lehnen einen älteren
>   Server und einen Server ohne InnoDB ab – [warum](hosting.md#datenbank-versionen-seit-0462))
> - ein **Cronjob – Pflicht**: alle 5 Minuten (jede Minute ist schneller), als Befehl oder als Webadresse; ohne ihn verlässt
>   keine Mail Kasmin ([was ausfällt](hosting.md#ohne-cronjob-funktioniert-kasmin-nicht))
> - **JavaScript** im Browser für die Verwaltung, und im Portal und in öffentlichen Formularen für die Selbstregistrierung,
>   E-Mail-Felder und einige Feldarten ([welche](hosting.md#javascript)); der Rest des Portals geht ohne
>
> Warum, mit gemessenen Zahlen, und die ganze Liste der Erweiterungen: [Hosting](hosting.md#was-der-server-bieten-muss); das
> Skript zur Einrichtung prüft sie, bevor es beginnt, der Systemstatus danach.

## Auf gewöhnlichem Webhosting (empfohlener Weg)

> Schritt für Schritt, mit der ersten Anmeldung und der Ersteinrichtung: [Erste Schritte](../getting-started/overview.md).

Seit Paket 02f braucht das Setup-Skript nur einen leeren Ordner: **in den leeren Ordner Ihrer Domain hochladen, innerhalb von
60 Minuten öffnen, fertig.** Kein Zugangscode per FTP, kein zweiter Ordner, kein Umstellen des Wurzelverzeichnisses.

```text
Ihr Webspace (FTP)                           Browser
─────────────────────────────────────        ──────────────────────────────────────────────────────
kasmin/        ← leer, die Domain
│                kasmin.example.org
│                zeigt hierher
└─ kasmin-setup.php   ← 1. hochladen
                                             2. innerhalb von 60 Minuten:
                                                https://kasmin.example.org/kasmin-setup.php
                                                Version, Datenbank (localhost), Mailserver
                                                → „Herunterladen, prüfen und entpacken“
kasmin/        ← 3. Kasmin liegt im selben Ordner
├─ .htaccess        gibt jede Anfrage an public/ weiter
├─ .env             Konfiguration – nie ausgeliefert
├─ app/ config/ storage/ vendor/ …
└─ public/          index.php, Stile, Skripte
   (kasmin-setup.php und kasmin-setup-code.php sind gelöscht)
                                             4. /install öffnet sich von selbst:
                                                Organisation, erste Person mit Administrationsrechten
                                                → Anmeldelink per Mail
```

1. Legen Sie in der Verwaltungsoberfläche Ihres Hostings eine leere MariaDB-/MySQL-Datenbank an und notieren Sie Host (auf
   Webhosting fast immer `localhost`), Name, Benutzer und Passwort. Am besten eine eigene Datenbank; hat Ihr Paket nur
   eine, teilt Kasmin sie dank des Präfix seiner Tabellen mit den anderen Anwendungen ([Datenbank](database.md)).
2. Lassen Sie die Domain oder Subdomain für Kasmin (z. B. `kasmin.example.org`) auf einen **neuen, leeren Ordner** zeigen
   (z. B. `kasmin/`). Kasmin braucht eine eigene Domain oder Subdomain; in einem Unterordner einer anderen Website läuft es
   nicht.
3. Laden Sie `installer/kasmin-setup.php` aus dem Repository herunter – oder, ab 0.65, `kasmin-setup.php` aus dem neuesten
   Release auf GitHub, wo es mit seiner Signatur liegt ([prüfen](#das-setup-skript-prüfen-optional), optional) – und laden Sie
   die Datei in diesen Ordner hoch (FTP, FTPS oder der Dateimanager Ihres Hostings).
4. Öffnen Sie `https://kasmin.example.org/kasmin-setup.php` im Browser **innerhalb von 60 Minuten nach dem Hochladen**. Mit
   einer Datenbank auf dem Webserver selbst oder im internen Netz Ihres Hostings (`localhost` und Ähnliches) ist kein
   Zugangscode nötig. Später, oder mit einer Datenbank anderswo, fragt das Skript nach einem Zugangscode aus einer Datei auf
   Ihrem Webspace und sagt, warum – siehe
   [Typische Probleme bei der Installation](installation-problems.md#der-zugangscode-wann-das-skript-danach-fragt).
5. Wählen Sie eine Version (die letzten 10 Versionen werden mit Datum und Änderungen angeführt). Das Kästchen
   *Entwicklungsmodus* (ein Entwicklungs-Build eines Branches, nur zum Testen) erscheint nur, solange das Projekt einen solchen
   Build veröffentlicht – seit dem Test-Review im Dezember 2026 veröffentlicht es keinen (`develop` wird stattdessen auf einer
   Demo-Instanz ausprobiert).
   Ohne Zugangscode (in den 60 Minuten nach dem Hochladen) zeigt die Seite zuerst *Neueste Version*: Die Liste lädt sie erst
   von GitHub, wenn die Datenbank geantwortet hat (siehe [unten](#die-release-liste-und-das-limit-von-github)); danach ist die
   Liste da.
6. Geben Sie die Daten der Datenbank ein. Das Skript prüft die Datenbank (InnoDB, **MariaDB 10.11 oder MySQL 8.4** oder
   neuer), lädt das Paket **nur über HTTPS und nur aus den Versionen von Kasmin auf GitHub** herunter, **prüft seine
   SHA-256-Prüfsumme** (ein Paket ohne Prüfsumme wird nie installiert) und – ab dem ersten signierten Release – **seine
   Signatur** mit dem öffentlichen Schlüssel, der im Skript steckt ([unten](#die-signatur-des-pakets)), entpackt es **in denselben Ordner** und schreibt die
   Konfigurationsdatei `.env`. Die `.htaccess` des Ordners gibt jede Anfrage an den Unterordner `public/` darin weiter – in
   keiner Adresse von Kasmin steht `/public`. Danach **löscht sich das Skript selbst** samt seiner Code-Datei
   `kasmin-setup-code.php`.
   In den Daten der Datenbank ist jedes Zeichen erlaubt (ein Passwort wie `a\b$c"d#e` wird so geschrieben, dass Kasmin es
   genau so zurückliest) – außer dem, was Kasmin aus `.env` anders lesen würde: Zeilenumbrüche und andere Steuerzeichen,
   die Wörter `true`, `false`, `empty` und `null` (auch in Klammern, in beliebiger Schreibung) und ein Wert in passenden
   Anführungszeichen (`'geheim'`). Das Skript lehnt sie ab, bevor es sich mit der Datenbank verbindet (seit 0.47.2; vorher
   bestand die Datenbankprüfung, und Kasmin konnte sich danach nicht verbinden – Fehler 500), und seit 0.48 sagt seine
   Meldung, was zu tun ist:
   - **Passwort:** Ändern Sie das Passwort der Datenbank bei Ihrem Hoster – in der **Datenbank-Verwaltung im Kundenmenü
     Ihres Webhostings** (bei all-inkl.com: KAS → *Datenbanken* → Stift bei der Datenbank; anderswo meist *Datenbanken*
     oder *MySQL*) – auf eines ohne Zeilenumbrüche, nicht `true`, `false`, `empty` oder `null` und nicht in
     Anführungszeichen; starten Sie dann die Einrichtung erneut und geben Sie das neue Passwort ein. Gut geeignet sind 20
     oder mehr zufällige Buchstaben und Ziffern aus einem Passwort-Manager.
   - **Benutzername oder Name der Datenbank:** Legen Sie dort eine Datenbank (oder einen Benutzer) mit einem anderen Namen an
     und starten Sie die Einrichtung damit erneut.

   Im Feld **Präfix der Tabellen** steht `kasmin_` (seit 0.66): Jede Tabelle von Kasmin beginnt damit, damit Kasmin die
   Datenbank mit anderen Anwendungen teilen kann (viele Hosting-Pakete bieten nur eine). Lassen Sie ihn so; leer nur für
   eine eigene Datenbank, wenn Sie einfache Namen bevorzugen. Später lässt er sich nicht mehr ändern. Hat die Datenbank
   schon Tabellen, listet das Skript sie in einem Hinweis auf, bevor es etwas entpackt – noch einmal klicken, um
   fortzufahren. Siehe [Datenbank](database.md).

   Optional tragen Sie hier schon den **Mailserver (SMTP)** ein: Das Skript prüft ihn (Anmeldung und eine Testmail an Ihre
   Adresse), bevor es etwas herunterlädt, und schreibt ihn für den nächsten Schritt in `.env` – siehe
   [Mailserver](#mailserver). Leer gelassen fragt `/install` danach.

   Das Feld **Öffentliche Adresse der Installation (URL)** ist mit der Adresse der Seite ausgefüllt (z. B.
   `https://kasmin.example.org` – hinter einem Proxy wie Cloudflare korrigiert sie der Browser); prüfen Sie sie und ändern Sie
   sie nur, wenn Kasmin unter einer anderen Adresse erreichbar sein soll. Sie ist Pflicht und muss mit `https://` beginnen
   (`http://` nur für `localhost`); das Skript schreibt sie als `APP_URL` in `.env` (seit Paket 02e; vorher hieß ein leeres
   Feld „Adresse der Seite“). Siehe [System → Öffentliche Adresse](system.md#öffentliche-adresse).
7. Der **Installationsassistent `/install` öffnet sich von selbst**: Das Skript übergibt sein
   [Einmal-Token](#das-einmal-token-von-install) im Hintergrund – Sie sehen oder kopieren es nie. Geben Sie den
   Namen der Organisation, **Sprache** (Deutsch oder Englisch – die eine Sprache der Installation, siehe
   [System](system.md#sprache)), die [**Vorlage**](#vorlagen) (*Kinder- und Jugendlager* oder *Verein ohne Kinder*),
   **Standardinhalte** in dieser Sprache (oder keine – nicht empfohlen), ob die [**Buchhaltung**](#buchhaltung) verwendet wird –
   dann die Häkchen *Budgets*, *Kostenstellen* und *Fonds* –, die erste Person mit Administrationsrechten und den
   [**Mailserver**](#mailserver) an (vorausgefüllt mit dem, was Sie im Skript eingetragen haben), den er prüft, bevor er etwas
   installiert: Angemeldet wird mit Link oder Code per Mail.
   Die **öffentliche Adresse** kommt noch einmal, ausgefüllt mit der Adresse, mit der `/install` geöffnet wurde, nur zur
   Bestätigung: Kasmin speichert sie als öffentliche Adresse der Installation – jeder Link in einer E-Mail führt dorthin (seit
   Paket 02e).
   Bestätigen Sie unter dem Formular den [Haftungsausschluss](#haftungsausschluss);
   ohne Bestätigung wird nichts installiert. Der Installer prüft auch, dass die Datenbank InnoDB kann, und bricht sonst
   mit einer klaren Meldung ab.
8. **Den Cronjob einrichten** (Pflicht): Ohne ihn geht keine Mail der Warteschlange hinaus (Erinnerungen, Rechnungen,
   Aussendungen); nur die Mails mit Anmeldelinks und -codes gehen sofort. Ohne SSH: `KASMIN_HOOK_TOKEN`
   (mindestens 32 zufällige Zeichen) in `.env` eintragen und den Cronjob des Hostings alle 5 Minuten (oder jede Minute)
   `https://<Ihre Domain>/system/cron?token=<Token>` aufrufen lassen – siehe
   [Hosting → Der Cronjob](hosting.md#der-cronjob-erforderlich), mit den typischen Fehlern.
9. Nach der ersten Anmeldung: **den Schlüssel der Installation sichern** (*Administration → System → Datensicherungen →
   Schlüssel sichern*; Systemstatus und eine Erinnerung verlinken dorthin). Er ist in keinem Backup enthalten; ohne ihn lassen sich Sicherheitsblätter und IBANs nach dem
   Verlust des Servers nicht mehr lesen – siehe [System → Schlüssel sichern](system.md#schlüssel-sichern). Kasmin
   erinnert die Administrator:innen, bis es erledigt ist.

**Für Fachleute: das Wurzelverzeichnis auf `public/`.** Die Domain stattdessen auf den Unterordner `public/` zu richten (wie
vor 02f, und der Weg für nginx), funktioniert weiterhin: Installieren Sie wie oben und stellen Sie danach den Ordner der
Domain auf `kasmin/public` – sonst ändert sich nichts, die Adressen bleiben gleich. Siehe
[Hosting → Der Ordner der Domain](hosting.md#der-ordner-der-domain-public).

### Der Zugangscode des Setup-Skripts

Seit 02f fragt das Skript nur in zwei Fällen nach dem Code: **mehr als 60 Minuten nach dem Hochladen** oder mit einer
**Datenbank, die nicht lokal ist** – die Regeln und was die Seite dann sagt, stehen in
[Typische Probleme bei der Installation](installation-problems.md#der-zugangscode-wann-das-skript-danach-fragt). Ohne den
Code könnte eine fremde Person, die die Seite findet, Kasmin mit einer eigenen Datenbank in Ihren Ordner entpacken.

Seit 0.46.2 steht der Code in einer **PHP-Datei** (`kasmin-setup-code.php`), die gleich an ihrem Anfang endet: Ruft jemand
sie im Browser auf, führt der Webserver sie aus und zeigt **nichts**. Über FTP gelesen sieht sie so aus:

```
<?php exit; /* Kasmin set-up – this file shows nothing in the browser. Read it via FTP.
Access code: K7QD-M3XA-9PWR
A wrong code is answered after a delay (2 seconds, longer for more wrong codes from the same address); delete this file for a new code.
Wrong: 368ad6c3d201d3b3 2 1796210400
*/
```

- Groß- und Kleinschreibung und die Bindestriche spielen beim Eintippen keine Rolle.
- **Ein falscher Code wird erst nach einer Wartezeit beantwortet** (seit 0.47.1): 2 Sekunden beim ersten falschen Code
  einer Adresse, eine Sekunde mehr für jeden weiteren innerhalb einer Stunde, höchstens 10 Sekunden. Der richtige Code wird
  sofort beantwortet und setzt den Zähler seiner Adresse zurück. Die Zeilen `Wrong:` zählen die falschen Codes je Adresse –
  als kurzer Hashwert, nicht die Adresse selbst – und werden nach einer Stunde vergessen.
- **Niemand kann das Skript für andere sperren.** Bis 0.47.0 sperrten 5 falsche Codes von irgendwem das Skript für alle,
  auch mit dem richtigen Code, bis die Datei gelöscht wurde: Wer die Adresse des Skripts kannte, konnte die Einrichtung
  stoppen. Der Code hat 12 Zeichen aus 32 (60 Bit); bei einem Versuch alle paar Sekunden dauerte das Erraten selbst von
  tausend Adressen gleichzeitig zig Millionen Jahre, deshalb reicht die Wartezeit. Mehrere gleichzeitige Anfragen werden alle gezählt.
- **Warten belegt einen PHP-Prozess** – und ein Webhoster gibt einer Website nur wenige (oft 5 bis 20). Damit viele falsche
  Codes auf einmal die Website und die anderen Websites des Webspace nicht lahmlegen, wartet eine Adresse immer nur einmal
  gleichzeitig, und höchstens 3 falsche Codes warten zur selben Zeit; die anderen werden sofort beantwortet (sie werden
  trotzdem gezählt, und der Code ist trotzdem nicht zu erraten: selbst 1.000 Versuche pro Sekunde bräuchten mehr als
  30 Millionen Jahre). Wer sich vertippt und nach der Antwort erneut versucht, wartet wie in der Tabelle.

  ```text
  falscher Code von 203.0.113.9   1.    2.    3.    4.   …  ab 9.     richtiger Code
  Antwort nach                    2 s   3 s   4 s   5 s     10 s      sofort, Zähler zurückgesetzt
  andere Adresse                  nicht gebremst durch die falschen Codes von 203.0.113.9
  ```

- Ein neuer Code: Löschen Sie `kasmin-setup-code.php` über FTP; der nächste Aufruf des Skripts erzeugt einen neuen. Seiten,
  die mit dem alten Code geöffnet wurden, fragen dann ebenfalls wieder nach dem Code (seit 0.47.2; vorher blieben sie bis zu
  30 Minuten offen) – so sperren Sie einen Code aus, den jemand anderer gesehen hat.
- Ältere Versionen schrieben den Code in `kasmin-setup-code.txt`, eine Datei, die der Webserver jeder Person auslieferte,
  die danach fragte. Das Skript löscht eine solche Datei, wenn es startet.
- Sobald Kasmin entpackt ist, **löscht das Skript sich selbst und die Code-Datei immer** (seit 02f; vorher ein Häkchen,
  das standardmäßig gesetzt war). Im Ordner von Kasmin gibt dessen `.htaccess` ohnehin jede Anfrage an `public/` weiter,
  beide wären also nicht mehr aufrufbar; lässt der Webspace das Löschen nicht zu, nennt die Seite sie und bittet, sie per
  FTP zu löschen.

#### Die Release-Liste und das Limit von GitHub

**Seit 0.47.1.** Das Skript liest die Liste der Versionen von GitHub. GitHub
beantwortet ohne Anmeldung höchstens **60 Abfragen pro Stunde von einer IP-Adresse** – und bei Shared Hosting gehen viele
Kundinnen und Kunden über dieselbe Adresse hinaus, das Limit können also andere aufbrauchen. Das Skript fragt GitHub deshalb
**erst nach dem richtigen Zugangscode** (seit 0.47.2 – vorher fragte jeder Aufruf der Seite, auch der einer fremden Person,
die nur ihre Adresse kannte) oder in den ersten 60 Minuten nach dem Hochladen (seit 02f, wenn die Seite ohne Code arbeitet)
**erst, wenn die Datenbank geantwortet hat**, höchstens **einmal je Aufruf** der Seite und merkt sich die Liste **10 Minuten** in der PHP-Sitzung Ihres Browsers (nicht in
einer Datei: dort kann sie niemand sonst ändern); Neuladen, Sprachwechsel oder Installieren in dieser Zeit fragen niemanden.
Ist das Limit erreicht, sagt die Seite das mit der Uhrzeit, zu der es endet, z. B. *GitHub erlaubt wieder Abfragen um 14:37
(13:37 UTC), in etwa 23 Minuten; laden Sie die Seite dann neu* – und sie fragt vorher nicht noch einmal. Die Kommandozeile
fragt einmal je Lauf.

```text
Aufruf der Seite                    Zugangscode              GitHub
────────────────────────────────    ─────────────────────    ─────────────────────────────────────
jemand öffnet die Seite         →   Formular für den Code →  nicht gefragt
falscher Code                   →   Antwort nach 2 s      →  nicht gefragt (Wartezeit wächst, s. o.)
richtiger Code                  →   Seite 30 Min. offen   →  einmal gefragt, Liste 10 Min. gemerkt
Neuladen / Sprache / Installieren → noch offen            →  Liste der Sitzung (oder nach 10 Min.
                                                             erneut gefragt)
nach 30 Minuten                 →   Code erneut           →  –
neuer Code (Datei gelöscht)     →   Code erneut           →  –
```

**In den 60 Minuten ohne Code: zuerst die Datenbank (Entscheidung 5B).** Vorher fragte die Seite GitHub, sobald jemand sie in
diesen 60 Minuten öffnete – auch eine fremde Person, die nur die Adresse erraten hatte, ganz ohne Datenbank. Jetzt prüft die
Seite zuerst die Datenbank (lokal, sie antwortet, InnoDB, Version) und lädt die Liste erst danach; ein falsches Passwort oder
eine Datenbank, die nicht antwortet, führt nie zu einer Abfrage bei GitHub. Bis dahin bietet das Formular *Neueste Version* an;
*Herunterladen, prüfen und entpacken* prüft die Datenbank, lädt dann die Liste und installiert die neueste Version. Hat die
Datenbank einmal geantwortet, merkt sich die Sitzung das für den Rest der 60 Minuten, und die Seite zeigt die ganze Liste
(z. B. nach einer gescheiterten Prüfung des Mailservers).

```text
in 60 Minuten, ohne Code            Datenbank                        GitHub
────────────────────────────────    ─────────────────────────────    ─────────────────────────────────
jemand öffnet die Seite         →   Formular, „Neueste Version“  →   nicht gefragt
abgeschickt, falsches Passwort  →   „Access denied for user …“   →   nicht gefragt
abgeschickt, Datenbank antwortet →  geprüft, in der Sitzung      →   einmal gefragt, neueste Version installiert
später ein Fehler (z. B. Mail)  →   weiter geprüft               →   Liste der Sitzung (ganze Liste)
```

**Höchstens 10 Tests der Datenbank in 5 Minuten (86B, ab 0.65).** Ohne Code testet die Seite die Datenbank, die jemand
eingibt – nur eine lokale, aber eine fremde Person, die die Seite in diesen 60 Minuten findet, könnte darüber sonst Passwörter
des lokalen Datenbankservers durchprobieren, so schnell der Server antwortet. Deshalb hat jede Adresse (IP-Adresse des
Besuchs; hinter Cloudflare die Adresse, die Cloudflare nennt) **10 Tests innerhalb von 5 Minuten**; der 11. wird abgelehnt,
**bevor** die Datenbank gefragt wird, mit einer Meldung, wann es wieder geht:

> Zu viele Tests der Datenbank: höchstens 10 innerhalb von 5 Minuten ohne Zugangscode (30 von allen Adressen zusammen). Bitte
> prüfen Sie die Daten und versuchen Sie es ab 14:37 Uhr wieder (in 3 Min.) – oder geben Sie den Zugangscode ein (Datei
> kasmin-setup-code.php neben diesem Skript, per FTP); damit gibt es keine Grenze.

Das Fenster gleitet: Der nächste Test ist 5 Minuten nach dem ältesten der letzten 10 möglich, nicht erst nach 5 Minuten Pause.
Ein Beispiel: Tests um 14:30:00, :10, :20 … 14:31:30 (10 Tests) – der 11. um 14:32 wird bis 14:35:00 abgelehnt, dann ist
wieder einer möglich, der nächste um 14:35:10. Wer zehnmal hintereinander ein falsches Passwort tippt, wartet also höchstens ein
paar Minuten; ein Programm, das Passwörter durchprobiert, schafft 120 pro Stunde statt tausender pro Minute.

**Eine Adresse, und alle zusammen** (Prüfung vor 0.65). Eine IPv6-Adresse zählt nach ihrem Netz (`/64`, der Teil, den ein
Anbieter einem Anschluss gibt) – wer eines hat, kann 2^64 Adressen verwenden und bekäme sonst mit jeder 10 Tests. Und alle
Adressen zusammen haben höchstens **30 Tests innerhalb von 5 Minuten**, damit sich auch viele Adressen (ein Botnetz, ein
größeres IPv6-Netz) nicht aufsummieren:

```text
von                                      gezählt als              Grenze innerhalb von 5 Minuten
192.0.2.10                               192.0.2.10               10
2001:db8:1:2::1, 2001:db8:1:2:ffff::9    2001:db8:1:2::/64        10 zusammen
alle Adressen                            –                        30 zusammen
```

Wer die Grenze aller Adressen auslöst, sperrt die Tests ohne Code für ein paar Minuten – nicht die Installation: Mit dem
Zugangscode gibt es keine Grenze.

Wie gezählt wird: in der Datei `kasmin-setup-dbtests.php` neben dem Skript, wie die falschen Zugangscodes – eine PHP-Datei, die
im Browser nichts zeigt, mit einem kurzen Hash der Adresse (mit dem Zugangscode gesalzen; keine IP-Adresse im Klartext) und den
Zeiten der letzten 5 Minuten. Das Skript löscht sie nach der Installation mit sich selbst. Grenzen: Mit dem **Zugangscode** gibt
es keine Grenze (wer ihn hat, darf ohnehin installieren); Besuche hinter einer Adresse oder einem IPv6-Netz (ein Büro, eine
Schule) teilen sich die 10 Tests; wer die Datei per FTP löscht, setzt die Zählung zurück.

Warum: Der Code ist der einzige Schutz des Skripts. Mit ihm könnte eine fremde Person Kasmin in einen Ordner Ihres
Webspace entpacken, mit **ihrer eigenen** Datenbank – eine Installation, die sie steuert, unter der Adresse Ihrer
Organisation.

### Das Einmal-Token von /install

Zwischen dem Entpacken und dem Installieren gibt es die Konfiguration mit dem Datenbankzugang schon. Ohne Schutz könnte
jede Person, die in dieser Zeit die Adresse `/install` findet (Scanner suchen danach), die Organisation anlegen und sich
selbst zur ersten Administratorin oder zum ersten Administrator machen. Seit 0.46.2 braucht `/install` deshalb ein
**Einmal-Token**:

| Wie Kasmin entpackt wurde | Wo das Token steht |
|---|---|
| Setup-Skript im Browser | übergibt das Skript selbst an `/install` (seit 02f: in einer POST-Anfrage an `/install/handover`, nie in einer Adresse – also weder im Zugriffsprotokoll des Webservers noch im Verlauf des Browsers oder in einem Referer); auch `KASMIN_INSTALL_TOKEN` in der Datei `.env` des Ordners von Kasmin (FTP) |
| Setup-Skript auf der Kommandozeile | die letzte Zeile seiner Ausgabe; auch in `.env` |
| ZIP von Hand hochgeladen, ohne das Skript | Kasmin schreibt beim ersten Aufruf von `/install` eines in `storage/app/private/install-token.txt` – lesen Sie es über FTP oder den Dateimanager Ihres Hostings |
| Docker | das Protokoll des Containers: `docker logs kasmin` zeigt `Not installed yet: open https://…/install?token=…`; oder setzen Sie die Variable `KASMIN_INSTALL_TOKEN` selbst |

Ohne Token zeigt `/install` eine Seite, die erklärt, wo es steht, mit einem Feld zum Eintippen (Antwort `403`; seit 02f
wird auch das Feld per POST gesendet). Mit dem
richtigen Token öffnet sich das Formular; das Token gilt, bis die Installation fertig ist, danach ist `/install` für immer
geschlossen (es leitet nur noch auf die Startseite um), die Datei `install-token.txt` wird gelöscht und seit 0.47.1 die Zeile
`KASMIN_INSTALL_TOKEN` aus der `.env` entfernt (jede andere Zeile der Datei bleibt, wie sie ist; eine Installation von 0.46.2
bis 0.47.0 verliert sie mit ihrem nächsten Update). Für all das ist keine Shell nötig.

### Mailserver

Bei Kasmin melden Sie sich mit einem Link oder Code per Mail an – auch die erste Person mit Administrationsrechten, gleich nach
der Installation. Auf Webhosting braucht diese Mail den **Postausgangsserver (SMTP)** eines Postfachs; die Daten nennt Ihr
Hosting oder Mail-Anbieter (oft in der Hilfe für Mailprogramme). Deshalb fragt `/install` danach (optional
auch schon das Setup-Skript), **prüft ihn, bevor etwas installiert wird**, und speichert ihn als Mailkonto der
Installation – dasselbe wie unter *Verwaltung → E-Mail-Versand* ([Mail](mail.md#versand-mailkonto-und-absender)), das
Passwort verschlüsselt mit dem Schlüssel der Installation.

| Feld | Beispiel | Hinweis |
|---|---|---|
| Server (Host) | `smtp.example.org` | ein Hostname, ohne `https://` und ohne Port |
| Verschlüsselung | *TLS (SSL), meist Port 465* oder *STARTTLS, meist Port 587* | Kasmin sendet **nur verschlüsselt** und prüft das Zertifikat; eine unverschlüsselte Wahl gibt es nicht |
| Port | `465` | leer: 465 bei TLS, 587 bei STARTTLS |
| Benutzername | `lager@example.org` | oft die Mailadresse; leer, wenn der Server keine Anmeldung braucht |
| Passwort | | wird verschlüsselt gespeichert; nach einem Fehler erneut eingeben (das Formular behält es nie) |
| Absenderadresse | `lager@example.org` | viele Server senden nur mit der Adresse des Postfachs |
| Absendername | `Beispiel-Lager` | leer: der Name der Organisation |

**Die Prüfung.** Bei *Installieren* verbindet sich Kasmin mit dem Server (höchstens 10 Sekunden), meldet sich an und schickt
eine **Testmail an die Adresse der ersten Person mit Administrationsrechten**. Erst dann wird etwas installiert:

```text
/install ── Installieren ──▶ verbinden + verschlüsseln ──▶ anmelden ──▶ Testmail an die erste Admin-Person ──▶ installieren
                                    │                          │                 │                             „Die Testmail an
                                    ▼                          ▼                 ▼                              admin@… wurde verschickt."
                     „hat die Verbindung oder die Anmeldung    „hat die Testmail an admin@… abgelehnt:
                      nicht angenommen: 535 5.7.8 …"            550 5.7.1 Sender address rejected"
                                    └────────── das Formular kommt zurück: korrigieren und erneut versuchen ──────────┘
```

- Eine fehlgeschlagene Prüfung nennt den Schritt und die Antwort des Servers (z. B. *535 5.7.8 Authentication failed*:
  Benutzer oder Passwort falsch; *Connection could not be established*: Server, Port oder Verschlüsselung falsch, oder das
  Hosting sperrt den Port; *Sender address rejected*: die Adresse des Postfachs als Absender verwenden). Es wird nichts
  installiert, das Formular behält die Eingaben – außer dem Passwort.
- **Ohne Prüfung installieren** (ein Häkchen unter den Feldern): nur, wenn Sie sicher sind, dass die Daten stimmen, z. B. wenn
  der Server den Webserver nicht hereinlässt, für andere aber funktioniert. Die Seite nach der Installation warnt dann, dass
  die Anmeldemail womöglich nicht ankommt.
- **Jetzt keinen Mailserver:** Die zweite Wahl installiert ohne. Auf Webhosting geht die Anmeldemail dann nirgendwohin – die
  Seite nach der Installation sagt das; siehe *Danach* unten.
- **Direkter Versand** (ohne SMTP, an den Mailserver jeder Empfängerin und jedes Empfängers) ist eine Einstellung unter
  *E-Mail-Versand*, nicht des Installers: Er lässt sich nicht verlässlich prüfen – ob solche Mails ankommen oder im Spam landen,
  entscheiden die empfangenden Server, und viele Hoster sperren den Port –, und die Mails mit Anmeldelinks brauchen immer SMTP.

**Aus dem Setup-Skript.** Haben Sie den Mailserver in `kasmin-setup.php` eingetragen, hat es ihn schon geprüft (Anmeldung und
Testmail, vor dem Herunterladen) und als `KASMIN_MAIL_HOST`, `KASMIN_MAIL_PORT`, `KASMIN_MAIL_ENCRYPTION`,
`KASMIN_MAIL_USERNAME`, `KASMIN_MAIL_PASSWORD`, `KASMIN_MAIL_FROM_ADDRESS`, `KASMIN_MAIL_FROM_NAME` und `KASMIN_ADMIN_EMAIL`
in `.env` geschrieben. `/install` füllt seine Felder damit (das Passwort nur als *vorhanden*: Feld leer lassen, um es zu
verwenden), prüft noch einmal und entfernt die Zeilen nach der Installation aus `.env` – ab dann zählt nur die Datenbank. Ein
Passwort, das `.env` nicht halten kann (Zeilenumbrüche, `true`, `false`, `empty`, `null`, ein Wert in Anführungszeichen),
lehnt das Skript ab, mit dem Hinweis, den Mailserver stattdessen in `/install` einzutragen, wo jedes Zeichen möglich ist.

**Danach.** Nach der ersten Anmeldung ändert *Verwaltung → E-Mail-Versand* alles (auch IMAP, Grenzen, DKIM). Kann sich noch
niemand anmelden:

- *Kein Mailserver* wurde gewählt: Tragen Sie ihn per FTP in die Datei `.env` im Ordner von Kasmin ein – er gilt, solange in
  der Datenbank kein Mailkonto gespeichert ist:

  ```ini
  MAIL_MAILER=smtp
  MAIL_SCHEME=smtps
  MAIL_HOST=smtp.example.org
  MAIL_PORT=465
  MAIL_USERNAME=lager@example.org
  MAIL_PASSWORD="das Passwort"
  MAIL_FROM_ADDRESS=lager@example.org
  MAIL_FROM_NAME="Beispiel-Lager"
  ```

  Für STARTTLS auf Port 587: `MAIL_SCHEME=smtp` und `MAIL_PORT=587`. Fordern Sie dann den Anmeldelink erneut an und tragen Sie
  den Mailserver nach der Anmeldung unter *E-Mail-Versand* ein (die Zeilen in `.env` braucht es dann nicht mehr).
- Der Mailserver wurde *ohne Prüfung* gespeichert und ist falsch: siehe den nächsten Abschnitt.

<a id="ein-ohne-prüfung-gespeicherter-mailserver-ist-falsch"></a>
**Ein ohne Prüfung gespeicherter Mailserver ist falsch – der Ausweg.** Der Anmeldelink kommt nicht an, und niemand kann sich
anmelden, um ihn unter *E-Mail-Versand* zu korrigieren. Das gespeicherte Mailkonto zählt **vor** `.env`, Zeilen in `.env` allein
ändern also nichts. Drei Wege, vom kleinsten an:

1. **In der Datenbank korrigieren** – in der Datenbank-Verwaltung Ihres Hostings (meist **phpMyAdmin**; der Zugang steht im
   Kundenbereich des Hostings, mit dem Datenbank-Benutzer aus `.env`). Tabelle **`mail_accounts`** (nach der Installation eine
   Zeile):

   | Spalte | Wert |
   |---|---|
   | `smtp_host` | der Mailserver, z. B. `smtp.example.org` |
   | `smtp_port` | `465` (SSL/TLS) oder `587` (STARTTLS) |
   | `smtp_encryption` | `ssl` für 465, `tls` für 587 – sonst nichts |
   | `smtp_username` | der Benutzername des Postfachs, meist seine Adresse |

   Die Absenderadresse steht in der Tabelle **`sender_profiles`**, Spalte `from_address` (bei *Sender address rejected*: die
   Adresse des Postfachs). Fordern Sie danach auf der Anmeldeseite den Anmeldelink erneut an: Eine fehlgeschlagene Mail wird
   höchstens 5-mal versucht (nach 2, 4, 8 und 16 Minuten), und ihr Link kann bis dahin abgelaufen sein.
2. **Das Passwort ist falsch** (*535 Authentication failed*): Es ist **verschlüsselt** gespeichert (Spalte `smtp_password`, mit dem
   Schlüssel aus `.env`) und lässt sich in phpMyAdmin nicht eintippen. Löschen Sie zuerst die Zeile von `sender_profiles` und danach
   die von `mail_accounts` (in dieser Reihenfolge: ein Absender gehört zu einem Konto), tragen Sie die Zeilen in `.env` wie oben mit
   dem richtigen Passwort ein und fordern Sie den Anmeldelink erneut an. Kasmin verschickt dann mit `.env`; tragen Sie nach der
   Anmeldung den Mailserver unter *E-Mail-Versand* ein (mit seiner Prüfung) und entfernen Sie die Zeilen aus `.env`.
3. **Mit dem Setup-Skript neu installieren** – nur gleich nach der Installation, solange noch nichts gespeichert ist: Das Skript
   entpackt nur in einen **leeren** Ordner, und `/install` installiert nur in eine **leere** Datenbank. Löschen Sie per FTP alle
   Dateien im Ordner von Kasmin und alle Tabellen von Kasmin in seiner Datenbank (phpMyAdmin: die Tabellen auswählen → *Löschen*;
   in einer mit anderen Anwendungen geteilten Datenbank **nur die mit dem Präfix von Kasmin**, z. B. `kasmin_…` – nie die Tabellen
   der anderen, siehe [Datenbank](database.md)), laden Sie
   `kasmin-setup.php` erneut hoch und tragen Sie dort den Mailserver ein – das Skript prüft ihn (Anmeldung und Testmail), bevor es
   etwas herunterlädt.

```text
Anmeldelink kommt nicht an ──► Mailserver „ohne Prüfung“ gespeichert
   ├─ Server, Port, Verschlüsselung, Benutzer oder Absender falsch ──► phpMyAdmin: mail_accounts / sender_profiles ──► Link erneut anfordern
   ├─ Passwort falsch ──► sender_profiles, dann mail_accounts löschen ──► Zeilen in .env ──► Link erneut anfordern
   └─ noch nichts gespeichert ──► leerer Ordner + leere Datenbank ──► kasmin-setup.php erneut (prüft den Mailserver)
```

Mit einer Kommandozeile (z. B. im [Container](docker.md)) gibt `php artisan kasmin:login-link admin@example.org` einen
Anmeldelink ohne Mail aus, und der Mailserver wird nach der Anmeldung unter *E-Mail-Versand* korrigiert.

## Mit Docker

Das Image beruht auf Alpine Linux (derzeit 3.24) mit Apache und PHP 8.5 und ist so klein wie möglich; jeder Build
installiert alle verfügbaren Sicherheitsupdates. `bash` und `vim` sind für die Wartung enthalten (`docker exec -it <container> bash`).

Images: `ghcr.io/kasmin-org/kasmin:<version>` (und `latest` für die neueste Version; `<branch>` (für
Feature-Branches aus ihrem Pull-Request; `branch-<branch>`, wenn der Name des Branches auch ein Tag eines Release-Images ist,
z. B. `latest`) und `sha-<commit>` (Commits von `develop` und `main`) für Test-Builds). Alles lässt sich mit Umgebungsvariablen einstellen, auch das Zertifikat: siehe [Docker](docker.md).

## Auf der Kommandozeile

```sh
php kasmin-setup.php --target=/srv/kasmin --db-host=localhost --db-name=kasmin --db-user=kasmin --db-password=…
cd /srv/kasmin && php artisan kasmin:install
```

Der Zielordner muss leer sein oder darf noch nicht bestehen. Richten Sie die Domain auf ihn (seine `.htaccess` gibt jede
Anfrage an `public/` weiter) oder, bei nginx, auf seinen Unterordner `public/`
([warum](installation-problems.md#server-die-htaccess-nicht-beachten-nginx)). Auf der Kommandozeile ist kein Zugangscode
nötig: Wer sie ausführen kann, hat den Webspace ohnehin. `--db-host` nimmt auch einen Unix-Socket als Pfad
(`--db-host=/run/mysqld/mysqld.sock`; in `.env` als `DB_SOCKET` geschrieben). `--db-prefix` legt den
[Präfix der Tabellen](database.md) fest (`kasmin_`, wenn die Option fehlt, `--db-prefix=` für keinen); eine Datenbank mit
Tabellen wird trotzdem verwendet, mit einem Hinweis, der sie auflistet. `kasmin:install` listet sie ebenfalls auf und
bricht ab, wenn eine Tabelle, die es anlegen will, schon besteht.

`kasmin:install` fragt nach der [Vorlage](#vorlagen) (`--template=camp` oder `--template=club` ohne Frage; ein Skript ohne
Terminal bekommt das Lager), nach der [Buchhaltung](#buchhaltung) (`--accounting`, `--budgets`, `--cost-centers`, `--funds` mit
`yes` oder `no` ohne Fragen), nach dem [Mailserver](#mailserver) (`--smtp-host`, `--smtp-port`, `--smtp-encryption=ssl|tls`,
`--smtp-username`, `--smtp-password`, `--mail-from`, `--mail-from-name`; geprüft wie in `/install` – eine fehlgeschlagene
Prüfung hält ein Skript an und bietet im Terminal an, die Daten zu korrigieren, sie ohne Prüfung zu speichern oder ohne
weiterzumachen; `--skip-mail-test` speichert sie ungeprüft, `--no-mail` installiert ohne Mailserver; ein Skript ohne Terminal
und ohne `--smtp-host` installiert ohne, mit einer Warnung), zeigt den Haftungsausschluss und fragt nach der Bestätigung; `--accept-disclaimer` bestätigt
ihn ohne Frage (für Skripte). Ein Skript ohne Terminal, das die Option nicht mitgibt, installiert trotzdem, und eine
Administratorin oder ein Administrator bestätigt den Haftungsausschluss auf der Systemseite (*Über Kasmin*).

Das Setup-Skript nimmt den Mailserver mit denselben Optionen und `--admin-email` (die Adresse der Testmail) und schreibt ihn
für `/install` und `kasmin:install` in `.env` (beide übernehmen ihn von dort).

`php kasmin-setup.php --list` zeigt die Versionen, `--list-branches` die Entwicklungs-Builds (derzeit keine),
`--release=v0.1.0` oder `--branch=<branch>` wählt eine aus, `--source=file.zip` installiert ein lokales Paket (das verwenden die CI-Tests). Ein
lokales Paket braucht seine Prüfsumme: die Datei `file.zip.sha256` daneben oder `--sha256=` mit einer Datei, einer
`https://`-Adresse oder der Prüfsumme selbst (64 Hexadezimalzeichen) – ohne sie lehnt das Skript es ab. Die Ausgabe endet
mit der Adresse von `/install` samt [Einmal-Token](#das-einmal-token-von-install); `kasmin:install` auf der Kommandozeile
braucht kein Token.

### Die Signatur des Pakets

Die Releases von Kasmin sind signiert (minisign, Ed25519), und im Setup-Skript steckt der öffentliche Schlüssel des Projekts.
Sobald es einen hat, prüft es nach der Prüfsumme die Signatur (`kasmin-v1.2.0.zip.minisig`): Ein Paket, das nach dem
Signieren verändert wurde, die Signatur einer anderen Version oder eine Signatur mit einem unbekannten Schlüssel werden mit
*Signatur ungültig – …* abgelehnt, und es wird nichts installiert. Die Prüfsumme findet einen beschädigten Download; die
Signatur stellt sicher, dass das Paket unverändert vom Kasmin-Projekt stammt, auch wenn jemand Dateien eines Releases auf
GitHub ausgetauscht hat. Mehr: [Kasmin aktualisieren → Signatur der Pakete](upgrading.md#signatur-der-pakete).

- Die Prüfung braucht die PHP-Erweiterung **sodium** (seit PHP 7.2 Teil jedes PHP; manche Hostings schalten sie ab). Die
  Liste der Voraussetzungen des Skripts nennt sie; ohne sie wird nichts installiert – bitten Sie Ihr Hosting, sie
  einzuschalten.
- **Ältere Versionen** wurden veröffentlicht, bevor die Releases signiert wurden. Das Formular markiert sie mit *nicht
  signiert* und installiert eine davon nur, wenn Sie *Eine Version ohne Signatur trotzdem installieren* ankreuzen; auf der
  Kommandozeile `--allow-unsigned`. Ein neueres stabiles Release ohne Signatur wird nie installiert – seine Signatur könnte
  entfernt worden sein.
- **Entwicklungs-Builds und Vorabversionen sind nicht signiert** (97B, ab 0.65): Nur stabile Releases (`v1.2.0`, von `main`)
  sind es. Ein Entwicklungs-Build (*Entwicklungsmodus*, `--branch=<branch>`; seit dem Test-Review im Dezember 2026 wird keiner
  veröffentlicht, davor `dev-develop`) und Vorabversionen (`v1.3.0-rc.1`) sind für Tests; das Skript installiert einen
  Entwicklungs-Build nur mit demselben Kästchen oder `--allow-unsigned`, nach einer Warnung – nur mit der Prüfsumme geprüft. Vorabversionen stehen gar nicht in seiner Liste (nur Tags `vX.Y.Z`, auch wenn einem
  Release auf GitHub die Markierung als Vorabversion fehlt); zum Testen laden Sie ZIP und `.sha256` herunter und installieren
  sie als lokales Paket mit `--source=… --allow-unsigned`. Warum: Sie enthalten Code, den noch kein Pull Request auf `main` getestet hat, und eine Signatur würde
  für ihn bürgen wie für ein Release. Verwenden Sie sie nie für die Daten Ihrer Organisation.

  ```text
  gewählte Version          signiert  ohne Kästchen / --allow-unsigned          mit
  v1.2.0 (stabil)           ja        nach Prüfung der Signatur installiert     ebenso (die Signatur wird weiter geprüft)
  dev-<branch>              nein      abgelehnt: „Das Paket hat keine Signatur“ installiert, Warnung, nur Prüfsumme
  v1.3.0-rc.1               nein      nicht in der Liste („Release not found“)  nur als lokales Paket (--source)
  ```

- **Ein lokales Paket** (`--source=file.zip`) braucht ebenfalls seine Signatur: die Datei `file.zip.minisig` daneben oder
  `--signature=` mit einer Datei oder einer `https://`-Adresse. Die Signatur muss das Paket mit dem Namen nennen, den es hat:
  Behalten Sie den Namen des Downloads (`kasmin-v1.2.0.zip`) – ab 0.64.1 wird ein umbenanntes Paket mit *the signature belongs
  to another package* abgelehnt, damit das signierte Paket einer älteren Version nicht als neuere durchgeht. Ein selbst
  gebautes Paket hat keine: `--allow-unsigned` installiert es mit einer Warnung (das macht die CI).
- Ein Setup-Skript von vor dem ersten signierten Release hat keinen Schlüssel und prüft nur die Prüfsumme. Laden Sie das
  aktuelle Skript herunter (Schritt 3), um die Prüfung zu haben.

### Das Setup-Skript prüfen (optional)

Im Setup-Skript steckt der öffentliche Schlüssel, mit dem es das Paket prüft – es ist der Vertrauensanker der Installation. Ab
0.65 hängt an jedem stabilen Release auf GitHub das Skript dieser Version, **signiert** wie das Paket: `kasmin-setup.php` und
`kasmin-setup.php.minisig` (101B). Wer eine Kommandozeile hat, kann es **vor dem Hochladen** prüfen, mit
[minisign](https://jedisct1.github.io/minisign/) und dem öffentlichen Schlüssel des Projekts aus
[Signing releases](../../development/signing.md#the-set-up-script-is-signed-too-101b-since-065):

```sh
# beide Dateien aus demselben Release, z. B. v1.2.0, in einem Ordner
minisign -Vm kasmin-setup.php -P <öffentlicher Schlüssel des Projekts>
# Signature and comment signature verified
# Trusted comment: timestamp:1767711627 file:kasmin-setup.php tag:v1.2.0
```

Laden Sie es nur hoch, wenn minisign *verified* meldet und der Trusted Comment `file:kasmin-setup.php` und das Release nennt,
das Sie heruntergeladen haben. Wogegen das schützt: ein Skript, das auf dem Weg zu Ihnen oder auf einer Website, die es
anbietet, verändert wurde – ein solches Skript könnte einen fremden Schlüssel enthalten und dann dessen Paket annehmen.

**Die Prüfung ist optional.** Ohne Kommandozeile (die meisten Kundinnen und Kunden eines Webhostings) lassen Sie sie weg: Laden
Sie das Skript über HTTPS aus dem Release auf GitHub (oder aus dem Repository) – es prüft das **Paket** in jedem Fall mit seinem
eingebauten Schlüssel. Die Seite des Skripts zeigt nichts über seine eigene Signatur; ein Skript kann sich nicht selbst prüfen.

Upgrades: siehe [upgrading.md](upgrading.md).

## Vorlagen

Kasmin ist eine Vereinsverwaltung mit Schwerpunkt Veranstaltungen; Kinder- und Jugendlager sind seine Stärke. Der Installer
fragt, wofür die Standardinhalte gemacht sind:

| | Kinder- und Jugendlager | Verein ohne Kinder |
|---|---|---|
| Kinder und Erziehungsberechtigte | an | **aus** ([Schalter](families.md#schalter-kinder-und-erziehungsberechtigte-verwenden)) |
| Personenformulare | *Sicherheitsblatt* (für alle bis 16, von den Erziehungsberechtigten ausgefüllt) und *Allgemeine Angaben* | *Notfallkontakt und Gesundheit* (für Erwachsene, von der Person selbst ausgefüllt, jährlich bestätigt) |
| Stammdatenfelder | – | *Mitgliedsnummer* (`M-0001`, mit der ersten unbefristeten Mitgliedschaft, im Portal sichtbar) und *Eintrittsdatum* |
| Mitgliedsarten | Kind (außerordentliches Mitglied), Nachwuchs-Betreuung, Ordentliches Mitglied (Team, Vorstand), Ehemaliges Mitglied | Ordentliches Mitglied, Unterstützendes Mitglied, Ehrenmitglied, Ehemaliges Mitglied |
| Veranstaltungsarten | Lager mit den Rollen Kind, Nachwuchs-Betreuung und Team und gestaffeltem Geschwisterrabatt; Ehemaligen-/Team-Veranstaltung; Treffen gratis | Veranstaltung mit Anmeldung (Rollen *Teilnahme* und *Team*, Preis); Treffen gratis; Generalversammlung (Rolle *Mitglied*) |
| Automationen (alle ausgeschaltet) | alle Standard-Automationen | ohne *Saison starten* und *Hinweis: Kind wird 14*; die Erinnerungen gelten *Notfallkontakt und Gesundheit*, die Informationen vor der Veranstaltung gehen an die Person |
| Rollen der Verwaltung | … *Lagerleitung*, *Betreuung* … | dieselben Rechte, genannt *Veranstaltungsleitung* und *Team* |
| Mailvorlagen, Kontenplan, Registrierungsformular | dieselben | dieselben |

Mit *Keine Standardinhalte* setzt die Vorlage nur den Schalter für Kinder. Die Demo-Daten bleiben ein Lager.

**Beides lässt sich später ändern** – die Vorlage ist kein Modus, alles, was sie anlegt, ist eine normale Einstellung oder
ein normaler Datensatz:

- *Vom Lager zum Verein:* *Administration → Globale Einstellungen → Kinder und Erziehungsberechtigte verwenden* aus (nur,
  solange niemand eine laufende erziehungsberechtigte Person hat); unter *Formulare* das Sicherheitsblatt auf *Für:
  Erwachsene* (oder alle) stellen und *Gilt bis zum Alter* leeren, oder ein neues Formular anlegen; die nötigen
  Stammdatenfelder anlegen (*Personen → Stammdatenfelder*); die Automationen für Kinder ausschalten; Veranstaltungsarten und
  Mitgliedsarten lassen sich umbenennen oder löschen.
- *Vom Verein zum Lager:* Kinder und Erziehungsberechtigte einschalten (geht immer); ein Formular *Für: Kinder* anlegen
  (z. B. ein Sicherheitsblatt, als Datei aus einer anderen Installation importiert, siehe
  [Formulare](forms.md#export-und-import)); den Veranstaltungsarten die Rollen *Kind* und *Nachwuchs-Betreuung* und den
  Geschwisterrabatt hinzufügen.

Die Vorlage wird mit der Installation gespeichert (`installed_template`, `KASMIN_TEMPLATE` in einem [Container](docker.md)).

## Buchhaltung

Die Installer fragen, ob Kasmin die Bücher führt und was von der Buchhaltung verwendet wird:

| Frage | Standard | Aus bedeutet | Später |
|---|---|---|---|
| **Buchhaltung verwenden?** | ja | Kasmin stellt nur Rechnungen: Rechnungen, Zahlungen, Rückzahlungen; keine Perioden, Buchungen, Auslagen, Berichte ([Details](accounting.md#buchhaltung-verwenden--oder-nur-rechnungen)) | *Buchhaltung → Einstellungen → Buchhaltungseinstellungen* |
| **Budgets** (nur mit Buchhaltung) | aus | kein Budget-Dialog, kein Bericht *Budget (Plan und Ist)*, keine Budget-Spalten ([Details](accounting.md#budgets-verwenden)) | *Administration → Globale Einstellungen* |
| **Kostenstellen** (nur mit Buchhaltung) | aus | alles wird auf die Standard-Kostenstelle gebucht, das Feld ist ausgeblendet ([Details](accounting.md#kostenstellen)) | *Administration → Globale Einstellungen* |
| **Fonds** (nur mit Kostenstellen) | aus | alle Ergebnisse gehen in den Allgemeinen Fonds ([Details](accounting.md#fonds)) | *Administration → Globale Einstellungen* |

```text
 Buchhaltung verwenden? ── nein ──► nur Rechnungen (Budgets, Kostenstellen und Fonds bleiben aus)
        │ ja
        ▼
 [ ] Budgets   [ ] Kostenstellen   [ ] Fonds  (Fonds brauchen Kostenstellen)
```

Ohne Buchhaltung zählen die drei Häkchen nicht, egal was angekreuzt ist. Fonds ohne Kostenstellen werden mit einer klaren Meldung
abgelehnt, es wird nichts installiert. Nichts davon ist endgültig – jede Antwort ist eine normale Einstellung:

- Die Buchhaltung lässt sich jederzeit einschalten; **ausschalten** nur, solange nichts gebucht ist.
- Budgets lassen sich jederzeit ein- und ausschalten; eingegebene Budgets bleiben gespeichert, solange sie aus sind.
- Kostenstellen lassen sich nur mit einer Kostenstelle, die ihr Ergebnis trägt, und ohne Fonds ausschalten; Fonds nur mit dem
  Allgemeinen Fonds allein.

Auf der Kommandozeile kommen dieselben Fragen (`yes`/`no`); die Optionen beantworten sie für Skripte:

```sh
php artisan kasmin:install --organisation="Beispiellager" --locale=de --template=camp \
    --accounting=yes --budgets=yes --cost-centers=yes --funds=no --admin-name="Alex Beispiel" --admin-email=admin@example.org
```

Ein Skript **ohne Terminal**, das sie weglässt, bekommt die Standards – Buchhaltung ein, Budgets, Kostenstellen und Fonds aus –, so wie
Kasmin bisher installiert wurde. In einem [Container](docker.md) beantworten die Variablen `KASMIN_ACCOUNTING`, `KASMIN_BUDGETS`,
`KASMIN_COST_CENTERS` und `KASMIN_FUNDS` (`true`/`false`) die Fragen.

## Haftungsausschluss

> Kasmin ist freie Software unter der GNU Affero General Public License v3.0 (AGPL-3.0): Alle dürfen Kasmin nach den
> Bedingungen dieser Lizenz verwenden, ändern und weitergeben. Kasmin wird so bereitgestellt, wie es ist, ohne jede
> Gewährleistung (Abschnitte 15 und 16 der AGPL). Es besteht kein Anspruch auf Support, Ersatz, Schadenersatz,
> Gewährleistung oder Garantie – weder gegenüber den Entwickler:innen noch gegenüber allen, die an Kasmin mitwirken. Die
> Nutzung erfolgt auf eigene Gefahr, auch bei Datenverlust. Regelmäßige Backups, die außerhalb des Servers aufbewahrt
> werden, und die sichere Aufbewahrung des Schlüssels der Installation sind Sache der Betreiber:innen. Was gesetzlich
> nicht ausgeschlossen werden kann (z. B. die Haftung für Vorsatz oder grobe Fahrlässigkeit), bleibt unberührt.

Wo er steht: hier, im [README](https://github.com/kasmin-org/kasmin#disclaimer), im Einrichtungsskript, im Web-Installer
(vor dem Installieren bestätigt; die Bestätigung wird mit der Installation gespeichert) und in der Verwaltung unter
*Administration → System → Systemstatus → Über Kasmin*, wo auch steht, wer ihn wann bestätigt hat (siehe
[System](system.md#über-kasmin-und-der-haftungsausschluss)). Die Lizenz schließt Gewährleistung und Haftung schon aus,
soweit das Gesetz es erlaubt; dieser Text sagt es noch einmal deutlich. Er ist keine Rechtsberatung – wer Sicherheit
braucht, lässt ihn juristisch prüfen.

Was der Betrieb von Kasmin praktisch bedeutet: das [Backup außerhalb des Servers](upgrading.md#eine-kopie-außerhalb-des-servers)
einrichten, [den Schlüssel sichern](system.md#schlüssel-sichern), PHP und Kasmin aktuell halten und einmal eine
Wiederherstellung ausprobieren.
