# Datenschutz: Löschung, Aufbewahrung, Audit-Protokoll

## Datenschutzerklärung in öffentlichen Formularen

*Administration → Organisation → Adresse der Datenschutzerklärung*, z. B. `https://www.example.org/datenschutz`.
Jedes öffentliche Formular und die Registrierung fragen nach dem Häkchen *Ich habe die Datenschutzerklärung gelesen und bin …
einverstanden*; mit der Adresse ist das Wort *Datenschutzerklärung* ein Link darauf (in einem neuen Tab, damit nichts
Eingegebenes verloren geht). Solange die Adresse fehlt, steht der Text ohne Link, und der [Systemstatus](system.md#systemstatus)
zeigt eine **Warnung**. REST/MCP: `privacy_policy_url` in `PATCH /settings` / `update_settings`. Mehr:
[Öffentliche Formulare und Portal](../events/registration.md#datenschutzerklärung-und-organisation).

*Administration → Organisation → Logo*: ein PNG oder JPG (höchstens 1 MB), das im Kopf des Portals und der öffentlichen
Formulare neben dem Namen der Organisation steht, in jeder Mail und auf Dokumenten, deren Vorlage es zeigt – für alle
sichtbar. *Land der Organisation* wird bei einer neuen Person als Land vorgeschlagen. REST/MCP: `logo` (Base64) und
`organisation_country` ([Details](../events/registration.md#das-logo)).

## Löschanfragen

Personen können mit dem Link in jeder Mail die Löschung ihrer Daten beantragen oder im Portal: *Meine Daten löschen*, mit dem
Kästchen „Ja, ich beantrage die Löschung meiner Daten.“ (das braucht eine volle Anmeldung, nicht den Link einer Mail; danach zeigt das
Portal das Datum des Antrags). Eine Person, deren Anmeldung gesperrt ist, beantragt sie per Mail oder Brief – ihre Rechte nach der
DSGVO bleiben ([Anmelden](login.md#notfall-sperre)).

*Administration → Löschung und Aufbewahrung* führt die offenen Anfragen an, aus dem Link wie aus dem Portal. **Prüfen** zeigt, was
gelöscht wird (Kontaktdaten, Adresse, Zugang, Formularangaben inkl. Sicherheitsblätter, [Stammdatenfelder](../people/person-fields.md) inkl.
Mitgliedsnummer, die Notfallkontakte, die die Person eingetragen hat, Mails, Verbindungen zu Erziehungsberechtigten und Kindern,
Verbindungen zu Gruppen) und was erhalten bleiben muss, mit dem Grund:

- Rechnungen innerhalb der gesetzlichen Aufbewahrungsfrist (Einstellung, Voreinstellung 7 Jahre) – der Name bleibt auf der Rechnung;
- Teilnahmen, anonymisiert, für Statistiken (Geburtsjahr, Rolle, Jahr);
- Einwilligungen als Nachweis (Newsletter, Löschanfrage und die Zustimmung zu einer
  [Mitgliedschaft für die Dauer einer Veranstaltung](../people/memberships.md#die-zustimmung) mit Text, Zeitpunkt und wer sie gegeben
  hat) – sie bleiben bei der anonymisierten Person;
- das Audit-Protokoll, das nicht geändert werden kann und die Anonymisierung festhält. **Ältere Einträge können noch den früheren
  Namen enthalten** (z. B. bei einer Namensänderung); Datensicherungen enthalten die Daten, bis sie gelöscht werden.

Namen werden auch aus Importprotokollen, Plänen von Automatisierungen, Benachrichtigungen, Webhook-Zustellungen und aus
Rechnungen entfernt, deren Aufbewahrungsfrist abgelaufen ist – ebenso Name, IBAN und Verwendungszweck der Zeilen von Kontoauszügen,
die an die Person gezahlt haben (Auslagen, Rückzahlungen), sobald ihre Aufbewahrungsfrist abgelaufen ist. Personen mit
einer aktiven Rolle müssen sie zuerst verlieren.

**Jetzt anonymisieren** ersetzt den Namen, kürzt das Geburtsdatum auf das Jahr und löscht den Rest – auch die Anmeldung: jedes
ihrer Felder (gemerkte Geräte, letzte Anmeldung, Sperre), und alle Sitzungen, Links in Mails,
Anmeldecodes und API-Tokens enden sofort. Das kann nicht rückgängig gemacht werden. Informieren Sie die Person selbst. Antworten,
die einmal für die Familie gegeben wurden, gehen an ein anderes Kind derselben erziehungsberechtigten Person bei derselben
Veranstaltung, sonst werden sie gelöscht (siehe [Kinder und ihre erziehungsberechtigte Person](../people/families.md)).
Name und E-Mail-Adresse der Person verschwinden auch aus den Berichten des
[Update-Verlaufs](#eine-person-anonymisieren).

**Nicht, solange die Person noch erziehungsberechtigt ist**: Ihre Kinder hätten danach keine
erziehungsberechtigte Person mehr. Die Seite, REST und MCP (auch die Vorschau, in `refused`) sagen, für wen und was zu tun ist,
z. B. *Diese Person ist noch erziehungsberechtigt für Kim Esche, Lou Esche … Bitte zuerst auf der Seite jedes Kindes eine andere
erziehungsberechtigte Person eintragen („Erziehungsberechtigte Person wechseln“), dann anonymisieren.* Beispiel: Alex verlangt
die Löschung, Kim (10) und Lou (8) leben bei Sam. Das Sekretariat öffnet die Seite von Kim, *Erziehungsberechtigte Person
wechseln* → Sam, ebenso bei Lou; danach lässt sich Alex anonymisieren. Eine Erziehungsberechtigung endet von selbst mit dem
unter *Organisation → Kinder und Erziehungsberechtigte* eingestellten Alter (Standard 18), eine erziehungsberechtigte Person
erwachsener Kinder wird also sofort anonymisiert. Die Aufbewahrungsfrist der Sicherheitsblätter löscht nur Antworten und
anonymisiert niemanden.

Die **Kopie der Daten** (*Personen → (Person) → Daten herunterladen*, im Portal *Kopie meiner Daten*) enthält die Person und die
Kinder, für die sie erziehungsberechtigt ist, jeweils mit Adresse und erziehungsberechtigter Person, ihre
erziehungsberechtigte Person, die Notfallkontakte, die sie eingetragen hat, und die Rechnungen, die sie zahlt. Ihr Abschnitt `login`
enthält die Anmelde-Adressen mit dem Zeitpunkt ihrer Bestätigung, die letzte Anmeldung
und eine Sperre mit Zeitpunkt und Begründung. Ihr Abschnitt `consents` enthält jede Einwilligung mit
Art, Zeitpunkt, Quelle und Text – auch die Zustimmungen zu einer Mitgliedschaft für die Dauer einer Veranstaltung (Art
`event_membership`, mit der Veranstaltung, `source` *self* oder *other* und wer sie gegeben hat, z. B. eine erziehungsberechtigte
Person).

**Notfallkontakte ohne Zugang** (z. B. Großeltern auf einem Sicherheitsblatt) haben ebenfalls ein Recht auf Auskunft. Ihre
E-Mail-Adresse ist freiwillig; das Sicherheitsblatt erklärt sie mit nur einem Satz: *Optional. Nur nötig, damit die Person eine
Datenauskunft (DSGVO) ohne Ausweis anfordern kann.* Eine Anfrage von genau dieser Adresse kann ohne Ausweis beantwortet werden;
ohne Adresse prüfen Sie die Identität wie sonst auch. Die Adresse wird für nichts anderes verwendet.

## Leerzeichen am Anfang und Ende von Eingaben

Kasmin entfernt Leerzeichen, Tabulatoren, Zeilenumbrüche und unsichtbare Zeichen (geschütztes Leerzeichen, Leerzeichen ohne
Breite, die Byte-Order-Mark einer Tabelle) am **Anfang und Ende** von allem, was eingegeben wird – auf jedem Weg: Verwaltung,
Portal, öffentliche Formulare und Registrierung, REST-API und MCP, Personenimport (auch aus Webling), Bankimport (Name und
Verwendungszweck) und die Werte der [Stammdatenfelder](../people/person-fields.md). Text innerhalb eines Werts bleibt, wie er ist; ein
mehrzeiliger Text verliert nur die leeren Zeilen davor und danach.

Warum: `Kim ` mit einem Leerzeichen am Ende ist ein anderer Name als `Kim` – er wird anders sortiert, die Duplikatsuche
übersieht ihn, und eine E-Mail-Adresse mit Leerzeichen wird beim Anmelden nicht gefunden. Software, die nicht getrimmt hat, hat
genau zu solchen Fehlern geführt.

| Eingegeben | Gespeichert |
|---|---|
| `␣Kim␣` | `Kim` |
| `anna@example.org␣` (mit Leerzeichen kopiert) | `anna@example.org` |
| `Erste Zeile↵Zweite Zeile↵↵` | `Erste Zeile↵Zweite Zeile` |

**Nicht getrimmt**, weil ein Leerzeichen zum Wert gehören kann:

- Passwörter und Passphrasen (Mailserver, Verschlüsselung der Datensicherung, Schlüsselsicherung) – der **API-Schlüssel von
  Webling** beim Import wird aber getrimmt: Ein solcher Schlüssel hat nie ein Leerzeichen, und einer, der mit einem
  Leerzeichen am Ende kopiert wurde, wurde von Webling abgelehnt;
- die Texte *dann dieser Text* und *sonst dieser Text* einer Bedingung (*Bedingung einfügen*) in einer Mailvorlage: Sie
  werden in einen Satz eingesetzt, und `␣und deine Geschwister` braucht sein Leerzeichen;
- Mailvorlagen und Aussendungen im Editor (ihr HTML bleibt, wie es geschrieben wurde).

Während Sie tippen, ändert sich im Feld nichts; getrimmt wird beim Speichern. Ein Feld, das nur Leerzeichen enthält, gilt als
leer (ein Pflicht-Name fehlt dann).

## Aufbewahrung vertraulicher Daten

Angaben aus Formularen mit Gesundheits- oder Ausweisdaten (z. B. das Sicherheitsblatt) werden jede Nacht automatisch gelöscht, wenn die
letzte Veranstaltung der Person länger als die eingestellte Zahl von Jahren zurückliegt (Voreinstellung 7, *Administration → Organisation →
Aufbewahrung*) – außer die Person ist für eine kommende Veranstaltung angemeldet. Die Seite zeigt, was fällig ist, und kann
es sofort ausführen; jede Löschung wird protokolliert. Kommandozeile: `php artisan kasmin:privacy:retention [--dry-run]`.

## Belege und IBAN-Kopien der Buchhaltung

Belegdateien von Auslagen und eingegebenen Buchungen (Voreinstellung 7 Jahre) und die IBAN-Kopien in ausbezahlten Auslagen
(Voreinstellung: sobald der Kontoauszug die Auszahlung bestätigt, spätestens nach 60 Tagen) haben eigene Aufbewahrungsfristen in *Finanzen → Einstellungen →
Buchhaltung*; gelöscht werden nur die Dateien und Kopien, nie Buchungen. Siehe
[Buchhaltung](../accounting/chart-of-accounts.md#aufbewahrung-von-belegen-und-iban-kopien).

## Audit-Protokoll

*Administration → Audit-Protokoll* (Administration und Rollen mit dem Recht *Protokoll*): jede Änderung, Anmeldung, Mail, jeder Export, jeder
schreibende API-/MCP-Aufruf, jeder Lauf einer Automatisierung und jede Anonymisierung, mit Zeit, Akteur (Person, API-Token, MCP, Automatisierung,
System), Objekt, IP-Adresse und ID der Anfrage. Filtern Sie nach Kategorie, Aktion (z. B. `login.`), Akteur und Datum. Das Protokoll kann nicht geändert oder
gelöscht werden. Personen haben die Akteursart `person`. Die
Anmeldung schreibt unter anderem `login.succeeded`, `login.failed`, `address.confirmed_by_login`, `login.locked` und `login.unlocked`
(mit Begründung oder Notiz), `login.early_allowed` und `login.early_withdrawn` ([Anmelden](login.md)).

Das Lesen der Buchhaltung wird vermerkt, wo Daten Kasmin verlassen oder ein Beleg geöffnet wird: `accounting.report_exported` (ein Bericht als
Excel, CSV oder PDF), `accounting.report_pack_created` (das Berichtspaket für die Rechnungsprüfung), `accounting.journal_exported` (der Export
für die Steuerberatung, mit Aufbau und ob Namen dabei waren), `journal.receipt_viewed`, `expense_claim.receipt_viewed` und
`supplier_invoice.receipt_viewed`; über die REST-API und MCP auch jedes PDF einer Rechnung (`invoice.pdf_downloaded`), Dokument
einer Veranstaltung (`event.document_downloaded`) und Briefe- oder Etiketten-PDF (`letters.pdf_downloaded`,
`labels.pdf_downloaded`), siehe [API](../api/ai-assistants.md#dateien-über-mcp). Die Rolle
*Rechnungsprüfung* liest nur den Teil des Protokolls, der die Buchhaltung betrifft – die Kategorie *Finanzen und Buchhaltung* –, nicht
die Anmeldungen, IP-Adressen und Änderungen an Personen (siehe [Rollen und Rechte](roles.md#rechnungsprüfung)).

### Kategorien des Protokolls

Jeder Eintrag hat **genau eine Kategorie**. Kasmin vergibt sie beim Schreiben aus seiner Aktion, und sie ändert sich nie. Die Liste
filtert nach Kategorie (*Kategorie*, mehrere zugleich), die Details zeigen sie, und das Recht *Protokoll* einer Rolle gilt für die
Kategorien der Bereiche, die die Rolle sehen darf ([Rollen und Rechte](roles.md#protokoll-die-kategorien-der-bereiche)).

| Nr. | Kategorie (Schlüssel) | Was dazugehört – Beispiele für Aktionen |
|---|---|---|
| 1 | Anmeldung und Sicherheit (`security`) | An- und Abmeldungen (`login.succeeded`, `login.failed`, `logout`), Anmeldeadressen (`address.changed`), API-Tokens (`api.token_created`, `api.auth_failed`), Rollen und wer sie hat (`Role.updated`, `RoleAssignment.created`), *Ansehen als* im Portal, das Sichern des Schlüssels der Installation (`system.key_shown`, `system.key_downloaded`) |
| 2 | Personen und Mitgliedschaften (`people`) | Personen und ihre Kontaktdaten (`Person.updated`, `ContactPoint.created`), Erziehungsberechtigte, Gruppen und ihre Mitglieder, Mitgliedschaften und Mitgliedsarten, eigene Felder, zusammengeführte Doppelte, Importe von Personen |
| 3 | Veranstaltungen und Anmeldungen (`events`) | Veranstaltungen, Reihen, Preise und Raten, Anmeldungen und ihr Stand (`Participation.updated`, `participation.offered`), Wartelisten, Einteilungen, Listen ohne Gesundheitsdaten (`list.exported`), Statistiken |
| 4 | Formulare (`forms`) | Formulare und ihre Felder, ausgefüllte Formulare ohne vertrauliche Felder (`form.saved`), öffentliche Formulare |
| 5 | Gesundheitsdaten (`health`) | Lesen und Ändern von Sicherheitsblättern und Gesundheitsdaten: Formulare mit vertraulichen Feldern gespeichert oder geöffnet (`form.saved`, `form.viewed`), Listen mit Gesundheitsdaten angesehen oder exportiert (`list.viewed`, `list.exported`), die Mappe der Veranstaltung, Notfallkontakte (`EmergencyContact.created`, `person.emergency_contacts_viewed`), Erinnerungen an fehlende Sicherheitsblätter |
| 6 | Finanzen und Buchhaltung (`finance`) | Rechnungen, Zahlungen, Rückzahlungen, Buchungen (`journal.posted`), Perioden, Budgets (`Budget.created`, `period.budgets_copied`), Kontenplan, Kostenstellen, Fonds, Auslagen, Lieferant:innen, Anlagen, Bankabgleich, Berichte und Exporte (`accounting.report_exported`), geöffnete Belege, Vorlagen für Rechnungen und Briefe (`DocumentTemplate.updated`) |
| 7 | Mail und Aussendungen (`mail`) | Mailvorlagen, Aussendungen, fehlgeschlagene Mails und ungültige Adressen, der Newsletter und seine Anmeldungen |
| 8 | Automatisierungen und Freigaben (`automations`) | Automatisierungen geändert, Läufe angefragt, freigegeben, abgelehnt und ausgeführt (`automation.executed`) |
| 9 | Datenschutz (`privacy`) | Einwilligungen, Löschanträge, Datenexporte einer Person (`privacy.data_exported`), Anonymisierungen, Löschungen nach der Aufbewahrungsfrist |
| 10 | Einstellungen und System (`system`) | Einstellungen, Mailkonten und Absender, Sicherungen, Updates (`system.updated`), Webhooks und jede Aktion, die Kasmin nicht kennt (z. B. einer älteren Version) |

Zwei Aktionen hängen davon ab, worum es geht, wie der Eintrag sagt:

- **Vertrauliche Daten:** Ein Formular speichern und unverändert bestätigen ist *Formulare* – aber
  *Gesundheitsdaten*, wenn das Formular vertrauliche Felder hat (das Sicherheitsblatt). Eine Liste exportieren ist *Veranstaltungen* – aber
  *Gesundheitsdaten* bei einer vertraulichen Liste (Notfallkontakte, Küche …).
- **Exporte einer Tabelle** (`table.exported`) gehören zum Bereich der Seite: der Export der Rechnungen zu *Finanzen und Buchhaltung*, der
  Personen zu *Personen und Mitgliedschaften*; ein Export des Protokolls selbst ist *Einstellungen und System*.

Beispiel: Eine Rolle sieht nur *Finanzen und Buchhaltung* und *Datenschutz*. Von diesen fünf Einträgen sieht sie den zweiten, dritten
und fünften:

```text
10:02  login.succeeded                       1 Anmeldung und Sicherheit   ✗ nicht sichtbar
10:05  journal.posted (B-2027-41)            6 Finanzen und Buchhaltung   ✓
10:09  table.exported (Rechnungen)           6 Finanzen und Buchhaltung   ✓
10:12  form.saved (Sicherheitsblatt)         5 Gesundheitsdaten           ✗ nicht sichtbar
10:15  privacy.data_exported                 9 Datenschutz                ✓
```

REST und MCP: `GET /audit?category=finance` (ein oder mehrere Schlüssel, durch Beistriche getrennt oder als `category[]=…`;
`read_audit_log` mit `category`); jeder Eintrag hat seine `category`. Unbekannte Schlüssel werden abgelehnt (422).

**Grenzen:** Die Kategorien sind eine feste Liste – in der Verwaltung lassen sie sich weder umbenennen noch ergänzen. Welche Aktion
welche Kategorie hat, steht an einer Stelle im Code (`App\Support\Audit\AuditCategories`); ein Test stellt sicher, dass jede Aktion,
die Kasmin schreibt, eine hat. Die Personenseite (*Verlauf*) hält sich bei allem, was sie aus dem Protokoll nimmt – Änderungen von
Anmeldungen, Logins und andere Änderungen der Person –, an dieselbe Regel: Nur wer das Protokoll lesen darf, sieht sie, und nur aus
dessen Kategorien (Beispiel: eine Rolle mit dem Protokoll für *Veranstaltungen* sieht die Statuswechsel von Anmeldungen, nicht die
Logins). Gruppen, Mails, Rechnungen und Formulare im Verlauf folgen den Rechten ihrer Bereiche.

**Leitung.** Eine Rolle, die nur für die eigenen Veranstaltungen gilt, öffnet nie die Seite *Audit-Protokoll*. Ihr
Recht *Protokoll* gilt im Verlauf für die Anmeldungen ihrer eigenen Veranstaltungen: Die Standardrolle *Leitung* hat es für
*Veranstaltungen und Anmeldungen*, so sieht eine Leitung des *Ferienlagers 2027* auf der Seite von Kim „Ferienlager 2027:
Angemeldet → Bestätigt“, aber nicht Kims Logins und nichts aus anderen Veranstaltungen.

Das Protokoll enthält selbst personenbezogene Daten und wird deshalb knapp gehalten: Nach 30 Tagen wird die IP-Adresse auf ihren Netzwerkteil gekürzt und der Browser auf
seine Art (z. B. „Firefox, Windows“), und Einträge, die älter als 10 Jahre sind, löscht der nächtliche Lauf. Beide Fristen werden unter
*Administration → Organisation → Aufbewahrung* eingestellt (0 = nie).

## Einwilligungen und Abmeldungen

Kasmin bewahrt jede Einwilligung zum Newsletter, jede Abmeldung, Löschanfrage und erledigte Löschung mit Datum und Quelle als
Nachweis auf. Die Personenseite zeigt die letzten (*Einwilligungen und Abmeldungen*, mit dem Bereich *Datenschutz und Einwilligungen*); wer den
Newsletter bekommt, der Filter *Newsletter* der Personenliste; alle die Datenauskunft der Person und REST `GET /consents`.

## Update-Verlauf

> English version: [docs/administration/privacy.md](../../administration/privacy.md).

Kasmin hält jedes Update einer Installation mit seinem Bericht fest. Die Kurzfassung steht unter
[Updates](../installation/upgrading.md#update-verlauf).

### Eine Stelle, die ihn schreibt

Jeder Weg zu einem Update endet in `kasmin:upgrade`; deshalb schreibt dieser Befehl den Eintrag – nach den Migrationen oder
wenn er abbricht:

```text
  automatisches Update   Cronjob → Dateien ersetzt → Abschluss → kasmin:upgrade        Art: automatic
  Update in Kasmin       Seite oder Hook einer Pipeline → Abschluss → kasmin:upgrade    Art: self_update
  Dateien von Hand       Upgrade-Seite nach der Anmeldung oder kasmin:upgrade in der Shell   Art: manual
```

Ein Eintrag enthält `from_version` (die Version der Datenbank; leer, wenn unbekannt), `to_version`, `kind`, `status` (`done`
oder `failed`), `started_at` (Beginn eines automatischen Updates oder eines Updates in Kasmin), `finished_at` und die Zeilen
des Berichts in der Sprache der Installation: den Namen der Sicherungsdatei (nicht ihren Pfad), *Database is at version …* und
was die Migrationen an den Daten geändert haben (z. B. wie viele Werte gekürzt wurden oder welche Personen jetzt dieselbe
Adresse haben). Ein weiterer Lauf von `kasmin:upgrade` ohne Änderung schreibt nichts. Ein
fehlgeschlagenes Update wird nur mit der Art des Fehlers geschrieben – ein Fehler der Datenbank kann Werte zitieren; das Log
hat die Einzelheiten. Die Änderungen der Versionen dazwischen werden nicht gespeichert: Die Seite liest sie aus `CHANGELOG.md`
der installierten Version.

Die Tabelle `update_history` wird nie aufgeräumt; ein Eintrag hat einige hundert Bytes, ein wöchentliches Update füllt ein paar
Kilobyte im Jahr.

### Wer ihn sieht

Der Bericht kann Namen von Personen enthalten (siehe [Eine Person anonymisieren](#eine-person-anonymisieren)). Die Seite *Updates* ist nur für Administrator:innen (Rolle *Administrator*),
der Verlauf ebenso:

- REST `GET /system/updates` (`audit:read`; jedes Token gehört einer Administratorin oder einem Administrator), das neueste
  zuerst, `limit` 1–500 (100);
- MCP `list_update_history` reicht es durch.

### Eine Person anonymisieren

Das Anonymisieren einer Person (Seite, REST, MCP: `Privacy::anonymise()`) bereinigt auch die gespeicherten Berichte:
Jede Nennung der Person wird zu *Anonymisiert #&lt;id&gt;*, in allen Einträgen, in einem Schritt mit dem Anonymisieren.

| Was ersetzt wird | Beispiel im Bericht | Wird zu |
|---|---|---|
| ein Name mit der Nummer der Person, auch eine ältere Schreibweise | `Zoë Quil (#4)` | `Anonymisiert #4` |
| der aktuelle ganze Name, in jeder Groß-/Kleinschreibung | `ZOE QUILL` | `Anonymisiert #4` |
| jede E-Mail-Adresse der Person, in jeder Groß-/Kleinschreibung, als ganze Adresse | `Zoe.Quill@example.org` | `Anonymisiert #4` |

Was bleibt, damit keine Daten anderer berührt werden:

- der Name einer anderen Person, auch einer gleichnamigen: `Zoe Quill (#9)` bleibt (ein Name mit einer anderen Nummer ist
  nicht die Person);
- eine Adresse nur als Ganzes: `xzoe.quill@example.org` oder `zoe.quill@example.org.at` bleiben;
- eine Adresse, die eine andere Person in anderer Schreibweise hat (der Bericht *E-Mail-Adressen in Kleinbuchstaben* nennt
  genau solche): Sie ist auch die Adresse der anderen Person; der Name der anonymisierten Person daneben verschwindet;
- `#4` ohne Namen (z. B. *Personen: #4, #9*) – eine Nummer nennt niemanden mehr, sobald die Person anonymisiert ist.

Postanschriften oder Telefonnummern stehen in den Berichten nicht, davon ist nichts zu ersetzen.
