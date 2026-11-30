# Anmeldung: Fragen, öffentliche Formulare, Erziehungsberechtigte

## Fragen einer Veranstaltung

1. *Veranstaltungen → Formulare → Neu*: Art **Fragen einer Veranstaltung**. Jede Frage wird *pro teilnehmender Person* oder *einmal pro Familie*
   (geteilt von den Kindern mit genau denselben Erziehungsberechtigten, siehe [families.md](families.md)) gestellt; Einwilligungen, die als Pflicht markiert sind, müssen gegeben werden.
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
| Bewerbung | wartet unter *Veranstaltungen → Formulare → Einsendungen*; nach der Freigabe: Mitgliedschaft, Gruppe und Willkommensmail. Ohne Freigabe geschieht das sofort |
| Newsletter | die Person ist für den Newsletter eingetragen (nur, solange der Newsletter an ist, siehe [Newsletter](newsletter.md)), auf Wunsch eine Gruppe |
| Registrierung (Familienkonto) | eine erziehungsberechtigte Person registriert sich (Name, E-Mail, Einwilligung); nach der Bestätigung gibt es die Person mit dieser Adresse als bestätigter Anmelde-Adresse, und sie ist angemeldet, auf Wunsch in einer Gruppe. Kinder kommen im Portal dazu |

**Registrieren** geht nur über ein Formular der Art *Registrierung (Familienkonto)*. Jede Installation hat eines, und es ist
**ausgeschaltet** – auch nach dem Update von einer älteren Version, bei der sich bisher alle registrieren konnten. Schalten Sie
es ein (auf Wunsch mit Beginn und Ende): Nur solange es eingeschaltet und offen ist, zeigt die Startseite *Zum ersten Mal
registrieren*, und die alte Adresse `/register` leitet dorthin weiter; sonst steht dort, dass die Registrierung derzeit nicht
möglich ist.

**Startseite.** *Auf der Startseite zeigen* führt ein Formular dort an (solange es eingeschaltet und offen ist), unter den
öffentlichen Veranstaltungen.

Nichts passiert, bevor der Link in der Mail geöffnet **und** mit der Schaltfläche bestätigt wurde (3 Tage gültig). Bekannte Personen
werden an Adresse **und** Name erkannt; ihre Daten werden nie überschrieben. Die Seite zeigt nie, ob eine Adresse bekannt ist.
Eingesendete Daten werden verschlüsselt und gelöscht, sobald sie ausgeführt, abgelehnt oder abgelaufen sind.

### Adresse und Minderjährige

**Adresse** (*Adresse abfragen*: *Nein* – die Vorgabe –, *Optional* oder *Pflicht*; für Formulare der Arten *Für eine
Veranstaltung anmelden* und *Antrag*, seit 0.37). Das Formular fragt dann nach Straße, Postleitzahl und Ort (und einem Land in
zwei Buchstaben, leer für das eigene Land). Optional heißt: alle drei oder keines. Die Adresse wird zur **Adresse der Person**:
Eine neue Person bekommt sie, eine bekannte Person (E-Mail-Adresse und Name) ohne Adresse bekommt sie, eine bekannte Person mit
Adresse behält ihre – ein öffentliches Formular überschreibt nie Daten. Mit der Adresse stehen Rechnungen von Personen, die sich
über ein Formular angemeldet haben, mit Anschrift da, und Briefe per Post erreichen sie (siehe [Briefe](letters.md)).

**Minderjährige** nennen eine erziehungsberechtigte Person – bei jedem Formular mit Geburtsdatum (Veranstaltung, Antrag),
solange *Kinder und Erziehungsberechtigte verwenden* an ist, ohne eigene Einstellung im Formular. Wer am Tag des Absendens
jünger ist als das Alter, mit dem Erziehungsberechtigungen enden (*Erziehungsberechtigung endet mit Alter*, Vorgabe 18), sieht den
Kasten *Erziehungsberechtigte Person (unter 18)*, sobald das Geburtsdatum eingetragen ist (ohne JavaScript ist der Kasten immer
da, mit dem Hinweis): Vor- und Nachname, E-Mail-Adresse und das Häkchen *Meine erziehungsberechtigte Person ist mit der Anmeldung
und der Verarbeitung meiner Daten einverstanden*. Für Minderjährige sind alle vier Pflicht.

```text
Mia (13) schickt das Formular ──► bestätigt ihre E-Mail-Adresse (Link, 3 Tage)
                                    │
                                    ├─ Mia wird gefunden oder angelegt (E-Mail-Adresse + Name), ihre Adresse ergänzt,
                                    │  sie wird angemeldet (Altersregel, Plätze, Warteliste wie immer)
                                    ├─ die Zustimmung, die Mia gegeben hat, wird mit ihrem Text gespeichert (Kommunikation → Einwilligungen und Abmeldungen)
                                    └─ Mail an die erziehungsberechtigte Person Sam Lee: „<Verein>: Bitte bestätigen …“ (14 Tage)
                                          │
                                          ├─ Sam bestätigt ─► Sam wird gefunden oder angelegt (E-Mail-Adresse + Name),
                                          │                   als erziehungsberechtigt mit Mia verknüpft, zahlt ab jetzt für Mia,
                                          │                   bekommt Mias Adresse, wenn Sam keine hat, kann sich mit der Adresse anmelden
                                          └─ Sam tut nichts ─► es wird nichts verknüpft; der Link läuft ab
```

Regeln, damit niemand erziehungsberechtigt für ein fremdes Kind wird:

- **Erst die Bestätigung verknüpft.** Das Formular selbst verknüpft niemanden; die Mail beweist das Postfach der
  erziehungsberechtigten Person (Double-Opt-in), und die Zustimmung wird zweimal gespeichert: die der minderjährigen Person im
  Formular und die der erziehungsberechtigten Person mit dem Link.
- **Personen werden wie bei jedem öffentlichen Formular gefunden:** an E-Mail-Adresse **und** Name, sonst neu angelegt. Die Adresse
  einer anderen Person wird nie als Login übernommen: Eine erziehungsberechtigte Person mit einer Adresse, mit der sich jemand
  anderer anmeldet, bekommt die Adresse ohne *Anmeldung*. Die E-Mail-Adresse einer minderjährigen Person wird nie zur
  Login-Adresse (sie ist oft das Postfach der Erziehungsberechtigten); die Erziehungsberechtigten geben dem Kind ab dem
  Mindestalter einen eigenen Login, wie immer.
- **Eine minderjährige Person, die schon Erziehungsberechtigte hat, bekommt keine über ein Formular.** Kasmin fragt niemanden,
  vermerkt es im Protokoll und benachrichtigt die Verwaltung (Benachrichtigung *Anmeldungen*) – tragen Sie die
  erziehungsberechtigte Person auf der Personenseite ein, wenn es stimmt. Ebenso, wenn die minderjährige Person keine weitere
  erziehungsberechtigte Person bekommen kann (die meisten je Kind, eine Rolle für die Verwaltung).
- **Kein Betreff, den Fremde wählen, und höchstens 3 am Tag.** Die Mail an die erziehungsberechtigte Person hat einen neutralen
  Betreff mit dem Vereinsnamen („Verein: Bitte bestätigen Sie eine Erziehungsberechtigung“); der im Formular getippte Name steht
  nur im Text, und zwar nur mit Buchstaben, Leerzeichen, Apostrophen und Bindestrichen (keine Adresse und kein Link, den ein
  Mailprogramm anklickbar macht). Höchstens **3** solche Mails gehen am Tag an eine Adresse und kommen von einer Adresse eines
  Formulars; darüber schickt Kasmin nichts, die einsendende Person merkt keinen Unterschied, und die Verwaltung wird
  benachrichtigt (Benachrichtigung *Anmeldungen*). Beispiel: Jemand schickt das Formular an einem Tag viermal und nennt jedes
  Mal `chefin@example.org` – drei Mails gehen hinaus, die vierte nicht.
- **Erziehungsberechtigte über ein Formular nur für eine Person, die das Formular neu angelegt hat.** Findet das Formular eine
  schon bekannte Person (gleiche E-Mail-Adresse und gleicher Name), fragt Kasmin ebenfalls niemanden und benachrichtigt die
  Verwaltung. Der Link des Formulars beweist nur, dass jemand das Postfach liest – ein gemeinsames Familienpostfach oder eine
  alte Adresse –, nicht, dass es diese Person ist. Beispiel: Mia (13) wurde ohne Erziehungsberechtigte mit der Familienadresse
  `lee@example.org` importiert; jemand anderer, der dieses Postfach liest, schickt das Formular als „Mia Lee“ und nennt sich
  selbst – Mia bekommt keine neue erziehungsberechtigte Person, die Verwaltung prüft und verknüpft auf Mias Seite.
- Wenn die erziehungsberechtigte Person bestätigt, gelten wieder die Regeln jeder Verknüpfung: Wurde inzwischen das Geburtsdatum
  so korrigiert, dass die Person volljährig ist, oder hat sie auf anderem Weg Erziehungsberechtigte bekommen, sagt die Seite,
  warum nichts verknüpft wird.
- Die Anmeldung einer minderjährigen Person wartet nicht auf die erziehungsberechtigte Person: Sie entsteht, wenn die
  minderjährige Person bestätigt, nach den Regeln der Rolle (Mindestalter, Plätze). Rechnungen von davor gehen an die
  minderjährige Person, spätere an die erziehungsberechtigte: Mit der Bestätigung gelten die Anmeldungen, die die
  minderjährige Person über ein Formular gemacht hat, als von der erziehungsberechtigten Person gemacht (seit 0.39.1) – Sam
  sieht sie im Portal, und der nächste Rechnungslauf verrechnet sie an Sam, auch mit Geschwisterrabatt, wie jede Anmeldung
  eines Kindes durch seine Erziehungsberechtigten. Beispiel: Mias Anzahlungsrechnung wurde vor Sams Bestätigung ausgestellt
  und bleibt bei Mia; die Restzahlung geht an Sam.

Anträge, die auf eine Freigabe warten, zeigen Adresse und genannte erziehungsberechtigte Person unter *Veranstaltungen →
Formulare → Einsendungen* und in `GET /public-submissions` (`answers.guardian`); `GET /public-forms` hat `ask_address`.
Eine Website, die das Formular über die öffentliche API schickt (`POST /api/v1/public/forms/{slug}`), wird seit 0.39.1 dasselbe
gefragt: `GET /api/v1/public/forms/{slug}` nennt `ask_address` und `minors_born_after`, und die Einsendung einer
minderjährigen Person ohne `guardian_first_name`, `guardian_last_name`, `guardian_email` und `guardian_consent` – oder ohne
eine verlangte Adresse – wird mit 422 abgelehnt (vorher nahm die API beides ohne an).

## Erwachsene und Gäste

Rollen, bei denen sich *die Person selbst* anmeldet, erscheinen im Portal unter *Meine Anmeldungen*. Mit **Gäste** in der Veranstaltung
kann eine teilnehmende Person so viele Gäste einladen: Jeder Gast bekommt einen persönlichen Link, meldet sich selbst an und bekommt
eine eigene Rechnung. Gäste werden in der Rolle angemeldet, bei der *Gäste melden sich in dieser Rolle an* gesetzt ist; ohne eine
solche Rolle kann niemand Gäste einladen ([Teilnehmerrollen](participant-roles.md)).

Macht eine Rolle Nicht-Mitglieder für die Dauer der Veranstaltung zu Mitgliedern, fragen das Portal, öffentliche Formulare und das
Formular eines Gastes die **Zustimmung** zu dieser Mitgliedschaft ab (Pflicht) und speichern sie bei der Anmeldung – siehe
[Mitgliedschaft für die Dauer einer Veranstaltung](event-memberships.md#die-zustimmung).

## Kinder und Erziehungsberechtigte

Familien werden nicht gespeichert: Wer über Erziehungsberechtigte verbunden ist, ist eine Familie; jedes Kind hat eine zahlende
erziehungsberechtigte Person, und jede Person hat ihre eigene Adresse und ihre eigenen Notfallkontakte – siehe
[Familien, Erziehungsberechtigte und wer zahlt](families.md).

*Administration → Organisation → Kinder und Erziehungsberechtigte*:

| Einstellung | Voreinstellung |
|---|---|
| Erziehungsberechtigte pro Kind (höchstens) | 3 – für jedes Kind gleich, keine Ausnahme für ein einzelnes Kind; Erziehungsberechtigte laden einander im Portal ein; Administratorinnen und Administratoren werden benachrichtigt |
| Eigener Zugang ab Alter | 14 (6 bis 18) – ab diesem Alter geben die Erziehungsberechtigten ihrem Kind im Portal eine eigene Anmelde-Adresse; das Kind sieht sein Sicherheitsblatt, kann es aber nicht ändern, und storniert oder ändert die Anmeldungen seiner Erziehungsberechtigten nicht. Die Verwaltung kann einem Kind die Anmeldung früher erlauben ([Anmelden](login.md#kinder-und-das-mindestalter)) |
| Erziehungsberechtigung endet mit Alter | 18 – beide Seiten bekommen eine Mail; künftige Rechnungen gehen an die Person |
| Was ein Kind selbst anmeldet | bleibt verborgen; oder die Erziehungsberechtigten erfahren, dass es eine Anmeldung gibt; oder ist sichtbar |

Ohne Kinder (globaler Schalter *Kinder und Erziehungsberechtigte verwenden* aus) sind die Einstellungen für Kinder ausgeblendet;
siehe [families.md](families.md#schalter-kinder-und-erziehungsberechtigte-verwenden).

## Seite der Person

*Personen → (Person)* zeigt die Stammdaten mit der Adresse und einen **Überblick**: Erziehungsberechtigte, wer zahlt, Kinder, Rollen,
Gruppen, Mitgliedschaften, Veranstaltungen mit Rolle und Status, Rechnungen, Einwilligungen und die **Anmeldung**: darf sich anmelden
oder warum nicht, jede Anmelde-Adresse mit *bestätigt* / *noch nicht bestätigt*, eine Sperre, eine frühe Anmeldung eines Kindes,
letzte Anmeldung, zweiter Faktor ([Anmelden](login.md#stand-der-anmeldung)). Veranstaltungen, Rechnungen und Einwilligungen
erscheinen nur für Rollen mit dem Recht dafür; Antworten aus Formularen wie dem Sicherheitsblatt bleiben bei der Rolle
Sicherheitsdaten. Darunter fügen Rollen, die Personen bearbeiten
dürfen, **Erziehungsberechtigte** hinzu und beenden sie (und wählen, wer zahlt), verknüpfen **Kinder**; die Rolle Sicherheitsdaten pflegt die weiteren
**Notfallkontakte** der Person.

## Doppelte Einträge

*Personen → Doppelte Einträge* (Administration, Vorstand) führt wahrscheinliche Doppelte an: gleicher Name, ähnlicher Name und gleiches
Geburtsdatum, oder gleiche Adresse und ähnlicher Vorname. Mit **Zusammenführen** wählen Sie jedes Feld aus; alles andere wechselt zum
behaltenen Eintrag. Das kann nicht rückgängig gemacht werden. Ein Zusammenführen gibt nie mehr Rechte. Es wird abgelehnt, wenn beide
Einträge eine verrechnete Anmeldung zur selben Veranstaltung haben.

## Portal: Meine Daten

Erziehungsberechtigte ändern Telefonnummern, E-Mail-Adressen, ihre eigene Adresse und die ihrer Kinder, wer von ihnen für ein Kind zahlt, und
ihre Notfallkontakte selbst; wer das Thema
*Geänderte Angaben* abonniert hat, wird benachrichtigt. Eine neue E-Mail-Adresse zählt, nachdem sie mit einem Link bestätigt wurde (24 Stunden); alle anderen
Adressen der Person werden informiert. Links, die an die alte Adresse für die Anmeldung gesendet wurden, enden. Die Mail mit dem Link und die Seite, die er öffnet, sagen beide,
welche Adresse durch welche ersetzt wird oder dass eine Adresse dazukommt. So ändert sich eine bestätigte Anmelde-Adresse: Die
Verwaltung kann sie nicht entfernen (nur solange die Anmeldung gesperrt ist), und die letzte Anmelde-Adresse lässt sich im Portal
nicht entfernen ([Anmelden](login.md#geschützte-anmelde-adressen)).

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
