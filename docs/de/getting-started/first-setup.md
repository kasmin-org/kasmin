# Ersteinrichtung

Diese Seite richtet Schritt für Schritt das Grundlegende ein: eine Mitgliedsart und eine Gruppe, das erste Mitglied,
eine Veranstaltungsreihe mit einer Veranstaltung und ein Anmeldeformular, dessen Link Sie an Ihre Mitglieder schicken und
auf Ihre Website stellen. Jeder Schritt nennt den genauen Ort in der Verwaltung (Bereich in der Leiste oben → Seite links
→ Schaltfläche). Das dauert etwa eine halbe Stunde.

Haben Sie die **Standardinhalte** installiert, gibt es manches schon – z. B. Mitgliedsarten wie *Ordentliches Mitglied*
und mit Kindern das Formular *Sicherheitsblatt*. Verwenden Sie sie, ändern Sie sie oder legen Sie eigene
an, wie hier gezeigt.

## Mitgliedsart oder Gruppe?

Beide fassen Personen zusammen, aber für verschiedene Zwecke:

| | **Mitgliedsart** | **Gruppe** |
|---|---|---|
| Was es ist | eine **rechtliche Mitgliedschaft** in Ihrer Organisation | eine **Zusammenfassung von Personen** |
| Beispiele | *Ordentliches Mitglied*, *Außerordentliches Mitglied*, *Ehrenmitglied* | *Team*, *Vorstand*, *Küche*, *Kinder 8–12*, *Mitglieder mit Mitgliedsnummer* |
| Hat | einen ersten und letzten Tag, einen **Beitrag** je Monat, Quartal, Halbjahr oder Jahr, eine Beitrittsgebühr | Mitglieder von Hand oder nach **Regeln** (Alter, Mitgliedschaft, Rolle, Stammdatenfeld …) |
| Eine Person hat | je Art eine laufende Mitgliedschaft (Mitgliedschaften derselben Art überschneiden sich nie) – meist nur eine | **beliebig viele** Gruppen zugleich |
| Wofür | wer Mitglied ist, die Rechnungen über den Jahresbeitrag, die Mitgliedsnummer | Aussendungen, Rechte in der Verwaltung, Formulare und Felder nur für manche Personen, Listen |

```text
                     Alex                      Kim (10)                  Robin
 Mitgliedsart        Ordentliches Mitglied     –                         Außerordentl. Mitglied
                     seit 2024, zahlt 30,00                              seit 2026, zahlt 15,00
 Gruppen             Team, Vorstand,           Kinder 8–12               Mitglieder (nach Regel)
                     Mitglieder (nach Regel)   (nach Regel: Alter)
```

**Faustregel:** Geht es darum, *Mitglied zu sein* (mit Beitrag und Daten, die rechtlich zählen), ist es eine
Mitgliedsart. Für alles andere – wer eine Mail bekommt, wer was darf, wer ein Formular sieht – nehmen Sie eine Gruppe.
Eine Gruppe **nach Regeln** kann den Mitgliedschaften folgen: Die Regel *Mitgliedschaft* nimmt alle mit einer laufenden
Mitgliedschaft einer Art in die Gruppe auf, und sie bleibt von selbst aktuell.

## 1. Die erste Mitgliedsart

*Personen → Mitgliedsarten → Mitgliedsart anlegen* (ein Fenster öffnet sich):

1. **Name**: z. B. `Ordentliches Mitglied`.
2. **Mitgliedsbeitrag**: angehakt, dann **Jahresbeitrag**, z. B. `30,00`.
3. **Anlegen**. Alles Weitere (Beitragsintervall, Beitrittsgebühr, Ertragskonto …) kommt später mit *Weitere Funktionen
   hinzufügen* dazu.

Die Standardinhalte bringen schon *Ordentliches Mitglied*, *Außerordentliches Mitglied* und *Ehrenmitglied* mit; benennen
Sie sie um oder löschen Sie sie nach Bedarf. Wer nur für eine Veranstaltung Mitglied wird, braucht keine eigene Art
([Mitgliedschaft für die Dauer einer Veranstaltung](../people/memberships.md)).

Den Jahresbeitrag verrechnet später die Automatisierung *Mitgliedsbeiträge*
([Mitgliedschaften](../people/memberships.md#mitgliedsarten-und-beiträge)).

## 2. Die erste Gruppe

*Personen → Gruppen → Gruppe anlegen*:

1. **Name**: z. B. `Team`.
2. **Art**: *Von Hand* – Sie fügen die Mitglieder selbst hinzu. (*Nach Regeln* füllt die Gruppe von selbst, z. B.
   *Mitgliedschaft* ist *Ordentliches Mitglied*, oder *Alter* von 8 bis 12.)
3. **Gruppe anlegen**. Die Seite der Gruppe öffnet sich; darunter steht die Liste **Mitglieder** mit **Person hinzufügen**.

Personen fügen Sie in Schritt 3 hinzu. Mehr: [Gruppen](../people/groups.md).

## 3. Das erste Mitglied

*Personen → Personen → Person anlegen*:

1. **Person**: *Vorname*, *Nachname*, *Geburtsdatum*, *Geschlecht*.
2. **Adresse**: Straße, PLZ, Ort, Land (durchsuchbare Liste, z. B. *AT – Österreich*).
3. **Kontaktdaten**: *E-Mail* und *Mobilnummer* – je Person eine. Die Adresse dient für die Anmeldung im Portal, für
   Informationen und Rechnungen.
4. **Person anlegen**. Die Seite der Person öffnet sich.

Jetzt bekommt die Person die Mitgliedschaft: auf der Seite der Person, Liste **Mitgliedschaften** → **Mitgliedschaft
hinzufügen** → *Mitgliedsart* `Ordentliches Mitglied`, *Erster Tag* (heute ist eingetragen), kein *Letzter Tag* →
speichern.

Und in die Gruppe: auf der Seite der Gruppe (*Personen → Gruppen → Team*) **Person hinzufügen** und die Person wählen –
oder in *Personen → Personen* mehrere Personen auswählen und die Sammelaktion **Zu einer Gruppe hinzufügen** verwenden.

```text
 Alex Beispiel ── Mitgliedschaft: Ordentliches Mitglied, ab 1.1.2027, ohne letzten Tag ── zahlt 30,00 im Jahr
               └─ Gruppen: Team
```

Viele Mitglieder auf einmal kommen mit dem Import ([Import](../people/import.md)).

## 4. Veranstaltungsreihe und Veranstaltung

Eine **Veranstaltungsreihe** fasst die Veranstaltungen zusammen, die sich wiederholen, z. B. das *Ferienlager* jedes
Jahres; Kasmin verwendet sie für Statistiken, „zuletzt dabei“ auf der Warteliste und Gruppen nach Regeln.

*Veranstaltungen → Veranstaltungsreihen → Veranstaltungsreihe anlegen*: **Name** `Ferienlager` → **Veranstaltungsreihe anlegen**.

Die Veranstaltung selbst kommt in Schritt 6, nach ihrem Anmeldeformular – damit Sie das Formular gleich auswählen
können.

## 5. Das Anmeldeformular mit den Stornobedingungen

Die Fragen, die bei einer Anmeldung gestellt werden, sind ein Formular der Art *Fragen einer Veranstaltung*.

*Personen → Formulare → Formulare → Formular anlegen*:

1. **Art**: *Fragen einer Veranstaltung* (später nicht änderbar). **Name**: z. B. `Fragen Ferienlager`.
2. **Felder → Feld hinzufügen** für jede Frage. Für die Stornobedingungen:
   - **Typ** *Einwilligung*,
   - **Bezeichnung** `Ich akzeptiere die Stornobedingungen.`,
   - **Hilfetext (Tooltip)** eine kurze Zusammenfassung, z. B. `Kostenlose Stornierung bis 1. Juni; danach wird die
     Anzahlung nicht erstattet.`,
   - **Pflichtfeld** ein – eine Pflicht-Einwilligung muss mit *Ja* beantwortet werden, sonst wird die Anmeldung nicht
     abgeschickt.
3. Weitere Fragen nach Wunsch, z. B. *Anreise mit dem Bus?* (*Ja / Nein*).
4. **Formular anlegen**.

Der Text einer Einwilligung wird mit der Antwort genau so gespeichert, wie er angezeigt wurde – Sie können also immer
nachweisen, was akzeptiert wurde.

## 6. Die Veranstaltung: Termin, Preis, Plätze

*Veranstaltungen → Veranstaltungen → Veranstaltung anlegen → Leer beginnen*:

1. **Veranstaltung**: **Titel** `Ferienlager 2027`, **Reihe** `Ferienlager`, **Beginn** und **Ende**, **Ort**.
2. **Status**: *Anmeldung offen* – nur zu offenen Veranstaltungen kann man sich anmelden (lassen Sie *Entwurf*, solange
   Sie vorbereiten). Mit *Anmeldung öffnet* und *Anmeldung schließt* wechselt der Status zu diesen Zeiten von selbst.
3. Reiter **Rollen und Plätze**, *Rolle hinzufügen*:
   - **Name**: z. B. `Kind` (oder `Teilnahme`), **Art der Rolle** *Teilnahme*;
   - **Plätze**: z. B. `40` (leer = unbegrenzt) – sind sie vergeben, kommen weitere Anmeldungen auf die Warteliste;
   - **Mindestalter** / **Höchstalter**: z. B. `8` und `12`;
   - **Anmeldung durch**: *Erziehungsberechtigte* für Kinder (sie melden im Portal an), *Person selbst* für Erwachsene;
   - **Preis**: z. B. `300,00`;
   - **Fragen bei der Anmeldung**: das Formular aus Schritt 5.
4. Reiter **Preise und Raten**: ein **Ratenplan** mit Raten (Anzahlung und Rest), wenn Sie wollen, und unter *Weitere Funktionen
   hinzufügen* → *Storno* die **Stornogebühr** und die **Stornobedingungen** (der Text, der vor der Anmeldung und beim Stornieren
   angezeigt wird) ([Rechnungen](../money/invoices.md)).
5. **Veranstaltung anlegen**.

```text
 Ferienlager 2027 · 5.–12. Aug. 2027 · Anmeldung offen
   Rolle Kind: 40 Plätze, Alter 8–12, Anmeldung durch Erziehungsberechtigte, 300,00, Fragen „Fragen Ferienlager“
   Stornobedingungen: „Kostenlose Stornierung bis 1. Juni …“
```

Mehr: [Veranstaltungen](../events/events.md), [Rollen der Teilnehmenden](../events/events.md).

## 7. Der Link: öffentliches Formular oder Portal

Wie angemeldet wird, hängt davon ab, wer anmeldet:

| Wer anmeldet | Weg | Link zum Verschicken |
|---|---|---|
| **Erwachsene selbst** (Mitglieder, Team, ein Verein ohne Kinder) | ein **öffentliches Formular** *Anmeldung zu einer Veranstaltung* – ohne Anmeldung im Portal | `https://verein.example.org/f/sommerlager-2027` |
| **Kinder, durch ihre erziehungsberechtigte Person** | das **Portal**: Die erziehungsberechtigte Person meldet sich an, fügt das Kind hinzu und meldet es an (öffentliche Formulare nehmen keine Kinder) | `https://verein.example.org/` (Startseite mit *Anmelden* und *Zum ersten Mal registrieren*) |

**Öffentliches Formular** – *Personen → Formulare → Öffentliche Formulare → Öffentliches Formular anlegen*:

1. **Art** *Anmeldung zu einer Veranstaltung*, **Titel** `Ferienlager 2027`.
2. **Adresse**: aus dem Titel vorgeschlagen; darunter zeigt *Adresse des Formulars:* die ganze Adresse mit **Kopieren**.
3. **Veranstaltung** `Ferienlager 2027`, **Rolle** die Rolle aus Schritt 6. Die Fragen der Rolle (Schritt 5, mit der
   Zustimmung zu den Stornobedingungen) werden im Formular gestellt.
4. **Mindestalter**: 18 ist voreingestellt; **Öffnet** / **Schließt** nach Wunsch.
5. **Aktiv** einschalten – ein neues Formular beginnt ausgeschaltet – und **Anlegen**.

Wer das Formular absendet, bestätigt die Adresse mit einem Link in einer Mail; erst dann wird die Anmeldung gespeichert
([Anmeldung → Öffentliche Formulare](../events/registration.md#öffentliche-formulare-einrichten)).

**Portal für Familien** – Familien, die noch nicht in Kasmin sind, registrieren sich selbst mit dem Formular
*Registrierung (Familienkonto)*. Jede Installation hat eines, ausgeschaltet: *Personen → Formulare → Öffentliche
Formulare → Registrierung (Familienkonto)* → **Aktiv** einschalten. Dann zeigt die Startseite *Zum ersten Mal
registrieren*. Familien, die Sie importiert oder eingetragen haben, melden sich einfach an. Das
[Portal-Handbuch](../portal/registrations.md) erklärt ihnen die Anmeldung.

## 8. Den Link verschicken

**Per Mail an Ihre Mitglieder:**

1. *Kommunikation → Mailvorlagen → Mailvorlage anlegen*: **Name** `Anmeldung Ferienlager`, **Gruppe** *Allgemein*, **Betreff** und
   **Text** mit dem Link – ein Link allein in einem Absatz wird zu einer Schaltfläche. **Mailvorlage anlegen**.
2. *Kommunikation → Aussendungen → Aussendung anlegen*: **Name**, **Mailvorlage** aus Schritt 1, **Empfängerkreis** → **Gruppen**:
   eine Gruppe nach Regeln *Mitgliedschaft ist Ordentliches Mitglied* (oder *Team* aus Schritt 2). Mit Kindern entscheidet
   **Senden an**, ob die Erziehungsberechtigten, die Person selbst oder beide sie bekommen. **Als Entwurf speichern**.
3. In der Liste der Aussendungen: **Vorbereiten** erzeugt alle Mails und hält sie zurück, **Durchsehen** zeigt sie
   einzeln und wer ausgelassen wird, **Senden** fragt noch einmal nach und verschickt sie dann.

Statt einer Gruppe können Sie *Personen → Personen* filtern (z. B. nach Mitgliedsart), die Personen auswählen und **An
die Auswahl schreiben** verwenden: Das legt einen Entwurf einer Aussendung für sie an.

**Auf Ihrer Website:** Setzen Sie die Adresse des öffentlichen Formulars (oder der Startseite) als Link oder Schaltfläche
auf Ihre Website. Ein öffentliches Formular lässt sich auch in eine Seite Ihrer Website einbetten: Hängen Sie `?embed=1` an
die Adresse; in Kasmin ist nichts einzurichten
([Planung → Öffentliche Seite und Einbettung](../events/templates.md#seiten-auf-der-website-einbetten)).

## Wie es weitergeht

- [Rollen](../administration/roles.md): Ihrem Team Zugang zur Verwaltung geben.
- [Formulare und Sicherheitsblatt](../events/forms.md): das Sicherheitsblatt und die Formulare, die von Jahr zu Jahr
  bleiben.
- [Rechnungen](../money/invoices.md): Daten der Organisation, Rechnungslauf, Zahlungen.
- [Automatisierungen](../administration/automations.md): Erinnerungen, Mitgliedsbeiträge, Erinnerungen an das Sicherheitsblatt.
- Das [Portal-Handbuch](../portal/overview.md) für Ihre Familien und Mitglieder.

## Erste Anmeldung

Kasmin hat zwei Türen, beide unter der Adresse Ihrer Installation:

| Adresse | Für | Was es ist |
|---|---|---|
| `https://verein.example.org/admin` | die Verwaltung: Administration, Vorstand, Leitung, Team mit Rechten | die **Verwaltung**: Personen, Veranstaltungen, Mails, Rechnungen, Einstellungen |
| `https://verein.example.org/portal` | Erziehungsberechtigte, Teilnehmende, Mitglieder, Team | das **Portal**: die eigenen Daten, Kinder, Anmeldungen, Rechnungen ([Portal-Handbuch](../portal/overview.md)) |

Die Startseite `https://verein.example.org/` führt alle, die angemeldet sind, zur richtigen Tür: Personen mit einer Rolle
in der Verwaltung nach `/admin`, alle anderen nach `/portal`. Für beides gibt es eine Anmeldung.

### 1. Anmelden

**Gleich nach der Installation auf Webhosting** klicken Sie auf der letzten Seite **Kasmin öffnen**: Sie sind angemeldet. Öffnen Sie
danach den Link in der Mail, die Kasmin Ihnen schickt – damit ist Ihre Adresse bestätigt, und der gelbe Hinweis verschwindet. Kommt
keine Mail an, korrigieren Sie den Mailserver unter *Administration → E-Mail-Versand*, **bevor** Sie sich abmelden.

Später und bei Docker:

1. Öffnen Sie `https://verein.example.org/admin`. Sie landen auf der Seite **Anmelden**.
2. Geben Sie die **E-Mail-Adresse der ersten Person mit Administrationsrechten** ein, die Sie bei der Installation
   angegeben haben, und tippen Sie auf **Anmeldelink senden**.
3. Kasmin schickt eine Mail *Ihr Anmeldelink für …* mit einem Link und einem Code aus sechs Zeichen, z. B. `K7M-2QX`.
   Öffnen Sie den Link und tippen Sie auf **Weiter**, oder geben Sie den Code auf der Seite *Code eingeben* ein. Beide
   gelten 30 Minuten und einmal.
4. Sie sind in der Verwaltung. Die erste Anmeldung bestätigt auch Ihre Adresse.

Personen mit Administrationsrechten melden sich immer mit einem neuen Link an (ihr Gerät wird nie gemerkt), und jede
Anmeldung mit einer Verwaltungsrolle wird allen Administrierenden per Mail gemeldet. Die Einzelheiten:
[Anmeldung](../administration/login.md).

**Keine Mail?** Sehen Sie im Spam-Ordner nach. Kommt in einigen Minuten nichts, stimmt der Mailserver nicht: beim
Webhosting hilft [dieser Weg](../installation/technical/installer.md#ein-ohne-prüfung-gespeicherter-mailserver-ist-falsch), bei
Docker die Variablen `KASMIN_MAIL_` und `docker logs kasmin`. Die Anmeldeseite antwortet absichtlich bei jeder Adresse
gleich, darum kann sie nicht sagen, was schiefging.

### 2. Sich in der Verwaltung zurechtfinden

Die Leiste oben hat die Bereiche **Personen**, **Veranstaltungen**, **Kommunikation**, **Finanzen** und
**Administration**; die Navigation links zeigt die Seiten des offenen Bereichs. Jede Seite hat unter ihrem Titel einen
Link **Hilfe zu dieser Seite**, der die passende Seite dieser Dokumentation öffnet; die Seiten des Bereichs **Finanzen**
haben stattdessen oben rechts einen Knopf **Anleitung**. Der Bereich **Finanzen** hat ein eigenes Menü mit zehn Einträgen –
Seiten, die zusammengehören, sind Tabs – und oben die Buchungsperiode, in der Sie arbeiten
([Das Menü der Buchhaltung](../accounting/do-i-need-it.md#menu)).

### 3. Prüfen, dass Mails ankommen

Anmeldungen, Bestätigungen, Rechnungen und Erinnerungen gehen alle per Mail. Tragen Sie das Mailkonto einmal in der
Verwaltung ein:

1. *Administration → E-Mail-Versand*.
2. **Absender**: *Absendername* (z. B. der Name Ihrer Organisation), *Absenderadresse*, freiwillig eine
   *Antwortadresse*.
3. **Mailkonto**: *Zustellung* *Über SMTP-Server*; unter *SMTP* Server, Port (465 mit SSL, 587 mit STARTTLS),
   Verschlüsselung, Benutzername und Passwort des Postfachs. Bei Docker ist das aus den Variablen schon ausgefüllt.
4. Speichern, dann oben **Testmail** tippen und an Ihre eigene Adresse senden.

Ab jetzt gilt das Mailkonto der Verwaltung (beim Webhosting ersetzt es die Zeilen `MAIL_` in `.env`). Alle anderen Mails
gehen über eine Warteschlange, die der **Cronjob** alle 5 Minuten abarbeitet – eine Bestätigung kann also bis zu fünf
Minuten dauern. Mehr: [Mail](../communication/mail.md).

### 4. Den Systemstatus ansehen

*Administration → System → Systemstatus* (nur Administration) prüft die Installation. Gehen Sie die **Prüfungen** oben
durch; rote und gelbe Zeilen sagen, was zu tun ist. Am wichtigsten nach einer Installation:

| Prüfung | In Ordnung, wenn | Wenn nicht |
|---|---|---|
| Cronjob | er in den letzten 15 Minuten lief | einrichten: [Hosting → Der Cronjob](../installation/overview.md#der-cronjob-erforderlich) (bei Docker nicht nötig) |
| Dateien außerhalb von public/ | der Webserver `.env` nicht ausliefert | die Domain auf `public/` zeigen lassen: [Hosting](../installation/overview.md#der-ordner-der-domain-public) |
| Speicher, PHP-Version, Datenbank | grün | Ihren Hoster fragen; [was der Server bieten muss](../installation/overview.md#was-der-server-bieten-muss) |
| Schlüssel der Installation | gesichert | siehe nächster Schritt |
| Mail: DNS-Einträge | SPF, DKIM und DMARC gefunden | die angezeigten Einträge veröffentlichen, damit Ihre Mails nicht im Spam landen |

Alle Prüfungen und was sie bedeuten: [Systemstatus](../administration/system.md#systemstatus).

### 5. Den Schlüssel der Installation sichern

Sicherheitsblätter und IBANs werden mit dem **Schlüssel der Installation** verschlüsselt gespeichert. Der Schlüssel ist
in keinem Backup: Ohne ihn sind diese Daten nach dem Verlust des Servers nicht mehr lesbar. Wählen Sie auf der
Systemseite, Abschnitt **Schlüssel sichern**, **Als Datei herunterladen, verschlüsselt mit einem selbst gewählten
Passwort (empfohlen)**, bestätigen Sie mit dem Code, den Kasmin Ihnen per Mail schickt (*Code per Mail senden*), und
bewahren Sie die Datei **getrennt von den Backups** auf, z. B. in Ihrem Passwortsafe. Kasmin erinnert alle
Administrierenden, bis das erledigt ist. Einzelheiten: [System → Schlüssel sichern](../installation/backup.md#schlüssel-sichern).

### 6. Das Portal

Öffnen Sie `https://verein.example.org/portal`. Als erste Person mit Administrationsrechten haben Sie keine Kinder, darum
sagt das Portal, dass Ihr Konto für die Verwaltung ist, und bietet **Zur Verwaltungsoberfläche** an. Um das Portal so zu
sehen, wie eine Familie es sieht, öffnen Sie eine Person in der Verwaltung (*Personen → Personen*) und tippen auf **Als
Erziehungsberechtigte anzeigen**: Das Portal öffnet sich nur lesend, genau so, wie diese Person es sieht, und die Vorschau
wird im Audit-Protokoll vermerkt.

### Nächster Schritt

[Ersteinrichtung](first-setup.md): die erste Mitgliedsart und Gruppe, ein Mitglied, eine Veranstaltung und ein
Anmeldeformular.
