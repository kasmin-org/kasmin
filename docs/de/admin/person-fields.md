# Stammdatenfelder für Personen

Jeder Verein führt über seine Personen ein paar Angaben, die keine Software im Voraus kennt: den Kraftnamen in einem
schamanischen Kreis, die Parzelle im Kleingartenverein, den Dienstgrad und die Größe der Montur in einem Verein für
historische Nachstellung, bis wann ein Erste-Hilfe-Kurs oder ein Ausweis gilt – und fast immer eine **Mitgliedsnummer**.
*Stammdatenfelder* fügen solche Angaben jeder Person hinzu: Sie stehen auf der Personenseite, als Spalte und Filter in
der Personenliste, im Export, als Platzhalter in Mails, in der REST-API und in MCP, in der Datenauskunft und werden
gelöscht, wenn eine Person anonymisiert wird.

## Stammdatenfeld oder Formular?

Kasmin hat zwei Arten, mehr über eine Person zu speichern, nebeneinander:

| | Stammdatenfeld | Formular (z. B. Sicherheitsblatt) |
|---|---|---|
| Für | einfache Angaben, die oft gebraucht werden: Mitgliedsnummer, Kraftname, Parzelle, Dienstgrad, Größe, „gültig bis“ | vertrauliche Angaben: Gesundheit, Medikamente, Allergien, Notfallkontakte, Versicherung |
| Gespeichert | **unverschlüsselt** | verschlüsselt mit dem Schlüssel der Installation |
| Filter, Spalte, Export, Mail | ja | nein (nur eigene Listen einer Veranstaltung; nie in Mails) |
| Verlauf | das Protokoll nennt die geänderten Felder | jede gespeicherte Version bleibt, einmal im Jahr bestätigt |
| Wer füllt es aus | die Verwaltung (Personenseite, Import, API); die Person im Portal oder in einem Formular, wo das Feld es erlaubt | die Person (Erwachsene) oder die Erziehungsberechtigten (Kinder) im Portal |

**Faustregel:** Was Sie nicht auf eine Liste schreiben würden, die an der Wand der Lagerküche hängt, gehört in ein
Formular, nicht in ein Stammdatenfeld. Gesundheitsdaten kommen nie in ein Stammdatenfeld.

## 1. Ein Feld anlegen

*Personen → Stammdatenfelder → Neu* (Rollen mit dem Recht, *Einstellungen* zu bearbeiten: Administrator:innen und
Vorstand; die anderen sehen die Seite nicht). Ein Feld eines anderen Bereichs als *Personen* (z. B. *Sicherheit*) verschiebt in
einen anderen Bereich, zeigt im Portal oder löscht nur, wer das Feld selbst ändern darf – sonst könnte sich der Vorstand ein Feld
des Bereichs *Sicherheit* selbst öffnen (in der API braucht das Token die Scopes des Bereichs, z. B. `health:read` und
`health:write`):

| Einstellung | Bedeutung |
|---|---|
| Name | eindeutig, so steht es überall, z. B. *Mitgliedsnummer*. Lässt sich später umbenennen; der Platzhalter in Mails behält die interne Kennung, die aus dem ersten Namen entstanden ist |
| Art | siehe unten; lässt sich nicht ändern, solange Personen einen Wert haben (legen Sie stattdessen ein neues Feld an) |
| Auswahlmöglichkeiten | bei *Auswahl*: die Möglichkeiten, in der angebotenen Reihenfolge. Eine Möglichkeit, die Personen gewählt haben, lässt sich nicht entfernen |
| Hilfetext | steht beim Bearbeiten unter dem Feld |
| Pflichtfeld | das Feld kann auf der Personenseite und in der API nicht leer bleiben. Importe und das Portal verlangen es nicht |
| Eindeutig | Text und Zahl: keine zwei Personen haben denselben Wert (Groß- und Kleinschreibung zählen nicht) |
| Wer sieht es / Wer bearbeitet es | ein Bereich der Rechte der Rollen (siehe unten) |
| Erinnerung vor Ablauf | Datumsfelder: eine Benachrichtigung so viele Tage vor dem Datum |
| Format, nächste Nummer, Vergabe | automatische Nummern, siehe Abschnitt 4 |
| Aktiv | ausgeschaltet verschwindet das Feld überall; seine Werte bleiben (auch in der Datenauskunft) |

Die Reihenfolge der Felder stellen Sie ein, indem Sie die Zeilen der Liste ziehen; Personenseite, Spalten und Export
folgen ihr.

| Art | Beispiel | Gespeichert als |
|---|---|---|
| Text | *Kraftname*: Flinker Otter | bis 255 Zeichen |
| Zahl | *Schuhgröße*: 42,5, *Parzelle*: 17 | bis 14 Stellen und 4 Nachkommastellen; `41,5` und `41.5` werden beide verstanden |
| Datum | *Erste-Hilfe-Kurs bis*: 31.05.2029 | ein Tag; auf Wunsch mit Erinnerung |
| Auswahl (eine) | *Dienstgrad*: Gefreite:r / Korporal / Wachtmeister:in | eine der Möglichkeiten |
| Auswahl (mehrere) | *Dienste*: Küche, Zelte | beliebig viele der Möglichkeiten |
| Automatische Nummer | *Mitgliedsnummer*: M-0042 | von Kasmin vergeben, eindeutig |

**Löschen** eines Feldes löscht seine Werte bei allen Personen; der Dialog sagt, wie viele Personen einen haben. Um
die Werte zu behalten, schalten Sie das Feld stattdessen aus.

### Wer ein Feld sieht und wer es bearbeitet

Beides ist ein **Bereich der Rechte** der Rollen, dieselben wie unter *Administration → Rollen*:

| Bereich | Typische Verwendung |
|---|---|
| Personen | alle, die Personen sehen, sehen das Feld (Standard) |
| Sicherheit | nur die Sicherheitsrolle und Administrator:innen, z. B. *Rettungsschwimmabzeichen bis* |
| Finanzen | nur die Finanzrollen, z. B. *Lastschriftmandat seit* |
| Einstellungen | nur die Verwaltung, z. B. eine Mitgliedsnummer, die sonst niemand ändern darf |

Administrator:innen sehen und bearbeiten immer jedes Feld. Beispiel mit drei Feldern und vier Rollen:

```
                         Kraftname          Mitgliedsnummer      Rettungsschwimmabzeichen bis
                         sieht: Personen    sieht: Personen      sieht: Sicherheit
                         bearb.: Personen   bearb.: Einstellungen bearb.: Sicherheit
  ─────────────────────  ─────────────────  ───────────────────  ────────────────────────────
  Administrator:in       sieht, bearbeitet  sieht, bearbeitet    sieht, bearbeitet
  Vorstand               sieht, bearbeitet  sieht, bearbeitet    –
  Sicherheitsrolle       sieht              sieht                sieht, bearbeitet
  Kassier:in             sieht              sieht                –
```

Ein Feld, das eine Rolle nicht sieht, fehlt für sie überall: auf der Personenseite, in Spalten und Filtern, im Export
und in den Benachrichtigungen. Ein Feld, das sie sieht, aber nicht bearbeiten darf, steht gesperrt im Formular; Kasmin
übernimmt keinen geänderten Wert eines gesperrten Feldes, egal, was der Browser schickt. Bearbeiten braucht das
Personenformular, also das Recht, *Personen* zu bearbeiten. Rollen für die eigenen Veranstaltungen sehen ein Feld ihres
Bereichs nur in den Listen ihrer Veranstaltungen (Teilnehmerliste und deren Fragen), nicht auf der Seite der Person und nicht in der
Personenliste. Beispiel: Wer im Vorstand ist (ohne *Sicherheit*) und für das Sommerlager eine Rolle mit *Sicherheit* hat, sieht das
Feld *Rettungsschwimmer bis* in der Teilnehmerliste des Sommerlagers, aber nicht in der eines anderen Lagers.

## 2. Auf der Personenseite

Die Personenseite zeigt einen Abschnitt **Weitere Angaben** mit den Feldern, die die angemeldete Person sehen darf;
*Bearbeiten* hat denselben Abschnitt zum Ausfüllen. Eine neue Person bekommt ihre automatischen Nummern beim Speichern
(mit der Vergabe *an jede neue Person*).

Datumswerte mit Erinnerung sind eingefärbt: **orange** mit *läuft in 12 Tagen ab* innerhalb der Tage der Erinnerung,
**rot** mit *abgelaufen*, wenn das Datum vorbei ist, sonst grün. Eine automatische Nummer, die noch leer ist, hat einen
Knopf *Nächste Nummer vergeben*.

## 3. In der Personenliste: Spalten, Filter, Export

*Personen* hat eine Spalte je Feld; sie sind ausgeblendet, bis sie über den Spalten-Knopf (rechts oben an der Tabelle)
gewählt werden, und lassen sich sortieren. Der **Export** (Excel, CSV, PDF) nimmt, was die Tabelle zeigt – mit den
gewählten Spalten sind die Stammdatenfelder in der Datei. Gespeicherte Ansichten behalten die gewählten Spalten und
Filter.

Der Filter (*Filter → Regel hinzufügen*) hat eine Bedingung je Feld in der Gruppe *Stammdatenfelder*:

| Art | Bedingungen |
|---|---|
| Text, automatische Nummer | enthält, beginnt mit, endet mit, ist gleich (jeweils auch verneint) |
| Zahl | ist gleich, mindestens, höchstens |
| Datum | ist, vor, nach, im Monat, im Jahr – auch relativ (*in den nächsten 2 Monaten*) |
| Auswahl | ist eine der gewählten Möglichkeiten |

Bedingungen lassen sich mit *und*, *oder* und *nicht* verbinden, auch mit allen anderen Bedingungen (Alter, Gruppen,
Mitgliedschaften, Veranstaltungen). **Beispiel:** „Team-Mitglieder, deren Erste-Hilfe-Kurs vor dem Sommerlager abläuft“ =
*Rolle ist Betreuung* **und** *Erste-Hilfe-Kurs bis vor 01.07.2027*. Das Ergebnis geht mit der Sammelaktion
*Aussendung* in eine Aussendung.

## 4. Automatische Nummern (Mitgliedsnummer)

Eine automatische Nummer ist ein Text, den Kasmin aus einem **Format** und einem Zähler macht:

| Format | Nächste Nummer | Vergibt |
|---|---|---|
| `{number}` (Standard) | 1 | 1, 2, 3 … |
| `M-{number:4}` | 42 | M-0042, M-0043 … (mindestens 4 Stellen; 10000 bleibt 10000) |
| `{year}-{number:3}` | 7 | 2027-007, 2027-008 … (das Jahr der Vergabe; der Zähler beginnt nicht jedes Jahr neu) |

Das Format braucht `{number}` oder `{number:N}` genau einmal. **Vergabe:**

- *an jede neue Person* – wer neu dazukommt (Formular der Verwaltung, Import, API, öffentliches Formular, Portal), bekommt die nächste Nummer;
- *mit der ersten Mitgliedschaft* – eine Person bekommt eine Nummer, wenn sie ihre erste Mitgliedschaft bekommt (nur Mitglieder);
- *nur von Hand* – mit dem Knopf auf der Personenseite, der Sammelaktion der Liste, *Allen ohne Nummer eine vergeben* in der Liste der Felder oder `POST /person-fields/{field}/numbers`.

**Nie doppelt, auch nicht im selben Moment.** Kasmin sperrt das Feld, während es eine Nummer wählt, und die Datenbank
hat einen eindeutigen Index auf den Nummern eines Feldes: Zwei Anfragen in derselben Sekunde warten aufeinander, und
selbst ein Fehler im Code könnte eine Nummer nicht doppelt speichern.

```
  Anfrage A (neue Person Ann)            Anfrage B (neue Person Ben)
  Feld „Mitgliedsnummer“ sperren ──┐
  nächste = 42 → M-0042 frei       │     Feld sperren … wartet
  M-0042 speichern, nächste = 43   │
  entsperren ──────────────────────┘───► nächste = 43 → M-0043 frei
                                         M-0043 speichern, nächste = 44, entsperren
```

Eine Nummer lässt sich von Hand eintragen (z. B. die Nummern eines früheren Systems): Sie muss frei sein, und der
Zähler **überspringt** vergebene Nummern. Beispiel: Der Zähler steht auf 42, ein Mitglied bekam M-0043 von Hand → die
nächste neue Person bekommt M-0044. Nummern werden nicht wieder vergeben: Wird eine Person anonymisiert, wird ihre
Nummer gelöscht, der Zähler läuft weiter. Eine Nummer im Formular zu leeren bewirkt nichts (eine Nummer geht nicht aus
Versehen verloren); die API leert sie mit `null`.

**Einmal alle nummerieren**: Nach dem Anlegen des Feldes nummeriert *Allen ohne Nummer eine vergeben* die Personen in
der Reihenfolge, in der sie in Kasmin angelegt wurden (bei der Vergabe *mit der ersten Mitgliedschaft*: alle Mitglieder).

## 5. Erinnerung vor Ablauf

Ein Datumsfeld mit *Erinnerung vor Ablauf: 30* schickt je Person und Datum **eine Benachrichtigung** 30 Tage vor dem
Datum, im Thema *Ablaufende Daten (Stammdatenfelder)* (*Meine Benachrichtigungen*: sofort, tägliche oder wöchentliche
Zusammenfassung). Sie erreicht nur, wer Personen **und** das Feld sehen darf – ein Rettungsschwimmabzeichen des
Bereichs *Sicherheit* wird dem Vorstand nicht gemeldet. Die Prüfung läuft jeden Morgen (06:45, braucht den Cronjob).

```
  Erste-Hilfe-Kurs bis: 1. Juni 2027, Erinnerung 30 Tage
  ───────┬───────────────────────────┬─────────────────────────────►
     2. Mai 2027                 1. Juni 2027
     Benachrichtigung: „Erste-   abgelaufen: rot auf der Personenseite
     Hilfe-Kurs bis von Kim Ash
     läuft am 01.06.2027 ab
     (in 30 Tagen).“
     ab jetzt orange
```

Ein geändertes Datum (der Kurs wurde bis 2029 erneuert) wird wieder erinnert, wenn seine Zeit kommt. Ein Datum, das
schon innerhalb der Tage eingetragen wird, wird am nächsten Morgen erinnert; ein Datum, das schon vorbei ist, nicht
(der Filter *vor heute* findet es).

## 6. In Mails

Jedes Feld des Bereichs *Personen* (*Wer sieht es: Personen*, die Voreinstellung) ist ein Platzhalter: `{{ recipient.fields.mitgliedsnummer|default('') }}` für die Empfänger:in,
`{{ children[0].fields.kraftname|default('') }}` für das erste Kind. *Platzhalter einfügen* im Editor führt sie als
*Feld: Mitgliedsnummer* an – niemand muss die interne Kennung kennen. Mit `|default('')` funktioniert eine Vorlage auch
noch, wenn das Feld später gelöscht wird. Bedingungen gehen ebenso: *Bedingung einfügen → Feld: Dienstgrad ist gleich
Korporal*.

**Felder anderer Bereiche stehen nie in Mails** (z. B. *Sicherheit*, *Finanzen*), ebenso wenig Antworten auf Fragen, die ein
solches Feld sind. Eine Mail sehen mehr Personen als ihre Empfänger:in – die Vorschau im Editor, die Durchsicht einer vorbereiteten
Aussendung, das Mail-Protokoll und REST/MCP –, und der Bereich begrenzt überall, wer ein Feld sieht. Ein Abzeichen des Bereichs
*Sicherheit* in einer Mail des Vorstands würde es dem Vorstand zeigen.

Werte in Mails: Datum als `01.03.2027` (Deutsch) oder `1 March 2027` (Englisch), Zahlen mit dem Dezimalzeichen der
Sprache (`42,5` / `42.5`), mehrere Möglichkeiten mit Beistrichen (`Küche, Zelte`). Beispiel:

```
Guten Tag {{ recipient.full_name }},
Ihre Mitgliedsnummer ist {{ recipient.fields.mitgliedsnummer|default('') }}.
{% if recipient.fields.erste_hilfe_kurs_bis|default('') %}Ihr Erste-Hilfe-Kurs gilt bis {{ recipient.fields.erste_hilfe_kurs_bis }}.{% endif %}
```

## 7. Datenschutz

- **Datenauskunft** (Art. 15 DSGVO): jeder Wert der Person, auch von ausgeschalteten Feldern, unter `fields`.
- **Anonymisieren** löscht jeden Wert, auch die Mitgliedsnummer; die Vorschau davor zeigt, wie viele.
- **Doppelte Einträge zusammenführen**: Die Werte gehen auf die Person über, die bleibt; wo beide einen Wert haben,
  gilt der der bleibenden Person.
- **Protokoll**: *person.fields_changed* nennt die geänderten Felder, nicht ihre Werte; eine vergebene Nummer steht mit
  der Nummer im Protokoll (*person.number_assigned*).
- Stammdatenfelder sind nicht verschlüsselt – siehe die Faustregel oben.

## 8. Überall, wo Personendaten vorkommen

| Wo | Was ein Feld dort tut | Wer |
|---|---|---|
| Personenseite, Personenliste, Filter, Export, Mails | siehe Abschnitte 2–6 | wer das Feld sehen / bearbeiten darf |
| **Portal** | von der Person gesehen oder geändert (Abschnitt 9) | die Person, die Erziehungsberechtigten eines Kindes |
| **Listen einer Veranstaltung** | weitere Spalten der Liste der Teilnehmenden (auch PDF, XLSX, CSV) | wer das Feld sehen darf |
| **Regeln von Gruppen** und Bedingungen von Automationen | hat einen Wert, ist, enthält, von–bis | wer das Feld sehen darf |
| **Import** (Datei, Webling, API) | Spalten `field:<Feld>` | wer das Feld ändern darf |
| **Fragen** von Veranstaltungen und öffentlichen Formularen | die Antwort kommt in das Feld | wer das Feld ändern darf, richtet die Frage ein |

Der Bereich eines Felds (*Wer sieht es*, *Wer bearbeitet es*) gilt überall: Ein Feld des Bereichs *Sicherheit* fehlt für
den Vorstand auf der Personenseite, in der Liste der Teilnehmenden, in den Regeln von Gruppen, im Assistenten des Imports und
im Formular-Editor – und in der REST-API und über MCP braucht das Token den Scope des Bereichs.

### 9. Im Portal

Je Feld, *Im Portal*:

| Einstellung | Die Person sieht | Die Person ändert |
|---|---|---|
| nicht angezeigt (Voreinstellung) | – | – |
| für die Person sichtbar | unter *Meine Daten* (bei einem Kind auf der Seite des Kindes) | – |
| von der Person änderbar | wie oben | ja, geprüft wie auf der Personenseite (Pflicht, eindeutig, Auswahl) |

Die Erziehungsberechtigten eines Kindes sehen und ändern seine Felder auf der Seite des Kindes, wie seine Adresse.
Automatische Nummern lassen sich im Portal nie ändern (*von der Person änderbar* wird für sie nicht angeboten); was ein
Browser für ein Feld schickt, das nicht geändert werden darf, wird ignoriert. Jede Änderung steht im Protokoll
(*person.fields_changed*, nur die Namen der Felder) und in den Benachrichtigungen *Geänderte Angaben*.

```
  Feld              Im Portal                  Portal „Meine Daten“ von Sam
  Mitgliedsnummer   für die Person sichtbar    Mitgliedsnummer   M-0042
  Kraftname         von der Person änderbar    Kraftname         [ Flinker Otter ]   ← änderbar
  Vorstandsnotiz    nicht angezeigt            (fehlt)
```

### 10. In den Listen einer Veranstaltung

*Veranstaltungen → Listen → Teilnehmende → Stammdatenfelder als Spalten*: siehe [Listen](lists.md#stammdatenfelder-in-der-liste-der-teilnehmenden).

### 11. In den Regeln von Gruppen

Eine Regel *Stammdatenfeld* mit *hat einen Wert*, *ist*, *enthält* oder *von … bis* (Datumswerte auch `today+30`): siehe
[Gruppen](groups.md#regeln-auf-stammdatenfelder).

### 12. Im Import

Spalten `field:<Feld>`, im Assistenten ein Abschnitt *Stammdatenfelder*: siehe [Import](import.md#stammdatenfelder).

### 13. Als Fragen von Formularen

Eine Frage der Art *Stammdatenfeld* in den Fragen einer Veranstaltung oder eines öffentlichen Formulars schreibt die
Antwort in das Feld – in ein leeres Feld immer, über einen Wert nur im Portal und nur, wenn die Person das Feld dort ändern
darf: siehe [Formulare](forms.md#fragen-die-in-stammdatenfelder-schreiben). **Beispiel:** Der Mitgliedsantrag (öffentliches
Formular, Art *Bewerbung*) fragt *Kraftname* und *Eintrittsdatum*; nach der Bestätigung hat das neue Mitglied beide Felder
ausgefüllt und, bei der Vergabe *mit der ersten Mitgliedschaft*, seine Mitgliedsnummer.

## 14. REST-API und MCP

Alles geht auch über die REST-API und MCP – siehe [API](api.md#personen): `GET /person-fields` (mit den Scopes, die die
Werte brauchen, und dem Platzhalter), Felder ändern mit `settings:write`, die Werte einer Person mit
`GET|PATCH /people/{id}/fields`, der Filter `GET /people?field=…&field_value=…` (oder `field_from`, `field_to`) und
`POST /person-fields/{field}/numbers`. MCP: `list_person_fields`, `get_person_field_values`, `set_person_field_values`,
`assign_person_numbers`, `create_person_field`, `update_person_field`, `delete_person_field` (mit `portal`). Auch die
anderen Stellen nehmen Felder: `get_event_list` (`fields`), `create_group` / `update_group` (Regeln), `import_preview` /
`import_people` (Spalten `field:…`), `save_form_definition` (Fragen der Art `person_field`). Ein Feld des Bereichs
*Sicherheit* braucht `health:read` / `health:write` mit dem Schalter *Gesundheits- und Sicherheitsdaten* des Tokens, bei einem
Token für KI-Assistenten außerdem die KI-Einstellung „Alle Daten“ (in REST und über MCP gleich, seit 0.40).

## Grenzen

- In der Statistik gibt es Stammdatenfelder noch nicht.
- Ein öffentliches Formular überschreibt nie einen bekannten Wert, und ein Import leert nie einen.
- Ein Wert je Feld und Person (mehrere nur bei *Auswahl (mehrere)*); kein Verlauf früherer Werte.
- Text bis 255 Zeichen, Zahlen bis 14 Stellen mit 4 Nachkommastellen.
