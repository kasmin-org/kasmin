<?php

return [
    'token' => 'API-Token', 'tokens' => 'API-Tokens', 'name' => 'Name', 'user' => 'Handelt für', 'scopes' => 'Berechtigungen (Scopes)',
    'last_used' => 'Zuletzt verwendet', 'expires' => 'Läuft ab', 'never' => 'nie', 'revoked' => 'Widerrufen', 'revoke' => 'Widerrufen',
    'create' => 'Token anlegen', 'create_hint' => 'Das Token handelt in Ihrem Namen mit den hier gewählten Berechtigungen. Geben Sie jeder Anbindung und jedem KI-Assistenten ein eigenes Token mit nur den nötigen Berechtigungen.',
    'mcp' => 'Darf von KI-Assistenten (MCP) verwendet werden', 'mcp_hint' => 'Begrenzt durch die Einstellung „KI-Verarbeitung erlaubt“ – in der REST-API wie über MCP. Ein Token für KI-Assistenten braucht außerdem approvals:decide, um Rollen zu vergeben, Anmeldungen zu sperren, IBANs einzutragen oder Freigaben zu ändern, und legt nie Webhooks an.',
    'safety_data' => 'Gesundheits- und Sicherheitsdaten', 'safety_data_hint' => 'Nur mit diesem Schalter zählen die Scopes health:read und health:write (Sicherheitsblatt, Notfallkontakte, vertrauliche Listen). Bei einem Token für KI-Assistenten außerdem nur, solange „KI-Verarbeitung erlaubt“ auf „Alle Daten“ steht.',
    'interface_only' => 'Diese Einstellungen werden nur in der Verwaltungsoberfläche geändert: :keys.',
    'account_group_missing' => 'Die Gruppe fehlt: Jedes Konto liegt in einer Gruppe seiner Art. Gruppen der Art :type: :groups.',
    'amount_decimals' => 'Das Feld :attribute ist ein Betrag mit höchstens zwei Nachkommastellen (ganze Cent); :value wird nicht gerundet.',
    'created' => 'Token erstellt', 'created_hint' => 'Jetzt kopieren – es wird nur dieses eine Mal angezeigt:',
    'scope_help' => [
        'people:read' => 'Personen, Erziehungsberechtigte, Rollen, doppelte Einträge und öffentliche Formulare lesen', 'people:write' => 'Personen, Erziehungsberechtigte und Mitgliedschaften anlegen und ändern, doppelte Einträge zusammenführen, Bewerbungen entscheiden',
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
    // 02e: das Raster des Dialogs „Token erstellen“ (Bereiche × Lesen / Schreiben / Admin), Vorlagen und die Zusammenfassung in Klartext.
    'grid' => [
        'label' => 'Rechte nach Bereichen', 'hint' => 'Schreiben schließt Lesen ein, Admin beides. Wer Lesen abwählt, entfernt auch Schreiben und Admin. „Einzelrechte zeigen“ listet die Scopes eines Bereichs.',
        'area' => 'Bereich', 'columns' => ['read' => 'Lesen', 'write' => 'Schreiben', 'admin' => 'Admin'], 'global' => 'Global / Alles',
        'global_hint' => 'Setzt die Spalte in allen Bereichen – nie Gesundheitsdaten oder SEPA-Dateien: Diese kreuzen Sie einzeln an.',
        'all_of_area' => 'Alles in :area', 'details' => 'Einzelrechte zeigen', 'hide' => 'Einzelrechte ausblenden',
        'presets' => 'Aus einer Vorlage ausfüllen', 'preset' => ['read_only' => 'Nur lesen', 'website' => 'Website (öffentliche Termine und Formulare)', 'assistant' => 'KI-Assistent'],
        'preset_hint' => ['read_only' => 'Liest Personen, Veranstaltungen, Finanzen, E-Mails, Automationen und das Audit-Protokoll; ändert nichts.', 'website' => 'Öffentliche Termine und Formulare gehen ohne Token; dieser liest zusätzlich die Veranstaltungen (z. B. freie Plätze). Sonst nichts.', 'assistant' => 'Liest Personen, Veranstaltungen, Buchhaltung, E-Mails und Automationen, startet Läufe als Freigabe-Anfrage und darf von KI-Assistenten (MCP) verwendet werden. Keine Gesundheitsdaten, keine SEPA-Dateien, keine Änderungen.'],
        'areas' => ['people' => 'Personen', 'events' => 'Veranstaltungen', 'health' => 'Sicherheitsblatt / Gesundheitsdaten', 'mail' => 'Kommunikation', 'finance' => 'Finanzen', 'automations' => 'Automationen', 'administration' => 'Administration'],
        'warnings' => [
            'health' => 'Gesundheitsdaten sind besonders geschützt: Nur ankreuzen, wenn das andere System sie wirklich braucht. Jeder Zugriff wird protokolliert, und „Global / Alles“ setzt sie nie.',
            'finance' => 'Admin = SEPA-Dateien, mit denen Geld ausgezahlt wird: nur für Tokens, die eine Person kontrolliert, nie über „Global / Alles“. Geld freigeben braucht außerdem approvals:decide (Automationen, Admin).',
        ],
        'verbs' => [
            'people:read' => 'lesen', 'people:write' => 'anlegen und ändern', 'import:write' => 'importieren', 'logins:write' => 'Anmeldungen sperren', 'privacy:write' => 'anonymisieren',
            'events:read' => 'lesen', 'events:write' => 'anlegen und ändern, anmelden',
            'health:read' => 'Gesundheits- und Sicherheitsdaten sehen', 'health:write' => 'Gesundheits- und Sicherheitsdaten ändern',
            'mail:read' => 'lesen', 'mail:write' => 'Vorlagen ändern und E-Mails senden',
            'finance:read' => 'lesen', 'finance:write' => 'buchen, Rechnungen stellen, Zahlungen erfassen', 'finance:sepa' => 'SEPA-Dateien erstellen',
            'automations:read' => 'lesen', 'automations:write' => 'ändern', 'automations:run' => 'Läufe starten (als Freigabe-Anfrage)', 'approvals:decide' => 'Freigaben entscheiden und Geld freigeben',
            'audit:read' => 'Audit-Protokoll lesen', 'settings:write' => 'Einstellungen und Webhooks ändern', 'roles:write' => 'Rollen vergeben und entziehen',
        ],
        'summary' => [
            'title' => 'Zusammenfassung', 'nothing' => 'Noch kein Recht angekreuzt – der Token könnte nichts.', 'may' => 'Dieser Token darf:',
            'no_health' => 'Er darf keine Gesundheitsdaten sehen.', 'no_sepa' => 'Er darf keine SEPA-Dateien erstellen.',
            'mcp' => 'Er darf von KI-Assistenten (MCP) verwendet werden.', 'no_mcp' => 'Er darf nicht von KI-Assistenten (MCP) verwendet werden.',
        ],
        'required' => 'Kreuzen Sie mindestens ein Recht an.',
    ],
];
