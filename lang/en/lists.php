<?php

return [
    'title' => 'Lists', 'list' => 'List', 'no' => 'No.', 'name' => 'Name', 'phone' => 'Phone', 'email' => 'E-mail', 'date' => 'Date', 'turns' => 'Turns',
    'form' => 'Form', 'field' => 'Field', 'new_value' => 'New value', 'outward' => 'Outward', 'return' => 'Return', 'empty' => 'No entries.',
    'none' => 'There is no list of this event that you may see.',
    'confidential' => 'Confidential', 'confidential_hint' => 'Confidential – views and exports are logged.', 'changed' => 'Changed since the last event', 'folder' => 'Event folder',
    // Participations in the list of people (N11)
    'past_events' => [
        'label' => 'Participations', 'series' => 'Series', 'all_series' => 'all series', 'kind' => 'Took part as', 'all_kinds' => 'participant or team', 'kinds' => ['participant' => 'Participant', 'team' => 'Team'],
        'as' => ['participant' => 'as a participant', 'team' => 'in the team'], 'min' => 'Participations at least', 'max' => 'Participations at most', 'at_least' => 'at least :count', 'at_most' => 'at most :count',
        'counted' => 'Past events are counted:',
    ],
    'views' => 'Views', 'view' => 'View', 'save_view' => 'Save this view', 'share_view' => 'Visible to everyone with access to this page', 'delete_view' => 'Delete a view', 'view_saved' => 'View saved.', 'export' => 'Export', 'too_many' => ':count entries are too many for this export (at most :limit). Please filter first.', 'age_at' => 'Age on (empty: today)', 'age_from' => 'Age from', 'age_to' => 'Age to', 'age_on' => 'Age on :date', 'event_status' => 'Status at an event',
    // N11: a list that is empty only because of its search or filters (ListTable)
    'nothing_fits' => 'No entry matches the search and the filters', 'show_all' => 'Reset search and filters',
    // N9c (G18): the button of the bulk actions names the selection; :count is filled in by the browser.
    'bulk_actions_for' => 'Actions for 1 :one|Actions for :count :many', 'bulk_record' => 'entry', 'bulk_records' => 'entries', 'registration' => 'registration', 'registrations' => 'registrations',
    'titles' => [
        'groups' => 'Groups, rooms, duties', 'figures' => 'Figures for the team meeting', 'participants' => 'Participants', 'attendance' => 'Attendance list (to sign)', 'contacts' => 'Contacts', 'bus' => 'Bus list', 'not_on_bus' => 'Not on the bus', 'birthdays' => 'Birthdays during the event', 'answers' => 'Answers (e.g. how people travel)',
        'missing' => 'Forms still missing', 'emergency' => 'Emergency contacts', 'kitchen' => 'Kitchen', 'medical' => 'Medical needs', 'medication' => 'Medication',
        'insurance' => 'Insurance', 'swimmers' => 'Swimmers', 'consents' => 'Consents', 'changes' => 'Changes since the last event',
        'event_members' => 'Members for the duration of the event', // V3: who became a member for the duration and who consented when
    ],
    // N11 (S1): lists an organisation puts together itself, for every event
    'own' => [
        'create' => 'New own list', 'edit' => 'Edit list', 'edit_heading' => 'Edit “:name”', 'delete' => 'Delete list', 'delete_heading' => 'Delete “:name”',
        'delete_hint' => 'The list disappears from all events. Fields and answers stay.',
        'intro' => 'Every event has the list from then on, each with its own participants.',
        'name' => 'Name of the list', 'name_example' => 'e.g. Driving licence, Instruments, Kitchen',
        'columns' => 'Columns', 'columns_hint' => 'In this order; drag a column to its place. Questions of a registration appear only at events that ask them.',
        'column' => 'Column', 'choose_column' => 'Choose a column', 'add_column' => 'Add a column', 'unknown' => 'There is no column “:column” (any more).',
        'guardian_phone' => 'Phone of the legal guardian',
        'groups' => ['person' => 'Person', 'registration' => 'Registration', 'fields' => 'Custom fields', 'form_person' => 'Form “:form”', 'form_registration' => 'Questions of the registration “:form”', 'off' => 'Switched off at the moment'],
        'kind' => 'Who is on the list', 'kinds' => ['all' => 'Everybody who takes part', 'participant' => 'Only participants', 'team' => 'Only the team'],
        'only_filled' => 'Only people with something to report', 'only_filled_hint' => 'Who has nothing to report is not on the list. Who has not answered yet stays on it with “Still missing”.',
        'confidential' => 'Confidential', 'confidential_hint' => 'Only who may see health data sees the list; every view and every export is in the audit log.',
        'confidential_because' => 'Confidential by itself, because of: :columns.',
        'must_be_confidential' => 'Answers from a form with health data are seen only by who may see health data. Tick “Confidential”.',
        'created' => 'The list “:name” has been created.', 'not_for_you' => 'It is confidential: you see it only with the right to health data.', 'deleted' => 'The list “:name” has been deleted.',
        'nothing_asked' => 'Nothing of this is asked at this event.', 'nothing_to_report' => 'Nobody has anything to report.',
        'open' => '{1} One person has not answered everything yet (“Still missing”).|[2,*] :count people have not answered everything yet (“Still missing”).',
        'not_asked' => '{1} One person is not on the list: none of these questions is for them.|[2,*] :count people are not on the list: none of these questions is for them.',
    ],
    // N11: a list without a basis in the event, and one without rows, say why.
    'not_here' => ['bus' => 'No bus is booked for this event.', 'groups' => 'This event is not divided into groups, rooms or duties.', 'answers' => 'Nobody is asked anything: the registration has no questions, and there is no form without health data.', 'missing' => 'No form is asked for for events.', 'emergency' => 'Nobody is asked for emergency contacts, and nobody has any.', 'changes' => 'Nobody was at an earlier event, or there is no form with health data.', 'event_members' => 'No role of this event makes anybody a member for its duration.'],
    'nothing' => ['bus' => 'Nobody takes the bus.', 'not_on_bus' => 'Everybody takes the bus.', 'groups' => 'Nobody has a place yet.', 'birthdays' => 'Nobody has a birthday during the event, as far as the date of birth is known.', 'missing' => 'No form is missing.', 'changes' => 'No answer has changed since the last event.', 'event_members' => 'Nobody takes part in such a role.'],
    'nobody' => 'Nobody takes part yet. Listed is who is registered or confirmed, or took part.', 'nobody_in_role' => 'Nobody takes part in this role.',
    'remind' => 'Send reminder', 'remind_families' => 'Remind the selected (or their legal guardians)', 'remind_families_without_children' => 'Remind the selected',
    'remind_confirm' => 'Send a reminder to the selected or their legal guardians?', 'remind_confirm_without_children' => 'Send a reminder to the selected?', 'reminded' => ':sent reminders sent, :skipped skipped (already reminded today or no e-mail address).',
    'total' => 'Total', 'returning' => 'Were there before', 'new' => 'New',
    'custom_fields' => 'Custom fields as columns',
    // 0.49: the event folder of a larger camp in the background (review 0.48 / 1A)
    'folder_jobs' => [
        'start' => 'Make event folder',
        'start_again' => 'Make it again',
        'hint' => 'More than :max participants: the event folder is made in the background in blocks of :max and joined into one file. This page shows how far it is; the bell at the top tells you when it is ready, also on another page.',
        'started' => 'The event folder with :count participants is being made in the background (:blocks blocks).',
        'started_hint' => 'Keep this page open and it is ready sooner; otherwise the cron job goes on with it. The bell at the top tells you when you can download it.',
        'running' => 'Event folder is being made … (block :block of :blocks)',
        'done' => 'Ready: :count pages of :people participants. The file is deleted on :until.',
        'without_sheet' => '{1} (1 participant without a safety sheet has no page)|[2,*] (:count participants without a safety sheet have no page)',
        'failed' => 'The event folder could not be made.',
        'download' => 'Download event folder',
        'expired' => 'The file was deleted after a day – make the event folder again.',
        'too_large' => 'More than :max participants: the event folder is made in the background under “Lists” of the event.',
        'none' => 'Nobody takes part in this event: there is no event folder.',
        'no_sheets' => 'No participant has a safety sheet: the event folder has no page.',
        'notify_done' => 'Event folder ready: :event, :count pages – download',
        'notify_failed' => 'The event folder :event could not be made – see “Lists”',
        'errors' => [
            'event' => 'The event of this event folder was deleted.',
            'token_scope' => 'The API token that started this event folder may not read health data any more.',
            'starter' => 'The person who started this event folder may not see the safety data of the event any more.',
            'anonymised' => 'A person of this event folder was anonymised; make the event folder again.',
        ],
    ],
];
