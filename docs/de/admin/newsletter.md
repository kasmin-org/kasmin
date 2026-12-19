# Newsletter

*Kommunikation → Newsletter*. Der Newsletter ist eine Aussendung an alle, die sich dafür **eingetragen** haben – Personen von
außen, Mitglieder, Erziehungsberechtigte und Teilnehmende gleichermaßen. Er geht **nur** an Eingetragene, und alle können sich an mehreren Stellen
ein- und austragen.

## Einschalten

*Kommunikation → Newsletter* (Personen mit *Einstellungen: Bearbeiten*):

| Einstellung | Bedeutung |
|---|---|
| *Newsletter verwenden* | Aus: Niemand kann sich eintragen, keine Newsletter-Aussendung wird vorbereitet, und Newsletter-Mails, die noch warten, werden nicht versendet. Das Portal zeigt den Schalter nur Personen, die noch eingetragen sind, damit sie sich austragen können. Wer eingetragen ist, bleibt für später eingetragen. |
| *Anmeldeformular* | Das öffentliche Formular der Art **Newsletter**, über das man sich einträgt. Zum Einschalten nötig; angeboten werden nur aktive Formulare dieser Art. |
| *Auf anderen öffentlichen Formularen nach dem Newsletter fragen* | Öffentliche Formulare anderer Arten (Veranstaltung, Bewerbung, Registrierung von Erziehungsberechtigten) zeigen die Frage *Ich möchte den Newsletter per E-Mail erhalten. Ich kann mich jederzeit abmelden.*, wo ihr Schalter *Nach dem Newsletter fragen* an ist. Gesperrt, solange der Newsletter aus ist (*Erst „Newsletter verwenden“ einschalten.*). |

Die Seite zeigt auch, wie viele Personen eingetragen sind. Solange der Newsletter an ist, lässt sich sein Anmeldeformular nicht
deaktivieren, löschen oder in eine andere Art ändern – zuerst den Newsletter ausschalten oder ein anderes Formular verknüpfen.
Ein Formular der Art *Newsletter* ist nur offen, solange der Newsletter an ist; sonst zeigt es, dass es geschlossen ist.
Wie jedes öffentliche Formular hat es ein Mindestalter (Standard 18): Da es kein Geburtsdatum fragt, verlangt es ein Häkchen
*Ich bin mindestens 18 Jahre alt.* (siehe [Mindestalter öffentlicher Formulare](registration.md#mindestalter-öffentlicher-formulare)).

Jede Änderung dieser Einstellungen steht im Protokoll (*newsletter.settings_changed*, mit altem und neuem Wert).

## Personen, die nur den Newsletter bekommen

Wer sich von außen einträgt, wird in Kasmin eine Person, aber kein Mitglied: Es gibt dafür keine Mitgliedsart. Niemand zählt also nur
wegen des Newsletters als Mitglied, bekommt einen Beitrag oder eine Mitgliedsnummer. *Nur Newsletter* ist, wer eingetragen ist und
**sonst nichts** – nie eine Mitgliedschaft hatte, nie bei einer Veranstaltung angemeldet war und in Kasmin weder Rolle noch Familie hat.

Die Liste *Personen* lässt sie weg und sagt das über der Liste:

```
 12 Personen bekommen nur den Newsletter und sind hier ausgeblendet.  Anzeigen
```

*Anzeigen* holt sie für die Sitzung dazu, mit dem Kennzeichen *Nur Newsletter*. Eine Suche findet sie ebenfalls, damit niemand doppelt
eingetragen wird. Der Filter *Newsletter* zeigt, wer *eingetragen*, *nicht eingetragen* oder *Nur Newsletter* ist; die
[Regeln einer Gruppe](groups.md#regeln) kennen dasselbe.

## Wer eingetragen ist

Eine Person ist eingetragen, wenn ihre **letzte Newsletter-Einwilligung** *ja* sagt. Jedes Ein- und jedes Austragen ist eine neue
Einwilligung mit Datum, Quelle und – beim Eintragen – dem Text, dem die Person zugestimmt hat; so lässt sich der Verlauf immer
zeigen (*Kommunikation → Einwilligungen und Abmeldungen*, die Datenauskunft der Person). Jede Änderung steht zusätzlich im
Protokoll (*newsletter.subscribed*, *newsletter.unsubscribed*).

```
 öffentliches Formular ──(Bestätigungslink)──┐
 Frage auf anderen Formularen ───────────────┤
 Profil im Portal ───────────────────────────┼──▶ Einwilligung „Newsletter: ja“ ──▶ eingetragen
 Personenseite (mit Einwilligung) ───────────┤                                          │
 REST / MCP (mit Einwilligung) ──────────────┘                                          │
                                                                                         ▼
 Link in jedem Newsletter ───┐                                                 Newsletter-Aussendungen
 Ein-Klick im Mailprogramm ──┼──▶ Einwilligung „Newsletter: nein“ ──▶ nicht eingetragen
 Portal, Personenseite, API ─┘
```

| Wo | Wer | Quelle in der Einwilligung | Bestätigung |
|---|---|---|---|
| Öffentliches Formular der Art *Newsletter* | alle | `public_form` | Double-Opt-in: Nichts passiert, bevor der Link in der Bestätigungsmail benutzt wird (3 Tage gültig) |
| Frage auf einem anderen öffentlichen Formular | alle | `public_form` / `sign_up` | dieselbe Bestätigung wie das Formular selbst |
| Profil im Portal, Abschnitt *Newsletter* | die Person selbst | `portal` | nicht nötig: Die Person ist mit ihrer eigenen Anmelde-Adresse angemeldet ([Anmelden](login.md#bestätigte-adressen)) |
| Personenseite, Aktion *Für den Newsletter eintragen* / *Vom Newsletter abmelden* | Personen (Bearbeiten) | `admin` | nur mit Einwilligung der Person, z. B. auf Papier oder am Telefon |
| `PUT /people/{id}/newsletter`, MCP `set_person_newsletter` | Token mit `people:write` | `api` | wie auf der Personenseite |
| Link in jedem Newsletter | die Empfänger:in | `mail_link` / `one_click` | Seite mit Knopf, dann eine Bestätigung |

Rechtsgrundlage ist die Einwilligung der Person (DSGVO Art. 6 Abs. 1 lit. a). Wer eine Person von Hand oder über die API einträgt,
muss diese Einwilligung haben; Kasmin hält fest, wer es wann gemacht hat.

## Eine Aussendung wird zum Newsletter

*Kommunikation → Aussendungen → Neu*: Schalter **Newsletter** einschalten (sichtbar, solange der Newsletter an ist; eine Vorlage der
Gruppe *Newsletter* schaltet ihn beim Auswählen ein). Dann gilt:

- **Empfänger:innen**: Ohne Gruppen, Veranstaltung oder Personen geht die Aussendung an **alle Eingetragenen**. Mit Gruppen, einer
  Veranstaltung oder Personen geht sie an die Eingetragenen davon; die anderen stehen in der Prüfung als *nicht für den Newsletter
  eingetragen*.
- **An die Person selbst**: Empfänger:innen-Regel, *Geschwister in einer Mail zusammenfassen* und *Per Post* gelten nicht – ein Newsletter geht an die eingetragene
  Person, je eine Mail, auch an ein eingetragenes Kind mit eigener Adresse (und nicht an seine Erziehungsberechtigten).
- **Link zum Abmelden**: Jede Newsletter-Mail trägt unter dem Text *Sie bekommen diesen Newsletter, weil Sie sich dafür eingetragen
  haben. Abmelden* – ein signierter Link ohne Login, gültig, solange die Mail aufgehoben wird. Mailprogramme bekommen dieselbe
  Adresse als *List-Unsubscribe* mit Ein-Klick (RFC 8058), sodass *Abbestellen* im Mailprogramm nur den Newsletter beendet.
- Unzustellbare und fehlende Adressen und die Freigabe großer Aussendungen funktionieren wie bei jeder Aussendung.

Beispiel: In der Gruppe *Mitglieder* sind 240 Personen, 95 davon eingetragen. Ein Newsletter an die Gruppe geht an die 95; die
Prüfung zeigt 145 Personen als *nicht eingetragen*. Ein Newsletter ohne Empfänger:innen geht an alle Eingetragenen, z. B. 95
Mitglieder und 60 Personen von außen, die sich über das öffentliche Formular eingetragen haben: 155 Mails.

Gewöhnliche Aussendungen (Schalter aus) beachten *Keine weiteren Informationen zu Veranstaltungen erhalten* und die Abmeldungen je
Veranstaltungsreihe und Gruppe – und mit einer Vorlage der Gruppe *Newsletter* auch eine Abmeldung vom Newsletter:
Wer sich ausgetragen hat, bekommt sie nicht.

**Änderungen nach dem Vorbereiten:** Ein Newsletter prüft die Eintragung beim Versand jeder Mail noch einmal. Wer sich austrägt,
während die Mails in der Warteschlange stehen – oder alle, wenn der Newsletter inzwischen ausgeschaltet wird –, bekommt ihn nicht;
die Mail wird storniert (*not subscribed to the newsletter (any more)*). Eine vorbereitete Aussendung, die geändert wird (z. B. zum
Newsletter gemacht, andere Empfänger:innen oder Vorlage), ist wieder ein Entwurf: Die zurückgehaltenen Mails werden gelöscht, und
sie wird neu vorbereitet.

## Der Link zum Abmelden

```
 Newsletter-Mail ──▶ Link ──▶ Seite „Sie sind für unseren Newsletter eingetragen“   (noch nichts geändert)
                                   │
                                   └─ Knopf „Vom Newsletter abmelden“ ──▶ „Sie sind abgemeldet“ (Einwilligung nein, Protokoll)
                                                                               │
                                                                               └─ Knopf „Wieder eintragen“ (nur, solange er an ist)
```

Das Öffnen des Links ändert nichts: Mailscanner von Firmen öffnen Links in Mails, und eine Abmeldung geschähe ohne die Person. Erst
der Knopf ändert etwas. Der Link ist signiert: Wer ein Zeichen ändert, bekommt *403*. Er funktioniert ohne Login und ist nicht an
eine Frist gebunden, also auch in einem Newsletter vom Vorjahr. Mails zu den eigenen Anmeldungen und Rechnungen kommen immer – der
Link beendet nur den Newsletter. Die Fußzeile jeder Mail behält außerdem ihren Link *Benachrichtigungen und Daten* (alle
Informations-Mails, einzelne Veranstaltungsreihen und Gruppen, Löschung der Daten).

## Im Portal

> Für die Abonnierenden: [Portal → Meine Daten → Newsletter](../portal/my-data.md#newsletter).

*Portal → Profil → Newsletter*: *Sie bekommen den Newsletter* / *Sie bekommen den Newsletter nicht* mit einem Knopf zum Ändern.
Solange der Newsletter aus ist, sehen den Abschnitt nur noch Eingetragene, damit sie sich abmelden können. Eine Vorschau des Portals
durch eine Administratorin oder einen Administrator (*Als Erziehungsberechtigte anzeigen*) ändert nichts.

## Grenzen

- Ein Newsletter je Installation; Listen oder Themen innerhalb des Newsletters gibt es nicht (für Themen: Gruppen und ihre
  Abmeldungen).
- Kasmin prüft nicht, ob es zu einer Eintragung von Hand oder über die API eine Einwilligung gibt – es hält fest, wer sie gemacht hat.
- Wer keine E-Mail-Adresse hat, kann eingetragen sein, bekommt aber nichts (steht als *keine E-Mail-Adresse* in der Prüfung).

## REST-API und MCP

- `GET /newsletter` (`people:read`): `enabled`, `form`, `form_title`, `form_url`, `ask`, `subscribers` (Anzahl).
- `PATCH /newsletter` (`settings:write`): `enabled`, `form` (ID eines aktiven öffentlichen Formulars der Art newsletter), `ask`.
  Einschalten ohne ein solches Formular antwortet 422 (Feld `form`).
- `GET /newsletter/subscribers` (`people:read`): ID, Name und der Tag der letzten Eintragung.
- `GET|PUT /people/{id}/newsletter` (`people:read` / `people:write`): `subscribed` (`true` nur, solange der Newsletter an ist).
- `POST /mailings` mit `"newsletter": true` macht einen Newsletter (422, solange er aus ist); `GET /mailings/{nummer}` zeigt
  `newsletter`.
- MCP: `get_newsletter`, `update_newsletter`, `list_newsletter_subscribers`, `get_person_newsletter`, `set_person_newsletter`,
  `create_mailing` mit `newsletter`.

Beispiel: `PATCH /newsletter` mit `{"enabled": true, "form": 7}`, dann `POST /mailings` mit
`{"name": "Frühlingsnews", "template": "Newsletter", "newsletter": true}`.
