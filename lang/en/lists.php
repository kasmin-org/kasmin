<?php

return [
    'title' => 'Lists', 'list' => 'List', 'no' => 'No.', 'name' => 'Name', 'phone' => 'Phone', 'email' => 'E-mail', 'date' => 'Date', 'turns' => 'Turns',
    'form' => 'Form', 'field' => 'Field', 'new_value' => 'New value', 'outward' => 'Outward', 'return' => 'Return', 'empty' => 'No entries.',
    'confidential' => 'Confidential', 'confidential_hint' => 'Confidential – views and exports are logged.', 'changed' => 'Changed since the last event', 'folder' => 'Camp folder',
    'views' => 'Views', 'view' => 'View', 'save_view' => 'Save this view', 'share_view' => 'Visible to everyone with access to this page', 'delete_view' => 'Delete a view', 'view_saved' => 'View saved.', 'export' => 'Export', 'too_many' => ':count entries are too many for this export (at most :limit). Please filter first.', 'age_at' => 'Age at', 'event_status' => 'Status at an event',
    'titles' => [
        'groups' => 'Groups, rooms, duties', 'cars' => 'Travel by car', 'figures' => 'Figures for the team meeting', 'participants' => 'Participants', 'attendance' => 'Attendance list (to sign)', 'contacts' => 'Contacts', 'bus' => 'Bus list', 'birthdays' => 'Birthdays during the event', 'answers' => 'Answers (e.g. T-shirt sizes)',
        'missing' => 'Safety sheets still missing', 'emergency' => 'Emergency contacts', 'kitchen' => 'Kitchen', 'medical' => 'Medical needs', 'medication' => 'Medication',
        'insurance' => 'Insurance', 'swimmers' => 'Swimmers', 'consents' => 'Consents', 'changes' => 'Changes since the last event',
        'event_members' => 'Members for the duration of the event', // V3: who became a member for the duration and who consented when
    ],
    'remind' => 'Send reminder', 'remind_families' => 'Remind selected families', 'remind_confirm' => 'Send a reminder to the selected families?', 'reminded' => ':sent reminders sent, :skipped skipped (already reminded today or no e-mail address).',
    'total' => 'Total', 'returning' => 'Were there before', 'new' => 'New',
    'custom_fields' => 'Custom fields as columns',
    // 0.48: the camp folder needs 256 MB (review 0.45 / 5)
    'folder_unavailable' => 'Not available: the PHP memory limit (memory_limit) is :mb MB, :needed MB are needed',
    'folder_docs' => 'Why?',
];
