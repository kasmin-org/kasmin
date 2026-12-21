# Mail

## Vorlagen

*Kommunikation → Mailvorlagen*: ein Text pro Vorlage, bearbeitet in einem Editor mit Formatierung; jedes Speichern ist eine neue
Version. Eine Vorlage hat keine Fassungen pro Sprache – eine Installation arbeitet in einer Sprache (siehe
[System](../administration/system.md#sprache)), und der Text ist einfach das, was Sie geschrieben haben. Jede Vorlage hat einen eigenen Namen:
Zwei Vorlagen können nicht denselben Namen haben.

Jede Vorlage gehört zu einer **Gruppe**, die sagt, worum es in der Mail geht – denn davon hängt ab, welche Platzhalter
es gibt. Eine Mail an alle kennt keine Rechnungsnummer:

| Gruppe | Wofür | Platzhalter zusätzlich zu den allgemeinen |
|---|---|---|
| Allgemein | Mail an alle oder an eine Gruppe, Newsletter, Mails zur Anmeldung | keine |
| Veranstaltung | Informationen zu einer Veranstaltung, Aussendungen an ihre Teilnehmenden | Veranstaltung, Anmeldung |
| Formulare | Bitte um ein Personenformular: die Vorlage *Erinnerung an ein Formular* | Veranstaltung, Formular |
| Anmeldung und Warteliste | Bestätigung, Platzangebot, Abmeldung | Veranstaltung, Anmeldung |
| Rechnung und Zahlung | Rechnung, Zahlungserinnerung, Mahnung, Zahlungsbestätigung | Rechnung, Veranstaltung |
| Mitgliedschaft und Gruppen | Platzangebot einer Gruppe, Mitgliedschaft wegen Nichtzahlung beendet | Gruppe, Mitgliedschaft |

Die allgemeinen gibt es in jeder Gruppe: Anrede, Empfänger:in, Kinder, Organisation, Links. Die Liste der
Vorlagen ist nach Gruppe gegliedert. *Platzhalter einfügen* und *Bedingung einfügen* bieten nur die Platzhalter der Gruppe
der Vorlage an, und das Speichern lehnt einen Platzhalter einer anderen Gruppe mit einer Meldung ab, die ihn nennt. Die Gruppe einer
Standardvorlage ist fest; bei eigenen Vorlagen wählen Sie sie.

Niemand muss die Platzhalter oder ihre Schreibweise auswendig kennen:

- **Platzhalter einfügen** (Schaltfläche des Editors, auch neben dem Betreff und dem HTML-Quelltext) führt jeden
  Platzhalter mit einem Namen und einem Beispiel an und setzt den gewählten an die Stelle der Schreibmarke.
- **Bedingung einfügen** baut ein „Wenn“: Wählen Sie das Feld (zum Beispiel *Veranstaltung: Ort*), den Vergleich (ausgefüllt / ja,
  leer / nein, gleich, ungleich, größer als, kleiner als), bei Bedarf einen Wert, den Text für „dann“ und auf Wunsch
  den Text für „sonst“. Kasmin schreibt das in der richtigen Schreibweise in die Vorlage.
- **Fehler verhindern das Speichern** und werden beim Feld rot genannt, in einfachen Worten: ein Platzhalter, der nicht geschlossen ist,
  eine Klammer ohne ihr Gegenstück, ein `if` ohne `endif`, ein unbekannter Platzhalter. Alle Fehler werden auf einmal angeführt.

Die Platzhalter (abgeschottet, es kann kein Code ausgeführt werden; vertrauliche Felder wie Gesundheitsdaten stehen nicht
zur Verfügung):

| Platzhalter | Inhalt |
|---|---|
| `{{ recipient.full_name }}` | Vor- und Nachname, z. B. in *Guten Tag {{ recipient.full_name }},* – die Anrede ist normaler Text der Vorlage, ändern Sie sie nach Wunsch |
| `{{ recipient.first_name }}`, `.last_name`, `.full_name`, `.age` | die Empfängerin oder der Empfänger |
| `{{ recipient.about_self }}` | ja, wenn die Mail nur die Empfänger:in selbst betrifft – z. B. eine erwachsene Person, die ihr eigenes Sicherheitsblatt ausfüllt (`{% if recipient.about_self %}Ihr Sicherheitsblatt{% else %}das Sicherheitsblatt von …{% endif %}`) |
| `{{ recipient.fields.mitgliedsnummer\|default('') }}`, `{{ children[0].fields.… }}` | ein [Stammdatenfeld](../people/person-fields.md#6-in-mails) der Empfänger:in oder eines Kindes, unter *Platzhalter einfügen* nach Namen angeführt |
| `{{ children }}` | Liste der Kinder, um die es in der Mail geht (`{% for child in children %}{{ child.first_name }}{% endfor %}`) |
| `{{ event.title }}`, `.starts_at`, `.ends_at`, `.location` | Veranstaltung |
| `{{ registration.status }}`, `.waitlist_position`, `.waitlist_total`, `.child`, `.role` | Anmeldung; in einer Mail zu zwei Kindern steht je Kind, was verschieden ist (*Ann: Bestätigt, Ben: Warteliste*) |
| `{{ invoice.number }}`, `.total`, `.open`, `.paid`, `.due_on`, `.reference`, `.iban`, `.overdue`, `.children` | Rechnung (Mails zu Rechnung, Erinnerung und Zahlung), siehe [Rechnungen](../money/invoices.md) |
| `{{ form.title }}`, `{{ form.link }}`, `{{ form.due }}` | Formular (Gruppe *Formulare*): sein Name, seine Adresse im Portal (Anmeldung nötig) und der Beginn der Veranstaltung, für die es gebraucht wird – siehe [Einstellungen von Formularen](../events/forms.md#ausfüllen-bestätigen-erinnern) |
| `{{ membership.member }}`, `.type`, `.starts_on`, `.ends_on`, `.invoice`, `.cancelled`, `.never_paid` | Mitgliedschaft (Vorlage *Mitgliedschaft wegen Nichtzahlung beendet*): das Mitglied, seine Art, erster und letzter Tag, die offene Rechnung, die mit ihr stornierten Rechnungen (mit Beistrich getrennt) und ob nie bezahlt wurde (endet mit dem Tag vor dem ersten Tag) – siehe [Mitgliedschaften](../people/memberships.md#beenden-bei-nichtzahlung) |
| `{{ organisation.name }}` | Ihre Organisation |
| `{{ links.login }}`, `{{ links.portal }}` | persönlicher Anmeldelink (eingeschränkt, 30 Tage gültig) und Portal |

**Mails zum Sicherheitsblatt** (Anfrage, jährliche Bestätigung, Erinnerung): Für eine erwachsene Person, die ihr eigenes
Blatt ausfüllt, sagen die Standardtexte „Ihr Sicherheitsblatt“ statt „das Sicherheitsblatt von Kim“; für eine
erziehungsberechtigte Person nennen sie die Kinder, z. B. „das Sicherheitsblatt von Ann und Ben“.

Erlaubt sind `{% if %}`, `{% for %}`, `{% set %}` und die Filter `upper`, `lower`, `capitalize`, `title`, `default`,
`join`, `length`, `first`, `last`, `trim`, `nl2br`.

**Grenzen einer Vorlage** (gleich für die Texte der [Dokumentvorlagen](templates.md)): Eine Vorlage darf den Server nicht
mehr kosten, als eine normale Mail braucht. Kasmin lehnt sie beim Speichern ab – und bricht sie beim Senden ab, falls sie die
Prüfung mit den Beispieldaten nur über eine Bedingung besteht –, wenn

| Grenze | Wert | Beispiel, das sie überschreitet |
|---|---|---|
| ein Wert (ein Text, eine verbundene Liste) | 1 MB | zwanzigmal `{% set s = s ~ s %}`: Der Text verdoppelt sich jedes Mal |
| Speicher einer Darstellung | 16 MB mehr als zu ihrem Beginn | ein langer Text, in einer Schleife ausgegeben |
| Durchläufe aller Schleifen zusammen | 10.000 | vier Schleifen ineinander über je 11 Einträge: 11 + 121 + 1.331 + 14.641 |
| Bereiche und der Operator `...` | nicht erlaubt | `{% for i in 1..100000000 %}`, `[...liste, ...liste]` |

Der Hinweis im Editor nennt die Grenze („Die Vorlage erzeugt zu viel Text …“, „Die Schleifen der Vorlage laufen zu oft …“).
Ohne diese Grenzen würde eine solche Vorlage den PHP-Prozess mit einem schweren Fehler beenden (*Allowed memory size
exhausted*) oder minutenlang laufen – beim Webhoster für jede Mail, die mit ihr entsteht.

- **Schaltflächen**: Ein Link allein in einem Absatz wird zu einer Schaltfläche in der Farbe der Organisation. `{{ links.login }}` kann
  als Ziel eines Links eingetragen werden.
- **Bilder** (PNG, JPG, GIF, 2 MB) werden im Editor eingefügt und beim Senden in die Mail eingebettet.
- **HTML-Quelltext**: ein Schalter unter dem Editor, für alles, was der Editor nicht kann.
- **Vorschau**: Wählen Sie eine Person aus der Liste (Tippen grenzt sie ein) und eine Veranstaltung; die Vorschau zeigt die Mail so, wie diese
  Person sie bekäme, für Computer und Handy. *Testmail an mich* sendet sie an Sie selbst. Persönliche
  Links anderer werden nie gezeigt oder gesendet. Das HTML einer Mail wird immer in einem abgeschotteten Frame angezeigt.
- **Versionen** (in der Vorlage): frühere Texte ansehen und wiederherstellen, auch den ersten.
- **Standardtext anzeigen** (in der Liste, wenn Ihr Text vom mitgelieferten abweicht): zeigt den mitgelieferten Text als Mail mit
  Beispieldaten; *Standardtext übernehmen* ersetzt Ihren, der unter *Versionen* bleibt. Updates ändern Ihre Texte nie.
- Die Nur-Text-Fassung jeder Mail entsteht aus dem formatierten Text.

## Aussehen

*Administration → Organisation*: das Logo und die Fußzeile (dieselben wie auf Rechnungen und Briefen) und unter *Aussehen der E-Mails* die Farbe aller Mails.

Die **Farbe** ist die der Schaltflächen und der Linie oben. Die Schrift darauf ist schwarz oder weiß, je nachdem, was besser lesbar ist.
Das Logo wird höchstens 220 × 80 Pixel groß gezeigt. [Technische Details →](mailings.md#der-rahmen-einer-mail)

## Unzustellbare Adressen

*Kommunikation → Unzustellbare Adressen* führt Adressen an, die es nicht gibt (dauerhafter Fehler oder Rückläufer; Hinweise auf eine Verzögerung zählen nicht).
Aussendungen lassen sie aus; Rechnungen und andere Einzelmails werden trotzdem versucht. Die Markierung verschwindet, wenn die Adresse geändert wird, oder mit
*Adresse funktioniert wieder*.

Meldungen von Mailservern findet Kasmin nur mit einem Konto mit IMAP. Alle paar Minuten sieht es sich **Absender und Betreff** der neuen
Nachrichten im Postfach an und lädt nur die Meldungen, dass eine Mail zurückkam. Gespeichert wird die Antwort des Servers (z. B. *550
5.1.1 User unknown*), sonst nichts. **Antworten bleiben in Ihrem Postfach**: Kasmin liest und speichert sie nicht.

## Aufbewahrung

*Administration → Organisation → Aufbewahrung → Mailprotokoll: Jahre*: Jahre, nach denen erledigte Mails gelöscht werden (0 = solange es die Person gibt). Mails mit
Rechnungen bleiben mindestens so lange wie die Rechnungen.

## Versand

Mails laufen über eine Warteschlange, die der Scheduler bei jedem Durchlauf (alle 5 Minuten) abarbeitet (`php artisan schedule:run` über Cron oder die Adresse
für Web-Cron, siehe [Hosting](../installation/overview.md)). Fehlgeschlagene Versuche werden mit wachsenden Wartezeiten wiederholt; das Mailprotokoll unter
*Kommunikation → Mailprotokoll* zeigt jede Mail mit ihrem Status und kann sie erneut senden. Erziehungsberechtigte sehen die Mails, die an sie
gesendet wurden, im Portal.

## Links in der Fußzeile und Einwilligung

Jede Mail enthält einen Link zu den E-Mail-Einstellungen der Empfängerin oder des Empfängers: den Newsletter abbestellen, keine Informationsmails
mehr erhalten oder die Löschung der Daten beantragen. Jeder Newsletter hat zusätzlich einen eigenen Link zum Abmelden (siehe
[Newsletter](newsletter.md)). Das Öffnen des Links ändert nichts; es muss eine Schaltfläche gedrückt werden. Löschanfragen
werden nicht automatisch ausgeführt – Administratorinnen und Administratoren werden benachrichtigt und entscheiden, was nach dem Gesetz aufbewahrt werden muss.

## Benachrichtigungen für die Verwaltung

*Meine Benachrichtigungen* im Benutzermenü (oben rechts): Alle mit Zugang zur Verwaltung wählen pro Thema. Angeboten werden nur Themen, für die die nötigen Rechte da sind,
und die Rechte werden bei jedem Senden noch einmal geprüft. Administratorinnen und Administratoren, die nichts gewählt haben, bekommen Löschanträge
sofort, Fehler in Automatisierungen einmal am Tag und die Zusammenfassung *Beendete Mitgliedschaften (Nichtzahlung)* sofort (
eine Nachricht je Lauf von *Mitgliedschaften bei Nichtzahlung beenden* mit jeder Mitgliedschaft, ihrem letzten Tag und den stornierten
Rechnungen; das Thema braucht das Recht, Personen zu sehen). Die Seite zeigt auch die letzten Benachrichtigungen.

Themen (neue Anmeldungen, Warteliste, geänderte Angaben, Gesundheitsdaten, unzustellbare Mails, Löschanträge …) können Sie
sofort erhalten oder als tägliche Zusammenfassung (07:00, die letzten 24 Stunden) oder wöchentliche Zusammenfassung (montags, die letzten 7 Tage). Sie enthalten nie
vertrauliche Werte.

**Die Glocke:** Rechts oben in der Verwaltung, neben dem Benutzermenü, zeigt die Glocke die Benachrichtigungen **nur
für Sie** – derzeit, wenn ein Briefe-PDF, das Sie im Hintergrund gestartet haben, fertig ist (mit dem Link zum Herunterladen)
oder nicht erstellt werden konnte ([Briefe](letters.md#2a-mehr-als-40-briefe-im-hintergrund)). Eine rote Zahl zählt
die neuen; das Öffnen der Glocke oder dieser Seite markiert sie als gesehen. Sie werden nicht gemailt und sind kein Thema zum
Auswählen. Die Glocke fragt nur alle 15 Sekunden beim Server nach, solange eines Ihrer PDFs entsteht (Polling, keine dauernde
Verbindung).

## Testmodus

*Administration → E-Mail-Versand → Mail-Testmodus* (Administrator:innen): Schalten
Sie **Jede Mail an eine Testadresse senden** ein, dann erscheint
das Feld **Alles senden an** und ist Pflicht – eine gültige E-Mail-Adresse. Solange er eingeschaltet ist, geht **jede** Mail an
diese Adresse, auch Anmeldelinks. Der Betreff zeigt die echte Empfängeradresse (`[TEST → anna@example.org] Anmeldung bestätigt`),
ein gelber Balken auf jeder Seite der Verwaltung sagt *Testmodus: alle Mails gehen an …*, und der
[Systemstatus](../administration/system.md#systemstatus) zeigt eine Warnung. Stellen Sie sicher, dass Sie dieses Postfach lesen können, sonst kann
sich niemand anmelden.

```text
 Mail-Testmodus
 [an ] Jede Mail an eine Testadresse senden
 Alles senden an: [ test@example.org        ]   ← nur wenn an; Pflicht, eine gültige Adresse
```

- Ausschalten und speichern beendet den Testmodus sofort; an die Adresse geht keine Mail mehr, aber Kasmin **merkt** sie sich:
 Wieder eingeschaltet, zeigt das Feld die zuletzt verwendete Adresse, z. B. *test@example.org* – ändern oder
  speichern. Nur Administrator:innen sehen sie.
- Eine vor dem Update eingetragene Adresse (in den globalen Einstellungen) ist der
  eingeschaltete Schalter mit dieser Adresse – nichts zu tun.
- Änderungen stehen im Änderungsprotokoll (*Einstellungen geändert*, Bereich *mail*, mit alter und neuer Adresse).
- REST-API und MCP können ihn nicht ändern (`mail_test_address` ist eine Einstellung nur der Verwaltung, siehe [API](../api/rest.md)).

## Anhänge

Vorlagen und Aussendungen können bis zu fünf Dateien haben (PDF, JPG, PNG, je 5 MB); Aussendungen können auch Dokumente von Veranstaltungen verwenden. Fehlt eine
Datei, wird die Mail nicht gesendet, und der Fehler steht im Mailprotokoll.

## Mails, die ein KI-Assistent auslöst

Ein Token mit dem Schalter **Mails erst nach Freigabe senden** – bei Tokens für KI-Assistenten standardmäßig an, siehe
[API](../api/tokens.md#schalter-eines-tokens) – sendet nichts von sich aus. Was seine Anfrage auslöst, wartet unter *Kommunikation → Mails
zur Freigabe*: eine Rechnung, ein Platzangebot, eine Bestätigung, eine Erinnerung, die Mail einer Automatisierung, ein Brief.

```text
 Anfrage mit dem Token ─► Mail oder Brief ─► Mails zur Freigabe ─┬─ Freigeben und senden ─► gesendet (ein Brief: Zu drucken)
                                                                 └─ Verwerfen ────────────► nie gesendet, im Protokoll abgebrochen
```

- **Lesen** zeigt die Mail so, wie sie ankommt, und was sich geändert hat, seit sie geschrieben wurde, z. B. *Seither geändert:
  Anmeldung von Anna Berger – storniert*: Anmeldungen, Rechnungen (bezahlt, storniert, korrigiert) und die Adresse. Mehrere Mails lassen sich ankreuzen und gemeinsam freigeben oder verwerfen.
- Es entscheidet, wer Aussendungen bearbeiten darf. Administrator:innen bekommen mit der ersten wartenden Mail eine Benachrichtigung
  (Thema *Mails zur Freigabe*), und das Dashboard zählt die wartenden Mails unter *Heute zu tun*. Die Seite steht nur im Menü, solange
  ein Token Mails zurückhält oder eine Mail wartet.
- Dem Assistenten sagt die Antwort, dass die Mail wartet (`mails_held`), damit er sie nicht als gesendet meldet.
- **Nicht zurückgehalten** werden Aussendungen – sie haben eine eigene Freigabe, die ein Token ohne
  `approvals:decide` nicht geben kann –, Anmeldecodes und Benachrichtigungen an das Team.
- **Die Grenze:** Zurückgehalten wird nur, was während der Anfrage des Tokens geschieht. Was Kasmin danach von selbst tut – die
  Automatisierungen der Nacht, Erinnerungen, das stündliche Auffrischen der Gruppen nach Regeln –, wird wie immer gesendet, auch wenn
  der Assistent die Daten dazu geändert hat. Soll auch das jemand ansehen, geben Sie der [Automatisierung](../administration/automations.md) eine Freigabe.

Beispiel: Claude soll den Beitrag von Anna Berger verrechnen. Die Rechnung A-2027-0012 wird ausgestellt, ihre Mail wartet. Die Kassierin oder der
Kassier öffnet *Mails zur Freigabe*, liest sie und klickt auf *Freigeben und senden*.

## Anmeldungen, die ein Kind selbst gemacht hat

Eine Aussendung an eine Veranstaltung erreicht die erziehungsberechtigte Person eines minderjährigen Kindes auch für eine
Anmeldung, die das Kind mit dem eigenen Zugang gemacht hat, wie für jede andere Anmeldung des Kindes. Die Mails zur Anmeldung selbst
(Bestätigung, angebotener Platz, Stornierung und die Mails von Automatisierungen dazu) gehen an das Kind und seine
Erziehungsberechtigten – wie Portal und Rechnung. Was jemand, der bei Beginn der Veranstaltung volljährig ist, selbst angemeldet hat,
geht nur an diese Person.

## Abbestellen

Der Link in der Fußzeile bietet an: Newsletter, alle Informationsmails (*Keine weiteren Informationen zu Veranstaltungen erhalten*), Löschung der Daten. Mailprogramme können
mit einem Klick abbestellen. Die letzte Auswahl zählt. Rechnungen und Mails zu eigenen Anmeldungen werden immer gesendet, ebenso Aussendungen an eine Veranstaltung, für die die Person oder ihr Kind angemeldet ist (auch auf der Warteliste; nicht nach einem Storno). Beispiel: Wer *Keine weiteren Informationen* gewählt hat, bekommt den Rundbrief an alle Mitglieder nicht mehr, die Mail mit dem Treffpunkt des eigenen Lagers aber schon.
