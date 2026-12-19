# Docker: Konfiguration, Zertifikate, Let's Encrypt

Das Image (`ghcr.io/kasmin-org/kasmin`) beruht auf Alpine Linux mit Apache und PHP 8.5. `latest` ist die neueste Version,
`<version>` eine bestimmte. `bash` und `vim` sind für die Wartung enthalten.

## Schnellstart mit MariaDB und Let's Encrypt

Das Repository enthält eine fertige Datei [`compose.yaml`](https://github.com/kasmin-org/kasmin/blob/main/compose.yaml):
Kasmin und MariaDB 11, ein Zertifikat von Let's Encrypt, die Passwörter der Datenbank und des Postfachs als
Docker-Secrets. [Erste Schritte → Installation mit Docker](../getting-started/docker.md) erklärt jede Zeile. Kurz:

```sh
curl -fsSLO https://raw.githubusercontent.com/kasmin-org/kasmin/main/compose.yaml   # die mit „← change“ markierten Werte ändern
mkdir secrets && printf '%s' '…' > secrets/db_password && printf '%s' '…' > secrets/mail_password
docker compose up -d
docker logs kasmin    # "Not installed yet: open https://…/install?token=…"
```

Mails, Erinnerungen und Automatisierungen laufen im Container; ein Cronjob ist nicht nötig. Ein neues Image aktualisiert die Datenbank bei seinem
ersten Start (mit einer Datensicherung im Volume `storage`; `KASMIN_AUTO_UPGRADE=false` schaltet das ab). Befehle:
`docker exec kasmin kasmin kasmin:status` (`kasmin <artisan command>`).

## Wie die Variablen wirken

- **Bei der Einrichtung** (leere Datenbank) werden die mit *Datenbank* gekennzeichneten Variablen in die Datenbank geschrieben – mit
  `KASMIN_ORGANISATION` und `KASMIN_ADMIN_EMAIL` automatisch, sonst wenn Sie `/install` im Browser abschließen – mit seinem
  Einmal-Token: Das Protokoll zeigt die Adresse, `docker logs kasmin` →
  `[kasmin] Not installed yet: open https://…/install?token=… in the browser`, oder setzen Sie `KASMIN_INSTALL_TOKEN` selbst
  (siehe [Installation → Das Einmal-Token](../operations/installation.md#das-einmal-token-von-install)).
  Dort füllen die Variablen der Einrichtung (Organisation, Sprache, Vorlage, Standardinhalte, Administration, Buchhaltung) das
  Formular vor; was Sie im Formular ändern, gilt.
- **Danach zählt nur die Datenbank.** Ein neuer Container mit einer bestehenden Datenbank überschreibt nie etwas.
- Wenn eine Variable **von der Datenbank abweicht**, schreibt jeder Start eine Warnung ins Protokoll (`docker logs kasmin`), z. B.
  `WARNING: KASMIN_INVOICE_DUE_DAYS is "30", but the database contains "21". The variable is ignored …`.
  Passwörter werden nur genannt, nie ausgegeben. Ändern Sie den Wert in der Verwaltung oder korrigieren Sie die Variable.
- Jede mit *Datenbank* gekennzeichnete Variable sowie `APP_KEY` und `DB_PASSWORD` können als Datei angegeben werden: `NAME_FILE=/run/secrets/…`.

### Einrichtung und Organisation (Datenbank)

| Variable | Bedeutung |
|---|---|
| `KASMIN_PUBLIC_URL` | Adresse der Installation, z. B. `https://camp.example.org`: Links in Mails, Weiterleitung, Zertifikat |
| `KASMIN_ORGANISATION`, `KASMIN_ADMIN_EMAIL`, `KASMIN_ADMIN_NAME` | Name der Organisation, erste Person mit Administrationsrechten |
| `KASMIN_LOCALE` (`de`/`en`), `KASMIN_DEFAULTS` | die Sprache der Installation; `KASMIN_DEFAULTS=none` legt keine Standardinhalte an, jeder andere Wert legt sie in dieser Sprache an |
| `KASMIN_TEMPLATE` (`camp`/`club`) | die [Vorlage](../operations/installation.md#vorlagen) der Standardinhalte: Ferienlager für Kinder und Jugendliche (Voreinstellung) oder Verein ohne Kinder |
| `KASMIN_ACCOUNTING`, `KASMIN_BUDGETS`, `KASMIN_COST_CENTERS`, `KASMIN_FUNDS` (`true`/`false`) | die [Buchhaltung](../operations/installation.md#buchhaltung): verwendet (Voreinstellung `true`), mit Budgets, Kostenstellen und Fonds (Voreinstellung `false`; Fonds brauchen Kostenstellen). Mit `KASMIN_ACCOUNTING=false` oder sobald die Buchhaltung ausgeschaltet ist, werden die drei anderen ignoriert – ohne Warnung |
| `KASMIN_ORGANISATION_ADDRESS`, `_EMAIL`, `_WEBSITE`, `_IBAN`, `_BIC`, `_BANK`, `_LEGAL_FOOTER` | Daten auf Rechnungen |
| `KASMIN_ORGANISATION_COUNTRY` | das Land der Organisation, z. B. `AT`: Vorschlag bei neuen Personen |
| `KASMIN_CURRENCY` (`EUR`/`CHF`) | die [Währung](invoices.md#die-währung) aller Beträge (Voreinstellung: die des Landes, sonst Euro) |
| `KASMIN_INVOICE_NUMBER_FORMAT`, `KASMIN_INVOICE_DUE_DAYS`, `KASMIN_INVOICE_ATTACH_PAID`, `KASMIN_INVOICE_REMINDER_DAYS_BEFORE`, `KASMIN_INVOICE_OVERDUE_DAYS` | [Rechnungen](invoices.md) |
| `KASMIN_RETENTION_SAFETY_YEARS`, `KASMIN_RETENTION_INVOICE_YEARS` | [Aufbewahrung](privacy.md) |
| `KASMIN_AI_PROCESSING` (`none`/`non_confidential`/`all`) | [KI-Assistenten](api.md) |
| `KASMIN_TIMEZONE` (z. B. `Europe/Vienna`) | Zeitzone, in der Uhrzeiten angezeigt und eingegeben werden und tägliche Läufe laufen (gespeichert in UTC) |
| `KASMIN_DIGEST_TIME` (`07:00`), `KASMIN_APPROVAL_DAYS` (`7`) | Zusammenfassung, Freigabe-Anfragen |

### Mail (Datenbank)

| Variable | Bedeutung |
|---|---|
| `KASMIN_MAIL_HOST`, `KASMIN_MAIL_PORT`, `KASMIN_MAIL_ENCRYPTION` (`ssl`, `tls`) | Mailserver; standardmäßig Port 465 für `ssl`, 587 für `tls`. Unverschlüsselter Versand ist nicht möglich |
| `KASMIN_MAIL_USERNAME`, `KASMIN_MAIL_PASSWORD` | Zugangsdaten |
| `KASMIN_MAIL_FROM_ADDRESS`, `KASMIN_MAIL_FROM_NAME`, `KASMIN_MAIL_REPLY_TO` | Absender |
| `KASMIN_MAIL_RATE_PER_MINUTE`, `_PER_HOUR`, `_PER_DAY` | Grenzen des Anbieters |
| `KASMIN_IMAP_HOST`, `_PORT`, `_USERNAME`, `_PASSWORD`, `_SENT_FOLDER` | Kopien gesendeter Mails und Meldungen über unzustellbare |

Das Standardkonto für Mail in der Datenbank wird auch für die Mails zur Anmeldung verwendet. Wird im Browser installiert
(`/install`), zeigen seine Felder zum Mailserver diese Variablen (das Passwort nur als *vorhanden*), und der Mailserver wird
[geprüft](../operations/installation.md#mailserver) – Anmeldung und Testmail an die erste Person mit Administrationsrechten –, bevor etwas
installiert wird; was das Formular nicht fragt (IMAP, Grenzen, Antwortadresse), kommt aus den Variablen. Eine Installation ohne
Browser (der Container installiert sich selbst) übernimmt die Variablen wie sie sind, ungeprüft.

### Container (immer aus der Umgebung gelesen)

| Variable | Bedeutung |
|---|---|
| `DB_CONNECTION` (`mariadb`, `mysql`, `sqlite`), `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Datenbank; ohne sie SQLite im Volume `storage` |
| `DB_PREFIX` | Präfix der Tabellen (MariaDB/MySQL), etwa `kasmin_` wie in der Beispiel-`compose.yaml`; vor der Installation setzen und danach nie ändern. Ohne: kein Präfix. Passt er nicht zur Installation in der Datenbank, installiert der Container keine zweite daneben, sondern nennt die erste in seinem Protokoll. Siehe [Datenbank](database.md) |
| `APP_KEY` | Schlüssel für verschlüsselte Daten; wird im Volume `storage` angelegt, wenn er fehlt. **Ohne ihn können Sicherheitsblätter und Passwörter nicht gelesen werden** |
| `KASMIN_TLS` | `auto` (Voreinstellung), `custom`, `letsencrypt`, `selfsigned`, `off` |
| `KASMIN_TLS_CERT`, `KASMIN_TLS_KEY`, `KASMIN_TLS_WATCH_SECONDS` | eigenes Zertifikat, siehe unten |
| `KASMIN_LETSENCRYPT_EMAIL`, `KASMIN_ACME_SERVER` | Let's Encrypt, siehe unten |
| `KASMIN_TRUSTED_PROXIES` | Adressen Ihres Reverse Proxys (durch Beistriche getrennt); kombiniert mit dem Proxy der globalen Einstellungen, siehe [unten](#hinter-einem-reverse-proxy) |
| `KASMIN_SCHEDULER`, `KASMIN_AUTO_UPGRADE` | standardmäßig `true` |

Diese können nicht aus der Datenbank kommen, weil sie gebraucht werden, um sie zu erreichen oder zu schützen.

## HTTPS

Port 80 antwortet nur Let's Encrypt und **leitet alles andere auf HTTPS weiter** (Port 443, TLS 1.2 und 1.3).

### Ihr eigenes Zertifikat

Binden Sie das Zertifikat (mit den Zwischenzertifikaten) und den privaten Schlüssel ein:

```yaml
    volumes:
      - ./certs/fullchain.pem:/certs/tls.crt:ro
      - ./certs/privkey.pem:/certs/tls.key:ro
```

oder setzen Sie andere Pfade mit `KASMIN_TLS_CERT` und `KASMIN_TLS_KEY`. Binden Sie das **Verzeichnis** statt einzelner Dateien ein, wenn ein anderes
Programm das Zertifikat erneuert, indem es die Dateien ersetzt; Kasmin übernimmt ein neues Zertifikat innerhalb von 5 Minuten ohne
Neustart. Ein Schlüssel, der nicht zum Zertifikat gehört, hält den Container mit einer Fehlermeldung an.

### Let's Encrypt

`KASMIN_TLS=letsencrypt` mit `KASMIN_PUBLIC_URL`: Der Container holt das Zertifikat und erneuert es automatisch (Prüfung zweimal
am Tag, Erneuerung 30 Tage vor dem Ablauf). Mit dieser Einstellung nehmen Sie die
[Bedingungen von Let's Encrypt](https://letsencrypt.org/repository/) an. Der Name muss auf diesen Server zeigen, und **Port 80 muss
aus dem Internet erreichbar sein**. Bis das erste Zertifikat da ist, wird ein selbst signiertes verwendet. Behalten Sie das Volume
`/var/lib/kasmin`, weil Let's Encrypt die Zahl der Zertifikate pro Woche begrenzt. Für Tests:
`KASMIN_ACME_SERVER=https://acme-staging-v02.api.letsencrypt.org/directory`.

Der Name kommt aus der öffentlichen Adresse **in der Datenbank**; wenn Sie auf eine andere Adresse umziehen, ändern Sie sie unter *Administration → Globale Einstellungen →
System* und starten Sie den Container neu.

### Hinter einem Reverse Proxy

Das Image hat **keinen eigenen Webserver vor PHP**: Apache mit `mod_php` antwortet direkt auf den Ports 80 und 443, ohne
`mod_remoteip`. PHP sieht die Adresse der Verbindung, und nur Kasmin entscheidet, welchen weitergeleiteten Kopfzeilen es glaubt –
nach denselben Regeln wie auf jedem Server ([Hosting → Reverse-Proxys und Cloudflare](../operations/hosting.md#reverse-proxy)). Das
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

- **Die Einstellung** *Administration → Globale Einstellungen → Proxy*: die Art (Traefik, Caddy, nginx …) und die Adresse oder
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

### Weitere Zertifizierungsstellen

Zertifikate einer internen Zertifizierungsstelle (z. B. für Ihren Mailserver): Binden Sie `*.crt`-Dateien unter
`/usr/local/share/ca-certificates` ein.

## Das Image prüfen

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
