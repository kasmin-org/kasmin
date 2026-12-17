# Formulare und Sicherheitsblatt

Kasmin hat frei einstellbare **Personenformulare**. Jede Bezeichnung und jeder Text wird einmal eingegeben, in der Sprache Ihrer Installation.
Mit den Standardinhalten werden zwei Formulare angelegt:

- **Sicherheitsblatt** – Notfallkontakte, Versicherung, Ernährung, Unverträglichkeiten, Allergien, dauerhafte Medikation (ein
  Freitext), besondere medizinische Bedürfnisse, Impfungen gegen Tetanus und FSME (ein [Jahr seit Geburt](#jahr-seit-geburt), „nein“
  oder „unbekannt“), Schwimmen, Einwilligungen zu Fotos (intern und Veröffentlichung getrennt) und *Sonstige wichtige Informationen,
  die Sie uns mitteilen möchten* (wird übernommen). Gilt **bis zum Alter von 15 Jahren** (*Höchstalter*, einstellbar) und muss **jedes Jahr
  bestätigt** werden.
- **Allgemeine Angaben** – T-Shirt-Größe und „Ich brauche neue T-Shirts“.

Mit der [Vorlage](../operations/installation.md#vorlagen) *Verein ohne Kinder* wird stattdessen das Formular **Notfallkontakt und
Gesundheit** angelegt: Versicherung, Ernährung, Unverträglichkeiten, Allergien, dauerhafte Medikation (ein Freitext), besondere
medizinische Bedürfnisse und sonstige wichtige Informationen, für Erwachsene, jedes Jahr zu bestätigen.

Paket 02c hat beide Formulare geändert; Installationen, deren Formular noch genau so ist wie installiert, bekommen die Änderung mit dem
Update (siehe [Update auf Paket 02c](#update-auf-paket-02c)).

## Für Kinder, für Erwachsene oder für alle

Jedes Personenformular sagt, für wen es ist (*Für*), und das entscheidet, wer es ausfüllt:

| Für | Gilt für | Ausgefüllt und bestätigt von |
|---|---|---|
| Kinder | Personen mit einer laufenden Erziehungsberechtigung | ihren Erziehungsberechtigten; das Kind selbst liest es nur |
| Erwachsene | Personen ohne laufende Erziehungsberechtigung | der Person selbst, im Portal |
| Alle (Voreinstellung) | beide | jeweils wie oben |
| Nur Mitglieder ausgewählter Gruppen (0.43) | Personen, die heute Mitglied mindestens einer der gewählten Gruppen sind | wie oben: für ein Kind die Erziehungsberechtigten, sonst die Person selbst |

*Mindestalter* und *Höchstalter* (beide einschließlich, seit N4) zählen zusätzlich: Das Sicherheitsblatt der Vorlage für Ferienlager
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

**Gilt nicht – oder nicht mehr nötig** (Paket 12b, 61B). Wo ein Formular nicht gilt, sagen Personenseite und API (`status_text`)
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

**Gilt nicht – oder nicht mehr nötig** (seit 0.50). Personenseite und API (`status_text`) unterscheiden die beiden Fälle:

| Die Person … | Angezeigter Status |
|---|---|
| war **nie** in einer der Gruppen des Formulars | *Gilt nicht* |
| war einmal in einer davon und hat sie verlassen (die Mitgliedschaft ist beendet) | *Nicht mehr nötig* |
| ist älter als das *Höchstalter* (und war einmal in den Gruppen) | *Nicht mehr nötig* |
| ist in einer der Gruppen | *Fehlt noch*, *Bitte bestätigen* oder *Bestätigt*, wie bei jedem Formular |

Im Beispiel oben sehen Ben und Sam *Gilt nicht*. Kim verlässt die Gruppe *Schwimmkurs Frühling* im Juni: Ab dann ist ihr Status
*Nicht mehr nötig*, und ihre Antworten bleiben im Verlauf.

Regelgruppen folgen jeder Änderung sofort (seit 0.50, siehe [Gruppen](groups.md#wann-regelgruppen-neu-berechnet-werden)): Ein
Kind, das neu zu den Regeln der Gruppe passt – z. B. weil sein Geburtsdatum korrigiert wird –, bekommt das Formular mit demselben
Speichern; ein Geburtstag zählt mit dem stündlichen Lauf. Eine Gruppe, für die ein Formular gilt, **lässt sich löschen**: Sie fällt
aus dem Formular weg, und ein Formular, dessen letzte Gruppe sie war, gilt dann für alle (siehe
[Gruppe löschen](groups.md#gruppe-löschen)). In der Definition eines Formulars (Export, `GET|PUT
/forms/{form}/definition`, MCP) stehen die Gruppen mit ihren **Namen** (`"applies_to": "groups", "groups": ["Schwimmkurs
Frühling"]`), weil IDs in jeder Installation andere sind; jede Gruppe muss in der Installation, die importiert, vorhanden sein.

## Formulare bearbeiten

Administratorinnen und Administratoren bearbeiten Formulare unter *Formulare*: Felder mit Typ (Text, langer Text, Auswahl, Mehrfachauswahl, Ja/Nein, Zahl,
Datum, Jahr oder nein/unbekannt, [Jahr seit Geburt](#jahr-seit-geburt) (nur Personenformulare), Telefon, E-Mail, „Keine oder Text“,
wiederholbare Gruppe, Person, Einwilligung und in Fragen einer Veranstaltung *Stammdatenfeld*), Bezeichnungen und **Hilfetexte (Tooltips)**,
Pflichtfeld, **Vertraulichkeit** (normal, Gesundheit, Ausweis-/Versicherungsnummer), Übernahme ins nächste
Jahr und Verwendung in Listen. Die Felder sind anfangs **eingeklappt**; ihr Titel zeigt Bezeichnung und Typ. Jede Änderung erzeugt
eine neue **Version des Formulars**; bestehende Antworten behalten ihre – die Version steht im Verlauf der Person, nicht im Editor.

„Keine“ ist eine echte Antwort und etwas anderes als „nicht beantwortet“.

- **Auswahlmöglichkeiten** haben einen Wert und einen Text, können „Andere“ mit Text erlauben und eine fertige Liste verwenden, z. B. die
  Krankenversicherungen in Österreich, Deutschland oder der Schweiz.
- **Zahlen und Datumsangaben** können einen kleinsten und größten Wert haben.
- **Nummer prüfen**: Textfelder können die Prüfziffer einer österreichischen, deutschen oder Schweizer Versicherungsnummer prüfen. Erweiterungen
  ergänzen weitere Formate und Listen in einem Service-Provider (`Formats::register()`, `ChoiceLists::register()`).
- **Person**: die erziehungsberechtigte Person des Kindes oder eine andere Person, auf Wunsch mit ihrer Versicherungsnummer. Eine Nummer, die schon
  bei einem Geschwisterkind angegeben wurde, wird eingesetzt (Geschwister haben dieselbe erziehungsberechtigte Person). Ist die gewählte
  Person nicht mehr erziehungsberechtigt (ein Wechsel, oder die andere erziehungsberechtigte Person nach dem Update auf 0.44), behält
  das Blatt sie als *andere Person* mit Name und Nummer.

- **Stammdatenfeld** (nur Fragen einer Veranstaltung): siehe [Fragen, die in Stammdatenfelder schreiben](#fragen-die-in-stammdatenfelder-schreiben).
- **Verwendung in Listen** *Medikation* (Paket 02c): Ein Textfeld mit dieser Verwendung ist eine Spalte der Liste *Medikation* – eine
  Zeile je Person mit ihrem Text. Wiederholbare Gruppen mit der Verwendung *Medizin* ergeben weiter eine Zeile je Medikament.

### Jahr seit Geburt

Der Typ **Jahr seit Geburt** (Paket 02c) fragt nach einem Jahr im Leben der Person, z. B. der letzten Impfung gegen Tetanus. Statt
einer freien Eingabe gibt es eine Auswahl:

- zuerst *unbekannt* und *nein*,
- dann jedes Jahr **von diesem Jahr zurück bis zum Geburtsjahr**, jeweils mit dem Alter, das die Person in diesem Jahr erreicht hat.

**Beispiel:** Vincent ist am 30. November 2007 geboren; 2026 bietet das Blatt seiner erziehungsberechtigten Person an:

```
  Tetanus-Impfung *
  ┌────────────────────────────────────────┐
  │ –                                      │
  │ unbekannt                              │
  │ Nein                                   │
  │ 2026 (Vincent war 19 Jahre alt)        │
  │ …                                      │
  │ 2010 (Vincent war 3 Jahre alt)         │   ← gespeichert: „2010“
  │ 2008 (Vincent war 1 Jahr alt)          │
  │ 2007 (Geburtsjahr von Vincent)         │
  └────────────────────────────────────────┘
```

- **Gespeichert** wird das Jahr als Text (`"2010"`) oder `"unknown"` / `"no"` – dieselben Werte wie beim älteren Typ *Jahr oder
  nein/unbekannt*; ein Feld kann also von diesem Typ auf den neuen wechseln, ohne dass sich Antworten ändern.
- **Angezeigt** mit dem Alter, wo die Person bekannt ist: Portal, Leseansicht eines Kindes, Personenseite, Zusammenfassung per E-Mail
  und Mappe der Veranstaltung zeigen „2010 (Vincent war 3 Jahre alt)“. Listen und Exporte zeigen das Jahr („2010“) bzw. „unbekannt“ / „Nein“.
- **Das Alter** ist das Jahr minus Geburtsjahr – das Alter, das die Person in diesem Jahr erreicht hat (Vincent wurde 2010 drei).
- **Geprüft:** ein Jahr vom Geburtsjahr bis heute, *unbekannt* oder *nein*. Ein Geburtsdatum in der Zukunft (ein Tippfehler) bietet
  trotzdem dieses Jahr an.
- **Geburtsdatum unbekannt:** Die Auswahl bietet die letzten 100 Jahre (bis 0.59: 30) ohne Alter an; die API nimmt jedes Jahr von 1900 bis heute an
  – siehe den Kasten unten.
- **Wo:** nur in Personenformularen (*Art: Person*), die die Person kennen; Fragen einer Veranstaltung können den Typ nicht verwenden
  (das Formular bietet ihn nicht an, `PUT /forms/{form}/definition` antwortet 422). In Definitionen und Antworten über REST und MCP
  heißt der Typ `year_since_birth`, der Wert ist ein Text wie `"2010"` (eine Zahl `2010` wird angenommen und als Text gespeichert),
  `"unknown"` oder `"no"` – immer diese englischen Wörter, auch in einer deutschen Installation (`"nein"` wird mit 422 abgelehnt).

> **⚠️ Absichtlich verschiedene Bereiche: Portal 100 Jahre, API ab 1900 (89A).** Hat die Person **kein Geburtsdatum**, bieten
> Portal und Verwaltung nur die **letzten 100 Jahre** an – eine längere Liste hilft niemandem, der ein Jahr von Hand auswählt.
> **REST-API und MCP** (und damit ein Import, der sie verwendet) nehmen **jedes Jahr von 1900 bis heute** an, weil aus einem
> anderen System übernommene Altdaten frühere Jahre enthalten können (z. B. eine 1921 vermerkte Tetanus-Impfung einer Person,
> deren Geburtsdatum nie eingetragen wurde). Ein solcher Wert wird gespeichert und überall angezeigt – auch im Portal, wo die
> Auswahl ihn dann als gewählten Eintrag zeigt, obwohl er älter als die Liste ist; erneutes Speichern behält ihn. Mit
> Geburtsdatum nehmen beide Wege dasselbe an: vom Geburtsjahr bis heute.
>
> | Geburtsdatum | Portal und Verwaltung bieten an | REST-API und MCP nehmen an |
> |---|---|---|
> | bekannt, z. B. 30.11.2007 | 2007 … dieses Jahr, *unbekannt*, *nein* | 2007 … dieses Jahr, `unknown`, `no` |
> | unbekannt, im Jahr 2027 | 1928 … 2027, *unbekannt*, *nein* | **1900** … 2027, `unknown`, `no` |
>
> Beispiel: Ein Import über die API schreibt `"1921"` für Robin (ohne Geburtsdatum) – angenommen. Robins erziehungsberechtigte
> Person sieht im Portal *1921* als gewählten Eintrag und kann ihn behalten oder ein Jahr der Liste wählen; 1921 neu von Hand
> einzutragen geht im Portal nicht.

Neue Installationen mit der Zeitzone Wien, Berlin oder Zürich bekommen die Versicherungen und das Nummernformat dieses Landes.
Ein Update ändert bestehende Formulare nicht; ändern Sie die Felder im Formular selbst, wenn Sie die neuen Typen möchten.

Sobald es Antworten gibt, können nur Personen mit Zugriff auf die **Sicherheitsblätter** vertrauliche Felder entfernen oder umbenennen, sie
weniger vertraulich machen oder das Sicherheitsblatt löschen. Das Recht für Formulare allein öffnet nie Gesundheitsdaten.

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

*Veranstaltungen → Formulare → Exportieren* speichert die Definition eines Formulars als JSON-Datei (ohne Antworten), *Importieren* liest sie ein. Die Datei
enthält einen internen Schlüssel des Formulars und jedes Felds, den Kasmin einmal aus dem Namen oder der Bezeichnung bildet und nie anzeigt;
IDs sind in jeder Installation andere, die Schlüssel bleiben gleich. Ein Formular, das aus demselben Formular exportiert wurde – oder, wenn es
keines gibt, das Formular mit demselben Namen –, bekommt eine neue Version; Felder werden über ihren Schlüssel zugeordnet, Felder, die nicht in
der Datei stehen, werden entfernt, Antworten bleiben. Dasselbe Format gilt für die API (`GET`/`PUT /api/v1/forms/{form}/definition`,
`{form}` = ID oder Name) und MCP (`get_form_definition`, `save_form_definition`). Die Mailvorlagen eines Formulars
(`mail_templates`) kommen wie in der Verwaltung nur aus den Gruppen *Formulare* und *Veranstaltung*; eine andere Vorlage (z. B.
eine Rechnungsvorlage) wird mit 422 abgelehnt (seit N7).

Formulare haben eindeutige Namen. Ein Feld behält seinen internen Schlüssel, wenn sich seine Bezeichnung ändert. Früher gegebene Antworten und
Platzhalter in Mailvorlagen funktionieren also weiter.

### Eine Bezeichnung nur einmal je Formular

In einem Formular kommt **jede Bezeichnung nur einmal** vor (0.34, R14): Zwei Felder *Allergien* ließen sich in Listen, im
Excel-Export, in der Zusammenfassung, in Mail-Platzhaltern und im Verlauf nicht unterscheiden. Bezeichnungen gelten ohne Rücksicht
auf Groß-/Kleinschreibung und Leerzeichen als gleich – *Allergien*, *allergien* und *Allergien* mit einem Leerzeichen am Ende sind dieselbe Bezeichnung. Der
Formular-Editor zeigt den Fehler bei den Feldern und speichert nichts; die API (`PUT /forms/{form}/definition`) und MCP
(`save_form_definition`) antworten mit 422 (Feld `fields`). Verschiedene Formulare dürfen natürlich dieselbe Bezeichnung verwenden.

Formulare früherer Versionen können eine Bezeichnung noch doppelt haben. Das Update auf 0.34 **benennt nichts um** – eine geänderte
Bezeichnung änderte, was Personen sehen und was Antworten bedeuten. Stattdessen erzeugt es die Systemmeldung *Formulare mit doppelten
Bezeichnungen* mit den Namen der Formulare, und der Systemstatus zeigt die Formulare und Bezeichnungen (*Bezeichnungen der
Formularfelder*, Warnung), bis je Paar eine Bezeichnung geändert ist; dann erledigt sich die Meldung von selbst.

```
 Formular „Sicherheitsblatt“    Update auf 0.34                  nach Ändern einer Bezeichnung
 ┌───────────────────┐          ┌──────────────────────────┐    ┌───────────────────────┐
 │ Allergien         │   ──▶    │ Systemmeldung            │ ─▶ │ Meldung erledigt      │
 │ ...               │          │ Systemstatus: Warnung    │    │ Status: keine Warnung │
 │ allergien         │          │ nichts umbenannt         │    └───────────────────────┘
 └───────────────────┘          └──────────────────────────┘
```

## Notfallkontakte

Die **erziehungsberechtigte Person ist immer der erste Notfallkontakt**. Sie wird automatisch mit ihren Telefonnummern und ihrer
E-Mail-Adresse übernommen (0.44: jedes Kind hat genau eine). Weitere Notfallkontakte (z. B. die andere erziehungsberechtigte Person,
Großeltern) haben Name, Beziehung, Telefonnummer und wahlweise eine E-Mail-Adresse und gehören der **Person**, für die sie eingetragen
sind – im Portal (durch die erziehungsberechtigte Person: ihre eigenen und die jedes Kindes) oder auf der Personenseite mit dem Recht
*Sicherheitsblätter und Gesundheitsdaten* (Ansehen zum Sehen, Bearbeiten zum Ändern), bis zu zehn –, und erscheinen auf ihrem eigenen
Sicherheitsblatt und auf dem jedes ihrer Kinder. Das Sicherheitsblatt eines Kindes zeigt seine erziehungsberechtigte Person, seine
eigenen Kontakte und die seiner erziehungsberechtigten Person, jeden Kontakt einmal (siehe
[Kinder und ihre erziehungsberechtigte Person](families.md#notfallkontakte)).

### Im Sicherheitsblatt (Paket 02c)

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
Formulars im Portal nennt es mit seiner **Nummer** (seit 0.34, R15), z. B. `/portal/children/01J…/forms/12`; Adressen mit dem
internen Namen früherer Versionen (`…/forms/safety_sheet`) werden nicht weitergeleitet – das Formular einfach im Portal neu öffnen.

Seit Paket 02c gibt es **keine Bestätigung mit einem Klick** mehr: Das Formular ist immer mit den bestehenden Angaben **vorausgefüllt**
und wird nach dem Durchsehen mit dem Knopf ganz unten bestätigt.

```
  bestehende Angaben?   Einleitung oben im Formular
  ───────────────────   ─────────────────────────────────────────────────────────────────────────────
  ja                    „Wir haben alle bestehenden Angaben vorausgefüllt – bitte kontrollieren und bestätigen.“
  nein                  „Bitte füllen Sie das Formular aus, prüfen Sie Ihre Angaben und bestätigen Sie sie ganz unten.“

  … Notfallkontakte … Fragen … Zusammenfassung per E-Mail (wie bisher) … [ Speichern und bestätigen ]
```

Jedes Speichern und jede Bestätigung ist eine neue Version mit Datum und Person; der Verlauf zeigt, welche Felder sich geändert haben.
Wird das vorausgefüllte Formular unverändert abgeschickt, gilt es als *unverändert bestätigt*. Eine Antwort auf eine Frage, die
inzwischen aus dem Formular entfernt wurde, zählt nicht als Änderung. Die **Zusammenfassung per E-Mail** lässt sich beim Abschicken
weiterhin wählen (siehe *Vertraulichkeit*).

Felder mit **Übernahme** sind in der nächsten Periode vorausgefüllt; ein Feld ohne *Übernahme* ist leer, sobald die Bestätigung fällig
ist. *Sonstige wichtige Informationen, die Sie uns mitteilen möchten* wird übernommen (vor Paket 02c hieß es *Sonstiges für dieses
Jahr* und wurde nicht übernommen).

Ob die neue Periode begonnen hat, richtet sich nach der **letzten bestätigten Version**. Eine Änderung ohne Bestätigung – auf der
Personenseite oder über REST/MCP – holt die Notiz des Vorjahres nicht zurück; ein Wert eines solchen Felds, der nach der letzten
Bestätigung geändert wurde, ist neu und bleibt vorausgefüllt:

```
  bestätigt 03/2026            geändert 04/2027, nicht bestätigt   vorausgefüllt 2027
  ───────────────────────      ──────────────────────────────      ─────────────────────────────────
  Notiz: „Gips am Arm“         Allergien: „Pollen“                 Allergien: „Pollen“, Notiz: leer
  Notiz: „Gips am Arm“         Notiz: „Angst im Dunkeln“           Notiz: „Angst im Dunkeln“
```

Dasselbe gilt für Hinweise *für dieses Jahr* von vor dem Update auf Paket 02c (siehe unten).

Eine Veranstaltung kann eine **neuere Bestätigung** verlangen (*Veranstaltungen → Sicherheitsblatt nicht älter als … Tage*): Ab dieser Zahl von Tagen
vor dem Beginn zählen früher bestätigte Blätter als nicht bestätigt.

## Update auf Paket 02c

Das Update ändert das Sicherheitsblatt – und das Formular *Notfallkontakt und Gesundheit* der Vorlage *Verein ohne Kinder* – **nur,
wenn es noch genau so ist wie installiert**: jedes Feld mit demselben Schlüssel, Typ, derselben Bezeichnung, demselben Hilfetext,
denselben Auswahlmöglichkeiten, derselben Vertraulichkeit, Verwendung in Listen, *Pflichtfeld* und *Übernahme*, in derselben
Reihenfolge, auf Deutsch oder Englisch und für jede Ländervariante der Versicherungsfragen. Eine einzige Änderung von Ihnen – eine
Bezeichnung, eine Auswahlmöglichkeit, ein Feld hinzugefügt, entfernt oder verschoben – und das Formular bleibt, wie es ist; ändern Sie
es dann selbst im Formular, wenn Sie die neuen Fragen möchten.
Einstellungen des Formulars selbst (Name, Beschreibung, Altersgrenze, Bestätigungszeitraum …) zählen nicht: Ein Formular, das im
Formular-Baukasten mit unveränderten Fragen noch einmal gespeichert wurde, wird trotzdem aktualisiert.

```
  vorher (wie installiert)                     nach dem Update
  ───────────────────────────────────────      ──────────────────────────────────────────────────────
  Schwere der Allergie (Auswahl)               entfernt; ein angegebener Schweregrad kommt zu den
                                               Allergien: „Wespen“ + „Notfallmedikament vorhanden“ →
                                               „Wespen
                                                Schwere der Allergie: Notfallmedikament vorhanden“
  Dauerhafte Medikation (Zeilen)               ein Freitext, Verwendung „Medikation“; Zeilen werden
    Asthmaspray | 2 Hübe | morgens | –         zu Textzeilen: „Asthmaspray, Dosis: 2 Hübe, Zeitpunkt: morgens“
  Tetanus / FSME (Jahr oder nein/unbekannt)    Jahr seit Geburt; die Antworten bleiben („2019“, „no“ …)
  Sonstiges für dieses Jahr (nicht             Sonstige wichtige Informationen, die Sie uns
  übernommen)                                  mitteilen möchten (wird übernommen)
```

- **Antworten bleiben.** Die letzten Antworten jeder Person werden an Ort und Stelle angepasst – dieselbe Version, dasselbe
  Bestätigungsdatum; ältere Versionen behalten die alte Form (Verlauf und Liste *Änderungen* können *Dauerhafte Medikation* im Vergleich
  mit einer Version von vor dem Update einmal als geändert zeigen).
- **Frühere Hinweise:** Ein Hinweis *für dieses Jahr*, der vor dem Update gegeben wurde, ist vorausgefüllt, solange seine Periode
  läuft, und danach nicht mehr – wie beim Ausfüllen versprochen. Neue Antworten werden übernommen.
- Das Formular bekommt eine neue **Version**. Läuft das Update noch einmal, ändert sich nichts mehr.

## Mails und Erinnerungen

Jedes Personenformular hat **Einstellungen** (seit N4, Abschnitt *Verhalten*) – beim Sicherheitsblatt sind alle an:

| Einstellung | Was sie bewirkt |
|---|---|
| *Enthält Gesundheitsdaten* | die Antworten stehen in den Listen des Sicherheitsteams; Änderungen gehen an die Benachrichtigung *Sicherheitsblätter* |
| *Für Veranstaltungen verlangen* | Liste *Fehlende Formulare*, Dashboard, Aufgabe im Portal |
| *Erinnerungen schicken* | Automation *Erinnerungen an Formulare* und Knopf *Erinnern*, mit der **Mailvorlage für Erinnerungen** des Formulars (leer = die allgemeine Vorlage, die das Formular mit `{{ form.title }}` nennt) |
| *Dankesmail nach dem Ausfüllen* | Mail an die erziehungsberechtigte Person nach der Bestätigung (leer = keine) |

So lässt sich ein zweites Formular – etwa ein Fahrrad-Check vor einer Radtour – wie das Sicherheitsblatt verlangen und erinnern.
Vertrauliche Felder bleiben mit und ohne *Enthält Gesundheitsdaten* verschlüsselt und geschützt.

Die Automation *Erinnerungen an Formulare* sendet zuerst die Bitte, das Formular auszufüllen – oder die jährliche Bestätigung, wenn
es nur bestätigt werden muss –, und danach Erinnerungen; je Familie und Formular eine Mail.

*Veranstaltungen → Listen → Fehlende Formulare* führt die Familien an (bei Erwachsenen mit der eigenen Telefonnummer); wählen Sie einige aus und senden Sie ihnen mit einem Klick eine Erinnerung –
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
