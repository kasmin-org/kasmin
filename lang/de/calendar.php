<?php

// Wiederkehrende Termine, Kalender-Feeds, die Terminliste für Websites, veranstaltende Personen und die Anwesenheitsliste (V14, V12; 0.35).
return [
    'organiser' => [
        'label' => 'Veranstaltet von',
        'hint' => 'Die Person, die die Veranstaltung veranstaltet: steht in den Listen, im Kalender-Feed und in der öffentlichen Terminliste. Administrator:innen und wer alle Veranstaltungen bearbeiten darf, tragen jede Person ein; mit dem Recht „Eigene Veranstaltungen anlegen“ sind es immer Sie selbst.',
        'only_self' => 'Sie können nur sich selbst als veranstaltende Person eintragen, und eine eingetragene Person bleibt. Administrator:innen und wer alle Veranstaltungen bearbeiten darf, ändern sie.',
    ],
    'role' => [
        'create_own_events' => 'Darf eigene Veranstaltungen anlegen',
        'create_own_events_hint' => 'Wer diese Rolle hat, trägt Veranstaltungen mit sich selbst als veranstaltender Person ein und sieht und bearbeitet nur die Veranstaltungen, die sie oder er veranstaltet (mit Teilnehmenden und Listen). Für alle Veranstaltungen: Veranstaltungen „Bearbeiten“ mit „Gilt für: alles“.',
    ],
];
