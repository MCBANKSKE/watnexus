# WatNexus — WhatsApp Business messaging platform

WatNexus is a multi-company platform on Meta's official **WhatsApp Business Platform (Cloud API)**. Businesses sign up, connect their WhatsApp number in a few clicks, send personalised **bulk campaigns**, chat with customers who reply, and integrate **OTP codes and notifications** into their own systems through a REST API and signed webhooks.

[![PHP](https://img.shields.io/badge/php-8.2+-blue.svg)](https://php.net)
[![Laravel](https://img.shields.io/badge/laravel-12-red.svg)](https://laravel.com)
[![Filament](https://img.shields.io/badge/filament-5-orange.svg)](https://filamentphp.com)

- **Website:** `/` — 3D marketing site (three.js)
- **Documentation:** `/docs` — user and developer guides (source in [`resources/docs`](resources/docs))
- **Company dashboard:** `/admin` · **Platform admin:** `/super-admin`
- **API:** `/api/v1` — see [docs/api-documentation.md](docs/api-documentation.md)

---

## Features

| Area | What it does |
|---|---|
| **Onboarding** | Register → company setup → email verification → dashboard with a *Getting started* checklist. Every company's data is isolated. Users can delete their account and company data from *Account settings*. |
| **Connect WhatsApp** | Meta **Embedded Signup** (new number) and **coexistence** onboarding (existing WhatsApp Business app via QR), plus manual WABA ID + token. Webhook subscription, number sync and Cloud API registration are automatic. |
| **Phone numbers** | Add numbers to a WABA, verify by SMS/voice, register with a two-step PIN (stored encrypted), choose the default sender, see quality rating and messaging tier. |
| **Templates** | Create templates, submit them to Meta, sync existing ones; approval status updates by webhook and hourly sync. |
| **Contacts** | CSV import (header detection, local-number conversion), lists, opt-out statuses, phone normalisation to E.164 digits. |
| **Bulk campaigns** | Approved template + personalisation tokens (`{{contact.first_name}}`…), lists/contacts, de-duplication, scheduling, background fan-out, live sent/delivered/read/failed counters and per-recipient status. |
| **Inbox** | Conversations with customers who reply; free-text replies within 24h, templates to re-open. |
| **Developer API** | Scoped API keys (permissions, IP/CIDR allow-list, expiry, rotation), OTP generate/verify, template/text/media sends, message status, sender list. |
| **Webhooks** | Meta webhooks (signature-verified) update statuses and store replies; companies receive `message.sent/delivered/read/failed/received` events signed with HMAC-SHA256. |
| **Reliability** | Queued sends with retries for transient Meta errors only, idempotent status progression, OTP throttling, rate limits. |

## Tech stack

Laravel 12 · PHP 8.2+ · Filament 5 (dashboards) · Spatie Permission · Vite + three.js (website) · any Laravel database (SQLite/MySQL/PostgreSQL) · database or Redis queues.

---

## Quick start (local)

```bash
git clone https://github.com/MCBANKSKE/watnexus.git
cd watnexus
composer run setup          # composer install, .env, key, migrate, npm install, build
php artisan db:seed         # roles, countries/states/cities, platform super admin
composer run dev            # web server + queue worker + Vite
```

Open http://localhost:8000, click **Get started** and register a company.

- The platform super admin is created by `database/seeders/SuperAdminSeeder.php` with the password `password` — **change it** before deploying.
- Locally, emails go to `storage/logs/laravel.log` (`MAIL_MAILER=log`); open the verification link from there.
- Without Meta credentials, use **Manual setup** to connect a test WABA, or configure Meta as below.

## Configuration

Copy `.env.example` and set at least:

```dotenv
APP_URL=https://app.example.com
DB_CONNECTION=mysql            # or sqlite / pgsql
QUEUE_CONNECTION=database      # redis recommended in production
MAIL_MAILER=smtp               # email verification & password resets

WHATSAPP_API_URL=https://graph.facebook.com
WHATSAPP_GRAPH_VERSION=v27.0
WHATSAPP_APP_ID=               # Meta app ID
WHATSAPP_APP_SECRET=           # Meta app secret (server only)
WHATSAPP_OAUTH_CONFIG_ID=      # Embedded Signup configuration ID
WHATSAPP_WEBHOOK_VERIFY_TOKEN= # any long random string
```

Meta app setup (Tech Provider, Embedded Signup configuration, allowed domains, webhook URL `https://app.example.com/api/v1/webhooks/whatsapp` with the **messages** and **message_template_status_update** fields) is described step by step in [docs/whatsapp-cloud-setup.md](docs/whatsapp-cloud-setup.md) — also published at `/docs/self-hosting`.

## Production

Run these processes permanently (Supervisor/systemd):

```bash
php artisan queue:work --tries=1 --timeout=1800   # sends, campaigns, webhooks
php artisan schedule:work                          # or cron: * * * * * php artisan schedule:run
```

| Scheduled command | When | Purpose |
|---|---|---|
| `campaigns:dispatch-scheduled` | every minute | start campaigns whose time has come |
| `whatsapp:sync-templates` | hourly | refresh template approval statuses |

Check the whole setup at any time (config, database, email, queue worker, scheduler, Meta credentials and webhook):

```bash
php artisan watnexus:check                       # add --mail=you@example.com to send a test email, --offline to skip network checks
```

Deploy checklist: `composer install --no-dev -o`, `npm ci && npm run build`, `php artisan migrate --force`, `php artisan config:cache route:cache view:cache`, HTTPS (Meta requires it), queue worker and scheduler running. A go-live checklist is in the setup guide.

---

## API at a glance

Authenticate with `Authorization: Bearer <api key>` (created under *Developers → API Keys*).

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/api/v1/otp/generate` | Send an OTP with the approved authentication template |
| POST | `/api/v1/otp/verify` | Verify by `reference` or `to` |
| POST | `/api/v1/messages/send-template` | Notification via approved template (any time) |
| POST | `/api/v1/messages/send` | Free text (24-hour window) |
| POST | `/api/v1/messages/send-media` | Image/video/audio/document/sticker by URL |
| GET | `/api/v1/messages/{id}` | Status, error and history |
| GET | `/api/v1/phone-numbers` | Sender numbers |
| GET/POST | `/api/v1/templates` | List / create draft |
| GET/POST | `/api/v1/contacts` | List / create or update |
| … | `/api/v1/campaigns` | Create, update, send, recipients |

```bash
curl -X POST https://app.example.com/api/v1/otp/generate \
  -H "Authorization: Bearer $WATNEXUS_KEY" -H "Content-Type: application/json" \
  -d '{"to": "+254712345678"}'
```

Full reference: [docs/api-documentation.md](docs/api-documentation.md) · Guides: `/docs/otp`, `/docs/sending-messages`, `/docs/webhooks`.

---

## Project structure

```
app/
├── Filament/                # Company dashboard (Resources, Pages, Widgets) and SuperAdmin panel
├── Http/Controllers/
│   ├── Api/V1/              # Public REST API
│   ├── WhatsApp/            # Embedded Signup connect page + completion
│   ├── Webhook/             # Meta webhook receiver
│   └── DocsController.php   # /docs (Markdown → HTML)
├── Jobs/                    # Send message, dispatch/finalize campaign, process & forward webhooks, sync templates
├── Models/                  # Tenant models use Concerns\BelongsToCompany (+ Scopes\CompanyScope)
├── Services/
│   ├── WhatsApp/            # Graph API: signup, phone onboarding, messaging, templates, webhooks
│   ├── Campaign/            # Sending + stats
│   ├── Messaging/           # Outbound messages, template parameters, status progression
│   ├── Otp/ ApiKey/ Contacts/
│   └── …
└── Support/                 # CompanyContext, Phone normaliser, ApiResponse
config/docs.php              # Documentation navigation
resources/docs/*.md          # Documentation pages
resources/js/site/           # three.js hero scene
resources/views/welcome.blade.php, layouts/site.blade.php, docs/
routes/web.php, api.php, console.php (scheduled commands)
docs/                        # API reference and platform setup (also served under /docs)
```

### Multi-tenancy

Every tenant model uses `BelongsToCompany`, which applies `CompanyScope` and fills `company_id` from `CompanyContext`. The context is the API key's company for API requests, or the signed-in user's active company in the dashboard. Platform super admins, queue workers and Meta webhooks have no context and use explicit `company_id` filters.

### Editing the website and docs

- Home page: `resources/views/welcome.blade.php`; styles `resources/css/site.css`; behaviour `resources/js/site.js`; 3D scene `resources/js/site/hero-scene.js` (loaded lazily, honours *reduced motion*, falls back to an image without WebGL).
- Docs: add a Markdown file to `resources/docs/` and register it in `config/docs.php`. Headings become the *On this page* menu automatically.
- Rebuild assets with `npm run build` (the built files in `public/build` are committed).

## Testing

```bash
php artisan test
```

The suite (SQLite in memory, Meta faked with `Http::fake`) covers registration and onboarding, tenant isolation, Embedded Signup and phone onboarding, bulk campaigns end to end, OTP, the messaging API, company webhooks, Meta webhook signatures, API key permissions, every dashboard page and every docs page.

## Roadmap

- Team invitations and per-user roles inside a company
- Plans, usage limits and billing (tables exist)
- Campaign throughput throttling per messaging tier
- Media upload in the inbox, interactive (button/list) messages
- Analytics dashboard

## License

MIT
