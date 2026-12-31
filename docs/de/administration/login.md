# Anmelden

## Wofür ist das?

Kasmin hat **keine Passwörter** und keine eigenen Benutzerkonten. Alle melden sich mit ihrer **E-Mail-Adresse** an: Kasmin
schickt an diese Adresse einen **Link** und einen **Code** aus sechs Zeichen (zum Beispiel `K7M-2QX`). Einen zweiten Faktor gibt es
nicht. Person und Zugang sind eins: Ob sich jemand anmelden darf, ergibt sich aus den Daten der Person.

Die Anmeldung öffnet nur die **eigenen Daten im Portal**. Die Verwaltung öffnet sich ausschließlich über eine [Rolle](roles.md).
Wie sich Familien und Mitglieder anmelden, steht im [Portal](../portal/login.md). Diese Seite beschreibt, was die Verwaltung dazu
wissen und tun kann.

## Wer darf sich anmelden?

Einen Schalter „kann sich anmelden“ gibt es nicht. Eine Person darf sich anmelden, wenn alles zutrifft:

1. Sie hat eine **E-Mail-Adresse** (Formular der Person, Abschnitt *Kontaktdaten*). Jede Person hat höchstens eine, und eine Adresse
   gehört genau einer Person. Familien teilen sich keine Adresse; Rechnungen gehen an die zahlende Person.
2. Sie ist **nicht anonymisiert**.
3. Ihre Anmeldung ist **nicht gesperrt** (siehe unten).
4. Sie hat das **Mindestalter** erreicht – nur solange *Kinder und Erziehungsberechtigte verwenden* eingeschaltet ist.
   Eine Person ohne Geburtsdatum gilt als alt genug.

Die Seite der Person zeigt in der Zeile *Anmeldung* entweder *Darf sich anmelden* oder den Grund, warum nicht, dazu ihre Adresse mit
*bestätigt* oder *noch nicht bestätigt (mit der ersten Anmeldung)* und die letzte Anmeldung.

## Beispiel

Der Sportverein Beispieltal hat das Mindestalter auf 14 gelassen:

| Person | E-Mail-Adresse | Alter | Die Seite der Person zeigt |
|---|---|---|---|
| Ada Beispiel | `ada.beispiel@example.org` | 41 | Darf sich anmelden |
| Ben Muster | keine | 38 | Keine Anmeldung: keine E-Mail-Adresse |
| Kim Muster | `kim.muster@example.org` | 12 | Noch keine Anmeldung: jünger als das Mindestalter |
| Lou Muster | `lou.muster@example.org` | ohne Geburtsdatum | Darf sich anmelden |
| Max Beispiel | `max.beispiel@example.org` | 35 | Keine Anmeldung: von Administrator:innen gesperrt |

## So geht’s

### Eine Person anmelden lassen

1. *Personen → Person → Bearbeiten*: Tragen Sie unter *Kontaktdaten* die E-Mail-Adresse ein und speichern Sie.
2. Auf der Seite der Person: **Anmeldelink senden**. Der Link geht nur an diese Adresse. Das ist nur nötig, wenn Sie die Person
   einladen wollen; sonst gibt sie ihre Adresse selbst auf der Anmeldeseite ein.

Die eingetragene Adresse ist bestätigt, sobald die Person sich zum ersten Mal mit Link oder Code angemeldet hat. Bis dahin können
Sie einen Tippfehler noch ausbessern. Ein Import schickt keine Mails: Wer mit einer importierten Adresse in Kasmin steht, kann sich sofort anmelden: Die Person gibt ihre Adresse auf der Anmeldeseite ein und bekommt den Link.

### Das Mindestalter ändern

*Administration → Globale Einstellungen → Kinder und Erziehungsberechtigte → Eigener Zugang ab Alter* (nur Administrator:innen; 6 bis 18, Voreinstellung 14). Es gilt
für alle Kinder gleich; eine Ausnahme für ein einzelnes Kind gibt es nicht. Ist das Kind alt genug, gibt die erziehungsberechtigte
Person ihm im Portal eine eigene Adresse ([Kinder](../portal/children.md)).

### Eine Adresse ändern

- **Noch nicht bestätigt** (die Person hat sich nie angemeldet): Sie ändern sie im Formular der Person.
- **Bestätigt:** Nur die Person selbst ändert sie im Portal unter *Meine Daten*, mit einem Bestätigungslink an die neue Adresse. Das
  Formular, der Import und die Schnittstellen lassen es nicht zu; sonst könnte jemand mit Rechten für Personen einer anderen Person
  die Anmeldung wegnehmen.
- **Das Postfach ist verloren oder übernommen:** Sperren Sie die Anmeldung (siehe unten). Solange sie gesperrt ist, dürfen
  Administrator:innen die bestätigte Adresse im Formular der Person ersetzen. Danach heben Sie die Sperre auf; die neue Adresse ist
  unbestätigt, bis sich die Person damit anmeldet.
- **Person mit Verwaltungsrolle:** Ihre Adresse ändern nur Administrator:innen und sie selbst, nie ein Token und nie ein Import.

### Alle Links in älteren Mails ungültig machen

Hat jemand eine Mail mit einem persönlichen Link weitergeleitet: auf der Seite der Person **Links in Mails ungültig machen**
(*Personen – Bearbeiten*). Die Person selbst tut dasselbe im Portal unter *Meine Daten*. Die Person kann sich danach jederzeit
neu anmelden.

### Die Anmeldung einer Person sperren

Das ist eine Notfall-Aktion nur für **Administrator:innen**, etwa wenn Fremde ihr Postfach lesen oder ein Zugang missbraucht wird.

1. Seite der Person: **Anmeldung vorübergehend sperren**.
2. Tragen Sie eine **Begründung** ein (Pflicht, höchstens 500 Zeichen) und bestätigen Sie mit **Jetzt sperren**.

Die Person ist sofort überall abgemeldet; ihre Geräte, Links, Codes und API-Tokens sind ungültig. Sie bekommt auf der Anmeldeseite
dieselbe Antwort wie alle und keine Mail; Mails an sie gehen weiter. Die Begründung sehen nur Administrator:innen. Nicht sperren
lassen sich Ihre eigene Anmeldung und die letzte Administration, die sich anmelden kann.

Mit **Sperre aufheben** (auf Wunsch mit einer Notiz) kann die Person sich wieder anmelden – mit einem neuen Link oder Code. Was
mit der Sperre endete, bleibt ungültig. Eine gesperrte Person behält ihre Rechte nach der DSGVO: Kopie und Löschung gehen per Mail
oder Brief, Sie erledigen sie unter [Datenschutz](privacy.md).

## Was Kasmin dabei schützt

- **Gleiche Antwort für alle.** Die Anmeldeseite antwortet bei jeder Adresse gleich, ob sie bekannt ist oder nicht. So erfährt
  niemand, wer im Verein ist.
- **Link und Code.** Beides gilt 30 Minuten und einmal. Der Link funktioniert in jedem Browser, der Code nur in dem Browser, der die
  Mail angefordert hat. Nach fünf falschen Codes ist die Codeeingabe 30 Minuten gesperrt; der Link bleibt gültig. An eine Adresse
  gehen höchstens drei Anmeldemails in 15 Minuten.
- **Angemeldet bleiben.** Ein Gerät bleibt **30 Tage ab der letzten Verwendung** angemeldet. *Meine Daten* im Portal zeigt alle
  Geräte; **Überall sonst abmelden** beendet die anderen.
- **Verwaltungsrollen.** Ihre Geräte werden nicht gemerkt; die Sitzung endet nach 120 Minuten ohne Verwendung. **Jede Anmeldung einer
  Person mit Verwaltungsrolle meldet Kasmin allen Administrator:innen per Mail** (Person, Zeit, Art, IP-Adresse, Browser). Das
  lässt sich nicht abschalten.
- **Links in anderen Mails** (Rechnung, Erinnerung, Platzangebot, Newsletter) gelten 30 Tage, bei einer Veranstaltung bis zu ihrem Ende
  (höchstens ein Jahr). Sie geben nur einen eingeschränkten Zugang: Startseite, Rechnungen und angebotene Plätze. Für alles andere
  verlangt Kasmin eine neue Bestätigung mit Link oder Code.
- **Ein Link in einem fremden Browser.** Ist dort eine andere Person angemeldet, meldet Kasmin niemanden von selbst ab. Die Seite
  bittet, sich zuerst abzumelden oder den Link in einem anderen Browser zu öffnen.
- **Anonymisieren und Zusammenführen** beenden die Anmeldung der Person; eine Adresse des doppelten Eintrags kommt nur mit, wenn Sie
  es im Dialog wählen.
- **Protokoll.** Jede Anmeldung, jeder Fehlversuch, jede Abmeldung und jede Sperre steht im [Audit-Protokoll](privacy.md#das-audit-protokoll).

Das Postfach ist der Schlüssel: Wer die Mails einer Administratorin lesen kann, kann sich als sie anmelden. Schützen Sie diese
Postfächer mit einem starken Passwort und dem zweiten Faktor Ihres Mailanbieters.

## Typische Fehler

- **„Mit … meldet sich schon eine andere Person an.“** Eine Adresse gehört einer Person. Geben Sie jeder Person ihre eigene oder
  entfernen Sie die Adresse bei der anderen.
- **Eine Person bekommt keine Mail.** Prüfen Sie die Adresse auf der Seite der Person: *noch nicht bestätigt* heißt, dass sich noch
  nie jemand damit angemeldet hat. Sehen Sie auch im Spam-Ordner nach und im [Mailprotokoll](../communication/mail.md).
- **Ein Kind kann sich nicht anmelden.** Es ist jünger als das Mindestalter oder hat keine eigene Adresse.
- **Die bestätigte Adresse lässt sich nicht ändern.** Das ist gewollt; siehe „Eine Adresse ändern“.

## Verwandte Themen

- [Rollen und Rechte](roles.md)
- [Portal: Anmelden](../portal/login.md)
- [Kinder und Erziehungsberechtigte](../people/families.md)
- [Datenschutz und Audit-Protokoll](privacy.md)
