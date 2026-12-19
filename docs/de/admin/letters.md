# Briefe für Personen ohne E-Mail

**Wählbar, standardmäßig aus.** Einschalten unter *Administration → Globale Einstellungen → Briefe per Post verwenden*. Solange es aus
ist, schreibt Kasmin nur E-Mails, und nichts von dieser Seite ist da: nicht *Zu drucken*, keine Adressetiketten, kein *per Post* bei
Personen, Organisationen, Aussendungen und im Import, keine Briefvorlagen. REST und MCP antworten für den Druckstapel und die Etiketten
mit `409` und lehnen `postal_mail` und `by_post` ab.

| Ohne Briefe hat jemand keine E-Mail-Adresse | Was Kasmin sagt |
|---|---|
| eine Person | *nicht erreichbar: keine E-Mail-Adresse* auf ihrer Seite; die Personenliste filtert *Erreichbar* |
| eine Aussendung | ausgeschlossen mit dem Grund *keine E-Mail-Adresse*, schon in der Vorschau vor dem Senden |
| eine Rechnung | Liste und Seite der Rechnung nennen es; *Ausstellen und senden* sagt, wen sie nicht erreicht hat – das PDF lässt sich drucken |
| eine Zahlungserinnerung | sie wird nicht gesendet und zählt nicht als gesendet: Mit einer Adresse folgt sie |

Ausschalten geht, sobald kein Brief mehr wartet (*Zu drucken*, vorbereitete Aussendungen). Die Frage davor nennt, wie viele Personen
Briefe bekommen und wie viele davon keine E-Mail-Adresse haben. Die Kennzeichen bleiben gespeichert und gelten wieder, wenn Briefe
eingeschaltet werden.

Nicht jedes Mitglied hat eine E-Mail-Adresse. In einem Kleingartenverein bekommen vielleicht zwei von drei Mitgliedern die
Vorschreibung, die Einladung zur Generalversammlung und die Vereinsnachrichten per Post; in einem Verein älterer Reiter:innen
ist es ähnlich. Kasmin lässt sie nicht aus: Eine Person mit **per Post** bekommt alles, was Kasmin ihr mailen würde, **als
Brief** – Rechnungen, Mahnungen, Einladungen, Aussendungen und die Mails von Automationen. Die Briefe warten auf einer Seite,
*Kommunikation → Zu drucken*, und werden gemeinsam als **ein PDF fürs Fensterkuvert** gedruckt. **Adressetiketten** für eine
Auswahl von Personen, eine Gruppe oder die Briefe ergänzen das. Ein PDF mit **mehr als 40
Briefen** entsteht **im Hintergrund** und kommt als eine Datei (Abschnitt 2a). Das **Aussehen der Briefe** ist eine Vorlage
(*Finanzen → Einstellungen → Vorlagen*): Adresse links oder rechts, Briefkopf, Falzmarken, Schrift und Ränder – siehe
[Vorlagen für Rechnungen und Briefe](templates.md).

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

**Aussendungen** gehen weiter: Eine Person ohne E-Mail-Adresse bekommt dort ebenfalls einen Brief, wenn sie eine
vollständige Postanschrift hat (Straße, Postleitzahl, Ort); ohne sie entfällt sie mit dem Grund *keine Adresse*. Eine
Aussendung kann auch nur per Post gehen – dann bekommen alle mit vollständiger Postanschrift einen Brief – oder nur per E-Mail
([Mail → Aussendungen](mail.md#aussendungen)).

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
| **Alle drucken** | ein PDF aller wartenden Briefe – bis **40** sofort, mehr **im Hintergrund** in einer Datei (Abschnitt 2a); bis 40: *Danach als gedruckt markieren* (vorbelegt, nur mit Recht zum Bearbeiten) nimmt sie aus der Liste; mehr als 40: der Knopf **Als gedruckt markieren** neben dem Download |
| **Briefe als PDF** (gewählte Zeilen) | dasselbe für die gewählten Briefe (*Danach als gedruckt markieren* nur bis 40; mehr: der Knopf neben dem Download) |
| **PDF** (eine Zeile) | ein Brief, markiert nichts – z. B. um ihn vorher anzusehen |
| **Als gedruckt markieren** | ohne PDF, z. B. nach dem Druck aus einem anderen Download |
| **Zurück zu „Zu drucken“** | ein gedruckter Brief wird noch einmal gedruckt (Papierstau, falscher Drucker) |
| **Adressetiketten** | Etiketten mit den Anschriften der wartenden oder der gewählten Briefe (Abschnitt 4); bei mehr als 40 Briefen ebenfalls im Hintergrund |

Der Filter *Status* zeigt *Zu drucken* (vorbelegt), *Gedruckt*, *Zurückgehalten* (Briefe einer Aussendung, die noch nicht
gesendet ist) und *Abgebrochen* (eine abgebrochene Aussendung bricht auch ihre noch nicht gedruckten Briefe ab). Im **Mail-Protokoll** (*Kommunikation → Mail-Protokoll*) hat ein Brief die Adresse *per Post*
und den Status *Zu drucken* oder *Gedruckt*; der Filter *Weg* trennt E-Mails und Briefe. Die Warteschlange, die Mails sendet,
rührt keinen Brief an.

**Die Anschrift gilt beim Drucken:** Ein Brief zeigt die Anschrift, die die Person oder Organisation im Moment des Drucks hat –
eine Anschrift, die nach dem Entstehen des Briefs korrigiert wurde, steht also darauf. Ein Brief an jemanden **ohne Anschrift**
ist rot markiert, fehlt im PDF (mit einer Meldung, wie viele) und bleibt im Stapel, bis eine Anschrift eingetragen ist.

## 2a. Mehr als 40 Briefe im Hintergrund

DomPDF erzeugt ein PDF im Speicher und in der Zeit **einer Anfrage**. 40 Briefe mit ihren Rechnungen brauchen etwa 8 Sekunden
und 40 MB; 200 brauchten 70 Sekunden und 140 MB – mehr, als ein Webhoster erlaubt (oft 30 Sekunden und 128 MB, siehe
[Hosting](hosting.md)). Deshalb wird eine Auswahl von **mehr als 40 Briefen** nicht mehr abgelehnt oder in Teile zerlegt:
Kasmin erstellt sie **im Hintergrund** in **Blöcken zu 40 Briefen**, jeden Block als eigenes PDF, und **fügt** sie am Ende zu
**einer Datei** zusammen. Bis 40 Briefe kommen wie bisher sofort.

```text
Alle drucken (120 Briefe)
  │
  ├─ der Klick: Block 1 (Briefe 1–40), ~8 s ──► „PDF wird erstellt … (Block 2 von 3)“
  │
  ├─ wer zuerst kommt, macht die nächsten Blöcke, immer mit den Rechten dessen, der gestartet hat:
  │     die Seite „Zu drucken“ (sie fragt selbst alle 5 Sekunden nach, solange sie offen ist)
  │     der Cronjob (jeder Lauf, höchstens 20 Sekunden)
  │     die API (POST /letters/jobs/{number}/continue)
  │
  ├─ Block 2 (41–80), Block 3 (81–120)
  ├─ zusammenfügen: eine Datei, 120 Briefe mit ihren Rechnungen
  │
  └─ fertig ──► „Zu drucken“ zeigt Herunterladen und Als gedruckt markieren · die Glocke oben zeigt „Briefe-PDF fertig: 120 Briefe – herunterladen“
                │
                └─ gedruckt? ──► Als gedruckt markieren (Klick dessen, der gedruckt hat, mit Rückfrage) ──► die 120 Briefe verlassen die Liste
```

**Was Sie sehen:** Nach dem Klick meldet Kasmin *Das PDF mit 120 Briefen wird im Hintergrund erstellt (3 Blöcke)*. Über der
Liste zeigt der Abschnitt **PDFs im Hintergrund** *PDF wird erstellt … (Block 2 von 3)*; solange ein PDF entsteht, fragt die
Seite alle 5 Sekunden selbst nach (kein Neuladen nötig) und macht dabei den nächsten Block. Ist es fertig, steht dort *Fertig:
120 Briefe. Die Datei wird am 02.03.2027 10:15 gelöscht.* mit den Knöpfen **Herunterladen** und **Als gedruckt markieren**.

**Die Glocke:** Rechts oben neben Ihrem Bild zeigt die **Glocke** die Benachrichtigungen nur für Sie, mit der Zahl der neuen.
Ist ein PDF fertig, das Sie gestartet haben – oder konnte es nicht erstellt werden –, finden Sie es dort mit dem Link zum
Herunterladen, auf jeder Seite der Verwaltung. Die Glocke fragt nur alle 15 Sekunden beim Server nach, solange eines Ihrer PDFs
entsteht; sonst wird sie mit jeder Seite gelesen. Es geht keine Mail hinaus. Dieselben Meldungen stehen unter
*Benachrichtigungen* im Benutzermenü. (Wurde das PDF schon im Klick fertig, laden Sie es sofort herunter und bekommen keine
Meldung.)

**Als gedruckt markieren:** Die Briefe eines PDFs aus dem Hintergrund werden **nie von selbst markiert** – weder
beim Fertigwerden noch beim Herunterladen. Nach dem Druck klicken Sie neben dem Download auf **Als gedruckt markieren**; Kasmin
fragt noch einmal nach (*Die 120 Briefe dieser Datei als gedruckt markieren?*) und markiert sie dann. Danach steht dort *Am
01.03.2027 10:20 als gedruckt markiert.*, und der Knopf ist weg.

- **Genau die Briefe der Datei** werden markiert: Ein Brief, der nach dem Start des PDFs zu *Zu drucken* dazugekommen ist, ist
  nicht in der Datei und bleibt in der Liste; ein Brief der Datei, den inzwischen jemand markiert oder gelöscht hat, bleibt, wie
  er ist.
- **Einmal je Datei:** Ein zweiter Klick – Doppelklick, zweite Person, zweiter Tab – markiert nichts (*wurden schon am …
  markiert*), auch wenn inzwischen ein Brief nach *Zu drucken* zurückgelegt wurde (Papierstau): Zurückgelegt bleibt
  zurückgelegt.
- **Wer klickt,** markiert: Die Briefe gelten als von dieser Person gedruckt (bei jedem Brief gespeichert; das Audit-Protokoll nennt sie). Sie braucht das
  Recht, Briefe zu markieren (*Aussendungen* oder *Finanzen*: bearbeiten), und muss jeden Brief der Datei sehen dürfen (wie
  beim Herunterladen).
- **Warum ein Knopf:** Der Download ist ein einfacher Link, und einen Link kann eine fremde Seite oder Mail im Browser einer
  angemeldeten Person öffnen, ohne dass sie es merkt – Briefe würden ungedruckt die Liste verlassen. Ein Knopf ist ein Formular der Seite
  (POST mit ihrem Sicherheitsschlüssel), das eine andere Seite nicht absenden kann. Die Option *Danach als gedruckt markieren*
  gibt es deshalb nur bis 40 Briefe (das PDF des Klicks, ebenfalls ein Formular der Seite); bei mehr sagt der Dialog, dass der
  Knopf sie markiert.
- Adressetiketten markieren nichts. Über die API: `POST /letters/jobs/{number}/printed` (Abschnitt 6).

**Ein PDF je Auswahl:** Während ein PDF derselben Briefe entsteht, bekommt ein zweiter Klick – Doppelklick, zweiter Tab, zweite
Person – das **laufende**, kein zweites; die zweite Person bekommt die Meldung an der Glocke ebenfalls. Niemandes Wahl markiert
Briefe für die anderen: Markiert wird nur mit *Als gedruckt markieren*, von der Person, die klickt. Die Datenbank stellt das
sicher, auch wenn zwei Klicks im selben Moment ankommen. Eine andere Auswahl ist ein anderes PDF.

**Rechte:** Jeder Block entsteht mit den Rechten **dessen, der das PDF gestartet hat** – auch wenn der Cronjob oder die Seite
einer Kollegin ihn macht. Wer nur *Finanzen* hat, bekommt nur die Briefe zu Rechnungen und an Organisationen (wie auf der
Seite). Hat die Person das Recht auf die Briefe verloren (Rolle entzogen, Anmeldung gesperrt), endet das PDF: *konnte nicht
erstellt werden* – ebenso, wenn sie nur noch einen Teil davon sehen darf (*Aussendungen* entzogen, *Finanzen* behalten): Der
Datei fehlen nie stillschweigend Briefe. Die Datei gibt es nur über Kasmin und nur für Personen, die **jeden Brief** darin sehen
dürfen – die Kassierin kann kein PDF mit den Briefen einer Aussendung herunterladen, auch nicht, nachdem diese Briefe gelöscht
wurden (sie stehen noch in der Datei).

**Wo die Datei liegt und wie lange:** im **privaten Speicher** von Kasmin (`storage/app/private/print-jobs/`), der aus dem
Internet nicht erreichbar ist. Die Blöcke werden gelöscht, sobald sie zusammengefügt sind; die Datei **24 Stunden** nach dem
Fertigwerden (sie enthält Namen, Anschriften und Rechnungen; Briefe werden am selben Tag gedruckt). Danach steht dort *Die Datei
wurde nach einem Tag gelöscht – starten Sie das PDF neu*; nach 30 Tagen vergisst die Liste das PDF. Wird eine Person
**anonymisiert**, enden die PDFs mit Briefen an sie sofort: Eine fertige Datei wird gelöscht, ein PDF, das gerade entsteht,
schlägt fehl. Der Cronjob löscht außerdem Dateien, die zu keinem laufenden oder fertigen PDF gehören.

**Noch nicht markiert, wenn die Datei gelöscht wird:** Ein Briefe-PDF, dessen Briefe noch nicht mit *Als gedruckt
markieren* markiert wurden, behält seine Zeile unter *Zu drucken* auch nach dem Löschen der Datei – ohne *Herunterladen*, mit dem
Knopf und dem Hinweis *Die Datei wurde gelöscht … Haben Sie sie gedruckt, markieren Sie ihre 120 Briefe als gedruckt; sonst
starten Sie das PDF neu*. Jemand lädt das PDF am Nachmittag herunter, druckt es am nächsten Morgen und vergisst den Knopf: Die
Briefe lassen sich weiterhin über die Zeile markieren, genau die der Datei, wie vorher. Die Zeile verschwindet, sobald der Knopf
gedrückt wurde, sobald kein Brief der Datei mehr wartet (inzwischen alle in der Liste markiert oder gelöscht) oder nach 30 Tagen
mit den anderen PDFs. Etiketten markieren nichts; ihre Zeile geht mit der Datei. Die API sagt dasselbe: `file_available` (die
Datei lässt sich herunterladen) und `awaits_marking` (die Briefe warten noch auf den Knopf) im Stand des Auftrags (Abschnitt 6).

```text
  fertig ── 24 h ──► Datei gelöscht ─────────────────────── 30 Tage ──► Zeile weg
     │                     │
     │ Herunterladen       │ kein Herunterladen
     │ Als gedruckt        │ Als gedruckt markieren  (bis gedrückt oder kein Brief der Datei mehr wartet)
     │ markieren           │
```

**Wenn es scheitert:** Ein Block, den der Server dreimal ohne Ende abbricht (seine Zeit- oder Speichergrenze), beendet das PDF
als *fehlgeschlagen*, seine Dateien werden gelöscht – die Briefe bleiben in der Liste, starten Sie es neu (vielleicht mit
weniger Briefen). Der Cronjob nimmt einen solchen Block nach höchstens 10 Minuten wieder auf (die Sperre eines Blocks). Das Zusammenfügen prüft jeden Block: Fehlt einer (der Server
brach mittendrin ab) oder ist er kaputt, oder ist der Speicherplatz voll, endet das PDF als *fehlgeschlagen* – nie eine Datei,
der Briefe fehlen oder die sich nicht öffnen lässt.

**Wie lange es dauert** (gemessen mit 128 MB und 30 Sekunden, Briefe mit Rechnung, etwa 8 Sekunden je Block zu 40):

| | 120 Briefe (3 Blöcke) | 400 Briefe (10 Blöcke) |
|---|---|---|
| Seite *Zu drucken* offen | etwa 30 Sekunden | etwa 2 Minuten |
| Seite zu, Cronjob jede **Minute** | etwa 1–2 Minuten | etwa 5 Minuten |
| Seite zu, Cronjob alle **5 Minuten** | etwa 5–10 Minuten | etwa 20–25 Minuten |

Eine Anfrage oder ein Lauf des Cronjobs arbeitet höchstens 20 Sekunden und macht einen weiteren Block nur, wenn er noch
hineinpasst (und der Speicher reicht): auf dem Testserver etwa zwei Blöcke je Lauf, auf einem schnellen mehr. Das
Zusammenfügen dauert einen Augenblick.

**Adressetiketten** von mehr als 40 Briefen entstehen genauso, als eine Datei. Etiketten sind leicht (200 in etwa einer
Sekunde): Ein Block sind **ganze Bögen** mit höchstens 200 Etiketten (bei 3 × 8: 192), der erste ab dem Start-Etikett, damit
jeder Bogen der Datei voll ist außer dem letzten; Briefe ohne Anschrift fallen gleich heraus. Die Etiketten von 120 Briefen
sind meist schon im Klick fertig.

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

**Ein Etikett je Anschrift**: Beim Erstellen von Etiketten für Personen (Personenliste, Gruppe; REST
`GET /labels` und MCP `download_labels` mit `merge`) *Adressetiketten zusammenführen – eines je Anschrift* anhaken. Personen mit
derselben Anschrift (Straße, Postleitzahl, Ort, Land, ohne Groß-/Kleinschreibung verglichen) teilen sich **ein Etikett mit allen
Namen**; ein **Kind** mit erziehungsberechtigter Person bekommt kein eigenes – es geht an seine **erziehungsberechtigte
Person**, einmal, auch wenn diese ebenfalls gewählt ist. Das Fragezeichen neben dem Schalter öffnet diesen Abschnitt. Etiketten
von Briefen bleiben eines je Brief (jeder Brief braucht sein Kuvert).

```text
Gewählt: Kim Krause (Gartenweg 4), Alex Esche und Sam Esche (beide Hauptstraße 1), Cleo Esche (8, erziehungsberechtigt: Alex)

ohne Zusammenführen:  Kim Krause │ Alex Esche │ Sam Esche     (Cleo: keine eigene Anschrift – fehlt)
zusammengeführt:      Kim Krause │ Alex Esche und Sam Esche   (Cleos Etikett ist das von Alex)
```

## 5. Beispiel

Ein Kleingartenverein (erfundene Zahlen) hat 184 Mitglieder, 120 davon ohne E-Mail. Nach dem Import (Spalte `postal_mail`
leer: Kasmin schlägt für die 120 ohne Adresse *per Post* vor) startet die Kassierin am 15. Jänner den Jahreslauf der
Mitgliedsbeiträge:

| | Mitglieder | Was passiert |
|---|---|---|
| mit E-Mail-Adresse | 64 | 64 Mails mit der Rechnung als PDF |
| per Post | 120 | 120 Briefe unter *Zu drucken* |

*Zu drucken → Alle drucken*: mehr als 40 Briefe, also entsteht das PDF im Hintergrund – 3 Blöcke zu 40 (Abschnitt 2a). Die
Kassierin lässt die Seite offen; nach etwa einer halben Minute steht dort *Fertig: 120 Briefe*, und sie lädt **ein PDF mit 240
Seiten** (Brief + Rechnung) herunter. Gedruckt, gefaltet, in DL-Fensterkuverts; dann klickt sie neben dem Download auf **Als
gedruckt markieren** – die 120 Briefe verlassen die Liste. (Zwei Briefe, die inzwischen dazugekommen sind, etwa Mahnungen einer
Automation, bleiben: Sie sind nicht in der Datei.) Hätte sie die Seite nach dem Klick geschlossen, hätte
der Cronjob (alle 5 Minuten) weitergemacht, und die Glocke hätte es ihr nach etwa 10 Minuten gemeldet. (Warum 40: DomPDF
arbeitet im Speicher und in der Zeit einer Anfrage – 200 Briefe mit Rechnung
brauchten auf einem schnellen Rechner 70 s und 140 MB, mehr als ein Webhoster erlaubt; 40 etwa 8 s.) **Adressetiketten** sind
leicht: bis zu **200** in einem PDF; die Etiketten einer großen Gruppe gibt es in Teilen zu 200.

Vier Wochen später legt die Automation *Zahlungserinnerungen* die Mahnungen der 9
Mitglieder per Post, die noch nicht gezahlt haben, unter *Zu drucken* – die Zahl im Menü zeigt 9.

Für die Generalversammlung macht der Vorstand eine Aussendung an die Gruppe *Mitglieder*: 64 Mails und 120 Briefe (mit der
Aussendung zurückgehalten, bis sie gesendet wird). Statt Fensterkuverts druckt die Schriftführung *Adressetiketten* (3 × 8) für
die 120 Briefe: fünf Bögen.

## 6. REST-API und MCP

| Was | REST | MCP | Berechtigung |
|---|---|---|---|
| per Post bei einer Person | `postal_mail` in `GET /people/{id}`, `POST /people`, `PATCH /people/{id}` | `get_person`, `create_person`, `update_person` | `people:read` / `people:write` |
| die Briefe | `GET /letters` (`status` = `print` (Vorgabe), `printed`, `held`, `all`; `meta.waiting`) | `list_letters` | `mail:read` oder `finance:read` |
| das PDF | `GET /letters/pdf` (`ids`, Vorgabe: alle wartenden; höchstens 40, `part` = 1, 2 … für mehr; Kopfzeilen `X-Letters-Total`, `X-Letters-Parts`; markiert nichts) | `download_letters_part` (die Datei höchstens 8 MB) | `mail:read` oder `finance:read` |
| das PDF im Hintergrund, eine Datei | `POST /letters/jobs` (`kind` = `letters` oder `labels`, `ids`, `layout`, `start`; `201` fertig, `202` läuft), `GET /letters/jobs/{number}`, `POST /letters/jobs/{number}/continue`, `GET /letters/jobs/{number}/download` (`409` nicht fertig, `410` gelöscht); keiner davon markiert; `printed_ids` sind die Briefe in der Datei, `marked_at`, wann sie markiert wurden | `start_letters_pdf`, `get_letters_pdf`, `continue_letters_pdf`, `download_letters_pdf` (eingebettete Ressource, höchstens 8 MB; das PDF geht dann an den Anbieter des KI-Assistenten) | `mail:read` oder `finance:read` (Etiketten zusätzlich `people:read`) |
| die Briefe eines PDFs aus dem Hintergrund als gedruckt markieren | `POST /letters/jobs/{number}/printed`: genau die noch wartenden Briefe der Datei, einmal je Datei (erneut: `changed` 0, `already_marked` true); `409`, solange es entsteht oder wenn es fehlschlug, `422` bei Etiketten, `404`, wenn der Token nicht jeden Brief der Datei sieht | `mark_letters_pdf_printed` | `mail:write` oder `finance:write` |
| als gedruckt markieren / zurücklegen | `POST /letters/printed` (`ids`, `printed` true/false) | `mark_letters_printed` | `mail:write` oder `finance:write` |
| Adressetiketten | `GET /labels` (`people` = öffentliche IDs, oder `group` = Nummer, oder `letters` = true; `layout` = `3x8`, `3x7`, `2x8`, `2x7`; `start`; `merge` = ein Etikett je Anschrift (B3, Personen und Gruppen); höchstens 200 – mit `letters` die Teile der Briefe, 40 –, `part` für mehr); Kopfzeilen `X-Labels-Missing`, `X-Labels-Total`, `X-Labels-Parts` | `download_labels` (die Datei höchstens 8 MB) | `people:read` (Briefe zusätzlich `mail:read` oder `finance:read`) |

Das Mail-Protokoll (`GET /outgoing-mails`) listet Briefe mit dem Status `print` oder `printed`.

## 7. Grenzen

- Kasmin verschickt Briefe nicht selbst (kein Druckdienst) – er macht das PDF.
- Nur Rechnungen werden hinter einem Brief gedruckt; andere Anhänge werden genannt und getrennt gedruckt.
- Ein Etikett je Person: Zwei Mitglieder an derselben Anschrift bekommen zwei Etiketten.
- Ein PDF aus dem Hintergrund bleibt 24 Stunden; danach wird es bei Bedarf neu erstellt (sein Knopf *Als gedruckt markieren*
  bleibt, bis er gedrückt wurde). Es wird nicht gemailt: Man lädt es unter *Zu drucken*, über die Glocke oder über die API herunter.
- Mails, die Kasmin ohne Vorlage schickt – Benachrichtigungen für die Verwaltung, Login-Links und -Codes, die Bestätigung eines
  öffentlichen Formulars, Mails zu Auslagen –, sind nie Briefe: Sie brauchen ein Postfach.
