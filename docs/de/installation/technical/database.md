# Datenbank: eine eigene oder eine geteilte

> **Kurz:** Kasmin läuft am besten in einer **eigenen Datenbank**. Dank des **Präfix der Tabellen** läuft es
> aber auch in einer Datenbank, die es mit anderen Anwendungen teilt – etwa der einzigen Datenbank eines günstigen
> Webhosting-Pakets, neben einem WordPress oder einem Forum. Kasmin fasst dann nur seine eigenen Tabellen an: Installation,
> Updates, Sicherungen und Wiederherstellungen lassen die anderen Tabellen in Ruhe.

## Eigene oder geteilte Datenbank

```text
eigene Datenbank (empfohlen)                  geteilte Datenbank (unterstützt)
──────────────────────────────────────        ──────────────────────────────────────────────
Datenbank „kasmin“                            Datenbank „web123_db1“
├─ kasmin_people                              ├─ kasmin_people          ┐
├─ kasmin_invoices                            ├─ kasmin_invoices        │ Kasmin (Präfix kasmin_)
├─ kasmin_migrations                          ├─ kasmin_migrations      ┘
└─ …                                          ├─ wp_posts               ┐
                                              ├─ wp_users               │ eine andere Anwendung
                                              └─ …                      ┘ (hier WordPress, Präfix wp_)
```

**Warum eine eigene Datenbank besser ist:**

- **Rechte.** Der Datenbank-Benutzer von Kasmin kann nur lesen, was Kasmin gehört. In einer geteilten Datenbank kann jede
  Anwendung die Tabellen der anderen lesen und ändern – eine Sicherheitslücke in einer davon erreicht die Daten der Kinder
  und Erziehungsberechtigten in Kasmin, und umgekehrt.
- **Sicherungen und Wiederherstellungen des Hosters** umfassen die ganze Datenbank: Wer beim Hoster die Datenbank vom
  letzten Dienstag zurückholt, setzt auch die andere Anwendung zurück.
- **Größe und Last.** Hoster begrenzen eine Datenbank in Größe und Verbindungen; zwei Anwendungen teilen sich die Grenze.
- **Übersicht.** Wer in die Datenbank schaut (phpMyAdmin), sieht nur Kasmin.

**Warum eine geteilte Datenbank trotzdem unterstützt wird:** Viele kleine Webhosting-Pakete bieten **nur eine Datenbank**
oder wenige, und ein Verein kann sich nicht immer mehr leisten. Auch dort soll Kasmin laufen – ohne Shell und ohne zweites
Paket.

Die meisten Hoster legen im Kundenmenü in einer Minute weitere Datenbanken an (bei all-inkl.com: *KAS → Datenbanken → Neue
Datenbank*; sonst *Datenbanken* oder *MySQL*). Schauen Sie dort zuerst nach – ist noch Platz für eine, nehmen Sie sie.

## Der Präfix der Tabellen

Der **Präfix** ist ein kurzer Text vor dem Namen jeder Tabelle von Kasmin: Mit dem Präfix `kasmin_` heißt die Tabelle der
Personen `kasmin_people`, die der Rechnungen `kasmin_invoices`. Ohne Präfix heißen sie `people` und `invoices`.

Eine neue Installation schlägt `kasmin_` vor; im Setup-Skript und in `/install` lässt er sich ändern oder leeren. Er steht
als Zeile `DB_PREFIX=kasmin_` in der `.env`; ohne diese Zeile gibt es keinen Präfix.

**Regeln für einen Präfix:** Kleinbuchstaben `a`–`z`, Ziffern und `_`, höchstens 20 Zeichen, nicht mit einer Ziffer am
Anfang (`kasmin_`, `k2_`, `lager_`). Ein leerer Präfix heißt: kein Präfix. Ein Präfix, der mit `_` endet, liest sich am
besten. Großbuchstaben werden abgelehnt: MariaDB und MySQL unter Linux unterscheiden `Kasmin_` und `kasmin_`, unter
Windows nicht – eine Sicherung ließe sich dann auf dem anderen System nicht wiederherstellen.

**Vor der Installation festlegen und danach nicht mehr ändern** – Kasmin fände seine Tabellen nicht mehr.

**Wo er festgelegt wird:**

- **Setup-Skript** (`kasmin-setup.php`): das Feld *Präfix der Tabellen* im Formular, `kasmin_` ist eingetragen; auf der
  Kommandozeile `--db-prefix=kasmin_` (Standard, wenn die Option fehlt) oder `--db-prefix=` für keinen. Das Skript schreibt
  ihn als `DB_PREFIX` in die `.env`.
- **Installationsassistent `/install`:** zeigt den Präfix aus der `.env` (dort nicht änderbar). Nur wo niemand `DB_PREFIX`
  gesetzt hat – eine von Hand geschriebene `.env` –, schlägt er `kasmin_` in einem eigenen Feld vor und schreibt den
  gewählten Präfix in die `.env`, bevor er die erste Tabelle anlegt.
- **Docker:** die Variable `DB_PREFIX` des Containers (die Beispiel-`compose.yaml` setzt `kasmin_`); siehe
  [Docker](../docker.md#container-immer-aus-der-umgebung-gelesen).
- **Von Hand:** die Zeile `DB_PREFIX=kasmin_` in der `.env`, vor der Installation.

SQLite (das Docker-Image ohne Datenbankserver und die Tests) verwendet nie einen Präfix: Seine Datenbank ist eine Datei, die
Kasmin allein gehört. `DB_PREFIX` gilt nur für MariaDB und MySQL. In die Datei schreibt immer nur eine Anfrage; eine zweite
wartet bis zu zehn Sekunden, bis sie an der Reihe ist, danach scheitert sie mit *database is locked* – arbeiten mehr als ein
paar Personen gleichzeitig, verwenden Sie MariaDB oder MySQL.

**Mehrere Installationen in einer Datenbank.** Jede Installation bekommt einen eigenen Präfix – etwa `kasmin_` für die
echte und `test_` für eine Test-Installation. `kasmin_` neben `kasmin_test_` funktioniert (Kasmin erkennt seine Tabellen an
Präfix *und* Name, siehe unten), zwei ganz verschiedene Präfixe sind aber übersichtlicher.

## Woran Kasmin seine Tabellen erkennt

Kasmin kennt jede Tabelle, die es anlegt: Die Namen stammen aus seinen Migrationen (auch von Tabellen, die spätere
Versionen umbenannt oder gelöscht haben). Eine Tabelle gehört zur Installation, wenn ihr Name **der Präfix gefolgt von einem
dieser Namen** ist:

```text
Präfix kasmin_                        kein Präfix
─────────────────────────────────     ─────────────────────────────────────────
kasmin_people        Kasmin            people           Kasmin
kasmin_migrations    Kasmin            migrations       Kasmin
kasmin_wp_notes      nicht Kasmin      wp_posts         nicht Kasmin
kasmin_two_people    nicht Kasmin      kasmin_people    nicht Kasmin (eine andere Installation)
wp_posts             nicht Kasmin      notes            nicht Kasmin
```

Alles andere ist eine **fremde Tabelle**. Kasmin liest sie nicht, ändert sie nicht und löscht sie nicht:

| Wo | Was Kasmin nur mit seinen eigenen Tabellen macht |
|---|---|
| Installation | legt sie an; fremde Tabellen werden vorher aufgelistet (siehe unten) |
| Updates | Migrationen ändern nur die Tabellen von Kasmin |
| Sicherungen | nur die Tabellen von Kasmin kommen in die Sicherung |
| Wiederherstellen | nur die Tabellen von Kasmin werden gelöscht und neu angelegt |
| Systemstatus | zählt die Tabellen von Kasmin; die Prüfung der Speicher-Engine (InnoDB) und ihr Knopf *Umstellen* sehen nur sie an |
| Doppelte Einträge zusammenführen | sucht Verweise auf eine Person nur in den Tabellen von Kasmin |

## Sicherungen und Wiederherstellen in einer geteilten Datenbank

**Sicherungen** enthalten nur die Tabellen der Installation – nicht die Tabellen der anderen Anwendungen samt deren
Benutzerkonten und Passwörtern. Eine Sicherung beginnt mit der Zeile `-- Table prefix: kasmin_` (oder `(none)`).

**Wiederherstellen** ersetzt nur die Tabellen der Installation:

1. Kasmin prüft die Datei (vollständig, gleiche Art von Datenbank, nur Anweisungen, aus denen seine Sicherungen bestehen,
   erstellt mit Version 0.66 oder neuer – eine ältere Sicherung lässt sich nur mit der Version wiederherstellen, die sie
   erstellt hat, siehe [Aktualisieren](../upgrading.md#von-einer-version-vor-066-neu-installieren)).
2. Es sucht in der Sicherung die Tabelle der Migrationen **mit dem eigenen Präfix**. Eine Sicherung einer Installation mit
   anderem Präfix wird abgelehnt: *Diese Sicherung gehört zu einer Installation mit einem anderen Präfix der Tabellen
   (lager_) als diese (kasmin_) … Es wurde nichts geändert.*
   Eine Tabelle von Kasmin in der Sicherung mit einem **Fremdschlüssel auf eine Tabelle, die nicht zu Kasmin gehört** (z. B.
   `REFERENCES wp_users` oder eine Tabelle einer anderen Datenbank), wird ebenfalls abgelehnt:
   Kasmin schreibt so etwas nie, und eine präparierte Sicherung könnte sonst die andere Anwendung an Kasmin binden – sie
   könnte ihre eigenen Zeilen nicht mehr löschen, solange Zeilen von Kasmin auf sie verweisen. *Die Tabelle kasmin_people
   dieser Sicherung verweist auf die Tabelle wp_users, die keine Tabelle von Kasmin in dieser Installation ist
   (Fremdschlüssel) … Es wurde nichts geändert.*
3. Es speichert den aktuellen Stand als Sicherung (`before-restore`), löscht **seine eigenen** Tabellen – auch die, die die
   Sicherung nicht kennt – und führt die Anweisungen der Sicherung aus.
4. Eine Sicherung mit **fremden Tabellen** wird als Ganzes abgelehnt – geprüft mit Schritt 1, bevor sich etwas ändert.
   Kasmin schreibt so etwas nie, jemand kann es aber von Hand oder mit den Werkzeugen der Datenbank zusammenstellen. Nur den
   Teil von Kasmin wiederherzustellen, ließe die beiden Anwendungen ohne ein Wort auf verschiedenen Ständen; die Tabellen der
   anderen Anwendung zurückzuholen, setzte auch sie zurück – Kasmin tut daher keines von beiden: *Diese Sicherung enthält auch
   2 Tabellen, die nicht zu Kasmin in dieser Installation gehören: wp_posts, wp_users. … Entfernen Sie diese Tabellen von Hand
   aus der Sicherung … oder spielen Sie sie mit den Werkzeugen der Datenbank in eine eigene Datenbank ein. Es wurde nichts
   geändert.*

**Beispiel.** Ein Verein nutzt die einzige Datenbank seines Webhosting-Pakets `web123_db1` für seine Website
(WordPress, Präfix `wp_`) und für Kasmin (Präfix `kasmin_`). In der Nacht auf Dienstag schreibt Kasmin seine tägliche
Sicherung: 105 Tabellen `kasmin_…`, keine Tabelle `wp_…`. Am Dienstag löscht eine Helferin versehentlich eine
Veranstaltung; eine Person mit Administrationsrechten stellt die Sicherung im Browser wieder her. Die 105 Tabellen von
Kasmin sind wieder auf dem Stand der Nacht; der Blogbeitrag, den die Website am Dienstagmorgen veröffentlicht hat, ist noch
da, weil die Tabellen `wp_…` nicht angefasst wurden.

**Ohne Kasmin** (`mysql` oder phpMyAdmin): Eine Sicherung enthält `DROP TABLE IF EXISTS` und `CREATE TABLE` nur für
die Tabellen von Kasmin, ihr Import lässt die anderen Tabellen also ebenfalls in Ruhe. Eine Tabelle von Kasmin, die eine
neuere Version hinzugefügt hat und die die Sicherung nicht kennt, bleibt dabei aber stehen – das Wiederherstellen im Browser
entfernt sie.

## Vor der Installation: Tabellen, die schon da sind

Kasmin installiert in eine Datenbank, die **keine Tabelle seiner Migrationen mit seinem Präfix** hat (`kasmin_migrations`).
Andere Tabellen halten es nicht auf: So eine Datenbank gilt als leer. Bevor etwas angelegt wird, sagen das Setup-Skript und
`/install` aber, was sie gefunden haben:

- **Tabellen anderer Anwendungen** – aufgelistet (die ersten 15 Namen) mit dem, was geschieht: mit Präfix *Kasmin legt
  seine eigenen Tabellen mit dem Präfix kasmin_ an und lässt diese unverändert*; ohne Präfix der Rat, einen zu verwenden,
  weil die Tabellen von Kasmin sonst einfache Namen bekommen (`people`, `settings` …), die sich schwer von denen der anderen
  Anwendung unterscheiden lassen.
- **Tabellen, die Kasmin gleich anlegen will** (etwa `kasmin_people` ohne `kasmin_migrations`, übrig von einer
  abgebrochenen Installation, oder `sessions` einer anderen Anwendung ohne Präfix): Die Installation würde bei der ersten
  davon abbrechen. `/install` und `php artisan kasmin:install` starten dann nicht und nennen sie; wählen Sie einen anderen
  Präfix oder löschen Sie diese Tabellen in der Datenbank-Verwaltung Ihres Hostings. Das Setup-Skript nennt sie in seinem
  Hinweis.
- **Eine andere Installation von Kasmin** mit anderem Präfix: wird genannt und bleibt unberührt. Ist das die Installation,
  die Sie verwenden wollen – meist weil `DB_PREFIX` später geändert oder ergänzt wurde, z. B. mit der
  Beispiel-`compose.yaml` –, installieren Sie nicht: Setzen Sie `DB_PREFIX` auf ihren Präfix (für keinen die
  Zeile entfernen). Der Docker-Container installiert in diesem Fall nicht von selbst (ebenso wenig mit einer Tabelle im
  Weg), auch nicht mit `KASMIN_ORGANISATION` und `KASMIN_ADMIN_EMAIL`: Er schreibt den Hinweis und die Adresse von
  `/install` in sein Protokoll.

Das Setup-Skript zeigt seinen Hinweis einmal im Formular: Geben Sie das Passwort der Datenbank erneut ein und klicken Sie
ein zweites Mal auf *Herunterladen, prüfen und entpacken*, um fortzufahren (oder ändern Sie zuerst den Präfix). Auf der
Kommandozeile gibt es den Hinweis aus und macht weiter.

## Grenzen

- **Der Präfix lässt sich später nicht ändern.** Kasmin bietet keine Funktion, die Tabellen einer Installation umzubenennen,
  und eine Sicherung lässt sich nur in einer Installation mit demselben Präfix wiederherstellen. Um eine Installation auf
  einen anderen Präfix umzuziehen, benennt eine Fachperson bei angehaltenem Kasmin jede Tabelle in der Datenbank um
  (`RENAME TABLE people TO kasmin_people, …`) und setzt dann `DB_PREFIX` in der `.env` – nicht unterstützt und im normalen
  Betrieb nicht nötig.
- **Eine geteilte Datenbank ist keine Trennung.** Der Datenbank-Benutzer kann jede Tabelle der Datenbank lesen – auch die
  von Kasmin. Wählen Sie Anwendungen, denen Sie vertrauen, halten Sie alle aktuell und nehmen Sie eine eigene Datenbank, wo
  der Hoster es zulässt.
- **Die Grenzen des Hosters gelten für beide** (Größe, Verbindungen, Abfragen pro Stunde).
- **Namen, die Kasmin einmal verwendet hat, gelten ohne Präfix als seine eigenen:** In einer geteilten Datenbank ohne Präfix
  würde eine Tabelle einer anderen Anwendung mit so einem Namen (etwa `users`, `sessions`, `jobs`, `cache`) für eine von
  Kasmin gehalten. Ein Grund mehr für den Präfix in einer geteilten Datenbank.
- **Namen von Indizes.** MariaDB und MySQL erlauben Namen mit höchstens 64 Zeichen. Mit Präfix wären einige der erzeugten
  Indexnamen von Kasmin länger; sie werden auf 55 Zeichen plus eine kurze Prüfsumme gekürzt. Ohne Präfix bleiben alle Namen,
  wie sie waren.

## Beispiel: Kasmin neben einer Website in einer Datenbank

Das Hosting-Paket bietet eine Datenbank `web123_db1`; die Website nutzt sie mit dem Präfix `wp_`.

1. `kasmin-setup.php` in den leeren Ordner der (Sub-)Domain für Kasmin hochladen und aufrufen.
2. Datenbank: Host `localhost`, Name `web123_db1`, Benutzer und Passwort dieser Datenbank; **Präfix der Tabellen:**
   `kasmin_` (eingetragen).
3. *Herunterladen, prüfen und entpacken.* Das Skript antwortet mit seinem Hinweis: *Die Datenbank enthält schon 12 Tabellen
   anderer Anwendungen: wp_commentmeta, wp_comments, … Kasmin legt seine Tabellen mit dem Präfix kasmin_ an und lässt diese
   unverändert – auch beim Sichern und Wiederherstellen.* Passwort erneut eingeben und noch einmal klicken.
4. `/install` öffnet sich und zeigt dasselbe im Kasten *Datenbank* (Präfix `kasmin_`, aus der `.env`); wie gewohnt
   installieren.

Danach zeigt phpMyAdmin beide Anwendungen in einer Liste, nach Namen sortiert: `kasmin_…` und `wp_…`.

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

SQLite (Tests, kleine Probeinstallationen) hat keine Speicher-Engines; die Prüfungen entfallen dort.
