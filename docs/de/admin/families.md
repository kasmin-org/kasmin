# Familien, Erziehungsberechtigte und wer zahlt

Seit 0.34 speichert Kasmin keine Familien mehr. Eine Familie ergibt sich aus den Verknüpfungen zwischen Kindern und ihren
Erziehungsberechtigten: Wer über solche Verknüpfungen zusammenhängt, gehört zu einer Familie. Jedes Kind hat genau eine
**zahlende erziehungsberechtigte Person**, und jede Person hat ihre eigene **Adresse** und ihre eigenen **Notfallkontakte**.
Ein globaler Schalter blendet für Vereine ohne Kinder alles rund um Kinder und Erziehungsberechtigte aus.

## Die Familie wird errechnet, nicht eingetragen

Kasmin folgt den Verknüpfungen *Kind ↔ Erziehungsberechtigte*. Wer von einer Person aus über solche Verknüpfungen erreichbar
ist, gehört zur selben Familie – Geschwister, Halb- und Stiefgeschwister, soweit die Verknüpfungen eingetragen sind. Es zählen
nur laufende Erziehungsberechtigungen: Eine beendete (z. B. mit dem Alter unter *Erziehungsberechtigung endet mit Alter*)
verbindet niemanden mehr.

```
  Alex ──┬── Kim                Alex ist erziehungsberechtigt für Kim und Sam,
         └── Sam ──┬── Robin    Robin für Sam und Lou.
                   │
             Lou ──┘            → Alex, Kim, Sam, Robin und Lou sind eine Familie.
                                  Pat und Max (Pat ── Max) sind eine andere.
```

Große Patchwork-Familien sind gewollt: Der Geschwisterrabatt soll Familien entlasten, und je mehr Kinder verknüpft sind, desto
mehr hilft er.

Wo die Familie verwendet wird:

| Wo | Was die Familie bewirkt |
|---|---|
| Geschwisterrabatt | alle Kinder der Familie, die an der Veranstaltung teilnehmen, zählen – egal, wer für sie zahlt – die Familie, wie sie am ersten Tag der Veranstaltung ist (eine Erziehungsberechtigung, die später endet, z. B. mit der Altersgrenze, ändert keine Rechnung mehr) |
| Warteliste | mit dem Kriterium *Vorrang* bekommt den Vorrang *Geschwister nimmt teil*, wer jemanden aus der Familie dabei hat |
| Gruppeneinteilung | „Geschwister getrennt / zusammen“ behandelt alle aus der Familie als Geschwister |
| Anmelderunden | ein Angebot je Familie mit ihren Kindern |
| Fragen „einmal pro Familie“ | beim ersten Kind beantwortet, bei Geschwistern mit **genau denselben Erziehungsberechtigten** nicht noch einmal gefragt; ein Halbgeschwister mit anderen Erziehungsberechtigten wird erneut gefragt (dessen Erziehungsberechtigte sollen nicht lesen oder überschreiben, was die andere Seite geantwortet hat) |
| Mails an Familien | eine Mail je Empfänger:in mit *ihren* Kindern (siehe [Aussendungen](mail.md#aussendungen)) |

**Warum:** Eine gespeicherte Familie musste von Hand gepflegt werden (neue:r Partner:in, getrennt lebende
Erziehungsberechtigte, ein Kind in zwei Haushalten) und stimmte oft nicht. Die Verknüpfungen werden für Portal und
Sicherheitsblatt ohnehin eingetragen; die Familie folgt daraus.

**Grenzen:** Familien ohne Verknüpfungen kennt Kasmin nicht. Zwei Geschwister, deren Erziehungsberechtigte nicht eingetragen
sind, sind zwei Familien. Eine erziehungsberechtigte Person, die nicht eingetragen ist (z. B. ohne Kontakt), verbindet niemanden.

## Wer zahlt

Jedes Kind hat genau eine zahlende Person – eine seiner laufenden Erziehungsberechtigten:

- **Voreinstellung:** wer das Kind im Portal anlegt, sonst die erste erziehungsberechtigte Person, die die Verwaltung oder der
  Import verknüpft. Meldet eine erziehungsberechtigte Person ein Kind ohne zahlende Person an, zahlt sie.
- **Ändern:** auf der Seite des Kindes – im Portal durch jede seiner Erziehungsberechtigten (*Zahlt*), in der Verwaltung im
  Abschnitt *Erziehungsberechtigte* (*Zahlt ab jetzt*), per REST `PUT /people/{id}/payer` oder MCP `set_payer`.
- **Erziehungsberechtigung endet:** Endet die Erziehungsberechtigung der zahlenden Person (oder wird sie anonymisiert), zahlt
  die nächste, in der Reihenfolge der Verknüpfung.

Wer sich selbst anmeldet oder das Alter erreicht hat, mit dem Erziehungsberechtigungen enden, zahlt selbst.

**Rechnungen:** Alles, wofür eine Person bei einer Veranstaltung zahlt, ist **eine Rechnung je Rate** – alle ihre Kinder
zusammen und die eigene Anmeldung, wenn sie selbst teilnimmt. Eine Rechnung wird nicht auf mehrere Erziehungsberechtigte
aufgeteilt. Die Rechnung trägt Name und Adresse der zahlenden Person; im Portal sieht nur sie die Rechnung.

**Guthaben** (Überzahlungen, stornierte Rechnungen) gehören der zahlenden Person der Rechnung: Sie bekommt sie zurück, oder sie
werden für ihre Rechnungen verwendet. Die Buchhaltung bucht sie wie bisher auf diese Person.

### Beispiel: eine Familie, zwei zahlende Personen

Lagerbeitrag 300,00, Geschwisterrabatt *gestaffelt* 25,00 je Position (das älteste Kind zahlt den vollen Preis). Kim (geb. 2015,
zahlt Alex), Sam (2016, zahlt Robin) und Lou (2017, zahlt Robin) sind eine Familie (siehe Zeichnung oben).

```
  Familie:      Kim (1. Kind)   Sam (2.)   Lou (3.)
  Zahlt:        Alex            Robin      Robin

  Rechnung an Alex                Rechnung an Robin
  Lagerbeitrag Kim     300,00     Lagerbeitrag Sam               300,00
                                  Geschwisterrabatt (2. Kind)    −25,00
                                  Lagerbeitrag Lou               300,00
                                  Geschwisterrabatt (3. Kind)    −50,00
  Summe                300,00     Summe                          525,00
```

Die Familie zahlt 825,00 statt 900,00 – so, als würde eine Person für alle drei zahlen. Zahlt Alex ab jetzt auch für Sam (Alex
ist erziehungsberechtigt für Sam; zahlen kann nur eine laufende erziehungsberechtigte Person des Kindes), bleiben schon
ausgestellte Rechnungen, wie sie sind (Sam wird nie doppelt verrechnet); die nächste Rate kommt für Kim und Sam auf einer Rechnung
an Alex und für Lou auf der von Robin, mit denselben Rabatten – es zählt die ganze Familie, wer auch immer zahlt.

## Adresse

Jede Person hat eine eigene Adresse (Straße, PLZ, Ort, Land mit zwei Buchstaben, z. B. AT). Sie steht auf den Rechnungen, die die
Person zahlt. Ein im Portal angelegtes Kind bekommt die Adresse der erziehungsberechtigten Person, die es anlegt; der Import gibt
die Adresse einer Zeile dem Kind und seinen neuen Erziehungsberechtigten ohne Adresse. Danach wird jede Adresse für sich geändert:

- im Portal unter *Meine Daten* (eigene Adresse) und auf der Seite jedes eigenen Kindes,
- in der Verwaltung auf der Personenseite (*Bearbeiten*),
- per REST `PATCH /people/{id}` oder MCP `update_person` (Felder `street`, `postal_code`, `city`, `country`).

Das Portal erinnert eine Person ohne Adresse, die Rechnungen zahlt oder Kinder hat.

## Notfallkontakte

Die Erziehungsberechtigten eines Kindes sind automatisch seine Notfallkontakte, mit ihren Telefonnummern und in der Reihenfolge,
die die Erziehungsberechtigten festlegen. Weitere Kontakte (Großeltern, Nachbarn …) trägt eine Person ein, und sie gehören dieser
Person; sie gelten für die Person selbst und für ihre Kinder. Jede Person kann bis zu zehn eintragen.

```
  Sicherheitsblatt von Sam
  1. Robin Ash   (erziehungsberechtigt)  +43 …   ← Reihenfolge der Erziehungsberechtigten
  2. Alex Ash    (erziehungsberechtigt)  +43 …
  3. Nachbarin   (eigener Kontakt von Sam)
  4. Oma         (von Robin eingetragen – gilt für Sam und Lou)
  5. Tante       (von Alex eingetragen – gilt für Kim und Sam)
```

Ein Kontakt, den zwei Erziehungsberechtigte beide eingetragen haben, erscheint einmal. Das Blatt von Lou zeigt Robin, Robins
Kontakte und die eigenen von Lou – nicht die von Alex, denn Alex ist nicht erziehungsberechtigt für Lou.

Wo: im Portal unter *Notfallkontakte* (eigene Kontakte und die Reihenfolge der Erziehungsberechtigten jedes eigenen Kindes), in der
Verwaltung auf der Personenseite (Abschnitt *Notfallkontakte*, mit dem Recht für Sicherheitsdaten – wie die Notfallliste), per
REST `GET/PUT /people/{id}/emergency-contacts` oder MCP `get_emergency_contacts` / `save_emergency_contacts` (Scopes
`people:read` / `people:write` und `health:read` / `health:write` mit dem Schalter *Gesundheits- und Sicherheitsdaten* des Tokens;
ein Token für KI-Assistenten nur, wenn die KI-Verarbeitung aller Daten erlaubt ist).
Die Liste *Notfallkontakte*, die Lagermappe und die Sicherheitsblätter zeigen dieselbe Reihenfolge.

## Wie viele Erziehungsberechtigte

*Administration → Organisation → Kinder und Erziehungsberechtigte → Erziehungsberechtigte pro Kind (höchstens)*, Standard **3**.
Die Zahl gilt **für jedes Kind gleich; eine Ausnahme für ein einzelnes Kind gibt es nicht**. Braucht ein Kind mehr (z. B. bei
einer Pflegefamilie), die globale Zahl erhöhen. Offene Einladungen zählen mit, bis sie angenommen werden oder ablaufen.

Erziehungsberechtigte laden im Portal weitere ein, für einige oder alle ihrer Kinder (*Weitere erziehungsberechtigte Person
einladen*); wer die Einladung annimmt, wird für die gewählten Kinder erziehungsberechtigt, soweit sie bis dahin nicht voll sind.

Immer gilt (Portal, Verwaltung, Import, REST und MCP):

- niemand ist für sich selbst oder für die eigene erziehungsberechtigte Person erziehungsberechtigt;
- wer das Alter unter *Erziehungsberechtigung endet mit Alter* erreicht hat, bekommt keine Erziehungsberechtigten;
- eine Person mit Verwaltungsrolle verknüpfen nur Administrator:innen als Kind (Erziehungsberechtigte sehen und ändern die Daten
  des Kindes im Portal).

## Eigener Zugang eines Kindes

*Administration → Organisation → Kinder und Erziehungsberechtigte → Eigener Zugang ab Alter* (6 bis 18, Standard **14**): Ab diesem
Alter darf sich ein Kind selbst anmelden ([Anmelden](login.md#kinder-und-das-mindestalter)).

- Ab dem Mindestalter gibt eine erziehungsberechtigte Person dem Kind im Portal auf der Seite des Kindes eine eigene Anmelde-Adresse.
  Das Kind bekommt sofort eine Anmeldemail; seine erste Anmeldung bestätigt die Adresse. Die Adresse darf keine sein, mit der sich
  schon eine andere Person anmeldet – eine gemeinsame Familienadresse bleibt bei der erziehungsberechtigten Person.
- Ein Kind mit eigenem Zugang liest seine Formulare, auch das Sicherheitsblatt, ändert sie aber nicht. Anmeldungen, die seine
  Erziehungsberechtigten gemacht haben, storniert es nicht, ihre Antworten ändert es nicht, und auf einen dafür angebotenen Platz
  antwortet es nicht (seine eigenen Anmeldungen ändert es weiterhin). Die Erziehungsberechtigten sehen und erledigen weiterhin
  alles dafür.
- Vor dem Mindestalter kann sich das Kind nicht anmelden, auch nicht mit einer Anmelde-Adresse. **Die Verwaltung kann es für ein
  Kind erlauben**: *Anmeldung vor dem Mindestalter erlauben* auf der Seite der Person (*Personen – Bearbeiten*), mit einer Warnung,
  dass das von der globalen Einstellung abweicht; *Frühe Anmeldung zurücknehmen* meldet das Kind überall ab. Beides steht im
  Audit-Protokoll. Erziehungsberechtigte können es nicht erlauben.
- Das Mindestalter ist am Geburtstag erreicht; ein Kind ohne Geburtsdatum gilt als alt genug.

Beispiel: Mindestalter 14, Kim ist 12. Die Erziehungsberechtigten können Kim noch keine eigene Anmelde-Adresse geben. Die Verwaltung
trägt `kim@example.org` mit *Verwendung → Anmeldung* ein und erlaubt die frühe Anmeldung: Kim meldet sich mit 12 an. Ab dem 14.
Geburtstag spielt die Ausnahme keine Rolle mehr.

## Schalter „Kinder und Erziehungsberechtigte verwenden“

*Administration → Globale Einstellungen → Kinder und Erziehungsberechtigte* (nur Administrator:innen), Standard **an**. Für einen
Verein ohne Kinder (z. B. historische Nachstellung, Kleingartenverein) ist Kasmin damit eine normale Vereinsverwaltung. Die
[Vorlage](installation.md#vorlagen) *Verein ohne Kinder* der Installation schaltet ihn aus.

| Bereich | Solange der Schalter aus ist |
|---|---|
| Personen | keine Abschnitte *Erziehungsberechtigte* und *Kinder* auf der Personenseite, keine Filter dafür, kein „zahlt“ |
| Einstellungen | *Erziehungsberechtigte pro Kind*, *Eigener Zugang ab Alter*, *Erziehungsberechtigung endet mit Alter* und die Hinweise zum Geschlecht eines Kindes sind ausgeblendet (die Werte bleiben) |
| Portal | keine Kinder, kein *Kind hinzufügen*, keine Einladung von Erziehungsberechtigten; die Startseite zeigt die eigenen Anmeldungen, Daten, Rechnungen und Auslagen; die eigenen Notfallkontakte bleiben |
| Veranstaltungen | „Wer meldet an“ bietet nur *die Person* und *nur das Team*; kein Geschwisterrabatt und kein „zählt als Geschwister“; Einteilungen ohne Geschwister-Option; der Vorrang *Geschwister nimmt teil* wird nicht gesetzt |
| Automationen | *Hinweis, wenn ein Kind ein Alter erreicht* plant nichts; *Saison starten (wiederkehrende Kinder übernehmen)* schlägt keinen Wechsel in die nächste Rolle vor (z. B. Nachwuchs-Betreuung) |
| Mails | keine Auswahl „Erziehungsberechtigte / Person / beide“ in Vorlagen und Aussendungen – alles geht an die Person |
| Import | Zeilen mit Spalten für Erziehungsberechtigte werden mit Meldung abgelehnt |
| REST / MCP | Erziehungsberechtigte hinzufügen antwortet 422 „Kinder und Erziehungsberechtigte werden nicht verwendet“ |
| Listen | Kontaktspalten zeigen Telefon und E-Mail der Person selbst (es gibt keine Erziehungsberechtigten) |
| Formulare | jede Person füllt ihre Formulare selbst aus, auch das Sicherheitsblatt (siehe [Formulare](forms.md#für-kinder-für-erwachsene-oder-für-alle)); Formulare *für Kinder* gelten für niemanden |

Was bleibt: Geburtsdatum und Alter, Altersgrenzen je Rolle, Geburtstagsliste, Teilnahmebestätigung, Gesundheitsfragen und
vertrauliche Listen, Warteliste, Einteilungen, Bus.

**Ausschalten** geht nur, solange niemand eine laufende erziehungsberechtigte Person hat; sonst sagt die Seite (und die API), wie
viele Verknüpfungen es noch gibt – diese zuerst auf den Personenseiten beenden. **Einschalten** geht immer. Es wird nichts
gelöscht; beide Änderungen stehen im Audit-Protokoll. REST: `GET/PATCH /settings` mit `use_children` (Scope `settings:write`),
MCP `get_settings` / `update_settings`.

## Update von 0.33 (BREAKING)

Das Update wandelt jede Familie einmal um (so gut es geht):

1. die Erziehungsberechtigten der Familie werden Erziehungsberechtigte ihrer Kinder (beendete bleiben beendet);
2. die Rechnungsempfänger:in zahlt für die Kinder, sonst die erste erziehungsberechtigte Person;
3. die Adresse der Familie geht an jedes Mitglied ohne eigene Adresse;
4. die weiteren Notfallkontakte gehen an die Rechnungsempfänger:in (oder die erste erziehungsberechtigte Person) und gelten damit
   für die Kinder;
5. Guthaben der Familie gehören der zahlenden Person ihrer letzten Rechnung; Antworten „einmal pro Familie“ gehen an ein Kind, das
   teilnimmt;
6. *Erziehungsberechtigte pro Familie* 5 (der alte Standard) wird *pro Kind* 3; der Platzhalter `{{ family.name }}` in
   Mailvorlagen wird `{{ recipient.last_name }}`.

Danach gibt es keine Familien mehr, kein Menü *Familien*, keine REST-Endpunkte `/households` und keine MCP-Werkzeuge
`*_household*`. Eine Familie, die sich nicht umwandeln lässt, wird übersprungen; das Update bricht nicht ab.
