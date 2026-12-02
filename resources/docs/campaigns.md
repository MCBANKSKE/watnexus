# Bulk campaigns

A campaign sends one approved template to many contacts, personalised for each person, and tracks every message.

## Before you start

- A **connected** phone number ([Connect WhatsApp](/docs/connect-whatsapp)).
- An **approved** Marketing or Utility template ([Templates](/docs/templates)).
- Contacts, ideally in a list ([Contacts](/docs/contacts)).

## Create a campaign

Go to **Messaging → Bulk Campaigns → New campaign**.

### 1. Campaign
Name it and pick **Send from** (leave as *Default sender* unless you have several numbers).

### 2. Message
- Choose the **Template** — a preview appears with the number of variables it needs.
- Add one **Template variable** per placeholder: variable 1 fills `{{1}}`, variable 2 fills `{{2}}`, and so on.
- Personalise with these tokens:

| Token | Becomes |
|---|---|
| `{{contact.name}}` | Full name (or "Customer" if unknown) |
| `{{contact.first_name}}` | First name |
| `{{contact.phone}}` | Phone number |
| `{{contact.email}}` | Email |

Example — template body *"Hi {{1}}, enjoy {{2}} off this weekend!"* with variables `{{contact.first_name}}` and `20%` sends *"Hi Jane, enjoy 20% off this weekend!"* to Jane.

- **Header media URL** — only for templates with an image, video or document header (a public HTTPS link).
- **Dynamic button value** — only for templates with a dynamic URL or coupon-code button.

### 3. Audience
Pick **Contact lists** and/or **Individual contacts**. Duplicates are removed; *Blocked* and *Archived* contacts are skipped.

### 4. Schedule
Leave **Send at** empty to send manually, or pick a date and time — the campaign becomes **scheduled** and starts automatically.

Click **Create**.

## Send

On the campaign page click **Send now** and confirm. WatNexus checks the template, variables, sender and audience first and tells you exactly what to fix if something is missing. Messages are queued in the background, so large audiences are fine.

Other actions: **Cancel schedule** (back to draft), **Duplicate** (reuse the setup), **Edit** (only before sending).

## Track results

The campaigns list and campaign page update live:

| Counter | Meaning |
|---|---|
| Recipients | Contacts messaged |
| Sent | Accepted by WhatsApp |
| Delivered | Reached the customer's phone |
| Read | Opened (only if the customer has read receipts on) |
| Failed | Not delivered — see the reason in Recipients |

The **Recipients** table shows each person's status, timestamps and error. Filter by *Failed* to see who didn't get it.

## Common failure reasons

| Error | What to do |
|---|---|
| Number not on WhatsApp / undeliverable | Remove or correct the number. |
| Needs N body variable(s) | Add the missing template variables. |
| Re-engagement / 24h window | You used free text — campaigns always use templates, so check the template. |
| Rate limit / spam rate limit | You hit your messaging tier; send the rest tomorrow or split the list. |
| Template paused | Meta paused it after negative feedback — create an improved template. |

## Good practice

- Send to people who agreed to hear from you, and make it personal.
- Start small to test, then send to the full list.
- Respect local quiet hours — schedule for daytime.
- Watch your [quality rating](/docs/phone-numbers) after big sends.
