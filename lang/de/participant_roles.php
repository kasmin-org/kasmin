<?php

// Eigene Teilnehmerrollen einer Veranstaltung (V4)
return [
    'roles_hint' => 'Rollen mit freiem Namen, je mit Art, eigenem Preis, Plätzen und Altersgrenzen. Die Vorlagen Kind, Nachwuchs-Betreuung, Team und Gast füllen die Felder wie früher aus.',
    'template' => 'Vorlage', 'template_hint' => 'Füllt Name, Art, Anmeldung und „zählt als Geschwisterkind“ einer üblichen Rolle aus; alles bleibt änderbar.',
    'kind' => 'Art der Rolle', 'kinds' => ['participant' => 'Teilnahme', 'care' => 'Betreuung', 'team' => 'Team'],
    'kind_hint' => 'Betreuung und Team gehören zum Team der Veranstaltung: Zugriff auf sie mit „Nur eigene Veranstaltungen“, Pauschalen, bei Einteilungen zuerst verteilt. Einteilungen in Gruppen nehmen Teilnahme und Betreuung, Zimmer und Dienste nur Teilnahme.',
    'name_taken' => 'Eine andere Rolle dieser Veranstaltung hat schon diesen Namen.',
    'participants' => 'Alle Rollen der Art Teilnahme',
];
