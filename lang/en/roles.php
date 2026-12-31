<?php

return [
    'role' => 'Role', 'roles' => 'Roles', 'assign' => 'Assign role', 'from' => 'From', 'until' => 'Until', 'ends' => 'Valid until', 'no_end' => 'The role applies until you remove it or enter an end.', 'is_admin' => 'Access to the admin interface', 'admin_short' => 'Admin', 'permissions' => 'Permissions', 'none' => 'No access', 'everything' => 'Everything',
    'levels' => ['view' => 'View', 'edit' => 'Edit'],
    'areas' => ['people' => 'People and groups', 'events' => 'Events and participants', 'forms' => 'Forms', 'finance' => 'Finance', 'mailings' => 'Mailings and mail log', 'automations' => 'Automations', 'settings' => 'Settings', 'privacy' => 'Privacy and consents', 'health' => 'Health data', 'audit' => 'Audit log'],
    'audit_hint' => 'The role sees the entries of the areas it may see: who sees the finance sees its log; *Login and security* and *Settings and system* belong to the settings. A role for its own events only sees the changes of the registrations of its events. Administrators see everything.',
    'contact_protected' => 'Only administrators can change the e-mail address of a person with an administrative role.', 'only_administrators' => 'Only administrators can assign roles.', 'last_administrator' => 'The last administrator cannot be removed.',
    'one_administrator' => 'There is only one administrator. Please name a second one, so that the organisation does not depend on one person.',
    'scope' => 'Counts for', 'scopes' => ['all' => 'Everything', 'own' => 'Own events only'], 'scope_hint' => 'Own events: events the person takes part in as team member (confirmed by the team) or was assigned to, for some time after the end: the number of days is set under Administration → Organisation (180 unless changed). All other areas are closed.', 'event_hint' => 'Empty = events the person takes part in as team member.',
];
