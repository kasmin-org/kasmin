# E-Mail-Versand einrichten

## Wofür ist das?

Kasmin sendet Anmeldelinks, Rechnungen und Erinnerungen per Mail. Dafür braucht es ein **Mailkonto** (wie es sendet) und einen **Absender** (was die Empfängerinnen und Empfänger sehen). Beides stellen **nur Administratorinnen und Administratoren** ein, auf einer Seite: *Administration → E-Mail-Versand*. Bei der Installation tragen Sie schon einen Mailserver ein ([Schritt 5](web-hosting.md#5-den-mailserver-eintragen)); dieselben Angaben ändern Sie hier später.

## Wann nehme ich welchen Versandweg?

| Versand über | Wann |
| --- | --- |
| **Mailserver** (SMTP) | fast immer: der Mailserver Ihres Hosters, Ihres Postfach-Anbieters, von Microsoft 365 oder Google |
| **Direkt an den Mailserver der Empfänger** | nur auf einem eigenen Server mit offenem Port 25; auf Webspace meist nicht möglich |

Einen Versand über PHP `mail()` oder `sendmail` gibt es nicht: Er wäre unverschlüsselt und ohne Signatur.

Der **Mailserver** ist der übliche Weg: Der Server Ihres Webhosters oder Postfachs nimmt jede Mail entgegen und stellt sie zu. Ein *Relay* ist ein solcher Server, der Mails ohne Anmeldung annimmt, meist im eigenen Netz.

**Direkt** ist für Fachleute: Kasmin stellt jede Mail selbst dem Mailserver der Empfänger zu. Dafür braucht Ihr Server:

- einen nach außen offenen **Port 25** (Webhosting und die meisten Cloud-Anbieter sperren ihn),
- einen **SPF**-Eintrag im DNS Ihrer Domain, der Ihren Server zum Senden erlaubt,
- einen **DMARC**-Eintrag, der sagt, was Empfänger mit Mails tun, die die Prüfungen nicht bestehen,
- am besten eine **DKIM**-Signatur (unten) und einen dazu passenden Rückwärtsnamen (PTR) der Serveradresse.

Der *Systemstatus* prüft SPF, DMARC und DKIM Ihrer Absenderdomain und schlägt fehlende Einträge vor.

## Beispiel

Der Musikverein Musterdorf sendet über das Postfach `office@example.org` bei seinem Hoster: Server `mail.example.org`, Verschlüsselung STARTTLS, Port 587, Absender „Musikverein Musterdorf“.

## So geht’s

### Das Mailkonto und den Absender einstellen

1. Öffnen Sie *Administration → E-Mail-Versand*.
2. Tragen Sie unter *Absender* den *Absendernamen* und die *Absenderadresse* ein. Auf Wunsch eine *Antwortadresse*. Es gibt einen Absender für die ganze Installation.
3. Wählen Sie bei *Versand über* **Mailserver**. Tragen Sie *Server*, *Port*, *Verschlüsselung*, *Benutzername* und *Passwort* ein. Bei SSL/TLS ist der Port meist 465, bei STARTTLS 587. Das Zertifikat prüft Kasmin immer. Ein Relay ohne Anmeldung (z. B. im eigenen Netz) geht auch: Lassen Sie Benutzername und Passwort leer.
4. Optional **IMAP**: Dann kann Kasmin eine Kopie jeder gesendeten Mail im *Ordner für gesendete Mails* ablegen (z. B. `Sent`) und erkennen, welche Mails unzustellbar waren.
5. Tragen Sie unter *Versandgrenzen* ein, wie viele Mails Ihr Anbieter *pro Minute*, *pro Stunde* und *pro Tag* erlaubt. Mails über der Grenze gehen beim nächsten Durchlauf hinaus.
6. Speichern Sie und klicken Sie **Testmail**. Sie sehen, wohin sie ging, oder den Grund des Fehlers. Ist der Mail-Testmodus an, geht auch die Testmail an die Testadresse; im Betreff steht der eingegebene Empfänger.

Zum Ausprobieren gibt es den Mail-Testmodus: [Den Testmodus nutzen](../communication/mail.md#den-testmodus-nutzen).

### Zwei Versandwege

Beim Versand über einen Mailserver signiert Kasmin nichts: Das ist Sache des Mailservers. Bei direkter Zustellung können Sie die Mails mit **DKIM** signieren. DKIM ist eine Signatur in jeder Mail, die der empfangende Server gegen einen öffentlichen Schlüssel im DNS Ihrer Domain prüft. **Ohne DKIM-Schlüssel sendet Kasmin trotzdem, aber unsigniert. Viele Empfänger behandeln solche Mails als Spam.**

DKIM für die direkte Zustellung einrichten, z. B. für den Absender `office@verein.example`:

1. Wählen Sie *Versand über: Direkt an den Mailserver der Empfänger* und speichern Sie.
2. Klicken Sie oben auf **DKIM-Schlüssel erzeugen**. Kasmin setzt, wenn das Feld leer ist, den *DKIM-Selektor* (z. B. `kasmin202612`) und zeigt den DNS-Eintrag: `kasmin202612._domainkey.verein.example TXT "v=DKIM1; k=rsa; p=…"`.
3. Setzen Sie den Eintrag bei Ihrer Domain. Das Feld *DKIM-Domain* brauchen Sie nur, wenn sie von der Domain der Absenderadresse abweicht.
4. Der *Systemstatus* zeigt bei *Mail: DNS-Einträge* die DKIM-Zeile grün, sobald der Eintrag stimmt. Ein neuer Schlüssel ersetzt den alten sofort: Die Zeile bleibt rot, bis der neue Eintrag gesetzt ist.

Der Systemstatus prüft auch SPF und DMARC Ihrer Absenderdomain und schlägt fehlende Einträge vor.

## Typische Fehler

- **Der Test schlägt fehl.** *Authentication failed*: Benutzer oder Passwort falsch (oft ist der Benutzer die ganze Mailadresse). *Connection could not be established*: Server, Port oder Verschlüsselung falsch, oder das Hosting sperrt den Port. *Sender address rejected*: Der Absender muss zum Postfach gehören.
- **Die Mails bleiben liegen.** Der [Cronjob](cron.md) läuft nicht.
- **Mails landen im Spam.** Prüfen Sie SPF, DKIM und DMARC im Systemstatus.
- **Niemand kann sich anmelden.** Der Testmodus ist an, oder das Mailkonto ist falsch.

## Verwandte Themen

- [Mails und Vorlagen](../communication/mail.md)
- [Cronjob](cron.md)
- [Probleme und Lösungen](troubleshooting.md)
- [Systemstatus](../administration/system.md)
