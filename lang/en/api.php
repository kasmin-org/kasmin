<?php

return [
    'token' => 'API token', 'tokens' => 'API tokens', 'name' => 'Name', 'user' => 'Acts for', 'scopes' => 'Permissions (scopes)',
    'last_used' => 'Last used', 'expires' => 'Expires', 'never' => 'never', 'revoked' => 'Revoked', 'revoke' => 'Revoke',
    'create' => 'Create token', 'create_hint' => 'The token acts for you with the permissions selected here. Give each integration or AI assistant its own token and only the permissions it needs.',
    'mcp' => 'May be used by AI assistants (MCP)', 'mcp_hint' => 'Limited by the setting "AI processing allowed" – in the REST API as via MCP. A token for AI assistants also needs approvals:decide to give roles, lock logins, give IBANs or change approvals, and it never creates webhooks.',
    'safety_data' => 'Health and safety data', 'safety_data_hint' => 'Only with this switch do the scopes health:read and health:write count (safety sheet, emergency contacts, confidential lists). For a token of AI assistants, also only while "AI processing allowed" is "All data".',
    'interface_only' => 'These settings are changed only in the admin interface: :keys.',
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
];
