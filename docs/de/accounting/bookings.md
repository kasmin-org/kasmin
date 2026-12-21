# Buchen

## Perioden

<a id="periods"></a>

Eine Periode ist ein Zeitraum, z. B. 19. Oktober bis 18. Oktober, damit ein im Herbst verrechneter Mitgliedsbeitrag zum Jahr des
nächsten Ferienlagers gehört. *Finanzen → Perioden → Neue Periode*: Die erste Periode startet die
Buchhaltung; jede weitere folgt lückenlos auf die vorige und übernimmt deren aktive Kostenstellen und Umlageschlüssel – ihr Budget nur,
wenn *Budgets der vorigen Periode übernehmen* angekreuzt ist ([Budget](chart-of-accounts.md#budget-der-vorigen-periode-übernehmen); das Kästchen gibt es
nur, solange [Budgets verwendet werden](chart-of-accounts.md#budgets-verwenden)).

**Kasmin legt nie selbst eine Periode an** – weder für eine eingegebene Buchung noch für eine Rechnung, Zahlung oder Auslage.
Legen Sie die nächste Periode rechtzeitig an, z. B. einige Wochen bevor die aktuelle endet. Warum: Perioden (Name, Länge, aktive
Kostenstellen, Umlageschlüssel) sind eine Entscheidung der Kassierin bzw. des Kassiers, und ein Tippfehler im Datum (2072 statt 2027)
darf nie Jahre an Perioden anlegen.

### Zu welcher Periode ein Datum gehört

Überall, wo ein Datum eingegeben wird, das gebucht wird – *Neue Buchung*, *Geld in einen anderen Fonds umbuchen*, *Stornieren*,
Freigeben (*Gebucht am*) und Auszahlen von Auslagen, eine Zahlung auf ein anderes Konto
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
| Sie geben es ein: eine Buchung, eine Fonds-Umbuchung, ein Storno, Freigeben oder Auszahlen einer Auslage | sofort abgelehnt, nichts ändert sich; die Meldung nennt die betroffene Periode mit ihren Daten | einen anderen Tag wählen oder zuerst die Periode anlegen (wiedereröffnen) |
| Kasmin, aus einem Beleg: Rechnung, Gutschrift, Zahlung, Rückzahlung | der Beleg wird **trotzdem gespeichert** (eine Rechnung wird ausgestellt, eine Zahlung macht die Rechnung bezahlt), seine Buchung **wartet**; die Administration bekommt die Systemmeldung *Eine Buchung ist fehlgeschlagen* mit dem Grund und einem Link zu den Buchungsperioden | die fehlende Periode anlegen (oder die abgeschlossene wiedereröffnen): Kasmin bucht die wartenden Belege |
| Sie erfassen eine Eingangsrechnung, ihre Zahlung oder ihre Stornierung | nach der letzten Periode oder in einer abgeschlossenen: sofort abgelehnt; **vor der ersten Periode**: gespeichert, nicht gebucht (gehört in die Zeit davor, siehe [Eingangsrechnungen](../money/organisations.md)) | einen anderen Tag wählen oder zuerst die Periode anlegen (wiedereröffnen) |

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
  Buchung nie selbst auf einen anderen Tag. Gehört der Beleg in dieses Jahr, öffnen Sie die Periode wieder – das bucht die
  wartenden Belege; sonst bleibt er ungebucht.
- *Fehlende Belege buchen* (*Buchungsperioden*; auch REST `POST /accounting/book-documents` und MCP `book_documents`) bucht alles,
  was wartet, ab der ersten Periode. Kasmin versucht es außerdem jede Nacht (als Alternative auf der Kommandozeile:
  `php artisan kasmin:book-documents`). Jeder Beleg wird nur einmal gebucht, es kann also jederzeit laufen.
- **Viele Belege werden in Etappen gebucht.** Eine Buchung braucht einen Moment, und ein Webhosting bricht eine Seite nach etwa
  30 Sekunden ab. Deshalb antwortet die Seite sofort, und Kasmin bucht weiter: Die Seiten der *Finanzen* zeigen oben den
  Fortschritt (*Vorhandene Belege werden gebucht: 120 von 560 Belegen gebucht*), und Sie können weiterarbeiten. Schließen Sie die
  Seiten, bucht der Cronjob weiter. Bis alle gebucht sind, sind Journal und Berichte unvollständig, und keine Periode kann
  abgeschlossen werden. Ein Beleg, der sich nicht buchen lässt, hält die anderen nicht auf; *Buchungsperioden* nennt ihn danach
  mit dem Grund. Beispiel: Ein Verein mit 560 Rechnungen und Zahlungen legt seine erste Periode an – die Seite ist nach zwei
  Sekunden wieder da, ein bis zwei Minuten später ist alles gebucht. Was Kasmin so bucht, nennt im Journal keine Person
  (*Gebucht am …*): Wer gerade eine Seite offen hatte, hat es nicht gebucht.
- **Kommt das Buchen nicht weiter**, versucht Kasmin es nicht endlos: Enden drei Versuche hintereinander mit einem technischen
  Fehler oder beendet sie der Server, bevor sie weiterkommen, bricht Kasmin ab, benachrichtigt die Administrator:innen und
  versucht es in der Nacht erneut – die Perioden lassen sich dann wieder abschließen. Das kann bei mehreren tausend Belegen aus
  der Zeit vor dem Start geschehen: Die Eröffnung entsteht in einem Stück. Auf der Kommandozeile hat
  `php artisan kasmin:book-documents` keine Zeitgrenze.

Grenze: Solange eine Periode fehlt, stehen die Belege ihrer Tage in keinem Bericht – legen Sie die Periode rechtzeitig an.

#### Eine Umbuchung wartet mit ihrem eigenen Tag

Manche Buchungen einer Zahlung entstehen nicht am Zahlungstag, sondern an dem Tag, an dem ihr Geld **weiterwandert**: Sie wird einer
Rechnung zugeordnet (*Ungeklärte Zahlungen* an *Forderungen*), aufgeteilt, wird zum Guthaben, oder ihre Rechnung wird storniert. Hat
dieser Tag noch keine offene Periode (typisch in den ersten Tagen eines Jahres, bevor die neue Periode angelegt ist), wartet die
Umbuchung wie ein Beleg – und **Kasmin merkt sich ihren Tag**. Das Anlegen der Periode bucht die Umbuchung mit dem Tag, an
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
Tag der letzten Änderung.

Wird die erste Periode angelegt – oder ihr Beginn nach vorne verschoben –, bucht Kasmin jede Rechnung, Gutschrift, Zahlung und
Rückzahlung ab ihrem Beginn und legt für das Ältere die **Eröffnung der offenen Posten** an (nächster Abschnitt).

Die erste Periode kann nicht nach ihrer ersten Buchung beginnen und die letzte nicht vor ihrer letzten Buchung enden: Keine Buchung
darf ohne Periode bleiben. Eine Periode vor einer abgeschlossenen lässt sich erst nach deren Wiedereröffnung anlegen.

## Buchungen

<a id="bookings"></a>

*Finanzen → Buchungen* ist die eine Liste aller Buchungen – eingegeben oder von Kasmin aus Rechnungen,
Zahlungen, Auslagen, Eingangsrechnungen und dem Abschluss gemacht. Sie öffnet mit der [Buchungsperiode](do-i-need-it.md#booking-period) des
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
| **Herkunft** | ein Symbol dafür, woher die Buchung kommt (Tabelle unten); ein Klick öffnet den Beleg – die Rechnung, die Auslage, die Eingangsrechnung, die Anlage … Der Tooltip nennt das Ziel – *Rechnung „R-2027-0012“ öffnen* – und Bildschirmleser lesen denselben Text vor; ohne Beleg nur die Herkunft, z. B. *Eingegeben*. |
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
| Eingangsrechnung | Posteingang | die Eingangsrechnungen, gesucht nach der Nummer (auch ihre Zahlungen und Stornos) |
| Bank | Bankgebäude | die Zahlungsausgänge (ein Ausgang, der auf *Ungeklärte Zahlungen* gebucht ist) |
| Anlage | Lastwagen | die Anlagen, gesucht nach der Anlage (Kauf aus ihrem Formular gebucht, Abschreibung, Abgang) |
| Abgrenzung | Uhr | die Anzahlungen für spätere Veranstaltungen |
| Eröffnung | Fahne | die Eröffnungsbilanz oder der Beleg eines eröffneten Postens |
| Abschluss | Schloss | die Perioden (Abschluss, Umlage) |

Ein Link erscheint nur, wenn man die Seite öffnen darf, zu der er führt; die Rechnungsprüfung sieht alle, ändert dort aber nichts.

- Die **Suche** findet den Text, die Belegnummer, die Nummer der Buchung, die Notizen der Zeilen und Namen und Nummern der Konten –
  z. B. findet *Verpflegung* jede Buchung mit einer Zeile auf *Verpflegung*.
- **Filter:** *Periode* (auf die Buchungsperiode des Menüs gesetzt – entfernen, um alle Jahre zu sehen), *Herkunft*, *Art*,
  *Veranstaltung*, *Konto*. **Sortieren** nach Nummer, Datum, Belegnummer oder Betrag.
- **Spalten** ein- und ausblenden über den Spalten-Knopf.
- **Export** (Excel, CSV, PDF) nimmt, was die Liste zeigt, alle passenden Zeilen (bis 5.000, PDF 1.000); *Soll* und *Haben* sind die
  Namen der Konten, durch Beistriche getrennt (*Verpflegung, Material*), *Herkunft* ihr Name.
- **Drucken** druckt die Liste, wie sie zu sehen ist – ohne Menü, Knöpfe und Filter; aufgeklappte Konten bleiben aufgeklappt. Für
  eine lange Liste *Export → PDF*, das alle Zeilen hat.
- Ein **Klick auf eine Zeile** zeigt die Buchung mit allen Zeilen, ihrer Herkunft mit dem Link zum Beleg, wer sie wann gebucht hat,
  und den Beleg; dort wird sie storniert, wenn das geht (siehe unten).

**Buchung erfassen ▾** (Rollen, die *Finanzen* bearbeiten dürfen) bietet jede Art von Buchung an einer Stelle:

| Punkt | Was passiert |
|---|---|
| Einnahme oder Ausgabe | das Formular unten auf dieser Seite – ohne Soll und Haben |
| Weitere Buchungsarten … (zuletzt, abgesetzt) | das Formular mit mehreren Zeilen, Soll und Haben (unten) – für Darlehen, Geld, das nur weitergegeben wird, und aufgeteilte Belege |
| Eingangsrechnung | *Buchungen → Eingangsrechnungen* öffnet mit dem Formular *Eingangsrechnung eintragen* ([Eingangsrechnungen](../money/organisations.md)) |
| Auslage | *Auslagen* mit *Auslage eintragen* ([Auslagen](../money/expenses.md)) |
| Anlage | *Buchungen → Anlagen* mit *Anlage erfassen* ([Anlagen](advanced.md)) |

Die Belege behalten ihre eigenen Seiten und Prüfungen (Freigaben, Auszahlungen, Abschreibung): Das Menü führt nur mit offenem
Formular dorthin. REST und MCP geben je Buchung dasselbe – `origin`, `source` (der Beleg) und die Konten jeder Seite, siehe
[API](../api/rest.md).

### Eine Einnahme oder Ausgabe

*Finanzen → Buchungen → Buchung erfassen → Einnahme oder Ausgabe* fragt, ohne Soll und Haben:

- **Einnahme oder Ausgabe?**
- **Betrag**
- **Wofür** – ein Ertragskonto bei einer Einnahme (z. B. *Spenden*), ein Aufwandskonto bei einer Ausgabe (z. B. *Verpflegung*); Konten, die
  Kasmin selbst führt (Ermäßigungen, Abschreibungen, Umlagen), stehen nicht zur Wahl
- **Kassa oder Bank** – das Geldkonto, auf das das Geld kam oder von dem es ging
- die **Kostenstelle** (nur mit Kostenstellen; leer: die Standard-Kostenstelle), **Datum**, **Text**, Belegnummer und Beleg (Foto oder PDF)

Kasmin macht daraus die zwei Zeilen. Beispiel: eine Ausgabe von 42,50 für Verpflegung aus der Kassa wird

| Konto | Soll | Haben |
|---|---|---|
| Verpflegung | 42,50 | |
| Kassa | | 42,50 |

eine Einnahme von 50,00 Spenden auf die Bank wird *Bank 50,00 Soll, Spenden 50,00 Haben*. **Zwischen eigenen Geldkonten** bucht Geld
von einem Geldkonto auf ein anderes (*Woher*, *Wohin*), z. B. 300,00 von der Bank in die Kassa – ohne Ertrag, Aufwand und Kostenstelle.
Journal, Kontoblatt und Exporte zeigen die Buchung mit Soll und Haben wie jede andere.

### Eine Buchung mit mehreren Zeilen

Für alles, was weder Einnahme noch Ausgabe ist – ein Darlehen, Geld, das der Verein nur weitergibt –, und für einen Beleg, der auf
mehrere Konten aufgeteilt wird: *Buchung erfassen → Weitere Buchungsarten …*: Datum, Text, Belegnummer und Beleg (Foto oder PDF) und beliebig viele Zeilen mit Soll und Haben – z. B. ein
Einkauf für Verpflegung und Material, bar bezahlt:

| Konto | Soll | Haben |
|---|---|---|
| Verpflegung | 30,00 | |
| Material | 12,50 | |
| Kasse | | 42,50 |

Erträge und Aufwände bekommen immer eine Kostenstelle; ohne Angabe die Standard-Kostenstelle. Die Nummern laufen über alle Jahre. Eine Buchung wird nie gelöscht, und Beträge, Datum, Text und Geldseite ändern sich nie (nur Kostenstelle und Konto einer Ertrags- oder Aufwandszeile, [mit Vermerk](chart-of-accounts.md#mehrere-buchungen-auf-einmal-ändern)): **Stornieren** bucht dieselben
Beträge auf den Gegenseiten, so bleibt alles nachvollziehbar – am Tag im Feld *Datum*, ohne Änderung der Tag der Buchung, solange ihre
Periode offen ist, sonst heute (er braucht wie jede Buchung eine offene Periode). Hier storniert werden eingegebene Buchungen,
Umbuchungen zwischen Fonds und eingegebene Eröffnungen; Buchungen aus Belegen und die Eröffnung der offenen Posten werden über die Belege
korrigiert. Ein Storno nimmt jede Zeile auf dem Konto und der Kostenstelle zurück, auf denen sie jetzt steht.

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
| eine Rechnung einer Veranstaltung, ihre Gutschrift | die Veranstaltung der Rechnung – in jeder Zeile, auch in der Forderung |
| eine Zahlung, das Umbuchen einer Zahlung (Guthaben, andere Rechnung), eine Rückzahlung | die Veranstaltung der Rechnungen, die sie bezahlt – wenn alle von einer Veranstaltung sind; eine Zahlung für zwei Veranstaltungen bekommt keine. Nur das Geld, die Forderungen und die Guthaben bekommen sie: Ein Teil einer aufgeteilten Zahlung, der auf ein anderes Konto gebucht ist (z. B. 200,00 von 500,00 als Spende), ist nicht für die Veranstaltung und bleibt ohne sie |
| eine Auslage | die Veranstaltung der Auslage – Aufwand, Auszahlung, Spende |
| eine Eingangsrechnung, ihre Zahlung, ihre Stornierung | die beim Eintragen gewählte (*Veranstaltung*, optional) |
| eine eingegebene Buchung | die, die Sie in einer Zeile mit Ertrag oder Aufwand wählen (optional) |
| eine Eröffnung, ein Abschluss, eine Umlage, eine Abschreibung, eine Anlage | keine – sie betreffen das Jahr oder eine Kostenstelle, nicht eine Veranstaltung |

In einer **eingegebenen Buchung** steht das Feld *Veranstaltung* in jeder Zeile mit Ertrag oder Aufwand und bietet nur die
Veranstaltungen der Kostenstelle an, die in der Zeile gewählt ist (die Kostenstelle einer Veranstaltung ist die ihrer Reihe, siehe
[Eine Kostenstelle je Veranstaltungsreihe](chart-of-accounts.md#eine-kostenstelle-je-veranstaltungsreihe)); ohne gewählte Kostenstelle stehen alle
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
Veranstaltung nimmt ihre Kosten aus diesen Zeilen (siehe [Startseite und Berichte](../administration/dashboard.md)), und eine Zeile für eine
Veranstaltung in einer späteren Periode ist eine Anzahlung, die Kasmin abgrenzt (siehe
[Anzahlungen für spätere Veranstaltungen](advanced.md#anzahlungen-für-spätere-veranstaltungen)).

**Grenzen:** Anlagen bekommen keine Veranstaltung, weil ein Zelt vielen Veranstaltungen dient: Ihr
Kauf kann über seine Eingangsrechnung eine nennen, ihre Abschreibung nie. Eine Zahlung für Rechnungen zweier Veranstaltungen nennt
keine. Eine Veranstaltung, die Buchungen nennen, lässt sich nicht mehr löschen (archivieren Sie sie stattdessen): Ihre Statistik und
ihre Anzahlungen brauchen sie. Dasselbe gilt, solange eine noch nicht gebuchte Eingangsrechnung oder Auslage sie nennt (vor dem Beginn
der Buchhaltung eingetragen, eine Auslage noch nicht entschieden): Sie bucht später mit der Veranstaltung.
