#!/usr/bin/env bash
#
# WatNexus — one-time setup of a fresh Ubuntu 24.04 VPS (Hostinger KVM or any other).
#
# Installs Nginx, PHP 8.3 (FPM + OPcache), MySQL, Redis, Node.js, Supervisor and Certbot,
# creates the database, gets the code, writes .env, builds the app, and keeps the queue
# worker, the scheduler and the real-time (Reverb) server running.
#
# Run as root:
#   curl -fsSL https://raw.githubusercontent.com/MCBANKSKE/watnexus/main/deploy/vps/setup.sh -o setup.sh
#   bash setup.sh wat-nexus.com
#
# It is safe to run again: steps that are already done are skipped.
#
# Shares the server safely with other projects: it uses the database server that is already
# installed (MariaDB or MySQL) instead of replacing it, runs PHP in its own pool, adds only its
# own Nginx site (never the catch-all), and leaves an active firewall's other rules alone.
set -euo pipefail

DOMAIN="${1:-}"
REPO="${REPO:-https://github.com/MCBANKSKE/watnexus.git}"
BRANCH="${BRANCH:-main}"
APP_USER=watnexus
APP_DIR=/var/www/watnexus
PHP=8.3

if [[ $EUID -ne 0 ]]; then echo "Run this as root (sudo bash setup.sh DOMAIN)."; exit 1; fi
if [[ -z "$DOMAIN" ]]; then echo "Usage: bash setup.sh your-domain.com"; exit 1; fi

say() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
ask() { local q="$1" d="${2:-}" a; read -r -p "$q${d:+ [$d]}: " a </dev/tty || true; echo "${a:-$d}"; }
rand() { openssl rand -hex "${1:-24}"; }

installed() { dpkg-query -W -f='${Status}' "$1" 2>/dev/null | grep -q "install ok installed"; }

say "Checking what is already on this server"
# Database: keep whichever server is installed. Replacing MariaDB with MySQL (or the other way)
# uninstalls it and takes every other app's database offline.
if installed mariadb-server || installed mariadb-server-core; then
  DB_PKG=mariadb-server; echo "MariaDB is installed: WatNexus will use it."
elif installed mysql-server-8.0 || installed mysql-server-core-8.0; then
  if ls /var/lib/mysql/debian-10.*.flag /var/lib/mysql/aria_log_control >/dev/null 2>&1; then
    echo "MySQL is installed but /var/lib/mysql holds MariaDB data. Put MariaDB back first"
    echo "(apt-get remove mysql-server-8.0 mysql-server-core-8.0 && apt-get install mariadb-server), then run this again."
    exit 1
  fi
  DB_PKG=mysql-server; echo "MySQL is installed: WatNexus will use it."
else
  DB_PKG=mariadb-server; echo "No database server yet: installing MariaDB."
fi
OTHER_SITES=$(ls /etc/nginx/sites-enabled/ 2>/dev/null | grep -vxE 'watnexus|default' || true)
if [[ -n "$OTHER_SITES" ]]; then
  echo "Other Nginx sites found (they are left as they are): $(echo $OTHER_SITES)"
fi
OTHER_APPS=$( { ls /opt 2>/dev/null | grep -vxE 'containerd|google|digitalocean|hostinger|monarx.*'; ls /var/www 2>/dev/null | grep -vxE 'html|watnexus'; \
  mysql -N -e 'SHOW DATABASES' 2>/dev/null | grep -vxE 'information_schema|mysql|performance_schema|sys|watnexus' | sed 's/^/database:/'; } | tr '\n' ' ' | sed 's/ *$//' || true)
if [[ -n "$OTHER_SITES$OTHER_APPS" && "${SHARED_OK:-}" != 1 ]]; then
  echo
  echo "This server already runs other things: ${OTHER_SITES:+sites: $(echo $OTHER_SITES)  }${OTHER_APPS:+services/folders: $OTHER_APPS}"
  echo "WatNexus will be added next to them without changing them."
  [[ "$(ask 'Type yes to continue' no)" == yes ]] || { echo "Stopped. Nothing was changed."; exit 1; }
fi

say "Installing system packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
PKGS=(software-properties-common curl git unzip cron nginx redis-server supervisor certbot python3-certbot-nginx
  php$PHP-fpm php$PHP-cli php$PHP-mysql php$PHP-sqlite3 php$PHP-redis php$PHP-mbstring php$PHP-xml php$PHP-curl
  php$PHP-zip php$PHP-gd php$PHP-intl php$PHP-bcmath php$PHP-opcache)
installed "$DB_PKG" || PKGS+=("$DB_PKG")
# --no-remove: never uninstall another package to make room (apt stops with an error instead).
apt-get install -yq --no-remove "${PKGS[@]}"
systemctl enable --now mariadb 2>/dev/null || systemctl enable --now mysql
if ! command -v node >/dev/null || [[ "$(node -v | cut -c2- | cut -d. -f1)" -lt 20 ]]; then
  curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
  apt-get install -yq --no-remove nodejs
fi
if ! command -v composer >/dev/null; then
  curl -fsSL https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
fi

if command -v ufw >/dev/null && ufw status | grep -q "Status: active"; then
  say "Firewall is on: allowing HTTP and HTTPS (other rules unchanged)"
  ufw allow 80/tcp >/dev/null; ufw allow 443/tcp >/dev/null
fi

say "PHP: a separate pool for WatNexus"
# Undo changes an earlier version of this script made to the shared pool.
WWW_POOL=/etc/php/$PHP/fpm/pool.d/www.conf
if [[ -f $WWW_POOL ]] && grep -q "^user = $APP_USER" $WWW_POOL; then
  sed -i "s/^user = $APP_USER/user = www-data/; s/^group = $APP_USER/group = www-data/" $WWW_POOL
fi
cat > /etc/php/$PHP/fpm/conf.d/99-watnexus.ini <<EOF
; Shared OPcache sizing (only affects PHP apps). App-specific settings live in pool.d/watnexus.conf.
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=50000
opcache.jit=tracing
opcache.jit_buffer_size=64M
realpath_cache_size=4096K
realpath_cache_ttl=600
EOF
say "App user and folder"
id -u $APP_USER >/dev/null 2>&1 || useradd -m -s /bin/bash $APP_USER
mkdir -p $APP_DIR && chown $APP_USER:$APP_USER $APP_DIR
cat > /etc/php/$PHP/fpm/pool.d/watnexus.conf <<EOF
[watnexus]
user = $APP_USER
group = $APP_USER
listen = /run/php/watnexus.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = 12
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 4
php_admin_value[memory_limit] = 512M
php_admin_value[upload_max_filesize] = 100M
php_admin_value[post_max_size] = 110M
php_admin_value[max_execution_time] = 120
; Deploys reload PHP-FPM, so files need not be re-checked on every request.
php_admin_value[opcache.validate_timestamps] = 0
EOF

if [[ ! -f $APP_DIR/artisan ]]; then
  say "Getting the code from GitHub"
  if ! sudo -u $APP_USER git clone -q -b "$BRANCH" "$REPO" $APP_DIR 2>/dev/null; then
    # Private repository: use an SSH deploy key instead.
    SSH_REPO="git@github.com:$(echo "$REPO" | sed -E 's#^https://github.com/##; s#^git@github.com:##')"
    sudo -u $APP_USER mkdir -p /home/$APP_USER/.ssh
    [[ -f /home/$APP_USER/.ssh/id_ed25519 ]] || sudo -u $APP_USER ssh-keygen -t ed25519 -N '' -C "watnexus-vps" -f /home/$APP_USER/.ssh/id_ed25519 >/dev/null
    sudo -u $APP_USER sh -c "ssh-keyscan -t ed25519 github.com >> ~/.ssh/known_hosts 2>/dev/null"
    echo
    echo "The repository is private. Add this key on GitHub: repository → Settings → Deploy keys → Add deploy key:"
    echo
    cat /home/$APP_USER/.ssh/id_ed25519.pub
    echo
    until sudo -u $APP_USER git ls-remote "$SSH_REPO" >/dev/null 2>&1; do
      ask "Press Enter once the key is added (Ctrl+C to stop)" >/dev/null
    done
    sudo -u $APP_USER git clone -q -b "$BRANCH" "$SSH_REPO" $APP_DIR
  fi
fi
cd $APP_DIR

say "Database"
DB_PASS_FILE=/root/.watnexus-db-pass
if [[ ! -f $DB_PASS_FILE ]]; then rand 18 > $DB_PASS_FILE; chmod 600 $DB_PASS_FILE; fi
DB_PASS=$(cat $DB_PASS_FILE)
mysql <<EOF
CREATE DATABASE IF NOT EXISTS watnexus CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'watnexus'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER 'watnexus'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON watnexus.* TO 'watnexus'@'localhost';
FLUSH PRIVILEGES;
EOF

say ".env"
if [[ ! -f .env ]]; then
  if [[ -f /root/old.env ]]; then
    echo "Using /root/old.env (your .env from cPanel) as the starting point."
    cp /root/old.env .env
  else
    cp .env.example .env
    FRESH_ENV=1
    echo "No /root/old.env found — starting a new .env. A few questions follow (Enter skips; edit $APP_DIR/.env later)."
  fi
fi
setenv() { # setenv KEY VALUE — replace in place or append; any characters in VALUE are safe
  KEY="$1" VAL="$2" awk 'BEGIN { k = ENVIRON["KEY"]; v = ENVIRON["VAL"] }
    $0 ~ "^#?[ \t]*" k "=" { if (!done) print k "=" v; done = 1; next }
    { print } END { if (!done) print k "=" v }' .env > .env.tmp && cat .env.tmp > .env && rm -f .env.tmp
}
setenv APP_ENV production
setenv APP_DEBUG false
setenv APP_URL "https://$DOMAIN"
setenv DB_CONNECTION mysql
setenv DB_HOST 127.0.0.1
setenv DB_PORT 3306
setenv DB_DATABASE watnexus
setenv DB_USERNAME watnexus
setenv DB_PASSWORD "$DB_PASS"
setenv CACHE_STORE redis
setenv SESSION_DRIVER redis
setenv QUEUE_CONNECTION redis
setenv REDIS_CLIENT phpredis
setenv REDIS_HOST 127.0.0.1
# Own Redis databases and key prefix, so other apps on this Redis are not touched.
setenv REDIS_DB 4
setenv REDIS_CACHE_DB 5
setenv REDIS_PREFIX watnexus_
setenv BROADCAST_CONNECTION reverb
grep -qE '^REVERB_APP_KEY=.+' .env || { setenv REVERB_APP_ID "$(shuf -i 100000-999999 -n1)"; setenv REVERB_APP_KEY "$(rand 10)"; setenv REVERB_APP_SECRET "$(rand 20)"; }
setenv REVERB_HOST "$DOMAIN"
setenv REVERB_PORT 443
setenv REVERB_SCHEME https
setenv REVERB_SERVER_HOST 127.0.0.1
REVERB_LOCAL_PORT=$(grep -E '^REVERB_SERVER_PORT=[0-9]+' .env | cut -d= -f2 || true)
if [[ -z "$REVERB_LOCAL_PORT" ]]; then
  REVERB_LOCAL_PORT=8080
  while ss -ltnH "sport = :$REVERB_LOCAL_PORT" | grep -q .; do REVERB_LOCAL_PORT=$((REVERB_LOCAL_PORT + 1)); done
fi
setenv REVERB_SERVER_PORT $REVERB_LOCAL_PORT
# The app publishes events straight to Reverb on this server, so live updates work before HTTPS is set up.
setenv REVERB_PUBLISH_HOST 127.0.0.1
setenv REVERB_PUBLISH_PORT $REVERB_LOCAL_PORT
setenv REVERB_PUBLISH_SCHEME http
if grep -qE '^WHATSAPP_OAUTH_SUCCESS_REDIRECT=/admin/whats-app-accounts' .env; then setenv WHATSAPP_OAUTH_SUCCESS_REDIRECT /admin/whatsapp-accounts; fi

if [[ "${FRESH_ENV:-0}" == 1 ]]; then
  say "Settings"
  echo "Meta app (developers.facebook.com → your app → App settings → Basic):"
  v=$(ask "  WhatsApp App ID"); if [[ -n "$v" ]]; then setenv WHATSAPP_APP_ID "$v"; fi
  v=$(ask "  WhatsApp App secret"); if [[ -n "$v" ]]; then setenv WHATSAPP_APP_SECRET "$v"; fi
  v=$(ask "  Embedded Signup configuration ID (Facebook Login for Business → Configurations)"); if [[ -n "$v" ]]; then setenv WHATSAPP_OAUTH_CONFIG_ID "$v"; fi
  v=$(ask "  Webhook verify token (type the one already in Meta, or Enter to make a new one)")
  if [[ -z "$v" ]]; then v=$(rand 16); NEW_VERIFY_TOKEN=$v; fi
  setenv WHATSAPP_WEBHOOK_VERIFY_TOKEN "$v"
  echo "Email for verification and password-reset mails (Enter = skip; mails are only logged):"
  v=$(ask "  SMTP host (e.g. smtp.hostinger.com)")
  if [[ -n "$v" ]]; then
    setenv MAIL_MAILER smtp; setenv MAIL_HOST "$v"
    setenv MAIL_PORT "$(ask '  SMTP port' 465)"
    setenv MAIL_SCHEME "$(ask '  SMTP scheme (smtps for 465, smtp for 587)' smtps)"
    v=$(ask "  SMTP username (the from address)"); setenv MAIL_USERNAME "$v"; setenv MAIL_FROM_ADDRESS "\"$v\""
    setenv MAIL_PASSWORD "\"$(ask '  SMTP password')\""
  fi
  echo "Super admin account:"
  SA_EMAIL=$(ask "  Super admin email")
  SA_PASS=$(ask "  Super admin password (12+ characters; Enter = generate one)")
fi
chown $APP_USER:$APP_USER .env && chmod 640 .env

say "Building the app (Composer, assets, database)"
sudo -u $APP_USER composer install --no-dev --optimize-autoloader --no-interaction
grep -qE '^APP_KEY=base64:' .env || sudo -u $APP_USER php artisan key:generate --force
sudo -u $APP_USER npm ci --no-audit --no-fund
sudo -u $APP_USER npm run build
if [[ -f /root/old-database.sql ]] && [[ "$(mysql -N -e 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema="watnexus"')" == "0" ]]; then
  say "Importing /root/old-database.sql (your cPanel database)"
  mysql watnexus < /root/old-database.sql
fi
sudo -u $APP_USER php artisan migrate --force
if [[ "$(mysql -N -e 'SELECT COUNT(*) FROM watnexus.users')" == "0" ]]; then
  say "New database: adding roles, countries and the super admin"
  if [[ -z "${SA_PASS:-}" ]]; then SA_PASS=$(rand 10); SHOW_SA_PASS=1; fi
  sudo -u $APP_USER env SUPER_ADMIN_EMAIL="${SA_EMAIL:-}" SUPER_ADMIN_PASSWORD="$SA_PASS" php artisan db:seed --force
  SA_LOGIN=$(sudo -u $APP_USER php artisan tinker --execute='echo App\Models\User::role("super_admin")->value("email");' 2>/dev/null | tail -1)
  printf 'Super admin: %s\nPassword:    %s\n' "$SA_LOGIN" "$SA_PASS" > /root/.watnexus-super-admin; chmod 600 /root/.watnexus-super-admin
  echo "Super admin $SA_LOGIN created. Login details saved in /root/.watnexus-super-admin"
fi
sudo -u $APP_USER php artisan storage:link || true
sudo -u $APP_USER php artisan optimize

say "Nginx"
cat > /etc/nginx/sites-available/watnexus <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN www.$DOMAIN;
    root $APP_DIR/public;
    index index.php;
    client_max_body_size 110M;
    charset utf-8;

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml;

    location /app {
        # Real-time websockets (Laravel Reverb)
        proxy_http_version 1.1;
        proxy_set_header Host \$http_host;
        proxy_set_header Scheme \$scheme;
        proxy_set_header SERVER_PORT \$server_port;
        proxy_set_header REMOTE_ADDR \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_read_timeout 3600;
        proxy_pass http://127.0.0.1:$REVERB_LOCAL_PORT;
    }

    location /build/ { expires 1y; add_header Cache-Control "public, immutable"; try_files \$uri =404; }

    location / { try_files \$uri \$uri/ /index.php?\$query_string; }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/watnexus.sock;
        fastcgi_read_timeout 120;
    }

    location ~ /\.(?!well-known) { deny all; }
    location = /install.php { deny all; }
}
EOF
ln -sf /etc/nginx/sites-available/watnexus /etc/nginx/sites-enabled/watnexus
# Only remove the stock welcome page when nothing else is served.
if [[ -z "$OTHER_SITES" || "$OTHER_SITES" == default ]]; then rm -f /etc/nginx/sites-enabled/default; fi
php-fpm$PHP -t && systemctl restart php$PHP-fpm
if ! nginx -t; then rm -f /etc/nginx/sites-enabled/watnexus; echo "Nginx rejected the WatNexus site; it was removed again and other sites are unaffected."; exit 1; fi
systemctl reload nginx

say "Background workers (queue, real-time) and scheduler"
cat > /etc/supervisor/conf.d/watnexus.conf <<EOF
[program:watnexus-queue]
command=php $APP_DIR/artisan queue:work redis --sleep=1 --tries=1 --timeout=1800 --max-time=3600
directory=$APP_DIR
user=$APP_USER
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autostart=true
autorestart=true
stopwaitsecs=1810
stdout_logfile=$APP_DIR/storage/logs/queue.log

[program:watnexus-reverb]
command=php $APP_DIR/artisan reverb:start --host=127.0.0.1 --port=$REVERB_LOCAL_PORT
directory=$APP_DIR
user=$APP_USER
autostart=true
autorestart=true
stdout_logfile=$APP_DIR/storage/logs/reverb.log
EOF
supervisorctl reread && supervisorctl update
echo "* * * * * cd $APP_DIR && php artisan schedule:run >> /dev/null 2>&1" | crontab -u $APP_USER -

say "HTTPS certificate"
IP=$(curl -fsS4 -m 10 https://api.ipify.org 2>/dev/null || hostname -I | awk '{print $1}')
if getent ahostsv4 "$DOMAIN" | awk '{print $1}' | grep -qx "$IP"; then
  certbot --nginx --non-interactive --agree-tos --redirect --register-unsafely-without-email \
    -d "$DOMAIN" $(getent ahostsv4 "www.$DOMAIN" | awk '{print $1}' | grep -qx "$IP" && echo "-d www.$DOMAIN") || true
else
  echo "$DOMAIN does not point to this server ($IP) yet. Once the DNS A record is changed, run:"
  echo "  certbot --nginx --redirect -d $DOMAIN -d www.$DOMAIN"
fi

say "Checking the setup"
sudo -u $APP_USER php artisan watnexus:check --offline || true

cat <<EOF

Done. WatNexus is installed in $APP_DIR.
  • Deploy updates:     bash $APP_DIR/deploy/vps/deploy.sh
  • Logs:               $APP_DIR/storage/logs/
  • Workers:            supervisorctl status
  • Database password:  $DB_PASS_FILE
EOF
if [[ -n "${NEW_VERIFY_TOKEN:-}" ]]; then echo "  • Meta webhook verify token (paste it in Meta → WhatsApp → Configuration): $NEW_VERIFY_TOKEN"; fi
if [[ -f /root/.watnexus-super-admin ]]; then echo "  • Super admin login:  cat /root/.watnexus-super-admin"; fi
if [[ -z "$OTHER_SITES" || "$OTHER_SITES" == default ]]; then echo "  • Test it now, before DNS moves: http://$IP/login"; fi
