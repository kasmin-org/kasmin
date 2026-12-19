<?php

return [
    'timeline' => 'Timeline', 'timeline_type' => 'Show', 'timeline_all' => 'Everything', 'timeline_types' => ['registration' => 'Registrations', 'group' => 'Groups', 'mail' => 'Mails', 'finance' => 'Invoices and payments', 'form' => 'Forms', 'login' => 'Logins', 'data' => 'Changes of data'], 'timeline_joined' => 'Joined :group (:source)', 'timeline_left' => 'Left :group', 'timeline_paid' => ':amount paid for :number', 'login_link' => 'Send login link', 'login_link_sent' => 'Login link sent.',
    'duplicates' => 'Duplicate entries', 'no_duplicates' => 'No probable duplicate entries.', 'merge' => 'Merge', 'different' => 'Different people', 'keep' => 'Keep the record of', 'merged' => 'Merged.',
    'merge_hint' => 'Everything of the other record moves to the kept one: the legal guardian and children, emergency contacts, registrations, invoices, mails, forms. This cannot be undone.', 'merge_hint_without_children' => 'Everything of the other record moves to the kept one: emergency contacts, registrations, invoices, mails, forms. This cannot be undone.',
    'merge_guardians' => 'The two records have different legal guardians. Every child has exactly one: please end or change the guardianship of one of them first.',
    'merge_roles' => 'The other record has administrative roles. Remove them first, so a merge never gives more rights.', 'merge_invoiced' => 'Both records have an invoiced registration for the same event. Cancel one of them first.',
    'reasons' => ['name_birth' => 'Same name and date of birth', 'name' => 'Same name', 'sound_birth' => 'Similar name, same date of birth', 'mail' => 'Same e-mail address'],
    'children_switch' => [
        'use' => 'Use children and legal guardians',
        'use_hint' => 'Off, Kasmin is a plain club management: no legal guardians and no children in the portal, no sibling discount, no settings and automations for children; lists show the data of the person itself. It can be switched off only while nobody has a legal guardian.',
        'has_links' => '{1} One person still has a legal guardian. End this guardianship first.|[2,*] :count links child – legal guardian still exist. End them first (person page or REST/MCP).',
        'off' => 'Children and legal guardians are not used (global settings).',
    ],
    // N10 (18), N11 (S20): create content later (the same as "Club with children" and "Camp" in the installer).
    'children_content' => [
        'action' => 'Create children content',
        'confirm' => 'For clubs with children. Creates what is missing of it: the safety sheet (health insurance, food, allergies, medication, photos) with its mail templates, the lists Kitchen, Medical needs, Medication and Consents, the membership type "Child" and the event template "Event for children". What exists stays as it is.',
    ],
    'camp_content' => [
        'action' => 'Create camp content',
        'confirm' => 'For camps. Creates what is missing of it: the children content, the questions of the safety sheet about vaccinations, co-insurance and swimming with their lists, the membership type "Junior counsellor" and the event template "Camp" with roles by age, a deposit and the discount for siblings. What exists stays as it is, all answers as well.',
    ],
    'content' => [
        'submit' => 'Create', 'done' => 'Created', 'nothing' => 'Everything is there already; nothing was created.',
        'created' => [
            'forms' => '{1} one form|[2,*] :count forms', 'form_fields' => '{1} one question of the safety sheet|[2,*] :count questions of the safety sheet',
            'mail_templates' => '{1} one mail template|[2,*] :count mail templates', 'membership_types' => '{1} one membership type|[2,*] :count membership types',
            'event_templates' => '{1} one event template|[2,*] :count event templates', 'lists' => '{1} one list|[2,*] :count lists',
        ],
    ],
    'guardianship' => [
        'title' => 'Legal guardian', 'since' => 'since',
        'self' => 'A person cannot be its own legal guardian.', 'not_yourself' => 'Only administrators can make themselves the legal guardian of a child.', 'too_old' => 'The person is too old for a legal guardian.',
        'circle' => 'This person is a child of the person.',
        'taken' => 'The child already has a legal guardian (:name). Every child has exactly one; only the administration changes it, on the page of the child.',
        'add' => 'Set the legal guardian', 'add_child' => 'Add child', 'end' => 'End guardianship',
        'end_hint' => 'Ends today. Both stay people; the child then pays for itself until it gets a legal guardian again.',
        'change' => 'Change the legal guardian',
        'change_hint' => 'The guardianship so far ends yesterday, the new one runs from today. The child and its future invoices go to the new person; invoices already issued stay with the previous one. The change is in the audit log. Enter the other legal guardian as an emergency contact of the child.',
        'none' => 'No legal guardian.', 'no_children' => 'No children.',
    ],
    'payer' => ['credit_of' => 'Credit of'],
    'emergency' => ['singular' => 'emergency contact', 'plural' => 'emergency contacts', 'add' => 'Add emergency contact', 'none' => 'No further emergency contacts.', 'hint' => 'The legal guardian is an emergency contact of its children anyway. Further contacts (e.g. the other legal guardian) apply to the person and to its children.'],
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
        'allow_early_warning' => 'The person is :age; the settings allow an own login only from :minimum. This differs from the global setting – allow it only on purpose. The person logs in with its own login address; the legal guardian keeps seeing everything.',
        'early_allowed' => 'The person may log in before the minimum age.', 'early_not_needed' => 'The person has reached the minimum age (:minimum) already.',
        'withdraw_early' => 'Withdraw the early login', 'withdraw_early_hint' => 'Until the minimum age, the person can no longer log in and is logged out everywhere.',
        'early_withdrawn' => 'The early login is withdrawn.', 'early_since' => 'May log in before the minimum age (since :date)',
    ],
    'country_invalid' => '":code" is not a valid country code (ISO 3166-1, two letters, e.g. AT – Austria).',
    'contacts_moved' => [
        'note' => 'Removed with the update to one e-mail address and one mobile number per person (:date):',
        'email' => 'E-mail', 'mobile' => 'Phone',
        'merged' => 'Not taken over when merging with #:id (:date):',
    ],
    'merge_contacts_hint' => 'One e-mail address and one mobile number stay (chosen below); what does not stay is then in the notes of the person. An address of the other record only comes along when it is chosen below.',
    'merge_email_hint' => 'The address is the login. Without a choice the kept record keeps its own; the other one goes into the notes.',
    'merge_confirmed_address' => 'The address :address of the kept record is confirmed; only the person changes it (in the portal). Please keep this address.',
];
