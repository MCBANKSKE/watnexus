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

WhatsApp lets you send **free-form** replies only within **24 hours** of the customer's last message. After that, the customer must receive a **template** first. If a free-text reply fails with a re-engagement error, send a template to restart the conversation.

## Conversations page

**Messaging → Conversations** lists every conversation with its contact, number, status and last message — useful for searching and reporting.

## Get replies in your own system

Developers can receive every customer reply as a `message.received` [webhook](/docs/webhooks), for example to route it into a helpdesk or CRM.
