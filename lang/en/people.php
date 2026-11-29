<?php

return [
    'timeline' => 'Timeline', 'timeline_type' => 'Show', 'timeline_all' => 'Everything', 'timeline_types' => ['registration' => 'Registrations', 'group' => 'Groups', 'mail' => 'Mails', 'finance' => 'Invoices and payments', 'form' => 'Forms', 'login' => 'Logins', 'data' => 'Changes of data'], 'timeline_joined' => 'Joined :group (:source)', 'timeline_left' => 'Left :group', 'timeline_paid' => ':amount paid for :number', 'login_link' => 'Send login link', 'login_link_sent' => 'Login link sent.',
    'duplicates' => 'Duplicates', 'no_duplicates' => 'No probable duplicates.', 'merge' => 'Merge', 'different' => 'Different people', 'keep' => 'Keep the record of', 'merged' => 'Merged.',
    'merge_hint' => 'Everything of the other record moves to the kept one: legal guardians and children, emergency contacts, registrations, invoices, mails, forms. This cannot be undone.',
    'merge_roles' => 'The other record has administrative roles. Remove them first, so a merge never gives more rights.', 'merge_invoiced' => 'Both records have an invoiced registration for the same event. Cancel one of them first.',
    'reasons' => ['name_birth' => 'Same name and date of birth', 'name' => 'Same name', 'sound_birth' => 'Similar name, same date of birth', 'mail' => 'Same e-mail address, similar first name'],
    'children_switch' => [
        'title' => 'Children and legal guardians', 'use' => 'Use children and legal guardians',
        'intro' => 'For clubs with children: legal guardians register their children, pay for them and see them in the portal; siblings get the sibling discount.',
        'use_hint' => 'Off, Kasmin is a plain club management: no legal guardians and no children in the portal, no sibling discount, no settings and automations for children; lists show the data of the person itself. It can be switched off only while nobody has a legal guardian.',
        'has_links' => '{1} One person still has a legal guardian. End this guardianship first.|[2,*] :count links child – legal guardian still exist. End them first (person page or REST/MCP).',
        'off' => 'Children and legal guardians are not used (global settings).',
    ],
    'guardianship' => [
        'self' => 'A person cannot be its own legal guardian.', 'too_old' => 'The person is too old for legal guardians.',
        'circle' => 'This person is a child of the person.', 'full' => 'The child already has :max legal guardians, the highest number (Administration → Organisation).',
        'add' => 'Add legal guardian', 'add_child' => 'Add child', 'end' => 'End guardianship', 'end_hint' => 'Ends today. Both stay people; if this legal guardian paid for the child, the next one pays.',
        'none' => 'No legal guardians.', 'no_children' => 'No children.',
    ],
    'payer' => ['label' => 'Pays', 'make' => 'Pays from now on', 'not_a_guardian' => 'Only a legal guardian of the child can pay for it.', 'credit_of' => 'Credit of'],
    'emergency' => ['add' => 'Add emergency contact', 'none' => 'No further emergency contacts.', 'hint' => 'The legal guardians are emergency contacts of their children anyway. Further contacts apply to the person and to its children.'],
    'revoke_links' => 'Make links in mails invalid', 'revoke_links_hint' => 'All links in earlier mails to this person become invalid (e.g. when a mail was forwarded). The person can log in again at any time.',
];
