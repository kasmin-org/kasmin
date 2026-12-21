# Was ist Kasmin und für wen?

> **Kasmin ist in Entwicklung und sollte noch nicht für den echten Einsatz verwendet werden.** Eine erste Version für den
> echten Einsatz ist spätestens für Jänner 2027 geplant; das [README](https://github.com/kasmin-org/kasmin#readme) nennt
> dann die Version.

## Wofür ist das?

Kasmin ist eine freie Vereinsverwaltung. Sie führen darin Ihre Mitglieder, planen Veranstaltungen mit Anmeldung und
Warteliste, schreiben Rechnungen, schicken Mails und – wenn Sie wollen – führen die Buchhaltung. Ihre Mitglieder und
Familien haben ein eigenes **Portal**: Dort pflegen sie ihre Daten, melden Kinder an und sehen ihre Rechnungen.

Kasmin läuft auf gewöhnlichem Webhosting oder in Docker. Es steht unter der AGPL-3.0 und kostet nichts.

## Für wen ist es?

Für Vereine und Gruppen, die Menschen und Veranstaltungen verwalten – vom Sportverein bis zum Ferienlager. Ob es zu Ihnen
passt, zeigen die [Beispielvereine](example-clubs.md): Jeder nutzt andere Teile von Kasmin, und niemand braucht alles.

## Was Sie brauchen

- **Webhosting mit PHP 8.3 oder neuer** und einer Datenbank (MariaDB 10.11 oder MySQL 8.4) – das bieten die meisten
  Pakete. Oder einen Server mit **Docker**. Die genauen Werte stehen unter [Installation](../installation/overview.md).
- **Eine eigene Domain oder Subdomain** mit HTTPS, zum Beispiel `verein.example.org`.
- **Ein Postfach**, über das Kasmin Mails sendet. Kasmin kennt keine Passwörter: Alle melden sich mit einem Link oder Code
  an, den sie per Mail bekommen. Ohne funktionierenden Mailversand kommt also niemand hinein.
- Beim Webhosting: einen **Cronjob** (eine Aufgabe, die Ihr Hoster alle paar Minuten ausführt) – ohne ihn verlässt keine
  Mail Kasmin.
- Einen aktuellen Browser.

## Wie es weitergeht

1. **Installieren** – [Installation](../installation/overview.md) hilft, den passenden Weg zu wählen.
2. **Einrichten** – [Ihr Verein in einer Stunde](first-setup.md) zeigt Schritt für Schritt, wie Sie Mitgliedsarten,
   Gruppen, die ersten Personen und eine erste Veranstaltung anlegen.
3. **Die Begriffe klären** – [Gruppe, Mitgliedsart oder Stammdatenfeld?](terms.md) sagt, was wofür gedacht ist.
4. **Mitglieder übernehmen** – [Importieren](../people/import.md), wenn Sie schon eine Liste haben.
