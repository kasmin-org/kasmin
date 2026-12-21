# Stammdatenfelder für Personen

Jeder Verein führt über seine Personen ein paar Angaben, die keine Software im Voraus kennt: den Kraftnamen in einem
schamanischen Kreis, die Parzelle im Kleingartenverein, den Dienstgrad und die Größe der Montur in einem Verein für
historische Nachstellung, bis wann ein Erste-Hilfe-Kurs oder ein Ausweis gilt – und fast immer eine **Mitgliedsnummer**.
*Stammdatenfelder* fügen solche Angaben jeder Person hinzu: Sie stehen auf der Personenseite, als Spalte und Filter in
der Personenliste, im Export, als Platzhalter in Mails, in der REST-API und in MCP, in der Datenauskunft und werden
gelöscht, wenn eine Person anonymisiert wird.

## Was gehört wohin – Stammdatenfeld oder Formular?

Kasmin hat zwei Arten, mehr über eine Person zu speichern, nebeneinander:

| | Stammdatenfeld | Formular (z. B. Sicherheitsblatt) |
|---|---|---|
| Für | einfache Angaben, die oft gebraucht werden: Mitgliedsnummer, Führerschein, Auto, „gültig bis“ | vertrauliche Angaben: Gesundheit, Medikamente, Allergien, Notfallkontakte, Zustimmungen für den Notfall |
| Gespeichert | **unverschlüsselt** | verschlüsselt mit dem Schlüssel der Installation |
| Versionen | ein Wert; das Protokoll nennt nur das geänderte Feld | **jede gespeicherte Version bleibt**: wer wann was geändert hat |
| Bestätigung und Status | keine – ein Wert ist einfach da oder nicht | einmal im Jahr oder vor einer Veranstaltung **bestätigt**; Status *fehlt*, *abgelaufen*, *bestätigt*, Erinnerungen und Aufgaben im Portal |
| Filter, Spalte, Export, Mail | ja | nein (nur eigene Listen einer Veranstaltung; nie in Mails) |
| Für wen | alle | Kinder, Erwachsene, alle oder Mitglieder bestimmter Gruppen ([Formulare](../events/forms.md#nur-für-mitglieder-bestimmter-gruppen)) |
| Wer füllt es aus | die Verwaltung (Personenseite, Import, API); die Person im Portal oder in einem Formular, wo das Feld es erlaubt | die Person (Erwachsene) oder die Erziehungsberechtigten (Kinder) im Portal |

**Faustregel:** Was Sie nicht auf eine Liste schreiben würden, die an der Wand der Küche hängt, gehört in ein
Formular, nicht in ein Stammdatenfeld. Gesundheitsdaten kommen nie in ein Stammdatenfeld.

| Angabe | Wohin | Warum |
|---|---|---|
| Mitgliedsnummer | **Stammdatenfeld** (automatische Nummer) | von Kasmin vergeben, eindeutig, gebraucht in Listen, Mails, Rechnungen und im Export |
| Eintrittsdatum, Austrittsdatum | **keines von beiden** | Kasmin berechnet sie aus den [Mitgliedschaften](memberships.md#mitglied-eintrittsdatum-austrittsdatum); Filter „Mitglied seit mindestens 25 Jahren“, Regel *Jahre der Mitgliedschaft* |
| Führerschein | **Stammdatenfeld** (Auswahl) | ein Wert, gebraucht als Spalte der Teamliste und für den Fahrtenplan |
| Auto (Kennzeichen, Sitzplätze) | **Stammdatenfeld** (Text) | gebraucht für den Fahrtenplan; nicht vertraulich |
| Erste-Hilfe-Kurs gültig bis | **Stammdatenfeld** (Datum) | der Filter und eine Gruppe „Kurs läuft ab“ finden, wer einen neuen braucht |
| Allergien | **Formular** (Sicherheitsblatt) | Gesundheitsdaten: verschlüsselt, vor jedem Ferienlager bestätigt, jede Version bleibt – wer hat wann was angegeben |
| Medikamente | **Formular** (Sicherheitsblatt) | Gesundheitsdaten, die sich ändern; das Ferienlager braucht die bestätigte, aktuelle Version |
| Zustimmungen für den Notfall (Behandlung, Transport) | **Formular** (Sicherheitsblatt) | eine Zustimmung braucht den Text, dem zugestimmt wurde, die Version, das Datum und die Bestätigung der Erziehungsberechtigten |

## Feste Felder von Kasmin

Dieselbe Seite *Personen → Stammdatenfelder* zeigt auch die **festen Felder** – Vorname, Nachname, Geburtsdatum,
Geschlecht, E-Mail-Adresse, Mobilnummer, Adresse und Land –, mit einem Schloss und dem Typ *Fest (Kasmin)*, in **einer
Reihenfolge** mit den eigenen Feldern. Unter jedem Namen steht, wofür Kasmin das Feld braucht.

- **Reihenfolge:** Zeilen ziehen. Sie ist die Reihenfolge des Personenformulars und des Portals; Felder ohne Abschnitt
  stehen zuerst unter *Person*, dann jede [Feldgruppe](#16-feldgruppen-überschriften). Auch ein festes Feld kann in eine
  Feldgruppe.
- **Umbenennen:** *Bearbeiten* → *Name*; leer gibt den Standardnamen zurück.
- **Hilfetext:** *Bearbeiten* → *Hilfetext*; steht beim Feld, wo jemand es ausfüllt, z. B. beim *Geschlecht* eines Kindes: „Wir planen damit
  die Zimmer. Bei Fragen schreiben Sie uns bitte.“ Am Anfang leer.
- **Ein- und ausblenden:** *Aktiv* (in der Liste) bzw. *In der Verwaltung angezeigt* und *Im Portal* (im Dialog) – getrennt.
  Ein Feld auszublenden, das Kasmin verwendet, fragt zuerst und nennt, was dann nicht mehr geht, z. B. *Geburtsdatum →
  Altersgrenzen*.
- **Pflicht:** der Schalter *Pflichtfeld* – er gilt überall, wo das Feld angezeigt wird (Personenformular, Portal); REST und
  MCP lehnen ab, es zu leeren.
- **Gesperrt:** Vor- und Nachname und die E-Mail-Adresse sind immer angezeigt; die Namen sind immer Pflicht, die
  E-Mail-Adresse nie (Kinder haben oft keine). Der Typ ändert sich nie, ein festes Feld lässt sich nicht löschen.
- **Überall sonst:** Personenliste und ihr Export, Import-Assistent und öffentliche Formulare nehmen die eigenen Namen.
  Ein in der Verwaltung ausgeblendetes Feld hat keine Spalte und wird im Import nicht angeboten (eine gleichnamige Spalte der
  Datei wird trotzdem importiert); ein im Portal ausgeblendetes Feld fragen öffentliche Formulare nicht.

[Technische Details →](person-fields.md)

## 1. Ein Feld anlegen

*Personen → Stammdatenfelder → Neu* (Rollen mit dem Recht, *Einstellungen* zu bearbeiten: Administrator:innen und
Vorstand; die anderen sehen die Seite nicht). Ein Feld eines anderen Bereichs als *Personen* (z. B. *Gesundheitsdaten*) verschiebt in
einen anderen Bereich, zeigt im Portal oder löscht nur, wer das Feld selbst ändern darf – sonst könnte sich der Vorstand ein Feld
des Bereichs *Gesundheitsdaten* selbst öffnen (in der API braucht das Token die Scopes des Bereichs, `health:read` und
`health:write`):

| Einstellung | Bedeutung |
|---|---|
| Name | eindeutig, so steht es überall, z. B. *Mitgliedsnummer*. Lässt sich später umbenennen; der Platzhalter in Mails behält die interne Kennung, die aus dem ersten Namen entstanden ist |
| Art | siehe unten; lässt sich nicht ändern, solange Personen einen Wert haben (legen Sie stattdessen ein neues Feld an) |
| Möglichkeiten | bei *Auswahl*: was zur Auswahl steht, in der angebotenen Reihenfolge – mit denselben Einstellungen und Knöpfen wie in Formularen, siehe [unten](#möglichkeiten-einer-auswahl) |
| Mehrere möglich | bei *Auswahl*: zum Ankreuzen statt nur eine. Zurück auf eine geht nur, solange niemand mehrere gewählt hat |
| Hilfetext | steht beim Bearbeiten unter dem Feld |
| Pflichtfeld | das Feld kann auf der Personenseite und in der API nicht leer bleiben. Importe und das Portal verlangen es nicht |
| Wer sieht und bearbeitet es | alle mit Zugriff auf Personen, nur wer Gesundheitsdaten sehen darf, oder nur wer Finanzen sehen darf (siehe unten) |
| Format, nächste Nummer, Nummer vergeben bei | automatische Nummern, siehe Abschnitt 4 |
| Feldgruppe | die Überschrift, unter der das Feld auf der Personenseite und im Portal steht, siehe Abschnitt 16; leer: *Weitere Angaben* |
| Aktiv | ausgeschaltet verschwindet das Feld überall; seine Werte bleiben (auch in der Datenauskunft) |

Die Reihenfolge der Felder stellen Sie ein, indem Sie die Zeilen der Liste ziehen; Personenseite, Spalten und Export
folgen ihr.

| Art | Beispiel | Gespeichert als |
|---|---|---|
| Text | *Kraftname*: Flinker Otter | bis 255 Zeichen |
| Zahl | *Schuhgröße*: 42,5, *Parzelle*: 17 | bis 14 Stellen und 4 Nachkommastellen; `41,5` und `41.5` werden beide verstanden |
| Datum | *Erste-Hilfe-Kurs bis*: 31.05.2029 | ein Tag |
| Auswahl | *Dienstgrad*: Gefreite:r / Korporal / Wachtmeister:in; mit *Mehrere möglich* z. B. *Dienste*: Küche, Zelte | welche Möglichkeit gewählt wurde, mit ihrem Text – nicht die Bezeichnung |
| Automatische Nummer | *Mitgliedsnummer*: M-0042 | von Kasmin vergeben, eindeutig |

**Löschen** eines Feldes löscht seine Werte bei allen Personen; der Dialog sagt, wie viele Personen einen haben. Um
die Werte zu behalten, schalten Sie das Feld stattdessen aus.

### Möglichkeiten einer Auswahl

Die Möglichkeiten funktionieren genau wie in Formularen: [Möglichkeiten einer Auswahl](../events/forms.md#möglichkeiten-einer-auswahl) beschreibt
den Editor, *Mit Textfeld*, *Nichts zu melden* und die Knöpfe *Ja/Nein einfügen* und *Krankenversicherungen einfügen*. Für Stammdatenfelder
heißt das:

| Was Sie tun | Was mit den Personen passiert |
|---|---|
| *Korporal* in *Unteroffizier:in* umbenennen | alle Korporale sind Unteroffizier:innen: in der Liste, in Filtern, in Regeln von Gruppen, in Mails |
| *Gefreite:r* entfernen, niemand hat es gewählt | die Möglichkeit ist weg |
| *Gefreite:r* entfernen, drei Personen haben es gewählt | sie steht grau am Ende (*nicht mehr angeboten*); die drei behalten sie, und der Filter findet sie weiter; niemand sonst kann sie wählen |
| die Reihenfolge ändern | die Spalte der Personenliste sortiert nach der neuen Reihenfolge |

Steht das Feld als Frage in einem Formular, zu dem es schon Antworten gibt, bleibt eine entfernte Möglichkeit ebenfalls erhalten, auch wenn gerade
niemand sie gewählt hat: Sonst wären die alten Antworten nicht mehr lesbar.

Haben zwei Personen dasselbe Feld gleichzeitig offen, speichert Kasmin nur die erste Änderung der Möglichkeiten. Die zweite wird abgelehnt, mit dem
Hinweis, das Feld neu zu öffnen – sonst würde sie wieder entfernen, was im anderen Fenster dazugekommen ist.

### Wer ein Feld sieht und bearbeitet

Eine Auswahl, *Wer sieht und bearbeitet es*, mit drei Möglichkeiten. Wer das Feld sieht, folgt aus den Rechten der Rollen
unter *Administration → Rollen*; wer diesen Bereich auch bearbeiten darf, bearbeitet das Feld:

| Möglichkeit | Typische Verwendung |
|---|---|
| Alle mit Zugriff auf Personen | die Voreinstellung, z. B. *Kraftname* oder die Mitgliedsnummer |
| Nur wer Gesundheitsdaten sehen darf | z. B. *Rettungsschwimmabzeichen bis*. Allergien, Medikamente oder Diagnosen gehören trotzdem in ein Formular (Felder sind unverschlüsselt) |
| Nur wer Finanzen sehen darf | z. B. *Lastschriftmandat seit* |

Administrator:innen sehen und bearbeiten immer jedes Feld. Beispiel mit drei Feldern und vier Rollen:

```
                         Kraftname          Rettungsschwimmabzeichen bis   Lastschriftmandat seit
                         alle               Gesundheitsdaten               Finanzen
  ─────────────────────  ─────────────────  ─────────────────────────────  ──────────────────────
  Administrator:in       sieht, bearbeitet  sieht, bearbeitet              sieht, bearbeitet
  Vorstand               sieht, bearbeitet  –                              sieht, bearbeitet
  Gesundheitsdaten       sieht              sieht, bearbeitet              –
  Kassier:in             sieht              –                              sieht, bearbeitet
```

Ein Feld, das eine Rolle nicht sieht, fehlt für sie überall: auf der Personenseite, in Spalten und Filtern, im Export
und in den Benachrichtigungen. Ein Feld, das sie sieht, aber nicht bearbeiten darf, steht gesperrt im Formular; Kasmin
übernimmt keinen geänderten Wert eines gesperrten Feldes, egal, was der Browser schickt. Bearbeiten braucht das
Personenformular, also das Recht, *Personen* zu bearbeiten. Rollen für die eigenen Veranstaltungen sehen ein Feld ihres
Bereichs nur in den Listen ihrer Veranstaltungen (Teilnehmerliste und deren Fragen), nicht auf der Seite der Person und nicht in der
Personenliste. Beispiel: Wer im Vorstand ist (ohne *Gesundheitsdaten*) und für das Ferienlager eine Rolle mit *Gesundheitsdaten* hat, sieht das
Feld *Rettungsschwimmer bis* in der Teilnehmerliste des Ferienlagers, aber nicht in der eines anderen Ferienlagers.

## 2. Auf der Personenseite

Die Personenseite zeigt einen Abschnitt **Weitere Angaben** mit den Feldern, die die angemeldete Person sehen darf, danach
einen Abschnitt je [Feldgruppe](#16-feldgruppen-überschriften) (z. B. *Für das Ferienlager*); *Bearbeiten* hat dieselben Abschnitte
zum Ausfüllen. Eine neue Person bekommt ihre automatischen Nummern beim Speichern
(bei *Nummer vergeben bei: jeder neuen Person*).

Eine automatische Nummer, die noch leer ist, hat einen Knopf *Nächste Nummer vergeben*.

## 3. In der Personenliste: Spalten, Filter, Export

*Personen* hat eine Spalte je Feld; sie sind ausgeblendet, bis sie über den Spalten-Knopf (rechts oben an der Tabelle)
gewählt werden, und lassen sich sortieren – eine Auswahl in der Reihenfolge ihrer Möglichkeiten. Der **Export** (Excel, CSV, PDF) nimmt, was die Tabelle zeigt – mit den
gewählten Spalten sind die Stammdatenfelder in der Datei.

Der Filter (*Filter → Regel hinzufügen*) hat eine Bedingung je Feld in der Gruppe *Stammdatenfelder*:

| Art | Bedingungen |
|---|---|
| Text, automatische Nummer | enthält, beginnt mit, endet mit, ist gleich (jeweils auch verneint) |
| Zahl | ist gleich, mindestens, höchstens |
| Datum | ist, vor, nach, im Monat, im Jahr – auch relativ (*in den nächsten 2 Monaten*) |
| Auswahl | ist eine der gewählten Möglichkeiten, auch eine nicht mehr angebotene |

Bedingungen lassen sich mit *und*, *oder* und *nicht* verbinden, auch mit allen anderen Bedingungen (Alter, Gruppen,
Mitgliedschaften, Veranstaltungen). **Beispiel:** „Team-Mitglieder, deren Erste-Hilfe-Kurs vor dem Ferienlager abläuft“ =
*Rolle ist Team* **und** *Erste-Hilfe-Kurs bis vor 01.07.2027*. Das Ergebnis geht mit der Sammelaktion
*Aussendung* in eine Aussendung.

## 4. Automatische Nummern (Mitgliedsnummer)

Eine automatische Nummer ist ein Text, den Kasmin aus einem **Format** und einem Zähler macht:

| Format | Nächste Nummer | Vergibt |
|---|---|---|
| `{number}` (Standard) | 1 | 1, 2, 3 … |
| `M-{number:4}` | 42 | M-0042, M-0043 … (mindestens 4 Stellen; 10000 bleibt 10000) |
| `{year}-{number:3}` | 7 | 2027-007, 2027-008 … (das Jahr der Vergabe; der Zähler beginnt nicht jedes Jahr neu) |

Das Format braucht `{number}` oder `{number:N}` genau einmal. **Nummer vergeben bei** (vier
Einstellungen):

| Einstellung | Wer bekommt eine Nummer, und wann | Typisch für |
|---|---|---|
| *jeder neuen Person* | wer neu dazukommt (Formular der Verwaltung, Import, API, öffentliches Formular, Portal), sofort | eine Kunden- oder Teilnehmernummer |
| *erster Mitgliedschaft (nicht für die Dauer einer Veranstaltung)* (Voreinstellung) | eine Person bekommt eine Nummer mit ihrer ersten dauerhaften Mitgliedschaft | die Mitgliedsnummer eines Vereins |
| *erster Mitgliedschaft, auch für die Dauer einer Veranstaltung* | wie oben, aber auch eine Mitgliedschaft, die nur für die Dauer einer Veranstaltung gilt (siehe [Mitgliedschaften für eine Veranstaltung](memberships.md)), zählt | ein Verein, dessen Gäste für das Ferienlager Mitglied werden und dann schon ihre Nummer bekommen sollen |
| *nur von Hand* | mit dem Knopf auf der Personenseite, der Sammelaktion der Liste, *Allen ohne Nummer eine vergeben* in der Liste der Felder oder `POST /person-fields/{field}/numbers` | Nummern aus einem früheren System, Spinde |

```
  Ann: 01.03. Gastmitgliedschaft „Ferienlager“ (für die Veranstaltung)   → 15.04. dauerhafte Mitgliedschaft „Ordentliches Mitglied“

  erster Mitgliedschaft (nicht Veranst.) –                                   M-0042 am 15.04.
  erster Mitgliedschaft, auch Veranst.  M-0042 am 01.03.                    (behält M-0042, keine zweite Nummer)
  jeder neuen Person                    M-0042, als Ann angelegt wurde
  nur von Hand                          –                                   –   (Knopf, Sammelaktion)
```

Eine Person bekommt je Feld nur einmal eine Nummer: Eine spätere Mitgliedschaft gibt keine zweite. *Allen ohne Nummer eine
vergeben* folgt der Einstellung ebenfalls: bei *erster Mitgliedschaft (nicht für die Dauer einer Veranstaltung)* alle Personen mit einer dauerhaften
Mitgliedschaft, bei *erster Mitgliedschaft, auch für die Dauer einer Veranstaltung* alle Personen mit irgendeiner
Mitgliedschaft (API: `year_membership` und `any_membership`). Die
Nummer wird allein nach dieser Einstellung vergeben.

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
der Reihenfolge, in der sie in Kasmin angelegt wurden (mit der Voreinstellung: alle Personen mit
einer dauerhaften Mitgliedschaft).

**Viele Personen auf einmal:** Nummern werden in **Blöcken zu 100 Personen** vergeben, jeder in einer Transaktion
(zuerst werden die Personen des Blocks gesperrt, dann das Feld – dieselbe Reihenfolge wie bei einer einzelnen Nummer, sodass sich
beide nie gegenseitig blockieren), höchstens etwa 20 Sekunden je Klick oder API-Aufruf. 4.000 Personen dauern etwa 9 Sekunden
und sind sofort fertig. Warten mehr Personen, als in die Zeit
einer Anfrage passen, sagt die Meldung „… Personen warten noch auf ihre Nummer“, die Liste der Felder zeigt *noch … offen*
unter der Anzahl, und der **Cronjob** vergibt den Rest in den nächsten Minuten (ein Block von 20 Sekunden je Lauf) – oder Sie
klicken noch einmal, um gleich weiterzumachen. Eine Auswahl der Sammelaktion wartet als diese Auswahl; *Allen ohne Nummer eine
vergeben* geht einer Auswahl vor. Die API antwortet mit `remaining`.

### Das Eintrittsdatum ist kein Feld

Kein Datumsfeld trägt sich selbst ein. Seit wann jemand Mitglied ist – und bis wann –, berechnet Kasmin aus den
Mitgliedschaften und zeigt es auf der Personenseite, in Listen, Filtern, Regeln und Mails: siehe
[Mitgliedschaften](memberships.md#mitglied-eintrittsdatum-austrittsdatum).

## 5. Daten, die ablaufen

Kasmin erinnert niemanden an ein Datum, das abläuft. Wessen Erste-Hilfe-Kurs bald endet, zeigt der Filter der Personenliste
auf das Feld (*in den nächsten 2 Monaten*), oder eine [Gruppe](groups.md#regeln-auf-stammdatenfelder) mit der Regel *Erste-Hilfe-Kurs bis* von `today`
bis `today+30`, an die Sie eine Aussendung schicken.

## 6. In Mails

Jedes Feld für alle mit Zugriff auf Personen (die Voreinstellung) ist ein Platzhalter: `{{ recipient.fields.mitgliedsnummer|default('') }}` für die Empfänger:in,
`{{ children[0].fields.kraftname|default('') }}` für das erste Kind. *Platzhalter einfügen* im Editor führt sie als
*Feld: Mitgliedsnummer* an – niemand muss die interne Kennung kennen. Mit `|default('')` funktioniert eine Vorlage auch
noch, wenn das Feld später gelöscht wird. Bedingungen gehen ebenso: *Bedingung einfügen → Feld: Dienstgrad ist gleich
Korporal*.

**Felder anderer Bereiche stehen nie in Mails** (z. B. *Gesundheitsdaten*, *Finanzen*), ebenso wenig Antworten auf Fragen, die ein
solches Feld sind. Eine Mail sehen mehr Personen als ihre Empfänger:in – die Vorschau im Editor, die Durchsicht einer vorbereiteten
Aussendung, das Mailprotokoll und REST/MCP –, und der Bereich begrenzt überall, wer ein Feld sieht. Ein Abzeichen des Bereichs
*Gesundheitsdaten* in einer Mail des Vorstands würde es dem Vorstand zeigen.

Werte in Mails: Datum als `01.03.2027` (Deutsch) oder `1 March 2027` (Englisch), Zahlen mit dem Dezimalzeichen der
Sprache (`42,5` / `42.5`), eine Auswahl mit ihrer Bezeichnung und ihrem Text (`Ja, und zwar: Nüsse`), mehrere mit
Strichpunkten (`Küche; Zelte`). Beispiel:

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
| **Portal** | von der Person gesehen oder geändert (Abschnitt 9) | die Person, die erziehungsberechtigte Person eines Kindes |
| **Listen einer Veranstaltung** | weitere Spalten der Liste der Teilnehmenden (auch PDF, XLSX, CSV) | wer das Feld sehen darf |
| **Regeln von Gruppen** und Bedingungen von Automationen | hat einen Wert, ist, enthält, von–bis | wer das Feld sehen darf |
| **Import** (Datei, Webling, API) | Spalten `field:<Feld>` | wer das Feld ändern darf |
| **Fragen** von Veranstaltungen und öffentlichen Formularen | die Antwort kommt in das Feld | wer das Feld ändern darf, richtet die Frage ein |

Der Bereich eines Felds (*Wer sieht und bearbeitet es*) gilt überall: Ein Feld des Bereichs *Gesundheitsdaten* fehlt für
den Vorstand auf der Personenseite, in der Liste der Teilnehmenden, in den Regeln von Gruppen, im Assistenten des Imports und
im Formular-Editor – und in der REST-API und über MCP braucht das Token den Scope des Bereichs.

### 9. Im Portal

Je Feld, *Im Portal*:

| Einstellung | Die Person sieht | Die Person ändert |
|---|---|---|
| nicht angezeigt (Voreinstellung) | – | – |
| für die Person sichtbar | unter *Meine Daten* (bei einem Kind auf der Seite des Kindes) | – |
| von der Person änderbar | wie oben | ja, geprüft wie auf der Personenseite (Pflicht, eindeutig, Auswahl) |

Die erziehungsberechtigte Person eines Kindes sieht und ändert seine Felder auf der Seite des Kindes, wie seine Adresse.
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

Im Reiter *Listen* einer Veranstaltung, Liste *Teilnehmende*, *Stammdatenfelder als Spalten*: siehe [Listen](../events/lists.md#stammdatenfelder-in-der-liste-der-teilnehmenden).

### 11. In den Regeln von Gruppen

Eine Regel *Stammdatenfeld* mit *hat einen Wert*, *ist*, *enthält* oder *von … bis* (Datumswerte auch `today+30`): siehe
[Gruppen](groups.md#regeln-auf-stammdatenfelder).

### 12. Im Import

Spalten `field:<Feld>`, im Assistenten ein Abschnitt *Stammdatenfelder*: siehe [Import](import.md#stammdatenfelder).

### 13. Als Fragen von Formularen

Eine Frage der Art *Stammdatenfeld* in den Fragen einer Veranstaltung oder eines öffentlichen Formulars schreibt die
Antwort in das Feld – in ein leeres Feld immer, über einen Wert nur im Portal und nur, wenn die Person das Feld dort ändern
darf: siehe [Formulare](../events/forms.md#fragen-die-in-stammdatenfelder-schreiben). **Beispiel:** Der Mitgliedsantrag (öffentliches
Formular, Art *Bewerbung*) fragt *Kraftname* und *Erste Hilfe bis*; nach der Bestätigung hat das neue Mitglied beide Felder
ausgefüllt und, bei *Nummer vergeben bei: erster Mitgliedschaft*, mit seiner Mitgliedschaft seine Mitgliedsnummer.

## 14. REST-API und MCP

Alles geht auch über die REST-API und MCP – siehe [API](../api/rest.md#personen): `GET /person-fields` (mit den Scopes, die die
Werte brauchen, und dem Platzhalter), Felder ändern mit `settings:write`, die Werte einer Person mit
`GET|PATCH /people/{id}/fields`, der Filter `GET /people?field=…&field_value=…` (oder `field_from`, `field_to`) und
`POST /person-fields/{field}/numbers`. MCP: `list_person_fields`, `get_person_field_values`, `set_person_field_values`,
`assign_person_numbers`, `create_person_field`, `update_person_field`, `delete_person_field` (mit `portal`). Auch die
anderen Stellen nehmen Felder: `get_event_list` (`fields`), `create_group` / `update_group` (Regeln), `import_preview` /
`import_people` (Spalten `field:…`), `save_form_definition` (Fragen der Art `person_field`). Ein Feld des Bereichs
*Gesundheitsdaten* braucht `health:read` / `health:write` mit dem Schalter *Gesundheitsdaten* des Tokens, bei einem
Token für KI-Assistenten außerdem die KI-Einstellung „Alle Daten“ (in REST und über MCP gleich).

## 15. Nur für manche Personen: ein Formular für eine Gruppe

Ein Stammdatenfeld gilt **für alle**: Wo es jemanden nicht betrifft, bleibt es einfach leer (*Führerschein* bei einem
Kind). *Wer sieht und bearbeitet es* regelt, wer mit dem Feld arbeitet, nicht, wen es betrifft.

Für eine Frage, die nur manche **beantworten müssen**, legen Sie stattdessen ein
[Formular für ihre Gruppe](../events/forms.md#nur-für-mitglieder-bestimmter-gruppen) an – gefragt werden nur die Mitglieder, mit Status,
Erinnerungen und einer Aufgabe im Portal. Beispiel: das Formular *Team-Blatt* (*Für: Nur Mitglieder ausgewählter Gruppen* →
*Team*) mit den Fragen *Auto* und *Erste-Hilfe-Kurs bis*.

## 16. Feldgruppen (Überschriften)

*Personen → Stammdatenfelder → Feldgruppen* führt Überschriften in einer Reihenfolge, z. B. *Für das Ferienlager* oder *Vorstand*.
Jedes Feld bekommt eine **Feldgruppe** (oder keine: dann steht es unter *Weitere Angaben*). Die Personenseite zeigt zuerst
*Weitere Angaben*, dann jede Feldgruppe in ihrer Reihenfolge, jeweils mit ihren Feldern in deren Reihenfolge; das Portal
ebenso. Eine Feldgruppe ohne ein Feld, das die Person sieht, wird nicht gezeigt.

```
  Feldgruppen:  1. Für das Ferienlager   2. Vorstand

  Weitere Angaben     Mitgliedsnummer, Führerschein           (Felder ohne Feldgruppe)
  Für das Ferienlager       Schlafplatz, Auto, Erste Hilfe bis
  Vorstand            Funktion im Vorstand                    (Bereich Einstellungen: nur wer ihn sehen darf)
```

Eine entfernte Feldgruppe behält ihre Felder; sie stehen danach unter *Weitere Angaben*. REST: `GET /person-field-sections`
(`people:read`), `POST`, `PATCH`, `DELETE /person-field-sections/{section}` (`settings:write`), das Feld mit
`"section": "Für das Ferienlager"`; MCP: `list_person_field_sections`, `create_person_field_section`,
`update_person_field_section`, `delete_person_field_section`.

## Grenzen

- In der Statistik gibt es Stammdatenfelder noch nicht.
- Ein öffentliches Formular überschreibt nie einen bekannten Wert, und ein Import leert nie einen.
- Ein Wert je Feld und Person (mehrere nur bei *Auswahl (mehrere)*); kein Verlauf früherer Werte.
- Text bis 255 Zeichen, Zahlen bis 14 Stellen mit 4 Nachkommastellen.

## Feste Felder einer Person

> English version: [docs/people/person-fields.md](../../people/person-fields.md).

Die festen Felder einer Person – Vorname, Nachname, Geburtsdatum, Geschlecht, E-Mail-Adresse, Mobilnummer, Adresse und Land –
stehen auf der Seite der Stammdatenfelder, in einer Reihenfolge mit ihnen. Diese Seite erklärt, wie das
funktioniert, welche Regeln sichern, was Kasmin braucht, und die Grenzen. Die Kurzfassung steht unter
[Stammdatenfelder](#feste-felder-von-kasmin).

### Wie es gespeichert ist

Jedes feste Feld ist eine Zeile der Tabelle `person_fields` mit dem Typ `core` und dem Schlüssel `core:<feld>`
(`core:birth_date`). Seine Werte bleiben, wo sie immer waren (Spalten von `people` und die Kontaktdaten). Das Modell der
Stammdatenfelder lässt diese Zeilen mit einem globalen Scope weg; nichts, was mit Stammdatenfeldern arbeitet, sieht sie: Werte,
Personenliste, Exporte, Platzhalter in Mails, Filter, Formulare, Gruppen mit Regeln und die REST-Endpunkte `/person-fields`.
Nur die Seite der Felder (`PersonFieldResource`) und `App\Support\People\CoreFields` lesen sie.

| Spalte | Bedeutung für ein festes Feld |
|---|---|
| `name` | eigener Name; leer = Standardname in der Sprache der Installation |
| `sort`, `section_id` | Platz in der gemeinsamen Reihenfolge und Feldgruppe (Überschrift) |
| `active` | in der Verwaltung angezeigt (Personenformular und Ansicht) |
| `portal` | `visible` oder `hidden`: ob das Portal danach fragt |
| `required` | Pflicht, wo es angezeigt wird |

Jede Installation beginnt mit den acht Zeilen in der üblichen Reihenfolge eines Formulars (überall
angezeigt, nur die Namen Pflicht); eigene Felder stehen dahinter. Ein neues eigenes Feld
kommt ans Ende.

### Die Regeln

`CoreFields::guard()` läuft bei jedem Speichern eines festen Felds – Dialog, Schalter der Liste, REST und MCP gleich:

```text
  first_name, last_name   immer angezeigt (Verwaltung und Portal), immer Pflicht
  email                   immer angezeigt (die Anmeldung); keine Pflicht, solange Kinder verwendet werden (sie haben oft keine)
  required                verlangt, dass das Feld irgendwo angezeigt wird (Verwaltung oder Portal)
  type                    bleibt "core"; ein festes Feld wird nie gelöscht
```

Wo eine Einstellung gesperrt ist, nennen der Dialog und der Schalter der Liste den Grund. Ohne Kinder (*Kinder und Erziehungsberechtigte
verwenden* aus) lässt sich die E-Mail-Adresse zur Pflicht machen. Werden Kinder eingeschaltet, endet das; die Einstellung bleibt
gespeichert und gilt ohne Kinder wieder.

Pflicht gilt nur, wo das Feld angezeigt wird: Ein Geburtsdatum, das Pflicht, aber im Portal ausgeblendet ist, ist im
Personenformular Pflicht und wird im Portal nicht gefragt. So hinterlässt Ausblenden nie ein Formular, das sich nicht absenden
lässt.

Ein Feld auszublenden, das Kasmin verwendet, geht – nach einer Frage, die nennt, was dann nicht mehr geht:

| Feld | Wofür | Ausgeblendet |
|---|---|---|
| Geburtsdatum | Altersgrenzen, Altersgruppen, Kinder und Erwachsene | eine Person ohne Geburtsdatum kann sich nicht für eine Rolle mit Altersgrenze anmelden |
| Geschlecht | Zimmer, Gruppen, Statistik; Pflicht beim Anlegen eines Kindes im Portal | fehlt für Zimmer und Statistik |
| Mobilnummer | Notfall- und Teilnehmendenlisten | fehlt in diesen Listen |
| Adresse | Briefe statt Mails, Rechnungen, Etiketten | keine Briefe, Rechnungen ohne Anschrift |
| Land | Adressen im Ausland | jede Adresse gilt als Inland |

### Wo es gilt

- **Personenformular:** feste und eigene Felder in der einen Reihenfolge – zuerst die ohne Feldgruppe unter *Person*, dann
  jede Feldgruppe. Ein für die Verwaltung ausgeblendetes Feld fehlt im Formular; sein Wert bleibt beim Speichern, wie er ist.
- **Ansicht einer Person:** die Namen; ausgeblendete Felder fehlen.
- **Portal:** eigene Daten (E-Mail, Mobilnummer, Adresse in ihrer Reihenfolge), Kind anlegen (Vor- und Nachname,
  Geburtsdatum, Geschlecht) und die Seite eines Kindes. Was das Portal nicht zeigt, fragt es nicht und übernimmt es nicht aus
  einer Anfrage (der Server antwortet bei ausgeblendeter Mobilnummer oder Adresse mit 404 und ignoriert Geburtsdatum und
  Geschlecht eines neuen Kindes). Ein dort angezeigtes Geburtsdatum oder Geschlecht bleibt beim neuen Kind Pflicht, wie bisher.
  Die Stammdatenfelder des Portals folgen nach den festen, in ihrer eigenen Reihenfolge.
- **REST und MCP:** `GET /person-core-fields` (`people:read`) und `PATCH /person-core-fields/{key}` (`settings:write`) mit
  `name`, `sort`, `section`, `shown_in_admin`, `portal`, `required`; MCP `list_person_core_fields` und
  `update_person_core_field` reichen sie durch; `locked_because` nennt, warum `hide` oder `required` gesperrt ist. `PATCH /people/{id}` lehnt ab, ein Pflichtfeld zu leeren (422). Werte bleiben
  über REST lesbar und schreibbar, egal was ausgeblendet ist: Eine Anbindung verliert keine Daten, weil ein Feld auf einer
  Seite fehlt.

### Listen, Export, Import und öffentliche Formulare

Auch diese folgen den Namen und dem Ausblenden. Technische Namen (REST, MCP, die Spalten einer Importdatei) bleiben
gleich – eine Anbindung hängt nie an einem Namen, der in der Oberfläche gewählt wurde.

| Wo | Namen | Ausgeblendetes Feld |
|---|---|---|
| Personenliste (*Personen*) | Spaltenüberschriften und Filter (Abfrage-Baukasten) mit den eigenen Namen; der Ort mit seinem Teil, hinter dem eigenen Namen der Adresse, wenn sie einen hat (*Wohnadresse – Ort*) | in der Verwaltung ausgeblendet: keine Spalte, kein Filter (Geburtsdatum: auch *Alter* und der Altersfilter; Adresse: *Ort*) |
| Export der Liste (CSV, XLSX, PDF) | die Überschriften der Liste | nicht exportiert – der Export nimmt die Spalten der Liste |
| Veranstaltungslisten (Teilnehmende, Kennzahlen, Kontakte, Bus, Autos, Gruppen, Fehlt noch, Notfall) und die Anwesenheitsliste | Überschriften mit den eigenen Namen | in der Verwaltung ausgeblendet: **keine Spalte** – Geschlecht (auch die vier Spalten der Kennzahlen), Geburtsdatum (auch *Alter*), Mobilnummer (*Telefon*); die Anwesenheitsliste bietet sie nicht als Spalten an. Die Geburtstagsliste bleibt |
| Import-Assistent | *Eigener Name (technischer Name)*, z. B. *Rufname (first_name)*; eine Spalte der Datei wird auch am eigenen Namen erkannt | in der Verwaltung ausgeblendet: für die Zuordnung **nicht angeboten**; eine gleichnamige Spalte der Datei (`birth_date`) wird **weiter zugeordnet und importiert** |
| Öffentliche Formulare (Seite und REST `GET /public/forms/{slug}`) | Beschriftungen mit den eigenen Namen (Adresse: ihr Name über Straße, PLZ, Ort) | im Portal ausgeblendet: nicht gefragt und aus einer Anfrage nicht übernommen – Geburtsdatum (ein Mindestalter wird dann mit dem Häkchen bestätigt), Mobilnummer (`asks_phone`), Adresse (`ask_address` = `no`), Land (`asks_country`) |
| Registrierung im Portal | Vor- und Nachname mit den eigenen Namen | – (immer angezeigt) |

Warum der Import ein ausgeblendetes Feld weiter liest: Ausblenden betrifft Seiten, nicht Daten. Eine Datei mit Geburtsdatum
behält es, wie bei REST, und nichts geht verloren, wenn das Feld wieder eingeblendet wird. Wer es nicht will, lässt die Spalte
in der Datei weg.

Warum öffentliche Formulare dem Portal folgen und nicht der Verwaltung: Sie fragen die Person selbst, wie das Portal.

### Rechte

Die Seite ist für Rollen mit dem Recht, Einstellungen zu ändern, wie bei den Stammdatenfeldern. Änderungen an einem festen
Feld stehen im Audit-Log (Modell der Felder). Das Portal zeigt einer Person nur die eigenen Daten und die ihrer Kinder, wie
bisher.

### Grenzen

- Statistik und die Geburtstagsliste einer Veranstaltung folgen dem Ausblenden nicht; siehe
  [Listen, Export, Import und öffentliche Formulare](#listen-export-import-und-öffentliche-formulare).
- Die Adresse ist ein Feld (Straße, PLZ und Ort zusammen); das Land ist ein eigenes Feld und wird im Portal nur zusammen mit
  der Adresse gefragt.
- Im Portal folgen die Stammdatenfelder nach den festen; die Reihenfolge gilt jeweils innerhalb.
