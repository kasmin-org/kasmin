# Einstellungen von Formularen – technische Details

Kein Formular von Kasmin ist wegen seines internen Schlüssels besonders. Was das Sicherheitsblatt kann – Listen
des Sicherheitsteams, Erinnerungen, das Dashboard, die Dankesmail –, sind **Einstellungen jedes
Personenformulars**. Diese Seite erklärt die Einstellungen, wo jede wirkt, und die Grenzen. Die
Kurzfassung für die tägliche Arbeit steht auf der Seite [Formulare und Sicherheitsblatt](../admin/forms.md).

## Warum Einstellungen statt eines festen Sicherheitsblatts

Die Erinnerungs-Automation, die Liste *Fehlende Formulare*, das Dashboard, die Benachrichtigung *Gesundheitsdaten*, die
Listen des Sicherheitsteams, die Aufgaben im Portal und die Dankesmail fragen alle nach einer Einstellung des Formulars, nie
nach einem bestimmten Formular. So kann ein Verein ein zweites Formular mit Erinnerungen haben – etwa einen Fahrrad-Check vor
einer Radtour – oder sein Blatt anders nennen; beim Sicherheitsblatt sind einfach alle diese Einstellungen an.

## Die Einstellungen und wo sie wirken

| Einstellung | Wo sie wirkt |
|---|---|
| **Enthält Gesundheitsdaten** | die Antworten sieht in der Verwaltung nur, wer Gesundheitsdaten sehen darf: Seite der Person, Mappe der Veranstaltung, Liste *Änderungen*; in eine [eigene Liste](../admin/lists.md#eigene-listen), die nicht vertraulich ist, nimmt sie nur so eine Person auf; eine Änderung geht an das Thema *Gesundheitsdaten* (sonst *Geänderte Angaben*); ein Kind mit eigenem Login sieht das Formular erst, wenn es ausgefüllt ist; die Liste *Antworten* zeigt die anderen Formulare |
| **Für Veranstaltungen verlangen** | Liste *Fehlende Formulare*, Dashboard-Kasten *Formulare für Veranstaltungen*, Aufgabe im Portal, die Frist *… Tage vor der Veranstaltung neu bestätigen* einer Veranstaltung |
| **Erinnerungen schicken** | die Automation *Erinnerungen an Formulare* und der Knopf *Erinnern* der Liste *Fehlende Formulare* |
| **Mailvorlagen** | erste Aufforderung, jährliche Bestätigung, Erinnerung, Dankesmail (siehe unten) |
| **Mindest- / Höchstalter** | der Status des Formulars: jünger oder älter → *gilt nicht* / *nicht mehr nötig* |
| **Notfallkontakte oben anzeigen** | unverändert: die Kontakte im Formular und auf der Personenseite |

Die Vertraulichkeit hängt **nicht** an *Enthält Gesundheitsdaten*: Jedes Feld behält seine eigene Vertraulichkeit (*Gesundheit*,
*Identität*), wird verschlüsselt gespeichert und nur Personen mit dem Recht *Gesundheitsdaten* gezeigt –
in jedem Formular, mit oder ohne Einstellung. Die Einstellung auszuschalten, sobald es Antworten gibt, braucht dieses Recht
ebenfalls (REST und MCP: Scope `health:write`); ein Formular aus den Listen des Sicherheitsteams zu nehmen, öffnet also nie etwas.

```text
  Formular ──► Enthält Gesundheitsdaten ──► Listen des Sicherheitsteams, Benachrichtigung „Gesundheitsdaten“, Kind sieht es erst ausgefüllt
           ──► Für Veranstaltungen verlangen ─► „Fehlende Formulare“, Dashboard, Aufgabe im Portal, Bestätigungsfrist der Veranstaltung
           ──► Erinnerungen schicken ────────► Automation „Erinnerungen an Formulare“, Knopf „Erinnern“
                                                └─► Vorlage des Formulars, sonst die allgemeine Vorlage
```

## Mailvorlagen und Platzhalter

Die Kategorie *Sicherheitsblatt* der Mailvorlagen heißt jetzt **Formulare**; die Vorlagen selbst behalten ihre Texte. Vier
allgemeine Standardvorlagen nennen das Formular über einen Platzhalter:

| Vorlage | Schlüssel | Wofür |
|---|---|---|
| Formular ausfüllen | `form_request` | erste Mail einer Erinnerungsreihe, wenn etwas fehlt |
| Formular jährlich bestätigen | `form_confirm` | erste Mail, wenn alle Formulare der Familie nur zu bestätigen sind |
| Erinnerung Formular | `form_reminder` | jede weitere Mail; der Knopf *Erinnern* |
| Danke für ein Formular | `form_thanks` | nur, wenn beim Formular gewählt |

Ein Formular nimmt seine eigene Vorlage, wenn eine gewählt ist, sonst die allgemeine. Eine Aufforderung oder Bestätigung ohne
aktive Vorlage wird zur Erinnerung; ohne Erinnerungsvorlage geht keine Mail. Die Platzhalter der Gruppe **Formulare**:

| Platzhalter | Wert | Beispiel |
|---|---|---|
| `{{ form.title }}` | Name des Formulars | Sicherheitsblatt |
| `{{ form.link }}` | das Formular im Portal (erstes Kind der Mail oder die empfangende Person; Anmeldung nötig) | `https://…/portal/children/01J…/forms/12` |
| `{{ form.due }}` | Beginn der Veranstaltung, um die es geht; leer ohne Veranstaltung | 10.04.2027 |

Vertrauliche Antworten stehen nie in einer Mail; die Platzhalter tragen nur den Namen, die Adresse und ein Datum.

## Alter

*Mindestalter* und *Höchstalter* zählen beide mit: Ein Formular für 8 bis 12 gilt ab dem achten Geburtstag bis zum Tag vor dem
dreizehnten. Ohne Geburtsdatum gilt das Formular (lieber einmal zu oft fragen).

Wer jünger als das Mindestalter ist und nie geantwortet hat, sieht *Gilt nicht*; wer älter als das Höchstalter ist, *Nicht mehr
nötig*. Auf der Personenseite der Verwaltung stehen nur Formulare, die gelten; Antworten zu einem Formular, das nicht mehr gilt,
stehen unter **Frühere Formulare** (eingeklappt).

## REST und MCP

Die Formulardefinition (`GET/PUT /api/v1/forms/{form}/definition`, MCP `get_form_definition` / `save_form_definition`) enthält
`min_age`, `max_age`, `health_data`, `send_reminders`, `track_missing` und `mail_templates`
(`{"request": "safety_sheet_request", "confirm": …, "reminder": …, "thanks": …}`, interne Schlüssel; `null` = allgemeine Vorlage).
Die Liste der Formulare
(`GET /api/v1/forms`) zeigt die Alter und die drei Einstellungen. Die Automation behält ihren Aktionsschlüssel
`safety_sheet_reminder`; ohne `config.form` erinnert sie an jedes Formular mit *Erinnerungen schicken*, mit `config.form` nur an
dieses – und nur, solange es *Erinnerungen schicken* hat: Ausschalten der Einstellung beendet seine Erinnerungen in beiden Fällen.

## Grenzen

- Eine Mail je Familie **und Formular**: Fehlen zwei Formulare, bekommt eine Familie zwei Mails – auch über den Knopf
  *Erinnern*, selbst wenn beide Formulare dieselbe Vorlage verwenden (z. B. die allgemeine *Erinnerung Formular*). Die Pause
  von 12 Stunden zählt nur Mails früherer Klicks:

  ```text
  10:00  Erinnern ──► „Fahrradcheck“ (form_reminder) ✓   „Fotoeinwilligung“ (form_reminder) ✓
  14:00  Erinnern ──► beide übersprungen (Pause: Mail mit dieser Vorlage innerhalb von 12 Stunden)
  ```

- `{{ form.due }}` ist der Beginn der Veranstaltung; eine eigene Frist je Formular gibt es nicht.
- Das Dashboard zählt die nächsten vier Veranstaltungen innerhalb von 120 Tagen, je Formular.
