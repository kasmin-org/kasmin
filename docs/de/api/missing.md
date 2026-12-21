# Was fehlt

## Was derzeit fehlt

Neue Funktionen kommen vorerst nur in die Oberfläche, damit die Entwicklung schneller vorangeht. REST und MCP folgen später; was es dort schon
gibt, bleibt nutzbar. REST und MCP bieten immer dasselbe. Gegenüber der Oberfläche fehlt derzeit:

- **Mehrere auf einmal ändern** (seit 0.66): Kostenstelle oder Konto von Buchungen nachträglich ändern, mit dem Vermerk an der
  Buchung, und eine Eigenschaft für mehrere Anmeldungen, Personen, Auslagen oder Lieferantenrechnungen zugleich setzen. Einzelne
  Änderungen, die es schon gab (`PATCH /participations/{number}`, Personen, Auslagen), gehen weiter einzeln.
- **Berichte der Bilanz:** `GET /accounting/reports/balance`, `income` und `fixed_assets` antworten auch, solange *Anlagen und
  Abgrenzungen* (`use_balance_sheet`) aus ist; auf der Seite und im Berichtspaket erscheinen sie nur damit.

## Vergleich: Verwaltung, REST und MCP

Legende: ja / teils / nein / entfällt (absichtlich nur in der Verwaltung). MCP-Tools rufen die REST-API auf, MCP kann also nie mehr
als REST; was REST anbietet und MCP absichtlich nicht (Dateien, Geheimnisse von Webhooks), steht im Abschnitt zu MCP.

| Bereich | Browser | REST | MCP | Lücke |
|---|---|---|---|---|
| Personen: suchen, lesen, anlegen, ändern | ja | ja | ja | – |
| Kontaktdaten, die erziehungsberechtigte Person | ja | ja | ja | – |
| Anmeldung einer Person: Stand, Notfall-Sperre | ja | ja (Sperre mit `logins:write`; Sperren und Aufheben: ein Token für KI-Assistenten braucht zusätzlich approvals:decide) | ja (wie REST) | – |
| Erziehungsberechtigte Person wechseln, Adresse, Notfallkontakte | ja | ja (Notfallkontakte brauchen health:read) | ja (wie REST; ein Token für KI-Assistenten nur mit „Alle Daten“) | – |
| Doppelte Einträge: anführen, zusammenführen, als verschieden markieren | ja | ja | ja | – |
| Mitgliedschaften einer Person (Art zuweisen) | ja | ja | ja | – |
| Mitgliedschaft für die Dauer einer Veranstaltung (Art je Rolle, Zustimmung), Mitgliedsrabatt einer Rolle | ja | ja | ja | – |
| Mitgliedsarten | ja | ja | ja | – |
| Stammdatenfelder: Felder, Werte, Filter, automatische Nummern | ja | ja | ja | – |
| Schlüssel der Installation sichern | ja | nein | nein | n/a: bewusst nur in der Verwaltung (siehe [System](../installation/backup.md#warum-nicht-über-die-rest-api-oder-mcp)) |
| Rollen: anführen, einer Person zuweisen | ja | ja (nicht die Rolle Administration; ein Token für KI-Assistenten braucht zusätzlich approvals:decide) | ja (wie REST) | – |
| Newsletter: Einstellungen, Eingetragene, Person eintragen | ja | ja | ja | – |
| Gruppen, Mitglieder | ja | ja | ja | – |
| Warteliste einer Gruppe | ja | nein | nein | beide |
| Veranstaltungsreihen, Veranstaltungsvorlagen | ja | ja | ja | – |
| Veranstaltende Person, Recht „eigene Veranstaltungen anlegen“ | ja | ja (ein Token ist Administrator:in: jede Person) | ja | der Schalter einer Rolle nur in der Verwaltung, wie alle ihre Rechte |
| Wiederkehrende Termine: wiederholen, für mehrere Termine ändern, neue Regel, einzelne Veranstaltungen | ja | ja | ja | – |
| Kalender-Feeds, Terminliste für Websites | ja | ja (Adressen) | ja (wie REST) | – |
| Veranstaltungen: Grunddaten, Rollen | ja | ja | ja | – |
| Veranstaltungen: absagen, findet doch statt | ja | ja (`POST /events/{id}/cancel` mit den Anzahlungen; `POST /events/{id}/reinstate`; ein `PATCH /events/{id}` des Status nach oder von `cancelled` wird abgelehnt) | ja (`cancel_event`, `reinstate_event`) | – |
| Veranstaltungen: Sitzplätze im Bus | ja | ja | ja | – |
| Veranstaltungen: Preise, Raten, Dokumente | ja | ja (Bild in der Verwaltung) | teils (Dokumente: anführen, herunterladen und löschen) | MCP: Dokumente hochladen |
| Anmeldung, Teilnehmende, Bus | ja | ja | ja | – |
| Angebote, Reserveplätze, und Vorrang auf der Warteliste | ja | ja (die Gründe werden nur geschrieben, nicht gelesen) | ja (wie REST) | – |
| Gruppen, Zimmer, Dienste einer Veranstaltung | ja | ja | ja | – |
| Listen einer Veranstaltung (Teilnehmende, Anwesenheitsliste, Bus, Küche …) | ja | ja (JSON und Dateien; Gesundheitslisten brauchen health:read) | ja (JSON und Dateien; Gesundheitslisten wie REST, ein Token für KI-Assistenten nur mit „Alle Daten“) | – |
| Teilnahmebestätigung (PDF) | ja | nein | nein | REST |
| Formulare: Definition | ja | ja | ja | – |
| Formulare: Antworten einer Person | ja | ja | ja (vertrauliche Antworten wie REST, ein Token für KI-Assistenten nur mit „Alle Daten“) | – |
| Öffentliche Formulare und ihre Einsendungen | ja | teils (lesen, annehmen, ablehnen) | teils (wie REST) | REST und MCP: ein öffentliches Formular anlegen und ändern |
| Rechnungen: anführen, lesen, PDF, Zahlung erfassen | ja | ja | ja | – |
| Rechnungen: ausstellen, senden, stornieren/Gutschrift, Einzelrechnung | ja | ja | ja | – |
| Ermäßigter Platz | ja | ja (braucht zusätzlich `finance:write`) | ja (wie REST) | – |
| Rechnungen an Organisationen des Adressbuchs (Einzelrechnung, ihre Rechnungen und Guthaben) | ja | ja | ja | – |
| Zahlungen: anführen, Bankimport, zuordnen | ja | teils (anführen, Bankimport, zuordnen) | teils (wie REST; Bankimport als CSV) | REST und MCP: aufteilen, ein Guthaben verwenden |
| Rückzahlungen, Guthaben | ja | ja | ja | – |
| Rechnungsarchiv | ja | ja (lesen; Import in der Verwaltung) | ja (lesen) | – |
| Buchhaltung: Kontenplan, Kostenstellen, Fonds, Umbuchungen zwischen Fonds | ja | ja | ja | – |
| Buchhaltung: Perioden, Umlageschlüssel, Abschluss, Wiedereröffnen | ja | ja | ja | – |
| Buchhaltung: Buchungen (eingeben, stornieren), Journal | ja | ja (Belegdatei als Download) | ja (Belegdatei bis 8 MB) | MCP: einen Beleg hochladen |
| Buchhaltung: Bank- und Kassakonten, Berichte | ja | ja (JSON, CSV, XLSX, PDF) | ja (Tabelle) | n/a für MCP: Dateien |
| Buchhaltung: Berichtspaket, Export für die Steuerberatung | ja | ja (JSON, PDF, CSV) | ja (Tabellen) | n/a für MCP: Dateien |
| Buchhaltung: Schalter (Buchhaltung verwenden, Kostenstellen, Fonds), Vier-Augen-Prinzip der Auslagen, Aufbewahrung von Belegen und IBAN-Kopien | ja | ja (`use_accounting` allein auch mit `finance:write`; Vier-Augen-Prinzip: ein Token für KI-Assistenten braucht zusätzlich `approvals:decide`; Aufbewahrungsfristen nur lesen) | ja (wie REST: `update_settings`) | REST und MCP: Aufbewahrungsfristen (bewusst nur in der Verwaltung, Q42) |
| Buchhaltung: Budgets (je Kostenstelle und je Konto, aus der vorigen Periode übernommen), die Periode eines gebuchten Tages | ja | ja | ja | – |
| Buchhaltung: Anzahlungen (Liste, anhalten, ins Ergebnis buchen) | ja | ja (ins Ergebnis buchen: zusätzlich `approvals:decide`) | ja (wie REST) | – |
| Noch nicht zugeordnete Zahlungen: auf ein anderes Konto buchen, ignorieren | ja | ja (`POST /payments/{id}/book-elsewhere`, `POST /payments/{id}/ignore`) | ja (wie REST) | – |
| Auslagen | ja | ja (ohne Belegdateien; SEPA-Datei als Text mit `finance:sepa`) | ja (wie REST, IBAN maskiert) | MCP: keine Dateien |
| Adressbuch (Organisationen), Eingangsrechnungen | ja | ja (ohne Rechnungsdateien; SEPA-Datei als Text mit `finance:sepa`) | ja (wie REST, IBAN maskiert) | REST und MCP: Rechnungsdatei, Fälligkeit ändern |
| Anlagen, Abschreibungen | ja | ja | ja | – |
| Zahlungsausgänge des Kontoauszugs: zuordnen, buchen, ignorieren, nicht auf dem Auszug | ja | ja | ja | – |
| Mailvorlagen: lesen, Vorschau, anlegen, ändern | ja | ja | ja | – |
| Versionen von Mailvorlagen, wiederherstellen | ja | ja | ja | – |
| Aussendungen: anlegen, ändern, löschen, Dateien anhängen, vorbereiten, freigeben | ja | ja | ja | – |
| Gesendete Mails, unzustellbare Adressen | ja | ja | ja | – |
| Mails, die auf eine Freigabe warten: anführen, freigeben, verwerfen | ja | ja (entscheiden braucht zusätzlich approvals:decide) | ja (wie REST) | – |
| Briefe für Personen ohne E-Mail (Zu drucken), Adressetiketten | ja | ja (Briefe, PDF, als gedruckt markieren, Etiketten als PDF; das PDF im Hintergrund mit eigenem Aufruf zum Markieren) | teils (anführen, als gedruckt markieren; das PDF im Hintergrund: starten, Stand, weitermachen, herunterladen bis 8 MB, als gedruckt markieren) | entfällt für MCP: die Dateien von `GET /letters/pdf` und `GET /labels` |
| Mailkonten, Absenderprofile | ja | teils (Absenderprofile) | teils (Absenderprofile) | entfällt für Konten und Passwörter |
| Automatisierungen: lesen, ändern, Probelauf, ausführen, Freigaben | ja | ja | ja | – |
| Eigene Automatisierungen: anlegen, löschen | ja | ja (Einstellungen zur Freigabe: ein Token für KI-Assistenten braucht zusätzlich approvals:decide) | ja (wie REST) | – |
| Veranstaltung mit ihren Teilnehmenden kopieren (mit Vorschau), Zeitplan einer Veranstaltung | ja | ja | ja | – |
| Import von Personen | ja | ja | ja | – |
| Statistik, Zahlen des Dashboards | ja | ja | ja | – |
| Einstellungen | ja | ja (expense_four_eyes: ein Token für KI-Assistenten braucht zusätzlich approvals:decide; Einstellungen, die etwas löschen oder Geld oder Daten umleiten, nur in der Verwaltung) | ja (wie REST) | – |
| Audit-Protokoll (mit den Kategorien und ihrem Filter) | ja | ja | ja | – |
| Einwilligungen, Löschanfragen, Datenexport, anonymisieren | ja | ja (Lauf zur Aufbewahrung in der Verwaltung) | ja (Export mit Gesundheitsdaten wie REST; ein Token für KI-Assistenten nur mit „Alle Daten“) | – |
| Benachrichtigungen (eigene Abonnements) | ja | entfällt (nur in der Verwaltung) | nein | gehören der angemeldeten Person |
| Webhooks | ja | ja | teils (anführen, umbenennen, Ereignisse, schalten, löschen) | entfällt für MCP: anlegen, Adresse und Signatur-Geheimnis (absichtlich nicht für einen Assistenten) |
| API-Tokens, Systemstatus, Datensicherungen, Update, Upgrade | ja | nein | nein | entfällt (absichtlich nur in der Verwaltung) |
| Portal (eigene Daten, Kinder, Sicherheitsblatt) | ja | entfällt | entfällt | entschieden: Die API ist nur für die Verwaltung gedacht |
