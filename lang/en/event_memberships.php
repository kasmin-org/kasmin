<?php

// Membership for the duration of an event (V3/P2) and the member discount (V5)
return [
    // Package 16: "Valid for" is "Duration"; the value year stays (no breaking change), described as "open-ended".
    'duration' => 'Duration', 'durations' => ['year' => 'open-ended', 'event' => 'for the duration of an event'],
    'duration_hints' => [
        'year' => 'Runs until it is ended. With "Membership fee", one fee per calendar year is charged (the yearly run of the fees).',
        'event' => 'When people register, Kasmin makes them members of this type for the days of the event. Such types are never part of the yearly run of the membership fees and have no joining fee.',
    ],
    'duration_locked' => 'This type has memberships already; its duration cannot be changed any more.',
    'fee' => 'Fee per event',
    'consent_text' => 'Text of the consent', 'consent_text_hint' => 'Who registers and is no member yet consents to this text in the form (required). Empty = the standard text.',
    'consent_default' => 'By registering I am a member of the club for the duration of the event (:type). I have received the statutes.',
    'consent_recorded' => 'The person consented to the membership for the duration (e.g. on paper)',
    'consent_record' => 'Record the consent',
    'consent_required' => 'Please consent to the membership for the duration of the event.',
    'role_type' => 'Membership for the duration', 'role_type_help' => 'Who is no member on the first day of the event (no running open-ended membership) becomes a member of this type for the duration of the event – from the first to the last day, anew at every event.',
    'fee_mode' => 'Fee of the membership for the duration', 'fee_modes' => ['included' => 'part of the price (rest = price − fee)', 'extra' => 'in addition to the price'],
    'fee_mode_hint' => 'The fee is a line of its own on the invoice of the first instalment, booked on the income account of the membership type. No line for members and for a place of 0.',
    'line' => 'Membership fee for the duration of the event (:type) – :name',
    'by_registration_only' => 'Memberships of this type come only from registering for an event.',
    'open_ended_types_only' => 'Only open-ended membership types fit here.',
    'event_types_only' => 'Only membership types for the duration of an event fit here.',
    'for_event' => 'for :event',
    'filter_validity' => 'Kind of membership', 'filter_durations' => ['year' => 'open-ended only', 'event' => 'for the duration of an event only'],
    'list' => 'Members for the duration', 'list_consent' => 'Consented on', 'list_consent_missing' => 'Consent missing', 'list_consent_by' => 'Consented by', 'list_consent_text' => 'Text of the consent',
    'list_membership' => 'Membership', 'list_member' => 'member already', 'list_none' => '–',
    // Member discount (V5)
    'member_discount' => 'Member discount', 'member_discount_cents' => 'Member discount (amount)', 'member_discount_percent' => 'Member discount (%)',
    'member_discount_help' => 'For everybody with a running open-ended membership on the day of the registration (not for members only for the duration of an event). An amount or a percentage of the price; a line of its own on the invoice, also together with the sibling discount.',
    'member_discount_one' => 'Give either an amount or a percentage, not both.',
    'discount_line' => 'Member discount', 'discount_line_percent' => 'Member discount (:percent %)',
];
