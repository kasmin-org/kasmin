<?php

// N11 (37): rules in blocks – groups "By rules" and the conditions of automations.
return [
    'title' => 'Rules', 'match' => 'People must fit', 'matches' => ['all' => 'all rules (AND)', 'any' => 'at least one rule (OR)'],
    'add_rule' => 'Add rule', 'block' => 'Block', 'add_block' => 'Add block',
    'add_block_hint' => 'A block puts several rules together, like brackets: Age from 18 AND (Role Team OR Group Kitchen)',
    'field' => 'Field', 'fields' => ['age' => 'Age', 'membership' => 'Membership', 'member_years' => 'Years of membership', 'role' => 'Role', 'group' => 'Member of group', 'events' => 'Past events', 'newsletter' => 'Newsletter', 'person_field' => 'Custom field'],
    'value' => 'Value', 'from' => 'From', 'to' => 'To',
    'not' => 'Not', 'choose' => 'Please choose', 'as_role' => 'Role', 'any_role' => 'All',
    'op' => 'Condition', 'ops' => ['filled' => 'has a value', 'equals' => 'is', 'contains' => 'contains', 'range' => 'from … to'],
    'date_hint' => 'A date, or counted from today: "today", "today+30", "today-7". One side may stay empty.',
    'limit_missing' => 'Please fill in "From" or "To".', 'limits_swapped' => '"To" must not be below "From".',
    'no_date' => 'Please give a date like 30/06/2027, or today, today+30, today-7.', 'no_number' => 'Please give a number.',
    'locked' => 'These rules ask for a field you may not see. Only somebody who sees the field can change them; saving leaves them as they are.',
    'in_words' => 'In words:', 'fit' => '{0} Nobody fits at the moment.|{1} One person fits at the moment.|[2,*] :count people fit at the moment.',
    'and' => 'AND', 'or' => 'OR', 'turned' => 'NOT',
    'range' => ['from' => 'from :from', 'to' => 'up to :to', 'between' => 'from :from to :to', 'exactly' => 'exactly :value'],
    'today' => 'today', 'today_plus' => '{1} tomorrow|[2,*] today + :days days', 'today_minus' => '{1} yesterday|[2,*] today − :days days',
    'newsletter' => ['subscribed' => 'subscribed', 'only' => 'newsletter only'],
    'says' => [
        'newsletter' => 'subscribed to the newsletter', 'newsletter_only' => 'newsletter only',
        'age' => 'Age :range', 'events' => 'past events :range', 'events_role' => 'past events as :name :range',
        'membership' => 'Membership :name', 'member_years' => 'a member for :range years', 'role' => 'Role :name', 'group' => 'Group :name', 'field' => 'Custom field :name',
        'field_filled' => '":name" has a value', 'field_equals' => '":name" is ":value"', 'field_contains' => '":name" contains ":value"', 'field_range' => '":name" :range',
        'choice_gone' => '":name" is a choice that no longer exists (fits nobody)',
        'field_gone' => 'a custom field that is deleted or switched off (fits nobody)', 'field_hidden' => 'a custom field you may not see',
    ],
];
