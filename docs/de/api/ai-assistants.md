# KI-Assistenten (MCP)

## MCP für KI-Assistenten

Kasmin hat einen eingebauten MCP-Server (Model Context Protocol, Streamable HTTP) unter `https://your-kasmin.example/mcp`.
Er bietet die REST-API als Tools an, mit demselben Token und denselben Scopes. Ein Tool ruft den REST-Endpunkt auf. Es gelten also dieselben
Prüfungen, und das Audit-Protokoll zeigt die Änderung mit „mcp“. Jeder Endpunkt für die Verwaltung hat genau ein Tool
(die Teilnahme hat mehrere, z. B. für Status und Bus); ein Test geht die Routen der API durch und schlägt fehl, wenn eine
vergessen wurde (`tests/Feature/Api/McpParityTest.php`). Tools nennen Mitgliedsarten, Rollen, Formulare, Mailvorlagen und
Automatisierungen über ihre ID oder ihren genauen Namen, wie die REST-API (`automation`, `template`, `type`, `form`, `role`).

| Bereich | Tools | Scopes |
|---|---|---|
| Token | `whoami` | – |
| Personen | `search_people`, `get_person` / `create_person`, `update_person` | `people:read` / `people:write` |
| Kontaktdaten (`email`, `mobile`, `notes` der Person) | `get_person` / `update_person` | `people:read` / `people:write` |
| Anmeldung einer Person | `get_login` / `lock_login`, `unlock_login` | `people:read` / `logins:write` **und** `approvals:decide` |
| Die erziehungsberechtigte Person (die auch zahlt) | `list_guardians` / `add_guardian`, `change_guardian`, `end_guardianship` | `people:read` / `people:write` |
| Notfallkontakte | `get_emergency_contacts` / `save_emergency_contacts` | `people:read` und `health:read` / `people:write` und `health:write` (mit dem Schalter *Gesundheitsdaten*; ein Token für KI-Assistenten nur mit „Alle Daten“) |
| Mitgliedschaften | `list_membership_types`, `list_memberships` / `create_membership_type`, `update_membership_type`, `add_membership`, `update_membership`, `delete_membership`, `end_memberships` | `people:read` / `people:write` |
| Stammdatenfelder | `list_person_fields`, `list_person_field_sections`, `list_person_core_fields`, `update_person_core_field` (`settings:write`), `get_person_field_values` / `set_person_field_values`, `assign_person_numbers` / `create_person_field`, `update_person_field`, `delete_person_field`, `create_person_field_section`, `update_person_field_section`, `delete_person_field_section` | `people:read` / `people:write` / `settings:write` (Felder des Bereichs *Gesundheitsdaten*: `health:read`, `health:write` mit dem Schalter *Gesundheitsdaten*) |
| Rollen | `list_roles`, `list_person_roles` / `assign_role`, `remove_role` | `people:read` / `roles:write` **und** `approvals:decide` |
| Doppelte Einträge | `list_duplicates` / `merge_duplicates`, `dismiss_duplicate` | `people:read` / `people:write` |
| Gruppen | `list_groups`, `get_group` / `create_group`, `update_group`, `add_group_member`, `remove_group_member` | `people:read` / `people:write` |
| Veranstaltungen | `list_events`, `get_event`, `get_event_schedule` / `create_event`, `update_event` (das ganze Veranstaltungsformular: Bus, Preise, Ratenplan) | `events:read` / `events:write` |
| Veranstaltungsreihen und Vorlagen | `list_event_series`, `list_event_templates` / `create_event_series`, `update_event_series`, `delete_event_series`, `cancel_event`, `create_event_template`, `update_event_template`, `delete_event_template` | `events:read` / `events:write` |
| Wiederkehrende Termine | `list_recurrences`, `get_recurrence` / `create_recurrence`, `update_recurrence`, `apply_to_recurrence`, `delete_recurrence` | `events:read` / `events:write` |
| Kalender | `get_calendar_addresses` | `events:read` |
| Dokumente der Veranstaltungen | `list_event_documents`, `download_event_document` / `delete_event_document` | `events:read` / `events:write` |
| Teilnehmende und Plätze | `list_participants` / `register_participant`, `update_participation_status`, `set_participation_bus`, `offer_places`, `assign_reserve_place`, `release_reserve_places` / `set_reduced_place` | `events:read` / `events:write` / `events:write` **und** `finance:write` |
| Gruppen, Zimmer, Dienste einer Veranstaltung | `list_divisions` / `create_division`, `delete_division`, `propose_division`, `move_division_member`, `add_division_unit`, `update_division_unit`, `delete_division_unit` | `events:read` / `events:write` |
| Listen und Auswertungen | `list_own_lists`, `create_own_list`, `update_own_list`, `delete_own_list` (die letzten drei: `settings:write`), `list_event_lists`, `get_event_list`, `export_event_list` (die Datei: PDF, XLSX oder CSV), `get_statistics`, `get_age_group_members`, `get_dashboard` | `events:read` (vertrauliche Listen: `health:read`; Geld: `finance:read`; Mitglieder der Altersgruppen: `people:read`) |
| Mappe der Veranstaltung | `download_event_folder` (sofort, bis 30 Teilnehmende oder eine Person), `start_event_folder_job`, `get_event_folder_job`, `continue_event_folder_job`, `download_event_folder_job` | `events:read` und `health:read` |
| Rechnungen | `list_invoices`, `get_invoice`, `download_invoice_pdf`, `list_document_templates`, `get_document_template`, `preview_document_template` / `create_invoice`, `record_payment`, `issue_invoice`, `send_invoice`, `cancel_invoice` | `finance:read` / `finance:write` |
| Zahlungen, Rückzahlungen, Archiv | `list_payments`, `list_refunds`, `list_archived_invoices` / `import_bank_statement`, `assign_payment`, `book_payment_elsewhere`, `ignore_payment`, `mark_refund_done`, `keep_refund_as_credit` | `finance:read` / `finance:write` |
| Buchhaltung: Kontenplan mit Gruppen, Eröffnungsbilanz, Kostenstellen, Fonds | `list_accounts`, `list_account_groups`, `get_opening_balance`, `list_cost_centers`, `list_funds` / `create_account`, `update_account`, `delete_account`, `create_account_group`, `update_account_group`, `delete_account_group`, `set_opening_balance` (zuerst mit `preview`), `create_cost_center`, `update_cost_center`, `change_cost_center_kind`, `set_cost_center_active`, `make_default_cost_center`, `delete_cost_center`, `create_fund`, `update_fund`, `transfer_between_funds`, `delete_fund` | `finance:read` / `finance:write` |
| Buchhaltung: Perioden, Schlüssel, Budgets, Abschluss | `list_periods`, `check_booking_date`, `get_allocation_keys`, `get_budgets`, `close_period_preview` / `create_period`, `update_period`, `save_allocation_key`, `save_budgets`, `copy_budgets`, `close_period`, `reopen_period` | `finance:read` / `finance:write` |
| Buchhaltung: Buchungen, Berichte | `list_bookings`, `get_booking`, `download_receipt` (die Belegdatei), `get_report`, `get_report_pack`, `export_journal` / `create_booking`, `reverse_booking`, `book_documents` | `finance:read` / `finance:write` |
| Auslagen | `list_expense_claims` / `create_expense_claim`, `approve_expense_claim`, `cancel_expense_claim_approval`, `reject_expense_claim`, `donate_expense_claim`, `pay_expense_claims`, `return_expense_payout`, `cancel_cash_payout` | `finance:read` / `finance:write` (Geld freigeben: auch `approvals:decide`; SEPA-Datei: auch `finance:sepa`) |
| Adressbuch (Lieferant:innen und Kund:innen), Eingangsrechnungen | `list_organisations`, `get_organisation`, `list_supplier_invoices` / `create_organisation`, `update_organisation`, `delete_organisation`, `create_supplier_invoice`, `pay_supplier_invoice`, `pay_supplier_invoices`, `cancel_supplier_invoice`, `reverse_supplier_payment` | `finance:read` / `finance:write` (Geld freigeben: auch `approvals:decide`; SEPA-Datei: auch `finance:sepa`) |
| Anlagen | `list_fixed_assets` / `create_fixed_asset`, `update_fixed_asset`, `delete_fixed_asset`, `dispose_fixed_asset`, `undo_asset_disposal` | `finance:read` / `finance:write` |
| Anzahlungen für spätere Veranstaltungen | `list_deferrals` / `hold_deferrals`, `write_off_deferrals` | `finance:read` / `finance:write` (ins Ergebnis buchen: zusätzlich `approvals:decide`) |
| Zahlungsausgänge des Kontoauszugs | `list_outgoing_payments`, `list_outgoing_payment_candidates`, `list_payouts_not_on_statement` / `match_outgoing_payment`, `book_outgoing_payment`, `ignore_outgoing_payment`, `reset_outgoing_payment`, `rematch_outgoing_payments` | `finance:read` / `finance:write` |
| Automatisierungen | `list_automations`, `get_automation`, `preview_automation`, `list_approvals`, `get_automation_run` / `create_automation`, `update_automation`, `delete_automation` / `request_automation_run` / `decide_approval` | `automations:read` / `automations:write` / `automations:run` / `approvals:decide` |
| Importe | `import_preview`, `suggest_import_families`, `import_people`, `continue_import`, `list_imports`, `rollback_import` | `import:write` |
| Formulare | `list_forms`, `get_form_definition`, `get_person_forms`, `get_person_form` / `update_person_form` / `save_form_definition` | `people:read` / `people:write` / `settings:write` (vertrauliche Antworten: `health:read`, `health:write`) |
| Öffentliche Formulare | `list_public_forms`, `list_public_submissions` / `accept_public_submission`, `reject_public_submission` | `people:read` / `people:write` |
| Mailvorlagen | `list_mail_templates`, `get_mail_template`, `preview_mail_template`, `list_mail_template_versions` / `create_mail_template`, `update_mail_template`, `restore_mail_template_version` | `mail:read` / `mail:write` |
| Aussendungen | `list_mailings`, `get_mailing` / `create_mailing`, `update_mailing`, `delete_mailing`, `add_mailing_file`, `remove_mailing_file`, `prepare_mailing`, `request_mailing_release` | `mail:read` / `mail:write` |
| Newsletter | `get_newsletter`, `list_newsletter_subscribers`, `get_person_newsletter` / `set_person_newsletter` / `update_newsletter` | `people:read` / `people:write` / `settings:write` |
| Mailprotokoll, Absenderprofile | `list_outgoing_mails`, `list_bad_addresses`, `list_sender_profiles` / `clear_bad_address` / `create_sender_profile`, `update_sender_profile` | `mail:read` / `mail:write` / `settings:write` |
| Mails, die auf eine Freigabe warten | `list_held_mails` / `approve_held_mail`, `discard_held_mail` | `mail:read` / `mail:write` **und** `approvals:decide` |
| Briefe für Personen ohne E-Mail | `list_letters`, `download_letters_part` (`GET /letters/pdf`), `download_labels` (`GET /labels`, `people:read`) / `mark_letters_printed` | `mail:read` oder `finance:read` / `mail:write` oder `finance:write` (nur mit `finance:*` nur die Briefe zu Rechnungen und an Organisationen) |
| Briefe-PDF im Hintergrund | `start_letters_pdf`, `get_letters_pdf`, `continue_letters_pdf`, `download_letters_pdf` (die Datei als eingebettete Ressource, höchstens 8 MB – größere über REST; das PDF mit Namen, Anschriften und Rechnungen geht dann an den Anbieter des Assistenten) / `mark_letters_pdf_printed` (die Briefe der Datei, einmal) | `mail:read` oder `finance:read` (Etiketten zusätzlich `people:read`) / `mail:write` oder `finance:write` |
| Datenschutz | `list_consents`, `list_deletion_requests`, `list_update_history` / `export_person_data` / `anonymise_person` | `audit:read` / `audit:read` und `people:read` / `privacy:write` |
| Einstellungen, Webhooks | `get_settings`, `update_settings`, `list_webhooks`, `update_webhook`, `delete_webhook` | `settings:write` (`update_settings` nur mit `use_accounting`: auch `finance:write`) |
| Audit-Protokoll | `read_audit_log` | `audit:read` |

Tools, die nur lesen, sind als nur lesend gekennzeichnet. Tools, die löschen, nicht rückgängig gemacht werden können oder Mails an Familien senden, sind als
destruktiv gekennzeichnet. So kann ein MCP-Client nachfragen, bevor er sie aufruft. Optionale Felder werden mit `clear` über ihren Namen geleert.

Absichtlich nicht über MCP verfügbar:

- **Eine Datei hochladen**: Ein Dokument einer Veranstaltung oder einen Beleg fügen Sie in der Verwaltung oder über REST hinzu
  (ein Tool-Aufruf überträgt nur JSON).
- **Die Dateien der Berichte der Buchhaltung**, des Berichtspakets und des Exports für die Steuerberatung: `get_report`,
  `get_report_pack` und `export_journal` antworten mit den Tabellen.
- **Einen Webhook anlegen, ein neues Signatur-Geheimnis, eine neue Adresse eines Webhooks**: Das Geheimnis wird einmal angezeigt und gehört
  der Person, die das empfangende System einrichtet, und ein Assistent darf Daten der Organisation nicht an eine
  Adresse seiner Wahl senden. Ein Token für KI-Assistenten wird dafür auch in der REST-API abgelehnt. `update_webhook` benennt
  einen Webhook um, ändert die Ereignisse und schaltet ihn ein oder aus.
- Die [Einstellungen nur in der Verwaltung](rest.md#einstellungen-nur-in-der-verwaltung) (Bankdaten, Aufbewahrungsfristen,
  öffentliche Adresse, Mail-Testmodus, die KI-Einstellung selbst), API-Tokens und die eigenen Einstellungen einer
  Person für Benachrichtigungen.

### Dateien über MCP

Jede Datei der REST-API gibt es auch über MCP, mit **genau den Rechten von
REST**: Das Tool reicht den Aufruf mit demselben Token weiter, und die API entscheidet – Berechtigungen, der Schalter
*Gesundheitsdaten*, die KI-Einstellung der Organisation, welche Briefe ein Token sieht. Eine Ablehnung ist
dieselbe (`HTTP 403: …`), und was REST ins Protokoll schreibt, schreibt es für das Tool ebenso, mit „mcp“ als Akteur
(`list.exported`, `event_folder.exported`, `journal.receipt_viewed`).

**Jeder Download wird protokolliert.** Dazu gehören das PDF einer Rechnung (`invoice.pdf_downloaded`, mit
ihrer Nummer), das Dokument einer Veranstaltung (`event.document_downloaded`, mit Veranstaltung und Titel), das Briefe-PDF sofort
(`letters.pdf_downloaded`, mit der Zahl der Briefe und dem Teil) und das PDF aus dem Hintergrund (`letters.pdf_downloaded` oder, bei
Adressetiketten, `labels.pdf_downloaded`, mit dem Auftrag und seinen Seiten) – auf beiden Wegen, mit `channel` `api` oder `mcp`
und dem Token als Akteur; ohne Namen, Adressen oder Beträge. Über MCP geht die Datei an den Anbieter des KI-Assistenten, das
Protokoll zeigt also, wer welche Datei wohin geholt hat. Ein abgelehnter Download (Berechtigung, Rechte) schreibt nichts. Beispiel:
Ein Assistent holt die Rechnung `2027-0042` →

```text
Audit-Protokoll  05.12.2027 10:14  MCP-Token „Assistent“ (für Ada Admin)  invoice.pdf_downloaded  Rechnung 2027-0042
                 Details: Nummer 2027-0042, Kanal mcp
```

**Auch in der Verwaltung.** Dieselben Downloads in der Verwaltung werden mit **denselben Aktionen** und `channel`
`admin` protokolliert, mit der angemeldeten Person als Akteur – so beantwortet das Protokoll „Wer hatte die Rechnung 2027-0042?“
für jeden Weg, nicht nur für Tokens:

| Download in der Verwaltung | Aktion | Details |
|---|---|---|
| *Rechnungen → PDF* | `invoice.pdf_downloaded` | Nummer |
| *Rechnungsarchiv → PDF* | `invoice_archive.downloaded` (wie bisher) | Nummer |
| ein Dokument einer Veranstaltung, von jemandem, der die Veranstaltung in der Verwaltung hat | `event.document_downloaded` | Veranstaltung, Titel |
| *Zu drucken → PDF herunterladen* (bis 40 Briefe sofort) | `letters.pdf_downloaded` | Zahl der Briefe, Teil 1 |
| das PDF der Briefe oder Etiketten aus dem Hintergrund – aus der Liste der Aufträge oder sofort mit dem Klick, der seinen letzten Block machte | `letters.pdf_downloaded` / `labels.pdf_downloaded` | Auftrag, Seiten |
| Adressetiketten sofort (Briefe, eine Gruppe, Personen) | `labels.printed` (wie bisher) | Zahl der Adressen, Format |

```text
Audit-Protokoll  05.12.2027 10:20  Ada Admin  invoice.pdf_downloaded  Rechnung 2027-0042
                 Details: Nummer 2027-0042, Kanal admin
```

Nicht protokolliert: ein Dokument einer Veranstaltung, das jemand von der **öffentlichen Seite** der Veranstaltung lädt (es ist
öffentlich), und Dokumente und Rechnungen, die Teilnehmende und Erziehungsberechtigte im **Portal** holen – das sind ihre eigenen
Daten (das Portal protokolliert die Rechnung wie bisher als `invoice.downloaded`). Namen, Adressen und Beträge werden nicht
geschrieben, wie bei REST und MCP.

| Datei | Tool | REST | Berechtigungen |
|---|---|---|---|
| Dokument einer Veranstaltung | `download_event_document` | `GET /event-documents/{id}/download` | `events:read` |
| PDF einer Rechnung | `download_invoice_pdf` | `GET /invoices/{id}/pdf` | `finance:read` |
| PDF einer Vorlage (Beispieldaten oder eine echte Rechnung) | `preview_document_template` | `GET /document-templates/{id}/preview` | `finance:read` |
| Liste einer Veranstaltung als PDF, XLSX oder CSV | `export_event_list` | `GET /events/{id}/lists/{key}/export` | `events:read` (vertrauliche Listen: `health:read`) |
| Mappe der Veranstaltung sofort | `download_event_folder` | `GET /events/{id}/folder` | `events:read` und `health:read` |
| Mappe der Veranstaltung aus dem Hintergrund | `download_event_folder_job` | `GET /event-folder/jobs/{id}/download` | `events:read` und `health:read` |
| Belegdatei einer Buchung (auch von Eingangsrechnungen und Auslagen) | `download_receipt` | `GET /accounting/bookings/{id}/receipt` | `finance:read` |
| Briefe-PDF sofort (Teile zu 40) | `download_letters_part` | `GET /letters/pdf` | `mail:read` oder `finance:read` |
| Briefe-PDF oder Etiketten aus dem Hintergrund | `download_letters_pdf` | `GET /letters/jobs/{id}/download` | `mail:read` oder `finance:read` |
| Adressetiketten | `download_labels` | `GET /labels` | `people:read` (Etiketten der Briefe: zusätzlich `mail:read` oder `finance:read`) |

**Die Antwort.** Das Ergebnis des Tools hat zwei Teile: zuerst einen Text mit den Daten der Datei, dann die Datei selbst als
*eingebettete Ressource* von MCP (Inhaltstyp `resource`, Teil jeder Protokollversion, die der Server spricht: 2025-06-18,
2025-11-25 und 2026-07-28). Ihre `uri` ist die Adresse derselben Datei in der REST-API. Eine CSV kommt als Text (ohne die
Markierung für Tabellenprogramme am Anfang), jede andere Datei als Base64 (`blob`). Die Kopfzeilen der Briefe und Etiketten
kommen mit (`letters_total`, `letters_parts`, `labels_total`, `labels_parts`, `labels_missing`). Beispiel:

```text
export_event_list {"id": "ev_7Kq2", "key": "bus", "format": "csv"}
→ content[0] text:     {"data": {"file_name": "Ferienlager-2027-Bus.csv", "content_type": "text/csv", "size": 1840,
                        "encoding": "text", "uri": "https://ihr-kasmin.example/api/v1/events/ev_7Kq2/lists/bus/export?format=csv"}}
→ content[1] resource: {"uri": "…/lists/bus/export?format=csv", "mimeType": "text/csv", "text": "Name;Haltestelle;…"}

download_invoice_pdf {"id": 812}
→ content[0] text:     {"data": {"file_name": "rechnung-2027-0042.pdf", "content_type": "application/pdf", "size": 48213,
                        "encoding": "base64", "uri": "https://ihr-kasmin.example/api/v1/invoices/812/pdf"}}
→ content[1] resource: {"uri": "…/invoices/812/pdf", "mimeType": "application/pdf", "blob": "JVBERi0xLjQK…"}
```

Wie der Assistent die Datei zeigt, hängt vom MCP-Client ab: Viele geben ein PDF oder ein Bild an das Modell weiter oder bieten
es zum Speichern an; ein Client, der eingebettete Ressourcen nicht kennt, zeigt nur den Text.

**Höchstens 8 MB.** Die Datei, ihr Base64 und das JSON der Antwort liegen gleichzeitig im Speicher – im ungünstigsten Fall
etwa das Fünffache der Datei. 8 MB bleiben damit in den 128 MB eines kleinen Webhostings (gemessen: ein Dokument von 8 MB über
MCP bringt den Prozess auf etwa 42 MB). Eine größere Datei wird abgelehnt, **bevor** sie in den Speicher gelesen wird – eine
Datei von der Platte nach ihrer Größe, eine gestreamte (Dokumente, Belege) in Stücken zu 64 KB, die verworfen werden, sobald
sie zu groß ist –, mit der Größe und der REST-Adresse, die sie streamt:

```text
download_event_document {"id": 31}
→ Fehler: "The file has 9.6 MB, more than MCP hands over (8.0 MB): download it via REST
           (GET https://ihr-kasmin.example/api/v1/event-documents/31/download) or in the admin interface."
```

Die hochgeladenen Dateien sind ohnehin kleiner: Dokumente einer Veranstaltung und Belege bis 10 MB, das Briefe-PDF in Teilen
zu 40 Briefen (etwa 2 MB), Etiketten in Teilen zu 200.

**Datenschutz: Die Datei geht an den Anbieter des Assistenten.** Alles in einer Datei – Namen, Anschriften, Beträge und in der
Mappe der Veranstaltung und den vertraulichen Listen Gesundheitsdaten – geht über den Assistenten an seinen Anbieter, so
wie die Zeilen von `get_event_list`. Die Regeln für Gesundheitsdaten gelten unverändert: Die Mappe der Veranstaltung und die vertraulichen
Listen brauchen `health:read`, den Schalter *Gesundheitsdaten* des Tokens **und** die Einstellung
*KI-Verarbeitung* = *Alle Daten*; mit *Nicht vertrauliche Daten* werden sie abgelehnt (für ein Token für KI-Assistenten auch
über REST), mit *Keine KI-Verarbeitung* ist MCP geschlossen. Ein Dokument einer Veranstaltung oder ein Beleg kann alles
enthalten, was hochgeladen wurde – Kasmin schaut nicht hinein: Geben Sie dem Token `events:read` oder `finance:read` nur, wenn
das in Ordnung ist. Die Beschreibungen der Tools sagen dem Assistenten, eine Datei nur herunterzuladen, wenn der Mensch sie
haben will.

### Was ein Assistent nicht kann

Die folgenden Grenzen gehören zum **Token**, nicht zu MCP: Ein Token mit dem Schalter *Darf von KI-Assistenten verwendet
werden* trifft sie in der REST-API genauso (siehe [Parität](tokens.md#parität-von-rest-und-mcp-sonderrechte)).

**Ein Assistent kann eine Freigabe nicht abschalten.** `automations:write` allein erlaubt, mit `update_automation`
den Namen, den Auslöser und die Einstellungen einer Automatisierung zu ändern und sie ein- oder auszuschalten. Ein Token für
KI-Assistenten ohne `approvals:decide` wird abgelehnt (403), wenn es versucht,

- den `mode` zu ändern (ob sie die Freigebenden vorher fragt) – auch bei einer neuen
  Automatisierung: `create_automation` ohne diese Felder legt eine Automatisierung an, die ausgeschaltet ist und vor jedem Lauf
  die Freigebenden fragt (Modus *confirm*). Eine eigene Automatisierung zu löschen und neu anzulegen ist daher kein
  Weg an einer Freigabe vorbei;
- den Auslöser oder die Einstellungen einer Automatisierung im Modus *automatic* zu ändern (sie läuft ohne Freigabe) oder
  eine solche Automatisierung einzuschalten. Ausschalten und Umbenennen bleiben möglich;
- die Einstellung `expense_four_eyes` (Freigabe von Auslagen durch eine zweite Person) mit `update_settings` zu ändern;
- eine Rolle zu geben oder zu nehmen (`assign_role`, `remove_role`): Eine Rolle kann jemanden zur Freigabe berechtigen oder die
  Verwaltung öffnen. Die Tools werden nur mit `roles:write` **und** `approvals:decide` angeboten. Die Rolle *administrator* kann mit einem Token nie gegeben oder genommen werden;
- einer Lieferant:in oder einer Person eine IBAN oder eine andere zu geben (`create_organisation`, `update_organisation`,
  `create_expense_claim` und `merge_duplicates`, wenn die Person, die bleibt, die IBAN des doppelten Eintrags übernimmt): Die IBAN entscheidet, wohin Geld geht;
- eine Anmeldung zu sperren oder die Sperre aufzuheben (`lock_login`, `unlock_login`): Ein Assistent darf niemanden von sich aus
  aussperren. Die zwei Tools werden nur mit `logins:write` **und** `approvals:decide` angeboten, und der Assistent wird angewiesen,
  nur auf ausdrücklichen Wunsch eines Menschen zu handeln.

Ein Token für KI-Assistenten legt außerdem keinen Webhook an, gibt keinem eine neue Adresse oder ein neues Geheimnis und sieht die
Begründung einer Anmeldesperre nicht (Freitext einer Administratorin oder eines Administrators).

**Geld wird nur mit `approvals:decide` freigegeben** – bei jedem Token: `approve_expense_claim` (und die Freigabe zurücknehmen, `cancel_expense_claim_approval`),
`pay_expense_claims` (und eine Barauszahlung stornieren, `cancel_cash_payout`) und `pay_supplier_invoice(s)` werden nur mit `finance:write` **und** `approvals:decide` angeboten und
erlaubt; `book_outgoing_payment` mit `kind` `supplier_invoice`, `expense_claims`, `refund` oder `overpaid` braucht den Scope ebenso,
ebenso `mark_refund_done`; Anzahlungen ins Ergebnis
zu buchen ist ebenfalls eine Entscheidung über Geld: `write_off_deferrals` wird nur damit angeboten, und `cancel_event` mit
`deposits_into_result` braucht ihn. **SEPA-Dateien brauchen
`finance:sepa`**, den ein Mensch einem Token beim Erstellen gibt: Ohne den Scope erfasst `pay_expense_claims` von einem Bankkonto nur die
Auszahlung als *bereits überwiesen* (ein Tag bis heute), und `way` `sepa` wird abgelehnt (403), ebenso
`pay_supplier_invoice(s)` mit `sepa`. Der Assistent wird angewiesen, eine Datei nur auf ausdrücklichen Wunsch des Menschen zu
erstellen. Eine zurückgekommene Auszahlung zurückbuchen (`return_expense_payout`) und einen Eingang ignorieren
(`ignore_payment`) geben kein Geld frei und brauchen nur `finance:write`, wie `reverse_supplier_payment` und
`ignore_outgoing_payment`; eine Auslage, die nach einem Rückläufer wieder freigegeben ist, braucht für die neue Auszahlung
`approvals:decide`.

**Gesundheitsdaten folgen dem Token und der Einstellung „KI-Verarbeitung erlaubt“.** `health:read` und
`health:write` zählen nur mit dem Schalter *Gesundheitsdaten* des Tokens, bei einem Token für KI-Assistenten
außerdem nur, solange die Einstellung auf „Alle Daten“ steht. Sonst

- lehnt `get_event_list` die vertraulichen Listen ab (Notfallkontakte, Änderungen, eigene Listen mit Gesundheitsdaten), und `list_event_lists` nennt sie nicht;
- werden `get_emergency_contacts` und `save_emergency_contacts` abgelehnt;
- werden `start_event_folder_job`, `get_event_folder_job`, `continue_event_folder_job`, `download_event_folder_job` und
  `download_event_folder` nicht angeboten, `export_event_list` lehnt die vertraulichen Listen ab, und eine Mappe der Veranstaltung, die
  ein Assistent gestartet hat, scheitert beim nächsten Block;
- lässt `get_person_form` die Antworten auf vertrauliche Fragen weg (ihre Felder stehen in `hidden`), und
  `update_person_form` lehnt es ab, sie zu schreiben;
- wird `export_person_data` abgelehnt, wenn der Export Antworten auf vertrauliche Fragen oder Notfallkontakte
  enthält, die die Person eingetragen hat;
- zeigt `list_public_submissions` nie Antworten auf vertrauliche Fragen, bei jeder Einstellung.

Mit dem Schalter und „Alle Daten“ zählen die Scopes, und jeder Lesezugriff auf vertrauliche Daten steht im Audit-Protokoll.

**Die Buchhaltung fragt zweimal.** `reopen_period` wird ohne `confirm` `true` abgelehnt und nennt die Perioden, die mitgeöffnet
würden; `delete_cost_center` braucht `move_to`, sobald Buchungen oder Belege die Kostenstelle nennen. Der Assistent soll dem Menschen
`close_period_preview` vor `close_period` und die Zeilen vor `create_booking` zeigen; `close_period`, `reopen_period`,
`reverse_booking` und die Tools zum Löschen sind als destruktiv markiert.

**Was nicht rückgängig gemacht werden kann, braucht einen eigenen Scope und einen Menschen.** `anonymise_person` braucht `privacy:write`
(nichts anderes schließt es ein), und der Assistent wird angewiesen, es zuerst mit `preview` aufzurufen und erst nach der
Freigabe durch einen Menschen zu handeln; dasselbe gilt für `merge_duplicates`, `cancel_invoice`, `issue_invoice` und die Tools, die
löschen.

Voraussetzungen:

1. *Administration → Globale Einstellungen → KI-Assistenten*: **KI-Verarbeitung erlaubt** darf nicht auf „Keine“ stehen (mit
   „Keine“ wird ein Token für KI-Assistenten auch in der REST-API abgelehnt). Mit „Nicht vertrauliche Daten“ bleiben
   Gesundheitsdaten für es gesperrt, auch mit dem Scope `health:read` und dem Schalter *Gesundheitsdaten*.
   Erlauben Sie nur, was Ihre Datenschutzerklärung und ein Vertrag zur Auftragsverarbeitung mit dem KI-Anbieter abdecken.
2. Ein Token, bei dem **Darf von KI-Assistenten (MCP) verwendet werden** eingeschaltet ist, und nur mit den Scopes, die der Assistent braucht
   (und dem Schalter *Gesundheitsdaten* nur, wenn er sie lesen muss).
   Der Assistent sieht nur die Tools, die seine Scopes erlauben.

Beispiel für die Konfiguration eines MCP-Clients (das genaue Format hängt vom Client ab):

```json
{
  "mcpServers": {
    "kasmin": {
      "type": "http",
      "url": "https://your-kasmin.example/mcp",
      "headers": { "Authorization": "Bearer kas_…" }
    }
  }
}
```

Empfehlung: Geben Sie einem KI-Assistenten `automations:run`, aber nicht `approvals:decide` – er kann Läufe vorbereiten, die
Freigebenden entscheiden per E-Mail – und lassen Sie *Mails erst nach Freigabe senden* an: Dann verlässt keine Mail Kasmin, die
niemand gelesen hat. Geben Sie ihm `automations:write` nur, wenn er Automatisierungen einrichten soll; ohne
`approvals:decide` bleiben die Freigaben, wie sie sind, und es wird kein Geld freigegeben. Geben Sie `finance:write`, `finance:sepa`, `privacy:write`, `settings:write`,
`roles:write` und `logins:write` nur für die jeweilige Aufgabe und mit einem Ablaufdatum: Damit kann ein Assistent ohne eine zweite
Person Rechnungen ausstellen und stornieren, Personen anonymisieren, Einstellungen ändern und Anmeldungen sperren.

## Import mit einem KI-Assistenten

Der Umstieg von einem anderen Programm (einer Tabelle, Webling, einer anderen Vereinssoftware) ist vor allem Zuordnungsarbeit:
Welche Spalte ist welches Feld, wer ist für wen erziehungsberechtigt, welche Zeilen sind doppelt, welche Werte müssen übersetzt
werden. Ein KI-Assistent, der über **MCP** mit Kasmin verbunden ist (oder ein Skript mit der REST-API), kann das meiste davon
erledigen: Ihre Dateien lesen, zuordnen, Probeläufe starten, Ihnen das Ergebnis erklären – und erst importieren, nachdem Sie
zugestimmt haben. Kasmin selbst entscheidet für einen KI-Assistenten nichts anders: derselbe Import, dieselben Prüfungen,
dasselbe Zurückrollen wie im [Import-Assistenten](../people/import.md) (alle Wege: [Datenmigration / Import](../people/import.md)).

### Zuerst die eigene Datenschutzerklärung beachten

Ein Umstieg gibt personenbezogene Daten an den KI-Dienst weiter. Prüfen Sie, bevor Sie beginnen:

- [ ] **Rechtsgrundlage und Datenschutzerklärung**: Erlaubt Ihre Datenschutzerklärung, Mitgliederdaten mit diesem KI-Dienst
      zu verarbeiten (Anbieter, Land, Zweck)? Wenn nicht, passen Sie sie zuerst an oder steigen Sie ohne KI um.
- [ ] **Vertrag zur Auftragsverarbeitung** mit dem KI-Anbieter (in der EU: Art. 28 DSGVO), und der Anbieter verwendet
      Ihre Daten nicht zum Trainieren.
- [ ] **Datenminimierung**: Exportieren Sie nur die Felder, die Sie übernehmen; lassen Sie weg, was Kasmin nicht braucht.
- [ ] **Gesundheitsdaten** (Allergien, Medikamente …) werden **nicht** an die KI weitergegeben, außer Ihre
      Organisation hat das ausdrücklich beschlossen. Importieren Sie sie getrennt (z. B. indem die Erziehungsberechtigten sie im
      Portal eintragen).
- [ ] **Einstellung** *KI-Verarbeitung erlaubt* in Kasmin: „Nicht vertrauliche Daten“ für einen gewöhnlichen Umstieg.
- [ ] **Token** für den Assistenten: MCP eingeschaltet, nur `people:read`, `events:read`, `import:write` (und was Sie
      wirklich brauchen), eine kurze Laufzeit; widerrufen Sie es nach dem Umstieg.
- [ ] Löschen Sie die Exportdateien und die Unterhaltung mit der KI, wenn Sie fertig sind, soweit Ihr Anbieter das erlaubt.

### Was Sie brauchen

1. **Ein API-Token für den Assistenten.** Wie Sie eines erstellen, die Berechtigungen und den Schalter *Darf von KI-Assistenten
   (MCP) verwendet werden*: [REST-API, MCP und Webhooks → API-Tokens](tokens.md#api-tokens). Für einen Import von
   Personen kreuzen Sie `import:write`, `people:read` und `events:read` an (um Namen, Gruppen und Veranstaltungen zu prüfen),
   schalten *Darf von KI-Assistenten (MCP) verwendet werden* ein und wählen eine Laufzeit von wenigen Tagen. Nicht nötig:
   Gesundheitsdaten, `people:write`, alles rund ums Geld.
2. **Die Einstellung** *Globale Einstellungen → KI-Assistenten → KI-Verarbeitung erlaubt*: „Nicht vertrauliche Daten“ (mit
   „Keine“ wird jedes Token für KI-Assistenten abgelehnt).
3. **Einen KI-Assistenten, der MCP spricht und Ihre Dateien lesen kann** – eine Desktop-App, die Dateien auf Ihrem Computer
   öffnen darf, oder ein Chat, an den Sie die Dateien anhängen. Fügen Sie Kasmin als entfernten MCP-Server hinzu: Adresse
   `https://your-kasmin.example/mcp`, Header `Authorization: Bearer kas_…` (das Token aus Schritt 1). Wo genau das eingetragen
   wird, hängt vom Assistenten ab; MCP selbst beschreibt [MCP für KI-Assistenten](#mcp-für-ki-assistenten).
4. **Ihre Dateien**: CSV oder Excel (XLSX), auch mehrere Tabellen oder Blätter. Ein Assistent, der kein Excel lesen kann,
   bekommt jedes Blatt als CSV (UTF-8) gespeichert.

### Schritt für Schritt: lokale Dateien und Excel-Tabellen

```text
Ihre Dateien ──► KI-Assistent ──(MCP: import_preview)──► Kasmin: Probelauf, nichts geändert
                    │   ▲                                       │
                    │   └──────── Fehler, Familien ◄────────────┘
                    ▼
              Zuordnungstabelle + Liste der Probleme ──► Sie prüfen und entscheiden
                    │
                    ▼  „importieren“
              (MCP: import_people) ──► Kasmin: Import 17, angelegt 287, aktualisiert 0, abgelehnt 3
                    │
                    ▼  bei Bedarf: rollback_import 17
```

1. **Dateien vorbereiten**: eine Tabelle pro Art (Personen, frühere Teilnahmen). Entfernen Sie Spalten, die Kasmin nicht
   braucht. Behalten Sie eine Spalte mit einer festen ID des alten Systems (Mitgliedsnummer) – sie wird zur `source_id`, und ein
   späterer Import aktualisiert, statt zu verdoppeln.
2. **Verbinden** Sie den Assistenten (oben) und lassen Sie ihn `whoami` aufrufen: Es zeigt die Berechtigungen des Tokens –
   prüfen Sie, dass nur die aus Schritt 1 dabei sind.
3. **Geben Sie ihm die Dateien und die Beispiel-Anweisung unten.** Er liest die Spalten, ordnet sie den
   [Importfeldern](../people/import.md#felder) zu, übersetzt Werte (Datum `03.04.2015` → `2015-04-03`, `w`/`m` →
   `female`/`male`, `Mama: Anna Huber` → `guardian1_first_name` + `guardian1_last_name`) und zeigt Ihnen die Zuordnung als
   Tabelle.
4. **Probelauf**: Er ruft `import_preview` mit einem gleichbleibenden Namen der Quelle (z. B. `old-list`) und den Zeilen auf.
   Kasmin antwortet für jede Zeile *anlegen*, *aktualisieren* oder *Fehler* mit dem Grund und mit Vorschlägen für Familien
   (*hoch*: dieselbe E-Mail-Adresse oder Telefonnummer; *mittel*: nur dieselben Namen oder dieselbe Adresse).
5. **Gemeinsam prüfen**: Lassen Sie ihn die Fehler und die Familienvorschläge mit *mittel* auflisten und Korrekturen vorschlagen
   (ein `family`-Schlüssel für Geschwister, ein korrigiertes Datum). Korrigieren Sie die Quelle oder lassen Sie ihn die Zeilen
   korrigieren; wiederholen Sie den Probelauf, bis er sauber ist.
6. **Importieren**: Erst nach Ihrem ausdrücklichen „importieren“ ruft er `import_people` auf. Ein langer Import antwortet mit
   *running*; er ruft `continue_import` auf, bis der Import *imported* ist (oder der Cron-Job ihn fertig macht).
7. **Prüfen** Sie einige Kinder in Kasmin: die erziehungsberechtigte Person (die zahlt), die Notfallkontakte, die Adresse, die
   Gruppen.
8. Wenn etwas schiefgegangen ist: `rollback_import` (oder *Personen → Importe → Zurückrollen*), korrigieren, noch einmal
   importieren.
9. Solange beide Systeme nebeneinander laufen, wiederholen Sie die Schritte 4–7 mit **demselben Namen der Quelle**; Zeilen
   werden aktualisiert, nicht verdoppelt.
10. Wenn Sie fertig sind: Widerrufen Sie das Token (*Administration → API-Tokens*), löschen Sie die Unterhaltung und die Dateien,
    soweit Ihr Anbieter das erlaubt.

### Beispiel-Anweisung

Kopieren Sie sie mit den Dateien in den Assistenten und passen Sie die Teile in spitzen Klammern an:

```text
Du hilfst mir, unsere Mitglieder nach Kasmin zu übernehmen. Kasmin ist als MCP-Server verbunden; verwende nur seine Tools.

Dateien: <mitglieder.xlsx> (Blatt „Mitglieder“), <ferienlager.csv> (frühere Ferienlager).

1. Ruf whoami auf und nenne mir die Berechtigungen des Tokens. Hat es mehr als import:write, people:read und events:read,
   hör auf.
2. Lies die Dateien. Ordne jede Spalte einem Importfeld von Kasmin zu (first_name, last_name, birth_date, gender, email,
   mobile, street, postal_code, city, guardian1_first_name, guardian1_last_name, guardian1_email, guardian1_mobile,
   guardian2_…, groups, membership_type, membership_start, participations, source_id). Verwende die Spalte <Mitgliedsnr.>
   als source_id. Zeig mir die Zuordnung als Tabelle: Spalte → Feld, mit drei Beispielwerten. Lass Spalten mit
   Gesundheitsdaten (Allergien, Medikamente, Ernährung) ganz weg – lies ihre Werte nicht einmal in die Zeilen ein.
3. Übersetze Werte: Datum nach JJJJ-MM-TT, Geschlecht w/m/d nach female/male/diverse, „Ja“/„Nein“ nach yes/no; teile
   volle Namen der Erziehungsberechtigten in Vor- und Nachname. Nenne jeden Wert, den du nicht übersetzen konntest.
4. Ruf import_preview mit der Quelle „<old-list>“ auf. Zeig mir: wie viele Zeilen angelegt, aktualisiert werden und
   Fehler haben; jeden Fehler mit Zeile, Name und Grund; jeden Familienvorschlag mit der Sicherheit „medium“.
5. Schlag Korrekturen vor, aber ändere nichts in Kasmin. Warte auf meine Antwort.
6. Erst wenn ich „importieren“ schreibe: Ruf import_people mit derselben Quelle und den korrigierten Zeilen auf, dann
   continue_import, bis der Import fertig ist, und nenne mir die Nummer des Imports und was angelegt, aktualisiert und
   abgelehnt wurde.
Ruf nie rollback_import oder ein anderes Tool auf, das Daten ändert, ohne mich vorher zu fragen.
```

### Weitere Beispiele für Anweisungen

- „Hier ist unsere Mitgliederliste als CSV. Ordne die Spalten den Importfeldern von Kasmin zu und zeig mir die Zuordnung als
  Tabelle. Importiere noch nichts.“
- „Führe import_preview mit der Quelle `old-list` aus. Nenne alle Zeilen mit Fehlern und alle Vorschläge für Familien mit der
  Sicherheit mittel, und sag mir, was du ändern würdest.“
- „Der Probelauf sieht gut aus – importiere mit import_people und nenne mir die Nummer des Imports.“
- „Rolle Import 12 zurück, wir haben die falsche Datei verwendet.“
- „Im Blatt *Ferienlager 2024* ist jede Zeile ein Kind mit dem Ferienlager, an dem es teilgenommen hat. Prüfe mit list_events, dass es die
  Veranstaltungen gibt, und bilde dann die Spalte participations (`<Titel>:Kind:attended`) für die Personen, die wir mit der
  Quelle `old-list` importiert haben.“

### Ohne KI: die REST-API

Ein Skript macht dasselbe über die REST-API, mit einem Token ohne den KI-Schalter (Berechtigung `import:write`):

```sh
curl -H "Authorization: Bearer kas_…" -H "Content-Type: application/json" \
  -d '{"source": "old-list", "rows": [{"source_id": "17", "first_name": "Kim", "last_name": "Huber",
       "birth_date": "2015-04-03", "guardian1_first_name": "Anna", "guardian1_last_name": "Huber",
       "guardian1_email": "anna.huber@example.org"}]}' \
  https://your-kasmin.example/api/v1/imports/people/preview
```

`POST /api/v1/imports/people` mit demselben Inhalt importiert; höchstens 5.000 Zeilen pro Anfrage. Details:
[REST-API → Import](rest.md#import-einstellungen-und-audit-protokoll).

### Grenzen

- **Der Assistent bereitet vor, Kasmin entscheidet.** Alles, was ein Assistent schickt, durchläuft dieselben Prüfungen wie der
  Import-Assistent: Ein falsches Datum oder eine Regelgruppe lehnt die Zeile ab, ein Token ohne das Recht für ein
  Stammdatenfeld kann es nicht füllen. Was der Assistent falsch zuordnet (eine Spalte mit der Handynummer als `email`), kann
  Kasmin nicht wissen – prüfen Sie die Zuordnungstabelle.
- **Höchstens 5.000 Zeilen pro Aufruf**; größere Dateien teilt der Assistent auf (jeder Aufruf ist ein eigener Import, jeder
  lässt sich zurückrollen).
- **Keine Gesundheitsdaten** über den Import (auch nicht mit dem Schalter des Tokens).
- **Die Dateien gehen an den KI-Anbieter.** Deshalb die Prüfliste oben; ohne Vertrag verwenden Sie den
  [Import-Assistenten](../people/import.md#import-assistent) – er liest die Datei nur in Kasmin.
- **Antworten eines Assistenten können falsch sein.** Kasmin zeigt die wahren Zahlen unter *Personen → Importe*; das Protokoll
  hält jeden Aufruf mit dem Token als Akteur fest (`mcp`).
