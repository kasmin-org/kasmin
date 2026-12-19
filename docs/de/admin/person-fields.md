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
| Für | einfache Angaben, die oft gebraucht werden: Mitgliedsnummer, Eintrittsdatum, Führerschein, Auto, „gültig bis“ | vertrauliche Angaben: Gesundheit, Medikamente, Allergien, Notfallkontakte, Zustimmungen für den Notfall |
| Gespeichert | **unverschlüsselt** | verschlüsselt mit dem Schlüssel der Installation |
| Versionen | ein Wert; das Protokoll nennt nur das geänderte Feld | **jede gespeicherte Version bleibt**: wer wann was geändert hat |
| Bestätigung und Status | keine – ein Wert ist einfach da oder nicht | einmal im Jahr oder vor einer Veranstaltung **bestätigt**; Status *fehlt*, *abgelaufen*, *bestätigt*, Erinnerungen und Aufgaben im Portal |
| Filter, Spalte, Export, Mail | ja | nein (nur eigene Listen einer Veranstaltung; nie in Mails) |
| Für wen | alle oder Mitglieder bestimmter Gruppen (Abschnitt 15) | Kinder, Erwachsene, alle oder Mitglieder bestimmter Gruppen ([Formulare](forms.md#nur-für-mitglieder-bestimmter-gruppen)) |
| Wer füllt es aus | die Verwaltung (Personenseite, Import, API); die Person im Portal oder in einem Formular, wo das Feld es erlaubt | die Person (Erwachsene) oder die Erziehungsberechtigten (Kinder) im Portal |

**Faustregel:** Was Sie nicht auf eine Liste schreiben würden, die an der Wand der Küche hängt, gehört in ein
Formular, nicht in ein Stammdatenfeld. Gesundheitsdaten kommen nie in ein Stammdatenfeld.

| Angabe | Wohin | Warum |
|---|---|---|
| Mitgliedsnummer | **Stammdatenfeld** (automatische Nummer) | von Kasmin vergeben, eindeutig, gebraucht in Listen, Mails, Rechnungen und im Export |
| Eintrittsdatum | **Stammdatenfeld** (Datum) | ein einfaches Datum, das sich mit der ersten Mitgliedschaft [selbst einträgt](#ein-datum-aus-der-ersten-mitgliedschaft-eintrittsdatum); Filter „seit 25 Jahren Mitglied“, Regeln von Gruppen |
| Führerschein | **Stammdatenfeld** (Auswahl) | ein Wert, gebraucht als Spalte der Teamliste und für den Fahrtenplan |
| Auto (Kennzeichen, Sitzplätze) | **Stammdatenfeld** (Text), nur für das Team | gebraucht für den Fahrtenplan; nicht vertraulich |
| Erste-Hilfe-Kurs gültig bis | **Stammdatenfeld** (Datum mit Erinnerung) | Kasmin erinnert vor Ablauf; Filter und Gruppe „Kurs läuft ab“ |
| Allergien | **Formular** (Sicherheitsblatt) | Gesundheitsdaten: verschlüsselt, vor jedem Ferienlager bestätigt, jede Version bleibt – wer hat wann was angegeben |
| Medikamente | **Formular** (Sicherheitsblatt) | Gesundheitsdaten, die sich ändern; das Ferienlager braucht die bestätigte, aktuelle Version |
| Zustimmungen für den Notfall (Behandlung, Transport) | **Formular** (Sicherheitsblatt) | eine Zustimmung braucht den Text, dem zugestimmt wurde, die Version, das Datum und die Bestätigung der Erziehungsberechtigten |

### Beispiel: Kinder und Betreuer:innen mit Regelgruppen

Ein Ferienlager hat Kinder und ein Team. Mit zwei **Regelgruppen** bekommen beide genau, was sie brauchen – auf der Personenseite,
im Portal und in den Listen:

- Gruppe *Kinder*: Regel *Alter* bis 17;
- Gruppe *Betreuer:innen*: Regel *Rolle* ist *Team* (auch über eine Gruppe).

| Feld / Formular | Gilt für | Feldgruppe |
|---|---|---|
| Mitgliedsnummer (automatisch, bei erster unbefristeter Mitgliedschaft) | alle Personen | – (*Weitere Angaben*) |
| Schlafplatz | alle Personen | *Für das Ferienlager* |
| Schulklasse | Gruppe *Kinder* | *Für das Ferienlager* |
| Auto, Erste-Hilfe-Kurs bis (Erinnerung 60 Tage) | Gruppe *Betreuer:innen* | *Für das Ferienlager* |
| Sicherheitsblatt (Allergien, Medikamente, Zustimmungen) | Formular *Für: Kinder*, ausgefüllt von den Erziehungsberechtigten | – |
| Team-Blatt (Gesundheit, Notfallkontakt, Zustimmungen) | Formular *Für: Nur Mitglieder ausgewählter Gruppen* → *Betreuer:innen* | – |

```
  Personenseite von Kim (10, Gruppe Kinder)      Personenseite von Alex (31, Gruppe Betreuer:innen)
  ┌ Weitere Angaben ────────────────────┐        ┌ Weitere Angaben ────────────────────┐
  │ Mitgliedsnummer  M-0107             │        │ Mitgliedsnummer  M-0012             │
  └─────────────────────────────────────┘        └─────────────────────────────────────┘
  ┌ Für das Ferienlager ──────────────────────┐        ┌ Für das Ferienlager ──────────────────────┐
  │ Schlafplatz      Zelt               │        │ Schlafplatz      Zimmer             │
  │ Schulklasse      4b                 │        │ Auto             VW Touran, 7 Plätze│
  └─────────────────────────────────────┘        │ Erste Hilfe bis  31.05.2028         │
  Sicherheitsblatt: bestätigt                    └─────────────────────────────────────┘
                                                 Team-Blatt: fehlt
```

Kim sieht *Auto* nie, Alex nie *Schulklasse* – nicht auf der Personenseite, nicht im Portal, und ihre Spalten bleiben für sie
in den Listen leer. Kommt Kim ins Team (und ist 18), schieben die Gruppen Kim von *Kinder* zu *Betreuer:innen*: *Schulklasse*
wird verborgen (der Wert bleibt gespeichert), *Auto* erscheint – sofort, wenn das Team geändert wird, mit dem
stündlichen Lauf am Geburtstag selbst.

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

[Technische Details →](../operations/fixed-person-fields.md)

## 1. Ein Feld anlegen

*Personen → Stammdatenfelder → Neu* (Rollen mit dem Recht, *Einstellungen* zu bearbeiten: Administrator:innen und
Vorstand; die anderen sehen die Seite nicht). Ein Feld eines anderen Bereichs als *Personen* (z. B. *Gesundheitsdaten*) verschiebt in
einen anderen Bereich, zeigt im Portal oder löscht nur, wer das Feld selbst ändern darf – sonst könnte sich der Vorstand ein Feld
des Bereichs *Gesundheitsdaten* selbst öffnen (in der API braucht das Token die Scopes des Bereichs, z. B. `health:read` und
`health:write`):

| Einstellung | Bedeutung |
|---|---|
| Name | eindeutig, so steht es überall, z. B. *Mitgliedsnummer*. Lässt sich später umbenennen; der Platzhalter in Mails behält die interne Kennung, die aus dem ersten Namen entstanden ist |
| Art | siehe unten; lässt sich nicht ändern, solange Personen einen Wert haben (legen Sie stattdessen ein neues Feld an) |
| Möglichkeiten | bei *Auswahl*: was zur Auswahl steht, in der angebotenen Reihenfolge – mit denselben Einstellungen und Knöpfen wie in Formularen, siehe [unten](#möglichkeiten-einer-auswahl) |
| Mehrere möglich | bei *Auswahl*: zum Ankreuzen statt nur eine. Zurück auf eine geht nur, solange niemand mehrere gewählt hat |
| Hilfetext | steht beim Bearbeiten unter dem Feld |
| Pflichtfeld | das Feld kann auf der Personenseite und in der API nicht leer bleiben. Importe und das Portal verlangen es nicht |
| Eindeutig | Text und Zahl: keine zwei Personen haben denselben Wert (Groß- und Kleinschreibung zählen nicht) |
| Wer sieht es / Wer bearbeitet es | ein Bereich der Rechte der Rollen (siehe unten) |
| Erinnerung vor Ablauf | Datumsfelder: eine Benachrichtigung so viele Tage vor dem Datum |
| Automatisch eintragen | Datumsfelder: der erste Tag der ersten Mitgliedschaft, siehe [Abschnitt 4](#ein-datum-aus-der-ersten-mitgliedschaft-eintrittsdatum) |
| Format, nächste Nummer, Nummer vergeben bei | automatische Nummern, siehe Abschnitt 4 |
| Gilt für, Gruppen | *alle Personen* (Voreinstellung) oder *nur Mitglieder ausgewählter Gruppen*, siehe Abschnitt 15 |
| Feldgruppe | die Überschrift, unter der das Feld auf der Personenseite und im Portal steht, siehe Abschnitt 16; leer: *Weitere Angaben* |
| Aktiv | ausgeschaltet verschwindet das Feld überall; seine Werte bleiben (auch in der Datenauskunft) |

Die Reihenfolge der Felder stellen Sie ein, indem Sie die Zeilen der Liste ziehen; Personenseite, Spalten und Export
folgen ihr.

| Art | Beispiel | Gespeichert als |
|---|---|---|
| Text | *Kraftname*: Flinker Otter | bis 255 Zeichen |
| Zahl | *Schuhgröße*: 42,5, *Parzelle*: 17 | bis 14 Stellen und 4 Nachkommastellen; `41,5` und `41.5` werden beide verstanden |
| Datum | *Erste-Hilfe-Kurs bis*: 31.05.2029 | ein Tag; auf Wunsch mit Erinnerung oder aus der ersten Mitgliedschaft |
| Auswahl | *Dienstgrad*: Gefreite:r / Korporal / Wachtmeister:in; mit *Mehrere möglich* z. B. *Dienste*: Küche, Zelte | welche Möglichkeit gewählt wurde, mit ihrem Text – nicht die Bezeichnung |
| Automatische Nummer | *Mitgliedsnummer*: M-0042 | von Kasmin vergeben, eindeutig |

**Löschen** eines Feldes löscht seine Werte bei allen Personen; der Dialog sagt, wie viele Personen einen haben. Um
die Werte zu behalten, schalten Sie das Feld stattdessen aus.

### Möglichkeiten einer Auswahl

Die Möglichkeiten funktionieren genau wie in Formularen: [Möglichkeiten einer Auswahl](forms.md#möglichkeiten-einer-auswahl) beschreibt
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

### Wer ein Feld sieht und wer es bearbeitet

Beides ist ein **Bereich der Rechte** der Rollen, dieselben wie unter *Administration → Rollen*:

| Bereich | Typische Verwendung |
|---|---|
| Personen | alle, die Personen sehen, sehen das Feld (Standard) |
| Gesundheitsdaten | nur die Rolle Gesundheitsdaten und Administrator:innen, z. B. *Rettungsschwimmabzeichen bis* |
| Finanzen | nur die Finanzrollen, z. B. *Lastschriftmandat seit* |
| Einstellungen | nur die Verwaltung, z. B. eine Mitgliedsnummer, die sonst niemand ändern darf |

Administrator:innen sehen und bearbeiten immer jedes Feld. Beispiel mit drei Feldern und vier Rollen:

```
                         Kraftname          Mitgliedsnummer      Rettungsschwimmabzeichen bis
                         sieht: Personen    sieht: Personen      sieht: Gesundheitsdaten
                         bearb.: Personen   bearb.: Einstellungen bearb.: Gesundheitsdaten
  ─────────────────────  ─────────────────  ───────────────────  ────────────────────────────
  Administrator:in       sieht, bearbeitet  sieht, bearbeitet    sieht, bearbeitet
  Vorstand               sieht, bearbeitet  sieht, bearbeitet    –
  Gesundheitsdaten       sieht              sieht                sieht, bearbeitet
  Kassier:in             sieht              sieht                –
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
zum Ausfüllen. Ein Feld nur für bestimmte Gruppen fehlt für alle anderen (Abschnitt 15) – auch bei einer neuen Person, die
noch in keiner Gruppe ist. Eine neue Person bekommt ihre automatischen Nummern beim Speichern
(bei *Nummer vergeben bei: jeder neuen Person*).

Datumswerte mit Erinnerung sind eingefärbt: **orange** mit *läuft in 12 Tagen ab* innerhalb der Tage der Erinnerung,
**rot** mit *abgelaufen*, wenn das Datum vorbei ist, sonst grün. Eine automatische Nummer, die noch leer ist, hat einen
Knopf *Nächste Nummer vergeben*.

## 3. In der Personenliste: Spalten, Filter, Export

*Personen* hat eine Spalte je Feld; sie sind ausgeblendet, bis sie über den Spalten-Knopf (rechts oben an der Tabelle)
gewählt werden, und lassen sich sortieren – eine Auswahl in der Reihenfolge ihrer Möglichkeiten. Der **Export** (Excel, CSV, PDF) nimmt, was die Tabelle zeigt – mit den
gewählten Spalten sind die Stammdatenfelder in der Datei. Gespeicherte Ansichten behalten die gewählten Spalten und
Filter.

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
| *erster unbefristeter Mitgliedschaft* (Voreinstellung) | eine Person bekommt eine Nummer mit ihrer ersten Mitgliedschaft einer Art mit der Dauer **unbefristet** | die Mitgliedsnummer eines Vereins |
| *erster Mitgliedschaft, auch für die Dauer einer Veranstaltung* | wie oben, aber auch eine Mitgliedschaft, die nur für die Dauer einer Veranstaltung gilt (siehe [Mitgliedschaften für eine Veranstaltung](event-memberships.md)), zählt | ein Verein, dessen Gäste für das Ferienlager Mitglied werden und dann schon ihre Nummer bekommen sollen |
| *nur von Hand* | mit dem Knopf auf der Personenseite, der Sammelaktion der Liste, *Allen ohne Nummer eine vergeben* in der Liste der Felder oder `POST /person-fields/{field}/numbers` | Nummern aus einem früheren System, Spinde |

```
  Ann: 01.03. Gastmitgliedschaft „Ferienlager“ (für die Veranstaltung)   → 15.04. unbefristete Mitgliedschaft „Mitglied“

  erster unbefristeter Mitgliedschaft   –                                   M-0042 am 15.04.
  erster Mitgliedschaft, auch Veranst.  M-0042 am 01.03.                    (behält M-0042, keine zweite Nummer)
  jeder neuen Person                    M-0042, als Ann angelegt wurde
  nur von Hand                          –                                   –   (Knopf, Sammelaktion)
```

Eine Person bekommt je Feld nur einmal eine Nummer: Eine spätere Mitgliedschaft gibt keine zweite. *Allen ohne Nummer eine
vergeben* folgt der Einstellung ebenfalls: bei *erster unbefristeter Mitgliedschaft* alle Personen mit einer unbefristeten
Mitgliedschaft, bei *erster Mitgliedschaft, auch für die Dauer einer Veranstaltung* alle Personen mit irgendeiner
Mitgliedschaft (API: `year_membership` und `any_membership`). Die
Nummer wird allein nach dieser Einstellung vergeben, auch bei einem Feld nur für bestimmte Gruppen (Abschnitt 15): *Gilt für*
entscheidet, wer die Nummer sieht, nicht, wer eine bekommt – eine Mitgliedsnummer soll nicht davon abhängen, wie
Regelgruppen berechnet werden.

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
der Reihenfolge, in der sie in Kasmin angelegt wurden (bei *erster unbefristeter Mitgliedschaft*: alle Personen mit
einer unbefristeten Mitgliedschaft).

**Viele Personen auf einmal:** Nummern werden in **Blöcken zu 100 Personen** vergeben, jeder in einer Transaktion
(zuerst werden die Personen des Blocks gesperrt, dann das Feld – dieselbe Reihenfolge wie bei einer einzelnen Nummer, sodass sich
beide nie gegenseitig blockieren), höchstens etwa 20 Sekunden je Klick oder API-Aufruf. 4.000 Personen dauern etwa 9 Sekunden
und sind sofort fertig. Warten mehr Personen, als in die Zeit
einer Anfrage passen, sagt die Meldung „… Personen warten noch auf ihre Nummer“, die Liste der Felder zeigt *noch … offen*
unter der Anzahl, und der **Cronjob** vergibt den Rest in den nächsten Minuten (ein Block von 20 Sekunden je Lauf) – oder Sie
klicken noch einmal, um gleich weiterzumachen. Eine Auswahl der Sammelaktion wartet als diese Auswahl; *Allen ohne Nummer eine
vergeben* geht einer Auswahl vor. Die API antwortet mit `remaining`.

### Ein Datum aus der ersten Mitgliedschaft (Eintrittsdatum)

Auch ein **Datumsfeld** kann sich selbst füllen. Dafür gibt es *Automatisch eintragen*:

| Einstellung | Was Kasmin einträgt |
|---|---|
| *nicht automatisch* (Voreinstellung) | nichts |
| *erster Tag der ersten unbefristeten Mitgliedschaft* | den ersten Tag der frühesten Mitgliedschaft einer Art mit der Dauer **unbefristet**. So ist das *Eintrittsdatum* der Grundausstattung eingestellt |
| *erster Tag der ersten Mitgliedschaft, auch für die Dauer einer Veranstaltung* | wie oben, aber auch eine Mitgliedschaft nur für eine Veranstaltung zählt |

Kasmin trägt das Datum ein, sobald eine Mitgliedschaft dazukommt und das Feld **leer** ist – auf der Personenseite, mit einem
Mitgliedsantrag, einem Import oder über die API gleichermaßen. Ein Datum, das schon da ist, ändert Kasmin **nie**: nicht, wenn die
Art der Mitgliedschaft wechselt oder sie endet, und auch nicht, wenn Sie ihren ersten Tag später berichtigen. Dann ändern Sie das
Datum von Hand.

```
  Ann   Mitglied ab 01.03.2027                              → Eintrittsdatum 01.03.2027
        ab 01.01.2031 Ehrenmitglied                         → bleibt 01.03.2027
  Ben   Import: field:Eintrittsdatum 12.05.2001,
        membership_start 01.01.2027                         → 12.05.2001 (was in der Datei steht, zählt)
```

*Bei allen ohne Datum eintragen* in der Liste der Felder füllt das Feld bei allen, die schon Mitglied sind – z. B. wenn Sie es erst
später anlegen (API: `POST /person-fields/{field}/numbers`). Wer Kasmin installiert, hat noch keine Mitgliedschaft und bekommt den Tag
der Installation; er lässt sich auf der Personenseite ändern.

## 5. Erinnerung vor Ablauf

Ein Datumsfeld mit *Erinnerung vor Ablauf: 30* schickt je Person und Datum **eine Benachrichtigung** 30 Tage vor dem
Datum, im Thema *Ablaufende Daten (Stammdatenfelder)* (*Meine Benachrichtigungen*: sofort, tägliche oder wöchentliche
Zusammenfassung). Sie erreicht nur, wer Personen **und** das Feld sehen darf – ein Rettungsschwimmabzeichen des
Bereichs *Gesundheitsdaten* wird dem Vorstand nicht gemeldet. Die Prüfung läuft jeden Morgen (06:45, braucht den Cronjob).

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

**Felder anderer Bereiche stehen nie in Mails** (z. B. *Gesundheitsdaten*, *Finanzen*), ebenso wenig Antworten auf Fragen, die ein
solches Feld sind. Eine Mail sehen mehr Personen als ihre Empfänger:in – die Vorschau im Editor, die Durchsicht einer vorbereiteten
Aussendung, das Mail-Protokoll und REST/MCP –, und der Bereich begrenzt überall, wer ein Feld sieht. Ein Abzeichen des Bereichs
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

Der Bereich eines Felds (*Wer sieht es*, *Wer bearbeitet es*) gilt überall: Ein Feld des Bereichs *Gesundheitsdaten* fehlt für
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

Im Reiter *Listen* einer Veranstaltung, Liste *Teilnehmende*, *Stammdatenfelder als Spalten*: siehe [Listen](lists.md#stammdatenfelder-in-der-liste-der-teilnehmenden).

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
ausgefüllt und, bei *Nummer vergeben bei: erster unbefristeter Mitgliedschaft*, mit seiner Mitgliedschaft seine Mitgliedsnummer.

## 14. REST-API und MCP

Alles geht auch über die REST-API und MCP – siehe [API](api.md#personen): `GET /person-fields` (mit den Scopes, die die
Werte brauchen, und dem Platzhalter), Felder ändern mit `settings:write`, die Werte einer Person mit
`GET|PATCH /people/{id}/fields`, der Filter `GET /people?field=…&field_value=…` (oder `field_from`, `field_to`) und
`POST /person-fields/{field}/numbers`. MCP: `list_person_fields`, `get_person_field_values`, `set_person_field_values`,
`assign_person_numbers`, `create_person_field`, `update_person_field`, `delete_person_field` (mit `portal`). Auch die
anderen Stellen nehmen Felder: `get_event_list` (`fields`), `create_group` / `update_group` (Regeln), `import_preview` /
`import_people` (Spalten `field:…`), `save_form_definition` (Fragen der Art `person_field`). Ein Feld des Bereichs
*Gesundheitsdaten* braucht `health:read` / `health:write` mit dem Schalter *Gesundheitsdaten* des Tokens, bei einem
Token für KI-Assistenten außerdem die KI-Einstellung „Alle Daten“ (in REST und über MCP gleich).

## 15. Nur für manche Personen: Felder für Gruppen

*Gilt für: nur Mitglieder ausgewählter Gruppen* mit einer oder mehreren **Gruppen** macht ein Feld zu einem Feld nur für diese
Personen – von Hand gepflegte Gruppen und Regelgruppen gleichermaßen (Regelgruppen: z. B. *Kinder* nach Alter,
*Betreuer:innen* nach Rolle, eine Mitgliedsart). Eine Person ist Mitglied, wenn sie **heute** in **mindestens einer** der
Gruppen ist; wer nur in einer **Untergruppe** ist, ist es nicht (dann die Untergruppe mit auswählen, siehe
[Gruppen](groups.md#mehrere-gruppen-untergruppen-und-was-gruppen-entscheiden)).

Für eine Person, für die das Feld **nicht** gilt, gibt es das Feld nicht – überall gleich:

| Wo | Für eine Person, für die das Feld nicht gilt |
|---|---|
| Personenseite (Ansicht und Bearbeiten) | das Feld fehlt, auch seine Feldgruppe, wenn sie kein anderes Feld hat; **keine Pflicht** |
| Portal | fehlt; ein Wert, den der Browser trotzdem schickt, wird ignoriert |
| Personenliste, Export, Listen von Veranstaltungen | die Spalte bleibt, ihre Zelle ist leer |
| Filter der Liste, `GET /people?field=…`, Regeln von Gruppen und Bedingungen von Automationen | der Wert wird nicht gefunden (wie leer) |
| Mails | der Platzhalter ist leer |
| Erinnerung vor Ablauf | keine |
| `GET /people/{id}/fields`, MCP `get_person_field_values` | das Feld mit `"applies": false` und `value: null` |
| `PATCH /people/{id}/fields`, MCP `set_person_field_values` | ein Wert wird **abgelehnt** (422, *nur für Mitglieder von …*); `null` leert einen gespeicherten Wert |
| Import | der Wert wird **ausgelassen** und für die Zeile gemeldet; die anderen Werte der Zeile werden importiert |
| Fragen von Formularen, die in das Feld schreiben | die Antwort wird gespeichert (das Formular entscheidet, wer gefragt wird) – verborgen, bis die Person in einer der Gruppen ist |
| Datenauskunft (Art. 15 DSGVO), Anonymisieren | jeder gespeicherte Wert, auch ein verborgener |

**Werte bleiben gespeichert.** Verlässt eine Person die Gruppe (oder passt sie nicht mehr zu ihren Regeln), wird ihr Wert nur
verborgen; kommt sie wieder dazu, ist der Wert wieder da. Beispiel: Alex war 2026 Betreuer mit *Auto: VW Touran*; 2027 pausiert
Alex – das Auto ist verborgen; 2028 ist Alex wieder im Team, und das Auto ist wieder da.

```
  darf die angemeldete Person den Wert von Feld F bei Person P sehen?

  darf sie den Bereich von F sehen? ── nein ──► fehlt
          │ ja
  gilt F für alle Personen? ── ja ──► wird gezeigt
          │ nein (für Gruppen)
  ist P heute Mitglied einer Gruppe von F? ── nein ──► fehlt / leer, bleibt in der Datenbank
          │ ja
     wird gezeigt
```

**Regelgruppen folgen jeder Änderung sofort** (siehe
[Gruppen](groups.md#wann-regelgruppen-neu-berechnet-werden)): Ein neues Geburtsdatum, eine Mitgliedschaft, eine Rolle, eine von
Hand gepflegte Gruppe oder der Wert eines anderen Stammdatenfelds schiebt die Person mit demselben Speichern in die Gruppen
oder aus ihnen – auf der Personenseite, im Portal, über REST/MCP und den Import; der stündliche Lauf bleibt für Geburtstage und
andere Daten. Zusätzlich berechnen `PATCH /people/{id}/fields` und MCP die Regelgruppen des Felds für diese Person **bevor** sie
die Werte prüfen: Eine Betreuerin, die vor einer Minute eingetragen wurde, kommt in die Gruppe (ihre Automationen *Person tritt
Gruppe bei* laufen) und bekommt *Auto* in derselben Anfrage. Der Import **prüft** die Regeln Zeile für Zeile (er läuft ohne
Automationen) und nimmt die Personen am Ende seines Blocks von Zeilen in die Gruppen auf; die Automationen der Gruppen laufen dann
wie für alle anderen:

```
 Importzeile „Gina, geboren 1990, Auto: VW“   (Feld Auto nur für die Regelgruppe „Erwachsene“)
   Zeile:          prüft die Regel Erwachsene → passt → der Wert VW wird gespeichert
   Ende des Blocks: Gina tritt Erwachsene bei → Automation „Willkommen“ läuft → Auto zeigt „VW“
```

Eine Person ist nie doppelt in einer Gruppe, auch wenn zwei Anfragen sie im selben Moment aufnehmen. Personenseite und Portal
zeigen die Mitgliedschaften, wie sie jetzt sind. Die Rechte je Feld bleiben, wie sie sind: *Wer sieht es* und *Wer
bearbeitet es* zählen zusätzlich – ein Feld des Bereichs *Gesundheitsdaten* für die Gruppe *Betreuer:innen* sieht nur die
Rolle Gesundheitsdaten, und dort nur bei Betreuer:innen.

Eine Gruppe, für die ein Feld gilt, **lässt sich löschen**: Sie fällt aus dem Feld weg; ein Feld, dessen letzte
Gruppe sie war, gilt dann für alle, und seine gespeicherten Werte werden für alle sichtbar. Der Lösch-Dialog nennt die Felder
vorher ([Gruppe löschen](groups.md#gruppe-löschen)). REST und MCP: `applies_to` (`all`, `groups`) und `groups` (IDs oder
Namen) beim Anlegen oder Ändern eines Felds.

## 16. Feldgruppen (Überschriften)

*Personen → Stammdatenfelder → Feldgruppen* führt Überschriften in einer Reihenfolge, z. B. *Für das Ferienlager* oder *Vorstand*.
Jedes Feld bekommt eine **Feldgruppe** (oder keine: dann steht es unter *Weitere Angaben*). Die Personenseite zeigt zuerst
*Weitere Angaben*, dann jede Feldgruppe in ihrer Reihenfolge, jeweils mit ihren Feldern in deren Reihenfolge; das Portal
ebenso. Eine Feldgruppe ohne ein Feld, das die Person sieht, wird nicht gezeigt.

```
  Feldgruppen:  1. Für das Ferienlager   2. Vorstand

  Weitere Angaben     Mitgliedsnummer, Eintrittsdatum         (Felder ohne Feldgruppe)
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
- Ein Feld für Gruppen zählt die Mitglieder der Gruppen **heute**; Regelgruppen folgen Änderungen sofort und Daten mit dem
  stündlichen Lauf. Untergruppen zählen nicht.
- Text bis 255 Zeichen, Zahlen bis 14 Stellen mit 4 Nachkommastellen.
