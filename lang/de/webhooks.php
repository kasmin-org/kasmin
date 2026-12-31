<?php

return [
    'singular' => 'Webhook', 'plural' => 'Webhooks', 'name' => 'Name', 'events' => 'Ereignisse', 'active' => 'Aktiv',
    'url_hint' => 'Nur HTTPS. Kasmin sendet einen POST mit JSON und den Headern X-Kasmin-Event, X-Kasmin-Delivery, X-Kasmin-Timestamp und X-Kasmin-Signature (sha256=HMAC über „Zeitstempel.Body“ mit dem Geheimnis).',
    'secret_title' => 'Signatur-Geheimnis', 'secret_hint' => 'Im empfangenden System hinterlegen – es wird nur dieses eine Mal angezeigt:',
    'new_secret' => 'Neues Geheimnis', 'new_secret_hint' => 'Das alte Geheimnis gilt sofort nicht mehr.',
    'delivery' => 'Zustellung', 'deliveries' => 'Zustellungen', 'time' => 'Zeit', 'event' => 'Ereignis', 'status' => 'Status', 'attempts' => 'Versuche', 'error' => 'Fehler', 'retry' => 'Erneut senden',
    'switch' => [
        'use' => 'Webhooks verwenden',
        'use_hint' => 'Für Vereine, die Kasmin mit anderen Programmen verbinden, z. B. n8n oder Zapier: Kasmin ruft deren Adresse auf, wenn etwas passiert. Eingeschaltet erscheint unter Administration die Seite „Webhooks“.',
        'off' => '{1} Der eingerichtete Webhook bekommt dann nichts mehr. Er bleibt gespeichert; was passiert, solange Webhooks aus sind, wird später nicht nachgeholt.|[2,*] Die :count eingerichteten Webhooks bekommen dann nichts mehr. Sie bleiben gespeichert; was passiert, solange Webhooks aus sind, wird später nicht nachgeholt.',
        'in_automations' => '{1} Die Automatisierung :names ruft einen Webhook auf. Schalten Sie sie aus oder nehmen Sie den Schritt heraus, dann lassen sich Webhooks ausschalten.|[2,*] Diese :count Automatisierungen rufen einen Webhook auf: :names. Schalten Sie sie aus oder nehmen Sie den Schritt heraus, dann lassen sich Webhooks ausschalten.',
        'name' => '„:name“',
        'step' => 'Webhooks sind ausgeschaltet: Dieser Schritt tut nichts, und die Automatisierung lässt sich damit nicht aktivieren.',
        'automation' => 'Webhooks sind ausgeschaltet. Einschalten kann sie die Administration in den Globalen Einstellungen → Technik („Webhooks verwenden“).',
        'off_api' => 'Webhooks sind ausgeschaltet („Webhooks verwenden“ in den Globalen Einstellungen → Technik, use_webhooks in PATCH /settings).',
    ],
];
