# Datenschutz: Löschung, Aufbewahrung, Audit-Protokoll

## Löschanfragen

Personen können mit dem Link in jeder Mail die Löschung ihrer Daten beantragen oder im Portal: *Meine Daten löschen*, mit dem
Kästchen „Ja, ich beantrage die Löschung meiner Daten.“ (das braucht eine volle Anmeldung, nicht den Link einer Mail; danach zeigt das
Portal das Datum des Antrags). Eine Person, deren Anmeldung gesperrt ist, beantragt sie per Mail oder Brief – ihre Rechte nach der
DSGVO bleiben ([Anmelden](login.md#notfall-sperre)).

*Administration → Löschung und Aufbewahrung* führt die offenen Anfragen an, aus dem Link wie aus dem Portal. **Prüfen** zeigt, was
gelöscht wird (Kontaktdaten, Adresse, Zugang, Formularangaben inkl. Sicherheitsblätter, [Stammdatenfelder](person-fields.md) inkl.
Mitgliedsnummer, die Notfallkontakte, die die Person eingetragen hat, Mails, Verbindungen zu Erziehungsberechtigten und Kindern,
Verbindungen zu Gruppen) und was erhalten bleiben muss, mit dem Grund:

- Rechnungen innerhalb der gesetzlichen Aufbewahrungsfrist (Einstellung, Voreinstellung 7 Jahre) – der Name bleibt auf der Rechnung;
- Teilnahmen, anonymisiert, für Statistiken (Geburtsjahr, Rolle, Jahr);
- das Audit-Protokoll, das nicht geändert werden kann und die Anonymisierung festhält. **Ältere Einträge können noch den früheren
  Namen enthalten** (z. B. bei einer Namensänderung); Datensicherungen enthalten die Daten, bis sie gelöscht werden.

Namen werden auch aus Importprotokollen, Plänen von Automatisierungen, Benachrichtigungen, Webhook-Zustellungen, Antworten und aus
Rechnungen entfernt, deren Aufbewahrungsfrist abgelaufen ist – ebenso Name, IBAN und Verwendungszweck der Zeilen von Kontoauszügen,
die an die Person gezahlt haben (Auslagen, Vorschüsse, Rückzahlungen), sobald ihre Aufbewahrungsfrist abgelaufen ist. Personen mit
einer aktiven Rolle müssen sie zuerst verlieren.

**Jetzt anonymisieren** ersetzt den Namen, kürzt das Geburtsdatum auf das Jahr und löscht den Rest – auch die Anmeldung: jedes
ihrer Felder (gemerktes Gerät, zweiter Faktor, letzte Anmeldung, Sperre, frühe Anmeldung), und alle Sitzungen, Links in Mails,
Anmeldecodes und API-Tokens enden sofort. Das kann nicht rückgängig gemacht werden. Informieren Sie die Person selbst. Für Kinder,
für die die Person gezahlt hat, zahlt ab dann ihre nächste erziehungsberechtigte Person; Antworten, die einmal für die Familie
gegeben wurden, gehen an ein Geschwisterkind bei derselben Veranstaltung (siehe [Familien](families.md)).

Die **Kopie der Daten** (*Personen → (Person) → Daten herunterladen*, im Portal *Kopie meiner Daten*) enthält die Person und die
Kinder, für die sie erziehungsberechtigt ist, jeweils mit Adresse und zahlender erziehungsberechtigter Person, ihre
Erziehungsberechtigten, die Notfallkontakte, die sie eingetragen hat, und die Rechnungen, die sie zahlt. Ihr Abschnitt `login`
enthält die Anmelde-Adressen mit dem Zeitpunkt ihrer Bestätigung, die letzte Anmeldung, ob ein zweiter Faktor verwendet wird, eine
Sperre mit Zeitpunkt und Begründung und eine frühe Anmeldung eines Kindes.

## Aufbewahrung vertraulicher Daten

Angaben aus Formularen mit Gesundheits- oder Ausweisdaten (z. B. das Sicherheitsblatt) werden jede Nacht automatisch gelöscht, wenn die
letzte Veranstaltung der Person länger als die eingestellte Zahl von Jahren zurückliegt (Voreinstellung 7, *Administration → Organisation →
Aufbewahrung*) – außer die Person ist für eine kommende Veranstaltung angemeldet. Die Seite zeigt, was fällig ist, und kann
es sofort ausführen; jede Löschung wird protokolliert. Kommandozeile: `php artisan kasmin:privacy:retention [--dry-run]`.

## Belege und IBAN-Kopien der Buchhaltung

Belegdateien von Auslagen und eingegebenen Buchungen (Voreinstellung 7 Jahre) und die IBAN-Kopien in ausbezahlten Auslagen
(Voreinstellung: die Nacht nach der Auszahlung) haben eigene Aufbewahrungsfristen in *Buchhaltung → Einstellungen →
Buchhaltungseinstellungen*; gelöscht werden nur die Dateien und Kopien, nie Buchungen. Siehe
[Buchhaltung](accounting.md#aufbewahrung-von-belegen-und-iban-kopien).

## Audit-Protokoll

*Administration → Audit-Protokoll* (Administration und Rollen mit dem Recht *Protokoll*): jede Änderung, Anmeldung, Mail, jeder Export, jeder
schreibende API-/MCP-Aufruf, jeder Lauf einer Automatisierung und jede Anonymisierung, mit Zeit, Akteur (Person, API-Token, MCP, Automatisierung,
System), Objekt, IP-Adresse und ID der Anfrage. Filtern Sie nach Aktion (z. B. `login.`), Akteur und Datum. Das Protokoll kann nicht geändert oder
gelöscht werden. Personen haben die Akteursart `person` (bis 0.33 `user`; das Update auf 0.34 hat die alten Einträge geändert). Die
Anmeldung schreibt unter anderem `login.succeeded`, `login.failed`, `address.confirmed_by_login`, `login.locked` und `login.unlocked`
(mit Begründung oder Notiz), `login.early_allowed` und `login.early_withdrawn` ([Anmelden](login.md)).

Das Lesen der Buchhaltung wird vermerkt, wo Daten Kasmin verlassen oder ein Beleg geöffnet wird: `accounting.report_exported` (ein Bericht als
Excel, CSV oder PDF), `accounting.report_pack_created` (das Berichtspaket für die Rechnungsprüfung), `accounting.journal_exported` (der Export
für die Steuerberatung, mit Aufbau und ob Namen dabei waren), `journal.receipt_viewed`, `expense_claim.receipt_viewed` und
`supplier_invoice.receipt_viewed`. Die Rolle
*Rechnungsprüfung* liest das Protokoll selbst nicht mehr: Es enthält Anmeldungen, IP-Adressen und Änderungen an Personen, die nicht zur
Buchhaltung gehören (siehe [Rollen und Rechte](roles.md#rechnungsprüfung)).

Das Protokoll enthält selbst personenbezogene Daten und wird deshalb knapp gehalten: Nach 30 Tagen wird die IP-Adresse auf ihren Netzwerkteil gekürzt und der Browser auf
seine Art (z. B. „Firefox, Windows“), und Einträge, die älter als 10 Jahre sind, löscht der nächtliche Lauf. Beide Fristen werden unter
*Administration → Organisation → Aufbewahrung* eingestellt (0 = nie).

## Einwilligungen und Abmeldungen

*Kommunikation → Einwilligungen und Abmeldungen* führt Einwilligungen zum Newsletter, Abmeldungen, Löschanfragen und erledigte
Löschungen mit Datum und Quelle an.
