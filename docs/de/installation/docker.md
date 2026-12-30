# Installation mit Docker

## Wofür ist das?

Mit Docker laufen Kasmin und seine Datenbank in zwei Containern auf einem eigenen Server. Der Container holt sich sein HTTPS-Zertifikat von Let’s Encrypt und startet die Zeitsteuerung selbst: **Ein Cronjob ist nicht nötig.**

## Wann nehme ich es, wann etwas anderes?

Nehmen Sie Docker, wenn Sie einen eigenen Server mit Docker und Docker Compose haben, einen Domainnamen, der auf ihn zeigt, und die Ports **80 und 443** offen sind. Haben Sie nur Webspace bei einem Hoster, nehmen Sie [Webspace Schritt für Schritt](web-hosting.md).

## Beispiel

Der Musikverein Musterdorf betreibt einen kleinen Server. Kasmin soll unter `https://club.example.org` laufen, gesendet wird über das Postfach `office@example.org`.

## So geht’s

### 1. Die Dateien anlegen

Das Repository enthält eine fertige Datei [`compose.yaml`](https://github.com/kasmin-org/kasmin/blob/main/compose.yaml). Legen Sie auf dem Server einen Ordner an, speichern Sie sie dort und legen Sie zwei Passwortdateien an:

```sh
mkdir kasmin && cd kasmin
curl -fsSLO https://raw.githubusercontent.com/kasmin-org/kasmin/main/compose.yaml
mkdir secrets
printf '%s' 'ein langes zufälliges Datenbank-Passwort' > secrets/db_password
printf '%s' 'das Passwort Ihres Postfachs' > secrets/mail_password
chmod 600 secrets/*
```

Die Passwörter bleiben in Dateien (**Docker-Secrets**). Sie stehen nicht in `compose.yaml` und nicht im Protokoll.

### 2. Die markierten Werte ändern

Öffnen Sie `compose.yaml` und ändern Sie die Zeilen mit „← change“:

| Variable | Bedeutung | Beispiel |
| --- | --- | --- |
| `KASMIN_PUBLIC_URL` | die Adresse von Kasmin; sie muss auf diesen Server zeigen | `https://club.example.org` |
| `KASMIN_LETSENCRYPT_EMAIL` | dorthin schreibt Let’s Encrypt wegen des Zertifikats | `office@example.org` |
| `KASMIN_MAIL_HOST` | Postausgangsserver des Postfachs | `mail.example.org` |
| `KASMIN_MAIL_USERNAME` | Benutzername des Postfachs | `office@example.org` |
| `KASMIN_MAIL_FROM_ADDRESS` | Absender jeder Mail | `office@example.org` |

Die Mailwerte füllen die Installation aus, und ohne sie kommt kein Anmeldelink an. Später ändern Administratorinnen und Administratoren das Mailkonto in Kasmin ([E-Mail-Versand](mail-server.md)). Mit `KASMIN_MAIL_ENCRYPTION` wählen Sie `ssl` (Port 465) oder `tls` (STARTTLS, Port 587).

### 3. Starten

```sh
docker compose up -d
docker logs -f kasmin
```

Der erste Start dauert ein bis zwei Minuten. Das Protokoll endet mit einer Zeile wie `[kasmin] Not installed yet: open https://club.example.org/install?token=3f9c0a… in the browser`. Mit `Strg+C` verlassen Sie das Protokoll. Der Container läuft weiter.

### 4. Im Browser installieren

1. Öffnen Sie die Adresse **mit dem Token** aus dem Protokoll.
2. Die Seite *Kasmin installieren* fragt wie beim Webspace nach der Organisation, der ersten Person mit Administrationsrechten, dem E-Mail-Versand und den Inhalten ([die Schritte 4 bis 7](web-hosting.md#4-die-organisation-eintragen)). Die Felder sind schon mit Ihren Werten gefüllt. Beim E-Mail-Versand fehlt nur noch der Code: Klicken Sie **Code senden**, und tragen Sie die sechs Ziffern aus der Mail ein.
3. Kreuzen Sie den Haftungsausschluss an und klicken Sie **Installieren**.

Ohne Browser installiert sich der Container selbst, wenn Sie `KASMIN_ORGANISATION` und `KASMIN_ADMIN_EMAIL` setzen (dazu `KASMIN_ADMIN_FIRST_NAME`, `KASMIN_ADMIN_LAST_NAME`, `KASMIN_LOCALE`, `KASMIN_TEMPLATE`, `KASMIN_ORGANISATION_COUNTRY`). Den Haftungsausschluss und die Mailadresse bestätigt dann später eine Person mit Administrationsrechten.

### 5. Aktualisieren und Befehle ausführen

- **Aktualisieren:** `docker compose pull && docker compose up -d`. Das neue Image aktualisiert die Datenbank beim ersten Start, vorher mit einer Sicherung im Volume `storage`. Ein Update in Kasmin selbst gibt es in Docker nicht. Mehr: [Aktualisieren](upgrading.md).
- **Befehle:** `docker exec kasmin kasmin kasmin:status`
- **Sichern:** Sichern Sie das Volume `storage`: Es enthält Uploads, Sicherungen und den Schlüssel der Installation ([Sichern](backup.md)).

## Gut zu wissen

- **Einstellungen:** Der Container liest nur, was vor der ersten Anmeldung feststehen muss (Adresse, Antworten der Installation, Mailserver). Alles andere stellen Sie danach in Kasmin ein. Weicht eine Variable später von Kasmin ab, schreibt jeder Start eine Warnung ins Protokoll, ändert aber nichts. Eine Variable, die es nicht mehr gibt, meldet der Start ebenfalls (*… is no longer read*).
- **Eigenes Zertifikat:** Setzen Sie `KASMIN_TLS: custom` und binden Sie `fullchain.pem` nach `/certs/tls.crt` und den Schlüssel nach `/certs/tls.key` ein. Ein erneuertes Zertifikat gilt nach spätestens 5 Minuten.
- **Hinter einem Reverse Proxy** (Traefik, Caddy, nginx), der HTTPS übernimmt: Setzen Sie `KASMIN_TLS: "off"` und `KASMIN_TRUSTED_PROXIES` auf das Netz des Proxys. Machen Sie Port 80 dann nie aus dem Internet erreichbar. Fertige Beispiele: [Proxys](technical/proxies.md).
- **Datenbank:** `DB_PREFIX` (in der Beispieldatei `kasmin_`) setzen Sie vor der Installation und ändern ihn nie mehr.
- **Image prüfen:** [Signatur](technical/signature.md#das-docker-image-prüfen).

## Typische Fehler

- **Kein Zertifikat von Let’s Encrypt.** Port 80 muss unter dem Namen aus `KASMIN_PUBLIC_URL` aus dem Internet erreichbar sein. Der Container versucht es stündlich neu und nimmt bis dahin ein selbst signiertes Zertifikat.
- **Der Browser warnt vor dem Zertifikat.** Dann läuft noch das selbst signierte Zertifikat: Siehe oben.
- **Verschlüsselte Daten unlesbar nach einem Umzug.** Das Volume `storage` mit dem Schlüssel fehlte.

## Verwandte Themen

- [Aktualisieren](upgrading.md)
- [Sichern und Wiederherstellen](backup.md)
- [Proxys](technical/proxies.md)
- [Signatur prüfen](technical/signature.md)
