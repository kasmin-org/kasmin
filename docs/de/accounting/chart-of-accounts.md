# Kontenplan, Kostenstellen und Fonds

## Kontenplan

<a id="chart-of-accounts"></a>

*Finanzen → Übersicht* (bis 19b hieß die Seite *Kontenplan*) zeigt die Konten so, wie Vereine sie aus ihrer
Buchhaltung kennen: **zwei Spalten nebeneinander**, für die oben gewählte Periode – zuerst die
[Buchungsperiode](do-i-need-it.md#booking-period) des Menüs.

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
Konten fehlen, solange sie keinen Stand haben. Die Seite **Bank- und Kassakonten** gibt es nicht mehr: Die Stände der
Bank- und Kassakonten stehen in der Gruppe *Flüssige Mittel* der Aktiva, ihr Kontoblatt ist einen Klick entfernt, und der Vergleich
mit dem Kontoauszug steht auf der Seite des Bankimports – siehe [Stände von Bank und Kasse](closing.md#money-accounts).

### Gruppen

Jedes Konto gehört zu genau einer Gruppe seiner Art; eine Gruppe gehört für immer zu einer Art. Eine neue Installation hat diese
Gruppen (Namen in der Sprache der Installation; alle lassen sich umbenennen, sortieren, ergänzen und leer löschen):

| Art | Gruppen und die Konten von Kasmin darin |
|---|---|
| Vermögen | **Flüssige Mittel** (Bank, Kasse) · **Umlaufvermögen** (Forderungen, Sonstige Forderungen, Geleistete Anzahlungen) · **Anlagevermögen** (Ausstattung) |
| Verbindlichkeiten | **Kurzfristige Verbindlichkeiten** (Verbindlichkeiten aus Lieferungen, Verbindlichkeiten, Offene Auslagen, Guthaben) · **Abgrenzungen und ungeklärte Posten** (Erhaltene Anzahlungen, Ungeklärte Zahlungen) |
| Eigenkapital | **Fonds und Eigenkapital** (Fonds (Eigenkapital)) |
| Erträge | **Mitglieder und Spenden** (Mitgliedsbeiträge, Spenden) · **Veranstaltungen** (Einnahmen aus Veranstaltungen, Stornogebühren, Gewährte Ermäßigungen) · **Weitere Erträge** (Zinsen, Sonstige Einnahmen, Erlöse aus Anlagenverkäufen) |
| Aufwände | **Veranstaltungen** (Unterkunft, Verpflegung, Fahrtkosten, Material, Programm und Aktivitäten, Team) · **Verwaltung** (Werbung, Versicherungen, Software und Website, Porto, Bankspesen, Sonstige Ausgaben) · **Abschreibungen und Umlagen** (Abschreibungen, Buchwert ausgeschiedener Anlagen, Interne Umlagen) |

Der Name einer Gruppe ist innerhalb ihrer Art eindeutig – *Veranstaltungen* kann eine Gruppe der Erträge und eine der Aufwände
sein.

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
- **✎** bei einem Konto ändert Namen, Nummer, Gruppe (eine Gruppe einer anderen Art ändert die Art), Geldkonto und IBAN (Vermögen)
  und aktiv. ✎ bei einer Gruppe benennt sie um; gelöscht wird eine Gruppe nur, solange
  sie leer und nicht die letzte ihrer Art ist.

**Die Art eines Kontos bleibt**, solange es ein Systemkonto ist, Buchungen hat, oder eine Mitgliedsart, eine Rate einer
Veranstaltung, ein Budget, ein noch nicht gebuchter Beleg, ein noch nicht zugeordneter Ausgang eines Kontoauszugs,
eine SEPA-Datei oder die Zahlung einer Eingangsrechnung es nennt – sie würden auf ein Konto der falschen Art buchen. Das Formular bietet dann nur die Gruppen derselben Art an und sagt, warum; REST antwortet `422` mit dem Grund, z. B. *Die Art
lässt sich nicht ändern, solange Mitgliedsarten ihre Beiträge auf dieses Konto buchen (Jugend). Wählen Sie dort zuerst ein anderes
Ertragskonto.*

### Kontonummern

Jedes Konto hat das Feld *Nummer (optional)*. Leer lassen genügt, solange der Kontenplan nur mit Namen arbeitet. Eine Nummer braucht es,
wenn Ihre Steuerberatung die Buchungen in eine Buchhaltungssoftware übernimmt (der [Export](reports.md#export-für-die-steuerberatung) im Aufbau
*BMD/DATEV* braucht die Kontonummern aus deren Kontenplan). Ein Konto mit Nummer zeigt sie vor seinem Namen (*6100 Verpflegung*), und
sobald ein Konto eine Nummer hat, kann die Übersicht innerhalb jeder Gruppe **nach Kontonummer sortieren**.

### Grenzen

- Eine Ebene Gruppen – keine Gruppen in Gruppen; die fünf Arten sind fest.
- Fonds werden nicht gruppiert (siehe oben).
- Die Übersicht zeigt eine Periode; für einen Tag dazwischen gibt es die Berichte *Bilanz* und *Vermögensübersicht*.

REST und MCP: `GET /accounting/account-groups` (`list_account_groups`, mit `period` auch Stände und Summen),
`POST|PATCH|DELETE /accounting/account-groups` (`create_account_group`, `update_account_group` – Name, `sort`, `accounts` in ihrer
neuen Reihenfolge –, `delete_account_group`), das Konto mit `group` – siehe [API](../api/rest.md).

## Kostenstellen

<a id="cost-centres"></a>

*Finanzen → Einstellungen → Buchhaltung → Kostenstellen verwenden* ist ein Schalter wie *Budgets verwenden* und *Fonds verwenden*.
Einschalten und Ausschalten fragen einmal nach und gelten sofort; später eingeschaltet, bleibt alles Gebuchte, wo es ist (siehe
[Eine neue Kostenstelle gilt ab jetzt](#eine-neue-kostenstelle-gilt-ab-jetzt)). Intern hat jede Buchung immer eine Kostenstelle; es gibt immer eine
Standard-Kostenstelle, *Allgemein*. Ausgeschaltet wird alles auf sie gebucht, und das Feld ist ausgeblendet. Wieder ausschalten geht
nur, solange es genau eine Kostenstelle gibt und sie ihr Ergebnis trägt.

Eine Kostenstelle ist **eine über alle Jahre** und **aktiv** oder nicht (✎ *Aktiv*, wie bei einem Konto): Eine inaktive wird für neue
Buchungen und Belege nicht mehr angeboten, behält ihre Buchungen, und was sie schon nennt (eine noch nicht freigegebene Auslage, eine
Anlage), bucht weiter auf sie. Ein Projekt, das wiederkommt, wird einfach wieder aktiviert – sein Fonds läuft weiter. Die
Standard-Kostenstelle ist immer aktiv und lässt sich nicht löschen; benennen Sie sie um, wenn *Allgemein* nicht passt. Jede
Kostenstelle hat eine Art:

- **Trägt ihr Ergebnis**: Beim Abschluss geht ihr Ergebnis in ihren Fonds.
- **Wird umgelegt**: Sie hat keinen Fonds; beim Abschluss werden ihre Kosten nach dem Umlageschlüssel der Periode auf Kostenstellen
  verteilt, die ihr Ergebnis tragen. Umlagen gehen nie an eine Kostenstelle, die selbst umgelegt wird.

**Löschen** geht nicht bei der Standard-Kostenstelle, solange ein Schlüssel einer offenen Periode ihr eine Umlage gibt, und solange sie
Buchungen in abgeschlossenen Perioden hat (diese wiedereröffnen oder die Kostenstelle stattdessen inaktiv schalten). **Buchungen werden
nie gelöscht:** Solange etwas die Kostenstelle nennt, fragt *Löschen* nach der Kostenstelle, auf die alles kommt – Buchungen, Budgets,
Veranstaltungsreihen, Mitgliedsarten, Zeilen von Einzelrechnungen, die Startstände der Eröffnung, woanders gebuchte Zahlungen und die
Belege, die später auf sie buchen (Auslagen, Eingangsrechnungen, Anlagen). Vorher wird eine Sicherung erstellt. Eine Kostenstelle, die
nichts nennt, wird sofort gelöscht.

Beispiel: *Wanderung 2026* hat 12 Buchungen und ein Budget. *Löschen* → *Verschieben nach: Wandern* → die 12 Buchungen und das Budget
stehen auf *Wandern*, *Wanderung 2026* ist weg. Wer sie nur aus der Auswahl haben will, schaltet sie stattdessen inaktiv.

### Eine Kostenstelle je Veranstaltungsreihe

Jede **Veranstaltungsreihe** bucht auf eine Kostenstelle, und jede Veranstaltung der Reihe bucht darauf – eine **Kostenstelle je
Veranstaltung gibt es nicht**. *Veranstaltungen → Veranstaltungsreihen → Neu*: Das Feld *Kostenstelle* schlägt **Neue Kostenstelle
mit dem Namen der Reihe** vor; beim Speichern wird sie angelegt (sie trägt ihr Ergebnis in den Allgemeinen Fonds), oder die Kostenstelle, die schon so heißt, wird verwendet. Wählen Sie stattdessen eine bestehende, wenn zwei
Reihen zum selben Projekt gehören.

```text
 Reihe „Ferienlager" ────────────────► Kostenstelle „Ferienlager"
   ├─ Ferienlager 2027  ─┐               ▲
   ├─ Ferienlager 2028  ─┼── Rechnungen, Auslagen und Eingangsrechnungen der Veranstaltung
   └─ Ferienlager 2029  ─┘
 Reihe „Alumni-Wochenende" ──────────► Kostenstelle „Alumni-Wochenende"
 eine Veranstaltung ohne Reihe ──────► die Standard-Kostenstelle
```

**Eine Regel entscheidet die Kostenstelle** einer Buchung aus einem Beleg, in dieser Reihenfolge: die an der Zeile gewählte
(Einzelrechnungen, Auslagen, Eingangsrechnungen, Anlagen, eingegebene Buchungen), sonst die der Mitgliedsart (Mitgliedsbeiträge),
sonst die der **Reihe** der Veranstaltung, sonst die Standard-Kostenstelle. Eine Kostenstelle je Rate oder je Konto gibt es nicht.

**Warum eine je Reihe:** Die Jahre eines Projekts werden auf einer Kostenstelle verglichen, und ihr Fonds sammelt sie über die Jahre;
eine Kostenstelle je Veranstaltung ergäbe jedes Jahr eine neue. Die Statistik je Veranstaltung und das Feld *Veranstaltung* in den
Zeilen einer Buchung unterscheiden die Veranstaltungen einer Reihe trotzdem (siehe
[Die Veranstaltung einer Buchung](bookings.md#die-veranstaltung-einer-buchung)).

**Grenzen:** Das Feld gibt es nur, solange Buchhaltung und Kostenstellen verwendet werden; eine Reihe, die vorher (oder während sie
ausgeschaltet waren) angelegt wurde, hat keine – wählen Sie eine beim Bearbeiten. Eine Reihe umzubenennen benennt ihre Kostenstelle
nicht um. Eine einzelne Veranstaltung hat keine eigene Kostenstelle: REST und MCP lehnen `cost_center` bei einer Veranstaltung ab und
zeigen die ihrer Reihe.

### Eine neue Kostenstelle gilt ab jetzt

Kasmin bucht nie von selbst um. Was gebucht ist, bleibt auf der Kostenstelle, auf die es gebucht wurde:

| Was Sie tun | Was geschieht |
|---|---|
| *Kostenstellen verwenden* später einschalten | Alles bisher Gebuchte bleibt auf der Standard-Kostenstelle. Reihen ohne Kostenstelle buchen weiter darauf, bis Sie beim Bearbeiten der Reihe eine wählen. |
| Einer Reihe eine (andere) Kostenstelle geben | Ab jetzt buchen ihre Veranstaltungen darauf. Ihre bisherigen Buchungen bleiben auf der alten. |
| Eine Reihe löschen | Der Dialog fragt, wohin ihre Veranstaltungen kommen: in keine Reihe (Standard-Kostenstelle) oder in eine andere Reihe. Ab dann buchen sie dort; Gebuchtes bleibt. |

**Am einfachsten** stellen Sie zu Beginn einer Periode um: Dann steht jedes Jahr ganz auf einer Kostenstelle. Schon gemachte
Buchungen stellen Sie bei Bedarf mit [Mehrere Buchungen auf einmal ändern](#mehrere-buchungen-auf-einmal-ändern) um: nach der
Veranstaltung oder der Kostenstelle filtern, alle anhaken, *Ändern* → *Kostenstelle*.

**Gegenbuchungen** – Storno, Gutschrift, zurückgenommene Freigabe einer Auslage, stornierte Eingangsrechnung – nehmen eine Zeile
immer dort zurück, wo sie steht. Beispiel: Bastelmaterial 61,70 wurde auf *Allgemein* gebucht, danach bekommt die Reihe die
Kostenstelle *Alumni*. Die Freigabe wird zurückgenommen: *Allgemein* steht wieder auf 0,00. Neu freigegeben, stehen die 61,70 auf
*Alumni*.

### Mehrere Buchungen auf einmal ändern

Haken Sie in *Buchungen* die Buchungen an und klicken Sie **3 ändern**. Haken Sie *Kostenstelle* und/oder *Konto* an (*Konto
ersetzen* … *durch* …), geben Sie einen kurzen Grund für alle an und sehen Sie unter *Was passiert* nach: Dort stehen die Buchungen,
die sich nicht ändern, mit dem Grund. Es ändern sich nur Ertrags- und Aufwandszeilen; Betrag, Datum, Text, Beleg und die Bank- oder
Kassaseite nie. Der Beleg hinter der Buchung (Auslage, Eingangsrechnung, woanders gebuchte Zahlung, Position einer Einzelrechnung)
ändert sich mit.

Beispiel: Buchung Nr. 412 vom 14.03.2027, Bastelmaterial 61,70, wurde auf *7600 Sonstiger Aufwand* und *Allgemein* gebucht.

```text
vorher   Soll  7600 Sonstiger Aufwand  61,70   Allgemein     Haben  2800 Bank  61,70
nachher  Soll  7200 Material           61,70   Ferienlager   Haben  2800 Bank  61,70
         Geändert am 20.12.2027 von Alex Ash: Kostenstelle Allgemein → Ferienlager, Konto 7600 Sonstiger Aufwand → 7200 Material.
         Grund: falsch kontiert
```

Der Vermerk bleibt dauerhaft an der Buchung (in einer eigenen Tabelle, nicht mit dem Protokoll gelöscht). Ein späteres Storno, eine
Gutschrift, eine zurückgenommene Freigabe oder eine stornierte Eingangsrechnung nimmt die Zeile dort zurück, wo sie jetzt steht:
7200 und *Ferienlager* stehen wieder auf 0,00.

**Was sich nicht ändert:** Buchungen in abgeschlossenen Perioden (zuerst wiedereröffnen; der neue Abschluss rechnet neu), stornierte
Buchungen und Stornos, Gutschriften und Stornos von Eingangsrechnungen sowie Buchungen, zu deren Beleg es so eine gibt (das Paar muss sich aufheben), Buchungen,
die Kasmin nach eigenen Regeln macht (Abschluss, Umlage, Eröffnung, Abschreibung, Ausscheiden von Anlagen, Abgrenzungen), und Zeilen
auf Konten mit eigener Bedeutung (Ermäßigungen, Mahn- und Stornogebühren, Abschreibung, Umlagen, Anlagenverkäufe). Ein Konto wird nur
durch ein aktives derselben Art ersetzt (Aufwand durch Aufwand, Ertrag durch Ertrag); die neue Kostenstelle ist aktiv. Alle Buchungen
desselben Belegs ändern sich gemeinsam, und vom Beleg ändert sich nur, worauf die geänderten Zeilen standen (eine Position einer
Einzelrechnung auf einem anderen Konto behält ihre Werte). **Eine Zeile einer Veranstaltung bleibt auf der Kostenstelle der Reihe der
Veranstaltung** (ohne Reihe auf der Standard-Kostenstelle) – dieselbe Regel wie bei einer eingegebenen Buchung; ihr Konto darf sich
ändern. Um solche Zeilen umzustellen, geben Sie zuerst der Reihe die Kostenstelle und wählen dann diese. Eine Buchung, die sich nicht
speichern lässt, wird mit dem Grund genannt; die übrigen werden geändert. Höchstens 500 auf einmal; nur wer die Finanzen bearbeiten darf. Ein schon für die
Steuerberatung exportierter Zeitraum zeigt in dieser Datei die alten Werte – exportieren Sie ihn neu.

## Fonds

<a id="funds"></a>

Fonds heißen auch **Rücklagen** (in einer österreichischen Vereinsbilanz meist *zweckgebundene Rücklagen*). Stellen Sie sie sich als
**Töpfe** vor: Jeder Fonds sammelt über die Jahre die Ergebnisse der Kostenstellen, die ihr Ergebnis in ihn tragen, und Geld, das per
Vorstandsbeschluss hineingebucht wird (*Geld in einen anderen Fonds umbuchen*, z. B. um für neue Zelte zu sparen). Ein Fonds kann nach
einem Verlustjahr negativ werden; der Abschluss zeigt dann eine Warnung.

Fonds sind **optional**: *Finanzen → Einstellungen → Buchhaltung → Fonds verwenden* (nur mit Kostenstellen). Ausgeschaltet gehen alle Ergebnisse in den
*Allgemeinen Fonds*, das freie Eigenkapital. Ein Fonds ist kein Bankkonto: In seinem Stand zählen offene Rechnungen und Auslagen mit; wo
das Geld einer Rücklage liegt (z. B. ein Sparbuch), zeigt der Kontenplan. Löschen lässt sich ein Fonds, wenn er nichts enthält und keine Kostenstelle ihn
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
([unten](#budgets-verwenden)). *Buchungsperioden → Budget* plant jede Kostenstelle, die aktiv ist oder in der Periode Buchungen oder ein
Budget hat, **je Konto** (*Konto hinzufügen*): der geplante Betrag jedes Ertrags- und Aufwandskontos, so wie die Erfolgsrechnung ihn
zeigt – geplante Erträge und geplante Kosten sind beide positiv (Verpflegung 2.000,00, nicht −2.000,00). Das geplante Ergebnis der
Kostenstelle ist **ihre Summe: geplante Erträge minus geplante Kosten**; der Dialog zeigt es unter den Konten.

```text
Ferienlager 2027
  Einnahmen aus Veranstaltungen   9.000,00  (Ertrag)   ┐
  Verpflegung                     2.000,00  (Kosten)   ├──► geplantes Ergebnis = 9.000,00 − 2.000,00 − 1.800,00 = 5.200,00
  Fahrtkosten                     1.800,00  (Kosten)   ┘
```

Regeln:

- Ein Budget haben nur **Ertrags- und Aufwandskonten**. In einer Kostenstelle mit Budget gilt ein Konto ohne Budget als mit 0 geplant: alles, was darauf gebucht ist, ist eine Differenz.
- *Gewährte Ermäßigungen* ist ein Ertragskonto, das die Erträge senkt: Planen Sie es negativ (z. B. −150,00), so wie die Erfolgsrechnung
  es zeigt.
- **Umlagen** werden beim Abschluss auf das Aufwandskonto *Interne Umlagen* gebucht. Um sie zu vergleichen, planen Sie sie dort: Das
  Ferienlager, das die Kosten der Verwaltung trägt, plant *Interne Umlagen* 300,00; die Verwaltung plant ihre Kosten (z. B. Porto 300,00)
  und *Interne Umlagen* −300,00 – ihr geplantes Ergebnis ist 0,00, wie ihr Ergebnis nach jedem Abschluss.
- Ein Budget gehört zu einer Periode. Eine neue Periode beginnt ohne; das der vorigen Periode lässt sich übernehmen (unten).
- **Wird eine Kostenstelle gelöscht,** wandert ihr Budget mit ihren Buchungen zu der Kostenstelle, die Sie wählen, Konto für Konto;
  hatten beide dasselbe Konto geplant, werden die Beträge addiert. Das geplante Ergebnis beider zusammen bleibt gleich.
- Ein Konto ohne Buchungen kann seine Art noch ändern; als Vermögens- oder Schuldenkonto zählt sein Budget nicht mehr.
- **Eine abgeschlossene Periode behält ihr Budget so, wie sie abgeschlossen wurde**: *Budget* zeigt es nur zum Lesen,
  mit dem Hinweis *Die Periode 2027 ist abgeschlossen: Ihr Budget bleibt so, wie es abgeschlossen wurde*, und ohne *Speichern*; REST
  und MCP (`save_budgets`, `copy_budgets`) antworten mit `422` (*Die Periode 2027 ist abgeschlossen. …*). Eine Kostenstelle mit einem
  Budget in einer abgeschlossenen Periode lässt sich nicht löschen (ihr Budget würde mitwandern). Zum Korrigieren die Periode
  wiedereröffnen, das Budget ändern und sie wieder abschließen – das Wiedereröffnen steht mit Grund im Protokoll.

```text
2027 abgeschlossen mit „Ferienlager: Verpflegung 2.000,00“
   │
   ├── Budget → auf 2.200,00 ändern ──────────────────► nur lesbar, nichts gespeichert (REST/MCP 422)
   │
   └── 2027 wiedereröffnen (Grund „Budget korrigiert“) ──► Budget 2.200,00 ──► 2027 wieder abschließen
```

### Budget der vorigen Periode übernehmen

Eine neue Periode beginnt **ohne Budget** – Kasmin übernimmt keines von selbst, weil der Plan des Vorjahrs selten der des neuen Jahres
ist. Wenn er als Ausgangspunkt passt, übernehmen Sie ihn und ändern, was anders ist:

- **Beim Anlegen der Periode:** *Budgets der vorigen Periode übernehmen* ankreuzen (Standard: aus) unter *Buchungsperioden → Neue Periode*.
- **Später:** *Buchungsperioden → Budget aus voriger Periode* in der Zeile der Periode – nur solange die Periode **noch kein Budget**
  hat. Ein Budget, das schon da ist, ändern Sie direkt unter *Budget*.

Übernommen werden die Budgets je Konto jeder **aktiven** Kostenstelle, so wie sie geplant waren. Die vorige Periode bleibt, wie sie ist.
**Abgeschlossene Perioden** können kein Budget übernehmen (der Knopf fehlt, REST und MCP antworten 422); öffnen Sie die Periode vorher
wieder. Jeder Wert, der kommt, steht im Audit-Protokoll, das Übernehmen selbst als `period.budgets_copied` (mit der Periode, aus der es
kam, und der Zahl der Werte). Über REST und MCP: `POST /accounting/periods/{period}/budgets/copy` (`copy_budgets`), bei einer Periode
mit Budget `422`; `POST /accounting/periods` nimmt `copy_budgets: true` (`create_period`).

### Plan und Ist

Der Bericht **Kostenstellen** zeigt das geplante Ergebnis jeder Kostenstelle neben ihrem Ergebnis nach der Umlage und die Differenz
(Ergebnis − Plan; positiv = besser als geplant).

Der Bericht **Budget (Plan und Ist)** zeigt je Kostenstelle – oder für die gewählte – jedes Ertrags- und Aufwandskonto, das ein Budget
oder Buchungen in der Periode hat, mit Plan, Ist und Differenz, die Summen der Erträge und Aufwände und das Ergebnis. Die Beträge stehen
wie in der Erfolgsrechnung (Erträge und Kosten positiv); die **Differenz ist positiv, wo es besser ist als geplant**: mehr Erträge,
weniger Kosten. Umlagen zählen, sobald sie gebucht sind (beim Abschluss), die Abschlussbuchungen nicht.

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
- REST und MCP: siehe [API](../api/rest.md) (`get_budgets`, `save_budgets`, `copy_budgets`, `get_report` mit `budget`).

Diese Beispiele sind Tests von Kasmin.

### Budgets verwenden

*Finanzen → Einstellungen → Buchhaltung → Budgets verwenden* schaltet die Budgets ein und aus – neben *Kostenstellen
verwenden* und *Fonds verwenden* und wie diese nur sichtbar, solange die [Buchhaltung verwendet wird](do-i-need-it.md#buchhaltung-verwenden--oder-nur-rechnungen).
Eine neue Installation hat sie **aus**, außer beim [Installieren](../installation/technical/installer.md#buchhaltung) wurde das Häkchen *Budgets* gesetzt.

**Warum ein Schalter:** Viele Vereine planen nie ein Budget in Kasmin – sie führen es in einer Tabelle oder gar nicht. Für sie sind
Dialog, Knopf, Kästchen, Bericht und zwei leere Spalten nur Ballast. Ausgeschaltet ist nichts von den Budgets zu sehen; eingeschaltet
ist alles wieder da.

| Budgets verwenden | ein | aus |
|---|---|---|
| *Buchungsperioden → Budget* und *Budget aus voriger Periode* | sichtbar | nicht sichtbar |
| *Buchungsperioden → Neue Periode*: *Budgets der vorigen Periode übernehmen* | sichtbar (Standard: aus) | nicht sichtbar, nichts wird übernommen |
| Bericht *Budget (Plan und Ist)* | in der Liste der Berichte | nicht in der Liste |
| Bericht *Kostenstellen* | mit *Budget* und *Differenz* | ohne diese zwei Spalten |
| [Berichtspaket](reports.md#berichtspaket-für-die-rechnungsprüfung) | mit dem Budget, wenn die Periode eines hat | ohne Budget |
| REST und MCP (`get_budgets`, `save_budgets`, `copy_budgets`, `get_report` mit `budget`, `copy_budgets: true` beim Anlegen einer Periode) | wie oben beschrieben | **`409`** mit dem Grund (MCP: der Fehler `HTTP 409`) |
| Schon eingegebene Budgets | werden verwendet | **bleiben gespeichert**, nur nicht sichtbar |

```text
 2027: Budgets verwenden ein ──► Ferienlager geplant 5.200,00, Verwaltung Porto 300,00 (3 + 1 Werte gespeichert)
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
- REST und MCP: `use_budgets` in `GET|PATCH /settings` (`update_settings`), siehe [API](../api/rest.md).

### Auslagen verwenden

*Finanzen → Einstellungen → Buchhaltung → Auslagen verwenden* ist in einer neuen Installation **aus**. Eingeschaltet reicht das Team seine
Belege im Portal ein, und die Kassa gibt sie frei und zahlt sie aus ([Auslagen](../money/expenses.md)). Aus gibt es davon nichts: keine Seite im
Portal und in den Finanzen, keine Benachrichtigungen dazu, und REST und MCP antworten mit `409`. Ohne Auslagen erfassen Sie eine
Rückerstattung als Buchung.

Ausschalten geht nur, solange keine Auslage auf die Freigabe oder Auszahlung wartet. Entschiedene Auslagen bleiben gespeichert und sind
beim Einschalten wieder da. REST und MCP: `use_expenses`.

### Anlagen und Abgrenzungen, für die Bilanz

*Finanzen → Einstellungen → Buchhaltung → Anlagen und Abgrenzungen (für die Bilanz)* ist in einer neuen Installation **aus**. Die meisten
Vereine brauchen eine Einnahmen-Ausgaben-Rechnung: Dort zählt jeder Betrag, wenn er gebucht wird. Nur eine **Bilanz** braucht die zwei
Dinge, die dieser Schalter bringt:

- **[Anlagen](advanced.md)**: Was viele Jahre genutzt wird, wird über diese Jahre abgeschrieben.
- **[Abgrenzungen](advanced.md#anzahlungen-für-spätere-veranstaltungen)**: Beträge für eine Veranstaltung oder einen Beitrag einer späteren Periode
  zählen erst in dieser Periode.

```text
 Anzahlung von 1.000,00 im Jahr 2027 für das Ferienlager 2028
   aus: Kosten 2027: 1.000,00     Kosten 2028: 0,00
   an:  Kosten 2027: 0,00         Kosten 2028: 1.000,00     (2027 auf „Geleistete Anzahlungen“)
```

- **Später eingeschaltet**, grenzt Kasmin in der nächsten Nacht ab, was in offenen Perioden schon für spätere Veranstaltungen gebucht ist.
  Abgeschlossene Perioden bleiben, wie sie sind.
- **Ausschalten** geht nur, solange es keine Anlage gibt und nichts mehr abgegrenzt ist; die Meldung sagt, was noch da ist.
- REST und MCP: `use_balance_sheet`; solange er aus ist, antworten die Endpunkte der Anlagen und Abgrenzungen mit `409`.

**Kasmin ersetzt keine Steuerberatung.** Den formalen Jahresabschluss – die Bilanz mit Anhang, was das Gesetz Ihres Landes davon
verlangt, und die Steuererklärung – macht Ihre Steuerberatung; Kasmin liefert die Zahlen dafür
([Berichtspaket](reports.md#berichtspaket-für-die-rechnungsprüfung)).

## Buchhaltungseinstellungen

<a id="accounting-settings"></a>

*Finanzen → Einstellungen → Buchhaltung* enthält die Einstellungen, die zur Buchhaltung gehören, für die
Rollen, die *Finanzen* bearbeiten dürfen (*Administration*, *Vorstand*, *Finanzen*). Auch die Schalter
*Kostenstellen verwenden*, *Fonds verwenden* und *Budgets verwenden* hier, direkt unter *Buchhaltung verwenden* (nur
solange sie an ist; Fonds brauchen Kostenstellen); die globalen Einstellungen verweisen nur noch hierher. Bankkonto,
Nummern und Erinnerungen der Rechnungen sind in den Rechnungseinstellungen.

Jeder Schalter dieser Seite wirkt sofort: umgelegt ist er gespeichert, rechts oben steht etwa fünf Sekunden
*Gespeichert* mit *Rückgängig*, und das Menü wird neu aufgebaut, wenn Seiten dazukommen oder wegfallen. *Buchhaltung
verwenden*, das Ausschalten der Kostenstellen und des Vier-Augen-Prinzips fragen vorher nach und nennen die Folgen. Die
Aufbewahrungsfristen sind Schalter mit Wert: Einschalten öffnet einen Dialog mit der Frist (vorgeschlagen 7 Jahre für
Belegdateien, 60 Tage für IBAN-Kopien); eingeschaltet stehen Frist und *ändern* neben dem Schalter. Ausgeschaltete Teile
sind auch per Adresse sowie über REST und MCP nicht erreichbar (409). Details:
[Einstellungen und Schalter](../administration/system.md).

| Einstellung | Bedeutung |
|---|---|
| Buchhaltung verwenden | ein; aus = nur Rechnungen – siehe [Buchhaltung verwenden – oder nur Rechnungen](do-i-need-it.md#buchhaltung-verwenden--oder-nur-rechnungen). Solange sie aus ist, zeigt die Seite nur diesen Schalter |
| Freigabe durch eine zweite Person | das Vier-Augen-Prinzip der Auslagen, einschaltbar nur, solange mindestens zwei Personen freigeben können – siehe [Auslagen](../money/expenses.md#freigabe-durch-eine-zweite-person-vier-augen-prinzip) |
| Belegdateien nach einer Frist löschen | ein, **7 Jahre** – siehe unten |
| IBAN-Kopien ausbezahlter Auslagen löschen | ein: sobald der Kontoauszug die Auszahlung bestätigt, **spätestens nach 60 Tagen** – siehe unten |

### Aufbewahrung von Belegen und IBAN-Kopien

**Was gelöscht wird.** Zwei Arten von Dateien und Daten, jede mit ihrer eigenen Frist, und **sonst nichts** – nie eine
Buchung, ein Betrag, ein Datum oder ein Text:

| | Was | Bleibt | Wird gelöscht |
|---|---|---|---|
| Belegdateien | das Foto oder PDF einer erledigten Auslage (ausbezahlt, gespendet oder abgelehnt) und einer eingegebenen Buchung | Auslage und Buchung mit allem anderen, die Belegnummer | die Datei; Auslage und Buchung zeigen *Beleg nach der Aufbewahrungsfrist gelöscht am …* |
| IBAN-Kopien | die IBAN, die Kasmin bei der Auszahlung per Bank in die Auslage kopiert | die Auslage, der Name der Kontoinhaberin oder des Kontoinhabers, die IBAN, die die Person für Erstattungen gespeichert hat | die Kopie in der Auslage |

Eine Auslage, die auf eine Entscheidung oder die Auszahlung wartet, behält ihren Beleg, egal wie alt er ist. Belegdateien
eingegebener Buchungen zählen mit: Sie sind Belege der Buchhaltung wie die Belege der Auslagen, und eine Regel für alle ist
leichter einzuhalten. Jede Frist lässt sich ausschalten – dann bleiben die Dateien oder Kopien unbegrenzt. Gelöscht werden
nur Dateien in den Ordnern der Belege, und eine Datei, die eine andere Auslage oder Buchung noch braucht, bleibt, bis auch
diese fällig ist. Nicht Teil der Aufbewahrung (bleiben unbegrenzt): die Dateien von [Eingangsrechnungen](../money/organisations.md) und die
IBAN-Kopien von Zahlungen an Lieferant:innen.

**Wie lange.** Eine Belegdatei bleibt die eingestellten Jahre, gezählt ab dem **Ende des Kalenderjahres, in dem die
Buchungsperiode ihrer Buchung endet** – so wird die gesetzliche Aufbewahrung von Buchhaltungsbelegen in vielen Ländern
gezählt (in Österreich 7 Jahre, § 132 BAO; andere Länder anders – klären Sie es mit Ihrer Steuerberatung). Der Tag der
Buchung ist die letzte Buchung der Auslage (Freigabe, Auszahlung, Spende) oder das Datum einer eingegebenen Buchung; eine
abgelehnte Auslage zählt mit ihrem Datum. Ohne Periode zählt das Kalenderjahr dieses Tages. Eine IBAN-Kopie wird gelöscht, **sobald der
Kontoauszug die Auszahlung bestätigt** – eine Zeile eines eingelesenen Kontoauszugs ist im [Bankabgleich](../money/payments.md) mit ihr
zugeordnet: Das Geld ist angekommen, die Kopie wird zum Prüfen nicht mehr gebraucht. Sonst wird sie **spätestens** die eingestellten Tage
(Standard 60) nach dem Tag gelöscht, an dem die Auszahlung in Kasmin **erfasst** wurde – nicht nach dem eingetragenen Tag der
Auszahlung, der in der Vergangenheit oder Zukunft liegen kann; 0 löscht sie in der Nacht danach. Warum nicht sofort: Bis das Geld
angekommen ist, zeigt die Kopie, auf welche IBAN überwiesen wurde, z. B. wenn eine Auszahlung zurückkommt (falsche IBAN, Konto
aufgelöst).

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

Die Fristen werden **nur hier, in der Verwaltung**, geändert (Q42): Die REST-API und MCP lesen sie (`GET /settings`,
`get_settings`), lehnen eine Änderung aber mit `422` ab – eine Einstellung, die Daten löscht, braucht eine Person, die die Zahlen
sieht und den Satz eintippt (siehe [REST-API → Einstellungen nur in der Verwaltung](../api/rest.md#einstellungen-nur-in-der-verwaltung)).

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

**Vorteile und Grenzen.** Personenbezogene Daten bleiben nicht länger als nötig (IBANs) oder als das Gesetz verlangt
(Belege), ohne dass jemand daran denken muss. Die Bücher bleiben vollständig: Beträge, Texte und Belegnummern bleiben,
Berichte und Abschluss ändern sich nie. Kasmin kann nicht wissen, welche Frist Ihr Recht verlangt – die Voreinstellung von
7 Jahren passt zu Österreich. Dateien, die andere Programme aufbewahren (z. B. die Bank), berührt Kasmin nicht.
