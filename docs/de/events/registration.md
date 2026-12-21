# Anmeldung: Fragen, öffentliche Formulare, Erziehungsberechtigte

## Fragen einer Veranstaltung

1. *Personen → Formulare → Neu*: Art **Fragen einer Veranstaltung**. Jede Frage wird bei jeder teilnehmenden Person gestellt; Einwilligungen, die als Pflicht markiert sind, müssen gegeben werden.
2. *Veranstaltungen → Bearbeiten → Rollen, Plätze und Altersgrenzen*: Wählen Sie das Formular unter **Fragen bei der Anmeldung**.
   Jede Rolle kann ihr eigenes Formular haben.

Antworten können bis **Antworten änderbar bis** geändert werden (Voreinstellung: Beginn der Veranstaltung). Sie erscheinen auf der Liste
*Antworten*, bei der teilnehmenden Person (*Antworten*) und in Mails: *Platzhalter einfügen* im Editor der Vorlagen führt jede Frage mit
ihrer Bezeichnung an (*Antwort: …*) und fügt sie richtig geschrieben ein. Felder mit dem Häkchen
*Vertraulich* werden verschlüsselt. Nur die Rolle Gesundheitsdaten sieht sie, und
sie kommen nie in Mails oder auf diese Liste. Der Text einer Einwilligung wird so gespeichert, wie er angezeigt wurde.

Vor der Anmeldung sehen Erziehungsberechtigte Plätze, Preis, Raten und Stornobedingungen.

## Öffentliche Formulare

*Personen → Formulare → Öffentliche Formulare*: Adresse `/f/<name>`, Titel und Text, Beginn und Ende.

**Adresse.** Das Feld *Adresse* ist der letzte Teil der Webadresse. Darunter erscheint beim Tippen die vollständige Adresse (mit
einem Knopf zum Kopieren), genau so, wie sie gespeichert wird: Kasmin schlägt sie aus dem Titel vor, schreibt alles klein, schreibt
Umlaute aus (ä → ae, ß → ss), lässt andere Akzente weg und macht aus Leer- und Sonderzeichen einen Bindestrich – aus *Anmeldung für
Kinder* wird `/f/anmeldung-fuer-kinder`. Jede Adresse gehört zu genau einem Formular. Ändern Sie die Adresse eines veröffentlichten
Formulars, leitet die alte weiterhin dorthin weiter; ändern Sie die Links auf Ihrer Website trotzdem.

| Art | Nach der Bestätigung |
|---|---|
| Anmeldung zu einer Veranstaltung | die Person wird in der gewählten Rolle angemeldet (Altersgrenzen, Plätze und Warteliste gelten) |
| Bewerbung | wartet unter *Personen → Formulare → Einsendungen*; nach der Freigabe: Mitgliedschaft, Gruppe und Willkommensmail. Ohne Freigabe geschieht das sofort. Wer eine laufende oder später beginnende Mitgliedschaft hat (gleich welcher Art, nicht für die Dauer einer Veranstaltung), bekommt keine neue: Ein Formular wechselt nie die Art eines Mitglieds ([Mitgliedschaften](../people/memberships.md#eine-mitgliedschaft-zur-selben-zeit)) |
| Newsletter | die Person ist für den Newsletter eingetragen (nur, solange der Newsletter an ist, siehe [Newsletter](../communication/newsletter.md)), auf Wunsch eine Gruppe |
| Registrierung im Portal | eine erziehungsberechtigte Person registriert sich (Name, E-Mail, Einwilligung); nach der Bestätigung (Link oder Code) gibt es die Person mit dieser Adresse als bestätigter Anmelde-Adresse, und sie ist angemeldet, auf Wunsch in einer Gruppe. Kinder kommen im Portal dazu |

**Registrieren** geht nur über ein Formular der Art *Registrierung im Portal*. Jede Installation hat eines, und es ist
**ausgeschaltet**. Schalten Sie es ein (auf Wunsch mit Beginn und Ende): Nur solange es eingeschaltet und offen ist, zeigt die
Startseite *Zum ersten Mal registrieren*, und die Seite einer Veranstaltung führt Personen ohne Anmeldung dorthin; sonst steht auf
der Startseite, dass die Registrierung derzeit nicht möglich ist.

**Startseite.** *Auf der Startseite zeigen* führt ein Formular dort an (solange es eingeschaltet und offen ist), unter den
öffentlichen Veranstaltungen.

Nichts passiert, bevor der Link in der Mail geöffnet **und** mit der Schaltfläche bestätigt wurde (3 Tage gültig). Bekannte Personen
werden an Adresse **und** Name erkannt; ihre Daten werden nie überschrieben. Die Seite zeigt nie, ob eine Adresse bekannt ist.
Eingesendete Daten werden verschlüsselt und gelöscht, sobald sie ausgeführt, abgelehnt oder abgelaufen sind.

### Eine Registrierung bestätigen (Erziehungsberechtigte)

Die Bestätigungsmail einer Registrierung enthält **einen Link und einen Code**, wie die Anmeldemail
([Anmelden](../administration/login.md#anmeldemail-und-code)):

```text
 Betreff: Bestätigungs-Code RZN-FR6 und Bestätigungs-Link für demo.example.org
 … [ Bestätigen ] …   ┌ Ihr Bestätigungs-Code ┐
                      │     R Z N - F R 6     │
                      └───────────────────────┘
 Klicken Sie entweder auf den Link oben ODER geben Sie den Code auf der Seite „Code eingeben“ im selben Browser ein, in dem Sie
 sich registriert haben.
```

Die Seite nach dem Formular sagt: **„Bitte bestätigen Sie Ihre E-Mail-Adresse. Wir haben Ihnen eine E-Mail geschickt. Sie müssen
*entweder* auf den Link in der E-Mail klicken *ODER* den Code hier eingeben.“** und darunter das Feld für den Code. Sie sieht gleich
aus, ob die Adresse bekannt war oder nicht (eine bekannte Adresse bekommt stattdessen eine Anmeldemail mit Link und Code; deren
Code funktioniert auf derselben Seite).

- Der **Code** gilt nur in dem Browser, in dem das Formular ausgefüllt wurde (die Bestätigungsmail zeigt ihn im Betreff, auf einem
  gesperrten Handy ist er also lesbar). Fünf falsche Codes für eine Adresse – über alle ihre Registrierungen, eine neue Registrierung bringt
  also keine neuen Versuche – sperren die Eingabe für 30 Minuten; der Link funktioniert weiter.
- Der **Link** funktioniert in jedem Browser: Seine Seite verlangt die Schaltfläche *Bestätigen* (Linkprüfer bestätigen nichts).
- **Die Bestätigung meldet die Person an** und führt ins Portal, wo *Kind hinzufügen* folgt. Es gelten die üblichen Regeln: das
  Mindestalter, eine Sperre, Verwaltungsrollen (eine Adresse, die schon einer Administratorin gehört, bekommt die Anmeldung mit
  Meldung und wird nie gemerkt). Die Anmeldung ist vollständig und bleibt 30 Tage ab der letzten Verwendung gemerkt
  ([Anmelden](../administration/login.md#wie-lange-eine-anmeldung-gilt)).
- **Jemand anderes angemeldet** in dem Browser, in dem der Link bestätigt wird: Die Adresse wird trotzdem bestätigt, dann sagt die
  Seite „Diese Bestätigung gehört zu Robin Beispiel; in diesem Browser ist Kim Beispiel angemeldet.“, mit einem Code für den Browser
  der Registrierung und dem Hinweis *Bitte zuerst abmelden* ([Anmelden](../administration/login.md#ein-link-in-einem-browser-in-dem-jemand-anderes-angemeldet-ist)).
- Eine Registrierung über die API (`POST /api/v1/public/forms/{slug}`) hat keinen Browser: Ihre Bestätigungsmail enthält nur den Link,
  mit dem Betreff *Bestätigungs-Link für demo.example.org* (der Host der öffentlichen Adresse).

```text
 Formular gesendet ──► Seite „Bitte bestätigen Sie Ihre E-Mail-Adresse“ (Feld für den Code)
     │
     ├── Code auf dieser Seite eingegeben (selber Browser) ──────► bestätigt + angemeldet ──► Portal
     ├── Link irgendwo geöffnet → Bestätigen, niemand angemeldet ► bestätigt + angemeldet ──► Portal
     └── Link geöffnet → Bestätigen, andere Person angemeldet ──► bestätigt; Auswahl: Code für den ersten Browser
                                                                    oder „Bitte zuerst abmelden“
```

### Adresse

**Adresse** (*Adresse abfragen*: *Nein* – die Vorgabe –, *Optional* oder *Pflicht*; für Formulare der Arten *Für eine
Veranstaltung anmelden* und *Antrag*). Das Formular fragt dann nach Straße, Postleitzahl und Ort (und einem Land aus der
Liste der ISO-Länder, leer für das eigene Land). Optional heißt: alle drei oder keines. Die Adresse wird zur **Adresse der Person**:
Eine neue Person bekommt sie, eine bekannte Person (E-Mail-Adresse und Name) ohne Adresse bekommt sie, eine bekannte Person mit
Adresse behält ihre – ein öffentliches Formular überschreibt nie Daten. Mit der Adresse stehen Rechnungen von Personen, die sich
über ein Formular angemeldet haben, mit Anschrift da, und [Briefe per Post](../communication/letters.md), falls Sie sie verwenden, erreichen sie.

`GET /public-forms` nennt `ask_address`; Anträge, die auf eine Freigabe warten, zeigen die Adresse unter *Personen →
Formulare → Einsendungen* und in `GET /public-submissions`.

### Mindestalter öffentlicher Formulare

Jedes öffentliche Formular hat ein **Mindestalter** (*Mindestalter*, 0 bis 99 Jahre). Ein neues Formular beginnt mit der
Volljährigkeit, **18**, mit der eine Erziehungsberechtigung endet; 0 heißt: alle. Wer jünger ist, wird
**nicht angenommen**: Es wird nichts gespeichert, keine Mail verschickt, und die Seite sagt

> Dieses Formular ist für Personen ab 18 Jahren. Bitte lass dich von deiner erziehungsberechtigten Person anmelden.

mit dem Link *Zur Anmeldung im Portal (für deine erziehungsberechtigte Person)*. Kinder meldet ihre erziehungsberechtigte Person im
Portal an – die eine Person, die anmeldet, zahlt und das Kind sieht (siehe [Kinder und ihre erziehungsberechtigte Person](../people/families.md)).

**Ohne Kinder und Erziehungsberechtigte** (Schalter *Kinder und Erziehungsberechtigte verwenden* aus, z. B. Vorlage *Verein ohne
Kinder*) meldet niemand jemand anderen an: Die Seite sagt dann nur *Dieses Formular ist für Personen ab 18 Jahren.*, ohne Hinweis
auf Erziehungsberechtigte und ohne Link zum Portal. Stellen Sie das Mindestalter ein, das der Verein braucht (z. B. 16 für eine
Jugendgruppe, die sich selbst anmeldet, oder 0).

| Art des Formulars | Wie das Alter geprüft wird |
|---|---|
| Für eine Veranstaltung anmelden, Antrag | über das **Geburtsdatum** (Pflicht): am Tag des Absendens jünger als das Mindestalter → abgelehnt. Die Seite nennt das Mindestalter über dem Geburtsdatum |
| Newsletter, Registrierung im Portal | diese Formulare fragen kein Geburtsdatum: ein Pflicht-Häkchen **„Ich bin mindestens 18 Jahre alt.“** (mit dem Mindestalter des Formulars); ohne Häkchen wird mit derselben Meldung abgelehnt |

Das Mindestalter zählt ab dem **Geburtstag**: Bei Mindestalter 18 wird jemand, der am 1. März 2009 geboren ist, am 1. März 2027
angenommen, am 28. Februar nicht. Es wird **beim Bestätigen der Adresse noch einmal** geprüft: Wurde das Mindestalter des Formulars
zwischen Absenden und Bestätigen erhöht und ist die Person jetzt zu jung, endet die Einsendung als *fehlgeschlagen* mit der Meldung
als Notiz (im Audit-Protokoll: *public_form.too_young*), und es wird keine Person angelegt. Bei einer Person, die Kasmin **schon
kennt** (gleiche E-Mail-Adresse und gleicher Name), zählt auch das **gespeicherte Geburtsdatum**: Ein Kind kommt nicht mit einem
älteren Datum im Formular am Mindestalter vorbei.

```text
Mia (12) sendet das Anmeldeformular (Mindestalter 18)
   └─► abgelehnt: „… Bitte lass dich von deiner erziehungsberechtigten Person anmelden.“   (nichts gespeichert, keine Mail)
          └─► Mias erziehungsberechtigte Person meldet sich im Portal an ──► Kind hinzufügen (Mia) ──► meldet Mia an
Alex (36) sendet dasselbe Formular ──► Bestätigungslink ──► Alex ist angemeldet
```

Beispiel einer Jugendveranstaltung: ein Wochenende für Jugendliche ab 14, die sich selbst anmelden. *Mindestalter* auf **14**
stellen: Kai (15) wird angenommen und meldet sich selbst an – er ist eine eigene Person ohne erziehungsberechtigte Person und zahlt
selbst, wie jede erwachsene Person; Mia (12) wird abgelehnt. Für Kinder, die ihre erziehungsberechtigte Person anmeldet, die
Vorgabe (18) lassen oder das Formular gar nicht verlinken – für sie ist das Portal der Weg.

**In der Verwaltung** zeigt die Liste der Formulare das Mindestalter (*ab 18*, *alle*). **REST und MCP:** `GET /public-forms` /
`list_public_forms` haben `min_age`. **Öffentliche API** für Websites (`GET /api/v1/public/forms/{slug}`): `min_age`,
`asks_birth_date`, `asks_age_confirmation` und `login_url`; `POST /api/v1/public/forms/{slug}` lehnt eine zu junge Person mit 422
und dem Fehler `too_young` ab (mit der Meldung oben), ein fehlendes Häkchen mit dem Fehler `age_confirmed`; `age_confirmed: true`
mitsenden, wo `asks_age_confirmation` wahr ist. `minors_born_after` und die Felder `guardian_…` entfallen.

## Erwachsene und Gäste

Rollen, bei denen sich *die Person selbst* anmeldet, erscheinen im Portal unter *Meine Anmeldungen*.

**Externe Gäste** – Personen, die noch nicht in Kasmin sind, z. B. Freund:innen der Mitglieder bei einem Ehemaligen-Wochenende –
melden sich selbst über ein [öffentliches Formular](#öffentliche-formulare) der Art *Veranstaltung* an, in einer Rolle der
Veranstaltung, die für sie gedacht ist (z. B. *Gast*, siehe [Teilnehmerrollen](events.md)). Jeder Gast bestätigt die
eigene Adresse, bekommt eine eigene Rechnung und ist, wenn die Rolle eine Mitgliedsart für die Dauer einer Veranstaltung nennt, für
die Dauer der Veranstaltung Mitglied – der Anteil am Preis dafür zählt als Mitgliedsbeitrag
([Mitgliedschaft für die Dauer einer Veranstaltung](../people/memberships.md)). Team-Mitglieder melden sich wie gewohnt im Portal an.
Teilnehmende können keine Gäste mit einem persönlichen Link einladen (die „+1“-Einladungen früherer Versionen gibt es nicht mehr):
Geben Sie stattdessen den Link des öffentlichen Formulars weiter.

```text
  Ehemaligen-Wochenende: Rollen „Ehemalige“ (Portal) und „Gast“ (öffentliches Formular /f/ehemalige-gaeste, Art „Gast (Veranst.)“)
  Robin (Ehemalige)  Portal → Rolle Ehemalige                             → Rechnung 80,00
  Sam (Freund)       /f/ehemalige-gaeste → bestätigt die Adresse → Rolle Gast, Mitglied 4.–6. Juli → Rechnung 95,00 (davon 5,00 Beitrag)
```

Macht eine Rolle Nicht-Mitglieder für die Dauer der Veranstaltung zu Mitgliedern, fragen das Portal und öffentliche Formulare die
**Zustimmung** zu dieser Mitgliedschaft ab (Pflicht) und speichern sie bei der Anmeldung – siehe
[Mitgliedschaft für die Dauer einer Veranstaltung](../people/memberships.md#die-zustimmung).

## Kinder und Erziehungsberechtigte

Jedes Kind hat genau eine erziehungsberechtigte Person, die es anmeldet, für es zahlt und es im Portal sieht; die andere
erziehungsberechtigte Person ist Notfallkontakt des Kindes. Eine Familie ist eine erziehungsberechtigte Person mit ihren Kindern, und
jede Person hat ihre eigene Adresse und ihre eigenen Notfallkontakte – siehe [Kinder und ihre erziehungsberechtigte Person](../people/families.md).

*Administration → Organisation → Kinder und Erziehungsberechtigte*:

| Einstellung | Voreinstellung |
|---|---|
| Eigener Zugang ab Alter | 14 (6 bis 18) – ab diesem Alter gibt die erziehungsberechtigte Person dem Kind im Portal eine eigene Anmelde-Adresse; das Kind sieht sein Sicherheitsblatt, kann es aber nicht ändern, und storniert oder ändert die Anmeldungen seiner erziehungsberechtigten Person nicht. Wer jüngere Kinder anmelden lassen will, senkt dieses Alter ([Anmelden](../administration/login.md#kinder-und-das-mindestalter)) |

Ohne Kinder (globaler Schalter *Kinder und Erziehungsberechtigte verwenden* aus) sind die Einstellungen für Kinder ausgeblendet;
siehe [families.md](../people/families.md#schalter-kinder-und-erziehungsberechtigte-verwenden).

## Seite der Person

*Personen → (Person)* zeigt die Stammdaten mit der Adresse und einen **Überblick**: erziehungsberechtigte Person, Kinder, Rollen,
Gruppen, Mitgliedschaften, Veranstaltungen mit Rolle und Status, Rechnungen, Einwilligungen und die **Anmeldung**: darf sich anmelden
oder warum nicht, jede Anmelde-Adresse mit *bestätigt* / *noch nicht bestätigt*, eine Sperre,
letzte Anmeldung ([Anmelden](../administration/login.md#stand-der-anmeldung)). Veranstaltungen, Rechnungen und Einwilligungen
erscheinen nur für Rollen mit dem Recht dafür; Antworten aus Formularen wie dem Sicherheitsblatt bleiben bei der Rolle
Gesundheitsdaten. Darunter legen Rollen, die Personen bearbeiten
dürfen, die **erziehungsberechtigte Person** fest, wechseln oder beenden sie (siehe
[Erziehungsberechtigte Person wechseln](../people/families.md#erziehungsberechtigte-person-wechseln)), verknüpfen **Kinder**; die Rolle
Gesundheitsdaten pflegt die weiteren **Notfallkontakte** der Person (z. B. die andere erziehungsberechtigte Person eines Kindes).

**Alter am heutigen Tag**: Unter dem Geburtsdatum – auf der Seite der Person und im Formular der Person – zeigt Kasmin
das Alter, das die Person heute hat, z. B. *Alter heute: 10 Jahre* (*unter 1 Jahr*, *1 Jahr*). Im Formular ändert es sich sofort
beim Wählen des Datums, ohne Speichern; ein Datum in der Zukunft zeigt stattdessen *Dieses Datum liegt in der Zukunft – bitte
prüfen.* (es lässt sich nicht speichern). Das Portal (*Kind hinzufügen*, die Seite eines Kindes) und die öffentlichen Formulare, die
nach dem Geburtsdatum fragen, zeigen dieselbe Zeile; dort erscheint sie mit JavaScript sofort, ohne JavaScript nach dem Absenden.

```
  Geburtsdatum  [ 01.05.2016 ]           Geburtsdatum  [ 06.12.2026 ]   (heute: 5. Dezember 2026)
  Alter heute: 10 Jahre                  Dieses Datum liegt in der Zukunft – bitte prüfen.
```

## Doppelte Einträge

*Personen → Doppelte Einträge* (Administration, Vorstand) führt wahrscheinliche Doppelte an: gleicher Name, ähnlicher Name und gleiches
Geburtsdatum, oder gleiche E-Mail-Adresse (eine Adresse gehört nur einer Person, zwei Personen damit stehen deshalb immer
hier). Mit **Zusammenführen** wählen Sie jedes Feld aus; alles andere wechselt zum
behaltenen Eintrag. Das kann nicht rückgängig gemacht werden. Ein Zusammenführen gibt nie mehr Rechte. Es wird abgelehnt, wenn beide
Einträge eine verrechnete Anmeldung zur selben Veranstaltung oder unterschiedliche erziehungsberechtigte Personen haben (jedes Kind
hat genau eine).

## Portal: Meine Daten

> Für die Personen selbst: [Portal → Meine Daten](../portal/my-data.md), [Kinder](../portal/children.md) und [Notfallkontakte](../portal/emergency-contacts.md).

Erziehungsberechtigte ändern Telefonnummern, E-Mail-Adressen, ihre eigene Adresse und die ihrer Kinder und die Notfallkontakte –
ihre eigenen und die jedes Kindes – selbst; wer das Thema
*Geänderte Angaben* abonniert hat, wird benachrichtigt. Eine neue E-Mail-Adresse zählt, nachdem sie mit einem Link bestätigt wurde (24 Stunden), und
**ersetzt** dann die eine Adresse der Person; die alte Adresse wird informiert. Links, die an die alte Adresse für die Anmeldung gesendet wurden, enden. Die Mail mit dem Link und die
Seite, die er öffnet, sagen beide, welche Adresse durch welche ersetzt wird. So ändert sich eine bestätigte Anmelde-Adresse: Die
Verwaltung kann sie nicht ändern (nur solange die Anmeldung gesperrt ist), und im Portal lässt sie sich nicht entfernen
([Anmelden](../administration/login.md#geschützte-anmelde-adressen)).

Wer in der Verwaltung arbeitet und keine Kinder hat, wird zur Verwaltung geleitet: Die Startseite führt dorthin, und das Portal sagt das.

### Geschlecht eines Kindes

Wenn Erziehungsberechtigte ein Kind anlegen, müssen sie das Geschlecht wählen: weiblich, männlich oder divers – damit werden die Zimmer geplant, deshalb wird „keine Angabe“
dort nicht angeboten. *Administration → Organisation → Kinder und Erziehungsberechtigte* enthält pro Geschlecht einen optionalen Hinweis, der unter der Auswahl erscheint, sobald dieses
Geschlecht gewählt wird. Weiblich und männlich haben standardmäßig keinen; divers hat diesen, den Sie ändern oder leeren können:

> Wir trennen die Kinder in den Zimmern nach Geschlecht. Bitte melden Sie sich direkt bei uns und sagen Sie uns, in welchem Zimmer das Kind schlafen möchte, damit wir
> gut planen können. Gibt es genug diverse Kinder, kommen sie gemeinsam in ein Zimmer.

*Daten herunterladen* liefert eine Datei mit allem, was über die Person und die Kinder gespeichert ist (Art. 15 und 20 DSGVO), ohne Daten, die der
Person verborgen sind. Administratorinnen und Administratoren können sie auf der Seite der Person erstellen. *Meine Daten löschen*
beantragt die Löschung bei der Verwaltung, mit einem Kästchen zur Bestätigung und einer vollen Anmeldung
([Datenschutz](../administration/privacy.md#löschanfragen)).

## Stornierungen und Bestätigungen

- Wird eine Anmeldung storniert – durch die Erziehungsberechtigten, durch das Team oder weil eine Rechnung nicht bezahlt wurde –, bekommt die Familie die Mail
  *Bestätigung der Abmeldung*. Ein Angebot, das nicht rechtzeitig beantwortet wurde, endet mit der Mail *Platzangebot abgelaufen*. Beide Texte sind
  Mailvorlagen und können geändert werden.
- Nach der Veranstaltung gibt es die **Teilnahmebestätigung** als PDF: für das Team bei den Teilnehmenden der Veranstaltung
  (*Teilnahmebestätigung*) und für die Person oder die Erziehungsberechtigten im Portal neben der Anmeldung. Sie nennt die
  Person, die Veranstaltung, den Zeitraum und den bezahlten Betrag, z. B. für Arbeitgeber oder Versicherungen, die einen Teil der Kosten erstatten.

## Schutz vor Spam

Öffentliche Formulare haben ein verstecktes Feld für Bots, eine Grenze pro Adresse und einen Arbeitsnachweis: Der Browser löst eine kleine Aufgabe (etwa eine Sekunde), bevor er
sendet. Das braucht JavaScript und HTTPS, und kein Dritter ist beteiligt. `KASMIN_PROOF_OF_WORK=false` schaltet es ab. Für die API enthält die Definition des
Formulars eine `challenge`; senden Sie `pow` als `<challenge>:<number>`, sodass der SHA-256 dieses Textes mit 14 Nullbits beginnt.

## Öffentliche Formulare und Portal – technische Details

Die kurzen Seiten für Anwenderinnen und Anwender sind [Öffentliche Formulare](../portal/public-forms.md) und
[Das Portal](../portal/overview.md). Diese Seite erklärt, wie die öffentlichen Formulare und das Portal Fehler, Pflichtfelder
und die Datenschutzerklärung zeigen, und warum.

### Meldungen am Feld

Bisher zeigte ein öffentliches Formular alle Fehler in einem roten Kasten über dem Formular, mit den technischen Namen der
Felder („Das Feld **last name** ist ein Pflichtfeld.“, „Das Feld **privacy** muss akzeptiert werden.“) und ohne die Felder zu
markieren. „eva@x“ galt als E-Mail-Adresse. Jetzt:

```text
 abgesendet ──► Server prüft ──► Fehler? ──► Seite noch einmal, mit:
                                              · oben: „Bitte prüfen Sie die markierten Angaben.“ (role="alert")
                                              · unter jedem falschen Feld: seine Meldung  <p id="<feld>-error">
                                              · das Feld: aria-invalid="true", aria-describedby="<feld>-error", roter Rahmen
                                              · der Fokus auf dem ersten falschen Feld
```

| Was | Wie |
|---|---|
| Namen der Felder | die Namen, die das Formular zeigt: die eigenen Namen der festen Felder ([Feste Felder](../people/person-fields.md)), *Straße*, *PLZ*, *Ort* und `public.attributes` in den Sprachdateien für die Häkchen (*Datenschutzerklärung*, *Bestätigung des Alters*). `App\Support\Events\PublicForms::attributes()` |
| Eigene Meldungen | `PublicForms::messages()`: eine ungültige E-Mail-Adresse, die Zustimmung zur Datenschutzerklärung und das Häkchen des Mindestalters sagen, was zu tun ist („Bitte bestätigen Sie, dass Sie die Datenschutzerklärung gelesen haben.“) |
| E-Mail-Adresse | Laravels Regel `email` und `App\Support\Input\EmailWithDomain`: eine Domain mit Punkt und einer Endung aus zwei oder mehr Buchstaben (auch mit Umlauten, z. B. `jürgen@müller.de`). Auch für die Registrierung und die öffentliche API, die dieselben Regeln verwenden |
| Meldungen über dem Formular | nur die, die zu keinem Feld gehören: die Prüfung gegen Spam (`pow`). Die Vorschau des Portals zeigt ihre eigene |
| Eingebettete Formulare (`?embed=1`) | die Meldungen kommen mit der Seite selbst (keine Sitzung im Frame); die Absätze unter den Feldern sind Includes (`public.field-error`), keine Komponenten, damit sie diese Meldungen sehen |

Eigene Fragen eines Formulars (`portal.forms.field`, auch im Portal) haben denselben Absatz unter der Frage und markieren ihr
Feld.

### Pflichtfelder

Ein Pflichtfeld hat den roten Stern der Verwaltung (`<x-required-mark />`, `aria-hidden`: Screenreader lesen das Attribut
`required` des Feldes). Über dem Formular: *Felder mit \* müssen ausgefüllt werden.* Die Adresse hat Sterne nur, wenn das
Formular sie verlangt; freiwillige Häkchen (Newsletter) haben keine.

### Prüfung beim Verlassen des Feldes

`<x-public-form-check />` (im Formular) prüft im Browser, wenn ein Feld verlassen wird und vor dem Absenden:

| Feld | Regel | Meldung |
|---|---|---|
| jedes Pflichtfeld und Pflicht-Häkchen | nicht leer / angehakt | *Bitte füllen Sie dieses Feld aus.* oder die Meldung des Häkchens (`data-required-message`) |
| E-Mail-Adresse | `EmailWithDomain::JS_PATTERN` – dieselbe Regel wie am Server | *Bitte geben Sie eine gültige E-Mail-Adresse an, z. B. name@example.org.* |
| Mobilnummer | Ziffern, Leerzeichen, `+ ( ) / . -`, höchstens 40 Zeichen – die Regel des Servers (`ContactDetails::MOBILE_PATTERN`) | die Meldung der Verwaltung |
| Datum | ein Datum, das der Browser lesen kann | *Bitte geben Sie ein gültiges Datum an.* |

- Ein Feld mit Meldung wird beim Tippen erneut geprüft; die Meldung verschwindet, sobald es stimmt.
- Absenden mit Fehlern stoppt in der Capture-Phase (bevor die Prüfung gegen Spam startet) und setzt den Fokus auf das erste
  falsche Feld.
- Das Skript schaltet die Blasen des Browsers aus (`noValidate`), die in der Sprache des Browsers, nur für das erste Feld und
  nur für ein paar Sekunden erscheinen. **Ohne JavaScript** bleiben die Blasen; die Formulare mit E-Mail-Feld brauchen
  JavaScript ohnehin für die Prüfung gegen Spam.
- Der Server prüft alles noch einmal: Das Skript spart nur einen Umweg.

### Alter und Anrede

```text
 Formular mit Geburtsdatum                          Formular ohne (Newsletter, Registrierung)
 ─────────────────────────                          ─────────────────────────────────────────
 Geburtsdatum unter dem Mindestalter                Häkchen „Ich bin mindestens 18 Jahre alt“ leer
   → unter dem Geburtsdatum:                          → unter dem Häkchen:
     „Dieses Formular ist für Personen ab 18            „Bitte bestätigen Sie, dass Sie mindestens
      Jahren. Bitte lassen Sie sich von Ihrer             18 Jahre alt sind.“
      erziehungsberechtigten Person anmelden.“
      + Link zum Portal
```

Bisher bekam auch ein leeres Häkchen den Text für Kinder – eine falsche Annahme bei einer erwachsenen Person, die es nur
vergessen hat. Auf diesen Seiten sprechen wir alle mit „Sie“ an, auch im Text für Kinder (bisher: „Bitte lass dich …“); das
„du“ der Richtlinien bleibt für die Seiten, die ein Kind nach dem Anmelden sieht.

### Datenschutzerklärung und Organisation

Bisher hatte das Häkchen *Ich habe die Datenschutzerklärung gelesen …* keinen Link: Man stimmte etwas zu, das man nicht lesen
konnte. Und weder das Portal noch die Formulare zeigten, wessen Seite es ist – nur das Kasmin-Logo.

| Was | Wo | Wie |
|---|---|---|
| Adresse der Datenschutzerklärung | *Administration → Organisation*, Einstellung `privacy_policy_url`; REST `PATCH /settings`, MCP `update_settings` (auch `clear`) | eine Adresse (`url`, höchstens 500 Zeichen). Kasmin schreibt keine Datenschutzerklärung: Sie ist eine Seite der Organisation (ihre Website), weil sie von der Organisation und dem Recht ihres Landes abhängt |
| Link beim Häkchen | jedes öffentliche Formular und die Registrierung (`public.privacy-consent`, `PublicForms::privacyConsentHtml()`) | das Wort *Datenschutzerklärung* ist der Link, `target="_blank"` mit `rel="noopener"`: Eingegebenes bleibt im Formular |
| Ohne Adresse | Systemstatus: **Warnung** *Datenschutzerklärung* mit Link zur Einstellung | der Text ohne Link wie bisher; das Formular funktioniert |
| Name der Organisation | der Kopf jeder Seite des Portals und der öffentlichen Formulare (`layouts.plain`), neben dem Kasmin-Logo | die Einstellung *Name* der Organisation; nicht während der Installation und des Upgrades (noch keine Datenbank), nicht solange der Name noch „Kasmin“ ist |
| Rechnungen im Portal | Startseite und Seite eines Kindes | der Link sagt *Rechnung R1 (PDF)*: Er öffnet ein PDF in einem neuen Tab |

#### Das Logo

Ein Logo für alles: *Administration → Organisation → Logo*. Es steht im Kopf des Portals und der öffentlichen Formulare, in jeder
Mail (eingebettet, Mailprogramme laden also nichts nach) und auf den Dokumenten, deren Vorlage es zeigt (Briefkopf *Logo* oder ein
Bildblock).

| Was | Wie |
|---|---|
| Wo es steht | im Kopf jeder Seite des Portals und der öffentlichen Formulare (`layouts.plain`), zwischen dem Kasmin-Logo und dem Namen der Organisation; neben dem Namen ist sein `alt` leer (Schmuck), ohne Namen ist es der Name |
| Nur echte Bilder | PNG oder JPEG – was jedes Mailprogramm und die PDF-Dokumente zeigen –, erkannt am **Inhalt** (finfo und ein Bild, das der Server lesen kann, `Logo::imageType()`), höchstens 1 MB, mindestens 16 × 16 px. **Kein SVG**: Ein SVG kann Script enthalten. Das Upload-Feld geht durch die Prüfung der Uploads (`Uploads::allowStored`, nur der eigene Ordner) |
| Speicher | die private Festplatte, Ordner `logo/`, ein zufälliger Name aus 32 Buchstaben und Ziffern mit der Endung des Typs; ein ersetztes oder entferntes Logo wird gelöscht |
| Öffentliche Adresse | `/logo/<Name>` (Route `public.logo`, ohne Anmeldung): nur Namen dieser Form in diesem Ordner, ausgeliefert mit seinem Bildtyp, `X-Content-Type-Options: nosniff` und einem Tag Cache |
| REST / MCP | `GET /settings` gibt `logo` als Adresse (oder `null`); `PATCH /settings` / `update_settings` nehmen `logo` als Base64 (auch als Data-URI) mit denselben Prüfungen, `null` (MCP: `clear`) entfernt es. Die Änderung steht im Audit-Log (`settings.logo`) |

### Die Startseite des Portals

```text
 ┌ Bitte erledigen ────────────────────────────────────┐   alle offenen Aufgaben, Dringendes zuerst:
 │ Sicherheitsblatt von Kim fehlt …        (fett)       │   · Formulare für Veranstaltungen, solange angemeldet
 │ Anreise von Kim fehlt …                              │   · auch die anderen Formulare jedes Kindes
 │ Rechnung R1 (50,00 €) bis 15.01.2027 bezahlen        │     und der erwachsenen Person, immer (z. B. „Anreise“)
 └──────────────────────────────────────────────────────┘   · Rechnungen, fehlende Telefonnummern, die Adresse
 ┌ Kim Ash                         Details → ┐
 │ Sicherheitsblatt: Bestätigt                 │  die Karte ist ein Link und sagt es; unter dem Namen
 │ Anreise: Fehlt noch                         │  jedes andere fehlende Formular des Kindes
 └─────────────────────────────────────────────┘
 Meine Daten · Eigene Anmeldungen (Erwachsene) · Auslagen …
```

- **Eigene Anmeldungen (Erwachsene)**: die eigene Seite einer erziehungsberechtigten Person (ihre Anmeldungen und Formulare).
  Mit Kindern heißt der Link so und steht nur da, wenn es dort etwas gibt: eigene Anmeldungen, für Erwachsene offene
  Veranstaltungen (`registered_by` *self*) oder eigene Formulare, die für die Person gelten. Ohne Kinder bleibt er *Meine
  Anmeldungen* und steht immer da.
- `App\Support\People\Tasks` baut die Liste; `PortalController::childForms()` die Zeilen der Karten.

### Klickflächen am Handy

| Bedienelement | Bisher | Jetzt |
|---|---|---|
| Häkchen und Auswahlknöpfe | 13 × 13 px | 20 × 20 px, die ganze Zeile (die Beschriftung) 44 px hoch und antippbar |
| alleinstehende Links (Profil, Notfallkontakte, Mails, Hilfe, Abmelden) | 16–20 px hoch | `inline-flex min-h-11 items-center`: 44 px |
| Rechnung in der Liste der Startseite | die Nummer (19 × 16 px) | die ganze Zeile; die *Zahlungsdaten* liegen darüber |
| Rechnung auf der Seite eines Kindes | die Nummer | die ganze Zeile, 44 px |
| Knöpfe | 48 px (py-3) | unverändert |
| aufklappbare Abschnitte (`<details>`) | 16 px | 44 px |

Die Regeln stehen in `resources/css/app.css` (Ebene `base`) und gelten so für jede Seite des Portals und der öffentlichen
Formulare; die Verwaltung hat eigene ([Listen am Handy](../administration/dashboard.md#listen-am-handy)).

### Grenzen

- Die Prüfung im Browser kennt die eigenen Fragen eines Formulars (Auswahl, Zahlen) nicht: Sie prüft der Server, und ihre
  Meldung steht nach dem Absenden unter der Frage.
- Die Meldungen von Laravel für andere Regeln (z. B. „darf höchstens 120 Zeichen haben“) bleiben allgemein; die Felder begrenzen
  die Länge schon beim Tippen (`maxlength`).
