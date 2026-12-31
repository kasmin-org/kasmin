# Systemstatus, Hinweise und Einstellungen

## Wofür ist das?

Der **Systemstatus** zeigt Administrator:innen auf einen Blick, ob Kasmin gesund ist: läuft der Cronjob, ist die Datensicherung
frisch, stimmt die Adresse in den Mails, gibt es eine neue Version? Was nicht in Ordnung ist, meldet Kasmin zusätzlich als
**Hinweis** auf dem [Dashboard](dashboard.md) und per Mail. Auf dieser Seite stehen auch die Grundeinstellungen: Sprache, Zeitzone und öffentliche Adresse.

Was Sie bei Server, Datenbank, Cronjob, Sicherung und Update tun, steht unter [Installation](../installation/overview.md).

## Beispiel

Der **Kleingartenverein Sonnenwiese** bekommt montags eine Mail: „Der Cronjob läuft nicht.“ Auf dem Dashboard steht dieselbe Meldung mit
dem Knopf **Anleitung öffnen**. Marie Beispiel, die Administratorin, öffnet *Administration → Systemstatus*: Die Zeile *Cronjob
(Zeitplan)* ist rot, „letzter Lauf“ liegt drei Tage zurück. Sie meldet sich beim Hoster, der Cronjob war bei einem Umzug verloren
gegangen. Eine Stunde später ist die Zeile grün, die Meldung verschwindet für alle.

## So geht’s

### Den Systemstatus lesen

*Administration → Systemstatus* (nur Administrator:innen). Oben stehen die offenen Meldungen, darunter die **Prüfungen**, jede mit **OK**,
**Warnung**, **Fehler** oder **Info** und dem Link **Anleitung**. Kasmin prüft unter anderem:

- installierte und neueste Version von Kasmin, PHP-Version samt Ende der Sicherheitsupdates, Datenbank;
- ob der **Cronjob** läuft (Fehler nach 15 Minuten ohne Lauf) und wie lange ein Aufruf arbeiten darf;
- die **Mail-Warteschlange** (Mails, die länger als 30 Minuten warten), den **Mail-Testmodus** und die **DNS-Einträge** (SPF, DKIM,
  DMARC) des Absenders, mit einem Vorschlag für fehlende Einträge; beim [Direktversand](../installation/mail-server.md#direkt-versenden) auch
  Port 25 und den Servernamen;
- die **Datensicherung** und ob der **Schlüssel der Installation** schon gesichert wurde;
- die **öffentliche Adresse**, die **Adresse der Datenschutzerklärung**, den Reverse-Proxy, wie alt die [Verzeichnisse der Postleitzahlen](../people/people.md#postleitzahl-und-ort) sind, ob Dateien wie `.env` von außen abrufbar
  sind, Fehlerdetails (`APP_DEBUG`) und das Protokoll.

Was Sie bei einer roten oder gelben Zeile tun, steht über *Anleitung* in der [Installation](../installation/troubleshooting.md).
Am Ende der Seite zeigt *PHP-Konfiguration (phpinfo)*, was der Server bietet – danach fragt der Hoster. *Über Kasmin* nennt die Version,
die Lizenz (AGPL-3.0), den Quellcode, die Dokumentation und den Haftungsausschluss: Kasmin wird ohne Gewähr bereitgestellt;
Sicherungen und die Aufbewahrung des Schlüssels sind Sache des Vereins.

Die Seiten *Datensicherungen* und *Aktualisierung* liegen daneben in der Gruppe *System*:
[Sichern und Wiederherstellen](../installation/backup.md), [Kasmin aktualisieren](../installation/upgrading.md).

### Mit Hinweisen umgehen

Hinweise gehen an alle Administrator:innen, die sich anmelden dürfen. Sie erscheinen auf dem Dashboard als Karte, auf jeder anderen Seite
als eine Zeile oben (*2 Hinweise zum System offen – Anzeigen*) und werden **einmal** per Mail gesendet. Jeder Hinweis hat einen
**Knopf, der die Stelle nennt**, an der Sie das Problem beheben (zum Beispiel *Schlüssel sichern* oder *Aktualisierung öffnen*), und
auf Wunsch einen zweiten Link *Anleitung*.

1. **Später erinnern** blendet einen Hinweis **nur für Sie** sieben Tage aus. Für die anderen bleibt er offen.
2. Das Dashboard sagt, wie viele ausgeblendete noch offen sind; dort und im Systemstatus holt **Einblenden** sie zurück.
3. Ist die Ursache behoben, verschwindet der Hinweis für alle. Tritt sie wieder auf, kommt er wieder, auch mit einer neuen Mail.

### Die Grundeinstellungen ändern

*Administration → Globale Einstellungen → System* (nur Administrator:innen):

- **Sprache:** Eine Installation arbeitet in **einer** Sprache (Deutsch oder Englisch) für Verwaltung, Portal, Mails und Dokumente. Was
  Sie selbst eingegeben haben – Formulare, Mailvorlagen, Namen von Rollen und Mitgliedsarten –, wird nicht übersetzt und bleibt.
- **Öffentliche Adresse:** die Adresse Ihrer Installation, zum Beispiel `https://verein.example.org`. **Jeder Link in einer Mail**
  führt dorthin. Sie muss mit `https://` beginnen (`http://` nur auf dem eigenen Computer) und darf keine Unterseite wie `/admin`
  sein. Ist keine eingetragen, schlägt Kasmin die Adresse vor, mit der Sie die Verwaltung geöffnet haben, und der Systemstatus
  bleibt rot, bis Sie die Seite speichern und den Vorschlag damit bestätigen.
- **Zeitzone:** Danach richtet sich, was Kasmin anzeigt und entgegennimmt, und wann die täglichen Läufe stattfinden. Ohne Auswahl gilt
  UTC. Eine Änderung ändert nur die Anzeige, nie einen gespeicherten Zeitpunkt. Datumsangaben ohne Uhrzeit (Geburtstage, Fälligkeiten)
  haben keine Zeitzone.

Darunter folgen die Abschnitte *Benachrichtigungen und Freigaben* (Uhrzeit der täglichen Zusammenfassung,
[Freigaben](automations.md)), [Automatische Updates](../installation/upgrading.md#automatische-updates),
[Datensicherung](../installation/backup.md), *KI-Assistenten* und *Technik* ([Reverse-Proxy](../installation/technical/proxies.md) und
[Webhooks](../../api/webhooks.md), beide anfangs aus).

Schalter auf den Einstellungsseiten wirken sofort; rechts oben steht einige Sekunden *Gespeichert* mit **Rückgängig**. Ein Schalter mit
Folgen fragt vorher nach. Hat ein Schalter eigene Einstellungen, stehen sie direkt darunter und sind nur zu sehen, solange er an ist;
schalten Sie ihn aus, bleiben ihre Werte gespeichert. Felder mit Text speichern Sie mit **Speichern**; ungespeicherte Änderungen zeigt ein Knopf rechts unten.

### Eine Einstellung finden

Jede Einstellungsseite hat oben ein **Suchfeld**. Tippen Sie ein Wort (zum Beispiel *IBAN* oder *Aufbewahrung*). Passt auf der offenen Seite
nichts, zeigt Kasmin Treffer auf den anderen Einstellungsseiten („Gefunden in: Globale Einstellungen → System“); ein Klick springt
zum Feld und rahmt es ein. Es erscheinen nur Seiten, die Sie öffnen dürfen.

Unter dem Titel jeder Seite steht in zwei, drei Sätzen, wozu sie da ist, und **Hilfe zu dieser Seite** öffnet die passende Seite dieser
Dokumentation in der Version, die installiert ist.

## Typische Fehler

- **Mails enthalten Links ins Leere.** Die öffentliche Adresse stimmt nicht oder fehlt; prüfen Sie sie unter *Globale Einstellungen*.
- **Der Cronjob läuft nicht.** Automatische Mails, Erinnerungen und Automatisierungen bleiben dann aus ([Cronjob](../installation/cron.md)).
- **Uhrzeiten stimmen nicht.** Prüfen Sie die Zeitzone; gespeichert wird immer in UTC.
- **Ein Hinweis kommt nach einer Woche zurück.** *Später erinnern* gilt sieben Tage; beheben Sie die Ursache.

## Verwandte Themen

- [Installation: Überblick](../installation/overview.md)
- [Sichern und Wiederherstellen](../installation/backup.md)
- [Kasmin aktualisieren](../installation/upgrading.md)
- [Probleme und Lösungen](../installation/troubleshooting.md)
- [Rollen und Rechte](roles.md)
