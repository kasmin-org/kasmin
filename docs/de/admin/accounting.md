# Buchhaltung

Kasmin führt eine doppelte Buchhaltung: Jede Buchung hat Zeilen mit Soll und Haben, und beide Seiten ergeben denselben Betrag.
Rechnungen, Zahlungen, Rückzahlungen und Auslagen werden automatisch gebucht; alles andere geben Sie unter *Finanzen →
Buchungen → Buchung erfassen* ein. Alles finden Sie im Bereich **Buchhaltung** – sein Menü erklärt
[Das Menü der Buchhaltung](#menu).

Auslagen des Teams und Vorschüsse: siehe [Auslagen und Vorschüsse](expenses.md). Rechnungen von Lieferant:innen (Unterkünfte,
Busunternehmen, Geschäfte): siehe [Eingangsrechnungen](supplier-invoices.md). Zelte, ein Beamer, ein Anhänger: siehe [Anlagen und
Abschreibungen](fixed-assets.md). Zahlungsausgänge des Kontoauszugs zuordnen: siehe [Bankabgleich](bank-reconciliation.md). Eine Buchung, eine Rechnung oder eine
Rückzahlung war falsch: siehe [Fehler korrigieren](correcting-mistakes.md).

**Der Knopf *Anleitung* (seit Paket 16).** Jede Seite des Bereichs Buchhaltung – Rechnungen, Zahlungen, Rückzahlungen, das
Rechnungsarchiv, Buchungen, Auslagen, Vorschüsse, Eingangsrechnungen, das Adressbuch, Anlagen,
Anzahlungen, Berichte, der Kontenplan, die Eröffnungsbilanz, Kostenstellen, Fonds, Perioden (mit dem Budget) und die Rechnungs- und
Buchhaltungseinstellungen – hat oben rechts einen Knopf **Anleitung**. Er öffnet den passenden Abschnitt dieser Dokumentation in
einem neuen Tab, in der Sprache der Installation (Deutsch oder Englisch) und für die installierte Version: *Finanzen →
Perioden* öffnet [Perioden](#periods), *Finanzen → Übersicht* öffnet [Kontenplan](#chart-of-accounts), *Eröffnungsbilanz
bearbeiten* öffnet [Eröffnungsbilanz](#opening-balance). Diese Seiten haben unter der Überschrift keinen Link *Hilfe zu
dieser Seite* (seit Dezember 2026): Ein Weg zur Dokumentation genügt, und der Knopf führt gleich zum passenden Abschnitt,
während der Link nur an den Anfang der Seite der Dokumentation führen würde. Alle anderen Seiten der Verwaltung behalten den
Link.

## Das Menü der Finanzen

<a id="menu"></a>

Seit Paket 19b hat der Bereich **Finanzen** **zehn Einträge** statt etwa zwanzig. Seiten, die zusammengehören, sind **Tabs**
oben auf jeder von ihnen – z. B. *Zahlungen* mit den Tabs *Eingänge* und *Ausgänge* –, und die **Buchungsperiode**, in der Sie
arbeiten, steht oben im Menü:

```text
 Finanzen
 ├─ Buchungsperiode 2027 ▾        ← die Periode, in der Sie arbeiten, siehe unten
 ├─ Übersicht                     Bilanz und Erfolgsrechnung der Periode
 ├─ Kontenplan                    Gruppen und Konten bearbeiten
 ├─ Budget                        Plan und Ist
 ├─ Buchungen ──────────────── [Buchungen] [Eingangsrechnungen] [Anlagen] [Anzahlungen]
 ├─ Rechnungen ─────────────── [Rechnungen] [Rückzahlungen] [Archiv] [Lieferant:innen & Organisationen]
 ├─ Zahlungen ──────────────── [Eingänge] [Ausgänge]
 ├─ Auslagen & Vorschüsse ──── [Auslagen] [Vorschüsse]
 ├─ Berichte
 ├─ Perioden
 └─ Einstellungen ──────────── [Rechnungen] [Buchhaltung] [Kostenstellen] [Fonds]
```

| Eintrag | Was Sie dort finden | Ohne *Buchhaltung verwenden* |
|---|---|---|
| **Übersicht** | Bilanz und Erfolgsrechnung der Buchungsperiode, gruppiert ([Kontenplan](#chart-of-accounts)); *Eröffnungsbilanz bearbeiten* in der ersten Periode | – |
| **Kontenplan** | die Ansicht zum Bearbeiten: Gruppen, Konten, aktiv oder nicht, Reihenfolge ([Kontenplan bearbeiten](#kontenplan-bearbeiten)); Rollen, die *Finanzen* bearbeiten dürfen | – |
| **Budget** | Plan und Ist der Buchungsperiode ([Budget](#budget)); nur solange *Budgets verwenden* eingeschaltet ist | – |
| **Buchungen** | die Liste aller Buchungen und *Buchung erfassen* ([Buchungen](#bookings)); Tabs *Eingangsrechnungen*, *Anlagen*, *Anzahlungen* | – |
| **Rechnungen** | Rechnungen und Gutschriften; Tabs *Rückzahlungen*, *Archiv* (das Rechnungsarchiv), *Lieferant:innen & Organisationen* (das Adressbuch) | ✓ |
| **Zahlungen** | Tabs *Eingänge* mit dem Bankimport und dem Vergleich der Stände mit dem Kontoauszug, *Ausgänge* | ✓ (nur *Eingänge*) |
| **Auslagen & Vorschüsse** | Tabs *Auslagen* und *Vorschüsse* | – |
| **Berichte** | alle Berichte, das Berichtspaket und der Export für die Steuerberatung ([Berichte](#reports)) | – |
| **Perioden** | Perioden, Abschluss, Umlageschlüssel, Budget eintragen ([Perioden](#periods)) | – |
| **Einstellungen** | Tabs *Rechnungen* (Rechnungseinstellungen), *Buchhaltung* (Buchhaltungseinstellungen), *Kostenstellen* (mit *Kostenstellen verwenden*), *Fonds* (mit *Fonds verwenden*) | ✓ (*Rechnungen*, *Buchhaltung*) |

**Wo die Seiten des alten Menüs sind:**

| Vorher | Jetzt |
|---|---|
| Zahlungen | *Zahlungen → Eingänge* |
| Zahlungsausgänge | *Zahlungen → Ausgänge* |
| Rückzahlungen, Rechnungsarchiv, Adressbuch | *Rechnungen → Rückzahlungen*, *→ Archiv*, *→ Lieferant:innen & Organisationen* |
| Eingangsrechnungen, Anlagen, Anzahlungen | *Buchungen → Eingangsrechnungen*, *→ Anlagen*, *→ Anzahlungen* |
| Auslagen, Vorschüsse | *Auslagen & Vorschüsse* |
| Kontenplan (Übersicht) | *Übersicht* |
| Kontenplan bearbeiten | *Kontenplan* |
| Budget (Bericht) | *Budget* (und weiterhin unter *Berichte*) |
| Einstellungen → Buchungsperioden | *Perioden* |
| Einstellungen → Kontenplan, Kostenstellen, Fonds, Rechnungseinstellungen, Buchhaltungseinstellungen | *Kontenplan*; *Einstellungen → Kostenstellen*, *→ Fonds*, *→ Rechnungen*, *→ Buchhaltung* |

- **Die Adressen bleiben.** Jede Seite behält ihre Adresse (z. B. `/admin/payments`, `/admin/outgoing-payments`): Lesezeichen,
  Links in Mails und in dieser Dokumentation funktionieren weiter, und die Seite markiert den Eintrag des Menüs, zu dem sie jetzt
  gehört. Nur die Seite *Bank- und Kassakonten* von vor Paket 19 gibt es nicht mehr; ihre Adresse führt zu *Zahlungen →
  Eingänge*.
- **Die Rechte bleiben.** Jede Seite prüft die Rechte der Rolle wie bisher; ein Eintrag und ein Tab erscheinen nur, wenn man die
  Seite öffnen darf. Die Rechnungsprüfung (*Finanzen: ansehen*) sieht keinen *Kontenplan* (die Bearbeitungsansicht), kein *Buchung
  erfassen* und unter *Einstellungen* nur die Kostenstellen und Fonds, zum Lesen; eine Rolle ohne *Finanzen* sieht den Bereich
  *Buchhaltung* gar nicht. Eine Zahl an einem Eintrag zählt die
  Zahlen seiner Tabs zusammen – z. B. an *Bank* die zuzuordnenden Zahlungen und die anzusehenden Ausgänge.
- **Ohne *Buchhaltung verwenden*** bleiben nur *Rechnungen*, *Bank* und *Einstellungen*, mit den Tabs, die ohne Buchhaltung gehen.
- **Am Handy** öffnet der Knopf oben links das Menü; eine Reihe von Tabs, die breiter ist als der Bildschirm, lässt sich seitlich
  wischen.
- **Eine Buchhaltung je Installation.** Kasmin hat keine Mandanten in einer Installation: Ein Verein, der zwei getrennte
  Buchhaltungen führt (z. B. Verein und Stiftung), installiert Kasmin zweimal – auch in derselben Datenbank, mit einem anderen
  [Präfix der Tabellen](database.md#der-präfix-der-tabellen).

### Die Buchungsperiode

<a id="booking-period"></a>

Oben im Menü steht **Buchungsperiode 2027** – die Periode, in der Sie arbeiten. Voreingestellt ist die **früheste Periode, die
nicht abgeschlossen ist** (Nachtrag N1, Antwort 180) – das Jahr, das Sie noch buchen und abschließen, kommt zuerst; sind alle
abgeschlossen, die letzte Periode. Ein Klick zeigt die Perioden (die laufende und die abgeschlossenen sind markiert); die gewählte
gilt für Ihre Sitzung – andere behalten ihre, und nach dem nächsten Anmelden ist es wieder die Voreinstellung. Die **Übersicht**, die
**Berichte** (von und bis, der Stichtag der Bilanz) und die Liste der **Buchungen** öffnen mit ihr.

```text
 Buchungsperiode 2027 ▾          normal: 2026 abgeschlossen, 2027 die früheste offene
 ───────────────────────────────────────────────────────────────────
 Buchungsperiode 2026 ▾          2026 noch nicht abgeschlossen (Voreinstellung) oder gewählt
 ! Diese Periode ist vorbei (bis 31.12.2026). Übersicht, Berichte und
   Buchungen zeigen sie; gebucht wird immer in der Periode des
   Buchungsdatums.   [Zur aktuellen Periode 2027]
```

- **Eine Warnung für die Vergangenheit:** Solange die gewählte Periode vor heute endete, sagt das Menü das und bietet den Weg zur
  aktuellen Periode an. Gibt es für heute keine Periode, sagt es, dass Belege von heute erst gebucht werden, wenn sie angelegt
  ist – mit dem Link *Periode anlegen* für die Rollen, die das dürfen. Ohne jede Periode: *Es gibt noch keine Buchungsperiode*.
- **Sie wählt nur, was gezeigt wird.** Eine Buchung geht immer in die Periode ihres **Datums** – die Buchungsperiode verschiebt
  nichts. Beispiel: Am 15. Jänner 2028 schließen Sie das Jahr 2027 ab. Sie wählen *2027*: Die Übersicht zeigt die Bilanz zum
  31.12.2027, *Berichte* enden am 31.12.2027, *Buchungen* listet die Buchungen von 2027. Ein Beleg mit dem Datum 20.12.2027 geht
  nach 2027, einer vom 15.01.2028 nach 2028 – auch solange 2027 gewählt ist.
- **Eine Periode, die noch nicht begonnen hat** (z. B. *2028*, im Dezember 2027 gewählt, um ihr Budget zu planen), hat keine
  Warnung; die Berichte öffnen mit ihrer ganzen Zeit, 01.01.2028 bis 31.12.2028 (bis heute würde enden, bevor sie beginnt). Die
  Periode von heute öffnet bis heute, eine vergangene Periode bis zu ihrem letzten Tag.
- **Warum die früheste offene Periode** (N1): Im Jänner und Februar wird meist noch das alte Jahr fertig gemacht – Belege,
  Abschreibungen, der Abschluss. Beispiel am 10. Februar 2028, Perioden 2027 (offen) und 2028 (offen): Das Menü beginnt mit *2027*
  und seiner Warnung *Diese Periode ist vorbei* mit *Zur aktuellen Periode 2028*; sobald 2027 abgeschlossen ist, beginnt jede neue
  Sitzung mit *2028*.
- **Grenzen:** Die Wahl wird nicht bei der Person gespeichert (eine neue Sitzung beginnt mit der Voreinstellung); REST und MCP
  haben keine Buchungsperiode – sie nennen in jedem Aufruf die Periode oder die Tage, wie bisher.

## Buchhaltung verwenden – oder nur Rechnungen

*Finanzen → Einstellungen → Buchhaltung → Buchhaltung verwenden* (standardmäßig ein). Manche Vereine führen ihre
Bücher in einem anderen Programm und wollen von Kasmin nur die Rechnungen. **Aus**geschaltet stellt Kasmin nur Rechnungen:

| Bleibt | Fällt weg (Seiten, REST, MCP) |
|---|---|
| Rechnungen, Gutschriften, Mahnungen, Zahlungen, Rückzahlungen, Guthaben, das Rechnungsarchiv, die Rechnungseinstellungen, der Bankimport der Zahlungseingänge | Perioden, Buchungen, Kontenplan, Kostenstellen, Fonds, Budgets, Abschluss, Berichte, Berichtspaket und Export, Bank- und Kassakonten, Auslagen (auch im Portal), Vorschüsse, Pauschalen, Lieferant:innen und Eingangsrechnungen, Anlagen, Anzahlungen, Zahlungsausgänge, *Zahlung auf ein anderes Konto buchen* |

- **Es wird nichts gebucht, auch nicht im Hintergrund**: keine Periode, keine Eröffnung, keine nächtliche Buchung. Die Felder Ertragskonto
  und Kostenstelle von Raten, Mitgliedschaftsarten, Einzelrechnungen und Reihen sind ausgeblendet; die Statistik zeigt Einnahmen und
  Ermäßigungen, aber keine Kosten (die kommen aus den Buchungen).
- Der **Bankimport** übernimmt nur die Zahlungseingänge; die Ausgangszeilen des Auszugs werden übersprungen (es gibt keinen
  Bankabgleich, dem sie zugeordnet werden könnten). Später eingeschaltet, bringt ein neuer Import derselben Datei sie herein – die
  Zahlungen werden nicht doppelt übernommen.
- Rechnungsnummern sind in den Rechnungseinstellungen frei einstellbar (Format, nächste Nummer, Zähler je Jahr), so passen sie zu den
  Nummern des anderen Programms.
- Die Schalter *Kostenstellen verwenden*, *Fonds verwenden* und *Budgets verwenden* der Buchhaltungs-Einstellungen sind ausgeblendet, solange sie aus ist.

```text
 Buchhaltung verwenden: aus ───────► Rechnungen, Zahlungen, Rückzahlungen wie immer; nichts wird gebucht
        │ einschalten
        ▼
 Finanzen → Perioden → Neue Periode (z. B. ab 01.04.2027)
        │  Kasmin bucht jeden Beleg ab dem 01.04.2027
        │  und legt die Eröffnung an, was an diesem Tag offen war
        ▼
 die Buchhaltung läuft; ausschalten geht nicht mehr, sobald etwas gebucht ist
```

**Später einschalten:** die erste Periode anlegen. Kasmin bucht jede Rechnung, Gutschrift, Zahlung und Rückzahlung ab ihrem Beginn und
legt die **Eröffnung** dessen an, was am Starttag offen ist (siehe [Start der Buchhaltung](#start-der-buchhaltung-die-eröffnung)) –
genauso wie bei einem Verein, der mit Kasmin beginnt. Gibt es schon eine Periode (sie hatte keine Buchungen, als die Buchhaltung
ausgeschaltet wurde), bucht das Einschalten sofort, was wartet.

**Ausschalten** geht nur, solange **nichts gebucht** ist – die Bücher dürfen nie eine Lücke haben, und die Daten bleiben – und solange
keine Auslage (eingereicht oder freigegeben) und keine Eingangsrechnung offen ist, weil sie niemand bearbeiten könnte, solange sie aus
ist. Sonst sagt der Schalter, warum. Jede Änderung steht im Protokoll (*accounting.use_changed* mit altem und neuem Wert).

**Wie sich Auslagen und Eingangsrechnungen verhalten, solange sie aus ist:** Es gibt sie nicht. Das Portal hat keine Seite *Auslagen*;
schon eingetragene Auslagen bleiben gespeichert und kommen zurück, wenn die Buchhaltung eingeschaltet wird. Die REST-Endpunkte antworten
mit `409` und dem Grund.

## Grundbegriffe

| Begriff | Beantwortet | Beispiel |
|---|---|---|
| **Konto** | *was* gebucht wurde | Verpflegung, Bank, Mitgliedsbeiträge |
| **Kostenstelle** | *wofür* | Ferienlager, Alumni-Wochenende, Allgemein |
| **Fonds** | *wem das Geld* über die Jahre gehört | Fonds Ferienlager, Allgemeiner Fonds |

Konten der Art *Vermögen* (Bank, Kasse, Forderungen) sagen, **wo das Geld liegt**; Fonds sind Teil des **Eigenkapitals** und
sagen, **wofür es gehört**. Beide Seiten sind gleich groß, aber unabhängig voneinander – das Geld des Fonds Ferienlager kann
teils auf der Bank, teils in der Kasse liegen:

| Wo liegt es? | | Wofür gehört es? | |
|---|---|---|---|
| Bank | 6.000 | Fonds Ferienlager | 5.200 |
| Kasse | 200 | Fonds Wochenende | 1.200 |
| Offene Rechnungen | 300 | | |
| Offene Auslagen | −100 | | |
| **Summe** | **6.400** | **Summe** | **6.400** |

Darum ist der Stand eines Fonds nicht der Stand eines Kontos: Offene Rechnungen und noch nicht erstattete Auslagen zählen mit.

**Systemkonten** sind die Konten, auf die Kasmin selbst bucht (Bank, Kasse, Forderungen, Ungeklärte Zahlungen, Verbindlichkeiten
aus Lieferungen, Geleistete Anzahlungen, Abschreibungen …); ihre Namen lassen sich ändern. Ein Update, das ein neues bringt,
schaut zuerst bei den eigenen Konten: Eines mit seinem Standardnamen (deutsch oder englisch) und seiner Art wird das Systemkonto,
mit seinen Buchungen – z. B. ein eigenes Vermögenskonto *Geleistete Anzahlungen* aus einer früheren Version. Nur wenn es keines
gibt, legt Kasmin das Konto in der Sprache der Installation an (mit einer Nummer, wenn ein Konto anderer Art den Namen hat, z. B.
*Erhaltene Anzahlungen 2*). Das Konto *Guthaben* hieß bis 0.33 *Guthaben von Familien*; eine bestehende Installation behält den
Namen, bis Sie ihn ändern. Guthaben gehören der zahlenden Person (siehe [Familien](families.md#wer-zahlt)).

## Kontenplan

<a id="chart-of-accounts"></a>

*Finanzen → Übersicht* (seit Paket 19; bis 19b hieß die Seite *Kontenplan*) zeigt die Konten so, wie Vereine sie aus ihrer
Buchhaltung kennen: **zwei Spalten nebeneinander**, für die oben gewählte Periode – zuerst die
[Buchungsperiode](#booking-period) des Menüs.

- **Erfolgsrechnung:** links *Aufwände*, rechts *Erträge* – was in der Periode herein- und hinausging (ohne den Abschluss). Unter
  beiden das **Ergebnis**: *Überschuss* oder *Fehlbetrag*.
- **Bilanz:** links *Vermögen* (Aktiva), rechts *Verbindlichkeiten* und *Eigenkapital* mit den Fonds (Passiva) – die Stände am letzten
  Tag der Periode, mit dem noch nicht abgeschlossenen Ergebnis als eigener Zeile und den Summen *Summe Aktiva* und *Summe Passiva*,
  die immer gleich sind (eine rote Zeile *Differenz* zeigte einen Fehler).

Unter jeder der fünf festen Arten stehen die Konten in **Gruppen**, eine Ebene tief, jede mit ihrer Summe – zum Beispiel:

```text
 Erfolgsrechnung 2027
 Aufwände                              │ Erträge
   Veranstaltungen                     │   Mitglieder und Spenden
     Unterkunft             4.200,00   │     Mitgliedsbeiträge      3.000,00
     Verpflegung            1.300,00   │     Spenden                1.000,00
     Bus                    1.500,00   │   Summe Mitglieder u. Sp.  4.000,00
   Summe Veranstaltungen    7.000,00   │   Veranstaltungen
   Verwaltung                          │     Einnahmen aus Veranst. 6.000,00
     Versicherungen           400,00   │   Summe Veranstaltungen    6.000,00
   Summe Verwaltung           400,00   │
 Summe Aufwände             7.400,00   │ Summe Erträge             10.000,00
 Überschuss: 2.600,00

 Bilanz am 31.12.2027
 Aktiva                                │ Passiva
   Flüssige Mittel                     │   Kurzfristige Verbindlichkeiten
     Bank                   6.700,00   │     Verbindlichkeiten      1.000,00
     Kasse                    200,00   │   Summe Kurzfr. Verb.      1.000,00
   Summe Flüssige Mittel    6.900,00   │   Fonds und Eigenkapital
   Anlagevermögen                      │     Fonds (Eigenkapital)   4.500,00
     Zelte                  1.200,00   │       davon Allg. Fonds    2.500,00
   Summe Anlagevermögen     1.200,00   │       davon Zeltfonds      2.000,00
                                       │   Summe Fonds und EK       4.500,00
                                       │   Nicht abgeschl. Ergebnis 2.600,00
 Summe Aktiva               8.100,00   │ Summe Passiva              8.100,00   ← immer gleich
```

Ein Klick auf ein Konto öffnet sein **Kontoblatt** für die Periode (*Berichte → Kontoblatt* mit den Tagen der Periode). Inaktive
Konten fehlen, solange sie keinen Stand haben. Die Seite **Bank- und Kassakonten** gibt es nicht mehr (Paket 19): Die Stände der
Bank- und Kassakonten stehen in der Gruppe *Flüssige Mittel* der Aktiva, ihr Kontoblatt ist einen Klick entfernt, und der Vergleich
mit dem Kontoauszug steht auf der Seite des Bankimports – siehe [Stände von Bank und Kasse](#money-accounts).

### Gruppen

Jedes Konto gehört zu genau einer Gruppe seiner Art; eine Gruppe gehört für immer zu einer Art. Eine neue Installation hat diese
Gruppen (Namen in der Sprache der Installation; alle lassen sich umbenennen, sortieren, ergänzen und leer löschen):

| Art | Gruppen und die Konten von Kasmin darin |
|---|---|
| Vermögen | **Flüssige Mittel** (Bank, Kasse) · **Umlaufvermögen** (Forderungen, Vorschüsse, Sonstige Forderungen, Geleistete Anzahlungen) · **Anlagevermögen** (Ausstattung) |
| Verbindlichkeiten | **Kurzfristige Verbindlichkeiten** (Verbindlichkeiten aus Lieferungen, Verbindlichkeiten, Offene Auslagen, Guthaben) · **Abgrenzungen und ungeklärte Posten** (Erhaltene Anzahlungen, Ungeklärte Zahlungen) |
| Eigenkapital | **Fonds und Eigenkapital** (Fonds (Eigenkapital)) |
| Erträge | **Mitglieder und Spenden** (Mitgliedsbeiträge, Spenden) · **Veranstaltungen** (Einnahmen aus Veranstaltungen, Stornogebühren, Gewährte Ermäßigungen) · **Weitere Erträge** (Mahngebühren, Zinsen, Sonstige Einnahmen, Erlöse aus Anlagenverkäufen) |
| Aufwände | **Veranstaltungen** (Unterkunft, Verpflegung, Fahrtkosten, Material, Programm und Aktivitäten, Team) · **Verwaltung** (Werbung, Versicherungen, Software und Website, Porto, Bankspesen, Sonstige Ausgaben) · **Abschreibungen und Umlagen** (Abschreibungen, Buchwert ausgeschiedener Anlagen, Interne Umlagen) |

Der Name einer Gruppe ist innerhalb ihrer Art eindeutig – *Veranstaltungen* kann eine Gruppe der Erträge und eine der Aufwände
sein. **Das Update auf Paket 19** ordnet jedes Konto einer bestehenden Installation einer Gruppe zu: die Konten von Kasmin (über
ihren internen Schlüssel oder ihren Standardnamen auf Deutsch oder Englisch) den Gruppen oben, eigene Konten einer Gruppe
**Allgemein** ihrer Art – verschieben Sie sie danach. Die Reihenfolge der Konten bleibt.

Die Berichte folgen den Gruppen: **Erfolgsrechnung**, **Bilanz**, **Einnahmen-Ausgaben-Rechnung**, **Vermögensübersicht** und
**Budget** zeigen jede Gruppe mit ihren Konten und einer Zeile *Summe &lt;Gruppe&gt;*; Gruppen, deren Konten alle 0 sind, fehlen.

**Fonds.** Die Fonds (Töpfe des Eigenkapitals, siehe [Fonds](#funds)) sind keine Konten: Sie stehen einzeln unter dem Konto
*Fonds (Eigenkapital)* (*davon Allgemeiner Fonds …*), nicht als eigene Gruppen. Ein Verein mit vielen Fonds trennt sie über die
Fonds selbst; Gruppen des Eigenkapitals sind für andere Eigenkapitalkonten (z. B. eines für eine Rücklage).

### Kontenplan bearbeiten

*Finanzen → Kontenplan* (Rollen, die *Finanzen* bearbeiten dürfen; auch *Übersicht → Kontenplan bearbeiten*) listet je Art
ihre Gruppen mit ihren Konten:

```text
 Aufwände                                                         [+ Gruppe]
 ⠿ Veranstaltungen                                ↑ ↓  ✎  🗑
   ⠿ Unterkunft         12 Buchungen   [✓] Aktiv   ↑ ↓  ✎
   ⠿ Verpflegung        31 Buchungen   [✓] Aktiv   ↑ ↓  ✎
   ⠿ Bus                 0 Buchungen   [ ] Aktiv   ↑ ↓  ✎  🗑
   + Konto erstellen
 ⠿ Verwaltung                                     ↑ ↓  ✎
   …
```

- **Sortieren per Drag & Drop:** Ziehen Sie eine Gruppe oder ein Konto am Griff ⠿ – ein Konto auch in eine andere Gruppe **derselben
  Art** (in eine Gruppe einer anderen Art geht es nicht). Mit der Tastatur oder am kleinen Bildschirm tun die Pfeile ↑ ↓ dasselbe,
  Schritt für Schritt: Oben in einer Gruppe schiebt ↑ das Konto ans Ende der Gruppe davor, unten ↓ an den Anfang der Gruppe danach.
  Das Feld *Sortierung* früherer Versionen gibt es nicht mehr: Die Reihenfolge kommt von hier.
- **Aktiv:** Das Häkchen schaltet ein Konto ein und aus. Inaktive Konten sind in der Übersicht (solange sie keinen Stand haben) und
  in jeder Auswahl eines Kontos (Buchungen, Auslagen, Mitgliedsarten …) ausgeblendet; ihre Buchungen bleiben. *Nur aktive Konten
  anzeigen* blendet sie auch hier aus.
- **Buchungen** zeigt, wie viele Buchungen ein Konto hat. Ein Konto mit Buchungen oder ein Systemkonto lässt sich nicht löschen –
  schalten Sie es stattdessen inaktiv; den Mistkübel gibt es nur, wo Löschen geht.
- **Konto anlegen** am Ende einer Gruppe fragt nur den **Namen** (und die Nummer, wenn Nummern verwendet werden): Die Art ist die
  der Gruppe, das Konto steht am Ende der Gruppe und ist aktiv. **+ Gruppe** fügt einer Art eine Gruppe hinzu, an ihrem Ende.
- **✎** bei einem Konto ändert Namen, Nummer, Gruppe (eine Gruppe einer anderen Art ändert die Art), Geldkonto und IBAN (Vermögen),
  die Standard-Kostenstelle (Erträge und Aufwände) und aktiv. ✎ bei einer Gruppe benennt sie um; gelöscht wird eine Gruppe nur, solange
  sie leer und nicht die letzte ihrer Art ist.

**Die Art eines Kontos bleibt** (seit 145B), solange es ein Systemkonto ist, Buchungen hat, oder eine Mitgliedsart, eine Rate einer
Veranstaltung, eine Pauschale, ein Budget, ein noch nicht gebuchter Beleg, ein noch nicht zugeordneter Ausgang eines Kontoauszugs,
eine SEPA-Datei, ein Vorschuss oder die Zahlung einer Eingangsrechnung es nennt – sie würden auf ein Konto der falschen Art buchen. Das Formular bietet dann nur die Gruppen derselben Art an und sagt, warum; REST antwortet `422` mit dem Grund, z. B. *Die Art
lässt sich nicht ändern, solange Mitgliedsarten ihre Beiträge auf dieses Konto buchen (Jugend). Wählen Sie dort zuerst ein anderes
Ertragskonto.*

### Kontonummern

*Finanzen → Einstellungen → Buchhaltung → Kontonummern verwenden* ist in einer neuen Installation **aus**: Der
Kontenplan arbeitet nur mit Namen – kein Feld *Nummer*, keine Nummer vor dem Namen. Schalten Sie es ein, wenn Ihre Steuerberatung
die Buchungen in eine Buchhaltungssoftware übernimmt (der [Export](#export-für-die-steuerberatung) im Aufbau *BMD/DATEV* braucht die
Kontonummern aus deren Kontenplan); dann hat jedes Konto das Feld *Nummer*, die Listen zeigen sie vor dem Namen, und die Übersicht
kann innerhalb jeder Gruppe **nach Kontonummer sortieren**. Eingetragene Nummern bleiben gespeichert, solange es aus ist. Das Update
auf Paket 19 schaltet es ein, wo Konten schon Nummern haben.

### Grenzen

- Eine Ebene Gruppen – keine Gruppen in Gruppen; die fünf Arten sind fest.
- Fonds werden nicht gruppiert (siehe oben).
- Die Übersicht zeigt eine Periode; für einen Tag dazwischen gibt es die Berichte *Bilanz* und *Vermögensübersicht*.

REST und MCP: `GET /accounting/account-groups` (`list_account_groups`, mit `period` auch Stände und Summen),
`POST|PATCH|DELETE /accounting/account-groups` (`create_account_group`, `update_account_group` – Name, `sort`, `accounts` in ihrer
neuen Reihenfolge –, `delete_account_group`), das Konto mit `group` – siehe [API](api.md).

## Perioden

<a id="periods"></a>

Eine Periode ist ein Zeitraum, z. B. 19. Oktober bis 18. Oktober, damit ein im Herbst verrechneter Mitgliedsbeitrag zum Jahr des
nächsten Ferienlagers gehört. *Finanzen → Perioden → Neue Periode*: Die erste Periode startet die
Buchhaltung; jede weitere folgt lückenlos auf die vorige und übernimmt deren aktive Kostenstellen und Umlageschlüssel – ihr Budget nur,
wenn *Budgets der vorigen Periode übernehmen* angekreuzt ist ([Budget](#budget-der-vorigen-periode-übernehmen); das Kästchen gibt es
nur, solange [Budgets verwendet werden](#budgets-verwenden)).

**Kasmin legt nie selbst eine Periode an** – weder für eine eingegebene Buchung noch für eine Rechnung, Zahlung oder Auslage.
Legen Sie die nächste Periode rechtzeitig an, z. B. einige Wochen bevor die aktuelle endet. Warum: Perioden (Name, Länge, aktive
Kostenstellen, Umlageschlüssel) sind eine Entscheidung der Kassierin bzw. des Kassiers, und ein Tippfehler im Datum (2072 statt 2027)
darf nie Jahre an Perioden anlegen.

### Zu welcher Periode ein Datum gehört

Überall, wo ein Datum eingegeben wird, das gebucht wird – *Neue Buchung*, *Geld in einen anderen Fonds umbuchen*, *Stornieren*,
Freigeben (*Gebucht am*) und Auszahlen von Auslagen, Ausgeben und Abrechnen von Vorschüssen, eine Zahlung auf ein anderes Konto
buchen, eine Eingangsrechnung eintragen, bezahlen und stornieren –, zeigt Kasmin direkt unter dem Feld schon beim Eintippen, zu welcher Periode der Tag gehört, z. B. *Periode „2027“:
01.01.2027 – 31.12.2027*. Ein Tag, an dem nicht gebucht werden kann, ist sofort ein Fehler, noch vor dem Speichern, und die Meldung
nennt die betroffene Periode mit Beginn und Ende:

| Der Tag liegt … | Meldung (Beispiel) | Was tun |
|---|---|---|
| vor der ersten Periode | *Der 12.10.2026 liegt vor der ersten Periode „2027“ (19.10.2026 – 18.10.2027). Wählen Sie einen Tag ab dem 19.10.2026 oder legen Sie zuerst eine frühere Periode an …* | einen späteren Tag wählen oder eine Periode vor der ersten anlegen (nur solange diese offen ist) |
| nach der letzten Periode | *Der 03.01.2028 liegt nach der letzten Periode „2027“ (01.01.2027 – 31.12.2027). Legen Sie zuerst die nächste Periode an …* | die nächste Periode anlegen |
| in einer abgeschlossenen Periode | *Die Periode „2026“ (01.01.2026 – 31.12.2026) ist abgeschlossen. Öffnen Sie sie zuerst wieder, um darin zu buchen.* | einen Tag in einer offenen Periode wählen oder die Periode wiedereröffnen |
| es gibt noch gar keine Periode | *Für den 03.01.2028 gibt es noch keine Periode: Die Buchhaltung beginnt mit ihrer ersten Periode …* | die erste Periode anlegen |

Beim Speichern prüft Kasmin dasselbe, und die REST-API und MCP antworten mit derselben Meldung (HTTP 422). Vor dem Buchen kann ein
Programm oder ein KI-Assistent `GET /accounting/booking-date?date=2028-01-03` fragen (MCP `check_booking_date`); die Antwort enthält
`bookable`, die Periode und die Meldung.

Das Datum eines **Belegs** – der Tag einer Zahlung (*Zahlung erfassen*) oder einer Rückzahlung (*Zurückgezahlt*) – wird nie
abgelehnt, denn der Beleg wird in jedem Fall gespeichert (siehe nächster Abschnitt). Für so einen Tag zeigt das Feld den Grund als
Warnung: *… Es wird trotzdem gespeichert: Kasmin bucht es, sobald der Tag in einer offenen Periode liegt.*

### Belege warten auf ihre Periode

Jede Buchung braucht eine **offene Periode an ihrem Tag**. Was passiert, wenn es keine gibt, hängt davon ab, wer bucht:

| Wer bucht | Keine offene Periode am Tag | Dann |
|---|---|---|
| Sie geben es ein: eine Buchung, eine Fonds-Umbuchung, ein Storno, Freigeben oder Auszahlen einer Auslage, Ausgeben oder Abrechnen eines Vorschusses | sofort abgelehnt, nichts ändert sich; die Meldung nennt die betroffene Periode mit ihren Daten | einen anderen Tag wählen oder zuerst die Periode anlegen (wiedereröffnen) |
| Kasmin, aus einem Beleg: Rechnung, Gutschrift, Zahlung, Rückzahlung | der Beleg wird **trotzdem gespeichert** (eine Rechnung wird ausgestellt, eine Zahlung macht die Rechnung bezahlt), seine Buchung **wartet**; die Administration bekommt die Systemmeldung *Eine Buchung ist fehlgeschlagen* mit dem Grund und einem Link zu den Buchungsperioden | die fehlende Periode anlegen (oder die abgeschlossene wiedereröffnen): Kasmin bucht die wartenden Belege |
| Sie erfassen eine Eingangsrechnung, ihre Zahlung oder ihre Stornierung | nach der letzten Periode oder in einer abgeschlossenen: sofort abgelehnt; **vor der ersten Periode**: gespeichert, nicht gebucht (gehört in die Zeit davor, siehe [Eingangsrechnungen](supplier-invoices.md)) | einen anderen Tag wählen oder zuerst die Periode anlegen (wiedereröffnen) |

```
 03.01.2028  Zahlung über 300,00 wird erfasst
              │  letzte Periode: „2027“ (01.01.2027 – 31.12.2027)
              ▼
 nicht gebucht: „Der 03.01.2028 liegt nach der letzten Periode „2027“ (01.01.2027 – 31.12.2027) …“
              │  die Zahlung ist gespeichert, die Rechnung bezahlt, die Systemmeldung verlinkt die Buchungsperioden
              ▼
 10.01.2028  Neue Periode „2028“ (01.01.2028 – 31.12.2028)
              │  Kasmin bucht jeden Beleg dieser Tage, der gewartet hat
              ▼
 Buchung „Zahlung …“ am 03.01.2028: Bank 300,00 an Forderungen 300,00 – Systemmeldung erledigt
```

- **Die Periode fehlt** (das Jahr hat begonnen, aber niemand hat die Periode angelegt): *Finanzen → Perioden → Neue Periode*. Das Anlegen bucht sofort jeden wartenden Beleg ihrer Tage. Wird das Ende der letzten Periode
  nach hinten oder der Beginn der ersten nach vorne verschoben (*Name und Daten ändern*), bucht Kasmin genauso die Belege der Tage,
  die sie jetzt abdeckt.
- **Die Periode ist abgeschlossen** (z. B. eine Zahlung mit einem Datum in einem schon abgeschlossenen Jahr): Kasmin verschiebt die
  Buchung nie selbst auf einen anderen Tag. Gehört der Beleg in dieses Jahr, öffnen Sie die Periode wieder und verwenden Sie
  *Fehlende Belege buchen*; sonst bleibt er ungebucht.
- *Fehlende Belege buchen* (*Buchungsperioden*; auch REST `POST /accounting/book-documents` und MCP `book_documents`) bucht alles,
  was wartet, ab der ersten Periode. Kasmin versucht es außerdem jede Nacht (als Alternative auf der Kommandozeile:
  `php artisan kasmin:book-documents`). Jeder Beleg wird nur einmal gebucht, es kann also jederzeit laufen.

Grenze: Solange eine Periode fehlt, stehen die Belege ihrer Tage in keinem Bericht – legen Sie die Periode rechtzeitig an.

#### Eine Umbuchung wartet mit ihrem eigenen Tag

Manche Buchungen einer Zahlung entstehen nicht am Zahlungstag, sondern an dem Tag, an dem ihr Geld **weiterwandert**: Sie wird einer
Rechnung zugeordnet (*Ungeklärte Zahlungen* an *Forderungen*), aufgeteilt, wird zum Guthaben, oder ihre Rechnung wird storniert. Hat
dieser Tag noch keine offene Periode (typisch in den ersten Tagen eines Jahres, bevor die neue Periode angelegt ist), wartet die
Umbuchung wie ein Beleg – und **Kasmin merkt sich ihren Tag** (seit 0.42). Das Anlegen der Periode bucht die Umbuchung mit dem Tag, an
dem sie gemacht wurde, nicht mit dem Tag, an dem die Periode entsteht:

```
 22.12.2027  Zahlung über 300,00 kommt an, noch unklar wofür
              │  Bank 300,00 an Ungeklärte Zahlungen 300,00          (Periode 2027)
              ▼
 05.01.2028  die Kassierin ordnet sie der Rechnung 2027-031 zu
              │  noch keine Periode 2028: nicht gebucht, Kasmin merkt sich „05.01.2028“ bei der Zahlung
              ▼
 08.01.2028  nächtlicher Lauf: noch immer keine Periode – nichts ändert sich, der Tag bleibt 05.01.2028
              ▼
 12.01.2028  Neue Periode „2028“
              │
              ▼
 Buchung „Zahlung vom 22.12.2027, …: jetzt …“ am 05.01.2028: Ungeklärte Zahlungen 300,00 an Forderungen 300,00
```

| Lage | Tag der Umbuchung |
|---|---|
| der Tag der Änderung hat eine offene Periode | dieser Tag, sofort (wie bisher) |
| die Periode des Tages wird später angelegt | **der Tag der Änderung** (bei der Zahlung gemerkt) |
| die Zahlung ändert sich erneut, während sie wartet | der Tag der **letzten** Änderung: eine Buchung bringt das Geld dorthin, wo es jetzt ist |
| der gemerkte Tag liegt in einer inzwischen **abgeschlossenen** Periode | heute (Kasmin bucht nie in eine abgeschlossene Periode) |
| Buchung auf ein anderes Konto (*Auf ein anderes Konto buchen*) | der dafür gewählte Tag, wie immer |

So stimmen die offenen Posten je Person und die *Ungeklärten Zahlungen* an jedem Tag des neuen Jahres, sobald die Periode existiert –
ein Bericht zum 10. Jänner zeigt die Rechnung als bezahlt seit 5. Jänner. Die REST-API zeigt den Tag, mit dem eine Umbuchung wartet,
als `move_due_on` der Zahlung (`GET /payments`, MCP `list_payments`; null, wenn nichts wartet). **Grenzen:** Ändert sich eine Zahlung
mehrmals, während sie wartet (z. B. erst der einen, dann einer anderen Rechnung zugeordnet), wird nur ihr letzter Stand gebucht, mit dem
Tag der letzten Änderung. Umbuchungen, die schon vor dem Update auf 0.42 gewartet haben, haben keinen gemerkten Tag: Sie werden wie
bisher am Tag gebucht, an dem die Periode angelegt wird.

Wird die erste Periode angelegt – oder ihr Beginn nach vorne verschoben –, bucht Kasmin jede Rechnung, Gutschrift, Zahlung und
Rückzahlung ab ihrem Beginn und legt für das Ältere die **Eröffnung der offenen Posten** an (nächster Abschnitt).

Die erste Periode kann nicht nach ihrer ersten Buchung beginnen und die letzte nicht vor ihrer letzten Buchung enden: Keine Buchung
darf ohne Periode bleiben. Eine Periode vor einer abgeschlossenen lässt sich erst nach deren Wiedereröffnung anlegen.

## Start der Buchhaltung: die Eröffnung

Der erste Tag der ersten Periode ist der **Start der Buchhaltung**. Belege von davor – Rechnungen, Gutschriften, Zahlungen,
Rückzahlungen, Auslagen – gehören zur Zeit davor (zur bisherigen Buchhaltung) und werden nicht einzeln gebucht. Was von ihnen am
Starttag noch **offen** ist, bucht Kasmin selbst als eine **Eröffnungsbuchung**, mit dem Datum des Starttags, vom System angelegt
(ohne Person), von der Art *Eröffnung*:

| Offener Posten am Starttag | Aus | Konto, je Person |
|---|---|---|
| was von Rechnungen von vor dem Start noch zu zahlen ist | Rechnungen und Gutschriften, abzüglich ihrer Zahlungen von vor dem Start | *Forderungen* der zahlenden Person |
| noch nicht verwendete Guthaben | Überzahlungen, Zahlungen stornierter Rechnungen, abzüglich Rückzahlungen von vor dem Start | *Guthaben* der zahlenden Person |
| noch nicht zugeordnete Zahlungen | Bankimport von vor dem Start | *Ungeklärte Zahlungen* |
| noch zu erstattende Auslagen | Auslagen mit einem Beleg von vor dem Start, eingereicht oder freigegeben und nicht vor dem Start ausbezahlt (oder gespendet) | *Offene Auslagen* der Person |

Die Gegenzeile ist der **Allgemeine Fonds** (das freie Eigenkapital). Jede Zeile nennt die Belege, aus denen sie kommt, z. B.
*Rechnung R12, Zahlung 15.09.2026 Alex Ash*. Nicht in der Eröffnung: die Stände der Bank- und Kassakonten, die Fonds und alles, wofür
Kasmin keine Belege hat – tragen Sie sie in die [Eröffnungsbilanz](#opening-balance) ein (seit Paket 19; davor als Buchung am
Starttag). Ebenfalls nicht darin, obwohl Kasmin sie kennt: was von [Eingangsrechnungen](supplier-invoices.md) von vor dem Start noch
offen ist, und der Buchwert zu Beginn der [Anlagen](fixed-assets.md) – tragen Sie auch sie in die Eröffnungsbilanz ein
(*Verbindlichkeiten aus Lieferungen*, *Ausstattung (Anlagen)*).
Auslagen gegen einen Vorschuss sind nicht in der Eröffnung (der Vorschuss rechnet sie ab).

**Wann:** gleich beim Anlegen der ersten Periode, wenn ihr Starttag gekommen ist; bei einer ersten Periode, die in der Zukunft
beginnt, am Starttag (durch den Nachtlauf, *Fehlende Belege buchen* oder die nächste Buchung). Die Eröffnung wird über die Belege
korrigiert, nie in der Buchungsliste storniert.

### Eröffnungsbilanz

<a id="opening-balance"></a>

Was der Verein **am Starttag hatte und schuldete** – die Stände von Bank und Kasse, Ausstattung, Schulden, die Fonds – wird in
**einem Formular** eingetragen: *Kontenplan → Eröffnungsbilanz bearbeiten* (seit Paket 19, 118; auch von den Perioden aus). Meist
sind das die Schlusszahlen der bisherigen Buchhaltung, z. B. ihre Vermögensübersicht des Vorjahres.

```text
 Eröffnungsbilanz am 01.01.2027
 Aktiva                                │ Passiva
   Bank                 [ 6.000,00 ]   │   Verbindlichkeiten aus Lieferungen [   300,00 ]
   Kasse                [   200,00 ]   │   Verbindlichkeiten          [ 1.000,00 ]
   Ausstattung          [ 1.500,00 ]   │   Guthaben (aus den Belegen)       80,00
   Forderungen (aus den Belegen) 120,00│   Allgemeiner Fonds          [ 5.000,00 ]
                                       │   Zeltfonds                  [ 1.500,00 ]
 Summe Aktiva             7.820,00     │ Summe Passiva                 7.880,00
 → Aktiva und Passiva unterscheiden sich um −60,00. Die Differenz geht auf den Allgemeinen Fonds: Er hat dann 4.940,00.
```

- Ein Feld je Konto der **Aktiva** und der **Passiva** in der Reihenfolge des Kontenplans und eines je **Fonds** (nur der Allgemeine
  Fonds, solange *Fonds verwenden* aus ist – und jeder andere Fonds, der in der Eröffnung etwas hat, damit sein Betrag nicht als
  Differenz gilt). Beträge so, wie man sie tippt: `6000`, `6.000,00`, `6,000.00`; negativ mit Minus; ein leeres Feld ist 0. Ein Feld,
  das kein Betrag ist (z. B. `6.000,00 EUR`), wird beim Buchen mit dem Namen seiner Zeile abgelehnt – gebucht wird dann nichts.
- Die Seite rechnet **beim Tippen** mit und sagt, ob es aufgeht. Wenn nicht, geht die **Differenz auf den Allgemeinen Fonds** – der
  Hinweis sagt, wie viel er dann hat. Im Beispiel ist der eingetragene Allgemeine Fonds um 60,00 zu hoch: Er wird mit 4.940,00 gebucht.
- Zeilen mit **aus den Belegen** sind die offenen Posten, die Kasmin am Starttag selbst findet (Forderungen, Guthaben, Ungeklärte
  Zahlungen, Offene Auslagen, Vorschüsse, siehe oben): nur angezeigt, korrigiert über ihre Belege. Anzahlungen für spätere
  Veranstaltungen (*Geleistete Anzahlungen*, *Erhaltene Anzahlungen*) werden hier nicht eingetragen.
- **Eröffnungsbilanz buchen** bucht nur, was sich gegenüber dem, was die Eröffnung schon enthält, **geändert** hat – als **eine
  Buchung der Art *Eröffnung*** am Starttag, Text *Eröffnungsbilanz 01.01.2027*, mit der Person, die gebucht hat, und einem Eintrag im
  Protokoll (jede Zeile alt → neu). Unverändert noch einmal gespeichert, wird nichts gebucht. Eine spätere Korrektur bucht nur ihre
  Differenz, so bleibt jede Änderung im Journal – nie wird still überschrieben:

```text
 1. Speichern  Bank 6.000 · Kasse 200 · Ausstattung 1.500 | Verb. a. L. 300 · Verbindlichkeiten 1.000 · Allg. Fonds 4.940 · Zeltfonds 1.500
 2. Speichern  die Bank hatte 6.500,00, sonst alles gleich:
               Bank 500,00 an Fonds (Eigenkapital) / Allgemeiner Fonds 500,00    → der Allgemeine Fonds hat 5.440,00
```

- **Änderbar, solange die erste Periode offen ist.** Danach zeigt die Seite die Eröffnungsbilanz nur noch an (öffnen Sie die erste
  Periode wieder, um sie zu korrigieren). Ohne Buchhaltung (*nur Rechnungen*) gibt es die Seite nicht.
- **Die Eröffnung enthält** jede Buchung der Art *Eröffnung* am Starttag: die Eröffnung aus den Belegen, die hier gemachten Buchungen
  und Eröffnungsbuchungen, die in früheren Versionen von Hand eingegeben wurden. Was eine solche Buchung auf einem Konto hat, das hier
  kein Feld hat (z. B. ein Ertragskonto), bleibt, wie es ist: Es gilt weder als Differenz, noch wird es noch einmal gebucht.
- **Vor dem Starttag:** Die Eröffnungsbilanz lässt sich eintragen, sobald es die erste Periode gibt, auch vor ihrem ersten Tag. Die
  Eröffnung aus den Belegen kommt wie oben beschrieben am Starttag dazu und fügt ihre offenen Posten (und deren Gegenbuchung auf dem
  Allgemeinen Fonds) hinzu; das Formular noch einmal zu speichern, bucht dann nichts.
- **Der Start verschiebt sich:** Bekommt die erste Periode einen anderen ersten Tag (nur, solange nichts abgeschlossen ist), wandern die
  am alten Starttag eingegebenen Eröffnungsbuchungen auf den neuen (Protokoll *Eröffnungsbilanz verschoben*) – die Eröffnungsbilanz
  ist immer die des ersten Tags; die Eröffnung aus den Belegen wird neu gemacht.
- Verbindlichkeiten aus Lieferungen, die hier eingetragen werden, sind ein Betrag; um sie je Lieferant:in zu führen (Bericht *Offene
  Posten*), buchen Sie sie stattdessen als Buchung der Art *Eröffnung* am Starttag mit der Lieferant:in in jeder Zeile.

REST und MCP: `GET /accounting/opening-balance` (`get_opening_balance`), `PUT /accounting/opening-balance` mit `values` (Schlüssel
einer Zeile → Betrag) und auf Wunsch `preview: true` (`set_opening_balance`) – siehe [API](api.md).

### Spätere Änderungen werden vom Startstand aus gebucht

Für jeden Beleg von vor dem Start merkt sich Kasmin, wie er stand, als die Eröffnung angelegt wurde – seinen **Startstand** –, und
behandelt ihn als schon gebucht. Eine spätere Änderung bucht nur noch den Unterschied, an dem Tag, an dem sie passiert. So stimmen die
offenen Posten, und auch die Bank und das Ergebnis der neuen Periode:

```
 Zeit davor                      │ Start (19.10.)      │ die neue Periode
 ────────────────────────────────┼─────────────────────┼────────────────────────────────────────────────
 10.09. Rechnung R12 300,00      │                     │ 10.11. storniert: Gutschrift R31
 15.09. bezahlt 300,00           │ offene Posten:      │        Ertrag 300,00 an Forderungen 300,00
                                 │ keine (Startstand:  │        die Zahlung wird ein Guthaben:
                                 │  Zahlung auf R12)   │        Forderungen 300,00 an Guthaben 300,00
                                 │                     │ 05.12. zurückgezahlt: Guthaben 300,00 an Bank 300,00
```

| Nach dem Start … | Kasmin bucht |
|---|---|
| eine zum Start offene Rechnung wird bezahlt | *Bank* an *Forderungen* (Zahlungstag), wie jede Zahlung |
| eine Rechnung von vor dem Start wird storniert | die Gutschrift: *Ertrag* an *Forderungen* an ihrem Tag – sie mindert den Ertrag der neuen Periode |
| eine Zahlung von vor dem Start wird ein Guthaben (Stornierung, Korrektur) | *Forderungen* an *Guthaben* (Tag der Änderung) |
| ein Guthaben von vor dem Start wird zurückgezahlt / für eine Rechnung verwendet | *Guthaben* an *Bank* / *Guthaben* an *Forderungen* |
| eine nicht zugeordnete Zahlung von vor dem Start wird zugeordnet / auf ein anderes Konto gebucht | *Ungeklärte Zahlungen* an *Forderungen* / an dieses Konto |
| eine Auslage von vor dem Start wird freigegeben | nichts: der Aufwand gehört zur Zeit davor |
| … ausbezahlt / gespendet | nur die Zahlung: *Offene Auslagen* an *Bank* oder *Kasse* / an *Spenden* (ab dem Start) |
| … mit einem Tag vor dem Start ausbezahlt (erst nach der Eröffnung erfasst) | die Auszahlung gehört zur Zeit davor und wird nicht gebucht; die Auslage war am Starttag also doch nicht offen: *Offene Auslagen* an *Allgemeiner Fonds*, am Starttag, solange die erste Periode offen ist, sonst heute |
| … abgelehnt | *Offene Auslagen* an *Allgemeiner Fonds* (Tag der Ablehnung): sie war in der Eröffnung und ist nicht mehr offen. Gegen den Fonds, nicht ins Ergebnis: Die Auslage gehört in die Zeit davor, das Ergebnis der neuen Periode bleibt unberührt (z. B. eine abgelehnte Auslage über 15,00: Der Allgemeine Fonds wächst um 15,00, die Erfolgsrechnung zeigt nichts) |
| eine Zahlung oder Rückzahlung mit Datum vor dem Start wird erst nach der Eröffnung erfasst (z. B. ein alter Auszug später importiert) | sie wird zur Eröffnung **ergänzt**: ihr offener Posten gegen den *Allgemeinen Fonds*, am Starttag, solange die erste Periode offen ist, sonst heute |
| eine Auslage mit einem Beleg von vor dem Start wird erst nach der Eröffnung eingereicht | wie üblich: der Aufwand am Tag der Freigabe – und sie bleibt aus jeder später angelegten Eröffnung draußen, weil sie gebucht ist |

**Das Beispiel der Entscheidung** (erfundene Zahlen; es ist ein Test von Kasmin): Rechnung R12 über 300,00 an Alex Ash am 10.09.2026,
bezahlt am 15.09.2026; die Buchhaltung startet am 19.10.2026; am 10.11.2026 wird die Rechnung storniert, am 05.12.2026 das Geld
zurückgezahlt.

| Tag | Buchung | Soll | Haben |
|---|---|---|---|
| 19.10. | Eröffnung: nichts ist offen (voll bezahlt) | – | – |
| 10.11. | Gutschrift zu R12 | *Sonstige Einnahmen* 300,00 | *Forderungen* (Alex Ash) 300,00 |
| 10.11. | die Zahlung vom 15.09. wird ein Guthaben | *Forderungen* (Alex Ash) 300,00 | *Guthaben* (Alex Ash) 300,00 |
| 05.12. | Rückzahlung | *Guthaben* (Alex Ash) 300,00 | *Bank* 300,00 |

Ergebnis: die Bank −300,00, der Ertrag der Periode −300,00 (die Stornierung), und Alex Ash hat offene Posten von 0 – Forderungen 0,00
und Guthaben 0,00. (Vor 0.33 wurde das Umbuchen der alten Zahlung nicht gebucht, und die offenen Posten zeigten −300,00 Forderung und
−300,00 Guthaben.)

Weitere Beispiele (ebenfalls Tests):

- **Eine zum Start offene Rechnung, später bezahlt:** Rechnung über 250,00 im September, unbezahlt. Eröffnung: *Forderungen* (zahlende
  Person) 250,00 an *Allgemeiner Fonds* 250,00. Bezahlt am 05.11.: *Bank* 250,00 an *Forderungen* 250,00 – Forderungen 0,00, der
  Allgemeine Fonds hält die 250,00, die eingegangen sind.
- **Ein Guthaben zum Start, später verwendet:** Rechnung über 100,00, im September mit 130,00 bezahlt. Eröffnung: *Allgemeiner Fonds*
  30,00 an *Guthaben* (zahlende Person) 30,00. Am 02.11. wird eine neue Rechnung über 80,00 ausgestellt und das Guthaben
  verwendet: *Guthaben* 30,00 an *Forderungen* 30,00 – 50,00 sind noch offen, das Guthaben ist 0,00, die Bank bewegt sich nicht.
- **Eine Auslage, vor dem Start freigegeben und später ausbezahlt:** Die erste Periode wurde im Voraus angelegt; Kims Beleg vom
  03.10. über 42,00 wird am 10.10. freigegeben – gebucht wird nichts. Am Starttag hat die Eröffnung *Allgemeiner Fonds* 42,00 an
  *Offene Auslagen* (Kim) 42,00. Bar ausbezahlt am 05.11.: *Offene Auslagen* 42,00 an *Kasse* 42,00. In der neuen Periode wird kein
  Aufwand gebucht.

### Den Start verschieben

Der Start lässt sich nur verschieben, solange die erste Periode offen ist (dann sind alle Perioden offen). Kasmin **legt die Eröffnung
dann neu an**: Die Eröffnung, was zu ihr ergänzt und was vom Startstand aus gebucht wurde, wird entfernt, und die Eröffnung wird für den
neuen Start neu angelegt – so, als wäre die erste Periode heute mit ihm angelegt worden.

- **Früher** (*Name und Daten ändern* oder eine neue Periode vor der ersten): Die Belege der Tage, die jetzt dazugehören, werden an
  ihren Tagen gebucht – eine Zahlung von vor dem alten Start mit ihrem jetzigen Stand in einer Buchung, eine Auslage der alten
  Eröffnung mit ihrem Aufwand (und ihrer Auszahlung) –, und was älter ist als der neue Start, ist die neue Eröffnung. Eine Auszahlung
  oder ein Verzicht ab dem neuen Start bei einer Auslage, die weiter zur Eröffnung gehört, wird ebenfalls gebucht (sie geschah, als noch
  nichts gebucht wurde).
- **Später:** nur, solange kein Beleg der Tage dazwischen gebucht ist (die Eröffnung selbst zählt nicht); deren Belege gehören dann zur
  Eröffnung.
- In beide Richtungen nur, solange keine Anlage einen *Buchwert zu Beginn* hat (er ist der Wert am alten ersten Tag); siehe
  [Anlagen](fixed-assets.md#6-anlagen-von-vor-dem-beginn-der-buchhaltung).

### Grenzen und Vorteile

- Die Eröffnung nimmt die Belege **so, wie sie beim Anlegen sind**, nicht wie am Starttag: Ob eine Zahlung zugeordnet, ein Guthaben oder
  ungeklärt ist, hat in Kasmin kein Datum. Hat sich so eine Zahlung zwischen Starttag und Anlegen der Eröffnung geändert (z. B. eine
  Rechnung von vor dem Start wurde in dieser Zeit storniert), hat die Eröffnung schon den neuen Stand – die Forderung der stornierten
  Rechnung und das Guthaben stehen beide am Starttag, bis die Gutschrift an ihrem Tag gebucht ist. Die Endstände stimmen; legen Sie die
  erste Periode am oder vor ihrem Starttag an, dann stimmt auch der Starttag genau.
- Aufwände und Erträge von vor dem Start stehen nicht in den Ergebnissen von Kasmin; nur die offenen Posten und was Sie für den Start
  selbst eingeben.
- Eine Installation, deren Buchhaltung vor 0.33 begonnen hat, bekommt die Eröffnung in der nächsten Nacht (oder mit *Fehlende Belege
  buchen*) – außer ihre erste Periode ist abgeschlossen. Haben Sie eine Eröffnung der offenen Posten von Hand eingegeben, stornieren Sie
  sie vorher.
- Vorteile: Keine Eröffnung der offenen Posten muss eingegeben werden, und jede spätere Änderung eines alten Belegs wird von selbst
  gebucht – die offenen Posten je Person, die Bank und das Ergebnis der neuen Periode stimmen ohne Korrektur von Hand.

Die Daten einer **offenen** Periode lassen sich nachträglich ändern (*Name und Daten ändern*): Buchungen gehören über ihr Datum zu
einer Periode, also wandern sie mit, und die Nachbarperiode zieht mit. Kasmin zeigt vorher, wie viele Buchungen danach zu einer
anderen Periode gehören. Eröffnungswerte werden nie gespeichert, sondern berechnet – sie stimmen daher immer.

Eine **abgeschlossene** Periode ist gesperrt: Nichts mit einem Datum darin kann gebucht, geändert oder gelöscht werden.
*Wiedereröffnen* zeigt die Perioden, die mitgeöffnet werden – jede spätere abgeschlossene, weil sich ihre Eröffnungswerte ändern –,
und fragt nach einer Begründung.

## Buchungen

<a id="bookings"></a>

*Finanzen → Buchungen* (seit Paket 19b) ist die eine Liste aller Buchungen – eingegeben oder von Kasmin aus Rechnungen,
Zahlungen, Auslagen, Eingangsrechnungen und dem Abschluss gemacht. Sie öffnet mit der [Buchungsperiode](#booking-period) des
Menüs, die neueste Buchung zuerst:

```text
 Herkunft      Nr.  Datum       Text                  Beleg    Betrag  Soll             Haben
 [eingegeben]  214  01.03.2027  Einkauf               B-17     42,50   > mehrere (2)    Kasse
                                                                         Verpflegung 30,00
                                                                         Material    12,50
 [Rechnung]    213  01.03.2027  Rechnung R-2027-0012  R-2027…  450,00  Forderungen      Erträge Veranstaltungen
 [Bank]        212  28.02.2027  Bankspesen Februar             3,90    Bankspesen       Ungeklärte Zahlungen
```

| Spalte | Was sie zeigt |
|---|---|
| **Herkunft** | ein Symbol dafür, woher die Buchung kommt (Tabelle unten); ein Klick öffnet den Beleg – die Rechnung, die Auslage, die Eingangsrechnung, die Anlage … Der Tooltip nennt das Ziel – *Rechnung „R-2027-0012“ öffnen* – und Bildschirmleser lesen denselben Text vor (Nachtrag N1, 183B); ohne Beleg nur die Herkunft, z. B. *Eingegeben*. |
| **Nr.** | die Nummer der Buchung; die Nummern laufen über alle Jahre |
| **Datum**, **Text**, **Belegnummer** | wie gebucht |
| **Betrag** | die Summe der Buchung (die Summe der Soll-Seite) |
| **Soll**, **Haben** | die Konten jeder Seite. Ein Konto ist ein Link auf sein **Kontoblatt** für die Periode der Buchung. Mehrere Konten auf einer Seite erscheinen als *mehrere (2)*; ein Klick klappt sie mit ihren Beträgen auf, jedes wieder ein Link. |
| **Art** | die Art der Buchung im Detail (z. B. *Anzahlung umgebucht*); standardmäßig ausgeblendet, einzuschalten über den Spalten-Knopf |

| Herkunft | Symbol | Öffnet |
|---|---|---|
| Eingegeben | Stift | – (die Belegdatei hängt an der Buchung selbst: *Beleg anzeigen*) |
| Rechnung | Dokument | die Rechnung (auch Gutschriften) |
| Zahlung | Geldscheine | die Rechnung der Zahlung, sonst die Liste der Zahlungseingänge |
| Rückzahlung | Pfeil zurück | die Rückzahlungen |
| Auslage | Kassenbon | die Auslagen, gesucht nach dem Zweck (auch Auszahlungen und Spenden) |
| Vorschuss | Hand | die Vorschüsse, gesucht nach der Person (auch Rückgaben und Ausbuchungen) |
| Eingangsrechnung | Posteingang | die Eingangsrechnungen, gesucht nach der Nummer (auch ihre Zahlungen und Stornos) |
| Bank | Bankgebäude | die Zahlungsausgänge (ein Ausgang, der auf *Ungeklärte Zahlungen* gebucht ist) |
| Anlage | Lastwagen | die Anlagen, gesucht nach der Anlage (Kauf aus ihrem Formular gebucht, Abschreibung, Abgang) |
| Abgrenzung | Uhr | die Anzahlungen für spätere Veranstaltungen |
| Eröffnung | Fahne | die Eröffnungsbilanz oder der Beleg eines eröffneten Postens |
| Abschluss | Schloss | die Perioden (Abschluss, Umlage, Umbuchungen zwischen Kostenstellen) |

Ein Link erscheint nur, wenn man die Seite öffnen darf, zu der er führt; die Rechnungsprüfung sieht alle, ändert dort aber nichts.

- Die **Suche** findet den Text, die Belegnummer, die Nummer der Buchung, die Notizen der Zeilen und Namen und Nummern der Konten –
  z. B. findet *Verpflegung* jede Buchung mit einer Zeile auf *Verpflegung*.
- **Filter:** *Periode* (auf die Buchungsperiode des Menüs gesetzt – entfernen, um alle Jahre zu sehen), *Herkunft*, *Art*,
  *Veranstaltung*, *Konto*. **Sortieren** nach Nummer, Datum, Belegnummer oder Betrag.
- **Spalten** ein- und ausblenden über den Spalten-Knopf; **Ansichten** speichert Filter, Sortierung, Suche und Spalten unter einem
  Namen (auch für andere freigegeben).
- **Export** (Excel, CSV, PDF) nimmt, was die Liste zeigt, alle passenden Zeilen (bis 5.000, PDF 1.000); *Soll* und *Haben* sind die
  Namen der Konten, durch Beistriche getrennt (*Verpflegung, Material*), *Herkunft* ihr Name.
- **Drucken** druckt die Liste, wie sie zu sehen ist – ohne Menü, Knöpfe und Filter; aufgeklappte Konten bleiben aufgeklappt. Für
  eine lange Liste *Export → PDF*, das alle Zeilen hat.
- Ein **Klick auf eine Zeile** zeigt die Buchung mit allen Zeilen, ihrer Herkunft mit dem Link zum Beleg, wer sie wann gebucht hat,
  und den Beleg; dort wird sie storniert, wenn das geht (siehe unten).

**Buchung erfassen ▾** (Rollen, die *Finanzen* bearbeiten dürfen) bietet jede Art von Buchung an einer Stelle:

| Punkt | Was passiert |
|---|---|
| Einfache Buchung | das Formular unten auf dieser Seite |
| Eingangsrechnung | *Buchungen → Eingangsrechnungen* öffnet mit dem Formular *Eingangsrechnung eintragen* ([Eingangsrechnungen](supplier-invoices.md)) |
| Auslage | *Auslagen & Vorschüsse → Auslagen* mit *Auslage eintragen* ([Auslagen](expenses.md)) |
| Vorschuss | *Auslagen & Vorschüsse → Vorschüsse* mit *Vorschuss ausgeben* |
| Anlage | *Buchungen → Anlagen* mit *Anlage erfassen* ([Anlagen](fixed-assets.md)) |

Die Belege behalten ihre eigenen Seiten und Prüfungen (Freigaben, Auszahlungen, Abschreibung): Das Menü führt nur mit offenem
Formular dorthin. REST und MCP geben je Buchung dasselbe – `origin`, `source` (der Beleg) und die Konten jeder Seite, siehe
[API](api.md).

### Eine einfache Buchung

*Finanzen → Buchungen → Buchung erfassen → Einfache Buchung*: Datum, Text, Belegnummer und Beleg (Foto oder PDF) und beliebig viele Zeilen – z. B. ein
Einkauf für Verpflegung und Material, bar bezahlt:

| Konto | Soll | Haben |
|---|---|---|
| Verpflegung | 30,00 | |
| Material | 12,50 | |
| Kasse | | 42,50 |

Erträge und Aufwände bekommen immer eine Kostenstelle; ohne Angabe die Standard-Kostenstelle des Kontos oder die
Standard-Kostenstelle. Die Nummern laufen über alle Jahre. Eine Buchung wird nie geändert oder gelöscht: **Stornieren** bucht dieselben
Beträge auf den Gegenseiten, so bleibt alles nachvollziehbar – am Tag im Feld *Datum*, ohne Änderung der Tag der Buchung, solange ihre
Periode offen ist, sonst heute (er braucht wie jede Buchung eine offene Periode). Hier storniert werden eingegebene Buchungen,
Umbuchungen zwischen Fonds und eingegebene Eröffnungen; Buchungen aus Belegen und die Eröffnung der offenen Posten werden über die Belege
korrigiert. Ein Storno nimmt jede Zeile auf der Kostenstelle zurück, auf der sie jetzt steht: Hat die Reihe ihrer Veranstaltung
inzwischen die Kostenstelle gewechselt, auf der neuen ([Gegenbuchungen, nachdem eine Reihe die Kostenstelle gewechselt
hat](#gegenbuchungen-nachdem-eine-reihe-die-kostenstelle-gewechselt-hat)).

**Die Belegdatei** ist immer eine im Formular hochgeladene Datei: Kasmin legt sie im Ordner der Belege ab und öffnet als Beleg einer
Buchung nur Dateien der Belegordner (eingegebene Buchungen, Auslagen, Eingangsrechnungen) – nie eine andere private Datei der
Installation wie eine Sicherung oder einen Import, auch nicht, wenn jemand statt eines Uploads einen eigenen Pfad schickt. Eine Buchung
mit so einem Pfad wird abgelehnt (*Die Belegdatei muss eine für den Beleg hochgeladene Datei sein*), und eine Buchung, deren
gespeicherter Pfad woandershin zeigt, antwortet mit *nicht gefunden*.

## Die Veranstaltung einer Buchung

Jede Zeile einer Buchung kann die **Veranstaltung** nennen, für die sie ist. Kasmin füllt sie selbst aus, und in einer eingegebenen
Buchung wählen Sie sie:

| Woher die Zeile kommt | Ihre Veranstaltung |
|---|---|
| eine Rechnung einer Veranstaltung, ihre Gutschrift, eine Mahngebühr dazu | die Veranstaltung der Rechnung – in jeder Zeile, auch in der Forderung |
| eine Zahlung, das Umbuchen einer Zahlung (Guthaben, andere Rechnung), eine Rückzahlung | die Veranstaltung der Rechnungen, die sie bezahlt – wenn alle von einer Veranstaltung sind; eine Zahlung für zwei Veranstaltungen bekommt keine. Nur das Geld, die Forderungen und die Guthaben bekommen sie: Ein Teil einer aufgeteilten Zahlung, der auf ein anderes Konto gebucht ist (z. B. 200,00 von 500,00 als Spende), ist nicht für die Veranstaltung und bleibt ohne sie |
| eine Auslage, eine Pauschale, ein Beleg gegen einen Vorschuss | die Veranstaltung der Auslage – Aufwand, Auszahlung, Spende |
| eine Eingangsrechnung, ihre Zahlung, ihre Stornierung | die beim Eintragen gewählte (*Veranstaltung*, optional) |
| eine eingegebene Buchung | die, die Sie in einer Zeile mit Ertrag oder Aufwand wählen (optional) |
| eine Eröffnung, ein Abschluss, eine Umlage, eine Abschreibung, eine Anlage | keine – sie betreffen das Jahr oder eine Kostenstelle, nicht eine Veranstaltung |

In einer **eingegebenen Buchung** steht das Feld *Veranstaltung* in jeder Zeile mit Ertrag oder Aufwand und bietet nur die
Veranstaltungen der Kostenstelle an, die in der Zeile gewählt ist (die Kostenstelle einer Veranstaltung ist die ihrer Reihe, siehe
[Eine Kostenstelle je Veranstaltungsreihe](#eine-kostenstelle-je-veranstaltungsreihe)); ohne gewählte Kostenstelle stehen alle
Veranstaltungen zur Wahl, und die Zeile bekommt die Kostenstelle der Veranstaltung. Eine Veranstaltung einer anderen Kostenstelle wird
abgelehnt, ebenso eine Veranstaltung in einer Zeile mit Geld, Forderungen oder einem anderen Bilanzkonto. Ein Storno behält die
Veranstaltungen.

```text
 Eingegebene Buchung 12.03.2027 „Brot für das Ferienlager"
   Verpflegung  15,00  Kostenstelle: (leer)   Veranstaltung: Ferienlager 2027 ──► Kostenstelle Ferienlager (ihrer Reihe)
   Kasse               15,00
```

**Wo Sie sie sehen:** in den Details einer Buchung (*Veranstaltung: …* in der Zeile), im Filter *Veranstaltung* der Buchungen, im
Kontoblatt (nach dem Text), im Journal und im Berichtspaket, im Export für die Steuerberatung (die letzte Spalte *Veranstaltung*) und in
REST und MCP (`event` mit öffentlicher ID und Titel in jeder Zeile; `GET /accounting/bookings?event=…`). Die Statistik einer
Veranstaltung nimmt ihre Kosten aus diesen Zeilen (siehe [Startseite und Berichte](dashboard-and-reports.md)), und eine Zeile für eine
Veranstaltung in einer späteren Periode ist eine Anzahlung, die Kasmin abgrenzt (siehe
[Anzahlungen für spätere Veranstaltungen](#anzahlungen-für-spätere-veranstaltungen)).

**Grenzen:** Buchungen von vor 0.33 haben keine Veranstaltung. Anlagen bekommen keine, weil ein Zelt vielen Veranstaltungen dient: Ihr
Kauf kann über seine Eingangsrechnung eine nennen, ihre Abschreibung nie. Eine Zahlung für Rechnungen zweier Veranstaltungen nennt
keine. Eine Veranstaltung, die Buchungen nennen, lässt sich nicht mehr löschen (archivieren Sie sie stattdessen): Ihre Statistik und
ihre Anzahlungen brauchen sie. Dasselbe gilt, solange eine noch nicht gebuchte Eingangsrechnung oder Auslage sie nennt (vor dem Beginn
der Buchhaltung eingetragen, eine Auslage noch nicht entschieden): Sie bucht später mit der Veranstaltung.

## Kostenstellen

<a id="cost-centres"></a>

*Finanzen → Einstellungen → Buchhaltung → Kostenstellen verwenden* (seit N5; vorher in den globalen Einstellungen) ist ein Schalter wie *Budgets verwenden* und *Fonds verwenden*
(seit der Feedback-Runde 02e; vorher ein Knopf *Kostenstellen einschalten …* oben auf der Seite). Einschalten öffnet die
Einrichtung mit Vorschau (siehe [Kostenstellen nachträglich einschalten](#kostenstellen-nachträglich-einschalten)); Ausschalten
wird mit der Seite gespeichert. Intern hat jede Buchung immer eine Kostenstelle; es gibt immer eine
Standard-Kostenstelle, *Allgemein*. Ausgeschaltet wird alles auf sie gebucht, und das Feld ist ausgeblendet. Wieder ausschalten geht
nur, solange es genau eine Kostenstelle gibt und sie ihr Ergebnis trägt.

Eine Kostenstelle ist **eine über alle Jahre** und **je Periode aktiv oder nicht**: Eine neue Periode übernimmt die aktiven, inaktive
verschwinden aus der Auswahl, behalten aber ihre Buchungen in früheren Perioden, und ein Projekt, das wiederkommt, wird einfach wieder
aktiviert – sein Fonds läuft weiter. Jede Kostenstelle hat eine Art:

- **Trägt ihr Ergebnis**: Beim Abschluss geht ihr Ergebnis in ihren Fonds.
- **Wird umgelegt**: Sie hat keinen Fonds; beim Abschluss werden ihre Kosten nach dem Umlageschlüssel der Periode auf Kostenstellen
  verteilt, die ihr Ergebnis tragen. Umlagen gehen nie an eine Kostenstelle, die selbst umgelegt wird.

**Löschen** geht nicht bei der Standard-Kostenstelle, solange ein Schlüssel einer offenen Periode ihr eine Umlage gibt, und solange sie
Buchungen in abgeschlossenen Perioden hat (diese wiedereröffnen oder die Kostenstelle stattdessen inaktiv schalten). Ihre Buchungen werden in
eine andere Kostenstelle verschoben; eingegebene Buchungen in offenen Perioden lassen sich stattdessen endgültig löschen, nachdem Sie den
angezeigten Satz eingetippt haben, z. B. *3 Buchungen sollen endgültig gelöscht werden.* Vorher wird eine Sicherung erstellt.

Alles, was die Kostenstelle nennt, zieht mit den Buchungen um: Veranstaltungsreihen, Raten, Mitgliedsarten, Zeilen von
Einzelrechnungen, die Startstände der Eröffnung, Budgets, die Standard-Kostenstelle von Konten – und die Belege, die später auf sie
buchen: Auslagen, Eingangsrechnungen (ihre Zahlungen und eine Stornierung buchen auf die Kostenstelle der Rechnung), Anlagen
(Abschreibung und Ausscheiden) und Pauschalen. Löschen *mit* den Buchungen wird abgelehnt, solange offene Belege sie nennen, z. B.
*Belege, die noch buchen, nennen diese Kostenstelle (1 offene Auslage, 1 Anlage)*: Sie würden später sonst auf die
Standard-Kostenstelle buchen. Verschieben Sie sie mit den Buchungen, oder schließen Sie sie zuerst ab (Auslage entscheiden, Anlage
ausscheiden, Pauschale löschen); erledigte Belege verlieren nur die Kostenstelle.

### Eine Kostenstelle je Veranstaltungsreihe

Jede **Veranstaltungsreihe** bucht auf eine Kostenstelle, und jede Veranstaltung der Reihe bucht darauf – eine **Kostenstelle je
Veranstaltung gibt es nicht**. *Veranstaltungen → Veranstaltungsreihen → Neu*: Das Feld *Kostenstelle* schlägt **Neue Kostenstelle
mit dem Namen der Reihe** vor; beim Speichern wird sie angelegt (sie trägt ihr Ergebnis in den Allgemeinen Fonds und ist in jeder
offenen Periode aktiv), oder die Kostenstelle, die schon so heißt, wird verwendet. Wählen Sie stattdessen eine bestehende, wenn zwei
Reihen zum selben Projekt gehören.

```text
 Reihe „Ferienlager" ────────────────► Kostenstelle „Ferienlager"
   ├─ Ferienlager 2027  ─┐               ▲
   ├─ Ferienlager 2028  ─┼── Rechnungen, Auslagen, Pauschalen und Eingangsrechnungen der Veranstaltung
   └─ Ferienlager 2029  ─┘
 Reihe „Alumni-Wochenende" ──────────► Kostenstelle „Alumni-Wochenende"
 eine Veranstaltung ohne Reihe ──────► die Standard-Kostenstelle des Kontos, sonst die Standard-Kostenstelle
```

Worauf eine Buchung einer Veranstaltung kommt, in dieser Reihenfolge: die Kostenstelle der Rate oder der Mitgliedschaftsart (bei
Beiträgen), dann die der **Reihe** der Veranstaltung, dann die Standard-Kostenstelle des Kontos, dann die Standard-Kostenstelle.

**Warum eine je Reihe:** Die Jahre eines Projekts werden auf einer Kostenstelle verglichen, und ihr Fonds sammelt sie über die Jahre;
eine Kostenstelle je Veranstaltung ergäbe jedes Jahr eine neue. Die Statistik je Veranstaltung und das Feld *Veranstaltung* in den
Zeilen einer Buchung unterscheiden die Veranstaltungen einer Reihe trotzdem (siehe
[Die Veranstaltung einer Buchung](#die-veranstaltung-einer-buchung)).

**Grenzen:** Das Feld gibt es nur, solange Buchhaltung und Kostenstellen verwendet werden; eine Reihe, die vorher (oder während sie
ausgeschaltet waren) angelegt wurde, hat keine – wählen Sie eine beim Bearbeiten. Eine Reihe umzubenennen benennt ihre Kostenstelle
nicht um. **BREAKING (0.33):** Die Kostenstelle einer einzelnen Veranstaltung gibt es nicht mehr; das Update hat einer Reihe ohne
Kostenstelle die ihrer letzten Veranstaltung gegeben, die eine hatte. REST und MCP lehnen `cost_center` bei einer Veranstaltung ab und
zeigen die ihrer Reihe. Werden Kostenstellen später eingeschaltet, legt Kasmin die Kostenstellen der Reihen für Sie an (nächster
Abschnitt).

### Kostenstellen nachträglich einschalten

Solange *Kostenstellen verwenden* aus ist, wird alles auf die Standard-Kostenstelle gebucht, und eine neue Reihe bekommt keine
Kostenstelle. Das spätere Einschalten bucht Zeilen um und geht deshalb über einen Einrichtungsdialog (seit 0.42): Schalten Sie in
den Buchhaltungs-Einstellungen den Schalter *Kostenstellen verwenden* ein (seit N5 alle, die die Buchhaltungs-Einstellungen bearbeiten dürfen; vorher Administration in den globalen Einstellungen). Gespeichert
wird **erst, wenn der Dialog abgeschlossen ist**:

```text
 Buchhaltung                                       Einrichtung „Kostenstellen einschalten“
 Kostenstellen verwenden  [aus] ── eingeschaltet ──▶  Reihen angehakt, Vorschau …
                            ▲                         [Einschalten] ──▶ gespeichert, die Seite lädt mit Schalter an
                            └──── [Abbrechen], Escape ─┘  nichts gespeichert, der Schalter springt auf aus zurück
```

Die Seite mit eingeschaltetem Schalter ohne den Dialog zu speichern, wird abgelehnt (*Kostenstellen werden mit der Einrichtung
eingeschaltet …*). Ausschalten hat keinen Dialog: Schalter aus und die Seite speichern – nur nach den Regeln oben (genau eine
Kostenstelle, die ihr Ergebnis trägt); sonst steht der Grund beim Schalter. Der Dialog zeigt

1. **die Reihen ohne Kostenstelle**, jede mit einem Häkchen *Kostenstelle anlegen für diese Reihen* (alle angehakt) – mit dem Namen
   der Reihe oder der Kostenstelle, die diesen Namen schon hat;
2. **die Vorschau:** je Kostenstelle, wie viele Buchungszeilen umgebucht werden, und ihre Summen – Erträge, Aufwände und noch
   abgegrenzte Anzahlungen.

Das Einschalten

- legt die angehakten Kostenstellen an (sie tragen ihr Ergebnis in den Allgemeinen Fonds und sind in jeder offenen Periode aktiv) und
  gibt sie ihren Reihen;
- **bucht die Buchungszeilen mit Veranstaltung** einer Reihe mit Kostenstelle – aus Rechnungen, Zahlungen, Auslagen,
  Eingangsrechnungen und eingegebenen Buchungen mit Veranstaltung – von der Standard-Kostenstelle auf die Kostenstelle der Reihe um,
  in **offenen Perioden**, mit einer Buchung je Periode der Art *Auf andere Kostenstelle umgebucht*, datiert heute (oder am letzten Tag
  der Periode, nie vor der letzten Zeile, die sie umbucht);
- lässt **Zeilen ohne Veranstaltung** (z. B. die Versicherung des Vereins) auf der Standard-Kostenstelle und **abgeschlossene
  Perioden** unverändert: Ihr Ergebnis und die Fonds bleiben, wie sie abgeschlossen wurden;
- schreibt das Änderungsprotokoll (*Kostenstellen eingeschaltet*, mit den Reihen, den Buchungen und der Zahl der Zeilen).

Beispiel – Periode 2026 abgeschlossen, 2027 offen, zwei Reihen ohne Kostenstelle; *Ferienlager* ist angehakt, *Ehemaligentreffen*
nicht:

```text
 2027, vorher alles auf „Allgemein“                       nach dem Einschalten (04.03.2027)
   Einnahmen aus Veranst.  Ferienlager 2027     −400,00     Einnahmen aus Veranst.  Ferienlager     −400,00
   Einnahmen aus Veranst.  Ehemaligentreffen     −50,00     Einnahmen aus Veranst.  Allgemein        −50,00  (keine KSt: bleibt)
   Verpflegung             Ferienlager 2027      100,00     Verpflegung             Ferienlager      100,00
   Versicherung            (ohne Veranstaltung)   50,00     Versicherung            Allgemein         50,00  (ohne V.: bleibt)
   Geleistete Anz. → Unterkunft  Ferienlager 2028 200,00    Geleistete Anz. → Unterkunft Ferienlager 200,00 (Anzahlung)
 2026 (abgeschlossen): Einnahmen aus Veranstaltungen Ferienlager 2026 −300,00 bleibt auf „Allgemein“

 Vorschau: „Ferienlager“: 3 Zeilen – Erträge 400,00, Aufwände 100,00, noch abgegrenzte Anzahlungen 200,00
 Buchung 04.03.2027 „Auf andere Kostenstelle umgebucht“:
   Einnahmen aus Veranstaltungen (Allgemein) 400,00 an Einnahmen aus Veranstaltungen (Ferienlager) 400,00
   Verpflegung (Ferienlager) 100,00 an Verpflegung (Allgemein) 100,00
   Geleistete Anzahlungen → Unterkunft (Ferienlager) 200,00 an Geleistete Anzahlungen → Unterkunft (Allgemein) 200,00
```

Soll und Haben bleiben auf jedem Konto gleich: Bank, offene Posten und das Gesamtergebnis ändern sich nicht, nur die Kostenstelle.
Beginnt die Periode des Ferienlagers 2028, geht die Anzahlung auf *Ferienlager* ins Ergebnis.

**Grenzen:** Zeilen, deren Kostenstelle nicht die Standard-Kostenstelle ist, bleiben unberührt. Eine nicht angehakte Reihe bekommt
keine Kostenstelle: Ihre Veranstaltungen buchen auf die Standard-Kostenstelle, bis Sie beim Bearbeiten eine wählen – dann werden ihre
Zeilen in offenen Perioden nach einer Vorschau darauf umgebucht ([unten](#eine-reihe-bekommt-später-eine-kostenstelle)). Ohne offene Periode (z. B. das Jahr ist
abgeschlossen und das nächste noch nicht angelegt) wird nichts umgebucht: Noch abgegrenzte Anzahlungen bleiben dann auf der
Standard-Kostenstelle und gehen dort ins Ergebnis. Die **Einnahmen-Ausgaben-Rechnung je Kostenstelle** folgt diesen Umbuchungen
(Paket 08, PR5): Geld mit Veranstaltung folgt der Kostenstelle ihrer Reihe – was in der Periode der Umbuchung bezahlt oder eingenommen
wurde und was noch offen ist und später bezahlt wird ([unten](#einnahmen-ausgaben-je-kostenstelle-folgt-den-umbuchungen)). REST: `GET /accounting/cost-centers/switch-on`
(Vorschau, `create` = IDs der Reihen) und `POST /accounting/cost-centers/switch-on`, Scope `settings:write`; MCP
`cost_centers_switch_on_preview`, `switch_on_cost_centers`. `PATCH /settings` mit `use_cost_centers` `true` geht nur, solange nichts
anzulegen oder umzubuchen ist (sonst `422`).

### Eine Reihe bekommt später eine Kostenstelle

Eine Reihe ohne Kostenstelle – angelegt, als Kostenstellen aus waren, und beim Einschalten nicht angehakt – bucht ihre Veranstaltungen auf
die Standard-Kostenstelle. Bekommt sie später eine (*Veranstaltungsreihen → Bearbeiten → Kostenstelle*, Paket 08, PR2), bucht Kasmin die
Buchungszeilen **mit einer Veranstaltung der Reihe** in **offenen** Perioden von der Standard-Kostenstelle darauf um, wie beim Einschalten:
eine Buchung je offener Periode (Art *Auf andere Kostenstelle umgebucht*), noch abgegrenzte Anzahlungen eingeschlossen; Zeilen ohne
Veranstaltung und abgeschlossene Perioden bleiben. Das Formular zeigt die Vorschau unter dem Feld und verlangt vor dem Speichern ein
Häkchen:

```text
Veranstaltungsreihe „Ehemaligentreffen“ → Bearbeiten → Kostenstelle: „Ehemaligentreffen“
  Diese Reihe bucht bisher auf die Standard-Kostenstelle „Allgemein“. Mit der Kostenstelle „Ehemaligentreffen“ werden 1 Buchungszeilen
  ihrer 1 Veranstaltungen in offenen Perioden darauf umgebucht (Erträge 50,00, Aufwände 0,00, noch abgegrenzte Anzahlungen 0,00).
  [x] Ja, 1 Buchungszeilen auf „Ehemaligentreffen“ umbuchen     ── Speichern ──►  Einnahmen aus Veranst. / Allgemein          +50,00
                                                                                  Einnahmen aus Veranst. / Ehemaligentreffen  −50,00
```

Nichts umzubuchen (keine Zeile in einer offenen Periode): sofort gespeichert, ohne Häkchen. Die Reihe wird beim Speichern gesperrt und neu
gelesen – ein Doppelklick oder zwei Personen gleichzeitig buchen die Zeilen einmal um; das Protokoll hat
`event.series_cost_center_assigned` mit den Buchungen. **Name und Kostenstelle werden gemeinsam gespeichert** (Paket 12c, 76B): Der neue
Name, eine neue Kostenstelle *mit dem Namen der Reihe* und die Umbuchungen sind eine Transaktion – wird das Umbuchen abgelehnt (z. B. kam
dazwischen eine Zeile dazu und das Häkchen fehlt, oder die Periode wurde inzwischen abgeschlossen), wird nichts gespeichert: Die Reihe
behält ihren alten Namen, und es bleibt keine neue Kostenstelle zurück.

**Von einer Kostenstelle auf eine andere** (Paket 12c, 73B): Eine Reihe, die **schon** eine Kostenstelle hat und eine andere bekommt,
macht dasselbe – ihre Zeilen mit Veranstaltung in offenen Perioden auf der **alten** Kostenstelle werden auf die neue umgebucht, nach
derselben Vorschau und demselben Häkchen (vor 12c wurde nichts umgebucht). Zeilen ohne Veranstaltung, abgeschlossene Perioden und Zeilen
ihrer Veranstaltungen auf einer dritten Kostenstelle bleiben. Beispiel: *Sommerlager* bucht auf *Sommerlager* und wechselt auf
*Ferienlager*; im offenen 2027 hat es Erträge 400,00, Verpflegung 100,00 und eine Anzahlung von 200,00 für 2028:

```text
Veranstaltungsreihe „Sommerlager“ → Bearbeiten → Kostenstelle: „Ferienlager“
  Diese Reihe bucht bisher auf die Kostenstelle „Sommerlager“. Mit der Kostenstelle „Ferienlager“ werden 3 Buchungszeilen ihrer
  3 Veranstaltungen in offenen Perioden von „Sommerlager“ darauf umgebucht (Erträge 400,00, Aufwände 100,00, noch abgegrenzte
  Anzahlungen 200,00). Zeilen auf anderen Kostenstellen und abgeschlossene Perioden bleiben, wie sie sind.
  [x] Ja, 3 Buchungszeilen auf „Ferienlager“ umbuchen   ── Speichern ──►  eine Buchung „Auf andere Kostenstelle umgebucht“ in 2027:
        Einnahmen aus Veranst.  Sommerlager +400,00 / Ferienlager −400,00
        Verpflegung             Sommerlager −100,00 / Ferienlager +100,00
        Geleistete Anzahlungen  Sommerlager −200,00 / Ferienlager +200,00   (die Anzahlung kommt 2028 auf Ferienlager in das Ergebnis)
```

Dieselbe Kostenstelle noch einmal bucht nichts um. *Neue Kostenstelle mit dem Namen der Reihe* nimmt die mit diesem Namen, wenn es sie
gibt (wie das Speichern), und die Vorschau nennt sie. REST: `PATCH /event-series/{id}` mit `cost_center` antwortet mit `422` und der Vorschau
(`moved`: `lines`, `income`, `expense`, `deferred`), bis `confirm` `true` ist; MCP `update_event_series` mit `confirm`. Scope
`events:write`, wie beim Löschen einer Reihe.

### Eine Reihe löschen

Eine Reihe, deren Veranstaltungen auf ihre Kostenstelle buchen, lässt sich seit 0.42 (Q45) löschen – mit einem Dialog auf ihrer Seite
(*Löschen*), nicht in der Liste mit mehreren auf einmal. Es gibt keine Kostenstelle je Veranstaltung, daher fragt der Dialog, **wohin
die Veranstaltungen kommen**:

| Auswahl | Die Veranstaltungen dann | Ihre Buchungszeilen in offenen Perioden |
|---|---|---|
| *Keine Reihe* (vorbelegt) | haben keine Reihe | auf die Standard-Kostenstelle |
| eine andere Reihe, z. B. *Ehemaligentreffen – Kostenstelle „Ehemaligentreffen“* | gehören zu dieser Reihe | auf deren Kostenstelle |

Der Dialog zeigt die Zahl der Veranstaltungen und die umgebuchten Zeilen mit ihren Summen, z. B. *3 Veranstaltungen. In offenen Perioden
werden 3 Buchungszeilen von „Ferienlager“ auf „Ehemaligentreffen“ umgebucht (Erträge 400,00, Aufwände 100,00, noch abgegrenzte
Anzahlungen 200,00). Abgeschlossene Perioden bleiben unverändert.* Das Löschen bucht wie das Einschalten eine Buchung je offene Periode
(Art *Auf andere Kostenstelle umgebucht*) und schreibt das Änderungsprotokoll. Die Kostenstelle der Reihe bleibt – mit ihren Buchungen
abgeschlossener Jahre und ihrem Fonds; löschen oder deaktivieren Sie sie eigens, wenn sie nicht mehr gebraucht wird. Die Grenzen des
Einschaltens gelten auch hier: Ohne offene Periode wird nichts umgebucht; die Einnahmen-Ausgaben-Rechnung je Kostenstelle folgt den
Umbuchungen (PR5). Die Kostenstelle der Reihe, in die die Veranstaltungen wechseln,
gilt so, wie sie beim Löschen ist (nicht beim Öffnen des Dialogs); wurde diese Reihe inzwischen gelöscht, geschieht nichts und Kasmin
fragt neu.

```text
 Reihe „Ferienlager“ ─── gelöscht, Veranstaltungen in „Ehemaligentreffen“
   Ferienlager 2026 (abgeschlossene Periode) ── Zeilen bleiben auf „Ferienlager“
   Ferienlager 2027 (offene Periode) ────────── Einnahmen, Verpflegung: „Ferienlager“ ──► „Ehemaligentreffen“
   Ferienlager 2028 (Anzahlung) ─────────────── Geleistete Anzahlungen → Unterkunft: „Ferienlager“ ──► „Ehemaligentreffen“
```

REST: `GET /event-series/{id}/deletion` (Vorschau) und `DELETE /event-series/{id}`, beide mit `into`; Scope `events:write`; MCP
`preview_event_series_deletion`, `delete_event_series`.

### Gegenbuchungen, nachdem eine Reihe die Kostenstelle gewechselt hat

Eine Umbuchung (Art *Auf andere Kostenstelle umgebucht*) ändert die umgebuchte Buchung nie: Die Rechnung, die Auslage oder die
eingegebene Buchung behält die Kostenstelle, auf die sie gebucht wurde, und die Umbuchung bucht den Betrag von der alten auf die neue
Kostenstelle. Jede **Gegenbuchung** einer solchen Buchung – ein Storno, eine Gutschrift, *Freigabe stornieren*, *Rest stornieren* bei
einer Lieferantenrechnung, eine Spende – nimmt den Betrag darum auf der Kostenstelle zurück, auf der die Zeile **jetzt** steht, nicht
auf der, die in der Buchung steht (Paket 15, 94A). Sonst stünde die alte Kostenstelle unter null und die neue behielte den stornierten
Betrag:

```text
 10.07.  eingegebene Buchung: Material 120,00 auf „Ferienlager A“ (Reihe Ferienlager) / Kassa
 15.07.  die Reihe wechselt auf „Ferienlager B“: Umbuchung  Material  Ferienlager A −120,00 / Ferienlager B +120,00
 20.07.  die Buchung vom 10.07. stornieren
                                          Ferienlager A     Ferienlager B
   auf der Kostenstelle der Buchung:      −120,00     +120,00    falsch: beide daneben, die Summe stimmt
   auf der Kostenstelle von jetzt:           0,00        0,00    richtig (Kasmin seit 0.66)
```

Kasmin verfolgt die Umbuchungen der Zeile von einer zur nächsten: Veranstaltung und Konto der Zeile, in der Periode ihrer Buchung,
jede Umbuchung **weg** von ihrer Kostenstelle nach der Buchung. Eine Kette wird bis zum Ende verfolgt (A → B → C: auf C storniert),
auch wieder zurück (A → B → A: auf A). Eine Umbuchung **auf** die Kostenstelle der Zeile (von einer anderen Kostenstelle, auf die die
Reihe gebucht hat) hat die Zeile nicht mitgenommen – sie wird dort storniert, wo sie steht.

| Gegenbuchung | Wo | Was den Umbuchungen folgt |
|---|---|---|
| *Stornieren* einer eingegebenen Buchung, einer Fondsumbuchung (REST `POST /accounting/bookings/{id}/reverse`, MCP `reverse_booking`) | [Buchungen](#buchungen) | jede Zeile mit Veranstaltung |
| Gutschrift einer Rechnung (*Stornieren*, *Korrigieren*, Absage einer Veranstaltung mit ihren Anmeldungen) | [Rechnungen → Gutschriften](invoices.md#gutschriften) | Ertrag und Ermäßigungen |
| *Freigabe stornieren* bei einer Auslage | [Auslagen](expenses.md#eine-freigabe-stornieren) | der Aufwand |
| Verzicht als Spende nach der Freigabe | [Auslagen](expenses.md#7-verzicht-als-spende) | die Spende geht auf die Kostenstelle des Aufwands |
| *Rest stornieren* bei einer Lieferantenrechnung | [Lieferantenrechnungen](supplier-invoices.md#5-rest-stornieren) | der Aufwand |
| Rückläufer, Barauszahlung storniert, Zahlung einer Lieferantenrechnung storniert, Vorschuss storniert, Abgang rückgängig | – | nichts zu verfolgen: Geld, offene Posten, Zeilen ohne Veranstaltung |

**Anzahlungen** (Zeilen für eine Veranstaltung einer späteren Periode, auf *Geleistete Anzahlungen* oder *Erhaltene Anzahlungen*) werden genauso
verfolgt: eine Umbuchung der noch abgegrenzten Anzahlung (in der offenen Periode der Umbuchung), dann der Schritt ins Ergebnis, wenn die
Veranstaltung beginnt, dann die Umbuchungen in der Periode der Veranstaltung. Beispiel mit einer Rechnung über 200,00 für das Ferienlager
2028, ausgestellt 2027:

```text
 2027  Rechnung 200,00         Erhaltene Anzahlungen (Einnahmen aus Veranstaltungen) Ferienlager A   −200,00
 2027  Reihe → Ferienlager B         Erhaltene Anz.  Ferienlager A +200,00 / Ferienlager B −200,00
 2028  das Ferienlager beginnt       Erhaltene Anz.  Ferienlager B +200,00 / Einnahmen aus Veranstaltungen Ferienlager B −200,00
 2028  Reihe → Ferienlager C         Einnahmen aus Veranstaltungen  Ferienlager B +200,00 / Ferienlager C −200,00
 2028  Gutschrift              Einnahmen aus Veranstaltungen  Ferienlager C +200,00          → A, B und C alle 0,00
```

**Abgeschlossene Perioden behalten ihr Ergebnis.** Eine Umbuchung bucht nur Zeilen offener Perioden um (siehe oben), darum:

- eine Zeile, die **vor** dem Abschluss ihrer Periode umgebucht wurde, steht auf der neuen Kostenstelle; in einem späteren Jahr
  storniert (heute, das alte Jahr ist abgeschlossen), geht das Storno dorthin;
- eine Zeile einer abgeschlossenen Periode, die nicht umgebucht wurde – die Reihe wechselte erst nach dem Abschluss –, bleibt auf ihrer
  Kostenstelle; auch ihr Storno (heute) geht auf diese Kostenstelle, nicht auf die, die die Reihe jetzt hat.

```text
 2027  100,00 auf A eingegeben; Reihe → B (umgebucht); 50,00 auf B eingegeben; 2027 abgeschlossen: Material B 150,00
 2028  Reihe → C (von 2027 wird nichts umgebucht)
 2028  beide storniert (heute)   Material B −150,00   → B über beide Jahre 0,00, A und C unberührt
```

**Gleichzeitig mit einem Wechsel der Reihe (95A).** Eine Buchung, die die Kostenstelle einer Reihe liest – Auslage freigeben, Freigabe
stornieren, Storno, Gutschrift, Rest einer Lieferantenrechnung stornieren, Spende –, sperrt zuerst die Reihe ihrer Veranstaltung und
liest die Kostenstelle erst dann, in ihrer Transaktion. Der Wechsel der Kostenstelle einer Reihe (73B/76B) und das Löschen einer Reihe
sperren in derselben Reihenfolge (zuerst die Reihe); die beiden warten darum nie im Kreis aufeinander:

```text
 Freigabe (Bo)                         Wechsel der Reihe (Toni, A → B)
 Reihe „Ferienlager“ sperren ──────────────► wartet auf die Sperre
 Kostenstelle lesen: A, auf A buchen
 speichern ──────────────────────────► Reihe sperren, Umbuchungen planen: sieht den Aufwand auf A, bucht ihn auf B um
                     oder umgekehrt:
 wartet auf die Sperre ◄─────────────── Reihe sperren, B speichern (von der Auslage noch nichts umzubuchen)
 Reihe sperren, Kostenstelle lesen: B, auf B buchen
```

So oder so steht der Aufwand am Ende auf B und A auf null. Vor 0.66 las die Freigabe die Kostenstelle vor ihrer Transaktion: Im kurzen
Moment dazwischen konnte der Aufwand auf A landen und dort bleiben.

**„Bitte noch einmal versuchen“.** MariaDB und MySQL lesen ohne Sperre aus einem *Schnappschuss* der Transaktion, der beim ersten
Lesen entsteht – das kann vor der Sperre der Reihe sein, also bevor die Änderung gespeichert war, auf die sie gewartet hat. Ein
einfaches Lesen sähe die Umbuchung dann nicht: Die Gegenbuchung ginge doch auf die alte Kostenstelle (MySQL), oder eine Umbuchung ließe
die Buchung, auf die sie gewartet hat, auf der alten zurück. Darum sperren eine Gegenbuchung und eine Umbuchung zuerst die offenen
Perioden und die Nummerierung der Buchungen (keine andere Buchung wird gespeichert, bis sie fertig sind) und prüfen, ob nach ihrem
Schnappschuss für dieselbe Veranstaltung gebucht wurde – eine Umbuchung (bei einer Gegenbuchung) oder irgendeine Buchung (bei einer
Umbuchung). Dann wird **nichts gebucht**, und Kasmin meldet: *Während dieser Buchung wurde für dieselbe Veranstaltung gebucht oder
umgebucht (z. B. eine neue Kostenstelle der Reihe). Es wurde nichts gebucht – bitte noch einmal versuchen.* Der zweite Versuch liest
die Bücher, wie sie sind. Das passiert nur, wenn zwei Personen im selben Moment an derselben Veranstaltung arbeiten. Auf MariaDB ab
11.6 kann die Datenbank eine solche Buchung selbst mit *Record has changed since last read* abbrechen – auch dann ist nichts gebucht;
noch einmal versuchen. Das Formular einer Reihe sperrt die Reihe, bevor es etwas anderes liest: Ein Wechsel ihrer Kostenstelle
wartet daher normalerweise einfach auf eine laufende Buchung und bucht sie dann mit um.

```text
 Freigabe zurücknehmen (Bo)           Wechsel der Reihe (Toni, A → B)
                                      Reihe sperren, Aufwand A → B umbuchen, speichern
 Buchung lesen (Schnappschuss)
 Reihe sperren (gewartet) ─ Nummerierung sperren: Umbuchung des Ferienlagers nach dem Schnappschuss?
   ja → „bitte noch einmal versuchen“, nichts gebucht
 zweiter Versuch: auf B zurückgebucht → A 0,00, B 0,00
```

Grenzen: Rechnungen, Lieferantenrechnungen und Zahlungen, die **zum ersten Mal** gebucht werden, nehmen die Kostenstelle der Reihe wie
bisher beim Buchen des Belegs, ohne Sperre der Reihe. Ein Wechsel der Reihe wartet auf eine solche Buchung, sobald sie die
Nummerierung hält, und bucht sie dann mit um; eine, die die alte Kostenstelle wenige Millisekunden vor der Sperre der Nummerierung
gelesen hat, kann noch auf der alten Kostenstelle landen – nach dem Wechsel einer Reihe, während Belege gebucht werden, die
Kostenstellen in den [Berichten](#berichte) vergleichen und eine zurückgebliebene Zeile mit einer erfassten Buchung umbuchen. Die
Kostenstelle, die sich eine Auslage beim Einreichen merkt, ändert eine Umbuchung nicht – ihre Freigabe liest die Reihe neu
([Auslagen](expenses.md#5-freigeben-und-ablehnen)).

## Fonds

<a id="funds"></a>

Fonds heißen auch **Rücklagen** (in einer österreichischen Vereinsbilanz meist *zweckgebundene Rücklagen*). Stellen Sie sie sich als
**Töpfe** vor: Jeder Fonds sammelt über die Jahre die Ergebnisse der Kostenstellen, die ihr Ergebnis in ihn tragen, und Geld, das per
Vorstandsbeschluss hineingebucht wird (*Geld in einen anderen Fonds umbuchen*, z. B. um für neue Zelte zu sparen). Ein Fonds kann nach
einem Verlustjahr negativ werden; der Abschluss zeigt dann eine Warnung.

Fonds sind **optional**: *Finanzen → Einstellungen → Buchhaltung → Fonds verwenden* (nur mit Kostenstellen). Ausgeschaltet gehen alle Ergebnisse in den
*Allgemeinen Fonds*, das freie Eigenkapital. Ein Fonds kann einem Bank- oder Kassakonto zugeordnet werden; Kasmin vergleicht dann das
Konto mit der Summe seiner Fonds und zeigt die Differenz. Löschen lässt sich ein Fonds, wenn er nichts enthält und keine Kostenstelle ihn
verwendet.

## Umlage, Schritt für Schritt

1. **Die Verwaltung hat Kosten.** Während des Jahres fallen Kosten an, die keinem Projekt gehören: Website, Software, Bankspesen, Porto –
   sagen wir **2.000,00**. Sie werden auf die Kostenstelle *Verwaltung* gebucht.
2. **Die Verwaltung hat keinen Fonds**, also *wird sie umgelegt* und muss nach dem Abschluss auf 0 stehen: Ihre Kosten werden nach dem
   **Schlüssel** der Periode auf die Projekte verteilt (*Buchungsperioden → Umlageschlüssel*).
3. **Ein Schlüssel kann Fixbeträge enthalten.** Zum Beispiel: *Das Wochenende zahlt fix 300,00, die Jugendgruppe fix 100,00, den Rest
   trägt das Ferienlager.* Im normalen Jahr: Wochenende 300,00, Jugendgruppe 100,00, Ferienlager 2.000,00 − 400,00 = 1.600,00.
4. **Zuerst die Fixbeträge, dann Prozente vom verbleibenden Betrag; was dann übrig ist, bekommt die eine Rest-Kostenstelle, oder es
   verteilt sich anteilig am Ertrag** der so markierten Kostenstellen.
5. **Die Kosten sind kleiner als die Fixbeträge.** Hat die Verwaltung nur **200,00** gekostet, wären die Fixbeträge (400,00) mehr als die
   Kosten – die Verwaltung stünde im Plus, und das Wochenende würde für das Ferienlager zahlen. Kasmin **kürzt deshalb jeden Fixbetrag im
   selben Verhältnis** (hier auf die Hälfte: Wochenende 150,00, Jugendgruppe 50,00, Ferienlager 0,00) und meldet das beim Abschließen in einer
   eigenen Meldung. Wollen Sie das nicht, brechen Sie ab und ändern den Schlüssel dieser Periode. Die nächste Periode übernimmt den
   Schlüssel **wie eingestellt**, nicht die gekürzten Beträge.
6. **Die Verwaltung ist im Plus** (z. B. nach einer großen Spende von 500,00 mehr als ihre Kosten): Die Fixbeträge zahlen nichts und
   bekommen nichts; der Überschuss geht an die Prozente und den Rest – hier bekommt das Ferienlager +500,00.

| Kosten der Verwaltung | Wochenende (fix 300) | Jugendgruppe (fix 100) | Ferienlager (Rest) |
|---|---|---|---|
| 2.000,00 | 300,00 | 100,00 | 1.600,00 |
| 400,00 | 300,00 | 100,00 | 0,00 |
| 200,00 | 150,00 (gekürzt) | 50,00 (gekürzt) | 0,00 |
| Überschuss 500,00 | 0,00 | 0,00 | −500,00 (bekommt 500,00) |

Beträge sind ganze Cent; was beim Runden übrig bleibt, geht an den größten Anteil, so stimmt die Summe immer genau. Diese Beispiele sind
Tests von Kasmin.

## Budget

<a id="budget"></a>

Ein Budget ist der Plan einer Periode: was jede Kostenstelle einnehmen und ausgeben soll. Es bucht nichts und lässt sich jederzeit
ändern, solange die Periode offen ist. Budgets sind optional: Es gibt sie nur, solange *Budgets verwenden* eingeschaltet ist
([unten](#budgets-verwenden)). *Buchungsperioden → Budget* plant jede Kostenstelle, die in der Periode aktiv ist, auf
**eine von zwei Arten**:

1. **Geplantes Ergebnis** – ein Betrag: Erträge minus Kosten, ein geplanter Verlust also mit Minus. Beispiel: Die Verwaltung plant
   −300,00.
2. **Budget je Konto** (*Konto hinzufügen*) – der geplante Betrag jedes Ertrags- und Aufwandskontos, so wie die Erfolgsrechnung ihn
   zeigt: geplante Erträge und geplante Kosten sind beide positiv (Verpflegung 2.000,00, nicht −2.000,00). Das geplante Ergebnis der
   Kostenstelle ist dann **ihre Summe: geplante Erträge minus geplante Kosten**. Der Dialog zeigt es unter den Konten; zusätzlich
   eintippen lässt es sich nicht.

```text
Ferienlager 2027, Budget je Konto
  Einnahmen aus Veranstaltungen   9.000,00  (Ertrag)   ┐
  Verpflegung                     2.000,00  (Kosten)   ├──► geplantes Ergebnis = 9.000,00 − 2.000,00 − 1.800,00 = 5.200,00
  Fahrtkosten                     1.800,00  (Kosten)   ┘
```

**Warum zwei Arten:** Eine kleine Kostenstelle braucht eine Zahl; ein Projekt wie das Ferienlager plant man besser je Konto – der
Vorstand sieht früh, wo es vom Plan abweicht (Verpflegung teurer als geplant), und der Plan des nächsten Jahres kann bei echten Zahlen
beginnen.

Regeln:

- **Eine Art je Kostenstelle und Periode.** Bekommt eine Kostenstelle mit geplantem Ergebnis Konten, ersetzt deren Summe das Ergebnis.
  Nimmt man alle Konten heraus (oder setzt sie auf 0), lässt sich wieder ein geplantes Ergebnis eintippen. Über REST und MCP wird ein
  geplantes Ergebnis neben Budgets je Konto abgelehnt, außer es ist genau ihre Summe.
- Ein Budget haben nur **Ertrags- und Aufwandskonten**. In einer Kostenstelle, die je Konto geplant ist, gilt ein Konto ohne Budget als
  mit 0 geplant: alles, was darauf gebucht ist, ist eine Differenz.
- *Gewährte Ermäßigungen* ist ein Ertragskonto, das die Erträge senkt: Planen Sie es negativ (z. B. −150,00), so wie die Erfolgsrechnung
  es zeigt.
- **Umlagen** werden beim Abschluss auf das Aufwandskonto *Interne Umlagen* gebucht. Um sie zu vergleichen, planen Sie sie dort: Das
  Ferienlager, das die Kosten der Verwaltung trägt, plant *Interne Umlagen* 300,00; die Verwaltung plant ihre Kosten (z. B. Porto 300,00)
  und *Interne Umlagen* −300,00 – ihr geplantes Ergebnis ist 0,00, wie ihr Ergebnis nach jedem Abschluss.
- Ein Budget gehört zu einer Periode. Eine neue Periode beginnt ohne; das der vorigen Periode lässt sich übernehmen (unten).
- **Wird eine Kostenstelle gelöscht,** wandert ihr Budget mit ihren Buchungen zu der Kostenstelle, die Sie wählen: Konto für Konto,
  wo beide gleich geplant sind, als ein geplantes Ergebnis – die Summe beider –, wo eine je Konto und die andere mit einem geplanten
  Ergebnis geplant ist. Das geplante Ergebnis beider zusammen bleibt gleich.
- Ein Konto ohne Buchungen kann seine Art noch ändern; als Vermögens- oder Schuldenkonto zählt sein Budget nicht mehr.
- **Eine abgeschlossene Periode behält ihr Budget so, wie sie abgeschlossen wurde** (P30, Paket 08): *Budget* zeigt es nur zum Lesen,
  mit dem Hinweis *Die Periode 2027 ist abgeschlossen: Ihr Budget bleibt so, wie es abgeschlossen wurde*, und ohne *Speichern*; REST
  und MCP (`save_budgets`, `copy_budgets`) antworten mit `422` (*Die Periode 2027 ist abgeschlossen. …*). Eine Kostenstelle mit einem
  Budget in einer abgeschlossenen Periode lässt sich nicht löschen (ihr Budget würde mitwandern). Zum Korrigieren die Periode
  wiedereröffnen, das Budget ändern und sie wieder abschließen – das Wiedereröffnen steht mit Grund im Protokoll.

```text
2027 abgeschlossen mit „Ferienlager: geplantes Ergebnis 1.500,00“
   │
   ├── Budget → auf 1.200,00 ändern ──────────────────► nur lesbar, nichts gespeichert (REST/MCP 422)
   │
   └── 2027 wiedereröffnen (Grund „Budget korrigiert“) ──► Budget 1.200,00 ──► 2027 wieder abschließen
```

### Budget der vorigen Periode übernehmen

Eine neue Periode beginnt **ohne Budget** – Kasmin übernimmt keines von selbst, weil der Plan des Vorjahrs selten der des neuen Jahres
ist. Wenn er als Ausgangspunkt passt, übernehmen Sie ihn und ändern, was anders ist:

- **Beim Anlegen der Periode:** *Budgets der vorigen Periode übernehmen* ankreuzen (Standard: aus) unter *Buchungsperioden → Neue Periode*.
- **Später:** *Buchungsperioden → Budget aus voriger Periode* in der Zeile der Periode. Solange das Übernehmen **keinen Wert
  überschreibt** – die Periode hat keinen, bekommt nur Werte, wo sie keine hat, oder hat schon dieselben –, wird sofort übernommen.
  **Ändern sich Werte der Periode oder fallen sie weg,** listet ein Dialog sie auf und verlangt das Häkchen *Ja, ich will N Werte
  überschreiben*; ohne es ändert sich nichts (P31, Paket 08). Es zählen nur die Werte, die sich wirklich ändern: bis zu fünf stehen direkt
  als *Kostenstelle / Konto: alt → neu* da (*entfällt* für einen Wert, den die vorige Periode nicht geplant hat); bei mehr die ersten fünf
  und eine Zeile *… und N weitere*, die die übrigen mit einem Tippen aufklappt (kein Darüberfahren – das geht auch am Handy).

Übernommen werden die geplanten Ergebnisse und die Budgets je Konto jeder Kostenstelle, die **in der neuen Periode aktiv ist**, so wie
sie geplant waren – je Konto bleibt je Konto. Das Übernehmen **ersetzt das ganze Budget** der Periode: Auch Werte, die die vorige Periode
nicht geplant hat, fallen weg. Die vorige Periode bleibt, wie sie ist. **Abgeschlossene Perioden** können kein Budget übernehmen (der
Knopf fehlt, REST und MCP antworten 422); öffnen Sie die Periode vorher wieder. Jeder Wert, der geht und kommt, steht im
Audit-Protokoll, das Übernehmen selbst als `period.budgets_copied` (mit der Periode, aus der es kam, und der Zahl der Werte).

Beispiel (das Budget 2027 von oben, erfundene Zahlen):

```text
2027 (abgeschlossen oder offen)                       2028 vorher            2028 nach „Budget aus voriger Periode“
  Ferienlager  Einnahmen aus Veranstaltungen 9.000,00   Verwaltung  −400,00    Ferienlager  Einnahmen aus Veranst. 9.000,00
               Verpflegung                   2.000,00   Jugendgruppe 100,00                 Verpflegung            2.000,00
               Fahrtkosten                   1.800,00                                       Fahrtkosten            1.800,00
  Verwaltung   geplantes Ergebnis             −300,00                          Verwaltung   geplantes Ergebnis      −300,00
                                                        = 2 Werte ändern sich ──► Dialog: „Diese 2 Werte ändern sich:
                                                                   • Verwaltung / Geplantes Ergebnis: −400,00 → −300,00
                                                                   • Jugendgruppe / Geplantes Ergebnis: 100,00 → entfällt
                                                                   [ ] Ja, ich will 2 Werte überschreiben“ ──► 4 Werte übernommen
```

Die Jugendgruppe hatte 2028 100,00 und 2027 nichts: Nach dem Übernehmen hat sie kein Budget. Wäre 2028 leer gewesen – oder hätte es nur
*Verwaltung −300,00* gehabt, denselben Wert wie 2027 –, wären die vier Werte ohne Dialog übernommen worden: Nichts wird überschrieben.
Hätte 2028 acht Konten des Ferienlagers anders geplant, zeigte der Dialog fünf davon und *… und 3 weitere*; das Häkchen lautet dann
*Ja, ich will 8 Werte überschreiben*.

Über REST und MCP gilt dieselbe Regel: `POST /accounting/periods/{period}/budgets/copy` (`copy_budgets`) antwortet **422 mit der Zahl der
Werte, die sich ändern** (`values`), und ihrer Liste (`changes`, siehe [API](api.md)), solange `confirm_overwrite` nicht `true` ist; mit ihm nennt
die Antwort `from`, `copied`, `replaced` (die überschriebenen Werte) und `changes`. `POST /accounting/periods` nimmt `copy_budgets: true` (`create_period`).

### Plan und Ist

Der Bericht **Kostenstellen** zeigt das geplante Ergebnis jeder Kostenstelle neben ihrem Ergebnis nach der Umlage und die Differenz
(Ergebnis − Plan; positiv = besser als geplant).

Der Bericht **Budget (Plan und Ist)** zeigt je Kostenstelle – oder für die gewählte – jedes Ertrags- und Aufwandskonto, das ein Budget
oder Buchungen in der Periode hat, mit Plan, Ist und Differenz, die Summen der Erträge und Aufwände und das Ergebnis. Die Beträge stehen
wie in der Erfolgsrechnung (Erträge und Kosten positiv); die **Differenz ist positiv, wo es besser ist als geplant**: mehr Erträge,
weniger Kosten. Umlagen zählen, sobald sie gebucht sind (beim Abschluss), die Abschlussbuchungen nicht. Eine Kostenstelle mit nur einem
geplanten Ergebnis zeigt ihre Konten ohne Plan und vergleicht das Ergebnis.

Beispiel (erfundene Zahlen): Das Ferienlager ist wie oben geplant. Gebucht wurden 2027: Teilnahmebeiträge 9.350,00 mit 150,00
Ermäßigungen, Verpflegung 2.140,00 und Fahrtkosten 1.800,00.

| Konto | Plan | Ist | Differenz |
|---|---|---|---|
| **Ferienlager** | | | |
| *Erträge* | | | |
| Einnahmen aus Veranstaltungen | 9.000,00 | 9.350,00 | 350,00 |
| Gewährte Ermäßigungen | 0,00 | −150,00 | −150,00 |
| Summe Erträge | 9.000,00 | 9.200,00 | 200,00 |
| *Aufwände* | | | |
| Verpflegung | 2.000,00 | 2.140,00 | −140,00 |
| Fahrtkosten | 1.800,00 | 1.800,00 | 0,00 |
| Summe Aufwände | 3.800,00 | 3.940,00 | −140,00 |
| **Ergebnis** | 5.200,00 | 5.260,00 | 60,00 |

Gelesen: Das Ferienlager hat 200,00 mehr eingenommen als geplant (mehr Teilnehmende, abzüglich Ermäßigungen, die niemand geplant hat) und
140,00 mehr für Verpflegung ausgegeben – insgesamt 60,00 besser als geplant. Der Bericht *Kostenstellen* sagt dasselbe in einer Zeile:
Ergebnis 5.260,00, Budget 5.200,00, Differenz 60,00.

Dasselbe mit der Umlage: Das Ferienlager plant zusätzlich *Interne Umlagen* 300,00 (geplantes Ergebnis 4.900,00), die Verwaltung plant
Porto 300,00 und *Interne Umlagen* −300,00 (geplantes Ergebnis 0,00). Die Verwaltung gibt 280,00 für Porto aus; der Abschluss legt sie
auf das Ferienlager um (Schlüssel: der ganze Rest an das Ferienlager):

| Kostenstelle | Konto | Plan | Ist | Differenz |
|---|---|---|---|---|
| Ferienlager | Interne Umlagen | 300,00 | 280,00 | 20,00 |
| Ferienlager | Ergebnis | 4.900,00 | 4.980,00 | 80,00 |
| Verwaltung | Porto | 300,00 | 280,00 | 20,00 |
| Verwaltung | Interne Umlagen | −300,00 | −280,00 | −20,00 |
| Verwaltung | Ergebnis | 0,00 | 0,00 | 0,00 |

Gut zu wissen:

- **Grenzen:** Ein Budget gilt je Kostenstelle und Periode – nicht je Veranstaltung und nicht über mehrere Perioden; es wird nur auf Wunsch in die
  nächste Periode übernommen (oben). Ohne Kostenstellen gibt es ein Budget, das der Standard-Kostenstelle.
- **Vorteile:** Nichts doppelt tippen – das Ist kommt aus den Buchungen; der Plan lässt sich jederzeit ändern, ohne Spuren in den Büchern;
  der Bericht lässt sich als Excel, CSV oder PDF für den Vorstand oder die Generalversammlung exportieren.
- REST und MCP: siehe [API](api.md) (`get_budgets`, `save_budgets`, `copy_budgets`, `get_report` mit `budget`).

Diese Beispiele sind Tests von Kasmin.

### Budgets verwenden

*Finanzen → Einstellungen → Buchhaltung → Budgets verwenden* schaltet die Budgets ein und aus – neben *Kostenstellen
verwenden* und *Fonds verwenden* und wie diese nur sichtbar, solange die [Buchhaltung verwendet wird](#buchhaltung-verwenden--oder-nur-rechnungen).
Eine neue Installation hat sie **aus**, außer beim [Installieren](../operations/installation.md#buchhaltung) wurde das Häkchen *Budgets* gesetzt;
eine Installation einer früheren Version, die Budgets hat, behält sie nach dem Update **ein**, eine ohne Budgets hat sie aus.

**Warum ein Schalter:** Viele Vereine planen nie ein Budget in Kasmin – sie führen es in einer Tabelle oder gar nicht. Für sie sind
Dialog, Knopf, Kästchen, Bericht und zwei leere Spalten nur Ballast. Ausgeschaltet ist nichts von den Budgets zu sehen; eingeschaltet
ist alles wieder da.

| Budgets verwenden | ein | aus |
|---|---|---|
| *Buchungsperioden → Budget* und *Budget aus voriger Periode* | sichtbar | nicht sichtbar |
| *Buchungsperioden → Neue Periode*: *Budgets der vorigen Periode übernehmen* | sichtbar (Standard: aus) | nicht sichtbar, nichts wird übernommen |
| Bericht *Budget (Plan und Ist)* | in der Liste der Berichte | nicht in der Liste |
| Bericht *Kostenstellen* | mit *Budget* und *Differenz* | ohne diese zwei Spalten |
| [Berichtspaket](#berichtspaket-für-die-rechnungsprüfung) | mit dem Budget, wenn die Periode eines hat | ohne Budget |
| REST und MCP (`get_budgets`, `save_budgets`, `copy_budgets`, `get_report` mit `budget`, `copy_budgets: true` beim Anlegen einer Periode) | wie oben beschrieben | **`409`** mit dem Grund (MCP: der Fehler `HTTP 409`) |
| Schon eingegebene Budgets | werden verwendet | **bleiben gespeichert**, nur nicht sichtbar |

```text
 2027: Budgets verwenden ein ──► Ferienlager geplant 5.200,00, Verwaltung −300,00 (3 + 1 Werte gespeichert)
          │ ausschalten
          ▼
 2028: kein Dialog, kein Bericht, keine Spalten ──► die 4 Werte von 2027 bleiben in der Datenbank
          │ wieder einschalten
          ▼
       Bericht Budget 2027: Plan 5.200,00, Ist 5.260,00, Differenz 60,00 – wie vorher
```

Gut zu wissen:

- **Umschalten geht immer**, in beide Richtungen und auch mit Budgets: Nichts wird gelöscht, die Budgets werden nur ausgeblendet.
- Eine Kostenstelle, die gelöscht wird, während Budgets aus sind, nimmt ihr Budget trotzdem zu der gewählten Kostenstelle mit (siehe
  die Regeln oben) – die Budgets sind also vollständig, wenn sie wieder eingeschaltet werden.
- Ohne Buchhaltung sind auch die Budgets aus, egal was der Schalter sagt; er bleibt für das Einschalten der Buchhaltung erhalten.
- Die Änderung steht im Änderungsprotokoll als `accounting.budgets_changed` (Kategorie *Finanzen und Buchhaltung*) mit altem und neuem
  Wert und wo sie gemacht wurde (`global` in der Verwaltung, `api` über REST oder MCP).
- REST und MCP: `use_budgets` in `GET|PATCH /settings` (`update_settings`), siehe [API](api.md).

## Anzahlungen für spätere Veranstaltungen

<a id="deferrals"></a>

Eine Unterkunft wird oft ein bis drei Jahre im Voraus gebucht, mit einer Anzahlung. Als Aufwand im Jahr der Zahlung gebucht, ließe sie
dieses Jahr schlechter und das Veranstaltungsjahr besser aussehen, als sie sind – und der Fonds des Ferienlagers trüge Kosten des falschen Jahres.
Umgekehrt passiert dasselbe, wenn Familien für eine Veranstaltung eines späteren Jahres bezahlen. Kasmin **grenzt** solche Beträge
deshalb selbst **ab**:

- Eine Zeile auf einem **Aufwandskonto**, deren **Veranstaltung** nach dem Ende der Periode der Buchung beginnt, wird stattdessen auf das
  Systemkonto **Geleistete Anzahlungen** (Vermögen) gebucht. Eine Zeile auf einem **Ertragskonto** kommt auf **Erhaltene Anzahlungen**
  (Verbindlichkeit). Die Zeile behält ihr eigentliches Konto, ihre Kostenstelle und ihre Veranstaltung (das Journal zeigt
  *Geleistete Anzahlungen → Unterkunft*).
- Am **ersten Tag der Periode der Veranstaltung** – sobald es diese Periode gibt – bucht Kasmin sie auf das eigentliche Konto und die
  Kostenstelle um: eine Buchung je Veranstaltung, der Art *Anzahlung umgebucht*, vom System, mit dem Datum dieses ersten Tages. Ergebnis,
  Fonds und Statistik der Veranstaltung haben sie dann im Jahr der Veranstaltung.

Woher die Zeile kommt, ist gleich: eine Eingangsrechnung oder eine Auslage mit der Veranstaltung, eine eingegebene Buchung mit der
Veranstaltung in einer Aufwandszeile, eine Rechnung für die Veranstaltung. Ohne Veranstaltung wird nichts abgegrenzt –
wählen Sie die Veranstaltung (siehe [Die Veranstaltung einer Buchung](#die-veranstaltung-einer-buchung)).

### Das Beispiel: eine Anzahlung von 1.000,00 zwei Jahre im Voraus (ein Test von Kasmin)

Die Perioden sind Kalenderjahre. *Ferienlager 2029* beginnt am 22. Juli 2029, seine Reihe bucht auf die Kostenstelle *Ferienlager*.

```text
 2027                              2028                       2029
 ──┬───────────────────────────────┬──────────────────────────┬──────────────────────────────────────
   │10.03. Eingangsrechnung 1.000   │ nichts wird umgebucht:   │01.01. Kasmin bucht die Anzahlungen um
   │       Geleistete Anzahlungen   │ die Periode 2029 gibt    │       Unterkunft 1.000 (Ferienlager)
   │       1.000 → Unterkunft       │ es noch nicht            │         an Geleistete Anzahlungen 1.000
   │       an Verbindl. 1.000       │                          │       Erhaltene Anzahlungen 400 an
   │15.03. von der Bank bezahlt     │ Abschluss 2028:          │         Einnahmen aus Veranstaltungen 400
   │15.11. Rechnung an Zahlende 400 │  noch abgegrenzt         │22.07. das Ferienlager
   │       Forderungen an           │                          │31.12. Abschluss 2029: beides im Ergebnis
   │       Erhaltene Anzahlungen 400│                          │       von 2029, der Fonds des Ferienlagers
   │Abschluss 2027: Ergebnis        │                          │       trägt es
   │       0, Bilanz: geleistete    │                          │
   │       1.000, erhaltene 400     │                          │
```

| Tag | Buchung | Soll | Haben |
|---|---|---|---|
| 10.03.2027 | Eingangsrechnung *Hillside Lodge* mit der Veranstaltung | *Geleistete Anzahlungen* (→ Unterkunft, Ferienlager) 1.000,00 | *Verbindlichkeiten aus Lieferungen* 1.000,00 |
| 15.03.2027 | Zahlung | *Verbindlichkeiten aus Lieferungen* 1.000,00 | *Bank* 1.000,00 |
| 15.11.2027 | Rechnung an eine zahlende Person für das Ferienlager 2029 | *Forderungen* 400,00 | *Erhaltene Anzahlungen* (→ Einnahmen aus Veranstaltungen) 400,00 |
| 01.01.2029 | Anzahlung umgebucht (Kasmin) | *Unterkunft* (Ferienlager) 1.000,00 | *Geleistete Anzahlungen* 1.000,00 |
| 01.01.2029 | Anzahlung umgebucht (Kasmin, dieselbe Buchung) | *Erhaltene Anzahlungen* 400,00 | *Einnahmen aus Veranstaltungen* (Ferienlager) 400,00 |

Ergebnis: Die Erfolgsrechnungen 2027 und 2028 haben weder die 1.000,00 noch die 400,00; ihre Bilanzen zeigen *Geleistete Anzahlungen*
1.000,00 und *Erhaltene Anzahlungen* 400,00. 2029 hat Aufwand und Ertrag, und die Statistik von *Ferienlager 2029* zählt die 1.000,00
als Unterkunft. In diesem Beispiel wurde die Periode 2029 am 5. Jänner 2029 angelegt: Das Anlegen hat die Anzahlungen sofort umgebucht,
mit Datum 1. Jänner. Im Voraus angelegt (z. B. im November 2028), bucht der Nachtlauf sie am 1. Jänner um.

### Wann Kasmin umbucht

| Lage | Was passiert |
|---|---|
| Die Periode der Veranstaltung gibt es, und ihr erster Tag ist gekommen | umgebucht vom Nachtlauf, von *Fehlende Belege buchen*, beim Anlegen der Periode – und spätestens beim **Abschluss** dieser Periode, der zuerst umbucht, was fällig ist |
| Die Periode der Veranstaltung gibt es noch nicht | sie warten; die Seite *Anzahlungen* sagt *wenn ihre Periode angelegt wird* |
| Die Veranstaltung wird **verschoben**, bevor umgebucht wurde | sie folgen dem neuen Datum (gebucht wird nichts) |
| Die Veranstaltung wird in eine Periode verschoben, die **begonnen hat** (oder ins Jahr der Zahlung) | sofort umgebucht, mit dem ersten Tag dieser Periode – nie vor der letzten Buchung der Anzahlung |
| Die Veranstaltung wird nach dem Umbuchen in eine spätere Periode **verschoben** | die Umbuchung wird zurückgenommen, mit Datum heute (*Anzahlung … wieder abgegrenzt*), und sie warten auf die neue Periode |
| Die Veranstaltung wird in eine spätere Periode **verschoben**, nachdem Erträge oder Aufwände mit ihr **direkt ins Ergebnis** gebucht wurden (die Veranstaltung lag damals in der Periode der Buchung) | sie werden in ihrer Periode abgegrenzt – mit Datum heute oder, wenn heute später ist, dem letzten Tag der Periode, nie vor der letzten von ihnen – (Art *Abgegrenzt: Veranstaltung verschoben*) und warten wie eine Anzahlung auf die neue Periode; zurück in diese Periode verschoben, werden sie zurückgebucht. Nur offene Perioden: Eine abgeschlossene Periode behält ihr Ergebnis |
| Die Veranstaltung wird **abgesagt** | seit 0.42 fragt der Dialog beim Absagen *Anzahlungen sofort ins Ergebnis buchen?* mit einem Häkchen je Anzahlung und hält die anderen an ([Kalender → Anzahlungen einer abgesagten Veranstaltung](calendar.md#anzahlungen-einer-abgesagten-veranstaltung)); angehalten bucht Kasmin sie nicht mehr um, *Findet doch statt* hebt das auf. Auch von Hand: *Finanzen → Buchungen → Anzahlungen → Anhalten*. Eine Rückzahlung, **mit der Veranstaltung** gebucht, solange sie noch in einer späteren Periode liegt, nimmt die Anzahlung von selbst zurück (die Gutschrift kommt auch auf *Geleistete Anzahlungen*). Was verloren ist: **Jetzt ins Ergebnis buchen** (Datum und Grund) – auf das eigentliche Konto und die Kostenstelle, endgültig |
| Eine Buchung für eine Veranstaltung, deren Periode schon begonnen hat (ein alter Beleg, spät gebucht) | in ihrem eigenen Jahr abgegrenzt und sofort ins Jahr der Veranstaltung umgebucht |

*Finanzen → Buchungen → Anzahlungen* zeigt jede Veranstaltung mit Abgrenzungen: die Beträge auf beiden Konten, den Tag der Umbuchung und das
Anhalten. Die **Abschlussvorschau** zeigt *In diese Periode umgebuchte Anzahlungen* (gebucht oder *beim Abschluss*) und *In spätere
Perioden abgegrenzte Anzahlungen* und warnt, wenn eine Veranstaltung der Periode angehalten ist.

**Korrigiert wird über die Belege**, wie immer: Die Gutschrift einer abgegrenzten Rechnung wird ebenfalls abgegrenzt (oder nimmt, wenn
schon umgebucht wurde, den Ertrag im Jahr der Veranstaltung zurück), das Storno einer eingegebenen Buchung geht über das eigentliche
Konto zurück. Auf den beiden Systemkonten wird nichts eingegeben – Kasmin führt sie.

### Grenzen und Vorteile

- **Vorteile:** Das Ergebnis jedes Jahres, die Fonds und die Statistik je Veranstaltung stimmen ohne eine Buchung von Hand; die Bilanz
  zeigt dazwischen den Anspruch (geleistete) und die Verpflichtung (erhaltene Anzahlungen).
- **Nur mit Veranstaltung:** Die Veranstaltung muss es geben, wenn die Anzahlung gebucht wird – legen Sie die Veranstaltung des
  übernächsten Jahres früh an, als Entwurf. Eine Anzahlung ohne Veranstaltung ist Aufwand ihres Jahres.
- **Nach Zahlung (seit 0.42):** Die Einnahmen-Ausgaben-Rechnung zählt Geld, wenn es fließt: Die Anzahlung ist Geld, das 2027 gegangen ist,
  also **Ausgabe von 2027** auf dem Konto, auf das sie im Ergebnis geht (*Unterkunft*, Kostenstelle *Ferienlager*) – eine erhaltene
  Anzahlung ist Einnahme des Jahres, in dem sie eingeht. Die Abgrenzung bleibt in Bilanz, Vermögensübersicht, Journal und Statistik der
  Veranstaltung; siehe [Anzahlungen nach dem Zufluss-Prinzip](#anzahlungen-nach-dem-zufluss-prinzip).
- **Daten der Perioden:** Ändern sich die Daten einer Periode, nachdem Kasmin Anzahlungen in sie umgebucht hat, behält die Umbuchung
  ihren Tag.
- Belege von vor dem Beginn der Buchhaltung werden nicht abgegrenzt (sie gehören in die Zeit davor, siehe die Eröffnung). Anlagen,
  Umlagen und Abschlüsse werden nie abgegrenzt.
- REST und MCP: `GET /accounting/deferrals` (`list_deferrals`), `POST /accounting/deferrals/{event}/hold` mit `hold` true oder false
  (`hold_deferrals`), `POST /accounting/deferrals/{event}/write-off` mit `date` und `reason` (`write_off_deferrals`; braucht zusätzlich `approvals:decide`, 0.42); jede Zeile einer
  Buchung hat `real_account`; die Abschlussvorschau hat `deferrals` mit `moved` und `carried`.

### Mitgliedsbeiträge für eine spätere Periode

Seit Paket 17 nennt ein Mitgliedsbeitrag seinen Zeitraum (Monat, Quartal, Halbjahr oder Jahr, siehe
[Mitgliedschaften](memberships.md#das-beitragsintervall)). Eine Rechnung, die **vor ihrem Zeitraum** entsteht und deren Zeitraum in
einer **späteren Buchungsperiode** liegt als der Tag der Rechnung, wird genauso abgegrenzt – ohne Veranstaltung: Der Ertrag geht auf
**Erhaltene Anzahlungen** mit dem ersten Tag des Beitragszeitraums, und Kasmin bucht ihn am **ersten Tag der Buchungsperiode**
dieses Tages auf das Ertragskonto der Mitgliedsart (und ihre Kostenstelle) um, eine Buchung je Tag, Art *Anzahlung umgebucht*,
Text *Mitgliedsbeiträge für den Zeitraum ab 01.01.2028 in ihre Buchungsperiode 2028 umgebucht*. Der nächtliche Lauf, *Fehlende
Belege buchen* und der Abschluss buchen sie um, wie bei Veranstaltungen.

```text
 Perioden sind Kalenderjahre; Monatsbeitrag 10,00, 5 Tage vor dem Monat verrechnet

 27.12.2027  Rechnung „Mitgliedsbeitrag Jänner 2028“    Forderungen 10,00 an Erhaltene Anzahlungen 10,00 (→ Mitgliedsbeiträge, ab 01.01.2028)
 26.11.2027  Rechnung „Mitgliedsbeitrag Dezember 2027“  Forderungen 10,00 an Mitgliedsbeiträge 10,00   (gleiche Buchungsperiode: sofort Ertrag)
 31.12.2027  Abschluss 2027: der Jänner-Beitrag steht in der Bilanz (Erhaltene Anzahlungen 10,00), nicht im Ergebnis 2027
 01.01.2028  Kasmin bucht um                            Erhaltene Anzahlungen 10,00 an Mitgliedsbeiträge 10,00
```

- Nichts wird abgegrenzt, wenn der Beitragszeitraum in der Buchungsperiode der Rechnung liegt – mit Perioden von Oktober bis
  September ist ein im Dezember verrechneter Jänner-Beitrag sofort Ertrag dieser Periode.
- Eine **Gutschrift** vor dem Umbuchen wird mit demselben Tag abgegrenzt und hebt die Abgrenzung auf; nach dem Umbuchen nimmt sie den
  Ertrag in der Periode des Beitrags zurück.
- Das Umbuchen wartet, solange es die Buchungsperiode des Beitrags nicht gibt (rechtzeitig anlegen); die Beitrittsgebühr und
  Rechnungen über Mitgliedsbeiträge von vor Paket 17 (ein ganzes Jahr ohne Tage) werden nie abgegrenzt.
- Die Seite *Anzahlungen* und die Vorschau des Abschlusses zeigen die abgegrenzten Mitgliedsbeiträge als eigene Zeile je erstem Tag
  ihres Zeitraums – *Mitgliedsbeiträge ab 01.01.2028*, mit dem Tag der Umbuchung (seit 154B, Paket 19); REST: `membership_fees` in
  `GET /accounting/deferrals` und in der Vorschau des Abschlusses.

## Abschluss

*Buchungsperioden → Abschließen* zeigt zuerst eine Vorschau: je Kostenstelle das Ergebnis, die Umlage und das Ergebnis danach; je Fonds
den Wert vorher, das Ergebnis und den Wert danach; und jede Warnung (gekürzte Fixbeträge, eine Kostenstelle mit Erträgen, die in keinem
Schlüssel vorkommt, ein Fonds, der negativ wird, eine Veranstaltung der Periode, deren Anzahlungen angehalten sind); die in die Periode
umgebuchten und die in spätere abgegrenzten Anzahlungen (siehe [Anzahlungen für spätere Veranstaltungen](#anzahlungen-für-spätere-veranstaltungen)).
Fehler (eine umgelegte Kostenstelle ohne Schlüssel, eine frühere Periode noch offen) verhindern den Abschluss. Das Abschließen bucht zuerst
die Anzahlungen für Veranstaltungen der Periode in sie um, dann die Abschreibungen und die Umlagen, überträgt jedes Ergebnis in seinen
Fonds, stellt Erträge und Aufwände auf 0 und sperrt die Periode. Perioden werden in der Reihenfolge ihrer Daten abgeschlossen.

Was der Abschluss bucht, wird **im Moment, in dem er die Periode sperrt,** noch einmal berechnet und nicht aus der Vorschau übernommen:
Eine Buchung, die dazwischen kommt – von einer anderen Person, einem Import oder dem Nachtlauf –, wird wie jede andere abgeschrieben,
umgelegt und in den Fonds übertragen. Während ein Abschluss läuft, warten Buchungen in die Periode auf ihn und werden dann abgelehnt
(die Periode ist abgeschlossen); ein Abschluss wartet auf die Buchungen, die gerade laufen.

## Stände von Bank und Kasse

<a id="money-accounts"></a>

Die Seite *Finanzen → Bank- und Kassakonten* gibt es seit Paket 19 nicht mehr (ihre alte Adresse führt zur Seite des Bankimports):

| Früher auf *Bank- und Kassakonten* | Jetzt |
|---|---|
| der Stand jedes Bank- und Kassakontos | *Finanzen → Übersicht* ([Kontenplan](#chart-of-accounts)), Bilanz, Gruppe *Flüssige Mittel* der Aktiva |
| das Kontoblatt eines Kontos | ein Klick auf das Konto in der Übersicht oder auf ein Konto in der Liste der Buchungen |
| der Stand laut Kontoauszug zum Vergleich, die einem Konto zugeordneten Fonds, die ungeklärten Zahlungen | *Finanzen → Zahlungen → Eingänge*, die Seite des **Bankimports**: der Kasten *Bank- und Kassakonten* über der Liste |

Auf der Seite der Zahlungen zeigt der Kasten *Bank- und Kassakonten* je Bank- und Kassakonto den Stand von heute; tippen Sie den
**Stand laut Kontoauszug** ein (so, wie man Beträge tippt: `5700`, `5.700,00` oder `5,700.00`), und er sagt, ob er übereinstimmt oder wie
groß die Differenz ist. Mit Fonds listet er die Fonds, die
dem Konto zugeordnet sind. *Kontoblatt* öffnet alle Zeilen des Kontos mit dem laufenden Stand.

Der Bankimport ordnet die Zeilen des Auszugs den Buchungen zu: Eingänge den Rechnungen, Ausgänge den schon gebuchten Auszahlungen
(*Finanzen → Zahlungen → Ausgänge*) – siehe [Bankabgleich](bank-reconciliation.md).

Der Stand eines Bankkontos stimmt auch dann mit dem Auszug überein, wenn Zahlungen noch nicht zugeordnet sind: Jede importierte
Zahlung wird am Tag der Zahlung gebucht, die noch nicht zugeordneten gegen das Systemkonto **Ungeklärte Zahlungen** (siehe
[Rechnungen und Zahlungen → Ungeklärte Zahlungen](invoices.md#ungeklärte-zahlungen)). Unter den Konten zeigt der Kasten, wie viel
noch ungeklärt ist und wie viele Zahlungen warten. Auf *Ungeklärte Zahlungen* wird nichts von Hand eingegeben.

## Berichte

<a id="reports"></a>

*Finanzen → Berichte*:

| Bericht | Zeigt | Für |
|---|---|---|
| Bilanz | Vermögen, Verbindlichkeiten und Eigenkapital (Fonds und noch nicht abgeschlossenes Ergebnis), nach den Gruppen des Kontenplans | einen Tag |
| Erfolgsrechnung | Erträge und Aufwände je Konto nach den Gruppen des Kontenplans, auf Wunsch einer Kostenstelle | eine Periode |
| **Einnahmen-Ausgaben-Rechnung** | Geld, das herein- und hinausging, nach dem, wofür es war (nach Zahlung) – siehe unten | eine Periode |
| **Vermögensübersicht** | Vermögen und Schulden nach den Gruppen des Kontenplans, Reinvermögen und die Fonds – siehe unten | einen Tag, auf Wunsch im Vergleich mit einem zweiten Tag |
| Kostenstellen | Erträge, Aufwände, Umlage, Ergebnis – mit [Budgets](#budgets-verwenden) auch Budget und Differenz | eine Periode |
| **Budget (Plan und Ist)** – nur mit [Budgets](#budgets-verwenden) | Plan, Ist und Differenz je Ertrags- und Aufwandskonto, die Summen und das Ergebnis je Kostenstelle, auf Wunsch nur einer – siehe [Plan und Ist](#plan-und-ist) | eine Periode |
| Fondsspiegel | Anfang, Ergebnis, Umbuchungen, Ende – vorläufig, solange die Periode offen ist | eine Periode |
| Kontoblatt | alle Zeilen eines Kontos mit laufendem Stand | von – bis |
| Offene Posten | was Personen schulden und was ihnen geschuldet wird, je Person (vertraulich), mit den ungeklärten Zahlungen als *noch nicht zugeordnet* | einen Tag |
| **Offene Vorschüsse** | jeder bis zum Tag ausgegebene Vorschuss mit dem, was an dem Tag davon noch offen ist: Person (vertraulich), ausgegeben am, Zweck, Betrag, offen, und die Summe – aus den Büchern (Belege, Rückzahlungen und Ausbuchungen bis zum Tag) | ein Tag |
| **Journal** | jede Buchung der Periode mit ihren Zeilen (vertraulich) | eine Periode |

**Nach den Gruppen des Kontenplans (Paket 19).** Bilanz, Erfolgsrechnung, Einnahmen-Ausgaben-Rechnung, Vermögensübersicht und Budget
zeigen die Konten unter ihren [Gruppen](#gruppen), jede Gruppe mit einer Zeile *Summe &lt;Gruppe&gt;*, danach die Summe der Art:

```text
 Aufwände
   Veranstaltungen
     Unterkunft                    4.200,00
     Verpflegung                   1.300,00
   Summe Veranstaltungen           5.500,00
   Verwaltung
     Versicherungen                  400,00
   Summe Verwaltung                  400,00
 Summe Aufwände                    5.900,00
```

Jeder Bericht lässt sich als Excel, CSV oder PDF herunterladen; jeder Download wird im Protokoll vermerkt. Das Journal kommt als PDF in
ausgerichteten Spalten aus reinem Text statt als Tabelle: Ein Jahr hat einige Tausend Zeilen, und als Tabelle bräuchte das PDF mehr
Speicher, als ein kleines Webhosting hergibt.

**Ein langes Journal kommt in Teilen (seit 0.45).** Ein PDF fasst höchstens etwa **12.000 gedruckte Zeilen** – etwa 3.000
Buchungen mit drei Zeilen, etwa 15 Sekunden und 80 MB auf einem kleinen Webhosting. Ein längeres Journal wird in **Teilen nach
ganzen Tagen** gedruckt (ein Tag wird nie geteilt): Die Seite zeigt *Teil* neben den Knöpfen (*Teil 2: 01.04.2026 – 30.06.2026*),
PDF druckt den gewählten; jeder Teil hat seinen eigenen Titel („Journal 2026, Teil 2 von 4 (…)“). Die Summen laufen von Teil zu
Teil weiter wie auf den Seiten eines Journals auf Papier: Teil 2 und die weiteren beginnen mit *Übertrag aus den Teilen davor*,
jeder Teil endet mit *Summe dieses Teils* und *Übertrag auf den nächsten Teil* – der letzte Teil mit der *Summe* der ganzen
Periode:

```
Teil 1 (Jän–Mär)                          Soll       Haben
  … Buchungen …
  Summe dieses Teils                  10.000,00  10.000,00
  Übertrag auf den nächsten Teil      10.000,00  10.000,00
Teil 2 (Apr–Jun)
  Übertrag aus den Teilen davor       10.000,00  10.000,00
  … Buchungen …
  Summe dieses Teils                   4.000,00   4.000,00
  Summe                               14.000,00  14.000,00   (letzter Teil: die ganze Periode)
```

Excel und CSV haben immer das ganze Journal. Beispiel: 10.000 Buchungen mit drei Zeilen (etwa 50.000 gedruckte Zeilen) → 4–5 Teile zu je
etwa 15 s; als ein PDF dauerten sie mehrere Minuten und brauchten mehr als 256 MB. Das **Berichtspaket** enthält dann jeden
Bericht, nennt aber statt des Journals seine Teile („Das Journal dieser Periode ist lang: Es wird in 5 Teilen … gedruckt“). REST:
`?format=pdf&part=2`, der Header `X-Journal-Parts` sagt, wie viele.

Die Seite zeigt höchstens **1.000 Zeilen** eines Berichts (ein Hinweis sagt, wie viele es sind); die Downloads haben alle – das
Journal von 10.000 Buchungen als Seite brauchte mehr Speicher, als ein kleines Webhosting hergibt.

Oben auf der Seite gibt es zwei weitere Knöpfe: **Berichtspaket (PDF)** für die Rechnungsprüfung und **Export für die Steuerberatung**
– beide weiter unten.

## Einnahmen-Ausgaben-Rechnung und Vermögensübersicht

### Welche Abschlüsse braucht eine Organisation?

Das hängt vom Land und von der Größe der Organisation ab. Für **Vereine in Österreich** (Vereinsgesetz 2002), so wie wir das Gesetz
verstehen:

| Größe | Abschluss | In Kasmin |
|---|---|---|
| Gewöhnliche Einnahmen **oder** gewöhnliche Ausgaben bis 1 Million Euro – die meisten Vereine | eine **Einnahmen-Ausgaben-Rechnung** samt **Vermögensübersicht**, innerhalb von fünf Monaten nach dem Ende des Rechnungsjahres (§ 21) | *Einnahmen-Ausgaben-Rechnung*, *Vermögensübersicht* |
| Mehr als 1 Million Euro in zwei Rechnungsjahren hintereinander | ab dem folgenden Jahr ein **Jahresabschluss**: Bilanz und Gewinn- und Verlustrechnung (§ 22) | *Bilanz*, *Erfolgsrechnung* |
| Mehr als 3 Millionen Euro in zwei Rechnungsjahren hintereinander (oder mehr als 1 Million Euro im Jahr an öffentlich gesammelten Spenden) | ein **erweiterter Jahresabschluss** mit Anhang, **geprüft** von einer Abschlussprüferin oder einem Abschlussprüfer (§ 22) | Bilanz und Erfolgsrechnung als Grundlage; Anhang und Prüfung liegen außerhalb von Kasmin |

Die Rechnungsprüfer:innen des Vereins prüfen die Finanzen innerhalb von vier Monaten, nachdem die Einnahmen-Ausgaben-Rechnung erstellt
ist (§ 21) – dafür ist das [Berichtspaket](#berichtspaket-für-die-rechnungsprüfung) gedacht.

**Bitte klären Sie mit Ihrer Steuerberatung**, welche Abschlüsse Sie brauchen: Die Grenzen oben sind unser Verständnis des Gesetzes und
können sich ändern, das Steuerrecht (z. B. die Umsatzsteuer) hat eigene Regeln, und andere Länder haben andere Regeln und Grenzen –
auch in Deutschland und der Schweiz hängt es von der Rechtsform, der Größe und davon ab, ob die Organisation ein Unternehmen betreibt.
Kasmin hat immer alle vier Abschlüsse, Sie können also abgeben, was verlangt wird.

### Einnahmen-Ausgaben-Rechnung: Geld herein, Geld hinaus

Die Einnahmen-Ausgaben-Rechnung zählt **Geld, wenn es fließt** (nach Zahlung): was in der Periode auf die Bank- und Kassakonten kam und
von ihnen wegging, und wofür. Kasmin braucht dafür keine zweite Buchhaltung – sie wird aus den normalen doppelten Buchungen abgeleitet:

```text
 eine Buchung, die Geld auf einem Bank- oder Kassakonto bewegt
   │
   │  wofür war es? – die anderen Zeilen der Buchung sagen es:
   │
   ├─ ein Ertrags- oder Aufwandskonto ......... dieses Konto (mit seiner Kostenstelle)
   ├─ ein offener Posten: eine Rechnung, eine
   │  Auslage, ein Guthaben, ein Vorschuss .... wofür der offene Posten steht – Kasmin verfolgt ihn
   │                                            zurück zur Buchung, die ihn angelegt hat
   ├─ ein anderes Bank- oder Kassakonto ....... eine Umbuchung zwischen eigenen Konten: bleibt weg
   └─ Ausrüstung, ein Darlehen, Eigenkapital .. „sonstige Ein- und Auszahlungen“ mit diesem Konto
```

**Offene Posten zurückverfolgen.** Eine Rechnung bucht die Forderung an die zahlende Person gegen ihre Ertragszeilen; die Zahlung bucht
dann die Bank gegen die Forderung. In der Zahlungszeile steht nur „Forderungen“, also sieht Kasmin nach, wofür die Forderung dieser
Rechnung steht:

```text
 1. April: Rechnung 2027-014 (Alex Ash)          15. April: Zahlung von 400,00
 Forderungen  Alex Ash          400,00  Soll      Bank                      400,00  Soll
   Einnahmen aus Veranstaltungen 450,00 Haben       Forderungen Alex Ash    400,00  Haben
   Gewährte Ermäßigungen         50,00  Soll        (Beleg: 2027-014)
            │                                                │
            └──────── der offene Posten „2027-014“ ──────────┘
                                   │
                                   ▼
   Einnahmen-Ausgaben-Rechnung:  Einnahmen aus Veranstaltungen  +450,00,  Gewährte Ermäßigungen  −50,00
```

Ebenso ist die Auszahlung einer Auslage eine Ausgabe auf dem Konto und der Kostenstelle, mit denen die Auslage freigegeben wurde, und die
Rückzahlung einer stornierten Rechnung nimmt die Einnahmen dieser Rechnung zurück.

**Geld, das in einem offenen Posten wartet** – ein ausgegebener Vorschuss, eine Person, die im Voraus zahlt (ein Guthaben), eine noch
nicht zugeordnete Zahlung (auf *Ungeklärte Zahlungen*) –, bleibt zuerst bei seinem Konto. Wird der offene Posten später in derselben Periode erledigt, bekommt das
Geld die Kategorien dessen, was ihn erledigt hat:

```text
 1. Juni: Vorschuss 300,00 per Überweisung   20. August: Belege Verpflegung 250,00    20. August: 50,00 bar zurück
 Bank −300,00  ──▶  „Vorschüsse“  ──────────▶ rechnen 250,00 des Vorschusses ab ───▶ erledigt den Rest von 50,00
                                              → die 300,00 vom Juni sind jetzt          → +50,00 und die letzten −50,00
                                                Verpflegung −250,00, Vorschüsse −50,00    vom Juni heben sich auf
 Ergebnis in der Rechnung des Jahres:  Verpflegung 250,00 Ausgaben, nichts unter „Vorschüsse“
```

**Sonstige Ein- und Auszahlungen** sind Geldbewegungen, die weder Einnahme noch Ausgabe sind: ein noch nicht verwendetes Guthaben einer
zahlenden Person, ein Vorschuss, der am Ende der Periode noch nicht abgerechnet ist, ein Darlehen, der Kauf von Ausrüstung, die als Vermögen
geführt wird, und im ersten Jahr die Zahlungen anderer offener Posten aus der Zeit vor dem Start der Buchhaltung (z. B. *Guthaben aus der
Zeit vor dem Start*). Sie stehen in einem eigenen Abschnitt, damit die Rechnung immer aufgeht:

> Geldbestand am Anfang + Einnahmen − Ausgaben ± sonstige Ein- und Auszahlungen = Geldbestand am Ende

Die letzte Zeile, *Kontrolle (muss 0 sein)*, zeigt genau das. Eröffnungsbuchungen sind keine Bewegung: Ihr Geld zählt zum Geldbestand am
Anfang. Mit einer gewählten **Kostenstelle** zeigt der Bericht nur die Einnahmen und Ausgaben dieser Kostenstelle (Geld wird nicht je
Kostenstelle geführt, darum fehlen Geldbestand und sonstige Ein- und Auszahlungen).

#### Einnahmen-Ausgaben je Kostenstelle folgt den Umbuchungen

Seit Paket 08 (PR5) **folgt Geld mit Veranstaltung der Kostenstelle ihrer Reihe**: Werden Buchungszeilen von Veranstaltungen auf eine andere
Kostenstelle umgebucht – Kostenstellen nachträglich eingeschaltet, eine Reihe bekommt später eine Kostenstelle, eine Reihe gelöscht –,
wandert das Geld dieser Veranstaltungen in der Einnahmen-Ausgaben-Rechnung je Kostenstelle mit: was in der Periode der Umbuchung bezahlt
oder eingenommen wurde, und was noch offen ist (eine Rechnung, die nach der Umbuchung bezahlt wird, zählt auf der neuen Kostenstelle).
Geld ohne Veranstaltung (eine eingegebene Buchung des Vereins) bleibt. So zeigt die Einnahmen-Ausgaben-Rechnung je Kostenstelle dieselbe
Kostenstelle wie die Erfolgsrechnung. Die Summe aller Kostenstellen ändert sich nicht; abgeschlossene Perioden bleiben, wie sie
abgeschlossen wurden (Umbuchungen gibt es nur in offenen Perioden).

```text
 1. März 2027  Rechnung Ferienlager 2027: 400,00 (Kostenstellen aus: „Allgemein“)
 4. März       300,00 bezahlt; Verpflegung 100,00 bar bezahlt
 4. März       Kostenstellen eingeschaltet, „Ferienlager“ für die Reihe ── die Zeilen wandern: Erträge 400,00, Verpflegung 100,00
 1. April      100,00 bezahlt
 Einnahmen-Ausgaben 2027, Kostenstelle „Ferienlager“:  Einnahmen aus Veranstaltungen 400,00 (300,00 + 100,00), Verpflegung 100,00
 Einnahmen-Ausgaben 2027, Kostenstelle „Allgemein“:    nur, was keine Veranstaltung hat (z. B. Versicherung 50,00)
```

### Beispiel: ein Jahr, zwei Sichten

Ein kleiner Verein, Periode 1. Jänner bis 31. Dezember 2027:

1. 1\. Jänner: 1.000,00 auf der Bank aus der Zeit vor dem Start (Eröffnungsbuchung).
2. 1\. Februar: Versicherung 120,00 von der Bank bezahlt.
3. 10\. März: drei Mitgliedsbeiträge zu 50,00 verrechnet; zwei werden am 20. März bezahlt, einer ist am Jahresende noch offen.
4. 1\. April: das Ferienlager, 450,00 mit 50,00 Geschwisterermäßigung – Rechnung über 400,00, bezahlt am 15. April.
5. 1\. Juni: ein Vorschuss von 300,00 per Überweisung für die Verpflegung im Ferienlager; 20. August: Belege über 250,00, 50,00 kommen bar
   zurück.
6. 10\. Juli: eine Spende von 200,00.
7. 1\. Dezember: eine Auslage für Material über 80,00 wird freigegeben; erstattet wird sie am 15. Jänner 2028.

| | Erfolgsrechnung (nach Entstehung) | Einnahmen-Ausgaben-Rechnung (nach Zahlung) |
|---|---:|---:|
| Mitgliedsbeiträge | 150,00 | 100,00 |
| Einnahmen aus Veranstaltungen | 450,00 | 450,00 |
| Spenden | 200,00 | 200,00 |
| Gewährte Ermäßigungen | −50,00 | −50,00 |
| **Summe Erträge / Einnahmen** | **750,00** | **700,00** |
| Verpflegung | 250,00 | 250,00 |
| Material | 80,00 | – |
| Versicherungen | 120,00 | 120,00 |
| **Summe Aufwände / Ausgaben** | **450,00** | **370,00** |
| **Ergebnis / Überschuss** | **300,00** | **330,00** |

Die Einnahmen-Ausgaben-Rechnung geht weiter: Geldbestand am Anfang 1.000,00 (Bank), Geldbestand am Ende 1.330,00 (Bank 1.280,00, Kasse
50,00), Kontrolle 0,00. Der Unterschied von 30,00 zwischen den beiden Ergebnissen ist genau das, was noch offen ist: der noch nicht
bezahlte Mitgliedsbeitrag (−50,00) und das noch nicht erstattete Material (+80,00). 2028 sind die 80,00 eine Ausgabe von 2028, die
Rechnung von 2027 bleibt, wie sie ist.

| | Einnahmen-Ausgaben-Rechnung | Erfolgsrechnung |
|---|---|---|
| Zählt | Geld, das herein- oder hinausging | was verdient oder verbraucht wurde, bezahlt oder nicht |
| Ein Beitrag, im Dezember verrechnet, im Jänner bezahlt | nächstes Jahr | dieses Jahr |
| Eine Auslage, im Dezember freigegeben, im Jänner erstattet | nächstes Jahr | dieses Jahr |
| Ausrüstung um 1.200,00, als Vermögen geführt | 1.200,00 unter sonstigen Auszahlungen, wenn bezahlt | ihre Abschreibung über die Jahre |
| Gehört zusammen mit | der Vermögensübersicht | der Bilanz |

### Anzahlungen nach dem Zufluss-Prinzip

Eine [Anzahlung für eine spätere Veranstaltung](#anzahlungen-für-spätere-veranstaltungen) ist in der Einnahmen-Ausgaben-Rechnung
**Ausgabe oder Einnahme des Jahres, in dem das Geld fließt** (seit 0.42, Q37) – auf ihrem eigentlichen Konto und ihrer Kostenstelle, also
dem Konto, auf das sie später ins Ergebnis geht. Das ist das Zufluss-Abfluss-Prinzip: Was in einem Jahr bezahlt wird, ist Ausgabe dieses
Jahres, was hereinkommt, Einnahme dieses Jahres. Kasmin bucht intern immer doppelt; die Einnahmen-Ausgaben-Rechnung ist nur eine Sicht auf
das Geld – **kein Schalter**, beide Sichten gibt es immer:

| Sicht | Anzahlung von 1.000,00, 2027 bezahlt, für das Ferienlager 2029 |
|---|---|
| Einnahmen-Ausgaben-Rechnung 2027 | *Unterkunft* (Ferienlager) 1.000,00 Ausgabe |
| Einnahmen-Ausgaben-Rechnung 2029 | nichts – beim Umbuchen in ihre Periode fließt kein Geld |
| Bilanz / Vermögensübersicht 31.12.2027 und 2028 | *Geleistete Anzahlungen* 1.000,00 |
| Gewinn- und Verlustrechnung 2027 / 2029 | – / *Unterkunft* 1.000,00 |
| Journal | die Anzahlung auf *Geleistete Anzahlungen → Unterkunft*, die Umbuchung am 1. Jänner 2029 |
| Statistik von *Ferienlager 2029* | *Unterkunft* 1.000,00 |

Das Beispiel aus [Anzahlungen für spätere Veranstaltungen](#das-beispiel-eine-anzahlung-von-100000-zwei-jahre-im-voraus-ein-test-von-kasmin),
dazu 200,00 Verpflegung für 2029, am 1. April 2027 bar bezahlt, und die Rechnung über 400,00, bezahlt am 20. November 2027:

```text
 Einnahmen-Ausgaben-Rechnung 2027                        Gewinn- und Verlustrechnung 2027
   Einnahmen aus Veranstaltungen (Ferienlager) 400,00       Einnahmen aus Veranstaltungen –
   Unterkunft (Ferienlager)                −1.000,00       Unterkunft                    –
   Verpflegung (Ferienlager)                 −200,00       Verpflegung                   –
   Überschuss oder Fehlbetrag                −800,00       Ergebnis                   0,00
                                                         Vermögensübersicht 31.12.2027
                                                           Geleistete Anzahlungen  1.200,00
                                                           Erhaltene Anzahlungen     400,00
 Einnahmen-Ausgaben-Rechnung 2029                        Gewinn- und Verlustrechnung 2029
   (die Umbuchung vom 01.01.2029 ist kein Geld)            Unterkunft              1.000,00
                                                           Verpflegung               200,00
                                                           Einnahmen aus Veranstaltungen 400,00
```

Über die Jahre ergeben beide Sichten dieselbe Summe (−800,00); sie legen sie nur in verschiedene Jahre. Mit einer Kostenstelle gewählt,
zeigt die Einnahmen-Ausgaben-Rechnung die Anzahlungen auf der Kostenstelle ihrer Reihe: Eine Umbuchung in der Periode, in der sie bezahlt
wurden, nimmt sie mit (PR5, [oben](#einnahmen-ausgaben-je-kostenstelle-folgt-den-umbuchungen)); in einer früheren Periode bezahlt, bleiben
sie dort. Eine Rückzahlung einer Anzahlung (z. B. zahlt die
Unterkunft sie nach einer Absage zurück) ist Geld, das zurückkommt: Sie vermindert die Ausgaben des Jahres, in dem sie eingeht.

**Lassen Sie diese Behandlung von Ihrer Steuerberatung bestätigen**, wenn sie den Export prüft (siehe
[Export für die Steuerberatung](#export-für-die-steuerberatung)): Sie ist unser Verständnis des Zufluss-Prinzips für Vereine in
Österreich.

**Abgeschlossene Perioden bleiben, wie sie vorgelegt wurden.** Vor 0.42 standen Anzahlungen unter *sonstige Ein- und Auszahlungen* (eine
Eingangsrechnung als *Verbindlichkeiten aus Lieferungen*, eine eingegebene Buchung als *Geleistete Anzahlungen*). Eine Periode, die beim
Update auf 0.42 schon **abgeschlossen** war, zeigt genau das weiter – ein vorgelegter Abschluss ändert sich nie. Perioden, die damals offen
waren, und jede später angelegte zeigen Anzahlungen als Ausgabe oder Einnahme. Die Buchungen selbst sind in beiden Fällen dieselben; eine
später wiedereröffnete alte Periode behält ihre frühere Darstellung.

| Periode beim Update auf 0.42 | Darin bezahlte Anzahlung von 1.000,00 |
|---|---|
| abgeschlossen (z. B. 2026) | *sonstige Ein- und Auszahlungen*: *Verbindlichkeiten aus Lieferungen* −1.000,00 – wie vorgelegt |
| offen (z. B. 2027) oder später angelegt | *Unterkunft* 1.000,00 Ausgabe |

**Das Jahr des Updates:** Eine Anzahlung, die in einer damals schon abgeschlossenen Periode für eine Veranstaltung einer späteren
Periode bezahlt wurde (der übliche Fall: im Herbst 2026 für das Ferienlager 2027 bezahlt), steht im abgeschlossenen Jahr unter *sonstige
Ein- und Auszahlungen* und – weil nach dem Zufluss-Prinzip beim Umbuchen ins Ergebnis 2027 kein Geld fließt – in keiner späteren
Einnahmen-Ausgaben-Rechnung als Einnahme oder Ausgabe. Über die Jahre unterscheiden sich die Summen der Einnahmen und Ausgaben dann
um solche Anzahlungen von der Gewinn- und Verlustrechnung. Vermerken Sie das für die Steuerberatung; ab den nach dem Update
bezahlten Anzahlungen ergeben beide Sichten wieder dieselbe Summe.

### Vermögensübersicht

Die Vermögensübersicht zeigt an einem Tag, was die Organisation **hat** und was sie **schuldet**:

- **Geld:** jedes Bank- und Kassakonto;
- **Forderungen und sonstiges Vermögen:** offene Rechnungen, nicht abgerechnete Vorschüsse, Ausrüstung und jedes andere Vermögenskonto;
- **Schulden:** offene Auslagen, Guthaben, Verbindlichkeiten, Darlehen und jedes andere Verbindlichkeitskonto;
- **Reinvermögen** = Vermögen − Schulden;
- **Fonds und Eigenkapital:** wofür das Reinvermögen da ist – die Fonds, andere Eigenkapitalkonten und das noch nicht abgeschlossene
  Ergebnis. Reinvermögen und Fonds sind immer gleich; *Kontrolle (muss 0 sein)* zeigt es.

*Vergleichen mit* fügt einen zweiten Tag als zweite Spalte hinzu, z. B. den Tag vor dem Beginn der Periode. Im Beispiel oben am
31. Dezember 2027: Bank 1.280,00, Kasse 50,00 (Geld 1.330,00), Forderungen 50,00 (Summe Vermögen 1.380,00), offene Auslagen 80,00
(Schulden 80,00), Reinvermögen 1.300,00 = Allgemeiner Fonds 1.000,00 + noch nicht abgeschlossenes Ergebnis 300,00.

Die **Bilanz** hat dieselben Zahlen in der formalen Ordnung der doppelten Buchhaltung (Vermögen = Verbindlichkeiten + Eigenkapital); die
Vermögensübersicht ordnet sie so, wie das Vereinsgesetz sie neben einer Einnahmen-Ausgaben-Rechnung erwartet. Verwenden Sie die, die Ihre
Organisation braucht (siehe Tabelle oben).

### Grenzen

- **Ein Beleg teilweise bezahlt:** Bezahlt eine Buchung nur einen Teil eines offenen Postens, wird der Teil anteilig aufgeteilt – eine
  Zahlung von 200,00 auf die Rechnung aus dem Beispiel zählt als 225,00 Einnahmen aus Veranstaltungen und −25,00 Ermäßigung. Eine Zahlung,
  die keinen Beleg nennt (eingegeben ohne Belegnummer), wird anteilig auf alle offenen Posten der Person aufgeteilt.
- **Geld, das über die Periode hinaus wartet:** Ein Vorschuss oder ein Guthaben, das erst in einer späteren Periode erledigt wird, bleibt
  unter *sonstige Ein- und Auszahlungen* (z. B. *Vorschüsse*) im Jahr, in dem das Geld floss – der Bericht einer abgeschlossenen Periode
  ändert sich danach nie mehr. Rechnen Sie Vorschüsse vor dem Ende der Periode ab, wenn ihre Belege als Ausgaben erscheinen sollen.
- **Ausrüstung und Darlehen** bleiben mit ihrem Konto unter den sonstigen Ein- und Auszahlungen; eine Abschreibung ist nie eine Ausgabe.
  Soll kleine Ausrüstung als Ausgabe erscheinen, buchen Sie sie auf ein Aufwandskonto.
- **Rechnungen aus der Zeit vor dem Start (Zufluss-Prinzip):** Eine Rechnung, die vor dem Start der Buchhaltung ausgestellt und danach
  bezahlt wird, ist eine **Einnahme in dem Jahr, in dem das Geld eingeht** – auf dem Ertragskonto und der Kostenstelle ihrer Positionen,
  als wäre sie gebucht worden. Es zählt nur, was am Starttag offen war: die Rechnung abzüglich ihrer Zahlungen und Gutschriften aus der
  Zeit vor dem Start. Die Erfolgsrechnung ändert sich nicht (der Ertrag gehört in die Zeit vor dem Start; die Eröffnung bucht die
  Forderung gegen den Allgemeinen Fonds).

  ```text
  Sept. 2026  Rechnung R12: Einnahmen aus Veranstaltungen 200,00 + Mitgliedsbeiträge 50,00 = 250,00   (vor dem Start: nicht gebucht)
  19.10.2026  Start der Buchhaltung – Eröffnung: Forderungen Alex Ash 250,00 gegen den Allgemeinen Fonds
  05.11.2026  Zahlung 250,00
  Einnahmen-Ausgaben-Rechnung 2026/27:  Einnahmen aus Veranstaltungen 200,00, Mitgliedsbeiträge 50,00   (Einnahmen, nicht „sonstige“)
  ```

  Sind von einer Rechnung der Veranstaltung über 300,00 schon im September 100,00 bezahlt, ist die Zahlung der restlichen 200,00 im November eine
  Einnahme von 200,00 – die 100,00 gehören in die Zeit davor. Ebenso, wenn die 100,00 vom September erst später erfasst werden (z. B.
  ein alter Kontoauszug, nach dem Start importiert): Sie kommen in die Eröffnung und gleichen die Rechnung der Veranstaltung aus, nicht die anderen
  offenen Posten der Person. **Lassen Sie diese Behandlung von Ihrer Steuerberatung bestätigen**, wenn
  sie den Export prüft (sie folgt dem Zufluss-Prinzip: Einnahme im Jahr des Zuflusses).
- **Auslagen aus der Zeit vor dem Start (Zufluss-Prinzip, Paket 08, BH3):** Eine Auslage mit einem Beleg von vor dem Start, die am
  Starttag noch offen ist und danach ausbezahlt wird, ist eine **Ausgabe in dem Jahr, in dem sie ausbezahlt wird** – auf dem
  Aufwandskonto und der Kostenstelle der Auslage, wie bei Rechnungen. Die Erfolgsrechnung ändert sich nicht (der Aufwand gehört in die
  Zeit davor; die Eröffnung bucht das Geschuldete gegen den Allgemeinen Fonds). Eine nach dem Start abgelehnte Auslage bewegt kein Geld
  und erscheint nirgends.

  ```text
  10.09.2026  Beleg Kim: Bastelmaterial 61,70 (Konto Material)                (vor dem Start: nicht gebucht)
  19.10.2026  Start der Buchhaltung – Eröffnung: Offene Auslagen Kim 61,70 gegen den Allgemeinen Fonds
  05.11.2026  freigegeben (bucht nichts), ausbezahlt 61,70
  Einnahmen-Ausgaben-Rechnung 2026/27:  Material 61,70 Ausgabe   (nicht „Offene Auslagen aus der Zeit vor dem Start“)
  ```

- **Andere offene Posten aus der Zeit vor dem Start** (Guthaben, ungeklärte Zahlungen) erscheinen beim Ausgleich als *… aus der Zeit vor
  dem Start*.
- **Offene Perioden** sind vorläufig: Der Titel sagt es, und es können noch Buchungen dazukommen.
- Die **Umsatzsteuer** ist nicht Teil der Buchhaltung von Kasmin.

## Berichtspaket für die Rechnungsprüfung

*Finanzen → Berichte → Berichtspaket (PDF)*, Periode wählen: ein PDF für die Rechnungsprüfer:innen mit

1. einem **Deckblatt**: Organisation, Periode mit Daten und Stand (abgeschlossen am … von …, oder *offen – vorläufig*), Grund der letzten
   Wiedereröffnung, wann und von wem das Paket erstellt wurde, Kennzahlen (Einnahmen, Ausgaben und Überschuss nach Zahlung, Ergebnis der
   Erfolgsrechnung, Geldbestand am Anfang und am Ende, Reinvermögen, Zahl der Buchungen), **Kontrollen**, die aufgehen müssen
   (Einnahmen-Ausgaben-Rechnung, Vermögensübersicht, Journal: Soll = Haben), und dem Inhalt;
2. der Einnahmen-Ausgaben-Rechnung, der Vermögensübersicht am Anfang und am Ende der Periode, der Bilanz, der Erfolgsrechnung, den
   Kostenstellen (wenn eingeschaltet), dem **Budget** (wenn Budgets verwendet werden und die Periode eines hat), dem Fondsspiegel (wenn eingeschaltet), dem
   **Anlagenspiegel** (wenn es Anlagen gibt), den offenen Posten, den **offenen Vorschüssen** am letzten Tag (wenn es welche gibt), den **offenen Eingangsrechnungen** am letzten Tag (wenn es
   Eingangsrechnungen gibt) und dem Journal.

Ein Bericht ohne Inhalt bleibt weg, damit das Paket eines kleinen Vereins kurz bleibt; der Inhalt auf dem Deckblatt sagt, was drin ist.

Jede Seite trägt den Titel, das Datum des Pakets und *Seite n / m*. Das Paket enthält Namen von Personen (offene Posten, Journal) und ist
als vertraulich gekennzeichnet. Das Erstellen wird im Protokoll vermerkt (*accounting.report_pack_created*), auch über REST
(`GET /accounting/report-pack`, als JSON oder PDF) und MCP (`get_report_pack`, der Inhalt als Tabellen). Am besten erstellen Sie es nach
dem Abschluss der Periode – davor sagt das Deckblatt, dass alle Zahlen vorläufig sind. Belegdateien sind nicht Teil des Pakets: Die
Rechnungsprüfer:innen öffnen sie unter *Finanzen → Buchungen* (*Beleg*), jede Ansicht wird protokolliert.

Wer prüft, bekommt die Rolle **Rechnungsprüfung** – sie liest die ganze Buchhaltung und ändert nichts; siehe
[Rollen und Rechte](roles.md#rechnungsprüfung).

## Export für die Steuerberatung

*Finanzen → Berichte → Export für die Steuerberatung*: alle Buchungen einer Periode als CSV-Datei (Strichpunkte), in einem von zwei
Aufbauten. Jeder Export wird im Protokoll vermerkt (*accounting.journal_exported*, mit dem Aufbau und ob Namen dabei waren); auch über
REST (`GET /accounting/journal-export`) und MCP (`export_journal`).

### Aufbau „Kasmin“: eine Zeile je Buchungszeile

Jede Zeile jeder Buchung, nach dem Datum geordnet, mit diesen Spalten – stabil: Neue Spalten kämen nur je hinten dazu. Die Datei ist
UTF-8 mit Byte-Order-Mark (Excel zeigt Umlaute richtig); Daten als `JJJJ-MM-TT`; Beträge mit zwei Nachkommastellen ohne
Tausendertrennzeichen, mit Dezimalkomma in deutschen und Dezimalpunkt in englischen Installationen.

| Nr. | Spalte | Inhalt |
|---|---|---|
| 1 | Datum | Datum der Buchung |
| 2 | Buchungsnummer | Nummern laufen über alle Jahre; die Zeilen einer Buchung haben dieselbe |
| 3 | Beleg | Belegnummer, z. B. die Rechnungsnummer |
| 4–5 | Kontonummer, Konto | das Konto der Zeile |
| 6–7 | Gegenkontonummer, Gegenkonto | das Konto auf der anderen Seite, **wenn diese Seite genau eine Zeile hat** (bei Buchungen mit zwei Zeilen immer); sonst leer |
| 8–9 | Soll, Haben | der Betrag auf seiner Seite, die andere leer |
| 10 | Kostenstelle | bei Erträgen und Aufwänden |
| 11 | Fonds | beim Eigenkapital der Fonds |
| 12 | Person | bei Forderungen, Guthaben, offenen Auslagen und Vorschüssen: die **öffentliche ID** der Person, der Name nur, wenn gewählt |
| 13 | Text | der Text der Buchung |
| 14 | Notiz der Zeile | nur mit Namen (Notizen von Rechnungszeilen nennen oft Teilnehmende) |
| 15 | Art | Eingegeben, Rechnung, Zahlung, Abschluss … |
| 16 | Storniert Buchung | bei einem Storno: die Nummer der stornierten Buchung |
| 17 | Veranstaltung | der Titel der Veranstaltung der Zeile (0.33), siehe [Die Veranstaltung einer Buchung](#die-veranstaltung-einer-buchung) |

Der Einkauf aus [Buchungen](#buchungen) – Verpflegung 30,00 und Material 12,50 bar bezahlt, Beleg S-17, auf der Kostenstelle
*Ferienlager*, mit den Kontonummern 5000 für Verpflegung und 2700 für die Kasse, Material ohne Nummer – wird zu:

```text
Datum;Buchungsnummer;Beleg;Kontonummer;Konto;Gegenkontonummer;Gegenkonto;Soll;Haben;Kostenstelle;Fonds;Person;Text;Notiz der Zeile;Art;Storniert Buchung;Veranstaltung
2027-03-01;1;S-17;5000;Verpflegung;2700;Kasse;30,00;;Ferienlager;;;Einkauf;;Eingegeben;;
2027-03-01;1;S-17;;Material;2700;Kasse;12,50;;Ferienlager;;;Einkauf;;Eingegeben;;
2027-03-01;1;S-17;2700;Kasse;;;;42,50;;;;Einkauf;;Eingegeben;;
```

Die Zeile der Kasse hat kein Gegenkonto: Ihre andere Seite hat zwei Zeilen.

### Aufbau für Buchhaltungsprogramme (BMD, DATEV)

Buchhaltungsprogramme importieren Buchungen als **Konto gegen Gegenkonto**: eine Zeile je Paar, der Betrag immer positiv. Kasmin ordnet die
Sollzeilen einer Buchung ihren Habenzeilen in ihrer Reihenfolge zu; eine Buchung mit mehr Zeilen wird zu mehreren Zeilen mit demselben Beleg,
und die Beträge ergeben zusammen die Buchung. Die Rechnung aus dem Beispiel (Forderungen 400,00 und Ermäßigung 50,00 gegen Einnahmen 450,00)
wird zu zwei Zeilen: 400,00 Forderungen / Einnahmen und 50,00 Ermäßigungen / Einnahmen.

Die Spalten tragen die Namen des DATEV-Buchungsstapels; bei BMD heißen dieselben Felder im Import ähnlich (Konto, Gegenkonto, Betrag,
Buchungscode, Belegnummer, Belegdatum, Text, Kostenstelle):

| Spalte | Inhalt | DATEV | BMD |
|---|---|---|---|
| Umsatz | Betrag, immer positiv, Dezimalkomma, z. B. `400,00` | Umsatz (ohne Soll/Haben-Kz) | Betrag |
| Soll/Haben-Kennzeichen | immer `S`: *Konto* im Soll, *Gegenkonto* im Haben | Soll/Haben-Kennzeichen | Buchungscode (Soll) |
| WKZ Umsatz | `EUR` | WKZ Umsatz | – |
| Konto | Nummer des Sollkontos (der Name, wenn es keine hat) | Konto | Konto |
| Gegenkonto (ohne BU-Schlüssel) | Nummer des Habenkontos | Gegenkonto | Gegenkonto |
| BU-Schlüssel | leer: Kasmin hat keine Umsatzsteuer | BU-Schlüssel | Steuercode |
| Belegdatum | Datum der Buchung, `TT.MM.JJJJ` | Belegdatum | Belegdatum |
| Belegfeld 1 | Belegnummer, sonst die Buchungsnummer (36 Zeichen) | Belegfeld 1 | Belegnummer |
| Buchungstext | Text der Buchung (60 Zeichen) | Buchungstext | Text |
| KOST1 - Kostenstelle | Name der Kostenstelle (36 Zeichen) | KOST1 | Kostenstelle |
| Kontobezeichnung … Veranstaltung | Namen der Konten, Fonds, Person, Buchungsnummer und Art von Kasmin, die Veranstaltung – für Menschen; im Import weglassen | – | – |

Die Datei ist in **Windows-1252 (ANSI)** mit Windows-Zeilenenden, wie diese Programme sie meist lesen.

```text
Umsatz;Soll/Haben-Kennzeichen;WKZ Umsatz;Konto;Gegenkonto (ohne BU-Schlüssel);BU-Schlüssel;Belegdatum;Belegfeld 1;Buchungstext;KOST1 - Kostenstelle;…
30,00;S;EUR;5000;2700;;01.03.2027;S-17;Einkauf;Ferienlager;…
12,50;S;EUR;Material;2700;;01.03.2027;S-17;Einkauf;Ferienlager;…
```

**Grenzen – bitte stimmen Sie den Import mit Ihrer Steuerberatung ab; wir konnten ihn mit diesen Programmen nicht testen:**

- Es ist **nicht** das DATEV-Format mit Kopfzeile (*EXTF*) und festen Spalten, das die Nummern der Steuerberatung und der Mandantin
  bzw. des Mandanten braucht. Beide Programme importieren eine CSV-Datei mit einer **Feldzuordnung**, die die Steuerberatung einmal mit der
  Tabelle oben einrichtet.
- Der Import braucht die **Kontonummern aus dem Kontenplan Ihrer Steuerberatung**. Geben Sie Ihren Konten diese Nummern (schalten Sie *Kontonummern
  verwenden* in den Buchhaltungseinstellungen ein, dann *Finanzen → Kontenplan → ✎ → Nummer*); ein Konto ohne Nummer erscheint mit seinem Namen, und der Import lehnt die Zeile ab. Das
  Exportfenster sagt, wie viele Konten der Periode keine Nummer haben – und, solange *Kontonummern verwenden* aus ist, dass es dafür
  einzuschalten ist (die Nummern selbst gehen auch dann in den Export, sie werden nur nicht angezeigt).
- **Keine Umsatzsteuer:** Der Steuercode bleibt leer. Ist die Organisation umsatzsteuerpflichtig, ergänzt ihn die Steuerberatung.
- **Kostenstellen** gehen mit ihrem Namen; ein Programm, das Nummern erwartet, braucht entsprechend benannte Kostenstellen oder eine
  Zuordnung.
- Texte über 60 Zeichen und Belegnummern über 36 werden gekürzt; Zeichen, die es in Windows-1252 nicht gibt, werden zu `?` (der Aufbau
  „Kasmin“ behält alles in UTF-8).
- **Abschlüsse und Umlagen** sind Buchungen des Jahresabschlusses von Kasmin (Ergebnisse in die Fonds, siehe [Abschluss](#abschluss));
  Steuerberatungen buchen den Jahresabschluss meist selbst. Exportieren Sie vor dem Abschluss oder lassen Sie die Zeilen der Arten
  *Abschluss* und *Umlage* weg.
- Welche Sollzeile mit welcher Habenzeile ein Paar bildet, ist eine Festlegung (in der Reihenfolge der Zeilen); Beträge und Konten stimmen
  immer.

### Namen von Personen

Ohne **Mit Namen von Personen** enthält der Export keine Namen, die Kasmin selbst einfügt: In der Spalte Person steht die **öffentliche
ID** der Person (dieselbe wie in der REST-API), und die Notizen der Zeilen – die auf Rechnungszeilen oft Teilnehmende nennen – fehlen. Die
**Texte der Buchungen** bleiben, wie sie gebucht wurden; automatische Buchungen nennen dort die zahlende Person, wie es ein Kontoauszug tut,
weil die Steuerberatung sie zum Abgleich mit den Belegen braucht. Wählen Sie Namen nur, wenn die Steuerberatung sie braucht; das Protokoll
vermerkt es.

## Buchhaltungseinstellungen

<a id="accounting-settings"></a>

*Finanzen → Einstellungen → Buchhaltung* enthält die Einstellungen, die zur Buchhaltung gehören, für die
Rollen, die *Finanzen* bearbeiten dürfen (*Administration*, *Vorstand*, *Finanzen*). Seit N5 sind auch die Schalter
*Kostenstellen verwenden*, *Fonds verwenden* und *Budgets verwenden* hier, direkt unter *Buchhaltung verwenden* (nur
solange sie an ist; Fonds brauchen Kostenstellen); die globalen Einstellungen verweisen nur noch hierher. Bankkonto,
Nummern und Erinnerungen der Rechnungen sind in den Rechnungseinstellungen.

Jeder Schalter dieser Seite wirkt sofort: umgelegt ist er gespeichert, rechts oben steht etwa fünf Sekunden
*Gespeichert* mit *Rückgängig*, und das Menü wird neu aufgebaut, wenn Seiten dazukommen oder wegfallen. *Buchhaltung
verwenden*, das Ausschalten der Kostenstellen und des Vier-Augen-Prinzips fragen vorher nach und nennen die Folgen. Die
Aufbewahrungsfristen sind Schalter mit Wert: Einschalten öffnet einen Dialog mit der Frist (vorgeschlagen 7 Jahre für
Belegdateien, 60 Tage für IBAN-Kopien); eingeschaltet stehen Frist und *ändern* neben dem Schalter. Ausgeschaltete Teile
sind auch per Adresse sowie über REST und MCP nicht erreichbar (409). Details:
[Einstellungen und Schalter](../operations/settings-switches.md).

| Einstellung | Bedeutung |
|---|---|
| Buchhaltung verwenden | ein; aus = nur Rechnungen – siehe [Buchhaltung verwenden – oder nur Rechnungen](#buchhaltung-verwenden--oder-nur-rechnungen). Solange sie aus ist, zeigt die Seite nur diesen Schalter |
| Kontonummern verwenden | aus: der Kontenplan arbeitet nur mit Namen; ein: jedes Konto hat eine Nummer, vor seinem Namen angezeigt – für den Export in eine Buchhaltungssoftware. Siehe [Kontonummern](#kontonummern) |
| Freigabe durch eine zweite Person | das Vier-Augen-Prinzip der Auslagen, einschaltbar nur, solange mindestens zwei Personen freigeben können – siehe [Auslagen](expenses.md#freigabe-durch-eine-zweite-person-vier-augen-prinzip) |
| Belegdateien nach einer Frist löschen | ein, **7 Jahre** – siehe unten |
| IBAN-Kopien ausbezahlter Auslagen löschen | ein: sobald der Kontoauszug die Auszahlung bestätigt, **spätestens nach 60 Tagen** – siehe unten |

### Aufbewahrung von Belegen und IBAN-Kopien

**Was gelöscht wird.** Zwei Arten von Dateien und Daten, jede mit ihrer eigenen Frist, und **sonst nichts** – nie eine
Buchung, ein Betrag, ein Datum oder ein Text:

| | Was | Bleibt | Wird gelöscht |
|---|---|---|---|
| Belegdateien | das Foto oder PDF einer erledigten Auslage (ausbezahlt, gespendet, mit einem Vorschuss abgerechnet oder abgelehnt) und einer eingegebenen Buchung | Auslage und Buchung mit allem anderen, die Belegnummer | die Datei; Auslage und Buchung zeigen *Beleg nach der Aufbewahrungsfrist gelöscht am …* |
| IBAN-Kopien | die IBAN, die Kasmin bei der Auszahlung per Bank in die Auslage kopiert | die Auslage, der Name der Kontoinhaberin oder des Kontoinhabers, die IBAN, die die Person für Erstattungen gespeichert hat | die Kopie in der Auslage |

Eine Auslage, die auf eine Entscheidung oder die Auszahlung wartet, behält ihren Beleg, egal wie alt er ist. Belegdateien
eingegebener Buchungen zählen mit: Sie sind Belege der Buchhaltung wie die Belege der Auslagen, und eine Regel für alle ist
leichter einzuhalten. Jede Frist lässt sich ausschalten – dann bleiben die Dateien oder Kopien unbegrenzt. Gelöscht werden
nur Dateien in den Ordnern der Belege, und eine Datei, die eine andere Auslage oder Buchung noch braucht, bleibt, bis auch
diese fällig ist. Nicht Teil der Aufbewahrung (bleiben unbegrenzt): die Dateien von [Eingangsrechnungen](supplier-invoices.md) und die
IBAN-Kopien von Zahlungen an Lieferant:innen.

**Wie lange.** Eine Belegdatei bleibt die eingestellten Jahre, gezählt ab dem **Ende des Kalenderjahres, in dem die
Buchungsperiode ihrer Buchung endet** – so wird die gesetzliche Aufbewahrung von Buchhaltungsbelegen in vielen Ländern
gezählt (in Österreich 7 Jahre, § 132 BAO; andere Länder anders – klären Sie es mit Ihrer Steuerberatung). Der Tag der
Buchung ist die letzte Buchung der Auslage (Freigabe, Auszahlung, Spende) oder das Datum einer eingegebenen Buchung; eine
abgelehnte Auslage zählt mit ihrem Datum. Ohne Periode zählt das Kalenderjahr dieses Tages. Eine IBAN-Kopie wird gelöscht, **sobald der
Kontoauszug die Auszahlung bestätigt** – eine Zeile eines eingelesenen Kontoauszugs ist im [Bankabgleich](bank-reconciliation.md) mit ihr
zugeordnet: Das Geld ist angekommen, die Kopie wird zum Prüfen nicht mehr gebraucht. Sonst wird sie **spätestens** die eingestellten Tage
(Standard 60) nach dem Tag gelöscht, an dem die Auszahlung in Kasmin **erfasst** wurde – nicht nach dem eingetragenen Tag der
Auszahlung, der in der Vergangenheit oder Zukunft liegen kann; 0 löscht sie in der Nacht danach. Warum nicht sofort: Bis das Geld
angekommen ist, zeigt die Kopie, auf welche IBAN überwiesen wurde, z. B. wenn eine Auszahlung zurückkommt (falsche IBAN, Konto
aufgelöst). Installationen mit dem alten Standard (0 Tage) bekommen mit dem Update den neuen; eine andere Zahl oder *unbegrenzt* bleibt.

**Wann.** Jede Nacht (um 03:40, mit den anderen Nachtläufen) löscht Kasmin, was fällig ist, und schreibt es ins
Audit-Protokoll: ein Eintrag je geänderter Auslage und einer für den Lauf mit den Zahlen. Beim Speichern einer Einstellung
wird nichts gelöscht. Der Befehl `php artisan kasmin:accounting:retention --dry-run` zeigt, was fällig ist, ohne
`--dry-run` löscht er sofort – nur als Alternative; nichts braucht die Kommandozeile.

**Eine kürzere Frist.** Lässt eine Änderung den nächsten Nachtlauf mehr löschen als die gespeicherten Fristen – eine Frist
verkürzt oder wieder eingeschaltet –, zeigt die Seite, was gelöscht wird, z. B. *Mit diesen Fristen löscht der nächste
Nachtlauf 38 Belegdateien und 12 IBAN-Kopien*, und speichert erst, wenn der genannte Satz eingetippt ist, z. B. *38
Belegdateien und 12 IBAN-Kopien werden gelöscht.* Eine längere Frist oder das Ausschalten braucht keine Bestätigung.
Gelöschte Dateien lassen sich nicht wiederherstellen: Die Datensicherungen von Kasmin enthalten die Datenbank, nicht die
Dateien, und IBAN-Kopien nur, bis die Sicherung ausgetauscht wird (standardmäßig nach 7 Tagen). Brauchen Sie Dateien länger
als eingestellt, bewahren Sie anderswo eine Kopie auf.

Die Fristen werden **nur hier, in der Verwaltung**, geändert (seit 0.40, Q42): Die REST-API und MCP lesen sie (`GET /settings`,
`get_settings`), lehnen eine Änderung aber mit `422` ab – eine Einstellung, die Daten löscht, braucht eine Person, die die Zahlen
sieht und den Satz eintippt (siehe [REST-API → Einstellungen nur in der Verwaltung](api.md#einstellungen-nur-in-der-verwaltung)).

```text
Auszahlung per Bank ──► IBAN in die Auslage kopiert ──► SEPA-Datei
                                          │
          Kontoauszug bestätigt die Auszahlung ── oder ── 60 Tage nach der Auszahlung (spätestens)
                                          ▼
                          Nachtlauf: IBAN-Kopie gelöscht

Buchung mit Beleg (Auslage erledigt oder eingegebene Buchung)
        │
        ▼
Ende des Kalenderjahres, in dem ihre Periode endet + Jahre (7)
        │
        ▼
Nachtlauf am Tag danach: Datei gelöscht, Buchung und Auslage bleiben
```

**Beispiel** (Perioden vom 19. Oktober bis 18. Oktober, wie im Beispiel der Perioden oben):

| Beleg | Gebucht | Seine Periode endet | Aufbewahrt bis | Gelöscht in der Nacht zum |
|---|---|---|---|---|
| Kims Bastelmaterial, 61,70, ausbezahlt per Bank am 5. November 2026 – IBAN-Kopie | 5.11.2026 | – | bis der Kontoauszug vom 7.11.2026 zugeordnet ist (spätestens 4.1.2027, 60 Tage) | die Nacht nach der Zuordnung, z. B. 8.11.2026 |
| Kims Bastelmaterial – Belegdatei | 5.11.2026 (Auszahlung) | 18.10.2027 | 31.12.2034 | 1.1.2035 |
| Eine eingegebene Buchung, 42,50 bar, mit Beleg | 15.3.2027 | 18.10.2027 | 31.12.2034 | 1.1.2035 |
| Robins Porto, 18,30, ausbezahlt am 26. Oktober 2027 – Belegdatei | 26.10.2027 | 18.10.2028 | 31.12.2035 | 1.1.2036 |
| Eine abgelehnte Auslage vom 2. November 2027 | 2.11.2027 | 18.10.2028 | 31.12.2035 | 1.1.2036 |
| Eine Auslage vom 10. November 2027, die noch auf die Entscheidung wartet | – | – | solange sie offen ist | – |

Ein anderer Fall mit denselben Belegen: Die IBAN-Kopien wurden bisher unbegrenzt aufbewahrt (ausgeschaltet, z. B. nach einem
Update). Am 2. Jänner 2030 verkürzt die Kassierin die Frist der Belegdateien von 7 auf 2 Jahre und schaltet die IBAN-Kopien
mit 0 Tagen ein: Die Seite nennt *2 Belegdateien und 2 IBAN-Kopien* – Kims Beleg und die eingegebene Buchung (Periode endet
2027, also aufbewahrt bis 31. Dezember 2029) und die IBAN-Kopien der Auszahlungen an Kim und Robin – und speichert erst, wenn *2
Belegdateien und 2 IBAN-Kopien werden gelöscht.* eingetippt ist. Gelöscht wird in der folgenden Nacht. Diese Beispiele sind
Tests von Kasmin.

**Bestehende Installationen.** Eine Installation, die vor dieser Version schon Belegdateien oder ausbezahlte Auslagen hatte,
bekommt mit dem Update beide Fristen **ausgeschaltet** (unbegrenzt aufbewahrt), und die Administration eine Systemmeldung
*Aufbewahrung von Belegen und IBAN-Kopien festlegen*: Gelöscht wird nichts, bevor jemand die Fristen auf der Seite gewählt
hat. Eine neue Installation beginnt mit 7 Jahren und 0 Tagen.

**Vorteile und Grenzen.** Personenbezogene Daten bleiben nicht länger als nötig (IBANs) oder als das Gesetz verlangt
(Belege), ohne dass jemand daran denken muss. Die Bücher bleiben vollständig: Beträge, Texte und Belegnummern bleiben,
Berichte und Abschluss ändern sich nie. Kasmin kann nicht wissen, welche Frist Ihr Recht verlangt – die Voreinstellung von
7 Jahren passt zu Österreich. Dateien, die andere Programme aufbewahren (z. B. die Bank), berührt Kasmin nicht.
