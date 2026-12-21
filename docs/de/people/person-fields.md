# Stammdatenfelder

## Wofür ist das?

Jeder Verein führt über seine Personen Angaben, die keine Software im Voraus kennt: die Parzelle im Kleingartenverein, den
Dienstgrad, bis wann ein Erste-Hilfe-Kurs gilt – und fast immer eine **Mitgliedsnummer**. *Stammdatenfelder* fügen solche Angaben
jeder Person hinzu. Sie stehen auf der Personenseite, als Spalte und Filter in der Personenliste, im Export, in Mails, in Regeln von Gruppen und im Import.

## Wann nehme ich es, wann etwas anderes?

Kasmin hat zwei Arten, mehr über eine Person zu speichern. Den Unterschied zu Gruppen und Mitgliedschaften erklärt [Begriffe](../getting-started/terms.md).

| | Stammdatenfeld | Formular (zum Beispiel das Sicherheitsblatt) |
|---|---|---|
| Für | einfache Angaben, die oft gebraucht werden | vertrauliche Angaben: Gesundheit, Medikamente, Zustimmungen |
| Gespeichert | **unverschlüsselt**, ein Wert | verschlüsselt, **jede Version bleibt** |
| Bestätigung | keine | einmal im Jahr oder vor einer Veranstaltung, mit Erinnerungen |
| Liste, Filter, Export, Mail | ja | nein |

**Faustregel:** Was Sie nicht auf eine Liste schreiben würden, die in der Küche hängt, gehört in ein
[Formular](../events/forms.md), nicht in ein Stammdatenfeld. Gesundheitsdaten kommen nie in ein Stammdatenfeld. Eintritts- und
Austrittsdatum sind gar kein Feld: Kasmin rechnet sie aus den [Mitgliedschaften](memberships.md#mitglied-eintrittsdatum-austrittsdatum).

## Beispiel

Der Kleingartenverein Sonnenwiese legt drei Felder an: *Mitgliedsnummer* (automatische Nummer, `M-{number:4}`), *Parzelle* (Zahl)
und *Wasseruhr geeicht bis* (Datum). Danach zeigt die Personenliste auf Wunsch eine Spalte *Parzelle*, und der Filter *Wasseruhr geeicht
bis* in den nächsten 2 Monaten findet, wer eine neue Uhr braucht.

## So geht's

### Ein Feld anlegen

1. *Personen → Stammdatenfelder*, **Stammdatenfeld anlegen** (Rollen, die Einstellungen bearbeiten dürfen: Administrator:innen und Vorstand).
2. *Name* (eindeutig) und *Art*: *Text* (bis 255 Zeichen), *Zahl* (bis 14 Stellen, 4 Nachkommastellen), *Datum*, *Auswahl* oder *Automatische Nummer*.
   Die Art lässt sich nicht mehr ändern, sobald Personen einen Wert haben.
3. Bei *Auswahl* tragen Sie die Möglichkeiten ein und schalten *Mehrere möglich* ein, wenn mehrere gewählt werden dürfen. Umbenennen
   wirkt überall; eine entfernte Möglichkeit bleibt bei den Personen, die sie haben, und wird niemand sonst mehr angeboten.
4. Optional *Hilfetext*, *Pflichtfeld* (die Personenseite lässt es nicht leer; Importe und das Portal verlangen es nicht) und *Feldgruppe*.
5. Speichern. Die Reihenfolge ändern Sie durch Ziehen der Zeilen; Personenseite, Spalten und Export folgen ihr.

*Aktiv* aus blendet ein Feld überall aus, die Werte bleiben. **Löschen** entfernt auch die Werte aller Personen; der Dialog nennt die Zahl.

### Festlegen, wer ein Feld sieht und ändert

*Wer sieht und bearbeitet es* hat drei Möglichkeiten:

| Möglichkeit | Typisch für |
|---|---|
| *Alle mit Zugriff auf Personen* (Voreinstellung) | Kraftname, Mitgliedsnummer |
| *Nur wer Gesundheitsdaten sehen darf* | Rettungsschwimmabzeichen bis |
| *Nur wer Finanzen sehen darf* | Lastschriftmandat seit |

Wer das Feld sehen darf, folgt aus den Rechten der Rollen unter *Administration → Rollen*; ändern darf es, wer auch den Bereich
bearbeiten darf, Administrator:innen immer. Ein Feld, das eine Rolle nicht sieht, fehlt für sie überall: auf der Seite, in
Spalten, Filtern, Export, Regeln und Importen. Ändern geht nur im Personenformular, also mit dem Recht, *Personen* zu bearbeiten.

### Eine Mitgliedsnummer einrichten

1. Legen Sie ein Feld der Art *Automatische Nummer* an. Das *Format* braucht `{number}` genau einmal: `{number}` gibt 1, 2, 3 …;
   `M-{number:4}` gibt M-0042; `{year}-{number:3}` gibt 2027-007. *Nächste Nummer* ist die, die die nächste Person bekommt.
2. Wählen Sie bei *Nummer vergeben bei*:
   - *jeder neuen Person*: sofort beim Anlegen;
   - *erster Mitgliedschaft (nicht für die Dauer einer Veranstaltung)* (Voreinstellung): mit der ersten dauerhaften Mitgliedschaft, die übliche Mitgliedsnummer;
   - *erster Mitgliedschaft, auch für die Dauer einer Veranstaltung*: auch Gäste eines Lagers bekommen eine;
   - *nur von Hand*: mit **Nächste Nummer vergeben** auf der Personenseite oder einer Sammelaktion in der Liste.
3. Für schon vorhandene Personen: in der Liste der Felder **Allen ohne Nummer eine vergeben**. Das geschieht in Blöcken; was nicht in eine Anfrage passt,
   vergibt der Cronjob in den nächsten Minuten, oder Sie klicken noch einmal.

Eine Nummer kommt nie doppelt vor, und eine Person bekommt je Feld nur eine. Von Hand eingetragene Nummern (etwa aus einem alten
System) überspringt der Zähler. Nummern werden nicht wieder vergeben; wer anonymisiert wird, verliert seine. Eine Nummer im Formular zu leeren, bewirkt nichts.

### Ein Feld im Portal zeigen

*Im Portal* hat drei Stufen: *nicht angezeigt* (Voreinstellung), *für die Person sichtbar* (unter *Meine Daten*, bei einem Kind auf der
Seite des Kindes) und *von der Person änderbar*. Automatische Nummern lassen sich dort nie ändern.

### Felder unter Überschriften ordnen

*Personen → Stammdatenfelder → Feldgruppen* legt Überschriften an, zum Beispiel *Für das Ferienlager*. Weisen Sie jedem Feld eine
*Feldgruppe* zu; Personenseite und Portal zeigen zuerst *Weitere Angaben*, dann jede Feldgruppe. Eine entfernte Feldgruppe behält ihre Felder.

## Wo ein Feld überall vorkommt

- **Liste und Export:** Spalten über den Spaltenknopf, sortierbar. **Filter → Regel hinzufügen** hat je Feld Bedingungen (Text: enthält,
  beginnt mit …; Zahl: gleich, mindestens, höchstens; Datum: vor, nach, im Monat, auch relativ wie *in den nächsten 2 Monaten*; Auswahl: ist eine der gewählten).
  Das Ergebnis geht mit der Sammelaktion *An die Auswahl schreiben* in eine Aussendung.
- **Mehrere Personen ändern:** [N ändern](people.md#mehrere-personen-auf-einmal-ändern) setzt einen Wert bei vielen (nicht bei Nummern und eindeutigen Feldern).
- **Gruppen:** die Regel *Stammdatenfeld* ([Regeln auf Stammdatenfelder](groups.md#regeln-auf-stammdatenfelder)).
- **Import:** Spalten `field:<Feld>` ([Importieren](import.md#stammdatenfelder)).
- **Listen einer Veranstaltung** als weitere Spalten ([Listen](../events/lists.md)) und als Frage in Formularen ([Formulare](../events/forms.md)).
- <a id="6-in-mails"></a>**Mails:** Jedes Feld für alle mit Zugriff auf Personen ist ein Platzhalter, zum Beispiel
  `{{ recipient.fields.mitgliedsnummer|default('') }}`. *Platzhalter einfügen* im Mail-Editor führt es als *Feld: Mitgliedsnummer* an. Felder der Bereiche *Gesundheitsdaten*
  und *Finanzen* stehen nie in Mails. Mehr: [Mails und Vorlagen](../communication/mail.md).
- **Datenschutz:** Die Datenauskunft nennt jeden Wert, Anonymisieren löscht sie, beim Zusammenführen gilt der Wert der bleibenden Person. Die Änderungen stehen im Protokoll, ohne die Werte.

Kasmin erinnert niemanden an ein Datum, das abläuft. Nutzen Sie den Filter oder eine [Gruppe](groups.md#regeln-auf-stammdatenfelder) mit der Regel *von … bis*
(`today` bis `today+30`) und schreiben Sie ihr.

## Feste Felder von Kasmin

Dieselbe Seite zeigt auch die **festen Felder**: Vorname, Nachname, Geburtsdatum, Geschlecht, E-Mail-Adresse, Mobilnummer, Adresse und Land,
mit einem Schloss und dem Typ *Fest (Kasmin)*, in einer Reihenfolge mit den eigenen. Sie lassen sich nicht löschen und behalten ihren Typ, aber Sie können:

- **umbenennen** (leer = Standardname) und einen **Hilfetext** setzen, der beim Ausfüllen steht;
- **ein- und ausblenden**, getrennt für *In der Verwaltung angezeigt* und *Im Portal*. Blenden Sie ein Feld aus, das Kasmin braucht,
  fragt Kasmin zuerst und nennt, was dann nicht mehr geht (ohne Geburtsdatum greifen keine Altersgrenzen);
- **zur Pflicht machen** (*Pflichtfeld*): Das gilt überall, wo das Feld angezeigt wird.

### Die Regeln

- Vorname und Nachname sind immer angezeigt und immer Pflicht.
- Die E-Mail-Adresse ist immer angezeigt (sie ist die Anmeldung) und keine Pflicht, solange Kinder verwendet werden: Sie haben oft keine eigene.
- Ein Pflichtfeld muss in der Verwaltung oder im Portal angezeigt werden.
- Ausgeblendete Felder fehlen im Personenformular, in der Liste und im Export, ihre Werte bleiben aber erhalten und werden weiter importiert.

## Typische Fehler

- **Allergien in ein Feld geschrieben.** Felder sind unverschlüsselt. Verwenden Sie ein Formular wie das Sicherheitsblatt.
- **Die Art lässt sich nicht ändern.** Personen haben schon Werte. Legen Sie ein neues Feld an.
- **Eine Nummer ist doppelt vergeben.** Kasmin lehnt eine Nummer ab, die schon eine andere Person hat.
- **Ein Feld fehlt in der Liste.** Ihre Rolle sieht den Bereich des Felds nicht, oder die Spalte ist ausgeblendet.

## Verwandte Themen

- [Personen](people.md)
- [Mitgliedschaften](memberships.md)
- [Gruppen](groups.md)
- [Importieren](import.md)
- [Rollen](../administration/roles.md)
