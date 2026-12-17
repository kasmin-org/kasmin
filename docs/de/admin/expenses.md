# Auslagen und Vorschüsse

Jemand aus dem Team zahlt für den Verein – Bastelmaterial, Zugtickets, den Einkauf fürs Ferienlager – und bekommt das Geld
zurück. Kasmin nimmt den Beleg (ein Foto vom Handy oder ein PDF) entgegen, lässt ihn von der Kassa freigeben, zahlt
per Überweisung oder bar aus und bucht jeden Schritt in der [Buchhaltung](accounting.md). Wer auf die Erstattung
verzichtet, spendet. Eine **Pauschale** (z. B. Kilometergeld je km) gehört zu einer Veranstaltung und wird statt eines
Belegs von der Verwaltung mit einer Menge zugewiesen. Ein **Vorschuss** ist Geld, das vorher ausgegeben wird; er wird mit den
Belegen abgerechnet.

Wer es nutzen kann: im Portal jede Person mit einer Rolle im Team (z. B. *Betreuung*) und alle, die schon eine Auslage
oder einen Vorschuss haben – jede Person sieht nur ihre eigenen. In der Verwaltung *Finanzen → Auslagen & Vorschüsse → Auslagen* und
*Vorschüsse* für die Rollen mit dem Recht *Finanzen* (*Administration*, *Vorstand*, *Finanzen*; die
*Rechnungsprüfung* nur lesend). Die Buchhaltung braucht eine erste Periode (*Finanzen → Perioden*). Ist
*Buchhaltung verwenden* ausgeschaltet, gibt es keine Auslagen, Vorschüsse und Pauschalen – auch nicht im Portal (siehe
[Buchhaltung → Buchhaltung verwenden](accounting.md#buchhaltung-verwenden--oder-nur-rechnungen)).

## 1. Einstellungen

| Einstellung | Wo | Bedeutung |
|---|---|---|
| Freigabe durch eine zweite Person | *Finanzen → Einstellungen → Buchhaltung → Auslagen* | Vier-Augen-Prinzip: Niemand gibt eine Auslage frei, die selbst eingetragen wurde oder die eigene ist (siehe unten) |
| Aufbewahrung von Belegen und IBAN-Kopien | *Finanzen → Einstellungen → Buchhaltung* | siehe [Buchhaltung](accounting.md#aufbewahrung-von-belegen-und-iban-kopien) |
| Pauschalen | bei jeder Veranstaltung | siehe [Abschnitt 4](#4-pauschalen-einer-veranstaltung) |

Die *Buchhaltungseinstellungen* sind eine eigene Seite im Bereich *Buchhaltung*, für die Rollen, die *Finanzen*
bearbeiten dürfen (*Administration*, *Vorstand*, *Finanzen*). Die Finanz-Rollen bekommen unter *Meine
Benachrichtigungen → Auslagen* eine Mail zu neuen Auslagen (sofort oder als Zusammenfassung).

### Freigabe durch eine zweite Person (Vier-Augen-Prinzip)

**So funktioniert es.** Mit eingeschaltetem Schalter lehnt Kasmin eine Freigabe ab, wenn die freigebende Person die
Auslage eingetragen hat (zentral oder im Portal für sich selbst) oder wenn es ihre eigene Auslage ist. Dasselbe gilt für das
**Ausbuchen des Rests eines Vorschusses** (Abschnitt 8): nicht durch die Person, die den Vorschuss hat, und nicht durch die,
die ihn ausgegeben hat – eine Ausbuchung ist ein Aufwand wie eine freigegebene Auslage. Das gilt für die Knöpfe, für REST und
für die MCP-Werkzeuge gleichermaßen; ein Token handelt für die Person, der es gehört. Jede Änderung des Schalters steht mit
altem und neuem Wert im Audit-Protokoll.

**Wer freigeben kann.** Jede Person, die sich anmelden darf (eine Anmelde-Adresse, nicht gesperrt, nicht anonymisiert – siehe
[Anmelden](login.md#wer-sich-anmelden-darf)) und deren Rollen *Finanzen – Bearbeiten* für alles geben: die eingebauten Rollen
*Administration*, *Vorstand* und *Finanzen* sowie jede eigene Rolle mit diesem Recht. Nicht mitgezählt werden *Finanzen – Ansehen*
(z. B. die *Rechnungsprüfung*), Rollen, die nur für die eigenen Veranstaltungen gelten, Rollen, die abgelaufen sind oder erst später
beginnen, Personen ohne Anmelde-Adresse, gesperrte und anonymisierte Personen. Die Seite zeigt unter dem Schalter, wer freigeben
kann.

**Warum mindestens zwei.** Kann nur eine Person freigeben, ließen sich ihre eigenen Auslagen – und jede Auslage, die sie
für jemand anderen eingetragen hat – nie freigeben: Das Prinzip würde die Arbeit blockieren, statt sie zu schützen. Darum
lässt es sich nur einschalten, solange mindestens zwei Personen freigeben können, z. B. eine Administrator:in und eine
Kassier:in oder zwei Personen mit *Finanzen – Bearbeiten*. Sonst zeigt die Seite einen Hinweis und der Schalter bleibt aus;
`PATCH /settings` antwortet mit `422` und demselben Hinweis.

**Wenn später weniger als zwei bleiben** – eine Rolle läuft mit ihrem Datum ab oder wird entfernt, eine Anmelde-Adresse wird
entfernt, eine Anmeldung wird gesperrt, eine Rolle verliert *Finanzen – Bearbeiten* –, zeigt Kasmin den Administratorinnen und
Administratoren eine **Systemmeldung** (*Auslagen: Eine zweite Freigabe ist nicht mehr möglich*) und schickt sie ihnen einmal per
Mail. Änderungen an Rollen, Anmelde-Adressen und Sperren prüft Kasmin sofort, Rollen, die mit ihrem Datum enden, stündlich. Das
Prinzip bleibt eingeschaltet – Kasmin schaltet eine Absicherung nie selbst aus: Geben Sie einer zweiten Person eine solche Rolle
oder schalten Sie das Prinzip aus. Die Meldung verschwindet, sobald wieder zwei Personen freigeben können oder der Schalter aus
ist.

```text
„Freigabe durch eine zweite Person“ einschalten
          │
          ▼
  Können mindestens zwei Personen freigeben? ── nein ──► Hinweis, der Schalter bleibt aus
          │ ja
          ▼
  eingeschaltet ──► nach jeder Änderung an Rollen, Anmelde-Adressen oder Sperren und stündlich:
                      weniger als zwei? ── ja ──► Systemmeldung (der Schalter bleibt an)
                            │ nein
                            ▼
                    Meldung erledigt
```

**Beispiel.** Toni (*Finanzen*) und Ada (*Administration*) können freigeben, also lässt sich das Prinzip einschalten.

| Auslage | Eingetragen von | Wer darf freigeben |
|---|---|---|
| Kims Zugticket, 25,00 | Toni (zentral) | Ada |
| Tonis eigenes Porto, 18,00 | Toni im Portal | Ada |
| Adas eigenes Bastelmaterial, 42,00 | Ada im Portal | Toni |

Tonis Rolle endet am 30. Juni. Ab 1. Juli kann nur noch Ada freigeben: Adas Auslagen und die, die sie eingetragen hat,
lassen sich nicht mehr freigeben, und die Administration bekommt die Systemmeldung, bis jemand anderer *Finanzen –
Bearbeiten* bekommt oder das Prinzip ausgeschaltet wird.

**Vorteile und Grenzen.** Niemand kann Geld für sich selbst freigeben oder das, was er oder sie selbst eingetippt hat. Das
Prinzip hält zwei Personen nicht auf, die zusammenarbeiten, und die Auszahlung selbst macht jede Person, die *Finanzen*
bearbeiten darf – sie zahlt aber nur Auslagen aus, die vorher freigegeben wurden.

## 2. Einreichen im Portal

> Für das Team in einfachen Worten: [Portal → Auslagen und Vorschüsse](../portal/expenses.md).

Im Portal öffnet der Link **Auslagen und Vorschüsse** die Seite der Person:

1. **Datum des Belegs**, **Betrag** und **wofür**. Pauschalen (z. B. Kilometergeld) werden hier nicht eingereicht: Die
   Verwaltung weist sie bei der Veranstaltung zu (Abschnitt 4), und die Auslage erscheint in der Liste darunter.
2. Optional: die **Veranstaltung** (ihre Kostenstelle wird verwendet), die **Kategorie** (Aufwandskonto, Standard
   *Sonstige Ausgaben*), die Kostenstelle (wenn Kostenstellen eingeschaltet sind) und der offene **Vorschuss**, den der
   Beleg abrechnet.
3. **Beleg**: Am Handy bietet das Feld die Kamera und die Dateien an; Fotos und PDFs bis 10 MB. Ist die Auslage
   erledigt, bleibt die Datei für die Aufbewahrungsfrist der Buchhaltung (Voreinstellung 7 Jahre) und wird dann gelöscht –
   die Auslage bleibt (siehe [Aufbewahrung](accounting.md#aufbewahrung-von-belegen-und-iban-kopien)).
4. *Ich verzichte auf die Erstattung* macht den Betrag nach der Freigabe zur Spende.

Unter dem Formular sieht die Person alle eigenen Auslagen mit ihrem Status (eingereicht, freigegeben, abgelehnt mit dem
Grund, ausbezahlt, gespendet) und die eigenen Vorschüsse mit dem, was noch offen ist. Die **IBAN für Erstattungen** wird
einmal eingetragen; sie wird verschlüsselt gespeichert, nur maskiert angezeigt (`AT** **** **** **** 5864`) und nie in
Mails oder das Protokoll geschrieben. Eine eingereichte oder freigegebene Auslage lässt sich noch in eine Spende
umwandeln (*Auf Erstattung verzichten*).

## 3. Zentral eintragen

Für jemanden, der das Portal nicht nutzt: *Finanzen → Auslagen & Vorschüsse → Auslagen → Auslage eintragen* mit Person, Datum, Betrag und
Zweck, Konto, Veranstaltung, Kostenstelle, Vorschuss und optional dem Beleg und der IBAN der Person.
Danach läuft alles wie bei einer Auslage aus dem Portal; die Liste kennzeichnet sie mit *zentral eingetragen*.

## 4. Pauschalen einer Veranstaltung

Manche Kosten werden statt mit einem Beleg als fester Betrag erstattet: Kilometergeld, eine zusätzliche Nacht, Verpflegung je
Tag, eine Fahrtkostenpauschale. Diese **Pauschalen gehören zur Veranstaltung** – jede Veranstaltung hat ihre eigene Liste –,
und **nur die Verwaltung weist sie zu**; im Portal wählt niemand eine Pauschale selbst.

**Die Liste.** *Veranstaltungen → (die Veranstaltung) → Pauschalen → Pauschale hinzufügen*: der Name (z. B. *Kilometergeld*),
der Betrag je Einheit, die Einheit (frei tippbar, mit Vorschlägen – siehe *Einheiten* unten; leer: ein fester Betrag), das
Aufwandskonto (Vorschlag *Sonstige Ausgaben*) und, mit Kostenstellen, eine Kostenstelle (leer: die Kostenstelle
der Reihe der Veranstaltung). Eine Veranstaltung kann beliebig viele Pauschalen haben; ein Name kommt je
Veranstaltung einmal vor. **Von … übernehmen** holt die Liste der letzten Veranstaltung derselben Reihe – nur die Namen, die
fehlen –, danach passen Sie sie an. Wird eine Veranstaltung kopiert (auch aus einer Vorlage oder für eine neue Saison),
kommen ihre Pauschalen mit, aber nie, wer eine hat.

**Einheiten.** Das Feld *Einheit* nimmt jeden Text und schlägt die Standardeinheiten vor – *km*, *Tag*, *Nacht*, *Stunde*, *Stück* –
und jede Einheit, die eine Pauschale irgendeiner Veranstaltung schon verwendet (z. B. *Mahlzeit* oder *Sackerl*), damit dieselbe
Einheit überall gleich geschrieben ist. Die Standardeinheiten werden als solche gespeichert und in der Sprache der Installation
angezeigt (getippt als *Tag* oder *days* ist es die Einheit *Tag*: *0,42 € je km*, *25,00 € je Nacht*, *2 Nächte*); jede andere
Einheit erscheint, wie sie getippt wurde (*12,00 € je Mahlzeit*, *3 Mahlzeit*). **Leer** heißt ein fester Betrag ohne Menge:
*90,00 € einmalig* – beim Zuweisen wird keine Menge gefragt. Höchstens 30 Zeichen.

```text
Einheit  [ Mahlzeit      ▾ ]   Vorschläge: km · Tag · Nacht · Stunde · Stück · Mahlzeit · Sackerl (schon verwendet)
Verpflegung  12,00 € je Mahlzeit  ──► zugewiesen mit Menge 3 ──► Auslage 36,00 „Verpflegung: 3 Mahlzeit × 12,00 €“
Fahrtpauschale (Einheit leer)  90,00 € einmalig  ──► zugewiesen ──► Auslage 90,00
```

**Wer.** Die Personen, die die Veranstaltung bearbeiten dürfen (z. B. ihre Leitung), und die Finanz-Rollen, die
bearbeiten dürfen, legen die Liste an und weisen zu. Alle anderen, die die Veranstaltung öffnen dürfen, sehen die
Pauschalen; wer welchen Betrag bekommen hat (die Spalte *Zugewiesen an*), sehen nur, wer die Veranstaltung verwaltet, und
die Finanz-Rollen (auch die *Rechnungsprüfung*).

**Zuweisen.** *Zuweisen* in der Zeile einer Pauschale fragt nach der Person (vorgeschlagen wird das Team der Veranstaltung;
nach allen anderen suchen die Finanzrollen und wer die Personen sehen darf – wer nur die Veranstaltung bearbeiten darf, wählt aus
ihrem Team, und REST und MCP lehnen für sie auch alle anderen ab), der **Menge** (z. B. 230 km; nicht bei einem festen Betrag), dem Tag
(Vorschlag: der letzte Tag der Veranstaltung, höchstens heute) und einer Notiz (optional). Kasmin legt eine **Auslage** über
Satz × Menge ohne Beleg an, auf Konto und Kostenstelle der Pauschale, mit einem Zweck wie *Kilometergeld: 230 km × 0,42 € –
zum Ferienlager und zurück*. Eine Person bekommt **jede Pauschale einmal**: ein zweites Mal wird abgelehnt. Eine abgelehnte Auslage
zählt nicht – eine falsche Menge korrigieren Sie, indem Sie die Auslage ablehnen und die Pauschale neu zuweisen.

**Sofort freigegeben – oder nicht.** Die Auslage wird sofort freigegeben (und gebucht), wenn die zuweisende Person sie
freigeben darf: eine Rolle mit *Finanzen – Bearbeiten*, und nur solange das
[Vier-Augen-Prinzip](#freigabe-durch-eine-zweite-person-vier-augen-prinzip) aus ist. Mit eingeschaltetem Prinzip gibt die
zuweisende Person – sie hat die Auslage eingetragen – sie nie selbst frei, eine zweite Person gibt sie unter *Auslagen* frei.
Weist jemand ohne Finanzrechte zu (z. B. die Leitung), wartet die Auslage wie eine aus dem Portal auf die Freigabe,
und die Finanz-Rollen bekommen die Benachrichtigung *Auslagen*. Danach wird sie wie jede andere ausbezahlt oder gespendet,
und die Person sieht sie im Portal mit ihrem Status.

```text
Veranstaltung → Pauschalen: die Liste (von der letzten Veranstaltung der Reihe übernommen, dann angepasst)
        │
        ▼
Zuweisen: Person + Menge ──► Auslage über Satz × Menge, ohne Beleg
        │
        ├── die zuweisende Person darf freigeben (Finanzen – Bearbeiten, Vier-Augen-Prinzip aus) ──► freigegeben und gebucht
        └── sonst ──► eingereicht; eine Finanz-Rolle gibt sie frei
                                   │
                                   ▼
              ausbezahlt (SEPA-Datei, Zahlungscode, bar) oder als Spende verzichtet
```

**Warum.** Sätze unterscheiden sich von Veranstaltung zu Veranstaltung (anderer Ort, anderes Jahr), und die Verwaltung weiß,
wer gefahren ist oder länger geblieben ist. Zentral mit der Menge zugewiesen, muss niemand für eine Pauschale ein Formular
ausfüllen, nichts wird doppelt eingereicht, und jede Pauschale landet auf dem richtigen Konto und der richtigen Kostenstelle.

**Beispiel** – *Ferienlager 2027*, 24. bis 31. Juli 2027, Kostenstelle *Ferienlager* über die Reihe:

| Pauschale | Satz | Konto |
|---|---|---|
| Kilometergeld | 0,42 je km | Fahrtkosten |
| Zusätzliche Nacht | 25,00 je Nacht | Unterkunft |
| Verpflegung | 15,00 je Tag | Verpflegung |

Am 2. August 2027 weist Toni (*Finanzen*, Vier-Augen-Prinzip aus) zu:

| Person | Pauschale | Menge | Auslage | Zweck | Status |
|---|---|---|---|---|---|
| Kim | Kilometergeld | 230 | 96,60 | *Kilometergeld: 230 km × 0,42 € – zum Ferienlager und zurück* | freigegeben |
| Kim | Zusätzliche Nacht | 3 | 75,00 | *Zusätzliche Nacht: 3 Nächte × 25,00 €* | freigegeben |
| Kim | Verpflegung | 7 | 105,00 | *Verpflegung: 7 Tage × 15,00 €* | freigegeben |

Jede Freigabe bucht am Tag der Auslage, dem 31. Juli 2027, z. B. *Fahrtkosten (Ferienlager)* an *Offene Auslagen (Kim)*
96,60. Ausbezahlt mit *Eine Überweisung je Person* bekommt Kim eine Überweisung über 276,60. Ein zweites *Kilometergeld*
für Kim wird abgelehnt. Hätte Lou, die Leitung dieser Veranstaltung, die Nächte zugewiesen, würde die Auslage auf Tonis
Freigabe warten; mit eingeschaltetem Vier-Augen-Prinzip warten Tonis eigene Zuweisungen auf eine zweite Person (z. B. Bo vom
Vorstand). Diese Beispiele sind Tests von Kasmin.

**Grenzen.** Eine Änderung einer Pauschale (Betrag, Konto) gilt nur für die nächsten Zuweisungen; Auslagen behalten ihren
Betrag. Eine Pauschale, die jemand hat, lässt sich nicht löschen – lehnen Sie zuerst die Auslagen ab oder behalten Sie sie.
Eine Pauschale, deren Aufwandskonto ausgeschaltet wurde, lässt sich erst wieder zuweisen, wenn in der Pauschale ein anderes
Konto gewählt ist – Kasmin bucht sie nicht still anderswohin.
Einmal je Pauschale heißt einmal je Person: Für zwei Fahrten zählen Sie beide Strecken in einer Menge zusammen oder legen eine
zweite Pauschale an (z. B. *Kilometergeld, zweite Fahrt*).

**Bestehende Installationen.** Bis 0.32 gab es eine Liste von Pauschalen in den Rechnungseinstellungen, die die Personen im
Portal selbst wählten. Sie wird nicht mehr verwendet: Nach dem Update sehen die Administratorinnen und Administratoren eine
Systemmeldung mit ihren Zeilen, damit sie sie bei den Veranstaltungen anlegen können. Auslagen, die damit entstanden sind,
behalten ihre Beträge.

## 5. Freigeben und ablehnen

Die Liste zeigt zuerst die offenen Auslagen (eingereicht und freigegeben); der Filter zeigt die anderen. *Beleg* öffnet
das Foto oder PDF. **Freigeben** kann das Aufwandskonto und die Kostenstelle noch korrigieren und bucht:

- den Aufwand auf sein Konto und seine Kostenstelle, gegen **Offene Auslagen** der Person;
- bei einem Beleg zu einem Vorschuss: stattdessen gegen **Vorschüsse** der Person (Status *mit dem Vorschuss
  abgerechnet*).

**Welche Kostenstelle** (Paket 15, 95A): Das Formular schlägt die Kostenstelle vor, auf die die Freigabe bucht –

1. eine Auslage **einer Veranstaltung**, deren Reihe eine Kostenstelle hat: diese Kostenstelle, **wie sie im Moment der Buchung
   ist** – auch wenn die Auslage eingereicht wurde, als die Reihe noch auf eine andere buchte (die Auslage merkt sich die Kostenstelle
   des Tages, an dem sie eingereicht wurde; die Reihe hat seither gewechselt, ihre übrigen Zeilen wurden mit umgebucht, siehe
   [Buchhaltung → Eine Reihe bekommt später eine Kostenstelle](accounting.md#eine-reihe-bekommt-später-eine-kostenstelle));
2. eine Auslage einer [Pauschale](#4-pauschalen-einer-veranstaltung) mit eigener Kostenstelle: diese;
3. sonst die, mit der die Auslage eingereicht wurde, sonst die Standard-Kostenstelle des Kontos, sonst die Standard-Kostenstelle.

Bleibt der Vorschlag stehen, liest Kasmin sie **beim Buchen neu**, nachdem die Reihe der Veranstaltung gesperrt ist: Ändert jemand die
Kostenstelle der Reihe, während das Formular offen ist, folgt der Aufwand dem Wechsel, statt auf der alten Kostenstelle zu landen (wo
ihn nichts mehr umbuchen würde). Eine andere im Formular gewählte Kostenstelle wird so gebucht, wie gewählt. Über REST und MCP genauso:
ohne `cost_center` die Regel oben, mit `cost_center` diese.

```text
 02.07.  Kim reicht 61,70 für „Ferienlager 2027“ ein – Reihe Ferienlager bucht auf „Ferienlager A“: die Auslage merkt sich Ferienlager A
 10.07.  Reihe Ferienlager → „Ferienlager B“ (die Zeilen des Ferienlagers werden auf B umgebucht; Kims Auslage hat noch keine Zeile)
 15.07.  Freigeben, Kostenstelle wie vorgeschlagen: Ferienlager B     Material / Ferienlager B 61,70     Ferienlager A 0,00, Ferienlager B 61,70
         (vor 0.66: auf Ferienlager A gebucht, das 61,70 behielt, die zu Ferienlager B gehören)
```

Die Buchung bekommt den Tag im Feld **Gebucht am**: Es beginnt mit dem Datum des
Belegs – oder heute, wenn dessen Periode abgeschlossen ist oder vor der ersten Periode liegt – und lässt sich ändern. Daneben
zeigt Kasmin die Periode des Tages; ein Tag ohne offene Periode wird sofort abgelehnt, mit der betroffenen Periode und ihren
Daten (siehe [Buchhaltung → Zu welcher Periode ein Datum gehört](accounting.md#zu-welcher-periode-ein-datum-gehört)). Kasmin legt
die Periode nie selbst an. **Ablehnen** braucht einen Grund; er geht per Mail an die Person. Auch bei der Freigabe und bei der
Auszahlung bekommt die Person eine Mail.

**Belege von vor dem Start der Buchhaltung** (dem ersten Tag der ersten Periode), die am Starttag noch offen sind, gehören zur
Eröffnung: *Offene Auslagen* der Person gegen den Allgemeinen Fonds (siehe
[Buchhaltung → Start der Buchhaltung](accounting.md#start-der-buchhaltung-die-eröffnung)). Ihr Aufwand gehört zur Zeit davor, darum bucht
die Freigabe nichts – das Formular sagt das, statt nach *Gebucht am* zu fragen –, die Auszahlung nur die Zahlung, der Verzicht nur die
Spende, und eine Ablehnung nimmt sie wieder aus der Eröffnung (*Offene Auslagen* an *Allgemeiner Fonds*). In der Einnahmen-Ausgaben-Rechnung
ist so eine Auslage, die nach dem Start ausbezahlt wird, eine Ausgabe ihres Aufwandskontos im Jahr der Auszahlung (Zufluss-Prinzip, Paket 08;
siehe [Buchhaltung](accounting.md#einnahmen-ausgaben-rechnung-geld-herein-geld-hinaus)). Das Auszahlen nimmt für sie
auch einen Tag vor dem Start: So eine Auszahlung gehört zur Zeit davor und wird nicht gebucht (führt die Eröffnung die Auslage schon als
offen, nimmt Kasmin sie wieder heraus). Ein Beleg von vor dem Start,
der erst nach der Eröffnung eingereicht wird, wird wie üblich gebucht, am Tag der Freigabe.

### Eine Freigabe stornieren

Eine freigegebene Auslage, die **noch nicht ausbezahlt** ist – irrtümlich freigegeben, auf das falsche Konto oder die falsche
Kostenstelle, oder zweimal für denselben Beleg –, korrigiert **Freigabe stornieren** in ihrer Zeile (Paket 08, BH4):

- der Aufwand wird **heute** in die Gegenrichtung gebucht (*Offene Auslagen* der Person an das Aufwandskonto, in der Kostenstelle, auf
  der die Zeile jetzt steht – der der Freigabe oder der, auf die ihre Reihe sie inzwischen umgebucht hat, PR2/73B; eine Zeile, die von
  Hand auf die Kostenstelle freigegeben wurde, auf die die Reihe später umbucht, wurde nicht umgebucht und wird dort storniert; eine
  Anzahlung, die seit Beginn ihrer Veranstaltung im Ergebnis steht, wird dorthin verfolgt, z. B. 2027 auf A freigegeben, im Ergebnis
  2028 auf A, von der Reihe auf B umgebucht: auf B storniert; heute braucht eine offene Periode). Seit 0.66 folgt jede Gegenbuchung
  den Umbuchungen so, siehe [Buchhaltung → Gegenbuchungen, nachdem eine Reihe die Kostenstelle gewechselt hat](accounting.md#gegenbuchungen-nachdem-eine-reihe-die-kostenstelle-gewechselt-hat);
- die Auslage ist wieder **eingereicht**: neu freigeben – auch auf ein anderes Konto, eine andere Kostenstelle oder einen anderen Tag –
  oder ablehnen. Eine Auslage **mit Veranstaltung** vergisst die Kostenstelle der ersten Freigabe (Paket 12c, 78B): Die neue Freigabe
  folgt der Reihe der Veranstaltung, wie sie jetzt ist – z. B. hat die Reihe inzwischen eine eigene Kostenstelle bekommen
  ([Eine Reihe bekommt später eine Kostenstelle](accounting.md#eine-reihe-bekommt-später-eine-kostenstelle)). Das Konto bleibt; eine
  Auslage ohne Veranstaltung, zu einer Veranstaltung, deren Reihe keine Kostenstelle hat, oder zu einer Pauschale mit eigener
  Kostenstelle (diese, seit 0.66) behält ihre Kostenstelle;
- ein Grund ist optional und kommt ins Protokoll (`expense_claim.approval_cancelled` mit der Nummer der Buchung);
- die Person bekommt eine **kurze Mail** (Paket 12c, 74B), wie bei der Freigabe – *Ihre Auslage wird noch einmal geprüft*: „Die
  Freigabe Ihrer Auslage vom 02.07.2027 über 61,70 (Bastelmaterial) wurde zurückgenommen. Die Auslage wird noch einmal geprüft; Sie
  bekommen Bescheid, sobald darüber entschieden ist.“ Der Grund steht nicht darin (er kann eine interne Notiz sein), auch keine IBAN.
  Ohne E-Mail-Adresse keine Mail.

Es gilt die Regel der Freigabe: Mit eingeschaltetem [Vier-Augen-Prinzip](#freigabe-durch-eine-zweite-person-vier-augen-prinzip) nicht
die Person, die die Auslage eingetragen hat, und nicht die, für die sie ist – ihnen zeigt Kasmin den Knopf nicht. Eine Auslage der
Eröffnung (ein Beleg von vor dem Start) hat bei der Freigabe nichts gebucht, darum wird nichts zurückgebucht; sie ist nur wieder
eingereicht. Nicht angeboten bei einer ausbezahlten Auslage (siehe [Eine Auszahlung kam zurück](#eine-auszahlung-kam-zurück-rückläufer)
und [Eine Barauszahlung irrtümlich erfasst](#eine-barauszahlung-irrtümlich-erfasst)), bei einer gespendeten und beim Rest eines
Vorschusses (er kommt aus der Abrechnung). Ein Doppelklick oder zwei Personen gleichzeitig stornieren einmal: Die Auslage wird gesperrt
und neu geprüft.

```text
 2. Juli  Beleg Kim, Bastelmaterial 61,70
14. Juli  Freigeben auf „Material“      Material 61,70 / Offene Auslagen (Kim) 61,70     freigegeben
15. Juli  Freigabe stornieren („falsches Konto“)
          heute gebucht                 Offene Auslagen (Kim) 61,70 / Material 61,70     eingereicht
15. Juli  Freigeben auf „Verpflegung“   Verpflegung 61,70 / Offene Auslagen (Kim) 61,70  freigegeben
          ─────────────────────────────────────────────────────────────────────────────
          Material 0,00, Verpflegung 61,70, Kim bekommt 61,70
```

Über REST `POST /expense-claims/{id}/cancel-approval` mit optionalem `reason`, über MCP `cancel_expense_claim_approval`. Wie das
Freigeben braucht es für jeden Token `approvals:decide` zusätzlich zu `finance:write`.

## 6. Auszahlen

- **Auszahlen** für eine Auslage oder mehrere auswählen und **Ausgewählte auszahlen**: **wie** (0.41), Bank- oder
  Kassakonto und Tag wählen (daneben steht die Periode des Tages; er muss in einer offenen Periode liegen). Die Auslagen
  werden gebucht (*Offene Auslagen* an das Bank- oder Kassakonto) und als ausbezahlt markiert.

  | Wie | Konto | Tag | Was Kasmin macht |
  |---|---|---|---|
  | *SEPA-Datei erstellen* | ein Bankkonto | bis einen Monat voraus (Ausführungstag) | bucht, lädt die SEPA-Datei herunter (unten) |
  | *Bereits überwiesen (Online-Banking)* | ein Bankkonto | höchstens heute | bucht, **keine Datei**; die Zeile des Auszugs wird später der Auszahlung zugeordnet (über IBAN und Betrag oder als Vorschlag) |
  | *Bar ausbezahlt* | ein Kassakonto | höchstens heute | bucht aus der Kassa |

  Dasselbe Recht wie bei jeder Auszahlung (*Finanzen – Bearbeiten*), dieselbe Mail an die Personen, dieselbe Prüfung: Die
  Auslagen werden gesperrt und noch einmal geprüft, ein Doppelklick oder zwei Personen gleichzeitig zahlen eine Auslage
  einmal aus. Das Vier-Augen-Prinzip gilt für die Freigabe, wie bei jeder Auszahlung. Beispiel: Kims Auslage über 61,70
  wurde am 10. Juli in der Banking-App überwiesen → *Bereits überwiesen*, *Bank*, 10. Juli: gebucht *Offene Auslagen (Kim)
  an Bank 61,70*; die Zeile des Auszugs vom 11. Juli mit Kims IBAN wird ihr automatisch zugeordnet.
- Von einem **Bankkonto** lädt Kasmin eine **SEPA-Datei** (pain.001.001.09) zum Hochladen im Online-Banking herunter:
  eine Überweisung je Auslage, oder mit *Eine Überweisung je Person* die Summe je Person. Auftraggeber ist die IBAN des
  Bankkontos (oder die IBAN der Rechnungseinstellungen) mit dem Namen der Organisation. Jede Person braucht eine IBAN
  für Erstattungen; Kasmin nennt, wem sie fehlt. Die IBAN wird bei der Auszahlung in die Auslage kopiert; die Kopie wird nach
  ihrer Aufbewahrungsfrist gelöscht, standardmäßig in der Nacht nach der Auszahlung (siehe
  [Aufbewahrung](accounting.md#aufbewahrung-von-belegen-und-iban-kopien)).
- **Zahlungscode**: für eine Auslage ein QR-Code für Banking-Apps (IBAN, Betrag und Text ausgefüllt); danach
  *Auszahlen*, um zu buchen.
- Von einem **Kassakonto** braucht es keine IBAN.
- Eine Auszahlung **gilt als bezahlt, sobald sie ausgelöst ist** – mit der SEPA-Datei, dem Zahlungscode oder dem Bargeld.
  Der Kontoauszug bestätigt sie später, ohne sie noch einmal zu buchen; eine Auslage, die nur im Online-Banking überwiesen
  wurde, wird aus der Zeile des Auszugs ausbezahlt (oder vorher mit *Bereits überwiesen*). Siehe
  [Bankabgleich](bank-reconciliation.md).

### Eine Auszahlung kam zurück (Rückläufer)

Die Bank hat eine Auszahlung nicht ausgeführt (eine SEPA-Datei nie hochgeladen, eine Überweisung abgelehnt) oder das Geld
zurückgeschickt (falsche IBAN, Konto aufgelöst). **Rückläufer: Auszahlung kam zurück** bei der ausbezahlten Auslage, mit
dem Grund, bucht sie zurück – wie *Zahlung stornieren* bei Eingangsrechnungen (0.41):

- die Auszahlung wird zurückgebucht (*Bank an Offene Auslagen* der Person) – mit dem Tag, an dem das Geld zurückkam, sonst
  dem Tag der Auszahlung, solange diese Periode offen ist; sonst mit heute;
- die Auslage ist wieder **freigegeben**: offen, ohne die kopierte IBAN, bereit zur neuen Auszahlung – korrigieren Sie
  vorher die IBAN für Erstattungen der Person, wenn sie falsch war; die neue Auszahlung kopiert die neue;
- die Person bekommt eine Mail (*Ihre Rückerstattung konnte nicht überwiesen werden*), und das Änderungsprotokoll enthält
  `expense_claim.payout_returned`.

**Zeigt der Kontoauszug die Auszahlung** (eine Zeile bestätigt sie), hat das Geld das Konto verlassen und kam als Eingang
zurück. Wählen Sie diesen unter *Zurückgekommenes Geld (Eingang)* – angeboten werden noch nicht zugeordnete Eingänge mit
dem Betrag der Auslage ab dem Tag der Auszahlung; ohne ihn wird der Rückläufer abgelehnt. Eine Zeile, die für die Auszahlung
nur **vorgeschlagen** ist, wird zuerst entschieden: Bestätigen Sie sie, wenn sie diese Auszahlung ist (sonst ordnen Sie sie
anders zu oder ignorieren sie) – bis dahin lehnt Kasmin ab, denn eine zurückgebuchte Auszahlung ließe sich ihrer Zeile nicht
mehr zuordnen. Kasmin nimmt diesen Eingang von
*Ungeklärte Zahlungen* und behält ihn in der Liste *Zahlungen* als *Rückläufer einer Auszahlung* – nicht gelöscht, damit ein
neuer Import des Auszugs ihn erkennt, statt das Geld ein zweites Mal hereinzubringen; zuordnen lässt er sich nicht mehr. Der
Ausgang bestätigt weiter die erste Auszahlung. Beide Zeilen des Auszugs sind dann in den Büchern, und die Bank stimmt weiter
mit dem Auszug:

```text
                                       Bank      Offene Auslagen (Kim)   Ungeklärte Zahlungen
 1. Juli  Auszahlung (SEPA-Datei)     −61,70       0,00
 2. Juli  Auszug −61,70 zugeordnet       –           –
 6. Juli  Auszug +61,70 importiert    +61,70                               61,70 wartet
 7. Juli  Rückläufer:
          Auszahlung zurückgebucht     +61,70      61,70 wieder offen
          (6. Juli)
          Eingang herausgenommen      −61,70                                0,00
          ─────────────────────────────────────────────────────────────────────────
          Stand                         0,00 = Auszug (−61,70 + 61,70)      0,00
12. Juli  neu ausbezahlt (neue IBAN)  −61,70       0,00        → der nächste Auszug bestätigt sie
```

**Eine Überweisung für mehrere Auslagen** (Paket 08, BK6) – *Eine Überweisung je Person* in der SEPA-Datei, oder eine Zeile des
Kontoauszugs, die für mehrere Auslagen gebucht oder zugeordnet ist: Die Bank schickt die ganze Überweisung zurück, darum bucht der
*Rückläufer* bei einer dieser Auslagen **alle** gemeinsam zurück, und das zurückgekommene Geld ist **ihre Summe**. Der Dialog nennt die
Auslagen der Überweisung und die Summe und bietet nur Eingänge über die Summe an; jede Auslage ist wieder freigegeben, jede Person bekommt
die Mail, und das Protokoll nennt die Auslagen, die gemeinsam zurückkamen. Eine Zeile des Kontoauszugs, die auch andere Buchungen
bestätigt (z. B. eine Auszahlung und Bankspesen), ist keine Überweisung nur von Auslagen: Der *Rückläufer* wird abgelehnt, bis die Zeile
zurückgesetzt ist (*Finanzen → Zahlungen → Ausgänge*). Eine Überweisung geht an **eine Person**: Bucht die Bank eine ganze SEPA-Datei
als eine Zeile mit ihrer Summe, sind die Auszahlungen der anderen Personen darin eigene Überweisungen – nur die Auslagen derselben
Person kommen gemeinsam zurück, die anderen bleiben ausbezahlt.

```text
                                    Bank      Offene Auslagen (Kim)   Ungeklärte Zahlungen
 1. Juli  Klebstoff 10,00 + Klebeband 5,00, eine Überweisung je Person
          Auszahlungen (SEPA-Datei)  −15,00       0,00
 2. Juli  Auszug −15,00 beiden Auszahlungen zugeordnet
 6. Juli  Auszug +15,00 importiert   +15,00                              15,00 wartet
 7. Juli  Rückläufer (bei „Klebeband“, Konto aufgelöst):
          beide Auszahlungen zurück  +15,00      15,00 wieder offen (10,00 + 5,00)
          Eingang herausgenommen     −15,00                               0,00
          ──────────────────────────────────────────────────────────────────────────
          Stand                      −15,00 = Auszug (−15,00 + 15,00)     0,00
```

Über REST `POST /expense-claims/{id}/return` mit `reason` und `payment` (die Antwort nennt die zurückgekommenen Auslagen in
`returned`), über MCP `return_expense_payout`. Eine Auszahlung
von vor dem Start der Buchhaltung ist nicht gebucht: Es gibt nichts zurückzubuchen. Eine **Barauszahlung** (von einem
Kassakonto) kann nicht von der Bank zurückkommen: Der *Rückläufer* wird nicht angeboten und abgelehnt (REST/MCP `422`); eine
irrtümlich erfasste Barauszahlung wird storniert, siehe [unten](#eine-barauszahlung-irrtümlich-erfasst). Eine Auslage, die versehentlich
zweimal ausbezahlt wurde, ist kein Rückläufer: siehe [Fehler korrigieren](correcting-mistakes.md).

### Eine Barauszahlung irrtümlich erfasst

Eine Auslage wurde als **bar ausbezahlt** markiert, das Geld aber nie übergeben – die falsche Auslage angehakt, oder die Person war
nicht da. **Barauszahlung stornieren** in der Zeile der ausbezahlten Auslage (Paket 08, BK8):

- die Auszahlung wird **heute** in die Gegenrichtung gebucht (*Kassa* an *Offene Auslagen* der Person; heute braucht eine offene
  Periode) – die Kassa in Kasmin hat das Geld wieder, wie die echte;
- die Auslage ist wieder **freigegeben**: offen, zum neuen Auszahlen (bar oder per Bank) oder als Spende;
- ein Grund ist optional und kommt ins Protokoll (`expense_claim.cash_payout_cancelled` mit der Nummer der Buchung);
- die Person bekommt eine **kurze Mail** (Paket 12c, 74B) – *Ihre Barauszahlung wurde storniert*: „Die Barauszahlung von 40,00 für
  Ihre Auslage vom 02.07.2027 (Busfahrkarten) wurde storniert. Die Auslage ist wieder offen; Sie bekommen das Geld erneut
  ausbezahlt.“ Ohne Grund und ohne IBAN.

Nur für eine Auszahlung von einem **Kassakonto**: Eine von einem Bankkonto, die nicht stattgefunden hat, ist ein
[Rückläufer](#eine-auszahlung-kam-zurück-rückläufer). Wie das Auszahlen gibt es Geld frei: Mit eingeschaltetem
[Vier-Augen-Prinzip](#freigabe-durch-eine-zweite-person-vier-augen-prinzip) storniert eine **zweite Person** – nicht die Person, für
die die Auslage ist, und nicht die, die die Auszahlung erfasst hat (niemand macht die eigene Auszahlung rückgängig und zahlt sie sich
noch einmal aus); ihnen zeigt Kasmin den Knopf nicht. Ein Doppelklick oder zwei Personen gleichzeitig stornieren einmal: Die Auslage
wird gesperrt und neu geprüft. Eine Auszahlung von vor dem Start der Buchhaltung ist nicht gebucht: abgelehnt.

```text
14. Juli  Auszahlen, bar (Toni)        Offene Auslagen (Kim) 40,00 / Kassa 40,00     ausbezahlt
15. Juli  Barauszahlung stornieren (Bo, „Kim war nicht da“)
          heute gebucht                Kassa 40,00 / Offene Auslagen (Kim) 40,00     freigegeben
20. Juli  Auszahlen, bar (Toni)        Offene Auslagen (Kim) 40,00 / Kassa 40,00     ausbezahlt
          ──────────────────────────────────────────────────────────────────────────
          die Kassa zählt −40,00 einmal, Kim bekommt 0,00
```

Über REST `POST /expense-claims/{id}/cancel-cash-payout` mit optionalem `reason`, über MCP `cancel_cash_payout`. Wie das Auszahlen
braucht es für jeden Token `approvals:decide` zusätzlich zu `finance:write`.

## 7. Verzicht als Spende

*Verzicht (Spende)* bei einer freigegebenen Auslage – oder *Auf Erstattung verzichten* durch die Person im Portal –
bucht den Betrag von *Offene Auslagen* an **Spenden** in der Kostenstelle des Aufwands. Aufwand und Spende gleichen sich
dort aus; die Spende bleibt bei der Person sichtbar (für eine spätere Spendenbestätigung).

Die Kostenstelle des Aufwands ist die, auf der er **jetzt** steht (Paket 15, 94A): Hat die Reihe der Veranstaltung nach der Freigabe
die Kostenstelle gewechselt und den Aufwand umgebucht, geht auch die Spende auf die neue:

```text
 auf Ferienlager A 61,70 freigegeben ─► Reihe → Ferienlager B: Material A → B ─► Verzicht: Spenden Ferienlager B −61,70
 Ferienlager A: 0,00            Ferienlager B: Material 61,70, Spenden −61,70 = 0,00
```

## 8. Vorschüsse

<a id="advances"></a>

Eine irrtümlich erfasste Rückzahlung oder Ausbuchung, oder zu viel an eine Person überwiesen: siehe [Fehler korrigieren](correcting-mistakes.md).

*Finanzen → Auslagen & Vorschüsse → Vorschüsse → Vorschuss ausgeben*: Person, Betrag, Bank- oder Kassakonto, Tag (in einer offenen Periode,
die daneben steht, wie bei *Abrechnen*) und Zweck. Die Person reicht die Belege gegen den Vorschuss ein (im Portal oder
zentral); jeder freigegebene Beleg senkt, was **offen** ist:

```text
offen = Vorschuss − freigegebene Belege − Rückzahlungen − ausgebucht
```

Was übrig bleibt, wird auf eine von drei Arten erledigt, alle in der Zeile des Vorschusses:

- **Rückzahlung erfassen** bucht, was die Person jetzt zurückgibt – einen Teil oder alles –, auf ein Bank- oder
  Kassakonto. Der Vorschuss **bleibt offen** mit dem Rest. Es gehen mehrere Rückzahlungen, jederzeit, aber nie mehr, als
  offen ist. Die optionale *Beleg-Nr.* (z. B. die Nummer im Kassabuch) ist je Vorschuss eindeutig: Versehentlich zweimal
  gespeichert, wird die Rückzahlung einmal gebucht; dieselbe Nummer mit einem anderen Betrag wird abgelehnt.
- **Abrechnen** schließt den Vorschuss, sobald alle Belege entschieden sind. Tragen Sie ein, was die Person jetzt
  zurückgibt – den ganzen Rest, weniger oder 0. Nach dem Abrechnen darf nichts offen sein:
  - ein Rest, der nicht zurückkommt, wird als Aufwand **ausgebucht**: mit einem Grund (z. B. *Beleg verloren*), auf ein
    Aufwandskonto (Vorschlag *Sonstige Ausgaben*) und eine Kostenstelle (Vorschlag die Kostenstelle des letzten Belegs
    des Vorschusses, sonst die Standard-Kostenstelle). Der Grund bleibt beim Vorschuss und steht für die Person im Portal.
    Mit eingeschaltetem [Vier-Augen-Prinzip](#freigabe-durch-eine-zweite-person-vier-augen-prinzip) bucht eine zweite Person
    aus: nicht die Person, die den Vorschuss hat, und nicht, wer ihn ausgegeben hat;
  - sind die Belege mehr als der Vorschuss, wird der Unterschied eine freigegebene Auslage der Person und wie jede andere
    ausbezahlt.
- Soll ein Rest offen bleiben, weil die Person ihn später bringt: jetzt *Rückzahlung erfassen* und später *Abrechnen* –
  nicht *Abrechnen*.

```text
Vorschuss ausgeben ── Vorschüsse (Person) ← Bank oder Kasse
        │
        ▼
Belege dagegen freigegeben ── Aufwand ← Vorschüsse (Person)        offen sinkt
        │
        ├──► Rückzahlung erfassen (jederzeit, in Teilen) ── Kasse/Bank ← Vorschüsse (Person); der Vorschuss bleibt offen
        │
        ▼
Abrechnen (alle Belege entschieden), mit dem, was jetzt zurückkommt:
        ├── danach nichts offen ───────────────────────────────────────► abgerechnet
        ├── ein Rest ist offen ── ausbuchen: Aufwand ← Vorschüsse (Person) ─► abgerechnet
        └── Belege über dem Vorschuss ── eine Auslage der Person ──────► abgerechnet, wie jede Auslage ausbezahlt
```

**Warum.** Geld von einem Ferienlager kommt selten auf einmal zurück: Die Kassa wird nach dem Ferienlager gezählt, jemand aus dem
Team zahlt den Rest eine Woche später, und manchmal geht ein Beleg verloren. Rückzahlungen in Teilen halten den Vorschuss
offen und in jedem Moment richtig; das Ausbuchen macht einen Verlust in den Büchern sichtbar, mit seinem Grund und in der
richtigen Kostenstelle, statt eines Rests, der für immer bei der Person stehen bleibt. Danach stehen die *Vorschüsse* der
Person auf 0, die offenen Posten stimmen.

**Grenzen.** Eine Rückzahlung oder eine Ausbuchung lässt sich in Kasmin nicht ändern oder rückgängig machen – prüfen Sie
den Betrag vor dem Speichern. Taucht ausgebuchtes Geld später auf, buchen Sie es mit einer eingegebenen Buchung (*Kasse* an
*Sonstige Einnahmen* oder an das Aufwandskonto der Ausbuchung, in derselben Kostenstelle). Die Person bekommt zu
Rückzahlungen und zum Abrechnen keine Mail; das Portal zeigt den Stand.

## 9. Buchungen, Schritt für Schritt

Ein Beispiel mit erfundenen Zahlen: Kim kauft Bastelmaterial fürs Ferienlager, Robin verzichtet auf das Porto, Sam
bekommt 300,00 bar für den Einkauf des Ferienlagers.

| Schritt | Soll | Haben | Betrag |
|---|---|---|---|
| Kims Auslage freigegeben | Material (Ferienlager) | Offene Auslagen (Kim) | 61,70 |
| Mit der SEPA-Datei ausbezahlt | Offene Auslagen (Kim) | Bank | 61,70 |
| Robins Auslage freigegeben | Porto (Ferienlager) | Offene Auslagen (Robin) | 18,30 |
| Robin verzichtet auf die Erstattung | Offene Auslagen (Robin) | Spenden (Ferienlager) | 18,30 |
| Vorschuss an Sam | Vorschüsse (Sam) | Kasse | 300,00 |
| Sams Beleg für Lebensmittel freigegeben | Verpflegung (Ferienlager) | Vorschüsse (Sam) | 184,50 |
| Sams Bustickets freigegeben | Fahrtkosten (Ferienlager) | Vorschüsse (Sam) | 43,00 |
| Sam gibt den Rest zurück | Kasse | Vorschüsse (Sam) | 72,50 |

Danach stehen *Offene Auslagen* und *Vorschüsse* wieder auf 0; das Ferienlager hat Kosten von 307,50 und eine Spende
von 18,30, ein Ergebnis von −289,20. Wären Sams Belege 325,00 gewesen, würden die 25,00 über dem Vorschuss eine Auslage
von Sam (*Vorschüsse* an *Offene Auslagen*, 25,00) und wie jede andere ausbezahlt (*Offene Auslagen* an *Kasse*, 25,00).

In der **Einnahmen-Ausgaben-Rechnung** (siehe [Buchhaltung](accounting.md#einnahmen-ausgaben-rechnung-geld-herein-geld-hinaus)) zählt
nur Geld. Geschieht all das in einer Periode, sind Material 61,70, Verpflegung 184,50 und Fahrtkosten 43,00 Ausgaben (289,20 – dasselbe wie
das Ergebnis oben); das gespendete Porto ist weder Ausgabe noch Einnahme, weil kein Geld floss; und der Vorschuss erscheint gar nicht: Seine
300,00 wurden zu Verpflegung und Fahrtkosten, und die 72,50, die zurückkamen, heben den Rest auf. Ein Vorschuss, der erst in der nächsten
Periode abgerechnet wird, bleibt im Jahr seiner Ausgabe unter *Vorschüsse*.

### Vorschüsse: Rückzahlung in Teilen und Ausbuchen

Derselbe Vorschuss von 300,00 bar an Sam am 1. Juli, mit den Belegen vom 8. Juli – 72,50 sind offen. Diese Beispiele sind
Tests von Kasmin.

**A – der Rest kommt in zwei Teilen zurück.**

| Tag | Schritt | Soll | Haben | Betrag | Offen |
|---|---|---|---|---|---|
| 1. Juli | Vorschuss an Sam | Vorschüsse (Sam) | Kasse | 300,00 | 300,00 |
| 8. Juli | Beleg für Lebensmittel freigegeben | Verpflegung (Ferienlager) | Vorschüsse (Sam) | 184,50 | 115,50 |
| 8. Juli | Bustickets freigegeben | Fahrtkosten (Ferienlager) | Vorschüsse (Sam) | 43,00 | 72,50 |
| 20. Juli | *Rückzahlung erfassen* 50,00 | Kasse | Vorschüsse (Sam) | 50,00 | 22,50, weiter offen |
| 27. Juli | *Abrechnen*, jetzt zurückgegeben 22,50 | Kasse | Vorschüsse (Sam) | 22,50 | 0, abgerechnet |

Eine zweite Rückzahlung von 30,00 am 21. Juli wird abgelehnt: Offen sind nur 22,50. Der Vorschuss zeigt beide
Rückzahlungen.

**B – der Rest kommt nicht zurück.** Wie A bis zum 20. Juli. Am 27. Juli ist der Beleg für Getränke über 22,50 verloren:
*Abrechnen* mit *jetzt zurückgegeben* 0 zeigt *22,50 kommen nicht zurück* und fragt nach dem Grund, dem Aufwandskonto
(*Sonstige Ausgaben*) und der Kostenstelle (*Ferienlager*, die der Belege).

| Tag | Schritt | Soll | Haben | Betrag |
|---|---|---|---|---|
| 27. Juli | Ausbuchung: *Beleg für Getränke verloren* | Sonstige Ausgaben (Ferienlager) | Vorschüsse (Sam) | 22,50 |

Die *Vorschüsse* stehen auf 0, die Kassa hat 250,00 weniger (300,00 hinaus, 50,00 zurück), und das Ferienlager hat Kosten
von 184,50 + 43,00 + 22,50 = 250,00 – genau das Geld, das weg ist. Die Einnahmen-Ausgaben-Rechnung zeigt dasselbe: Verpflegung
184,50, Fahrtkosten 43,00 und *Sonstige Ausgaben* 22,50 sind Ausgaben, unter *Vorschüsse* bleibt nichts – die Ausbuchung übernimmt
das Geld, das mit dem Vorschuss hinausging, die Rückzahlungen heben den Rest auf.

**C – ein Teil beim Abrechnen, der Rest woanders ausgebucht.** Sam bringt beim Abrechnen 70,00, und 2,50 in Münzen sind
verloren: *Abrechnen* mit 70,00 zurückgegeben bucht *Kasse* an *Vorschüsse (Sam)* 70,00 und die Ausbuchung von 2,50 auf
Konto und Kostenstelle aus dem Formular, z. B. *Verpflegung* in der Standard-Kostenstelle.

REST und MCP: siehe [REST-API](api.md) (`/expense-claims`, `/advances`, `/advances/{id}/returns`). IBANs gibt es nur maskiert.
Seit 0.40 entscheidet dasselbe Token auf beiden Wegen gleich:

- **Freigeben und Auszahlen gibt Geld frei** und braucht bei jedem Token zusätzlich zu `finance:write` den Scope
  `approvals:decide` (Q43). Eine Pauschale, die ein Token ohne ihn zuweist, wird eine Auslage, die auf die Freigabe in der
  Verwaltung wartet.
- **Einen Vorschuss ausgeben und seinen Rest ausbuchen** braucht ebenso `approvals:decide` (Paket 08, PA2): Geld geht hinaus oder wird
  als Aufwand ausgebucht. Ebenso eine Zeile des Kontoauszugs als zu viel überwiesen (ein Vorschuss) oder als Rückzahlung buchen und eine
  Rückzahlung als erledigt markieren. Eine Rückzahlung erfassen und ohne Ausbuchung abrechnen braucht nur `finance:write`. Beispiel: Ein
  Token nur mit `finance:write` bekommt für `POST /advances` `403` (*Releasing money needs the scope approvals:decide in addition to
  finance:write: handing out an advance.*); `settle_advance` mit `returned` 20,00 und ohne Rest geht, mit Rest und `write_off_reason`
  wird es abgelehnt.
- **Die SEPA-Datei** einer Auszahlung von einem Bankkonto kommt nur in `sepa_xml` zurück, wenn das Token `finance:sepa` hat,
  den ein Mensch beim Erstellen vergibt (`way` `sepa`, 0.41: ohne ihn `403`). Ohne ihn und ohne `way` wird eine Auszahlung von
  einem Bankkonto als *bereits überwiesen* erfasst (ein Mensch hat sie im Online-Banking bezahlt; ein Tag bis heute, 0.41) – eine
  Datei, die niemand hochlädt, ließe die Auslagen in Kasmin bezahlt und das Geld nie überwiesen. `way` `transferred` und `cash`
  brauchen kein `finance:sepa`.
- **Eine zurückgekommene Auszahlung zurückbuchen** (`return_expense_payout`, 0.41) braucht nur `finance:write`: Damit wird kein
  Geld freigegeben, die Auslage ist wieder freigegeben, und die neue Auszahlung braucht wieder `approvals:decide`.
- Eine **neue oder andere IBAN** einer Person (`create_expense_claim` mit `iban`) braucht bei einem Token für KI-Assistenten
  `approvals:decide`.

Beispiel: Kims Auslage über 61,70 ist freigegeben. Ein Token nur mit `finance:write` bekommt für `POST /expense-claims/pay` ein
`403`; mit `approvals:decide` wird die Auszahlung gebucht (*Offene Auslagen (Kim)* an *Bank* 61,70), ohne Datei; mit zusätzlich
`finance:sepa` enthält die Antwort auch die SEPA-Datei mit einer Überweisung über 61,70.
