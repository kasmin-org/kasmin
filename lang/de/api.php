<?php

return [
    'token' => 'API-Token', 'tokens' => 'API-Tokens', 'name' => 'Name', 'user' => 'Handelt für', 'scopes' => 'Berechtigungen (Scopes)',
    'last_used' => 'Zuletzt verwendet', 'expires' => 'Läuft ab', 'never' => 'nie', 'revoked' => 'Widerrufen', 'revoke' => 'Widerrufen',
    'create' => 'Token erstellen', 'create_hint' => 'Das Token handelt in Ihrem Namen mit den hier gewählten Berechtigungen. Geben Sie jeder Anbindung und jedem KI-Assistenten ein eigenes Token mit nur den nötigen Berechtigungen.',
    'mcp' => 'Darf von KI-Assistenten (MCP) verwendet werden', 'mcp_hint' => 'Begrenzt durch die Einstellung „KI-Verarbeitung erlaubt“ – in der REST-API wie über MCP. Ein Token für KI-Assistenten braucht außerdem approvals:decide, um Rollen zu vergeben, Anmeldungen zu sperren, IBANs einzutragen oder Freigaben zu ändern, und legt nie Webhooks an.',
    'safety_data' => 'Gesundheits- und Sicherheitsdaten', 'safety_data_hint' => 'Nur mit diesem Schalter zählen die Scopes health:read und health:write (Sicherheitsblatt, Notfallkontakte, vertrauliche Listen). Bei einem Token für KI-Assistenten außerdem nur, solange „KI-Verarbeitung erlaubt“ auf „Alle Daten“ steht.',
    'interface_only' => 'Diese Einstellungen werden nur in der Verwaltungsoberfläche geändert: :keys.',
    'amount_decimals' => 'Das Feld :attribute ist ein Betrag mit höchstens zwei Nachkommastellen (ganze Cent); :value wird nicht gerundet.',
    'created' => 'Token erstellt', 'created_hint' => 'Jetzt kopieren – es wird nur dieses eine Mal angezeigt:',
    'scope_help' => [
        'people:read' => 'Personen, Erziehungsberechtigte, Rollen, Dubletten und öffentliche Formulare lesen', 'people:write' => 'Personen, Erziehungsberechtigte und Mitgliedschaften anlegen und ändern, Dubletten zusammenführen, Bewerbungen entscheiden',
        'events:read' => 'Veranstaltungen und Teilnehmende lesen', 'events:write' => 'Veranstaltungen anlegen und ändern, anmelden, Teilnahmen ändern, Plätze anbieten, Preise, Runden, Dokumente, Vorlagen, Gruppen und Zimmer',
        'finance:read' => 'Rechnungen, Zahlungen, Rückzahlungen und Rechnungsarchiv lesen', 'finance:write' => 'Zahlungen erfassen und zuordnen, Rechnungen ausstellen, senden und stornieren, Rückzahlungen erledigen, Kosten von Veranstaltungen (Geld freigeben braucht zusätzlich approvals:decide)',
        'finance:sepa' => 'SEPA-Dateien für Auszahlungen und Zahlungen an Lieferant:innen (mit finance:write und approvals:decide; Vorsicht)',
        'mail:read' => 'E-Mail-Vorlagen, Protokoll und Absenderprofile lesen', 'mail:write' => 'Vorlagen ändern, E-Mails senden',
        'automations:read' => 'Automatisierungen und Läufe lesen, Probeläufe', 'automations:run' => 'Läufe starten (als Freigabe-Anfrage)', 'automations:write' => 'Automatisierungen ändern: Modus, Auslöser, Freigebende (Vorsicht)',
        'approvals:decide' => 'Freigaben entscheiden, Geld freigeben (Auslagen freigeben und auszahlen, Eingangsrechnungen bezahlen) (Vorsicht)', 'import:write' => 'importieren und zurückrollen',
        'audit:read' => 'Audit-Protokoll, Einwilligungen und Löschanfragen lesen, Daten einer Person exportieren', 'health:read' => 'Gesundheits- und Sicherheitsdaten lesen (Vorsicht)', 'health:write' => 'Gesundheits- und Sicherheitsdaten ändern; die Erziehungsberechtigten bestätigen sie (Vorsicht)', 'settings:write' => 'Einstellungen, Absenderprofile und Webhooks ändern (Vorsicht)',
        'roles:write' => 'Rollen vergeben und entziehen, außer Administrator (Vorsicht)', 'privacy:write' => 'Personen anonymisieren – nicht umkehrbar (Vorsicht)',
        'logins:write' => 'Anmeldung einer Person sperren und die Sperre aufheben (Notfall-Aktion, Vorsicht)',
    ],
];
