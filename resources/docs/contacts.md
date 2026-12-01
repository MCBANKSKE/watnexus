# Contacts & lists

## Add contacts

**Messaging → Contacts → New contact**: enter the **WhatsApp number in international format** (country code first, e.g. `+254712345678`), name, email, status and lists.

Numbers are stored as digits only (`254712345678`). Each number appears once per company.

## Import a CSV

On **Contacts** (or inside a contact list) click **Import CSV**.

```csv
name,phone,email
Jane Wanjiku,+254712345678,jane@example.com
John Otieno,0722000111,
```

- A header row with a **phone** column is required (also accepted: *phone number, mobile, msisdn, number, whatsapp, tel*). **name** and **email** are optional.
- Without a header, columns are read as `phone, name, email`.
- Comma or semicolon separated, up to 20 MB.
- **Default country code** converts local numbers like `0722000111` to `254722000111`.
- Existing contacts (same number) are **updated**, not duplicated.
- Invalid numbers are skipped and listed in the result notification.
- Pick a list to add everyone you import to it.

## Contact lists

**Messaging → Contact Lists** groups contacts for campaigns, e.g. *VIP customers* or *Nairobi branch*.

- Create a list, then on its page use **Add contacts** or **Import CSV**.
- On **Contacts**, select rows and use **Add to list**.
- A contact can be in many lists; campaigns remove duplicates automatically.

## Opt-outs (statuses)

| Status | Campaigns |
|---|---|
| **Active** | Receives campaigns. |
| **Blocked / opted out** | Always skipped. Use this when someone asks you to stop. |
| **Archived** | Skipped. |

Respecting opt-outs keeps your [quality rating](/docs/phone-numbers#quality-rating-messaging-tier) high.

## Contacts created automatically

When a customer messages your number, or your system sends a message through the API, WatNexus creates the contact for you and saves the customer's WhatsApp profile name.
