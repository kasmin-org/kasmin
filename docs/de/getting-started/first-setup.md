# Ersteinrichtung

Diese Seite richtet Schritt für Schritt das Grundlegende ein: eine Mitgliedsart und eine Gruppe, das erste Mitglied,
eine Veranstaltungsreihe mit einer Veranstaltung und ein Anmeldeformular, dessen Link Sie an Ihre Mitglieder schicken und
auf Ihre Website stellen. Jeder Schritt nennt den genauen Ort in der Verwaltung (Bereich in der Leiste oben → Seite links
→ Schaltfläche). Das dauert etwa eine halbe Stunde.

Haben Sie die **Standardinhalte** installiert, gibt es manches schon – z. B. Mitgliedsarten wie *Ordentliches Mitglied*
und die Formulare *Sicherheitsblatt* und *Allgemeine Angaben*. Verwenden Sie sie, ändern Sie sie oder legen Sie eigene
an, wie hier gezeigt.

## Mitgliedsart oder Gruppe?

Beide fassen Personen zusammen, aber für verschiedene Zwecke:

| | **Mitgliedsart** | **Gruppe** |
|---|---|---|
| Was es ist | eine **rechtliche Mitgliedschaft** in Ihrer Organisation | eine **Zusammenfassung von Personen** |
| Beispiele | *Ordentliches Mitglied*, *Förderndes Mitglied*, *Außerordentliches Mitglied (Veranstaltung)* | *Team*, *Vorstand*, *Küche*, *Kinder 8–12*, *Mitglieder mit Mitgliedsnummer* |
| Hat | einen ersten und letzten Tag, einen **Beitrag** je Monat, Quartal, Halbjahr oder Jahr (oder einen Beitrag je Veranstaltung), eine Beitrittsgebühr | Mitglieder von Hand oder nach **Regeln** (Alter, Mitgliedschaft, Rolle, Stammdatenfeld …) |
| Eine Person hat | je Art eine laufende Mitgliedschaft (Mitgliedschaften derselben Art überschneiden sich nie) – meist nur eine | **beliebig viele** Gruppen zugleich |
| Wofür | wer Mitglied ist, die Rechnungen über den Jahresbeitrag, die Mitgliedsnummer | Aussendungen, Rechte in der Verwaltung, Formulare und Felder nur für manche Personen, Listen, Anmelderunden |

```text
                     Alex                      Kim (10)                  Robin
 Mitgliedsart        Ordentliches Mitglied     –                         Förderndes Mitglied
                     seit 2024, zahlt 30,00                              seit 2026, zahlt 15,00
 Gruppen             Team, Vorstand,           Kinder 8–12               Mitglieder (nach Regel)
                     Mitglieder (nach Regel)   (nach Regel: Alter)
```

**Faustregel:** Geht es darum, *Mitglied zu sein* (mit Beitrag und Daten, die rechtlich zählen), ist es eine
Mitgliedsart. Für alles andere – wer eine Mail bekommt, wer was darf, wer ein Formular sieht – nehmen Sie eine Gruppe.
Eine Gruppe **nach Regeln** kann den Mitgliedschaften folgen: Die Regel *Mitgliedschaft* nimmt alle mit einer laufenden
Mitgliedschaft einer Art in die Gruppe auf, und sie bleibt von selbst aktuell.

## 1. Die erste Mitgliedsart

*Personen → Mitgliedsarten → Erstellen* (ein Fenster öffnet sich):

1. **Name**: z. B. `Ordentliches Mitglied`.
2. **Dauer**: *unbefristet* (der übliche Fall: Die Mitgliedschaft läuft, bis sie beendet wird). *Für die Dauer einer
   Veranstaltung* ist für Personen, die nur für eine Veranstaltung Mitglied werden ([Mitgliedschaft für die Dauer einer
   Veranstaltung](../admin/event-memberships.md)). Das lässt sich nicht mehr ändern, sobald die Art Mitgliedschaften hat.
   (Bis Paket 16 hieß das Feld *Gilt für*.)
3. **Mitgliedsbeitrag** (bis Paket 16 *Zahlt Beitrag*): ein, dann **Jahresbeitrag**, z. B. `30,00`. Das **Ertragskonto** ist
   Pflicht; lassen Sie das vorausgewählte *Mitgliedsbeiträge*. *Beitrag im Eintrittsjahr* lassen Sie vorerst auf
   *voller Beitrag*.
4. **Erstellen**.

Den Jahresbeitrag verrechnet später die Automatisierung *Mitgliedsbeiträge*
([Mitgliedschaften](../admin/memberships.md#mitgliedsarten-und-beiträge)).

## 2. Die erste Gruppe

*Personen → Gruppen → Erstellen*:

1. **Name**: z. B. `Team`.
2. **Art**: *Von Hand* – Sie fügen die Mitglieder selbst hinzu. (*Nach Regeln* füllt die Gruppe von selbst, z. B.
   *Mitgliedschaft* ist *Ordentliches Mitglied*, oder *Alter* von 8 bis 12.)
3. **Erstellen**. Die Seite der Gruppe öffnet sich; darunter steht die Liste **Mitglieder** mit **Person hinzufügen**.

Personen fügen Sie in Schritt 3 hinzu. Mehr: [Gruppen](../admin/groups.md).

## 3. Das erste Mitglied

*Personen → Personen → Erstellen*:

1. **Person**: *Vorname*, *Nachname*, *Geburtsdatum*, *Geschlecht*.
2. **Adresse**: Straße, PLZ, Ort, Land (zwei Buchstaben, z. B. `AT`).
3. **Kontaktdaten → Kontakt hinzufügen**: *Art* *E-Mail*, die Adresse, bei *Verwendung* bleiben *Anmeldung*,
   *Informationen* und *Rechnungen* (mit *Anmeldung* kann sich die Person im Portal anmelden). Eine Telefonnummer fügen
   Sie genauso hinzu.
4. **Erstellen**. Die Seite der Person öffnet sich.

Jetzt bekommt die Person die Mitgliedschaft: auf der Seite der Person, Liste **Mitgliedschaften** → **Mitgliedschaft
hinzufügen** → *Mitgliedsart* `Ordentliches Mitglied`, *Erster Tag* (heute ist eingetragen), kein *Letzter Tag* →
speichern.

Und in die Gruppe: auf der Seite der Gruppe (*Personen → Gruppen → Team*) **Person hinzufügen** und die Person wählen –
oder in *Personen → Personen* mehrere Personen auswählen und die Sammelaktion **Zu einer Gruppe hinzufügen** verwenden.

```text
 Alex Beispiel ── Mitgliedschaft: Ordentliches Mitglied, ab 1.1.2027, ohne letzten Tag ── zahlt 30,00 im Jahr
               └─ Gruppen: Team
```

Viele Mitglieder auf einmal kommen mit dem Import ([Import](../admin/import.md)).

## 4. Veranstaltungsreihe und Veranstaltung

Eine **Veranstaltungsreihe** fasst die Veranstaltungen zusammen, die sich wiederholen, z. B. das *Sommerlager* jedes
Jahres; Kasmin verwendet sie für Statistiken, „zuletzt dabei“ auf der Warteliste und Gruppen nach Regeln.

*Veranstaltungen → Veranstaltungsreihen → Erstellen*: **Name** `Sommerlager` → **Erstellen**.

Die Veranstaltung selbst kommt in Schritt 6, nach ihrem Anmeldeformular – damit Sie das Formular gleich auswählen
können.

## 5. Das Anmeldeformular mit den Stornobedingungen

Die Fragen, die bei einer Anmeldung gestellt werden, sind ein Formular der Art *Fragen einer Veranstaltung*.

*Veranstaltungen → Formulare → Formulare → Erstellen*:

1. **Art**: *Fragen einer Veranstaltung* (später nicht änderbar). **Name**: z. B. `Fragen Sommerlager`.
2. **Felder → Feld hinzufügen** für jede Frage. Für die Stornobedingungen:
   - **Typ** *Einwilligung*,
   - **Bezeichnung** `Ich akzeptiere die Stornobedingungen.`,
   - **Hilfetext (Tooltip)** eine kurze Zusammenfassung, z. B. `Kostenlose Stornierung bis 1. Juni; danach wird die
     Anzahlung nicht erstattet.`,
   - **Gefragt** *pro teilnehmender Person* (oder *einmal pro Familie*),
   - **Pflichtfeld** ein – eine Pflicht-Einwilligung muss mit *Ja* beantwortet werden, sonst wird die Anmeldung nicht
     abgeschickt.
3. Weitere Fragen nach Wunsch, z. B. *Anreise mit dem Bus?* (*Ja / Nein*).
4. **Erstellen**.

Der Text einer Einwilligung wird mit der Antwort genau so gespeichert, wie er angezeigt wurde – Sie können also immer
nachweisen, was akzeptiert wurde.

## 6. Die Veranstaltung: Termin, Preis, Plätze

*Veranstaltungen → Veranstaltungen → Erstellen*:

1. **Veranstaltung**: **Titel** `Sommerlager 2027`, **Reihe** `Sommerlager`, **Beginn** und **Ende**, **Ort**.
2. **Status**: *Anmeldung offen* – nur zu offenen Veranstaltungen kann man sich anmelden (lassen Sie *Entwurf*, solange
   Sie vorbereiten). Mit *Anmeldung öffnet* und *Anmeldung schließt* wechselt der Status zu diesen Zeiten von selbst.
3. **Rollen, Plätze und Altersgrenzen** – eine Rolle ist schon da:
   - **Name**: z. B. `Kind` (oder `Teilnahme`), **Art der Rolle** *Teilnahme*;
   - **Plätze**: z. B. `40` (leer = unbegrenzt) – sind sie vergeben, kommen weitere Anmeldungen auf die Warteliste;
   - **Mindestalter** / **Höchstalter**: z. B. `8` und `12`;
   - **Anmeldung durch**: *Erziehungsberechtigte* für Kinder (sie melden im Portal an), *Person selbst* für Erwachsene;
   - **Preis**: z. B. `300,00`;
   - **Fragen bei der Anmeldung**: das Formular aus Schritt 5.
4. **Preise, Ratenplan und Geschwisterermäßigung** (aufklappen): **Stornogebühr** und **Stornobedingungen** (der Text, der
   vor der Anmeldung und beim Stornieren angezeigt wird); ein **Ratenplan** mit Raten (Anzahlung und Rest), wenn Sie
   wollen ([Rechnungen](../admin/invoices.md)).
5. **Erstellen**.

```text
 Sommerlager 2027 · 5.–12. Aug. 2027 · Anmeldung offen
   Rolle Kind: 40 Plätze, Alter 8–12, Anmeldung durch Erziehungsberechtigte, 300,00, Fragen „Fragen Sommerlager“
   Stornobedingungen: „Kostenlose Stornierung bis 1. Juni …“
```

Mehr: [Veranstaltungen](../admin/events.md), [Rollen der Teilnehmenden](../admin/participant-roles.md).

## 7. Der Link: öffentliches Formular oder Portal

Wie angemeldet wird, hängt davon ab, wer anmeldet:

| Wer anmeldet | Weg | Link zum Verschicken |
|---|---|---|
| **Erwachsene selbst** (Mitglieder, Team, ein Verein ohne Kinder) | ein **öffentliches Formular** *Anmeldung zu einer Veranstaltung* – ohne Anmeldung im Portal | `https://lager.example.org/f/sommerlager-2027` |
| **Kinder, durch ihre erziehungsberechtigte Person** | das **Portal**: Die erziehungsberechtigte Person meldet sich an, fügt das Kind hinzu und meldet es an (öffentliche Formulare nehmen keine Kinder) | `https://lager.example.org/` (Startseite mit *Anmelden* und *Zum ersten Mal registrieren*) |

**Öffentliches Formular** – *Veranstaltungen → Formulare → Öffentliche Formulare → Erstellen*:

1. **Art** *Anmeldung zu einer Veranstaltung*, **Titel** `Sommerlager 2027`.
2. **Adresse**: aus dem Titel vorgeschlagen; darunter zeigt *Adresse des Formulars:* die ganze Adresse mit **Kopieren**.
3. **Veranstaltung** `Sommerlager 2027`, **Rolle** die Rolle aus Schritt 6. Die Fragen der Rolle (Schritt 5, mit der
   Zustimmung zu den Stornobedingungen) werden im Formular gestellt.
4. **Mindestalter**: 18 ist voreingestellt; **Öffnet** / **Schließt** nach Wunsch.
5. **Aktiv** einschalten – ein neues Formular beginnt ausgeschaltet – und **Erstellen**.

Wer das Formular absendet, bestätigt die Adresse mit einem Link in einer Mail; erst dann wird die Anmeldung gespeichert
([Anmeldung → Öffentliche Formulare](../admin/registration.md#öffentliche-formulare)).

**Portal für Familien** – Familien, die noch nicht in Kasmin sind, registrieren sich selbst mit dem Formular
*Registrierung (Familienkonto)*. Jede Installation hat eines, ausgeschaltet: *Veranstaltungen → Formulare → Öffentliche
Formulare → Registrierung (Familienkonto)* → **Aktiv** einschalten. Dann zeigt die Startseite *Zum ersten Mal
registrieren*. Familien, die Sie importiert oder eingetragen haben, melden sich einfach an. Das
[Portal-Handbuch](../portal/registrations.md) erklärt ihnen die Anmeldung.

## 8. Den Link verschicken

**Per Mail an Ihre Mitglieder:**

1. *Kommunikation → Mailvorlagen → Erstellen*: **Name** `Anmeldung Sommerlager`, **Gruppe** *Allgemein*, **Betreff** und
   **Text** mit dem Link – ein Link allein in einem Absatz wird zu einer Schaltfläche. **Erstellen**.
2. *Kommunikation → Aussendungen → Erstellen*: **Name**, **Mailvorlage** aus Schritt 1, **Empfängerkreis** → **Gruppen**:
   eine Gruppe nach Regeln *Mitgliedschaft ist Ordentliches Mitglied* (oder *Team* aus Schritt 2). Mit Kindern entscheidet
   **Senden an**, ob die Erziehungsberechtigten, die Person selbst oder beide sie bekommen. **Erstellen**.
3. In der Liste der Aussendungen: **Vorbereiten** erzeugt alle Mails und hält sie zurück, **Durchsehen** zeigt sie
   einzeln und wer ausgelassen wird, **Senden** verschickt sie. Große Aussendungen (standardmäßig mehr als 50 Mails)
   warten zuerst auf eine Freigabe ([Mail → Freigabe großer Aussendungen](../admin/mail.md#freigabe-großer-aussendungen)).

Statt einer Gruppe können Sie *Personen → Personen* filtern (z. B. nach Mitgliedsart), die Personen auswählen und **An
die Auswahl schreiben** verwenden: Das legt einen Entwurf einer Aussendung für sie an.

**Auf Ihrer Website:** Setzen Sie die Adresse des öffentlichen Formulars (oder der Startseite) als Link oder Schaltfläche
auf Ihre Website. Ein öffentliches Formular lässt sich auch in eine Seite Ihrer Website einbetten (Ihre Website unter
*Administration → Globale Einstellungen → Websites, die öffentliche Seiten einbetten dürfen* eintragen, dann die Adresse
mit `?embed=1` verwenden, siehe
[Planung → Öffentliche Seite und Einbettung](../admin/event-planning.md#öffentliche-seite-und-einbettung)).

## Wie es weitergeht

- [Rollen](../admin/roles.md): Ihrem Team Zugang zur Verwaltung geben.
- [Formulare und Sicherheitsblatt](../admin/forms.md): das Sicherheitsblatt und die Formulare, die von Jahr zu Jahr
  bleiben.
- [Rechnungen](../admin/invoices.md): Daten der Organisation, Rechnungslauf, Zahlungen.
- [Automatisierungen](../admin/automations.md): Erinnerungen, Mitgliedsbeiträge, Erinnerungen an das Sicherheitsblatt.
- Das [Portal-Handbuch](../portal/overview.md) für Ihre Familien und Mitglieder.
