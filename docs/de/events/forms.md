# Formulare und Sicherheitsblatt

Kasmin hat frei einstellbare **Personenformulare**. Jede Bezeichnung und jeder Text wird einmal eingegeben, in der Sprache Ihrer Installation.
Mit [Kindern](../installation/technical/installer.md#vorlagen) wird ein Formular angelegt, das **Sicherheitsblatt**:

- **Verein mit Kindern:** Notfallkontakte, Krankenversicherung, Ernährung, Unverträglichkeiten, Allergien, dauerhafte Medikation (ein
  Freitext), besondere medizinische Bedürfnisse, Einwilligungen zu Fotos (intern und Veröffentlichung getrennt) und *Sonstige wichtige
  Informationen, die Sie uns mitteilen möchten*. Gilt für Kinder.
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

Das *Höchstalter* (einschließlich) zählt zusätzlich – ein Formular „ab 16“ entsteht mit einer Gruppe nach Regeln: Das Sicherheitsblatt der Vorlage für Ferienlager
ist für alle **bis 15** und gilt damit
für Kinder und die wenigen Personen unter 16 ohne Erziehungsberechtigte. Für ihre Formulare ist eine Person erwachsen,
sobald keine Erziehungsberechtigung mehr läuft – auch eine 17-Jährige, deren Erziehungsberechtigung die
Verwaltung beendet hat. Solange *Kinder und Erziehungsberechtigte verwenden* aus ist, sind alle erwachsen.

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

Älter als das *Höchstalter* ist immer *Nicht mehr nötig*, *Gilt nicht* für Personen, für die es nie gedacht war; Gruppen:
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

Regelgruppen folgen jeder Änderung sofort (siehe [Gruppen](../people/groups.md#wann-regelgruppen-neu-berechnet-werden)): Ein
Kind, das neu zu den Regeln der Gruppe passt – z. B. weil sein Geburtsdatum korrigiert wird –, bekommt das Formular mit demselben
Speichern; ein Geburtstag zählt mit dem stündlichen Lauf. Eine Gruppe, für die ein Formular gilt, **lässt sich löschen**: Sie fällt
aus dem Formular weg, und ein Formular, dessen letzte Gruppe sie war, gilt dann für alle (siehe
[Gruppe löschen](../people/groups.md#gruppe-löschen)). In der Definition eines Formulars (Export, `GET|PUT
/forms/{form}/definition`, MCP) stehen die Gruppen mit ihren **Namen** (`"applies_to": "groups", "groups": ["Schwimmkurs
Frühling"]`), weil IDs in jeder Installation andere sind; jede Gruppe muss in der Installation, die importiert, vorhanden sein.

## Formulare bearbeiten

Administratorinnen und Administratoren bearbeiten Formulare unter *Formulare*. Jedes Feld hat einen Typ, eine Bezeichnung, einen
**Hilfetext (Tooltip)**, *Pflichtfeld*, ein Häkchen **Vertraulich** (Gesundheitsdaten, Versicherungs- und Ausweisnummern). Auf welchen Listen ein Feld steht, wählen Sie bei einer Veranstaltung ([Eigene Listen](lists.md#eigene-listen)). Die Felder sind anfangs **eingeklappt**; ihr Titel zeigt Bezeichnung und Typ. Jede Änderung
erzeugt eine neue **Version des Formulars**; bestehende Antworten behalten ihre – die Version steht im Verlauf der Person, nicht im Editor.

Es gibt neun Typen:

| Typ | Wofür | Eigene Einstellungen |
|---|---|---|
| Text | ein Wort, ein Satz, eine Nummer | *Mehrzeilig*; *Nummer prüfen* |
| Auswahl | Ja/Nein, „Keine“ oder „Ja, und zwar:“, Größen, Krankenversicherungen | [*Möglichkeiten*](#möglichkeiten-einer-auswahl), *Mehrere möglich* |
| Zahl | Schuhgröße, Anzahl | kleinster und größter Wert |
| Datum | Ausweis gültig bis | kleinster und größter Wert |
| Jahr seit Geburt | Impfungen (nur Personenformulare) | [*Möglichkeiten*](#möglichkeiten-einer-auswahl) neben den Jahren, siehe [unten](#jahr-seit-geburt) |
| Telefon, E-Mail | werden beim Speichern geprüft | – |
| Einwilligung | Ja oder Nein, z. B. zu Fotos | – |
| Stammdatenfeld | nur Fragen einer Veranstaltung, siehe [Fragen, die in Stammdatenfelder schreiben](#fragen-die-in-stammdatenfelder-schreiben) | das Stammdatenfeld |

- **Nummer prüfen**: Textfelder können die Prüfziffer einer österreichischen, deutschen oder Schweizer Versicherungsnummer prüfen. Erweiterungen
  ergänzen weitere Formate in einem Service-Provider (`Formats::register()`).

### Möglichkeiten einer Auswahl

Was zur Auswahl steht, ist eine Liste von **Möglichkeiten**. Für sie gilt überall dasselbe: in Formularen, in Fragen einer Veranstaltung und
bei [Stammdatenfeldern](../people/person-fields.md).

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
| *Nichts zu melden* | beantwortet, aber nichts, worauf jemand achten muss: fehlt auf Listen mit *Nur Personen mit Angabe*, z. B. *Küche* | *Keine*, *Keine Einschränkung* |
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
  nicht mehr gibt*. Wenn Sie die alten Antworten noch brauchen, lassen Sie die Frage stehen und nehmen sie nur aus den Listen.
- **Klonen** eines Felds: Die Kopie hat ihre eigenen Möglichkeiten. Nicht mehr angebotene kommen nicht mit.
- **Zwei offene Fenster:** Wurde das Formular inzwischen woanders geändert, speichert Kasmin nichts und sagt es. Ihre Eingaben stehen noch auf
  der Seite. So verschwindet keine Möglichkeit, die im anderen Fenster dazugekommen ist.

#### „Keine“ ist nicht „keine Antwort“

„Keine“ ist eine echte Antwort und etwas anderes als eine Frage, die niemand beantwortet hat. In den vertraulichen Listen steht darum:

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
- **Angezeigt** mit dem Alter, wo die Person bekannt ist: Portal, Leseansicht eines Kindes, Personenseite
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

Eine Frage einer Veranstaltung (oder eines öffentlichen Formulars) kann ein [Stammdatenfeld](../people/person-fields.md) sein, z. B.
*Kraftname* im Formular einer Visionssuche oder *Erste Hilfe bis* im Mitgliedsantrag. Sie wird wie eine Frage der Art des
Felds gestellt (Text, Zahl, Datum, Auswahl mit den Möglichkeiten des Felds), wie das Feld geprüft, als Antwort gespeichert
und kommt in das Feld der Person:

| Wo beantwortet | Feld noch leer | Feld hat einen Wert |
|---|---|---|
| Öffentliches Formular (auch über die öffentliche API) | wird ausgefüllt | bleibt – ein öffentliches Formular überschreibt nie, was bekannt ist |
| Portal (Anmeldung oder *Antworten ändern*) | wird ausgefüllt | wird ersetzt, wenn die Person das Feld im Portal ändern darf (*Im Portal: von der Person änderbar*); sonst bleibt er |

Im Portal zeigt die Frage den aktuellen Wert des Felds. Wählbar sind nur Felder, die der Benutzer ändern darf, keine
automatischen Nummern; die Listen der Veranstaltung zeigen solche Antworten nur, wer das Feld sehen darf.

## Export und Import

REST-API und MCP speichern die Definition eines Formulars als JSON (ohne Antworten) und lesen sie wieder ein; die Verwaltung hat dafür
keine Knöpfe. Die Definition
enthält einen internen Schlüssel des Formulars und jedes Felds, den Kasmin einmal aus dem Namen oder der Bezeichnung bildet und nie anzeigt;
IDs sind in jeder Installation andere, die Schlüssel bleiben gleich. Ein Formular, das aus demselben Formular exportiert wurde – oder, wenn es
keines gibt, das Formular mit demselben Namen –, bekommt eine neue Version; Felder werden über ihren Schlüssel zugeordnet, Felder, die nicht in
der Datei stehen, werden entfernt, Antworten bleiben. Die **Möglichkeiten** einer Auswahl stehen ohne ID in der Datei und ohne die nicht mehr
angebotenen; beim Einlesen werden sie über ihre Bezeichnung zugeordnet. Eine geänderte Bezeichnung in der Datei ist darum eine neue
Möglichkeit – umbenennen geht im Formular-Editor oder über die API mit der ID. Dasselbe Format gilt für die API (`GET`/`PUT /api/v1/forms/{form}/definition`,
`{form}` = ID oder Name) und MCP (`get_form_definition`, `save_form_definition`).

Formulare haben eindeutige Namen. Ein Feld behält seinen internen Schlüssel, wenn sich seine Bezeichnung ändert. Früher gegebene Antworten und
Platzhalter in Mailvorlagen funktionieren also weiter.

### Eine Bezeichnung nur einmal je Formular

In einem Formular kommt **jede Bezeichnung nur einmal** vor: Zwei Felder *Allergien* ließen sich in Listen, im
Excel-Export, in Mail-Platzhaltern und im Verlauf nicht unterscheiden. Bezeichnungen gelten ohne Rücksicht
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
[Kinder und ihre erziehungsberechtigte Person](../people/families.md#notfallkontakte)).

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

  … Notfallkontakte … Fragen … [ Speichern und bestätigen ]
```

Jedes Speichern und jede Bestätigung ist eine neue Version mit Datum und Person; der Verlauf zeigt, welche Felder sich geändert haben.
Wird das vorausgefüllte Formular unverändert abgeschickt, gilt es als *unverändert bestätigt*. Eine Antwort auf eine Frage, die
inzwischen aus dem Formular entfernt wurde, zählt nicht als Änderung. Das Portal bestätigt, dass das Formular gespeichert ist; eine Mail folgt nicht.

Alle Antworten sind in der nächsten Periode wieder vorausgefüllt; eine Notiz, die nicht mehr stimmt, ändern Sie beim Bestätigen des Formulars.

Eine Veranstaltung kann eine **neuere Bestätigung** verlangen (*Veranstaltungen → bearbeiten → Weitere Angaben → Gesundheitsdaten nicht
älter als … Tage*, vorhanden mit einem aktiven Formular mit Gesundheitsdaten): Ab dieser Zahl von Tagen vor dem Beginn zählen früher
bestätigte Formulare, die für Veranstaltungen verlangt werden, als nicht bestätigt.

## Mails und Erinnerungen

Jedes Personenformular hat **Einstellungen** (Abschnitt *Verhalten*) – beim Sicherheitsblatt sind alle an:

| Einstellung | Was sie bewirkt |
|---|---|
| *Enthält Gesundheitsdaten* | die Antworten stehen in den vertraulichen Listen; Änderungen gehen an die Benachrichtigung *Gesundheitsdaten* |
| *Für Veranstaltungen verlangen* | Liste *Fehlende Formulare*, Dashboard, Aufgabe im Portal – und die Erinnerungen: Automation *Erinnerungen an Formulare* und Knopf *Erinnern*, mit der Mailvorlage *Erinnerung an ein Formular*, die das Formular mit `{{ form.title }}` nennt |

So lässt sich ein zweites Formular – etwa ein Fahrrad-Check vor einer Radtour – wie das Sicherheitsblatt verlangen und erinnern.
Vertrauliche Felder bleiben mit und ohne *Enthält Gesundheitsdaten* verschlüsselt und geschützt.

Die Automation *Erinnerungen an Formulare* bittet, das Formular auszufüllen oder zu bestätigen – je Familie und Formular eine Mail, wiederholt.

Die Liste *Fehlende Formulare* im Reiter *Listen* der Veranstaltung führt die Familien an (bei Erwachsenen mit der eigenen Telefonnummer); wählen Sie einige aus und senden Sie ihnen mit einem Klick eine Erinnerung –
jede Empfängerin und jeder Empfänger bekommt je fehlendem Formular eine Mail mit den eigenen Kindern (braucht das Recht,
Veranstaltungen oder Sicherheitsblätter zu bearbeiten; niemand wird innerhalb von 12 Stunden mit derselben Vorlage zweimal
erinnert).

Webhook `form.confirmed`: Formular, Person und Zeit, nie Werte oder Feldnamen.

## Vertraulichkeit

- Werte werden in der Datenbank **verschlüsselt**.
- Felder mit dem Häkchen **Vertraulich** (im Standardformular Gesundheit, Versicherungs- und Ausweisnummern) erscheinen nie in Mails, Benachrichtigungen oder im Audit-Protokoll (das Protokoll
  hält fest, *welche* Felder sich geändert haben, nie die Werte).
- In der Verwaltung sehen nur die **Rolle Gesundheitsdaten** und **Administratorinnen und Administratoren** die Gesundheitsdaten; jede Ansicht wird protokolliert.
- Kinder mit eigenem Zugang sehen ihr Sicherheitsblatt, können es aber nicht ändern; Erwachsene füllen ihr eigenes aus.

[Technische Details →](forms.md)

## Einstellungen von Formularen – technische Details

Kein Formular von Kasmin ist wegen seines internen Schlüssels besonders. Was das Sicherheitsblatt kann – vertrauliche
Listen, Erinnerungen, das Dashboard –, sind **Einstellungen jedes
Personenformulars**. Diese Seite erklärt die Einstellungen, wo jede wirkt, und die Grenzen. Die
Kurzfassung für die tägliche Arbeit steht auf der Seite [Formulare und Sicherheitsblatt](forms.md).

### Warum Einstellungen statt eines festen Sicherheitsblatts

Die Erinnerungs-Automation, die Liste *Fehlende Formulare*, das Dashboard, die Benachrichtigung *Gesundheitsdaten*, die
vertraulichen Listen und die Aufgaben im Portal fragen alle nach einer Einstellung des Formulars, nie
nach einem bestimmten Formular. So kann ein Verein ein zweites Formular mit Erinnerungen haben – etwa einen Fahrrad-Check vor
einer Radtour – oder sein Blatt anders nennen; beim Sicherheitsblatt sind einfach alle diese Einstellungen an.

### Die Einstellungen und wo sie wirken

| Einstellung | Wo sie wirkt |
|---|---|
| **Enthält Gesundheitsdaten** | die Antworten sieht in der Verwaltung nur, wer Gesundheitsdaten sehen darf: Seite der Person, Mappe der Veranstaltung, Liste *Änderungen*; in eine [eigene Liste](lists.md#eigene-listen), die nicht vertraulich ist, nimmt sie nur so eine Person auf; eine Änderung geht an das Thema *Gesundheitsdaten* (sonst *Geänderte Angaben*); ein Kind mit eigenem Login sieht das Formular erst, wenn es ausgefüllt ist; die Liste *Antworten* zeigt die anderen Formulare |
| **Für Veranstaltungen verlangen** | Liste *Fehlende Formulare*, Dashboard-Kasten *Formulare für Veranstaltungen*, Aufgabe im Portal, die Frist *… Tage vor der Veranstaltung neu bestätigen* einer Veranstaltung |
| **Erinnerungen schicken** | die Automation *Erinnerungen an Formulare* und der Knopf *Erinnern* der Liste *Fehlende Formulare* |
| **Mailvorlagen** | erste Aufforderung, jährliche Bestätigung, Erinnerung (siehe unten) |
| **Mindest- / Höchstalter** | der Status des Formulars: jünger oder älter → *gilt nicht* / *nicht mehr nötig* |
| **Notfallkontakte oben anzeigen** | unverändert: die Kontakte im Formular und auf der Personenseite |

Die Vertraulichkeit hängt **nicht** an *Enthält Gesundheitsdaten*: Jedes Feld behält sein eigenes Häkchen *Vertraulich*, wird verschlüsselt gespeichert und nur Personen mit dem Recht *Gesundheitsdaten* gezeigt –
in jedem Formular, mit oder ohne Einstellung. Die Einstellung auszuschalten, sobald es Antworten gibt, braucht dieses Recht
ebenfalls (REST und MCP: Scope `health:write`); ein Formular aus den vertraulichen Listen zu nehmen, öffnet also nie etwas.

```text
  Formular ──► Enthält Gesundheitsdaten ──► vertrauliche Listen, Benachrichtigung „Gesundheitsdaten“, Kind sieht es erst ausgefüllt
           ──► Für Veranstaltungen verlangen ─► „Fehlende Formulare“, Dashboard, Aufgabe im Portal, Bestätigungsfrist der Veranstaltung,
                                                Automation „Erinnerungen an Formulare“, Knopf „Erinnern“ (eine Mailvorlage für alle Formulare)
```

### Mailvorlagen und Platzhalter

Eine Standardvorlage, **Erinnerung an ein Formular** (`form_reminder`, Gruppe **Formulare**), gilt für alle Formulare: Sie nennt das
Formular über einen Platzhalter und bittet, es auszufüllen oder die vorausgefüllten Antworten zu bestätigen – dieselbe Mail für
eine erste Bitte, eine jährliche Bestätigung und eine Erinnerung. Ändern Sie ihren Text unter *Kommunikation → Mailvorlagen*; ohne
aktive Vorlage geht keine Mail.

Die Platzhalter der Gruppe **Formulare**:

| Platzhalter | Wert | Beispiel |
|---|---|---|
| `{{ form.title }}` | Name des Formulars | Sicherheitsblatt |
| `{{ form.link }}` | das Formular im Portal (erstes Kind der Mail oder die empfangende Person; Anmeldung nötig) | `https://…/portal/children/01J…/forms/12` |
| `{{ form.due }}` | Beginn der Veranstaltung, um die es geht; leer ohne Veranstaltung | 10.04.2027 |

Vertrauliche Antworten stehen nie in einer Mail; die Platzhalter tragen nur den Namen, die Adresse und ein Datum.

### Alter

Das *Höchstalter* zählt mit: Ein Formular bis 12 gilt bis zum Tag vor dem dreizehnten Geburtstag. Ohne Geburtsdatum gilt das Formular
(lieber einmal zu oft fragen). Wer ein Formular erst „ab 16“ braucht, nimmt das Formular für die Mitglieder einer Gruppe nach Regeln.

Wer älter als das Höchstalter ist, sieht *Nicht mehr nötig*. Auf der Personenseite der Verwaltung stehen nur Formulare, die gelten; Antworten zu einem Formular, das nicht mehr gilt,
stehen unter **Frühere Formulare** (eingeklappt).

### REST und MCP

Die Formulardefinition (`GET/PUT /api/v1/forms/{form}/definition`, MCP `get_form_definition` / `save_form_definition`) enthält
`max_age`, `health_data` und `track_missing`; `min_age` wird mit `422` abgelehnt, denn ein Formular, das es ignoriert, würde auch Jüngeren vorgelegt. Eine ältere Definition, die noch `mail_templates` oder
`send_reminders: true` sendet, wird angenommen und die Werte werden ignoriert; `send_reminders: false` zusammen mit
`track_missing: true` wird mit 422 abgelehnt, weil Erinnerungen jetzt an jedes Formular gehen, das für Veranstaltungen verlangt wird.
Die Liste der Formulare
(`GET /api/v1/forms`) zeigt die Alter und die drei Einstellungen. Die Aktion der Automation ist
`form_reminder`; ohne `config.form` erinnert sie an jedes Formular, das für Veranstaltungen verlangt wird, mit `config.form` nur an
dieses – und nur, solange es verlangt wird: Ausschalten beendet seine Erinnerungen in beiden Fällen.

### Grenzen

- Eine Mail je Familie **und Formular**: Fehlen zwei Formulare, bekommt eine Familie zwei Mails – auch über den Knopf
  *Erinnern*, selbst wenn beide Formulare dieselbe Vorlage verwenden (z. B. die allgemeine *Erinnerung Formular*). Die Pause
  von 12 Stunden zählt nur Mails früherer Klicks:

  ```text
  10:00  Erinnern ──► „Fahrradcheck“ (form_reminder) ✓   „Fotoeinwilligung“ (form_reminder) ✓
  14:00  Erinnern ──► beide übersprungen (Pause: Mail mit dieser Vorlage innerhalb von 12 Stunden)
  ```

- `{{ form.due }}` ist der Beginn der Veranstaltung; eine eigene Frist je Formular gibt es nicht.
- Das Dashboard zählt die nächsten vier Veranstaltungen innerhalb von 120 Tagen, je Formular.
