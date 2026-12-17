# Dashboard, Suche und Statistik

## Navigation

Die Verwaltung hat fünf **Bereiche**, oben neben dem Logo: **Personen**, **Veranstaltungen**, **Kommunikation**,
**Finanzen** und **Administration**. Die Navigation links zeigt nur die Seiten des geöffneten Bereichs:

| Bereich | Seiten |
|---|---|
| Personen | Personen, Gruppen, Mitgliedsarten, Stammdatenfelder; *Pflege:* Doppelte Einträge, Personen importieren, Importe |
| Veranstaltungen | Veranstaltungen, Veranstaltungsreihen, Neue Saison, Listen, Kalender und Website, Statistik; *Formulare:* Formulare, Öffentliche Formulare, Einsendungen; *Automatisierungen:* Automatisierungen, Läufe und Freigaben; *Vorlagen:* Veranstaltungsvorlagen |
| Kommunikation | Aussendungen, Mailvorlagen, Mailprotokoll, Zu drucken, Unzustellbare Adressen, Einwilligungen und Abmeldungen, Newsletter |
| Finanzen | Übersicht, Kontenplan, Budget, Buchungen, Rechnungen, Zahlungen (Reiter *Eingänge*, *Ausgänge*), Auslagen & Vorschüsse, Berichte, Perioden, Einstellungen ([das Menü der Finanzen](accounting.md#menu)). Mit *Buchhaltung verwenden* aus nur Rechnungen, Zahlungen und Einstellungen (siehe [Buchhaltung](accounting.md#buchhaltung-verwenden--oder-nur-rechnungen)) |
| Administration | Globale Einstellungen, Organisation, Rollen, E-Mail-Versand, Löschung und Aufbewahrung, Audit-Protokoll, API-Tokens, Webhooks; *System:* Systemstatus, Datensicherungen, Aktualisierung |

Das **Logo** oben links öffnet die Startseite (das Dashboard); unter den Bereichen hat es keinen eigenen Eintrag, damit die Leiste auf
jeden Bildschirm passt. Einen Bereich sehen nur Personen, die mindestens eine seiner Seiten öffnen
dürfen – *Administration* nur, wer für eine ihrer Seiten ein Recht hat; die globalen Einstellungen, die Systemseiten, Datensicherungen und
die Aktualisierung nur Administratorinnen und Administratoren. *Meine Benachrichtigungen* ist im Benutzermenü oben rechts. Auf dem Telefon
stehen die Bereiche oben im Menü, mit **Dashboard** als erstem Eintrag; am Computer steht dieselbe Liste links auf dem Dashboard.

Die Leiste oben passt sich der Breite des Fensters an und lässt sich nie seitlich scrollen:

```
ab 1440 px        [Logo]  Personen  Veranstaltungen  Kommunikation  Finanzen  Administration   [Suchen …   ]  Glocke  Person
1024–1439 px      [Logo]  Personen  Veranstaltungen  Kommunikation  Finanzen  Administration             (Q)  Glocke  Person
unter 1024 px     (Menü)  [Suchen …]  Glocke  Person        – die Bereiche stehen im Menü
```

Zwischen 1024 und 1279 px zeigen die Bereiche ihre Namen ohne Symbole. `(Q)` ist die Such-Schaltfläche: ein Klick, `Strg+K`
(Mac: `⌘K`) oder die Tabulatortaste öffnet das Suchfeld über der Leiste; ein Klick daneben schließt es wieder. Die Navigation links ist
kompakt, damit ein Bereich mit üblich vielen Seiten auf einen Laptop-Bildschirm (1366 × 768) ohne Bildlaufleiste passt; nur ein langer
Bereich wie *Finanzen* scrollt auf kleinen Bildschirmen.

## Dashboard

Die Startseite der Verwaltung zeigt:

- **Einen Block pro Veranstaltungsreihe** mit ihrer nächsten Veranstaltung (oder der letzten, wenn keine bevorsteht): Tage bis zum Beginn,
  Anmeldungen, Warteliste, freie Plätze vor der Warteliste, freie Reserveplätze, Plätze pro Rolle ausgeschrieben (*Kind: 19 von
  20 Plätzen, 26 auf der Warteliste*), die letzten drei Anmeldungen (*Noch keine Anmeldung.*, solange es keine gibt) und – für
  Finanzrollen – Rechnungen bezahlt / offen / überfällig mit Summen. Titel und Zahl der Anmeldungen öffnen die
  [Anmeldungen der Veranstaltung](events.md#die-seiten-einer-veranstaltung).
- **Heute zu tun**: zuerst die **Warnungen** der Veranstaltungen – *Bus überbucht: Ferienlager 2027 – 2 zu viel*,
  *Anmeldeschluss in 3 Tagen: Ferienlager 2027* (innerhalb von 7 Tagen) –, dann nur die Aufgaben mit einer Zahl über 0: wartende
  Freigaben, Anmeldeanfragen zu bestätigen, *Einsendungen zu prüfen*, *Mögliche doppelte Einträge*, *Unzustellbare Adressen*,
  Löschanfragen, *Mailprotokoll: unzustellbar (30 Tage)* und *Zahlungen zuordnen*. Alles andere fasst *Sonst ist alles erledigt.*
  zusammen; gibt es nichts zu tun, sagt die Kachel *Alles erledigt – nichts wartet.* Jede Zeile führt zur Liste und heißt wie ihr
  Menüpunkt; *Mailprotokoll: unzustellbar (30 Tage)* öffnet das Mailprotokoll schon mit dem Filter *Unzustellbar (30 Tage)*.
- **Finanzen** (Finanzrollen): offene und überfällige Rechnungen, Zahlungen zuordnen, letzter Bankimport.
- **Formulare für Veranstaltungen** der nächsten Veranstaltungen: bestätigt / fehlen – nur Zahlen, kein Inhalt; entfällt,
  solange kein Formular für Veranstaltungen abgefragt wird.
- **Nächste Automatisierungen** in den kommenden 14 Tagen und fehlgeschlagene Läufe.

## Globale Suche

`Strg+K` (Mac: `⌘K`) oder das Suchfeld oben findet Personen (auch nach E-Mail-Adresse), Veranstaltungen und
Rechnungen (nach Nummer, Zahlungsreferenz oder zahlungspflichtiger Person). Auf Bildschirmen schmaler als 1440 px ist das Feld eine
Lupen-Schaltfläche neben der Glocke (siehe [Navigation](#navigation)).

## Als Erziehungsberechtigte anzeigen

Auf der Seite einer Person können Administratorinnen und Administratoren (nur diese Rolle, weil Sicherheitsblätter sichtbar sind) **Als
Erziehungsberechtigte anzeigen** verwenden. Das öffnet das Portal genau so, wie diese Person es sieht – nur zum Lesen; in der Vorschau
kann nichts geändert werden. Ein Balken zeigt die Vorschau an und beendet sie. Beginn und Ende stehen im Audit-Protokoll.

## Statistik

*Veranstaltungen → Statistik*, pro Veranstaltung und Rolle:

- **Altersverteilung** zu Beginn der Veranstaltung (oder zum Stichtag der Veranstaltung).
- **Altersgruppen für Aktivitäten**: teilt die Teilnehmenden in 2–5 etwa gleich große Gruppen, die Jüngsten zuerst,
  mit Altersspanne, Geburtsdaten und den Namen (Kinder, die am selben Tag geboren sind, bleiben zusammen). **Export** neben der
  Anzahl der Gruppen öffnet ein Menü: Felder je Person ankreuzen (Gruppe, Vorname, Nachname, Alter bei Beginn,
  Geburtsdatum, Geschlecht, Rolle) und Excel, CSV oder PDF wählen. Dafür braucht es das Recht, Personen zu sehen, und der Export wird protokolliert;
  vertrauliche Daten wie Gesundheitsangaben lassen sich hier nicht exportieren.
- **Kosten und Einnahmen** (Finanzrollen): verrechnete Beträge, davon noch offen, gewährte Ermäßigungen, die **für die Veranstaltung
  gebuchten Kosten** je Aufwandskonto, das Ergebnis und die Kosten pro teilnehmender Person. Es zählen nur gültige Rechnungen: eine
  stornierte oder korrigierte nicht mehr und ihre Gutschrift nicht ein zweites Mal. Siehe *Kosten einer Veranstaltung* unten.
- **Ermäßigungen** (Finanzrollen): Geschwisterermäßigungen nach Stufe des Kindes und Rollen-Ermäßigungen, mit Summen.
- **Teilnehmende pro Veranstaltung** jeder Reihe: wiederkehrende und neue Teilnehmende. *Wiederkehrend* heißt: war schon bei einer
  früheren Veranstaltung derselben Reihe dabei, egal in welchem Jahr – nicht nur im Vorjahr. Das Fragezeichen neben dem Wort zeigt
  das, wenn die Maus darüber steht (am Telefon: antippen).

### Kosten einer Veranstaltung

Seit 0.33 kommen die Kosten **aus der Buchhaltung**: jede Zeile einer Buchung auf einem **Aufwandskonto**, die die Veranstaltung nennt
(siehe [Buchhaltung → Die Veranstaltung einer Buchung](accounting.md#die-veranstaltung-einer-buchung)). Eine Kostenliste auf der Seite
der Veranstaltung gibt es nicht mehr (**BREAKING:** sie, ihre REST-Endpunkte und MCP-Werkzeuge sind weg, mit dem, was dort eingetragen
war). Was Kosten sind, buchen Sie einmal:

| Gebucht als | Zählt für die Veranstaltung |
|---|---|
| eine Auslage oder eine Pauschale der Veranstaltung | ihr Aufwand, am Tag der Freigabe |
| eine Eingangsrechnung mit der Veranstaltung | ihr Aufwand; eine Stornierung des Rests nimmt ihn zurück |
| eine eingegebene Buchung mit der Veranstaltung in einer Aufwandszeile | diese Zeile (eine mit der Veranstaltung gebuchte Rückzahlung nimmt sie zurück) |
| eine Anzahlung für die Veranstaltung in einer früheren Periode | **sobald Kasmin sie** in die Periode der Veranstaltung **umbucht**; bis dahin nennt die Statistik sie unter der Tabelle (*… im Voraus bezahlt und abgegrenzt*) |
| die Umlage der Verwaltung beim Abschluss | **nein** – sie geht an Kostenstellen, nicht an Veranstaltungen |

Beispiel (ein Test von Kasmin): *Ferienlager 2029*, 20 Teilnehmende. Die Anzahlung von 1.000,00 für die Unterkunft wurde 2027 bezahlt
und am 1. Jänner 2029 nach 2029 umgebucht; im Juli wurden ein Beleg für Verpflegung über 1.840,00 und Kilometergeld über 96,60
(Pauschale) gebucht; die Rechnungen ergeben 8.400,00.

```text
 Kosten und Einnahmen – Ferienlager 2029
   Verrechnet                             8.400,00
   Kosten (für die Veranstaltung gebucht) 2.936,60
     – Unterkunft                         1.000,00   ◄── die Anzahlung von 2027, umgebucht am 01.01.2029
     – Verpflegung                        1.840,00
     – Fahrtkosten                           96,60
   Ergebnis                               5.463,40
   Kosten pro teilnehmender Person (20)     146,83
```

**Warum:** Die Zahlen werden einmal gebucht und stimmen mit der Erfolgsrechnung überein; mehrere Veranstaltungen einer Reihe im selben
Jahr unterscheidet die Veranstaltung ihrer Zeilen, nicht ihre Kostenstelle. **Grenzen:** nur, solange die Buchhaltung verwendet wird –
ohne sie zeigt der Abschnitt die Einnahmen und sagt, dass die Kosten aus den Buchungen kommen; Kosten, die ohne Veranstaltung gebucht
sind (z. B. eine eingegebene Buchung nur auf der Kostenstelle), zählen für keine Veranstaltung; der Anteil an den Kosten der Verwaltung
steht nur im Bericht der Kostenstellen. Die Einnahmen kommen weiter aus den Rechnungen der Veranstaltung (wie bisher), nicht aus den
Buchungen.
