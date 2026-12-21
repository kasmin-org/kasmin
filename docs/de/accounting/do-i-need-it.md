# Brauche ich die Buchhaltung?

## Wofür ist das?

Die Buchhaltung hält fest, woher das Geld des Vereins kam und wohin es ging. Das meiste macht Kasmin selbst: Rechnungen, Zahlungen,
Rückzahlungen und Auslagen werden von allein gebucht. Was darüber hinausgeht – eine Spende, der Einkauf im Baumarkt, die
Versicherung –, tragen Sie unter *Finanzen → Buchungen → Buchung erfassen* ein. Am Jahresende liefert sie die Berichte für die
Rechnungsprüfung und die Steuerberatung.

Alles dazu steht im Bereich **Finanzen**. Jede seiner Seiten hat oben rechts einen Knopf **Anleitung**; er öffnet in einem neuen Tab
den passenden Abschnitt dieser Dokumentation.

## Wann nehme ich sie, wann etwas anderes?

- **Sie schreiben nur Rechnungen** und führen die Bücher anderswo (Steuerberatung, Tabelle, anderes Programm)? Schalten Sie
  *Buchhaltung verwenden* aus ([unten](#buchhaltung-verwenden--oder-nur-rechnungen)).
- **Sie wollen am Jahresende wissen, was hereinkam und hinausging?** Lassen Sie *Buchhaltung verwenden* eingeschaltet. Mehr
  braucht ein kleiner Verein nicht.
- **Weitere Schalter** nehmen Sie nur, wenn der Verein sie braucht (Tabelle in den
  [Buchhaltungseinstellungen](chart-of-accounts.md#accounting-settings)): *Kostenstellen* und *Fonds*, wenn Sie mehrere Projekte getrennt
  betrachten wollen, *Budgets* für einen Plan, *Auslagen* für Belege des Teams, *Anlagen und Abgrenzungen*, wenn Ihre Steuerberatung
  eine Bilanz macht.

**Beispiel:** Die Kassierin des Kleingartenvereins Sonnenwiese, Renate Fuchs, braucht nur die Grundeinstellung. Wie ein ganzes Jahr
damit aussieht, zeigt [Ein Vereinsjahr als Beispiel](example-year.md).

## Das Menü der Finanzen

<a id="menu"></a>

Der Bereich hat zehn Einträge; zusammengehörige Seiten sind **Tabs** oben auf der Seite.

| Eintrag | Was Sie dort finden |
|---|---|
| **Übersicht** | Erfolgsrechnung und Bilanz der Buchungsperiode ([Kontenplan](chart-of-accounts.md#chart-of-accounts)); dort auch *Eröffnungsbilanz bearbeiten* |
| **Kontenplan** | Konten und Gruppen bearbeiten |
| **Budget** | Plan und Ist, nur mit *Budgets verwenden* |
| **Buchungen** | alle Buchungen und *Buchung erfassen* ([Buchen](bookings.md#bookings)); Tabs *Eingangsrechnungen*, *Anlagen*, *Anzahlungen* |
| **Rechnungen** | Rechnungen, Rückzahlungen, Archiv, Lieferant:innen und Organisationen ([Rechnungen](../money/invoices.md)) |
| **Zahlungen** | Zahlungseingänge mit Bankimport, Zahlungsausgänge ([Bankabgleich](../money/payments.md)) |
| **Auslagen** | was Personen vorgestreckt haben ([Auslagen](../money/expenses.md)) |
| **Berichte** | alle Berichte, Berichtspaket, Export für die Steuerberatung ([Berichte](reports.md#reports)) |
| **Perioden** | Buchungsperioden anlegen und abschließen, Umlageschlüssel ([Perioden](bookings.md#periods)) |
| **Einstellungen** | Rechnungen, Buchhaltung, Kostenstellen, Fonds |

- **Wer was sieht:** Rollen mit dem Recht *Finanzen – Bearbeiten* (*Administration*, *Vorstand*, *Finanzen*) dürfen alles; die
  *Rechnungsprüfung* liest alles und ändert nichts. Ein Eintrag oder Tab erscheint nur, wenn man die Seite öffnen darf.
- **Ohne *Buchhaltung verwenden*** bleiben *Rechnungen*, *Zahlungen* (nur *Eingänge*) und *Einstellungen* (*Rechnungen*, *Buchhaltung*).
- **Eine Buchhaltung je Installation:** Zwei getrennte Buchhaltungen (etwa Verein und Stiftung) brauchen zwei Installationen.

### Die Buchungsperiode wählen

<a id="booking-period"></a>

Oben im Menü steht z. B. **Buchungsperiode 2027**. Die *Übersicht*, die *Berichte* und die Liste der *Buchungen* öffnen mit ihr. Ein Klick
zeigt die vorhandenen Perioden; Ihre Wahl gilt für Ihre Sitzung. Voreingestellt ist die früheste Periode, die noch nicht abgeschlossen
ist – im Jänner also meist das alte Jahr, das noch fertig gemacht wird.

Die Wahl bestimmt nur, was Sie sehen. **Gebucht wird immer in der Periode des Belegdatums:** Ein Beleg vom 20.12.2027 geht nach 2027, einer
vom 15.01.2028 nach 2028 – auch wenn gerade 2027 gewählt ist. Ist die gewählte Periode vorbei, sagt das Menü es und bietet
*Zur aktuellen Periode* an.

## Buchhaltung verwenden – oder nur Rechnungen

*Finanzen → Einstellungen → Buchhaltung → Buchhaltung verwenden* ist in einer neuen Installation eingeschaltet. **Ausgeschaltet**
stellt Kasmin nur Rechnungen: Rechnungen, Gutschriften, Mahnungen, Zahlungseingänge, Rückzahlungen, Guthaben und das Archiv bleiben;
Perioden, Buchungen, Konten, Berichte, Auslagen, Eingangsrechnungen und Anlagen gibt es dann nicht. Es wird auch im Hintergrund nichts
gebucht. Der Bankimport übernimmt nur die Zahlungseingänge.

- **Einschalten:** Legen Sie unter *Finanzen → Perioden → Neue Periode* die erste Periode an. Kasmin bucht ab ihrem Beginn jede
  Rechnung und Zahlung und legt die Eröffnung an, siehe [Start der Buchhaltung](closing.md#start-der-buchhaltung-die-eröffnung).
- **Ausschalten** geht nur, solange noch nichts gebucht ist und keine Auslage oder Eingangsrechnung offen ist. Der Schalter sagt, warum
  es nicht geht. Die Bücher dürfen keine Lücke bekommen.

## Konto, Kostenstelle, Fonds

| Begriff | Beantwortet | Beispiel |
|---|---|---|
| **Konto** | *was* gebucht wurde | Mitgliedsbeiträge, Bank, Versicherungen |
| **Kostenstelle** | *wofür* | Gartenfest, Ferienlager, Allgemein |
| **Fonds** | *wofür das Geld über die Jahre zurückgelegt ist* | Allgemeiner Fonds, Zaunfonds |

Konten sagen, **wo das Geld liegt** und **woher es kam**; Fonds sagen, **wofür es da ist**. Beide Seiten ergeben immer dieselbe Summe, sind
aber unabhängig: Das Geld des Zaunfonds kann teils auf der Bank, teils in der Kasse liegen.

**Systemkonten** sind Konten, auf die Kasmin selbst bucht (Bank, Kasse, Forderungen, Ungeklärte Zahlungen, Guthaben …). Sie lassen sich
umbenennen, aber nicht löschen. Auf *Ungeklärte Zahlungen* und die Konten der Anzahlungen wird nie von Hand gebucht.

**Kasmin ersetzt keine Steuerberatung.** Den formalen Jahresabschluss und die Steuererklärung macht Ihre Steuerberatung; Kasmin liefert
die Zahlen dafür.

## Verwandte Themen

- [Ein Vereinsjahr als Beispiel](example-year.md)
- [Buchen](bookings.md)
- [Kontenplan, Kostenstellen und Fonds](chart-of-accounts.md)
- [Berichte und Exporte](reports.md)
- [Rechnungen](../money/invoices.md)
