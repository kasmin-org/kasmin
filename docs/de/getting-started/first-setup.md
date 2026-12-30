# Ihr Verein in einer Stunde

## Wofür ist das?

Diese Seite führt Sie nach der Installation durch das Nötigste: Ihre Organisation, Mitgliedsarten, Gruppen, die ersten
Personen und eine erste Veranstaltung. Danach ist Kasmin so weit eingerichtet, dass Sie damit arbeiten können. Alles
Weitere bauen Sie später aus.

Als Beispiel dient der **Sportverein Beispieltal** ([Beispielvereine](example-clubs.md)). Ersetzen Sie die Namen und
Beträge durch Ihre eigenen.

## Bevor Sie beginnen

- Kasmin ist installiert, und Sie sind mit Ihrer E-Mail-Adresse angemeldet (unter `/admin`). Sie haben beim Installieren
  Ihren Verein benannt und den E-Mail-Versand eingerichtet.
- Haben Sie die **Standardinhalte** angelegt, gibt es schon Mitgliedsarten (*Ordentliches Mitglied*, *Außerordentliches
  Mitglied*, *Ehrenmitglied*), ein Stammdatenfeld *Mitgliedsnummer* und Veranstaltungsvorlagen. Ändern oder löschen Sie, was
  nicht passt.
- Die Bereiche stehen oben in der Leiste, die Seiten des Bereichs links. „*Personen → Gruppen*“ heißt: oben **Personen**,
  links **Gruppen**.
- Den Mailversand richtet eine Person mit Administrationsrechten ein (Schritt 2). Alle anderen sehen diese Seite nicht.

## So geht’s

### 1. Organisation prüfen

1. *Administration → Organisation*: Prüfen Sie **Name der Organisation**, **E-Mail-Adresse**, **Anschrift** und **Website**.
   Sie erscheinen auf Rechnungen und in Mails.
2. Wählen Sie das **Land der Organisation** und, wenn Sie wollen, laden Sie ein **Logo** hoch.
3. Tippen Sie auf **Speichern**.

### 2. Mailversand prüfen (Administration)

Anmeldelinks, Rechnungen und Erinnerungen gehen per Mail. Eine Person mit Administrationsrechten prüft einmal:

1. *Administration → E-Mail-Versand*: Stimmen **Absender** (Name und Adresse) und **Mailkonto**?
2. Senden Sie eine **Testmail** an Ihre eigene Adresse. Kommt sie an, ist der Mailversand in Ordnung.

Mails gehen über eine Warteschlange, die der Cronjob alle paar Minuten abarbeitet. Eine Mail kann also einige Minuten
brauchen.

### 3. Eine Mitgliedsart anlegen

1. *Personen → Mitgliedsarten → Mitgliedsart anlegen*. Ein Fenster öffnet sich.
2. **Name**: `Erwachsene`.
3. Haken Sie **Mitgliedsbeitrag** an und tragen Sie den **Jahresbeitrag** ein: `60,00`.
4. Tippen Sie auf **Anlegen**. Legen Sie genauso `Jugend` mit `30,00` an.

Eine Beitrittsgebühr, ein anderes Beitragsintervall oder einen Beitrag im Eintrittsjahr fügen Sie mit **Weitere Funktionen
hinzufügen** hinzu. Mehr dazu: [Mitgliedschaften](../people/memberships.md).

### 4. Eine Gruppe anlegen

1. *Personen → Gruppen → Gruppe anlegen*.
2. **Name**: `Tennis`. **Art**: *Von Hand* – Sie nehmen die Personen selbst auf. (*Nach Regeln* füllt eine Gruppe von
   selbst, zum Beispiel mit allen, deren Mitgliedschaft *Erwachsene* ist.)
3. Tippen Sie auf **Gruppe anlegen**. Die Gruppe öffnet sich; unter **Mitglieder** nehmen Sie später Personen auf.

Welche Art wofür? [Begriffe](terms.md).

### 5. Die ersten Personen anlegen

1. *Personen → Personen → Person anlegen*.
2. Tragen Sie **Vorname**, **Nachname**, **Geburtsdatum**, die **Adresse** und die **E-Mail** ein, zum Beispiel
   `Thomas Wagner`, `thomas.wagner@example.org`. Wer sich im Portal anmelden soll, braucht eine E-Mail-Adresse.
3. Im Abschnitt **Mitgliedschaft**: **Mitgliedsart** `Erwachsene`, **Eintrittsdatum** (heute ist eingetragen).
4. Tippen Sie auf **Person anlegen**.
5. Nehmen Sie die Person in die Gruppe auf: *Personen → Gruppen → Tennis*, unter **Mitglieder** **Person hinzufügen**.

Viele Personen auf einmal holen Sie mit dem [Import](../people/import.md). Mehrere vorhandene Personen nehmen Sie in
*Personen → Personen* mit einem Haken vor jeder Zeile und der Sammelaktion **Zu einer Gruppe hinzufügen** in eine Gruppe
auf.

### 6. Eine erste Veranstaltung anlegen

1. *Veranstaltungen → Veranstaltungen → Veranstaltung anlegen → Leer beginnen*. (Mit **Aus Vorlage …** starten Sie von
   einer Vorlage, etwa *Veranstaltung mit Anmeldung* aus den Standardinhalten.)
2. **Titel**: `Hallenturnier 2027`. Tragen Sie **Beginn**, **Ende** und **Ort** ein.
3. **Status**: *Anmeldung offen*, sobald Personen sich anmelden dürfen. Mit **Anmeldung öffnet**
   und **Anmeldung schließt** wechselt der Status zu diesen Zeiten von selbst.
4. Reiter **Rollen und Plätze**, **Rolle hinzufügen**: **Name** `Teilnahme`, **Art der Rolle** *Teilnahme*, **Plätze**
   `48`, **Preis** `15,00`, **Anmeldung durch** *Person selbst*.
5. Tippen Sie auf **Veranstaltung anlegen**.

Wie sich Personen anmelden, wie Raten, Formulare und die Warteliste funktionieren: [Veranstaltungen](../events/events.md) und
[Anmeldung](../events/registration.md).

## Typische Fehler

- **Der Jahresbeitrag fehlt.** Das Feld erscheint erst, wenn **Mitgliedsbeitrag** angehakt ist.
- **Niemand kann sich anmelden.** Die Veranstaltung steht noch auf *Entwurf*. Nur bei *Anmeldung offen* nimmt sie
  Anmeldungen an.
- **Die Testmail kommt nicht an.** Sehen Sie im Spam-Ordner nach und prüfen Sie *Administration → E-Mail-Versand*; mehr
  unter [Installation](../installation/overview.md).
- **Eine Person kann sich nicht anmelden.** Sie hat keine E-Mail-Adresse, oder die Adresse gehört schon einer anderen
  Person.

## Verwandte Themen

- [Rollen](../administration/roles.md): Ihrem Team Zugang zur Verwaltung geben.
- [Rechnungen](../money/invoices.md): Beitragsrechnungen und Zahlungen.
- [Mails und Vorlagen](../communication/mail.md): die erste Aussendung.
- [Das Portal](../portal/overview.md): was Ihre Mitglieder und Familien sehen.
- [Importieren](../people/import.md): Ihre Liste übernehmen.
