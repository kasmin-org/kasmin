# Anmelden

Kasmin hat **keine Passwörter**. Alle melden sich mit einer E-Mail-Adresse an und mit einem Link oder Code, den Kasmin an diese
Adresse schickt. Seit Version 0.34 gibt es auch keine eigenen Konten mehr: **Person und Zugang sind eins.** Ob sich jemand
anmelden darf, ergibt sich aus den Daten der Person – ihren E-Mail-Adressen, ihrem Alter, einer Sperre – und aus sonst nichts.

## So funktioniert die Anmeldung

- Alle melden sich mit ihrer E-Mail-Adresse an: Kasmin sendet einen **einmaligen Anmeldelink** und einen **Code aus sechs
  Zeichen** wie `K7M-2QX` (30 Minuten gültig). Der Link öffnet eine Seite zur Bestätigung; angemeldet wird erst nach einem Klick auf *Weiter*.
  So können automatische Linkprüfer von Mailanbietern niemanden anmelden. Der Code ist für den Fall gedacht, dass sich der Link
  in einem anderen Browser öffnet. Seit 02b steht der Code im **Betreff** der Mail und gilt **nur in dem Browser, der die Mail
  angefordert hat**; der Link funktioniert in jedem Browser ([Anmeldemail und Code](#anmeldemail-und-code)).
- Der Code verwendet [Base32H](https://base32h.github.io): Ziffern und Buchstaben ohne I, O, S und U, damit man ihn ohne
  Verwechslung vorlesen kann. Beim Eintippen ist Kasmin nachsichtig: Kleinbuchstaben, mit oder ohne Bindestrich, O statt 0, I statt
  1, S statt 5 und U statt V – alles wird verstanden. Sechs Zeichen ergeben rund eine Milliarde Möglichkeiten.
- Die Antwort ist dieselbe, ob eine Adresse bekannt ist oder nicht und ob sich die Person anmelden darf oder nicht: So lässt sich
  nicht herausfinden, wer in Kasmin ist.
- Die Anmeldemail geht **nur an die Adresse, die auf der Anmeldeseite eingegeben wurde**, auch wenn die Person mehrere
  Anmelde-Adressen hat.
- **Schutz gegen Erraten:** Falsche Codes werden je Person gezählt, über alle offenen Codes dieser Person. Nach fünf falschen Codes
  in 30 Minuten ist die Eingabe eines Codes für diese Person 30 Minuten gesperrt – der Link in der E-Mail funktioniert weiter. Gültig
  ist nur der Code der neuesten Anmeldemail (die Links älterer Mails funktionieren bis zu ihrem Ablauf), und an eine Adresse gehen
  höchstens drei Anmelde- oder Registrierungsmails in 15 Minuten, egal von wo die Anfragen kommen.
- Jede Anmeldung beginnt eine **neue Sitzung** (die Sitzungs-ID wird erneuert); eine Sitzungs-ID, die jemand vor der Anmeldung
  kannte, ist danach wertlos.
- **Jede Anmeldung einer Person mit Verwaltungsrolle wird allen Administratorinnen und Administratoren per E-Mail gemeldet**
  (Person, Zeit, Art der Anmeldung, IP-Adresse, Browser). Das lässt sich nicht abschalten. Verwaltungsrollen werden auf einem Gerät
  nicht gemerkt. Diese Personen melden sich also jedes Mal mit einem neuen Link an – auch wer eine solche Rolle (z. B. über eine
  Gruppe) erst bekam, nachdem ein Gerät gemerkt worden war.
- **Links in anderen Mails** (Rechnung, Erinnerung, Platzangebot, Newsletter) gelten 30 Tage – in einer Mail **zu einer
  Veranstaltung** bis zu deren Ende, wenn die Person oder eines ihrer Kinder dafür angemeldet, auf der Warteliste oder mit einem offenen
  Angebot eingetragen ist; nie kürzer als 30 Tage und nie länger als ein Jahr. Eine Abmeldung, eine abgesagte Veranstaltung oder das Ende
  der Obsorge verkürzt so einen Link sofort auf die üblichen 30 Tage. Die Mail sagt, bis wann ihr Link gilt. *Alle Links in älteren
  E-Mails ungültig machen* (Portal, *Meine Daten*) und *Links in Mails ungültig machen* (Seite der Person) beenden sie alle, z. B. nachdem
  eine Mail weitergeleitet wurde. Diese Links geben nur eine **eingeschränkte Sitzung**:
  Startseite des Portals, Rechnungen und angebotene Plätze. Die Verwaltung, Sicherheitsblätter, Notfallkontakte und
  Anmeldungen brauchen einen neuen Link oder Code („Anmeldung bestätigen“).
- Das Postfach ist der Schlüssel: Wer die E-Mails einer Administratorin oder eines Administrators lesen kann, kann sich als diese
  Person anmelden. Schützen Sie diese Postfächer gut (starkes Passwort, zweiter Faktor beim Mailanbieter).
- Kasmin hat standardmäßig **keinen zweiten Faktor**. `KASMIN_SECOND_FACTOR=true` schaltet für Verwaltungsrollen eine
  Authenticator-App ein. Ihr Geheimnis ist verschlüsselt bei der Person gespeichert.
- Jede Anmeldung, fehlgeschlagene Anmeldung, Abmeldung und Bestätigung wird im **Audit-Protokoll** festgehalten, mit der Art der
  Anmeldung und der ID des verwendeten Tokens (nie mit dem Token selbst).

**Geräte.** *Meine Daten* im Portal zeigt, wo die Person angemeldet ist (Art des Browsers, IP-Adresse, letzte Verwendung), und
**bis wann** jedes Gerät angemeldet bleibt. *Überall sonst abmelden* beendet alle anderen Anmeldungen, auch gemerkte. Wie lange eine
Anmeldung gilt: [Wie lange eine Anmeldung gilt](#wie-lange-eine-anmeldung-gilt).

## Wie lange eine Anmeldung gilt

Seit 02b bleibt eine vollständige Anmeldung im Portal (mit Anmeldelink oder Code) auf dem Gerät **30 Tage ab der letzten
Verwendung** gemerkt (BREAKING: vorher 400 Tage ab der Anmeldung, der Standard von Laravel). Ein Kästchen „Angemeldet bleiben“ gibt
es nicht: Jede vollständige Anmeldung im Portal wird gemerkt, wie bisher.

- **Jede Verwendung beginnt die 30 Tage neu** (gleitend). Ein Gerät, das alle zwei Wochen verwendet wird, bleibt dauerhaft
  angemeldet; ein Gerät, das 30 Tage niemand verwendet, ist abgemeldet und braucht einen neuen Link oder Code.
- **Höchstens einmal am Tag erneuert.** Die erste Anfrage frühestens 24 Stunden nach der letzten Erneuerung erneuert das Gerät: Sein
  Geheimnis im Cookie wird ersetzt (Rotation), und die 30 Tage beginnen neu. Alle anderen Anfragen schreiben nichts. Wegen dieses
  Tagesschritts bleibt ein Gerät **zwischen 29 und 30 Tagen** nach seiner letzten Verwendung angemeldet.
- **Jedes Gerät für sich.** Jedes gemerkte Gerät hat ein eigenes Geheimnis (gespeichert ist nur sein SHA-256-Hash). *Abmelden*
  beendet das Gerät, an dem Sie gerade sind – die anderen Geräte bleiben angemeldet (vor 02b endeten alle gemerkten Geräte).
  *Überall sonst abmelden*, die Notfall-Sperre, das Anonymisieren und das Zusammenführen doppelter Einträge beenden alle.
- **Nie gemerkt, wie bisher:** Personen mit einer Verwaltungsrolle (jede ihrer Anmeldungen wird gemeldet) und eingeschränkte
  Anmeldungen über einen Link aus einer anderen Mail (Rechnung, Newsletter). Ihre Sitzung endet nach **120 Minuten ohne Anfrage**
  (`SESSION_LIFETIME`).
- **Direkt nach dem Update** wird ein Gerät, das eine ältere Version gemerkt hat, bei seiner nächsten Verwendung übernommen, mit 30
  Tagen ab dann.

```text
 Tag 0    Anmeldung mit einem Link      → gemerkt bis Tag 30
 Tag 12   Portal geöffnet (erstmals)    → erneuert, neues Geheimnis: bis Tag 42
 Tag 12   noch einmal geöffnet          → nichts geschrieben (heute schon erneuert)
 Tag 40   Portal geöffnet               → erneuert: bis Tag 70
 Tag 70   seit Tag 40 nicht verwendet   → abgemeldet; neue Anmeldung mit Link oder Code
```

**Beispiel** für *Wo Sie angemeldet sind* am 10. März 2027 um 9:00:

| Gerät | Letzte Verwendung | Angemeldet bis |
|---|---|---|
| Firefox, Linux (dieses Gerät) | 10. März 2027, 9:00 | 9. April 2027, 9:00 (gemerkt) |
| Safari, iOS | 1. März 2027, 10:00 | 31. März 2027, 10:00 (gemerkt, Browser seither geschlossen) |
| Chrome, Android | 10. März 2027, 8:00 | 10. März 2027, 10:00 (Link aus einer Rechnungsmail: 120 Minuten ohne Verwendung) |

*Überall sonst abmelden* meldet hier „2 andere Geräte wurden abgemeldet.“

**Warum 30 Tage.** Ein verlorenes oder geteiltes Gerät soll nicht länger als ein Jahr ein Schlüssel zu den Daten der Kinder
bleiben. Wer das Portal regelmäßig verwendet, merkt nichts davon; wer nach der Sommerpause wiederkommt, meldet sich einmal mit Link
oder Code an.

## Anmeldemail und Code

Die Anmeldemail enthält einen Link und einen Code:

```text
 Betreff: Anmelde-Code RZN-FR6 und Anmelde-Link für demo.example.org

 Guten Tag Robin,
 mit diesem Link melden Sie sich an:
 [ Jetzt anmelden ]

 ┌──────────────────────────────┐
 │      Ihr Anmelde-Code        │
 │          R Z N - F R 6       │   groß, in Festbreitenschrift, leicht zu kopieren
 └──────────────────────────────┘
 Geben Sie den Code auf der Seite „Code eingeben“ im selben Browser ein, in dem Sie die Anmeldung angefordert haben. In einem
 anderen Browser gilt er nicht – der Link oben funktioniert in jedem Browser.
```

- Der **Code steht im Betreff** und ist damit in der Benachrichtigung eines Handys zu sehen – oft ohne die Mail zu öffnen. Der
  Hostname ist der des Links, also die öffentliche Adresse der Installation (`public_url` bzw. `APP_URL`) – nie der Hostname, den
  die Anfrage der Mail nannte (`Host`-Header): Ihn wählt, wer die Mail anfordert, und der Link mit dem Token darf nicht zu dessen
  Server führen. Dasselbe gilt für die Links der Mails, die eine Registrierung, ein Formular oder eine neue Adresse bestätigen, für
  Gast-Einladungen, für die Benachrichtigungen der Administrator:innen (z. B. *neue Registrierung*, geschrieben in der Anfrage
  dessen, der sie bestätigt hat) und für die persönlichen Links in Mails aus der Warteschlange – auch wenn der Web-Cron
  (`/system/cron`) sie verschickt: Dort gelten Adresse und Schema der Installation, nicht der Host oder `http://`, den der
  Cron-Dienst aufgerufen hat.
- Weil ein Code auf einem gesperrten Handy auch für andere lesbar ist, **gilt er nur in dem Browser, der die Mail angefordert hat**:
  Dieser Browser hat in seiner Sitzung ein zufälliges Geheimnis, das Anmelde-Token speichert dessen SHA-256-Hash. Der richtige Code in
  einem anderen Browser wird abgelehnt mit *Dieser Code gehört zu einer Anmeldung, die in einem anderen Browser angefordert wurde*
  (Audit `login.failed`, Grund `other_browser`; das zählt nicht als falscher Versuch). Der **Link** funktioniert in jedem Browser.
- **Mails, die kein Browser angefordert hat, enthalten nur den Link**, keinen Code: ein Anmeldelink, den die Verwaltung schickt
  (*Anmeldelink senden*), die erste Anmeldung eines Kindes, die Erziehungsberechtigte einrichten, eine Registrierung über die API,
  Links, die am Server erzeugt werden. Ihr Betreff lautet *Anmelde-Link für demo.example.org*.
- **Die Bestätigungsmail einer Registrierung** funktioniert genauso (Code im Betreff, nur im Browser der Registrierung; der Link
  überall), und die Bestätigung meldet die Person an ([Registrierung](registration.md#eine-registrierung-bestätigen-erziehungsberechtigte)).
- **REST-API und MCP** melden sich mit API-Tokens an, nie mit Codes: Für sie ändert sich nichts. Eine öffentliche Registrierung über
  die API für eine Adresse, mit der sich schon jemand anmeldet, schickt die Anmeldemail nur mit dem Link.
- **Beim Update** auf 02b: Codes aus Mails, die vorher verschickt wurden, gelten für ihre letzten Minuten wie bisher (sie sind an
  keinen Browser gebunden).
- Die Texte der Anmeldemail kommen aus den Sprachdateien (`auth_link.mail_*`), nicht aus einer Mailvorlage der Organisation: Unter
  *Mailvorlagen* gibt es nichts zu übernehmen.

```text
 Handy: Benachrichtigung „Anmelde-Code RZN-FR6 und Anmelde-Link für demo.example.org“
          │
          ├── Code im Laptop eingegeben, der ihn angefordert hat ───────► angemeldet
          ├── Code in einem anderen Browser eingegeben ─────────────────► abgelehnt („in einem anderen Browser angefordert“)
          └── Link irgendwo geöffnet ──► Seite „Anmeldung bestätigen“ → Weiter ──► angemeldet
```

## Ein Link in einem Browser, in dem jemand anderes angemeldet ist

Bis 02b wurde ein Anmeldelink, der in einem Browser mit einer anderen angemeldeten Person geöffnet wurde, stillschweigend
übergangen. Seit 02b sagt die Seite das:

> Dieser Anmeldelink gehört zu Robin Beispiel; in diesem Browser ist Kim Beispiel angemeldet.

Sie bietet diese Wege:

1. **Code im anderen Browser eingeben** – der Code genau dieser Anmeldemail, groß, zum Eingeben in dem Browser, der ihn angefordert
   hat (nur dort gilt er ohnehin). Links in anderen Mails (Rechnung, Newsletter) haben keinen Code; die Seite schlägt stattdessen vor,
   den Link in einem anderen Browser zu öffnen (z. B. in einem privaten Fenster).
2. **Stattdessen hier in diesem Browser anmelden** (Schaltfläche, POST mit Formular-Token) – **nur, wenn die Anmeldung genau in
   diesem Browser angefordert wurde** (Entscheidung 19B): z. B. hat Robin sich mit einem Registrierungsformular am gemeinsamen
   Computer registriert, an dem Kim noch angemeldet ist, oder dort die Anmeldemail angefordert, bevor Kim sich angemeldet hat (die
   Anmeldeseite selbst öffnet sich nur, solange niemand angemeldet ist). Kim wird in diesem Browser abgemeldet – die Sitzung und ihr gemerktes
   Gerät enden, das Cookie wird ersetzt – und Robin wird mit dem Link angemeldet. Die Statuszeile sagt *Kim Beispiel wurde
   abgemeldet; jetzt ist Robin Beispiel angemeldet.*
3. Sonst **Zuerst abmelden**: Ein Link, der in einem anderen Browser geöffnet wird als dem, der ihn angefordert hat, ein Link, den
   niemand in einem Browser angefordert hat (von der Verwaltung erstellt), und die langen Links anderer Mails (Rechnung, Newsletter,
   Erinnerungen – eingeschränkte Anmeldungen) melden die Person dieses Browsers nie ab. Die Seite sagt *Um sich hier als Robin
   Beispiel anzumelden, melden Sie zuerst Kim Beispiel ab (Menü → Abmelden) und öffnen Sie den Link dann noch einmal* (bei Links aus
   Mails: *Ein Link aus einer Benachrichtigung meldet hier nie jemand anderen an …*). Auch ein POST der Schaltfläche wird abgelehnt
   (Protokoll `login.switch_refused`) und führt zurück zur Seite.

Warum: Ein versehentlich weitergeleiteter Link oder einer, der an einem Computer geöffnet wird, den jemand anderer nutzt, darf diese
Person nicht mit einem Klick abmelden und jemand anderen anmelden – umschalten darf hier nur, wer die Anmeldung an diesem Computer
angefordert hat.

Das Anzeigen der Seite **verbraucht nichts**: Der Link bleibt gültig, bis die Schaltfläche gedrückt wird (ein GET ändert nie etwas).
Ist die Person des Links in diesem Browser schon angemeldet, geht es einfach weiter zum Portal; ein Anmeldelink in einer
eingeschränkten Sitzung derselben Person fragt nach *Weiter* und gibt die vollständige Anmeldung. Das Audit-Protokoll vermerkt
`login.link_other_person_shown` (der Link, wer angemeldet ist), `login.switched` und `logout` (Grund `switched`).

```text
 Link geöffnet
    │
    ├── niemand angemeldet ───────────────► „Anmeldung bestätigen“ → Weiter → angemeldet
    ├── dieselbe Person angemeldet ───────► Portal (nichts verbraucht)
    │       └── eingeschränkt, Link ist ein Anmeldelink ──► „Anmeldung bestätigen“ → vollständig angemeldet
    └── eine andere Person angemeldet ────► Seite „In diesem Browser ist jemand anderes angemeldet“
            ├── Code angezeigt → im Browser eingegeben, der ihn angefordert hat → dort angemeldet
            ├── in diesem Browser angefordert: „Stattdessen hier in diesem Browser anmelden“ (POST) → andere Person abgemeldet → angemeldet
            └── anderswo angefordert oder Link einer Mail: „Zuerst abmelden“ (keine Schaltfläche)
```


## Person und Zugang sind eins

Bis Version 0.33 führte Kasmin neben den Personen eine Tabelle mit Konten: Ein Konto hatte eine E-Mail-Adresse, gehörte zu einer
Person, und jede Anmeldung lief darüber. Seit 0.34 gibt es diese Tabelle nicht mehr (BREAKING). Jede Person in Kasmin kann der
Zugang sein, und was im Konto stand, ist ein Feld der Person:

| Feld der Person | Was darin steht |
|---|---|
| Gemerktes Gerät | das Token der Cookies von Versionen vor 02b (eine Sperre erneuert es); seit 02b hat jedes gemerkte Gerät eine eigene Zeile ([Wie lange eine Anmeldung gilt](#wie-lange-eine-anmeldung-gilt)) |
| Zweiter Faktor | das Geheimnis der Authenticator-App (verschlüsselt) und wann er bestätigt wurde |
| Letzte Anmeldung | wann sich die Person zuletzt angemeldet hat |
| Notfall-Sperre | seit wann, die Begründung und wer die Anmeldung gesperrt hat |
| Frühe Anmeldung eines Kindes | seit wann und von wem ein Kind sich vor dem Mindestalter anmelden darf |

Alles, was auf ein Konto zeigte, zeigt jetzt auf die Person: Sitzungen, Anmeldelinks und Codes, API-Tokens, Freigabe-Links von
Automatisierungen, die Spalten *angelegt von*, *geändert von* und *entschieden von* (Rechnungen, Buchungen, Auslagen, Aussendungen,
Einsendungen öffentlicher Formulare …), Benachrichtigungen und ihre Abos, gespeicherte Ansichten von Listen und das
Audit-Protokoll, dessen Akteursart jetzt `person` ist (bis 0.33 `user`).

**Warum.** Zwei Einträge für einen Menschen mussten im Gleichschritt bleiben, und sie liefen auseinander: Eine Person konnte eine
Rolle haben, aber kein Konto, ein Konto konnte auf niemanden zeigen, das Zusammenführen doppelter Einträge und das Anonymisieren
mussten beides behandeln, und jede Rechteprüfung ging vom Konto zur Person und zurück. Jetzt gibt es eine Regel
([Wer sich anmelden darf](#wer-sich-anmelden-darf)), an einem Ort, und sie wird bei jeder Anfrage geprüft.

Es gibt weiterhin **kein Passwort**, auch kein verstecktes: Die alten Konten hatten ein zufälliges Passwort, das niemand kannte,
und es ist mit ihnen verschwunden.

REST: `GET /api/v1/me` antwortet mit `person` (`id` und `name`) statt `user` (BREAKING). Im Audit-Protokoll filtern Sie nach dem
Akteur `person` (bis 0.33 `user`).

## Wer sich anmelden darf

Einen Schalter „kann sich anmelden“ gibt es nicht. Eine Person darf sich anmelden, wenn all das zutrifft:

1. Sie hat eine **Anmelde-Adresse**: eine E-Mail-Adresse mit *Verwendung → Anmeldung* (Formular der Person, Abschnitt
   Kontaktdaten). Eine Person kann mehrere haben; jede davon funktioniert.
2. Sie ist **nicht anonymisiert**.
3. Ihre Anmeldung ist **nicht gesperrt** ([Notfall-Sperre](#notfall-sperre)).
4. Solange *Kinder und Erziehungsberechtigte verwenden* an ist: Sie hat das **Mindestalter** erreicht (*Administration →
   Organisation → Kinder und Erziehungsberechtigte → Eigener Zugang ab Alter*, Standard **14**), oder die Verwaltung hat ihre
   Anmeldung vor diesem Alter erlaubt ([Kinder und das Mindestalter](#kinder-und-das-mindestalter)). Eine Person ohne Geburtsdatum
   gilt als alt genug. Ist der Schalter aus, gibt es kein Mindestalter.

Kasmin prüft in dieser Reihenfolge und nennt das Erste, das nicht passt: `anonymised`, `locked`, `no_address`, `too_young`. Dieselbe
Regel gilt überall: auf der Anmeldeseite, bei jeder Anfrage einer offenen Sitzung und eines gemerkten Geräts, für API-Tokens (sie
brauchen eine Administratorin oder einen Administrator, die oder der sich anmelden darf), für die Freigebenden von
Automatisierungen und Auslagen und für Systembenachrichtigungen.

Eine Anmeldung gibt **die eigenen Daten** im Portal. Alles andere kommt aus Verknüpfungen und Rollen: die Kinder einer
erziehungsberechtigten Person, die Rechnungen eines Mitglieds, die Verwaltung über eine Rolle (siehe
[Das Portal](#das-portal-für-alle-die-sich-anmelden-dürfen)).

**Woher Anmelde-Adressen kommen:**

- Eine neue E-Mail-Adresse im Formular der Person hat zunächst die Verwendungen *Anmeldung*, *Informationen* und *Rechnungen*.
  Entfernen Sie *Anmeldung*, wenn sich die Person damit nicht anmelden soll.
- Registrierung, öffentliche Formulare und der Import geben der Adresse *Anmeldung* –
  außer eine andere Person meldet sich schon damit an ([Eine Person je Adresse](#eine-person-je-adresse)).
- REST und MCP: nur, wenn `purposes` den Wert `login` enthält (`POST /people/{id}/contact-points`).
- Eine Person, die eine Rolle für die Verwaltung bekommt – direkt oder über eine Gruppe – und keine Anmelde-Adresse hat, bekommt
  ihre primäre E-Mail-Adresse als Anmelde-Adresse, außer eine andere Person meldet sich schon damit an.
- Erziehungsberechtigte geben ihrem Kind ab dem Mindestalter im Portal eine eigene Anmelde-Adresse.

**Was auf der Anmeldeseite geschieht:**

```text
 E-Mail-Adresse auf der Anmeldeseite eingegeben
          │
          ▼
 meldet sich eine Person (nicht anonymisiert) damit an? ── nein ────────────┐
          │ ja                                                               │
          ▼                                                                  │
 nicht gesperrt, alt genug (oder früher erlaubt)? ───────── nein ───────────┤
          │ ja                                                               │
          ▼                                                                  │
 weniger als 3 Anmeldemails an diese Adresse in 15 Minuten? ── nein ────────┤
          │ ja                                                               │
          ▼                                                                  ▼
 Anmeldemail mit Link und Code, nur an diese Adresse          dieselbe Antwort für alle:
          │                                                   „Wenn diese Adresse bei uns bekannt ist, haben wir
          ▼                                                    Ihnen einen Anmeldelink und einen Code geschickt.“
 Link + Weiter, oder der Code (5 falsche Codes in 30 Minuten sperren den Code)    (keine Anmeldemail; *)
          │
          ▼
 erneut geprüft: darf sich die Person jetzt anmelden? ── nein ──► „Dieser Anmeldelink ist abgelaufen oder wurde
          │ ja                                                     schon verwendet.“ (login.failed)
          ▼
 angemeldet mit einer neuen Sitzung; die Adresse gilt ab jetzt als bestätigt
          │
          ▼
 Verwaltungsrolle? ── ja ──► zweiter Faktor (wo eingeschaltet), Mail an alle Administrator:innen, nie gemerkt
          │ nein
          ▼
 Portal (auf dem Gerät gemerkt, 30 Tage ab der letzten Verwendung)
```

**Beispiele** (Mindestalter 14, *Kinder und Erziehungsberechtigte verwenden* an):

| Person | E-Mail-Adressen | Alter | Die Seite der Person zeigt |
|---|---|---|---|
| Ada | `ada@example.org` (*Anmeldung*, *Rechnungen*) | 41 | Darf sich anmelden |
| Ben | `ben@example.org` (nur *Informationen*) | 38 | Keine Anmeldung: keine E-Mail-Adresse mit der Verwendung „Anmeldung“ |
| Cleo | `cleo@example.org` (*Anmeldung*) | 16 | Darf sich anmelden |
| Kim | `kim@example.org` (*Anmeldung*) | 12 | Noch keine Anmeldung: jünger als das Mindestalter für einen eigenen Zugang |
| Kim, nach *Anmeldung vor dem Mindestalter erlauben* | dieselbe | 12 | Darf sich anmelden |
| Lou | `lou@example.org` (*Anmeldung*) | ohne Geburtsdatum | Darf sich anmelden (gilt als alt genug) |
| Max | `max@example.org` (*Anmeldung*), Anmeldung gesperrt | 35 | Keine Anmeldung: von Administrator:innen gesperrt |
| Noa | keine (anonymisiert) | – | Keine Anmeldung: die Person ist anonymisiert |

Ist *Kinder und Erziehungsberechtigte verwenden* aus, darf sich auch Kim (12) anmelden: Dann gibt es kein Mindestalter.

## Bestätigte Adressen

Eine Adresse ist **bestätigt**, wenn Kasmin weiß, dass die Person die Mails dieser Adresse liest. Das geschieht auf einem von zwei
Wegen:

- **Adressen von außen** werden mit einem Link bestätigt, *bevor* Kasmin sie speichert, und als bestätigt gespeichert.
- **Adressen, die die Verwaltung einträgt** (oder eine erziehungsberechtigte Person für ein Kind), werden mit der **ersten
  erfolgreichen Anmeldung mit einem Code oder mit dem Link einer Anmeldemail** bestätigt.

| Woher die Adresse kommt | Bestätigt |
|---|---|
| Registrierungsformular (*Registrierung (Erziehungsberechtigte)*) | mit dem Link in der Bestätigungsmail, bevor die Person angelegt wird |
| Öffentliche Formulare (Anmeldung zu einer Veranstaltung, auch als Gast; Bewerbung; Newsletter) | mit dem Link in der Bestätigungsmail, bevor etwas gespeichert wird |
| Änderung der eigenen Adresse im Portal | mit dem Link an die neue Adresse (24 Stunden gültig) |
| Formular der Person in der Verwaltung | mit der ersten Anmeldung mit einem Code oder dem Link einer Anmeldemail |
| REST und MCP (`POST /people`, `POST /people/{id}/contact-points`) | mit der ersten Anmeldung, wie oben |
| Import (Datei, Webling, REST, MCP) | mit der ersten Anmeldung, wie oben |
| Installer (die erste Administratorin oder der erste Administrator) | mit der ersten Anmeldung, wie oben |
| Eine erziehungsberechtigte Person gibt ihrem Kind im Portal eine eigene Anmelde-Adresse | mit der ersten Anmeldung des Kindes, wie oben |
| Update von 0.33 | sofort, wenn der alte Zugang benutzt worden war, sonst mit der ersten Anmeldung |

**Warum die erste Anmeldung genügt.** Eine Anmeldemail geht nur an die Adresse, die auf der Anmeldeseite eingegeben wurde. Wer ihren
Code eingibt oder ihren Link öffnet, hat dieses Postfach gelesen – genau das, was ein Bestätigungslink beweist. Eine eigene
Bestätigungsmail vor der ersten Anmeldung gäbe jedem importierten Mitglied eine Mail und einen Schritt mehr, bei gleicher Sicherheit.

**Was nicht bestätigt:** Links in anderen Mails (Rechnung, Erinnerung, Platzangebot, Newsletter), weil solche Mails weitergeleitet
werden – an Partner:innen, an ein gemeinsames Postfach –, und der Link, den `kasmin:login-link` auf der Kommandozeile ausgibt. Eine
Bestätigung durch die Anmeldung steht im Audit-Protokoll (`address.confirmed_by_login`, mit der Art der Anmeldung).

Die Seite der Person zeigt jede Anmelde-Adresse mit *bestätigt* oder *noch nicht bestätigt (mit der ersten Anmeldung)*. Eine
bestätigte Adresse ist geschützt ([Geschützte Anmelde-Adressen](#geschützte-anmelde-adressen)). Mails zur Anmeldung selbst – z. B. der
Code zum Sichern des Schlüssels der Installation – gehen an die erste Anmelde-Adresse: eine bestätigte vor einer noch nicht
bestätigten, dann der Hauptkontakt.

**Beispiel.** Der Import bringt 250 Mitglieder mit ihren E-Mail-Adressen. Niemand bekommt eine Mail. Alle 250 dürfen sich am nächsten
Tag anmelden; die Seite der Person sagt *noch nicht bestätigt (mit der ersten Anmeldung)*. Gibt Toni `toni@example.org` auf der
Anmeldeseite ein und tippt den Code aus der Mail ein, ist die Adresse bestätigt. Die anderen 249 bleiben unbestätigt, bis sie sich
zum ersten Mal anmelden – und die Verwaltung kann einen Tippfehler in ihrer Adresse noch ausbessern.

**Nur die erste Adresse gilt mit der ersten Anmeldung.** Hat eine Person schon eine bestätigte Anmelde-Adresse, öffnet eine weitere
Anmelde-Adresse, die jemand anderes einträgt (Formular der Person, REST/MCP, Import), die Anmeldung **erst**, wenn die Person sie
bestätigt hat – indem sie die Adresse im Portal ändert (Link an die neue Adresse). Sonst könnte, wer Personen bearbeiten darf, einer
erziehungsberechtigten Person eine zweite, eigene Adresse geben, sich als diese Person anmelden und die Sicherheitsblätter ihrer
Kinder lesen. Die Seite der Person zeigt eine solche Adresse als *noch nicht bestätigt*; die Anmeldeseite behandelt sie wie eine
unbekannte Adresse (keine Mail).

```
Robin: robin@example.org (bestätigt)      + robin.neu@example.org vom Büro eingetragen (nicht bestätigt)
  Anmeldung mit robin@example.org         → Mail mit Code, angemeldet
  Anmeldung mit robin.neu@example.org     → keine Anmeldemail (dieselbe Antwort wie bei einer unbekannten Adresse; *)
  Robin ändert die Adresse im Portal      → Link an robin.neu@example.org → bestätigt → Anmeldung damit
Kim:   kim@example.org (nicht bestätigt, importiert, Kim war noch nie angemeldet)
  Anmeldung mit kim@example.org           → Mail mit Code; die erste Anmeldung bestätigt sie
```

\* **Eine bekannte Adresse ohne Anmeldung bekommt einen Hinweis (P27).** Kennt Kasmin die Adresse (bei einer Person, die nicht
anonymisiert ist), öffnet sie aber keine Anmeldung – ihr fehlt die Verwendung *Anmeldung*, z. B. nach dem Zusammenführen doppelter
Einträge, oder sie ist eine weitere, noch nicht bestätigte Anmelde-Adresse –, geht eine kurze Mail an **diese Adresse**: *„Mit
dieser Adresse ist keine Anmeldung möglich. Bitte verwenden Sie die Adresse, mit der Sie sich bisher angemeldet haben, oder wenden
Sie sich an (Name der Organisation).“* Sie nennt weder die richtige Adresse noch die Person, geht höchstens **einmal pro Tag** und Adresse
hinaus (Protokoll *login.no_login_address*) und nie, solange ein Update der Datenbank aussteht. Unbekannte Adressen bekommen
nichts, und die Seite antwortet in jedem Fall gleich – niemand erfährt daraus, ob eine Adresse bekannt ist.

**Der Hinweis kommt über die Mail-Warteschlange (79B, ab 0.65).** Kasmin sendet diesen Hinweis nicht, während die Anmeldeseite
antwortet, sondern legt ihn in die Warteschlange der ausgehenden Mails (*Kommunikation → Mailprotokoll*, Art *Einzelmail*); der
**Cron-Job** sendet ihn bei seinem nächsten Lauf – meist innerhalb von **1 bis 5 Minuten**, je nachdem, wie oft der Cron-Job
läuft. Warum: Das Senden über den Mailserver dauert einige hundert Millisekunden (und endet mit einem Fehler, wenn der Server
nicht erreichbar ist). Vor 0.65 antwortete die Seite deshalb bei einer bekannten Adresse messbar langsamer als bei einer
unbekannten – wer die Zeit maß, konnte herausfinden, welche Adressen Kasmin kennt. Jetzt ist der Unterschied eine Zeile in der
Warteschlange und eine im Audit-Protokoll – einige Millisekunden statt hunderte, innerhalb der üblichen Streuung der
Antwortzeiten im Internet.

```text
Anmeldeseite, Adresse eingegeben
   │
   ├── unbekannte Adresse ───────────────────────► „Wenn diese Adresse bei uns bekannt ist, haben wir …“
   │
   └── bekannt, aber keine Anmeldung ──► Warteschlange (1 Zeile) ──► gleicher Text, etwa gleiche Zeit
                                            │
                                            ▼  nächster Lauf des Cron-Jobs (z. B. alle 5 Minuten)
                                         Mail „Anmeldung mit dieser Adresse nicht möglich“
```

Grenzen: Der Hinweis braucht einen laufenden Cron-Job (wie Erinnerungen und Newsletter); läuft er nicht, wartet der Hinweis in
der Warteschlange. Die Mail mit dem Anmeldelink selbst (echte Anmelde-Adresse) geht weiterhin sofort hinaus – die Person wartet
auf den Code. Am Text unterscheidet die Anmeldeseite eine Anmelde-Adresse nicht von einer unbekannten, wohl aber an der **Zeit**
der Antwort: Das Senden über den Mailserver dauert einige hundert Millisekunden, wer misst, kann also weiterhin herausfinden,
mit welchen Adressen man sich anmeldet (und ein nicht erreichbarer Mailserver zeigt nur bei ihnen eine Fehlerseite). Die
Grenze der Anmeldeseite (5 Anfragen pro Minute je Besuchsadresse) bremst eine solche Suche, verhindert sie aber nicht.

```
Anmeldung mit alt@example.org (nur „Informationen“, z. B. von einem doppelten Eintrag übernommen)
  10:00  → Hinweis an alt@example.org, Seite: „Wenn diese Adresse bei uns bekannt ist, …“
  10:05  → keine weitere Mail, gleiche Seite
  am nächsten Tag → wieder ein Hinweis
Anmeldung mit niemand@example.org (unbekannt) → keine Mail, gleiche Seite
```

Ist das alte Postfach verloren (oder übernommen), sperrt eine Administratorin oder ein Administrator die Anmeldung, ersetzt die
bestätigte Adresse im Formular der Person und hebt die Sperre auf: Dann hat die Person keine bestätigte Adresse, und die erste
Anmeldung mit der neuen bestätigt sie. Eine geänderte Adresse gilt nie als bestätigt, weil es die alte war.

## Eine Person je Adresse

Eine Adresse kann die Anmeldung **einer** Person sein (anonymisierte Personen zählen nicht). Wer sich mit einer Adresse anmeldet,
ist nie Zufall.

- Die Adresse mit *Anmeldung* bei einer zweiten Person zu speichern, wird abgelehnt: „Mit toni@example.org meldet sich schon eine
  andere Person an. Eine Adresse kann nur die Anmeldung einer Person sein: Verwendung „Anmeldung“ hier oder bei der anderen Person
  entfernen.“ – im Formular der Person und über REST und MCP mit `422` und derselben Meldung.
- **Familien können sich eine Adresse weiter teilen**: Zwei Erziehungsberechtigte mit dem Postfach `daheim@example.org` behalten es
  beide, aber nur bei einer Person hat es *Anmeldung*; bei der anderen dient es für *Informationen* und *Rechnungen*. Wer sich auch
  anmelden möchte, braucht eine eigene Adresse.
- **Öffentliche Formulare und der Import lehnen nicht ab.** Meldet sich schon eine andere Person mit der Adresse an, bekommt die neue
  Person sie ohne *Anmeldung* – wie vor 0.34, als die zweite Person keinen Zugang bekam. Eine **Registrierung** mit einer Adresse,
  mit der sich schon jemand anmeldet, legt niemanden neu an: Der Link in der Bestätigungsmail meldet die Person an, die sich damit
  anmeldet.
- **Alte Daten:** Steht eine Adresse aus einer früheren Version bei mehreren Personen mit *Anmeldung*, meldet sich die Person damit
  an, die sie bestätigt hat, sonst der älteste Eintrag. Entfernen Sie *Anmeldung* bei den anderen.

```text
 daheim@example.org
   Sam   (Anmeldung, Informationen, Rechnungen)   ◄── meldet sich damit an
   Toni  (Informationen, Rechnungen)              ◄── bekommt die Mails, meldet sich mit toni@example.org an
```

## Geschützte Anmelde-Adressen

- Eine **bestätigte** Anmelde-Adresse kann im Formular der Person nicht entfernt werden und *Anmeldung* nicht verlieren („Die Adresse
  … wird für die Anmeldung dieser Person gebraucht und kann hier nicht entfernt werden.“), auch nicht über REST und MCP
  (`DELETE /people/{id}/contact-points/{number}` antwortet mit `422`). Die Person ändert sie selbst im Portal (*Meine Daten*), mit
  einem Bestätigungslink an die neue Adresse; Links an die alte Adresse enden, und alle anderen Adressen der Person werden
  informiert.
- **Ausnahme: Solange die Anmeldung gesperrt ist**, dürfen Administrator:innen eine bestätigte Anmelde-Adresse im Formular der Person
  entfernen oder ersetzen – für den Fall, dass jemand Fremdes das Postfach übernommen hat. Über REST bleibt es bei `422`.
- Eine **noch nicht bestätigte** Adresse kann die Verwaltung weiter ausbessern oder entfernen (z. B. ein Tippfehler aus einem
  Import): Mit ihr hat sich noch niemand angemeldet.
- Im Portal kann eine Person ihre **letzte** Anmelde-Adresse nicht entfernen.
- Wie bisher ändern die E-Mail-Adressen einer Person mit Verwaltungsrolle nur Administrator:innen und die Person selbst
  ([Rollen](roles.md#geschützte-anmelde-adressen)). **Ein Token** (REST, MCP, ein Import über die API) gibt so einer Person nie eine
  neue Anmelde-Adresse (`403`; der Import trägt die Adresse ohne *Anmeldung* ein): Wer dieses Postfach liest, käme sonst in die
  Verwaltung. Das kann nur eine Administratorin oder ein Administrator in der Verwaltungsoberfläche.
- **Links enden mit ihrer Adresse.** Wird eine Anmelde-Adresse entfernt oder geändert, gelten die Links und Codes nicht mehr, die an
  sie geschickt wurden.
- Die **zuerst bestätigte** Adresse ist die für Mails zur Anmeldung (Codes, Meldungen über die Anmeldung einer Verwaltungsrolle):
  Eine später hinzugefügte Adresse übernimmt sie nie.

## Kinder und das Mindestalter

Solange *Kinder und Erziehungsberechtigte verwenden* an ist, meldet sich ein Kind erst ab dem **Mindestalter** an (*Administration →
Organisation → Kinder und Erziehungsberechtigte → Eigener Zugang ab Alter*, 6 bis 18, Standard **14**). Das Mindestalter ist am
Geburtstag erreicht.

- **Ab dem Mindestalter** kann die erziehungsberechtigte Person ihrem Kind im Portal auf der Seite des Kindes eine eigene Anmelde-Adresse
  geben, wenn es noch keine hat. Das Kind bekommt sofort eine Anmeldemail; seine erste Anmeldung bestätigt die Adresse. Ein Kind mit
  eigenem Zugang liest seine Formulare (auch das Sicherheitsblatt), ändert sie aber nicht, und storniert oder ändert keine
  Anmeldungen, die seine erziehungsberechtigte Person gemacht hat, und antwortet nicht auf einen dafür angebotenen Platz; die
  erziehungsberechtigte Person sieht weiterhin alles.
- **Vor dem Mindestalter** kann sich das Kind nicht anmelden, auch nicht mit einer Anmelde-Adresse: Die Seite der Person sagt *Noch
  keine Anmeldung: jünger als das Mindestalter für einen eigenen Zugang*.
- **Eine Ausnahme für ein Kind:** Wer *Personen – Bearbeiten* hat, kann auf der Seite der Person *Anmeldung vor dem Mindestalter
  erlauben* drücken. Die Bestätigung warnt: „Die Person ist 12; die Einstellungen erlauben einen eigenen Zugang erst ab 14. Das weicht
  von der globalen Einstellung ab – nur bewusst erlauben.“ Das Kind braucht eine Anmelde-Adresse, die die Verwaltung im Formular der
  Person einträgt (das Portal bietet sie der erziehungsberechtigten Person erst ab dem Mindestalter an). Im Audit-Protokoll als
  `login.early_allowed` mit Alter und Mindestalter; die Seite der Person zeigt *Darf sich vor dem Mindestalter anmelden (seit …)*.
- ***Frühe Anmeldung zurücknehmen*** beendet die Ausnahme: Bis zum Mindestalter kann sich das Kind nicht mehr anmelden und wird überall
  abgemeldet (Sitzungen, Links, Tokens), `login.early_withdrawn`.
- Ab dem Mindestalter spielt die Ausnahme keine Rolle mehr: Das Kind darf sich ohnehin anmelden.
- REST `POST /people/{id}/login/early` mit `{"allowed": true}` oder `false` (Scope `people:write`; `422`, wenn die Person das
  Mindestalter erreicht hat oder es keines gibt), MCP `set_early_login`.

**Beispiel.** Mindestalter 14. Kim ist am 2015-03-10 geboren und am 2027-06-01 zwölf Jahre alt. Die Verwaltung entscheidet, dass sich
Kim schon anmelden darf, z. B. für ein Nachwuchsteam. Sie trägt `kim@example.org` mit *Anmeldung* ein – die Seite der Person sagt
*Noch keine Anmeldung*. Nach *Anmeldung vor dem Mindestalter erlauben* meldet sich Kim an. Am 2029-03-10 wird Kim 14; ab dann zählt die
Ausnahme nicht mehr, und sie zurückzunehmen würde nichts ändern.

```text
 Alter:      10      11      12      13    │ 14      15
 ──────────────────────────────────────────┼──────────────────►
 Anmeldung:  nein (too_young)              │ ja (Mindestalter erreicht)
 mit der Ausnahme: ──── ja ab dem Tag der Erlaubnis ───────────── ja
```

Ohne Kinder und Erziehungsberechtigte gibt es kein Mindestalter; die Einstellung ist ausgeblendet, ihr Wert bleibt.

## Notfall-Sperre

***Anmeldung vorübergehend sperren*** ist eine Notfall-Aktion für Administrator:innen – zum Beispiel, wenn

- jemand Fremdes Zugriff auf das Postfach der Person hat (das Postfach ist der Schlüssel);
- ein Zugang missbraucht wird, z. B. an einem gemeinsamen Computer oder von jemandem, der das Team verlassen hat;
- eine Administratorin oder ein Administrator auf eine Phishing-Mail hereingefallen ist.

**Wer.** Nur Administrator:innen sehen und verwenden sie: Seite der Person → Aktion *Anmeldung vorübergehend sperren*, mit einer
**Begründung** (Pflicht, höchstens 500 Zeichen). REST `POST /people/{id}/login/lock` mit `{"reason": "…"}` braucht den Scope
`logins:write` – Tokens gehören ohnehin Administrator:innen. Ein Token für KI-Assistenten (in REST und über MCP gleich, seit 0.40)
braucht `logins:write` **und** `approvals:decide`: Ein KI-Assistent sperrt niemanden von sich aus aus. Ein solches Token sieht auch
die Begründung einer Sperre nicht.

**Was sie sofort beendet:**

- jede Sitzung der Person, die in der Datenbank gespeichert ist;
- gemerkte Geräte: sie werden gelöscht (und das Token älterer Cookies erneuert), das Cookie funktioniert nicht mehr;
- alle Anmeldelinks und Codes und die Links in Mails (Rechnungen, Erinnerungen, Newsletter);
- offene Freigabe-Links von Automatisierungen;
- eine offene Änderung der Adresse im Portal;
- der persönliche Kalender-Feed;
- alle API-Tokens der Person (sie werden widerrufen).

Gleich, wo die Sitzungen gespeichert sind (Datenbank, Datei, Redis …): Die Anmeldung findet nur Personen, die sich anmelden dürfen –
also endet auch eine Sitzung außerhalb der Datenbank mit der nächsten Anfrage. Eine Sitzung merkt sich außerdem, wann ihre Anmeldung
begann: Jede Sitzung von vor der Sperre **bleibt beendet, auch wenn die Sperre aufgehoben ist**; die Person meldet sich mit einem
neuen Link oder Code wieder an. Die Begründung und die Zahl dessen, was beendet wurde,
stehen im Audit-Protokoll (`login.locked`).

**Was die Person bemerkt.** Sie ist beim nächsten Klick abgemeldet. Die Anmeldeseite gibt dieselbe Antwort wie allen anderen und
schickt keine Mail; niemand erfährt dort, dass eine Anmeldung gesperrt ist. Mails an die Person gehen weiter hinaus, enthalten aber
statt eines persönlichen Anmeldelinks einen Link zur gewöhnlichen Anmeldeseite. Wurde das Postfach übernommen, ersetzen Sie die
Adresse im Formular der Person – das dürfen Administrator:innen, solange die Sperre besteht. Sehen Sie sich auch die Kinder einer
gesperrten erziehungsberechtigten Person an: Eine Anmelde-Adresse, die ein Kind bekommen hat, bleibt die des Kindes.

**Grenzen.** Die eigene Anmeldung kann man nicht sperren. Die letzte Administratorin oder der letzte Administrator, die oder der sich
anmelden kann, kann nicht gesperrt werden (wer gesperrt ist, zählt nicht mehr): Bei zwei Administrator:innen kann eine die andere
sperren, aber nicht die letzte, die übrig ist. Eine gesperrte Anmeldung lässt sich nicht ein zweites Mal sperren (`422`).

**Wer was sieht.** Die Seite der Person zeigt die Sperre allen, die die Person sehen dürfen: *Keine Anmeldung: von
Administrator:innen gesperrt* und *Gesperrt seit …*. Die Begründung und wer gesperrt hat, sehen nur Administrator:innen (auch in
`GET /people/{id}/login`; ein Token handelt immer für eine Administratorin oder einen Administrator).

**Die Rechte nach der DSGVO bleiben.** Eine gesperrte Person kann weiter eine Kopie ihrer Daten oder die Löschung verlangen, per Mail
oder per Brief. Administrator:innen erstellen die Kopie auf der Seite der Person (*Daten herunterladen*) und erledigen die Löschung
unter *Administration → Löschung und Aufbewahrung* ([Datenschutz](privacy.md)).

**Die Sperre aufheben.** *Sperre aufheben* (Administrator:innen; REST `POST /people/{id}/login/unlock` mit einer freiwilligen `note`,
MCP `unlock_login`, dieselben Scopes wie beim Sperren), mit einer freiwilligen Notiz, im Audit-Protokoll als `login.unlocked` mit der
Sperre davor. Links und Tokens, die mit der Sperre geendet haben, bleiben ungültig: Die Person meldet sich mit einem neuen Link oder
Code wieder an, und API-Tokens werden neu erstellt.

```text
 Administrator:in: Seite der Person → „Anmeldung vorübergehend sperren“ → Begründung
          │
          ▼
 die eigene Anmeldung? ──────────────────────────────── ja ──► abgelehnt: „Die eigene Anmeldung kann nicht gesperrt werden.“
          │ nein
          ▼
 die letzte Administrator:in, die sich anmelden kann? ── ja ──► abgelehnt
          │ nein
          ▼
 gesperrt (Zeit, Begründung, von wem) ──┬──► Sitzungen in der Datenbank gelöscht
                                        ├──► gemerkte Geräte beendet
                                        ├──► Anmeldelinks, Codes und Links in Mails gelöscht
                                        ├──► offene Freigabe-Links gelöscht
                                        ├──► offene Änderung der Adresse gelöscht
                                        ├──► API-Tokens widerrufen
                                        └──► Audit-Protokoll: login.locked (Begründung, Zahlen)
          │
          ▼
 nächste Anfrage der Person, von jedem Gerät: niemand wird gefunden → abgemeldet
          │
          ▼
 später: „Sperre aufheben“ (Notiz freiwillig) → login.unlocked → Anmeldung nur mit einem neuen Link oder Code
```

## Stand der Anmeldung

Der **Überblick** auf der Seite der Person hat eine Zeile *Anmeldung*:

- *Darf sich anmelden* oder warum nicht: *Keine Anmeldung: die Person ist anonymisiert*, *Keine Anmeldung: von Administrator:innen
  gesperrt*, *Keine Anmeldung: keine E-Mail-Adresse mit der Verwendung „Anmeldung“*, *Noch keine Anmeldung: jünger als das
  Mindestalter für einen eigenen Zugang*;
- jede Anmelde-Adresse mit *bestätigt* oder *noch nicht bestätigt (mit der ersten Anmeldung)*;
- eine Sperre: *Gesperrt seit …*, für Administrator:innen mit der Person, die gesperrt hat, und der Begründung;
- eine frühe Anmeldung eines Kindes: *Darf sich vor dem Mindestalter anmelden (seit …)*;
- die letzte Anmeldung (oder *nie*) und ob die Person einen zweiten Faktor verwendet.

Die Aktionen auf der Seite der Person: *Anmeldelink senden* (*Personen – Bearbeiten*, nur solange sich die Person anmelden darf; der
Link geht an ihre Anmelde-Adresse), *Links in Mails ungültig machen*, *Anmeldung vor dem Mindestalter erlauben* und *Frühe Anmeldung
zurücknehmen* (*Personen – Bearbeiten*), *Anmeldung vorübergehend sperren* und *Sperre aufheben* (Administrator:innen).

REST `GET /people/{id}/login` (Scope `people:read`), MCP `get_login`:

```json
{"data": {"may_log_in": false, "refusal": "too_young",
  "addresses": [{"address": "kim@example.org", "confirmed": false}],
  "last_login_at": null, "second_factor": false, "locked": null,
  "early_login_allowed_at": null, "minimum_age": 14}}
```

`refusal` ist `null` oder eines von `anonymised`, `locked`, `no_address`, `too_young`; `locked` ist `null` oder hat `at`, `reason` und
`by`. Die Kopie der Daten einer Person hat einen Abschnitt `login` mit denselben Angaben (Adressen mit dem Zeitpunkt der Bestätigung,
letzte Anmeldung, zweiter Faktor, Sperre mit Begründung, frühe Anmeldung).

## Das Portal für alle, die sich anmelden dürfen

> Wie das Portal für die Menschen aussieht, die es verwenden, Seite für Seite: das [Portal-Handbuch](../portal/overview.md) (Anmeldung: [Anmelden](../portal/login.md)).

Wer sich anmelden darf, sieht im Portal:

- die **eigenen Daten** (*Meine Daten*): Name, Adresse, E-Mail-Adressen und Telefonnummern, Geräte;
- die **Kopie der Daten** (*Kopie meiner Daten → Daten herunterladen*);
- ***Meine Daten löschen***: Die Person beantragt die Löschung im Portal, mit dem Kästchen „Ja, ich beantrage die Löschung meiner
  Daten.“. Der Antrag wird eine Aufgabe für die Administrator:innen, wie beim Link in jeder Mail; danach sagt das Portal „Sie haben am
  … die Löschung Ihrer Daten beantragt.“. Das braucht eine volle Anmeldung, nicht den Link einer Mail;
- den Schalter für den **Newsletter**, solange der Newsletter an ist – solange er aus ist, nur Personen, die noch eingetragen sind, zum Austragen ([Newsletter](newsletter.md)).

Mehr kommt aus Verknüpfungen, nicht aus der Anmeldung: **Mitglieder** sehen ihre Mitgliedschaften (Art, seit, bis – auf der
Startseite) und ihre Rechnungen; **Erziehungsberechtigte** ihre Kinder; Mitglieder einer **Gruppe** bekommen die Angebote einer
Anmelderunde für diese Gruppe ([Anmelderunden](event-planning.md#anmelderunden)). Die Verwaltung öffnet sich **nur über
Rollen** ([Rollen](roles.md)).

## Anonymisieren und doppelte Einträge

- **Anonymisieren** leert jedes Feld der Anmeldung (gemerkte Geräte, zweiter Faktor, letzte Anmeldung, Sperre, frühe Anmeldung) und
  beendet alle Sitzungen, Links und Tokens; die E-Mail-Adressen werden ohnehin gelöscht ([Datenschutz](privacy.md)).
- **Doppelte Einträge zusammenführen**: Der doppelte Eintrag wird überall abgemeldet, seine Links und Tokens enden. Die behaltene
  Person behält ihren zweiten Faktor oder übernimmt den des doppelten Eintrags; eine Sperre einer der beiden bleibt; die spätere
  letzte Anmeldung zählt. Die E-Mail-Adressen des doppelten Eintrags gehen **ohne die Verwendung *Anmeldung*** (und als nicht
  bestätigt) zur behaltenen Person: Ein Eintrag, den jemand anderer angelegt hat – z. B. eine Registrierung mit dem Namen der Person –,
  darf nie zu einem Weg in die behaltene Person werden. Meldet sich die Person mit so einer Adresse an, setzen Sie *Anmeldung* im
  Formular der Person wieder; bis dahin bekommt eine Anmeldung damit nur den Hinweis oben. Ein Zusammenführen gibt weiterhin nie mehr Rechte ([Anmeldung](registration.md#doppelte-einträge)).

## Vorteile

- **Ein Eintrag je Mensch.** Kein Konto, das angelegt, verknüpft, abgeglichen oder vergessen werden muss. Zusammenführen und
  Anonymisieren nehmen die Anmeldung mit.
- **Die Personen kümmern sich selbst.** Mitglieder, Teammitglieder und Newsletter-Lesende ändern ihre Adresse, holen sich die Kopie
  ihrer Daten oder beantragen die Löschung, ohne der Verwaltung zu schreiben.
- **Keine zusätzliche Mail vor der ersten Anmeldung.** Importierte Mitglieder melden sich am nächsten Tag an; die erste Anmeldung
  bestätigt ihre Adresse.
- **Eine Regel, bei jeder Anfrage geprüft.** Eine Sperre, eine entfernte Anmelde-Adresse oder das Ende einer frühen Anmeldung gilt
  beim nächsten Klick, gleich, wo die Sitzungen gespeichert sind.
- **Ein Schritt im Notfall.** Die Sperre beendet Sitzungen, Geräte, Links, Codes und Tokens auf einmal, statt sie einzeln zu suchen.
- **Rechte bleiben bei den Rollen.** Die Anmeldung gibt nur die eigenen Daten; nichts außer einer Rolle öffnet die Verwaltung.

## Grenzen

- **Das Postfach ist der Schlüssel.** Wer die Mails einer Person liest, kann sich als diese Person anmelden. Einen zweiten Faktor gibt
  es nur für Verwaltungsrollen und nur mit `KASMIN_SECOND_FACTOR=true`.
- **Eine Adresse, eine Person.** In einer Familie mit einem gemeinsamen Postfach meldet sich nur eine Person damit an.
- **Eine falsche Adresse erreicht jemand anderen.** Mails mit persönlichen Links geben dieser Person eine eingeschränkte Sitzung. Sagt
  jemand, dass keine Mails ankommen, prüfen Sie die Adresse – *noch nicht bestätigt* ist ein Hinweis, dass sich damit noch niemand
  angemeldet hat.
- **Das Mindestalter folgt dem Geburtsdatum.** Ein fehlendes Geburtsdatum gilt als alt genug; ein falsches ergibt ein falsches Alter.
- **Erziehungsberechtigte können keine frühe Anmeldung erlauben**; das kann nur die Verwaltung, für jeweils ein Kind.
- **Die Sperre stoppt die Anmeldung, nicht die Mails.** Mails gehen weiter an die Adressen der Person; ersetzen Sie eine übernommene
  Adresse.
- **Eine gesperrte Person hat kein Portal.** Kopie und Löschung gehen per Mail oder Brief, solange die Sperre besteht.

## Update von 0.33 (BREAKING)

Das Update bringt die Migration `2027_05_10_100000_merge_logins_into_people`. Sie läuft wie gewohnt mit **Jetzt aktualisieren** im
Browser ([Kasmin aktualisieren](upgrading.md)); eine Kommandozeile ist nicht nötig.

1. Solange das Upgrade aussteht, zeigt die Anmeldeseite ihren Hinweis, und **nur Administrator:innen melden sich an** – noch mit den
   alten Tabellen. Sie **bleiben** nach dem Upgrade **angemeldet**.
2. Die Felder jedes alten Zugangs gehen zu seiner Person: zweiter Faktor und letzte Anmeldung. Jeder Verweis geht zur Person seines
   alten Zugangs: Sitzungen, Anmeldelinks, API-Tokens, Freigabe-Links, *angelegt/geändert/entschieden von*, Benachrichtigungen,
   gespeicherte Ansichten und Systembenachrichtigungen. Ein Zugang ohne Person hatte keine Rechte und nichts Eigenes: Seine Verweise
   werden leer, seine Tokens und Einstellungen verschwinden.
3. Die Adresse jedes alten Zugangs bleibt eine **Anmelde-Adresse seiner Person** – die Verwendung *Anmeldung* kommt dazu, oder die
   Adresse wird ergänzt. Sie gilt als bestätigt, wenn der alte Zugang benutzt worden war (der Zeitpunkt der letzten Anmeldung), sonst
   wird sie mit der ersten Anmeldung bestätigt.
4. Einträge im Audit-Protokoll mit dem Akteur `user` werden `person`.
5. **Alle anderen Sitzungen und gemerkten Geräte der Versionen davor enden.** Alle anderen melden sich mit einem neuen Link oder Code
   wieder an.

**Danach prüfen:**

- Personen, die eine E-Mail-Adresse mit *Anmeldung*, aber bisher keinen eigenen Zugang hatten (z. B. von Hand eingetragen), **dürfen
  sich jetzt anmelden**, wenn sie alt genug sind. Entfernen Sie *Anmeldung*, wo das nicht gewollt ist.
- Eine Adresse, die bei mehreren Personen mit *Anmeldung* stand: Das Update lässt *Anmeldung* bei der Person des alten Zugangs mit
  dieser Adresse, sonst bei der, die sie bestätigt hat, sonst beim ältesten Eintrag; die anderen behalten die Adresse ohne
  *Anmeldung*. Solange das Upgrade aussteht, entscheidet wie bisher der alte Zugang, wer sich damit anmeldet.
- Das Update merkt sich, wie weit es ist: Bricht es ab (z. B. ein Zeitlimit des Webhosters), macht **Jetzt aktualisieren** dort
  weiter, wo es stehen geblieben ist.
- Anbindungen: `GET /me` antwortet mit `person` statt `user`; Filter im Audit-Protokoll verwenden den Akteur `person`; `decided_by`
  und `changed_by` sind der Name der Person. `kasmin:login-link` findet die Person über ihre Anmelde-Adresse.
