# Datenschutz: Datenauskunft, Löschung und Protokoll

## Wofür ist das?

Wer personenbezogene Daten verwaltet, muss auf Anfragen antworten können: Welche Daten haben Sie über mich? Bitte löschen Sie sie.
Dazu hilft Kasmin mit drei Dingen: der **Datenauskunft** (eine Kopie der Daten einer Person), der **Löschung** (Anonymisieren)
und dem **Audit-Protokoll**, das festhält, wer wann was getan hat. Dazu kommen Aufbewahrungsfristen, nach denen Kasmin vertrauliche
Daten von selbst löscht.

*Administration → Löschung und Aufbewahrung* ist für Rollen mit dem Recht *Datenschutz und Einwilligungen – Bearbeiten* (voreingestellt
*Administration* und *Vorstand*). Die Datenauskunft auf der Seite der Person ist nur für *Administration*.

## Beispiel

Beim **Elternverein Volksschule Musterstadt** schreibt Sabine Muster: „Meine Tochter ist längst erwachsen und aus der Schule, bitte
löschen Sie meine Daten.“ Die Schriftführerin schickt Sabine zuerst die Kopie ihrer Daten und prüft dann die Löschung: Die Rechnungen
der letzten sieben Jahre müssen bleiben, der Rest wird gelöscht. Sie anonymisiert Sabine und teilt ihr das mit. Der Name bleibt auf
den alten Rechnungen; alles andere ist weg. Im Audit-Protokoll steht, dass und von wem anonymisiert wurde.

## So geht’s

### Die Datenschutzerklärung verlinken

*Administration → Organisation → Adresse der Datenschutzerklärung*, zum Beispiel `https://www.example.org/datenschutz`. Jedes
öffentliche Formular und die Registrierung fragen nach dem Häkchen *Ich habe die Datenschutzerklärung gelesen …*; mit der Adresse ist
das Wort ein Link. Fehlt sie, warnt der [Systemstatus](system.md).

### Eine Datenauskunft erstellen

1. *Personen → Person*, Seite der Person: **Daten herunterladen** (nur Administration). Die Person selbst findet dieselbe Datei im
   Portal unter *Kopie meiner Daten*.
2. Schicken Sie ihr die Datei sicher; sie enthält vertrauliche Daten.

Die Datei (JSON) enthält die Person und ihre Kinder, jeweils mit Adresse, Notfallkontakten, Stammdatenfeldern, Mitgliedschaften,
Gruppen, Anmeldungen samt den Gründen für Platzangebot, Preis oder Stornierung, ausgefüllten Formularen und Einwilligungen; dazu die
erziehungsberechtigte Person, die Rechnungen, die sie zahlt, die gesendeten Mails und die Angaben zur Anmeldung (Adressen mit Zeitpunkt
der Bestätigung, letzte Anmeldung, Sperre). Jedes Herunterladen steht im Protokoll.

Den [persönlichen Bereich des Dashboards](dashboard.md#das-dashboard-anpassen) (Notizen, Aufgaben) sieht nur die Person selbst: Er steht nur in
der Datei, die sie im Portal herunterlädt. Ihre Datei sagt nur, dass es ihn gibt.

**Notfallkontakte** (zum Beispiel Großeltern auf einem Gesundheitsbogen) haben ebenfalls ein Recht auf Auskunft. Ihre E-Mail-Adresse ist
freiwillig und nur dafür da: Eine Anfrage von genau dieser Adresse kann ohne Ausweis beantwortet werden.

### Eine Löschanfrage bearbeiten

Eine Person beantragt die Löschung im Portal (*Meine Daten löschen*) oder mit dem Link in jeder Mail. Eine gesperrte Person tut es
per Mail oder Brief.

1. *Administration → Löschung und Aufbewahrung*: Offene Anfragen stehen oben. Zu jeder gibt es **Prüfen**.
2. Die Seite zeigt, was **gelöscht wird** (Kontaktdaten, Zugang, Formularangaben samt Gesundheitsbögen, Stammdatenfelder samt
   Mitgliedsnummer, eingetragene Notfallkontakte, Mails, Verbindungen zu Familie und Gruppen) und was **bleibt**, mit dem Grund:
   - Rechnungen in der gesetzlichen Aufbewahrungsfrist (Voreinstellung 7 Jahre); der Name bleibt auf der Rechnung;
   - Teilnahmen, anonymisiert, für Statistiken (Geburtsjahr, Rolle, Jahr);
   - Einwilligungen als Nachweis;
   - das Audit-Protokoll; ältere Einträge können noch den früheren Namen nennen.
3. Tragen Sie bei Bedarf den **Grund** ein und klicken Sie auf **Jetzt anonymisieren**. Das lässt sich nicht rückgängig machen.
4. Informieren Sie die Person selbst.

Anonymisieren ersetzt den Namen, kürzt das Geburtsdatum auf das Jahr, löscht den Rest und beendet jede Anmeldung der Person. Der Name
verschwindet auch aus Importprotokollen, Plänen der Automatisierungen und Benachrichtigungen. Datensicherungen enthalten die Daten,
bis sie ablaufen.

Kasmin verweigert das Anonymisieren, solange die Person

- noch eine **Rolle** hat: Entziehen Sie sie zuerst;
- noch **erziehungsberechtigt** ist: Tragen Sie auf der Seite jedes Kindes mit *Erziehungsberechtigte Person wechseln* eine andere
  ein. Mit dem 18. Geburtstag des Kindes endet die Erziehungsberechtigung von selbst.

### Einwilligungen und Abmeldungen finden

Kasmin hält jede Einwilligung zum Newsletter, jede Abmeldung, Löschanfrage und erledigte Löschung mit Datum und Quelle fest. Sie stehen
auf der Seite der Person unter *Einwilligungen und Abmeldungen*; wer den Newsletter bekommt, zeigt der Filter *Newsletter* in der
Personenliste. Einen eigenen Menüpunkt gibt es nicht.

### Das Audit-Protokoll lesen

*Administration → Audit-Protokoll* (Rollen mit dem Recht *Protokoll*, siehe [Rollen](roles.md)). Jede Zeile zeigt Zeit, Kategorie,
Aktion, Akteur und Objekt; die Details nennen Änderungen, IP-Adresse und die Kennung der Anfrage. Filtern Sie nach **Kategorie**,
**Aktion beginnt mit** (zum Beispiel `login.`), **Akteur** und Datum. Das Protokoll lässt sich weder ändern noch löschen.

## Das Audit-Protokoll

Es hält jede Änderung, Anmeldung, jede versendete Mail, jeden Export, jeden schreibenden Zugriff über die Schnittstellen, jeden Lauf
einer Automatisierung und jede Anonymisierung fest. Jeder Eintrag hat **genau eine von zehn Kategorien**. Eine Rolle sieht die Kategorien
der Bereiche, die sie sehen darf (in Liste, Filter, Export und über die Schnittstellen; wer mehrere Rollen hat, sieht, was sie zusammen öffnen):

| Kategorie | Gehört zum Bereich | Beispiele |
|---|---|---|
| Anmeldung und Sicherheit | Einstellungen | An- und Abmeldungen, Sperren, API-Tokens, Rollen |
| Personen und Mitgliedschaften | Personen und Gruppen | Änderungen an Personen, Gruppen, Mitgliedschaften, Importe |
| Veranstaltungen und Anmeldungen | Veranstaltungen | Veranstaltungen, Preise, Anmeldungen, Wartelisten, Listen ohne Gesundheitsdaten |
| Formulare | Formulare | Formulare und ausgefüllte Angaben ohne vertrauliche Felder |
| Gesundheitsdaten | Gesundheitsdaten | Gesundheitsbögen gelesen oder geändert, Notfallkontakte, Listen mit Gesundheitsdaten |
| Finanzen und Buchhaltung | Finanzen | Rechnungen, Zahlungen, Buchungen, Berichte, geöffnete Belege |
| Mail und Aussendungen | Aussendungen und Mailprotokoll | Vorlagen, Aussendungen, Newsletter |
| Automatisierungen und Freigaben | Automatisierungen | Änderungen, Anfragen, Freigaben, Läufe |
| Datenschutz | Datenschutz und Einwilligungen | Löschanträge, Datenauskünfte, Anonymisierungen |
| Einstellungen und System | Einstellungen | Einstellungen, Mailkonten, Sicherungen, Updates |

Ein Beispiel: Eine Rolle, die *Finanzen* und *Datenschutz* sieht, liest die Buchung und die Datenauskunft, aber nicht die Anmeldungen
und nicht das Öffnen eines Gesundheitsbogens. Die Rolle *Leitung* sieht das Protokoll nur im Verlauf der Anmeldungen ihrer eigenen
Veranstaltungen, nie die Seite *Audit-Protokoll*. Ein API-Token liest die Kategorien der Bereiche, die es lesen darf: Neben `audit:read`
braucht es `people:read` (Personen, Formulare, Datenschutz), `events:read`, `health:read`, `finance:read`, `mail:read` oder
`automations:read`, und `settings:write` für Anmeldung und Sicherheit sowie für das System ([REST-API (englisch)](../../api/rest.md#account)).

Das Protokoll enthält selbst personenbezogene Daten und wird deshalb knapp gehalten: Nach **30 Tagen** kürzt Kasmin die IP-Adresse auf
ihren Netzwerkteil und den Browser auf seine Art, und Einträge nach **10 Jahren** löscht der nächtliche Lauf. Beide Fristen stellen Sie
unter *Administration → Organisation → Aufbewahrung* ein; ohne Häkchen wird nichts gekürzt oder gelöscht.

## Aufbewahrung

Kasmin löscht jede Nacht von selbst:

- **Gesundheits- und Ausweisdaten aus Formularen** (zum Beispiel Gesundheitsbögen), wenn die letzte Veranstaltung der Person länger
  als die eingestellten Jahre zurückliegt (Voreinstellung 7; *Administration → Organisation → Aufbewahrung*) – außer die Person ist für
  eine kommende Veranstaltung angemeldet. Die Seite *Löschung und Aufbewahrung* zeigt, was fällig ist, und löscht es auf Wunsch sofort
  mit **Jetzt löschen**. Es löscht Antworten, nie Personen.
- **Belegdateien** der Buchhaltung und **IBAN-Kopien** bezahlter Auslagen: siehe [unten](#belege-und-iban-kopien).
- Das **Mailprotokoll** nach der eingestellten Zahl von Jahren (ohne Häkchen: solange es die Person gibt; Mails mit Rechnungen so lange wie die
  Rechnungen).

### Belege und IBAN-Kopien

Kasmin kann Belegdateien und IBAN-Kopien nach einer Frist löschen – nie Buchungen, Beträge oder Texte. Gelöscht wird jede Nacht. Die Fristen stellen Sie unter *Finanzen → Einstellungen → Buchhaltung* ein: für Belegdateien im Abschnitt *Aufbewahrung von Belegen*, für IBAN-Kopien im Abschnitt *Auslagen*.

- **Belegdateien:** Foto oder PDF einer erledigten Auslage (ausbezahlt, gespendet, abgelehnt) und einer eingegebenen Buchung. Sie bleiben die
  eingestellten Jahre (Standard 7), gezählt ab dem Ende des Kalenderjahres, in dem die Periode der Buchung endet. Auslage und Buchung bleiben,
  mit dem Vermerk *Beleg nach der Aufbewahrungsfrist gelöscht am …*. Dateien von Eingangsrechnungen bleiben unbegrenzt.
- **IBAN-Kopien:** die IBAN, die bei der Auszahlung per Bank in die Auslage kopiert wird. Sie wird gelöscht, sobald der Kontoauszug die
  Auszahlung bestätigt, spätestens nach den eingestellten Tagen (Standard 60). Die IBAN, die die Person für Erstattungen gespeichert hat, bleibt.

Beide Fristen lassen sich ausschalten (dann bleibt alles unbegrenzt). Einschalten öffnet einen Dialog mit der Frist. Würde eine Änderung den
nächsten Nachtlauf mehr löschen lassen, zeigt die Seite, was (z. B. *38 Belegdateien und 12 IBAN-Kopien*), und speichert erst, wenn Sie
den genannten Satz eintippen. **Gelöschte Dateien lassen sich nicht wiederherstellen**; die Datensicherungen von Kasmin enthalten keine
Belegdateien. Die gesetzliche Aufbewahrung (in Österreich 7 Jahre) klären
Sie mit Ihrer Steuerberatung.

## Typische Fehler

- **„Diese Person ist noch erziehungsberechtigt …“.** Wechseln Sie zuerst bei jedem Kind die erziehungsberechtigte Person.
- **Eine Löschanfrage soll auch die Rechnungen löschen.** Das geht erst, wenn die gesetzliche Frist vorbei ist; der Name bleibt vorher.
- **Anonymisiert, aber die Datensicherung enthält die Daten.** Das ist richtig; sie verschwinden, wenn die Sicherung abläuft.
- **Eine Rolle sieht „ihre“ Einträge im Protokoll nicht.** Prüfen Sie, ob sie den zugehörigen Bereich sehen darf.

## Verwandte Themen

- [Rollen und Rechte](roles.md)
- [Anmelden](login.md)
- [Portal: Meine Daten](../portal/my-data.md)
- [Kinder und Erziehungsberechtigte](../people/families.md)
