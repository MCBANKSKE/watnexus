# WhatsApp costs & billing

Sending WhatsApp messages involves two separate costs:

| You pay | For | How |
|---|---|---|
| **WatNexus** | The platform: dashboard, inbox, campaigns, OTP API, webhooks | Your WatNexus plan |
| **Meta** | Each delivered template message (campaigns, OTPs, alerts) | Meta charges the payment method on **your** WhatsApp Business account |

WatNexus is a Meta Tech Provider. We never pay, resell or mark up Meta's message fees, so you always pay Meta's exact price.

See current rates and a cost calculator on the [WhatsApp pricing page](/whatsapp-pricing).

## What's free

- **Replies within 24 hours.** When a customer messages you, everything you send them for the next 24 hours is free.
- **Utility templates inside that 24-hour window** (order updates, receipts).
- **Receiving messages**, and **failed or undelivered messages**.

## What Meta charges for

Templates you send to start a conversation, priced per delivered message by **category** and the **customer's country**:

| Category | Examples |
|---|---|
| Marketing | Offers, announcements, newsletters |
| Utility | Order confirmations, delivery updates, reminders |
| Authentication | One-time passcodes (OTP) |

> **Tip:** choose the right category when you create a template. Meta re-categorises templates that don't match (for example a "utility" template containing a promotion becomes marketing).

## Add a payment method (required)

Without a payment method, your number can still receive messages and reply within 24 hours, but **campaigns, OTPs and notifications fail**.

1. Open [Meta Business Suite → Billing & payments](https://business.facebook.com/billing_hub/accounts) and sign in with the Facebook account you used to connect WhatsApp.
2. Select your **WhatsApp Business account** (it carries your business name).
3. Click **Add payment method** and add a debit or credit card (Visa or Mastercard).
4. In WatNexus, click **I've added it** on the dashboard's *Getting started* checklist.

Meta doesn't accept M-Pesa directly. Many Kenyan banks and M-Pesa offer **virtual Visa cards** that you can top up and use here.

## Estimates in WatNexus

When you build a campaign, WatNexus estimates Meta's charges from the template category and your recipients' countries. The same estimate appears before you press **Send now**. Estimates assume every message is delivered, so your real bill is usually a little lower.

## Payment errors

If Meta rejects messages because of billing, they fail with error **131042 (payment issue)**, and your dashboard shows a red **Payment problem** warning. Check that your card is valid, has funds and is attached to the right WhatsApp Business account, then resend.
