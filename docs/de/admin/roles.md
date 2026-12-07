# Rollen und Rechte

## Rollen zuweisen

*Personen → Person → Rollen* (nur Administratorinnen und Administratoren): Rolle, von, bis. Eine Person, die eine Rolle für die
Verwaltung bekommt und keine Anmelde-Adresse hat, bekommt ihre primäre E-Mail-Adresse als Anmelde-Adresse (*Verwendung →
Anmeldung*), außer eine andere Person meldet sich schon damit an ([Anmelden](login.md#wer-sich-anmelden-darf)). Bitte ernennen Sie
mindestens **zwei Administratorinnen oder Administratoren**, damit die Organisation nicht von einer Person abhängt. Die letzte
Administration kann nicht entfernt werden.

## Rollen über Gruppen

Eine Rolle lässt sich auch einer **von Hand gepflegten Gruppe** geben (*Personen → Gruppen → Gruppe → Rollen*, nur
Administrator:innen): Alle, die Mitglied der Gruppe sind, haben die Rolle, **solange sie Mitglied sind**. Das passt zu Teams, die
jedes Jahr wechseln:

```
 Gruppe „Team Sommerlager 2027“ (von Hand gepflegt)    Rollen der Gruppe
 ┌──────────────────────────────────────┐            ┌──────────────────────────────────────────┐
 │ Alex   Mitglied seit 2027-03-01      │  ───────▶  │ Betreuung – nur für „Sommerlager 2027“   │
 │ Bo     Mitglied seit 2027-04-12      │            │ Lagerleitung – nur für „Sommerlager 2027“│ (falls vergeben)
 │ Cleo   ausgetreten am 2027-08-20 ✗   │            └──────────────────────────────────────────┘
 └──────────────────────────────────────┘
 Alex und Bo haben die Rollen heute; Cleo hat sie mit Ende 2027-08-19 verloren (der Tag vor dem Austritt ist der letzte Tag).
```

- **Optional für eine Veranstaltung**, wie bei einer Person: Eine Rolle, die für die eigenen Veranstaltungen gilt (Lagerleitung,
  Betreuung), lässt sich für eine Veranstaltung vergeben; ohne Veranstaltung gilt sie für die Veranstaltungen, an denen die Person im
  Team teilnimmt.
- **Wer die Gruppe verlässt, verliert die Rolle sofort**: Wer heute entfernt wird, ist heute kein Mitglied mehr, und jede
  Rechteprüfung liest die Mitgliedschaften von heute – es gibt nichts nachzurechnen. Eine offene Sitzung in der Verwaltung verliert
  den Zugang beim nächsten Klick.
- **Nie die Rolle Administrator:in.** Administrator:innen werden immer der Person selbst zugewiesen (mit dem Schutz der letzten
  Administratorin bzw. des letzten Administrators). Die Rolle wird Gruppen nicht angeboten, und eine Zuweisung an der Oberfläche
  vorbei zählt nicht.
- **Nur von Hand gepflegte Gruppen ohne Warteliste.** Gruppen nach Regeln oder aus einer Veranstaltung ändern ihre Mitglieder von
  selbst, und mit einer Warteliste bekäme die Rolle, wer einen Platz annimmt, ohne dass jemand entscheidet. Eine Gruppe mit Rollen
  bleibt deshalb von Hand gepflegt: Ihre Art lässt sich nicht ändern, und sie bekommt keine Warteliste, solange sie Rollen hat.
- **Die Mitglieder einer solchen Gruppe sind wie Rollen geschützt**: Nur Administrator:innen nehmen sie auf und entfernen sie – von
  Hand, als Sammelaktion, über einen Import oder über die API mit einem Token mit `roles:write` (ein Token für
  KI-Assistenten zusätzlich `approvals:decide`, in REST und über MCP gleich). Wer *Personen: Bearbeiten* hat, sieht die Mitglieder, kann sie aber nicht ändern. **Automationen, öffentliche
  Formulare, Zahlungen (*nach Zahlung: in Gruppe aufnehmen*) und Wartelisten nehmen nie jemanden in eine Gruppe mit Rollen auf** – der
  Schritt wird ausgelassen. Entfernen (z. B. eine Automation *aus Gruppe entfernen*) bleibt möglich. Eine Gruppe mit Rollen löschen
  nur Administrator:innen; das Löschen nimmt ihre Rollen mit.
- Mitglieder, die eine Rolle für die Verwaltung bekommen und keine Anmelde-Adresse haben, bekommen ihre primäre E-Mail-Adresse als
  Anmelde-Adresse, wie bei einer Zuweisung an eine Person.
- Rollen über Gruppen gelten überall, wo eine Rolle gilt: Rechte in der Verwaltung, zweiter Faktor, eigene Veranstaltungen,
  Freigebende von Automationen, Vier-Augen-Prinzip bei Auslagen, die Gruppenregel *Rolle*. Die Personenseite zeigt sie unter den
  eigenen Rollen (*Über Gruppen: Betreuung · Sommerlager 2027 (Team Sommerlager 2027)*).
- **Protokoll**: Vergeben und Entziehen einer Rolle einer Gruppe (*GroupRoleAssignment.created/deleted*) und jedes Mitglied, das
  einer solchen Gruppe beitritt oder sie verlässt (*role.group_member_joined/left*, mit Gruppe und ihren Rollen).

**Vorteile:** ein Ort für das Team einer Veranstaltung; nach der Veranstaltung die Personen aus der Gruppe entfernen (oder die
Zuweisung für die Veranstaltung mit ihr auslaufen lassen), und alle Rechte sind weg. **Grenzen:** Mitglieder von Untergruppen
bekommen die Rollen der übergeordneten Gruppe nicht; eine Rolle über eine Gruppe hat keinen eigenen Zeitraum (sie gilt, solange die
Mitgliedschaft in der Gruppe läuft).

### Mehrere Gruppen und Untergruppen

**Eine Person in mehreren Gruppen hat die Rollen aller dieser Gruppen zusammen.** Kasmin liest bei jeder Rechteprüfung alle
Gruppen, in denen die Person heute Mitglied ist, und zählt ihre Rollen zu den Rollen, die die Person selbst hat – das
großzügigste Recht eines Bereichs gewinnt, wie bei mehreren Rollen einer Person. **Untergruppen geben nichts weiter:** Eine
Gruppe unter einer anderen ist eine eigene Gruppe; ihre Mitglieder bekommen ihre Rollen, nicht die der Gruppe darüber. Ebenso
bekommen Mitglieder der Gruppe darüber nicht die Rollen der Untergruppe.

**Beispiel „Team“ / „Team Sommerlager“:**

```
 Team                      (von Hand)   Rollen: Betreuung
 └─ Team Sommerlager       (von Hand)   Rollen: Lagerleitung – nur für „Sommerlager 2027“

 Person   Mitglied von                 Rollen heute                                 warum
 ───────  ───────────────────────────  ───────────────────────────────────────────  ─────────────────────────────────
 Alex     Team, Team Sommerlager       Betreuung + Lagerleitung (Sommerlager 2027)  beide Gruppen, zusammengezählt
 Bo       Team Sommerlager             Lagerleitung (Sommerlager 2027)              nur Untergruppe: NICHT Betreuung
 Cleo     Team                         Betreuung                                    NICHT Lagerleitung der Untergruppe
 Dana     Team; eigene Rolle Finanzen  Betreuung + Finanzen                         Gruppe und eigene Rollen zusammen
```

Soll Bo auch Betreuung sein: Bo zusätzlich in *Team* aufnehmen oder auch *Team Sommerlager* die Rolle *Betreuung* geben. Warum
kein Vererben: Rechte müssen dort sichtbar sein, wo sie vergeben werden. Mit Vererbung würde das Verschieben einer Gruppe unter eine
andere (oder eine Untergruppe für ein Projekt) still Rechte verteilen – z. B. das Recht, Gesundheitsdaten zu sehen, der
übergeordneten Gruppe *Sicherheit* an jedes Mitglied einer Untergruppe. Die Personenseite führt jede Rolle mit der Gruppe an, von
der sie kommt (*Über Gruppen: …*); es ist also immer klar, warum jemand ein Recht hat. Die anderen Dinge, die Gruppen entscheiden,
funktionieren genauso – siehe [Gruppen](groups.md#mehrere-gruppen-untergruppen-und-was-gruppen-entscheiden): Nur eine Aussendung an
eine Gruppe schließt ihre Untergruppen ein.

## Rechte

*Administration → Rollen* (nur Administratorinnen und Administratoren): Zugriff pro Bereich – kein Zugriff, ansehen oder bearbeiten –
und eigene Rollen, jede mit einem eigenen Namen (zwei Rollen können nicht denselben Namen haben). Voreinstellung:

| Bereich | Administration | Vorstand | Finanzen | Sicherheitsdaten | Lagerleitung | Rechnungsprüfung | Rechnungsprüfung mit Protokoll | Veranstalter:in |
|---|---|---|---|---|---|---|---|---|
| Personen, Erziehungsberechtigte, Gruppen | bearbeiten | bearbeiten | ansehen | ansehen | ansehen | – | – | ansehen (nur eigene) |
| Veranstaltungen und Teilnehmende | bearbeiten | bearbeiten | nur Preise | ansehen | bearbeiten | ansehen | ansehen | bearbeiten (nur eigene, darf sie anlegen) |
| Formulare | bearbeiten | bearbeiten | – | – | – | – | – | – |
| Finanzen | bearbeiten | bearbeiten | bearbeiten | – | – | ansehen | ansehen | – |
| Aussendungen und Mailprotokoll | bearbeiten | bearbeiten | – | – | – | – | – | – |
| Mailkonten und Absender | bearbeiten | – | – | – | – | – | – | – |
| Automatisierungen | bearbeiten | bearbeiten | – | – | – | – | – | – |
| Einstellungen | bearbeiten | bearbeiten | Rechnungs- und Buchhaltungseinstellungen | – | – | – | – | – |
| Datenschutz und Einwilligungen | bearbeiten | bearbeiten | – | – | – | – | – | – |
| Sicherheitsblätter und Gesundheitsdaten | bearbeiten | – | – | bearbeiten | – | – | – | – |
| Protokoll | bearbeiten | – | – | – | ansehen (*Veranstaltungen und Anmeldungen*, eigene Veranstaltungen, nur im Verlauf) | – | ansehen (*Finanzen und Buchhaltung*) | – |

Die Spalte **Veranstalter:in** gilt **nur für eigene Veranstaltungen** ([unten](#nur-eigene-veranstaltungen)) und darf
Veranstaltungen anlegen (*Darf eigene Veranstaltungen anlegen*, [Delegieren](#eigene-veranstaltungen-anlegen-delegieren)).
Beispiel: Die Leiterin der Theatergruppe hat die Rolle. Sie legt das Probenwochenende im März mit sich als veranstaltender
Person an, bearbeitet es und sieht seine 14 Teilnehmenden und deren Erziehungsberechtigte (*Personen: ansehen*, nur diese). Das
Sommerlager, das sie nicht veranstaltet, sieht sie nicht; ebenso keine Sicherheitsblätter, Rechnungen oder Aussendungen. Für die
Gesundheitsdaten ihrer Teilnehmenden braucht sie zusätzlich *Sicherheitsdaten* in der Rolle und die Rolle für die Veranstaltung
(*Person → Rollen → Veranstaltung*) – veranstaltende Person zu sein genügt dafür nicht.

Nur für Administratorinnen und Administratoren, gleich welche Rechte eine Rolle hat: Rollen, API-Tokens, Webhooks, Systemstatus,
öffentliche Adresse, Zeitzone und KI-Einstellungen und die Notfall-Sperre einer Anmeldung.

**Rollen und API-Tokens.** Ein Token handelt für die Administratorin oder den Administrator, die oder der es erstellt hat, aber
nur mit den angekreuzten Scopes. Seit Paket 02e zeigt der Dialog *Token erstellen* sie nach Bereichen wie die Zeilen oben –
*Personen*, *Veranstaltungen*, *Sicherheitsblatt / Gesundheitsdaten*, *Kommunikation*, *Buchhaltung*, *Automationen*,
*Administration* – mit den Spalten *Lesen*, *Schreiben* und *Admin* und einer Zeile *Global / Alles*, die nie Gesundheitsdaten
oder SEPA-Dateien enthält. Beispiel: Ein Token für die Website der Organisation braucht nur *Veranstaltungen: Lesen*, eines für
die Buchhaltungssoftware *Buchhaltung: Lesen*. Einzelheiten und die Vorlagen:
[API → Scopes wählen](api.md#scopes-wählen-das-raster-nach-bereichen-seit-paket-02e).

*Ansehen* heißt ansehen: Kein Knopf, der etwas ändert, wird gezeigt – auch kein Löschen –, und der Server lehnt eine Änderung ohnehin ab.

## Protokoll: alle oder ausgewählte Kategorien

Jeder Eintrag des Protokolls hat eine von zehn Kategorien – von *Anmeldung und Sicherheit* bis *Einstellungen und System* (die Liste mit
Beispielen: [Datenschutz](privacy.md#kategorien-des-protokolls)). Das Recht *Protokoll* einer Rolle gilt für

- **Alle Kategorien** – die Voreinstellung und das, was jede Rolle behält, die das Recht schon vor 0.34 hatte; oder
- **Ausgewählte Kategorien** – unter *Protokoll: Kategorien* ankreuzen. Einträge der anderen Kategorien sieht die Rolle **nicht**: nicht in
  der Liste, nicht in den Details, nicht im Filter, nicht in einem Export (Excel, CSV, PDF) und nicht über REST und MCP.

```text
Rolle „Sicherheitsdaten“   Protokoll: ansehen   ── ausgewählt: 5 Sicherheitsdaten
  sieht:       form.viewed (Sicherheitsblatt), list.exported (Medizin), EmergencyContact.updated …
  sieht nicht: login.succeeded, journal.posted, privacy.data_exported …
```

Wer mehrere Rollen hat, sieht, was sie zusammen öffnen: *Finanzen und Buchhaltung* über eine Rolle und *Datenschutz* über eine andere ist
beides; eine Rolle, die für alle Kategorien gilt, öffnet alle. Administratorinnen und Administratoren sehen immer alles. Eine Rolle muss
mindestens eine Kategorie wählen; ohne das Recht *Protokoll* fällt die Auswahl weg. Die Liste der Rollen zeigt die Auswahl, z. B.
*Protokoll (Ansehen: Finanzen und Buchhaltung)*.

Beispiele: Die Sicherheitsbeauftragten prüfen, wer Sicherheitsblätter und Gesundheitsdaten gelesen oder geändert hat
(*Sicherheitsdaten*); die Rechnungsprüfung prüft die Buchhaltung (*Finanzen und Buchhaltung*, die Standardrolle unten); Datenschutzbeauftragte
sehen Exporte, Einwilligungen und Löschungen (*Datenschutz*) und die Anmeldungen (*Anmeldung und Sicherheit*).

## Rechnungsprüfung

Die Rolle **Rechnungsprüfung** ist für die Rechnungsprüfer:innen eines Vereins gedacht, die jedes Jahr die Finanzen prüfen (siehe
[Buchhaltung](accounting.md#welche-abschlüsse-braucht-eine-organisation)). Sie hat *Finanzen: ansehen* und sonst nichts – wer prüft, liest
die ganze Buchhaltung und ändert nichts:

| Kann lesen | Wo |
|---|---|
| jede Buchung mit ihren Zeilen, wer sie wann gebucht hat, und ihre **Belegdatei** (Foto oder PDF) | *Buchhaltung → Buchungen* (*Anzeigen*, *Beleg*) |
| die Perioden: Daten, Stand, abgeschlossen am und von, Grund der letzten Wiedereröffnung, aktive Kostenstellen, Umlageschlüssel und – solange eine Periode offen ist – was ein Abschluss jetzt buchen würde | *Buchhaltung → Einstellungen → Buchungsperioden → Details* |
| jeden Bericht als Excel, CSV oder PDF, das **Berichtspaket** und den **Export für die Steuerberatung** | *Buchhaltung → Berichte* |
| Auslagen mit ihren Belegen, Vorschüsse, Kontenplan (mit den Ständen der Bank- und Kassakonten und der Eröffnungsbilanz), Kostenstellen, Fonds | *Buchhaltung* |
| Rechnungen (auch als PDF), Zahlungen, Rückzahlungen, das Rechnungsarchiv | *Buchhaltung* |
| Veranstaltungen mit Preisen, Raten und Teilnehmenden, um sie mit den Rechnungen zu vergleichen | *Veranstaltungen* |

**Personenbezogene Daten** sieht die Rechnungsprüfung so weit, wie diese Seiten sie zeigen: Namen der Zahlenden und ihre Adresse im PDF
der Rechnung, Zahlungen, wie sie von der Bank kamen (Name, IBAN, Verwendungszweck), Namen und IBANs bei Rückzahlungen, Namen, Zwecke und
Belege von Auslagen und Vorschüssen, Namen in den offenen Posten und im Journal, Teilnehmende von Veranstaltungen mit Stand und ermäßigten
Plätzen. Die Rechnungsprüfung sieht **nicht** die Personenseiten mit Kontaktdaten, Erziehungsberechtigten, Gruppen, Formulare und Sicherheitsblätter,
Gesundheitsdaten, Mails und Aussendungen, das Protokoll, die Datenschutzseiten (Löschanträge, Einwilligungen) und die Einstellungen, und
sie kann nicht nach Personen suchen.

Jede Ansicht eines Belegs und jeder Download – Bericht, Berichtspaket, Export – wird im Protokoll vermerkt. Wie die anderen Rollen der
Verwaltung verlangt die Rolle beim Anmelden den zweiten Faktor, wo die Installation ihn verwendet.

Bis Version 0.32 konnte die Rolle auch das Protokoll und die Datenschutzseiten lesen; das Update auf 0.33 gibt bestehenden Installationen die
neue Voreinstellung. Hat eine Administratorin oder ein Administrator die Rechte der Rolle geändert, bleiben sie – prüfen Sie sie unter
*Administration → Rollen*.

### Rechnungsprüfung mit Protokoll

Die Standardrolle **Rechnungsprüfung mit Protokoll** ist die Rechnungsprüfung plus der Teil des Protokolls, der die Buchhaltung betrifft:
*Finanzen: ansehen* und *Protokoll: ansehen* nur für die Kategorie *Finanzen und Buchhaltung*. Wer prüft, sieht dann auch, wer wann was
gebucht, storniert, bezahlt, abgeschlossen oder wieder geöffnet hat, wer den Kontenplan oder ein Budget geändert hat, und jeden Bericht,
Export und geöffneten Beleg – aber keine Anmeldungen, Änderungen an Personen, Sicherheitsdaten oder Mails.

| | Rechnungsprüfung | Rechnungsprüfung mit Protokoll |
|---|---|---|
| die ganze Buchhaltung, nur lesen | ✓ | ✓ |
| Protokoll: `journal.posted`, `Invoice.updated`, `Budget.created`, `accounting.report_exported`, `journal.receipt_viewed` … | – | ✓ |
| Protokoll: `login.succeeded`, `Person.updated`, `form.viewed`, `privacy.data_exported` … | – | – |

Geben Sie der Rechnungsprüfung eine der beiden, wie die Generalversammlung es beschlossen hat. Neue Installationen haben beide; das Update
auf 0.34 ergänzt die Rolle in bestehenden (wenn es noch keine Rolle mit diesem Schlüssel gibt; eine eigene Rolle mit demselben Namen
behält ihn, die neue bekommt eine Nummer). Wie bei allen Rollen lassen sich Rechte und Kategorien ändern.

## Geschützte Anmelde-Adressen

Die E-Mail-Adresse einer Person mit Verwaltungsrolle ist der Schlüssel zur Verwaltung. Nur Administratorinnen und Administratoren
und die Person selbst können sie ändern. Das gilt auch für Importe und für das Zusammenführen doppelter Einträge. Nur
Administratorinnen und Administratoren können eine solche Person löschen.

Für alle, auch ohne Rolle: Eine **bestätigte** Anmelde-Adresse kann im Formular der Person und über REST und MCP nicht entfernt
werden und *Anmeldung* nicht verlieren (`422`); die Person ändert sie im Portal mit einem Bestätigungslink. **Solange die Anmeldung
gesperrt ist**, dürfen Administrator:innen sie im Formular der Person entfernen oder ersetzen – für den Fall, dass jemand Fremdes das
Postfach übernommen hat. Siehe [Anmelden](login.md#geschützte-anmelde-adressen).

Die **Notfall-Sperre** (*Anmeldung vorübergehend sperren*) gibt es nur für Administrator:innen, gleich welche Rechte eine Rolle hat:
Sie beendet sofort alle Sitzungen, Links und API-Tokens der Person. Die eigene Anmeldung lässt sich nicht sperren, und die letzte
Administratorin oder der letzte Administrator, die oder der sich anmelden kann, auch nicht ([Anmelden](login.md#notfall-sperre)).

## Nur eigene Veranstaltungen

Eine Rolle kann für **Alles** gelten oder **Nur eigene Veranstaltungen** (*Administration → Rollen → Gilt für*). Lagerleitung und
Betreuung sind auf eigene Veranstaltungen eingestellt, auch in bestehenden Installationen; eine Administratorin oder ein
Administrator kann das ändern.

Eigene Veranstaltungen sind Veranstaltungen,

- für die die Rolle zugewiesen wurde (*Person → Rollen → Veranstaltung*),
- an denen die Person in einer Rolle der Art *Betreuung* oder *Team* teilnimmt ([Teilnehmerrollen](participant-roles.md)), z. B.
  im Team oder als Nachwuchs-Betreuung. Wer sich nur selbst angemeldet hat, zählt erst, wenn das Team die Anmeldung bestätigt, und
- die die Person **veranstaltet** (Feld *Veranstaltet von* der Veranstaltung, 0.36) – nur für die Bereiche *Veranstaltungen*
  und *Personen*; *Sicherheit*, *Finanzen* und die anderen brauchen die Rolle für die Veranstaltung oder einen bestätigten Platz
  im Team.

Sie zählen bis 180 Tage nach dem Ende (*Administration → Organisation → Eigene Veranstaltungen: Tage Zugriff nach dem Ende*). Personen mit einer solchen Rolle sehen diese Veranstaltungen, deren Teilnehmende und die Erziehungsberechtigten dieser Teilnehmenden,
die Listen und den Zeitplan. Hat sich ein Kind selbst angemeldet, wird seine erziehungsberechtigte Person nicht angezeigt. Alles andere ist gesperrt: andere
Veranstaltungen, Gruppen, Importe, Statistik, Aussendungen, die Liste „Zu erledigen“ und die Suche nach anderen Personen.
Gesundheitsdaten brauchen zusätzlich das Recht *Sicherheitsblätter und Gesundheitsdaten* in der Rolle und gelten dann ebenfalls nur
für die eigenen Veranstaltungen.

**Betreuende** haben keinen Zugang zur Verwaltung. Sie finden *Meine Veranstaltungen (Team)* im Portal, mit Teilnehmenden, Kontakten,
Busliste und Geburtstagen. Jede Ansicht wird protokolliert, und ein Link in einer Mail reicht nicht, um sie zu öffnen.

## Eigene Veranstaltungen anlegen (Delegieren)

Der Schalter **Darf eigene Veranstaltungen anlegen** einer Rolle (*Administration → Rollen*) lässt Personen Veranstaltungen mit
sich selbst als veranstaltender Person eintragen und nur diese bearbeiten – z. B. die Leitungen von Gruppen oder Kreisen. Die
Standardrolle **Veranstalter:in** hat ihn (nur eigene Veranstaltungen, *Personen: Ansehen*, *Veranstaltungen: Bearbeiten*).
**Alle** Veranstaltungen zu bearbeiten bleibt *Veranstaltungen: Bearbeiten* mit *Gilt für: alles*; Administrator:innen und diese
Rollen tragen jede Person als veranstaltende Person ein. Das Recht lässt sich auch über eine Gruppe vergeben. Einzelheiten,
Beispiele und die Regeln für REST/MCP: [Wiederkehrende Termine, Kalender und veranstaltende
Personen](calendar.md#delegieren-das-recht-darf-eigene-veranstaltungen-anlegen).
