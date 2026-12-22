# Moving WatNexus from cPanel to the Hostinger VPS

The VPS runs everything cPanel can't:
- PHP with OPcache tuned for speed;
- Redis for cache, sessions and the queue;
- a queue worker that's always on, so webhooks are processed the moment they arrive;
- the scheduler;
- the Reverb websocket server for live updates.

Server: Hostinger **KVM 1**, Ubuntu 24.04, IP `82.180.154.66`.

## 1. Copy your data off cPanel (keep the cPanel site running)

1. **Database:** in cPanel → phpMyAdmin, select the WatNexus database, then **Export → Quick → SQL**. Save the file as `old-database.sql`.
2. **.env:** in cPanel → File Manager, download the `.env` file from the WatNexus folder. Save it as `old.env`.
3. **Uploaded files:** compress the `storage/app` folder (it holds message media and imports) and download it as `storage-app.zip`.

## 2. Upload them to the VPS

In hPanel → VPS → **Browser terminal** (or `ssh root@82.180.154.66`):

```bash
mkdir -p /root && cd /root
```

Upload `old-database.sql`, `old.env` and `storage-app.zip` to `/root`. Use hPanel's file upload, or run `scp` from your computer:

```bash
scp old-database.sql old.env storage-app.zip root@82.180.154.66:/root/
```

## 3. Run the setup

The repository is private, so the plain `curl` link won't work. Open `deploy/vps/setup.sh` on GitHub, click **Raw**, copy everything, then on the VPS run `nano /root/setup.sh`, paste, and save (Ctrl+O, Enter, Ctrl+X). Then run:

```bash
bash /root/setup.sh wat-nexus.com
```

- The script prints a **deploy key**. Add it on GitHub (repository → Settings → Deploy keys → Add deploy key), then press Enter.
- It imports `old-database.sql` and starts `.env` from `old.env`. It changes only the database, Redis, queue, real-time and URL settings; your Meta, mail and payment keys stay as they were.

Restore uploaded files:

```bash
cd /var/www/watnexus && unzip -o /root/storage-app.zip -d storage/ && chown -R watnexus:watnexus storage
```

## 4. Switch the domain

1. Test first without changing DNS. On your computer, add `82.180.154.66 wat-nexus.com` to the hosts file and open the site.
2. At your domain registrar, change the **A** records for `wat-nexus.com` and `www` to `82.180.154.66`.
3. Once DNS has updated (`ping wat-nexus.com` shows the new IP), get the HTTPS certificate:

   ```bash
   certbot --nginx --redirect -d wat-nexus.com -d www.wat-nexus.com
   ```

4. Nothing changes in Meta: the webhook URL `https://wat-nexus.com/api/v1/webhooks/whatsapp` stays the same.
5. Messages that arrived during the switch were still received by cPanel. Keep the cPanel site for a day, then turn it off.

## Everyday commands

| What | Command |
|---|---|
| Deploy the latest `main` | `bash /var/www/watnexus/deploy/vps/deploy.sh` |
| Check the setup | `sudo -u watnexus php /var/www/watnexus/artisan watnexus:check` |
| Worker status | `supervisorctl status` |
| App log | `tail -f /var/www/watnexus/storage/logs/laravel.log` |
| Restart workers | `supervisorctl restart all` |
