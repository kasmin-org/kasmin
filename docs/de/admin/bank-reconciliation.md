# Bankabgleich: Zahlungsausgänge

Kasmin bucht jede Auszahlung in dem Moment, in dem sie ausgelöst wird – eine Auslage, die mit einer SEPA-Datei
ausbezahlt wird, eine Eingangsrechnung, eine Rückzahlung, einen Vorschuss. Tage später zeigt der Kontoauszug, dass das
Geld vom Konto gegangen ist. Der **Bankabgleich** bringt beides zusammen: Der Bankimport liest die Ausgänge des
Kontoauszugs und **ordnet** jede Zeile der Buchung **zu**, die sie schon bezahlt hat. Eine zugeordnete Zeile
**bestätigt** diese Buchung nur – nichts wird ein zweites Mal gebucht. Zeilen ohne Buchung (Bankspesen, eine Lastschrift,
eine Überweisung, die nur im Online-Banking eingetippt wurde) stehen in einer Liste und werden von dort gebucht;
umgekehrt zeigt Kasmin die Auszahlungen, die noch auf keinem Auszug stehen.

Wer es nutzen kann: *Buchhaltung → Bank → Zahlungsausgänge* für die Rollen mit dem Recht *Finanzen* (*Administration*,
*Vorstand*, *Finanzen*); die *Rechnungsprüfung* sieht alles, ändert aber nichts. Die Buchhaltung muss begonnen haben
(eine erste Periode unter *Buchhaltung → Perioden*). Eingänge desselben Auszugs werden Rechnungen
zugeordnet, siehe [Rechnungen und Zahlungen](invoices.md).

## 1. Bezahlt, sobald ausgelöst – bestätigt durch den Auszug

Eine Auszahlung **gilt als bezahlt, sobald sie in Kasmin ausgelöst ist**: wenn die SEPA-Datei heruntergeladen wird, wenn
nach dem Scannen des Zahlungscodes (QR) *Auszahlen* geklickt wird, wenn Bargeld übergeben wird. Die Buchung entsteht in
diesem Moment, mit dem Tag der Auszahlung:

```
 Kasmin                                                       Bankkonto
 ──────                                                       ─────────
 1. Juli   Auszahlen (SEPA-Datei)
           Offene Auslagen (Kim) → Bank   61,70  ◄── jetzt gebucht, die Auslage ist „ausbezahlt“
           die Datei wird im Online-Banking hochgeladen  ───►  2. Juli   −61,70  Kim Example
 15. Juli  Bankimport des Auszugs  ◄──────────────────────────  Auszug 1.–14. Juli
           Zeile 2. Juli −61,70  ── zugeordnet ──►  Buchung Nr. 12   (bestätigt – nichts gebucht)
```

**Warum es so ist:** Die Auslage oder die Rechnung ist sofort als bezahlt markiert, damit niemand sie ein zweites Mal
zahlt; die Person bekommt die Mail über die Auszahlung; die offenen Posten (*Offene Auslagen*, *Verbindlichkeiten aus
Lieferungen*) stimmen sofort und nicht erst nach dem nächsten Auszug. Der Auszug ist dann die **Kontrolle**: Ist das Geld
wirklich vom Konto gegangen, mit dem richtigen Betrag, an die richtige IBAN?

**Warum eine zugeordnete Zeile nichts bucht:** Die Auszahlung ist schon gebucht. Würde die Zeile auch gebucht, ginge das
Geld zweimal von der Bank. Stattdessen wird die Zeile mit der Buchung verknüpft – die Buchung zeigt, dass das Geld weg
ist, die Zeile zeigt, dass die Bank es überwiesen hat.

```
          Kontoauszug                               Bücher in Kasmin
 ┌──────────────────────────────┐          ┌──────────────────────────────────┐
 │ Ausgang                      │ ◄──────► │ Auszahlung / Zahlung / Buchung   │   zugeordnet: bestätigt
 │ Ausgang ohne Zuordnung       │          │                                  │   → aus der Liste buchen (Abschnitt 4)
 │                              │          │ Auszahlung ohne Zeile            │   → „Nicht auf dem Auszug“ (Abschnitt 5)
 └──────────────────────────────┘          └──────────────────────────────────┘
```

Steht unter *Nicht auf dem Auszug* nichts mehr, ist der Stand des Bankkontos in Kasmin (*Buchhaltung → Bank- und
Kassakonten*) der Stand des Auszugs – ab dem Import, ob die Zeilen schon zugeordnet sind oder nicht: Die noch nicht
zugeordneten Eingänge und die noch nicht zugeordneten Ausgänge warten auf *Ungeklärte Zahlungen* (siehe unten und
[Rechnungen und Zahlungen → Ungeklärte Zahlungen](invoices.md#ungeklärte-zahlungen)).

### Noch nicht zugeordnete Zeilen: auf *Ungeklärte Zahlungen* (0.41)

Ein Ausgang, der **beim Import nicht zugeordnet wird** (ein Vorschlag oder nichts gefunden), wird sofort mit dem Tag der
Zeile gebucht: *Ungeklärte Zahlungen* an Bankkonto. Das Geld hat das Konto verlassen – wofür, ist noch offen. Es ist
derselbe Gedanke wie bei Eingängen, die noch nicht zugeordnet sind (R18): Die Bank in Kasmin folgt immer dem Auszug, und
*Ungeklärte Zahlungen* zeigt, was noch eine Entscheidung braucht.

Sobald die Zeile **zugeordnet, gebucht oder ignoriert** ist, bucht Kasmin sie zurück: Bankkonto an *Ungeklärte Zahlungen* –
mit dem Tag der Zeile, solange ihre Periode offen ist, sonst mit heute. Wofür die Zeile bezahlt hat, steht dann in der
Buchung, die sie bestätigt (die Auszahlung, die Zahlung, die aus der Zeile gemachte Buchung). Wird eine Zeile
**zurückgesetzt** oder die Buchung storniert, die sie bestätigt hat, wartet sie wieder auf *Ungeklärte Zahlungen*.

```text
 Auszug                        Kasmin                                    Bank      Ungeklärte Zahlungen
 ──────                        ──────                                    ────      ────────────────────
                               1. Juli Auszahlung Kim (überwiesen,       −61,70
                                       ohne Datei)
 2. Juli −61,70 „Erstattung“ ► 2. Juli Zeile nicht zugeordnet (nur       −61,70    +61,70 (Soll)
                                       Vorschlag): Ungeklärte Zahlungen  ──────
                                       an Bank 61,70                     −123,40   = Auszug −61,70 minus die Auszahlung
                                                                                     vom 1. Juli, die noch keine Zeile bestätigt
 18. Juli Vorschlag bestätigen ► 2. Juli Bank an Ungeklärte Zahlungen    +61,70    −61,70
                                       61,70                             ──────    ──────
                                                                         −61,70    0,00   = der Auszug, nichts offen
```

In Zahlen: ein Auszug mit −12,40 Bankspesen und −45,00 für eine Lastschrift, beide beim Import nicht zugeordnet. Gleich
nach dem Import ist die Bank in Kasmin um 57,40 niedriger, und *Ungeklärte Zahlungen* zeigt −57,40 unter *Ausgänge des
Kontoauszugs, noch nicht zugeordnet* (Bericht *Offene Posten*; im Kasten *Bank- und Kassakonten* auf der Seite der Zahlungen mit der Zahl der
Zeilen und einem Link). Werden die Spesen auf *Bankspesen* und die Lastschrift als Zahlung der Eingangsrechnung gebucht, bucht Kasmin
beide von *Ungeklärte Zahlungen* zurück: Die Bank bleibt um 57,40 niedriger, *Ungeklärte Zahlungen* ist 0, die Aufwände
stehen auf ihren Konten.

| Die Zeile … | Gebucht |
|---|---|
| wird importiert und nicht zugeordnet | *Ungeklärte Zahlungen* an Bank, Tag der Zeile |
| wird beim Import automatisch zugeordnet | nichts (sie bestätigt ihre Auszahlung) |
| wird später bestätigt, von Hand zugeordnet, gebucht oder ignoriert | Bank an *Ungeklärte Zahlungen*, Tag der Zeile (heute, wenn ihre Periode abgeschlossen ist) |
| wird zurückgesetzt, oder ihre bestätigte Buchung wird storniert | wieder *Ungeklärte Zahlungen* an Bank |

- Die Buchungen haben die Art *Ausgang auf Ungeklärte Zahlungen* und Empfänger:in und Verwendungszweck der Zeile im Text.
  Nur Kasmin macht sie und bucht sie zurück; sie bestätigen selbst nie eine Zeile.
- Eine Zeile **von vor dem Start der Buchhaltung** wird nie dort gebucht (ignorieren Sie sie, wie bisher). Eine Zeile eines
  Tages **ohne Periode** wartet: Sobald die Periode angelegt ist, bucht Kasmin sie (wie jeden wartenden Beleg).
- Eine Zeile einer **abgeschlossenen Periode**, die nie auf *Ungeklärte Zahlungen* stand (z. B. ein alter Auszug, der spät
  importiert wurde), wird auch nicht in das abgeschlossene Jahr gebucht; ordnen Sie sie zu oder ignorieren Sie sie.
- In der **Einnahmen-Ausgaben-Rechnung** zählt eine Zeile, die noch wartet, als *sonstige* Ausgabe; sobald sie zugeordnet
  oder gebucht ist, dort, wohin ihre Buchung gehört (z. B. *Bankspesen*).
- **Installationen von vor 0.41:** Die offenen Zeilen früherer Importe bucht der nächste Nachtlauf oder *Buchhaltung →
  Perioden → Fehlende Belege buchen* – in offenen Perioden; Zeilen abgeschlossener Perioden bleiben,
  wie sie sind.

## 2. Den Auszug importieren

*Buchhaltung → Bank → Zahlungseingänge → Bankimport* oder *Buchhaltung → Bank → Zahlungsausgänge → Bankimport* – es ist derselbe Import:
CSV- oder Excel-Export (XLSX) des Bankkontos hochladen und die Spalten für Datum, Betrag, Verwendungszweck und, wenn die
Bank sie exportiert, Name und IBAN der Gegenseite angeben. Die Spalten werden gespeichert.

- Zeilen mit **negativem Betrag** sind Ausgänge und kommen zu den *Zahlungsausgängen*; positive sind Eingänge für die
  Rechnungen.
- Gibt es im Kontenplan **mehr als ein Bankkonto**, fragt der Import, zu welchem Konto der Auszug gehört. Jedes Konto
  wird für sich abgeglichen: Eine Zeile des Sparkontos bestätigt nie eine Auszahlung vom Girokonto.
- Dieselbe Zeile, **noch einmal importiert**, wird erkannt und übersprungen; überlappende Exporte schaden also nicht.
  Zeilen, die innerhalb einer Datei genau gleich sind – z. B. zwei Spesen zu 0,10 am selben Tag –, werden alle
  importiert.
- Die Datei selbst wird nach dem Import gelöscht. Gespeichert werden Datum, Betrag, Verwendungszweck und Name jeder
  Zeile; die IBAN der Empfänger:in verschlüsselt und nur maskiert angezeigt (`AT** **** **** **** 5864`).

Die Meldung nach dem Import sagt, wie viele Ausgänge importiert und wie viele sofort zugeordnet wurden.

**Lange Auszüge und das Zeitlimit des Servers (0.43.1).** Ein Webhoster bricht eine Anfrage nach etwa 30 Sekunden ab; Zuordnen
und Buchen brauchen je Zeile etwas Zeit (auf einem kleinen Hosting grob 10–20 Zeilen je Sekunde). Der Import hört deshalb nach
zwei Dritteln des Zeitlimits von PHP auf (`max_execution_time`; 20 s bei 30 s, 40 s ohne Limit) und sagt, wie viele Zeilen noch
fehlen. Importieren Sie **dieselbe Datei noch einmal**: Die erledigten Zeilen werden erkannt und übersprungen, und der Import
macht dort weiter, wo er aufgehört hat. Beispiel: Ein Auszug mit 2.000 Zeilen braucht auf einem Hosting mit 30 s einige Uploads
derselben Datei; ein Monatsexport mit 150 Zeilen geht in einem durch. Zeilen früherer Auszüge werden erst neu zugeordnet, wenn
die Datei fertig ist.

```text
 Upload 1: Zeilen    1–250 importiert   → „1.750 Zeilen fehlen noch“
 Upload 2: Zeilen    1–250 erkannt, 251–500 importiert
 …
 Upload 8: Zeilen 1–1.750 erkannt, 1.751–2.000 importiert → fertig, ältere offene Zeilen neu zugeordnet
```

**Die Glocke merkt sich einen unvollständigen Import (Paket 05).** Eine Datei, die vor ihrem Ende aufgehört hat, hinterlässt
einen Eintrag in der Glocke (rechts oben) der Person, die sie hochgeladen hat, damit sie nicht vergessen wird, wenn die Meldung
der Seite geschlossen ist: *Bankimport vom 03.12.2026 unvollständig, 1.750 Zeilen fehlen – dieselbe Datei noch einmal
importieren*. Der Eintrag führt zu *Zahlungen* und **bleibt, bis dieselbe Datei vollständig importiert ist** – von derselben
Person oder jemand anderem; dann verschwindet er für alle. Jeder Upload, der noch unvollständig ist, aktualisiert die Zahl; das
Datum bleibt das des ersten Uploads, und wer mit der Datei weitergemacht hat, bekommt den Eintrag ebenfalls. **Eine neue Zahl
gilt als Neuigkeit** (Paket 12c, 16B): Ein schon gesehener Eintrag wird wieder ungelesen, die Glocke zählt ihn also wieder mit –
auch bei wem diesmal nicht hochgeladen hat.

```text
 03.12. Upload 1 (Ada):  1.750 fehlen → Glocke von Ada: „Bankimport vom 03.12.2026 unvollständig, 1.750 Zeilen fehlen“   (1 neu)
        Ada öffnet die Glocke                                                                                          (gesehen)
 04.12. Upload 2 (Toni): 1.500 fehlen → Glocke von Ada und Toni: „… vom 03.12.2026 unvollständig, 1.500 Zeilen fehlen“  (je 1 neu)
 …
 04.12. Upload 8 (Ada):  fertig      → der Eintrag ist in beiden Glocken weg
```

Gespeichert wird **nur die Anzahl** und ein Fingerabdruck der Datei mit ihrem Bankkonto (ein SHA-256-Hash, um dieselbe Datei
wiederzuerkennen; aus ihm lässt sich die Datei nicht zurückgewinnen) – keine Zeile, kein Betrag, kein Name, keine IBAN und kein
Dateiname. „Dieselbe Datei“ heißt dieselben Bytes: ein neu erstellter Export der Bank (z. B. ein Tag mehr) ist eine andere
Datei – importieren Sie ihn vollständig, und der alte Eintrag bleibt, bis die erste Datei fertig ist. Entfernen Sie ihn dann
mit **Erledigt** neben dem Eintrag (Paket 12c, 65B), in der Glocke oder unter *Benachrichtigungen*: Das entfernt nur **Ihren**
Eintrag – wer ihn sonst noch hat, behält seinen –, und ein späterer Upload der ersten Datei, der noch unvollständig ist, bringt
ihn zurück. Dieselbe Datei als Auszug eines anderen Bankkontos ist ein eigener Import mit eigenem Eintrag.

```text
 03.12. Export 1 (1.–31.12.), bricht ab: 1.750 fehlen → Glocke: „Bankimport vom 03.12.2026 unvollständig, 1.750 Zeilen fehlen“ [Erledigt]
 04.12. Export 2 (1.12.–1.1.), vollständig importiert → Export 1 wird nie fertig
        Ada klickt [Erledigt]                         → der Eintrag ist in Adas Glocke weg (Tonis bleibt, bis Toni klickt)
```

## 3. Wie Kasmin zuordnet – von sicher bis Vorschlag

Kasmin schaut auf die Buchungen, die Geld **vom Bankkonto der Zeile** nehmen, nicht storniert sind, noch von keiner
anderen Zeile bestätigt werden und **von 60 Tagen vor bis 7 Tage nach** der Zeile datiert sind. Die Regeln in dieser
Reihenfolge:

| Regel | Beispiel auf dem Auszug | Ergebnis |
|---|---|---|
| 1. Der Verwendungszweck nennt eine Überweisung oder SEPA-Datei von Kasmin | `EREF: KASMIN-A12`, `KASMIN-S7-8`, `KASMIN-20270705101530-K3X9QZ` | automatisch zugeordnet, wenn die Beträge aufgehen |
| 2. IBAN der Empfänger:in und Betrag | `AT48 3200 0000 1234 5864`, −61,70 | automatisch zugeordnet; auch mehrere Auszahlungen an diese IBAN an einem Tag (eine Überweisung je Person oder Lieferant:in) |
| 3. Die Nummern von Eingangsrechnungen im Verwendungszweck | `Rechnung 2027-118`, −1.000,00 | automatisch zugeordnet, wenn ihre Zahlungen aufgehen |
| 4. Die Summe einer SEPA-Datei, deren Auszahlungen alle noch offen sind | −1.500,00, die Summe der Datei vom 5. Juli | automatisch zugeordnet, wenn es die **einzige** solche Datei ist, keine einzelne Buchung denselben Betrag hat und die Zeile niemand anderen nennt (die IBAN eines Empfängers, der nicht in der Datei ist – z. B. eine Lastschrift über denselben Betrag –, eine Kasmin-Überweisung, die zu keiner ihrer Auszahlungen gehört, eine andere Datei); sonst ist die nächstgelegene Datei ein **Vorschlag** (0.41) |
| 5. Nur der Betrag | −99,00 | **Vorschlag**: die Buchung, deren Empfänger:in die Zeile nennt, sonst die zeitlich nächste |

- Jede Überweisung in einer SEPA-Datei von Kasmin hat eine eigene Referenz (End-to-End-ID): `KASMIN-A` und die Nummer der
  Auslage, `KASMIN-P` und Person und Auslagen bei einer Überweisung je Person, `KASMIN-S` und die Zahlungen von
  Eingangsrechnungen. Viele Banken zeigen sie auf dem Auszug (oft als *EREF*). Kasmin liest den Verwendungszweck mit und
  ohne Leerzeichen, weil Banken lange Texte in Zeilen umbrechen. SEPA erlaubt **35 Zeichen**: Eine Überweisung für viele
  Auslagen oder Rechnungen behält die Nummern, die ganz hineinpassen, und endet mit `+`, z. B.
  `KASMIN-S10-11-12-13-14-15-16-17-18+` für die Zahlungen 10 bis 24 an eine Lieferant:in – nie eine halbierte Nummer
  (`…-18-1` nennte die Zahlung 1). Die Zeile wird dann den genannten Zahlungen und den anderen derselben Datei an dieselbe
  IBAN zugeordnet, wenn sie zusammen ihren Betrag ergeben.
- Banken buchen eine ganze SEPA-Datei oft als **eine Zeile** mit ihrer Summe (Kasmins Dateien verlangen das). Zeigt der
  Auszug die Kennung der Datei, wird die Zeile automatisch zugeordnet. Mit nur der Summe wird sie ebenfalls automatisch
  zugeordnet, wenn genau **eine** Datei dieses Bankkontos diese Summe hat und alle ihre Auszahlungen noch unbestätigt sind
  (jede Auszahlung der Datei ist dann bestätigt). Zwei Dateien mit derselben Summe – z. B. 300,00 am 3. Juli und 300,00 am
  8. Juli – ergeben nur einen **Vorschlag**: die Datei, deren Auszahlungen der Zeile am nächsten sind; bestätigen Sie ihn
  oder wählen Sie die andere von Hand. Eine einzelne Buchung mit demselben Betrag (eine eingetippte Buchung über 300,00)
  macht es ebenfalls zum Vorschlag.
- IBANs kennt Kasmin bei Auszahlungen von Auslagen (bei der Auszahlung kopiert; hat die Aufbewahrung diese Kopie gelöscht –
  standardmäßig in der Nacht nach der Auszahlung –, die IBAN, die die Person für Erstattungen gespeichert hat), Zahlungen an Lieferant:innen (die der
  Zahlung, sonst die der Lieferant:in), Rückzahlungen (die IBAN, von der das Geld kam) und Vorschüssen (die IBAN für
  Erstattungen der Person).
- Eine Buchung wird von **einer** Zeile bestätigt; eine Zeile kann **mehrere** Buchungen bestätigen (eine SEPA-Datei, eine
  Überweisung je Person).
- **Überträge zwischen eigenen Konten:** 200,00, die vom Sparkonto auf die Bank kamen und auf *Sparkonto* gebucht wurden
  (*Zahlungen → Auf ein anderes Konto buchen*), nehmen das Geld vom Sparkonto. Die Ausgangszeile des Sparkonto-Auszugs wird
  dieser Buchung zugeordnet – nach dem Betrag, also als Vorschlag zum Bestätigen.

## 4. Die Liste: bestätigen, zuordnen, buchen, ignorieren, zurücksetzen

*Buchhaltung → Bank → Zahlungsausgänge* zeigt zuerst die offenen Zeilen (Filter *Status*: nicht zugeordnet, Vorschlag,
zugeordnet, ignoriert); die Navigation zeigt, wie viele offen sind. Jede Zeile hat:

- **Vorschlag bestätigen** – ein Klick; oder mehrere Zeilen auswählen und *Vorschläge bestätigen*.
- **Buchungen zuordnen** – eine oder mehrere Buchungen des Bankkontos von einem Jahr vor bis einem Monat nach der Zeile
  wählen (die nächste zuerst; keine, die mehr ist als die Zeile). Zusammen müssen sie genau den Betrag der Zeile vom Konto
  nehmen. Gebucht wird nichts.
- **Buchen** – für Geld, das ohne Buchung in Kasmin vom Konto gegangen ist (siehe unten).
- **Ignorieren** – für eine Zeile, die in Kasmin keine Buchung braucht, z. B. von vor dem Beginn der Buchhaltung; mit
  einem Grund.
- **Zurücksetzen** – eine zugeordnete oder ignorierte Zeile ist wieder offen (eine falsche Zuordnung). Die Buchungen
  bleiben, wie sie sind; eine aus der Zeile gemachte Buchung wird unter *Buchhaltung → Buchungen* storniert, wenn sie
  falsch war. Eine zurückgesetzte Zeile bekommt **ab dann nur noch Vorschläge**, damit dieselbe falsche Buchung nicht von
  selbst wieder zugeordnet wird.
- **Buchungen anzeigen** – die Buchungen, die die Zeile bestätigt oder vorschlägt, mit ihren Zeilen.

**Buchen** – für Geld, das ohne Buchung in Kasmin vom Konto gegangen ist. Gebucht mit dem **Tag der Zeile**, von **ihrem
Bankkonto**, und die Zeile bestätigt die neue Buchung. Ist die Periode dieses Tages abgeschlossen – eine Zeile, die beim
Jahresabschluss noch auf *Ungeklärte Zahlungen* wartete und damit ins neue Jahr vorgetragen wurde –, bekommt die Buchung den
**heutigen Tag** (der Tag der Zeile steht im Buchungstext), wie die Buchung, die die Zeile wieder von *Ungeklärte Zahlungen*
nimmt. Beispiel: eine Kartenzahlung über 20,00 vom 30. Dezember 2026, am 15. Juli 2027 nach dem Abschluss von 2026 auf
*Bankspesen* gebucht, ist eine Ausgabe von 2027, und die Bank bleibt gleich dem Auszug.


| Was ist es? | Was Kasmin macht |
|---|---|
| eine Buchung auf ein Konto | eine eingetippte Buchung: das Konto (z. B. *Bankspesen*, *Verpflegung* für eine Kartenzahlung, *Kasse* für Geld, das in die Kassa kommt), bei Erträgen und Aufwänden die Kostenstelle, und der Text (Vorschlag: Empfänger:in und Verwendungszweck der Zeile) |
| die Zahlung einer Eingangsrechnung | bezahlt die offene Rechnung mit dem Betrag der Zeile – z. B. eine **Lastschrift** der Telefongesellschaft |
| die Auszahlung von Auslagen | zahlt genehmigte Auslagen aus, die im Online-Banking überwiesen wurden (zusammen genau der Betrag); **keine SEPA-Datei**, die Personen bekommen die Mail über die Auszahlung |
| eine Rückzahlung | markiert eine vorgeschlagene Rückzahlung mit demselben Betrag als zurückgezahlt, mit dem Tag der Zeile |

Die Konten, die Kasmin selbst führt, werden nicht angeboten: die je Person oder Lieferant:in (bezahlen Sie dann die Eingangsrechnung),
die Fonds, die Umlagen, *Ungeklärte Zahlungen*, *Geleistete Anzahlungen* und *Erhaltene Anzahlungen* (eine Anzahlung braucht ihre
Veranstaltung: buchen Sie sie mit der Eingangsrechnung oder einer eingegebenen Buchung mit der Veranstaltung) und *Ausstattung
(Anlagen)* (erfassen Sie die Anlage mit *jetzt von der Bank gebucht* oder buchen Sie ihre Eingangsrechnung).

Eine Zeile von vor dem Beginn der Buchhaltung lässt sich nicht buchen (ignorieren Sie sie), ebenso wenig eine in einer
abgeschlossenen Periode.

**Neu zuordnen** (oben) wendet die Regeln noch einmal auf jede offene Zeile an – z. B. nachdem eine Auszahlung erst nach
dem Import erfasst wurde. Jeder Import mit Ausgängen macht das auch.

Buchungen folgen ihren Zeilen: Eine eingetippte Buchung, die eine Zeile bestätigt, lässt sich stornieren – die Zeile ist
dann wieder offen. Eine Zahlung an eine Lieferant:in, die der Auszug bestätigt, lässt sich nicht stornieren; setzen Sie
die Zeile zuerst zurück, wenn die Zahlung wirklich nicht stattgefunden hat.

## 5. Nicht auf dem Auszug

**Nicht auf dem Auszug** (oben, mit der Anzahl) zeigt die Auszahlungen und eingetippten Buchungen, die Geld von einem
Bankkonto genommen haben – von einer Woche vor seiner ersten importierten Zeile bis zu seiner letzten –, die aber **keine
Zeile bestätigt**. Jeweils mit der Zahl der Tage vor der letzten Zeile.

| Warum sie dort steht | Was zu tun ist |
|---|---|
| eine Auszahlung der letzten Tage | auf den nächsten Auszug warten – sie kann noch unterwegs sein |
| die SEPA-Datei wurde nie hochgeladen | jetzt hochladen (oder das Geld von Hand überweisen); der nächste Auszug bestätigt die Auszahlung – mehr als 60 Tage nach der Auszahlung ordnen Sie die Zeile von Hand zu |
| eine Zahlung an eine Lieferant:in, die nicht stattgefunden hat | *Eingangsrechnungen → Zahlung stornieren*: Der Betrag ist wieder offen |
| eine eingetippte Buchung, die falsch war | unter *Buchhaltung → Buchungen* stornieren |
| der Auszug dieser Zeit wurde nicht importiert | importieren |

Eine Überweisung, die die Bank zurückgeschickt hat (z. B. falsche IBAN), steht zweimal auf dem Auszug: −61,70 und ein
paar Tage später +61,70.

- **Eine Auszahlung einer Auslage:** *Auslagen → Rückläufer: Auszahlung kam zurück* mit dem Grund und dem Eingang über
  +61,70 (0.41, siehe [Auslagen → Eine Auszahlung kam zurück](expenses.md#eine-auszahlung-kam-zurück-rückläufer)). Kasmin
  bucht die Auszahlung an dem Tag zurück, an dem das Geld zurückkam, nimmt den Eingang von *Ungeklärte Zahlungen*, und die
  Auslage ist wieder offen – zahlen Sie sie neu an die richtige IBAN aus. Der Ausgang bestätigt weiter die erste
  Auszahlung: Das Geld hat das Konto ja verlassen. Eine Überweisung für mehrere Auslagen (z. B. eine je Person) kommt als Ganzes
  zurück: Alle ihre Auslagen werden gemeinsam zurückgebucht, der Eingang ist ihre Summe (Paket 08).
- **Alles andere** (eine Rückzahlung, ein Vorschuss): Setzen Sie den Ausgang zurück, wenn er zugeordnet war, ignorieren
  Sie ihn mit dem Grund *von der Bank zurückgeschickt*, und ignorieren Sie den Eingang unter *Zahlungen* (*Ignorieren*
  bucht ihn von *Ungeklärte Zahlungen* zurück; diese Buchung ist keine Auszahlung und bestätigt nie eine Zeile).
  Überweisen Sie das Geld noch einmal an die richtige IBAN; die neue Zeile bestätigt die Auszahlung. Die Auszahlung bleibt
  einmal gebucht, wie es sein soll.

```text
 1. Juli  Auszahlung Kim 61,70           Offene Auslagen Kim an Bank 61,70
 2. Juli  Auszug −61,70  ── der Auszahlung zugeordnet
 6. Juli  Auszug +61,70  ── Eingang, auf Ungeklärte Zahlungen        Bank an Ungeklärte Zahlungen 61,70
 7. Juli  Rückläufer (Konto aufgelöst, Eingang vom 6. Juli):
            Auszahlung am 6. Juli zurückgebucht   Bank an Offene Auslagen Kim 61,70
            Eingang herausgenommen                Ungeklärte Zahlungen an Bank 61,70 (bleibt als Rückläufer)
          → Bank −61,70 + 61,70 = 0,00 = Auszug; Kim bekommt wieder 61,70
12. Juli  neu an die richtige IBAN ausbezahlt     Offene Auslagen Kim an Bank 61,70 → der nächste Auszug bestätigt sie
```

## 6. Beispiel, Schritt für Schritt

Erfundene Zahlen – dieses Beispiel ist ein Test von Kasmin. Gebucht ist schon, bevor der Auszug kommt:

- 1\. Juli: die Auslagen von Kim (Bastelmaterial, **61,70**) und Robin (Porto, **18,30**) mit einer SEPA-Datei ausbezahlt,
  je eine Überweisung;
- 2\. Juli: die Rechnung 2027-118 von *Hillside Lodge* über **1.000,00** (die Anzahlung für das Haus) mit einer SEPA-Datei
  bezahlt;
- 3\. Juli: eine Rückzahlung von **20,00** an Alex Ash (doppelt bezahlt) als zurückgezahlt markiert;
- die Rechnung T-0707 der Telefongesellschaft *Telco* über **45,00** erfasst; die Firma zieht sie per Lastschrift ein.

Am 15. Juli wird der Auszug vom 1. bis 14. Juli importiert:

| Datum | Betrag | Verwendungszweck | Empfänger:in | Was passiert |
|---|---|---|---|---|
| 2. Juli | −61,70 | KASMIN-A12 Erstattung Auslagen: Bastelmaterial | Kim Example | automatisch zugeordnet – Überweisung von Kasmin (Regel 1) |
| 2. Juli | −18,30 | Erstattung Auslagen: Porto | Robin Example, DE89… | automatisch zugeordnet – IBAN und Betrag (Regel 2) |
| 3. Juli | −1.000,00 | Rechnung 2027-118 | Hillside Lodge, AT02… | automatisch zugeordnet – IBAN und Betrag (Regel 2) |
| 4. Juli | −20,00 | Rückzahlung | Alex Ash, AT13… | automatisch zugeordnet – IBAN und Betrag (Regel 2) |
| 5. Juli | −12,40 | Kontoführung Juni | – | nicht zugeordnet → **Buchen**: eine Buchung auf *Bankspesen* |
| 10. Juli | −45,00 | Lastschrift T-0707 | Telco | nicht zugeordnet → **Buchen**: die Zahlung von T-0707 |
| 11. Juli | +150,00 | Spende | Freundin | Eingang – kommt zu den *Zahlungen*, auf *Ungeklärte Zahlungen* gebucht, bis er zugeordnet ist |

Die vier zugeordneten Zeilen buchen **nichts**: Ihre Auszahlungen wurden am 1. bis 3. Juli gebucht. Die zwei nicht
zugeordneten Zeilen warten ab dem Import auf *Ungeklärte Zahlungen* (12,40 und 45,00, gebucht am 5. und 10. Juli). Die zwei
aus der Liste gebuchten Zeilen machen zwei neue Buchungen mit dem Tag der Zeile – und nehmen die Zeilen wieder von
*Ungeklärte Zahlungen*:

| Datum | Soll | Haben | Betrag |
|---|---|---|---|
| 5. Juli | Bankspesen (Allgemein) | Bank | 12,40 |
| 10. Juli | Verbindlichkeiten aus Lieferungen (Telco) | Bank | 45,00 |

Danach ist keine Zeile mehr offen, die Rechnung T-0707 ist bezahlt, und das Bankkonto in Kasmin hat 57,40 weniger – die
zwei Zeilen, die noch keine Buchung hatten – und 150,00 mehr: die Spende, die auf *Ungeklärte Zahlungen* wartet, bis sie
zugeordnet ist. Derselbe Auszug, noch einmal importiert, ändert nichts.

Außerdem ist ein Vorschuss von 250,00 für Sam erfasst, am 6. Juli per Überweisung ausgegeben. Der importierte Auszug
zeigt ihn nicht: *Nicht auf dem Auszug* nennt den Vorschuss, *4 Tage vor der letzten Zeile*
(10. Juli) – Zeit, im Online-Banking nachzusehen, ob die Überweisung wirklich gemacht wurde. Wurde sie später gemacht,
bestätigt sie der nächste Auszug.

## 7. Gut zu wissen – und die Grenzen

- Abgeglichen werden hier **nur Ausgänge**; Eingänge werden auf der Seite *Zahlungen* den Rechnungen zugeordnet.
- **Kassakonten** haben keinen Auszug; abgeglichen werden nur Bankkonten.
- **Einen Ausgang ignorieren** bucht ihn von *Ungeklärte Zahlungen*; das wird protokolliert (`bank_line.ignored`) und mit
  *Zurücksetzen* rückgängig gemacht. Einen Eingang ignorieren (*Zahlungen → Ignorieren*, auch `POST /payments/{id}/ignore`
  und das MCP-Werkzeug `ignore_payment`) entfernt ihn; ein neuer Import des Auszugs bringt ihn zurück.
- **Eine Buchung, eine Zeile.** Eine Auszahlung, die in zwei Überweisungen geteilt wurde (z. B. 100,00 als 60,00 und
  40,00), passt nicht: Bei einer Eingangsrechnung erfassen Sie zwei Teilzahlungen; sonst ignorieren Sie die Zeilen mit
  einem Grund.
- **Buchungen weit weg von der Zeile** (mehr als 60 Tage davor oder 7 Tage danach) werden nicht automatisch zugeordnet;
  *Buchungen zuordnen* bietet sie von einem Jahr vor bis einem Monat nach der Zeile an.
- Eine **SEPA-Datei, die die Bank nur zum Teil ausführt** (eine Überweisung abgelehnt), passt nicht zu ihrer Summe; ordnen
  Sie die Zeile von Hand den Überweisungen zu, die gemacht wurden.
- **Vorschüsse**, die im Online-Banking ausbezahlt wurden, werden nicht aus der Zeile gebucht: Geben Sie den Vorschuss
  unter *Buchhaltung → Auslagen & Vorschüsse → Vorschüsse* mit dem Tag der Zeile aus, dann *Neu zuordnen*.
- Die Regeln ändern nie eine Buchung, und *Zurücksetzen* löscht nie eine. Alles, was zuordnet, bucht oder zurücksetzt,
  sperrt die Zeile und prüft sie noch einmal; arbeiten zwei Personen gleichzeitig an derselben Zeile, geschieht es einmal.

## 8. REST-API und MCP

Scopes `finance:read` / `finance:write`; siehe [REST-API](api.md). Der Auszug wird in der Verwaltung importiert (eine
Datei); alles danach geht auch über REST und MCP. IBANs werden nur maskiert gezeigt.

- `GET /accounting/outgoing-payments` (`status` = `unmatched`, `suggested`, `matched`, `ignored` oder `open`; `account`,
  `from`, `to`; in Seiten) mit den Buchungen, die jede Zeile bestätigt, und den vorgeschlagenen.
- `GET /accounting/outgoing-payments/{id}/candidates`: die Buchungen, denen eine Zeile zugeordnet werden kann, und der
  Vorschlag.
- `POST /accounting/outgoing-payments/{id}/match` (`bookings` = IDs; ohne sie wird der Vorschlag bestätigt),
  `POST /accounting/outgoing-payments/{id}/book` (`kind` = `account` mit `account`, `cost_center`, `text`;
  `supplier_invoice`; `expense_claims`; `refund`; `overpaid` – alle außer `account` markieren Geld als ausbezahlt und brauchen
  zusätzlich `approvals:decide`, Paket 08), `POST /accounting/outgoing-payments/{id}/ignore` (`reason`) und
  `POST /accounting/outgoing-payments/{id}/reset`.
- `POST /accounting/outgoing-payments/match` ordnet jede offene Zeile neu zu; `GET /accounting/outgoing-payments/not-on-statement`
  zeigt die Auszahlungen, die keine Zeile bestätigt.
- Eingänge: `POST /payments/{id}/ignore` (0.41) wie *Ignorieren* unter *Zahlungen* (MCP `ignore_payment`); eine Auszahlung
  einer Auslage, die zurückkam: `POST /expense-claims/{id}/return` mit `reason` und `payment` (MCP `return_expense_payout`).
- Die Buchungen auf *Ungeklärte Zahlungen* zeigt `GET /accounting/bookings?kind=bank_line`.

MCP-Werkzeuge: `list_outgoing_payments`, `list_outgoing_payment_candidates`, `list_payouts_not_on_statement`,
`match_outgoing_payment`, `book_outgoing_payment`, `ignore_outgoing_payment`, `reset_outgoing_payment`,
`rematch_outgoing_payments`, `ignore_payment`, `return_expense_payout`.
