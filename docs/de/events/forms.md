# Formulare

## Wofür ist das?

Mit Formularen fragen Sie Dinge ab, die Sie für eine Veranstaltung wissen müssen: Allergien, Krankenversicherung,
Anreise, Notfallkontakte, Einwilligungen für Fotos. Es gibt zwei Arten:

- **Person** (z. B. der **Gesundheitsbogen**): gilt für alle Veranstaltungen, wird im Portal ausgefüllt und einmal im Jahr bestätigt.
- **Fragen einer Veranstaltung**: werden bei der Anmeldung beantwortet, nur für diese Veranstaltung.

Alle Antworten sind verschlüsselt gespeichert. Felder mit dem Häkchen *Vertraulich* sieht nur, wer Gesundheitsdaten sehen darf ([Wer sieht Gesundheitsdaten?](../administration/roles.md#wer-sieht-gesundheitsdaten)).

## Wann nehme ich es, wann etwas anderes?

- **Dieselbe Angabe brauchen Sie für jede Veranstaltung** (Allergien, Impfungen)? Dann ein Formular der Art *Person*: Die Familie
  füllt es einmal aus, bestätigt es jährlich, und es steht schon vorausgefüllt da.
- **Nur eine Veranstaltung fragt es** (Anreise, Zimmerwunsch, „Ich bevollmächtige …“)? Dann *Fragen einer Veranstaltung*.
- **Ein Wert soll beim Menschen stehen bleiben** (z. B. *Erste Hilfe bis*)? Dann ein [Stammdatenfeld](../people/person-fields.md);
  eine Frage kann in so ein Feld schreiben (unten).
- Wer nur wissen will, ob jemand kommt, braucht kein Formular: Die Anmeldung genügt.

## Beispiel

Das Ferienlager Waldwiese hat den Gesundheitsbogen der Installation (Notfallkontakte, Krankenversicherung, Ernährung, Allergien,
Medikamente, Fotoeinwilligung) und stellt für das Lager 2027 eine Frage der Veranstaltung: *Anreise mit dem Bus oder selbst?* Die
Erziehungsberechtigten von Kim (9) füllen im Portal den Gesundheitsbogen aus und beantworten bei der Anmeldung die Anreise. Wer
Gesundheitsdaten sehen darf, liest *Ja, und zwar: Nüsse* in der Liste für die Küche; die Anreise steht in der Liste *Antworten*.

## So geht’s

### Ein Formular anlegen

1. *Personen → Formulare → Formulare*, **Neu**. **Art**: *Person (gilt für alle Veranstaltungen)* oder *Fragen einer Veranstaltung*
   (lässt sich später nicht mehr ändern).
2. **Name** und, wenn Sie wollen, **Beschreibung**.
3. Bei der Art *Person*:
   - **Für**: wer es ausfüllt ([siehe unten](#festlegen-für-wen-ein-formular-gilt)).
   - **Höchstalter**: bis einschließlich dieses Alters gilt das Formular (leer: ohne Grenze).
   - **Bestätigen alle … Tage**: z. B. 365 für jährlich.
   - **Notfallkontakte anzeigen**: zeigt oben die Notfallkontakte der Person.
   - **Enthält Gesundheitsdaten**: Die Antworten sieht in der Verwaltung nur, wer Gesundheitsdaten sehen darf.
   - **Für Veranstaltungen verlangen**: Wer es nicht ausgefüllt oder bestätigt hat, steht in der Liste *Fehlende Formulare*,
     im Dashboard und als Aufgabe im Portal, und Kasmin erinnert per Mail (unten).
4. Unter **Felder** **Feld hinzufügen**, dann **Speichern**.

Wer den Gesundheitsbogen und die Listen nicht von Hand bauen will, legt beides mit **Kinder-Inhalte anlegen** oder **Ferienlager-Inhalte
anlegen** an (*Administration → Globale Einstellungen*; das Ferienlager fragt zusätzlich nach Impfungen, Mitversicherung und
Schwimmen). Was schon da ist, bleibt unverändert.

### Fragen hinzufügen

Jedes Feld hat einen **Typ**, eine **Bezeichnung**, einen **Hilfetext (Tooltip)** und die Häkchen **Pflichtfeld** und
**Vertraulich**. Die Felder sind eingeklappt; **Klonen** kopiert eines. Jede Änderung speichert eine neue **Version**; bestehende
Antworten behalten ihre. Eine Bezeichnung darf in einem Formular nur einmal vorkommen.

| Typ | Wofür |
|---|---|
| **Text** | ein Wort, ein Satz oder – mit *Mehrzeilig* – mehrere Zeilen. *Nummer prüfen* kontrolliert die Prüfziffer einer österreichischen, deutschen oder Schweizer Versicherungsnummer |
| **Auswahl** | Ja/Nein, Größen, Krankenversicherungen; *Mehrere möglich* erlaubt mehrere |
| **Zahl**, **Datum** | mit *Kleinster Wert* und *Größter Wert* |
| **Jahr seit Geburt (z. B. Impfungen)** | nur in Personenformularen: Die Person wählt ein Jahr von der Geburt bis heute, daneben *Nein* oder *Unbekannt*; angezeigt als „2010 (Vincent war 3 Jahre alt)“ |
| **Telefon**, **E-Mail** | werden beim Speichern geprüft |
| **Einwilligung** | Ja oder Nein, z. B. zu Fotos |
| **Stammdatenfeld (schreibt in das Feld)** | nur Fragen einer Veranstaltung: Die Antwort kommt in das Feld der Person (unten) |

Wiederholbare Gruppen und Personenauswahlen gibt es nicht: Mehrere Zeilen sind ein Text mit mehreren Zeilen, eine andere Person
ist ein Text mit ihrem Namen.

#### Möglichkeiten einer Auswahl festlegen

1. Typ **Auswahl** wählen. Bei **Möglichkeiten** **Möglichkeit hinzufügen**, oder **Ja/Nein einfügen** und **Krankenversicherungen
   einfügen** für fertige Listen.
2. **Mit Textfeld** fragt dazu nach einem Text (*Ja, und zwar:* → „Nüsse“). **Nichts zu melden** markiert eine echte Antwort, auf die
   niemand achten muss (*Keine*): Sie fehlt auf Listen mit *Nur Personen mit Angabe*.
3. **Umbenennen ändert keine Antwort** (aus *Schwimmer* wird überall *Kann schwimmen*). Soll etwas eine andere Bedeutung haben,
   legen Sie eine neue Möglichkeit an.
4. **Entfernen:** Gibt es Antworten, bleibt die Möglichkeit grau als *nicht mehr angeboten* stehen; wer sie gewählt hat, behält sie. **Wieder
   anbieten** holt sie zurück.

*Keine* ist eine Antwort, kein Fehlen einer Antwort: Wer nicht geantwortet hat, steht in den Listen mit **Fehlt noch**.

#### Fragen in Stammdatenfelder schreiben lassen

Bei einer Frage einer Veranstaltung wählen Sie den Typ **Stammdatenfeld** und das Feld, z. B. *Kraftname* oder *Erste Hilfe bis*.
In einem öffentlichen Formular füllt die Antwort nur ein leeres Feld; im Portal ersetzt sie den Wert, wenn die Person das Feld dort ändern darf.

### Fragen einer Veranstaltung verwenden

1. Formular der Art **Fragen einer Veranstaltung** anlegen (Schritte oben).
2. In der Veranstaltung, Reiter *Rollen und Plätze*, bei der Rolle **Fragen bei der Anmeldung** das Formular wählen. Jede Rolle kann
   ein eigenes haben. Jede Frage wird bei jeder teilnehmenden Person gestellt; Einwilligungen mit *Pflichtfeld* müssen gegeben werden.
3. Unter *Weitere Angaben* legt **Antworten änderbar bis** fest, wie lange die Familie ihre Antworten ändern darf: bis zum Beginn der Veranstaltung oder bis zu einem anderen Tag.

Die Antworten stehen in der Liste *Antworten*, in der Zeile der Anmeldung (**Antworten**) und, als Spalte gewählt, in
eigenen Listen. Vertrauliche Fragen erscheinen nirgends in Mails. Die Familie sieht vor der Anmeldung Plätze, Preis, Raten und
Stornobedingungen.

### Festlegen, für wen ein Formular gilt

Bei einem Personenformular bestimmt **Für**, wer es ausfüllt:

| Für | Gilt für | Ausgefüllt von |
|---|---|---|
| **Alle** | alle | Kinder: die Erziehungsberechtigten; sonst die Person selbst |
| **Kinder (füllen die Erziehungsberechtigten aus)** | Personen mit einer laufenden Erziehungsberechtigung | die Erziehungsberechtigten |
| **Erwachsene (füllt die Person selbst aus)** | alle anderen | die Person im Portal, unter *Meine Anmeldungen* |
| **Nur Mitglieder ausgewählter Gruppen** | wer heute Mitglied einer der gewählten **Gruppen** ist (Untergruppen zählen nicht) | wie oben |

Das **Höchstalter** zählt zusätzlich. Wo ein Formular nicht gilt, steht auf der Personenseite *Gilt nicht* (nie gedacht) oder *Nicht
mehr nötig* (früher gedacht, jetzt nicht mehr). Ohne Kinder gibt es die Wahl *Kinder* nicht.

Beispiel Kleingartenverein Sonnenwiese: Ein Formular *Schwimmerlaubnis* gilt nur für die Gruppen *Schwimmkurs Frühling* und
*Schwimmkurs Herbst*; die Mitglieder des Vorstands sehen es nicht.

### Notfallkontakte im Gesundheitsbogen

Ein Formular mit **Notfallkontakte anzeigen** beginnt mit einer nummerierten Liste: 1. die erziehungsberechtigte Person (fest, mit
den Daten ihres Profils), dann **Weitere hinzufügen** mit Name, Beziehung, Telefon und freiwilliger E-Mail-Adresse. Bei zwei oder
mehr Kindern gilt ein Kontakt mit **Gilt für alle meine Kinder** für alle Bögen. Erwachsene führen ihre eigenen Kontakte ab Nummer 1.
Wer die Kontakte sonst pflegt: [Kinder und Erziehungsberechtigte](../people/families.md#notfallkontakte).

### Ausfüllen, bestätigen, erinnern

Im Portal ist ein Formular immer **vorausgefüllt** mit den bisherigen Angaben. Die Familie prüft es und klickt unten auf **Speichern
und bestätigen**; wird es unverändert abgeschickt, gilt es als *unverändert bestätigt*. Jedes Speichern ist eine Version mit Datum
und Person (**Verlauf**). Eine Mail mit den Antworten verschickt Kasmin nicht.

Hat ein Formular **Für Veranstaltungen verlangen**:

1. Die Liste **Fehlende Formulare** (*Veranstaltungen → Veranstaltungen → Listen*) zeigt, wer noch fehlt. Zeilen anhaken, **Erinnerung
   senden**: Jede Familie bekommt je fehlendem Formular eine Mail (die Vorlage *Erinnerung an ein Formular*).
2. Die Automatisierung **Erinnerungen an Formulare** schreibt von selbst, je Familie und Formular.
3. Unter *Weitere Angaben* einer Veranstaltung verlangt **Gesundheitsdaten nicht älter als … Tage**, dass das Formular
   höchstens so lange vor dem Beginn bestätigt wurde.

## Typische Fehler

- **Ein Formular erscheint im Portal nicht.** *Für* passt nicht zur Person (z. B. *Kinder* für eine Erwachsene), das Höchstalter ist überschritten oder
  die Person ist in keiner der gewählten Gruppen.
- **Die Küche sieht eine Allergie nicht.** Die Liste ist nicht für die Frage eingestellt: Wählen Sie die Frage als Spalte ([Listen](lists.md#eine-eigene-liste-anlegen)).
- **Eine Möglichkeit lässt sich nicht löschen.** Es gibt Antworten; sie bleibt als *nicht mehr angeboten* stehen.
- **Eine Bezeichnung wird abgelehnt.** Sie kommt im Formular schon vor (Groß- und Kleinschreibung zählt nicht).
- **Vertrauliche Felder lassen sich nicht ändern.** Mit Antworten dürfen nur Personen mit Zugriff auf Gesundheitsdaten sie entfernen oder
  weniger vertraulich machen.

## Verwandte Themen

- [Listen und Mappe](lists.md)
- [Anmeldung und Warteliste](registration.md)
- [Stammdatenfelder](../people/person-fields.md)
- [Kinder und Erziehungsberechtigte](../people/families.md)
- [Portal: Formulare](../portal/forms.md)
