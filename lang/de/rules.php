<?php

// N11 (37): Regeln in Blöcken – Gruppen „Nach Regeln“ und Bedingungen der Automationen.
return [
    'title' => 'Regeln', 'match' => 'Personen müssen passen zu', 'matches' => ['all' => 'allen Regeln (UND)', 'any' => 'mindestens einer Regel (ODER)'],
    'add_rule' => 'Regel hinzufügen', 'block' => 'Block', 'add_block' => 'Block hinzufügen',
    'add_block_hint' => 'Ein Block fasst mehrere Regeln zusammen, wie eine Klammer: Alter ab 18 UND (Rolle Team ODER Gruppe Küche)',
    'field' => 'Feld', 'fields' => ['age' => 'Alter', 'membership' => 'Mitgliedschaft', 'member_years' => 'Jahre der Mitgliedschaft', 'role' => 'Rolle', 'group' => 'Mitglied der Gruppe', 'events' => 'Bisherige Veranstaltungen', 'newsletter' => 'Newsletter', 'person_field' => 'Stammdatenfeld'],
    'value' => 'Wert', 'from' => 'Von', 'to' => 'Bis',
    'not' => 'Nicht', 'choose' => 'Bitte wählen', 'as_role' => 'Rolle', 'any_role' => 'Alle',
    'op' => 'Bedingung', 'ops' => ['filled' => 'hat einen Wert', 'equals' => 'ist', 'contains' => 'enthält', 'range' => 'von … bis'],
    'date_hint' => 'Ein Datum, oder bezogen auf heute: „today“, „today+30“, „today-7“. Eine Seite darf leer bleiben.',
    'limit_missing' => 'Bitte „Von“ oder „Bis“ angeben.', 'limits_swapped' => '„Bis“ darf nicht kleiner sein als „Von“.',
    'no_date' => 'Bitte ein Datum wie 30.06.2027 angeben, oder today, today+30, today-7.', 'no_number' => 'Bitte eine Zahl angeben.',
    'locked' => 'Diese Regeln fragen nach einem Feld, das Sie nicht sehen dürfen. Ändern kann sie nur, wer das Feld sieht; beim Speichern bleiben sie, wie sie sind.',
    'in_words' => 'In Worten:', 'fit' => '{0} Zurzeit passt niemand.|{1} Zurzeit passt eine Person.|[2,*] Zurzeit passen :count Personen.',
    'and' => 'UND', 'or' => 'ODER', 'turned' => 'NICHT',
    'range' => ['from' => 'ab :from', 'to' => 'bis :to', 'between' => 'von :from bis :to', 'exactly' => 'genau :value'],
    'today' => 'heute', 'today_plus' => '{1} morgen|[2,*] heute + :days Tage', 'today_minus' => '{1} gestern|[2,*] heute − :days Tage',
    'newsletter' => ['subscribed' => 'eingetragen', 'only' => 'nur Newsletter'],
    'says' => [
        'newsletter' => 'für den Newsletter eingetragen', 'newsletter_only' => 'nur Newsletter',
        'age' => 'Alter :range', 'events' => 'bisherige Veranstaltungen :range', 'events_role' => 'bisherige Veranstaltungen als :name :range',
        'membership' => 'Mitgliedschaft :name', 'member_years' => 'seit :range Jahren Mitglied', 'role' => 'Rolle :name', 'group' => 'Gruppe :name', 'field' => 'Stammdatenfeld :name',
        'field_filled' => '„:name“ hat einen Wert', 'field_equals' => '„:name“ ist „:value“', 'field_contains' => '„:name“ enthält „:value“', 'field_range' => '„:name“ :range',
        'choice_gone' => '„:name“ ist eine Möglichkeit, die es nicht mehr gibt (passt zu niemandem)',
        'field_gone' => 'ein Stammdatenfeld, das gelöscht oder ausgeschaltet ist (passt zu niemandem)', 'field_hidden' => 'ein Stammdatenfeld, das Sie nicht sehen dürfen',
    ],
];
