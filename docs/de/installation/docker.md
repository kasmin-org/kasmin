# Installation mit Docker

Mit Docker laufen Kasmin und seine Datenbank in zwei Containern auf einem eigenen Server. Der Container holt sich sein
HTTPS-Zertifikat von Let's Encrypt und führt die Zeitsteuerung selbst aus – **ein Cronjob ist nicht nötig**. Sie brauchen
einen Server mit Docker und Docker Compose, einen Domainnamen, der auf den Server zeigt, und die Ports **80 und 443**
offen zum Internet. Alle Variablen und weitere Wege (eigenes Zertifikat, Reverse Proxy) stehen in
[Docker](docker.md).

## 1. Die Dateien

Das Repository enthält eine fertige Datei [`compose.yaml`](https://github.com/kasmin-org/kasmin/blob/main/compose.yaml).
Legen Sie auf dem Server einen Ordner an und speichern Sie sie dort, mit einem Ordner `secrets` für die zwei Passwörter:

```sh
mkdir kasmin && cd kasmin
curl -fsSLO https://raw.githubusercontent.com/kasmin-org/kasmin/main/compose.yaml
mkdir secrets
printf '%s' 'ein langes zufälliges Datenbank-Passwort' > secrets/db_password
printf '%s' 'das Passwort Ihres Postfachs' > secrets/mail_password
chmod 600 secrets/*
```

```text
kasmin/
├── compose.yaml
└── secrets/
    ├── db_password       ← ein neues zufälliges Passwort; niemand tippt es, Kasmin und MariaDB lesen es
    └── mail_password     ← das Passwort des Postfachs, über das Kasmin sendet
```

Die Passwörter bleiben in Dateien und gehen als **Docker-Secrets** an die Container: Sie stehen nicht in `compose.yaml`,
nicht in `docker inspect` und nicht im Protokoll.

## 2. compose.yaml Zeile für Zeile

```yaml
services:
  kasmin:
    image: ghcr.io/kasmin-org/kasmin:latest
    container_name: kasmin
    restart: unless-stopped
    ports: ["80:80", "443:443"]
```

- `image` – das offizielle Image (Alpine Linux, Apache, PHP 8.5). `latest` ist das neueste Release; schreiben Sie
  stattdessen eine Version wie `0.66.0`, wenn Sie selbst entscheiden wollen, wann Sie aktualisieren.
- `container_name: kasmin` – der Name für `docker logs kasmin` und `docker exec kasmin …`.
- `restart: unless-stopped` – startet nach einem Neustart oder Absturz wieder.
- `ports` – 80 für Let's Encrypt und die Weiterleitung auf HTTPS, 443 für Kasmin selbst.

```yaml
    environment:
      KASMIN_PUBLIC_URL: https://club.example.org            # ← change: the address of your Kasmin
      KASMIN_TLS: letsencrypt
      KASMIN_LETSENCRYPT_EMAIL: office@example.org           # ← change: Let's Encrypt writes here about the certificate
```

- `KASMIN_PUBLIC_URL` – die Adresse der Installation: Links in Mails und der Name des Zertifikats. Der Name muss auf
  diesen Server zeigen.
- `KASMIN_TLS: letsencrypt` – der Container holt das Zertifikat und erneuert es selbst. Damit akzeptieren Sie die
  [Bedingungen von Let's Encrypt](https://letsencrypt.org/repository/). Bis das erste Zertifikat da ist, wird ein
  selbst signiertes verwendet.
- `KASMIN_LETSENCRYPT_EMAIL` – die Adresse für Hinweise von Let's Encrypt.

```yaml
      KASMIN_MAIL_HOST: mail.example.org                     # ← change: SMTP server of the mailbox Kasmin sends from
      KASMIN_MAIL_ENCRYPTION: ssl
      KASMIN_MAIL_USERNAME: office@example.org               # ← change: user name of the mailbox
      KASMIN_MAIL_PASSWORD_FILE: /run/secrets/mail_password
      KASMIN_MAIL_FROM_ADDRESS: office@example.org           # ← change: the sender of every mail
```

- Das **Mailkonto**. Alle melden sich mit einem Link oder Code per Mail an, darum muss es von Anfang an funktionieren:
  Diese Werte werden bei der Installation das Mailkonto der Installation.
- `KASMIN_MAIL_ENCRYPTION: ssl` – SSL auf Port 465. Für STARTTLS auf Port 587 schreiben Sie `tls`. Unverschlüsselter
  Versand ist nicht möglich.
- `KASMIN_MAIL_PASSWORD_FILE` – das Passwort wird aus dem Secret `mail_password` gelesen (unten).
- `KASMIN_MAIL_FROM_ADDRESS` – der Absender; der Absendername ist der Name Ihrer Organisation.
- Später ändern Sie das Mailkonto in der Verwaltung (*Administration → E-Mail-Versand*); ab dann gelten die Variablen
  nicht mehr, und das Protokoll warnt, wenn sie abweichen.

```yaml
      DB_CONNECTION: mariadb
      DB_HOST: db
      DB_DATABASE: kasmin
      DB_USERNAME: kasmin
      DB_PASSWORD_FILE: /run/secrets/db_password
      DB_PREFIX: kasmin_
    secrets: [mail_password, db_password]
```

- Die **Datenbank**: MariaDB im Dienst `db` (unten), Datenbank und Benutzer `kasmin`, das Passwort aus dem Secret
  `db_password` – dieselbe Datei, die MariaDB verwendet, also stimmen beide immer überein.
- `DB_PREFIX: kasmin_` – der Präfix der Tabellen: Jede Tabelle von Kasmin beginnt mit `kasmin_`. Mit der
  eigenen Datenbank im Dienst `db` ist er nicht nötig, schadet aber nicht und hält die Namen gleich wie beim Webhosting; für
  eine Datenbank, die mit anderen Anwendungen geteilt wird, hält er sie auseinander ([Datenbank](technical/database.md)).
  Vor dem ersten Start setzen und **danach nie ändern** – Kasmin fände seine Tabellen nicht mehr.
- `secrets` – welche Secrets der Container bekommt; sie erscheinen als Dateien unter `/run/secrets/`.

```yaml
    volumes:
      - storage:/var/www/html/storage
      - certificates:/var/lib/kasmin
    depends_on: [db]
```

- `storage` – Uploads, Backups, Protokolle und der **Anwendungsschlüssel**. **Sichern Sie dieses Volume**: Ohne den
  Schlüssel sind verschlüsselte Daten (Sicherheitsblätter, IBANs) nicht lesbar.
- `certificates` – die Zertifikate von Let's Encrypt; sie zu behalten vermeidet dessen Wochenlimits.
- `depends_on` – startet zuerst die Datenbank; Kasmin wartet, bis sie antwortet.

```yaml
  db:
    image: mariadb:11
    restart: unless-stopped
    environment:
      MARIADB_DATABASE: kasmin
      MARIADB_USER: kasmin
      MARIADB_PASSWORD_FILE: /run/secrets/db_password
      MARIADB_RANDOM_ROOT_PASSWORD: "yes"
    secrets: [db_password]
    volumes:
      - database:/var/lib/mysql
```

- `mariadb:11` – der Datenbankserver (Kasmin braucht MariaDB 10.11 oder neuer). Er hat keinen Port nach außen: Nur
  Kasmin erreicht ihn.
- `MARIADB_DATABASE`, `MARIADB_USER`, `MARIADB_PASSWORD_FILE` – legen beim ersten Start die leere Datenbank und ihren
  Benutzer an, mit dem Passwort aus dem Secret.
- `MARIADB_RANDOM_ROOT_PASSWORD` – der Administrator der Datenbank bekommt ein zufälliges Passwort, das niemand braucht.
- `database` – das Volume mit den Daten der Datenbank.

```yaml
secrets:
  mail_password:
    file: ./secrets/mail_password
  db_password:
    file: ./secrets/db_password
volumes:
  storage: {}
  certificates: {}
  database: {}
```

- `secrets` – die zwei Dateien aus Schritt 1.
- `volumes` – die drei benannten Volumes; Docker behält sie, wenn die Container ersetzt werden.

## 3. Starten

```sh
docker compose up -d
docker logs -f kasmin
```

Der erste Start legt die Datenbank, den Anwendungsschlüssel und das Zertifikat an (ein, zwei Minuten). Das Protokoll
endet mit einer Zeile wie

```
[kasmin] Not installed yet: open https://club.example.org/install?token=3f9c0a… in the browser, or set KASMIN_ORGANISATION and KASMIN_ADMIN_EMAIL.
```

Mit `Strg+C` verlassen Sie das Protokoll (der Container läuft weiter).

## 4. Im Browser installieren

Öffnen Sie die Adresse **mit dem Token** aus dem Protokoll. Die Seite *Kasmin installieren* fragt nach dem Namen der
Organisation, der Sprache, der Vorlage, der Buchhaltung und **Ihnen als erster Person mit
Administrationsrechten** (Name und E-Mail-Adresse) – dasselbe Formular wie beim Webhosting, siehe
[Installation auf Webhosting → Im Browser installieren](web-hosting.md#7-standardinhalte-und-buchhaltung). Haken Sie den
Haftungsausschluss an und tippen Sie auf **Installieren**.

Das Token steht bei jedem Start im Protokoll, solange Kasmin nicht installiert ist. Sie können es auch mit der Variable
`KASMIN_INSTALL_TOKEN` selbst wählen. Um ohne Browser zu installieren, setzen Sie `KASMIN_ORGANISATION` und
`KASMIN_ADMIN_EMAIL` (und `KASMIN_ADMIN_NAME`, `KASMIN_LOCALE`) – dann installiert der Container beim Start, und eine
Person mit Administrationsrechten bestätigt den Haftungsausschluss später auf der Systemseite.

## 5. Updates und Befehle

- **Update:** `docker compose pull && docker compose up -d`. Ein neues Image aktualisiert die Datenbank bei seinem ersten
  Start, vorher mit einem Backup im Storage-Volume.
- **Befehle:** `docker exec kasmin kasmin kasmin:status` (`kasmin <Artisan-Befehl>`).
- **Backups** außerhalb des Servers: [Aktualisieren → Eine Kopie außerhalb des Servers](backup.md#eine-kopie-außerhalb-des-servers).

## Nächster Schritt

[Erste Anmeldung](../getting-started/first-setup.md): anmelden, Mails und Systemstatus prüfen und den Schlüssel der Installation sichern.

## Docker: Konfiguration, Zertifikate, Let's Encrypt

Das Image (`ghcr.io/kasmin-org/kasmin`) beruht auf Alpine Linux mit Apache und PHP 8.5. `latest` ist die neueste Version,
`<version>` eine bestimmte. `bash` und `vim` sind für die Wartung enthalten.

### Schnellstart mit MariaDB und Let's Encrypt

Das Repository enthält eine fertige Datei [`compose.yaml`](https://github.com/kasmin-org/kasmin/blob/main/compose.yaml):
Kasmin und MariaDB 11, ein Zertifikat von Let's Encrypt, die Passwörter der Datenbank und des Postfachs als
Docker-Secrets. [Erste Schritte → Installation mit Docker](docker.md) erklärt jede Zeile. Kurz:

```sh
curl -fsSLO https://raw.githubusercontent.com/kasmin-org/kasmin/main/compose.yaml   # die mit „← change“ markierten Werte ändern
mkdir secrets && printf '%s' '…' > secrets/db_password && printf '%s' '…' > secrets/mail_password
docker compose up -d
docker logs kasmin    # "Not installed yet: open https://…/install?token=…"
```

Mails, Erinnerungen und Automatisierungen laufen im Container; ein Cronjob ist nicht nötig. Ein neues Image aktualisiert die Datenbank bei seinem
ersten Start (mit einer Datensicherung im Volume `storage`; `KASMIN_AUTO_UPGRADE=false` schaltet das ab). Befehle:
`docker exec kasmin kasmin kasmin:status` (`kasmin <artisan command>`).

### Wie die Variablen wirken

Der Container übernimmt nur, was **vor der ersten Anmeldung** feststehen muss: die Adresse, die Antworten der Einrichtung und
den Mailserver, der den ersten Anmeldelink sendet. Alles andere – Rechnungen, Erinnerungen, Aufbewahrung, Zeitzone,
Buchhaltung, die Daten der Organisation, IMAP, Grenzen des Mailanbieters, der Mail-Testmodus – stellen Sie nach der ersten
Anmeldung in der Oberfläche ein.

- **Bei der Einrichtung** (leere Datenbank) werden die Variablen der ersten beiden Tabellen in die Datenbank geschrieben – mit
  `KASMIN_ORGANISATION` und `KASMIN_ADMIN_EMAIL` automatisch, sonst wenn Sie `/install` im Browser abschließen – mit seinem
  Einmal-Token: Das Protokoll zeigt die Adresse, `docker logs kasmin` →
  `[kasmin] Not installed yet: open https://…/install?token=… in the browser`, oder setzen Sie `KASMIN_INSTALL_TOKEN` selbst
  (siehe [Installation → Das Einmal-Token](technical/installer.md#das-einmal-token-von-install)).
  Dort füllen die Variablen das Formular vor; was Sie im Formular ändern, gilt. Der Container installiert mit den Antworten,
  mit denen das Formular beginnt: ohne Buchhaltung (nur Rechnungen), mit der Währung des Landes.
- **Danach zählt nur die Datenbank.** Ein neuer Container mit einer bestehenden Datenbank überschreibt nie etwas.
- Wenn eine Variable **von der Datenbank abweicht**, schreibt jeder Start eine Warnung ins Protokoll (`docker logs kasmin`), z. B.
  `WARNING: KASMIN_PUBLIC_URL is "https://new.example.org", but the database contains "https://club.example.org". The variable is ignored …`.
  Passwörter werden nur genannt, nie ausgegeben. Ändern Sie den Wert in der Verwaltung oder korrigieren Sie die Variable.
- Eine Variable eines früheren Images, die **nicht mehr gelesen** wird, nennt jeder Start:
  `KASMIN_INVOICE_DUE_DAYS is no longer read: set it in the interface after the first login …`. Nur `KASMIN_MAIL_TEST_ADDRESS`
  hält die Einrichtung an, weil Mails sonst die echten Empfänger:innen erreichen würden: Entfernen Sie sie und schalten Sie
  nach der ersten Anmeldung den [Mail-Testmodus](../communication/mail.md) ein.
- Jede Variable der ersten beiden Tabellen sowie `APP_KEY` und `DB_PASSWORD` können als Datei angegeben werden: `NAME_FILE=/run/secrets/…`.

#### Einrichtung (Datenbank, einmal)

| Variable | Wofür | Beispiel |
|---|---|---|
| `KASMIN_PUBLIC_URL` | Adresse der Installation: Links in Mails, Weiterleitung, Zertifikat | `https://club.example.org` |
| `KASMIN_ORGANISATION`, `KASMIN_ADMIN_EMAIL`, `KASMIN_ADMIN_NAME` | Name der Organisation und erste Person mit Administrationsrechten; mit den ersten beiden installiert sich der Container selbst | `Beispielverein`, `office@example.org`, `Alex Beispiel` |
| `KASMIN_LOCALE` (`de`/`en`) | Sprache der Installation und der Standardinhalte | `de` |
| `KASMIN_TEMPLATE` (`club`/`children`/`camp`/`none`) | die [Vorlage](technical/installer.md#vorlagen), mit der die Installation beginnt (Voreinstellung `camp`) | `club` |
| `KASMIN_ORGANISATION_COUNTRY` | Land der Organisation: Davon hängen die Standardinhalte ab (z. B. das Format der Versicherungsnummern) und die Währung | `AT` |

#### Mail des ersten Starts (Datenbank, einmal)

| Variable | Wofür | Beispiel |
|---|---|---|
| `KASMIN_MAIL_HOST`, `KASMIN_MAIL_PORT`, `KASMIN_MAIL_ENCRYPTION` (`ssl`, `tls`) | Mailserver; standardmäßig Port 465 für `ssl`, 587 für `tls`. Unverschlüsselter Versand ist nicht möglich | `mail.example.org`, `ssl` |
| `KASMIN_MAIL_USERNAME`, `KASMIN_MAIL_PASSWORD` | Zugangsdaten | `office@example.org` |
| `KASMIN_MAIL_FROM_ADDRESS`, `KASMIN_MAIL_FROM_NAME` | Absender | `office@example.org` |

Daraus wird das Standardkonto für Mail, das auch die Mails zur Anmeldung sendet. Wird im Browser installiert (`/install`),
zeigen seine Felder zum Mailserver diese Variablen (das Passwort nur als *vorhanden*), und der Mailserver wird
[geprüft](technical/installer.md#mailserver) – Anmeldung und Testmail an die erste Person mit Administrationsrechten –,
bevor etwas installiert wird. Eine Installation ohne Browser (der Container installiert sich selbst) übernimmt die Variablen
wie sie sind, ungeprüft.

#### Container (immer aus der Umgebung gelesen)

| Variable | Bedeutung |
|---|---|
| `DB_CONNECTION` (`mariadb`, `mysql`, `sqlite`), `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Datenbank; ohne sie SQLite im Volume `storage` |
| `DB_PREFIX` | Präfix der Tabellen (MariaDB/MySQL), etwa `kasmin_` wie in der Beispiel-`compose.yaml`; vor der Installation setzen und danach nie ändern. Ohne: kein Präfix. Passt er nicht zur Installation in der Datenbank, installiert der Container keine zweite daneben, sondern nennt die erste in seinem Protokoll. Siehe [Datenbank](technical/database.md) |
| `APP_KEY` | Schlüssel für verschlüsselte Daten; wird im Volume `storage` angelegt, wenn er fehlt. **Ohne ihn können Sicherheitsblätter und Passwörter nicht gelesen werden** |
| `KASMIN_TLS` | `auto` (Voreinstellung), `custom`, `letsencrypt`, `selfsigned`, `off` |
| `KASMIN_TLS_CERT`, `KASMIN_TLS_KEY`, `KASMIN_TLS_WATCH_SECONDS` | eigenes Zertifikat, siehe unten |
| `KASMIN_LETSENCRYPT_EMAIL`, `KASMIN_ACME_SERVER` | Let's Encrypt, siehe unten |
| `KASMIN_TRUSTED_PROXIES` | Adressen Ihres Reverse Proxys (durch Beistriche getrennt); kombiniert mit dem Proxy der globalen Einstellungen, siehe [unten](#hinter-einem-reverse-proxy) |
| `KASMIN_SCHEDULER`, `KASMIN_AUTO_UPGRADE` | standardmäßig `true` |

Diese können nicht aus der Datenbank kommen, weil sie gebraucht werden, um sie zu erreichen oder zu schützen.

### HTTPS

Port 80 antwortet nur Let's Encrypt und **leitet alles andere auf HTTPS weiter** (Port 443, TLS 1.2 und 1.3).

#### Ihr eigenes Zertifikat

Binden Sie das Zertifikat (mit den Zwischenzertifikaten) und den privaten Schlüssel ein:

```yaml
    volumes:
      - ./certs/fullchain.pem:/certs/tls.crt:ro
      - ./certs/privkey.pem:/certs/tls.key:ro
```

oder setzen Sie andere Pfade mit `KASMIN_TLS_CERT` und `KASMIN_TLS_KEY`. Binden Sie das **Verzeichnis** statt einzelner Dateien ein, wenn ein anderes
Programm das Zertifikat erneuert, indem es die Dateien ersetzt; Kasmin übernimmt ein neues Zertifikat innerhalb von 5 Minuten ohne
Neustart. Ein Schlüssel, der nicht zum Zertifikat gehört, hält den Container mit einer Fehlermeldung an.

#### Let's Encrypt

`KASMIN_TLS=letsencrypt` mit `KASMIN_PUBLIC_URL`: Der Container holt das Zertifikat und erneuert es automatisch (Prüfung zweimal
am Tag, Erneuerung 30 Tage vor dem Ablauf). Mit dieser Einstellung nehmen Sie die
[Bedingungen von Let's Encrypt](https://letsencrypt.org/repository/) an. Der Name muss auf diesen Server zeigen, und **Port 80 muss
aus dem Internet erreichbar sein**. Bis das erste Zertifikat da ist, wird ein selbst signiertes verwendet. Behalten Sie das Volume
`/var/lib/kasmin`, weil Let's Encrypt die Zahl der Zertifikate pro Woche begrenzt. Für Tests:
`KASMIN_ACME_SERVER=https://acme-staging-v02.api.letsencrypt.org/directory`.

Der Name kommt aus der öffentlichen Adresse **in der Datenbank**; wenn Sie auf eine andere Adresse umziehen, ändern Sie sie unter *Administration → Globale Einstellungen →
System* und starten Sie den Container neu.

#### Hinter einem Reverse Proxy

Das Image hat **keinen eigenen Webserver vor PHP**: Apache mit `mod_php` antwortet direkt auf den Ports 80 und 443, ohne
`mod_remoteip`. PHP sieht die Adresse der Verbindung, und nur Kasmin entscheidet, welchen weitergeleiteten Kopfzeilen es glaubt –
nach denselben Regeln wie auf jedem Server ([Hosting → Reverse-Proxys und Cloudflare](technical/requirements.md#reverse-proxy)). Das
Zugriffsprotokoll von Apache (die Ausgabe des Containers) zeigt daher die Adresse der Verbindung, das Audit-Log von Kasmin die
Besucher:innen.

```
 Browser 203.0.113.7 ──► Proxy (Traefik, Caddy, nginx: HTTPS) ──► Container :80   Apache + PHP (Kasmin)
                         172.30.0.2                                REMOTE_ADDR 172.30.0.2
                         X-Forwarded-For: 203.0.113.7              vertraute Adresse? ja   → Besucher:in 203.0.113.7
 irgendwer ─────────────────────────────────────────────────────► Container :80   (Port versehentlich offen)
                         X-Forwarded-For: 10.0.0.1                 vertraute Adresse? nein → Kopfzeile ignoriert
```

`KASMIN_TLS=off` (der Proxy stellt HTTPS bereit und leitet an Port 80 weiter), und nennen Sie Kasmin den Proxy – auf einem von
zwei Wegen oder beiden:

- **Die Einstellung** *Administration → Globale Einstellungen → Technik*: die Art *Eigener Proxy* und die Adresse oder
  das Netz des Proxys. Kasmin vertraut genau den Kopfzeilen dieser Art. Empfohlen.
- **`KASMIN_TRUSTED_PROXIES`** mit der Adresse oder dem Netz des Proxys: wirkt schon vor der ersten Anmeldung und bleibt beim
  Container. Ohne die Einstellung wird jeder `X-Forwarded-*`-Kopfzeile dieser Adressen vertraut; mit der
  Einstellung kommen ihre Adressen zu denen der Einstellung dazu, mit den Kopfzeilen der gewählten Art.

```yaml
services:
  kasmin:
    image: ghcr.io/kasmin-org/kasmin:latest
    environment:
      KASMIN_TLS: "off"
      KASMIN_TRUSTED_PROXIES: "172.30.0.0/24"   # das Netz des Proxys, unten
    networks: [proxy]
  traefik:
    image: traefik:v3
    networks: [proxy]
    # …
networks:
  proxy:
    ipam:
      config:
        - subnet: 172.30.0.0/24
```

Machen Sie Port 80 eines solchen Containers nie aus dem Internet erreichbar: Anfragen am Proxy vorbei zählen zwar mit ihrer
eigenen Adresse (ihre Kopfzeilen werden ignoriert), umgehen aber, was der Proxy tut.

**Direkt hinter Cloudflare** (Cloudflare erreicht Port 443 des Containers): Wählen Sie **Cloudflare** in der Einstellung; keine
Variable. Kasmin ruft die Adressbereiche von Cloudflare selbst ab. Stellen Sie den SSL/TLS-Modus von Cloudflare auf
„Vollständig (streng)“, mit Let's Encrypt oder einem Zertifikat von Cloudflare für den Ursprungsserver (`KASMIN_TLS=custom`).

**Cloudflare vor einem eigenen Proxy:** Wählen Sie **Cloudflare** und setzen Sie `KASMIN_TRUSTED_PROXIES` auf das Netz Ihres
Proxys; er reicht `CF-Connecting-IP` weiter und hängt die Adresse von Cloudflare an `X-Forwarded-For` an (Traefik tut das).
Kasmin nimmt `CF-Connecting-IP` nur aus Anfragen, die Ihr Proxy von Cloudflare bekam; lassen Sie Ihren Proxy trotzdem nur
Verbindungen von Cloudflare annehmen.

**Die Adresse der Verbindung in Docker:** Ein veröffentlichter Port (`ports: "443:443"`) behält normalerweise die Adresse der
Besucher:innen. Mit dem Userland-Proxy von Docker (rootless Docker, manche IPv6-Einrichtungen) scheint jede Verbindung vom
Gateway des Docker-Netzes zu kommen (z. B. `172.17.0.1`). Dann kann Kasmin die Besucher:innen ohne einen Proxy, der Kopfzeilen
sendet, nicht kennen – tragen Sie das Gateway **nicht** als Proxy ein: Es würde Kopfzeilen vertrauen, die jede:r senden kann.

#### Weitere Zertifizierungsstellen

Zertifikate einer internen Zertifizierungsstelle (z. B. für Ihren Mailserver): Binden Sie `*.crt`-Dateien unter
`/usr/local/share/ca-certificates` ein.

### Das Image prüfen

Jedes Image, das aus einem Release-Tag, `main` oder `develop` veröffentlicht wird, ist mit
[cosign](https://docs.sigstore.dev/cosign/) signiert (ohne Schlüssel, „keyless“): Die Signatur ist an den Workflow des
Kasmin-Repositorys gebunden, der das Image gebaut hat, und steht im öffentlichen Transparenzprotokoll von Sigstore. Es gibt
keinen Schlüssel zum Herunterladen – die Prüfung fragt stattdessen nach der Identität des Workflows. Mit installiertem cosign:

```sh
cosign verify ghcr.io/kasmin-org/kasmin:latest \
  --certificate-identity-regexp '^https://github.com/kasmin-org/kasmin/\.github/workflows/ci\.yml@refs/(heads/(main|develop)|tags/v[0-9]+\.[0-9]+\.[0-9]+.*)$' \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com
```

Für ein bestimmtes Release prüfen Sie genau dessen Tag: `--certificate-identity
https://github.com/kasmin-org/kasmin/.github/workflows/ci.yml@refs/tags/v1.2.0`. cosign gibt die geprüften Signaturen als
JSON aus und endet mit Code 0; ein Image, das jemand anderes gebaut oder verändert hat, scheitert mit `no matching signatures`.
Wenn der Container genau dieses Image ausführen soll, tragen Sie den geprüften Digest (`ghcr.io/kasmin-org/kasmin@sha256:…`)
in die `compose.yaml` ein. Images, die für Pull Requests gebaut werden, sind nicht signiert. Richtlinien-Werkzeuge von
Kubernetes (z. B. der Sigstore Policy Controller, Kyverno) nehmen dieselbe Identität und denselben Aussteller.
