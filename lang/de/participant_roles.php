<?php

// Eigene Teilnehmerrollen einer Veranstaltung (V4)
return [
    'roles_hint' => 'Rollen mit freiem Namen, je mit Art, eigenem Preis, Plätzen und Altersgrenzen. Die Vorlagen Kind, Nachwuchs-Betreuung, Team und Gast füllen die Felder wie früher aus.',
    'template' => 'Vorlage', 'template_hint' => 'Füllt Name, Art, Anmeldung und „zählt als Geschwisterkind“ wie bei den Rollen früherer Versionen aus; alles bleibt änderbar.',
    'kind' => 'Art der Rolle', 'kinds' => ['participant' => 'Teilnahme', 'care' => 'Betreuung', 'team' => 'Team'],
    'kind_hint' => 'Betreuung und Team gehören zum Team der Veranstaltung: Zugriff auf sie mit „Nur eigene Veranstaltungen“, Pauschalen, bei Einteilungen zuerst verteilt. Einteilungen in Gruppen nehmen Teilnahme und Betreuung, Zimmer und Dienste nur Teilnahme.',
    'for_guests' => 'Gäste melden sich in dieser Rolle an', 'for_guests_hint' => 'Wen Teilnehmende einladen (Gäste je Teilnahme), wird in dieser Rolle angemeldet. Höchstens eine Rolle je Veranstaltung.',
    'name_taken' => 'Eine andere Rolle dieser Veranstaltung hat schon diesen Namen.',
    'in_use' => 'Die Rolle „:role“ hat Anmeldungen und kann nicht entfernt werden.',
    'one_for_guests' => 'Nur eine Rolle der Veranstaltung kann die Rolle der Gäste sein.',
    'all_roles' => 'Alle Rollen', 'participants' => 'Alle Rollen der Art Teilnahme',
];
