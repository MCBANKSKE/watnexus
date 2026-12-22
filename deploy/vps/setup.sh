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
set -euo pipefail

DOMAIN="${1:-}"
REPO="${REPO:-git@github.com:MCBANKSKE/watnexus.git}"
BRANCH="${BRANCH:-main}"
APP_USER=watnexus
APP_DIR=/var/www/watnexus
PHP=8.3

if [[ $EUID -ne 0 ]]; then echo "Run this as root (sudo bash setup.sh DOMAIN)."; exit 1; fi
if [[ -z "$DOMAIN" ]]; then echo "Usage: bash setup.sh your-domain.com"; exit 1; fi

say() { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
ask() { local q="$1" d="${2:-}" a; read -r -p "$q${d:+ [$d]}: " a </dev/tty || true; echo "${a:-$d}"; }
rand() { openssl rand -hex "${1:-24}"; }

say "Installing system packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -yq software-properties-common curl git unzip ufw nginx mysql-server redis-server supervisor \
  certbot python3-certbot-nginx \
  php$PHP-fpm php$PHP-cli php$PHP-mysql php$PHP-sqlite3 php$PHP-redis php$PHP-mbstring php$PHP-xml php$PHP-curl \
  php$PHP-zip php$PHP-gd php$PHP-intl php$PHP-bcmath php$PHP-opcache
if ! command -v node >/dev/null || [[ "$(node -v | cut -c2- | cut -d. -f1)" -lt 20 ]]; then
  curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
  apt-get install -yq nodejs
fi
if ! command -v composer >/dev/null; then
  curl -fsSL https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
fi

say "Firewall: allow SSH, HTTP and HTTPS"
ufw allow OpenSSH >/dev/null; ufw allow 'Nginx Full' >/dev/null; ufw --force enable >/dev/null

say "Tuning PHP for speed (OPcache)"
cat > /etc/php/$PHP/fpm/conf.d/99-watnexus.ini <<EOF
memory_limit=512M
upload_max_filesize=100M
post_max_size=110M
max_execution_time=120
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=50000
opcache.validate_timestamps=0
opcache.jit=tracing
opcache.jit_buffer_size=64M
realpath_cache_size=4096K
realpath_cache_ttl=600
EOF
sed -i "s/^pm.max_children = .*/pm.max_children = 20/" /etc/php/$PHP/fpm/pool.d/www.conf
sed -i "s/^user = www-data/user = $APP_USER/; s/^group = www-data/group = $APP_USER/" /etc/php/$PHP/fpm/pool.d/www.conf
sed -i "s/^listen.owner = .*/listen.owner = www-data/; s/^listen.group = .*/listen.group = www-data/" /etc/php/$PHP/fpm/pool.d/www.conf

say "App user and folder"
id -u $APP_USER >/dev/null 2>&1 || useradd -m -s /bin/bash $APP_USER
mkdir -p $APP_DIR && chown $APP_USER:$APP_USER $APP_DIR

if [[ ! -f $APP_DIR/artisan ]]; then
  say "Getting the code from GitHub"
  sudo -u $APP_USER mkdir -p /home/$APP_USER/.ssh
  if [[ ! -f /home/$APP_USER/.ssh/id_ed25519 ]]; then
    sudo -u $APP_USER ssh-keygen -t ed25519 -N '' -C "watnexus-vps" -f /home/$APP_USER/.ssh/id_ed25519 >/dev/null
  fi
  sudo -u $APP_USER sh -c "ssh-keyscan -t ed25519 github.com >> ~/.ssh/known_hosts 2>/dev/null"
  echo
  echo "Add this key on GitHub: repository → Settings → Deploy keys → Add deploy key (read access is enough):"
  echo
  cat /home/$APP_USER/.ssh/id_ed25519.pub
  echo
  until sudo -u $APP_USER git ls-remote "$REPO" >/dev/null 2>&1; do
    ask "Press Enter once the key is added (Ctrl+C to stop)" >/dev/null
  done
  sudo -u $APP_USER git clone -b "$BRANCH" "$REPO" $APP_DIR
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
    echo "No /root/old.env found — starting from .env.example. Copy your Meta, mail and payment settings in afterwards."
  fi
fi
setenv() { # setenv KEY VALUE — replace or append
  if grep -qE "^#?\s*$1=" .env; then sed -i -E "s|^#?\s*$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi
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
setenv BROADCAST_CONNECTION reverb
grep -qE '^REVERB_APP_KEY=.+' .env || { setenv REVERB_APP_ID "$(shuf -i 100000-999999 -n1)"; setenv REVERB_APP_KEY "$(rand 10)"; setenv REVERB_APP_SECRET "$(rand 20)"; }
setenv REVERB_HOST "$DOMAIN"
setenv REVERB_PORT 443
setenv REVERB_SCHEME https
setenv REVERB_SERVER_HOST 127.0.0.1
setenv REVERB_SERVER_PORT 8080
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
        proxy_pass http://127.0.0.1:8080;
    }

    location /build/ { expires 1y; add_header Cache-Control "public, immutable"; try_files \$uri =404; }

    location / { try_files \$uri \$uri/ /index.php?\$query_string; }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php$PHP-fpm.sock;
        fastcgi_read_timeout 120;
    }

    location ~ /\.(?!well-known) { deny all; }
    location = /install.php { deny all; }
}
EOF
ln -sf /etc/nginx/sites-available/watnexus /etc/nginx/sites-enabled/watnexus
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
systemctl restart php$PHP-fpm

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
command=php $APP_DIR/artisan reverb:start --host=127.0.0.1 --port=8080
directory=$APP_DIR
user=$APP_USER
autostart=true
autorestart=true
stdout_logfile=$APP_DIR/storage/logs/reverb.log
EOF
supervisorctl reread && supervisorctl update
echo "* * * * * cd $APP_DIR && php artisan schedule:run >> /dev/null 2>&1" | crontab -u $APP_USER -

say "HTTPS certificate"
IP=$(curl -fsS4 https://api.ipify.org || true)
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
