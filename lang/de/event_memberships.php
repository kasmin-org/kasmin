<?php

// Mitgliedschaft für die Dauer einer Veranstaltung (V3/P2) und Mitgliederrabatt (V5)
return [
    // Paket 16: „Gilt für“ heißt „Dauer“; der Wert year bleibt (kein Breaking Change), beschrieben als „unbefristet“.
    'duration' => 'Dauer', 'durations' => ['year' => 'unbefristet', 'event' => 'für die Dauer einer Veranstaltung'],
    'duration_hints' => [
        'year' => 'Läuft, bis sie beendet wird. Mit „Mitgliedsbeitrag“ wird je Kalenderjahr ein Beitrag verrechnet (Beitragslauf).',
        'event' => 'Kasmin macht Personen bei der Anmeldung für die Tage der Veranstaltung zu Mitgliedern dieser Art. Solche Arten kommen nie in den Beitragslauf und haben keine Beitrittsgebühr.',
    ],
    'duration_locked' => 'Diese Art hat schon Mitgliedschaften; die Dauer lässt sich nicht mehr ändern.',
    'fee' => 'Beitrag je Veranstaltung',
    'consent_text' => 'Text der Zustimmung', 'consent_text_hint' => 'Wer sich anmeldet und noch kein Mitglied ist, stimmt diesem Text im Formular zu (Pflicht). Leer = der Standardtext.',
    'consent_default' => 'Mit der Anmeldung bin ich für die Dauer der Veranstaltung Mitglied des Vereins (:type). Die Statuten habe ich erhalten.',
    'consent_recorded' => 'Die Person hat der Mitgliedschaft für die Dauer zugestimmt (z. B. auf Papier)',
    'consent_record' => 'Zustimmung eintragen',
    'consent_required' => 'Bitte stimmen Sie der Mitgliedschaft für die Dauer der Veranstaltung zu.',
    'role_type' => 'Mitgliedschaft für die Dauer', 'role_type_help' => 'Wer am ersten Tag der Veranstaltung kein Mitglied ist (keine laufende unbefristete Mitgliedschaft), wird für die Dauer der Veranstaltung Mitglied dieser Art – vom ersten bis zum letzten Tag, bei jeder Veranstaltung neu.',
    'fee_mode' => 'Beitrag der Mitgliedschaft für die Dauer', 'fee_modes' => ['included' => 'im Preis enthalten (Rest = Preis − Beitrag)', 'extra' => 'zusätzlich zum Preis'],
    'fee_mode_hint' => 'Der Beitrag steht als eigene Zeile auf der Rechnung der ersten Rate, gebucht auf das Ertragskonto der Mitgliedsart. Keine Zeile für Mitglieder und bei einem Platz um 0.',
    'line' => 'Mitgliedsbeitrag für die Dauer der Veranstaltung (:type) – :name',
    'by_registration_only' => 'Mitgliedschaften dieser Art entstehen nur durch die Anmeldung zu einer Veranstaltung.',
    'open_ended_types_only' => 'Hier passen nur unbefristete Mitgliedsarten.',
    'event_types_only' => 'Hier passen nur Mitgliedsarten für die Dauer einer Veranstaltung.',
    'for_event' => 'für :event',
    'filter_validity' => 'Art der Mitgliedschaft', 'filter_durations' => ['year' => 'nur unbefristete', 'event' => 'nur für die Dauer einer Veranstaltung'],
    'list' => 'Mitglieder für die Dauer', 'list_consent' => 'Zugestimmt am', 'list_consent_missing' => 'Zustimmung fehlt', 'list_consent_by' => 'Zugestimmt von', 'list_consent_text' => 'Text der Zustimmung',
    'list_membership' => 'Mitgliedschaft', 'list_member' => 'schon Mitglied', 'list_none' => '–',
    // Mitgliederrabatt (V5)
    'member_discount' => 'Mitgliederrabatt', 'member_discount_cents' => 'Mitgliederrabatt (Betrag)', 'member_discount_percent' => 'Mitgliederrabatt (%)',
    'member_discount_help' => 'Für alle, die am Tag der Anmeldung eine laufende unbefristete Mitgliedschaft haben (nicht für Mitglieder nur für die Dauer einer Veranstaltung). Ein Betrag oder ein Prozentsatz des Preises; eigene Zeile auf der Rechnung, auch zusammen mit dem Geschwisterermäßigung.',
    'member_discount_one' => 'Entweder einen Betrag oder einen Prozentsatz angeben, nicht beides.',
    'discount_line' => 'Mitgliederrabatt', 'discount_line_percent' => 'Mitgliederrabatt (:percent %)',
];
