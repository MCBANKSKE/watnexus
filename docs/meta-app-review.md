# Meta App Review — WhatsApp permissions for WatNexus

Goal: get **Advanced access** to `whatsapp_business_management` and `whatsapp_business_messaging` so any business (not only app admins/testers) can connect WhatsApp through WatNexus, and so production webhooks are delivered once the app is Live.

App Review is submitted by the app owner at **developers.facebook.com → your app → App Review → Permissions and features**. Meta's forms change often; match the sections below to the fields you see.

---

## 1. Before you submit (blockers)

| ✔ | Requirement | Where |
|---|---|---|
| ☐ | **Business verification** completed for the business portfolio that owns the app | business.facebook.com → Security Center |
| ☐ | **Tech Provider** onboarding started/completed (needed to onboard other businesses) | App dashboard → WhatsApp → Partner / Tech Provider |
| ☐ | App icon (1024×1024), category (*Business and pages*), contact email | App settings → Basic |
| ☐ | Privacy Policy URL `https://watnexus.markclinton.space/privacy-policy` | App settings → Basic |
| ☐ | Terms of Service URL `https://watnexus.markclinton.space/terms-of-service` | App settings → Basic |
| ☐ | User data deletion → *Data deletion instructions URL* `https://watnexus.markclinton.space/data-deletion` | App settings → Basic |
| ☐ | **The data-deletion page describes a process that really exists** (see note below) | — |
| ☐ | Embedded Signup configuration created; `.env` has `WHATSAPP_APP_ID`, `WHATSAPP_APP_SECRET`, `WHATSAPP_OAUTH_CONFIG_ID`, `WHATSAPP_WEBHOOK_VERIFY_TOKEN` | — |
| ☐ | Webhook verified, fields **messages** and **message_template_status_update** subscribed | WhatsApp → Configuration |
| ☐ | Queue worker and scheduler running on the server | `php artisan queue:work`, `php artisan schedule:work` |
| ☐ | A test WhatsApp number connected and able to send (a number **not** on the WhatsApp app) | WatNexus → WhatsApp Accounts |
| ☐ | A reviewer login for WatNexus created (section 5) | — |

> **Data deletion note:** the page currently tells users to use *Account Settings → Profile → Delete Account*, which does not exist yet. Either build that feature before submitting or change section 1 of the page to the email process. Reviewers do open this URL.

---

## 2. Permission: `whatsapp_business_management`

**How will your app use this permission? (paste and adjust)**

> WatNexus is a WhatsApp Business messaging platform for small and medium businesses. Businesses sign up on our website and connect their own WhatsApp Business Account through Meta's Embedded Signup.
>
> We use whatsapp_business_management to:
> 1. Read the WhatsApp Business Account the business shared with us during Embedded Signup and list its phone numbers (display number, verified name, quality rating, messaging limit) so the business can choose which number to send from.
> 2. Subscribe our app to the business's WhatsApp Business Account (subscribed_apps) so delivery statuses and customer replies reach our platform.
> 3. Let the business add a new phone number to their account, request and verify the SMS/voice code, and register the number for the Cloud API from our dashboard.
> 4. Let the business create message templates in our dashboard, submit them to Meta for review, and show the approval status (we also read existing templates so they can be used in campaigns).
>
> Each business only ever sees and manages its own WhatsApp Business Account. Access tokens are stored encrypted and are never shown to other customers.

**Screen recording must show** (see script, scenes 2–4): Embedded Signup, phone numbers synced in WatNexus, creating a template and submitting it to Meta.

---

## 3. Permission: `whatsapp_business_messaging`

**How will your app use this permission? (paste and adjust)**

> WatNexus sends WhatsApp messages on behalf of the business that connected its own WhatsApp Business Account, using the Cloud API:
> 1. Bulk campaigns: the business selects an approved template, personalises it with each contact's name and sends it to opted-in customers in its contact lists. Contacts marked as opted-out are skipped automatically.
> 2. One-time passcodes and notifications: the business's own systems call our REST API to send authentication templates (OTP codes) and utility templates (e.g. order updates) to their customers.
> 3. Customer service: when a customer replies, the business answers from our shared inbox within the 24-hour customer service window.
>
> We receive message status webhooks (sent, delivered, read, failed) and incoming messages so the business can track delivery and reply. Messages are only sent from the business's own registered phone number to its own customers.

**Screen recording must show** (scenes 5–6): sending a message from the WatNexus UI and the message arriving in the WhatsApp app on a phone.

---

## 4. Screen-recording script (one video, ~3–4 minutes)

Record at 1080p, browser in **English**, zoom so text is readable. Add short captions (or speak) explaining each step. Do not show secrets (App Secret, `.env`, full API keys).

| Scene | What to do on screen | Caption |
|---|---|---|
| 1 | Open `https://watnexus.markclinton.space`, click **Get started**, register, fill **Company details**, **Finish setup**. | "A business creates a WatNexus account." |
| 2 | Dashboard → **Connect WhatsApp** → **Continue with Facebook**. Complete Meta's popup: business portfolio → WhatsApp Business Account → display name → phone number → verify code. | "The business connects its own WhatsApp Business Account with Embedded Signup (whatsapp_business_management)." |
| 3 | Redirected to **WhatsApp Accounts** → open the account → **Phone numbers** tab: number shows **connected** and **Default sender**. | "WatNexus reads the account's phone numbers and registers the number." |
| 4 | **Message Templates → New message template**: name `order_update`, category *Utility*, body `Hi {{1}}, your order {{2}} is ready for pickup.`, sample values `Jane`, `A-1001` → Save → **Submit to Meta**. Show status **pending**; (cut) later show **approved**. | "The business creates a template and submits it to Meta for review (whatsapp_business_management)." |
| 5 | **Contacts → New contact** with the test phone's number. **Bulk Campaigns → New campaign**: template `order_update`, variables `{{contact.first_name}}` and `A-1001`, audience = that contact → Create → **Send now**. | "The business sends the approved template to its customer (whatsapp_business_messaging)." |
| 6 | Show the **phone** (screen mirror or camera) receiving the WhatsApp message from the business. Back in WatNexus show the campaign counters (Sent). | "The customer receives the message on WhatsApp." |
| 7 (optional) | **Developers → API Keys → Create API key**, then a terminal `curl` to `/api/v1/messages/send-template`; phone receives it. | "Businesses can also send from their own systems via our API." |

Tips:
- While the app is in **Development mode**, production webhooks are not delivered, so delivered/read ticks will not update in WatNexus — that is expected; showing the message on the phone is what matters.
- Template approval can take minutes to hours: record scene 4 submission, then pause the recording and resume once approved.
- Use a test number that is **not** on the WhatsApp/WhatsApp Business app.

---

## 5. Reviewer instructions (paste into "Testing instructions")

> 1. Go to https://watnexus.markclinton.space/login
> 2. Log in with: **Email:** reviewer@yourdomain.com  **Password:** (set a strong temporary password)
> 3. This account belongs to a test company that already has a WhatsApp number connected.
> 4. To test sending: open **Bulk Campaigns**, open the campaign "App Review demo" and click **Send now**, or create a new campaign with the approved template `order_update`.
> 5. To test templates: open **Message Templates → New message template**, fill the form and click **Submit to Meta**.
> 6. To test Embedded Signup: open **Connect WhatsApp → Continue with Facebook** (uses your own Facebook test account).
> The screen recording attached shows the full flow end to end.

Create the reviewer account by registering it yourself on the site (use a real inbox you control so you can verify the email), connect your test number to that company, create and get the `order_update` template approved, and add a contact + draft campaign named **App Review demo**.

---

## 6. After approval

1. Switch the app to **Live** (top of the app dashboard).
2. Send a message to your number from a phone and confirm it appears in **Chat** (webhooks now flow).
3. Remove the reviewer account or change its password.
4. Complete Tech Provider steps if Meta still lists any (Required actions).

## Common rejection reasons

- Recording does not show the message **arriving on WhatsApp** (messaging) or the **template being created in your UI** (management).
- UI not in English or text unreadable; no explanation of steps.
- Privacy / data-deletion URLs unreachable or describing features that don't exist.
- Reviewer cannot log in (credentials wrong, email not verified, 2FA).
- Description is generic; explain *your* product and *why* each permission is needed.
