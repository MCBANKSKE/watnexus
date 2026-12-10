# WatNexus — TikTok intro (66 s, 1080×1920)

## Voiceover script (record over the video; times match the scenes)

| Time | On screen | Voiceover (≈ 150 words) |
|---|---|---|
| 0:00 | "Still running your business from ONE phone?" | Still running your business from one phone? |
| 0:03 | Problem 1 — 99+ unread | One phone, five staff, ninety-nine unread chats. Customers wait… and buy somewhere else. |
| 0:09 | Problem 2 — broadcasts | Broadcasts only reach people who saved your number — and unofficial bulk tools can get you banned. |
| 0:14 | Problem 3 — SMS codes | SMS codes arrive late, so customers give up before they sign in or pay. |
| 0:19 | Problem 4 — zero visibility | And you never know: was it delivered? Was it read? Who replied? |
| 0:24 | WatNexus logo | Fix it all with WatNexus — the official WhatsApp Business API platform for Kenya and Africa. |
| 0:28 | Scan. Connect. Done. | Connect your number in minutes, and keep using your WhatsApp Business app. |
| 0:34 | Shared team inbox | Your whole team answers from one number, and every reply shows who sent it. |
| 0:40 | Bulk campaigns | Send personalised campaigns to thousands, and track every delivery and read. |
| 0:47 | OTP API | Developers: send OTP codes straight to WhatsApp in seconds. |
| 0:53 | Why WatNexus | No markup on Meta's fees. Pay with M-Pesa. Built for teams. |
| 0:59 | Free trial / wat-nexus.com | Try WatNexus free for seven days — link in bio. |

## Post caption

Still answering customers from one phone? 📱 WatNexus puts your whole team on one WhatsApp number, sends bulk campaigns and OTP codes on the official WhatsApp Business API, and you pay with M-Pesa. Try it free for 7 days 👉 link in bio

## Hashtags

#WhatsAppBusiness #WhatsAppAPI #SmallBusinessKenya #KenyanBusiness #NairobiBusiness #BulkSMS #WhatsAppMarketing #CustomerService #MPesa #Entrepreneurs #BusinessTips #KenyanTikTok #StartupKenya #TechInAfrica

## Posting tips

- Upload `watnexus-tiktok.mp4` as is (9:16, 1080×1920, H.264, AAC). All text sits inside TikTok's safe area, clear of the caption and side buttons.
- The built-in music is royalty-free (generated for this video). To ride a trend instead, lower the original sound to 0% in TikTok's editor and add a trending sound at low volume under your voiceover.
- Record the voiceover with TikTok's *Voiceover* tool, or use *Text-to-speech* on the on-screen text.
- Pin a comment with the link and "7-day free trial, no payment needed".

## Re-render

From this folder (needs Node + Playwright, Python 3 + numpy, ffmpeg):

```bash
mkdir -p frames && node render.js . && python3 music.py . \
  && ffmpeg -y -i music.wav -af loudnorm=I=-16:TP=-1.5:LRA=11 music-norm.wav \
  && ffmpeg -y -framerate 30 -i frames/f%05d.jpg -i music-norm.wav -c:v libx264 -preset slow -crf 18 -pix_fmt yuv420p -c:a aac -b:a 192k -movflags +faststart -shortest watnexus-tiktok.mp4
```

Edit the scenes in `tiktok.html` (each `<section>` has `data-start`/`data-end` in seconds). Open it in a browser and call `render(12.5)` in the console to preview any moment.
