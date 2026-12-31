# Webhooks

## What is it for?

A webhook lets Kasmin call a web address of yours when something happens – for example to post a message to a chat program on a new
registration, or to tell another program (n8n, Zapier …) that an invoice was paid.

## Switch them on

Few organisations need webhooks, so they are off in a new installation. An administrator switches on *Administration → Global settings →
Technical → Use webhooks*; then *Administration → Webhooks* appears, where you set them up. The address must be HTTPS. An installation that
had webhooks, or an automation that calls one, when it was updated keeps them on.

While they are off, there is no page and no step *Call webhook* in automations, the endpoints answer `409`, the MCP tools are not listed, and
nothing is sent. What you have set up stays stored. What happens meanwhile is not sent later; deliveries that waited already go out once
webhooks are on again. Webhooks cannot be switched off while an active automation calls one; the message names it.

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

`PATCH /settings` with `use_webhooks` switches them on and off. `GET|POST /webhooks`, `PATCH|DELETE /webhooks/{id}` and `POST /webhooks/{id}/secret` need `settings:write` ([REST API](rest.md#webhooks-settingswrite)).
A token for AI assistants cannot create a webhook or change its address or secret.

## Related topics

- [REST API](rest.md)
- [Tokens and rights](tokens.md)
