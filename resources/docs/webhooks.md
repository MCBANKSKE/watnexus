# Webhooks

Webhooks push events to **your** server as they happen, so you don't need to poll.

## Set up

1. Go to **Developers → API Keys → Webhook settings**.
2. Enter your **Webhook URL** (HTTPS, publicly reachable), e.g. `https://example.com/whatsapp/webhook`.
3. Keep the generated **Signing secret** (or set your own) and save.

## Events

| Event | Sent when |
|---|---|
| `message.sent` | WhatsApp accepted your message |
| `message.delivered` | It reached the customer's phone |
| `message.read` | The customer opened it |
| `message.failed` | It could not be delivered (`data.error` explains why) |
| `message.received` | A customer sent you a message |
| `message.sent_from_app` | You replied from the WhatsApp Business app on your phone (QR-linked numbers only) |

## Payload

```json
{
  "event": "message.received",
  "created_at": "2026-12-01T10:00:00+00:00",
  "data": {
    "id": 913,
    "whatsapp_message_id": "wamid.HBgM...",
    "direction": "inbound",
    "type": "text",
    "status": "delivered",
    "from": "254712345678",
    "to": "254700000000",
    "contact_name": "Jane",
    "body": "Yes please, book me for Friday",
    "reference": null,
    "otp_reference": null,
    "campaign_id": null,
    "error": null
  }
}
```

For your own messages, `reference` is the value you sent, `otp_reference` links OTP messages, and `campaign_id` links campaign messages.

## Verify the signature

Every request has an `X-WatNexus-Signature` header: `sha256=` + HMAC-SHA256 of the **raw request body** using your signing secret. Reject requests where it doesn't match.

### PHP

```php
$payload = file_get_contents('php://input');
$expected = 'sha256='.hash_hmac('sha256', $payload, getenv('WATNEXUS_WEBHOOK_SECRET'));

if (! hash_equals($expected, $_SERVER['HTTP_X_WATNEXUS_SIGNATURE'] ?? '')) {
    http_response_code(401);
    exit;
}

$event = json_decode($payload, true);
```

### Node.js (Express)

```js
app.post('/whatsapp/webhook', express.raw({ type: 'application/json' }), (req, res) => {
  const expected = 'sha256=' + crypto.createHmac('sha256', process.env.WATNEXUS_WEBHOOK_SECRET)
    .update(req.body).digest('hex');
  const given = req.get('X-WatNexus-Signature') || '';
  if (given.length !== expected.length || !crypto.timingSafeEqual(Buffer.from(given), Buffer.from(expected))) {
    return res.sendStatus(401);
  }
  const event = JSON.parse(req.body);
  // handle event.event / event.data …
  res.sendStatus(200);
});
```

## Delivery & retries

- Respond with any **2xx** within 10 seconds. Do slow work in a background job.
- Failed deliveries are retried up to **5 times** (after 10 s, 1 min, 5 min, 15 min).
- Events can arrive out of order or more than once — use `data.id` + `event` to de-duplicate and keep the "furthest" status.
- Headers also include `X-WatNexus-Event` with the event name.
