# Troubleshooting & FAQ

## Connecting WhatsApp

**The connect buttons are disabled.** The platform's Meta app isn't configured yet. If you run WatNexus yourself, follow [Platform setup](/docs/self-hosting); otherwise contact support.

**"This phone number is already registered".** The number is active in WhatsApp or another platform. Use the *Existing WhatsApp Business app (QR code)* option, or delete the WhatsApp account on the phone and wait a few minutes.

**My number shows *pending*.** Open the account's **Phone numbers** tab → **Verify & activate**. If you set a two-step PIN before, enter that PIN.

## Messages not delivered

| Error / symptom | Meaning | Fix |
|---|---|---|
| 131026 *Message undeliverable* | Number not on WhatsApp, old app version, or hasn't accepted new terms | Check the number; use another channel |
| 131047 *Re-engagement message* | Free text outside the 24-hour window | Send a template instead |
| 131030 *Recipient not in allowed list* | You're using a Meta test number | Add the recipient in Meta, or use a real number |
| 132000 *Number of parameters does not match* | Wrong number of template variables | Match the `{{n}}` placeholders |
| 132001 *Template does not exist* | Wrong name/language or not approved | Check **Message Templates** |
| 130429 / 131048 *Rate limit* | Sending too fast or too many reports | Slow down; improve quality |
| 131056 *Pair rate limit* | Too many messages to the same person | Space messages out |
| 133010 *Phone number not registered* | Sender isn't registered | **Verify & activate** the number |

Status stays **sent** but never **delivered**? The customer's phone may be off — WhatsApp keeps trying for up to 30 days.

**Read** never appears? The customer has read receipts turned off. Delivered is the reliable signal.

## Campaigns

**"Campaign requires a template that Meta has approved."** Wait for approval or pick another template.
**"Needs 2 body variable(s)".** Add one variable per `{{n}}` in the template.
**Fewer recipients than contacts.** Duplicates are removed and *Blocked/Archived* contacts are skipped (shown as *Skipped* in Recipients).
**Scheduled campaign didn't start.** The platform scheduler must run every minute (`php artisan schedule:run`).

## API

| Status | Check |
|---|---|
| 401 | Key copied completely? Revoked or expired? Header `Authorization: Bearer …`? |
| 403 | Key missing the permission, or your server IP not in *Allowed IPs* |
| 422 | Read `message` — usually no connected number / approved template, or invalid phone |
| 429 | Back off and retry later |

## FAQ

**Is it the official WhatsApp API?** Yes — WatNexus uses Meta's WhatsApp Business Platform (Cloud API).

**Who pays Meta's conversation fees?** Meta bills the WhatsApp Business Account owner (you) through the payment method in Meta Business Manager. Service conversations (replies within 24 hours) are free; marketing, utility and authentication templates are charged per Meta's pricing for your customer's country.

**Can several team members use the dashboard?** The company admin who registered manages everything today; team invitations are on the roadmap.

**Is my data shared with other companies?** No. Every company's contacts, messages, templates and keys are isolated, and WhatsApp tokens are encrypted.
