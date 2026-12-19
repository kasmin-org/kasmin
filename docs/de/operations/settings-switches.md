# Einstellungen und Schalter

> English version: [docs/operations/settings-switches.md](../../operations/settings-switches.md).

Jede Einstellungsseite der Verwaltung folgt einer Regel. Diese Seite erklärt sie, warum sie so ist, und ihre
Grenzen. Die Kurzfassung für Anwender:innen steht bei den Einstellungen selbst ([Buchhaltung](../admin/accounting.md#accounting-settings)).

## Die Regel

| Element | Verhalten |
|---|---|
| **Schalter** | wirkt sofort: umgelegt ist er gespeichert; rechts oben etwa 5 Sekunden *Gespeichert* mit *Rückgängig* |
| Schalter **mit Folgen** | ein Dialog nennt zuerst die Folgen; der Schalter bleibt stehen, bis der Dialog bestätigt ist; *Abbrechen* lässt ihn, wie er war |
| **Abhängiger** Schalter | gesperrt, solange der Schalter, von dem er abhängt, aus ist, mit dem Hinweis, was zuerst einzuschalten ist (z. B. *Auf anderen öffentlichen Formularen nach dem Newsletter fragen* braucht *Newsletter verwenden*) |
| **Gesperrter** Schalter | blass und grau; wo ein Schalter nicht wirken kann, zeigt er *aus* und sagt, was stattdessen zu tun ist (automatische Updates in Docker: *In Docker nicht verfügbar – aktualisieren Sie das Container-Image*) |
| Schalter **mit Wert** | Einschalten öffnet einen Dialog mit dem Wert, vorbelegt mit einem Vorschlag; Schalter und Wert werden zusammen gespeichert; eingeschaltet stehen Wert und *ändern* daneben; Ausschalten fragt kurz nach |
| **Formular** (Text, Auswahl, Kontrollkästchen) | *Speichern* je Abschnitt (Enter in einem Feld speichert alle Abschnitte); rechts oben *Gespeichert*, ohne *Rückgängig*; Verlassen mit ungespeicherten Änderungen fragt *Änderungen verwerfen?* |
| **Schwebendes Speichern** | sobald ein Formular oder eine Einstellungsseite Ungespeichertes enthält, erscheint rechts unten *Ungespeicherte Änderungen* mit *Speichern* und wandert beim Scrollen mit; es sendet das Formular wie sein eigenes *Speichern* (Einstellungsseiten: alle Abschnitte) und verschwindet, sobald alles gespeichert ist |
| Spalte **Aktiv** in einer Liste | ein Schalter: ein Klick, sofort gespeichert, *Gespeichert* mit *Rückgängig*; nur mit dem Recht, den Eintrag zu bearbeiten |
| Fehler | bleibt rechts oben stehen, bis er geschlossen wird; der Grund ist derselbe wie bei der REST-API |

Hinweise stehen in einem Bereich mit `role="status"`: Screenreader sagen *Gespeichert* und Fehler an. Alle Dialoge lassen
sich mit der Tastatur öffnen und schließen; der Fokus geht in den Dialog und zurück zum Schalter.

Das schwebende *Speichern* steht auf jeder Seite, die einen Eintrag anlegt oder bearbeitet, und auf jeder
Einstellungsseite – nicht in Listen, deren Dialoge eigene Knöpfe haben, und nicht für Schalter, die sofort gespeichert werden:
die Felder der Schalter lässt seine Prüfung aus (`instantSwitchKeys` der Seite), es erscheint also nie für einen Schalter, auch
nicht, während ein Dialog zuerst fragt. Es prüft wie die Warnung vor dem Verlassen der Seite (die Daten des Formulars gegen den Hash des Gespeicherten) und schaut etwa
zweimal je Sekunde nach. Es ist ein normaler Knopf in der Tab-Reihenfolge nach dem Formular, mit sichtbarem Fokus; ein
Screenreader hört einmal *Ungespeicherte Änderungen*, wenn es erscheint (eigener Bereich mit `role="status"`). Während des
Speicherns ist es gesperrt, wie der Knopf des Formulars. Verschwindet es nach dem Speichern, während
es den Fokus hatte, geht der Fokus auf die Überschrift der Seite.

```text
 Schalter umlegen ──► Folgen? ──ja──► Dialog ──Abbrechen──► springt zurück
        │                │              └──Ein-/Ausschalten──┐
        │               nein                                 ▼
        └─ mit Wert? ──ja──► Dialog mit Vorschlag ──► Dienst (Prüfungen, Protokoll)
                                                       │            │
                                                   abgelehnt    gespeichert
                                                       │            │
                                          Fehler bleibt,     „Gespeichert“ + „Rückgängig“ (5 s)
                                          Schalter zurück    Menü neu, wenn Teile erscheinen/verschwinden
```

## Welche Einstellungen Schalter sind

| Seite | Schalter, die sofort wirken | Schalter mit Wert |
|---|---|---|
| Finanzen → Einstellungen → Buchhaltung | Buchhaltung verwenden (fragt), Kostenstellen verwenden (Einrichtung beim Einschalten, fragt beim Ausschalten), Fonds verwenden, Budgets verwenden, Auslagen verwenden, Anlagen und Abgrenzungen (fragt beim Einschalten), Kontonummern, Vier-Augen-Prinzip (fragt beim Ausschalten) | Belegdateien löschen nach (Jahre, Vorschlag 7), IBAN-Kopien löschen nach (Tage, Vorschlag 60) |
| Administration → Globale Einstellungen | Kinder und Erziehungsberechtigte verwenden (fragt), Briefe per Post (aus: fragt), automatische Updates | Betrieb hinter einem Proxy (Art und Adressen) |
| Finanzen → Einstellungen → Rechnungen | bezahlte Rechnung anhängen | eigene Nummern pro Jahr (Nummernformat, Vorschlag `{year}-…`) |
| Kommunikation → Newsletter | auf öffentlichen Formularen fragen | Newsletter (Anmeldeformular) |
| Kommunikation → Mail | – | Mail-Testmodus (Adresse) |

Listen mit der Spalte *Aktiv* als Schalter: Formulare, öffentliche Formulare (fragt vor dem Ausschalten eines Formulars
mit offenen Einsendungen: noch nicht bestätigte Links oder wartend auf Freigabe), Automationen, Webhooks,
Organisationen, eigene Felder von Personen (auch *Pflichtfeld*; nie bei automatischen Nummern). Bewusst keine Schalter:
API-Tokens (Gesundheitsdaten), Rollen (Administration), Einwilligungen, Mitgliedsarten (Beitrag), Mailvorlagen
(Standard), Kostenstellen (berechnet), Teilnahmen (Platz reserviert), Mails (bearbeitet) – dort hat ein Klick Folgen, die
das Formular braucht.

In Formularen (Anlegen und Bearbeiten) gibt es keine Schalter mehr, nur Kontrollkästchen – sie werden mit dem Formular
gespeichert.

## Rückgängig

*Rückgängig* schickt nur ein zufälliges Kennzeichen; was rückgängig gemacht wird, liegt fünf Minuten lang auf dem Server
in der Sitzung, einmal, für die Seite, die die Änderung gemacht hat. Es geht durch dieselben Prüfungen wie ein Schalter von
Hand: Rückgängig erlaubt nie mehr (Beispiel: die Buchhaltung wieder ausschalten, nachdem gebucht wurde, wird mit dem Grund
abgelehnt). Eine Aufbewahrungsfrist, durch die der Nachtlauf mehr löschen würde, braucht wieder den eingetippten Satz –
das Rückgängigmachen einer solchen Änderung wird abgelehnt; dafür den Dialog verwenden. Die Meldung sagt genau das:
*Rückgängig ist hier nicht möglich: Mit dem früheren Zeitraum würde der Nachtlauf 2 Belegdateien und keine IBAN-Kopien
löschen. Das braucht Ihre Bestätigung – schalten Sie den Schalter von Hand um und tippen Sie im Dialog den angezeigten Satz
ein.*

## Rechte

Jeder Schalter wird bei jedem Klick auf dem Server neu geprüft (die Seite, der Eintrag, die Regel des Dienstes).
*Kostenstellen verwenden*, *Fonds verwenden*, *Budgets verwenden*, *Auslagen verwenden* und *Anlagen und Abgrenzungen* gehören zu den Buchhaltungs-Einstellungen: Wer sie
bearbeiten darf (*Finanzen – bearbeiten*), schaltet sie – in der Verwaltung, über REST (`finance:write` oder
`settings:write`, auch `POST /accounting/cost-centers/switch-on`) und über MCP. Vorher lagen sie in den globalen
Einstellungen (Administration).

Ein Feld eines Abschnitts wird gegen den Schalter **wie gespeichert** geprüft, nicht wie ihn der Browser zeigt: Solange
*eigene Nummern pro Jahr* an ist, wird ein Nummernformat ohne `{year}` abgelehnt (Beispiel: `R-{number}` → Fehler;
`{year}-R-{number}` → gespeichert). Die Spalte *Aktiv* der Webhooks schalten nur Administrator:innen, wie die Seite.

## Ausgeschaltete Teile sind weg

| Ausschalten | Verwaltung (Menü und Adresse) | REST / MCP |
|---|---|---|
| Buchhaltung verwenden | Seiten der Buchhaltung 403 | 409 |
| Kostenstellen verwenden | *Kostenstellen* 403 | `/accounting/cost-centers…` 409 (Einschalten bleibt offen) |
| Fonds verwenden | *Fonds* 403 | `/accounting/funds…` 409 |
| Budgets verwenden | Budgetbericht und Dialoge weg | Budget-Endpunkte 409 |
| Auslagen verwenden | *Auslagen* 403, nicht im Portal | `/expense-claims…` 409 |
| Anlagen und Abgrenzungen | *Anlagen*, *Anzahlungen* 403, kein Bericht der Anlagen | `/accounting/assets…`, `/accounting/deferrals…` 409 |
| Briefe per Post verwenden | *Zu drucken*, Etiketten, *per Post* nicht da | Druckstapel und Etiketten 409, `postal_mail` und `by_post` 422 |
| Kinder und Erziehungsberechtigte verwenden | Erziehungsberechtigte und Kinder nicht angeboten | Verknüpfen einer erziehungsberechtigten Person 422 |
| Newsletter | keine Aussendung als Newsletter | 422 |

Ein Schalter, durch den Seiten erscheinen oder verschwinden, lädt die Seite neu, damit das Menü sofort stimmt.

**Alle auf einen Blick:** *Administration → Globale Einstellungen* hat die Schalter für alle und darunter, unter *Weitere Funktionen*, jede
Funktion, die auf einer anderen Seite geschaltet wird, mit ihrem Stand und einem Link zum Schalter.

## Grenzen

- Die Warnung bei ungespeicherten Änderungen ist die Frage des Browsers; ihren Wortlaut kann Kasmin nicht bestimmen.
- *Rückgängig* gibt es nur, solange der Hinweis zu sehen ist (etwa 5 Sekunden; mit der Maus darüber bleibt er stehen).
