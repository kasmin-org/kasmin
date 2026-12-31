# Automatisierungen und Freigaben

## Wofür ist das?

Automatisierungen erledigen wiederkehrende Arbeit: freie Plätze der Warteliste anbieten, Rechnungen und Zahlungserinnerungen
schicken, Mitgliedsbeiträge verrechnen. Jede hat einen **Auslöser** (wann), eine **Aktion** (was) und einen **Modus** (mit oder
ohne Rückfrage). Kasmin hält fest, was geplant war, wer entschieden hat und was geschehen ist.

*Administration → Automatisierungen → Automatisierungen*. Die Liste sehen alle Verwaltungsrollen; ändern dürfen *Administration*
und *Vorstand* (Bereich *Automatisierungen* mit *Bearbeiten*).

## Wann nehme ich es, wann etwas anderes?

- **Etwas soll regelmäßig von selbst passieren:** eine Automatisierung. Die mitgelieferten decken Warteliste, Zahlungserinnerungen,
  Mitgliedsbeiträge und Formular-Erinnerungen ab (siehe unten).
- **Sie wollen einmal etwas an viele schicken:** eine [Aussendung](../communication/mailings.md).
- **Sie wollen den Status vieler Anmeldungen ändern:** die Sammelaktion *Status ändern* in der Liste der Anmeldungen.
- **Eine Mail soll bei einem Ereignis hinausgehen** (neue Person, Anmeldung bestätigt, Gruppe betreten): eine eigene Automatisierung.

## Beispiel

Der **Sportverein Beispieltal** schaltet *Zahlungserinnerungen* ein. Jeden Tag um 09:00 prüft Kasmin die offenen Rechnungen. Am 8. März
sind drei überfällig. Die Freigebenden bekommen eine Mail: „Die Automatisierung Zahlungserinnerungen würde jetzt 3 Aktionen
ausführen“. Clara Muster öffnet die Anfrage, wählt eine Rechnung ab, weil die Zahlung schon unterwegs ist, und gibt die anderen
beiden frei. Zwei Mahnungen gehen hinaus. Alles steht in den *Läufen und Freigaben*.

## So geht’s

### Eine Automatisierung prüfen und einschalten

1. *Administration → Automatisierungen → Automatisierungen*, Automatisierung öffnen.
2. Kontrollieren Sie Auslöser, Einstellungen und **Modus**:
   - **Fragt vorher** (Voreinstellung für alles, was Mails oder Rechnungen schickt): Kasmin plant, die Freigebenden entscheiden.
   - **Läuft von selbst:** ohne Rückfrage. Ein Lauf mit mehr als 200 Aktionen wartet trotzdem auf eine Freigabe.
3. **Probelauf** zeigt, was jetzt geschehen würde, ohne etwas zu ändern.
4. Schalten Sie **Aktiv** ein und speichern Sie. Zum Stoppen schalten Sie die Automatisierung aus.

**Jetzt ausführen** startet sofort, auch eine ausgeschaltete. Dürfen Sie diese Automatisierung freigeben, läuft sie direkt, weil Sie
den Plan gesehen haben; sonst fragt Kasmin die Freigebenden. Ein Start von Hand ersetzt eine offene Anfrage derselben Automatisierung.

*Mitgliedschaften bei Nichtzahlung beenden* fragt immer vorher; ob eine Mitgliedschaft endet, entscheidet ein Mensch.

### Eine Anfrage freigeben oder ablehnen

**Freigebende** sind alle, die Automatisierungen ändern dürfen. Eine Freigabe genügt, und eine Ablehnung bricht ab. Die anderen
Freigebenden erfahren, wer entschieden hat.

1. Die Mail nennt die geplanten Aktionen. Klicken Sie auf **Prüfen und entscheiden**. Die Mail entscheidet nichts; Sie landen
   nach der normalen Anmeldung in der Verwaltung, auch wenn die Mail weitergeleitet wurde.
2. *Administration → Automatisierungen → Läufe und Freigaben*: Öffnen Sie die Anfrage. Das Menü zeigt die Zahl der offenen.
3. Wählen Sie einzelne Aktionen ab, schreiben Sie auf Wunsch einen **Kommentar** und klicken Sie auf **Freigeben** bzw.
   **Ausgewählte freigeben**, oder auf **Ablehnen**.

Nach der Ausführung zeigt jeder Lauf sein Ergebnis je Aktion. Eine Anfrage läuft nach **7 Tagen** ab (*Administration → Globale
Einstellungen → Benachrichtigungen und Freigaben → Tage, die eine Freigabe-Anfrage offen bleibt*). Nach der halben Zeit werden die Freigebenden noch einmal
erinnert. Eine Anfrage ohne Entscheidung bewirkt nichts. Solange eine offen ist, legt Kasmin für dieselbe Automatisierung und
Veranstaltung keine zweite an.

Freigebende bekommen **eine Mail mit allem, was wartet**, statt einer Mail je Anfrage: *Administration → Globale Einstellungen →
Benachrichtigungen und Freigaben → Freigaben gesammelt per E-Mail um* (Voreinstellung 07:00; mehrere Zeiten mit Komma; ohne Häkchen geht jede Anfrage sofort hinaus,
und was beim Ausschalten noch auf die Zusammenfassung wartet, kommt gleich in einer Mail). Offene
Freigaben stehen immer auch auf dem Dashboard.

### Abgewählte Einträge wieder vorschlagen

Bei *Mitgliedsbeiträge je Zeitraum* und *Mitgliedschaften bei Nichtzahlung beenden* merkt sich Kasmin, was Sie abgewählt haben, und
schlägt es nicht jeden Tag neu vor – solange es unverändert ist. Haben Sie etwas versehentlich abgewählt: Auf der Seite der
Automatisierung **Abgewählte wieder vorschlagen** (nur sichtbar, solange sie sich etwas merkt). Die nächste Liste nennt sie wieder,
wenn sie noch fällig sind; jede braucht wieder eine Freigabe.

### Eine eigene Automatisierung anlegen

*Administration → Automatisierungen → Eigene Automatisierung*. Sie wird ausgeschaltet angelegt; prüfen Sie sie zuerst mit dem Probelauf.

1. Wählen Sie den **Auslöser** (Tabelle unten).
2. **Für wen:** die Person des Auslösers, Teilnehmende einer Veranstaltung, Mitglieder einer Gruppe oder alle Personen, auf die die
   **Bedingungen** zutreffen (dieselben [Regeln wie bei Gruppen](../people/groups.md#regeln); ohne Bedingung bedeutet *alle Personen*
   niemanden). *Nur einmal pro Person* verhindert Wiederholungen.
3. Fügen Sie **Schritte** hinzu: *E-Mail senden*, *In Gruppe aufnehmen*, *Aus Gruppe entfernen*, *Status der Anmeldung ändern*,
   *Aufgabe für das Team*, *Webhook aufrufen*, *Rechnungsentwurf erstellen*. *Webhook aufrufen* gibt es nur, solange
   [Webhooks](../../api/webhooks.md) verwendet werden. Einen Rechnungsentwurf kann nur ergänzen, wer Rechnungen erstellen darf. Er bucht auf ein **Ertragskonto** (Voreinstellung *Sonstige Einnahmen*) und eine **Kostenstelle**, sofern die
   Buchhaltung bzw. Kostenstellen verwendet werden.
4. Speichern, **Probelauf**, dann **Aktiv**.

Automatisierungen können andere starten; Ketten werden nach drei Schritten abgeschnitten. Ein Fehler hält nie die Änderung auf, die
sie ausgelöst hat. Ist ein gewähltes Ertragskonto oder eine Kostenstelle später weg, hält der Schritt mit einem Fehler an
(*Fehler in Automatisierungen*), statt anderswo zu buchen. Mitgelieferte Automatisierungen lassen sich ausschalten, nicht löschen.

## Die Auslöser

| Auslöser | Wann |
|---|---|
| Nur per Schaltfläche | nie von selbst |
| Täglich, Wöchentlich, Monatlich, Einmal an einem Tag | zur eingestellten Uhrzeit; Tag 31 heißt in kürzeren Monaten der letzte |
| Tage vor Beginn einer Veranstaltung | einmal je Veranstaltung, ab *n* Tagen vor dem Beginn (auf Wunsch nur eine Reihe) |
| Tage nach Ende einer Veranstaltung | einmal je Veranstaltung, ab *n* Tagen nach dem Ende, eine Woche lang |
| Status einer Anmeldung ändert sich | auf einen gewählten Status, auf Wunsch nur eine Reihe und bestimmte Rollen |
| Person kommt in eine Gruppe / verlässt sie | die gewählte Gruppe |
| Neue Person | nicht bei Importen |
| Neue Mitgliedschaft | Personenseite, Schnittstelle oder bestätigtes Beitrittsformular; nicht bei Importen |
| Wenn ein Platz frei wird | nach einer Stornierung, einem abgesagten oder abgelaufenen Angebot |

Der Cronjob prüft die Automatisierungen stündlich ([Cronjob](../installation/cron.md)). Das Dashboard zeigt die Läufe der nächsten
14 Tage.

## Die mitgelieferten Automatisierungen

Sie liegen nach der Installation bereit. Eingeschaltet sind nur die mit **aktiv**; schalten Sie ein, was Sie brauchen.

| Automatisierung | Was sie tut | Auslöser · Modus |
|---|---|---|
| Freie Plätze der Warteliste anbieten | die nächste Person bekommt ein Angebot mit Frist (7 Tage) | wenn ein Platz frei wird · fragt |
| Warteliste täglich prüfen | dasselbe, etwa nach mehr Plätzen | täglich 08:00 · fragt |
| Freie Plätze in Gruppen anbieten | dasselbe für Gruppen mit Warteliste (14 Tage) | täglich 09:30 · fragt |
| Unbeantwortete Angebote verfallen lassen | nach der Frist ist der Platz frei; das macht Kasmin auch bei ausgeschalteter Automatisierung | täglich 07:30 · automatisch |
| Zahlungserinnerungen (**aktiv**) | Erinnerungen vor, Mahnungen nach der Fälligkeit ([Rechnungen](../money/invoices.md)) | täglich 09:00 · fragt |
| Rechnungen korrigieren (**aktiv**) | Gutschrift und neue Rechnung, wo eine Rechnung nicht mehr passt | täglich 09:30 · fragt |
| Mitgliedsbeiträge | die Jahresbeiträge eines Jahres je zahlende Person | Schaltfläche · fragt |
| Mitgliedsbeiträge je Zeitraum (**aktiv**) | Rechnungen für Monat, Quartal, Halbjahr oder Jahr, am 1. des Zeitraums oder früher | täglich 06:30 · automatisch; Freigabe je Mitgliedsart |
| Rechnung Beitrittsgebühr (**aktiv**) | die Rechnung sofort beim Eintritt | neue Mitgliedschaft · automatisch |
| Mitgliedschaften bei Nichtzahlung beenden (**aktiv**) | beendet Mitgliedschaften mit offener Beitragsrechnung nach der letzten Mahnung | täglich 09:45 · immer fragt |
| Erinnerungen an Formulare | erinnert Familien an fehlende Formulare, alle 7 Tage, höchstens 4-mal | täglich 18:00 · fragt |
| Aussendungen von KI-Zugängen freigeben (**aktiv**) | eine Aussendung eines KI-Zugangs ohne Freigaberecht geht erst nach Freigabe hinaus | Schaltfläche · fragt |

Details zu den Mitgliedsbeiträgen stehen bei den [Mitgliedschaften](../people/memberships.md). Wird ein Platz angeboten, sieht ihn die
erziehungsberechtigte Person auf der Seite des Kindes im Portal mit **Platz annehmen** und **Absagen**.

## Typische Fehler

- **Nichts passiert.** Prüfen Sie *Aktiv* und ob der Cronjob läuft (*Administration → Systemstatus*).
- **Ein Beitrag taucht jeden Tag wieder auf.** Wählen Sie ihn bei der Freigabe ab; dann merkt sich Kasmin es.
- **Die Anfrage ist abgelaufen.** Starten Sie die Automatisierung mit **Jetzt ausführen** neu.
- **Eigene Automatisierung verschickt nichts.** Ohne Bedingungen bedeutet *alle Personen* niemanden, und im Modus *Fragt vorher*
  wartet sie auf die Freigabe.

## Verwandte Themen

- [Mitgliedschaften und Beiträge](../people/memberships.md)
- [Rechnungen](../money/invoices.md)
- [Warteliste und Anmeldung](../events/registration.md)
- [Rollen und Rechte](roles.md)
- [Cronjob](../installation/cron.md)
