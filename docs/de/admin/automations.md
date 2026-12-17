# Automatisierungen und Freigaben

Automatisierungen erledigen wiederkehrende Arbeit: freie Plätze der Warteliste anbieten, Rechnungen und Erinnerungen senden, Informationen
vor einer Veranstaltung, eine Veranstaltung abschließen. Jede Automatisierung hat einen **Auslöser**, eine **Aktion** mit Einstellungen und einen
**Modus**. Alles wird festgehalten: was geplant war, wer entschieden hat, was passiert ist.

*Veranstaltungen → Automatisierungen → Automatisierungen* (Administration und Vorstand können bearbeiten; die Liste sehen alle Verwaltungsrollen).

## Modus der Ausführung

| Modus | Verhalten |
|---|---|
| **Freigabe erforderlich** (Voreinstellung für alles, was Mails oder Rechnungen sendet) | Die Freigebenden bekommen eine E-Mail „Automatisierung X würde jetzt Y tun“ mit der Liste der geplanten Aktionen. Nichts passiert, bis jemand entscheidet. |
| **Automatisch** | Läuft von selbst. Sicherheitsgrenze: Hat ein Lauf mehr Aktionen als *Höchstens … Aktionen ohne Freigabe* (Voreinstellung 200), wartet er trotzdem auf eine Freigabe. |
| **Nur manuell** | Läuft nur mit der Schaltfläche *Jetzt ausführen*. |

*Mitgliedschaften bei Nichtzahlung beenden* (Paket 18) fragt immer die Freigebenden: Den Modus *automatisch* gibt es für sie nicht
(REST/MCP antworten 422), und auch auf anderem Weg gesetzt wartet sie auf die Freigabe – ob eine Mitgliedschaft endet, entscheidet ein
Mensch.

**Freigebende** sind alle mit einer der gewählten Rollen (Voreinstellung: Vorstand und Administration). Standardmäßig genügt eine Freigabe; mit
*Nötige Freigaben* müssen mehrere Personen freigeben (was eine von ihnen auslässt, bleibt ausgelassen), und eine Ablehnung bricht ab. Die anderen
Freigebenden erfahren, wer entschieden hat.

## Freigabe per E-Mail

- Die E-Mail enthält die geplanten Aktionen und die Schaltflächen **Ja, ausführen** und **Nein, abbrechen**. Jede Schaltfläche öffnet eine
  Seite – **durch das Öffnen eines Links wird nichts entschieden** (Mailprüfer öffnen Links automatisch). Auf dieser Seite
  bestätigen Sie, können einzelne Aktionen abwählen („mit Änderungen freigeben“) und einen Kommentar ergänzen.
- Jeder Link ist persönlich, funktioniert **einmal** und läuft mit der Anfrage ab (Voreinstellung 7 Tage, `KASMIN_APPROVAL_DAYS`).
  Ist der zweite Faktor eingeschaltet, geben Freigebende auf der Seite den Code ihrer Authenticator-App ein.
- Nach der halben Zeit bekommen die Freigebenden eine Erinnerung. Eine Anfrage, die ohne Entscheidung abläuft, bewirkt nichts; die
  Freigebenden werden informiert (Benachrichtigungsthema *Freigaben*).
- Solange eine Anfrage offen ist, legt der Scheduler für dieselbe Automatisierung und Veranstaltung keine zweite an.
- **Abgewählt bleibt abgewählt** (Paket 18, 152B) bei *Mitgliedsbeiträge je Zeitraum* und *Mitgliedschaften bei Nichtzahlung
  beenden*: Eine bei der Freigabe abgewählte Aktion merkt sich die Automatisierung und schlägt sie nicht Tag für Tag neu vor –
  solange sie gleich lautet (Namen, Zeitraum, Angaben). Ein Eintrag, der sich ändert, kommt wieder: ein abgewählter Beitrag, wenn
  für diesen Zeitraum ein weiteres Mitglied derselben zahlenden Person dazukommt (dann beide), und mit seinem nächsten Zeitraum;
  eine aus der Nichtzahlungs-Liste abgewählte Mitgliedschaft, wenn sich ihr letzter Tag ändern würde oder eine weitere Rechnung
  offen ist oder storniert würde.
- **Abgewählte wieder vorschlagen** (Nachtrag N1, 163B): Wer es sich anders überlegt – ein Eintrag wurde versehentlich abgewählt –,
  drückt auf der Seite der Automatisierung *Abgewählte wieder vorschlagen* (nur sichtbar, solange sie sich etwas merkt, mit der
  Anzahl in der Bestätigung). Alle abgewählten Einträge werden vergessen; die nächste Liste – Probelauf, *Jetzt ausführen* oder die
  tägliche Freigabe-Anfrage – schlägt sie wieder vor, **wenn sie noch fällig sind**. Der Knopf selbst tut nichts weiter, jeder
  Eintrag braucht wieder eine Freigabe. Beispiel: Lou wurde am 23. Februar aus der Nichtzahlungs-Liste abgewählt; am 1. März der
  Knopf → die Anfrage vom 2. März nennt Lou wieder (wenn noch unbezahlt). Steht im Audit-Protokoll; über REST
  `POST /automations/{automation}/left-out/propose-again` und MCP `propose_left_out_again` (Scope `automations:write`), die Anzahl
  steht in `left_out` der Automatisierung.
- **Freigabe je Eintrag** (Paket 17b, 148B): *Mitgliedsbeiträge je Zeitraum* läuft im Modus *Automatisch* und fragt die
  Freigebenden nur für die Mitgliedsarten mit dem Schalter *Rechnungen vor dem Versand freigeben*; die anderen werden im selben
  Lauf sofort verrechnet ([Mitgliedschaften](memberships.md#wann-die-rechnungen-entstehen)).

Dieselben Entscheidungen sind unter *Veranstaltungen → Automatisierungen → Läufe und Freigaben* möglich (das Menü zeigt die Zahl der offenen Anfragen).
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
| Neue Person, Feld einer Person ändert sich | nicht bei Importen und Demodaten |
| Neue Mitgliedschaft | eine Mitgliedschaft wird hinzugefügt (Personenseite, REST/MCP, bestätigtes Beitrittsformular; nicht Importe und Demodaten) – Paket 17 |
| Wenn ein Platz frei wird | nach einer Stornierung, einem abgesagten oder abgelaufenen Angebot |

Der Scheduler (Cronjob, siehe [Hosting](hosting.md)) prüft die Automatisierungen jede Stunde (`kasmin:automations:run`).

## Eigene Automatisierungen

*Veranstaltungen → Automatisierungen → Eigene Automatisierung*. Sie werden immer ausgeschaltet angelegt; prüfen Sie sie zuerst mit dem Probelauf.

1. **Auslöser** (siehe oben).
2. **Für wen**: die Person des Auslösers (bei Änderungen), Teilnehmende der Veranstaltung, Mitglieder einer Gruppe oder alle Personen, auf die
   die Bedingungen zutreffen. Ohne Bedingungen bedeutet *alle Personen* niemanden.
3. **Bedingungen**: dieselben Regeln wie bei Gruppen (Alter, Mitgliedschaft, Rolle, Gruppe, Anzahl der Veranstaltungen) und *Nur einmal pro Person*.
4. **Was passiert**, Schritt für Schritt: E-Mail senden, in eine Gruppe aufnehmen oder aus einer Gruppe entfernen, den Status der Anmeldung ändern (bestätigt,
   teilgenommen, nicht erschienen, storniert – nie an der Warteliste vorbei), eine Aufgabe für das Team (Benachrichtigungsthema *Aufgaben aus Automatisierungen*),
   Webhooks aufrufen (`automation.custom`), einen Rechnungsentwurf auf ein eigenes Ertragskonto und eine eigene Kostenstelle erstellen (diesen Schritt kann nur ergänzen, wer
   Rechnungen erstellen darf, siehe unten).

Automatisierungen können andere Automatisierungen starten; Ketten werden nach drei Schritten abgeschnitten, damit nichts im Kreis läuft. Ein Problem in einer Automatisierung
hält nie die Änderung auf, die sie gestartet hat. Mitgelieferte Automatisierungen können ausgeschaltet, aber nicht gelöscht werden.

### Rechnungsentwürfe einer eigenen Automatisierung

Der Schritt *Rechnungsentwurf erstellen* erstellt eine Einzelrechnung für die Person (an ihre erziehungsberechtigte Person, wenn sie
eine hat – siehe [Familien](families.md)) mit einer Position: Beschreibung und Betrag. Wie jede Position einer Einzelrechnung ([Rechnungen](invoices.md)) wird sie auf
ein **Ertragskonto** und eine **Kostenstelle** des Schritts gebucht:

| Feld | Vorgeschlagen (und wenn leer) | Sichtbar |
|---|---|---|
| *Ertragskonto* | *Sonstige Einnahmen* | solange die Buchhaltung verwendet wird |
| *Kostenstelle* | die Standard-Kostenstelle des Ertragskontos, sonst die Standard-Kostenstelle; sie folgt dem Konto, bis eine andere gewählt ist | solange Kostenstellen verwendet werden |

Wählbar sind nur aktive Ertragskonten, nicht *Gewährte Ermäßigungen*. Was das Formular nicht zeigt, gilt nicht: Ohne Buchhaltung wird der
Entwurf auf *Sonstige Einnahmen* gebucht, ohne Kostenstellen auf die Standard-Kostenstelle des Kontos. Der Probelauf nennt beides, z. B.
`Rechnungsentwurf erstellen: T-Shirt 15 € (T-Shirts · Ferienlager)`.

Beispiel: Die Automatisierung *T-Shirts* (Teilnehmende einer Veranstaltung, per Knopf) erstellt für 12 Teilnehmende je einen Entwurf über
15,00 auf das eigene Ertragskonto *T-Shirts* und die Kostenstelle *Ferienlager*. Nach der Freigabe gibt es 12 Entwürfe, zusammen 180,00;
jeder wird wie gewohnt geprüft und ausgestellt, danach zeigt das Ferienlager 180,00 Ertrag auf *T-Shirts*:

```text
Automatisierung „T-Shirts“ ──► 12 × Entwurf „T-Shirt 15,00“ ──► prüfen, ausstellen ──► Buchung: Forderungen 15,00 / T-Shirts 15,00 [Ferienlager]
```

Der Entwurf entsteht, wenn der Schritt läuft: Ein inzwischen ausgeschaltetes Konto oder eine gelöschte Kostenstelle **hält den Schritt mit
einem Fehler an** (der Lauf gilt als fehlgeschlagen, das Team bekommt die Benachrichtigung *Fehler in Automatisierungen*), statt
unbemerkt anderswo zu buchen – wählen Sie in der Automatisierung ein anderes. Automatisierungen von vor 0.34 haben keines der Felder und
behalten den Vorschlag.

REST und MCP: In `config.steps` von `POST|PATCH /automations` (`create_automation`, `update_automation`) nimmt der Schritt `invoice`
`revenue_account` und `cost_center` – Id oder genauer Name, leer für den Vorschlag. `GET` zeigt beide mit Name und Id
(`revenue_account`, `revenue_account_id`, `cost_center`, `cost_center_id`); was es antwortet, lässt sich unverändert zurückschicken.

## Zeitplan

*Veranstaltungen → Zeitplan* zeigt alles rund um eine Veranstaltung: ihre Termine, Runden, Fälligkeiten, Automatisierungen davor und danach (auch
ausgeschaltete) und die bisherigen Läufe. Das Dashboard zeigt die Läufe der nächsten 14 Tage.

## Neue Saison

*Veranstaltungen → Neue Saison* kopiert eine Veranstaltung und zeigt, bevor etwas angelegt wird, was passieren wird: Termine, Plätze, Preise, Zeitplan und wen
*Saison starten* anmelden würde. Die Saison kann im selben Schritt gestartet werden; wer das nicht freigeben darf, sendet nur die Anfrage.

## Freigaben per E-Mail

Freigebende bekommen **eine E-Mail mit allem, was auf sie wartet**, statt einer E-Mail pro Anfrage: alle Anfragen, die seit der letzten
Zusammenfassung gekommen sind, jede mit dem, was passieren würde, und eigenen Schaltflächen *Ja, ausführen* / *Nein, abbrechen*. Eine Anfrage, die nach der halben Zeit noch offen ist,
wird in der nächsten Zusammenfassung noch einmal genannt.

*Administration → Globale Einstellungen → Freigaben: Zusammenfassung per E-Mail um*: die Uhrzeit (Voreinstellung 07:00). Mehrere Uhrzeiten sind möglich
(`07:00, 17:00`). Lassen Sie das Feld leer, um jede Anfrage sofort in einer eigenen E-Mail zu bekommen, wie bisher. Offene Freigaben sind immer
auf dem Dashboard und unter *Veranstaltungen → Automatisierungen → Läufe und Freigaben* sichtbar, auch bevor die Zusammenfassung gesendet wird.

## Standard-Automatisierungen

Sie werden mit den Standardinhalten angelegt und sind **ausgeschaltet**, außer *Zahlungserinnerungen*,
*Rechnungen korrigieren*, *Anmelderunden* und *Mitgliedsbeiträge je Zeitraum* (diese schlagen nur vor, nichts wird ohne Freigabe
gesendet) und *Rechnung Beitrittsgebühr* (Paket 17: sie verrechnet die Beitrittsgebühr sofort, wie es der Schalter der Mitgliedsart
verspricht) und *Mitgliedschaften bei Nichtzahlung beenden* (Paket 18: schlägt nur vor, immer mit Freigabe). Prüfen Sie die
Einstellungen und schalten Sie ein, was Sie brauchen. *Mitgliedsbeiträge je Zeitraum* hat erst etwas zu tun, wenn eine Mitgliedsart
selbst verrechnet, *Mitgliedschaften bei Nichtzahlung beenden* erst, wenn eine Mitgliedsart Tage dafür hat.

| Automatisierung | Aktion | Voreingestellter Auslöser und Modus |
|---|---|---|
| Freie Plätze der Warteliste anbieten | die nächste Person auf der Warteliste bekommt ein Angebot mit Frist (Voreinstellung 7 Tage); Mail *Platzangebot von der Warteliste* | wenn ein Platz frei wird · Freigabe |
| Warteliste täglich prüfen | dasselbe, z. B. nachdem die Zahl der Plätze erhöht wurde | täglich 08:00 · Freigabe |
| Unbeantwortete Angebote verfallen lassen | nach der Frist gilt das Angebot als abgesagt, und der Platz geht an die nächste Person | täglich 07:30 · automatisch |
| Saison starten | Kinder der vorigen Veranstaltung derselben Reihe werden angemeldet, wenn ihr Alter noch passt; wer zu alt ist, wird für die nächste Rolle (z. B. Nachwuchs-Betreuung) oder zum Ausscheiden vorgeschlagen – als Hinweis an das Team. Kinder auf der Warteliste der vorigen Veranstaltung bleiben auf der Warteliste der neuen, mit dem Datum ihrer ersten Anmeldung. So verliert niemand den Platz | per Schaltfläche · manuell |
| Anzahlungsrechnungen / Restzahlungsrechnungen | Rechnungen der ersten / letzten Rate des Ratenplans pro zahlender Person, ausgestellt und gesendet ([Rechnungen](invoices.md)) | per Schaltfläche / 90 Tage davor · Freigabe |
| Anmelderunden | Angebote in den Runden einer Veranstaltung ([Veranstaltungen planen](event-planning.md)); **aktiv** | täglich · Freigabe |
| Zahlungserinnerungen | Erinnerungen vor und Mahnungen nach der Fälligkeit, wie unter *Rechnungseinstellungen* eingestellt ([Rechnungen](invoices.md)); **aktiv** | täglich · Freigabe |
| Rechnungen korrigieren | Gutschrift und neue Rechnung, wo eine ausgestellte Rechnung nicht mehr passt; **aktiv** | täglich · Freigabe |
| Plätze unbezahlter Rechnungen freigeben | storniert Plätze, die einige Tage (Voreinstellung 14) nach der letzten Mahnung noch unbezahlt sind | täglich · Freigabe |
| Mitgliedsbeiträge | die Jahresbeiträge eines gewählten Jahres pro zahlender Person ([Mitgliedschaften](memberships.md#mitgliedsarten-und-beiträge)) | per Schaltfläche · Freigabe |
| Mitgliedsbeiträge je Zeitraum | die Rechnungen der Zeiträume (Monat, Quartal, Halbjahr, Jahr) der Mitgliedsarten, die selbst verrechnen – am 1. des Zeitraums oder einige Tage vorher –, eine je zahlender Person, Mitgliedsart und Zeitraum (Paket 17, 17b); **aktiv** | täglich 06:30 · automatisch, Freigabe je Mitgliedsart |
| Rechnung Beitrittsgebühr | die Rechnung über die Beitrittsgebühr (bei Raten die erste) sofort beim Eintritt – Personenseite, REST/MCP, bestätigtes Beitrittsformular (Paket 17); **aktiv** bei einer neuen Installation, ausgeschaltet bei einer auf Paket 17 aktualisierten (151B) | neue Mitgliedschaft · automatisch |
| Mitgliedschaften bei Nichtzahlung beenden | beendet Mitgliedschaften, deren Beitragsrechnung die Tage ihrer Art nach der letzten Mahnung noch offen ist – mit dem letzten Tag des letzten bezahlten Zeitraums, spätere offene Beitragsrechnungen storniert; Mail *Mitgliedschaft wegen Nichtzahlung beendet* an das Mitglied bzw. die Erziehungsberechtigten, Zusammenfassung an die Administrator:innen ([Mitgliedschaften](memberships.md#beenden-bei-nichtzahlung), Paket 18); **aktiv** | täglich 09:45 · Freigabe (immer) |
| Erinnerungen an Formulare | Teilnehmende (bzw. ihre Erziehungsberechtigten) mit fehlendem oder nicht bestätigtem Formular – jedes Formular mit *Erinnerungen schicken* (z. B. das Sicherheitsblatt; N4), je Familie und Formular eine Mail mit der Vorlage des Formulars –, alle 7 Tage, höchstens 4-mal, für Veranstaltungen in den nächsten 60 Tagen; danach eine Benachrichtigung „fehlt noch“ an das Team | täglich 18:00 · Freigabe |
| Informationen vor der Veranstaltung | Vorlage *Informationen zur Veranstaltung* an alle Teilnehmenden (bzw. ihre Erziehungsberechtigten) | 14 Tage davor · Freigabe |
| Veranstaltung abschließen | angemeldete Teilnehmende werden zu „Teilgenommen“ | 1 Tag danach · Freigabe |
| Hinweis: Kind wird 14 | eine Benachrichtigung pro Kind an das Team | täglich 07:00 · automatisch |

Solange *Kinder und Erziehungsberechtigte verwenden* aus ist ([Familien](families.md)), plant *Hinweis: Kind wird 14* nichts, und
*Saison starten* schlägt keine nächste Rolle vor; die Mails aller Automatisierungen gehen an die Person selbst.

Ein Rechnungslauf nennt keine bestimmte Rate, denn er läuft für die Veranstaltung, mit der er gestartet wird: Seine Einstellung
*Rate* ist die Stelle im Ratenplan dieser Veranstaltung – *1. Rate*, *2. Rate*, *3. Rate* oder *Letzte Rate*, in der Reihenfolge des
Plans. Die Erinnerungen an Formulare wählen ihr Formular über den Namen; an ein gewähltes Formular wird nur erinnert, solange es *Erinnerungen schicken* hat (N4).

### Rechnungsläufe von Installationen vor 0.31

Bis Version 0.30 war die Einstellung *Rate* der interne Schlüssel einer Rate: Die Standard-Automatisierung *Anzahlungsrechnungen* hatte
`deposit`, *Restzahlungsrechnungen* hatte `balance`. Seit 0.31 bekommt jede neue Rate ihren Schlüssel aus ihrem Namen (eine Rate
*Anzahlung* bekommt `anzahlung`). In einem Ratenplan, der seither angelegt wurde, findet die alte Einstellung darum nichts, und die
Automatisierung plant keine Rechnung. Die Einstellung erscheint als *Bisherige Einstellung (deposit)*.

**Das Update auf 0.33 stellt das selbst um:** Wo *Anzahlungsrechnungen* noch `deposit` und *Restzahlungsrechnungen* noch `balance`
haben – genau die Einstellung, mit der die Installation gekommen ist –, wird daraus *1. Rate* bzw. *Letzte Rate*, wie bei einer neuen
Installation. Sonst ändert sich an der Automatisierung nichts (Auslöser, Ausführung, *Senden*, ein- oder ausgeschaltet).

```text
Standard-Automatisierung „Anzahlungsrechnungen“, Einstellung Rate
        │
        ├── noch „deposit“ (wie vor 0.31 installiert) ──► 1. Rate   (vom Update umgestellt)
        ├── ein anderer, selbst gewählter Schlüssel ─────► bleibt, angezeigt als „Bisherige Einstellung (…)“
        └── schon eine Stelle (1., 2. … letzte) ─────────► bleibt

„Restzahlungsrechnungen“: „balance“ ──► Letzte Rate; alles andere bleibt.
Eigene Automationen mit einem Rechnungslauf bleiben immer, wie sie sind.
```

Beispiel: Das Ferienlager hat den Ratenplan *Anzahlung* 100,00, *Zweite Rate* 100,00 und *Restbetrag*. Vor dem Update fanden
*Anzahlungsrechnungen* (`deposit`) und *Restzahlungsrechnungen* (`balance`) in diesem Plan keine Rate. Nach dem Update verrechnen sie
*Anzahlung* und *Restbetrag*.

Gut zu wissen:

- **Warum nur die unveränderte Voreinstellung:** Eine selbst gewählte Einstellung sagt, was Sie wollten; Kasmin rät nicht, welche Stelle
  im Plan damit gemeint ist. Eigene Automationen werden nie geändert. Solche Einstellungen funktionieren weiter, solange es eine Rate mit
  diesem Schlüssel gibt; wählen Sie in der Automatisierung eine Stelle, damit sie für jede Veranstaltung passt.
- **Grenze:** Die Stelle zählt in der Reihenfolge des Plans. Beginnt ein Plan mit einer anderen Rate – z. B. einem Mitgliedsbeitrag vor
  der Anzahlung –, ist *1. Rate* diese; wählen Sie dann in *Anzahlungsrechnungen* die *2. Rate*. Ebenso am Ende: Folgt auf den
  Restbetrag noch eine Rate (z. B. ein Busbeitrag), ist *Letzte Rate* diese – prüfen Sie nach dem Update *Restzahlungsrechnungen*, wenn
  ein Plan von Ihnen so aussieht. Standardmäßig bitten beide Automationen um Freigabe, bevor sie etwas senden, und die Freigabe zeigt die Rate jeder
  Rechnung.
- **Vorteil:** Eine Automation passt zu jeder Veranstaltung und jeder Sprache, egal wie die Raten heißen.

Das Update stellt einmal um; ein weiterer Lauf ändert nichts.

## Angebote im Portal

Wird ein Platz angeboten, sieht ihn die erziehungsberechtigte Person auf der Seite des Kindes mit **Platz annehmen** und
**Absagen**. Annehmen bucht den Platz (oder macht daraus eine Anfrage, wenn die Veranstaltung Anmeldungen von Hand bestätigt);
bei einer Absage oder ohne Antwort geht er an die nächste Person auf der Warteliste.
