<?php

// Membership for the duration of an event (V3/P2) and the member discount (V5)
return [
    'title' => 'Membership for the duration of the event', 'for_an_event' => 'for the duration of an event', 'to_event' => 'To the event',
    'fee' => 'Fee for the duration',
    'consent_text' => 'Text of the consent for events', 'consent_text_hint' => 'For events that make people members of this type for their duration: who registers and is no member yet consents to this text in the form (required). Empty = the standard text.',
    'consent_default' => 'By registering I am a member of the club for the duration of the event (:type). I have received the statutes.',
    'consent_recorded' => 'The person consented to the membership for the duration (e.g. on paper)',
    'consent_record' => 'Record the consent',
    'consent_required' => 'Please consent to the membership for the duration of the event.',
    'role_type_help' => 'Who is no member on the first day of the event becomes a member of the chosen type for the duration of the event – from the first to the last day, anew at every event. Per role: the membership type and what the membership for the duration costs (empty = nothing). The same type can also be held for good; only who is a member for good pays its yearly fee and its joining fee.',
    'fee_mode' => 'Fee of the membership for the duration', 'fee_modes' => ['included' => 'part of the price (rest = price − fee)', 'extra' => 'in addition to the price'],
    'fee_mode_hint' => 'The fee is a line of its own on the invoice of the first instalment, booked on the income account of the membership type. No line for members and for a place of 0.',
    'line' => 'Membership fee for the duration of the event (:type) – :name',
    'for_event' => 'for :event',
    'filter_kind' => 'Memberships for the duration of an event', 'filter_kinds' => ['all' => 'count as well', 'lasting' => 'without them', 'event' => 'only them'],
    'list_consent' => 'Consented on', 'list_consent_missing' => 'Consent missing', 'list_consent_by' => 'Consented by', 'list_consent_text' => 'Text of the consent',
    'list_membership' => 'Membership', 'list_member' => 'member already', 'list_none' => '–',
    // Member discount (V5)
    'member_discount' => 'Member discount', 'member_discount_cents' => 'Member discount (amount)', 'member_discount_percent' => 'Member discount (%)',
    'member_discount_help' => 'For everybody who is a member on the day of the registration (not for members only for the duration of an event). An amount or a percentage of the price; a line of its own on the invoice, also together with the sibling discount.',
    'member_discount_one' => 'Give either an amount or a percentage, not both.',
    'discount_line' => 'Member discount', 'discount_line_percent' => 'Member discount (:percent %)',
];
