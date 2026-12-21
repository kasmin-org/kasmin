# Webhooks verwenden

## Webhooks

*Administration → Webhooks* (Administratorinnen und Administratoren): Kasmin ruft Ihre HTTPS-Adresse auf, wenn etwas passiert. Ereignisse:
`participation.created`, `participation.status_changed`, `person.created`, `invoice.issued`, `invoice.paid`,
`payment.received`, `form.confirmed`, `automation.approval_requested`, `automation.run_finished`, `import.finished`.

Jeder Aufruf ist ein `POST` mit JSON (`event`, `occurred_at`, `data`, `delivery`) und den Headern `X-Kasmin-Event`,
`X-Kasmin-Delivery`, `X-Kasmin-Timestamp` und `X-Kasmin-Signature: sha256=<HMAC-SHA256 of "timestamp.body" with
the secret>`. Prüfen Sie die Signatur und lehnen Sie alte Zeitstempel ab (z. B. älter als 5 Minuten):

```php
$expected = 'sha256='.hash_hmac('sha256', $_SERVER['HTTP_X_KASMIN_TIMESTAMP'].'.'.$body, $secret);
$valid = hash_equals($expected, $_SERVER['HTTP_X_KASMIN_SIGNATURE'])
    && abs(time() - (int) $_SERVER['HTTP_X_KASMIN_TIMESTAMP']) < 300;
```

Antworten Sie mit einem Status 2xx. Fehlgeschlagene Zustellungen werden nach 1, 5, 30, 120 und 720 Minuten wiederholt; das Protokoll der Zustellungen
zeigt jeden Versuch und erlaubt, erneut zu senden. Die Inhalte enthalten keine Gesundheitsdaten.
