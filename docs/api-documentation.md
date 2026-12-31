# WatNexus API (v1)

Send WhatsApp OTPs, notifications and campaigns from your own system.

- **Base URL:** `https://app.example.com/api/v1`
- **Authentication:** create a key in the dashboard (*Developers → API Keys*) and send it as `Authorization: Bearer wax_xxxxxxxxxxxx.yyyyyyyy` (or the `X-API-Key` header).
- **Phone numbers:** international format; `+254 712 345 678`, `254712345678` and `00254712345678` are all accepted and stored as `254712345678`.
- **Responses:** `{"success": true, "message": "...", "data": {...}}`; errors: `{"success": false, "message": "...", "errors": {...}}`.

## Quick start

```bash
# 1. Send an OTP (uses your approved Authentication template)
curl -X POST https://app.example.com/api/v1/otp/generate \
  -H "Authorization: Bearer $WATNEXUS_KEY" -H "Content-Type: application/json" \
  -d '{"to": "+254712345678"}'

# 2. Verify what the user typed
curl -X POST https://app.example.com/api/v1/otp/verify \
  -H "Authorization: Bearer $WATNEXUS_KEY" -H "Content-Type: application/json" \
  -d '{"reference": "otp_abc123...", "code": "482913"}'
```

## OTP

### POST `/otp/generate`
Permission `otp.generate`. Limited to 20 requests/min per company and 5 codes per phone number per 10 minutes.

| Field | Type | Notes |
|---|---|---|
| `to` | string, required | Recipient number |
| `length` | int 4–8 | Default 6 |
| `expires_in_minutes` | int 1–60 | Default 5 |
| `template_name` | string | Defaults to your approved **authentication** template |
| `language` | string | Prefer a template in this language, e.g. `en` |
| `phone_number_id` | string | Sender (our ID or Meta's phone number ID); defaults to your default sender |

`201` → `{"reference": "otp_…", "to": "254712345678", "expires_at": "…", "message_id": 42, "delivery_status": "sent"}`
Errors: `422` (no approved template / no connected number), `429` (too many codes), `502` (WhatsApp rejected the message — see `message`).
Requesting a new code cancels the previous pending code for that number.

### POST `/otp/verify`
Permission `otp.verify`. Send `code` with either `reference` or `to` (verifies the latest code sent to that number).

`200` → `{"verified": true}`
`400` → `{"message": "Incorrect code.", "errors": {"status": "pending", "attempts_remaining": 4}}` — status is one of `pending`, `expired`, `verified` (already used), `failed` (too many attempts), `cancelled`, `not_found`.

## Messages

All send endpoints return `202` with the message (`id`, `status`, …) and deliver in the background. Optional on every send: `phone_number_id` (sender) and `reference` (your own ID, echoed back in webhooks).

### POST `/messages/send-template` — use for notifications
Works at any time (no 24-hour window). Permission `messages.send`.

```json
{
  "to": "254712345678",
  "template": "order_shipped",
  "language": "en",
  "variables": ["Jane", "A-1001"],
  "header_media_url": "https://example.com/invoice.pdf",
  "button_params": ["A-1001"],
  "reference": "order-1001"
}
```
`variables` fill `{{1}}`, `{{2}}`… in the body. `header_media_url` is required only for image/video/document headers; `button_params` only for dynamic URL / coupon buttons. Advanced: pass raw Meta `components` instead.

### POST `/messages/send` — free-form text
`{"to": "254712345678", "message": "Thanks for your order!", "preview_url": false}`
Only delivered if the customer messaged you in the last 24 hours.

### POST `/messages/send-media`
`{"to": "…", "type": "image|video|audio|document|sticker", "media_url": "https://…", "caption": "…", "filename": "invoice.pdf"}` (24-hour window applies).

### Opted-out contacts
Every send endpoint refuses a contact whose status is `blocked` with `422` → `{"success": false, "message": "This contact has opted out…", "errors": {"to": ["opted_out"]}}`. A customer who replies just **STOP** (or *UNSUBSCRIBE*, *OPT OUT*) is blocked automatically; **START** unblocks them, but only if a STOP reply blocked them.

### GET `/messages/{id}`
Permission `messages.read`. Returns status (`queued`, `sending`, `sent`, `delivered`, `read`, `failed`), timestamps, `error` and status `history`.

### GET `/phone-numbers`
Permission `messages.read`. Your sender numbers with `status`, `is_default`, `sends_by_default` (the number this API key sends from when a request names none), `business_account` (numbers on the same business account share templates), quality rating and messaging tier.

### Which number sends my messages?
If your company has more than one WhatsApp number, every send (messages and OTP) picks its number in this order:

1. `phone_number_id` in the request (our `id` or Meta's phone number ID), if that number is connected.
2. The API key's own **Send from** number (Settings → API keys), while that number is connected.
3. Your **default sender** (Phone numbers → *Make default*), then your oldest connected number.

Every message response has `from` with the number used (`id`, `phone_number_id`, `phone_number`, `display_name`), and `GET /phone-numbers` marks it with `sends_by_default`.

Templates are approved per WhatsApp Business Account. Two numbers on the same account share templates; a number on another account needs the template approved there too. If you send a template from a number whose account doesn't have it, the API answers `422` with `errors.template = ["not_approved_for_sender"]` instead of letting WhatsApp reject it. Fix it by submitting the template for that number (`POST /templates/{id}/submit` with `phone_number_id`) or by sending from a number on the account where it is approved.

## Webhooks to your system

Set a URL and secret under *Developers → API Keys → Webhook settings*. We `POST` JSON for each event:

| `event` | When |
|---|---|
| `message.sent` / `message.delivered` / `message.read` | Delivery progress of messages you sent |
| `message.failed` | WhatsApp could not deliver (`data.error` explains why) |
| `message.received` | A customer sent you a message |
| `message.sent_from_app` | A message was sent from the WhatsApp Business app on the phone (coexistence numbers) |

```json
{
  "event": "message.delivered",
  "created_at": "2026-12-01T10:00:00+00:00",
  "data": {
    "id": 42, "whatsapp_message_id": "wamid.HBgM…", "direction": "outbound", "type": "template",
    "status": "delivered", "from": "254700000000", "to": "254712345678", "contact_name": "Jane",
    "body": "Hi Jane, order A-1001 has shipped.", "reference": "order-1001",
    "otp_reference": null, "campaign_id": null,
    "sent_by": { "type": "api", "label": "API · Shop backend", "user_id": null, "user_name": null },
    "error": null
  }
}
```

`sent_by` (outbound messages only; `null` for inbound) records who sent it: `type` is `user` (a team member replying in the Inbox, with `user_id` and `user_name`), `api` (`label` names the API key), `campaign`, `otp`, `phone_app` or `imported`. Message lookups (`GET /api/v1/messages/{id}`) include the same field.

Verify the `X-WatNexus-Signature` header: `sha256=` + HMAC-SHA256 of the raw body with your webhook secret. Respond with any 2xx; failed deliveries are retried up to 5 times with back-off.

```php
$expected = 'sha256='.hash_hmac('sha256', file_get_contents('php://input'), $secret);
if (! hash_equals($expected, $_SERVER['HTTP_X_WATNEXUS_SIGNATURE'] ?? '')) { http_response_code(401); exit; }
```

## Templates

- `GET /templates` (`templates.read`) — list with `status` (`draft`, `pending`, `approved`, `rejected`, `paused`, `disabled`). `status` reads `approved` while any of your business accounts has it approved; `business_accounts` lists its status on each account, and `status_for_sender` is its status for the number you'd send from (`?phone_number_id=…`, else this key's sending number), `missing` when that number's account doesn't have it.
- `GET /templates/{id}` (same fields)
- `POST /templates` (`templates.create`) — creates a local draft: `name`, `language`, `category` (`marketing|utility|authentication`), `body`, optional `header`, `footer`, `buttons`, `variables` (sample values).
  - `header`: `{"type": "text", "text": "Your order"}`, or a media header `{"type": "document"}` / `{"type": "image", "url": "https://…/sample.jpg"}` / `{"type": "video", "url": "https://…/sample.mp4"}`. `url` is the sample Meta reviews the template with (https only); a document without one gets a one-page sample PDF. When sending, pass the real file as `header_media_url`.
- `PUT /templates/{id}` (`templates.create`) — changes a `draft` or `rejected` template (any of `language`, `category`, `body`, `header`, `footer`, `buttons`, `variables`; the name stays). A rejected template becomes a draft again, ready to resubmit.
- `POST /templates/{id}/submit` (`templates.submit`) — submits a `draft` or `rejected` template to Meta for review (same as *Submit* in the dashboard). Optional `phone_number_id` submits it to that number's business account (also allowed when the template is `missing` there but approved on another account); otherwise it goes to your first connected account. For a media header the sample is uploaded to Meta first (Resumable Upload API; needs `WHATSAPP_APP_ID`). Returns the template with `status: pending` (or `approved`/`rejected` if Meta decided at once); approval updates arrive by webhook and the hourly sync.

```json
{"name": "order_invoice", "language": "en", "category": "utility",
 "header": {"type": "document"},
 "body": "Hello {{1}}, your invoice {{2}} is attached. Thank you.",
 "variables": ["Jane", "INV-001"]}
```

## Contacts

- `GET /contacts` (`contacts.read`) — paginated (`?page=`).
- `POST /contacts` (`contacts.create`) — create or update by phone: `phone`, `name`, `email`, `status` (`active|blocked|archived`; blocked contacts are skipped by campaigns), `contact_list_ids`.

## Campaigns (bulk messaging)

- `POST /campaigns` (`campaigns.create`)

```json
{
  "name": "Black Friday",
  "message_template_id": 12,
  "template_variables": ["{{contact.first_name}}", "BF20"],
  "contact_list_ids": [3],
  "contact_ids": [10, 11],
  "phone_number_id": 1,
  "scheduled_at": "2026-12-05T09:00:00+03:00"
}
```
Personalisation tokens: `{{contact.name}}`, `{{contact.first_name}}`, `{{contact.phone}}`, `{{contact.email}}`. With `scheduled_at` the campaign is `scheduled` and sends automatically.

- `POST /campaigns/{id}/send` (`campaigns.send`) — `202`; recipients are de-duplicated and queued in the background.
- `GET /campaigns`, `GET /campaigns/{id}` — counters: `total_recipients`, `queued_count`, `sent_count`, `delivered_count`, `read_count`, `failed_count`.
- `GET /campaigns/{id}/recipients` — per-recipient `status`, timestamps and `error_message`.
- `PUT /campaigns/{id}`, `DELETE /campaigns/{id}` — only while `draft`/`scheduled`.

## Errors and limits

| Status | Meaning |
|---|---|
| 400 | Invalid OTP / bad request |
| 401 | Missing, invalid, revoked or expired API key |
| 403 | Key lacks the permission, or request IP not allowed |
| 404 | Not found (or belongs to another company) |
| 409 | Campaign state does not allow the action |
| 422 | Validation error, setup missing (no connected number / approved template), or the contact opted out (`errors.to = ["opted_out"]`) |
| 429 | Rate limited |
| 502 | WhatsApp rejected the OTP message |

General limit: 120 requests/min per company.

**Permissions:** `messages.send`, `messages.read`, `otp.generate`, `otp.verify`, `templates.read`, `templates.create`, `contacts.read`, `contacts.create`, `campaigns.read`, `campaigns.create`, `campaigns.send`, or `*` (full access).

## Meta → WatNexus webhook (platform)

`GET|POST /webhooks/whatsapp` is called by Meta, not by you; see [whatsapp-cloud-setup.md](whatsapp-cloud-setup.md).
