# Datenbank: eine eigene oder eine geteilte

Kasmin läuft am besten in einer **eigenen Datenbank**. Mit dem **Präfix der Tabellen** läuft es auch in einer Datenbank, die es mit anderen
Anwendungen teilt (etwa der einzigen Datenbank eines günstigen Pakets, neben WordPress): Kasmin fasst dann nur seine eigenen Tabellen an –
bei Installation, Updates, Sicherungen und Wiederherstellung.

**Eine eigene Datenbank ist besser**, weil

- der Datenbankbenutzer in einer geteilten Datenbank jede Tabelle lesen und ändern kann: Eine Sicherheitslücke in der anderen Anwendung erreicht die Daten in Kasmin;
- Sicherungen und Wiederherstellungen des Hosters die ganze Datenbank betreffen und die andere Anwendung mit zurücksetzen;
- Größe und Verbindungen begrenzt sind und beide sie teilen.

Die meisten Hoster legen im Kundenmenü in einer Minute eine weitere Datenbank an; schauen Sie dort zuerst nach.

## Der Präfix der Tabellen

Der Präfix steht vor dem Namen jeder Tabelle: Mit `kasmin_` heißt die Tabelle der Personen `kasmin_people`. Neue Installationen schlagen `kasmin_` vor; er steht als
`DB_PREFIX=kasmin_` in `.env` (ohne die Zeile: kein Präfix). Erlaubt sind Kleinbuchstaben, Ziffern und `_`, höchstens 20 Zeichen, nicht mit einer Ziffer am Anfang.
**Vor der Installation festlegen und danach nie ändern**: Kasmin fände seine Tabellen nicht mehr.

Gesetzt wird er im Feld *Präfix der Tabellen* des Setup-Skripts (Kommandozeile: `--db-prefix=`), in `/install` nur bei einer von Hand geschriebenen `.env`, in Docker mit
der Variable `DB_PREFIX`. SQLite (kleine Probeinstallationen, Tests) verwendet nie einen Präfix und taugt nur für wenige gleichzeitige Personen.

## Woran Kasmin seine Tabellen erkennt

Kasmin kennt die Namen aller Tabellen, die es je angelegt hat. Eine Tabelle gehört zur Installation, wenn ihr Name **der Präfix gefolgt von einem dieser Namen** ist:

```text
Präfix kasmin_                        kein Präfix
kasmin_people        Kasmin           people           Kasmin
kasmin_wp_notes      nicht Kasmin     kasmin_people    nicht Kasmin (andere Installation)
wp_posts             nicht Kasmin     wp_posts         nicht Kasmin
```

Fremde Tabellen liest, ändert und löscht Kasmin nie. Das gilt für die Installation, Updates, Sicherungen, das Wiederherstellen, die Prüfung der Speicher-Engine und das
Zusammenführen doppelter Einträge. Ohne Präfix gelten Namen wie `users`, `sessions` oder `cache` als Tabellen von Kasmin: ein Grund mehr für einen Präfix in einer geteilten Datenbank.

## Sicherungen und Wiederherstellen in einer geteilten Datenbank

Eine Sicherung enthält nur die Tabellen der Installation und beginnt mit `-- Table prefix: kasmin_`. Beim Wiederherstellen im Browser

1. prüft Kasmin die Datei (vollständig, gleiche Art von Datenbank, nur Anweisungen einer Sicherung von Kasmin);
2. lehnt es eine Sicherung mit anderem Präfix ab, ebenso eine, deren Tabelle einen Fremdschlüssel auf eine Tabelle hat, die nicht zu Kasmin gehört (eine präparierte Datei könnte sonst
   die andere Anwendung an Kasmin binden);
3. lehnt es eine Sicherung ab, die auch Tabellen anderer Anwendungen enthält: Teilweises Wiederherstellen ließe die Anwendungen auf verschiedenen Ständen, ganzes setzte die
   andere zurück. Entfernen Sie diese Tabellen von Hand aus der Sicherung oder spielen Sie sie in eine eigene Datenbank ein;
4. speichert den aktuellen Stand als `before-restore`, löscht seine eigenen Tabellen (auch unbekannte) und führt die Anweisungen aus.

Die Tabellen der anderen Anwendung bleiben, wie sie sind. Ohne Kasmin (`mysql`, phpMyAdmin) lässt der Import einer Sicherung die anderen Tabellen ebenfalls in Ruhe; eine Tabelle, die erst eine
neuere Version angelegt hat, bleibt dabei stehen. Ablauf im Browser: [Sichern und Wiederherstellen](../backup.md).

## Vor der Installation: Tabellen, die schon da sind

Kasmin installiert in jede Datenbank, die keine Tabelle `<Präfix>migrations` hat; Tabellen anderer Anwendungen halten es nicht auf. Setup-Skript und `/install` nennen vorher, was sie fanden:

- **Tabellen anderer Anwendungen** (die ersten 15): Kasmin legt seine mit dem Präfix an und lässt diese unverändert. Ohne Präfix raten sie, einen zu nehmen.
- **Tabellen, die Kasmin gleich anlegen will** (etwa `kasmin_people` ohne `kasmin_migrations` nach einer abgebrochenen Installation): `/install` und `kasmin:install` starten nicht und nennen
  sie. Wählen Sie einen anderen Präfix oder löschen Sie die Tabellen in der Datenbank-Verwaltung.
- **Eine andere Installation von Kasmin** mit anderem Präfix: bleibt unberührt. Ist das Ihre, installieren Sie nicht, sondern setzen `DB_PREFIX` auf ihren Präfix. Der
  Docker-Container installiert dann nicht von selbst, sondern schreibt einen Hinweis ins Protokoll.

Das Setup-Skript zeigt den Hinweis einmal: Passwort erneut eingeben und noch einmal klicken, oder zuerst den Präfix ändern.

## Grenzen

- Der Präfix lässt sich später nicht ändern; nur eine Fachperson kann bei angehaltenem Kasmin jede Tabelle umbenennen und `DB_PREFIX` ändern. Nicht unterstützt.
- Eine geteilte Datenbank trennt nichts: Halten Sie alle Anwendungen aktuell und nehmen Sie eine eigene Datenbank, wo es geht.
- Die Grenzen des Hosters (Größe, Verbindungen) gelten für beide.

**Beispiel:** Die Website nutzt die einzige Datenbank `web123_db1` mit `wp_`. Das Setup-Skript meldet *Die Datenbank enthält schon 12 Tabellen anderer Anwendungen …*; Passwort erneut eingeben, noch einmal klicken. phpMyAdmin zeigt danach `kasmin_…` und `wp_…` nebeneinander.

## InnoDB: die Speicher-Engine der Tabellen

Kasmin braucht **InnoDB**, bei MariaDB und MySQL der Standard: Transaktionen (Rechnung und Buchung werden gemeinsam gespeichert oder gar nicht), Zeilensperren (keine doppelten
Rechnungsnummern) und Fremdschlüssel. Die ältere Engine MyISAM hat nichts davon und beschwert sich nicht.

- Kasmin legt jede Tabelle mit InnoDB an, egal was der Server als Standard hat; die Installer brechen ab, wenn der Server InnoDB nicht kann.
- Der **Systemstatus** prüft jede Tabelle und zeigt bei anderen Engines einen Fehler mit den Tabellen (z. B. nach dem Import in eine Datenbank mit Standard MyISAM) und eine Systembenachrichtigung.
- **Tabellen auf InnoDB umstellen** (Knopf unter dem Fehler, Administrator:innen): Kasmin sichert zuerst und stellt die Tabellen nacheinander um; die Daten bleiben. Fremdschlüssel, die MyISAM
  übergangen hat, werden nicht nachträglich angelegt. In phpMyAdmin: *Operationen → Tabellenoptionen → Speicher-Engine*.
