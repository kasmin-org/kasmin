# Vorlagen für Rechnungen und Briefe

Seit Paket 20 werden Rechnungen, Gutschriften, Zahlungserinnerungen und die Briefe auf *Zu drucken* mit **Vorlagen**
gedruckt, die Sie selbst gestalten: beliebig viele, jede mit einem Namen, aufgebaut aus **Blöcken** (Briefkopf, Adresse,
Text, Rechnungsposten, Zahlungscodes …), die Sie hinzufügen, löschen und verschieben. Eine **Live-Vorschau** zeigt beim
Bearbeiten das echte PDF. Nach dem Update ändert sich von selbst nichts: Die Rechnung und der Brief, die Kasmin bisher
gedruckt hat, sind die beiden **Standardvorlagen** und drucken genau wie vorher.

Wer es verwenden kann: *Buchhaltung → Einstellungen → Vorlagen*. Wer die Rechnungen ändern darf (*Finanzen: bearbeiten*,
z. B. *Finanzen*/Kassier) oder die Einstellungen (*Administration*), legt Vorlagen an, bearbeitet, dupliziert und löscht
sie; wer die Finanzen nur ansehen darf (*Rechnungsprüfung*), sieht sie und ihre Beispiel-PDFs an. Welche Vorlage was druckt,
steht in *Buchhaltung → Einstellungen → Rechnungen* (Abschnitt 8).

## 1. So funktioniert es

```text
Vorlage  = Seiteneinstellungen (Schrift, Ränder, Kopfzeile, Fußzeile, Falzmarken)
         + Blöcke von oben nach unten (jeder: eigene Einstellungen + Platz und Abstand)
         │
         ├─ gefüllt mit einer Rechnung ───► PDF der Rechnung (Download, Mail-Anhang, Portal, Anlage eines Briefs)
         ├─ gefüllt mit einem Brief ──────► Seite des Brief-PDFs („Zu drucken“)
         └─ gefüllt mit Beispieldaten ────► Vorschau im Editor, Beispiel-PDF, Vorschau über REST/MCP
```

- Eine Vorlage hat eine **Art**: *Rechnung* (auch Gutschriften und die Rechnung einer Zahlungserinnerung) oder *Brief*.
  Die Art entscheidet, welche Blöcke angeboten werden – die Rechnungsposten nur in Rechnungen, der Brieftext nur in Briefen.
- Das PDF erstellt DomPDF auf dem Server, wie bisher. Alles in einer Vorlage ist **Text oder eine Einstellung**, nie HTML
  oder Code: Platzhalter werden in einer Sandbox gefüllt, Bilder bettet Kasmin selbst ein (Abschnitt 6).
- Eine Sprache je Installation: Eine Vorlage hat einen Text. Die festen Wörter der Blöcke (*Rechnung*, *Fällig am*,
  *Summe* …) sind in der Sprache der Installation.

## 2. Eine Vorlage anlegen

*Neue Vorlage* fragt nach einem **Namen** und einer **Designvorlage** als Ausgangspunkt. Die Vorlage ist eine Kopie der
Designvorlage; danach lässt sich alles ändern. *Duplizieren* kopiert eine bestehende Vorlage.

| Designvorlage | Art | Was sie ist |
|---|---|---|
| Leere Rechnung / Leerer Brief | Rechnung / Brief | keine Blöcke, Standard-Seiteneinstellungen |
| Rechnung mit GiroCode (Standard) | Rechnung | die Rechnung, wie Kasmin sie vor Paket 20 gedruckt hat: Briefkopf rechts, Adresse, Titel, Rechnungsdaten, Posten, Zahlungshinweis mit EPC-QR-Code |
| Rechnung ohne QR-Code | Rechnung | dieselbe ohne QR-Code |
| QR-Rechnung Schweiz | Rechnung | Briefkopf links, Adresse im Fenster rechts, Posten und der Schweizer Zahlteil unten auf der letzten Seite (ohne Zahlungstext: den sagt der Zahlteil, und der Inhalt passt darüber) |
| Rechnung mit Zahlschein Österreich (vorgedruckt) | Rechnung | kompakt wie ein Brief – Briefkopf rechts, Adresse im Fenster links – und die Posten, ohne Zahlungstext (den sagt der Zahlschein); der Inhalt des Zahlscheins wird in vorgedruckte Zahlscheine gedruckt (Abschnitt 7) |
| Einfacher Brief | Brief | Briefkopf, Adresse und Datum im Text, Brieftext |
| Brief, Adresse links (Standard) | Brief | der Brief von *Zu drucken* vor Paket 20: Fenster links (DIN 5008 / ÖNORM A 1080), Briefkopf rechts, Falzmarken |
| Brief, Adresse rechts | Brief | Briefkopf oben, Adresse im Fenster rechts, Datum links |
| Brief, Adresse rechts mit Absender links | Brief | der Absenderblock links neben dem Adressfenster rechts |

## 3. Der Editor

Der Editor hat zwei Spalten (am Handy untereinander):

```text
┌─ links: das Formular ────────────────────┐ ┌─ rechts: Vorschau ───────────────────┐
│ Name                                      │ │ Beispiel: offene Rechnung ▾  CHF ▾   │
│ ▸ Seiteneinstellungen                     │ │ Hinweise: IBAN fehlt, Warnungen …    │
│ Blöcke                                    │ │ ┌──────────────────────────────────┐ │
│  1. Briefkopf (Organisation)    ↑ ↓ ⧉ 🗑 │ │ │      das echte PDF               │ │
│  2. Adresse                     ↑ ↓ ⧉ 🗑 │ │ │      (Beispieldaten)             │ │
│  3. Text: {{ invoice.title }} …           │ │ └──────────────────────────────────┘ │
│  + Block hinzufügen                       │ │ ▸ Platzhalter                        │
└───────────────────────────────────────────┘ └──────────────────────────────────────┘
```

- **Blöcke** sind in der Liste zugeklappt und zeigen ihre Art und den Anfang ihres Texts; ein Klick öffnet ihre
  Einstellungen. Die Pfeile verschieben einen Block nach oben oder unten, die Kopier-Schaltfläche dupliziert ihn, der
  Papierkorb löscht ihn. *Block hinzufügen* bietet die Blöcke der Art der Vorlage an.
- Die **Vorschau** ist das echte PDF, erstellt aus dem, was im Formular steht – auch vor dem Speichern – mit erfundenen
  Beispieldaten (eine offene, eine bezahlte Rechnung oder eine Gutschrift; Euro oder Franken). Sie wird **800 ms nach der
  letzten Änderung** neu erstellt; das dauert einige hundert Millisekunden. *Aktualisieren* erstellt sie sofort, *In
  neuem Tab öffnen* zeigt sie im PDF-Betrachter des Browsers (am Handy, dessen Browser oft kein PDF in einer Seite zeigt,
  ist das der Weg).
- **Hinweise** über der Vorschau sagen, was der Vorlage noch fehlt: *Fehlt* (z. B. keine IBAN für einen QR-Code, ein
  Platzhalter, den es nicht gibt), *Warnung* (österreichischer Zahlschein, zwei Zahlungscodes) und *Hinweis* (welche
  Referenz die Schweizer QR-Rechnung trägt).
- **Speichern** übernimmt die Änderungen. Ein Text mit einem Platzhalter, den es nicht gibt, lässt sich nicht speichern;
  das Feld sagt, welcher.
- *Beispiel-PDF* (in der Liste und im Editor) öffnet die gespeicherte Vorlage mit Beispieldaten.
- Tastatur: Jedes Feld, die Schaltflächen der Blöcke (verschieben, kopieren, löschen, öffnen) und die Bedienelemente der
  Vorschau sind mit der Tabulatortaste erreichbar; die Hinweise sind eine Liste für Screenreader, die Zahlschein-Warnung
  ist eine Meldung (Alert).

## 4. Seiteneinstellungen

| Einstellung | Standard | Bedeutung |
|---|---|---|
| Schriftart | DejaVu Sans | DejaVu Sans, Serif oder Sans Mono – sie haben die Zeichen aller europäischen Sprachen (ä, ł, ř, €) |
| Schriftgröße | 10 pt | der Text der Seite; Blöcke können eine eigene haben |
| Ränder | 22 / 20 / 28 / 20 mm (oben, rechts, unten, links) | der Platz für den Inhalt; Kopf- und Fußzeile stehen in den Rändern |
| Kopfzeile auf jeder Seite | aus | ein Text mit Platzhaltern der Organisation (z. B. `{{ organisation.name }}`) und/oder das Logo, im oberen Rand |
| Fußzeile auf jeder Seite | an, `{{ organisation.footer }}` | im unteren Rand: die rechtliche Fußzeile aus den Einstellungen der Organisation |
| Falz- und Lochmarken | an in den Brief-Designvorlagen | kurze Linien bei 105 und 210 mm (Falz) und 148,5 mm (Lochung), 5 mm vom linken Rand |

## 5. Blöcke

| Block | Einstellungen | Bemerkungen |
|---|---|---|
| Briefkopf (Organisation) | Logo, Breite des Logos, Farbe des Namens | Name, Adresse, E-Mail und Website aus den Einstellungen der Organisation |
| Text | Text mit Platzhaltern, Stil (normal, Überschrift, klein und grau), Größe, fett, kursiv, Farbe, leere Zeilen weglassen | der Text wird gedruckt, wie er geschrieben ist; Zeilenumbrüche bleiben |
| Bild | Logo der Organisation oder ein hochgeladenes Bild (PNG, JPEG, GIF, höchstens 1 MB), Breite | |
| Adresse | Platzierung: im Text, Fenster links, Fenster rechts, Fenster an eigener Position; Absenderzeile und ihr Text | leere Zeilen entfallen; das Fenster ist 85 × 45 mm, die Absenderzeile in seinen ersten 17,7 mm |
| Angaben | Zeilen aus Bezeichnung und Wert (mit Platzhaltern) | eine Zeile, deren Wert leer bleibt, entfällt – z. B. *Kundennummer* |
| Rechnungsdaten | – | Rechnungsdatum, Fälligkeit, stornierte Rechnung einer Gutschrift, Veranstaltung, UID-Nummer, Referenz |
| Rechnungsposten | – | die Zeilen mit Ermäßigungen, Summe, bereits bezahlt, offen; Rechnungen aus der Zeit, bevor Ermäßigungen eigene Zeilen waren, behalten ihr Aussehen |
| Zahlungshinweis | Bankverbindung, GiroCode daneben | der Text mit Betrag und Fälligkeit; auf einer bezahlten Rechnung der Stempel *Bezahlt*, auf einer Gutschrift ihr Text |
| GiroCode (EPC-QR-Code) | Größe, Text darunter | eigener Block, z. B. rechts oben |
| QR-Zahlteil Schweiz | Trennlinie (Schere, Strichlinie, keine) | Abschnitt 7 |
| Zahlschein Österreich | Lage des Zahlscheins, Verschiebung, Raster und Felder | Abschnitt 7 – nur für vorgedruckte Zahlscheine |
| Brieftext | Betreff, Liste der Anlagen | der Text der Aussendung, Einladung oder Mail einer Automation |
| Abstand, Linie, Seitenumbruch | Höhe; Stärke und Farbe; – | |

**Platz und Abstand** (in jedem Block, zugeklappt):

- **Breite in der Zeile** – *ganze Zeile*, *drei Viertel*, *zwei Drittel*, *Hälfte*, *ein Drittel*, *ein Viertel*.
  Aufeinanderfolgende Blöcke mit weniger als der ganzen Breite teilen sich **eine Zeile**, solange sie hineinpassen
  (z. B. ½ + ½, ⅔ + ⅓, ¼ + ¼ + ½); der nächste beginnt eine neue Zeile.
- **Ausrichtung** – links, Mitte, rechts (*wie der Block*: der Briefkopf ist rechtsbündig, alles andere linksbündig).
- **Abstand davor / danach** in Millimetern.
- **Position: fest auf der ersten Seite** – der Block steht bei *x / y* Millimetern vom Papierrand mit eigener Breite und
  nimmt im Text keinen Platz ein (wie Briefkopf und Datum des Standardbriefs). Beispiel: ein GiroCode rechts oben auf der
  ersten Seite = GiroCode-Block, fest, x 160 mm, y 20 mm, Breite 35 mm.

```text
Beispiel für Zeilen                   ┌──────────────────────────────┐
  Text ½  „Kundennr. 4711“            │ Kundennr. 4711   │ Datum …   │  ← eine Zeile (½ + ½)
  Angaben ½  Datum {{ document.date }}│ Rechnung R516                │  ← Überschrift, ganze Zeile
  Text  Überschrift                   │ ⅔ Posten         │ ⅓ QR-Code │  ← ⅔ + ⅓
  Rechnungsposten ⅔ + GiroCode ⅓      └──────────────────────────────┘
```

## 6. Platzhalter

Texte (Textblöcke, Angaben, Absenderzeile, Kopf- und Fußzeile) nehmen Platzhalter in doppelten geschwungenen Klammern,
dieselbe Schreibweise wie bei den Mailvorlagen. Die Liste steht auch unter der Vorschau.

| Platzhalter | Beispiel |
|---|---|
| `{{ organisation.name }}`, `.address`, `.address_line`, `.email`, `.website`, `.iban`, `.bic`, `.bank`, `.footer` | Sommerclub · Vereinshaus, Flussweg 2, 1234 Hügelstadt |
| `{{ recipient.name }}`, `{{ recipient.address }}` | Kim Krause · Gartenweg 4 / 1234 Hügelstadt |
| `{{ document.date }}` | 01.03.2027 (das Rechnungsdatum, das Datum des Briefs) |
| `{{ invoice.title }}`, `.number`, `.issued_on`, `.due_on` | Rechnung · R516 · 01.03.2027 · 15.03.2027 |
| `{{ invoice.total }}`, `.paid`, `.open`, `.currency` | 775,00 € · 100,00 € · 675,00 € · EUR |
| `{{ invoice.reference }}`, `.event`, `.for` | RF59R516 · Sommerlager 2027 · Anzahlung |
| `{{ invoice.overdue }}`, `{{ invoice.credit_note }}` | für Bedingungen |
| `{{ letter.subject }}` | Einladung zur Generalversammlung |

Beispiele:

```text
{{ invoice.title }} {{ invoice.number }}
{% if invoice.overdue %}Diese Rechnung ist überfällig – bitte überweisen Sie {{ invoice.open }} noch heute.{% endif %}
{% if invoice.credit_note %}{% else %}Bitte überweisen Sie {{ invoice.open }} bis {{ invoice.due_on }}.{% endif %}
Kundennr. 4711 · {{ organisation.website }}
```

- **Leere Zeilen weglassen** (standardmäßig an) entfernt eine Zeile, die leer bleibt, z. B. wenn die Organisation keine
  Website hat.
- Ein Platzhalter einer Rechnung ist in einem Brief leer und umgekehrt; die Prüfung vor dem Speichern verwendet die
  Beispieldaten der Art der Vorlage.
- **Sicherheit:** Die Texte laufen durch eine Sandbox (Twig mit nur `if`, `for`, `set` und wenigen Filtern wie `upper`,
  `default`, `trim`; keine Funktionen, keine Methoden, kein Zugriff auf Objekte; höchstens 1 MB je Wert und 10.000
  Schleifendurchläufe, wie bei den [Mailvorlagen](mail.md)). Alles außerhalb der Platzhalter und jeder
  Wert wird **maskiert**: `<b>` wird als `<b>` gedruckt, nicht fett; über eine Vorlage kommt kein HTML, CSS, Skript, Bild
  oder Link ins PDF. Bilder sind nur das Logo und hochgeladene Bilder, an ihrem Inhalt geprüft und ins PDF eingebettet; ein
  Bild-Block kann nur ein Bild der Vorlagen nennen (Ordner `document-images`), nie eine andere Datei des Servers;
  DomPDF lädt nichts von Adressen und keine Dateien außer den Bildern des PDFs, die Kasmin dafür in einen eigenen temporären
  Ordner schreibt. Ein Text, der sich nicht füllen lässt (z. B. weil die
  Vorlage über die Datenbank geändert wurde), entfällt im PDF einer Familie und steht in den Hinweisen des Editors – die
  Rechnung geht trotzdem hinaus.

## 7. Zahlungscodes

### GiroCode (EPC-QR-Code)

Wie bisher: Für Rechnungen **in Euro** mit einem **offenen Betrag** und einer **IBAN** in den Rechnungseinstellungen der
EPC-QR-Code (Version 002, SEPA-Überweisung) mit Empfänger, IBAN, BIC, Betrag und RF-Referenz. Banking-Apps in Österreich,
Deutschland, den Niederlanden, Belgien, Finnland … lesen ihn. Nicht auf bezahlten Rechnungen und Gutschriften. Als Block
*Zahlungshinweis* (neben dem Text) oder als eigener Block an beliebiger Stelle.

### QR-Rechnung Schweiz

**Empfangsschein und Zahlteil** der Schweizer QR-Rechnung (SIX, Implementation Guidelines 2.3; Daten, Prüfungen und der
QR-Code mit Schweizerkreuz kommen aus der freien Bibliothek *sprain/swiss-qr-bill*, MIT-Lizenz). Er steht immer **unten auf
der letzten Seite**, 210 × 105 mm: Lässt der Inhalt dort keinen Platz, kommt er auf eine eigene Seite.

```text
┌──────────── A4 ────────────┐
│ Briefkopf, Adresse, Posten │
│ …                          │  ← Inhalt oberhalb von 192 mm
├ ✂ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ┤  ← 192 mm von oben
│ Empfangs- │ Zahlteil       │
│ schein    │ QR 46 × 46 mm  │  105 mm
└───────────┴────────────────┘
```

Was er braucht (der Editor sagt, was fehlt):

| Voraussetzung | Wo |
|---|---|
| IBAN der Schweiz oder Liechtensteins (`CH…`/`LI…`) | *Einstellungen → Rechnungen* |
| Adresse der Organisation: Straße und Hausnummer in einer Zeile, Postleitzahl und Ort in der nächsten (z. B. `Seestrasse 12` / `8000 Zürich`) | *Einstellungen → Organisation* |
| Währung CHF oder EUR | die Veranstaltung (Rechnungen von Veranstaltungen) oder die Rechnung |
| Offener Betrag | nur Rechnungen; bezahlte Rechnungen und Gutschriften bekommen keinen Zahlteil |

- **QR-IBAN** (Institutsidentifikation 30000–31999): Der Zahlteil trägt eine **27-stellige QR-Referenz** aus der Rechnung
  (ihre Id mit Prüfziffer Modulo 10 rekursiv), z. B. `00 00000 00000 00000 00000 00011`. Eine Bank weist die RF-Referenz bei
  einer QR-IBAN ab, darum steht bei einer QR-IBAN **überall** diese QR-Referenz (Nachtrag N1, 192B): in den Rechnungsdetails
  und den Zahlungsinformationen des PDF, im Platzhalter `{{ invoice.reference }}` von Mails und Vorlagen, bei den Rechnungen im
  Portal, auf der Seite der Rechnung und als `payment_reference` über REST/MCP (`reference` bleibt die gespeicherte
  RF-Referenz). Der Import der Zahlungen erkennt sie – mit oder ohne Leerzeichen – und ordnet die Zahlung zu, und zwar **immer**:
  Auch nach einem Wechsel der IBAN werden die mit der alten QR-IBAN verschickten Rechnungen noch erkannt (194B).
- **Gewöhnliche IBAN**: Der Zahlteil trägt die **RF-Gläubigerreferenz** der Rechnung (z. B. `RF59R516`), wie der GiroCode.
- Die zahlende Person (*Zahlbar durch*) wird mit strukturierter Adresse gedruckt, wenn die Adresse der Rechnung dieselben
  zwei Zeilen hat; sonst das leere Feld für Name und Adresse – der Zahlteil bleibt gültig. Dasselbe gilt, wenn das Land der
  zahlenden Person kein bekannter Ländercode ist (z. B. `XX`).
- **Zeichen:** Eine QR-Rechnung kennt nur lateinische Buchstaben (Basis-Latein, Latin-1, Latin Extended-A, Ș ș Ț ț und €).
  Jedes andere Zeichen schreibt Kasmin für den Code *und* den Text daneben in lateinischen Buchstaben – aus `Иван Петров`
  wird `Ivan Petrov`, aus `„Sommer“` wird `"Sommer"`, ein Emoji entfällt. Ohne das trüge der Code einen leeren Namen, während
  der Text den ursprünglichen zeigte.
- Trennlinie: *Strichlinie mit Schere* für Normalpapier, *keine* für Papier mit Perforation.
- Meist hat eine Vorlage entweder den GiroCode oder den Schweizer Zahlteil; der Editor warnt, wenn sie beide hat.

### Zahlschein Österreich (vorgedruckt)

> **Nur für vorgedruckte Zahlscheine.** Der Block druckt **nur den Inhalt** – Empfänger:in, IBAN, BIC, Betrag und
> Zahlungsreferenz (oder Verwendungszweck) – in die Felder **bereits vorgedruckter Zahlscheine** (*Zahlungsanweisung*,
> A4-Blätter mit dem Zahlschein unten, wie Druckereien und Banken sie verkaufen). **Den roten Zahlschein selbst druckt
> Kasmin nicht.** Einen auf weißes Papier gedruckten Zahlschein **nehmen Banken oft nicht an**, und das Formular
> mitzudrucken bräuchte viel Tinte. Prüfen Sie die Ausrichtung zuerst mit einem Blatt. Sobald eine Vorlage den Block
> verwendet, zeigt der Editor diese Warnung über der Vorschau.

Die Felder des Zahlscheins liegen im Raster einer Schreibmaschine: **10 Zeichen je Zoll (2,54 mm)** und **6 Zeilen je
Zoll (4,233 mm)**; jedes Zeichen steht auf seiner eigenen Rasterposition, wie es die Kästchen des Zahlscheins erwarten.

| Feld | Teil | Zeile | Spalte | Höchstens |
|---|---|---|---|---|
| Empfänger:in | Zahlungsanweisung | 1 | 0 | 54 Zeichen |
| IBAN (in Vierergruppen) | Zahlungsanweisung | 4 | 0 | 34 |
| BIC | Zahlungsanweisung | 7 | 0 | 11 |
| Betrag (rechtsbündig, `675,00`) | Zahlungsanweisung | 7 | 30 | 14 |
| Zahlungsreferenz (RF…) | Zahlungsanweisung | 10 | 0 | 35 |
| Verwendungszweck (statt der Referenz: *Rechnung R516*) | Zahlungsanweisung | 12 | 0 | 54 |
| Empfänger:in, IBAN, Betrag, Referenz | Empfangsschein (linker Teil) | 1, 4, 7, 10 | 0 | 21 |

Startwerte: Der Zahlschein beginnt **192 mm** unter dem oberen Papierrand, das Raster der Zahlungsanweisung 66 mm und das
des Empfangsscheins 6 mm vom linken Rand, die erste Zeile 13 mm unter der Oberkante des Zahlscheins. Das sind
**Startwerte**: Zahlscheine verschiedener Druckereien weichen um einige Millimeter ab, und jeder Drucker zieht das Papier
etwas anders ein.

**Ausrichten** (einmal je Drucker und Zahlschein-Sorte):

1. Eine Vorlage aus *Rechnung mit Zahlschein Österreich* anlegen, *Beispiel-PDF* öffnen und auf **Normalpapier** drucken.
2. Den Ausdruck auf einen vorgedruckten Zahlschein legen (gegen das Licht oder an ein Fenster).
3. Alles um denselben Betrag verschoben: *Nach rechts/links schieben* und *Nach unten/oben schieben* (z. B. +1,5 mm, −2 mm).
4. Ein Feld an der falschen Stelle: *Raster und Felder des Zahlscheins* → seine Zeile und Spalte; den Zeichenabstand nur,
   wenn die Zeichen nicht in die Kästchen passen.
5. Einen vorgedruckten Zahlschein bedrucken und prüfen; dann speichern.

Nur Rechnungen in Euro mit offenem Betrag bekommen den Inhalt des Zahlscheins; die Einstellung *Zahlungsreferenz oder
Verwendungszweck* wählt, ob die RF-Referenz in die *Zahlungsreferenz* kommt (empfohlen: der Import der Zahlungen erkennt
sie) oder die Rechnungsnummer in den *Verwendungszweck*. Auf der Seite des Zahlscheins wird in seinen Bereich sonst nichts gedruckt –
auch nicht die Fußzeile. Passen die Posten nicht über den Zahlschein (mehr als etwa sechs Zeilen), wird der Zahlschein auf einer zweiten
Seite ausgefüllt; beide Blätter kommen dann aus dem Fach mit den vorgedruckten Zahlscheinen.

## 8. Welche Vorlage druckt was

*Buchhaltung → Einstellungen → Rechnungen*, Abschnitt **Vorlagen für Rechnungen und Briefe**:

| Zweck | Verwendet für | Leer |
|---|---|---|
| Rechnungen | jede Rechnung ohne eigene Vorlage weiter unten | (Pflicht) |
| Mitgliedsbeiträge | Rechnungen über Mitgliedsbeiträge und Beitrittsgebühren | wie Rechnungen |
| Rechnungen von Veranstaltungen | Rechnungen über Anmeldungen (alle Raten) | wie Rechnungen |
| Zahlungserinnerungen und Mahnungen | die Rechnung im Anhang einer Zahlungserinnerung oder Mahnung (Mail und Brief) | die Vorlage der Rechnung |
| Gutschriften | Gutschriften stornierter Rechnungen | wie Rechnungen |
| Briefe | Briefe auf *Zu drucken* (die Rechnungen eines Briefs behalten ihre eigene Vorlage) | (Pflicht) |

```text
PDF einer Rechnung
  ├─ Anhang einer Zahlungserinnerung / Mahnung und „Zahlungserinnerungen“ gesetzt? ──► diese Vorlage
  ├─ Gutschrift ─────────────► „Gutschriften“            ┐
  ├─ Mitgliedsbeitrag ───────► „Mitgliedsbeiträge“        ├─ gesetzt? sonst ──► „Rechnungen“ ──► (keine: Standard-Design)
  ├─ einer Veranstaltung ────► „Rechnungen von Veranst.“  ┘
  └─ sonst ──────────────────► „Rechnungen“
```

- Eine verwendete Vorlage lässt sich nicht löschen; wählen Sie zuerst eine andere.
- Die bezahlte Kopie der Zahlungsbestätigung, das Portal und die REST-API verwenden dieselbe Vorlage wie die Rechnung.
- **Briefe mit ihren Rechnungen:** Haben Brief- und Rechnungsvorlage dieselben Seiteneinstellungen (Schrift, Ränder, Kopf-
  und Fußzeile), sind ein Brief und seine Rechnungen wie bisher ein PDF-Dokument; sonst wird jedes einzeln erstellt und die
  Teile werden zu einer Datei zusammengefügt.

## 9. Update: die Standardvorlagen

Das Update legt zwei Vorlagen an, *Standard-Rechnung* und *Standard-Brief* (in der Sprache der Installation), und setzt
sie für *Rechnungen* und *Briefe*. Sie sind die feste Rechnung und der feste Brief der Versionen davor, Block für Block:
**Was gedruckt wird, ändert sich nicht** (ein Test vergleicht die Rechnungen Zeichen für Zeichen mit dem HTML der alten
Version, die Briefe wurden als Bilder verglichen). Nach dem Update ist nichts zu tun.

- Logo und Fußzeile der Einstellungen bleiben in Verwendung: die Fußzeile über `{{ organisation.footer }}`, das Logo über
  den Briefkopf (*Logo*) oder einen Bildblock.
- Eine Standardvorlage darf geändert werden; sie gehört dann Ihnen (der Installer ändert sie nie mehr).
- Bereits ausgestellte Rechnungen behalten ihren Inhalt (Nummer, Zeilen, Beträge ändern sich nie); nur ihr Aussehen folgt
  der Vorlage – wie bisher wird das PDF einer Rechnung erstellt, wenn es gebraucht wird, nicht gespeichert.

## 10. REST-API und MCP

Scope `finance:read` (wie die Rechnungen); geändert werden Vorlagen im Editor.

| REST | MCP | Was |
|---|---|---|
| `GET /api/v1/document-templates` | `list_document_templates` | alle Vorlagen: Id, Name, Art, Designvorlage, `used_for`, `standard` |
| `GET /api/v1/document-templates/{id}` | `get_document_template` | eine Vorlage mit `page`, `blocks` (in ihrer Reihenfolge, je `type` und `data`) und `problems` (Stufe und Text, wie im Editor) |
| `GET /api/v1/document-templates/{id}/preview` | `preview_document_template` | das PDF: Beispieldaten (`variant` = `open`, `paid`, `credit_note`; `currency` = `EUR`, `CHF`) oder eine echte Rechnung (`invoice` = ihre Id, nur Rechnungsvorlagen; protokolliert wie ein Download der Rechnung) |

Beispiel:

```bash
curl -H "Authorization: Bearer $TOKEN" "https://lager.example.org/api/v1/document-templates/3/preview?variant=open&currency=CHF" -o vorschau.pdf
```

## 11. Grenzen

- **Webhosting:** Eine Rechnung mit Vorlage dauert etwa so lange wie bisher (einige hundert Millisekunden, etwa 30 MB);
  die Vorschau ist ein solches PDF je Änderung. Eine Vorlage mit Schweizer Zahlteil oder österreichischem Zahlschein wird
  zweimal erstellt (das erste Mal, um das Ende des Inhalts zu finden), dauert also etwa doppelt so lange. Ein Brief-PDF mit
  40 Briefen und ihren Rechnungen bleibt in 30 Sekunden und 128 MB (siehe [Hosting](hosting.md)); haben Brief- und
  Rechnungsvorlagen verschiedene Seiteneinstellungen, ist jeder Brief und jede Rechnung ein eigenes DomPDF-Dokument, was etwa
  dreimal so lange dauert – ein PDF fasst dann **15 Briefe** (mit Zahlteil unten **10**), mehr werden in Teilen oder im
  Hintergrund gedruckt. Halten Sie die Seiteneinstellungen gleich, wenn Sie viele Briefe auf einmal drucken. Eine Kopf- oder
  Fußzeile mit einem Platzhalter des einzelnen Dokuments – `{{ document.date }}`, `{{ recipient.name }}`, `{{ invoice.… }}`,
  `{{ letter.subject }}` – zählt ebenfalls als verschiedene Seiteneinstellung: Das Datum eines Briefs ist der Tag, an dem er
  geschrieben wurde, das seiner Rechnung der Tag ihrer Ausstellung; `{{ organisation.… }}` ist auf jeder Seite gleich und
  zählt nicht.
- **Schriften:** DejaVu Sans, Serif und Sans Mono (eingebettet, nur die verwendeten Zeichen). Der Schweizer Zahlteil
  verwendet Helvetica, wie sein Style Guide es verlangt.
- **Bilder:** PNG, JPEG oder GIF, höchstens 1 MB; sie werden in jedes PDF eingebettet, ein großes Bild macht also jede
  Rechnung groß. In einem PDF mit vielen Briefen steht ein Bild einmal, egal wie viele Briefe und Rechnungen es zeigen:
  Kasmin schreibt jedes Bild des PDFs einmal in einen eigenen temporären Ordner, den einzigen, aus dem DomPDF lesen darf,
  und löscht ihn danach. 40 Briefe mit einem 1 MB großen Logo bleiben so unter 128 MB (etwa 7 s).
- **Positionen** sind Millimeter auf A4; *feste* Blöcke stehen auf der ersten Seite des Dokuments.
- Die **Live-Vorschau** braucht JavaScript; mobile Browser zeigen oft kein PDF in einer Seite – nehmen Sie *In neuem Tab
  öffnen*.
- Verwandte Seiten: [Rechnungen und Zahlungen](invoices.md), [Briefe für Personen ohne E-Mail](letters.md).
