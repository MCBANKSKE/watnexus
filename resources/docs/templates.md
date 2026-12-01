# Message templates

WhatsApp requires businesses to use a **template approved by Meta** whenever *you* start a conversation — bulk campaigns, notifications and OTPs. Templates live under **Messaging → Message Templates**.

## Template categories

| Category | Use for | Example |
|---|---|---|
| **Marketing** | Promotions, offers, newsletters | "Hi {{1}}, enjoy 20% off this weekend with code {{2}}" |
| **Utility** | Updates about an order, account or booking | "Your order {{1}} has shipped and arrives {{2}}" |
| **Authentication** | One-time passcodes | "{{1}} is your verification code." (fixed text from Meta) |

Meta charges and limits categories differently, and may re-categorise a template that doesn't match.

## Create a template

1. Click **New message template**.
2. **Name** — lowercase with underscores, e.g. `order_shipped` (WatNexus converts it for you).
3. **Category** and **Language**.
4. **Header** (optional, max 60 characters), **Body** (required, up to 1,024 characters) and **Footer** (optional).
5. Use `{{1}}`, `{{2}}`, … in the body for values filled in when sending.
6. Under **Sample values**, add an example for every variable (e.g. key `1` → `Jane`). Meta requires samples to review your template.
7. Optionally add **buttons**: *Quick reply*, *Website* (URL) or *Call* (phone number).
8. Save — the template is a **draft**.

## Submit to Meta

Open the template (or use the row action) and click **Submit to Meta**. The status changes to **pending**. Meta usually reviews within minutes, sometimes up to 24 hours. The status updates automatically (and every hour via sync):

| Status | Meaning |
|---|---|
| draft | Only in WatNexus — not yet submitted. |
| pending | Under review by Meta. |
| approved | Ready for campaigns, OTPs and the API. |
| rejected | See the reason, edit, and submit again. |
| paused / disabled | Meta paused it after negative feedback. |

## Authentication (OTP) template

Choose category **Authentication** — you don't write the text. Meta uses: *"<code> is your verification code. For your security, do not share this code."* with a **Copy code** button. Submit it once; the [OTP API](/docs/otp) uses it automatically.

## Templates you already have in Meta

If you created templates in WhatsApp Manager, click **Sync from Meta** on the templates list to import them with their current status.

## Writing templates that get approved

- Be specific: say who you are and why you're messaging.
- Don't start or end the body with a variable, and don't put variables next to each other (`{{1}}{{2}}`).
- Provide realistic sample values.
- Avoid misleading claims, threatening language and URL shorteners.
- Marketing content in a Utility template will be rejected or re-categorised.
