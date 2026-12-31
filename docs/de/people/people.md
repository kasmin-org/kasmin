# Personen

## Wofür ist das?

*Personen → Personen* ist das Adressbuch Ihres Vereins: Mitglieder, Eltern, Kinder, Helfer:innen, Gäste. Jede Person hat
einen Eintrag mit Name, Kontaktdaten, Mitgliedschaften, Gruppen, Anmeldungen und Rechnungen. Veranstaltungen, Rechnungen
und Aussendungen greifen auf diese Einträge zu.

## Wann nehme ich es, wann etwas anderes?

- **Eine Person erfassen, ändern oder suchen:** diese Seite.
- **Viele Personen auf einmal anlegen:** [Importieren](import.md).
- **Wer gehört zu welchem Kreis?** [Gruppen](groups.md) für Gruppen von Menschen, [Mitgliedschaften](memberships.md) für
  Mitglieder, [Stammdatenfelder](person-fields.md) für Angaben wie eine Parzelle. Den Unterschied erklärt
  [Begriffe](../getting-started/terms.md).
- **Kinder:** [Kinder und Erziehungsberechtigte](families.md).

## Beispiel

Der Sportverein Beispieltal nimmt Lena Berger (lena.berger@example.org) als Mitglied auf. Die Schriftführerin legt sie
an, wählt *Ordentliches Mitglied* mit dem Eintrittsdatum 01.03.2027 und speichert. Lena ist ab diesem Tag Mitglied,
bekommt ihre Mitgliedsnummer und steht in der Liste.

## So geht's

### Person anlegen

1. *Personen → Personen*, **Person anlegen**.
2. Vorname und Nachname sind Pflicht. Tragen Sie Geburtsdatum, E-Mail-Adresse, Mobilnummer und Adresse ein, soweit Sie sie haben.
3. Im Abschnitt *Mitgliedschaft* wählen Sie die *Mitgliedsart* und das *Eintrittsdatum*. Ohne Mitgliedsart ist die Person
   kein Mitglied. Letzten Tag und weitere Mitgliedschaften tragen Sie später auf der Seite der Person ein
   ([Mitgliedschaften](memberships.md)).
4. Speichern. Die Mitgliedsnummer vergibt Kasmin selbst; wer Personen bearbeiten darf, kann sie auch von Hand ändern.

### Personen suchen und filtern

Oben in der Liste suchen Sie nach Name oder Ort. Mit **Filter** grenzen Sie ein: nach Mitgliedschaft (auch an einem
Stichtag oder in einem Jahr), Alter, Gruppe, Rolle, Veranstaltung oder einem Stammdatenfeld. Bedingungen lassen sich mit
*und*, *oder* und *nicht* verbinden. Über den Spaltenknopf blenden Sie Spalten ein, **Export** schreibt die Liste in eine
Datei (Excel, CSV oder PDF).

### Mehrere Personen auf einmal ändern

1. Haken Sie in der Liste die Personen an. Oben erscheinen **N ändern** (zum Beispiel „12 ändern“) und *Aktionen für N Personen*.
2. **N ändern** ändert dieselbe Angabe bei allen: *Briefe per Post* (nur wenn Sie [Briefe](../communication/letters.md)
   verwenden) und Ihre Stammdatenfelder der Art Text, Zahl, Datum oder Auswahl. Haken Sie an, was sich ändern soll, tragen
   Sie den Wert ein, und lesen Sie unter *Was passiert*, wen es betrifft. Dann **Ändern**. Höchstens 200 Personen auf einmal.
3. *Aktionen für N Personen* bietet *Zu einer Gruppe hinzufügen*, *Aus einer Gruppe entfernen* (nur Gruppen von Hand),
   *An die Auswahl schreiben* (legt eine [Aussendung](../communication/mailings.md) als Entwurf an) und *Mitgliedschaft beenden zum …*.

### Doppelte Einträge zusammenführen

1. *Personen → Pflege → Doppelte Einträge*. Kasmin nennt Paare mit gleichem Namen, ähnlichem Namen und gleichem
   Geburtsdatum oder gleicher E-Mail-Adresse.
2. **Verschiedene Personen** merkt sich, dass es zwei Menschen sind. **Zusammenführen** öffnet den Dialog.
3. Wählen Sie, welcher Eintrag bleibt, und bei abweichenden Angaben je Feld den Wert. Bei der E-Mail-Adresse ist nichts
   vorgewählt: Ohne Wahl behält der bleibende Eintrag seine eigene.
4. Bestätigen. Anmeldungen, Rechnungen, Mails, Formulare und Notfallkontakte des anderen Eintrags gehen auf den bleibenden
   über; was nicht übernommen wird, steht danach in dessen *Notizen*. **Das lässt sich nicht rückgängig machen.**

Kasmin lehnt das Zusammenführen ab, wenn der andere Eintrag Rollen für die Verwaltung hat (zuerst entfernen), beide
verschiedene erziehungsberechtigte Personen haben (zuerst eine beenden) oder beide für dieselbe Veranstaltung abgerechnet
sind (zuerst eine stornieren).

### Mit der Seite einer Person arbeiten

Die Seite zeigt Daten, Mitgliedschaften, Gruppen, Anmeldungen und Rechnungen. Oben stehen **Verlauf** (was wann geschah),
**Anmeldelink senden**, **Portal dieser Person ansehen** und, für Administrator:innen, **Daten herunterladen**.
Anonymisieren und Löschen beschreibt [Datenschutz](../administration/privacy.md).

## Kontaktdaten und Land

Jede Person hat **eine E-Mail-Adresse und eine Mobilnummer**. Mehr würden jede Liste und jede Mail unklar machen.
Sonderfälle haben andere Wege: Rechnungen an eine andere Person gehen an die zahlende Person (siehe
[Wer zahlt](families.md#wer-zahlt)), weitere Nummern für den Notfall sind [Notfallkontakte](families.md#notfallkontakte).

- **Eine Adresse gehört einer Person.** Mit ihr meldet sich die Person an; eine zweite Person kann dieselbe Adresse nicht bekommen.
- **Eine bestätigte Adresse ändert nur die Person selbst**, im Portal, mit einem Bestätigungslink an die neue Adresse.
  Die Verwaltung kann sie nicht ersetzen; Administrator:innen nur, solange die Anmeldung der Person gesperrt ist. Das
  schützt vor fremdem Zugriff auf ein Konto.
- <a id="e-mail-adressen-in-kleinbuchstaben"></a>**Kleinbuchstaben:** Kasmin speichert jede E-Mail-Adresse ohne Leerzeichen am
  Rand und in Kleinbuchstaben. `Lena.Berger@Example.org` und `lena.berger@example.org` sind dieselbe Adresse.
- **Mobilnummer:** Ziffern, Leerzeichen und `/ ( ) - .`, ein `+` nur am Anfang, bis 40 Zeichen. Das gilt für jede Telefonnummer in
  Kasmin. Ältere Nummern mit Wörtern bleiben; erst wenn Sie sie ändern, verlangt Kasmin die neue Form.
- **Land:** ein gültiger Ländercode mit zwei Buchstaben (`AT`, `DE`, `CH`). Im Formular suchen Sie nach Code oder Name; die häufigen
  Länder stehen oben (Deutsch: Österreich, Deutschland, Schweiz; Englisch: Vereinigte Staaten, Vereinigtes Königreich, Irland).
- **Alles oder nichts:** Wird eine Angabe abgelehnt, wird auch der Rest nicht gespeichert.

Die *Notizen* zeigt das Portal nicht. Sie gehören aber zur Kopie der Daten, die eine Person herunterladen kann:
Schreiben Sie nichts hinein, was sie nicht lesen darf.

### Postleitzahl und Ort

Beim Eingeben einer Adresse ergänzt Kasmin den Ort zur Postleitzahl. Gibt es mehrere Orte, wählen Sie einen aus. Umgekehrt geht es
auch: Tippen Sie den Anfang des Ortes und wählen Sie die Postleitzahl. Das gilt für jede Adresse: Personen, Organisationen, Portal
und öffentliche Formulare, und zwar für Adressen in Österreich, Deutschland, der Schweiz und Liechtenstein.

- **Es ist nur ein Vorschlag.** Kasmin ändert nie, was Sie getippt haben, und jeder andere Ort lässt sich eintragen, zum Beispiel ein
  Dorf, das nicht im Verzeichnis steht. Ein Import übernimmt genau, was in der Datei steht.
- **Nichts verlässt Ihren Server.** Die Verzeichnisse sind Teil von Kasmin. Keine Adresse wird irgendwohin geschickt. Der Cronjob
  erneuert die amtlichen Verzeichnisse von Österreich, der Schweiz und Liechtenstein alle 30 Tage; das von Deutschland kommt mit
  Kasmin-Updates.
- **Ausschalten:** *Administration → Globale Einstellungen → Postleitzahl und Ort vorschlagen*. Wie alt die Verzeichnisse sind, steht
  im Systemstatus.

| Land | Quelle |
| --- | --- |
| Österreich | [Postleitzahlen](https://www.data.gv.at/katalog/dataset/f76ed887-00d6-450f-a158-9f8b1cbbeebf), RTR-GmbH – data.rtr.at, [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) |
| Schweiz, Liechtenstein | [Amtliches Ortschaftenverzeichnis](https://www.swisstopo.admin.ch/de/amtliches-ortschaftenverzeichnis), © swisstopo |
| Deutschland | Enthält Informationen aus [OpenPLZ API Data](https://github.com/openpotato/openplzapi.data), © [OpenStreetMap-Mitwirkende](https://www.openstreetmap.org/copyright), verfügbar unter der [Open Database License (ODbL)](https://opendatacommons.org/licenses/odbl/1-0/) |

## Typische Fehler

- **„Mit dieser Adresse meldet sich schon eine andere Person an.“** Eine gemeinsame Familienadresse bleibt bei der
  erziehungsberechtigten Person; das Kind bekommt eine eigene Adresse oder keine.
- **Die Adresse einer Person lässt sich nicht ändern.** Sie ist bestätigt. Die Person ändert sie im Portal unter *Meine Daten*.
- **Falschen Eintrag behalten beim Zusammenführen.** Kasmin kann es nicht zurücknehmen. Prüfen Sie im Dialog beide Einträge genau.

## Verwandte Themen

- [Mitgliedschaften](memberships.md)
- [Gruppen](groups.md)
- [Stammdatenfelder](person-fields.md)
- [Importieren](import.md)
- [Anmelden](../administration/login.md)
