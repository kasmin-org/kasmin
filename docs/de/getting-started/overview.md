# Erste Schritte

> **⚠️ Kasmin ist in Entwicklung und sollte noch nicht verwendet werden.** Eine erste Version, die sich für Tests und
> den echten Einsatz eignet, ist spätestens für Jänner 2027 geplant; das [README](https://github.com/kasmin-org/kasmin#readme)
> nennt dann die Version, ab der das gilt.

Dieser Abschnitt führt Sie von null zu einem laufenden Kasmin mit den ersten Mitgliedern, einer Veranstaltung und einem
Anmeldeformular – in drei Schritten. Jeder Schritt verweist auf die ausführliche Dokumentation, wo Sie mehr brauchen.

## Was Kasmin ist

Kasmin ist eine Open-Source-**Vereinsverwaltung für Organisationen mit Veranstaltungen**, besonders Ferienlager für Kinder
und Jugendliche:

- **Personen**: Mitglieder, Erziehungsberechtigte und ihre Kinder, Team, mit eigenen Feldern und Gruppen;
- **Mitgliedschaften** mit Jahresbeiträgen;
- **Veranstaltungen** mit Anmeldungen, Plätzen, Wartelisten, Fragen und Sicherheitsblättern;
- **Rechnungen**, Zahlungen und – wenn Sie wollen – die ganze **Buchhaltung**;
- **Mails**: Vorlagen, Aussendungen, Newsletter;
- ein **Portal**, in dem Erziehungsberechtigte, Teilnehmende und Mitglieder ihre eigenen Daten pflegen (siehe das
  [Portal-Handbuch](../portal/overview.md)).

Kasmin läuft auf gewöhnlichem Webhosting ohne Kommandozeile oder in Docker. Es ist freie Software unter der AGPL-3.0.

## Was Sie brauchen

- **Webhosting mit PHP 8.3 oder neuer** und eine Datenbank **MariaDB 10.11 oder MySQL 8.4** (oder neuer), 128 MB
  PHP-Speicher (256 MB empfohlen) und 30 Sekunden je Aufruf – das bieten die meisten Hosting-Pakete. Die ganze Liste mit
  den Gründen: [Hosting → Was der Server bieten muss](../installation/overview.md#was-der-server-bieten-muss).
  **Oder** einen Server mit **Docker**.
- **Eine Domain oder Subdomain** für Kasmin, z. B. `verein.example.org`, mit HTTPS.
- **Ein Postfach**, über das Kasmin sendet (SMTP-Zugang: Server, Benutzername, Passwort). Kasmin hat keine Passwörter:
  Alle melden sich mit einem Link oder Code per Mail an, darum muss der Mailversand vor der ersten Anmeldung
  funktionieren.
- Beim Webhosting: **FTP-Zugang** (oder den Dateimanager Ihres Hosters) und die **Cronjob**-Funktion der
  Hosting-Verwaltung. Der Cronjob ist Pflicht – ohne ihn verlässt keine Mail Kasmin
  ([warum](../installation/cron.md#ohne-cronjob-funktioniert-kasmin-nicht)).
- Einen Browser mit **JavaScript** für die Verwaltung.

## Die drei Schritte

```text
 1. Installieren                2. Anmelden               3. Einrichten
 ┌──────────────────────┐      ┌───────────────────┐     ┌──────────────────────────────┐
 │ Webhosting           │      │ /admin (Verwaltung│     │ Mitgliedsart und Gruppe      │
 │   oder               │ ───► │ /portal (Familien │ ──► │ erstes Mitglied              │
 │ Docker               │      │  und Mitglieder)  │     │ Veranstaltungsreihe und      │
 └──────────────────────┘      └───────────────────┘     │ Veranstaltung                │
                                                         │ Anmeldeformular und Link     │
                                                         └──────────────────────────────┘
```

1. **Installieren** – auf Webhosting mit dem Setup-Skript ([Installation auf Webhosting](../installation/web-hosting.md)) oder mit
   Docker ([Installation mit Docker](../installation/docker.md)).
2. **Das erste Mal anmelden** und prüfen, dass Mails ankommen ([Erste Anmeldung](first-setup.md)).
3. **Einrichten**: erste Mitgliedsart und Gruppe, ein Mitglied, eine Veranstaltung und ein Anmeldeformular
   ([Ersteinrichtung](first-setup.md)).

Danach weiter mit dem, was Sie brauchen: [Daten übernehmen](../people/import.md) (Import von Personen, Webling, KI-Assistent), [Rechnungen](../money/invoices.md),
[Mailvorlagen](../communication/mail.md), [Rollen für Ihr Team](../administration/roles.md).
