# Formulare und Sicherheitsblatt

Kasmin hat frei einstellbare **Personenformulare**. Jede Bezeichnung und jeder Text wird einmal eingegeben, in der Sprache Ihrer Installation.
Mit den Standardinhalten werden zwei Formulare angelegt:

- **Sicherheitsblatt** – Versicherung, Ernährung, Unverträglichkeiten, Allergien (mit Schweregrad), Dauermedikamente (Name, Dosis,
  Zeitpunkt, wer sie gibt), besondere medizinische Bedürfnisse, Impfungen (Jahr / nein / unbekannt), Schwimmen, Einwilligungen zu Fotos
  (intern und Veröffentlichung getrennt), Hinweise für dieses Jahr. Gilt **bis zum Alter von 16 Jahren** (einstellbar) und
  muss **jedes Jahr bestätigt** werden.
- **Allgemeine Angaben** – T-Shirt-Größe und „Ich brauche neue T-Shirts“.

Mit der [Vorlage](installation.md#vorlagen) *Verein ohne Kinder* wird stattdessen das Formular **Notfallkontakt und
Gesundheit** angelegt: Versicherung, Ernährung, Unverträglichkeiten, Allergien, Dauermedikamente, besondere medizinische
Bedürfnisse und Hinweise, für Erwachsene, jedes Jahr zu bestätigen.

## Für Kinder, für Erwachsene oder für alle

Jedes Personenformular sagt, für wen es ist (*Für*), und das entscheidet, wer es ausfüllt:

| Für | Gilt für | Ausgefüllt und bestätigt von |
|---|---|---|
| Kinder | Personen mit einer laufenden Erziehungsberechtigung | ihren Erziehungsberechtigten; das Kind selbst liest es nur |
| Erwachsene | Personen ohne laufende Erziehungsberechtigung | der Person selbst, im Portal |
| Alle (Voreinstellung) | beide | jeweils wie oben |
| Nur Mitglieder ausgewählter Gruppen (0.43) | Personen, die heute Mitglied mindestens einer der gewählten Gruppen sind | wie oben: für ein Kind die Erziehungsberechtigten, sonst die Person selbst |

*Gilt bis zum Alter* zählt zusätzlich: Das Sicherheitsblatt der Vorlage für Lager ist für alle **bis 16** und gilt damit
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

**Erwachsene füllen ihre Formulare selbst aus** – auch das Sicherheitsblatt – im Portal unter *Meine Anmeldungen*
(ihrer eigenen Seite mit ihren Formularen), sehen die Werte des Vorjahres vorausgefüllt, bestätigen sie einmal im Jahr mit einem
Klick und pflegen ihre **Notfallkontakte** unter *Notfallkontakte* (das Formular verlinkt dorthin). Die Startseite des
Portals erinnert an ein fehlendes oder abgelaufenes Blatt vor einer Veranstaltung, für die die Person angemeldet ist, und
die Automation *Erinnerungen Sicherheitsblatt* schreibt an die Person selbst. Versionen, Verschlüsselung, Rechte und
Protokoll sind dieselben wie bei Kindern.

**Beispiel:** Ein Lager möchte, dass auch das Team (Erwachsene) ein Sicherheitsblatt ausfüllt. Stellen Sie das
Sicherheitsblatt auf *Für: alle* und leeren Sie *Gilt bis zum Alter*. Ab dann sehen die 40 Betreuerinnen und Betreuer das
Blatt im Portal; Küchen- und Gesundheitsliste des Lagers zeigen Kinder und Team in einer Liste. Ein Verein ohne Kinder
verwendet *Für: Erwachsene*.

### Nur für Mitglieder bestimmter Gruppen

*Für: Nur Mitglieder ausgewählter Gruppen* mit einer oder mehreren **Gruppen** – von Hand gepflegte Gruppen und Regelgruppen
gleichermaßen – macht ein Formular zu einem Formular nur für diese Personen. Alle anderen sehen nichts davon: keine Aufgabe im
Portal, keine Erinnerung, auf der Personenseite und in der API der Status *gilt nicht*. Wer ausfüllt, entscheidet sich wie
immer: für ein Kind die erziehungsberechtigte Person, sonst die Person selbst. *Gilt bis zum Alter* zählt zusätzlich. Wer nur Mitglied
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

Regelgruppen werden stündlich neu berechnet: Ein Kind, das zu den Regeln der Gruppe passt, bekommt das Formular mit der
nächsten Berechnung (oder sofort mit *Neu berechnen* auf der Seite der Gruppe). Eine Gruppe, für die ein Formular gilt, **lässt
sich nicht löschen** – zuerst aus dem Formular nehmen. In der Definition eines Formulars (Export, `GET|PUT
/forms/{form}/definition`, MCP) stehen die Gruppen mit ihren **Namen** (`"applies_to": "groups", "groups": ["Schwimmkurs
Frühling"]`), weil IDs in jeder Installation andere sind; jede Gruppe muss in der Installation, die importiert, vorhanden sein.

## Formulare bearbeiten

Administratorinnen und Administratoren bearbeiten Formulare unter *Formulare*: Felder mit Typ (Text, langer Text, Auswahl, Mehrfachauswahl, Ja/Nein, Zahl,
Datum, Jahr oder nein/unbekannt, Telefon, E-Mail, „Keine oder Text“, wiederholbare Gruppe, Person, Einwilligung und in Fragen einer
Veranstaltung *Stammdatenfeld*), Bezeichnungen und **Hilfetexte (Tooltips)**,
Pflichtfeld, **Vertraulichkeit** (normal, Gesundheit, Ausweis-/Versicherungsnummer), Übernahme ins nächste
Jahr und Verwendung in Listen. Jede Änderung erzeugt eine neue **Version des Formulars**; bestehende Antworten behalten ihre.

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
`{form}` = ID oder Name) und MCP (`get_form_definition`, `save_form_definition`).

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

## Bestätigung und Verlauf

Erziehungsberechtigte füllen das Formular im Portal aus, Erwachsene ihr eigenes (siehe oben); die Werte des Vorjahres sind schon eingetragen. Die Adresse eines
Formulars im Portal nennt es mit seiner **Nummer** (seit 0.34, R15), z. B. `/portal/children/01J…/forms/12`; Adressen mit dem
internen Namen früherer Versionen (`…/forms/safety_sheet`) werden nicht weitergeleitet – das Formular einfach im Portal neu öffnen. Ist die Bestätigung fällig,
können sie alles unverändert mit einem Klick bestätigen. Jedes Speichern und jede Bestätigung ist eine neue Version mit Datum und
Person; der Verlauf zeigt, welche Felder sich geändert haben.

Eine Veranstaltung kann eine **neuere Bestätigung** verlangen (*Veranstaltungen → Sicherheitsblatt nicht älter als … Tage*): Ab dieser Zahl von Tagen
vor dem Beginn zählen früher bestätigte Blätter als nicht bestätigt.

## Mails und Erinnerungen

Die Automatisierung *Erinnerungen Sicherheitsblatt* sendet zuerst die Bitte, das Blatt auszufüllen – oder die jährliche Bestätigung, wenn es
nur bestätigt werden muss –, und danach Erinnerungen. Nach der Bestätigung bekommt die erziehungsberechtigte Person eine Dankesmail; schalten Sie die
Mailvorlage aus, wenn Sie das nicht möchten. Bestehende Installationen bekommen die zwei neuen Vorlagen mit dem Update.

*Veranstaltungen → Listen → Fehlende Sicherheitsblätter* führt die Familien an (bei Erwachsenen mit der eigenen Telefonnummer); wählen Sie einige aus und senden Sie ihnen mit einem Klick eine Erinnerung –
jede Empfängerin und jeder Empfänger bekommt eine Mail mit den eigenen Kindern (braucht das Recht, Veranstaltungen oder
Sicherheitsblätter zu bearbeiten; niemand wird innerhalb von 12 Stunden zweimal erinnert).

Webhook `form.confirmed`: Formular, Person und Zeit, nie Werte oder Feldnamen.

## Vertraulichkeit

- Werte werden in der Datenbank **verschlüsselt**.
- Felder zu Gesundheit und Ausweis sind **vertraulich**: Sie erscheinen nie in Mails, Benachrichtigungen oder im Audit-Protokoll (das Protokoll
  hält fest, *welche* Felder sich geändert haben, nie die Werte). Die einzige Ausnahme: Eine erziehungsberechtigte Person kann **sich selbst** nach der Bestätigung
  eine Zusammenfassung senden, ohne Versicherungs- und Ausweisnummern (Voreinstellung: keine Zusammenfassung). Die Datei wird beim Senden der Mail
  erzeugt und nicht mit der Mail gespeichert; sie kann 48 Stunden lang gesendet werden.
- In der Verwaltung sehen nur die **Rolle Sicherheitsdaten** und **Administratorinnen und Administratoren** die Sicherheitsdaten; jede Ansicht wird protokolliert.
- Kinder mit eigenem Zugang sehen ihr Sicherheitsblatt, können es aber nicht ändern; Erwachsene füllen ihr eigenes aus.
