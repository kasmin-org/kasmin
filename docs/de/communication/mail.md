# Mails und Vorlagen

## Wofür ist das?

Kasmin schreibt viele Mails selbst: die Anmeldebestätigung, die Rechnung, die Zahlungserinnerung, das Platzangebot. Jede entsteht aus
einer **Mailvorlage**. Ändern Sie den Text einmal, folgen alle künftigen Mails. Das **Mailprotokoll** zeigt, was wann an wen
gegangen ist. Das Mailkonto und den Absender richten Administratorinnen und Administratoren ein, siehe [E-Mail-Versand](../installation/mail-server.md).

## Wann nehme ich es, wann etwas anderes?

| Sie wollen … | Nehmen Sie … |
|---|---|
| den Text einer automatischen Mail ändern | eine Mailvorlage (diese Seite) |
| viele Personen auf einmal anschreiben | eine [Aussendung](mailings.md) |
| Neuigkeiten an alle, die sie wollen | den [Newsletter](newsletter.md) |
| Personen ohne E-Mail-Adresse erreichen | [Briefe per Post](letters.md) |
| das Aussehen von Rechnung oder Brief als PDF ändern | eine [Dokumentvorlage](templates.md) |

## Beispiel

Das Ferienlager Waldwiese schickt vor dem Start die Mail *Informationen zur Veranstaltung*. Die Leiterin will den Treffpunkt ergänzen,
aber nur, wenn bei der Veranstaltung ein Ort eingetragen ist. Sie öffnet die Vorlage, wählt **Bedingung einfügen**, *Veranstaltung: Ort*,
*ausgefüllt / ja*, und schreibt „Treffpunkt: “ mit dem Platzhalter *Ort*. Die **Vorschau** zeigt die Mail für eine echte Familie.
Dann speichert sie.

## So geht's

### Eine Vorlage ändern

1. *Kommunikation → Mailvorlagen*: In der Zeile **Bearbeiten** wählen. Neue Vorlagen: **Mailvorlage anlegen**.
2. Ändern Sie *Betreff* und *Text* im Editor. Ein Link allein in einem Absatz wird zu einer Schaltfläche in der Farbe Ihres Vereins.
   Bilder (PNG, JPG, GIF bis 2 MB) fügen Sie im Editor ein. Anhänge: höchstens fünf Dateien (PDF, JPG, PNG) mit je 5 MB.
3. **Platzhalter einfügen** setzt zum Beispiel den Namen oder den Ort der Veranstaltung an die Stelle des Cursors. **Bedingung einfügen**
   baut ein „Wenn“ für Sie. Beides gibt es auch neben dem Betreff.
4. Speichern. Fehler, etwa ein Platzhalter ohne Gegenstück, nennt das Feld in einfachen Worten; gespeichert wird erst, wenn sie behoben sind.

Jede Vorlage gehört zu einer **Gruppe**; sie bestimmt, welche Platzhalter es gibt. Eine Mail an alle kennt keine Rechnungsnummer.
Die Gruppe einer mitgelieferten Vorlage ist fest, bei eigenen wählen Sie sie. Mit [Kindern und Erziehungsberechtigten](../people/families.md)
legt das Feld *Empfänger* fest, wer die Mail bekommt: die Erziehungsberechtigten, die Person selbst oder beide.

| Gruppe | Zusätzliche Platzhalter |
|---|---|
| Allgemein, Newsletter | keine |
| Veranstaltung | Veranstaltung, Anmeldung |
| Formulare | Veranstaltung, Formular |
| Anmeldung und Warteliste | Veranstaltung, Anmeldung |
| Rechnung und Zahlung | Rechnung, Veranstaltung |
| Mitgliedschaft und Gruppen | Gruppe, Mitgliedschaft |

In jeder Gruppe gibt es *Empfänger:in* (z. B. `{{ recipient.full_name }}`), *Kinder*, *Organisation* und *Links* (`{{ links.login }}` ist der
persönliche Anmeldelink, 30 Tage gültig). Die Anrede ist normaler Text der Vorlage. Vertrauliche Felder wie Gesundheitsdaten gibt es nie.

### Eine Vorlage ansehen und ausprobieren

1. In der Zeile **Vorschau** (oder in der Vorlage). Wählen Sie eine Person und eine Veranstaltung: Sie sehen die Mail so, wie
   diese Person sie bekäme, für Computer oder Handy. Persönliche Links werden nie gezeigt.
2. **Testmail an mich** schickt sie an Sie selbst.

### Den mitgelieferten Text zurückholen

1. In der Liste **Standardtext anzeigen** (nur, wenn Ihr Text abweicht): Der Text erscheint als Mail mit Beispieldaten.
2. **Standardtext übernehmen** ersetzt Ihren Text. Updates ändern Ihre Texte nie.
3. Frühere Texte stehen unter **Versionen** (in der Vorlage, sobald es welche gibt): auswählen, ansehen, **Wiederherstellen**.

### Logo, Fußzeile und Farbe festlegen

*Administration → Organisation*: das **Logo** und die **Fußzeile** gelten für Portal, Mails, Rechnungen und Briefe (Logo in Mails höchstens
220 × 80 Pixel). Daneben im Abschnitt *Logo und Farbe* wählen Sie die **Farbe der E-Mails**: die der Schaltflächen und der Linie oben. Die Schrift darauf ist schwarz oder
weiß, je nachdem, was besser lesbar ist.

### Das Mailprotokoll lesen

*Kommunikation → Mailprotokoll* zeigt jede Mail mit Status, Art und Weg (Mail oder Brief). Mit **Erneut senden** schicken Sie eine gesendete,
fehlgeschlagene oder unzustellbare Mail noch einmal. Fehlgeschlagene Versuche wiederholt Kasmin von selbst mit wachsenden Wartezeiten;
das braucht den [Cronjob](../installation/cron.md). Wie lange das Protokoll bleibt, steht unter *Administration → Organisation → Aufbewahrung*
(*Mailprotokoll: Jahre*); Mails mit Rechnungen bleiben mindestens so lange wie die Rechnungen.

### Unzustellbare Adressen prüfen

*Kommunikation → Unzustellbare Adressen* führt Adressen an, die es nicht gibt. [Aussendungen](mailings.md) lassen sie aus; Rechnungen und
andere Einzelmails werden trotzdem versucht. Ist die Adresse wieder richtig, wählen Sie **Adresse funktioniert wieder**; ändern Sie die
Adresse, verschwindet die Markierung von selbst. Kasmin erkennt Rückläufer nur mit einem Mailkonto mit IMAP; es liest dafür nur Absender
und Betreff neuer Nachrichten und speichert die Antwort des Servers. Antworten an Sie bleiben in Ihrem Postfach.

Markiert wird eine Adresse nur, wenn die Antwort des Mailservers klar sagt, dass es sie nicht gibt. Lehnt ein Server Ihre Absenderadresse ab oder hält er die Mail
für Spam, steht das im Mailprotokoll, und die Adresse bleibt ohne Markierung. Bis Version 0.66.2 hat Kasmin auch solche Adressen markiert. Gibt es welche, zeigt die Seite
einen Knopf, der alle auf einmal freigibt.

<a id="mails-die-ein-ki-assistent-auslöst"></a>

### Mails von KI-Assistenten freigeben

Ein [Token (englisch)](../../api/tokens.md) kann so eingestellt sein, dass er Mails nicht selbst sendet (*Mails erst nach Freigabe senden*, bei KI-Assistenten
standardmäßig an). Was seine Anfrage auslöst – Rechnung, Platzangebot, Bestätigung, Brief –, wartet unter *Kommunikation → Mails zur Freigabe*.
Der Menüpunkt erscheint nur, solange so ein Token besteht oder eine Mail wartet.

1. Öffnen Sie *Kommunikation → Mails zur Freigabe* und wählen Sie **Lesen**. Sie sehen die Mail und was sich seither geändert hat, etwa
   *Seither geändert: Anmeldung von Anna Berger – storniert*.
2. **Freigeben und senden** schickt sie (ein Brief kommt unter *Zu drucken*), **Verwerfen** sendet sie nie. Mehrere Mails können Sie ankreuzen
   und gemeinsam entscheiden.

Zurückgehalten wird nur, was während der Anfrage des Tokens geschieht. Was Kasmin danach von selbst tut (nächtliche Automatisierungen,
Erinnerungen), geht wie immer hinaus, ebenso [Aussendungen](mailings.md), Anmeldecodes und Benachrichtigungen an das Team.

### Den Testmodus nutzen

*Administration → E-Mail-Versand → Mail-Testmodus* (nur Administratorinnen und Administratoren): Schalten Sie **Jede Mail an eine Testadresse senden** ein
und tragen Sie bei **Alles senden an** eine gültige Adresse ein. Dann geht **jede** Mail dorthin, auch Anmeldelinks und die Testmail des Mailkontos; der Betreff nennt die
echte Empfängeradresse. Ein gelber Balken in der Verwaltung und der [Systemstatus](../administration/system.md#den-systemstatus-lesen) erinnern daran.
Prüfen Sie, dass Sie das Postfach lesen können, sonst kann sich niemand anmelden. Ausschalten beendet den Testmodus sofort.

### Benachrichtigungen einstellen

*Meine Benachrichtigungen* im Benutzermenü (oben rechts): Wählen Sie je Thema – neue Anmeldungen, Warteliste, unzustellbare Mails,
Löschanträge, Mails zur Freigabe … –, ob Sie die Mail **sofort**, als **tägliche** (07:00) oder **wöchentliche** Zusammenfassung (montags)
bekommen oder gar nicht. Sie sehen nur Themen, für die Sie Rechte haben; die Mails enthalten nie vertrauliche Werte. Die **Glocke** oben zeigt
Meldungen nur für Sie, zum Beispiel wenn ein [Briefe-PDF](letters.md#mehr-als-40-briefe-im-hintergrund-drucken) fertig ist.

## Wer welche Mails bekommt

Jede Mail endet mit einem Link zu den E-Mail-Einstellungen der Empfängerin oder des Empfängers. Dort lässt sich der Newsletter abbestellen, *Keine weiteren
Informationen zu Veranstaltungen erhalten* wählen oder die Löschung der Daten beantragen (Administratorinnen und Administratoren entscheiden, was nach dem
Gesetz bleiben muss). Schon das Öffnen des Links ändert nichts; es braucht einen Klick auf die Schaltfläche. Die letzte Wahl zählt.

Immer gesendet werden Rechnungen, Mails zu eigenen Anmeldungen und [Aussendungen an eine Veranstaltung](mailings.md#wer-eine-aussendung-bekommt), bei der die Person
oder ihr Kind angemeldet ist. Mails zu einer Anmeldung, die ein **minderjähriges Kind selbst** gemacht hat, gehen an das Kind und seine
Erziehungsberechtigten; was eine volljährige Person selbst angemeldet hat, geht nur an sie.

## Typische Fehler

- **Der Platzhalter wird abgelehnt.** Er gehört zu einer anderen Gruppe. Wählen Sie die passende Gruppe oder nehmen Sie ihn heraus.
- **Die Mail kommt nicht an.** Prüfen Sie *Unzustellbare Adressen* und den Status im Mailprotokoll; bei *Warteschlange* läuft der Cronjob nicht.
- **Niemand kann sich anmelden.** Der Testmodus ist an: Alle Mails gehen an die Testadresse.
- **„Die Vorlage erzeugt zu viel Text.“** Eine Schleife läuft zu oft oder ein Text verdoppelt sich ständig. Vereinfachen Sie die Vorlage.

## Verwandte Themen

- [Aussendungen](mailings.md)
- [Newsletter](newsletter.md)
- [Rechnungs- und Briefvorlagen](templates.md)
- [E-Mail-Versand einrichten](../installation/mail-server.md)
- [Rollen](../administration/roles.md)
