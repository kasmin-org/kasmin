<?php

return [
    'token' => 'API token', 'tokens' => 'API tokens', 'name' => 'Name', 'user' => 'Acts for', 'scopes' => 'Permissions (scopes)',
    'last_used' => 'Last used', 'expires' => 'Expires', 'never' => 'never', 'revoked' => 'Revoked', 'revoke' => 'Revoke',
    'create' => 'Create token', 'create_hint' => 'The token acts for you with the permissions selected here. Give each integration or AI assistant its own token and only the permissions it needs.',
    'mcp' => 'May be used by AI assistants (MCP)', 'mcp_hint' => 'Limited by the setting "AI processing allowed" – in the REST API as via MCP. A token for AI assistants also needs approvals:decide to give roles, lock logins, give IBANs or change approvals, and it never creates webhooks.',
    'safety_data' => 'Health and safety data', 'safety_data_hint' => 'Only with this switch do the scopes health:read and health:write count (safety sheet, emergency contacts, confidential lists). For a token of AI assistants, also only while "AI processing allowed" is "All data".',
    'interface_only' => 'These settings are changed only in the admin interface: :keys.',
    'account_group_missing' => 'The group is missing: every account is in a group of its type. Groups of the type :type: :groups.',
    'amount_decimals' => 'The field :attribute is an amount with at most two decimal places (whole cents); :value is not rounded.',
    'created' => 'Token created', 'created_hint' => 'Copy it now – it is shown only this once:',
    'scope_help' => [
        'people:read' => 'read people, legal guardians, roles, duplicates and public forms', 'people:write' => 'create and change people, legal guardians and memberships, merge duplicates, decide applications',
        'events:read' => 'read events and participants', 'events:write' => 'create and change events, register, change participations, offer places, prices, rounds, documents, templates, groups and rooms',
        'finance:read' => 'read invoices, payments, refunds and the invoice archive', 'finance:write' => 'record and assign payments, issue, send and cancel invoices, settle refunds, costs of events (releasing money also needs approvals:decide)',
        'finance:sepa' => 'SEPA files of payouts and supplier payments (with finance:write and approvals:decide; careful)',
        'mail:read' => 'read mail templates, mail log and sender profiles', 'mail:write' => 'change templates, send mails',
        'automations:read' => 'read automations and runs, dry runs', 'automations:run' => 'start runs (as approval requests)', 'automations:write' => 'change automations: mode, trigger, approvers (careful)',
        'approvals:decide' => 'decide approvals, release money (approve and pay out expense claims, pay supplier invoices) (careful)', 'import:write' => 'import and roll back',
        'audit:read' => 'read the audit log, consents and deletion requests, export the data of a person', 'health:read' => 'read health and safety data (careful)', 'health:write' => 'change health and safety data; the legal guardians confirm them (careful)', 'settings:write' => 'change settings, sender profiles and webhooks (careful)',
        'roles:write' => 'give and take roles, except administrator (careful)', 'privacy:write' => 'anonymise people – cannot be undone (careful)',
        'logins:write' => 'lock the login of a person and lift the lock (emergency action, careful)',
    ],
    // 02e: the grid of the dialog "Create token" (areas × read / write / admin), presets and the summary in plain words.
    'grid' => [
        'label' => 'Permissions by area', 'hint' => 'Writing includes reading, admin includes both. Unticking reading removes writing and admin. "Show single permissions" lists the scopes of an area.',
        'area' => 'Area', 'columns' => ['read' => 'Read', 'write' => 'Write', 'admin' => 'Admin'], 'global' => 'Global / everything',
        'global_hint' => 'Sets the column in every area – never health data or SEPA files: tick those on their own.',
        'all_of_area' => 'All of :area', 'details' => 'Show single permissions', 'hide' => 'Hide single permissions',
        'presets' => 'Fill in from a preset', 'preset' => ['read_only' => 'Read only', 'website' => 'Website (public dates and forms)', 'assistant' => 'AI assistant'],
        'preset_hint' => ['read_only' => 'Reads people, events, accounting, mails, automations and the audit log; changes nothing.', 'website' => 'Public dates and forms work without a token; this one also reads the events (e.g. places left). Nothing else.', 'assistant' => 'Reads people, events, accounting, mails and automations, starts runs as approval requests, and may be used by AI assistants (MCP). No health data, no SEPA files, no changes.'],
        'areas' => ['people' => 'People', 'events' => 'Events', 'health' => 'Safety sheet / health data', 'mail' => 'Communication', 'finance' => 'Accounting', 'automations' => 'Automations', 'administration' => 'Administration'],
        'warnings' => [
            'health' => 'Health data are especially protected: tick them only if the other system really needs them. Every read is logged, and they are never set with "Global / everything".',
            'finance' => 'Admin = SEPA files, which pay out money: only for tokens a person controls, never with "Global / everything". Releasing money also needs approvals:decide (Automations, Admin).',
        ],
        'verbs' => [
            'people:read' => 'read', 'people:write' => 'create and change', 'import:write' => 'import', 'logins:write' => 'lock logins', 'privacy:write' => 'anonymise',
            'events:read' => 'read', 'events:write' => 'create and change, register',
            'health:read' => 'see health and safety data', 'health:write' => 'change health and safety data',
            'mail:read' => 'read', 'mail:write' => 'change templates and send mails',
            'finance:read' => 'read', 'finance:write' => 'book, issue invoices, record payments', 'finance:sepa' => 'make SEPA files',
            'automations:read' => 'read', 'automations:write' => 'change', 'automations:run' => 'start runs (as approval requests)', 'approvals:decide' => 'decide approvals and release money',
            'audit:read' => 'read the audit log', 'settings:write' => 'change settings and webhooks', 'roles:write' => 'give and take roles',
        ],
        'summary' => [
            'title' => 'Summary', 'nothing' => 'No permission ticked yet – the token could do nothing.', 'may' => 'This token may:',
            'no_health' => 'It may not see any health data.', 'no_sepa' => 'It may not make SEPA files.',
            'mcp' => 'It may be used by AI assistants (MCP).', 'no_mcp' => 'It may not be used by AI assistants (MCP).',
        ],
        'required' => 'Tick at least one permission.',
    ],
];
