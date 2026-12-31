# Kinder und Erziehungsberechtigte

## Wofür ist das?

Jedes Kind hat in Kasmin **genau eine erziehungsberechtigte Person**. Sie meldet das Kind an, bezahlt für es, ändert seine Daten
und seinen Gesundheitsbogen und sieht das alles im Portal. Die andere Mutter oder der andere Vater ist ein **Notfallkontakt** des Kindes, ohne
Zugang zum Kind. Kasmin speichert keine Familien: Eine Familie ist eine erziehungsberechtigte Person mit ihren Kindern.

## Wann nehme ich es, wann etwas anderes?

- **Verein mit Kindern** (Elternverein, Ferienlager, Sportjugend): diese Seite.
- **Verein nur mit Erwachsenen:** schalten Sie [alles rund um Kinder aus](#schalter-kinder-und-erziehungsberechtigte-verwenden).
- **Eine zweite Person für den Notfall:** ein [Notfallkontakt](#notfallkontakte), keine zweite erziehungsberechtigte Person.
- **Rechnungen für ein Kind an jemand anderen:** ändern Sie die erziehungsberechtigte Person.

```text
  Petra Lindner ──┬── Tim (12)     Petra meldet an, zahlt, ändert Daten und sieht beide im Portal.
  (erziehungs-    └── Nele (9)
   berechtigt)
  Georg Lindner ··· Notfallkontakt von Tim und Nele: Name, Telefon, E-Mail – kein Zugang, keine Rechnungen
```

## Beispiel

Im Elternverein Volksschule Musterstadt meldet Petra Lindner im Portal ihre Kinder Tim und Nele zum Sommerfest an. Beide
Anmeldungen stehen auf **einer** Rechnung an Petra. Georg, der Vater, wird Notfallkontakt beider Kinder und ist im Notfall zu erreichen.

## So geht's

### Die erziehungsberechtigte Person festlegen

- **Im Portal:** Wer ein Kind hinzufügt (*Kind hinzufügen*), ist seine erziehungsberechtigte Person.
- **In der Verwaltung:** *Personen → Personen*, das Kind öffnen, Abschnitt *Erziehungsberechtigte Person*, **Erziehungsberechtigte Person
  festlegen**. Auf der Seite einer erwachsenen Person verknüpft **Kind hinzufügen** (Abschnitt *Kinder*) eine Person ohne erziehungsberechtigte Person als Kind.
- **Im Import:** die erste erziehungsberechtigte Person einer Zeile (siehe [Importieren](import.md)).

Diese Regeln gelten immer: Ein Kind hat höchstens eine laufende erziehungsberechtigte Person. Niemand ist die eigene
erziehungsberechtigte Person. Wer 18 oder älter ist, hat keine; am **18. Geburtstag endet die Erziehungsberechtigung von selbst**, und beide werden benachrichtigt.
Bis dahin sehen die Erziehungsberechtigten auch die Anmeldungen, die das Kind mit eigenem Zugang selbst gemacht hat. Nur Administrator:innen machen sich selbst zur
erziehungsberechtigten Person eines Kindes.

### Erziehungsberechtigte Person wechseln

Nur die Verwaltung wechselt sie, nicht die Eltern im Portal. Auf der Seite des Kindes, Abschnitt *Erziehungsberechtigte Person*,
**Erziehungsberechtigte Person wechseln**, die neue Person wählen, bestätigen. Dabei gilt:

1. Die Erziehungsberechtigung der bisherigen Person endet **gestern**, die neue gilt **ab heute**. Beide Personen bleiben erhalten.
2. Das Kind und seine **künftigen** Rechnungen gehen an die neue Person. **Schon ausgestellte Rechnungen bleiben** bei der bisherigen, samt Zahlungen und Guthaben.
3. Ab heute sieht die neue Person das Kind im Portal, die bisherige nicht mehr.
4. Der Wechsel steht im Audit-Protokoll.

Soll die bisherige Person im Notfall erreichbar bleiben, tragen Sie sie als [Notfallkontakt](#notfallkontakte) des Kindes ein. Mit **Erziehungsberechtigung beenden**
endet sie ganz; das Kind zahlt dann selbst, bis es wieder eine erziehungsberechtigte Person hat.

### Eine Adresse ändern

Jede Person hat ihre eigene Adresse; sie steht auf den Rechnungen, die die Person zahlt. Ein im Portal hinzugefügtes Kind bekommt die Adresse
der erziehungsberechtigten Person, danach wird jede Adresse für sich geändert: im Portal unter *Meine Daten* und auf der Seite des Kindes, in der Verwaltung mit *Bearbeiten*.

### Notfallkontakte

Die erziehungsberechtigte Person ist automatisch der erste Notfallkontakt ihrer Kinder. Weitere Kontakte haben Name,
Beziehung, Telefonnummer (Pflicht) und, wenn Sie wollen, eine E-Mail-Adresse. Eine Person kann bis zu zehn haben.

- Kontakte des **Kindes** (zum Beispiel der andere Elternteil) gelten nur für dieses Kind.
- Kontakte der **erziehungsberechtigten Person** (Großeltern, Nachbarn) gelten für sie und alle ihre Kinder.

```text
  Gesundheitsbogen von Tim
  1. Petra Lindner  (erziehungsberechtigt)  ← automatisch
  2. Georg Lindner  (erziehungsberechtigt)  ← Kontakt nur von Tim
  3. Oma Lindner    (Großmutter)            ← von Petra eingetragen, für alle ihre Kinder
```

**Wo:** im Portal unter *Notfallkontakte* und im Gesundheitsbogen (*Für mich und alle meine Kinder* oder *Nur für Tim*); in der
Verwaltung auf der Personenseite im Abschnitt *Notfallkontakte* (nur mit dem Recht für Gesundheitsdaten). Die Notiz zu einem
Kontakt sehen nur Sie in der Verwaltung, nie das Portal. Fehlt bei einem Kontakt die Telefonnummer, etwa nach einem Import, bittet
das Portal darum.

### Den eigenen Zugang eines Kindes erlauben

*Administration → Globale Einstellungen → Kinder und Erziehungsberechtigte → Eigener Zugang ab Alter* (nur Administrator:innen; 6 bis 18, Voreinstellung **14**).
Ab diesem Alter gibt die erziehungsberechtigte Person dem Kind im Portal auf der Seite des Kindes eine eigene Anmelde-Adresse. Das
Kind liest dann seine Formulare, ändert sie aber nicht und storniert keine Anmeldung seiner Eltern. Vorher kann sich
kein Kind anmelden; eine Ausnahme für ein einzelnes Kind gibt es nicht. Ein Kind ohne Geburtsdatum gilt als alt genug.
Mehr dazu unter [Anmelden](../administration/login.md#das-mindestalter-ändern).

## Die Familie und was sie bewirkt

Eine Familie ist eine erziehungsberechtigte Person mit den Kindern, für die sie zuständig ist. Halb- und Stiefgeschwister mit
verschiedenen erziehungsberechtigten Personen sind verschiedene Familien, auch wenn sie zusammenleben; sollen sie als Geschwister zählen, geben Sie ihnen dieselbe.

- **Geschwisterrabatt:** Es zählen die Kinder derselben erziehungsberechtigten Person, die an der Veranstaltung teilnehmen, so wie die Familie am **ersten Tag** der Veranstaltung war.
- **Warteliste:** zeigt *Geschwister nimmt teil*; ob das Vorrang gibt, entscheidet das Team.
- **Einteilungen:** „Geschwister trennen / zusammen“ nutzt dieselbe Familie.
- **Aussendungen:** eine Mail je Empfänger:in mit ihren Kindern.

## Wer zahlt

Die erziehungsberechtigte Person zahlt für ihr Kind; es gibt nichts zu wählen. Wer keine hat oder bei Beginn der Veranstaltung 18 ist, zahlt selbst.
Alles, was eine Person bei einer Veranstaltung zahlt, ist **eine Rechnung je Rate**: alle ihre Kinder zusammen und ihre eigene Anmeldung. Die Rechnung trägt Name und
Adresse der zahlenden Person. **Guthaben** (Überzahlungen, stornierte Rechnungen) gehören ebenfalls ihr.

### Beispiel: eine erziehungsberechtigte Person, drei Kinder

Teilnahmebeitrag 300,00 €, Geschwisterrabatt *gestaffelt* 25,00 € je weiterem Kind. Petra ist erziehungsberechtigt für Tim, Nele und Lena,
Georg für Max (Halbbruder von Tim).

```text
  Rechnung an Petra Lindner            Rechnung an Georg Lindner
  Teilnahmebeitrag Tim        300,00   Teilnahmebeitrag Max      300,00
  Teilnahmebeitrag Nele       300,00   Summe                    300,00
  Geschwisterrabatt (2.)      −25,00   (Max ist Georgs einziges Kind: kein Rabatt)
  Teilnahmebeitrag Lena       300,00
  Geschwisterrabatt (3.)      −50,00
  Summe                       825,00
```

## Schalter „Kinder und Erziehungsberechtigte verwenden“

*Administration → Globale Einstellungen → Kinder und Erziehungsberechtigte verwenden* (nur Administrator:innen), Voreinstellung **an**.
Für einen Verein ohne Kinder, zum Beispiel einen Kleingartenverein, ist Kasmin mit **aus** eine gewöhnliche Vereinsverwaltung: keine
Abschnitte und Filter für Kinder, kein *Kind hinzufügen* im Portal, kein Geschwisterrabatt, Mails gehen an die Person selbst, jede Person füllt ihre Formulare selbst aus.
Geburtsdatum, Altersgrenzen und Wartelisten bleiben. Der Import lehnt Zeilen mit erziehungsberechtigten Personen dann ab. Ein Geschwisterrabatt, der bei einer Veranstaltung schon eingetragen ist, bleibt mit einem Hinweis stehen und gilt nach dem Einschalten wieder.

**Ausschalten** geht nur, solange niemand eine laufende erziehungsberechtigte Person hat; sonst nennt Kasmin die Zahl der Verknüpfungen,
die Sie zuerst auf den Personenseiten beenden. **Einschalten** geht immer. Gelöscht wird nichts. Ist der Schalter an, stehen darunter
das [Alter für den eigenen Zugang](#den-eigenen-zugang-eines-kindes-erlauben) und die Knöpfe **Kinder-Inhalte anlegen** (Gesundheitsbogen, Veranstaltungsvorlage *Veranstaltung für Kinder*) und **Ferienlager-Inhalte anlegen**
(dazu Impfungen, Schwimmen, die Vorlage *Ferienlager (Kinder, mit Übernachtung)* mit Geschwisterrabatt); sie legen nur an, was fehlt.

## Typische Fehler

- **„Das Kind hat schon eine erziehungsberechtigte Person.“** Wechseln kann nur die Verwaltung auf der Seite des Kindes.
- **Die Rechnung ging an die falsche Person.** Ausgestellte Rechnungen bleiben beim bisherigen Empfänger; nach dem Wechsel gilt die neue Person erst für künftige.
- **Geschwister bekommen keinen Rabatt.** Sie haben verschiedene erziehungsberechtigte Personen.
- **Der Schalter lässt sich nicht ausschalten.** Es gibt noch laufende Erziehungsberechtigungen.

## Verwandte Themen

- [Personen](people.md)
- [Notfallkontakte im Portal](../portal/emergency-contacts.md)
- [Kinder im Portal](../portal/children.md)
- [Anmelden](../administration/login.md)
- [Importieren](import.md)
