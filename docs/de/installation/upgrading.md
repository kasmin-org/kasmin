# Kasmin aktualisieren

## Wofür ist das?

Neue Versionen bringen Verbesserungen und Korrekturen. Jede Person mit Administrationsrechten kann Kasmin in wenigen Klicks aktualisieren. Auf Wunsch macht Kasmin es nachts von selbst. Kasmin geht nur vorwärts: Eine ältere Version lässt sich nicht wieder installieren.

## Wichtig: Version 0.66 braucht eine neue Installation

**Von einer Version vor 0.66 gibt es kein Update.** Version 0.66 baut ihre Datenbank neu auf und übernimmt weder die Datenbank noch eine Sicherung einer älteren Version. Ab 0.66 gehen Updates wie gewohnt.

Probieren Sie es trotzdem, wird nichts beschädigt: Die Update-Seite der alten Version bietet das Update nicht an. Haben Sie die Dateien von Hand ersetzt, meldet Kasmin *Die Datenbank stammt von einer Version vor 0.66* und ändert nichts. Mit den alten Dateien läuft alles wieder. Auch *Sicherung wiederherstellen* lehnt eine ältere Sicherung ab.

So wechseln Sie:

1. Schalten Sie in der alten Installation *Administration → Globale Einstellungen → Automatische Updates → Neue Versionen automatisch installieren* aus. Sonst meldet sie jede Nacht, dass das Update nicht geklappt hat.
2. Exportieren Sie, was Sie behalten wollen: Filtern Sie die Liste unter *Personen* und klicken Sie **Export**. Machen Sie eine letzte Sicherung und heben Sie sie samt Schlüssel auf.
3. Installieren Sie die neue Version neben der alten: in einen eigenen Ordner und in eine leere Datenbank, oder in dieselbe Datenbank mit einem anderen *Präfix der Tabellen*. In Docker nehmen Sie neue Volumes. Siehe [Webspace Schritt für Schritt](web-hosting.md).
4. Importieren Sie die Personen ([Importieren](../people/import.md)). Formulare, Vorlagen und Einstellungen richten Sie neu ein. Rechnungen, Buchungen, Anmeldungen und das Protokoll bleiben in der alten Installation.
5. Löschen Sie die alte Installation, wenn Sie sie nicht mehr brauchen. Sie enthält personenbezogene Daten.

## Wann nehme ich welchen Weg?

| Sie haben … | Nehmen Sie … |
| --- | --- |
| Webspace, Sie wollen selbst entscheiden | [Von Hand aktualisieren](#von-hand-aktualisieren) |
| Webspace, Sie wollen sich nicht kümmern | [Automatische Updates](#automatische-updates) (sind standardmäßig an) |
| Docker | neues Image holen, siehe [Docker](docker.md) |

## Beispiel

Der Elternverein Volksschule Musterstadt lässt die automatischen Updates an, mit 10 Tagen Wartezeit und Uhrzeit 05:00. Erscheint eine neue Version, bekommen die Administratorinnen und Administratoren zwei Tage vorher eine Mail mit dem Datum und danach eine Mail mit den Änderungen.

## So geht’s

### Von Hand aktualisieren

1. Öffnen Sie *Administration → Aktualisierung* und klicken Sie **Auf Aktualisierung prüfen**.
2. Gibt es mehrere neuere Versionen, wählen Sie eine. Die neueste ist vorgewählt. Die Versionen dazwischen müssen Sie nicht zuerst installieren. Darunter sehen Sie alle Änderungen und die Voraussetzungen der Version (PHP, Erweiterungen, Speicherplatz, Datenbank).
3. Klicken Sie **Jetzt auf … aktualisieren** und bestätigen Sie. Kasmin lädt das Paket nur von GitHub und nur über HTTPS und prüft es ([Signatur](technical/signature.md)). Dann sichert es die Datenbank und die Programmdateien und ersetzt die Dateien. Geht etwas schief, stellt es die alten wieder her.
4. Bis die Datenbank aktualisiert ist, können sich **nur Administratorinnen und Administratoren** anmelden. Melden Sie sich mit einem neuen Anmeldelink an und klicken Sie **Jetzt aktualisieren**. Das kann einige Minuten dauern. Wird es nicht fertig, zeigt die Seite die Details, und Sie können **Erneut versuchen**.

Während die Dateien ausgetauscht werden, sehen Besucherinnen und Besucher kurz die Seite „Kasmin wird aktualisiert“.

### Automatische Updates

*Administration → Globale Einstellungen → Automatische Updates*: Der Schalter *Neue Versionen automatisch installieren* ist standardmäßig an. Darunter stellen Sie ein, nach wie vielen Tagen (*Tage nach der Veröffentlichung*, Voreinstellung 10) und um welche *Uhrzeit* (05:00) installiert wird. Das braucht den [Cronjob](cron.md).

- Zwei Tage vorher bekommen alle Administratorinnen und Administratoren einen Hinweis mit dem Datum.
- Erscheint inzwischen eine neuere Version, sagt Kasmin das Update ab, und die Wartezeit beginnt für die neuere von vorn.
- Vor jedem Update gibt es eine Sicherung. Hat es nicht geklappt, läuft die bisherige Version weiter, Sie werden informiert, und Kasmin versucht es in der nächsten Nacht noch einmal.

In Docker ist der Schalter gesperrt: Aktualisieren Sie dort das Image.

### Nach neuen Versionen fragen

Kasmin erfährt von neuen Versionen aus der Liste der Releases auf GitHub. GitHub erlaubt ohne Anmeldung nur 60 Abfragen pro Stunde und Adresse, und bei Webspace teilen sich viele Kunden eine Adresse. Darum fragt der Cronjob nur einmal täglich, wenige Minuten vor der Uhrzeit des automatischen Updates, auch wenn dieses ausgeschaltet ist (dann gilt die zuletzt gespeicherte Uhrzeit). *Auf Aktualisierung prüfen* fragt einmal mehr, höchstens einmal pro Minute. Ist das Limit erreicht, zeigt der Systemstatus eine Warnung mit der nächsten Prüfung.

### OPcache nach einem Update

PHP hält übersetzte Programmdateien im Speicher (OPcache). Nach einem Update leert Kasmin ihn selbst. Hat Ihr Hoster das abgeschaltet, sagt der Systemstatus es: Bitten Sie dann den Hoster, PHP nach einem Update neu zu starten, falls Fehler auftreten.

### Update-Verlauf

Unter *Administration → Aktualisierung* steht jedes Update dieser Installation: **Datum**, **von → nach**, **Art** (*Automatisches Update*, *Update in Kasmin*, *Dateien von Hand ersetzt*) und **erledigt** oder **fehlgeschlagen**. *Bericht anzeigen* zeigt die Sicherung, was das Update an den Daten geändert hat, und die Änderungen der Versionen dazwischen. Nur Administratorinnen und Administratoren sehen den Verlauf, weil der Bericht Namen enthalten kann.

## Typische Fehler

- **„Die Datenbank ist neuer als diese Version.“** Jemand hat alte Dateien eingespielt. Installieren Sie wieder die neuere Version. Zurück auf eine ältere Version geht nicht.
- **„Das Update ist nicht in einem Schritt möglich.“** Die Version braucht zuerst eine andere dazwischen. Die Seite nennt sie. Aktualisieren Sie zuerst darauf.
- **Das Update lässt sich nicht starten.** Der Server erfüllt die Voraussetzungen der neuen Version nicht. Die Liste zeigt, was fehlt.
- **„Gerade läuft schon ein Update.“** Es läuft immer nur eines. Warten Sie einige Minuten.
- **„Signatur ungültig.“** Kasmin hat das Paket nicht installiert und nichts verändert. Siehe [Signatur prüfen](technical/signature.md).

## Verwandte Themen

- [Sichern und Wiederherstellen](backup.md)
- [Docker](docker.md)
- [Cronjob](cron.md)
- [Signatur prüfen](technical/signature.md)
- [Probleme und Lösungen](troubleshooting.md)
