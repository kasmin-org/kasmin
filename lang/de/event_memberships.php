<?php

// Mitgliedschaft für die Dauer einer Veranstaltung (V3/P2) und Mitgliedsrabatt (V5)
return [
    'title' => 'Mitgliedschaft für die Dauer der Veranstaltung', 'for_an_event' => 'für die Dauer einer Veranstaltung', 'to_event' => 'Zur Veranstaltung',
    'fee' => 'Beitrag für die Dauer',
    'consent_text' => 'Zustimmungstext für Veranstaltungen', 'consent_text_hint' => 'Für Veranstaltungen, die Personen für ihre Dauer zu Mitgliedern dieser Art machen: Wer sich anmeldet und noch kein Mitglied ist, stimmt diesem Text im Formular zu (Pflicht). Leer = der Standardtext.',
    'consent_default' => 'Mit der Anmeldung bin ich für die Dauer der Veranstaltung Mitglied des Vereins (:type). Die Statuten habe ich erhalten.',
    'consent_recorded' => 'Die Person hat der Mitgliedschaft für die Dauer zugestimmt (z. B. auf Papier)',
    'consent_record' => 'Zustimmung eintragen',
    'consent_required' => 'Bitte stimmen Sie der Mitgliedschaft für die Dauer der Veranstaltung zu.',
    'role_type_help' => 'Wer am ersten Tag der Veranstaltung kein Mitglied ist, wird für die Dauer der Veranstaltung Mitglied der gewählten Art – vom ersten bis zum letzten Tag, bei jeder Veranstaltung neu. Je Rolle: die Mitgliedsart und was die Mitgliedschaft für die Dauer kostet (leer = nichts). Dieselbe Art kann auch dauerhaft vergeben sein; ihren Jahresbeitrag und ihre Beitrittsgebühr zahlt nur, wer dauerhaft Mitglied ist.',
    'fee_mode' => 'Beitrag der Mitgliedschaft für die Dauer', 'fee_modes' => ['included' => 'im Preis enthalten (Rest = Preis − Beitrag)', 'extra' => 'zusätzlich zum Preis'],
    'fee_mode_hint' => 'Der Beitrag steht als eigene Zeile auf der Rechnung der ersten Rate, gebucht auf das Ertragskonto der Mitgliedsart. Keine Zeile für Mitglieder und bei einem Platz um 0.',
    'line' => 'Mitgliedsbeitrag für die Dauer der Veranstaltung (:type) – :name',
    'for_event' => 'für :event',
    'filter_kind' => 'Mitgliedschaften für die Dauer einer Veranstaltung', 'filter_kinds' => ['all' => 'zählen mit', 'lasting' => 'ohne sie', 'event' => 'nur sie'],
    'list_consent' => 'Zugestimmt am', 'list_consent_missing' => 'Zustimmung fehlt', 'list_consent_by' => 'Zugestimmt von', 'list_consent_text' => 'Text der Zustimmung',
    'list_membership' => 'Mitgliedschaft', 'list_member' => 'schon Mitglied', 'list_none' => '–',
    // Mitgliedsrabatt (V5)
    'member_discount' => 'Mitgliedsrabatt', 'member_discount_cents' => 'Mitgliedsrabatt (Betrag)', 'member_discount_percent' => 'Mitgliedsrabatt (%)',
    'member_discount_help' => 'Für alle, die am Tag der Anmeldung Mitglied sind (nicht für Mitglieder nur für die Dauer einer Veranstaltung). Ein Betrag oder ein Prozentsatz des Preises; eigene Zeile auf der Rechnung, auch zusammen mit dem Geschwisterrabatt.',
    'member_discount_one' => 'Entweder einen Betrag oder einen Prozentsatz angeben, nicht beides.',
    'discount_line' => 'Mitgliedsrabatt', 'discount_line_percent' => 'Mitgliedsrabatt (:percent %)',
];
