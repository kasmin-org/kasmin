# Rechnungs- und Briefvorlagen

## Wofür ist das?

Rechnungen, Gutschriften, Zahlungserinnerungen und [Briefe](letters.md) werden als PDF gedruckt. Wie sie aussehen, legen **Dokumentvorlagen** fest: Sie bauen sie aus
**Blöcken** (Briefkopf, Adresse, Text, Rechnungsposten, Zahlungscode …), die Sie hinzufügen, verschieben und löschen. Eine **Vorschau** zeigt beim Bearbeiten das echte PDF.
Zwei Standardvorlagen, *Standard-Rechnung* und *Standard-Brief*, gibt es von Anfang an. Logo und Fußzeile kommen aus *Administration → Organisation* und sind
dieselben wie in Mails und Portal.

## Wann nehme ich es, wann etwas anderes?

| Sie wollen … | Nehmen Sie … |
|---|---|
| Aussehen von Rechnung, Mahnung oder Brief als PDF ändern | eine Dokumentvorlage (diese Seite) |
| den Text der Mail, mit der die Rechnung hinausgeht, ändern | eine [Mailvorlage](mail.md) |
| Rechnungen anlegen und verschicken | [Rechnungen](../money/invoices.md) |
| nur Logo oder Fußzeile ändern | *Administration → Organisation* |

## Beispiel

Der Sportverein Beispieltal bekommt von seiner Bank Zahlscheine mit QR-Code für Franken-Konten. Der Kassier legt eine neue Vorlage mit der Designvorlage *QR-Rechnung Schweiz* an, nennt sie
„Rechnung CHF“, prüft in der Vorschau, dass der Zahlteil unten sitzt, und ordnet sie unter *Rechnungen* zu. Von nun an druckt jede Rechnung mit dem Schweizer Zahlteil.

## So geht's

### Eine Vorlage anlegen

1. *Finanzen → Einstellungen → Vorlagen*, **Neue Vorlage** (nötig: das Recht, Rechnungen zu bearbeiten). Wer Finanzen nur ansehen darf, sieht Vorlagen und Beispiel-PDFs.
2. Geben Sie einen *Namen* ein und wählen Sie eine **Designvorlage** als Ausgangspunkt; die Vorlage ist eine Kopie, danach lässt sich alles ändern:

   | Designvorlage | Was sie ist |
   |---|---|
   | Rechnung mit GiroCode (Standard) | Briefkopf rechts, Adresse, Posten, Zahlungshinweis mit QR-Code |
   | Rechnung ohne QR-Code | dieselbe ohne Code |
   | QR-Rechnung Schweiz | Posten und Schweizer Zahlteil unten auf der letzten Seite |
   | Rechnung mit Zahlschein Österreich (vorgedruckt) | Posten und Inhalt für vorgedruckte Zahlscheine |
   | Brief, Adresse links (Standard) | Fenster links, Briefkopf rechts, Falzmarken |
   | Brief, Adresse rechts / mit Absender links, Einfacher Brief | andere Anordnungen des Briefs |
   | Leere Rechnung, Leerer Brief | keine Blöcke |

   Briefvorlagen gibt es nur mit [Briefen per Post](letters.md). *Duplizieren* in der Liste kopiert eine bestehende Vorlage.

### Eine Vorlage bearbeiten

1. In der Liste **Bearbeiten**. Links stehen *Name*, *Seiteneinstellungen* und die **Blöcke**, rechts die Vorschau.
2. Klappen Sie einen Block auf, um ihn einzustellen. Pfeile verschieben ihn, das Kopiersymbol dupliziert, der Papierkorb löscht ihn. **Block hinzufügen** bietet die Blöcke der Art an
   (Rechnungsposten nur in Rechnungen, Brieftext nur in Briefen).
3. Die Vorschau erstellt sich nach jeder Änderung neu, auch vor dem Speichern, mit erfundenen Daten (offene oder bezahlte Rechnung, Gutschrift). **Aktualisieren** erzwingt es,
   **In neuem Tab öffnen** zeigt das PDF im Browser (am Handy oft der einzige Weg). Hinweise darüber sagen, was fehlt (zum Beispiel die IBAN für einen QR-Code).
4. Speichern. Ein Text mit unbekanntem Platzhalter lässt sich nicht speichern; das Feld nennt ihn. **Beispiel-PDF** in der Liste öffnet die gespeicherte Vorlage mit Beispieldaten.

### Blöcke und Seite einstellen

| Block | Was er zeigt |
|---|---|
| Briefkopf (Organisation) | Name, Adresse, E-Mail, Website, auf Wunsch das Logo |
| Text, Angaben | Text mit Platzhaltern; Zeilen aus Bezeichnung und Wert (leere Zeilen entfallen) |
| Bild | das Logo oder ein hochgeladenes Bild (PNG, JPEG, GIF bis 1 MB) |
| Adresse | Platzierung im Text, *Fenster links*, *Fenster rechts* oder an eigener Position; Absenderzeile |
| Rechnungsdaten, Rechnungsposten | Datum, Fälligkeit, Referenz; Posten mit Ermäßigungen, Summe, bezahlt, offen |
| Zahlungshinweis, GiroCode, QR-Zahlteil Schweiz, Zahlschein Österreich | die [Zahlungscodes](#zahlungscodes) |
| Brieftext | Betreff, Text und Anlagen der Aussendung oder Mail |
| Abstand, Linie, Seitenumbruch | Gestaltung |

Jeder Block hat zugeklappt *Platz und Abstand*: **Breite in der Zeile** (ganze Zeile bis ein Viertel; aufeinanderfolgende schmale Blöcke teilen sich eine Zeile, z. B. Posten ⅔ und
GiroCode ⅓), *Ausrichtung*, *Abstand davor/danach* und **Position: fest auf der ersten Seite** (Millimeter vom Papierrand, etwa ein GiroCode rechts oben bei x 160, y 20).
Die *Seiteneinstellungen* legen Schrift (DejaVu Sans, Serif oder Sans Mono), Größe, Ränder, Kopf- und Fußzeile (Standard: die Fußzeile der Organisation) und Falzmarken fest.

**Platzhalter** schreiben Sie wie in [Mailvorlagen](mail.md) in doppelten geschwungenen Klammern; die Liste steht unter der Vorschau:

| Platzhalter | Beispiel |
|---|---|
| `{{ organisation.name }}`, `.address`, `.email`, `.website`, `.iban`, `.footer` | Ihre Angaben aus der Organisation |
| `{{ recipient.name }}`, `{{ recipient.address }}` | Kim Krause · Gartenweg 4, 1234 Hügelstadt |
| `{{ invoice.number }}`, `.title`, `.total`, `.open`, `.due_on`, `.reference` | R516 · Rechnung · 775,00 € · 675,00 € · 15.03.2027 · RF59R516 |
| `{{ document.date }}`, `{{ letter.subject }}` | 01.03.2027 · Einladung zur Generalversammlung |

Ein Platzhalter einer Rechnung ist in einem Brief leer und umgekehrt. Bedingungen gehen wie in Mails, etwa
`{% if invoice.overdue %}Bitte überweisen Sie {{ invoice.open }} noch heute.{% endif %}`. Es wird immer reiner Text gedruckt, nie HTML.

### Vorlagen zuordnen

1. *Finanzen → Einstellungen → Rechnungen*, Abschnitt **Vorlagen für Rechnungen und Briefe**.
2. Wählen Sie bei *Rechnungen* (und, mit Briefen, *Briefen*) die Vorlage. Gibt es eine zweite Rechnungsvorlage, erscheinen auch *Mitgliedsbeiträge*, *Rechnungen von Veranstaltungen*,
   *Zahlungserinnerungen und Mahnungen* und *Gutschriften*. Ein leeres Feld nimmt die Vorlage von *Rechnungen*.
3. Eine verwendete Vorlage lässt sich nicht löschen; wählen Sie zuerst eine andere.

Portal, Mail-Anhang und Zahlungsbestätigung nehmen dieselbe Vorlage wie die Rechnung. Bereits ausgestellte Rechnungen behalten ihren Inhalt; nur ihr Aussehen folgt der Vorlage.

## Zahlungscodes

**GiroCode (EPC-QR-Code):** erscheint bei Rechnungen in **Euro** mit offenem Betrag und einer IBAN in den Rechnungseinstellungen, als Teil des Zahlungshinweises oder als eigener Block.
Die Banking-App liest Empfänger, IBAN, Betrag und Referenz. Nicht auf bezahlten Rechnungen und Gutschriften.

**QR-Rechnung Schweiz:** Empfangsschein und Zahlteil stehen unten auf der letzten Seite (eigene Seite, wenn kein Platz ist). Nötig sind eine IBAN aus der Schweiz oder Liechtenstein
(*Finanzen → Einstellungen → Rechnungen*), die Adresse der Organisation mit Straße und Hausnummer in einer Zeile und Postleitzahl und Ort in der nächsten, und ein offener Betrag
in Franken oder Euro. Mit einer QR-IBAN trägt die Rechnung überall eine 27-stellige QR-Referenz statt der RF-Referenz; der Zahlungsimport erkennt sie. Als Trennlinie wählen Sie *Strichlinie
mit Schere* für Normalpapier oder *Keine* für Papier mit Perforation. Fremde Schriftzeichen schreibt Kasmin in lateinischen Buchstaben, weil der Code nur diese kennt.

**Zahlschein Österreich (vorgedruckt):** Der Block druckt **nur den Inhalt** (Empfänger:in, IBAN, BIC, Betrag, Referenz) in **bereits vorgedruckte Zahlscheine**; den roten Zahlschein druckt Kasmin nicht.
Banken nehmen einen auf Weißpapier gedruckten Zahlschein oft nicht an. Richten Sie ihn einmal je Drucker aus:

1. Legen Sie eine Vorlage aus *Rechnung mit Zahlschein Österreich* an, öffnen Sie **Beispiel-PDF** und drucken Sie auf Normalpapier.
2. Halten Sie den Ausdruck gegen das Licht über einen vorgedruckten Zahlschein.
3. Ist alles gleich verschoben, ändern Sie **Nach rechts (+) / links (−) schieben** und **Nach unten (+) / oben (−) schieben**. Steht nur ein Feld falsch, ändern Sie dessen Zeile und Spalte unter *Raster und Felder des Zahlscheins*.
4. Bedrucken Sie einen vorgedruckten Zahlschein, prüfen Sie ihn und speichern Sie.

Nur Rechnungen in Euro mit offenem Betrag bekommen den Inhalt. *Zahlungsreferenz oder Verwendungszweck* wählt, ob die RF-Referenz (empfohlen, der Zahlungsimport erkennt sie) oder die Rechnungsnummer eingetragen wird.

## Typische Fehler

- **Der QR-Code fehlt.** Es fehlt die IBAN, die Rechnung ist nicht in Euro (GiroCode) oder bezahlt, oder die Adresse der Organisation hat nicht die geforderten zwei Zeilen; der Hinweis über der Vorschau sagt es.
- **Beide Codes in einer Vorlage.** Meist genügt einer; der Editor warnt.
- **Die Vorlage lässt sich nicht löschen.** Sie ist noch zugeordnet: Wählen Sie unter *Rechnungen* zuerst eine andere.
- **Viele Briefe werden langsam.** Haben Brief- und Rechnungsvorlage verschiedene Seiteneinstellungen (Schrift, Ränder, Kopf- und Fußzeile), dauert das PDF etwa dreimal so lange und fasst weniger Briefe;
  halten Sie sie gleich.
- **Die Vorschau bleibt leer.** Am Handy öffnen Sie **In neuem Tab öffnen**; die Vorschau braucht JavaScript.

## Verwandte Themen

- [Briefe per Post](letters.md)
- [Mails und Vorlagen](mail.md)
- [Rechnungen](../money/invoices.md)
- [Zahlungen und Bankabgleich](../money/payments.md)
- [Organisation, Logo und Fußzeile](mail.md#logo-fußzeile-und-farbe-festlegen)
