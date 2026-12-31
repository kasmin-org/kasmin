<?php

// Switches that take effect at once, and active switches in tables.
return [
    'section' => 'On and off',
    'section_hint' => 'These switches take effect at once: saved when flipped, with “Undo” for a few seconds.',
    'saved_on' => 'Switched on and saved',
    'saved_off' => 'Switched off and saved',
    'undo' => 'Undo',
    'undone' => 'Undone',
    'changed_since' => 'It was changed again meanwhile and stays as it is now.',
    'menu_later' => 'The menu follows once you have saved your other changes on this page.',
    'refused' => 'Not changed',
    'confirm_on' => 'Switch on?',
    'confirm_off' => 'Switch off?',
    'switch_on' => 'Switch on',
    'switch_off' => 'Switch off',
    'values_on' => 'Switch on',
    'values_change' => 'Change',
    'save' => 'Save',
    'change' => 'change',
    'accounting' => [
        'on' => 'Kasmin then keeps the accounts: periods, bookings, expense claims, suppliers, fixed assets, reports and their settings appear in the menu Finance. If periods exist already, the documents from their start are booked.',
        'off' => 'Kasmin then only invoices: the pages of the accounting disappear from the menu and can no longer be reached through the REST API and MCP either. Switching off is possible only while nothing is booked.',
    ],
    'cost_centers' => [
        'on' => 'A cost centre counts from the day it is chosen: what is booked already stays on the standard cost centre. It is easiest to switch on at the beginning of a period. Older bookings can be ticked in the list of bookings and set to another cost centre with "Change".',
        'off' => 'Everything is then booked to the standard cost centre; the page Cost centres and the field cost centre disappear. Possible only with one cost centre that carries its result and without funds.',
    ],
    'balance_sheet' => ['on' => 'What is booked for later events in open periods already is deferred in the coming night: it then counts only in the period of the event. Closed periods stay as they are.'],
    'four_eyes' => [
        'off' => 'A single person can then approve expense claims again, and take back a payout from the cash box alone.',
    ],
    'children' => [
        'on' => 'Children and legal guardians are then used: people can have legal guardians, the portal shows the children, their settings appear.',
        'off' => 'Every person then signs up on their own; the pages and fields for children and legal guardians disappear. Possible only while nobody has a running legal guardian.',
        'email' => 'The e-mail address is then no longer required, because children often have none of their own.',
    ],
    'retention' => [
        'after_years' => '{1} after :count year|[2,*] after :count years',
        'after_days' => '{0} in the night after the payout|{1} at the latest after :count day|[2,*] at the latest after :count days',
        'receipts_off' => 'Receipt files are then kept for good. Nothing is deleted.',
        'ibans_off' => 'IBAN copies of paid expense claims are then kept for good. Nothing is deleted.',
        'invalid' => 'Please enter a whole number in the allowed range.',
    ],
    'proxy' => [
        'off' => 'Kasmin then trusts no headers of a proxy and sees the address of the proxy as that of the visitors. Switch it off only when Kasmin no longer runs behind a proxy.',
    ],
    'newsletter' => [
        'form' => 'sign-up form “:form”',
        'off' => 'No newsletter goes out then, and nobody is asked for it any more. The list of subscribers stays.',
    ],
    'mail_test' => [
        'address' => 'everything to :address',
        'off' => 'All mails then go to their recipients again – sign-in links too.',
    ],
    'off_api' => [
        'cost_centers' => 'Cost centres are switched off (“Use cost centres” in the settings of the accounting).',
        'funds' => 'Funds are switched off (“Use funds” in the settings of the accounting).',
        'children' => 'Children and legal guardians are switched off (“Use children and legal guardians” in the global settings, use_children in PATCH /settings).',
    ],
    'elsewhere' => ['title' => 'Further functions', 'hint' => 'What you switch on and off on other pages. A click leads to the switch.'],
    'state' => ['on' => 'on', 'off' => 'off'],
    'column' => [
        'on' => '“:name” activated',
        'off' => '“:name” deactivated',
        'required_on' => '“:name” is now required',
        'required_off' => '“:name” is now optional',
    ],
    'public_form' => [
        'heading' => 'Deactivate the public form?',
        'text' => '{1} “:name” has :count submission. Deactivated, it can no longer be reached at its address; whoever has a link to it sees a notice. The submissions stay.|[2,*] “:name” has :count submissions. Deactivated, it can no longer be reached at its address; whoever has a link to it sees a notice. The submissions stay.',
        'submit' => 'Deactivate',
    ],
];
