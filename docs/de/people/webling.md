# Umstieg von Webling

## Wofür ist das?

Kasmin liest die Mitglieder und Mitgliedergruppen Ihres Webling-Kontos direkt über die Webling-Schnittstelle. Sie exportieren nichts und
brauchen keine Datei. Der Import ist derselbe wie bei einer Tabelle ([Importieren](import.md)): Probelauf, wiederholbar, zurückrollbar. Kasmin
**liest nur** und schreibt nie etwas nach Webling zurück.

## Wann nehme ich es, wann etwas anderes?

- **Ihre Mitglieder sind in Webling:** diese Seite.
- **Ihre Mitglieder sind in einer Tabelle:** [Importieren](import.md).
- **Alte Rechnungen** aus Webling holt dieser Weg nicht; für sie gibt es das [Rechnungsarchiv](import.md#rechnungen-aus-dem-bisherigen-system).
  Dokumente und Buchhaltung aus Webling werden nicht übernommen.

## Beispiel

Der Kleingartenverein Sonnenwiese hat 62 Mitglieder in Webling. Im März importiert er sie, im April noch einmal: Der Probelauf
sagt *neu 2, aktualisieren 60* (auch unveränderte Personen zählen als *aktualisieren*), und der Import ändert die 3 geänderten Adressen. Am Umstiegstag
läuft der letzte Import; danach pflegt der Verein alles nur noch in Kasmin.

## So geht's

### Den Schlüssel in Webling anlegen

Legen Sie in Webling einen API-Schlüssel **nur mit Leserecht** an (in Webling unter *Administration → API*). Mehr braucht Kasmin nicht, und ein
Schlüssel, der nur lesen kann, kann Ihre Daten nicht ändern. Kasmin **speichert** den Schlüssel nicht.

### Die Mitglieder importieren

1. *Personen → Pflege → Personen importieren*, *Quelle*: **Webling**.
2. Tragen Sie die *Webling-Adresse* ein (`https://<ihre-organisation>.webling.eu`) und den *Webling-API-Schlüssel*. Dann **Quelle einlesen** (höchstens 5.000 Mitglieder).
3. Prüfen Sie unter *Felder zuordnen* die Zuordnung. Die Standardfelder von Webling (*Vorname*, *Name*, *Geburtstag*, *Geschlecht*, *E-Mail*,
   *Mobile*, *Strasse*, *PLZ*, *Ort*) ordnet Kasmin selbst zu; eigene Felder Ihrer Organisation (*Erziehungsberechtigte 1*, *Mitgliedsnummer*) ordnen
   Sie von Hand den Importfeldern oder [Stammdatenfeldern](import.md#stammdatenfelder) zu.
4. **Probelauf**, dann **Importieren**.

Die Webling-Gruppen werden zu **Gruppen von Hand** mit denselben Namen; fehlende legt Kasmin an. Trägt eine Webling-Gruppe den Namen einer
Gruppe nach Regeln, überspringt Kasmin nur diese Gruppe für das Mitglied und sagt es in der Zeile ([Gruppen](groups.md)).

### Erneut importieren

Jedes Mitglied behält seine Webling-ID. Ein weiterer Import **aktualisiert** Geänderte, legt Neue an und verdoppelt niemanden. Wer in
Webling gelöscht wurde, bleibt in Kasmin. Kasmin überschreibt beim nächsten Import, was Sie nur in Kasmin geändert haben: Korrigieren Sie Daten
während der Parallelphase in Webling. Es gibt keinen automatischen Abgleich; jeden Import starten Sie selbst.

## Typische Fehler

- **Die Quelle lässt sich nicht einlesen.** Prüfen Sie Adresse und Schlüssel (Leerzeichen am Rand entfernt Kasmin) und ob der Schlüssel Leserecht hat.
- **Werte stimmen nicht.** Ein Geschlecht `w` bleibt `w`, ein Datum in einem anderen Format wird abgelehnt: Kasmin übersetzt keine Werte. Ändern Sie sie in Webling oder
  nutzen Sie einen [KI-Assistenten (englisch)](../../api/ai-assistants.md).
- **Gesundheitsdaten fehlen.** Sie werden nie importiert; die Erziehungsberechtigten tragen sie im Portal ein.

## Verwandte Themen

- [Importieren](import.md)
- [Personen](people.md)
- [Gruppen](groups.md)
- [KI-Assistenten (englisch)](../../api/ai-assistants.md)
- [Kinder und Erziehungsberechtigte](families.md)
