# Importieren

## Wofür ist das?

Mit dem Import übernehmen Sie Personen aus einer Tabelle oder aus Webling nach Kasmin: mit Adresse, erziehungsberechtigter Person,
Gruppen, Mitgliedschaften und früheren Teilnahmen. Sie sehen vorher in einem **Probelauf**, was passieren würde, und
können den Import danach **zurückrollen**. Gesundheitsdaten werden nie importiert; die Erziehungsberechtigten tragen sie im Portal ein.

## Wann nehme ich es, wann etwas anderes?

| Ihre Daten sind … | Nehmen Sie … |
|---|---|
| eine Tabelle (CSV oder Excel), eine Person pro Zeile | den Import-Assistenten (diese Seite) |
| in Webling | den Assistenten mit der Quelle *Webling*: [Umstieg von Webling](webling.md) |
| mehrere Tabellen oder anders aufgebaut | ein KI-Assistent: [KI-Assistenten (englisch)](../../api/ai-assistants.md) |
| in einem Programm mit Schnittstelle | die [REST-API (englisch)](../../api/rest.md) |
| alte Rechnungen zum Nachschlagen | [Rechnungen aus dem bisherigen System](#rechnungen-aus-dem-bisherigen-system) |

Jeder Import ist **wiederholbar**: Jede Zeile behält ihre `source_id`. Derselbe Export, noch einmal importiert, aktualisiert die
Personen und verdoppelt niemanden; das alte System kann bis zum Umstieg weiterlaufen.

## Beispiel

Der Musikverein Musterdorf führt 60 Mitglieder in einer Excel-Tabelle. Die Schriftführerin speichert sie als `mitglieder.xlsx`
(Spalten `source_id`, `first_name`, `last_name`, `birth_date`, `email`, `membership_type`, `membership_start`), lässt einen Probelauf
laufen (3 Fehler: Datumsangaben im falschen Format, in der Tabelle in einer Minute behoben) und importiert 60 neue Personen. Im
Herbst importiert sie dieselbe Datei erneut: Kasmin aktualisiert die 5 geänderten Personen.

## So geht's

### <a id="import-assistent"></a>Mit dem Assistenten importieren

1. *Personen → Pflege → Personen importieren*. Wählen Sie bei *Quelle* **CSV- oder Excel-Datei**. Die erste Zeile enthält die
   Spaltennamen. Kasmin löscht die Datei gleich nach dem Einlesen.
2. **Quelle einlesen**. Unter *Felder zuordnen* wählen Sie für jedes Kasmin-Feld die Spalte; gleich benannte Spalten ordnet
   Kasmin selbst zu. Lassen Sie leer, was Sie nicht importieren wollen.
3. **Probelauf**: Je Zeile steht *neu*, *aktualisieren* oder *Fehler* mit dem Grund, dazu die Vorschläge für Familien. Fehlerhafte Zeilen werden übersprungen.
4. **Importieren** und bestätigen.
5. Rückgängig machen: *Personen → Pflege → Importe*, beim Import **Zurückrollen**. Das geht, solange die Personen danach nicht geändert wurden.

Ein langer Import arbeitet in Blöcken, damit kein Hosting abbricht. Lassen Sie die Seite offen, dann ist er schnell fertig (etwa 2.000 Personen in zwei
Minuten). Schließen Sie sie, macht der Cronjob weiter; die Liste der Importe zeigt den Stand. Es läuft immer nur ein Import von Personen.
Ein Zurückrollen nach einem langen Import überschreibt auch Änderungen, die jemand zwischendurch gemacht hat: Rollen Sie bald zurück.

### <a id="felder"></a>Die Spalten

| Spalte | Bedeutung |
|---|---|
| `source_id` | ID im Quellsystem, nötig für wiederholte Importe |
| `first_name`, `last_name` | Pflicht |
| `birth_date`, `gender` | Datum als `2015-03-04` oder `04.03.2015`; Geschlecht `female`, `male`, `diverse`, `unspecified` (auch `w`, `m`, `d`, `weiblich`, `männlich`, `divers`) |
| `email`, `mobile` | die eine Adresse und Nummer der Person. Eine **bestätigte** Adresse ersetzt der Import nicht ([Personen](people.md#kontaktdaten-und-land)). Eine Nummer mit Buchstaben (*0664 123, abends*) wird unverändert übernommen und steht als Hinweis in der Zeile, damit Sie sie korrigieren können; eine saubere Nummer, die die Person schon hat, bleibt |
| `street`, `postal_code`, `city`, `country` | `country` als Code wie `AT` oder `de` |
| `guardian1_first_name`, `guardian1_last_name`, `guardian1_email`, `guardian1_mobile` (oder `guardian1_name`) | die erziehungsberechtigte Person; die Zeile wird zum Kind |
| `guardian2_…` | eine zweite Person: wird **Notfallkontakt des Kindes** (Vorname und Telefon sind nötig) |
| `family` | Schlüssel, der Zeilen einer Familie verbindet |
| `groups` | Namen von Gruppen, durch Beistriche getrennt; fehlende werden angelegt |
| `membership_type`, `membership_start`, `membership_end` | Name der Mitgliedsart und Eintritt/Austritt. Ohne Art nimmt Kasmin die erste der Liste. Erneut importiert, berichtigen die Tage die Mitgliedschaft |
| `memberships` | ein Verlauf: `Art:erster Tag:letzter Tag;…`, z. B. `Ordentliches Mitglied:2015-01-01:2018-12-31;Ordentliches Mitglied:2021-01-01:` |
| `fee_paid_until` | das letzte Jahr, dessen Mitgliedsbeitrag im bisherigen System bezahlt ist, z. B. `2026` (1900 bis nächstes Jahr), für die letzte Mitgliedschaft der Person. Die Beitragsläufe lassen dieses und jedes frühere Jahr aus ([Mitgliedschaften](memberships.md#beitrag-bezahlt-bis)). Leer lässt den Wert, wie er ist |
| `participations` | frühere Teilnahmen: `Titel:Rolle:Status;…`, z. B. `Ferienlager 2026:Kind:attended` (Veranstaltung und Rolle müssen existieren; haben mehrere Veranstaltungen den Titel, statt dessen die ID der Veranstaltung) |
| `postal_mail` | nur mit [Briefen](../communication/letters.md): `ja` oder `nein` |
| `notes` | Notizen der Verwaltung |
| `field:<Feld>` | ein Stammdatenfeld, z. B. `field:mitgliedsnummer` |

Es gelten die Regeln der Verwaltung: Eine Person mit erziehungsberechtigter Person bekommt keine zweite, und wer 18 ist,
bekommt keine. Ohne *Kinder und Erziehungsberechtigte verwenden* lehnt Kasmin Zeilen mit solchen Spalten ab. Importierte E-Mail-Adressen gelten als *noch nicht bestätigt*,
bis sich die Person damit anmeldet. Zellen werden von Leerzeichen am Rand befreit. Einige Hinweise zu Zeilen erscheinen auf Englisch.

### <a id="stammdatenfelder"></a>Stammdatenfelder importieren

Im Assistenten steht ein Abschnitt *Stammdatenfelder* mit den Feldern, die Sie ändern dürfen. Die Werte werden wie auf der
Personenseite geprüft, ein Datum auch als `31.12.2027`; eine Auswahl schreiben Sie mit ihrer Bezeichnung (mehrere durch Strichpunkt). Eine **leere Zelle lässt den
Wert** der Person; ein Import leert nie. Eine **automatische Nummer** aus der Datei wird übernommen, und die Person bekommt keine neue.
Die Werte einer Zeile werden alle gesetzt oder keiner.

### Familien erkennen

Zeilen mit gleicher **E-Mail-Adresse** oder **Telefonnummer** einer erziehungsberechtigten Person verbindet Kasmin zu einer Familie (Sicherheit *hoch*). Gleiche
Namen oder gleiche Adresse zeigt der Probelauf nur als Vorschlag (*mittel*): Ergänzen Sie eine Spalte `family`, um sie zusammenzuführen. Eine erziehungsberechtigte
Person ohne E-Mail-Adresse ist innerhalb derselben `family` (auch in einer späteren Datei derselben Quelle) oder mit derselben Handynummer dieselbe Person. Entstehen doch zwei Einträge einer Person, finden Sie sie unter *Doppelte Einträge* ([Personen](people.md)).

### <a id="regelgruppen-in-der-spalte-groups"></a>Gruppen nach Regeln in der Spalte `groups`

In eine Gruppe nach Regeln oder eine Gruppe einer Veranstaltung setzt der Import niemanden; sie berechnet Kasmin ([Gruppen](groups.md)). Eine Datei
mit einer solchen Gruppe wird in dieser Zeile **abgelehnt**; nehmen Sie die Gruppe aus der Zelle. Beim Import aus Webling
wird nur diese Gruppe **übersprungen** und die Person trotzdem importiert, mit einem Hinweis in der Zeile.

### Rechnungen aus dem bisherigen System

<a id="invoice-archive"></a>

*Finanzen → Rechnungen → Archiv → Rechnungen importieren* nimmt eine Tabelle (CSV oder XLSX) mit einer Rechnung je Zeile (Nummer, Datum,
Name, E-Mail, Betrag, Status, Bezahlt, Notiz) und auf Wunsch ein ZIP mit den PDFs, benannt wie die Rechnungsnummern (`R142.pdf`). Die Rechnungen sind danach **nur zum
Lesen**: Es wird nichts gemahnt, gesendet oder gebucht. Ein Import kann wiederholt werden; vorhandene Nummern werden aktualisiert. Die nächste Rechnung von
Kasmin bekommt die Nummer nach der höchsten importierten.

Rechnungen, die im bisherigen System **noch offen** sind, gehören nicht ins Archiv: Übernehmen Sie sie nach dem Import der
Personen mit *Offene Rechnung übernehmen* ([Rechnungen](../money/invoices.md#taking-over-open-invoices)), über REST oder mit
einem KI-Assistenten. Sie behalten ihre alte Nummer und werden wie eigene Rechnungen bezahlt, erinnert und gemahnt. Der Import des
Archivs überspringt deshalb Zeilen mit dem Status *offen* oder *unbezahlt* (oder *Bezahlt* `nein`) und Zeilen, deren Nummer schon
eine Rechnung in Kasmin hat, und nennt sie mit dem Grund. Eine offene Rechnung, die schon im Archiv steht, ersetzt die Übernahme
(ihr PDF bleibt).

## Typische Fehler

- **„birth_date is not a date“.** Das Datum hat ein anderes Format; ändern Sie es in der Tabelle auf `TT.MM.JJJJ`.
- **Werte wie `ja` oder `Frau` bleiben so stehen.** Der Assistent übersetzt nur das Geschlecht (`w`, `m`, `d`). Ändern Sie andere Werte vorher in der Quelle, oder nehmen Sie einen KI-Assistenten.
- **Alle Zeilen sind „aktualisieren“.** Die `source_id` stimmt mit einem früheren Import überein; das ist so gewollt.
- **Zurückrollen geht nicht.** Eine Person wurde nach dem Import geändert.
- **Zwei Personen mit dem Namen einer erziehungsberechtigten Person.** Ohne E-Mail-Adresse, Handynummer oder `family` erkennt Kasmin sie nicht als dieselbe; führen Sie sie zusammen. Dieselbe Datei, noch einmal importiert, findet die erziehungsberechtigte Person des Kindes.

## Verwandte Themen

- [Umstieg von Webling](webling.md)
- [Personen](people.md)
- [Kinder und Erziehungsberechtigte](families.md)
- [Stammdatenfelder](person-fields.md)
- [KI-Assistenten (englisch)](../../api/ai-assistants.md)
