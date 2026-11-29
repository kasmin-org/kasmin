<?php

return [
    'timeline' => 'Timeline', 'timeline_type' => 'Show', 'timeline_all' => 'Everything', 'timeline_types' => ['registration' => 'Registrations', 'group' => 'Groups', 'mail' => 'Mails', 'finance' => 'Invoices and payments', 'form' => 'Forms', 'login' => 'Logins', 'data' => 'Changes of data'], 'timeline_joined' => 'Joined :group (:source)', 'timeline_left' => 'Left :group', 'timeline_paid' => ':amount paid for :number', 'login_link' => 'Send login link', 'login_link_sent' => 'Login link sent.',
    'duplicates' => 'Duplicates', 'no_duplicates' => 'No probable duplicates.', 'merge' => 'Merge', 'different' => 'Different people', 'keep' => 'Keep the record of', 'merged' => 'Merged.',
    'merge_hint' => 'Everything of the other record moves to the kept one: legal guardians and children, emergency contacts, registrations, invoices, mails, forms. This cannot be undone.',
    'merge_login_hint' => 'Its e-mail addresses move without the purpose “Login”: where the person logs in with one, give it again (person form).', 'merge_roles' => 'The other record has administrative roles. Remove them first, so a merge never gives more rights.', 'merge_invoiced' => 'Both records have an invoiced registration for the same event. Cancel one of them first.',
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
    'emergency' => ['singular' => 'emergency contact', 'plural' => 'emergency contacts', 'add' => 'Add emergency contact', 'none' => 'No further emergency contacts.', 'hint' => 'The legal guardians are emergency contacts of their children anyway. Further contacts apply to the person and to its children.'],
    'revoke_links' => 'Make links in mails invalid', 'revoke_links_hint' => 'All links in earlier mails to this person become invalid (e.g. when a mail was forwarded). The person can log in again at any time.',
    // The login of a person (0.34): who may log in, the emergency lock (V17), children before the minimum age (R26).
    'login' => [
        'status' => [
            'allowed' => 'May log in', 'anonymised' => 'No login: the person is anonymised', 'locked' => 'No login: locked by an administrator',
            'no_address' => 'No login: no e-mail address with the purpose "Login"', 'too_young' => 'No login yet: younger than the minimum age for an own login',
        ],
        'confirmed' => 'confirmed', 'not_confirmed' => 'not confirmed yet (with the first login)',
        'admin_address_by_token' => 'Login addresses of people with a role for the admin interface are given in the admin interface only, not with a token.',
        'address_taken' => 'Another person already logs in with :address. An address can be the login of one person only: remove the purpose "Login" here or at the other person.',
        'lock' => 'Lock the login for now', 'lock_submit' => 'Lock now', 'lock_reason' => 'Reason (in the audit log)',
        'lock_hint' => 'Emergency action, e.g. when somebody else got into the mailbox of the person or a login is misused. The person is logged out at once everywhere; links in mails, login codes, approval links and API tokens stop working. Until the lock is lifted, the person cannot log in. Copies of the data and the deletion go on by mail or letter.',
        'lock_reason_required' => 'A reason is required.', 'lock_self' => 'You cannot lock your own login.', 'lock_last_administrator' => 'This is the last administrator who can log in: the login cannot be locked.',
        'already_locked' => 'The login is locked already.', 'not_locked' => 'The login is not locked.', 'not_allowed' => 'You may not change this.',
        'locked' => 'The login of :name is locked; all sessions, links and tokens have ended.', 'locked_since' => 'Locked since :date',
        'unlock' => 'Lift the lock', 'unlock_hint' => 'The person can log in again with a new login link or code. Links and tokens that ended with the lock stay invalid.', 'unlock_note' => 'Note (in the audit log, optional)',
        'unlocked' => 'The lock of :name is lifted.',
        'allow_early' => 'Allow the login before the minimum age',
        'allow_early_warning' => 'The person is :age; the settings allow an own login only from :minimum. This differs from the global setting – allow it only on purpose. The person logs in with its own login address; the legal guardians keep seeing everything.',
        'early_allowed' => 'The person may log in before the minimum age.', 'early_not_needed' => 'The person has reached the minimum age (:minimum) already.',
        'withdraw_early' => 'Withdraw the early login', 'withdraw_early_hint' => 'Until the minimum age, the person can no longer log in and is logged out everywhere.',
        'early_withdrawn' => 'The early login is withdrawn.', 'early_since' => 'May log in before the minimum age (since :date)',
    ],
];
