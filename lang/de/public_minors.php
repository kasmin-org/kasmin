<?php

// Öffentliche Formulare: Adresse und Minderjährige (V9).
return [
    'ask_address' => 'Adresse abfragen',
    'ask_address_hint' => 'Sie wird zur Adresse der Person (einer neuen oder einer ohne Adresse). Minderjährige nennen in jedem Fall eine erziehungsberechtigte Person.',
    'address' => ['no' => 'Nein', 'optional' => 'Optional', 'required' => 'Pflicht'],
    'optional' => 'optional',
    'country_hint' => 'zwei Buchstaben, z. B. AT – leer für dieses Land',
    'guardian' => 'Erziehungsberechtigte Person',
    'guardian_title' => 'Erziehungsberechtigte Person (unter :age)',
    'guardian_hint' => 'Unter :age: Nenne eine erziehungsberechtigte Person. Sie bekommt eine E-Mail und bestätigt, dass sie einverstanden ist; erst dann wirst du mit ihr verknüpft.',
    'consent_label' => 'Meine erziehungsberechtigte Person ist mit der Anmeldung und der Verarbeitung meiner Daten einverstanden.',
    'consent' => 'Die minderjährige Person hat im Formular erklärt, dass die erziehungsberechtigte Person :name mit der Anmeldung und der Verarbeitung der Daten einverstanden ist.',
    'mail_subject' => ':organisation: Bitte bestätigen Sie eine Erziehungsberechtigung',
    'mail_text' => ':child hat das Formular „:form“ geschickt und Sie als erziehungsberechtigte Person genannt.',
    'mail_confirm' => 'Wenn Sie erziehungsberechtigt und einverstanden sind, bestätigen Sie bitte. Sie werden dann als erziehungsberechtigte Person mit :child verknüpft und können sich mit dieser E-Mail-Adresse anmelden.',
    'mail_ignore' => 'Wenn das nicht stimmt, ignorieren Sie diese E-Mail – es wird nichts verknüpft.',
    'page_text' => ':child hat Sie als erziehungsberechtigte Person genannt. Bestätigen Sie, dass Sie erziehungsberechtigt und mit der Anmeldung einverstanden sind; Sie werden dann mit :child verknüpft.',
    'accept' => 'Bestätigen',
    'notify_check' => ':child (Formular „:form“) hat :guardian als erziehungsberechtigte Person genannt. Kasmin hat die beiden nicht verknüpft, weil :child schon bekannt war, schon Erziehungsberechtigte hat oder keine weitere bekommen kann – bitte prüfen und, wenn es stimmt, auf der Seite von :child verknüpfen.',
    'notify_limit' => ':child (Formular „:form“) hat :guardian als erziehungsberechtigte Person genannt. Kasmin hat keine Mail geschickt: heute gingen schon :max solche Mails an diese Adresse oder kamen von der Adresse des Formulars – bitte prüfen und, wenn es stimmt, auf der Seite von :child verknüpfen.',
    'attributes' => ['guardian_first_name' => 'Vorname der erziehungsberechtigten Person', 'guardian_last_name' => 'Nachname der erziehungsberechtigten Person',
        'guardian_email' => 'E-Mail-Adresse der erziehungsberechtigten Person', 'guardian_consent' => 'Zustimmung der erziehungsberechtigten Person'],
];
