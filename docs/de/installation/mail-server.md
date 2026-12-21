# E-Mail-Versand

## Versand: Mailkonto und Absender

*Administration → E-Mail-Versand* ist eine Seite für die ganze Installation:

- **Absender**: der Name und die Adresse, mit denen jede Mail hinausgeht, und auf Wunsch eine Antwortadresse für die Antworten.
  Es gibt einen Absender. Vorlagen und Aussendungen wählen keinen aus.
- **Mailkonto**: wie die Mails gesendet werden – *Versand über* einen Mailserver (SMTP: SSL/TLS auf Port 465 oder STARTTLS
  auf 587, das Zertifikat wird immer geprüft) oder direkte Zustellung, siehe [Zwei Versandwege](#zwei-versandwege) – und auf
  Wunsch IMAP. Nur mit IMAP („senden und empfangen“) kann Kasmin eine Kopie
  jeder gesendeten Mail in einem Ordner ablegen (z. B. `Sent`) und erkennen, welche Mails unzustellbar waren. Die Versandgrenzen
  (pro Minute, Stunde, Tag) richten sich nach den Grenzen Ihres Anbieters – Mails über der Grenze gehen beim nächsten Durchlauf hinaus.
- *Testmail* prüft die Verbindung; *DKIM-Schlüssel erzeugen* gibt es nur bei direkter Zustellung.

Die **Installation** richtet Konto und Absender schon ein: `/install`, `kasmin:install` und optional das Setup-Skript fragen nach
den SMTP-Daten, melden sich am Server an und schicken eine Testmail an die erste Person mit Administrationsrechten, bevor etwas
installiert wird – damit die Mail mit dem ersten Anmeldelink ankommt; siehe [Installation → Mailserver](technical/installer.md#mailserver).
Was dort eingetragen wurde, zeigt und ändert diese Seite wie alles, was hier eingetragen wird.

Warum zwei Teile auf einer Seite: Das Konto ist die technische Verbindung (Server, Benutzername, Passwort), der Absender ist das, was
die Empfängerinnen und Empfänger sehen. Eines von jedem genügt für eine Organisation und ist leicht richtig zu halten.

### Zwei Versandwege

| Versand über | Wann | DKIM-Signatur | DKIM-Zeile im Systemstatus | SPF, DMARC |
|---|---|---|---|---|
| **Mailserver** – der übliche Weg: der Mailserver Ihres Anbieters (Webhoster, Postfach-Anbieter, Microsoft 365, Google) oder ein Relay. Benutzername und Passwort sind freiwillig: Ein Relay ohne Anmeldung (z. B. im eigenen Netz) geht genauso, die Felder bleiben dann leer | fast immer | Sache des Mailservers; Kasmin signiert hier nie | keine | geprüft |
| **Direkt an den Mailserver der Empfänger** – Kasmin übergibt jede Mail selbst (Port 25, verschlüsselt, Zertifikat geprüft) | eigener Server mit offenem Port 25; auf Webhosting meist nicht möglich | freiwillig, durch Kasmin | Eintrag mit dem Schlüssel verglichen; ohne Schlüssel eine Warnung | geprüft |

DKIM ist eine Signatur im Kopf jeder Mail; der empfangende Server prüft sie gegen einen öffentlichen Schlüssel im DNS der
Absenderdomain (TXT-Eintrag unter `<Selektor>._domainkey.<Domain>`). **Ohne DKIM-Schlüssel sendet Kasmin bei direkter
Zustellung trotzdem – unsigniert. Viele Empfänger behandeln solche Mails als Spam**; erzeugen Sie den Schlüssel, wenn Sie
den DNS-Eintrag setzen können.

Einen Versand über PHP `mail()` oder `sendmail` hat Kasmin nicht: Auf Webhosting senden sie unverschlüsselt und ohne
Signatur unter dem Namen des Hosters.

**DKIM für die direkte Zustellung einrichten**, z. B. für den Absender `office@verein.example`:

1. *Versand über: Direkt an den Mailserver der Empfänger* wählen, speichern.
2. *DKIM-Schlüssel erzeugen* (oben auf der Seite) erzeugt einen RSA-Schlüssel mit 2048 Bit, setzt den Selektor auf `kasmin`
   mit Jahr und Monat (z. B. `kasmin202612`), wenn das Feld leer ist, und zeigt den Eintrag:
   `kasmin202612._domainkey.verein.example TXT "v=DKIM1; k=rsa; p=MIIBIjAN…"`. Der private Schlüssel wird mit dem Schlüssel
   der Installation verschlüsselt gespeichert.
3. Setzen Sie den Eintrag bei Ihrer Domain. Das Feld *DKIM-Domain* brauchen Sie nur, wenn sie von der Domain der
   Absenderadresse abweicht (z. B. `mail.verein.example`).
4. *System → Systemstatus → Mail: DNS-Einträge* zeigt die DKIM-Zeile grün, sobald der Eintrag genau diesen Schlüssel enthält.
   Ein neuer Schlüssel ersetzt den alten sofort: Die Zeile ist rot, bis der neue Eintrag gesetzt ist.
