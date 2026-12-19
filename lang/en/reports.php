<?php

return [
    'title' => 'Statistics', 'event' => 'Event', 'role' => 'Role', 'all_roles' => 'All roles', 'ages' => 'Age distribution (at the start)',
    'age_groups' => 'Age groups for activities', 'group_count' => 'Number of groups', 'group' => 'Group', 'age' => 'age', 'born' => 'born',
    'costs' => 'Costs and income', 'income' => 'Invoiced', 'of_which_open' => 'of which still open', 'discounts_given' => 'discounts given', 'result' => 'Result',
    'cost_per_participant' => 'Costs per participant (:count)', 'no_costs' => 'No booking of costs names this event yet: choose the event in the expense claim, the supplier invoice or the line of a typed booking.',
    'costs_booked' => 'Costs (booked for the event)', 'costs_without_accounting' => 'Costs come from the bookings of the event; the accounting is switched off.',
    'costs_deferred' => 'In addition :amount paid in advance for the event are deferred: they count as costs once Kasmin moves them into the period of the event.',
    'discounts' => 'Discounts', 'sibling_position' => 'Sibling discount, child no. :position', 'no_sibling' => 'No sibling discounts.',
    'years' => 'Participants per event', 'series' => 'Series', 'participants' => 'Participants', 'returning' => 'returning', 'new' => 'new',
    'returning_hint' => 'Returning: was already at an earlier event of this series – in any year, not only the year before. New: at this series for the first time.',
    'export' => 'Export', 'export_fields' => 'Fields per person', 'export_as' => 'Export as', 'export_note' => 'The export follows the event, the role and the number of groups chosen above. It is recorded in the log.', 'fields' => ['group' => 'Group', 'first_name' => 'First name', 'last_name' => 'Last name', 'age' => 'Age at the start', 'birth_date' => 'Date of birth', 'gender' => 'Gender', 'role' => 'Role'],
    // Members on a day (V3)
    'members' => 'Members', 'members_hint' => 'On a day – or with "until" everybody who was a member at any time in this period, e.g. in the whole year 2015.', 'members_on' => 'Day or from (empty = today)', 'members_until' => 'until (empty = the day only)', 'members_year' => 'Whole year',
    'members_total' => 'Members in all', 'members_event_only' => 'in addition only for the duration of an event',
];
