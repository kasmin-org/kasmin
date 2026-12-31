# E-Mail-Versand einrichten

## Wofür ist das?

Kasmin sendet Anmeldelinks, Rechnungen und Erinnerungen per Mail. Dafür braucht es ein **Mailkonto** (wie es sendet) und einen **Absender** (was die Empfängerinnen und Empfänger sehen). Beides stellen **nur Administratorinnen und Administratoren** ein, auf einer Seite: *Administration → E-Mail-Versand*. Schon bei der Installation richten Sie den Versand ein ([Schritt 6](web-hosting.md#6-den-e-mail-versand-einrichten)); dieselben Angaben ändern Sie hier später.

## Wann nehme ich welchen Versandweg?

| Versand über | Wann |
| --- | --- |
| **Mailserver** (SMTP) | fast immer: der Mailserver Ihres Hosters, Ihres Postfach-Anbieters, von Microsoft 365 oder Google |
| **Direkt an den Mailserver der Empfänger** | nur auf einem eigenen Server mit offenem Port 25; auf Webspace meist nicht möglich |

Einen Versand über PHP `mail()` oder `sendmail` gibt es nicht: Er wäre unverschlüsselt und ohne Signatur.

Der **Mailserver** ist der übliche Weg: Der Server Ihres Webhosters oder Postfachs nimmt jede Mail entgegen und stellt sie zu. Ein *Relay* ist ein solcher Server, der Mails ohne Anmeldung annimmt, meist im eigenen Netz.

**Direkt** ist für Fachleute mit eigenem Server: Kasmin stellt jede Mail selbst dem Mailserver der Empfänger zu. Was dafür nötig ist, steht unter [Direkt versenden](#direkt-versenden).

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

## Direkt versenden

### Für wen ist das?

Direkt versenden passt, wenn Sie einen **eigenen Server** gemietet haben (z. B. einen vServer) und sein DNS selbst verwalten. Sie brauchen dann kein Postfach und keinen Anbieter dazwischen. Auf Webhosting geht es meist nicht: Dort ist Port 25 gesperrt. Sind Sie unsicher, nehmen Sie den Mailserver.

Andere Mailserver nehmen Mails nur von Servern an, denen sie vertrauen. Darum prüft Kasmin sechs Dinge und sagt bei jedem, was zu tun ist:

| Prüfung | Frage dahinter | Nötig? |
| --- | --- | --- |
| [Port 25](#port-25) | Kommt der Server überhaupt nach außen? | ja |
| [Servername (PTR)](#ptr) | Hat der Server einen Namen, der zu ihm passt? | dringend empfohlen |
| [Empfang (MX)](#mx) | Wo kommen Antworten an? | ein MX- oder A-Eintrag: dringend empfohlen |
| [SPF](#spf) | Darf dieser Server für Ihre Domain senden? | SPF **oder** DKIM |
| [DKIM](#dkim) | Ist die Mail wirklich von Ihnen? | SPF **oder** DKIM, am besten beides |
| [DMARC](#dmarc) | Was tun Empfänger mit gefälschten Mails? | empfohlen |

### Schritt für Schritt

So geht es in der Verwaltung; bei der Installation (Schritt 6) sind es dieselben Prüfungen, und am Ende steht statt der Testmail ein Code.

1. Öffnen Sie *Administration → E-Mail-Versand*, und tragen Sie den *Absendernamen* und die *Absenderadresse* ein.
2. Wählen Sie bei *Versand über* **Direkt an den Mailserver der Empfänger**. Kasmin prüft sofort; das dauert ein paar Sekunden. Es geht dabei keine Mail hinaus.
3. Ist eine Zeile rot, steht daneben, was fehlt. Einträge für das DNS haben einen Knopf **Kopieren**.
4. Haken Sie **Mails signieren (DKIM, empfohlen)** an, und legen Sie den angezeigten Eintrag an.
5. Tragen Sie die Werte dort ein, wo Sie Ihre Domain verwalten (siehe [Einträge im DNS anlegen](#dns-eintrag)). Klicken Sie danach neben der Zeile auf **Prüfen**.
6. Speichern Sie, sobald SPF oder DKIM stimmt. Vorher lässt sich der Direktversand nicht einschalten.
7. Schicken Sie sich eine **Testmail**, am besten auch an eine Adresse bei einem großen Anbieter.

Kasmin wiederholt die Prüfungen jeden Tag. Das Ergebnis steht auch im [Systemstatus](../administration/system.md).

### <a id="dns-eintrag"></a>Einträge im DNS anlegen

SPF, DKIM und DMARC sind **TXT-Einträge** im DNS Ihrer Domain. Sie legen sie bei dem Anbieter an, bei dem die Domain verwaltet wird, meist unter *DNS*, *DNS-Einstellungen* oder *Nameserver*. Jeder Eintrag hat einen Namen und einen Wert:

| Eintrag | Name | Wert (Beispiel) |
| --- | --- | --- |
| SPF | `@` (steht für die Domain selbst; manchmal bleibt das Feld leer) | `v=spf1 mx ~all` |
| DKIM | `kasmin202612._domainkey` | `v=DKIM1; k=rsa; p=MIIBIjANBgkq…` |
| DMARC | `_dmarc` | `v=DMARC1; p=none` |

- **Name:** Die meisten Anbieter ergänzen die Domain selbst. Aus `_dmarc` wird dann `_dmarc.verein.example`. Tragen Sie dort den ganzen Namen ein, steht die Domain doppelt, und niemand findet den Eintrag.
- **Wert:** Fügen Sie ihn ohne Anführungszeichen ein.
- **Wartezeit:** Kasmin fragt die Nameserver Ihrer Domain direkt und sieht eine Änderung meist nach wenigen Minuten. Andere Mailserver merken sich den alten Stand länger, je nach Einstellung (*TTL*) bis zu einem Tag. Ist von Ihrem Server aus der Weg zu den Nameservern gesperrt, sieht auch Kasmin die Änderung später und weist darauf hin.

### <a id="port-25"></a>Port 25

Über Port 25 übergeben Mailserver einander die Mails. Kasmin verbindet sich zum Testen mit dem Mailserver Ihrer eigenen E-Mail-Adresse und legt wieder auf, bevor eine Mail geschickt wird. Antwortet er nicht, versucht Kasmin es bei einem großen Anbieter.

- **Gesperrt:** Fast jedes Webhosting und viele Cloud-Anbieter sperren Port 25. Bei einem eigenen Server schaltet ihn der Anbieter manchmal auf Anfrage frei. Sonst nehmen Sie einen Mailserver.
- **Umgeleitet:** Es antwortet ein fremder Server mit dem falschen Zertifikat. Der Anbieter fängt die Verbindungen ab. Nehmen Sie seinen Mailserver.
- **Nur ein Mailserver antwortet nicht:** Das liegt an diesem einen Server, Sie können weitermachen.

### <a id="ptr"></a>Servername (PTR)

Jede Adresse im Internet kann einen Namen haben, den *PTR-Eintrag* oder *Reverse DNS*. Er muss in beide Richtungen passen, z. B.:

```text
203.0.113.25            →  server.verein.example     (PTR-Eintrag)
server.verein.example   →  203.0.113.25              (A-Eintrag)
```

- Den **PTR-Eintrag** setzen Sie dort, wo Sie den Server gemietet haben, nicht bei Ihrer Domain. Suchen Sie nach *Reverse DNS* oder *rDNS*.
- Den **A-Eintrag** legen Sie im DNS Ihrer Domain an. Hat der Server auch eine IPv6-Adresse, gehört ein AAAA-Eintrag dazu.
- Mit diesem Namen stellt sich Kasmin bei anderen Mailservern vor. Google und andere lehnen Mails von Servern ohne passenden Namen ab.
- Hat nur die IPv4-Adresse einen Namen, sendet Kasmin nur über IPv4. Das ist in Ordnung.

### <a id="mx"></a>Empfang (MX)

Der MX-Eintrag sagt, wo Mails an Ihre Domain ankommen. Wohin er führt, ist für das Senden egal: Es ist üblich, dass die Postfächer woanders liegen.

- **Ganz ohne MX- und A-Eintrag** lehnen viele Mailserver Ihre Mails ab (*Sender address rejected: Domain not found*), auch wenn SPF und DKIM stimmen. Das trifft vor allem neue Unterdomains wie `mail.verein.example`. Legen Sie einen MX-Eintrag an, oder einen A-Eintrag mit der Adresse dieses Servers, wenn die Domain keine Mails empfangen soll.
- **Nur mit einem A-Eintrag** gehen Antworten an den Server der Domain selbst, oft den der Website, und meist verloren. Tragen Sie dann eine *Antwortadresse* ein, die Mails empfängt.

### <a id="spf"></a>SPF

Der SPF-Eintrag zählt auf, welche Server Mails mit Ihrer Domain senden dürfen. Kasmin zeigt den Eintrag, wie er **jetzt im DNS** steht, und **so soll er lauten**. Was fehlt, ist markiert. Vorgeschlagen wird immer das Kürzeste, das reicht:

| Teil | Bedeutung | Wann Kasmin ihn vorschlägt |
| --- | --- | --- |
| `mx` | der Mailserver der Domain | dieser Server ist auch Ihr Mailserver |
| `a` | die Adresse der Domain selbst | Ihre Domain zeigt auf diesen Server |
| `a:server.verein.example` | die Adresse dieses Namens | der Server heißt wie ein Name in Ihrer Domain |
| `ip4:203.0.113.25`, `ip6:2001:db8::25` | genau diese Adresse | sonst |
| `include:…` | die Server eines Dienstes | nie; so ein Teil kommt von Ihrem Anbieter und bleibt, wie er ist |
| `-all`, `~all` | alle anderen dürfen nicht (`~all`: eher nicht) | am Ende; bei einem neuen Eintrag immer `~all`, ein vorhandenes Ende bleibt |

Beispiel: Ein Newsletter-Dienst steht schon im Eintrag, dieser Server fehlt.

```text
Jetzt im DNS:       v=spf1 include:spf.newsletter.example -all
So soll er lauten:  v=spf1 include:spf.newsletter.example a -all
```

- **Es darf nur einen SPF-Eintrag geben.** Ändern Sie den vorhandenen. Mit zwei Einträgen gilt keiner.
- Gibt es noch keinen, denken Sie an **alle**, die mit Ihrer Domain senden: Ihre Postfächer, einen Newsletter-Dienst, die Website. Fehlt jemand, landen dessen Mails eher im Spam-Ordner. Darum schlägt Kasmin `~all` vor. Sind Sie sicher, dass alle im Eintrag stehen, können Sie es auf `-all` ändern.
- Ein Eintrag darf höchstens zehn weitere DNS-Abfragen auslösen. Bei vielen `include:` ist die Grenze schnell erreicht. Entfernen Sie Dienste, die Sie nicht mehr verwenden.
- IPv4 und IPv6 prüft Kasmin getrennt. Ist nur IPv4 erlaubt, sendet Kasmin nur über IPv4.

### <a id="dkim"></a>DKIM

Mit DKIM unterschreibt Kasmin jede Mail. Empfänger prüfen die Unterschrift mit dem Schlüssel aus Ihrem DNS. Das hilft auch bei weitergeleiteten Mails, bei denen SPF versagt.

1. Haken Sie **Mails signieren (DKIM, empfohlen)** an. Kasmin erzeugt den Schlüssel. Der geheime Teil bleibt auf dem Server und wird nie angezeigt.
2. Der *Selektor* ist der Name des Schlüssels, z. B. `kasmin202612`. Sie können ihn ändern, müssen es aber nicht.
3. Legen Sie den TXT-Eintrag mit *Name* und *Wert* an. Der Wert ist rund 400 Zeichen lang; nehmen Sie den Knopf **Kopieren**.
4. Klicken Sie auf **Prüfen**, und speichern Sie.

Solange der Eintrag fehlt oder nicht stimmt, sendet Kasmin **ohne** Signatur. Sie müssen nicht warten: Kasmin sieht jede Stunde nach und signiert von selbst, sobald der Eintrag richtig ist. Verschwindet er später, sendet Kasmin wieder ohne Signatur und meldet es allen Administrator:innen.

*DKIM-Domain* brauchen Sie nur, wenn mit einer anderen Domain als der des Absenders signiert werden soll. **Neuer DKIM-Schlüssel** (oben) ist nur nötig, wenn jemand den Schlüssel gesehen haben könnte. Kasmin signiert mit dem alten Schlüssel weiter, bis der Eintrag des neuen da ist. Lassen Sie den alten Eintrag bis dahin und noch ein paar Tage stehen, damit Mails gültig bleiben, die noch unterwegs sind.

### <a id="dmarc"></a>DMARC

DMARC sagt Empfängern, was sie mit Mails tun sollen, bei denen weder SPF noch DKIM zu Ihrer Domain passt. Der Eintrag gilt für **alle Mails Ihrer Domain**, nicht nur für die von Kasmin. Darum schlägt Kasmin nur dann etwas vor, wenn es noch keinen gibt: `v=DMARC1; p=none`. Damit ändert sich für niemanden etwas, aber große Anbieter sehen, dass es den Eintrag gibt. Einen vorhandenen Eintrag zeigt Kasmin nur an und sagt, was er bewirkt und ob die Mails von Kasmin dazu passen.

| Zeichen | Bedeutung |
| --- | --- |
| grün | Gefälschte Mails werden abgelehnt (`p=reject`) oder kommen in den Spam-Ordner (`p=quarantine`). Fehlt `adkim=s; aspf=s`, geht es noch strenger; nötig ist das nicht. |
| blau | Der Eintrag beobachtet nur (`p=none`) oder gilt nur für einen Teil der Mails (`pct=` unter 100). |
| gelb | Es gibt keinen Eintrag, es gibt mehrere, oder er ist fehlerhaft: Dann gilt keiner. Gelb ist auch ein strenger Eintrag, zu dem die Mails von Kasmin noch nicht passen. |

DMARC ist nicht vorgeschrieben. Darum ist die Zeile nie rot und verhindert das Senden nie. Senden Sie mit einer Unterdomain, gilt für sie der Eintrag der Hauptdomain, solange sie keinen eigenen hat. Steht dort `sp=`, zählt für Unterdomains dieser Teil statt `p=`.

<a id="dmarc-strict"></a>**Der Weg zum strengen DMARC.** Am besten geschützt sind Sie mit diesem Eintrag. Er verlangt, dass gefälschte Mails abgelehnt werden:

```text
v=DMARC1; p=reject; adkim=s; aspf=s
```

`p=reject` heißt ablehnen, `adkim=s` und `aspf=s` heißen: Die Domain muss genau stimmen, eine Unterdomain reicht nicht. Gehen Sie in dieser Reihenfolge vor:

1. Beginnen Sie mit `p=none`.
2. Schreiben Sie auf, wer mit Ihrer Domain sendet: Kasmin, Ihre Postfächer, Newsletter-Dienst, Website, Ticket- oder Spendenportal.
3. Richten Sie bei jedem davon SPF und am besten DKIM **mit Ihrer eigenen Domain** ein. Viele Dienste signieren sonst mit ihrer eigenen, und das zählt nicht.
4. Schicken Sie sich von jedem Dienst eine Mail, und sehen Sie im Mailprogramm in den Kopfzeilen nach. Dort muss `dmarc=pass` stehen.
5. Stellen Sie auf `p=quarantine` um (gefälschte Mails in den Spam-Ordner), und warten Sie ein paar Wochen.
6. Kommt alles an, stellen Sie auf den strengen Eintrag um.

Vergessen Sie einen Dienst, werden dessen Mails abgelehnt, ohne dass Sie es merken. Lassen Sie es im Zweifel bei `p=none`.

## Typische Fehler

- **Der Test schlägt fehl.** *Authentication failed*: Benutzer oder Passwort falsch (oft ist der Benutzer die ganze Mailadresse). *Connection could not be established*: Server, Port oder Verschlüsselung falsch, oder das Hosting sperrt den Port. *Sender address rejected*: Der Absender muss zum Postfach gehören.
- **Die Mails bleiben liegen.** Der [Cronjob](cron.md) läuft nicht.
- **Mails landen im Spam.** Prüfen Sie SPF, DKIM und DMARC im Systemstatus. Beim Versand über einen Mailserver signiert dieser die Mails, nicht Kasmin; fragen Sie Ihren Anbieter nach DKIM.
- **Direktversand: Alle Prüfungen sind grün, trotzdem landen Mails im Spam.** Große Anbieter kennen Ihren Server noch nicht und trauen ihm erst nach einiger Zeit. Senden Sie anfangs wenige Mails, und bitten Sie die Empfänger, „Kein Spam“ zu wählen. Soll es sofort klappen, senden Sie über einen Mailserver.
- **Beim Direktversand kommt eine Mail erst später an.** Viele Mailserver lassen unbekannte Absender beim ersten Mal warten. Kasmin versucht es von selbst wieder, einen Anmeldelink so lange, wie er gültig ist (30 Minuten). Dafür muss der [Cronjob](cron.md) laufen.
- **Im Mailprotokoll steht, dass eine Mail wahrscheinlich angekommen ist.** Der andere Mailserver hat die Mail bekommen, aber nicht rechtzeitig bestätigt. Kasmin versucht es nach einer Stunde noch einmal, nicht öfter, damit niemand die Mail fünfmal bekommt.
- **Niemand kann sich anmelden.** Der Testmodus ist an, oder das Mailkonto ist falsch.

## Verwandte Themen

- [Mails und Vorlagen](../communication/mail.md)
- [Cronjob](cron.md)
- [Probleme und Lösungen](troubleshooting.md)
- [Systemstatus](../administration/system.md)
