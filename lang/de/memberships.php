<?php

// Mitgliedschaften von Personen (V2) und die Beiträge im ersten Jahr (V18).
return [
    'title' => 'Mitgliedschaften', 'singular' => 'Mitgliedschaft', 'plural' => 'Mitgliedschaften', 'add' => 'Mitgliedschaft hinzufügen', 'end' => 'Mitgliedschaft beenden', 'ends_on' => 'Letzter Tag', 'starts_on' => 'Erster Tag', 'type' => 'Mitgliedsart',
    'status' => 'Stand', 'statuses' => ['running' => 'läuft', 'future' => 'beginnt später', 'ended' => 'beendet'], 'all_types' => 'Alle Arten',
    'end_hint' => 'Die Mitgliedschaft gilt bis zum Ende dieses Tages. Gruppen nach Regeln und die Mitgliedsbeiträge richten sich ab dem nächsten Tag danach.',
    'overlap' => 'Die Person hat in diesem Zeitraum schon eine Mitgliedschaft dieser Art. Bitte zuerst beenden oder andere Tage wählen.',
    'end_before_start' => 'Der letzte Tag kann nicht vor dem ersten Tag liegen.',
    'ended' => 'Mitgliedschaft beendet.', 'added' => 'Mitgliedschaft hinzugefügt.', 'saved' => 'Mitgliedschaft gespeichert.',
    'history_hint' => 'Alle Mitgliedschaften mit Zeitraum, auch die beendeten. Beenden löscht nichts: Der Verlauf bleibt.',
    'column_type' => 'Mitgliedschaft', 'column_since' => 'Mitglied seit', 'column_until' => 'Mitglied bis',
    'filter' => 'Mitgliedschaft', 'filter_state' => 'Stand', 'filter_on' => 'Am', 'filter_states' => ['running' => 'läuft', 'ended' => 'beendet', 'future' => 'beginnt später', 'none' => 'keine Mitgliedschaft'],
    'bulk_end' => 'Mitgliedschaft beenden zum …', 'bulk_end_hint' => 'Jede Mitgliedschaft, die an diesem Tag noch läuft, bekommt ihn als letzten Tag. Mitgliedschaften, die später beginnen, bleiben unverändert.',
    'bulk_ended' => '{0} Keine Mitgliedschaft beendet.|{1} Eine Mitgliedschaft beendet.|[2,*] :count Mitgliedschaften beendet.', 'bulk_later' => ':count beginnen nach diesem Tag und bleiben unverändert.',
    // V18: Beitrittsgebühr und Beitrag im Eintrittsjahr
    'joining_fee' => 'Beitrittsgebühr', 'joining_fee_hint' => 'Wird einmal mit den jährlichen Mitgliedsbeiträgen verrechnet, als eigene Zeile auf demselben Ertragskonto. 0 = keine.',
    'joining_fee_installments' => 'In Jahresraten', 'joining_fee_installments_hint' => '1 = alles im Eintrittsjahr. 3 = je ein Drittel in den ersten drei Jahresläufen; Cent, die sich nicht teilen lassen, kommen in die erste Rate.',
    'first_year' => 'Beitrag im Eintrittsjahr', 'first_year_hint' => 'Es zählt der erste Tag der Mitgliedschaft.',
    'first_year_options' => ['full' => 'voller Beitrag', 'cutoff' => 'ein Anteil ab einem Tag im Jahr', 'monthly' => 'nach Monaten (ab dem Eintrittsmonat)'],
    'first_year_from' => 'Ab (Tag.Monat)', 'first_year_from_hint' => 'Wer an oder nach diesem Tag eintritt, zahlt den Anteil unten, z. B. 01.07 für „halber Beitrag ab 1. Juli“.',
    'first_year_percent' => 'Anteil in %', 'first_year_from_invalid' => 'Bitte einen Tag als TT.MM angeben, z. B. 01.07.',
    'line_fee' => 'Mitgliedsbeitrag :year – :name', 'line_fee_part' => 'Mitgliedsbeitrag :year – :name (:share)', 'share_months' => ':months von 12 Monaten', 'share_percent' => ':percent % ab :date',
    'line_joining' => 'Beitrittsgebühr – :name', 'line_joining_part' => 'Beitrittsgebühr – :name (Rate :number von :count)',
    'example' => 'Beispiel: Eintritt am :date zahlt für :year :fee:joining.', 'example_joining' => ' und :amount Beitrittsgebühr',
    'joining_fee_membership_hint' => 'Was diese Mitgliedschaft für den Beitritt schuldet; die Mitgliedsart schlägt den Betrag vor. 0 = keine, z. B. bei einem Wiedereintritt.',
    'day_format' => 'D. MMMM',
    // 02b (Review 0.50 / 3B): höchstens eine Mitgliedschaft je Person an jedem Tag.
    'overlap_other' => 'Die Person hat in diesem Zeitraum die Mitgliedschaft :type vom :from bis :until. Eine Person hat an jedem Tag eine Mitgliedschaft: Beenden Sie diese zuerst (am Vortag), korrigieren Sie ihre Tage oder wählen Sie andere Tage.',
    'open' => 'offen',
    'type_changed' => 'Wechsel der Art: Die Mitgliedschaft :type endet am :date.',
    'joining_fee_waived' => 'Wechsel der Art: keine Beitrittsgebühr – die Person war am Tag davor schon Mitglied.',
    'one_at_a_time_hint' => 'Eine Person hat an jedem Tag eine Mitgliedschaft. Eine laufende Mitgliedschaft einer anderen Art endet am Tag vor diesem ersten Tag (Wechsel der Art).',
    'overlaps' => [
        'label' => 'Gleichzeitige Mitgliedschaften',
        'detail' => '{1} Eine Person hat gleichzeitige Mitgliedschaften – eine Person hat an jedem Tag nur eine Mitgliedschaft. Bitte korrigieren: eine am Tag vor dem Beginn der anderen beenden oder eine irrtümlich erfasste löschen.|[2,*] :count Personen haben gleichzeitige Mitgliedschaften – eine Person hat an jedem Tag nur eine Mitgliedschaft. Bitte korrigieren: eine am Tag vor dem Beginn der anderen beenden oder eine irrtümlich erfasste löschen.',
        'at_upgrade' => 'Das Update am :date hat :count gefunden.',
        'first' => 'Die ersten :count sind aufgelistet.',
        'show' => 'Personen und ihre Mitgliedschaften anzeigen',
        'how' => 'Person öffnen, Reiter Mitgliedschaften: die ältere Mitgliedschaft am Tag vor dem Beginn der neueren beenden (oder eine irrtümlich erfasste löschen). Kasmin ändert nichts von selbst.',
        'notification_title' => 'Gleichzeitige Mitgliedschaften',
        'notification' => '{1} Eine Person hat gleichzeitige Mitgliedschaften. Eine Person hat an jedem Tag nur eine Mitgliedschaft; Kasmin ändert nichts von selbst. Der Systemstatus listet die Person mit einem Link.|[2,*] :count Personen haben gleichzeitige Mitgliedschaften. Eine Person hat an jedem Tag nur eine Mitgliedschaft; Kasmin ändert nichts von selbst. Der Systemstatus listet sie mit einem Link.',
    ],
];
