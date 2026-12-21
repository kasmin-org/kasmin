# Veranstaltungen, Anmeldung und Warteliste

Fragen bei der Anmeldung, öffentliche Formulare und Gäste: [Anmeldung](registration.md). Listen: [Listen](lists.md).

Vorlagen, Termine und öffentliche Seiten: [Veranstaltungen planen](templates.md). Wiederkehrende Termine, die
veranstaltende Person, Kalender-Feeds und die Terminliste für die Website: [Wiederkehrende Termine, Kalender und veranstaltende
Personen](calendar.md).

## Veranstaltungsreihen und Veranstaltungen

Veranstaltungen derselben Art bilden eine **Reihe** (z. B. die Reihe der Ferienlager, die Reihe der Ehemaligentreffen). Solange die
Buchhaltung und Kostenstellen verwendet werden, bucht eine Reihe auf eine **Kostenstelle** (Feld *Kostenstelle* der Reihe; eine neue
Reihe schlägt eine neue Kostenstelle mit ihrem Namen vor) – jede Veranstaltung der Reihe bucht darauf, eine Veranstaltung hat keine
eigene; siehe [Buchhaltung → Eine Kostenstelle je Veranstaltungsreihe](../accounting/chart-of-accounts.md#eine-kostenstelle-je-veranstaltungsreihe). Eine
Veranstaltung, die Buchungen, Auslagen oder Eingangsrechnungen nennen, lässt sich nicht löschen – archivieren Sie sie. Eine Veranstaltung
hat Termine, Ort, einen Status (Entwurf → Angekündigt → Anmeldung offen → Anmeldung geschlossen → Läuft → Beendet
→ Archiviert) und eine oder mehrere **Rollen für Teilnehmende** mit freien Namen – z. B. Kind, Nachwuchs-Betreuung, Team, Gast oder
Visionssuchende und Unterstützende; ihre Arten, Vorlagen und was davon abhängt: [Teilnehmerrollen](events.md). Pro Rolle:

- **Plätze** (leer = unbegrenzt) und **Reserveplätze**
- **Mindestalter und Höchstalter** – berechnet zum Beginn der Veranstaltung oder zu einem anderen Stichtag
- **Anmeldung durch**: Erziehungsberechtigte, die Person selbst oder nur das Team (solange *Kinder und Erziehungsberechtigte
  verwenden* aus ist: die Person selbst oder nur das Team)

Eine Anmeldung ist immer **verbindlich**: Wer einen Platz bekommt, ist angemeldet. Soll das Team entscheiden, wer teilnimmt,
setzen Sie in der Rolle das Häkchen [*Neue Anmeldungen kommen auf die Warteliste*](#warteliste) und bieten die Plätze von dort an.

### Die Seiten einer Veranstaltung

Jede Veranstaltung hat oben fünf Reiter: **Anmeldungen** · **Bearbeiten** · **Zeitplan** · **Gruppen, Zimmer, Dienste** · **Listen**
(und *Wiederkehrende Termine* bei einem Termin einer Wiederholung). In der Veranstaltungsliste öffnen **Anmeldungen** und **Listen** in
jeder Zeile die beiden meistgebrauchten; das Dashboard verlinkt sie ebenfalls. Sie sehen nur die Reiter, für die Sie das Recht haben.

- **Anmeldungen**: die Liste der Anmeldungen (Person anmelden, Platz anbieten, Status ändern, Bus, Antworten; von Hand nur *Angemeldet*, *Bestätigt*, *Teilgenommen* und *Nicht erschienen* – Warteliste, Platzangebot und Abmeldung haben eigene Aktionen) und die
  Warteliste in ihrer Reihenfolge – nicht mehr ganz unten im Formular.
- **Bearbeiten**: Das Formular in Reitern – *Allgemein*, *Rollen und Plätze*, *Preise und Raten* – zeigt, was jede Veranstaltung braucht.
  Unter *Allgemein* ist der Abschnitt **Weitere Angaben** (Adresse, Kontakt, veranstaltende Person, Bild, Dokumente, Fristen)
  eingeklappt; eine gespeicherte Rolle oder Rate ist mit ihrer Zusammenfassung eingeklappt (*Kind · 20 Plätze · 8–13 J. · 420,00 €*)
  und öffnet sich per Klick. Ein Feld mit Fehler öffnet seinen Reiter. Eine Veranstaltung ohne Rolle nimmt keine Anmeldungen an,
  z. B. eine Generalversammlung.
- **Weitere Funktionen hinzufügen** am Ende eines Reiters zeigt, was nur manche Veranstaltungen brauchen: den **Bus**; den
  **Geschwisterrabatt** (mit Kindern), den **Mitgliedsrabatt** (mit Rollen und Mitgliedsarten) und **Storno** mit Gebühr und Bedingungen.
  Ausgefülltes ist immer sichtbar, auch in Kopien und Veranstaltungen aus Vorlagen. *Entfernen* leert es – nach einer Rückfrage, wenn
  etwas eingetragen ist –, sobald Sie speichern. Der Mitgliedsrabatt gehört zu den Rollen: Wer nur die Preise ändern darf (z. B.
  *Finanzen*), sieht ihn, kann ihn aber nicht ändern.
- *Veranstaltung absagen*, *Findet doch statt* und *Löschen* stehen rechts oben unter **Weitere Aktionen**, nicht als rote
  Knöpfe.
- Ein Formular, das noch nicht gespeichert ist, bleibt als **Entwurf in diesem Browser**: Nach einer abgelaufenen Sitzung oder
  einem geschlossenen Tab bietet die Seite *Wiederherstellen* oder *Verwerfen* an
  ([Details](../administration/dashboard.md#entwürfe-im-browser)). Ebenso bei Aussendungen.

### Eine Veranstaltung absagen

*Veranstaltung absagen* (unter *Weitere Aktionen*) auf der Seite einer Veranstaltung setzt den Status *Abgesagt* und schickt den Angemeldeten (auch auf
der Warteliste oder mit offenem Angebot) die Nachricht *Absage der Veranstaltung*. Der Dialog nennt die Folgen mit den echten
Zahlen – z. B. den Knopf *Ja, Veranstaltung absagen und 38 E-Mails verschicken* – und wird erst aktiv, wenn das Wort
**absagen** eingetippt ist. Einzelheiten, Anzahlungen und API: [Kalender → Eine Veranstaltung absagen](calendar.md#eine-veranstaltung-absagen).

## Bus

Ist für die Veranstaltung ein Bus gebucht, tragen Sie im Formular die **Sitzplätze im Bus** ein (ohne Fahrerin oder Fahrer).

- **Alle fahren mit dem Bus**, bis jemand abgewählt wird: Wer teilnimmt (angemeldet, bestätigt), hat einen Sitzplatz. Personen auf
  der Warteliste und stornierte Anmeldungen zählen nicht.
- **Wer anders kommt**, bei dem nehmen Sie in der Liste der Anmeldungen das Häkchen **Fährt mit dem Bus** weg; es gilt für Hin- und
  Rückfahrt zusammen. Für mehrere auf einmal: Zeilen anhaken und *Fährt nicht mit dem Bus* unter *Aktionen für … Anmeldungen* wählen.
- Über der Liste und im Dashboard steht, wie voll der Bus ist: *Bus: 48 von 50 Plätzen belegt, 2 frei. Nicht im Bus: 6.* Sind es mehr
  Personen als Plätze, heißt es *Bus überbucht* mit der Zahl, um wie viele es zu viel sind.
- **Listen** (Reiter *Listen* der Veranstaltung): Die *Busliste* hat Kästchen zum Abhaken für Hin- und Rückfahrt. *Nicht im Bus* zeigt alle
  anderen mit Telefonnummer, bei Kindern die der erziehungsberechtigten Person. So weiß das Team, auf wen es nicht warten muss.
- REST und MCP: `bus_seats` der Veranstaltung und `bus` (`true` oder `false`) der Teilnahme.

Ist kein Bus gebucht, steht nirgends etwas davon.

## Gruppen, Zimmer und Dienste

In der Veranstaltung teilt **Gruppen, Zimmer, Dienste** (Reiter oben) die Teilnehmenden ein – so oft wie nötig: z. B. eine Einteilung
*Gruppen* mit fünf Gruppen, eine Einteilung *Zimmer* mit den Zimmern des Hauses, eine Einteilung *Küchendienst* mit einer Schicht pro Tag.

1. **Neue Einteilung**: Wählen Sie die Art, einen Namen, wie viele Gruppen oder Zimmer und auf Wunsch die Plätze in jeder (bei Zimmern: die Betten). Wählen Sie,
   wer eingeteilt wird (vorbelegt: die Rollen, die Erziehungsberechtigte anmelden; bei einer Veranstaltung für Erwachsene die Teilnehmenden)
   und worauf der Vorschlag achtet:
   - *Alter mischen* und *Geschlechter mischen* – für Gruppen und Dienste: Jede Gruppe bekommt jüngere und ältere Kinder und etwa denselben Anteil
     jedes Geschlechts.
   - *Geschlechter trennen* – für Zimmer: Niemand teilt ein Zimmer mit einem anderen Geschlecht. In einem Zimmer sind ähnliche Altersstufen zusammen.
   - *Geschwister* getrennt (üblich bei Gruppen), zusammen (üblich bei Zimmern) oder wie es kommt. Geschwister sind alle aus derselben
     [Familie](../people/families.md), also Kinder derselben erziehungsberechtigten Person. Solange *Kinder und Erziehungsberechtigte verwenden* aus ist,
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
6. **Listen drucken** (oder im Reiter *Listen* die Liste *Gruppen, Zimmer, Dienste*): jede Einteilung mit ihren Gruppen und Personen als PDF, XLSX oder CSV.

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
Rolle ohne Platzgrenze. Die Automatisierung *Freie Plätze der Warteliste anbieten* schlägt solche Plätze vor, solange sie eine
Freigabe braucht; läuft sie automatisch, lässt sie diese Rollen aus.

- **Reihung**: zuerst, wer Vorrang hat, dann das Anmeldedatum – gleich für jede Rolle und für die Wartelisten von Gruppen. Das Portal
  zeigt die Regel, aber nie die Gründe.
- **Vorrang** ist ein Häkchen mit einem Grund in eigenen Worten, gesetzt vom Team (*Vorrang* im Menü einer Zeile), z. B. „wohnt im
  Ort“. Der Grund ist intern; das Audit-Protokoll sagt nur, dass er sich geändert hat.
- **Geschwister**: Kasmin zeigt an, wenn ein Geschwisterkind einer wartenden Person einen Platz hat (dieselbe erziehungsberechtigte
  Person, nicht, wenn es sich selbst angemeldet hat). Das allein ändert nichts: Ob es Vorrang bedeutet, entscheidet das Team.
- *Veranstaltungen → Warteliste* zeigt die Reihung mit ihrem Grund und offene Angebote mit ihren Fristen. Das Team kann einen Platz anbieten (außer der Reihe
  nur mit Begründung), einen Reserveplatz vergeben, oder Vorrang setzen.
- Freie Plätze werden auch angeboten, nachdem die Anmeldung geschlossen wurde.

**Reserveplätze** vergibt das System nicht: Die Warteliste beginnt früher (buchbare Plätze = Plätze −
Reserveplätze). Nur das Team vergibt einen Reserveplatz an jemanden auf der Warteliste, mit einem internen Grund
(z. B. Kind einer Person aus dem Team). Die Reihung der anderen ändert sich dadurch nicht, und das Portal zeigt keine Reserveplätze.

Freie Reserveplätze können dort für die Warteliste **freigegeben** werden, mit Begründung.

## Plätze anbieten

Ein Platz lässt sich jemandem bis zu einem Tag **anbieten**: der nächsten Person auf der Warteliste oder außer der Reihe mit einem
Grund. Die Erziehungsberechtigten (oder die Person selbst) bekommen eine Mail und nehmen im Portal an oder sagen ab; bis dahin ist
der Platz vergeben. Nach dem Tag endet das Angebot, und der Platz ist wieder frei. Der Grund ist nur für das Team und das
Audit-Protokoll, nie in der Mail – bitte keine Gesundheitsdaten. Dasselbe gilt für den Grund eines Reserveplatzes.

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
Verwaltung (siehe [Kinder und ihre erziehungsberechtigte Person](../people/families.md)). Solange *Kinder und Erziehungsberechtigte
verwenden* aus ist, hat das Portal keine Kinder: Alle melden sich selbst an.

## Beispiel: die Generalversammlung

Die Generalversammlung eines Vereins ist eine **normale Veranstaltung** – ein eigenes Modul dafür hat Kasmin nicht:

1. **Reihe mit Vorlage** (einmal): eine [Veranstaltungsreihe](#veranstaltungsreihen-und-veranstaltungen) *Generalversammlung*
   und darin eine [Vorlage](templates.md#vorlagen-und-kopien) mit einer Rolle für die Mitglieder (z. B. *Mitglied*, Art
   *Teilnahme*, meldet sich selbst an, Preis 0) und einem Anmeldeformular mit der Frage **„Ich bevollmächtige … für mich abzustimmen“** (Text, optional).
   Die Installations-Vorlage *Verein ohne Kinder* hat schon
   eine Vorlage *Generalversammlung*. Jedes Jahr legt *Veranstaltung anlegen → Aus Vorlage …* die Versammlung dieses Jahres mit Rolle, Formular und
   Einstellungen an.
2. **Einladung**: eine [Aussendung](../communication/mail.md) an eine Gruppe – z. B. eine Gruppe nach Regeln *Mitgliedschaft: ordentliches
   Mitglied* – mit dem Link auf die öffentliche Seite der Versammlung, wo sich die Mitglieder anmelden (und eine Vollmacht
   geben). Mitglieder ohne E-Mail bekommen die Einladung per Brief.
3. **Vollmachten**: Die Antworten stehen bei der Anmeldung; die Liste *Antworten* zeigt sie, und die Anwesenheitsliste, wenn Sie die Frage als
   Spalte wählen.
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

## Teilnehmerrollen

*Veranstaltungen → Veranstaltung bearbeiten → Rollen, Plätze und Altersgrenzen.* Wer an einer Veranstaltung teilnimmt, nimmt
**in einer Rolle** teil. Eine Rolle hat einen **freien Namen** – *Kind*, *Visionssuchende*, *Unterstützende*, *Reiter:in*,
*Zu Fuß*, *Küche* –, und eine Veranstaltung hat so viele Rollen, wie sie braucht, jede mit eigenem Preis, eigenen Plätzen und
Altersgrenzen.

```
Veranstaltung „Visionssuche 2027“
 ├─ Visionssuchende   Teilnahme  · meldet sich selbst an · ab 18 · 450,00 · 12 Plätze · Mitgliedsrabatt 20,00
 ├─ Unterstützende    Team       · meldet sich selbst an · ab 18 · 200,00 ·  6 Plätze
 └─ Team              Team       · nur das Team          ·          0,00
```

### Was eine Rolle hat

| Feld | Bedeutung |
|---|---|
| **Name** | frei, höchstens 100 Zeichen, innerhalb der Veranstaltung eindeutig (ohne Rücksicht auf Groß- und Kleinschreibung). Steht im Portal, auf der öffentlichen Seite, in Listen, Mails (`{{ registration.role }}`), Rechnungen und in der API. |
| **Art der Rolle** | *Teilnahme* oder *Team* – was Kasmin mit der Rolle macht, siehe unten. |
| **Plätze**, **Reserveplätze** | leer = unbegrenzt; die Warteliste beginnt, wenn die buchbaren Plätze (Plätze − Reserveplätze) vergeben sind. |
| **Neue Anmeldungen kommen auf die Warteliste** | niemand bekommt direkt einen Platz, das Team vergibt die Plätze ([Warteliste](#warteliste)). |
| **Mindest- und Höchstalter** | zum Beginn der Veranstaltung oder zu ihrem Stichtag. |
| **Anmeldung durch** | *Erziehungsberechtigte* (Kinder), *Person selbst* (Erwachsene melden sich selbst an) oder *Nur Team*. Solange *Kinder und Erziehungsberechtigte verwenden* aus ist, nur *Person selbst* und *Nur Team*. Vorgeschlagen nach der Art: Teilnehmende melden ihre Erziehungsberechtigten an (ohne Kinder: sie selbst), Personen des Teams nur das Team. REST und MCP nehmen dasselbe, wenn `registered_by` fehlt. |
| **Preis**, **Mitgliedsrabatt** | der Preis der Rolle ([Rechnungen](../money/invoices.md)); der Mitgliedsrabatt gilt für Mitglieder, nicht für Personen, die nur für die Dauer einer Veranstaltung Mitglied sind ([Rechnungen → Mitgliedsrabatt](../money/invoices.md#mitgliedsrabatt)). |
| **Fragen** | das Formular mit den Fragen bei der Anmeldung, je Rolle. |
| **Mitgliedschaft für die Dauer** | wer am ersten Tag kein Mitglied ist, wird für die Dauer der Veranstaltung Mitglied dieser Art ([Mitgliedschaft für die Dauer einer Veranstaltung](../people/memberships.md)). |

Die Reihenfolge der Rollen im Formular ist überall die Reihenfolge (zum Ändern die Rollen verschieben). Eine Rolle mit
Anmeldungen lässt sich nicht entfernen – der Knopf zum Löschen fehlt, und die API lehnt es ab.

### Die Arten: was davon abhängt

Die **Art** entscheidet, egal wie die Rolle heißt. Die Nachwuchs-Betreuung zum Beispiel ist *Team*:

| | Teilnahme | Team |
|---|:-:|:-:|
| Zugriff auf die Veranstaltung mit einer Rolle für *Nur eigene Veranstaltungen* ([Rollen](../administration/roles.md)) | – | ✓ |
| Bei Einteilungen zuerst verteilt (eine Person je Gruppe vor einer zweiten) | – | ✓ |
| Statistik: die Vorauswahl *Alle Rollen der Art Teilnahme* | ✓ | – |

Weitere Eigenschaften einer Rolle entscheiden den Rest:

- **Geschwisterrabatt** und wer standardmäßig in Gruppen, Zimmer und Dienste eingeteilt wird – *Anmeldung durch*: wen
  Erziehungsberechtigte anmelden, Kinder und z. B. die Nachwuchs-Betreuung. Bei einer Veranstaltung für Erwachsene werden die
  Teilnehmenden eingeteilt.
- **Wer zahlt** – *Anmeldung durch*: Wer von Erziehungsberechtigten angemeldet wird und minderjährig ist, für den zahlt seine
  erziehungsberechtigte Person; alle anderen zahlen selbst ([Kinder und ihre erziehungsberechtigte Person](../people/families.md)).
- **Warteliste**, **Reserveplätze**, **Fragen** und **Preise nach Alter oder Datum** gehören zu einer Rolle
  der Veranstaltung, ausgewählt über ihren Namen.

### Dieselbe Rolle über eine Reihe

Jede Rolle hat eine **interne Kennung**, die nie angezeigt wird. Kopien einer Veranstaltung und Veranstaltungsvorlagen behalten
sie, so weiß Kasmin, dass *Visionssuchende* von 2028 die Rolle *Visionssuchende* von 2027 ist – auch nach einer Umbenennung:

```
Visionssuche 2027             Kopie / Vorlage             Visionssuche 2028
  Visionssuchende ─────────── dieselbe Rolle ────────────▶  Visionssuchende (umbenannt in „Suchende“: immer noch dieselbe Rolle)
  Unterstützende  ─────────── dieselbe Rolle ────────────▶  Unterstützende
```

Das verwenden die Gruppenregel *Bisherige Veranstaltungen* (in einer Rolle) und eigene Automationen (*Rollen*). Eine **neue** Rolle übernimmt die Kennung einer Rolle mit **gleichem Namen** in einer anderen
Veranstaltung oder Vorlage – oder einer üblichen Rolle (*Kind*, *Team*, …) –, so sind Rollen mit gleichem Namen dieselbe Rolle, auch
wenn sie von Hand angelegt wurden.

Wo eine Rolle für alle Veranstaltungen gewählt wird (Automationen, Gruppen nach Regeln), stehen alle Rollen zur Wahl, die Kasmin
kennt: die üblichen Rollen (*Kind*, *Nachwuchs-Betreuung*, *Team*, *Gast*) und die Rollen aller Veranstaltungen und Vorlagen, jede einmal mit ihrem neuesten Namen.

### Portal und öffentliche Seiten

- Das Portal bietet **jede passende Rolle** an (Alter und wer anmeldet): Passen zwei Rollen einer Veranstaltung, erscheinen beide,
  jede mit ihrem Namen – z. B. *Visionssuche 2027 · Visionssuchende* und *Visionssuche 2027 · Unterstützende*. Die Anmeldeseite
  nennt die Rolle.
- **Eine Rolle je Veranstaltung**: Wer sich im Portal oder in einem öffentlichen Formular anmeldet, nimmt eine Rolle einer
  Veranstaltung. Eine zweite Anmeldung derselben Person in einer anderen Rolle wird abgelehnt (*Diese Person ist
  für diese Veranstaltung bereits angemeldet.*), solange die erste nicht storniert ist – kein zweiter Platz, keine zweite
  Rechnungszeile, kein zweiter Mitgliedsbeitrag. Das Team kann jemanden bewusst in einer zweiten Rolle anmelden (*Anmelden* in der
  Teilnehmerliste, REST/MCP).
- Die öffentliche Seite einer Veranstaltung zeigt die Rollen, in denen man sich anmelden kann (nicht *Nur Team*), mit Name, Alter
  und Preis.
- Ein öffentliches Formular der Art *Veranstaltung* meldet in einer Rolle seiner Veranstaltung an (im Formular gewählt).

### REST-API und MCP

- Eine Veranstaltung (`GET /events/{id}`, `GET /event-templates`) zeigt ihre Rollen mit `id`, `name`, `kind` (`participant`,
  `team`), `capacity`, `reserve_places`, `occupied`, `bookable_left`, `waitlist`, `min_age`, `max_age`,
  `price`, `member_discount`, `member_discount_percent`, `registered_by`, `waitlist_first`, `direct_left`,
  `registration_form` und `event_membership_type`.
- `POST /events` und `PATCH /events/{id}` nehmen `roles` wie das Formular: Ein Eintrag mit `id` ändert diese Rolle (auch ihren
  Namen), ein Eintrag mit `name` ändert die Rolle mit diesem Namen oder legt sie an; nicht genannte Rollen werden entfernt (422,
wenn sie Anmeldungen haben). Zwei Rollen mit einem Namen, eine unbekannte `id`
  oder eine neue Rolle ohne Namen ergeben 422.
- Überall sonst wird eine Rolle mit ihrer **ID oder ihrem genauen Namen** innerhalb der Veranstaltung angegeben – `role` bei
  Anmeldungen, Angeboten, freigegebenen Reserveplätzen, Preisen (`prices.*.role`, auch eine Rolle derselben Anfrage),
  Listen, Einteilungen (`options.roles`) und der Statistik (dort auch `participants` und `all`). Teilnahmen, Preise,
  Einteilungen, öffentliche Formulare und das Dashboard antworten mit `role` (dem Namen) und `role_id`.
- Automationen (`trigger_config.roles`, `config.target.roles`) und Gruppen (`filter.roles` einer
  Gruppe einer Veranstaltung – dort die Rollen ihrer Veranstaltung –, die Regel `events`) nehmen Rollen mit ihrem genauen
Namen und antworten mit Namen.
- MCP: dieselben Felder in `create_event`, `update_event`, `register_participant`, `offer_places`, `release_reserve_places`,
  `list_participants`, `get_event_list`, `create_division`, `get_statistics` und
  `get_age_group_members`.
- Auch Webhooks (`participation.*`) nennen die Rolle mit ihrem Namen.
