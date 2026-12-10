# Inbox & replies

When customers reply to a campaign, an OTP or any message, their messages appear in **Messaging → Chat**.

## Using the chat

- The left column lists conversations with unread counts. Filter between open and closed.
- Click a conversation to see the full history: messages you sent (with delivery ticks), campaign messages and customer replies. Opening it marks the messages as read.
- Type in the box and press send to reply with free text.
- Use the template picker to send an approved template (templates **without** variables).
- **Close** a conversation when it's handled; it reopens automatically when the customer writes again.

## Start a new chat

Click **+ New chat**, pick the customer's country (or type the number with `+` and the country code) and continue. You can message customers in any country WhatsApp supports. The first message must be an approved template; once the customer replies you can chat freely for 24 hours.

## The 24-hour rule

WhatsApp lets businesses send **free-form** replies only within **24 hours** of the customer's last message. This is WhatsApp's own rule for every business using the WhatsApp Business API, so no provider can switch it off. After 24 hours, send an approved **template** to restart; as soon as the customer replies, you chat freely again. WatNexus only reminds you when fewer than 3 hours are left.

Ways to chat freely more often:

- **Get customers to message you first.** Every message from a customer opens a new 24-hour window. Admins find a **chat link and QR code** for each number under **WhatsApp → Phone Numbers → Chat link & QR**. Put it on receipts, your shop counter, flyers, your website and social media.
- **Click-to-WhatsApp ads.** When someone messages you from a Facebook or Instagram ad, the conversation stays free for 72 hours.
- **Keep a "follow-up" template ready.** For example: *Hi {{1}}, thanks for contacting us. Reply to this message to continue.* One tap restarts any chat.
- **QR-linked numbers.** If you connected your WhatsApp Business app by QR code, you can also reply from the app on your phone at any time. Those messages show in the inbox marked 📱 Phone app.

## Conversations page

**Messaging → Conversations** lists every conversation with its contact, number, status and last message — useful for searching and reporting.

## Get replies in your own system

Developers can receive every customer reply as a `message.received` [webhook](/docs/webhooks), for example to route it into a helpdesk or CRM.
