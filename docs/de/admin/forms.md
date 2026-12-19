# Formulare und Sicherheitsblatt

Kasmin hat frei einstellbare **Personenformulare**. Jede Bezeichnung und jeder Text wird einmal eingegeben, in der Sprache Ihrer Installation.
Mit [Kindern](../operations/installation.md#vorlagen) wird ein Formular angelegt, das **Sicherheitsblatt**:

- **Verein mit Kindern:** Notfallkontakte, Krankenversicherung, Ernährung, Unverträglichkeiten, Allergien, dauerhafte Medikation (ein
  Freitext), besondere medizinische Bedürfnisse, Einwilligungen zu Fotos (intern und Veröffentlichung getrennt) und *Sonstige wichtige
  Informationen, die Sie uns mitteilen möchten* (wird übernommen). Gilt für Kinder.
- **Ferienlager:** dazu Mitversicherung, Impfungen gegen Tetanus und FSME (ein [Jahr seit Geburt](#jahr-seit-geburt), „Nein“ oder
  „Unbekannt“) und Schwimmen. Gilt für alle **bis zum Alter von 15 Jahren** (*Höchstalter*, einstellbar).

Es muss **jedes Jahr bestätigt** werden. Weitere Formulare legen Sie selbst an, für alles, was Sie wissen möchten.

## Für Kinder, für Erwachsene oder für alle

Jedes Personenformular sagt, für wen es ist (*Für*), und das entscheidet, wer es ausfüllt:

| Für | Gilt für | Ausgefüllt und bestätigt von |
|---|---|---|
| Kinder | Personen mit einer laufenden Erziehungsberechtigung | ihren Erziehungsberechtigten; das Kind selbst liest es nur |
| Erwachsene | Personen ohne laufende Erziehungsberechtigung | der Person selbst, im Portal |
| Alle (Voreinstellung) | beide | jeweils wie oben |
| Nur Mitglieder ausgewählter Gruppen | Personen, die heute Mitglied mindestens einer der gewählten Gruppen sind | wie oben: für ein Kind die Erziehungsberechtigten, sonst die Person selbst |

*Mindestalter* und *Höchstalter* (beide einschließlich) zählen zusätzlich: Das Sicherheitsblatt der Vorlage für Ferienlager
ist für alle **bis 15** und gilt damit
für Kinder und die wenigen Personen unter 16 ohne Erziehungsberechtigte. Für ihre Formulare ist eine Person erwachsen,
sobald keine Erziehungsberechtigung mehr läuft – auch eine 17-Jährige, deren Erziehungsberechtigung mit *Erziehungsberechtigung
endet mit Alter* geendet hat. Solange *Kinder und Erziehungsberechtigte verwenden* aus ist, sind alle erwachsen.

```
                    Kim, 10                 Sam, 34                 Lou, 16
                    erziehungsberechtigt:   keine Erziehungs-       Erziehungsberechtigung
                    Alex                    berechtigten            geendet
  ────────────────  ──────────────────────  ──────────────────────  ──────────────────────
  Für: Kinder       gilt – Alex füllt aus   –                       –
  Für: Erwachsene   –                       gilt – Sam füllt aus    gilt – Lou füllt aus
  Für: alle         gilt – Alex füllt aus   gilt – Sam füllt aus    gilt – Lou füllt aus
```

**Gilt nicht – oder nicht mehr nötig**. Wo ein Formular nicht gilt, sagen Personenseite und API (`status_text`)
*Gilt nicht*, wenn es nie für die Person gedacht war, und *Nicht mehr nötig*, wenn es das einmal war:

| Formular | Die Person … | Angezeigter Status |
|---|---|---|
| Für: Kinder | eine erwachsene Person, die in Kasmin nie eine erziehungsberechtigte Person hatte (Sam) | *Gilt nicht* |
| Für: Kinder | einmal ein Kind, die Erziehungsberechtigung ist beendet (Lou), oder hat Antworten zum Formular | *Nicht mehr nötig* |
| Für: Erwachsene | ein Kind (Kim), ohne Antworten zum Formular | *Gilt nicht* |
| Für: Erwachsene | hat Antworten zum Formular (z. B. ausgefüllt, bevor eine erziehungsberechtigte Person dazukam) | *Nicht mehr nötig* |

Älter als das *Höchstalter* ist immer *Nicht mehr nötig*, jünger als das *Mindestalter* (ohne Antworten) *Gilt nicht*; Gruppen:
siehe unten. Die **Personenseite** der Verwaltung zeigt nur Formulare, die gelten; Antworten zu einem Formular, das nicht mehr
gilt, stehen unter *Frühere Formulare* (eingeklappt).

**Erwachsene füllen ihre Formulare selbst aus** – auch das Sicherheitsblatt – im Portal unter *Meine Anmeldungen*
(ihrer eigenen Seite mit ihren Formularen), sehen die Werte des Vorjahres vorausgefüllt, prüfen und bestätigen sie einmal im Jahr
unten im Formular und pflegen ihre **Notfallkontakte** im Formular selbst (ihre eigene Liste beginnt bei 1) oder unter
*Notfallkontakte*. Die Startseite des
Portals erinnert an ein fehlendes oder abgelaufenes Blatt vor einer Veranstaltung, für die die Person angemeldet ist, und
die Automation *Erinnerungen an Formulare* schreibt an die Person selbst. Versionen, Verschlüsselung, Rechte und
Protokoll sind dieselben wie bei Kindern.

**Beispiel:** Ein Ferienlager möchte, dass auch das Team (Erwachsene) ein Sicherheitsblatt ausfüllt. Stellen Sie das
Sicherheitsblatt auf *Für: alle* und leeren Sie *Höchstalter*. Ab dann sehen die 40 Betreuerinnen und Betreuer das
Blatt im Portal; Küchen- und Gesundheitsliste des Ferienlagers zeigen Kinder und Team in einer Liste. Ein Verein ohne Kinder
verwendet *Für: Erwachsene*.

### Nur für Mitglieder bestimmter Gruppen

*Für: Nur Mitglieder ausgewählter Gruppen* mit einer oder mehreren **Gruppen** – von Hand gepflegte Gruppen und Regelgruppen
gleichermaßen – macht ein Formular zu einem Formular nur für diese Personen. Alle anderen sehen nichts davon: keine Aufgabe im
Portal, keine Erinnerung, auf der Personenseite der Status *Gilt nicht* (API: `status` `not_applicable`, `status_text` „Gilt
nicht“). Wer ausfüllt, entscheidet sich wie
immer: für ein Kind die erziehungsberechtigte Person, sonst die Person selbst. *Mindest-* und *Höchstalter* zählen zusätzlich. Wer nur Mitglied
einer **Untergruppe** ist, ist kein Mitglied der Gruppe (dann die Untergruppe mit auswählen).

**Beispiel:** Der Schwimmkurs braucht ein Formular *Schwimmerlaubnis*, der Vorstand keines. Mit *Für: Nur Mitglieder
ausgewählter Gruppen* und den Gruppen *Schwimmkurs Frühling* und *Schwimmkurs Herbst* werden nur die 30 Teilnehmenden (ihre
erziehungsberechtigte Person) gefragt:

```
                         Kim, 9                Ben, 11          Sam, 34
                         Schwimmkurs Frühling  keine Gruppe     Vorstand
  ─────────────────────  ────────────────────  ───────────────  ───────────
  Schwimmerlaubnis       gilt – die erzie-     gilt nicht       gilt nicht
  (Gruppen: Schwimmkurs  hungsberechtigte
  Frühling, Herbst)      Person füllt aus
```

**Gilt nicht – oder nicht mehr nötig**. Personenseite und API (`status_text`) unterscheiden die beiden Fälle:

| Die Person … | Angezeigter Status |
|---|---|
| war **nie** in einer der Gruppen des Formulars | *Gilt nicht* |
| war einmal in einer davon und hat sie verlassen (die Mitgliedschaft ist beendet) | *Nicht mehr nötig* |
| ist älter als das *Höchstalter* (und war einmal in den Gruppen) | *Nicht mehr nötig* |
| ist in einer der Gruppen | *Fehlt noch*, *Bitte bestätigen* oder *Bestätigt*, wie bei jedem Formular |

Im Beispiel oben sehen Ben und Sam *Gilt nicht*. Kim verlässt die Gruppe *Schwimmkurs Frühling* im Juni: Ab dann ist ihr Status
*Nicht mehr nötig*, und ihre Antworten bleiben im Verlauf.

Regelgruppen folgen jeder Änderung sofort (siehe [Gruppen](groups.md#wann-regelgruppen-neu-berechnet-werden)): Ein
Kind, das neu zu den Regeln der Gruppe passt – z. B. weil sein Geburtsdatum korrigiert wird –, bekommt das Formular mit demselben
Speichern; ein Geburtstag zählt mit dem stündlichen Lauf. Eine Gruppe, für die ein Formular gilt, **lässt sich löschen**: Sie fällt
aus dem Formular weg, und ein Formular, dessen letzte Gruppe sie war, gilt dann für alle (siehe
[Gruppe löschen](groups.md#gruppe-löschen)). In der Definition eines Formulars (Export, `GET|PUT
/forms/{form}/definition`, MCP) stehen die Gruppen mit ihren **Namen** (`"applies_to": "groups", "groups": ["Schwimmkurs
Frühling"]`), weil IDs in jeder Installation andere sind; jede Gruppe muss in der Installation, die importiert, vorhanden sein.

## Formulare bearbeiten

Administratorinnen und Administratoren bearbeiten Formulare unter *Formulare*. Jedes Feld hat einen Typ, eine Bezeichnung, einen
**Hilfetext (Tooltip)**, *Pflichtfeld*, eine **Vertraulichkeit** (normal, Gesundheit, Ausweis-/Versicherungsnummer), die Übernahme ins
nächste Jahr und die Verwendung in Listen. Die Felder sind anfangs **eingeklappt**; ihr Titel zeigt Bezeichnung und Typ. Jede Änderung
erzeugt eine neue **Version des Formulars**; bestehende Antworten behalten ihre – die Version steht im Verlauf der Person, nicht im Editor.

Es gibt elf Typen:

| Typ | Wofür | Eigene Einstellungen |
|---|---|---|
| Text | ein Wort, ein Satz, eine Nummer | *Mehrzeilig*; *Nummer prüfen* |
| Auswahl | Ja/Nein, „Keine“ oder „Ja, und zwar:“, Größen, Krankenversicherungen | [*Möglichkeiten*](#möglichkeiten-einer-auswahl), *Mehrere möglich* |
| Zahl | Schuhgröße, Anzahl | kleinster und größter Wert |
| Datum | Ausweis gültig bis | kleinster und größter Wert |
| Jahr seit Geburt | Impfungen (nur Personenformulare) | [*Möglichkeiten*](#möglichkeiten-einer-auswahl) neben den Jahren, siehe [unten](#jahr-seit-geburt) |
| Telefon, E-Mail | werden beim Speichern geprüft | – |
| Wiederholbare Gruppe | mehrere Zeilen mit denselben Spalten, z. B. Medikament, Dosis, Uhrzeit | *Spalten* |
| Person | die erziehungsberechtigte oder eine andere Person | *Auch die Versicherungsnummer abfragen*, *Nummer prüfen* |
| Einwilligung | Ja oder Nein, z. B. zu Fotos | – |
| Stammdatenfeld | nur Fragen einer Veranstaltung, siehe [Fragen, die in Stammdatenfelder schreiben](#fragen-die-in-stammdatenfelder-schreiben) | das Stammdatenfeld |

- **Nummer prüfen**: Textfelder können die Prüfziffer einer österreichischen, deutschen oder Schweizer Versicherungsnummer prüfen. Erweiterungen
  ergänzen weitere Formate in einem Service-Provider (`Formats::register()`).
- **Person**: die erziehungsberechtigte Person des Kindes oder eine andere Person, auf Wunsch mit ihrer Versicherungsnummer. Eine Nummer, die schon
  bei einem Geschwisterkind angegeben wurde, wird eingesetzt (Geschwister haben dieselbe erziehungsberechtigte Person). Ist die gewählte
  Person nicht mehr erziehungsberechtigt, behält
  das Blatt sie als *andere Person* mit Name und Nummer.
- **Spalten** einer wiederholbaren Gruppe haben nur eine Bezeichnung. Umbenennen ändert keine Antwort.
- **Verwendung in Listen** *Medikation*: Ein Textfeld oder eine Auswahl mit dieser Verwendung ist eine Spalte der Liste *Medikation* – eine
  Zeile je Person mit ihrer Antwort. Wiederholbare Gruppen mit der Verwendung *Medizin* ergeben weiter eine Zeile je Medikament.

### Möglichkeiten einer Auswahl

Was zur Auswahl steht, ist eine Liste von **Möglichkeiten**. Für sie gilt überall dasselbe: in Formularen, in Fragen einer Veranstaltung und
bei [Stammdatenfeldern](person-fields.md).

```
  Typ  [ Auswahl            ▾ ]        [ ] Mehrere möglich

  Möglichkeiten *
     Bezeichnung *                            Mit Textfeld    Nichts zu melden
  ⠿  [ Keine                             ]        [ ]               [x]          🗑
  ⠿  [ Ja, und zwar:                     ]        [x]               [ ]          🗑
  ⠿  [ Vegan        nicht mehr angeboten ]        [ ]               [ ]          ↺   ← grau, hat Antworten

  [+ Möglichkeit hinzufügen]  [Ja/Nein einfügen]  [Krankenversicherungen einfügen ▾]
```

| Einstellung | Was sie bewirkt | Beispiel |
|---|---|---|
| *Bezeichnung* | so steht die Möglichkeit überall; jede nur einmal je Feld | *Vegetarisch* |
| *Mit Textfeld* | fragt dazu nach einem Text, der nicht leer bleiben darf | *Ja, und zwar:* → „Nüsse“ |
| *Nichts zu melden* | beantwortet, aber nichts, worauf jemand achten muss: fällt in Listen wie *Küche* nicht auf | *Keine*, *Keine Einschränkung* |
| *Mehrere möglich* | zum Ankreuzen statt nur eine | *Küche* und *Zelte* |

- **Einfügen:** *Ja/Nein einfügen* und *Krankenversicherungen einfügen* (Österreich, Deutschland, Schweiz; das eigene Land zuerst) tragen
  fertige Möglichkeiten ein. Danach sind es gewöhnliche Möglichkeiten: umbenennen, ergänzen und entfernen wie alle anderen. Was schon in
  der Liste steht, kommt nicht doppelt dazu.
- **Umbenennen ändert keine Antwort.** Gespeichert ist, welche Möglichkeit gewählt wurde, nicht ihre Bezeichnung. Aus *Schwimmer* wird überall
  *Kann schwimmen*, auch in den Antworten vom Vorjahr. Für etwas mit einer **anderen Bedeutung** legen Sie darum eine neue Möglichkeit an und
  entfernen die alte: Wer *Vegan* gewählt hat, soll nicht plötzlich *Vegetarisch* sein.
- **Entfernen:** Gibt es noch keine Antworten, ist die Möglichkeit weg. Sonst wird sie nur **nicht mehr angeboten** und steht grau am Ende der
  Liste. Wer sie schon gewählt hat, behält sie und sieht sie weiter, mit *(nicht mehr angeboten)*; alle anderen können sie nicht wählen.
  *Wieder anbieten* (↺) holt sie zurück. Bei einem Formular zählt jede Antwort auf das Formular: Die Antworten sind verschlüsselt, und
  Kasmin liest sie nicht, um nachzuzählen.
- **Die ganze Frage entfernen** entfernt auch ihre Möglichkeiten. In alten Versionen im Verlauf steht zu ihr dann nur noch *Möglichkeit, die es
  nicht mehr gibt*. Wenn Sie die alten Antworten noch brauchen, lassen Sie die Frage stehen und entfernen nur ihre Verwendung.
- **Klonen** eines Felds: Die Kopie hat ihre eigenen Möglichkeiten. Nicht mehr angebotene kommen nicht mit.
- **Zwei offene Fenster:** Wurde das Formular inzwischen woanders geändert, speichert Kasmin nichts und sagt es. Ihre Eingaben stehen noch auf
  der Seite. So verschwindet keine Möglichkeit, die im anderen Fenster dazugekommen ist.

#### „Keine“ ist nicht „keine Antwort“

„Keine“ ist eine echte Antwort und etwas anderes als eine Frage, die niemand beantwortet hat. In den Listen des Sicherheitsteams steht darum:

| In der Liste | Bedeutung | In der Küchenliste |
|---|---|---|
| *Keine* | beantwortet: Es gibt nichts zu melden (Möglichkeit mit *Nichts zu melden*) | nicht angeführt, wenn alle ihre Antworten so sind |
| *Ja, und zwar: Nüsse* | beantwortet, mit Text | angeführt |
| *Fehlt noch* | **nicht beantwortet**, obwohl es eine Pflichtfrage ist oder *Nichts zu melden* zur Auswahl stand | angeführt – bitte nachfragen |
| – | eine freiwillige Frage wurde leer gelassen | zählt nicht |

Setzen Sie *Nichts zu melden* nur, wenn wirklich niemand darauf achten muss. Beim Schwimmen im Standard-Sicherheitsblatt ist es bei *Nein*
**nicht** gesetzt: Ein Kind, das nicht schwimmen kann, soll auffallen.

### Jahr seit Geburt

Der Typ **Jahr seit Geburt** fragt nach einem Jahr im Leben der Person, z. B. der letzten Impfung gegen Tetanus. Statt
einer freien Eingabe gibt es eine Auswahl:

- zuerst die [**Möglichkeiten**](#möglichkeiten-einer-auswahl) des Felds – vorgeschlagen werden *Nein* und *Unbekannt*, und Sie können sie
  ändern, ergänzen oder weglassen –,
- dann jedes Jahr **von diesem Jahr zurück bis zum Geburtsjahr**, jeweils mit dem Alter, das die Person in diesem Jahr erreicht hat.

**Beispiel:** Vincent ist am 30. November 2007 geboren; 2026 bietet das Blatt seiner erziehungsberechtigten Person an:

```
  Tetanus-Impfung *
  ┌────────────────────────────────────────┐
  │ –                                      │
  │ Nein                                   │   ← Möglichkeiten des Felds
  │ Unbekannt                              │
  │ 2026 (Vincent war 19 Jahre alt)        │
  │ …                                      │
  │ 2010 (Vincent war 3 Jahre alt)         │   ← gespeichert: {"year": 2010}
  │ 2008 (Vincent war 1 Jahr alt)          │
  │ 2007 (Geburtsjahr von Vincent)         │
  └────────────────────────────────────────┘
```

- **Gespeichert** wird das Jahr (`{"year": 2010}`) oder die gewählte Möglichkeit (`{"option": 15}`), wie bei jeder Auswahl.
- **Angezeigt** mit dem Alter, wo die Person bekannt ist: Portal, Leseansicht eines Kindes, Personenseite, Zusammenfassung per E-Mail
  und Mappe der Veranstaltung zeigen „2010 (Vincent war 3 Jahre alt)“. Listen und Exporte zeigen das Jahr („2010“) bzw. „Nein“ / „Unbekannt“.
- **Das Alter** ist das Jahr minus Geburtsjahr – das Alter, das die Person in diesem Jahr erreicht hat (Vincent wurde 2010 drei).
- **Geprüft:** ein Jahr vom Geburtsjahr bis heute oder eine der Möglichkeiten. Ein Geburtsdatum in der Zukunft (ein Tippfehler) bietet
  trotzdem dieses Jahr an.
- **Geburtsdatum unbekannt:** Die Auswahl bietet die letzten 100 Jahre ohne Alter an; die API nimmt jedes Jahr von 1900 bis heute an
  – siehe den Kasten unten.
- **Wo:** nur in Personenformularen (*Art: Person*), die die Person kennen; Fragen einer Veranstaltung können den Typ nicht verwenden
  (das Formular bietet ihn nicht an, `PUT /forms/{form}/definition` antwortet 422). In Definitionen über REST und MCP heißt der Typ
  `year_since_birth`. Als Antwort nehmen sie das Jahr (`2010`, `"2010"` oder `{"year": 2010}`) oder eine Möglichkeit, mit ihrer
  Bezeichnung (`"Unbekannt"`) oder ihrer ID (`{"option": 15}`). Eine Zahl allein ist immer ein Jahr.

> **⚠️ Absichtlich verschiedene Bereiche: Portal 100 Jahre, API ab 1900.** Hat die Person **kein Geburtsdatum**, bieten
> Portal und Verwaltung nur die **letzten 100 Jahre** an – eine längere Liste hilft niemandem, der ein Jahr von Hand auswählt.
> **REST-API und MCP** (und damit ein Import, der sie verwendet) nehmen **jedes Jahr von 1900 bis heute** an, weil aus einem
> anderen System übernommene Altdaten frühere Jahre enthalten können (z. B. eine 1921 vermerkte Tetanus-Impfung einer Person,
> deren Geburtsdatum nie eingetragen wurde). Ein solcher Wert wird gespeichert und überall angezeigt – auch im Portal, wo die
> Auswahl ihn dann als gewählten Eintrag zeigt, obwohl er älter als die Liste ist; erneutes Speichern behält ihn. Mit
> Geburtsdatum nehmen beide Wege dasselbe an: vom Geburtsjahr bis heute.
>
> | Geburtsdatum | Portal und Verwaltung bieten an | REST-API und MCP nehmen an |
> |---|---|---|
> | bekannt, z. B. 30.11.2007 | 2007 … dieses Jahr und die Möglichkeiten | 2007 … dieses Jahr und die Möglichkeiten |
> | unbekannt, im Jahr 2027 | 1928 … 2027 und die Möglichkeiten | **1900** … 2027 und die Möglichkeiten |
>
> Beispiel: Ein Import über die API schreibt `1921` für Robin (ohne Geburtsdatum) – angenommen. Robins erziehungsberechtigte
> Person sieht im Portal *1921* als gewählten Eintrag und kann ihn behalten oder ein Jahr der Liste wählen; 1921 neu von Hand
> einzutragen geht im Portal nicht.

Neue Installationen mit der Zeitzone Wien, Berlin oder Zürich bekommen die Versicherungen und das Nummernformat dieses Landes.
Ein Update ändert bestehende Formulare nicht.

Sobald es Antworten gibt, können nur Personen mit Zugriff auf die **Gesundheitsdaten** vertrauliche Felder entfernen oder umbenennen, sie
weniger vertraulich machen, eine ihrer Möglichkeiten auf *Nichts zu melden* stellen oder das Sicherheitsblatt löschen. Das Recht für
Formulare allein öffnet nie Gesundheitsdaten.

### Fragen, die in Stammdatenfelder schreiben

Eine Frage einer Veranstaltung (oder eines öffentlichen Formulars) kann ein [Stammdatenfeld](person-fields.md) sein, z. B.
*Kraftname* im Formular einer Visionssuche oder *Eintrittsdatum* im Mitgliedsantrag. Sie wird wie eine Frage der Art des
Felds gestellt (Text, Zahl, Datum, Auswahl mit den Möglichkeiten des Felds), wie das Feld geprüft, als Antwort gespeichert
und kommt in das Feld der Person:

| Wo beantwortet | Feld noch leer | Feld hat einen Wert |
|---|---|---|
| Öffentliches Formular (auch über die öffentliche API) | wird ausgefüllt | bleibt – ein öffentliches Formular überschreibt nie, was bekannt ist |
| Portal (Anmeldung oder *Antworten ändern*) | wird ausgefüllt | wird ersetzt, wenn die Person das Feld im Portal ändern darf (*Im Portal: von der Person änderbar*); sonst bleibt er |

Im Portal zeigt die Frage den aktuellen Wert des Felds. Wählbar sind nur Felder, die der Benutzer ändern darf, keine
automatischen Nummern; die Listen der Veranstaltung zeigen solche Antworten nur, wer das Feld sehen darf.

## Export und Import

*Personen → Formulare → Exportieren* speichert die Definition eines Formulars als JSON-Datei (ohne Antworten), *Importieren* liest sie ein. Die Datei
enthält einen internen Schlüssel des Formulars und jedes Felds, den Kasmin einmal aus dem Namen oder der Bezeichnung bildet und nie anzeigt;
IDs sind in jeder Installation andere, die Schlüssel bleiben gleich. Ein Formular, das aus demselben Formular exportiert wurde – oder, wenn es
keines gibt, das Formular mit demselben Namen –, bekommt eine neue Version; Felder werden über ihren Schlüssel zugeordnet, Felder, die nicht in
der Datei stehen, werden entfernt, Antworten bleiben. Die **Möglichkeiten** einer Auswahl stehen ohne ID in der Datei und ohne die nicht mehr
angebotenen; beim Einlesen werden sie über ihre Bezeichnung zugeordnet. Eine geänderte Bezeichnung in der Datei ist darum eine neue
Möglichkeit – umbenennen geht im Formular-Editor oder über die API mit der ID. Dasselbe Format gilt für die API (`GET`/`PUT /api/v1/forms/{form}/definition`,
`{form}` = ID oder Name) und MCP (`get_form_definition`, `save_form_definition`). Die Mailvorlagen eines Formulars
(`mail_templates`) kommen wie in der Verwaltung nur aus den Gruppen *Formulare* und *Veranstaltung*; eine andere Vorlage (z. B.
eine Rechnungsvorlage) wird mit 422 abgelehnt.

Formulare haben eindeutige Namen. Ein Feld behält seinen internen Schlüssel, wenn sich seine Bezeichnung ändert. Früher gegebene Antworten und
Platzhalter in Mailvorlagen funktionieren also weiter.

### Eine Bezeichnung nur einmal je Formular

In einem Formular kommt **jede Bezeichnung nur einmal** vor: Zwei Felder *Allergien* ließen sich in Listen, im
Excel-Export, in der Zusammenfassung, in Mail-Platzhaltern und im Verlauf nicht unterscheiden. Bezeichnungen gelten ohne Rücksicht
auf Groß-/Kleinschreibung und Leerzeichen als gleich – *Allergien*, *allergien* und *Allergien* mit einem Leerzeichen am Ende sind dieselbe Bezeichnung. Der
Formular-Editor zeigt den Fehler bei den Feldern und speichert nichts; die API (`PUT /forms/{form}/definition`) und MCP
(`save_form_definition`) antworten mit 422 (Feld `fields`). Verschiedene Formulare dürfen natürlich dieselbe Bezeichnung verwenden.

## Notfallkontakte

Die **erziehungsberechtigte Person ist immer der erste Notfallkontakt**. Sie wird automatisch mit ihren Telefonnummern und ihrer
E-Mail-Adresse übernommen (0.44: jedes Kind hat genau eine). Weitere Notfallkontakte (z. B. die andere erziehungsberechtigte Person,
Großeltern) haben Name, Beziehung, Telefonnummer und wahlweise eine E-Mail-Adresse und gehören der **Person**, für die sie eingetragen
sind – im Portal (durch die erziehungsberechtigte Person: ihre eigenen und die jedes Kindes) oder auf der Personenseite mit dem Recht
*Gesundheitsdaten* (Ansehen zum Sehen, Bearbeiten zum Ändern), bis zu zehn –, und erscheinen auf ihrem eigenen
Sicherheitsblatt und auf dem jedes ihrer Kinder. Das Sicherheitsblatt eines Kindes zeigt seine erziehungsberechtigte Person, seine
eigenen Kontakte und die seiner erziehungsberechtigten Person, jeden Kontakt einmal (siehe
[Kinder und ihre erziehungsberechtigte Person](families.md#notfallkontakte)).

### Im Sicherheitsblatt

Die Notfallkontakte sind der erste Teil eines Formulars mit *Notfallkontakte oben* (das Sicherheitsblatt), als **nummerierte Liste**:

```
  Notfallkontakte
  1. Alex Asch (erziehungsberechtigt)                   ← die ausfüllende Person: fest,
     +43 660 1234567 · alex@example.org                   geändert im eigenen Profil
  2. [Robin Birke     ] [erziehungsberechtigt ▾] [+43 1 999 ] [robin@example.org]
                                                        Optional. Nur nötig, damit …
     [x] Gilt für alle meine Kinder                     ← nur bei zwei oder mehr Kindern
  3. [Oma Asch        ] [Großeltern           ▾] [+43 1 234 ] [                 ]
  4. [                ] [                     ▾] [          ] [                 ]  ← eine leere Zeile
  [ + Weitere hinzufügen ]
```

- **1.** ist die erziehungsberechtigte Person, die das Blatt ausfüllt, mit den Telefonnummern und der E-Mail-Adresse ihres Profils;
  sie lässt sich hier nicht ändern (Link *Zum Profil*).
- **2., 3. …** sind die weiteren Kontakte: Name, **Beziehung**, Telefon und eine freiwillige **E-Mail-Adresse**. Der einzige Hilfetext
  bei der E-Mail-Adresse: *Optional. Nur nötig, damit die Person eine Datenauskunft (DSGVO) ohne Ausweis anfordern kann.*
- **Beziehung** ist eine Auswahl mit Vorschlägen und freier Eingabe (0.44 Punkt 11): *erziehungsberechtigt, Großeltern, Verwandte,
  Bekannte, Nachbar:in* – oder ein beliebiger Text. Gespeichert wird der Text, wie bisher; REST und MCP schicken und lesen einen Text.
  Dasselbe Feld gibt es auf der Seite *Notfallkontakte* im Portal und auf der Personenseite der Verwaltung.
- **Gilt für alle meine Kinder** (sichtbar, wenn die erziehungsberechtigte Person zwei oder mehr Kinder hat; bei neuen Zeilen
  eingeschaltet): eingeschaltet gehört der Kontakt der erziehungsberechtigten Person und steht auf den Blättern aller ihrer Kinder;
  ausgeschaltet gehört er nur diesem Kind (z. B. die andere erziehungsberechtigte Person). Bei einem Kind bleiben die Zeilen, wo sie
  sind; neue gehören der erziehungsberechtigten Person.
- **Weitere hinzufügen** schickt ohne JavaScript das Formular mit allem Eingegebenen zurück, mit **einer leeren Zeile mehr** – gespeichert
  wird noch nichts. Mit JavaScript erscheint sofort die nächste vorbereitete Zeile. Bis zu zehn weitere Kontakte.
- **Gespeichert** zusammen mit dem Formular beim Bestätigen: Zeilen ohne Name und Telefon fallen weg, ein Name ohne Telefonnummer wird
  an der Zeile abgelehnt. Ein Hinweis der Verwaltung bei einem Kontakt bleibt. Unveränderte Kontakte werden nicht neu geschrieben (kein
  Eintrag im Protokoll).
- **Erwachsene**, die ihr eigenes Blatt ausfüllen, haben keine feste Zeile: Ihre eigenen Kontakte beginnen bei 1.

## Bestätigung und Verlauf

Erziehungsberechtigte füllen das Formular im Portal aus, Erwachsene ihr eigenes (siehe oben). Die Adresse eines
Formulars im Portal nennt es mit seiner **Nummer**, z. B. `/portal/children/01J…/forms/12`.

Es gibt **keine Bestätigung mit einem Klick**: Das Formular ist immer mit den bestehenden Angaben **vorausgefüllt**
und wird nach dem Durchsehen mit dem Knopf ganz unten bestätigt.

```
  bestehende Angaben?   Einleitung oben im Formular
  ───────────────────   ─────────────────────────────────────────────────────────────────────────────
  ja                    „Wir haben alle bestehenden Angaben vorausgefüllt – bitte kontrollieren und bestätigen.“
  nein                  „Bitte füllen Sie das Formular aus, prüfen Sie Ihre Angaben und bestätigen Sie sie ganz unten.“

  … Notfallkontakte … Fragen … Zusammenfassung per E-Mail … [ Speichern und bestätigen ]
```

Jedes Speichern und jede Bestätigung ist eine neue Version mit Datum und Person; der Verlauf zeigt, welche Felder sich geändert haben.
Wird das vorausgefüllte Formular unverändert abgeschickt, gilt es als *unverändert bestätigt*. Eine Antwort auf eine Frage, die
inzwischen aus dem Formular entfernt wurde, zählt nicht als Änderung. Die **Zusammenfassung per E-Mail** lässt sich beim Abschicken
weiterhin wählen (siehe *Vertraulichkeit*).

Felder mit **Übernahme** sind in der nächsten Periode vorausgefüllt; ein Feld ohne *Übernahme* ist leer, sobald die Bestätigung fällig
ist. *Sonstige wichtige Informationen, die Sie uns mitteilen möchten* wird übernommen.

Ob die neue Periode begonnen hat, richtet sich nach der **letzten bestätigten Version**. Eine Änderung ohne Bestätigung – auf der
Personenseite oder über REST/MCP – holt die Notiz des Vorjahres nicht zurück; ein Wert eines solchen Felds, der nach der letzten
Bestätigung geändert wurde, ist neu und bleibt vorausgefüllt:

```
  bestätigt 03/2026            geändert 04/2027, nicht bestätigt   vorausgefüllt 2027
  ───────────────────────      ──────────────────────────────      ─────────────────────────────────
  Notiz: „Gips am Arm“         Allergien: „Pollen“                 Allergien: „Pollen“, Notiz: leer
  Notiz: „Gips am Arm“         Notiz: „Angst im Dunkeln“           Notiz: „Angst im Dunkeln“
```

Eine Veranstaltung kann eine **neuere Bestätigung** verlangen (*Veranstaltungen → bearbeiten → Weitere Angaben → Gesundheitsdaten nicht
älter als … Tage*, vorhanden mit einem aktiven Formular mit Gesundheitsdaten): Ab dieser Zahl von Tagen vor dem Beginn zählen früher
bestätigte Formulare, die für Veranstaltungen verlangt werden, als nicht bestätigt.

## Mails und Erinnerungen

Jedes Personenformular hat **Einstellungen** (Abschnitt *Verhalten*) – beim Sicherheitsblatt sind alle an:

| Einstellung | Was sie bewirkt |
|---|---|
| *Enthält Gesundheitsdaten* | die Antworten stehen in den Listen des Sicherheitsteams; Änderungen gehen an die Benachrichtigung *Gesundheitsdaten* |
| *Für Veranstaltungen verlangen* | Liste *Fehlende Formulare*, Dashboard, Aufgabe im Portal |
| *Erinnerungen schicken* | Automation *Erinnerungen an Formulare* und Knopf *Erinnern*, mit der **Mailvorlage für Erinnerungen** des Formulars (leer = die allgemeine Vorlage, die das Formular mit `{{ form.title }}` nennt) |
| *Dankesmail nach dem Ausfüllen* | Mail an die erziehungsberechtigte Person nach der Bestätigung (leer = keine) |

So lässt sich ein zweites Formular – etwa ein Fahrrad-Check vor einer Radtour – wie das Sicherheitsblatt verlangen und erinnern.
Vertrauliche Felder bleiben mit und ohne *Enthält Gesundheitsdaten* verschlüsselt und geschützt.

Die Automation *Erinnerungen an Formulare* sendet zuerst die Bitte, das Formular auszufüllen – oder die jährliche Bestätigung, wenn
es nur bestätigt werden muss –, und danach Erinnerungen; je Familie und Formular eine Mail.

Die Liste *Fehlende Formulare* im Reiter *Listen* der Veranstaltung führt die Familien an (bei Erwachsenen mit der eigenen Telefonnummer); wählen Sie einige aus und senden Sie ihnen mit einem Klick eine Erinnerung –
jede Empfängerin und jeder Empfänger bekommt je fehlendem Formular eine Mail mit den eigenen Kindern (braucht das Recht,
Veranstaltungen oder Sicherheitsblätter zu bearbeiten; niemand wird innerhalb von 12 Stunden mit derselben Vorlage zweimal
erinnert).

Webhook `form.confirmed`: Formular, Person und Zeit, nie Werte oder Feldnamen.

## Vertraulichkeit

- Werte werden in der Datenbank **verschlüsselt**.
- Felder zu Gesundheit und Ausweis sind **vertraulich**: Sie erscheinen nie in Mails, Benachrichtigungen oder im Audit-Protokoll (das Protokoll
  hält fest, *welche* Felder sich geändert haben, nie die Werte). Die einzige Ausnahme: Eine erziehungsberechtigte Person kann **sich selbst** nach der Bestätigung
  eine Zusammenfassung senden, ohne Versicherungs- und Ausweisnummern (Voreinstellung: keine Zusammenfassung). Die Datei wird beim Senden der Mail
  erzeugt und nicht mit der Mail gespeichert; sie kann 48 Stunden lang gesendet werden.
- In der Verwaltung sehen nur die **Rolle Sicherheitsdaten** und **Administratorinnen und Administratoren** die Sicherheitsdaten; jede Ansicht wird protokolliert.
- Kinder mit eigenem Zugang sehen ihr Sicherheitsblatt, können es aber nicht ändern; Erwachsene füllen ihr eigenes aus.

[Technische Details →](../operations/forms.md)
