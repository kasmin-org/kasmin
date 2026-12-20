<?php

return [
    'role' => 'Role', 'roles' => 'Roles', 'assign' => 'Assign role', 'from' => 'From', 'until' => 'Until', 'is_admin' => 'Access to the admin interface', 'admin_short' => 'Admin', 'permissions' => 'Permissions', 'none' => 'No access', 'everything' => 'Everything',
    'levels' => ['view' => 'View', 'edit' => 'Edit'],
    'areas' => ['people' => 'People and groups', 'events' => 'Events and participants', 'forms' => 'Forms', 'finance' => 'Finance', 'mailings' => 'Mailings and mail log', 'mail_settings' => 'Mail accounts and senders', 'automations' => 'Automations', 'settings' => 'Settings', 'privacy' => 'Privacy and consents', 'health' => 'Health data', 'audit' => 'Audit log'],
    'audit_scope' => 'Audit log: categories', 'audit_scopes' => ['all' => 'All categories', 'selected' => 'Selected categories'],
    'audit_categories' => 'Categories of the audit log', 'audit_scope_hint' => 'Entries of the other categories are not shown to the role – in the audit log, its exports and REST/MCP. Administrators always see all.',
    'contact_protected' => 'Only administrators can change the e-mail address of a person with an administrative role.', 'only_administrators' => 'Only administrators can assign roles.', 'last_administrator' => 'The last administrator cannot be removed.',
    'one_administrator' => 'There is only one administrator. Please name a second one, so that the organisation does not depend on one person.',
    'scope' => 'Counts for', 'scopes' => ['all' => 'Everything', 'own' => 'Own events only'], 'scope_hint' => 'Own events: events the person takes part in as team member (confirmed by the team) or was assigned to, for some time after the end: the number of days is set under Administration → Organisation (180 unless changed). All other areas are closed.', 'event_hint' => 'Empty = events the person takes part in as team member.',
];
