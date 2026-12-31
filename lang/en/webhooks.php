<?php

return [
    'singular' => 'Webhook', 'plural' => 'Webhooks', 'name' => 'Name', 'events' => 'Events', 'active' => 'Active',
    'url_hint' => 'HTTPS only. Kasmin sends a POST with JSON and the headers X-Kasmin-Event, X-Kasmin-Delivery, X-Kasmin-Timestamp and X-Kasmin-Signature (sha256=HMAC of "timestamp.body" with the secret).',
    'secret_title' => 'Signing secret', 'secret_hint' => 'Store it in the receiving system – it is shown only this once:',
    'new_secret' => 'New secret', 'new_secret_hint' => 'The old secret stops working at once.',
    'delivery' => 'Delivery', 'deliveries' => 'Deliveries', 'time' => 'Time', 'event' => 'Event', 'status' => 'Status', 'attempts' => 'Attempts', 'error' => 'Error', 'retry' => 'Send again',
    'switch' => [
        'use' => 'Use webhooks',
        'use_hint' => 'For organisations that connect Kasmin with other programs, e.g. n8n or Zapier: Kasmin calls their address when something happens. Switched on, the page “Webhooks” appears under Administration.',
        'off' => '{1} The webhook you have set up gets nothing any more. It stays stored; what happens while webhooks are off is not sent later.|[2,*] The :count webhooks you have set up get nothing any more. They stay stored; what happens while webhooks are off is not sent later.',
        'in_automations' => '{1} The automation :names calls a webhook. Switch it off or take out the step, then webhooks can be switched off.|[2,*] These :count automations call a webhook: :names. Switch them off or take out the step, then webhooks can be switched off.',
        'name' => '“:name”',
        'step' => 'Webhooks are switched off: this step does nothing, and the automation cannot be activated with it.',
        'automation' => 'Webhooks are switched off. An administrator can switch them on in the global settings → Technical (“Use webhooks”).',
        'off_api' => 'Webhooks are switched off (“Use webhooks” in the global settings → Technical, use_webhooks in PATCH /settings).',
    ],
];
