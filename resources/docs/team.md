# Team members

Invite your staff so several people can answer customers from one WhatsApp number. Every reply records who sent it.

## Roles

| Role | Can do |
|---|---|
| **Admin** | Everything: team, billing, connecting WhatsApp, phone numbers, templates, campaigns and API keys, plus the Inbox |
| **Agent** | Chat with customers in the **Inbox**, see **Conversations** and manage **Contacts** |

The person who created the company is an admin. A company always keeps at least one admin.

## Add someone

Open **Team** in the left menu, or **Team & invitations** in your profile menu (top right). Only admins see it. The dashboard checklist also has an **Invite your team** step.

- **Invite by email** – enter their email and role. They get an email with a link to join; they choose their own name and password. The link works for 7 days. If the email doesn't arrive, WatNexus shows you the link after sending so you can share it on WhatsApp.
- **Create login** – type their name, email and a password yourself and share it with them. They can change the password under **Account settings**.

If they already have a WatNexus account with that email, the invitation asks them to log in first. A person can belong to one company at a time.

Each plan includes a number of team members (Starter 3, Business 10). Pending invitations count too. Cancel an invitation to free its seat.

## Change or remove access

On the Team page, for each person:

- **Change role** – switch between Admin and Agent.
- **Turn off access** – they can't log in, but stay on the list. Turn it back on any time.
- **Remove** – they leave the team and free their seat.

Messages someone sent always keep their name, even after they leave.

## Who replied

- In the **Inbox**, each message you send shows the sender's name next to the time. Other labels: **📣 Campaign**, **⚙️ API** (with the API key's name), **🔐 OTP** and **📱 Phone app** (sent from the WhatsApp Business app).
- **Conversations** has a **Last reply by** column and a **Replied by** filter.
- The **Team** page shows how many messages each person sent in the last 30 days and when they last replied.
- Your [webhooks](/docs/webhooks) and the API include a `sent_by` field.
