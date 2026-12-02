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
> - **`memory_limit` 128 MB** – **256 MB empfohlen** (Platz für große PDFs wie die Lagermappe; jeder andere schwere Vorgang
>   passt in 128 MB, automatisch getestet)
> - **`max_execution_time` 30 Sekunden** – lange Aufgaben (Importe, Nummern, die Mail-Warteschlange) arbeiten in Blöcken zu
>   20 Sekunden
> - **MariaDB 10.11 oder MySQL 8.4** oder neuer mit **InnoDB** (der Standard beider; die Installer lehnen einen älteren
>   Server und einen Server ohne InnoDB ab – [warum](hosting.md#datenbank-versionen-seit-0462))
> - ein **Cronjob – Pflicht**: alle 5 Minuten (jede Minute ist schneller), als Befehl oder als Webadresse
> - **JavaScript** im Browser für die Verwaltung (das Portal und die öffentlichen Formulare funktionieren ohne)
>
> Warum, mit gemessenen Zahlen, und die ganze Liste der Erweiterungen: [Hosting](hosting.md#was-der-server-bieten-muss); das
> Skript zur Einrichtung prüft sie, bevor es beginnt, der Systemstatus danach.

## Auf gewöhnlichem Webhosting (empfohlener Weg)

1. Legen Sie in der Verwaltungsoberfläche Ihres Hostings eine leere MariaDB-/MySQL-Datenbank an.
2. Laden Sie `installer/kasmin-setup.php` aus dem Repository herunter und laden Sie die Datei auf Ihren Webspace hoch.
3. Öffnen Sie sie im Browser. Sie zeigt, wo der Zugangscode liegt: in der Datei `kasmin-setup-code.txt` neben dem Skript
   (lesen Sie sie über FTP). So kann nur installieren, wer Zugriff auf den Webspace hat.
4. Wählen Sie eine Version (die letzten 10 Versionen werden mit Datum und Änderungen angeführt) – oder, nur zum Testen, haken Sie den
   *Entwicklungsmodus* an und wählen Sie einen Branch.
5. Geben Sie das Zielverzeichnis und die Daten der Datenbank ein. Das Skript lädt das Paket herunter, **prüft seine SHA-256-Prüfsumme**,
   entpackt es und schreibt die Konfigurationsdatei `.env`.
6. Richten Sie das Wurzelverzeichnis Ihrer Domain auf den Ordner `public` im Zielverzeichnis und öffnen Sie `/install`:
   Name der Organisation, **Sprache** (Deutsch oder Englisch – die eine Sprache der Installation, siehe
   [System](system.md#sprache)), die [**Vorlage**](#vorlagen) (*Kinder- und Jugendlager* oder *Verein ohne Kinder*),
   **Standardinhalte** in dieser Sprache (oder keine – nicht empfohlen), ob die [**Buchhaltung**](#buchhaltung) verwendet wird –
   dann die Häkchen *Budgets*, *Kostenstellen* und *Fonds* – und die erste Person mit Administrationsrechten. Bestätigen Sie unter dem Formular den [Haftungsausschluss](#haftungsausschluss);
   ohne Bestätigung wird nichts installiert. Der Installer prüft auch, dass die Datenbank InnoDB kann, und bricht sonst
   mit einer klaren Meldung ab.
7. **Den Cronjob einrichten** (Pflicht): Ohne ihn geht keine Mail hinaus, auch kein Anmeldecode. Ohne SSH: `KASMIN_HOOK_TOKEN`
   (mindestens 32 zufällige Zeichen) in `.env` eintragen und den Cronjob des Hostings alle 5 Minuten (oder jede Minute)
   `https://<Ihre Domain>/system/cron?token=<Token>` aufrufen lassen – siehe
   [Hosting → Der Cronjob](hosting.md#der-cronjob-erforderlich), mit den typischen Fehlern.
8. Nach der ersten Anmeldung: **den Schlüssel der Installation sichern** (*Administration → System → Systemstatus →
   Schlüssel sichern*). Er ist in keinem Backup enthalten; ohne ihn lassen sich Sicherheitsblätter und IBANs nach dem
   Verlust des Servers nicht mehr lesen – siehe [System → Schlüssel sichern](system.md#schlüssel-sichern). Kasmin
   erinnert die Administrator:innen, bis es erledigt ist.

## Mit Docker

Das Image beruht auf Alpine Linux (derzeit 3.24) mit Apache und PHP 8.5 und ist so klein wie möglich; jeder Build
installiert alle verfügbaren Sicherheitsupdates. `bash` und `vim` sind für die Wartung enthalten (`docker exec -it <container> bash`).

Images: `ghcr.io/kasmin-org/kasmin:<version>` (und `latest` für die neueste Version; `<branch>` (für
Feature-Branches aus ihrem Pull-Request) und `sha-<commit>` (Commits von `develop` und `main`) für Test-Builds). Alles lässt sich mit Umgebungsvariablen einstellen, auch das Zertifikat: siehe [Docker](docker.md).

## Auf der Kommandozeile

```sh
php kasmin-setup.php --target=/srv/kasmin --db-host=localhost --db-name=kasmin --db-user=kasmin --db-password=…
cd /srv/kasmin && php artisan kasmin:install
```

`kasmin:install` fragt nach der [Vorlage](#vorlagen) (`--template=camp` oder `--template=club` ohne Frage; ein Skript ohne
Terminal bekommt das Lager), nach der [Buchhaltung](#buchhaltung) (`--accounting`, `--budgets`, `--cost-centers`, `--funds` mit
`yes` oder `no` ohne Fragen), zeigt den Haftungsausschluss und fragt nach der Bestätigung; `--accept-disclaimer` bestätigt
ihn ohne Frage (für Skripte). Ein Skript ohne Terminal, das die Option nicht mitgibt, installiert trotzdem, und eine
Administratorin oder ein Administrator bestätigt den Haftungsausschluss auf der Systemseite (*Über Kasmin*).

`php kasmin-setup.php --list` zeigt die Versionen, `--list-branches` die Entwicklungs-Builds, `--release=v0.1.0` oder
`--branch=develop` wählt eine aus, `--source=file.zip` installiert ein lokales Paket (das verwenden die CI-Tests).

Upgrades: siehe [upgrading.md](upgrading.md).

## Vorlagen

Kasmin ist eine Vereinsverwaltung mit Schwerpunkt Veranstaltungen; Kinder- und Jugendlager sind seine Stärke. Der Installer
fragt, wofür die Standardinhalte gemacht sind:

| | Kinder- und Jugendlager | Verein ohne Kinder |
|---|---|---|
| Kinder und Erziehungsberechtigte | an | **aus** ([Schalter](families.md#schalter-kinder-und-erziehungsberechtigte-verwenden)) |
| Personenformulare | *Sicherheitsblatt* (für alle bis 16, von den Erziehungsberechtigten ausgefüllt) und *Allgemeine Angaben* | *Notfallkontakt und Gesundheit* (für Erwachsene, von der Person selbst ausgefüllt, jährlich bestätigt) |
| Stammdatenfelder | – | *Mitgliedsnummer* (`M-0001`, mit der ersten Jahres-Mitgliedschaft, im Portal sichtbar) und *Eintrittsdatum* |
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
