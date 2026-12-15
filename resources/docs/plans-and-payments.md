# Plans & paying with M-Pesa

Every new company starts with a **7-day free trial** with everything in the Business plan. No payment details are needed to start.

## Plans

| Plan | Price | WhatsApp numbers | Team members | Contacts |
|---|---|---|---|---|
| Free trial | Free for 7 days | 3 | 10 | 50,000 |
| Starter | KES 2,500 / month | 1 | 3 | 5,000 |
| Business | KES 5,000 / month | 3 | 10 | 50,000 |
| Starter yearly | KES 25,000 / year (save KES 5,000) | 1 | 3 | 5,000 |

Every plan includes bulk campaigns, the shared inbox, the OTP API and webhooks, with no WatNexus limit on messages. Meta's own message fees are separate and billed by Meta to your card. See [WhatsApp costs & billing](/docs/whatsapp-costs).

## Pay with an M-Pesa prompt

1. Open **Settings → Plan & billing** in your dashboard.
2. Enter your Safaricom number, e.g. `0712 345 678`.
3. Click **Pay** on the plan you want.
4. Enter your M-Pesa PIN on your phone. The page updates by itself once the payment goes through.

## Pay via Paybill (no prompt needed)

If the prompt doesn't arrive, or you'd rather pay from the M-Pesa menu or the M-Pesa app:

1. **Lipa na M-Pesa → Pay Bill**
2. **Business number:** shown on your Billing page
3. **Account number:** your company's account number, e.g. `WN7K3QX`. It's shown on your Billing page and never changes.
4. **Amount:** the plan price
5. Enter your PIN.

The payment is matched to your company automatically within seconds, using the account number. You don't need to send us the M-Pesa message.

On the Billing page, choose which plan Paybill payments should pay for. If you haven't chosen, they renew your current plan.

## Paying less or more than the price

- **Less than the price**: the money is saved as **credit**. As soon as your payments add up to the plan price, the plan is activated.
- **More than the price**: the extra stays as credit and goes towards your next period.

Your credit is shown on the Billing page.

## Renewing, upgrading and trial days

- **Paying during the trial**: the trial days you haven't used are added on top of your paid period.
- **Paying again for the same plan**: another month (or year) is added after your current end date. Pay early without losing any days.
- **Switching plans**: the unused value of your current plan is converted into extra time on the new plan.

## When a plan ends

You'll get an email 3 days before your trial or plan ends, and again when it ends.

After it ends, WatNexus stops sending messages (campaigns, inbox replies, OTPs and API messages) until you pay. The API returns `402 Payment Required`.

Your contacts, chats, templates and settings are kept. Incoming messages are still received, so you won't miss a customer.

## Limits

The free trial includes everything in Business (3 numbers, 50,000 contacts), so you can try it all. If you then choose a smaller plan:

- **WhatsApp numbers:** only as many numbers as your plan includes keep sending. Under **Billing → WhatsApp numbers in your plan**, tick the ones to keep; otherwise your default number is kept. The others stay connected but are **paused**: chat replies, campaigns, OTPs and API messages from them are blocked until you upgrade. Incoming messages still arrive.
- **Contacts:** you keep all of them, but new contacts can't be added or imported until you're under the limit or upgrade. Existing contacts can still be edited, and contacts created by customers messaging you are always saved.

The Billing page warns you on each plan card if it's smaller than what you use now.

## Payment didn't go through?

- **"Payment cancelled"**: the prompt was dismissed or timed out. Try again, or use Paybill.
- **Money left your M-Pesa but the plan isn't active**: wait a minute and refresh. If it still isn't active, contact support with the M-Pesa receipt number (e.g. `SLK1ABC2DE`).
- **Wrong account number used**: contact support with the receipt number and we'll assign the payment to your company.
