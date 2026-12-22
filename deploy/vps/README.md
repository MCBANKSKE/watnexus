# Moving WatNexus from cPanel to the Hostinger VPS

The VPS runs everything cPanel can't:
- PHP with OPcache tuned for speed;
- Redis for cache, sessions and the queue;
- a queue worker that's always on, so webhooks are processed the moment they arrive;
- the scheduler;
- the Reverb websocket server for live updates.

Server: Hostinger **KVM 1**, Ubuntu 24.04, IP `82.180.154.66`.

## 1. Run the setup

In hPanel → VPS → **Browser terminal** (or `ssh root@82.180.154.66`), run:

```bash
curl -fsSL https://raw.githubusercontent.com/MCBANKSKE/watnexus/main/deploy/vps/setup.sh -o setup.sh && bash setup.sh wat-nexus.com
```

It takes about 10 minutes. Partway through it asks a few questions (press Enter to skip any; you can edit `/var/www/watnexus/.env` later):
- **Meta app:** App ID, App secret, Embedded Signup configuration ID, webhook verify token. Leave the token blank to get a new one, then paste it into Meta.
- **Email (SMTP):** used for verification and password-reset mails.
- **Super admin:** your email and a password. Leave the password blank to have one generated.

At the end it prints your super admin login (also saved in `/root/.watnexus-super-admin`) and a test address, `http://82.180.154.66/login`.

**Moving from an old server instead?** Before running the setup, put these in `/root` and the script uses them:
- `old.env`: the old `.env`.
- `old-database.sql`: a phpMyAdmin export.

To restore uploaded files afterwards: `unzip -o storage-app.zip -d /var/www/watnexus/storage/ && chown -R watnexus:watnexus /var/www/watnexus/storage`.

The script is safe to run again: steps that are already done are skipped.

**Sharing the VPS with another project (e.g. mcbanks):**
- **Database:** WatNexus uses the database server that's already installed (MariaDB or MySQL) and never replaces it; apt runs with `--no-remove`.
- **PHP:** it runs in its own PHP-FPM pool (`/run/php/watnexus.sock`).
- **Nginx:** it adds only its own site for its domain, never the catch-all.
- **Redis:** it uses its own databases (4 and 5) and the `watnexus_` key prefix.
- **Real-time port:** it uses the first free port from 8080 up.
- **Firewall:** if a firewall is already on, it only adds ports 80 and 443.
- **Confirmation:** it lists what it found and asks you to type `yes` before changing anything.

## 2. Switch the domain

1. Test first at `http://82.180.154.66/login`.
2. Point the domain at the VPS. Either:
   - at your domain registrar, set the nameservers to `helios.dns-parking.com` and `aster.dns-parking.com`, then add **A** records for `@` and `www` → `82.180.154.66` in hPanel → DNS Manager; or
   - keep the current DNS and change its **A** records for `@` and `www` to `82.180.154.66`.
3. Once DNS has updated (`ping wat-nexus.com` shows the new IP), get the HTTPS certificate:

   ```bash
   certbot --nginx --redirect -d wat-nexus.com -d www.wat-nexus.com
   ```

4. Nothing changes in Meta: the webhook URL `https://wat-nexus.com/api/v1/webhooks/whatsapp` stays the same.

## Everyday commands

| What | Command |
|---|---|
| Deploy the latest `main` | `bash /var/www/watnexus/deploy/vps/deploy.sh` |
| Check the setup | `sudo -u watnexus php /var/www/watnexus/artisan watnexus:check` |
| Worker status | `supervisorctl status` |
| App log | `tail -f /var/www/watnexus/storage/logs/laravel.log` |
| Restart workers | `supervisorctl restart all` |
