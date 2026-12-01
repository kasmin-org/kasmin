# Briefe für Personen ohne E-Mail

Nicht jedes Mitglied hat eine E-Mail-Adresse. In einem Kleingartenverein bekommen vielleicht zwei von drei Mitgliedern die
Vorschreibung, die Einladung zur Generalversammlung und die Vereinsnachrichten per Post; in einem Verein älterer Reiter:innen
ist es ähnlich. Kasmin lässt sie nicht aus: Eine Person mit **per Post** bekommt alles, was Kasmin ihr mailen würde, **als
Brief** – Rechnungen, Mahnungen, Einladungen, Aussendungen und die Mails von Automationen. Die Briefe warten auf einer Seite,
*Kommunikation → Zu drucken*, und werden gemeinsam als **ein PDF fürs Fensterkuvert** gedruckt. **Adressetiketten** für eine
Auswahl von Personen, eine Gruppe oder die Briefe ergänzen das (seit 0.37).

Wer es nutzen kann: die Seite *Zu drucken* und das PDF die Rollen mit dem Recht *Aussendungen und Mail-Protokoll* oder
*Finanzen* (ansehen) – die Kassierin druckt die Rechnungen, der Vorstand die Einladungen; als gedruckt markieren, wer eines
davon ändern darf (bearbeiten, z. B. *Administration*, *Vorstand*, *Finanzen*). Wer *Finanzen* hat, aber nicht
*Aussendungen und Mail-Protokoll* (die Kassierin, die Rechnungsprüfung), sieht nur die Briefe zu Rechnungen – Rechnung,
Zahlungserinnerungen, Zahlungsbestätigung – und die an Organisationen; Aussendungen, Einladungen und die Mails von
Automationen bleiben mit Text und Anschrift bei den Aussendungen. Ebenso über REST: nur mit `finance:*` nur diese Briefe, mit
`mail:read` oder `mail:write` alle. *Per Post* bei einer Person und die Etiketten
in der Personenliste die Rollen mit dem Recht *Personen, Erziehungsberechtigte, Gruppen* (ansehen für Etiketten, bearbeiten für
*per Post*).

## 1. Per Post

Den Schalter **Briefe per Post** gibt es auf der Seite einer Person (Abschnitt *Kontakt*), in REST (`postal_mail` von
`POST /people` und `PATCH /people/{id}`) und MCP (`create_person`, `update_person`) und als Spalte `postal_mail` im Import
(`ja`/`nein`, `yes`/`no`, `1`/`0`).

**Automatisch vorgeschlagen**, wenn eine Person keine E-Mail-Adresse hat:

- Eine neue Person in der Verwaltung: Der Schalter ist an, solange keine E-Mail-Adresse eingetragen ist, und geht aus, sobald
  eine eingetragen wird (und wieder an, wenn sie entfernt wird) – bis die Person gespeichert ist. Danach ändert Kasmin ihn nie
  von selbst.
- REST, MCP und Import ohne das Feld: Eine **neue** Person ohne E-Mail-Adresse und ohne Erziehungsberechtigte bekommt
  *per Post*; eine bestehende behält, was sie hat.
- Die Personenliste filtert *Post: per Post*, *ohne E-Mail-Adresse und nicht per Post* (die Personen, die nichts erreicht –
  bitte prüfen) und *per E-Mail*; die Sammelaktion *Briefe per Post ein/aus* schaltet es für eine Auswahl. Die Seite einer
  Person ohne E-Mail-Adresse und ohne *per Post* zeigt *keine E-Mail-Adresse – per Post?*.

Was *per Post* bewirkt:

```text
Kasmin würde der Person etwas mailen (Rechnung, Mahnung, Aussendung, Automation …)
  │
  ├─ per Post an ──────────────────► Brief: Kommunikation → Zu drucken (auch mit E-Mail-Adresse)
  ├─ per Post aus, E-Mail-Adresse ─► Mail, wie immer
  └─ per Post aus, keine Adresse ──► nichts (wie bisher) – die Personenliste zeigt diese Personen
```

- *Per Post* geht auch einer E-Mail-Adresse vor: Wer Papier will, bekommt Papier.
- Ein **Kind** mit einer erziehungsberechtigten Person bekommt seine Post weiter über sie (sie bekommt einen Brief, wenn *sie* per
  Post ist). Eine erwachsene Person per Post ohne erziehungsberechtigte Person bekommt die Mails „an die Person“ selbst statt niemand.
  Eine Aussendung „an die Person und ihre erziehungsberechtigte Person“ macht für eine Person ohne E-Mail-Adresse, deren
  erziehungsberechtigte Person sie bekommt, keinen zusätzlichen Brief.
- Der **Newsletter** ist nie ein Brief: Man trägt sich mit einer E-Mail-Adresse ein und mit dem Link darin aus.
- Organisationen im [Adressbuch](organisations.md) haben denselben Schalter (*Rechnungen per Post*); eine ohne E-Mail-Adresse
  bekommt immer Briefe.

## 2. Zu drucken

*Kommunikation → Zu drucken* listet die Briefe, die auf den Druck warten, die ältesten zuerst, mit Empfänger:in und der
Anschrift, mit der sie gedruckt werden, Betreff, Art (Rechnung, Aussendung, Automation …) und der Zahl der Beilagen. Die Zahl
der wartenden Briefe steht neben dem Menüpunkt.

| Aktion | Was sie tut |
|---|---|
| **Alle drucken** | ein PDF aller wartenden Briefe – höchstens **40**, mehr in Teilen (*Teil* 1–40, 41–80 …; vor 0.39.1: 200); *Danach als gedruckt markieren* (vorbelegt, nur mit Recht zum Bearbeiten) nimmt sie aus der Liste |
| **Briefe als PDF** (gewählte Zeilen) | dasselbe für die gewählten Briefe |
| **PDF** (eine Zeile) | ein Brief, markiert nichts – z. B. um ihn vorher anzusehen |
| **Als gedruckt markieren** | ohne PDF, z. B. nach dem Druck aus einem anderen Download |
| **Zurück zu „Zu drucken“** | ein gedruckter Brief wird noch einmal gedruckt (Papierstau, falscher Drucker) |
| **Adressetiketten** | Etiketten mit den Anschriften der wartenden oder der gewählten Briefe (Abschnitt 4) |

Der Filter *Status* zeigt *Zu drucken* (vorbelegt), *Gedruckt*, *Zurückgehalten* (Briefe einer Aussendung, die noch nicht
gesendet ist) und *Abgebrochen* (eine abgebrochene Aussendung bricht auch ihre noch nicht gedruckten Briefe ab). Im **Mail-Protokoll** (*Kommunikation → Mail-Protokoll*) hat ein Brief die Adresse *per Post*
und den Status *Zu drucken* oder *Gedruckt*; der Filter *Weg* trennt E-Mails und Briefe. Die Warteschlange, die Mails sendet,
rührt keinen Brief an.

**Die Anschrift gilt beim Drucken:** Ein Brief zeigt die Anschrift, die die Person oder Organisation im Moment des Drucks hat –
eine Anschrift, die nach dem Entstehen des Briefs korrigiert wurde, steht also darauf. Ein Brief an jemanden **ohne Anschrift**
ist rot markiert, fehlt im PDF (mit einer Meldung, wie viele) und bleibt im Stapel, bis eine Anschrift eingetragen ist.

## 3. Das PDF

Jeder Brief beginnt auf einer neuen Seite; seine Rechnungen (eine Rechnung, eine Mahnung mit der Rechnung der Mahngebühr, eine
Zahlungsbestätigung mit der bezahlten Rechnung) folgen auf eigenen Seiten, genau so, wie ihr PDF aussieht. Vorsicht beim
beidseitigen Druck: Ein Brief kann eine ungerade Seitenzahl haben.

```text
┌──────────────────────────────────────────────── A4 ─┐
│                                   Name des Vereins  │  Briefkopf: Name, Anschrift, E-Mail,
│                                   Vereinshaus       │  Website (Rechnungseinstellungen)
│                                   Flussweg 2        │
│  20 mm                                              │
│ ├──┤┌ Fenster: 85 × 45 mm, 45 mm von oben ──────┐   │
│     │ Verein · Vereinshaus, Flussweg 2, Hügeldorf│ Datum 01.03.2027
│     │                                            │   │  ◄ Informationsblock, 125 mm von links
│     │ Kim Krause                                 │   │
│     │ Gartenweg 4                                │   │
│     │ 1234 Hügeldorf                             │   │
│ ─   └────────────────────────────────────────────┘   │  ◄ Falzmarke 105 mm
│     Rechnung R17                (Betreff)            │
│     Guten Tag Kim Krause,                            │
│     … der Text der Mail …                            │
│ -   Beilagen: Rechnung-R17.pdf                       │  ◄ Lochmarke 148,5 mm
│ ─                                                    │  ◄ Falzmarke 210 mm
│                 Fußzeile (Impressum)                 │
└──────────────────────────────────────────────────────┘
```

- **Anschriftfeld** für Fensterkuverts nach DIN 5008 Form B und ÖNORM A 1080 (DL, C5/6, C4 mit Fenster links): 20 mm vom
  linken Rand, 45 mm von oben, 85 × 45 mm; im oberen Teil die Rücksendeangabe klein gedruckt, darunter die Empfänger:in. Für
  ein DL-Kuvert an den Falzmarken (105 und 210 mm) falten.
- **Empfänger:in:** der volle Name, Straße, Postleitzahl und Ort. Ein Land steht in Großbuchstaben in der letzten Zeile, wenn
  es nicht das Land des Vereins ist (aus der IBAN des Vereins, *Rechnungseinstellungen*); ohne IBAN wird kein Land gedruckt.
  Eine Organisation: ihr Name, *z. H.* die Ansprechperson, die Zeilen der Anschrift wie eingetragen.
- **Betreff und Text:** Betreff und Text der Mail, wie sie entstanden ist, mit denselben Platzhaltern (Anrede, Rechnungsbetrag,
  IBAN, Referenz …). Links werden ausgeschrieben, z. B. *das Portal (https://…/portal)*; ein Brief enthält nie einen
  persönlichen Login-Link – wer sich anmelden will, nimmt die Login-Seite. Bilder von anderswo fehlen.
- **Beilagen:** unter dem Text aufgezählt. Rechnungen werden hinter dem Brief gedruckt; andere Anhänge einer Vorlage oder
  Aussendung (ein PDF der Veranstaltung, eine Datei) werden nur genannt – drucken Sie sie selbst.
- **Datum:** der Tag, an dem der Brief entstand (bei einer Aussendung: der Tag, an dem sie vorbereitet wurde).

## 4. Adressetiketten

*Adressetiketten* – in der Personenliste (gewählte Zeilen), auf der Seite einer Gruppe (ihre Mitglieder mit Untergruppen) und
unter *Zu drucken* – machen ein PDF aus A4-Etikettenbögen:

| Bogen | Etikett | Je Bogen | z. B. |
|---|---|---|---|
| 3 × 8 | 70 × 37 mm | 24 | Avery Zweckform 3474 |
| 3 × 7 | 70 × 42,3 mm | 21 | Avery Zweckform 3652 |
| 2 × 8 | 105 × 37 mm | 16 | Avery Zweckform 3484 |
| 2 × 7 | 105 × 42,3 mm | 14 | Avery Zweckform 3653 |

Alle vier sind Bögen **ohne Rand** (die Etiketten gehen bis an den Papierrand). *Beginnen bei Etikett* setzt einen
angebrauchten Bogen fort: zeilenweise von links oben gezählt, z. B. 5 auf einem 3 × 8-Bogen = zweite Reihe, Mitte.

```text
3 × 8, beginnen bei Etikett 5:   ┌───────┬───────┬───────┐
                                 │ weg   │ weg   │ weg   │
                                 ├───────┼───────┼───────┤
                                 │ weg   │ Kim   │ Lou   │
                                 ├───────┼───────┼───────┤
                                 │ Pat   │ …     │       │
```

Personen ohne Anschrift fehlen; eine Meldung sagt, wie viele. Jedes Etiketten-PDF steht im Protokoll (Kategorie *Personen und
Mitgliedschaften*, Zahl der Etiketten, nicht die Namen). Drucken Sie den ersten Bogen auf Normalpapier zur Probe: Drucker
verschieben um ein bis zwei Millimeter.

## 5. Beispiel

Ein Kleingartenverein (erfundene Zahlen) hat 184 Mitglieder, 120 davon ohne E-Mail. Nach dem Import (Spalte `postal_mail`
leer: Kasmin schlägt für die 120 ohne Adresse *per Post* vor) startet die Kassierin am 15. Jänner den Jahreslauf der
Mitgliedsbeiträge:

| | Mitglieder | Was passiert |
|---|---|---|
| mit E-Mail-Adresse | 64 | 64 Mails mit der Rechnung als PDF |
| per Post | 120 | 120 Briefe unter *Zu drucken* |

*Zu drucken → Alle drucken* fragt nach dem Teil: Höchstens **40 Briefe** kommen in ein PDF (seit 0.39.1; vorher 200). Die
120 Briefe sind also drei PDFs mit je 80 Seiten (Brief + Rechnung): *1–40* mit *Danach als gedruckt markieren*, dann noch
einmal *Alle drucken* – jetzt sind *1–40* die nächsten 40 wartenden –, und ein drittes Mal. Gedruckt, gefaltet, in
DL-Fensterkuverts; die Liste ist leer. Warum 40: DomPDF arbeitet im Speicher und in der Zeit einer Anfrage – 200 Briefe mit
Rechnung brauchten auf einem schnellen Rechner 70 s und 140 MB, mehr als ein Webhoster erlaubt (oft 30 s und 128 MB), 40
etwa 8 s. Eine Auswahl von mehr als 40 Briefen wird mit einem Hinweis abgelehnt. **Adressetiketten** sind leicht: bis zu
**200** in einem PDF; die Etiketten einer großen Gruppe gibt es in Teilen zu 200, die der wartenden Briefe in den Teilen der
Briefe, damit sie zu den Briefen des Teils passen.)

Vier Wochen später legt die Automation *Zahlungserinnerungen* die Mahnungen der 9
Mitglieder per Post, die noch nicht gezahlt haben, unter *Zu drucken* – die Zahl im Menü zeigt 9.

Für die Generalversammlung macht der Vorstand eine Aussendung an die Gruppe *Mitglieder*: 64 Mails und 120 Briefe (mit der
Aussendung zurückgehalten, bis sie gesendet wird). Statt Fensterkuverts druckt die Schriftführung *Adressetiketten* (3 × 8) für
die 120 Briefe: fünf Bögen.

## 6. REST-API und MCP

| Was | REST | MCP | Berechtigung |
|---|---|---|---|
| per Post bei einer Person | `postal_mail` in `GET /people/{id}`, `POST /people`, `PATCH /people/{id}` | `get_person`, `create_person`, `update_person` | `people:read` / `people:write` |
| die Briefe | `GET /letters` (`status` = `print` (Vorgabe), `printed`, `held`, `all`; `meta.waiting`) | `list_letters` | `mail:read` oder `finance:read` (MCP ebenso seit 0.39.1) |
| das PDF | `GET /letters/pdf` (`ids`, Vorgabe: alle wartenden; höchstens 40, `part` = 1, 2 … für mehr; Kopfzeilen `X-Letters-Total`, `X-Letters-Parts`; markiert nichts) | – (eine Datei) | `mail:read` oder `finance:read` |
| als gedruckt markieren / zurücklegen | `POST /letters/printed` (`ids`, `printed` true/false) | `mark_letters_printed` | `mail:write` oder `finance:write` (MCP ebenso seit 0.39.1) |
| Adressetiketten | `GET /labels` (`people` = öffentliche IDs, oder `group` = Nummer, oder `letters` = true; `layout` = `3x8`, `3x7`, `2x8`, `2x7`; `start`; höchstens 200 – mit `letters` die Teile der Briefe, 40 –, `part` für mehr); Kopfzeilen `X-Labels-Missing`, `X-Labels-Total`, `X-Labels-Parts` | – (eine Datei) | `people:read` (Briefe zusätzlich `mail:read` oder `finance:read`) |

Das Mail-Protokoll (`GET /outgoing-mails`) listet Briefe mit dem Status `print` oder `printed`.

## 7. Grenzen

- Kasmin verschickt Briefe nicht selbst (kein Druckdienst) – er macht das PDF.
- Nur Rechnungen werden hinter einem Brief gedruckt; andere Anhänge werden genannt und getrennt gedruckt.
- Ein Etikett je Person: Zwei Mitglieder an derselben Anschrift bekommen zwei Etiketten.
- Mails, die Kasmin ohne Vorlage schickt – Benachrichtigungen für die Verwaltung, Login-Links und -Codes, die Bestätigung eines
  öffentlichen Formulars, Mails zu Auslagen –, sind nie Briefe: Sie brauchen ein Postfach.
