# Proxy-Konfigurationen

Ein Reverse-Proxy nimmt die Anfragen der Browser entgegen und reicht sie an Kasmin weiter: Cloudflare, ein eigener Webserver (nginx, Apache, Caddy, Traefik,
HAProxy) oder beides hintereinander. Warum die Einstellung wichtig ist und wie Kasmin die Kopfzeilen liest, steht unter
[Reverse-Proxys und Cloudflare](requirements.md#reverse-proxy). Auf einfachem Webspace brauchen Sie nichts davon. In allen Beispielen lauscht Kasmin auf
`127.0.0.1:8080`, und der Proxy stellt HTTPS für `verein.example.org` bereit.

## Was in Kasmin einzustellen ist

Zwei Stellen wirken zusammen: *Administration → Globale Einstellungen → Technik* (*Betrieb hinter einem Proxy?*, **Art** *Cloudflare* oder *Eigener Proxy*, bei
einem eigenen Proxy seine **Adressen**) und die Variable `KASMIN_TRUSTED_PROXIES` in `.env` oder im Container ([Zusammenspiel](requirements.md#kasmin_trusted_proxies-und-die-einstellung)).

| Lage | Art | Adressen | `KASMIN_TRUSTED_PROXIES` |
|---|---|---|---|
| kein Proxy, normales Webhosting | aus | – | leer |
| Cloudflare direkt vor Kasmin | Cloudflare | – | leer |
| nginx, Apache oder Caddy auf demselben Server | Eigener Proxy | `127.0.0.1` | leer |
| Caddy oder Traefik in Docker | Eigener Proxy | das Docker-Netz, z. B. `172.30.0.0/24` | leer |
| Proxy auf einem anderen Server | Eigener Proxy | seine Adresse, z. B. `10.0.0.5` | leer |
| **Cloudflare → nginx → Kasmin** | **Cloudflare** | – | **Adresse von nginx**, z. B. `127.0.0.1` |

## Cloudflare direkt vor Kasmin

1. Cloudflare: *SSL/TLS → Overview* → **Full (strict)**; Kasmin braucht ein gültiges Zertifikat (des Hostings, Let's Encrypt oder ein *Origin-Zertifikat*).
2. Kasmin: *Betrieb hinter einem Proxy?* an, Art **Cloudflare**, speichern. Kasmin holt die Adressliste sofort und danach täglich.

Cloudflare setzt `CF-Connecting-IP` und `X-Forwarded-Proto` selbst; mehr braucht es nicht.

## nginx

nginx sendet von selbst keine weitergeleitete Kopfzeile:

```nginx
server {
    listen 443 ssl;
    http2 on;
    server_name verein.example.org;
    ssl_certificate     /etc/letsencrypt/live/verein.example.org/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/verein.example.org/privkey.pem;

    client_max_body_size 20m;     # Uploads: mindestens die Grenze von PHP
    proxy_read_timeout   300s;    # der Web-Cron darf bis zu 240 Sekunden laufen

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host              $host;
        proxy_set_header X-Real-IP         $remote_addr;
        proxy_set_header X-Forwarded-For   $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

Kasmin: Art **Eigener Proxy**, Adressen `127.0.0.1`. Setzen Sie `X-Forwarded-For` wie oben (`X-Real-IP` zählt nur ohne ihn) und behalten Sie `Host`.

## Apache (mod_proxy)

mod_proxy sendet `X-Forwarded-For` selbst, aber nicht das Schema. Mit `mod_proxy`, `mod_proxy_http` und `mod_headers` im `<VirtualHost *:443>`:

```apache
ProxyPreserveHost On
ProxyPass        / http://127.0.0.1:8080/
ProxyPassReverse / http://127.0.0.1:8080/
ProxyTimeout     300
RequestHeader set X-Forwarded-Proto "https"
```

Kasmin: Art **Eigener Proxy**, Adressen `127.0.0.1`. `ProxyPreserveHost On` ist nötig: Kasmin nimmt den Host aus `Host`.

## Caddy

```text
verein.example.org {
    reverse_proxy 127.0.0.1:8080
}
```

Caddy sendet alles Nötige und holt sein Zertifikat selbst. Kasmin: Art **Eigener Proxy**, Adressen `127.0.0.1` (in Docker sein Netz).

## Traefik

Geben Sie dem Docker-Netz einen festen Bereich, damit er sich nennen lässt:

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
    # … Entry Points, Certificate Resolver
networks:
  proxy:
    ipam:
      config:
        - subnet: 172.30.0.0/24
```

Kasmin: Art **Eigener Proxy**, Adressen `172.30.0.0/24`. Veröffentlichen Sie Port 80 des Containers nie ins Internet.

## HAProxy

`option forwardfor` sendet `X-Forwarded-For`, das Schema braucht eine Zeile. Das PROXY-Protokoll (`send-proxy`) wird nicht gelesen.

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

Kasmin: Art **Eigener Proxy**, Adressen: die Adresse, von der HAProxy verbindet, z. B. `10.0.0.5`.

**Ein anderer Proxy:** Art *Eigener Proxy* mit seinen Adressen; er muss `X-Forwarded-For` und `X-Forwarded-Proto` selbst setzen (nicht nur weiterreichen, was der
Browser sendet) und `Host` unverändert weitergeben.

## Cloudflare → eigenes nginx → Kasmin

Die Domain liegt bei Cloudflare (orange Wolke), Cloudflare verbindet sich mit Ihrem nginx, und das reicht an Kasmin weiter. Kasmin darf die Besucher:innen nur aus dem erfahren, was
Cloudflare gesagt hat, nie von jemandem, der nginx an Cloudflare vorbei erreicht.

**In Kasmin:** *Betrieb hinter einem Proxy?* an, Art **Cloudflare**, speichern; dazu `KASMIN_TRUSTED_PROXIES=127.0.0.1` in `.env` (im Container: die Adresse oder das Netz von
nginx). Kasmin nimmt `CF-Connecting-IP` dann nur, wenn die Adresse, von der nginx die Anfrage bekam – die letzte in `X-Forwarded-For` – eine von Cloudflare ist. Außerdem weiß es,
dass die Anfrage über Cloudflare kam: Der Web-Cron antwortet innerhalb von 90 Sekunden ([Cloudflare bricht nach 100 ab](requirements.md#hinter-cloudflare-100-sekunden)), und die
[Prüfungen](requirements.md#passt-die-einstellung-die-prüfungen) funktionieren.

**In nginx** stehen die Bereiche von Cloudflare in einer eigenen Datei (Liste: [cloudflare.com/ips](https://www.cloudflare.com/ips/)):

```nginx
# /etc/nginx/snippets/cloudflare-real-ip.conf
set_real_ip_from 173.245.48.0/20;
set_real_ip_from 103.21.244.0/22;
# … alle Bereiche von cloudflare.com/ips, IPv4 und IPv6
real_ip_header    CF-Connecting-IP;
real_ip_recursive off;
```

Die Seite, im `http`-Kontext:

```nginx
# X-Forwarded-For für Kasmin: was Cloudflare gesendet hat, dann die Adresse, von der nginx die Anfrage bekam (Cloudflare).
map $http_x_forwarded_for $kasmin_forwarded_for {
    ""      $realip_remote_addr;
    default "$http_x_forwarded_for, $realip_remote_addr";
}

server {
    listen 443 ssl;
    http2 on;
    server_name verein.example.org;
    ssl_certificate     /etc/nginx/tls/verein.example.org.pem;   # Cloudflare „Full (strict)“: Origin-Zertifikat oder Let's Encrypt
    ssl_certificate_key /etc/nginx/tls/verein.example.org.key;

    include /etc/nginx/snippets/cloudflare-real-ip.conf;

    client_max_body_size 20m;
    proxy_read_timeout   120s;    # Kasmin gibt dem Web-Cron über Cloudflare höchstens 90 s

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host              $host;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_set_header X-Forwarded-For   $kasmin_forwarded_for;
        # CF-Connecting-IP geht unverändert weiter.
    }
}
```

`real_ip_header` mit `set_real_ip_from` lässt nginx selbst (Zugriffsprotokoll, `limit_req`) die Besucher:innen sehen, aber nur bei Verbindungen aus den Bereichen von Cloudflare.
`X-Forwarded-For` endet mit `$realip_remote_addr`, der Adresse von Cloudflare: Das vergleicht Kasmin mit seiner Liste; `$proxy_add_x_forwarded_for` hängte stattdessen die Besucher:innen an,
und Kasmin ignorierte `CF-Connecting-IP`.

**Nur Cloudflare an nginx lassen** (empfohlen): Die Firewall öffnet Port 443 nur für die Bereiche von Cloudflare. Ein Cron-Dienst ruft die Adresse dann über Cloudflare auf, oder Sie
nehmen die Kommandozeile ([Cronjob](../cron.md)).

**Die Liste aktuell halten:** Kasmin holt die Bereiche selbst, nginx nicht. Ein wöchentlicher Auftrag, der die Datei neu schreibt:

```sh
#!/bin/sh
# /etc/cron.weekly/cloudflare-real-ip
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

**Anderer Weg:** Art *Eigener Proxy* mit Adresse `127.0.0.1`, ohne `map`, mit `X-Forwarded-For $proxy_add_x_forwarded_for` und den real_ip-Zeilen. Die Adresse der Besucher:innen stimmt
dann auch, aber Kasmin weiß nicht mehr, dass die Anfrage über Cloudflare kam: Der Web-Cron behält sein volles Budget, und Cloudflare kann ihn nach 100 Sekunden mit Fehler 524 beenden.
Nehmen Sie lieber die Art Cloudflare.

## Im Systemstatus prüfen

*Administration → Systemstatus*, Zeile **Reverse-Proxy**, nennt z. B. *Cloudflare: 22 Adressbereiche vom 05.12.2026; vertraute Kopfzeilen: CF-Connecting-IP, X-Forwarded-Proto.*
Warnungen: *Cloudflare ist gewählt, aber Kasmin hat noch keine Liste seiner Adressen* (der Server erreicht `api.cloudflare.com` nicht) und *KASMIN_TRUSTED_PROXIES enthält Einträge, die keine
Adressen sind* (Tippfehler). Dazu kommen die [Prüfungen](requirements.md#passt-die-einstellung-die-prüfungen).

Prüfen Sie dann eine Anfrage: Melden Sie sich an und öffnen Sie *Administration → Audit-Protokoll*; blenden Sie die Spalte *IP* ein. Sie muss **Ihre** Adresse zeigen, nicht
`127.0.0.1` (der Einstellung oder der Variable fehlt die Adresse von nginx) und keine von Cloudflare wie `172.70.…` (die Art passt nicht, oder `X-Forwarded-For` endet mit den
Besucher:innen statt mit `$realip_remote_addr`).
