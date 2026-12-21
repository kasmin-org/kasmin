# Kasmin installieren: Welchen Weg?

## Wofür ist das?

Kasmin ist ein Programm, das auf einem Server im Internet läuft. Sie öffnen es im Browser, wie eine Website. Diese Seite hilft Ihnen, den passenden Weg zu wählen.

## Wann nehme ich welchen Weg?

| Sie haben … | Nehmen Sie … |
| --- | --- |
| **Webspace** bei einem Hoster (PHP und eine MySQL- oder MariaDB-Datenbank, oft schon in einem Paket für Websites enthalten) | [Webspace Schritt für Schritt](web-hosting.md) – der empfohlene Weg, ohne Kommandozeile |
| einen **eigenen Server** mit Docker | [Docker](docker.md) |
| einen eigenen Server und Erfahrung mit der Kommandozeile | [Für Techniker:innen](technical/overview.md) (z. B. [die Kommandozeile](technical/installer.md#auf-der-kommandozeile)) |

Im Zweifel nehmen Sie den Webspace: Er ist am einfachsten und reicht für jeden Verein.

## Was ein Webspace können muss

- **PHP 8.3** oder neuer
- eine Datenbank **MariaDB 10.11** oder **MySQL 8.4** oder neuer
- eine eigene **Domain oder Subdomain mit HTTPS** (z. B. `kasmin.example.org`)
- einen **Cronjob** (eine Aufgabe, die der Server alle 5 Minuten selbst startet)
- ein **Postfach**, über das Kasmin Mails sendet

Das Setup-Skript prüft den Rest für Sie und sagt, was fehlt. Die vollständige Liste für Fachleute: [Voraussetzungen](technical/requirements.md).

## Beispiel

Der Sportverein Beispieltal hat Webspace bei einem Hoster und die Subdomain `kasmin.example.org`. Der Kassier Peter Hofer legt im Kundenmenü des Hosters eine leere Datenbank an, lädt das Setup-Skript hoch und folgt den sieben Schritten. Nach etwa 20 Minuten ist Kasmin installiert. Danach richtet er den Cronjob ein.

## So geht es weiter

1. Installieren Sie Kasmin: [Webspace Schritt für Schritt](web-hosting.md) oder [Docker](docker.md).
2. Richten Sie den [Cronjob](cron.md) ein. Ohne ihn verlässt keine Mail Kasmin.
3. Melden Sie sich an und richten Sie Ihren Verein ein: [Ihr Verein in einer Stunde](../getting-started/first-setup.md).
4. Sichern Sie den Schlüssel der Installation: [Sichern und Wiederherstellen](backup.md#schlüssel-sichern).

## Typische Fehler

- **Kasmin in einen Ordner unter einer anderen Website installieren.** Kasmin braucht eine eigene Domain oder Subdomain. Siehe [Probleme und Lösungen](troubleshooting.md#der-ordner-der-domain).
- **Keinen Cronjob einrichten.** Dann kommen keine Anmeldelinks und keine Rechnungen an.

## Verwandte Themen

- [Webspace Schritt für Schritt](web-hosting.md)
- [Docker](docker.md)
- [Aktualisieren](upgrading.md)
- [Probleme und Lösungen](troubleshooting.md)
