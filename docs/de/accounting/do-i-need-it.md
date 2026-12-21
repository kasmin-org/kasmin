# Brauche ich die Buchhaltung?

Kasmin führt eine doppelte Buchhaltung: Jede Buchung hat Zeilen mit Soll und Haben, und beide Seiten ergeben denselben Betrag.
Rechnungen, Zahlungen, Rückzahlungen und Auslagen werden automatisch gebucht; alles andere geben Sie unter *Finanzen →
Buchungen → Buchung erfassen* ein. Alles finden Sie im Bereich **Finanzen** – sein Menü erklärt
[Das Menü der Finanzen](#menu).

Auslagen des Teams: siehe [Auslagen](../money/expenses.md). Rechnungen von Lieferant:innen (Unterkünfte,
Busunternehmen, Geschäfte): siehe [Eingangsrechnungen](../money/organisations.md). Zelte, ein Beamer, ein Anhänger: siehe [Anlagen und
Abschreibungen](advanced.md). Zahlungsausgänge des Kontoauszugs zuordnen: siehe [Bankabgleich](../money/payments.md). Eine Buchung, eine Rechnung oder eine
Rückzahlung war falsch: siehe [Fehler korrigieren](../money/correcting-mistakes.md).

**Der Knopf *Anleitung*.** Jede Seite des Bereichs Finanzen – Rechnungen, Zahlungen, Rückzahlungen, das
Rechnungsarchiv, Buchungen, Auslagen, Eingangsrechnungen, das Adressbuch, Anlagen,
Anzahlungen, Berichte, der Kontenplan, die Eröffnungsbilanz, Kostenstellen, Fonds, Perioden (mit dem Budget) und die Rechnungs- und
Buchhaltungseinstellungen – hat oben rechts einen Knopf **Anleitung**. Er öffnet den passenden Abschnitt dieser Dokumentation in
einem neuen Tab, in der Sprache der Installation (Deutsch oder Englisch) und für die installierte Version: *Finanzen →
Perioden* öffnet [Perioden](bookings.md#periods), *Finanzen → Übersicht* öffnet [Kontenplan](chart-of-accounts.md#chart-of-accounts), *Eröffnungsbilanz
bearbeiten* öffnet [Eröffnungsbilanz](closing.md#opening-balance). Diese Seiten haben unter der Überschrift keinen Link *Hilfe zu
dieser Seite* (seit Dezember 2026): Ein Weg zur Dokumentation genügt, und der Knopf führt gleich zum passenden Abschnitt,
während der Link nur an den Anfang der Seite der Dokumentation führen würde. Alle anderen Seiten der Verwaltung behalten den
Link.

## Das Menü der Finanzen

<a id="menu"></a>

Der Bereich **Finanzen** hat **zehn Einträge**. Seiten, die zusammengehören, sind **Tabs**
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
 ├─ Auslagen
 ├─ Berichte
 ├─ Perioden
 └─ Einstellungen ──────────── [Rechnungen] [Buchhaltung] [Kostenstellen] [Fonds]
```

| Eintrag | Was Sie dort finden | Ohne *Buchhaltung verwenden* |
|---|---|---|
| **Übersicht** | Bilanz und Erfolgsrechnung der Buchungsperiode, gruppiert ([Kontenplan](chart-of-accounts.md#chart-of-accounts)); *Eröffnungsbilanz bearbeiten* in der ersten Periode | – |
| **Kontenplan** | die Ansicht zum Bearbeiten: Gruppen, Konten, aktiv oder nicht, Reihenfolge ([Kontenplan bearbeiten](chart-of-accounts.md#kontenplan-bearbeiten)); Rollen, die *Finanzen* bearbeiten dürfen | – |
| **Budget** | Plan und Ist der Buchungsperiode ([Budget](chart-of-accounts.md#budget)); nur solange *Budgets verwenden* eingeschaltet ist | – |
| **Buchungen** | die Liste aller Buchungen und *Buchung erfassen* ([Buchungen](bookings.md#bookings)); Tabs *Eingangsrechnungen*, *Anlagen*, *Anzahlungen* | – |
| **Rechnungen** | Rechnungen und Gutschriften; Tabs *Rückzahlungen*, *Archiv* (das Rechnungsarchiv), *Lieferant:innen & Organisationen* (das Adressbuch) | ✓ |
| **Zahlungen** | Tabs *Eingänge* mit dem Bankimport und dem Vergleich der Stände mit dem Kontoauszug, *Ausgänge* | ✓ (nur *Eingänge*) |
| **Auslagen** | was Personen bezahlt haben und zurückbekommen ([Auslagen](../money/expenses.md)) | – |
| **Berichte** | alle Berichte, das Berichtspaket und der Export für die Steuerberatung ([Berichte](reports.md#reports)) | – |
| **Perioden** | Perioden, Abschluss, Umlageschlüssel, Budget eintragen ([Perioden](bookings.md#periods)) | – |
| **Einstellungen** | Tabs *Rechnungen* (Rechnungseinstellungen), *Buchhaltung* (Buchhaltungseinstellungen), *Kostenstellen* (mit *Kostenstellen verwenden*), *Fonds* (mit *Fonds verwenden*) | ✓ (*Rechnungen*, *Buchhaltung*) |

**Wo die Seiten des alten Menüs sind:**

| Vorher | Jetzt |
|---|---|
| Zahlungen | *Zahlungen → Eingänge* |
| Zahlungsausgänge | *Zahlungen → Ausgänge* |
| Rückzahlungen, Rechnungsarchiv, Adressbuch | *Rechnungen → Rückzahlungen*, *→ Archiv* (sobald etwas darin ist; bis dahin *Rechnungen → Alte Rechnungen importieren*), *→ Lieferant:innen & Organisationen* |
| Eingangsrechnungen, Anlagen, Anzahlungen | *Buchungen → Eingangsrechnungen*, *→ Anlagen*, *→ Anzahlungen* |
| Auslagen | *Auslagen* |
| Kontenplan (Übersicht) | *Übersicht* |
| Kontenplan bearbeiten | *Kontenplan* |
| Budget (Bericht) | *Budget* (und weiterhin unter *Berichte*) |
| Einstellungen → Buchungsperioden | *Perioden* |
| Einstellungen → Kontenplan, Kostenstellen, Fonds, Rechnungseinstellungen, Buchhaltungseinstellungen | *Kontenplan*; *Einstellungen → Kostenstellen*, *→ Fonds*, *→ Rechnungen*, *→ Buchhaltung* |

- **Die Adressen bleiben.** Jede Seite behält ihre Adresse (z. B. `/admin/payments`, `/admin/outgoing-payments`): Lesezeichen,
  Links in Mails und in dieser Dokumentation funktionieren weiter, und die Seite markiert den Eintrag des Menüs, zu dem sie
gehört.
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
  [Präfix der Tabellen](../installation/technical/database.md#der-präfix-der-tabellen).

### Die Buchungsperiode

<a id="booking-period"></a>

Oben im Menü steht **Buchungsperiode 2027** – die Periode, in der Sie arbeiten. Voreingestellt ist die **früheste Periode, die
nicht abgeschlossen ist** – das Jahr, das Sie noch buchen und abschließen, kommt zuerst; sind alle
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
- **Warum die früheste offene Periode**: Im Jänner und Februar wird meist noch das alte Jahr fertig gemacht – Belege,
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
| Rechnungen, Gutschriften, Mahnungen, Zahlungen, Rückzahlungen, Guthaben, das Rechnungsarchiv, die Rechnungseinstellungen, der Bankimport der Zahlungseingänge | Perioden, Buchungen, Kontenplan, Kostenstellen, Fonds, Budgets, Abschluss, Berichte, Berichtspaket und Export, Bank- und Kassakonten, Auslagen (auch im Portal), Lieferant:innen und Eingangsrechnungen, Anlagen, Anzahlungen, Zahlungsausgänge, *Zahlung auf ein anderes Konto buchen* |

- **Es wird nichts gebucht, auch nicht im Hintergrund**: keine Periode, keine Eröffnung, keine nächtliche Buchung. Die Felder Ertragskonto
  und Kostenstelle von Raten, Mitgliedschaftsarten, Einzelrechnungen und Reihen sind ausgeblendet; die Statistik zeigt Einnahmen und
  Ermäßigungen, aber keine Kosten (die kommen aus den Buchungen).
- Der **Bankimport** übernimmt nur die Zahlungseingänge; die Ausgangszeilen des Auszugs werden übersprungen (es gibt keinen
  Bankabgleich, dem sie zugeordnet werden könnten). Später eingeschaltet, bringt ein neuer Import derselben Datei sie herein – die
  Zahlungen werden nicht doppelt übernommen.
- Rechnungsnummern sind in den Rechnungseinstellungen frei einstellbar (Format, nächste Nummer, Zähler je Jahr), so passen sie zu den
  Nummern des anderen Programms.
- Die anderen Schalter der Buchhaltungs-Einstellungen (*Kostenstellen verwenden*, *Fonds verwenden*, *Budgets verwenden*, *Auslagen
  verwenden*, *Anlagen und Abgrenzungen*) sind ausgeblendet, solange sie aus ist.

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
legt die **Eröffnung** dessen an, was am Starttag offen ist (siehe [Start der Buchhaltung](closing.md#start-der-buchhaltung-die-eröffnung)) –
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
*Erhaltene Anzahlungen 2*). Guthaben gehören der zahlenden Person (siehe [Familien](../people/families.md#wer-zahlt)).
