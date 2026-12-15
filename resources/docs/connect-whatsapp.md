# Connect WhatsApp

Open **WhatsApp → Connect WhatsApp** (or click *Connect WhatsApp* on your dashboard checklist). There are three ways to connect.

## Option 1 — New WhatsApp number (recommended)

Use this for a number that is **not** currently used on WhatsApp, or that you are happy to move to the platform.

1. Click **Continue with Facebook**. A Meta window opens.
2. Log in with the Facebook account that manages your business (or create one).
3. Select or create your **Meta Business portfolio** and your **WhatsApp Business Account**.
4. Enter your **business display name** and **phone number**, then confirm the code Meta sends by SMS or voice call.
5. Close the window when Meta says you're done.

WatNexus then automatically:

- securely stores the connection,
- subscribes to delivery updates and customer replies,
- syncs your phone numbers, and
- **registers** your number so it can send messages straight away.

You'll see *WhatsApp connected* and be redirected to **WhatsApp Accounts**.

> **Before you start:** if the number is currently used in the WhatsApp or WhatsApp Business app, either use Option 2, or delete that WhatsApp account from the phone first (*Settings → Account → Delete my account*).

## Option 2 — Existing WhatsApp Business app (QR code)

Keep chatting on your phone **and** use WatNexus on the same number.

1. Make sure the WhatsApp Business app on your phone is up to date.
2. Click **Link with QR code** and continue in the Meta window.
3. When asked, open the WhatsApp Business app → follow the prompt to **scan the QR code** shown by Meta.
4. Choose whether to share your chat history, then finish.

Your number stays active in the app. Messages you send from WatNexus also appear in the app.

### What WatNexus brings over from the app

- **Chat history** – up to the last 6 months of chats, if you chose to share it. It is imported in the background and shows in the Inbox with an *Imported* label. Big histories can take a while.
- **Contacts** – your app contacts are added to Contacts (within your plan's contact limit). Names you've typed in WatNexus are never overwritten.
- **Replies from your phone** – anything you send from the WhatsApp Business app shows in the Inbox marked *📱 Phone app*, so your team sees the full conversation.

WatNexus asks for your history and contacts as soon as you link. If they don't appear, press **Sync old chats** at the top of **Chat**, or next to the number under **WhatsApp → Phone Numbers**, and approve sharing on the phone if the app asks. WatNexus also retries by itself for the first hour, because WhatsApp sometimes isn't ready the moment a number is linked.

Check progress under **WhatsApp → Phone Numbers** (column *WhatsApp app import*). WhatsApp only shares old chats within **24 hours of the number being linked** to the WhatsApp Business Platform. That is counted from the *first* link, so reconnecting in WatNexus alone doesn't restart it. If you missed it, or chose not to share history: in the WhatsApp Business app go to **Settings → Account → Business Platform**, disconnect, then link again with the QR code and share your history.

## Option 3 — Manual setup (developers)

If your team already has a **WhatsApp Business Account ID** and a **permanent system-user access token** from Meta Business Manager:

1. Click **Use manual setup** (or **WhatsApp Accounts → Manual setup**).
2. Enter an account name, the WABA ID and the token.
3. Save. WatNexus checks the token with Meta, subscribes to webhooks and syncs your numbers.

## After connecting

Go to **WhatsApp Accounts** and open your account to see its **Phone numbers**:

- **Status** must be *connected* to send.
- **Default sender** ⭐ is used whenever you don't choose a number.
- **Quality** and **Messaging tier** come from Meta (see [Phone numbers](/docs/phone-numbers)).

Useful actions on the accounts list: **Test** (checks the connection still works), **Sync numbers**, **Disconnect**.

## Troubleshooting

| Problem | Fix |
|---|---|
| Buttons are greyed out with a yellow notice | The platform owner hasn't configured Meta yet — see [Platform setup](/docs/self-hosting). |
| Facebook window doesn't open | Allow pop-ups for this site, disable ad-blockers, or use *Popup blocked? Use the redirect sign-in*. |
| "Signup was cancelled" | You closed the window before the last step. Start again. |
| Number shows *pending* | Open the account → Phone numbers → **Verify & activate** (see [Phone numbers](/docs/phone-numbers)). |
