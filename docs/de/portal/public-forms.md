# Öffentliche Formulare

Manches geht **ohne Anmeldung**: Ihre Organisation veröffentlicht Formulare mit einer Adresse wie
`https://ferienlager.example.org/f/sommerlager`, verlinkt sie auf ihrer Website oder schickt den Link per Mail. Auch die
Startseite von Kasmin zeigt die Formulare, die Ihre Organisation dort zeigen will.

## Die Arten von Formularen

| Formular | Was nach Ihrer Bestätigung passiert |
|---|---|
| **Anmeldung zu einer Veranstaltung** | Sie sind zur Veranstaltung angemeldet (Plätze und Warteliste gelten wie im Portal) |
| **Bewerbung** (Team, Mitgliedschaft) | die Verwaltung entscheidet; Sie bekommen eine Antwort per Mail |
| **Newsletter** | Sie bekommen den Newsletter |
| **Registrierung (Familienkonto)** | Sie haben als erziehungsberechtigte Person einen Zugang zum Portal und sind angemeldet |

## So geht es: immer mit Bestätigung

1. Füllen Sie das Formular aus und tippen Sie auf **Absenden**.
2. *Vielen Dank! Wir haben Ihnen eine E-Mail geschickt. Bitte öffnen Sie den Link darin zur Bestätigung.*
3. Öffnen Sie den Link in der Mail (**3 Tage** gültig) und tippen Sie auf **Bestätigen**.

**Vor Ihrer Bestätigung wird nichts gespeichert.** So kann Sie niemand ohne Ihr Wissen mit Ihrer Adresse anmelden oder
für einen Newsletter eintragen. Bestätigen Sie nicht, werden die gesendeten Daten gelöscht.

Kennt Ihre Organisation Sie schon (gleiche E-Mail-Adresse **und** gleicher Name), ergänzt das Formular, was sie weiß – es
überschreibt nie Ihre Daten. Die Seite verrät nie, ob eine Adresse bekannt ist.

## Pflichtfelder und Fehler

Felder mit einem roten **\*** müssen ausgefüllt werden (darüber steht *Felder mit \* müssen ausgefüllt werden.*). Stimmt
etwas nicht, steht die Meldung **direkt unter dem Feld**, und das Feld hat einen roten Rahmen:

```text
 Nachname *
 ┌──────────────────────────────┐
 │                              │   ← roter Rahmen
 └──────────────────────────────┘
 Das Feld Nachname ist ein Pflichtfeld.

 E-Mail-Adresse *
 ┌──────────────────────────────┐
 │ eva@x                        │
 └──────────────────────────────┘
 Bitte geben Sie eine gültige E-Mail-Adresse an, z. B. name@example.org.
```

- Schon **beim Verlassen eines Feldes** prüft die Seite E-Mail-Adresse, Mobilnummer, Datum und Pflichtfelder, nicht erst beim
  Absenden. Beim Absenden springt der Cursor zum ersten Feld mit Fehler.
- Was Sie eingegeben haben, bleibt stehen – auch die Häkchen.
- Das Häkchen *Ich bin mindestens 18 Jahre alt* vergessen? Dann steht dort *Bitte bestätigen Sie, dass Sie mindestens 18 Jahre
  alt sind.*

## Ohne Zugang anmelden

Mit einem Formular *Anmeldung zu einer Veranstaltung* melden Sie **sich selbst** an – ohne vorher einzuloggen. Das
Formular fragt nach Name, E-Mail-Adresse und Geburtsdatum (darunter Ihr Alter am heutigen Tag, zur Kontrolle des Datums),
vielleicht nach Ihrer Adresse und den Fragen der Veranstaltung, und zeigt, wann die Anmeldung öffnet und schließt. Nach der Bestätigung sind Sie angemeldet und bekommen
die übliche Bestätigung und Rechnung; danach können Sie sich mit derselben Adresse im Portal anmelden und Ihre Anmeldung
sehen.

**Kinder werden nicht mit einem öffentlichen Formular angemeldet.** Jedes Formular hat ein Mindestalter (meist 18). Wer
jünger ist, bekommt unter dem Geburtsdatum *Dieses Formular ist für Personen ab 18 Jahren. Bitte lassen Sie sich von Ihrer
erziehungsberechtigten Person anmelden.* und einen Link zum Portal: Kinder meldet ihre erziehungsberechtigte Person im Portal an (siehe
[Anmeldungen](registrations.md)).

## Als Familie registrieren

Wenn Sie erziehungsberechtigt und neu bei Ihrer Organisation sind:

1. Tippen Sie auf der Startseite auf **Zum ersten Mal registrieren** (zu sehen, solange Ihre Organisation neue Familien
   aufnimmt).
2. Geben Sie Name und E-Mail-Adresse ein, setzen Sie die Häkchen, dass Sie mindestens 18 Jahre alt sind, und bei der
   Datenschutzerklärung, und tippen Sie auf **Absenden**.
3. Bestätigen Sie mit dem Link in der Mail. Sie sind angemeldet.
4. **Kind hinzufügen** und es anmelden (siehe [Kinder](children.md)).

Sagt die Startseite, dass eine Registrierung gerade nicht möglich ist, wenden Sie sich bitte direkt an Ihre Organisation.
Haben Sie schon einen Zugang (etwa vom letzten Jahr), registrieren Sie sich nicht noch einmal – [melden Sie sich einfach
an](login.md).

## Formulare, die JavaScript brauchen

Das meiste im Portal funktioniert ohne JavaScript im Browser. Diese Teile brauchen es:

| Was | Warum | Ohne JavaScript |
|---|---|---|
| jedes öffentliche Formular mit **E-Mail-Feld** (auch Registrierung und Newsletter) | der Browser löst eine kleine Aufgabe gegen Spam (etwa eine Sekunde, *Prüfung, einen Moment bitte …*) | das Formular lässt sich nicht absenden: *Bitte JavaScript einschalten: Es wird für den Schutz vor Spam gebraucht.* |
| Fragen mit einem Text zu einer Möglichkeit (z. B. *Ja, und zwar:*) | das Textfeld erscheint erst, wenn Sie die Möglichkeit wählen | jedes Textfeld ist immer da; wer einen Text einträgt, ohne die Möglichkeit zu wählen, wird beim Absenden danach gefragt |
| Fragen der Art **Person** mit **Andere Person** | das Feld für den Namen erscheint erst bei dieser Wahl | der Name lässt sich nicht angeben |

Jeder gängige Browser hat JavaScript eingeschaltet. Lässt sich ein Formular nicht absenden, prüfen Sie, ob ein Add-on es
blockiert.

## Auf der Website Ihrer Organisation

Ihre Organisation kann ein Formular direkt auf ihrer Website zeigen. Es funktioniert genauso: absenden, Mail bestätigen,
fertig.

Technische Details → [Öffentliche Formulare und Portal](../operations/public-forms.md)
