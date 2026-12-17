# Kinder und ihre erziehungsberechtigte Person

Seit 0.44 hat jedes Kind in Kasmin **genau eine erziehungsberechtigte Person**. Sie meldet das Kind an, zahlt für es, ändert
seine Daten und sein Sicherheitsblatt und sieht es im Portal. Hat ein Kind im Leben zwei Erziehungsberechtigte, ist in Kasmin
nur eine davon seine erziehungsberechtigte Person; die andere ist ein **Notfallkontakt** des Kindes (Name, Beziehung, Telefon,
E-Mail-Adresse) – ohne Zugang zum Kind. Kasmin speichert keine Familien: Eine Familie ist eine erziehungsberechtigte Person mit
ihren Kindern. Ein globaler Schalter blendet für Vereine ohne Kinder alles rund um Kinder und Erziehungsberechtigte aus.

```
  Alex Ash ──┬── Kim (12)          Alex ist die erziehungsberechtigte Person von Kim und Sam:
  (meldet    └── Sam (9)           meldet an, zahlt, ändert Daten und Sicherheitsblätter,
   sich an, zahlt)                 sieht beide im Portal.

  Robin Birch ··· Notfallkontakt von Kim und von Sam (Name, Telefon, E-Mail) –
                  kein Zugang zu den Kindern, keine Rechnungen
```

## Die erziehungsberechtigte Person eines Kindes

| Was | Wer |
|---|---|
| Meldet das Kind zu Veranstaltungen an, beantwortet die Fragen, storniert | die erziehungsberechtigte Person |
| Bekommt und bezahlt die Rechnungen für das Kind, ihr gehören seine Guthaben | die erziehungsberechtigte Person |
| Ändert Daten, Adresse, Formulare und Sicherheitsblatt des Kindes | die erziehungsberechtigte Person |
| Sieht das Kind im Portal (Anmeldungen, Rechnungen, Formulare) | die erziehungsberechtigte Person – und ab dem Mindestalter für einen eigenen Zugang das Kind selbst |
| Wird im Notfall angerufen | zuerst die erziehungsberechtigte Person, dann die Notfallkontakte des Kindes (z. B. die andere erziehungsberechtigte Person) |
| Ändert, wer die erziehungsberechtigte Person ist | **nur die Verwaltung** (siehe [Erziehungsberechtigte Person wechseln](#erziehungsberechtigte-person-wechseln)) |

Wo die erziehungsberechtigte Person festgelegt wird:

- **Portal:** Wer ein Kind hinzufügt (*Kind hinzufügen*), ist seine erziehungsberechtigte Person.
- **Verwaltung:** auf der Personenseite des Kindes, Abschnitt *Erziehungsberechtigte Person* – *Erziehungsberechtigte Person
  festlegen*, solange es keine hat, *Erziehungsberechtigte Person wechseln*, solange es eine hat, *Erziehungsberechtigung
  beenden*. Auf der Seite einer erwachsenen Person verknüpft *Kind hinzufügen* (Abschnitt *Kinder*) eine Person ohne
  erziehungsberechtigte Person als Kind.
- **Import:** die erste erziehungsberechtigte Person einer Zeile (`guardian1_…`); eine zweite (`guardian2_…`) wird
  Notfallkontakt des Kindes (siehe [Import](import.md)).
- **REST und MCP:** `POST /people/{id}/guardians` / `add_guardian` für ein Kind ohne erziehungsberechtigte Person,
  `PUT /people/{id}/guardian` / `change_guardian` zum Wechseln, `DELETE /people/{id}/guardians/{guardian}` /
  `end_guardianship`, `GET /people/{id}/guardians` / `list_guardians` (siehe [API](api.md)).

Regeln, die immer gelten (Portal, Verwaltung, Import, REST und MCP):

- ein Kind hat höchstens eine laufende erziehungsberechtigte Person – eine zweite wird abgelehnt mit *Das Kind hat schon eine
  erziehungsberechtigte Person (…). Jedes Kind hat genau eine; wechseln kann sie nur die Verwaltung auf der Seite des
  Kindes.*;
- niemand ist seine eigene erziehungsberechtigte Person oder die seiner eigenen erziehungsberechtigten Person;
- wer *Erziehungsberechtigung endet mit Alter* (Standard 18) erreicht hat, bekommt keine erziehungsberechtigte Person; an
  diesem Geburtstag endet die Erziehungsberechtigung von selbst, und beide werden benachrichtigt;
- eine Person mit Verwaltungsrolle verknüpfen nur Administrator:innen als Kind (eine erziehungsberechtigte Person sieht und
  ändert die Daten des Kindes im Portal);
- zwei Einträge eines Kindes mit unterschiedlicher erziehungsberechtigter Person werden nicht als doppelte Einträge zusammengeführt –
  zuerst eine Erziehungsberechtigung beenden oder wechseln.

**Warum nur eine?** In der Praxis meldet eine Person an und zahlt, und alles andere folgte daraus: wer die Rechnung bekommt,
wessen Kinder als Geschwister zählen, wer die Fragen „einmal pro Familie“ beantworten darf, in welcher Reihenfolge die
Erziehungsberechtigten angerufen werden. Zwei gleichberechtigte Erziehungsberechtigte brauchten für all das Regeln – wer zahlt (und dass die andere
Person das nicht unbemerkt ändert), Einladungen und eine Höchstzahl je Kind, Antworten nur zwischen Kindern mit denselben
Erziehungsberechtigten, Patchwork-Familien über mehrere Haushalte. Kasmin war von Anfang an für eine verantwortliche Person
gedacht; 0.44 setzt das um. Die andere erziehungsberechtigte Person steht weiter auf dem Sicherheitsblatt, wo es im Notfall zählt.

## Die Familie: eine erziehungsberechtigte Person und ihre Kinder

Kasmin speichert keine Familien. Eine Familie ist eine erziehungsberechtigte Person mit den Kindern, für die sie
erziehungsberechtigt ist; eine Person ohne erziehungsberechtigte Person ist eine eigene Familie (mit ihren Kindern, falls sie
welche hat). Es zählen nur laufende Erziehungsberechtigungen.

```
  Alex ──┬── Kim                 Familie „Alex“: Alex, Kim, Sam
         └── Sam
  Robin ──── Lou                 Familie „Robin“: Robin, Lou   (Lou ist kein Geschwister von Sam)
  Pat                            Familie „Pat“: Pat allein
```

Halb- und Stiefgeschwister mit unterschiedlicher erziehungsberechtigter Person sind verschiedene Familien – auch wenn sie
zusammenleben. Sollen sie als Geschwister zählen (z. B. für den Geschwisterrabatt), gibt die Verwaltung ihnen dieselbe
erziehungsberechtigte Person.

Wofür die Familie verwendet wird:

| Wo | Was die Familie bewirkt |
|---|---|
| Geschwisterrabatt | es zählen die Kinder derselben erziehungsberechtigten Person, die an der Veranstaltung teilnehmen – so, wie die Familie am ersten Tag der Veranstaltung war (eine Erziehungsberechtigung, die später endet oder wechselt, ändert keine Rechnung mehr) |
| Warteliste | mit dem Kriterium *Vorrang* bekommt den Vorrang *Geschwister nimmt teil*, wessen Geschwister (gleiche erziehungsberechtigte Person) teilnimmt |
| Gruppeneinteilung | „Geschwister trennen / zusammen“ behandelt die Kinder derselben erziehungsberechtigten Person als Geschwister |
| Anmelderunden | ein Angebot je Familie, mit ihren Kindern |
| Fragen „einmal pro Familie“ | für das erste Kind einer erziehungsberechtigten Person beantwortet, für ihre weiteren Kinder in der Veranstaltung nicht noch einmal gefragt |
| Mails an Familien | eine Mail je Empfänger:in mit ihren Kindern (siehe [Aussendungen](mail.md#aussendungen)) |

## Wer zahlt

Die erziehungsberechtigte Person eines Kindes zahlt für es. Es gibt nichts zu wählen: Wer ein Kind anmeldet, ist seine
erziehungsberechtigte Person, also gehen die Rechnungen an die Person, die angemeldet hat.

- Wer sich selbst anmeldet, keine erziehungsberechtigte Person hat oder das Alter erreicht hat, mit dem Erziehungsberechtigungen
  enden, zahlt selbst.
- **Rechnungen:** Alles, was eine Person bei einer Veranstaltung zahlt, ist **eine Rechnung je Rate** – alle ihre Kinder
  zusammen und ihre eigene Anmeldung, wenn sie selbst teilnimmt. Die Rechnung trägt Name und Adresse der zahlenden Person; im
  Portal sieht sie nur diese.
- **Guthaben** (Überzahlungen, stornierte Rechnungen) gehören der zahlenden Person der Rechnung: Sie werden ihr zurück
  angeboten und für ihre Rechnungen verwendet. Die Buchhaltung bucht sie auf die zahlende Person.

### Beispiel: eine erziehungsberechtigte Person, drei Kinder

Teilnahmebeitrag 300,00, Geschwisterrabatt *gestaffelt* 25,00 je Position (das älteste Kind zahlt den vollen Preis). Alex ist
erziehungsberechtigt für Kim (geboren 2015), Sam (2016) und Lou (2017); Robin für Max (2016).

```
  Rechnung an Alex                       Rechnung an Robin
  Teilnahmebeitrag Kim         300,00    Teilnahmebeitrag Max     300,00
  Teilnahmebeitrag Sam         300,00    Summe                    300,00
  Geschwisterrabatt (2.)       −25,00
  Teilnahmebeitrag Lou         300,00    Max ist Robins einziges Kind: kein Rabatt,
  Geschwisterrabatt (3.)       −50,00    auch wenn Max und Sam Halbbrüder sind
  Summe                        825,00    (andere erziehungsberechtigte Person, andere Familie).
```

## Erziehungsberechtigte Person wechseln

Nur die Verwaltung wechselt die erziehungsberechtigte Person eines Kindes – eine erziehungsberechtigte Person kann ein Kind
nicht weitergeben, und niemand kann es im Portal übernehmen. Niemand außer **Administrator:innen** kann **sich selbst** zur erziehungsberechtigten Person eines
Kindes machen – in der Verwaltung und im Import (für REST und MCP haben ohnehin nur Administrator:innen Tokens): Die
erziehungsberechtigte Person sieht das Sicherheitsblatt des Kindes im Portal, auch ohne Recht auf Sicherheitsdaten. Im Portal
legt eine Person weiterhin ihr eigenes neues Kind an. Auf der Personenseite des Kindes, Abschnitt *Erziehungsberechtigte
Person*: *Erziehungsberechtigte Person wechseln*, die neue Person wählen, bestätigen. Dasselbe mit REST
`PUT /people/{id}/guardian` (`guardian` = ID der neuen erziehungsberechtigten Person, Scope `people:write`) und MCP
`change_guardian`; beide antworten mit der neuen erziehungsberechtigten Person und dem Tag, ab dem sie gilt.

Was dabei passiert:

1. Die Erziehungsberechtigung der bisherigen Person endet **gestern**, die neue gilt **ab heute**. Beide Personen bleiben; die
   bisherige behält ihren Zugang, ihre Daten und ihre anderen Kinder.
2. Das Kind und seine **künftigen Rechnungen** gehen an die neue erziehungsberechtigte Person: die nächste Rate, der nächste
   Rechnungslauf, der nächste Mitgliedsbeitrag. **Bereits ausgestellte Rechnungen bleiben** bei der bisherigen Person – auch
   ihre Zahlungen und Guthaben. Ein Kind, das schon auf einer gültigen Rechnung einer Rate steht, wird nicht doppelt verrechnet.
3. Ab heute sieht die neue erziehungsberechtigte Person das Kind im Portal; die bisherige nicht mehr.
4. Der Wechsel steht im **Audit-Protokoll** (*guardian.changed*, mit alter und neuer Person und woher er kam: Verwaltung,
   REST oder MCP).

Beispiel: Kims erziehungsberechtigte Person ist Alex. Am 15. März wechselt die Verwaltung zu Robin. Das Ferienlager (1.–8. August)
hat zwei Raten: Die Anzahlung ging am 1. Februar an Alex, die Restzahlung wird am 1. Juni verrechnet.

```
  1. Feb           15. Mär                   1. Jun             1. Aug
  │ Anzahlung      │ Wechsel: Alex → Robin   │ Restzahlung      │ Ferienlager
  │ an Alex        │ (Alex endet 14. Mär,    │ an Robin         │
  │ 100,00         │  Robin ab 15. Mär)      │ 200,00           │
  ▼                ▼                         ▼                  ▼
  bleibt bei Alex (ausgestellt)              folgt der neuen erziehungsberechtigten Person
```

Der Geschwisterrabatt zählt die Familie am ersten Tag der Veranstaltung (1. August): Kim ist dann ein Kind von Robin, also
zählen Robins andere teilnehmende Kinder als Geschwister – Alex' Kinder nicht mehr. Hätte die Veranstaltung schon vor dem
Wechsel begonnen, zählte Kim für diese Veranstaltung noch zur Familie von Alex.

**Eine ausgestellte Rechnung bleibt genau so, wie sie ausgestellt wurde.** Die Rechnungsprüfung (*Korrekturvorschläge*)
vergleicht eine vor der Veranstaltung ausgestellte Rechnung mit der Familie am **Tag der Ausstellung**: Ein späterer Wechsel der
erziehungsberechtigten Person schlägt keine Korrektur vor. Beispiel: Alex hat Kim und Sam; die Restzahlung ist an Alex
ausgestellt (Kim 350,00, Sam 330,00 mit Geschwisterrabatt). Danach wechselt die Verwaltung Sam zu Robin. Alex' Rechnung bleibt
bei 680,00 – kein Vorschlag; die nächsten Rechnungen zählen Sam zur Familie von Robin. Eine Stornierung, ein neues Kind oder ein
neuer Preis schlägt weiterhin eine Korrektur vor (storniert Sam, wird Alex' Rechnung 350,00).

Damit die bisherige Person im Notfall erreichbar bleibt, sie als Notfallkontakt des Kindes eintragen (siehe unten).

## Adresse

Jede Person hat eine eigene Adresse (Straße, Postleitzahl, Ort, Land als ISO-Code, z. B. AT). Sie steht auf den
Rechnungen, die die Person zahlt. Ein im Portal hinzugefügtes Kind bekommt die Adresse seiner erziehungsberechtigten Person;
der Import gibt die Adresse einer Zeile dem Kind und seiner neuen erziehungsberechtigten Person, falls diese keine hat; danach
wird jede Adresse für sich geändert:

- im Portal unter *Meine Daten* (eigene Adresse) und auf der Seite jedes eigenen Kindes,
- in der Verwaltung auf der Personenseite (*Bearbeiten*),
- mit REST `PATCH /people/{id}` oder MCP `update_person` (Felder `street`, `postal_code`, `city`, `country`).

Das Portal erinnert eine Person ohne Adresse, die Rechnungen zahlt oder Kinder hat.

## Notfallkontakte

Die erziehungsberechtigte Person eines Kindes ist automatisch sein erster Notfallkontakt, mit ihren Telefonnummern und ihrer
E-Mail-Adresse. Weitere Kontakte haben Name, Beziehung, Telefonnummer und – wahlweise – eine E-Mail-Adresse und gehören der
Person, für die sie eingetragen sind:

- Kontakte des **Kindes selbst** – z. B. die **andere erziehungsberechtigte Person** – gelten nur für dieses Kind;
- Kontakte der **erziehungsberechtigten Person** (Großeltern, Nachbarn …) gelten für sie und alle ihre Kinder.

Eine Person kann bis zu zehn haben. Auf dem Sicherheitsblatt:

```
  Sicherheitsblatt von Kim
  1. Alex Ash      (erziehungsberechtigt)  +43 …   alex@…   ← automatisch
  2. Robin Birch   (erziehungsberechtigt)  +43 …   robin@…  ← Kontakt nur von Kim
  3. Oma           (Großmutter)            +43 …            ← von Alex eingetragen, für alle Kinder von Alex
```

Sams Blatt zeigt Alex, Sams eigene Kontakte und die Oma – Robin nur, wenn Robin auch für Sam eingetragen ist (oder bei Alex,
dann für alle Kinder von Alex). Ein doppelt eingetragener Kontakt erscheint einmal.

Wo: im Portal unter *Notfallkontakte* – die eigenen Kontakte der erziehungsberechtigten Person (*Für mich und alle meine
Kinder*) und die Kontakte jedes eigenen Kindes (*Nur für Kim*); in der Verwaltung auf der Personenseite (Abschnitt
*Notfallkontakte*, mit dem Recht für Sicherheitsdaten – wie die Notfallliste); mit REST `GET/PUT /people/{id}/emergency-contacts`
oder MCP `get_emergency_contacts` / `save_emergency_contacts` (Felder `name`, `relation`, `phone`, `email`, `note`; Scopes
`people:read` / `people:write` und `health:read` / `health:write` mit dem Schalter *Gesundheits- und Sicherheitsdaten* des
Tokens; ein Token für KI-Assistenten nur, solange die KI-Verarbeitung aller Daten erlaubt ist). Name und Telefon sind Pflicht,
die E-Mail-Adresse ist freiwillig. Die Listen *Notfallkontakte*, die Mappe der Veranstaltung und die Sicherheitsblätter zeigen dieselbe
Reihenfolge.

**Die Notiz zu einem Kontakt ist nur für die Verwaltung** (P44, Paket 09): Sie wird auf der Personenseite oder über REST/MCP
(`note`) eingetragen und im Portal nie gezeigt – weder auf der Seite *Notfallkontakte* noch im Sicherheitsblatt. Speichert die
erziehungsberechtigte Person die Kontakte im Portal, behält jeder Kontakt seine Notiz: die des gespeicherten Kontakts mit gleichem
Namen und gleicher Telefonnummer, sonst mit gleichem Namen, sonst mit gleicher Telefonnummer. Beispiel: Das Büro notiert bei der
Oma „nur nachmittags erreichbar“; Alex ändert im Portal die Telefonnummer der Oma – die Notiz bleibt, und Alex sieht sie nie. Eine
aus dem Portal geschickte Notiz wird nicht übernommen.

**Ein Kontakt ohne Telefonnummer wird danach gefragt** (Review 0.44, 10A; Paket 09). Die Telefonnummer bleibt Pflicht. Früher
ohne Nummer angelegte Kontakte – z. B. die andere erziehungsberechtigte Person nur mit E-Mail-Adresse aus der Umstellung auf
eine erziehungsberechtigte Person in 0.44 – zeigen auf der Seite *Notfallkontakte* beim Feld *Bitte Telefonnummer ergänzen: Ein
Notfallkontakt braucht eine.*, und die Startseite des Portals nennt die Aufgabe *Bitte Telefonnummer des Notfallkontakts Robin
Birke ergänzen*. Beim nächsten Speichern ist die Nummer nötig; die E-Mail-Adresse bleibt.

**Ein aus einer Person entstandener Kontakt bleibt mit ihr verknüpft** (Review 0.44, 8B; Paket 09): die andere
erziehungsberechtigte Person, als ein Kind genau eine erziehungsberechtigte Person bekam (das Update verknüpft solche Kontakte:
eine frühere erziehungsberechtigte Person des Kindes mit genau dem Namen des Kontakts, sonst genau eine Person mit dessen
E-Mail-Adresse und Namen). Speichern der Kontakte behält die Verknüpfung beim Kontakt mit gleichem Namen oder gleicher
E-Mail-Adresse. Die **Kopie der Daten** dieser Person nennt, wo sie Notfallkontakt ist (`emergency_contact_of`: Kind, Name,
Beziehung, Telefon, E-Mail-Adresse). Wird die Person **anonymisiert**, wird der Kontakt beim Kind entfernt – er nennte jemanden,
den es nicht mehr gibt –, und die Verwaltung bekommt einen Hinweis (Benachrichtigung *Sicherheitsblätter*, ohne den Namen der
anonymisierten Person): *Ein Notfallkontakt von Kim Esche wurde entfernt: Die Person wurde anonymisiert. Bitte bei Alex Esche
(erziehungsberechtigt) einen anderen erfragen.*

Seit Paket 02c pflegt die erziehungsberechtigte Person die Kontakte auch **im Sicherheitsblatt selbst**, als nummerierte Liste: als
Nummer 1 sie selbst (fest), dann die Kontakte des Kindes und ihre eigenen, mit *Gilt für alle meine Kinder*, um zu wählen, wem ein Kontakt
gehört (sichtbar bei zwei oder mehr Kindern). Die **Beziehung** ist eine Auswahl mit Vorschlägen (*erziehungsberechtigt, Großeltern,
Verwandte, Bekannte, Nachbar:in*) und freier Eingabe – im Portal, auf der Personenseite und im Blatt; REST und MCP schicken weiter
einen Text. Die E-Mail-Adresse ist freiwillig; ihr Hilfetext sagt, wozu sie nützt: *Nur nötig, damit die Person eine Datenauskunft
(DSGVO) ohne Ausweis anfordern kann.* Einzelheiten: [Formulare – im Sicherheitsblatt](forms.md#im-sicherheitsblatt-paket-02c).

## Eigener Zugang eines Kindes

*Administration → Organisation → Kinder und Erziehungsberechtigte → Eigener Zugang ab Alter* (6 bis 18, Standard **14**): Ab diesem
Alter darf sich ein Kind selbst anmelden ([Anmelden](login.md#kinder-und-das-mindestalter)).

- Ab dem Mindestalter gibt die erziehungsberechtigte Person dem Kind im Portal auf der Seite des Kindes eine eigene
  Anmelde-Adresse. Das Kind bekommt sofort eine Anmeldemail; seine erste Anmeldung bestätigt die Adresse. Die Adresse darf keine
  sein, mit der sich schon eine andere Person anmeldet – eine gemeinsame Familienadresse bleibt bei der erziehungsberechtigten
  Person.
- Ein Kind mit eigenem Zugang liest seine Formulare, auch das Sicherheitsblatt, ändert sie aber nicht. Anmeldungen, die seine
  erziehungsberechtigte Person gemacht hat, storniert es nicht, ihre Antworten ändert es nicht, und auf einen dafür angebotenen
  Platz antwortet es nicht (seine eigenen Anmeldungen ändert es weiterhin). Die erziehungsberechtigte Person sieht und erledigt
  weiterhin alles dafür.
- Vor dem Mindestalter kann sich das Kind nicht anmelden, auch nicht mit einer Anmelde-Adresse. **Die Verwaltung kann es für ein
  Kind erlauben**: *Anmeldung vor dem Mindestalter erlauben* auf der Seite der Person (*Personen – Bearbeiten*), mit einer Warnung,
  dass das von der globalen Einstellung abweicht; *Frühe Anmeldung zurücknehmen* meldet das Kind überall ab. Beides steht im
  Audit-Protokoll. Erziehungsberechtigte können es nicht erlauben.
- Das Mindestalter ist am Geburtstag erreicht; ein Kind ohne Geburtsdatum gilt als alt genug.

Beispiel: Mindestalter 14, Kim ist 12. Alex kann Kim noch keine eigene Anmelde-Adresse geben. Die Verwaltung trägt
`kim@example.org` als E-Mail-Adresse von Kim ein und erlaubt die frühe Anmeldung: Kim meldet sich mit 12 an. Ab dem 14.
Geburtstag spielt die Ausnahme keine Rolle mehr.

## Schalter „Kinder und Erziehungsberechtigte verwenden“

*Administration → Globale Einstellungen → Kinder und Erziehungsberechtigte* (nur Administrator:innen), Standard **an**. Für einen
Verein ohne Kinder (z. B. historische Nachstellung, Kleingartenverein) ist Kasmin damit eine normale Vereinsverwaltung. Die
Installation ohne das Häkchen *Mit Kindern* ([Vorlagen](../operations/installation.md#vorlagen)) schaltet ihn aus. Ist er an,
steht darunter **Kinder-Inhalte anlegen**: legt das Sicherheitsblatt, die Mitgliedsarten, Automationen und das Ferienlager mit
Geschwisterrabatt an, die eine Installation mit Kindern hätte – nur, was noch fehlt.

| Bereich | Solange der Schalter aus ist |
|---|---|
| Personen | keine Abschnitte *Erziehungsberechtigte Person* und *Kinder* auf der Personenseite, keine Filter dafür |
| Einstellungen | *Eigener Zugang ab Alter*, *Erziehungsberechtigung endet mit Alter* und die Hinweise zum Geschlecht eines Kindes sind ausgeblendet (die Werte bleiben) |
| Portal | keine Kinder, kein *Kind hinzufügen*; die Startseite zeigt die eigenen Anmeldungen, Daten, Rechnungen und Auslagen; die eigenen Notfallkontakte bleiben |
| Veranstaltungen | „Wer meldet an“ bietet nur *die Person* und *nur das Team*; kein Geschwisterrabatt und kein „zählt als Geschwister“; Einteilungen ohne Geschwister-Option; der Vorrang *Geschwister nimmt teil* wird nicht gesetzt |
| Automationen | *Hinweis, wenn ein Kind ein Alter erreicht* plant nichts; *Saison starten (wiederkehrende Kinder übernehmen)* schlägt keinen Wechsel in die nächste Rolle vor (z. B. Nachwuchs-Betreuung) |
| Mails | keine Auswahl „Erziehungsberechtigte Person / Person / beide“ in Vorlagen und Aussendungen – alles geht an die Person |
| Import | Zeilen mit Spalten für Erziehungsberechtigte werden mit Meldung abgelehnt |
| REST / MCP | eine erziehungsberechtigte Person festlegen oder wechseln antwortet 422 „Kinder und Erziehungsberechtigte werden nicht verwendet“ |
| Listen | Kontaktspalten zeigen Telefon und E-Mail der Person selbst (es gibt keine Erziehungsberechtigten) |
| Formulare | jede Person füllt ihre Formulare selbst aus, auch das Sicherheitsblatt (siehe [Formulare](forms.md#für-kinder-für-erwachsene-oder-für-alle)); Formulare *für Kinder* gelten für niemanden |

Was bleibt: Geburtsdatum und Alter, Altersgrenzen je Rolle, Geburtstagsliste, Teilnahmebestätigung, Gesundheitsfragen und
vertrauliche Listen, Warteliste, Einteilungen, Bus.

**Ausschalten** geht nur, solange niemand eine laufende erziehungsberechtigte Person hat; sonst sagt die Seite (und die API), wie
viele Verknüpfungen es noch gibt – diese zuerst auf den Personenseiten beenden. **Einschalten** geht immer. Es wird nichts
gelöscht; beide Änderungen stehen im Audit-Protokoll. REST: `GET/PATCH /settings` mit `use_children` (Scope `settings:write`),
MCP `get_settings` / `update_settings`.

## Was 0.44 entfernt hat, und warum

| Entfällt | Stattdessen | Warum |
|---|---|---|
| Mehrere Erziehungsberechtigte je Kind, Einstellung *Erziehungsberechtigte pro Kind (höchstens)* (`max_guardians`) | genau eine; die andere erziehungsberechtigte Person ist Notfallkontakt | eine Person ist verantwortlich; keine Höchstzahl, keine Ausnahmen |
| Wahl der zahlenden erziehungsberechtigten Person (*Zahlt*, *Zahlt ab jetzt*, REST `PUT /people/{id}/payer`, MCP `set_payer`, `payer` und `legal_guardians` einer Person in der API) | die erziehungsberechtigte Person zahlt; die Person hat `legal_guardian` | niemand kann eine andere Person unbemerkt zahlen lassen (Review 0.34, Nr. 38) |
| Einladungen weiterer Erziehungsberechtigter im Portal und ihre Links | die Verwaltung wechselt die erziehungsberechtigte Person | kein Zugang zu einem Kind über eine Einladung |
| Vorschlag der anderen Erziehungsberechtigten beim Hinzufügen eines Kindes | – | es gibt keine |
| Reihenfolge der Erziehungsberechtigten als Notfallkontakte | die erziehungsberechtigte Person zuerst, dann die Kontakte in ihrer Reihenfolge | eine Person hat keine Reihenfolge |
| Antworten „einmal pro Familie“ nur zwischen Kindern mit genau denselben Erziehungsberechtigten | geteilt zwischen den Kindern derselben erziehungsberechtigten Person | das ist jetzt die Familie |
| Patchwork-Familien über mehrere Erziehungsberechtigte (wer verbunden ist, ist eine Familie) | eine erziehungsberechtigte Person und ihre Kinder | die Familie folgt aus einer Verknüpfung, nicht aus einer Kette |
| Minderjährige nennen in einem öffentlichen Formular eine erziehungsberechtigte Person, die per Mail bestätigt (0.37) | jedes öffentliche Formular hat ein Mindestalter ([Registrierung](registration.md#mindestalter-öffentlicher-formulare)) | eine fremde Person darf nie über ein Formular erziehungsberechtigt für ein Kind werden |

## Update auf 0.44 (BREAKING)

Das Update sorgt dafür, dass jedes Kind eine erziehungsberechtigte Person hat (bestmöglich, es bricht nie ab):

1. Ein Kind mit **mehreren** laufenden Erziehungsberechtigten behält seine **zahlende** erziehungsberechtigte Person (die bis
   0.43 gezahlt hat; war diese keine erziehungsberechtigte Person mehr, die zuerst verknüpfte).
2. Jede **andere** erziehungsberechtigte Person wird **Notfallkontakt des Kindes**: ihr Name, ihre erste Telefonnummer, ihre
   erste E-Mail-Adresse und die Beziehung „erziehungsberechtigt“. Hatte das Kind schon einen Kontakt mit diesem Namen und dieser
   Telefonnummer, kommt nur die E-Mail-Adresse dazu.
3. Die Erziehungsberechtigung der anderen **endet gestern**. Ihre eigene Person bleibt, mit ihrem Zugang, ihrer Adresse, ihren
   Daten und den Kindern, für die sie die einzige erziehungsberechtigte Person ist.
4. Eine **Systemmeldung** (für Administrator:innen in der Verwaltung und unter *System → Status*) nennt die umgestellten Kinder
   – „Kim Ash → Alex Ash (Notfallkontakt: Robin Birch)“ – mit ihrer Anzahl; über 100 Kinder sagt sie, wie viele es noch sind.
5. Es entfallen: die zahlende erziehungsberechtigte Person eines Kindes, die Reihenfolge der Erziehungsberechtigten als
   Notfallkontakte, offene Einladungen weiterer Erziehungsberechtigter und offene Bestätigungen von Erziehungsberechtigten aus
   öffentlichen Formularen (ihre Links führen ins Leere), die Einstellung *Erziehungsberechtigte pro Kind (höchstens)*.
6. Jedes bestehende öffentliche Formular bekommt ein **Mindestalter**: den Wert von *Erziehungsberechtigung endet mit Alter*
   (Standard 18).

Beispiel: Kim hatte Alex (zahlend) und Robin als Erziehungsberechtigte; Sam nur Alex.

```
  vor 0.44                            nach dem Update
  Alex ──┬── Kim (Alex zahlt)         Alex ──┬── Kim       Notfallkontakte von Kim:
  Robin ─┘                                   └── Sam         Robin Birch, erziehungsberechtigt,
  Alex ───── Sam                                              +43 …, robin@…
                                      Robin: eigene Person, keine Kinder, meldet sich weiter an
```

Bereits ausgestellte Rechnungen bleiben, wie sie sind (Robin behält die Rechnungen und Guthaben, die Robin gezahlt hat).
Danach: die Systemmeldung lesen; wo Robin die erziehungsberechtigte Person sein soll, auf Kims Seite wechseln.

Das Update von 0.33 auf 0.34 hat die gespeicherten Familien in Verknüpfungen zwischen Kindern und Erziehungsberechtigten
umgewandelt; damals entfielen Familien, das Menü *Familien*, die REST-Endpunkte `/households` und die MCP-Werkzeuge
`*_household*`.
