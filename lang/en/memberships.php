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
];
