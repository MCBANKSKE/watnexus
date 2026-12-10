# SMS vs WhatsApp (video #2)

This is a 60 s portrait video: SMS vs WhatsApp over 7 rounds, then the WatNexus pitch.

## Build
Run each step from this folder:
```bash
mkdir -p frames && node render.js "$PWD"      # 1800 JPEG frames at 30 fps
python3 music.py "$PWD"                         # writes music.wav
ffmpeg -framerate 30 -i frames/f%05d.jpg -i music.wav -af "loudnorm=I=-16:TP=-1.5:LRA=11" \
  -c:v libx264 -profile:v high -level 4.1 -pix_fmt yuv420p -crf 20 -preset slow \
  -c:a aac -b:a 160k -shortest -movflags +faststart sms-vs-whatsapp-9x16.mp4
ffmpeg -i sms-vs-whatsapp-9x16.mp4 -vf "crop=1080:1350:0:150" -c:a copy sms-vs-whatsapp-4x5.mp4
```
To change the text, edit `vs.html`. Each `.scene` has `data-start`/`data-end` in seconds, and each `.a` element animates in at `data-in`. Keep content inside the scene box so app buttons never cover it.
