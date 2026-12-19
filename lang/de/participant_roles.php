<?php

// Eigene Teilnehmerrollen einer Veranstaltung (V4)
return [
    'roles_hint' => 'Wer teilnehmen kann: je Rolle ein freier Name, eigener Preis, Plätze und Altersgrenzen. Ohne Rolle gibt es keine Anmeldung, z. B. bei einer Generalversammlung.',
    'template' => 'Vorlage', 'template_hint' => 'Füllt Name, Art und Anmeldung einer üblichen Rolle aus; alles bleibt änderbar.',
    'kind' => 'Art der Rolle', 'kinds' => ['participant' => 'Teilnahme', 'team' => 'Team'],
    'kind_hint' => 'Team: gehört zum Team der Veranstaltung, z. B. auch die Nachwuchs-Betreuung. Wer im Team ist, hat mit einer Rolle „Nur eigene Veranstaltungen“ Zugriff auf die Veranstaltung und wird bei Einteilungen zuerst verteilt.',
    'name_taken' => 'Eine andere Rolle dieser Veranstaltung hat schon diesen Namen.',
    'participants' => 'Alle Rollen der Art Teilnahme',
];
