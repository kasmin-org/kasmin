# Briefe per Post

## Wofür ist das?

Nicht jedes Mitglied hat eine E-Mail-Adresse. Mit **Briefen per Post** schreibt Kasmin diesen Personen alles, was es sonst mailen würde:
Rechnungen, Mahnungen, Einladungen, Aussendungen. Die Briefe sammeln sich unter *Kommunikation → Zu drucken* und werden als **ein PDF für das Fensterkuvert**
gedruckt. **Adressetiketten** gibt es dazu. Kasmin versendet keine Briefe selbst – es erstellt das PDF.

## Wann nehme ich es, wann etwas anderes?

| Sie wollen … | Nehmen Sie … |
|---|---|
| Personen ohne E-Mail-Adresse erreichen | Briefe per Post (diese Seite) |
| nur Mails schreiben | Briefe ausgeschaltet lassen (Standard); Kasmin sagt dann, wen es nicht erreicht |
| das Aussehen des Briefs ändern | eine [Briefvorlage](templates.md) |

## Beispiel

Der Kleingartenverein Sonnenwiese hat 184 Mitglieder, 120 ohne E-Mail-Adresse. Die Kassierin startet den Jahreslauf der Mitgliedsbeiträge: 64 Mitglieder bekommen eine
Mail mit der Rechnung, 120 einen Brief unter *Zu drucken*. Sie wählt **Alle drucken**; weil es mehr als 40 sind, entsteht das PDF im Hintergrund. Nach etwa einer halben Minute
steht dort *Fertig: 120 Briefe*. Sie lädt das PDF (240 Seiten, Brief plus Rechnung) herunter, druckt, faltet, steckt es in DL-Fensterkuverts und klickt dann
auf **Als gedruckt markieren**. Für die Generalversammlung druckt die Schriftführung *Adressetiketten* (3 × 8) für die 120 Briefe: fünf Bögen.

## So geht's

### Briefe einschalten

*Administration → Globale Einstellungen* (nur Administratorinnen und Administratoren): Schalten Sie **Briefe per Post verwenden** ein. Solange es aus ist, gibt es *Zu drucken*, Adressetiketten,
*per Post* bei Personen und Organisationen und Briefvorlagen nicht. Ausschalten geht, sobald kein Brief mehr wartet; die Kennzeichen bleiben gespeichert.

### Eine Person auf „per Post“ stellen

1. Öffnen Sie die Seite der Person, Abschnitt *Kontakt*, und schalten Sie **Briefe per Post** ein. Für viele Personen auf einmal: in der Personenliste
   **N ändern** ([Personen](../people/people.md)). Auch beim [Import](../people/import.md) gibt es die Spalte `postal_mail`.
2. Kasmin schlägt es vor, wenn eine neue Person keine E-Mail-Adresse hat; danach ändert es nie von selbst.
3. Die Personenliste filtert *Post*: *per Post*, *ohne E-Mail-Adresse und nicht per Post* (diese Personen erreicht nichts – prüfen Sie sie) und *per E-Mail*.

*Per Post* geht einer E-Mail-Adresse vor: Wer Papier will, bekommt Papier. Ein Kind mit erziehungsberechtigter Person bekommt Post über sie. Organisationen im
[Adressbuch](../money/organisations.md) haben denselben Schalter. Der [Newsletter](newsletter.md) ist nie ein Brief; Mails ohne Vorlage (Anmeldelinks, Benachrichtigungen an das Team)
brauchen ein Postfach.

### Briefe drucken

1. *Kommunikation → Zu drucken* listet die wartenden Briefe, die ältesten zuerst, mit Anschrift, Betreff und Art. Die Zahl steht am Menüpunkt.
2. **Alle drucken** erstellt ein PDF aller Briefe, **Briefe als PDF** nur der angehakten. Beide bieten *Danach als gedruckt markieren* an (bis 40 Briefe).
   **PDF** in einer Zeile zeigt einen einzelnen Brief, ohne ihn zu markieren.
3. **Als gedruckt markieren** nimmt Briefe aus der Liste; **Zurück zu „Zu drucken“** legt sie zurück (Papierstau, falscher Drucker).
4. Der Filter *Status* zeigt *Zu drucken*, *Gedruckt*, *Zurückgehalten* (Briefe einer noch nicht gesendeten Aussendung) und *Abgebrochen*.

Jeder Brief beginnt auf einer neuen Seite, seine Rechnungen folgen auf eigenen Seiten; beim beidseitigen Druck kann ein Brief eine ungerade Seitenzahl haben.
Die Anschrift ist die am Tag des Drucks. Ein Brief ohne Anschrift ist rot, fehlt im PDF und bleibt in der Liste, bis eine Anschrift eingetragen ist.
Wer sehen darf: Rollen mit dem Recht *Aussendungen und Mailprotokoll* sehen alle Briefe, Rollen mit *Finanzen* nur die zu Rechnungen und an Organisationen
([Rollen](../administration/roles.md)).

### Mehr als 40 Briefe im Hintergrund drucken

Ein PDF mit mehr als 40 Briefen erstellt Kasmin im Hintergrund in Blöcken zu 40 und fügt sie zu **einer Datei** zusammen.

1. Wählen Sie **Alle drucken**. Kasmin meldet *Das PDF mit 120 Briefen wird im Hintergrund erstellt (3 Blöcke)*.
2. Lassen Sie die Seite *Zu drucken* offen: Sie macht die nächsten Blöcke selbst (120 Briefe etwa 30 Sekunden). Schließen Sie sie, arbeitet der
   [Cronjob](../installation/cron.md) weiter; das dauert dann einige Minuten. Der Abschnitt **PDFs im Hintergrund** zeigt den Stand, die **Glocke** oben meldet das fertige PDF.
3. Wählen Sie **Herunterladen** und drucken Sie.
4. Klicken Sie danach **Als gedruckt markieren** und bestätigen Sie. Kasmin markiert nie von selbst, auch nicht beim Herunterladen, und genau die Briefe der Datei: Was
   danach neu hinzugekommen ist, bleibt in der Liste.

Die Datei liegt 24 Stunden im privaten Speicher von Kasmin und kann nur von Personen geladen werden, die jeden Brief darin sehen dürfen. Danach steht dort *Die Datei wurde
nach einem Tag gelöscht – starten Sie das PDF neu*; der Knopf *Als gedruckt markieren* bleibt, bis er gedrückt wird. Schlägt ein Block dreimal fehl, endet das PDF als
fehlgeschlagen; die Briefe bleiben in der Liste, starten Sie es neu, vielleicht mit weniger Briefen.

### Adressetiketten drucken

1. Wählen Sie **Adressetiketten** in der Personenliste (angehakte Zeilen), auf der Seite einer Gruppe (ihre Mitglieder mit Untergruppen) oder unter *Zu drucken*.
2. Wählen Sie den **Etikettenbogen** (A4, ohne Rand):

   | Bogen | Etikett | Je Bogen | Beispiel |
   |---|---|---|---|
   | 3 × 8 | 70 × 37 mm | 24 | Avery Zweckform 3474 |
   | 3 × 7 | 70 × 42,3 mm | 21 | Avery Zweckform 3652 |
   | 2 × 8 | 105 × 37 mm | 16 | Avery Zweckform 3484 |
   | 2 × 7 | 105 × 42,3 mm | 14 | Avery Zweckform 3653 |

3. Mit **Beginnen bei Etikett** setzen Sie einen angebrauchten Bogen fort, zeilenweise von links oben gezählt (5 auf einem 3 × 8-Bogen ist die zweite Reihe, Mitte).
4. **Adressetiketten zusammenführen – eines je Anschrift** gibt Personen mit derselben Anschrift ein Etikett mit allen Namen; ein Kind bekommt keines, das Etikett geht an
   seine erziehungsberechtigte Person. Etiketten von Briefen bleiben eines je Brief.

Personen ohne Anschrift fehlen; eine Meldung sagt, wie viele. Drucken Sie den ersten Bogen zur Probe auf Normalpapier, Drucker verschieben um ein bis zwei Millimeter.

## Wie der Brief aussieht

Das Anschriftfeld sitzt für Fensterkuverts nach DIN 5008 Form B und ÖNORM A 1080 (DL, C5/6, C4): 20 mm vom linken Rand, 45 mm von oben, 85 × 45 mm, oben klein die
Rücksendeangabe. Falten Sie an den Falzmarken (105 und 210 mm). Betreff und Text sind die der Mail mit denselben Platzhaltern; Links stehen ausgeschrieben, und ein Brief enthält nie einen
persönlichen Anmeldelink. Anhänge außer Rechnungen werden nur genannt – drucken Sie sie selbst. Briefkopf, Adresse links oder rechts, Schrift und Ränder legt die
[Briefvorlage](templates.md) fest.

## Typische Fehler

- **Ein Brief fehlt im PDF.** Er hat keine Anschrift; er ist in der Liste rot.
- **Briefe sind aus der Liste verschwunden, aber nicht gedruckt.** Wählen Sie unter *Status* *Gedruckt* und dann **Zurück zu „Zu drucken“**.
- **Die Datei ist weg.** Sie wird nach 24 Stunden gelöscht; starten Sie das PDF neu.
- **Eine Person bekommt weder Mail noch Brief.** Sie hat keine E-Mail-Adresse und ist nicht *per Post*; der Filter *Post* der Personenliste zeigt sie.

## Verwandte Themen

- [Rechnungs- und Briefvorlagen](templates.md)
- [Aussendungen](mailings.md)
- [Personen](../people/people.md)
- [Organisationen und Eingangsrechnungen](../money/organisations.md)
- [Cronjob](../installation/cron.md)
