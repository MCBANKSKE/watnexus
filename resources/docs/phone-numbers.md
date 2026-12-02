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

## Quality rating & messaging tier

Meta rates every number based on how customers react to your messages:

| Quality | Meaning |
|---|---|
| 🟢 Green | High quality — keep going. |
| 🟡 Yellow | Medium — customers are blocking or reporting some messages. |
| 🔴 Red | Low — Meta may lower your limit or pause templates. |

The **messaging tier** is how many *new* customers you can start conversations with per 24 hours (for example `TIER_250`, `TIER_1K`, `TIER_10K`). Meta raises it automatically when you send good-quality messages to many people. Replies to customers who messaged you first don't count toward the limit.

**Tips to stay green:** only message people who opted in, personalise messages, avoid sending the same promotion too often, and mark opt-outs as *Blocked* in [Contacts](/docs/contacts).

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
