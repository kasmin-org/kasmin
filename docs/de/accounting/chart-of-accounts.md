# Kontenplan, Kostenstellen und Fonds

## Kontenplan

<a id="chart-of-accounts"></a>

Der Kontenplan ist die Liste der Konten, auf die Kasmin bucht – wie die Fächer einer Ablage: *Mitgliedsbeiträge*, *Bank*,
*Versicherungen*. Eine neue Installation hat schon einen vollständigen; Sie ergänzen nur, was Ihr Verein zusätzlich braucht.

*Finanzen → Übersicht* zeigt die Konten für die [Buchungsperiode](do-i-need-it.md#booking-period) des Menüs in zwei Spalten:

- **Erfolgsrechnung:** links *Aufwände*, rechts *Erträge*, darunter das **Ergebnis** (*Überschuss* oder *Fehlbetrag*). Sie zählt, was
  verrechnet und gebucht ist, auch wenn es noch nicht bezahlt wurde.
- **Bilanz:** links *Vermögen*, rechts *Verbindlichkeiten* und *Eigenkapital* mit den Fonds, zum letzten Tag der Periode. *Summe Aktiva*
  und *Summe Passiva* sind immer gleich; eine rote Zeile *Differenz* wäre ein Fehler.

Die Konten stehen in **Gruppen** mit je einer Summe; ein Klick auf ein Konto öffnet sein **Kontoblatt**. Beispiel, Kleingartenverein
Sonnenwiese 2027 (die Aufwände):

```text
 Aufwände
   Veranstaltungen
     Verpflegung               186,40
     Material                   78,30
   Summe Veranstaltungen       264,70
   Verwaltung
     Versicherungen            265,00
     Bankspesen                 38,40
     Sonstige Ausgaben          16,00
     Wasser                  1.180,00
   Summe Verwaltung          1.499,40
 Summe Aufwände              1.764,10
```

Es gibt fünf feste **Arten** (Vermögen, Verbindlichkeiten, Eigenkapital, Erträge, Aufwände) und darunter eine Ebene Gruppen, z. B.
*Flüssige Mittel*, *Umlaufvermögen*, *Mitglieder und Spenden*, *Veranstaltungen*, *Verwaltung*. Gruppen lassen sich umbenennen, ergänzen
und – leer – löschen. Die Berichte folgen den Gruppen.

### Konten und Gruppen bearbeiten

*Finanzen → Kontenplan* (Rollen mit *Finanzen – Bearbeiten*; auch *Übersicht → Kontenplan bearbeiten*) listet je Art die Gruppen mit ihren
Konten.

1. **Neues Konto:** in der Gruppe auf *Konto anlegen*, *Name* eintragen. Die Art ist die der Gruppe; das Konto steht am Ende und ist aktiv.
2. **Neue Gruppe:** bei der Art auf *Gruppe*.
3. **Sortieren:** Gruppe oder Konto am Griff ziehen (ein Konto auch in eine andere Gruppe derselben Art), oder mit den Pfeilen ↑ ↓.
4. **Ändern:** ✎ beim Konto: *Name*, *Nummer*, *Gruppe*, *Geldkonto* (*Bankkonto* oder *Kasse*, nur bei Vermögen), *IBAN*, *Aktiv*.
5. **Verstecken:** *Aktiv* abwählen. Das Konto verschwindet aus der Übersicht (solange es keinen Stand hat) und aus jeder Auswahl; seine
   Buchungen bleiben.

Ein Konto mit Buchungen und jedes Systemkonto lässt sich nicht löschen – schalten Sie es inaktiv. Eine Gruppe lässt sich löschen, solange sie
leer und nicht die letzte ihrer Art ist.

**Geldkonten:** Nur Konten mit *Geldkonto* bieten die Formulare als *Kassa oder Bank* an. Ein zweites Bankkonto legen Sie in der Gruppe
*Flüssige Mittel* an, mit *Geldkonto: Bankkonto*.

**Nummern:** Das Feld *Nummer (optional)* brauchen Sie nur, wenn Ihre Steuerberatung die Buchungen in ihr Programm übernimmt – mit den
Nummern aus deren Kontenplan ([Export](reports.md#export-für-die-steuerberatung)). Ein Konto mit Nummer zeigt sie vor dem Namen.

### Typische Fehler

- *Die Art lässt sich nicht ändern:* Ein Konto behält seine Art, solange es Buchungen hat, ein Systemkonto ist oder etwas es nennt (eine
  Mitgliedsart, eine Rate, ein Budget, ein offener Beleg). Wählen Sie dort zuerst ein anderes Konto.
- Ein neues Bankkonto fehlt in *Kassa oder Bank*: Beim Konto fehlt *Geldkonto*.

## Kostenstellen

<a id="cost-centres"></a>

Eine Kostenstelle sagt, **wofür** eine Buchung war: *Ferienlager*, *Sommerfest*, *Verwaltung*. Mit ihnen sehen Sie je Projekt Erträge,
Aufwände und Ergebnis. Eine Kostenstelle gilt über alle Jahre. Intern hat jede Buchung eine; die Standard-Kostenstelle heißt *Allgemein*.

**Wann nehme ich sie?** Ein Verein mit einem Zweck braucht sie nicht: *Kostenstellen verwenden* ist in einer neuen Installation aus, und
alles geht auf *Allgemein*. Schalten Sie sie ein ([Einstellungen](#accounting-settings)), wenn Sie mehrere Projekte getrennt abrechnen,
am besten zu Beginn einer Periode. Wieder ausschalten geht nur mit genau einer Kostenstelle, die ihr Ergebnis trägt.

**Beispiel:** Das Ferienlager Waldwiese hat die Kostenstellen *Ferienlager* und *Verwaltung*. Das Lager 2027 nimmt 40.800,00 ein und gibt
27.600,00 aus: Ergebnis 13.200,00 für das Ferienlager. Was die Verwaltung kostet (Website, Porto), bleibt davon getrennt.

**So geht's:** *Finanzen → Einstellungen → Kostenstellen* (Rollen mit *Finanzen – Bearbeiten*), *Kostenstelle anlegen*: *Name*, *Art*
und mit Fonds der *Fonds*. Jede Kostenstelle hat eine Art, die sich nur mit *Art ändern* wechseln lässt:

- **Trägt ihr Ergebnis:** Beim Abschluss geht ihr Ergebnis in ihren Fonds.
- **Wird umgelegt:** Sie hat keinen Fonds; beim Abschluss werden ihre Kosten nach dem Umlageschlüssel auf andere Kostenstellen verteilt
  (unten).

*Aktiv* abwählen nimmt eine Kostenstelle aus der Auswahl, ihre Buchungen bleiben (ein Projekt, das wiederkommt, wird wieder aktiviert).
*Löschen* fragt, auf welche Kostenstelle alles kommt, was sie noch nennt (Buchungen, Budgets, Reihen, offene Belege): Buchungen werden nie
gelöscht. Die Standard-Kostenstelle lässt sich umbenennen, aber nicht löschen.

### Eine Kostenstelle je Veranstaltungsreihe

Jede **Veranstaltungsreihe** bucht auf eine Kostenstelle, und alle Veranstaltungen der Reihe buchen darauf. Eine Kostenstelle je
einzelner Veranstaltung gibt es nicht. Beim Anlegen einer Reihe schlägt das Feld *Kostenstelle* **Neue Kostenstelle mit dem Namen der
Reihe** vor; wählen Sie stattdessen eine bestehende, wenn zwei Reihen zum selben Projekt gehören. Welche Kostenstelle eine Buchung aus einem
Beleg bekommt: die an der Zeile gewählte, sonst die der Mitgliedsart, sonst die der Reihe der Veranstaltung, sonst *Allgemein*.

### Eine neue Kostenstelle gilt ab jetzt

Kasmin bucht nie von selbst um: Was gebucht ist, bleibt auf der Kostenstelle, auf der es gebucht wurde. Schalten Sie Kostenstellen später ein
oder geben Sie einer Reihe eine andere, gilt das für alles Neue. Schon gemachte Buchungen stellen Sie mit
[Mehrere Buchungen auf einmal ändern](bookings.md#mehrere-buchungen-auf-einmal-ändern) um. Gegenbuchungen (Storno, Gutschrift) nehmen eine
Zeile dort zurück, wo sie steht.

### Am Jahresende umlegen

Kosten, die keinem Projekt gehören (Website, Porto, Bankspesen), buchen Sie auf eine Kostenstelle *Verwaltung*, die *umgelegt* wird. Beim
Abschluss verteilt Kasmin sie nach dem **Umlageschlüssel** der Periode (*Finanzen → Perioden*, in der Zeile *Umlageschlüssel*): zuerst
Fixbeträge, dann Prozente vom Rest, was übrig bleibt, bekommt die eine Rest-Kostenstelle oder verteilt sich anteilig am Ertrag.

Beispiel: Die Verwaltung hat 2.000,00 gekostet. Schlüssel: *Wochenende* fix 300,00, *Jugendtreff* fix 100,00, *Ferienlager* den Rest.

| Kosten der Verwaltung | Wochenende | Jugendtreff | Ferienlager |
|---|---|---|---|
| 2.000,00 | 300,00 | 100,00 | 1.600,00 |
| 200,00 | 150,00 (gekürzt) | 50,00 (gekürzt) | 0,00 |

Sind die Kosten kleiner als die Fixbeträge, kürzt Kasmin alle im selben Verhältnis und meldet es beim Abschließen; wollen Sie das nicht, ändern Sie
den Schlüssel. Die nächste Periode übernimmt den Schlüssel, wie eingestellt.

## Fonds

<a id="funds"></a>

Ein Fonds (auch **Rücklage**) ist ein Topf des Eigenkapitals: Er sammelt über die Jahre die Ergebnisse der Kostenstellen, die ihr Ergebnis in
ihn tragen, und Geld, das der Vorstand hineinlegt – etwa um für neue Zelte zu sparen. Ein Fonds ist kein Bankkonto: In seinem Stand zählen
auch offene Rechnungen mit. Er kann nach einem Verlustjahr negativ werden; der Abschluss warnt dann.

**Wann nehme ich ihn?** *Fonds verwenden* ist aus (nur mit Kostenstellen möglich): Alle Ergebnisse gehen in den *Allgemeinen Fonds*, das freie
Eigenkapital. Schalten Sie es ein, wenn Projekte ihr Ergebnis getrennt ansparen sollen.

**So geht's:** *Finanzen → Einstellungen → Fonds → Fonds anlegen* (*Name*, *Notiz*), dann bei der Kostenstelle den *Fonds* wählen. Geld von einem
Fonds in einen anderen legen Sie mit **Geld in einen anderen Fonds umbuchen** in der Zeile des Fonds: *In Fonds*, *Betrag*, *Datum*,
*Grund (z. B. Vorstandsbeschluss)*. Löschen lässt sich ein Fonds, wenn er leer ist und keine Kostenstelle ihn nutzt.

## Budget

<a id="budget"></a>

Ein Budget ist der Plan einer Periode: was jede Kostenstelle einnehmen und ausgeben soll. Es bucht nichts und lässt sich ändern, solange die
Periode offen ist. Es gibt es nur mit *Budgets verwenden* ([unten](#budgets-verwenden)).

**So geht's:**

1. *Finanzen → Perioden*, in der Zeile der Periode auf *Budget*.
2. Je Kostenstelle auf *Konto hinzufügen* und den geplanten Betrag je Ertrags- und Aufwandskonto eintragen – Erträge und Kosten beide
   positiv. Das geplante Ergebnis ist Erträge minus Kosten. *Gewährte Ermäßigungen* planen Sie negativ.
3. Eine neue Periode beginnt ohne Budget. Das der vorigen übernehmen Sie beim Anlegen (*Budgets der vorigen Periode übernehmen*) oder später
   mit *Budget aus voriger Periode* – nur solange die Periode noch keines hat.

*Finanzen → Budget* zeigt **Plan und Ist**: je Konto den Plan, das tatsächlich Gebuchte und die Differenz, **positiv, wo es besser ist als
geplant**. Beispiel, Ferienlager Waldwiese 2027:

| Konto | Plan | Ist | Differenz |
|---|---|---|---|
| Einnahmen aus Veranstaltungen | 40.000,00 | 40.800,00 | 800,00 |
| Unterkunft | 18.000,00 | 18.000,00 | 0,00 |
| Verpflegung | 9.000,00 | 9.600,00 | −600,00 |
| **Ergebnis** | 13.000,00 | 13.200,00 | 200,00 |

Das Lager hat 800,00 mehr eingenommen und 600,00 mehr für Verpflegung ausgegeben: insgesamt 200,00 besser als geplant. Der Bericht
*Kostenstellen* zeigt dasselbe in einer Zeile je Kostenstelle. Ein Budget gilt je Kostenstelle und Periode, nicht je Veranstaltung. Eine
abgeschlossene Periode behält ihr Budget, wie sie abgeschlossen wurde; zum Ändern öffnen Sie sie wieder.

### Budgets verwenden

*Finanzen → Einstellungen → Buchhaltung → Budgets verwenden* ist in einer neuen Installation aus. Aus ist nichts von den Budgets zu sehen (Knopf
*Budget*, Bericht, Spalten); schon eingegebene Budgets bleiben gespeichert und sind beim Einschalten wieder da. Umschalten geht jederzeit.

## Buchhaltungseinstellungen

<a id="accounting-settings"></a>

*Finanzen → Einstellungen → Buchhaltung* (Rollen mit *Finanzen – Bearbeiten*). Jeder Schalter wirkt sofort; rechts oben steht kurz
*Gespeichert* mit *Rückgängig*, und das Menü baut sich neu auf, wenn Seiten dazukommen oder wegfallen. Die Schalter unter *Buchhaltung
verwenden* gibt es nur, solange sie an ist.

| Einstellung | Standard | Was sie bewirkt |
|---|---|---|
| Buchhaltung verwenden | ein | aus: nur Rechnungen, siehe [Buchhaltung verwenden – oder nur Rechnungen](do-i-need-it.md#buchhaltung-verwenden--oder-nur-rechnungen) |
| Kostenstellen verwenden | aus | siehe [Kostenstellen](#cost-centres) |
| Fonds verwenden | aus | siehe [Fonds](#funds); nur mit Kostenstellen |
| Budgets verwenden | aus | siehe [Budget](#budget) |
| Auslagen verwenden | aus | siehe unten |
| Anlagen und Abgrenzungen (für die Bilanz) | aus | siehe unten |
| Freigabe durch eine zweite Person | aus | das Vier-Augen-Prinzip der Auslagen, nur mit *Auslagen verwenden* ([Auslagen](../money/expenses.md)) |
| Belegdateien nach einer Frist löschen | ein, 7 Jahre | siehe unten |
| IBAN-Kopien ausbezahlter Auslagen löschen | ein, spätestens 60 Tage | siehe unten |

### Auslagen verwenden

Eingeschaltet, reicht das Team Belege im Portal ein, und die Kasse gibt sie frei und zahlt sie aus ([Auslagen](../money/expenses.md)).
Aus gibt es davon nichts; eine Rückerstattung buchen Sie dann als Ausgabe. Ausschalten geht nur, solange keine Auslage auf Freigabe oder
Auszahlung wartet; entschiedene Auslagen bleiben gespeichert.

### Anlagen und Abgrenzungen (für die Bilanz)

Die meisten Vereine brauchen eine Einnahmen-Ausgaben-Rechnung: Dort zählt jeder Betrag, wenn das Geld fließt. Nur wenn Ihre Steuerberatung eine
**Bilanz** macht, schalten Sie dies ein. Dann gibt es [Anlagen](advanced.md#anlagen-und-abschreibungen) (was viele Jahre genutzt wird, wird
über diese Jahre abgeschrieben) und [Abgrenzungen](advanced.md#anzahlungen-für-spätere-veranstaltungen) (Beträge für eine spätere Periode zählen erst
dort), und die Berichte *Bilanz*, *Erfolgsrechnung* und *Anlagenspiegel* erscheinen. Ausschalten geht nur ohne Anlagen und ohne
Abgrenzungen. Später eingeschaltet, grenzt Kasmin in der nächsten Nacht ab, was in offenen Perioden schon für spätere Veranstaltungen gebucht
ist; abgeschlossene Perioden bleiben.

### Aufbewahrung von Belegen und IBAN-Kopien

Kasmin kann Belegdateien und IBAN-Kopien nach einer Frist löschen – nie Buchungen, Beträge oder Texte. Gelöscht wird jede Nacht.

- **Belegdateien:** Foto oder PDF einer erledigten Auslage (ausbezahlt, gespendet, abgelehnt) und einer eingegebenen Buchung. Sie bleiben die
  eingestellten Jahre (Standard 7), gezählt ab dem Ende des Kalenderjahres, in dem die Periode der Buchung endet. Auslage und Buchung bleiben,
  mit dem Vermerk *Beleg nach der Aufbewahrungsfrist gelöscht am …*. Dateien von Eingangsrechnungen bleiben unbegrenzt.
- **IBAN-Kopien:** die IBAN, die bei der Auszahlung per Bank in die Auslage kopiert wird. Sie wird gelöscht, sobald der Kontoauszug die
  Auszahlung bestätigt, spätestens nach den eingestellten Tagen (Standard 60). Die IBAN, die die Person für Erstattungen gespeichert hat, bleibt.

Beide Fristen lassen sich ausschalten (dann bleibt alles unbegrenzt). Einschalten öffnet einen Dialog mit der Frist. Würde eine Änderung den
nächsten Nachtlauf mehr löschen lassen, zeigt die Seite, was (z. B. *38 Belegdateien und 12 IBAN-Kopien*), und speichert erst, wenn Sie
den genannten Satz eintippen. **Gelöschte Dateien lassen sich nicht wiederherstellen**; die Datensicherungen von Kasmin enthalten keine
Belegdateien. Die Fristen ändern nur Personen in der Verwaltung, nicht REST oder MCP. Die gesetzliche Aufbewahrung (in Österreich 7 Jahre) klären
Sie mit Ihrer Steuerberatung.

## Verwandte Themen

- [Ein Vereinsjahr als Beispiel](example-year.md)
- [Buchen](bookings.md)
- [Eröffnung und Abschluss](closing.md)
- [Berichte und Exporte](reports.md)
- [Auslagen](../money/expenses.md)
