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
    // Roles through groups (V17)
    'group_hint' => 'Everybody who is a member of this group has the role, as long as they are a member. The role administrator is never given to a group.',
    'group_description' => 'Everybody in this group has these roles while they are a member; whoever leaves the group loses them at once. Only administrators give and take them, and only administrators add and remove the members.',
    'group_no_administrator' => 'The role administrator cannot be given to a group: administrators are always assigned to the person.',
    'group_manual_only' => 'Roles can only be given to groups that are kept by hand, not to groups filled by rules or from an event.',
    'group_no_waitlist' => 'A group with a waitlist cannot have roles: whoever accepts a place would get the role without a decision of an administrator.',
    'group_event_own_only' => 'An event can only be chosen for roles that count for the own events.',
    'group_role_exists' => 'The group already has this role.', 'group_role_missing' => 'Role or group not found.',
    'group_keeps_manual' => 'This group has roles, so it stays a group kept by hand. Take its roles first to change the kind.',
    'group_keeps_no_waitlist' => 'This group has roles, so it cannot have a waitlist.',
    'group_members_protected' => 'This group gives its members roles: only administrators can add or remove members.',
    'via_groups' => 'Through groups: :roles', 'group_role' => 'role of the group', 'group_roles' => 'roles of the group',
];
