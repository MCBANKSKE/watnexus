# WatNexus mobile app

The WatNexus app for Android and iPhone, built with Kotlin Multiplatform and Compose Multiplatform. Both apps share one codebase in `shared/`.

## What it does

- **Animated splash and welcome page**: the WatNexus mark pops in with signal rings, then a welcome page shows what the app does before sign-in. The launcher icon (Android adaptive + legacy, iOS) is made from the website favicon.
- **Sign in** with the same email and password as the web dashboard. Each phone gets its own token, which is revoked when you sign out. The app always connects to wat-nexus.com; there is no server setting.
- **Chats**:
  - Chats from all your WhatsApp numbers in one list, or one number at a time, with unread counts per number.
  - Status tabs (open, unread, pending, closed), search, and pull to refresh.
  - The list auto-refreshes every 15 seconds and an open chat every 5 seconds.
- **Reply**:
  - Free text inside WhatsApp's 24-hour window.
  - An approved template at any time, with variables such as `{{contact.first_name}}`.
  - Mark a chat open, pending or closed.
  - Every reply is credited to the signed-in user.
- **Media**:
  - Photos and stickers show inline; tap for full screen, or open and save them.
  - Videos, voice notes and documents open in the phone's own player or viewer.
  - Send a photo or video from the gallery, a picture from the camera, or any document, with an optional caption.
  - Photos (including iPhone HEIC) are converted to JPEG and resized before upload, so they fit WhatsApp's limits. Files can be up to 16 MB.
- **Contacts**:
  - Search, add, open the contact's chats, and opt them out or back in.
  - Start a chat from any number you own.
- **Campaigns** (company admins only, same as the web):
  - List campaigns with live delivery stats and recipients.
  - Create a campaign from a template and contact lists, then send it now or save it as a draft.
  - Send a draft.
- Works in light and dark mode. Users in more than one company can switch between them from the menu.

## Code layout

- `shared/src/commonMain/kotlin/com/example/watnexus/`
  - `data/`: API client (Ktor), JSON models and the saved session (token, company).
  - `ui/`: theme, icons, shared components.
  - `ui/screens/`: sign in, home tabs, chat, contacts and campaigns.
  - `App.kt`: navigation (a small back stack; Android's back button pops it).
- `androidApp/`: the Android entry point (`MainActivity`).
- `iosApp/`: the iOS entry point (open in Xcode).

The app talks to `/api/mobile/v1` on the WatNexus server (see `routes/api.php` and `app/Http/Controllers/Api/Mobile`).

## Build and run

- Android: run this, then install `androidApp/build/outputs/apk/debug/androidApp-debug.apk`:
  ```bash
  ./gradlew :androidApp:assembleDebug
  ```
- iOS: open `iosApp/iosApp.xcodeproj` in Xcode, set your team, and run.

The app IDs are `com.watnexus.app` on both platforms. Before publishing, set your Apple team in `iosApp/Configuration/Config.xcconfig` and an upload key for Android.

## API quick reference

All requests send `Authorization: Bearer <token>`. Add `X-Company-Id` to work in another company you belong to.

| Method | Path | What it does |
|---|---|---|
| POST | `auth/login` | email, password, device_name → token + profile |
| GET | `me` | the signed-in user, their company and role |
| POST | `auth/logout` | revoke this device's token |
| GET | `numbers` | WhatsApp numbers with unread chat counts |
| GET | `conversations?number=&filter=&search=&page=` | chats from all numbers, or one |
| POST | `conversations` | open a chat (`contact_id`, or `phone`; optional `number_id`) |
| GET/PATCH | `conversations/{id}` | chat details and the reply window; change status |
| GET/POST | `conversations/{id}/messages` | messages (`before=` for older ones); send a text reply |
| POST | `conversations/{id}/media` | send a file (multipart `file`, optional `caption`) |
| GET | `media/{message}` | the file itself, through the signed `media_url` on each message (no token) |
| POST | `conversations/{id}/template` | send a template (`template_id`, `variables[]`) |
| POST | `conversations/{id}/read` | mark as read (blue ticks) |
| GET | `templates` | approved templates |
| GET/POST | `contacts` | search, add |
| GET/PATCH | `contacts/{id}` | details and chats; rename, opt out |
| GET/POST | `campaigns` | admins: list, create (`send_now`) |
| GET | `campaigns/{id}`, `campaigns/{id}/recipients` | stats and delivery per contact |
| POST | `campaigns/{id}/send` | send a draft |
| GET | `campaign-lists` | contact lists to send to |

## Publishing

See [store/README.md](store/README.md) for the release build, upload key, Play Store listing, Data safety answers and the Play Console checklist.
