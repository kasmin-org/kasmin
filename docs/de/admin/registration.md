# Anmeldung: Fragen, öffentliche Formulare, Erziehungsberechtigte

## Fragen einer Veranstaltung

1. *Veranstaltungen → Formulare → Neu*: Art **Fragen einer Veranstaltung**. Jede Frage wird *pro teilnehmender Person* oder *einmal pro Familie*
   (geteilt von den Kindern derselben erziehungsberechtigten Person, siehe [families.md](families.md)) gestellt; Einwilligungen, die als Pflicht markiert sind, müssen gegeben werden.
2. *Veranstaltungen → Bearbeiten → Rollen, Plätze und Altersgrenzen*: Wählen Sie das Formular unter **Fragen bei der Anmeldung**.
   Jede Rolle kann ihr eigenes Formular haben.

Antworten können bis **Antworten änderbar bis** geändert werden (Voreinstellung: Beginn der Veranstaltung). Sie erscheinen auf der Liste
*Antworten*, bei der teilnehmenden Person (*Antworten*) und in Mails: *Platzhalter einfügen* im Editor der Vorlagen führt jede Frage mit
ihrer Bezeichnung an (*Antwort: …*) und fügt sie richtig geschrieben ein. Felder mit der
Vertraulichkeit *Gesundheit* oder *Ausweis-/Versicherungsnummer* werden verschlüsselt. Nur die Rolle Sicherheitsdaten sieht sie, und
sie kommen nie in Mails oder auf diese Liste. Der Text einer Einwilligung wird so gespeichert, wie er angezeigt wurde.

Vor der Anmeldung sehen Erziehungsberechtigte Plätze, Preis, Raten und Stornobedingungen.

## Öffentliche Formulare

*Veranstaltungen → Formulare → Öffentliche Formulare*: Adresse `/f/<name>`, Titel und Text, Beginn und Ende.

**Adresse.** Das Feld *Adresse* ist der letzte Teil der Webadresse. Darunter erscheint beim Tippen die vollständige Adresse (mit
einem Knopf zum Kopieren), genau so, wie sie gespeichert wird: Kasmin schlägt sie aus dem Titel vor, schreibt alles klein, schreibt
Umlaute aus (ä → ae, ß → ss), lässt andere Akzente weg und macht aus Leer- und Sonderzeichen einen Bindestrich – aus *Anmeldung für
Kinder* wird `/f/anmeldung-fuer-kinder`. Jede Adresse gehört zu genau einem Formular. Ändern Sie die Adresse eines veröffentlichten
Formulars, leitet die alte weiterhin dorthin weiter; ändern Sie die Links auf Ihrer Website trotzdem.

| Art | Nach der Bestätigung |
|---|---|
| Anmeldung zu einer Veranstaltung | die Person wird in der gewählten Rolle angemeldet (Altersgrenzen, Plätze und Warteliste gelten) |
| Bewerbung | wartet unter *Veranstaltungen → Formulare → Einsendungen*; nach der Freigabe: Mitgliedschaft, Gruppe und Willkommensmail. Ohne Freigabe geschieht das sofort. Wer eine laufende oder später beginnende unbefristete Mitgliedschaft hat (gleich welcher Art), bekommt keine neue: Ein Formular wechselt nie die Art eines Mitglieds ([Mitgliedschaften](memberships.md#überall-gleich)) |
| Newsletter | die Person ist für den Newsletter eingetragen (nur, solange der Newsletter an ist, siehe [Newsletter](newsletter.md)), auf Wunsch eine Gruppe |
| Registrierung (Erziehungsberechtigte) | eine erziehungsberechtigte Person registriert sich (Name, E-Mail, Einwilligung); nach der Bestätigung (Link oder Code) gibt es die Person mit dieser Adresse als bestätigter Anmelde-Adresse, und sie ist angemeldet, auf Wunsch in einer Gruppe. Kinder kommen im Portal dazu |

**Registrieren** geht nur über ein Formular der Art *Registrierung (Erziehungsberechtigte)* (bis 0.49 *Registrierung (Familienkonto)*;
das Update benennt einen unveränderten Titel *Familienkonto anlegen* in *Als erziehungsberechtigte Person registrieren* um). Jede
Installation hat eines, und es ist
**ausgeschaltet** – auch nach dem Update von einer älteren Version, bei der sich bisher alle registrieren konnten. Schalten Sie
es ein (auf Wunsch mit Beginn und Ende): Nur solange es eingeschaltet und offen ist, zeigt die Startseite *Zum ersten Mal
registrieren*, und die alte Adresse `/register` leitet dorthin weiter; sonst steht dort, dass die Registrierung derzeit nicht
möglich ist.

**Startseite.** *Auf der Startseite zeigen* führt ein Formular dort an (solange es eingeschaltet und offen ist), unter den
öffentlichen Veranstaltungen.

Nichts passiert, bevor der Link in der Mail geöffnet **und** mit der Schaltfläche bestätigt wurde (3 Tage gültig). Bekannte Personen
werden an Adresse **und** Name erkannt; ihre Daten werden nie überschrieben. Die Seite zeigt nie, ob eine Adresse bekannt ist.
Eingesendete Daten werden verschlüsselt und gelöscht, sobald sie ausgeführt, abgelehnt oder abgelaufen sind.

### Eine Registrierung bestätigen (Erziehungsberechtigte)

Seit 02b enthält die Bestätigungsmail einer Registrierung **einen Link und einen Code**, wie die Anmeldemail
([Anmelden](login.md#anmeldemail-und-code)):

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
  ([Anmelden](login.md#wie-lange-eine-anmeldung-gilt)).
- **Jemand anderes angemeldet** in dem Browser, in dem der Link bestätigt wird: Die Adresse wird trotzdem bestätigt, dann sagt die
  Seite „Diese Bestätigung gehört zu Robin Beispiel; in diesem Browser ist Kim Beispiel angemeldet.“, mit einem Code für den Browser
  der Registrierung und – nur im Browser der Registrierung (19B) – der Schaltfläche *Stattdessen hier in diesem Browser anmelden*,
  anderswo dem Hinweis *Zuerst abmelden* ([Anmelden](login.md#ein-link-in-einem-browser-in-dem-jemand-anderes-angemeldet-ist)).
- Eine Registrierung über die API (`POST /api/v1/public/forms/{slug}`) hat keinen Browser: Ihre Bestätigungsmail enthält nur den Link,
  mit dem Betreff *Bestätigungs-Link für demo.example.org* (der Host der öffentlichen Adresse, seit 30B; vorher: *Bitte bestätigen
  Sie Ihre Registrierung – &lt;Organisation&gt;*).

```text
 Formular gesendet ──► Seite „Bitte bestätigen Sie Ihre E-Mail-Adresse“ (Feld für den Code)
     │
     ├── Code auf dieser Seite eingegeben (selber Browser) ──────► bestätigt + angemeldet ──► Portal
     ├── Link irgendwo geöffnet → Bestätigen, niemand angemeldet ► bestätigt + angemeldet ──► Portal
     └── Link geöffnet → Bestätigen, andere Person angemeldet ──► bestätigt; Auswahl: Code für den ersten Browser
                                                                    oder „Stattdessen hier in diesem Browser anmelden“
```

### Adresse

**Adresse** (*Adresse abfragen*: *Nein* – die Vorgabe –, *Optional* oder *Pflicht*; für Formulare der Arten *Für eine
Veranstaltung anmelden* und *Antrag*, seit 0.37). Das Formular fragt dann nach Straße, Postleitzahl und Ort (und einem Land aus der
Liste der ISO-Länder, leer für das eigene Land). Optional heißt: alle drei oder keines. Die Adresse wird zur **Adresse der Person**:
Eine neue Person bekommt sie, eine bekannte Person (E-Mail-Adresse und Name) ohne Adresse bekommt sie, eine bekannte Person mit
Adresse behält ihre – ein öffentliches Formular überschreibt nie Daten. Mit der Adresse stehen Rechnungen von Personen, die sich
über ein Formular angemeldet haben, mit Anschrift da, und Briefe per Post erreichen sie (siehe [Briefe](letters.md)).

`GET /public-forms` nennt `ask_address`; Anträge, die auf eine Freigabe warten, zeigen die Adresse unter *Veranstaltungen →
Formulare → Einsendungen* und in `GET /public-submissions`.

### Mindestalter öffentlicher Formulare

Jedes öffentliche Formular hat ein **Mindestalter** (*Mindestalter*, 0 bis 99 Jahre, seit 0.44). Ein neues Formular beginnt mit der
Volljährigkeit der Installation – *Erziehungsberechtigung endet mit Alter*, Standard **18**; 0 heißt: alle. Wer jünger ist, wird
**nicht angenommen**: Es wird nichts gespeichert, keine Mail verschickt, und die Seite sagt

> Dieses Formular ist für Personen ab 18 Jahren. Bitte lass dich von deiner erziehungsberechtigten Person anmelden.

mit dem Link *Zur Anmeldung im Portal (für deine erziehungsberechtigte Person)*. Kinder meldet ihre erziehungsberechtigte Person im
Portal an – die eine Person, die anmeldet, zahlt und das Kind sieht (siehe [Kinder und ihre erziehungsberechtigte Person](families.md)).

**Ohne Kinder und Erziehungsberechtigte** (Schalter *Kinder und Erziehungsberechtigte verwenden* aus, z. B. Vorlage *Verein ohne
Kinder*) meldet niemand jemand anderen an: Die Seite sagt dann nur *Dieses Formular ist für Personen ab 18 Jahren.*, ohne Hinweis
auf Erziehungsberechtigte und ohne Link zum Portal. Stellen Sie das Mindestalter ein, das der Verein braucht (z. B. 16 für eine
Jugendgruppe, die sich selbst anmeldet, oder 0).

| Art des Formulars | Wie das Alter geprüft wird |
|---|---|
| Für eine Veranstaltung anmelden, Antrag | über das **Geburtsdatum** (Pflicht): am Tag des Absendens jünger als das Mindestalter → abgelehnt. Die Seite nennt das Mindestalter über dem Geburtsdatum |
| Newsletter, Registrierung (Erziehungsberechtigte) | diese Formulare fragen kein Geburtsdatum: ein Pflicht-Häkchen **„Ich bin mindestens 18 Jahre alt.“** (mit dem Mindestalter des Formulars); ohne Häkchen wird mit derselben Meldung abgelehnt |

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

**Was vorher war (0.37–0.43):** Minderjährige nannten im Formular eine erziehungsberechtigte Person (Name, E-Mail-Adresse,
Einverständnis); diese bestätigte per Mail und wurde dann mit der minderjährigen Person verknüpft. Dieser Weg **entfällt** (0.44,
BREAKING): Mit genau einer erziehungsberechtigten Person je Kind (P38) darf ein Formular nie jemanden zur erziehungsberechtigten
Person eines Kindes machen, und die Anmeldung eines Kindes gehört in die Hand seiner erziehungsberechtigten Person. Offene
Bestätigungen solcher Erziehungsberechtigter führen nach dem Update ins Leere; Felder `guardian_…`, die an ein Formular gesendet
werden, werden nicht beachtet.

**In der Verwaltung** zeigt die Liste der Formulare das Mindestalter (*ab 18*, *alle*). **REST und MCP:** `GET /public-forms` /
`list_public_forms` haben `min_age`. **Öffentliche API** für Websites (`GET /api/v1/public/forms/{slug}`): `min_age`,
`asks_birth_date`, `asks_age_confirmation` und `login_url`; `POST /api/v1/public/forms/{slug}` lehnt eine zu junge Person mit 422
und dem Fehler `too_young` ab (mit der Meldung oben), ein fehlendes Häkchen mit dem Fehler `age_confirmed`; `age_confirmed: true`
mitsenden, wo `asks_age_confirmation` wahr ist. `minors_born_after` und die Felder `guardian_…` entfallen.

## Erwachsene und Gäste

Rollen, bei denen sich *die Person selbst* anmeldet, erscheinen im Portal unter *Meine Anmeldungen*.

**Externe Gäste** – Personen, die noch nicht in Kasmin sind, z. B. Freund:innen der Mitglieder bei einem Ehemaligen-Wochenende –
melden sich selbst über ein [öffentliches Formular](#öffentliche-formulare) der Art *Veranstaltung* an, in einer Rolle der
Veranstaltung, die für sie gedacht ist (z. B. *Gast*, siehe [Teilnehmerrollen](participant-roles.md)). Jeder Gast bestätigt die
eigene Adresse, bekommt eine eigene Rechnung und ist, wenn die Rolle eine Mitgliedsart für die Dauer einer Veranstaltung nennt, für
die Dauer der Veranstaltung Mitglied – der Anteil am Preis dafür zählt als Mitgliedsbeitrag
([Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md)). Team-Mitglieder melden sich wie gewohnt im Portal an.
Teilnehmende können keine Gäste mit einem persönlichen Link einladen (die „+1“-Einladungen früherer Versionen gibt es nicht mehr):
Geben Sie stattdessen den Link des öffentlichen Formulars weiter.

```text
  Ehemaligen-Wochenende: Rollen „Ehemalige“ (Portal) und „Gast“ (öffentliches Formular /f/ehemalige-gaeste, Art „Gast (Veranst.)“)
  Robin (Ehemalige)  Portal → Rolle Ehemalige                             → Rechnung 80,00
  Sam (Freund)       /f/ehemalige-gaeste → bestätigt die Adresse → Rolle Gast, Mitglied 4.–6. Juli → Rechnung 95,00 (davon 5,00 Beitrag)
```

Macht eine Rolle Nicht-Mitglieder für die Dauer der Veranstaltung zu Mitgliedern, fragen das Portal und öffentliche Formulare die
**Zustimmung** zu dieser Mitgliedschaft ab (Pflicht) und speichern sie bei der Anmeldung – siehe
[Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md#die-zustimmung).

## Kinder und Erziehungsberechtigte

Jedes Kind hat genau eine erziehungsberechtigte Person, die es anmeldet, für es zahlt und es im Portal sieht; die andere
erziehungsberechtigte Person ist Notfallkontakt des Kindes. Eine Familie ist eine erziehungsberechtigte Person mit ihren Kindern, und
jede Person hat ihre eigene Adresse und ihre eigenen Notfallkontakte – siehe [Kinder und ihre erziehungsberechtigte Person](families.md).

*Administration → Organisation → Kinder und Erziehungsberechtigte*:

| Einstellung | Voreinstellung |
|---|---|
| Eigener Zugang ab Alter | 14 (6 bis 18) – ab diesem Alter gibt die erziehungsberechtigte Person dem Kind im Portal eine eigene Anmelde-Adresse; das Kind sieht sein Sicherheitsblatt, kann es aber nicht ändern, und storniert oder ändert die Anmeldungen seiner erziehungsberechtigten Person nicht. Die Verwaltung kann einem Kind die Anmeldung früher erlauben ([Anmelden](login.md#kinder-und-das-mindestalter)) |
| Erziehungsberechtigung endet mit Alter | 18 – beide Seiten bekommen eine Mail; künftige Rechnungen gehen an die Person. Auch das Mindestalter neuer öffentlicher Formulare |
| Was ein Kind selbst anmeldet | bleibt verborgen; oder die erziehungsberechtigte Person erfährt, dass es eine Anmeldung gibt; oder ist sichtbar |

Ohne Kinder (globaler Schalter *Kinder und Erziehungsberechtigte verwenden* aus) sind die Einstellungen für Kinder ausgeblendet;
siehe [families.md](families.md#schalter-kinder-und-erziehungsberechtigte-verwenden).

## Seite der Person

*Personen → (Person)* zeigt die Stammdaten mit der Adresse und einen **Überblick**: erziehungsberechtigte Person, Kinder, Rollen,
Gruppen, Mitgliedschaften, Veranstaltungen mit Rolle und Status, Rechnungen, Einwilligungen und die **Anmeldung**: darf sich anmelden
oder warum nicht, jede Anmelde-Adresse mit *bestätigt* / *noch nicht bestätigt*, eine Sperre, eine frühe Anmeldung eines Kindes,
letzte Anmeldung, zweiter Faktor ([Anmelden](login.md#stand-der-anmeldung)). Veranstaltungen, Rechnungen und Einwilligungen
erscheinen nur für Rollen mit dem Recht dafür; Antworten aus Formularen wie dem Sicherheitsblatt bleiben bei der Rolle
Sicherheitsdaten. Darunter legen Rollen, die Personen bearbeiten
dürfen, die **erziehungsberechtigte Person** fest, wechseln oder beenden sie (siehe
[Erziehungsberechtigte Person wechseln](families.md#erziehungsberechtigte-person-wechseln)), verknüpfen **Kinder**; die Rolle
Sicherheitsdaten pflegt die weiteren **Notfallkontakte** der Person (z. B. die andere erziehungsberechtigte Person eines Kindes).

**Alter am heutigen Tag** (Paket 12b): Unter dem Geburtsdatum – auf der Seite der Person und im Formular der Person – zeigt Kasmin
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
Geburtsdatum, oder gleiche E-Mail-Adresse (eine Adresse gehört nur einer Person, zwei Personen damit stehen deshalb immer hier –
auch wenn das Update auf N6 eine davon anders geschrieben gelassen hat, siehe
[Anmeldung](login.md#e-mail-adressen-in-kleinbuchstaben)). Mit **Zusammenführen** wählen Sie jedes Feld aus; alles andere wechselt zum
behaltenen Eintrag. Das kann nicht rückgängig gemacht werden. Ein Zusammenführen gibt nie mehr Rechte. Es wird abgelehnt, wenn beide
Einträge eine verrechnete Anmeldung zur selben Veranstaltung oder unterschiedliche erziehungsberechtigte Personen haben (jedes Kind
hat genau eine).

## Portal: Meine Daten

> Für die Personen selbst: [Portal → Meine Daten](../portal/my-data.md), [Kinder](../portal/children.md) und [Notfallkontakte](../portal/emergency-contacts.md).

Erziehungsberechtigte ändern Telefonnummern, E-Mail-Adressen, ihre eigene Adresse und die ihrer Kinder und die Notfallkontakte –
ihre eigenen und die jedes Kindes – selbst; wer das Thema
*Geänderte Angaben* abonniert hat, wird benachrichtigt. Eine neue E-Mail-Adresse zählt, nachdem sie mit einem Link bestätigt wurde (24 Stunden), und
**ersetzt** dann die eine Adresse der Person (N3); die alte Adresse wird informiert. Links, die an die alte Adresse für die Anmeldung gesendet wurden, enden. Die Mail mit dem Link und die
Seite, die er öffnet, sagen beide, welche Adresse durch welche ersetzt wird. So ändert sich eine bestätigte Anmelde-Adresse: Die
Verwaltung kann sie nicht ändern (nur solange die Anmeldung gesperrt ist), und im Portal lässt sie sich nicht entfernen
([Anmelden](login.md#geschützte-anmelde-adressen)).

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
([Datenschutz](privacy.md#löschanfragen)).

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
