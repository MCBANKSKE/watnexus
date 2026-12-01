# OTP verification

Send one-time passcodes over WhatsApp for sign-up, login, password resets or payment confirmation.

## One-time setup

1. [Create an Authentication template](/docs/templates#authentication-otp-template) and wait for **approved**.
2. Make sure you have a **connected** default phone number.
3. [Create an API key](/docs/api-keys) with `otp.generate` and `otp.verify`.

## Flow

1. User enters their phone number in your app.
2. Your **server** calls `POST /api/v1/otp/generate` and stores the returned `reference`.
3. The user receives *"482913 is your verification code"* with a **Copy code** button.
4. The user types the code; your server calls `POST /api/v1/otp/verify`.
5. If `verified` is `true`, log them in.

## Send a code

```bash
curl -X POST https://app.example.com/api/v1/otp/generate \
  -H "Authorization: Bearer $WATNEXUS_KEY" \
  -H "Content-Type: application/json" \
  -d '{"to": "+254712345678", "length": 6, "expires_in_minutes": 5}'
```

```json
{
  "success": true,
  "message": "OTP sent.",
  "data": {
    "reference": "otp_k3j2h1g0f9e8d7c6b5a4z3y2",
    "to": "254712345678",
    "expires_at": "2026-12-01T10:05:00+00:00",
    "message_id": 812,
    "delivery_status": "sent"
  }
}
```

Optional fields: `length` (4–8, default 6), `expires_in_minutes` (1–60, default 5), `template_name`, `language`, `phone_number_id`.

## Verify a code

```bash
curl -X POST https://app.example.com/api/v1/otp/verify \
  -H "Authorization: Bearer $WATNEXUS_KEY" \
  -H "Content-Type: application/json" \
  -d '{"reference": "otp_k3j2h1g0f9e8d7c6b5a4z3y2", "code": "482913"}'
```

Success: `200 {"data": {"verified": true}}`. You can also verify with `"to"` instead of `"reference"` — the latest code sent to that number is checked.

A wrong code returns `400` with the reason and remaining attempts:

```json
{ "success": false, "message": "Incorrect code.", "errors": { "status": "pending", "attempts_remaining": 4 } }
```

| `status` | Meaning |
|---|---|
| `pending` | Wrong code — the user can try again. |
| `expired` | Too late — request a new code. |
| `failed` | 5 wrong attempts — request a new code. |
| `verified` | Code already used. |
| `cancelled` | A newer code was sent to this number. |
| `not_found` | Unknown reference. |

## Examples

### PHP (Laravel)

```php
$send = Http::withToken(config('services.watnexus.key'))
    ->post('https://app.example.com/api/v1/otp/generate', ['to' => $request->phone]);

session(['otp_reference' => $send->json('data.reference')]);

// later…
$check = Http::withToken(config('services.watnexus.key'))
    ->post('https://app.example.com/api/v1/otp/verify', [
        'reference' => session('otp_reference'),
        'code' => $request->code,
    ]);

if ($check->successful()) { Auth::login($user); }
```

### Node.js

```js
const api = (path, body) => fetch(`https://app.example.com/api/v1${path}`, {
  method: 'POST',
  headers: { Authorization: `Bearer ${process.env.WATNEXUS_KEY}`, 'Content-Type': 'application/json' },
  body: JSON.stringify(body),
}).then((r) => r.json());

const { data } = await api('/otp/generate', { to: '+254712345678' });
const result = await api('/otp/verify', { reference: data.reference, code: userInput });
```

### Python

```python
import os, requests

headers = {"Authorization": f"Bearer {os.environ['WATNEXUS_KEY']}"}
ref = requests.post("https://app.example.com/api/v1/otp/generate",
                    json={"to": "+254712345678"}, headers=headers).json()["data"]["reference"]
ok = requests.post("https://app.example.com/api/v1/otp/verify",
                   json={"reference": ref, "code": user_code}, headers=headers).status_code == 200
```

## Security built in

- Codes are stored **hashed**, never in plain text, and are single-use.
- Max **5 attempts** per code; a new code cancels the previous one.
- Max **5 codes per number per 10 minutes** (`429` after that) and 20 requests/minute per company.
- Always call the API from your **server**, never from browser or mobile code.

## Errors

| Status | Cause |
|---|---|
| 422 | No approved authentication template, or no connected number. |
| 429 | Too many codes for this number — ask the user to wait. |
| 502 | WhatsApp couldn't deliver (e.g. the number isn't on WhatsApp). Offer SMS/email as a fallback. |
