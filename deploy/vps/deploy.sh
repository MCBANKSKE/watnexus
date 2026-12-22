#!/usr/bin/env bash
# WatNexus — deploy the latest code on the VPS. Run as root: bash /var/www/watnexus/deploy/vps/deploy.sh
set -euo pipefail
APP_DIR=/var/www/watnexus
APP_USER=watnexus
BRANCH="${BRANCH:-main}"
cd $APP_DIR

as() { sudo -u $APP_USER "$@"; }

as git fetch origin "$BRANCH"
as git reset --hard "origin/$BRANCH"
as composer install --no-dev --optimize-autoloader --no-interaction
as npm ci --no-audit --no-fund
as npm run build
as php artisan migrate --force
as php artisan optimize:clear >/dev/null
as php artisan optimize
systemctl reload php8.3-fpm          # OPcache does not check files, so reload to pick up the new code
as php artisan queue:restart
as php artisan reverb:restart || supervisorctl restart watnexus-reverb
echo "Deployed $(as git log -1 --format='%h %s')"
