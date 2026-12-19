# Veranstaltungen, Anmeldung und Warteliste

Fragen bei der Anmeldung, öffentliche Formulare und Gäste: [Anmeldung](registration.md). Listen: [Listen](lists.md).

Vorlagen, Termine und öffentliche Seiten: [Veranstaltungen planen](event-planning.md). Wiederkehrende Termine, die
veranstaltende Person, Kalender-Feeds und die Terminliste für die Website: [Wiederkehrende Termine, Kalender und veranstaltende
Personen](calendar.md).

## Veranstaltungsreihen und Veranstaltungen

Veranstaltungen derselben Art bilden eine **Reihe** (z. B. die Reihe der Ferienlager, die Reihe der Ehemaligentreffen). Solange die
Buchhaltung und Kostenstellen verwendet werden, bucht eine Reihe auf eine **Kostenstelle** (Feld *Kostenstelle* der Reihe; eine neue
Reihe schlägt eine neue Kostenstelle mit ihrem Namen vor) – jede Veranstaltung der Reihe bucht darauf, eine Veranstaltung hat keine
eigene; siehe [Buchhaltung → Eine Kostenstelle je Veranstaltungsreihe](accounting.md#eine-kostenstelle-je-veranstaltungsreihe). Eine
Veranstaltung, die Buchungen, Auslagen oder Eingangsrechnungen nennen, lässt sich nicht löschen – archivieren Sie sie. Eine Veranstaltung
hat Termine, Ort, Treffpunkt, einen Status (Entwurf → Angekündigt → Anmeldung offen → Anmeldung geschlossen → Läuft → Beendet
→ Archiviert) und eine oder mehrere **Rollen für Teilnehmende** mit freien Namen – z. B. Kind, Nachwuchs-Betreuung, Team, Gast oder
Visionssuchende und Unterstützende; ihre Arten, Vorlagen und was davon abhängt: [Teilnehmerrollen](participant-roles.md). Pro Rolle:

- **Plätze** (leer = unbegrenzt) und **Reserveplätze**
- **Mindestalter und Höchstalter** – berechnet zum Beginn der Veranstaltung oder zu einem anderen Stichtag
- **Anmeldung durch**: Erziehungsberechtigte, die Person selbst oder nur das Team (solange *Kinder und Erziehungsberechtigte
  verwenden* aus ist: die Person selbst oder nur das Team)

Anmeldungen sind standardmäßig **sofort verbindlich**. Schalten Sie das aus, dann sind Anmeldungen Anfragen, die das Team
bestätigt.

### Die Seiten einer Veranstaltung

Jede Veranstaltung hat oben vier Reiter: **Anmeldungen** · **Bearbeiten** · **Zeitplan** · **Gruppen, Zimmer, Dienste** (und
*Wiederkehrende Termine* bei einem Termin einer Wiederholung). Die Veranstaltungsliste öffnet die Anmeldungen mit
**Anmeldungen** in jeder Zeile; das Dashboard verlinkt sie ebenfalls.

- **Anmeldungen**: die Liste der Anmeldungen (Person anmelden, Platz anbieten, Status ändern, Bus, Antworten) und die
  Warteliste in ihrer Reihenfolge – nicht mehr ganz unten im Formular.
- **Bearbeiten**: das Formular in Reitern – *Allgemein*, *Rollen & Plätze*, *Preise & Raten*. Unter
  *Allgemein* ist der Abschnitt **Weitere Angaben** (Adresse, Karte, Rückkehr, Kontakt, Fristen, Erinnerungen, Sicherheitsblatt)
  eingeklappt; eine gespeicherte Rolle ist mit ihrer Zusammenfassung eingeklappt (*Kind · 20 Plätze · 8–13 J. · 420,00 €*) und
  öffnet sich per Klick. Ein Feld mit Fehler öffnet seinen Reiter.
- *Veranstaltung absagen*, *Findet doch statt* und *Löschen* stehen rechts oben unter **Weitere Aktionen**, nicht als rote
  Knöpfe.
- Ein Formular, das noch nicht gespeichert ist, bleibt als **Entwurf in diesem Browser**: Nach einer abgelaufenen Sitzung oder
  einem geschlossenen Tab bietet die Seite *Wiederherstellen* oder *Verwerfen* an
  ([Details](../operations/admin-forms.md#entwürfe-im-browser)). Ebenso bei Aussendungen.

### Eine Veranstaltung absagen

*Veranstaltung absagen* (unter *Weitere Aktionen*) auf der Seite einer Veranstaltung setzt den Status *Abgesagt* und schickt den Angemeldeten (auch auf
der Warteliste oder mit offenem Angebot) die Nachricht *Absage der Veranstaltung*. Der Dialog nennt die Folgen mit den echten
Zahlen – z. B. den Knopf *Ja, Veranstaltung absagen und 38 E-Mails verschicken* – und wird erst aktiv, wenn das Wort
**absagen** eingetippt ist. Einzelheiten, Anzahlungen und API: [Kalender → Eine Veranstaltung absagen](calendar.md#eine-veranstaltung-absagen).

## Anreise mit dem Bus

In der Veranstaltung unter *Anreise mit dem Bus*: Schalten Sie **Für diese Veranstaltung ist ein Bus gebucht** ein und tragen Sie die **Sitzplätze** ein (ohne Fahrerin oder Fahrer).

- **Alle fahren mit dem Bus**, solange nichts anderes eingestellt ist: Wer teilnimmt (angemeldet, bestätigt), braucht einen Sitzplatz. Personen auf der
  Warteliste und stornierte Anmeldungen zählen nicht.
- Die Teilnehmenden der Veranstaltung und das Dashboard zeigen, wie voll der Bus ist, z. B. *Bus: 48 von 50 Plätzen belegt, 2 frei. Mit dem Auto: 6.* Sind
  mehr Personen im Bus, als er Plätze hat, wird die Zeile rot (**überbucht**). Sie nennt, wie viele zu viel sind und wie viele Erwachsene
  noch im Bus sitzen. Administration, Vorstand und die Leitung der Veranstaltung sehen das.
- **Erwachsene** – ist der Bus zu klein, stellen Sie Erwachsene auf **Fährt mit dem Auto**: im Menü einer Zeile, oder Sie haken mehrere Zeilen an und wählen
  *Anreise mit dem Auto* unter *Aktionen für … Anmeldungen*. Die Zahl im Bus sinkt sofort.
- **Kinder** – ein Kind fährt normalerweise mit dem Bus. Bringen es die Erziehungsberechtigten selbst, z. B. weil das Ferienlager auf dem Weg in ihren
  Urlaub liegt, stellen Sie das Kind auf dieselbe Weise auf *Fährt mit dem Auto*. Die Spalte *Anreise* zeigt dann *Auto (wird gebracht)*, und der Platz ist frei.
- *Fährt mit dem Bus* setzt jemanden wieder in den Bus.
- **Listen** (*Veranstaltungen → Listen*): Die *Busliste* enthält genau die Personen im Bus, mit Kästchen zum Abhaken für Hin- und
  Rückfahrt. *Anreise mit dem Auto* führt alle anderen an: Erwachsene mit ihrer Telefonnummer, Kinder mit der erziehungsberechtigten Person, die sie bringt, und
  deren Telefonnummer. So weiß das Team am Treffpunkt, wer nicht fehlt, und im Ferienlager, wer noch ankommt.
- Die API liefert und nimmt `travel` (`bus` oder `car`) bei einer Teilnahme.

Ist kein Bus gebucht, wird nichts davon angezeigt.

## Pauschalen

Der Reiter **Pauschalen** einer Veranstaltung enthält ihre Pauschalen – z. B. Kilometergeld je km, eine zusätzliche Nacht,
Verpflegung je Tag – mit dem Aufwandskonto und der Kostenstelle, auf die sie gebucht werden. Wer die Veranstaltung bearbeiten
darf und die Finanz-Rollen weisen einer Person eine Pauschale mit einer Menge zu; daraus entsteht eine Auslage, die wie jede
andere ausbezahlt wird. Die Liste lässt sich von der letzten Veranstaltung derselben Reihe übernehmen, und eine kopierte
Veranstaltung bringt sie mit. Siehe [Auslagen](expenses.md#4-pauschalen-einer-veranstaltung).

## Gruppen, Zimmer und Dienste

In der Veranstaltung teilt **Gruppen, Zimmer, Dienste** (Reiter oben) die Teilnehmenden ein – so oft wie nötig: z. B. eine Einteilung
*Gruppen* mit fünf Gruppen, eine Einteilung *Zimmer* mit den Zimmern des Hauses, eine Einteilung *Küchendienst* mit einer Schicht pro Tag.

1. **Neue Einteilung**: Wählen Sie die Art, einen Namen, wie viele Gruppen oder Zimmer und auf Wunsch die Plätze in jeder (bei Zimmern: die Betten). Wählen Sie,
   wer eingeteilt wird (vorbelegt: bei Gruppen die Rollen der Arten Teilnahme und Betreuung, bei Zimmern und Diensten Teilnahme)
   und worauf der Vorschlag achtet:
   - *Alter mischen* und *Geschlechter mischen* – für Gruppen und Dienste: Jede Gruppe bekommt jüngere und ältere Kinder und etwa denselben Anteil
     jedes Geschlechts.
   - *Geschlechter trennen* – für Zimmer: Niemand teilt ein Zimmer mit einem anderen Geschlecht. In einem Zimmer sind ähnliche Altersstufen zusammen.
   - *Geschwister* getrennt (üblich bei Gruppen), zusammen (üblich bei Zimmern) oder wie es kommt. Geschwister sind alle aus derselben
     [Familie](families.md), also Kinder derselben erziehungsberechtigten Person. Solange *Kinder und Erziehungsberechtigte verwenden* aus ist,
     wird diese Option nicht angeboten.
   - Nachwuchs-Betreuung und Teammitglieder werden zuerst verteilt: eine Person in jede Gruppe, bevor eine zweite dazukommt.
2. **Vorschlag für alle ohne Platz** füllt die Gruppen. Die Größen bleiben gleich, und die Plätze eines Zimmers werden nie überschritten. Wer
   nicht hineinpasst, bleibt unter *Noch nicht eingeteilt*.
3. **Von Hand ändern**: Jede Person hat eine Auswahl, mit der sie in eine andere Gruppe oder ein anderes Zimmer wechselt. Direkt im Kasten einer Gruppe
   können Sie sie umbenennen, eine Notiz ergänzen (z. B. wer sie leitet) oder ihre Plätze ändern. *Eine mehr* fügt eine Gruppe hinzu; eine leere kann entfernt werden.
4. Späte Anmeldungen erscheinen unter *Noch nicht eingeteilt*; der Vorschlag teilt nur sie ein und **verschiebt nie Personen, die schon einen Platz haben**.
   *Neu beginnen* nimmt alle heraus und schlägt neu vor. Wer storniert, fällt von selbst heraus.
5. Gelbe Hinweise zeigen, was zu prüfen ist: Personen ohne Platz, ein Zimmer mit mehr Personen als Plätzen, ein gemischtes Zimmer, Geschwister zusammen, wo
   sie getrennt sein sollten.
6. **Listen drucken** (oder *Veranstaltungen → Listen → Gruppen, Zimmer, Dienste*): jede Einteilung mit ihren Gruppen und Personen als PDF, XLSX oder CSV.

Der Vorschlag verwendet das Geschlecht und das Geburtsdatum der Person; Personen ohne Angabe zum Geschlecht werden eingeteilt, ohne darauf zu achten.
Die Leitung der Veranstaltung kann einteilen; andere Rollen mit Zugriff auf die Veranstaltung sehen das Ergebnis.

## Warteliste

Sind die buchbaren Plätze einer Rolle vergeben, kommen weitere Anmeldungen auf die **Warteliste**, gereiht nach
Anmeldedatum. Erziehungsberechtigte sehen im Portal den Platz und die Länge der Liste („Platz 3 von 9 auf der Warteliste“).
Storniert jemand, rücken alle dahinter nach.

**Wer wartet, kommt zuerst.** Solange jemand auf eine Rolle wartet, kommt jede neue Anmeldung dahinter, auch wenn Plätze frei sind:
Die freien Plätze gehen als Angebot an die Wartenden. Nur das Team vergibt einen freien Platz sofort (*Person anmelden*, REST,
MCP); das Formular nennt dabei, wie viele Personen schon warten. Die öffentliche Seite, das Portal, öffentliche Formulare, die
Terminliste und die API zeigen überall dasselbe: *Neue Anmeldungen kommen auf die Warteliste*.

```
 20 Plätze, 20 angemeldet, Kim und Lou warten
   Ada storniert ──► 1 Platz frei ──► Angebot an Kim
   Max meldet sich jetzt an ──► Platz 2 auf der Warteliste (hinter Lou), nicht der freie Platz
   Kim sagt ab ──► Angebot an Lou, danach an Max
```

**Neue Anmeldungen kommen auf die Warteliste** (Häkchen der Rolle, aus): Niemand bekommt direkt einen Platz, auch wenn Plätze frei
sind. Das Team vergibt die Plätze – z. B. zuerst an die Personen vom letzten Jahr, dann an die Warteliste. Das geht auch bei einer
Rolle ohne Platzgrenze.

- **Reihung**: pro Rolle, Kriterien nacheinander – Vorrang, zuletzt dabei, Anzahl bisheriger Veranstaltungen. Zuletzt entscheidet
  immer das Anmeldedatum. Das Portal zeigt die Regel, aber nie die Gründe anderer.
- **Vorrang** (Geschwister nimmt teil, soziale Gründe, anderer Grund) setzt das Team; ein Geschwisterkind, das teilnimmt, zählt automatisch (jemand
  aus derselben Familie, nicht, wenn es sich selbst angemeldet hat; nicht, solange *Kinder und Erziehungsberechtigte verwenden* aus ist). Vorrang und Notizen sind intern.
- *Veranstaltungen → Warteliste* zeigt die Reihung mit ihrem Grund und offene Angebote mit ihren Fristen. Das Team kann einen Platz anbieten (außer der Reihe
  nur mit Begründung), einen Reserveplatz vergeben, Vorrang setzen oder jemanden mit Begründung **überspringen**: Der Platz auf der Liste bleibt, aber es gibt keine
  Angebote, bis das zurückgenommen wird.
- Freie Plätze werden auch angeboten, nachdem die Anmeldung geschlossen wurde.

**Reserveplätze** vergibt das System nicht: Die Warteliste beginnt früher (buchbare Plätze = Plätze −
Reserveplätze). Nur das Team vergibt einen Reserveplatz an jemanden auf der Warteliste, mit einem internen Grund
(z. B. besondere Bedürfnisse). Die Reihung der anderen ändert sich dadurch nicht, und das Portal zeigt keine Reserveplätze.

Freie Reserveplätze können dort für die Warteliste **freigegeben** werden, mit Begründung. Mit *Reserveplätze: erinnern am* bekommen alle Administratorinnen
und Administratoren an diesem Tag eine Mail, wenn noch Reserveplätze frei sind; *An diesem Tag automatisch freigeben* ist standardmäßig aus.

## Plätze anbieten

Ein Platz lässt sich jemandem bis zu einem Tag **anbieten**: der nächsten Person auf der Warteliste oder außer der Reihe mit einem
Grund. Die Erziehungsberechtigten (oder die Person selbst) bekommen eine Mail und nehmen im Portal an oder sagen ab; bis dahin ist
der Platz vergeben. Nach dem Tag endet das Angebot, und der Platz ist wieder frei.

- **Eine Person:** *Anmeldungen → Platz anbieten* oder *Platz anbieten* im Menü einer Zeile der Warteliste.
- **Mehrere Personen:** in *Personen* (oder bei den Anmeldungen einer Veranstaltung) auswählen, dann *Aktionen für … Personen → Platz
  anbieten*: Veranstaltung, Rolle, letzten Tag und Grund wählen. Bevor etwas gesendet wird, zeigt der Dialog, **wer ein Angebot
  bekommt, wer übersprungen wird und warum, und wie viele Plätze frei sind**. Niemand bekommt zwei Angebote: Übersprungen wird, wer
  schon angemeldet ist, ein offenes Angebot hat, abgesagt oder storniert hat oder wessen Alter nicht zur Rolle passt.
- **Nie mehr Angebote als freie Plätze** – außer Sie setzen das Häkchen, dass es mehr sein dürfen. Nehmen alle an, sind mehr
  Personen angemeldet, als es Plätze gibt.
- Danach sagt Kasmin, wie viele Plätze angeboten wurden, wer übersprungen wurde und wer keine E-Mail-Adresse hat: Diese Personen
  informieren Sie bitte selbst.
- Plätze lassen sich für angekündigte, offene, geschlossene und laufende Veranstaltungen anbieten, nicht für Entwürfe.

Beispiel: die Nachwuchs-Betreuung für das Ferienlager ab 1. August 2027 auswählen.

```
 Personen ─► Filter: Alter am 01.08.2027 von 14 bis 15 · Teilnahmen: Reihe Ferienlager, als Teilnahme, mindestens 2
          ─► Spalte „Teilnahmen“ einblenden, danach sortieren ─► der Vorstand wählt 5 von 9 Personen
          ─► Aktionen für 5 Personen ─► Platz anbieten: Ferienlager 2027, Nachwuchs-Betreuung, bis 15.01.2027, „Vorstand 12.12.“
             4 Plätze sind frei.  5 Personen bekommen ein Angebot: …   → eine abwählen, oder Häkchen „5 Angebote, obwohl nur 4 …“
```

## Portal für Erziehungsberechtigte

> Schritt für Schritt für Erziehungsberechtigte: [Portal → Anmeldungen](../portal/registrations.md) und [Kinder](../portal/children.md).

Erziehungsberechtigte registrieren sich mit dem öffentlichen Formular *Registrierung (Familienkonto)* – solange es
eingeschaltet ist ([Anmeldung](registration.md#öffentliche-formulare)) – und sind nach der Bestätigung ihrer Adresse
angemeldet. Im Portal
legen sie Kinder an, sehen die offenen Veranstaltungen, die zum Alter des Kindes passen, melden an (oder setzen das Kind auf die Warteliste) und stornieren.
Ein Kind, das im Portal angelegt wird, bekommt die Adresse der erziehungsberechtigten Person, die es anlegt, und diese Person – seine
einzige – zahlt für es; die Adresse lässt sich auf der Seite des Kindes ändern, die erziehungsberechtigte Person nur durch die
Verwaltung (siehe [Kinder und ihre erziehungsberechtigte Person](families.md)). Solange *Kinder und Erziehungsberechtigte
verwenden* aus ist, hat das Portal keine Kinder: Alle melden sich selbst an.

## Beispiel: die Generalversammlung

Die Generalversammlung eines Vereins ist eine **normale Veranstaltung** – ein eigenes Modul dafür hat Kasmin nicht:

1. **Reihe mit Vorlage** (einmal): eine [Veranstaltungsreihe](#veranstaltungsreihen-und-veranstaltungen) *Generalversammlung*
   und darin eine [Vorlage](event-planning.md#vorlagen-und-kopien) mit einer Rolle für die Mitglieder (z. B. *Mitglied*, Art
   *Teilnahme*, meldet sich selbst an, Preis 0) und einem Anmeldeformular mit der Frage **„Ich bevollmächtige … für mich abzustimmen“** (Text, optional),
   unter *In Listen verwendet* für die **Anwesenheitsliste** markiert. Die Installations-Vorlage *Verein ohne Kinder* hat schon
   eine Vorlage *Generalversammlung*. Jedes Jahr legt *Veranstaltung anlegen → Aus Vorlage …* die Versammlung dieses Jahres mit Rolle, Formular und
   Einstellungen an.
2. **Einladung**: eine [Aussendung](mail.md) an eine Gruppe – z. B. eine Gruppe nach Regeln *Mitgliedschaft: ordentliches
   Mitglied* – mit dem Link auf die öffentliche Seite der Versammlung, wo sich die Mitglieder anmelden (und eine Vollmacht
   geben). Mitglieder ohne E-Mail bekommen die Einladung per Brief.
3. **Vollmachten**: Die Antworten stehen bei der Anmeldung; die Liste *Antworten* und die Anwesenheitsliste zeigen sie.
4. **Bei der Versammlung**: die [Anwesenheitsliste zum Unterschreiben](lists.md#anwesenheitsliste-zum-unterschreiben) als PDF –
   auf Wunsch ein Teil je Gruppe, mit den Mitgliedern, die sich nicht angemeldet haben, und ein paar leeren Zeilen. Die Mitglieder
   unterschreiben beim Eintreffen.

```
 Vorlage „Generalversammlung“  ──Aus Vorlage──▶  Generalversammlung 2027 (Reihe Generalversammlung)
   Rolle Mitglied, Preis 0                          │
   Frage „Ich bevollmächtige …“ (Anwesenheitsliste) ├─ Aussendung an „ordentliche Mitglieder“ → Anmeldungen mit Vollmacht
                                                    └─ Listen → Anwesenheitsliste → PDF, am Tag unterschrieben
```

Das geht genauso für jede Veranstaltung mit einer Liste zum Unterschreiben, auch fürs Ferienlager (z. B. mit der Spalte
*Erziehungsberechtigte*, die beim Bringen der Kinder unterschreiben).
