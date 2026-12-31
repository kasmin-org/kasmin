<?php

// Reverse-Proxys und Cloudflare: globale Einstellungen, Systemstatus, Warnungen.
return [
    'section_hint' => 'Nur nötig, wenn Kasmin auf einem eigenen Server hinter einem Reverse-Proxy oder Cloudflare läuft; auf einfachem Webspace bleibt das aus. Ob Anfragen über einen Reverse-Proxy oder Cloudflare zu Kasmin kommen. Kasmin übernimmt dann die Adresse der Besucher:innen aus den Kopfzeilen des Proxys – nur bei Anfragen vom Proxy selbst – für die Grenzen bei Anmeldungen, Codes und Formularen und für das Audit-Log.',
    'technical' => 'Technik', 'technical_hint' => 'Beides brauchen nur wenige. Im Zweifel bleibt es aus. Schalter wirken sofort.',
    'enabled' => 'Betrieb hinter einem Proxy?',
    'type' => 'Art des Proxys',
    'types' => [
        'cloudflare' => 'Cloudflare',
        'own' => 'Eigener Proxy (z. B. nginx, Apache, Caddy, Traefik, HAProxy)',
    ],
    'addresses' => 'Adressen des Proxys',
    'addresses_hint' => 'IP-Adressen oder Bereiche (CIDR), von denen der Proxy verbindet, durch Beistriche getrennt – z. B. 127.0.0.1, wenn er auf demselben Server läuft, oder 172.16.0.0/12 für ein Docker-Netz. Kasmin vertraut seinen Kopfzeilen nur von diesen Adressen.',
    'addresses_invalid' => 'Keine IP-Adresse und kein Bereich (ein Bereich höchstens /8 bei IPv4 und /16 bei IPv6): :entries',
    'addresses_too_many' => 'Höchstens :max Adressen oder Bereiche.',
    'trusts' => 'Kasmin vertraut: :headers.',
    'explain' => [
        'cloudflare' => 'Kasmin übernimmt die Adresse der Besucher:innen aus CF-Connecting-IP und das Schema aus X-Forwarded-Proto – nur bei Anfragen aus den Adressbereichen von Cloudflare, die der Cronjob jede Nacht abruft (und beim Speichern sofort einmal). Stellen Sie den SSL/TLS-Modus von Cloudflare auf „Vollständig (streng)“. Cloudflare bricht eine Anfrage nach 100 Sekunden ab.',
        'own' => 'Kasmin übernimmt die Adresse der Besucher:innen aus X-Forwarded-For (oder X-Real-IP, wenn X-Forwarded-For fehlt) und das Schema aus X-Forwarded-Proto – nur von den Adressen unten. Der Proxy muss diese Kopfzeilen selbst setzen und den Host unverändert weitergeben (Apache: ProxyPreserveHost On). Beispiele für jeden Proxy stehen in der Dokumentation.',
    ],
    'docs' => 'Dokumentation: Reverse-Proxys und Cloudflare',
    'configurations' => 'Konfigurationen des Proxys (Beispiele)',
    'fetched' => 'Die Adressliste von Cloudflare wurde abgerufen (:count Bereiche).',
    'fetch_failed' => 'Die Adressliste von Cloudflare konnte nicht abgerufen werden (:error). Bis Kasmin eine hat, vertraut es keiner Kopfzeile von Cloudflare; der Cronjob versucht es jede Stunde wieder.',
    'warning_link' => 'Proxy-Einstellungen öffnen',
    'status' => [
        'label' => 'Reverse-Proxy',
        'off' => 'Kein Proxy eingestellt: Kasmin verwendet die Adresse der Verbindung.',
        'env' => 'Vertraut über KASMIN_TRUSTED_PROXIES: :addresses (alle X-Forwarded-Kopfzeilen); kein Proxy in den Einstellungen.',
        'local' => ':type unter :addresses; vertraute Kopfzeilen: :headers.',
        'cloudflare' => 'Cloudflare: :count Adressbereiche vom :date; vertraute Kopfzeilen: :headers.',
        'cloudflare_none' => 'Cloudflare ist gewählt, aber Kasmin hat noch keine Liste seiner Adressen (:error): Keiner Kopfzeile von Cloudflare wird vertraut.',
        'cloudflare_stale' => 'Seit :days Tagen keine neuere Liste (:error); die letzte bleibt in Verwendung.',
        'env_also' => 'Zusätzlich KASMIN_TRUSTED_PROXIES: :addresses.',
        'env_invalid' => 'KASMIN_TRUSTED_PROXIES enthält Einträge, die keine Adressen sind und ignoriert werden: :entries.',
        'past_cloudflare_label' => 'An Cloudflare vorbei erreichbar',
        'past_cloudflare' => 'Am letzten Tag kamen Anfragen über Cloudflare und auch direkt von außen an den Server (zuletzt :time). Der Server ist an Cloudflare vorbei erreichbar; das ist kein Fehler, aber Schutz und Zwischenspeicher von Cloudflare gelten für diese Anfragen nicht. Wer das nicht will, lässt in der Firewall nur die Adressen von Cloudflare zu.',
    ],
    'warning' => [
        'unset_title' => 'Anfragen kommen über Cloudflare',
        'unset' => 'Anfragen kommen über Cloudflare zu Kasmin (gesehene Adressen von Cloudflare: :count), aber die Proxy-Einstellung ist nicht „Cloudflare“. Damit scheint jede Besucherin und jeder Besucher von einem Server von Cloudflare zu kommen: Die Grenzen bei Anmeldungen, Codes und Formularen gelten für viele gemeinsam, und das Audit-Log zeigt Cloudflare statt der Besucher:innen. Wählen Sie „Cloudflare“ in den globalen Einstellungen, Abschnitt Technik – oder lassen Sie einen eigenen Proxy hinter Cloudflare die Adresse der Besucher:innen weitergeben.',
        // Paket 16: „keine Anfrage“ ist kein Fehler mehr; gewarnt wird nur, wenn Anfragen direkt statt über Cloudflare kommen.
        'direct_title' => 'Anfragen kommen direkt statt über Cloudflare',
        'direct' => 'Anfragen kommen direkt statt über Cloudflare – liegt die Website nicht mehr hinter Cloudflare? Die Proxy-Einstellung ist „Cloudflare“, aber am letzten Tag kam keine Anfrage über Cloudflare, dafür Anfragen von außen direkt an den Server. Liegt die Website nicht mehr hinter Cloudflare, schalten Sie die Einstellung aus oder wählen Sie die richtige Art des Proxys: Den Kopfzeilen von Cloudflare wird sonst unnötig vertraut. Liegt sie noch dahinter, ist der Server auch an Cloudflare vorbei erreichbar – lassen Sie nur Cloudflare zu (Firewall).',
        'none_title' => 'Keine Adressliste von Cloudflare',
        'none' => 'Die Proxy-Einstellung ist „Cloudflare“, aber Kasmin konnte die Liste der Adressen von Cloudflare noch nicht abrufen (:error). Bis dahin vertraut es keiner Kopfzeile von Cloudflare. Der Server muss api.cloudflare.com erreichen können.',
        'stale_title' => 'Adressliste von Cloudflare veraltet',
        'stale' => 'Die Liste der Adressen von Cloudflare ist vom :date: seit :days Tagen keine neuere (:error). Kasmin verwendet sie weiter; neuen Adressen von Cloudflare wird nicht vertraut. Der Server muss api.cloudflare.com erreichen können.',
    ],
];
