# Automatisierungen und Freigaben

Automatisierungen erledigen wiederkehrende Arbeit: freie Plätze der Warteliste anbieten, Rechnungen und Erinnerungen senden, Mitgliedschaften
beenden, die nicht bezahlt werden. Jede Automatisierung hat einen **Auslöser**, eine **Aktion** mit Einstellungen und einen
**Modus**. Alles wird festgehalten: was geplant war, wer entschieden hat, was passiert ist.

*Administration → Automatisierungen → Automatisierungen* (Administration und Vorstand können bearbeiten; die Liste sehen alle Verwaltungsrollen).

## Läuft von selbst oder fragt vorher

Der Kopf einer Automatisierung ist ihr Name, *Aktiv* und der Modus:

| Modus | Verhalten |
|---|---|
| **Fragt vorher** (Voreinstellung für alles, was Mails oder Rechnungen sendet) | Die Freigebenden bekommen eine E-Mail „Automatisierung X würde jetzt Y tun“ mit der Liste der geplanten Aktionen. Nichts passiert, bis jemand entscheidet. |
| **Läuft von selbst** | Läuft ohne Rückfrage. Sicherheitsgrenze: Ein Lauf mit mehr als 200 Aktionen wartet trotzdem auf eine Freigabe. |

Eine Schaltfläche startet eine Automatisierung nur – *Jetzt ausführen*, auch eine ausgeschaltete. Um eine zu stoppen, schalten Sie sie aus.

*Mitgliedschaften bei Nichtzahlung beenden* fragt immer die Freigebenden: Den Modus *läuft von selbst* gibt es für sie nicht
(REST/MCP antworten 422), und auch auf anderem Weg gesetzt wartet sie auf die Freigabe – ob eine Mitgliedschaft endet, entscheidet ein
Mensch.

**Freigebende** sind alle, die Automatisierungen ändern dürfen (*Administration → Rollen*: der Bereich *Automatisierungen* mit *Bearbeiten*; voreingestellt
Vorstand und Administration). Eine Freigabe genügt, und eine Ablehnung bricht ab. Die anderen Freigebenden erfahren, wer entschieden hat.

## Freigabe per E-Mail

- Die E-Mail enthält die geplanten Aktionen und die Schaltfläche **Prüfen und entscheiden**. Sie öffnet die Anfrage unter *Administration →
  Automatisierungen → Läufe und Freigaben*, nach der normalen Anmeldung – eine weitergeleitete Mail entscheidet nichts. Dort geben Sie frei,
  können einzelne Aktionen abwählen („mit Änderungen freigeben“), einen Kommentar ergänzen oder ablehnen.
- Eine Anfrage läuft nach 7 Tagen ab (*Administration → Globale Einstellungen → System*).
- Nach der halben Zeit bekommen die Freigebenden eine Erinnerung. Eine Anfrage, die ohne Entscheidung abläuft, bewirkt nichts; die
  Freigebenden werden informiert (Benachrichtigungsthema *Freigaben*).
- Solange eine Anfrage offen ist, legt der Scheduler für dieselbe Automatisierung und Veranstaltung keine zweite an.
- **Abgewählt bleibt abgewählt** bei *Mitgliedsbeiträge je Zeitraum* und *Mitgliedschaften bei Nichtzahlung
  beenden*: Eine bei der Freigabe abgewählte Aktion merkt sich die Automatisierung und schlägt sie nicht Tag für Tag neu vor –
  solange sie gleich lautet (Namen, Zeitraum, Angaben). Ein Eintrag, der sich ändert, kommt wieder: ein abgewählter Beitrag, wenn
  für diesen Zeitraum ein weiteres Mitglied derselben zahlenden Person dazukommt (dann beide), und mit seinem nächsten Zeitraum;
  eine aus der Nichtzahlungs-Liste abgewählte Mitgliedschaft, wenn sich ihr letzter Tag ändern würde oder eine weitere Rechnung
  offen ist oder storniert würde.
- **Abgewählte wieder vorschlagen**: Wer es sich anders überlegt – ein Eintrag wurde versehentlich abgewählt –,
  drückt auf der Seite der Automatisierung *Abgewählte wieder vorschlagen* (nur sichtbar, solange sie sich etwas merkt, mit der
  Anzahl in der Bestätigung). Alle abgewählten Einträge werden vergessen; die nächste Liste – Probelauf, *Jetzt ausführen* oder die
  tägliche Freigabe-Anfrage – schlägt sie wieder vor, **wenn sie noch fällig sind**. Der Knopf selbst tut nichts weiter, jeder
  Eintrag braucht wieder eine Freigabe. Beispiel: Lou wurde am 23. Februar aus der Nichtzahlungs-Liste abgewählt; am 1. März der
  Knopf → die Anfrage vom 2. März nennt Lou wieder (wenn noch unbezahlt). Steht im Audit-Protokoll; über REST
  `POST /automations/{automation}/left-out/propose-again` und MCP `propose_left_out_again` (Scope `automations:write`), die Anzahl
  steht in `left_out` der Automatisierung.
- **Freigabe je Eintrag**: *Mitgliedsbeiträge je Zeitraum* läuft im Modus *Läuft von selbst* und fragt die
  Freigebenden nur für die Mitgliedsarten mit dem Schalter *Rechnungen vor dem Versand freigeben*; die anderen werden im selben
  Lauf sofort verrechnet ([Mitgliedschaften](../people/memberships.md#wann-die-rechnungen-entstehen)).

Dieselben Entscheidungen sind unter *Administration → Automatisierungen → Läufe und Freigaben* möglich (das Menü zeigt die Zahl der offenen Anfragen).
Jeder Lauf zeigt seinen Plan und nach der Ausführung das Ergebnis pro Aktion.

## Probelauf und „Jetzt ausführen“

- **Probelauf** zeigt, was die Automatisierung jetzt tun würde, ohne etwas zu ändern.
- **Jetzt ausführen** startet sie sofort. Dürfen Sie diese Automatisierung freigeben, läuft sie direkt (Sie haben den Plan gesehen);
  sonst werden die Freigebenden gefragt. Ein Start von Hand ersetzt eine offene Freigabe-Anfrage derselben Automatisierung.

## Auslöser

| Auslöser | Wann |
|---|---|
| Nur per Schaltfläche | nie von selbst |
| Täglich | einmal am Tag nach der eingestellten Uhrzeit |
| Tage vor Beginn einer Veranstaltung | einmal pro Veranstaltung, ab *n* Tagen vor dem Beginn bis zum Beginn (auf Wunsch nur eine Veranstaltungsreihe) |
| Tage nach Ende einer Veranstaltung | einmal pro Veranstaltung, ab *n* Tagen nach dem Ende, eine Woche lang |
| Wöchentlich, monatlich, einmal an einem Tag | nach der eingestellten Uhrzeit; Tag 31 bedeutet in kürzeren Monaten den letzten Tag |
| Status einer Anmeldung ändert sich | auf einen der gewählten Status, auf Wunsch nur eine Reihe und bestimmte Rollen |
| Person kommt in eine Gruppe oder verlässt sie | die gewählte Gruppe |
| Neue Person | nicht bei Importen und Demodaten (Änderungen einer Person erfährt das Team über die Benachrichtigung *Profiländerungen*) |
| Neue Mitgliedschaft | eine Mitgliedschaft wird hinzugefügt (Personenseite, REST/MCP, bestätigtes Beitrittsformular; nicht Importe und Demodaten) |
| Wenn ein Platz frei wird | nach einer Stornierung, einem abgesagten oder abgelaufenen Angebot |

Der Scheduler (Cronjob, siehe [Hosting](../installation/overview.md)) prüft die Automatisierungen jede Stunde (`kasmin:automations:run`).

## Eigene Automatisierungen

*Administration → Automatisierungen → Eigene Automatisierung*. Sie werden immer ausgeschaltet angelegt; prüfen Sie sie zuerst mit dem Probelauf.

1. **Auslöser** (siehe oben).
2. **Für wen**: die Person des Auslösers (bei Änderungen), Teilnehmende der Veranstaltung, Mitglieder einer Gruppe oder alle Personen, auf die
   die Bedingungen zutreffen. Ohne Bedingungen bedeutet *alle Personen* niemanden.
3. **Bedingungen**: dieselben [Regeln und Blöcke](../people/groups.md#regeln) wie bei Gruppen und *Nur einmal pro Person*.
4. **Was passiert**, Schritt für Schritt: E-Mail senden, in eine Gruppe aufnehmen oder aus einer Gruppe entfernen, den Status der Anmeldung ändern (bestätigt,
   teilgenommen, nicht erschienen, storniert – nie an der Warteliste vorbei), eine Aufgabe für das Team (Benachrichtigungsthema *Aufgaben aus Automatisierungen*),
   Webhooks aufrufen (`automation.custom`), einen Rechnungsentwurf auf ein eigenes Ertragskonto und eine eigene Kostenstelle erstellen (diesen Schritt kann nur ergänzen, wer
   Rechnungen erstellen darf, siehe unten).

Automatisierungen können andere Automatisierungen starten; Ketten werden nach drei Schritten abgeschnitten, damit nichts im Kreis läuft. Ein Problem in einer Automatisierung
hält nie die Änderung auf, die sie gestartet hat. Mitgelieferte Automatisierungen können ausgeschaltet, aber nicht gelöscht werden.

### Rechnungsentwürfe einer eigenen Automatisierung

Der Schritt *Rechnungsentwurf erstellen* erstellt eine Einzelrechnung für die Person (an ihre erziehungsberechtigte Person, wenn sie
eine hat – siehe [Familien](../people/families.md)) mit einer Position: Beschreibung und Betrag. Wie jede Position einer Einzelrechnung ([Rechnungen](../money/invoices.md)) wird sie auf
ein **Ertragskonto** und eine **Kostenstelle** des Schritts gebucht:

| Feld | Vorgeschlagen (und wenn leer) | Sichtbar |
|---|---|---|
| *Ertragskonto* | *Sonstige Einnahmen* | solange die Buchhaltung verwendet wird |
| *Kostenstelle* | die Standard-Kostenstelle | solange Kostenstellen verwendet werden |

Wählbar sind nur aktive Ertragskonten, nicht *Gewährte Ermäßigungen*. Was das Formular nicht zeigt, gilt nicht: Ohne Buchhaltung wird der
Entwurf auf *Sonstige Einnahmen* gebucht, ohne Kostenstellen auf die Standard-Kostenstelle. Der Probelauf nennt beides, z. B.
`Rechnungsentwurf erstellen: Liederbuch 15 € (Vereinsartikel · Ferienlager)`.

Beispiel: Die Automatisierung *Liederbücher* (Teilnehmende einer Veranstaltung, per Knopf) erstellt für 12 Teilnehmende je einen Entwurf über
15,00 auf das eigene Ertragskonto *Vereinsartikel* und die Kostenstelle *Ferienlager*. Nach der Freigabe gibt es 12 Entwürfe, zusammen 180,00;
jeder wird wie gewohnt geprüft und ausgestellt, danach zeigt das Ferienlager 180,00 Ertrag auf *Vereinsartikel*:

```text
Automatisierung „Liederbücher“ ──► 12 × Entwurf „Liederbuch 15,00“ ──► prüfen, ausstellen ──► Buchung: Forderungen 15,00 / Vereinsartikel 15,00 [Ferienlager]
```

Der Entwurf entsteht, wenn der Schritt läuft: Ein inzwischen ausgeschaltetes Konto oder eine gelöschte Kostenstelle **hält den Schritt mit
einem Fehler an** (der Lauf gilt als fehlgeschlagen, das Team bekommt die Benachrichtigung *Fehler in Automatisierungen*), statt
unbemerkt anderswo zu buchen – wählen Sie in der Automatisierung ein anderes.

REST und MCP: In `config.steps` von `POST|PATCH /automations` (`create_automation`, `update_automation`) nimmt der Schritt `invoice`
`revenue_account` und `cost_center` – Id oder genauer Name, leer für den Vorschlag. `GET` zeigt beide mit Name und Id
(`revenue_account`, `revenue_account_id`, `cost_center`, `cost_center_id`); was es antwortet, lässt sich unverändert zurückschicken.

## Zeitplan

*Veranstaltungen → Zeitplan* zeigt alles rund um eine Veranstaltung: ihre Termine, Fälligkeiten, Automatisierungen davor und danach (auch
ausgeschaltete) und die bisherigen Läufe. Das Dashboard zeigt die Läufe der nächsten 14 Tage.

## Freigaben per E-Mail

Freigebende bekommen **eine E-Mail mit allem, was auf sie wartet**, statt einer E-Mail pro Anfrage: alle Anfragen, die seit der letzten
Zusammenfassung gekommen sind, jede mit dem, was passieren würde, und einer eigenen Schaltfläche *Prüfen und entscheiden*. Eine Anfrage, die nach der halben Zeit noch offen ist,
wird in der nächsten Zusammenfassung noch einmal genannt.

*Administration → Globale Einstellungen → Freigaben: Zusammenfassung per E-Mail um*: die Uhrzeit (Voreinstellung 07:00). Mehrere Uhrzeiten sind möglich
(`07:00, 17:00`). Lassen Sie das Feld leer, um jede Anfrage sofort in einer eigenen E-Mail zu bekommen, wie bisher. Offene Freigaben sind immer
auf dem Dashboard und unter *Administration → Automatisierungen → Läufe und Freigaben* sichtbar, auch bevor die Zusammenfassung gesendet wird.

## Standard-Automatisierungen

Sie werden mit den Standardinhalten angelegt und sind **ausgeschaltet**, außer *Zahlungserinnerungen*,
*Rechnungen korrigieren* und *Mitgliedsbeiträge je Zeitraum* (diese schlagen nur vor, nichts wird ohne Freigabe
gesendet) und *Rechnung Beitrittsgebühr* (sie verrechnet die Beitrittsgebühr sofort, wie es der Schalter der Mitgliedsart
verspricht) und *Mitgliedschaften bei Nichtzahlung beenden* (schlägt nur vor, immer mit Freigabe). Prüfen Sie die
Einstellungen und schalten Sie ein, was Sie brauchen. *Mitgliedsbeiträge je Zeitraum* hat erst etwas zu tun, wenn eine Mitgliedsart
selbst verrechnet, *Mitgliedschaften bei Nichtzahlung beenden* erst, wenn eine Mitgliedsart Tage dafür hat.

| Automatisierung | Aktion | Voreingestellter Auslöser und Modus |
|---|---|---|
| Freie Plätze der Warteliste anbieten | die nächste Person auf der Warteliste bekommt ein Angebot mit Frist (Voreinstellung 7 Tage); Mail *Platzangebot von der Warteliste* | wenn ein Platz frei wird · Freigabe |
| Warteliste täglich prüfen | dasselbe, z. B. nachdem die Zahl der Plätze erhöht wurde | täglich 08:00 · Freigabe |
| Unbeantwortete Angebote verfallen lassen | nach der Frist gilt das Angebot als abgesagt, und der Platz ist frei. Das macht Kasmin von selbst, auch wenn diese Automatisierung aus ist; eingeschaltet listet sie die Angebote nur in ihren Läufen | täglich 07:30 · automatisch |
| Zahlungserinnerungen | Erinnerungen vor und Mahnungen nach der Fälligkeit, wie unter *Rechnungseinstellungen* eingestellt ([Rechnungen](../money/invoices.md)); **aktiv** | täglich · Freigabe |
| Rechnungen korrigieren | Gutschrift und neue Rechnung, wo eine ausgestellte Rechnung nicht mehr passt; **aktiv** | täglich · Freigabe |
| Mitgliedsbeiträge | die Jahresbeiträge eines gewählten Jahres pro zahlender Person ([Mitgliedschaften](../people/memberships.md#mitgliedsarten-und-beiträge)) | per Schaltfläche · Freigabe |
| Mitgliedsbeiträge je Zeitraum | die Rechnungen der Zeiträume (Monat, Quartal, Halbjahr, Jahr) der Mitgliedsarten, die selbst verrechnen – am 1. des Zeitraums oder einige Tage vorher –, eine je zahlender Person, Mitgliedsart und Zeitraum; **aktiv** | täglich 06:30 · automatisch, Freigabe je Mitgliedsart |
| Rechnung Beitrittsgebühr | die Rechnung über die Beitrittsgebühr (bei Raten die erste) sofort beim Eintritt – Personenseite, REST/MCP, bestätigtes Beitrittsformular; **aktiv** | neue Mitgliedschaft · automatisch |
| Mitgliedschaften bei Nichtzahlung beenden | beendet Mitgliedschaften, deren Beitragsrechnung die Tage ihrer Art nach der letzten Mahnung noch offen ist – mit dem letzten Tag des letzten bezahlten Zeitraums, spätere offene Beitragsrechnungen storniert; Mail *Mitgliedschaft wegen Nichtzahlung beendet* an das Mitglied bzw. die Erziehungsberechtigten, Zusammenfassung an die Administrator:innen ([Mitgliedschaften](../people/memberships.md#beenden-bei-nichtzahlung)); **aktiv** | täglich 09:45 · Freigabe (immer) |
| Erinnerungen an Formulare | Teilnehmende (bzw. ihre Erziehungsberechtigten) mit fehlendem oder nicht bestätigtem Formular – jedes Formular, das für Veranstaltungen verlangt wird (z. B. das Sicherheitsblatt), je Familie und Formular eine Mail mit der Vorlage *Erinnerung an ein Formular* –, alle 7 Tage, höchstens 4-mal, für Veranstaltungen in den nächsten 60 Tagen; danach eine Benachrichtigung „fehlt noch“ an das Team | täglich 18:00 · Freigabe |

Solange *Kinder und Erziehungsberechtigte verwenden* aus ist ([Familien](../people/families.md)), gehen die Mails aller Automatisierungen an die Person selbst.

Die Teilnehmenden der letzten Veranstaltung übernimmt keine Automatisierung, sondern *Kopieren* bei der Veranstaltung, samt Warteliste
([Teilnehmende übernehmen](../events/templates.md#teilnehmende-übernehmen)).

Die Erinnerungen an Formulare gelten für jedes Formular, das für Veranstaltungen verlangt wird; schalten Sie das bei einem Formular aus, enden seine Erinnerungen.

Was es schon als Schaltfläche gibt, hat keine eigene Automatisierung: den Status vieler Anmeldungen ändern Sie mit der Sammelaktion *Status ändern* in der Liste der Anmeldungen, den Platz auf der Warteliste sieht man im Portal, überfällige Rechnungen haben einen Filter, Raten-Rechnungen kommen mit *Rechnungslauf* bei den Rechnungen, und eine Mail an die Teilnehmenden ist eine Aussendung mit *Senden ab*. Wer es von selbst will, baut eine eigene Automatisierung (ein Auslöser und der Schritt *E-Mail senden*, *Status der Anmeldung ändern* oder *Rechnungsentwurf erstellen*).

## Angebote im Portal

Wird ein Platz angeboten, sieht ihn die erziehungsberechtigte Person auf der Seite des Kindes mit **Platz annehmen** und
**Absagen**. Annehmen bucht den Platz (oder macht daraus eine Anfrage, wenn die Veranstaltung Anmeldungen von Hand bestätigt);
bei einer Absage oder ohne Antwort geht er an die nächste Person auf der Warteliste.
