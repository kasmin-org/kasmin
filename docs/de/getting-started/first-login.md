# Erste Anmeldung

Kasmin hat zwei Türen, beide unter der Adresse Ihrer Installation:

| Adresse | Für | Was es ist |
|---|---|---|
| `https://ferienlager.example.org/admin` | die Verwaltung: Administration, Vorstand, Leitung, Team mit Rechten | die **Verwaltung**: Personen, Veranstaltungen, Mails, Rechnungen, Einstellungen |
| `https://ferienlager.example.org/portal` | Erziehungsberechtigte, Teilnehmende, Mitglieder, Team | das **Portal**: die eigenen Daten, Kinder, Anmeldungen, Rechnungen ([Portal-Handbuch](../portal/overview.md)) |

Die Startseite `https://ferienlager.example.org/` führt alle, die angemeldet sind, zur richtigen Tür: Personen mit einer Rolle
in der Verwaltung nach `/admin`, alle anderen nach `/portal`. Für beides gibt es eine Anmeldung.

## 1. Anmelden

**Gleich nach der Installation auf Webhosting** klicken Sie auf der letzten Seite **Kasmin öffnen**: Sie sind angemeldet. Öffnen Sie
danach den Link in der Mail, die Kasmin Ihnen schickt – damit ist Ihre Adresse bestätigt, und der gelbe Hinweis verschwindet. Kommt
keine Mail an, korrigieren Sie den Mailserver unter *Administration → E-Mail-Versand*, **bevor** Sie sich abmelden.

Später und bei Docker:

1. Öffnen Sie `https://ferienlager.example.org/admin`. Sie landen auf der Seite **Anmelden**.
2. Geben Sie die **E-Mail-Adresse der ersten Person mit Administrationsrechten** ein, die Sie bei der Installation
   angegeben haben, und tippen Sie auf **Anmeldelink senden**.
3. Kasmin schickt eine Mail *Ihr Anmeldelink für …* mit einem Link und einem Code aus sechs Zeichen, z. B. `K7M-2QX`.
   Öffnen Sie den Link und tippen Sie auf **Weiter**, oder geben Sie den Code auf der Seite *Code eingeben* ein. Beide
   gelten 30 Minuten und einmal.
4. Sie sind in der Verwaltung. Die erste Anmeldung bestätigt auch Ihre Adresse.

Personen mit Administrationsrechten melden sich immer mit einem neuen Link an (ihr Gerät wird nie gemerkt), und jede
Anmeldung mit einer Verwaltungsrolle wird allen Administrierenden per Mail gemeldet. Die Einzelheiten:
[Anmeldung](../admin/login.md).

**Keine Mail?** Sehen Sie im Spam-Ordner nach. Kommt in einigen Minuten nichts, stimmt der Mailserver nicht: beim
Webhosting hilft [dieser Weg](../operations/installation.md#ein-ohne-prüfung-gespeicherter-mailserver-ist-falsch), bei
Docker die Variablen `KASMIN_MAIL_` und `docker logs kasmin`. Die Anmeldeseite antwortet absichtlich bei jeder Adresse
gleich, darum kann sie nicht sagen, was schiefging.

## 2. Sich in der Verwaltung zurechtfinden

Die Leiste oben hat die Bereiche **Personen**, **Veranstaltungen**, **Kommunikation**, **Buchhaltung** und
**Administration**; die Navigation links zeigt die Seiten des offenen Bereichs. Jede Seite hat unter ihrem Titel einen
Link **Hilfe zu dieser Seite**, der die passende Seite dieser Dokumentation öffnet; die Seiten des Bereichs **Buchhaltung**
haben stattdessen oben rechts einen Knopf **Anleitung**. Der Bereich **Buchhaltung** hat ein eigenes Menü mit zehn Einträgen –
Seiten, die zusammengehören, sind Tabs – und oben die Buchungsperiode, in der Sie arbeiten
([Das Menü der Buchhaltung](../admin/accounting.md#menu)).

## 3. Prüfen, dass Mails ankommen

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
Minuten dauern. Mehr: [Mail](../admin/mail.md).

## 4. Den Systemstatus ansehen

*Administration → System → Systemstatus* (nur Administration) prüft die Installation. Gehen Sie die **Prüfungen** oben
durch; rote und gelbe Zeilen sagen, was zu tun ist. Am wichtigsten nach einer Installation:

| Prüfung | In Ordnung, wenn | Wenn nicht |
|---|---|---|
| Cronjob | er in den letzten 15 Minuten lief | einrichten: [Hosting → Der Cronjob](../admin/hosting.md#der-cronjob-erforderlich) (bei Docker nicht nötig) |
| Dateien außerhalb von public/ | der Webserver `.env` nicht ausliefert | die Domain auf `public/` zeigen lassen: [Hosting](../admin/hosting.md#der-ordner-der-domain-public) |
| Speicher, PHP-Version, Datenbank | grün | Ihren Hoster fragen; [was der Server bieten muss](../admin/hosting.md#was-der-server-bieten-muss) |
| Schlüssel der Installation | gesichert | siehe nächster Schritt |
| Mail: DNS-Einträge | SPF, DKIM und DMARC gefunden | die angezeigten Einträge veröffentlichen, damit Ihre Mails nicht im Spam landen |

Alle Prüfungen und was sie bedeuten: [Systemstatus](../admin/system.md#systemstatus).

## 5. Den Schlüssel der Installation sichern

Sicherheitsblätter und IBANs werden mit dem **Schlüssel der Installation** verschlüsselt gespeichert. Der Schlüssel ist
in keinem Backup: Ohne ihn sind diese Daten nach dem Verlust des Servers nicht mehr lesbar. Wählen Sie auf der
Systemseite, Abschnitt **Schlüssel sichern**, **Als Datei herunterladen, verschlüsselt mit einem selbst gewählten
Passwort (empfohlen)**, bestätigen Sie mit dem Code, den Kasmin Ihnen per Mail schickt (*Code per Mail senden*), und
bewahren Sie die Datei **getrennt von den Backups** auf, z. B. in Ihrem Passwortsafe. Kasmin erinnert alle
Administrierenden, bis das erledigt ist. Einzelheiten: [System → Schlüssel sichern](../admin/system.md#schlüssel-sichern).

## 6. Das Portal

Öffnen Sie `https://ferienlager.example.org/portal`. Als erste Person mit Administrationsrechten haben Sie keine Kinder, darum
sagt das Portal, dass Ihr Konto für die Verwaltung ist, und bietet **Zur Verwaltungsoberfläche** an. Um das Portal so zu
sehen, wie eine Familie es sieht, öffnen Sie eine Person in der Verwaltung (*Personen → Personen*) und tippen auf **Als
Erziehungsberechtigte anzeigen**: Das Portal öffnet sich nur lesend, genau so, wie diese Person es sieht, und die Vorschau
wird im Audit-Protokoll vermerkt.

## Nächster Schritt

[Ersteinrichtung](first-setup.md): die erste Mitgliedsart und Gruppe, ein Mitglied, eine Veranstaltung und ein
Anmeldeformular.
