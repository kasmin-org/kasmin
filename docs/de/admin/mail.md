# Mail

## Versand: Mailkonto und Absender

*Administration → E-Mail-Versand* ist eine Seite für die ganze Installation:

- **Absender**: der Name und die Adresse, mit denen jede Mail hinausgeht, und auf Wunsch eine Antwortadresse für die Antworten.
  Es gibt einen Absender. Vorlagen und Aussendungen wählen keinen aus.
- **Mailkonto**: wie die Mails gesendet werden – *Versand über* den Mailserver des Anbieters, ein SMTP-Relay ohne Signatur
  (beide per SMTP: SSL/TLS auf Port 465 oder STARTTLS auf 587, das Zertifikat wird immer geprüft) oder direkte Zustellung,
  siehe [Wer mit DKIM signiert](#wer-mit-dkim-signiert) – und auf Wunsch IMAP. Nur mit IMAP („senden und empfangen“) kann Kasmin eine Kopie
  jeder gesendeten Mail in einem Ordner ablegen (z. B. `Sent`) und erkennen, welche Mails unzustellbar waren. Die Versandgrenzen
  (pro Minute, Stunde, Tag) richten sich nach den Grenzen Ihres Anbieters – Mails über der Grenze gehen beim nächsten Durchlauf hinaus.
- *Testmail* prüft die Verbindung; *DKIM-Schlüssel erzeugen* gibt es nur, wo Kasmin signiert (Relay ohne Signatur,
  direkte Zustellung).

Die **Installation** richtet Konto und Absender schon ein: `/install`, `kasmin:install` und optional das Setup-Skript fragen nach
den SMTP-Daten, melden sich am Server an und schicken eine Testmail an die erste Person mit Administrationsrechten, bevor etwas
installiert wird – damit die Mail mit dem ersten Anmeldelink ankommt; siehe [Installation → Mailserver](../operations/installation.md#mailserver).
Was dort eingetragen wurde, zeigt und ändert diese Seite wie alles, was hier eingetragen wird.

Warum zwei Teile auf einer Seite: Das Konto ist die technische Verbindung (Server, Benutzername, Passwort), der Absender ist das, was
die Empfängerinnen und Empfänger sehen. Eines von jedem genügt für eine Organisation und ist leicht richtig zu halten.

### Wer mit DKIM signiert

DKIM ist eine Signatur im Kopf jeder Mail; der empfangende Server prüft sie gegen einen öffentlichen Schlüssel im DNS der
Absenderdomain (TXT-Eintrag unter `<Selektor>._domainkey.<Domain>`). Es signiert genau **eine** Stelle – und davon hängt
ab, was Kasmin tun muss. Das Feld *Versand über* des Mailkontos legt es fest:

| Versand über | Wer signiert | DKIM-Felder beim Konto | DKIM-Zeile im Systemstatus | SPF, DMARC |
|---|---|---|---|---|
| **Mailserver des Anbieters (mit Anmeldung)** – der übliche Weg: Webhoster, Postfach-Anbieter, Microsoft 365, Google | der Anbieter, mit eigenem Schlüssel und Selektor | ausgeblendet | keine | geprüft |
| **SMTP-Relay ohne Signatur** – ein Server, der Mails nur weiterleitet (eigenes Netz, Hoster ohne DKIM) | Kasmin | Domain, Selektor, *DKIM-Schlüssel erzeugen* | Eintrag mit dem Schlüssel verglichen | geprüft |
| **Direkte Zustellung** – Kasmin übergibt jede Mail selbst dem Mailserver der Empfänger (Port 25) | Kasmin | Domain, Selektor, *DKIM-Schlüssel erzeugen* | Eintrag mit dem Schlüssel verglichen | geprüft |

Einen Versand über PHP `mail()` oder `sendmail` hat Kasmin nicht: Auf Webhosting senden sie unverschlüsselt und ohne
Signatur unter dem Namen des Hosters; die drei Wege oben sind das, was Kasmin unterstützt.

```
  Anbieter:            Kasmin ──Anmeldung──► smtp.anbieter.example ──signiert (s=anbieter1)──► Empfänger
  Relay:               Kasmin ──signiert (s=kasmin202612)──► relay.example ──leitet weiter──► Empfänger
  Direkte Zustellung:  Kasmin ──signiert (s=kasmin202612)──────────────────────── Port 25 ──► Empfänger
```

**Relay oder direkte Zustellung einrichten**, z. B. für den Absender `office@ferienlager.example`:

1. *Versand über: SMTP-Relay ohne Signatur* (oder *direkte Zustellung*) wählen, speichern.
2. *DKIM-Schlüssel erzeugen* (oben auf der Seite) erzeugt einen RSA-Schlüssel mit 2048 Bit, setzt den Selektor auf `kasmin`
   mit Jahr und Monat (z. B. `kasmin202612`), wenn das Feld leer ist, und zeigt den Eintrag:
   `kasmin202612._domainkey.ferienlager.example TXT "v=DKIM1; k=rsa; p=MIIBIjAN…"`. Der private Schlüssel wird mit dem Schlüssel
   der Installation verschlüsselt gespeichert.
3. Setzen Sie den Eintrag bei Ihrer Domain. Das Feld *DKIM-Domain* brauchen Sie nur, wenn sie von der Domain der
   Absenderadresse abweicht (z. B. `mail.ferienlager.example`).
4. *System → Systemstatus → Mail: DNS-Einträge* zeigt die DKIM-Zeile grün, sobald der Eintrag genau diesen Schlüssel enthält.
   Ein neuer Schlüssel ersetzt den alten sofort: Die Zeile ist rot, bis der neue Eintrag gesetzt ist.

## Vorlagen

*Kommunikation → Mailvorlagen*: ein Text pro Vorlage, bearbeitet in einem Editor mit Formatierung; jedes Speichern ist eine neue
Version. Eine Vorlage hat keine Fassungen pro Sprache – eine Installation arbeitet in einer Sprache (siehe
[System](system.md#sprache)), und der Text ist einfach das, was Sie geschrieben haben. Jede Vorlage hat einen eigenen Namen:
Zwei Vorlagen können nicht denselben Namen haben.

Jede Vorlage gehört zu einer **Gruppe**, die sagt, worum es in der Mail geht – denn davon hängt ab, welche Platzhalter
es gibt. Eine Mail an alle kennt keine Rechnungsnummer:

| Gruppe | Wofür | Platzhalter zusätzlich zu den allgemeinen |
|---|---|---|
| Allgemein | Mail an alle oder an eine Gruppe, Newsletter, Mails zur Anmeldung | keine |
| Veranstaltung | Informationen zu einer Veranstaltung, Aussendungen an ihre Teilnehmenden | Veranstaltung, Anmeldung |
| Formulare | Bitte um ein Personenformular: Aufforderung, jährliche Bestätigung, Erinnerung, Dank (das Sicherheitsblatt und die allgemeinen Vorlagen *Formular ausfüllen* …) | Veranstaltung, Formular |
| Anmeldung und Warteliste | Bestätigung, Wartelistenplatz, Platzangebot, Abmeldung | Veranstaltung, Anmeldung |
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
| `{{ recipient.fields.mitgliedsnummer\|default('') }}`, `{{ children[0].fields.… }}` | ein [Stammdatenfeld](person-fields.md#6-in-mails) der Empfänger:in oder eines Kindes, unter *Platzhalter einfügen* nach Namen angeführt |
| `{{ children }}` | Liste der Kinder, um die es in der Mail geht (`{% for child in children %}{{ child.first_name }}{% endfor %}`) |
| `{{ event.title }}`, `.starts_at`, `.ends_at`, `.location` | Veranstaltung |
| `{{ registration.status }}`, `.waitlist_position`, `.waitlist_total`, `.child`, `.role` | Anmeldung; in einer Mail zu zwei Kindern steht je Kind, was verschieden ist (*Ann: Bestätigt, Ben: Warteliste*) |
| `{{ invoice.number }}`, `.total`, `.open`, `.paid`, `.due_on`, `.reference`, `.iban`, `.overdue`, `.children` | Rechnung (Mails zu Rechnung, Erinnerung und Zahlung), siehe [Rechnungen](invoices.md) |
| `{{ form.title }}`, `{{ form.link }}`, `{{ form.due }}` | Formular (Gruppe *Formulare*): sein Name, seine Adresse im Portal (Anmeldung nötig) und der Beginn der Veranstaltung, für die es gebraucht wird – siehe [Einstellungen von Formularen](../operations/forms.md#mailvorlagen-und-platzhalter) |
| `{{ membership.member }}`, `.type`, `.starts_on`, `.ends_on`, `.invoice`, `.cancelled`, `.never_paid` | Mitgliedschaft (Vorlage *Mitgliedschaft wegen Nichtzahlung beendet*): das Mitglied, seine Art, erster und letzter Tag, die offene Rechnung, die mit ihr stornierten Rechnungen (mit Beistrich getrennt) und ob nie bezahlt wurde (endet mit dem Tag vor dem ersten Tag) – siehe [Mitgliedschaften](memberships.md#beenden-bei-nichtzahlung) |
| `{{ organisation.name }}` | Ihre Organisation |
| `{{ links.login }}`, `{{ links.portal }}` | persönlicher Anmeldelink (eingeschränkt, 30 Tage gültig) und Portal |

**Mails zum Sicherheitsblatt** (Anfrage, jährliche Bestätigung, Dank, Erinnerung): Für eine erwachsene Person, die ihr eigenes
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
- **Mit Standard vergleichen**: zeigt den Unterschied zum mitgelieferten Text. *Neuer Standard* erscheint, wenn ein Update einen neuen Text gebracht hat;
  übernehmen Sie ihn oder behalten Sie Ihren eigenen. Updates ändern Ihre Texte nie.

## Aussehen

*Administration → Organisation → Aussehen der E-Mails*: Logo, Farbe und Fußzeile aller Mails.

Die **Farbe** ist die der Schaltflächen und der Linie oben. Die Schrift darauf ist schwarz oder weiß, je nachdem, was besser lesbar ist.
Das Logo wird höchstens 220 × 80 Pixel groß gezeigt. [Technische Details →](../operations/mailings.md#der-rahmen-einer-mail)

## Aussendungen

*Kommunikation → Aussendungen → Aussendung anlegen*, von oben nach unten (solange es keine gibt, erklärt die leere Liste sie
und bietet den Knopf an):

1. **Vorlage** (jene der Gruppe *Allgemein*; mit einer Veranstaltung auch *Veranstaltung*), **Senden ab** – eine Zeit
   eintippen oder rechts daneben aus der **Schnellauswahl** wählen (*Jetzt*, *Heute 19:00*, *Morgen 08:00*, *Morgen 19:00*,
   *Nächster Samstag 10:00*, *Nächster Sonntag 19:00*, *In einer Woche*; in der Zeitzone der Einstellungen; leer = sofort
   beim Senden).
2. **Anhänge** sind eigene Dateien nur für diese Aussendung. **Dokumente einer Veranstaltung anhängen** bietet die Dokumente
   an, die bei einer Veranstaltung hochgeladen sind (Feld *Dokumente* der Veranstaltung); die der gewählten Veranstaltung
   stehen zuerst.
3. **Empfängerkreis:** Gruppen und eine Veranstaltung werden **zusammengezählt** (*Alle zusammen*, ODER) – alle aus einer der
   Gruppen plus die Teilnehmenden der Veranstaltung. Der **Status** (nur die Status, die bei der gewählten Veranstaltung vorkommen, mit Anzahl)
   filtert nur die Teilnehmenden, nie die Gruppen. Ist beides gewählt, lässt sich **Gruppen und Veranstaltung** auf **Nur wer
   beides ist** (UND) stellen: nur Teilnehmende (mit dem Status), die auch in einer der Gruppen sind. **Einzelne Personen** kommen zusätzlich
   dazu, gewählt mit der [Personenauswahl](groups.md#personen-in-formularen-auswählen); eine Gruppe oder Veranstaltung, die
   Sie dort anklicken, übernimmt die Personen, die jetzt dabei sind (feste Liste), die Felder *Gruppen*, *Veranstaltung* und
   *Status* ermitteln die Empfänger:innen dagegen erst beim Senden.
4. **Senden an** Erziehungsberechtigte / die Person selbst / beide. Mit [Briefen per Post](letters.md) gilt: Wer keine E-Mail-Adresse hat oder Briefe **per Post**
   bekommt, bekommt stattdessen einen Brief; bei *Beide* bekommt ein Kind ohne E-Mail-Adresse nichts Eigenes – seine
   Erziehungsberechtigten bekommen die Aussendung. Wer weder eine E-Mail-Adresse noch eine vollständige Postanschrift
   (Straße, Postleitzahl, Ort) hat, entfällt und wird mit dem Grund *keine Adresse* gezählt; *Vorbereiten* nennt diese
   Personen mit Namen.
5. **Geschwister in einer Mail zusammenfassen** erscheint nur, wenn eine Familie zwei oder mehr Kinder im Empfängerkreis hat
   („betrifft 4 Familien“): eine Mail je erziehungsberechtigter Person mit allen Kindern (`{{ children }}`); aus eine Mail je
   Kind (z. B. wenn der Text Daten eines Kindes enthält).
6. **Per E-Mail** und **Per Post** (nur mit Briefen per Post) – beide an (Standard): eine Mail, sonst ein Brief; nur E-Mail: Wer keine Adresse hat oder
   per Post ist, entfällt; nur Post: Alle mit vollständiger Postanschrift bekommen einen Brief. Ein Newsletter geht nur per
   E-Mail.
7. Die **Vorschau** sagt in Worten, wer die Aussendung bekommt (*Geht an: Mitglieder von „Chor“ und Angemeldete von
   „Ferienlager“ (Bestätigt); für Kinder an ihre Erziehungsberechtigten.*), und zählt Mails, Briefe und Ausgeschlossene,
   während Sie das Formular ändern.

**Als Entwurf speichern** speichert die Aussendung – gesendet wird noch nichts.

*Vorbereiten* erstellt alle Mails und hält sie zurück: Blättern Sie sie durch, bearbeiten Sie auf Wunsch einzelne Mails, dann
*Senden*. Niemand bekommt die Aussendung doppelt. Ausgeschlossene werden mit Grund angeführt: *abgemeldet*, *keine Adresse*
(weder E-Mail noch vollständige Postanschrift), *nur E-Mail*, *unzustellbare Adresse*, *keine E-Mail-Adresse*, *nicht für den
Newsletter eingetragen*. Briefe kommen beim Senden unter *Kommunikation → Zu drucken* – siehe
[Briefe für Personen ohne E-Mail](letters.md). REST und MCP haben dieselben Felder (`combine`, `by_email`, `by_post`,
`one_per_family`, `scheduled_at`; `GET /mailings/{number}` hat die `counts`).

[Technische Details →](../operations/mailings.md)

Wird eine vorbereitete Aussendung danach geändert (Vorlage, Empfängerkreis, Senden an, Newsletter, Anhänge), ist sie wieder ein
Entwurf: Die zurückgehaltenen Mails werden gelöscht, und *Vorbereiten* erstellt sie neu.

*Durchsehen* zeigt die fertigen Mails eine nach der anderen, wer ausgenommen ist, und den Fortschritt beim Senden. Eine Aussendung kann dort angehalten,
fortgesetzt und abgebrochen werden.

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
für Web-Cron, siehe [Hosting](hosting.md)). Fehlgeschlagene Versuche werden mit wachsenden Wartezeiten wiederholt; das Mailprotokoll unter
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
vertrauliche Werte. *Ablaufende Daten (Stammdatenfelder)* meldet Datumswerte von [Stammdatenfeldern](person-fields.md#5-erinnerung-vor-ablauf)
mit Erinnerung; es erreicht nur, wer auch das Feld sehen darf.

**Die Glocke:** Rechts oben in der Verwaltung, neben dem Benutzermenü, zeigt die Glocke die Benachrichtigungen **nur
für Sie** – derzeit, wenn ein Briefe-PDF, das Sie im Hintergrund gestartet haben, fertig ist (mit dem Link zum Herunterladen)
oder nicht erstellt werden konnte ([Briefe](letters.md#2a-mehr-als-40-briefe-im-hintergrund)). Eine rote Zahl zählt
die neuen; das Öffnen der Glocke oder dieser Seite markiert sie als gesehen. Sie werden nicht gemailt und sind kein Thema zum
Auswählen. Die Glocke fragt nur alle 15 Sekunden beim Server nach, solange eines Ihrer PDFs entsteht (Polling, keine dauernde
Verbindung).

## Testmodus

*Administration → E-Mail-Versand → Mail-Testmodus* (Administrator:innen; `KASMIN_MAIL_TEST_ADDRESS` für Docker): Schalten
Sie **Jede Mail an eine Testadresse senden** ein, dann erscheint
das Feld **Alles senden an** und ist Pflicht – eine gültige E-Mail-Adresse. Solange er eingeschaltet ist, geht **jede** Mail an
diese Adresse, auch Anmeldelinks. Der Betreff zeigt die echte Empfängeradresse (`[TEST → anna@example.org] Anmeldung bestätigt`),
ein gelber Balken auf jeder Seite der Verwaltung sagt *Testmodus: alle Mails gehen an …*, und der
[Systemstatus](system.md#systemstatus) zeigt eine Warnung. Stellen Sie sicher, dass Sie dieses Postfach lesen können, sonst kann
sich niemand anmelden.

```text
 Mail-Testmodus
 [an ] Jede Mail an eine Testadresse senden
 Alles senden an: [ test@example.org        ]   ← nur wenn an; Pflicht, eine gültige Adresse
```

- Ausschalten und speichern beendet den Testmodus sofort; an die Adresse geht keine Mail mehr, aber Kasmin **merkt** sie sich:
 Wieder eingeschaltet, zeigt das Feld die zuletzt verwendete Adresse, z. B. *test@example.org* – ändern oder
  speichern. Nur Administrator:innen sehen sie.
- Eine vor dem Update eingetragene Adresse (in den globalen Einstellungen oder mit `KASMIN_MAIL_TEST_ADDRESS`) ist der
  eingeschaltete Schalter mit dieser Adresse – nichts zu tun.
- Änderungen stehen im Änderungsprotokoll (*Einstellungen geändert*, Bereich *mail*, mit alter und neuer Adresse).
- REST-API und MCP können ihn nicht ändern (`mail_test_address` ist eine Einstellung nur der Verwaltung, siehe [API](api.md)).

## Anhänge

Vorlagen und Aussendungen können bis zu fünf Dateien haben (PDF, JPG, PNG, je 5 MB); Aussendungen können auch Dokumente von Veranstaltungen verwenden. Fehlt eine
Datei, wird die Mail nicht gesendet, und der Fehler steht im Mailprotokoll.

## Freigabe großer Aussendungen

Aussendungen mit mehr Mails, als unter *Einstellungen* eingestellt ist (Voreinstellung 50, 0 = nie), warten auf eine Freigabe, wie Automatisierungen: Die Freigebenden bekommen eine
Mail, und nichts wird gesendet, bevor jemand entscheidet.

## Mails, die ein KI-Assistent auslöst

Ein Token mit dem Schalter **Mails erst nach Freigabe senden** – bei Tokens für KI-Assistenten standardmäßig an, siehe
[API](api.md#schalter-eines-tokens) – sendet nichts von sich aus. Was seine Anfrage auslöst, wartet unter *Kommunikation → Mails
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
- **Nicht zurückgehalten** werden Aussendungen – sie haben [eine eigene Freigabe](#freigabe-großer-aussendungen), die ein Token ohne
  `approvals:decide` nicht geben kann –, Anmeldecodes und Benachrichtigungen an das Team.
- **Die Grenze:** Zurückgehalten wird nur, was während der Anfrage des Tokens geschieht. Was Kasmin danach von selbst tut – die
  Automatisierungen der Nacht, Erinnerungen, das stündliche Auffrischen der Gruppen nach Regeln –, wird wie immer gesendet, auch wenn
  der Assistent die Daten dazu geändert hat. Soll auch das jemand ansehen, geben Sie der [Automatisierung](automations.md) eine Freigabe.

Beispiel: Claude soll den Beitrag von Anna Berger verrechnen. Die Rechnung A-2027-0012 wird ausgestellt, ihre Mail wartet. Die Kassierin oder der
Kassier öffnet *Mails zur Freigabe*, liest sie und klickt auf *Freigeben und senden*.

## Private Anmeldungen

Ist jemand nur wegen einer Anmeldung mit dem eigenen Zugang im Empfängerkreis, geht die Mail an diese Person und nicht an die
erziehungsberechtigte Person (außer *Was ein Kind selbst anmeldet* steht auf „ist für die erziehungsberechtigte Person sichtbar“).

## Abbestellen

Der Link in der Fußzeile bietet an: Newsletter, alle Informationsmails, einzelne Veranstaltungsreihen und Gruppen, Löschung der Daten. Mailprogramme können
mit einem Klick abbestellen. Die letzte Auswahl zählt. Rechnungen und Mails zu eigenen Anmeldungen werden immer gesendet.
