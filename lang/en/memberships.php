<?php

// Memberships of people (V2) and the fees of the first year (V18).
return [
    'title' => 'Memberships', 'singular' => 'membership', 'plural' => 'memberships', 'add' => 'Add membership', 'end' => 'End membership', 'ends_on' => 'Last day', 'starts_on' => 'First day', 'type' => 'Membership type',
    'status' => 'Status', 'statuses' => ['running' => 'running', 'future' => 'begins later', 'ended' => 'ended'], 'all_types' => 'All types',
    'end_hint' => 'The membership counts until the end of this day. Groups by rules and the membership fees use it from the next day on.',
    'overlap' => 'The person already has a membership of this type in this period. End it first, or choose other days.',
    'end_before_start' => 'The last day cannot be before the first day.',
    'ended' => 'Membership ended.', 'added' => 'Membership added.', 'saved' => 'Membership saved.',
    'history_hint' => 'All memberships with their period, also the ended ones. Ending never deletes: the history stays.',
    'column_type' => 'Membership', 'column_since' => 'Member since', 'column_until' => 'Member until',
    'filter' => 'Membership', 'filter_state' => 'State', 'filter_on' => 'On', 'filter_states' => ['running' => 'running', 'ended' => 'ended', 'future' => 'begins later', 'none' => 'no membership'],
    'bulk_end' => 'End membership on …', 'bulk_end_hint' => 'Every membership that still runs on this day gets it as its last day. Memberships that begin later are left alone.',
    'bulk_ended' => '{0} No membership ended.|{1} One membership ended.|[2,*] :count memberships ended.', 'bulk_later' => ':count begin after this day and were left alone.',
    // V18: joining fee and the fee of the first year
    'joining_fee' => 'Joining fee', 'joining_fee_hint' => 'Charged once with the yearly membership fees, as a line of its own on the same income account. 0 = none.',
    'joining_fee_installments' => 'In yearly instalments', 'joining_fee_installments_hint' => '1 = all in the year of joining. 3 = a third in each of the first three yearly runs; the cents that do not divide go into the first instalment.',
    'first_year' => 'Fee in the year of joining', 'first_year_hint' => 'Counts the first day of the membership.',
    'first_year_options' => ['full' => 'full fee', 'cutoff' => 'a part from a day of the year', 'monthly' => 'by months (from the month of joining)'],
    'first_year_from' => 'From (day.month)', 'first_year_from_hint' => 'Joining on or after this day pays the share below, e.g. 01.07 for "half the fee from 1 July".',
    'first_year_percent' => 'Share in %', 'first_year_from_invalid' => 'Please give a day as DD.MM, e.g. 01.07.',
    'line_fee' => 'Membership fee :year – :name', 'line_fee_part' => 'Membership fee :year – :name (:share)', 'share_months' => ':months of 12 months', 'share_percent' => ':percent % from :date',
    'line_joining' => 'Joining fee – :name', 'line_joining_part' => 'Joining fee – :name (instalment :number of :count)',
    'example' => 'Example: joining on :date pays :fee for :year:joining.', 'example_joining' => ' and :amount joining fee',
    'joining_fee_membership_hint' => 'What this membership owes for joining; the type proposes it. 0 = none, e.g. for somebody who joins again.',
    'day_format' => 'D MMMM',
    // 02b (review 0.50 / 3B): at most one membership per person on any day.
    'overlap_other' => 'The person has the membership :type from :from to :until in this period. A person has one membership on any day: end that one first (the day before), correct its days or choose other days.',
    'open' => 'open',
    'type_changed' => 'Change of the type: the membership :type ends on :date.',
    'joining_fee_waived' => 'Change of the type: no joining fee – the person was already a member on the day before.',
    'one_at_a_time_hint' => 'A person has one membership on any day. A running membership of another type ends the day before this first day (change of the type).',
    'overlaps' => [
        'label' => 'Memberships at the same time',
        'detail' => '{1} One person has memberships at the same time – a person has only one membership on any day. Please correct them: end one the day before the other begins, or delete one entered by mistake.|[2,*] :count people have memberships at the same time – a person has only one membership on any day. Please correct them: end one the day before the other begins, or delete one entered by mistake.',
        'at_upgrade' => 'The update on :date found :count.',
        'first' => 'The first :count are listed.',
        'show' => 'Show the people and their memberships',
        'how' => 'Open the person, tab Memberships: end the older membership on the day before the newer one begins (or delete one entered by mistake). Nothing is changed by itself.',
        'notification_title' => 'Memberships at the same time',
        'notification' => '{1} One person has memberships at the same time. A person has only one membership on any day; Kasmin changes nothing by itself. The system status lists the person with a link.|[2,*] :count people have memberships at the same time. A person has only one membership on any day; Kasmin changes nothing by itself. The system status lists them with a link.',
    ],
];
