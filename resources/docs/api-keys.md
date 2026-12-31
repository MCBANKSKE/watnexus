# API keys

Your systems authenticate to WatNexus with an API key. Manage keys at **Settings → API Keys**.

## Create a key

1. Click **Create API key**.
2. Give it a name you'll recognise (e.g. *Production website*).
3. Leave **Full access** on, or turn it off and tick only the permissions this system needs.
4. Optional: **Allowed IPs** — single IPs (`203.0.113.10`) or ranges (`203.0.113.0/24`). Requests from other IPs are refused.
5. Optional: **Expires after** a number of days.
6. Optional, with more than one number: **Send from** — the WhatsApp number this key's messages go out from when a request doesn't name one. You can change it later in the key's row. See [Phone numbers](/docs/phone-numbers) for how the number is chosen.
7. Click submit and **copy the key from the notification immediately** — it's shown only once.

Keys look like `wax_AbCdEfGhIjKl.4f9…`. Store them in environment variables or a secrets manager, never in front-end code or Git.

## Use a key

Send it in the `Authorization` header on every request:

```bash
curl https://app.example.com/api/v1/phone-numbers \
  -H "Authorization: Bearer wax_AbCdEfGhIjKl.4f9..."
```

The `X-API-Key: wax_...` header also works.

## Permissions

| Permission | Allows |
|---|---|
| `messages.send` | Send text, media and template messages |
| `messages.read` | Read message status, list phone numbers |
| `otp.generate` / `otp.verify` | Send and verify OTP codes |
| `templates.read` / `templates.create` / `templates.submit` | List templates / create drafts / submit drafts to Meta |
| `contacts.read` / `contacts.create` | List / create and update contacts |
| `campaigns.read` / `campaigns.create` / `campaigns.send` | Read, create/edit and send campaigns |

A login page that only needs OTPs should get just `otp.generate` and `otp.verify`.

## Rotate, revoke, delete

- **Rotate** — issues a new secret for the same key; the old one stops working immediately.
- **Revoke** — disables the key (you can **Restore** it later).
- **Delete** — removes it permanently.

**Last used** shows when each key last made a request — handy for finding unused keys.
