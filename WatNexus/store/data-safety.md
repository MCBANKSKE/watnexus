# Play Console answers: Data safety, permissions, app content

These answers describe the app as built: Android `com.watnexus.app`, version 1.0.0.
Re-check them whenever you add an SDK (analytics, crash reporting, push notifications) or a new permission.

## Data safety form

**Data collection and security**

| Question | Answer |
|---|---|
| Does your app collect or share any of the required user data types? | **Yes** |
| Is all of the user data collected by your app encrypted in transit? | **Yes**: HTTPS only. Android blocks cleartext by default at this target SDK. |
| Do you provide a way for users to request that their data is deleted? | **Yes** |
| Delete account URL | `https://wat-nexus.com/data-deletion` |

**Data types**: "collected" means sent off the phone to WatNexus.
"Shared" is **No** for all of them. Sending a customer's reply through Meta's WhatsApp Business API is a transfer the user initiates, and Meta acts as our service provider, so it doesn't count as sharing.

| Category → type | Collected | Required? | Purposes | Notes |
|---|---|---|---|---|
| Personal info → Email address | Yes | Required | Account management, App functionality | Sign-in; contacts' emails when a user saves a contact |
| Personal info → Name | Yes | Optional | App functionality | Names of customers/contacts the user enters |
| Personal info → Phone number | Yes | Optional | App functionality | Customers' WhatsApp numbers when starting a chat or saving a contact |
| Messages → Other in-app messages | Yes | Optional | App functionality | Text the user sends to customers |
| Photos and videos → Photos / Videos | Yes | Optional | App functionality | Only the files the user picks or shoots to send |
| Files and docs | Yes | Optional | App functionality | Only documents the user picks to send |
| Contacts → Contacts | Yes | Optional | App functionality | Only the phone contacts (name, number) the user selects in "Add contacts from this phone" |

Answer **No** to everything else, including:
- location;
- app activity and analytics;
- web browsing;
- app info and performance (no crash reporting SDK);
- device or other IDs;
- financial, health, audio, calendar.

For each collected type, answer: **not processed ephemerally** (it is stored in the company's WatNexus account) and **users can request deletion** (yes).

## Permissions

The release build's merged manifest asks for these permissions:

| Permission | Why |
|---|---|
| `android.permission.INTERNET` | Talk to wat-nexus.com |
| `android.permission.READ_CONTACTS` | "Add contacts from this phone": asked only when the user taps it, after an in-app explanation (Google Play's prominent disclosure). The user then picks which contacts are added; nothing is uploaded in the background. |
| `com.watnexus.app.DYNAMIC_RECEIVER_NOT_EXPORTED_PERMISSION` | Added by AndroidX; signature-level and private to this app, so users never see it |

The app needs no other permissions:
- **Camera** uses the system camera app through an intent, so there's no `CAMERA` permission.
- **Gallery and files** use the system photo picker and document picker, so there's no storage or media permissions.

Contacts is a normal runtime permission on Play (not a restricted one like SMS or call log), so it needs no declaration form, only the Data safety entry above and the in-app explanation. There are no photo/video, all-files, SMS, call log or location permissions.

## App content section

| Item | Answer |
|---|---|
| Privacy policy | `https://wat-nexus.com/privacy-policy` (has a "WatNexus Mobile App" section) |
| Ads | **No**, the app contains no ads |
| App access | **All or some functionality is restricted** → give a reviewer login (see checklist step 6) |
| Content rating (IARC) | Category **"Social or communication"** (the app's purpose is messaging customers). Violence, sexual content, language, drugs, gambling: none. "Does the app allow users to interact or exchange content?" **Yes** (messages with customers). "Shares user's location?" No. "Allows purchases of digital goods?" No. Expected result: Everyone / PEGI 3 with "Users Interact". |
| Target audience | **18 and over** only. It is a business tool; this avoids Families policy requirements. |
| News app | No |
| COVID-19 contact tracing / status | No |
| Data safety | As above |
| Government app | No |
| Financial features | "My app doesn't provide any financial features" |
| Health | No health features |
| Advertising ID | The app does not use the advertising ID (no `AD_ID` permission in the manifest) |
