<?php

// Recurring dates, calendar feeds, the list of dates for websites, organisers and the attendance list (V14, V12; 0.35).
return [
    'organiser' => [
        'label' => 'Organiser',
        'hint' => 'The person who organises the event: shown in the lists, the calendar feed and the public list of dates. Administrators and whoever may edit all events enter any person; with the right "Create own events" it is always yourself.',
        'only_self' => 'You can only enter yourself as organiser, and an organiser once entered stays. Administrators and people who may edit all events change it.',
    ],
    'role' => [
        'create_own_events' => 'May create own events',
        'create_own_events_hint' => 'Whoever has this role enters events with themselves as organiser and sees and edits only the events they organise (with their participants and lists). For all events: Events "Edit" with "Counts for: everything".',
    ],
];
