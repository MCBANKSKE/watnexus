# Contacts & lists

## Add contacts

**Customers → Contacts → New contact**: pick the customer's **country**, enter their WhatsApp number (local format like `0712 345 678` is fine), then name, email, status and lists.

Customers can be in **any country**. Either choose their country, or type the full number with `+` and the country code (e.g. `+44 7911 123456`, `+1 415 555 0100`) — a number starting with `+` always keeps its own country.

Numbers are stored as digits only (`254712345678`) and each customer's country flag is shown in Contacts and the inbox. Each number appears once per company.

## Import a CSV

On **Contacts** (or inside a contact list) click **Import CSV**. The window shows an example and has a **Download sample CSV** link: fill it in with Excel or Google Sheets, save as CSV and upload it.

```csv
name,phone,email
Jane Wanjiku,+254712345678,jane@example.com
John Otieno,0722000111,
```

- A header row with a **phone** column is required (also accepted: *phone number, mobile, msisdn, number, whatsapp, tel*). **name** and **email** are optional.
- Without a header, columns are read as `phone, name, email`.
- Comma or semicolon separated, up to 20 MB.
- **Country for local numbers** converts numbers like `0722000111` to `254722000111`. Numbers already written with `+` and a code (e.g. `+44…`) keep their own country, so one file can mix countries.
- Existing contacts (same number) are **updated**, not duplicated.
- Invalid numbers are skipped and listed in the result notification.
- Pick a list to add everyone you import to it.

## Contact lists

**Customers → Contact Lists** groups contacts for campaigns, e.g. *VIP customers* or *Nairobi branch*.

- Create a list, then on its page use **Add contacts** or **Import CSV**.
- On **Contacts**, select rows and use **Add to list**.
- A contact can be in many lists; campaigns remove duplicates automatically.

## Opt-outs (statuses)

| Status | Campaigns and the API |
|---|---|
| **Active** | Receives campaigns and API messages. |
| **Blocked / opted out** | Always skipped. Campaigns skip them and the API refuses to send to them (`422`, `errors.to = ["opted_out"]`). Use this when someone asks you to stop. |
| **Archived** | Skipped by campaigns. |

### STOP and START replies

When a customer replies with just **STOP** (also *STOP ALL*, *UNSUBSCRIBE*, *OPT OUT*), WatNexus marks them **Blocked** automatically. If they later reply **START** (or *UNSTOP*, *OPT IN*), they become **Active** again. START only undoes a block that a STOP reply made: a contact you blocked yourself stays blocked. The reply still reaches your inbox and your `message.received` webhook, so your own system can record the opt-out too.

Respecting opt-outs keeps your [quality rating](/docs/phone-numbers#quality-rating-messaging-tier) high.

## Contacts created automatically

When a customer messages your number, or your system sends a message through the API, WatNexus creates the contact for you and saves the customer's WhatsApp profile name.
