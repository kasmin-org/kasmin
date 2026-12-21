# Personen und Erziehungsberechtigte importieren

Kasmin importiert Personen mit ihrer Adresse, Erziehungsberechtigte, Gruppen, Mitgliedschaften und frühere Teilnahmen aus einer CSV- oder Excel-Datei,
aus **Webling**, über die REST-API oder durch einen KI-Assistenten (MCP). Jeder Import:

- kann zuerst als **Probelauf** laufen: was angelegt, aktualisiert oder übersprungen würde, mit Fehlern pro Zeile;
- erkennt in flachen Listen **dieselben Erziehungsberechtigten** (siehe unten); Familien werden nicht gespeichert, sie ergeben sich
  aus den Erziehungsberechtigten (siehe [Familien](families.md));
- ist **wiederholbar**: Zeilen behalten ihre Quelle und `source_id`. Derselbe Export kann also noch einmal importiert werden (z. B. wöchentlich
  bis zum Umstieg), ohne dass doppelte Einträge entstehen; Änderungen in der Quelle aktualisieren die Person;
- ist ein **Import**, der **zurückgerollt** werden kann (*Personen → Importe → Zurückrollen*), solange danach nichts geändert
  wurde.

Gesundheitsdaten werden auf diesem Weg nicht importiert.

> Alle Wege, Daten zu übernehmen – dieser Assistent, Webling, ein KI-Assistent mit Ihren eigenen Dateien, die REST-API und die
> Rechnungen aus dem bisherigen System –, vergleicht die Rubrik [Datenmigration / Import](import.md). Diese
> Seite ist das Nachschlagewerk zum Import von Personen: der Assistent, die Felder und wie Familien erkannt werden.

## Import-Assistent

*Personen → Personen importieren*:

1. **Quelle**: eine CSV- oder Excel-Datei, deren erste Zeile die Spaltennamen enthält (ihre Quelle ist immer `datei`: ein erneuter Import aktualisiert die Personen ihrer Spalte `source_id`); oder
   Webling mit seiner Adresse und einem API-Schlüssel mit Leserecht (wird nicht gespeichert; mitkopierte Leerzeichen und Zeilenumbrüche an seinem Anfang oder Ende entfernt Kasmin). Dateien werden gleich nach dem Einlesen gelöscht; die Zeilen bleiben höchstens eine Stunde im Zwischenspeicher, während Sie im Assistenten arbeiten.
2. **Felder zuordnen**: Wählen Sie für jedes Kasmin-Feld die Spalte. Spalten, die wie die Felder heißen (oder wie die
   Standardfelder von Webling), werden automatisch zugeordnet.
3. **Probelauf**, Fehler und Vorschläge für Familien prüfen, dann **Importieren**.

### Lange Importe arbeiten in Blöcken

Ein Webhoster bricht eine Anfrage nach 30 Sekunden ab, und ein Import braucht etwa 50 ms je Zeile – 2.000 Personen dauern
bis zu zwei Minuten. Deshalb arbeitet ein Import in **Blöcken zu 25 Zeilen**, jeder in einer
Transaktion, etwa 20 Sekunden je Anfrage (zwei Drittel der Zeitgrenze Ihres Servers), und macht dann weiter:

```
Import 2.000 Zeilen ─▶ Anfrage 1: Zeilen    1–425  (20 s)  „425 von 2000 Zeilen importiert“
                       Anfrage 2: Zeilen  426–850  (20 s)   die Seite fragt selbst nach dem nächsten Block
                       …
                       Anfrage 5: Zeilen 1701–2000 (11 s)  ─▶ „Import 12: 2000 neu, 0 aktualisiert, 0 übersprungen“
```

- **Lassen Sie die Seite offen**, dann ist der Import schnell fertig (2.000 Personen: etwa 2 Minuten). Die Seite zeigt, wie
  weit er ist.
- **Seite geschlossen?** Der Cronjob macht weiter – solange das Budget eines Aufrufs reicht (mit den anderen Aufgaben
  des Aufrufs geteilt, siehe [Hosting](../installation/cron.md#ein-aufruf-ein-zeitbudget-für-alle-aufgaben)):
  mit einem Cronjob alle 5 Minuten etwa 20 Minuten für den Rest von 2.000 Personen, jede Minute etwa 4. *Import → Importe* zeigt *Läuft* und
  „1250 von 2000 Zeilen importiert“.
- **Die Zeilen warten verschlüsselt** im Import, solange er läuft (die Verschlüsselung der vertraulichen Daten), und werden mit
  dem letzten Block gelöscht.
- **Zurückrollen** geht auch, während ein Import läuft, und bei einem Import, der mit einem Fehler stehen geblieben ist
  (*Fehlgeschlagen*, der Fehler steht in der Liste): Was er importiert hat, wird entfernt, der Rest nicht mehr importiert.
- **Zurückrollen nach einem langen Import überschreibt Änderungen zwischen den Blöcken.** Das Zurückrollen lehnt ab, wenn eine Person *nach dem Import* geändert wurde – es vergleicht mit dem Ende des Imports,
  nicht mit jedem Block. Ändert jemand eine Person, die der Import angelegt oder aktualisiert hat, während spätere Blöcke noch
  laufen (bei geschlossener Seite importiert der Cronjob 20 Minuten lang), stellt ein späteres Zurückrollen wieder her, was die
  Person vor dem Import hatte, und diese Änderung geht ohne Rückfrage verloren. Beispiel: Der Import ändert Kims Telefonnummer in
  Block 3 um 10:02; um 10:05 korrigiert eine Kollegin Kims Adresse; der Import endet um 10:20; ein Zurückrollen um 10:30 bringt
  die alte Telefonnummer **und** die alte Adresse zurück. Also: bald zurückrollen, oder mit Änderungen warten, bis der Import
  fertig ist (*Import → Importe* zeigt *Läuft*).
- **Ein Import nach dem anderen**: Solange ein Import von Personen läuft, zeigt die Importseite
  statt des Formulars **„Ein Import läuft gerade (Block 2 von 80)“** mit dem Fortschritt und fragt alle 5 Sekunden nach; das
  Formular kommt zurück, sobald er fertig ist. REST und MCP lehnen ein zweites `POST /imports/people` (`import_people`) mit
  **409** und `"error": "import_running"` ab, mit der Nummer des laufenden Imports und wie weit er ist (`block`, `blocks`,
  `done`, `rows`); die Kommandozeile lehnt ebenso ab. Zwei Importe würden dieselben Personen Block für Block abwechselnd
  ändern. `POST /people` (eine Person) ist kein Import vieler und geht weiterhin.
- **Eine Verklemmung der Datenbank wird wiederholt**: Bricht MariaDB/MySQL einen Block ab, weil
  eine andere Anfrage im selben Moment dieselben Zeilen gesperrt hat (*Deadlock* oder *Lock wait timeout*), wird der Block
  zurückgenommen und neu gestartet – bis zu **dreimal**, nach 0,2, 0,4 und 0,6 Sekunden. Erst ein vierter Fehlschlag beendet
  den Import als *Fehlgeschlagen*. Andere Fehler der Datenbank beenden ihn wie bisher sofort.
- **Jeder Block läuft mit den Rechten dessen, der den Import gestartet hat** – der Person auf der Importseite oder des Tokens
  von REST und MCP –, auch die Blöcke, die der Cronjob importiert. Ein Stammdatenfeld, das Sie nicht ändern dürfen, bleibt in
  jeder Zeile abgelehnt. Darf diese Person keine Personen mehr ändern (oder ist der Token widerrufen oder abgelaufen), bleibt
  der Import als *Fehlgeschlagen* stehen.
- **Ein Block, den der Server dreimal abbricht** (Zeit- oder Speichergrenze des Hosters, der Block wird nie fertig), beendet
  den Import als *Fehlgeschlagen*, damit seine Zeilen nicht ewig warten. Ein Fehler der Datenbank steht nur mit seinem Code da
  (`Database error (SQLSTATE …)`), nie mit den Werten der Zeile.
- Während der Cronjob an einem Block arbeitet, wartet die offene Seite ein paar Sekunden, bevor sie wieder fragt.
- Die REST-API und MCP arbeiten genauso: `202` mit `"status": "running"`, dann `POST /imports/{nummer}/continue`
  (`continue_import`) – siehe [API](../api/rest.md).

## Felder

| Feld | Bedeutung |
|---|---|
| `source_id` | ID im Quellsystem (nötig für wiederholte Importe) |
| `first_name`, `last_name` | Pflicht |
| `birth_date` | `YYYY-MM-DD` oder `DD.MM.YYYY` |
| `gender` | |
| `email`, `mobile` | die eine E-Mail-Adresse und Mobilnummer der Person (Erwachsene; die Adresse ist ihre Anmelde-Adresse, außer eine andere Person meldet sich schon damit an – siehe [Anmelden](../administration/login.md#wer-sich-anmelden-darf)). Ein anderer Wert ersetzt den gespeicherten, außer eine **bestätigte** Adresse (die ändert nur die Person) – die Zeile sagt es |
| `street`, `postal_code`, `city`, `country` | Adresse der Person; in der Zeile eines Kindes auch die seiner neuen erziehungsberechtigten Person ohne Adresse. `country` ist ein gültiger ISO-3166-1-Code (`AT`, `de` …); alles andere ist ein Fehler der Zeile |
| `guardian1_first_name`, `guardian1_last_name`, `guardian1_email`, `guardian1_mobile` | die erziehungsberechtigte Person (macht die Zeile zu einem Kind; die erziehungsberechtigte Person bekommt einen eigenen Eintrag, ihre E-Mail-Adresse als Anmelde-Adresse – außer eine andere Person meldet sich schon damit an – und zahlt für das Kind) |
| `guardian1_name` | wahlweise der ganze Name in einem Feld („Vorname Nachname“) |
| `guardian2_…` | eine zweite erziehungsberechtigte Person, dieselben Felder: Sie wird **Notfallkontakt des Kindes** (Name, Beziehung „erziehungsberechtigt“, Telefon, E-Mail-Adresse; Vorname und Telefon sind nötig wie bei jedem Notfallkontakt – sonst meldet die Zeile *guardian2 is no emergency contact … – left out*), keine Person mit Zugang – jedes Kind hat genau eine erziehungsberechtigte Person ([Kinder und ihre erziehungsberechtigte Person](families.md)) |
| `family` | optionaler Schlüssel der Familie: In Zeilen mit demselben Schlüssel werden Erziehungsberechtigte ohne E-Mail-Adresse an ihrem Namen als dieselbe Person erkannt |
| `groups` | Namen von Gruppen, durch Beistriche getrennt (werden angelegt, wenn sie fehlen); nur von Hand geführte Gruppen – eine Regelgruppe wird abgelehnt ([unten](#regelgruppen-in-der-spalte-groups)) |
| `membership_type`, `membership_start`, `membership_end` | Mitgliedschaft (der Name der Mitgliedsart wie unter *Personen → Mitgliedsarten*, z. B. `Außerordentliches Mitglied`). `membership_start` und `membership_end` sind Eintritts- und Austrittsdatum; eine Zeile damit, aber ohne `membership_type`, wird eine Mitgliedschaft der ersten Art der Liste (mit den Standardinhalten: *Ordentliches Mitglied*). Spalten, die z. B. *Eintrittsdatum*, *Eintritt* oder *Austrittsdatum* heißen, werden von selbst zugeordnet, auch aus Webling. Eine Art, die die Person hat oder hatte, wird nicht noch einmal importiert; eine laufende Mitgliedschaft einer anderen Art endet am Tag vor `membership_start` (ein [Wechsel der Art](memberships.md#ein-wechsel-der-art), den ein Rückgängigmachen aufhebt); eine Überschneidung, die sich so nicht lösen lässt, ist eine Meldung der Zeile – eine Person hat an jedem Tag eine Mitgliedschaft |
| `participations` | frühere Teilnahmen: `Titel der Veranstaltung:Rolle:Status;…` mit dem Namen der Rolle, z. B. `Ferienlager 2026:Kind:attended` (die Veranstaltung und ihre Rolle muss es geben) |
| `field:<Feld>` | ein [Stammdatenfeld](person-fields.md), mit seinem internen Schlüssel, seiner ID oder seinem Namen: `field:mitgliedsnummer`, `field:Erste Hilfe bis` |
| `postal_mail` | nur mit [Briefen per Post](../communication/letters.md): Briefe statt Mails: `ja`/`nein` (auch `yes`/`no`, `1`/`0`). Leer: Eine neue Person ohne E-Mail-Adresse und ohne Erziehungsberechtigte bekommt *per Post*, eine bestehende behält, was sie hat |

Der Import folgt den Regeln der Verwaltung: Eine Person, die schon eine andere erziehungsberechtigte Person hat, bekommt keine
zweite (wechseln auf der Seite der Person), ebenso wenig eine Person ab 18; die Zeile wird importiert, und das Ergebnis nennt sie. Solange *Kinder und Erziehungsberechtigte verwenden*
aus ist, werden Zeilen mit Spalten für Erziehungsberechtigte mit einer Meldung abgelehnt. Importierte E-Mail-Adressen gelten als
*noch nicht bestätigt*, bis sich die Person zum ersten Mal mit einer davon anmeldet ([Anmelden](../administration/login.md#bestätigte-adressen)); eine
eigene Bestätigungsmail ist nicht nötig. Wer schon eine bestätigte Anmelde-Adresse hat, meldet sich mit einer weiteren importierten
erst an, wenn sie im Portal bestätigt ist.

<a id="regelgruppen-in-der-spalte-groups"></a>
**Regelgruppen in der Spalte `groups`.** Die Mitglieder einer Gruppe *nach Regeln* und einer Gruppe der
*Teilnehmenden einer Veranstaltung* berechnet Kasmin ([Gruppen](groups.md#wann-regelgruppen-neu-berechnet-werden)); der Import
kann niemanden hineinsetzen. Eine Zeile, die eine solche Gruppe nennt, wird **abgelehnt** – in der Vorschau und beim Import –,
mit einer Meldung zu dieser Zeile; die anderen Zeilen werden importiert. Nehmen Sie die Gruppe aus der Zelle, oder machen Sie sie
vorher zu einer Gruppe von Hand. Beispiel (*Junioren* ist eine Gruppe nach Regeln, *Küchenteam* von Hand):

```text
 Zeile 1  Ivo;Lake;Küchenteam, Junioren → abgelehnt: group "Junioren" is a group with rules (by rules): its members are
                                           calculated, the import cannot add anybody – remove it from groups
 Zeile 2  Kai;Lake;Küchenteam, Chor     → importiert, in „Küchenteam“ und der neuen Gruppe „Chor“
```

**Aus Webling: nur die Gruppe wird übersprungen.** Mit Webling als Quelle enthält die Spalte `groups` die Gruppen
des Mitglieds in Webling – sie lässt sich nicht aus einer Zelle nehmen, und eine abgelehnte Zeile ließe die Person bei jedem Import
weg. Deshalb **überspringt** Kasmin bei Webling **nur diese Gruppe**, schreibt einen **Hinweis in die Zeile** (in der Vorschau und
im Ergebnis des Imports) und importiert oder aktualisiert die Person trotzdem, mit ihren anderen Gruppen. Eine Datei, die REST-API
und MCP bleiben bei der Regel oben (die Zeile wird abgelehnt): Dort lässt sich die Spalte korrigieren. Entscheidend ist die Wahl
*Webling* in Schritt 1 des Assistenten.

```text
 Webling-Mitglied 201  Ivo Lake, Gruppen „Küchenteam, Junioren“
   → importiert (oder über die Webling-Nummer aktualisiert), in „Küchenteam“;
     Hinweis: Webling group "Junioren" skipped: in Kasmin it is a group with rules (by rules), its members are calculated –
              the person is imported without it
```

Ob Ivo danach zu *Junioren* gehört, entscheiden die Regeln der Gruppe – z. B. nimmt *Alter unter 14* ihn bei der nächsten
Berechnung auf, wenn sie zutreffen. Benennen Sie die Gruppe in Kasmin (oder in Webling) um, wenn es zwei verschiedene Gruppen sein
sollen.

Die Meldungen der Zeilenprüfung sind (wie die anderen, z. B. *birth_date is not a date*) englisch.

Jede Zelle wird getrimmt: Leerzeichen, Zeilenumbrüche und unsichtbare Zeichen an ihrem Anfang und Ende (z. B. ein geschütztes
Leerzeichen oder die Byte-Order-Mark einer Tabelle) werden entfernt, Text darin bleibt ([Datenschutz → Leerzeichen am Anfang
und Ende von Eingaben](../administration/privacy.md#leerzeichen-am-anfang-und-ende-von-eingaben)). Der Bankimport macht dasselbe mit Name und
Verwendungszweck jeder Zeile; ein schon importierter Kontoauszug zählt seine Zeilen weiterhin als bereits importiert.

### Stammdatenfelder

Schritt 2 des Assistenten hat einen Abschnitt *Stammdatenfelder* mit den Feldern, die der Benutzer ändern darf; eine Spalte,
die wie ein Feld heißt, wird von selbst zugeordnet. Die Werte werden wie auf der Personenseite geprüft – Datumswerte auch als
`31.12.2027`, Auswahlen mit der Bezeichnung der Möglichkeit (Groß- und Kleinschreibung zählen nicht; siehe unten). Eine **leere Zelle lässt den
Wert**, den die Person hat; ein Import leert nie einen Wert. Eine **automatische Nummer** aus der Datei wird so übernommen, und
die Person bekommt für dieses Feld keine neue Nummer (der Zähler überspringt vergebene Nummern). Die Werte einer Zeile werden
alle gesetzt oder keiner: Eine Nummer, die schon eine andere Person hat, wird für die Zeile gemeldet, und die anderen Felder
dieser Zeile bleiben, wie sie waren.

```
  first_name;last_name;source_id;Mitgliedsnummer;Erste Hilfe bis;Dienstgrad
  Ann;Ash;17;M-0500;01.03.2001;korporal       → M-0500, 2001-03-01, Korporal
  Ben;Ash;18;;;                               → bekommt die nächste freie Nummer (bei „jeder neuen Person“)
```

**Auswahlen** stehen so in der Datei, wie der Export der Personenliste sie schreibt. Eine exportierte Liste lässt sich also wieder importieren:

| Zelle | Bedeutung |
|---|---|
| `Korporal` | die Möglichkeit mit dieser Bezeichnung |
| `Ja, und zwar: Nüsse` | eine Möglichkeit mit Textfeld und ihr Text |
| `Küche; Zelte` oder `Küche, Zelte` | mehrere, wenn das Feld mehrere erlaubt |

Eine Zahl ist in einer Tabelle nie die ID einer Möglichkeit, sondern immer ihre Bezeichnung (z. B. die Schuhgröße `42`). Passt eine Zelle zu keiner
Möglichkeit, wird die Zeile gemeldet. Eine nicht mehr angebotene Möglichkeit nimmt der Import nur bei Personen an, die sie schon haben.

Das Zurückrollen des Imports stellt die Werte wieder her, die die Personen vorher hatten. Ohne das Recht für ein Feld (z. B.
*Gesundheitsdaten* für den Vorstand) wird seine Spalte nicht angeboten; in der API ist die Zeile ein Fehler. Webling: Ordnen Sie die
Felder in Webling in Schritt 2 den Stammdatenfeldern zu.

## Familien erkennen

Zeilen einer Familie teilen sich ihre erziehungsberechtigte Person. Zeilen werden zu einer Familie verbunden, wenn sie eine **E-Mail-Adresse** oder eine **Telefonnummer** gemeinsam haben – Sicherheit
*hoch*. Zeilen, die nur die **Namen der Erziehungsberechtigten** (mit demselben Nachnamen) oder die **Adresse** gemeinsam haben, werden als
Vorschläge mit der Sicherheit *mittel* angezeigt und nicht automatisch zusammengeführt; ergänzen Sie eine Spalte `family`, um sie
zusammenzuführen. Warum: Zwei Familien können eine erziehungsberechtigte Person mit demselben Namen haben (z. B. *Anna Huber*); zusammengeführt
wäre ein Kind mit einer fremden Person verknüpft. Nichts davon wird als Familie gespeichert.

Eine erziehungsberechtigte Person **ohne E-Mail-Adresse** ist nur innerhalb einer Familie dieselbe Person – in den Zeilen mit demselben
`family`-Schlüssel oder einer Familie, die über E-Mail oder Telefon gefunden wurde. Sonst bekommt jede Zeile eine eigene Person; zwei Personen
mit demselben Namen erscheinen dann unter *Personen → Doppelte Einträge* und lassen sich dort zusammenführen, wenn sie dieselbe Person sind.

**Erziehungsberechtigte in anderer Reihenfolge:** Zeilen einer Familie nennen die zwei
Erziehungsberechtigten oft vertauscht – Zeile 1 *Alex, Sam*, Zeile 2 *Sam, Alex*. Eine E-Mail-Adresse oder Telefonnummer einer
erziehungsberechtigten Person verbindet die Zeilen, egal in welcher Spalte sie steht, und die zuerst für die Familie gewählte
erziehungsberechtigte Person kommt auch in den späteren Zeilen zuerst: Beide Kinder bekommen Alex (eine Familie,
Geschwisterrabatt), Sam wird Notfallkontakt beider. Ohne Familie oder in einer anderen Familie zählt die Reihenfolge der Zeile.

## Webling

Der Assistent liest Mitglieder und ihre Mitgliedergruppen direkt über die Webling-API (Quelle *Webling* in Schritt 1, ein
API-Schlüssel nur mit Leserecht, wird nicht gespeichert). Die Gruppen werden zu Gruppen in Kasmin; ein erneuter Import
aktualisiert über die Webling-ID; in Webling wird nichts zurückgeschrieben. Alles dazu – der Schlüssel, die Felder, die Gruppen,
wiederholte Importe, die Kommandozeile und die Grenzen – steht unter [Aus Webling übernehmen](webling.md).

Für eigene Dateien, die nicht zum Assistenten passen (mehrere Tabellen, Werte zum Übersetzen), siehe
[Import mit einem KI-Assistenten](../api/ai-assistants.md).

## Rechnungen aus dem bisherigen System

<a id="invoice-archive"></a>

*Finanzen → Rechnungen → Archiv* bewahrt alte Rechnungen zum Nachschlagen auf. Sie können **nur gelesen** werden: Für sie wird nichts gesendet, gemahnt oder gebucht.

**Rechnungen importieren** (Finanzen und Administration) nimmt

- eine **Tabelle** (CSV oder XLSX) mit einer Rechnung pro Zeile. Spalten (englische oder deutsche Namen): `number`, `date`, `name`, `e-mail`, `amount`,
  `status` (`paid`, `open`, `cancelled`), `paid` (Datum), `note`. Beträge wie `1.250,50 €` oder `1250.50` werden verstanden, Datumsangaben wie
  `03.03.2025` oder `2025-03-03`. Gehört die E-Mail-Adresse zu einer Person in Kasmin, wird die Rechnung mit dieser Person verknüpft.
- auf Wunsch ein **ZIP mit den PDFs**, benannt wie die Rechnungsnummern (`R142.pdf`, `2025-0142.pdf`; Groß- und Kleinschreibung, Leerzeichen und Zeichen spielen keine Rolle).

Das Ergebnis nennt, was importiert wurde und was nicht gepasst hat (Zeilen ohne Nummer, PDFs ohne Rechnung). Ein Import kann wiederholt werden:
Zeilen, deren Nummer es schon gibt, werden aktualisiert, nichts wird verdoppelt.

Nach dem Import **geht die eigene Nummerierung nach der höchsten importierten Nummer weiter** – mit `R142` als letzter alter Rechnung bekommt die nächste
Rechnung von Kasmin die Nummer 143. Die Nummer geht nie zurück, und bei einem eigenen Nummernkreis pro Jahr wird nichts geändert.

## Datenmigration / Import

Der Umstieg auf Kasmin aus einer Tabelle, aus Webling oder aus einer anderen Vereinssoftware heißt: Personen,
Erziehungsberechtigte, Gruppen, Mitgliedschaften und – wo gewünscht – alte Rechnungen übernehmen. Diese Rubrik bündelt alle
Wege dafür. Wählen Sie den Weg, der zu Ihrer Quelle passt; alle enden im selben Import von Kasmin, zuerst mit einem Probelauf
und danach mit der Möglichkeit, zurückzurollen.

| Weg | Quelle | Wo in Kasmin | Wer | Details |
|---|---|---|---|---|
| **Import-Assistent** | eine CSV- oder Excel-Datei (XLSX) mit einer Person pro Zeile | *Personen → Personen importieren* | wer Personen bearbeiten darf (*Personen: bearbeiten*) | [Import-Assistent](#import-assistent), [Felder](#felder) |
| **Webling** | Mitglieder und Mitgliedergruppen eines Webling-Kontos, über dessen API gelesen | *Personen → Personen importieren*, Quelle *Webling* | ebenso | [Aus Webling übernehmen](webling.md) |
| **Rechnungen aus dem bisherigen System** | eine Tabelle der Rechnungen, auf Wunsch ein ZIP mit ihren PDFs | *Finanzen → Rechnungen → Archiv → Rechnungen importieren* | Finanzen und Administration | [Rechnungen aus dem bisherigen System](#rechnungen-aus-dem-bisherigen-system) |
| **KI-Assistent mit lokalen Dateien** | Ihre Dateien (CSV, Excel, mehrere Tabellen, Exporte anderer Programme), die ein KI-Assistent liest und zuordnet | MCP (`import_preview`, `import_people` …) | ein Token mit `import:write` | [Import mit einem KI-Assistenten](../api/ai-assistants.md) |
| **REST-API** | Ihr eigenes Skript oder ein anderes Programm | `POST /api/v1/imports/people/preview`, `POST /api/v1/imports/people` | ein Token mit `import:write` | [REST-API → Import](../api/rest.md#import-einstellungen-und-audit-protokoll) |

Jeder Weg funktioniert **in der Weboberfläche** oder über die API. Gesundheitsdaten (Allergien, Medikamente …) importiert keiner dieser Wege – die
Erziehungsberechtigten tragen sie im Portal ein.

### Welcher Weg passt

```text
Wo sind Ihre Daten jetzt?
   │
   ├── in Webling ─────────────────────────────────────► Webling (Assistent, Quelle „Webling“)
   │                                                       – keine Datei, nichts zu exportieren, wiederholbar
   │
   ├── in EINER Tabelle, eine Person pro Zeile,
   │   Spaltennamen in der ersten Zeile ──────────────► Import-Assistent (CSV/Excel)
   │
   ├── in mehreren Tabellen, anders aufgebaut,
   │   mit Werten zum Übersetzen (z. B. „w“/„m“, „3. Jän.“) ► KI-Assistent mit den Dateien (MCP)
   │                                                       – ordnet zu, bereinigt, erklärt; importiert erst nach Ihrem OK
   │
   ├── in einem anderen Programm mit Schnittstelle ───► REST-API (ein Skript) oder ein KI-Assistent
   │
   └── alte Rechnungen (zum Nachschlagen) ────────────► Rechnungsarchiv → Rechnungen importieren
```

Ein Beispiel: Ein Verein führt seine Mitglieder in Webling und die Anmeldungen der letzten Jahre in einer
Excel-Datei mit einem Blatt pro Jahr. Er übernimmt die Mitglieder mit dem **Webling**-Import (Quelle `webling`), lässt dann
einen **KI-Assistenten** die Excel-Datei lesen und die früheren Teilnahmen derselben Personen importieren (die Veranstaltungen
dieser Jahre werden vorher angelegt; Zeilen mit der Webling-Nummer als `source_id` und der Quelle `webling` aktualisieren die
Personen, statt sie neu anzulegen) und importiert zuletzt die Rechnungen der letzten zwei Jahre ins **Rechnungsarchiv**.

### Was jeder Import von Personen gemeinsam hat

- **Zuerst ein Probelauf.** Der Assistent, `import_preview` (MCP) und `POST /imports/people/preview` zeigen für jede Zeile, ob
  sie angelegt, aktualisiert oder abgelehnt würde, mit dem Grund, und schlagen Familien vor – geändert wird noch nichts.
- **Wiederholbar.** Jede Zeile behält ihre Quelle (z. B. `webling`, `old-list`) und ihre ID in der Quelle (`source_id`).
  Derselbe Export, noch einmal importiert, aktualisiert die Personen, statt sie zu verdoppeln – das alte System kann also bis
  zum Umstieg nebenher laufen (z. B. ein Import pro Woche).
- **Zurückrollen.** Jeder Import ist ein Paket, das zurückgerollt werden kann (*Personen → Importe → Zurückrollen*, MCP
  `rollback_import`), solange danach nichts geändert wurde – es stellt die Werte wieder her, die die Personen vorher hatten.
- **Lange Importe in Blöcken.** 25 Zeilen pro Block, etwa 20 Sekunden pro Anfrage; die Seite, `continue_import` oder der
  Cron-Job machen weiter ([Lange Importe](#lange-importe-arbeiten-in-blöcken)). Immer nur ein
  Import von Personen zugleich.
- **Es gelten die Regeln der Verwaltung:** eine erziehungsberechtigte Person pro Kind, die Rechte für Stammdatenfelder, die
  Regelgruppen (in einer Datei abgelehnt, aus Webling mit Hinweis übersprungen), das Trimmen jeder Zelle.

### Ein Umstieg Schritt für Schritt

```text
1. vorbereiten   Quelle exportieren oder verbinden; festlegen, welche Felder Sie brauchen (Datenminimierung)
2. Probelauf     Assistent / import_preview: Fehler und Doppelte in der Quelle beheben, Familienschlüssel ergänzen
3. Import        ein Paket; einige Familien in Kasmin prüfen (erziehungsberechtigte Person, Notfallkontakte, Adresse)
4. parallel      wöchentlich mit derselben Quelle neu importieren – aktualisiert, keine Doppelten
5. Umstiegstag   letzter Import, danach neue Daten nur mehr in Kasmin; alte Rechnungen ins Archiv importieren
6. aufräumen     Token eines KI-Assistenten widerrufen, Exportdateien löschen
```

Bei 300 Mitgliedern und 2 Importen vor dem Umstieg sieht das typischerweise so aus: ein erster Probelauf mit 20 Fehlern
(Datumsangaben in einem anderen Format, zwei Zeilen pro Familie), in der Quelle innerhalb einer Stunde behoben; der Import der
300 Zeilen in etwa 15 Sekunden; die wöchentliche Wiederholung aktualisiert die 5 bis 10 Personen, die sich geändert haben.

### Grenzen

- **Nur Personen, in eine Richtung.** Die Importe übernehmen Personen, Erziehungsberechtigte, Gruppen, Mitgliedschaften und
  frühere Teilnahmen nach Kasmin; in die Quelle wird nichts zurückgeschrieben, und es gibt keinen Abgleich, der von selbst
  läuft.
- **Keine Gesundheitsdaten** über irgendeinen Import (absichtlich: sie sind vertraulich und brauchen die
  Bestätigung der Erziehungsberechtigten).
- **Alte Rechnungen sind im Rechnungsarchiv nur lesbar:** keine Mahnungen, keine Buchungen. Offene Beträge, die Sie noch
  einheben wollen, sind neue Rechnungen von Kasmin.
- **Keine Tabelle zum Übersetzen von Werten** im Assistenten: Werte werden übernommen, wie sie sind (z. B. das Geschlecht `w`).
  Übersetzen Sie sie vorher in der Quelle, oder lassen Sie das einen KI-Assistenten machen
  ([Import mit einem KI-Assistenten](../api/ai-assistants.md)).
