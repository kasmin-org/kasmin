# Aussendungen verschicken

## Aussendungen

*Kommunikation → Aussendungen → Aussendung anlegen*, von oben nach unten (solange es keine gibt, erklärt die leere Liste sie
und bietet den Knopf an):

1. **Vorlage** (jene der Gruppe *Allgemein*; mit einer Veranstaltung auch *Veranstaltung*), **Senden ab** – Datum und Uhrzeit
   eintippen (in der Zeitzone der Einstellungen; leer = sofort beim Senden).
2. **Anhänge** sind eigene Dateien nur für diese Aussendung. **Dokumente einer Veranstaltung anhängen** bietet die Dokumente
   an, die bei einer Veranstaltung hochgeladen sind (Feld *Dokumente* der Veranstaltung); die der gewählten Veranstaltung
   stehen zuerst.
3. **Empfängerkreis:** Gruppen und eine Veranstaltung werden **zusammengezählt** – alle aus einer der
   Gruppen plus die Teilnehmenden der Veranstaltung; die Vorschau sagt es dazu. Der **Status** (nur die Status, die bei der gewählten Veranstaltung vorkommen, mit Anzahl)
   filtert nur die Teilnehmenden, nie die Gruppen. Nur wer beides ist (z. B. das Team, das mitfährt): in der Personenliste
   mit den Filterregeln *Gruppen* und *Veranstaltung* filtern, alle markieren und *An die Auswahl schreiben*. **Einzelne Personen** kommen zusätzlich
   dazu, gewählt mit der [Personenauswahl](../people/groups.md#personen-in-formularen-auswählen); eine Gruppe oder Veranstaltung, die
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
[Briefe für Personen ohne E-Mail](letters.md). REST und MCP haben dieselben Felder (`by_email`, `by_post`,
`one_per_family`, `scheduled_at`; `GET /mailings/{number}` hat die `counts`).

[Technische Details →](mailings.md)

Wird eine vorbereitete Aussendung danach geändert (Vorlage, Empfängerkreis, Senden an, Newsletter, Anhänge), ist sie wieder ein
Entwurf: Die zurückgehaltenen Mails werden gelöscht, und *Vorbereiten* erstellt sie neu.

*Durchsehen* zeigt die fertigen Mails eine nach der anderen, wer ausgenommen ist, und den Fortschritt beim Senden. Eine Aussendung kann dort angehalten,
fortgesetzt und abgebrochen werden.

## Aussendungen: Empfängerkreis, Versandwege und Vorschau

Die Kurzfassung steht unter [Mail → Aussendungen](#aussendungen). Diese Seite erklärt, wie Kasmin ermittelt,
wer eine Aussendung bekommt, auf welchem Weg, wer ausgeschlossen ist und warum – mit Beispielen.

### 1. Vom Formular zum Empfängerkreis

```text
 Gruppen ──┐                 Veranstaltung ── Status-Filter ──┐
           │                                                  │
           └─────── ODER: zusammenzählen  /  UND: schneiden ──┘
                                    │
                        + einzelne Personen (REST/MCP)
                                    │
                    die Personen, um die es geht
                                    │
            Senden an: Erziehungsberechtigte / Person / beide
                                    │
         Abmeldungen, Newsletter-Eintragung, private Anmeldungen
                                    │
           Weg je Empfänger:in: Mail · Brief · ausgeschlossen
                                    │
                  eine Mail je Person (Geschwister)
```

#### Gruppen und Veranstaltung zählen zusammen

| Wahl | Wer | Beispiel: Gruppe *Chor* = Ann, Ben, Cyd; Teilnehmende Ann (angemeldet), Ben (Warteliste), Dan (angemeldet) |
|---|---|---|
| Gruppe und Veranstaltung | alle aus einer der Gruppen **plus** die Teilnehmenden | Ann, Ben, Cyd, Dan |
| mit Status *angemeldet* | die Gruppen plus die angemeldeten Teilnehmenden | Ann, Ben, Cyd, Dan (Ben und Cyd kommen über die Gruppe) |

- Der **Status filtert nur die Teilnehmenden der Veranstaltung**, nie die Mitglieder der Gruppen.
- **Nur wer beides ist** (im Beispiel Ann und Ben) wählt das Formular nicht: In der Personenliste mit den Filterregeln
  *Gruppen* und *Veranstaltung* filtern, alle markieren, *An die Auswahl schreiben* – ein Entwurf mit genau diesen Personen.
  Die Regel *Status bei einer Veranstaltung* daneben meint den Status bei irgendeiner Veranstaltung, nicht nur bei der gewählten.
- Einzelne Personen (`people` in REST/MCP) kommen immer dazu.
- Angeboten werden die Status, die bei der gewählten Veranstaltung vorkommen, mit Anzahl („Angemeldet (48)“). Wird eine andere
  Veranstaltung gewählt, fallen Status, die sie nicht hat, aus der Auswahl; ohne Veranstaltung gibt es keinen Status.
- Unter der Auswahl sagt die Vorschau in Worten, wer die Aussendung bekommt (`MailingForm::audience()`): *Geht an:
  Mitglieder von „Chor“ und Angemeldete von „Ferienlager“ (Bestätigt); für Kinder an ihre Erziehungsberechtigten.* –
  die Gruppen, die Veranstaltung mit ihren Status, die Zahl der einzelnen Personen, der Newsletter und, mit Kindern, der Weg zu
  den Erziehungsberechtigten. Sind Gruppen und eine Veranstaltung gewählt, steht dabei, dass sie zusammenzählen.

### 2. Der Weg zu jeder Empfängerin und jedem Empfänger

Mit [Briefen per Post](letters.md) gibt es zwei Kontrollkästchen, **Per E-Mail** und **Per Post**; mindestens eines muss an sein
(Formular, REST und MCP lehnen keines ab). Ohne Briefe geht jede Aussendung per E-Mail, und wer keine Adresse hat, wird
ausgeschlossen (*keine E-Mail-Adresse*).

| Empfänger:in | beide an (Standard) | nur E-Mail | nur Post |
|---|---|---|---|
| E-Mail-Adresse, vollständige Postanschrift | Mail | Mail | Brief |
| *per Post*, E-Mail-Adresse, vollständige Postanschrift | Brief | ausgeschlossen: *nur E-Mail* | Brief |
| *per Post*, E-Mail-Adresse, keine Postanschrift | Mail | ausgeschlossen: *nur E-Mail* | ausgeschlossen: *keine Adresse* |
| keine E-Mail-Adresse, vollständige Postanschrift | Brief | ausgeschlossen: *nur E-Mail* | Brief |
| keine E-Mail-Adresse, keine vollständige Postanschrift | ausgeschlossen: *keine Adresse* | ausgeschlossen: *nur E-Mail* | ausgeschlossen: *keine Adresse* |
| E-Mail-Adresse als unzustellbar markiert | ausgeschlossen: *unzustellbare Adresse* | ausgeschlossen: *unzustellbare Adresse* | Brief (mit Anschrift) |

- Eine **vollständige Postanschrift** hat Straße, Postleitzahl und Ort.
- Briefe werden mit der Aussendung zurückgehalten und kommen beim Senden unter *Kommunikation → Zu drucken*; wird die Aussendung
  abgebrochen, fallen sie dort wieder heraus ([Briefe](letters.md)).
- Ein **Newsletter** geht nur per E-Mail (das Häkchen *Newsletter* setzt *Per E-Mail* und nimmt *Per Post* weg; beide sind
  gesperrt); ohne E-Mail-Adresse: *keine E-Mail-Adresse*.
- **Abmeldungen** gelten für beide Wege: Wer sich von Aussendungen (oder von der Reihe der Veranstaltung, oder von der einen
  Gruppe) abgemeldet hat, bekommt weder Mail noch Brief (*abgemeldet*).
- Bei **Senden an: Beide** bekommt ein Kind ohne E-Mail-Adresse nichts Eigenes, seine Erziehungsberechtigten bekommen die
  Aussendung (*keine E-Mail-Adresse*), wie bisher.

### 3. Geschwister in einer Mail zusammenfassen

Kasmin schickt **eine Mail je Person** (eine E-Mail-Adresse je Person). Nur wenn eine erziehungsberechtigte Person **zwei
oder mehr Kinder im Empfängerkreis** hat, gibt es eine Wahl:

```text
 Gina ── Kim ─┐
      └─ Kai ─┤  an (Standard): Gina bekommt 1 Mail, {{ children }} = „Kim, Kai“
 Olaf ── Kat ─┘  aus: Gina bekommt 2 Mails (eine zu Kim, eine zu Kai); Olaf 1
```

- Das Kontrollkästchen erscheint nur dann, live, mit der Anzahl („betrifft 4 Familien“); sonst ist es ausgeblendet und
  wirkungslos.
- Ist eine erziehungsberechtigte Person selbst Empfängerin (z. B. bei der Veranstaltung angemeldet), ist es eine Mail mit den
  Kindern – oder, mit dem Kontrollkästchen aus, eine zu ihr selbst und eine je Kind.
- *Senden an: die Person selbst* und Newsletter fassen nie etwas zusammen.

### 4. Senden ab

*Senden ab* enthält einen echten Zeitpunkt in der **Zeitzone der Einstellungen** (gespeichert in UTC, siehe
[Einstellungen](../administration/system.md)); leer heißt sofort beim Senden der Aussendung.

### 5. Dokumente und Anhänge

- **Anhänge**: eigene Dateien (PDF, JPG, PNG; höchstens 5 mit 5 MB) nur für diese Aussendung.
- **Etwas zur Anmeldung sagen.** Ist eine Veranstaltung gewählt, stehen auch die Vorlagen der Gruppe *Veranstaltung* zur Wahl. Sie
  kennen die Veranstaltung (`{{ event.title }}`, `{{ event.starts_at }}` …) und die Anmeldung jeder empfangenden Person
  (`{{ registration.status }}`, `{{ registration.waitlist_position }}` …), bei einem Kind die des Kindes:

  ```
   Vorlage                                                   Mail an Paula (Anna bestätigt, Ben auf der Warteliste)
   {{ event.title }}: {{ registration.child }}               Ferienlager 2027: Anna Muster und Ben Muster
   Status: {{ registration.status }}                         Status: Anna: Bestätigt, Ben: Warteliste
  ```

  Es zählen nur die Anmeldungen mit den gewählten Status. Wer die Aussendung bekommt, ohne angemeldet zu sein (Mitglied einer Gruppe,
  einzelne Person), hat dort eine leere Stelle; `{% if registration %} … {% endif %}` (*Bedingung einfügen*) lässt den Satz weg.
- **Dokumente einer Veranstaltung anhängen**: die Dateien, die bei einer Veranstaltung hochgeladen sind (Feld *Dokumente*). Die
  Dokumente der gewählten Veranstaltung stehen zuerst, die anderen folgen nach Veranstaltung. Ein Dokument dient vielen
  Aussendungen und der Veranstaltungsseite.

### 6. Vorschau und REST/MCP

Das Formular zählt **Mails · Briefe · ausgeschlossen**, während es geändert wird; *Vorbereiten* und *Durchsehen* zeigen dieselben
Zahlen und die Ausgeschlossenen mit Grund. `GET /mailings/{number}` (MCP `get_mailing`) liefert jede Empfängerin und jeden
Empfänger mit `channel` (`mail` oder `post`), `excluded` mit `reason` (`opt_out`, `no_email`, `no_address`, `only_email`,
`bad_address`, `not_subscribed`) und `counts` (`mails`, `letters`, `excluded`, `families`). `POST /mailings` (MCP
`create_mailing`) nimmt `by_email`, `by_post`, `one_per_family` und `scheduled_at`.

Die Rechte bleiben, wie sie waren: Wer Aussendungen sehen und erstellen darf, legt die Rolle fest (*Aussendungen*); in den
Protokollen steht nicht, wer eine Aussendung bekommt.

### Der Rahmen einer Mail

Jede Mail – zur Anmeldung oder zu einer Adresse, aus einer Vorlage, ein Newsletter, eine Freigabe – hat denselben Rahmen: oben Farbe
und Logo der Organisation (*Administration → Organisation*), dunkle Schrift auf Weiß, darunter die Fußzeile.

- **Knöpfe** haben die Farbe der Organisation, mit schwarzer oder weißer Schrift, je nachdem, was darauf besser lesbar ist. Ein Link
  allein in seinem Absatz wird ein Knopf. Mails zur Anmeldung oder zu einer Adresse zeigen die Adresse des Knopfs auch als Text.
- **Das Logo** ist Teil der Mail (nichts wird aus dem Internet geladen), höchstens 220 × 80 Pixel.
- **Warum Tabellen:** Das klassische Outlook stellt Mails mit Word dar und beachtet Abstände, Hintergründe und Breiten von modernem
  HTML nicht. Ein damit gebauter Knopf war dort grüne Schrift auf Grün. Rahmen und Knöpfe sind daher Tabellen mit den alten
  Attributen; nur die runden Ecken fehlen im klassischen Outlook.
- **Dunkelmodus:** Mailprogramme, die der Mail Bescheid geben (z. B. Apple Mail), bekommen eigene dunkle Farben.

Für die Entwicklung: `<x-mail.frame>` und `App\Support\Mail\MailHtml` (Knopf, Code, Hinweis). Keine eigenen Formatierungen für
einen Knopf an anderer Stelle.
