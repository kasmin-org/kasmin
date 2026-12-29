# Webhooks

## What is it for?

A webhook lets Kasmin call a web address of yours when something happens – for example to post a message to a chat program on a new
registration, or to tell another program that an invoice was paid. You set it up under *Administration → Webhooks* (administrators).
The address must be HTTPS.

## Events

`participation.created`, `participation.status_changed`, `person.created`, `invoice.issued`, `invoice.paid`, `payment.received`,
`form.confirmed`, `automation.approval_requested`, `automation.run_finished`, `automation.custom` (the step *Call webhook* of an
own automation) and `import.finished`. Payloads contain no health data.

## What arrives

A `POST` with JSON (`event`, `occurred_at`, `data`, `delivery`) and the headers `X-Kasmin-Event`, `X-Kasmin-Delivery`,
`X-Kasmin-Timestamp` and `X-Kasmin-Signature: sha256=<HMAC-SHA256 of "timestamp.body" with the secret>`. The secret is shown once when you
create the webhook (or give it a new one). Check the signature and reject old timestamps:

```php
$expected = 'sha256='.hash_hmac('sha256', $_SERVER['HTTP_X_KASMIN_TIMESTAMP'].'.'.$body, $secret);
$valid = hash_equals($expected, $_SERVER['HTTP_X_KASMIN_SIGNATURE'])
    && abs(time() - (int) $_SERVER['HTTP_X_KASMIN_TIMESTAMP']) < 300;
```

Answer with a 2xx status. Failed deliveries are retried after 1, 5, 30, 120 and 720 minutes. The delivery log shows every attempt and
lets you send one again.

## Through the API

`GET|POST /webhooks`, `PATCH|DELETE /webhooks/{id}` and `POST /webhooks/{id}/secret` need `settings:write` ([REST API](rest.md#webhooks-settingswrite)).
A token for AI assistants cannot create a webhook or change its address or secret.

## Related topics

- [REST API](rest.md)
- [Tokens and rights](tokens.md)
