# Personenauswahl: das eine Feld

Die Kurzfassung steht unter [Gruppen → Personen in Formularen auswählen](../admin/groups.md#personen-in-formularen-auswählen).
Diese Seite erklärt, was das Feld zeigt, wem es wen zeigt und warum es auch mit Tausenden Personen schnell bleibt.

## 1. Wo es vorkommt

Jedes Feld der Verwaltung, das nach Personen fragt, verwendet es: zahlende Person einer Einzelrechnung, Person eines
Vorschusses, einer Auslage, einer Pauschale und einer Überzahlung, die Person einer Buchung im Journal, Teilnehmende
(hinzufügen, Platz anbieten), Mitglieder und Warteliste einer Gruppe, Erziehungsberechtigte und Kinder, die Organisation einer
Veranstaltung und die einzelnen Empfänger:innen einer Aussendung. Nur das letzte wählt mehrere Personen; dort bietet das Feld
auch die Veranstaltungen an.

## 2. Was es zeigt

```text
 Feld geöffnet, nichts getippt                     Eingabe „ma"
 ┌──────────────────────────────────────┐          ┌──────────────────────────────────────────┐
 │ VERANSTALTUNGEN (nur Mehrfachauswahl)│          │ Veranstaltung: Sommerlager 2027 · 48 Tn. │
 │  Sommerlager 2027 · 48 Teilnehmende ▸│          │ Ben _Ma_ier · Vorstand, Betreuer:innen   │
 │ Vorstand                alle 7 wählen│          │ _Ma_ra Ash                               │
 │  ✓ Ben Maier                         │          └──────────────────────────────────────────┘
 │    Ann Zed                           │            jede Person einmal, Gruppen grau,
 │ Betreuer:innen         alle 12 wählen│            die Fundstelle unterstrichen
 │  ✓ Ben Maier   (in beiden Gruppen)   │
 │ Ohne Gruppe                          │
 │    Dan Moor … weitere 100 anzeigen … │
 └──────────────────────────────────────┘
```

- **Überschriften sind die Gruppen von Hand** (Art *von Hand*, keiner Veranstaltung zugeordnet), nach Namen sortiert.
  Regelgruppen und Gruppen einer Veranstaltung sind keine Überschriften: Regelgruppen können groß sein und überschneiden sich
  mit allem; Gruppen einer Veranstaltung erscheinen unter der Veranstaltung.
- **Innerhalb einer Gruppe** sind die Personen nach Nachname, dann Vorname sortiert. Eine Person in mehreren Gruppen steht in
  jeder; gewählt ist sie überall angehakt. *Ohne Gruppe* enthält alle ohne Gruppe von Hand.
- **Je Gruppe 20 Personen**, dann fügt *weitere N anzeigen …* jeweils bis zu 100 hinzu.
- **Die Suche** sucht jedes Wort in Vorname, Nachname oder E-Mail-Adresse (alle Wörter müssen passen: „ann mai“ findet Anna
  Maier, nicht jede Anna). Höchstens 30 Personen; bei mehr Treffern steht „bitte genauer suchen“.
- **Veranstaltungen** (nur bei Mehrfachauswahl): zuerst laufende, dann kommende, dann die in den letzten 12 Monaten beendeten
  (neueste zuerst), höchstens 30. Die Suche findet auch ältere („Veranstaltung: …“). Die Zahl zählt Teilnehmende mit den
  Status angemeldet, bestätigt und teilgenommen. Der Pfeil zeigt die vorkommenden Status (mit Anzahl, auch Warteliste oder
  storniert) und die Gruppen der Veranstaltung.

## 3. Eine feste Liste – und die dynamischen Felder einer Aussendung

Ein Klick auf eine Gruppe, eine Veranstaltung, einen Status oder eine Gruppe einer Veranstaltung übernimmt die Personen, die
**in diesem Moment** dabei sind, einzeln. Wer später in die Gruppe kommt, kommt nicht dazu; jede übernommene Person lässt sich
wieder einzeln entfernen.

Das Aussendungsformular behält seine dynamischen Felder: *Gruppen*, *Veranstaltung* und *Status* (mit ODER/UND) ermitteln die
Empfänger:innen erst beim Vorbereiten und Senden ([Aussendungen](mailings.md)). Das Feld *Einzelne Personen* fügt Personen
zusätzlich hinzu:

| Weg | Wann die Empfänger:innen feststehen | Beispiel |
|---|---|---|
| *Gruppen* / *Veranstaltung* / *Status* | beim Vorbereiten und Senden | eine Anmeldung von morgen bekommt die Aussendung noch |
| *Einzelne Personen* (auch per Klick auf Gruppe oder Veranstaltung darin) | beim Klick | die 48 Teilnehmenden von heute, niemand, der später dazukommt |

## 4. Rechte: keine Namen und keine Zahlen darüber hinaus

- Eine Rolle mit *Personen: ansehen* sieht alle. Felder anderer Bereiche zeigen alle auch einer Rolle mit vollem Zugriff auf
  diesen Bereich: die Finanzfelder (Rechnungen, Vorschüsse, Auslagen, Überzahlungen, Journal) mit *Finanzen*, die
  Organisation einer Veranstaltung mit *Veranstaltungen*, die Empfänger:innen einer Aussendung mit *Aussendungen* – wie vor
  diesem Feld.
- Jede andere Rolle sieht die Personen ihrer eigenen Veranstaltungen (dieselbe Regel wie die Personenliste) und sich selbst.
- Pauschalen: Wer keine Personen sehen darf, wählt nur aus dem Team der Veranstaltung.
- Gruppen und Veranstaltungen zählen nur die Personen, die die Rolle sehen darf. Eine Gruppe ohne solche Personen fehlt ganz
  – schon ihr Name würde etwas verraten. Veranstaltungen sind nur die, die die Rolle sehen darf (wie in der Liste der
  Veranstaltungen).
- Anonymisierte Personen werden nie angeboten.
- Der Browser schickt nur Nummern. Beim Speichern wird jede Nummer nochmals nach denselben Regeln geprüft; eine gefälschte
  wird mit „Die Auswahl enthält Personen, die Sie hier nicht wählen dürfen“ abgelehnt.

## 5. Sichere Anzeige

Namen, Gruppen und Titel von Veranstaltungen werden immer als Text gezeigt (Alpine `x-text`), nie als HTML. Der
unterstrichene Teil eines Treffers kommt vom Server als eigenes Textstück mit einer Markierung; der Browser unterstreicht es
nur. Eine Person namens `<b>Jürgen</b>` erscheint genau so.

## 6. Schnell auch bei vielen Personen

Ein einfaches Webhosting erlaubt 30 Sekunden und 128 MB je Anfrage; das Feld braucht weit weniger, egal wie viele Gruppen:

| Anfrage | Abfragen | Was geladen wird |
|---|---|---|
| öffnen (ohne Suche) | 4 + 2 für Veranstaltungen | Nummern der Personen alphabetisch; die Gruppen von Hand; die heutigen Mitgliedschaften (zwei Zahlen je Zeile); Namen nur der gezeigten Personen (höchstens 20 je Gruppe); Veranstaltungen mit der Zahl der Teilnehmenden in einer Abfrage |
| weitere N anzeigen | 4 | wie oben, Namen nur der nächsten 100 |
| Suche | 3 + 1 für Veranstaltungen | höchstens 31 Personen mit ihren Gruppen und ihrer E-Mail-Adresse, je in einer Abfrage |
| ganze Gruppe / Veranstaltung | 3–4 | Nummern, dann die Namen dieser Personen |

Beispiel: 3.000 Personen in 25 Gruppen laden 3.000 Nummern und etwa 4.500 Zahlenpaare (einige hundert Kilobyte) und die Namen
von höchstens 500 Personen. Nichts wird je Gruppe, Person oder Veranstaltung geladen; ein Test sichert, dass die Zahl der
Abfragen nicht mit der Zahl der Gruppen und Personen wächst.

## 7. Tastatur, Screenreader, Handy

- Das Suchfeld ist ein Kombinationsfeld mit einem Bereich aus Knöpfen. Pfeil nach unten öffnet den Bereich und springt zum
  ersten Eintrag; Pfeil nach oben und unten bewegen sich darin, Pfeil nach oben am ersten Eintrag führt zurück ins Feld;
  Enter oder Leertaste wählt; Escape schließt und führt zurück ins Feld.
- Gewählte Personen stehen über dem Feld, jede mit einem Knopf *Entfernen: Name*. Personen in der Liste sagen, ob sie gewählt
  sind (`aria-pressed`). Hinzugefügt, entfernt und die Zahl der Treffer werden angesagt (`aria-live`).
- Jeder Eintrag ist mindestens 44 Pixel hoch; der Bereich scrollt innerhalb von 60 % der Bildschirmhöhe.
