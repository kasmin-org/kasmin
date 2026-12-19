<?php

// N11 (47): the choices of a field, the same for forms and custom fields.
return [
    'choices' => 'Choices',
    'choices_hint' => 'What can be chosen, e.g. "None" and "Yes, namely:". With a text field: asks for a text as well. Nothing to report: answered, but not on lists with "Only people with something to report".',
    'label' => 'Label', 'with_text' => 'With a text field', 'means_none' => 'Nothing to report',
    'multiple' => 'Several possible', 'multiple_hint' => 'To tick several instead of one, e.g. "Kitchen" and "Tents".',
    'add' => 'Add choice', 'add_yes_no' => 'Insert Yes/No', 'add_insurances' => 'Insert health insurances',
    'retired' => 'no longer offered', 'retired_label' => ':choice (no longer offered)', 'offer_again' => 'Offer again',
    'gone' => 'a choice that no longer exists',
    'unknown' => 'Unknown', 'no_answer' => 'No answer', 'text_for' => 'Text for ":choice"',
    'errors' => [
        'unknown' => 'Please choose one of: :choices.',
        'only_one' => 'Please choose only one.',
        'retired' => '":choice" is no longer offered. Please choose another one.',
        'deleted' => 'This choice no longer exists. Please choose another one.',
        'text_missing' => 'Please add the text for ":choice".',
        'text_alone' => 'You have entered a text without choosing what it belongs to. Please choose it, or empty the text.',
        'no_text' => '":choice" has no text field.',
        'text_long' => 'The text may have at most :max characters.',
        'shape' => 'A choice is named by its id or its exact label, with a text as {"option": …, "text": …}.',
        'needed' => 'At least one choice is needed.',
        'label' => 'Every choice needs a label of at most :max characters.',
        'entry' => 'A choice is a text or {id, label, with_text, means_none, active}.',
        'double' => 'Every label can be there only once; twice: :labels.',
        'taken' => '":label" is already there among the choices that are no longer offered. Please offer that one again, or take another label.',
        'foreign' => 'This id belongs to no choice of this field. For another installation leave the ids out.',
        'too_many' => 'At most :max choices per field.',
        'changed_meanwhile' => 'The choices were changed elsewhere meanwhile. Nothing was saved: please close this window, open the field again and change it once more.',
    ],
];
