# Phone numbers

Each WhatsApp Business Account can hold several phone numbers. Manage them at **WhatsApp Accounts → (your account) → Phone numbers**.

## Add another number

1. Click **Add phone number**.
2. Enter the **country code** (e.g. `254`), the **number without the country code** (e.g. `712345678`) and the **display name** customers will see.
3. Choose how to receive the verification code: **SMS** or **Voice call**.
4. Click submit — Meta sends the code to that phone.

> The number must be able to receive SMS or calls and must not be active on another WhatsApp account.

## Verify & activate

1. On the new number, click **Verify & activate**.
2. Enter the **verification code** you received.
3. Optionally enter a 6-digit **two-step verification PIN**. Leave it empty and WatNexus generates one and stores it encrypted. If the number already had two-step verification enabled, enter that PIN.
4. Submit. The status becomes **connected** — the number can now send.

Didn't get the code? Use **Send code** to request it again (by SMS or voice).

## Default sender

Campaigns, OTPs and API messages use the **default sender** unless you pick another number. Click **Make default** ⭐ on any connected number to change it.

### Several numbers: which one sends?

API messages and OTP codes pick their number in this order:

1. The number the request names (`phone_number_id`).
2. The API key's **Send from** number, set in **Settings → API keys**. Use this when one system (say your invoicing app) should always send from one number.
3. The **default sender**.

Each number's card lists the API keys that send from it, and every API message reply shows the number it went from.

**Templates follow the business account, not the number.** Two numbers on the same WhatsApp Business Account share their templates. A number on a different account needs its own approved copy: submit the template again for that number. WatNexus refuses to send a template from a number whose account doesn't have it approved, with a clear error, rather than letting WhatsApp fail the message.

## Quality rating & messaging tier

Meta rates every number based on how customers react to your messages:

| Quality | Meaning |
|---|---|
| 🟢 Green | High quality — keep going. |
| 🟡 Yellow | Medium — customers are blocking or reporting some messages. |
| 🔴 Red | Low — Meta may lower your limit or pause templates. |

The **messaging tier** is how many *new* customers you can start conversations with per 24 hours (for example `TIER_250`, `TIER_1K`, `TIER_10K`). Meta raises it automatically when you send good-quality messages to many people. Replies to customers who messaged you first don't count toward the limit.

**Tips to stay green:** only message people who opted in, personalise messages, avoid sending the same promotion too often, and mark opt-outs as *Blocked* in [Contacts](/docs/contacts).

## Business profile (photo, about, website)

Open **WhatsApp → Business Profile** to change what customers see when they tap your business name in WhatsApp:

| Field | Notes |
|---|---|
| Profile photo | Square JPG or PNG, 640 × 640 recommended, up to 5 MB. |
| About | The short line under your name (max 139 characters). |
| Category | Your business type, such as *Shopping and retail* or *Restaurant*. |
| Description | What you do, opening hours, delivery areas (max 512 characters). |
| Address, email | Shown as tappable contact details. |
| Websites | Up to two links. |

The preview on the right shows the result as you type. Click **Save to WhatsApp** and the changes reach customers within a few minutes. If you have several numbers, pick one at the top; each number has its own profile.

The **display name** is reviewed by Meta, so you change it in WhatsApp Manager, not here.

> **Customer photos:** WhatsApp does not share your customers' profile pictures with businesses, so the inbox shows their initials instead.

## Deregister a number

**Deregister** stops the number from sending and receiving through WatNexus (it stays in your WhatsApp Business Account). Use **Verify & activate** later to bring it back.

## Statuses

| Status | Meaning |
|---|---|
| connected | Registered and able to send. |
| pending | Added but not yet verified/registered. |
| disconnected | Deregistered or the account was disconnected. |
| suspended | Restricted or flagged by Meta — check WhatsApp Manager. |

Use **Sync from Meta** on the Phone numbers tab to refresh names, quality and status.
