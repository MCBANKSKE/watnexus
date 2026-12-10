# WatNexus intro video — posting guide

Portrait video, made to work on every platform: all text sits in the middle "safe area", so captions, buttons and profile overlays on any app never cover it. It tells the story with on-screen text, so it works with the sound off (most feeds autoplay muted).

## Which file to use where

| File | Size | Use it on |
|---|---|---|
| `watnexus-intro-9x16.mp4` (66 s, 1080×1920) | Full-screen portrait | TikTok, Instagram Reels, YouTube Shorts, Facebook Reels, Snapchat Spotlight, website / landing page |
| `watnexus-intro-9x16-60s.mp4` (59.5 s, 1080×1920) | Same video, slightly faster | WhatsApp Status, Instagram & Facebook Stories, and anywhere with a 60-second cap |
| `watnexus-intro-4x5.mp4` (66 s, 1080×1350) | Portrait feed | Instagram & Facebook feed posts, LinkedIn, X (Twitter), WhatsApp chats and groups, paid ads |
| `cover-9x16.jpg`, `cover-4x5.jpg` | Thumbnails | Cover / thumbnail when the app asks for one |

All files are H.264 + AAC MP4 with fast start, so they play on phones, browsers and in WhatsApp, and each is under 16 MB.

## Voiceover script (optional; times match the 66-second version)

| Time | On screen | Voiceover |
|---|---|---|
| 0:00 | "Still running your business from ONE phone?" | Still running your business from one phone? |
| 0:03 | 99+ unread | One phone, five staff, ninety-nine unread chats. Customers wait… and buy somewhere else. |
| 0:09 | Broadcasts | Broadcasts only reach people who saved your number — and unofficial bulk tools can get you banned. |
| 0:14 | SMS codes | SMS codes arrive late, so customers give up before they sign in or pay. |
| 0:19 | Zero visibility | And you never know: was it delivered? Was it read? Who replied? |
| 0:24 | WatNexus logo | Fix it all with WatNexus — the official WhatsApp Business API platform for Kenya and Africa. |
| 0:28 | Scan. Connect. Done. | Connect your number in minutes, and keep using your WhatsApp Business app. |
| 0:34 | Team inbox | Your whole team answers from one number, and every reply shows who sent it. |
| 0:40 | Campaigns | Send personalised campaigns to thousands, and track every delivery and read. |
| 0:47 | OTP API | Developers: send OTP codes straight to WhatsApp in seconds. |
| 0:53 | Why WatNexus | No markup on Meta's fees. Pay with M-Pesa. Built for teams. |
| 0:59 | Free trial | Try WatNexus free for seven days at wat-nexus.com. |

## Captions

**Short (X, Stories, WhatsApp Status):**
Still answering customers from one phone? 📱 Put your whole team on one WhatsApp number with WatNexus. Free for 7 days 👉 wat-nexus.com

**Standard (TikTok, Reels, Shorts, Facebook):**
Still answering customers from one phone? 📱 WatNexus puts your whole team on one WhatsApp number, sends bulk campaigns and OTP codes on the official WhatsApp Business API, and you pay with M-Pesa. Try it free for 7 days 👉 wat-nexus.com

**LinkedIn:**
Most Kenyan businesses still run customer service from a single phone: missed chats, broadcasts that don't reach people, and no idea who replied to whom.

WatNexus is the official WhatsApp Business API platform built for Kenya and Africa:
✅ One shared inbox for your whole team, with every reply attributed
✅ Personalised bulk campaigns with delivery and read tracking
✅ OTP codes and notifications through a simple API
✅ Pay with M-Pesa, with no markup on Meta's message fees

Try it free for 7 days: https://wat-nexus.com

**Hashtags:**
#WhatsAppBusiness #WhatsAppAPI #SmallBusinessKenya #KenyanBusiness #NairobiBusiness #WhatsAppMarketing #CustomerService #MPesa #Entrepreneurs #BusinessTips #StartupKenya #TechInAfrica

## Tips

- The music is original (generated for this video), so it's safe for ads and won't be muted for copyright. On TikTok or Reels you can still lower it and add a trending sound.
- YouTube Shorts: add "#Shorts" to the title.
- WhatsApp Status: send the 60-second file so it isn't cut.
- In ads, use the 4:5 file for feed placements and the 9:16 file for Stories, Reels and TikTok.

## Re-render

From this folder (needs Node + Playwright, Python 3 + numpy, ffmpeg):

```bash
mkdir -p frames && node render.js . && python3 music.py .
ffmpeg -y -i music.wav -af loudnorm=I=-16:TP=-1.5:LRA=11 music-norm.wav
V="-c:v libx264 -preset slow -crf 19 -maxrate 8M -bufsize 16M -profile:v high -level 4.1 -pix_fmt yuv420p -r 30 -g 60 -c:a aac -b:a 160k -ar 44100 -ac 2 -movflags +faststart"
ffmpeg -y -framerate 30 -i frames/f%05d.jpg -i music-norm.wav $V -shortest watnexus-intro-9x16.mp4
ffmpeg -y -i watnexus-intro-9x16.mp4 -vf "crop=1080:1350:0:150" $V watnexus-intro-4x5.mp4
ffmpeg -y -i watnexus-intro-9x16.mp4 -filter_complex "[0:v]setpts=PTS*59.5/66[v];[0:a]atempo=1.10924[a]" -map "[v]" -map "[a]" $V -t 59.5 watnexus-intro-9x16-60s.mp4
```

Edit the scenes in `intro.html` (each `<section>` has `data-start`/`data-end` in seconds). Open it in a browser and call `render(12.5)` in the console to preview any moment. Keep content inside the scene box so the 4:5 crop (y 150–1500) stays intact.
