# Für Fortgeschrittene: Anzahlungen und Anlagen

## Wofür ist das?

Diese Seite ist für Vereine, deren Steuerberatung eine Bilanz macht. Sie zeigt, wie Anzahlungen für spätere Veranstaltungen und große Anschaffungen so gebucht werden, dass jedes Jahr nur seine eigenen Erträge und Aufwände hat.

Beides gibt es nur, wenn *Finanzen → Einstellungen → Buchhaltung → Anlagen und Abgrenzungen (für die Bilanz)* eingeschaltet ist
([Einstellungen](chart-of-accounts.md#anlagen-und-abgrenzungen-für-die-bilanz)). Sie brauchen es, wenn Ihre Steuerberatung eine **Bilanz** macht;
für eine Einnahmen-Ausgaben-Rechnung ist es nicht nötig.

## Anzahlungen für spätere Veranstaltungen

<a id="deferrals"></a>

Eine Unterkunft wird oft ein Jahr im Voraus mit einer Anzahlung gebucht, und Familien zahlen schon bei der Anmeldung. Als Aufwand oder Ertrag im Jahr
der Zahlung gebucht, sähe dieses Jahr schlechter oder besser aus, als es ist. Kasmin **grenzt** solche Beträge deshalb **ab**: Eine Zeile mit
Aufwand oder Ertrag, deren **Veranstaltung** nach dem Ende der Periode der Buchung beginnt, wartet auf dem Systemkonto *Geleistete
Anzahlungen* (Aufwand) bzw. *Erhaltene Anzahlungen* (Ertrag). Am **ersten Tag der Periode der Veranstaltung** bucht Kasmin sie auf ihr eigentliches
Konto und ihre Kostenstelle um. **Ohne Veranstaltung wird nichts abgegrenzt** – wählen Sie sie beim Eintragen
([Die Veranstaltung einer Buchung](bookings.md#die-veranstaltung-einer-buchung)).

**Beispiel:** Das Ferienlager Waldwiese 2027 beginnt am 31. Juli 2027; die Perioden sind Kalenderjahre.

| Tag | Buchung | Soll | Haben |
|---|---|---|---|
| 10.03.2026 | Eingangsrechnung der Unterkunft, mit der Veranstaltung | *Geleistete Anzahlungen* (→ Unterkunft) 1.000,00 | *Verbindlichkeiten aus Lieferungen* 1.000,00 |
| 15.11.2026 | Rechnungen über 100,00 Anzahlung für 120 Kinder | *Forderungen* 12.000,00 | *Erhaltene Anzahlungen* (→ Einnahmen aus Veranstaltungen) 12.000,00 |
| 01.01.2027 | von Kasmin umgebucht | *Unterkunft* 1.000,00 und *Erhaltene Anzahlungen* 12.000,00 | *Geleistete Anzahlungen* 1.000,00 und *Einnahmen aus Veranstaltungen* 12.000,00 |

Das Ergebnis 2026 hat weder die 1.000,00 noch die 12.000,00 (die Bilanz zeigt sie als Anspruch bzw. Verpflichtung); 2027 hat Aufwand und Ertrag, und die
Statistik von *Ferienlager 2027* zählt sie.

**Wann Kasmin umbucht:** sobald es die Periode der Veranstaltung gibt und ihr erster Tag gekommen ist – nachts, beim Anlegen der Periode, bei
*Fehlende Belege buchen*, spätestens beim [Abschluss](closing.md#abschluss) dieser Periode. Gibt es die Periode noch nicht, warten die Beträge
(*wenn ihre Periode angelegt wird*); legen Sie sie rechtzeitig an. Wird die Veranstaltung **verschoben**, folgen sie dem neuen Datum.

**So geht's, wenn eine Veranstaltung abgesagt wird:** Der Dialog beim Absagen ([Veranstaltung absagen](../events/events.md#eine-veranstaltung-absagen)) fragt
*Anzahlungen sofort ins Ergebnis buchen?*. Sonst finden Sie alles unter *Finanzen → Buchungen → Anzahlungen* mit je Veranstaltung den Beträgen und dem Tag
der Umbuchung:

1. **Anhalten:** Kasmin bucht die Anzahlungen nicht mehr um. Eine Rückzahlung, die mit der Veranstaltung gebucht wird, nimmt sie von selbst zurück.
   *Anhalten aufheben* macht es rückgängig.
2. **Jetzt ins Ergebnis buchen** (*Gebucht am*, *Grund*): was verloren ist, wird endgültig auf sein Konto und seine Kostenstelle gebucht.

### Mitgliedsbeiträge für eine spätere Periode

Ein Mitgliedsbeitrag nennt seinen Zeitraum ([Mitgliedschaften](../people/memberships.md)). Eine Rechnung, die vor ihrem Zeitraum entsteht und deren
Zeitraum in einer späteren Buchungsperiode liegt, wird genauso abgegrenzt, ohne Veranstaltung: Der Ertrag wartet auf *Erhaltene Anzahlungen* und
geht am ersten Tag der Periode in das Ertragskonto der Mitgliedsart. Beispiel: Der Jänner-Beitrag 2028 (10,00), im Dezember 2027 verrechnet, steht
Ende 2027 in der Bilanz und ist Ertrag 2028. Liegt der Zeitraum in der Periode der Rechnung, wird nichts abgegrenzt.

**Grenzen:** Belege von vor dem Start der Buchhaltung, Anlagen, Umlagen und Abschlüsse werden nie abgegrenzt.

## Anlagen und Abschreibungen

Zelte, ein Beamer, ein Anhänger: Dinge, die der Verein einmal kauft und viele Jahre nutzt. Den ganzen Preis im Kaufjahr als Aufwand zu buchen, ließe dieses
Jahr zu teuer und die folgenden zu billig aussehen. Kasmin führt sie in einem **Anlagenverzeichnis** und verteilt die Anschaffungskosten auf die Jahre der
Nutzung (**Abschreibung**); die Bilanz zeigt, was die Anlage noch wert ist.

**Wann nehme ich sie, wann etwas anderes?** Eine Anlage ist, was der Verein **länger als ein Jahr** nutzt und was **genug wert** ist. Kleines – ein Seil, ein Ball –
ist einfach Aufwand. Viele Länder erlauben, geringwertige Wirtschaftsgüter sofort als Aufwand zu buchen (Österreich bis 1.000 €, Deutschland bis 800 €);
Kasmin entscheidet das nicht, klären Sie die Grenze mit Ihrer Steuerberatung.

**Beispiel:** Ein Zelt, am 15. März 2027 um 1.200,00 gekauft, Nutzungsdauer 5 Jahre = 60 Monate zu 20,00:

| Jahr | Monate | Abschreibung | Buchwert am 31.12. |
|---|---|---|---|
| 2027 | 10 (März bis Dezember) | 200,00 | 1.000,00 |
| 2028 bis 2031 | je 12 | je 240,00 | 760,00 / 520,00 / 280,00 / 40,00 |
| 2032 | 2 | 40,00 | 0,00 |

### Eine Anlage erfassen

*Finanzen → Buchungen → Anlagen → Anlage erfassen* (Rollen mit *Finanzen – Bearbeiten*):

| Feld | Bedeutung |
|---|---|
| Bezeichnung | z. B. *Zelt „Big Top“* |
| Angeschafft am | der Tag des Kaufs; die Abschreibung beginnt in diesem Monat |
| Anschaffungskosten | der Preis samt Lieferung und Aufbau |
| Nutzungsdauer (Jahre) | 1 bis 100 Jahre; Anhaltspunkte: Zelte 5, ein Beamer 3 |
| Anlagenkonto, Abschreibungskonto | wo die Anlage in der Bilanz steht (z. B. *Ausstattung (Anlagen)*) und das Aufwandskonto der Abschreibung |
| Kostenstelle | wofür sie genutzt wird; dort wird ihre Abschreibung gebucht |
| Die Anschaffung | wie der Kauf in den Büchern steht (unten) |
| Buchwert zu Beginn der Buchhaltung | nur für etwas, das vor der ersten Periode gekauft wurde |

**Wie der Kauf in die Bücher kommt** – drei Wege, damit nichts doppelt gebucht wird:

1. **Mit einer Eingangsrechnung** (der übliche Weg): Tragen Sie die Rechnung unter *Eingangsrechnungen* ein und wählen Sie statt eines Aufwandskontos das
   **Anlagenkonto**. Das Formular fragt Bezeichnung, Nutzungsdauer und Abschreibungskonto und erfasst die Anlage mit der Rechnung.
2. **Jetzt von einem Bank- oder Kassakonto gebucht** (*Bezahlt von*): für etwas, das direkt bezahlt wurde. Kasmin bucht *Ausstattung an Bank* (oder Kasse).
   Storniert wird diese Buchung nur zusammen mit der Anlage (*Löschen*).
3. **Schon gebucht**: Der Kauf steht schon in den Büchern, z. B. in der Eröffnungsbuchung. Kasmin bucht dafür nichts.

### Wie Kasmin abschreibt

Die Anschaffungskosten werden **gleichmäßig auf die Monate** der Nutzungsdauer verteilt. Der **Monat der Anschaffung zählt voll**, der Monat eines Abgangs
nicht mehr; ein Monat gehört zu der Periode, die seinen ersten Tag enthält. Cent gehen nie verloren (1.000,00 auf 3 Jahre: 333,33 + 333,34 + 333,33). Kasmin
wendet die österreichische Halbjahresregel nicht an; fragen Sie Ihre Steuerberatung, ob Sie sie für die Steuer brauchen.

Gebucht wird die Abschreibung **beim [Abschluss](closing.md#abschluss)**, eine Buchung je Anlage mit dem letzten Tag der Periode: Abschreibungskonto an Anlagenkonto, auf
der Kostenstelle der Anlage. Die Abschlussvorschau zeigt sie schon; wird die Kostenstelle umgelegt, wird auch die Abschreibung umgelegt. Wiedereröffnen
entfernt sie mit den anderen Abschlussbuchungen. Was fällig und nicht gebucht ist (eine spät erfasste Anlage), holt der nächste Abschluss nach. Der Bericht *Anlagenspiegel* zeigt je Anlage Buchwert zu Beginn, Zugänge, Abschreibung, Abgänge und Buchwert am Ende.

### Abgang und Verkauf

*Abgang / Verkauf* bei einer Anlage – verkauft, verschenkt, kaputt, verloren: *Datum*, ein *Erlös eines Verkaufs* mit dem Konto, auf dem er einging, und *Was ist passiert*.
Kasmin bucht sofort die Abschreibung bis zum Monat davor, den restlichen Buchwert als Aufwand (*Buchwert ausgeschiedener Anlagen*) und den Erlös als Ertrag
(*Erlöse aus Anlagenverkäufen*). *Abgang rückgängig machen* storniert das, solange die Periode des Abgangs offen ist.

### Anlagen von vor dem Beginn der Buchhaltung

Was der Verein schon besitzt, erfassen Sie mit dem echten Anschaffungsdatum und den Anschaffungskosten, als *schon gebucht*. Kasmin rechnet den **Buchwert
zu Beginn** nach dem Plan; den Betrag tragen Sie in der [Eröffnungsbilanz](closing.md#eröffnungsbilanz) ein. Zeigen Ihre bisherigen Bücher einen anderen Wert,
tragen Sie ihn als *Buchwert zu Beginn der Buchhaltung* ein; Kasmin schreibt ihn über die restlichen Monate ab. Beispiel: Ein Anhänger, am 1. Juli 2024
um 3.000,00 gekauft (10 Jahre = 120 Monate zu 25,00), Buchhaltung ab 1. Jänner 2027: 30 Monate (750,00) waren schon fällig, der Buchwert zu Beginn ist 2.250,00,
2027 bekommt 300,00.

### Typische Fehler

- Die Anlage lässt sich nicht ändern: Datum, Anschaffungskosten und Anlagenkonto nur, solange Kasmin für den Kauf nichts gebucht hat; Nutzungsdauer und
  Buchwert zu Beginn nur, solange keine Abschreibung gebucht ist. Bezeichnung, Notiz, Kostenstelle und Abschreibungskonto gehen immer.
- Von fünf Zelten geht eines: Es gibt keinen Teilabgang. Erfassen Sie Teile als eigene Anlagen.

Es gibt nur die lineare Abschreibung nach Monaten (keine degressive, keine Sonderabschreibung); die Anschaffungskosten sind, was bezahlt wurde, ohne Umsatzsteuer.
REST und MCP: [API (englisch)](../../api/rest.md).

## Verwandte Themen

- [Buchen](bookings.md)
- [Eröffnung und Abschluss](closing.md)
- [Berichte und Exporte](reports.md)
- [Eingangsrechnungen](../money/organisations.md)
- [Mitgliedschaften](../people/memberships.md)
