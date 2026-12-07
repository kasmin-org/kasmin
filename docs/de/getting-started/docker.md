# Installation mit Docker

Mit Docker laufen Kasmin und seine Datenbank in zwei Containern auf einem eigenen Server. Der Container holt sich sein
HTTPS-Zertifikat von Let's Encrypt und führt die Zeitsteuerung selbst aus – **ein Cronjob ist nicht nötig**. Sie brauchen
einen Server mit Docker und Docker Compose, einen Domainnamen, der auf den Server zeigt, und die Ports **80 und 443**
offen zum Internet. Alle Variablen und weitere Wege (eigenes Zertifikat, Reverse Proxy) stehen in
[Docker](../admin/docker.md).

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
  stattdessen eine Version wie `0.50.0`, wenn Sie selbst entscheiden wollen, wann Sie aktualisieren.
- `container_name: kasmin` – der Name für `docker logs kasmin` und `docker exec kasmin …`.
- `restart: unless-stopped` – startet nach einem Neustart oder Absturz wieder.
- `ports` – 80 für Let's Encrypt und die Weiterleitung auf HTTPS, 443 für Kasmin selbst.

```yaml
    environment:
      KASMIN_PUBLIC_URL: https://camp.example.org            # ← change: the address of your Kasmin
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
- `DB_PREFIX: kasmin_` – der Präfix der Tabellen (seit 0.66): Jede Tabelle von Kasmin beginnt mit `kasmin_`. Mit der
  eigenen Datenbank im Dienst `db` ist er nicht nötig, schadet aber nicht und hält die Namen gleich wie beim Webhosting; für
  eine Datenbank, die mit anderen Anwendungen geteilt wird, hält er sie auseinander ([Datenbank](../admin/database.md)).
  Vor dem ersten Start setzen und **danach nie ändern** – Kasmin fände seine Tabellen nicht mehr. Eine Installation von
  vor 0.66 hat keinen Präfix: Dort die Zeile weglassen.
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
[kasmin] Not installed yet: open https://camp.example.org/install?token=3f9c0a… in the browser, or set KASMIN_ORGANISATION and KASMIN_ADMIN_EMAIL.
```

Mit `Strg+C` verlassen Sie das Protokoll (der Container läuft weiter).

## 4. Im Browser installieren

Öffnen Sie die Adresse **mit dem Token** aus dem Protokoll. Die Seite *Kasmin installieren* fragt nach dem Namen der
Organisation, der Sprache, der Vorlage, den Standardinhalten, der Buchhaltung und **Ihnen als erster Person mit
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
- **Backups** außerhalb des Servers: [Aktualisieren → Eine Kopie außerhalb des Servers](../admin/upgrading.md#eine-kopie-außerhalb-des-servers).

## Nächster Schritt

[Erste Anmeldung](first-login.md): anmelden, Mails und Systemstatus prüfen und den Schlüssel der Installation sichern.
