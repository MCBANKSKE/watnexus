# Running WatNexus and Connecting Companies to WhatsApp

WatNexus is a multi-company platform. **You** (the platform owner) configure one Meta app once; every **company** that signs up then connects its own WhatsApp number in a few clicks through Meta's Embedded Signup. No company ever needs to find a WABA ID or create a token.

## 1. One-time platform setup in Meta

1. Create a Meta app of type **Business** at developers.facebook.com and add the **WhatsApp** product.
2. Complete **Business Verification** for your business and request **Advanced access** for `whatsapp_business_management` and `whatsapp_business_messaging` (App Review). Until then only test numbers and your own business work.
3. Become a **Tech Provider** (WhatsApp → Partner solutions / Tech Provider onboarding) so other businesses can onboard through your app.
4. Add **Facebook Login for Business** and create a **Configuration** for "WhatsApp Embedded Signup". Copy its **Configuration ID**.
5. In Facebook Login → Settings add your domain (e.g. `app.example.com`) to *Allowed domains for the JavaScript SDK* and add `https://app.example.com/whatsapp/oauth/callback` to *Valid OAuth redirect URIs*.
6. WhatsApp → Configuration → Webhook: callback URL `https://app.example.com/api/v1/webhooks/whatsapp`, verify token = `WHATSAPP_WEBHOOK_VERIFY_TOKEN`, and subscribe the fields **messages** and **message_template_status_update**, plus **history**, **smb_app_state_sync** and **smb_message_echoes** for numbers linked by QR from the WhatsApp Business app (chat history import, contact sync and replies sent from the phone). `php artisan watnexus:check` warns if any are missing.

## 2. Configure the application

```dotenv
APP_URL=https://app.example.com
WHATSAPP_API_URL=https://graph.facebook.com
WHATSAPP_GRAPH_VERSION=v27.0
WHATSAPP_APP_ID=your_meta_app_id
WHATSAPP_APP_SECRET=your_meta_app_secret            # never exposed to browsers
WHATSAPP_OAUTH_CONFIG_ID=your_embedded_signup_configuration_id
WHATSAPP_WEBHOOK_VERIFY_TOKEN=a-long-random-secret
QUEUE_CONNECTION=database                           # or redis in production
```

Run these processes permanently (Supervisor/systemd):

```bash
php artisan queue:work --tries=1 --timeout=1800   # sends messages, processes webhooks, campaigns
php artisan schedule:work                          # or a cron entry running `php artisan schedule:run` every minute
```

The scheduler starts scheduled campaigns every minute and re-syncs template approval statuses hourly.

## 3. How a company gets started

1. **Register** at `/register`, then fill in the company details at `/company-setup`. The user becomes the company admin.
2. **Connect WhatsApp** (dashboard checklist or *WhatsApp Connection → Connect WhatsApp*):
   - **New WhatsApp number** – Meta's popup lets them create/select a WhatsApp Business Account and verify a phone number. WatNexus exchanges the code for a token, subscribes the app to the account's webhooks, syncs the numbers and **registers the chosen number** on the Cloud API automatically.
   - **Existing WhatsApp Business app (QR code)** – "coexistence" onboarding: they scan a QR code with the WhatsApp Business app and keep using the app on the same number.
   - **Manual setup** – for developers with a WABA ID and a permanent system-user token.
3. **Add more numbers** later: *WhatsApp Accounts → (account) → Phone numbers → Add phone number*. Meta sends an SMS/voice code; *Verify & activate* checks the code and registers the number with a two-step PIN (generated and stored encrypted if not supplied). *Make default* chooses the default sender.
4. **Templates**: create under *Message Templates* and click **Submit to Meta**. Approval status updates automatically via webhook (and hourly sync). Create one template with category **Authentication** for OTPs.
5. **Contacts**: import a CSV (`phone,name,email`) or add contacts, and group them in *Contact Lists*.
6. **Bulk campaigns**: pick an approved template, fill the variables (use `{{contact.first_name}}`, `{{contact.name}}`, `{{contact.phone}}`, `{{contact.email}}` for personalisation), choose lists/contacts, then **Send now** or schedule. Per-recipient delivery/read/failed status is shown on the campaign.
7. **Integrate**: create an **API key** under *Developers → API Keys*, optionally set a **webhook URL** to receive delivery updates and customer replies, and follow [the API documentation](api-documentation.md).

## 4. End-to-end checklist before going live

First run `php artisan watnexus:check --mail=you@example.com` on the server and fix every ✘ item.


1. Meta webhook verification succeeds (Meta dashboard shows a green check).
2. A test company completes Embedded Signup; its number shows **connected** and **Default sender**.
3. An authentication template and a marketing/utility template are **approved**.
4. `POST /api/v1/otp/generate` delivers a code to your phone and `/otp/verify` accepts it.
5. A small campaign to 2–3 contacts shows *Sent → Delivered → Read*.
6. Replying from your phone creates an inbound message and (if configured) a `message.received` webhook to your test URL.
7. No failed jobs: `php artisan queue:failed`.

## Operating notes

- Free-form text (`/messages/send`) is only delivered within 24 hours of the customer's last message. Outside that window use templates.
- New numbers start with Meta's messaging limit tier (e.g. 250 business-initiated conversations / 24h) and grow with quality; watch the *Quality* and *Messaging tier* columns.
- Contacts with status *Blocked* are skipped by campaigns — use it for opt-outs.
- Tokens from Embedded Signup do not expire; if a business removes your app's access, reconnect through the Connect page.

## M-Pesa billing (WatNexus plans)

Companies pay for their plan with an M-Pesa prompt (STK Push) or by Paybill with their own account number (e.g. `WN7K3QX`, shown on **System → Billing**). Both are matched automatically.

1. In the [Daraja portal](https://developer.safaricom.co.ke), create an app with **M-Pesa Express** and **C2B** for your Paybill. Complete **Go Live** to get production keys and the Lipa na M-Pesa **passkey**.
2. Set these in `.env` (never commit them):

   ```env
   MPESA_ENV=production
   MPESA_CONSUMER_KEY=...
   MPESA_CONSUMER_SECRET=...
   MPESA_SHORTCODE=your-paybill-number
   MPESA_PASSKEY=...
   MPESA_CALLBACK_TOKEN=a-long-random-string
   ```

   `APP_URL` must be your public **https** domain; Safaricom posts results to it.
3. Run `php artisan config:cache`, then register the Paybill URLs once:

   ```bash
   php artisan billing:register-c2b-urls
   ```

   This sends `/api/v1/billing/callbacks/{token}/c2b/confirm` and `/c2b/validate` to Safaricom. Production URLs are hard to change later, so pick the final domain and `MPESA_CALLBACK_TOKEN` first.
4. Optional: ask Safaricom to enable **external validation** on the Paybill. Payments with an unknown account number are then rejected before the customer pays. Without it, such payments appear under **Super Admin → Payments** as *unmatched*, where you can assign them to a company.
5. Make sure the scheduler runs (`* * * * * php artisan schedule:run`). `billing:check-subscriptions` runs every 15 minutes: it ends expired trials and plans, emails reminders 3 days before and on expiry, and checks prompts whose result never arrived.

Plans and prices are under **Super Admin → Plans**. Record cash or bank payments under **Super Admin → Payments → Record payment**.

## Browser installer (no SSH)

On hosting without SSH, `https://your-domain/install.php` runs any Artisan command from the browser, including WatNexus's own (`billing:*`, `whatsapp:*`, `watnexus:check`). It runs inside PHP itself, so it works even where `shell_exec` is disabled.

It is **off by default** and returns a 404. To use it:

1. Add `INSTALLER_PASSWORD=` with 16+ random characters to `.env`. A bcrypt hash also works.
2. Open `/install.php` and sign in.
3. **Recommended:** add the `INSTALLER_TOTP_SECRET` the installer suggests, plus the same secret in an authenticator app. Sign-in then also needs a 6-digit code.
4. **Recommended:** set `INSTALLER_ALLOWED_IPS` to your IP address.

What it offers:

- **Ready-made tasks:**
  - **First install:** key, migrations, seeders, storage link, caches, setup check.
  - **Deploy update:** migrations, clear and rebuild caches, restart queue workers.
- **A command box** that runs any Artisan command, with autocomplete and a searchable list of every command.
- **Composer:** `composer install` (needs `proc_open`).
- **Super admin:** a form to create or reset the super admin password.

Built-in safety:

- **Time limit:** it closes 60 minutes after the first sign-in (`INSTALLER_TTL_MINUTES`). Set a new password to open it again.
- **Lockout:** after 5 wrong passwords from one IP, that IP is locked out for 15 minutes. After 20 in total, it is locked for an hour.
- **HTTPS:** it only works over https in production.
- **Session:** sign-in ends after 15 idle minutes, and only works from the same IP and browser.
- **Dangerous commands:** `migrate:fresh`, `db:wipe`, `key:generate` when a key exists, and `db:seed` in production need you to type a confirmation first.
- **Blocked commands:** commands that never finish (`queue:work`, `tinker`, `schedule:work`) are blocked. Use cron for those.
- **Audit log:** every sign-in and command is written to `storage/logs/installer.log`.

Remove `INSTALLER_PASSWORD` from `.env` when you're done.
