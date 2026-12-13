# Öffentliche Formulare und Portal – technische Details

Die kurzen Seiten für Anwenderinnen und Anwender sind [Öffentliche Formulare](../portal/public-forms.md) und
[Das Portal](../portal/overview.md). Diese Seite erklärt, wie die öffentlichen Formulare und das Portal Fehler, Pflichtfelder
und die Datenschutzerklärung zeigen, und warum (GUI-Review Dezember 2026, Befunde G2, G9, G12, G27, G33, G37, G38).

## Meldungen am Feld (G2)

Bisher zeigte ein öffentliches Formular alle Fehler in einem roten Kasten über dem Formular, mit den technischen Namen der
Felder („Das Feld **last name** ist ein Pflichtfeld.“, „Das Feld **privacy** muss akzeptiert werden.“) und ohne die Felder zu
markieren. „eva@x“ galt als E-Mail-Adresse. Jetzt:

```text
 abgesendet ──► Server prüft ──► Fehler? ──► Seite noch einmal, mit:
                                              · oben: „Bitte prüfen Sie die markierten Angaben.“ (role="alert")
                                              · unter jedem falschen Feld: seine Meldung  <p id="<feld>-error">
                                              · das Feld: aria-invalid="true", aria-describedby="<feld>-error", roter Rahmen
                                              · der Fokus auf dem ersten falschen Feld
```

| Was | Wie |
|---|---|
| Namen der Felder | die Namen, die das Formular zeigt: die eigenen Namen der festen Felder ([Feste Felder](fixed-person-fields.md)), *Straße*, *PLZ*, *Ort* und `public.attributes` in den Sprachdateien für die Häkchen (*Datenschutzerklärung*, *Bestätigung des Alters*). `App\Support\Events\PublicForms::attributes()` |
| Eigene Meldungen | `PublicForms::messages()`: eine ungültige E-Mail-Adresse, die Zustimmung zur Datenschutzerklärung und das Häkchen des Mindestalters sagen, was zu tun ist („Bitte bestätigen Sie, dass Sie die Datenschutzerklärung gelesen haben.“) |
| E-Mail-Adresse | Laravels Regel `email` und `App\Support\Input\EmailWithDomain`: eine Domain mit Punkt und einer Endung aus zwei oder mehr Buchstaben (auch mit Umlauten, z. B. `jürgen@müller.de`). Auch für die Registrierung und die öffentliche API, die dieselben Regeln verwenden |
| Meldungen über dem Formular | nur die, die zu keinem Feld gehören: die Prüfung gegen Spam (`pow`). Die Vorschau des Portals zeigt ihre eigene |
| Eingebettete Formulare (`?embed=1`) | die Meldungen kommen mit der Seite selbst (keine Sitzung im Frame); die Absätze unter den Feldern sind Includes (`public.field-error`), keine Komponenten, damit sie diese Meldungen sehen |

Eigene Fragen eines Formulars (`portal.forms.field`, auch im Portal) haben denselben Absatz unter der Frage und markieren ihr
Feld.

## Pflichtfelder (G9)

Ein Pflichtfeld hat den roten Stern der Verwaltung (`<x-required-mark />`, `aria-hidden`: Screenreader lesen das Attribut
`required` des Feldes). Über dem Formular: *Felder mit \* müssen ausgefüllt werden.* Die Adresse hat Sterne nur, wenn das
Formular sie verlangt; freiwillige Häkchen (Newsletter) haben keine.

## Prüfung beim Verlassen des Feldes (G12)

`<x-public-form-check />` (im Formular) prüft im Browser, wenn ein Feld verlassen wird und vor dem Absenden:

| Feld | Regel | Meldung |
|---|---|---|
| jedes Pflichtfeld und Pflicht-Häkchen | nicht leer / angehakt | *Bitte füllen Sie dieses Feld aus.* oder die Meldung des Häkchens (`data-required-message`) |
| E-Mail-Adresse | `EmailWithDomain::JS_PATTERN` – dieselbe Regel wie am Server | *Bitte geben Sie eine gültige E-Mail-Adresse an, z. B. name@example.org.* |
| Mobilnummer | Ziffern, Leerzeichen, `+ ( ) / . -`, höchstens 40 Zeichen – die Regel des Servers (`ContactDetails::MOBILE_PATTERN`) | die Meldung der Verwaltung |
| Datum | ein Datum, das der Browser lesen kann | *Bitte geben Sie ein gültiges Datum an.* |

- Ein Feld mit Meldung wird beim Tippen erneut geprüft; die Meldung verschwindet, sobald es stimmt.
- Absenden mit Fehlern stoppt in der Capture-Phase (bevor die Prüfung gegen Spam startet) und setzt den Fokus auf das erste
  falsche Feld.
- Das Skript schaltet die Blasen des Browsers aus (`noValidate`), die in der Sprache des Browsers, nur für das erste Feld und
  nur für ein paar Sekunden erscheinen. **Ohne JavaScript** bleiben die Blasen; die Formulare mit E-Mail-Feld brauchen
  JavaScript ohnehin für die Prüfung gegen Spam.
- Der Server prüft alles noch einmal: Das Skript spart nur einen Umweg.

## Alter und Anrede (G37)

```text
 Formular mit Geburtsdatum                          Formular ohne (Newsletter, Registrierung)
 ─────────────────────────                          ─────────────────────────────────────────
 Geburtsdatum unter dem Mindestalter                Häkchen „Ich bin mindestens 18 Jahre alt“ leer
   → unter dem Geburtsdatum:                          → unter dem Häkchen:
     „Dieses Formular ist für Personen ab 18            „Bitte bestätigen Sie, dass Sie mindestens
      Jahren. Bitte lassen Sie sich von Ihrer             18 Jahre alt sind.“
      erziehungsberechtigten Person anmelden.“
      + Link zum Portal
```

Bisher bekam auch ein leeres Häkchen den Text für Kinder – eine falsche Annahme bei einer erwachsenen Person, die es nur
vergessen hat. Auf diesen Seiten sprechen wir alle mit „Sie“ an, auch im Text für Kinder (bisher: „Bitte lass dich …“); das
„du“ der Richtlinien bleibt für die Seiten, die ein Kind nach dem Anmelden sieht.

## Datenschutzerklärung und Organisation (G38)

Bisher hatte das Häkchen *Ich habe die Datenschutzerklärung gelesen …* keinen Link: Man stimmte etwas zu, das man nicht lesen
konnte. Und weder das Portal noch die Formulare zeigten, wessen Seite es ist – nur das Kasmin-Logo.

| Was | Wo | Wie |
|---|---|---|
| Adresse der Datenschutzerklärung | *Administration → Organisation*, Einstellung `privacy_policy_url`; REST `PATCH /settings`, MCP `update_settings` (auch `clear`) | eine Adresse (`url`, höchstens 500 Zeichen). Kasmin schreibt keine Datenschutzerklärung: Sie ist eine Seite der Organisation (ihre Website), weil sie von der Organisation und dem Recht ihres Landes abhängt |
| Link beim Häkchen | jedes öffentliche Formular und die Registrierung (`public.privacy-consent`, `PublicForms::privacyConsentHtml()`) | das Wort *Datenschutzerklärung* ist der Link, `target="_blank"` mit `rel="noopener"`: Eingegebenes bleibt im Formular |
| Ohne Adresse | Systemstatus: **Warnung** *Datenschutzerklärung* mit Link zur Einstellung | der Text ohne Link wie bisher; das Formular funktioniert |
| Name der Organisation | der Kopf jeder Seite des Portals und der öffentlichen Formulare (`layouts.plain`), neben dem Kasmin-Logo | die Einstellung *Name* der Organisation; nicht während der Installation und des Upgrades (noch keine Datenbank), nicht solange der Name noch „Kasmin“ ist |
| Rechnungen im Portal | Startseite und Seite eines Kindes | der Link sagt *Rechnung R1 (PDF)*: Er öffnet ein PDF in einem neuen Tab |

### Das öffentliche Logo (247B)

Das Logo der Mails ist privat (in jede Mail eingebettet). Für den Kopf des Portals und der öffentlichen Formulare gibt es ein
eigenes Logo, entschieden in 247B: *Administration → Organisation → Öffentliches Logo*.

| Was | Wie |
|---|---|
| Wo es steht | im Kopf jeder Seite des Portals und der öffentlichen Formulare (`layouts.plain`), zwischen dem Kasmin-Logo und dem Namen der Organisation; neben dem Namen ist sein `alt` leer (Schmuck), ohne Namen ist es der Name |
| Nur echte Bilder | PNG, JPEG oder WebP, erkannt am **Inhalt** (finfo und ein Bild, das der Server lesen kann, `PublicLogo::imageType()`), höchstens 1 MB, mindestens 16 × 16 px. **Kein SVG**: Ein SVG kann Script enthalten. Das Upload-Feld geht durch die Prüfung der Uploads aus 0.65.2 (`Uploads::allowStored`, nur der eigene Ordner) |
| Speicher | die private Festplatte, Ordner `public-logo/`, ein zufälliger Name aus 32 Buchstaben und Ziffern mit der Endung des Typs; ein ersetztes oder entferntes Logo wird gelöscht |
| Öffentliche Adresse | `/logo/<Name>` (Route `public.logo`, ohne Anmeldung): nur Namen dieser Form in diesem Ordner, ausgeliefert mit seinem Bildtyp, `X-Content-Type-Options: nosniff` und einem Tag Cache |
| REST / MCP | `GET /settings` gibt `public_logo` als Adresse (oder `null`); `PATCH /settings` / `update_settings` nehmen `public_logo` als Base64 (auch als Data-URI) mit denselben Prüfungen, `null` (MCP: `clear`) entfernt es. Die Änderung steht im Audit-Log (`settings.public_logo`) |

## Die Startseite des Portals (G27)

```text
 ┌ Bitte erledigen ────────────────────────────────────┐   alle offenen Aufgaben, Dringendes zuerst:
 │ Sicherheitsblatt von Kim fehlt …        (fett)       │   · Formulare für Veranstaltungen, solange angemeldet
 │ Allgemeine Angaben von Kim fehlt …                   │   · seit N9a auch die anderen Formulare jedes Kindes
 │ Rechnung R1 (50,00 €) bis 15.01.2027 bezahlen        │     und der erwachsenen Person, immer (z. B. „Allgemeine Angaben“)
 └──────────────────────────────────────────────────────┘   · Rechnungen, fehlende Telefonnummern, die Adresse
 ┌ Kim Ash                         Details → ┐
 │ Sicherheitsblatt: Bestätigt                 │  die Karte ist ein Link und sagt es; unter dem Namen
 │ Allgemeine Angaben: Fehlt noch              │  jedes andere fehlende Formular des Kindes
 └─────────────────────────────────────────────┘
 Meine Daten · Eigene Anmeldungen (Erwachsene) · Auslagen …
```

- **Eigene Anmeldungen (Erwachsene)**: die eigene Seite einer erziehungsberechtigten Person (ihre Anmeldungen und Formulare).
  Mit Kindern heißt der Link so und steht nur da, wenn es dort etwas gibt: eigene Anmeldungen, für Erwachsene offene
  Veranstaltungen (`registered_by` *self*) oder eigene Formulare, die für die Person gelten. Ohne Kinder bleibt er *Meine
  Anmeldungen* und steht immer da.
- `App\Support\People\Tasks` baut die Liste; `PortalController::childForms()` die Zeilen der Karten.

## Klickflächen am Handy (G33)

| Bedienelement | Bisher | Jetzt |
|---|---|---|
| Häkchen und Auswahlknöpfe | 13 × 13 px | 20 × 20 px, die ganze Zeile (die Beschriftung) 44 px hoch und antippbar |
| alleinstehende Links (Profil, Notfallkontakte, Mails, Hilfe, Abmelden) | 16–20 px hoch | `inline-flex min-h-11 items-center`: 44 px |
| Rechnung in der Liste der Startseite | die Nummer (19 × 16 px) | die ganze Zeile; die *Zahlungsdaten* liegen darüber |
| Rechnung auf der Seite eines Kindes | die Nummer | die ganze Zeile, 44 px |
| Knöpfe | 48 px (py-3) | unverändert |
| aufklappbare Abschnitte (`<details>`) | 16 px | 44 px |

Die Regeln stehen in `resources/css/app.css` (Ebene `base`) und gelten so für jede Seite des Portals und der öffentlichen
Formulare; die Verwaltung (Filament) folgt in N9c.

## Grenzen

- Die Prüfung im Browser kennt die eigenen Fragen eines Formulars (Auswahl, Zahlen) nicht: Sie prüft der Server, und ihre
  Meldung steht nach dem Absenden unter der Frage.
- Die Meldungen von Laravel für andere Regeln (z. B. „darf höchstens 120 Zeichen haben“) bleiben allgemein; die Felder begrenzen
  die Länge schon beim Tippen (`maxlength`).
