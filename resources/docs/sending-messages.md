# Sending messages from your system

Send order updates, reminders and alerts from your own app. All send endpoints return **202 Accepted** with the message `id`; delivery happens in the background and updates arrive by [webhook](/docs/webhooks) or `GET /api/v1/messages/{id}`.

## Which endpoint?

| Situation | Endpoint |
|---|---|
| You message the customer first (notification, reminder) | `POST /messages/send-template` |
| Customer messaged you in the last 24 hours | `POST /messages/send` (text) or `/messages/send-media` |

## Template messages (notifications)

```bash
curl -X POST https://app.example.com/api/v1/messages/send-template \
  -H "Authorization: Bearer $WATNEXUS_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "to": "+254712345678",
    "template": "order_shipped",
    "language": "en",
    "variables": ["Jane", "A-1001"],
    "reference": "order-1001"
  }'
```

- `variables` fill `{{1}}`, `{{2}}`… in order. The count must match the template.
- `header_media_url` — required for image/video/document headers.
- `button_params` — values for dynamic URL or coupon-code buttons.
- `reference` — your own ID (order number, user ID). It's returned in webhooks so you can match updates.
- `phone_number_id` — send from a specific number (see `GET /api/v1/phone-numbers`).

## Text

```bash
curl -X POST https://app.example.com/api/v1/messages/send \
  -H "Authorization: Bearer $WATNEXUS_KEY" -H "Content-Type: application/json" \
  -d '{"to": "+254712345678", "message": "Thanks! Your rider is 5 minutes away.", "preview_url": true}'
```

## Media

```bash
curl -X POST https://app.example.com/api/v1/messages/send-media \
  -H "Authorization: Bearer $WATNEXUS_KEY" -H "Content-Type: application/json" \
  -d '{"to": "+254712345678", "type": "document", "media_url": "https://example.com/invoice-1001.pdf", "filename": "Invoice 1001.pdf", "caption": "Your invoice"}'
```

`type` is `image`, `video`, `audio`, `document` or `sticker`. The URL must be publicly reachable over HTTPS.

## Opted-out contacts

Every send endpoint refuses a number whose contact is **Blocked** (opted out, for example after replying STOP) with `422` and `errors.to = ["opted_out"]`. Nothing is sent or charged. See [Contacts](/docs/contacts#opt-outs-statuses).

## Check status

```bash
curl https://app.example.com/api/v1/messages/812 -H "Authorization: Bearer $WATNEXUS_KEY"
```

```json
{
  "data": {
    "id": 812, "status": "read", "to": "254712345678", "type": "template",
    "body": "Hi Jane, order A-1001 has shipped.", "reference": "order-1001",
    "sent_at": "…", "delivered_at": "…", "read_at": "…", "error": null,
    "history": [{"status": "sent", "at": "…"}, {"status": "delivered", "at": "…"}, {"status": "read", "at": "…"}]
  }
}
```

Statuses: `queued` → `sending` → `sent` → `delivered` → `read`, or `failed` with an `error`.

## Retries

Temporary problems (network, Meta rate limits) are retried automatically with back-off. Permanent problems (invalid number, wrong variables, closed 24-hour window) fail immediately so you can act on them.

See the [API reference](/docs/api-reference) for every field and error code.
