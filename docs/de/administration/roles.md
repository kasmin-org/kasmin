# Rollen und Rechte

## Wofür ist das?

Die Anmeldung gibt jeder Person nur ihre eigenen Daten im Portal. **Was jemand in der Verwaltung sehen und ändern darf, bestimmt
allein seine Rolle.** Eine Rolle legt für zehn Bereiche fest, ob die Person nichts sieht, nur **ansehen** oder auch **bearbeiten**
darf. Eine Gruppe gibt nie Rechte, gleich wer darin ist.

Rollen und ihre Zuweisung verwalten nur **Administratorinnen und Administratoren**.

## Die Rollen im Überblick

Kasmin bringt acht Rollen mit. Sie lassen sich ändern, und Sie können eigene anlegen.

| Rolle | Gilt für | Darf |
|---|---|---|
| Administration | alles | alles, und als Einzige: Rollen, API-Tokens, Webhooks, Systemstatus, Globale Einstellungen, E-Mail-Versand (Mailkonten), die Notfall-Sperre einer Anmeldung |
| Vorstand | alles | in allen Bereichen bearbeiten außer *Gesundheitsdaten* und *Protokoll* |
| Finanzen | alles | *Finanzen* bearbeiten, *Personen* ansehen, bei Veranstaltungen die Preise, die Rechnungs- und Buchhaltungseinstellungen |
| Gesundheitsdaten | alles | *Gesundheitsdaten* bearbeiten, *Personen* und *Veranstaltungen* ansehen |
| Leitung | nur eigene Veranstaltungen | *Personen* ansehen, *Veranstaltungen* bearbeiten; sieht im Verlauf einer Person die Änderungen der Anmeldungen |
| Veranstalter:in | nur eigene Veranstaltungen | wie die Leitung, und darf eigene Veranstaltungen anlegen |
| Team | nur eigene Veranstaltungen | **kein Zugang zur Verwaltung**; im Portal *Meine Veranstaltungen (Team)* |
| Rechnungsprüfung | alles | *Finanzen* und deren Teil des Protokolls ansehen, nichts ändern |

Die zehn Bereiche heißen: *Personen und Gruppen*, *Veranstaltungen und Teilnehmende*, *Formulare*, *Finanzen*, *Aussendungen und
Mailprotokoll*, *Automatisierungen*, *Einstellungen*, *Datenschutz und Einwilligungen*, *Gesundheitsdaten* und *Protokoll*.
*Ansehen* heißt ansehen: Kein Knopf, der etwas ändert, wird gezeigt, und der Server lehnt eine Änderung ohnehin ab.

## Beispiel

Der **Musikverein Musterdorf** hat vier Rollenträger:innen:

| Person | Rolle | Was sie sieht |
|---|---|---|
| Anna Beispiel | Administration | alles |
| Georg Lechner (Obmann) | Vorstand | alles außer Gesundheitsdaten und Protokoll |
| Clara Muster (Kassierin) | Finanzen | Buchhaltung, Rechnungen, Zahlungen; Personen nur zum Ansehen |
| Dora Beispiel (Obfrau der Jugendkapelle) | Veranstalter:in | legt das Frühjahrskonzert am 17. April 2027 an und bearbeitet es; sieht dessen 14 Mitwirkende, aber keine anderen Veranstaltungen, Rechnungen oder Aussendungen |

Für Gesundheitsdaten ihrer Mitwirkenden bräuchte Dora zusätzlich das Recht *Gesundheitsdaten* ([Wer sieht Gesundheitsdaten?](#wer-sieht-gesundheitsdaten)).

## So geht’s

### Eine Rolle zuweisen

1. *Personen → Person*, Reiter **Rollen**, **Rolle zuweisen** (nur Administrator:innen).
2. Wählen Sie die **Rolle**. Bei einer Rolle für eigene Veranstaltungen können Sie eine **Veranstaltung** wählen; ohne Veranstaltung
   gilt sie für jede Veranstaltung, in deren Team die Person ist.
3. Tragen Sie **Von** und **Bis** ein, wenn die Rolle nur eine Zeit lang gilt.

Ernennen Sie mindestens **zwei Administrator:innen**, damit der Verein nicht an einer Person hängt. Die letzte Administration lässt
sich nicht entfernen. Eine Person mit Verwaltungsrolle meldet sich wie alle mit ihrer E-Mail-Adresse an
([Anmelden](login.md)); jede ihrer Anmeldungen wird allen Administrator:innen gemeldet.

### Eine eigene Rolle anlegen oder ändern

1. *Administration → Rollen*, **Rolle anlegen** oder bei einer Rolle **Bearbeiten**.
2. Geben Sie einen **Namen** (jeder nur einmal) und stellen Sie bei **Zugang zur Verwaltung** ein, ob die Rolle die Verwaltung öffnet.
3. Wählen Sie bei **Gilt für**: *Alles* oder *Nur eigene Veranstaltungen*.
4. Wählen Sie bei jedem Bereich *Kein Zugriff*, *Ansehen* oder *Bearbeiten*.
5. **Darf eigene Veranstaltungen anlegen** erlaubt, Veranstaltungen mit sich selbst als Veranstalter:in einzutragen und nur diese
   zu bearbeiten ([Veranstaltungen anlegen](../events/calendar.md#mitgliedern-erlauben-eigene-veranstaltungen-anzulegen)).

Rollen lassen sich nicht löschen. Wollen Sie eine nicht mehr verwenden, nehmen Sie ihr den Zugang zur Verwaltung oder weisen Sie
sie niemandem zu.

## Gut zu wissen

**Nur eigene Veranstaltungen.** Eine solche Rolle (*Leitung*, *Veranstalter:in*, *Team*) öffnet nur Veranstaltungen,

- für die die Rolle der Person zugewiesen wurde,
- bei denen die Person im Team ist (eine Teilnehmerrolle der Art *Team*; wer sich nur selbst anmeldet, zählt erst nach der
  Bestätigung durch das Team), oder
- die sie selbst veranstaltet (*Veranstaltet von*) – nur für *Veranstaltungen* und *Personen*.

Das gilt bis 180 Tage nach dem Ende (*Administration → Organisation → Eigene Veranstaltungen: Tage Zugriff nach dem Ende*). Die
Person sieht deren Teilnehmende und Erziehungsberechtigte, Listen und Zeitplan, aber keine anderen Veranstaltungen, Gruppen, Importe,
Statistiken, Aussendungen und keine anderen Personen. Die Anmeldung allein gibt keine Rechte: Wer nur im Team einer Veranstaltung
steht, aber keine Rolle hat, sieht nichts.

**Das Protokoll.** Eine Rolle mit dem Recht *Protokoll* sieht die Einträge der Bereiche, die sie sehen darf – wer *Finanzen* sieht, sieht
das Protokoll der Finanzen. Eine Auswahl der Kategorien gibt es nicht. In der Liste, den Details, dem Filter, jedem Export und über REST
und MCP fehlen die anderen Einträge. Wer mehrere Rollen hat, sieht, was sie zusammen öffnen. Nur eine Rolle für eigene Veranstaltungen
öffnet die Seite *Audit-Protokoll* nie. Die Kategorien stehen unter [Datenschutz](privacy.md#das-audit-protokoll).

**Die Rechnungsprüfung.** Sie ist für die Prüfer:innen gedacht, die jedes Jahr die Finanzen kontrollieren ([Buchhaltung](../accounting/reports.md)).
Sie liest Buchungen samt Belegen, Perioden, Berichte, das Berichtspaket und den Export für die Steuerberatung, Rechnungen, Zahlungen,
Auslagen und das Protokoll der Finanzen. Sie sieht keine Personenseiten, Formulare, Sicherheitsblätter, Mails und Aussendungen, keine
Datenschutzseiten und keine Einstellungen, und sie kann nicht nach Personen suchen. Jedes Öffnen eines Belegs und jeder Export steht im
Protokoll.

**E-Mail-Versand.** Mailkonten (Server, Zugang, Absender) bearbeiten nur Administrator:innen, auch wenn eine andere Rolle *Einstellungen*
bearbeiten darf. Wer ein Mailkonto ändern kann, könnte den Server umstellen und Kasmin das gespeicherte Passwort schicken lassen.

**Die Adresse einer Person mit Verwaltungsrolle.** Sie ist der Schlüssel zur Verwaltung. Nur Administrator:innen und die Person selbst
ändern sie, und nur Administrator:innen löschen so eine Person.

### Wer sieht Gesundheitsdaten?

Gesundheitsdaten sind die Antworten der Formulare mit *Enthält Gesundheitsdaten* (z. B. das Sicherheitsblatt), alle *vertraulichen* Felder, die Notfallkontakte und die vertraulichen Listen einer Veranstaltung samt der Mappe der Veranstaltung ([Listen](../events/lists.md)).

- **Administrator:innen** sehen sie immer.
- **Alle anderen** nur mit dem Recht *Gesundheitsdaten* in einer ihrer Rollen: *Ansehen* zum Lesen, *Bearbeiten* zum Ändern. Die Rolle *Gesundheitsdaten* hat es von Haus aus, der *Vorstand* nicht.
- Gilt die Rolle nur für **eigene Veranstaltungen**, dann nur für diese Veranstaltungen. Als Leitung oder Veranstalter:in genügt es nicht, die Veranstaltung selbst anzulegen.
- Das **Team** sieht sie im Portal nie, auch nicht mit einer Rolle ([Team](../portal/team.md)). Erziehungsberechtigte sehen die Daten ihrer Kinder im Portal.

Jede Ansicht wird protokolliert ([Datenschutz](privacy.md#das-audit-protokoll)).

**Was nicht an Rollen hängt.**

- Erziehungsberechtigte sehen die Anmeldungen und Angaben ihrer Kinder im Portal bis zum 18. Geburtstag; das ist eine feste Regel
  ([Kinder und Erziehungsberechtigte](../people/families.md)).
- Die **Mitgliedsnummer** ändert, wer Personen bearbeiten darf ([Stammdatenfelder](../people/person-fields.md)).
- Ein **API-Token** handelt für die Administratorin oder den Administrator, die oder der es erstellt hat, und nur mit den angekreuzten
  Bereichen ([Tokens](../../api/tokens.md)).

## Typische Fehler

- **Jemand im Team sieht nichts.** Das Team einer Veranstaltung gibt keine Rechte. Weisen Sie der Person die Rolle *Team* zu, einmal,
  ohne Veranstaltung.
- **Die Leitung sieht die Gesundheitsdaten nicht.** Das ist richtig so: [Wer sieht Gesundheitsdaten?](#wer-sieht-gesundheitsdaten)
- **Die Rolle lässt sich nicht entfernen.** Es ist die letzte Administration, die sich anmelden kann.
- **Die Kassierin ändert Mailkonten nicht.** Das ist gewollt; nur Administrator:innen tun es.

## Verwandte Themen

- [Anmelden](login.md)
- [Datenschutz und Audit-Protokoll](privacy.md)
- [Veranstaltungen anlegen](../events/calendar.md#mitgliedern-erlauben-eigene-veranstaltungen-anzulegen)
- [Buchhaltung: Berichte](../accounting/reports.md)
- [API: Tokens](../../api/tokens.md)
