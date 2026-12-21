# Proxy-Konfigurationen

Ein **Reverse-Proxy** nimmt die Anfragen der Browser entgegen und reicht sie an Kasmin weiter – Cloudflare, ein eigener Webserver
(nginx, Apache, Caddy, Traefik, HAProxy) oder beides hintereinander. Kasmin kennt zwei Arten: **Cloudflare** und **Eigener Proxy**
(jeder eigene Webserver). Diese Seite zeigt für jeden Proxy, **was in Kasmin einzustellen ist** und **eine Konfiguration des
Proxys** zum Ausgehen; der längste Abschnitt ist der häufige Fall
**Cloudflare → eigenes nginx → Kasmin**. Warum die Einstellungen wichtig sind, wie Kasmin die Kopfzeilen liest und
welche Prüfungen laufen, steht unter [Hosting → Reverse-Proxys und Cloudflare](requirements.md#reverse-proxy); der Container unter
[Docker → Hinter einem Reverse Proxy](../docker.md#hinter-einem-reverse-proxy).

## Was in Kasmin einzustellen ist

Zwei Stellen, die zusammenwirken ([Einzelheiten](requirements.md#kasmin_trusted_proxies-und-die-einstellung)):

- **Die Einstellung** *Administration → Globale Einstellungen → Technik* (Administrator:innen): *Betrieb hinter einem Proxy?*, die
  **Art** – *Cloudflare* oder *Eigener Proxy* – und bei einem eigenen Proxy die **Adressen**, von denen aus er verbindet. Die Art
  entscheidet, welchen Kopfzeilen Kasmin glaubt. Nicht über die REST-API oder MCP.
- **`KASMIN_TRUSTED_PROXIES`** – eine Zeile in `.env` von Kasmin (auf Webhosting per FTP) oder eine Variable des Containers: weitere
  Adressen, deren Kopfzeilen zählen, mit den Kopfzeilen der gewählten Art. Nötig, wenn ein eigener Proxy **hinter** Cloudflare
  steht, denn die Einstellung *Cloudflare* hat kein Feld für Adressen.

| Lage | Art | Adressen (Einstellung) | `KASMIN_TRUSTED_PROXIES` |
|---|---|---|---|
| kein Proxy, Kasmin antwortet den Browsern selbst | aus | – | leer |
| normales Webhosting, der Hoster hat einen vorgeschalteten Server | aus (fragen Sie das Hosting, ob er die Besucher:innen weitergibt) | – | leer |
| Cloudflare direkt vor Kasmin | Cloudflare | – (die Liste von Cloudflare) | leer |
| nginx, Apache oder Caddy auf demselben Server | Eigener Proxy | `127.0.0.1` | leer |
| Caddy oder Traefik in Docker | Eigener Proxy | das Docker-Netz, z. B. `172.30.0.0/24` | leer (oder dasselbe Netz) |
| HAProxy oder ein anderer Proxy auf einem anderen Server | Eigener Proxy | seine Adresse, z. B. `10.0.0.5` | leer |
| **Cloudflare → nginx → Kasmin** | **Cloudflare** | – | **die Adresse von nginx**, z. B. `127.0.0.1` |

Eine Zeile in `.env` zählt ab der nächsten Anfrage. In allen Beispielen lauscht Kasmin auf `127.0.0.1:8080` (sein eigener Webserver
oder der Container), und der Proxy stellt HTTPS für `verein.example.org` bereit.

## Cloudflare direkt vor Kasmin

Kasmin auf Webhosting oder in einem Container, die Domain bei Cloudflare mit der orangen Wolke (*Proxied*):

1. Cloudflare: *SSL/TLS → Overview* → **Full (strict)**. Kasmin braucht ein gültiges Zertifikat (das des Hostings, Let's Encrypt
   oder ein *Origin-Zertifikat* von Cloudflare).
2. Kasmin: *Globale Einstellungen → Technik* → *Betrieb hinter einem Proxy?* an, Art **Cloudflare**, speichern. Kasmin holt die
   Adressliste von Cloudflare sofort (die Seite sagt, ob es geklappt hat) und ab dann einmal am Tag.
3. `KASMIN_TRUSTED_PROXIES` bleibt leer.

Cloudflare setzt `CF-Connecting-IP` und `X-Forwarded-Proto` selbst und überschreibt, was der Browser gesendet hat; mehr braucht es
nicht. Kasmin glaubt ihnen nur von den Adressbereichen von Cloudflare.

## nginx

nginx sendet von selbst **keine** weitergeleitete Kopfzeile. Im `server`-Block der Seite:

```nginx
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name verein.example.org;
    ssl_certificate     /etc/letsencrypt/live/verein.example.org/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/verein.example.org/privkey.pem;

    client_max_body_size 20m;     # Uploads (Belege, Importe): mindestens die Grenze von PHP
    proxy_read_timeout   300s;    # der Cronjob über seine Webadresse darf bis zu 240 Sekunden laufen

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host              $host;
        proxy_set_header X-Real-IP         $remote_addr;
        proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

Kasmin: Art **Eigener Proxy**, Adressen `127.0.0.1`. Kasmin liest `X-Forwarded-For` von rechts und überspringt die Adresse von nginx;
`X-Real-IP` zählt nur, wenn `X-Forwarded-For` fehlt – setzen Sie also `X-Forwarded-For` wie oben. Der Host kommt aus der
Kopfzeile `Host` – behalten Sie `proxy_set_header Host $host`.

## Apache (mod_proxy)

mod_proxy sendet `X-Forwarded-For`, `X-Forwarded-Host` und `X-Forwarded-Server` von selbst, aber **nicht** das Schema. Mit den
Modulen `mod_proxy`, `mod_proxy_http` und `mod_headers`, im `<VirtualHost *:443>`:

```apache
ProxyPreserveHost On
ProxyPass        / http://127.0.0.1:8080/
ProxyPassReverse / http://127.0.0.1:8080/
ProxyTimeout     300
RequestHeader set X-Forwarded-Proto "https"
```

Kasmin: Art **Eigener Proxy**, Adressen `127.0.0.1`. Apache *hängt* an die Kopfzeilen an, die der Browser gesendet hat; Kasmin
nimmt von jeder den letzten Wert – den, den Apache dazugeschrieben hat. `ProxyPreserveHost On` ist nötig: Kasmin nimmt den Host aus
der Kopfzeile `Host`, nicht aus `X-Forwarded-Host`.

## Caddy

`reverse_proxy` sendet `X-Forwarded-For`, `X-Forwarded-Proto` und `X-Forwarded-Host` von selbst und holt sich das Zertifikat selbst:

```text
verein.example.org {
    reverse_proxy 127.0.0.1:8080
}
```

Kasmin: Art **Eigener Proxy**, Adressen `127.0.0.1` (Caddy in Docker: sein Netz, wie bei Traefik).

## Traefik

Traefik sendet `X-Forwarded-For`, `X-Forwarded-Proto` und `X-Forwarded-Host` von selbst. Geben Sie dem Netz in Docker einen festen
Bereich, damit es sich nennen lässt:

```yaml
services:
  kasmin:
    image: ghcr.io/kasmin-org/kasmin:latest
    environment:
      KASMIN_TLS: "off"                          # Traefik stellt HTTPS bereit
      KASMIN_TRUSTED_PROXIES: "172.30.0.0/24"    # wirkt schon vor der ersten Anmeldung
    labels:
      traefik.enable: "true"
      traefik.http.routers.kasmin.rule: Host(`verein.example.org`)
      traefik.http.routers.kasmin.tls.certresolver: letsencrypt
      traefik.http.services.kasmin.loadbalancer.server.port: "80"
    networks: [proxy]
  traefik:
    image: traefik:v3
    networks: [proxy]
    # … Entry Points, der Certificate Resolver
networks:
  proxy:
    ipam:
      config:
        - subnet: 172.30.0.0/24
```

Kasmin: Art **Eigener Proxy**, Adressen `172.30.0.0/24`. Veröffentlichen Sie Port 80 des Containers nie ins Internet
([warum](../docker.md#hinter-einem-reverse-proxy)).

## HAProxy

`option forwardfor` sendet `X-Forwarded-For`; das Schema braucht eine eigene Zeile. Das **PROXY-Protokoll** (`send-proxy`) wird nicht
unterstützt.

```text
frontend web
    bind :443 ssl crt /etc/haproxy/verein.example.org.pem
    timeout client 300s
    default_backend kasmin
backend kasmin
    option forwardfor
    http-request set-header X-Forwarded-Proto https if { ssl_fc }
    timeout server 300s
    server kasmin 10.0.0.20:8080
```

Kasmin: Art **Eigener Proxy**, Adressen: die Adresse, von der aus HAProxy verbindet, z. B. `10.0.0.5`.

## Ein anderer Reverse-Proxy

Art **Eigener Proxy**, mit seinen Adressen. Der Proxy muss `X-Forwarded-For` (empfohlen; Kasmin liest den Eintrag des Proxys, `X-Real-IP` nur, wenn
`X-Forwarded-For` fehlt) und `X-Forwarded-Proto` selbst
**setzen** und die Kopfzeile `Host` unverändert weitergeben – ein Proxy, der nur weiterreicht, was der Browser gesendet hat, lässt
jede Person jede beliebige Adresse behaupten. Die Standard-Kopfzeile `Forwarded` (RFC 7239) und das PROXY-Protokoll werden nicht
gelesen.

## Cloudflare → eigenes nginx → Kasmin

Die Domain liegt bei Cloudflare (orange Wolke); Cloudflare verbindet sich mit **Ihrem nginx**, das die Anfrage an Kasmin auf demselben
Server (oder in einem Container) weiterreicht. Kasmin sieht jede Verbindung von nginx kommen; es darf die Besucher:innen **nur** aus
dem erfahren, was Cloudflare gesagt hat, und nie von jemandem, der nginx an Cloudflare vorbei erreicht.

```text
 Browser 203.0.113.7 ──► Cloudflare 173.245.48.10 ──────► nginx (443) ──────────────────────► Kasmin 127.0.0.1:8080
                         setzt CF-Connecting-IP: 203.0.113.7 real_ip: Besucher 203.0.113.7    REMOTE_ADDR 127.0.0.1 = KASMIN_TRUSTED_PROXIES
                              X-Forwarded-For: 203.0.113.7   (nur aus Bereichen von Cloudfl.)  Art Cloudflare:
                              X-Forwarded-Proto: https       reicht CF-Connecting-IP weiter      letzte X-Forwarded-For 173.245.48.10
                                                             X-Forwarded-For: 203.0.113.7,       ist Cloudflare → Besucher 203.0.113.7,
                                                                              173.245.48.10      https, „über Cloudflare“
                                                             X-Forwarded-Proto: https
                                                             X-Forwarded-Host / Host: verein.example.org

 Angreifer 198.51.100.9 ────────────────────────────────► nginx (443)  sendet CF-Connecting-IP: 10.0.0.1
                                                             real_ip: nicht von Cloudflare → bleibt 198.51.100.9
                                                             X-Forwarded-For: …, 198.51.100.9 ──► Kasmin: 198.51.100.9 ist keine
                                                                                                  Adresse von Cloudflare → Kopfzeile
                                                                                                  ignoriert, zählt als 127.0.0.1
```

### In Kasmin

1. *Globale Einstellungen → Technik*: *Betrieb hinter einem Proxy?* an, Art **Cloudflare**, speichern (die Liste von Cloudflare wird
   sofort geholt).
2. `KASMIN_TRUSTED_PROXIES=127.0.0.1` in `.env` von Kasmin – die Adresse, von der aus nginx verbindet. Kasmin im Container: die
   Variable des Containers mit der Adresse oder dem Netz von nginx (z. B. `172.30.0.0/24`).

Damit nimmt Kasmin `CF-Connecting-IP` aus einer Anfrage von nginx **nur**, wenn die Adresse, von der nginx die Anfrage bekommen hat –
die letzte in `X-Forwarded-For` –, eine von Cloudflare ist. Es weiß auch, dass die Anfrage über Cloudflare kam: Der Cronjob über seine
Webadresse antwortet dann innerhalb von 90 Sekunden ([Cloudflare bricht nach 100 ab](requirements.md#hinter-cloudflare-100-sekunden)), und
die Prüfungen *Anfragen kommen über Cloudflare* / *Anfragen kommen direkt statt über Cloudflare* funktionieren.

### In nginx

Die Bereiche von Cloudflare, in einer eigenen Datei (von [cloudflare.com/ips](https://www.cloudflare.com/ips/), Stand Dezember 2026 –
sie ändern sich ab und zu, siehe unten):

```nginx
# /etc/nginx/snippets/cloudflare-real-ip.conf
set_real_ip_from 173.245.48.0/20;
set_real_ip_from 103.21.244.0/22;
set_real_ip_from 103.22.200.0/22;
set_real_ip_from 103.31.4.0/22;
set_real_ip_from 141.101.64.0/18;
set_real_ip_from 108.162.192.0/18;
set_real_ip_from 190.93.240.0/20;
set_real_ip_from 188.114.96.0/20;
set_real_ip_from 197.234.240.0/22;
set_real_ip_from 198.41.128.0/17;
set_real_ip_from 162.158.0.0/15;
set_real_ip_from 104.16.0.0/13;
set_real_ip_from 104.24.0.0/14;
set_real_ip_from 172.64.0.0/13;
set_real_ip_from 131.0.72.0/22;
set_real_ip_from 2400:cb00::/32;
set_real_ip_from 2606:4700::/32;
set_real_ip_from 2803:f800::/32;
set_real_ip_from 2405:b500::/32;
set_real_ip_from 2405:8100::/32;
set_real_ip_from 2a06:98c0::/29;
set_real_ip_from 2c0f:f248::/32;
real_ip_header    CF-Connecting-IP;
real_ip_recursive off;
```

Die Seite (`http`-Kontext von nginx, z. B. `/etc/nginx/conf.d/verein.example.org.conf`):

```nginx
# X-Forwarded-For für Kasmin: was Cloudflare gesendet hat, dann die Adresse, von der nginx die Anfrage bekommen hat – der
# Server von Cloudflare. $realip_remote_addr ist diese Adresse auch, nachdem real_ip $remote_addr durch den Besucher ersetzt hat.
map $http_x_forwarded_for $kasmin_forwarded_for {
    ""      $realip_remote_addr;
    default "$http_x_forwarded_for, $realip_remote_addr";
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name verein.example.org;
    # Cloudflare „Full (strict)“: ein Origin-Zertifikat von Cloudflare oder Let's Encrypt.
    ssl_certificate     /etc/nginx/tls/verein.example.org.pem;
    ssl_certificate_key /etc/nginx/tls/verein.example.org.key;

    include /etc/nginx/snippets/cloudflare-real-ip.conf;   # $remote_addr = Besucher, nur für die Bereiche von Cloudflare

    client_max_body_size 20m;     # Uploads (Belege, Importe): mindestens die Grenze von PHP
    proxy_read_timeout   120s;    # über Cloudflare endet eine Anfrage nach 100 s; Kasmin antwortet rechtzeitig

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host              $host;
        proxy_set_header X-Forwarded-Host  $host;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-For   $kasmin_forwarded_for;
        # CF-Connecting-IP geht unverändert weiter: nginx reicht jede Kopfzeile der Anfrage weiter, die hier nicht gesetzt wird.
    }
}

server {   # einfaches HTTP leitet nur um (Cloudflare „Always use HTTPS“ tut dasselbe)
    listen 80;
    listen [::]:80;
    server_name verein.example.org;
    return 301 https://$host$request_uri;
}
```

Was die Zeilen tun:

- `real_ip_header CF-Connecting-IP` mit `set_real_ip_from`: nginx selbst (sein Zugriffsprotokoll, `limit_req`, `allow`/`deny`) sieht
  die Besucher:innen – aber **nur** bei Verbindungen aus den Bereichen von Cloudflare; von allen anderen ändert die Kopfzeile nichts.
- `X-Forwarded-For` endet mit `$realip_remote_addr`, dem Server von Cloudflare. Das ist die Adresse, die Kasmin mit der Liste von
  Cloudflare vergleicht; `$proxy_add_x_forwarded_for` würde stattdessen den Besucher anhängen, und Kasmin würde dann
  `CF-Connecting-IP` ignorieren.
- `X-Forwarded-Proto $scheme` ergibt `https` (nginx stellt es bereit); `Host` und `X-Forwarded-Host` behalten `verein.example.org`. Bei
  der Art Cloudflare liest Kasmin den Host aus `Host`.
- `proxy_read_timeout 120s`: Der Standard von nginx (60 s) würde einen Aufruf des Cronjobs über seine Webadresse beenden, dem Kasmin
  über Cloudflare 90 Sekunden gibt.

**Nur Cloudflare an nginx lassen** (empfohlen): eine Firewall, die Port 443 nur für die Bereiche von Cloudflare öffnet. Kasmin
ignoriert ein an Cloudflare vorbei gesendetes `CF-Connecting-IP` ohnehin, aber so eine Anfrage erreicht Kasmin trotzdem – sie zählt
mit der Adresse von nginx. Ein Cron-Dienst muss dann die Adresse über Cloudflare aufrufen (oder die Kommandozeile,
[Cronjob](../overview.md#der-cronjob-erforderlich)).

**Die Liste aktuell halten.** Kasmin holt die Bereiche von Cloudflare jeden Tag selbst, nginx nicht. Ein kleiner Auftrag auf dem
Server, z. B. wöchentlich:

```sh
#!/bin/sh
# /etc/cron.weekly/cloudflare-real-ip – schreibt die Bereiche von Cloudflare für nginx und lädt es neu
set -e
out=/etc/nginx/snippets/cloudflare-real-ip.conf
tmp=$(mktemp)
for list in ips-v4 ips-v6; do
  curl -fsS "https://www.cloudflare.com/$list" | sed -n 's|^\([0-9a-fA-F:.]*/[0-9]*\)$|set_real_ip_from \1;|p' >> "$tmp"
done
grep -q set_real_ip_from "$tmp" || exit 1        # nie eine leere Liste schreiben
printf 'real_ip_header    CF-Connecting-IP;\nreal_ip_recursive off;\n' >> "$tmp"
mv "$tmp" "$out" && chmod 644 "$out" && nginx -t && systemctl reload nginx
```

**Ein anderer Weg: die Art Eigener Proxy.** Ohne `map`, mit `X-Real-IP $remote_addr` und `X-Forwarded-For $proxy_add_x_forwarded_for` (wie
unter [nginx](#nginx)) und den real_ip-Zeilen oben reicht nginx die Besucher:innen selbst weiter; dann wählen Sie die Art **Eigener
Proxy** mit der Adresse `127.0.0.1` und lassen `KASMIN_TRUSTED_PROXIES` leer. Die Adresse der Besucher:innen ist dieselbe, aber Kasmin weiß
nicht mehr, dass eine Anfrage über Cloudflare kam: Der Cronjob über seine Webadresse behält sein volles Budget (bis zu 240 Sekunden),
und Cloudflare kann ihn nach 100 Sekunden mit Fehler 524 beenden. Nehmen Sie lieber die Art Cloudflare.

## Im Systemstatus prüfen

*Administration → System → Systemstatus*, Zeile **Reverse-Proxy** ([Systemstatus](../../administration/system.md#den-systemstatus-lesen)):

```text
Reverse-Proxy   ok   Cloudflare: 22 Adressbereiche vom 05.12.2026; vertraute Kopfzeilen: CF-Connecting-IP, X-Forwarded-Proto.
                     Zusätzlich KASMIN_TRUSTED_PROXIES: 127.0.0.1.
```

- *Kein Proxy eingestellt: Kasmin verwendet die Adresse der Verbindung* – die Einstellung ist aus und die Variable leer.
- *Cloudflare ist gewählt, aber Kasmin hat noch keine Liste seiner Adressen* (Warnung) – der Server erreicht `api.cloudflare.com`
  nicht.
- *KASMIN_TRUSTED_PROXIES enthält Einträge, die keine Adressen sind* (Warnung) – ein Tippfehler in der Variable.
- Die Warnungen *Anfragen kommen über Cloudflare* und *Anfragen kommen direkt statt über Cloudflare* erscheinen darunter, wenn die
  Einstellung nicht zu den Anfragen des letzten Tages passt; *An Cloudflare vorbei erreichbar* (Info) sagt nur, dass Anfragen auf
  beiden Wegen kamen ([die Prüfungen](requirements.md#passt-die-einstellung-die-prüfungen)).

Prüfen Sie dann eine Anfrage: Melden Sie sich an (oder ab und wieder an) und öffnen Sie *Administration → Audit-Protokoll*, Aktion
`login.succeeded`, und seine Details (oder blenden Sie die Spalte *IP* ein). Die IP-Adresse muss **Ihre** Adresse sein, wie sie eine
Seite wie *Wie ist meine IP* zeigt – nicht `127.0.0.1` (nginx: der Einstellung oder `KASMIN_TRUSTED_PROXIES` fehlt die Adresse von
nginx) und keine Adresse von Cloudflare wie `172.70.…` oder `162.158.…` (die Art passt nicht, oder nginx beendet `X-Forwarded-For`
mit dem Besucher statt mit `$realip_remote_addr`).
